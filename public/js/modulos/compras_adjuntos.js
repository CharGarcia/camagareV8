/**
 * Compras — pestaña «Documento»: foto o PDF del documento físico.
 *
 * Una compra registrada a mano no trae XML ni RIDE del SRI; aquí se adjunta la
 * foto o el escaneo del documento para tenerlo de respaldo. Solo se muestra en
 * compras SIN XML (las electrónicas ya tienen su comprobante).
 *
 * - Compra guardada: cada archivo se sube al elegirlo (un archivo por petición,
 *   para no chocar con el límite de POST del servidor).
 * - Compra nueva: los archivos quedan «pendientes» y compras.js los sube con
 *   mcAdjSubirPendientes(id) apenas se guarda la compra.
 * - Las fotos grandes se reducen en el navegador antes de subir (máx. 2000 px).
 *
 * Servidor: ComprasController::getAdjuntosAjax / subirAdjuntoAjax /
 * eliminarAdjuntoAjax / verAdjunto  →  CompraAdjuntoService.
 * Enganches en compras.js: CMG_resetModal → mcAdjReset, CMG_poblarModal →
 * mcAdjAlPoblar, CMG_guardar → mcAdjSubirPendientes.
 */
(function () {
    'use strict';

    const MAX_BYTES    = 10 * 1024 * 1024;
    const MAX_ARCHIVOS = 10;
    const EXT_OK       = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    let idCompra   = null;
    let adjuntos   = [];
    let pendientes = [];      // File[] de una compra aún no guardada
    let subiendo   = false;
    let cargaToken = 0;
    let cargado    = false;   // la lista de la compra abierta ya llegó del servidor
    let huboPendientes = false; // la compra recién creada ya traía archivos elegidos

    const $ = id => document.getElementById(id);
    const url = accion => `${window.CMG_urlBase}/${accion}`;
    const perm = () => window.CMG_perm || {};
    const puedeSubir = () => !!(perm().crear || perm().actualizar);

    function esc(t) {
        return String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    function tamanoLegible(b) {
        b = Number(b) || 0;
        if (b >= 1048576) return (b / 1048576).toFixed(1).replace('.', ',') + ' MB';
        return Math.max(1, Math.round(b / 1024)) + ' KB';
    }

    /** 'YYYY-MM-DD HH:MM:SS…' → 'DD-MM-YYYY HH:MM:SS' (formato estándar del sistema). */
    function fecha(f) {
        const m = String(f || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/);
        return m ? `${m[3]}-${m[2]}-${m[1]} ${m[4]}:${m[5]}:${m[6]}` : '';
    }

    function aviso(icon, title, text) {
        if (typeof Swal !== 'undefined') Swal.fire({ icon, title, text });
        else alert(title + (text ? '\n' + text : ''));
    }

    async function leerJson(res) {
        try { return await res.json(); } catch (e) { return { ok: false, mensaje: 'Respuesta inválida del servidor.' }; }
    }

    // ── Pintado ────────────────────────────────────────────────────────────────

    function pintar() {
        const lista = $('mc-adj-lista');
        if (!lista) return;

        const total = adjuntos.length + pendientes.length;
        const badge = $('mc-adj-badge');
        if (badge) {
            // Opcional pero sugerido: una compra guardada sin documento muestra «!» en amarillo.
            const sugerir = total === 0 && !!idCompra && cargado;
            badge.textContent = sugerir ? '!' : String(total);
            badge.title = sugerir ? 'Sin foto ni PDF del documento (opcional, recomendado)' : '';
            badge.className = 'badge bg-opacity-10 border border-opacity-25 ms-1 ' +
                (sugerir ? 'bg-warning text-warning border-warning' : 'bg-primary text-primary border-primary');
            badge.classList.toggle('d-none', total === 0 && !sugerir);
        }
        $('mc-adj-vacio')?.classList.toggle('d-none', total > 0);
        $('mc-adj-aviso-nueva')?.classList.toggle('d-none', !(idCompra === null && pendientes.length > 0));

        const acciones = $('mc-adj-acciones');
        if (acciones) acciones.classList.toggle('d-none', !puedeSubir());

        let html = '';
        adjuntos.forEach(a => {
            const esPdf = a.tipo_mime === 'application/pdf';
            const src   = url('verAdjunto') + '?id=' + encodeURIComponent(a.id);
            const vista = esPdf
                ? `<div class="d-flex align-items-center justify-content-center bg-light" style="height:140px;"><i class="bi bi-file-earmark-pdf text-danger" style="font-size:3rem;"></i></div>`
                : `<div class="bg-light text-center" style="height:140px;overflow:hidden;"><img src="${src}" alt="${esc(a.nombre_original)}" loading="lazy" style="max-width:100%;max-height:140px;object-fit:contain;"></div>`;
            const btnEliminar = perm().actualizar
                ? `<button type="button" class="btn btn-sm btn-outline-danger px-2 py-0" title="Eliminar archivo" onclick="event.stopPropagation(); mcAdjEliminar(${Number(a.id)})"><i class="bi bi-trash"></i></button>`
                : '';
            html += `
              <div class="col-6 col-md-4 col-lg-3">
                <div class="card h-100 shadow-sm" role="button" title="Ver documento" onclick="mcAdjVer(${Number(a.id)})">
                  ${vista}
                  <div class="card-body p-2">
                    <div class="small fw-semibold text-truncate" title="${esc(a.nombre_original)}">${esc(a.nombre_original)}</div>
                    <div class="text-muted" style="font-size:.72rem;">${tamanoLegible(a.tamano)} · ${esc(fecha(a.created_at))}</div>
                    <div class="text-muted text-truncate" style="font-size:.72rem;">${esc(a.subido_por || '')}</div>
                  </div>
                  <div class="card-footer bg-white p-1 d-flex justify-content-between">
                    ${btnEliminar}
                    <a class="btn btn-sm btn-outline-secondary px-2 py-0 ms-auto" title="Descargar" href="${src}&descargar=1" onclick="event.stopPropagation()"><i class="bi bi-download"></i></a>
                  </div>
                </div>
              </div>`;
        });

        pendientes.forEach((f, i) => {
            const esPdf = /\.pdf$/i.test(f.name) || f.type === 'application/pdf';
            html += `
              <div class="col-6 col-md-4 col-lg-3">
                <div class="card h-100 border-warning border-opacity-50">
                  <div class="d-flex align-items-center justify-content-center bg-light" style="height:140px;">
                    <i class="bi ${esPdf ? 'bi-file-earmark-pdf text-danger' : 'bi-image text-secondary'}" style="font-size:3rem;"></i>
                  </div>
                  <div class="card-body p-2">
                    <div class="small fw-semibold text-truncate" title="${esc(f.name)}">${esc(f.name)}</div>
                    <div class="text-muted" style="font-size:.72rem;">${tamanoLegible(f.size)} · <span class="text-warning">pendiente de guardar</span></div>
                  </div>
                  <div class="card-footer bg-white p-1">
                    <button type="button" class="btn btn-sm btn-outline-danger px-2 py-0" title="Quitar" onclick="mcAdjQuitarPendiente(${i})"><i class="bi bi-x-lg"></i></button>
                  </div>
                </div>
              </div>`;
        });

        lista.innerHTML = html;
    }

    function mostrarPestana(visible) {
        const li = $('tab-adjuntos-li');
        if (!li) return;
        li.classList.toggle('d-none', !visible);
        // Si quedó activa y ahora se oculta, volver a la primera pestaña.
        if (!visible && $('tab-adjuntos-tab')?.classList.contains('active')) {
            const t = $('tab_compra');
            if (t && window.bootstrap) bootstrap.Tab.getOrCreateInstance(t).show();
        }
    }

    function setSubiendo(v) {
        subiendo = v;
        $('mc-adj-subiendo')?.classList.toggle('d-none', !v);
        ['mc-adj-btn-subir', 'mc-adj-btn-camara'].forEach(id => { const b = $(id); if (b) b.disabled = v; });
    }

    // ── Carga ──────────────────────────────────────────────────────────────────

    async function cargar() {
        if (!idCompra) { adjuntos = []; pintar(); return; }
        const token = ++cargaToken;
        try {
            const res  = await fetch(url('getAdjuntosAjax') + '?id_compra=' + encodeURIComponent(idCompra), { cache: 'no-store' });
            const json = await leerJson(res);
            if (token !== cargaToken) return;
            adjuntos = json.ok ? (json.adjuntos || []) : [];
            cargado  = !!json.ok;
        } catch (e) {
            if (token !== cargaToken) return;
            adjuntos = [];
        }
        pintar();
    }

    // ── Preparar archivos (validar y reducir fotos) ───────────────────────────

    /** Reduce una foto grande a JPEG de máx. 2000 px. Si algo falla, devuelve el original. */
    function reducirImagen(file) {
        if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size <= 1.5 * 1024 * 1024) {
            return Promise.resolve(file);
        }
        return new Promise(resolve => {
            const img = new Image();
            const objUrl = URL.createObjectURL(file);
            img.onload = () => {
                try {
                    const max   = 2000;
                    const escala = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
                    const w = Math.round(img.naturalWidth * escala);
                    const h = Math.round(img.naturalHeight * escala);
                    const canvas = document.createElement('canvas');
                    canvas.width = w; canvas.height = h;
                    const ctx = canvas.getContext('2d');
                    ctx.fillStyle = '#fff';
                    ctx.fillRect(0, 0, w, h);
                    ctx.drawImage(img, 0, 0, w, h);
                    canvas.toBlob(blob => {
                        URL.revokeObjectURL(objUrl);
                        if (!blob || blob.size >= file.size) { resolve(file); return; }
                        const nombre = file.name.replace(/\.(png|webp|jpe?g)$/i, '') + '.jpg';
                        resolve(new File([blob], nombre, { type: 'image/jpeg' }));
                    }, 'image/jpeg', 0.85);
                } catch (e) {
                    URL.revokeObjectURL(objUrl);
                    resolve(file);
                }
            };
            img.onerror = () => { URL.revokeObjectURL(objUrl); resolve(file); };
            img.src = objUrl;
        });
    }

    /** Valida extensión/tamaño/cantidad y reduce fotos. Devuelve los archivos aceptados. */
    async function preparar(files) {
        const errores = [];
        const listos  = [];
        let total = adjuntos.length + pendientes.length;

        for (const f0 of files) {
            const ext = (f0.name.split('.').pop() || '').toLowerCase();
            if (!EXT_OK.includes(ext) && !/^image\/(jpeg|png|webp)$/.test(f0.type) && f0.type !== 'application/pdf') {
                errores.push(`«${f0.name}»: solo se aceptan fotos (JPG, PNG, WEBP) o PDF.`);
                continue;
            }
            if (total >= MAX_ARCHIVOS) {
                errores.push(`Una compra admite hasta ${MAX_ARCHIVOS} archivos.`);
                break;
            }
            const f = await reducirImagen(f0);
            if (f.size > MAX_BYTES) {
                errores.push(`«${f0.name}» supera el máximo de 10 MB.`);
                continue;
            }
            listos.push(f);
            total++;
        }

        if (errores.length) aviso('warning', 'Algunos archivos no se agregaron', errores.join('\n'));
        return listos;
    }

    // ── Subida ─────────────────────────────────────────────────────────────────

    /** Sube los archivos uno por uno a la compra. Devuelve los mensajes de error. */
    async function subirArchivos(id, files) {
        const errores = [];
        for (const f of files) {
            const fd = new FormData();
            fd.append('id_compra', String(id));
            fd.append('archivos[]', f, f.name);
            try {
                const res  = await fetch(url('subirAdjuntoAjax'), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
                const json = await leerJson(res);
                if (!json.ok) {
                    errores.push(`«${f.name}»: ${json.mensaje || json.error || 'no se pudo subir.'}`);
                } else if (Number(id) === Number(idCompra)) {
                    adjuntos = json.adjuntos || adjuntos;
                }
            } catch (e) {
                errores.push(`«${f.name}»: error de conexión.`);
            }
        }
        return errores;
    }

    async function alElegir(input) {
        const files = Array.from(input.files || []);
        input.value = '';
        if (!files.length || subiendo) return;

        setSubiendo(true);
        try {
            const listos = await preparar(files);
            if (!listos.length) return;

            if (!idCompra) {
                pendientes = pendientes.concat(listos);
                pintar();
                return;
            }
            const errores = await subirArchivos(idCompra, listos);
            pintar();
            if (errores.length) aviso('error', 'No se pudieron subir algunos archivos', errores.join('\n'));
            else if (typeof Swal !== 'undefined') Swal.fire({ icon: 'success', title: listos.length === 1 ? 'Archivo adjuntado' : 'Archivos adjuntados', timer: 1200, showConfirmButton: false });
        } finally {
            setSubiendo(false);
        }
    }

    // ── API para compras.js ────────────────────────────────────────────────────

    window.mcAdjReset = function () {
        cargaToken++;
        idCompra   = null;
        adjuntos   = [];
        pendientes = [];
        cargado    = false;
        huboPendientes = false;
        mostrarPestana(true);
        pintar();
    };

    window.mcAdjAlPoblar = function (d, tieneXml) {
        const nuevoId = Number(d && d.id) || null;
        // Los pendientes de una compra nueva se suben en mcAdjSubirPendientes; aquí se descartan.
        pendientes = [];
        idCompra   = nuevoId;
        cargado    = false;
        mostrarPestana(!tieneXml);
        if (tieneXml || !nuevoId) { adjuntos = []; pintar(); return; }
        cargar();
    };

    /** Llamado por CMG_guardar tras crear la compra: sube los archivos elegidos antes de guardar. */
    window.mcAdjSubirPendientes = async function (id) {
        huboPendientes = pendientes.length > 0;
        if (!pendientes.length || !id) return;
        const files = pendientes.slice();
        pendientes = [];
        setSubiendo(true);
        try {
            const errores = await subirArchivos(id, files);
            if (errores.length) {
                aviso('warning', 'La compra se guardó, pero algunos archivos no se adjuntaron',
                    errores.join('\n') + '\nPuede volver a subirlos desde la pestaña «Documento».');
            }
        } finally {
            setSubiendo(false);
        }
    };

    /**
     * Opcional pero sugerido: al CREAR una compra manual (sin XML) sin haber elegido
     * archivos, ofrece adjuntar la foto o el PDF. «Ahora no» no bloquea nada.
     */
    window.mcAdjSugerirTrasCrear = function (mensaje) {
        const visible = !$('tab-adjuntos-li')?.classList.contains('d-none');
        if (huboPendientes || !visible || !idCompra || !puedeSubir() || typeof Swal === 'undefined') {
            huboPendientes = false;
            return;
        }
        Swal.fire({
            icon: 'success',
            title: mensaje || 'Compra registrada',
            html: '<div class="small">¿Desea adjuntar la <strong>foto</strong> o el <strong>PDF</strong> del documento físico?<br>' +
                  '<span class="text-muted">Es opcional, pero recomendado para tener el respaldo en el sistema.</span></div>',
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-paperclip me-1"></i>Adjuntar ahora',
            cancelButtonText: 'Ahora no',
            reverseButtons: true
        }).then(r => {
            if (!r.isConfirmed) return;
            const t = $('tab-adjuntos-tab');
            if (t && window.bootstrap) bootstrap.Tab.getOrCreateInstance(t).show();
            $('mc-adj-input')?.click();
        });
    };

    window.mcAdjQuitarPendiente = function (i) {
        pendientes.splice(i, 1);
        pintar();
    };

    window.mcAdjVer = function (id) {
        const a = adjuntos.find(x => Number(x.id) === Number(id));
        if (!a) return;
        const src = url('verAdjunto') + '?id=' + encodeURIComponent(a.id);

        if (a.tipo_mime === 'application/pdf') {
            if (typeof window.CMG_pdfDocumento === 'function') {
                window.CMG_pdfDocumento(src, { nombre: 'Documento', archivo: a.nombre_original || 'documento.pdf' });
            }
            return;
        }
        if (typeof Swal === 'undefined') return;
        Swal.fire({
            title: esc(a.nombre_original),
            html: `<img src="${src}" alt="" style="max-width:100%;max-height:70vh;object-fit:contain;">`,
            width: 900,
            showCloseButton: true,
            showConfirmButton: true,
            confirmButtonText: '<i class="bi bi-download me-1"></i>Descargar',
            showCancelButton: true,
            cancelButtonText: 'Cerrar'
        }).then(r => {
            if (r.isConfirmed) window.location.href = src + '&descargar=1';
        });
    };

    window.mcAdjEliminar = async function (id) {
        const a = adjuntos.find(x => Number(x.id) === Number(id));
        if (!a) return;
        if (typeof Swal !== 'undefined') {
            const r = await Swal.fire({
                icon: 'warning',
                title: '¿Eliminar este archivo?',
                text: a.nombre_original,
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar'
            });
            if (!r.isConfirmed) return;
        } else if (!confirm('¿Eliminar este archivo?')) {
            return;
        }

        const fd = new FormData();
        fd.append('id', String(id));
        try {
            const res  = await fetch(url('eliminarAdjuntoAjax'), { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            const json = await leerJson(res);
            if (!json.ok) { aviso('error', 'No se pudo eliminar', json.mensaje || json.error || ''); return; }
            adjuntos = json.adjuntos || adjuntos.filter(x => Number(x.id) !== Number(id));
            pintar();
        } catch (e) {
            aviso('error', 'Error de conexión', 'No se pudo contactar al servidor.');
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        $('mc-adj-input')?.addEventListener('change', e => alElegir(e.target));
        $('mc-adj-camara')?.addEventListener('change', e => alElegir(e.target));
        pintar();
    });
})();
