/**
 * «PDF firmado» de Estados Financieros: elige quién firma y descarga el mismo PDF del reporte
 * con las firmas electrónicas. La URL con los filtros la arma EF_urlExportar (index.php).
 */
(function () {
    'use strict';
    const $ = id => document.getElementById(id);
    const modalEl = $('modalPdfFirmado');
    if (!modalEl) return;
    const roles = ['representante', 'contador'];
    let url = '';
    let firmando = false;
    let consulta = 0;

    function refrescar() {
        $('pf-contador-datos').classList.toggle('d-none', !$('pf-contador').checked);
        $('pf-firmar').disabled = firmando || !roles.some(r => $('pf-' + r).checked);
    }

    function limpiar() {
        $('formPdfFirmado').reset(); // también borra el archivo y la clave
        refrescar();
    }

    function pintar(datos) {
        roles.forEach(r => {
            const p = datos[r];
            $('pf-' + r).disabled = !!p.problema;
            $('pf-' + r).checked = r === 'representante' && !p.problema;
            $('pf-' + r + '-nombre').textContent = [p.nombre, p.identificacion].filter(Boolean).join(' · ') || 'Sin registrar';
            $('pf-' + r + '-problema').textContent = p.problema || '';
            $('pf-' + r + '-problema').classList.toggle('d-none', !p.problema);
        });
        $('pf-cargando').classList.add('d-none');
        $('pf-contenido').classList.remove('d-none');
        refrescar();
    }

    window.EF_pdfFirmado = async function () {
        if (window.CMG_asientosPendientesBloqueado && window.CMG_asientosPendientesBloqueado()) return;
        const u = window.EF_urlExportar('pdf');
        if (!u) return;
        url = u.replace('/exportar?', '/exportarPdfFirmado?');
        const n = ++consulta;
        limpiar();
        $('pf-firmar').disabled = true;
        $('pf-cargando').classList.remove('d-none');
        $('pf-contenido').classList.add('d-none');
        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();
        let error = 'No se pudo comunicar con el servidor.';
        try {
            const r = await fetch(u.replace('/exportar?', '/estadoFirmaPdfAjax?'), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const res = await r.json();
            if (n !== consulta) return;
            if (res.success) { pintar(res.data); return; }
            error = res.error || res.mensaje || 'No se pudo revisar las firmas.';
        } catch (e) {
            console.error(e);
        }
        if (n !== consulta) return;
        modal.hide();
        Swal.fire({ icon: 'warning', title: 'PDF firmado', text: error });
    };

    roles.forEach(r => $('pf-' + r).addEventListener('change', refrescar));
    modalEl.addEventListener('hidden.bs.modal', () => { consulta++; limpiar(); });

    $('formPdfFirmado').addEventListener('submit', async function (e) {
        e.preventDefault();
        if (firmando) return;
        if ($('pf-contador').checked && (!$('pf-archivo').files.length || !$('pf-clave').value)) {
            Swal.fire({ icon: 'warning', title: 'PDF firmado', text: 'Seleccione el archivo de la firma del contador y escriba su clave.' });
            return;
        }
        const datos = new FormData(this);
        if (!$('pf-contador').checked) { datos.delete('firma_contador'); datos.delete('clave_contador'); }
        firmando = true;
        refrescar();
        try {
            // Si falla, el aviso ya salió y la ventana sigue abierta para corregir.
            if (await CMG_descargar(url, { nombre: 'PDF', archivo: 'estados_financieros_firmado.pdf', cuerpo: datos })) {
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
            }
        } finally {
            firmando = false;
            refrescar();
        }
    });
})();
