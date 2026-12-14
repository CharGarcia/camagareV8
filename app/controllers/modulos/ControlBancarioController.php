<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\ControlBancarioRepository;
use App\Rules\modulos\ControlBancarioRules;
use App\Services\modulos\ControlBancarioService;
use App\Services\LogSistemaService;
use App\Services\ReportService;
use App\Helpers\PreferenciasHelper;
use App\models\Empresa;

class ControlBancarioController extends BaseModuloController
{
    private ControlBancarioService $service;

    protected function getRutaModulo(): string
    {
        return 'modulos/control-bancario';
    }

    public function __construct()
    {
        parent::__construct();
        $this->service = new ControlBancarioService(
            new ControlBancarioRepository(),
            new ControlBancarioRules(),
            new LogSistemaService(),
            new ReportService()
        );
    }

    /** Vista única del reporte en el catálogo de «Personalizar» (App\Helpers\ColumnasReporte). */
    private const VISTA_PERSONALIZAR = 'MOVIMIENTOS';

    /**
     * «Personalizar» (empresa + usuario de la sesión): columnas visibles de pantalla, Excel y
     * PDF (clave => definición, en su orden) y orientación del PDF.
     */
    private function personalizacion(): array
    {
        return \App\Services\modulos\ReportePersonalizacionService::crear()
            ->resolver((int) $_SESSION['id_empresa'], $this->getRutaModulo(), self::VISTA_PERSONALIZAR);
    }

    private function getFiltrosDesdeRequest(): array
    {
        $filtros = [
            'fecha_inicio' => trim($_GET['fecha_inicio'] ?? $_POST['fecha_inicio'] ?? date('Y-01-01')),
            'fecha_fin' => trim($_GET['fecha_fin'] ?? $_POST['fecha_fin'] ?? date('Y-12-31')),
            'buscar' => trim($_GET['b'] ?? $_POST['b'] ?? $_GET['buscar'] ?? $_POST['buscar'] ?? ''),
            'flujo' => strtoupper(trim($_GET['flujo'] ?? $_POST['flujo'] ?? 'TODOS')),
            'tipo' => strtoupper(trim($_GET['tipo'] ?? $_POST['tipo'] ?? '')),
            // Estado del cheque: NO_COBRADOS | COBRADOS | POSFECHADOS (vacío = no filtra).
            'cheque' => strtoupper(trim($_GET['cheque'] ?? $_POST['cheque'] ?? '')),
        ];
        // Un filtro oculto con «Personalizar» (empresa o usuario) no filtra: vuelve a su valor
        // por defecto aunque el navegador mande otro. Lo usan la pantalla, el Excel y el PDF.
        return \App\Services\modulos\ReportePersonalizacionService::crear()
            ->aplicarFiltrosOcultos((int) $_SESSION['id_empresa'], $this->getRutaModulo(), $filtros);
    }

    /**
     * Resuelve el grupo de cuentas (mismo banco + número de cuenta) del RUC accesible al usuario,
     * cuando se pidió consolidar. Devuelve [] si no se pidió, si la cuenta no tiene grupo, o si el
     * usuario no tiene acceso a ningún establecimiento hermano — en ese caso el llamador debe
     * seguir el camino de una sola cuenta (comportamiento idéntico al de siempre).
     */
    private function resolverPares(int $idEmpresa, int $idFormaPago, int $idUsuario, bool $consolidado): array
    {
        if (!$consolidado || $idFormaPago <= 0) {
            return [];
        }
        $pares = $this->service->resolverGrupoCuenta($idEmpresa, $idFormaPago, $idUsuario);
        return count($pares) > 1 ? $pares : [];
    }

    /** Clave de sesión con la pestaña del modal de posfechados a abrir ('recibidos' | 'emitidos'). */
    private const SESION_ABRIR_POSFECHADOS = 'control_bancario_abrir_posfechados';

    /**
     * Entradas desde el aviso de cheques posfechados del navbar
     * (/modulos/control-bancario/posfechados-recibidos | -emitidos): dejan en sesión la
     * pestaña del modal y redirigen a la URL limpia del módulo, que lo abre.
     */
    public function posfechadosRecibidos(): void
    {
        $this->entrarAPosfechados('recibidos');
    }

    public function posfechadosEmitidos(): void
    {
        $this->entrarAPosfechados('emitidos');
    }

