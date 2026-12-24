let clavesDetectadasTxt = [];

// Escucha cuando se selecciona un archivo TXT
document.getElementById('archivo_txt_input').addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (!file) return;

    if (!/\.txt$/i.test(file.name)) {
        Swal.fire('Atención', 'El archivo debe ser de tipo TXT (.txt), el que descarga desde el portal del SRI.', 'warning');
        e.target.value = '';
        document.getElementById('txt_claves_detectadas').classList.add('d-none');
        clavesDetectadasTxt = [];
        return;
    }

    const formData = new FormData();
    formData.append('archivo_txt', file);

    fetch(`${BASE_URL}/modulos/descargas_sri/procesarTxtSriAjax`, {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.ok) {
            clavesDetectadasTxt = data.claves;
            document.getElementById('txt_total_claves').textContent = data.total;
            document.getElementById('txt_claves_detectadas').classList.remove('d-none');
            
            Swal.fire({
                icon: 'success',
                title: 'TXT procesado',
                text: data.mensaje,
                timer: 2000,
                showConfirmButton: false
            });
        } else {
            Swal.fire('Error', data.error, 'error');
            document.getElementById('archivo_txt_input').value = '';
            document.getElementById('txt_claves_detectadas').classList.add('d-none');
            clavesDetectadasTxt = [];
        }
    })
    .catch(err => {
        console.error(err);
        Swal.fire('Error', 'Problema al procesar el archivo TXT.', 'error');
    });
});

// ─── Pestaña «Por Clave de Acceso»: vista previa en modal + Registrar / Cancelar ───
// Consultar NO registra: muestra el comprobante del SRI y el usuario decide.
let vistaClaveActual = null;   // { clave, vista, xml_base64 }
let vcRegistrando = false;

document.getElementById('clave_acceso_input').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') { e.preventDefault(); consultarClaveAcceso(); }
});

