/**
 * Estados Financieros — asiento manual de ajuste.
 *
 * Desde el reporte, quien puede crear asientos contables registra un ajuste a mano con el modal
 * de Asientos Contables (el mismo de siempre: mismas validaciones, permisos y auditoría). El
 * asiento queda con origen «Ajuste desde Estados Financieros» ('ajuste_eeff').
 *
 *  - Botón «Nuevo asiento» de la cabecera: asiento en blanco con la fecha final del período.
 *  - Ícono «Ajustar» en cada cuenta de movimiento del reporte y botón «Ajustar esta cuenta» en el
 *    Mayor: la cuenta ya puesta en la primera línea.
 *  - Antes de guardar se consultan los avisos de las protecciones del asistente (cuentas
 *    protegidas, no deducibles, meses y renta declarados). Avisan, no bloquean.
 *  - Al guardar, el reporte se regenera (estados_financieros_cuadre.js) y el Mayor abierto se recarga.
 *
 * Lo carga app/views/modulos/estados_financieros/index.php solo si el usuario tiene permiso de
 * crear en Asientos Contables. Usa del inline de la vista: EF_EMPRESA_ACTUAL, EF_establecimiento(),
 * verMayorAuxiliar().
 */
(function () {
    'use strict';

    const ORIGEN = 'ajuste_eeff';
    const cuentas = {};        // id → {id, codigo, nombre} de las cuentas pintadas en el reporte
    const idPorCodigo = {};    // codigo → id
    let mayor = null;          // {codigo, nombre, idEmpresa, saldo} del Mayor abierto (saldo: al terminar de cargar)

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    function fechaPeriodo() {
        const el = document.getElementById('fecha_fin');
        return el && el.value ? el.value : '';
    }

    function enEstablecimientoActivo() {
        if (typeof EF_establecimiento !== 'function' || EF_establecimiento() === '') return true;
        Swal.fire({ icon: 'info', title: 'Elija el establecimiento activo',
            text: 'Los asientos se registran en la empresa activa. Cambie el filtro Establecimiento a esa empresa para hacer el ajuste.' });
        return false;
    }

    function abrir(lineas, concepto) {
        if (typeof window.ASIENTO_abrirModalPropuesto !== 'function') return;
        window.ASIENTO_abrirModalPropuesto({
            modulo_origen: ORIGEN,
            fecha: fechaPeriodo(),
            concepto: concepto || '',
            lineas,
        });
    }

    /** Ícono «Ajustar» para la celda del código (lo llama celdaCodigo() de la vista). */
    window.EF_iconoAjustar = function (item) {
        const id = parseInt(item.id_cuenta || 0, 10);
        if (!(id > 0)) return '';
        cuentas[id] = { id, codigo: String(item.codigo || ''), nombre: String(item.nombre || ''), saldo: saldoDelReporte(item) };
        idPorCodigo[cuentas[id].codigo] = id;
        return `<button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline text-muted ef-btn-ajustar" `
            + `onclick="event.stopPropagation(); EF_ajustarCuenta(${id})" title="Registrar un ajuste con esta cuenta">`
            + `<i class="bi bi-journal-plus small"></i></button>`;
    };

    window.EF_nuevoAsiento = function () {
        if (!enEstablecimientoActivo()) return;
        abrir([{}, {}], '');
    };

    /**
     * Saldo de la cuenta tal como lo muestra el reporte (por naturaleza, igual que el Mayor):
     * saldo_final en el reporte normal; en el comparativo por períodos, la columna Total
     * (Resultados) o el último período (Situación, que ya es el saldo acumulado).
     */
    function saldoDelReporte(item) {
        let v = null;
        if (item.saldo_final !== undefined && item.saldo_final !== null) v = item.saldo_final;
        else if (item.total !== undefined && item.total !== null) v = item.total;
        else if (item.valores && typeof item.valores === 'object') {
            const claves = Object.keys(item.valores);
            if (claves.length) v = item.valores[claves[claves.length - 1]];
        }
        return Math.round((Number(v) || 0) * 100) / 100 || 0;
    }

    /**
     * Abre el ajuste con la cuenta y su saldo en el lado que la deja en cero (deudoras —1, 5, 6—
     * con saldo positivo al Haber; acreedoras —2, 3, 4— al Debe; un saldo negativo, al revés) y la
     * contrapartida por el mismo valor, sin cuenta, para elegirla. Sin saldo, solo la cuenta.
     */
    function abrirConSaldo(c, saldo) {
        if (!c || !enEstablecimientoActivo()) return;
        if (!saldo) {
            abrir([{ id_cuenta_contable: c.id, codigo_cuenta: c.codigo, nombre_cuenta: c.nombre }, {}],
                `Ajuste de la cuenta ${c.codigo} ${c.nombre}`);
            return;
        }
        const deudora = ['1', '5', '6'].includes(c.codigo.charAt(0));
        const alHaber = deudora ? saldo > 0 : saldo < 0;
        const valor = Math.abs(saldo);
        abrir([
            { id_cuenta_contable: c.id, codigo_cuenta: c.codigo, nombre_cuenta: c.nombre,
              debe: alHaber ? 0 : valor, haber: alHaber ? valor : 0 },
            { debe: alHaber ? valor : 0, haber: alHaber ? 0 : valor },
        ], `Ajuste para dejar en cero la cuenta ${c.codigo} ${c.nombre}`);
    }

    /** Ícono «Ajustar» del reporte: con el saldo que muestra el reporte. */
    window.EF_ajustarCuenta = function (id) {
        const c = cuentas[id];
        if (c) abrirConSaldo(c, c.saldo);
    };

    /** Lo llama verMayorAuxiliar() al abrir el Mayor de una cuenta. */
    window.EF_mayorAbierto = function (codigo, nombre, idEmpresa) {
        mayor = { codigo: String(codigo), nombre: String(nombre), idEmpresa, saldo: null };
        const btn = document.getElementById('btnMayorAjustar');
        if (btn) btn.classList.toggle('d-none', !(idEmpresa === EF_EMPRESA_ACTUAL && idPorCodigo[mayor.codigo]));
    };

    /** Lo llama verMayorAuxiliar() al terminar de pintar el Mayor: saldo final según la naturaleza. */
    window.EF_mayorSaldo = function (codigo, saldo) {
        if (mayor && mayor.codigo === String(codigo)) mayor.saldo = Math.round((Number(saldo) || 0) * 100) / 100 || 0;
    };

    /**
     * «Ajustar esta cuenta» del Mayor: la cuenta con su saldo final en el lado que lo deja en cero
     * (cuentas deudoras —1, 5, 6— con saldo positivo van al Haber; acreedoras —2, 3, 4— al Debe;
     * un saldo negativo, al revés) y la contrapartida por el mismo valor, sin cuenta, para elegirla.
     * Sin saldo (o aún cargando) se abre como antes, solo con la cuenta.
     */
    window.EF_ajustarCuentaMayor = function () {
        if (!mayor || !idPorCodigo[mayor.codigo]) return;
        // Saldo del Mayor (aún cargando: el del reporte).
        const c = cuentas[idPorCodigo[mayor.codigo]];
        abrirConSaldo(c, mayor.saldo !== null ? mayor.saldo : (c ? c.saldo : 0));
    };
    // Avisos antes de guardar un ajuste hecho desde aquí (no bloquean). Respeta un gancho previo.
    const ganchoPrevio = window.ASIENTO_antesDeGuardar;
    window.ASIENTO_antesDeGuardar = async function (info) {
        if (typeof ganchoPrevio === 'function' && (await ganchoPrevio(info)) === false) return false;
        if (!info || info.modulo_origen !== ORIGEN || info.estado === 'borrador') return true;

        let avisos = [];
        try {
            const fd = new FormData();
            fd.append('fecha', info.fecha || '');
            fd.append('lineas', JSON.stringify((info.detalles || []).map(d => ({
                id_cuenta_contable: d.id_cuenta_contable, debe: d.debe, haber: d.haber,
            }))));
            const resp = await fetch(window.EF_AVISOS_ASIENTO_URL, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const res = await resp.json();
            avisos = res && res.success ? (res.avisos || []) : [];
        } catch (e) {
            console.error(e); // sin la revisión se guarda igual: el asiento tiene sus validaciones
            return true;
        }
        if (!avisos.length) return true;

        const altos = avisos.some(a => a.nivel === 'alto');
        const lista = avisos.map(a => `<li class="mb-2"><i class="bi ${a.nivel === 'alto' ? 'bi-exclamation-octagon text-danger' : 'bi-exclamation-triangle text-warning'} me-1"></i>${esc(a.texto)}</li>`).join('');
        const r = await Swal.fire({
            icon: altos ? 'error' : 'warning',
            title: 'Revise antes de guardar el ajuste',
            html: `<ul class="text-start small ps-3 mb-2" style="list-style:none;">${lista}</ul>`
                + '<p class="small text-muted mb-0">Son las protecciones que usa el asistente IA. Puede guardar el asiento igual: queda registrado a su nombre.</p>',
            width: 640,
            showCancelButton: true,
            confirmButtonText: 'Guardar de todos modos',
            cancelButtonText: 'Revisar el asiento',
            confirmButtonColor: altos ? '#d33' : undefined,
            reverseButtons: true,
            focusCancel: true,
        });
        return r.isConfirmed;
    };

    // Tras guardar, el Mayor abierto se vuelve a cargar (el reporte lo regenera estados_financieros_cuadre.js).
    document.addEventListener('asiento:guardado', () => {
        const el = document.getElementById('modalMayor');
        if (mayor && el && el.classList.contains('show') && typeof verMayorAuxiliar === 'function') {
            verMayorAuxiliar(mayor.codigo, mayor.nombre, mayor.idEmpresa);
        }
    });
})();
