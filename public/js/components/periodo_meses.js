/**
 * Período por meses en los filtros de un reporte: Año + «Desde mes» + «Hasta mes» llenan las fechas.
 * Lo carga app/views/partials/periodo_meses.php. La página debe tener los campos filtro_anio,
 * fecha_inicio y fecha_fin.
 */
(function () {
    if (window.CMG_fechasDesdeMeses) return;

    // Año + «Desde mes» + «Hasta mes» → fechas del primer día del primer mes al último del último.
    // Si el rango queda al revés, el otro mes se iguala al que se acaba de elegir.
    window.CMG_fechasDesdeMeses = function (cambiado = '') {
        const anio = document.getElementById('filtro_anio').value;
        const selDesde = document.getElementById('filtro_mes_desde');
        const selHasta = document.getElementById('filtro_mes_hasta');
        let desde = parseInt(selDesde.value) || 0;
        let hasta = parseInt(selHasta.value) || 0;
        // Venía de fechas escritas a mano: el mes que falta es el inicio o el fin del año.
        if (!desde) desde = 1;
        if (!hasta) hasta = 12;
        if (desde > hasta) {
            if (cambiado === 'filtro_mes_hasta') desde = hasta; else hasta = desde;
        }
        selDesde.value = desde;
        selHasta.value = hasta;

        const dos = (n) => String(n).padStart(2, '0');
        const ultimoDia = new Date(anio, hasta, 0).getDate(); // día 0 del mes siguiente
        document.getElementById('fecha_inicio').value = `${anio}-${dos(desde)}-01`;
        document.getElementById('fecha_fin').value = `${anio}-${dos(hasta)}-${dos(ultimoDia)}`;
    };

    // Al revés: fechas escritas a mano → Año y meses, o «—» si no son meses completos de un año.
    window.CMG_mesesDesdeFechas = function () {
        const [a1, m1, d1] = document.getElementById('fecha_inicio').value.split('-').map(Number);
        const [a2, m2, d2] = document.getElementById('fecha_fin').value.split('-').map(Number);
        const selAnio = document.getElementById('filtro_anio');
        const completo = a1 === a2 && m1 <= m2 && d1 === 1 && d2 === new Date(a2, m2, 0).getDate()
            && [...selAnio.options].some(o => Number(o.value) === a1);
        if (completo) selAnio.value = a1;
        document.getElementById('filtro_mes_desde').value = completo ? m1 : '';
        document.getElementById('filtro_mes_hasta').value = completo ? m2 : '';
    };
    // Delegado: las fechas pueden estar más abajo en el formulario que este script.
    document.addEventListener('change', e => {
        if (e.target.id === 'fecha_inicio' || e.target.id === 'fecha_fin') CMG_mesesDesdeFechas();
    });
})();
