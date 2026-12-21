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
let _tipoCodigo = '';              // 01 factura, 03 liquidación, 04 NC, 07 retención
let _aceptarConfirmacion = false; // solo al pulsar «Enviar»
const _dialogos = [];             // ventanas del navegador vistas (para el resultado)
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
    _tipoCodigo = String(cfg.tipoCodigo || String(cfg.claveAcceso || '').substring(8, 10) || '');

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
    // Ventanas nativas del navegador (confirm/alert). Se acepta SOLO la pregunta del SRI
    // «¿está seguro de enviar la solicitud de anulación?» y solo al pulsar «Enviar»
    // (21-12-2026: Playwright las rechaza por defecto y el SRI no enviaba nada).
    page.on('dialog', async d => {
        const msg = d.message() || '';
        const esLaPregunta = _aceptarConfirmacion && d.type() === 'confirm'
            && /seguro de enviar la solicitud de anulaci/.test(C.normalizar(msg));
        _dialogos.push((esLaPregunta ? '[aceptada] ' : '[cerrada] ') + msg.substring(0, 200));
        C.debugLog('Ventana del navegador ' + d.type() + ': ' + msg.substring(0, 200));
        if (esLaPregunta) await d.accept().catch(() => {}); else await d.dismiss().catch(() => {});
    });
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
    await C.captura(page, 'paso_sesion_abierta');

    // Con la sesión ya abierta, entrar por el enlace del menú «Facturación electrónica →
    // Producción (o Pruebas) → Anulación», como el usuario. Abrir menuAnulacion.jsf directo
    // deja una página sin formulario (21-12-2026: solo la tabla vacía «Obligación Pendiente»).
    // Enlaces leídos del menú del portal el 21-12-2026.
    const ambiente = String(cfg.ambiente || String(cfg.claveAcceso || '').charAt(23) || '2');
    const pruebas = ambiente === '1';
    paso(35, `Abriendo Anulación (${pruebas ? 'Pruebas' : 'Producción'}) desde el menú del SRI...`);
    await C.ir(page, C.BASE + '/tuportal-internet/accederAplicacion.jspa?'
        + (pruebas ? 'redireccion=67&idGrupo=64' : 'redireccion=61&idGrupo=58'), 30000);
    const finRedir = Date.now() + 20000;
    while (Date.now() < finRedir && page.url().includes('accederAplicacion')) await C.pausa(500);
    if (page.url().includes('/auth/realms/')) {
        await C.captura(page, 'ERROR_pide_ingreso_en_anulacion');
        return C.emitir({ ok: false, resultado: 'no_enviada', enviado: false,
            error: 'El SRI volvió a pedir el RUC y la clave al abrir Anulación. No se reintentó para no bloquear el usuario.' });
    }

    await C.captura(page, 'paso_menu_anulacion'); // una imagen por paso: storage/sri_anulacion/{RUC}/
    paso(40, 'Abriendo la solicitud de anulación...');
    let ctx = await buscarFormulario(page, 5000);
    let aviso = null;
    if (!ctx) {
        // menuAnulacion.jsf es un MENÚ (confirmado por el usuario el 21-12-2026): el formulario
        // se abre con su primer enlace, «Solicitud de anulación de comprobantes». La tabla
        // vacía «No. | Obligación Pendiente | Período» que se ve ahí no tapa nada.
        paso(42, 'Entrando a «Solicitud de anulación de comprobantes»...');
        const fin = Date.now() + 10000;
        let clic = false;
        while (!clic && Date.now() < fin) {
            clic = await clicPorTexto(page, /^solicitud de anulacion de comprobantes/)
                || await clicPorTexto(page, /solicitud de anulaci|solicitar anulaci/);
            if (!clic) await C.pausa(700);
        }
        if (clic) ctx = await buscarFormulario(page, 15000);
        await C.captura(page, 'paso_tras_clic_solicitud');
    }
    if (!ctx) {
        // Por si el SRI muestra un aviso de obligaciones pendientes encima del formulario.
        aviso = await cerrarAvisoObligaciones(page);
        if (aviso && aviso.cerrado) ctx = await buscarFormulario(page, 10000);
    }
    if (!ctx) {
        await C.captura(page, 'ERROR_formulario_no_encontrado');
        return C.emitir({ ok: false, resultado: 'no_enviada', enviado: false,
            error: 'No se encontró el formulario «Solicitud de anulación de comprobantes» en el portal del SRI. '
                + (aviso && aviso.cerrado ? '(Se cerró un aviso de obligaciones pendientes, pero el formulario no apareció.) ' : '')
                + await describirPantalla(page) });
    }

    if (await C.detectaCaptcha(page)) {
        await C.captura(page, 'CAPTCHA');
        return C.emitir({ ok: false, resultado: 'no_enviada', enviado: false, captcha: true,
            error: 'El SRI pide un captcha en la anulación. El sistema no lo resuelve: anúlela en el portal.' });
    }

    paso(55, 'Llenando la solicitud...');
    const errLlenado = await llenarFormulario(page, ctx, cfg);
    ctx = (await buscarFormulario(page, 3000)) || ctx; // el select de tipo puede repintar el formulario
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
    const textosAntes = await textosVisibles(page); // lo que ya estaba no es la respuesta
    await C.captura(page, 'paso_antes_de_solicitar');
    await boton.click();
    await C.pausa(1500);
    await C.captura(page, 'paso_tras_solicitar');

    // «Solicitar» NO envía: el SRI muestra una pantalla de confirmación con los datos y los
    // botones «Anterior» / «Enviar» (capturas del 21-12-2026). Sin «Enviar» no se anula nada.
    paso(78, 'Confirmando la solicitud en el SRI...');
    let enviar = null;
    const finConf = Date.now() + 20000;
    while (!enviar && Date.now() < finConf) {
        for (const frame of page.frames()) {
            enviar = await ubicarBoton(frame, /^enviar$/);
            if (enviar) break;
        }
        if (!enviar) await C.pausa(700);
    }
    if (enviar) {
        // Antes de enviar: la confirmación debe mostrar la misma clave de acceso.
        const textoConf = (await Promise.all(page.frames().map(fr =>
            fr.evaluate(() => document.body ? document.body.innerText : '').catch(() => '')))).join(' ').replace(/\s+/g, '');
        if (!textoConf.includes(String(cfg.claveAcceso))) {
            await C.captura(page, 'ERROR_confirmacion_no_coincide');
            return C.emitir({ ok: false, resultado: 'no_enviada', enviado: false, valores,
                error: 'La pantalla de confirmación del SRI no muestra la clave de acceso del comprobante. No se pulsó «Enviar».' });
        }
        for (const t of await textosVisibles(page)) textosAntes.add(t);
        await C.captura(page, 'paso_confirmacion');
        _aceptarConfirmacion = true;
        await enviar.click();
        await C.pausa(1500);
        await C.captura(page, 'paso_tras_enviar');
    } else {
        C.debugLog('No apareció el botón «Enviar» tras «Solicitar»: se lee la respuesta tal cual.');
    }

    paso(85, 'Leyendo la respuesta del SRI...');
    const respuesta = await esperarRespuesta(page, textosAntes);
    await C.captura(page, 'respuesta_' + respuesta.resultado);

    paso(100, 'Respuesta del SRI recibida.');
    return C.emitir({
        ok: respuesta.resultado === 'aceptada',
        resultado: respuesta.resultado,
        enviado: true,
        valores,
        mensaje: respuesta.mensaje,
        dialogo: respuesta.dialogo || (_dialogos.length ? _dialogos.join(' | ') : null),
    });
}

