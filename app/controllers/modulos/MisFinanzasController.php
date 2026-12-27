<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\OrdenListado;
use App\Helpers\PreferenciasHelper;
use App\Helpers\ReportePdf;
use App\Rules\modulos\MisFinanzasRules;
use App\Services\ErrorLogService;
use App\Services\modulos\MisFinanzasEnlacesService;
use App\Services\modulos\MisFinanzasService;
use App\Services\ReportService;

/**
 * Mis Finanzas: finanzas personales del usuario en sesión.
 *
 * Privacidad (excepción aprobada a CLAUDE.md §6): siempre se trabaja con el id de la sesión. No hay
 * «acceso total» ni vista de otro usuario, tampoco para el nivel 3.
 */
class MisFinanzasController extends BaseModuloController
{
    private const TIPOS = ['ingreso' => 'Ingreso', 'gasto' => 'Gasto', 'pago' => 'Pago de deuda'];

    private MisFinanzasService $service;
    private MisFinanzasEnlacesService $enlaces;

    protected function getRutaModulo(): string
    {
        return 'modulos/mis-finanzas';
    }

    public function __construct()
    {
        parent::__construct();
        $this->service = MisFinanzasService::crear();
        $this->enlaces = MisFinanzasEnlacesService::crear();
    }

    private function idUsuario(): int
    {
        return (int) $_SESSION['id_usuario'];
    }

    private function idEmpresa(): int
    {
        return (int) $_SESSION['id_empresa'];
    }

    /**
     * Ejecuta y responde JSON. Un error inesperado se registra sin el detalle de la base ni los
     * argumentos: podrían llevar montos, y el registro de errores lo lee el superadministrador.
     */
    private function responder(callable $fn): never
    {
        try {
            $this->json(['ok' => true] + $fn());
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->registrarError($e);
            $this->json(['ok' => false, 'error' => 'No se pudo completar la acción. Intente de nuevo.'], 500);
        }
    }

    private function registrarError(\Throwable $e): void
    {
        ErrorLogService::registrarManual('Mis Finanzas: ' . get_class($e) . ' (sin detalle por privacidad)', [
            'ruta' => static::class, 'clase' => get_class($e), 'archivo' => $e->getFile(), 'linea' => $e->getLine(),
            'sql_state' => $e instanceof \PDOException ? (string) $e->getCode() : null,
        ]);
    }

    public function index(): void
    {
        $this->requireLeer();
        $disponible = $this->service->disponible();
        $vista = PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $orden = OrdenListado::leer($vista, 'fecha', 'DESC');
        $this->porPagina();
        $this->viewWithLayout('layouts.main', 'modulos/mis_finanzas/index', [
            'titulo'      => 'Mis Finanzas',
            'perm'        => $this->getPermisos(),
            'rutaModulo'  => $this->getRutaModulo(),
            'disponible'  => $disponible,
            'conEnlaces'  => $disponible && $this->enlaces->disponible(),
            'conRecordatorios' => $disponible && $this->service->conRecordatorios(),
            'tiposRecordatorio' => MisFinanzasRules::TIPOS_RECORDATORIO,
            'repite'      => MisFinanzasRules::REPITE,
            'anticipacion' => MisFinanzasRules::ANTICIPACION,
            'posponer'    => MisFinanzasRules::POSPONER,
            'conSeguros'  => $disponible && $this->service->conSeguros(),
            'conCuentas'  => $disponible && $this->service->conCuentas(),
            'usosCuenta'  => MisFinanzasRules::USOS_CUENTA,
            'conCategorias' => $disponible && $this->service->conCategorias(),
            'categorias'  => $disponible ? $this->service->categorias($this->idUsuario()) : [],
            'tiposDeuda'  => MisFinanzasRules::TIPOS_DEUDA,
            'clases'      => MisFinanzasRules::CLASES,
            'consultas'   => MisFinanzasRules::TIPOS_SIMULACION,
            'tipos'       => self::TIPOS,
            'vistaConfig' => $vista,
            'ordenJson'   => OrdenListado::aJson($orden),
            'fullWidth'   => true,
            'base'        => BASE_URL,
        ]);
    }

