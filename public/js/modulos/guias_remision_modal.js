/**
 * Lógica compartida para el Modal de Guías de Remisión
 */
(function (window, document) {
    'use strict';

    // Obtener la URL base de forma segura. Se usa B_URL de factura_venta, BASE_URL global u obtencion del DOM
    function getBaseUrlGR() {
        if (typeof B_URL !== 'undefined' && B_URL) return B_URL;
        if (typeof BASE_URL !== 'undefined' && BASE_URL) return BASE_URL;
        if (typeof window.B_URL !== 'undefined' && window.B_URL) return window.B_URL;
        if (typeof window.BASE_URL !== 'undefined' && window.BASE_URL) return window.BASE_URL;
        
        // Fallback dinámico: extraer de la etiqueta script actual
        const scripts = document.getElementsByTagName('script');
        for (let i = 0; i < scripts.length; i++) {
            const src = scripts[i].src;
            if (src && src.includes('/js/modulos/guias_remision_modal.js')) {
                return src.split('/js/modulos/guias_remision_modal.js')[0];
            }
        }
        return '';
    }
    const urlBaseGR = getBaseUrlGR() + '/modulos/guias_remision';
    let idActual = null;
    let estadoActual = 'borrador';
    let bloquearSecuencial = false;
    // Evita robar el foco cuando la línea vacía de Información Adicional se
    // agrega sola al abrir el modal (y no por un clic del usuario).
    let suprimirFocoAdic = false;
    let timerFactura = null;
    let timerTransp = null;
    let timerCliente = null;
    let timerProdInline = null;

    // --- Funciones Globales ---

    window.GR_abrirCrear = function () {
        window.GR_resetModal();
        idActual = null;
        estadoActual = 'borrador';
        document.getElementById('gr-modal-titulo').textContent = 'Nueva Guía de Remisión';
        document.getElementById('gr-numero-badge').style.display = 'none';

        if (typeof window.aplicarFavoritosModal === 'function') window.aplicarFavoritosModal('#modalGuiaRemision');
        window.GR_aplicarFavoritoTransportista();
        // Valores por defecto de una guía nueva (después de los favoritos, que mandan):
        // motivo VENTA y punto de partida = dirección del establecimiento de la serie.
        window.GR_aplicarDefaultsNueva();

        const modalEl = document.getElementById('modalGuiaRemision');
        if (modalEl) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
            window.GR_actualizarSecuencial();
            window.GR_registrarAutoGuardado();
            window.GR_verificarRespaldo();
        }
    };

    /**
     * El favorito de "Transportista" guarda solo el id (campo oculto
     * gr-id-transportista): aplicarFavoritosModal ya lo fija, pero el input
     * visible de búsqueda y el panel de info (identificación, placa) se
     * arman aparte, por eso se completan con una consulta al servidor.
     */
    window.GR_aplicarFavoritoTransportista = function () {
        if (typeof APP_FAVORITOS === 'undefined') return;
        const idFav = APP_FAVORITOS['id_transportista'];
        if (!idFav) return;
        fetch(urlBaseGR + '/get-transportista-ajax?id=' + idFav)
            .then(r => r.json())
            .then(d => {
                if (d.ok && d.data) {
                    window.GR_seleccionarTransportista(d.data.id, d.data.nombre, d.data.identificacion || '', d.data.placa || '', d.data.email || '');
                }
            })
            .catch(() => {});
    };

    window.GR_abrirEditar = function (data) {
        const r = (data instanceof HTMLElement) ? JSON.parse(data.dataset.row) : data;
        window.GR_resetModal();

        return fetch(urlBaseGR + '/get-guia-ajax?id=' + r.id)
            .then(r => r.json())
            .then(json => {
                if (json.ok) {
                    window.GR_cargarDatosModal(json.cabecera, json.detalles, json.info_adicional);
                    const modalEl = document.getElementById('modalGuiaRemision');
                    if (modalEl) {
                        bootstrap.Modal.getOrCreateInstance(modalEl).show();
                    }
                } else {
                    Swal.fire('Error', json.mensaje || 'No se pudo cargar la guía.', 'error');
                }
            });
    };

    window.GR_resetModal = function () {
        idActual = null;
        estadoActual = 'borrador';
        bloquearSecuencial = false;

        document.getElementById('gr-id').value = '';
        document.getElementById('gr-modal-titulo').textContent = 'Nueva Guía de Remisión';
        document.getElementById('gr-numero-badge').style.display = 'none';

        const acBar = document.getElementById('gr-acciones-existente');
        if (acBar) { acBar.classList.add('d-none'); acBar.classList.remove('d-flex'); }
        // En una guía nueva la barra solo tiene los botones de crear cliente /
        // transportista; si el usuario no tiene permiso para ninguno, se oculta
        // entera para no dejar una franja vacía.
        const barGr = document.getElementById('gr-acciones-bar');
        if (barGr) barGr.classList.toggle('d-none', !barGr.querySelector(':scope > button'));

        const btnEl = document.getElementById('btn-gr-eliminar');
        if (btnEl) btnEl.classList.add('d-none');

        ['gr-motivo','gr-partida','gr-destino','gr-ruta',
         'gr-num-doc-sustento','gr-fecha-doc-sustento','gr-num-aut-doc-sustento',
         'gr-doc-aduanero','gr-cod-est-destino'].forEach(id => {
            const el = document.getElementById(id); if (el) { el.value = ''; delete el.dataset.auto; }
        });
        document.getElementById('gr-secuencial').value = '';
        document.getElementById('gr-cod-doc-sustento').value = '01';
        // Guía NUEVA: siempre editable. Si se venía de ver una autorizada, sus
        // controles quedaron bloqueados y nada más los rehabilitaba.
        window.GR_aplicarSoloLectura(true);

        const hoy = CMG_fechaLocal();
        document.getElementById('gr-fecha-emision').value = hoy;
        document.getElementById('gr-fecha-inicio').value  = hoy;
        document.getElementById('gr-fecha-fin').value     = hoy;
        window.GR_ajustarFechas('carga');
        
        document.getElementById('gr-id-transportista').value   = '';
        document.getElementById('gr-search-transportista').value = '';
        document.getElementById('gr-id-cliente').value   = '';
        document.getElementById('gr-search-cliente').value = '';
        document.getElementById('gr-placa').value = '';

        const infoTransp = document.getElementById('gr-info-transportista');
        if (infoTransp) infoTransp.classList.add('d-none');
        
        const lblTranspId = document.getElementById('gr-lbl-transp-id');
        if (lblTranspId) lblTranspId.textContent = '';
        
        const lblTranspPlaca = document.getElementById('gr-lbl-transp-placa');
        if (lblTranspPlaca) lblTranspPlaca.textContent = '';

        const lblTranspEmail = document.getElementById('gr-lbl-transp-email');
        if (lblTranspEmail) lblTranspEmail.textContent = '';

        const infoCli = document.getElementById('gr-info-cliente');
        if (infoCli) infoCli.classList.add('d-none');
        
        const lblCliRuc = document.getElementById('gr-lbl-cliente-ruc');
        if (lblCliRuc) lblCliRuc.textContent = '';
        
        const lblCliDir = document.getElementById('gr-lbl-cliente-direccion');
        if (lblCliDir) lblCliDir.textContent = '';

        // SRI tab
        document.getElementById('gr-sri-badge-estado').textContent = 'Sin enviar';
        document.getElementById('gr-sri-badge-estado').className   = 'badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2';
        document.getElementById('gr-sri-clave-acceso').value            = '';
        document.getElementById('gr-sri-ambiente').value                = '';
        document.getElementById('gr-sri-tipo-emision').value            = '';
        document.getElementById('gr-sri-num-autorizacion').value        = '';
        document.getElementById('gr-sri-fecha-autorizacion').value      = '';
        document.getElementById('gr-sri-numero-documento').value        = '';
        document.getElementById('gr-sri-identificacion-cliente').value  = '';
        document.getElementById('gr-sri-correo-cliente').value          = '';
        window.GR_FECHA_EMISION = null;
        window.GR_CLIENTE_RUC   = '';
        document.getElementById('gr-sri-tbody-historial').innerHTML= '<tr><td colspan="4" class="text-center py-3 text-muted">Sin historial de envíos.</td></tr>';

        document.getElementById('gr-tbody-detalle').innerHTML = '';
        document.getElementById('gr-tbody-adicional').innerHTML = '';
        window.GR_asegurarLineaAdicional();
        const cntEl = document.getElementById('gr-count-items');
        if (cntEl) cntEl.textContent = '0';

        const tabBtn = document.getElementById('tab-gr-guia-btn');
        if (tabBtn) bootstrap.Tab.getOrCreateInstance(tabBtn).show();
    };

    window.GR_cargarDatosModal = function (cab, detalles, adicional) {
        bloquearSecuencial = true;
        idActual     = cab.id;
        estadoActual = cab.estado || 'borrador';

        document.getElementById('gr-id').value = cab.id;
        const numero = (cab.establecimiento||'') + '-' + (cab.punto_emision||'') + '-' + (cab.secuencial||'');
        const cliente = cab.cliente_nombre || '—';
        const transportista = cab.transportista_nombre || '—';
        document.getElementById('gr-modal-titulo').textContent = `Guía de remisión #${numero} - ${cliente} / ${transportista}`;

        const acBar = document.getElementById('gr-acciones-existente');
        if (acBar) { acBar.classList.remove('d-none'); acBar.classList.add('d-flex'); }
        const barGr = document.getElementById('gr-acciones-bar');
        if (barGr) barGr.classList.remove('d-none');

        const btnEl = document.getElementById('btn-gr-eliminar');
        if (btnEl) {
            if (['borrador','anulado'].includes(estadoActual)) btnEl.classList.remove('d-none');
            else btnEl.classList.add('d-none');
        }

        document.getElementById('gr-secuencial').value       = cab.secuencial || '';
        document.getElementById('gr-fecha-emision').value    = cab.fecha_emision || '';
        document.getElementById('gr-fecha-inicio').value     = cab.fecha_inicio_transporte || '';
        document.getElementById('gr-fecha-fin').value        = cab.fecha_fin_transporte || '';
        window.GR_ajustarFechas('carga');
        document.getElementById('gr-motivo').value           = cab.motivo_traslado || '';
        document.getElementById('gr-partida').value          = cab.direccion_partida || '';
        document.getElementById('gr-destino').value          = cab.direccion_destino || '';
        document.getElementById('gr-ruta').value             = cab.ruta || '';
        document.getElementById('gr-placa').value            = cab.placa || '';
        document.getElementById('gr-cod-doc-sustento').value = cab.cod_doc_sustento || '';
        document.getElementById('gr-num-doc-sustento').value  = cab.num_doc_sustento || '';
        document.getElementById('gr-fecha-doc-sustento').value = (cab.fecha_emision_doc_sustento || '').substring(0, 10);
        document.getElementById('gr-num-aut-doc-sustento').value = cab.num_autorizacion_doc_sustento || '';
        document.getElementById('gr-doc-aduanero').value      = cab.doc_aduanero_unico || '';
        document.getElementById('gr-cod-est-destino').value   = cab.cod_establecimiento_destino || '';

        // Transportista
        document.getElementById('gr-id-transportista').value    = cab.id_transportista || '';
        document.getElementById('gr-search-transportista').value = cab.transportista_nombre || '';
        if (cab.transportista_nombre) {
            document.getElementById('gr-lbl-transp-id').textContent    = cab.transportista_ruc || cab.transportista_identificacion || '';
            document.getElementById('gr-lbl-transp-placa').textContent = cab.placa || '';
            document.getElementById('gr-lbl-transp-email').textContent = cab.transportista_email || '';
            document.getElementById('gr-info-transportista').classList.remove('d-none');
        }

        // Cliente
        document.getElementById('gr-id-cliente').value     = cab.id_cliente || '';
        document.getElementById('gr-search-cliente').value  = cab.cliente_nombre || '';
        if (cab.cliente_nombre) {
            document.getElementById('gr-lbl-cliente-ruc').textContent = cab.cliente_ruc || '';
            document.getElementById('gr-lbl-cliente-direccion').textContent = cab.cliente_direccion || '';
            document.getElementById('gr-info-cliente').classList.remove('d-none');
        }

        // SRI tab
        const sriMap = {
            'autorizado':    'bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2',
            'anulado':       'bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2',
            'no_autorizado': 'bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 px-2',
            'borrador':      'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-2',
        };
        const sriB = document.getElementById('gr-sri-badge-estado');
        sriB.textContent = (estadoActual || 'borrador').charAt(0).toUpperCase() + (estadoActual || 'borrador').slice(1).replace('_',' ');
        sriB.className   = 'badge ' + (sriMap[estadoActual] || sriMap['borrador']);

        document.getElementById('gr-sri-clave-acceso').value       = cab.clave_acceso || '';
        document.getElementById('gr-sri-num-autorizacion').value   = cab.numero_autorizacion || cab.clave_acceso || '';
        document.getElementById('gr-sri-fecha-autorizacion').value = cab.fecha_autorizacion
            ? new Date(cab.fecha_autorizacion.replace(' ', 'T')).toLocaleString('es-EC') : '';

        const amb = String(cab.tipo_ambiente || '');
        document.getElementById('gr-sri-ambiente').value     = amb === '2' ? '2 - PRODUCCIÓN' : (amb === '1' ? '1 - PRUEBAS' : amb);
        const emi = String(cab.tipo_emision || '');
        document.getElementById('gr-sri-tipo-emision').value = emi === '1' ? '1 - NORMAL' : emi;

        // Número de documento
        const elNroDoc = document.getElementById('gr-sri-numero-documento');
        if (elNroDoc) {
            const est = String(cab.establecimiento || '').padStart(3, '0');
            const pto = String(cab.punto_emision   || '').padStart(3, '0');
            const sec = String(cab.secuencial      || '').padStart(9, '0');
            elNroDoc.value = `${est}-${pto}-${sec}`;
        }
        const elIdentif = document.getElementById('gr-sri-identificacion-cliente');
        if (elIdentif) elIdentif.value = cab.cliente_ruc   || '';
        const elCorreo  = document.getElementById('gr-sri-correo-cliente');
        if (elCorreo)   elCorreo.value  = cab.cliente_email || '';

        // Guardar globales para validación de anulación
        window.GR_FECHA_EMISION = (cab.fecha_emision || '').split(' ')[0].split('T')[0] || null;
        window.GR_CLIENTE_RUC   = (cab.cliente_ruc   || '').trim();

        // Bloquear si no es borrador
        const esBorrador = estadoActual === 'borrador';
        ['gr-fecha-emision','gr-fecha-inicio','gr-fecha-fin','gr-motivo',
         'gr-partida','gr-destino','gr-ruta','gr-placa',
         'gr-num-doc-sustento','gr-doc-aduanero','gr-cod-est-destino',
         'gr-search-transportista','gr-search-cliente'
        ].forEach(id => { const el = document.getElementById(id); if (el) el.disabled = !esBorrador; });
        document.getElementById('gr-cod-doc-sustento').disabled = !esBorrador;
        window.GR_aplicarSoloLectura(esBorrador);

        const grSerie = document.getElementById('gr-serie');
        if (grSerie) {
            grSerie.disabled = !esBorrador;
            if (cab.id_punto_emision) grSerie.value = cab.id_punto_emision;
        }
        bloquearSecuencial = false;

        const btnGuardar = document.getElementById('btn-gr-guardar');
        if (btnGuardar) btnGuardar.style.display = esBorrador ? 'inline-block' : 'none';

        const btnEnviar = document.getElementById('btn-gr-enviar-sri');
        if (btnEnviar) btnEnviar.style.display = ['borrador','no_autorizado','devuelta'].includes(estadoActual) ? 'inline-block' : 'none';

        // Anular solo aplica a guías autorizadas por el SRI: un borrador se elimina.
        const btnAnular = document.getElementById('btn-gr-anular');
        if (btnAnular) btnAnular.style.display = estadoActual === 'autorizado' ? 'inline-block' : 'none';

        // Correo: solo una guía autorizada se puede enviar. Se proponen como
        // destinatarios el correo del destinatario y el del transportista.
        const btnCorreo = document.getElementById('btn-gr-correo');
        if (btnCorreo) btnCorreo.disabled = estadoActual !== 'autorizado';
        window.GR_CORREOS_DEFAULT = [cab.cliente_email, cab.transportista_email]
            .map(c => (c || '').trim()).filter(Boolean).join(', ');

        // Ocultar botones de agregar cuando no es borrador
        const btnAgrLin = document.getElementById('btn-gr-agregar-linea');
        if (btnAgrLin) btnAgrLin.style.display = esBorrador ? '' : 'none';
        const btnAgrAdi = document.getElementById('btn-gr-agregar-adicional');
        if (btnAgrAdi) btnAgrAdi.style.display = esBorrador ? '' : 'none';

        // Cargar detalles existentes como filas DOM
        document.getElementById('gr-tbody-detalle').innerHTML = '';
        (detalles || []).forEach(d => window.GR_agregarLinea(d));
        window.GR_actualizarNumeracion();

        // Cargar adicionales existentes como filas DOM
        document.getElementById('gr-tbody-adicional').innerHTML = '';
        (adicional || []).forEach(a => window.GR_agregarAdicionalLinea(a));
        window.GR_asegurarLineaAdicional();
        // Segunda pasada ya con las filas de detalle/adicionales en el DOM, para
        // que todo el formulario quede uniformemente bloqueado (o libre).
        window.GR_aplicarSoloLectura(esBorrador);
        window.GR_cargarHistorialSri(cab.id);

        window.GR_ID_ACTIVO = cab.id;
    };

    /**
     * Bloquea o libera TODO el formulario de la pestaña "Guía de Remisión". Una
     * guía que ya no es borrador (enviada, autorizada, anulada) no se edita —
     * la misma regla que aplica el backend en GuiaRemisionService::actualizar()
     * y que ya tienen Facturas de Venta y el resto de comprobantes. Cubre
     * cualquier control del formulario (también los que no están en la lista
     * de ids de arriba, p. ej. la fecha del documento de sustento) y, vía la
     * clase `gr-solo-lectura` del modal, oculta los botones de quitar línea y
     * de crear cliente/transportista al vuelo.
     */
    window.GR_aplicarSoloLectura = function (esBorrador) {
        const pane = document.getElementById('gr-tab-guia');
        if (pane) {
            // `disabled` (no `readonly`), igual que fvAplicarSoloLectura() en
            // Facturas de Venta: Bootstrap 5.3 solo pinta el fondo gris de
            // "bloqueado" en :disabled; un [readonly] se ve como un input normal.
            pane.querySelectorAll('input:not([type="hidden"]), select, textarea').forEach(el => {
                if (el.id === 'gr-secuencial') return; // readonly siempre, no se toca
                el.disabled = !esBorrador;
            });
        }
        const modalEl = document.getElementById('modalGuiaRemision');
        if (modalEl) modalEl.classList.toggle('gr-solo-lectura', !esBorrador);
        window.GR_toggleSustento(false);
    };

    /**
     * Documento de sustento: con un tipo elegido, número y fecha son obligatorios
     * (asterisco); con "Sin documento sustento" se bloquean y no se piden. Con
     * `limpiar` (el usuario cambió el tipo a "sin sustento") se vacían número,
     * fecha y autorización. Misma regla en el servidor:
     * GuiaRemisionRules::errorDocSustento().
     */
    window.GR_toggleSustento = function (limpiar) {
        const sel = document.getElementById('gr-cod-doc-sustento');
        if (!sel) return;
        const sinSustento = sel.value === '';
        const editable = !sel.disabled;
        ['gr-num-doc-sustento', 'gr-fecha-doc-sustento'].forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            if (editable) el.disabled = sinSustento;
            if (sinSustento && limpiar) el.value = '';
        });
        if (sinSustento && limpiar) {
            const aut = document.getElementById('gr-num-aut-doc-sustento');
            if (aut) aut.value = '';
            const dd = document.getElementById('gr-dropdown-factura');
            if (dd) dd.style.display = 'none';
        }
        document.querySelectorAll('.gr-req-sustento').forEach(s => s.classList.toggle('d-none', sinSustento));
    };

    /** Mensaje de error del documento de sustento, o '' si está correcto. */
    function grErrorSustento() {
        const cod   = document.getElementById('gr-cod-doc-sustento')?.value || '';
        if (cod === '') return '';
        const num   = (document.getElementById('gr-num-doc-sustento')?.value || '').trim();
        const fecha = document.getElementById('gr-fecha-doc-sustento')?.value || '';
        const ini   = document.getElementById('gr-fecha-inicio')?.value || '';
        if (num === '') return 'Ingrese el número del documento de sustento o elija «Sin documento sustento» en el tipo.';
        if (!/^\d{3}-\d{3}-\d{9}$/.test(num)) return 'El número del documento de sustento debe tener el formato 000-000-000000000.';
        if (fecha === '') return 'Ingrese la fecha del documento de sustento.';
        if (ini && fecha > ini) return 'La fecha del documento de sustento no puede ser posterior a la fecha de inicio de transporte.';
        return '';
    }

    /**
     * Campos obligatorios de la guía, en el mismo orden y con los mismos mensajes
     * que GuiaRemisionRules::validarGuardar(). Sirve para dos cosas: avisar antes
     * de ir al servidor y saber en qué campo poner el cursor (también cuando el
     * mensaje llega del servidor). El placeholder de un campo vacío se confunde
     * con un dato ya escrito, por eso el aviso siempre deja el cursor en el campo.
     */
    const GR_CAMPOS_OBLIGATORIOS = [
        { id: 'gr-serie',                 mensaje: 'Seleccione el establecimiento.' },
        { id: 'gr-serie',                 mensaje: 'Seleccione el punto de emisión.' },
        { id: 'gr-secuencial',            mensaje: 'El secuencial es requerido.', foco: 'gr-serie' },
        { id: 'gr-id-cliente',            mensaje: 'Seleccione el destinatario (cliente).', foco: 'gr-search-cliente' },
        { id: 'gr-id-transportista',      mensaje: 'Seleccione el transportista.', foco: 'gr-search-transportista' },
        { id: 'gr-placa',                 mensaje: 'Ingrese la placa del vehículo transportista.' },
        { id: 'gr-fecha-emision',         mensaje: 'La fecha de emisión es requerida.' },
        { id: 'gr-fecha-inicio',          mensaje: 'La fecha de inicio de transporte es requerida.' },
        { id: 'gr-fecha-fin',             mensaje: 'La fecha de fin de transporte es requerida.' },
        { id: 'gr-partida',               mensaje: 'Ingrese la dirección de partida.' },
        { id: 'gr-destino',               mensaje: 'Ingrese la dirección de destino.' },
        { id: 'gr-motivo',                mensaje: 'Ingrese el motivo del traslado.' },
        { id: 'gr-ruta',                  mensaje: 'Ingrese la ruta del traslado.' },
        { id: 'gr-cod-est-destino',       mensaje: 'Ingrese el código del establecimiento de destino.' },
    ];

    /** Primer campo obligatorio sin llenar: { mensaje, el } o null si están todos. */
    function grCampoFaltante() {
        for (const c of GR_CAMPOS_OBLIGATORIOS) {
            const valor = (document.getElementById(c.id)?.value || '').trim();
            if (valor === '') return { mensaje: c.mensaje, el: document.getElementById(c.foco || c.id) };
        }
        if (window.GR_recolectarDetalles().length === 0) {
            return {
                mensaje: 'Debe agregar al menos un producto a la guía de remisión.',
                el: document.querySelector('#gr-tbody-detalle tr.row-detalle .input-descripcion'),
            };
        }
        return null;
    }

    /** Campo al que se refiere un mensaje de validación (propio o del servidor). */
    function grCampoPorMensaje(mensaje) {
        const msg = String(mensaje || '');
        const c = GR_CAMPOS_OBLIGATORIOS.find(x => x.mensaje === msg);
        if (c) return document.getElementById(c.foco || c.id);

        if (msg.includes('número del documento de sustento')) return document.getElementById('gr-num-doc-sustento');
        if (msg.includes('fecha del documento de sustento'))  return document.getElementById('gr-fecha-doc-sustento');
        if (msg.includes('fecha de inicio de transporte no puede')) return document.getElementById('gr-fecha-inicio');
        if (msg.includes('fecha de fin de transporte no puede'))    return document.getElementById('gr-fecha-fin');
        if (msg.includes('al menos un producto')) return document.querySelector('#gr-tbody-detalle tr.row-detalle .input-descripcion');

        // "Fila N: …" cuenta solo las líneas con descripción, igual que GR_recolectarDetalles().
        const fila = msg.match(/^Fila (\d+):/);
        if (fila) {
            const filas = [...document.querySelectorAll('#gr-tbody-detalle tr.row-detalle')]
                .filter(tr => tr.querySelector('.input-descripcion')?.value.trim());
            const tr = filas[parseInt(fila[1], 10) - 1];
            if (tr) return tr.querySelector(msg.includes('cantidad') ? '.input-cantidad' : '.input-descripcion');
        }
        return null;
    }

    /** Pone el cursor en el campo y lo marca en rojo hasta que el usuario lo corrige. */
    function grEnfocarCampo(el) {
        if (!el || el.disabled) return;
        const pane = document.getElementById('gr-tab-guia');
        let espera = 150; // deja terminar el cierre del aviso, que devuelve el foco al botón
        if (pane && !pane.classList.contains('active')) {
            const tabBtn = document.querySelector('[data-bs-target="#gr-tab-guia"], [href="#gr-tab-guia"]');
            if (tabBtn && window.bootstrap?.Tab) { bootstrap.Tab.getOrCreateInstance(tabBtn).show(); espera = 350; }
        }
        setTimeout(() => {
            el.classList.add('is-invalid');
            const limpiar = () => {
                el.classList.remove('is-invalid');
                el.removeEventListener('input', limpiar);
                el.removeEventListener('change', limpiar);
            };
            el.addEventListener('input', limpiar);
            el.addEventListener('change', limpiar);
            el.scrollIntoView({ block: 'nearest' });
            el.focus();
            if (typeof el.select === 'function' && el.type !== 'date') el.select();
        }, espera);
    }

    /** Aviso de validación que, al cerrarse, deja el cursor en el campo que falta. */
    function grAvisoCampo(icon, title, mensaje, el) {
        Swal.fire({
            icon, title, text: mensaje,
            target: document.getElementById('modalGuiaRemision'),
            returnFocus: !el,
            didClose: () => grEnfocarCampo(el),
        });
    }

    /**
     * Mantiene el orden lógico del traslado: emisión → salida → llegada.
     * Fija el mínimo de cada fecha según la anterior y, cuando el usuario cambia
     * una, empuja la siguiente si quedó por debajo. Con origen 'carga' solo pone
     * los mínimos: no toca los valores de una guía ya guardada.
     * Las mismas reglas se validan en el servidor (GuiaRemisionRules).
     */
    window.GR_ajustarFechas = function (origen) {
        const emision = document.getElementById('gr-fecha-emision');
        const salida  = document.getElementById('gr-fecha-inicio');
        const llegada = document.getElementById('gr-fecha-fin');
        if (!emision || !salida || !llegada) return;

        const soloMinimos = origen === 'carga';

        if (emision.value) {
            salida.min = emision.value;
            if (!soloMinimos && salida.value && salida.value < emision.value) {
                salida.value = emision.value;
            }
        }
        if (salida.value) {
            llegada.min = salida.value;
            if (!soloMinimos && llegada.value && llegada.value < salida.value) {
                llegada.value = salida.value;
            }
        }
    };

    /**
     * Autocompletado "suave": escribe `valor` en el campo solo si está vacío o si
     * su contenido actual es el que puso este mismo mecanismo (data-auto). Así un
     * texto escrito a mano por el usuario nunca se pisa, pero al cambiar de
     * cliente o de serie el valor propuesto sí se actualiza.
     */
    function GR_setAuto(id, valor) {
        const el = document.getElementById(id);
        if (!el) return;
        valor = (valor || '').toString().trim();
        if (el.value.trim() === '' || el.value === el.dataset.auto) {
            el.value = valor;
            if (valor) el.dataset.auto = valor; else delete el.dataset.auto;
        }
    }

    /** Dirección del establecimiento de la serie elegida (data-direccion del <option>). */
    window.GR_direccionEstablecimiento = function () {
        const sel = document.getElementById('gr-serie');
        const opt = sel?.selectedOptions?.[0];
        if (!opt) return '';
        if (opt.dataset.direccion) return opt.dataset.direccion;
        if (window.GR_establecimientos && opt.dataset.idEst) {
            const est = window.GR_establecimientos.find(e => parseInt(e.id) === parseInt(opt.dataset.idEst));
            if (est) return est.direccion || '';
        }
        return '';
    };

    /**
     * Defaults de una guía NUEVA (módulo de guías y desde Facturas de Venta):
     *   motivo = VENTA, punto de partida = dirección del establecimiento.
     * Destino y ruta se completan al elegir el cliente (GR_seleccionarCliente).
     */
    window.GR_aplicarDefaultsNueva = function () {
        GR_setAuto('gr-motivo', 'VENTA');
        GR_setAuto('gr-partida', window.GR_direccionEstablecimiento());
    };

    window.GR_actualizarSecuencial = function () {
        // Al cambiar de serie en una guía nueva, el punto de partida sigue al establecimiento.
        if (!idActual) GR_setAuto('gr-partida', window.GR_direccionEstablecimiento());
        if (bloquearSecuencial) return;
        const sel = document.getElementById('gr-serie');
        const idPunto = sel?.value;
        if (!idPunto) return;
        const inputSec = document.getElementById('gr-secuencial');
        if (inputSec) inputSec.placeholder = 'Cargando...';
        fetch(urlBaseGR + '/get-secuencial-ajax?id_punto_emision=' + idPunto)
            .then(r => r.json())
            .then(d => {
                if (d.ok && inputSec) {
                    inputSec.value = d.formateado;
                    inputSec.placeholder = '000000001';
                    // Números que el SRI tiene recibidos/autorizados de guías eliminadas: se
                    // saltaron, y el aviso lo explica (y deja restaurarlas al superadmin).
                }
            });
    };


    window.GR_formatearNumDoc = function (input) {
        let v = input.value.replace(/\D/g, '').slice(0, 15);
        if (v.length > 6) v = v.slice(0,3) + '-' + v.slice(3,6) + '-' + v.slice(6);
        else if (v.length > 3) v = v.slice(0,3) + '-' + v.slice(3);
        input.value = v;
    };

    window.GR_buscarFacturaSustento = function (q) {
        const tipo = document.getElementById('gr-cod-doc-sustento').value;
        if (tipo !== '01') { window.GR_formatearNumDoc(document.getElementById('gr-num-doc-sustento')); return; }
        
        clearTimeout(timerFactura);
        const div = document.getElementById('gr-dropdown-factura');
        if (q.length < 3) { div.style.display = 'none'; return; }

        timerFactura = setTimeout(() => {
            fetch(urlBaseGR + '/get-facturas-ajax?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(d => {
                    if (!d.ok || d.data.length === 0) { div.style.display = 'none'; return; }
                    let h = '';
                    d.data.forEach(f => {
                        const num = `${f.establecimiento}-${f.punto_emision}-${f.secuencial}`;
                        h += `<div class="p-2 border-bottom hover-bg-light cursor-pointer" onclick="GR_seleccionarFacturaSustento(${f.id}, '${num}')">
                                <div class="fw-bold small">${num}</div>
                                <div class="text-muted" style="font-size:0.7rem">${f.cliente_nombre}</div>
                              </div>`;
                    });
                    div.innerHTML = h;
                    div.style.display = 'block';
                });
        }, 300);
    };

    window.GR_seleccionarFacturaSustento = function (id, num) {
        const inputNum = document.getElementById('gr-num-doc-sustento');
        if (inputNum) inputNum.value = num;
        const dd = document.getElementById('gr-dropdown-factura');
        if (dd) dd.style.display = 'none';

        fetch(urlBaseGR + '/get-detalle-factura-ajax?id=' + id)
            .then(r => r.json())
            .then(d => {
                if (!d.ok) {
                    Swal.fire({ icon: 'error', title: 'No se pudo cargar la factura', text: d.mensaje || 'Intente nuevamente.' });
                    return;
                }
                const cab = d.cabecera;

                // 1. Cargar Productos primero: si algún paso de autocompletado
                // más abajo falla, los ítems ya quedaron agregados igual.
                document.getElementById('gr-tbody-detalle').innerHTML = '';
                (d.detalles || []).forEach(det => {
                    window.GR_agregarLinea({
                        id_producto: det.id_producto,
                        codigo_principal: det.producto_codigo || det.codigo_principal || "",
                        descripcion: det.producto_nombre,
                        cantidad: det.cantidad
                    });
                });
                window.GR_actualizarNumeracion();
                if (!(d.detalles || []).length) {
                    Swal.fire({ toast: true, position: 'top-end', icon: 'warning',
                        title: 'Esa factura no tiene líneas de detalle para agregar.',
                        showConfirmButton: false, timer: 3500, timerProgressBar: true });
                }

                try {
                    // 0. Datos del documento de sustento (van al XML y al RIDE)
                    const selCod = document.getElementById('gr-cod-doc-sustento');
                    if (selCod) selCod.value = '01'; // factura
                    const inpFechaSust = document.getElementById('gr-fecha-doc-sustento');
                    if (inpFechaSust) inpFechaSust.value = (cab.fecha_emision || '').substring(0, 10);
                    const inpAutSust = document.getElementById('gr-num-aut-doc-sustento');
                    if (inpAutSust) inpAutSust.value = cab.numero_autorizacion || cab.clave_acceso || '';

                    // 2. Autocompletar Cliente (RUC + correo). Actualiza también la línea
                    // "Correo Destinatario" de Información Adicional (ver GR_seleccionarCliente).
                    window.GR_seleccionarCliente(cab.id_cliente, cab.cliente_nombre, cab.cliente_ruc, cab.cliente_direccion || '', cab.cliente_email || '');

                    // 3. Origen (dirección del establecimiento de la serie)
                    GR_setAuto('gr-partida', window.GR_direccionEstablecimiento());

                    // 4. Destino y ruta (dirección del cliente) — GR_seleccionarCliente ya
                    //    los propuso; se reafirman por si el cliente no traía dirección.
                    GR_setAuto('gr-destino', cab.cliente_direccion || '');
                    GR_setAuto('gr-ruta',    cab.cliente_direccion || '');

                    // 5. Motivo: VENTA
                    GR_setAuto('gr-motivo', 'VENTA');

                    // 6. Cód. est. destino: 001
                    document.getElementById('gr-cod-est-destino').value = '001';
                } catch (e) {
                    console.error('GR_seleccionarFacturaSustento: error al autocompletar datos de la factura', e);
                }
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'No se pudo cargar el detalle de la factura.' });
            });
    };

    /**
     * Crea o actualiza (por nombre) una fila en la tabla de Información
     * Adicional. Reutiliza la primera fila vacía si existe, para no dejar
     * líneas en blanco sueltas cuando se autocompleta desde una factura.
     */
    window.GR_upsertAdicional = function (nombre, valor) {
        const tbody = document.getElementById('gr-tbody-adicional');
        if (!tbody) return;

        // Ya existe la fila (p. ej. "Correo Destinatario" de un cliente anterior):
        // solo actualizar su valor, incluso a vacío si el nuevo cliente no tiene
        // correo — así no queda desactualizada al cambiar de cliente.
        const existente = Array.from(tbody.querySelectorAll('tr.row-adicional')).find(tr =>
            (tr.querySelector('.input-adic-nombre')?.value.trim().toLowerCase() || '') === nombre.toLowerCase());
        if (existente) {
            const inputValor = existente.querySelector('.input-adic-valor');
            if (inputValor) inputValor.value = valor || '';
            return;
        }

        if (!valor) return; // Sin valor y sin fila previa: no crear una fila vacía de más.

        // Reusar la primera fila totalmente vacía (la que deja GR_asegurarLineaAdicional)
        // para no acumular filas sueltas; se crea vía GR_agregarAdicionalLinea para que
        // aplique la protección de filas de sistema (sin botón de eliminar).
        const vacia = Array.from(tbody.querySelectorAll('tr.row-adicional')).find(tr =>
            !(tr.querySelector('.input-adic-nombre')?.value.trim()) && !(tr.querySelector('.input-adic-valor')?.value.trim()));
        if (vacia) vacia.remove();

        window.GR_agregarAdicionalLinea({ nombre, valor });
        window.GR_asegurarLineaAdicional();
    };

    window.GR_buscarTransportista = function (q) {
        clearTimeout(timerTransp);
        const dd = document.getElementById('gr-dropdown-transportista');
        if (q.length < 2) { dd.style.display = 'none'; return; }
        timerTransp = setTimeout(() => {
            fetch(urlBaseGR + '/get-transportistas-ajax?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(d => {
                    if (!d.ok || !d.data.length) { dd.style.display = 'none'; return; }
                    dd.innerHTML = d.data.map(t =>
                        `<div class="p-2 border-bottom" style="cursor:pointer"
                              onmousedown="GR_seleccionarTransportista(${t.id},'${GR_esc(t.nombre)}','${GR_esc(t.identificacion||'')}','${GR_esc(t.placa||'')}','${GR_esc(t.email||'')}')">
                            <strong>${t.nombre}</strong> <small class="text-muted ms-2">${t.identificacion||''}</small>
                            ${t.placa ? `<span class="badge bg-primary bg-opacity-10 text-primary ms-2">${t.placa}</span>` : ''}
                        </div>`
                    ).join('');
                    dd.style.display = 'block';
                });
        }, 250);
    };

    window.GR_seleccionarTransportista = function (id, nombre, identificacion, placa, email) {
        document.getElementById('gr-id-transportista').value    = id;
        document.getElementById('gr-search-transportista').value = nombre;
        if (placa && !document.getElementById('gr-placa').value) document.getElementById('gr-placa').value = placa;
        document.getElementById('gr-lbl-transp-id').textContent    = identificacion;
        document.getElementById('gr-lbl-transp-placa').textContent = placa;
        document.getElementById('gr-lbl-transp-email').textContent = email || '';
        document.getElementById('gr-info-transportista').classList.remove('d-none');
        document.getElementById('gr-dropdown-transportista').style.display = 'none';
    };

    window.GR_buscarCliente = function (q) {
        clearTimeout(timerCliente);
        const dd = document.getElementById('gr-dropdown-cliente');
        if (q.length < 2) { dd.style.display = 'none'; return; }
        timerCliente = setTimeout(() => {
            fetch(urlBaseGR + '/get-clientes-ajax?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(d => {
                    if (!d.ok || !d.data.length) { dd.style.display = 'none'; return; }
                    dd.innerHTML = d.data.map(c =>
                        `<div class="p-2 border-bottom" style="cursor:pointer"
                              onmousedown="GR_seleccionarCliente(${c.id},'${GR_esc(c.nombre)}','${GR_esc(c.identificacion||'')}','${GR_esc(c.direccion||'')}','${GR_esc(c.email||'')}')">
                            <strong>${c.nombre}</strong> <small class="text-muted ms-2">${c.identificacion||''}</small>
                        </div>`
                    ).join('');
                    dd.style.display = 'block';
                });
        }, 250);
    };

    window.GR_seleccionarCliente = function (id, nombre, identificacion, direccion, email) {
        document.getElementById('gr-id-cliente').value    = id;
        document.getElementById('gr-search-cliente').value = nombre;
        document.getElementById('gr-lbl-cliente-ruc').textContent = identificacion;
        document.getElementById('gr-lbl-cliente-direccion').textContent = direccion;
        document.getElementById('gr-info-cliente').classList.remove('d-none');
        // Destino y ruta = dirección del cliente (solo si el usuario no escribió otra cosa).
        GR_setAuto('gr-destino', direccion || '');
        GR_setAuto('gr-ruta',    direccion || '');
        document.getElementById('gr-dropdown-cliente').style.display = 'none';

        // Campos de la pestaña SRI (usados como default al "Enviar por correo"): solo se
        // llenaban al cargar el documento; si se cambiaba el cliente en la misma edición
        // quedaban con los datos del cliente anterior.
        const elCorreoSri = document.getElementById('gr-sri-correo-cliente');
        if (elCorreoSri) elCorreoSri.value = email || '';
        const elIdentifSri = document.getElementById('gr-sri-identificacion-cliente');
        if (elIdentifSri) elIdentifSri.value = identificacion || '';

        // Información Adicional: el correo del destinatario se mantiene
        // sincronizado con el cliente actual, sin importar por dónde se
        // seleccionó (búsqueda manual o factura de sustento).
        if (typeof window.GR_upsertAdicional === 'function') {
            window.GR_upsertAdicional('Correo Destinatario', email || '');
        }
    };

    window.GR_agregarLinea = function (data) {
        const esBorrador = estadoActual === 'borrador';
        const tbody = document.getElementById('gr-tbody-detalle');
        if (!tbody) return;
        const tr = document.createElement('tr');
        tr.className = 'row-detalle';
        const ro = esBorrador ? '' : 'disabled';
        tr.innerHTML = `
            <td class="p-0 text-center align-middle" style="width:36px;font-size:.78rem;color:#6c757d"></td>
            <td class="p-0" style="width:110px">
                <input type="hidden" class="input-id-producto" value="${data?.id_producto || ''}">
                <input type="text" class="input-detalle input-codigo" placeholder="Código" value="${GR_esc(data?.codigo_principal||'')}" ${ro}>
            </td>
            <td class="p-0 position-relative">
                <input type="text" class="input-detalle input-descripcion fw-medium" placeholder="Buscar o escribir descripción..." style="text-transform:uppercase" value="${GR_esc(data?.descripcion||'')}" ${ro}>
                <div class="dropdown-gr-inline position-absolute bg-white border rounded shadow-sm" style="display:none;max-height:200px;overflow-y:auto;top:100%;left:0;width:100%;z-index:2100"></div>
            </td>
            <td class="p-0" style="width:110px">
                <input type="number" class="input-detalle text-end input-cantidad" step="any" min="0.000001" value="${GR_formatearCantidad(data?.cantidad)}" ${ro}>
            </td>
            <td class="p-0 text-center align-middle" style="width:36px">
                ${esBorrador ? `<button type="button" class="btn btn-link p-0 text-danger shadow-none border-0 remove-row-gr"
                    onclick="this.closest('tr').remove(); GR_actualizarNumeracion();" title="Quitar">
                    <i class="bi bi-trash3" style="font-size:.8rem"></i></button>` : ''}
            </td>`;
        tbody.appendChild(tr);

        if (esBorrador) {
            const inputDesc = tr.querySelector('.input-descripcion');
            const dropdown  = tr.querySelector('.dropdown-gr-inline');

            inputDesc.addEventListener('input', function() {
                const q = this.value.trim();
                clearTimeout(timerProdInline);
                if (q.length < 2) { dropdown.style.display = 'none'; return; }
                timerProdInline = setTimeout(() => {
                    fetch(urlBaseGR + '/get-productos-ajax?q=' + encodeURIComponent(q))
                        .then(r => r.json())
                        .then(res => {
                            if (!res.ok || !res.data.length) { dropdown.style.display = 'none'; return; }
                            dropdown.innerHTML = res.data.map((p, idx) =>
                                `<div class="p-2 border-bottom" style="cursor:pointer;font-size:.82rem" data-idx="${idx}">
                                    <strong>${p.nombre}</strong>${p.codigo ? `<small class="text-muted ms-2">[${p.codigo}]</small>` : ''}
                                 </div>`
                            ).join('');
                            dropdown.style.display = 'block';
                            dropdown.querySelectorAll('div[data-idx]').forEach(div => {
                                div.addEventListener('mousedown', e => {
                                    e.preventDefault();
                                    const p = res.data[parseInt(div.dataset.idx)];
                                    tr.querySelector('.input-id-producto').value = p.id;
                                    tr.querySelector('.input-codigo').value = p.codigo || '';
                                    inputDesc.value = p.nombre.toUpperCase();
                                    dropdown.style.display = 'none';
                                    tr.querySelector('.input-cantidad').focus();
                                });
                            });
                        });
                }, 250);
            });

            inputDesc.addEventListener('blur', () => {
                setTimeout(() => { dropdown.style.display = 'none'; }, 200);
            });

            if (!data) setTimeout(() => inputDesc.focus(), 30);
        }

        window.GR_actualizarNumeracion();
    };

    window.GR_actualizarNumeracion = function () {
        document.querySelectorAll('#gr-tbody-detalle tr.row-detalle').forEach((tr, i) => {
            const c = tr.querySelector('td:first-child');
            if (c) c.textContent = i + 1;
        });
        const cntEl = document.getElementById('gr-count-items');
        if (cntEl) cntEl.textContent = document.querySelectorAll('#gr-tbody-detalle tr.row-detalle').length;
    };

    // Líneas de sistema: no se pueden borrar ni renombrar desde la UI.
    const GR_ADIC_PROTEGIDOS = ['correo destinatario', 'ruc proveedor'];

    window.GR_agregarAdicionalLinea = function (data) {
        const esBorrador = estadoActual === 'borrador';
        const tbody = document.getElementById('gr-tbody-adicional');
        if (!tbody) return;
        const tr = document.createElement('tr');
        tr.className = 'row-adicional';
        const ro = esBorrador ? '' : 'disabled';

        // Manejar tanto objeto {nombre, valor} como pasar nombre y valor como argumentos (legacy)
        let n = '', v = '';
        if (typeof data === 'object') { n = data.nombre || ''; v = data.valor || ''; }
        else if (arguments.length >= 1) { n = arguments[0] || ''; v = arguments[1] || ''; }

        const esProtegido = GR_ADIC_PROTEGIDOS.includes(n.trim().toLowerCase());
        if (esProtegido) tr.classList.add('row-adicional-protegida');
        // Guía bloqueada → disabled (mismo aspecto que FV); línea de sistema en
        // borrador → solo readonly (se puede seguir editando el valor, no el nombre).
        const roNombre = ro || (esProtegido ? 'readonly' : '');

        tr.innerHTML = `
            <td class="p-0">
                <input type="text" class="form-control form-control-sm border-0 bg-transparent input-adic-nombre"
                    style="padding:0 4px;height:20px;font-size:0.78rem;" placeholder="Nombre..." maxlength="30"
                    value="${GR_esc(n)}" ${roNombre}>
            </td>
            <td class="p-0">
                <input type="text" class="form-control form-control-sm border-0 bg-transparent input-adic-valor"
                    style="padding:0 4px;height:20px;font-size:0.78rem;" placeholder="Valor..." maxlength="300"
                    value="${GR_esc(v)}" ${ro}>
            </td>
            <td class="p-0 text-center pe-1">
                ${esProtegido
                    ? `<i class="bi bi-lock-fill text-muted" style="font-size:.72rem" title="Campo del sistema: no se puede eliminar"></i>`
                    : (esBorrador ? `<button type="button" class="btn btn-link btn-sm p-0 m-0 text-danger shadow-none"
                    onclick="this.closest('tr').remove();" title="Quitar">
                    <i class="bi bi-x-circle-fill"></i></button>` : '')}
            </td>`;
        tbody.appendChild(tr);
        if (!n && esBorrador && !suprimirFocoAdic) tr.querySelector('.input-adic-nombre').focus();
    };

    /**
     * Deja siempre una línea vacía lista para escribir en Información Adicional.
     * No hace nada si ya hay filas o si la guía no se puede editar.
     */
    window.GR_asegurarLineaAdicional = function () {
        if (estadoActual !== 'borrador') return;
        const tbody = document.getElementById('gr-tbody-adicional');
        if (!tbody || tbody.querySelector('tr.row-adicional')) return;

        suprimirFocoAdic = true;
        window.GR_agregarAdicionalLinea();
        suprimirFocoAdic = false;
    };

    window.GR_copiarCampoSri = function (inputId) {
        const el = document.getElementById(inputId);
        const val = el ? el.value.trim() : '';
        if (!val) return;
        navigator.clipboard.writeText(val).then(() => {
            const btn = el.nextElementSibling;
            if (btn) {
                const icon = btn.querySelector('i');
                if (icon) { icon.classList.replace('bi-clipboard', 'bi-clipboard-check'); btn.classList.replace('btn-outline-secondary', 'btn-outline-success'); }
                setTimeout(() => {
                    if (icon) { icon.classList.replace('bi-clipboard-check', 'bi-clipboard'); btn.classList.replace('btn-outline-success', 'btn-outline-secondary'); }
                }, 2000);
            }
        }).catch(() => { if (el) { el.select(); document.execCommand('copy'); } });
    };
    window.GR_copiarClaveAcceso = function () { window.GR_copiarCampoSri('gr-sri-clave-acceso'); };

    window.GR_recolectarDetalles = function () {
        const detalles = [];
        document.querySelectorAll('#gr-tbody-detalle tr.row-detalle').forEach(tr => {
            const desc = tr.querySelector('.input-descripcion')?.value.trim();
            if (!desc) return;
            detalles.push({
                id_producto:      tr.querySelector('.input-id-producto')?.value || null,
                codigo_principal: tr.querySelector('.input-codigo')?.value.trim() || '',
                codigo_auxiliar:  '',
                descripcion:      desc.toUpperCase(),
                cantidad:         parseFloat(tr.querySelector('.input-cantidad')?.value) || 1,
            });
        });
        return detalles;
    };

    window.GR_recolectarAdicionales = function () {
        const adicionales = [];
        document.querySelectorAll('#gr-tbody-adicional tr.row-adicional').forEach(tr => {
            const nombre = tr.querySelector('.input-adic-nombre')?.value.trim();
            const valor  = tr.querySelector('.input-adic-valor')?.value.trim();
            if (nombre && valor) adicionales.push({ nombre, valor });
        });
        return adicionales;
    };

    window.GR_guardar = function () {
        const serieEl  = document.getElementById('gr-serie');
        const serieOpt = serieEl?.options[serieEl?.selectedIndex];

        const payload = {
            id:                              document.getElementById('gr-id').value || null,
            id_establecimiento:              serieOpt?.dataset?.idEst   || '',
            id_punto_emision:                serieEl?.value             || '',
            establecimiento:                 serieOpt?.dataset?.codEst  || '001',
            punto_emision:                   serieOpt?.dataset?.codPunto|| '001',
            secuencial:                      document.getElementById('gr-secuencial').value,
            fecha_emision:                   document.getElementById('gr-fecha-emision').value,
            id_cliente:                      document.getElementById('gr-id-cliente').value,
            id_transportista:                document.getElementById('gr-id-transportista').value,
            placa:                           document.getElementById('gr-placa').value,
            fecha_inicio_transporte:         document.getElementById('gr-fecha-inicio').value,
            fecha_fin_transporte:            document.getElementById('gr-fecha-fin').value,
            motivo_traslado:                 document.getElementById('gr-motivo').value,
            direccion_partida:               document.getElementById('gr-partida').value,
            direccion_destino:               document.getElementById('gr-destino').value,
            ruta:                            document.getElementById('gr-ruta').value,
            cod_doc_sustento:                document.getElementById('gr-cod-doc-sustento').value,
            num_doc_sustento:                document.getElementById('gr-num-doc-sustento').value,
            num_autorizacion_doc_sustento:   document.getElementById('gr-num-aut-doc-sustento').value,
            fecha_emision_doc_sustento:      document.getElementById('gr-fecha-doc-sustento').value,
            doc_aduanero_unico:              document.getElementById('gr-doc-aduanero').value,
            cod_establecimiento_destino:     document.getElementById('gr-cod-est-destino').value,
            // tipo_ambiente y tipo_emision los pone el backend desde la empresa:
            // van dentro de la clave de acceso y no puede fijarlos el formulario.
            estado:                          'borrador',
            detalles:                        window.GR_recolectarDetalles(),
            adicionales:                     window.GR_recolectarAdicionales(),
        };

        const errSustento = grErrorSustento();
        if (errSustento) {
            grAvisoCampo('warning', 'Documento de sustento', errSustento, grCampoPorMensaje(errSustento));
            return;
        }

        // Campo obligatorio vacío: se avisa aquí y el cursor queda en ese campo.
        const faltante = grCampoFaltante();
        if (faltante) {
            grAvisoCampo('warning', 'Falta completar un campo', faltante.mensaje, faltante.el);
            return;
        }

        const btn = document.getElementById('btn-gr-guardar');
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Guardando...'; }

        fetch(urlBaseGR + '/guardar-ajax', {
            method:  'POST',
            headers: { 'Content-Type': 'application/json' },
            body:    JSON.stringify(payload),
        })
        .then(r => r.json())
        .then(d => {
            const liberarBoton = () => { if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Guardar'; } };
            if (d.ok) {
                // Capturar antes de recargar (el reload resetea gr-id).
                const idPrevio   = parseInt(document.getElementById('gr-id')?.value || '0');
                const idGuardado = parseInt(d.id) || idPrevio;
                window.GR_eliminarRespaldo();

                // NO se cierra el modal: el usuario lo cierra a mano (para corregir
                // fecha y reenviar al SRI sin reabrir). Refrescar y recargar en edición.
                if (typeof window.GR_cargar === 'function') window.GR_cargar(window.GR_page || 1);
                if (d.secuencial_reasignado) {
                    // Otra persona usó el número que mostraba la pantalla: se guardó con el siguiente libre.
                    Swal.fire({ icon: 'info', title: 'Guía guardada con otro número', text: d.mensaje, target: document.getElementById('modalGuiaRemision') });
                } else {
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: d.mensaje || 'Guardado', showConfirmButton: false, timer: 2500, timerProgressBar: true });
                }
                if (idGuardado > 0 && typeof window.GR_abrirEditar === 'function') {
                    // El botón se libera cuando la guía ya está cargada con su id: mientras
                    // GR_resetModal deja gr-id vacío, un clic en Guardar crearía otra guía.
                    Promise.resolve(window.GR_abrirEditar({ id: idGuardado })).then(liberarBoton, () => {
                        // Sin recarga: se deja puesto su id para que el siguiente Guardar la ACTUALICE.
                        document.getElementById('gr-id').value = idGuardado;
                        idActual = idGuardado;
                        liberarBoton();
                        Swal.fire({ icon: 'warning', title: 'Guía guardada', text: 'La guía se registró, pero no se pudo volver a abrir. Ábrala desde el listado.' });
                    });
                } else {
                    liberarBoton();
                }
            } else {
                liberarBoton();
                // Si el servidor rechaza por un campo, el cursor queda en ese campo.
                grAvisoCampo('error', 'Error al guardar', d.mensaje || 'Error al guardar.', grCampoPorMensaje(d.mensaje));
            }
        })
        .catch(() => {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Guardar'; }
            Swal.fire({ icon: 'error', title: 'Error de Conexión', text: 'No se pudo conectar con el servidor. Intente nuevamente.' });
        });
    };

    window.GR_eliminar = async function () {
        if (!idActual) return;
        const conf = await Swal.fire({
            icon: 'warning',
            title: '¿Eliminar guía?',
            text: 'Esta acción no se puede deshacer.',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar',
        });
        if (!conf.isConfirmed) return;
        fetch(urlBaseGR + '/eliminar-ajax', {
            method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'id=' + idActual,
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                const modalEl = document.getElementById('modalGuiaRemision');
                if (modalEl) bootstrap.Modal.getInstance(modalEl).hide();
                if (typeof window.GR_cargar === 'function') window.GR_cargar(1);
                Swal.fire({ icon: 'success', title: 'Eliminado', text: d.mensaje, timer: 2000, showConfirmButton: false });
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: d.mensaje });
            }
        });
    };

    function grFechaLimiteAnulacion(fechaEmision) {
        const [y, m] = fechaEmision.split('-').map(Number);
        const mesLimite  = m === 12 ? 0 : m;
        const anioLimite = m === 12 ? y + 1 : y;
        let limite = new Date(anioLimite, mesLimite, 7);
        if (limite.getDay() === 6) limite.setDate(9); // sábado → lunes
        if (limite.getDay() === 0) limite.setDate(8); // domingo → lunes
        return limite;
    }

    window.GR_anular = async function () {
        if (!idActual) return;

        // ── Regla: Plazo del día 7 del mes siguiente ─────────────────────────
        if (window.GR_FECHA_EMISION) {
            const hoy = new Date();
            hoy.setHours(0, 0, 0, 0);
            const limiteAnulacion = grFechaLimiteAnulacion(window.GR_FECHA_EMISION);
            limiteAnulacion.setHours(23, 59, 59, 999);

            if (hoy > limiteAnulacion) {
                const fmtLimite = limiteAnulacion.toLocaleDateString('es-EC', { day: '2-digit', month: '2-digit', year: 'numeric' });
                await Swal.fire({
                    icon: 'error',
                    title: 'Fuera de plazo',
                    html: `El plazo para anular esta guía de remisión venció el <strong>${fmtLimite}</strong>.<br>
                           <small class="text-muted">El SRI permite anular hasta el día 7 del mes siguiente a la emisión<br>
                           (o el siguiente día hábil si cae en fin de semana).</small>`,
                    confirmButtonText: 'Entendido',
                    confirmButtonColor: '#dc3545'
                });
                return;
            }
        }

        const conf = await Swal.fire({
            icon: 'warning',
            title: '¿Anular guía de remisión?',
            text: 'La guía quedará marcada como anulada y no podrá editarse. No se puede revertir.',
            showCancelButton: true,
            confirmButtonColor: '#f59e0b',
            cancelButtonColor: '#6c757d',
            confirmButtonText: '<i class="bi bi-slash-circle me-2"></i>Sí, anular',
            cancelButtonText: 'Cancelar',
            reverseButtons: true
        });
        if (!conf.isConfirmed) return;

        const btn = document.getElementById('btn-gr-anular');
        const btnOrigHtml = btn?.innerHTML;
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Anulando...'; }

        try {
            const r = await fetch(urlBaseGR + '/anular-ajax', {
                method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'id=' + idActual,
            });
            const d = await r.json();
            if (d.ok) {
                const modalEl = document.getElementById('modalGuiaRemision');
                if (modalEl) bootstrap.Modal.getInstance(modalEl).hide();
                if (typeof window.GR_cargar === 'function') window.GR_cargar(window.GR_page || 1);
                Swal.fire({ icon: 'success', title: 'Anulada', text: d.mensaje, timer: 2000, showConfirmButton: false });
            } else {
                Swal.fire({ icon: 'error', title: 'Error', text: d.mensaje });
            }
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'Intente nuevamente.', confirmButtonColor: '#d33' });
        } finally {
            if (btn) { btn.disabled = false; btn.innerHTML = btnOrigHtml; }
        }
    };

    window.GR_enviarSri = async function () {
        if (!idActual) return;
        // Números anteriores de la serie sin autorizar: se avisa antes de enviar (app.js).
        if (!(await CMG_confirmarSecuencialesAnteriores('modulos/guias_remision', idActual))) return;
        const conf = await Swal.fire({
            icon: 'question',
            title: 'Enviar al SRI',
            text: '¿Desea enviar esta guía al SRI para autorización electrónica?',
            showCancelButton: true,
            confirmButtonColor: '#0d6efd',
            cancelButtonColor: '#6c757d',
            confirmButtonText: 'Sí, enviar',
            cancelButtonText: 'Cancelar',
        });
        if (!conf.isConfirmed) return;
        const btn = document.getElementById('btn-gr-enviar-sri');
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Enviando...'; }

        // El envío firma el XML, lo entrega al SRI y espera la autorización: son
        // varios segundos, así que se avisa que el proceso está en curso.
        CMG_sriEsperando(); // cuenta regresiva del tiempo máximo + "Seguir en segundo plano" (app.js)

        fetch(urlBaseGR + '/enviar-sri-ajax', {
            method: 'POST', headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'id=' + idActual,
        })
        .then(r => r.json())
        .then(d => {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-cloud-arrow-up me-1"></i>Enviar al SRI'; }
            if (d.ok) {
                if (typeof window.GR_cargar === 'function') window.GR_cargar(window.GR_page || 1);
                const modalEl = document.getElementById('modalGuiaRemision');
                if (modalEl) bootstrap.Modal.getInstance(modalEl).hide();
                Swal.fire({ icon: 'success', title: 'Autorizado', text: 'Comprobante autorizado por el SRI.', timer: 2500, showConfirmButton: false });
            } else {
                // Código, mensaje e información adicional de cada error: la causa
                // real suele venir en la información adicional del SRI.
                const errores = grListaErroresSri(d.errores, '0.85rem');
                const enProceso = d.estado === 'en_procesamiento';
                Swal.fire({
                    icon: enProceso ? 'info' : 'error',
                    title: enProceso ? 'En procesamiento' : 'No autorizado',
                    html: `<div>${grEsc(d.mensaje || 'Error al enviar al SRI.')}</div>${errores}`,
                    confirmButtonColor: '#d33',
                    target: document.getElementById('modalGuiaRemision'),
                });
                // El intento queda en el historial de la pestaña SRI: refrescarlo.
                window.GR_cargarHistorialSri(idActual);
                if (typeof window.GR_cargar === 'function') window.GR_cargar(window.GR_page || 1);
            }
        })
        .catch(() => {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="bi bi-cloud-arrow-up me-1"></i>Enviar al SRI'; }
            Swal.fire({ icon: 'error', title: 'Error de Conexión', text: 'No se pudo conectar con el servidor.' });
        });
    };

    // PDF de la guía: pregunta Imprimir / Descargar / Ver.
    window.GR_exportarPdf = function () {
        if (!idActual) return;
        CMG_pdfDocumento(urlBaseGR + '/exportar-pdf-ajax?id=' + idActual);
    };
    // Reenvío manual por correo (mismo flujo que enviarPorCorreo() en Facturas de Venta).
    window.GR_enviarCorreo = async function () {
        if (!idActual) return;
        if (estadoActual !== 'autorizado') {
            Swal.fire({ icon: 'info', title: 'Guía no autorizada', text: 'Solo se puede enviar por correo una guía autorizada por el SRI.', target: document.getElementById('modalGuiaRemision') });
            return;
        }
        const { value: correos, isConfirmed } = await Swal.fire({
            title: 'Enviar por correo',
            input: 'text',
            inputLabel: 'Correos electrónicos (separados por coma o espacio)',
            inputValue: window.GR_CORREOS_DEFAULT || '',
            target: document.getElementById('modalGuiaRemision'),
            showCancelButton: true,
            confirmButtonText: '<i class="bi bi-send me-1"></i> Enviar',
            cancelButtonText: 'Cancelar',
            inputValidator: (value) => { if (!value.trim()) return 'Ingrese al menos un correo.'; },
        });
        if (!isConfirmed) return;

        Swal.fire({
            title: 'Enviando correo...', text: 'Por favor espere', allowOutsideClick: false,
            target: document.getElementById('modalGuiaRemision'),
            didOpen: () => Swal.showLoading(),
        });
        try {
            const fd = new FormData();
            fd.append('id', idActual);
            fd.append('correos', correos);
            const resp = await fetch(urlBaseGR + '/reenviar-correo-ajax', { method: 'POST', body: fd });
            const json = await resp.json();
            if (json.ok) {
                Swal.fire({ icon: 'success', title: '¡Enviado!', text: json.mensaje, timer: 2500, showConfirmButton: false, target: document.getElementById('modalGuiaRemision') });
                if (typeof window.GR_cargar === 'function') window.GR_cargar(window.GR_page || 1);
            } else {
                Swal.fire({ icon: 'error', title: 'No se pudo enviar', text: json.mensaje || 'Error al enviar el correo.', target: document.getElementById('modalGuiaRemision') });
            }
        } catch (e) {
            Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'No se pudo conectar con el servidor.', target: document.getElementById('modalGuiaRemision') });
        }
    };
    window.GR_exportarXml = function () { if (idActual) CMG_descargar(urlBaseGR + '/exportar-xml-ajax?id=' + idActual); };
    window.GR_exportarExcel = function () { if (idActual) CMG_descargar(urlBaseGR + '/exportar-excel-ajax?id=' + idActual); };

    /** Escapa texto que viene del SRI antes de pintarlo como HTML. */
    function grEsc(v) {
        return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    /** "2026-11-26 10:05:03.123" → "26-11-2026 10:05:03" (formato del sistema). */
    function grFechaHora(v) {
        const m = String(v || '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}):(\d{2})/);
        return m ? `${m[3]}-${m[2]}-${m[1]} ${m[4]}:${m[5]}:${m[6]}` : grEsc(v);
    }

    /**
     * Lista de errores/advertencias del SRI (detalle_json del log o `errores` de
     * la respuesta del envío): código, mensaje y la información adicional, que es
     * donde el SRI explica la causa real. Descarta las entradas vacías.
     */
    function grListaErroresSri(errs, tamano) {
        if (!Array.isArray(errs)) return '';
        const items = errs.filter(e => e && (e.mensaje || e.info || e.id));
        if (!items.length) return '';
        return `<ul class="mb-0 ps-3 mt-1 text-start" style="font-size:${tamano || '0.7rem'};">` + items.map(e => {
            const cod  = e.id ? `<strong>[${grEsc(e.id)}]</strong> ` : '';
            const tipo = e.tipo && e.tipo !== 'ERROR' ? ` <span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">${grEsc(e.tipo)}</span>` : '';
            const info = e.info ? `<br><em class="text-muted">${grEsc(e.info)}</em>` : '';
            return `<li>${cod}${grEsc(e.mensaje || '')}${tipo}${info}</li>`;
        }).join('') + '</ul>';
    }

    window.GR_cargarHistorialSri = function (id) {
        const tbody = document.getElementById('gr-sri-tbody-historial');
        if (!tbody || !id) return;
        tbody.innerHTML = '<tr><td colspan="4" class="text-center py-2 text-muted small"><span class="spinner-border spinner-border-sm me-1"></span>Cargando...</td></tr>';

        const accionMap = {
            'enviando':         ['primary', 'bi-cloud-arrow-up',   'Enviando'],
            'recibida':         ['info',    'bi-check-circle',     'Recibida'],
            'devuelta':         ['danger',  'bi-x-circle',         'Devuelta'],
            'autorizado':       ['success', 'bi-patch-check-fill', 'Autorizado'],
            'no_autorizado':    ['danger',  'bi-patch-minus',      'No autorizado'],
            'en_procesamiento': ['warning', 'bi-hourglass-split',  'En proceso'],
            'error':            ['danger',  'bi-exclamation-triangle', 'Error'],
        };

        fetch(urlBaseGR + '/get-historial-sri-ajax?id=' + id)
            .then(r => r.json())
            .then(d => {
                if (!d.ok || !d.data.length) {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-center py-3 text-muted">Sin historial de envíos.</td></tr>';
                    return;
                }
                tbody.innerHTML = d.data.map(l => {
                    const [color, icon, lbl] = accionMap[l.accion] ?? ['secondary', 'bi-question-circle', grEsc(l.accion || '')];
                    const amb = String(l.tipo_ambiente ?? l.ambiente ?? '');
                    const ambLbl = amb === '2'
                        ? '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25" style="font-size:0.65rem;">PRODUCCIÓN</span>'
                        : (amb === '1' ? '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" style="font-size:0.65rem;">PRUEBAS</span>' : '');

                    let detalle = grEsc(l.mensaje || '');
                    if (l.detalle_json) {
                        try { detalle += grListaErroresSri(JSON.parse(l.detalle_json)); } catch (e) {}
                    }
                    if (l.numero_autorizacion && l.accion === 'autorizado') {
                        detalle += `<div class="font-monospace mt-1" style="font-size:0.65rem;word-break:break-all;">${grEsc(l.numero_autorizacion)}</div>`;
                    }

                    return `<tr>
                        <td class="ps-2 py-1 text-nowrap" style="font-size:0.72rem;">${grFechaHora(l.created_at)}</td>
                        <td class="py-1">${ambLbl}</td>
                        <td class="py-1"><span class="badge bg-${color} bg-opacity-10 text-${color} border border-${color} border-opacity-25" style="font-size:0.65rem;"><i class="bi ${icon} me-1"></i>${lbl}</span></td>
                        <td class="py-1" style="font-size:0.72rem;">${detalle}</td>
                    </tr>`;
                }).join('');
            })
            .catch(() => {
                tbody.innerHTML = '<tr><td colspan="4" class="text-center py-2 text-danger small">Error al cargar el historial.</td></tr>';
            });
    };

    window.GR_cargarDetallesDesdeFactura = function (idFactura) {
        if (!idFactura) return;
        fetch(urlBaseGR + '/get-detalle-factura-ajax?id=' + idFactura)
            .then(r => r.json())
            .then(d => {
                if (!d.ok) return;
                document.getElementById('gr-tbody-detalle').innerHTML = '';
                (d.detalles || []).forEach(det => {
                    window.GR_agregarLinea({
                        id_producto: det.id_producto,
                        codigo_principal: det.producto_codigo || det.codigo_principal || "",
                        descripcion: det.producto_nombre,
                        cantidad: det.cantidad
                    });
                });
                window.GR_actualizarNumeracion();
            });
    };

    // --- Respaldo Local ---
    const GR_STORAGE_KEY = 'gr_borrador';

    window.GR_autoGuardar = function () {
        if (estadoActual !== 'borrador') return;
        const serieEl = document.getElementById('gr-serie');
        const serieOpt = serieEl?.options[serieEl?.selectedIndex];
        const estado = {
            id:                            document.getElementById('gr-id').value || null,
            id_establecimiento:            serieOpt?.dataset?.idEst || '',
            id_punto_emision:              serieEl?.value || '',
            establecimiento:               serieOpt?.dataset?.codEst || '001',
            punto_emision:                 serieOpt?.dataset?.codPunto || '001',
            secuencial:                    document.getElementById('gr-secuencial').value,
            fecha_emision:                 document.getElementById('gr-fecha-emision').value,
            id_cliente:                    document.getElementById('gr-id-cliente').value,
            cliente_nombre:                document.getElementById('gr-search-cliente').value,
            cliente_identificacion:        document.getElementById('gr-lbl-cliente-ruc')?.textContent || '',
            cliente_direccion:             document.getElementById('gr-lbl-cliente-direccion')?.textContent || '',
            id_transportista:              document.getElementById('gr-id-transportista').value,
            transportista_nombre:          document.getElementById('gr-search-transportista').value,
            transportista_identificacion:  document.getElementById('gr-lbl-transp-id')?.textContent || '',
            transportista_email:           document.getElementById('gr-lbl-transp-email')?.textContent || '',
            placa:                         document.getElementById('gr-placa').value,
            fecha_inicio_transporte:       document.getElementById('gr-fecha-inicio').value,
            fecha_fin_transporte:          document.getElementById('gr-fecha-fin').value,
            motivo_traslado:               document.getElementById('gr-motivo').value,
            direccion_partida:             document.getElementById('gr-partida').value,
            direccion_destino:             document.getElementById('gr-destino').value,
            ruta:                          document.getElementById('gr-ruta').value,
            cod_doc_sustento:              document.getElementById('gr-cod-doc-sustento').value,
            num_doc_sustento:              document.getElementById('gr-num-doc-sustento').value,
            fecha_emision_doc_sustento:    document.getElementById('gr-fecha-doc-sustento').value,
            num_autorizacion_doc_sustento: document.getElementById('gr-num-aut-doc-sustento').value,
            doc_aduanero_unico:            document.getElementById('gr-doc-aduanero').value,
            cod_establecimiento_destino:   document.getElementById('gr-cod-est-destino').value,
            detalles:                      window.GR_recolectarDetalles(),
            adicionales:                   window.GR_recolectarAdicionales(),
        };
        // Solo guardar si hay algo significativo
        if (!estado.id_cliente && !estado.detalles.length && !estado.id_transportista) {
            localStorage.removeItem(GR_STORAGE_KEY);
            return;
        }
        localStorage.setItem(GR_STORAGE_KEY, JSON.stringify(estado));
    };

    window.GR_eliminarRespaldo = function () {
        localStorage.removeItem(GR_STORAGE_KEY);
    };

    window.GR_verificarRespaldo = function () {
        const respaldoRaw = localStorage.getItem(GR_STORAGE_KEY);
        if (respaldoRaw && estadoActual === 'borrador' && !document.getElementById('gr-id').value) {
            const data = JSON.parse(respaldoRaw);
            const clienteName = data.cliente_nombre || 'desconocido';
            
            Swal.fire({
                title: 'Guía sin guardar',
                html: `Hay una guía de remisión en borrador del cliente <strong>${clienteName}</strong>. ¿Desea restaurarla?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Sí, restaurar',
                cancelButtonText: 'Nueva guía'
            }).then((result) => {
                if (result.isConfirmed) {
                    window.GR_restaurarRespaldo(data);
                } else if (result.dismiss === Swal.DismissReason.cancel) {
                    window.GR_eliminarRespaldo();
                }
            });
        }
    };

    window.GR_restaurarRespaldo = function (data) {
        if (!data) return;
        if (data.id_punto_emision) document.getElementById('gr-serie').value = data.id_punto_emision;
        document.getElementById('gr-secuencial').value = data.secuencial || '';
        document.getElementById('gr-fecha-emision').value = data.fecha_emision || '';
        window.GR_seleccionarCliente(data.id_cliente, data.cliente_nombre, data.cliente_identificacion, data.cliente_direccion);
        window.GR_seleccionarTransportista(data.id_transportista, data.transportista_nombre, data.transportista_identificacion, data.placa, data.transportista_email);
        document.getElementById('gr-placa').value = data.placa || '';
        document.getElementById('gr-fecha-inicio').value = data.fecha_inicio_transporte || '';
        document.getElementById('gr-fecha-fin').value = data.fecha_fin_transporte || '';
        window.GR_ajustarFechas('carga');
        document.getElementById('gr-motivo').value = data.motivo_traslado || '';
        document.getElementById('gr-partida').value = data.direccion_partida || '';
        document.getElementById('gr-destino').value = data.direccion_destino || '';
        document.getElementById('gr-ruta').value = data.ruta || '';
        document.getElementById('gr-cod-doc-sustento').value = data.cod_doc_sustento ?? '01';
        document.getElementById('gr-num-doc-sustento').value = data.num_doc_sustento || '';
        document.getElementById('gr-fecha-doc-sustento').value = data.fecha_emision_doc_sustento || '';
        document.getElementById('gr-num-aut-doc-sustento').value = data.num_autorizacion_doc_sustento || '';
        document.getElementById('gr-doc-aduanero').value = data.doc_aduanero_unico || '';
        document.getElementById('gr-cod-est-destino').value = data.cod_establecimiento_destino || '';
        document.getElementById('gr-tbody-detalle').innerHTML = '';
        (data.detalles || []).forEach(det => window.GR_agregarLinea(det));
        document.getElementById('gr-tbody-adicional').innerHTML = '';
        (data.adicionales || []).forEach(ad => window.GR_agregarAdicionalLinea(ad));
        window.GR_asegurarLineaAdicional();
        window.GR_actualizarNumeracion();
        window.GR_toggleSustento(false);
    };

    window.GR_registrarAutoGuardado = function () {
        const modal = document.getElementById('modalGuiaRemision');
        if (!modal || modal.dataset.autoGuardadoRegistrado) return;
        modal.dataset.autoGuardadoRegistrado = '1';
        const debounced = (() => {
            let t;
            return () => { clearTimeout(t); t = setTimeout(window.GR_autoGuardar, 800); };
        })();
        modal.addEventListener('input', debounced);
        modal.addEventListener('change', debounced);
    };

    // --- Auxiliares ---
    function GR_esc(s) {
        if (!s) return '';
        return s.toString().replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    // Cantidad con los decimales del establecimiento DE LA SERIE elegida (la config de
    // facturación es por establecimiento); GR_decimalesCantidad queda como respaldo.
    function GR_formatearCantidad(v) {
        const resp = Number.isInteger(window.GR_decimalesCantidad) ? window.GR_decimalesCantidad : 2;
        const dec = typeof window.CMG_decimalesPunto === 'function'
            ? window.CMG_decimalesPunto(document.getElementById('gr-serie')?.value, 'cantidad', resp)
            : resp;
        const n = parseFloat(v);
        return (isNaN(n) ? 1 : n).toFixed(dec);
    }

    // ── Crear cliente / transportista al vuelo desde la barra del modal ──────
    // El modal de cliente (clientes/modal_cliente.php + clientes_modal.js) y el de
    // transportista (transportistas/modal_transportista.php + transportistas_modal.js)
    // los incluye la página que aloja este modal. Al guardar, cada uno dispara un
    // CustomEvent ('clienteGuardado' / 'transportistaGuardado') y aquí se toma el
    // registro nuevo como Destinatario / Transportista de la guía abierta.
    window.GR_abrirCrearCliente = function () {
        if (typeof window.abrirModalClienteCrear === 'function') {
            window.abrirModalClienteCrear();
        } else if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'warning', title: 'No disponible', text: 'El formulario de clientes no se cargó en esta pantalla.' });
        }
    };

    function grModalAbierto() {
        const m = document.getElementById('modalGuiaRemision');
        return !!(m && m.classList.contains('show'));
    }

    document.addEventListener('clienteGuardado', function (e) {
        if (!grModalAbierto() || estadoActual !== 'borrador') return;
        const res = e.detail;
        if (!res || !res.ok || !res.data || !res.data.id) return;
        // El mismo evento se dispara al crear y al editar. Se toma el registro si es
        // nuevo (msg "creado") o si es la ficha del cliente ya seleccionado (para
        // refrescar nombre/dirección); una edición de otro cliente no pisa la guía.
        const idSel   = document.getElementById('gr-id-cliente')?.value || '';
        const esNuevo = res.nuevo === true || /cread/i.test(res.msg || '');
        if (!esNuevo && String(idSel) !== String(res.data.id)) return;
        const c = res.data;
        window.GR_seleccionarCliente(c.id, c.nombre || '', c.identificacion || '', c.direccion || '', c.email || '');
    });

    // app.css fuerza `.modal { z-index:5060 !important }` y `.modal-backdrop { 5055 }`
    // para TODOS los modales, así que un modal abierto encima de otro solo queda
    // delante si va después en el DOM. Cuando Cliente/Transportista se abren desde
    // la guía (y en Facturas de Venta el modal de cliente va ANTES en el DOM), se
    // elevan con inline !important, igual que en proformas/modal_proforma.php.
    const GR_SUBMODALES = ['modalCliente', 'modalTransportista'];
    document.addEventListener('show.bs.modal', function (ev) {
        if (!grModalAbierto() || GR_SUBMODALES.indexOf(ev.target.id) === -1) return;
        ev.target.style.setProperty('z-index', '5080', 'important');
        setTimeout(function () {
            const bds = document.querySelectorAll('.modal-backdrop');
            if (bds.length) bds[bds.length - 1].style.setProperty('z-index', '5075', 'important');
        }, 0);
    });
    document.addEventListener('hidden.bs.modal', function (ev) {
        if (GR_SUBMODALES.indexOf(ev.target.id) === -1) return;
        ev.target.style.removeProperty('z-index');
        // Bootstrap quita modal-open al cerrar cualquier modal; si la guía sigue
        // abierta hay que conservar el bloqueo de scroll de la página.
        if (document.querySelectorAll('.modal.show').length > 0) document.body.classList.add('modal-open');
    });

    document.addEventListener('transportistaGuardado', function (e) {
        if (!grModalAbierto() || estadoActual !== 'borrador') return;
        const res = e.detail;
        if (!res || !res.ok || !res.id || res.nuevo === false) return; // editar no toca la guía
        fetch(urlBaseGR + '/get-transportista-ajax?id=' + encodeURIComponent(res.id))
            .then(r => r.json())
            .then(d => {
                if (d.ok && d.data) {
                    window.GR_seleccionarTransportista(d.data.id, d.data.nombre, d.data.identificacion || '', d.data.placa || '', d.data.email || '');
                }
            })
            .catch(() => {});
    });

    function initGrEvents() {
        ['gr-motivo', 'gr-partida', 'gr-destino', 'gr-ruta', 'gr-placa'].forEach(id => {
            const el = document.getElementById(id);
            if (el) el.addEventListener('input', function () { this.value = this.value.toUpperCase(); });
        });
        const numDoc = document.getElementById('gr-num-doc-sustento');
        if (numDoc) numDoc.addEventListener('input', function() { window.GR_formatearNumDoc(this); });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGrEvents);
    } else {
        initGrEvents();
    }

})(window, document);


