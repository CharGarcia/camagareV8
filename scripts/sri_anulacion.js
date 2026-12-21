/**
 * sri_anulacion.js — Solicita la anulación de un comprobante electrónico en el portal
 * «SRI en línea» (Facturación electrónica → Anulación), con el RUC y la clave del SRI
 * de la empresa. Lo lanza App\Services\Sri\SriAnulacionPortalService (PHP).
 * Diseño: docs/diseno/anulacion-sri-fase1.md
 *
 * Entrada (JSON por stdin):
 *   usuario, clave                 credenciales SRI (nunca se escriben en logs)
 *   tipoComprobante                texto de la opción, p. ej. 'Factura'
 *   fechaAutorizacion              'dd/mm/aaaa'
 *   claveAcceso, numeroAutorizacion (49 dígitos)
 *   identificacionReceptor, correoReceptor
 *   enviar                         false = llena el formulario, saca captura y NO pulsa
 *                                  Solicitar (prueba segura). true = envía la solicitud.
 *   debugDir, prefijo              dónde dejar capturas (fuera de public/)
 *   timeoutMs                      tope total (por defecto 150 s)
 *
 * Salida: líneas JSON (ver sri_portal_comun.js). El 'finish' trae:
 *   ok, resultado: 'aceptada' | 'rechazada' | 'indeterminado' | 'no_enviada'
 *   enviado: true si se llegó a pulsar Solicitar (si hubo error después, PHP debe
 *            tratarlo como «no sabemos si el SRI la recibió»)
 *   mensaje: texto que mostró el SRI · valores: lo que quedó escrito en el formulario
 *   credenciales_incorrectas, captcha: banderas para PHP
 *
 * No resuelve captchas: si la pantalla tiene uno, se detiene sin enviar (captcha: true).
 */

'use strict';

// Mismo navegador que la descarga del SRI (sri_scraper.js), que sí pasa el portal en
// producción: playwright-extra con el plugin stealth y sin la marca de automatización.
// Un Chromium headless «pelado» el portal lo deja colgado (21-12-2026: «no terminó en 150 s»).
const { chromium } = require('playwright-extra');
chromium.use(require('puppeteer-extra-plugin-stealth')());
const C = require('./sri_portal_comun');

const URL_ANULACION = C.BASE + '/comprobantes-electronicos-internet/pages/solicitud/anulacion/menuAnulacion.jsf';

let _browser = null;
let _page = null;
let _paso = 'Abriendo el portal del SRI'; // último paso, para decir dónde se quedó

/** Avance para PHP y, a la vez, el paso en curso (para el mensaje si se acaba el tiempo). */
function paso(pct, msg) {
    _paso = msg.replace(/\.\.\.$/, '');
    C.reportarProgreso(pct, msg);
}
let _enviado = false; // se pulsó «Solicitar»: a partir de aquí un error = indeterminado

process.on('exit', () => { if (_browser) _browser.close().catch(() => {}); });

// Etiquetas del formulario (verificado en el portal el 21-12-2026). Se buscan por texto,
// sin tildes ni mayúsculas, porque los id de JSF no son estables.
const ETIQUETAS = {
    tipo:          'tipo de comprobante',
    fecha:         'fecha autorizacion',
    clave:         'clave acceso',
    autorizacion:  'no. autorizacion',
    identificacion:'identificacion receptor',
    correo:        'correo electronico receptor',
};

