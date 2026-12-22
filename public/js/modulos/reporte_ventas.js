// Control de vista para Reporte de Ventas
document.addEventListener('DOMContentLoaded', function () {
    // Con muchas filas, los títulos quedan fijos bajo la tarjeta de control y el TOTAL pegado al pie de la ventana.
    if (window.CMG_cabeceraFija) CMG_cabeceraFija(document.getElementById('tabla-reporte-ventas'), { pie: 'tr.rv-fila-total' });

    // Aplicar favoritos si están disponibles
    if (typeof aplicarFavoritosModal === 'function') {
        aplicarFavoritosModal();
    }

    // Setear mes actual por defecto (si no fue sobreescrito por favoritos)
    if (!document.getElementById('rv-mes').value || document.getElementById('rv-mes').value === 'TODOS') {
        const currentMonth = (new Date().getMonth() + 1).toString().padStart(2, '0');
        document.getElementById('rv-mes').value = currentMonth;
    }

    // Buscador predictivo de Clientes
    let debounceTimerCliente;
    const searchCliente = document.getElementById('rv-search-cliente');
    const dropdownCliente = document.getElementById('rv-dropdown-clientes');
    const chipsCliente = document.getElementById('rv-chips-cliente');

    searchCliente.addEventListener('input', function () {
        clearTimeout(debounceTimerCliente);
        const search = this.value.trim();
        
        if (search.length < 2) {
            dropdownCliente.classList.add('d-none');
            return;
        }

        debounceTimerCliente = setTimeout(() => {
            fetch(BASE_URL + '/' + RUTA_MODULO + '/getClientesAjax?q=' + encodeURIComponent(search))
                .then(res => res.json())
                .then(data => {
                    dropdownCliente.innerHTML = '';
                    const items = data.items || data.data || data.rows || data;
                    if (items && items.length > 0) {
                        items.forEach(item => {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'list-group-item list-group-item-action py-2';
                            btn.style.fontSize = '0.85rem';
                            btn.dataset.id = item.id;
                            const nombre = item.nombre || item.text;
                            btn.dataset.nombre = nombre;
                            btn.innerHTML = `<strong>${nombre}</strong><br><small class="text-muted">${item.identificacion || item.ruc || ''}</small>`;
                            
                            btn.addEventListener('click', function() {
                                searchCliente.value = '';
                                dropdownCliente.classList.add('d-none');
                                
                                // Evitar duplicados
                                if (!chipsCliente.querySelector(`input[value="${item.id}"]`)) {
                                    const chip = document.createElement('span');
                                    chip.className = 'badge bg-primary bg-opacity-10 text-primary border border-primary d-flex align-items-center justify-content-between mb-1 text-start';
                                    chip.style.fontSize = '0.75rem';
                                    chip.style.width = '100%';
                                    chip.style.whiteSpace = 'normal';
                                    chip.innerHTML = `
                                        <span class="text-truncate me-2">${nombre}</span>
                                        <input type="hidden" name="id_cliente[]" value="${item.id}">
                                        <button type="button" class="btn-close btn-close-sm flex-shrink-0" style="font-size:0.5rem;"></button>
                                    `;
                                    chip.querySelector('button').addEventListener('click', function() {
                                        chip.remove();
                                        window.RV_filtrosCambiados();
                                    });
                                    chipsCliente.appendChild(chip);
                                    window.RV_filtrosCambiados();
                                }
                            });
                            
                            dropdownCliente.appendChild(btn);
                        });
                        dropdownCliente.classList.remove('d-none');
                    } else {
                        dropdownCliente.innerHTML = '<div class="list-group-item text-muted small">No se encontraron clientes</div>';
                        dropdownCliente.classList.remove('d-none');
                    }
                })
                .catch(err => console.error(err));
        }, 300);
    });

    // ── Buscadores predictivos de texto: Producto (ítems de venta) e Info adicional ──
    RV_predictivoTexto('rv-producto-texto', 'rv-dropdown-items', 'buscarItemsAjax', 'Sin ítems que coincidan');
    RV_predictivoTexto('rv-buscar-info',    'rv-dropdown-info',  'buscarInfoAdicionalAjax', 'Sin coincidencias');

    // Cerrar dropdowns al hacer clic fuera
    document.addEventListener('click', function (e) {
        if (!searchCliente.contains(e.target) && !dropdownCliente.contains(e.target)) {
            dropdownCliente.classList.add('d-none');
        }
        ['rv-producto-texto|rv-dropdown-items', 'rv-buscar-info|rv-dropdown-info'].forEach(par => {
            const [inpId, ddId] = par.split('|');
            const inp = document.getElementById(inpId), dd = document.getElementById(ddId);
            if (inp && dd && !inp.contains(e.target) && !dd.contains(e.target)) dd.classList.add('d-none');
        });
    });

    // Vincular selectores de Mes y Año
    document.getElementById('rv-mes').addEventListener('change', window.RV_cambiarMesAnio);
    document.getElementById('rv-anio').addEventListener('change', window.RV_cambiarMesAnio);
});

/* ════════════════════════════════════════════════════
   LOS FILTROS NO CONSULTAN SOLOS
   Cambiar cualquier filtro (selects, fechas, chips de cliente, buscadores, botones
   de limpiar) solo deja marcado que hay cambios sin aplicar: el botón Mostrar pasa a
   ámbar. El reporte se genera únicamente al pulsar Mostrar (o Enter en el formulario).
   Ordenar por una columna sí regenera, pero solo si no hay filtros pendientes.
════════════════════════════════════════════════════ */
window.rv_filtros_pendientes = true;   // al abrir, todavía no se ha buscado nada
window.RV_filtrosCambiados = function () {
    window.rv_filtros_pendientes = true;
    const btn = document.getElementById('btn-generar-reporte');
    if (!btn) return;
    btn.classList.remove('btn-primary');
    btn.classList.add('btn-warning');
    btn.title = 'Hay filtros sin aplicar: pulsa Mostrar';
};
function RV_filtrosAplicados() {
    window.rv_filtros_pendientes = false;
    const btn = document.getElementById('btn-generar-reporte');
    if (!btn) return;
    btn.classList.remove('btn-warning');
    btn.classList.add('btn-primary');
    btn.title = '';
}

