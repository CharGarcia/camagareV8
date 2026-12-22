/**
 * anulacion-sri.js — Anulación en el SRI desde el botón «Anular» (pieza común).
 * Diseño: docs/diseno/anulacion-sri-fase1.md. Endpoints: App\Traits\AnulacionSriAjaxTrait.
 *
 * El módulo NO pinta botón nuevo: dentro de su función de anular llama
 *
 *     const r = await CMG_AnulacionSri.intentar({ urlBase, id, modal, nombre: 'la factura' });
 *     if (r !== 'solo_sistema') return;   // 'anulada' | 'detenido': ya se mostró el resultado
 *     ... flujo de siempre (anular solo en el sistema) ...
 *
 * y, al cargar el documento, para la pestaña SRI:
 *
 *     CMG_AnulacionSri.cargarPestana({ urlBase, id, estado, tipoAmbiente, correo,
 *         aviso: 'id-del-div-aviso', wrap: 'id-del-div-tabla', tbody: 'id-del-tbody',
 *         nombre: 'esta factura', pestana: '#id-del-tab-pane' });
 *
 * Requiere SweetAlert2. Usa CMG_nuevoTokenGuardado() (anti-doble-envio.js) si existe.
 */
(function () {
    'use strict';
    if (window.CMG_AnulacionSri) return;

    const esc = (t) => String(t ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    /** Primer correo válido de un texto con varios (espacio, coma o punto y coma). */
    const primerCorreo = (texto) => String(texto || '').split(/[\s,;]+/).find(c => /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(c)) || '';

    // Estilo del parpadeo del aviso (una sola vez por página).
    (function estilos() {
        if (document.getElementById('cmg-anulacion-sri-css')) return;
        const st = document.createElement('style');
        st.id = 'cmg-anulacion-sri-css';
        st.textContent = '@keyframes cmgAvisoAnularParpadeo{0%,100%{box-shadow:0 0 0 0 rgba(25,135,84,0);transform:scale(1)}'
            + '50%{box-shadow:0 0 0 .35rem rgba(25,135,84,.35);transform:scale(1.015)}}'
            + '.cmg-aviso-anular-sri.cmg-parpadea{animation:cmgAvisoAnularParpadeo 1.2s ease-in-out 3}'
            + '@media (prefers-reduced-motion:reduce){.cmg-aviso-anular-sri.cmg-parpadea{animation:none}}';
        document.head.appendChild(st);
    })();

    function modalDe(opt) {
        if (!opt.modal) return undefined;
        return typeof opt.modal === 'string' ? document.getElementById(opt.modal) : opt.modal;
    }

    /** Hace parpadear unos segundos el aviso (si está visible). */
    function parpadear(idAviso) {
        const caja = document.querySelector('#' + idAviso + ':not(.d-none) .cmg-aviso-anular-sri');
        if (!caja) return;
        caja.classList.remove('cmg-parpadea');
        void caja.offsetWidth; // reinicia la animación
        caja.classList.add('cmg-parpadea');
    }

    // Pestañas registradas por cargarPestana(): parpadear al abrirlas.
    const pestanas = {};
    document.addEventListener('shown.bs.tab', (ev) => {
        const destino = ev.target?.getAttribute('data-bs-target') || ev.target?.getAttribute('href') || '';
        if (pestanas[destino]) parpadear(pestanas[destino]);
    });

    /**
     * Pestaña SRI: aviso «puede anular directamente con el botón Anular» (solo autorizados de
     * producción) y la tabla de solicitudes de anulación enviadas al SRI.
     */
    async function cargarPestana(opt) {
        const aviso = document.getElementById(opt.aviso);
        const wrap = document.getElementById(opt.wrap);
        const tbody = document.getElementById(opt.tbody);
        if (aviso) { aviso.classList.add('d-none'); aviso.innerHTML = ''; }
        if (wrap) wrap.classList.add('d-none');
        if (opt.pestana && opt.aviso) pestanas[opt.pestana] = opt.aviso;
        if (!opt.id || !tbody) return;

        const idPedido = String(opt.id);
        let json;
        try {
            const resp = await fetch(`${opt.urlBase}/historialAnulacionSriAjax?id=${encodeURIComponent(opt.id)}`);
            json = await resp.json();
        } catch (e) { return; }
        if (!json || !json.ok) return;
        if (typeof opt.idActual === 'function' && String(opt.idActual()) !== idPedido) return; // ya se abrió otro

        const filas = json.historial || [];
        if (filas.length) {
            const colores = {
                completada: 'success', enviada: 'success', anulada_sri: 'warning', procesando: 'primary',
                error_verificar: 'warning', rechazada_sri: 'danger', pendiente_receptor: 'info', sin_efecto: 'secondary',
            };
            tbody.innerHTML = filas.map(h => {
                const c = colores[h.estado] || 'secondary';
                const msgs = [h.mensaje_sri, h.mensaje_sistema].filter(Boolean).map(esc);
                const det = msgs.length ? msgs[0] + (msgs[1] ? `<br><span class="text-muted">${msgs[1]}</span>` : '') : '<span class="text-muted">—</span>';
                return `<tr>
                    <td class="ps-2">${esc(h.created_at)}</td>
                    <td>${esc(h.usuario_nombre || '')}</td>
                    <td><span class="badge bg-${c} bg-opacity-10 text-${c} border border-${c} border-opacity-25">${esc(h.estado_texto)}</span></td>
                    <td style="white-space:normal;">${det}
                        <div class="text-muted" style="font-size:.7rem;">Receptor: ${esc(h.identificacion_receptor || '')} · ${esc(h.correo_receptor || '')}</div></td>
                </tr>`;
            }).join('');
            if (wrap) wrap.classList.remove('d-none');
        }

        const autorizadaProd = ['autorizado', 'autorizada'].includes(String(opt.estado || '').toLowerCase()) && String(opt.tipoAmbiente || '') === '2';
        if (!aviso || !autorizadaProd || !json.habilitada || !json.puede) return; // sin permiso, el aviso no le sirve

        let html;
        if (json.credenciales) {
            html = `<div class="cmg-aviso-anular-sri d-flex align-items-center gap-2 p-2 rounded-3 bg-success bg-opacity-10 border border-success border-2 shadow-sm">
                        <div class="d-flex align-items-center justify-content-center rounded-circle bg-success text-white flex-shrink-0" style="width:34px;height:34px;">
                            <i class="bi bi-lightning-charge-fill fs-5"></i>
                        </div>
                        <div class="text-success-emphasis" style="font-size:.85rem;line-height:1.3;">
                            <div class="fw-bold text-uppercase" style="letter-spacing:.02em;">Anulación directa en el SRI</div>
                            Puede anular ${esc(opt.nombre || 'este documento')} <strong>directamente con el botón
                            <span class="badge bg-white text-warning-emphasis border border-warning align-middle"><i class="bi bi-slash-circle me-1"></i>Anular</span></strong>:
                            el sistema la anula primero en el SRI y luego aquí, <strong>sin entrar al portal</strong>.
                        </div>
                    </div>`;
            const correos = String(opt.correo || '').split(/[\s,;]+/).filter(c => c.includes('@'));
            if (correos.length > 1) {
                html += `<div class="text-muted mt-1"><i class="bi bi-envelope me-1"></i>Hay varios correos: al SRI se envía solo el primero (${esc(primerCorreo(opt.correo))}).</div>`;
            }
        } else {
            html = '<i class="bi bi-key text-secondary me-1"></i>'
                + 'Anúlela en el portal del SRI y luego pulse Anular. Opcional: para que el sistema la anule en el SRI por usted, registre la clave en <strong>Descargas SRI → Contraseña SRI</strong>.';
        }
        aviso.innerHTML = html;
        aviso.classList.remove('d-none');
        if (opt.pestana && document.querySelector(opt.pestana)?.classList.contains('active')) parpadear(opt.aviso);
    }

    /** Confirmación + envío con avance en vivo. Devuelve true si el documento quedó anulado. */
    async function ejecutar(prep, opt) {
        const target = modalDe(opt);
        const d = prep.datos || {};
        const completar = prep.modo === 'completar_sistema';
        const filas = [
            ['Tipo de comprobante', d.tipo_comprobante], ['Fecha autorización', d.fecha_autorizacion],
            ['Clave de acceso', d.clave_acceso], ['Identificación receptor', d.identificacion_receptor],
        ].map(([k, v]) => `<tr><td class="text-muted pe-2 text-nowrap">${k}</td><td class="font-monospace text-break">${esc(v)}</td></tr>`).join('');
        const sinCorreo = !completar && !d.correo_receptor;

        const conf = await Swal.fire({
            title: completar ? '¿Anular en el sistema?' : '¿Anular en el SRI y en el sistema?',
            html: completar
                ? `${esc(prep.mensaje)}<br>Se marcará como ANULADA en el sistema.`
                : `<div class="text-start small">
                     <div class="alert alert-warning py-2 mb-2"><i class="bi bi-exclamation-triangle-fill me-1"></i>
                       Se anulará <strong>primero en el SRI</strong> y luego en el sistema. <strong>No se puede revertir.</strong></div>
                     <div class="fw-bold mb-1">Datos que se enviarán al SRI${d.numero ? ' — ' + esc(d.numero) : ''}:</div>
                     <table class="table table-sm mb-1"><tbody>${filas}
                       <tr><td class="text-muted pe-2 text-nowrap">Correo receptor</td><td>${sinCorreo
                           ? '<input type="email" id="cmg-anular-sri-correo" class="form-control form-control-sm" placeholder="No tiene correo: escriba uno">'
                           : esc(d.correo_receptor)}</td></tr>
                     </tbody></table>
                   </div>`,
            icon: 'warning',
            width: 620,
            showCancelButton: true,
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="bi bi-slash-circle me-2"></i>Sí, anular',
            cancelButtonText: 'Cancelar',
            reverseButtons: true,
            target,
            preConfirm: () => {
                if (!sinCorreo) return true;
                const v = (document.getElementById('cmg-anular-sri-correo')?.value || '').trim();
                if (!primerCorreo(v)) { Swal.showValidationMessage('Escriba un correo válido del receptor.'); return false; }
                return primerCorreo(v);
            }
        });
        if (!conf.isConfirmed) return false;

        const fd = new FormData();
        fd.append('id', opt.id);
        fd.append('token_guardado', window.CMG_nuevoTokenGuardado ? window.CMG_nuevoTokenGuardado() : '');
        if (sinCorreo && typeof conf.value === 'string') fd.append('correo_receptor', conf.value);

        Swal.fire({
            title: completar ? 'Anulando en el sistema...' : 'Anulando en el SRI...',
            html: '<div id="cmg-anular-sri-progreso" class="small text-muted">Conectando con el SRI...</div>'
                + '<div class="progress mt-2" style="height:6px;"><div id="cmg-anular-sri-barra" class="progress-bar" style="width:5%"></div></div>'
                + '<div class="small text-muted mt-2">No cierre esta ventana; puede tardar hasta un par de minutos.</div>',
            allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
            target,
            didOpen: () => Swal.showLoading()
        });

        let fin = null;
        try {
            const resp = await fetch(`${opt.urlBase}/anularEnSriAjax`, { method: 'POST', body: fd });
            const reader = resp.body.getReader();
            const dec = new TextDecoder();
            let buf = '';
            const procesar = (linea) => {
                linea = linea.trim();
                if (!linea) return;
                let ev; try { ev = JSON.parse(linea); } catch (e) { return; }
                if (ev.type === 'progress') {
                    const t = document.getElementById('cmg-anular-sri-progreso'); if (t) t.textContent = ev.message || '';
                    const b = document.getElementById('cmg-anular-sri-barra'); if (b) b.style.width = Math.max(5, Math.min(100, ev.pct || 0)) + '%';
                } else if (ev.type === 'finish') {
                    fin = ev;
                }
            };
            while (true) {
                const { value, done } = await reader.read();
                if (done) break;
                buf += dec.decode(value, { stream: true });
                let p;
                while ((p = buf.indexOf('\n')) >= 0) { procesar(buf.slice(0, p)); buf = buf.slice(p + 1); }
            }
            procesar(buf);
        } catch (err) {
            console.error(err);
        }

        if (!fin) {
            await Swal.fire({
                icon: 'warning', title: 'Sin respuesta', target,
                text: 'Se perdió la conexión mientras se anulaba. No vuelva a pulsar Anular todavía: abra el documento en unos minutos y revise «Solicitudes de anulación en el SRI» en la pestaña SRI.'
            });
            return false;
        }
        if (fin.ok && fin.estado === 'completada') {
            await Swal.fire({
                icon: 'success', title: 'Anulada', timer: 4000, target,
                html: 'Anulada <strong>en el SRI y en el sistema</strong>.'
                    + (fin.mensaje_sri ? `<div class="small text-muted mt-2">SRI: ${esc(fin.mensaje_sri)}</div>` : '')
            });
            return true;
        }
        const pendiente = ['error_verificar', 'anulada_sri', 'procesando', 'enviada', 'pendiente_receptor'].includes(fin.estado);
        await Swal.fire({

            title: fin.estado === 'pendiente_receptor' ? 'Esperando al receptor' : (pendiente ? 'Anulación pendiente' : 'No se anuló'),
            icon: fin.estado === 'pendiente_receptor' ? 'info' : (pendiente ? 'warning' : 'error'),
            text: fin.mensaje || 'No se pudo completar la anulación.',
            confirmButtonColor: '#d33', target
        });
        if (typeof opt.alFallar === 'function') opt.alFallar(fin);
        return false;
    }

    /**
     * Decide qué hace el botón Anular. Devuelve:
     *   'solo_sistema' → el módulo sigue con su flujo de siempre;
     *   'anulada'      → quedó anulada en el SRI y en el sistema (el módulo cierra y recarga);
     *   'detenido'     → se mostró un aviso o el usuario canceló; no hacer nada más.
     */
    async function intentar(opt) {
        const target = modalDe(opt);
        Swal.fire({
            title: 'Revisando el documento...', html: 'Consultando su estado en el SRI.',
            allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false, target,
            didOpen: () => Swal.showLoading()
        });
        let prep = null;
        try {
            const fd = new FormData();
            fd.append('id', opt.id);
            const r = await fetch(`${opt.urlBase}/prepararAnulacionAjax`, { method: 'POST', body: fd });
            prep = await r.json();
        } catch (e) {
            prep = null;
        }
        Swal.close();

        if (!prep || !prep.ok) {
            await Swal.fire({ icon: 'error', title: 'No se pudo revisar el documento', target,
                text: (prep && prep.mensaje) || 'Error de conexión. Intente nuevamente.' });
            return 'detenido';
        }
        if (prep.modo === 'solo_sistema') return 'solo_sistema';

        if (prep.modo === 'sri_y_sistema' || prep.modo === 'completar_sistema') {
            const btn = typeof opt.boton === 'string' ? document.getElementById(opt.boton) : opt.boton;
            const html = btn?.innerHTML;
            if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Anulando...'; }
            try {
                return (await ejecutar(prep, opt)) ? 'anulada' : 'detenido';
            } finally {
                if (btn) { btn.disabled = false; btn.innerHTML = html; }
            }
        }

        const titulos = {
            sin_permiso_sri: 'Anulación en el SRI',
            en_curso: 'Anulación en curso', bloqueado: 'No se puede anular',
        };
        if (prep.modo === 'sin_credenciales') {
            // No está anulado en el SRI (o no se pudo confirmar) y la empresa no usa la anulación
            // directa: se anula en el portal. Registrar la clave es opcional (botón secundario).
            const base = (window.BASE_URL || '').replace(/\/$/, '');
            const r = await Swal.fire({
                icon: 'info',
                title: prep.titulo || 'Anulación en el SRI',
                text: prep.mensaje || '', target,
                confirmButtonText: 'Entendido', showDenyButton: true, denyButtonColor: '#6c757d',
                denyButtonText: prep.clave_bloqueada ? 'Actualizar clave del SRI' : 'Registrar clave del SRI',
            });
            if (r.isDenied) window.open(base + '/' + (prep.enlace || 'modulos/descargas_sri'), '_blank');
            return 'detenido';
        }
        await Swal.fire({ icon: prep.modo === 'bloqueado' ? 'error' : 'info', title: titulos[prep.modo] || 'Anular',
            text: prep.mensaje || '', target });
        return 'detenido';
    }

    window.CMG_AnulacionSri = { intentar, ejecutar, cargarPestana, parpadear, primerCorreo };
})();
