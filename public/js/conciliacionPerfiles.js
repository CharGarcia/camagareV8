/**
 * Config › Perfiles de mapeo de cobros bancarios (config/conciliacion-perfiles, nivel 3).
 * Catálogo global: cada perfil describe cómo leer el extracto de un banco y lo eligen
 * todas las empresas en modulos/conciliacion-cobros.
 */
(function () {
    'use strict';

    const state = {
        perfiles: {}, // id -> perfil
        orden: { col: 'nombre_banco', dir: 'ASC' },
    };

    function esc(v) {
        return String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function fmtMoney(v) {
        return '$' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function fmtDate(v) {
        if (!v) return '—';
        const d = new Date(String(v).substring(0, 10) + 'T00:00:00');
        if (isNaN(d.getTime())) return v;
        return d.toLocaleDateString('es-EC', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }

    /** d-m-Y H:i:s (estándar del sistema). */
    function fmtDateTime(v) {
        if (!v) return '—';
        const m = String(v).match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/);
        return m ? `${m[3]}-${m[2]}-${m[1]} ${m[4]}:${m[5]}:${m[6]}` : v;
    }

    function esActivo(p) {
        return p.activo === true || p.activo === 't' || p.activo === 1 || p.activo === '1';
    }

    function alertError(titulo, mensaje) {
        if (window.Swal) {
            Swal.fire({ icon: 'error', title: titulo, text: mensaje || 'Error desconocido.' });
        } else {
            alert(titulo + ': ' + (mensaje || 'Error desconocido.'));
        }
    }

    function alertOk(titulo) {
        if (window.Swal) {
            Swal.fire({ icon: 'success', title: titulo, timer: 1500, showConfirmButton: false });
        }
    }

    async function confirmar(texto) {
        if (window.Swal) {
            const r = await Swal.fire({ icon: 'warning', title: '¿Confirmar?', text: texto, showCancelButton: true, confirmButtonText: 'Sí', cancelButtonText: 'Cancelar' });
            return r.isConfirmed;
        }
        return confirm(texto);
    }

    async function getJson(action, params) {
        const qs = new URLSearchParams(Object.assign({ action }, params || {}));
        const resp = await fetch(`${CP_URL}?${qs}`, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        return resp.json();
    }

    async function postJson(action, payload) {
        const resp = await fetch(`${CP_URL}?action=${action}`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify(payload || {}),
        });
        return resp.json();
    }

    async function postForm(action, formData) {
        const resp = await fetch(`${CP_URL}?action=${action}`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData,
        });
        return resp.json();
    }

    const CP = window.CP = {};
    const $ = (id) => document.getElementById(id);

    /** Columnas del mapeo Excel (id del input: cp-map-{campo}-col). */
    const CAMPOS_EXCEL = ['fecha', 'descripcion', 'monto', 'referencia', 'descripcion_extra', 'tipo'];

    /** Mapeo Excel tal como se guarda en conciliacion_perfiles.mapeo_columnas (ver ConciliacionImportService::normalizarFilaExcel). */
    function mapeoExcel() {
        const mapeo = {};
        CAMPOS_EXCEL.forEach((campo) => {
            const col = $(`cp-map-${campo}-col`).value;
            if (col !== '') mapeo[campo] = { col: parseInt(col, 10) };
        });
        const tipoCredito = $('cp-map-tipo-credito-excel').value.trim();
        if (tipoCredito) mapeo.tipo_credito = tipoCredito;
        return Object.assign(mapeo, mapeoSalidas('EXCEL'));
    }

    /**
     * Entradas y salidas para Conciliación Bancaria (ver ConciliacionImportService::MODOS_SALIDAS).
     * Sin modo, el formato solo lee créditos y no se guarda ninguna de estas claves.
     */
    function mapeoSalidas(tipoArchivo) {
        const m = {};
        const modo = $('cp-map-modo-salidas').value;
        if (!modo) return m;
        m.modo_salidas = modo;
        const tipoDebito = $('cp-map-tipo-debito').value.trim();
        if (modo === 'tipo' && tipoDebito) m.tipo_debito = tipoDebito;
        if (tipoArchivo === 'EXCEL') {
            const deb = $('cp-map-debito-col').value;
            if (modo === 'columna_debito' && deb !== '') m.debito = { col: parseInt(deb, 10) };
            const saldo = $('cp-map-saldo-col').value;
            if (saldo !== '') m.saldo = { col: parseInt(saldo, 10) };
        } else if (modo === 'seccion') {
            const ini = $('cp-map-seccion-debito-inicio').value.trim();
            const fin = $('cp-map-seccion-debito-fin').value.trim();
            if (ini) m.seccion_debito_inicio = ini;
            if (fin) m.seccion_debito_fin = fin;
        }
        return m;
    }

    function leeSalidas(p) {
        return !!((p.mapeo_columnas || {}).modo_salidas);
    }

    // ── Listado ──────────────────────────────────────────────────────────────

    CP.render = function () {
        const filtro = ($('cp-buscar').value || '').trim().toLowerCase();
        const { col, dir } = state.orden;
        const valor = (p) => {
            if (col === 'activo') return esActivo(p) ? '1' : '0';
            return String(p[col] ?? '').toLowerCase();
        };
        const filas = Object.values(state.perfiles)
            .filter((p) => !filtro || `${p.nombre_perfil} ${p.nombre_banco || 'genérico'} ${p.tipo_archivo}`.toLowerCase().includes(filtro))
            .sort((a, b) => {
                const r = valor(a).localeCompare(valor(b), 'es') || a.nombre_perfil.localeCompare(b.nombre_perfil, 'es') || (b.id - a.id);
                return dir === 'DESC' ? -r : r;
            });

        const tbody = $('cp-tbody');
        if (!filas.length) {
            tbody.innerHTML = '<tr><td colspan="4" class="text-center py-5 text-muted"><i class="bi bi-bank fs-3 d-block mb-2"></i>No hay perfiles registrados.</td></tr>';
            return;
        }

        tbody.innerHTML = filas.map((p) => `
            <tr class="perfil-row" role="button" tabindex="0" data-id="${p.id}">
                <td>${esc(p.nombre_banco || 'Genérico')}</td>
                <td>${esc(p.nombre_perfil)}</td>
                <td>${p.tipo_archivo === 'PDF' ? 'PDF' : 'Excel / CSV'}${leeSalidas(p) ? ' <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25" title="Lee entradas y salidas: se puede usar al cargar el estado de cuenta en Conciliación Bancaria">Entradas y salidas</span>' : ''}</td>
                <td class="text-center">${esActivo(p) ? '<span class="badge bg-success">Activo</span>' : '<span class="badge bg-secondary">Inactivo</span>'}</td>
            </tr>
        `).join('');
    };

    CP.recargar = async function () {
        const json = await getJson('listar');
        if (!json.ok) {
            alertError('No se pudo cargar el listado', json.error);
            return;
        }
        CP.setPerfiles(json.data);
    };

    CP.setPerfiles = function (lista) {
        state.perfiles = {};
        (lista || []).forEach((p) => { state.perfiles[p.id] = p; });
        CP.render();
    };

    // ── Modal ────────────────────────────────────────────────────────────────

    /** PDF: bloque del extracto donde están los créditos (ver ConciliacionImportService::parsearPdf). */
    function seccionesPdf() {
        const s = {};
        const inicio = $('cp-map-seccion-inicio').value.trim();
        const fin = $('cp-map-seccion-fin').value.trim();
        if (inicio) s.seccion_inicio = inicio;
        if (fin) s.seccion_fin = fin;
        return s;
    }

    CP.abrirModal = function (id) {
        $('cp-form').reset();
        $('cp-id').value = '';
        $('cp-preview-box').textContent = '— Sin previsualización aún —';
        $('cp-auditoria').textContent = '';

        const p = id ? state.perfiles[id] : null;
        $('cp-modal-titulo').innerHTML = p
            ? '<i class="bi bi-pencil"></i> Editar perfil de mapeo'
            : '<i class="bi bi-plus-circle"></i> Nuevo perfil de mapeo';
        $('cp-btn-eliminar').style.display = p ? '' : 'none';
        $('cp-btn-guardar').innerHTML = p ? '<i class="bi bi-check-lg"></i> Guardar' : '<i class="bi bi-check-lg"></i> Crear';

        if (p) {
            $('cp-id').value = p.id;
            $('cp-nombre').value = p.nombre_perfil;
            $('cp-banco').value = p.id_banco || '';
            $('cp-tipo').value = p.tipo_archivo;
            $('cp-separador').value = p.separador_decimal || '.';
            $('cp-fila-inicio').value = p.fila_inicio || 0;
            $('cp-formato-fecha').value = p.formato_fecha || 'd/m/Y';
            $('cp-activo').value = esActivo(p) ? '1' : '0';

            const mapeo = p.mapeo_columnas || {};
            if (p.tipo_archivo === 'PDF') {
                $('cp-map-regex-linea').value = mapeo.regex_linea || '';
                $('cp-map-tipo-credito').value = mapeo.tipo_credito || '';
                $('cp-map-seccion-inicio').value = mapeo.seccion_inicio || '';
                $('cp-map-seccion-fin').value = mapeo.seccion_fin || '';
            } else {
                CAMPOS_EXCEL.forEach((campo) => {
                    $(`cp-map-${campo}-col`).value = mapeo[campo] ? (mapeo[campo].col ?? '') : '';
                });
                $('cp-map-tipo-credito-excel').value = mapeo.tipo_credito || '';
            }
            $('cp-map-modo-salidas').value = mapeo.modo_salidas || '';
            $('cp-map-tipo-debito').value = mapeo.tipo_debito || '';
            $('cp-map-debito-col').value = mapeo.debito ? (mapeo.debito.col ?? '') : '';
            $('cp-map-saldo-col').value = mapeo.saldo ? (mapeo.saldo.col ?? '') : '';
            $('cp-map-seccion-debito-inicio').value = mapeo.seccion_debito_inicio || '';
            $('cp-map-seccion-debito-fin').value = mapeo.seccion_debito_fin || '';
            $('cp-auditoria').textContent = `Creado: ${fmtDateTime(p.created_at)} · Última modificación: ${fmtDateTime(p.updated_at)}`;
        }

        CP.cambiarTipo();
        bootstrap.Tab.getOrCreateInstance($('cp-tab-datos')).show();
        bootstrap.Modal.getOrCreateInstance($('cp-modal')).show();
    };

    CP.cambiarTipo = function () {
        const esPdf = $('cp-tipo').value === 'PDF';
        $('cp-mapeo-excel').style.display = esPdf ? 'none' : '';
        $('cp-mapeo-pdf').style.display = esPdf ? '' : 'none';
        $('cp-fila-inicio-wrap').style.display = esPdf ? 'none' : '';
        $('cp-btn-sugerir-regex').style.display = esPdf ? '' : 'none';
        $('cp-preview-resultado').style.display = 'none';
        $('cp-sugerencia-msg').style.display = 'none';
        // Opciones de «salidas» que solo aplican a un tipo de archivo.
        const tipo = $('cp-tipo').value;
        const sel = $('cp-map-modo-salidas');
        Array.from(sel.options).forEach((o) => {
            o.hidden = !!o.dataset.tipo && o.dataset.tipo !== tipo;
        });
        if (sel.selectedOptions[0] && sel.selectedOptions[0].hidden) sel.value = '';
        CP.cambiarModoSalidas();
    };

    /** Muestra solo los campos que pide la forma de reconocer las salidas elegida. */
    CP.cambiarModoSalidas = function () {
        const modo = $('cp-map-modo-salidas').value;
        const tipo = $('cp-tipo').value === 'PDF' ? 'pdf' : 'excel';
        document.querySelectorAll('#cp-pane-mapeo .cp-sal').forEach((el) => {
            const deTipo = !el.classList.contains('cp-sal-excel') && !el.classList.contains('cp-sal-pdf')
                || el.classList.contains('cp-sal-' + tipo);
            const deModo = modo !== '' && (el.classList.contains('cp-sal-todos') || el.classList.contains('cp-sal-' + modo));
            el.style.display = deTipo && deModo ? '' : 'none';
        });
    };

    CP.previsualizarMuestra = async function () {
        const archivo = $('cp-muestra').files[0];
        if (!archivo) {
            alertError('Falta el archivo', 'Selecciona primero un archivo de muestra.');
            return;
        }
        const tipoArchivo = $('cp-tipo').value;

        const fd = new FormData();
        fd.append('archivo', archivo);
        fd.append('tipo_archivo', tipoArchivo);
        fd.append('fila_inicio', $('cp-fila-inicio').value || 0);
        fd.append('formato_fecha', $('cp-formato-fecha').value.trim());
        fd.append('separador_decimal', $('cp-separador').value);
        if (tipoArchivo === 'PDF') {
            fd.append('regex_prueba', $('cp-map-regex-linea').value.trim());
            fd.append('tipo_credito_prueba', $('cp-map-tipo-credito').value.trim());
            fd.append('mapeo_prueba', JSON.stringify(Object.assign(seccionesPdf(), mapeoSalidas('PDF'))));
        } else {
            fd.append('mapeo_prueba', JSON.stringify(mapeoExcel()));
        }

        const box = $('cp-preview-box');
        box.textContent = 'Cargando…';
        $('cp-preview-resultado').style.display = 'none';

        const json = await postForm('previsualizar', fd);
        if (!json.ok) {
            box.textContent = '— No se pudo leer el archivo —';
            alertError('No se pudo previsualizar', json.error);
            return;
        }

        if (tipoArchivo === 'PDF') {
            box.textContent = (json.data.lineas || []).join('\n');
            CP.mostrarResultadoPrueba(json.data.filas_probadas);
        } else {
            box.textContent = (json.data.lineas || [])
                .map((fila, i) => `Fila ${i}: ` + fila.map((v, c) => `[${c}]${v ?? ''}`).join('  '))
                .join('\n');
            // Sin fecha/descripción/monto indicados el servidor no aplica el mapeo (null).
            CP.mostrarResultadoPrueba(json.data.filas_probadas);
        }
    };

    CP.sugerirRegexPdf = async function () {
        const archivo = $('cp-muestra').files[0];
        if (!archivo) {
            alertError('Falta el archivo', 'Selecciona primero un archivo de muestra (PDF).');
            return;
        }

        const btn = $('cp-btn-sugerir-regex');
        const msg = $('cp-sugerencia-msg');
        btn.disabled = true;
        msg.style.display = '';
        msg.className = 'alert alert-info small py-2 mb-3';
        msg.textContent = 'Analizando el PDF…';

        try {
            const fd = new FormData();
            fd.append('archivo', archivo);

            const json = await postForm('sugerirRegex', fd);
            if (!json.ok) {
                msg.className = 'alert alert-danger small py-2 mb-3';
                msg.textContent = 'No se pudo analizar el archivo: ' + json.error;
                return;
            }

            const s = json.data;
            if (!s.regex_linea) {
                msg.className = 'alert alert-warning small py-2 mb-3';
                msg.textContent = s.mensaje;
                return;
            }

            $('cp-map-regex-linea').value = s.regex_linea;
            $('cp-formato-fecha').value = s.formato_fecha;
            $('cp-separador').value = s.separador_decimal;

            msg.className = 'alert alert-success small py-2 mb-3';
            msg.textContent = s.mensaje;

            // Muestra de una vez el resultado con el patrón propuesto (sin "Valor es crédito" — hay que revisarlo a mano).
            await CP.previsualizarMuestra();
        } finally {
            btn.disabled = false;
        }
    };

    CP.mostrarResultadoPrueba = function (resultado) {
        const wrap = $('cp-preview-resultado');
        const tbody = $('cp-preview-resultado-tbody');
        if (!resultado) {
            wrap.style.display = 'none';
            return;
        }
        wrap.style.display = '';
        if (resultado.error) {
            tbody.innerHTML = `<tr><td colspan="4" class="text-danger">${esc(resultado.error)}</td></tr>`;
            return;
        }
        // Con «salidas» configurado la prueba trae entradas (+) y salidas (-), y el saldo si lo hay.
        const conSaldo = resultado.some((f) => f.saldo !== undefined && f.saldo !== null);
        document.querySelectorAll('.cp-col-saldo').forEach((th) => { th.style.display = conSaldo ? '' : 'none'; });
        if (!resultado.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="text-center text-muted">El mapeo actual no encontró ningún movimiento en este archivo.</td></tr>';
            return;
        }
        tbody.innerHTML = resultado.map((f) => `
            <tr>
                <td>${fmtDate(f.fecha)}</td>
                <td>${esc(f.descripcion)}</td>
                <td class="text-end ${Number(f.monto) < 0 ? 'text-danger' : ''}">${Number(f.monto) < 0 ? '-' : ''}${fmtMoney(Math.abs(Number(f.monto)))}</td>
                <td>${esc(f.referencia || '')}</td>
                ${conSaldo ? `<td class="text-end">${f.saldo !== null && f.saldo !== undefined ? fmtMoney(f.saldo) : ''}</td>` : ''}
            </tr>
        `).join('');
    };

    CP.guardar = async function () {
        const tipoArchivo = $('cp-tipo').value;
        const mapeo = {};

        if (tipoArchivo === 'PDF') {
            const regex = $('cp-map-regex-linea').value.trim();
            if (regex) mapeo.regex_linea = regex;
            const tipoCredito = $('cp-map-tipo-credito').value.trim();
            if (tipoCredito) mapeo.tipo_credito = tipoCredito;
            Object.assign(mapeo, seccionesPdf(), mapeoSalidas('PDF'));
        } else {
            Object.assign(mapeo, mapeoExcel());
        }

        const json = await postJson('guardar', {
            id: $('cp-id').value || null,
            nombre_perfil: $('cp-nombre').value.trim(),
            id_banco: $('cp-banco').value || null,
            tipo_archivo: tipoArchivo,
            fila_inicio: parseInt($('cp-fila-inicio').value || '0', 10),
            formato_fecha: $('cp-formato-fecha').value.trim() || 'd/m/Y',
            separador_decimal: $('cp-separador').value,
            activo: $('cp-activo').value === '1',
            mapeo_columnas: mapeo,
        });
        if (!json.ok) {
            alertError('No se pudo guardar el perfil', json.error);
            return;
        }
        bootstrap.Modal.getInstance($('cp-modal'))?.hide();
        alertOk('Perfil guardado');
        await CP.recargar();
    };

    CP.eliminar = async function () {
        const id = $('cp-id').value;
        if (!id) return;
        if (!await confirmar('Se eliminará este perfil. Las cargas ya procesadas con él no se afectan, pero dejará de ofrecerse en Conciliación de Cobros y en Conciliación Bancaria.')) return;

        const json = await postJson('eliminar', { id: parseInt(id, 10) });
        if (!json.ok) {
            alertError('No se pudo eliminar el perfil', json.error);
            return;
        }
        bootstrap.Modal.getInstance($('cp-modal'))?.hide();
        alertOk('Perfil eliminado');
        await CP.recargar();
    };

    document.addEventListener('DOMContentLoaded', () => {
        if (window.CP_ORDEN) state.orden = { col: window.CP_ORDEN.col, dir: window.CP_ORDEN.dir };
        CP.setPerfiles(window.CP_PERFILES || []);
        $('cp-buscar').addEventListener('input', CP.render);

        // Clic (o Enter/Espacio) en una fila abre el modal de edición, como en las demás tarjetas de config.
        const tbody = $('cp-tbody');
        tbody.addEventListener('click', (e) => {
            const row = e.target.closest('.perfil-row');
            if (row) CP.abrirModal(parseInt(row.dataset.id, 10));
        });
        tbody.addEventListener('keydown', (e) => {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            const row = e.target.closest('.perfil-row');
            if (row) {
                e.preventDefault();
                CP.abrirModal(parseInt(row.dataset.id, 10));
            }
        });

        // El listado entero ya está en el navegador: se ordena aquí, sin recargar (reload: false).
        if (window.CMG_initSort) {
            window.CMG_initSort('conciliacion-perfiles', (col, dir) => {
                state.orden = { col: col || 'nombre_banco', dir: dir || 'ASC' };
                CP.render();
            }, { col: state.orden.col, dir: state.orden.dir, reload: false });
        }
    });
})();
