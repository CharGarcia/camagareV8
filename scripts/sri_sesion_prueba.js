/**
 * PRUEBA (no la usa ningún módulo): ingresa al portal del SRI y devuelve las cookies de la
 * sesión abierta, para comprobar si el SRI las acepta en OTRO navegador y OTRA conexión.
 *
 * Lo lanza tools/sri_sesion_prueba.php. Recibe por stdin {usuario, clave, debugDir, prefijo}.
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
const TIMEOUT_MS = 150000;

let browser = null;
let carpeta = null; // carpeta personal temporal del navegador (solo Linux)

async function main(cfg) {
    C.configurarCapturas(cfg.debugDir, cfg.prefijo || 'sesion');
    const enWindows = process.platform === 'win32';
    const opciones = {
        headless: enWindows, // en Linux va con ventana sobre xvfb-run, igual que la anulación
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage',
            '--disable-gpu', '--disable-blink-features=AutomationControlled'],
    };
    if (enWindows) {
        opciones.channel = 'chrome';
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
    const page = await context.newPage();
    page.setDefaultTimeout(20000);
    page.setDefaultNavigationTimeout(30000);

    const acceso = await C.entrarA(page, cfg.usuario, cfg.clave, URL_RECIBIDOS);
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

const limite = setTimeout(() => {
    C.emitir({ ok: false, error: 'El portal del SRI no respondió a tiempo.' });
    if (browser) browser.close().catch(() => {});
}, TIMEOUT_MS);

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
