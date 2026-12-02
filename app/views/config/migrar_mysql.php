<?php
$base = BASE_URL;
/** @var array $empresasMigrar */
/** @var array $entidades */
?>
<script>document.body.classList.add('cmg-no-app-shell');</script>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
    <div>
        <h4 class="mb-0 fw-bold"><i class="bi bi-database-down text-primary me-2"></i><?= htmlspecialchars($titulo) ?></h4>
        <p class="text-muted mb-0 small">Conecta a la base MySQL del sistema anterior, revisa el resumen por empresa y migra la información al sistema nuevo.</p>
    </div>
    <a href="<?= $base ?>/config" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Volver a Configuración</a>
</div>

<!-- ① Registrar las empresas del sistema anterior (registro en el nuevo, sin correos) -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 border-bottom-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h6 class="mb-0 fw-bold"><i class="bi bi-building-add text-primary me-2"></i>Registrar empresas del sistema anterior</h6>
        <button class="btn btn-sm btn-outline-primary" id="btnListarEmpresas"><i class="bi bi-search me-1"></i> Buscar empresas por migrar</button>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-3">
            Crea en el sistema nuevo las empresas <b>activas</b> del sistema anterior que <b>aún no existen</b> aquí.
            Se registra <b>una empresa por contribuyente</b>, siempre con <b>RUC = base (10 dígitos) + 001</b> y
            <b>establecimiento matriz 001</b>, en ambiente <b>producción</b>. Los demás establecimientos (002, 003…)
            se crean como <b>sucursales</b> al migrar sus documentos con el <b>filtro de establecimiento</b>.
            <b>No se envía ningún correo</b>: los documentos legales se enviarán cuando edites y <b>guardes</b> la
            empresa por primera vez. El <b>usuario administrador</b> solo se crea si marcas la casilla.
        </p>
        <div id="empresasMigrarBox" style="display:none;">
            <div class="d-flex align-items-center gap-3 mb-2 flex-wrap">
                <input type="text" class="form-control form-control-sm" id="empFiltro" style="max-width:280px" placeholder="Filtrar por nombre o RUC…">
                <div><a href="#" class="small me-2" id="empTodas">Todas</a><a href="#" class="small" id="empNinguna">Ninguna</a></div>
                <span class="small text-muted" id="empContador"></span>
                <div class="form-check ms-auto mb-0" title="Crea un usuario nivel 2 (Administrador) con el correo de la empresa, sin enviar invitación.">
                    <input class="form-check-input" type="checkbox" id="empCrearAdmin">
                    <label class="form-check-label small" for="empCrearAdmin">Crear usuario administrador</label>
                </div>
                <button class="btn btn-sm btn-success" id="btnMigrarEmpresas" disabled><i class="bi bi-download me-1"></i> Migrar seleccionadas</button>
            </div>
            <div style="max-height:340px;overflow:auto;" class="border rounded">
                <table class="table table-sm table-hover mb-0 align-middle">
                    <thead class="table-light" style="position:sticky;top:0;z-index:1;">
                        <tr>
                            <th style="width:38px"><input type="checkbox" id="empChkAll" title="Seleccionar todas las visibles"></th>
                            <th>Empresa</th>
                            <th style="width:130px">RUC base</th>
                            <th style="width:110px" class="text-center">Estab.</th>
                            <th>Correo</th>
                        </tr>
                    </thead>
                    <tbody id="empTbody"></tbody>
                </table>
            </div>
        </div>
        <div id="empResultado" class="small mt-2"></div>
    </div>
</div>

<!-- ② Migrar usuarios del sistema anterior (nivel 1, sin correos) -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white py-3 border-bottom-0 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h6 class="mb-0 fw-bold"><i class="bi bi-people text-primary me-2"></i>Migrar usuarios del sistema anterior</h6>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-3">
            Selecciona una <b>empresa</b> y trae los usuarios <b>activos</b> del sistema anterior que pertenecen a esa
            empresa (por RUC). Se crean como <b>nivel 1</b> y se <b>asignan a esa misma empresa</b>, solo los que
            <b>no están registrados</b> aquí y <b>sin repetir correo</b>. Se crean con enlace de registro (fijan su
            contraseña al ingresar) y <b>no se envía correo</b>.
        </p>
        <div class="d-flex align-items-end gap-2 mb-3 flex-wrap">
            <div style="min-width:360px">
                <label class="form-label small fw-semibold mb-1">Empresa (destino)</label>
                <div class="position-relative">
                    <input type="text" class="form-control form-control-sm" id="usrEmpresaBuscar" autocomplete="off" placeholder="Buscar empresa por nombre o RUC…">
                    <input type="hidden" id="usrEmpresa">
                    <div id="ddUsrEmpresas" class="list-group position-absolute w-100 shadow-sm" style="max-height:260px;overflow:auto;z-index:1050;display:none;">
                        <?php foreach ($empresasMigrar as $e):
                            $est = str_pad((string)($e['establecimiento'] ?? ''), 3, '0', STR_PAD_LEFT);
                            $lbl = ($e['razon_social'] ?? '') . ' — RUC ' . ($e['ruc'] ?? '') . ' (' . $est . ')';
                            $busq = mb_strtolower(($e['razon_social'] ?? '') . ' ' . ($e['ruc'] ?? '') . ' ' . $est, 'UTF-8'); ?>
                            <button type="button" class="list-group-item list-group-item-action py-1 dd-usr-emp"
                                    data-id="<?= (int)$e['id'] ?>"
                                    data-label="<?= htmlspecialchars($lbl) ?>"
                                    data-search="<?= htmlspecialchars($busq) ?>">
                                <span class="fw-semibold"><?= htmlspecialchars($e['razon_social']) ?></span><br>
                                <span class="text-muted small">RUC <?= htmlspecialchars($e['ruc']) ?> · Est. <?= htmlspecialchars($est) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <button class="btn btn-sm btn-outline-primary" id="btnListarUsuarios" disabled><i class="bi bi-search me-1"></i> Buscar usuarios</button>
        </div>
        <div id="usuariosMigrarBox" style="display:none;">
            <div class="d-flex align-items-center gap-3 mb-2 flex-wrap">
                <input type="text" class="form-control form-control-sm" id="usrFiltro" style="max-width:280px" placeholder="Filtrar por nombre o correo…">
                <div><a href="#" class="small me-2" id="usrTodos">Todos</a><a href="#" class="small" id="usrNinguno">Ninguno</a></div>
                <span class="small text-muted" id="usrContador"></span>
                <button class="btn btn-sm btn-success ms-auto" id="btnMigrarUsuarios" disabled><i class="bi bi-download me-1"></i> Migrar seleccionados</button>
            </div>
            <div style="max-height:340px;overflow:auto;" class="border rounded">
                <table class="table table-sm table-hover mb-0 align-middle">
                    <thead class="table-light" style="position:sticky;top:0;z-index:1;">
                        <tr>
                            <th style="width:38px"><input type="checkbox" id="usrChkAll" title="Seleccionar todos los visibles"></th>
                            <th>Usuario</th>
                            <th>Correo</th>
                            <th style="width:120px" class="text-center">Cédula</th>
                            <th style="width:130px">Teléfono</th>
                        </tr>
                    </thead>
                    <tbody id="usrTbody"></tbody>
                </table>
            </div>
        </div>
        <div id="usrResultado" class="small mt-2"></div>
    </div>
</div>

