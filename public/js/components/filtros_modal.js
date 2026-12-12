/**
 * Componente reusable: buscador de texto libre + botón "Filtros" que abre un modal
 * con todos los filtros del módulo + chips de los filtros activos junto al input.
 *
 * Sustituye al buscador con dropdown (filtros_busqueda.js). El contrato con el
 * backend es el mismo: el input hidden recibe el string serializado
 * `clave:valor clave:a..b texto libre`, que lee App\Helpers\FiltrosBusqueda::parsear().
 *
 * Uso desde un módulo:
 *
 *   new FiltrosModal({
 *     containerId:   'fmBuscador',       // div vacío donde se renderiza botón + input + chips
 *     hiddenInputId: 'buscar',           // input hidden con el string serializado
 *     placeholder:   'Buscar en todas las columnas...',
 *     titulo:        'Filtros de ingresos',
 *     inputWidth:    320,                // px del input de texto libre
 *     extraId:       'fmExtra',          // opcional: contenedor con botones del módulo (columnas, PDF,
 *                                        // Excel…) que se mueven al final del mismo grupo, pegados
 *     fields: [
 *       // tab:   pestaña del modal (p. ej. 'Ingreso'); con una sola no se pintan pestañas
 *       // grupo: encabezado dentro de la pestaña (se pinta cuando cambia)
 *       // col:   ancho Bootstrap dentro del modal (col-md-N); 4 por defecto
 *       { key: 'fecha',   label: 'Fecha',   type: 'date_range',   grupo: 'Documento', col: 6, atajos: true },
 *       { key: 'estado',  label: 'Estado',  type: 'select',       grupo: 'Documento',
 *         options: [{ v: 'registrado', l: 'Registrado' }, ...] },
 *       { key: 'cliente', label: 'Cliente', type: 'text',         grupo: 'Tercero' },
 *       { key: 'monto',   label: 'Monto',   type: 'number_range', grupo: 'Documento', col: 6 },
 *     ],
 *     // Opcional: búsqueda libre DENTRO de los registros (líneas, pagos…) en una pestaña.
 *     // El endpoint recibe ?q= y responde { rows: [ {…} ] }; cada fila trae los datos de la
 *     // línea que coincidió y del registro padre. Clic en la fila → onSelect (p. ej. filtrar
 *     // el listado a ese registro con fm.aplicarFiltro({ key:'numero', value: row.numero })).
 *     busquedaDetalle: {
 *       tab: 'Búsqueda por detalle', url: '/modulos/ingresos/buscarDetallesAjax',
 *       label: 'Buscar dentro de los ingresos', placeholder: 'Nº de factura, referencia, cheque…',
 *       columns: [{ key: 'origen', label: 'Tipo' }, { key: 'monto', label: 'Monto', align: 'end' }, …],
 *       onSelect: (row, fm) => fm.aplicarFiltro({ key: 'numero', value: row.numero_ingreso }),
 *       onOpen:   (row, fm) => { fm.hide(); abrirModalVer(row.id_ingreso); },
 *     },
 *     onApply: () => window.MIMODULO_fetchSearch(1),
 *
 *     // Opcional: filtros fijados por el usuario junto al buscador (ver «Filtros fijados»).
 *     fijables: {
 *       modulo:   'modulos/factura_venta',            // clave de preferencias (__vista__)
 *       fijados:  <?= json_encode($vistaConfig['__filtros_fijados__'] ?? null) ?>,
 *       defecto:  ['__texto__'],                      // sin preferencia guardada: como siempre
 *       periodos: [{ id: 'periodo_fecha', campo: 'fecha', label: 'Año / Mes de emisión' }],
 *     },
 *   }).init();
 *
 * Filtros fijados (`fijables`): cada usuario elige qué filtros ve siempre en la barra,
 * pegados al embudo, sin abrir el modal (pin junto a cada filtro del modal o el menú
 * «Barra del buscador» de su cabecera). La caja de texto libre es un elemento más
 * (`__texto__`) que se puede mostrar u ocultar. Un «periodo» es un par Año + Mes que
 * escribe un rango completo (mes o año) en el filtro de fecha `campo`. Se guarda por
 * usuario y módulo en __vista__.__filtros_fijados__. Sin `fijables` nada cambia.
 */
