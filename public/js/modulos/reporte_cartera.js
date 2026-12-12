// Control de vista para Reporte de Cartera
document.addEventListener('DOMContentLoaded', function () {
    RC_setupBuscadorEntidad();
    RC_setupBuscadorDocumento();

    document.getElementById('rc-mes').addEventListener('change', window.RC_cambiarMesAnio);
    document.getElementById('rc-anio').addEventListener('change', window.RC_cambiarMesAnio);

    // Fecha Desde/Hasta arrancan calculadas desde Mes/Año (mes actual por defecto).
    // Sin selección de cliente/proveedor todavía, así que solo pide elegir uno.
    window.RC_cambiarMesAnio();
});

function RC_endpointEntidad() {
    return document.getElementById('rc_tipo').value === 'PROVEEDOR' ? 'getProveedoresAjax' : 'getClientesAjax';
}

// Agrega el chip de un cliente/proveedor a la selección. Devuelve false si ya estaba.
// Quitar el chip limpia el filtro de documento (era de ese tercero) y lo que hay en pantalla.
function RC_agregarChipEntidad(id, nombre) {
    const chips = document.getElementById('rc-chips-entidad');
    if (!chips || chips.querySelector(`input[value="${id}"]`)) return false;

    const chip = document.createElement('span');
    // Chip claro: fondo celeste muy suave, texto gris oscuro y borde tenue (colores fijos, para
    // que no se vea oscuro con ningún tema ni con la opacidad de Bootstrap).
    chip.className = 'badge d-flex align-items-center justify-content-between mb-1 text-start fw-normal';
    chip.style.cssText = 'font-size:0.75rem;width:100%;white-space:normal;background:#f1f6fd;color:#334155;border:1px solid #d6e4f7;';
    chip.innerHTML = `
        <span class="text-truncate me-2"></span>
        <input type="hidden" name="id_entidad[]" value="${parseInt(id, 10)}">
        <button type="button" class="btn-close btn-close-sm flex-shrink-0" style="font-size:0.5rem;"></button>
    `;
    chip.querySelector('span').textContent = nombre;
    chip.querySelector('button').addEventListener('click', function () {
        chip.remove();
        window.RC_limpiarDocumento(false);
        RC_filtrosCambiaron();
    });
    chips.appendChild(chip);
    return true;
}

// Buscador predictivo con selección múltiple (chips) de clientes/proveedores.
function RC_setupBuscadorEntidad() {
    const input = document.getElementById('rc-search-entidad');
    const dropdown = document.getElementById('rc-dropdown-entidad');
    const chips = document.getElementById('rc-chips-entidad');
    if (!input || !dropdown || !chips) return;

    let debounceTimer;
    input.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        const q = this.value.trim();
        if (q.length < 2) { dropdown.classList.add('d-none'); return; }

        debounceTimer = setTimeout(() => {
            fetch(BASE_URL + '/' + RUTA_MODULO + '/' + RC_endpointEntidad() + '?q=' + encodeURIComponent(q))
                .then(res => res.json())
                .then(data => {
                    dropdown.innerHTML = '';
                    const items = data.data || [];
                    if (items.length > 0) {
                        items.forEach(item => {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'list-group-item list-group-item-action py-2';
                            btn.style.fontSize = '0.85rem';
                            btn.innerHTML = `<strong>${item.nombre}</strong><br><small class="text-muted">${item.identificacion || ''}</small>`;

                            btn.addEventListener('click', function () {
                                input.value = '';
                                dropdown.classList.add('d-none');

                                if (RC_agregarChipEntidad(item.id, item.nombre)) {
                                    window.RC_limpiarDocumento(false);
                                    RC_filtrosCambiaron();
                                }
                            });

                            dropdown.appendChild(btn);
                        });
                        dropdown.classList.remove('d-none');
                    } else {
                        dropdown.innerHTML = '<div class="list-group-item text-muted small">Sin resultados</div>';
                        dropdown.classList.remove('d-none');
                    }
                })
                .catch(err => console.error(err));
        }, 300);
    });

    document.addEventListener('click', function (e) {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) {
            dropdown.classList.add('d-none');
        }
    });
}