// ── Formulario ────────────────────────────────────────────────────────────────

/**
 * Aviso «Obligaciones pendientes» del SRI (tabla No. | Obligación Pendiente | Período).
 * Aparece al entrar a la anulación cuando la empresa tiene declaraciones o pagos
 * pendientes y tapa el formulario hasta cerrarlo. Es informativo: se cierra con su botón
 * («Continuar», «Aceptar», «Cerrar»…) como lo haría el usuario. Nunca se pulsa nada de
 * pagar o declarar. Devuelve null si no hay aviso, o { cerrado, obligaciones }.
 */
async function cerrarAvisoObligaciones(page) {
    for (const frame of page.frames()) {
        const info = await frame.evaluate(() => {
            const norm = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .toLowerCase().replace(/\s+/g, ' ').trim();
            const vis = e => e.offsetParent !== null;
            const marca = Array.from(document.querySelectorAll('th, td, span, label, div, h1, h2, h3, legend'))
                .find(e => vis(e) && !e.children.length && /obligaci[a-z]* pendiente/.test(norm(e.textContent)));
            if (!marca) return null;
            const filas = Array.from(document.querySelectorAll('tr')).filter(vis)
                .map(tr => Array.from(tr.querySelectorAll('td')).map(td => (td.innerText || '').replace(/\s+/g, ' ').trim()).filter(Boolean).join(' '))
                .filter(t => t && !/obligaci[a-z]* pendiente/i.test(t)).slice(0, 5);
            return { obligaciones: filas };
        }).catch(() => null);
        if (!info) continue;

        await C.captura(page, 'aviso_obligaciones_pendientes');
        const preferidos = [/^continuar$/, /^aceptar$/, /^(cerrar|omitir|seguir|ok|entendido)$/, /^continuar|^aceptar/];
        const prohibido = /(pag|declar|imprim|descarg)/;
        const botones = await frame.$$('button, a.ui-button, input[type=button], input[type=submit], a[role=button], .ui-button').catch(() => []);
        const candidatos = [];
        for (const b of botones) {
            if (!(await b.isVisible().catch(() => false))) continue;
            const t = C.normalizar(await b.evaluate(n => n.value || n.textContent || n.title || '').catch(() => ''));
            if (t && !prohibido.test(t)) candidatos.push({ b, t });
        }
        let elegido = null;
        for (const rx of preferidos) {
            elegido = candidatos.find(c => rx.test(c.t));
            if (elegido) break;
        }
        if (!elegido) {
            // Diálogo de PrimeFaces: la «x» de la barra de título.
            const x = await frame.$('a.ui-dialog-titlebar-close').catch(() => null);
            if (x && await x.isVisible().catch(() => false)) elegido = { b: x, t: 'x' };
        }
        if (!elegido) return { cerrado: false, obligaciones: info.obligaciones };
        C.debugLog('Aviso de obligaciones pendientes: se pulsa «' + elegido.t + '».');
        await elegido.b.click().catch(() => {});
        await C.pausa(2000);
        return { cerrado: true, obligaciones: info.obligaciones };
    }
    return null;
}