function consultarClaveAcceso() {
    const input = document.getElementById('clave_acceso_input');
    const claveStr = input.value.replace(/\D/g, '');

    if (claveStr.length !== 49) {
        Swal.fire('Atención', 'Ingrese una clave de acceso válida de 49 dígitos.', 'warning');
        return;
    }

    const btn = document.getElementById('btnProcesarClaves');
    if (btn.disabled) return;
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Consultando...`;
    const restaurar = () => {
        btn.disabled = false;
        btn.innerHTML = `<i class="bi bi-search me-1"></i> Consultar`;
    };

    const formData = new FormData();
    formData.append('clave', claveStr);

    fetch(`${BASE_URL}/modulos/descargas_sri/consultarClaveAccesoAjax`, { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            restaurar();
            if (!data.ok) {
                Swal.fire('No se pudo consultar', data.error || 'El SRI no devolvió el comprobante.', 'error');
                return;
            }
            vistaClaveActual = data;
            mostrarVistaClave(data);
        })
        .catch(err => {
            console.error(err);
            restaurar();
            Swal.fire('Error', 'Problema de conexión con el servidor.', 'error');
        });
}

function vcMoneda(v) {
    if (v === null || v === undefined || v === '') return '';
    return Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function vcFila(etiqueta, valor) {
    if (valor === null || valor === undefined || String(valor).trim() === '') return '';
    return `<tr><th class="text-muted fw-normal small py-1 pe-2" style="width:40%;">${escHtml(etiqueta)}</th><td class="small py-1">${escHtml(valor)}</td></tr>`;
}

function vcTarjeta(titulo, icono, cuerpo) {
    return `<div class="border rounded-3 h-100">
        <div class="px-3 py-2 border-bottom bg-light small fw-bold"><i class="bi ${icono} me-1 text-primary"></i>${titulo}</div>
        <div class="px-3 py-1"><table class="table table-sm table-borderless mb-0">${cuerpo}</table></div>
    </div>`;
}

function mostrarVistaClave(data) {
    const v = data.vista;
    const c = v.cabecera, e = v.emisor, r = v.receptor, t = v.totales;

    document.getElementById('vc_titulo').textContent = `${c.tipo_nombre} ${c.numero}`;

    const btnXml = document.getElementById('vc_btn_xml');
    btnXml.href = `data:application/xml;base64,${data.xml_base64}`;
    btnXml.setAttribute('download', `${data.clave}.xml`);

    // PDF: factura, liquidación, NC, ND y retención (la guía de remisión no tiene formato).
    document.getElementById('vc_btn_pdf').classList.toggle('d-none', !data.pdf_disponible);

    // Qué pasará al registrar
    const rel = v.relacion || {};
    const colorRel = rel.puede_registrar ? 'success' : (rel.tipo === 'ignorado' ? 'secondary' : 'warning');
    document.getElementById('vc_relacion').innerHTML =
        `<span class="badge bg-${colorRel} bg-opacity-10 text-${colorRel === 'warning' ? 'dark' : colorRel} border border-${colorRel} border-opacity-25 fw-normal py-1 px-2">
            <i class="bi ${rel.puede_registrar ? 'bi-check-circle' : 'bi-exclamation-triangle'} me-1"></i>${escHtml(rel.mensaje || '')}
        </span>`;

    const btnReg = document.getElementById('vc_btn_registrar');
    btnReg.disabled = !rel.puede_registrar;
    btnReg.classList.toggle('d-none', !rel.puede_registrar);

    let html = '';

    // Cabecera: documento / emisor / receptor
    html += `<div class="row g-3 mb-3">
        <div class="col-lg-4">${vcTarjeta('Documento', 'bi-file-earmark-text',
            vcFila('Tipo', c.tipo_nombre) + vcFila('Número', c.numero) + vcFila('Fecha de emisión', c.fecha_emision)
            + vcFila('Fecha de autorización', c.fecha_autorizacion) + vcFila('Ambiente', c.ambiente)
            + vcFila('Período fiscal', c.periodo_fiscal))}</div>
        <div class="col-lg-4">${vcTarjeta('Emisor', 'bi-building',
            vcFila('Razón social', e.razon_social) + vcFila('Nombre comercial', e.nombre_comercial) + vcFila('RUC', e.ruc)
            + vcFila('Dirección matriz', e.dir_matriz) + vcFila('Dir. establecimiento', e.dir_establecimiento)
            + vcFila('Obligado a llevar contabilidad', e.obligado_contabilidad)
            + vcFila('Contribuyente especial', e.contribuyente_especial) + vcFila('Agente de retención', e.agente_retencion)
            + vcFila('Régimen', e.regimen))}</div>
        <div class="col-lg-4">${vcTarjeta(escHtml(r.etiqueta || 'Receptor'), 'bi-person',
            vcFila('Razón social', r.razon_social) + vcFila('Identificación', r.identificacion) + vcFila('Dirección', r.direccion))}</div>
    </div>`;

    document.getElementById('vc_clave').textContent = c.clave_acceso || data.clave;

    if (v.doc_modificado) {
        const d = v.doc_modificado;
        html += `<div class="alert alert-light border small py-2 mb-3">
            <i class="bi bi-arrow-return-left me-1"></i><strong>Documento modificado:</strong>
            ${escHtml(d.tipo)} ${escHtml(d.numero)}${d.fecha ? ' del ' + escHtml(d.fecha) : ''}${d.motivo ? ' — Motivo: ' + escHtml(d.motivo) : ''}
        </div>`;
    }

    // Detalle de ítems
    if (v.detalles && v.detalles.length) {
        const conValores = v.detalles.some(d => d.subtotal !== null);
        html += `<h6 class="fw-bold small text-muted mb-2"><i class="bi bi-list-ul me-1"></i>Detalle (${v.detalles.length})</h6>
        <div class="table-responsive mb-3"><table class="table table-sm table-bordered table-hover align-middle mb-0" style="font-size:.78rem;">
            <thead class="table-light"><tr>
                <th>Código</th><th>Descripción</th><th class="text-end">Cantidad</th>
                ${conValores ? '<th class="text-end">P. unitario</th><th class="text-end">Descuento</th><th class="text-end">Subtotal</th><th>Impuesto</th>' : ''}
            </tr></thead><tbody>`;
        v.detalles.forEach(d => {
            html += `<tr>
                <td class="text-nowrap">${escHtml(d.codigo || '')}</td>
                <td>${escHtml(d.descripcion || '')}${d.adicional ? `<div class="text-muted" style="font-size:.7rem;">${escHtml(d.adicional)}</div>` : ''}</td>
                <td class="text-end">${escHtml(d.cantidad || '')}</td>
                ${conValores ? `<td class="text-end">${vcMoneda(d.precio_unitario)}</td><td class="text-end">${vcMoneda(d.descuento)}</td>
                <td class="text-end fw-semibold">${vcMoneda(d.subtotal)}</td><td class="text-nowrap">${escHtml(d.iva || '')}</td>` : ''}
            </tr>`;
        });
        html += `</tbody></table></div>`;
    }

    // Retenciones (comprobante de retención)
    if (v.retenciones && v.retenciones.length) {
        html += `<h6 class="fw-bold small text-muted mb-2"><i class="bi bi-percent me-1"></i>Retenciones</h6>
        <div class="table-responsive mb-3"><table class="table table-sm table-bordered align-middle mb-0" style="font-size:.78rem;">
            <thead class="table-light"><tr><th>Doc. sustento</th><th>Fecha</th><th>Impuesto</th><th>Código</th>
                <th class="text-end">Base imponible</th><th class="text-end">%</th><th class="text-end">Valor retenido</th></tr></thead><tbody>`;
        v.retenciones.forEach(x => {
            html += `<tr><td>${escHtml(x.doc_sustento)}</td><td>${escHtml(x.fecha_sustento)}</td><td>${escHtml(x.impuesto)}</td>
                <td>${escHtml(x.codigo)}</td><td class="text-end">${vcMoneda(x.base_imponible)}</td>
                <td class="text-end">${escHtml(x.porcentaje)}</td><td class="text-end fw-semibold">${vcMoneda(x.valor)}</td></tr>`;
        });
        html += `</tbody></table></div>`;
    }

    // Pie: info adicional + pagos | totales
    let izq = '';
    if (v.pagos && v.pagos.length) {
        izq += `<h6 class="fw-bold small text-muted mb-2"><i class="bi bi-credit-card me-1"></i>Formas de pago</h6>
        <table class="table table-sm table-bordered mb-3" style="font-size:.78rem;"><thead class="table-light"><tr><th>Forma de pago</th><th class="text-end">Valor</th><th>Plazo</th></tr></thead><tbody>`
            + v.pagos.map(p => `<tr><td>${escHtml(p.forma_pago)}</td><td class="text-end">${vcMoneda(p.total)}</td><td>${escHtml(p.plazo)}</td></tr>`).join('')
            + `</tbody></table>`;
    }
    if (v.info_adicional && v.info_adicional.length) {
        izq += `<h6 class="fw-bold small text-muted mb-2"><i class="bi bi-info-circle me-1"></i>Información adicional</h6>
        <table class="table table-sm table-bordered mb-0" style="font-size:.78rem;"><tbody>`
            + v.info_adicional.map(a => `<tr><th class="fw-normal text-muted" style="width:35%;">${escHtml(a.nombre)}</th><td>${escHtml(a.valor)}</td></tr>`).join('')
            + `</tbody></table>`;
    }

    let tot = '';
    if (c.cod_doc !== '07' && c.cod_doc !== '06') {
        tot += `<tr><td>Subtotal sin impuestos</td><td class="text-end">${vcMoneda(t.subtotal)}</td></tr>`;
        if (t.descuento) tot += `<tr><td>Descuento</td><td class="text-end">${vcMoneda(t.descuento)}</td></tr>`;
        (v.impuestos || []).forEach(i => {
            tot += `<tr><td>Base ${escHtml(i.nombre)}</td><td class="text-end">${vcMoneda(i.base)}</td></tr>`;
            if (Number(i.valor) !== 0) tot += `<tr><td>${escHtml(i.nombre)}</td><td class="text-end">${vcMoneda(i.valor)}</td></tr>`;
        });
        if (t.propina) tot += `<tr><td>Propina</td><td class="text-end">${vcMoneda(t.propina)}</td></tr>`;
    }
    if (c.cod_doc !== '06') {
        tot += `<tr class="table-light fw-bold"><td>${c.cod_doc === '07' ? 'Total retenido' : 'Total'}</td><td class="text-end">${vcMoneda(t.total)}</td></tr>`;
    }

    html += `<div class="row g-3">
        <div class="col-lg-7">${izq}</div>
        <div class="col-lg-5">${tot ? `<table class="table table-sm table-bordered mb-0" style="font-size:.8rem;"><tbody>${tot}</tbody></table>` : ''}</div>
    </div>`;

    document.getElementById('vc_contenido').innerHTML = html;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('modalVistaClave')).show();
}

// PDF del comprobante consultado: el servidor lo arma con el XML que guardó al consultar.
function pdfVistaClave() {
    if (!vistaClaveActual) return;
    const c = vistaClaveActual.vista?.cabecera || {};
    CMG_pdfDocumento(
        `${BASE_URL}/modulos/descargas_sri/pdfClaveAccesoAjax?clave=${encodeURIComponent(vistaClaveActual.clave)}`,
        { nombre: 'PDF del comprobante', archivo: `${(c.numero || vistaClaveActual.clave).replace(/[^\w-]/g, '_')}.pdf` }
    );
}

function registrarDesdeVistaClave() {
    if (vcRegistrando || !vistaClaveActual) return;
    vcRegistrando = true;

    const btn = document.getElementById('vc_btn_registrar');
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Registrando...`;

    const actual = vistaClaveActual;
    const formData = new FormData();
    formData.append('clave', actual.clave);
    formData.append('desde_vista_previa', '1');

    const terminar = () => {
        vcRegistrando = false;
        btn.innerHTML = `<i class="bi bi-check2-circle me-1"></i> Registrar`;
    };

    fetch(`${BASE_URL}/modulos/descargas_sri/registrarComprobanteAjax`, { method: 'POST', body: formData })
        .then(res => res.json())
        .then(data => {
            const c = actual.vista.cabecera;
            const fila = {
                clave: actual.clave,
                xml_base64: actual.xml_base64,
                mensaje: data.mensaje || data.error || '',
                info: Object.assign({
                    numero_documento: c.numero,
                    tipo_nombre: c.tipo_nombre,
                    emisor: actual.vista.emisor.razon_social,
                    total: actual.vista.totales.total,
                }, data, { estado_registro: data.estado_registro || (data.ok ? 'REGISTRADO' : 'ERROR') }),
            };
            renderResultados([fila]);

            if (data.ok) {
                // Ya registrado: no se vuelve a habilitar Registrar para este documento.
                vistaClaveActual = null;
                bootstrap.Modal.getOrCreateInstance(document.getElementById('modalVistaClave')).hide();
                document.getElementById('clave_acceso_input').value = '';
                terminar();
                Swal.fire({ icon: 'success', title: data.estado_registro === 'YA ESTABA REGISTRADO' ? 'Ya estaba registrado' : 'Registrado',
                    text: data.mensaje || 'Documento registrado correctamente.', timer: 3000 });
            } else {
                terminar();
                btn.disabled = false;
                Swal.fire('No se registró', data.error || data.mensaje || 'Error desconocido.', 'error');
            }
        })
        .catch(err => {
            console.error(err);
            terminar();
            btn.disabled = false;
            Swal.fire('Error', 'Problema de conexión con el servidor. Revise la tabla de resultados antes de reintentar.', 'error');
        });
}