async function main(cfg) {
    C.configurarCapturas(cfg.debugDir, cfg.prefijo || 'anulacion');

    paso(5, 'Abriendo el portal del SRI...');
    // En Linux (servidor) va CON ventana sobre la pantalla virtual de xvfb-run (lo pone
    // SriAnulacionPortalService), igual que la descarga. En Windows: Chrome real y sin
    // ventana, salvo cfg.headless === false (tools/sri_anulacion_prueba.php --ver).
    const enWindows = process.platform === 'win32';
    const headless = (typeof cfg.headless === 'boolean') ? cfg.headless : enWindows;
    const opciones = {
        headless,
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage',
            '--disable-gpu', '--disable-blink-features=AutomationControlled'],
    };
    if (enWindows) opciones.channel = 'chrome';
    _browser = await chromium.launch(opciones).catch(e => {
        if (!opciones.channel) throw e;
        delete opciones.channel; // sin Chrome instalado: la Chromium de Playwright
        return chromium.launch(opciones);
    });
    const context = await _browser.newContext({
        viewport: { width: 1366, height: 900 },
        extraHTTPHeaders: { 'Accept-Language': 'es-EC,es;q=0.9' },
    });
    const page = await context.newPage();
    _page = page;
    // Ninguna acción espera más de 20 s (ni 30 s una navegación): si el portal no responde,
    // falla ese paso con su nombre en vez de consumir todo el tiempo.
    page.setDefaultTimeout(20000);
    page.setDefaultNavigationTimeout(30000);

    paso(10, 'Ingresando al SRI con el RUC y la clave...');
    const acceso = await C.entrarA(page, cfg.usuario, cfg.clave, URL_ANULACION);
    if (acceso.estado === 'credenciales') {
        return C.emitir({ ok: false, resultado: 'no_enviada', enviado: false, credenciales_incorrectas: true,
            error: 'El SRI rechazó el RUC o la clave. Detalle: ' + acceso.detalle });
    }
    if (acceso.estado !== 'ok') {
        await C.captura(page, 'ERROR_navegacion');
        return C.emitir({ ok: false, resultado: 'no_enviada', enviado: false, error: acceso.detalle });
    }

    paso(40, 'Abriendo la solicitud de anulación...');
    let ctx = await buscarFormulario(page);
    if (!ctx) {
        // Puede que la pantalla muestre primero un menú: entrar a la opción de solicitud.
        await clicPorTexto(page, /solicitud de anulaci|solicitar anulaci/);
        await C.pausa(2500);
        ctx = await buscarFormulario(page);
    }
    if (!ctx) {
        await C.captura(page, 'ERROR_formulario_no_encontrado');
        return C.emitir({ ok: false, resultado: 'no_enviada', enviado: false,
            error: 'No se encontró el formulario «Solicitud de anulación de comprobantes» en el portal del SRI.' });
    }

    if (await C.detectaCaptcha(page)) {
        await C.captura(page, 'CAPTCHA');
        return C.emitir({ ok: false, resultado: 'no_enviada', enviado: false, captcha: true,
            error: 'El SRI pide un captcha en la anulación. El sistema no lo resuelve: anúlela en el portal.' });
    }

    paso(55, 'Llenando la solicitud...');
    const errLlenado = await llenarFormulario(page, ctx, cfg);
    ctx = (await buscarFormulario(page)) || ctx; // el select de tipo puede repintar el formulario
    const valores = await leerValores(ctx);
    await C.captura(page, 'formulario_lleno');

    const diferencias = compararValores(valores, cfg);
    if (errLlenado || diferencias.length) {
        return C.emitir({ ok: false, resultado: 'no_enviada', enviado: false, valores,
            error: 'No se pudo llenar la solicitud del SRI con los datos del comprobante. '
                + (errLlenado ? errLlenado + ' ' : '') + diferencias.join(' ') });
    }

    if (cfg.enviar !== true) {
        paso(100, 'Prueba sin enviar: formulario lleno, no se pulsó Solicitar.');
        return C.emitir({ ok: true, resultado: 'no_enviada', enviado: false, valores,
            mensaje: 'Prueba sin enviar: el formulario quedó lleno con los datos correctos y no se pulsó Solicitar.' });
    }

    paso(70, 'Enviando la solicitud al SRI...');
    const boton = await ubicarBoton(ctx, /^solicitar$/);
    if (!boton) {
        await C.captura(page, 'ERROR_sin_boton_solicitar');
        return C.emitir({ ok: false, resultado: 'no_enviada', enviado: false, valores,
            error: 'No se encontró el botón «Solicitar» en el portal del SRI.' });
    }
    _enviado = true;
    await boton.click();

    paso(85, 'Leyendo la respuesta del SRI...');
    const respuesta = await esperarRespuesta(page);
    await C.captura(page, 'respuesta_' + respuesta.resultado);

    paso(100, 'Respuesta del SRI recibida.');
    return C.emitir({
        ok: respuesta.resultado === 'aceptada',
        resultado: respuesta.resultado,
        enviado: true,
        valores,
        mensaje: respuesta.mensaje,
        dialogo: respuesta.dialogo || null,
    });
}

// ── Formulario ────────────────────────────────────────────────────────────────

/** Página o frame que contiene el campo «Clave acceso» del formulario; null si no está. */
async function buscarFormulario(page) {
    for (const frame of page.frames()) {
        const el = await campo(frame, ETIQUETAS.clave, 'input');
        if (el) return frame;
    }
    return null;
}