    private function entrarAPosfechados(string $pestana): never
    {
        $this->requireLeer();
        $_SESSION[self::SESION_ABRIR_POSFECHADOS] = $pestana;
        $this->redirect(rtrim(BASE_URL ?? '', '/') . '/' . $this->getRutaModulo());
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        $formas = $this->service->getFormasBancarias($idEmpresa);
        $idFormaPago = (int) ($_GET['forma'] ?? ($formas[0]['id'] ?? 0));
        $consolidado = !empty($_GET['consolidado']);

        $gruposDeCuentas = $this->service->getGruposDeCuentas($idEmpresa, $idUsuario);

        $aniosDisponibles = $this->service->getAniosDisponibles($idEmpresa);
        if (empty($aniosDisponibles)) {
            $aniosDisponibles = [(int) date('Y')];
        }

        // Abre en el mes actual (no el año completo): la tabla ya no pagina y muestra todo
        // el período, así que el rango por defecto se mantiene acotado.
        $fechaInicio = date('Y-m-01');
        $fechaFin = date('Y-m-t');

        $resumen = ['saldo_inicial' => 0.0, 'creditos' => 0.0, 'debitos' => 0.0, 'saldo_final' => 0.0];
        if ($idFormaPago > 0) {
            try {
                $pares = $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado);
                $resumen = $pares
                    ? $this->service->getResumenPeriodoGrupo($pares, $fechaInicio, $fechaFin)
                    : $this->service->getResumenPeriodo($idEmpresa, $idFormaPago, $fechaInicio, $fechaFin);
            } catch (\Throwable $e) {
                $idFormaPago = 0;
            }
        }

        // Pestaña del modal "Cheques Posfechados" a abrir al llegar desde el aviso del navbar
        // (ver posfechadosRecibidos/posfechadosEmitidos). De un solo uso: al recargar no se reabre.
        $abrirPosfechados = (string) ($_SESSION[self::SESION_ABRIR_POSFECHADOS] ?? '');
        unset($_SESSION[self::SESION_ABRIR_POSFECHADOS]);

        $this->viewWithLayout('layouts.main', 'modulos.control_bancario.index', [
            'titulo' => 'Conciliación Bancaria',
            'perm' => $this->getPermisos(),
            'rutaModulo' => $this->getRutaModulo(),
            'formas' => $formas,
            'idFormaPago' => $idFormaPago,
            'gruposDeCuentas' => $gruposDeCuentas,
            'consolidado' => $consolidado,
            'abrirPosfechados' => $abrirPosfechados,
            'aniosDisponibles' => $aniosDisponibles,
            'fechaInicio' => $fechaInicio,
            'fechaFin' => $fechaFin,
            'resumen' => $resumen,
            // Columnas de la tabla según «Personalizar» (todas, con `visible` por columna).
            'columnasCB' => \App\Services\modulos\ReportePersonalizacionService::crear()
                ->pantallaJs($idEmpresa, $this->getRutaModulo(), self::VISTA_PERSONALIZAR),
            'fullWidth' => true,
        ]);
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idFormaPago = (int) ($_GET['forma'] ?? $_POST['forma'] ?? 0);
        if ($idFormaPago <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Debe seleccionar una cuenta bancaria.']);
            exit;
        }
        $consolidado = !empty($_GET['consolidado'] ?? $_POST['consolidado'] ?? '');

        $prefsVista = PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $filtros = $this->getFiltrosDesdeRequest();
        $ordenCol = trim($_GET['sort'] ?? $_POST['sort'] ?? $prefsVista['__ordenCol__'] ?? 'fecha_asiento');
        $ordenDir = strtoupper(trim($_GET['dir'] ?? $_POST['dir'] ?? $prefsVista['__ordenDir__'] ?? 'ASC'));
        // Sin paginar (como Cuentas por Cobrar): la tabla muestra todo el período hacia abajo
        // y hace scroll la página. perPage alto = mismo patrón que getMovimientosGrupo().
        $page = 1;
        $perPage = 1000000;