(function () {
    'use strict';

    function escapeHtml(s) {
        return String(s ?? '').replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
    }

    function ymd(d) {
        if (typeof window.CMG_fechaLocal === 'function') return window.CMG_fechaLocal(d);
        const p = n => String(n).padStart(2, '0');
        return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`;
    }

    // yyyy-mm-dd → dd-mm-yyyy (formato estándar de fechas del sistema)
    function fechaBonita(v) {
        const m = String(v || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
        return m ? `${m[3]}-${m[2]}-${m[1]}` : v;
    }

    const atajosFecha = [
        { id: 'hoy',        label: 'Hoy',        rango: () => { const d = new Date(); return [ymd(d), ymd(d)]; } },
        { id: 'semana',     label: 'Esta semana', rango: () => {
            const d = new Date(); const dia = (d.getDay() + 6) % 7; // lunes = 0
            const ini = new Date(d); ini.setDate(d.getDate() - dia);
            const fin = new Date(ini); fin.setDate(ini.getDate() + 6);
            return [ymd(ini), ymd(fin)];
        } },
        { id: 'mes',        label: 'Este mes',   rango: () => { const d = new Date(); return [ymd(new Date(d.getFullYear(), d.getMonth(), 1)), ymd(new Date(d.getFullYear(), d.getMonth() + 1, 0))]; } },
        { id: 'mes_pasado', label: 'Mes pasado', rango: () => { const d = new Date(); d.setMonth(d.getMonth() - 1); return [ymd(new Date(d.getFullYear(), d.getMonth(), 1)), ymd(new Date(d.getFullYear(), d.getMonth() + 1, 0))]; } },
        { id: 'anio',       label: 'Este año',   rango: () => { const y = new Date().getFullYear(); return [`${y}-01-01`, `${y}-12-31`]; } },
    ];

    function parseValor(key, valor, neg) {
        let m = valor.match(/^(.+?)\.\.(.+)$/);
        if (m) return { key, op: 'BETWEEN', value: [m[1].trim(), m[2].trim()], neg };
        m = valor.match(/^(>=|<=|>|<|=)(.+)$/);
        if (m) return { key, op: m[1], value: m[2].trim(), neg };
        if (valor.indexOf(',') !== -1) {
            return { key, op: 'IN', value: valor.split(',').map(v => v.trim()).filter(Boolean), neg };
        }
        return { key, op: 'ILIKE', value: valor, neg };
    }

    function parseInitial(buscar) {
        const filters = [];
        let texto = buscar || '';
        const regex = /(-?)([a-záéíóúñ_]+):("([^"]*)"|([^\s"]+))/giu;
        let m;
        while ((m = regex.exec(buscar || '')) !== null) {
            const neg = m[1] === '-';
            const key = m[2].toLowerCase();
            const valor = (m[4] !== undefined && m[4] !== '') ? m[4] : m[5];
            filters.push(parseValor(key, valor, neg));
            texto = texto.replace(m[0], '');
        }
        return { filters, texto: texto.trim().replace(/\s+/g, ' ') };
    }

    let seq = 0;

    // Elemento «caja de texto libre» dentro de los filtros fijados.
    const TEXTO = '__texto__';
    const MESES = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
        'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    function ultimoDiaMes(anio, mes) { return new Date(anio, mes, 0).getDate(); }

    /**
     * Rango que equivale a un año, un mes o un día completos → { anio, mes, dia }
     * ('' = sin ese nivel: mes '' = todo el año, dia '' = todo el mes); otro rango → null.
     */
    function parsePeriodo(f) {
        if (!f || f.neg || f.op !== 'BETWEEN' || !Array.isArray(f.value)) return null;
        const a = String(f.value[0]).match(/^(\d{4})-(\d{2})-(\d{2})$/);
        const b = String(f.value[1]).match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!a || !b || a[1] !== b[1]) return null;
        const anio = +a[1];
        if (a[2] === b[2] && a[3] === b[3]) return { anio, mes: +a[2], dia: +a[3] };
        if (a[3] !== '01') return null;
        if (a[2] === '01' && b[2] === '12' && b[3] === '31') return { anio, mes: '', dia: '' };
        if (a[2] === b[2] && +b[3] === ultimoDiaMes(anio, +a[2])) return { anio, mes: +a[2], dia: '' };
        return null;
    }

    function rangoPeriodo(anio, mes, dia) {
        const p = n => String(n).padStart(2, '0');
        if (!mes) return [`${anio}-01-01`, `${anio}-12-31`];
        const ult = ultimoDiaMes(anio, mes);
        if (dia) {
            const d = `${anio}-${p(mes)}-${p(Math.min(dia, ult))}`;  // 31 en un mes de 30 → día 30
            return [d, d];
        }
        return [`${anio}-${p(mes)}-01`, `${anio}-${p(mes)}-${p(ult)}`];
    }

    /**
     * Valores de las listas Año / Mes / Día → rango, o null sin año ni mes ni día.
     * Un mes sin año se entiende del año en curso; un día sin mes, del mes en curso.
     */
    function rangoDesdeListas(anio, mes, dia) {
        const hoy = new Date();
        mes = parseInt(mes, 10) || '';
        dia = parseInt(dia, 10) || '';
        if (dia && !mes) mes = hoy.getMonth() + 1;
        if (!anio && mes) anio = hoy.getFullYear();
        if (!anio) return null;
        return rangoPeriodo(+anio, mes, dia);
    }

    class FiltrosModal {
        constructor(opts) {
            this.opts = Object.assign({
                containerId: null,
                hiddenInputId: null,
                initialValue: '',
                placeholder: 'Buscar...',
                titulo: 'Filtros',
                inputWidth: 320,
                extraId: null,      // id de un contenedor con botones del módulo que se pegan al final del grupo
                tabDefault: 'General', // pestaña de los campos sin `tab`
                // Por defecto el cuerpo del modal no tiene scroll vertical propio: crece con su
                // contenido y, si no cabe en la ventana, se desplaza el modal completo.
                // true: vuelve al modal-dialog-scrollable de Bootstrap.
                scrollable: false,
                // Búsqueda libre dentro de los registros, en una pestaña (ver doc arriba).
                busquedaDetalle: null, // { tab, url, label, placeholder, hint, minChars, max, columns:[{key,label,align}], onSelect(row, fm), onOpen(row, fm) }
                fields: [],
                // Debe devolver la promesa de la búsqueda (p. ej. una función async):
                // el indicador de carga se apaga cuando esa promesa termina.
                onApply: () => {},
                debounceMs: 400,
                // Opcional: selector CSS de lo que se atenúa mientras se busca (p. ej. el
                // tbody del listado). Sin él, solo se muestra el spinner de la caja.
                loadingTarget: null,
                // Opcional: filtros fijados por el usuario en la barra (ver doc arriba).
                // { modulo, fijados, defecto, periodos:[{id,campo,label,icon,anios}], claveVista }
                fijables: null,
                // true: el modal no cambia de alto al pasar de una pestaña a otra (toma el de la
                // más alta) y los nombres de los filtros no se parten en dos líneas.
                estable: false,
                // Ordena la ventana en secciones con una regla común (ver organizarSecciones):
                // true = documento (Fecha · Estados · bloques), 'catalogo' = solo sus bloques
                // con Registro al final. false: los campos se pintan tal como llegan.
                secciones: false,
            }, opts || {});
            this.state = { filters: [], inputText: '' };
            this.applySeq = 0;
            this.uid = 'fm' + (++seq);
        }

        init() {
            const container = document.getElementById(this.opts.containerId);
            if (!container) return;
            this.container = container;

            // Un solo input-group pegado: [Filtros] [🔍 texto] [×] [+ botones del módulo].
            // El ancho fijo lo lleva el input (no el grupo) para que los botones que se
            // anexan no lo achiquen.
            container.classList.add('fm-search');
            container.innerHTML = `
                <div class="input-group input-group-sm fm-input-group">
                    <button type="button" class="btn btn-outline-secondary fm-btn" title="Filtros">
                        <i class="bi bi-funnel"></i><span class="badge rounded-pill bg-primary fm-badge d-none">0</span>
                    </button>
                    <div class="form-control fm-box" style="--fm-w:${parseInt(this.opts.inputWidth, 10) || 320}px" tabindex="-1">
                        <div class="fm-chips"></div>
                        <input type="text" class="fm-typer" placeholder="${escapeHtml(this.opts.placeholder)}" autocomplete="off">
                        <span class="fm-spin d-none" role="status" title="Buscando..."><span class="spinner-border text-primary"></span><span class="visually-hidden">Buscando...</span></span>
                    </div>
                </div>
            `;
            this.elGroup  = container.querySelector('.fm-input-group');
            this.elBtn    = container.querySelector('.fm-btn');
            this.elBadge  = container.querySelector('.fm-badge');
            this.elBox    = container.querySelector('.fm-box');
            this.elInput  = container.querySelector('.fm-typer');
            this.elSpin   = container.querySelector('.fm-spin');
            this.elChips  = container.querySelector('.fm-chips');
            this.elHidden = document.getElementById(this.opts.hiddenInputId);

            // Botones propios del módulo (columnas, PDF, Excel…): se mueven dentro del
            // mismo input-group, pegados al final. `extraId` es el contenedor que los
            // trae; si el JS no corre, quedan donde estaban (fallback visible).
            // Van dentro de un <span class="fm-extra"> para que en móvil pasen a su
            // propia línea (el CSS del componente los pega o los separa según el ancho).
            if (this.opts.extraId) {
                const extra = document.getElementById(this.opts.extraId);
                if (extra) {
                    const wrap = document.createElement('span');
                    wrap.className = 'fm-extra';
                    while (extra.firstChild) wrap.appendChild(extra.firstChild);
                    extra.remove();
                    this.elGroup.appendChild(wrap);
                }
            }

            this.opts.fields = this.organizarSecciones(this.opts.fields || []);
            this.periodoAuto = this.calcPeriodoAuto();
            this.initFijables();
            this.buildModal();

            // Al recargar (F5) o volver atrás, el navegador restaura el valor que tenía el
            // input oculto (Firefox siempre, Chrome a veces) y el buscador mostraba un filtro
            // que la lista —armada por el servidor sin él— no aplicaba. Manda el valor que
            // escribió el servidor en el HTML (defaultValue = atributo value).
            if (this.elHidden && this.elHidden.value !== this.elHidden.defaultValue) {
                this.elHidden.value = this.elHidden.defaultValue;
            }

            const base = (this.elHidden ? this.elHidden.value : '') || this.opts.initialValue || '';
            const ini = parseInitial(base);
            this.state.filters   = ini.filters;
            this.state.inputText = ini.texto;
            this.elInput.value   = ini.texto;
            this.renderFijos();
            this.renderChips();

            this.bindEvents();
        }

        // ── Modal ────────────────────────────────────────────────────────────────
        buildModal() {
            const id = `${this.uid}-modal`;
            const wrap = document.createElement('div');
            wrap.innerHTML = `
                <div class="modal fade fm-modal${this.opts.estable ? ' fm-estable' : ''}" id="${id}" tabindex="-1" aria-hidden="true">
                  <div class="modal-dialog modal-lg${this.opts.scrollable ? ' modal-dialog-scrollable' : ''}">
                    <div class="modal-content">
                      <div class="modal-header py-2">
                        <h6 class="modal-title fw-bold"><i class="bi bi-funnel me-2 text-primary"></i>${escapeHtml(this.opts.titulo)}</h6>
                        ${this.renderMenuFijar()}
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                      </div>
                      <div class="modal-body">
                        <form class="fm-form" onsubmit="return false;">${this.renderFields()}</form>
                      </div>
                      <div class="modal-footer py-2">
                        <button type="button" class="btn btn-sm btn-outline-danger me-auto fm-limpiar"><i class="bi bi-eraser me-1"></i>Limpiar filtros</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn btn-sm btn-primary fm-aplicar"><i class="bi bi-check-lg me-1"></i>Aplicar</button>
                      </div>
                    </div>
                  </div>
                </div>`;
            this.elModal = wrap.firstElementChild;
            document.body.appendChild(this.elModal);
            this.elForm = this.elModal.querySelector('.fm-form');
            // Solo se cierra con la X, Cancelar, Aplicar o Limpiar: ni clic fuera ni Escape,
            // para no perder lo que se está llenando por un clic accidental.
            this.modal  = (window.bootstrap && bootstrap.Modal)
                ? new bootstrap.Modal(this.elModal, { backdrop: 'static', keyboard: false })
                : null;

            this.bindBusquedaDetalle();
            this.bindFijar();
            this.elModal.querySelector('.fm-aplicar').addEventListener('click', () => this.applyFromModal());
            this.elModal.querySelector('.fm-limpiar').addEventListener('click', () => {
                this.state.filters = this.state.filters.filter(f => f.neg || !this.field(f.key));
                this.fillModal();
                this.renderChips();
                this.apply();
                this.hide();
            });
            this.elModal.addEventListener('shown.bs.modal', () => {
                const first = this.elForm.querySelector('input, select');
                if (first) first.focus();
            });
            this.elForm.addEventListener('keydown', e => {
                if (e.key === 'Enter' && e.target.tagName !== 'TEXTAREA') {
                    e.preventDefault();
                    this.applyFromModal();
                }
            });
            // Atajos de fecha: llenan los dos inputs del rango
            this.elForm.querySelectorAll('[data-fm-atajo]').forEach(btn => {
                btn.addEventListener('click', () => {
                    const key = btn.dataset.fmKey;
                    const atajo = atajosFecha.find(a => a.id === btn.dataset.fmAtajo);
                    if (!atajo) return;
                    const [ini, fin] = atajo.rango();
                    this.ctrl(key, 'from').value = ini;
                    this.ctrl(key, 'to').value   = fin;
                    this.syncPeriodoModal();
                });
            });
            this.bindPeriodoModal();
        }

        /** Pestañas del modal en orden de aparición (campo `tab`; sin él, todos van a una sola). */
        tabs() {
            const out = [];
            this.opts.fields.forEach(f => {
                const t = f.tab || this.opts.tabDefault;
                if (!out.includes(t)) out.push(t);
            });
            // Una pestaña puede tener solo la búsqueda libre (sin campos).
            const bd = this.opts.busquedaDetalle;
            if (bd && bd.url) {
                const t = bd.tab || this.opts.tabDefault;
                if (!out.includes(t)) out.push(t);
            }
            return out;
        }

        renderFields() {
            const tabs = this.tabs();
            if (tabs.length <= 1) {
                return `<div class="row g-2">${this.renderTabFields(this.opts.fields)}</div>`;
            }
            let nav = '<ul class="nav nav-tabs fm-tabs mb-2" role="tablist">';
            let panes = '<div class="tab-content">';
            tabs.forEach((t, idx) => {
                const id = `${this.uid}-tab-${idx}`;
                nav += `<li class="nav-item" role="presentation">
                    <button class="nav-link ${idx === 0 ? 'active' : ''}" type="button" data-bs-toggle="tab" data-bs-target="#${id}" role="tab">
                        ${escapeHtml(t)} <span class="badge rounded-pill bg-primary fm-tab-count d-none" data-tab="${escapeHtml(t)}">0</span>
                    </button></li>`;
                const campos = this.opts.fields.filter(f => (f.tab || this.opts.tabDefault) === t);
                const bd = this.opts.busquedaDetalle;
                const buscador = (bd && bd.url && (bd.tab || this.opts.tabDefault) === t) ? this.renderBusquedaDetalle(bd, campos.length > 0) : '';
                panes += `<div class="tab-pane fade ${idx === 0 ? 'show active' : ''}" id="${id}" role="tabpanel">
                    ${buscador}
                    ${campos.length ? `<div class="row g-2">${this.renderTabFields(campos)}</div>` : ''}</div>`;
            });
            return nav + '</ul>' + panes + '</div>';
        }

        // ── Búsqueda libre dentro de los registros (pestaña de detalles) ─────────
        renderBusquedaDetalle(bd, conCampos = false) {
            const cols = bd.columns || [];
            return `<div class="fm-det">
                <label class="form-label fm-label d-block"><i class="bi bi-search me-1 text-muted"></i>${escapeHtml(bd.label || 'Buscar dentro de los registros')}</label>
                <div class="input-group input-group-sm">
                    <input type="text" class="form-control fm-det-input" placeholder="${escapeHtml(bd.placeholder || 'Escriba para buscar...')}" autocomplete="off">
                    <button type="button" class="btn btn-outline-secondary fm-det-clear" title="Limpiar"><i class="bi bi-x-lg"></i></button>
                </div>
                ${bd.hint ? `<div class="fm-det-hint text-muted small mt-1">${escapeHtml(bd.hint)}</div>` : ''}
                <div class="fm-det-results mt-2 d-none">
                    <div class="fm-det-count text-muted small mb-1"></div>
                    <div class="fm-det-scroll border rounded">
                        <table class="table table-sm table-hover mb-0 fm-det-table">
                            <thead class="table-light"><tr>
                                ${cols.map(c => `<th class="${c.align === 'end' ? 'text-end' : ''}">${escapeHtml(c.label)}</th>`).join('')}
                                ${bd.onOpen ? '<th class="text-center" style="width:36px"></th>' : ''}
                            </tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
            ${conCampos ? '<div class="fm-det-sep"><span>Filtros por campo</span></div>' : ''}`;
        }

        bindBusquedaDetalle() {
            const bd = this.opts.busquedaDetalle;
            const box = this.elForm.querySelector('.fm-det');
            if (!bd || !box) return;
            this.elDetInput   = box.querySelector('.fm-det-input');
            this.elDetResults = box.querySelector('.fm-det-results');
            this.elDetCount   = box.querySelector('.fm-det-count');
            this.elDetBody    = box.querySelector('.fm-det-table tbody');

            let timer = null, reqSeq = 0;
            const buscar = async () => {
                const q = this.elDetInput.value.trim();
                const min = bd.minChars || 2;
                if (q.length < min) { this.elDetResults.classList.add('d-none'); return; }
                const mySeq = ++reqSeq;
                const cols = bd.columns || [];
                this.elDetResults.classList.remove('d-none');
                this.elDetCount.textContent = 'Buscando...';
                this.elDetBody.innerHTML = `<tr><td colspan="${cols.length + 1}" class="text-center py-3"><span class="spinner-border spinner-border-sm text-primary"></span></td></tr>`;
                try {
                    const sep = bd.url.indexOf('?') === -1 ? '?' : '&';
                    const resp = await fetch(`${bd.url}${sep}q=${encodeURIComponent(q)}`);
                    const data = await resp.json();
                    if (mySeq !== reqSeq) return; // llegó una respuesta vieja
                    this.renderDetRows(data.rows || [], bd);
                } catch (e) {
                    console.error('busquedaDetalle:', e);
                    if (mySeq !== reqSeq) return;
                    this.elDetCount.textContent = '';
                    this.elDetBody.innerHTML = `<tr><td colspan="${cols.length + 1}" class="text-danger text-center py-3">Error al buscar.</td></tr>`;
                }
            };
            this.elDetInput.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(buscar, bd.debounceMs || 350); });
            this.elDetInput.addEventListener('keydown', e => {
                if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); clearTimeout(timer); buscar(); }
            });
            box.querySelector('.fm-det-clear').addEventListener('click', () => {
                this.elDetInput.value = '';
                this.elDetResults.classList.add('d-none');
                this.elDetInput.focus();
            });
        }

        renderDetRows(rows, bd) {
            const cols = bd.columns || [];
            const n = rows.length;
            const max = bd.max || 50;
            this.elDetCount.textContent = n === 0 ? 'Sin coincidencias.'
                : (n >= max ? `Se muestran las primeras ${max} coincidencias; afine la búsqueda.` : `${n} coincidencia${n === 1 ? '' : 's'}.`);
            this.elDetBody.innerHTML = '';
            rows.forEach(row => {
                const tr = document.createElement('tr');
                tr.setAttribute('role', 'button');
                tr.innerHTML = cols.map(c => {
                    const v = row[c.key] ?? '';
                    const cls = [c.align === 'end' ? 'text-end' : '', c.class || ''].join(' ').trim();
                    return `<td class="${cls}" title="${escapeHtml(v)}">${escapeHtml(v)}</td>`;
                }).join('') + (bd.onOpen ? `<td class="text-center"><button type="button" class="btn btn-link btn-sm p-0 fm-det-open" title="Abrir"><i class="bi bi-box-arrow-up-right"></i></button></td>` : '');
                tr.addEventListener('click', () => { if (bd.onSelect) bd.onSelect(row, this); });
                const open = tr.querySelector('.fm-det-open');
                if (open) open.addEventListener('click', e => { e.stopPropagation(); bd.onOpen(row, this); });
                this.elDetBody.appendChild(tr);
            });
        }

        /** Fija un filtro (reemplaza el de la misma clave), repinta chips y aplica. */
        /**
         * Fija un filtro (reemplaza el de la misma clave) y repinta los chips.
         * @param {boolean} cerrar  cierra el modal después (por defecto sí)
         * @param {boolean} aplicar lanza la búsqueda (por defecto sí); con false se pueden
         *                          encadenar varios cambios y aplicar solo el último
         */
        aplicarFiltro(f, cerrar = true, aplicar = true) {
            if (!f || !f.key) return;
            f.op = f.op || (Array.isArray(f.value) ? 'BETWEEN' : 'ILIKE');
            const idx = this.state.filters.findIndex(x => x.key === f.key && !x.neg);
            if (idx >= 0) this.state.filters[idx] = f; else this.state.filters.push(f);
            this.renderChips();
            if (aplicar) this.apply();
            if (cerrar) this.hide();
        }

        /** ¿Hay un filtro activo (no negado) con esta clave y, si se indica, este valor? */
        tieneFiltro(key, value) {
            return this.state.filters.some(x => x.key === key && !x.neg
                && (value === undefined || JSON.stringify(x.value) === JSON.stringify(value)));
        }

        /** Copia del filtro activo (no negado) con esta clave, o null. Solo lectura. */
        getFiltro(key) {
            const f = this.state.filters.find(x => x.key === key && !x.neg);
            return f ? JSON.parse(JSON.stringify(f)) : null;
        }

        /**
         * Quita los filtros (no negados) con esta clave y, si se indica, este valor;
         * repinta chips y (por defecto) aplica. Pensado para accesos directos de la vista
         * que encienden/apagan un filtro sin tocar el estado interno del componente.
         * No hace nada si no había ese filtro.
         */
        quitarFiltro(key, value, aplicar = true) {
            const antes = this.state.filters.length;
            this.state.filters = this.state.filters.filter(x => !(x.key === key && !x.neg
                && (value === undefined || JSON.stringify(x.value) === JSON.stringify(value))));
            if (this.state.filters.length === antes) return;
            this.renderChips();
            if (aplicar) this.apply();
        }

        /** Vacía texto libre y filtros (incluidos los negados). Con aplicar=false solo repinta. */
        limpiar(aplicar = true) {
            this.state.filters = [];
            this.state.inputText = '';
            if (this.elInput) this.elInput.value = '';
            if (this.elHidden) this.elHidden.value = '';
            this.renderChips();
            if (aplicar) this.apply();
        }

        /** Cuántos filtros activos hay en cada pestaña (badge del nav). */
        updateTabCounts() {
            if (!this.elForm) return;
            this.elForm.querySelectorAll('.fm-tab-count').forEach(b => {
                const n = this.state.filters.filter(f => {
                    const fld = this.field(f.key);
                    return fld && (fld.tab || this.opts.tabDefault) === b.dataset.tab;
                }).length;
                b.textContent = n;
                b.classList.toggle('d-none', n === 0);
            });
        }

        renderTabFields(fields) {
            let html = '';
            let grupoActual = null;
            fields.forEach(f => {
                if (f.grupo && f.grupo !== grupoActual) {
                    grupoActual = f.grupo;
                    html += `<div class="col-12 fm-grupo">${escapeHtml(f.grupo)}</div>`;
                }
                const col = parseInt(f.col, 10) || 4;
                const icon = f.icon ? `<i class="bi ${escapeHtml(f.icon)} me-1 text-muted"></i>` : '';
                const pin = this.fijados ? `<button type="button" class="fm-pin" data-fm-pin="${escapeHtml(f.key)}" title="Mostrar siempre en la barra del buscador"><i class="bi bi-pin-angle"></i></button>` : '';
                html += `<div class="col-md-${col} col-12"><label class="form-label fm-label d-block${pin ? ' fm-label-pin' : ''}" title="${escapeHtml(f.label)}">${icon}${escapeHtml(f.label)}${pin}</label>`;
                if (f.type === 'text') {
                    html += `<input type="text" class="form-control form-control-sm" data-fm-key="${escapeHtml(f.key)}" data-fm-part="v" placeholder="${escapeHtml(f.placeholder || '')}">`;
                } else if (f.type === 'select') {
                    html += `<select class="form-select form-select-sm" data-fm-key="${escapeHtml(f.key)}" data-fm-part="v">
                        <option value="">${escapeHtml(f.placeholderOption || 'Todos')}</option>
                        ${(f.options || []).map(o => `<option value="${escapeHtml(o.v)}">${escapeHtml(o.l)}</option>`).join('')}
                    </select>`;
                } else if (f.type === 'date_range') {
                    html += `<div class="input-group input-group-sm">
                        <input type="date" class="form-control" data-fm-key="${escapeHtml(f.key)}" data-fm-part="from" title="Desde">
                        <span class="input-group-text">a</span>
                        <input type="date" class="form-control" data-fm-key="${escapeHtml(f.key)}" data-fm-part="to" title="Hasta">
                    </div>`;
                    if (f.atajos) {
                        html += `<div class="fm-atajos">${atajosFecha.map(a =>
                            `<button type="button" class="btn btn-link btn-sm p-0" data-fm-atajo="${a.id}" data-fm-key="${escapeHtml(f.key)}">${a.label}</button>`
                        ).join('<span class="text-muted mx-1">·</span>')}</div>`;
                    }
                    const pa = this.periodoAuto;
                    if (pa && pa.campo === f.key) {
                        // Año / Mes / Día automático, en la misma celda: no corre la grilla.
                        const pinPa = this.fijados ? `<button type="button" class="btn btn-outline-secondary fm-pin" data-fm-pin="${escapeHtml(pa.key)}"><i class="bi bi-pin-angle"></i></button>` : '';
                        html += `<div class="input-group input-group-sm fm-periodo fm-periodo-inline">`
                            + `<span class="input-group-text" title="Año / Mes / Día"><i class="bi bi-calendar3"></i></span>`
                            + this.htmlPeriodo(pa, part => `fm-per-${part}`, part => `data-fm-key="${escapeHtml(pa.key)}" data-fm-part="${part}" title="${{ anio: 'Año', mes: 'Mes', dia: 'Día' }[part]}"`)
                            + pinPa + '</div>';
                    }
                } else if (f.type === 'number_range') {
                    html += `<div class="input-group input-group-sm">
                        <input type="number" step="0.01" class="form-control" data-fm-key="${escapeHtml(f.key)}" data-fm-part="from" placeholder="Mín.">
                        <span class="input-group-text">a</span>
                        <input type="number" step="0.01" class="form-control" data-fm-key="${escapeHtml(f.key)}" data-fm-part="to" placeholder="Máx.">
                    </div>`;
                } else if (f.type === 'periodo') {
                    // Año / Mes / Día: escribe un rango completo en el filtro de fecha `campo`.
                    html += `<div class="input-group input-group-sm fm-periodo">${this.htmlPeriodo(f,
                        part => `fm-per-${part}`,
                        part => `data-fm-key="${escapeHtml(f.key)}" data-fm-part="${part}"`)}</div>`;
                }
                html += '</div>';
            });
            return html;
        }

        field(key) { return this.opts.fields.find(f => f.key === key); }
        ctrl(key, part) { return this.elForm.querySelector(`[data-fm-key="${key}"][data-fm-part="${part}"]`); }

        /** Carga el estado actual en los controles del modal. */
        fillModal() {
            this.opts.fields.forEach(f => {
                const cur = this.state.filters.find(x => x.key === f.key && !x.neg);
                if (f.type === 'text' || f.type === 'select') {
                    const el = this.ctrl(f.key, 'v');
                    if (!el) return;
                    let v = '';
                    if (cur) v = Array.isArray(cur.value) ? cur.value.join(',') : cur.value;
                    el.value = v;
                } else {
                    const from = this.ctrl(f.key, 'from'), to = this.ctrl(f.key, 'to');
                    if (!from || !to) return;
                    from.value = ''; to.value = '';
                    if (!cur) return;
                    if (cur.op === 'BETWEEN' && Array.isArray(cur.value)) { from.value = cur.value[0]; to.value = cur.value[1]; }
                    else if (cur.op === '>=' || cur.op === '>') from.value = cur.value;
                    else if (cur.op === '<=' || cur.op === '<') to.value = cur.value;
                    else if (cur.op === '=' || cur.op === 'ILIKE') { from.value = cur.value; to.value = cur.value; }
                }
            });
            this.syncPeriodoModal();
        }

        /** Campos Año / Mes / Día del modal. */
        camposPeriodo() {
            return this.opts.fields.filter(f => f.type === 'periodo' && f.campo)
                .concat(this.periodoAuto ? [this.periodoAuto] : []);
        }

        /**
         * Año / Mes / Día automático: con `fijables` (salvo `fijables.periodoAuto === false`),
         * la fecha principal del módulo —el primer rango de fechas con atajos o, si no hay,
         * el primero— lleva debajo las listas Año / Mes / Día, también fijables en la barra.
         * No se agrega si el módulo ya declara un campo `type: 'periodo'` sobre esa fecha.
         */
        calcPeriodoAuto() {
            const fj = this.opts.fijables;
            if (!fj || fj.periodoAuto === false) return null;
            const fechas = this.opts.fields.filter(f => f.type === 'date_range' && f.key);
            const fecha = fechas.find(f => f.atajos) || fechas[0];
            if (!fecha) return null;
            if (this.opts.fields.some(f => f.type === 'periodo' && f.campo === fecha.key)) return null;
            return {
                key: 'periodo_' + fecha.key, type: 'periodo', campo: fecha.key,
                label: 'Año / Mes / Día' + (fecha.label ? ' · ' + fecha.label : ''),
                icon: 'bi-calendar3', tab: fecha.tab, anios: fj.anios,
            };
        }

        /**
         * Pone en las listas Año / Mes / Día del modal lo que hay en el rango de fechas de
         * su `campo` (o en el filtro activo, si ese rango no está en el modal). Si el rango
         * no es un año, un mes o un día completos, las listas quedan vacías.
         */
        syncPeriodoModal() {
            if (!this.elForm) return;
            this.camposPeriodo().forEach(f => {
                const from = this.ctrl(f.campo, 'from'), to = this.ctrl(f.campo, 'to');
                const flt = (from && to)
                    ? { op: 'BETWEEN', value: [from.value, to.value] }
                    : this.state.filters.find(x => x.key === f.campo && !x.neg);
                const pp = parsePeriodo(flt);
                ['anio', 'mes', 'dia'].forEach(part => {
                    const el = this.ctrl(f.key, part);
                    if (!el) return;
                    const v = pp ? String(pp[part] ?? '') : '';
                    if (v && !Array.from(el.options).some(o => o.value === v)) el.add(new Option(v, v));
                    el.value = v;
                });
            });
        }

        /** Enlaza las listas Año / Mes / Día con el rango de fechas de su campo en el modal. */
        bindPeriodoModal() {
            this.camposPeriodo().forEach(f => {
                ['anio', 'mes', 'dia'].forEach(part => {
                    const el = this.ctrl(f.key, part);
                    if (!el) return;
                    el.addEventListener('change', () => {
                        const from = this.ctrl(f.campo, 'from'), to = this.ctrl(f.campo, 'to');
                        if (!from || !to) return;   // sin rango en el modal: se lee al Aplicar
                        const r = rangoDesdeListas(this.ctrl(f.key, 'anio')?.value, this.ctrl(f.key, 'mes')?.value, this.ctrl(f.key, 'dia')?.value);
                        from.value = r ? r[0] : '';
                        to.value   = r ? r[1] : '';
                        this.syncPeriodoModal();    // muestra el año/mes completado solo
                    });
                });
                ['from', 'to'].forEach(part => {
                    const el = this.ctrl(f.campo, part);
                    if (el) el.addEventListener('change', () => this.syncPeriodoModal());
                });
            });
        }

        /** Lee los controles del modal y reconstruye los filtros. */
        applyFromModal() {
            // Se conservan los filtros que el modal no puede representar (negados o de
            // claves sin control), por ejemplo los que llegan escritos en la URL.
            const conservar = this.state.filters.filter(f => f.neg || !this.field(f.key));
            const nuevos = [];
            this.opts.fields.forEach(f => {
                let flt = null;
                if (f.type === 'text') {
                    const v = (this.ctrl(f.key, 'v')?.value || '').trim();
                    if (v) flt = { key: f.key, op: 'ILIKE', value: v };
                } else if (f.type === 'select') {
                    const v = this.ctrl(f.key, 'v')?.value || '';
                    if (v) flt = { key: f.key, op: '=', value: v };
                } else if (f.type === 'date_range' || f.type === 'number_range') {
                    const a = (this.ctrl(f.key, 'from')?.value || '').trim();
                    const b = (this.ctrl(f.key, 'to')?.value || '').trim();
                    if (a && b) flt = { key: f.key, op: 'BETWEEN', value: [a, b] };
                    else if (a) flt = { key: f.key, op: '>=', value: a };
                    else if (b) flt = { key: f.key, op: '<=', value: b };
                } else if (f.type === 'periodo' && f.campo && !this.ctrl(f.campo, 'from')) {
                    // Periodo sin rango de fechas en el modal: escribe él mismo el filtro.
                    const r = rangoDesdeListas(this.ctrl(f.key, 'anio')?.value, this.ctrl(f.key, 'mes')?.value, this.ctrl(f.key, 'dia')?.value);
                    for (let i = conservar.length - 1; i >= 0; i--) {
                        if (conservar[i].key === f.campo && !conservar[i].neg) conservar.splice(i, 1);
                    }
                    if (r) flt = { key: f.campo, op: 'BETWEEN', value: r };
                }
                if (flt) nuevos.push(flt);
            });
            this.state.filters = conservar.concat(nuevos);
            this.renderChips();
            this.apply();
            this.hide();
        }

        show() { this.fillModal(); this.updateTabCounts(); if (this.modal) this.modal.show(); }
        hide() { if (this.modal) this.modal.hide(); }

        // ── Input de texto libre y chips ─────────────────────────────────────────
        bindEvents() {
            this.elBtn.addEventListener('click', () => this.show());
            // Los chips viven dentro de la caja: clic en cualquier hueco enfoca el input.
            this.elBox.addEventListener('click', e => {
                if (e.target === this.elBox || e.target === this.elChips) this.elInput.focus();
            });

            let debounce;
            this.elInput.addEventListener('input', () => {
                this.state.inputText = this.elInput.value;
                clearTimeout(debounce);
                // El spinner se enciende al teclear (búsqueda en espera), no recién
                // cuando sale la petición: así no hay un hueco en que parezca que no
                // pasa nada.
                this.setLoading(true);
                debounce = setTimeout(() => this.apply(), this.opts.debounceMs);
            });
            this.elInput.addEventListener('keydown', e => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(debounce);
                    this.state.inputText = this.elInput.value;
                    this.apply();
                } else if (e.key === 'Escape') {
                    clearTimeout(debounce);
                    this.elInput.value = '';
                    this.state.inputText = '';
                    this.apply();
                } else if (e.key === 'Backspace' && this.elInput.value === '' && this.state.filters.length > 0) {
                    // Con el input vacío, Backspace quita el último chip.
                    // Con el input vacío, Backspace quita el último chip visible (no un
                    // filtro que se está viendo en un control fijado de la barra).
                    let i = this.state.filters.length - 1;
                    while (i >= 0 && this.cubiertoPorBarra(this.state.filters[i])) i--;
                    if (i < 0) return;
                    e.preventDefault();
                    this.state.filters.splice(i, 1);
                    this.renderChips();
                    this.apply();
                }
            });
        }

        formatDisplay(f) {
            const fld = this.field(f.key);
            const esFecha = fld && fld.type === 'date_range';
            const fmt = v => esFecha ? fechaBonita(v) : v;
            if (f.op === 'BETWEEN' && Array.isArray(f.value)) return `${fmt(f.value[0])} → ${fmt(f.value[1])}`;
            if (f.op === 'IN' && Array.isArray(f.value)) {
                if (fld && fld.type === 'select') {
                    return f.value.map(v => ((fld.options || []).find(o => o.v === v) || { l: v }).l).join(', ');
                }
                return f.value.join(', ');
            }
            if (f.op === '>=') return `desde ${fmt(f.value)}`;
            if (f.op === '<=') return `hasta ${fmt(f.value)}`;
            if (f.op === '>' || f.op === '<') return `${f.op} ${fmt(f.value)}`;
            if (fld && fld.type === 'select') {
                const opt = (fld.options || []).find(o => o.v === f.value);
                return opt ? opt.l : f.value;
            }
            return fmt(f.value);
        }

        renderChips() {
            this.elChips.innerHTML = '';
            const n = this.state.filters.length;
            this.elBadge.textContent = n;
            this.elBadge.classList.toggle('d-none', n === 0);
            this.elBtn.classList.toggle('btn-outline-primary', n > 0);
            this.elBtn.classList.toggle('btn-outline-secondary', n === 0);
            this.updateTabCounts();

            let visibles = 0;
            this.state.filters.forEach((f, idx) => {
                // Lo que ya se ve en un filtro fijado de la barra no se repite como chip.
                if (this.cubiertoPorBarra(f)) return;
                visibles++;
                const fld = this.field(f.key);
                const label = fld ? fld.label : f.key;
                const chip = document.createElement('span');
                chip.className = 'fm-chip' + (f.neg ? ' fm-chip-neg' : '');
                chip.title = 'Clic para editar en el modal';
                chip.innerHTML = `<span class="fm-chip-key">${f.neg ? '≠ ' : ''}${escapeHtml(label)}:</span> <span>${escapeHtml(this.formatDisplay(f))}</span> <span class="fm-chip-x" title="Quitar">×</span>`;
                chip.addEventListener('click', () => this.show());
                chip.querySelector('.fm-chip-x').addEventListener('click', e => {
                    e.stopPropagation();
                    this.state.filters.splice(idx, 1);
                    this.renderChips();
                    this.apply();
                });
                this.elChips.appendChild(chip);
            });
            this.elChips.classList.toggle('d-none', visibles === 0);
            this.syncFijos();
        }

        // ── Serialización (mismo formato que FiltrosBusqueda::parsear en PHP) ────
        serialize() {
            const parts = [];
            for (const f of this.state.filters) {
                const neg = f.neg ? '-' : '';
                let v = '';
                if (f.op === 'BETWEEN' && Array.isArray(f.value)) v = `${f.value[0]}..${f.value[1]}`;
                else if (f.op === 'IN' && Array.isArray(f.value))  v = f.value.join(',');
                else if (f.op === 'ILIKE' || f.op === '=')          v = f.value;
                else                                                 v = f.op + f.value;
                if (typeof v === 'string' && v.indexOf(' ') !== -1) v = `"${v}"`;
                parts.push(`${neg}${f.key}:${v}`);
            }
            if (this.state.inputText.trim()) parts.push(this.state.inputText.trim());
            return parts.join(' ');
        }

        apply() {
            if (this.elHidden) this.elHidden.value = this.serialize();

            // Cada búsqueda lleva un número: si el usuario lanza otra antes de que
            // termine la anterior, solo la ÚLTIMA apaga el indicador (una respuesta
            // vieja que llega tarde no lo apaga mientras la nueva sigue en curso).
            const mySeq  = ++this.applySeq;
            const inicio = Date.now();
            this.setLoading(true);

            let resultado;
            try { resultado = this.opts.onApply(); } catch (e) { console.error('onApply error:', e); }

            Promise.resolve(resultado)
                .catch(e => console.error('onApply error:', e))
                .finally(() => {
                    if (mySeq !== this.applySeq) return;
                    // Mínimo visible de 250 ms: una respuesta instantánea no debe
                    // parpadear, pero sí dejar claro que la búsqueda se hizo.
                    const resto = Math.max(0, 250 - (Date.now() - inicio));
                    setTimeout(() => { if (mySeq === this.applySeq) this.setLoading(false); }, resto);
                });
        }

        /** Enciende/apaga el spinner de la caja y la atenuación de `loadingTarget`. */
        setLoading(on) {
            if (this.elSpin) this.elSpin.classList.toggle('d-none', !on);
            if (this.elBox) {
                this.elBox.classList.toggle('fm-cargando', !!on);
                this.elBox.setAttribute('aria-busy', on ? 'true' : 'false');
            }
            if (this.opts.loadingTarget) {
                document.querySelectorAll(this.opts.loadingTarget)
                    .forEach(el => el.classList.toggle('fm-cargando-target', !!on));
            }
        }

        // ── Secciones de la ventana (opción `secciones`) ─────────────────────────
        /**
         * Regla común para que la ventana no tenga todos los filtros amontonados:
         *
         * - Más de 10 filtros: una pestaña por sección, en este orden —
         *     Fecha   (rangos de fecha que no son del bloque «Registro», y Año / Mes del período)
         *     Estados (estado, estado de pago, correo, novedad SRI, asiento, aprobación…)
         *     los bloques (`grupo`) del módulo, en su orden, con «Registro» al final.
         *   En modo 'catalogo' no hay Fecha ni Estados: solo los bloques.
         * - 10 filtros o menos: una sola página; los bloques quedan como subtítulos y en
         *   documentos las fechas van primero en un bloque «Fecha».
         * - Un bloque de un solo filtro se une al anterior.
         * - Anchos uniformes: rangos y Año / Mes / Día media fila, listas y textos cortos un
         *   tercio, textos largos media fila; si una fila queda incompleta, el último filtro
         *   se ensancha hasta cerrarla. Así ninguna fila queda desarmada.
         * Un campo puede forzar su sección con `seccion: 'Nombre'`.
         * La búsqueda por detalle sigue siendo la última pestaña.
         */
        organizarSecciones(fields) {
            const modo = this.opts.secciones;
            if (!modo || !fields.length) return fields;
            const catalogo = modo === 'catalogo';
            const fs = fields.map(f => Object.assign({}, f));
            const pestanas = fs.length > 10;
            const FECHA = 'Fecha', ESTADOS = 'Estados', REGISTRO = 'Registro';
            const reEstado = /^(estado|estado_[a-z_]+|correo|pago|sri|asiento|aprobacion|aprobacion_cliente|aprobado|prioridad|departamento|retencion|facturada|facturado|cuadrado|con_error|resultado|vigencia)$/;
            const esFecha = f => !catalogo && ((f.type === 'date_range' && f.grupo !== REGISTRO)
                || (f.type === 'select' && /^(anio|mes|mes_factura)$/.test(f.key)));
            const esEstado = f => !catalogo && pestanas && f.type === 'select' && reEstado.test(f.key);
            fs.forEach(f => {
                f._sec = f.seccion || (esFecha(f) ? FECHA : esEstado(f) ? ESTADOS : (f.grupo || 'Filtros'));
            });

            // Orden: Fecha, Estados, bloques en su orden de aparición, Registro al final.
            let orden = [];
            const agregar = s => { if (!orden.includes(s)) orden.push(s); };
            if (fs.some(f => f._sec === FECHA)) agregar(FECHA);
            if (fs.some(f => f._sec === ESTADOS)) agregar(ESTADOS);
            fs.forEach(f => { if (f._sec !== REGISTRO) agregar(f._sec); });
            if (fs.some(f => f._sec === REGISTRO)) agregar(REGISTRO);

            // Un bloque de un solo filtro se une al bloque anterior (o al siguiente si es el primero).
            orden.slice().forEach(s => {
                if (s === FECHA || s === ESTADOS) return;
                const miembros = fs.filter(f => f._sec === s);
                if (miembros.length !== 1 || fs.some(f => f.seccion === s)) return;
                const otros = orden.filter(x => x !== s && x !== FECHA && x !== ESTADOS);
                if (!otros.length) return;
                const i = orden.indexOf(s);
                const destino = orden.slice(0, i).reverse().find(x => otros.includes(x)) || otros[0];
                miembros[0]._sec = destino;
                orden = orden.filter(x => x !== s);
            });

            const rango = s => orden.indexOf(s);
            const ordenados = fs.map((f, i) => ({ f, i }))
                .sort((a, b) => (rango(a.f._sec) - rango(b.f._sec)) || (a.i - b.i))
                .map(x => x.f);
            const unaPestana = (fields[0] && fields[0].tab) || this.opts.tabDefault;
            ordenados.forEach(f => {
                if (pestanas) { f.tab = f._sec; f.grupo = ''; }
                else { f.tab = unaPestana; f.grupo = f._sec; }
            });

            // Anchos: cada sección (o bloque) arma sus filas de 12 columnas completas.
            const largo = f => f.type === 'text' && /(obs|observ|descrip|clave|motivo|direccion|nota|detalle|concepto|glosa|referencia|autorizacion)/.test(f.key);
            const base = f => (['date_range', 'number_range', 'periodo'].includes(f.type) || largo(f)) ? 6 : 4;
            let actual = null, fila = [], suma = 0;
            const cerrar = () => { if (fila.length && suma < 12) fila[fila.length - 1].col += 12 - suma; fila = []; suma = 0; };
            ordenados.forEach(f => {
                const seg = f._sec;
                if (seg !== actual) { cerrar(); actual = seg; }
                const w = base(f);
                if (suma + w > 12) cerrar();
                f.col = w; fila.push(f); suma += w;
            });
            cerrar();
            ordenados.forEach(f => { delete f._sec; });
            return ordenados;
        }

        // ── Filtros fijados en la barra (opción `fijables`) ──────────────────────
        initFijables() {
            this.fijados  = null;   // null = el módulo no usa filtros fijados
            this.periodos = [];
            const fj = this.opts.fijables;
            if (!fj) return;
            // Periodos: los campos `type: 'periodo'` del modal y, por compatibilidad, los
            // declarados solo para la barra en `fijables.periodos`.
            this.periodos = this.opts.fields.filter(f => f.type === 'periodo' && f.campo)
                .map(f => ({ id: f.key, campo: f.campo, label: f.label, icon: f.icon, anios: f.anios }))
                .concat(this.periodoAuto ? [{ id: this.periodoAuto.key, campo: this.periodoAuto.campo, label: this.periodoAuto.label, icon: this.periodoAuto.icon, anios: this.periodoAuto.anios }] : [])
                .concat((fj.periodos || []).filter(p => p && p.id && p.campo && !this.field(p.id)));
            const validos = new Set(this.itemsFijables().map(i => i.id));
            const base = Array.isArray(fj.fijados) ? fj.fijados : (fj.defecto || [TEXTO]);
            this.fijados = base.filter((id, i) => validos.has(id) && base.indexOf(id) === i);
        }

        /** Todo lo que se puede fijar: caja de texto, periodos y cada filtro del modal. */
        itemsFijables() {
            const varias = this.tabs().length > 1;
            const pa = this.periodoAuto;
            const grupoDe = f => [varias ? (f.tab || this.opts.tabDefault) : '', f.grupo || ''].filter(Boolean).join(' · ') || 'Filtros';
            return [{ id: TEXTO, label: 'Buscador de texto', icon: 'bi-search', grupo: 'Búsqueda' }]
                .concat(this.periodos.filter(p => !this.field(p.id) && !(pa && p.id === pa.key))
                    .map(p => ({ id: p.id, label: p.label || 'Año / Mes / Día', icon: p.icon || 'bi-calendar3', grupo: 'Periodo' })))
                .concat(this.opts.fields.flatMap(f => {
                    const it = { id: f.key, label: f.label, icon: f.icon || '', grupo: grupoDe(f) };
                    // El Año / Mes / Día automático va justo antes de su fecha, en su mismo grupo.
                    return (pa && f.key === pa.campo)
                        ? [{ id: pa.key, label: 'Año / Mes / Día', icon: pa.icon, grupo: grupoDe(f) }, it]
                        : [it];
                }));
        }

        esFijado(id) { return this.fijados ? this.fijados.includes(id) : id === TEXTO; }

        /** ¿El filtro ya se ve (y se puede editar) en un control fijado de la barra? */
        cubiertoPorBarra(f) {
            if (!this.fijados || !f || f.neg) return false;
            const fld = this.field(f.key);
            if (fld && this.fijados.includes(f.key)) {
                if (fld.type === 'select') return f.op !== 'IN' && (fld.options || []).some(o => String(o.v) === String(f.value));
                if (fld.type === 'text') return !Array.isArray(f.value);
                return ['BETWEEN', '>=', '<=', '>', '<', '=', 'ILIKE'].includes(f.op);
            }
            return this.periodos.some(p => p.campo === f.key && this.fijados.includes(p.id) && parsePeriodo(f));
        }

        renderMenuFijar() {
            if (!this.fijados) return '';
            let html = '', grupo = null;
            this.itemsFijables().forEach(it => {
                if (it.grupo !== grupo) {
                    grupo = it.grupo;
                    html += `<h6 class="dropdown-header">${escapeHtml(grupo)}</h6>`;
                }
                const icon = it.icon ? `<i class="bi ${escapeHtml(it.icon)} me-1 text-muted"></i>` : '';
                html += `<label class="dropdown-item fm-fijar-item"><input type="checkbox" class="form-check-input me-2" data-fm-fijar="${escapeHtml(it.id)}">${icon}${escapeHtml(it.label)}</label>`;
            });
            return `<div class="dropdown ms-auto me-2 fm-fijar-dd">
                <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" data-bs-auto-close="outside" title="Elegir qué filtros se ven siempre junto al buscador">
                    <i class="bi bi-pin-angle me-1"></i>Barra del buscador
                </button>
                <div class="dropdown-menu dropdown-menu-end fm-fijar-menu">
                    <div class="px-3 pb-1 small text-muted">Se ven siempre junto al embudo, sin abrir esta ventana.</div>
                    ${html}
                    <div class="dropdown-divider"></div>
                    <button type="button" class="dropdown-item small fm-fijar-reset"><i class="bi bi-arrow-counterclockwise me-1"></i>Restablecer</button>
                </div>
            </div>`;
        }

        bindFijar() {
            if (!this.fijados) return;
            this.elModal.addEventListener('click', e => {
                const pin = e.target.closest('[data-fm-pin]');
                if (pin) {
                    // El pin vive dentro del <label>: que no enfoque ni cambie el control.
                    e.preventDefault();
                    this.toggleFijado(pin.dataset.fmPin, !this.esFijado(pin.dataset.fmPin));
                    return;
                }
                if (e.target.closest('.fm-fijar-reset')) {
                    this.fijados = (this.opts.fijables.defecto || [TEXTO]).slice();
                    this.trasCambiarFijados();
                }
            });
            this.elModal.addEventListener('change', e => {
                const chk = e.target.closest('[data-fm-fijar]');
                if (chk) this.toggleFijado(chk.dataset.fmFijar, chk.checked);
            });
            this.syncPins();
        }

        toggleFijado(id, on) {
            if (!this.fijados) return;
            this.fijados = this.fijados.filter(x => x !== id);
            if (on) this.fijados.push(id);
            this.trasCambiarFijados();
        }

        trasCambiarFijados() {
            // Al ocultar la caja de texto no debe quedar una búsqueda libre invisible.
            const textoOculto = !this.esFijado(TEXTO) && this.state.inputText.trim() !== '';
            if (textoOculto) { this.state.inputText = ''; this.elInput.value = ''; }
            this.renderFijos();
            this.renderChips();
            this.syncPins();
            if (textoOculto) this.apply();
            this.guardarFijados();
        }

        syncPins() {
            if (!this.elModal) return;
            this.elModal.querySelectorAll('[data-fm-pin]').forEach(b => {
                const on = this.esFijado(b.dataset.fmPin);
                b.classList.toggle('fm-pin-on', on);
                b.title = on ? 'Quitar de la barra del buscador' : 'Mostrar siempre en la barra del buscador';
                b.innerHTML = `<i class="bi ${on ? 'bi-pin-angle-fill' : 'bi-pin-angle'}"></i>`;
            });
            this.elModal.querySelectorAll('[data-fm-fijar]').forEach(c => { c.checked = this.esFijado(c.dataset.fmFijar); });
        }

        guardarFijados() {
            const fj = this.opts.fijables;
            if (!fj || !fj.modulo) return;
            const payload = { [fj.claveVista || '__filtros_fijados__']: this.fijados.slice() };
            if (typeof window.CMG_guardarVista === 'function') {
                window.CMG_guardarVista(fj.modulo, payload, { reload: false });
                return;
            }
            const fd = new FormData();
            fd.append('modulo', String(fj.modulo).split('/').pop().replace(/-/g, '_'));
            fd.append('vistaPayload', JSON.stringify(payload));
            const url = typeof APP_VISTAS_URL !== 'undefined' ? APP_VISTAS_URL : '/Preferencias/guardarVistaAjax';
            fetch(url, { method: 'POST', body: fd }).catch(err => console.error('Error guardando filtros fijados:', err));
        }

        /** Repinta los controles fijados dentro del grupo, entre el embudo y la caja de texto. */
        renderFijos() {
            if (!this.fijados) return;
            this.elGroup.querySelectorAll('.fm-fijo').forEach(el => el.remove());
            const extra = this.elGroup.querySelector(':scope > .fm-extra');
            // La caja se saca del grupo (no solo se oculta) para que Bootstrap redondee bien
            // el último control visible.
            if (this.esFijado(TEXTO)) {
                if (!this.elBox.isConnected) this.elGroup.insertBefore(this.elBox, extra);
            } else if (this.elBox.isConnected) {
                this.elBox.remove();
            }
            const antesDe = this.elBox.isConnected ? this.elBox : extra;
            this.fijados.filter(id => id !== TEXTO).forEach(id => {
                this.crearFijo(id).forEach(n => this.elGroup.insertBefore(n, antesDe));
            });
        }

        crearFijo(id) {
            const tpl = document.createElement('template');
            const per = this.periodos.find(p => p.id === id);
            const at = lbl => `data-fm-fijo="${escapeHtml(id)}" title="${escapeHtml(lbl)}"`;
            if (per) {
                const label = per.label || 'Año / Mes / Día';
                tpl.innerHTML = this.htmlPeriodo(per,
                    part => `fm-fijo fm-fijo-${part}`,
                    part => `data-fm-part="${part}" ${at(label + ' · ' + { anio: 'año', mes: 'mes', dia: 'día' }[part])}`);
            } else {
                const f = this.field(id);
                if (!f) return [];
                const lbl = f.label;
                if (f.type === 'select') {
                    tpl.innerHTML = `<select class="form-select fm-fijo fm-fijo-select" data-fm-part="v" ${at(lbl)}>`
                        + `<option value="">${escapeHtml(lbl)}</option>`
                        + (f.options || []).map(o => `<option value="${escapeHtml(o.v)}">${escapeHtml(o.l)}</option>`).join('')
                        + '</select>';
                } else if (f.type === 'text') {
                    tpl.innerHTML = `<input type="text" class="form-control fm-fijo fm-fijo-text" data-fm-part="v" placeholder="${escapeHtml(lbl)}" autocomplete="off" ${at(lbl)}>`;
                } else if (f.type === 'date_range') {
                    tpl.innerHTML = `<span class="input-group-text fm-fijo fm-fijo-lbl" ${at(lbl)}><i class="bi ${escapeHtml(f.icon || 'bi-calendar-event')}"></i></span>`
                        + `<input type="date" class="form-control fm-fijo fm-fijo-fecha" data-fm-part="from" ${at(lbl + ' · desde')}>`
                        + `<input type="date" class="form-control fm-fijo fm-fijo-fecha" data-fm-part="to" ${at(lbl + ' · hasta')}>`;
                } else if (f.type === 'number_range') {
                    tpl.innerHTML = `<input type="number" step="0.01" class="form-control fm-fijo fm-fijo-num" data-fm-part="from" placeholder="${escapeHtml(lbl)} mín." ${at(lbl + ' · mínimo')}>`
                        + `<input type="number" step="0.01" class="form-control fm-fijo fm-fijo-num" data-fm-part="to" placeholder="máx." ${at(lbl + ' · máximo')}>`;
                } else {
                    return [];
                }
            }
            const nodes = Array.from(tpl.content.children);
            nodes.forEach(n => this.bindFijo(n, id, per));
            return nodes;
        }

        /**
         * Las tres listas Año / Mes / Día de un periodo (barra y modal).
         * `cls(part)` y `attrs(part)` agregan las clases y atributos de cada lista.
         */
        htmlPeriodo(per, cls, attrs) {
            const act = new Date().getFullYear();
            const anios = Array.isArray(per.anios) && per.anios.length ? per.anios
                : Array.from({ length: 10 }, (_, i) => act - i);
            const sel = (part, vacio, opciones) =>
                `<select class="form-select ${cls(part)}" ${attrs(part)}><option value="">${vacio}</option>${opciones}</select>`;
            return sel('anio', 'Año', anios.map(a => `<option value="${escapeHtml(a)}">${escapeHtml(a)}</option>`).join(''))
                + sel('mes', 'Mes', MESES.map((m, i) => `<option value="${i + 1}">${m}</option>`).join(''))
                + sel('dia', 'Día', Array.from({ length: 31 }, (_, i) => `<option value="${i + 1}">${i + 1}</option>`).join(''));
        }

        bindFijo(el, id, per) {
            if (!el.matches('input, select')) return;
            const hermano = part => Array.from(this.elGroup.querySelectorAll('.fm-fijo'))
                .find(x => x.dataset.fmFijo === id && x.dataset.fmPart === part);
            if (per) {
                el.addEventListener('change', () => {
                    const rango = rangoDesdeListas(hermano('anio')?.value, hermano('mes')?.value, hermano('dia')?.value);
                    if (!rango) { this.quitarFiltro(per.campo); this.syncFijos(); return; }
                    this.aplicarFiltro({ key: per.campo, op: 'BETWEEN', value: rango }, false);
                });
                return;
            }
            const f = this.field(id);
            if (f.type === 'select') {
                el.addEventListener('change', () => {
                    if (el.value) this.aplicarFiltro({ key: id, op: '=', value: el.value }, false);
                    else this.quitarFiltro(id);
                });
            } else if (f.type === 'text') {
                let t;
                const ir = () => {
                    clearTimeout(t);
                    const v = el.value.trim();
                    if (v) this.aplicarFiltro({ key: id, op: 'ILIKE', value: v }, false);
                    else if (this.tieneFiltro(id)) this.quitarFiltro(id);
                    else this.setLoading(false);
                };
                el.addEventListener('input', () => { clearTimeout(t); this.setLoading(true); t = setTimeout(ir, this.opts.debounceMs); });
                el.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); ir(); } });
            } else {
                el.addEventListener('change', () => {
                    const a = (hermano('from')?.value || '').trim();
                    const b = (hermano('to')?.value || '').trim();
                    if (a && b) this.aplicarFiltro({ key: id, op: 'BETWEEN', value: [a, b] }, false);
                    else if (a) this.aplicarFiltro({ key: id, op: '>=', value: a }, false);
                    else if (b) this.aplicarFiltro({ key: id, op: '<=', value: b }, false);
                    else this.quitarFiltro(id);
                });
            }
        }

        /** Pone en los controles fijados el estado actual de los filtros. */
        syncFijos() {
            if (!this.fijados || !this.elGroup) return;
            const cur = key => this.state.filters.find(x => x.key === key && !x.neg) || null;
            this.elGroup.querySelectorAll('.fm-fijo[data-fm-part]').forEach(el => {
                const id = el.dataset.fmFijo, part = el.dataset.fmPart;
                const per = this.periodos.find(p => p.id === id);
                let v = '';
                if (per) {
                    const pp = parsePeriodo(cur(per.campo));
                    v = pp ? String(pp[part] ?? '') : '';
                    if (part === 'anio' && v && !Array.from(el.options).some(o => o.value === v)) el.add(new Option(v, v));
                } else {
                    const f = cur(id);
                    if (f) {
                        if (part === 'v') v = Array.isArray(f.value) ? f.value.join(',') : String(f.value);
                        else if (f.op === 'BETWEEN' && Array.isArray(f.value)) v = part === 'from' ? f.value[0] : f.value[1];
                        else if (f.op === '>=' || f.op === '>') v = part === 'from' ? f.value : '';
                        else if (f.op === '<=' || f.op === '<') v = part === 'to' ? f.value : '';
                        else if (f.op === '=' || f.op === 'ILIKE') v = f.value;
                    }
                    if (el.tagName === 'SELECT' && !Array.from(el.options).some(o => o.value === v)) v = '';
                }
                // No pisar lo que el usuario está escribiendo en un campo de texto.
                if (el.tagName === 'SELECT' || document.activeElement !== el) el.value = v;
                // Periodo «Todo el año» con un año elegido también está activo.
                const activo = per ? !!parsePeriodo(cur(per.campo)) : v !== '';
                el.classList.toggle('fm-fijo-activo', activo);
            });
        }

        /** Valor serializado actual (por si un módulo lo necesita sin leer el hidden). */
        getValue() { return this.serialize(); }
    }

    FiltrosModal.atajosFecha = atajosFecha;
    window.FiltrosModal = FiltrosModal;
})();