/** Página o frame con el campo «Clave acceso»; espera hasta `ms` a que JSF lo pinte. */
async function buscarFormulario(page, ms = 20000) {
    const fin = Date.now() + ms;
    do {
        for (const frame of page.frames()) {
            const el = await campo(frame, ETIQUETAS.clave, 'input');
            if (el) return frame;
        }
        await C.pausa(700);
    } while (Date.now() < fin);
    return null;
}

/**
 * Control (input/select) de la etiqueta `etiqueta`. Tolera variaciones del texto del SRI
 * («Clave Acceso», «Clave de acceso:», «* No. Autorización», «Número de autorización»):
 * 1. etiqueta con exactamente esas palabras (sin «de», «del», «*», «:», puntos);
 * 2. etiqueta corta que contiene todas esas palabras;
 * 3. control cuyo id/name/placeholder/title las contiene (p. ej. «txtClaveAcceso»).
 */
async function campo(ctx, etiqueta, tag) {
    const handle = await ctx.evaluateHandle(([etq, tg]) => {
        const VACIAS = new Set(['de', 'del', 'la', 'el', 'los', 'las', 'al', 'y']);
        const SIN = { numero: 'no', nro: 'no', num: 'no' };
        const palabras = t => String(t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/([a-z])([A-Z])/g, '$1 $2').toLowerCase()
            .replace(/[^a-z0-9]+/g, ' ').trim().split(' ')
            .filter(w => w && !VACIAS.has(w)).map(w => SIN[w] || w);
        const buscadas = palabras(etq);
        const visible = c => c.type !== 'hidden' && c.offsetParent !== null && !c.disabled;
        const controles = Array.from(document.querySelectorAll(tg)).filter(visible);
        if (!controles.length) return null;

        const siguiente = lab => {
            if (lab.tagName === 'LABEL' && lab.htmlFor) {
                const porFor = document.getElementById(lab.htmlFor);
                if (porFor && porFor.tagName.toLowerCase() === tg && visible(porFor)) return porFor;
            }
            return controles.find(c => lab.compareDocumentPosition(c) & Node.DOCUMENT_POSITION_FOLLOWING) || null;
        };
        const etiquetas = Array.from(document.querySelectorAll('label, td, th, span, div, p, b, strong'))
            .filter(e => !e.querySelector('input, select, textarea') && (e.textContent || '').length <= 60);

        // 1 y 2: por la etiqueta visible.
        for (const exacta of [true, false]) {
            for (const lab of etiquetas) {
                const p = palabras(lab.textContent);
                if (!p.length) continue;
                const ok = exacta
                    ? p.length === buscadas.length && buscadas.every(w => p.includes(w))
                    : p.length <= buscadas.length + 3 && buscadas.every(w => p.includes(w));
                if (!ok) continue;
                const c = siguiente(lab);
                if (c) return c;
            }
        }
        // 3: por los atributos del propio control (id de JSF, name, placeholder…).
        const claves = buscadas.filter(w => w !== 'no');
        for (const c of controles) {
            const attr = [c.id, c.name, c.placeholder, c.title, c.getAttribute('aria-label')].join(' ');
            const junto = palabras(attr).join('');
            if (claves.length && claves.every(w => junto.includes(w))) return c;
        }
        return null;
    }, [etiqueta, tag]).catch(() => null);
    if (!handle) return null;
    return handle.asElement() || null;
}

