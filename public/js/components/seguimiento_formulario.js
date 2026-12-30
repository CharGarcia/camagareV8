/**
 * Formulario de seguimiento a clientes: pinta las preguntas y lee las respuestas.
 * Lo comparten la ficha del asesor y la página pública del enlace, para que siempre pregunten lo mismo.
 *
 *   SEG_Formulario.pintar(caja, preguntas, modulos, { cliente, alCambiarModulos, productos })
 *     productos: { clave: texto } = los problemas son con productos o servicios y estos son sus motivos;
 *     sin él, son con módulos del sistema.
 *   SEG_Formulario.leer(caja) → { idPregunta: valor }
 */
(function () {
    'use strict';

    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const MOTIVOS = { error: 'Da un error', capacitacion: 'No sé cómo usarlo', lentitud: 'Está lento', otro: 'Otro' };
    const MAX_DIFICULTADES = 5;

    const radio = (id, v, t) => `<label><input type="radio" name="segf${id}" value="${esc(v)}"><span>${esc(t)}</span></label>`;

    function escala(p, min, max, bajo, alto) {
        let h = '';
        for (let i = min; i <= max; i++) h += radio(p.id, i, i);
        return `<div class="segf-ops">${h}${p.texto_na ? radio(p.id, 'na', p.texto_na) : ''}</div><div class="segf-pie"><span>${min} = ${bajo}</span><span>${max} = ${alto}</span></div>`;
    }

    function control(p, ops) {
        switch (p.tipo) {
            case 'escala5': return escala(p, 1, 5, 'muy mal', 'muy bien');
            case 'escala10': return escala(p, 0, 10, 'nada probable', 'muy probable');
            case 'opciones': return `<div class="segf-ops">${p.opciones.map(o => radio(p.id, o, o)).join('')}</div>`;
            case 'dificultad': return `<div class="segf-items"></div><button type="button" class="segf-b">+ ${ops.productos ? 'Agregar un problema' : 'Agregar un módulo con problemas'}</button>`;
            default: return `<textarea class="segf-c" rows="2" maxlength="2000" aria-label="${esc(p.texto)}"></textarea>`;
        }
    }

    function agregar(items, modulos, ops) {
        const cosa = ops.productos ? 'Producto o servicio' : 'Módulo';
        const d = document.createElement('div');
        d.className = 'segf-d';
        d.innerHTML = `<select class="segf-c" data-c="ruta" aria-label="${cosa}"><option value="">${cosa}: en general</option>${modulos.map(m => `<option value="${esc(m.ruta)}">${esc(m.nombre)}</option>`).join('')}</select>
            <select class="segf-c" data-c="motivo" aria-label="Qué pasa"><option value="">${ops.productos ? '¿Con qué tuvo el problema?' : '¿Qué pasa?'}</option>${Object.entries(ops.productos || MOTIVOS).map(([k, t]) => `<option value="${k}">${t}</option>`).join('')}</select>
            <textarea class="segf-c" data-c="detalle" rows="2" maxlength="2000" placeholder="Cuéntenos un poco más" aria-label="Detalle"></textarea>
            <div class="segf-fin">${ops.cliente ? '' : '<label><input type="checkbox" data-c="grave"> Es grave' + (ops.productos ? '' : ' (le impide trabajar)') + '</label>'}<button type="button" class="segf-x">Quitar</button></div>`;
        items.appendChild(d);
        const cambio = () => ops.alCambiarModulos && ops.alCambiarModulos([...items.querySelectorAll('[data-c="ruta"]')].map(s => s.value).filter(Boolean));
        d.querySelector('[data-c="ruta"]').addEventListener('change', cambio);
        d.querySelector('.segf-x').addEventListener('click', () => { d.remove(); cambio(); });
        d.querySelector('select').focus();
    }

    function pintar(caja, preguntas, modulos, ops) {
        ops = ops || {};
        caja.innerHTML = preguntas.map((p, i) => `<div class="segf-p" data-id="${p.id}" data-tipo="${p.tipo}"><div class="segf-t">${i + 1}. ${esc(p.texto)}${p.obligatoria ? ' <b title="Obligatoria">*</b>' : ''}</div>${control(p, ops)}</div>`).join('');
        caja.querySelectorAll('.segf-b').forEach(b => {
            const items = b.previousElementSibling;
            b.addEventListener('click', () => { if (items.children.length < MAX_DIFICULTADES) agregar(items, modulos, ops); });
        });
    }

    function leer(caja) {
        const out = {};
        caja.querySelectorAll('.segf-p').forEach(p => {
            let v;
            if (p.dataset.tipo === 'dificultad') {
                v = [...p.querySelectorAll('.segf-d')].map(d => {
                    const c = (n) => d.querySelector(`[data-c="${n}"]`);
                    return { ruta: c('ruta').value, motivo: c('motivo').value, detalle: c('detalle').value.trim(), grave: !!(c('grave') && c('grave').checked) };
                });
                if (!v.length) return;
            } else {
                const e = p.querySelector('input:checked') || p.querySelector('textarea');
                v = e ? e.value.trim() : '';
                if (v === '') return;
            }
            out[p.dataset.id] = v;
        });
        return out;
    }

    window.SEG_Formulario = { pintar, leer };
})();
