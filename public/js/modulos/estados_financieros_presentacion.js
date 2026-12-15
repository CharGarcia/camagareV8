/**
 * Estados Financieros › Presentación anual (Presentación Supercias, Fase 2).
 * Paquete del año: copia fija de las cifras de los 4 estados y notas explicativas editables.
 * Vista: app/views/modulos/estados_financieros/modal_presentacion_anual.php.
 * Endpoints: {ruta}/getPresentacionesAjax, getPresentacionAjax, crearPresentacionAjax,
 * actualizarCifrasPresentacionAjax, guardarPresentacionAjax, estadoPresentacionAjax,
 * eliminarPresentacionAjax, guardarNotaPresentacionAjax, eliminarNotaPresentacionAjax,
 * moverNotaPresentacionAjax y pdfPresentacion; Documentos (Fase 3): getDocumentosPresentacionAjax,
 * guardarDocumentoPresentacionAjax y pdfDocumentoPresentacion; Firmas (Fase 4): getFirmasPresentacionAjax,
 * iniciarFirmasPresentacionAjax, correoFirmantePresentacionAjax, enviarFirmaPresentacionAjax,
 * firmarEmpresaPresentacionAjax y pdfFirmadoPresentacion; Entrega (Fase 5): getEntregaPresentacionAjax,
 * subirAdjuntoPresentacionAjax, eliminarAdjuntoPresentacionAjax, adjuntoPresentacion y zipPresentacion.
 */
