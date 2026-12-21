/**
 * sri_portal_comun.js — Piezas comunes para entrar al portal «SRI en línea» con
 * Playwright: inicio de sesión Keycloak (RUC + clave), navegación, salida JSON por
 * stdout y capturas de diagnóstico.
 *
 * Lo usa scripts/sri_anulacion.js. Las funciones de inicio de sesión son las mismas
 * que ya usa scripts/sri_scraper.js (descarga de comprobantes recibidos), copiadas
 * aquí sin cambios de comportamiento para no tocar la descarga.
 *
 * Protocolo con PHP (una línea JSON por evento en stdout):
 *   {type:'progress', pct, message}   avance para la pantalla
 *   {type:'finish',   data:{...}}     resultado final (siempre el último)
 * Los mensajes de depuración van por stderr y NUNCA incluyen la clave.
 *
 * Este módulo NO resuelve captchas. Si el SRI pidiera uno, el llamador debe
 * detenerse y reportarlo (ver detectaCaptcha()).
 */

'use strict';

const path = require('path');
const fs = require('fs');

const BASE       = 'https://srienlinea.sri.gob.ec';
const PORTAL_URL = BASE + '/sri-en-linea/inicio/NAT';

const TEXTOS_CRED_INVALIDAS = [
    'credenciales inv', 'usuario o contrase', 'acceso no autorizado',
    'invalid credentials', 'contraseña incorrecta', 'usuario incorrecto',
    'authentication failed', 'invalid_grant',
];
const SELECTORES_ERROR_KEYCLOAK = '#input-error, .kc-feedback-text, #kc-error-message';

const pausa = ms => new Promise(r => setTimeout(r, ms));

// ── Salida ────────────────────────────────────────────────────────────────────

let _finEmitido = false;

function emitir(obj) {
    if (_finEmitido) return;
    _finEmitido = true;
    process.stdout.write(JSON.stringify({ type: 'finish', data: obj }) + '\n');
}

function reportarProgreso(pct, msg) {
    process.stdout.write(JSON.stringify({ type: 'progress', pct, message: msg }) + '\n');
}

function debugLog(msg) {
    process.stderr.write('[SRI] ' + msg + '\n');
}

// ── Capturas de diagnóstico ───────────────────────────────────────────────────
// Se guardan fuera de public/ (no accesibles por URL): storage/sri_anulacion/{ruc}/.

let _debugDir = null;
let _prefijo = '';
let _idx = 0;

function configurarCapturas(dir, prefijo) {
    _debugDir = dir;
    _prefijo = prefijo;
    try { fs.mkdirSync(dir, { recursive: true }); } catch (_) {}
}

async function captura(page, nombre) {
    if (!_debugDir || !page) return;
    try {
        _idx++;
        const base = path.join(_debugDir, `${_prefijo}_${String(_idx).padStart(2, '0')}_${nombre}`);
        await page.screenshot({ path: base + '.png', fullPage: true }).catch(() => {});
        const html = await page.content().catch(() => '');
        if (html) fs.writeFileSync(base + '.html', html, 'utf8');
        debugLog('Captura: ' + base + '.png');
    } catch (e) {
        debugLog('captura error: ' + e.message);
    }
}

// ── Navegación ────────────────────────────────────────────────────────────────

async function ir(page, url, ms = 25000) {
    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: ms }).catch(() => {});
}

function detectaCredencialesInvalidas(txt) {
    return TEXTOS_CRED_INVALIDAS.some(t => txt.includes(t));
}

async function detectaErrorKeycloakDOM(page) {
    return page.evaluate((sel) => {
        const el = document.querySelector(sel);
        return el && el.offsetParent !== null ? (el.innerText || '').trim() : '';
    }, SELECTORES_ERROR_KEYCLOAK).catch(() => '');
}

/** ¿Hay un captcha visible o cargado en la página/frames? Este flujo no los resuelve. */
async function detectaCaptcha(page) {
    for (const frame of page.frames()) {
        const hay = await frame.evaluate(() => {
            const html = document.documentElement ? document.documentElement.innerHTML.toLowerCase() : '';
            return html.includes('recaptcha') || html.includes('hcaptcha') || html.includes('g-recaptcha');
        }).catch(() => false);
        if (hay) return true;
    }
    return false;
}

/**
 * Login Keycloak del SRI. Devuelve 'ok' o 'credenciales' (con detalle).
 * Misma lógica que loginKeycloak() de sri_scraper.js, pero sin cerrar el proceso:
 * el llamador decide cómo reportarlo.
 */
async function loginKeycloak(page, usuario, clave) {
    await page.waitForSelector('#usuario', { timeout: 15000, state: 'visible' }).catch(() => {});

    const existe = await page.evaluate(() => ({
        ruc: !!document.querySelector('#usuario'),
        clave: !!document.querySelector('#password'),
        btn: !!document.querySelector('#kc-login'),
    })).catch(() => ({}));
    if (!existe.ruc || !existe.clave || !existe.btn) throw new Error('El formulario de ingreso del SRI no está completo.');

    await page.locator('#usuario').fill('');
    await page.locator('#usuario').pressSequentially(usuario, { delay: 40 });
    await pausa(100);
    await page.locator('#password').fill('');
    await page.locator('#password').pressSequentially(clave, { delay: 40 });
    await pausa(100);
    await page.locator('#kc-login').click();

    const finEspera = Date.now() + 20000;
    while (Date.now() < finEspera) {
        await pausa(600);
        const formularioVisible = await page.evaluate(() => {
            const btn = document.querySelector('#kc-login');
            return btn ? (btn.offsetParent !== null) : false;
        }).catch(() => false);
        if (!formularioVisible) return { estado: 'ok' };

        const txt = await page.evaluate(() => document.body.innerText.toLowerCase()).catch(() => '');
        const errorDom = await detectaErrorKeycloakDOM(page);
        if (detectaCredencialesInvalidas(txt) || errorDom) {
            await captura(page, 'ERROR_credenciales');
            return { estado: 'credenciales', detalle: (errorDom || txt).substring(0, 300) };
        }
    }
    // El formulario sigue visible tras 20 s: casi siempre es una clave incorrecta con un
    // mensaje que no reconocemos. Se trata como credenciales inválidas para no reintentar
    // (el SRI bloquea el usuario tras pocos intentos).
    await captura(page, 'ERROR_login_timeout');
    const txtFinal = await page.evaluate(() => document.body.innerText).catch(() => '');
    return { estado: 'credenciales', detalle: 'El formulario de ingreso siguió visible. ' + txtFinal.substring(0, 300) };
}