// Buscador predictivo genérico de texto: rellena el input con el valor elegido.
function RV_predictivoTexto(inputId, dropdownId, endpoint, msgVacio) {
    const input = document.getElementById(inputId);
    const dd    = document.getElementById(dropdownId);
    if (!input || !dd) return;
    let timer;
    input.addEventListener('input', function () {
        clearTimeout(timer);
        const q = this.value.trim();
        if (q.length < 2) { dd.classList.add('d-none'); return; }
        timer = setTimeout(() => {
            const tipo = document.getElementById('rv_tipo_documento')?.value || 'FACTURA';
            fetch(BASE_URL + '/' + RUTA_MODULO + '/' + endpoint + '?q=' + encodeURIComponent(q) + '&tipo_documento=' + encodeURIComponent(tipo))
                .then(r => r.json())
                .then(data => {
                    dd.innerHTML = '';
                    const items = data.data || [];
                    if (items.length) {
                        items.forEach(it => {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'list-group-item list-group-item-action py-2 px-3';
                            btn.style.cssText = 'font-size:.82rem;white-space:normal;line-height:1.25;word-break:break-word;';
                            if (it.sub) {
                                const s = document.createElement('small');
                                s.className = 'text-muted text-uppercase d-block';
                                s.style.cssText = 'font-size:.58rem;letter-spacing:.02em;';
                                s.textContent = it.sub;
                                btn.appendChild(s);
                            }
                            const main = document.createElement('span');
                            main.textContent = it.label;
                            btn.appendChild(main);
                            btn.title = it.sub ? (it.sub + ': ' + it.label) : it.label;
                            btn.addEventListener('click', function () {
                                input.value = it.valor;
                                dd.classList.add('d-none');
                                window.RV_filtrosCambiados();
                            });
                            dd.appendChild(btn);
                        });
                    } else {
                        dd.innerHTML = `<div class="list-group-item text-muted small">${msgVacio}</div>`;
                    }
                    dd.classList.remove('d-none');
                })
                .catch(err => console.error(err));
        }, 300);
    });
}

// Mantiene los botones "Detallado" / "Por cliente" del header de la tabla
// reflejando el valor actual del select "Agrupar Por" (los dos son la misma fuente de verdad).
function RV_sincronizarBotonesVista() {
    const valor = document.getElementById('rv_agrupar_por').value;
    const bDetalle  = document.getElementById('rv-btn-detalle');
    const bAgrupado = document.getElementById('rv-btn-agrupado');
    if (!bDetalle || !bAgrupado) return;
    bDetalle.classList.toggle('btn-primary',          valor === 'NINGUNO');
    bDetalle.classList.toggle('btn-outline-primary',  valor !== 'NINGUNO');
    bAgrupado.classList.toggle('btn-primary',         valor === 'CLIENTE');
    bAgrupado.classList.toggle('btn-outline-primary', valor !== 'CLIENTE');
}

// Atajo de los botones del header: fija "Agrupar Por" y dispara el mismo flujo que el select.
window.RV_setVistaAgrupacion = function(valor) {
    document.getElementById('rv_agrupar_por').value = valor;
    window.RV_onAgruparChange();
};

// Vistas por producto con una columna por período (res.meses): mes, o mes / año según las
// fechas en "Unidades y Precio Prom. por Producto".
function RV_esPorPeriodo(modo) {
    return modo === 'PRODUCTO_MES' || modo === 'PRODUCTO_PRECIO';
}

// Maneja el cambio de "Agrupar Por": al elegir "Por Mes" se fuerza el filtro Mes a "Todos".
// En "Unidades por Producto / Mes" y "Unidades y Precio Prom. por Producto" también se abre
// al año completo (una columna por mes),
// pero el selector queda habilitado por si se quiere acotar a menos meses.
window.RV_onAgruparChange = function() {
    const agruparPor = document.getElementById('rv_agrupar_por').value;
    const mesEl = document.getElementById('rv-mes');
    RV_sincronizarBotonesVista();

    if (agruparPor === 'MES' || RV_esPorPeriodo(agruparPor) || agruparPor === 'RENT_MES') {
        mesEl.disabled = (agruparPor === 'MES' || agruparPor === 'RENT_MES');
        if (mesEl.value !== 'TODOS') {
            mesEl.value = 'TODOS';
            window.RV_cambiarMesAnio(); // recalcula el rango de fechas (no consulta)
            return;
        }
    } else {
        mesEl.disabled = false;
    }
    window.RV_filtrosCambiados();
};

window.RV_cambiarMesAnio = function() {
    const mes = document.getElementById('rv-mes').value;
    const anio = document.getElementById('rv-anio').value;
    
    if (!mes || !anio) return;

    if (anio === 'TODOS') {
        document.getElementById('rv-fecha-desde').value = '';
        document.getElementById('rv-fecha-hasta').value = '';
    } else {
        if (mes === 'TODOS') {
            document.getElementById('rv-fecha-desde').value = anio + '-01-01';
            document.getElementById('rv-fecha-hasta').value = anio + '-12-31';
        } else {
            const fechaHasta = new Date(anio, parseInt(mes), 0);
            const strDesde = anio + '-' + mes + '-01';
            const strHasta = anio + '-' + mes + '-' + fechaHasta.getDate().toString().padStart(2, '0');
            
            document.getElementById('rv-fecha-desde').value = strDesde;
            document.getElementById('rv-fecha-hasta').value = strHasta;
        }
    }

    window.RV_filtrosCambiados();
};