/** Textos cortos visibles y cantidad de campos de la página, para el mensaje de error. */
async function describirPantalla(page) {
    const partes = [];
    for (const frame of page.frames()) {
        const d = await frame.evaluate(() => {
            const vis = e => e.offsetParent !== null;
            const textos = Array.from(document.querySelectorAll('label, h1, h2, h3, legend, th, .ui-outputlabel, .ui-panel-title'))
                .filter(vis).map(e => (e.textContent || '').replace(/\s+/g, ' ').trim())
                .filter(t => t && t.length <= 50);
            return {
                textos: Array.from(new Set(textos)).slice(0, 15),
                campos: Array.from(document.querySelectorAll('input, select')).filter(e => e.type !== 'hidden' && vis(e)).length,
                botones: Array.from(new Set(Array.from(document.querySelectorAll('button, a, input[type=button], input[type=submit], .ui-button'))
                    .filter(vis).map(e => (e.value || e.textContent || e.title || '').replace(/\s+/g, ' ').trim())
                    .filter(t => t && t.length <= 70))).slice(0, 30),
            };
        }).catch(() => null);
        if (d && (d.textos.length || d.campos)) partes.push(`${d.campos} campos; textos: ${d.textos.join(' | ') || '(ninguno)'}; botones: ${d.botones.join(' | ') || '(ninguno)'}`);
    }
    return ('Página ' + page.url().split('?')[0] + ' — ' + (partes.join(' // ') || 'sin contenido')).substring(0, 1500);
}

async function escribir(ctx, etiqueta, valor) {
    const el = await campo(ctx, etiqueta, 'input');
    if (!el) return `No se encontró el campo «${etiqueta}».`;
    await el.click({ timeout: 5000 }).catch(() => {});
    await el.fill('').catch(() => {});
    // ElementHandle no tiene pressSequentially (es de Locator): type() escribe tecla por tecla.
    await el.type(String(valor), { delay: 25 }).catch(() => {});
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
    ctx = (await buscarFormulario(page, 3000)) || ctx;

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
    const botones = await ctx.$$('button, input[type="submit"], input[type="button"], a.ui-button, a[role="button"], a').catch(() => []);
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
        // Primero enlaces y botones; un <li> o <span> que envuelve todo el menú no sirve.
        for (const sel of ['a', 'button, input[type=button], input[type=submit]', 'span, li']) {
        const els = await frame.$$(sel).catch(() => []);
        for (const e of els) {
            const t = await e.evaluate(n => n.value || n.textContent || '').catch(() => '');
            if (t.length <= 80 && regex.test(C.normalizar(t)) && await e.isVisible().catch(() => false)) {
                await e.click().catch(() => {});
                return true;
            }
        }
        }
    }
    return false;
}