    // ─── Consultas ─────────────────────────────────────────────────────────

    public function situacionAjax(): void
    {
        $this->requireLeer();
        $this->responder(fn (): array => ['data' => $this->service->situacion($this->idUsuario())]);
    }

    /** Lista del ícono de la barra; se pide solo al abrirla. */
    public function avisosAjax(): void
    {
        $this->requireLeer();
        $this->responder(function (): array {
            \App\Services\ContadoresNavbarService::invalidarMisFinanzas($this->idUsuario());   // que el número salga igual a la lista
            return ['avisos' => $this->service->listaAvisos($this->idUsuario())];
        });
    }

    public function planAjax(): void
    {
        $this->requireLeer();
        $this->responder(fn (): array => ['plan' => $this->service->planConExtra($this->idUsuario(), $_POST['extra'] ?? 0)]);
    }

    public function simularAjax(): void
    {
        $this->requireLeer();
        $this->responder(fn (): array => ['data' => $this->service->simular($this->idUsuario(), $_POST)]);
    }

    private function pedirListado(int $pagina, int $porPagina): array
    {
        $orden = OrdenListado::leer(PreferenciasHelper::getPreferenciasVista($this->getRutaModulo()), 'fecha', 'DESC');
        return $this->service->listado($this->idUsuario(), trim((string) ($_GET['b'] ?? '')), (string) ($_GET['mes'] ?? ''), (string) ($_GET['tipo'] ?? ''), $orden, $pagina, $porPagina);
    }

    public function listadoAjax(): void
    {
        $this->requireLeer();
        $pagina = max(1, (int) ($_GET['page'] ?? 1));
        $porPagina = $this->porPagina();
        $this->responder(fn (): array => $this->pedirListado($pagina, $porPagina) + [
            'page' => $pagina, 'perPage' => $porPagina,
            'fijos' => $this->service->fijos($this->idUsuario()), 'meses' => $this->service->meses($this->idUsuario()),
        ]);
    }

    // ─── Registro ──────────────────────────────────────────────────────────

    private function requireGuardar(): void
    {
        (int) ($_POST['id'] ?? 0) > 0 ? $this->requireActualizar() : $this->requireCrear();
    }

    public function guardarMovimientoAjax(): void
    {
        $this->requireGuardar();
        $this->responder(fn (): array => ['id' => $this->service->guardarMovimiento($this->idUsuario(), $this->idEmpresa(), $_POST)]);
    }

    public function eliminarMovimientoAjax(): void
    {
        $this->requireEliminar();
        $this->responder(function (): array {
            $this->service->eliminarMovimiento($this->idUsuario(), (int) ($_POST['id'] ?? 0));
            return [];
        });
    }

    public function confirmarFijoAjax(): void
    {
        $this->requireCrear();
        $this->responder(fn (): array => ['id' => $this->service->confirmarFijo($this->idUsuario(), $_POST)]);
    }

    public function guardarFijoAjax(): void
    {
        $this->requireActualizar();
        $this->responder(function (): array {
            $this->service->guardarFijo($this->idUsuario(), $_POST);
            return [];
        });
    }

    public function eliminarFijoAjax(): void
    {
        $this->requireEliminar();
        $this->responder(function (): array {
            $this->service->eliminarFijo($this->idUsuario(), (int) ($_POST['id'] ?? 0), !empty($_POST['con_registros']));
            return [];
        });
    }

    public function incluirFijoAjax(): void
    {
        $this->requireActualizar();
        $this->responder(function (): array {
            $this->service->incluirFijo($this->idUsuario(), (int) ($_POST['id'] ?? 0));
            return [];
        });
    }

    public function terminarFijoAjax(): void
    {
        $this->requireActualizar();
        $this->responder(function (): array {
            $this->service->terminarFijo($this->idUsuario(), (int) ($_POST['id'] ?? 0), $_POST['desde'] ?? '');
            return [];
        });
    }

    public function reanudarFijoAjax(): void
    {
        $this->requireActualizar();
        $this->responder(function (): array {
            $this->service->reanudarFijo($this->idUsuario(), (int) ($_POST['id'] ?? 0));
            return [];
        });
    }

