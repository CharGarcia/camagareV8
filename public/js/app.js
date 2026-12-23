/**
 * JavaScript propio del MVC
 */

// Formatea una fecha en YYYY-MM-DD usando el calendario LOCAL del navegador.
// toISOString() nativo usa UTC: en Ecuador (UTC-5) eso adelanta la fecha un día
// a partir de las 19:00. Usar siempre esta función para fechas "de hoy" en inputs.
window.CMG_fechaLocal = function(d) {
    d = d || new Date();
    return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().split('T')[0];
};

// ¿El modal de catálogo (cliente, proveedor, producto…) se abrió ENCIMA de otro modal?
// Es el caso "crear al vuelo" desde un documento (factura, compra, proforma…): al crear
// el registro el modal de catálogo se cierra y el documento lo recibe ya seleccionado por
// el evento '{catalogo}Guardado'. Abierto desde su propio listado no hay otro modal
// debajo y el modal sigue abierto para completar la ficha.
window.CMG_modalSobreOtro = function (modalEl) {
    return [...document.querySelectorAll('.modal.show')].some(m => m !== modalEl);
};

// Dígito verificador de cédula y RUC ecuatorianos. Espejo de
// App\Helpers\DigitoVerificador (si cambia el algoritmo, cambiarlo en los dos).
// Es SOLO un aviso: hay números reales que no superan el algoritmo, así que nunca
// se usa para impedir guardar. Si el SRI encuentra el número, el aviso se retira.
window.CMG_Identificacion = (function () {
    function provinciaValida(n) {
        var p = parseInt(n.substr(0, 2), 10);
        return p >= 1 && (p <= 24 || p === 30);
    }

    function cedulaValida(c) {
        if (!/^\d{10}$/.test(c) || !provinciaValida(c) || +c[2] > 5) return false;
        var suma = 0;
        for (var i = 0; i < 9; i++) {
            var v = +c[i] * (i % 2 === 0 ? 2 : 1);
            suma += v > 9 ? v - 9 : v;
        }
        return (10 - (suma % 10)) % 10 === +c[9];
    }

    function modulo11(n, coef, pos) {
        var suma = 0;
        for (var i = 0; i < coef.length; i++) suma += +n[i] * coef[i];
        var r = suma % 11;
        return (r === 0 ? 0 : 11 - r) === +n[pos];
    }

    function rucValido(r) {
        if (!/^\d{13}$/.test(r) || !provinciaValida(r)) return false;
        var t = +r[2];
        if (t < 6) return cedulaValida(r.substr(0, 10));
        if (t === 6) return modulo11(r, [3, 2, 7, 6, 5, 4, 3, 2], 8);
        if (t === 9) return modulo11(r, [4, 3, 2, 7, 6, 5, 4, 3, 2], 9);
        return false;
    }

    // tipo: 'CEDULA' | 'RUC' (cualquier otro no tiene algoritmo). Devuelve el mensaje o null.
    function aviso(tipo, valor) {
        tipo = String(tipo || '').toUpperCase();
        valor = String(valor || '').trim();
        if (tipo === 'CEDULA' && valor.length === 10 && !cedulaValida(valor)) {
            return 'Cédula incorrecta, revisar.';
        }
        if (tipo === 'RUC' && valor.length === 13 && !rucValido(valor)) {
            return 'RUC incorrecto, revisar.';
        }
        return null;
    }

    // Muestra (o retira, con mensaje null) el aviso ámbar debajo del campo.
    // Crea el contenedor la primera vez: `{id del input}_aviso`.
    function pintarAviso(input, mensaje) {
        if (!input) return;
        var id = input.id + '_aviso';
        var el = document.getElementById(id);
        if (!mensaje) {
            if (el) el.classList.add('d-none');
            return;
        }
        if (!el) {
            el = document.createElement('div');
            el.id = id;
            el.className = 'small text-warning-emphasis mt-1';
            var ancla = input.closest('.input-group') || input;
            ancla.insertAdjacentElement('afterend', el);
        }
        el.innerHTML = '<i class="bi bi-exclamation-triangle-fill me-1"></i>';
        el.appendChild(document.createTextNode(mensaje));
        el.classList.remove('d-none');
    }

    // Aplica el aviso tras la respuesta de consultarSri: si el SRI confirmó el
    // número (ok y sin `source` local) se retira; si respondió "No encontrado", se
    // refuerza. Si el servicio falló (sin conexión, HTTP de error) queda el aviso simple.
    function avisoTrasSri(input, tipo, respuesta) {
        var base = aviso(tipo, input ? input.value : '');
        if (!base) { pintarAviso(input, null); return; }
        if (respuesta && respuesta.ok && !respuesta.source) { pintarAviso(input, null); return; }
        if (respuesta && !respuesta.ok && /no encontrado/i.test(respuesta.error || '')) {
            base += ' El SRI no encontró este número.';
        }
        pintarAviso(input, base);
    }

    return { cedulaValida: cedulaValida, rucValido: rucValido, aviso: aviso, pintarAviso: pintarAviso, avisoTrasSri: avisoTrasSri };
})();