async function iniciarDescargaClavesTxt() {
    if (clavesDetectadasTxt.length === 0) {
        Swal.fire('Atención', 'No hay claves listas para descargar.', 'warning');
        return;
    }

    const btn = document.getElementById('btnDescargarTxtSRI');
    btn.disabled = true;
    
    let procesadas = 0;
    const total = clavesDetectadasTxt.length;

    Swal.fire({
        title: 'Procesando Claves',
        html: `Iniciando descarga de <b>${total}</b> documentos...<br><br><div class="progress"><div id="progreso-sri" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%"></div></div>`,
        allowOutsideClick: false,
        showConfirmButton: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });

    for (const clave of clavesDetectadasTxt) {
        try {
            const formData = new FormData();
            formData.append('claves', clave);

            const res = await fetch(`${BASE_URL}/modulos/descargas_sri/procesarClavesAccesoAjax`, {
                method: 'POST',
                body: formData
            });
            const data = await res.json();

            if (data.ok) {
                renderResultados(data.resultados);
            }
        } catch (err) {
            console.error(`Error procesando clave ${clave}:`, err);
        }

        procesadas++;
        const porc = Math.round((procesadas / total) * 100);
        const progressBar = document.getElementById('progreso-sri');
        if (progressBar) {
            progressBar.style.width = porc + '%';
            progressBar.textContent = porc + '%';
        }
        Swal.update({
            html: `Procesando: <b>${procesadas}</b> de <b>${total}</b> documentos...<br><br><div class="progress"><div id="progreso-sri" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: ${porc}%">${porc}%</div></div>`
        });
    }

    btn.disabled = false;
    btn.innerHTML = `<i class="bi bi-play-circle me-1"></i> Iniciar Descarga`;
    
    document.getElementById('archivo_txt_input').value = '';
    document.getElementById('txt_claves_detectadas').classList.add('d-none');
    clavesDetectadasTxt = [];
    
    Swal.fire({
        icon: 'success',
        title: 'Proceso Finalizado',
        text: `Se procesaron las ${total} claves del archivo.`,
        timer: 3000
    });
}

function procesarArchivosXml() {
    const input = document.getElementById('archivos_xml_input');
    if (input.files.length === 0) {
        Swal.fire('Atención', 'Seleccione al menos un archivo o carpeta XML.', 'warning');
        return;
    }

    // Solo archivos .xml: al elegir una carpeta, el navegador incluye todo lo que contiene
    // (PDF, imágenes, etc.) aunque el selector diga .xml.
    const archivosXml = Array.from(input.files).filter(f => /\.xml$/i.test(f.name));
    const omitidos = input.files.length - archivosXml.length;
    if (archivosXml.length === 0) {
        Swal.fire('Atención', 'Los archivos seleccionados no son de tipo XML (.xml). Seleccione archivos o una carpeta con archivos XML.', 'warning');
        input.value = '';
        return;
    }

    const btn = document.getElementById('btnProcesarXml');
    btn.disabled = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span> Procesando XMLs...`;

    enviarXmlPorLotes(archivosXml, omitidos).finally(() => {
        btn.disabled = false;
        btn.innerHTML = `<i class="bi bi-upload me-1"></i> Procesar XMLs`;
    });
}

// Tope de cada envío de la Carga Masiva XML. PHP descarta en silencio los archivos que
// pasan de `max_file_uploads` (20 por defecto) y rechaza la petición entera si supera
// `post_max_size`, así que la selección se parte en lotes pequeños y se envían uno tras
// otro: no hay límite de archivos por carga y ninguno se pierde sin aviso.
const XML_LOTE_MAX_ARCHIVOS = 10;
const XML_LOTE_MAX_BYTES = 6 * 1024 * 1024;

function armarLotesXml(archivos) {
    const lotes = [];
    let lote = [];
    let bytes = 0;
    archivos.forEach(f => {
        if (lote.length > 0 && (lote.length >= XML_LOTE_MAX_ARCHIVOS || bytes + f.size > XML_LOTE_MAX_BYTES)) {
            lotes.push(lote);
            lote = [];
            bytes = 0;
        }
        lote.push(f);
        bytes += f.size;
    });
    if (lote.length > 0) lotes.push(lote);
    return lotes;
}

async function enviarXmlPorLotes(archivosXml, omitidos) {
    const escapar = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const lotes = armarLotesXml(archivosXml);
    const total = archivosXml.length;
    const barra = porc => `<div class="progress"><div class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: ${porc}%">${porc}%</div></div>`;

    let enviados = 0;      // archivos ya enviados (con o sin éxito)
    let procesados = 0;    // archivos que el servidor confirmó haber recibido
    const sinProcesar = []; // nombres de los archivos que no llegaron a procesarse
    let detenido = '';     // mensaje del servidor que obliga a parar (p. ej. otro registro en curso)

    Swal.fire({
        title: 'Procesando XML',
        html: `Enviando <b>${total}</b> archivo(s)...<br><br>${barra(0)}`,
        allowOutsideClick: false,
        showConfirmButton: false,
        didOpen: () => { Swal.showLoading(); }
    });

    for (let i = 0; i < lotes.length; i++) {
        const lote = lotes[i];

        if (detenido) {
            lote.forEach(f => sinProcesar.push(f.name));
            continue;
        }

        try {
            const formData = new FormData();
            lote.forEach(f => formData.append('archivos_xml[]', f));
            // El correo de compras pendientes de aprobación no sale por lote: el
            // servidor las acumula y se envía uno solo al cerrar la carga (abajo).
            formData.append('aviso_al_cierre', '1');

            const res = await fetch(`${BASE_URL}/modulos/descargas_sri/procesarArchivosXmlAjax`, {
                method: 'POST',
                body: formData
            });
            const data = await res.json();

            if (data.ok) {
                renderResultados(data.resultados);
                const recibidos = Array.isArray(data.resultados) ? data.resultados.length : 0;
                procesados += recibidos;
                // El servidor recibió menos archivos de los enviados (su límite es menor
                // que el lote): los que sobran son los últimos del lote.
                lote.slice(recibidos).forEach(f => sinProcesar.push(f.name));
            } else {
                lote.forEach(f => sinProcesar.push(f.name));
                if (data.en_curso) detenido = data.error || 'Ya hay un registro de comprobantes en curso.';
                else console.error('Lote de XML rechazado:', data.error);
            }
        } catch (err) {
            // Fallo de red o respuesta no válida: el lote se da por no procesado y se
            // sigue con el siguiente; al final se listan sus archivos.
            console.error(err);
            lote.forEach(f => sinProcesar.push(f.name));
        }

        enviados += lote.length;
        const porc = Math.round((enviados / total) * 100);
        Swal.update({
            html: `Procesando: <b>${enviados}</b> de <b>${total}</b> archivo(s)...<br><br>${barra(porc)}`
        });
    }

    // Cierre de la carga: un solo correo a los aprobadores con todas las compras que
    // quedaron pendientes. Se llama aunque algún lote haya fallado. Si el cierre no
    // llega, las pendientes quedan guardadas y salen con el cierre de la próxima carga.
    if (procesados > 0) {
        for (let intento = 0; intento < 2; intento++) {
            try {
                const resCierre = await fetch(`${BASE_URL}/modulos/descargas_sri/cerrarCargaXmlAjax`, { method: 'POST' });
                if (resCierre.ok) break;
            } catch (err) {
                console.error('No se pudo cerrar la carga de XML:', err);
            }
        }
    }

    const notaOmitidos = omitidos > 0 ? ` Se omitieron ${omitidos} archivo(s) que no son de tipo XML (.xml).` : '';

    if (sinProcesar.length === 0) {
        document.getElementById('archivos_xml_input').value = '';
        Swal.fire({
            icon: 'success',
            title: 'Proceso Masivo Finalizado',
            text: `Se procesaron ${procesados} archivo(s). Revise el resultado de cada uno en la tabla.` + notaOmitidos,
            timer: 4000
        });
        return;
    }

    const MAX_LISTA = 30;
    const lista = sinProcesar.slice(0, MAX_LISTA).map(n => `<li>${escapar(n)}</li>`).join('')
        + (sinProcesar.length > MAX_LISTA ? `<li>… y ${sinProcesar.length - MAX_LISTA} más</li>` : '');
    Swal.fire({
        icon: procesados > 0 ? 'warning' : 'error',
        title: procesados > 0 ? 'Carga incompleta' : 'No se pudo procesar',
        html: (detenido ? `<p>${escapar(detenido)}</p>` : '')
            + `<p>Se procesaron <b>${procesados}</b> de <b>${total}</b> archivo(s). `
            + `Quedaron <b>${sinProcesar.length}</b> sin procesar; vuelva a cargarlos:</p>`
            + `<ul class="text-start small" style="max-height:220px;overflow:auto;">${lista}</ul>`
            + (notaOmitidos ? `<p class="small text-muted mb-0">${notaOmitidos}</p>` : '')
    });
}