// ── Filtro "Documento": typeahead sobre los documentos (facturas, recibos,
// compras, saldos iniciales...) de los clientes/proveedores seleccionados o, si no
// hay ninguno elegido, de toda la empresa (escribiendo al menos 3 caracteres).
// Al elegir uno queda fijado (input visible = etiqueta, hidden = número);
// Backspace/Delete con una selección fija limpia todo el filtro de una vez.
function RC_setupBuscadorDocumento() {
    const input = document.getElementById('rc-search-documento');
    const hidden = document.getElementById('rc-documento');
    const dropdown = document.getElementById('rc-dropdown-documento');
    if (!input || !hidden || !dropdown) return;

    let debounceTimer;

    const buscar = function (q) {
        const form = document.getElementById('form-filtros-reporte');
        const params = new URLSearchParams(new FormData(form));
        params.delete('documento');
        params.set('q', q);

        fetch(BASE_URL + '/' + RUTA_MODULO + '/getDocumentosAjax?' + params.toString())
            .then(res => res.json())
            .then(data => {
                dropdown.innerHTML = '';
                const items = data.data || [];
                if (items.length === 0) {
                    dropdown.innerHTML = '<div class="list-group-item text-muted small">' + (data.mensaje || 'Sin documentos') + '</div>';
                    dropdown.classList.remove('d-none');
                    return;
                }
                items.forEach(item => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'list-group-item list-group-item-action py-1';
                    btn.style.fontSize = '0.8rem';
                    btn.innerHTML = `<strong>${item.numero}</strong> <span class="text-muted">· ${item.origen} · ${item.fecha} · $${item.total}</span>`
                        + (item.entidad ? `<br><small class="text-muted">${item.entidad}</small>` : '');
                    btn.addEventListener('click', function () {
                        // Documento buscado sin cliente/proveedor elegido (= todos):
                        // su dueño queda seleccionado, para ver el historial de ESE documento.
                        const chips = document.getElementById('rc-chips-entidad');
                        if (item.id_entidad && !chips.querySelector('input[name="id_entidad[]"]')) {
                            chips.innerHTML = '';
                            RC_agregarChipEntidad(item.id_entidad, item.entidad || ('#' + item.id_entidad));
                        }
                        hidden.value = item.numero;
                        RC_bloquearFechas(true);
                        input.value = item.numero + ' · ' + item.origen;
                        input.classList.add('bg-light', 'fw-bold');
                        dropdown.classList.add('d-none');
                        RC_filtrosCambiaron();
                    });
                    dropdown.appendChild(btn);
                });
                dropdown.classList.remove('d-none');
            })
            .catch(err => console.error(err));
    };

    input.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        if (hidden.value !== '') return; // con selección fija no se escribe: se limpia con Backspace/Delete
        const q = this.value.trim();
        debounceTimer = setTimeout(() => buscar(q), 300);
    });

    // Al enfocar sin selección, mostrar los últimos documentos de la entidad
    input.addEventListener('focus', function () {
        if (hidden.value === '') buscar(this.value.trim());
    });

    input.addEventListener('keydown', function (e) {
        if ((e.key === 'Backspace' || e.key === 'Delete') && hidden.value !== '') {
            e.preventDefault();
            window.RC_limpiarDocumento(true);
        }
    });

    document.addEventListener('click', function (e) {
        if (!input.contains(e.target) && !dropdown.contains(e.target)) {
            dropdown.classList.add('d-none');
        }
    });
}

// Con un documento elegido se muestra su historial completo (el documento y todos sus
// cobros/pagos, retenciones y notas de crédito, de cualquier fecha): el servidor ignora el
// rango de fechas, así que Año, Mes y Fecha Desde/Hasta se bloquean para que se note.
function RC_bloquearFechas(bloquear) {
    ['rc-anio', 'rc-mes', 'rc-fecha-desde', 'rc-fecha-hasta'].forEach(id => {
        const el = document.getElementById(id);
        if (!el) return;
        el.disabled = bloquear;
        el.title = bloquear ? 'Con un documento elegido se muestra todo su historial, sin importar las fechas' : '';
    });
}

// Limpia el filtro de documento (input visible + hidden + dropdown).
// regenerar: avisar que los filtros cambiaron (retira lo que había en pantalla).
window.RC_limpiarDocumento = function (regenerar) {
    const input = document.getElementById('rc-search-documento');
    const hidden = document.getElementById('rc-documento');
    const dropdown = document.getElementById('rc-dropdown-documento');
    if (!input || !hidden) return;
    const habia = hidden.value !== '' || input.value !== '';
    hidden.value = '';
    RC_bloquearFechas(false);
    input.value = '';
    input.classList.remove('bg-light', 'fw-bold');
    if (dropdown) dropdown.classList.add('d-none');
    if (regenerar && habia) RC_filtrosCambiaron();
};

