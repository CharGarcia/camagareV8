/**
 * Plantillas PDF → Personalizar factura / proforma / nota de crédito: formulario del diseño y vista previa en vivo.
 * Datos iniciales en window.PF_DATOS (app/views/modulos/plantillas_pdf/personalizar_documento.php).
 */
(function () {
    'use strict';
    const D = window.PF_DATOS;
    const $ = (id) => document.getElementById(id);
    const form = $('pf-form');
    if (!D || !form) return;

    const AVANZADO = [['pf-hoja', 'hoja'], ['pf-letra', 'letra'], ['pf-ocultar-info', 'ocultar_info'],
        ['pf-lado-empresa', 'lado_empresa'], ['pf-ancho-encabezado', 'ancho_encabezado'],
        ['pf-lado-totales', 'lado_totales'], ['pf-ancho-totales', 'ancho_totales']];
    const ordenes = {};        // orden de los cuadros: clave => lista
    let color = '';            // '' = el del modelo
    let columnas = [];
    let guardado = '';         // última configuración guardada, para avisar de cambios
    let guardando = false;
    let espera = null, peticion = null, urlPdf = null;

    const modelo = () => form.querySelector('input[name="modelo"]:checked')?.value || 'clasico';

    // ── Formulario ⇄ configuración ───────────────────────────────
    function cargar(c) {
        form.querySelectorAll('input[name="modelo"]').forEach(r => { r.checked = r.value === c.modelo; });
        color = c.color || '';
        $('pf-fuente').value = c.fuente;
        $('pf-logo-tamano').value = c.logo_tamano;
        $('pf-logo-posicion').value = c.logo_posicion;
        columnas = c.columnas.map(x => ({ ...x }));
        document.querySelectorAll('.pf-dato').forEach(k => { k.checked = !!c.datos[k.dataset.clave]; });
        document.querySelectorAll('.pf-texto').forEach((el, i) => {
            el.querySelector('.pf-t-titulo').value = c.textos[i]?.titulo || '';
            el.querySelector('.pf-t-mensaje').value = c.textos[i]?.mensaje || '';
        });
        $('pf-qr').value = c.qr.contenido;
        $('pf-qr-texto').value = c.qr.texto;
        $('pf-firmas').value = c.firmas;
        // Solo en los documentos con opciones avanzadas (hoja, letra, anchos).
        AVANZADO.forEach(([id, clave]) => { if ($(id)) $(id).value = c[clave] ?? ''; });
        Object.keys(D.cuadros).forEach(k => { ordenes[k] = [...c[k]]; pintarOrden(k); });
        pintarColumnas();
        pintarColor();
    }

    function leer() {
        const datos = {};
        document.querySelectorAll('.pf-dato').forEach(k => { datos[k.dataset.clave] = k.checked; });
        const avanzado = {};
        AVANZADO.forEach(([id, clave]) => { if ($(id)) avanzado[clave] = $(id).value.trim(); });
        return {
            ...avanzado,
            ...ordenes,
            modelo: modelo(),
            color: color,
            fuente: $('pf-fuente').value,
            logo_tamano: $('pf-logo-tamano').value,
            logo_posicion: $('pf-logo-posicion').value,
            columnas: columnas,
            datos: datos,
            textos: Array.from(document.querySelectorAll('.pf-texto'), el => ({
                titulo: el.querySelector('.pf-t-titulo').value.trim(),
                mensaje: el.querySelector('.pf-t-mensaje').value.trim(),
            })).filter(t => t.titulo || t.mensaje),
            qr: { contenido: $('pf-qr').value.trim(), texto: $('pf-qr-texto').value.trim() },
            firmas: $('pf-firmas').value,
        };
    }

    function pintarColor() {
        const vigente = color || D.coloresModelo[modelo()] || '';
        if (vigente) $('pf-color').value = vigente;
        $('pf-sin-color').classList.toggle('active', !color);
        form.querySelectorAll('.pf-mini').forEach(m => {
            if (color) m.style.setProperty('--pf-color', color); else m.style.removeProperty('--pf-color');
        });
    }

    function pintarColumnas() {
        const tb = $('pf-columnas');
        tb.textContent = '';
        columnas.forEach((c, i) => {
            const def = D.columnas[c.clave];
            const tr = document.createElement('tr');
            tr.innerHTML =
                '<td class="text-center"></td>' +
                '<td class="p-0"><input type="text" class="form-control form-control-sm border-0" maxlength="20" style="padding:0 4px;height:24px;font-size:.8rem"></td>' +
                (D.ancho ? '<td class="p-0"></td>' : '') +
                '<td class="text-nowrap"><button type="button" class="btn btn-sm btn-link p-0 me-2" title="Subir"><i class="bi bi-arrow-up"></i></button>' +
                '<button type="button" class="btn btn-sm btn-link p-0" title="Bajar"><i class="bi bi-arrow-down"></i></button></td>';
            const celda = tr.cells[0];
            if (def.fija) {
                celda.innerHTML = '<i class="bi bi-lock text-muted" title="Obligatoria"></i>';
            } else {
                const chk = document.createElement('input');
                chk.type = 'checkbox';
                chk.className = 'form-check-input';
                chk.checked = c.visible;
                chk.title = 'Mostrar la columna';
                chk.setAttribute('aria-label', 'Mostrar ' + def.titulo);
                chk.addEventListener('input', () => { c.visible = chk.checked; });
                celda.appendChild(chk);
            }
            const inp = tr.querySelector('input[type="text"]');
            inp.value = c.titulo;
            inp.placeholder = def.titulo;
            inp.setAttribute('aria-label', 'Título de la columna ' + def.titulo);
            inp.addEventListener('input', () => { c.titulo = inp.value.trim() || def.titulo; });
            if (D.ancho && c.clave === 'desc') {
                tr.cells[2].innerHTML = '<span class="small text-muted px-1">lo que sobra</span>';
            } else if (D.ancho) {
                const mm = document.createElement('input');
                mm.type = 'number';
                mm.min = D.ancho.min; mm.max = D.ancho.max; mm.step = 1;
                mm.className = 'form-control form-control-sm border-0';
                mm.style.cssText = 'padding:0 4px;height:24px;font-size:.8rem';
                mm.placeholder = 'Auto';
                mm.value = c.ancho || '';
                mm.setAttribute('aria-label', 'Ancho en milímetros de la columna ' + def.titulo);
                mm.addEventListener('input', () => { c.ancho = Number(mm.value) || 0; });
                tr.cells[2].appendChild(mm);
            }
            const [subir, bajar] = tr.querySelectorAll('button');
            subir.disabled = i === 0;
            bajar.disabled = i === columnas.length - 1;
            subir.addEventListener('click', () => mover(i, -1));
            bajar.addEventListener('click', () => mover(i, 1));
            tb.appendChild(tr);
        });
    }

    /** Lista de cuadros con flechas para cambiarlos de orden. */
    function pintarOrden(clave) {
        const ul = form.querySelector('.pf-orden[data-clave="' + clave + '"]');
        const lista = ordenes[clave];
        ul.textContent = '';
        lista.forEach((k, i) => {
            const li = document.createElement('li');
            li.className = 'list-group-item d-flex align-items-center py-1 px-2 small';
            const nombre = document.createElement('span');
            nombre.className = 'me-auto';
            nombre.textContent = D.cuadros[clave][k];
            li.appendChild(nombre);
            [[-1, 'up', 'Subir', i === 0], [1, 'down', 'Bajar', i === lista.length - 1]].forEach(([paso, icono, titulo, tope]) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'btn btn-sm btn-link p-0 ms-2';
                b.title = titulo;
                b.setAttribute('aria-label', titulo + ' ' + nombre.textContent);
                b.innerHTML = '<i class="bi bi-arrow-' + icono + '"></i>';
                b.disabled = tope;
                b.addEventListener('click', () => {
                    lista.splice(i, 1);
                    lista.splice(i + paso, 0, k);
                    pintarOrden(clave);
                    cambio();
                });
                li.appendChild(b);
            });
            ul.appendChild(li);
        });
    }

    function mover(i, paso) {
        const [c] = columnas.splice(i, 1);
        columnas.splice(i + paso, 0, c);
        pintarColumnas();
        cambio();
    }

    // ── Vista previa ─────────────────────────────────────────────
    function pendiente() {
        return JSON.stringify(leer()) !== guardado;
    }
    function cambio() {
        $('pf-pendiente').classList.toggle('d-none', !pendiente());
        clearTimeout(espera);
        espera = setTimeout(previsualizar, 500);
    }

    function enviar(accion, datos, opciones) {
        const fd = new FormData();
        fd.append('tipo', D.tipo);
        Object.entries(datos).forEach(([k, v]) => fd.append(k, v));
        return fetch(D.ruta + '/' + accion, Object.assign({
            method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' },
        }, opciones || {}));
    }

    async function previsualizar() {
        if (peticion) peticion.abort();
        const esta = peticion = new AbortController();
        $('pf-cargando').classList.remove('d-none');
        try {
            const r = await enviar('vista-previa-documento-ajax', {
                configuracion: JSON.stringify(leer()), larga: $('pf-ejemplo').value === '1' ? '1' : '',
                contado: $('pf-ejemplo').value === 'contado' ? '1' : '',
            }, { signal: esta.signal, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Permitir-Repetido': '1' } });
            if (!(r.headers.get('Content-Type') || '').includes('application/pdf')) {
                const j = await r.json().catch(() => ({}));
                throw new Error(j.mensaje || j.error || 'No se pudo generar la vista previa.');
            }
            const blob = await r.blob();
            if (esta !== peticion) return;
            const anterior = urlPdf;
            urlPdf = URL.createObjectURL(blob);
            $('pf-visor').src = urlPdf + '#toolbar=0&navpanes=0&view=FitH';
            $('pf-abrir').href = urlPdf;
            if (anterior) setTimeout(() => URL.revokeObjectURL(anterior), 60000);
            $('pf-error').classList.add('d-none');
        } catch (err) {
            if (err.name === 'AbortError' || esta !== peticion) return;
            $('pf-error').textContent = err.message;
            $('pf-error').classList.remove('d-none');
        } finally {
            if (esta === peticion) $('pf-cargando').classList.add('d-none');
        }
    }

    // ── Guardar y restablecer ────────────────────────────────────
    const aviso = (texto, icono) => window.Swal
        ? Swal.fire(icono === 'success'
            ? { toast: true, position: 'top-end', icon: icono, title: texto, showConfirmButton: false, timer: 2500 }
            : { icon: icono, text: texto })
        : alert(texto);

    async function escribir(accion, datos, repintar) {
        if (guardando) return;
        guardando = true;
        const botones = [$('pf-guardar'), $('pf-restablecer')].filter(Boolean);
        botones.forEach(b => { b.disabled = true; });
        try {
            const enviado = JSON.stringify(leer());
            const j = await (await enviar(accion, datos)).json();
            if (!j.ok) throw new Error(j.mensaje || j.error || 'No se pudo guardar.');
            if (repintar) {
                cargar(j.config);
                guardado = JSON.stringify(leer());
                cambio();
            } else {
                // Si siguió editando mientras se guardaba, esos cambios quedan pendientes.
                guardado = enviado;
                $('pf-pendiente').classList.toggle('d-none', !pendiente());
            }
            aviso(j.mensaje, 'success');
        } catch (err) {
            aviso(err.message, 'error');
        } finally {
            guardando = false;
            botones.forEach(b => { b.disabled = false; });
        }
    }

    $('pf-guardar')?.addEventListener('click', () =>
        escribir('guardar-personalizacion-ajax', { configuracion: JSON.stringify(leer()) }, false));

    $('pf-restablecer')?.addEventListener('click', async () => {
        const texto = 'El diseño de ' + D.articulo + ' volverá al estándar y se perderá lo personalizado.';
        const si = window.Swal
            ? (await Swal.fire({ icon: 'question', title: '¿Restablecer?', text: texto, showCancelButton: true, confirmButtonText: 'Restablecer', cancelButtonText: 'Cancelar' })).isConfirmed
            : confirm(texto);
        if (si) escribir('restablecer-personalizacion-ajax', {}, true);
    });

    // ── Eventos ──────────────────────────────────────────────────
    form.addEventListener('submit', ev => ev.preventDefault());
    form.addEventListener('input', ev => {
        if (ev.target.id === 'pf-color') color = ev.target.value;
        if (ev.target.id === 'pf-color' || ev.target.name === 'modelo') pintarColor();
        cambio();
    });
    document.querySelectorAll('.pf-color').forEach(b => b.addEventListener('click', () => {
        color = b.dataset.color; pintarColor(); cambio();
    }));
    $('pf-sin-color').addEventListener('click', () => { color = ''; pintarColor(); cambio(); });
    $('pf-ejemplo').addEventListener('change', previsualizar);
    window.addEventListener('beforeunload', ev => { if (pendiente()) ev.preventDefault(); });

    cargar(D.config);
    guardado = JSON.stringify(leer());
    previsualizar();
})();