<div class="row g-4">
    <!-- Paso 1: empresa + qué extraer -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 border-bottom-0 d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold"><i class="bi bi-1-circle text-primary me-2"></i>Empresa y datos a extraer</h6>
                <button class="btn btn-sm btn-outline-secondary" id="btnProbar" title="Probar conexión a la base anterior">
                    <i class="bi bi-plug"></i> Probar conexión
                </button>
            </div>
            <div class="card-body">
                <div id="estadoConexion" class="small mb-3"></div>

                <div class="mb-3">
                    <label class="form-label fw-semibold small">Empresa (destino)</label>
                    <div class="position-relative">
                        <input type="text" class="form-control" id="selEmpresaBuscar" autocomplete="off"
                               placeholder="Buscar por razón social, nombre comercial, RUC o establecimiento…">
                        <input type="hidden" id="selEmpresa">
                        <div id="ddEmpresas" class="list-group position-absolute w-100 shadow-sm"
                             style="max-height:260px;overflow:auto;z-index:1050;display:none;">
                            <?php foreach ($empresasMigrar as $e):
                                $est = str_pad((string)($e['establecimiento'] ?? ''), 3, '0', STR_PAD_LEFT);
                                // Buscar por nombre comercial Y razón social (nombre), además de RUC y establecimiento.
                                $busq = mb_strtolower(($e['nombre_comercial'] ?? '') . ' ' . ($e['nombre'] ?? '') . ' ' . ($e['razon_social'] ?? '') . ' ' . ($e['ruc'] ?? '') . ' ' . $est, 'UTF-8');
                            ?>
                                <button type="button" class="list-group-item list-group-item-action py-1 dd-emp"
                                        data-id="<?= (int)$e['id'] ?>"
                                        data-ruc="<?= htmlspecialchars($e['ruc']) ?>"
                                        data-est="<?= htmlspecialchars($est) ?>"
                                        data-nombre="<?= htmlspecialchars($e['razon_social']) ?>"
                                        data-search="<?= htmlspecialchars($busq) ?>">
                                    <span class="fw-semibold"><?= htmlspecialchars($e['razon_social']) ?></span><br>
                                    <span class="text-muted small">RUC <?= htmlspecialchars($e['ruc']) ?> · Est. <?= htmlspecialchars($est) ?></span>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <div class="form-text">Escribe para filtrar. Se busca en la base anterior por el RUC del contribuyente (todos sus establecimientos).</div>
                </div>

                <!-- Filtro opcional por establecimiento: traer solo un establecimiento de origen y ponerlo en un destino -->
                <div class="row g-2 mb-3" id="estabFiltroBox" style="display:none;">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small mb-1">Establecimiento de origen (viejo)</label>
                        <select class="form-select form-select-sm" id="estabOrigen" name="estab_origen">
                            <option value="">Todos los establecimientos</option>
                        </select>
                        <div class="form-text" style="font-size:.68rem;">Trae solo los documentos de ese establecimiento del sistema anterior.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold small mb-1">Establecimiento de destino (nuevo)</label>
                        <select class="form-select form-select-sm" id="estabDestino" name="estab_destino">
                            <option value="">El del documento (por su serie)</option>
                        </select>
                        <div class="form-text" style="font-size:.68rem;">Dónde cae todo lo migrado (no cambia la serie del documento).</div>
                    </div>
                </div>

                <label class="form-label fw-semibold small">¿Qué quieres extraer?</label>
                <div class="mb-2">
                    <a href="#" class="small me-2" id="selTodos">Todos</a>
                    <a href="#" class="small" id="selNinguno">Ninguno</a>
                </div>
                <div class="row g-1 mb-3">
                    <?php foreach ($entidades as $key => $def): ?>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input chk-ent" type="checkbox" value="<?= htmlspecialchars($key) ?>" id="ent_<?= htmlspecialchars($key) ?>" checked>
                                <label class="form-check-label small" for="ent_<?= htmlspecialchars($key) ?>"><?= htmlspecialchars($def['label']) ?></label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <button class="btn btn-primary w-100" id="btnAnalizar">
                    <i class="bi bi-clipboard-data me-1"></i> Analizar (resumen)
                </button>
            </div>
        </div>
    </div>

    <!-- Paso 2: resumen -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white py-3 border-bottom-0">
                <h6 class="mb-0 fw-bold"><i class="bi bi-2-circle text-primary me-2"></i>Resumen de la información</h6>
            </div>
            <div class="card-body">
                <div id="zonaResumen" class="text-muted small py-4 text-center">
                    Selecciona una empresa y los datos, y pulsa <b>Analizar</b> para ver cuántos registros hay en la base anterior.
                </div>
                <div id="zonaMigrar" class="d-none mt-3">
                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-auto">
                            <label class="form-label small mb-0">Desde</label>
                            <input type="date" class="form-control form-control-sm" id="fDesde">
                        </div>
                        <div class="col-auto">
                            <label class="form-label small mb-0">Hasta</label>
                            <input type="date" class="form-control form-control-sm" id="fHasta">
                        </div>
                        <div class="col text-end">
                            <button class="btn btn-outline-info btn-sm me-1" id="btnVerificarMig" title="Compara viejo vs migrado y revisa relaciones (solo lectura)"><i class="bi bi-clipboard-check me-1"></i> Verificar migración</button>
                            <button class="btn btn-outline-danger btn-sm me-1" id="btnEliminar"><i class="bi bi-trash3 me-1"></i> Eliminar migrados</button>
                            <button class="btn btn-success btn-sm" id="btnMigrar"><i class="bi bi-database-down me-1"></i> Migrar seleccionados</button>
                        </div>
                    </div>
                    <div class="small text-muted mb-2"><i class="bi bi-info-circle me-1"></i>El rango de fechas aplica a los <b>documentos</b> (facturas, compras, NC, retenciones, recibos). Los catálogos se migran completos. Vacío = todo el histórico.</div>
                    <div class="small text-muted mb-2"><i class="bi bi-trash3 me-1"></i><b>Eliminar migrados</b> borra lo que la migración insertó en las entidades seleccionadas (documentos, contabilidad, inventario) para volver a migrarlas y corregir errores. <b>No toca</b> registros nativos del sistema ni los catálogos (clientes/productos/proveedores…), que se auto-corrigen al re-migrar.</div>
                    <div id="zonaMigrarResultado" class="small"></div>
                    <hr class="my-2">
                    <div class="mb-1">
                        <button class="btn btn-outline-warning btn-sm" id="btnVerificarAnuladas">
                            <i class="bi bi-check2-square me-1"></i> Verificar / actualizar facturas anuladas
                        </button>
                        <span id="zonaAnuladas" class="small ms-2"></span>
                    </div>
                    <div class="form-text"><i class="bi bi-info-circle me-1"></i>Cruza las facturas migradas contra el estado del sistema anterior y marca como <b>anuladas</b> las que corresponda.</div>
                </div>
            </div>
        </div>
    </div>

    <!-- Paso 3: importar la configuración contable (reglas generales), con revisión previa -->
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex align-items-center justify-content-between">
                <h6 class="mb-0 fw-bold"><i class="bi bi-3-circle text-primary me-2"></i>Configuración contable (opcional)</h6>
                <button class="btn btn-sm btn-outline-primary" id="btnCfgPrev">
                    <i class="bi bi-search me-1"></i> Revisar configuración del sistema anterior
                </button>
            </div>
            <div class="card-body">
                <div class="small text-muted mb-2">
                    <i class="bi bi-info-circle me-1"></i>
                    Trae las <b>reglas generales</b> de cuentas del sistema anterior (ventas, compras, recibos, rol de pagos).
                    Primero migre el <b>Plan de cuentas</b>: las cuentas destino se resuelven por su código.
                    Nada se guarda hasta que usted elija qué aplicar.
                </div>
                <div id="cfgResumen" class="small mb-2"></div>
                <div id="cfgTabla" class="table-responsive" style="max-height:420px;overflow:auto;"></div>
                <div id="cfgAcciones" class="mt-2 d-none">
                    <button class="btn btn-success btn-sm" id="btnCfgAplicar">
                        <i class="bi bi-check2-circle me-1"></i> Aplicar seleccionadas
                    </button>
                    <span id="cfgAplicarMsg" class="small ms-2"></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Paso 3b: configuración contable POR ENTIDAD (proveedor, IVA por tarifa, retenciones, formas de pago/bancos, conceptos ing/egr) -->
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex align-items-center justify-content-between">
                <h6 class="mb-0 fw-bold"><i class="bi bi-diagram-3 text-primary me-2"></i>Configuración contable por entidad (opcional)</h6>
                <button class="btn btn-sm btn-outline-primary" id="btnCfg3Prev">
                    <i class="bi bi-search me-1"></i> Revisar configuración por entidad
                </button>
            </div>
            <div class="card-body">
                <div class="small text-muted mb-2">
                    <i class="bi bi-info-circle me-1"></i>
                    Trae las reglas <b>por entidad</b> del sistema anterior: cuenta de gasto por proveedor, IVA por tarifa,
                    retenciones por código, cuentas de las formas de cobro/pago y bancos, y conceptos de ingreso/egreso.
                    Migre primero <b>Plan de cuentas</b>, <b>Proveedores</b>, <b>Formas de cobro/pago</b> y <b>Cuentas bancarias</b>.
                    Nada se guarda hasta que usted elija qué aplicar.
                </div>
                <div id="cfg3Resumen" class="small mb-2"></div>
                <div id="cfg3Tabla" class="table-responsive" style="max-height:460px;overflow:auto;"></div>
                <div id="cfg3Acciones" class="mt-2 d-none">
                    <button class="btn btn-success btn-sm" id="btnCfg3Aplicar">
                        <i class="bi bi-check2-circle me-1"></i> Aplicar seleccionadas
                    </button>
                    <span id="cfg3AplicarMsg" class="small ms-2"></span>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const base = '<?= $base ?>';
    const $ = (id) => document.getElementById(id);
    const fmt = (n) => (n === null || n === undefined) ? '—' : Number(n).toLocaleString('es-EC');

    const entsSeleccionadas = () => Array.from(document.querySelectorAll('.chk-ent:checked')).map(c => c.value);

    $('selTodos').addEventListener('click', (e) => { e.preventDefault(); document.querySelectorAll('.chk-ent').forEach(c => c.checked = true); });
    $('selNinguno').addEventListener('click', (e) => { e.preventDefault(); document.querySelectorAll('.chk-ent').forEach(c => c.checked = false); });

    // ── Buscador de empresa (destino) ──
    const dd = $('ddEmpresas'), buscar = $('selEmpresaBuscar');
    const items = Array.from(document.querySelectorAll('.dd-emp'));

    function filtrarEmpresas() {
        const q = buscar.value.trim().toLowerCase();
        let visibles = 0;
        items.forEach(it => {
            const ok = q === '' || it.dataset.search.indexOf(q) !== -1;
            it.style.display = ok ? '' : 'none';
            if (ok) visibles++;
        });
        dd.style.display = visibles ? 'block' : 'none';
    }
    buscar.addEventListener('focus', filtrarEmpresas);
    buscar.addEventListener('input', () => { $('selEmpresa').value = ''; filtrarEmpresas(); });
    items.forEach(it => it.addEventListener('click', () => {
        $('selEmpresa').value = it.dataset.id;
        buscar.value = it.dataset.nombre + ' (RUC ' + it.dataset.ruc + ' · Est. ' + it.dataset.est + ')';
        dd.style.display = 'none';
        cargarEstablecimientos(it.dataset.id);
    }));

    // Carga los establecimientos de origen (viejo) y destino (nuevo) para el filtro opcional.
    async function cargarEstablecimientos(idEmpresa) {
        const box = $('estabFiltroBox'), selO = $('estabOrigen'), selD = $('estabDestino');
        selO.innerHTML = '<option value="">Todos los establecimientos</option>';
        selD.innerHTML = '<option value="">El del documento (por su serie)</option>';
        box.style.display = 'none';
        if (!idEmpresa) return;
        try {
            const r = await fetch(base + '/config/migrarMysql?action=establecimientos&id_empresa=' + encodeURIComponent(idEmpresa)).then(x => x.json());
            if (!r.ok) return;
            (r.origen || []).forEach(e => { selO.insertAdjacentHTML('beforeend', '<option value="' + esc(e.codigo) + '">' + esc(e.codigo) + (e.nombre ? ' — ' + esc(e.nombre) : '') + '</option>'); });
            (r.destino || []).forEach(e => { selD.insertAdjacentHTML('beforeend', '<option value="' + esc(e.codigo) + '">' + esc(e.codigo) + (e.nombre ? ' — ' + esc(e.nombre) : '') + '</option>'); });
            box.style.display = '';
        } catch (e) { /* silencioso: el filtro es opcional */ }
    }
    document.addEventListener('click', (e) => {
        if (!dd.contains(e.target) && e.target !== buscar) dd.style.display = 'none';
    });

    // Probar conexión
    $('btnProbar').addEventListener('click', async () => {
        $('estadoConexion').innerHTML = '<span class="text-muted"><span class="spinner-border spinner-border-sm me-1"></span> Probando...</span>';
        try {
            const r = await fetch(base + '/config/migrarMysql?action=probar').then(x => x.json());
            $('estadoConexion').innerHTML = r.ok
                ? `<span class="text-success"><i class="bi bi-check-circle me-1"></i>${r.mensaje} — ${r.server || ''}</span>`
                : `<span class="text-danger"><i class="bi bi-x-circle me-1"></i>${r.mensaje}</span>`;
        } catch (e) {
            $('estadoConexion').innerHTML = `<span class="text-danger">Error: ${e.message}</span>`;
        }
    });

    // Analizar
    $('btnAnalizar').addEventListener('click', async () => {
        const idEmpresa = $('selEmpresa').value;
        if (!idEmpresa) { alert('Seleccione una empresa.'); return; }
        const entidades = entsSeleccionadas();
        if (!entidades.length) { alert('Seleccione al menos un tipo de dato.'); return; }

        const btn = $('btnAnalizar');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Analizando...';
        try {
            const body = new URLSearchParams();
            body.append('id_empresa', idEmpresa);
            entidades.forEach(v => body.append('entidades[]', v));
            const res = await fetch(base + '/config/migrarMysql?action=analizar', { method: 'POST', body }).then(r => r.json());
            if (!res.ok) throw new Error(res.mensaje || 'Error al analizar');
            pintar(res);
        } catch (e) {
            $('zonaResumen').innerHTML = '<div class="alert alert-danger mb-0">' + e.message + '</div>';
        } finally {
            btn.disabled = false; btn.innerHTML = '<i class="bi bi-clipboard-data me-1"></i> Analizar (resumen)';
        }
    });

    function fmtTiempo(seg) {
        seg = Math.max(0, Math.round(seg));
        if (seg < 60) return seg + ' s';
        const m = Math.floor(seg / 60), s = seg % 60;
        if (m < 60) return m + ' min' + (s ? ' ' + s + ' s' : '');
        const h = Math.floor(m / 60);
        return h + ' h ' + (m % 60) + ' min';
    }

    function pintar(res) {
        const rows = Object.entries(res.data).map(([k, f]) => {
            const rango = f.fecha_min ? ('desde <b>' + f.fecha_min + '</b>' + (f.fecha_max ? ' hasta <b>' + f.fecha_max + '</b>' : '')) : '<span class="text-muted">—</span>';
            return `<tr>
                <td>${f.label}</td>
                <td class="text-muted small">${f.tabla}</td>
                <td class="text-end fw-bold">${f.error ? '<span class="text-danger" title="' + f.error + '">error</span>' : fmt(f.total)}</td>
                <td class="small">${rango}</td>
            </tr>`;
        }).join('');
        const total  = Object.values(res.data).reduce((a, f) => a + (f.total || 0), 0);
        const estSeg = Object.values(res.data).reduce((a, f) => a + (f.est_segundos || 0), 0);
        const ambTxt = res.ambiente === '2' ? 'PRODUCCIÓN' : (res.ambiente === '1' ? 'PRUEBAS' : '—');
        const ambCls = res.ambiente === '2' ? 'text-danger' : 'text-success';
        $('zonaResumen').innerHTML =
            `<div class="alert alert-info py-2 small mb-3">
                RUC en base anterior: <b>${res.ruc}</b> · Total de registros: <b>${fmt(total)}</b><br>
                <i class="bi bi-diagram-3 me-1"></i>Ambiente de la empresa (destino): <b class="${ambCls}">${ambTxt}</b>${res.ambiente ? ' (' + res.ambiente + ')' : ''} <span class="text-muted">— los documentos migrados se marcan con este ambiente</span><br>
                <i class="bi bi-clock me-1"></i>Tiempo estimado de migración (lo marcado): <b>~${fmtTiempo(estSeg)}</b>
                <span class="text-muted">— aproximado; los catálogos van más rápido que los documentos</span>
             </div>
             <table class="table table-sm align-middle mb-0">
                <thead><tr><th>Dato</th><th class="text-muted small">Tabla origen</th><th class="text-end">Registros</th><th>Registros desde</th></tr></thead>
                <tbody>${rows}</tbody>
             </table>`;
        $('zonaMigrar').classList.remove('d-none');
        $('zonaMigrarResultado').innerHTML = '';
    }

    // Verificar migración: cobertura (viejo vs migrado) + integridad. Solo lectura.
    $('btnVerificarMig').addEventListener('click', async () => {
        const idEmpresa = $('selEmpresa').value;
        if (!idEmpresa) { alert('Seleccione una empresa.'); return; }
        Swal.fire({ title: 'Verificando migración…', html: '<div class="spinner-border text-info" role="status" style="width:2.2rem;height:2.2rem;"></div><div class="text-muted small mt-2">Comparando viejo vs migrado y revisando relaciones…</div>', showConfirmButton: false, allowOutsideClick: false, allowEscapeKey: false });
        try {
            const b = new URLSearchParams(); b.append('id_empresa', idEmpresa);
            const r = await fetch(base + '/config/migrarMysql?action=verificar-migracion', { method: 'POST', body: b }).then(x => x.json());
            if (!r.ok) { await Swal.fire({ icon: 'error', title: 'Error', text: r.mensaje || 'Falló la verificación' }); return; }
            const d = r.data || {};
            let cob = '<table class="table table-sm table-bordered mb-0"><thead><tr><th class="text-start">Dato</th><th class="text-end">Viejo</th><th class="text-end">Migrado</th><th class="text-end">Faltan</th></tr></thead><tbody>';
            (d.cobertura || []).forEach(c => {
                const falt = c.faltan > 0 ? `<b class="text-danger">${c.faltan}</b>` : '<span class="text-success">0</span>';
                cob += `<tr><td class="text-start">${esc(c.label)}</td><td class="text-end">${fmt(c.viejo)}</td><td class="text-end">${fmt(c.migrado)}</td><td class="text-end">${falt}</td></tr>`;
            });
            cob += '</tbody></table>';
            let hall;
            if ((d.hallazgos || []).length) {
                hall = '<table class="table table-sm table-bordered mb-0"><thead><tr><th class="text-start">Problema</th><th class="text-end">Cant.</th><th class="text-start">Ejemplos</th></tr></thead><tbody>';
                d.hallazgos.forEach(h => { hall += `<tr><td class="text-start">${esc(h.descripcion)}</td><td class="text-end text-danger fw-bold">${fmt(h.cantidad)}</td><td class="text-start small text-muted">${esc(h.muestra || '')}</td></tr>`; });
                hall += '</tbody></table>';
            } else {
                hall = '<div class="alert alert-success small mb-0"><i class="bi bi-check-circle me-1"></i>Sin problemas de integridad detectados.</div>';
            }
            await Swal.fire({
                title: 'Verificación de migración',
                html: `<div class="text-start">
                         <h6 class="mt-1">Cobertura (viejo vs migrado)</h6>
                         <div style="max-height:38vh;overflow:auto;">${cob}</div>
                         <div class="text-muted" style="font-size:.72rem;">«Faltan» es aproximado: el conteo viejo incluye todo el RUC (todos los establecimientos) y puede contar anulados u otros tipos que la migración excluye a propósito.</div>
                         <h6 class="mt-3">Integridad / relaciones</h6>
                         <div style="max-height:32vh;overflow:auto;">${hall}</div>
                       </div>`,
                width: 740, confirmButtonText: 'Cerrar', confirmButtonColor: '#0dcaf0'
            });
        } catch (e) { await Swal.fire({ icon: 'error', title: 'Error', text: e.message }); }
    });

    // Migrar los datos seleccionados (uno por uno) con modal de progreso + tiempo restante
    $('btnMigrar').addEventListener('click', async () => {
        const idEmpresa = $('selEmpresa').value;
        if (!idEmpresa) { alert('Seleccione una empresa.'); return; }
        const entidades = entsSeleccionadas();
        if (!entidades.length) { alert('Seleccione al menos un dato.'); return; }

        // Feedback inmediato mientras se consulta el ambiente y se estima (puede tardar en compras)
        Swal.fire({
            title: 'Preparando migración…',
            html: '<div class="spinner-border text-success mb-2" role="status" style="width:2.2rem;height:2.2rem;"></div>'
                + '<div class="text-muted small">Consultando el ambiente de la empresa y estimando el tiempo…</div>',
            showConfirmButton: false, allowOutsideClick: false, allowEscapeKey: false
        });

        // Consultar ambiente de la empresa + estimaciones ANTES de confirmar (para mostrarlos)
        const estMap = {}, labelMap = {}, totalMap = {};
        let ambiente = null;
        try {
            const b = new URLSearchParams();
            b.append('id_empresa', idEmpresa);
            entidades.forEach(v => b.append('entidades[]', v));
            const an = await fetch(base + '/config/migrarMysql?action=analizar', { method: 'POST', body: b }).then(r => r.json());
            if (an.ok) { ambiente = an.ambiente; for (const [k, f] of Object.entries(an.data)) { estMap[k] = f.est_segundos || 0; labelMap[k] = f.label || k; totalMap[k] = f.total || 0; } }
        } catch (e) { /* sin estimación: se usa un aproximado */ }

        // Aviso: registros que YA existen en el módulo destino y NO vienen de la migración
        // (capturados en el nuevo sistema o por otra vía). Podrían duplicarse. Respeta Desde/Hasta.
        const fDesde = $('fDesde').value, fHasta = $('fHasta').value;
        let existentes = {};
        try {
            const b = new URLSearchParams();
            b.append('id_empresa', idEmpresa);
            entidades.forEach(v => b.append('entidades[]', v));
            if (fDesde) b.append('desde', fDesde);
            if (fHasta) b.append('hasta', fHasta);
            const ex = await fetch(base + '/config/migrarMysql?action=verificar-existentes', { method: 'POST', body: b }).then(r => r.json());
            if (ex.ok) existentes = ex.data || {};
        } catch (e) { /* sin verificación: se continúa igual */ }

        // Guardarraíl: el RUC de esta empresa ¿ya se migró bajo OTRO establecimiento? El origen se
        // trae por RUC (no por establecimiento), así que repetirlo duplicaría todo el histórico.
        let hermana = null;
        try {
            const b = new URLSearchParams();
            b.append('id_empresa', idEmpresa);
            const rh = await fetch(base + '/config/migrarMysql?action=verificar-ruc-migrado', { method: 'POST', body: b }).then(r => r.json());
            if (rh.ok) hermana = rh.hermana || null;
        } catch (e) { /* sin verificación: se continúa igual */ }

        // Si se fijó "Establecimiento origen" DISTINTO al ya migrado, la migración trae SOLO ese
        // establecimiento (clausulaEstabOrigen filtra por ruc_empresa=base+estab): no hay duplicación.
        const eOrigAviso = ($('estabOrigen') || {}).value || '';
        const hermanaFuerte = !!hermana && (!eOrigAviso || eOrigAviso === (hermana.establecimiento || ''));

        let avisoHtml = '';
        if (hermana && !hermanaFuerte) {
            avisoHtml +=
                `<div class="alert alert-info text-start small mt-2 mb-0">
                    <b><i class="bi bi-info-circle me-1"></i>RUC ya migrado en otro establecimiento</b>
                    Este RUC ya tiene datos bajo el establecimiento <b>${hermana.establecimiento}</b> (${hermana.nombre}),
                    pero fijaste <b>Establecimiento origen = ${eOrigAviso}</b>: se traerá <b>solo</b> ese establecimiento,
                    así que <b>no se duplica</b> lo del ${hermana.establecimiento}. Verifica no migrar dos veces el mismo establecimiento.
                 </div>`;
        } else if (hermana) {
            avisoHtml +=
                `<div class="alert alert-danger text-start small mt-2 mb-0">
                    <b><i class="bi bi-exclamation-octagon me-1"></i>¡Atención, RUC ya migrado!</b>
                    Este RUC ya tiene datos migrados bajo el establecimiento <b>${hermana.establecimiento}</b> (${hermana.nombre}).
                    La base anterior se consulta por RUC completo, sin distinguir establecimiento: migrar aquí también
                    <b>traerá y duplicará TODO el histórico</b> que ya se migró en ese otro establecimiento.
                    <br><b>Para traer solo un establecimiento</b>, fija arriba <b>«Establecimiento origen»</b> (p. ej. 002) antes de migrar.
                 </div>`;
        }

        const entExist = Object.keys(existentes);
        if (entExist.length) {
            const filas = entExist.map(k => `<tr><td class="text-start">${existentes[k].label}</td><td class="text-end fw-bold text-warning">${fmt(existentes[k].nativos)}</td></tr>`).join('');
            avisoHtml +=
                `<div class="alert alert-warning text-start small mt-2 mb-0">
                    <b><i class="bi bi-exclamation-triangle me-1"></i>Atención:</b> estos módulos YA tienen registros que <b>no</b> provienen de la migración:
                    <table class="table table-sm mb-1 mt-1"><tbody>${filas}</tbody></table>
                    La migración evita duplicar por número de documento / identificación, pero <b>revíselos</b>: si un registro nativo tiene distinto número al del sistema anterior, podría <b>duplicarse</b>.
                 </div>`;
        }

        const hayAviso = hermanaFuerte || entExist.length > 0;
        const ambTxt = ambiente === '2' ? 'PRODUCCIÓN' : (ambiente === '1' ? 'PRUEBAS' : 'desconocido');
        const ambCls = ambiente === '2' ? 'text-danger' : 'text-success';
        const conf = await Swal.fire({
            title: hermanaFuerte ? '¿Migrar de todas formas? (RUC ya migrado)' : '¿Migrar los datos seleccionados?',
            html: `Se traerán <b>${entidades.length}</b> tipo(s) de dato desde la base anterior.<br>
                   Ambiente de la empresa (destino): <b class="${ambCls}">${ambTxt}</b>${ambiente ? ' (' + ambiente + ')' : ''}<br>
                   <span class="text-muted small">Es idempotente: no duplica lo ya migrado. Los documentos se marcan con este ambiente.</span>
                   ${avisoHtml}`,
            icon: hermanaFuerte ? 'error' : (entExist.length ? 'warning' : 'question'), showCancelButton: true,
            confirmButtonText: hayAviso ? 'Entiendo, migrar de todas formas' : 'Sí, migrar',
            cancelButtonText: 'Cancelar', confirmButtonColor: hermanaFuerte ? '#dc3545' : (entExist.length ? '#fd7e14' : '#198754')
        });
        if (!conf.isConfirmed) return;

        const desde = $('fDesde').value, hasta = $('fHasta').value;
        const btn = $('btnMigrar');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Migrando...';
        $('zonaMigrarResultado').innerHTML = '';

        const totalEnt = entidades.length;
        const totals = { migrados: 0, vinculados: 0, ya: 0, omitidos: 0, errores: 0 };
        let hecho = 0, entActual = '', restante = 0;
        let curDone = 0, curTotal = 0, curEst = 0, restBase = 0; // progreso fino (por registros) de la entidad actual
        const estDespuesDe = (idx) => entidades.slice(idx + 1).reduce((a, e) => a + (estMap[e] || 3), 0);
        function recalcRestante() {
            const frac = curTotal > 0 ? Math.min(1, curDone / curTotal) : 0;
            restante = restBase + curEst * (1 - frac);
        }

        function pintarSwal() {
            const body = document.getElementById('migSwalBody');
            if (!body) return;
            const frac = curTotal > 0 ? Math.min(1, curDone / curTotal) : 0;
            // La barra general incluye la fracción de la etapa en curso, así avanza de forma continua
            const pct = Math.round(((hecho + frac) / totalEnt) * 100);
            const fracPct = Math.round(frac * 100);
            const fino = entActual
                ? `<div class="small text-muted mt-2 d-flex justify-content-between"><span>Registros de esta etapa</span><span>${fmt(curDone)}${curTotal ? ' / ' + fmt(curTotal) : ''}</span></div>
                   <div class="progress mt-1" style="height:14px;"><div class="progress-bar bg-info" style="width:${fracPct}%">${fracPct}%</div></div>`
                : '';
            body.innerHTML =
                `<div class="mb-2">${entActual ? ('Procesando: <b>' + (labelMap[entActual] || entActual) + '</b>') : 'Preparando…'}</div>
                 <div class="progress" style="height:20px;">
                    <div class="progress-bar progress-bar-striped progress-bar-animated bg-success" style="width:${pct}%">${hecho}/${totalEnt} etapas</div>
                 </div>
                 ${fino}
                 <div class="mt-3"><i class="bi bi-clock me-1"></i>Tiempo restante estimado: <b>${(restante > 0.5) ? fmtTiempo(restante) : (entActual ? 'finalizando…' : fmtTiempo(0))}</b></div>
                 <div class="text-muted small mt-1">migrados ${fmt(totals.migrados)} · vinculados ${fmt(totals.vinculados)} · omitidos ${fmt(totals.omitidos)} · errores ${fmt(totals.errores)}</div>`;
        }

        restBase = estDespuesDe(-1); curEst = 0; recalcRestante();
        let cancelado = false, abortCtrl = null;
        Swal.fire({
            title: 'Migrando información…',
            html: '<div id="migSwalBody"></div><div class="text-center"><button type="button" id="migCancelBtn" class="btn btn-outline-danger btn-sm mt-3"><i class="bi bi-x-circle me-1"></i>Cancelar migración</button></div>',
            allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
            didOpen: async () => {
              pintarSwal();
              const cancelBtn = document.getElementById('migCancelBtn');
              cancelBtn.addEventListener('click', () => {
                  cancelado = true;
                  cancelBtn.disabled = true; cancelBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Cancelando…';
                  if (abortCtrl) { try { abortCtrl.abort(); } catch (e) {} }
              });
              const timer = setInterval(() => { restante = Math.max(0, restante - 1); pintarSwal(); }, 1000);
              for (let i = 0; i < entidades.length; i++) {
            if (cancelado) break;
            const ent = entidades[i];
            entActual = ent;
            curTotal = totalMap[ent] || 0; curEst = estMap[ent] || 3; restBase = estDespuesDe(i); curDone = 0;
            // Sondeo del progreso real (registros ya migrados/vinculados) en paralelo a la migración
            const sondear = async () => {
                try {
                    const p = await fetch(base + '/config/migrarMysql?action=progreso&id_empresa=' + encodeURIComponent(idEmpresa) + '&entidad=' + encodeURIComponent(ent)).then(r => r.json());
                    if (p.ok) { curDone = p.hechos; recalcRestante(); pintarSwal(); }
                } catch (e) { /* ignorar */ }
            };
            await sondear(); // línea base
            recalcRestante(); pintarSwal();
            const sondeo = setInterval(sondear, 800);
            logMig(ent, '<span class="text-muted">migrando…</span>');
            try {
                const body = new URLSearchParams();
                body.append('id_empresa', idEmpresa);
                body.append('entidad', ent);
                if (desde) body.append('desde', desde);
                if (hasta) body.append('hasta', hasta);
                const eOrig = ($('estabOrigen') || {}).value || '';
                const eDest = ($('estabDestino') || {}).value || '';
                if (eOrig) body.append('estab_origen', eOrig);
                if (eDest) body.append('estab_destino', eDest);
                abortCtrl = new AbortController();
                const res = await fetch(base + '/config/migrarMysql?action=migrar', { method: 'POST', body, signal: abortCtrl.signal }).then(r => r.json());
                if (!res.ok) { logMig(ent, '<span class="text-danger">' + res.mensaje + '</span>'); continue; }
                const d = res.data;
                if (d.no_implementado) { logMig(ent, '<span class="text-muted">próximamente</span>'); continue; }
                totals.migrados += d.migrados || 0; totals.vinculados += d.vinculados || 0;
                totals.ya += d.ya_migrados || 0; totals.omitidos += d.omitidos || 0; totals.errores += d.errores || 0;
                const partes = [`<span class="text-success fw-bold">migrados ${fmt(d.migrados)}</span>`];
                if (d.vinculados !== undefined) partes.push(`vinculados ${fmt(d.vinculados)}`);
                partes.push(`ya estaban ${fmt(d.ya_migrados)}`);
                if (d.omitidos !== undefined) partes.push(`omitidos <b class="${d.omitidos ? 'text-warning' : ''}">${fmt(d.omitidos)}</b>`);
                partes.push(`errores <b class="${d.errores ? 'text-danger' : ''}">${fmt(d.errores)}</b>`);
                let html = partes.join(' · ') + ` <span class="text-muted">(de ${fmt(d.total)})</span>`;
                if (d.error_muestra) html += `<br><span class="text-danger small">⚠ ${d.error_muestra}</span>`;
                if (d.omitidos > 0) {
                    // Cada entidad informa su propio motivo (omitidos_motivo). Si no lo trae, es un
                    // documento y el motivo es el cliente/proveedor sin identificación.
                    const motivo = d.omitidos_motivo || 'el documento de origen no tiene cliente/proveedor con identificación (RUC/cédula)';
                    html += `<br><span class="text-warning small">ℹ ${fmt(d.omitidos)} omitido(s): ${motivo}.</span>`;
                }
                if (d.vinculados > 0) {
                    const muestra = (d.vinculados_muestra && d.vinculados_muestra.length)
                        ? ': ' + d.vinculados_muestra.map(x => String(x).replace(/</g, '&lt;')).join(', ') + (d.vinculados > d.vinculados_muestra.length ? '…' : '')
                        : '';
                    html += `<br><span class="text-info small">ℹ ${fmt(d.vinculados)} ya existía(n) en el sistema (mismo nombre/identificación o número) → se vincularon, NO se duplicaron${muestra}</span>`;
                }
                if (d.iva_x1000_corregidos > 0) {
                    const muestra = (d.iva_x1000_muestra || []).map(x => String(x).replace(/</g, '&lt;')).join(', ');
                    html += `<br><span class="text-warning small">🛠 ${fmt(d.iva_x1000_corregidos)} asiento(s) de compra venían del sistema anterior con el IVA multiplicado por 1000 → se corrigieron al importar${muestra ? ': ' + muestra : ''}${d.iva_x1000_corregidos > (d.iva_x1000_muestra || []).length ? '…' : ''}</span>`;
                }
                // Cobros: líneas que pagan un recibo de venta, enlazadas al recibo migrado (cruzan su saldo).
                if (d.recibos_enlazados > 0) {
                    html += `<br><span class="text-success small">🔗 ${fmt(d.recibos_enlazados)} pago(s) de recibos de venta cruzados con su recibo.</span>`;
                }
                // Pagos/Cobros migrados después de la Contabilidad: se enlazan con su asiento ya migrado.
                if (d.asientos_enlazados > 0) {
                    html += `<br><span class="text-success small">🔗 ${fmt(d.asientos_enlazados)} documento(s) enlazado(s) con su asiento contable ya migrado.</span>`;
                }
                // Documentos que ya tenían asiento generado en el sistema nuevo: el del viejo no lo reemplaza.
                if (d.asientos_con_propio > 0) {
                    const ej = (d.asientos_con_propio_muestra || []).join(', ').replace(/</g, '&lt;');
                    html += `<br><span class="text-danger small">⚠ ${fmt(d.asientos_con_propio)} asiento(s) del sistema anterior son de documentos que ya tienen su asiento generado en este sistema: no se enlazaron. Revise en Asientos Contables y anule el que sobre para no duplicar${ej ? ' (ej. ' + ej + ')' : ''}.</span>`;
                }
                // Anulados en el sistema anterior después de migrar la Contabilidad: su asiento se anula.
                if (d.asientos_anulados > 0) {
                    html += `<br><span class="text-warning small">⊘ ${fmt(d.asientos_anulados)} documento(s) anulado(s) en el sistema anterior: se anuló su asiento contable migrado.</span>`;
                }
                // Liquidaciones hasta 2020 sin pagos registrados: el sistema anterior no los guardaba.
                if (d.pagadas_sistema_anterior > 0) {
                    html += `<br><span class="text-success small">✔ ${fmt(d.pagadas_sistema_anterior)} liquidación(es) hasta 2020 marcadas como pagadas en el sistema anterior (saldo 0, sin egreso).</span>`;
                }
                // Recibos: estado del sistema anterior (Anulado → Anulado, Cerrado → Emitido).
                if (ent === 'recibos' && (d.anulados > 0 || d.cerrados > 0)) {
                    html += `<br><span class="text-info small">ℹ Estado del sistema anterior: ${fmt(d.anulados)} anulado(s) y ${fmt(d.cerrados)} cerrado(s) (quedan como Emitido).</span>`;
                }
                if (d.recibos_cerrados > 0) {
                    html += `<br><span class="text-success small">🔒 ${fmt(d.recibos_cerrados)} recibo(s) con cobro pasaron de Borrador a Emitido (ya no se editan).</span>`;
                }
                if (d.recibos_sin_migrar > 0) {
                    html += `<br><span class="text-warning small">ℹ ${fmt(d.recibos_sin_migrar)} pago(s) de recibos sin cruzar: su recibo aún no está migrado. Migre <b>Recibos de venta</b> y vuelva a ejecutar <b>Cobros</b>.</span>`;
                }
                // Vehículos: los creados por una migración anterior se re-sincronizan con los datos más
                // recientes de su placa y pierden los valores de relleno (chasis 123456789, año 2022, "Privado").
                if (d.actualizados > 0 && ent === 'vehiculos') {
                    html += `<br><span class="text-success small">🛠 ${fmt(d.actualizados)} vehículo(s) ya migrado(s) se actualizaron (datos más recientes, sin valores de relleno).</span>`;
                }
                if (d.cobros_reenlazados > 0) {
                    html += `<br><span class="text-success small">🔗 ${fmt(d.cobros_reenlazados)} cobro(s) ya migrado(s) se enlazaron a su factura o recibo (dejan de aparecer pendientes).</span>`;
                }
                if (d.revividos > 0) {
                    html += `<br><span class="text-success small">♻ ${fmt(d.revividos)} estaban eliminado(s) y se restauraron (volvieron a mostrarse).</span>`;
                }
                // Clientes: vendedor asignado traído del sistema anterior (incluye los completados
                // en clientes que ya estaban migrados de una corrida anterior).
                if (d.vendedores_asignados > 0) {
                    html += `<br><span class="text-success small">👤 ${fmt(d.vendedores_asignados)} cliente(s) con su vendedor asignado.</span>`;
                }
                // Facturación de consignaciones / retornos: reparación del enlace de cada línea con la
                // línea de su consignación (migraciones previas casaban solo por producto, así que las
                // líneas del mismo producto con distinto lote/NUP colgaban todas de la misma).
                if (d.reenlazados > 0) {
                    html += `<br><span class="text-success small">🔗 ${fmt(d.reenlazados)} línea(s) reenlazada(s) a su línea de consignación (por lote y NUP).</span>`;
                }
                // Marcas: el viejo guarda la marca del producto en una tabla aparte; al migrarla se
                // escribe en el producto (también en los productos migrados en corridas anteriores).
                // Suscripciones (facturas/recibos programados): detalle de lo que no se migró.
                if ((ent === 'suscripciones_fact' || ent === 'suscripciones_rec') && (d.omitidos_sin_productos > 0 || d.omitidos_antiguos > 0 || d.lineas_una_vez > 0)) {
                    html += `<br><span class="text-info small">ℹ No migrados: ${fmt(d.omitidos_sin_productos || 0)} sin productos y ${fmt(d.omitidos_antiguos || 0)} sin documentos del cliente desde 2025${d.lineas_una_vez ? ` · ${fmt(d.lineas_una_vez)} línea(s) "una sola vez" omitida(s)` : ''}. Las migradas quedan ACTIVAS con el próximo cobro calculado.</span>`;
                }
                if (d.clientes_con_suscripcion_previa > 0) {
                    const muestra = (d.clientes_con_suscripcion_previa_muestra || []).map(x => String(x).replace(/</g, '&lt;')).join(', ');
                    html += `<br><span class="text-warning small">⚠ ${fmt(d.clientes_con_suscripcion_previa)} suscripción(es) migrada(s) de clientes que YA tenían una suscripción creada en este sistema: revise que no se facture dos veces${muestra ? ': ' + muestra : ''}${d.clientes_con_suscripcion_previa > (d.clientes_con_suscripcion_previa_muestra || []).length ? '…' : ''}.</span>`;
                }
                // Productos: categoría del sistema anterior (grupo_familiar_producto).
                if (d.productos_categorizados > 0 || d.categorias_creadas > 0) {
                    html += `<br><span class="text-success small">🗂 ${fmt(d.productos_categorizados || 0)} producto(s) quedaron con su categoría${d.categorias_creadas ? ` (${fmt(d.categorias_creadas)} categoría(s) creada(s))` : ''}.</span>`;
                }
                if (d.productos_marcados > 0) {
                    html += `<br><span class="text-success small">🏷 ${fmt(d.productos_marcados)} producto(s) quedaron con su marca.</span>`;
                }
                // Pagos (egresos) de liquidaciones de compra: se enlazan a la liquidación por su número.
                if (d.pagos_liquidacion > 0) {
                    html += `<br><span class="text-success small">🔗 ${fmt(d.pagos_liquidacion)} pago(s) enlazado(s) a su liquidación de compra.</span>`;
                }
                if (d.pagos_liquidacion_sin_doc > 0) {
                    html += `<br><span class="text-warning small">ℹ ${fmt(d.pagos_liquidacion_sin_doc)} pago(s) de liquidación sin enlazar: no se encontró la liquidación por su número (¿aún no se migran las Liquidaciones de compra?). Se enlazan solos al migrarlas.</span>`;
                }
                if (d.pagos_enlazados > 0) {
                    html += `<br><span class="text-success small">🔗 ${fmt(d.pagos_enlazados)} pago(s) ya migrado(s) se enlazaron a su liquidación.</span>`;
                }
                // Cambios de productos (y Facturación de consignación, que los re-enlaza): lo que el
                // sistema anterior guardaba y la migración no traía. También completa los ya migrados.
                if (d.facturas_enlazadas > 0) {
                    html += `<br><span class="text-success small">🔗 ${fmt(d.facturas_enlazadas)} producto(s) devuelto(s) enlazado(s) a su factura de venta.</span>`;
                }
                if (d.registros_enlazados > 0) {
                    html += `<br><span class="text-success small">🔗 ${fmt(d.registros_enlazados)} producto(s) entregado(s) enlazado(s) a su registro en Facturación de consignaciones.</span>`;
                }
                if (d.nup_completados > 0) {
                    // nup_reconsignacion está dentro de nup_completados: lo devuelto cuya unidad se dedujo porque volvió a consignarse.
                    const deducidos = d.nup_reconsignacion > 0
                        ? ` (${fmt(d.nup_reconsignacion)} de lo devuelto, deducidos porque esa unidad volvió a consignarse después del cambio)`
                        : '';
                    html += `<br><span class="text-success small">🔢 ${fmt(d.nup_completados)} NUP completado(s) en cambios de productos${deducidos}.</span>`;
                }
                if (d.sin_factura > 0) {
                    const muestra = (d.sin_factura_muestra && d.sin_factura_muestra.length)
                        ? ': ' + d.sin_factura_muestra.map(x => String(x).replace(/</g, '&lt;')).join('; ') + (d.sin_factura > d.sin_factura_muestra.length ? '…' : '')
                        : '';
                    html += `<br><span class="text-warning small">ℹ ${fmt(d.sin_factura)} cambio(s) de productos siguen sin factura${muestra}. Si falta migrar las Facturas de venta, vuelva a ejecutar Cambios de productos después.</span>`;
                }
                // Roles de pago (mensual): los ya migrados con el Sueldo sin la marca "aporta IESS" se
                // corrigen al volver a correr la entidad (base del décimo tercero y de las provisiones).
                if (d.sueldo_iess_corregido > 0) {
                    html += `<br><span class="text-success small">✔ ${fmt(d.sueldo_iess_corregido)} sueldo(s) de roles ya migrados quedaron como "aporta IESS" (cuentan para el décimo tercero con base «Solo lo que aporta IESS» y para las provisiones).</span>`;
                }
                // Alumnos: resumen de lo que trajo cada alumno y lo que hay que revisar a mano.
                if (ent === 'alumnos' && d.migrados > 0) {
                    html += `<br><span class="text-muted small">${fmt(d.servicios || 0)} servicio(s) a facturar, ${fmt(d.horarios || 0)} horario(s) y ${fmt(d.periodos || 0)} matrícula(s) vigente(s).</span>`;
                }
                if (d.sin_cliente > 0) {
                    const muestra = (d.sin_cliente_muestra && d.sin_cliente_muestra.length)
                        ? ': ' + d.sin_cliente_muestra.map(x => String(x).replace(/</g, '&lt;')).join('; ') + (d.sin_cliente > d.sin_cliente_muestra.length ? '…' : '')
                        : '';
                    html += `<br><span class="text-warning small">ℹ ${fmt(d.sin_cliente)} alumno(s) sin representante migrado quedaron con Consumidor Final${muestra}. Si falta migrar Clientes, hágalo y asigne el cliente en la ficha del alumno (pestaña Facturación).</span>`;
                }
                if (d.servicios_sin_producto > 0) {
                    html += `<br><span class="text-warning small">ℹ ${fmt(d.servicios_sin_producto)} servicio(s) de alumnos no se enlazaron porque su producto no está migrado. Migre Productos antes que Alumnos.</span>`;
                }
                if (d.horarios_texto > 0) {
                    html += `<br><span class="text-warning small">ℹ ${fmt(d.horarios_texto)} horario(s) no tenían horas reconocibles: el texto quedó en las observaciones del alumno.</span>`;
                }
                if (d.sin_campus > 0 || d.sin_nivel > 0) {
                    const muestra = (d.sin_campus_nivel_muestra && d.sin_campus_nivel_muestra.length)
                        ? ': ' + d.sin_campus_nivel_muestra.map(x => String(x).replace(/</g, '&lt;')).join('; ') + '…'
                        : '';
                    html += `<br><span class="text-warning small">ℹ ${fmt(d.sin_campus || 0)} alumno(s) sin campus y ${fmt(d.sin_nivel || 0)} sin nivel (el sistema anterior apuntaba a uno que ya no existía)${muestra}. Asígnelos en la matrícula del alumno.</span>`;
                }
                if (d.nacimiento_descartado > 0) {
                    html += `<br><span class="text-warning small">ℹ ${fmt(d.nacimiento_descartado)} fecha(s) de nacimiento no se migraron: eran iguales o posteriores a la fecha de ingreso (la precargaba el sistema anterior). Complételas en la ficha del alumno.</span>`;
                }
                if (d.serie_omitida > 0) {
                    // El sistema anterior numera estos documentos POR ESTABLECIMIENTO: el mismo número
                    // puede existir dos veces y solo uno puede ocupar la serie de destino.
                    const ej = d.serie_omitida_muestra ? ` (ej. ${String(d.serie_omitida_muestra).replace(/</g, '&lt;')})` : '';
                    html += `<br><span class="text-warning small">ℹ ${fmt(d.serie_omitida)} quedaron sin serie${ej}: ese número ya está usado en el punto de emisión de destino. Revíselos manualmente.</span>`;
                }
                logMig(ent, html);
            } catch (e) {
                // Si se canceló, el fetch se aborta (AbortError): no es un error real de migración.
                if (cancelado || e.name === 'AbortError') { logMig(ent, '<span class="text-warning">cancelado</span>'); }
                else { logMig(ent, '<span class="text-danger">' + e.message + '</span>'); }
            }
              finally { clearInterval(sondeo); if (!cancelado) { hecho++; if (curTotal) curDone = curTotal; } recalcRestante(); pintarSwal(); }
              if (cancelado) break;
              }

              clearInterval(timer);
              btn.disabled = false; btn.innerHTML = '<i class="bi bi-database-down me-1"></i> Migrar seleccionados';
              const resumen = `<div class="text-muted small mt-2">migrados ${fmt(totals.migrados)} · vinculados ${fmt(totals.vinculados)} · ya estaban ${fmt(totals.ya)} · omitidos ${fmt(totals.omitidos)} · errores ${fmt(totals.errores)}</div>`;
              if (cancelado) {
                  Swal.fire({
                      icon: 'info', title: 'Migración cancelada',
                      html: `Se detuvo el envío de más pasos. El paso en curso puede terminar en el servidor.<br>
                             <span class="text-muted small">Lo ya procesado quedó guardado. Es idempotente: al volver a migrar continúa donde quedó.</span>${resumen}`,
                      confirmButtonColor: '#198754'
                  });
              } else {
                  Swal.fire({
                      icon: totals.errores ? 'warning' : 'success',
                      title: 'Migración finalizada',
                      html: `<div class="text-start small" style="max-width:280px;margin:0 auto;">
                              <div><b>${fmt(totals.migrados)}</b> migrados</div>
                              <div><b>${fmt(totals.vinculados)}</b> vinculados (ya existían)</div>
                              <div><b>${fmt(totals.ya)}</b> ya estaban</div>
                              <div><b class="${totals.omitidos ? 'text-warning' : ''}">${fmt(totals.omitidos)}</b> omitidos</div>
                              <div><b class="${totals.errores ? 'text-danger' : ''}">${fmt(totals.errores)}</b> errores</div>
                             </div>`,
                      confirmButtonColor: '#198754'
                  });
              }
            }
        });
    });

    // Verificar/actualizar facturas anuladas
    $('btnVerificarAnuladas').addEventListener('click', async () => {
        const idEmpresa = $('selEmpresa').value;
        if (!idEmpresa) { alert('Seleccione una empresa.'); return; }
        const btn = $('btnVerificarAnuladas');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Verificando...';
        $('zonaAnuladas').innerHTML = '';
        try {
            const body = new URLSearchParams();
            body.append('id_empresa', idEmpresa);
            const res = await fetch(base + '/config/migrarMysql?action=verificar-anuladas', { method: 'POST', body }).then(r => r.json());
            if (!res.ok) throw new Error(res.mensaje || 'Error');
            const d = res.data;
            $('zonaAnuladas').innerHTML =
                `Anuladas en base anterior: <b>${fmt(d.anuladas_en_viejo)}</b> · `
                + `Anuladas ahora en el nuevo: <b class="text-success">${fmt(d.anuladas_ahora)}</b> · Ya estaban anuladas: <b>${fmt(d.ya_anuladas)}</b> · `
                + `No están en el nuevo: <b class="text-warning">${fmt(d.no_estan_en_nuevo)}</b>`
                + (d.errores ? ` · Errores: <b class="text-danger">${fmt(d.errores)}</b>` : '');
        } catch (e) {
            $('zonaAnuladas').innerHTML = '<span class="text-danger">' + e.message + '</span>';
        } finally {
            btn.disabled = false; btn.innerHTML = '<i class="bi bi-check2-square me-1"></i> Verificar / actualizar facturas anuladas';
        }
    });

    function logMig(ent, html) {
        const id = 'mig_' + ent;
        const label = (document.querySelector('#ent_' + ent)?.nextElementSibling?.textContent) || ent;
        let el = document.getElementById(id);
        if (!el) { el = document.createElement('div'); el.id = id; el.className = 'mb-1'; $('zonaMigrarResultado').appendChild(el); }
        el.innerHTML = '<b>' + label + ':</b> ' + html;
    }

    // ── Eliminar migrados (para re-migrar y corregir) ──
    // Catálogos vedados: se auto-corrigen al re-migrar (reconciliación), no se borran.
    const NO_ELIMINABLES = ['plan_cuentas', 'clientes', 'productos', 'marcas', 'proveedores', 'vendedores', 'bodegas'];

    $('btnEliminar').addEventListener('click', async () => {
        const idEmpresa = $('selEmpresa').value;
        if (!idEmpresa) { alert('Seleccione una empresa.'); return; }
        const seleccion = entsSeleccionadas();
        const entidades = seleccion.filter(e => !NO_ELIMINABLES.includes(e));
        if (!entidades.length) {
            await Swal.fire({ icon: 'info', title: 'Nada que eliminar',
                html: 'Marque al menos una entidad de <b>documento, contabilidad o inventario</b>.<br><span class="text-muted small">Los catálogos (clientes, productos, proveedores, vendedores, bodegas, plan de cuentas) no se eliminan: se auto-corrigen al re-migrar.</span>' });
            return;
        }

        const desde = $('fDesde').value, hasta = $('fHasta').value;
        const rangoTxt = (desde || hasta)
            ? `<span class="text-primary">rango ${desde || '…'} a ${hasta || '…'}</span> (por fecha del documento)`
            : `<span class="text-danger">TODO el histórico migrado</span> (sin filtro de fechas)`;

        // Preview: cuántos se borrarían por entidad (respeta Desde/Hasta)
        let data;
        try {
            const b = new URLSearchParams();
            b.append('id_empresa', idEmpresa);
            entidades.forEach(v => b.append('entidades[]', v));
            if (desde) b.append('desde', desde);
            if (hasta) b.append('hasta', hasta);
            const pr = await fetch(base + '/config/migrarMysql?action=eliminar-preview', { method: 'POST', body: b }).then(r => r.json());
            if (!pr.ok) throw new Error(pr.mensaje || 'Error');
            data = pr.data;
        } catch (e) { await Swal.fire({ icon: 'error', title: 'Error', text: e.message }); return; }

        const filas = entidades.map(e => {
            const d = data[e];
            if (!d) return '';
            const vin = d.vinculados ? ` <span class="text-muted">(+${fmt(d.vinculados)} vinculados intactos)</span>` : '';
            return `<tr><td class="text-start">${d.label}</td><td class="text-end fw-bold ${d.insertados ? 'text-danger' : 'text-muted'}">${fmt(d.insertados)}</td><td>${vin}</td></tr>`;
        }).join('');
        const totalIns = entidades.reduce((a, e) => a + (data[e]?.insertados || 0), 0);
        if (!totalIns) {
            await Swal.fire({ icon: 'info', title: 'No hay registros migrados', text: 'Las entidades seleccionadas no tienen registros insertados por la migración.' });
            return;
        }

        const conf = await Swal.fire({
            title: '¿Eliminar los registros migrados?',
            html: `<div class="small text-start">Alcance: ${rangoTxt}.<br>Se borrarán <b class="text-danger">${fmt(totalIns)}</b> registro(s) insertados por la migración:
                   <table class="table table-sm mt-2 mb-2"><tbody>${filas}</tbody></table>
                   <div class="text-muted">Solo se borra lo que la migración insertó. Los registros nativos y los ya existentes (vinculados) <b>no se tocan</b>. Escriba <b>ELIMINAR</b> para confirmar.</div></div>`,
            input: 'text', inputPlaceholder: 'ELIMINAR',
            icon: 'warning', showCancelButton: true, confirmButtonText: 'Sí, eliminar',
            cancelButtonText: 'Cancelar', confirmButtonColor: '#dc3545',
            preConfirm: (v) => { if ((v || '').trim().toUpperCase() !== 'ELIMINAR') { Swal.showValidationMessage('Escriba ELIMINAR para confirmar.'); return false; } return true; }
        });
        if (!conf.isConfirmed) return;

        const btn = $('btnEliminar');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Eliminando...';
        $('zonaMigrarResultado').innerHTML = '';
        const totals = { cabeceras: 0, hijos: 0, mapa: 0, errores: 0 };

        Swal.fire({
            title: 'Eliminando registros migrados…',
            html: '<div id="delSwalBody"></div>',
            allowOutsideClick: false, allowEscapeKey: false, showConfirmButton: false,
            didOpen: async () => {
                const body = document.getElementById('delSwalBody');
                for (let i = 0; i < entidades.length; i++) {
                    const ent = entidades[i];
                    if (body) body.innerHTML = `<div class="mb-2">Eliminando: <b>${(data[ent]?.label) || ent}</b> (${i + 1}/${entidades.length})</div>
                        <div class="progress" style="height:18px;"><div class="progress-bar bg-danger" style="width:${Math.round(((i) / entidades.length) * 100)}%"></div></div>`;
                    logMig(ent, '<span class="text-muted">eliminando…</span>');
                    try {
                        const b = new URLSearchParams();
                        b.append('id_empresa', idEmpresa);
                        b.append('entidad', ent);
                        if (desde) b.append('desde', desde);
                        if (hasta) b.append('hasta', hasta);
                        const res = await fetch(base + '/config/migrarMysql?action=eliminar', { method: 'POST', body: b }).then(r => r.json());
                        if (!res.ok) { logMig(ent, '<span class="text-danger">' + res.mensaje + '</span>'); totals.errores++; continue; }
                        const d = res.data;
                        totals.cabeceras += d.cabeceras || 0; totals.hijos += d.hijos || 0; totals.mapa += d.mapa || 0;
                        let html = `<span class="text-danger fw-bold">${fmt(d.cabeceras)} eliminado(s)</span> · ${fmt(d.hijos)} línea(s) · mapa ${fmt(d.mapa)}`;
                        if (d.vinculados_intactos) html += ` · <span class="text-muted">${fmt(d.vinculados_intactos)} vinculados intactos</span>`;
                        if (d.aviso) html += `<br><span class="text-warning small">⚠ ${d.aviso}</span>`;
                        logMig(ent, html);
                    } catch (e) { logMig(ent, '<span class="text-danger">' + e.message + '</span>'); totals.errores++; }
                }
                btn.disabled = false; btn.innerHTML = '<i class="bi bi-trash3 me-1"></i> Eliminar migrados';
                await Swal.fire({
                    icon: totals.errores ? 'warning' : 'success',
                    title: 'Eliminación finalizada',
                    html: `<div class="text-start small" style="max-width:280px;margin:0 auto;">
                            <div><b>${fmt(totals.cabeceras)}</b> registros eliminados</div>
                            <div><b>${fmt(totals.hijos)}</b> líneas hijas</div>
                            <div><b>${fmt(totals.mapa)}</b> filas de mapa limpiadas</div>
                            <div><b class="${totals.errores ? 'text-danger' : ''}">${fmt(totals.errores)}</b> errores</div>
                           </div><div class="text-muted small mt-2">Ya puede volver a migrar las entidades corregidas.</div>`,
                    confirmButtonColor: '#198754'
                });
            }
        });
    });

    // ── Paso 3: configuración contable (revisión previa + aplicar lo elegido) ──
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    $('btnCfgPrev').addEventListener('click', async () => {
        const idEmpresa = $('selEmpresa').value;
        if (!idEmpresa) { $('cfgResumen').innerHTML = '<span class="text-danger">Seleccione una empresa.</span>'; return; }

        $('cfgResumen').innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Revisando…';
        $('cfgTabla').innerHTML = ''; $('cfgAcciones').classList.add('d-none');
        try {
            const body = new FormData(); body.append('id_empresa', idEmpresa);
            const res = await fetch(base + '/config/migrarMysql?action=config-preview', { method: 'POST', body }).then(r => r.json());
            if (!res.ok) { $('cfgResumen').innerHTML = '<span class="text-danger">' + esc(res.mensaje) + '</span>'; return; }

            const r = res.resumen;
            $('cfgResumen').innerHTML =
                `<b>${fmt(r.total)}</b> reglas generales encontradas · ` +
                `<b class="text-success">${fmt(r.listas)}</b> listas para aplicar · ` +
                `<b class="${r.sin_slot ? 'text-warning' : ''}">${fmt(r.sin_slot)}</b> sin equivalente · ` +
                `<b class="${r.sin_cuenta ? 'text-danger' : ''}">${fmt(r.sin_cuenta)}</b> sin cuenta · ` +
                (r.incompatible ? `<b class="text-danger">${fmt(r.incompatible)}</b> con cuenta incompatible · ` : '') +
                `<b>${fmt(r.ya)}</b> ya configuradas`;

            // Nada marcable: casi siempre es que falta migrar el plan de cuentas (Paso 1).
            if (!r.listas && !r.ya) {
                $('cfgResumen').innerHTML +=
                    '<div class="alert alert-warning py-2 px-3 mt-2 mb-0 small">' +
                    '<i class="bi bi-exclamation-triangle me-1"></i>' +
                    (r.sin_cuenta
                        ? 'Ninguna regla se puede aplicar porque las cuentas de destino <b>no existen todavía</b> en el plan de esta empresa. ' +
                          'Migre primero <b>Plan de cuentas</b> en el Paso 1 y vuelva a revisar.'
                        : 'Ninguna de las reglas del sistema anterior tiene equivalente en el sistema nuevo.') +
                    '</div>';
            } else if (r.sin_cuenta) {
                $('cfgResumen').innerHTML +=
                    '<div class="form-text mt-1"><i class="bi bi-info-circle me-1"></i>Las filas <b>sin cuenta</b> no se pueden marcar: ' +
                    'esa cuenta no existe en el plan de la empresa. Migre <b>Plan de cuentas</b> (Paso 1) y vuelva a revisar.</div>';
            }

            if (!res.filas.length) { $('cfgTabla').innerHTML = '<div class="text-muted small">Sin configuración general en el sistema anterior.</div>'; return; }

            const badge = {
                lista:          '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Lista</span>',
                ya_configurada: '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">Ya configurada</span>',
                sin_slot:       '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Sin equivalente</span>',
                sin_cuenta:     '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Sin cuenta</span>',
                incompatible:   '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Cuenta incompatible</span>'
            };

            let filas = '';
            res.filas.forEach((f, i) => {
                const aplicable = (f.estado === 'lista' || f.estado === 'ya_configurada');
                const chk = aplicable
                    ? `<input type="checkbox" class="form-check-input chk-cfg" data-i="${i}" ${f.estado === 'lista' ? 'checked' : ''}>`
                    : '<span class="text-muted">—</span>';
                filas +=
                    `<tr class="${aplicable ? '' : 'table-light text-muted'}">
                        <td class="text-center">${chk}</td>
                        <td class="small">${esc(f.tipo_viejo)}</td>
                        <td class="small">${esc(f.concepto_viejo)}</td>
                        <td class="small">${esc(f.cuenta_vieja)}</td>
                        <td class="small">${f.slot_nuevo ? esc(f.slot_nuevo) : '<i>(sin equivalente)</i>'}</td>
                        <td class="small">${f.cuenta_nueva
                            ? (f.estado === 'incompatible'
                                ? `${esc(f.cuenta_nueva)}<br><span class="text-danger">este concepto admite cuentas de tipo <b>${esc((f.tipo_cuenta || '').replace(/,/g, ', '))}</b></span>`
                                : esc(f.cuenta_nueva))
                            : (f.estado === 'sin_cuenta'
                                ? `<span class="text-danger">falta <b>${esc(f.cod_casa)}</b> en el plan</span>`
                                : '—')}</td>
                        <td class="text-center">${badge[f.estado] || ''}</td>
                     </tr>`;
            });

            $('cfgTabla').innerHTML =
                `<table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light" style="position:sticky;top:0;z-index:1">
                        <tr>
                            <th style="width:34px" class="text-center"><input type="checkbox" class="form-check-input" id="chkCfgTodos" checked></th>
                            <th>Tipo (anterior)</th><th>Concepto (anterior)</th><th>Cuenta anterior</th>
                            <th>Configuración destino</th><th>Cuenta destino</th><th class="text-center">Estado</th>
                        </tr>
                    </thead>
                    <tbody>${filas}</tbody>
                 </table>`;

            window.__cfgFilas = res.filas;
            $('cfgAcciones').classList.remove('d-none');
            $('chkCfgTodos').addEventListener('change', (e) => {
                document.querySelectorAll('.chk-cfg').forEach(c => c.checked = e.target.checked);
            });
        } catch (e) {
            $('cfgResumen').innerHTML = '<span class="text-danger">Error al revisar la configuración.</span>';
        }
    });

    $('btnCfgAplicar').addEventListener('click', async () => {
        const idEmpresa = $('selEmpresa').value;
        const marcadas = Array.from(document.querySelectorAll('.chk-cfg:checked'))
            .map(c => window.__cfgFilas[Number(c.dataset.i)])
            .filter(f => f && f.id_asiento_tipo && f.id_cuenta)
            .map(f => ({ id_asiento_tipo: f.id_asiento_tipo, id_cuenta: f.id_cuenta }));

        if (!marcadas.length) { $('cfgAplicarMsg').innerHTML = '<span class="text-warning">No hay reglas seleccionadas.</span>'; return; }
        if (!confirm(`¿Aplicar ${marcadas.length} regla(s) a la configuración contable de esta empresa?`)) return;

        $('cfgAplicarMsg').innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Aplicando…';
        try {
            const body = new FormData();
            body.append('id_empresa', idEmpresa);
            body.append('seleccion', JSON.stringify(marcadas));
            const res = await fetch(base + '/config/migrarMysql?action=config-aplicar', { method: 'POST', body }).then(r => r.json());
            if (!res.ok) { $('cfgAplicarMsg').innerHTML = '<span class="text-danger">' + esc(res.mensaje) + '</span>'; return; }
            const d = res.data;
            $('cfgAplicarMsg').innerHTML =
                `<span class="text-success"><b>${fmt(d.aplicadas)}</b> creadas · <b>${fmt(d.actualizadas)}</b> actualizadas` +
                (d.errores ? ` · <b class="text-danger">${fmt(d.errores)}</b> con error` : '') + '</span>';
            $('btnCfgPrev').click(); // refrescar: ahora saldrán como "Ya configurada"
        } catch (e) {
            $('cfgAplicarMsg').innerHTML = '<span class="text-danger">Error al aplicar.</span>';
        }
    });

    // ── Paso 3b: configuración contable POR ENTIDAD (revisión previa + aplicar) ──
    $('btnCfg3Prev').addEventListener('click', async () => {
        const idEmpresa = $('selEmpresa').value;
        if (!idEmpresa) { $('cfg3Resumen').innerHTML = '<span class="text-danger">Seleccione una empresa.</span>'; return; }

        $('cfg3Resumen').innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Revisando…';
        $('cfg3Tabla').innerHTML = ''; $('cfg3Acciones').classList.add('d-none');
        try {
            const body = new FormData(); body.append('id_empresa', idEmpresa);
            const res = await fetch(base + '/config/migrarMysql?action=config-preview-fase3', { method: 'POST', body }).then(r => r.json());
            if (!res.ok) { $('cfg3Resumen').innerHTML = '<span class="text-danger">' + esc(res.mensaje) + '</span>'; return; }

            const r = res.resumen;
            $('cfg3Resumen').innerHTML =
                `<b>${fmt(r.total)}</b> reglas por entidad · ` +
                `<b class="text-success">${fmt(r.listas)}</b> listas · ` +
                `<b class="${r.sin_referencia ? 'text-warning' : ''}">${fmt(r.sin_referencia)}</b> sin destino en el nuevo · ` +
                `<b class="${r.sin_cuenta ? 'text-danger' : ''}">${fmt(r.sin_cuenta)}</b> sin cuenta · ` +
                `<b>${fmt(r.ya)}</b> ya configuradas` +
                (r.omitidas ? ` · <b class="text-muted">${fmt(r.omitidas)}</b> omitidas (duplicadas)` : '');

            if (r.sin_referencia) {
                $('cfg3Resumen').innerHTML +=
                    '<div class="form-text mt-1"><i class="bi bi-info-circle me-1"></i>Las filas <b>sin destino</b> no casaron con el proveedor/forma/concepto/retención en el sistema nuevo ' +
                    '(migre esas entidades primero, o el nombre no coincide) → revisión manual.</div>';
            }

            if (!res.filas.length) { $('cfg3Tabla').innerHTML = '<div class="text-muted small">Sin configuración por entidad en el sistema anterior.</div>'; return; }

            const badge = {
                lista:          '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25">Lista</span>',
                ya_configurada: '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25">Ya configurada</span>',
                sin_referencia: '<span class="badge bg-warning bg-opacity-10 text-warning border border-warning border-opacity-25">Sin destino</span>',
                sin_cuenta:     '<span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25">Sin cuenta</span>',
                omitida:        '<span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25">Omitida</span>'
            };

            let filas = '';
            res.filas.forEach((f, i) => {
                const aplicable = (f.estado === 'lista' || f.estado === 'ya_configurada') && f.aplicar;
                const chk = aplicable
                    ? `<input type="checkbox" class="form-check-input chk-cfg3" data-i="${i}" ${f.estado === 'lista' ? 'checked' : ''}>`
                    : '<span class="text-muted">—</span>';
                filas +=
                    `<tr class="${aplicable ? '' : 'table-light text-muted'}">
                        <td class="text-center">${chk}</td>
                        <td class="small">${esc(f.grupo)}</td>
                        <td class="small">${esc(f.concepto_viejo)}</td>
                        <td class="small">${esc(f.referencia)}</td>
                        <td class="small">${esc(f.cuenta_vieja)}</td>
                        <td class="small">${f.destino ? esc(f.destino) : '<i>(sin destino en el nuevo)</i>'}</td>
                        <td class="small">${f.cuenta_nueva
                            ? esc(f.cuenta_nueva)
                            : (f.estado === 'sin_cuenta' ? `<span class="text-danger">falta <b>${esc(f.cod_casa)}</b> en el plan</span>` : '—')}</td>
                        <td class="text-center">${badge[f.estado] || ''}</td>
                     </tr>`;
            });

            $('cfg3Tabla').innerHTML =
                `<table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light" style="position:sticky;top:0;z-index:1">
                        <tr>
                            <th style="width:34px" class="text-center"><input type="checkbox" class="form-check-input" id="chkCfg3Todos" checked></th>
                            <th>Grupo</th><th>Concepto (anterior)</th><th>Referencia</th><th>Cuenta anterior</th>
                            <th>Destino (nuevo)</th><th>Cuenta destino</th><th class="text-center">Estado</th>
                        </tr>
                    </thead>
                    <tbody>${filas}</tbody>
                 </table>`;

            window.__cfg3Filas = res.filas;
            $('cfg3Acciones').classList.remove('d-none');
            $('chkCfg3Todos').addEventListener('change', (e) => {
                document.querySelectorAll('.chk-cfg3').forEach(c => c.checked = e.target.checked);
            });
        } catch (e) {
            $('cfg3Resumen').innerHTML = '<span class="text-danger">Error al revisar la configuración por entidad.</span>';
        }
    });

    $('btnCfg3Aplicar').addEventListener('click', async () => {
        const idEmpresa = $('selEmpresa').value;
        const marcadas = Array.from(document.querySelectorAll('.chk-cfg3:checked'))
            .map(c => window.__cfg3Filas[Number(c.dataset.i)])
            .filter(f => f && f.aplicar)
            .map(f => f.aplicar);

        if (!marcadas.length) { $('cfg3AplicarMsg').innerHTML = '<span class="text-warning">No hay reglas seleccionadas.</span>'; return; }
        if (!confirm(`¿Aplicar ${marcadas.length} regla(s) por entidad a la configuración contable de esta empresa?`)) return;

        $('cfg3AplicarMsg').innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Aplicando…';
        try {
            const body = new FormData();
            body.append('id_empresa', idEmpresa);
            body.append('seleccion', JSON.stringify(marcadas));
            const res = await fetch(base + '/config/migrarMysql?action=config-aplicar-fase3', { method: 'POST', body }).then(r => r.json());
            if (!res.ok) { $('cfg3AplicarMsg').innerHTML = '<span class="text-danger">' + esc(res.mensaje) + '</span>'; return; }
            const d = res.data;
            $('cfg3AplicarMsg').innerHTML =
                `<span class="text-success"><b>${fmt(d.aplicadas)}</b> creadas · <b>${fmt(d.actualizadas)}</b> actualizadas` +
                (d.errores ? ` · <b class="text-danger">${fmt(d.errores)}</b> con error` : '') + '</span>';
            $('btnCfg3Prev').click();
        } catch (e) {
            $('cfg3AplicarMsg').innerHTML = '<span class="text-danger">Error al aplicar.</span>';
        }
    });

    // ── ② Migrar usuarios del sistema anterior (por empresa) ──
    let usrData = [];

    function usrRender() {
        const q = ($('usrFiltro').value || '').trim().toLowerCase();
        const tb = $('usrTbody');
        tb.innerHTML = '';
        let visibles = 0;
        usrData.forEach((u, i) => {
            const hay = (u.nombre + ' ' + u.mail + ' ' + (u.cedula || '')).toLowerCase();
            if (q !== '' && hay.indexOf(q) === -1) return;
            visibles++;
            const tr = document.createElement('tr');
            tr.innerHTML =
                '<td><input type="checkbox" class="usr-chk" data-i="' + i + '"></td>' +
                '<td class="fw-semibold">' + esc(u.nombre || '(sin nombre)') + '</td>' +
                '<td class="small">' + esc(u.mail) + '</td>' +
                '<td class="text-center small">' + esc(u.cedula || '—') + '</td>' +
                '<td class="small">' + esc(u.telefono || '—') + '</td>';
            tb.appendChild(tr);
        });
        $('usrContador').textContent = visibles + ' de ' + usrData.length + ' usuarios por migrar';
        usrSync();
    }

    function usrSync() {
        const marcadas = document.querySelectorAll('.usr-chk:checked').length;
        $('btnMigrarUsuarios').disabled = marcadas === 0;
        $('btnMigrarUsuarios').innerHTML = marcadas > 0
            ? '<i class="bi bi-download me-1"></i> Migrar ' + marcadas + ' seleccionado(s)'
            : '<i class="bi bi-download me-1"></i> Migrar seleccionados';
    }

    // Buscador (typeahead) de empresa destino.
    (function () {
        const ddU = $('ddUsrEmpresas'), buscarU = $('usrEmpresaBuscar');
        const itemsU = Array.from(document.querySelectorAll('.dd-usr-emp'));
        function usrReset() { // al cambiar/limpiar la empresa se descarta el listado previo
            $('btnListarUsuarios').disabled = !$('usrEmpresa').value;
            usrData = []; usrRender(); $('usuariosMigrarBox').style.display = 'none'; $('usrResultado').innerHTML = '';
        }
        function filtrarU() {
            const q = buscarU.value.trim().toLowerCase();
            let vis = 0;
            itemsU.forEach(it => { const ok = q === '' || it.dataset.search.indexOf(q) !== -1; it.style.display = ok ? '' : 'none'; if (ok) vis++; });
            ddU.style.display = vis ? 'block' : 'none';
        }
        buscarU.addEventListener('focus', filtrarU);
        buscarU.addEventListener('input', () => { $('usrEmpresa').value = ''; usrReset(); filtrarU(); });
        itemsU.forEach(it => it.addEventListener('click', () => {
            $('usrEmpresa').value = it.dataset.id;
            buscarU.value = it.dataset.label;
            ddU.style.display = 'none';
            usrReset();
        }));
        document.addEventListener('click', (e) => { if (!ddU.contains(e.target) && e.target !== buscarU) ddU.style.display = 'none'; });
    })();

    $('btnListarUsuarios').addEventListener('click', async () => {
        const idEmp = $('usrEmpresa').value;
        if (!idEmp) return;
        const btn = $('btnListarUsuarios');
        const prev = btn.innerHTML;
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Buscando…';
        $('usrResultado').innerHTML = '';
        try {
            const res = await fetch(base + '/config/migrarMysql?action=usuarios-por-migrar&id_empresa=' + encodeURIComponent(idEmp)).then(r => r.json());
            if (!res.ok) { $('usrResultado').innerHTML = '<span class="text-danger">' + esc(res.mensaje) + '</span>'; return; }
            usrData = res.data || [];
            $('usuariosMigrarBox').style.display = usrData.length ? '' : 'none';
            if (!usrData.length) {
                $('usrResultado').innerHTML = '<span class="text-success"><i class="bi bi-check-circle me-1"></i>No hay usuarios activos de esta empresa pendientes por migrar (ya registrados o sin usuarios en el viejo).</span>';
            }
            usrRender();
        } catch (e) {
            $('usrResultado').innerHTML = '<span class="text-danger">Error al consultar el sistema anterior.</span>';
        } finally {
            btn.disabled = !idEmp; btn.innerHTML = prev;
        }
    });

    $('usrFiltro').addEventListener('input', usrRender);
    $('usrTodos').addEventListener('click', (e) => { e.preventDefault(); document.querySelectorAll('.usr-chk').forEach(c => c.checked = true); usrSync(); });
    $('usrNinguno').addEventListener('click', (e) => { e.preventDefault(); document.querySelectorAll('.usr-chk').forEach(c => c.checked = false); $('usrChkAll').checked = false; usrSync(); });
    $('usrChkAll').addEventListener('change', function () { document.querySelectorAll('.usr-chk').forEach(c => c.checked = this.checked); usrSync(); });
    $('usrTbody').addEventListener('change', (e) => { if (e.target.classList.contains('usr-chk')) usrSync(); });

    $('btnMigrarUsuarios').addEventListener('click', async () => {
        const idEmp = $('usrEmpresa').value;
        if (!idEmp) return;
        const empTxt = $('usrEmpresaBuscar').value || 'la empresa seleccionada';
        const mails = Array.from(document.querySelectorAll('.usr-chk:checked')).map(c => usrData[+c.dataset.i].mail);
        if (!mails.length) return;
        if (!confirm('¿Migrar ' + mails.length + ' usuario(s) como nivel 1 y asignarlos a «' + empTxt + '»?\n\nSe crean con enlace de registro (fijan su contraseña al ingresar); no se envía correo.')) return;
        const btn = $('btnMigrarUsuarios');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Migrando…';
        $('usrResultado').innerHTML = '';
        try {
            const body = new FormData();
            body.append('id_empresa', idEmp);
            mails.forEach(m => body.append('mails[]', m));
            const res = await fetch(base + '/config/migrarMysql?action=migrar-usuarios', { method: 'POST', body }).then(r => r.json());
            if (!res.ok) { $('usrResultado').innerHTML = '<span class="text-danger">' + esc(res.mensaje) + '</span>'; return; }
            const d = res.data;
            let html = '<div class="alert alert-success py-2 mb-2"><b>' + fmt(d.migrados) + '</b> usuario(s) migrado(s)' +
                (d.asignaciones ? ' · <b>' + fmt(d.asignaciones) + '</b> asignación(es) a empresas' : '') +
                (d.omitidos ? ' · <b>' + fmt(d.omitidos) + '</b> omitido(s)' : '') + '.</div>';
            const errores = (d.detalle || []).filter(x => !x.ok);
            if (errores.length) {
                html += '<div class="small"><b>Detalle:</b><ul class="mb-0">';
                errores.forEach(x => { html += '<li>' + esc(x.mail) + ': ' + esc(x.msg) + '</li>'; });
                html += '</ul></div>';
            }
            $('usrResultado').innerHTML = html;
            $('btnListarUsuarios').click(); // refrescar: los migrados ya no aparecen
        } catch (e) {
            $('usrResultado').innerHTML = '<span class="text-danger">Error durante la migración.</span>';
        } finally {
            usrSync();
        }
    });

    // ── ① Registrar empresas del sistema anterior ──
    let empData = [];

    function empRender() {
        const q = ($('empFiltro').value || '').trim().toLowerCase();
        const tb = $('empTbody');
        tb.innerHTML = '';
        let visibles = 0;
        empData.forEach((e, i) => {
            const hay = (e.nombre + ' ' + e.razon + ' ' + e.base + ' ' + (e.mail || '')).toLowerCase();
            if (q !== '' && hay.indexOf(q) === -1) return;
            visibles++;
            const correo = e.mail
                ? (e.tiene_mail ? esc(e.mail) : '<span class="text-warning" title="Correo no válido">' + esc(e.mail) + '</span>')
                : '<span class="text-muted">— sin correo —</span>';
            const tr = document.createElement('tr');
            tr.innerHTML =
                '<td><input type="checkbox" class="emp-chk" data-i="' + i + '"></td>' +
                '<td><span class="fw-semibold">' + esc(e.nombre) + '</span>' +
                (e.razon && e.razon !== e.nombre ? '<br><span class="text-muted small">' + esc(e.razon) + '</span>' : '') + '</td>' +
                '<td class="small">' + esc(e.base) + '</td>' +
                '<td class="text-center small">' + esc(e.ests) + (e.n_est > 1 ? ' <span class="badge bg-warning text-dark">' + e.n_est + '</span>' : '') + '</td>' +
                '<td class="small">' + correo + '</td>';
            tb.appendChild(tr);

            // Más de un establecimiento para este RUC base en el sistema viejo: cada
            // uno es, para esta plataforma, un cliente distinto — por defecto cada
            // uno migra como su propia empresa. Acá se puede cambiar ese destino:
            // migrarlo separado, fusionarlo dentro de otro establecimiento de la
            // misma base (sus datos no generan empresa propia), o no migrarlo.
            if (e.n_est > 1 && Array.isArray(e.establecimientos)) {
                const trPick = document.createElement('tr');
                trPick.className = 'table-warning';
                let filas = '';
                e.establecimientos.forEach((est, j) => {
                    const nombreEst = est.nombre_comercial || est.nombre || ('Establecimiento ' + est.codigo);
                    let opciones = '<option value="separado" selected>Cliente separado (empresa propia)</option>';
                    e.establecimientos.forEach((otro, k) => {
                        if (k === j) return;
                        const nombreOtro = otro.nombre_comercial || otro.nombre || ('Establecimiento ' + otro.codigo);
                        opciones += '<option value="fusion:' + esc(otro.ruc) + '">Fusionar con ' + esc(otro.codigo) + ' — ' + esc(nombreOtro) + '</option>';
                    });
                    opciones += '<option value="no_migrar">No migrar</option>';
                    filas +=
                        '<div class="d-flex align-items-center gap-2 mb-1 flex-wrap">' +
                        '<span style="min-width:220px;"><code>' + esc(est.codigo) + '</code> ' + esc(nombreEst) +
                        (est.direccion ? ' <span class="text-muted small">— ' + esc(est.direccion) + '</span>' : '') + '</span>' +
                        '<select class="form-select form-select-sm est-modo" data-i="' + i + '" data-j="' + j + '" style="max-width:280px;">' + opciones + '</select>' +
                        '</div>';
                });
                trPick.innerHTML =
                    '<td></td><td colspan="4" class="py-2">' +
                    '<div class="small text-warning-emphasis mb-2"><i class="bi bi-exclamation-triangle me-1"></i>Este RUC tiene ' + e.n_est + ' establecimientos en el sistema anterior. Para nosotros cada establecimiento es un cliente distinto: por defecto cada uno migra como su propia empresa. Cambie a "Fusionar con…" solo si en realidad son el mismo negocio, o a "No migrar" si no corresponde migrarlo.</div>' +
                    filas +
                    '</td>';
                tb.appendChild(trPick);
            }
        });
        $('empContador').textContent = visibles + ' de ' + empData.length + ' empresas por migrar';
        empSync();
    }

    /**
     * Selección de modo (separado / fusión / no migrar) de cada establecimiento
     * de la fila de empresa i, leída de los <select class="est-modo">. Devuelve
     * {"<ruc>": {"modo": "...", "fusiona_en": "<ruc>"|null}} — vacío si esa
     * empresa tiene un solo establecimiento (nada que elegir).
     */
    function empSeleccionEstablecimientos(i) {
        const e = empData[i];
        const out = {};
        if (!e || e.n_est <= 1 || !Array.isArray(e.establecimientos)) return out;
        document.querySelectorAll('.est-modo[data-i="' + i + '"]').forEach(sel => {
            const j = +sel.dataset.j;
            const est = e.establecimientos[j];
            if (!est) return;
            const val = sel.value;
            if (val === 'separado') {
                out[est.ruc] = { modo: 'separado' };
            } else if (val === 'no_migrar') {
                out[est.ruc] = { modo: 'no_migrar' };
            } else if (val.indexOf('fusion:') === 0) {
                out[est.ruc] = { modo: 'fusion', fusiona_en: val.substring(7) };
            }
        });
        return out;
    }

    function empSync() {
        const marcadas = document.querySelectorAll('.emp-chk:checked').length;
        $('btnMigrarEmpresas').disabled = marcadas === 0;
        if (marcadas > 0) $('btnMigrarEmpresas').innerHTML = '<i class="bi bi-download me-1"></i> Migrar ' + marcadas + ' seleccionada(s)';
        else $('btnMigrarEmpresas').innerHTML = '<i class="bi bi-download me-1"></i> Migrar seleccionadas';
    }

    $('btnListarEmpresas').addEventListener('click', async () => {
        const btn = $('btnListarEmpresas');
        const prev = btn.innerHTML;
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Buscando…';
        $('empResultado').innerHTML = '';
        try {
            const res = await fetch(base + '/config/migrarMysql?action=empresas-por-migrar').then(r => r.json());
            if (!res.ok) { $('empResultado').innerHTML = '<span class="text-danger">' + esc(res.mensaje) + '</span>'; return; }
            empData = res.data || [];
            $('empresasMigrarBox').style.display = empData.length ? '' : 'none';
            if (!empData.length) {
                $('empResultado').innerHTML = '<span class="text-success"><i class="bi bi-check-circle me-1"></i>No hay empresas activas pendientes de migrar: todas ya existen en el sistema nuevo.</span>';
            }
            empRender();
        } catch (e) {
            $('empResultado').innerHTML = '<span class="text-danger">Error al consultar el sistema anterior.</span>';
        } finally {
            btn.disabled = false; btn.innerHTML = prev;
        }
    });

    $('empFiltro').addEventListener('input', empRender);
    $('empTodas').addEventListener('click', (e) => { e.preventDefault(); document.querySelectorAll('.emp-chk').forEach(c => c.checked = true); empSync(); });
    $('empNinguna').addEventListener('click', (e) => { e.preventDefault(); document.querySelectorAll('.emp-chk').forEach(c => c.checked = false); $('empChkAll').checked = false; empSync(); });
    $('empChkAll').addEventListener('change', function () { document.querySelectorAll('.emp-chk').forEach(c => c.checked = this.checked); empSync(); });
    $('empTbody').addEventListener('change', (e) => { if (e.target.classList.contains('emp-chk')) empSync(); });

    $('btnMigrarEmpresas').addEventListener('click', async () => {
        const idxSeleccionados = Array.from(document.querySelectorAll('.emp-chk:checked')).map(c => +c.dataset.i);
        if (!idxSeleccionados.length) return;
        const bases = idxSeleccionados.map(i => empData[i].base);

        // Modo elegido (separado/fusión/no migrar) para cada establecimiento de
        // las empresas con más de uno encontrado en el sistema viejo (ver empRender()).
        let establecimientos = {};
        idxSeleccionados.forEach(i => {
            establecimientos = Object.assign(establecimientos, empSeleccionEstablecimientos(i));
        });

        const crearAdmin = $('empCrearAdmin').checked;
        if (!confirm('¿Registrar en el sistema nuevo los negocios seleccionados?' +
            (crearAdmin ? '\n\nSe creará un usuario administrador (nivel 2) por empresa con el correo del contribuyente.' : '\n\nNo se creará ningún usuario administrador.') +
            '\n\nCada establecimiento se migra como su propia empresa, salvo los que haya marcado "Fusionar con…" o "No migrar". No se enviará ningún correo ahora; la invitación y los documentos legales se enviarán cuando edites y guardes cada empresa.')) return;
        const btn = $('btnMigrarEmpresas');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Migrando…';
        $('empResultado').innerHTML = '';
        try {
            const body = new FormData();
            bases.forEach(b => body.append('bases[]', b));
            body.append('crear_admin', crearAdmin ? '1' : '0');
            body.append('establecimientos', JSON.stringify(establecimientos));
            const res = await fetch(base + '/config/migrarMysql?action=migrar-empresas', { method: 'POST', body }).then(r => r.json());
            if (!res.ok) { $('empResultado').innerHTML = '<span class="text-danger">' + esc(res.mensaje) + '</span>'; return; }
            const d = res.data;
            let html = '<div class="alert alert-success py-2 mb-2"><b>' + fmt(d.migradas) + '</b> migrada(s)' +
                (d.omitidas ? ' · <b>' + fmt(d.omitidas) + '</b> omitida(s)' : '') + '.</div>';
            const errores = (d.detalle || []).filter(x => !x.ok);
            // Migradas con éxito, pero que tenían más de un establecimiento en el
            // sistema viejo y se descartaron los no elegidos (msg lo trae informativo).
            const avisos = (d.detalle || []).filter(x => x.ok && x.msg && x.msg !== 'Migrada.');
            if (errores.length) {
                html += '<div class="small"><b>Errores:</b><ul class="mb-0">';
                errores.forEach(x => { html += '<li>' + esc(x.base) + (x.nombre ? ' — ' + esc(x.nombre) : '') + ': ' + esc(x.msg) + '</li>'; });
                html += '</ul></div>';
            }
            if (avisos.length) {
                html += '<div class="small mt-2"><b>Avisos:</b><ul class="mb-0">';
                avisos.forEach(x => { html += '<li>' + esc(x.base) + (x.nombre ? ' — ' + esc(x.nombre) : '') + ': ' + esc(x.msg) + '</li>'; });
                html += '</ul></div>';
            }
            $('empResultado').innerHTML = html;
            // Refrescar la lista: las recién migradas ya no deben aparecer.
            $('btnListarEmpresas').click();
        } catch (e) {
            $('empResultado').innerHTML = '<span class="text-danger">Error durante la migración.</span>';
        } finally {
            empSync();
        }
    });
})();
</script>