// Función principal para pedir los datos via AJAX (solo desde Mostrar / orden de columnas)
window.RV_generarReporte = function () {
    RV_filtrosAplicados();
    const form = document.getElementById('form-filtros-reporte');
    const formData = new FormData(form);
    const params = new URLSearchParams(formData).toString();
    // Filtros con que se generó la tabla: el detalle de una fila de rentabilidad los repite
    // tal cual, aunque después se toquen los filtros sin pulsar Mostrar.
    window.rv_last_params = params;

    const agruparPor = document.getElementById('rv_agrupar_por').value;

    // Actualizar cabeceras de la tabla según la agrupación elegida. En "Unidades por
    // Producto / Mes" las columnas de mes las manda el servidor (res.meses): mientras
    // llega la respuesta se conservan las del reporte anterior, si lo hubo.
    // Igual en "Unidades por Cliente / Categoría" con las columnas de categoría (res.categorias).
    const colSpanActual = RV_dibujarCabecera(agruparPor,
        RV_esPorPeriodo(agruparPor) ? (window.rv_last_meses || {})
        : agruparPor === 'CLIENTE_CATEGORIA' ? (window.rv_last_categorias || []) : {});

    const tbody = document.getElementById('rv_tbody');
    tbody.innerHTML = `<tr><td colspan="${colSpanActual}" class="text-center py-4"><div class="spinner-border text-primary" role="status"></div><br><span class="text-muted small mt-2 d-inline-block">Generando reporte...</span></td></tr>`;

    fetch(BASE_URL + '/' + RUTA_MODULO + '/generarAjax', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: params
    })
    .then(async response => {
        const text = await response.text();
        try {
            return JSON.parse(text);
        } catch (e) {
            console.error("Parse error. Raw response:", text.substring(0, 500));
            throw new Error(text.substring(0, 100));
        }
    })
    .then(res => {
        if (res.ok) {
            // El servidor pintó las filas con estas columnas ocultas (personalización de la
            // empresa): si otro administrador las cambió entretanto, la cabecera se pone al día.
            if (Array.isArray(res.ocultas) && RV_COLUMNAS[res.agrupacion]) {
                window.RV_OCULTAS = window.RV_OCULTAS || {};
                const antes = (window.RV_OCULTAS[res.agrupacion] || []).join(',');
                window.RV_OCULTAS[res.agrupacion] = res.ocultas;
                if (antes !== res.ocultas.join(',') && !RV_esPorPeriodo(res.agrupacion) && res.agrupacion !== 'CLIENTE_CATEGORIA') {
                    RV_dibujarCabecera(res.agrupacion);
                }
            }
            if (RV_esPorPeriodo(res.agrupacion)) {
                // Cabecera definitiva con los meses (o años) del período consultado.
                window.rv_last_meses = res.meses || {};
                RV_dibujarCabecera(res.agrupacion, window.rv_last_meses);
            } else if (res.agrupacion === 'CLIENTE_CATEGORIA') {
                window.rv_last_categorias = res.categorias || [];
                RV_dibujarCabecera('CLIENTE_CATEGORIA', window.rv_last_categorias);
            }
            tbody.innerHTML = res.rows;
            // «Por mes» o «Por año»: lo deciden las fechas (hasta 12 meses / más de 12).
            const elTitulo = document.getElementById('rv-tabla-titulo');
            if (elTitulo) {
                const periodos = Object.keys(res.meses || {});
                elTitulo.textContent = (res.agrupacion === 'PRODUCTO_PRECIO' && periodos.length)
                    ? 'Unidades y precio promedio sin IVA · ' + (periodos[0].length === 4 ? 'Por año' : 'Por mes')
                    : 'Resultados Generados';
            }
            window.rv_tabla_agrupacion = res.agrupacion;   // agrupación de las filas en pantalla

            // Actualizar tarjetas estadísticas
            if (res.stats) {
                document.getElementById('stat-subtotal').textContent = (parseFloat(res.stats.total_subtotal) || 0).toFixed(2);
                document.getElementById('stat-iva').textContent = (parseFloat(res.stats.total_iva) || 0).toFixed(2);
                document.getElementById('stat-total').textContent = parseFloat(res.stats.gran_total).toFixed(2);
            }
            // Tarjeta «Utilidad bruta»: solo en las vistas de rentabilidad.
            const cajaRent = document.getElementById('rv-stat-rentabilidad');
            if (cajaRent) {
                const t = res.rentabilidad;
                cajaRent.classList.toggle('d-none', !t);
                if (t) {
                    const fmt = v => (parseFloat(v) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                    const util = parseFloat(t.utilidad) || 0;
                    const elU = document.getElementById('stat-utilidad');
                    elU.textContent = (util < 0 ? '-$' : '$') + fmt(Math.abs(util));
                    elU.className = util < 0 ? 'text-danger' : 'text-success';
                    document.getElementById('stat-margen').textContent = fmt(t.margen) + '%';
                    document.getElementById('stat-costo').textContent = fmt(t.costo);
                    document.getElementById('stat-venta-neta').textContent = fmt(t.total_venta);
                    const avisos = [];
                    if (Math.abs(parseFloat(t.costo_estimado) || 0) > 0.004) avisos.push('El costo incluye $' + fmt(t.costo_estimado) + ' estimado con el costo de la ficha del producto (ventas que no movieron inventario).');
                    if ((parseFloat(t.venta_sin_costo) || 0) > 0.004) avisos.push('Ventas por $' + fmt(t.venta_sin_costo) + ' no tienen costo registrado: su utilidad sale igual a la venta.');
                    const elA = document.getElementById('stat-rent-aviso');
                    elA.classList.toggle('d-none', avisos.length === 0);
                    elA.title = avisos.join(' ');
                }
            }
            if (res.estados) {
                // El conteo principal y la nota del Gran Total siguen al selector "Borradores"
                // con el que se generó el reporte (res.borradores), igual que filas y totales.
                const aut = parseInt(res.estados.autorizados, 10) || 0;
                const bor = parseInt(res.estados.borradores, 10) || 0;
                const anu = parseInt(res.estados.anulados, 10) || 0;
                // Selectores "Borradores" y "Anuladas" (EXCLUIR | INCLUIR | SOLO), mismo criterio
                // que condEstado() del repositorio: un SOLO deja fuera a los autorizados.
                const modoB = res.borradores || 'EXCLUIR', modoA = res.anuladas || 'EXCLUIR';
                const haySolo = modoB === 'SOLO' || modoA === 'SOLO';
                const partes = [];
                if (!haySolo) partes.push(['Aut.', aut]);
                if (modoB !== 'EXCLUIR') partes.push(['Borr.', bor]);
                if (modoA !== 'EXCLUIR') partes.push(['Anul.', anu]);
                const [etiqueta, docs, notaTotal] =
                    partes.length === 1 && !haySolo ? ['Doc. Autorizados', aut, ''] :
                    partes.length === 1 ? [modoB === 'SOLO' ? 'Doc. Borradores' : 'Doc. Anulados', partes[0][1],
                                           modoB === 'SOLO' ? ' (solo borradores)' : ' (solo anuladas)'] :
                    ['Doc. ' + partes.map(p => p[0]).join(' + '), partes.reduce((s, p) => s + p[1], 0),
                     ' (' + partes.filter(p => p[0] !== 'Aut.').map(p => p[0] === 'Borr.' ? 'con borradores' : 'con anuladas').join(', ') + ')'];
                document.getElementById('stat-documentos').textContent       = docs;
                document.getElementById('stat-documentos-label').textContent = etiqueta;
                document.getElementById('stat-total-nota').textContent       = notaTotal;
                document.getElementById('stat-borradores').textContent = res.estados.borradores;
                document.getElementById('stat-anulados').textContent   = res.estados.anulados;
            }

            // Dibujar gráfico
            const chartContainer = document.getElementById('chart-container');
            if (res.rawData && res.rawData.length > 0) {
                chartContainer.style.display = 'flex';
                RV_dibujarGrafico(res.rawData, res.agrupacion);
            } else {
                chartContainer.style.display = 'none';
            }

        } else {
            Swal.fire('Error', res.error || 'Ocurrió un error al generar el reporte', 'error');
            tbody.innerHTML = `<tr><td colspan="${colSpanActual}" class="text-center py-4 text-danger">Error al generar reporte.</td></tr>`;
            document.getElementById('chart-container').style.display = 'none';
        }
    })
    .catch(err => {
        console.error(err);
        Swal.fire('Error del Servidor', 'Detalle: ' + err.message, 'error');
        tbody.innerHTML = `<tr><td colspan="${colSpanActual}" class="text-center py-4 text-danger">Error de conexión.</td></tr>`;
        document.getElementById('chart-container').style.display = 'none';
    });
};

window.rv_last_raw_data = null;
window.rv_last_agrupacion = null;
window.rv_last_meses = null;   // {'YYYY-MM': 'Ene 2026', …} del último "Unidades por Producto / Mes"
window.rv_last_categorias = null;   // [[clave, nombre], …] del último "Unidades por Cliente / Categoría"
let chartInstance = null;