const RX_ERROR = /(error|no existe|no coincide|no corresponde|incorrect|no se puede|no es posible|no puede|fuera de(l)? plazo|vencid|invalid|ya (fue|ha sido|existe|se encuentra)|rechaz|no se encontr|no registrad|requerid|obligatori|formato|debe (ingresar|seleccionar)|seleccione|no valid|no es un|no tiene)/;
const RX_EXITO = /(exito|exitosa|correctamente|se (ha )?registr|se (ha )?ingres|se (ha )?gener|se (ha )?envi|fue (registrad|ingresad|enviad|procesad)|solicitud (registrad|ingresad|enviad|generad|procesad))/;
// Texto real del SRI (21-12-2026): «La solicitud del contribuyente ha sido enviada con éxito, al
// momento el comprobante con clave de acceso … se encuentra en estado ANULADO».
const RX_ANULADO = /((se )?encuentra|fue|ha sido|qued[a-z]*|esta|se ha)( en (estado|el estado))? anulad|estado:? anulad|anulad[oa] (correctamente|exitosamente|con exito)|comprobante anulado/;
const RX_EN_ESTADO = /se encuentra en (?:el )?estado:? ([a-z ]{3,60}?)(?:[.,;]|$)/;
const RX_ENVIADA = /solicitud[a-z ]{0,30} (ha sido |fue )?(enviada|registrada|recibida|ingresada) (con exito|exitosamente|correctamente)/;
const RX_NO_ANULADO = /no (se )?(encuentra|fue|ha sido|esta|puede ser|pudo ser)( en (estado|el estado))? anulad|no anulad|sin anular/;

/**
 * Espera el mensaje del SRI tras «Solicitar» (hasta 40 s). Si aparece un diálogo de
 * confirmación (Sí / Aceptar / Confirmar), lo acepta UNA vez: es la misma solicitud que
 * el usuario ya confirmó en el sistema.
 */
/** Textos cortos visibles de la página (todas las frames), para comparar antes/después. */
async function textosVisibles(page) {
    const todos = new Set();
    for (const frame of page.frames()) {
        const t = await frame.evaluate(() => Array.from(document.querySelectorAll('span, div, p, td, li, label, h1, h2, h3, h4'))
            .filter(e => e.offsetParent !== null && !e.querySelector('div, table, ul, input, select'))
            .map(e => (e.innerText || '').replace(/\s+/g, ' ').trim()).filter(Boolean)).catch(() => []);
        t.forEach(x => todos.add(x));
    }
    return todos;
}

