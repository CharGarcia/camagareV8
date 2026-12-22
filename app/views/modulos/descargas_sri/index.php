<?php

/** @var string $titulo */
/** @var string $rucEmpresa */
/** @var array $perm */
$base = rtrim(BASE_URL ?? '', '/');
$rucEmpresa = htmlspecialchars($rucEmpresa ?? '');
?>

<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0 fw-bold text-dark"><i class="bi bi-cloud-arrow-down text-primary me-2"></i><?= htmlspecialchars($titulo) ?></h4>
    </div>

    <div class="card border-0 shadow-sm rounded-3">
        <div class="card-header bg-white border-bottom-0 pt-3 pb-0 px-4">
            <ul class="nav nav-tabs border-bottom" id="descargasTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active fw-semibold text-primary" id="tab-auto-btn" data-bs-toggle="tab" data-bs-target="#tab-auto" type="button" role="tab" aria-controls="tab-auto" aria-selected="true" onclick="cargarConfigDescarga()">
                        <i class="bi bi-robot me-1"></i> Descarga Automática
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold text-muted" id="tab-clave-btn" data-bs-toggle="tab" data-bs-target="#tab-clave" type="button" role="tab" aria-controls="tab-clave" aria-selected="false">
                        <i class="bi bi-key me-1"></i> Por Clave de Acceso
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold text-muted" id="tab-txt-btn" data-bs-toggle="tab" data-bs-target="#tab-txt" type="button" role="tab" aria-controls="tab-txt" aria-selected="false">
                        <i class="bi bi-file-earmark-text me-1"></i> Por Archivo TXT (SRI)
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold text-muted" id="tab-xml-btn" data-bs-toggle="tab" data-bs-target="#tab-xml" type="button" role="tab" aria-controls="tab-xml" aria-selected="false">
                        <i class="bi bi-filetype-xml me-1"></i> Carga Masiva XML
                    </button>
                </li>
                <?php if (!empty($mostrarPdf)): ?>
                <!-- Solo si la empresa tiene IA propia o el usuario es superadministrador. -->
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold text-muted" id="tab-pdf-btn" data-bs-toggle="tab" data-bs-target="#tab-pdf" type="button" role="tab" aria-controls="tab-pdf" aria-selected="false">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Desde PDF
                    </button>
                </li>
                <?php endif; ?>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold text-muted" id="tab-manual-btn" data-bs-toggle="tab" data-bs-target="#tab-manual" type="button" role="tab" aria-controls="tab-manual" aria-selected="false">
                        <i class="bi bi-pencil-square me-1"></i> Ingreso manual
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link fw-semibold text-muted" id="tab-ignorados-btn" data-bs-toggle="tab" data-bs-target="#tab-ignorados" type="button" role="tab" aria-controls="tab-ignorados" aria-selected="false" onclick="listarDocumentosIgnorados()">
                        <i class="bi bi-slash-circle me-1"></i> Claves a no registrar
                    </button>
                </li>
                <!-- Se muestra solo si la recepción entre empresas está disponible (la muestra el JS). -->
                <li class="nav-item d-none" role="presentation" id="tab-entre-empresas-item">
                    <button class="nav-link fw-semibold text-muted" id="tab-entre-empresas-btn" data-bs-toggle="tab" data-bs-target="#tab-entre-empresas" type="button" role="tab" aria-controls="tab-entre-empresas" aria-selected="false">
                        <i class="bi bi-diagram-3 me-1"></i> Documentos del sistema
                    </button>
                </li>
            </ul>
        </div>

        <div class="card-body px-4 py-4">
            <div class="tab-content" id="descargasTabsContent">

                <!-- Tab: Clave de Acceso -->
                <div class="tab-pane fade" id="tab-clave" role="tabpanel" aria-labelledby="tab-clave-btn">
                    <div class="row">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Clave de Acceso</label>
                            <input type="text" id="clave_acceso_input" class="form-control form-control-sm shadow-none" maxlength="49" placeholder="Ingrese la clave de acceso de 49 dígitos..." inputmode="numeric">
                            <div class="form-text">Ejemplo: 0101202401179000000000120010000000000001234567812</div>
                            <button type="button" class="btn btn-primary btn-sm mt-3 shadow-sm px-4" id="btnProcesarClaves" onclick="consultarClaveAcceso()">
                                <i class="bi bi-search me-1"></i> Consultar
                            </button>
                        </div>
                        <div class="col-md-6 border-start">
                            <div class="p-3 bg-light rounded text-muted small">
                                <h6 class="fw-bold"><i class="bi bi-info-circle me-1"></i>Instrucciones</h6>
                                <p class="mb-1">1. Ingrese una clave de acceso de comprobantes electrónicos (49 dígitos).</p>
                                <p class="mb-1">2. El sistema consulta el documento autorizado en el SRI y lo muestra en una ventana con todo su detalle, <strong>sin registrarlo todavía</strong>.</p>
                                <p class="mb-0">3. Revise la información y pulse <strong>Registrar</strong> para cargarlo al sistema o <strong>Cancelar</strong> para descartarlo. El resultado queda en la tabla inferior.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab: Archivo TXT -->
                <div class="tab-pane fade" id="tab-txt" role="tabpanel" aria-labelledby="tab-txt-btn">
                    <div class="row">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Subir archivo TXT descargado del SRI</label>
                            <input type="file" class="form-control form-control-sm shadow-none" id="archivo_txt_input" accept=".txt">
                            <div class="form-text">Sube el archivo .txt que descargas desde la plataforma del SRI.</div>

                            <div id="txt_claves_detectadas" class="d-none mt-3 p-3 bg-success bg-opacity-10 border border-success border-opacity-25 rounded-3">
                                <strong class="text-success" id="txt_total_claves">0</strong> <span class="text-success small">claves detectadas listas para descargar.</span>
                                <button type="button" class="btn btn-success btn-sm ms-3" id="btnDescargarTxtSRI" onclick="iniciarDescargaClavesTxt()">
                                    <i class="bi bi-play-circle me-1"></i> Iniciar Descarga
                                </button>
                            </div>

                        </div>
                        <div class="col-md-6 border-start">
                            <div class="p-3 bg-light rounded text-muted small">
                                <h6 class="fw-bold"><i class="bi bi-info-circle me-1"></i>Instrucciones</h6>
                                <p class="mb-1">1. Descargue el reporte en formato TXT desde la plataforma de SRI en línea (Comprobantes Electrónicos Recibidos).</p>
                                <p class="mb-1">2. Cargue el archivo aquí. El sistema detectará automáticamente todas las claves de acceso contenidas.</p>
                                <p class="mb-0">3. Inicie el proceso para descargar y registrar cada XML.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab: Masivo XML -->
                <div class="tab-pane fade" id="tab-xml" role="tabpanel" aria-labelledby="tab-xml-btn">
                    <div class="row">
                        <div class="col-md-6">
                            <label class="form-label fw-bold small text-muted">Seleccionar Carpeta o Archivos XML</label>
                            <input type="file" class="form-control form-control-sm shadow-none" id="archivos_xml_input" accept=".xml" multiple webkitdirectory directory>
                            <div class="form-text">Puedes subir múltiples archivos XML o seleccionar una carpeta entera. No hay límite de archivos: se envían por lotes de 10.</div>

                            <button type="button" class="btn btn-primary btn-sm mt-3 shadow-sm px-4" id="btnProcesarXml" onclick="procesarArchivosXml()">
                                <i class="bi bi-upload me-1"></i> Procesar XMLs
                            </button>
                        </div>
                        <div class="col-md-6 border-start">
                            <div class="p-3 bg-light rounded text-muted small">
                                <h6 class="fw-bold"><i class="bi bi-info-circle me-1"></i>Instrucciones</h6>
                                <p class="mb-1">1. Si ya tiene descargados los archivos XML físicos en su computadora, utilice esta opción.</p>
                                <p class="mb-1">2. Al seleccionar la carpeta, el sistema cargará y validará todos los comprobantes masivamente.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab: Desde PDF (RIDE). El PDF se lee con IA, el usuario revisa y aprueba,
                     y recién entonces se registra (DescargaPdfService). No consulta al SRI. -->
                <?php if (!empty($mostrarPdf)): ?>
                <div class="tab-pane fade" id="tab-pdf" role="tabpanel" aria-labelledby="tab-pdf-btn">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="d-flex flex-wrap align-items-start gap-2">
                                <div style="width:230px">
                                    <label class="form-label fw-bold small text-muted d-block" for="pdf_tipo_documento">Tipo de documento</label>
                                    <select id="pdf_tipo_documento" class="form-select form-select-sm shadow-none">
                                        <option value="">Detectar automáticamente</option>
                                        <?php foreach (\App\Helpers\ComprobantePdf::TIPOS as $codTipoPdf => $nomTipoPdf): ?>
                                            <option value="<?= $codTipoPdf ?>"><?= htmlspecialchars($nomTipoPdf) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div style="width:330px">
                                    <label class="form-label fw-bold small text-muted d-block" for="archivos_pdf_input">Archivos PDF</label>
                                    <input type="file" class="form-control form-control-sm shadow-none" id="archivos_pdf_input" accept="application/pdf,.pdf" multiple>
                                </div>
                            </div>
                            <div class="form-text">Puede elegir varios PDF (hasta 10, de 5 MB cada uno). Cada uno se revisa y se aprueba por separado.</div>

                            <button type="button" class="btn btn-primary btn-sm mt-3 shadow-sm px-4" id="btnLeerPdf" onclick="leerArchivosPdf()">
                                <i class="bi bi-search me-1"></i> Leer PDF
                            </button>
                            <?php if (!empty($empresasIa)): ?>
                                <!-- Solo superadministrador (nivel 3): leer con la cuenta de IA de otra
                                     empresa. El endpoint revalida el nivel; aquí solo se pinta el botón. -->
                                <button type="button" class="btn btn-outline-secondary btn-sm mt-3 ms-1" id="btnIaOtraEmpresa" onclick="elegirIaOtraEmpresa()" title="Leer con la cuenta de IA de otra empresa (solo superadministrador)">
                                    <i class="bi bi-robot me-1"></i> Usar IA de otra empresa
                                </button>
                                <div class="small mt-2 d-none" id="pdf_ia_prestada">
                                    <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">
                                        <i class="bi bi-robot me-1"></i>Leyendo con la IA de: <strong id="pdf_ia_prestada_nombre"></strong>
                                    </span>
                                    <a href="#" class="ms-1 text-danger" onclick="quitarIaOtraEmpresa();return false;" title="Volver a la IA de esta empresa"><i class="bi bi-x-circle"></i></a>
                                    <div class="text-muted mt-1">El consumo se carga a la cuenta de IA de esa empresa. El comprobante se registra en la empresa actual.</div>
                                </div>
                            <?php endif; ?>

                            <!-- Mismo diseño que el detalle de Factura de Venta (y que la ventana de revisión). -->
                            <div class="border rounded-3 overflow-hidden bg-white shadow-sm mt-3 d-none" id="pdf_cola_wrap">
                                <div class="table-responsive" style="max-height: 350px;">
                                    <table class="table table-sm table-detalle pdf-cola mb-0 align-middle">
                                        <thead>
                                            <tr class="table-light border-bottom">
                                                <th class="ps-3 py-2 small fw-bold text-muted">Archivo</th>
                                                <th class="py-2 small fw-bold text-muted">Documento</th>
                                                <th class="py-2 small fw-bold text-muted text-center" style="width: 110px;">Estado</th>
                                                <th class="py-2" style="width: 90px;"></th>
                                            </tr>
                                        </thead>
                                        <tbody id="pdf_cola_tbody"></tbody>
                                    </table>
                                </div>
                                <div class="p-2 border-top bg-light d-flex justify-content-between align-items-center">
                                    <span class="small text-muted ps-1">Pulse <strong>Revisar</strong> en cada archivo para aprobarlo.</span>
                                    <div class="small fw-bold text-muted pe-3">Archivos: <span id="pdf_cola_count">0</span></div>
                                </div>
                            </div>
                            <style>
                                .pdf-cola th { font-size: 0.7rem; text-transform: uppercase; padding: 4px 8px; white-space: nowrap; }
                                .pdf-cola td { font-size: 0.8rem; padding: 6px 8px; }
                                .pdf-cola tbody tr:hover { background-color: rgba(13, 110, 253, 0.03); }
                            </style>
                        </div>
                        <div class="col-md-6 border-start">
                            <div class="p-3 bg-light rounded text-muted small">
                                <h6 class="fw-bold"><i class="bi bi-info-circle me-1"></i>Instrucciones</h6>
                                <p class="mb-1">1. Use esta opción cuando solo tiene el <strong>PDF</strong> del comprobante (RIDE) y no su XML.</p>
                                <p class="mb-1">2. El sistema lee los datos del PDF con inteligencia artificial y se los muestra para que los <strong>revise y corrija</strong>.</p>
                                <p class="mb-1">3. Cuando usted aprueba, el comprobante se registra igual que uno descargado del SRI. Antes se comprueba que <strong>no exista ya</strong> en el sistema.</p>
                                <p class="mb-1">4. Sirve para facturas, liquidaciones de compra, notas de crédito, notas de débito y comprobantes de retención.</p>
                                <p class="mb-0"><i class="bi bi-exclamation-triangle me-1"></i>Si tiene el XML, prefiera <em>Carga Masiva XML</em>: el XML es el documento firmado; el PDF es solo su impresión. Requiere tener configurada la IA de la empresa (Anthropic) en <em>IA Soporte → Configuración</em>.</p>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Tab: Ingreso manual. Solo comprobantes EMITIDOS por la empresa (el SRI no
                     entrega su XML). Mismo formulario y registro que «Desde PDF», sin IA. -->
                <div class="tab-pane fade" id="tab-manual" role="tabpanel" aria-labelledby="tab-manual-btn">
                    <div class="row">
                        <div class="col-md-6">
                            <div class="d-flex flex-wrap align-items-start gap-2">
                                <!-- El tipo de documento se elige en la ventana (o lo completa la clave de acceso). -->
                                <div style="width:330px">
                                    <label class="form-label fw-bold small text-muted d-block" for="manual_pdf_input">PDF de respaldo (opcional)</label>
                                    <input type="file" class="form-control form-control-sm shadow-none" id="manual_pdf_input" accept="application/pdf,.pdf">
                                </div>
                            </div>
                            <div class="form-text">El PDF no se lee: sirve para tenerlo a la vista mientras digita y queda guardado como respaldo.</div>

                            <button type="button" class="btn btn-primary btn-sm mt-3 shadow-sm px-4" id="btnNuevoManual" onclick="rpNuevoManual()">
                                <i class="bi bi-plus-lg me-1"></i> Nuevo comprobante
                            </button>
                        </div>
                        <div class="col-md-6 border-start">
                            <div class="p-3 bg-light rounded text-muted small">
                                <h6 class="fw-bold"><i class="bi bi-info-circle me-1"></i>Instrucciones</h6>
                                <p class="mb-1">1. Use esta opción para comprobantes <strong>emitidos por esta empresa</strong> cuyo XML no entrega el SRI (solo el PDF).</p>
                                <p class="mb-1">2. Escriba primero la <strong>clave de acceso</strong>: el sistema completa el tipo, el número y la fecha. El emisor ya viene con los datos de la empresa.</p>
                                <p class="mb-1">3. Complete el cliente o proveedor, el detalle, el IVA, los pagos o las retenciones, y pulse <strong>Aprobar y registrar</strong>.</p>
                                <p class="mb-0">4. El comprobante queda registrado como <strong>autorizado</strong>. Antes se comprueba que no exista ya en el sistema.</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab: Documentos Ignorados -->
                <div class="tab-pane fade" id="tab-ignorados" role="tabpanel" aria-labelledby="tab-ignorados-btn">
                    <div class="row mb-3 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label fw-bold small text-muted">Clave de Acceso a Ignorar</label>
                            <input type="text" id="ignorado_clave_input" class="form-control form-control-sm" maxlength="49" placeholder="49 dígitos...">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold small text-muted">No descargar en</label>
                            <select id="ignorado_alcance_input" class="form-select form-select-sm"
                                    title="Todos los establecimientos del RUC, o solo en este (para registrarlo en otro establecimiento)">
                                <option value="0" selected>Todos los establecimientos</option>
                                <option value="1">Solo este establecimiento</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold small text-muted">Observaciones (Opcional)</label>
                            <input type="text" id="ignorado_obs_input" class="form-control form-control-sm" placeholder="Ej: Error en el SRI, Duplicado, etc.">
                        </div>
                        <div class="col-md-2">
                            <button type="button" class="btn btn-danger btn-sm w-100" onclick="agregarDocumentoIgnorado()">
                                <i class="bi bi-plus-circle me-1"></i> Agregar
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive border rounded-3 bg-white" style="max-height: 300px;">
                        <table class="table table-sm table-hover mb-0 align-middle">
                            <thead class="bg-light">
                                <tr>
                                    <th class="ps-3 py-2 small fw-bold">Fecha Doc.</th>
                                    <th class="py-2 small fw-bold">Clave de Acceso</th>
                                    <th class="py-2 small fw-bold">Emisor / Proveedor</th>
                                    <th class="py-2 small fw-bold">Alcance</th>
                                    <th class="py-2 small fw-bold">Observaciones</th>
                                    <th class="py-2 small fw-bold">Fecha Registro</th>
                                    <th class="py-2 small fw-bold text-center" style="width: 50px;"></th>
                                </tr>
                            </thead>
                            <tbody id="tbodyIgnorados">
                                <tr>
                                    <td colspan="7" class="text-center py-4 text-muted">Cargando lista negra...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Tab: Documentos del sistema (documentos de empresas del sistema)
                     (DocumentoEntreEmpresasService). El interruptor solo lo cambian
                     nivel 2 y 3; el endpoint lo revalida. -->
                <div class="tab-pane fade" id="tab-entre-empresas" role="tabpanel" aria-labelledby="tab-entre-empresas-btn">
                    <div class="row g-3">
                        <div class="col-lg-5">
                            <div class="card border border-success border-opacity-25 shadow-sm rounded-3">
                                <div class="card-header bg-success bg-opacity-10 border-bottom border-success border-opacity-25 py-2 px-3">
                                    <h6 class="mb-0 fw-bold text-success small"><i class="bi bi-toggle-on me-2"></i>Recepción automática</h6>
                                </div>
                                <div class="card-body px-3 py-3">
                                    <div class="form-check form-switch mb-2">
                                        <input class="form-check-input" type="checkbox" role="switch" id="entre_empresas_recibir" onchange="guardarRecepcionEntreEmpresas(this)">
                                        <label class="form-check-label small fw-semibold" for="entre_empresas_recibir">Registrar automáticamente lo que me emiten</label>
                                    </div>
                                    <div class="small text-muted mb-2">
                                        <strong>Activado</strong> (recomendado): los comprobantes que le emiten otras empresas del sistema
                                        entran solos a su empresa. <strong>Desactivado</strong>: no entran solos; los puede seguir
                                        descargando del SRI como cualquier otro comprobante.
                                    </div>
                                    <div class="small text-muted mb-2">
                                        <i class="bi bi-shield-lock me-1"></i>Solo los administradores (nivel 2) y superadministradores (nivel 3)
                                        pueden cambiarlo, y el cambio vale para todas las empresas con el mismo RUC.
                                    </div>
                                    <div class="small border-top pt-2" id="entre_empresas_resumen"></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-7">
                            <div class="card border-0 shadow-sm rounded-3">
                                <div class="card-header bg-white border-bottom py-2 px-3">
                                    <h6 class="mb-0 fw-bold text-dark small"><i class="bi bi-info-circle text-primary me-2"></i>¿De qué se trata?</h6>
                                </div>
                                <div class="card-body px-3 py-3 small">
                                    <p class="mb-2">
                                        Muchos de sus proveedores y clientes también usan este sistema. Cuando una de esas empresas
                                        le emite un comprobante electrónico y el SRI lo <strong>autoriza en producción</strong>, el
                                        sistema ya tiene ese XML: no hace falta que usted lo descargue del portal del SRI ni lo
                                        cargue a mano. A los pocos minutos queda registrado en su empresa, igual que si lo hubiera
                                        descargado desde esta pantalla.
                                    </p>
                                    <div class="fw-semibold mb-1">Qué documentos entran</div>
                                    <ul class="mb-2 ps-3">
                                        <li><strong>Facturas</strong> que le emiten: quedan como compra (o gasto personal).</li>
                                        <li><strong>Notas de crédito y notas de débito</strong> sobre esas compras.</li>
                                        <li><strong>Retenciones</strong> que le practicaron sus clientes: quedan como retención en ventas.</li>
                                        <li><strong>Liquidaciones de compra</strong> en las que usted es el proveedor.</li>
                                        <li class="text-muted">Las guías de remisión no se registran.</li>
                                    </ul>
                                    <div class="fw-semibold mb-1">Reglas</div>
                                    <ul class="mb-2 ps-3">
                                        <li>Solo comprobantes de <strong>producción</strong>; los de pruebas no tienen validez tributaria.</li>
                                        <li>Aplica las mismas reglas que una descarga: respeta las <em>Claves a no registrar</em>,
                                            no registra en un periodo contable cerrado y genera la retención, el egreso y la
                                            aprobación de compras automáticos según su configuración.</li>
                                        <li><strong>Nunca se duplica</strong>: si luego descarga el mismo comprobante del SRI, aparece como
                                            <em>Ya estaba registrado</em>.</li>
                                        <li>Con varias empresas del mismo RUC (establecimientos), se registra una sola vez, en la
                                            primera empresa creada con ese RUC.</li>
                                        <li>Si no se puede registrar (p. ej. periodo cerrado), se intenta una vez más a los 30 minutos;
                                            si vuelve a fallar, cárguelo desde esta pantalla como cualquier otro comprobante.</li>
                                    </ul>
                                    <div class="fw-semibold mb-1">Dónde se ve</div>
                                    <p class="mb-0">
                                        En el <strong>Historial de Descargas</strong> (pestaña <em>Descarga Automática</em>), con el ícono
                                        <i class="bi bi-diagram-3 text-success"></i>. Su detalle muestra cada documento y si se registró,
                                        ya existía, se ignoró o tuvo error.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tab: Descarga Automática -->
                <div class="tab-pane fade show active" id="tab-auto" role="tabpanel" aria-labelledby="tab-auto-btn">

                    <div class="row g-3">

                        <!-- Columna izquierda: Configuración -->
                        <div class="col-lg-5">

                            <?php if (!empty($puedeCredenciales)): ?>
                            <!-- Acordeón configuración (colapsado por defecto).
                                 Solo nivel 2 y 3: la clave del portal SRI da acceso al portal
                                 tributario de la empresa entera. Un nivel 1 con permiso del
                                 módulo sí puede ejecutar la descarga, pero no ve esta tarjeta
                                 (y guardarConfigDescargaAjax lo rechaza igual si la llama). -->
                            <div class="accordion shadow-sm mb-3" id="accordionConfigSri">
                              <div class="accordion-item border border-secondary border-opacity-25 rounded-3 overflow-hidden">
                                <h2 class="accordion-header">
                                    <button class="accordion-button collapsed bg-secondary bg-opacity-10 text-secondary fw-bold small py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#collapseConfigSri" aria-expanded="false" aria-controls="collapseConfigSri">
                                        <i class="bi bi-key-fill me-2"></i>Contraseña SRI
                                        <span id="auto_estado_badge" class="badge ms-2 bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25" style="font-size:0.7rem;">Inactivo</span>
                                    </button>
                                </h2>
                                <div id="collapseConfigSri" class="accordion-collapse collapse" data-bs-parent="#accordionConfigSri">
                                  <div class="accordion-body px-3 py-3">

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold small text-muted mb-1">Usuario SRI en Línea</label>
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text bg-light"><i class="bi bi-building"></i></span>
                                            <input type="text" id="auto_sri_usuario" class="form-control form-control-sm shadow-none bg-light"
                                                value="<?= $rucEmpresa ?>" readonly>
                                        </div>
                                        <div class="form-text">RUC de la empresa activa - se usa automáticamente.</div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold small text-muted mb-1">
                                            Clave del portal SRI
                                            <span id="auto_clave_guardada_badge" class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 ms-2 d-none" style="font-size:0.7rem;">
                                                <i class="bi bi-lock-fill me-1"></i>Guardada
                                            </span>
                                        </label>
                                        <!-- Sin botón de "ver clave" a propósito: la clave guardada nunca
                                             se envía al navegador (el repositorio solo expone el booleano
                                             sri_clave_guardada), así que este campo siempre arranca vacío
                                             y el ojo no tenía nada que revelar. -->
                                        <input type="password" id="auto_sri_clave" class="form-control form-control-sm shadow-none"
                                            placeholder="Dejar vacío para conservar la actual" autocomplete="new-password" maxlength="100">
                                        <div class="form-text">Se almacena cifrada en la base de datos.</div>
                                    </div>

                                    <div class="mb-3">
                                        <label class="form-label fw-semibold small text-muted mb-1">Estado</label>
                                        <div class="d-flex gap-3">
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="auto_estado" id="auto_estado_activo" value="activo" onchange="actualizarBadgeEstado('activo')">
                                                <label class="form-check-label small" for="auto_estado_activo">
                                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Activo</span>
                                                </label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input" type="radio" name="auto_estado" id="auto_estado_inactivo" value="inactivo" checked onchange="actualizarBadgeEstado('inactivo')">
                                                <label class="form-check-label small" for="auto_estado_inactivo">
                                                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Inactivo</span>
                                                </label>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="d-flex gap-2 mt-3">
                                        <button type="button" class="btn btn-primary btn-sm px-4" onclick="guardarConfigDescarga()">
                                            <i class="bi bi-floppy me-1"></i> Guardar
                                        </button>
                                    </div>
                                  </div>
                                </div>
                              </div>
                            </div>
                            <?php endif; ?>

                            <!-- Descarga del SRI con la extensión -->
                            <div class="card border border-primary border-opacity-25 shadow-sm rounded-3 mb-3">
                                <div class="card-header bg-primary bg-opacity-10 border-bottom border-primary border-opacity-25 py-2 px-3">
                                    <h6 class="mb-0 fw-bold text-primary small"><i class="bi bi-cloud-arrow-down me-2"></i>Descarga del SRI</h6>
                                </div>
                                <div class="card-body px-3 py-3">
                                    <button type="button" class="btn btn-primary px-4" id="btnGenerarDescargaSri" onclick="generarDescargaSri()">
                                        <i class="bi bi-box-arrow-up-right me-1"></i> Generar descarga del SRI
                                    </button>
                                    <div class="small text-muted mt-3">
                                        <div class="fw-semibold mb-1">¿Qué hace este botón?</div>
                                        <p class="mb-2">Ingresa al SRI con el RUC y la clave guardados de esta empresa y, cuando está listo, abre <strong>Comprobantes recibidos</strong> en una pestaña nueva para que el usuario seleccione <strong>año, mes, día y tipo de documento</strong> y dé clic en <strong>Consultar</strong>.</p>
                                        <p class="mb-2">Luego pulsa <strong>«Enviar comprobantes al sistema»</strong> en el portal.</p>
                                        <div class="accordion mt-2" id="accordionExtensionSri">
                                          <div class="accordion-item border border-secondary border-opacity-25 rounded-3 overflow-hidden">
                                            <h2 class="accordion-header">
                                                <button class="accordion-button collapsed bg-secondary bg-opacity-10 text-secondary fw-bold small py-2 px-3" type="button" data-bs-toggle="collapse" data-bs-target="#collapseExtensionSri" aria-expanded="false" aria-controls="collapseExtensionSri">
                                                    <i class="bi bi-puzzle me-2"></i>Extensión de Chrome (requerida, una sola vez)
                                                    <?php if (!empty($extensionVersion)): ?>
                                                    <span class="badge ms-2 bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25" style="font-size:0.7rem;">v<?= htmlspecialchars($extensionVersion, ENT_QUOTES) ?></span>
                                                    <?php endif; ?>
                                                </button>
                                            </h2>
                                            <div id="collapseExtensionSri" class="accordion-collapse collapse" data-bs-parent="#accordionExtensionSri">
                                              <div class="accordion-body px-3 py-3">

                                                <div class="mt-2 d-flex align-items-center flex-wrap gap-2">
                                                    <a href="https://chromewebstore.google.com/detail/efbhpocfaimlpakbhnoakafeflghejin" target="_blank" rel="noopener" class="btn btn-success btn-sm">
                                                        <i class="bi bi-download me-1"></i> Instalar la extensión
                                                    </a>
                                                </div>
                                                <div class="mt-2">Pulsa el botón, luego <strong>«Añadir a Chrome»</strong> y confirma con <strong>«Agregar extensión»</strong>. Al terminar, <strong>recarga esta página</strong> y ya puedes usar "Generar descarga del SRI". Si ya la tenías instalada y no coincide con la versión de arriba, ve a <code>chrome://extensions</code> y pulsa <strong>recargar (↻)</strong> o revisa actualizaciones.</div>

                                                <!-- La extensión toma este token sola al cargar la página. Se muestra aquí
                                                     (oculto tras el ojo) por si hace falta pegarlo a mano. -->
                                                <div class="mt-3">
                                                    <label class="form-label small fw-semibold mb-1" for="inpToken">
                                                        <i class="bi bi-key me-1"></i>Token de la extensión
                                                    </label>
                                                    <div class="input-group input-group-sm">
                                                        <input type="password" class="form-control font-monospace" id="inpToken" autocomplete="off" readonly
                                                               value="<?= htmlspecialchars($agenteToken ?? '', ENT_QUOTES) ?>">
                                                        <button class="btn btn-outline-secondary" type="button" id="btnVerToken" title="Mostrar u ocultar el token">
                                                            <i class="bi bi-eye" id="icoVerToken"></i>
                                                        </button>
                                                        <button class="btn btn-outline-secondary" type="button" id="btnCopiarToken" title="Copiar el token">
                                                            <i class="bi bi-clipboard"></i>
                                                        </button>
                                                    </div>
                                                    <div class="form-text">
                                                        Normalmente no necesitas usarlo: la extensión lo toma sola al abrir esta página. Si no se conecta,
                                                        cópialo desde aquí y pégalo en el ícono de la extensión → <strong>Configuración avanzada</strong> →
                                                        <strong>Token</strong> → <strong>Guardar</strong>. No lo compartas: permite registrar comprobantes en tus empresas.
                                                    </div>
                                                </div>

                                              </div>
                                            </div>
                                          </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <!-- Columna derecha: Estado + Historial -->
                        <div class="col-lg-7">

                            <!-- Última ejecución -->
                            <div class="card border-0 shadow-sm rounded-3 mb-3">
                                <div class="card-header bg-white border-bottom py-2 px-3">
                                    <h6 class="mb-0 fw-bold text-dark small"><i class="bi bi-activity text-success me-2"></i>Última Ejecución</h6>
                                </div>
                                <div class="card-body px-3 py-3" id="auto_ultimo_estado_card">
                                    <p class="text-muted small mb-0">Sin datos de ejecución todavía.</p>
                                </div>
                            </div>

                            <!-- Historial -->
                            <div class="card border-0 shadow-sm rounded-3">
                                <div class="card-header bg-white border-bottom py-2 px-3 d-flex justify-content-between align-items-center">
                                    <h6 class="mb-0 fw-bold text-dark small"><i class="bi bi-table text-muted me-2"></i>Historial de Descargas</h6>
                                    <div class="d-flex align-items-center gap-2">
                                        <select id="historial_limite" class="form-select form-select-sm shadow-none py-0" style="width:auto;font-size:0.75rem;" onchange="cargarHistorialDescargas()" title="Cantidad de registros">
                                            <option value="5" selected>5 registros</option>
                                            <option value="20">20 registros</option>
                                            <option value="50">50 registros</option>
                                            <option value="100">100 registros</option>
                                            <option value="200">200 registros</option>
                                        </select>
                                        <button type="button" class="btn btn-outline-secondary btn-xs py-0 px-2" onclick="cargarHistorialDescargas()" title="Actualizar">
                                            <i class="bi bi-arrow-clockwise"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="card-body p-0">
                                    <div class="table-responsive" style="max-height:500px;overflow-y:auto;">
                                        <table class="table table-sm table-hover align-middle mb-0" style="font-size:0.78rem;">
                                            <thead class="bg-light sticky-top" style="top:0;z-index:1;">
                                                <tr>
                                                    <th class="ps-3 py-2">Fecha proceso</th>
                                                    <th class="py-2">Período</th>
                                                    <th class="py-2 text-center">Nuevas</th>
                                                    <th class="py-2 text-center">Exist.</th>
                                                    <th class="py-2 text-center">Errores</th>
                                                    <th class="py-2 text-center">Estado</th>
                                                    <th class="py-2 text-center">Origen</th>
                                                    <th class="py-2 text-center pe-2"></th>
                                                </tr>
                                            </thead>
                                            <tbody id="tbodyHistorialDescargas">
                                                <tr>
                                                    <td colspan="8" class="text-center py-4 text-muted">Cargando historial...</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Resultados -->
    <div class="card border-0 shadow-sm rounded-3 mt-4">
        <div class="card-header bg-white border-bottom-0 pt-3">
            <h6 class="fw-bold text-dark mb-0"><i class="bi bi-list-check text-success me-2"></i>Resultados del Procesamiento</h6>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                <table class="table table-hover table-sm align-middle mb-0" id="tablaResultados">
                    <thead class="bg-light sticky-top">
                        <tr>
                            <th class="ps-4">Documento</th>
                            <th>Número de Documento</th>
                            <th>Cliente / Proveedor</th>
                            <th class="text-end">Valor Total</th>
                            <th class="text-center">Estado</th>
                            <th class="pe-4">Mensaje</th>
                        </tr>
                    </thead>
                    <tbody id="tbodyResultados">
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                No se ha procesado ningún documento todavía.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
// Token de la extensión: ojo para mostrar/ocultar y botón para copiar (respaldo manual; la
// extensión se conecta sola en cualquier página del sistema, ver partials/agente_extension.php).
(function () {
    var inp = document.getElementById('inpToken');
    if (!inp) return;

    var btnVer = document.getElementById('btnVerToken');
    if (btnVer) {
        btnVer.addEventListener('click', function () {
            var oculto = inp.type === 'password';
            inp.type = oculto ? 'text' : 'password';
            document.getElementById('icoVerToken').className = oculto ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    }

    var btnCop = document.getElementById('btnCopiarToken');
    if (btnCop) {
        btnCop.addEventListener('click', function () {
            var ok = function () {
                btnCop.innerHTML = '<i class="bi bi-check2"></i>';
                setTimeout(function () { btnCop.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1500);
            };
            if (navigator.clipboard) {
                navigator.clipboard.writeText(inp.value).then(ok, function () { copiarLegacy(inp); ok(); });
            } else {
                copiarLegacy(inp);
                ok();
            }
        });
    }

    // Respaldo para navegadores sin clipboard API: select() no funciona en type=password.
    function copiarLegacy(campo) {
        var tipo = campo.type;
        campo.type = 'text';
        campo.select();
        try { document.execCommand('copy'); } catch (e) {}
        campo.type = tipo;
        if (window.getSelection) window.getSelection().removeAllRanges();
    }
})();
</script>

<!-- Modal: vista previa del comprobante consultado por clave de acceso (no registra nada hasta «Registrar») -->
<div class="modal fade" id="modalVistaClave" tabindex="-1" aria-labelledby="modalVistaClaveTitulo" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow">
            <div class="modal-header py-2 bg-light">
                <h6 class="modal-title fw-bold" id="modalVistaClaveTitulo">
                    <i class="bi bi-file-earmark-text me-2 text-primary"></i><span id="vc_titulo">Comprobante</span>
                </h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body p-0">
                <!-- Barra de acciones superior -->
                <div class="d-flex gap-1 align-items-center flex-wrap px-3 py-2 border-bottom">
                    <button type="button" id="vc_btn_pdf" class="btn btn-sm btn-outline-danger d-none" title="PDF del comprobante" onclick="pdfVistaClave()"><i class="bi bi-file-earmark-pdf"></i></button>
                    <a id="vc_btn_xml" href="#" class="btn btn-sm btn-outline-success" title="Descargar XML" download><i class="bi bi-filetype-xml"></i></a>
                    <div class="vr mx-1"></div>
                    <span id="vc_relacion" class="small"></span>
                    <span class="small text-muted ms-2"><i class="bi bi-key me-1"></i>Clave de acceso: <span id="vc_clave" class="text-dark" style="font-family:monospace;user-select:all;"></span></span>
                </div>
                <div id="vc_contenido" class="p-3"></div>
            </div>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">
                    <i class="bi bi-x-lg me-1"></i> Cancelar
                </button>
                <button type="button" class="btn btn-sm btn-success" id="vc_btn_registrar" onclick="registrarDesdeVistaClave()">
                    <i class="bi bi-check2-circle me-1"></i> Registrar
                </button>
            </div>
        </div>
    </div>
</div>

<?php // El formulario de revisión lo usan «Desde PDF» (con IA) e «Ingreso manual» (sin IA).
include __DIR__ . '/modal_pdf.php'; ?>

<script src="<?= BASE_URL ?>/js/modulos/descargas_sri.js?v=<?= asset_ver('/js/modulos/descargas_sri.js') ?>"></script>
<script src="<?= BASE_URL ?>/js/modulos/descargas_sri_pdf.js?v=<?= asset_ver('/js/modulos/descargas_sri_pdf.js') ?>"></script>