/**
 * Control (input/select) que sigue a la etiqueta cuyo texto normalizado empieza con
 * `etiqueta` (las etiquetas llevan «*» de obligatorio delante).
 */
async function campo(ctx, etiqueta, tag) {
    const handle = await ctx.evaluateHandle(([etq, tg]) => {
        const norm = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .toLowerCase().replace(/[*:]/g, '').replace(/\s+/g, ' ').trim();
        const candidatos = Array.from(document.querySelectorAll('label, td, th, span, div, p'))
            .filter(e => !e.querySelector('input, select, textarea') && norm(e.textContent) === etq);
        for (const lab of candidatos) {
            if (lab.tagName === 'LABEL' && lab.htmlFor) {
                const porFor = document.getElementById(lab.htmlFor);
                if (porFor && porFor.tagName.toLowerCase() === tg) return porFor;
            }
            // El siguiente control del tipo pedido en el orden del documento.
            const todos = Array.from(document.querySelectorAll(tg))
                .filter(c => c.type !== 'hidden' && c.offsetParent !== null);
            const sig = todos.find(c => lab.compareDocumentPosition(c) & Node.DOCUMENT_POSITION_FOLLOWING);
            if (sig) return sig;
        }
        return null;
    }, [etiqueta, tag]).catch(() => null);
    if (!handle) return null;
    const el = handle.asElement();
    return el || null;
}

async function escribir(ctx, etiqueta, valor) {
    const el = await campo(ctx, etiqueta, 'input');
    if (!el) return `No se encontró el campo «${etiqueta}».`;
    await el.click({ timeout: 5000 }).catch(() => {});
    await el.fill('').catch(() => {});
    await el.pressSequentially(String(valor), { delay: 25 }).catch(() => {});
    let actual = await el.inputValue().catch(() => '');
    if (actual.trim() !== String(valor)) {
        // Campo de solo lectura o con máscara: poner el valor y avisar el cambio.
        await el.evaluate((n, v) => {
            n.removeAttribute('readonly');
            n.value = v;
            n.dispatchEvent(new Event('input', { bubbles: true }));
            n.dispatchEvent(new Event('change', { bubbles: true }));
        }, String(valor)).catch(() => {});
    }
    await el.press('Tab').catch(() => {});
    return null;
}

async function llenarFormulario(page, ctx, cfg) {
    // 1. Tipo de comprobante (por el texto de la opción).
    const sel = await campo(ctx, ETIQUETAS.tipo, 'select');
    if (!sel) return 'No se encontró el campo «Tipo de comprobante».';
    const opciones = await sel.evaluate(s => Array.from(s.options).map(o => ({ v: o.value, t: o.textContent })));
    const buscado = C.normalizar(cfg.tipoComprobante);
    // Texto exacto → empieza con → contiene → valor = código SRI (01, 03…) como respaldo.
    // Opciones del portal (verificadas el 21-12-2026): Factura · Liquidación de compra de bienes
    // y prestación de servicios · Notas de Crédito · Notas de Débito · Guías de Remisión ·
    // Comprobante de Retención. Cada adaptador envía el texto exacto; lo demás es respaldo.
    const codigo = String(cfg.tipoCodigo || '').trim();
    const opcion = opciones.find(o => C.normalizar(o.t) === buscado)
        || opciones.find(o => C.normalizar(o.t).startsWith(buscado))
        || opciones.find(o => buscado.length >= 6 && C.normalizar(o.t).includes(buscado))
        || (codigo ? opciones.find(o => String(o.v).trim() === codigo || String(o.v).trim() === String(Number(codigo))) : null);
    if (!opcion) return `El SRI no ofrece el tipo «${cfg.tipoComprobante}». Opciones: ` + opciones.map(o => o.t.trim()).join(', ');
    await sel.selectOption(opcion.v);
    cfg._tipoElegido = opcion.t; // la relectura compara contra la opción elegida
    await C.pausa(1500); // el cambio de tipo puede repintar el formulario por AJAX
    ctx = (await buscarFormulario(page)) || ctx;

    // 2. Campos de texto. La fecha lleva un calendario: Escape lo cierra.
    const err = await escribir(ctx, ETIQUETAS.fecha, cfg.fechaAutorizacion)
        || (await page.keyboard.press('Escape').catch(() => {}), null)
        || await escribir(ctx, ETIQUETAS.clave, cfg.claveAcceso)
        || await escribir(ctx, ETIQUETAS.autorizacion, cfg.numeroAutorizacion)
        || await escribir(ctx, ETIQUETAS.identificacion, cfg.identificacionReceptor)
        || await escribir(ctx, ETIQUETAS.correo, cfg.correoReceptor);
    await page.keyboard.press('Escape').catch(() => {});
    return err;
}