/**
 * Abre el portal, inicia sesión y llega a `urlDestino` (una página de
 * comprobantes-electronicos-internet). Mismos pasos que sri_scraper.js, que funciona en
 * producción: portal → menú Facturación electrónica → login Keycloak → esperar la
 * redirección → ir al destino (la sesión ya vale para la aplicación de comprobantes).
 *
 * La clave se escribe UNA SOLA VEZ. Si el SRI vuelve a mostrar el login, se detiene con
 * captura: reintentar el ingreso varias veces puede hacer que el SRI bloquee al usuario
 * (21-12-2026: la versión anterior reingresaba hasta 6 veces y terminaba en el login).
 *
 * Devuelve { estado: 'ok' } | { estado: 'credenciales', detalle } | { estado: 'error', detalle }.
 */
async function entrarA(page, usuario, clave, urlDestino) {
    const destino = urlDestino.split('?')[0];
    const enLogin = () => page.url().includes('/auth/realms/');
    const esperar = async (cond, ms) => {
        const fin = Date.now() + ms;
        while (Date.now() < fin) {
            if (await cond()) return true;
            await pausa(500);
        }
        return false;
    };
    const hayMenu = () => page.evaluate(() => !!document.querySelector('.sri-menu-icon-facturacion-electronica')).catch(() => false);

    // 1. Portal: o muestra el inicio (con menú) o manda directo al login.
    await ir(page, PORTAL_URL, 30000);
    await pausa(1000);
    const reconocido = await esperar(async () => enLogin() || await hayMenu(), 15000);
    if (!reconocido) {
        await captura(page, 'ERROR_inicio_no_reconocido');
        return { estado: 'error', detalle: 'No se reconoció la página de inicio del SRI. Última dirección: ' + page.url().split('?')[0] };
    }

    // 2. Desde el inicio, entrar por el menú (como un usuario): lleva al login.
    if (!enLogin()) {
        try {
            await page.evaluate(() => document.querySelector('.sri-menu-icon-facturacion-electronica').closest('a.ui-panelmenu-header-link').click());
            await page.waitForSelector('a[href*="redireccion=57"]', { timeout: 10000 });
            await pausa(500);
            await page.click('a[href*="redireccion=57"]');
        } catch (e) {
            debugLog('Menú de Facturación electrónica no disponible; se va directo al destino.');
            await ir(page, urlDestino, 30000);
        }
        await esperar(() => enLogin() || page.url().includes('comprobantes-electronicos-internet'), 15000);
    }

    // 3. Login (una sola vez) y esperar a que el SRI salga de la pantalla de ingreso.
    if (enLogin()) {
        reportarProgreso(15, 'Ingresando con el RUC y la clave del SRI...');
        const r = await loginKeycloak(page, usuario, clave);
        if (r.estado !== 'ok') return r;
        const salio = await esperar(() => !enLogin(), 25000);
        if (!salio) {
            await captura(page, 'ERROR_login_sin_redireccion');
            return { estado: 'error', detalle: 'El SRI recibió el ingreso pero no salió de la pantalla de inicio de sesión. No se volvió a intentar para no bloquear el usuario.' };
        }
        await pausa(1000);
    }

    // 4. Ir a la pantalla de destino con la sesión ya abierta.
    if (!page.url().startsWith(destino)) {
        reportarProgreso(30, 'Abriendo Facturación electrónica...');
        await ir(page, urlDestino, 30000);
    }
    const llego = await esperar(() => page.url().startsWith(destino), 25000);
    if (llego) return { estado: 'ok' };

    const pideLogin = enLogin() && await page.evaluate(() => {
        const b = document.querySelector('#kc-login');
        return !!b && b.offsetParent !== null;
    }).catch(() => false);
    await captura(page, pideLogin ? 'ERROR_pide_ingreso_otra_vez' : 'ERROR_destino_no_alcanzado');
    return {
        estado: 'error',
        detalle: pideLogin
            ? 'El SRI volvió a pedir el RUC y la clave al abrir la anulación. No se reintentó para no bloquear el usuario.'
            : 'No se pudo llegar a la pantalla de anulación del SRI. Última dirección: ' + page.url().split('?')[0],
    };
}

/** Normaliza un texto para comparar: minúsculas, sin tildes, espacios simples. */
function normalizar(txt) {
    return String(txt || '')
        .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
        .toLowerCase().replace(/\s+/g, ' ').trim();
}

module.exports = {
    BASE, PORTAL_URL, pausa,
    emitir, reportarProgreso, debugLog,
    configurarCapturas, captura,
    ir, entrarA, loginKeycloak, detectaCaptcha, normalizar,
};