    public function guardarDeudaAjax(): void
    {
        $this->requireGuardar();
        if (!empty($_POST['ya_pago'])) {
            $this->requireCrear();   // además registra un pago
        }
        $this->responder(fn (): array => ['id' => $this->service->guardarDeuda($this->idUsuario(), $this->idEmpresa(), $_POST)]);
    }

    public function pagarDeudaAjax(): void
    {
        $this->requireCrear();
        $this->responder(fn (): array => ['id' => $this->service->pagarDeuda($this->idUsuario(), $this->idEmpresa(), $_POST)]);
    }

    public function eliminarDeudaAjax(): void
    {
        $this->requireEliminar();
        $this->responder(function (): array {
            $this->service->eliminarDeuda($this->idUsuario(), (int) ($_POST['id'] ?? 0));
            return [];
        });
    }

    public function guardarCuentasAjax(): void
    {
        $this->requireCrear();
        $this->requireActualizar();
        $this->responder(fn (): array => ['diferencia' => $this->service->guardarCuentas($this->idUsuario(), $this->idEmpresa(), $_POST, !empty($this->getPermisos()['eliminar']))]);
    }

    public function guardarReservaAjax(): void
    {
        $this->requireCrear();
        $this->responder(function (): array {
            $this->service->guardarReserva($this->idUsuario(), $_POST['reserva'] ?? '');
            return [];
        });
    }

    public function crearCategoriaAjax(): void
    {
        $this->requireCrear();
        $this->responder(fn (): array => ['id' => $this->service->crearCategoria($this->idUsuario(), $_POST), 'categorias' => $this->service->categorias($this->idUsuario())]);
    }

    public function personalizarCategoriasAjax(): void
    {
        $this->requireActualizar();
        $this->responder(function (): array {
            $this->service->personalizarCategorias($this->idUsuario(), $_POST['cambios'] ?? '');
            return ['categorias' => $this->service->categorias($this->idUsuario())];
        });
    }

    public function hacerFijoAjax(): void
    {
        $this->requireActualizar();
        $this->responder(function (): array {
            $this->service->hacerFijo($this->idUsuario(), (int) ($_POST['id'] ?? 0));
            return [];
        });
    }

    // ─── Recordatorios ─────────────────────────────────────────────────────

    public function guardarRecordatorioAjax(): void
    {
        $this->requireGuardar();
        $this->responder(fn (): array => ['id' => $this->service->guardarRecordatorio($this->idUsuario(), $this->idEmpresa(), $_POST)]);
    }

    public function recordatorioHechoAjax(): void
    {
        $this->requireCrear();
        $this->responder(function (): array {
            $this->service->recordatorioHecho($this->idUsuario(), $_POST);
            return [];
        });
    }

    public function posponerRecordatorioAjax(): void
    {
        $this->requireCrear();
        $this->responder(function (): array {
            $this->service->posponerRecordatorio($this->idUsuario(), $_POST);
            return [];
        });
    }

    public function eliminarRecordatorioAjax(): void
    {
        $this->requireEliminar();
        $this->responder(function (): array {
            $this->service->eliminarRecordatorio($this->idUsuario(), (int) ($_POST['id'] ?? 0));
            return [];
        });
    }

    /** Su propio correo: basta con poder ver el módulo, para que siempre pueda apagarlo. */
    public function avisoCorreoAjax(): void
    {
        $this->requireLeer();
        $this->responder(function (): array {
            $this->service->guardarAvisoCorreo($this->idUsuario(), !empty($_POST['activo']));
            return [];
        });
    }

    // ─── Enlaces e ideas ───────────────────────────────────────────────────

    public function mesAjax(): void
    {
        $this->requireLeer();
        $mes = (string) ($_GET['mes'] ?? '');
        $this->responder(fn (): array => $mes === '' ? ['rows' => $this->service->registradoDelMes($this->idUsuario())] : ['rows' => [], 'detalle' => $this->service->mesFuturo($this->idUsuario(), $mes)]);
    }