async function leerValores(ctx) {
    const leer = async (etq, tag) => {
        const el = await campo(ctx, etq, tag);
        if (!el) return null;
        return tag === 'select'
            ? el.evaluate(s => (s.options[s.selectedIndex] || {}).textContent || '').catch(() => null)
            : el.inputValue().catch(() => null);
    };
    return {
        tipo:           (await leer(ETIQUETAS.tipo, 'select') || '').trim(),
        fecha:          (await leer(ETIQUETAS.fecha, 'input') || '').trim(),
        clave:          (await leer(ETIQUETAS.clave, 'input') || '').trim(),
        autorizacion:   (await leer(ETIQUETAS.autorizacion, 'input') || '').trim(),
        identificacion: (await leer(ETIQUETAS.identificacion, 'input') || '').trim(),
        correo:         (await leer(ETIQUETAS.correo, 'input') || '').trim(),
    };
}

/** Lo que quedó escrito debe ser exactamente lo que se quería enviar. */
function compararValores(v, cfg) {
    const dif = [];
    if (C.normalizar(v.tipo) !== C.normalizar(cfg._tipoElegido || cfg.tipoComprobante)) dif.push(`Tipo quedó «${v.tipo}».`);
    if (v.fecha !== cfg.fechaAutorizacion) dif.push(`Fecha quedó «${v.fecha}».`);
    if (v.clave !== cfg.claveAcceso) dif.push('La clave de acceso no quedó completa.');
    if (v.autorizacion !== cfg.numeroAutorizacion) dif.push('El número de autorización no quedó completo.');
    if (v.identificacion !== cfg.identificacionReceptor) dif.push(`Identificación quedó «${v.identificacion}».`);
    if (v.correo.toLowerCase() !== String(cfg.correoReceptor).toLowerCase()) dif.push(`Correo quedó «${v.correo}».`);
    return dif;
}

// ── Botones y respuesta ───────────────────────────────────────────────────────

async function ubicarBoton(ctx, regex) {
    const botones = await ctx.$$('button, input[type="submit"], input[type="button"], a.ui-button, a[role="button"]').catch(() => []);
    for (const b of botones) {
        const visible = await b.isVisible().catch(() => false);
        if (!visible) continue;
        const texto = await b.evaluate(n => (n.value || n.textContent || '')).catch(() => '');
        if (regex.test(C.normalizar(texto))) return b;
    }
    return null;
}

async function clicPorTexto(page, regex) {
    for (const frame of page.frames()) {
        const els = await frame.$$('a, button, span, li').catch(() => []);
        for (const e of els) {
            const t = await e.evaluate(n => n.textContent || '').catch(() => '');
            if (regex.test(C.normalizar(t)) && await e.isVisible().catch(() => false)) {
                await e.click().catch(() => {});
                return true;
            }
        }
    }
    return false;
}

const RX_ERROR = /(error|no existe|no coincide|no corresponde|incorrect|no se puede|no es posible|no puede|fuera de(l)? plazo|vencid|invalid|ya (fue|ha sido|existe|se encuentra)|rechaz|no se encontr|no registrad)/;
const RX_EXITO = /(exito|exitosa|correctamente|se (ha )?registr|se (ha )?ingres|se (ha )?gener|se (ha )?envi|fue (registrad|ingresad|enviad|procesad)|solicitud (registrad|ingresad|enviad|generad|procesad))/;

/**
 * Espera el mensaje del SRI tras «Solicitar» (hasta 40 s). Si aparece un diálogo de
 * confirmación (Sí / Aceptar / Confirmar), lo acepta UNA vez: es la misma solicitud que
 * el usuario ya confirmó en el sistema.
 */