// Filtros ocultos con «Personalizar» que guardan su valor fuera de un control que
// personalizar-reporte.js sepa devolver a su valor inicial (inputs hidden / chips): si el
// usuario los oculta con una selección puesta, se sueltan aquí antes de consultar. Sin esto,
// un documento elegido dejaría Año/Mes/Fechas bloqueados (deshabilitados no viajan) y el
// servidor —que ya ignora el documento oculto— consultaría sin rango de fechas.
function RC_soltarFiltrosOcultos() {
    if (document.querySelector('[data-filtro="documento"][data-filtro-oculto]')) window.RC_limpiarDocumento(false);
    if (document.querySelector('[data-filtro="entidad"][data-filtro-oculto]')) document.getElementById('rc-chips-entidad').innerHTML = '';
}

// Parámetros del formulario; con idEntidad, limita a ESA entidad (acciones
// del encabezado de cada estado de cuenta) aunque no haya nadie elegido (= todos).
function RC_paramsExport(idEntidad) {
    RC_soltarFiltrosOcultos();
    const form = document.getElementById('form-filtros-reporte');
    const params = new URLSearchParams(new FormData(form));
    if (idEntidad) {
        params.delete('id_entidad[]');
        params.append('id_entidad[]', idEntidad);
        // Acción de UNA tarjeta: el servidor la respeta aunque el filtro «Cliente(s)/Proveedor(es)»
        // esté oculto con «Personalizar» (ese filtro oculto anula id_entidad[]).
        params.set('id_entidad_accion', idEntidad);
    }
    return params;
}

window.RC_cambiarTipo = function () {
    const esProveedor = document.getElementById('rc_tipo').value === 'PROVEEDOR';
    document.getElementById('rc-label-entidad').textContent = esProveedor ? 'Proveedor(es)' : 'Cliente(s)';
    // Vendedor: solo existe en facturas y recibos (clientes). Con proveedores se oculta y no viaja.
    const vend = document.getElementById('rc-vendedor');
    if (vend) {
        if (esProveedor) vend.value = '';
        vend.disabled = esProveedor;
        document.getElementById('rc-campo-vendedor').classList.toggle('d-none', esProveedor);
    }
    document.getElementById('rc-label-stat-entidades').textContent = esProveedor ? 'Proveedores' : 'Clientes';
    RC_rotuloTodos();

    // Al cambiar de tipo, la selección previa (clientes u proveedores) ya no aplica
    document.getElementById('rc-chips-entidad').innerHTML = '';
    window.RC_limpiarDocumento(false);
    RC_filtrosCambiaron();
};

window.RC_cambiarMesAnio = function () {
    const mes = document.getElementById('rc-mes').value;
    const anio = document.getElementById('rc-anio').value;
    if (!mes || !anio) return;

    if (anio === 'TODOS') {
        document.getElementById('rc-fecha-desde').value = '';
        document.getElementById('rc-fecha-hasta').value = '';
    } else if (mes === 'TODOS') {
        document.getElementById('rc-fecha-desde').value = anio + '-01-01';
        document.getElementById('rc-fecha-hasta').value = anio + '-12-31';
    } else {
        const fechaHasta = new Date(anio, parseInt(mes), 0);
        document.getElementById('rc-fecha-desde').value = anio + '-' + mes + '-01';
        document.getElementById('rc-fecha-hasta').value = anio + '-' + mes + '-' + fechaHasta.getDate().toString().padStart(2, '0');
    }

    RC_filtrosCambiaron();
};