function abrirModalRegistro(clave) {
    const res = resultadosCache[clave];
    if (!res) return;

    Swal.fire({
        title: '¿Registrar documento?',
        text: `Se registrará la ${res.info.tipo_nombre} ${clave} en el sistema.`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí, registrar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            ejecutarRegistro(clave, res.xml_base64);
        }
    });
}

function ejecutarRegistro(clave, xmlBase64) {
    Swal.fire({
        title: 'Procesando...',
        html: 'Registrando documento en la base de datos',
        allowOutsideClick: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });

    const formData = new FormData();
    formData.append('clave', clave);
    formData.append('xml_base64', xmlBase64);

    fetch(`${BASE_URL}/modulos/descargas_sri/registrarComprobanteAjax`, {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.ok) {
            Swal.fire({
                icon: 'success',
                title: 'Registrado',
                text: data.mensaje || 'Documento registrado correctamente.',
                timer: 3000
            });
            
            // Actualizar la fila en la tabla de resultados
            const res = resultadosCache[clave];
            if (res) {
                res.info.estado_registro = 'REGISTRADO';
                res.mensaje = data.mensaje;
                renderResultados([res]);
            }
        } else {
            Swal.fire('Error', data.error, 'error');
        }
    })
    .catch(err => {
        console.error(err);
        Swal.fire('Error', 'Problema al conectar con el servidor.', 'error');
    });
}

let resultadosCache = {};

function renderResultados(resultados) {
    const tbody = document.getElementById('tbodyResultados');
    
    if (tbody.querySelector('.fs-2')) {
        tbody.innerHTML = '';
    }

    resultados.forEach(res => {
        resultadosCache[res.clave] = res; 
        
        let tr = document.getElementById(`row-${res.clave}`);
        let isNew = false;
        
        if (!tr) {
            tr = document.createElement('tr');
            tr.id = `row-${res.clave}`;
            isNew = true;
        }
        
        const info = res.info || res;
        const numero = info.numero_documento || '---';
        const tipoDoc = info.tipo_nombre || 'Documento';
        const emisor = info.emisor || '';
        const total = info.total ? parseFloat(info.total).toLocaleString('en-US', { style: 'currency', currency: 'USD' }) : '$0.00';
        
        // Estado (Registrado / Ya registrado / No registrado / Ignorado)
        let regClass = 'bg-danger';
        let regText = 'No registrado';
        
        if (info.estado_registro === 'REGISTRADO') {
            regClass = 'bg-success';
            regText = 'Registrado';
        } else if (info.estado_registro === 'YA ESTABA REGISTRADO') {
            regClass = 'bg-success';
            regText = 'Ya registrado';
        } else if (info.estado_registro === 'IGNORADO') {
            regClass = 'bg-dark';
            regText = 'Ignorado';
        }

        const badgeEstado = `<span class="badge ${regClass} bg-opacity-10 border border-${regClass.split('-')[1]} border-opacity-25" style="color: var(--bs-${regClass.split('-')[1]}) !important; width: 110px;">${regText}</span>`;

        // Botón descarga XML
        let btnDownload = '';
        if (res.xml_base64) {
            btnDownload = `<a href="data:application/xml;base64,${res.xml_base64}" download="${res.clave}.xml" class="btn btn-outline-success btn-xs p-1 py-0 ms-2" title="Descargar XML"><i class="bi bi-download"></i></a>`;
        }

        tr.innerHTML = `
            <td class="ps-4 py-2">
                <div class="d-flex flex-column">
                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-10 x-small" style="width: fit-content;">${tipoDoc.toUpperCase()}</span>
                    <div class="small text-muted mt-1" style="font-family: monospace; font-size: 0.7rem;">${res.clave}</div>
                </div>
            </td>
            <td class="py-2 fw-bold text-dark">${numero}</td>
            <td class="py-2 small text-muted">
                <i class="bi bi-person me-1"></i>${emisor}
            </td>
            <td class="py-2 text-end fw-bold text-dark">${total}</td>
            <td class="py-2 text-center">${badgeEstado}</td>
            <td class="pe-4 small text-muted py-2">
                <div class="d-flex align-items-center justify-content-between">
                    <div style="max-width: 300px;">
                        <div class="fw-bold x-small ${info.estado_registro === 'ERROR' ? 'text-danger' : (info.estado_registro === 'IGNORADO' ? 'text-muted' : 'text-primary')} mb-1">${info.estado_registro || ''}</div>
                        <div class="p-2 rounded-2 border shadow-sm x-small ${info.estado_registro === 'ERROR' ? 'bg-danger bg-opacity-10 text-danger border-danger border-opacity-25' : (info.estado_registro === 'IGNORADO' ? 'bg-light text-muted border-secondary border-opacity-10' : 'bg-white text-dark border-light')}" style="font-size: 0.75rem; line-height: 1.2;">
                            <i class="bi ${info.estado_registro === 'ERROR' ? 'bi-exclamation-triangle' : (info.estado_registro === 'IGNORADO' ? 'bi-slash-circle' : 'bi-info-circle')} me-1"></i>
                            ${res.mensaje}
                        </div>
                    </div>
                    <div class="d-flex">
                        ${btnDownload}
                    </div>
                </div>
            </td>
        `;
        if (isNew) {
            tbody.prepend(tr);
        }
    });
}

