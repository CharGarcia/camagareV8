'use strict';

const BASE = 'https://srienlinea.sri.gob.ec';
const RECIBIDOS = BASE + '/comprobantes-electronicos-internet/pages/consultas/recibidos/comprobantesRecibidos.jsf';
// Enlace del menú del SRI «Facturación electrónica → Comprobantes recibidos».
const POR_MENU = BASE + '/tuportal-internet/accederAplicacion.jspa?redireccion=57&idGrupo=55';
const MAX_EDAD_SEG = 10 * 60;

const $ = (id) => document.getElementById(id);
const pausa = (ms) => new Promise((r) => setTimeout(r, ms));
const mostrar = (txt) => { $('resultado').textContent = txt; };

const urlDe = (c) => 'https://' + c.domain.replace(/^\./, '') + (c.path || '/');

async function limpiarCookies() {
    for (const c of await chrome.cookies.getAll({ domain: 'sri.gob.ec' })) {
        await chrome.cookies.remove({ url: urlDe(c), name: c.name });
    }
}

// Convierte una cookie de Playwright al formato de chrome.cookies.
function paraChrome(c) {
    const d = {
        url: urlDe(c), name: c.name, value: c.value, path: c.path || '/',
        secure: !!c.secure, httpOnly: !!c.httpOnly,
    };
    if (c.domain.startsWith('.')) d.domain = c.domain;
    if (c.expires > 0) d.expirationDate = c.expires;
    if (c.sameSite === 'Strict') d.sameSite = 'strict';
    else if (c.sameSite === 'None' && c.secure) d.sameSite = 'no_restriction';
    else if (c.sameSite === 'Lax') d.sameSite = 'lax';
    return d;
}

function leerSesion() {
    let s;
    try { s = JSON.parse($('sesion').value.trim()); } catch (e) { s = null; }
    if (!s || s.cmg_sesion_sri !== 1 || !Array.isArray(s.cookies)) throw new Error('Lo pegado no es una sesión válida. Vuelva a copiarla.');
    if (Date.now() / 1000 - s.creado > MAX_EDAD_SEG) throw new Error('La sesión tiene más de 10 minutos. Vuelva a ejecutar el programa.');
    const cookies = s.cookies.filter((c) => /(^|\.)sri\.gob\.ec$/.test(c.domain));
    if (!cookies.length) throw new Error('La sesión no trae cookies del SRI.');
    return cookies;
}

// Espera a que la pestaña termine de cargar y deje de redirigir. Devuelve su ruta.
async function dondeQuedo(tabId) {
    let previa = '';
    let igual = 0;
    for (let i = 0; i < 40; i++) {
        await pausa(1000);
        const t = await chrome.tabs.get(tabId);
        const ruta = t.url ? new URL(t.url).pathname : '';
        igual = (t.status === 'complete' && ruta && ruta === previa) ? igual + 1 : 0;
        previa = ruta;
        if (igual >= 3) break;
    }
    return previa;
}

const enRecibidos = (ruta) => ruta.includes('comprobantesRecibidos');
const enLogin = (ruta) => ruta.includes('/auth/realms/');

async function abrir() {
    const cookies = leerSesion();
    $('sesion').value = '';
    mostrar('Colocando la sesión…');
    await limpiarCookies();
    const fallidas = [];
    for (const c of cookies) {
        try { if (!await chrome.cookies.set(paraChrome(c))) fallidas.push(c.name); }
        catch (e) { fallidas.push(c.name); }
    }

    // En segundo plano: solo pasa al frente cuando ya se sabe dónde quedó.
    mostrar('Abriendo el SRI en segundo plano…');
    const tab = await chrome.tabs.create({ url: RECIBIDOS, active: false });
    const directa = await dondeQuedo(tab.id);
    let final = directa;
    if (!enRecibidos(directa) && !enLogin(directa)) {
        await chrome.tabs.update(tab.id, { url: POR_MENU });
        final = await dondeQuedo(tab.id);
    }

    const veredicto = enRecibidos(final)
        ? 'FUNCIONA: el SRI aceptó la sesión y abrió Comprobantes recibidos.\nFalta el último paso: haga una consulta en esa pestaña.'
        : enLogin(final)
            ? 'NO FUNCIONA: el SRI volvió a pedir el RUC y la clave.'
            : 'NO CONCLUYENTE: el SRI abrió otra pantalla.';
    mostrar(veredicto
        + '\n\nCookies: ' + cookies.length + ' (no se pudieron colocar: ' + (fallidas.join(', ') || 'ninguna') + ')'
        + '\nEntrada directa: ' + directa
        + '\nResultado final: ' + final);
    await chrome.tabs.update(tab.id, { active: true });
}

function conBoton(id, fn) {
    $(id).addEventListener('click', async () => {
        $(id).disabled = true;
        try { await fn(); } catch (e) { mostrar('Error: ' + e.message); }
        $(id).disabled = false;
    });
}

conBoton('abrir', abrir);
conBoton('cerrar', async () => { await limpiarCookies(); mostrar('Sesión del SRI cerrada en este Chrome.'); });
