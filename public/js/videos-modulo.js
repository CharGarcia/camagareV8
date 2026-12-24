/**
 * Botón «Video» (ícono de play) junto al título del módulo. Automático: navbar.php carga este archivo solo si
 * el módulo abierto tiene videos asociados (window.CMG_VIDEOS_MODULO) y el
 * usuario no ocultó el ícono. El módulo no hace nada.
 */
(function () {
    'use strict';
    var videos = window.CMG_VIDEOS_MODULO || [];
    if (!videos.length || window.__CMG_videosModulo) return;
    window.__CMG_videosModulo = true;

    var base = window.CMG_VIDEOS_BASE || '';
    var esta = window.CMG_VIDEOS_RUTA === 'home' ? 'esta pantalla' : 'este módulo';
    var modalEl = null, modal = null, icono = null, globo = null, activo = null, contados = {};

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
            '<div class="d-flex gap-1 flex-wrap"><div class="btn-group dropup"><button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" data-v="ocultar">' +
            '<i class="bi bi-eye-slash me-1"></i>Desactivar ícono</button><ul class="dropdown-menu dropdown-menu-end">' +
            '<li><button type="button" class="dropdown-item" data-ocultar="modulo">Solo en ' + esta + '</button></li>' +
            '<li><button type="button" class="dropdown-item" data-ocultar="todos">En todos los módulos</button></li></ul></div>' +
            '<a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" title="Manual de ' + esta + '" href="' + base + '/documentacion?ruta=' + encodeURIComponent(window.CMG_VIDEOS_RUTA || '') + '">' +
            '<i class="bi bi-journal-bookmark me-1"></i>Leer el manual</a>' +
            '<a class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener" href="' + base + '/videos-ayuda">' +
            '<i class="bi bi-collection-play me-1"></i>Todos los videos</a></div></div></div></div>';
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
        modalEl.querySelectorAll('[data-ocultar]').forEach(function (b) {
            b.addEventListener('click', function () { ocultar(b.getAttribute('data-ocultar') === 'todos'); });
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

    function avisar(tipo, texto) {
        if (window.Swal) Swal.fire({ icon: tipo, text: texto, confirmButtonText: 'Aceptar' });
        else alert(texto);
    }

    function ocultar(todos) {
        var btn = parte('ocultar'), fd = new FormData();
        fd.append('mostrar', '0');
        fd.append('modulo', todos ? '' : window.CMG_VIDEOS_RUTA);
        btn.disabled = true;
        fetch(base + '/videos-ayuda/icono-modulos', {
            method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (r) { return r.json(); })
          .then(function (res) {
              if (!res || !res.ok) throw new Error();
              if (icono) icono.remove();
              modal.hide();
              avisar('success', 'El ícono ya no se mostrará en ' + (todos ? 'ninguna pantalla' : esta) + '. Para volver a verlo, abra Videos de ayuda en la barra superior y entre en «Íconos en los módulos».');
          })
          .catch(function () { avisar('error', 'No se pudo guardar. Intente de nuevo.'); })
          .then(function () { btn.disabled = false; });
    }

    // Globito que presenta el ícono: una sola vez por usuario.
    function cerrarGlobo() {
        if (globo) { globo.dispose(); globo = null; }
    }

    function presentar() {
        // Si hay una ventana abierta (p. ej. novedades), se deja para la próxima página.
        if (!window.CMG_VIDEOS_AVISO || !window.bootstrap || document.querySelector('.modal.show, .swal2-container')) return;
        if (!icono || !icono.offsetParent) return;
        var c = document.createElement('div');
        c.innerHTML = '<div class="mb-2"><strong>¿Necesitas ayuda?</strong><br>Mira aquí cómo se usa ' + esta + '.</div>' +
            '<div class="text-end"><button type="button" class="btn btn-sm btn-primary py-0">Entendido</button></div>';
        c.querySelector('button').addEventListener('click', cerrarGlobo);
        // Va sobre el <i>: en el botón, Bootstrap tomaría su «title» como encabezado y lo quitaría.
        globo = new bootstrap.Popover(icono.querySelector('i'), {
            content: c, html: true, trigger: 'manual', placement: 'bottom', container: 'body'
        });
        globo.show();
        fetch(base + '/videos-ayuda/aviso-visto', {
            method: 'POST', credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).catch(function () { /* se volverá a mostrar en otra página */ });
    }

    function abrir() {
        cerrarGlobo();
        if (!modalEl) crearModal();
        modal.show();
        mostrar(videos[0]);
    }

    function colocar() {
        // Lugar marcado por la vista (Inicio no tiene h4/h5) o, si no hay, el primer título de la página (h5; algunas pantallas usan h4), sin contar los de modales y paneles laterales.
        var titulo = document.querySelector('.cmg-main-content [data-titulo-video]') || Array.prototype.find.call(document.querySelectorAll('.cmg-main-content h4, .cmg-main-content h5'), function (h) {
            return !h.closest('.modal, .offcanvas');
        });
        if (!titulo) return;   // queda el botón de videos de la barra superior
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-link text-primary text-decoration-none text-nowrap p-0 ms-2 align-middle lh-1';
        b.style.fontSize = '.9rem';
        b.title = '¿Cómo se usa? Ver ' + (videos.length > 1 ? 'videos' : 'video') + ' de ayuda';
        b.setAttribute('aria-label', b.title);
        b.innerHTML = '<i class="bi bi-play-circle-fill me-1"></i>Video';
        icono = b;
        b.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); abrir(); });
        titulo.appendChild(b);
        setTimeout(presentar, 1200);   // después de lo que la página abre sola al cargar
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', colocar);
    else colocar();
})();
