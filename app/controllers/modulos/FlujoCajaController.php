<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\ColumnasReporte;
use App\Services\modulos\FlujoCajaService;
use App\Services\modulos\ReportePersonalizacionService;
use App\repositories\modulos\FlujoCajaRepository;
use App\repositories\modulos\CuentasPorCobrarRepository;
use App\repositories\modulos\CuentasPorPagarRepository;
use App\repositories\modulos\RolPagoRepository;
use App\repositories\modulos\ControlBancarioRepository;

class FlujoCajaController extends BaseModuloController
{
    /** Única vista del reporte en App\Helpers\ColumnasReporte::CATALOGO. */
    private const VISTA = 'PERIODOS';

    private FlujoCajaService $service;

    protected function getRutaModulo(): string
    {
        return 'modulos/flujo-caja';
    }

    public function __construct()
    {
        parent::__construct();
        $this->service = new FlujoCajaService(
            new FlujoCajaRepository(),
            new CuentasPorCobrarRepository(),
            new CuentasPorPagarRepository(),
            new RolPagoRepository(),
            new ControlBancarioRepository()
        );
    }

    public function index(): void
    {
        $this->requireLeer();

        $this->viewWithLayout('layouts.main', 'modulos/flujo_caja/index', [
            'titulo' => 'Flujo de Caja',
            'perm' => $this->getPermisos(),
            'rutaModulo' => $this->getRutaModulo(),
            'fullWidth' => true,
            'base' => BASE_URL,
            // Columnas de la tabla según la personalización de la empresa (botón «Personalizar»):
            // todas las del catálogo, con `visible` y `defecto`.
            'columnasFlujo' => ReportePersonalizacionService::crear()
                ->pantallaJs((int) $_SESSION['id_empresa'], $this->getRutaModulo(), self::VISTA),
        ]);
    }

    private function getFiltros(): array
    {
        $hoy = date('Y-m-d');
        return [
            'desde' => trim($_REQUEST['desde'] ?? date('Y-m-d', strtotime($hoy . ' -30 days'))),
            'hasta' => trim($_REQUEST['hasta'] ?? date('Y-m-d', strtotime($hoy . ' +30 days'))),
            'agrupacion' => trim($_REQUEST['agrupacion'] ?? 'dia'),
        ];
    }

    /**
     * Columnas visibles en pantalla, Excel y PDF y orientación del PDF según la
     * personalización de la empresa (App\Helpers\ColumnasReporte). Sin personalizar:
     * pantalla y PDF con Período, Tipo, Entradas, Salidas y Saldo; Excel además con Neto.
     */
    private function columnasFlujo(): array
    {
        return ReportePersonalizacionService::crear()
            ->resolver((int) $_SESSION['id_empresa'], $this->getRutaModulo(), self::VISTA);
    }

    /** Etiqueta del período tal como se ve en pantalla: d-m-Y, o «Mes Año» al agrupar por mes. */
    private function etiquetaPeriodo(string $periodo, string $agrupacion): string
    {
        if ($agrupacion === 'mes') {
            $meses = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
            [$a, $m] = array_pad(explode('-', $periodo), 2, '01');
            return ($meses[(int) $m - 1] ?? $m) . ' ' . $a;
        }
        $ts = strtotime($periodo);
        return $ts ? date('d-m-Y', $ts) : $periodo;
    }

    /** Valores de una fila del flujo por clave de columna del catálogo. */
    private function valoresFila(array $p, string $agrupacion): array
    {
        return [
            'periodo'  => $this->etiquetaPeriodo((string) $p['periodo'], $agrupacion),
            'tipo'     => $p['real'] ? 'Real' : 'Proyectado',
            'entradas' => (float) $p['entradas'],
            'salidas'  => (float) $p['salidas'],
            'neto'     => round((float) $p['entradas'] - (float) $p['salidas'], 2),
            'saldo'    => (float) $p['saldo'],
        ];
    }

    public function getLineaTiempoAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $f = $this->getFiltros();

