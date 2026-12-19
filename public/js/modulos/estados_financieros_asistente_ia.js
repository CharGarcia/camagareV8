/**
 * Asistente de ajustes con IA en Estados Financieros — fase 1 (diagnóstico, solo lectura).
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

    function bienvenida() {
        $('eia-mensajes').innerHTML = '';
        agregar('assistant', 'Hola. Puedo revisar los saldos, descuadres y controles de los estados financieros y explicarle **por qué** algo no está bien y **qué corregir**.\n'
            + '- Trabajo con el reporte, las fechas y el establecimiento que tiene elegidos.\n'
            + '- En esta versión solo consulto: no creo ni modifico asientos.');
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
        try {
            const r = await fetch(base() + '/asistenteIaConversacionAjax?id=' + encodeURIComponent(id), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const j = await r.json();
            if (!j.success) { Swal.fire('Asistente', j.error || 'No se pudo cargar.', 'warning'); return; }
            idConversacion = j.data.conversacion.id;
            $('eia-mensajes').innerHTML = '';
            j.data.mensajes.forEach((m) => agregar(m.rol, m.texto));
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
        $('eia-enviar').disabled = true;
        $('eia-texto').value = '';
        agregar('user', texto);
        const espera = agregar('assistant', 'Revisando la contabilidad…');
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
            agregar('assistant', j.data.respuesta, j.data.creditos > 0 ? ('Consultó la contabilidad · ' + j.data.creditos + ' crédito') : '');
            pintarCreditos(j.data.saldo);
        } catch (e) {
            console.error(e);
            espera.remove();
            agregar('assistant', 'Error de conexión. Si la respuesta no aparece, vuelva a abrir la conversación desde el historial.');
        } finally {
            enviando = false;
            $('eia-enviar').disabled = false;
            if (estadoCargado) cargarEstado();
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        const ta = $('eia-texto');
        if (ta) {
            ta.addEventListener('keydown', (ev) => {
                if (ev.key === 'Enter' && !ev.shiftKey) { ev.preventDefault(); EIA_enviar(); }
            });
        }
    });
})();