        try {
            $pares = $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado);
            $result = $pares
                ? $this->service->getMovimientosGrupo($pares, $filtros, $page, $perPage, $ordenCol, $ordenDir)
                : $this->service->getMovimientos($idEmpresa, $idFormaPago, $filtros, $page, $perPage, $ordenCol, $ordenDir);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
            exit;
        }

        $rows = $result['rows'];
        $total = $result['total'];

        $tipoLabels = [
            'DEPOSITO' => 'Depósito', 'CHEQUE' => 'Cheque', 'TRANSFERENCIA' => 'Transferencia',
            'NOTA_DEBITO' => 'Nota Débito', 'NOTA_CREDITO' => 'Nota Crédito', 'OTRO' => 'Otro',
        ];

        // Columnas visibles en pantalla según «Personalizar»: cada fila pinta una celda por clave,
        // en ese orden (la cabecera de la vista muestra las mismas).
        $colsPantalla = $this->personalizacion()['pantalla'];
        $nCols = max(1, count($colsPantalla));

        ob_start();
        if (empty($rows)) {
            echo '<tr><td colspan="' . $nCols . '" class="text-center py-5 text-muted"><i class="bi bi-bank fs-3 d-block mb-2"></i>No se encontraron movimientos.</td></tr>';
        } else {
            // Fila completa clickeable (mismo patrón que Proveedores): data-row + onclick abre el modal de clasificación.
            foreach ($rows as $r) {
                $rowData = htmlspecialchars(json_encode($r), ENT_QUOTES, 'UTF-8');
                $fecha = !empty($r['fecha_asiento']) ? date('d-m-Y', strtotime($r['fecha_asiento'])) : '—';
                $fechaBanco = !empty($r['fecha_banco']) ? date('d-m-Y', strtotime($r['fecha_banco'])) : '—';
                $tipoLabel = $tipoLabels[$r['tipo_transaccion']] ?? $r['tipo_transaccion'];
                $glosa = $r['referencia_detalle'] ?: $r['concepto'] ?: '';
                $esCheque = ($r['tipo_transaccion'] === 'CHEQUE');
                $fechaCheque = ($esCheque && !empty($r['fecha_cheque'])) ? date('d-m-Y', strtotime($r['fecha_cheque'])) : '';
                // Beneficiario / cliente de todo movimiento, no solo del cheque: en un ingreso
                // por depósito o transferencia es el cliente que pagó; en un egreso, a quién se
                // le pagó (beneficiario del cheque, proveedor o empleado).
                $beneficiario = (string) ($r['beneficiario_cheque'] ?? '');

                $badgeDireccion = '';
                if ($r['tipo_transaccion'] === 'CHEQUE' && !empty($r['cheque_direccion'])) {
                    $cls = $r['cheque_direccion'] === 'EMITIDO' ? 'bg-danger bg-opacity-10 text-danger border-danger' : 'bg-success bg-opacity-10 text-success border-success';
                    $badgeDireccion = ' <span class="badge ' . $cls . ' border border-opacity-25">' . ucfirst(strtolower($r['cheque_direccion'])) . '</span>';
                }
                if (!empty($r['es_posfechado'])) {
                    $badgeDireccion .= ' <span class="badge bg-warning bg-opacity-25 text-warning-emphasis border border-warning border-opacity-50">Posfechado</span>';
                }

                // Solo presente en la vista consolidada (getMovimientosGrupo): de qué establecimiento
                // del grupo RUC viene este movimiento.
                $badgeEst = '';
                if (!empty($r['establecimiento'])) {
                    $tituloEst = htmlspecialchars((string) ($r['empresa_nombre'] ?? ''), ENT_QUOTES, 'UTF-8');
                    $badgeEst = '<span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 me-1" title="' . $tituloEst . '">' . htmlspecialchars((string) $r['establecimiento']) . '</span>';
                }

                // Sin cuenta contable no hay asiento que abrir: el comprobante es el propio
                // documento de cobro/pago, así que se muestra como texto.
                $numeroComprobante = htmlspecialchars((string) ($r['numero_comprobante'] ?: 'S/N'));
                $celdaComprobante = !empty($r['id_asiento'])
                    ? '<a href="#" onclick="event.stopPropagation(); event.preventDefault(); ASIENTO_abrirModal(' . (int) $r['id_asiento'] . ');" class="text-decoration-none fw-bold" title="Ver asiento contable">' . $numeroComprobante . '</a>'
                    : '<span class="fw-bold" title="' . (['egreso' => 'Egreso', 'trasp_in' => 'Traspaso (entrada)', 'trasp_out' => 'Traspaso (salida)', 'liq_tarj' => 'Liquidación de tarjetas', 'liq_tarj_l' => 'Liquidación de tarjetas (cobro)'][$r['origen_tipo'] ?? ''] ?? 'Ingreso') . '">' . $numeroComprobante . '</span>';

                // Un cheque sin cobrar no mueve el saldo del banco (afecta_saldo = 0): su saldo
                // acumulado repite el anterior, y se atenúa para que se note por qué.
                $noAfectaSaldo = isset($r['afecta_saldo']) && (int) $r['afecta_saldo'] === 0;

                // Para un cheque, la columna Fecha Banco es su estado de cobro: la fecha real
                // que registró el usuario al conciliar (fecha_banco_manual) o, si no la hay,
                // el aviso de que sigue en circulación y cómo marcarlo.
                $fechaBancoManual = $r['fecha_banco_manual'] ?? null;
                if ($esCheque) {
                    $celdaFechaBanco = !empty($fechaBancoManual)
                        ? '<span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25" title="Cobrado: el banco lo hizo efectivo en esta fecha"><i class="bi bi-check-circle-fill"></i> ' . date('d-m-Y', strtotime((string) $fechaBancoManual)) . '</span>'
                        : '<span class="badge bg-warning bg-opacity-10 text-warning-emphasis border border-warning border-opacity-25" title="No cobrado: el cheque sigue en circulación. Haga clic en la fila y registre la Fecha Banco para marcarlo como cobrado."><i class="bi bi-hourglass-split"></i> No cobrado</span>';
                } else {
                    $celdaFechaBanco = $fechaBanco;
                }

                // Una celda por columna del catálogo; la fila lleva solo las visibles, en su orden.
                // La sangría del borde (primera / última columna) la pone el CSS de la vista.
                $celdas = [
                    'fecha_asiento' => '<td data-col="fecha_asiento">' . $fecha . '</td>',
                    'fecha_banco' => '<td data-col="fecha_banco">' . $celdaFechaBanco . '</td>',
                    'comprobante' => '<td data-col="comprobante">' . $celdaComprobante . '</td>',
                    'tipo' => '<td data-col="tipo"><span class="badge bg-light text-dark border">' . htmlspecialchars($tipoLabel) . '</span></td>',
                    'cheque' => '<td data-col="cheque">' . ($esCheque ? htmlspecialchars((string) ($r['numero_cheque'] ?? '')) : '') . $badgeDireccion . '</td>',
                    'fecha_cheque' => '<td data-col="fecha_cheque">' . $fechaCheque . '</td>',
                    'beneficiario_cheque' => '<td data-col="beneficiario_cheque" class="text-truncate" style="max-width:160px">' . htmlspecialchars($beneficiario) . '</td>',
                    'documento' => '<td data-col="documento" class="text-truncate" style="max-width:140px">' . htmlspecialchars((string) ($r['documento_referencia'] ?? '')) . '</td>',
                    'tercero' => '<td data-col="tercero" class="text-truncate" style="max-width:160px">' . $badgeEst . htmlspecialchars((string) ($r['nombre_entidad'] ?? '')) . '</td>',
                    'glosa' => '<td data-col="glosa" class="text-truncate text-muted" style="max-width:220px">' . htmlspecialchars((string) $glosa) . '</td>',
                    'debe' => '<td class="text-end" data-col="debe">' . ((float) $r['debe'] > 0 ? number_format((float) $r['debe'], 2) : '') . '</td>',
                    'haber' => '<td class="text-end" data-col="haber">' . ((float) $r['haber'] > 0 ? number_format((float) $r['haber'], 2) : '') . '</td>',
                    'saldo' => '<td class="text-end fw-bold' . ($noAfectaSaldo ? ' text-muted fw-normal' : '') . '" data-col="saldo"' . ($noAfectaSaldo ? ' title="El cheque todavía no se cobró: no mueve el saldo del banco"' : '') . '>' . number_format((float) $r['saldo_acumulado'], 2) . '</td>',
                ];
                $celdasFila = '';
                foreach (array_keys($colsPantalla) as $clave) {
                    $celdasFila .= $celdas[$clave] ?? '<td></td>';
                }
                echo '<tr class="cb-row" role="button" tabindex="0" data-row="' . $rowData . '" onclick="CB_abrirModalClasificacion(this)">' . $celdasFila . '</tr>';
            }
        }
        $rowsHtml = ob_get_clean();

        // La exportación repite exactamente lo que se está viendo, incluidos los filtros de
        // flujo, tipo y estado del cheque (antes solo viajaban las fechas y la búsqueda).
        $urlBase = BASE_URL . '/' . $this->getRutaModulo();
        $qs = 'forma=' . $idFormaPago
            . '&consolidado=' . ($consolidado ? 1 : 0)
            . '&fecha_inicio=' . urlencode($filtros['fecha_inicio'])
            . '&fecha_fin=' . urlencode($filtros['fecha_fin'])
            . '&b=' . urlencode($filtros['buscar'])
            . '&flujo=' . urlencode($filtros['flujo'])
            . '&tipo=' . urlencode($filtros['tipo'])
            . '&cheque=' . urlencode($filtros['cheque']);
        echo json_encode([
            'ok' => true,
            'rows' => $rowsHtml,
            'info' => number_format($total, 0, '.', ',') . ($total === 1 ? ' movimiento' : ' movimientos'),
            'total' => $total,
            // Columnas que trae cada fila, en su orden: la cabecera se acomoda a ellas.
            'columnas' => array_keys($colsPantalla),
            'pdf_url' => $urlBase . '/exportarPdfAjax?' . $qs,
            'excel_url' => $urlBase . '/exportarExcelAjax?' . $qs,
        ]);
        exit;
    }

    public function getSaldosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idFormaPago = (int) ($_GET['forma'] ?? 0);
        $consolidado = !empty($_GET['consolidado'] ?? '');
        $fechaInicio = trim($_GET['fecha_inicio'] ?? date('Y-01-01'));
        $fechaFin = trim($_GET['fecha_fin'] ?? date('Y-12-31'));
        try {
            $pares = $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado);
            $resumen = $pares
                ? $this->service->getResumenPeriodoGrupo($pares, $fechaInicio, $fechaFin)
                : $this->service->getResumenPeriodo($idEmpresa, $idFormaPago, $fechaInicio, $fechaFin);
            echo json_encode(['ok' => true, 'data' => $resumen]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function chequesPosfechadosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idFormaPago = !empty($_GET['forma']) ? (int) $_GET['forma'] : null;
        $consolidado = !empty($_GET['consolidado'] ?? '');
        $direccion = strtoupper(trim($_GET['direccion'] ?? ''));

        // El modal muestra también todos los que ya cumplieron su fecha y siguen sin Fecha
        // Banco (mismos criterios que el aviso del navbar).
        $pares = $idFormaPago ? $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado) : [];
        $rows = $pares
            ? $this->service->getChequesPosfechadosGrupo($pares, $direccion, true)
            : $this->service->getChequesPosfechados($idEmpresa, $idFormaPago, $direccion, true);
        echo json_encode([
            'ok' => true,
            'data' => $rows,
            'dias_por_vencer' => ControlBancarioService::DIAS_POSFECHADOS_POR_VENCER,
        ]);
        exit;
    }

    /**
     * Resuelve sobre qué empresa opera la clasificación: la del payload (fila de un
     * establecimiento hermano, en vista consolidada) si viene y el usuario tiene acceso a ella
     * dentro del grupo RUC; si no, la empresa activa de sesión (comportamiento de siempre).
     */
    private function resolverEmpresaObjetivo(int $idEmpresaActiva, int $idUsuario, array $data): int
    {
        $idEmpresaObjetivo = !empty($data['id_empresa']) ? (int) $data['id_empresa'] : $idEmpresaActiva;
        if ($idEmpresaObjetivo !== $idEmpresaActiva
            && !$this->service->empresaAccesibleDelGrupo($idEmpresaActiva, $idEmpresaObjetivo, $idUsuario)) {
            throw new \Exception('No tiene acceso a esa empresa del grupo.');
        }
        return $idEmpresaObjetivo;
    }

    public function guardarClasificacionAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresaActiva = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $data = json_decode(file_get_contents('php://input') ?: '[]', true) ?: $_POST;

        try {
            $idEmpresa = $this->resolverEmpresaObjetivo($idEmpresaActiva, $idUsuario, $data);
            $resultado = $this->service->guardarClasificacion($idEmpresa, $idUsuario, $data);
            echo json_encode(['ok' => true, 'data' => $resultado]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function quitarClasificacionAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $idEmpresaActiva = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $data = json_decode(file_get_contents('php://input') ?: '[]', true) ?: $_POST;
        $idAsientoDetalle = (int) ($data['id_asiento_detalle'] ?? 0);

        try {
            $idEmpresa = $this->resolverEmpresaObjetivo($idEmpresaActiva, $idUsuario, $data);
            $this->service->quitarClasificacion($idEmpresa, $idUsuario, $idAsientoDetalle, $data);
            echo json_encode(['ok' => true]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Protesto de un cheque recibido (modal Cheques Posfechados): anula su ingreso para que la
     * factura vuelva a quedar pendiente. Como anula un ingreso, pide además permiso de eliminar
     * en Ingresos en la empresa del cheque.
     */
    public function protestarChequeAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresaActiva = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $data = json_decode(file_get_contents('php://input') ?: '[]', true) ?: $_POST;

        try {
            $idEmpresa = $this->resolverEmpresaObjetivo($idEmpresaActiva, $idUsuario, $data);
            if (empty(\App\Helpers\Permisos::porRutaEnEmpresa('modulos/ingresos', $idEmpresa)['eliminar'])) {
                throw new \Exception('Protestar un cheque anula su ingreso: necesita permiso de eliminar en Ingresos.');
            }
            (new \App\Services\modulos\ChequePosfechadoService())->protestarCheque(
                $idEmpresa,
                (int) ($data['id_pago'] ?? 0),
                trim((string) ($data['fecha'] ?? '')),
                (string) ($data['motivo'] ?? ''),
                $idUsuario
            );
            echo json_encode(['ok' => true]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Devuelve la conciliación vigente que cubre por completo el rango de fechas mostrado (para el badge). */
    public function conciliacionActualAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idFormaPago = (int) ($_GET['forma'] ?? 0);
        $consolidado = !empty($_GET['consolidado'] ?? '');
        $fechaInicio = trim($_GET['fecha_inicio'] ?? '');
        $fechaFin = trim($_GET['fecha_fin'] ?? '');

        $pares = $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado);
        $conciliacion = $pares
            ? $this->service->getConciliacionDelRangoGrupo($pares, $fechaInicio, $fechaFin)
            : $this->service->getConciliacionDelRango($idFormaPago, $fechaInicio, $fechaFin);
        echo json_encode(['ok' => true, 'data' => $conciliacion]);
        exit;
    }

    /** Comprobación del período contra la contabilidad (solo lectura, una cuenta a la vez). */
    public function comprobacionContableAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        try {
            $data = $this->service->getComprobacionContable(
                $idEmpresa,
                (int) ($_GET['forma'] ?? 0),
                trim($_GET['fecha_inicio'] ?? ''),
                trim($_GET['fecha_fin'] ?? '')
            );
            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function listarConciliacionesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idFormaPago = (int) ($_GET['forma'] ?? 0);
        $consolidado = !empty($_GET['consolidado'] ?? '');

        $pares = $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado);
        $rows = $pares
            ? $this->service->getConciliacionesGrupo($pares)
            : $this->service->getConciliaciones($idEmpresa, $idFormaPago);
        echo json_encode(['ok' => true, 'data' => $rows]);
        exit;
    }

    public function conciliarPeriodoAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $data = json_decode(file_get_contents('php://input') ?: '[]', true) ?: $_POST;
        $consolidado = !empty($data['consolidado'] ?? false);

        try {
            $idFormaPago = (int) ($data['id_forma_pago'] ?? 0);
            $pares = $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado);
            $resultado = $pares
                ? $this->service->conciliarPeriodoGrupo($pares, $idUsuario, $data)
                : $this->service->conciliarPeriodo($idEmpresa, $idUsuario, $data);
            echo json_encode(['ok' => true, 'data' => $resultado]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function reabrirConciliacionAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $data = json_decode(file_get_contents('php://input') ?: '[]', true) ?: $_POST;
        $idConciliacion = (int) ($data['id'] ?? 0);

        try {
            $this->service->reabrirConciliacion($idEmpresa, $idUsuario, $idConciliacion);
            echo json_encode(['ok' => true]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    private function nombreEmpresaYCuenta(int $idEmpresa, int $idFormaPago): array
    {
        $empresaModel = new Empresa();
        $empresa = $empresaModel->getPorId($idEmpresa);
        $empresaNombre = $empresa['nombre_comercial'] ?: $empresa['nombre'];

        $cuentaNombre = '';
        foreach ($this->service->getFormasBancarias($idEmpresa) as $f) {
            if ((int) $f['id'] === $idFormaPago) {
                $cuentaNombre = $f['nombre'];
                break;
            }
        }

        return [$empresaNombre, $cuentaNombre];
    }

    /** Datos de la empresa con el logo del establecimiento actual (mismo patrón que EgresosController/IngresosController). */
    private function cargarEmpresaParaPdf(int $idEmpresa): array
    {
        $empresaModel = new Empresa();
        $empresa = $empresaModel->getPorId($idEmpresa) ?? [];
        $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
        if (!empty($establecimientos[0]['logo_ruta'])) {
            $empresa['logo_ruta'] = $establecimientos[0]['logo_ruta'];
        }
        return $empresa;
    }

    public function exportarPdfAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idFormaPago = (int) ($_GET['forma'] ?? 0);
        $consolidado = !empty($_GET['consolidado'] ?? '');
        $filtros = $this->getFiltrosDesdeRequest();

        $pares = $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado);
        if ($pares) {
            $result = $this->service->getMovimientosGrupo($pares, $filtros, 1, 100000, 'fecha_asiento', 'ASC');
            $empresaNombre = 'Consolidado (' . count($pares) . ' establecimientos)';
            $cuentaNombre = $pares[0]['nombre'] ?? '';
        } else {
            $result = $this->service->getMovimientos($idEmpresa, $idFormaPago, $filtros, 1, 100000, 'fecha_asiento', 'ASC');
            [$empresaNombre, $cuentaNombre] = $this->nombreEmpresaYCuenta($idEmpresa, $idFormaPago);
        }
        $pers = $this->personalizacion();
        $this->service->exportarPdf($result['rows'], $empresaNombre, $cuentaNombre, $pers['pdf'], $pers['horizontal']);
    }

    public function exportarExcelAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idFormaPago = (int) ($_GET['forma'] ?? 0);
        $consolidado = !empty($_GET['consolidado'] ?? '');
        $filtros = $this->getFiltrosDesdeRequest();

        $pares = $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado);
        if ($pares) {
            $result = $this->service->getMovimientosGrupo($pares, $filtros, 1, 100000, 'fecha_asiento', 'ASC');
            $empresaNombre = 'Consolidado (' . count($pares) . ' establecimientos)';
            $cuentaNombre = $pares[0]['nombre'] ?? '';
        } else {
            $result = $this->service->getMovimientos($idEmpresa, $idFormaPago, $filtros, 1, 100000, 'fecha_asiento', 'ASC');
            [$empresaNombre, $cuentaNombre] = $this->nombreEmpresaYCuenta($idEmpresa, $idFormaPago);
        }
        $this->service->exportarExcel($result['rows'], $empresaNombre, $cuentaNombre, $this->personalizacion()['excel']);
    }

    public function exportarConciliacionPdfAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idFormaPago = (int) ($_GET['forma'] ?? 0);
        $consolidado = !empty($_GET['consolidado'] ?? '');
        $fechaInicio = trim($_GET['fecha_inicio'] ?? date('Y-01-01'));
        $fechaFin = trim($_GET['fecha_fin'] ?? date('Y-12-31'));

        $pares = $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado);
        $reporte = $pares
            ? $this->service->getReporteConciliacionGrupo($pares, $fechaInicio, $fechaFin)
            : $this->service->getReporteConciliacion($idEmpresa, $idFormaPago, $fechaInicio, $fechaFin);
        $empresa = $this->cargarEmpresaParaPdf($idEmpresa);
        if ($pares) {
            $empresa['nombre_comercial'] = 'Consolidado (' . count($pares) . ' establecimientos)';
        }

        (new \App\Services\modulos\ControlBancarioConciliacionPdfService())->generar($reporte, $empresa);
    }

    public function exportarConciliacionExcelAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idFormaPago = (int) ($_GET['forma'] ?? 0);
        $consolidado = !empty($_GET['consolidado'] ?? '');
        $fechaInicio = trim($_GET['fecha_inicio'] ?? date('Y-01-01'));
        $fechaFin = trim($_GET['fecha_fin'] ?? date('Y-12-31'));

        $pares = $this->resolverPares($idEmpresa, $idFormaPago, $idUsuario, $consolidado);
        if ($pares) {
            $reporte = $this->service->getReporteConciliacionGrupo($pares, $fechaInicio, $fechaFin);
            $empresaNombre = 'Consolidado (' . count($pares) . ' establecimientos)';
        } else {
            $reporte = $this->service->getReporteConciliacion($idEmpresa, $idFormaPago, $fechaInicio, $fechaFin);
            $empresa = (new Empresa())->getPorId($idEmpresa) ?? [];
            $empresaNombre = $empresa['nombre_comercial'] ?: ($empresa['nombre'] ?? '');
        }

        $this->service->exportarConciliacionExcel($reporte, $empresaNombre);
    }

    // ── Carga del estado de cuenta (ControlBancarioExtractoService) ──────────

    private function extractoService(): \App\Services\modulos\ControlBancarioExtractoService
    {
        return new \App\Services\modulos\ControlBancarioExtractoService();
    }

    /** Responde JSON {ok, data} o {ok:false, error}; los errores de validación no van al log de errores. */
    private function responderExtracto(string $accion, callable $fn): never
    {
        header('Content-Type: application/json');
        try {
            echo json_encode(['ok' => true, 'data' => $fn()], JSON_UNESCAPED_UNICODE);
        } catch (\InvalidArgumentException $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => $accion]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    private function datosJson(): array
    {
        return json_decode(file_get_contents('php://input') ?: '[]', true) ?: $_POST;
    }

    /** Formatos de banco que sirven para la cuenta + cargas anteriores. */
    public function extractoInicioAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idFormaPago = (int) ($_GET['forma'] ?? 0);
        $this->responderExtracto(__FUNCTION__, function () use ($idEmpresa, $idFormaPago) {
            $svc = $this->extractoService();
            return [
                'disponible' => $svc->disponible(),
                'formatos' => $idFormaPago > 0 ? $svc->getFormatosParaCuenta($idEmpresa, $idFormaPago) : [],
                'cargas' => $idFormaPago > 0 ? $svc->listar($idEmpresa, $idFormaPago) : [],
            ];
        });
    }

    public function extractoCargarAjax(): void
    {
        $this->requireActualizar();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $this->responderExtracto(__FUNCTION__, fn () => $this->extractoService()->cargar(
            $idEmpresa,
            $idUsuario,
            (int) ($_POST['forma'] ?? 0),
            (int) ($_POST['id_perfil'] ?? 0),
            $_FILES['archivo'] ?? [],
            isset($_POST['saldo_final']) ? (string) $_POST['saldo_final'] : null,
            $_POST['token_guardado'] ?? null
        ));
    }

    public function extractoDetalleAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $id = (int) ($_GET['id'] ?? 0);
        $this->responderExtracto(__FUNCTION__, fn () => $this->extractoService()->getDetalle($idEmpresa, $id));
    }

    public function extractoCandidatosAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idLinea = (int) ($_GET['id_linea'] ?? 0);
        $buscar = trim((string) ($_GET['b'] ?? ''));
        $this->responderExtracto(__FUNCTION__, fn () => $this->extractoService()->candidatos($idEmpresa, $idLinea, $buscar));
    }

    /**
     * Acciones de revisión sobre las líneas de una carga en borrador:
     * confirmar | confirmar_todos | quitar | ignorar | reactivar | cruzar | reproponer.
     */
    public function extractoAccionAjax(): void
    {
        $this->requireActualizar();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $d = $this->datosJson();
        $this->responderExtracto(__FUNCTION__, function () use ($idEmpresa, $idUsuario, $d) {
            $svc = $this->extractoService();
            $idLinea = (int) ($d['id_linea'] ?? 0);
            $idExtracto = (int) ($d['id_extracto'] ?? 0);
            switch ((string) ($d['accion'] ?? '')) {
                case 'confirmar':
                    $svc->confirmar($idEmpresa, $idUsuario, $idLinea);
                    return true;
                case 'confirmar_todos':
                    return ['confirmadas' => $svc->confirmarTodos($idEmpresa, $idUsuario, $idExtracto)];
                case 'quitar':
                    $svc->quitarCruce($idEmpresa, $idUsuario, $idLinea);
                    return true;
                case 'ignorar':
                    $svc->ignorar($idEmpresa, $idUsuario, $idLinea, (string) ($d['motivo'] ?? ''));
                    return true;
                case 'reactivar':
                    $svc->reactivar($idEmpresa, $idUsuario, $idLinea);
                    return true;
                case 'cruzar':
                    $svc->cruzarManual($idEmpresa, $idUsuario, $idLinea, (array) ($d['origenes'] ?? []));
                    return true;
                case 'reproponer':
                    $svc->reproponer($idEmpresa, $idUsuario, $idExtracto);
                    return true;
            }
            throw new \InvalidArgumentException('Acción no válida.');
        });
    }

    public function extractoAplicarAjax(): void
    {
        $this->requireActualizar();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $d = $this->datosJson();
        $this->responderExtracto(__FUNCTION__, fn () => $this->extractoService()->aplicar($idEmpresa, $idUsuario, (int) ($d['id_extracto'] ?? 0)));
    }

    public function extractoAnularAjax(): void
    {
        $this->requireActualizar();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $d = $this->datosJson();
        $this->responderExtracto(__FUNCTION__, fn () => ['movimientos' => $this->extractoService()->anular($idEmpresa, $idUsuario, (int) ($d['id_extracto'] ?? 0))]);
    }

    public function extractoDescartarAjax(): void
    {
        $this->requireEliminar();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $d = $this->datosJson();
        $this->responderExtracto(__FUNCTION__, function () use ($idEmpresa, $idUsuario, $d) {
            $this->extractoService()->descartar($idEmpresa, $idUsuario, (int) ($d['id_extracto'] ?? 0));
            return true;
        });
    }

    // ── Fase 2: registrar como egreso/ingreso lo que solo está en el banco ───

    /**
     * Registrar un egreso o un ingreso desde aquí exige, además de actualizar la conciliación,
     * poder CREAR en Egresos o Ingresos: el documento es de ese módulo.
     */
    private function requireCrearDocumento(string $sentido): void
    {
        $this->requireActualizar();
        $this->requirePermisoModulo($sentido === 'ingreso' ? 'modulos/ingresos' : 'modulos/egresos', 'w');
    }

    /** GET id_extracto, sentido (egreso|ingreso): series, conceptos y lo elegido la última vez. */
    public function extractoRegistroDatosAjax(): void
    {
        $sentido = ($_GET['sentido'] ?? '') === 'ingreso' ? 'ingreso' : 'egreso';
        $this->requireCrearDocumento($sentido);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idExtracto = (int) ($_GET['id_extracto'] ?? 0);
        $this->responderExtracto(__FUNCTION__, fn () => $this->extractoService()->datosRegistro($idEmpresa, $idUsuario, $idExtracto, $sentido));
    }

    /** GET q: proveedores para el egreso (normalmente, el propio banco). */
    public function extractoProveedoresAjax(): void
    {
        $this->requireCrearDocumento('egreso');
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q = (string) ($_GET['q'] ?? '');
        $this->responderExtracto(__FUNCTION__, fn () => $this->extractoService()->buscarProveedores($idEmpresa, $q));
    }

    /** POST JSON {id_extracto, sentido, lineas: [id…], datos: {id_punto, id_concepto, id_proveedor, recibo_de, observacion}}. */
    public function extractoRegistrarAjax(): void
    {
        $d = $this->datosJson();
        $sentido = ($d['sentido'] ?? '') === 'ingreso' ? 'ingreso' : 'egreso';
        $this->requireCrearDocumento($sentido);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $this->responderExtracto(__FUNCTION__, fn () => $this->extractoService()->registrarLineas(
            $idEmpresa, $idUsuario, (int) ($d['id_extracto'] ?? 0),
            is_array($d['lineas'] ?? null) ? $d['lineas'] : [],
            is_array($d['datos'] ?? null) ? $d['datos'] : [],
            $sentido
        ));
    }
}
