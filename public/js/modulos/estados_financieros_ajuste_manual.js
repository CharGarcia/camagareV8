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
 *  - Asiento en curso: lo escrito se respalda en el navegador (localStorage, por empresa y usuario)
 *    hasta que se guarda o se descarta. Al cerrar el modal queda una barra «Asiento en curso» con
 *    Volver / Descartar, y mientras tanto el ícono Ajustar y «Ajustar esta cuenta» le agregan la
 *    cuenta con su saldo en lugar de abrir otro asiento. Consultar otro asiento no lo pierde.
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

    // ── Asiento en curso (respaldo en el navegador) ──────────────────────────
    const CLAVE = `ef_asiento_curso_${typeof EF_EMPRESA_ACTUAL !== 'undefined' ? EF_EMPRESA_ACTUAL : 0}_${window.EF_USUARIO_ACTUAL || 0}`;
    let enModal = false;          // el modal de asientos muestra ahora el asiento en curso
    let asientoVisible = false;   // el modal de asientos está abierto (con este u otro asiento)
    let temporizador = null;

    function leerBorrador() {
        try {
            const b = JSON.parse(localStorage.getItem(CLAVE) || 'null');
            return b && Array.isArray(b.lineas) ? b : null;
        } catch (e) { return null; }
    }

    function tieneContenido(b) {
        return !!b && (String(b.concepto || '').trim() !== '' || b.lineas.some(l =>
            l.id_cuenta_contable || Number(l.debe) || Number(l.haber) || String(l.referencia_detalle || '').trim()));
    }

    function escribirBorrador(b) {
        try {
            if (tieneContenido(b)) localStorage.setItem(CLAVE, JSON.stringify({ ...b, actualizado: Date.now() }));
            else localStorage.removeItem(CLAVE);
        } catch (e) { /* almacenamiento no disponible: el modal funciona igual, sin respaldo */ }
        pintarBarra();
    }

    function borrarBorrador() {
        clearTimeout(temporizador);
        try { localStorage.removeItem(CLAVE); } catch (e) { /* sin almacenamiento */ }
        pintarBarra();
    }

    /** Copia lo que hay en el modal al respaldo (solo si el modal muestra el asiento en curso). */
    function capturar() {
        clearTimeout(temporizador);
        if (!enModal || typeof window.ASIENTO_leerFormulario !== 'function') return;
        const f = window.ASIENTO_leerFormulario();
        if (f.id || f.modulo_origen !== ORIGEN) return;
        escribirBorrador({ fecha: f.fecha, concepto: f.concepto, lineas: f.lineas });
    }

    function programarCaptura() {
        if (!enModal) return;
        clearTimeout(temporizador);
        temporizador = setTimeout(capturar, 300);
    }

    const r2 = (v) => Math.round((Number(v) || 0) * 100) / 100;
    const dinero = (v) => r2(v).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function resumen(b) {
        const conCuenta = b.lineas.filter(l => l.id_cuenta_contable).length;
        const dif = r2(b.lineas.reduce((t, l) => t + (Number(l.debe) || 0) - (Number(l.haber) || 0), 0));
        return { lineas: conCuenta, dif };
    }

    /** Barra fija «Asiento en curso»: visible si hay respaldo y el modal de asientos está cerrado. */
    function pintarBarra() {
        let barra = document.getElementById('efAsientoCurso');
        const b = leerBorrador();
        if (!b || !tieneContenido(b) || asientoVisible) {
            if (barra) barra.classList.add('d-none');
            return;
        }
        if (!barra) {
            barra = document.createElement('div');
            barra.id = 'efAsientoCurso';
            barra.className = 'position-fixed bottom-0 end-0 m-3 bg-white border border-primary rounded-3 shadow px-3 py-2 d-flex align-items-center gap-2 small';
            barra.style.zIndex = '5070'; // sobre el Mayor (5060): se agregan cuentas desde ahí
            document.body.appendChild(barra);
        }
        const { lineas, dif } = resumen(b);
        barra.innerHTML = `<i class="bi bi-journal-text text-primary fs-5"></i>
            <div class="lh-sm"><div class="fw-semibold">Asiento en curso</div>
              <div class="text-muted">${lineas} cuenta(s) · ${dif === 0 ? '<span class="text-success">cuadrado</span>'
                : `<span class="text-danger">diferencia ${dinero(Math.abs(dif))}</span>`}</div></div>
            <button type="button" class="btn btn-sm btn-primary py-0 ms-2" id="efAsientoCursoVolver" title="Abrir el asiento tal como lo dejó"><i class="bi bi-box-arrow-up-right me-1"></i>Volver</button>
            <button type="button" class="btn btn-sm btn-outline-danger py-0" id="efAsientoCursoDescartar" title="Descartar el asiento en curso"><i class="bi bi-trash"></i></button>`;
        barra.classList.remove('d-none');
        barra.querySelector('#efAsientoCursoVolver').addEventListener('click', abrirBorrador);
        barra.querySelector('#efAsientoCursoDescartar').addEventListener('click', descartar);
    }

    async function descartar() {
        const r = await Swal.fire({ icon: 'warning', title: '¿Descartar el asiento en curso?',
            text: 'Se borra lo que tenía escrito y no se puede recuperar.', showCancelButton: true,
            confirmButtonText: 'Sí, descartar', cancelButtonText: 'Cancelar', confirmButtonColor: '#d33', reverseButtons: true });
        if (r.isConfirmed) borrarBorrador();
    }

    function abrirBorrador() {
        const b = leerBorrador();
        if (!b) return;
        if (!enEstablecimientoActivo()) return;
        abrir(b.lineas.length ? b.lineas : [{}, {}], b.concepto, b.fecha);
    }

    async function abrir(lineas, concepto, fecha) {
        if (typeof window.ASIENTO_abrirModalPropuesto !== 'function') return;
        await window.ASIENTO_abrirModalPropuesto({
            modulo_origen: ORIGEN,
            fecha: fecha || fechaPeriodo(),
            concepto: concepto || '',
            lineas,
        });
        enModal = true;
        capturar();
    }

    /** Línea de la cuenta con su saldo en el lado que la deja en cero (deudoras 1, 5, 6 al Haber). */
    function lineaQueCancela(c, saldo) {
        const deudora = ['1', '5', '6'].includes(c.codigo.charAt(0));
        const alHaber = deudora ? saldo > 0 : saldo < 0;
        const valor = Math.abs(saldo || 0);
        return { id_cuenta_contable: c.id, codigo_cuenta: c.codigo, nombre_cuenta: c.nombre,
            debe: alHaber ? 0 : valor, haber: alHaber ? valor : 0 };
    }

    /** Con un asiento en curso, Ajustar le agrega la cuenta (en la primera línea vacía o al final). */
    function agregarAlBorrador(c, saldo) {
        const b = leerBorrador();
        const toast = (icon, title) => Swal.fire({ toast: true, position: 'top-end', icon, title, timer: 3500, showConfirmButton: false });
        if (b.lineas.some(l => String(l.id_cuenta_contable) === String(c.id))) {
            toast('info', `${c.codigo} ya está en el asiento en curso`);
            return;
        }
        const nueva = lineaQueCancela(c, saldo);
        const vacia = b.lineas.findIndex(l => !l.id_cuenta_contable && !Number(l.debe) && !Number(l.haber)
            && !String(l.referencia_detalle || '').trim());
        if (vacia >= 0) b.lineas[vacia] = { ...b.lineas[vacia], ...nueva };
        else b.lineas.push(nueva);
        escribirBorrador(b);
        const { lineas, dif } = resumen(b);
        toast('success', `${c.codigo} agregada al asiento en curso (${lineas} cuenta(s)${dif ? ', diferencia ' + dinero(Math.abs(dif)) : ''})`);
    }

    // Abrir el modal para cualquier otro asiento (p. ej. consultar uno del Mayor) no pierde el que
    // está en curso: se respalda antes y el modal deja de considerarse «el asiento en curso».
    const abrirModalOriginal = window.ASIENTO_abrirModal;
    if (typeof abrirModalOriginal === 'function') {
        window.ASIENTO_abrirModal = function (...args) {
            if (enModal) capturar();
            enModal = false;
            return abrirModalOriginal.apply(this, args);
        };
    }

    const enModalAsiento = (ev) => ev.target && ev.target.closest && ev.target.closest('#modalAsientoContable');
    ['input', 'change', 'click'].forEach(tipo => document.addEventListener(tipo, (ev) => {
        if (enModal && enModalAsiento(ev)) programarCaptura();
    }, true));
    document.addEventListener('show.bs.modal', (ev) => {
        if (ev.target && ev.target.id === 'modalAsientoContable') { asientoVisible = true; pintarBarra(); }
    });
    document.addEventListener('hide.bs.modal', (ev) => {
        if (ev.target && ev.target.id === 'modalAsientoContable' && enModal) capturar();
    });
    document.addEventListener('hidden.bs.modal', (ev) => {
        if (ev.target && ev.target.id === 'modalAsientoContable') { asientoVisible = false; enModal = false; pintarBarra(); }
    });
    // Guardado (contabilizado o borrador): el asiento en curso ya existe; se borra el respaldo.
    document.addEventListener('asiento:guardado', (ev) => {
        if (enModal && ev.detail && ev.detail.modulo_origen === ORIGEN) {
            enModal = false;
            borrarBorrador();
        }
    });
    window.addEventListener('beforeunload', () => { if (enModal) capturar(); });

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

    window.EF_nuevoAsiento = async function () {
        if (!enEstablecimientoActivo()) return;
        const b = leerBorrador();
        if (tieneContenido(b)) {
            const { lineas } = resumen(b);
            const r = await Swal.fire({ icon: 'question', title: 'Tiene un asiento en curso',
                html: `Con ${lineas} cuenta(s)${b.concepto ? ': <em>' + esc(b.concepto) + '</em>' : ''}. ¿Lo continúa o empieza uno nuevo?`,
                showDenyButton: true, showCancelButton: true, confirmButtonText: 'Continuar el que tengo',
                denyButtonText: 'Empezar uno nuevo', cancelButtonText: 'Cancelar' });
            if (r.isConfirmed) { abrirBorrador(); return; }
            if (!r.isDenied) return;
            borrarBorrador(); // empezar uno nuevo descarta el anterior
        }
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
        if (tieneContenido(leerBorrador())) {
            agregarAlBorrador(c, saldo);
            return;
        }
        if (!saldo) {
            abrir([{ id_cuenta_contable: c.id, codigo_cuenta: c.codigo, nombre_cuenta: c.nombre }, {}],
                `Ajuste de la cuenta ${c.codigo} ${c.nombre}`);
            return;
        }
        const l = lineaQueCancela(c, saldo);
        abrir([l, { debe: l.haber, haber: l.debe }], `Ajuste para dejar en cero la cuenta ${c.codigo} ${c.nombre}`);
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

    // Al entrar a la pantalla: si quedó un asiento en curso (otra visita, recarga), su barra.
    pintarBarra();
})();
