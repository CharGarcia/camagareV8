/* ════════════════════════════════════════════════════════════════════════════
   PERSONALIZAR REPORTE — ventana común de los reportes del catálogo
   App\Helpers\ColumnasReporte. La abre el botón «Personalizar» del encabezado de
   filtros con window.CMG_personalizarReporte().

   Dos ámbitos: «Solo para mí» (todo usuario; solo puede ocultar más de lo que dejó la
   empresa: lo que ella ocultó sale con candado) y «Toda la empresa» (niveles 2 y 3).

   Al guardar o restablecer emite en document el evento `reportePersonalizado`
   ({ detail: { modulo, vistas } }, con `vistas` = lo que rige para el usuario ya guardado,
   igual que lo entrega getPersonalizacionReporteAjax?ambito=usuario): el reporte lo
   escucha y se vuelve a dibujar.

   Filtros: cada filtro del formulario va en un contenedor con data-filtro="clave"
   (ColumnasReporte::filtro()). Uno oculto (data-filtro-oculto) se esconde y sus controles
   vuelven a su valor inicial: deja de filtrar (el servidor además lo fuerza).
   Manual: docs/manual/guias/personalizar-reportes.md
════════════════════════════════════════════════════════════════════════════ */
(function () {
    if (window.__CMG_personalizarReporte) return;
    window.__CMG_personalizarReporte = true;

    let vistas = [];        // estado en edición: [{vista, titulo, auto, orientacion, columnas:[…]}]
    let filtros = [];       // [{clave, titulo, fija, visible, bloqueado}]
    let ambito = 'usuario';
    let guardando = false;

    const el   = id => document.getElementById(id);
    const esc  = t => String(t == null ? '' : t).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const base = () => (window.BASE_URL || '').replace(/\/$/, '');
    const url  = accion => base() + '/' + el('modalPersonalizarReporte').dataset.ruta + '/' + accion;
    const aviso = (titulo, texto, icono) => window.Swal ? Swal.fire(titulo, texto, icono) : alert(titulo + (texto ? '\n' + texto : ''));
    const CANDADO_EMPRESA = '<i class="bi bi-building-lock text-secondary" title="La empresa lo ocultó"></i>';

    // ─── Filtros del formulario del reporte ────────────────────────────────

    /**
     * Devuelve los controles de un filtro a su valor inicial (select → opción `selected`;
     * texto, fecha e input hidden simple → vacío; checkbox → su estado inicial). Los
     * deshabilitados y los chips (hidden `nombre[]`) no se tocan. true si alguno cambió.
     */
    function neutralizarFiltro(cont) {
        let cambio = false;
        cont.querySelectorAll('select, input, textarea').forEach(c => {
            if (c.disabled) return;
            if (c.tagName === 'SELECT') {
                const opt = Array.from(c.options).find(o => o.defaultSelected) || c.options[0];
                if (opt && c.value !== opt.value) { c.value = opt.value; cambio = true; }
            } else if (c.type === 'checkbox' || c.type === 'radio') {
                if (c.checked !== c.defaultChecked) { c.checked = c.defaultChecked; cambio = true; }
            } else if (c.type !== 'button' && c.type !== 'submit' && !(c.type === 'hidden' && c.name.endsWith('[]'))) {
                // Texto, fecha y el `hidden` donde un buscador guarda el id elegido. Los chips
                // (hidden `nombre[]`) no se tocan: el servidor ya fuerza el valor del filtro oculto.
                if (c.value !== '') { c.value = ''; cambio = true; }
            }
        });
        return cambio;
    }

    /** Claves de los filtros ocultos que tiene hoy el formulario. */
    function filtrosOcultosEnPagina() {
        return Array.from(document.querySelectorAll('[data-filtro-oculto]')).map(c => c.dataset.filtro).sort().join(',');
    }

    // Al cargar la página: los filtros ocultos por el servidor quedan en su valor inicial
    // (aunque un favorito o el navegador les haya puesto otro).
    function neutralizarAlCargar() {
        document.querySelectorAll('[data-filtro-oculto]').forEach(neutralizarFiltro);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', () => setTimeout(neutralizarAlCargar, 0));
    else setTimeout(neutralizarAlCargar, 0);

    // ─── Ventana ───────────────────────────────────────────────────────────

    function vistaActual() {
        return vistas.find(v => v.vista === el('pr-vista').value) || null;
    }

    function pintarAmbito() {
        const deEmpresa = ambito === 'empresa';
        el('pr-aviso-ambito').innerHTML = deEmpresa
            ? '<i class="bi bi-building me-1"></i>Lo que configures aquí aplica a <strong>todos los usuarios de esta empresa</strong>. Cada usuario puede ocultar más para sí mismo, pero no mostrar lo que la empresa oculte.'
            : '<i class="bi bi-person me-1"></i>Lo que configures aquí aplica <strong>solo para ti</strong>. Lo que la empresa ocultó no se puede mostrar.';
        el('pr-aviso-ambito').className = 'alert py-2 px-3 small mb-2 ' + (deEmpresa ? 'alert-warning' : 'alert-info');
        el('pr-btn-restablecer').title = deEmpresa
            ? 'Volver todas las vistas y filtros de este reporte a lo original, para toda la empresa'
            : 'Borrar tu personalización y volver a lo que definió la empresa';
    }

    function pintarVista() {
        const v = vistaActual();
        const tbody = el('pr-columnas');
        if (!v) { tbody.innerHTML = ''; return; }

        const sel = el('pr-orientacion');
        const auto = 'Automática (' + (v.auto_txt || (v.auto === 'P' ? 'vertical' : 'horizontal')) + ')';
        sel.options[0].textContent = auto;
        sel.value = v.orientacion;

        // Medios de la vista: [Pantalla y Excel, PDF] o [Pantalla, Excel, PDF] (o solo los que
        // la vista declara, p. ej. [Excel]). Sin PDF no hay orientación que elegir.
        const medios = v.medios || [];
        if (sel.parentElement) sel.parentElement.hidden = !medios.some(m => m.clave === 'pdf');
        el('pr-cabecera').innerHTML = '<th>Columna</th>' + medios.map(m =>
            `<th class="text-center" style="width:${m.titulo.length > 8 ? 120 : 72}px;">${esc(m.titulo)}</th>`).join('');

        tbody.innerHTML = v.columnas.map((c, i) => {
            const check = (campo) => {
                if ((c.no || []).includes(campo)) return '<span class="text-muted" title="Esta columna no existe aquí">—</span>';
                if (c.fija) return '<i class="bi bi-lock-fill text-muted" title="Siempre se muestra"></i>';
                if ((c.bloqueo || []).includes(campo)) return CANDADO_EMPRESA;
                return `<input type="checkbox" class="form-check-input pr-check" data-i="${i}" data-campo="${campo}" ${c[campo] ? 'checked' : ''}>`;
            };
            return `<tr>
                <td>${esc(c.titulo)}</td>
                ${medios.map(m => `<td class="text-center">${check(m.clave)}</td>`).join('')}
            </tr>`;
        }).join('');
    }

    function pintarFiltros() {
        const tbody = el('pr-filtros');
        if (!tbody) return;
        tbody.innerHTML = filtros.length ? filtros.map((f, i) => {
            const celda = f.fija ? '<i class="bi bi-lock-fill text-muted" title="Siempre se muestra"></i>'
                : (f.bloqueado ? CANDADO_EMPRESA
                    : `<input type="checkbox" class="form-check-input pr-filtro" data-i="${i}" ${f.visible ? 'checked' : ''}>`);
            return `<tr><td>${esc(f.titulo)}</td><td class="text-center">${celda}</td></tr>`;
        }).join('') : '<tr><td colspan="2" class="text-center text-muted py-2">Este reporte no tiene filtros configurables.</td></tr>';
    }

    function pedir(ambitoPedido) {
        return fetch(url('getPersonalizacionReporteAjax') + '?ambito=' + encodeURIComponent(ambitoPedido),
            { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(r => r.json())
            .then(res => {
                if (!res.ok) throw new Error(res.error || 'No se pudo cargar la personalización.');
                return res;
            });
    }

    function cargar() {
        el('pr-columnas').innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">Cargando…</td></tr>';
        pintarAmbito();
        const previa = el('pr-vista').value;
        return pedir(ambito)
            .then(res => {
                vistas  = res.data || [];
                filtros = res.filtros || [];
                el('pr-vista').innerHTML = vistas.map(v =>
                    `<option value="${esc(v.vista)}">${esc(v.titulo)}${v.personalizada ? ' •' : ''}</option>`).join('');
                // Abre en la vista que estaba elegida o en la que el reporte tiene en pantalla.
                const actual = previa || (typeof window.CMG_vistaReporteActual === 'function' ? window.CMG_vistaReporteActual() : '');
                if (actual && vistas.some(v => v.vista === actual)) el('pr-vista').value = actual;
                pintarVista();
                pintarFiltros();
            });
    }

    function cargarConError() {
        cargar().catch(err => {
            el('pr-columnas').innerHTML = `<tr><td colspan="4" class="text-center text-danger py-3">${esc(err.message)}</td></tr>`;
        });
    }

    window.CMG_personalizarReporte = function () {
        const modalEl = el('modalPersonalizarReporte');
        if (!modalEl) return;
        // Siempre abre en «Solo para mí».
        ambito = 'usuario';
        const rU = el('pr-ambito-usuario');
        if (rU) rU.checked = true;
        el('pr-vista').innerHTML = '';
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
        cargarConError();
    };

    function enviar(cuerpo, mensaje) {
        if (guardando) return;
        guardando = true;
        const btnG = el('pr-btn-guardar'), btnR = el('pr-btn-restablecer');
        btnG.disabled = btnR.disabled = true;

        fetch(url('guardarPersonalizacionReporteAjax'), {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
            body: new URLSearchParams(Object.assign({ ambito }, cuerpo)).toString(),
        })
            .then(r => r.json())
            .then(res => {
                if (!res.ok) throw new Error(res.error || 'No se pudo guardar.');
                const modalEl = el('modalPersonalizarReporte');
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                // El reporte recibe lo que rige para este usuario tal como quedó guardado
                // (también tras restablecer o guardar para la empresa); si no se pudo releer,
                // igual se le avisa para que se actualice.
                const avisar = (data) => document.dispatchEvent(new CustomEvent('reportePersonalizado',
                    { detail: { modulo: modalEl.dataset.ruta, vistas: data } }));
                pedir('usuario')
                    .then(r => {
                        // Si cambió qué filtros se ven, se recarga la página: el servidor la
                        // vuelve a dibujar con los filtros ocultos ya en su valor inicial (sin
                        // chips ni ids escondidos de lo elegido antes).
                        // Solo cuentan los filtros que esta pantalla dibujó (p. ej. Establecimientos solo existe en la matriz).
                        const enPagina = new Set(Array.from(document.querySelectorAll('[data-filtro]')).map(c => c.dataset.filtro));
                        const ocultos = (r.filtros || []).filter(f => !f.visible && enPagina.has(f.clave)).map(f => f.clave).sort().join(',');
                        if (document.querySelector('[data-filtro]') && ocultos !== filtrosOcultosEnPagina()) {
                            setTimeout(() => location.reload(), 600);
                            return;
                        }
                        avisar(r.data || []);
                    })
                    .catch(() => avisar(null));
                if (window.Swal) {
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: mensaje, showConfirmButton: false, timer: 2500 });
                }
            })
            .catch(err => aviso('No se guardó', err.message, 'error'))
            .finally(() => {
                guardando = false;
                btnG.disabled = btnR.disabled = false;
            });
    }

    document.addEventListener('change', function (e) {
        const t = e.target;
        if (t.name === 'pr-ambito') { ambito = t.value; cargarConError(); return; }
        if (t.id === 'pr-vista') { pintarVista(); return; }
        if (t.classList && t.classList.contains('pr-filtro')) { filtros[+t.dataset.i].visible = t.checked; return; }
        const v = vistaActual();
        if (!v) return;
        if (t.id === 'pr-orientacion') { v.orientacion = t.value; return; }
        if (t.classList && t.classList.contains('pr-check')) {
            v.columnas[+t.dataset.i][t.dataset.campo] = t.checked;
        }
    });

    document.addEventListener('click', function (e) {
        if (e.target.closest('#pr-btn-guardar')) {
            const datos = {};
            vistas.forEach(v => {
                datos[v.vista] = {
                    ocultas:       v.columnas.filter(c => !c.fija && !c.pantalla).map(c => c.clave),
                    ocultas_excel: v.columnas.filter(c => !c.fija && !c.excel).map(c => c.clave),
                    ocultas_pdf:   v.columnas.filter(c => !c.fija && !c.pdf).map(c => c.clave),
                    orientacion:   v.orientacion,
                };
            });
            const cuerpo = { vistas: JSON.stringify(datos) };
            if (el('pr-filtros')) cuerpo.filtros = JSON.stringify(filtros.filter(f => !f.fija && !f.visible).map(f => f.clave));
            enviar(cuerpo, ambito === 'empresa' ? 'Reporte personalizado para la empresa' : 'Reporte personalizado para ti');
            return;
        }
        if (e.target.closest('#pr-btn-restablecer')) {
            const deEmpresa = ambito === 'empresa';
            const seguir = () => enviar({ restablecer: '1' }, 'Reporte restablecido');
            const texto = deEmpresa
                ? 'Todas sus vistas y filtros vuelven a lo original, para toda la empresa.'
                : 'Se borra tu personalización y vuelves a ver el reporte como lo definió la empresa.';
            if (!window.Swal) { if (confirm(texto)) seguir(); return; }
            Swal.fire({
                title: deEmpresa ? '¿Restablecer el reporte para la empresa?' : '¿Restablecer tu personalización?',
                text: texto,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sí, restablecer',
                cancelButtonText: 'Cancelar',
            }).then(r => { if (r.isConfirmed) seguir(); });
        }
    });
})();