(function() {
    'use strict';
    document.addEventListener('DOMContentLoaded', function() {
        var form = document.getElementById('form-cambiar-empresa');
        var input = document.getElementById('input-empresas');
        var dropdown = document.getElementById('dropdown-empresas');
        if (!form || !input || !dropdown) return;
        var idInput = form.querySelector('input[name="id_empresa"]');
        var rucInput = form.querySelector('input[name="ruc_empresa"]');
        var items = dropdown.querySelectorAll('.cmg-empresas-dropdown-item');

        // PRIMERO: Restaurar empresa desde sessionStorage INMEDIATAMENTE
        // (antes de cualquier otro código que pueda interferir)
        var storedEmpresaId = sessionStorage.getItem('cmg-empresa-id');
        var storedEmpresaText = sessionStorage.getItem('cmg-empresa-text');

        // Si el input está vacío pero hay un valor guardado en sessionStorage, restaurar
        if (input.value.trim() === '' && storedEmpresaText && storedEmpresaId) {
            input.value = storedEmpresaText;
            if (idInput) idInput.value = storedEmpresaId;
            // Buscar el ruc también
            for (var i = 0; i < items.length; i++) {
                if (items[i].getAttribute('data-id') === storedEmpresaId) {
                    if (rucInput && items[i].getAttribute('data-ruc')) {
                        rucInput.value = items[i].getAttribute('data-ruc');
                    }
                    break;
                }
            }
        }

        // FALLBACK AGRESIVO: Si el dropdown está vacío O el input vacío, cargar empresas vía AJAX
        function cargarEmpresasAjax() {
            var baseUrl = (window.CMS_CONFIG && window.CMS_CONFIG.baseUrl) ? window.CMS_CONFIG.baseUrl : '/';
            var url = baseUrl + '/empresa/getEmpresasAsignadasAjax';

            console.log('[CaMaGaRe] Cargando empresas desde AJAX: ' + url);

            fetch(url, {
                method: 'GET',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            })
                .then(function(r) {
                    console.log('[CaMaGaRe] Respuesta AJAX status: ' + r.status);
                    return r.json();
                })
                .then(function(res) {
                    console.log('[CaMaGaRe] Datos AJAX recibidos:', res);

                    if (res.ok && res.empresas && res.empresas.length > 0) {
                        // Limpiar items existentes
                        var itemsExistentes = dropdown.querySelectorAll('.cmg-empresas-dropdown-item');
                        itemsExistentes.forEach(function(item) { item.remove(); });

                        // Reconstruir el dropdown con los datos AJAX
                        res.empresas.forEach(function(emp) {
                            var div = document.createElement('div');
                            div.className = 'cmg-empresas-dropdown-item';
                            div.setAttribute('data-id', emp.id_empresa);
                            div.setAttribute('data-text', emp.texto);
                            div.setAttribute('data-ruc', emp.ruc || '');
                            div.setAttribute('data-razon', emp.razon || '');
                            div.textContent = emp.texto;
                            dropdown.appendChild(div);
                        });

                        console.log('[CaMaGaRe] Dropdown reconstruido con ' + res.empresas.length + ' empresas');

                        // Agregar event listeners a los nuevos items
                        dropdown.querySelectorAll('.cmg-empresas-dropdown-item').forEach(function(item) {
                            item.addEventListener('mousedown', function(e) {
                                e.preventDefault();
                                selectItem(item);
                            });
                        });

                        // Actualizar la referencia a items
                        items = dropdown.querySelectorAll('.cmg-empresas-dropdown-item');

                        // Actualizar botón de favorito después de cargar empresas
                        if (typeof actualizarBtnFavorito === 'function') {
                            actualizarBtnFavorito();
                        }
                    } else {
                        console.warn('[CaMaGaRe] Respuesta AJAX inválida:', res);
                    }
                })
                .catch(function(err) {
                    console.error('[CaMaGaRe] Error al cargar empresas AJAX:', err);
                });
        }

        // Si no hay items en el dropdown, cargar vía AJAX (independientemente de sessionStorage)
        if (items.length === 0) {
            console.log('[CaMaGaRe] Dropdown vacío, cargando empresas vía AJAX');
            cargarEmpresasAjax();
        }
        // Si el input está vacío pero hay sesión guardada, restaurar y cargar AJAX si es necesario
        else if (input.value.trim() === '' && storedEmpresaId) {
            console.log('[CaMaGaRe] Input vacío pero hay sesión, restaurando...');
            input.value = storedEmpresaText;
            if (idInput) idInput.value = storedEmpresaId;
        }

        var isOpening = false;

        function showDropdown() {
            isOpening = true;
            var portal = document.getElementById('cmg-dropdown-portal');
            (portal || document.body).appendChild(dropdown);
            var rect = input.getBoundingClientRect();
            dropdown.style.left = rect.left + 'px';
            dropdown.style.top = (rect.bottom + 2) + 'px';
            dropdown.style.width = rect.width + 'px';
            // Asegurar que el dropdown tenga el z-index más alto
            dropdown.style.zIndex = '99999';
            dropdown.style.position = 'fixed';
            dropdown.classList.add('cmg-empresas-dropdown-open');

            filterItems(true);
            input.select();

            setTimeout(function() {
                isOpening = false;
            }, 300);
        }
        function hideDropdown() {
            dropdown.classList.remove('cmg-empresas-dropdown-open');
            form.appendChild(dropdown);
        }
        function filterItems(ignoreQuery) {
            var query = (input.value || '').trim().toLowerCase();
            var q = ignoreQuery ? '' : query;

            for (var i = 0; i < items.length; i++) {
                var item = items[i];
                var text = (item.getAttribute('data-text') || '').toLowerCase();
                var ruc = (item.getAttribute('data-ruc') || '').toLowerCase();
                var razon = (item.getAttribute('data-razon') || '').toLowerCase();

                // Sin filtro: mostrar todas las empresas. Con filtro: todas las que
                // coincidan en texto (nombre comercial mostrado), RUC, o razón social
                // (aunque el nombre comercial la tape en el texto visible). El alto lo
                // limita el CSS (max-height + overflow-y), que activa la barra de
                // scroll cuando hay muchas.
                var isMatch = (q === '') || (text.indexOf(q) !== -1 || ruc.indexOf(q) !== -1 || razon.indexOf(q) !== -1);

                if (isMatch) {
                    item.style.setProperty('display', 'block', 'important');
                } else {
                    item.style.setProperty('display', 'none', 'important');
                }
            }
        }
        function selectItem(item) {
            var id = item.getAttribute('data-id');
            var text = item.getAttribute('data-text');
            var ruc = item.getAttribute('data-ruc') || '';
            var idInput = form.querySelector('input[name="id_empresa"]');
            var rucInput = form.querySelector('input[name="ruc_empresa"]');
            if (idInput) idInput.value = id;
            if (rucInput) rucInput.value = ruc;
            input.value = text || '';

            // Guardar en sessionStorage para preservar en navegación
            sessionStorage.setItem('cmg-empresa-id', id);
            sessionStorage.setItem('cmg-empresa-text', text);

            hideDropdown();
            form.submit();
        }

        // Guardar el estado del input antes de navegar a cualquier página
        window.addEventListener('beforeunload', function() {
            if (input && input.value && idInput && idInput.value) {
                sessionStorage.setItem('cmg-empresa-id', idInput.value);
                sessionStorage.setItem('cmg-empresa-text', input.value);
            }
        });

        // Backspace/Delete limpian TODO el input de una vez para empezar una
        // búsqueda nueva (el monitor ya no lo rellena mientras está enfocado).
        // Escape cierra el dropdown.
        input.addEventListener('keydown', function(e) {
            if (e.key === 'Backspace' || e.key === 'Delete') {
                e.preventDefault();
                input.value = '';
                filterItems(false);
            } else if (e.key === 'Escape') {
                hideDropdown();
                input.blur();
            }
        });
        input.addEventListener('focus', showDropdown);
        input.addEventListener('input', function() {
            if (!isOpening) filterItems(false);
        });
        input.addEventListener('click', showDropdown);
        
        items.forEach(function(item) {
            item.addEventListener('mousedown', function(e) {
                e.preventDefault();
                selectItem(item);
            });
        });
        document.addEventListener('click', function(e) {
            // No cerrar dropdown si se hace clic en links de navegación del navbar
            if (e.target.closest('[data-navbar-link]')) return;
            if (!form.contains(e.target) && !dropdown.contains(e.target)) hideDropdown();
        });

        // MONITOR CRÍTICO: El input NUNCA debe estar vacío si hay una empresa en sessionStorage
        // Restaurar cada 50ms si se borra accidentalmente
        var monitorInterval = setInterval(function() {
            var storedId = sessionStorage.getItem('cmg-empresa-id');
            var storedText = sessionStorage.getItem('cmg-empresa-text');
            var currentInputValue = (input.value || '').trim();
            var currentIdValue = (idInput && idInput.value) || '';

            // Si el input está vacío pero hay un valor guardado, RESTAURAR.
            // Excepción: NO restaurar mientras el usuario está escribiendo/buscando
            // (input enfocado), para que pueda limpiar el campo y filtrar sin que
            // el monitor lo vuelva a llenar solo.
            if (currentInputValue === '' && storedText && storedId && document.activeElement !== input) {
                input.value = storedText;
                if (idInput) idInput.value = storedId;
                console.log('[CaMaGaRe] Empresa restaurada desde sessionStorage: ' + storedText);
            }
            // Si hay valor en input pero NO en sessionStorage, GUARDAR
            else if (currentInputValue !== '' && currentIdValue !== '' && (!storedId || !storedText)) {
                sessionStorage.setItem('cmg-empresa-id', currentIdValue);
                sessionStorage.setItem('cmg-empresa-text', currentInputValue);
            }
        }, 50); // Cada 50ms

        // Limpiar el monitor cuando se descarga la página
        window.addEventListener('beforeunload', function() {
            clearInterval(monitorInterval);
        });

        // =====================================================================
        // GLOBAL: Actualizar tabla de listado al cerrar modales principales
        // =====================================================================
        document.addEventListener('hidden.bs.modal', function(e) {
            var modalId = e.target.id;
            // Solo actuar si el modal tiene ID y parece ser un modal principal
            if (!modalId || modalId.toLowerCase().indexOf('modal') === -1) return;

            // Evitar re-render innecesario si es un modal pequeño genérico
            var ignoredModals = ['modalFavoritos', 'modalAlert', 'modalConfirm', 'modalColumnas'];
            if (ignoredModals.includes(modalId)) return;

            // Mapa de Modal IDs a sus respectivas funciones de búsqueda globales
            var modalFetchMap = {
                'modalCompra': 'CMG_fetchSearch',
                'modalVenta': 'VT_fetchSearch',
                'modalLiquidacion': 'LC_fetchSearch',
                'modalNC': 'NC_fetchSearch',
                'modalPedido': 'PED_fetchSearch',
                'modalProforma': 'PF_fetchSearch',
                'modalIngreso': 'ING_fetchSearch',
                'modalEgreso': 'EGR_fetchSearch',
                'modalRetencion': 'RET_fetchSearch',
                'modalGuiaRemision': 'GR_fetchSearch',
                'modalCategoria': 'fetchSearchCat',
                'modalMarca': 'fetchSearchMar',
                'modalFirma': 'fetchSearchFirmas'
            };

            // Determinar qué función llamar
            var funcToCall = 'fetchSearch'; // Por defecto la mayoría usan fetchSearch
            if (modalFetchMap[modalId]) {
                funcToCall = modalFetchMap[modalId];
            }

            // Ejecutar la función si existe
            if (typeof window[funcToCall] === 'function') {
                var page = 1;
                if (funcToCall === 'CMG_fetchSearch' && typeof window.CMG_currentPage !== 'undefined') page = window.CMG_currentPage;
                else if (funcToCall === 'VT_fetchSearch' && typeof window.VT_currentPage !== 'undefined') page = window.VT_currentPage;
                else if (funcToCall === 'LC_fetchSearch' && typeof window.LC_currentPage !== 'undefined') page = window.LC_currentPage;
                else if (typeof window.currentPage !== 'undefined') page = window.currentPage;

                window[funcToCall](page);
            }
        });
    });
})();

