/**
 * Asistente de ajustes con IA en Estados Financieros — fase 1 (diagnóstico) y fase 2 (propuestas
 * de asiento: tarjeta con líneas, riesgo, validaciones y simulación; «Crear en borrador»).
 * Diseño: docs/diseno/asistente-ajustes-eeff.md. Panel: views/modulos/estados_financieros/panel_asistente_ia.php
 *
 * Usa de la vista: urlBase, tipoReporteActivo y EF_establecimiento(); los filtros del reporte
 * viajan en la URL igual que en los demás endpoints del módulo (el servidor los valida).
 */
(function () {
    if (window.__CMG_EIA) return;
    window.__CMG_EIA = true;

    let idConversacion = null;
    let enviando = false;
    let estadoCargado = false;

    const RAPIDAS = {
        situacion: [
            '¿Qué cuentas tienen saldo contrario a su naturaleza y por qué?',
            'Explícame los controles de integridad de este balance',
            '¿El balance cuadra con los módulos (bancos, cartera, inventario)?',
        ],
        resultados: [
            'Revisa la clasificación de ingresos, costos y gastos',
            '¿Las ventas y el costo de ventas cuadran con los módulos?',
            '¿Hay cuentas de resultados con saldo contrario?',
        ],
        ecp: ['¿La utilidad del ejercicio del ECP cuadra con el Estado de Resultados?'],
        efe: ['¿El efectivo final del EFE cuadra con el Estado de Situación?'],
    };

    const $ = (id) => document.getElementById(id);
    const base = () => (typeof urlBase !== 'undefined' ? urlBase : '');
    const tipo = () => {
        const t = typeof tipoReporteActivo !== 'undefined' ? tipoReporteActivo : ($('tipo_reporte')?.value || 'situacion');
        return t || 'situacion';
    };

    function filtros() {
        return new URLSearchParams({
            tipo_reporte: tipo(),
            fecha_inicio: $('fecha_inicio')?.value || '',
            fecha_fin: $('fecha_fin')?.value || '',
            centro_costo: $('filtro_centro_costo')?.value || '',
            proyecto: $('filtro_proyecto')?.value || '',
            id_establecimiento: typeof EF_establecimiento === 'function' ? EF_establecimiento() : '',
        });
    }

    function esc(s) {
        return String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    /** Markdown mínimo y seguro: se escapa todo y luego **negrita** y listas «- ». */
    function formatear(texto) {
        const lineas = esc(texto).split('\n');
        let html = '';
        let enLista = false;
        for (const l of lineas) {
            const item = l.match(/^\s*[-•]\s+(.*)$/);
            if (item) {
                if (!enLista) { html += '<ul>'; enLista = true; }
                html += '<li>' + item[1] + '</li>';
                continue;
            }
            if (enLista) { html += '</ul>'; enLista = false; }
            if (l.trim() !== '') html += '<p>' + l + '</p>';
        }
        if (enLista) html += '</ul>';
        return html.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    }

    function agregar(rol, texto, extra) {
        const div = document.createElement('div');
        div.className = 'eia-burbuja rounded-3 px-2 py-1 ' + (rol === 'user' ? 'eia-user' : 'eia-assistant');
        div.innerHTML = rol === 'user' ? esc(texto).replace(/\n/g, '<br>') : formatear(texto);
        if (extra) {
            const pie = document.createElement('div');
            pie.className = 'text-muted mt-1';
            pie.style.fontSize = '.66rem';
            pie.textContent = extra;
            div.appendChild(pie);
        }
        $('eia-mensajes').appendChild(div);
        $('eia-mensajes').scrollTop = $('eia-mensajes').scrollHeight;
        return div;
    }

    /** Aviso centrado en el chat (no es mensaje de nadie): p. ej. que cambió el período. */
    function nota(texto, antesDe) {
        const div = document.createElement('div');
        div.className = 'eia-nota text-center text-muted align-self-center px-2';
        div.style.fontSize = '.7rem';
        div.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>' + esc(texto);
        const cont = $('eia-mensajes');
        if (antesDe && antesDe.parentNode === cont) cont.insertBefore(div, antesDe); else cont.appendChild(div);
        cont.scrollTop = cont.scrollHeight;
    }

    // ── Propuestas de asiento (fase 2) ─────────────────────────────────────
    let permisos = { crear: false, contabilizar: false };
    const creando = new Set();
    const RIESGO = {
        verde: { cls: 'success', txt: 'Verde · reclasificación' },
        amarillo: { cls: 'warning', txt: 'Amarillo · revisar soporte' },
        rojo: { cls: 'danger', txt: 'Rojo · bloqueada' },
    };
    const ICONO_VAL = { ok: 'bi-check-circle text-success', aviso: 'bi-exclamation-triangle text-warning', error: 'bi-x-octagon text-danger', info: 'bi-info-circle text-secondary' };

    function fmt(v) {
        const n = Number(v || 0);
        return n.toLocaleString('es-EC', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function fFecha(d) { return d ? String(d).substring(0, 10).split('-').reverse().join('-') : ''; }

    function htmlSimulacion(sim) {
        if (!sim || !sim.estados) return '';
        let h = '';
        sim.estados.forEach((e) => {
            h += '<div class="fw-semibold mt-2" style="font-size:.7rem;">' + esc(e.estado) + '</div>'
                + '<table class="table table-sm mb-1" style="font-size:.68rem;"><thead><tr><th class="p-1">Rubro</th><th class="p-1 text-end">Antes</th><th class="p-1 text-end">Después</th></tr></thead><tbody>';
            (e.filas || []).forEach((f) => {
                const cambia = Math.abs(Number(f.despues) - Number(f.antes)) >= 0.005;
                h += '<tr><td class="p-1">' + esc(f.rubro) + (f.nota ? ' <span class="text-muted">(' + esc(f.nota) + ')</span>' : '') + '</td>'
                    + '<td class="p-1 text-end">' + fmt(f.antes) + '</td>'
                    + '<td class="p-1 text-end ' + (cambia ? 'fw-bold text-primary' : 'text-muted') + '">' + (cambia ? fmt(f.despues) : 'sin cambio') + '</td></tr>';
            });
            h += '</tbody></table>';
        });
        return h + '<div class="text-muted" style="font-size:.64rem;">' + esc(sim.nota || '') + '</div>';
    }

    function htmlNormas(normas) {
        if (!normas || !normas.length) {
            return '<div class="mt-1 text-warning"><i class="bi bi-journal-x me-1"></i>Sin cita normativa de la biblioteca.</div>';
        }
        return '<div class="mt-1"><strong><i class="bi bi-journal-bookmark me-1"></i>Normativa citada</strong><ul class="mb-0 ps-3">'
            + normas.map((n) => '<li><span class="fw-semibold">' + esc(n.fuente) + ' · ' + esc(n.referencia) + '</span>'
                + ' <span class="text-muted">— ' + esc(n.documento) + ', ' + esc(n.vigencia) + '</span>'
                + (n.extracto ? '<div class="text-muted fst-italic">«' + esc(n.extracto) + '…»</div>' : '') + '</li>').join('')
            + '</ul></div>';
    }

    // ── Configuración de la empresa (niveles 2 y 3) ────────────────────────
    function pintarConfig(d) {
        const f = $('eia-cfg-topes');
        f.max_lineas.value = d.max_lineas;
        f.max_lineas.max = d.max_lineas_config;
        f.max_monto.value = d.max_monto !== null ? d.max_monto : '';
        $('eia-cfg-cuentas').innerHTML = (d.cuentas || []).map((c) => '<option value="' + esc(c) + '">').join('');
        $('eia-cfg-lista').innerHTML = (d.protegidas || []).map((x) =>
            '<tr><td>' + esc(x.codigo + ' ' + x.nombre) + '</td>'
            + '<td><span class="badge bg-' + (x.nivel === 'rojo' ? 'danger' : 'warning') + ' bg-opacity-10 text-' + (x.nivel === 'rojo' ? 'danger' : 'warning')
            + ' border border-' + (x.nivel === 'rojo' ? 'danger' : 'warning') + '">' + (x.nivel === 'rojo' ? 'Rojo' : 'Amarillo') + '</span></td>'
            + '<td>' + esc(x.motivo) + '</td><td class="text-nowrap">' + esc(x.creado) + '<div class="text-muted">' + esc(x.creado_por || '') + '</div></td>'
            + '<td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger py-0" data-eia-quitar="' + x.id + '" title="Quitar"><i class="bi bi-trash"></i></button></td></tr>').join('')
            || '<tr><td colspan="5" class="text-muted text-center">Ninguna cuenta protegida.</td></tr>';
        $('eia-cfg-fase5').classList.toggle('d-none', !d.fase5);
        if (!d.fase5) return;
        const quitar = (tipo, id) => '<td class="text-end"><button type="button" class="btn btn-sm btn-outline-danger py-0" data-eia-quitar-' + tipo + '="' + id + '" title="Quitar"><i class="bi bi-trash"></i></button></td>';
        $('eia-cfg-renta-lista').innerHTML = (d.renta || []).map((x) =>
            '<tr><td class="fw-semibold">' + x.anio + '</td><td>' + esc(x.formulario) + (x.sustitutiva ? ' <span class="badge bg-info bg-opacity-10 text-info border border-info">Sustitutiva</span>' : '') + '</td>'
            + '<td>' + esc(x.fecha_presentacion) + '</td><td>' + esc(x.numero_formulario || '') + '</td><td>' + esc(x.creado_por || '') + '</td>' + quitar('renta', x.id) + '</tr>').join('')
            || '<tr><td colspan="6" class="text-muted text-center">Ningún ejercicio registrado.</td></tr>';
        $('eia-cfg-nd-lista').innerHTML = (d.no_deducibles || []).map((x) =>
            '<tr><td>' + esc(x.codigo + ' ' + x.nombre) + '</td><td>' + esc(x.motivo || '') + '</td><td>' + esc(x.creado_por || '') + '</td>' + quitar('nd', x.id) + '</tr>').join('')
            || '<tr><td colspan="4" class="text-muted text-center">Ninguna cuenta marcada.</td></tr>';
        $('eia-cfg-nd-nombre').textContent = d.no_deducibles_por_nombre ? ' (hoy: ' + d.no_deducibles_por_nombre + ')' : '';
        const f2 = $('eia-cfg-renta');
        if (!f2.anio.value) f2.anio.value = new Date().getFullYear() - 1;
        f2.anio.max = new Date().getFullYear();
    }

    async function accionConfig(accion, datos) {
        const j = datos ? await postEia(accion, datos)
            : await (await fetch(base() + '/' + accion, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
        if (!j.success) { Swal.fire('Asistente', j.error || 'No se pudo.', 'warning'); return false; }
        pintarConfig(j.data);
        return true;
    }

    window.EIA_config = async function () {
        if (await accionConfig('asistenteIaConfigAjax')) {
            bootstrap.Modal.getOrCreateInstance($('modalEiaConfig')).show();
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        const modal = $('modalEiaConfig');
        if (modal && modal.parentNode !== document.body) document.body.appendChild(modal);
        let ocupadoCfg = false;
        const enviarCfg = (accion) => async (ev) => {
            ev.preventDefault();
            if (ocupadoCfg) return;
            ocupadoCfg = true;
            try {
                if (await accionConfig(accion, Object.fromEntries(new FormData(ev.target))) && accion !== 'asistenteIaGuardarTopesAjax') {
                    ev.target.reset();
                    if (accion === 'asistenteIaRegistrarRentaAjax') ev.target.anio.value = new Date().getFullYear() - 1;
                }
                if (accion === 'asistenteIaGuardarTopesAjax') Swal.fire({ icon: 'success', title: 'Topes guardados', timer: 1500, showConfirmButton: false });
            } finally {
                ocupadoCfg = false;
            }
        };
        $('eia-cfg-topes')?.addEventListener('submit', enviarCfg('asistenteIaGuardarTopesAjax'));
        $('eia-cfg-protegida')?.addEventListener('submit', enviarCfg('asistenteIaProtegerCuentaAjax'));
        $('eia-cfg-renta')?.addEventListener('submit', enviarCfg('asistenteIaRegistrarRentaAjax'));
        $('eia-cfg-nodeducible')?.addEventListener('submit', enviarCfg('asistenteIaMarcarNoDeducibleAjax'));
        const quitarCfg = (lista, attr, titulo, accion) => $(lista)?.addEventListener('click', async (ev) => {
            const b = ev.target.closest('[' + attr + ']');
            if (!b) return;
            const ok = await Swal.fire({ icon: 'question', title: titulo, showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar' });
            if (ok.isConfirmed) accionConfig(accion, { id: b.getAttribute(attr) });
        });
        quitarCfg('eia-cfg-renta-lista', 'data-eia-quitar-renta', '¿Quitar el ejercicio? El asistente dejará de bloquear sus ajustes.', 'asistenteIaQuitarRentaAjax');
        quitarCfg('eia-cfg-nd-lista', 'data-eia-quitar-nd', '¿Quitar la marca de no deducible?', 'asistenteIaQuitarNoDeducibleAjax');
        $('eia-cfg-lista')?.addEventListener('click', async (ev) => {
            const b = ev.target.closest('[data-eia-quitar]');
            if (!b) return;
            const ok = await Swal.fire({ icon: 'question', title: '¿Quitar la protección de la cuenta?', showCancelButton: true, confirmButtonText: 'Quitar', cancelButtonText: 'Cancelar' });
            if (ok.isConfirmed) accionConfig('asistenteIaQuitarProtegidaAjax', { id: b.dataset.eiaQuitar });
        });
    });

    function htmlAcciones(p) {
        if (p.estado === 'creada') {
            const n = p.numero_asiento ? ' ' + esc(p.numero_asiento) : '';
            const est = p.estado_asiento === 'contabilizado' ? 'contabilizado' : 'en borrador';
            return '<div class="alert alert-success py-1 px-2 mb-0" style="font-size:.72rem;"><i class="bi bi-journal-check me-1"></i>Asiento' + n + ' ' + est + '.'
                + (p.estado_asiento === 'contabilizado' ? ' Pulse <strong>Mostrar</strong> para ver el reporte actualizado.'
                    : ' Ábralo, revíselo y guárdelo para contabilizarlo (los estados solo suman asientos contabilizados).')
                + '</div><button type="button" class="btn btn-sm btn-outline-primary mt-1" data-eia-abrir="' + p.id_asiento + '"><i class="bi bi-box-arrow-up-right me-1"></i>Abrir asiento</button>';
        }
        if (p.estado === 'descartada') {
            return '<div class="text-muted" style="font-size:.72rem;"><i class="bi bi-x-circle me-1"></i>Descartada.</div>';
        }
        let h = '';
        if (p.riesgo === 'rojo') {
            h += '<div class="text-danger mb-1" style="font-size:.72rem;"><i class="bi bi-lock me-1"></i>No se puede crear: revise las validaciones en rojo.</div>';
        } else if (!permisos.crear) {
            h += '<div class="text-muted mb-1" style="font-size:.72rem;">Necesita permiso Crear en Asientos Contables para registrar el borrador.</div>';
        } else {
            if (p.riesgo === 'amarillo') {
                h += '<input type="text" class="form-control form-control-sm mb-1" maxlength="500" data-eia-soporte placeholder="Documento de soporte (obligatorio): estado de cuenta, arqueo, acta…" value="' + esc(p.soporte || '') + '" style="font-size:.72rem;">'
                    + '<div class="form-check mb-1" style="font-size:.72rem;"><input class="form-check-input" type="checkbox" id="eia-acepta-' + p.id + '" data-eia-acepta>'
                    + '<label class="form-check-label" for="eia-acepta-' + p.id + '">Entiendo el efecto contable y tributario de este ajuste</label></div>';
            }
            h += '<button type="button" class="btn btn-sm btn-primary me-1" data-eia-crear="' + p.id + '"><i class="bi bi-journal-plus me-1"></i>Crear en borrador</button>';
        }
        return h + '<button type="button" class="btn btn-sm btn-outline-secondary" data-eia-descartar="' + p.id + '">Descartar</button>';
    }

    function htmlPropuesta(p) {
        const r = RIESGO[p.riesgo] || RIESGO.amarillo;
        let filas = '';
        (p.lineas || []).forEach((l) => {
            const rl = RIESGO[l.riesgo] || RIESGO.amarillo;
            filas += '<tr><td class="p-1"><i class="bi bi-circle-fill text-' + rl.cls + ' me-1" style="font-size:.5rem;" title="' + esc(l.motivo) + '"></i>'
                + esc(l.codigo + ' ' + l.nombre) + '<div class="text-muted" style="font-size:.64rem;">' + esc(l.glosa) + '</div></td>'
                + '<td class="p-1 text-end">' + (l.debe > 0 ? fmt(l.debe) : '') + '</td><td class="p-1 text-end">' + (l.haber > 0 ? fmt(l.haber) : '') + '</td></tr>';
        });
        let val = '';
        (p.validacion || []).forEach((v) => {
            val += '<li class="d-flex gap-1"><i class="bi ' + (ICONO_VAL[v.nivel] || ICONO_VAL.info) + '"></i><span>' + esc(v.texto) + '</span></li>';
        });
        return '<div class="d-flex justify-content-between align-items-center mb-1">'
            + '<span class="fw-bold" style="font-size:.76rem;"><i class="bi bi-journal-text me-1"></i>Propuesta #' + p.id + ' · ' + fFecha(p.fecha) + '</span>'
            + '<span class="badge bg-' + r.cls + ' bg-opacity-10 text-' + r.cls + ' border border-' + r.cls + '" style="font-size:.64rem;">' + r.txt + '</span></div>'
            + '<div class="mb-1" style="font-size:.74rem;">' + esc(p.glosa) + '</div>'
            + '<table class="table table-sm mb-1" style="font-size:.7rem;"><thead><tr><th class="p-1">Cuenta</th><th class="p-1 text-end">Debe</th><th class="p-1 text-end">Haber</th></tr></thead>'
            + '<tbody>' + filas + '</tbody><tfoot><tr class="fw-bold"><td class="p-1">Total</td><td class="p-1 text-end">' + fmt(p.total) + '</td><td class="p-1 text-end">' + fmt(p.total) + '</td></tr></tfoot></table>'
            + '<details class="mb-1" style="font-size:.7rem;"><summary class="text-primary">Justificación y validaciones</summary>'
            + '<div class="mt-1">' + esc(p.justificacion) + '</div>'
            + (p.soporte ? '<div class="mt-1"><strong>Soporte indicado:</strong> ' + esc(p.soporte) + '</div>' : '')
            + (p.cifra_objetivo ? '<div class="mt-1"><strong>Cifra objetivo:</strong> ' + esc(p.cifra_objetivo) + '</div>' : '')
            + htmlNormas(p.normas)
            + '<ul class="list-unstyled mb-0 mt-1">' + val + '</ul></details>'
            + '<details class="mb-2" style="font-size:.7rem;"><summary class="text-primary">Efecto en los estados (antes → después)</summary>' + htmlSimulacion(p.simulacion) + '</details>'
            + '<div data-eia-acciones>' + htmlAcciones(p) + '</div>';
    }

    function pintarPropuesta(p) {
        let div = document.querySelector('#eia-mensajes [data-eia-propuesta="' + p.id + '"]');
        if (!div) {
            div = document.createElement('div');
            div.className = 'eia-burbuja eia-assistant rounded-3 px-2 py-2 border-' + ((RIESGO[p.riesgo] || RIESGO.amarillo).cls);
            div.style.borderLeft = '3px solid';
            div.dataset.eiaPropuesta = p.id;
            $('eia-mensajes').appendChild(div);
        }
        div._propuesta = p;
        div.innerHTML = htmlPropuesta(p);
        $('eia-mensajes').scrollTop = $('eia-mensajes').scrollHeight;
    }

    async function postEia(accion, datos) {
        const r = await fetch(base() + '/' + accion, { method: 'POST', body: new URLSearchParams(datos), headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        return r.json();
    }

    async function crearBorrador(id, card) {
        if (creando.has(id)) return;
        const p = card._propuesta;
        const soporte = card.querySelector('[data-eia-soporte]')?.value.trim() || '';
        const acepta = !!card.querySelector('[data-eia-acepta]')?.checked;
        if (p.riesgo === 'amarillo' && (!soporte || !acepta)) {
            Swal.fire('Asistente', 'Indique el documento de soporte y marque que entiende el efecto contable y tributario.', 'warning');
            return;
        }
        const ok = await Swal.fire({ icon: 'question', title: '¿Crear el asiento en borrador?',
            html: 'Se registrará en <strong>Asientos Contables</strong> como borrador, por ' + fmt(p.total) + '. No afecta los estados hasta que se contabilice.',
            showCancelButton: true, confirmButtonText: 'Crear borrador', cancelButtonText: 'Cancelar' });
        if (!ok.isConfirmed) return;
        creando.add(id);
        const btn = card.querySelector('[data-eia-crear]');
        if (btn) btn.disabled = true;
        try {
            const j = await postEia('asistenteIaCrearAsientoAjax', { id: String(id), soporte, acepta_efecto: acepta ? '1' : '0' });
            if (!j.success) {
                Swal.fire('Asistente', j.error || 'No se pudo crear el asiento.', 'warning');
                if (btn) btn.disabled = false;
                return;
            }
            p.estado = 'creada';
            p.id_asiento = j.data.id_asiento;
            p.numero_asiento = j.data.numero || p.numero_asiento;
            p.estado_asiento = 'borrador';
            pintarPropuesta(p);
            Swal.fire({ icon: 'success', title: 'Borrador creado', text: j.data.ya_existia ? 'Esta propuesta ya tenía su asiento; no se creó otro.' : 'Ábralo, revíselo y guárdelo para contabilizarlo.', timer: 2500 });
        } catch (e) {
            console.error(e);
            Swal.fire('Asistente', 'Error de conexión. Vuelva a abrir la conversación para ver si el borrador se creó antes de intentarlo de nuevo.', 'error');
        } finally {
            creando.delete(id);
        }
    }

    async function descartarPropuesta(id, card) {
        const ok = await Swal.fire({ icon: 'question', title: '¿Descartar la propuesta?', showCancelButton: true, confirmButtonText: 'Descartar', cancelButtonText: 'Cancelar' });
        if (!ok.isConfirmed) return;
        const j = await postEia('asistenteIaDescartarAjax', { id: String(id) });
        if (!j.success) { Swal.fire('Asistente', j.error || 'No se pudo descartar.', 'warning'); return; }
        card._propuesta.estado = 'descartada';
        pintarPropuesta(card._propuesta);
    }

    document.addEventListener('click', (ev) => {
        const card = ev.target.closest && ev.target.closest('[data-eia-propuesta]');
        if (!card) return;
        const crear = ev.target.closest('[data-eia-crear]');
        const desc = ev.target.closest('[data-eia-descartar]');
        const abrir = ev.target.closest('[data-eia-abrir]');
        if (crear) crearBorrador(Number(crear.dataset.eiaCrear), card);
        else if (desc) descartarPropuesta(Number(desc.dataset.eiaDescartar), card);
        else if (abrir) {
            if (typeof window.ASIENTO_abrirModal === 'function') window.ASIENTO_abrirModal(Number(abrir.dataset.eiaAbrir));
            else window.open((window.BASE_URL || '') + '/modulos/asientos_contables', '_blank');
        }
    });

    // Al contabilizar el borrador desde el modal de asientos, la tarjeta lo refleja.
    document.addEventListener('asiento:guardado', (ev) => {
        const d = ev.detail || {};
        document.querySelectorAll('#eia-mensajes [data-eia-propuesta]').forEach((card) => {
            const p = card._propuesta;
            if (p && Number(p.id_asiento) === Number(d.id)) {
                p.estado_asiento = d.estado === 'contabilizado' ? 'contabilizado' : 'borrador';
                pintarPropuesta(p);
            }
        });
    });
    function bienvenida() {
        $('eia-mensajes').innerHTML = '';
        agregar('assistant', 'Hola. Puedo revisar los saldos, descuadres y controles de los estados financieros y explicarle **por qué** algo no está bien y **qué corregir**.\n'
            + '- Trabajo con el reporte, las fechas y el establecimiento que tiene elegidos.\n'
            + '- Si hace falta un ajuste, le propongo el asiento: usted decide si lo crea como **borrador**, y se contabiliza después en Asientos Contables.');
    }

    function pintarContexto() {
        const nombres = { situacion: 'Estado de Situación Financiera', resultados: 'Estado de Resultados', situacion_periodos: 'Situación por periodos',
            resultados_periodos: 'Resultados por periodos', patente: 'Patente municipal' };
        const f = (d) => (d ? d.split('-').reverse().join('-') : '');
        const est = $('filtro_establecimiento');
        const nomEst = est && est.selectedIndex >= 0 ? ' · ' + est.options[est.selectedIndex].text : '';
        $('eia-contexto').textContent = (nombres[tipo()] || tipo()) + ' · ' + f($('fecha_inicio')?.value) + ' al ' + f($('fecha_fin')?.value) + nomEst;
        const clave = tipo().startsWith('resultados') ? 'resultados' : 'situacion';
        $('eia-rapidas').innerHTML = '';
        [...RAPIDAS[clave], ...(clave === 'situacion' ? RAPIDAS.efe : RAPIDAS.ecp)].forEach((p) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-sm btn-outline-secondary py-0';
            b.textContent = p;
            b.onclick = () => { $('eia-texto').value = p; EIA_enviar(); };
            $('eia-rapidas').appendChild(b);
        });
    }

    function pintarCreditos(saldo) {
        $('eia-creditos').textContent = saldo === null || saldo === undefined ? '' : 'Créditos disponibles: ' + saldo;
    }

    function pintarHistorial(lista) {
        const ul = $('eia-historial');
        ul.innerHTML = '';
        if (!lista || !lista.length) {
            ul.innerHTML = '<li><span class="dropdown-item-text text-muted">Sin conversaciones anteriores</span></li>';
            return;
        }
        lista.forEach((c) => {
            const li = document.createElement('li');
            li.className = 'd-flex align-items-center';
            const a = document.createElement('a');
            a.href = '#';
            a.className = 'dropdown-item text-truncate flex-grow-1';
            a.textContent = c.titulo || ('Conversación ' + c.id);
            a.title = c.titulo || '';
            a.onclick = (ev) => { ev.preventDefault(); abrirConversacion(c.id); };
            const del = document.createElement('button');
            del.type = 'button';
            del.className = 'btn btn-sm btn-link text-danger py-0';
            del.innerHTML = '<i class="bi bi-trash"></i>';
            del.title = 'Eliminar conversación';
            del.onclick = (ev) => { ev.stopPropagation(); eliminarConversacion(c.id); };
            li.append(a, del);
            ul.appendChild(li);
        });
    }

    async function cargarEstado() {
        try {
            const r = await fetch(base() + '/asistenteIaEstadoAjax', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const j = await r.json();
            if (!j.success) { agregar('assistant', j.error || 'No se pudo abrir el asistente.'); return; }
            estadoCargado = true;
            permisos = { crear: !!j.data.puede_crear_asiento, contabilizar: !!j.data.puede_contabilizar };
            $('eia-btn-config')?.classList.toggle('d-none', !j.data.puede_configurar);
            pintarCreditos(j.data.creditos ? j.data.creditos.saldo : null);
            pintarHistorial(j.data.conversaciones);
            if (!j.data.disponible) {
                agregar('assistant', j.data.motivo || 'El asistente no está disponible.');
                $('eia-enviar').disabled = true;
            }
        } catch (e) {
            console.error(e);
            agregar('assistant', 'Error de red al abrir el asistente.');
        }
    }

    async function abrirConversacion(id) {
        if (ocupado()) return;
        try {
            const r = await fetch(base() + '/asistenteIaConversacionAjax?id=' + encodeURIComponent(id), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const j = await r.json();
            if (!j.success) { Swal.fire('Asistente', j.error || 'No se pudo cargar.', 'warning'); return; }
            idConversacion = j.data.conversacion.id;
            $('eia-mensajes').innerHTML = '';
            const porMensaje = {};
            (j.data.propuestas || []).forEach((p) => { (porMensaje[p.id_mensaje] = porMensaje[p.id_mensaje] || []).push(p); });
            j.data.mensajes.forEach((m) => {
                agregar(m.rol, m.texto);
                (porMensaje[m.id] || []).forEach(pintarPropuesta);
            });
        } catch (e) {
            console.error(e);
        }
    }

    async function eliminarConversacion(id) {
        const ok = await Swal.fire({ icon: 'question', title: '¿Eliminar la conversación?', showCancelButton: true, confirmButtonText: 'Eliminar', cancelButtonText: 'Cancelar' });
        if (!ok.isConfirmed) return;
        const body = new URLSearchParams({ id: String(id) });
        const r = await fetch(base() + '/asistenteIaEliminarAjax', { method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        const j = await r.json();
        if (!j.success) { Swal.fire('Asistente', j.error || 'No se pudo eliminar.', 'warning'); return; }
        if (idConversacion === id) EIA_nueva();
        cargarEstado();
    }

    // ── Ocultar a la derecha y ceja para volver ────────────────────────────
    // El panel se guarda hacia la derecha (botón »). Queda una ceja pegada al borde derecho,
    // como los menús laterales ocultos, que lo vuelve a mostrar. Una consulta en curso sigue:
    // la ceja indica si la IA está trabajando o si ya respondió.
    let respuestaSinVer = false;
    let usado = false; // la ceja aparece una vez que el panel se abrió en esta página

    function ceja() {
        let b = $('eia-ceja');
        if (!b) {
            b = document.createElement('button');
            b.type = 'button';
            b.id = 'eia-ceja';
            b.className = 'eia-ceja d-none';
            b.onclick = () => window.EIA_abrir();
            document.body.appendChild(b);
        }
        return b;
    }

    function pintarCeja() {
        const b = ceja();
        const visible = usado && !panelAbierto();
        b.classList.toggle('d-none', !visible);
        if (!visible) return;
        b.classList.toggle('eia-ceja--trabajando', enviando);
        b.classList.toggle('eia-ceja--lista', !enviando && respuestaSinVer);
        let estado = '';
        if (enviando) {
            estado = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>';
            b.title = 'La IA está trabajando… Pulse para volver a mostrar el asistente.';
        } else if (respuestaSinVer) {
            estado = '<span class="eia-ceja__punto"></span>';
            b.title = 'El asistente ya respondió. Pulse para ver la respuesta.';
        } else {
            b.title = 'Mostrar el Asistente IA';
        }
        b.innerHTML = '<i class="bi bi-chevron-double-left"></i><i class="bi bi-stars"></i>' + estado
            + '<span class="eia-ceja__texto">' + (enviando ? 'Trabajando' : (respuestaSinVer ? 'Respuesta lista' : 'Asistente IA')) + '</span>';
    }

    window.EIA_ocultar = function () {
        const el = $('offcanvasAsistenteIa');
        if (el) bootstrap.Offcanvas.getOrCreateInstance(el).hide();
    };

    document.addEventListener('DOMContentLoaded', () => {
        const el = $('offcanvasAsistenteIa');
        if (!el) return;
        el.addEventListener('show.bs.offcanvas', () => { usado = true; respuestaSinVer = false; pintarCeja(); });
        el.addEventListener('hidden.bs.offcanvas', pintarCeja);
    });
    /** Con una respuesta en curso no se cambia de conversación (llegaría a la que no es). */
    function ocupado() {
        if (!enviando) return false;
        Swal.fire({ icon: 'info', title: 'El asistente está respondiendo', text: 'Espere a que termine antes de cambiar de conversación.', timer: 2500 });
        return true;
    }
    window.EIA_abrir = function () {
        const el = $('offcanvasAsistenteIa');
        if (el.parentNode !== document.body) document.body.appendChild(el);
        pintarContexto();
        if (!$('eia-mensajes').children.length) bienvenida();
        bootstrap.Offcanvas.getOrCreateInstance(el).show();
        cargarEstado();
        setTimeout(() => $('eia-texto').focus(), 300);
    };

    window.EIA_nueva = function () {
        if (ocupado()) return;
        idConversacion = null;
        pintarContexto();
        bienvenida();
        $('eia-texto').focus();
    };

    window.EIA_enviar = async function () {
        if (enviando) return;
        const texto = $('eia-texto').value.trim();
        if (!texto) return;
        enviando = true;
        respuestaSinVer = false;
        $('eia-enviar').disabled = true;
        pintarCeja();
        $('eia-texto').value = '';
        const burbujaUsuario = agregar('user', texto);
        const espera = agregar('assistant', 'Revisando la contabilidad… Puede ocultar el panel (») mientras tanto: la ceja de la derecha le avisará cuando responda.');
        try {
            const body = new URLSearchParams({ mensaje: texto, id_conversacion: idConversacion ? String(idConversacion) : '' });
            const r = await fetch(base() + '/asistenteIaEnviarAjax?' + filtros().toString(), {
                method: 'POST', body, headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });
            const j = await r.json();
            espera.remove();
            if (!j.success) {
                agregar('assistant', j.error || 'No se pudo procesar la consulta.');
                return;
            }
            idConversacion = j.data.id_conversacion;
            if (j.data.cambio_contexto) {
                nota('Cambió el contexto desde el mensaje anterior — ' + j.data.cambio_contexto + '. La respuesta usa el nuevo.', burbujaUsuario);
            }
            agregar('assistant', j.data.respuesta, j.data.creditos > 0 ? ('Consultó la contabilidad · ' + j.data.creditos + (j.data.creditos === 1 ? ' crédito' : ' créditos')) : '');
            (j.data.propuestas || []).forEach(pintarPropuesta);
            pintarCreditos(j.data.saldo);
        } catch (e) {
            console.error(e);
            espera.remove();
            agregar('assistant', 'Error de conexión. Si la respuesta no aparece, vuelva a abrir la conversación desde el historial.');
        } finally {
            enviando = false;
            $('eia-enviar').disabled = false;
            // Si el panel está oculto, el aviso pasa a «Respuesta lista».
            respuestaSinVer = !panelAbierto();
            pintarCeja();
            if (estadoCargado) cargarEstado();
        }
    };

    /** Con el panel abierto, la línea de contexto sigue a los filtros y al reporte elegido. */
    function panelAbierto() {
        const el = $('offcanvasAsistenteIa');
        return !!el && el.classList.contains('show');
    }
    let refresco = null;
    function refrescarContexto() {
        if (!panelAbierto()) return;
        clearTimeout(refresco);
        refresco = setTimeout(pintarContexto, 80);
    }
    const FILTROS = ['fecha_inicio', 'fecha_fin', 'filtro_establecimiento', 'filtro_centro_costo', 'filtro_proyecto', 'tipo_reporte'];
    document.addEventListener('change', (ev) => { if (FILTROS.includes(ev.target?.id)) refrescarContexto(); }, true);
    document.addEventListener('input', (ev) => { if (ev.target?.id === 'fecha_inicio' || ev.target?.id === 'fecha_fin') refrescarContexto(); }, true);
    // El tipo de reporte cambia con botones/pestañas de la vista (tipoReporteActivo): un clic fuera del panel lo revisa.
    document.addEventListener('click', (ev) => {
        if (!ev.target.closest || !ev.target.closest('#offcanvasAsistenteIa')) refrescarContexto();
    }, true);

    document.addEventListener('DOMContentLoaded', () => {
        const ta = $('eia-texto');
        if (ta) {
            ta.addEventListener('keydown', (ev) => {
                if (ev.key === 'Enter' && !ev.shiftKey) { ev.preventDefault(); EIA_enviar(); }
            });
        }
    });
})();
