<!-- ===== MODAL COMPRAS ===== -->
<div class="modal fade modal-factura" id="modalCompra" tabindex="-1" aria-labelledby="modalCompraLabel" aria-hidden="true" data-bs-backdrop="static">
  <div class="modal-dialog modal-xl modal-dialog-centered">
    <div class="modal-content cmg-favoritos-card" data-modulo="compras">

      <div class="modal-header py-2 px-3">
        <h5 class="modal-title fs-6 fw-bold" id="modalCompraLabel"><i class="bi bi-cart3 me-2 text-primary"></i><span id="mcTitulo">Nueva Compra</span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>

      <div class="modal-body p-0 position-relative">
        <!-- Loader mientras carga la información completa de la compra vía AJAX -->
        <div id="cmp-modal-loader" class="d-none position-absolute top-0 start-0 w-100 h-100 d-flex flex-column align-items-center justify-content-center bg-white bg-opacity-75" style="z-index: 1055;">
            <div class="spinner-border text-primary mb-2" role="status"></div>
            <div class="small text-muted">Cargando información de la compra...</div>
        </div>
        <input type="hidden" id="mcId" name="id">
        <input type="hidden" id="mcIdEstablecimiento" name="id_establecimiento">
        <!-- Barra de Acciones Superior -->
        <div class="px-3 py-2 bg-light border-bottom d-flex gap-1 align-items-center flex-wrap">
          <?php if (\App\Helpers\Permisos::puedeCrear('modulos/productos')): ?>
          <button type="button" class="btn btn-outline-primary btn-sm px-2" onclick="abrirModalProductoCrear()" title="Registrar nuevo producto"><i class="bi bi-box-seam fs-6"></i></button>
          <?php endif; ?>
          <?php if (\App\Helpers\Permisos::puedeCrear('modulos/proveedores')): ?>
          <button type="button" class="btn btn-outline-success btn-sm px-2" onclick="abrirModalProveedorCrear()" title="Registrar nuevo proveedor"><i class="bi bi-person-plus fs-6"></i></button>
          <?php endif; ?>
          <button type="button" class="btn btn-outline-danger btn-sm px-2 d-none" id="mcBtnPdf" onclick="mcExportarPdf()" title="Exportar PDF">
            <i class="bi bi-file-earmark-pdf fs-6"></i>
          </button>
          <button type="button" class="btn btn-outline-secondary btn-sm px-2 d-none" id="mcBtnDescargarXml" onclick="mcDescargarXml()" title="Descargar XML del documento electrónico">
            <i class="bi bi-file-earmark-code fs-6"></i>
          </button>
          <button type="button" class="btn btn-outline-success btn-sm px-2 d-none" id="mcBtnExcel" onclick="mcExportarExcel()" title="Exportar Excel">
            <i class="bi bi-file-earmark-excel fs-6"></i>
          </button>
          <!-- Reasignar a otro establecimiento del mismo RUC (solo si el RUC tiene varios). -->
          <button type="button" class="btn btn-outline-primary btn-sm px-2 d-none" id="mcBtnReasignarEst" onclick="mcReasignarEstablecimiento()" title="Reasignar esta compra a otro establecimiento">
            <i class="bi bi-shop fs-6"></i>
          </button>

          <!-- Aprobación de la compra (checkpoint 'aprobacion_compras'). Solo se
               muestran cuando la compra está pendiente y el usuario es aprobador. -->
          <div class="vr mx-1 d-none" id="mcAprobSep"></div>
          <button type="button" class="btn btn-success btn-sm px-2 d-none" id="mcBtnAprobar" onclick="mcAprobarCompra()" title="Aprobar esta compra">
            <i class="bi bi-check-lg fs-6"></i> Aprobar
          </button>
          <button type="button" class="btn btn-outline-danger btn-sm px-2 d-none" id="mcBtnRechazar" onclick="mcRechazarCompra()" title="Rechazar esta compra">
            <i class="bi bi-x-lg fs-6"></i> Rechazar
          </button>
        </div>

        <!-- Aviso de compra pendiente / rechazada -->
        <div id="mcAprobAviso" class="alert d-flex align-items-center gap-2 py-2 px-3 mb-0 rounded-0 border-0 border-bottom d-none">
          <i class="bi bi-hourglass-split" id="mcAprobAvisoIcono"></i>
          <span class="small" id="mcAprobAvisoTexto"></span>
        </div>

        <!-- Aviso: el RUC tiene varios establecimientos (reasignación individual / masiva) -->
        <div id="mcReasignarEstAviso" class="alert alert-info d-flex align-items-center gap-2 py-1 px-3 mb-0 rounded-0 border-0 border-bottom d-none">
          <i class="bi bi-shop"></i>
          <span class="small" id="mcReasignarEstAvisoTexto"></span>
        </div>

        <!-- Aviso de solo lectura (compra migrada o período contable cerrado) -->
        <div id="mcBloqueoAviso" class="alert alert-secondary d-flex align-items-center gap-2 py-2 px-3 mb-0 rounded-0 border-0 border-bottom d-none">
          <i class="bi bi-lock-fill"></i>
          <span class="small" id="mcBloqueoAvisoTexto"></span>
        </div>

        <!-- Pestañas -->
        <div class="d-flex align-items-center bg-light px-3 pt-2">
          <ul class="nav nav-tabs border-bottom-0 flex-grow-1 tab-pestaña" id="mcTabs" role="tablist">
            <li class="nav-item"><a class="nav-link active" id="tab_compra" data-bs-toggle="tab" data-bs-target="#tabDetalleCompra" href="#tabDetalleCompra" role="tab"><i class="bi bi-receipt me-1"></i>Detalle de Compra</a></li>
            <?php if (\App\Helpers\AsientoPestana::puedeVer()): // solo con acceso a Contabilidad → Asientos Contables ?>
            <li class="nav-item"><a class="nav-link" id="tab_asiento" data-bs-toggle="tab" data-bs-target="#tabAsiento" href="#tabAsiento" role="tab"><i class="bi bi-calculator me-1"></i>Asiento contable</a></li>
            <?php endif; ?>
            <li class="nav-item"><a class="nav-link" id="tab_pagos" data-bs-toggle="tab" data-bs-target="#tabPagos" href="#tabPagos" role="tab"><i class="bi bi-credit-card me-1"></i>Pagos</a></li>
            <li class="nav-item"><a class="nav-link" id="tab-inventario-tab" data-bs-toggle="tab" data-bs-target="#tabInventario" href="#tabInventario" role="tab"><i class="bi bi-box-seam me-1"></i>Inventario</a></li>
            <li class="nav-item"><a class="nav-link" id="tab-retenciones-tab" data-bs-toggle="tab" data-bs-target="#tabRetenciones" href="#tabRetenciones" role="tab"><i class="bi bi-file-earmark-text me-1"></i>Retenciones</a></li>
            <?php if (\App\Helpers\Permisos::puedeVer('modulos/ordenes-compra')): ?>
            <li class="nav-item"><a class="nav-link" id="tab_orden_compra" data-bs-toggle="tab" data-bs-target="#tabOrdenCompra" href="#tabOrdenCompra" role="tab"><i class="bi bi-cart3 me-1"></i>Orden de Compra<span id="oc-tab-badge" class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 ms-1 d-none">1</span></a></li>
            <?php endif; ?>
            <li class="nav-item"><a class="nav-link" id="tab_ats" data-bs-toggle="tab" data-bs-target="#tabAts" href="#tabAts" role="tab"><i class="bi bi-clipboard-data me-1"></i>ATS<span id="mcBadgePagoExterior" class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25 ms-1 d-none">!</span></a></li>
            <li class="nav-item d-none" id="tab-relacionados-li"><a class="nav-link" id="tab-relacionados-tab" data-bs-toggle="tab" data-bs-target="#tabRelacionados" href="#tabRelacionados" role="tab"><i class="bi bi-link-45deg me-1"></i><span id="tab-relacionados-label">Documento Relacionado</span></a></li>
            <?php // Foto o PDF del documento físico: solo compras sin XML del SRI (lo muestra/oculta compras_adjuntos.js). ?>
            <li class="nav-item" id="tab-adjuntos-li"><a class="nav-link" id="tab-adjuntos-tab" data-bs-toggle="tab" data-bs-target="#tabAdjuntos" href="#tabAdjuntos" role="tab"><i class="bi bi-paperclip me-1"></i>Documento<span id="mc-adj-badge" class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 ms-1 d-none">0</span></a></li>
            <li class="nav-item d-none" id="tab-reembolso-li"><a class="nav-link" id="tab-reembolso-tab" data-bs-toggle="tab" data-bs-target="#tabReembolso" href="#tabReembolso" role="tab"><i class="bi bi-arrow-repeat me-1"></i>Detalle de Reembolso</a></li>
            <?php // Pestaña Información (pieza común, solo niveles 2 y 3): ver App\Helpers\InformacionRegistro. ?>
            <?= \App\Helpers\InformacionRegistro::boton('mc') ?>
          </ul>
          <div class="ms-auto pb-1">
            <?php
            $pestanasConfig = [
              'tabPagos'        => 'Pagos',
              'tabInventario'   => 'Inventario',
              'tabRetenciones'  => 'Retenciones',
              'tabOrdenCompra'  => 'Orden de Compra',
              'tabAts'          => 'ATS',
              'tabAdjuntos'     => 'Documento',
            ];
            // La pestaña del asiento solo es configurable si el usuario la ve.
            if (\App\Helpers\AsientoPestana::puedeVer()) {
              $pestanasConfig = ['tabAsiento' => 'Asiento contable'] + $pestanasConfig;
            }
            $pestanasConfig += \App\Helpers\InformacionRegistro::pestanaConfigurable('mc');
            echo \App\Helpers\PreferenciasHelper::renderDropdownPestanas($pestanasConfig, $vistaConfig ?? [], 'modulos/compras');
            ?>
          </div>
        </div>
        <div class="border-bottom bg-light mb-0"></div>

        <div class="tab-content border-top px-3 py-3" id="tabCompraContent">

          <!-- ════════════════════════════════════════
               TAB 1: DETALLE COMPRA
          ════════════════════════════════════════ -->
          <div class="tab-pane fade show active" id="tabDetalleCompra" role="tabpanel">

            <div class="row g-2">
              <!-- Fila 1 -->
              <!-- Fecha Emisión -->
              <div class="col-6 col-md-2">
                <label class="form-label form-label-sm mb-1 fw-semibold">Fecha Emisión <span class="text-danger">*</span></label>
                <input type="date" id="mcFechaEmision" class="form-control form-control-sm">
              </div>

              <!-- Proveedor -->
              <div class="col-12 col-md-5">
                <label class="form-label form-label-sm mb-1 fw-semibold">Proveedor <span class="text-danger">*</span></label>
                <div class="position-relative">
                  <input type="text" id="mcBuscarProveedor" class="form-control form-control-sm" placeholder="Buscar por nombre o RUC..." autocomplete="off">
                  <input type="hidden" id="mcIdProveedor">
                  <div id="mcListaProveedores" class="list-group position-absolute z-3 shadow-sm w-100 d-none" style="max-height:200px;overflow-y:auto;"></div>
                </div>
              </div>

              <!-- Tipo Comprobante -->
              <div class="col-6 col-md-3">
                <label class="form-label form-label-sm mb-1 fw-semibold">
                  Tipo Comprobante <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('compras', 'mcTipoComprobante', 'tipo_comprobante') ?> <span class="text-danger">*</span>
                </label>
                <select id="mcTipoComprobante" class="form-select form-select-sm" onchange="
                  // Foco al siguiente campo (N° Comprobante)
                  document.getElementById('mcNumeroComprobante').focus();
                  
                  // Mostrar/ocultar campos de modificación (04 = Nota de Crédito, 05 = Nota de Débito)
                  const esModificativo = ['04', '05'].includes(this.value);
                  document.getElementById('mcDivModificados').classList.toggle('d-none', !esModificativo);
                ">
                  <option value="">-- Seleccione --</option>
                  <?php foreach ($tiposComprobante as $tc): ?>
                    <option value="<?= $tc['codigo_comprobante'] ?>"><?= $tc['codigo_comprobante'] ?> - <?= $tc['comprobante'] ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <!-- N° Comprobante -->
              <div class="col-6 col-md-2">
                <label class="form-label form-label-sm mb-1 fw-semibold">N° Comprobante <span class="text-danger">*</span></label>
                <input type="text" id="mcNumeroComprobante" class="form-control form-control-sm text-center" placeholder="000-000-000000000">
              </div>

              <!-- Datos del proveedor elegido (misma línea que el cliente en Facturas de Venta).
                   La pinta mcPintarInfoProveedor() en compras.js; «Editar» abre la ficha del proveedor. -->
              <div class="col-12 d-none" id="mcInfoProveedor" style="margin-top:2px;">
                <div class="cmg-info-tercero px-1">
                  <span class="border-end pe-2 fw-bold text-dark" id="mcLblProvRuc"></span>
                  <span class="border-end pe-2 d-none" id="mcLblProvTipoId" title="Tipo de identificación"></span>
                  <div class="cmg-info-tercero__dir"><i class="bi bi-geo-alt me-1"></i><span id="mcLblProvDireccion"></span></div>
                  <div class="border-start ps-2"><i class="bi bi-telephone me-1"></i><span id="mcLblProvTelefono"></span></div>
                  <div class="cmg-info-tercero__correo border-start ps-2"><i class="bi bi-envelope me-1"></i><span id="mcLblProvCorreo"></span></div>
                  <?php if (\App\Helpers\Permisos::puedeActualizar('modulos/proveedores')): ?>
                  <button type="button" id="mcBtnEditarProveedor" class="btn btn-link btn-sm p-0 ms-auto" style="font-size:0.72rem; text-decoration:none; text-transform:none;" onclick="mcEditarProveedor()" title="Abrir la ficha del proveedor para editarla">
                    <i class="bi bi-pencil-square me-1"></i>Editar
                  </button>
                  <?php endif; ?>
                </div>
              </div>

              <!-- Fila 2 -->
              <?php
              $tipoEmp = (string) ($empresa['tipo'] ?? '1');
              // Catálogo tipo_empresa: 1 = Persona Natural (NO obligada a llevar contabilidad),
              // 2 = Persona Natural Obligada a llevar contabilidad, 3 = Sociedad,
              // 4 = Contribuyente especial, 5 = Sector público.
              // Solo el tipo 1 no presenta ATS: es el único que oculta el sustento tributario
              // y los datos de autorización. Los tipos 2 a 5 los ven y son obligatorios.
              // Debe coincidir con _esPersonaNatural en public/js/modulos/compras.js.
              $esPersonaNatural = in_array($tipoEmp, ['1', '01'], true);
              // «Gasto personal» solo para personas naturales (tipos 1 y 2). Misma regla en
              // ComprasRules::empresaPermiteGastoPersonal() y en compras.js.
              $permiteGastoPersonal = \App\Rules\modulos\ComprasRules::empresaPermiteGastoPersonal($tipoEmp);
              $dNonePN = $esPersonaNatural ? 'd-none' : '';
              // N° Autorización: las empresas con ATS lo ven en esta fila 2 (obligatorio).
              // La persona natural no obligada (tipo 1) lo ve en la fila 3, después del
              // rubro de gasto personal, para consultar la clave de acceso del SRI de las
              // compras electrónicas; para ella es opcional (si va vacío, compras.js lo
              // completa al guardar).
              ob_start(); ?>
              <div class="<?= $esPersonaNatural ? 'col-12 col-md-4' : 'col-6 col-md-6' ?>">
                <label class="form-label form-label-sm mb-1 fw-semibold">N° Autorización <?php if (!$esPersonaNatural): ?><span class="text-danger">*</span><?php endif; ?></label>
                <input type="text" id="mcAutorizacion" class="form-control form-control-sm" maxlength="49" placeholder="Solo números">
              </div>
              <?php $htmlAutorizacion = ob_get_clean();
              ?>
              <!-- Sustento Tributario -->
              <div class="col-12 col-md-6 <?= $dNonePN ?>">
                <label class="form-label form-label-sm mb-1 fw-semibold">
                  Sustento Tributario <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('compras', 'mcSustento', 'id_sustento_tributario') ?> <?php if (!$esPersonaNatural): ?><span class="text-danger">*</span><?php endif; ?>
                </label>
                <select id="mcSustento" class="form-select form-select-sm">
                  <option value="">-- Seleccione Tipo de Comprobante --</option>
                </select>
              </div>

              <!-- Autorización (empresas con ATS) -->
              <?php if (!$esPersonaNatural) echo $htmlAutorizacion; ?>

              <!-- Autorización Desde -->
              <div class="col-6 col-md-2 <?= $dNonePN ?>">
                <label class="form-label form-label-sm mb-1 fw-semibold">Desde <?php if (!$esPersonaNatural): ?><span class="text-danger">*</span><?php endif; ?></label>
                <input type="text" id="mcAutorizacionDesde" class="form-control form-control-sm" placeholder="Secuencial inicial">
              </div>

              <!-- Autorización Hasta -->
              <div class="col-6 col-md-2 <?= $dNonePN ?>">
                <label class="form-label form-label-sm mb-1 fw-semibold">Hasta <?php if (!$esPersonaNatural): ?><span class="text-danger">*</span><?php endif; ?></label>
                <input type="text" id="mcAutorizacionHasta" class="form-control form-control-sm" placeholder="Secuencial final">
              </div>

              <!-- Fecha Caducidad -->
              <div class="col-6 col-md-2 <?= $dNonePN ?>">
                <label class="form-label form-label-sm mb-1 fw-semibold">Fecha Caducidad <?php if (!$esPersonaNatural): ?><span class="text-danger">*</span><?php endif; ?></label>
                <input type="date" id="mcFechaCaducidad" class="form-control form-control-sm">
              </div>

              <!-- Fila 3 -->
              <!-- Tipo de Registro -->
              <div class="col-6 <?= $esPersonaNatural ? 'col-md-2' : 'col-md-3' ?>">
                <label class="form-label form-label-sm mb-1 fw-semibold">
                  Tipo Registro <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('compras', 'mcTipoRegistro', 'tipo_registro') ?>
                </label>
                <select id="mcTipoRegistro" class="form-select form-select-sm bg-light text-muted" disabled>
                  <option value="fisica">Física</option>
                  <option value="electronico">Electrónica</option>
                </select>
              </div>

              <!-- Deducible -->
              <div class="col-6 col-md-3">
                <label class="form-label form-label-sm mb-1 fw-semibold">
                  Deducible <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('compras', 'mcDeducible', 'deducible') ?>
                </label>
                <select id="mcDeducible" class="form-select form-select-sm" onchange="mcToggleRubroGasto()">
                  <option value="declaracion_iva">Deducible para declaración IVA</option>
                  <?php if ($permiteGastoPersonal): ?>
                  <option value="gasto_personal">Gasto Personal</option>
                  <?php endif; ?>
                </select>
              </div>

              <!-- Rubro del gasto personal (solo cuando Deducible = Gasto personal) -->
              <div class="col-6 col-md-3 d-none" id="mcDivRubroGasto">
                <label class="form-label form-label-sm mb-1 fw-semibold">
                  Rubro gasto personal <?= \App\Helpers\PreferenciasHelper::renderEstrellaFavorito('compras', 'mcRubroGasto', 'rubro_gasto_personal') ?>
                </label>
                <select id="mcRubroGasto" class="form-select form-select-sm" title="Rubro SRI para la rebaja de gastos personales y el Anexo de Gastos Personales">
                  <option value="">Sin rubro</option>
                  <?php foreach (\App\Helpers\RubrosGastoPersonal::CATALOGO as $rgpCod => $rgpNom): ?>
                    <option value="<?= $rgpCod ?>"><?= htmlspecialchars($rgpNom) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <!-- Autorización (persona natural no obligada: misma fila, después del rubro) -->
              <?php if ($esPersonaNatural) echo $htmlAutorizacion; ?>

              <!-- Observaciones y Parte relacionada se movieron a pestañas
                   junto a "Crédito" (ver sección inferior de Totales y Pagos). -->

              <!-- Fila 4: Solo para Notas de Crédito / Débito (Documento Modificado) -->
              <div id="mcDivModificados" class="col-12 d-none">
                <div class="row g-2 mt-1 px-0 mx-0 w-100">
                  <div class="col-12 col-md-4">
                    <label class="form-label form-label-sm mb-1 fw-semibold text-primary">Documento que Modifica</label>
                    <input type="text" id="mcDocumentoModificado" class="form-control form-control-sm" placeholder="000-000-000000000">
                  </div>
                  <div class="col-12 col-md-8">
                    <label class="form-label form-label-sm mb-1 fw-semibold text-primary">Motivo de Modificación</label>
                    <input type="text" id="mcMotivo" class="form-control form-control-sm" placeholder="Indique el motivo...">
                  </div>
                </div>
              </div>

              <!-- Campo oculto para fecha registro -->
              <input type="hidden" id="mcFechaRegistro" value="<?= date('Y-m-d') ?>">
            </div>

            <!-- ── Detalle de Ítems ── -->
            <div class="mt-4">
              <div class="border rounded-3 overflow-hidden bg-white shadow-sm">
                <div class="table-responsive" style="max-height: 350px;">
                  <table class="table table-sm table-detalle mb-0 text-nowrap" id="mc-tabla-detalle">
                    <thead>
                      <tr class="table-light border-bottom">
                        <th class="ps-3 py-2 small fw-bold text-muted" data-det-col="codigo" style="width: 12%;" title="Código del producto vinculado; en gris, el del proveedor si aún no se vincula">Código</th>
                        <th class="py-2 small fw-bold text-muted" data-det-col="descripcion" style="width: 20%;">Descripción / Producto</th>
                        <th class="py-2 small fw-bold text-muted" data-det-col="adicional" style="width: 8%;" title="Información adicional del ítem (en electrónicas, la que trae el XML del proveedor)">Adicional</th>
                        <th class="py-2 small fw-bold text-muted text-center" style="width: 10%;">Cant.</th>
                        <th class="py-2 small fw-bold text-muted text-end" style="width: 13%;">P. Unitario</th>
                        <th class="py-2 small fw-bold text-muted text-end" style="width: 10%;">Desc.</th>
                        <th class="py-2 small fw-bold text-muted text-center" style="width: 12%;">IVA</th>
                        <th class="py-2 small fw-bold text-muted text-end pe-4" style="width: 15%;">Subtotal</th>
                        <th style="width: 40px;"></th>
                      </tr>
                    </thead>
                    <tbody id="tbodyDetalle"></tbody>
                  </table>
                </div>
                <div class="p-2 border-top bg-light d-flex justify-content-between align-items-center">
                  <div class="d-flex gap-2">
                    <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" onclick="CMG_agregarItemLibre()">
                      <i class="bi bi-plus-circle me-1"></i> Agregar línea
                    </button>
                    <div class="vr mx-1"></div>
                    <div class="input-group input-group-sm" style="width:250px">
                      <span class="input-group-text bg-white border-0 text-primary"><i class="bi bi-search"></i></span>
                      <input type="text" id="inputBuscarProductoCompra" class="form-control border-0 px-1" placeholder="Buscar producto en catálogo..." autocomplete="off">
                    </div>
                  </div>
                  <div class="small fw-bold text-muted pe-3">
                    Ítems: <span id="mcCountItems">0</span>
                  </div>
                </div>
              </div>
              <div id="listaProductosCompra" class="list-group shadow dropdown-predictivo position-absolute d-none" style="z-index: 1050; width: 400px; max-height: 250px; overflow-y: auto;"></div>
            </div>

            <!-- ── Sección Inferior: Totales y Pagos ── -->
            <div class="row g-3 mt-1">
              <div class="col-md-8">
                <ul class="nav nav-tabs nav-tabs-sm mb-2" id="mc-subtabs-compra" role="tablist">
                  <li class="nav-item">
                    <button class="nav-link active py-1 small" data-bs-toggle="tab" data-bs-target="#mc-subtab-info-adicional" type="button">Info Adicional</button>
                  </li>
                  <li class="nav-item">
                    <button class="nav-link py-1 small" data-bs-toggle="tab" data-bs-target="#mc-subtab-pagos-sri" type="button">Formas de pago SRI</button>
                  </li>
                  <li class="nav-item">
                    <button class="nav-link py-1 small" data-bs-toggle="tab" data-bs-target="#mc-subtab-credito" type="button">Crédito</button>
                  </li>
                  <li class="nav-item">
                    <button class="nav-link py-1 small" data-bs-toggle="tab" data-bs-target="#mc-subtab-observaciones" type="button">Observaciones</button>
                  </li>
                </ul>
                <div class="tab-content bg-white border p-2 rounded-bottom" style="min-height: 120px;">
                  <!-- Información Adicional: campos libres nombre/valor, equivalente al
                       bloque <infoAdicional> del XML del SRI. Se guardan en compras_info_adicional. -->
                  <div class="tab-pane fade show active" id="mc-subtab-info-adicional" role="tabpanel">
                    <div class="border rounded-3 overflow-hidden bg-white">
                      <table class="table table-sm mb-0">
                        <thead class="table-light">
                          <tr>
                            <th class="ps-2 py-1 small fw-bold text-muted" style="width: 35%;">Nombre</th>
                            <th class="py-1 small fw-bold text-muted">Valor</th>
                            <th class="py-1 small fw-bold text-muted text-center" style="width: 40px;"></th>
                          </tr>
                        </thead>
                        <tbody id="mc-tbody-info-adicional"></tbody>
                      </table>
                    </div>
                    <button type="button" class="btn btn-link btn-xs p-0 text-decoration-none small mt-1" onclick="mcAgregarInfoAdicional()">
                      <i class="bi bi-plus-circle me-1"></i>Agregar campo
                    </button>
                  </div>
                  <!-- Formas de Pago SRI -->
                  <div class="tab-pane fade" id="mc-subtab-pagos-sri" role="tabpanel">
                    <div id="mc-container-pagos-sri">
                      <div class="row g-2 align-items-center mb-1 row-pago-sri">
                        <div class="col-7">
                          <div class="d-flex align-items-center gap-1">
                            <i class="bi bi-star text-muted btn-favorito" style="cursor:pointer;" data-modulo="compras" data-campo="pago_sri_default" data-target=".input-pago-sri-id" title="Marcar como favorita"></i>
                            <select class="form-select form-select-sm border-0 bg-light input-pago-sri-id" name="pago_sri_id[]">
                              <option value="" data-id="">-- Seleccione forma de pago --</option>
                              <?php foreach ($formasPago as $fp): ?>
                                <option value="<?= $fp['codigo'] ?>" data-id="<?= $fp['id'] ?>"><?= htmlspecialchars($fp['nombre']) ?></option>
                              <?php endforeach; ?>
                            </select>
                          </div>
                        </div>
                        <div class="col-4">
                          <input type="number" class="form-control form-control-sm text-end border-0 bg-light fw-bold input-pago-sri-valor" name="pago_sri_valor[]" step="0.01" value="0.00">
                        </div>
                        <div class="col-1 text-center">
                          <span></span>
                        </div>
                      </div>
                    </div>
                    <button type="button" class="btn btn-link btn-xs p-0 text-decoration-none small mt-1" onclick="CMG_agregarFormaPagoSRI()"><i class="bi bi-plus-circle me-1"></i>Añadir pago SRI</button>
                  </div>
                  <!-- Crédito SRI -->
                  <div class="tab-pane fade" id="mc-subtab-credito" role="tabpanel">
                    <div class="p-2">
                      <div class="row g-2">
                        <div class="col-md-6">
                          <label class="x-small text-muted mb-1">Días de crédito</label>
                          <input type="number" id="mcDiasCredito" class="form-control form-control-sm" min="0" max="<?= \App\Helpers\PlazoCredito::MAX_DIAS ?>" title="Máximo <?= \App\Helpers\PlazoCredito::MAX_DIAS ?> días (10 años)" value="0">
                        </div>
                        <div class="col-md-6">
                          <label class="x-small text-muted mb-1">Plazo</label>
                          <select id="mcPlazoSRI" class="form-select form-select-sm">
                            <option value="Días">Días</option>
                            <option value="Meses">Meses</option>
                            <option value="Años">Años</option>
                          </select>
                        </div>
                      </div>
                    </div>
                  </div>
                  <!-- Observaciones -->
                  <div class="tab-pane fade" id="mc-subtab-observaciones" role="tabpanel">
                    <div class="p-2">
                      <label class="form-label form-label-sm mb-1">Observaciones</label>
                      <input type="text" id="mcObservaciones" class="form-control form-control-sm" placeholder="Opcional">
                    </div>
                  </div>
                  <!-- Parte relacionada -->
                </div>
              </div>

              <!-- Derecha: Totales Verticales -->
              <div class="col-md-4">
                <div class="bg-white border rounded p-2 shadow-sm" style="font-size:0.75rem;">
                  <!-- Subtotal General -->
                  <div class="d-flex justify-content-between align-items-center mb-1 fw-bold border-bottom pb-1">
                    <span class="text-muted">Subtotal</span>
                    <span id="mcLabelSubtotal">0.00</span>
                  </div>

                  <!-- Contenedor dinámico de subtotales por tarifa IVA -->
                  <div id="mcContenedorSubtotalesIva" class="mb-1"></div>

                  <!-- Descuento -->
                  <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted">(-) Descuento</span>
                    <span class="fw-bold text-danger" id="mcLabelDescuento">0.00</span>
                  </div>

                  <!-- Contenedor dinámico de IVAs por tarifa -->
                  <div id="mcContenedorIvasIva" class="mb-1"></div>

                  <!-- ICE (impuesto a los consumos especiales): solo se muestra si el
                       documento trae líneas con ICE (ver CMG_recalcularTotales). -->
                  <div id="mcLabelIceRow" class="d-flex justify-content-between align-items-center mb-1 d-none">
                    <span class="text-muted">(+) ICE</span>
                    <span class="fw-bold text-dark" id="mcLabelIce">0.00</span>
                  </div>

                  <!-- Propina -->
                  <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted">(+) Propina</span>
                    <div style="width:90px;">
                      <input type="number" id="mcInputPropina" class="form-control form-control-sm text-end border-0 bg-light fw-bold p-1"
                        value="0.00" min="0" step="0.01" oninput="CMG_recalcularTotales()">
                    </div>
                  </div>

                  <!-- Otros rubros de terceros (<otrosRubrosTerceros> del XML del SRI: tasa de
                       pernoctación de un hotel, etc.). SÍ forman parte del importe total, por eso
                       van ANTES del TOTAL (a diferencia de los valores de terceros de las planillas,
                       que van debajo). Vienen del XML y no se editan; la fila solo se muestra cuando
                       la factura los trae. El desglose (concepto y valor) va en el tooltip. -->
                  <div id="mcRowOtrosRubros" class="d-flex justify-content-between align-items-center mb-1 d-none">
                    <span class="text-muted">
                      (+) Otros rubros de terceros
                      <i class="bi bi-info-circle ms-1 text-info" style="cursor:help;" id="mcIconoOtrosRubros"
                         title="Rubros que el emisor cobra por cuenta de terceros dentro del total de la factura (p. ej. tasa de pernoctación). Vienen del XML del SRI y se contabilizan en el mismo gasto de la compra."></i>
                    </span>
                    <span class="fw-bold text-dark" id="mcLabelOtrosRubros">0.00</span>
                    <input type="hidden" id="mcInputOtrosRubros" value="0">
                  </div>

                  <hr class="my-1 opacity-25">

                  <!-- Total Factura -->
                  <div class="d-flex justify-content-between align-items-center bg-light border py-1 px-2 rounded">
                    <span class="fw-bold text-dark" style="font-size:0.8rem;">TOTAL</span>
                    <span class="fw-bold text-dark" style="font-size:1rem;" id="mcLabelTotal">0.00</span>
                  </div>

                  <!-- Valores recaudados por cuenta de terceros (planillas de luz/agua:
                       contribución bomberos, tasa de basura…). NO son parte del importe
                       declarado al SRI, pero sí de lo que se paga: por eso van DEBAJO del
                       TOTAL y cierran con un "TOTAL A PAGAR" propio. Todo el bloque queda
                       oculto en las facturas que no traen estos rubros. -->
                  <div id="mcBloqueTerceros" class="d-none">
                    <div class="d-flex justify-content-between align-items-center mt-1">
                      <span class="text-muted">
                        (+) Valores de terceros
                        <i class="bi bi-info-circle ms-1 text-info" style="cursor:help;"
                           id="mcIconoTerceros"
                           title="Rubros que el proveedor recauda para terceros (bomberos, tasa de basura). No forman parte del importe declarado al SRI, pero sí del valor a pagar."></i>
                      </span>
                      <span class="fw-bold text-info" id="mcLabelTerceros">0.00</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center bg-light border py-1 px-2 rounded mt-1">
                      <span class="fw-bold text-dark" style="font-size:0.8rem;">TOTAL A PAGAR</span>
                      <span class="fw-bold text-dark" style="font-size:1rem;" id="mcLabelTotalPagar">0.00</span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- ════════════════════════════════════════

          <!-- ════════════════════════════════════════
               TAB 2: ASIENTO CONTABLE
          ════════════════════════════════════════ -->
          <!-- Pestaña Información (solo lectura) -->
          <?= \App\Helpers\InformacionRegistro::panel('mc', 'modulos/compras', 'mcId') ?>

          <?php if (\App\Helpers\AsientoPestana::puedeVer()): ?>
          <div class="tab-pane fade" id="tabAsiento" role="tabpanel">
            <?php $prefijo = 'mc'; require MVC_APP . '/views/partials/asiento_tab.php'; ?>
          </div>
          <?php endif; ?>

          <div class="tab-pane fade" id="tabPagos" role="tabpanel">
            <div class="p-3">
              <!-- Resumen de Deuda -->
              <div class="row g-3 mb-3">
                <div class="col-6 col-md">
                  <div class="border rounded-3 p-2 bg-white text-center shadow-sm border-secondary-subtle">
                    <div class="text-muted mb-0 fw-semibold" style="font-size: 0.75rem;">Total Documento</div>
                    <h4 class="fw-bold text-dark mb-0">$ <span id="pagoTotalCompra">0.00</span></h4>
                  </div>
                </div>
                <div class="col-6 col-md">
                  <div class="border rounded-3 p-2 bg-warning bg-opacity-10 border-warning border-opacity-25 text-center shadow-sm">
                    <div class="text-warning mb-0 fw-semibold" style="font-size: 0.75rem;">Retenciones</div>
                    <h4 class="fw-bold text-warning mb-0">$ <span id="pagoTotalRetencion">0.00</span></h4>
                  </div>
                </div>
                <!-- Valores recaudados por cuenta de terceros (planillas de luz/agua:
                     bomberos, tasa de basura). No están dentro de importe_total pero sí
                     se pagan, así que suman al saldo. Solo aparece si la planilla los trae. -->
                <div class="col-6 col-md d-none" id="pagoCardTerceros">
                  <div class="border rounded-3 p-2 bg-secondary bg-opacity-10 border-secondary border-opacity-25 text-center shadow-sm">
                    <div class="text-secondary mb-0 fw-semibold" style="font-size: 0.75rem;">Valores de Terceros</div>
                    <h4 class="fw-bold text-secondary mb-0">$ <span id="pagoTotalTerceros">0.00</span></h4>
                  </div>
                </div>
                <!-- Notas de Crédito (solo compras que las tienen) -->
                <div class="col-6 col-md d-none" id="pagoCardNc">
                  <div class="border rounded-3 p-2 bg-info bg-opacity-10 border-info border-opacity-25 text-center shadow-sm">
                    <div class="text-info mb-0 fw-semibold" style="font-size: 0.75rem;">Notas de Crédito</div>
                    <h4 class="fw-bold text-info mb-0">$ <span id="pagoTotalNc">0.00</span></h4>
                  </div>
                </div>
                <div class="col-6 col-md">
                  <div class="border rounded-3 p-2 bg-success bg-opacity-10 border-success border-opacity-25 text-center shadow-sm">
                    <div class="text-success mb-0 fw-semibold" style="font-size: 0.75rem;">Total Abonado</div>
                    <h4 class="fw-bold text-success mb-0">$ <span id="pagoTotalAbonado">0.00</span></h4>
                  </div>
                </div>
                <div class="col-6 col-md">
                  <div class="border rounded-3 p-2 bg-danger bg-opacity-10 border-danger border-opacity-25 text-center shadow-sm">
                    <div class="text-danger mb-0 fw-semibold" style="font-size: 0.75rem;">Saldo Pendiente</div>
                    <h4 class="fw-bold text-danger mb-0">$ <span id="pagoSaldoPendiente">0.00</span></h4>
                  </div>
                </div>
              </div>

              <div class="row g-3">
                <!-- Izquierda: Historial de Pagos -->
                <div class="col-md-7">
                  <div class="card border border-secondary-subtle shadow-sm rounded-3 overflow-hidden">
                    <div class="card-header bg-light py-2 d-flex align-items-center border-bottom border-secondary-subtle">
                      <h6 class="card-title mb-0 fw-bold text-secondary" style="font-size: 0.85rem;"><i class="bi bi-list-ul me-2"></i>Historial de Pagos (Egresos)</h6>
                    </div>
                    <div class="card-body p-0">
                      <div class="table-responsive" style="max-height: 320px; min-height: 150px;">
                        <table class="table table-hover align-middle mb-0">
                          <thead class="table-light text-muted sticky-top border-bottom" style="font-size: 0.75rem;">
                            <tr>
                              <th class="ps-3">Fecha</th>
                              <th>Nº Egreso</th>
                              <th>Concepto / Forma</th>
                              <th class="text-end">Monto</th>
                              <th class="text-center pe-3" style="width: 40px;"></th>
                            </tr>
                          </thead>
                          <tbody id="pagoTbodyHistorial" class="small" style="font-size: 0.8rem;">
                            <tr>
                              <td colspan="5" class="text-center py-4 text-muted"><i class="spinner-border spinner-border-sm me-2"></i>Cargando historial...</td>
                            </tr>
                          </tbody>
                        </table>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Derecha: Formulario de Nuevo Pago -->
                <div class="col-md-5">
                  <div class="card border border-primary border-opacity-25 bg-primary bg-opacity-10 shadow-sm rounded-3 overflow-hidden d-none" id="pagoCardRegistro">
                    <div class="card-header bg-primary bg-opacity-25 border-0 py-2 d-flex align-items-center">
                      <h6 class="card-title mb-0 fw-bold text-primary" style="font-size: 0.85rem;"><i class="bi bi-plus-circle me-2"></i>Registrar Nuevo Pago</h6>
                    </div>
                    <div class="card-body py-3 px-3 bg-white">
                      <!-- Formulario Rápido -->
                      <form id="pagoFormNuevo" onsubmit="CMG_registrarPagoEgreso(event)">
                        <div class="row g-2">
                          <div class="col-6">
                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Serie <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm shadow-none border-secondary-subtle" id="pagoPuntoEmision" required>
                              <option value="">- Seleccione -</option>
                            </select>
                          </div>
                          <div class="col-6">
                            <div class="d-flex justify-content-between align-items-center">
                              <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;" for="pagoFechaEmision">Fecha Emisión <span class="text-danger">*</span></label>
                              <!-- Fecha del egreso: hoy o la de emisión de la compra. La elección se recuerda por usuario. -->
                              <div class="btn-group" role="group" aria-label="Fecha del egreso">
                                <button type="button" class="btn btn-outline-secondary py-0 px-1" style="font-size:0.62rem;line-height:1.3;" id="pagoFechaModoHoy" onclick="CMG_pagoFechaModo('HOY', true)" title="Usar la fecha de hoy">Hoy</button>
                                <button type="button" class="btn btn-outline-secondary py-0 px-1" style="font-size:0.62rem;line-height:1.3;" id="pagoFechaModoDoc" onclick="CMG_pagoFechaModo('DOCUMENTO', true)" title="Usar la fecha de emisión de la compra">Documento</button>
                              </div>
                            </div>
                            <input type="date" class="form-control form-control-sm shadow-none border-secondary-subtle" id="pagoFechaEmision" value="<?= date('Y-m-d') ?>" onchange="CMG_pagoFechaModo('MANUAL', false)" required>
                          </div>
                          
                          <div class="col-6">
                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Concepto de Egreso <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm shadow-none border-secondary-subtle" id="pagoConcepto" required>
                              <option value="">- Seleccione -</option>
                            </select>
                          </div>
                          <div class="col-6">
                            <label class="form-label fw-bold mb-0 text-danger" style="font-size:0.7rem;">Monto a Pagar ($) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" min="0.01" class="form-control form-control-sm shadow-none fw-bold text-danger border-danger border-opacity-50" id="pagoMontoPagar" required>
                          </div>
                          <div class="col-12">
                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Forma de Pago <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm shadow-none border-secondary-subtle" id="pagoFormaPago" onchange="CMG_toggleEgresoBancoForm(this.value)" required>
                              <option value="">- Seleccione Forma -</option>
                            </select>
                          </div>
                          
                          <!-- Campos Condicionales de Banco -->
                          <div class="col-12 d-none" id="pagoDivDetalleBanco">
                            <div class="border border-warning border-opacity-25 rounded-2 p-2 bg-warning bg-opacity-10 mb-1 row g-2">
                              <div class="col-6">
                                <label class="form-label fw-bold mb-0 text-dark" style="font-size:0.7rem;">Op. Bancaria</label>
                                <select class="form-select form-select-sm" id="pagoTipoOp" onchange="CMG_toggleTipoOp(this.value)">
                                  <option value="TRANSFERENCIA">Transferencia</option>
                                  <option value="DEPOSITO">Depósito</option>
                                  <option value="DEBITO">Débito</option>
                                  <option value="CHEQUE">Cheque</option>
                                </select>
                              </div>
                              <div class="col-6" id="pagoDivNumOp">
                                <label class="form-label fw-bold mb-0 text-dark" style="font-size:0.7rem;" id="pagoLblNumOp">Nº Referencia</label>
                                <input type="text" class="form-control form-control-sm" id="pagoNumOp" placeholder="Nº doc / Transf">
                              </div>
                              <div class="col-6 d-none" id="pagoDivFechaCobro">
                                <label class="form-label fw-bold mb-0 text-dark" style="font-size:0.7rem;">Fecha Cobro</label>
                                <input type="date" class="form-control form-control-sm" id="pagoFechaCobro">
                              </div>
                            </div>
                          </div>

                          <div class="col-12">
                            <label class="form-label fw-bold mb-0 text-muted" style="font-size:0.7rem;">Observaciones / Notas</label>
                            <input type="text" class="form-control form-control-sm shadow-none border-secondary-subtle" id="pagoObservaciones" placeholder="Comentario del pago">
                          </div>

                          <div class="col-12 mt-2">
                            <button type="submit" class="btn btn-success btn-sm w-100 py-2 fw-bold shadow-sm border-0" style="background: #198754;" id="pagoBtnRegistrar">
                              <i class="bi bi-check-circle me-2"></i>Registrar Pago y Generar Egreso
                            </button>
                          </div>
                        </div>
                      </form>
                    </div>
                  </div>
                  
                  <!-- Alerta de Factura Completamente Pagada -->
                  <div class="alert alert-success border-success border-opacity-25 text-center py-4 shadow-sm mb-0 d-none" id="pagoAlertaPagada">
                    <i class="bi bi-check-circle-fill fs-2 mb-2 text-success d-block"></i>
                    <h6 class="fw-bold mb-1 text-success">¡Documento Completamente Pagado!</h6>
                    <p class="text-muted mb-0" style="font-size: 0.75rem;">El saldo pendiente de esta compra es de $0.00.</p>
                  </div>
                  
                  <!-- Alerta para Nuevas Compras -->
                  <div class="alert alert-secondary bg-light border-secondary-subtle text-center py-4 shadow-sm mb-0" id="pagoAlertaNueva">
                    <i class="bi bi-credit-card-2-front fs-2 mb-2 text-muted d-block opacity-50"></i>
                    <h6 class="fw-bold mb-1 text-secondary">Nuevo Registro</h6>
                    <p class="text-muted mb-0" style="font-size: 0.75rem;">Guarda la compra primero para poder habilitar el registro de pagos internos.</p>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- ════════════════════════════════════════
               TAB 4: RETENCIONES (placeholder)
          ════════════════════════════════════════ -->
          <div class="tab-pane fade" id="tabRetenciones" role="tabpanel">
            <div class="card cmg-table-card border-0 shadow-none">
              <div class="card-header bg-white border-0 py-3 d-flex justify-content-between align-items-center">
                <div class="d-flex gap-2">
                  <button type="button" class="btn btn-primary btn-sm px-3" id="btnNuevaRetencionCompra" onclick="window.CMG_nuevaRetencionDesdeCompra()" disabled>
                    <i class="bi bi-plus-circle me-1"></i> Emitir Retención
                  </button>
                </div>
                <div class="ms-auto" id="mc-retenciones-info"></div>
              </div>

              <div class="card-body p-0">
                <div class="table-responsive" style="max-height: 400px;">
                  <table class="table table-hover align-middle mb-0">
                    <thead class="table-light sticky-top">
                      <tr>
                        <th class="ps-3" style="width: 180px;">Nº Retención</th>
                        <th style="width: 120px;">Fecha</th>
                        <th class="text-end" style="width: 120px;">Monto</th>
                        <th class="text-center" style="width: 120px;">Estado</th>
                        <th style="width: 40px;"></th>
                      </tr>
                    </thead>
                    <tbody id="mc-tbody-retenciones">
                      <tr>
                        <td colspan="5" class="text-center py-4 text-muted">
                          <i class="bi bi-file-earmark-text d-block fs-3 mb-2"></i>
                          No hay retenciones registradas para esta compra
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>

          <!-- PESTAÑA: INVENTARIO -->
          <div class="tab-pane fade" id="tabInventario" role="tabpanel">
            <div class="p-3">

              <!-- Contenedor de movimientos ya procesados -->
              <div id="mc-inventario-procesado" class="mb-3 d-none">
                <div class="card border-info bg-info bg-opacity-10 shadow-sm overflow-hidden">
                  <div class="card-header bg-info bg-opacity-25 py-2 border-0">
                    <h6 class="mb-0 text-info fw-bold small"><i class="bi bi-info-circle-fill me-2"></i>Movimientos procesados en inventario</h6>
                  </div>
                  <div class="card-body p-0">
                    <div class="table-responsive" style="max-height: 150px;">
                      <table class="table table-sm table-borderless mb-0 x-small bg-white">
                        <thead class="bg-light border-bottom">
                          <tr>
                            <th class="ps-3 py-1 text-muted">Producto</th>
                            <th class="py-1 text-muted">Bodega</th>
                            <th class="py-1 text-muted text-center">Cant.</th>
                            <th class="py-1 text-muted text-center">Fecha</th>
                            <th class="py-1 text-muted">Obs.</th>
                          </tr>
                        </thead>
                        <tbody id="mc-tbody-inventario-procesado"></tbody>
                      </table>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Aviso: nota de crédito de compra (tipo 04). Al procesar, los productos
                   SALEN del inventario (devolución al proveedor). Lo muestra mcActualizarUIInventario(). -->
              <div id="mc-inventario-aviso-nc" class="alert alert-danger bg-danger bg-opacity-10 d-flex align-items-start gap-2 py-2 px-3 mb-3 d-none">
                <i class="bi bi-box-arrow-up mt-1"></i>
                <div class="small">
                  <strong>Nota de crédito: los productos se restarán del inventario.</strong>
                  <div class="text-muted mt-1">
                    Al procesar se registra una salida en la bodega elegida por cada línea marcada (devolución al proveedor).
                    Si la bodega no tiene stock suficiente, la salida no se registra.
                  </div>
                </div>
              </div>

              <!-- Aviso: líneas sin vincular a un producto del catálogo.
                   Sin vinculación el inventario NO se puede registrar. -->
              <div id="mc-inventario-aviso-vinculacion" class="alert alert-warning d-flex align-items-start gap-2 py-2 px-3 mb-3 d-none">
                <i class="bi bi-exclamation-triangle-fill mt-1"></i>
                <div class="small">
                  <strong><span id="mc-inv-sin-vincular">0</span> de <span id="mc-inv-total-lineas">0</span> líneas sin vincular a un producto del catálogo.</strong>
                  <div class="text-muted mt-1">
                    Vincula cada línea pendiente para poder registrarla en inventario. Al vincularla se guarda la
                    homologación del proveedor, de modo que las próximas compras con el mismo código se vinculen solas.
                  </div>
                </div>
              </div>

              <div class="border rounded-3 overflow-hidden bg-white shadow-sm">
                <div class="table-responsive" style="max-height: 400px;">
                  <table class="table table-sm table-hover mb-0">
                    <thead>
                      <tr class="table-light border-bottom">
                        <th class="ps-3 py-2 small fw-bold text-muted">Producto / Descripción</th>
                        <th class="py-2 small fw-bold text-muted text-center" style="width: 100px;">Medida</th>
                        <th class="py-2 small fw-bold text-muted text-center" style="width: 120px;">Bodega</th>
                        <th class="py-2 small fw-bold text-muted text-center" style="width: 100px;">Cantidad</th>
                        <th class="py-2 small fw-bold text-muted text-end" style="width: 110px;">Costo Unit.</th>
                        <th class="py-2 small fw-bold text-muted text-center" style="width: 120px;">Lote</th>
                        <th class="py-2 small fw-bold text-muted text-center" style="width: 120px;">NUP / Serial</th>
                        <th class="py-2 small fw-bold text-muted text-center" style="width: 130px;">Caducidad</th>
                        <th class="py-2 small fw-bold text-muted text-center" style="width: 50px;"><i class="bi bi-check2-all"></i></th>
                      </tr>
                    </thead>
                    <tbody id="mc-tbody-inventario">
                      <tr>
                        <td colspan="9" class="text-center py-4 text-muted">
                          <i class="bi bi-box-seam d-block fs-3 mb-2"></i>
                          Agregue productos a la compra para verlos aquí
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>
                <div class="p-2 border-top bg-light d-flex justify-content-between align-items-center">
                  <div class="small text-muted ms-2">
                    <span id="mc-inventario-count">0</span> productos listos para procesar
                  </div>
                  <button type="button" class="btn btn-primary btn-sm px-3" id="btnProcesarInventario" onclick="mcProcesarInventario()">
                    <i class="bi bi-box-arrow-in-right me-1"></i> Procesar Entradas
                  </button>
                </div>
              </div>
            </div>
          </div>

          <?php if (\App\Helpers\Permisos::puedeVer('modulos/ordenes-compra')): ?>
          <!-- ════════════════════════════════════════
               PESTAÑA: ORDEN DE COMPRA
               Vincula esta compra (factura electrónica) con la orden de compra
               (pedido interno) del mismo proveedor y compara lo pedido vs lo facturado.
               ════════════════════════════════════════ -->
          <div class="tab-pane fade" id="tabOrdenCompra" role="tabpanel">
            <div class="p-3">

              <!-- Sin vincular: buscador de órdenes abiertas del proveedor -->
              <div id="oc-tab-sin-vincular">

                <!-- Aviso: compra nueva sin guardar todavía -->
                <div id="oc-tab-aviso-guardar" class="text-center py-4 text-muted d-none">
                  <i class="bi bi-save2 d-block fs-3 mb-2"></i>Guarde la compra primero para poder vincularla con una orden de compra.
                </div>

                <!-- Aviso: error al cargar la comparación/órdenes -->
                <div id="oc-tab-error" class="text-center py-4 text-danger d-none"></div>

                <!-- Formulario de vinculación (se conserva siempre en el DOM; solo se oculta/muestra) -->
                <div id="oc-tab-form">
                  <div class="alert alert-light border d-flex align-items-start gap-2 py-2 px-3 mb-3">
                    <i class="bi bi-info-circle mt-1"></i>
                    <div class="small">Vincule esta compra con la orden de compra (pedido interno) que le dio origen para comparar cantidades y precios pedidos vs. facturados.</div>
                  </div>
                  <div class="d-flex gap-2 align-items-end flex-wrap">
                    <div style="min-width:360px" class="position-relative">
                      <label class="form-label form-label-sm mb-1 fw-semibold">Orden de compra del proveedor</label>
                      <input type="text" id="oc-tab-buscar" class="form-control form-control-sm" placeholder="Buscar por número de orden..." autocomplete="off">
                      <input type="hidden" id="oc-tab-id-orden">
                      <div id="oc-tab-lista" class="list-group position-absolute z-3 shadow-sm w-100 d-none" style="max-height:220px;overflow-y:auto;"></div>
                    </div>
                    <button type="button" class="btn btn-primary btn-sm" id="oc-tab-btn-vincular" onclick="mcVincularOrdenCompra()" disabled>
                      <i class="bi bi-link-45deg me-1"></i> Vincular
                    </button>
                  </div>
                  <div id="oc-tab-sin-abiertas" class="text-muted small mt-3 d-none">
                    <i class="bi bi-inbox me-1"></i>Este proveedor no tiene órdenes de compra pendientes de recibir.
                  </div>
                </div>
              </div>

              <!-- Vinculada: cabecera + comparación -->
              <div id="oc-tab-vinculada" class="d-none">
                <div class="d-flex justify-content-between align-items-center border rounded-3 bg-light px-3 py-2 mb-3">
                  <div class="small">
                    <i class="bi bi-cart3 text-primary me-1"></i>
                    Orden <strong id="oc-tab-numero">—</strong>
                    <span class="text-muted ms-2">Fecha: <span id="oc-tab-fecha">—</span></span>
                    <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 ms-2" id="oc-tab-estado">—</span>
                  </div>
                  <div class="d-flex gap-2">
                    <button type="button" class="btn btn-outline-success btn-sm d-none" id="oc-tab-btn-cerrar" onclick="mcCerrarOrdenCompra()" title="El proveedor no entregará el saldo pendiente">
                      <i class="bi bi-check2-all me-1"></i> Cerrar orden (recibida)
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-sm" onclick="mcDesvincularOrdenCompra()">
                      <i class="bi bi-x-circle me-1"></i> Desvincular esta compra
                    </button>
                  </div>
                </div>

                <div id="oc-tab-compras-vinculadas" class="small text-muted mb-3"></div>

                <div class="border rounded-3 overflow-hidden bg-white shadow-sm">
                  <div class="table-responsive" style="max-height: 380px;">
                    <table class="table table-sm table-hover mb-0">
                      <thead>
                        <tr class="table-light border-bottom">
                          <th class="ps-3 py-2 small fw-bold text-muted">Producto</th>
                          <th class="py-2 small fw-bold text-muted text-center" style="width:100px">Cant. Pedida</th>
                          <th class="py-2 small fw-bold text-muted text-center" style="width:100px" title="Suma de todas las compras vinculadas a esta orden">Cant. Facturada</th>
                          <th class="py-2 small fw-bold text-muted text-end" style="width:100px">Precio Pedido</th>
                          <th class="py-2 small fw-bold text-muted text-end" style="width:100px">Precio Facturado</th>
                          <th class="py-2 small fw-bold text-muted text-center" style="width:110px">Estado</th>
                        </tr>
                      </thead>
                      <tbody id="oc-tab-tbody">
                        <tr><td colspan="6" class="text-center py-4 text-muted">Cargando...</td></tr>
                      </tbody>
                    </table>
                  </div>
                </div>

                <div id="oc-tab-sin-producto" class="mt-3 d-none">
                  <div class="small text-muted">
                    <i class="bi bi-exclamation-triangle text-warning me-1"></i>
                    Hay líneas sin un producto del catálogo vinculado (ni en la orden ni en la compra), por lo que no se pudieron comparar automáticamente. Revíselas manualmente:
                  </div>
                  <ul class="small mb-0 mt-1" id="oc-tab-sin-producto-lista"></ul>
                </div>
              </div>

            </div>
          </div>
          <?php endif; ?>

          <!-- ════════════════════════════════════════
               TAB: DOCUMENTOS RELACIONADOS
               Si el documento es una compra (factura) → muestra sus notas de
               crédito. Si es una nota de crédito → muestra la factura que modifica.
          ════════════════════════════════════════ -->
          <!-- ════════════════════════════════════════
               TAB: ATS
               Datos que no afectan al documento en sí, sino a cómo se reporta
               la compra en el Anexo Transaccional Simplificado.
          ════════════════════════════════════════ -->
          <div class="tab-pane fade" id="tabAts" role="tabpanel">
            <div class="p-3">
              <div class="row g-3">

                <!-- Parte relacionada -->
                <div class="col-md-5">
                  <div class="card h-100 shadow-sm">
                    <div class="card-header bg-white border-bottom py-2 px-3">
                      <h6 class="mb-0 small fw-bold"><i class="bi bi-people me-2 text-primary"></i>Parte relacionada</h6>
                    </div>
                    <div class="card-body p-3">
                      <div class="form-check">
                        <input class="form-check-input" type="checkbox" id="mcParteRelacionada">
                        <label class="form-check-label small fw-semibold" for="mcParteRelacionada">La transacción es con una parte relacionada</label>
                      </div>
                      <div class="x-small text-muted mt-2">
                        Se marca sola al elegir un proveedor que ya está registrado como parte
                        relacionada en su ficha.
                      </div>
                    </div>
                  </div>
                </div>

                <!-- Pago al exterior: bloque <pagoExterior> del ATS. Solo se llena
                     cuando el pago se hizo fuera del país; con pago local el anexo
                     reporta "NA" en los tres campos dependientes. -->
                <div class="col-md-7">
                  <div class="card h-100 shadow-sm">
                    <div class="card-header bg-white border-bottom py-2 px-3">
                      <h6 class="mb-0 small fw-bold"><i class="bi bi-globe-americas me-2 text-success"></i>Pago al exterior</h6>
                    </div>
                    <div class="card-body p-3">
                      <div class="row g-2">
                        <div class="col-md-5">
                          <label for="mcPagoLocExt" class="form-label small fw-bold d-block mb-1">Tipo de pago</label>
                          <select class="form-select form-select-sm" id="mcPagoLocExt">
                            <option value="01">01 - Pago local</option>
                            <option value="02">02 - Pago al exterior</option>
                          </select>
                        </div>
                        <div class="col-md-7">
                          <label for="mcCodPaisPago" class="form-label small fw-bold d-block mb-1">País donde se efectuó el pago</label>
                          <select class="form-select form-select-sm" id="mcCodPaisPago" disabled>
                            <option value="">-- Seleccione --</option>
                            <?php foreach (($paisesSri ?? []) as $codPais => $nombrePais): ?>
                              <option value="<?= htmlspecialchars((string) $codPais) ?>"><?= htmlspecialchars($codPais . ' - ' . $nombrePais) ?></option>
                            <?php endforeach; ?>
                          </select>
                        </div>
                        <div class="col-md-6">
                          <label for="mcAplicConvDobTrib" class="form-label small fw-bold d-block mb-1">Aplica convenio de doble tributación</label>
                          <select class="form-select form-select-sm" id="mcAplicConvDobTrib" disabled>
                            <option value="">-- Seleccione --</option>
                            <option value="SI">SI</option>
                            <option value="NO">NO</option>
                          </select>
                        </div>
                        <div class="col-md-6">
                          <label for="mcPagExtSujRetNorLeg" class="form-label small fw-bold d-block mb-1">Sujeto a retención según norma legal</label>
                          <select class="form-select form-select-sm" id="mcPagExtSujRetNorLeg" disabled>
                            <option value="">-- Seleccione --</option>
                            <option value="SI">SI</option>
                            <option value="NO">NO</option>
                          </select>
                        </div>
                        <div class="col-12">
                          <label for="mcCodRetAirExterior" class="form-label small fw-bold d-block mb-1">Concepto de Renta si no hay retención</label>
                          <select class="form-select form-select-sm" id="mcCodRetAirExterior" disabled>
                            <?= \App\Helpers\ConceptosRentaExterior::opcionesHtml() ?>
                          </select>
                          <div class="x-small text-muted mt-1">
                            Para el ATS, cuando la compra no lleva retención (p. ej. bienes de un país con convenio):
                            se reporta con la base de la compra al 0 %. Si registra una retención, el anexo usa la retención.
                          </div>
                        </div>
                      </div>
                      <div class="x-small text-muted mt-2">
                        Un comprobante emitido en el exterior (tipo 15) es siempre un pago al exterior:
                        el SRI rechaza el anexo si se declara como pago local.
                      </div>
                    </div>
                  </div>
                </div>

              </div>
            </div>
          </div>

          <!-- ════════════════════════════════════════
               TAB: DOCUMENTO FÍSICO (foto o PDF adjunto)
               Compras registradas a mano: no traen XML ni RIDE del SRI, así que
               se guarda aquí la foto o el escaneo del documento de respaldo.
               Lógica en public/js/modulos/compras_adjuntos.js.
          ════════════════════════════════════════ -->
          <div class="tab-pane fade" id="tabAdjuntos" role="tabpanel">
            <div class="p-2">
              <div class="alert alert-light border py-2 px-3 mb-3 small">
                <i class="bi bi-info-circle me-1 text-primary"></i>
                Adjunte la <strong>foto</strong> o el <strong>PDF</strong> del documento físico de esta compra para tenerlo de respaldo en el sistema.
                Se aceptan JPG, PNG, WEBP y PDF, hasta 10 MB por archivo y 10 archivos por compra.
              </div>

              <div class="d-flex gap-2 flex-wrap align-items-center mb-3" id="mc-adj-acciones">
                <input type="file" id="mc-adj-input" class="d-none" multiple accept="image/jpeg,image/png,image/webp,application/pdf,.pdf,.jpg,.jpeg,.png,.webp">
                <input type="file" id="mc-adj-camara" class="d-none" accept="image/*" capture="environment">
                <button type="button" class="btn btn-sm btn-outline-primary" id="mc-adj-btn-subir" onclick="document.getElementById('mc-adj-input').click()">
                  <i class="bi bi-upload me-1"></i>Subir foto o PDF
                </button>
                <button type="button" class="btn btn-sm btn-outline-secondary d-md-none" id="mc-adj-btn-camara" onclick="document.getElementById('mc-adj-camara').click()">
                  <i class="bi bi-camera me-1"></i>Tomar foto
                </button>
                <span class="small text-muted d-none" id="mc-adj-subiendo"><span class="spinner-border spinner-border-sm me-1"></span>Subiendo...</span>
              </div>

              <div id="mc-adj-aviso-nueva" class="alert alert-warning py-2 px-3 small d-none">
                <i class="bi bi-hourglass-split me-1"></i>
                La compra aún no está guardada: los archivos elegidos se adjuntarán automáticamente al pulsar <strong>Guardar</strong>.
              </div>

              <div id="mc-adj-lista" class="row g-2"></div>
              <div id="mc-adj-vacio" class="text-center text-muted py-4 small">
                <i class="bi bi-paperclip d-block fs-3 mb-2"></i>Esta compra no tiene el documento adjunto.
              </div>
            </div>
          </div>

          <div class="tab-pane fade" id="tabRelacionados" role="tabpanel">
            <div class="p-3">
              <div id="mc-relacionados-info" class="small text-muted mb-2"></div>
              <div id="mc-relacionados-cont">
                <div class="text-center py-4 text-muted">
                  <i class="spinner-border spinner-border-sm me-2"></i>Cargando documentos relacionados...
                </div>
              </div>
            </div>
          </div>

          <!-- ════════════════════════════════════════
               TAB: DETALLE DE REEMBOLSO (recibido)
               Solo visible cuando la compra es codDoc=01 con codDocReembolso=41
               (bloque <reembolsos> del XML: proveedores terceros que el emisor
               pagó a nombre de esta empresa — sustento ATS 08).
          ════════════════════════════════════════ -->
          <div class="tab-pane fade" id="tabReembolso" role="tabpanel">
            <div class="p-3">
              <div class="alert alert-light border py-2 px-3 mb-3" style="font-size:0.75rem;">
                <i class="bi bi-info-circle me-1"></i> Esta factura es un <strong>comprobante de venta emitido por reembolso</strong> (Anexo ATS código 41).
                El emisor pagó estos gastos a nombre de esta empresa; el sustento tributario se fija automáticamente en <strong>08 - Valor pagado para solicitar Reembolso de Gasto (intermediario)</strong>.
              </div>

              <div class="row g-2 mb-3">
                <div class="col-md-4">
                  <div class="bg-white border rounded p-2 shadow-sm text-center">
                    <div class="x-small text-muted">Total Base Reembolso</div>
                    <div class="fw-bold" id="mc-reembolso-total-base">0.00</div>
                  </div>
                </div>
                <div class="col-md-4">
                  <div class="bg-white border rounded p-2 shadow-sm text-center">
                    <div class="x-small text-muted">Total Impuesto Reembolso</div>
                    <div class="fw-bold" id="mc-reembolso-total-impuesto">0.00</div>
                  </div>
                </div>
                <div class="col-md-4">
                  <div class="bg-white border rounded p-2 shadow-sm text-center">
                    <div class="x-small text-muted">Comprobantes Reembolso</div>
                    <div class="fw-bold" id="mc-reembolso-total-comprobantes">0.00</div>
                  </div>
                </div>
              </div>

              <div class="border rounded-2 overflow-hidden bg-white">
                <div class="table-responsive" style="max-height: 320px;">
                  <table class="table table-sm mb-0">
                    <thead class="table-light">
                      <tr>
                        <th class="ps-2 py-1 small fw-bold text-muted">Identificación</th>
                        <th class="py-1 small fw-bold text-muted">Tipo doc.</th>
                        <th class="py-1 small fw-bold text-muted">Número</th>
                        <th class="py-1 small fw-bold text-muted">Fecha</th>
                        <th class="py-1 small fw-bold text-muted text-end">Base</th>
                        <th class="py-1 small fw-bold text-muted text-end pe-2">Impuesto</th>
                      </tr>
                    </thead>
                    <tbody id="mc-reembolso-tbody">
                      <tr id="mc-reembolso-vacio">
                        <td colspan="6" class="text-center text-muted small py-3">Sin terceros reembolsados.</td>
                      </tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>

        </div><!-- /tab-content -->
      </div><!-- /modal-body -->

      <div class="modal-footer justify-content-between bg-light border-top p-2">
        <div>
          <button type="button" class="btn btn-outline-danger btn-sm px-3 d-none" id="btnEliminarCompra" onclick="CMG_eliminar()">
            <i class="bi bi-trash3 me-1"></i> Eliminar
          </button>
        </div>
        <div>
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
            <i class="fa-solid fa-xmark me-1"></i>Cerrar
          </button>
          <button type="button" class="btn btn-primary px-4 btn-sm d-none" id="btnGuardarCompra" onclick="CMG_guardar()">
            <i class="bi bi-check2-circle me-1"></i> Guardar
          </button>
        </div>
      </div>

    </div><!-- /modal-content -->
  </div><!-- /modal-dialog -->
</div><!-- /modal -->
<!-- /MODAL COMPRAS -->