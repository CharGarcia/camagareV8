/**
 * Pestaña «Contable» de la ficha del proveedor → «Aplicar a documentos ya contabilizados»
 * (HTML: app/views/partials/ficha_contable.php con 'rehacer' => true).
 *
 * Después de cambiar las cuentas del proveedor, rehace con la configuración contable de hoy el
 * asiento de sus compras y liquidaciones de compra ya contabilizadas en un rango de fechas:
 * - «Mostrar» → vistaPreviaAplicarProveedorAjax: por documento, la cuenta antes → después;
 *   casillas para elegir; lo que se deja (con motivo) y lo que no se puede armar.
 * - «Rehacer N asiento(s)» → aplicarProveedorAjax (con confirmación), y se vuelve a calcular.
 * Backend: ConfiguracionContableController + AplicarConfiguracionProveedorService (el mismo motor
 * que «Aplicar a compras ya contabilizadas» de las reglas por palabra clave).
 *
 * Sus controles no llevan "name" y Enter no envía el formulario: viven dentro del <form> de la ficha.
 */
(function (window, document) {
    'use strict';

    if (window.FichaContableRehacer) return;

    function esc(valor) {
        const div = document.createElement('div');
        div.textContent = valor == null ? '' : String(valor);
        return div.innerHTML;
    }

    const dinero = (v) => Number(v || 0).toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const tipoDoc = (o) => o === 'compra' ? 'Compra' : 'Liquidación';

    function textoCambio(c) {
        const partes = [];
        if (Math.abs(c.antes_debe - c.despues_debe) >= 0.005) partes.push(`Debe ${dinero(c.antes_debe)} → <b>${dinero(c.despues_debe)}</b>`);
        if (Math.abs(c.antes_haber - c.despues_haber) >= 0.005) partes.push(`Haber ${dinero(c.antes_haber)} → <b>${dinero(c.despues_haber)}</b>`);
        return `<div class="text-nowrap"><span class="text-truncate d-inline-block align-bottom" style="max-width:260px;" title="${esc(c.cuenta)}">${esc(c.cuenta)}</span>: ${partes.join(' · ')}</div>`;
    }

    function crear(panel, bloque) {
        const cfg = panel.dataset;
        const q = (rol) => bloque.querySelector(`[data-fcrh="${rol}"]`);
        let idRecienGuardado = '';
        let consultado = null;   // {id, desde, hasta} de la vista previa pintada
        let enCurso = false;

        const idEntidad = () => (document.getElementById(cfg.idInput)?.value || '').trim() || idRecienGuardado;

        async function postJson(accion, datos) {
            const fd = new FormData();
            Object.entries(datos).forEach(([k, v]) => fd.append(k, typeof v === 'object' ? JSON.stringify(v) : v));
            const r = await fetch(`${cfg.urlContable}/${accion}`, { method: 'POST', body: fd });
            return r.json();
        }

        function marcados() {
            return [...bloque.querySelectorAll('[data-fcrh-doc]:checked')].map(c => c.value);
        }

        function actualizarBoton() {
            const n = marcados().length;
            const btn = q('confirmar');
            btn.disabled = enCurso || n === 0;
            btn.innerHTML = `<i class="bi bi-arrow-repeat me-1"></i>Rehacer ${n} asiento(s)`;
        }

        function limpiar() {
            consultado = null;
            q('vista').innerHTML = '';
            q('pie').classList.add('d-none');
        }

        function pintar(p) {
            const t = p.totales;
            const docs = (lista, extra) => lista.map(d => `
                <tr><td class="text-nowrap">${tipoDoc(d.origen)} <b>${esc(d.numero)}</b><div class="text-muted" style="font-size:.72rem;">${esc(d.fecha)}${d.asiento ? ` · asiento ${esc(d.asiento)}` : ''}</div></td>
                    <td class="text-warning-emphasis">${esc(d[extra])}</td></tr>`).join('');
            let html = `
                <div class="mb-2">Compras y liquidaciones <b>ya contabilizadas</b> del ${esc(p.desde)} al ${esc(p.hasta)}: <b>${t.documentos}</b>.
                    Cambian <b>${t.cambian}</b>${t.sin_cambio ? `, ya están bien <b>${t.sin_cambio}</b>` : ''}${t.excluidos ? `, se dejan <b>${t.excluidos}</b>` : ''}${t.errores ? `, no se pueden rehacer <b>${t.errores}</b>` : ''}.</div>`;
            if (p.cambian.length) {
                html += `
                <div class="alert alert-info py-2 px-2 mb-2" style="font-size:.75rem;"><i class="bi bi-info-circle me-1"></i>
                    Cada asiento se rehace <b>completo</b> con la configuración contable de hoy, igual que al volver a guardar el documento.
                    Si desde que se contabilizó cambió otra cuenta (por pagar, IVA…), también cambia: revise la lista. Desmarque lo que no quiera rehacer.</div>
                <div class="border rounded bg-white mb-2" style="max-height:40vh; overflow:auto;">
                    <table class="table table-sm mb-0 align-middle" data-sin-marca-anulado data-sin-cabecera-fija>
                        <thead class="table-light" style="position:sticky; top:0; z-index:1;"><tr>
                            <th style="width:26px;"><input type="checkbox" class="form-check-input m-0" data-fcrh-todos checked title="Marcar o desmarcar todos"></th>
                            <th>Documento</th><th>Qué cambia en el asiento (antes → después)</th></tr></thead>
                        <tbody>${p.cambian.map(d => `
                            <tr><td><input type="checkbox" class="form-check-input m-0" data-fcrh-doc value="${esc(d.clave)}" checked></td>
                                <td class="text-nowrap">${tipoDoc(d.origen)} <b>${esc(d.numero)}</b><div class="text-muted" style="font-size:.72rem;">${esc(d.fecha)}${d.asiento ? ` · asiento ${esc(d.asiento)}` : ''}</div></td>
                                <td style="font-size:.75rem;">${d.cambios.map(textoCambio).join('')}</td></tr>`).join('')}
                        </tbody>
                    </table>
                </div>`;
            } else if (t.documentos) {
                html += '<div class="text-success mb-2"><i class="bi bi-check-circle me-1"></i>No hay asientos que cambiar: los ya contabilizados coinciden con la configuración de hoy.</div>';
            } else {
                html += '<div class="text-muted mb-2"><i class="bi bi-info-circle me-1"></i>El proveedor no tiene compras ni liquidaciones contabilizadas en esas fechas.</div>';
            }
            if (p.excluidos.length) {
                html += `<details class="mb-2"><summary class="text-secondary">Se dejan como están (${p.excluidos.length})</summary>
                    <table class="table table-sm mb-0 mt-1" data-sin-marca-anulado data-sin-cabecera-fija><tbody>${docs(p.excluidos, 'motivo')}</tbody></table></details>`;
            }
            if (p.errores.length) {
                html += `<details class="mb-2"><summary class="text-danger">No se pueden rehacer (${p.errores.length})</summary>
                    <table class="table table-sm mb-0 mt-1" data-sin-marca-anulado data-sin-cabecera-fija><tbody>${docs(p.errores, 'error')}</tbody></table></details>`;
            }
            q('vista').innerHTML = html;
            q('pie').classList.toggle('d-none', !p.cambian.length);
            actualizarBoton();
        }

        async function mostrar() {
            const id = idEntidad();
            if (!id || enCurso) return;
            const datos = { id_proveedor: id, desde: q('desde').value, hasta: q('hasta').value };
            consultado = null;
            q('pie').classList.add('d-none');
            q('vista').innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Armando los asientos con la configuración de hoy…';
            q('mostrar').disabled = true;
            try {
                const res = await postJson('vistaPreviaAplicarProveedorAjax', datos);
                if (!res.ok) {
                    q('vista').innerHTML = `<div class="text-danger">${esc(res.error)}</div>`;
                    return;
                }
                consultado = datos;
                pintar(res.data);
            } catch (e) {
                console.error(e);
                q('vista').innerHTML = '<div class="text-danger">Error de conexión.</div>';
            } finally {
                q('mostrar').disabled = false;
            }
        }

        async function confirmar() {
            if (enCurso || !consultado) return;
            const claves = marcados();
            if (!claves.length) return;
            enCurso = true;
            actualizarBoton();
            try {
                if (window.Swal) {
                    const conf = await Swal.fire({
                        title: `¿Rehacer ${claves.length} asiento(s)?`,
                        html: 'Se rehacen con la configuración contable de hoy, tal como muestra la lista. Queda registrado en el historial del sistema.',
                        icon: 'warning', showCancelButton: true, confirmButtonText: 'Rehacer', cancelButtonText: 'Cancelar',
                    });
                    if (!conf.isConfirmed) return;
                } else if (!confirm(`¿Rehacer ${claves.length} asiento(s)?`)) {
                    return;
                }
                const res = await postJson('aplicarProveedorAjax', { ...consultado, claves });
                if (!res.ok) {
                    if (window.Swal) Swal.fire('No se pudo completar', res.error || 'Error inesperado.', 'error');
                    else alert(res.error || 'Error inesperado.');
                    return;
                }
                const r = res.data;
                let msg = `Se rehicieron ${r.rehechos} asiento(s).`;
                if (r.sin_cambio) msg += ` ${r.sin_cambio} ya estaban bien.`;
                if (r.dejados) msg += ` ${r.dejados} se dejaron (corregidos a mano, período cerrado u otro motivo de la lista).`;
                if (r.fallidos.length) {
                    const lista = r.fallidos.map(f => `<li><b>${esc(f.numero)}</b>: ${esc(f.error)}</li>`).join('');
                    if (window.Swal) await Swal.fire({ icon: 'warning', title: 'Terminado con avisos', html: `${esc(msg)}<ul class="text-start small mt-2">${lista}</ul>` });
                    else alert(msg);
                } else if (window.Swal) {
                    await Swal.fire({ icon: 'success', title: 'Listo', text: msg });
                } else {
                    alert(msg);
                }
            } catch (e) {
                console.error(e);
                if (window.Swal) Swal.fire('No se pudo completar', 'Error de conexión.', 'error');
                else alert('Error de conexión.');
            } finally {
                enCurso = false;
                actualizarBoton();
            }
            if (!enCurso) mostrar(); // se vuelve a calcular: lo rehecho ya no aparece
        }

        q('mostrar').addEventListener('click', mostrar);
        q('confirmar').addEventListener('click', confirmar);
        // Cambiar el rango invalida lo mostrado (Rehacer usa las fechas de la vista previa).
        ['desde', 'hasta'].forEach(r => q(r).addEventListener('change', limpiar));
        bloque.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' && e.target.matches('input')) {
                e.preventDefault();
                if (e.target.matches('[data-fcrh="desde"], [data-fcrh="hasta"]')) mostrar();
            }
        });
        bloque.addEventListener('change', (e) => {
            if (e.target.matches('[data-fcrh-todos]')) {
                bloque.querySelectorAll('[data-fcrh-doc]').forEach(c => { c.checked = e.target.checked; });
            }
            if (e.target.matches('[data-fcrh-todos], [data-fcrh-doc]')) actualizarBoton();
        });

        // Otra ficha o ficha nueva: lo mostrado deja de valer.
        const modalEl = document.getElementById(cfg.modal);
        ['show.bs.modal', 'hidden.bs.modal'].forEach(ev => modalEl?.addEventListener(ev, (e) => {
            if (e.target !== modalEl) return;
            idRecienGuardado = '';
            limpiar();
        }));
        // El evento de guardado sale antes de que la ficha escriba el id nuevo en su input.
        if (cfg.evento) {
            document.addEventListener(cfg.evento, (e) => { idRecienGuardado = String(e.detail?.id || ''); });
        }
    }

    function iniciar() {
        document.querySelectorAll('[data-ficha-contable] [data-fcrh-bloque]').forEach(bloque => {
            if (bloque.dataset.fcrhIniciado) return;
            bloque.dataset.fcrhIniciado = '1';
            crear(bloque.closest('[data-ficha-contable]'), bloque);
        });
    }

    window.FichaContableRehacer = { iniciar };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', iniciar);
    } else {
        iniciar();
    }
})(window, document);
