<?php
declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\ColumnasReporte;
use App\Rules\modulos\ActividadUbicacionRules;
use App\Services\ErrorLogService;
use App\Services\modulos\ReportePersonalizacionService;
use App\Services\modulos\ActividadUbicacionService;

/**
 * Recorrido de usuarios: dónde estaba cada usuario de la app móvil al registrar
 * sus acciones, en un mapa y en una lista en orden de hora.
 *
 * Registros propios (CLAUDE.md §6): con acceso total se elige cualquier usuario
 * de la empresa; sin acceso total solo se ve el recorrido propio.
 *
 * Columnas de pantalla, Excel y PDF: catálogo ColumnasReporte (botón «Personalizar»,
 * vista PARADAS), resueltas por empresa con ReportePersonalizacionService.
 *
 * Diseño: docs/diseno/recorrido-usuarios-app-movil.md
 * Manual: docs/manual/modulos/recorrido-usuarios.md
 */
class RecorridoUsuariosController extends BaseModuloController
{
    private ActividadUbicacionService $service;

    /** Única vista del reporte en ColumnasReporte::CATALOGO. */
    private const VISTA = 'PARADAS';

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
            'veTodos'     => $this->veTodos(),
            'maxDias'     => ActividadUbicacionRules::MAX_DIAS_RECORRIDO,
            'tipos'       => ActividadUbicacionService::TIPOS_FILTRO,
            'activa'      => $this->service->activa($idEmpresa),
            'acciones'    => ActividadUbicacionService::ACCIONES,
            'alertas'     => ActividadUbicacionService::ALERTAS,
            'motivos'     => ActividadUbicacionService::MOTIVOS,
            // Columnas de la tabla (todas, con `visible` según la personalización de la empresa).
            'columnas'    => ReportePersonalizacionService::crear()->pantallaJs($idEmpresa, $this->getRutaModulo(), self::VISTA),
            // Borde a borde, como los demás reportes (mapa y tabla lado a lado).
            'fullWidth'   => true,
        ]);
    }

    /**
     * GET ?usuario=&desde=&hasta=&tipo= → paradas y resumen. Con acceso total agrega
     * `usuarios` (quiénes tienen movimientos en el periodo); con usuario=0 solo eso.
     */
    public function recorridoAjax(): void
    {
        $this->requireLeer();
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            [$idUsuario, $desde, $hasta, $tipo] = $this->parametros(true);
            $out = ['ok' => true];
            if ($this->veTodos()) {
                $out['usuarios'] = $this->service->usuariosConMovimientos($idEmpresa, $desde, $hasta, $tipo);
            }
            if ($idUsuario > 0) {
                $out += $this->service->recorrido($idEmpresa, $idUsuario, $desde, $hasta, $tipo);
            }
            $this->json($out);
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
            [$titulo, $filasDatos] = $this->datosExportacion();
            $cols = $this->columnas()['excel'];
            $encabezados = [];
            foreach ($cols as $c) {
                array_push($encabezados, ...$c['excel']);
            }
            $filas = array_map(static fn (array $r): array => array_map(
                static fn (string $clave): string => (string) ($r[$clave] ?? ''),
                array_keys($cols)
            ), $filasDatos);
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
            [$titulo, $filas, $resumen, $filtros] = $this->datosExportacion();
            $idEmpresa  = (int) $_SESSION['id_empresa'];
            $empresa    = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
            $res        = $this->columnas();
            $columnas   = $res['pdf'];
            $horizontal = (bool) $res['horizontal'];
            $pt         = ColumnasReporte::fuentePdf(count($columnas), $horizontal, 7.5);
            // El width (%) se reparte entre las columnas visibles y va en cada th/td.
            $anchos = ColumnasReporte::anchosPdf(array_map(static fn (array $c): float => (float) $c['ancho'], $columnas));
            $cols = [];
            foreach ($columnas as $clave => $c) {
                $w = $anchos[$clave];
                $cols[] = [
                    'lbl' => $c['corto'], 'w' => $w, 'cls' => ColumnasReporte::claseAlinear($c['alinear']),
                    'val' => static fn (array $r): string => \App\Helpers\ReportePdf::texto(
                        (string) ($r[$clave] ?? ''), \App\Helpers\ReportePdf::anchoPt($w, $horizontal), $pt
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

            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf($horizontal ? 'L' : 'P', 'A4', 'es');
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

    /**
     * Paradas con ubicación en KML, para importarlas en Google My Maps. Cada punto lleva
     * las mismas columnas que el Excel: lo que «Personalizar» oculta ahí no sale aquí.
     */
    public function exportarKml(): void
    {
        $this->requireLeer();
        try {
            [$titulo, $filas] = $this->datosExportacion();
            $cols = $this->columnas()['excel'];
            unset($cols['coordenadas']); // ya van como posición del punto
            $puntos = [];
            foreach ($filas as $f) {
                if ($f['coordenadas'] === '') {
                    continue;
                }
                [$lat, $lon] = array_map('floatval', explode(',', $f['coordenadas']));
                $datos = [];
                foreach ($cols as $clave => $c) {
                    $datos[$c['titulo']] = (string) ($f[$clave] ?? '');
                }
                $puntos[] = [
                    'nombre' => $f['num'] . '. ' . substr($f['fecha'], 11, 5) . (isset($cols['accion']) ? ' ' . $f['accion'] : ''),
                    'dia'    => substr($f['fecha'], 0, 10),
                    'lat'    => $lat,
                    'lon'    => $lon,
                    'datos'  => $datos,
                ];
            }
            if ($puntos === []) {
                throw new \InvalidArgumentException('Ninguna parada del periodo tiene ubicación.');
            }
            $kml = ActividadUbicacionService::kml($titulo, $puntos);
            header('Content-Type: application/vnd.google-earth.kml+xml; charset=utf-8');
            header('Content-Disposition: attachment; filename="RecorridoUsuario_' . date('Ymd_His') . '.kml"');
            header('Content-Length: ' . strlen($kml));
            echo $kml;
            exit;
        } catch (\Throwable $e) {
            if (!$e instanceof \InvalidArgumentException) {
                ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            }
            $this->json(['error' => $e instanceof \InvalidArgumentException ? $e->getMessage() : 'No se pudo generar el archivo para Google My Maps.']);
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
     * mismo, pida lo que pida. Con $permiteTodos y acceso total, usuario 0 = todos.
     *
     * @return array{0:int, 1:string, 2:string, 3:string}
     */
    private function parametros(bool $permiteTodos = false): array
    {
        $idPropio  = (int) $_SESSION['id_usuario'];
        $idUsuario = (int) ($_GET['usuario'] ?? $idPropio);
        if (!$this->veTodos()) {
            $idUsuario = $idPropio;
        } elseif ($idUsuario <= 0 && !$permiteTodos) {
            throw new \InvalidArgumentException('Elige un usuario.');
        }
        $hoy   = date('Y-m-d');
        $desde = trim((string) ($_GET['desde'] ?? $hoy)) ?: $hoy;
        $hasta = trim((string) ($_GET['hasta'] ?? $desde)) ?: $desde;
        $tipo  = (string) ($_GET['tipo'] ?? '');
        // Un filtro oculto con «Personalizar» (empresa o usuario) no filtra: vuelve a su valor
        // por defecto aunque el navegador mande otro (p. ej. el favorito de la estrella).
        $tipo  = (string) ReportePersonalizacionService::crear()
            ->aplicarFiltrosOcultos((int) $_SESSION['id_empresa'], $this->getRutaModulo(), ['tipo' => $tipo])['tipo'];
        return [$idUsuario, $desde, $hasta, $tipo];
    }

    /** Columnas de la vista ya resueltas para la empresa (pantalla / excel / pdf + orientación). */
    private function columnas(): array
    {
        return ReportePersonalizacionService::crear()->resolver((int) $_SESSION['id_empresa'], $this->getRutaModulo(), self::VISTA);
    }

    /**
     * Filas de la lista para PDF, Excel y KML. ?paradas=2,5,9 (números de la lista) deja
     * solo las que el usuario marcó; vacío = todas. Cada fila lleva una celda por clave del catálogo
     * (ColumnasReporte, vista PARADAS); cada medio toma las columnas que le tocan.
     *
     * @return array{0:string, 1:array, 2:array, 3:array}
     */
    private function datosExportacion(): array
    {
        $idEmpresa = (int) $_SESSION['id_empresa'];
        [$idUsuario, $desde, $hasta, $tipo] = $this->parametros();
        $elegidas = array_values(array_filter(array_map('intval', explode(',', (string) ($_GET['paradas'] ?? '')))));
        $rec = $this->service->recorrido($idEmpresa, $idUsuario, $desde, $hasta, $tipo, $elegidas);

        $nombre = $this->service->nombreUsuario($idUsuario);
        $fmt = static fn (string $f): string => date('d-m-Y', strtotime($f));
        $periodo = $desde === $hasta ? $fmt($desde) : $fmt($desde) . ' al ' . $fmt($hasta);

        $filas = [];
        foreach ($rec['paradas'] as $p) {
            $alertas = array_map(static fn ($a) => ActividadUbicacionService::ALERTAS[$a] ?? $a, $p['alertas']);
            if ($p['latitud'] === null && $p['motivo']) {
                $alertas[] = ActividadUbicacionService::MOTIVOS[$p['motivo']] ?? $p['motivo'];
            }
            $filas[] = [
                'num'         => (string) $p['num'],
                'fecha'       => date('d-m-Y H:i:s', strtotime((string) $p['hora'])),
                'accion'      => ActividadUbicacionService::ACCIONES[$p['accion']] ?? $p['accion'],
                'documento'   => (string) $p['referencia'],
                'tercero'     => (string) ($p['tercero'] ?? ''),
                'coordenadas' => $p['latitud'] !== null ? number_format($p['latitud'], 6, '.', '') . ', ' . number_format($p['longitud'], 6, '.', '') : '',
                'precision'   => $p['precision_m'] !== null ? (string) round($p['precision_m']) : '',
                'distancia'   => $p['distancia_m'] !== null ? (string) $p['distancia_m'] : '',
                'alertas'     => implode(' · ', array_unique($alertas)),
            ];
        }

        $titulo  = 'Recorrido de ' . ($nombre !== '' ? $nombre : 'usuario') . ' — ' . $periodo
            . ($elegidas !== [] ? ' (paradas elegidas: ' . count($filas) . ')' : '');
        $filtros = [
            'Usuario' => $nombre,
            'Periodo' => $periodo,
            'Tipo'    => ActividadUbicacionService::TIPOS_FILTRO[$tipo] ?? ActividadUbicacionService::TIPOS_FILTRO[''],
        ];
        return [$titulo, $filas, $rec['resumen'], $filtros];
    }
}