// --- DOCUMENTOS IGNORADOS (LISTA NEGRA) ---

function listarDocumentosIgnorados() {
    const tbody = document.getElementById('tbodyIgnorados');
    if (!tbody) return;

    fetch(`${BASE_URL}/modulos/descargas_sri/listarDocumentosIgnoradosAjax`)
    .then(res => res.json())
    .then(data => {
        if (data.ok) {
            if (data.data.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">No hay documentos en la lista negra.</td></tr>';
                return;
            }
            // Alcance: todo el RUC, o solo el establecimiento que lo registró (p. ej. una
            // compra eliminada para registrarla en otro establecimiento).
            const esSolo = v => v === true || v === 't' || v === 'true' || v === 1 || v === '1';
            tbody.innerHTML = data.data.map(d => `
                <tr>
                    <td class="ps-3 py-2 small">${escHtml(d.fecha_documento || '---')}</td>
                    <td class="py-2 small font-monospace" style="font-size: 0.7rem;">${escHtml(d.clave_acceso)}</td>
                    <td class="py-2 small fw-bold">${escHtml(d.nombre_proveedor || '---')}</td>
                    <td class="py-2 small">${esSolo(d.solo_establecimiento)
                        ? `<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25" title="Los demás establecimientos del RUC sí pueden descargarlo">Solo ${escHtml(d.empresa_nombre || 'este establecimiento')}</span>`
                        : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Todos los establecimientos</span>'}</td>
                    <td class="py-2 small text-muted">${escHtml(d.observaciones || '---')}</td>
                    <td class="py-2 small">${d.created_at}</td>
                    <td class="py-2 text-center">
                        <button type="button" class="btn btn-link btn-xs text-danger p-0" onclick="eliminarDocumentoIgnorado(${d.id})" title="Eliminar de la lista">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                </tr>
            `).join('');
        }
    })
    .catch(err => {
        console.error(err);
        tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-danger">Error al cargar la lista.</td></tr>';
    });
}

// Auto-extracción de datos desde la clave de acceso
document.getElementById('ignorado_clave_input')?.addEventListener('input', function(e) {
    const val = e.target.value.trim();
    if (val.length === 49) {
        // 1. Extraer Fecha (DDMMYYYY) -> YYYY-MM-DD
        const dia = val.substring(0, 2);
        const mes = val.substring(2, 4);
        const anio = val.substring(4, 8);
        const fecha = `${anio}-${mes}-${dia}`;
        
        // Guardar temporalmente en el dataset para usar al guardar
        this.dataset.fechaAuto = fecha;

        // 2. Extraer RUC (dígitos 11-23)
        const ruc = val.substring(10, 23);

        // 3. Extraer Número de Documento (Estab + PtoEmi + Secuencial)
        const estab = val.substring(24, 27);
        const pto   = val.substring(27, 30);
        const secu  = val.substring(30, 39);
        const numDoc = `${estab}-${pto}-${secu}`;
        this.dataset.numDocAuto = numDoc;

        // 4. Intentar buscar proveedor por RUC en el sistema
        fetch(`${BASE_URL}/modulos/proveedores/getProveedoresAjax?q=${ruc}`)
        .then(res => res.json())
        .then(data => {
            const items = data.data || data.rows || [];
            const obsInput = document.getElementById('ignorado_obs_input');
            const provName = items.length > 0 ? (items[0].razon_social || items[0].nombre) : `RUC ${ruc}`;
            
            this.dataset.nombreAuto = provName;
            
            if (obsInput && !obsInput.value) {
                obsInput.value = `${numDoc} - ${provName} (${fecha})`;
            }
        });
    }
});

function agregarDocumentoIgnorado() {
    const inputClave = document.getElementById('ignorado_clave_input');
    const clave = inputClave.value.trim();
    const obs   = document.getElementById('ignorado_obs_input').value.trim();

    if (clave.length !== 49) {
        Swal.fire('Atención', 'La clave de acceso debe tener 49 dígitos.', 'warning');
        return;
    }

    const formData = new FormData();
    formData.append('clave_acceso', clave);
    formData.append('observaciones', obs);
    formData.append('nombre_proveedor', inputClave.dataset.nombreAuto || '');
    formData.append('fecha_documento', inputClave.dataset.fechaAuto || '');
    formData.append('solo_establecimiento', document.getElementById('ignorado_alcance_input')?.value || '0');

    fetch(`${BASE_URL}/modulos/descargas_sri/agregarDocumentoIgnoradoAjax`, {
        method: 'POST',
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.ok) {
            Swal.fire({ icon: 'success', title: 'Agregado', text: data.mensaje, timer: 2000, showConfirmButton: false });
            inputClave.value = '';
            delete inputClave.dataset.nombreAuto;
            delete inputClave.dataset.fechaAuto;
            document.getElementById('ignorado_obs_input').value = '';
            listarDocumentosIgnorados();
        } else {
            Swal.fire('Error', data.error, 'error');
        }
    })
    .catch(err => {
        console.error(err);
        Swal.fire('Error', 'Problema al conectar con el servidor.', 'error');
    });
}

function eliminarDocumentoIgnorado(id) {
    Swal.fire({
        title: '¿Eliminar de la lista negra?',
        text: 'Este documento podrá ser procesado nuevamente en el futuro.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar'
    }).then((result) => {
        if (result.isConfirmed) {
            const formData = new FormData();
            formData.append('id', id);

            fetch(`${BASE_URL}/modulos/descargas_sri/eliminarDocumentoIgnoradoAjax`, {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.ok) {
                    Swal.fire({ icon: 'success', title: 'Eliminado', text: data.mensaje, timer: 2000, showConfirmButton: false });
                    listarDocumentosIgnorados();
                } else {
                    Swal.fire('Error', data.error, 'error');
                }
            })
            .catch(err => {
                console.error(err);
                Swal.fire('Error', 'Problema al conectar con el servidor.', 'error');
            });
        }
    });
}


// =============================================================================
// DESCARGA AUTOMÁTICA
// =============================================================================

function cargarConfigDescarga() {
    // El historial se carga aparte, NO dentro de la cadena de la configuración:
    // si la empresa no tiene configuración (data.ok = false) o el fetch falla,
    // la cadena se cortaba antes y la tabla quedaba en "Cargando historial...".
    cargarHistorialDescargas();
    cargarRecepcionEntreEmpresas();

    fetch(`${BASE_URL}/modulos/descargas_sri/obtenerConfigDescargaAjax`)
        .then(r => r.json())
        .then(data => {
            if (!data.ok) return;
            const c = data.config;

            // sri_usuario viene prellenado desde PHP (RUC de la empresa activa)

            // Radio estado
            const radioActivo   = document.getElementById('auto_estado_activo');
            const radioInactivo = document.getElementById('auto_estado_inactivo');
            if (radioActivo && radioInactivo) {
                radioActivo.checked   = c.estado === 'activo';
                radioInactivo.checked = c.estado !== 'activo';
            }

            // Badge de estado junto al título del acordeón de configuración
            actualizarBadgeEstado(c.estado);

            // Badge clave guardada
            const badge = document.getElementById('auto_clave_guardada_badge');
            if (badge) badge.classList.toggle('d-none', !c.sri_clave_guardada);

            // Última ejecución
            renderUltimoEstado(c);
        })
        .catch(err => console.error('Error cargando config descarga:', err));
}

function actualizarBadgeEstado(estado) {
    const badge = document.getElementById('auto_estado_badge');
    if (!badge) return;
    const activo = estado === 'activo';
    badge.textContent = activo ? 'Activo' : 'Inactivo';
    badge.className = 'badge ms-2 ' + (activo
        ? 'bg-success bg-opacity-10 text-success border border-success border-opacity-25'
        : 'bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25');
    badge.style.fontSize = '0.7rem';
}

function renderUltimoEstado(c) {
    const card = document.getElementById('auto_ultimo_estado_card');
    if (!card) return;

    if (!c.ultima_descarga) {
        card.innerHTML = '<p class="text-muted small mb-0"><i class="bi bi-info-circle me-1"></i>Sin ejecuciones registradas todavía.</p>';
        return;
    }

    const estadoClass = c.ultimo_estado === 'completado'
        ? 'bg-success text-success border-success'
        : c.ultimo_estado === 'parcial'
            ? 'bg-warning text-warning border-warning'
            : 'bg-danger text-danger border-danger';

    card.innerHTML = `
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <div>
                <div class="x-small text-muted">Última ejecución</div>
                <div class="fw-bold small">${c.ultima_descarga || '---'}</div>
            </div>
            <div>
                <span class="badge bg-opacity-10 border border-opacity-25 ${estadoClass}" style="font-size:0.75rem;">
                    ${(c.ultimo_estado || 'desconocido').toUpperCase()}
                </span>
            </div>
        </div>
        ${c.ultimo_mensaje ? `<div class="mt-2 small text-muted border-top pt-2">${c.ultimo_mensaje}</div>` : ''}
    `;
}

// ── Documentos emitidos por otras empresas del sistema ──────────────────────
function cargarRecepcionEntreEmpresas() {
    // La pestaña «Documentos del sistema» aparece solo si está disponible.
    const card = document.getElementById('tab-entre-empresas-item');
    if (!card) return;
    fetch(`${BASE_URL}/modulos/descargas_sri/obtenerRecepcionEntreEmpresasAjax`)
        .then(r => r.json())
        .then(data => {
            if (!data.ok || !data.config || !data.config.disponible) return;
            const c = data.config;
            card.classList.remove('d-none');
            const sw = document.getElementById('entre_empresas_recibir');
            sw.checked  = !!c.recibir;
            sw.disabled = !c.puede_configurar;

            const r = c.resumen || {};
            const partes = [];
            if (r.registrado) partes.push(`<span class="text-success fw-semibold">${r.registrado} registrado(s)</span>`);
            if (r.existente)  partes.push(`${r.existente} ya existían`);
            if (r.pendiente)  partes.push(`${r.pendiente} en cola`);
            if (r.ignorado)   partes.push(`${r.ignorado} ignorado(s)`);
            if (r.error)      partes.push(`<span class="text-danger fw-semibold">${r.error} con error</span>`);
            document.getElementById('entre_empresas_resumen').innerHTML = partes.length
                ? `<span class="text-muted">Últimos 30 días:</span> ${partes.join(' · ')}`
                : '';
        })
        .catch(() => {});
}

let guardandoEntreEmpresas = false;
function guardarRecepcionEntreEmpresas(sw) {
    if (guardandoEntreEmpresas) return;
    guardandoEntreEmpresas = true;
    sw.disabled = true;

    const formData = new FormData();
    formData.append('recibir', sw.checked ? '1' : '0');

    fetch(`${BASE_URL}/modulos/descargas_sri/guardarRecepcionEntreEmpresasAjax`, { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                Swal.fire({ icon: 'success', title: 'Guardado', text: data.mensaje, timer: 2500, showConfirmButton: false });
            } else {
                sw.checked = !sw.checked;
                Swal.fire('Error', data.error || 'No se pudo guardar.', 'error');
            }
        })
        .catch(() => {
            sw.checked = !sw.checked;
            Swal.fire('Error', 'Error de conexión.', 'error');
        })
        .finally(() => {
            guardandoEntreEmpresas = false;
            sw.disabled = false;
        });
}

function guardarConfigDescarga() {
    // La tarjeta de credenciales solo existe para nivel 2 y 3: en nivel 1 la vista no la
    // pinta, así que estos campos no están en el DOM y leerlos daría un error. El servidor
    // lo revalida igual (guardarConfigDescargaAjax responde 403).
    const inpUsuario = document.getElementById('auto_sri_usuario');
    const inpClave   = document.getElementById('auto_sri_clave');
    if (!inpUsuario || !inpClave) return;

    const usuario = inpUsuario.value.trim();
    const clave   = inpClave.value;
    const estado  = document.querySelector('input[name="auto_estado"]:checked')?.value || 'inactivo';

    if (!usuario) {
        Swal.fire('Atención', 'Debe ingresar el usuario SRI en Línea.', 'warning');
        return;
    }

    const formData = new FormData();
    formData.append('sri_usuario', usuario);
    formData.append('sri_clave', clave);
    formData.append('estado', estado);
    // El tipo de documento ya no se configura aquí; se elige por ejecución en la descarga semiautomática.
    formData.append('tipos_documento', 'todos');

    fetch(`${BASE_URL}/modulos/descargas_sri/guardarConfigDescargaAjax`, {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data.ok) {
            Swal.fire({ icon: 'success', title: 'Guardado', text: data.mensaje, timer: 2500, showConfirmButton: false });
            if (inpClave) inpClave.value = '';
            cargarConfigDescarga();
        } else {
            Swal.fire('Error', data.error || 'No se pudo guardar.', 'error');
        }
    })
    .catch(err => {
        console.error(err);
        Swal.fire('Error', 'Problema de conexión.', 'error');
    });
}


function cargarHistorialDescargas() {
    const tbody = document.getElementById('tbodyHistorialDescargas');
    if (!tbody) return;

    const limite = document.getElementById('historial_limite')?.value || 20;
    fetch(`${BASE_URL}/modulos/descargas_sri/historialDescargasAjax?limite=${limite}`)
        .then(r => r.json())
        .then(data => {
            if (!data.ok || !data.data.length) {
                tbody.innerHTML = '<tr><td colspan="8" class="text-center py-4 text-muted">Sin registros de descargas todavía.</td></tr>';
                return;
            }

            tbody.innerHTML = data.data.map(row => {
                const estadoClass = row.estado === 'completado'
                    ? 'bg-success text-success border-success'
                    : row.estado === 'error'
                        ? 'bg-danger text-danger border-danger'
                        : 'bg-warning text-warning border-warning';

                const origenIcon = row.origen === 'manual'
                    ? '<i class="bi bi-person-fill text-primary" title="Manual"></i>'
                    : row.origen === 'empresa_sistema'
                        ? '<i class="bi bi-diagram-3 text-success" title="Emitido por una empresa del sistema"></i>'
                        : '<i class="bi bi-robot text-muted" title="Automático (cron)"></i>';

                return `<tr>
                    <td class="ps-3 py-1" style="white-space:nowrap;">${row.fecha_proceso}</td>
                    <td class="py-1" style="white-space:nowrap;">${row.fecha_desde} → ${row.fecha_hasta}</td>
                    <td class="py-1 text-center fw-bold text-success">${row.total_nuevos}</td>
                    <td class="py-1 text-center text-muted">${row.total_existentes}</td>
                    <td class="py-1 text-center ${row.total_errores > 0 ? 'text-danger fw-bold' : 'text-muted'}">${row.total_errores}</td>
                    <td class="py-1 text-center">
                        <span class="badge bg-opacity-10 border border-opacity-25 ${estadoClass}" style="font-size:0.7rem;">${row.estado}</span>
                    </td>
                    <td class="py-1 text-center">${origenIcon}</td>
                    <td class="py-1 text-center pe-2">
                        <button class="btn btn-outline-secondary btn-xs py-0 px-1" title="Ver detalle" onclick="verDetalleLog(${row.id})">
                            <i class="bi bi-zoom-in"></i>
                        </button>
                    </td>
                </tr>`;
            }).join('');
        })
        .catch(err => {
            console.error(err);
            tbody.innerHTML = '<tr><td colspan="8" class="text-center py-3 text-danger">Error al cargar el historial.</td></tr>';
        });
}

function verDetalleLog(idLog) {
    fetch(`${BASE_URL}/modulos/descargas_sri/detalleLogAjax?id=${idLog}`)
        .then(r => r.json())
        .then(data => {
            if (!data.ok) { alert(data.error); return; }

            const log     = data.log;
            const detalle = data.detalle || {};
            const claves  = detalle.claves || [];
            const debug   = detalle.debug  || [];

            const estadoBadge = log.estado === 'completado'
                ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">completado</span>'
                : '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">error</span>';

            const filasClaves = claves.length
                ? claves.map(c => {
                    const est = (c.estado || '').toUpperCase();
                    const estadoColor = est === 'REGISTRADO' ? 'text-success'
                                      : (est === 'YA ESTABA REGISTRADO' || est === 'YA_EXISTE' || est === 'EXISTENTE') ? 'text-muted'
                                      : est === 'IGNORADO' ? 'text-warning'
                                      : 'text-danger';
                    const monto = (c.total !== null && c.total !== undefined && c.total !== '')
                        ? '$' + Number(c.total).toFixed(2) : '';
                    // Los logs antiguos solo guardaban la clave; si no hay número de
                    // documento se muestra la clave para no dejar la celda vacía.
                    const doc = c.numero
                        ? `<div class="fw-semibold">${escHtml(c.numero)}</div>
                           ${c.tipo ? `<div class="text-muted" style="font-size:0.68rem;">${escHtml(c.tipo)}</div>` : ''}`
                        : `<div class="text-break" style="font-size:0.68rem;">${escHtml(c.clave || '—')}</div>`;

                    return `<tr>
                        <td class="py-1 small" style="max-width:150px;">${doc}</td>
                        <td class="py-1 small text-truncate" style="max-width:150px;" title="${escHtml(c.emisor || '')}">${escHtml(c.emisor || '—')}</td>
                        <td class="py-1 small text-end text-nowrap">${monto}</td>
                        <td class="py-1 small fw-bold ${estadoColor}">${escHtml(c.estado || '—')}</td>
                        <td class="py-1 small text-muted">${escHtml(c.msg || '')}</td>
                    </tr>`;
                }).join('')
                : '<tr><td colspan="5" class="text-center py-3 text-muted small">Sin documentos procesados.</td></tr>';

            const debugHtml = debug.length
                ? `<div class="mt-3 border-top pt-3">
                    <div class="small fw-bold text-muted mb-1"><i class="bi bi-terminal me-1"></i>Log del scraper</div>
                    <pre class="bg-dark text-light rounded p-2 small" style="max-height:150px;overflow-y:auto;font-size:0.7rem;">${debug.map(l => escHtml(l)).join('\n')}</pre>
                   </div>`
                : '';

            let fotoHtml = '';
            const screenshotLog = debug.find(l => l.includes('📸 Screenshot:'));
            if (screenshotLog) {
                const filename = screenshotLog.split('📸 Screenshot:')[1].trim();
                // Determinar el path publico asumiendo estructura estandar
                const fotoUrl = window.location.href.includes('/public/') 
                    ? `${BASE_URL}/sri_debug/${filename}` 
                    : `${window.location.origin}/sri_debug/${filename}`; // o depender de BASE_URL

                fotoHtml = `
                    <div class="mt-3 border-top pt-3">
                        <div class="small fw-bold text-primary mb-2"><i class="bi bi-camera text-primary me-1"></i>Evidencia fotográfica del portal SRI</div>
                        <a href="${BASE_URL}/sri_debug/${filename}" target="_blank" class="d-block border rounded p-1 bg-light text-center" style="text-decoration:none;">
                            <img src="${BASE_URL}/sri_debug/${filename}" class="img-fluid rounded" style="max-height: 350px; object-fit: contain;" alt="Evidencia">
                            <div class="small text-primary mt-1"><i class="bi bi-zoom-in me-1"></i>Clic para ampliar foto original</div>
                        </a>
                    </div>
                `;
            }

            const errorHtml = detalle.error
                ? `<div class="alert alert-danger py-2 small mt-2"><i class="bi bi-exclamation-triangle me-1"></i>${escHtml(detalle.error)}</div>`
                : '';

            Swal.fire({
                title: `Detalle del log #${idLog}`,
                width: '900px',
                html: `
                    <div class="text-start">
                        <div class="d-flex flex-wrap gap-3 mb-3 small">
                            <div><span class="text-muted">Fecha:</span> <strong>${log.fecha_proceso_fmt || log.fecha_proceso}</strong></div>
                            <div><span class="text-muted">Período:</span> <strong>${log.fecha_desde} → ${log.fecha_hasta}</strong></div>
                            <div><span class="text-muted">Estado:</span> ${estadoBadge}</div>
                            <div><span class="text-muted">Duración:</span> <strong>${log.duracion_seg ?? '—'}s</strong></div>
                            <div><span class="text-muted">Origen:</span> <strong>${log.origen}</strong></div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col text-center p-2 bg-success bg-opacity-10 rounded">
                                <div class="fw-bold text-success fs-5">${log.total_nuevos}</div>
                                <div class="small text-muted">Nuevos</div>
                            </div>
                            <div class="col text-center p-2 bg-secondary bg-opacity-10 rounded">
                                <div class="fw-bold text-secondary fs-5">${log.total_existentes}</div>
                                <div class="small text-muted">Ya existían</div>
                            </div>
                            <div class="col text-center p-2 bg-warning bg-opacity-10 rounded">
                                <div class="fw-bold text-warning fs-5">${log.total_ignorados}</div>
                                <div class="small text-muted">Ignorados</div>
                            </div>
                            <div class="col text-center p-2 bg-danger bg-opacity-10 rounded">
                                <div class="fw-bold text-danger fs-5">${log.total_errores}</div>
                                <div class="small text-muted">Errores</div>
                            </div>
                        </div>
                        ${errorHtml}
                        <div class="table-responsive border rounded" style="max-height:220px;overflow-y:auto;">
                            <table class="table table-sm mb-0" style="font-size:0.78rem;">
                                <thead class="bg-light sticky-top">
                                    <tr>
                                        <th class="py-1 ps-2">Documento</th>
                                        <th class="py-1">Emisor</th>
                                        <th class="py-1 text-end">Total</th>
                                        <th class="py-1">Estado</th>
                                        <th class="py-1">Detalle</th>
                                    </tr>
                                </thead>
                                <tbody>${filasClaves}</tbody>
                            </table>
                        </div>
                        ${fotoHtml}
                        ${debugHtml}
                    </div>`,
                confirmButtonText: 'Cerrar',
                showClass: { popup: '' },
            });
        })
        .catch(err => { console.error(err); alert('Error al cargar el detalle.'); });
}

