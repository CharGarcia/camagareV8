<?php
declare(strict_types=1);

namespace App\controllers\modulos;

use App\Services\ErrorLogService;
use App\Services\modulos\ActividadUbicacionService;

/**
 * Recorrido de usuarios: dónde estaba cada usuario de la app móvil al registrar
 * sus acciones, en un mapa y en una lista en orden de hora.
 *
 * Registros propios (CLAUDE.md §6): con acceso total se elige cualquier usuario
 * de la empresa; sin acceso total solo se ve el recorrido propio.
 *
 * Diseño: docs/diseno/recorrido-usuarios-app-movil.md
 * Manual: docs/manual/modulos/recorrido-usuarios.md
 */
class RecorridoUsuariosController extends BaseModuloController
{
    private ActividadUbicacionService $service;

    protected function getRutaModulo(): string
    {
        return ActividadUbicacionService::MODULO;
    }

    public function __construct()
    {
        parent::__construct();
        $this->service = ActividadUbicacionService::crear();
    }

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];

        $this->viewWithLayout('layouts.main', 'modulos/recorrido_usuarios/index', [
            'titulo'      => 'Recorrido de usuarios',
            'perm'        => $this->getPermisos(),
            'rutaModulo'  => $this->getRutaModulo(),
            'usuarios'    => $this->usuariosPermitidos($idEmpresa),
            'idUsuario'   => (int) $_SESSION['id_usuario'],
            'tipos'       => ActividadUbicacionService::TIPOS_FILTRO,
            'activa'      => $this->service->activa($idEmpresa),
            'acciones'    => ActividadUbicacionService::ACCIONES,
            'alertas'     => ActividadUbicacionService::ALERTAS,
            'motivos'     => ActividadUbicacionService::MOTIVOS,
        ]);
    }

    /** GET ?usuario=&desde=&hasta=&tipo= → paradas y resumen. */
    public function recorridoAjax(): void
    {
        $this->requireLeer();
        try {
            [$idUsuario, $desde, $hasta, $tipo] = $this->parametros();
            $this->json(['ok' => true] + $this->service->recorrido((int) $_SESSION['id_empresa'], $idUsuario, $desde, $hasta, $tipo));
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo cargar el recorrido.']);
        }
    }

    public function exportarExcel(): void
    {
        $this->requireLeer();
        try {
            [$titulo, $encabezados, $filas] = $this->datosExportacion();
            (new \App\Services\ReportService())->exportToExcel(
                'RecorridoUsuario_' . date('Ymd_His'),
                $encabezados,
                $filas,
                'Recorrido',
                $titulo
            );
            exit;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar Excel: ' . htmlspecialchars($e->getMessage());
            exit;
        }
    }

    public function exportarPdf(): void
    {
        $this->requireLeer();
        try {
            [$titulo, $encabezados, $filas, $resumen, $filtros] = $this->datosExportacion();
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $empresa   = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
            $pt        = 7.5;
            $anchos    = [11, 8, 21, 22, 13, 6, 7, 12]; // suman 100
            $cols = [];
            foreach ($encabezados as $i => $lbl) {
                $w = $anchos[$i];
                $cols[] = [
                    'lbl' => $lbl, 'w' => $w, 'cls' => in_array($i, [5, 6], true) ? 'text-end' : '',
                    'val' => static fn (array $r): string => \App\Helpers\ReportePdf::texto(
                        (string) ($r[$i] ?? ''), \App\Helpers\ReportePdf::anchoPt($w, true), $pt
                    ),
                ];
            }
            $cabecera = \App\Helpers\ReportePdf::encabezado($idEmpresa, (string) ($empresa['nombre'] ?? ''), $titulo)
                . \App\Helpers\ReportePdf::filtros($filtros)
                . \App\Helpers\ReportePdf::indicadores([
                    ['Paradas', (string) $resumen['paradas'], true],
                    ['Sin ubicación', (string) $resumen['sin_ubicacion']],
                    ['Lejos del cliente', (string) $resumen['lejos']],
                    ['Distancia aprox.', number_format((float) $resumen['distancia_km'], 1) . ' km'],
                ]);

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
            \App\Helpers\ReportePdf::escribir($html2pdf, $pt, $cabecera, $cols, $filas,
                'PARADAS (' . count($filas) . ')', 'Sin paradas en el periodo.');
            $html2pdf->output('RecorridoUsuario_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar PDF: ' . htmlspecialchars($e->getMessage());
            exit;
        }
    }

    /** ¿Ve a todos los usuarios de la empresa? (acceso total o nivel 3) */
    private function veTodos(): bool
    {
        return (int) ($_SESSION['nivel'] ?? 1) >= 3 || !empty($this->getPermisos()['todo']);
    }

    /** Usuarios que puede elegir en el filtro: todos, o solo él mismo. */
    private function usuariosPermitidos(int $idEmpresa): array
    {
        $idPropio = (int) $_SESSION['id_usuario'];
        $todos = $this->service->usuariosEmpresa($idEmpresa);
        if ($this->veTodos()) {
            return $todos;
        }
        $propio = array_values(array_filter($todos, static fn ($u) => (int) $u['id'] === $idPropio));
        return $propio ?: [['id' => $idPropio, 'nombre' => (string) ($_SESSION['nombre'] ?? 'Mi recorrido')]];
    }

    /**
     * Lee y valida los filtros. Sin acceso total el usuario queda fijo en él
     * mismo, pida lo que pida.
     *
     * @return array{0:int, 1:string, 2:string, 3:string}
     */
    private function parametros(): array
    {
        $idPropio  = (int) $_SESSION['id_usuario'];
        $idUsuario = (int) ($_GET['usuario'] ?? $idPropio);
        if (!$this->veTodos()) {
            $idUsuario = $idPropio;
        } elseif ($idUsuario <= 0) {
            throw new \InvalidArgumentException('Elige un usuario.');
        }
        $hoy   = date('Y-m-d');
        $desde = trim((string) ($_GET['desde'] ?? $hoy)) ?: $hoy;
        $hasta = trim((string) ($_GET['hasta'] ?? $desde)) ?: $desde;
        $tipo  = (string) ($_GET['tipo'] ?? '');
        return [$idUsuario, $desde, $hasta, $tipo];
    }

    /**
     * Filas de la lista para PDF y Excel (mismas columnas en los dos).
     *
     * @return array{0:string, 1:array, 2:array, 3:array, 4:array}
     */
    private function datosExportacion(): array
    {
        $idEmpresa = (int) $_SESSION['id_empresa'];
        [$idUsuario, $desde, $hasta, $tipo] = $this->parametros();
        $rec = $this->service->recorrido($idEmpresa, $idUsuario, $desde, $hasta, $tipo);

        $nombre = '';
        foreach ($this->usuariosPermitidos($idEmpresa) as $u) {
            if ((int) $u['id'] === $idUsuario) {
                $nombre = (string) $u['nombre'];
            }
        }
        $fmt = static fn (string $f): string => date('d-m-Y', strtotime($f));
        $periodo = $desde === $hasta ? $fmt($desde) : $fmt($desde) . ' al ' . $fmt($hasta);

        $encabezados = ['Fecha y hora', 'Acción', 'Documento', 'Cliente / proveedor', 'Coordenadas', 'Precisión (m)', 'Dist. cliente (m)', 'Alertas'];
        $filas = [];
        foreach ($rec['paradas'] as $p) {
            $alertas = array_map(static fn ($a) => ActividadUbicacionService::ALERTAS[$a] ?? $a, $p['alertas']);
            if ($p['latitud'] === null && $p['motivo']) {
                $alertas[] = ActividadUbicacionService::MOTIVOS[$p['motivo']] ?? $p['motivo'];
            }
            $filas[] = [
                date('d-m-Y H:i:s', strtotime((string) $p['hora'])),
                ActividadUbicacionService::ACCIONES[$p['accion']] ?? $p['accion'],
                $p['referencia'],
                (string) ($p['tercero'] ?? ''),
                $p['latitud'] !== null ? number_format($p['latitud'], 6, '.', '') . ', ' . number_format($p['longitud'], 6, '.', '') : '',
                $p['precision_m'] !== null ? (string) round($p['precision_m']) : '',
                $p['distancia_m'] !== null ? (string) $p['distancia_m'] : '',
                implode(' · ', array_unique($alertas)),
            ];
        }

        $titulo  = 'Recorrido de ' . ($nombre !== '' ? $nombre : 'usuario') . ' — ' . $periodo;
        $filtros = [
            'Usuario' => $nombre,
            'Periodo' => $periodo,
            'Tipo'    => ActividadUbicacionService::TIPOS_FILTRO[$tipo] ?? ActividadUbicacionService::TIPOS_FILTRO[''],
        ];
        return [$titulo, $encabezados, $filas, $rec['resumen'], $filtros];
    }
}