async function esperarRespuesta(page, textosAntes = new Set()) {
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
                    // PrimeFaces (ui-*) y RichFaces (rf-*): la anulación del SRI usa RichFaces.
                    errores: textos('.ui-messages-error, .ui-messages-fatal, .ui-message-error, .ui-growl-item-container.ui-state-error, .alert-danger, .rf-msgs-err, .rf-msg-err, .rf-msgs-ftl, .rf-msg-ftl, .rich-messages-error, .error'),
                    avisos:  textos('.ui-messages-warn, .ui-message-warn, .alert-warning, .rf-msgs-wrn, .rf-msg-wrn'),
                    info:    textos('.ui-messages-info, .ui-message-info, .ui-growl-item-container.ui-state-highlight, .alert-success, .alert-info, .rf-msgs-inf, .rf-msg-inf, .rf-msgs-ok, .rf-msg-ok'),
                    dialogos: textos('.ui-dialog .ui-dialog-content, .ui-confirm-dialog .ui-dialog-content, [role="dialog"], .rf-pp-cntr .rf-pp-cnt, .rich-mpnl-body'),
                    // Respaldo: textos cortos visibles que parezcan la respuesta (sin menús ni tablas grandes).
                    sueltos: Array.from(document.querySelectorAll('span, div, p, td, li, label, h1, h2, h3, h4')).filter(vis)
                        .filter(e => !e.querySelector('div, table, ul, input, select'))
                        .map(e => (e.innerText || '').replace(/\s+/g, ' ').trim()).filter(t => t.length >= 12 && t.length <= 300),
                };
            }).catch(() => null);
            if (!info) continue;

            // Confirmación real del SRI (21-12-2026, liquidación): recuadro verde arriba del
            // formulario, «… número de autorización … se encuentra anulado». Manda sobre todo
            // lo demás («ya se encuentra anulado» también es éxito: el comprobante quedó anulado).
            const recientes = [...info.errores, ...info.avisos, ...info.info, ...info.dialogos,
                ...info.sueltos.filter(t => !textosAntes.has(t))];
            // «… se encuentra en estado X»: ANULADO = anulado ya; otro estado (p. ej. a la espera
            // de que el receptor acepte, en notas de crédito y retenciones) = pendiente_receptor.
            const conEstado = recientes.find(t => RX_EN_ESTADO.test(normalizarSinAcentos(t)) && !RX_NO_ANULADO.test(normalizarSinAcentos(t)));
            if (conEstado) {
                const est = normalizarSinAcentos(conEstado).match(RX_EN_ESTADO)[1].trim();
                if (/^anulad/.test(est)) return { resultado: 'aceptada', mensaje: conEstado, dialogo: dialogoAceptado };
                if (RX_ENVIADA.test(normalizarSinAcentos(conEstado)) && !/autorizad/.test(est)) {
                    return { resultado: 'pendiente_receptor', mensaje: conEstado, dialogo: dialogoAceptado };
                }
            }
            const anulado = recientes.find(t => RX_ANULADO.test(normalizarSinAcentos(t)) && !RX_NO_ANULADO.test(normalizarSinAcentos(t)));
            if (anulado) return { resultado: 'aceptada', mensaje: anulado, dialogo: dialogoAceptado };
            // «Enviada con éxito» sin estado: factura (01) y liquidación (03) se anulan en el acto;
            // los demás comprobantes esperan al receptor.
            const enviada = recientes.find(t => RX_ENVIADA.test(normalizarSinAcentos(t)));
            if (enviada) {
                return { resultado: ['01', '03'].includes(String(_tipoCodigo)) ? 'aceptada' : 'pendiente_receptor', mensaje: enviada, dialogo: dialogoAceptado };
            }

            if (info.errores.length) return { resultado: 'rechazada', mensaje: info.errores.join(' | '), dialogo: dialogoAceptado };
            if (info.info.length) {
                const t = info.info.join(' | ');
                return { resultado: RX_ERROR.test(normalizarSinAcentos(t)) ? 'rechazada' : 'aceptada', mensaje: t, dialogo: dialogoAceptado };
            }
            if (info.avisos.length) return { resultado: 'rechazada', mensaje: info.avisos.join(' | '), dialogo: dialogoAceptado };

            // Por el texto: un mensaje suelto que diga claramente éxito o error.
            const norm = t => normalizarSinAcentos(t);
            const nuevos = info.sueltos.filter(t => !textosAntes.has(t));
            // Solo textos que aparecieron tras «Solicitar»: cualquier error cuenta (avisos junto al campo,
            // como «Valor requerido» o «Formato inválido», no nombran la solicitud).
            const malos = nuevos.filter(t => RX_ERROR.test(norm(t)));
            const buenos = nuevos.filter(t => RX_EXITO.test(norm(t)) && /solicitud|anulaci/.test(norm(t)));
            if (malos.length) return { resultado: 'rechazada', mensaje: Array.from(new Set(malos)).slice(0, 3).join(' | '), dialogo: dialogoAceptado };
            if (buenos.length && !info.dialogos.length) return { resultado: 'aceptada', mensaje: Array.from(new Set(buenos)).slice(0, 3).join(' | '), dialogo: dialogoAceptado };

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
    // Sin mensaje reconocible: guardar los textos de la zona del formulario (no el menú del portal).
    let cuerpo = '';
    for (const frame of page.frames()) {
        const t = await frame.evaluate(() => {
            const btn = Array.from(document.querySelectorAll('button, input[type=submit], input[type=button], a'))
                .find(b => /solicitar/i.test(b.value || b.textContent || ''));
            const zona = (btn && (btn.closest('form') || btn.parentElement)) || document.querySelector('form') || document.body;
            return (zona.innerText || '').replace(/\s+/g, ' ').trim();
        }).catch(() => '');
        if (t) cuerpo += (cuerpo ? ' // ' : '') + t;
    }
    return { resultado: 'indeterminado', mensaje: 'El SRI no mostró un mensaje reconocible. ' + cuerpo.substring(0, 900), dialogo: dialogoAceptado };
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
