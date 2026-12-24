/**
 * Compartir un video de ayuda por WhatsApp o copiando su enlace público.
 * Lo usan el visor, la gestión y la ventana «Ver video» de los módulos.
 * Un video sin enlace (no marcado «Se puede compartir») no muestra botones.
 */
(function () {
    'use strict';
    if (window.CMG_videoBotonesCompartir) return;

    function esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    window.CMG_videoUrlWhatsapp = function (titulo, url) {
        return 'https://wa.me/?text=' + encodeURIComponent('Hola, te comparto este video: *' + titulo + '* 👉 ' + url);
    };

    /** HTML de los botones; compacto = solo íconos (filas de tabla). */
    window.CMG_videoBotonesCompartir = function (titulo, url, compacto) {
        if (!url) return '';
        var cls = 'btn btn-sm ' + (compacto ? 'py-0 px-1 ' : '');
        return '<a class="' + cls + 'btn-outline-success" target="_blank" rel="noopener" title="Enviar por WhatsApp" href="' +
            esc(window.CMG_videoUrlWhatsapp(titulo, url)) + '"><i class="bi bi-whatsapp"></i>' + (compacto ? '' : ' WhatsApp') + '</a> ' +
            '<button type="button" class="' + cls + 'btn-outline-secondary" title="Copiar enlace" data-copiar-video="' + esc(url) + '">' +
            '<i class="bi bi-link-45deg"></i>' + (compacto ? '' : ' <span>Copiar enlace</span>') + '</button>';
    };

    // Respaldo sin HTTPS. El campo va junto al botón: dentro de un modal, Bootstrap quita el foco a lo que esté fuera.
    function copiarAntiguo(btn, texto) {
        var t = document.createElement('textarea');
        t.value = texto;
        t.style.cssText = 'position:fixed;opacity:0;';
        btn.parentNode.appendChild(t);
        t.select();
        var ok = false;
        try { ok = document.execCommand('copy'); } catch (e) { /* sin permiso */ }
        t.remove();
        return ok;
    }

    // Captura: en la tabla de gestión el clic en la fila abre la edición.
    document.addEventListener('click', function (e) {
        var btn = e.target.closest && e.target.closest('[data-copiar-video]');
        if (!btn) return;
        e.preventDefault();
        e.stopPropagation();
        var url = btn.getAttribute('data-copiar-video');
        function listo(ok) {
            if (!ok) { window.prompt('Copie el enlace:', url); return; }
            var i = btn.querySelector('i'), s = btn.querySelector('span');
            i.className = 'bi bi-check-lg';
            if (s) s.textContent = 'Enlace copiado';
            setTimeout(function () { i.className = 'bi bi-link-45deg'; if (s) s.textContent = 'Copiar enlace'; }, 2000);
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(url).then(function () { listo(true); }, function () { listo(copiarAntiguo(btn, url)); });
        } else {
            listo(copiarAntiguo(btn, url));
        }
    }, true);
})();