function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
}


// El servidor ingresa al SRI con la empresa activa (el usuario solo ve el avance) y la extensión
// abre Comprobantes recibidos con esa sesión. Con una extensión anterior a la 1.23.0, o si el
// ingreso del servidor no está disponible, la extensión ingresa a la vista en el portal.
function generarDescargaSri() {
    Swal.fire({
        title: 'Antes de continuar',
        text: 'Si cambiaste la clave del SRI recientemente, actualízala primero en la configuración de esta empresa. Si la clave guardada en el sistema no coincide con la del SRI, el login fallará y el SRI puede bloquear al usuario tras varios intentos incorrectos.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya está actualizada, continuar',
        cancelButtonText: 'Cancelar',
    }).then((result) => {
        if (!result.isConfirmed) return;
        ejecutarGenerarDescargaSri();
    });
}

// Pide algo a la extensión (content_sistema.js). null = no respondió: no está o es anterior.
function pedirExtensionSri(tipo, datos, espera) {
    return new Promise((resolve) => {
        const id = Date.now() + '-' + Math.random();
        const fin = (r) => { clearTimeout(reloj); window.removeEventListener('message', oir); resolve(r); };
        const oir = (e) => {
            if (e.source !== window || !e.data || e.data.source !== 'cmg-extension' || e.data.id !== id) return;
            fin(e.data);
        };
        const reloj = setTimeout(() => fin(null), espera);
        window.addEventListener('message', oir);
        window.postMessage({ source: 'cmg-sistema', tipo, id, ...datos }, location.origin);
    });
}