    public function porCobrarAjax(): void
    {
        $this->requireLeer();
        $this->responder(fn (): array => ['data' => $this->service->quienesDeben($this->idUsuario())]);
    }

    public function ideasAjax(): void
    {
        $this->requireLeer();
        $this->responder(fn (): array => ['data' => $this->service->ideas($this->idUsuario())]);
    }

    public function enlacesAjax(): void
    {
        $this->requireLeer();
        $this->responder(fn (): array => ['data' => $this->enlaces->configuracion($this->idUsuario())]);
    }

    /** Cómo quiere ver sus propios valores: basta con poder ver el módulo. */
    public function conIvaAjax(): void
    {
        $this->requireLeer();
        $this->responder(function (): array {
            $this->enlaces->guardarConIva($this->idUsuario(), !empty($_POST['activo']));
            return [];
        });
    }

    public function documentosAjax(): void
    {
        $this->requireLeer();
        $this->responder(fn (): array => ['rows' => $this->enlaces->documentos($this->idUsuario(), (string) ($_POST['tipo'] ?? ''), (int) ($_POST['id_empresa'] ?? 0), (string) ($_POST['b'] ?? ''), (string) ($_POST['mes'] ?? ''))]);
    }

    public function mesesDocumentosAjax(): void
    {
        $this->requireLeer();
        $de = [$this->idUsuario(), (string) ($_POST['tipo'] ?? ''), (int) ($_POST['id_empresa'] ?? 0)];
        $this->responder(fn (): array => ['rows' => $this->enlaces->mesesDocumentos(...$de), 'fijos' => $this->enlaces->fijos(...$de)]);
    }

    /** Acciones de escritura de los enlaces: todas exigen permiso de crear. */
    private function accionEnlace(callable $fn): void
    {
        $this->requireCrear();
        $this->responder(static function () use ($fn): array {
            $fn();
            return [];
        });
    }

    public function guardarEnlaceAjax(): void
    {
        $this->accionEnlace(fn () => $this->enlaces->guardarEnlace($this->idUsuario(), $_POST));
    }

    public function marcarDocumentoAjax(): void
    {
        $this->accionEnlace(fn () => $this->enlaces->marcarDocumento($this->idUsuario(), $_POST));
    }

    public function marcarMesAjax(): void
    {
        $this->accionEnlace(fn () => $this->enlaces->marcarMes($this->idUsuario(), $_POST));
    }

    public function fijarAjax(): void
    {
        $this->accionEnlace(fn () => $this->enlaces->fijar($this->idUsuario(), $_POST));
    }

    public function quitarFijoAjax(): void
    {
        $this->accionEnlace(fn () => $this->enlaces->quitarFijo($this->idUsuario(), $_POST));
    }

    public function rolCodigoAjax(): void
    {
        $this->accionEnlace(fn () => $this->enlaces->enviarCodigo($this->idUsuario(), $_POST['id_empleado'] ?? 0));
    }

    public function rolVerificarAjax(): void
    {
        $this->accionEnlace(fn () => $this->enlaces->verificarCodigo($this->idUsuario(), $_POST['id_empleado'] ?? 0, $_POST['codigo'] ?? ''));
    }

    public function rolSolicitarAjax(): void
    {
        $this->accionEnlace(fn () => $this->enlaces->solicitarEmpresa($this->idUsuario(), $_POST['id_empleado'] ?? 0));
    }

    public function rolDesdeAjax(): void
    {
        $this->accionEnlace(fn () => $this->enlaces->guardarRol($this->idUsuario(), $_POST['id_empleado'] ?? 0, $_POST['desde'] ?? ''));
    }

    public function rolQuitarAjax(): void
    {
        $this->accionEnlace(fn () => $this->enlaces->quitarRol($this->idUsuario(), $_POST['id_empleado'] ?? 0));
    }

    // ─── Exportar los movimientos ──────────────────────────────────────────

