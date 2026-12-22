'use strict';

/**
 * CaMaGaRe — Descarga SRI (background service worker)
 * Recibe las claves del content script y las envía al sistema (endpoint del agente,
 * autenticado por token). El fetch sale del service worker, que con host_permissions
 * no tiene restricción CORS.
 */

chrome.runtime.onMessage.addListener((msg, sender, sendResponse) => {
    if (msg && msg.tipo === 'ping') {
        sendResponse({ ok: true, version: chrome.runtime.getManifest().version });
        return;
    }
    if (msg && msg.tipo === 'abrir_sri') {
        abrirSri(sender.tab, !!msg.respaldo).then(sendResponse, (e) => sendResponse({ ok: false, error: e.message }));
        return true;
    }
    if (msg && msg.tipo === 'registrar') {
        registrar(msg.claves).then(sendResponse);
        return true; // respuesta asíncrona
    }
    if (msg && msg.tipo === 'registrarXmls') {
        registrarXmls(msg.items).then(sendResponse);
        return true;
    }
    if (msg && msg.tipo === 'clavesPendientes') {
        clavesPendientes(msg.claves).then(sendResponse);
        return true;
    }
    if (msg && msg.tipo === 'login_pendiente') {
        pedirLoginPendiente().then(sendResponse);
        return true;
    }
    if (msg && msg.tipo === 'cerrar_sesion') {
        // La pestaña la cierra la extensión: window.close() solo vale en ventanas abiertas por una página.
        cerrarSesion().then((r) => {
            sendResponse(r);
            if (sender.tab) chrome.tabs.remove(sender.tab.id).catch(() => {});
        });
        return true;
    }
});

// ── Abrir el SRI con la sesión que ya inició el sistema ─────────────────────────
const SRI = 'https://srienlinea.sri.gob.ec';
const URL_RECIBIDOS = SRI + '/comprobantes-electronicos-internet/pages/consultas/recibidos/comprobantesRecibidos.jsf';
// Enlace del menú del SRI «Facturación electrónica → Comprobantes recibidos».
const URL_POR_MENU = SRI + '/tuportal-internet/accederAplicacion.jspa?redireccion=57&idGrupo=55';

const pausa = (ms) => new Promise((r) => setTimeout(r, ms));
const enRecibidos = (ruta) => ruta.includes('comprobantesRecibidos');
const enLogin = (ruta) => ruta.includes('/auth/realms/');

/**
 * Recoge la sesión del SRI que abrió el sistema, la coloca en este navegador y carga
 * Comprobantes recibidos en una pestaña de fondo, que pasa al frente cuando está lista.
 * Si no hay sesión (o respaldo = true), abre el SRI a la vista y content_login.js ingresa
 * como siempre. Antes se cierra la sesión que hubiera, que puede ser de otra empresa.
 */
async function abrirSri(pestanaSistema, respaldo) {
    const cookies = respaldo ? null : await tomarSesionSri();
    await cerrarSesion();
    await chrome.storage.local.remove(['cmg_ir', 'cmg_login_intento']);
    if (cookies) {
        for (const c of cookies) {
            try { await chrome.cookies.set(cookieParaChrome(c)); } catch (e) {}
        }
    }

    const donde = pestanaSistema
        ? { windowId: pestanaSistema.windowId, index: pestanaSistema.index + 1, openerTabId: pestanaSistema.id }
        : {};
    const tab = await chrome.tabs.create({ ...donde, url: URL_RECIBIDOS, active: !cookies });
    if (!cookies) return { ok: true, modo: 'respaldo' };

    let ruta = await dondeQuedo(tab.id);
    if (ruta === null) return { ok: false, error: 'Se cerró la pestaña del SRI.' };
    if (!enRecibidos(ruta) && !enLogin(ruta)) {
        await chrome.tabs.update(tab.id, { url: URL_POR_MENU });
        ruta = await dondeQuedo(tab.id);
        if (ruta === null) return { ok: false, error: 'Se cerró la pestaña del SRI.' };
    }
    // Llegue o no a la pantalla, la pestaña se muestra: nadie se queda esperando.
    await chrome.tabs.update(tab.id, { active: true });
    return { ok: true, modo: enRecibidos(ruta) ? 'directo' : 'respaldo' };
}