// Acordeón del gráfico (cerrado por defecto). Chart.js no puede medir un canvas oculto:
// el gráfico se dibuja igual al generar el reporte y se reajusta al ancho real al abrirse.
document.addEventListener('DOMContentLoaded', function () {
    const cuerpo  = document.getElementById('rv-grafico-body');
    const chevron = document.getElementById('rv-grafico-chevron');
    if (!cuerpo) return;
    cuerpo.addEventListener('shown.bs.collapse', function () {
        if (chevron) chevron.className = 'bi bi-chevron-up';
        if (chartInstance) chartInstance.resize();
    });
    cuerpo.addEventListener('hidden.bs.collapse', function () {
        if (chevron) chevron.className = 'bi bi-chevron-down';
    });
});

window.RV_cambiarTipoGrafico = function() {
    if (window.rv_last_raw_data) {
        RV_dibujarGrafico(window.rv_last_raw_data, window.rv_last_agrupacion);
    }
};

function RV_formatearMes(mes) {
    if (!mes || mes.indexOf('-') === -1) return mes || '';
    const meses = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
    const [anio, num] = mes.split('-');
    return (meses[parseInt(num, 10) - 1] || num) + ' ' + anio;
}

function RV_generarColores(cantidad) {
    const paleta = [
        'rgba(54, 162, 235, 0.7)', 'rgba(255, 99, 132, 0.7)', 'rgba(75, 192, 192, 0.7)',
        'rgba(255, 206, 86, 0.7)', 'rgba(153, 102, 255, 0.7)', 'rgba(255, 159, 64, 0.7)',
        'rgba(201, 203, 207, 0.7)', 'rgba(100, 200, 100, 0.7)', 'rgba(200, 100, 200, 0.7)',
        'rgba(100, 100, 200, 0.7)', 'rgba(200, 200, 100, 0.7)', 'rgba(100, 200, 200, 0.7)'
    ];
    let colores = [];
    for(let i=0; i<cantidad; i++) {
        colores.push(paleta[i % paleta.length]);
    }
    return colores;
}

function RV_dibujarGrafico(rawData, agrupacion) {
    window.rv_last_raw_data = rawData;
    window.rv_last_agrupacion = agrupacion;
    
    const ctx = document.getElementById('reporteChart').getContext('2d');
    
    if (chartInstance) {
        chartInstance.destroy();
    }

    let labels = [];
    let dataTotales = [];
    let defaultType = 'bar';
    // Unidades por producto y mes: el gráfico es la curva de unidades vendidas por mes
    // (suma de todos los productos), no un importe: sin "$" en el eje ni en la leyenda.
    const esUnidades = (RV_esPorPeriodo(agrupacion) || agrupacion === 'CLIENTE_CATEGORIA');

    if (RV_esPorPeriodo(agrupacion)) {
        const meses = window.rv_last_meses || {};
        labels = Object.keys(meses).map(m => meses[m]);
        dataTotales = Object.keys(meses).map(m => rawData.reduce((acc, r) => acc + (parseFloat((r.meses || {})[m]) || 0), 0));
        defaultType = 'line';
    } else if (agrupacion === 'CLIENTE_CATEGORIA') {
        // Unidades por categoría (suma de todos los clientes de la tabla).
        const cats = window.rv_last_categorias || [];
        labels = cats.map(c => c[1]);
        dataTotales = cats.map(c => rawData.reduce((acc, r) => acc + (parseFloat((r.categorias || {})[c[0]]) || 0), 0));
    } else if (agrupacion && agrupacion.startsWith('RENT_')) {
        // Rentabilidad: utilidad de cada fila (por mes, en orden de tiempo y como línea).
        let datos = [...rawData];
        if (agrupacion === 'RENT_MES') {
            datos.sort((a, b) => (a.mes > b.mes ? 1 : -1));
            labels = datos.map(r => RV_formatearMes(r.mes));
            defaultType = 'line';
        } else {
            datos = datos.slice(0, 30);
            labels = datos.map(r => agrupacion === 'RENT_CATEGORIA' ? (r.categoria_nombre || 'Sin categoría')
                                 : agrupacion === 'RENT_MARCA' ? (r.marca_nombre || 'Sin marca')
                                 : agrupacion === 'RENT_CLIENTE' ? r.cliente_nombre
                                 : agrupacion === 'RENT_VENDEDOR' ? (r.vendedor_nombre || 'Sin vendedor')
                                 : r.producto_nombre);
        }
        dataTotales = datos.map(r => parseFloat(r.utilidad) || 0);
    } else if (agrupacion === 'CLIENTE') {
        labels = rawData.map(r => r.cliente_nombre);
        dataTotales = rawData.map(r => parseFloat(r.total));
    } else if (agrupacion === 'PRODUCTO') {
        labels = rawData.map(r => r.producto_nombre);
        dataTotales = rawData.map(r => parseFloat(r.total_venta));
        defaultType = 'bar';
    } else if (agrupacion === 'VARIANTE') {
        labels = rawData.map(r => r.producto_nombre + ' (' + r.variante_nombre + ': ' + r.variante_valor + ')');
        dataTotales = rawData.map(r => parseFloat(r.total));
        defaultType = 'bar';
    } else if (agrupacion === 'FECHA') {
        let sortedData = [...rawData].sort((a, b) => new Date(a.fecha) - new Date(b.fecha));
        labels = sortedData.map(r => r.fecha);
        dataTotales = sortedData.map(r => parseFloat(r.total));
        defaultType = 'line';
    } else if (agrupacion === 'CAJERO') {
        labels = rawData.map(r => r.cajero_nombre);
        dataTotales = rawData.map(r => parseFloat(r.total));
        defaultType = 'bar';
    } else if (agrupacion === 'MES') {
        let sortedData = [...rawData].sort((a, b) => (a.mes > b.mes ? 1 : -1));
        labels = sortedData.map(r => RV_formatearMes(r.mes));
        dataTotales = sortedData.map(r => parseFloat(r.total));
        defaultType = 'line';
    } else {
        let limitData = rawData.slice(0, 30).reverse();
        labels = limitData.map(r => r.numero_factura);
        dataTotales = limitData.map(r => parseFloat(r.total));
        defaultType = 'bar';
    }

    const selectEl = document.getElementById('rv-tipo-grafico');
    let type = selectEl ? selectEl.value : 'auto';
    if (type === 'auto') {
        type = defaultType;
    }

    let backgroundColor = 'rgba(54, 162, 235, 0.5)';
    let borderColor = 'rgba(54, 162, 235, 1)';
    
    if (type === 'pie' || type === 'doughnut') {
        backgroundColor = RV_generarColores(labels.length);
        borderColor = backgroundColor.map(c => c.replace('0.7', '1'));
    }

    chartInstance = new Chart(ctx, {
        type: type,
        data: {
            labels: labels,
            datasets: [{
                label: esUnidades ? 'Unidades vendidas'
                     : (agrupacion && agrupacion.startsWith('RENT_')) ? 'Utilidad bruta ($)'
                     : (agrupacion === 'PRODUCTO' ? 'Total Venta sin IVA ($)' : 'Gran Total ($)'),
                data: dataTotales,
                backgroundColor: backgroundColor,
                borderColor: borderColor,
                borderWidth: (type === 'pie' || type === 'doughnut') ? 1 : 2,
                tension: 0.3,
                fill: type === 'line' ? true : false
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: (type === 'pie' || type === 'doughnut' || type === 'line') }
            },
            scales: (type === 'pie' || type === 'doughnut') ? {} : {
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: function(value) { return esUnidades ? value : '$' + value; }
                    }
                }
            }
        }
    });
}

