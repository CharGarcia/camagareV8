/**
 * Ingresa al portal del SRI y devuelve las cookies de la sesión abierta, para continuarla en
 * el Chrome del usuario (Descargas SRI → «Generar descarga del SRI»). Comprobado el 22-12-2026:
 * el SRI acepta la sesión en otro navegador y desde otra conexión de internet.
 *
 * Lo lanza App\Services\Sri\SriSesionPortalService. Recibe por stdin {usuario, clave, debugDir, prefijo}.
 * La clave se escribe una sola vez (entrarA). No consulta ni descarga comprobantes.
 * Las cookies solo salen por stdout: nunca van a archivos ni a los mensajes de depuración.
 */

'use strict';

const fs = require('fs');
const os = require('os');
const path = require('path');
const { chromium } = require('playwright-extra');
chromium.use(require('puppeteer-extra-plugin-stealth')());
const C = require('./sri_portal_comun');

const URL_RECIBIDOS = C.BASE + '/comprobantes-electronicos-internet/pages/consultas/recibidos/comprobantesRecibidos.jsf';
const TIMEOUT_MS = 120000;
const TIMEOUT_PORTAL_MS = 45000; // para llegar a la pantalla de ingreso; antes no se usa la clave

let browser = null;

/** Termina con error y cierra el navegador (lo que estuviera esperando se corta). */
function abandonar(error) {
    C.emitir({ ok: false, error });
    if (browser) browser.close().catch(() => {});
}
let carpeta = null; // carpeta personal temporal del navegador (solo Linux)

async function main(cfg) {
    C.configurarCapturas(cfg.debugDir, cfg.prefijo || 'sesion');
    const enWindows = process.platform === 'win32';
    const opciones = {
        // Siempre con ventana: el SRI deja colgada la carga cuando el navegador se identifica como
        // «Headless» (medido el 22-12-2026). En Linux la ventana va sobre la pantalla de xvfb-run;
        // en un PC de desarrollo se abre fuera del área visible.
        headless: false,
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage',
            '--disable-gpu', '--disable-blink-features=AutomationControlled'],
    };
    if (enWindows) {
        opciones.channel = 'chrome';
        opciones.args.push('--window-position=-2400,-2400');
    } else {
        // Lanzado por sudo, HOME es /var/www; si www-data no puede escribir ahí, el navegador se
        // cierra al arrancar (causa probable del fallo del 22-12-2026). Solo se cambia para el
        // navegador: Playwright sigue encontrando su Chromium en la carpeta de siempre.
        carpeta = fs.mkdtempSync(path.join(os.tmpdir(), 'sri_sesion_'));
        const { XDG_CONFIG_HOME, XDG_CACHE_HOME, ...entorno } = process.env;
        opciones.env = { ...entorno, HOME: carpeta };
    }

    C.reportarProgreso(5, 'Abriendo el portal del SRI...');
    browser = await chromium.launch(opciones).catch(e => {
        // Todavía no se usó la clave: el registro de arranque se puede mostrar completo.
        C.debugLog('Registro del arranque del navegador:\n' + String(e.message || e).slice(0, 6000));
        throw new Error('El navegador del servidor no arrancó (no se llegó a usar la clave del SRI).');
    });
    const context = await browser.newContext({
        viewport: { width: 1366, height: 900 },
        extraHTTPHeaders: { 'Accept-Language': 'es-EC,es;q=0.9' },
    });

    // Si el portal ni siquiera muestra el ingreso, no se esperan los dos minutos completos.
    const portal = setTimeout(() => abandonar('El portal del SRI no cargó a tiempo.'), TIMEOUT_PORTAL_MS);
    let enIngreso = false;
    let acceso;
    // A veces la portada del SRI no termina de cargar: se abre otra vez, UNA sola, y solo si aún
    // no se llegó al ingreso. La clave nunca se escribe dos veces.
    for (let intento = 1; intento <= 2; intento++) {
        const page = await context.newPage();
        page.setDefaultTimeout(20000);
        page.setDefaultNavigationTimeout(30000);
        page.on('framenavigated', f => {
            if (f === page.mainFrame() && f.url().includes('/auth/realms/')) {
                enIngreso = true;
                clearTimeout(portal);
            }
        });
        acceso = await C.entrarA(page, cfg.usuario, cfg.clave, URL_RECIBIDOS);
        if (acceso.estado !== 'error' || enIngreso) break;
        C.debugLog('Intento ' + intento + ' sin llegar al ingreso: ' + acceso.detalle);
        await page.close().catch(() => {});
    }
    clearTimeout(portal);
    if (acceso.estado !== 'ok') {
        return C.emitir({ ok: false, credenciales: acceso.estado === 'credenciales', error: acceso.detalle });
    }
    const cookies = (await context.cookies()).filter(c => /(^|\.)sri\.gob\.ec$/.test(c.domain));
    if (!cookies.length) {
        return C.emitir({ ok: false, error: 'Se ingresó al SRI, pero no quedó ninguna cookie de sesión.' });
    }
    C.reportarProgreso(100, 'Sesión abierta (' + cookies.length + ' cookies).');
    C.emitir({ ok: true, cookies });
}

const limite = setTimeout(() => abandonar('El portal del SRI no respondió a tiempo.'), TIMEOUT_MS);

let entrada = '';
process.stdin.on('data', d => { entrada += d; });
process.stdin.on('end', async () => {
    try {
        await main(JSON.parse(entrada));
    } catch (e) {
        C.emitir({ ok: false, error: String(e.message || e).split('\n')[0] });
    } finally {
        clearTimeout(limite);
        // Cerrar el navegador NO cierra la sesión en el SRI: las cookies siguen valiendo.
        if (browser) await browser.close().catch(() => {});
        if (carpeta) fs.rmSync(carpeta, { recursive: true, force: true });
    }
});