// Espera a que la pestaña cargue y deje de redirigir. Devuelve su ruta, o null si la cerraron.
async function dondeQuedo(tabId) {
    let previa = '';
    let iguales = 0;
    for (let i = 0; i < 40; i++) {
        await pausa(500);
        let t;
        try { t = await chrome.tabs.get(tabId); } catch (e) { return null; }
        const ruta = t.url ? new URL(t.url).pathname : '';
        if (t.status === 'complete' && enRecibidos(ruta)) return ruta;
        iguales = (t.status === 'complete' && ruta && ruta === previa) ? iguales + 1 : 0;
        previa = ruta;
        if (iguales >= 4) break;
    }
    return previa;
}

// Sesión lista en el sistema: se entrega una sola vez. null si no hay.
async function tomarSesionSri() {
    try {
        const cfg = await chrome.storage.local.get(['servidorUrl', 'agenteToken']);
        if (!cfg.agenteToken) return null;
        const base = (cfg.servidorUrl || 'https://erp.camagare.com.ec').replace(/\/+$/, '');
        const resp = await fetch(`${base}/modulos/descargas_sri/agenteTomarSesionSriAjax`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ agente_token: cfg.agenteToken }).toString(),
        });
        const data = await resp.json();
        const cookies = ((data && data.ok && data.cookies) || []).filter((c) => /(^|\.)sri\.gob\.ec$/.test(c.domain));
        return cookies.length ? cookies : null;
    } catch (e) {
        return null;
    }
}

// Convierte una cookie del navegador del servidor al formato de chrome.cookies.
function cookieParaChrome(c) {
    const d = {
        url: 'https://' + c.domain.replace(/^\./, '') + (c.path || '/'),
        name: c.name, value: c.value, path: c.path || '/',
        secure: !!c.secure, httpOnly: !!c.httpOnly,
    };
    if (c.domain.startsWith('.')) d.domain = c.domain;
    if (c.expires > 0) d.expirationDate = c.expires;
    if (c.sameSite === 'Strict') d.sameSite = 'strict';
    else if (c.sameSite === 'Lax') d.sameSite = 'lax';
    else if (c.sameSite === 'None' && c.secure) d.sameSite = 'no_restriction';
    return d;
}

// Cierra la sesión del SRI eliminando sus cookies (igual que el scraper forzaba un login limpio).
async function cerrarSesion() {
    try {
        const cookies = await chrome.cookies.getAll({ domain: 'sri.gob.ec' });
        for (const c of cookies) {
            const host = c.domain.startsWith('.') ? c.domain.slice(1) : c.domain;
            const url = (c.secure ? 'https://' : 'http://') + host + (c.path || '/');
            try { await chrome.cookies.remove({ url, name: c.name }); } catch (e) {}
        }
        return { ok: true };
    } catch (e) {
        return { ok: false, error: e.message };
    }
}

// Pide al sistema las credenciales de la empresa marcada como "descarga pendiente".
async function pedirLoginPendiente() {
    try {
        const cfg = await chrome.storage.local.get(['servidorUrl', 'agenteToken']);
        if (!cfg.agenteToken) return { ok: false };
        const base = (cfg.servidorUrl || 'https://erp.camagare.com.ec').replace(/\/+$/, '');

        const body = new URLSearchParams();
        body.set('agente_token', cfg.agenteToken);

        const resp = await fetch(`${base}/modulos/descargas_sri/agenteLoginPendienteAjax`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
        });
        const data = await resp.json().catch(() => null);
        if (data && data.ok) return { ok: true, ruc: data.ruc, clave: data.clave };
        return { ok: false, error: (data && data.error) || ('Respuesta del servidor HTTP ' + resp.status) };
    } catch (e) {
        return { ok: false, error: 'No se pudo contactar al servidor: ' + e.message };
    }
}

