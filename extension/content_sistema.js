'use strict';

/**
 * CaMaGaRe — auto-configuración del token.
 * Corre dentro del sistema CaMaGaRe, en CUALQUIER página autenticada (el elemento #cmg-config
 * lo entrega app/views/partials/agente_extension.php, incluido desde el layout principal —
 * no depende de que el usuario visite Descargas SRI). Toma el token del agente del usuario
 * logueado y lo guarda, para que el usuario NO tenga que pegarlo a mano. Lo obtiene de dos
 * formas (la 1ª es robusta):
 *   1) leyendo el elemento #cmg-config que la página deja en el HTML (no depende del timing);
 *   2) escuchando un postMessage (compatibilidad, ya no se emite pero se deja por si acaso).
 * Si varios usuarios usan el mismo navegador, el token queda el del usuario activo.
 */

(function () {
    function guardar(token, servidorUrl) {
        if (!token) return;
        chrome.storage.local.set({ agenteToken: token, servidorUrl: servidorUrl || location.origin });
    }

    // 1) Elemento en el HTML (robusto). Lo reintenta un par de veces por si carga tarde.
    let intentos = 0;
    const iv = setInterval(() => {
        const el = document.getElementById('cmg-config');
        if (el && el.dataset && el.dataset.token) {
            // servidorUrl = origen + base del sistema (en local el sistema vive en /sistema/public).
            guardar(el.dataset.token, location.origin + (el.dataset.base || ''));
            clearInterval(iv);
            return;
        }
        if (++intentos > 20) clearInterval(iv); // ~6s
    }, 300);

    // 2) Pedidos de Descargas SRI: 'ping' (¿hay extensión que abra el SRI sola?) y 'abrir_sri'.
    //    La sesión del SRI nunca pasa por la página: la recoge background.js con el token.
    window.addEventListener('message', (e) => {
        if (e.source !== window || e.origin !== location.origin) return;
        const d = e.data;
        if (!d || d.source !== 'cmg-sistema' || !['ping', 'abrir_sri'].includes(d.tipo)) return;
        const responder = (r) => window.postMessage({ source: 'cmg-extension', id: d.id, ...r }, location.origin);
        try {
            chrome.runtime.sendMessage({ tipo: d.tipo, respaldo: !!d.respaldo }, (resp) => {
                const err = chrome.runtime.lastError;
                responder(resp || { ok: false, error: err ? err.message : 'Sin respuesta.' });
            });
        } catch (err) {
            // La extensión se actualizó con la página abierta: hay que recargarla.
            responder({ ok: false, recargar: true });
        }
    });

    // 3) postMessage (compatibilidad).
    window.addEventListener('message', (e) => {
        if (e.source !== window) return;
        const d = e.data;
        if (!d || d.source !== 'cmg-sistema' || !d.token) return;
        guardar(d.token, d.servidorUrl);
    });
})();
