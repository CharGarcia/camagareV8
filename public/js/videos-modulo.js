/**
 * Botón «Ver video» junto al título del módulo. Automático: navbar.php carga este archivo solo si
 * el módulo abierto tiene videos asociados (window.CMG_VIDEOS_MODULO). El módulo no hace nada.
 */
(function () {
    'use strict';
    var videos = window.CMG_VIDEOS_MODULO || [];
    if (!videos.length || window.__CMG_videosModulo) return;
    window.__CMG_videosModulo = true;

    var base = window.CMG_VIDEOS_BASE || '';
    var modalEl = null, modal = null, activo = null, contados = {};

    function crearModal() {
        modalEl = document.createElement('div');
        modalEl.className = 'modal fade';
        modalEl.id = 'cmgModalVideoAyuda';
        modalEl.tabIndex = -1;
        modalEl.innerHTML =
            '<div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">' +
            '<div class="modal-header py-2"><h5 class="modal-title fs-6 fw-bold"><i class="bi bi-play-btn-fill text-danger me-2"></i><span data-v="titulo"></span></h5>' +
            '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>' +
            '<div class="modal-body p-3"><video data-v="video" controls playsinline preload="metadata" controlsList="nodownload" ' +
            'style="width:100%;max-height:65vh;background:#000;border-radius:8px;display:block;"></video>' +
            '<p class="text-muted small mt-2 mb-0" data-v="descripcion" style="white-space:pre-line;"></p>' +
            '<div class="list-group list-group-flush mt-2" data-v="lista"></div></div>' +
            '<div class="modal-footer py-2 justify-content-between"><div class="d-flex gap-1 flex-wrap" data-v="compartir"></div>' +
            '<a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="' + base + '/videos-ayuda">' +
            '<i class="bi bi-collection-play me-1"></i>Todos los videos</a></div></div></div>';
        document.body.appendChild(modalEl);
        modal = new bootstrap.Modal(modalEl);

        var player = parte('video');
        player.addEventListener('play', function () {
            if (!activo || contados[activo.id]) return;
            contados[activo.id] = true;
            var fd = new FormData();
            fd.append('id', activo.id);
            fetch(base + '/videos-ayuda/registrar-vista', {
                method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }
            }).catch(function () { /* la analítica no afecta la reproducción */ });
        });
        modalEl.addEventListener('hidden.bs.modal', function () {
            player.pause();
            player.removeAttribute('src');
            player.load();
        });
    }

    function parte(n) { return modalEl.querySelector('[data-v="' + n + '"]'); }

    function mostrar(v) {
        activo = v;
        parte('titulo').textContent = v.titulo;
        parte('descripcion').textContent = v.descripcion || '';
        parte('compartir').innerHTML = window.CMG_videoBotonesCompartir ? window.CMG_videoBotonesCompartir(v.titulo, v.url) : '';
        var player = parte('video');
        player.src = v.src;
        player.play().catch(function () { /* el navegador puede pedir que el usuario pulse reproducir */ });

        var lista = parte('lista');
        lista.innerHTML = '';
        if (videos.length < 2) return;
        videos.forEach(function (o) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'list-group-item list-group-item-action py-1 small' + (o === v ? ' active' : '');
            b.innerHTML = '<i class="bi bi-play-fill me-1"></i>';
            b.appendChild(document.createTextNode(o.titulo));
            b.addEventListener('click', function () { mostrar(o); });
            lista.appendChild(b);
        });
    }

    function abrir() {
        if (!modalEl) crearModal();
        modal.show();
        mostrar(videos[0]);
    }

    function colocar() {
        // Primer título de la página, sin contar los de modales y paneles laterales.
        var titulo = Array.prototype.find.call(document.querySelectorAll('.cmg-main-content h5'), function (h) {
            return !h.closest('.modal, .offcanvas');
        });
        if (!titulo) return;   // queda el botón de videos de la barra superior
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-sm btn-outline-danger py-0 px-2 ms-2 align-middle';
        b.style.fontSize = '.75rem';
        b.title = videos.length > 1 ? 'Ver los videos de ayuda de este módulo' : 'Ver video: ' + videos[0].titulo;
        b.innerHTML = '<i class="bi bi-play-circle-fill"></i><span class="d-none d-md-inline ms-1">Ver video' + (videos.length > 1 ? 's' : '') + '</span>';
        b.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); abrir(); });
        titulo.appendChild(b);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', colocar);
    else colocar();
})();