/* ════════════════════════════════════════════════════
   CABECERAS Y ORDEN DE LA TABLA
   Columnas de cada agrupación: [clave de orden, etiqueta, clases]. La clave tiene que
   existir en ReporteVentasRepository::ORDEN_COLUMNAS del mismo modo; si no, el servidor
   la ignora y usa su orden por defecto. `def` es ese orden por defecto, y solo sirve para
   pintar la flecha en la columna correcta mientras el usuario no elija otra.
════════════════════════════════════════════════════ */
// Columnas de importes de las vistas de rentabilidad (el precio y costo promedio por
// unidad solo en la vista por producto).
function RV_colsRentabilidad(conPromedios) {
    return [
        ['cantidad_vendida',  'Cantidad',         'text-end'],
        ...(conPromedios ? [
            ['precio_promedio', 'Precio prom.',   'text-end'],
            ['costo_promedio',  'Costo prom.',    'text-end'],
        ] : []),
        ['total_venta',       'Venta sin IVA',    'text-end'],
        ['costo',             'Costo',            'text-end'],
        ['utilidad',          'Utilidad',         'text-end'],
        ['margen',            'Margen %',         'text-end'],
        ['markup',            'Markup %',         'text-end'],
        ['pct_utilidad',      '% Utilidad',       'text-end pe-4'],
    ];
}

const RV_COLUMNAS = {
    CLIENTE: {
        def: ['total', 'DESC'],
        cols: [
            ['cliente_nombre',    'Cliente',          'ps-4'],
            // Reemplaza a "Nro Facturas": lo pendiente de cobro de los documentos del
            // reporte. El número de documentos sigue visible al pasar el mouse por el nombre.
            ['saldo',             'Saldo x Cobrar',   'text-end'],
            ['base_0',            'Base 0% / Exento', 'text-end'],
            ['base_iva',          'Base IVA',         'text-end'],
            ['valor_iva',         'Total IVA',        'text-end'],
            ['total',             'Gran Total',       'text-end pe-4'],
        ]
    },
    // Total Venta es sin impuestos; los % son la participación sobre el total del reporte.
    PRODUCTO: {
        def: ['cantidad_vendida', 'DESC'],
        cols: [
            ['producto_codigo',   'Código',           'ps-4'],
            ['producto_nombre',   'Producto',         ''],
            ['unidad_medida',     'Unidad de Medida', ''],
            ['total_venta',       'Total Venta',      'text-end'],
            ['cantidad_vendida',  'Cantidad',         'text-end'],
            ['pct_venta',         '% Venta',          'text-end'],
            ['pct_unidades',      '% Unidades',       'text-end pe-4'],
        ]
    },
    VARIANTE: {
        def: ['cantidad_vendida', 'DESC'],
        cols: [
            ['producto_nombre',   'Producto',         'ps-4'],
            ['variante_nombre',   'Variante',         ''],
            ['cantidad_vendida',  'Cantidad Vendida', 'text-center'],
            ['tarifa_iva',        'Tipo IVA',         'text-center'],
            ['base_0',            'Base 0% / Exento', 'text-end'],
            ['base_iva',          'Base IVA',         'text-end'],
            ['valor_iva',         'Total IVA',        'text-end'],
            ['total',             'Gran Total',       'text-end pe-4'],
        ]
    },
    FECHA: {
        def: ['fecha', 'DESC'],
        cols: [
            ['fecha',             'Fecha',            'ps-4'],
            ['cantidad_facturas', 'Nro Facturas',     'text-center'],
            ['base_0',            'Base 0% / Exento', 'text-end'],
            ['base_iva',          'Base IVA',         'text-end'],
            ['valor_iva',         'Total IVA',        'text-end'],
            ['total',             'Gran Total',       'text-end pe-4'],
        ]
    },
    CAJERO: {
        def: ['total', 'DESC'],
        cols: [
            ['cajero_nombre',     'Cajero',           'ps-4'],
            ['cantidad_facturas', 'Nro Documentos',   'text-center'],
            ['base_0',            'Base 0% / Exento', 'text-end'],
            ['base_iva',          'Base IVA',         'text-end'],
            ['valor_iva',         'Total IVA',        'text-end'],
            ['total',             'Gran Total',       'text-end pe-4'],
        ]
    },
    MES: {
        def: ['mes', 'DESC'],
        cols: [
            ['mes',               'Mes',              'ps-4'],
            ['cantidad_facturas', 'Nro Facturas',     'text-center'],
            ['base_0',            'Base 0% / Exento', 'text-end'],
            ['base_iva',          'Base IVA',         'text-end'],
            ['valor_iva',         'Total IVA',        'text-end'],
            ['total',             'Gran Total',       'text-end pe-4'],
        ]
    },
    // Unidades por producto y mes: entre Descripción y Total van las columnas de mes, que
    // dependen del período consultado (las arma RV_columnasDe con res.meses; la clave de
    // orden de cada una es `mes:YYYY-MM`, que el servidor valida contra ese mismo período).
    PRODUCTO_MES: {
        def: ['total_unidades', 'DESC'],
        cols: [
            ['producto_codigo',   'Código',           'ps-4'],
            ['producto_nombre',   'Descripción',      ''],
            ['total_unidades',    'Total',            'text-end pe-4'],
        ]
    },
    // Unidades y precio promedio por producto: igual, con una columna por mes o por año.
    PRODUCTO_PRECIO: {
        def: ['total_unidades', 'DESC'],
        cols: [
            ['producto_codigo',   'Código',           'ps-4'],
            ['producto_nombre',   'Descripción',      ''],
            ['total_unidades',    'Total',            'text-end pe-4'],
        ]
    },
    // Unidades por cliente y categoría: entre Cliente y los totales van las columnas de
    // categoría del resultado (res.categorias, clave de orden `cat:<clave>`).
    CLIENTE_CATEGORIA: {
        def: ['total_venta', 'DESC'],
        cols: [
            ['cliente_nombre',    'Cliente',          'ps-4'],
            ['total_unidades',    'Total Unidades',   'text-end'],
            ['total_venta',       'Total Venta sin IVA', 'text-end pe-4'],
        ]
    },
    // Rentabilidad (venta sin impuestos − costo): mismas claves que el catálogo
    // ColumnasReporte (las apagadas por defecto llegan en RV_OCULTAS y no se dibujan).
    RENT_PRODUCTO: {
        def: ['utilidad', 'DESC'],
        cols: [
            ['producto_codigo',   'Código',           'ps-4'],
            ['producto_nombre',   'Producto',         ''],
            ['categoria_nombre',  'Categoría',        ''],
            ['marca_nombre',      'Marca',            ''],
            ...RV_colsRentabilidad(true),
        ]
    },
    RENT_CATEGORIA: {
        def: ['utilidad', 'DESC'],
        cols: [
            ['categoria_nombre',  'Categoría',        'ps-4'],
            ['productos',         'Productos',        'text-center'],
            ...RV_colsRentabilidad(false),
        ]
    },
    RENT_MARCA: {
        def: ['utilidad', 'DESC'],
        cols: [
            ['marca_nombre',      'Marca',            'ps-4'],
            ['productos',         'Productos',        'text-center'],
            ...RV_colsRentabilidad(false),
        ]
    },
    RENT_MES: {
        def: ['mes', 'ASC'],
        cols: [
            ['mes',               'Mes',              'ps-4'],
            ['productos',         'Productos',        'text-center'],
            ...RV_colsRentabilidad(false),
        ]
    },
    RENT_CLIENTE: {
        def: ['utilidad', 'DESC'],
        cols: [
            ['cliente_nombre',    'Cliente',          'ps-4'],
            ['productos',         'Productos',        'text-center'],
            ...RV_colsRentabilidad(false),
        ]
    },
    RENT_VENDEDOR: {
        def: ['utilidad', 'DESC'],
        cols: [
            ['vendedor_nombre',   'Vendedor',         'ps-4'],
            ['clientes',          'Clientes',         'text-center'],
            ['productos',         'Productos',        'text-center'],
            ...RV_colsRentabilidad(false),
        ]
    },
    NINGUNO: {
        def: ['fecha_emision', 'DESC'],
        cols: [
            ['fecha_emision',     'Fecha',            'ps-4'],
            ['numero_factura',    'Nro Documento',    ''],
            ['tipo_doc',          'Tipo',             ''],
            ['cliente_nombre',    'Cliente',          ''],
            ['estado',            'Estado',           'text-center'],
            ['vendedor_nombre',   'Vendedor',         ''],
            ['usuario_nombre',    'Usuario',          ''],
            ['base_0',            'Base 0% / Exento', 'text-end'],
            ['base_iva',          'Base IVA',         'text-end'],
            ['valor_iva',         'Total IVA',        'text-end'],
            ['total',             'Gran Total',       'text-end pe-4'],
            ['retenciones',       'Retenciones',      'text-end pe-4'],
        ]
    }
};

