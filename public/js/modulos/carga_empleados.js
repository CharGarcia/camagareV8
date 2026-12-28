/**
 * Carga de Empleados (archivo del IESS o plantilla de Excel).
 *
 * Flujo: seleccionar archivo -> "Revisar" (compara sin escribir) -> marcar ->
 * "Aplicar marcados". El archivo queda en el servidor entre ambos pasos,
 * identificado por un token que el servidor invalida al aplicar (un segundo
 * clic no aplica dos veces). Los nuevos salen marcados; las actualizaciones no:
 * el usuario decide cuáles aplicar después de ver las diferencias.
 */
(function () {
    'use strict';

    const URL_BASE = window.CE_URL_BASE || '';

    let archivoSeleccionado = null;
    let tokenCarga = null;
    let enCurso = false;
    let cupo = null; // { max, activos } o null si no hay límite

    const $ = (id) => document.getElementById(id);

    const dropzone     = $('ceDropzone');
    const inputArchivo = $('ceArchivo');
    const lblArchivo   = $('ceNombreArchivo');
    const btnValidar   = $('ceBtnValidar');
    const btnLimpiar   = $('ceBtnLimpiar');
    const btnAplicar   = $('ceBtnAplicar');
    const btnCancelar  = $('ceBtnCancelar');
    const cuerpo       = $('ceDetalleBody');
    const filtro       = $('ceFiltro');

    const panelResultado = $('cePanelResultado');
    const panelAplicado  = $('cePanelAplicado');

    // Sin permiso de escritura la vista no pinta la zona de subida.
    if (!dropzone) return;

    const TEXTO_DROPZONE = 'Arrastre el archivo aquí o haga clic para seleccionarlo';
    const BTN_APLICAR = '<i class="bi bi-check2-circle me-1"></i> Aplicar marcados (<span id="ceContador">0</span>)';

    const REGIONES = { costa: 'Costa', sierra: 'Sierra', oriente: 'Oriente', insular: 'Insular' };

    const ACCIONES = {
        nuevo:      { t: 'NUEVO',        c: 'success' },
        actualizar: { t: 'DIFERENCIAS',  c: 'primary' },
        igual:      { t: 'SIN CAMBIOS',  c: 'secondary' },
        error:      { t: 'ERROR',        c: 'danger' }
    };

    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, (c) => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[c]));

    function aviso(mensaje, tipo) {
        if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: tipo || 'info', text: mensaje, confirmButtonColor: '#0d6efd' });
        } else {
            alert(mensaje);
        }
    }

    function kpisHtml(kpis) {
        return kpis.map((k) =>
            `<div class="ce-kpi bg-${k.c} bg-opacity-10 border border-${k.c} border-opacity-25">
                <div class="ce-kpi-num text-${k.c}">${k.n}</div>
                <div class="ce-kpi-lbl text-${k.c}">${k.l}</div>
             </div>`
        ).join('');
    }

    // ── Selección de archivo ────────────────────────────────────────────────
    dropzone.addEventListener('click', () => inputArchivo.click());

    ['dragenter', 'dragover'].forEach((ev) => {
        dropzone.addEventListener(ev, (e) => {
            e.preventDefault();
            dropzone.classList.add('ce-activa');
        });
    });
    ['dragleave', 'drop'].forEach((ev) => {
        dropzone.addEventListener(ev, (e) => {
            e.preventDefault();
            dropzone.classList.remove('ce-activa');
        });
    });
    dropzone.addEventListener('drop', (e) => {
        if (e.dataTransfer.files && e.dataTransfer.files[0]) tomarArchivo(e.dataTransfer.files[0]);
    });
    inputArchivo.addEventListener('change', () => {
        if (inputArchivo.files && inputArchivo.files[0]) tomarArchivo(inputArchivo.files[0]);
    });

    function tomarArchivo(file) {
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (ext !== 'xls' && ext !== 'xlsx') {
            aviso('El archivo debe ser un Excel (.xls o .xlsx).', 'warning');
            return;
        }
        archivoSeleccionado = file;
        lblArchivo.innerHTML = '<i class="bi bi-file-earmark-excel text-success me-1"></i>' + esc(file.name);
        btnValidar.disabled = false;
        ocultarPaneles();
        descartarToken();
    }


    btnLimpiar.addEventListener('click', limpiar);
    btnCancelar.addEventListener('click', limpiar);

    function limpiar() {
        limpiarSeleccion();
        ocultarPaneles();
        descartarToken();
    }

    // La ventana «Importar» de Empleados reinicia el panel cada vez que se abre.
    window.CE_reiniciar = limpiar;

    function limpiarSeleccion() {
        archivoSeleccionado = null;
        inputArchivo.value = '';
        lblArchivo.textContent = TEXTO_DROPZONE;
        btnValidar.disabled = true;
    }

    function ocultarPaneles() {
        panelResultado.classList.add('d-none');
        panelAplicado.classList.add('d-none');
    }

    function descartarToken() {
        if (!tokenCarga) return;
        const fd = new FormData();
        fd.append('token', tokenCarga);
        fetch(`${URL_BASE}/cancelarAjax`, { method: 'POST', body: fd }).catch(() => {});
        tokenCarga = null;
    }

    // ── Paso 1: revisar ─────────────────────────────────────────────────────
    btnValidar.addEventListener('click', async () => {
        if (!archivoSeleccionado || enCurso) return;

        enCurso = true;
        descartarToken();
        ocultarPaneles();
        cargando(btnValidar, true, 'Revisando...');

        try {
            const fd = new FormData();
            fd.append('archivo', archivoSeleccionado);

            const resp = await fetch(`${URL_BASE}/validarAjax`, { method: 'POST', body: fd });
            const json = await resp.json();

            if (json.error) {
                aviso(json.error, 'error');
                return;
            }

            tokenCarga = json.token || null;
            cupo = json.cupo || null;
            pintarInforme(json.informe || {}, !!json.ok);
        } catch (e) {
            aviso('Error de conexión al revisar el archivo.', 'error');
        } finally {
            enCurso = false;
            cargando(btnValidar, false, '<i class="bi bi-search me-1"></i> Revisar archivo');
        }
    });

    function detalleFila(f) {
        if (f.error) {
            return `<div class="small text-danger">${esc(f.error)}</div>`;
        }
        let html = '';
        if (f.cambios && f.cambios.length) {
            html += '<div class="d-flex flex-wrap gap-2">' + f.cambios.map((c) =>
                `<span class="ce-cambio border rounded px-1">${esc(c.campo)}: `
                + `<span class="ce-antes">${esc(c.antes)}</span> → `
                + `<span class="ce-despues">${esc(c.despues)}</span></span>`
            ).join('') + '</div>';
        }
        (f.avisos || []).forEach((a) => {
            html += `<div class="small text-warning-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>${esc(a)}</div>`;
        });
        return html || '<span class="small text-muted">—</span>';
    }

    function pintarInforme(informe, hayToken) {
        const r = informe.resumen || {};
        const globales = informe.errores_globales || [];

        panelResultado.classList.remove('d-none');

        $('ceErroresGlobales').innerHTML = globales.length
            ? '<div class="alert alert-danger py-2 px-3 ce-msg mb-3">'
              + globales.map((e) => '<div><i class="bi bi-x-octagon-fill me-1"></i>' + esc(e) + '</div>').join('')
              + '</div>'
            : '';

        $('ceKpis').innerHTML = globales.length ? '' : kpisHtml([
            { n: r.nuevo || 0,      l: 'Nuevos',           c: 'success' },
            { n: r.actualizar || 0, l: 'Con diferencias',  c: 'primary' },
            { n: r.igual || 0,      l: 'Sin cambios',      c: 'secondary' },
            { n: r.error || 0,      l: 'Con errores',      c: 'danger' }
        ]);

        const origen = informe.formato === 'iess' ? 'archivo del IESS' : 'plantilla de Excel';
        const aplicables = (r.nuevo || 0) + (r.actualizar || 0);
        let subtitulo;
        if (globales.length) {
            subtitulo = 'El archivo no se puede procesar. Corrija lo indicado y vuelva a subirlo.';
        } else if (aplicables === 0) {
            subtitulo = `Se leyó como ${origen}. No hay nada que crear ni actualizar.`;
        } else {
            subtitulo = `Se leyó como ${origen}. Los nuevos ya están marcados; revise las diferencias `
                + 'y marque las que quiera actualizar. Solo se cambian los datos que se muestran.';
        }
        $('ceSubtituloResultado').textContent = subtitulo;

        $('ceAcciones').classList.toggle('d-none', !hayToken || !!globales.length || aplicables === 0);

        const filas = informe.filas || [];
        $('ceTablaWrap').classList.toggle('d-none', !filas.length);
        cuerpo.innerHTML = filas.map(filaHtml).join('');
        cuerpo.querySelectorAll('.ce-fecha').forEach(marcarSinFecha);
        $('ceRecortado').classList.toggle('d-none', !informe.recortado);

        const noEn = informe.no_en_archivo || [];
        $('ceNoEnArchivoWrap').classList.toggle('d-none', !noEn.length);
        $('ceNoEnArchivo').innerHTML = noEn.map((e) =>
            `<span class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning border-opacity-25 fw-normal">`
            + `${esc(e.identificacion)} — ${esc(e.nombre)}</span>`
        ).join('');

        filtro.value = '';
        actualizarContador();
    }

    /**
     * Cada empleado nuevo lleva su fecha de ingreso y su región; a uno que ya existe
     * sin periodo laboral se le puede escribir la fecha (y se marca solo al hacerlo).
     */
    function filaHtml(f) {
        const a = ACCIONES[f.accion] || ACCIONES.error;
        const esNuevo = f.accion === 'nuevo';
        const pideFecha = esNuevo || !!f.sin_periodo;
        // «Sin cambios» con fecha pendiente se marca recién cuando se escribe la fecha.
        const tipo = esNuevo ? 'nuevo' : (f.accion === 'actualizar' ? 'actualizar' : (f.sin_periodo ? 'fecha' : ''));
        const marcadoInicial = esNuevo || (tipo === 'fecha' && !!f.fecha_ingreso);
        const check = tipo
            ? `<input type="checkbox" class="form-check-input ce-sel" value="${esc(f.identificacion)}" data-accion="${tipo}" ${marcadoInicial ? 'checked' : ''}>`
            : '';
        const fecha = pideFecha
            ? `<input type="date" class="form-control shadow-none ce-fecha" data-ced="${esc(f.identificacion)}" value="${esc(f.fecha_ingreso || '')}">`
            : '<span class="small text-muted">—</span>';
        const region = esNuevo
            ? `<select class="form-select shadow-none ce-region" data-ced="${esc(f.identificacion)}">`
              + Object.keys(REGIONES).map((k) => `<option value="${k}" ${k === f.region ? 'selected' : ''}>${REGIONES[k]}</option>`).join('')
              + '</select>'
            : '<span class="small text-muted">—</span>';
        return `
            <tr data-accion="${f.accion}">
                <td class="text-center">${check}</td>
                <td class="small">${esc(f.fila)}</td>
                <td class="small fw-semibold">${esc(f.identificacion)}</td>
                <td class="small text-truncate" style="max-width:260px;" title="${esc(f.nombre)}">${esc(f.nombre)}</td>
                <td><span class="badge bg-${a.c} bg-opacity-10 text-${a.c} border border-${a.c} border-opacity-25" style="font-size:.62rem;">${a.t}</span></td>
                <td>${fecha}</td>
                <td>${region}</td>
                <td>${detalleFila(f)}</td>
            </tr>`;
    }

    /** Fecha vacía en amarillo: ese empleado quedaría sin periodo laboral. */
    function marcarSinFecha(input) {
        input.classList.toggle('ce-sin-fecha', !input.value);
        input.closest('tr').dataset.sinFecha = input.value ? '0' : '1';
    }

    cuerpo.addEventListener('input', (e) => {
        if (!e.target.classList.contains('ce-fecha')) return;
        marcarSinFecha(e.target);
        // A un existente sin periodo, escribirle la fecha lo marca (y borrarla lo desmarca).
        const chk = e.target.closest('tr').querySelector('.ce-sel[data-accion="fecha"]');
        if (chk) {
            chk.checked = !!e.target.value;
            actualizarContador();
        }
    });

    // ── Marcar / filtrar ────────────────────────────────────────────────────
    function seleccionadas() {
        return Array.from(cuerpo.querySelectorAll('.ce-sel:checked')).map((c) => c.value);
    }

    /** Nuevos marcados que no caben en el cupo de empleados activos ('' si caben todos). */
    function textoCupo() {
        if (!cupo) return '';
        const nuevos = cuerpo.querySelectorAll('.ce-sel[data-accion="nuevo"]:checked').length;
        const libres = Math.max(0, cupo.max - cupo.activos);
        if (nuevos <= libres) return '';
        const base = `El plan de la empresa permite ${cupo.max} empleados activos y ya tiene ${cupo.activos}. `;
        return base + (libres === 0
            ? `No se creará ningún empleado nuevo (marcados: ${nuevos}).`
            : `De los ${nuevos} nuevos marcados solo hay lugar para ${libres}, en el orden del archivo; desmarque los que no quiera crear.`);
    }

    function actualizarContador() {
        const n = seleccionadas().length;
        const aviCupo = $('ceCupo');
        if (aviCupo) {
            aviCupo.textContent = textoCupo();
            aviCupo.classList.toggle('d-none', !aviCupo.textContent);
        }
        const contador = $('ceContador');
        if (contador) contador.textContent = n;
        btnAplicar.disabled = !tokenCarga || n === 0;
    }

    cuerpo.addEventListener('change', (e) => {
        if (e.target.classList.contains('ce-sel')) actualizarContador();
    });

    document.querySelectorAll('[data-ce-marcar]').forEach((b) => {
        b.addEventListener('click', () => {
            const que = b.dataset.ceMarcar;
            cuerpo.querySelectorAll('.ce-sel').forEach((c) => {
                if (que === 'ninguno') c.checked = false;
                else if (c.dataset.accion === que) c.checked = true;
                else if (que === 'actualizar' && c.dataset.accion === 'fecha') {
                    c.checked = !!c.closest('tr').querySelector('.ce-fecha').value;
                }
            });
            actualizarContador();
        });
    });

    filtro.addEventListener('change', () => {
        const v = filtro.value;
        cuerpo.querySelectorAll('tr').forEach((tr) => {
            const visible = v === ''
                || (v === 'sin_fecha' ? tr.dataset.sinFecha === '1' : tr.dataset.accion === v);
            tr.classList.toggle('d-none', !visible);
        });
    });

    // ── Paso 2: aplicar ─────────────────────────────────────────────────────
    btnAplicar.addEventListener('click', async () => {
        if (!tokenCarga || enCurso) return;
        const seleccion = seleccionadas();
        if (!seleccion.length) {
            aviso('Marque al menos un empleado.', 'warning');
            return;
        }
        enCurso = true;

        try {
            const marcados = Array.from(cuerpo.querySelectorAll('.ce-sel:checked'));
            const nuevos = marcados.filter((c) => c.dataset.accion === 'nuevo').length;
            const actualizar = marcados.length - nuevos;
            const sinFecha = marcados.filter((c) => c.dataset.accion === 'nuevo'
                && !c.closest('tr').querySelector('.ce-fecha').value).length;
            const libres = cupo ? Math.max(0, cupo.max - cupo.activos) : nuevos;
            const avisoCupo = textoCupo();
            const texto = `Se crearán ${Math.min(nuevos, libres)} empleado(s) y se actualizarán ${actualizar} en la empresa activa.`
                + (avisoCupo ? ' ' + avisoCupo : '')
                + (sinFecha > 0 ? ` ${sinFecha} nuevo(s) quedarán SIN fecha de ingreso: no entrarán al rol hasta que se la ponga en la ficha.` : '')
                + (actualizar > 0 ? ' Si alguno tiene roles abiertos sin pagar, se regenerarán con los datos nuevos.' : '');

            const confirmar = typeof Swal !== 'undefined'
                ? (await Swal.fire({
                    title: '¿Aplicar los marcados?',
                    text: texto,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Sí, aplicar',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#198754'
                })).isConfirmed
                : confirm(texto);

            if (!confirmar) return;

            cargando(btnAplicar, true, 'Aplicando...');

            const fd = new FormData();
            fd.append('token', tokenCarga);
            seleccion.forEach((s) => fd.append('seleccion[]', s));
            cuerpo.querySelectorAll('.ce-fecha').forEach((i) => fd.append(`fechas[${i.dataset.ced}]`, i.value || ''));
            cuerpo.querySelectorAll('.ce-region').forEach((i) => fd.append(`regiones[${i.dataset.ced}]`, i.value));
            // El servidor invalida el token al recibirlo: no se reutiliza.
            tokenCarga = null;

            const resp = await fetch(`${URL_BASE}/aplicarAjax`, { method: 'POST', body: fd });
            const json = await resp.json();

            if (!json.ok) {
                aviso(json.error || 'No se pudo aplicar la carga.', 'error');
                return;
            }
            pintarAplicado(json.resultado || {});
            // Empleados refresca su listado al recibirlo.
            document.dispatchEvent(new CustomEvent('empleadosCargados', { detail: json.resultado || {} }));
        } catch (e) {
            aviso('Se perdió la conexión al aplicar la carga. Revise el listado de Empleados antes de volver a subir el archivo: puede que ya se haya aplicado.', 'error');
        } finally {
            enCurso = false;
            if (!btnAplicar.closest('.d-none')) {
                cargando(btnAplicar, false, BTN_APLICAR);
                actualizarContador();
            }
        }
    });

    function pintarAplicado(res) {
        panelResultado.classList.add('d-none');
        panelAplicado.classList.remove('d-none');
        cargando(btnAplicar, false, BTN_APLICAR);

        $('ceKpisAplicado').innerHTML = kpisHtml([
            { n: res.creados || 0,         l: 'Creados',      c: 'success' },
            { n: res.actualizados || 0,    l: 'Actualizados', c: 'primary' },
            { n: res.omitidos || 0,        l: 'No marcados',  c: 'secondary' },
            { n: (res.errores || []).length, l: 'Fallidos',   c: 'danger' }
        ]);

        let html = '';
        const errores = res.errores || [];
        if (errores.length) {
            html += '<div class="alert alert-danger py-2 px-3 ce-msg mb-2">'
                + '<div class="fw-semibold mb-1">Empleados que no se pudieron guardar:</div>'
                + errores.map((d) => `<div>Fila ${esc(d.fila)} — ${esc(d.identificacion)} ${esc(d.nombre)}: ${esc(d.error)}</div>`).join('')
                + '</div>';
        }
        if (res.sin_fecha > 0) {
            html += '<div class="alert alert-warning py-2 px-3 ce-msg mb-2">'
                + `<i class="bi bi-exclamation-triangle me-1"></i>${res.sin_fecha} empleado(s) se crearon sin fecha de ingreso. `
                + 'Póngasela en la pestaña Periodos de su ficha (o vuelva a subir el archivo y escríbala aquí).'
                + '</div>';
        }
        const roles = res.roles_regenerados || [];
        if (roles.length) {
            html += '<div class="alert alert-info py-2 px-3 ce-msg mb-0">'
                + '<div class="fw-semibold mb-1">Roles abiertos regenerados con los datos nuevos:</div>'
                + roles.map((r) => `<div>${esc(r)}</div>`).join('')
                + '</div>';
        }
        $('ceErroresAplicado').innerHTML = html;

        limpiarSeleccion();
    }

    function cargando(btn, activo, html) {
        btn.disabled = activo;
        btn.innerHTML = activo
            ? `<span class="spinner-border spinner-border-sm me-1"></span>${html}`
            : html;
    }
})();