        try {
            $data = $this->service->getLineaTiempo($idEmpresa, $f['desde'], $f['hasta'], $f['agrupacion']);
            $this->json(['ok' => true] + $data);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $f = $this->getFiltros();
        $data = $this->service->getLineaTiempo($idEmpresa, $f['desde'], $f['hasta'], $f['agrupacion']);
        $columnas = $this->columnasFlujo()['excel'];

        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="flujo_caja_' . date('Ymd_His') . '.xls"');
        header('Cache-Control: max-age=0');
        echo "\xEF\xBB\xBF";

        $cab = [];
        foreach ($columnas as $col) {
            foreach ($col['excel'] as $t) {
                $cab[] = $t;
            }
        }
        echo implode("\t", $cab) . "\n";

        foreach ($data['periodos'] as $p) {
            $v = $this->valoresFila($p, $f['agrupacion']);
            $celdas = [];
            foreach ($columnas as $clave => $col) {
                $celdas[] = is_float($v[$clave])
                    ? number_format($v[$clave], 2, '.', '')
                    // El Excel conserva el período en AAAA-MM-DD (o AAAA-MM), como siempre.
                    : ($clave === 'periodo' ? (string) $p['periodo'] : $v[$clave]);
            }
            echo implode("\t", $celdas) . "\n";
        }
        exit;
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $f = $this->getFiltros();
        $data = $this->service->getLineaTiempo($idEmpresa, $f['desde'], $f['hasta'], $f['agrupacion']);
        $empresa = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];

        // Columnas y orientación según la personalización de la empresa (ColumnasReporte).
        $cfg        = $this->columnasFlujo();
        $columnas   = $cfg['pdf'];
        $horizontal = (bool) $cfg['horizontal'];
        $pesos = [];
        foreach ($columnas as $clave => $col) {
            $pesos[$clave] = (float) $col['ancho'];
        }
        $w = ColumnasReporte::anchosPdf($pesos);
        // Colores de siempre: entradas en verde, salidas en rojo, saldo negativo en rojo.
        $color = static fn (string $clave, float $valor): string => match (true) {
            $clave === 'entradas' => 'color:#198754;',
            $clave === 'salidas'  => 'color:#dc3545;',
            in_array($clave, ['saldo', 'neto'], true) && $valor < 0 => 'color:#dc3545;',
            default => '',
        };

        $cabecera = '';
        foreach ($columnas as $clave => $col) {
            $cls = ['der' => 'r', 'centro' => 'c'][$col['alinear']] ?? '';
            $cabecera .= '<th class="' . $cls . '" style="width:' . $w[$clave] . '%;">' . htmlspecialchars($col['corto']) . '</th>';
        }

        $filas = '';
        foreach ($data['periodos'] as $p) {
            $v = $this->valoresFila($p, $f['agrupacion']);
            $filas .= '<tr>';
            foreach ($columnas as $clave => $col) {
                $cls = ['der' => 'r', 'centro' => 'c'][$col['alinear']] ?? '';
                $estilo = 'width:' . $w[$clave] . '%;';
                if (is_float($v[$clave])) {
                    $txt = '$' . number_format($v[$clave], 2);
                    $estilo .= $color($clave, $v[$clave]);
                    if ($clave === 'saldo') {
                        $txt = '<strong>' . $txt . '</strong>';
                    }
                } else {
                    $txt = htmlspecialchars($v[$clave]);
                }
                $filas .= '<td class="' . $cls . '" style="' . $estilo . '">' . $txt . '</td>';
            }
            $filas .= '</tr>';
        }
        $conSaldo = isset($columnas['saldo']);

        ob_start(); ?>
        <style>
            table { width:100%; border-collapse:collapse; font-family:Arial,sans-serif; font-size:8pt; }
            th { background:#f2f2f2; border:1px solid #ccc; padding:4px; }
            td { border:1px solid #ccc; padding:4px; }
            .r { text-align:right; } .c { text-align:center; }
            .head { text-align:center; margin-bottom:10px; }
        </style>
        <div class="head">
            <h3><?= htmlspecialchars($empresa['nombre'] ?? '') ?></h3>
            <h4>Flujo de Caja (<?= htmlspecialchars(date('d-m-Y', strtotime($f['desde']) ?: time())) ?> al <?= htmlspecialchars(date('d-m-Y', strtotime($f['hasta']) ?: time())) ?>)</h4>
            <p style="font-size:8pt"><?php if ($conSaldo): ?>Saldo inicial: $<?= number_format($data['saldo_inicial'], 2) ?> — <?php endif; ?>Generado: <?= date('d-m-Y H:i:s') ?></p>
        </div>
        <table>
            <thead><tr><?= $cabecera ?></tr></thead>
            <tbody><?= $filas ?></tbody>
        </table>
        <?php
        $html = ob_get_clean();
        try {
            $pdf = new \Spipu\Html2Pdf\Html2Pdf($horizontal ? 'L' : 'P', 'A4', 'es');
            $pdf->writeHTML($html);
            $pdf->output('FlujoCaja_' . date('Ymd_His') . '.pdf', 'D');
        } catch (\Throwable $e) {
            echo 'Error al generar PDF: ' . $e->getMessage();
        }
        exit;
    }
}
