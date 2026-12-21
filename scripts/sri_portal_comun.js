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
 * Abre el portal, inicia sesión si hace falta y llega a `urlDestino` (una página de
 * comprobantes-electronicos-internet). El SRI puede encadenar dos logins seguidos
 * (portal y aplicación de comprobantes): se resuelven hasta 3.
 * Devuelve { estado: 'ok' } o { estado: 'credenciales', detalle }.
 */
async function entrarA(page, usuario, clave, urlDestino) {
    await ir(page, PORTAL_URL, 30000);
    await pausa(1000);

    for (let vuelta = 0; vuelta < 6; vuelta++) {
        const url = page.url();
        if (url.includes('/auth/realms/')) {
            reportarProgreso(15, 'Ingresando con el RUC y la clave del SRI...');
            const r = await loginKeycloak(page, usuario, clave);
            if (r.estado !== 'ok') return r;
            await pausa(1500);
            continue;
        }
        if (url.startsWith(urlDestino.split('?')[0])) {
            return { estado: 'ok' };
        }
        // En el portal (con sesión o recién logueado): ir directo al destino.
        const menu = await page.$('.sri-menu-icon-facturacion-electronica').catch(() => null);
        if (menu || url.includes('/sri-en-linea/') || url.includes('comprobantes-electronicos-internet')) {
            await ir(page, urlDestino, 30000);
            await pausa(1500);
            continue;
        }
        await pausa(1500);
    }
    return page.url().startsWith(urlDestino.split('?')[0])
        ? { estado: 'ok' }
        : { estado: 'error', detalle: 'No se pudo llegar a la pantalla del SRI. Última dirección: ' + page.url().split('?')[0] };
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
