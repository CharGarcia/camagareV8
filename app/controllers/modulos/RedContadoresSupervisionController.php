<?php
declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\OrdenListado;
use App\Helpers\PreferenciasHelper;
use App\Helpers\RedContadores;
use App\Services\ErrorLogService;
use App\controllers\RedContadoresController;
use App\Services\modulos\RedContadorService;
use App\Services\modulos\RedPagoService;
use App\Services\modulos\RedRevisionService;
use App\Services\modulos\RedSupervisionService;

/**
 * Red Contable — pantalla del SUPERVISOR de CMG.
 *
 * Dos bandejas con el mismo permiso:
 *  - index(): postulaciones y miembros (aprobar con un nivel, rechazar, suspender, reactivar,
 *    cambiar el nivel) — paso 3 del diseño.
 *  - tareas(): solicitudes de trabajo de las empresas (asignar miembro y revisor, acceso,
 *    mensajes con la empresa y con la Red, cancelar) — paso 4.
 *  - revisar(): registros de una tarea; el supervisor aprueba, devuelve o rechaza (tenga o
 *    no revisor, y con la última palabra sobre lo devuelto) — paso 7.
 *
 * Quién entra: permiso del submódulo EN la empresa administradora (CMG,
 * empresas.es_administradora_suscripciones). El nivel 3 entra siempre. Así, un usuario con
 * el permiso en otra empresa no ve la Red: los miembros son globales, no de su empresa.
 *
 * Diseño: docs/diseno/red-contadores-fase1.md
 * Manual: docs/manual/modulos/red-contadores-supervision.md
 */
class RedContadoresSupervisionController extends BaseModuloController
{
    /** Pestañas del listado: clave => [etiqueta, estados]. */
    public const VISTAS = [
        'postulaciones' => ['Postulaciones', ['postulante']],
        'miembros'      => ['Miembros',      ['aprobado', 'suspendido']],
        'rechazados'    => ['Rechazados',    ['rechazado']],
        'todos'         => ['Todos',         []],
    ];