    private static function fila(array $r): array
    {
        return [
            'fecha'       => date('d-m-Y', strtotime($r['fecha'])),
            'tipo'        => self::TIPOS[$r['tipo']] ?? $r['tipo'],
            'categoria'   => (string) $r['categoria'],
            'descripcion' => (string) $r['descripcion'],
            'proviene'    => (string) $r['proviene'],
            'tarjeta'     => (string) $r['tarjeta'],
            'ingreso'     => $r['tipo'] === 'ingreso' ? (float) $r['monto'] : null,
            'salida'      => $r['tipo'] !== 'ingreso' ? (float) $r['monto'] : null,
        ];
    }

    /** @return array{0:list<array>, 1:array<string,string>} filas y filtros aplicados */
    private function datosExportar(): array
    {
        $filtros = [];
        if (preg_match('/^(\d{4})-(\d{2})$/', (string) ($_GET['mes'] ?? ''), $m)) {
            $filtros['Mes'] = $m[2] . '-' . $m[1];
        }
        if (isset(self::TIPOS[(string) ($_GET['tipo'] ?? '')])) {
            $filtros['Tipo'] = self::TIPOS[(string) $_GET['tipo']];
        }
        if (trim((string) ($_GET['b'] ?? '')) !== '') {
            $filtros['Búsqueda'] = trim((string) $_GET['b']);
        }
        return [array_map([self::class, 'fila'], $this->pedirListado(1, 0)['rows']), $filtros];
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        try {
            [$filas, $filtros] = $this->datosExportar();
            (new ReportService())->exportToExcel('Mis_finanzas', ['Fecha', 'Tipo', 'Categoría', 'Descripción', 'Proviene de', 'Tarjeta', 'Ingreso', 'Salida'],
                array_map('array_values', $filas), 'Movimientos', 'Mis Finanzas', $filtros, [7 => '#,##0.00', 8 => '#,##0.00']);
        } catch (\Throwable $e) {
            $this->registrarError($e);
            $this->json(['ok' => false, 'error' => 'No se pudo generar el Excel.'], 500);
        }
        exit;
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        try {
            $this->armarPdf()->output('Mis_finanzas_' . date('Ymd_His') . '.pdf', 'D');
        } catch (\Throwable $e) {
            $this->registrarError($e);
            $this->json(['ok' => false, 'error' => 'No se pudo generar el PDF.'], 500);
        }
        exit;
    }

    private function armarPdf(): \Spipu\Html2Pdf\Html2Pdf
    {
        [$filas, $filtros] = $this->datosExportar();
        $dinero = static fn (float $v): string => '$' . number_format($v, 2);
        $pt = 8.0;
        $cols = [];
        foreach (['fecha' => ['Fecha', 9], 'tipo' => ['Tipo', 11], 'categoria' => ['Categoría', 15], 'descripcion' => ['Descripción', 20], 'proviene' => ['Proviene de', 18],
            'tarjeta' => ['Tarjeta', 9], 'ingreso' => ['Ingreso', 9], 'salida' => ['Salida', 9]] as $k => [$lbl, $w]) {
            $num = in_array($k, ['ingreso', 'salida'], true);
            $c = ['lbl' => $lbl, 'w' => $w, 'cls' => $num ? 'text-end' : ''];
            $c['val'] = $num
                ? static fn (array $r): string => $r[$k] === null ? '' : $dinero($r[$k])
                : static fn (array $r): string => ReportePdf::texto($r[$k], ReportePdf::anchoPt($w, false), $pt);
            if ($num) {
                $c['tot'] = static fn (array $rs): float => (float) array_sum(array_column($rs, $k));
                $c['fmt'] = $dinero;
            }
            $cols[] = $c;
        }
        // Es un documento de la persona: sin nombre ni logo de la empresa.
        $cab = '<div class="header"><h2 style="margin:0;">Mis Finanzas</h2><div>Movimientos · generado el ' . date('d-m-Y H:i:s') . '</div></div>'
            . ($filtros ? ReportePdf::filtros($filtros) : '');
        $pdf = new \Spipu\Html2Pdf\Html2Pdf('P', 'A4', 'es');
        ReportePdf::escribir($pdf, $pt, $cab, $cols, $filas, 'TOTAL', 'Sin movimientos con estos filtros.');
        return $pdf;
    }
}