// El reporte solo se consulta al presionar «Mostrar» (o Enter en el formulario). Al cambiar
// cualquier filtro se retira lo que había en pantalla —ya no corresponde a los filtros, y los
// botones PDF / Excel / Correo de cada tarjeta exportan con los filtros actuales— y se
// invita a generar de nuevo.
function RC_filtrosCambiaron() {
    // Si se cambia un filtro mientras se genera, lo que llegue ya no correspondería: se cancela.
    if (RC_generacion) { RC_generacion.abort(); return; }
    const cont = document.getElementById('rc-resultados');
    if (!cont) return;
    const esProveedor = document.getElementById('rc_tipo').value === 'PROVEEDOR';
    const habia = !!cont.querySelector('table');
    cont.innerHTML = '<div class="text-center text-muted py-5"><i class="bi bi-filter-circle fs-3 d-block mb-2"></i>'
        + (habia ? 'Los filtros cambiaron. Haz clic en Mostrar para actualizar ' + (RC_vista() === 'PUNTUALIDAD' ? 'el comportamiento de pago.' : 'el estado de cuenta.')
                 : 'Haz clic en Mostrar para ver ' + (RC_vista() === 'PUNTUALIDAD' ? 'el comportamiento de pago' : 'el estado de cuenta')
                   + ' de todos los ' + (esProveedor ? 'proveedores' : 'clientes') + ', o elige uno o varios en el buscador.')
        + '</div>';
    document.getElementById('stat-entidades').textContent = '0';
    ['stat-cargos', 'stat-abonos', 'stat-saldo'].forEach(id => { document.getElementById(id).textContent = '0.00'; });
    RC_pintarStatsPuntualidad(null);
}
window.RC_filtrosCambiaron = RC_filtrosCambiaron;

// Generación en curso: permite cancelarla (botón Cancelar del pie o el del aviso de carga).
// Al cancelar, el navegador deja de esperar la respuesta y la pantalla vuelve a quedar lista
// para cambiar filtros y presionar Mostrar otra vez.
let RC_generacion = null;

function RC_enCurso(activo) {
    document.getElementById('btn-generar-reporte').disabled = activo;
    document.getElementById('btn-cancelar-reporte').classList.toggle('d-none', !activo);
}

window.RC_cancelarGeneracion = function () {
    if (!RC_generacion) return;
    RC_generacion.abort();
};

// Títulos y TOTALES a la vista al bajar (igual que Reporte de Ventas): en cada tabla, el
// encabezado queda pegado bajo la tarjeta de filtros y la fila de totales al pie de la
// ventana mientras el final de esa tabla no se vea (CMG_cabeceraFija, app.js).
function RC_fijarCabeceras(cont) {
    if (!window.CMG_cabeceraFija) return;
    cont.querySelectorAll('table.rc-tabla').forEach(t => CMG_cabeceraFija(t, { pie: 'tfoot tr' }));
}

window.RC_generarReporte = function () {
    if (RC_generacion) return; // ya hay una en curso: usar Cancelar
    RC_soltarFiltrosOcultos();
    const form = document.getElementById('form-filtros-reporte');
    const params = new URLSearchParams(new FormData(form)).toString();
    const ctrl = new AbortController();
    RC_generacion = ctrl;
    RC_enCurso(true);

    const cont = document.getElementById('rc-resultados');
    cont.innerHTML = `<div class="text-center py-4"><div class="spinner-border text-primary" role="status"></div><br><span class="text-muted small mt-2 d-inline-block">${RC_vista() === 'PUNTUALIDAD' ? 'Analizando el comportamiento de pago...' : 'Generando estado de cuenta...'}</span>`
        + `<br><button type="button" class="btn btn-outline-danger btn-sm mt-2" onclick="window.RC_cancelarGeneracion()"><i class="bi bi-x-circle me-1"></i> Cancelar</button></div>`;

    fetch(BASE_URL + '/' + RUTA_MODULO + '/generarAjax', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: params,
        signal: ctrl.signal
    })
    .then(async response => {
        const text = await response.text();
        try { return JSON.parse(text); }
        catch (e) {
            console.error("Parse error. Raw response:", text.substring(0, 500));
            throw new Error(text.substring(0, 100));
        }
    })
    .then(res => {
        if (res.ok) {
            cont.innerHTML = res.html;
            RC_fijarCabeceras(cont);
            if (res.stats && RC_vista() === 'PUNTUALIDAD') {
                RC_pintarStatsPuntualidad(res.stats);
            } else if (res.stats) {
                document.getElementById('stat-entidades').textContent = res.stats.entidades;
                document.getElementById('stat-cargos').textContent = parseFloat(res.stats.total_cargos).toFixed(2);
                document.getElementById('stat-abonos').textContent = parseFloat(res.stats.total_abonos).toFixed(2);
                document.getElementById('stat-saldo').textContent = parseFloat(res.stats.saldo_total).toFixed(2);
            }
        } else {
            Swal.fire('Error', res.error || 'Ocurrió un error al generar el reporte', 'error');
            cont.innerHTML = `<div class="text-center py-4 text-danger">Error al generar reporte.</div>`;
        }
    })
    .catch(err => {
        if (err && err.name === 'AbortError') {
            cont.innerHTML = '<div class="text-center text-muted py-5"><i class="bi bi-x-circle fs-3 d-block mb-2"></i>Generación cancelada. Ajusta los filtros y haz clic en Mostrar.</div>';
            return;
        }
        console.error(err);
        Swal.fire('Error del Servidor', 'Detalle: ' + err.message, 'error');
        cont.innerHTML = `<div class="text-center py-4 text-danger">Error de conexión.</div>`;
    })
    .finally(() => {
        if (RC_generacion === ctrl) {
            RC_generacion = null;
            RC_enCurso(false);
        }
    });
};