    private RedContadorService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = RedContadorService::crear();
    }

    protected function getRutaModulo(): string
    {
        return RedContadores::RUTA_SUPERVISION;
    }

    // ─── Listado ────────────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->requireSupervisor();
        $perPage = $this->porPagina();
        $prefs   = PreferenciasHelper::getPreferenciasVista($this->getRutaModulo());
        $orden   = OrdenListado::leer($prefs, 'fecha', 'DESC');
        $vista   = self::vista((string) ($_GET['vista'] ?? 'postulaciones'));
        $buscar  = trim((string) ($_GET['b'] ?? ''));
        $page    = max(1, (int) ($_GET['page'] ?? 1));

        $res = $this->service->getListado(self::VISTAS[$vista][1], $buscar, $page, $perPage, $orden);

        $this->viewWithLayout('layouts.main', 'modulos/red_contadores_supervision/index', [
            'titulo'      => 'Supervisión de la Red Contable',
            'perm'        => $this->getPermisos(),
            'rutaModulo'  => $this->getRutaModulo(),
            'vista'       => $vista,
            'conteos'     => self::conteosVistas($this->service->contarPorEstado()),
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
        $this->requireSupervisor();
        try {
            $perPage = $this->porPagina();
            $orden   = OrdenListado::leer(PreferenciasHelper::getPreferenciasVista($this->getRutaModulo()), 'fecha', 'DESC');
            $vista   = self::vista((string) ($_GET['vista'] ?? 'postulaciones'));
            $buscar  = trim((string) ($_GET['b'] ?? ''));
            $page    = max(1, (int) ($_GET['page'] ?? 1));

            $res   = $this->service->getListado(self::VISTAS[$vista][1], $buscar, $page, $perPage, $orden);
            $total = $res['total'];
            $pages = max(1, (int) ceil($total / $perPage));
            $from  = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
            $to    = $total > 0 ? min($page * $perPage, $total) : 0;

            $html = '';
            foreach ($res['rows'] as $r) {
                $html .= self::filaHtml($r);
            }
            if ($html === '') {
                $html = self::filaVacia($vista, $buscar !== '');
            }

            $this->json([
                'ok'         => true,
                'rows'       => $html,
                'info'       => "{$from}-{$to}/{$total}",
                'pagination' => self::paginacionHtml($page, $pages),
                'conteos'    => self::conteosVistas($this->service->contarPorEstado()),
                'pdf_url'    => self::urlExport('export-pdf', $vista, $buscar, $orden),
                'excel_url'  => self::urlExport('export-excel', $vista, $buscar, $orden),
            ]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo cargar el listado.']);
        }
    }

    // ─── Ficha del postulante / miembro ─────────────────────────────────────────

    public function getMiembroAjax(): void
    {
        $this->requireSupervisor();
        $m = $this->service->getMiembro((int) ($_GET['id'] ?? 0));
        if ($m === null) {
            $this->json(['ok' => false, 'mensaje' => 'El registro no existe.']);
        }
        $this->json(['ok' => true, 'miembro' => self::miembroJs($m)]);
    }

    public function aprobarAjax(): void
    {
        $this->accion(function (int $id, int $u): string {
            $r = $this->service->aprobar($id, (string) ($_POST['nivel'] ?? ''), $u);
            $msg = $r['cuenta'] === 'nueva'
                ? 'Postulación aprobada. Se creó su cuenta de la Red'
                : 'Postulación aprobada. Se enlazó su usuario del sistema';
            return $msg . ($r['correo_enviado'] ? ' y se le envió un correo.' : '. No se pudo enviar el correo: avísale por otro medio.');
        });
    }

    public function rechazarAjax(): void
    {
        $this->accion(function (int $id, int $u): string {
            $enviado = $this->service->rechazar($id, (string) ($_POST['motivo'] ?? ''), $u);
            return 'Postulación rechazada.' . ($enviado ? ' Se le avisó por correo.' : '');
        });
    }

    public function suspenderAjax(): void
    {
        $this->accion(function (int $id, int $u): string {
            $this->service->suspender($id, (string) ($_POST['motivo'] ?? ''), $u);
            return 'Miembro suspendido. Ya no puede trabajar en la Red.';
        });
    }

    public function reactivarAjax(): void
    {
        $this->accion(function (int $id, int $u): string {
            $this->service->reactivar($id, $u);
            return 'Miembro reactivado.';
        });
    }

    public function nivelAjax(): void
    {
        $this->accion(function (int $id, int $u): string {
            $this->service->cambiarNivel($id, (string) ($_POST['nivel'] ?? ''), $u);
            return 'Nivel actualizado.';
        });
    }

    // ─── Exportaciones ──────────────────────────────────────────────────────────

    public function exportExcel(): void
    {
        $this->requireSupervisor();
        try {
            $vista = self::vista((string) ($_GET['vista'] ?? 'postulaciones'));
            $filas = array_map(static fn (array $r): array => array_values(self::filaExport($r)), $this->filasExport($vista));
            (new \App\Services\ReportService())->exportToExcel(
                'RedContadores_' . ucfirst($vista) . '_' . date('Ymd_His'),
                array_keys(self::filaExport([])),
                $filas,
                self::VISTAS[$vista][0],
                'Red Contable — ' . self::VISTAS[$vista][0]
            );
            exit;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar Excel.';
            exit;
        }
    }

    public function exportPdf(): void
    {
        $this->requireSupervisor();
        try {
            $vista  = self::vista((string) ($_GET['vista'] ?? 'postulaciones'));
            // Mismo orden que filaExport(): el ancho va por posición.
            $anchos = ['Fecha' => 9, 'Cédula' => 7, 'RUC' => 9, 'Nombres' => 13, 'Correo' => 14, 'Teléfono' => 7, 'Ciudad' => 7,
                       'Años exp.' => 4, 'Especialidades' => 8, 'Origen' => 5, 'Estado' => 5, 'Aspira a' => 4, 'Nivel' => 4, 'Aprobadas' => 4];
            $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

            $html = '<style>table{width:100%;border-collapse:collapse;font-family:Arial;font-size:7pt}'
                . 'th{background:#f2f2f2;border:1px solid #ccc;padding:3px;text-align:left}td{border:1px solid #ccc;padding:3px}'
                . 'h1{font-size:13pt;margin:0;text-align:center}h2{font-size:9pt;margin:2px 0 8px;text-align:center;color:#666}</style>'
                . '<page orientation="L" backtop="8mm" backbottom="8mm" backleft="8mm" backright="8mm">'
                . '<h1>Red Contable CaMaGaRe</h1><h2>' . $e(mb_strtoupper(self::VISTAS[$vista][0])) . '</h2><table><thead><tr>';
            foreach ($anchos as $tit => $w) {
                $html .= '<th style="width:' . $w . '%">' . $e($tit) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($this->filasExport($vista) as $r) {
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
            $pdf->output('RedContadores_' . ucfirst($vista) . '_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar PDF.';
            exit;
        }
    }

    // ═══ Solicitudes de trabajo (paso 4) ════════════════════════════════════════
    // Misma pantalla y mismo permiso; otra bandeja: /modulos/red-contadores-supervision/tareas

    /** Pestañas de la bandeja de solicitudes: clave => [etiqueta, estados]. */
    public const VISTAS_TAREAS = [
        'por_asignar' => ['Por asignar', ['solicitada']],
        'en_curso'    => ['En curso',    ['asignada', 'en_progreso', 'devuelta']],
        'por_revisar' => ['Por revisar', ['entregada', 'en_revision']],
        'cerradas'    => ['Cerradas',    ['aprobada', 'cancelada']],
        'todas'       => ['Todas',       []],
    ];

    /** Clave de preferencias (columnas, orden) de la bandeja de solicitudes. */
    public const PREF_TAREAS = 'red_contadores_supervision_tareas';

    public function tareas(): void
    {
        $this->requireSupervisor();
        $perPage = $this->porPagina();
        $prefs   = PreferenciasHelper::getPreferenciasVista(self::PREF_TAREAS);
        $orden   = OrdenListado::leer($prefs, 'fecha', 'DESC');
        $vista   = self::vistaTareas((string) ($_GET['vista'] ?? 'por_asignar'));
        $buscar  = trim((string) ($_GET['b'] ?? ''));
        $page    = max(1, (int) ($_GET['page'] ?? 1));

        $sup = RedSupervisionService::crear();
        $res = $sup->getListado(self::VISTAS_TAREAS[$vista][1], $buscar, $page, $perPage, $orden);

        $this->viewWithLayout('layouts.main', 'modulos/red_contadores_supervision/tareas', [
            'titulo'      => 'Solicitudes de la Red Contable',
            'perm'        => $this->getPermisos(),
            'rutaModulo'  => $this->getRutaModulo(),
            'vista'       => $vista,
            'conteos'     => self::conteosTareas($sup->contarPorEstado()),
            'rows'        => $res['rows'],
            'total'       => $res['total'],
            'page'        => $page,
            'perPage'     => $perPage,
            'totalPages'  => max(1, (int) ceil($res['total'] / $perPage)),
            'buscar'      => $buscar,
            'ordenJson'   => OrdenListado::aJson($orden),
            'vistaConfig' => $prefs,
        ]);
    }

    public function searchTareasAjax(): void
    {
        $this->requireSupervisor();
        try {
            $perPage = $this->porPagina();
            $orden   = OrdenListado::leer(PreferenciasHelper::getPreferenciasVista(self::PREF_TAREAS), 'fecha', 'DESC');
            $vista   = self::vistaTareas((string) ($_GET['vista'] ?? 'por_asignar'));
            $buscar  = trim((string) ($_GET['b'] ?? ''));
            $page    = max(1, (int) ($_GET['page'] ?? 1));

            $sup   = RedSupervisionService::crear();
            $res   = $sup->getListado(self::VISTAS_TAREAS[$vista][1], $buscar, $page, $perPage, $orden);
            $total = $res['total'];
            $pages = max(1, (int) ceil($total / $perPage));
            $from  = $total > 0 ? ($page - 1) * $perPage + 1 : 0;
            $to    = $total > 0 ? min($page * $perPage, $total) : 0;

            $html = '';
            foreach ($res['rows'] as $r) {
                $html .= self::filaTareaHtml($r);
            }
            if ($html === '') {
                $html = self::filaTareaVacia($vista, $buscar !== '');
            }
            $this->json([
                'ok'         => true,
                'rows'       => $html,
                'info'       => "{$from}-{$to}/{$total}",
                'pagination' => self::paginacionHtml($page, $pages, 'RCT_pagina'),
                'conteos'    => self::conteosTareas($sup->contarPorEstado()),
                'pdf_url'    => self::urlExportTareas('export-tareas-pdf', $vista, $buscar, $orden),
                'excel_url'  => self::urlExportTareas('export-tareas-excel', $vista, $buscar, $orden),
            ]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo cargar el listado.']);
        }
    }

    public function getTareaAjax(): void
    {
        $this->requireSupervisor();
        $t = RedSupervisionService::crear()->getTarea((int) ($_GET['id'] ?? 0));
        if ($t === null) {
            $this->json(['ok' => false, 'mensaje' => 'La solicitud no existe.']);
        }
        $t['conteo'] = RedRevisionService::crear()->contarItems((int) $t['id']);
        $this->json(['ok' => true, 'tarea' => self::tareaJs($t)]);
    }

    /** GET …/revisar?id=N — registros de la tarea, con la empresa real (solo el supervisor). */
    public function revisar(): void
    {
        $this->requireSupervisor();
        $idTarea = (int) ($_GET['id'] ?? 0);
        $t = RedSupervisionService::crear()->getTarea($idTarea);
        try {
            $rev = $t !== null ? RedRevisionService::crear()->getRevision((int) $_SESSION['id_usuario'], $idTarea, true) : null;
        } catch (\InvalidArgumentException $e) {
            $rev = null;
        }
        if ($rev === null) {
            http_response_code(404);
            $this->viewWithLayout('layouts.main', 'modulos/red_contadores_supervision/sin_acceso', [
                'titulo' => 'Revisión de la Red Contable', 'mensaje' => 'La solicitud no existe.', 'sinPista' => true,
            ]);
            return;
        }
        $aviso = $_SESSION['red_aviso'] ?? null;
        unset($_SESSION['red_aviso']);
        $this->viewWithLayout('layouts.main', 'modulos/red_contadores_supervision/revisar', [
            'titulo'       => 'Revisión #' . $idTarea,
            'perm'         => $this->getPermisos(),
            'rev'          => $rev,
            'empresa'      => (string) $t['empresa'],
            'aviso'        => $aviso,
            'urlResolver'  => rtrim(BASE_URL, '/') . '/' . RedContadores::RUTA_SUPERVISION . '/resolver-item',
            'urlVolver'    => rtrim(BASE_URL, '/') . '/' . RedContadores::RUTA_SUPERVISION . '/tareas?vista=por_revisar',
            'esSupervisor' => true,
        ]);
    }

    /** POST …/resolver-item — la decisión del supervisor sobre un registro. */
    public function resolverItem(): void
    {
        $this->requireSupervisor();
        $this->requireActualizar();
        $idTarea = (int) ($_POST['id_tarea'] ?? 0);
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $_SESSION['red_aviso'] = RedContadoresController::resolverDesdePost((int) $_SESSION['id_usuario'], true)['aviso'];
        }
        $this->redirect(rtrim(BASE_URL, '/') . '/' . RedContadores::RUTA_SUPERVISION . '/revisar?id=' . $idTarea);
    }

    public function asignarTareaAjax(): void
    {
        $this->accionTarea(function (RedSupervisionService $sup, int $id, int $u): string {
            $r = $sup->asignar(
                $id,
                (int) ($_POST['id_miembro'] ?? 0),
                (int) ($_POST['id_revisor'] ?? 0),
                (string) ($_POST['acceso_hasta'] ?? ''),
                (string) ($_POST['instrucciones'] ?? ''),
                $u,
                (string) ($_POST['valor_acordado'] ?? '')
            );
            return 'Asignación guardada.' . ($r['correos_enviados'] ? '' : ' No se pudo enviar el aviso por correo: avísale por otro medio.');
        });
    }

    public function mensajeTareaAjax(): void
    {
        $this->accionTarea(function (RedSupervisionService $sup, int $id, int $u): string {
            $sup->enviarMensaje($id, (string) ($_POST['canal'] ?? ''), (string) ($_POST['mensaje'] ?? ''), $u);
            return 'Mensaje enviado.';
        });
    }

    public function cancelarTareaAjax(): void
    {
        $this->accionTarea(function (RedSupervisionService $sup, int $id, int $u): string {
            $sup->cancelar($id, (string) ($_POST['motivo'] ?? ''), $u);
            return 'Solicitud cancelada. La Red ya no puede entrar por ella.';
        });
    }

    /** Toma la foto de los hallazgos de Auditoría Contable del periodo (Revisión contable). */
    public function hallazgosTareaAjax(): void
    {
        $this->accionTarea(function (RedSupervisionService $sup, int $id, int $u): string {
            $t = $sup->actualizarHallazgos($id, $u);
            return $t['total'] === 0
                ? 'Hallazgos actualizados: Auditoría Contable no encontró nada en el periodo.'
                : 'Hallazgos actualizados: ' . $t['total'] . ' en el periodo' . ($t['truncado'] ? ' (la Red ve los primeros ' . RedContadores::FOTO_MAX_HALLAZGOS . ').' : '.');
        });
    }

    /** GET …/observacionesTareaAjax?id=N — observaciones, conclusión e informe de una Revisión contable. */
    public function observacionesTareaAjax(): void
    {
        $this->requireSupervisor();
        try {
            $this->json(['ok' => true, 'datos' => \App\Services\modulos\RedObservacionService::crear()->paraSupervisor((int) ($_GET['id'] ?? 0))]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudieron cargar las observaciones.']);
        }
    }

    /**
     * POST …/observacionAccionAjax — el supervisor decide una observación (id, decision, observacion),
     * termina la revisión (accion=terminar) o publica el informe (accion=publicar). Con id_tarea.
     */
    public function observacionAccionAjax(): void
    {
        $this->requireSupervisor();
        $this->requireActualizar();
        $svc = \App\Services\modulos\RedObservacionService::crear();
        $u = (int) $_SESSION['id_usuario'];
        $idTarea = (int) ($_POST['id_tarea'] ?? 0);
        try {
            switch ((string) ($_POST['accion'] ?? '')) {
                case 'decidir':
                    $r = $svc->decidir($u, (int) ($_POST['id'] ?? 0), (string) ($_POST['decision'] ?? ''), (string) ($_POST['observacion'] ?? ''), 'supervisor');
                    $mensaje = ['aprobada' => 'Observación aprobada.', 'devuelta' => 'Observación devuelta para corregir.',
                                'descartada' => 'Observación descartada.'][$r['estado']]
                        . ($r['estado_tarea'] === 'aprobada' ? ' La revisión quedó aprobada: ya puedes publicar el informe.' : '');
                    break;
                case 'terminar':
                    $svc->terminarRevision($u, $idTarea, 'supervisor');
                    $mensaje = 'Revisión terminada: ya puedes publicar el informe.';
                    break;
                case 'publicar':
                    $svc->publicarInforme($u, $idTarea);
                    $mensaje = 'Informe publicado: la empresa ya lo ve en su solicitud y se le dejó un mensaje.';
                    break;
                default:
                    throw new \InvalidArgumentException('Acción no válida.');
            }
            $t = RedSupervisionService::crear()->getTarea($idTarea);
            $this->json(['ok' => true, 'mensaje' => $mensaje, 'tarea' => $t ? self::tareaJs($t) : null]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo completar la acción.']);
        }
    }

    /** GET …/propuestasTareaAjax?id=N — propuestas de cuenta de la tarea (el supervisor decide todas). */
    public function propuestasTareaAjax(): void
    {
        $this->requireSupervisor();
        try {
            $datos = \App\Services\modulos\RedPropuestaService::crear()
                ->paraDecidir((int) $_SESSION['id_usuario'], (int) ($_GET['id'] ?? 0), 'supervisor');
            $this->json(['ok' => true, 'datos' => $datos]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudieron cargar las propuestas.']);
        }
    }

    /** POST …/decidirPropuestaAjax — el supervisor aprueba, devuelve o rechaza una propuesta. */
    public function decidirPropuestaAjax(): void
    {
        $this->requireSupervisor();
        $this->requireActualizar();
        try {
            $r = \App\Services\modulos\RedPropuestaService::crear()->decidir((int) $_SESSION['id_usuario'], (int) ($_POST['id'] ?? 0),
                (string) ($_POST['decision'] ?? ''), (string) ($_POST['observacion'] ?? ''), 'supervisor', null,
                ['nombre' => (string) ($_POST['nombre'] ?? ''), 'codigo' => (string) ($_POST['codigo'] ?? '')]);
            $this->json(['ok' => true, 'mensaje' => $r['mensaje'], 'estado_tarea' => $r['estado_tarea']]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo guardar la decisión.']);
        }
    }

    /** Ensaya (sin grabar) los documentos sin asiento del periodo y guarda la foto en la tarea. */
    public function diagnosticoTareaAjax(): void
    {
        $this->accionTarea(function (RedSupervisionService $sup, int $id, int $u): string {
            $t = $sup->actualizarDiagnostico($id, $u);
            if ($t['pendientes'] === 0) {
                return 'Diagnóstico actualizado: el periodo no tiene documentos sin asiento.';
            }
            return 'Diagnóstico actualizado: ' . $t['pendientes'] . ' documento(s) sin asiento, '
                . $t['generables'] . ' se generarían ya y ' . $t['huecos'] . ' cuenta(s) por definir.'
                . ($t['truncado'] ? ' Se ensayó solo una parte (son muchos): vuelve a diagnosticar después de corregir.' : '');
        });
    }

    public function descargarAdjunto(): void
    {
        $this->requireSupervisor();
        $adj = RedSupervisionService::crear()->getArchivoAdjunto((int) ($_GET['id'] ?? 0));
        if ($adj === null) {
            http_response_code(404);
            echo 'El archivo no existe.';
            exit;
        }
        $nombre = str_replace(['"', "\r", "\n"], '', $adj['nombre']);
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $nombre . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
        header('Content-Length: ' . filesize($adj['ruta']));
        header('X-Content-Type-Options: nosniff');
        readfile($adj['ruta']);
        exit;
    }

    public function exportTareasExcel(): void
    {
        $this->requireSupervisor();
        try {
            $vista = self::vistaTareas((string) ($_GET['vista'] ?? 'por_asignar'));
            $filas = array_map(static fn (array $r): array => array_values(self::filaTareaExport($r)), $this->filasExportTareas($vista));
            (new \App\Services\ReportService())->exportToExcel(
                'RedContable_Solicitudes_' . date('Ymd_His'),
                array_keys(self::filaTareaExport([])),
                $filas,
                self::VISTAS_TAREAS[$vista][0],
                'Red Contable — Solicitudes ' . mb_strtolower(self::VISTAS_TAREAS[$vista][0])
            );
            exit;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar Excel.';
            exit;
        }
    }

    public function exportTareasPdf(): void
    {
        $this->requireSupervisor();
        try {
            $vista  = self::vistaTareas((string) ($_GET['vista'] ?? 'por_asignar'));
            $anchos = ['N.º' => 4, 'Fecha' => 10, 'Empresa' => 15, 'Seudónimo' => 7, 'Trabajo' => 8, 'Título' => 17,
                       'Fecha límite' => 7, 'Estado' => 7, 'Miembro' => 12, 'Revisor' => 9, 'Avance' => 4];
            $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $html = '<style>table{width:100%;border-collapse:collapse;font-family:Arial;font-size:7pt}'
                . 'th{background:#f2f2f2;border:1px solid #ccc;padding:3px;text-align:left}td{border:1px solid #ccc;padding:3px}'
                . 'h1{font-size:13pt;margin:0;text-align:center}h2{font-size:9pt;margin:2px 0 8px;text-align:center;color:#666}</style>'
                . '<page orientation="L" backtop="8mm" backbottom="8mm" backleft="8mm" backright="8mm">'
                . '<h1>Red Contable CaMaGaRe</h1><h2>SOLICITUDES — ' . $e(mb_strtoupper(self::VISTAS_TAREAS[$vista][0])) . '</h2><table><thead><tr>';
            foreach ($anchos as $tit => $w) {
                $html .= '<th style="width:' . $w . '%">' . $e($tit) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            $ws = array_values($anchos);
            foreach ($this->filasExportTareas($vista) as $r) {
                $html .= '<tr>';
                $i = 0;
                foreach (self::filaTareaExport($r) as $v) {
                    $html .= '<td style="width:' . $ws[$i++] . '%">' . $e($v) . '</td>';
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
            $pdf->output('RedContable_Solicitudes_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar PDF.';
            exit;
        }
    }

    /** Escritura sobre una solicitud: permiso, id, mensajes y errores; devuelve la ficha fresca. */
    private function accionTarea(callable $fn): void
    {
        $this->requireSupervisor();
        $this->requireActualizar();
        try {
            $sup = RedSupervisionService::crear();
            $id = (int) ($_POST['id'] ?? 0);
            $mensaje = $fn($sup, $id, (int) $_SESSION['id_usuario']);
            $t = $sup->getTarea($id);
            $this->json(['ok' => true, 'mensaje' => $mensaje, 'tarea' => $t ? self::tareaJs($t) : null]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'accionTarea']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo completar la acción.']);
        }
    }

    private function filasExportTareas(string $vista): array
    {
        $orden = OrdenListado::leer(PreferenciasHelper::getPreferenciasVista(self::PREF_TAREAS), 'fecha', 'DESC');
        return RedSupervisionService::crear()->getListado(self::VISTAS_TAREAS[$vista][1], trim((string) ($_GET['b'] ?? '')), 1, 0, $orden)['rows'];
    }

    /** «Tomado el 13-12-2026 10:20:00: 4 sin asiento, 1 se generaría, 2 cuentas por definir». */
    private static function textoDiagnostico(array $t): string
    {
        if (empty($t['diagnostico_at'])) {
            return '';
        }
        $foto = json_decode((string) ($t['diagnostico'] ?? ''), true);
        $tot = is_array($foto) ? ($foto['totales'] ?? []) : [];
        return 'Tomado el ' . date('d-m-Y H:i:s', strtotime((string) $t['diagnostico_at'])) . ': '
            . (int) ($tot['pendientes'] ?? 0) . ' sin asiento, ' . (int) ($tot['generables'] ?? 0) . ' se generarían ya, '
            . (int) ($tot['huecos'] ?? 0) . ' cuenta(s) por definir' . (!empty($tot['truncado']) ? ' (ensayo parcial)' : '') . '.';
    }

    private static function textoHallazgos(array $t): string
    {
        if (empty($t['hallazgos_at'])) {
            return '';
        }
        $foto = json_decode((string) ($t['hallazgos'] ?? ''), true);
        return 'Tomada el ' . date('d-m-Y H:i:s', strtotime((string) $t['hallazgos_at'])) . ': '
            . (int) (is_array($foto) ? ($foto['total'] ?? 0) : 0) . ' hallazgo(s) de Auditoría Contable en el periodo.';
    }

    public static function vistaTareas(string $v): string
    {
        return isset(self::VISTAS_TAREAS[$v]) ? $v : 'por_asignar';
    }

    /** @return array<string,int> vista => cantidad */
    public static function conteosTareas(array $porEstado): array
    {
        $out = [];
        foreach (self::VISTAS_TAREAS as $clave => [, $estados]) {
            $out[$clave] = $estados === []
                ? array_sum($porEstado)
                : array_sum(array_map(static fn (string $e): int => (int) ($porEstado[$e] ?? 0), $estados));
        }
        return $out;
    }

    // ─── Conteo para el pago (fase 2, paso 7) ──────────────────────────────────

    /** Clave de preferencias (columnas, orden) del conteo para pago. */
    public const PREF_PAGOS = 'red_contadores_supervision_pagos';

    /** Columnas del conteo: clave data-col => título. Pantalla, Excel y PDF salen de aquí. */
    public const COLUMNAS_PAGOS = [
        'nombres'       => 'Miembro',
        'cedula'        => 'Cédula',
        'nivel'         => 'Nivel',
        'terminados'    => 'Trabajos terminados',
        'valor'         => 'Valor acordado',
        'propuestas'    => 'Propuestas aprobadas',
        'observaciones' => 'Observaciones aprobadas',
        'revisados'     => 'Trabajos revisados',
        'transacciones' => 'Transacciones aprobadas',
    ];

    /** GET …/pagos?desde=&hasta=&b=&page= — lo aprobado de cada miembro en el periodo. */
    public function pagos(): void
    {
        $this->requireSupervisor();
        $perPage = $this->porPagina();
        $prefs   = PreferenciasHelper::getPreferenciasVista(self::PREF_PAGOS);
        $orden   = OrdenListado::leer($prefs, 'nombres', 'ASC');
        $buscar  = trim((string) ($_GET['b'] ?? ''));
        $page    = max(1, (int) ($_GET['page'] ?? 1));
        $error   = '';
        try {
            [$desde, $hasta] = RedPagoService::periodo($_GET['desde'] ?? null, $_GET['hasta'] ?? null);
        } catch (\InvalidArgumentException $e) {
            $error = $e->getMessage();
            [$desde, $hasta] = RedPagoService::periodo(null, null);
        }
        $res = RedPagoService::crear()->resumen($desde, $hasta, $buscar, $page, $perPage, $orden);

        $this->viewWithLayout('layouts.main', 'modulos/red_contadores_supervision/pagos', [
            'titulo'      => 'Conteo para pago de la Red Contable',
            'perm'        => $this->getPermisos(),
            'rutaModulo'  => $this->getRutaModulo(),
            'desde'       => $desde,
            'hasta'       => $hasta,
            'error'       => $error,
            'rows'        => $res['rows'],
            'totales'     => $res['totales'],
            'total'       => $res['total'],
            'page'        => $page,
            'perPage'     => $perPage,
            'totalPages'  => max(1, (int) ceil($res['total'] / $perPage)),
            'buscar'      => $buscar,
            'orden'       => $orden,
            'ordenJson'   => OrdenListado::aJson($orden),
            'vistaConfig' => $prefs,
        ]);
    }

    /** GET …/pagosDetalleAjax?id=N&desde=&hasta= — los trabajos de un miembro que cuentan en el periodo. */
    public function pagosDetalleAjax(): void
    {
        $this->requireSupervisor();
        try {
            $this->json(['ok' => true, 'datos' => RedPagoService::crear()->detalle(
                (int) ($_GET['id'] ?? 0), (string) ($_GET['desde'] ?? ''), (string) ($_GET['hasta'] ?? ''))]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo cargar el detalle.']);
        }
    }

    public function exportPagosExcel(): void
    {
        $this->requireSupervisor();
        try {
            [$desde, $hasta, $rows, $tot] = $this->filasExportPagos();
            $filas = array_map(static fn (array $r): array => array_values(self::filaPagoExport($r)), $rows);
            $filas[] = array_values(self::filaPagoExport(['nombres' => 'TOTAL'] + $tot));
            (new \App\Services\ReportService())->exportToExcel(
                'RedContable_ConteoPago_' . str_replace('-', '', $desde) . '_' . str_replace('-', '', $hasta),
                array_values(self::COLUMNAS_PAGOS),
                $filas,
                'Conteo para pago',
                'Red Contable — Conteo para pago del ' . RedContadores::textoPeriodo($desde, $hasta)
            );
            exit;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar Excel.';
            exit;
        }
    }

    public function exportPagosPdf(): void
    {
        $this->requireSupervisor();
        try {
            [$desde, $hasta, $rows, $tot] = $this->filasExportPagos();
            $anchos = ['nombres' => 22, 'cedula' => 10, 'nivel' => 10, 'terminados' => 9, 'valor' => 10, 'propuestas' => 10,
                       'observaciones' => 10, 'revisados' => 9, 'transacciones' => 10];
            $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $html = '<style>table{width:100%;border-collapse:collapse;font-family:Arial;font-size:7.5pt}'
                . 'th{background:#f2f2f2;border:1px solid #ccc;padding:3px;text-align:left}td{border:1px solid #ccc;padding:3px}'
                . 'h1{font-size:13pt;margin:0;text-align:center}h2{font-size:9pt;margin:2px 0 8px;text-align:center;color:#666}</style>'
                . '<page orientation="L" backtop="8mm" backbottom="8mm" backleft="8mm" backright="8mm">'
                . '<h1>Red Contable CaMaGaRe</h1><h2>CONTEO PARA PAGO — ' . $e(RedContadores::textoPeriodo($desde, $hasta)) . '</h2><table><thead><tr>';
            foreach (self::COLUMNAS_PAGOS as $k => $tit) {
                $html .= '<th style="width:' . $anchos[$k] . '%">' . $e($tit) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            $fila = function (array $r, bool $negrita) use ($anchos, $e): string {
                $h = '<tr>';
                foreach (self::filaPagoExport($r) as $k => $v) {
                    $h .= '<td style="width:' . $anchos[$k] . '%;' . ($k === 'nombres' || $k === 'cedula' || $k === 'nivel' ? '' : 'text-align:right;')
                        . ($negrita ? 'font-weight:bold;' : '') . '">' . $e($v) . '</td>';
                }
                return $h . '</tr>';
            };
            foreach ($rows as $r) {
                $html .= $fila($r, false);
            }
            $html .= $fila(['nombres' => 'TOTAL'] + $tot, true) . '</tbody></table></page>';
            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) {
                require_once $autoload;
            }
            $pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
            $pdf->writeHTML($html);
            $pdf->output('RedContable_ConteoPago_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            header('Content-Type: text/html; charset=utf-8');
            echo 'Error al generar PDF.';
            exit;
        }
    }

    /** @return array{0:string,1:string,2:array,3:array} desde, hasta, filas (sin paginar), totales */
    private function filasExportPagos(): array
    {
        [$desde, $hasta] = RedPagoService::periodo($_GET['desde'] ?? null, $_GET['hasta'] ?? null);
        // leer() toma primero ?orden= (enlace de exportación) y si no, la preferencia guardada.
        $orden = OrdenListado::leer(PreferenciasHelper::getPreferenciasVista(self::PREF_PAGOS), 'nombres', 'ASC');
        $res = RedPagoService::crear()->resumen($desde, $hasta, trim((string) ($_GET['b'] ?? '')), 1, 0, $orden);
        return [$desde, $hasta, $res['rows'], $res['totales']];
    }

    /** Una fila del conteo en el orden de COLUMNAS_PAGOS (pantalla, Excel y PDF). */
    public static function filaPagoExport(array $r): array
    {
        return [
            'nombres'       => (string) ($r['nombres'] ?? ''),
            'cedula'        => (string) ($r['cedula'] ?? ''),
            'nivel'         => isset($r['nivel']) ? RedContadores::etiquetaNivel((string) $r['nivel']) : '',
            'terminados'    => (string) (int) ($r['terminados'] ?? 0),
            'valor'         => number_format((float) ($r['valor'] ?? 0), 2, '.', ''),
            'propuestas'    => (string) (int) ($r['propuestas'] ?? 0),
            'observaciones' => (string) (int) ($r['observaciones'] ?? 0),
            'revisados'     => (string) (int) ($r['revisados'] ?? 0),
            'transacciones' => (string) (int) ($r['transacciones'] ?? 0),
        ];
    }

    public static function urlExportPagos(string $accion, string $desde, string $hasta, string $buscar, array $orden): string
    {
        return rtrim(BASE_URL, '/') . '/' . RedContadores::RUTA_SUPERVISION . '/' . $accion
            . '?desde=' . urlencode($desde) . '&hasta=' . urlencode($hasta) . '&b=' . urlencode($buscar)
            . '&orden=' . urlencode(OrdenListado::aCadena($orden));
    }

    public static function urlExportTareas(string $accion, string $vista, string $buscar, array $orden): string
    {
        return rtrim(BASE_URL, '/') . '/' . RedContadores::RUTA_SUPERVISION . '/' . $accion
            . '?vista=' . urlencode($vista) . '&b=' . urlencode($buscar) . '&orden=' . urlencode(OrdenListado::aCadena($orden));
    }

    private static function nombreConNivel(?string $nombre, ?string $nivel): string
    {
        return $nombre ? $nombre . ' (' . RedContadores::etiquetaNivel($nivel) . ')' : '';
    }

    private static function avance(array $r): string
    {
        return (int) ($r['items_total'] ?? 0) > 0 ? (int) $r['items_aprobados'] . '/' . (int) $r['items_total'] : '';
    }

    /** Una fila de PDF/Excel (claves = encabezados). Con [] devuelve solo las claves. */
    private static function filaTareaExport(array $r): array
    {
        return [
            'N.º'          => isset($r['id']) ? '#' . $r['id'] : '',
            'Fecha'        => !empty($r['created_at']) ? date('d-m-Y H:i:s', strtotime((string) $r['created_at'])) : '',
            'Empresa'      => (string) ($r['empresa'] ?? ''),
            'Seudónimo'    => (string) ($r['seudonimo'] ?? ''),
            'Trabajo'      => isset($r['tipo']) ? RedContadores::etiquetaTrabajo((string) $r['tipo']) : '',
            'Título'       => (string) ($r['titulo'] ?? ''),
            'Fecha límite' => !empty($r['fecha_limite']) ? date('d-m-Y', strtotime((string) $r['fecha_limite'])) : '',
            'Estado'       => isset($r['estado']) ? RedContadores::etiquetaEstado((string) $r['estado']) : '',
            'Miembro'      => self::nombreConNivel($r['miembro'] ?? null, $r['miembro_nivel'] ?? null),
            'Revisor'      => !empty($r['revisor']) ? self::nombreConNivel($r['revisor'], $r['revisor_nivel'] ?? null) : (!empty($r['miembro']) ? 'Supervisor CMG' : ''),
            'Avance'       => self::avance($r),
        ];
    }

    /** Ficha de la solicitud para el modal. */
    public static function tareaJs(array $t): array
    {
        $f = static fn ($v, string $fmt = 'd-m-Y H:i:s'): string => !empty($v) ? date($fmt, strtotime((string) $v)) : '';
        $base = rtrim(BASE_URL, '/') . '/' . RedContadores::RUTA_SUPERVISION;
        return [
            'id'                => (int) $t['id'],
            'estado'            => (string) $t['estado'],
            'estado_badge'      => RedContadores::badgeEstado((string) $t['estado']),
            'abierta'           => in_array($t['estado'], RedContadores::ESTADOS_ABIERTOS, true),
            'reasignable'       => in_array($t['estado'], RedContadores::ESTADOS_REASIGNABLES, true),
            'empresa'           => (string) $t['empresa'],
            'empresa_ruc'       => (string) $t['empresa_ruc'],
            'seudonimo'         => (string) ($t['seudonimo'] ?? ''),
            'red_activa'        => !empty($t['red_activa']),
            'tipo'              => (string) $t['tipo'],
            'tipo_txt'          => RedContadores::etiquetaTrabajo((string) $t['tipo']),
            'nivel_minimo_txt'  => RedContadores::etiquetaNivel(RedContadores::NIVEL_MINIMO_TRABAJO[$t['tipo']] ?? ''),
            'titulo'            => (string) $t['titulo'],
            'descripcion'       => (string) ($t['descripcion'] ?? ''),
            'fecha'             => $f($t['created_at']),
            'fecha_limite'      => $f($t['fecha_limite'], 'd-m-Y'),
            'periodo_txt'       => RedContadores::textoPeriodo($t['periodo_desde'] ?? null, $t['periodo_hasta'] ?? null),
            'mismo_nivel'       => RedContadores::revisaMismoNivel((string) $t['tipo']),
            'valor_acordado'    => $t['valor_acordado'] !== null && $t['valor_acordado'] !== '' ? (string) $t['valor_acordado'] : '',
            'diagnosticable'    => RedContadores::esTrabajoConPeriodo((string) $t['tipo']) && !empty($t['periodo_desde']),
            'diagnostico_txt'   => self::textoDiagnostico($t),
            'con_hallazgos'     => (string) $t['tipo'] === 'revision_contable' && !empty($t['periodo_desde']),
            'hallazgos_txt'     => self::textoHallazgos($t),
            'solicitante'       => (string) ($t['solicitante'] ?? ''),
            'id_miembro'        => $t['id_contador'] !== null ? (int) $t['id_contador'] : null,
            'id_revisor'        => $t['id_revisor'] !== null ? (int) $t['id_revisor'] : null,
            'acceso_hasta'      => !empty($t['acceso_hasta']) ? date('Y-m-d\TH:i', strtotime((string) $t['acceso_hasta'])) : '',
            'acceso_hasta_txt'  => $f($t['acceso_hasta']),
            'motivo'            => (string) ($t['motivo'] ?? ''),
            'avance'            => self::avance($t),
            'conteo'            => $t['conteo'] ?? null,
            'url_revisar'       => $base . '/revisar?id=' . (int) $t['id'],
            'miembros'          => $t['miembros'] ?? [],
            'adjuntos'          => array_map(static fn (array $a): array => [
                'nombre' => (string) $a['nombre'],
                'tamano' => (int) $a['tamano'],
                'url'    => $base . '/descargar-adjunto?id=' . (int) $a['id'],
            ], $t['adjuntos'] ?? []),
            'mensajes'          => array_map(static fn (array $m): array => [
                'canal'  => (string) $m['canal'],
                'autor'  => (string) $m['autor'],
                'nombre' => (string) ($m['nombre_autor'] ?? ''),
                'texto'  => (string) $m['mensaje'],
                'fecha'  => $f($m['created_at']),
            ], $t['mensajes'] ?? []),
        ];
    }

    public static function filaTareaHtml(array $r): string
    {
        $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $id = (int) $r['id'];
        $revisor = !empty($r['revisor'])
            ? $e(self::nombreConNivel($r['revisor'], $r['revisor_nivel']))
            : (!empty($r['miembro']) ? '<span class="text-muted small">Supervisor CMG</span>' : '<span class="text-muted small">—</span>');
        $pausa = empty($r['red_activa']) && in_array($r['estado'], RedContadores::ESTADOS_ABIERTOS, true)
            ? ' <i class="bi bi-pause-circle text-danger" title="La empresa desactivó la Red: en pausa"></i>' : '';

        return '<tr class="red-sup-row" role="button" tabindex="0" onclick="RCT_abrir(' . $id . ')">'
            . '<td class="ps-3 text-nowrap fw-semibold" data-col="numero">#' . $id . '</td>'
            . '<td class="text-nowrap" data-col="fecha">' . $e(date('d-m-Y H:i:s', strtotime((string) $r['created_at']))) . '</td>'
            . '<td class="text-nowrap" data-col="empresa" style="max-width:240px;overflow:hidden;text-overflow:ellipsis;" title="' . $e($r['empresa_ruc']) . '">' . $e($r['empresa']) . '</td>'
            . '<td class="text-nowrap" data-col="seudonimo">' . $e($r['seudonimo'] ?? '') . $pausa . '</td>'
            . '<td class="text-nowrap" data-col="tipo">' . $e(RedContadores::etiquetaTrabajo((string) $r['tipo'])) . '</td>'
            . '<td data-col="titulo" style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="' . $e($r['titulo']) . '">' . $e($r['titulo']) . '</td>'
            . '<td class="text-nowrap" data-col="limite">' . (!empty($r['fecha_limite']) ? $e(date('d-m-Y', strtotime((string) $r['fecha_limite']))) : '<span class="text-muted small">—</span>') . '</td>'
            . '<td class="text-nowrap" data-col="estado">' . RedContadores::badgeEstado((string) $r['estado']) . '</td>'
            . '<td class="text-nowrap" data-col="miembro">' . (!empty($r['miembro']) ? $e(self::nombreConNivel($r['miembro'], $r['miembro_nivel'])) : '<span class="text-muted small">Sin asignar</span>') . '</td>'
            . '<td class="text-nowrap" data-col="revisor">' . $revisor . '</td>'
            . '<td class="text-center" data-col="adjuntos">' . ((int) $r['adjuntos'] > 0 ? '<i class="bi bi-paperclip"></i> ' . (int) $r['adjuntos'] : '') . '</td>'
            . '<td class="pe-3 text-center text-nowrap" data-col="avance">' . $e(self::avance($r)) . '</td>'
            . '</tr>';
    }

    public static function filaTareaVacia(string $vista, bool $conBusqueda): string
    {
        $txt = $conBusqueda ? 'No se encontraron solicitudes.' : match ($vista) {
            'por_asignar' => 'No hay solicitudes por asignar.',
            'en_curso'    => 'No hay trabajos en curso.',
            'por_revisar' => 'No hay trabajos esperando revisión.',
            'cerradas'    => 'Todavía no hay solicitudes cerradas.',
            default       => 'Todavía no hay solicitudes.',
        };
        return '<tr><td colspan="12" class="text-center py-5 text-muted"><i class="bi bi-inbox fs-3 d-block mb-2"></i>' . $txt . '</td></tr>';
    }

    // ─── Apoyo ──────────────────────────────────────────────────────────────────

    /**
     * Permiso de VER del submódulo y, salvo nivel 3, estar trabajando en la empresa
     * administradora (CMG). Corta la petición si no se cumple.
     */
    private function requireSupervisor(): void
    {
        $this->requireLeer();
        if ((int) ($_SESSION['nivel'] ?? 0) >= 3) {
            return;
        }
        if (!$this->service->esEmpresaSupervisora((int) ($_SESSION['id_empresa'] ?? 0))) {
            $msg = 'La supervisión de la Red Contable solo funciona en la empresa administradora de CaMaGaRe.';
            if ($this->esPeticionAjax()) {
                $this->json(['ok' => false, 'mensaje' => $msg], 403);
            }
            http_response_code(403);
            $this->viewWithLayout('layouts.main', 'modulos/red_contadores_supervision/sin_acceso', [
                'titulo' => 'Supervisión de la Red Contable', 'mensaje' => $msg,
            ]);
            exit;
        }
    }

    /** Acción de escritura común: permiso, id, mensajes y errores. */
    private function accion(callable $fn): void
    {
        $this->requireSupervisor();
        $this->requireActualizar();
        try {
            $id = (int) ($_POST['id'] ?? 0);
            $mensaje = $fn($id, (int) $_SESSION['id_usuario']);
            $m = $this->service->getMiembro($id);
            $this->json(['ok' => true, 'mensaje' => $mensaje, 'miembro' => $m ? self::miembroJs($m) : null]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'accion']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo completar la acción.']);
        }
    }

    private function esPeticionAjax(): bool
    {
        return (strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest')
            || str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
    }

    private function filasExport(string $vista): array
    {
        $orden = OrdenListado::leer(PreferenciasHelper::getPreferenciasVista($this->getRutaModulo()), 'fecha', 'DESC');
        return $this->service->getListado(self::VISTAS[$vista][1], trim((string) ($_GET['b'] ?? '')), 1, 0, $orden)['rows'];
    }

    public static function vista(string $v): string
    {
        return isset(self::VISTAS[$v]) ? $v : 'postulaciones';
    }

    /** @return array<string,int> vista => cantidad */
    public static function conteosVistas(array $porEstado): array
    {
        $out = [];
        foreach (self::VISTAS as $clave => [, $estados]) {
            $out[$clave] = $estados === []
                ? array_sum($porEstado)
                : array_sum(array_map(static fn (string $e): int => (int) ($porEstado[$e] ?? 0), $estados));
        }
        return $out;
    }

    public static function urlExport(string $accion, string $vista, string $buscar, array $orden): string
    {
        return rtrim(BASE_URL, '/') . '/' . RedContadores::RUTA_SUPERVISION . '/' . $accion
            . '?vista=' . urlencode($vista) . '&b=' . urlencode($buscar) . '&orden=' . urlencode(OrdenListado::aCadena($orden));
    }

    /** Una fila de PDF/Excel (claves = encabezados). Con [] devuelve solo las claves. */
    private static function filaExport(array $r): array
    {
        return [
            'Fecha'          => !empty($r['created_at']) ? date('d-m-Y H:i:s', strtotime((string) $r['created_at'])) : '',
            'Cédula'         => (string) ($r['cedula'] ?? ''),
            'RUC'            => (string) ($r['ruc'] ?? ''),
            'Nombres'        => (string) ($r['nombres'] ?? ''),
            'Correo'         => (string) ($r['correo'] ?? ''),
            'Teléfono'       => (string) ($r['telefono'] ?? ''),
            'Ciudad'         => (string) ($r['ciudad'] ?? ''),
            'Años exp.'      => isset($r['anios_experiencia']) ? (string) $r['anios_experiencia'] : '',
            'Especialidades' => isset($r['especialidades']) ? RedContadores::etiquetasEspecialidades($r['especialidades']) : '',
            'Origen'         => isset($r['origen']) ? (RedContadores::ORIGENES[$r['origen']] ?? $r['origen']) : '',
            'Estado'         => isset($r['estado']) ? RedContadores::etiquetaMiembro((string) $r['estado']) : '',
            'Aspira a'       => isset($r['nivel_solicitado']) ? RedContadores::etiquetaNivel($r['nivel_solicitado']) : '',
            'Nivel'          => isset($r['nivel']) && ($r['estado'] ?? '') !== 'postulante' ? RedContadores::etiquetaNivel($r['nivel']) : '',
            'Aprobadas'      => (string) (int) ($r['aprobadas'] ?? 0),
        ];
    }

    /** Datos de la ficha para el modal (sin tokens). */
    public static function miembroJs(array $m): array
    {
        $f = static fn ($v, string $fmt = 'd-m-Y H:i:s'): string => !empty($v) ? date($fmt, strtotime((string) $v)) : '';
        return [
            'id'                   => (int) $m['id'],
            'cedula'               => (string) $m['cedula'],
            'ruc'                  => (string) ($m['ruc'] ?? ''),
            // null: el SRI no respondió al postular y el RUC no se pudo confirmar.
            'ruc_verificado'       => $f($m['ruc_verificado_at'] ?? null),
            'razon_social'         => (string) ($m['razon_social'] ?? ''),
            'direccion'            => (string) ($m['direccion'] ?? ''),
            'obligado_contabilidad' => (string) ($m['obligado_contabilidad'] ?? ''),
            'nombres'              => (string) $m['nombres'],
            'correo'               => (string) $m['correo'],
            'telefono'             => (string) ($m['telefono'] ?? ''),
            'ciudad'               => (string) ($m['ciudad'] ?? ''),
            'titulo'               => (string) ($m['titulo'] ?? ''),
            'registro_profesional' => (string) ($m['registro_profesional'] ?? ''),
            'anios_experiencia'    => $m['anios_experiencia'] !== null ? (int) $m['anios_experiencia'] : null,
            'especialidades'       => RedContadores::etiquetasEspecialidades($m['especialidades']),
            'experiencia'          => (string) ($m['experiencia'] ?? ''),
            'conoce_camagare'      => (bool) $m['conoce_camagare'],
            'origen'               => (string) $m['origen'],
            'origen_txt'           => RedContadores::ORIGENES[$m['origen']] ?? (string) $m['origen'],
            'estado'               => (string) $m['estado'],
            'estado_badge'         => RedContadores::badgeMiembro((string) $m['estado']),
            'nivel'                => (string) $m['nivel'],
            'nivel_solicitado'     => (string) ($m['nivel_solicitado'] ?? ''),
            'nivel_solicitado_txt' => !empty($m['nivel_solicitado']) ? RedContadores::etiquetaNivel($m['nivel_solicitado']) : '',
            'tiene_cuenta'         => $m['id_usuario'] !== null,
            'cuenta_solo_red'      => !empty($m['usuario_solo_red']),
            'acuerdo'              => trim(($m['acuerdo_version'] ?? '') . ' · ' . $f($m['acuerdo_aceptado_at']) . ' · IP ' . ($m['acuerdo_ip'] ?? ''), ' ·'),
            'verificado'           => $m['origen'] === 'sistema' ? 'Usuario del sistema' : ($f($m['correo_verificado_at']) ?: 'Sin verificar'),
            'fecha'                => $f($m['created_at']),
            'resuelto'             => !empty($m['resuelto_at']) ? $f($m['resuelto_at']) . ' · ' . ($m['resuelto_por_nombre'] ?? '') : '',
            'motivo'               => (string) ($m['motivo'] ?? ''),
            'aprobadas'            => (int) ($m['aprobadas'] ?? 0),
        ];
    }

    // ─── Render de filas (carga inicial y searchAjax pintan lo mismo) ───────────

    public static function filaHtml(array $r): string
    {
        $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $id = (int) $r['id'];
        $esp = RedContadores::etiquetasEspecialidades($r['especialidades']);
        $origen = $r['origen'] === 'sistema'
            ? '<span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25">Sistema</span>'
            : '<span class="badge bg-light text-secondary border">Web</span>';

        return '<tr class="red-sup-row" role="button" tabindex="0" onclick="RCS_abrir(' . $id . ')">'
            . '<td class="ps-3 text-nowrap" data-col="fecha">' . $e(date('d-m-Y H:i:s', strtotime((string) $r['created_at']))) . '</td>'
            . '<td class="text-nowrap" data-col="cedula">' . $e($r['cedula']) . '</td>'
            . '<td class="text-nowrap" data-col="nombres">' . $e($r['nombres']) . '</td>'
            . '<td class="text-nowrap" data-col="correo">' . $e($r['correo']) . '</td>'
            . '<td class="text-nowrap" data-col="telefono">' . $e($r['telefono'] ?? '') . '</td>'
            . '<td class="text-nowrap" data-col="ciudad">' . $e($r['ciudad'] ?? '') . '</td>'
            . '<td class="text-center" data-col="anios">' . ($r['anios_experiencia'] !== null ? (int) $r['anios_experiencia'] : '—') . '</td>'
            . '<td data-col="especialidades" style="max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;" title="' . $e($esp) . '">' . $e($esp) . '</td>'
            . '<td class="text-nowrap" data-col="origen">' . $origen . '</td>'
            . '<td class="text-nowrap" data-col="estado">' . RedContadores::badgeMiembro((string) $r['estado']) . '</td>'
            . '<td class="text-nowrap" data-col="solicitado">' . $e(RedContadores::etiquetaNivel($r['nivel_solicitado'] ?? '')) . '</td>'
            . '<td class="text-nowrap" data-col="nivel">' . ($r['estado'] === 'postulante' ? '<span class="text-muted small">—</span>' : $e(RedContadores::etiquetaNivel($r['nivel']))) . '</td>'
            . '<td class="pe-3 text-center" data-col="aprobadas">' . ((int) ($r['aprobadas'] ?? 0) > 0 ? (int) $r['aprobadas'] : '<span class="text-muted small">—</span>') . '</td>'
            . '</tr>';
    }

    public static function filaVacia(string $vista, bool $conBusqueda): string
    {
        $txt = $conBusqueda ? 'No se encontraron registros.' : match ($vista) {
            'postulaciones' => 'No hay postulaciones pendientes.',
            'miembros'      => 'Todavía no hay miembros en la Red.',
            'rechazados'    => 'No hay postulaciones rechazadas.',
            default         => 'Todavía no hay registros.',
        };
        return '<tr><td colspan="13" class="text-center py-5 text-muted"><i class="bi bi-person-badge fs-3 d-block mb-2"></i>' . $txt . '</td></tr>';
    }

    public static function paginacionHtml(int $page, int $pages, string $fn = 'RCS_pagina'): string
    {
        return '<button type="button" class="btn btn-outline-secondary" ' . ($page <= 1 ? 'disabled' : '') . ' onclick="' . $fn . '(' . ($page - 1) . ')"><i class="bi bi-chevron-left"></i></button>'
            . '<button type="button" class="btn btn-outline-secondary" ' . ($page >= $pages ? 'disabled' : '') . ' onclick="' . $fn . '(' . ($page + 1) . ')"><i class="bi bi-chevron-right"></i></button>';
    }
}