(function () {
    if (window.__CMG_paPresentacion) return;
    window.__CMG_paPresentacion = true;

    const modalEl = document.getElementById('modalPresentacionAnual');
    if (!modalEl) return;

    const URL_BASE = modalEl.dataset.url;
    const PUEDE = {
        crear: modalEl.dataset.crear === '1',
        actualizar: modalEl.dataset.actualizar === '1',
        eliminar: modalEl.dataset.eliminar === '1',
    };

    let lista = [];
    let actual = null;        // detalle de la presentación abierta
    let guardando = false;
    let tokenNueva = '';      // guardado único: crear presentación
    let tokenNota = '';       // guardado único: nota nueva
    let quill = null;

    const $ = id => document.getElementById(id);
    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dinero = v => {
        const n = Number(v || 0);
        if (Math.abs(n) < 0.005) return '-';
        const t = Math.abs(n).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return n < 0 ? `(${t})` : t;
    };
    const fechaHora = v => {
        if (!v) return '';
        const s = String(v).replace('T', ' ');
        const [a, m, d] = s.substring(0, 10).split('-');
        return `${d}-${m}-${a}` + (s.length >= 19 ? ' ' + s.substring(11, 19) : '');
    };
    const aviso = (icono, texto) => (window.Swal ? Swal.fire({ icon: icono, text: texto, target: modalEl }) : alert(texto));
    const confirmar = async (texto, boton) => {
        if (!window.Swal) return confirm(texto);
        const r = await Swal.fire({ icon: 'question', text: texto, showCancelButton: true, confirmButtonText: boton, cancelButtonText: 'Cancelar', target: modalEl });
        return r.isConfirmed;
    };
    /** El servidor guarda la alineación como style; Quill la reconoce como clase ql-align-*. */
    const paraQuill = html => String(html || '').replace(/\sstyle="\s*text-align:\s*(center|right|justify)\s*;?\s*"/gi, ' class="ql-align-$1"');
    const nuevoToken = () => (typeof window.CMG_nuevoTokenGuardado === 'function' ? window.CMG_nuevoTokenGuardado() : '');

    async function pedir(accion, datos = null, get = '') {
        const opts = { headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } };
        if (datos) {
            const fd = new FormData();
            Object.entries(datos).forEach(([k, v]) => fd.append(k, v ?? ''));
            opts.method = 'POST';
            opts.body = fd;
        }
        const r = await fetch(`${URL_BASE}/${accion}${get}`, opts);
        let j;
        try { j = await r.json(); } catch (e) { throw new Error('Respuesta inesperada del servidor.'); }
        if (!j.success) throw new Error(j.error || j.mensaje || 'No se pudo completar la operación.');
        return j;
    }

    /** Desactiva un botón mientras corre la acción; una acción a la vez. */
    async function conBoton(btn, accion) {
        if (guardando) return;
        guardando = true;
        const html = btn ? btn.innerHTML : '';
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + html; }
        try {
            await accion();
        } catch (e) {
            aviso('error', e.message);
        } finally {
            guardando = false;
            if (btn) { btn.disabled = false; btn.innerHTML = html; }
        }
    }

    // ── Abrir, lista y selección ───────────────────────────────────────────
    window.PA_abrir = async function () {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        PA_cancelarNueva();
        PA_cancelarNota();
        $('pa-avisos').innerHTML = '<div class="text-muted small pb-2"><span class="spinner-border spinner-border-sm me-1"></span>Cargando…</div>';
        try {
            const j = await pedir('getPresentacionesAjax');
            if (j.sin_tablas) {
                $('pa-avisos').innerHTML = '<div class="alert alert-warning py-2 small"><i class="bi bi-database-exclamation me-1"></i>'
                    + 'Falta aplicar en la base de datos los scripts <code>database/2026-12-15_datos_societarios.sql</code> y '
                    + '<code>database/2026-12-15_presentacion_anual_eeff.sql</code>.</div>';
                $('pa-sel').disabled = true;
                if ($('pa-btn-nueva')) $('pa-btn-nueva').disabled = true;
                $('pa-vacio').classList.add('d-none');
                $('pa-detalle').classList.add('d-none');
                return;
            }
            $('pa-avisos').innerHTML = '';
            pintarLista(j.data, actual ? actual.presentacion.id : null);
        } catch (e) {
            $('pa-avisos').innerHTML = `<div class="alert alert-danger py-2 small">${esc(e.message)}</div>`;
        }
    };

    function pintarLista(datos, seleccionar) {
        lista = datos || [];
        const sel = $('pa-sel');
        sel.innerHTML = lista.map(p => `<option value="${p.id}">${p.anio} — ${p.estado === 'cerrada' ? 'Cerrada' : 'Borrador'}</option>`).join('');
        sel.disabled = !lista.length;
        if (!lista.length) {
            actual = null;
            $('pa-vacio').classList.remove('d-none');
            $('pa-detalle').classList.add('d-none');
            if ($('pa-btn-eliminar')) $('pa-btn-eliminar').classList.add('d-none');
            return;
        }
        $('pa-vacio').classList.add('d-none');
        const id = lista.some(p => String(p.id) === String(seleccionar)) ? seleccionar : lista[0].id;
        sel.value = String(id);
        PA_seleccionar(id);
    }

    window.PA_seleccionar = async function (id) {
        if (!id) return;
        PA_cancelarNota();
        PA_docCerrar();
        try {
            const j = await pedir('getPresentacionAjax', null, `?id=${encodeURIComponent(id)}`);
            pintarDetalle(j.data);
        } catch (e) {
            aviso('error', e.message);
        }
    };

    function pintarDetalle(d) {
        actual = d;
        const p = d.presentacion;
        const borrador = p.estado === 'borrador';
        $('pa-detalle').classList.remove('d-none');

        const badge = $('pa-badge-estado');
        badge.className = 'badge ' + (borrador ? 'bg-secondary' : 'bg-success');
        badge.textContent = borrador ? 'Borrador' : 'Cerrada';
        $('pa-info').textContent = (p.cifras_at ? 'Cifras del ' + fechaHora(p.cifras_at) : 'Sin cifras')
            + (p.cerrada_at ? ' · Cerrada el ' + fechaHora(p.cerrada_at) : '');

        modalEl.querySelectorAll('.pa-solo-borrador').forEach(el => el.classList.toggle('d-none', !borrador));
        modalEl.querySelectorAll('.pa-solo-cerrada').forEach(el => el.classList.toggle('d-none', borrador));
        modalEl.querySelectorAll('.pa-editable').forEach(el => { el.disabled = !borrador || !PUEDE.actualizar; });

        $('pa-nivel').value = String(p.nivel);
        $('pa-observaciones').value = p.observaciones || '';
        $('pa-primer').checked = esPrimer(p);
        pintarResumen(d);
        pintarNotas(d);
        pintarCuentas(d.cuentas || []);
        cargarDocumentos();
        cargarFirmas();
        cargarEntrega();
    }

    /** Primer ejercicio: sin la columna del año anterior. */
    function esPrimer(p) {
        return p.primer_ejercicio === true || p.primer_ejercicio === 't' || p.primer_ejercicio === 1 || p.primer_ejercicio === '1';
    }

    function pintarResumen(d) {
        const anio = Number(d.presentacion.anio);
        const primer = esPrimer(d.presentacion);
        $('pa-th-anterior').classList.toggle('d-none', primer);
        $('pa-th-anio').textContent = anio;
        $('pa-th-anterior').textContent = anio - 1;
        const esf = d.resumen.esf || {}, eri = d.resumen.eri || {};
        const fila = (txt, v, negrita) => `<tr class="${negrita ? 'fw-bold table-light' : ''}"><td>${txt}</td>`
            + `<td class="pa-num">${dinero((v || [])[0])}</td>` + (primer ? '' : `<td class="pa-num">${dinero((v || [])[1])}</td>`) + '</tr>';
        $('pa-tbody-resumen').innerHTML =
            '<tr><td colspan="3" class="small text-muted fw-bold">Estado de situación financiera</td></tr>'
            + fila('Activo', esf.activos) + fila('Pasivo', esf.pasivos) + fila('Patrimonio', esf.patrimonio)
            + fila('Pasivo y patrimonio', esf.pasivo_patrimonio, true)
            + '<tr><td colspan="3" class="small text-muted fw-bold">Estado de resultados integrales</td></tr>'
            + fila('Ingresos', eri.ingresos) + fila('Costos', eri.costos) + fila('Gastos', eri.gastos)
            + fila('Resultado del ejercicio', eri.utilidad_neta, true);

        const alertas = [];
        (primer ? [0] : [0, 1]).forEach(i => {
            const a = Number((esf.activos || [])[i] || 0), pp = Number((esf.pasivo_patrimonio || [])[i] || 0);
            if (Math.abs(a - pp) >= 0.01) {
                alertas.push(`El estado de situación de ${anio - i} no cuadra: el activo y el pasivo más patrimonio difieren en ${dinero(a - pp)}.`);
            }
        });
        if (!d.resumen.ecp_ok) alertas.push('Estado de cambios en el patrimonio: ' + (d.resumen.ecp_error || 'sin movimientos mapeados.'));
        if (!d.resumen.efe_ok) alertas.push('Estado de flujos de efectivo: ' + (d.resumen.efe_error || 'sin movimientos mapeados.'));
        $('pa-alertas').innerHTML = alertas.length
            ? '<div class="alert alert-warning py-2 small"><ul class="mb-0 ps-3">' + alertas.map(a => `<li>${esc(a)}</li>`).join('') + '</ul></div>'
            : '';
    }

    function pintarNotas(d) {
        const borrador = d.presentacion.estado === 'borrador';
        const notas = d.notas || [];
        $('pa-badge-notas').textContent = notas.length;
        const cuentas = {};
        (d.cuentas || []).forEach(c => { cuentas[c.codigo] = c.nombre; });
        $('pa-tbody-notas').innerHTML = notas.length ? notas.map((n, i) => {
            let alFinal = '';
            if (n.anexo === 'cuenta') alFinal = `Detalle de ${esc(n.cuenta_codigo)} ${esc(cuentas[n.cuenta_codigo] || '')}`;
            else if (n.anexo === 'socios') alFinal = 'Socios o accionistas';
            const acciones = !borrador ? '' : [
                PUEDE.actualizar ? `<button type="button" class="btn btn-sm btn-link p-0 me-2" title="Subir" ${i === 0 ? 'disabled' : ''} onclick="PA_moverNota(${n.id},-1)"><i class="bi bi-arrow-up"></i></button>` : '',
                PUEDE.actualizar ? `<button type="button" class="btn btn-sm btn-link p-0 me-2" title="Bajar" ${i === notas.length - 1 ? 'disabled' : ''} onclick="PA_moverNota(${n.id},1)"><i class="bi bi-arrow-down"></i></button>` : '',
                PUEDE.actualizar ? `<button type="button" class="btn btn-sm btn-link p-0 me-2" title="Editar" onclick="PA_editarNota(${n.id})"><i class="bi bi-pencil"></i></button>` : '',
                PUEDE.eliminar ? `<button type="button" class="btn btn-sm btn-link text-danger p-0" title="Eliminar" onclick="PA_eliminarNota(${n.id})"><i class="bi bi-trash"></i></button>` : '',
            ].join('');
            return `<tr><td class="text-center">${i + 1}</td><td>${esc(n.titulo)}</td><td class="small text-muted">${alFinal}</td><td class="text-end text-nowrap">${acciones}</td></tr>`;
        }).join('') : '<tr><td colspan="4" class="text-center text-muted small py-3">Sin notas.</td></tr>';
    }

    function pintarCuentas(cuentas) {
        const grupos = { esf: 'Estado de situación financiera', eri: 'Estado de resultados' };
        $('pa-nota-cuenta').innerHTML = '<option value="">— Elegir —</option>' + Object.entries(grupos).map(([k, t]) => {
            const opts = cuentas.filter(c => c.estado === k)
                .map(c => `<option value="${esc(c.codigo)}">${' '.repeat((c.nivel - 2) * 3)}${esc(c.codigo)} ${esc(c.nombre)}</option>`).join('');
            return opts ? `<optgroup label="${t}">${opts}</optgroup>` : '';
        }).join('');
    }

    // ── Crear presentación ────────────────────────────────────────────────
    window.PA_nueva = function () {
        tokenNueva = nuevoToken(); // un formulario nuevo = una clave de guardado
        $('pa-btn-nueva').classList.add('d-none');
        $('pa-form-nueva').classList.replace('d-none', 'd-flex');
    };

    window.PA_cancelarNueva = function () {
        if (!$('pa-form-nueva')) return;
        $('pa-form-nueva').classList.replace('d-flex', 'd-none');
        $('pa-btn-nueva').classList.remove('d-none');
    };

    window.PA_crear = function () {
        const anio = $('pa-nueva-anio').value;
        if (lista.some(p => String(p.anio) === String(anio))) {
            aviso('info', `Ya existe la presentación de ${anio}. Ábrala de la lista.`);
            return;
        }
        return conBoton($('pa-btn-crear'), async () => {
            $('pa-avisos').innerHTML = '<div class="alert alert-info py-2 small"><span class="spinner-border spinner-border-sm me-1"></span>'
                + 'Calculando los estados de ' + esc(anio) + ($('pa-nueva-primer').checked ? '' : ' y ' + esc(anio - 1)) + '… puede tardar unos segundos.</div>';
            try {
                const j = await pedir('crearPresentacionAjax', { anio, nivel: $('pa-nueva-nivel').value, primer_ejercicio: $('pa-nueva-primer').checked ? 1 : 0, token_guardado: tokenNueva });
                PA_cancelarNueva();
                tokenNueva = '';
                pintarLista(j.lista, j.id);
                aviso('success', j.mensaje);
            } finally {
                $('pa-avisos').innerHTML = '';
            }
        });
    };

    // ── Acciones de la presentación ───────────────────────────────────────
    window.PA_pdf = function () {
        if (!actual) return;
        const url = `${URL_BASE}/pdfPresentacion?id=${encodeURIComponent(actual.presentacion.id)}`;
        if (typeof window.CMG_pdfDocumento === 'function') window.CMG_pdfDocumento(url);
        else window.open(url);
    };

    window.PA_actualizarCifras = async function () {
        if (!actual || guardando) return;
        if (!await confirmar('Se volverán a tomar las cifras de la contabilidad de hoy. Las notas no cambian. ¿Continuar?', 'Actualizar cifras')) return;
        return conBoton($('pa-btn-cifras'), async () => {
            const j = await pedir('actualizarCifrasPresentacionAjax', { id: actual.presentacion.id });
            pintarDetalle(j.data);
            aviso('success', j.mensaje);
        });
    };

    window.PA_guardarDatos = function () {
        if (!actual) return;
        return conBoton($('pa-btn-datos'), async () => {
            const j = await pedir('guardarPresentacionAjax', {
                id: actual.presentacion.id, nivel: $('pa-nivel').value, observaciones: $('pa-observaciones').value,
                primer_ejercicio: $('pa-primer').checked ? 1 : 0,
            });
            pintarDetalle(j.data);
            aviso('success', j.mensaje);
        });
    };

    window.PA_estado = async function (estado) {
        if (!actual || guardando) return;
        const texto = estado === 'cerrada'
            ? 'Al cerrar la presentación, sus cifras y notas ya no cambian (se puede reabrir). ¿Cerrarla?'
            : '¿Reabrir la presentación para modificarla?'
              + (firmas && firmas.iniciado ? ' Se ANULARÁN las firmas ya hechas y los enlaces enviados: habrá que volver a firmar.' : '');
        if (!await confirmar(texto, estado === 'cerrada' ? 'Cerrar' : 'Reabrir')) return;
        return conBoton(null, async () => {
            const j = await pedir('estadoPresentacionAjax', { id: actual.presentacion.id, estado });
            pintarLista(j.lista, actual.presentacion.id);
            aviso('success', j.mensaje);
        });
    };

    window.PA_eliminar = async function () {
        if (!actual || guardando) return;
        if (!await confirmar(`¿Eliminar la presentación de ${actual.presentacion.anio} con sus notas?`, 'Eliminar')) return;
        return conBoton($('pa-btn-eliminar'), async () => {
            const j = await pedir('eliminarPresentacionAjax', { id: actual.presentacion.id });
            actual = null;
            pintarLista(j.lista, null);
            aviso('success', j.mensaje);
        });
    };

    // ── Notas ─────────────────────────────────────────────────────────────
    function editor() {
        if (!quill && window.Quill) {
            quill = new Quill('#pa-quill', {
                theme: 'snow',
                placeholder: 'Texto de la nota…',
                modules: {
                    toolbar: [
                        [{ header: [3, 4, false] }],
                        ['bold', 'italic', 'underline'],
                        [{ list: 'ordered' }, { list: 'bullet' }],
                        [{ align: [] }],
                        ['clean'],
                    ],
                },
            });
        }
        return quill;
    }

    function abrirEditor(n) {
        const q = editor();
        $('pa-nota-id').value = n ? n.id : 0;
        $('pa-nota-titulo').value = n ? n.titulo : '';
        $('pa-nota-anexo').value = n && n.anexo ? n.anexo : '';
        $('pa-nota-cuenta').value = n && n.cuenta_codigo ? n.cuenta_codigo : '';
        PA_anexoCambio();
        // El HTML ya viene depurado por el servidor.
        if (q) q.root.innerHTML = paraQuill(n && n.contenido ? n.contenido : '');
        else $('pa-quill').innerHTML = '<div class="alert alert-warning small m-0">No se pudo cargar el editor de texto. Revise su conexión.</div>';
        $('pa-editor').classList.remove('d-none');
        bootstrap.Tab.getOrCreateInstance($('pa-tab-notas')).show();
        $('pa-nota-titulo').focus();
    }

    window.PA_nuevaNota = function () {
        tokenNota = nuevoToken();
        abrirEditor(null);
    };

    window.PA_editarNota = function (id) {
        const n = (actual?.notas || []).find(x => Number(x.id) === Number(id));
        if (n) abrirEditor(n);
    };

    window.PA_cancelarNota = function () {
        if ($('pa-editor')) $('pa-editor').classList.add('d-none');
        if ($('pa-nota-id')) $('pa-nota-id').value = 0;
    };

    window.PA_anexoCambio = function () {
        $('pa-nota-cuenta-caja').classList.toggle('d-none', $('pa-nota-anexo').value !== 'cuenta');
    };

    window.PA_guardarNota = function () {
        if (!actual) return;
        const q = editor();
        const id = Number($('pa-nota-id').value || 0);
        return conBoton($('pa-btn-nota'), async () => {
            const j = await pedir('guardarNotaPresentacionAjax', {
                id,
                id_presentacion: actual.presentacion.id,
                titulo: $('pa-nota-titulo').value,
                contenido: q ? q.root.innerHTML : '',
                anexo: $('pa-nota-anexo').value,
                cuenta_codigo: $('pa-nota-anexo').value === 'cuenta' ? $('pa-nota-cuenta').value : '',
                token_guardado: id === 0 ? tokenNota : '',
            });
            // Se cierra el editor antes de soltar el botón: el siguiente clic no crea otra nota.
            PA_cancelarNota();
            tokenNota = '';
            pintarDetalle(j.data);
            aviso('success', j.mensaje);
        });
    };

    window.PA_moverNota = function (id, direccion) {
        if (!actual) return;
        return conBoton(null, async () => {
            const j = await pedir('moverNotaPresentacionAjax', { id, id_presentacion: actual.presentacion.id, direccion });
            pintarDetalle(j.data);
        });
    };

    window.PA_eliminarNota = async function (id) {
        if (!actual || guardando) return;
        const n = (actual.notas || []).find(x => Number(x.id) === Number(id));
        if (!await confirmar(`¿Eliminar la nota «${n ? n.titulo : ''}»?`, 'Eliminar')) return;
        return conBoton(null, async () => {
            const j = await pedir('eliminarNotaPresentacionAjax', { id, id_presentacion: actual.presentacion.id });
            if (Number($('pa-nota-id').value) === Number(id)) PA_cancelarNota();
            pintarDetalle(j.data);
            aviso('success', j.mensaje);
        });
    };

    // ── Documentos (Fase 3): gerencia, comisario, acta de la junta y nómina ─────
    let docs = null;          // respuesta de getDocumentosPresentacionAjax
    let quillDoc = null;

    function editorDoc() {
        if (!quillDoc && window.Quill) {
            quillDoc = new Quill('#pa-doc-quill', {
                theme: 'snow',
                placeholder: 'Use «Generar texto base» o escriba el documento…',
                modules: {
                    toolbar: [
                        [{ header: [3, 4, false] }],
                        ['bold', 'italic', 'underline'],
                        [{ list: 'ordered' }, { list: 'bullet' }],
                        [{ align: [] }],
                        ['clean'],
                    ],
                },
            });
        }
        return quillDoc;
    }

    async function cargarDocumentos() {
        const tb = $('pa-tbody-docs');
        if (!actual || !tb) return;
        tb.innerHTML = '<tr><td colspan="4" class="text-muted small"><span class="spinner-border spinner-border-sm me-1"></span>Cargando…</td></tr>';
        try {
            const j = await pedir('getDocumentosPresentacionAjax', null, `?id_presentacion=${encodeURIComponent(actual.presentacion.id)}`);
            $('pa-docs-sin-tablas').classList.toggle('d-none', !j.sin_tablas);
            if (j.sin_tablas) { docs = null; tb.innerHTML = ''; return; }
            docs = j.data;
            pintarDocumentos();
        } catch (e) {
            tb.innerHTML = `<tr><td colspan="4" class="text-danger small">${esc(e.message)}</td></tr>`;
        }
    }

    function pintarDocumentos() {
        const borrador = docs.estado === 'borrador';
        $('pa-tbody-docs').innerHTML = docs.documentos.map(d => {
            let estado;
            if (!d.aplica) estado = '<span class="text-muted">No aplica (sin comisario)</span>';
            else if (!d.existe) estado = '<span class="badge bg-light text-secondary border">Sin generar</span>';
            else estado = '<span class="badge bg-success bg-opacity-10 text-success border border-success">Guardado</span>'
                + `<div class="text-muted" style="font-size:.7rem">${esc(fechaHora(d.updated_at))}</div>`;
            const [a, m, dd] = String(d.datos.fecha || '').split('-');
            const acciones = !d.aplica ? '' :
                `<button type="button" class="btn btn-sm btn-outline-primary py-0" onclick="PA_docAbrir('${d.tipo}')" title="${borrador ? 'Editar' : 'Ver'}">`
                + `<i class="bi ${borrador ? 'bi-pencil' : 'bi-eye'}"></i></button> `
                + (d.existe ? `<button type="button" class="btn btn-sm btn-outline-danger py-0" onclick="PA_docPdf('${d.tipo}')" title="PDF"><i class="bi bi-file-earmark-pdf"></i></button>` : '');
            return `<tr><td>${esc(d.nombre)}</td><td>${d.existe && dd ? `${dd}-${m}-${a}` : ''}</td><td>${estado}</td><td class="text-end">${acciones}</td></tr>`;
        }).join('');
    }

    const docPorTipo = tipo => (docs ? docs.documentos.find(d => d.tipo === tipo) : null);
    const valor = (id, v) => { const el = $(id); if (el) el.value = v ?? ''; };

    window.PA_docAbrir = function (tipo) {
        const d = docPorTipo(tipo);
        if (!d) return;
        $('pa-doc-tipo').value = tipo;
        $('pa-doc-titulo').textContent = d.nombre;
        modalEl.querySelectorAll('.pa-doc-campo').forEach(el => el.classList.toggle('d-none', el.dataset.tipo !== tipo));
        const x = d.datos || {};
        valor('pa-doc-fecha', x.fecha);
        valor('pa-doc-ciudad', x.ciudad);
        valor('pa-doc-participacion', x.participacion);
        valor('pa-doc-impuesto', x.impuesto);
        valor('pa-doc-reserva', x.reserva_pct);
        valor('pa-doc-dividendos', x.dividendos);
        valor('pa-doc-com-nombre', x.nombre);
        valor('pa-doc-com-id', x.identificacion);
        valor('pa-doc-junta', x.tipo_junta || 'universal');
        valor('pa-doc-convocatoria', x.convocatoria || 'primera');
        valor('pa-doc-hora', x.hora || '10:00');
        valor('pa-doc-lugar', x.lugar);
        valor('pa-doc-presidente', x.presidente);
        valor('pa-doc-secretario', x.secretario);
        valor('pa-doc-presidente-id', x.presidente_id);
        valor('pa-doc-secretario-id', x.secretario_id);
        if (tipo === 'acta_junta') pintarAsistentes(x.asistentes || []);
        if (tipo === 'informe_gerencia') PA_docDestino();
        PA_docJuntaCambio();

        const q = editorDoc();
        if (q) {
            q.root.innerHTML = paraQuill(d.contenido || '');
            q.enable(docs.estado === 'borrador' && PUEDE.actualizar);
        }
        const borrador = docs.estado === 'borrador';
        modalEl.querySelectorAll('#pa-doc-editor .pa-editable').forEach(el => { el.disabled = !borrador || !PUEDE.actualizar; });
        $('pa-btn-doc-pdf').classList.toggle('d-none', !d.existe);
        $('pa-doc-editor').classList.remove('d-none');
        $('pa-doc-editor').scrollIntoView({ behavior: 'smooth', block: 'start' });
    };

    window.PA_docCerrar = function () {
        const ed = $('pa-doc-editor');
        if (ed) ed.classList.add('d-none');
    };

    function pintarAsistentes(asistentes) {
        const presentes = new Map(asistentes.map(a => [Number(a.id_socio), a.representado_por || '']));
        const total = docs.socios.reduce((s, x) => s + Number(x.capital || 0), 0);
        $('pa-doc-asistentes').innerHTML = docs.socios.length ? docs.socios.map(s => `
            <tr>
                <td class="text-center"><input type="checkbox" class="form-check-input pa-editable pa-doc-asiste" data-id="${s.id}" ${presentes.has(Number(s.id)) ? 'checked' : ''} onchange="PA_docQuorum()"></td>
                <td>${esc(s.nombre)} <span class="text-muted">${esc(s.identificacion)}</span></td>
                <td class="pa-num">${dinero(s.capital)}</td>
                <td class="pa-num">${total > 0 ? (Number(s.capital) * 100 / total).toFixed(2) : ''}</td>
                <td class="p-0"><input type="text" class="form-control form-control-sm border-0 pa-editable pa-doc-repr" data-id="${s.id}" maxlength="200"
                    style="padding:0 4px;height:24px;font-size:.78rem" placeholder="(asiste personalmente)" value="${esc(presentes.get(Number(s.id)) || '')}"></td>
            </tr>`).join('')
            : '<tr><td colspan="5" class="text-muted small">No hay socios activos. Regístrelos en Datos societarios.</td></tr>';
        PA_docQuorum();
    }

    /** Capital presente y si alcanza para el tipo de junta (lo valida de nuevo el servidor). */
    window.PA_docQuorum = function () {
        if (!docs) return;
        const total = docs.socios.reduce((s, x) => s + Number(x.capital || 0), 0);
        let presente = 0;
        modalEl.querySelectorAll('.pa-doc-asiste:checked').forEach(ch => {
            const s = docs.socios.find(x => Number(x.id) === Number(ch.dataset.id));
            if (s) presente += Number(s.capital || 0);
        });
        const pct = total > 0 ? presente * 100 / total : 0;
        const junta = $('pa-doc-junta').value;
        const conv = $('pa-doc-convocatoria').value;
        const ok = junta === 'universal' ? pct >= 99.9999 : (conv === 'segunda' || pct > 50);
        const req = junta === 'universal' ? 'universal: todo el capital' : (conv === 'primera' ? 'primera convocatoria: más del 50 %' : 'segunda convocatoria: con los presentes');
        $('pa-doc-quorum').innerHTML = `— capital presente ${pct.toFixed(2)} % (${req}) `
            + (ok ? '<i class="bi bi-check-circle-fill text-success"></i>' : '<i class="bi bi-exclamation-triangle-fill text-danger"></i>');
    };

    window.PA_docJuntaCambio = function () {
        const caja = $('pa-doc-convocatoria-caja');
        if (caja && $('pa-doc-tipo').value === 'acta_junta') caja.classList.toggle('d-none', $('pa-doc-junta').value !== 'ordinaria');
        PA_docQuorum();
    };

    /** Vista previa del destino de utilidades (el servidor la recalcula y valida al guardar). */
    window.PA_docDestino = function () {
        if (!docs) return;
        const r2 = v => (typeof window.CMG_r2 === 'function' ? window.CMG_r2(v) : Math.round((Number(v) + Number.EPSILON) * 100) / 100);
        const u = Number(docs.utilidad || 0);
        const dist = r2(u - Number($('pa-doc-participacion').value || 0) - Number($('pa-doc-impuesto').value || 0));
        const res = dist > 0 ? r2(dist * Number($('pa-doc-reserva').value || 0) / 100) : 0;
        const div = Number($('pa-doc-dividendos').value || 0);
        $('pa-doc-destino').innerHTML = `<i class="bi bi-calculator me-1"></i>Resultado del ejercicio <strong>${dinero(u)}</strong>`
            + (u > 0 ? ` · a distribuir ${dinero(dist)} · reserva legal ${dinero(res)} · dividendos ${dinero(div)} · `
                + `<strong>utilidades acumuladas ${dinero(r2(dist - res - div))}</strong>` : ' (pérdida: no hay utilidades que distribuir)');
    };
    ['pa-doc-participacion', 'pa-doc-impuesto', 'pa-doc-reserva', 'pa-doc-dividendos'].forEach(id => {
        const el = $(id);
        if (el) el.addEventListener('input', () => PA_docDestino());
    });

    function datosDoc(tipo) {
        const d = { fecha: $('pa-doc-fecha').value, ciudad: $('pa-doc-ciudad').value };
        if (tipo === 'informe_gerencia') {
            Object.assign(d, { participacion: $('pa-doc-participacion').value, impuesto: $('pa-doc-impuesto').value,
                reserva_pct: $('pa-doc-reserva').value, dividendos: $('pa-doc-dividendos').value });
        } else if (tipo === 'informe_comisario') {
            Object.assign(d, { nombre: $('pa-doc-com-nombre').value, identificacion: $('pa-doc-com-id').value });
        } else if (tipo === 'acta_junta') {
            Object.assign(d, {
                tipo_junta: $('pa-doc-junta').value, convocatoria: $('pa-doc-convocatoria').value, hora: $('pa-doc-hora').value,
                lugar: $('pa-doc-lugar').value, presidente: $('pa-doc-presidente').value, secretario: $('pa-doc-secretario').value,
                presidente_id: $('pa-doc-presidente-id').value, secretario_id: $('pa-doc-secretario-id').value,
                asistentes: [...modalEl.querySelectorAll('.pa-doc-asiste:checked')].map(ch => ({
                    id_socio: Number(ch.dataset.id),
                    representado_por: (modalEl.querySelector(`.pa-doc-repr[data-id="${ch.dataset.id}"]`) || {}).value || '',
                })),
            });
        }
        return d;
    }

    /** Guarda el documento; con regenerar redacta de nuevo el texto con los datos (reemplaza lo escrito). */
    window.PA_docGuardar = async function (regenerar) {
        const tipo = $('pa-doc-tipo').value;
        const d = docPorTipo(tipo);
        if (!d || !actual || guardando) return;
        const q = editorDoc();
        const texto = q ? q.getText().trim() : '';
        if (regenerar && texto !== '' && !(await confirmar('Se reemplazará el texto actual por el texto base con los datos de arriba. ¿Continuar?', 'Generar'))) return;
        await conBoton($(regenerar ? 'pa-btn-doc-generar' : 'pa-btn-doc-guardar'), async () => {
            const j = await pedir('guardarDocumentoPresentacionAjax', {
                id_presentacion: actual.presentacion.id,
                tipo,
                datos: JSON.stringify(datosDoc(tipo)),
                contenido: regenerar ? '' : (q ? q.root.innerHTML : ''),
                regenerar: regenerar ? '1' : '0',
            });
            docs = j.data;
            pintarDocumentos();
            PA_docAbrir(tipo);
            aviso('success', j.mensaje);
        });
    };

    window.PA_docPdf = function (tipo) {
        tipo = tipo || $('pa-doc-tipo').value;
        if (!actual || !tipo) return;
        const d = docPorTipo(tipo);
        if (!d || !d.existe) { aviso('info', 'Primero genere y guarde el documento.'); return; }
        window.CMG_pdfDocumento(`${URL_BASE}/pdfDocumentoPresentacion?id_presentacion=${encodeURIComponent(actual.presentacion.id)}&tipo=${encodeURIComponent(tipo)}`);
    };

    // ── Firmas (Fase 4) ───────────────────────────────────────────────────
    let firmas = null;   // respuesta de getFirmasPresentacionAjax

    async function cargarFirmas() {
        if (!actual || !$('pa-pane-firmas')) return;
        try {
            const j = await pedir('getFirmasPresentacionAjax', null, `?id_presentacion=${encodeURIComponent(actual.presentacion.id)}`);
            $('pa-firmas-sin-tablas').classList.toggle('d-none', !j.sin_tablas);
            firmas = j.sin_tablas ? null : j.data;
            pintarFirmas();
        } catch (e) {
            aviso('error', e.message);
        }
    }

    function pintarFirmas() {
        const cerrada = !!firmas && firmas.estado_presentacion === 'cerrada';
        $('pa-firmas-borrador').classList.toggle('d-none', !firmas || cerrada);
        $('pa-firmas-iniciar').classList.toggle('d-none', !cerrada || firmas.iniciado);
        $('pa-firmas-proceso').classList.toggle('d-none', !firmas || !firmas.iniciado);
        const badge = $('pa-badge-firmas');
        if (!firmas || !firmas.iniciado) { badge.classList.add('d-none'); return; }

        const hechas = firmas.archivos.reduce((s, a) => s + a.hechas, 0);
        const req = firmas.archivos.reduce((s, a) => s + a.requeridas, 0);
        badge.classList.remove('d-none');
        badge.className = 'badge ms-1 ' + (hechas >= req ? 'bg-success' : 'bg-warning text-dark');
        badge.textContent = `${hechas}/${req}`;

        $('pa-tbody-firma-docs').innerHTML = firmas.archivos.map(a => `
            <tr><td>${esc(a.nombre)}</td>
                <td class="text-center"><span class="badge ${a.hechas >= a.requeridas ? 'bg-success' : 'bg-warning text-dark'}">${a.hechas} de ${a.requeridas}</span></td>
                <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger py-0" title="PDF${a.hechas ? ' firmado' : ''}" onclick="PA_firmaPdf('${a.documento}')"><i class="bi bi-file-earmark-pdf"></i></button></td></tr>`).join('');

        const puede = PUEDE.actualizar;
        $('pa-tbody-firmantes').innerHTML = firmas.firmantes.map(f => {
            const docs = f.documentos.map(d => `<span class="badge ${d.firmado ? 'bg-success' : 'bg-light text-secondary border'} me-1" title="${d.firmado ? 'Firmado' : 'Por firmar'}">${esc(d.nombre)}</span>`).join('');
            let estado = f.estado === 'firmado'
                ? `<span class="badge bg-success">Firmado</span><div class="text-muted" style="font-size:.7rem">${esc(fechaHora(f.firmado_at))}</div>`
                : (f.bloqueado ? '<span class="badge bg-danger">Bloqueado</span><div class="text-muted" style="font-size:.7rem">Reenvíe el enlace</div>'
                    : `<span class="badge bg-warning text-dark">Pendiente</span>` + (f.envios ? `<div class="text-muted" style="font-size:.7rem">Enviado ${esc(fechaHora(f.enviado_at))}</div>` : ''));
            const pendiente = f.estado === 'pendiente';
            const correo = puede && pendiente
                ? `<div class="input-group input-group-sm"><input type="email" class="form-control" id="pa-firma-correo-${f.id}" value="${esc(f.correo || '')}" maxlength="150" style="height:26px;font-size:.75rem">`
                  + `<button class="btn btn-outline-secondary py-0" type="button" title="Guardar correo" onclick="PA_firmaCorreo(${f.id})"><i class="bi bi-check-lg"></i></button></div>`
                : esc(f.correo || '');
            let acc = '';
            if (puede && pendiente) {
                if (f.es_representante && firmas.firma_empresa) {
                    acc += `<button type="button" class="btn btn-sm btn-outline-primary py-0" id="pa-btn-firma-emp-${f.id}" title="Firmar con la firma electrónica de la empresa" onclick="PA_firmaEmpresa(${f.id})"><i class="bi bi-pen"></i></button> `;
                }
                acc += `<button type="button" class="btn btn-sm btn-outline-info py-0" id="pa-btn-firma-env-${f.id}" title="Enviar enlace de firma por correo" onclick="PA_firmaEnviar(${f.id})"><i class="bi bi-envelope"></i></button> `;
                if (f.enlace) acc += `<button type="button" class="btn btn-sm btn-outline-secondary py-0" title="Copiar enlace de firma" onclick="PA_firmaCopiar(${f.id})"><i class="bi bi-link-45deg"></i></button>`;
            }
            return `<tr><td><strong>${esc(f.nombre)}</strong> <span class="text-muted">${esc(f.identificacion)}</span>`
                + `${f.es_representante ? ' <span class="badge bg-info bg-opacity-10 text-info border border-info">Representante</span>' : ''}`
                + `<div class="text-muted" style="font-size:.72rem">${esc(f.cargos)}</div></td>`
                + `<td>${docs}</td><td>${correo}</td><td>${estado}</td><td class="text-end text-nowrap">${acc}</td></tr>`;
        }).join('');

        const nombres = new Map(firmas.firmantes.map(f => [Number(f.id), f.nombre]));
        const docsN = new Map(firmas.archivos.map(a => [a.documento, a.nombre]));
        $('pa-tbody-firmas').innerHTML = firmas.firmas.length ? firmas.firmas.map(x => {
            const cn = (String(x.cert_sujeto || '').match(/CN=([^,]+)/) || [])[1] || '';
            return `<tr><td class="text-nowrap">${esc(fechaHora(x.created_at))}</td><td>${esc(docsN.get(x.documento) || x.documento)}</td>`
                + `<td>${esc(nombres.get(Number(x.id_firmante)) || '')}</td><td>${x.metodo === 'empresa' ? 'Firma de la empresa' : 'Enlace'}</td>`
                + `<td title="${esc(x.cert_sujeto)} | Emisor: ${esc(x.cert_emisor)} | Serie: ${esc(x.cert_serie)}">${esc(cn)}</td><td>${esc(x.ip || '')}</td></tr>`;
        }).join('') : '<tr><td colspan="6" class="text-muted small">Todavía no hay firmas.</td></tr>';
    }

    window.PA_firmasIniciar = async function () {
        if (!actual || guardando) return;
        if (!await confirmar('Se generarán los PDF que se van a firmar con el contenido actual de la presentación y sus documentos. ¿Iniciar las firmas?', 'Iniciar')) return;
        return conBoton($('pa-btn-iniciar-firmas'), async () => {
            const j = await pedir('iniciarFirmasPresentacionAjax', { id_presentacion: actual.presentacion.id });
            firmas = j.data;
            pintarFirmas();
            aviso('success', j.mensaje);
        });
    };

    window.PA_firmaCorreo = function (id) {
        if (!actual) return;
        return conBoton(null, async () => {
            const j = await pedir('correoFirmantePresentacionAjax', { id_presentacion: actual.presentacion.id, id_firmante: id, correo: $(`pa-firma-correo-${id}`).value });
            firmas = j.data;
            pintarFirmas();
        });
    };

    window.PA_firmaEnviar = async function (id) {
        if (!actual || guardando) return;
        const f = firmas.firmantes.find(x => x.id === id);
        const correo = ($(`pa-firma-correo-${id}`) || {}).value || '';
        if (f && correo.trim() !== (f.correo || '')) {
            aviso('info', 'Guarde primero el correo con el visto (✓).');
            return;
        }
        if (!await confirmar(`¿Enviar a ${f ? f.nombre : ''} (${correo}) el enlace para firmar sus documentos?`, 'Enviar')) return;
        return conBoton($(`pa-btn-firma-env-${id}`), async () => {
            const j = await pedir('enviarFirmaPresentacionAjax', { id_presentacion: actual.presentacion.id, id_firmante: id });
            firmas = j.data;
            pintarFirmas();
            aviso('success', j.mensaje);
        });
    };

    window.PA_firmaEmpresa = async function (id) {
        if (!actual || guardando) return;
        const f = firmas.firmantes.find(x => x.id === id);
        if (!await confirmar(`Se firmarán los documentos de ${f ? f.nombre : 'el representante'} con la firma electrónica de la empresa. ¿Continuar?`, 'Firmar')) return;
        return conBoton($(`pa-btn-firma-emp-${id}`), async () => {
            const j = await pedir('firmarEmpresaPresentacionAjax', { id_presentacion: actual.presentacion.id, id_firmante: id });
            firmas = j.data;
            pintarFirmas();
            aviso('success', j.mensaje);
        });
    };

    window.PA_firmaCopiar = async function (id) {
        const f = firmas && firmas.firmantes.find(x => x.id === id);
        if (!f || !f.enlace) return;
        try {
            await navigator.clipboard.writeText(f.enlace);
            aviso('success', 'Enlace copiado. Compártalo solo con ' + f.nombre + ': con él se firma en su nombre.');
        } catch (e) {
            if (window.Swal) Swal.fire({ icon: 'info', title: 'Enlace de firma', input: 'text', inputValue: f.enlace, target: modalEl });
        }
    };

    window.PA_firmaPdf = function (documento) {
        if (!actual) return;
        window.CMG_pdfDocumento(`${URL_BASE}/pdfFirmadoPresentacion?id_presentacion=${encodeURIComponent(actual.presentacion.id)}&documento=${encodeURIComponent(documento)}`);
    };

    // ── Entrega (Fase 5) ──────────────────────────────────────────────────
    let entrega = null;
    const ESTADOS_ENTREGA = {
        firmado: ['bg-success', 'Firmado'],
        firmas_pendientes: ['bg-warning text-dark', 'Firmas pendientes'],
        sin_firmas: ['bg-info text-dark', 'Generado sin firmar'],
        falta: ['bg-danger', 'Falta'],
        no_aplica: ['bg-light text-secondary border', 'No aplica'],
        adjunto: ['bg-success', 'Subido'],
        opcional: ['bg-light text-secondary border', 'Opcional'],
    };

    async function cargarEntrega() {
        if (!actual || !$('pa-pane-entrega')) return;
        try {
            const j = await pedir('getEntregaPresentacionAjax', null, `?id_presentacion=${encodeURIComponent(actual.presentacion.id)}`);
            $('pa-entrega-sin-tablas').classList.toggle('d-none', !j.sin_tablas);
            entrega = j.sin_tablas ? null : j.data;
            pintarEntrega();
        } catch (e) {
            aviso('error', e.message);
        }
    }

    function pintarEntrega() {
        const tb = $('pa-tbody-entrega');
        $('pa-btn-zip').disabled = !entrega || entrega.estado_presentacion !== 'cerrada';
        $('pa-btn-zip').title = entrega && entrega.estado_presentacion !== 'cerrada' ? 'Cierre la presentación para descargar el ZIP' : '';
        if (!entrega) { tb.innerHTML = ''; $('pa-tbody-adjuntos').innerHTML = ''; return; }
        tb.innerHTML = entrega.items.map(i => {
            const [cls, txt] = ESTADOS_ENTREGA[i.estado] || ['bg-secondary', i.estado];
            return `<tr><td>${esc(i.nombre)}</td><td><span class="badge ${cls}">${txt}</span></td><td class="small">${esc(i.detalle)}</td></tr>`;
        }).join('');
        $('pa-tbody-adjuntos').innerHTML = entrega.adjuntos.length ? entrega.adjuntos.map(a => `
            <tr><td>${esc(a.nombre)}${a.descripcion ? ': ' + esc(a.descripcion) : ''}</td>
                <td class="small">${esc(a.archivo)} <span class="text-muted">(${(a.tamano / 1048576).toFixed(2)} MB)</span></td>
                <td class="small">${esc(fechaHora(a.created_at))}</td>
                <td class="text-end text-nowrap">
                    <button type="button" class="btn btn-sm btn-outline-danger py-0" title="Ver PDF" onclick="PA_adjPdf(${a.id})"><i class="bi bi-file-earmark-pdf"></i></button>
                    ${PUEDE.eliminar ? `<button type="button" class="btn btn-sm btn-outline-secondary py-0" title="Eliminar" onclick="PA_adjEliminar(${a.id})"><i class="bi bi-trash"></i></button>` : ''}
                </td></tr>`).join('')
            : '<tr><td colspan="4" class="text-muted small">Sin adjuntos.</td></tr>';
    }

    window.PA_adjTipo = function () {
        $('pa-adj-desc-caja').classList.toggle('d-none', $('pa-adj-tipo').value !== 'otro');
    };

    window.PA_adjSubir = async function () {
        if (!actual || guardando) return;
        const input = $('pa-adj-archivo');
        if (!input.files.length) { aviso('info', 'Seleccione el archivo PDF.'); return; }
        const existe = entrega && entrega.adjuntos.some(a => a.tipo === 'auditoria_externa');
        if ($('pa-adj-tipo').value === 'auditoria_externa' && existe
            && !await confirmar('Ya hay un informe de auditoría externa. El nuevo lo reemplazará. ¿Continuar?', 'Reemplazar')) return;
        return conBoton($('pa-btn-adj'), async () => {
            const fd = new FormData();
            fd.append('id_presentacion', actual.presentacion.id);
            fd.append('tipo', $('pa-adj-tipo').value);
            fd.append('descripcion', $('pa-adj-desc').value);
            fd.append('archivo', input.files[0]);
            const r = await fetch(`${URL_BASE}/subirAdjuntoPresentacionAjax`, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } });
            let j;
            try { j = await r.json(); } catch (e) { throw new Error('Respuesta inesperada del servidor (¿el archivo pasa del límite?).'); }
            if (!j.success) throw new Error(j.error || 'No se pudo subir el archivo.');
            entrega = j.data;
            pintarEntrega();
            input.value = '';
            $('pa-adj-desc').value = '';
            aviso('success', j.mensaje);
        });
    };

    window.PA_adjEliminar = async function (id) {
        if (guardando || !await confirmar('¿Eliminar este adjunto? Ya no irá en el ZIP.', 'Eliminar')) return;
        return conBoton(null, async () => {
            const j = await pedir('eliminarAdjuntoPresentacionAjax', { id });
            entrega = j.data;
            pintarEntrega();
            aviso('success', j.mensaje);
        });
    };

    window.PA_adjPdf = function (id) {
        window.CMG_pdfDocumento(`${URL_BASE}/adjuntoPresentacion?id=${encodeURIComponent(id)}`);
    };

    window.PA_zip = async function () {
        if (!actual) return;
        const pend = entrega ? entrega.items.filter(i => ['falta', 'firmas_pendientes', 'sin_firmas'].includes(i.estado)) : [];
        if (pend.length && !await confirmar('Hay documentos sin firmar o pendientes (' + pend.map(i => i.nombre).join(', ')
            + '). El ZIP los incluye como están y los anota en el índice. ¿Descargar igual?', 'Descargar')) return;
        window.CMG_descargar(`${URL_BASE}/zipPresentacion?id=${encodeURIComponent(actual.presentacion.id)}`);
    };
})();
