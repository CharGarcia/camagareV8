/**
 * Estados Financieros — "Cuadre con módulos": la Comprobación con Contabilidad vista desde
 * la contabilidad. Al generar el Estado de Situación Financiera se compara el saldo de cada
 * módulo (cuentas bancarias, cajas, tarjetas, Cuentas por Cobrar, Cuentas por Pagar,
 * Inventarios, Anticipos, Activos Fijos) con el de sus cuentas contables, y en la fila de cada
 * cuenta del balance que no cuadra aparece un botón que abre la pantalla común documento por
 * documento (public/js/comprobacion_contable.js). Servidor: App\Services\modulos\CuadreModulosService.
 * Además, el menú «Comparar» de la barra de botones abre cada comparación mes a mes (ver abajo).
 *
 * Usa `urlBase` (ruta de Estados Financieros) definida en la vista.
 */
(function () {
    'use strict';

    // Cómo se llama el saldo de cada módulo y qué explica la nota del detalle.
    const MODULOS = {
        banco: {
            etiquetaCuenta: 'cuenta del banco',
            etiqueta: 'Según Ingresos/Egresos',
            nota: '"Según Ingresos/Egresos" es el saldo en libros: saldo inicial de Saldos Iniciales más todos los cobros, pagos y traspasos de la cuenta, con los cheques desde que se emiten.',
            sinCuenta: 'se asigna en Formas de cobro y pago',
        },
        caja: {
            etiquetaCuenta: 'cuenta de caja',
            etiqueta: 'Según Ingresos/Egresos',
            nota: '"Según Ingresos/Egresos" es el saldo de la caja: saldo inicial de Saldos Iniciales más los cobros, menos los pagos, más los traspasos recibidos y menos los enviados (el mismo saldo que muestra Traspasos).',
            tipos: { traspaso: 'Traspaso' },
            sinCuenta: 'se asigna en Formas de cobro y pago',
        },
        anticipos_clientes: {
            etiquetaCuenta: 'cuenta de anticipos',
            etiqueta: 'Según Anticipos',
            nota: '"Según Anticipos" es lo que se debe a los clientes por anticipos: saldo inicial más los anticipos recibidos (ingresos con una opción de anticipo) menos los aplicados a cobros con la forma Anticipo. Es el total de la pestaña Anticipos de las fichas de cliente.',
            sinCuenta: 'se asigna a la opción de anticipo en Opciones de ingreso/egreso y a la forma de pago Anticipo',
        },
        anticipos_proveedores: {
            etiquetaCuenta: 'cuenta de anticipos',
            etiqueta: 'Según Anticipos',
            nota: '"Según Anticipos" es lo que los proveedores deben por anticipos entregados: saldo inicial más los anticipos entregados (egresos con una opción de anticipo) menos los aplicados a pagos con la forma Anticipo. Es el total de la pestaña Anticipos de las fichas de proveedor.',
            sinCuenta: 'se asigna a la opción de anticipo en Opciones de ingreso/egreso y a la forma de pago Anticipo',
        },
        tarjetas: {
            etiquetaCuenta: 'cuenta puente de la tarjeta',
            etiqueta: 'Según Ingresos/Conciliación',
            nota: 'Lo cobrado con la tarjeta (Ingresos) que la procesadora todavía no liquida: saldo inicial más los cobros, menos los pagos y traspasos, menos lo cruzado en las conciliaciones de tarjetas CERRADAS (en su fecha de conciliación). Una conciliación en borrador no resta: su asiento nace al cerrarla.',
            sinCuenta: 'se asigna en Formas de cobro y pago',
        },
        activos_costo: {
            etiquetaCuenta: 'cuenta del activo',
            etiqueta: 'Según Activos Fijos',
            nota: 'El valor de adquisición de los activos registrados, a su fecha de adquisición. El alta manual tiene su propio asiento; el activo que viene de una compra se contabiliza con el asiento de esa compra.',
            tipos: { activo_fijo: 'Activo', compra: 'Compra' },
            sinCuenta: 'se asigna en cada activo fijo',
        },
        activos_depreciacion: {
            etiquetaCuenta: 'cuenta de depreciación acumulada',
            etiqueta: 'Según Activos Fijos',
            nota: 'Lo depreciado en cada lote mensual generado en el módulo, al último día de su mes. La depreciación anterior al sistema solo existe en contabilidad y aparece en el saldo inicial.',
            tipos: { depreciacion: '' },
            sinCuenta: 'se asigna en cada activo fijo',
        },
        cxc: {
            etiquetaCuenta: 'cuenta por cobrar',
            etiqueta: 'Según Cartera',
            nota: '"Según Cartera" es la suma de los saldos de todas las facturas, recibos y saldos iniciales (incluidos los ya cobrados), con los cobros, retenciones y notas de crédito hasta cada fecha.',
        },
        cxp: {
            etiquetaCuenta: 'cuenta por pagar',
            etiqueta: 'Según Cartera',
            nota: '"Según Cartera" es la suma de los saldos de todas las compras, liquidaciones, facturas del exterior y saldos iniciales (incluidos los ya pagados), con los pagos, retenciones y notas de crédito hasta cada fecha.',
            tipos: { compra: 'Comprobante de compra' },
        },
        inventario: {
            etiquetaCuenta: 'cuenta de inventario',
            etiqueta: 'Según Kardex',
            nota: '"Según Kardex" es el valor del inventario por movimientos, de todas las bodegas: cada entrada suma su costo y cada salida resta el costo con que salió. No es el valor de la Valorización (stock por último costo).',
            tipos: {
                consignacion_venta: 'Consignación', retorno_cv: 'Retorno de consignación',
                FACTURACION_CV: 'Facturación de consignación', cambio_producto_cv: 'Cambio de producto',
                ajuste_manual: 'Ajuste manual', ajuste_inventario: 'Ajuste de inventario', carga_inventario: 'Carga de inventario', migracion: 'Migración',
                taller_orden: 'Orden de taller',
            },
        },
        // Estado de Resultados: se compara solo lo movido dentro del período (el inicio es cero).
        ventas: {
            etiquetaCuenta: 'cuenta de ventas',
            etiqueta: 'Según Ventas',
            nota: '"Según Ventas" es la venta neta del período: el subtotal sin impuestos (ya con descuentos) de las facturas autorizadas y los recibos emitidos, menos el de las notas de crédito autorizadas. Se compara con las cuentas de Subtotal y Descuento de Facturas y Recibos de Venta. Solo cuenta lo movido dentro de las fechas del reporte.',
            sinCuenta: 'se asigna en Configuración Contable (Subtotal de Facturas y Recibos de Venta)',
        },
        costo_ventas: {
            etiquetaCuenta: 'cuenta de costo de ventas',
            etiqueta: 'Según Kardex',
            nota: '"Según Kardex" es el costo con que salió la mercadería de cada factura y recibo de venta, menos el que volvió con cada nota de crédito. Se compara con las cuentas de Costo de Ventas. Solo cuenta lo movido dentro de las fechas del reporte.',
            sinCuenta: 'se asigna en Configuración Contable (Costo de Ventas)',
        },
        gastos_compras: {
            etiquetaCuenta: 'cuenta de gasto',
            etiqueta: 'Según Compras',
            nota: '"Según Compras" es lo que cada compra y liquidación de compra manda al gasto: su subtotal menos las líneas de productos inventariables (esas van a Inventario), más los otros rubros de terceros; las notas de crédito de compra restan. Se compara con las cuentas de Subtotal de Facturas de Compra, contando solo los asientos de compras y liquidaciones (los egresos, roles, depreciaciones y diarios que también usan esas cuentas no entran). Solo cuenta lo movido dentro de las fechas del reporte.',
            tipos: { compra: 'Comprobante de compra', liquidacion_compra: 'Liquidación de compra' },
            sinCuenta: 'se asigna en Configuración Contable (Subtotal de Facturas de Compra)',
        },
    };

    let filas = [];
    let periodo = { desde: '', hasta: '' };
    let turno = 0; // descarta la respuesta de un cuadre anterior si el reporte se volvió a generar

    const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const dinero = v => '$' + Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const descuadra = v => Math.abs(Number(v || 0)) >= 0.005;

    /** Fila del balance de una cuenta: la suya o, si el nivel elegido no la muestra, la de su cuenta padre más cercana. */
    function filaDeCuenta(filasBalance, codigo) {
        let mejor = null;
        filasBalance.forEach(tr => {
            const c = tr.dataset.efCuenta;
            if (!c || !String(codigo).startsWith(c)) return;
            if (!mejor || c.length > mejor.dataset.efCuenta.length) mejor = tr;
        });
        return mejor;
    }

    /**
     * Tras pintar el Estado de Situación Financiera: compara cada módulo con sus cuentas
     * contables y agrega al final la columna «Cuadre», con un botón «Revisar» en la fila de cada
     * cuenta que no cuadra (al final o al inicio del período). El botón abre el detalle documento por documento. No bloquea el reporte.
     */
    window.EF_cuadreMarcar = async function (desde, hasta, estado = 'situacion') {
        const miTurno = ++turno;
        filas = [];
        // Columna oculta con «Personalizar»: ni se consulta (el turno ya descartó una respuesta pendiente).
        if (typeof EF_col === 'function' && !EF_col('cuadre')) return;
        try {
            const resp = await fetch(`${urlBase}/cuadreModulosAjax?${new URLSearchParams({ fecha_inicio: desde, fecha_fin: hasta, estado })}`,
                { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!(resp.headers.get('content-type') || '').includes('application/json')) throw new Error(`HTTP ${resp.status}`);
            const json = await resp.json();
            if (miTurno !== turno || !json.ok) return;
            filas = json.data.filas || [];
            periodo = { desde, hasta };

            const filasBalance = [...document.querySelectorAll('#content-reporte tr[data-ef-cuenta]')];
            // Botones por fila del balance (una cuenta puede descuadrar con más de un módulo).
            const porFila = new Map();
            const puestos = new Set();
            filas.forEach((f, i) => {
                if (f.sin_cuentas || !(descuadra(f.fin.diferencia) || descuadra(f.inicio.diferencia))) return;
                (f.cuentas || []).forEach(c => {
                    const tr = filaDeCuenta(filasBalance, c.codigo);
                    const clave = `${i}:${filasBalance.indexOf(tr)}`;
                    if (!tr || puestos.has(clave)) return;
                    puestos.add(clave);
                    const enPeriodo = estado === 'resultados' ? ' en el período' : '';
                    const ayuda = `No cuadra con ${f.nombre}. Según el módulo${enPeriodo}: ${dinero(f.fin.libros)} · según contabilidad: ${dinero(f.fin.contable)}`
                        + ` · diferencia: ${dinero(f.fin.diferencia)}${descuadra(f.inicio.diferencia) ? ` (al inicio del período: ${dinero(f.inicio.diferencia)})` : ''}. Clic para ver el detalle y corregir.`;
                    const boton = `<button type="button" class="btn btn-warning btn-sm py-0 px-2 ef-btn-cuadre" style="font-size:.72rem;"
                        title="${esc(ayuda)}" onclick="EF_cuadreDetalle(${i})"><i class="bi bi-exclamation-triangle-fill me-1"></i>Revisar</button>`;
                    porFila.set(tr, (porFila.get(tr) || []).concat(boton));
                });
            });

            // Columna «Cuadre» al final, solo en las tablas que tienen algo que revisar: si todo
            // cuadra el balance queda igual. Las filas de grupo/espacio (una sola celda con
            // colspan) se alargan; las de total reciben una celda vacía.
            new Set([...porFila.keys()].map(tr => tr.closest('table'))).forEach(tabla => {
                if (!tabla || tabla.dataset.efCuadre) return;
                tabla.dataset.efCuadre = '1';
                tabla.querySelector('thead tr')?.insertAdjacentHTML('beforeend',
                    '<th class="text-center" style="width:1%; white-space:nowrap;" title="Cuentas que no cuadran con el saldo de su módulo">Cuadre</th>');
                tabla.querySelectorAll('tbody tr').forEach(tr => {
                    const botones = porFila.get(tr);
                    if (botones) {
                        tr.insertAdjacentHTML('beforeend', `<td class="text-center text-nowrap ef-td-cuadre"><div class="d-flex flex-column gap-1 align-items-center">${botones.join('')}</div></td>`);
                    } else if (tr.cells.length === 1 && tr.cells[0].colSpan > 1) {
                        tr.cells[0].colSpan += 1;
                    } else {
                        tr.insertAdjacentHTML('beforeend', '<td></td>');
                    }
                });
            });
        } catch (e) {
            console.error(e); // el reporte sigue sirviendo sin los botones
        }
    };

    // Al guardar o anular un asiento desde esta pantalla (ajuste o edición) el balance cambia: se
    // vuelve a generar, y con él la columna Cuadre y el aviso de asientos por corregir.
    ['asiento:guardado', 'asiento:anulado'].forEach(evento => document.addEventListener(evento, () => {
        if (typeof generarReporte === 'function'
            && document.querySelector('#content-reporte table, #content-reporte .ef-aviso-asientos')) generarReporte();
    }));

    window.EF_cuadreDetalle = function (i) {
        const f = filas[i];
        if (!f) return;
        abrirDetalle(f.modulo, f.nombre, periodo.desde, periodo.hasta, f.id_forma);
    };

    /** Pantalla común documento por documento de un módulo, en las fechas dadas. */
    function abrirDetalle(modulo, nombre, desde, hasta, idForma = null) {
        const m = MODULOS[modulo] || {};
        const params = new URLSearchParams({ modulo });
        if (idForma) params.set('forma', idForma);
        CMG_comprobacionContable.abrir({
            url: `${urlBase}/cuadreModuloDetalleAjax?${params}`,
            modulo: nombre,
            etiquetaLibros: m.etiqueta,
            etiquetaCuenta: m.etiquetaCuenta,
            nota: m.nota,
            tipos: m.tipos,
            // Asiento de ajuste: solo con permiso de crear en Asientos Contables (el servidor
            // lo vuelve a validar al guardar).
            ajuste: !!window.EF_PUEDE_CREAR_ASIENTO,
            desde,
            hasta,
        });
    }

    // ── Menú «Comparar» (barra de botones, junto a Supercías) ────────────────────────────────
    // Un solo botón para todas las comparaciones de los módulos contra la contabilidad, en las
    // fechas de los filtros (no hace falta haber generado el reporte):
    //  - Estado de Resultados ('mensual'): documentos del período mes a mes contra las cuentas de
    //    ventas, costo de ventas o gasto (CuadreModulosService::comparacionMensual()).
    //  - Estado de Situación ('saldos'): saldo del módulo contra el de sus cuentas al inicio y al
    //    cierre de cada mes (comparacionSaldos()).
    // Son de la empresa activa y sin centro de costo ni proyecto (los módulos no los distinguen):
    // si los filtros dicen otra cosa, las opciones se desactivan y el menú explica por qué.
    const fechaDMY = f => f ? `${f.substring(8, 10)}-${f.substring(5, 7)}-${f.substring(0, 4)}` : '';
    let comparacion = null; // última respuesta, para abrir el detalle de un mes

    /** Por qué no se puede comparar con los filtros actuales; null si se puede. */
    function motivoNoComparar() {
        const val = id => document.getElementById(id)?.value || '';
        if (!val('fecha_inicio') || !val('fecha_fin')) return 'Elija las fechas Desde y Hasta.';
        const est = typeof EF_establecimiento === 'function' ? EF_establecimiento() : '';
        if (est !== '' && est !== 'todos') {
            return 'Las comparaciones son del establecimiento activo: elíjalo (o «Todos») en el filtro, o cámbiese al otro establecimiento.';
        }
        if (parseInt(val('filtro_centro_costo'), 10) > 0 || parseInt(val('filtro_proyecto'), 10) > 0) {
            return 'Los módulos no distinguen centro de costo ni proyecto: quite esos filtros para comparar.';
        }
        return null;
    }

    const menu = document.getElementById('ef-menu-comparar');
    if (menu) {
        // Al abrir: activar o desactivar según los filtros, con el motivo arriba.
        document.getElementById('ef-btn-comparar')?.addEventListener('show.bs.dropdown', () => {
            const motivo = motivoNoComparar();
            const aviso = document.getElementById('ef-comparar-aviso');
            aviso.classList.toggle('d-none', !motivo);
            aviso.querySelector('div').textContent = motivo || '';
            menu.querySelectorAll('[data-ef-comparar]').forEach(b => { b.disabled = !!motivo; });
        });
        menu.addEventListener('click', e => {
            const b = e.target.closest('[data-ef-comparar]');
            if (!b || b.disabled || motivoNoComparar()) return;
            const desde = document.getElementById('fecha_inicio').value;
            const hasta = document.getElementById('fecha_fin').value;
            if (b.dataset.efTipo === 'saldos') window.EF_compararSaldosAbrir(b.dataset.efComparar, desde, hasta);
            else window.EF_compararAbrir(b.dataset.efComparar, desde, hasta);
        });
    }

    function modalComparar() {
        let el = document.getElementById('modalEfComparar');
        if (el) return el;
        document.body.insertAdjacentHTML('beforeend', `
            <div class="modal fade" id="modalEfComparar" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-xl modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header py-2">
                            <h5 class="modal-title fw-bold" id="efCompararTitulo"></h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body" id="efCompararCuerpo"></div>
                        <div class="modal-footer py-2">
                            <button type="button" class="btn btn-outline-warning btn-sm" id="efCompararDetalle"><i class="bi bi-search me-1"></i>Ver documento por documento</button>
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cerrar</button>
                        </div>
                    </div>
                </div>
            </div>`);
        return document.getElementById('modalEfComparar');
    }

    window.EF_compararAbrir = async function (modulo, desde, hasta) {
        const el = modalComparar();
        const cuerpo = document.getElementById('efCompararCuerpo');
        document.getElementById('efCompararTitulo').innerHTML = '<i class="bi bi-arrow-left-right text-primary me-2"></i>Comparando…';
        document.getElementById('efCompararDetalle').classList.add('d-none');
        cuerpo.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary"></div></div>';
        bootstrap.Modal.getOrCreateInstance(el).show();
        try {
            const resp = await fetch(`${urlBase}/comparacionMensualAjax?${new URLSearchParams({ modulo, fecha_inicio: desde, fecha_fin: hasta })}`,
                { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!(resp.headers.get('content-type') || '').includes('application/json')) throw new Error(`HTTP ${resp.status}`);
            const json = await resp.json();
            if (!json.ok) throw new Error(json.error || 'No se pudo hacer la comparación.');
            comparacion = json.data;
            pintarComparacion(comparacion);
        } catch (e) {
            cuerpo.innerHTML = `<div class="alert alert-danger small mb-0">${esc(e.message)}</div>`;
        }
    };

    function pintarComparacion(d) {
        const m = MODULOS[d.modulo] || {};
        document.getElementById('efCompararTitulo').innerHTML =
            `<i class="bi bi-arrow-left-right text-primary me-2"></i>${esc(d.titulo)} <small class="text-muted fw-normal">del ${fechaDMY(d.fecha_inicio)} al ${fechaDMY(d.fecha_fin)}</small>`;
        const cuerpo = document.getElementById('efCompararCuerpo');
        if (d.sin_cuentas) {
            cuerpo.innerHTML = `<div class="alert alert-warning small mb-0">No hay cuentas contables con qué comparar: ${esc(m.sinCuenta || 'revise Configuración Contable')}.</div>`;
            return;
        }

        // Columnas de documentos: la primera (facturas / compras) siempre; las demás solo si
        // tienen algo en el período. «Otros» solo si apareció un tipo no previsto.
        const claves = Object.keys(d.columnas).filter((k, i) => i === 0 || descuadra(d.total[k]));
        if (descuadra(d.total.otros)) claves.push('otros');
        const nombre = k => k === 'otros' ? 'Otros' : d.columnas[k];
        const num = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const celdaDif = f => descuadra(f.diferencia)
            ? `<td class="text-end fw-bold text-danger">${num(f.diferencia)}</td>`
            : '<td class="text-end text-success"><i class="bi bi-check-circle-fill"></i></td>';

        const filasHtml = d.filas.map((f, i) => {
            const vacio = !descuadra(f.documentos) && !descuadra(f.contabilidad);
            return `<tr class="${vacio ? 'text-muted' : ''}">
                <td class="text-nowrap">${esc(f.etiqueta)}</td>
                ${claves.map(k => `<td class="text-end">${num(f[k])}</td>`).join('')}
                <td class="text-end fw-bold">${num(f.documentos)}</td>
                <td class="text-end fw-bold">${num(f.contabilidad)}</td>
                ${celdaDif(f)}
                <td class="text-center">${descuadra(f.diferencia)
                    ? `<button type="button" class="btn btn-warning btn-sm py-0 px-2" style="font-size:.72rem;" title="Ver documento por documento de ${esc(f.etiqueta)}" onclick="EF_compararMes(${i})"><i class="bi bi-search"></i></button>`
                    : ''}</td>
            </tr>`;
        }).join('');
        const t = d.total;
        const cuadraTodo = !descuadra(t.diferencia) && !d.filas.some(f => descuadra(f.diferencia));

        cuerpo.innerHTML = `
            <div class="alert ${cuadraTodo ? 'alert-success' : 'alert-warning'} small py-2">
                ${cuadraTodo
                    ? '<i class="bi bi-check-circle-fill me-1"></i>Los documentos y la contabilidad cuadran en todos los meses del período.'
                    : `<i class="bi bi-exclamation-triangle-fill me-1"></i>Diferencia en el período: <strong>${dinero(t.diferencia)}</strong>. Use <i class="bi bi-search"></i> en el mes para ver documento por documento.`}
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle small mb-2" data-sin-cabecera-fija>
                    <thead class="table-light">
                        <tr>
                            <th>Mes</th>
                            ${claves.map(k => `<th class="text-end">${esc(nombre(k))}</th>`).join('')}
                            <th class="text-end">Total documentos</th>
                            <th class="text-end">${esc(d.etiqueta_contabilidad)}</th>
                            <th class="text-end">Diferencia</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>${filasHtml}</tbody>
                    <tfoot class="table-light fw-bold">
                        <tr>
                            <td>TOTAL</td>
                            ${claves.map(k => `<td class="text-end">${num(t[k])}</td>`).join('')}
                            <td class="text-end">${num(t.documentos)}</td>
                            <td class="text-end">${num(t.contabilidad)}</td>
                            ${celdaDif(t)}
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <p class="text-muted small mb-1">${esc(m.nota || '')} Valores sin IVA.</p>
            <p class="text-muted small mb-0"><strong>Cuentas comparadas:</strong> ${(d.cuentas || []).map(c => `${esc(c.codigo)} ${esc(c.nombre)}`).join(' · ')}</p>`;

        const btn = document.getElementById('efCompararDetalle');
        btn.classList.remove('d-none');
        btn.onclick = () => abrirDetalle(d.modulo, d.nombre, d.fecha_inicio, d.fecha_fin);
    }

    window.EF_compararMes = function (i) {
        const f = comparacion?.filas?.[i];
        if (!f) return;
        abrirDetalle(comparacion.modulo, `${comparacion.nombre} — ${f.etiqueta}`, f.desde, f.hasta);
    };

    // ── Comparaciones de saldo del menú «Comparar» (Estado de Situación) ──────────────────────
    // Saldo del módulo contra el de sus cuentas contables al inicio y al cierre de cada mes, con
    // lo que se movió cada mes de cada lado. «Dif. del mes» dice en qué mes nació (o se corrigió)
    // la diferencia: ahí está la lupa para ver documento por documento de ese mes.
    let compSaldos = null;

    window.EF_compararSaldosAbrir = async function (grupo, desde, hasta) {
        const el = modalComparar();
        const cuerpo = document.getElementById('efCompararCuerpo');
        document.getElementById('efCompararTitulo').innerHTML = '<i class="bi bi-arrow-left-right text-primary me-2"></i>Comparando…';
        document.getElementById('efCompararDetalle').classList.add('d-none');
        cuerpo.innerHTML = '<div class="text-center py-5"><div class="spinner-border text-primary"></div><div class="small text-muted mt-2">Calculando el saldo al cierre de cada mes…</div></div>';
        bootstrap.Modal.getOrCreateInstance(el).show();
        try {
            const resp = await fetch(`${urlBase}/comparacionSaldosAjax?${new URLSearchParams({ grupo, fecha_inicio: desde, fecha_fin: hasta })}`,
                { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!(resp.headers.get('content-type') || '').includes('application/json')) throw new Error(`HTTP ${resp.status}`);
            const json = await resp.json();
            if (!json.ok) throw new Error(json.error || 'No se pudo hacer la comparación.');
            compSaldos = json.data;
            pintarSaldos(compSaldos);
        } catch (e) {
            cuerpo.innerHTML = `<div class="alert alert-danger small mb-0">${esc(e.message)}</div>`;
        }
    };

    function pintarSaldos(d) {
        // Bancos, caja y tarjetas: varias partes (una por forma de pago o cuenta compartida).
        const banco = ['bancos', 'caja', 'tarjetas'].includes(d.grupo);
        const m = MODULOS[d.grupo === 'bancos' ? 'banco' : d.grupo] || {};
        document.getElementById('efCompararTitulo').innerHTML =
            `<i class="bi bi-arrow-left-right text-primary me-2"></i>${esc(d.titulo)} <small class="text-muted fw-normal">del ${fechaDMY(d.fecha_inicio)} al ${fechaDMY(d.fecha_fin)}</small>`;
        const cuerpo = document.getElementById('efCompararCuerpo');
        if (d.sin_cuentas) {
            cuerpo.innerHTML = `<div class="alert alert-warning small mb-0">No hay cuentas contables con qué comparar: ${
                m.sinCuenta || 'revise Configuración Contable'}.</div>`;
            return;
        }
        const num = v => Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const dif = v => descuadra(v) ? `<span class="fw-bold text-danger">${num(v)}</span>` : '<i class="bi bi-check-circle-fill text-success"></i>';
        const etq = d.etiqueta_libros;

        // Lupa por mes: donde cambió la diferencia de alguna parte (una por cuenta bancaria).
        const previa = new Map();
        const filasHtml = d.filas.map((f, i) => {
            const ahora = new Map((f.partes || []).map(p => [p.i, p.diferencia]));
            const cambiaron = d.partes.map((_, j) => j).filter(j => descuadra((ahora.get(j) || 0) - (previa.get(j) ?? (d.partes[j].inicio?.diferencia || 0))));
            cambiaron.forEach(j => previa.set(j, ahora.get(j) || 0));
            d.partes.forEach((_, j) => { if (!previa.has(j)) previa.set(j, ahora.get(j) || 0); });
            const difMes = Math.round(((f.mov_libros || 0) - (f.mov_contable || 0)) * 100) / 100;
            const lupas = cambiaron.map(j => `<button type="button" class="btn btn-warning btn-sm py-0 px-2 me-1" style="font-size:.72rem;"
                    title="Ver documento por documento de ${esc(f.etiqueta)}${banco ? ' — ' + esc(d.partes[j].nombre) : ''}"
                    onclick="EF_compararSaldosMes(${i}, ${j})"><i class="bi bi-search"></i>${banco ? ' ' + esc(d.partes[j].nombre.replace(/^(Banco|Caja|Tarjetas por liquidar): /, '')) : ''}</button>`).join('');
            const vacio = !descuadra(f.mov_libros) && !descuadra(f.mov_contable);
            return `<tr class="${vacio ? 'text-muted' : ''}">
                <td class="text-nowrap">${esc(f.etiqueta)}</td>
                <td class="text-end">${num(f.mov_libros)}</td>
                <td class="text-end">${num(f.mov_contable)}</td>
                <td class="text-end">${descuadra(difMes) ? `<span class="text-danger">${num(difMes)}</span>` : ''}</td>
                <td class="text-end fw-bold">${num(f.libros)}</td>
                <td class="text-end fw-bold">${num(f.contable)}</td>
                <td class="text-end">${dif(f.diferencia)}</td>
                <td class="text-nowrap">${lupas}</td>
            </tr>`;
        }).join('');
        const ult = d.filas[d.filas.length - 1] || { diferencia: 0, libros: 0, contable: 0 };
        const cuadra = !descuadra(d.inicio.diferencia) && !d.filas.some(f => descuadra(f.diferencia));

        const tablaPartes = banco ? `
            <h6 class="fw-bold small mt-3 mb-1">${d.grupo === 'bancos' ? 'Por cuenta bancaria' : 'Por forma de pago'}</h6>
            <div class="table-responsive">
                <table class="table table-sm align-middle small mb-2" data-sin-cabecera-fija>
                    <thead class="table-light"><tr>
                        <th>Cuenta</th><th class="text-end">Dif. al inicio</th>
                        <th class="text-end">Saldo ${esc(etq)}</th><th class="text-end">Saldo contabilidad</th><th class="text-end">Diferencia</th><th></th>
                    </tr></thead>
                    <tbody>${d.partes.map((p, j) => `<tr>
                        <td>${esc(p.nombre)}<div class="text-muted" style="font-size:.7rem;">${(p.cuentas || []).map(c => `${esc(c.codigo)} ${esc(c.nombre)}`).join(' · ')}</div></td>
                        <td class="text-end">${dif(p.inicio.diferencia)}</td>
                        <td class="text-end">${num(p.fin.libros)}</td>
                        <td class="text-end">${num(p.fin.contable)}</td>
                        <td class="text-end">${dif(p.fin.diferencia)}</td>
                        <td>${descuadra(p.fin.diferencia) || descuadra(p.inicio.diferencia)
                            ? `<button type="button" class="btn btn-warning btn-sm py-0 px-2" style="font-size:.72rem;" onclick="EF_compararSaldosParte(${j})"><i class="bi bi-search me-1"></i>Revisar</button>` : ''}</td>
                    </tr>`).join('')}</tbody>
                </table>
            </div>
            ${(d.sin_cuenta || []).length ? `<p class="small text-warning mb-1"><i class="bi bi-exclamation-triangle me-1"></i>Sin cuenta contable (no se comparan): ${d.sin_cuenta.map(esc).join(', ')}.</p>` : ''}` : '';

        cuerpo.innerHTML = `
            <div class="alert ${cuadra ? 'alert-success' : 'alert-warning'} small py-2">
                ${cuadra
                    ? '<i class="bi bi-check-circle-fill me-1"></i>El saldo del módulo y el de la contabilidad coinciden al inicio y al cierre de todos los meses.'
                    : `<i class="bi bi-exclamation-triangle-fill me-1"></i>Diferencia al ${fechaDMY(d.fecha_fin)}: <strong>${dinero(ult.diferencia)}</strong>${descuadra(d.inicio.diferencia) ? ` (ya había ${dinero(d.inicio.diferencia)} al inicio)` : ''}. «Dif. del mes» muestra en qué mes nació cada diferencia: use <i class="bi bi-search"></i> para ver documento por documento.`}
            </div>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle small mb-2" data-sin-cabecera-fija>
                    <thead class="table-light">
                        <tr>
                            <th rowspan="2" class="align-bottom">Mes</th>
                            <th colspan="3" class="text-center border-bottom-0">Movimiento del mes</th>
                            <th colspan="3" class="text-center border-bottom-0">Saldo al cierre del mes</th>
                            <th rowspan="2"></th>
                        </tr>
                        <tr>
                            <th class="text-end">${esc(etq)}</th><th class="text-end">Contabilidad</th><th class="text-end">Dif. del mes</th>
                            <th class="text-end">${esc(etq)}</th><th class="text-end">Contabilidad</th><th class="text-end">Diferencia</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="table-light">
                            <td class="text-nowrap fst-italic">Saldo al ${fechaDMY(d.fecha_inicio)}</td>
                            <td colspan="3"></td>
                            <td class="text-end fw-bold">${num(d.inicio.libros)}</td>
                            <td class="text-end fw-bold">${num(d.inicio.contable)}</td>
                            <td class="text-end">${dif(d.inicio.diferencia)}</td>
                            <td></td>
                        </tr>
                        ${filasHtml}
                    </tbody>
                </table>
            </div>
            ${tablaPartes}
            <p class="text-muted small mb-1">${esc(m.nota || '')}</p>
            ${banco ? '' : `<p class="text-muted small mb-0"><strong>Cuentas comparadas:</strong> ${(d.partes[0]?.cuentas || []).map(c => `${esc(c.codigo)} ${esc(c.nombre)}`).join(' · ')}</p>`}`;

        const btn = document.getElementById('efCompararDetalle');
        if (banco) {
            btn.classList.add('d-none'); // cada cuenta bancaria tiene su «Revisar»
        } else {
            btn.classList.remove('d-none');
            btn.onclick = () => EF_compararSaldosParte(0);
        }
    }

    /** Documento por documento de una parte (módulo o cuenta bancaria) en un mes. */
    window.EF_compararSaldosMes = function (i, j) {
        const f = compSaldos?.filas?.[i];
        const p = compSaldos?.partes?.[j];
        if (!f || !p) return;
        abrirDetalle(p.modulo, `${p.nombre} — ${f.etiqueta}`, f.desde, f.hasta, p.id_forma);
    };

    /** Documento por documento de una parte en todo el período. */
    window.EF_compararSaldosParte = function (j) {
        const p = compSaldos?.partes?.[j];
        if (!p) return;
        abrirDetalle(p.modulo, p.nombre, compSaldos.fecha_inicio, compSaldos.fecha_fin, p.id_forma);
    };
})();