async function esperarRespuesta(page) {
    let dialogoAceptado = null;
    const fin = Date.now() + 40000;
    while (Date.now() < fin) {
        await C.pausa(1000);
        for (const frame of page.frames()) {
            const info = await frame.evaluate(() => {
                const vis = el => el && el.offsetParent !== null;
                const textos = sel => Array.from(document.querySelectorAll(sel)).filter(vis)
                    .map(e => (e.innerText || '').trim()).filter(Boolean);
                return {
                    errores: textos('.ui-messages-error, .ui-messages-fatal, .ui-message-error, .ui-growl-item-container.ui-state-error, .alert-danger'),
                    avisos:  textos('.ui-messages-warn, .ui-message-warn, .alert-warning'),
                    info:    textos('.ui-messages-info, .ui-message-info, .ui-growl-item-container.ui-state-highlight, .alert-success, .alert-info'),
                    dialogos: textos('.ui-dialog .ui-dialog-content, .ui-confirm-dialog .ui-dialog-content, [role="dialog"]'),
                };
            }).catch(() => null);
            if (!info) continue;

            if (info.errores.length) return { resultado: 'rechazada', mensaje: info.errores.join(' | '), dialogo: dialogoAceptado };
            if (info.info.length) {
                const t = info.info.join(' | ');
                return { resultado: RX_ERROR.test(normalizarSinAcentos(t)) ? 'rechazada' : 'aceptada', mensaje: t, dialogo: dialogoAceptado };
            }
            if (info.avisos.length) return { resultado: 'rechazada', mensaje: info.avisos.join(' | '), dialogo: dialogoAceptado };

            if (info.dialogos.length) {
                const t = info.dialogos.join(' | ');
                const n = normalizarSinAcentos(t);
                if (RX_ERROR.test(n)) return { resultado: 'rechazada', mensaje: t, dialogo: dialogoAceptado };
                if (RX_EXITO.test(n)) return { resultado: 'aceptada', mensaje: t, dialogo: dialogoAceptado };
                if (!dialogoAceptado) {
                    const ok = await ubicarBoton(frame, /^(si|sí|aceptar|confirmar|continuar)$/);
                    if (ok) {
                        dialogoAceptado = t;
                        C.debugLog('Diálogo de confirmación del SRI aceptado: ' + t.substring(0, 200));
                        await C.captura(page, 'dialogo_confirmacion');
                        await ok.click().catch(() => {});
                        continue;
                    }
                }
            }
        }
    }
    const cuerpo = await page.evaluate(() => document.body.innerText).catch(() => '');
    return { resultado: 'indeterminado', mensaje: 'El SRI no mostró un mensaje reconocible. ' + cuerpo.replace(/\s+/g, ' ').substring(0, 400), dialogo: dialogoAceptado };
}

function normalizarSinAcentos(t) { return C.normalizar(t); }

// ── Arranque ──────────────────────────────────────────────────────────────────

let rawInput = '';
process.stdin.setEncoding('utf8');
process.stdin.on('data', c => { rawInput += c; });
process.stdin.on('end', () => {
    let cfg;
    try { cfg = JSON.parse(rawInput); }
    catch (e) { C.emitir({ ok: false, resultado: 'no_enviada', enviado: false, error: 'Entrada inválida.' }); process.exit(1); }

    const faltan = ['usuario', 'clave', 'tipoComprobante', 'fechaAutorizacion', 'claveAcceso',
        'numeroAutorizacion', 'identificacionReceptor', 'correoReceptor'].filter(k => !cfg[k]);
    if (faltan.length) {
        C.emitir({ ok: false, resultado: 'no_enviada', enviado: false, error: 'Faltan datos: ' + faltan.join(', ') });
        process.exit(1);
    }

    const timeoutMs = cfg.timeoutMs || 150000;
    const tid = setTimeout(async () => {
        // Antes de cortar: captura de cómo quedó la pantalla (máx. 8 s) y en qué paso iba.
        let url = '';
        try { url = _page ? _page.url().split('?')[0] : ''; } catch (e) {}
        await Promise.race([C.captura(_page, 'ERROR_tiempo_agotado'), C.pausa(8000)]).catch(() => {});
        C.emitir({ ok: false, resultado: _enviado ? 'indeterminado' : 'no_enviada', enviado: _enviado,
            error: `El portal del SRI no terminó en ${Math.round(timeoutMs / 1000)} s (se quedó en: ${_paso}`
                + (url ? `; página ${url}` : '') + ').' });
        process.exit(1);
    }, timeoutMs);

    main(cfg)
        .then(() => { clearTimeout(tid); process.exit(0); })
        .catch(async err => {
            clearTimeout(tid);
            await Promise.race([C.captura(_page, 'ERROR_excepcion'), C.pausa(8000)]).catch(() => {});
            const detalle = String((err && err.message) || err).split('\n')[0];
            C.emitir({ ok: false, resultado: _enviado ? 'indeterminado' : 'no_enviada', enviado: _enviado,
                error: `Falló el paso «${_paso}»: ${detalle}` });
            process.exit(1);
        });
});