// Orden actual, tal como viajará al servidor (columna vacía = orden por defecto).
function RV_ordenActual() {
    return [
        document.getElementById('rv_orden_col').value,
        (document.getElementById('rv_orden_dir').value || 'DESC').toUpperCase()
    ];
}

function RV_fijarOrden(col, dir) {
    document.getElementById('rv_orden_col').value = col;
    document.getElementById('rv_orden_dir').value = dir;
}

/**
 * Engancha las cabeceras recién dibujadas y marca con la flecha la columna que ordena.
 * No se usa CMG_initSort a propósito: ese motor persiste con guardarOrdenacionVista, que
 * recarga la página entera, y aquí los filtros viven solo en el formulario (se perderían).
 * La preferencia se guarda igual, con CMG_guardarVista({reload:false}), y el reporte se
 * regenera por AJAX; al ir el orden en el formulario, el Excel y el PDF lo respetan.
 */
function RV_engancharOrden(modo) {
    let [col, dir] = RV_ordenActual();
    if (!col) { [col, dir] = RV_COLUMNAS[modo].def; }

    document.querySelectorAll('#rv_thead .sortable-header[data-sort]').forEach(th => {
        if (th.dataset.sort === col) {
            const icono = th.querySelector('i');
            if (icono) {
                icono.className = (dir === 'ASC')
                    ? 'bi bi-sort-alpha-down text-primary ms-1'
                    : 'bi bi-sort-alpha-up text-primary ms-1';
            }
        }
        th.addEventListener('click', function () {
            const [colActual, dirActual] = RV_ordenActual();
            const nuevaDir = (th.dataset.sort === colActual && dirActual === 'ASC') ? 'DESC' : 'ASC';
            RV_fijarOrden(th.dataset.sort, nuevaDir);
            if (typeof window.CMG_guardarVista === 'function') {
                window.CMG_guardarVista(RUTA_MODULO, { '__ordenCol__': th.dataset.sort, '__ordenDir__': nuevaDir }, { reload: false });
            }
            // Con filtros sin aplicar no se consulta: el orden queda guardado y se usa al pulsar Mostrar.
            if (!window.rv_filtros_pendientes) window.RV_generarReporte();
        });
    });
}

// Columnas de un modo. En PRODUCTO_MES intercala una columna por cada mes recibido
// ({'YYYY-MM': 'Ene 2026', …}) entre la descripción y el total.
function RV_columnasDe(modo, meses) {
    // Sin las columnas que la empresa ocultó en pantalla para esta agrupación (botón
    // «Personalizar»; el servidor pinta las filas con la misma lista: res.ocultas).
    const ocultas = (window.RV_OCULTAS && window.RV_OCULTAS[modo]) || [];
    const base = RV_COLUMNAS[modo].cols.filter(c => !ocultas.includes(c[0]));
    if (modo === 'CLIENTE_CATEGORIA') {
        // El nombre de la categoría lo escribe el usuario: se escapa antes de ir al innerHTML.
        const esc = s => String(s).replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
        const colsCat = (Array.isArray(meses) ? meses : []).map(([clave, nombre]) => ['cat:' + clave, esc(nombre), 'text-end']);
        // Las categorías van entre el cliente y los totales.
        return [...base.filter(c => c[0] === 'cliente_nombre'), ...colsCat, ...base.filter(c => c[0] !== 'cliente_nombre')];
    }
    if (modo === 'NINGUNO') {
        // Notas de crédito: columna "Motivo" tras el cliente (el servidor pinta la celda con
        // la misma regla: ReporteVentasController::conMotivo()).
        const esNc = document.getElementById('rv_tipo_documento')?.value === 'NOTA_CREDITO';
        if (!esNc) return base;
        // "Motivo" va tras Fecha, Nro Documento, Tipo y Cliente (las que estén visibles).
        const antes = base.filter(c => ['fecha_emision', 'numero_factura', 'tipo_doc', 'cliente_nombre'].includes(c[0]));
        return [...antes, ['motivo', 'Motivo', ''], ...base.filter(c => !antes.includes(c))];
    }
    if (!RV_esPorPeriodo(modo)) return base;
    const colsMes = Object.keys(meses || {}).map(m => ['mes:' + m, meses[m], 'text-end']);
    // Los meses van entre código/descripción y el total.
    return [...base.filter(c => c[0] !== 'total_unidades'), ...colsMes, ...base.filter(c => c[0] === 'total_unidades')];
}