// Tras guardar la personalización del reporte (botón «Personalizar»), los estados de cuenta
// que están en pantalla se vuelven a pedir para mostrar las columnas nuevas. Sin nada
// generado todavía no hay nada que redibujar.
document.addEventListener('reportePersonalizado', function () {
    if (document.querySelector('#rc-resultados table')) window.RC_generarReporte();
});

window.RC_exportarExcel = function (idEntidad) {
    CMG_descargar(BASE_URL + '/' + RUTA_MODULO + '/exportExcel?' + RC_paramsExport(idEntidad).toString());
};

// Estado de cuenta de UNA entidad: pregunta Imprimir / Descargar / Ver.
window.RC_exportarPDF = function (idEntidad) {
    CMG_pdfDocumento(BASE_URL + '/' + RUTA_MODULO + '/exportPdf?' + RC_paramsExport(idEntidad).toString());
};

// Abre el modal de correo para la entidad del encabezado; precarga su email.
window.RC_abrirModalCorreo = function (idEntidad, email) {
    document.getElementById('rc-correo-id-entidad').value = idEntidad || '';
    const dest = document.getElementById('rc-correo-destinatarios');
    if (email && !dest.value.trim()) dest.value = email;
    const modal = new bootstrap.Modal(document.getElementById('modalCorreoReporte'));
    modal.show();
};

window.RC_enviarCorreo = function () {
    const correos = document.getElementById('rc-correo-destinatarios').value.trim();
    if (!correos) {
        Swal.fire('Atención', 'Ingrese al menos un correo destinatario.', 'warning');
        return;
    }

    const adjuntar = document.getElementById('rc-correo-adjuntar').value;
    const idEntidad = parseInt(document.getElementById('rc-correo-id-entidad').value, 10) || 0;
    const params = RC_paramsExport(idEntidad);
    params.set('correos', correos);
    params.set('adjuntar', adjuntar);

    const btn = document.getElementById('btn-enviar-correo-reporte');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Enviando...';

    fetch(BASE_URL + '/' + RUTA_MODULO + '/enviarCorreoAjax', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: params.toString()
    })
    .then(res => res.json())
    .then(res => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-send me-1"></i> Enviar';
        if (res.ok) {
            bootstrap.Modal.getInstance(document.getElementById('modalCorreoReporte')).hide();
            Swal.fire('Enviado', res.mensaje, 'success');
        } else {
            Swal.fire('Error', res.mensaje || 'No se pudo enviar el correo.', 'error');
        }
    })
    .catch(err => {
        btn.disabled = false;
        btn.innerHTML = '<i class="bi bi-send me-1"></i> Enviar';
        Swal.fire('Error del Servidor', 'Detalle: ' + err.message, 'error');
    });
};

// ── Pestaña «Comportamiento de pago» ─────────────────────────────────────
// Usa la misma tarjeta de filtros; el formulario lleva vista=PUNTUALIDAD y el selector
// «Vencimiento según». Sirve para clientes (si nos pagan a tiempo) y para proveedores
// (si les pagamos a tiempo); los rótulos siguen al tipo elegido.
function RC_vista() {
    const el = document.getElementById('rc-vista');
    return el ? el.value : 'ESTADO';
}

// Vista activa para la ventana «Personalizar» (abre la configuración de esa pestaña).
window.CMG_vistaReporteActual = RC_vista;

