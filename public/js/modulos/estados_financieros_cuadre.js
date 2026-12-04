/**
 * Estados Financieros — "Cuadre con módulos": la Comprobación con Contabilidad vista desde
 * la contabilidad. Al generar el Estado de Situación Financiera se compara el saldo de cada
 * módulo (cuentas bancarias, cajas, tarjetas, Cuentas por Cobrar, Cuentas por Pagar,
 * Inventarios, Anticipos, Activos Fijos) con el de sus cuentas contables, y en la fila de cada
 * cuenta del balance que no cuadra aparece un botón que abre la pantalla común documento por
 * documento (public/js/comprobacion_contable.js). Servidor: App\Services\modulos\CuadreModulosService.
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
     * contables y pone un botón en la fila de cada cuenta que no cuadra (al final o al inicio
     * del período). El botón abre el detalle documento por documento. No bloquea el reporte.
     */
    window.EF_cuadreMarcar = async function (desde, hasta) {
        const miTurno = ++turno;
        filas = [];
        try {
            const resp = await fetch(`${urlBase}/cuadreModulosAjax?${new URLSearchParams({ fecha_inicio: desde, fecha_fin: hasta })}`,
                { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!(resp.headers.get('content-type') || '').includes('application/json')) throw new Error(`HTTP ${resp.status}`);
            const json = await resp.json();
            if (miTurno !== turno || !json.ok) return;
            filas = json.data.filas || [];
            periodo = { desde, hasta };

            const filasBalance = [...document.querySelectorAll('#content-reporte tr[data-ef-cuenta]')];
            const puestos = new Set();
            filas.forEach((f, i) => {
                if (f.sin_cuentas || !(descuadra(f.fin.diferencia) || descuadra(f.inicio.diferencia))) return;
                (f.cuentas || []).forEach(c => {
                    const tr = filaDeCuenta(filasBalance, c.codigo);
                    const celda = tr ? tr.querySelector('td.ef-td-nombre') : null;
                    const clave = `${i}:${filasBalance.indexOf(tr)}`;
                    if (!celda || puestos.has(clave)) return;
                    puestos.add(clave);
                    const alFinal = descuadra(f.fin.diferencia);
                    const ayuda = `No cuadra con ${f.nombre}. Según el módulo: ${dinero(f.fin.libros)} · según contabilidad: ${dinero(f.fin.contable)}`
                        + ` · diferencia: ${dinero(f.fin.diferencia)}${descuadra(f.inicio.diferencia) ? ` (al inicio del período: ${dinero(f.inicio.diferencia)})` : ''}. Clic para ver el detalle y corregir.`;
                    celda.insertAdjacentHTML('beforeend',
                        ` <button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 ms-2 fw-normal ef-btn-cuadre" style="font-size:.7rem;"
                            title="${esc(ayuda)}" onclick="event.stopPropagation(); EF_cuadreDetalle(${i})"><i class="bi bi-journal-check me-1"></i>No cuadra con ${esc(f.nombre)}: ${alFinal ? dinero(f.fin.diferencia) : 'al inicio ' + dinero(f.inicio.diferencia)}</button>`);
                });
            });
        } catch (e) {
            console.error(e); // el reporte sigue sirviendo sin los botones
        }
    };

    window.EF_cuadreDetalle = function (i) {
        const f = filas[i];
        if (!f) return;
        const m = MODULOS[f.modulo] || {};
        const params = new URLSearchParams({ modulo: f.modulo });
        if (f.id_forma) params.set('forma', f.id_forma);
        CMG_comprobacionContable.abrir({
            url: `${urlBase}/cuadreModuloDetalleAjax?${params}`,
            modulo: f.nombre,
            etiquetaLibros: m.etiqueta,
            etiquetaCuenta: m.etiquetaCuenta,
            nota: m.nota,
            tipos: m.tipos,
            desde: periodo.desde,
            hasta: periodo.hasta,
        });
    };
})();