/* ============================================================================
 * Descargas de archivos (Excel, PDF, XML, CSV, ZIP) con aviso "Generando…"
 * ----------------------------------------------------------------------------
 * CMG_descargar(url, opciones) pide el archivo con fetch en vez de abrir una
 * pestaña: mientras el servidor lo arma se ve un aviso con spinner y, si falla
 * (sin permiso, sesión vencida, demasiados datos, error del servidor), el motivo
 * sale en un SweetAlert en lugar de una pestaña en blanco o con texto suelto.
 * El servidor recibe X-Requested-With, así que los controladores que distinguen
 * peticiones AJAX responden sus errores en JSON ({ error | mensaje | msg }).
 *
 * Opciones: { nombre: 'Excel' | 'PDF' | … (texto del aviso; si falta se deduce
 * de la URL), archivo: nombre por defecto si el servidor no manda uno }.
 *
 * Además, los enlaces de exportación de los listados (href con /export-pdf o
 * /export-excel) pasan solos por aquí: no hay que tocar cada vista. Un enlace
 * se excluye con data-descarga-directa, y se respeta el clic con Ctrl/Cmd/
 * Shift/rueda (abrir en otra pestaña) y cualquier handler del módulo que ya
 * haya hecho preventDefault (p. ej. el tope de filas de Pedidos).
 * ========================================================================== */