function RC_rotuloTodos() {
    const esProveedor = document.getElementById('rc_tipo').value === 'PROVEEDOR';
    const plural = esProveedor ? 'proveedores' : 'clientes';
    // Sin nadie elegido el reporte es de todos: el buscador lo dice en su texto de ayuda.
    const buscador = document.getElementById('rc-search-entidad');
    buscador.placeholder = 'Todos los ' + plural + ' · buscar para elegir...';
    buscador.title = RC_vista() === 'PUNTUALIDAD'
        ? 'Sin elegir a nadie se muestran todos los ' + plural + ' con documentos en el período'
        : 'Sin elegir a nadie se muestran todos los ' + plural + ' con saldo pendiente';

    // Rótulos de la pestaña Comportamiento de pago que dependen del tipo.
    const opDoc = document.querySelector('#rc-vencimiento option[value="DOCUMENTO"]');
    const opPlazo = document.querySelector('#rc-vencimiento option[value="CLIENTE"]');
    if (opDoc) opDoc.textContent = esProveedor ? 'Días de crédito del documento' : 'Días de crédito de la factura';
    if (opPlazo) opPlazo.textContent = esProveedor ? 'Plazo del proveedor' : 'Plazo del cliente';
    const lbl = document.getElementById('pt-label-entidades');
    if (lbl) lbl.textContent = esProveedor ? 'Proveedores' : 'Clientes';
}

window.RC_cambiarVista = function (vista) {
    vista = vista === 'PUNTUALIDAD' ? 'PUNTUALIDAD' : 'ESTADO';
    if (vista === RC_vista()) return;
    document.getElementById('rc-vista').value = vista;
    document.querySelectorAll('#rc-pestanas .nav-link').forEach(b => b.classList.toggle('active', b.dataset.vista === vista));

    const punt = vista === 'PUNTUALIDAD';
    document.getElementById('rc-campo-vencimiento').classList.toggle('d-none', !punt);
    document.getElementById('rc-campo-tramos').classList.toggle('d-none', !punt);
    // Ordenar por días de atraso solo existe en Comportamiento de pago.
    const orden = document.getElementById('rc-orden');
    if (orden) {
        orden.querySelectorAll('option[data-solo-puntualidad]').forEach(o => { o.hidden = !punt; });
        if (!punt && orden.value.startsWith('ATRASO')) orden.value = 'NOMBRE';
    }
    document.getElementById('rc-stats-estado').classList.toggle('d-none', punt);
    document.getElementById('rc-stats-puntualidad').classList.toggle('d-none', !punt);

    RC_rotuloTodos();
    RC_filtrosCambiaron();
};

function RC_pintarStatsPuntualidad(st) {
    const num = v => (v === null || v === undefined) ? '—' : String(Math.round(parseFloat(v) * 10) / 10);
    const set = (id, v) => { const el = document.getElementById(id); if (el) el.textContent = v; };
    set('pt-entidades', st ? st.entidades : 0);
    set('pt-documentos', st ? st.documentos : 0);
    set('pt-a-tiempo', st && st.pct_a_tiempo !== null ? num(st.pct_a_tiempo) + '%' : '—');
    set('pt-dias-pago', st ? num(st.prom_dias_pago) : '—');
    set('pt-atraso', st ? num(st.prom_atraso) : '—');
    set('pt-vencido', st ? parseFloat(st.saldo_vencido || 0).toFixed(2) : '0.00');
}

// Botón «Limpiar»: borra todos los filtros sin cambiar de pestaña (sirve igual en Estado de
// cuenta y en Comportamiento de pago, que comparten el formulario). Quita los clientes o
// proveedores elegidos (queda «todos») y el documento, vuelve al mes actual y, en Comportamiento de
// pago, deja el vencimiento según los días de crédito de la factura y los tramos en 30·60·90.
// También quita el vendedor. El tipo no cambia.
window.RC_limpiarFiltros = function () {
    document.getElementById('rc-chips-entidad').innerHTML = '';
    const buscador = document.getElementById('rc-search-entidad');
    buscador.value = '';
    document.getElementById('rc-dropdown-entidad').classList.add('d-none');
    window.RC_limpiarDocumento(false);

    const venc = document.getElementById('rc-vencimiento');
    if (venc) venc.value = 'DOCUMENTO';
    const vend = document.getElementById('rc-vendedor');
    if (vend) vend.value = '';
    const tramos = document.getElementById('rc-tramos');
    if (tramos) tramos.value = '30,60,90';
    const orden = document.getElementById('rc-orden');
    if (orden) orden.value = 'NOMBRE';

    const hoy = new Date();
    document.getElementById('rc-anio').value = String(hoy.getFullYear());
    document.getElementById('rc-mes').value = String(hoy.getMonth() + 1).padStart(2, '0');
    window.RC_cambiarMesAnio(); // recalcula las fechas y retira lo que había en pantalla

    buscador.focus();
};