// Ingreso desde el servidor. Devuelve el resultado final, o null si se cortó la respuesta.
async function ingresarSriDesdeServidor(onProgreso) {
    let fin = null;
    const leer = (linea) => {
        let ev; try { ev = JSON.parse(linea); } catch (e) { return; }
        if (ev.type === 'progress') onProgreso(ev.pct, ev.message);
        else if (ev.type === 'finish') fin = ev;
    };
    try {
        const resp = await fetch(`${BASE_URL}/modulos/descargas_sri/abrirSesionSriAjax`, { method: 'POST' });
        const reader = resp.body.getReader();
        const dec = new TextDecoder();
        let buf = '';
        while (true) {
            const { value, done } = await reader.read();
            if (done) break;
            buf += dec.decode(value, { stream: true });
            let p;
            while ((p = buf.indexOf('\n')) >= 0) { leer(buf.slice(0, p)); buf = buf.slice(p + 1); }
        }
        leer(buf);
    } catch (err) {
        console.error(err);
    }
    return fin;
}

// Ingreso a la vista, como antes de la 1.23.0: marca la empresa y abre el portal.
async function abrirSriALaVista(conExtension) {
    const data = await fetch(`${BASE_URL}/modulos/descargas_sri/marcarLoginPendienteAjax`, { method: 'POST' }).then(r => r.json());
    if (!data.ok) throw new Error(data.error || 'No se pudo iniciar la descarga.');
    if (conExtension) {
        // La abre la extensión: tras la espera, el navegador bloquearía un window.open.
        const r = await pedirExtensionSri('abrir_sri', { respaldo: true }, 15000);
        if (!r || !r.ok) throw new Error('La extensión no pudo abrir el SRI. Recargue esta página y vuelva a intentar.');
        return;
    }
    window.open('https://srienlinea.sri.gob.ec/comprobantes-electronicos-internet/pages/consultas/recibidos/comprobantesRecibidos.jsf', '_blank');
}