// Vista que el reporte tiene en pantalla: la ventana «Personalizar» se abre en ella.
window.CMG_vistaReporteActual = function () {
    const v = document.getElementById('rv_agrupar_por')?.value || 'NINGUNO';
    return RV_COLUMNAS[v] ? v : 'NINGUNO';
};

// Tras guardar la personalización: se toman las columnas ocultas nuevas y, si ya había un
// reporte en pantalla, se vuelve a consultar (las filas las pinta el servidor).
document.addEventListener('reportePersonalizado', function (e) {
    const vistas = e.detail && e.detail.vistas;
    if (Array.isArray(vistas)) {
        window.RV_OCULTAS = window.RV_OCULTAS || {};
        vistas.forEach(v => { window.RV_OCULTAS[v.vista] = v.columnas.filter(c => !c.pantalla).map(c => c.clave); });
    }
    if (!window.rv_filtros_pendientes) window.RV_generarReporte();
});

// Dibuja la cabecera del modo y devuelve el número de columnas (para los colspan).
function RV_dibujarCabecera(agruparPor, meses) {
    const modo = RV_COLUMNAS[agruparPor] ? agruparPor : 'NINGUNO';
    const cols = RV_columnasDe(modo, meses);

    // Un orden guardado de otra agrupación (p. ej. "Cliente" al pasar a "Por mes") no
    // aplica aquí: se vuelve al orden por defecto del modo. Un mes de otro período
    // (`mes:…`) se conserva hasta conocer los meses del nuevo: el servidor lo ignora si
    // no está en el período y ordena por el total.
    const [colActual] = RV_ordenActual();
    if (colActual && !cols.some(c => c[0] === colActual)
        && !(RV_esPorPeriodo(modo) && colActual.startsWith('mes:'))
        && !(modo === 'CLIENTE_CATEGORIA' && colActual.startsWith('cat:'))) RV_fijarOrden('', 'DESC');

    document.getElementById('rv_thead').innerHTML =
        '<tr class="text-secondary" style="font-family: \'Outfit\', sans-serif;">'
        + cols.map(([clave, etiqueta, clases]) =>
            `<th class="${clases} sortable-header" role="button" data-sort="${clave}" title="Ordenar por ${etiqueta}">`
            + `${etiqueta} <i class="bi bi-arrow-down-up small text-muted ms-1"></i></th>`
          ).join('')
        + '</tr>';

    RV_engancharOrden(modo);
    return cols.length;
}

window.RV_exportarExcel = function() {
    const form = document.getElementById('form-filtros-reporte');
    const params = new URLSearchParams(new FormData(form)).toString();
    CMG_descargar(BASE_URL + '/' + RUTA_MODULO + '/exportExcel?' + params);
};

window.RV_exportarPDF = function() {
    const form = document.getElementById('form-filtros-reporte');
    const params = new URLSearchParams(new FormData(form)).toString();
    CMG_descargar(BASE_URL + '/' + RUTA_MODULO + '/exportPdf?' + params);
};

/* ════════════════════════════════════════════════════
   PANEL LATERAL: detalle del documento al hacer clic
   en una fila del reporte detallado. Delegado en
   document porque el tbody se re-renderiza por AJAX.
   Las filas agrupadas no llevan data-doc-id.
════════════════════════════════════════════════════ */
document.addEventListener('click', function (e) {
    const tr = e.target.closest('tr[data-doc-id]');
    if (!tr) return;
    if (e.target.closest('button, a, input, select, label')) return;
    if (typeof window.CMG_abrirPreviewDoc !== 'function') return;

    window.CMG_abrirPreviewDoc(tr.dataset.docId, tr.dataset.docTipo, {
        numero:      tr.dataset.docNumero || '',
        sujetoLabel: 'Cliente',
        sujeto:      tr.dataset.docSujeto || ''
    });
});

/* ════════════════════════════════════════════════════
   RENTABILIDAD: DETALLE DE UNA FILA
   Clic en una fila de cualquier vista de rentabilidad → ventana con los documentos y
   productos que la forman (ReporteVentasController::detalleRentabilidadAjax), peor
   utilidad primero, con el origen del costo y la posible causa. Usa los mismos filtros
   con que se generó la tabla (rv_last_params), así el detalle suma lo de la fila.
════════════════════════════════════════════════════ */
const RV_CAUSAS = {
    precio_bajo_costo: ['Precio bajo el costo', 'danger',    'Se vendió a un precio unitario menor que su costo unitario.'],
    descuento_alto:    ['Descuento alto',       'danger',    'Sin el descuento la línea cubría el costo; con el descuento quedó por debajo.'],
    costo_atipico:     ['Costo fuera de lo normal', 'warning', 'El costo unitario de esta salida supera en más de 30 % el costo promedio del producto en este detalle. Revise las entradas del producto en el Kardex (Reporte de Inventarios → Movimientos): suele ser una compra o un ajuste cargado con un costo equivocado.'],
    nc_sin_reingreso:  ['NC sin reingreso',     'warning',   'La nota de crédito restó la venta pero no reingresó el producto al inventario: su costo es estimado con la ficha o 0.'],
    kit:               ['Kit',                  'info',      'El costo incluye los componentes del kit que descargó el documento.'],
    sin_costo:         ['Sin costo',            'secondary', 'La venta no tiene costo: la salida del kardex se registró con costo 0 o, si no movió inventario, la ficha del producto no tiene costo. La utilidad sale igual a la venta.'],
    costo_estimado:    ['Costo estimado',       'secondary', 'El documento no movió inventario: el costo se estimó con el costo de la ficha del producto.'],
};
const RV_ORIGENES = {
    kardex:     'Kardex',
    kardex_kit: 'Kardex + kit',
    kit:        'Componentes del kit',
    ficha:      'Estimado (ficha)',
    sin_costo:  'Sin costo',
};

function RV_esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
}
function RV_num(v, dec = 2) {
    return (parseFloat(v) || 0).toLocaleString('en-US', { minimumFractionDigits: dec, maximumFractionDigits: dec });
}
function RV_fechaDmy(f) {
    const m = String(f || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    return m ? `${m[3]}-${m[2]}-${m[1]}` : (f || '');
}

document.addEventListener('click', function (e) {
    const tr = e.target.closest('#rv_tbody tr[data-rent-titulo]');
    if (!tr || e.target.closest('button, a, input, select, label')) return;
    const vista = window.rv_tabla_agrupacion || '';
    if (!vista.startsWith('RENT_') || !window.rv_last_params) return;
    RV_abrirDetalleRentabilidad(vista, tr.dataset.rentId || '0', tr.dataset.rentValor || '', tr.dataset.rentTitulo || '');
});

function RV_abrirDetalleRentabilidad(vista, id, valor, titulo) {
    const modalEl = document.getElementById('rv-modal-rent-detalle');
    if (!modalEl) return;
    document.getElementById('rv-rent-det-nombre').textContent = titulo || 'Detalle de la rentabilidad';
    document.getElementById('rv-rent-det-resumen').innerHTML = '';
    document.getElementById('rv-rent-det-causas').classList.add('d-none');
    document.getElementById('rv-rent-det-pie').textContent = '';
    const tbody = document.getElementById('rv-rent-det-tbody');
    tbody.innerHTML = '<tr><td colspan="14" class="text-center py-4"><div class="spinner-border spinner-border-sm text-primary"></div> <span class="text-muted ms-2">Cargando documentos…</span></td></tr>';
    bootstrap.Modal.getOrCreateInstance(modalEl).show();

    const body = window.rv_last_params + '&rent_vista=' + encodeURIComponent(vista)
               + '&rent_id=' + encodeURIComponent(id) + '&rent_valor=' + encodeURIComponent(valor);
    fetch(BASE_URL + '/' + RUTA_MODULO + '/detalleRentabilidadAjax', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
        body: body
    })
    .then(r => r.json())
    .then(res => {
        if (!res.ok) throw new Error(res.error || 'No se pudo cargar el detalle.');
        RV_pintarDetalleRentabilidad(res);
    })
    .catch(err => {
        tbody.innerHTML = `<tr><td colspan="14" class="text-center py-4 text-danger">${RV_esc(err.message)}</td></tr>`;
    });
}