(function () {
    function nombreDesdeUrl(url) {
        var u = String(url).toLowerCase();
        if (/excel|xlsx|\.xls/.test(u)) return 'Excel';
        if (/pdf/.test(u)) return 'PDF';
        if (/xml/.test(u)) return 'XML';
        if (/csv/.test(u)) return 'CSV';
        if (/zip/.test(u)) return 'ZIP';
        return 'archivo';
    }

    function nombreArchivo(disposition, porDefecto) {
        var d = disposition || '';
        var m = d.match(/filename\*\s*=\s*(?:UTF-8'')?([^;]+)/i);
        if (m) {
            try { return decodeURIComponent(m[1].trim().replace(/^"|"$/g, '')); } catch (e) { /* sigue */ }
        }
        m = d.match(/filename\s*=\s*"?([^";]+)"?/i);
        if (m) {
            try { return decodeURIComponent(m[1].trim()); } catch (e) { return m[1].trim(); }
        }
        return porDefecto;
    }

    // Extensión para el nombre por defecto, cuando el servidor no manda Content-Disposition.
    function extensionDe(tipo) {
        var t = String(tipo).toLowerCase();
        if (t.indexOf('spreadsheetml') !== -1) return '.xlsx';
        if (t.indexOf('ms-excel') !== -1) return '.xls';
        if (t.indexOf('pdf') !== -1) return '.pdf';
        if (t.indexOf('xml') !== -1) return '.xml';
        if (t.indexOf('csv') !== -1) return '.csv';
        if (t.indexOf('zip') !== -1) return '.zip';
        return '';
    }

    function aviso(icon, title, text) {
        if (typeof Swal !== 'undefined') Swal.fire({ icon: icon, title: title, text: text });
        else alert(title + '\n\n' + text);
    }

    // Pide el archivo con el aviso "Generando…" y resuelve { blob, archivo } si
    // llegó bien, o null si falló (el motivo ya se mostró en un SweetAlert).
    function obtenerArchivo(url, opciones) {
        opciones = opciones || {};
        var nombre = opciones.nombre || nombreDesdeUrl(url);
        var titulo = nombre === 'archivo' ? 'el archivo' : 'el ' + nombre;

        // opciones.cancelable: el aviso "Generando…" trae un botón Cancelar que aborta la
        // descarga; opciones.alCancelar() permite además cortar el trabajo en el servidor
        // (p. ej. Reporte de Inventarios cancela la consulta en PostgreSQL).
        var control = (opciones.cancelable && typeof AbortController !== 'undefined') ? new AbortController() : null;
        var cancelado = false;

        if (typeof Swal !== 'undefined') {
            var texto = 'Esto puede tardar si hay muchos datos.';
            Swal.fire({
                title: 'Generando ' + (nombre === 'archivo' ? 'archivo' : nombre) + '…',
                html: control
                    ? '<div>' + texto + '</div><button type="button" class="btn btn-sm btn-outline-danger mt-3" id="cmg-descarga-cancelar">'
                      + '<i class="bi bi-x-circle me-1"></i>Cancelar</button>'
                    : undefined,
                text: control ? undefined : texto,
                allowOutsideClick: false,
                allowEscapeKey: false,
                didOpen: function () {
                    Swal.showLoading();
                    var btn = control ? document.getElementById('cmg-descarga-cancelar') : null;
                    if (btn) btn.addEventListener('click', function () {
                        cancelado = true;
                        control.abort();
                        Swal.close();
                        if (typeof opciones.alCancelar === 'function') {
                            try { opciones.alCancelar(); } catch (e) { console.error(e); }
                        }
                    });
                }
            });
        }

        // opciones.cuerpo (objeto): el archivo se pide por POST con ese JSON, para los que se
        // arman con datos que solo tiene la pantalla (p. ej. el aviso de asientos pendientes).
        var peticion = { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' };
        if (control) peticion.signal = control.signal;
        // Un FormData se envía tal cual (p. ej. con un archivo adjunto).
        if (opciones.cuerpo) {
            var esForm = typeof FormData !== 'undefined' && opciones.cuerpo instanceof FormData;
            peticion.method = 'POST';
            if (!esForm) peticion.headers['Content-Type'] = 'application/json';
            peticion.headers['X-Permitir-Repetido'] = '1'; // descargar dos veces el mismo PDF es válido
            peticion.body = esForm ? opciones.cuerpo : JSON.stringify(opciones.cuerpo);
        }

        return fetch(url, peticion)
            .then(function (response) {
                if (cancelado) return null;
                var tipo = response.headers.get('Content-Type') || '';
                if (tipo.indexOf('application/json') !== -1) {
                    return response.json().then(function (res) {
                        var msg = (res && (res.error || res.mensaje || res.msg || res.message)) || 'Ocurrió un error.';
                        if (res && res.demasiadas_filas) aviso('warning', 'Demasiados datos para ' + nombre, msg);
                        else aviso('error', 'No se pudo generar ' + titulo, msg);
                        return null;
                    });
                }
                if (!response.ok || tipo.indexOf('text/html') !== -1) {
                    aviso('error', 'No se pudo generar ' + titulo,
                        'El servidor no pudo armar el archivo. Si el reporte tiene muchos datos, acota los filtros (por ejemplo por año) y vuelve a intentarlo.');
                    return null;
                }
                return response.blob().then(function (blob) {
                    return {
                        blob: blob,
                        archivo: nombreArchivo(response.headers.get('Content-Disposition'), opciones.archivo || ('descarga' + extensionDe(tipo)))
                    };
                });
            })
            .then(function (r) { return cancelado ? null : r; })
            .catch(function (err) {
                if (cancelado || (err && err.name === 'AbortError')) return null;
                console.error(err);
                aviso('error', 'Error de conexión', 'No se pudo comunicar con el servidor.');
                return null;
            });
    }

    function guardarBlob(blob, archivo) {
        var a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = archivo;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
    }

    window.CMG_descargar = function (url, opciones) {
        return obtenerArchivo(url, opciones).then(function (r) {
            if (!r) return false;
            guardarBlob(r.blob, r.archivo);
            if (typeof Swal !== 'undefined') Swal.close();
            return true;
        });
    };

    /* ------------------------------------------------------------------------
     * CMG_pdfDocumento(url, opciones): PDF de UN documento (retención, factura…).
     * Genera el PDF igual que CMG_descargar y, en vez de guardarlo sin más,
     * pregunta qué hacer: Imprimir (abre el cuadro de impresión con el PDF ya
     * cargado en un iframe oculto), Descargar o Ver (en otra pestaña).
     * La pregunta sale DESPUÉS de generar el PDF para que el clic del usuario
     * abra la pestaña de "Ver" sin que la frene el bloqueador de ventanas.
     * El navegador no permite imprimir sin mostrar su cuadro de impresión.
     * En celulares la impresión desde un iframe no funciona: "Imprimir" abre el
     * PDF en otra pestaña para imprimir o compartir desde ahí.
     * ---------------------------------------------------------------------- */
    var esMovil = /Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '');
    var urlImpresion = null;

    function escHtml(t) {
        return String(t).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function verBlob(blob) {
        var u = URL.createObjectURL(blob);
        var w = window.open(u, '_blank');
        if (!w) {
            aviso('warning', 'Ventana bloqueada',
                'El navegador bloqueó la pestaña del PDF. Permite las ventanas emergentes para este sitio o usa "Descargar".');
            URL.revokeObjectURL(u);
            return;
        }
        // Para entonces la pestaña ya cargó el PDF.
        setTimeout(function () { URL.revokeObjectURL(u); }, 5 * 60 * 1000);
    }

    function imprimirBlob(blob) {
        if (esMovil) { verBlob(blob); return; }
        if (urlImpresion) URL.revokeObjectURL(urlImpresion);
        var u = urlImpresion = URL.createObjectURL(blob);

        var viejo = document.getElementById('cmg-print-pdf');
        if (viejo) viejo.remove();
        var ifr = document.createElement('iframe');
        ifr.id = 'cmg-print-pdf';
        ifr.setAttribute('aria-hidden', 'true');
        ifr.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
        ifr.onload = function () {
            // Breve espera: el visor de PDF del navegador termina de montarse después del load.
            setTimeout(function () {
                try {
                    ifr.contentWindow.focus();
                    ifr.contentWindow.print();
                } catch (e) {
                    console.error(e);
                    window.open(u, '_blank');
                }
            }, 300);
        };
        ifr.src = u;
        document.body.appendChild(ifr);
    }

    window.CMG_pdfDocumento = function (url, opciones) {
        opciones = Object.assign({ nombre: 'PDF', archivo: 'documento.pdf' }, opciones || {});
        return obtenerArchivo(url, opciones).then(function (r) {
            if (!r) return null;
            // Un endpoint que respondió 200 con un texto de error (die('...')) sin
            // Content-Type text/html llegaría aquí como "PDF": se comprueba la firma.
            return r.blob.slice(0, 5).text().then(function (cab) {
                if (cab.indexOf('%PDF') !== 0) {
                    return r.blob.slice(0, 300).text().then(function (txt) {
                        aviso('error', 'No se pudo generar el PDF', txt.replace(/<[^>]*>/g, ' ').trim() || 'El servidor no devolvió un PDF.');
                        return null;
                    });
                }
                return r;
            });
        }).then(function (r) {
            if (!r) return;
            // TCPDF en modo 'D' manda Content-Type application/force-download: con ese
            // tipo el iframe y la pestaña descargarían en vez de mostrar el PDF.
            r.blob = new Blob([r.blob], { type: 'application/pdf' });
            if (typeof Swal === 'undefined') { guardarBlob(r.blob, r.archivo); return; }

            function boton(accion, clase, icono, texto) {
                return '<button type="button" data-pdf-accion="' + accion + '" class="btn ' + clase +
                    ' d-flex flex-column align-items-center justify-content-center gap-1" style="width:100px;height:74px;">' +
                    '<i class="bi ' + icono + ' fs-4"></i><span class="small">' + texto + '</span></button>';
            }

            Swal.fire({
                title: 'PDF listo',
                html:
                    '<div class="text-muted small mb-3 text-truncate" title="' + escHtml(r.archivo) + '">' + escHtml(r.archivo) + '</div>' +
                    '<div class="d-flex justify-content-center gap-2">' +
                        boton('imprimir', 'btn-primary', 'bi-printer', 'Imprimir') +
                        boton('descargar', 'btn-outline-secondary', 'bi-download', 'Descargar') +
                        boton('ver', 'btn-outline-secondary', 'bi-box-arrow-up-right', 'Ver') +
                    '</div>',
                showConfirmButton: false,
                showCloseButton: true,
                width: 420,
                didOpen: function (popup) {
                    popup.querySelector('[data-pdf-accion="imprimir"]').focus();
                    popup.querySelectorAll('[data-pdf-accion]').forEach(function (b) {
                        b.addEventListener('click', function () {
                            var accion = b.getAttribute('data-pdf-accion');
                            Swal.close();
                            // Dentro del mismo clic: window.open necesita el gesto del usuario.
                            if (accion === 'imprimir') imprimirBlob(r.blob);
                            else if (accion === 'ver') verBlob(r.blob);
                            else guardarBlob(r.blob, r.archivo);
                        });
                    });
                }
            });
        });
    };

    // Enlaces a un PDF de documento armados como HTML (filas de tablas dentro de
    // modales, pestañas de fichas, celdas que devuelve el servidor): basta marcarlos
    // con data-pdf-documento para que pregunten Imprimir / Descargar / Ver.
    // En fase de captura porque varios llevan onclick="event.stopPropagation()"
    // (para no disparar el clic de la fila) y así el aviso no llegaría al document.
    document.addEventListener('click', function (e) {
        if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest ? e.target.closest('a[data-pdf-documento][href]') : null;
        if (!a) return;
        e.preventDefault();
        window.CMG_pdfDocumento(a.href);
    }, true);

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest ? e.target.closest('a[href]') : null;
        if (!a || a.hasAttribute('data-descarga-directa') || a.hasAttribute('download')) return;
        var href = a.getAttribute('href') || '';
        if (!/\/export-(pdf|excel)(\?|$)/i.test(href)) return;
        if (a.classList.contains('disabled') || a.getAttribute('aria-disabled') === 'true') return;
        e.preventDefault();
        window.CMG_descargar(a.href);
    });

    /**
     * CMG_confirmarSecuencialesAnteriores(rutaModulo, id) → Promise<boolean>
     *
     * Antes de enviar un comprobante electrónico al SRI: si en la misma serie hay números
     * ANTERIORES sin autorizar (borradores, devueltos, no autorizados) o números libres por
     * debajo que el sistema dará a los próximos comprobantes, lo avisa y pregunta si seguir.
     * Solo avisa: resuelve true para continuar y false si el usuario cancela. Si no hay nada
     * que avisar, o la consulta falla, resuelve true sin mostrar nada (nunca frena el envío
     * por un error propio).
     *
     * rutaModulo: la ruta MVC del módulo, p. ej. 'modulos/factura-venta' (el servidor decide
     * el tipo de comprobante por esa ruta: BaseModuloController::getSecuencialesAnterioresAjax).
     */
    window.CMG_confirmarSecuencialesAnteriores = async function (rutaModulo, id) {
        id = parseInt(id, 10) || 0;
        if (!id || typeof Swal === 'undefined') return true;
        var base = (window.BASE_URL || '').replace(/\/$/, '');
        var d;
        try {
            var resp = await fetch(base + '/' + String(rutaModulo).replace(/^\//, '') +
                '/getSecuencialesAnterioresAjax?id=' + encodeURIComponent(id),
                { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
            d = await resp.json();
        } catch (e) {
            return true;
        }
        if (!d || !d.ok || !d.aplica) return true;

        var filas = (d.pendientes || []).map(function (p) {
            return '<tr' + (p.mismo_mes ? ' class="table-warning"' : '') + '>' +
                '<td class="text-nowrap">' + escHtml(p.numero) + '</td>' +
                '<td class="text-nowrap">' + escHtml(p.fecha) + '</td>' +
                '<td>' + escHtml(p.estado) + (p.mismo_mes ? ' <span class="badge bg-warning text-dark">mismo mes</span>' : '') + '</td>' +
                '<td>' + escHtml(p.tercero || '') + '</td></tr>';
        }).join('');
        var total = parseInt(d.total_pendientes, 10) || 0;
        var html = '';
        if (total > 0) {
            html += '<p class="mb-2">En la serie <strong>' + escHtml(d.serie) + '</strong> hay <strong>' + total +
                ' comprobante' + (total === 1 ? '' : 's') + ' anterior' + (total === 1 ? '' : 'es') +
                ' sin autorizar</strong>' + (d.mismo_mes > 0 ? ', ' + d.mismo_mes + ' del mismo mes' : '') + '.</p>' +
                '<div class="table-responsive" style="max-height:220px;overflow:auto;">' +
                '<table class="table table-sm small text-start mb-2"><thead><tr><th>Número</th><th>Fecha</th><th>Estado</th><th>Cliente / proveedor</th></tr></thead>' +
                '<tbody>' + filas + '</tbody></table></div>' +
                (total > (d.pendientes || []).length ? '<div class="small text-muted mb-2">Se muestran los ' + d.pendientes.length + ' más cercanos.</div>' : '');
        }
        var libres = parseInt(d.libres, 10) || 0;
        if (libres > 0) {
            var muestra = (d.libres_muestra || []).map(escHtml).join(', ');
            html += '<p class="small mb-2">Además hay <strong>' + libres + ' número' + (libres === 1 ? '' : 's') +
                ' libre' + (libres === 1 ? '' : 's') + '</strong> por debajo (sin comprobante): el sistema ' +
                (libres === 1 ? 'lo asignará al próximo comprobante' : 'los asignará a los próximos comprobantes') +
                (muestra ? ' (' + muestra + (libres > (d.libres_muestra || []).length ? '…' : '') + ')' : '') + '.</p>';
        }
        html += '<p class="small text-muted mb-0">Si autoriza el <strong>' + escHtml(d.numero) +
            '</strong> ahora, la numeración autorizada quedará fuera de orden: los anteriores saldrán después, con una fecha posterior.</p>';

        var r = await Swal.fire({
            icon: 'warning',
            title: 'Hay secuenciales anteriores sin autorizar',
            html: html,
            width: 720,
            showCancelButton: true,
            confirmButtonText: 'Continuar de todos modos',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#f39c12',
            focusCancel: true,
        });
        return !!r.isConfirmed;
    };

    /**
     * Aviso "Enviando al SRI…" con CUENTA REGRESIVA del tiempo máximo de espera
     * (window.CMG_SRI_TIEMPO_MAX = SriEnvioService::TIEMPO_MAXIMO_SEGUNDOS) y, pasados
     * unos segundos, el botón "Seguir en segundo plano": cierra el aviso sin cortar el
     * envío (el servidor lo termina igual y el resultado se muestra al llegar, o queda en
     * el historial SRI del documento si el usuario ya salió de la pantalla).
     *
     * Uso: en lugar del Swal.fire({ title: 'Enviando al SRI...' }) de cada módulo,
     *   CMG_sriEsperando();
     * El módulo sigue cerrando/reemplazando el aviso con su propio Swal al recibir la
     * respuesta, como siempre (Swal reemplaza el aviso abierto y detiene el contador).
     */
    window.CMG_sriEsperando = function (opciones) {
        opciones = opciones || {};
        if (typeof Swal === 'undefined') return;
        var total = parseInt(window.CMG_SRI_TIEMPO_MAX, 10) || 90;
        var segundosBoton = opciones.segundosBoton || 15;
        var inicio = Date.now();
        var timer = null;
        var fmt = function (s) {
            s = Math.max(0, Math.ceil(s));
            return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
        };

        Swal.fire({
            title: opciones.titulo || 'Enviando al SRI...',
            html:
                '<div class="spinner-border text-primary" role="status"></div>' +
                '<small class="text-muted mt-2 d-block cmg-sri-fase">Firmando y enviando comprobante…</small>' +
                '<div class="mt-3 small">Tiempo restante (máximo): <b class="cmg-sri-restante">' + fmt(total) + '</b></div>' +
                '<div class="progress mt-1" style="height:6px;"><div class="progress-bar cmg-sri-barra" style="width:100%"></div></div>' +
                '<small class="text-muted d-block mt-2 cmg-sri-nota" style="font-size:.75rem;">' +
                'Si el SRI no responde en ese tiempo, el comprobante queda pendiente y el sistema sigue intentando solo.</small>' +
                '<button type="button" class="btn btn-sm btn-outline-secondary mt-3 d-none cmg-sri-fondo">' +
                '<i class="bi bi-arrow-down-right-square me-1"></i>Seguir en segundo plano</button>',
            allowOutsideClick: false,
            allowEscapeKey: false,
            showConfirmButton: false,
            didOpen: function (popup) {
                var elRest = popup.querySelector('.cmg-sri-restante');
                var elBarra = popup.querySelector('.cmg-sri-barra');
                var elFase = popup.querySelector('.cmg-sri-fase');
                var btn = popup.querySelector('.cmg-sri-fondo');
                btn.addEventListener('click', function () {
                    Swal.close();
                    if (window.Toast) {
                        window.Toast.fire({ icon: 'info', title: 'El envío al SRI continúa. Le mostraremos el resultado al terminar.' });
                    }
                });
                var tick = function () {
                    var transcurrido = (Date.now() - inicio) / 1000;
                    var restante = total - transcurrido;
                    if (elRest) elRest.textContent = restante > 0 ? fmt(restante) : 'finalizando…';
                    if (elBarra) {
                        var pct = Math.max(0, restante / total * 100);
                        elBarra.style.width = pct + '%';
                        elBarra.classList.toggle('bg-warning', pct < 34);
                    }
                    if (elFase && transcurrido > 8) elFase.textContent = 'Esperando la autorización del SRI…';
                    if (btn && transcurrido >= segundosBoton) btn.classList.remove('d-none');
                };
                tick();
                timer = setInterval(tick, 500);
            },
            willClose: function () {
                if (timer) clearInterval(timer);
            },
        });
    };

    /**
     * Redondeo a 2 decimales "medio hacia arriba" (lejos de cero), como round() de PHP y
     * como redondea el SRI. `Math.round(v * 100) / 100` falla con el binario de los
     * decimales: 98,10 × (15 / 100) = 14,714999999999998 → 14,71 en vez de 14,72
     * (y 1,005 → 1,00). Se limpia ese ruido a 12 cifras significativas antes de redondear.
     */
    window.CMG_r2 = function (v) {
        v = parseFloat(v) || 0;
        var x = Math.abs(v) * 100;
        var r = Math.round(parseFloat(x.toPrecision(12))) / 100;
        return v < 0 ? -r : r;
    };

    /**
     * IVA de una base con su tarifa, redondeado a centavos: r2(base × % / 100).
     * Úsese para el IVA de una línea (modo línea a línea) y para el IVA de una tarifa
     * sobre su subtotal (modo al subtotal: base = Σ bases netas de descuento + ICE).
     */
    window.CMG_iva = function (base, pct) {
        return window.CMG_r2((parseFloat(base) || 0) * (parseFloat(pct) || 0) / 100);
    };

    /**
     * Observaciones automáticas del cobro/pago que se registra DESDE UN DOCUMENTO (pestaña
     * Pagos de Factura de venta, Recibo de venta, Compra y Liquidación de compra). Arma el
     * mismo texto que el modal de Ingresos / Egresos (ingGenerarObservaciones /
     * egGenerarObservaciones), para que el registro se vea igual venga de donde venga:
     *   "Cobro factura de venta 14644; Cobrado con BANCO PICHINCHA $6.02 (transferencia ref. 55)"
     *   "Pago factura de compra 42869; Pagado con CAJA $100.00"
     * Igual que allá: en cuanto el usuario escribe su propio texto el campo ya no se toca; si
     * lo vacía, vuelve a completarse solo con el siguiente cambio.
     *
     * cfg = { tipo: 'cobro'|'pago', documento: 'factura de venta', obs, monto, forma,
     *         operacion, referencia, banco }  (ids de los campos; banco = div de datos bancarios)
     * Devuelve { reset(numeroDocumento), actualizar() }.
     */
    window.CMG_obsAutoDocumento = function (cfg) {
        var numero = '';
        var auto = true;
        var OPERACION = { TRANSFERENCIA: 'transferencia', DEPOSITO: 'depósito', DEBITO: 'débito' };
        function el(id) { return id ? document.getElementById(id) : null; }

        // Facturas, recibos y liquidaciones: solo el secuencial, sin establecimiento/punto ni
        // ceros a la izquierda ("001-101-000014644" → "14644"), como en Ingresos/Egresos.
        function secuencialCorto(n) {
            var partes = String(n || '').trim().split('-');
            var ultimo = partes[partes.length - 1].replace(/^0+(?=\d)/, '');
            return ultimo !== '' ? ultimo : String(n || '');
        }

        function generar() {
            var esCobro = cfg.tipo === 'cobro';
            var textos = [(esCobro ? 'Cobro ' : 'Pago ') + cfg.documento + ' ' + secuencialCorto(numero)];

            var sel = el(cfg.forma);
            var monto = parseFloat((el(cfg.monto) || {}).value) || 0;
            if (sel && sel.value && sel.selectedIndex >= 0 && monto > 0) {
                var nombre = String(sel.options[sel.selectedIndex].text || '').trim();
                var detalles = [];
                var divBanco = el(cfg.banco);
                if (divBanco && !divBanco.classList.contains('d-none')) {
                    var op = String((el(cfg.operacion) || {}).value || '').toUpperCase();
                    var ref = String((el(cfg.referencia) || {}).value || '').trim();
                    // En estos paneles un solo campo es el Nº de cheque o la referencia.
                    if (op === 'CHEQUE') {
                        detalles.push(ref ? 'cheque #' + ref : 'cheque');
                    } else {
                        if (op) detalles.push(OPERACION[op] || op.toLowerCase());
                        if (ref) detalles.push('ref. ' + ref);
                    }
                }
                if (nombre) {
                    textos.push((esCobro ? 'Cobrado con ' : 'Pagado con ') + nombre + ' $' + window.CMG_r2(monto).toFixed(2)
                        + (detalles.length ? ' (' + detalles.join(' ') + ')' : ''));
                }
            }
            return textos.join('; ');
        }

        function actualizar() {
            var o = el(cfg.obs);
            if (!o || o.disabled || !auto || !numero) return;
            o.value = generar();
        }

        // Fase de burbuja (no captura): el onchange en línea de la forma de pago, que muestra u
        // oculta los datos bancarios, corre antes y el texto ya ve el estado final.
        document.addEventListener('input', function (e) {
            var id = e.target && e.target.id;
            if (!id) return;
            if (id === cfg.obs) { auto = String(e.target.value || '').trim() === ''; return; }
            if (id === cfg.monto || id === cfg.referencia) actualizar();
        });
        document.addEventListener('change', function (e) {
            var id = e.target && e.target.id;
            if (id && (id === cfg.forma || id === cfg.operacion || id === cfg.monto)) actualizar();
        });

        return {
            reset: function (numeroDocumento) { numero = numeroDocumento || ''; auto = true; actualizar(); },
            actualizar: actualizar
        };
    };

    /**
     * Porcentaje de descuento como texto para mostrar junto a un valor: '(10%)', '(12.5%)',
     * '(33.33%)'. Devuelve '' si no hay descuento o no hay base. Solo informativo (modales de
     * Factura, Recibo y Proforma); no se guarda ni se imprime.
     */
    window.CMG_pctDescuento = function (descuento, bruto) {
        descuento = parseFloat(descuento) || 0;
        bruto = parseFloat(bruto) || 0;
        if (!(descuento > 0) || !(bruto > 0)) return '';
        const pct = descuento / bruto * 100;
        const txt = Math.abs(pct - Math.round(pct)) < 0.005 ? String(Math.round(pct)) : pct.toFixed(2).replace(/0$/, '');
        return '(' + txt + '%)';
    };

    /** Pinta el porcentaje de descuento de una fila del detalle en su <small class="desc-pct">. */
    window.CMG_pctDescuentoLinea = function (tr, descuento, bruto) {
        const el = tr && tr.querySelector ? tr.querySelector('.desc-pct') : null;
        if (!el) return;
        const txt = window.CMG_pctDescuento(descuento, bruto);
        el.textContent = txt; // vacío = sin descuento; el espacio se conserva (cmg-pct-desc)
    };

    /**
     * IVA "al subtotal" (Empresa → Facturación → calculo_iva_facturacion = 'subtotal').
     * El IVA de cada tarifa es r2(Σ bases × %), pero el documento guarda además el IVA de
     * cada línea; redondeando cada línea por su cuenta la suma difiere del IVA al subtotal
     * en hasta medio centavo por línea (0,23 con 500 líneas), y el XML, el RIDE y el modal
     * solo concilian hasta 0,05. Aquí se reparten esos centavos entre las líneas de mayor
     * residuo de redondeo (ninguna se mueve más de 0,01) para que Σ líneas = IVA al
     * subtotal EXACTO. Equivale a App\Helpers\IvaSubtotal::repartir() del servidor.
     *
     * @param {Array}  detalles Líneas del payload: { id_tarifa_iva?, impuestos: [{codigo_impuesto,
     *                          codigo_porcentaje, tarifa, base_imponible, valor}] }. Se modifica
     *                          el `valor` del impuesto IVA (conserva su tipo: texto o número).
     * @param {string} modo     'subtotal' | 'linea_linea' (con 'linea_linea' no hace nada).
     */
    window.CMG_repartirIvaSubtotal = function (detalles, modo) {
        if (modo !== 'subtotal' || !Array.isArray(detalles)) return;
        var r2 = window.CMG_r2;
        var grupos = {};
        detalles.forEach(function (d) {
            var imp = (d.impuestos || []).filter(function (i) { return String(i.codigo_impuesto) === '2'; })[0];
            var pct = imp ? (parseFloat(imp.tarifa) || 0) : 0;
            if (!imp || pct <= 0) return;
            var key = String(d.id_tarifa_iva || imp.codigo_porcentaje || pct);
            var base = parseFloat(imp.base_imponible) || 0;
            if (!grupos[key]) grupos[key] = { pct: pct, base: 0, lineas: [] };
            grupos[key].base = r2(grupos[key].base + base);
            grupos[key].lineas.push({ imp: imp, exacto: base * pct / 100, valor: r2(base * pct / 100) });
        });
        Object.keys(grupos).forEach(function (k) {
            var g = grupos[k];
            var objetivo = r2(g.base * g.pct / 100);
            var suma = r2(g.lineas.reduce(function (s, l) { return s + l.valor; }, 0));
            var centavos = Math.round((objetivo - suma) * 100);
            if (centavos === 0) return;
            var paso = centavos > 0 ? 0.01 : -0.01;
            // Faltan centavos → subir las que más perdieron al redondear; sobran → bajar las que más ganaron.
            var orden = g.lineas.slice().sort(function (a, b) {
                return paso > 0 ? (b.exacto - b.valor) - (a.exacto - a.valor)
                                : (a.exacto - a.valor) - (b.exacto - b.valor);
            });
            for (var i = 0; centavos !== 0; i = (i + 1) % orden.length) {
                orden[i].valor = r2(orden[i].valor + paso);
                centavos += paso > 0 ? -1 : 1;
            }
            g.lineas.forEach(function (l) {
                l.imp.valor = typeof l.imp.valor === 'number' ? l.valor : l.valor.toFixed(2);
            });
        });
    };

    /**
     * Modo de cálculo del IVA ('subtotal' | 'linea_linea') del punto de emisión elegido:
     * la configuración de facturación es POR ESTABLECIMIENTO, así que manda el
     * establecimiento de la serie del documento, no el primero de la empresa.
     * El mapa lo inyecta app/views/partials/iva_modos_punto.php (id_punto => modo).
     *
     * @param {string|number} idPunto  id de empresa_punto_emision seleccionado.
     * @param {string}        porDefecto Modo a usar si el punto no está en el mapa.
     */
    window.CMG_modoIvaPunto = function (idPunto, porDefecto) {
        var mapa = window.CMG_IVA_MODOS_PUNTO || {};
        var modo = mapa[String(idPunto || '')];
        if (!modo) modo = porDefecto;
        return modo === 'subtotal' ? 'subtotal' : 'linea_linea';
    };

    /**
     * Decimales de precio o cantidad del establecimiento de la serie elegida (misma regla
     * que el modo de IVA: la config de facturación es por establecimiento). El mapa lo
     * inyecta app/views/partials/iva_modos_punto.php (id_punto => {precio, cantidad}).
     *
     * @param {string|number} idPunto    id de empresa_punto_emision seleccionado.
     * @param {string}        tipo       'precio' | 'cantidad'.
     * @param {number}        porDefecto Decimales a usar si el punto no está en el mapa.
     */
    window.CMG_decimalesPunto = function (idPunto, tipo, porDefecto) {
        var mapa = window.CMG_DEC_PUNTO || {};
        var d = mapa[String(idPunto || '')];
        var n = d ? parseInt(d[tipo === 'cantidad' ? 'cantidad' : 'precio'], 10) : parseInt(porDefecto, 10);
        if (isNaN(n)) n = 2;
        return Math.max(0, Math.min(6, n));
    };

    // ── Comprobantes electrónicos eliminados: restaurar ─────────────
    // Servidor: App\Services\DocumentoSriRestauracionService + App\Helpers\DocumentoEliminadoSri.
    // Solo el superadministrador restaura (lo valida cada endpoint restaurarAjax).

    var cmgEsc = function (s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    };
    var cmgRestaurando = false;

    /**
     * Pide confirmación, restaura el documento (POST id a `url`) y avisa. Devuelve la
     * respuesta del servidor ({ok, id, mensaje}) o null si se canceló o falló.
     * opciones: { target: elemento donde montar los avisos (p. ej. el modal abierto),
     *             nota: texto extra para la confirmación }
     */
    window.CMG_restaurarDocumentoSri = async function (url, id, numero, opciones) {
        opciones = opciones || {};
        if (!url || !id || cmgRestaurando || typeof Swal === 'undefined') return null;
        cmgRestaurando = true;
        try {
            var conf = await Swal.fire({
                icon: 'question',
                title: '¿Restaurar el documento ' + numero + '?',
                html: '<div class="small text-start">Vuelve como <strong>borrador</strong>, con su mismo número, para corregirlo y reenviarlo al SRI.'
                    + (opciones.nota ? '<br>' + cmgEsc(opciones.nota) : '')
                    + '<br>Lo que se anuló al eliminarlo (cobros, pagos) no se recupera.</div>',
                showCancelButton: true,
                confirmButtonText: 'Restaurar',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#198754',
                target: opciones.target || undefined,
            });
            if (!conf.isConfirmed) return null;

            var fd = new FormData();
            fd.append('id', String(id));
            var resp = await fetch(url, { method: 'POST', body: fd });
            var json = await resp.json();
            if (!json.ok) {
                Swal.fire({ icon: 'error', title: 'No se pudo restaurar', text: json.mensaje || 'Error desconocido.', target: opciones.target || undefined });
                return null;
            }
            await Swal.fire({ icon: 'success', title: 'Documento restaurado', text: json.mensaje || '', timer: 1800, showConfirmButton: false, target: opciones.target || undefined });
            return json;
        } catch (e) {
            console.error('CMG_restaurarDocumentoSri', e);
            Swal.fire({ icon: 'error', title: 'Error de conexión', text: 'No se pudo restaurar el documento.' });
            return null;
        } finally {
            cmgRestaurando = false;
        }
    };

    // Clic en una fila del filtro estado:eliminada (DocumentoEliminadoSri::fila). Tras restaurar
    // se emite `documentoSriRestaurado` ({url, id}); si ningún módulo lo atiende
    // (preventDefault), se recarga la página para que la fila desaparezca.
    document.addEventListener('click', async function (e) {
        var tr = e.target.closest ? e.target.closest('tr[data-restaurar-sri]') : null;
        if (!tr) return;
        e.preventDefault();
        e.stopPropagation();
        var estado = tr.dataset.estado || '';
        if (estado && estado !== 'borrador' && estado !== 'no_autorizada') {
            if (typeof Swal !== 'undefined') Swal.fire({ icon: 'info', title: 'No se puede restaurar', text: 'El documento ' + (tr.dataset.numero || '') + ' no se eliminó en borrador (estaba ' + estado + ').' });
            return;
        }
        var json = await window.CMG_restaurarDocumentoSri(tr.dataset.restaurarSri, parseInt(tr.dataset.id, 10) || 0, tr.dataset.numero || '');
        if (!json) return;
        var ev = new CustomEvent('documentoSriRestaurado', { cancelable: true, detail: { url: tr.dataset.restaurarSri, id: json.id } });
        if (document.dispatchEvent(ev)) location.reload();
    }, true);
})();

/**
 * Línea de datos del tercero (.cmg-info-tercero: cliente en Factura de Venta, proveedor
 * en Compras). La dirección y el correo se recortan con «…» por CSS; al pasar el mouse
 * se les pone como title el texto completo (data-completo si el módulo lo fijó, o el
 * texto del propio elemento). Así ningún módulo tiene que mantener el title a mano.
 */
(function () {
    document.addEventListener('mouseover', function (e) {
        var el = e.target.closest ? e.target.closest('.cmg-info-tercero__dir, .cmg-info-tercero__correo') : null;
        if (!el) return;
        var txt = (el.dataset.completo || el.textContent || '').trim();
        if (el.title !== txt) el.title = txt;
    });
})();

/**
 * Cabecera y totales fijos para tablas largas en páginas que hacen scroll completo
 * (reportes con .cmg-control-card, donde la tabla NO tiene scroll interno, §9):
 *  - Mientras la tabla pasa por debajo de la tarjeta de control, las celdas del <thead>
 *    se desplazan con translateY y quedan pegadas justo bajo ella.
 *  - Con `pie` (selector de la fila de totales, en <tbody> o en <tfoot>; se toma la última
 *    que coincida y sea de ESTA tabla, no de una anidada), esa fila
 *    se queda pegada al borde inferior de la ventana mientras el final de la tabla aún no
 *    se ve; al llegar al final vuelve a su sitio. Así títulos y totales están a la vista
 *    a la vez y se lee a qué columna corresponde cada total.
 *  - Barra horizontal flotante: si la tabla es más ancha que su contenedor (overflow-x) y
 *    el final del contenedor —donde está su barra de desplazamiento— queda debajo de la
 *    ventana, aparece una barra igual pegada al borde inferior de la ventana, sincronizada
 *    con el contenedor. Así no hay que bajar hasta el final para moverse a los lados. Los
 *    totales flotantes se apoyan encima de ella.
 * No se usa position:sticky porque el contenedor {modulo}-scroll lleva overflow-x:auto
 * y eso lo anula. Se re-aplica sola al repintar thead/tbody (vista, filtros, grupos).
 *
 *   CMG_cabeceraFija(document.getElementById('tabla-cxc'), { pie: 'tr.cxc-mayor-total' });
 *
 * Automático (ver «Títulos fijos automáticos» más abajo): toda tabla de un reporte con
 * .cmg-control-card lo recibe sin que el módulo haga nada. `pie` también puede ser una
 * función (tabla) => <tr> | null. Si el módulo la llama después con su propio `pie`, manda
 * el del módulo.
 */
window.CMG_cabeceraFija = function (tabla, opciones) {
    if (!tabla) return;
    if (tabla.__cmgCabeceraFija) {
        // Ya la tomó el automático: el módulo puede precisar cuál es su fila de totales.
        if (opciones && opciones.pie && !opciones.auto) tabla.__cmgCabeceraFija.precisar(opciones.pie);
        return;
    }
    var pieSel = (opciones && opciones.pie) || '';
    var auto   = !!(opciones && opciones.auto);
    tabla.__cmgCabeceraFija = {
        precisar: function (p) { pieSel = p; auto = false; programar(); }
    };
    var raf = 0, movidas = [];
    var barra = null;

    // Contenedor que desplaza la tabla a los lados (overflow-x auto/scroll).
    function contenedorX() {
        for (var el = tabla.parentElement; el && el !== document.body; el = el.parentElement) {
            var ox = getComputedStyle(el).overflowX;
            if (ox === 'auto' || ox === 'scroll') return el;
        }
        return null;
    }
    function crearBarra() {
        barra = document.createElement('div');
        barra.className = 'cmg-barra-h-flotante';
        barra.setAttribute('aria-hidden', 'true');
        barra.appendChild(document.createElement('div'));
        // Barra → tabla. (Tabla → barra lo hace barraHorizontal() en cada scroll.) Solo se
        // copia si difieren, así una no rebota sobre la otra.
        barra.addEventListener('scroll', function () {
            var c = contenedorX();
            if (c && Math.abs(c.scrollLeft - barra.scrollLeft) > 1) c.scrollLeft = barra.scrollLeft;
        }, { passive: true });
        document.body.appendChild(barra);
    }
    // Muestra (o esconde) la barra flotante; devuelve su alto visible (0 si no se muestra).
    function barraHorizontal(rTab) {
        var c = contenedorX();
        var r = c ? c.getBoundingClientRect() : null;
        var ver = !!(c && c.scrollWidth > c.clientWidth + 1
            && r.bottom > window.innerHeight + 1 && r.top < window.innerHeight - 60 && rTab.bottom > 0);
        if (!ver) { if (barra) barra.style.display = 'none'; return 0; }
        if (!barra) crearBarra();
        barra.style.display = 'block';
        barra.style.left  = Math.round(r.left) + 'px';
        barra.style.width = Math.round(r.width) + 'px';
        barra.firstChild.style.width = c.scrollWidth + 'px';
        if (Math.abs(barra.scrollLeft - c.scrollLeft) > 1) barra.scrollLeft = c.scrollLeft;
        return barra.offsetHeight;
    }

    // ¿La tabla ya resuelve sola sus títulos? (<th> sticky, o una caja con scroll vertical
    // propio MÁS BAJA que la tabla: la tabla se recorre dentro de ella y no con la página).
    // Se compara con el alto de la tabla y no con scrollHeight: un contenedor overflow-x:auto
    // también queda overflow-y:auto, y cualquier cosa que sobresalga un poco (un menú, un
    // badge) lo haría parecer una caja con scroll propio.
    function sistemaPropio() {
        var th = tabla.tHead && tabla.tHead.querySelector('th, td');
        if (th && getComputedStyle(th).position === 'sticky') return true;
        var alto = tabla.offsetHeight;
        for (var el = tabla.parentElement; el && el !== document.body && !el.classList.contains('cmg-main-content'); el = el.parentElement) {
            var oy = getComputedStyle(el).overflowY;
            if ((oy === 'auto' || oy === 'scroll') && el.clientHeight + 40 < alto) return true;
        }
        return false;
    }

    // Borde superior libre: bajo la tarjeta de control si está a la vista, o bajo el navbar.
    function tope() {
        var nav  = parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--cmg-sticky-h')) || 0;
        var card = document.querySelector('.cmg-control-card');
        return card ? Math.max(nav, card.getBoundingClientRect().bottom) : nav;
    }
    function mover(celdas, dy, clase) {
        for (var i = 0; i < celdas.length; i++) {
            celdas[i].style.transform = 'translateY(' + dy + 'px)';
            celdas[i].classList.add(clase);
            movidas.push(celdas[i]);
        }
    }
    function aplicar() {
        raf = 0;
        // Limpiar lo desplazado antes de medir (las filas pueden haberse repintado).
        for (var i = 0; i < movidas.length; i++) {
            movidas[i].style.transform = '';
            movidas[i].classList.remove('cmg-th-flotante', 'cmg-pie-flotante');
        }
        movidas = [];
        if (!tabla.isConnected) { soltar(); return; }
        if (tabla.offsetParent === null) { if (barra) barra.style.display = 'none'; return; }

        var rTab  = tabla.getBoundingClientRect();
        // Fuera de la ventana no hay nada que fijar (importa cuando hay muchas tablas, una por
        // cliente: solo trabajan las que se ven).
        if (rTab.bottom <= 0 || rTab.top >= window.innerHeight) { if (barra) barra.style.display = 'none'; return; }
        // Automático: si la tabla ya tiene su propio scroll vertical o títulos sticky, no se toca.
        if (auto && sistemaPropio()) { if (barra) barra.style.display = 'none'; return; }
        var hBarra = barraHorizontal(rTab);
        var piso   = window.innerHeight - hBarra; // borde inferior libre (sobre la barra flotante)
        var thead = tabla.tHead;
        var hHead = thead ? thead.getBoundingClientRect().height : 0;
        var pie;
        if (typeof pieSel === 'function') {
            pie = pieSel(tabla) || null;
        } else {
            var pies = pieSel ? Array.prototype.filter.call(tabla.querySelectorAll(pieSel), function (tr) { return tr.closest('table') === tabla; }) : [];
            pie = pies.length ? pies[pies.length - 1] : null;
        }
        var hPie  = pie ? pie.getBoundingClientRect().height : 0;

        // Títulos: bajan hasta quedar bajo la tarjeta de control, sin pisar los totales.
        var dy = Math.min(Math.max(0, tope() - rTab.top), Math.max(0, rTab.height - hHead - hPie));
        if (thead && dy >= 1) mover(thead.querySelectorAll('th, td'), Math.round(dy), 'cmg-th-flotante');

        // Totales: suben hasta el borde inferior de la ventana, sin montarse sobre los títulos.
        if (pie) {
            var rPie   = pie.getBoundingClientRect();
            var limite = Math.max(rTab.top, tope()) + hHead;
            var sube   = Math.min(rPie.bottom - piso, rPie.top - limite);
            if (sube >= 1) mover(pie.children, -Math.round(sube), 'cmg-pie-flotante');
        }
    }
    function programar() { if (!raf) raf = requestAnimationFrame(aplicar); }
    // Tabla retirada del DOM (el reporte se repintó): deja de escuchar.
    var obs = new MutationObserver(programar);
    function soltar() {
        if (barra) { barra.remove(); barra = null; }
        document.removeEventListener('scroll', programar, { capture: true });
        window.removeEventListener('resize', programar);
        obs.disconnect();
    }

    // En captura: también se entera si lo que hace scroll es un contenedor y no la ventana.
    document.addEventListener('scroll', programar, { passive: true, capture: true });
    window.addEventListener('resize', programar);
    obs.observe(tabla, { childList: true, subtree: true });
    programar();
};

/* ══════════════════════════════════════════════════════════════════════════
 * Títulos fijos automáticos en los reportes (§9, tarjeta de control)
 * --------------------------------------------------------------------------
 * En toda página con .cmg-control-card, cada tabla del contenido con <thead> recibe
 * CMG_cabeceraFija: títulos fijos al bajar, barra horizontal flotante y, si la tabla
 * termina en una fila de totales, esa fila al pie de la ventana. Se vuelve a revisar
 * sola cuando el reporte se repinta por AJAX. El módulo no hace nada.
 *   · Fila de totales: la última del <tfoot>; o la última del <tbody> si su clase dice
 *     «total» o su primera celda con texto empieza por «TOTAL». Una fila del medio
 *     (subtotales) nunca flota sola.
 *   · Excluir una tabla:  <table data-sin-cabecera-fija>
 *   · No aplica en modales, offcanvas, tablas anidadas ni tablas con scroll vertical
 *     propio o títulos sticky (esas ya resuelven sus títulos).
 * ══════════════════════════════════════════════════════════════════════════ */
(function () {
    if (window.__CMG_cabeceraFijaAuto) return;
    window.__CMG_cabeceraFijaAuto = true;

    function piePorDefecto(tabla) {
        var tf = tabla.tFoot;
        if (tf && tf.rows.length) return tf.rows[tf.rows.length - 1];
        var tb = tabla.tBodies[tabla.tBodies.length - 1];
        if (!tb || tb.rows.length < 2) return null;
        var tr = tb.rows[tb.rows.length - 1];
        if (/total/i.test(tr.className)) return tr;
        for (var i = 0; i < tr.cells.length; i++) {
            var txt = (tr.cells[i].textContent || '').trim();
            if (txt) return /^total/i.test(txt) ? tr : null;
        }
        return null;
    }

    var tmr = 0;
    function barrer() {
        tmr = 0;
        if (!document.querySelector('.cmg-control-card')) return;
        document.querySelectorAll('.cmg-main-content table').forEach(function (t) {
            if (t.__cmgCabeceraFija || !t.tHead || t.hasAttribute('data-sin-cabecera-fija')) return;
            if (t.closest('.modal, .offcanvas, .cmg-control-card, .dropdown-menu')) return;
            if (t.parentElement && t.parentElement.closest('table')) return; // anidada
            window.CMG_cabeceraFija(t, { pie: piePorDefecto, auto: true });
        });
    }
    // Con un respiro: el módulo que llama CMG_cabeceraFija con su propio pie va primero.
    function programar() { if (!tmr) tmr = setTimeout(barrer, 60); }

    function iniciar() {
        programar();
        new MutationObserver(function (muts) {
            for (var i = 0; i < muts.length; i++) {
                if (muts[i].addedNodes.length) { programar(); return; }
            }
        }).observe(document.body, { childList: true, subtree: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();
})();

/* ══════════════════════════════════════════════════════════════════════════
 * Marca global de documentos ANULADOS en los listados
 * --------------------------------------------------------------------------
 * Toda fila de un listado cuyo estado sea «Anulado» / «Anulada» recibe la clase
 * `cmg-fila-anulada` (estilo en app.css: franja roja, texto gris y tachado).
 * Ningún módulo tiene que hacer nada: se detecta por el badge de estado que la
 * fila ya pinta (o por el texto de su celda data-col="estado") y se vuelve a
 * revisar sola cuando el listado se repinta por AJAX.
 *   · Forzar la marca en una fila sin badge:  <tr data-anulado="1">
 *   · Impedirla en una fila concreta:         <tr data-anulado="0">
 *   · Impedirla en toda una tabla:            <table data-sin-marca-anulado>
 * No aplica a las tablas dentro de modales.
 * ══════════════════════════════════════════════════════════════════════════ */
(function () {
    if (window.__CMG_marcaAnulados) return;
    window.__CMG_marcaAnulados = true;

    var CLASE = 'cmg-fila-anulada';
    var RE    = /^\s*anulad[oa]\s*$/i;
    var raf   = 0;

    function filaDe(el) {
        var tr = el.closest('tr');
        if (!tr || !tr.parentNode || tr.parentNode.tagName !== 'TBODY') return null;
        if (tr.closest('.modal') || tr.closest('table[data-sin-marca-anulado]')) return null;
        return tr;
    }

    function barrer() {
        raf = 0;
        var anuladas = new Set();

        document.querySelectorAll('tbody td .badge, tbody td[data-col="estado"]').forEach(function (el) {
            if (!RE.test(el.textContent || '')) return;
            var tr = filaDe(el);
            // El badge debe ser de una celda de ESA fila (no de una tabla anidada).
            if (tr && el.closest('td').parentNode === tr) anuladas.add(tr);
        });
        document.querySelectorAll('tbody tr[data-anulado]').forEach(function (tr) {
            if (tr.getAttribute('data-anulado') === '0') anuladas.delete(tr);
            else if (filaDe(tr) === tr) anuladas.add(tr);
        });

        document.querySelectorAll('tr.' + CLASE).forEach(function (tr) {
            if (!anuladas.has(tr)) tr.classList.remove(CLASE);
        });
        anuladas.forEach(function (tr) {
            if (!tr.classList.contains(CLASE)) tr.classList.add(CLASE);
        });
    }
    function programar() { if (!raf) raf = requestAnimationFrame(barrer); }

    function iniciar() {
        barrer();
        // childList + characterData: filas repintadas por AJAX y badges cuyo texto cambia
        // (p. ej. al anular desde el modal). Los cambios de clase propios no lo disparan.
        new MutationObserver(programar).observe(document.body, { childList: true, subtree: true, characterData: true });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();

    window.CMG_marcarAnulados = programar;
})();
