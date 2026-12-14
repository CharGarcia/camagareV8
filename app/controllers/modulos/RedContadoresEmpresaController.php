<?php
declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\OrdenListado;
use App\Helpers\PreferenciasHelper;
use App\Helpers\RedContadores;
use App\Services\ErrorLogService;
use App\Services\modulos\RedEmpresaService;

/**
 * Red Contable — pantalla de la EMPRESA: activar la Red, elegir qué trabajos
 * delega y solicitar trabajos (con adjuntos y mensajes al supervisor de CMG).
 *
 * Activar y desactivar: solo niveles 2 y 3 (lo valida el Service).
 * Solicitudes: permisos del submódulo; sin acceso total, solo las propias (§6).
 *
 * Diseño: docs/diseno/red-contadores-fase1.md
 * Manual: docs/manual/modulos/red-contadores-empresa.md
 */
class RedContadoresEmpresaController extends BaseModuloController
{
    private RedEmpresaService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = RedEmpresaService::crear();
    }

    protected function getRutaModulo(): string
    {
        return RedContadores::RUTA_EMPRESA;
    }

    // ─── Listado ────────────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $perPage   = $this->porPagina();
        $prefs     = PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $orden     = OrdenListado::leer($prefs, 'fecha', 'DESC');
        $buscar    = trim((string) ($_GET['b'] ?? ''));
        $page      = max(1, (int) ($_GET['page'] ?? 1));

        $res = $this->service->getListado($idEmpresa, $this->idUsuarioFiltro(), $buscar, $page, $perPage, $orden);

        $this->viewWithLayout('layouts.main', 'modulos/red_contadores_empresa/index', [
            'titulo'      => 'Red Contable',
            'perm'        => $this->getPermisos(),
            'rutaModulo'  => $this->getRutaModulo(),
            'red'         => $this->service->getRed($idEmpresa),
            'esAdmin'     => (int) ($_SESSION['nivel'] ?? 1) >= 2,
            'rows'        => $res['rows'],
            'total'       => $res['total'],
            'page'        => $page,
            'perPage'     => $perPage,
            'totalPages'  => max(1, (int) ceil($res['total'] / $perPage)),
            'buscar'      => $buscar,
            'ordenJson'   => OrdenListado::aJson($orden),
            'ordenCadena' => OrdenListado::aCadena($orden),
            'vistaConfig' => $prefs,
        ]);
    }

    public function searchAjax(): void
    {
        $this->requireLeer();
        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $perPage   = $this->porPagina();
            $orden     = OrdenListado::leer(PreferenciasHelper::getPreferenciasVista($this->getRutaModulo()), 'fecha', 'DESC');
            $buscar    = trim((string) ($_GET['b'] ?? ''));
            $page      = max(1, (int) ($_GET['page'] ?? 1));

            $res   = $this->service->getListado($idEmpresa, $this->idUsuarioFiltro(), $buscar, $page, $perPage, $orden);
            $total = $res['total'];
            $pages = max(1, (int) ceil($total / $perPage));
            $from  = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
            $to    = $total > 0 ? min($page * $perPage, $total) : 0;

            $html = '';
            foreach ($res['rows'] as $r) {
                $html .= self::filaHtml($r);
            }
            if ($html === '') {
                $html = self::filaVacia($buscar !== '');
            }

            $qs = '?b=' . urlencode($buscar) . '&orden=' . urlencode(OrdenListado::aCadena($orden));
            $base = rtrim(BASE_URL, '/') . '/' . $this->getRutaModulo();
            $this->json([
                'ok'         => true,
                'rows'       => $html,
                'info'       => "{$from}-{$to}/{$total}",
                'pagination' => self::paginacionHtml($page, $pages),
                'pdf_url'    => $base . '/export-pdf' . $qs,
                'excel_url'  => $base . '/export-excel' . $qs,
            ]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo cargar el listado.']);
        }
    }

    // ─── Activar / desactivar la Red ────────────────────────────────────────────

    public function activarAjax(): void
    {
        $this->requireActualizar();
        try {
            $red = $this->service->activar(
                (int) $_SESSION['id_empresa'],
                (array) ($_POST['trabajos'] ?? []),
                !empty($_POST['acepta_terminos']),
                (string) ($_POST['terminos_version'] ?? ''),
                (int) $_SESSION['id_usuario'],
                (int) ($_SESSION['nivel'] ?? 1),
                $_SERVER['REMOTE_ADDR'] ?? null
            );
            $this->json(['ok' => true, 'mensaje' => 'La Red Contable quedó activa.', 'red' => self::redJs($red)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo guardar la configuración de la Red.']);
        }
    }

    public function desactivarAjax(): void
    {
        $this->requireActualizar();
        try {
            $abiertas = $this->service->desactivar((int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario'], (int) ($_SESSION['nivel'] ?? 1));
            $msg = 'La Red Contable quedó desactivada. Nadie de la Red puede entrar a esta empresa.';
            if ($abiertas > 0) {
                $msg .= ' Hay ' . $abiertas . ' solicitud(es) abierta(s): quedan en pausa hasta que vuelvas a activar la Red.';
            }
            $this->json(['ok' => true, 'mensaje' => $msg]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo desactivar la Red.']);
        }
    }

    // ─── Solicitudes ────────────────────────────────────────────────────────────

    public function getSolicitudAjax(): void
    {
        $this->requireLeer();
        $t = $this->service->getSolicitud((int) ($_GET['id'] ?? 0), (int) $_SESSION['id_empresa']);
        if ($t === null) {
            $this->json(['ok' => false, 'mensaje' => 'La solicitud no existe.']);
        }
        $this->requireRegistroPropio($t);
        $this->json(['ok' => true, 'solicitud' => self::solicitudJs($t)]);
    }

    public function guardarAjax(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        try {
            if ($id > 0) {
                $this->requireActualizar();
                $this->requireRegistroPropio($this->service->getSolicitud($id, $idEmpresa));
                $this->service->actualizarSolicitud($id, $idEmpresa, $_POST, $idUsuario);
                $mensaje = 'Solicitud actualizada.';
                $existia = false;
            } else {
                $this->requireCrear();
                $r = $this->service->crearSolicitud($idEmpresa, $_POST, self::archivosSubidos('adjuntos'), $_POST['token_guardado'] ?? null, $idUsuario);
                $id = $r['id'];
                $existia = $r['existia'];
                $mensaje = $existia
                    ? 'La solicitud ya estaba registrada; no se creó otra.'
                    : 'Solicitud enviada. El supervisor de CMG la revisará y te escribirá por «Mensajes» si necesita algo.';
            }
            $t = $this->service->getSolicitud($id, $idEmpresa);
            $this->json(['ok' => true, 'mensaje' => $mensaje, 'existia' => $existia, 'solicitud' => $t ? self::solicitudJs($t) : null]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo guardar la solicitud.']);
        }
    }

    public function cancelarAjax(): void
    {
        $this->requireActualizar();
        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        try {
            $this->requireRegistroPropio($this->service->getSolicitud($id, $idEmpresa));
            $this->service->cancelarSolicitud($id, $idEmpresa, (string) ($_POST['motivo'] ?? ''), (int) $_SESSION['id_usuario']);
            $this->json(['ok' => true, 'mensaje' => 'Solicitud cancelada.']);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo cancelar la solicitud.']);
        }
    }

    // ─── Adjuntos ───────────────────────────────────────────────────────────────

    public function agregarAdjuntosAjax(): void
    {
        $this->requireActualizar();
        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        try {
            $this->requireRegistroPropio($this->service->getSolicitud($id, $idEmpresa));
            $n = $this->service->agregarAdjuntos($id, $idEmpresa, self::archivosSubidos('adjuntos'), (int) $_SESSION['id_usuario']);
            $t = $this->service->getSolicitud($id, $idEmpresa);
            $this->json(['ok' => true, 'mensaje' => $n === 1 ? 'Archivo agregado.' : $n . ' archivos agregados.', 'solicitud' => self::solicitudJs($t)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudieron agregar los archivos.']);
        }
    }

    public function quitarAdjuntoAjax(): void
    {
        $this->requireActualizar();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        try {
            $adj = $this->service->getArchivoAdjunto((int) ($_POST['id_adjunto'] ?? 0), $idEmpresa);
            if ($adj !== null) {
                $this->requireRegistroPropio(['created_by' => $adj['tarea_created_by']]);
            }
            $idTarea = $this->service->quitarAdjunto((int) ($_POST['id_adjunto'] ?? 0), $idEmpresa, (int) $_SESSION['id_usuario']);
            $t = $this->service->getSolicitud($idTarea, $idEmpresa);
            $this->json(['ok' => true, 'mensaje' => 'Archivo quitado.', 'solicitud' => self::solicitudJs($t)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo quitar el archivo.']);
        }
    }

    public function descargarAdjunto(): void
    {
        $this->requireLeer();
        $adj = $this->service->getArchivoAdjunto((int) ($_GET['id'] ?? 0), (int) $_SESSION['id_empresa']);
        if ($adj === null) {
            http_response_code(404);
            echo 'El archivo no existe.';
            exit;
        }
        $this->requireRegistroPropio(['created_by' => $adj['tarea_created_by']]);

        $nombre = str_replace(['"', "\r", "\n"], '', $adj['nombre']);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $nombre . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
        header('Content-Length: ' . filesize($adj['ruta']));
        header('X-Content-Type-Options: nosniff');
        readfile($adj['ruta']);
        exit;
    }

    // ─── Mensajes ───────────────────────────────────────────────────────────────

    public function enviarMensajeAjax(): void
    {
        $this->requireLeer();
        $id = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        try {
            $this->requireRegistroPropio($this->service->getSolicitud($id, $idEmpresa));
            $mensajes = $this->service->enviarMensaje($id, $idEmpresa, (string) ($_POST['mensaje'] ?? ''), (int) $_SESSION['id_usuario']);
            $this->json(['ok' => true, 'mensajes' => self::mensajesJs($mensajes)]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo enviar el mensaje.']);
        }
    }

    // ─── Exportaciones ──────────────────────────────────────────────────────────

    // ─── Propuestas de cuenta de la Red (Cuentas para asientos) ─────────────────

    /** GET …/propuestasAjax?id=N — propuestas de cuenta de una solicitud de la empresa. */
    public function propuestasAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        try {
            $svc = \App\Services\modulos\RedPropuestaService::crear();
            // Quien decide propuestas (nivel 2/3 o el contador de la empresa) las ve aunque no haya creado la solicitud.
            if (!$svc->esDecisorEmpresa((int) $_SESSION['id_usuario'], $idEmpresa)) {
                $this->requireRegistroPropio($this->service->getSolicitud((int) ($_GET['id'] ?? 0), $idEmpresa));
            }
            $datos = $svc
                ->paraDecidir((int) $_SESSION['id_usuario'], (int) ($_GET['id'] ?? 0), 'empresa', $idEmpresa);
            $this->json(['ok' => true, 'datos' => $datos]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudieron cargar las propuestas.']);
        }
    }

    /**
     * POST …/decidirPropuestaAjax — aprobar, devolver o rechazar una propuesta de cuenta. Decide
     * un administrador (nivel 2/3) o el contador registrado de la empresa (lo valida el Service).
     */
    public function decidirPropuestaAjax(): void
    {
        $this->requireLeer();
        try {
            $r = \App\Services\modulos\RedPropuestaService::crear()->decidir((int) $_SESSION['id_usuario'], (int) ($_POST['id'] ?? 0),
                (string) ($_POST['decision'] ?? ''), (string) ($_POST['observacion'] ?? ''), 'empresa', (int) $_SESSION['id_empresa'],
                ['nombre' => (string) ($_POST['nombre'] ?? ''), 'codigo' => (string) ($_POST['codigo'] ?? '')]);
            $this->json(['ok' => true, 'mensaje' => $r['mensaje'], 'estado_tarea' => $r['estado_tarea']]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo guardar la decisión.']);
        }
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        try {
            $filas = array_map(static fn (array $r): array => array_values(self::filaExport($r)), $this->filasExport());
            (new \App\Services\ReportService())->exportToExcel(
                'RedContadores_Solicitudes_' . date('Ymd_His'),
                array_keys(self::filaExport([])),
                $filas,
                'Solicitudes',
                'Red Contable — Solicitudes'
            );
            exit;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar Excel.';
            exit;
        }
    }

    /** GET …/informeAjax?id=N — informe publicado de una Revisión contable (conclusión + observaciones aprobadas). */
    public function informeAjax(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $id = (int) ($_GET['id'] ?? 0);
        try {
            $this->requireRegistroPropio($this->service->getSolicitud($id, $idEmpresa));
            $inf = \App\Services\modulos\RedObservacionService::crear()->informeEmpresa($id, $idEmpresa);
            $this->json($inf === null
                ? ['ok' => false, 'mensaje' => 'El informe todavía no está publicado.']
                : ['ok' => true, 'informe' => $inf + ['url_pdf' => rtrim(BASE_URL, '/') . '/' . RedContadores::RUTA_EMPRESA . '/informePdf?id=' . $id]]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo cargar el informe.']);
        }
    }

    /** GET …/informePdf?id=N — el informe publicado en PDF (CMG_pdfDocumento). */
    public function informePdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $id = (int) ($_GET['id'] ?? 0);
        try {
            $this->requireRegistroPropio($this->service->getSolicitud($id, $idEmpresa));
            $inf = \App\Services\modulos\RedObservacionService::crear()->informeEmpresa($id, $idEmpresa);
            if ($inf === null) {
                $this->json(['ok' => false, 'mensaje' => 'El informe todavía no está publicado.']);
            }
            $empresa = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
            $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $br = static fn ($v): string => nl2br($e($v));
            $html = '<style>table{width:100%;border-collapse:collapse;font-family:Arial;font-size:8.5pt}'
                . 'th{background:#f2f2f2;border:1px solid #ccc;padding:4px;text-align:left}td{border:1px solid #ccc;padding:4px;vertical-align:top}'
                . 'h1{font-size:13pt;margin:0;text-align:center}h2{font-size:9.5pt;margin:2px 0 10px;text-align:center;color:#555}'
                . 'h3{font-size:10.5pt;margin:12px 0 4px}p{font-family:Arial;font-size:9pt;margin:0 0 6px}</style>'
                . '<page backtop="10mm" backbottom="12mm" backleft="12mm" backright="12mm">'
                . '<page_footer><p style="font-size:7pt;color:#777;text-align:center">Informe de revisión contable — Red Contable CaMaGaRe · Publicado el ' . $e($inf['publicado']) . ' · Página [[page_cu]]/[[page_nb]]</p></page_footer>'
                . '<h1>' . $e($empresa['nombre'] ?? '') . '</h1>'
                . '<h2>INFORME DE REVISIÓN CONTABLE N.º ' . (int) $inf['id'] . ' — ' . $e($inf['periodo']) . '</h2>'
                . '<h3>Conclusión</h3><p>' . $br($inf['conclusion']) . '</p>'
                . '<h3>Resumen</h3><table><tr>';
            foreach (RedContadores::OBS_TIPOS as $k => $txt) {
                $html .= '<td style="width:33%"><b>' . $e($txt) . ':</b> ' . (int) ($inf['por_tipo'][$k] ?? 0) . '</td>';
            }
            $html .= '</tr></table><h3>Observaciones</h3>';
            if ($inf['filas'] === []) {
                $html .= '<p>La revisión no dejó observaciones.</p>';
            } else {
                $html .= '<table><thead><tr><th style="width:5%">N.º</th><th style="width:12%">Tipo / importancia</th><th style="width:18%">Sobre</th>'
                    . '<th style="width:35%">Observación</th><th style="width:30%">Recomendación</th></tr></thead><tbody>';
                foreach ($inf['filas'] as $i => $o) {
                    $html .= '<tr><td style="width:5%">' . ($i + 1) . '</td><td style="width:12%">' . $e($o['tipo_txt']) . '<br>' . $e($o['importancia_txt']) . '</td>'
                        . '<td style="width:18%">' . $e($o['sobre']) . '</td><td style="width:35%">' . $br($o['hallazgo']) . '</td>'
                        . '<td style="width:30%">' . $br($o['recomendacion']) . '</td></tr>';
                }
                $html .= '</tbody></table>';
            }
            $html .= '<p style="font-size:7.5pt;color:#666;margin-top:10px">La revisión se hizo sobre la información contable registrada en CaMaGaRe para el periodo indicado, '
                . 'sin acceso a documentos físicos ni a terceros. Las observaciones son recomendaciones y no modifican la contabilidad de la empresa.</p></page>';

            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }
            $pdf = new \Spipu\Html2Pdf\Html2Pdf('P', 'A4', 'es');
            $pdf->writeHTML($html);
            $pdf->output('Informe_Revision_Contable_' . (int) $inf['id'] . '.pdf', 'D');
            exit;
        } catch (\Throwable $ex) {
            ErrorLogService::registrar($ex, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo generar el PDF del informe.']);
        }
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        try {
            $empresa = (new \App\models\Empresa())->getPorId((int) $_SESSION['id_empresa']) ?? [];
            $anchos  = ['N.º' => 6, 'Fecha' => 14, 'Trabajo' => 12, 'Título' => 28, 'Fecha límite' => 10, 'Estado' => 10, 'Avance' => 8, 'Solicitado por' => 12];
            $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

            $html = '<style>table{width:100%;border-collapse:collapse;font-family:Arial;font-size:7.5pt}'
                . 'th{background:#f2f2f2;border:1px solid #ccc;padding:3px;text-align:left}td{border:1px solid #ccc;padding:3px}'
                . 'h1{font-size:13pt;margin:0;text-align:center}h2{font-size:9pt;margin:2px 0 8px;text-align:center;color:#666}</style>'
                . '<page orientation="L" backtop="8mm" backbottom="8mm" backleft="8mm" backright="8mm">'
                . '<h1>' . $e($empresa['nombre'] ?? '') . '</h1><h2>RED CONTABLE — SOLICITUDES</h2><table><thead><tr>';
            foreach ($anchos as $tit => $w) {
                $html .= '<th style="width:' . $w . '%">' . $e($tit) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($this->filasExport() as $r) {
                $html .= '<tr>';
                $i = 0;
                foreach (self::filaExport($r) as $v) {
                    $html .= '<td style="width:' . array_values($anchos)[$i++] . '%">' . $e($v) . '</td>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table></page>';

            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }
            $pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
            $pdf->writeHTML($html);
            $pdf->output('RedContadores_Solicitudes_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar PDF.';
            exit;
        }
    }

    private function filasExport(): array
    {
        $orden = OrdenListado::leer(PreferenciasHelper::getPreferenciasVista($this->getRutaModulo()), 'fecha', 'DESC');
        return $this->service->getListado((int) $_SESSION['id_empresa'], $this->idUsuarioFiltro(), trim((string) ($_GET['b'] ?? '')), 1, 0, $orden)['rows'];
    }

    /** Una fila de PDF/Excel (claves = encabezados). Con [] devuelve solo las claves. */
    private static function filaExport(array $r): array
    {
        return [
            'N.º'            => isset($r['id']) ? '#' . $r['id'] : '',
            'Fecha'          => !empty($r['created_at']) ? date('d-m-Y H:i:s', strtotime((string) $r['created_at'])) : '',
            'Trabajo'        => isset($r['tipo']) ? trim(RedContadores::etiquetaTrabajo((string) $r['tipo']) . ' '
                                  . (($p = RedContadores::textoPeriodo($r['periodo_desde'] ?? null, $r['periodo_hasta'] ?? null)) !== '' ? '(' . $p . ')' : '')) : '',
            'Título'         => (string) ($r['titulo'] ?? ''),
            'Fecha límite'   => !empty($r['fecha_limite']) ? date('d-m-Y', strtotime((string) $r['fecha_limite'])) : '',
            'Estado'         => isset($r['estado']) ? RedContadores::etiquetaEstado((string) $r['estado']) : '',
            'Avance'         => isset($r['items_total']) ? (int) $r['items_aprobados'] . '/' . (int) $r['items_total'] : '',
            'Solicitado por' => (string) ($r['solicitante'] ?? ''),
        ];
    }

    // ─── Apoyo ──────────────────────────────────────────────────────────────────

    /** Registros propios (§6): sin acceso total solo ve sus solicitudes. */
    private function idUsuarioFiltro(): ?int
    {
        return empty($this->getPermisos()['todo']) ? (int) $_SESSION['id_usuario'] : null;
    }

    /**
     * $_FILES[$campo] (uno o varios) como lista de archivos sueltos. Ignora los
     * huecos vacíos que manda un input file sin selección.
     */
    private static function archivosSubidos(string $campo): array
    {
        $f = $_FILES[$campo] ?? null;
        if (!is_array($f) || !isset($f['name'])) {
            return [];
        }
        if (!is_array($f['name'])) {
            return (int) $f['error'] === UPLOAD_ERR_NO_FILE ? [] : [$f];
        }
        $out = [];
        foreach ($f['name'] as $i => $nombre) {
            if ((int) ($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = [
                'name'     => (string) $nombre,
                'tmp_name' => (string) $f['tmp_name'][$i],
                'size'     => (int) $f['size'][$i],
                'error'    => (int) $f['error'][$i],
            ];
        }
        return $out;
    }

    public static function redJs(?array $red): ?array
    {
        if ($red === null) {
            return null;
        }
        return [
            'activo'       => (bool) $red['activo'],
            'trabajos'     => array_values($red['trabajos']),
            'aceptado_por' => (string) ($red['aceptado_por_nombre'] ?? ''),
            'aceptado_at'  => !empty($red['aceptado_at']) ? date('d-m-Y H:i:s', strtotime((string) $red['aceptado_at'])) : '',
            'version'      => (string) $red['terminos_version'],
        ];
    }

    private static function solicitudJs(array $t): array
    {
        $base = rtrim(BASE_URL, '/') . '/' . RedContadores::RUTA_EMPRESA;
        return [
            'id'              => (int) $t['id'],
            'tipo'            => (string) $t['tipo'],
            'titulo'          => (string) $t['titulo'],
            'descripcion'     => (string) ($t['descripcion'] ?? ''),
            'fecha_limite'    => (string) ($t['fecha_limite'] ?? ''),
            'periodo_desde'   => (string) ($t['periodo_desde'] ?? ''),
            'periodo_hasta'   => (string) ($t['periodo_hasta'] ?? ''),
            'estado'          => (string) $t['estado'],
            'estado_badge'    => RedContadores::badgeEstado((string) $t['estado']),
            'editable'        => in_array($t['estado'], RedContadores::ESTADOS_CANCELABLES_EMPRESA, true),
            'abierta'         => in_array($t['estado'], RedContadores::ESTADOS_ABIERTOS, true),
            'motivo'          => (string) ($t['motivo'] ?? ''),
            'solicitante'     => (string) ($t['solicitante'] ?? ''),
            'creada'          => date('d-m-Y H:i:s', strtotime((string) $t['created_at'])),
            'items_total'     => (int) ($t['items_total'] ?? 0),
            'items_aprobados' => (int) ($t['items_aprobados'] ?? 0),
            'con_informe'     => (string) $t['tipo'] === 'revision_contable' && !empty($t['informe_publicado_at']),
            'adjuntos'        => array_map(static fn (array $a): array => [
                'id'     => (int) $a['id'],
                'nombre' => (string) $a['nombre'],
                'tamano' => (int) $a['tamano'],
                'subido' => trim((string) ($a['subido_por'] ?? '') . ' · ' . date('d-m-Y H:i:s', strtotime((string) $a['created_at'])), ' ·'),
                'url'    => $base . '/descargar-adjunto?id=' . (int) $a['id'],
            ], $t['adjuntos'] ?? []),
            'mensajes'        => self::mensajesJs($t['mensajes'] ?? []),
        ];
    }

    private static function mensajesJs(array $mensajes): array
    {
        return array_map(static fn (array $m): array => [
            'propio' => $m['autor'] === 'empresa',
            'autor'  => $m['autor'] === 'empresa' ? (string) ($m['nombre_autor'] ?? 'Empresa') : 'Supervisor CMG',
            'texto'  => (string) $m['mensaje'],
            'fecha'  => date('d-m-Y H:i:s', strtotime((string) $m['created_at'])),
        ], $mensajes);
    }

    // ─── Render de filas (carga inicial y searchAjax pintan lo mismo) ───────────

    public static function filaHtml(array $r): string
    {
        $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $id = (int) $r['id'];
        $total = (int) $r['items_total'];
        $aprob = (int) $r['items_aprobados'];
        $avance = $total > 0
            ? '<span class="small">' . $aprob . '/' . $total . '</span>'
            : '<span class="text-muted small">—</span>';
        $clip = (int) ($r['adjuntos'] ?? 0) > 0
            ? ' <i class="bi bi-paperclip text-muted" title="' . (int) $r['adjuntos'] . ' archivo(s)"></i>'
            : '';
        $anulada = $r['estado'] === 'cancelada' ? ' data-anulado="1"' : ' data-anulado="0"';

        return '<tr class="red-sol-row" role="button" tabindex="0" onclick="RCE_abrir(' . $id . ')"' . $anulada . '>'
            . '<td class="ps-3 text-nowrap" data-col="numero">#' . $id . '</td>'
            . '<td class="text-nowrap" data-col="fecha">' . $e(date('d-m-Y H:i:s', strtotime((string) $r['created_at']))) . '</td>'
            . '<td class="text-nowrap" data-col="tipo">' . $e(RedContadores::etiquetaTrabajo((string) $r['tipo']))
                . (($p = RedContadores::textoPeriodo($r['periodo_desde'] ?? null, $r['periodo_hasta'] ?? null)) !== '' ? '<div class="small text-muted">' . $e($p) . '</div>' : '') . '</td>'
            . '<td data-col="titulo" style="max-width:380px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">' . $e($r['titulo']) . $clip . '</td>'
            . '<td class="text-nowrap" data-col="fecha_limite">' . (!empty($r['fecha_limite']) ? $e(date('d-m-Y', strtotime((string) $r['fecha_limite']))) : '<span class="text-muted small">—</span>') . '</td>'
            . '<td class="text-nowrap" data-col="estado">' . RedContadores::badgeEstado((string) $r['estado']) . '</td>'
            . '<td class="text-center" data-col="avance">' . $avance . '</td>'
            . '<td class="pe-3 text-nowrap" data-col="solicitante">' . $e($r['solicitante'] ?? '') . '</td>'
            . '</tr>';
    }

    public static function filaVacia(bool $conBusqueda): string
    {
        $txt = $conBusqueda ? 'No se encontraron solicitudes.' : 'Todavía no hay solicitudes de trabajo.';
        return '<tr><td colspan="8" class="text-center py-5 text-muted"><i class="bi bi-people fs-3 d-block mb-2"></i>' . $txt . '</td></tr>';
    }

    public static function paginacionHtml(int $page, int $pages): string
    {
        return '<button type="button" class="btn btn-outline-secondary" ' . ($page <= 1 ? 'disabled' : '') . ' onclick="RCE_pagina(' . ($page - 1) . ')"><i class="bi bi-chevron-left"></i></button>'
            . '<button type="button" class="btn btn-outline-secondary" ' . ($page >= $pages ? 'disabled' : '') . ' onclick="RCE_pagina(' . ($page + 1) . ')"><i class="bi bi-chevron-right"></i></button>';
    }
}