function RV_pintarDetalleRentabilidad(res) {
    const t = res.totales || {};
    const util = parseFloat(t.utilidad) || 0;
    const kpi = (lbl, val, cls = '') => `<div><div class="text-muted" style="font-size:.65rem;">${lbl}</div><div class="fw-bold ${cls}">${val}</div></div>`;
    document.getElementById('rv-rent-det-resumen').innerHTML =
        kpi('VENTA SIN IVA', '$' + RV_num(t.venta))
        + kpi('COSTO', '$' + RV_num(t.costo))
        + kpi('UTILIDAD', (util < 0 ? '-$' : '$') + RV_num(Math.abs(util)), util < 0 ? 'text-danger' : 'text-success')
        + kpi('MARGEN', RV_num(t.margen) + '%');

    const filas = res.filas || [];
    // Resumen de causas: cuántas líneas tiene cada una.
    const resumen = {};
    filas.forEach(f => (f.causas || []).forEach(c => { resumen[c] = (resumen[c] || 0) + 1; }));
    const cajaCausas = document.getElementById('rv-rent-det-causas');
    const claves = Object.keys(RV_CAUSAS).filter(c => resumen[c]);
    if (claves.length) {
        cajaCausas.innerHTML = '<span class="text-muted me-2">Posibles causas:</span>' + claves.map(c => {
            const [lbl, color, tip] = RV_CAUSAS[c];
            return `<span class="badge bg-${color} bg-opacity-10 text-${color} border border-${color} border-opacity-25 me-1 fw-normal" title="${RV_esc(tip)}">`
                 + `${lbl}: ${resumen[c]} línea${resumen[c] !== 1 ? 's' : ''}</span>`;
        }).join('');
        cajaCausas.classList.remove('d-none');
    }

    const tbody = document.getElementById('rv-rent-det-tbody');
    window.rv_det_filas = filas;
    if (!filas.length) {
        tbody.innerHTML = '<tr><td colspan="14" class="text-center py-4 text-muted">No hay documentos para esta fila con los filtros aplicados.</td></tr>';
        document.getElementById('rv-rent-det-pie').textContent = '';
        return;
    }
    tbody.innerHTML = filas.map((f, i) => {
        const u = parseFloat(f.utilidad) || 0;
        const causas = (f.causas || []).map(c => {
            const [lbl, color, tip] = RV_CAUSAS[c] || [c, 'secondary', ''];
            return `<span class="badge bg-${color} bg-opacity-10 text-${color} border border-${color} border-opacity-25 fw-normal me-1" title="${RV_esc(tip)}">${lbl}</span>`;
        }).join('');
        const tipCosto = (f.costo_promedio !== null && f.costo_promedio !== undefined)
            ? 'Costo promedio del producto en este detalle: ' + RV_num(f.costo_promedio, 4) : '';
        const nc = f.es_nc ? '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 fw-normal me-1">NC</span>' : '';
        const est = f.establecimiento ? `<span class="text-muted me-1">${RV_esc(f.establecimiento)}</span>` : '';
        const decCant = Math.abs((parseFloat(f.cantidad) || 0) % 1) > 0.00001 ? 2 : 0;
        return `<tr class="${u < 0 ? 'rv-det-neg' : ''}">`
            + `<td class="ps-3">${RV_fechaDmy(f.fecha)}</td>`
            + `<td>${nc}${est}<a href="#" class="rv-det-doc fw-semibold" data-i="${i}" title="Ver el documento">${RV_esc(f.numero)}</a></td>`
            + `<td class="rv-det-texto" title="${RV_esc(f.cliente_nombre + ' ' + f.cliente_ruc)}">${RV_esc(f.cliente_nombre)}</td>`
            + `<td class="rv-det-texto" title="${RV_esc(f.producto_codigo + ' ' + f.producto_nombre)}">${RV_esc(f.producto_nombre)}</td>`
            + `<td class="text-end">${RV_num(f.cantidad, decCant)}</td>`
            + `<td class="text-end">${RV_num(f.precio_unitario)}</td>`
            + `<td class="text-end">${RV_num(f.descuento)}</td>`
            + `<td class="text-end">${RV_num(f.venta)}</td>`
            + `<td class="text-end" title="${RV_esc(tipCosto)}">${RV_num(f.costo_unitario)}</td>`
            + `<td class="text-end">${RV_num(f.costo)}</td>`
            + `<td>${RV_esc(RV_ORIGENES[f.origen] || f.origen)}</td>`
            + `<td class="text-end fw-bold ${u < 0 ? 'text-danger' : 'text-success'}">${RV_num(u)}</td>`
            + `<td class="text-end ${u < 0 ? 'text-danger' : ''}">${RV_num(f.margen)}%</td>`
            + `<td class="pe-3">${causas}</td>`
            + '</tr>';
    }).join('');

    const n = filas.length, tot = res.total_filas || n;
    document.getElementById('rv-rent-det-pie').textContent = res.recortado
        ? `Se muestran las ${n} líneas con menor utilidad de ${tot}. Acote los filtros para ver el resto.`
        : `${n} línea${n !== 1 ? 's' : ''} (documento + producto). Peor utilidad primero.`;
}

// Clic en el número de documento → panel lateral del documento (el mismo del detallado).
document.addEventListener('click', function (e) {
    const a = e.target.closest('#rv-rent-det-tbody a.rv-det-doc');
    if (!a) return;
    e.preventDefault();
    const f = (window.rv_det_filas || [])[parseInt(a.dataset.i, 10)];
    if (!f || typeof window.CMG_abrirPreviewDoc !== 'function') return;
    window.CMG_abrirPreviewDoc(f.id_doc, f.doc_tipo, {
        numero:      f.numero || '',
        sujetoLabel: 'Cliente',
        sujeto:      f.cliente_nombre || ''
    });
});