/**
 * Pregunta al sistema cuáles de estas claves faltan por registrar, para bajar
 * del portal solo el XML de esas. Si falla, devuelve null y quien llama decide
 * (se descargan todas, como antes) para no perder comprobantes por un error de red.
 */
async function clavesPendientes(claves) {
    try {
        const cfg = await chrome.storage.local.get(['servidorUrl', 'agenteToken']);
        if (!cfg.agenteToken) return { ok: false, error: 'Falta configurar el token en la extensión.' };
        const base = (cfg.servidorUrl || 'https://erp.camagare.com.ec').replace(/\/+$/, '');

        const body = new URLSearchParams();
        body.set('agente_token', cfg.agenteToken);
        body.set('claves', JSON.stringify(claves));

        const resp = await fetch(`${base}/modulos/descargas_sri/agenteClavesPendientesAjax`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
        });
        const data = await resp.json().catch(() => null);
        if (!data || !data.ok) return { ok: false, error: (data && data.error) || 'Respuesta inválida.' };
        return { ok: true, pendientes: data.pendientes || [] };
    } catch (e) {
        return { ok: false, error: e.message };
    }
}

/**
 * Envía los comprobantes con su XML ya descargado del portal. Va por lotes porque
 * los XML pesan y una sola petición con cientos de comprobantes se pasaría de los
 * límites de POST del servidor. Los totales de cada lote se acumulan.
 */
async function registrarXmls(items) {
    try {
        const cfg = await chrome.storage.local.get(['servidorUrl', 'agenteToken']);
        if (!cfg.agenteToken) return { ok: false, error: 'Falta configurar el token en la extensión.' };
        const base = (cfg.servidorUrl || 'https://erp.camagare.com.ec').replace(/\/+$/, '');

        // Lotes acotados por cantidad y por tamaño (~3 MB de XML por petición).
        const MAX_ITEMS = 15;
        const MAX_BYTES = 3 * 1024 * 1024;
        const lotes = [];
        let actual = [];
        let bytes = 0;
        for (const it of items) {
            const size = (it.xml || '').length;
            if (actual.length && (actual.length >= MAX_ITEMS || bytes + size > MAX_BYTES)) {
                lotes.push(actual);
                actual = [];
                bytes = 0;
            }
            actual.push(it);
            bytes += size;
        }
        if (actual.length) lotes.push(actual);

        const total = {
            total_encontrados: 0, total_nuevos: 0, total_existentes: 0,
            total_ignorados: 0, total_errores: 0,
        };

        for (const lote of lotes) {
            const body = new URLSearchParams();
            body.set('agente_token', cfg.agenteToken);
            body.set('xmls', JSON.stringify(lote));

            const resp = await fetch(`${base}/modulos/descargas_sri/agenteRegistrarXmlsAjax`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
            });

            const data = await resp.json().catch(() => null);
            if (!data) return { ok: false, error: 'Respuesta inválida del servidor (HTTP ' + resp.status + ').' };
            if (!data.ok) return { ok: false, error: data.error || 'El servidor rechazó la solicitud.' };

            for (const k of Object.keys(total)) total[k] += (data[k] || 0);
        }

        return { ok: true, data: total };
    } catch (e) {
        return { ok: false, error: e.message };
    }
}

async function registrar(claves) {
    try {
        const cfg = await chrome.storage.local.get(['servidorUrl', 'agenteToken']);
        if (!cfg.agenteToken) return { ok: false, error: 'Falta configurar el token en la extensión.' };
        const base = (cfg.servidorUrl || 'https://erp.camagare.com.ec').replace(/\/+$/, '');

        const body = new URLSearchParams();
        body.set('agente_token', cfg.agenteToken);
        body.set('claves', JSON.stringify(claves));

        const resp = await fetch(`${base}/modulos/descargas_sri/agenteRegistrarClavesAjax`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
        });

        const data = await resp.json().catch(() => null);
        if (!data) return { ok: false, error: 'Respuesta inválida del servidor (HTTP ' + resp.status + ').' };
        if (!data.ok) return { ok: false, error: data.error || 'El servidor rechazó la solicitud.' };
        return { ok: true, data };
    } catch (e) {
        return { ok: false, error: e.message };
    }
}