let generandoDescargaSri = false;
async function ejecutarGenerarDescargaSri() {
    if (generandoDescargaSri) return;
    generandoDescargaSri = true;
    const btn = document.getElementById('btnGenerarDescargaSri');
    if (btn) btn.disabled = true;
    try {
        const ext = await pedirExtensionSri('ping', {}, 1200);
        if (ext && ext.recargar) {
            await Swal.fire('Recargue la página', 'La extensión de Chrome se actualizó. Recargue esta página y vuelva a pulsar «Generar descarga del SRI».', 'info');
            return;
        }
        if (!ext || !ext.ok) {
            await abrirSriALaVista(false);
            return;
        }

        Swal.fire({
            title: 'Ingresando al SRI...',
            html: '<div id="sri-sesion-progreso" class="small text-muted" role="status">Conectando con el SRI...</div>'
                + '<div class="progress mt-2" style="height:6px;"><div id="sri-sesion-barra" class="progress-bar" style="width:5%"></div></div>'
                + '<div class="small text-muted mt-2">Comprobantes recibidos se abrirá sola cuando esté lista. Puede tardar hasta un par de minutos.</div>',
            allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
        });
        const progreso = (pct, msg) => {
            const t = document.getElementById('sri-sesion-progreso'); if (t) t.textContent = msg || '';
            const b = document.getElementById('sri-sesion-barra'); if (b) b.style.width = Math.max(5, Math.min(100, pct || 0)) + '%';
        };

        const fin = await ingresarSriDesdeServidor(progreso);
        if (fin && !fin.ok && !fin.respaldo) {
            Swal.fire('Atención', fin.mensaje || 'No se pudo ingresar al SRI.', 'warning');
            return;
        }
        if (!fin || !fin.ok) {
            progreso(100, 'Se continuará en el portal del SRI...');
            await abrirSriALaVista(true);
            Swal.close();
            return;
        }
        progreso(100, 'Abriendo Comprobantes recibidos...');
        const r = await pedirExtensionSri('abrir_sri', {}, 60000);
        if (!r || !r.ok) throw new Error((r && r.error) || 'La extensión no pudo abrir el SRI. Recargue esta página y vuelva a intentar.');
        Swal.close();
    } catch (err) {
        console.error(err);
        Swal.fire('Atención', err.message || 'Problema de conexión con el sistema.', 'warning');
    } finally {
        generandoDescargaSri = false;
        if (btn) btn.disabled = false;
    }
}

// "Descarga Automática" es ahora la pestaña activa por defecto. Antes su
// configuración e historial se cargaban con el onclick de la pestaña; al no
// haber clic inicial, hay que dispararlo al abrir la página.
document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('tab-auto') && typeof cargarConfigDescarga === 'function') {
        cargarConfigDescarga();
    }
});
