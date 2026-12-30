<?php
declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\AlcanceRegistros;
use App\Helpers\OrdenListado;
use App\Helpers\PestanasModulo;
use App\Helpers\PreferenciasHelper;
use App\Helpers\Seguimiento;
use App\Rules\DatosUsuarioRules;
use App\Services\ErrorLogService;
use App\Services\modulos\PestanasModuloService;
use App\Services\modulos\SeguimientoClientesService;

/**
 * Seguimiento a clientes (postventa). La empresa activa decide de quién se trata:
 *  - Si vende el sistema, sus clientes son las empresas de CaMaGaRe (excepción a §4: se ven sus datos de
 *    contacto y de uso, nunca sus documentos).
 *  - Si no, son los clientes de su propio módulo Clientes, según sus facturas; sin videos ni referidos.
 *
 * Tres listados con la misma pantalla (llamadas, pendientes y referidos) y la configuración.
 *
 * Quién entra: quien tenga el permiso del submódulo en la empresa activa. El aislamiento entre
 * empresas está en el repositorio (id_empresa_gestora).
 *
 * Diseño: docs/diseno/seguimiento-clientes.md · Manual: docs/manual/modulos/seguimiento-clientes.md
 */
class SeguimientoClientesController extends BaseModuloController
{
    /**
     * seccion => ayuda (qué muestra), vacio (cómo se llena), situaciones (filtro «Situación»),
     * columnas (clave => etiqueta) y orden de fábrica. El título y el ícono están en PestanasModulo::CATALOGO.
     */
    public const SECCIONES = [
        'llamadas' => [
            'ayuda' => 'Clientes a los que hay que llamar y el historial de las llamadas hechas.',
            'vacio' => 'Los clientes entran solos a «Por llamar» cuando les toca una llamada.',
            'situaciones' => ['por_llamar' => 'Por llamar', 'programadas' => 'Programadas', 'enviados' => 'Formulario enviado',
                              'videos' => 'Preguntar por el video', 'historial' => 'Historial'],
            'columnas' => ['fecha' => 'Fecha', 'empresa' => 'Cliente', 'contacto' => 'Contacto', 'telefono' => 'Teléfono', 'etapa' => 'Motivo',
                           'estado' => 'Estado', 'intentos' => 'Intentos', 'uso' => 'Último uso', 'calificacion' => 'Calificación',
                           'asesor' => 'Asesor', 'completado' => 'Completado'],
            'orden' => ['fecha', 'ASC'],
        ],
        'pendientes' => [
            'ayuda' => 'Problemas y sugerencias que dijeron los clientes, para resolverlos y avisarles.',
            'vacio' => 'Los pendientes se crean solos cuando un cliente cuenta un problema o una sugerencia en el formulario.',
            'situaciones' => ['abiertos' => 'Abiertos', 'por_avisar' => 'Falta avisar al cliente', 'cerrados' => 'Cerrados'],
            'columnas' => ['fecha' => 'Fecha', 'empresa' => 'Cliente', 'contacto' => 'Contacto', 'tipo' => 'Tipo', 'modulo' => 'Módulo',
                           'motivo' => 'Motivo', 'detalle' => 'Detalle', 'grave' => 'Grave', 'estado' => 'Estado',
                           'responsable' => 'Responsable', 'limite' => 'Fecha límite', 'avisado' => 'Avisado'],
            'orden' => ['limite', 'ASC'],
        ],
        'referidos' => [
            'ayuda' => 'Personas que recomendaron los clientes y la comisión que les corresponde.',
            'vacio' => 'Los referidos aparecen cuando un cliente recomienda a alguien.',
            'situaciones' => ['en_curso' => 'En curso', 'por_pagar' => 'Comisión por pagar', 'cerrados' => 'Cerrados'],
            'columnas' => ['fecha' => 'Fecha', 'refiere' => 'Recomienda', 'empresa' => 'Su empresa', 'nombre' => 'Referido', 'telefono' => 'Teléfono',
                           'estado' => 'Estado', 'vence' => 'Vence', 'base' => 'Primer pago sin IVA', 'comision' => 'Comisión', 'pagada' => 'Pagada'],
            'orden' => ['fecha', 'DESC'],
        ],
    ];
    /** La definición de un listado con los textos que corresponden a la empresa activa. */
    public static function def(string $seccion, bool $sistema): array
    {
        $d = self::SECCIONES[$seccion];
        if ($sistema) {
            return $d;
        }
        if (isset($d['columnas']['uso'])) {
            $d['columnas']['uso'] = 'Última compra';
        }
        if (isset($d['columnas']['modulo'])) {
            $d['columnas']['modulo'] = 'Producto o servicio';
        }
        unset($d['situaciones']['videos']);
        return $d;
    }

    /** Columnas que no se ordenan (no están en el mapa del repositorio). */
    public const SIN_ORDEN = ['pendientes' => ['contacto']];

    private SeguimientoClientesService $service;
    private ?array $pestanasVisibles = null;

    public function __construct()
    {
        parent::__construct();
        $this->service = SeguimientoClientesService::crear();
    }

    protected function getRutaModulo(): string
    {
        return Seguimiento::RUTA;
    }

    /** Preferencias de columnas y orden: una clave por listado. */
    public static function clavePref(string $seccion): string
    {
        return 'seguimiento_clientes' . ($seccion === 'llamadas' ? '' : '_' . $seccion);
    }

    // ─── Pantallas ──────────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->pantalla('llamadas');
    }

    public function pendientes(): void
    {
        $this->pantalla('pendientes');
    }

    public function referidos(): void
    {
        $this->pantalla('referidos');
    }

    private function pantalla(string $seccion): void
    {
        $this->requireEquipo();
        $visibles = array_keys(array_filter($this->pestanas()));
        if ($visibles === []) {
            $this->sinAcceso('No tiene habilitada ninguna pestaña de este módulo. El administrador las activa en Configuración → Permisos por módulo.');
        }
        if (!in_array($seccion, $visibles, true)) {
            $this->redirect(self::urlSeccion($visibles[0]));
        }
        $perm = $this->getPermisos();
        $this->agregarPorLlamar($seccion);
        $def   = self::def($seccion, $this->service->esSistema());
        $prefs = PreferenciasHelper::getPreferenciasVista(self::clavePref($seccion));
        $l = $this->listado($seccion, $this->porPagina(), $prefs);
        $this->viewWithLayout('layouts.main', 'modulos/seguimiento_clientes/index', $l + [
            'titulo'      => 'Seguimiento a clientes',
            'perm'        => $perm,
            'esAdmin'     => $this->esAdmin(),
            'puedeAsignar' => $this->puedeAsignar(),
            'rutaModulo'  => $this->getRutaModulo(),
            'seccion'     => $seccion,
            'def'         => $def,
            'sistema'     => $this->service->esSistema(),
            'pestanas'    => $visibles,
            'asesores'    => $this->service->getAsesores(),
            'vistaConfig' => $prefs,
        ]);
    }

    /** Agrega a la lista los clientes a los que ya les toca llamada: al entrar y en cada refresco (el servicio limita la frecuencia). */
    private function agregarPorLlamar(string $seccion, bool $forzar = false): void
    {
        if ($seccion !== 'llamadas' || empty($this->getPermisos()['actualizar'])) {
            return;
        }
        try {
            $this->service->generar($this->idUsuario(), $forzar);
        } catch (\Throwable $e) {   // la lista se muestra igual
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'generar']);
        }
    }

    /** Estado común de la pantalla y del AJAX del listado. */
    private function listado(string $seccion, int $perPage, array $prefs): array
    {
        $def    = self::SECCIONES[$seccion];
        $orden  = OrdenListado::leer($prefs, $def['orden'][0], $def['orden'][1]);
        $buscar = is_string($_GET['b'] ?? null) ? trim($_GET['b']) : '';
        $page   = max(1, (int) ($_GET['page'] ?? 1));
        $res    = $this->service->listar($seccion, $buscar, $page, $perPage, $orden, $this->filtroAsesor());
        // Una acción puede sacar de la lista la última fila de la página: se vuelve a la última que existe.
        $ultima = $perPage > 0 ? max(1, (int) ceil($res['total'] / $perPage)) : 1;
        if ($page > $ultima) {
            $page = $ultima;
            $res  = $this->service->listar($seccion, $buscar, $page, $perPage, $orden, $this->filtroAsesor());
        }
        return [
            'buscar' => $buscar, 'page' => $page, 'perPage' => $perPage, 'orden' => $orden,
            'rows' => $res['rows'], 'total' => $res['total'], 'totalPages' => $ultima,
        ];
    }

    private function seccionPedida(): string
    {
        $s = $_GET['seccion'] ?? '';
        return is_string($s) && isset(self::SECCIONES[$s]) ? $s : 'llamadas';
    }

    public function searchAjax(): void
    {
        $this->requireEquipo();
        try {
            $seccion = $this->seccionPedida();
            $this->exigirSeccion($seccion);
            $this->agregarPorLlamar($seccion);
            $l = $this->listado($seccion, $this->porPagina(), PreferenciasHelper::getPreferenciasVista(self::clavePref($seccion)));
            $this->json([
                'ok' => true, 'rows' => self::filasHtml($seccion, $l['rows'], $this->puedeAsignar(), $this->service->esSistema()), 'info' => self::info($l), 'page' => $l['page'],
                'pagination' => self::paginacionHtml($l['page'], $l['totalPages']),
                'pdf_url' => self::urlExport('export-pdf', $seccion, $l), 'excel_url' => self::urlExport('export-excel', $seccion, $l),
            ]);
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo cargar el listado.']);
        }
    }

    // ─── Ficha y acciones ───────────────────────────────────────────────────────

    public function fichaAjax(): void
    {
        $this->leerJson(function (): array {
            $id = (int) ($_GET['id'] ?? 0);
            $this->exigirSeccion('llamadas');
            $this->exigirPropio($this->service->getSeguimiento($id));
            return ['ficha' => $this->fichaJs($id)];
        });
    }

    public function empresasAjax(): void
    {
        $this->leerJson(fn (): array => ['data' => $this->service->buscarEmpresas(mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100), $this->alcance())], 'w', 'llamadas');
    }

    public function contactosAjax(): void
    {
        $this->leerJson(fn (): array => ['data' => $this->service->contactos((string) ($_GET['clave'] ?? ''), $this->alcance())], 'r', 'llamadas');
    }

    public function videosAjax(): void
    {
        $this->leerJson(fn (): array => ['data' => $this->service->buscarVideos(
            array_filter(explode(',', (string) ($_GET['rutas'] ?? ''))), mb_substr((string) ($_GET['q'] ?? ''), 0, 100))], 'r', 'llamadas');
    }

    public function modulosSinVideoAjax(): void
    {
        $this->leerJson(fn (): array => ['data' => $this->service->modulosSinVideo()], 'r', 'pendientes');
    }

    public function crearAjax(): void
    {
        $this->escribir('w', function (int $u): array {
            $this->exigirSeccion('llamadas');
            $r = $this->service->crearManual($_POST, $u, !empty($_POST['confirmado']), $this->alcance());
            if (isset($r['confirmar'])) {
                return ['confirmar' => $r['confirmar']];
            }
            return ['id' => $r['id'], 'mensaje' => $r['previo'] ? 'El seguimiento ya estaba registrado; no se creó otro.' : 'Seguimiento creado.'];
        });
    }

    public function asignarAjax(): void
    {
        $this->escribir('u', function (int $u): array {
            $this->exigirSeccion('llamadas');
            if (!$this->puedeAsignar()) {
                throw new \InvalidArgumentException('Las llamadas las asigna un administrador.');
            }
            $ids = array_map('intval', (array) ($_POST['ids'] ?? []));
            if ($this->filtroAsesor() !== null) {   // sin acceso total, solo lo que ve en su lista
                foreach ($ids as $id) {
                    $this->exigirPropio($this->service->getSeguimiento($id));
                }
            }
            $n = $this->service->asignar($ids, (int) ($_POST['id_asesor'] ?? 0), $u);
            return ['mensaje' => "Se asignaron {$n} seguimiento(s)."];
        });
    }

    public function contactoAjax(): void
    {
        $this->accion(function (int $id, int $u): string {
            $this->service->guardarContacto($id, (string) ($_POST['telefono'] ?? ''), (string) ($_POST['correo'] ?? ''), $u);
            return 'Datos de contacto guardados.';
        });
    }

    public function cambiarContactoAjax(): void
    {
        $this->accion(function (int $id, int $u): string {
            $this->service->cambiarContacto($id, (int) ($_POST['id_contacto'] ?? 0), $u);
            return 'Se cambió la persona a la que se va a llamar.';
        });
    }

    public function llamadaAjax(): void
    {
        $this->accion(fn (int $id, int $u): string => $this->service->registrarLlamada($id, $_POST, $u));
    }

    public function permitirAjax(): void
    {
        $this->accion(function (int $id, int $u): string {
            if (!$this->esAdmin()) {
                throw new \InvalidArgumentException('Solo un administrador puede volver a permitir las llamadas.');
            }
            $this->service->permitirLlamadas($id, $u);
            return 'Se vuelve a permitir llamar a esta persona.';
        });
    }

    public function excluirClienteAjax(): void
    {
        $this->accion(function (int $id, int $u): string {
            if (!$this->esAdmin()) {
                throw new \InvalidArgumentException('Solo un administrador puede excluir a un cliente.');
            }
            $this->service->excluirCliente($id, (string) ($_POST['motivo'] ?? ''), $u);
            return 'Cliente excluido de los seguimientos.';
        });
    }

    /** Desde la ficha o desde Configuración → Clientes excluidos. */
    public function incluirClienteAjax(): void
    {
        $this->escribirConfig(function (int $u): string {
            $this->service->incluirCliente((string) ($_POST['ruc'] ?? ''), $u);
            return 'El cliente vuelve a entrar en los seguimientos.';
        });
    }

    public function enviarFormularioAjax(): void
    {
        $this->accion(fn (int $id, int $u): array => $this->service->enviarFormulario($id, $this->medio(), $u, $this->nombre()));
    }

    public function completarAjax(): void
    {
        $this->accion(function (int $id, int $u): string {
            $resp = json_decode((string) ($_POST['respuestas'] ?? ''), true);
            $r = $this->service->completar($id, null, is_array($resp) ? $resp : [], (string) ($_POST['notas'] ?? ''), $u);
            return 'Formulario guardado.' . ($r['pendientes'] > 0 ? " Se crearon {$r['pendientes']} pendiente(s)." : '');
        });
    }

    public function enviarVideosAjax(): void
    {
        $this->accion(fn (int $id, int $u): array => $this->service->enviarVideos($id, array_map('intval', (array) ($_POST['videos'] ?? [])), $this->medio(), $u, $this->nombre()));
    }

    public function videoAyudoAjax(): void
    {
        $this->accionHijo('seguimiento_videos', function (int $id, int $u): string {
            $this->service->videoAyudo($id, !empty($_POST['ayudo']), $u);
            return 'Respuesta guardada.';
        });
    }

    public function ofrecerAjax(): void
    {
        $this->accion(fn (int $id, int $u): array => $this->service->ofrecer($id, $this->medio(), $u, $this->nombre()));
    }

    public function referidoAjax(): void
    {
        $this->accion(fn (int $id, int $u): string => $this->service->agregarReferido($id, null, $_POST, $u));
    }

    public function pendienteAjax(): void
    {
        $this->accionHijo('seguimiento_pendientes', function (int $id, int $u): string {
            $this->service->guardarPendiente($id, $_POST, $u);
            return 'Pendiente guardado.';
        });
    }

    public function avisarPendienteAjax(): void
    {
        $this->accionHijo('seguimiento_pendientes', fn (int $id, int $u): array => $this->service->avisarPendiente($id, $this->medio(), $u, $this->nombre()));
    }

    public function hijoAjax(): void
    {
        $this->leerJson(function (): array {
            $this->exigirSeccion($this->seccionPedida());
            $tabla = ['pendientes' => 'seguimiento_pendientes', 'referidos' => 'seguimiento_referidos'][$this->seccionPedida()] ?? '';
            if ($tabla === '') {
                throw new \InvalidArgumentException('Registro no válido.');
            }
            $r = $this->service->getHijo($tabla, (int) ($_GET['id'] ?? 0));
            $this->exigirPropio($r);
            return ['registro' => self::hijoJs($tabla, $r)];
        });
    }

    public function moverReferidoAjax(): void
    {
        $this->accionHijo('seguimiento_referidos', fn (int $id, int $u): string =>
            $this->service->moverReferido($id, (string) ($_POST['estado'] ?? ''), $_POST, $u, $this->esAdmin()));
    }

    public function referidoCrmAjax(): void
    {
        $this->accionHijo('seguimiento_referidos', function (int $id, int $u): string {
            $this->service->crearEnCrm($id, $u);
            return 'Se creó la oportunidad en el CRM.';
        });
    }

    public function avisarComisionAjax(): void
    {
        $this->accionHijo('seguimiento_referidos', fn (int $id, int $u): array => $this->service->avisarComision($id, $this->medio(), $u, $this->nombre()));
    }

    public function primerPagoAjax(): void
    {
        $this->leerJson(function (): array {
            if (!$this->esAdmin()) {
                throw new \InvalidArgumentException('Las comisiones las registra un administrador.');
            }
            return ['pago' => $this->service->primerPago((int) ($_GET['id'] ?? 0))];
        }, 'r', 'referidos');
    }

    public function eliminarAjax(): void
    {
        $this->escribir('d', function (int $u): array {
            $this->exigirSeccion('llamadas');
            $id = (int) ($_POST['id'] ?? 0);
            $this->exigirPropio($this->service->getSeguimiento($id));
            $this->service->eliminar($id, $u);
            return ['mensaje' => 'Seguimiento eliminado.'];
        });
    }

    // ─── Configuración (niveles 2 y 3) ──────────────────────────────────────────

    /** Contenido del modal de configuración, siempre con lo último guardado. */
    public function configuracionAjax(): void
    {
        $this->leerJson(fn (): array => ['html' => $this->configuracionHtml()]);
    }

    private function configuracionHtml(): string
    {
        if (!$this->esAdmin()) {
            throw new \InvalidArgumentException('La configuración la ve un administrador.');
        }
        $perm      = $this->getPermisos();
        $config    = $this->service->getConfig();
        $preguntas = $this->service->getPreguntas();
        $empresas  = $this->service->empresasVendedoras();
        $excluidos = $this->service->getClientesExcluidos();
        $sistema   = $this->service->esSistema();
        ob_start();
        try {
            require MVC_APP . '/views/modulos/seguimiento_clientes/configuracion.php';
        } finally {
            $html = (string) ob_get_clean();
        }
        return $html;
    }

    public function guardarConfigAjax(): void
    {
        $this->escribirConfig(function (int $u): string {
            $this->service->guardarConfig($_POST, $u);
            $this->agregarPorLlamar('llamadas', true);   // los días nuevos rigen de inmediato
            return 'Configuración guardada.';
        });
    }

    public function guardarPreguntaAjax(): void
    {
        $this->escribirConfig(function (int $u): string {
            $this->service->guardarPregunta((int) ($_POST['id'] ?? 0), $_POST, $u);
            return 'Pregunta guardada.';
        });
    }

    public function eliminarPreguntaAjax(): void
    {
        $this->escribirConfig(function (int $u): string {
            $this->service->eliminarPregunta((int) ($_POST['id'] ?? 0), $u);
            return 'Pregunta eliminada.';
        });
    }

    private function escribirConfig(callable $fn): void
    {
        $this->escribir('u', function (int $u) use ($fn): array {
            if (!$this->esAdmin()) {
                throw new \InvalidArgumentException('La configuración la cambia un administrador.');
            }
            return ['mensaje' => $fn($u)];
        });
    }

    // ─── Exportaciones ──────────────────────────────────────────────────────────

    public function exportExcel(): void
    {
        $this->exportar(function (array $def, array $filas): void {
            (new \App\Services\ReportService())->exportToExcel('Seguimiento_' . $def['titulo'] . '_' . date('Ymd_His'),
                array_values($def['columnas']), array_map('array_values', $filas), $def['titulo'], 'Seguimiento a clientes — ' . $def['titulo']);
        });
    }

    public function exportPdf(): void
    {
        $this->exportar(function (array $def, array $filas): void {
            $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
            $peso = ['empresa' => 2, 'contacto' => 1.6, 'detalle' => 3.5, 'refiere' => 1.6, 'nombre' => 1.6, 'grave' => .6, 'intentos' => .8];
            $anchos = array_map(static fn (string $c): float => $peso[$c] ?? 1.0, array_keys($def['columnas']));
            $suma = array_sum($anchos);
            $anchos = array_map(static fn (float $a): string => number_format($a / $suma * 100, 2, '.', '') . '%', $anchos);
            $html = '<style>table{width:100%;border-collapse:collapse;font-family:Arial;font-size:7pt}'
                . 'th{background:#f2f2f2;border:1px solid #ccc;padding:3px;text-align:left}td{border:1px solid #ccc;padding:3px}'
                . 'h1{font-size:13pt;margin:0;text-align:center}h2{font-size:9pt;margin:2px 0 8px;text-align:center;color:#666}</style>'
                . '<page orientation="L" backtop="8mm" backbottom="8mm" backleft="8mm" backright="8mm">'
                . '<h1>Seguimiento a clientes</h1><h2>' . $e(mb_strtoupper($def['titulo'])) . '</h2><table><thead><tr>';
            foreach (array_values($def['columnas']) as $i => $t) {
                $html .= '<th style="width:' . $anchos[$i] . '">' . $e($t) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($filas as $f) {
                $html .= '<tr>';
                foreach (array_values($f) as $i => $v) {
                    $html .= '<td style="width:' . $anchos[$i] . '">' . $e(mb_substr((string) $v, 0, 600)) . '</td>';
                }
                $html .= '</tr>';
            }
            require_once MVC_ROOT . '/vendor/autoload.php';
            $pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
            $pdf->writeHTML($html . '</tbody></table></page>');
            $pdf->output('Seguimiento_' . $def['titulo'] . '_' . date('Ymd_His') . '.pdf', 'D');
        });
    }

    private function exportar(callable $fn): void
    {
        $this->requireEquipo();
        try {
            $seccion = $this->seccionPedida();
            $this->exigirSeccion($seccion);
            $l = $this->listado($seccion, 0, PreferenciasHelper::getPreferenciasVista(self::clavePref($seccion)));
            $sistema = $this->service->esSistema();
            $fn(self::def($seccion, $sistema) + PestanasModulo::pestanas(Seguimiento::RUTA)[$seccion], array_map(static fn (array $r): array => self::valores($seccion, $r, $sistema), $l['rows']));
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'error' => $e->getMessage()], 403);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'exportar']);
            $this->json(['ok' => false, 'error' => 'No se pudo generar el archivo.'], 500);
        }
        exit;
    }

    // ─── Pintado (lo usan también las vistas) ───────────────────────────────────

    /** Valores de una fila en texto, en el orden de las columnas. */
    private static function valores(string $seccion, array $r, bool $sistema = true): array
    {
        $dinero = static fn ($v): string => $v === null ? '' : number_format((float) $v, 2, '.', '');
        return match ($seccion) {
            'pendientes' => [
                'fecha' => Seguimiento::fecha($r['created_at']), 'empresa' => $r['empresa'], 'contacto' => $r['contacto_nombre'],
                'tipo' => Seguimiento::TIPOS_PENDIENTE[$r['tipo']] ?? '', 'modulo' => (string) $r['modulo'],
                'motivo' => Seguimiento::motivo($r['motivo']), 'detalle' => $r['detalle'], 'grave' => $r['grave'] ? 'Sí' : '',
                'estado' => Seguimiento::ESTADOS_PENDIENTE[$r['estado']][0] ?? '', 'responsable' => (string) $r['responsable'],
                'limite' => Seguimiento::fecha($r['fecha_limite'], false), 'avisado' => Seguimiento::fecha($r['avisado_at']),
            ],
            'referidos' => [
                'fecha' => Seguimiento::fecha($r['created_at']), 'refiere' => $r['refiere_nombre'], 'empresa' => $r['empresa'],
                'nombre' => $r['nombre'] . ($r['empresa_referida'] ? ' — ' . $r['empresa_referida'] : ''), 'telefono' => (string) $r['telefono'],
                'estado' => Seguimiento::ESTADOS_REFERIDO[$r['estado']][0] ?? '', 'vence' => Seguimiento::fecha($r['vence_at'], false),
                'base' => $dinero($r['valor_base']), 'comision' => $dinero($r['comision']), 'pagada' => Seguimiento::fecha($r['pagada_at'], false),
            ],
            default => [
                'fecha' => Seguimiento::fecha($r['fecha_programada'], false) . ($r['hora_programada'] ? ' ' . substr($r['hora_programada'], 0, 5) : ''),
                'empresa' => $r['empresa'], 'contacto' => $r['contacto_nombre'], 'telefono' => (string) $r['contacto_telefono'],
                'etapa' => Seguimiento::etapa($r['etapa'], $sistema), 'estado' => Seguimiento::ESTADOS[$r['estado']][0] ?? '', 'intentos' => (string) $r['intentos'],
                'uso' => Seguimiento::fecha($r['ultimo_uso'], false), 'calificacion' => $r['calificacion'] === null ? '' : Seguimiento::numero($r['calificacion']) . '%',
                'asesor' => (string) $r['asesor'], 'completado' => Seguimiento::fecha($r['completado_at']),
            ],
        };
    }

    public static function filasHtml(string $seccion, array $rows, bool $conMarca, bool $sistema = true): string
    {
        $marca = $seccion === 'llamadas' && $conMarca;
        $cols = count(self::SECCIONES[$seccion]['columnas']) + ($marca ? 1 : 0);
        if ($rows === []) {
            return '<tr><td colspan="' . $cols . '" class="text-center py-5 text-muted"><i class="bi ' . PestanasModulo::pestanas(Seguimiento::RUTA)[$seccion]['icono']
                . ' fs-3 d-block mb-2"></i>No hay registros en esta lista.<div class="small mt-1">' . self::SECCIONES[$seccion]['vacio'] . '</div></td></tr>';
        }
        $e = static fn ($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $chip = static fn (string $t, string $c): string => ' <span class="badge bg-' . $c . ' bg-opacity-10 text-' . $c . '">' . $t . '</span>';
        $html = '';
        foreach ($rows as $r) {
            $v = array_map($e, self::valores($seccion, $r, $sistema));
            if ($seccion === 'llamadas') {
                $v['estado'] = Seguimiento::badge(Seguimiento::ESTADOS, $r['estado'])
                    . (!empty($r['recordar']) ? $chip('Enviar recordatorio', 'warning') : '') . (!empty($r['volver_llamar']) ? $chip('Reportó un problema', 'danger') : '');
                if ($r['asesor'] === null) {
                    $v['asesor'] = '<span class="text-muted fst-italic">Sin asignar</span>';
                }
                if ($r['calificacion'] !== null) {
                    $n = (float) $r['calificacion'];
                    $v['calificacion'] = $chip($v['calificacion'], $n >= 80 ? 'success' : ($n > 40 ? 'warning' : 'danger'));
                }
            } elseif ($seccion === 'pendientes') {
                $v['estado'] = Seguimiento::badge(Seguimiento::ESTADOS_PENDIENTE, $r['estado']);
                $v['grave'] = $r['grave'] ? $chip('Grave', 'danger') : '';
                if (in_array($r['estado'], ['abierto', 'en_proceso'], true) && $r['fecha_limite'] && $r['fecha_limite'] < date('Y-m-d')) {
                    $v['limite'] = '<span class="text-danger fw-semibold">' . $v['limite'] . '</span>';
                }
            } else {
                $v['estado'] = Seguimiento::badge(Seguimiento::ESTADOS_REFERIDO, $r['estado'])
                    . ($r['id_oportunidad_crm'] === null && in_array($r['estado'], ['registrado', 'contactado'], true) ? $chip('Sin CRM', 'warning') : '');
            }
            $html .= '<tr class="seg-row" data-id="' . (int) $r['id'] . '">'
                . ($marca ? '<td class="ps-3 seg-marca"><input type="checkbox" class="form-check-input" value="' . (int) $r['id'] . '" aria-label="Marcar"></td>' : '');
            foreach ($v as $c => $txt) {
                $der = in_array($c, ['base', 'comision'], true) ? ' class="text-end"' : (in_array($c, ['intentos', 'calificacion', 'grave'], true) ? ' class="text-center"' : '');
                $html .= '<td data-col="' . $c . '"' . $der . ($c === 'detalle' ? ' style="max-width:320px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="' . $txt . '"' : '') . '>' . $txt . '</td>';
            }
            $html .= '</tr>';
        }
        return $html;
    }

    public static function info(array $l): string
    {
        $de = $l['total'] > 0 ? ($l['page'] - 1) * $l['perPage'] + 1 : 0;
        return $de . '-' . min($l['page'] * $l['perPage'], $l['total']) . '/' . $l['total'];
    }

    public static function paginacionHtml(int $page, int $pages): string
    {
        $b = static fn (int $n, bool $off, string $i): string => '<button type="button" class="btn btn-outline-secondary" ' . ($off ? 'disabled' : '')
            . ' onclick="SEG_pagina(' . $n . ')"><i class="bi bi-chevron-' . $i . '"></i></button>';
        return $b($page - 1, $page <= 1, 'left') . $b($page + 1, $page >= $pages, 'right');
    }

    /** Llamadas es la dirección del módulo; las otras pestañas llevan su nombre. */
    public static function urlSeccion(string $seccion): string
    {
        return rtrim(BASE_URL, '/') . '/' . Seguimiento::RUTA . ($seccion === 'llamadas' ? '' : '/' . $seccion);
    }

    public static function urlExport(string $accion, string $seccion, array $l): string
    {
        return rtrim(BASE_URL, '/') . '/' . Seguimiento::RUTA . '/' . $accion . '?seccion=' . $seccion
            . '&b=' . urlencode($l['buscar']) . '&orden=' . urlencode(OrdenListado::aCadena($l['orden']));
    }

    /** Ficha para el navegador, con las fechas y etiquetas ya formateadas. */
    private function fichaJs(int $id): array
    {
        $f = $this->service->getFicha($id, $this->nombre());
        $s = $f['seguimiento'];
        $sistema = $this->service->esSistema();
        $fmt = static function (array $filas, callable $fn): array {
            return array_map($fn, $filas);
        };
        return [
            'id' => (int) $s['id'], 'empresa' => $s['empresa'], 'clave' => $s['ruc'], 'ruc' => $s['identificacion'], 'contacto' => $s['contacto_nombre'],
            'id_contacto' => (int) $s['id_usuario_contacto'], 'telefono' => (string) $s['contacto_telefono'], 'correo' => (string) $s['contacto_correo'],
            'etapa' => Seguimiento::etapa($s['etapa'], $sistema), 'estado' => $s['estado'], 'estado_badge' => Seguimiento::badge(Seguimiento::ESTADOS, $s['estado']),
            'asesor' => (string) $s['asesor'], 'intentos' => (int) $s['intentos'], 'notas' => (string) $s['notas'],
            'volver_llamar' => (bool) $s['volver_llamar'], 'recordatorio' => Seguimiento::fecha($s['recordatorio_at']),
            'enviado' => Seguimiento::fecha($s['enviado_at']), 'completado' => Seguimiento::fecha($s['completado_at']),
            'respondido_por' => $s['respondido_por'] === 'cliente' ? 'Respondió el cliente' : ($s['respondido_por'] === 'asesor' ? 'Respondió con el asesor' : ''),
            'calificacion' => $s['calificacion'] === null ? null : Seguimiento::numero($s['calificacion']), 'nps' => $s['nps'],
            'oferta' => Seguimiento::fecha($s['oferta_at']), 'puede_ofrecer' => $f['puede_ofrecer'], 'umbral' => $f['umbral'],
            'excluido' => $f['excluido'] === null ? null : ['motivo' => (string) $f['excluido']['motivo'],
                'fecha' => Seguimiento::fecha($f['excluido']['created_at']), 'usuario' => (string) $f['excluido']['usuario']],
            'no_contactar' => $f['no_contactar'], 'sin_autorizacion' => $f['sin_autorizacion'], 'guion' => $f['guion'],
            'preguntas' => $fmt($f['preguntas'], static fn (array $p): array => [
                'id' => (int) $p['id'], 'texto' => $p['texto'], 'tipo' => $p['tipo'], 'texto_na' => $p['texto_na'],
                'opciones' => $p['opciones'] ? explode('|', $p['opciones']) : [], 'obligatoria' => (bool) $p['obligatoria']]),
            'modulos' => array_map(static fn (string $r, string $n): array => ['ruta' => $r, 'nombre' => $n], array_keys($f['modulos']), array_values($f['modulos'])),
            'compras' => $f['compras'] === null ? null : ['ultima' => Seguimiento::fecha($f['compras']['ultima'], false), 'facturas' => (int) $f['compras']['facturas'],
                          'total' => number_format((float) $f['compras']['total'], 2)],
            'uso' => $f['uso'] === null ? null : ['ultima' => Seguimiento::fecha($f['uso']['ultima'] ?? null), 'dias' => (int) ($f['uso']['dias'] ?? 0),
                      'usuarios' => (int) ($f['uso']['usuarios'] ?? 0), 'modulos' => $f['uso']['modulos']],
            'soporte' => $f['soporte'],
            'intentos_lista' => $fmt($f['intentos'], static fn (array $i): array => [
                'fecha' => Seguimiento::fecha($i['created_at']), 'resultado' => Seguimiento::RESULTADOS[$i['resultado']] ?? $i['resultado'],
                'rellamar' => Seguimiento::fecha($i['rellamar_at']), 'nota' => (string) $i['nota'], 'usuario' => (string) $i['usuario'], 'medio' => $i['medio']]),
            'respuestas' => $fmt($f['respuestas'], static fn (array $r): array => [
                'pregunta' => $r['pregunta'],
                'valor' => $r['no_aplica'] ? 'No aplica' : ($r['valor_num'] !== null ? $r['valor_num'] . ($r['tipo'] === 'escala5' ? ' de 5' : ' de 10') : (string) $r['valor_texto'])]),
            'pendientes' => $fmt($f['pendientes'], static fn (array $p): array => [
                'id' => (int) $p['id'], 'modulo' => (string) $p['modulo'], 'ruta' => (string) $p['ruta_modulo'], 'tipo' => Seguimiento::TIPOS_PENDIENTE[$p['tipo']],
                'detalle' => $p['detalle'], 'estado_badge' => Seguimiento::badge(Seguimiento::ESTADOS_PENDIENTE, $p['estado'])]),
            'videos' => $fmt($f['videos'], static fn (array $v): array => [
                'id' => (int) $v['id'], 'titulo' => $v['titulo'], 'medio' => $v['medio'] === 'correo' ? 'Correo' : 'WhatsApp',
                'fecha' => Seguimiento::fecha($v['created_at']), 'ayudo' => $v['ayudo'], 'revisar' => $v['revisar_desde'] <= date('Y-m-d')]),
            'referidos' => $fmt($f['referidos'], static fn (array $r): array => [
                'nombre' => $r['nombre'], 'empresa' => (string) $r['empresa_referida'], 'estado_badge' => Seguimiento::badge(Seguimiento::ESTADOS_REFERIDO, $r['estado'])]),
            'personas' => $fmt($f['personas'], static fn (array $p): array => [
                'id' => (int) $p['id'], 'nombre' => $p['nombre'], 'nivel' => DatosUsuarioRules::CARGOS[$p['cargo'] ?? ''] ?? ['1' => 'Usuario', '2' => 'Administrador'][(string) ($p['nivel'] ?? '')] ?? '',
                'telefono' => (string) $p['telefono'], 'correo' => (string) $p['correo'],
                'ultimo_uso' => Seguimiento::fecha($p['ultimo_uso'] ?? null, false), 'dias' => (int) ($p['dias_uso'] ?? 0),
                'llamada' => empty($p['llamada_at']) ? '' : Seguimiento::fecha($p['llamada_at'], false) . ' · ' . (Seguimiento::RESULTADOS[$p['llamada']] ?? $p['llamada']),
                'no_contactar' => (bool) ($p['no_contactar'] ?? false), 'sin_autorizacion' => (bool) ($p['sin_autorizacion'] ?? false), 'elegible' => $p['elegible']]),
            'anteriores' => $fmt($f['anteriores'], static fn (array $a): array => [
                'fecha' => Seguimiento::fecha($a['fecha']), 'etapa' => Seguimiento::etapa($a['etapa'], $sistema), 'contacto' => $a['contacto_nombre'],
                'estado_badge' => Seguimiento::badge(Seguimiento::ESTADOS, $a['estado']), 'asesor' => (string) $a['asesor'],
                'calificacion' => $a['calificacion'] === null ? '' : Seguimiento::numero($a['calificacion']) . '%',
                'notas' => (string) $a['notas'], 'pendientes' => (string) $a['pendientes']]),
        ];
    }

    private static function hijoJs(string $tabla, array $r): array
    {
        $comun = ['id' => (int) $r['id'], 'id_seguimiento' => (int) $r['id_seguimiento'], 'empresa' => $r['empresa'], 'contacto' => $r['contacto_nombre'],
                  'fecha' => Seguimiento::fecha($r['created_at']), 'estado' => $r['estado'], 'avisado' => Seguimiento::fecha($r['avisado_at'])];
        if ($tabla === 'seguimiento_pendientes') {
            return $comun + ['tipo' => Seguimiento::TIPOS_PENDIENTE[$r['tipo']], 'modulo' => (string) $r['modulo'], 'motivo' => Seguimiento::motivo($r['motivo']),
                'detalle' => $r['detalle'], 'grave' => (bool) $r['grave'], 'id_responsable' => (int) $r['id_responsable'],
                'fecha_limite' => (string) $r['fecha_limite'], 'solucion' => (string) $r['solucion'], 'resuelto' => Seguimiento::fecha($r['resuelto_at'])];
        }
        return $comun + ['estado_badge' => Seguimiento::badge(Seguimiento::ESTADOS_REFERIDO, $r['estado']), 'refiere' => $r['refiere_nombre'], 'nombre' => $r['nombre'],
            'empresa_referida' => (string) $r['empresa_referida'], 'ruc' => (string) $r['ruc'], 'telefono' => (string) $r['telefono'], 'correo' => (string) $r['correo'],
            'acepta_llamada' => (bool) $r['acepta_llamada'], 'motivo' => (string) $r['motivo'], 'vence' => Seguimiento::fecha($r['vence_at'], false),
            'porcentaje' => Seguimiento::numero($r['porcentaje']), 'fecha_contrato' => Seguimiento::fecha($r['fecha_contrato'], false),
            'valor_base' => $r['valor_base'], 'comision' => $r['comision'], 'forma' => Seguimiento::FORMAS_ENTREGA[$r['forma_entrega'] ?? ''] ?? '',
            'pagada' => Seguimiento::fecha($r['pagada_at'], false), 'referencia' => (string) $r['pago_referencia'], 'en_crm' => $r['id_oportunidad_crm'] !== null,
            'pasos' => \App\Rules\modulos\SeguimientoClientesRules::PASOS_REFERIDO[$r['estado']] ?? []];
    }

    // ─── Acceso ─────────────────────────────────────────────────────────────────

    private function idUsuario(): int
    {
        return (int) ($_SESSION['id_usuario'] ?? 0);
    }

    private function nombre(): string
    {
        static $n = null;
        return $n ??= (string) ((new \App\models\Usuario())->getBasicoPorId($this->idUsuario())['nombre'] ?? 'Equipo de atención');
    }

    private function esAdmin(): bool
    {
        return (int) ($_SESSION['nivel'] ?? 1) >= 2;
    }

    /** Repartir llamadas entre asesores: solo niveles 2 y 3, aunque un nivel 1 tenga acceso total. */
    private function puedeAsignar(): bool
    {
        return $this->esAdmin() && !empty($this->getPermisos()['actualizar']);
    }

    private function filtroAsesor(): ?int
    {
        return empty($this->getPermisos()['todo']) ? $this->idUsuario() : null;
    }

    /** Qué clientes puede elegir en «Nuevo» quien no tiene acceso total (§6); quien vende el sistema no lo usa. */
    private function alcance(): array
    {
        return AlcanceRegistros::resolver($this->getPermisos(), $this->idUsuario(), [(int) ($_SESSION['id_empresa'] ?? 0)]);
    }

    private function medio(): string
    {
        $m = $_POST['medio'] ?? '';
        if (!in_array($m, ['whatsapp', 'correo', 'llamada'], true)) {
            throw new \InvalidArgumentException('Elija WhatsApp o correo.');
        }
        return $m;
    }

    /** Pestañas del módulo que ve el usuario (clave => bool), según /config/permisos-modulos. */
    private function pestanas(): array
    {
        if ($this->pestanasVisibles === null) {
            $v = PestanasModuloService::crear()->visibles((int) ($_SESSION['id_empresa'] ?? 0), $this->idUsuario(), (int) ($_SESSION['nivel'] ?? 1), Seguimiento::RUTA);
            $this->pestanasVisibles = $this->service->esSistema() ? $v : ['referidos' => false] + $v;
        }
        return $this->pestanasVisibles;
    }

    /** La misma regla que dibuja la barra protege los datos y las acciones de cada pestaña. */
    private function exigirSeccion(string $seccion): void
    {
        if (empty($this->pestanas()[$seccion])) {
            throw new \InvalidArgumentException('No tiene habilitada esta pestaña del módulo.');
        }
    }

    /** Sin acceso total solo se trabaja lo asignado o creado por uno mismo. */
    private function exigirPropio(?array $r): void
    {
        if ($r === null) {
            throw new \InvalidArgumentException('El registro no existe.');
        }
        $u = $this->idUsuario();
        $propios = [(int) ($r['id_asesor'] ?? 0), (int) ($r['seg_creador'] ?? $r['created_by'] ?? 0), (int) ($r['id_responsable'] ?? 0)];
        if ($this->filtroAsesor() !== null && !in_array($u, $propios, true)) {
            throw new \InvalidArgumentException('Este seguimiento está a cargo de otro asesor.');
        }
    }

    /** Permiso del módulo en la empresa activa, que queda fijada para todo lo que se consulte. */
    private function requireEquipo(): void
    {
        $this->requireLeer();
        $msg = 'Falta aplicar la actualización de la base de datos del módulo.';
        if ($this->service->disponible()) {
            try {
                $this->service->usarEmpresa((int) ($_SESSION['id_empresa'] ?? 0));
                return;
            } catch (\InvalidArgumentException $e) {
                $msg = $e->getMessage();
            }
        }
        if ($this->esAjaxRequest() || ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $this->json(['ok' => false, 'mensaje' => $msg], 403);
        }
        $this->sinAcceso($msg);
    }

    private function sinAcceso(string $msg): never
    {
        http_response_code(403);
        $this->viewWithLayout('layouts.main', 'modulos/red_contadores_supervision/sin_acceso', ['titulo' => 'Seguimiento a clientes', 'mensaje' => $msg, 'sinPista' => true]);
        exit;
    }

    private function leerJson(callable $fn, string $letra = 'r', ?string $seccion = null): void
    {
        $this->requireEquipo();
        $letra === 'w' ? $this->requireCrear() : null;
        $this->responder(function () use ($fn, $seccion): array {
            $seccion !== null ? $this->exigirSeccion($seccion) : null;
            return $fn();
        });
    }

    private function escribir(string $letra, callable $fn): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            $this->json(['ok' => false, 'mensaje' => 'Método no permitido.'], 405);
        }
        $this->requireEquipo();
        match ($letra) {
            'w' => $this->requireCrear(),
            'd' => $this->requireEliminar(),
            default => $this->requireActualizar(),
        };
        $this->responder(fn (): array => $fn($this->idUsuario()));
    }

    /** Acción sobre un seguimiento: devuelve el mensaje, la dirección de WhatsApp si hay y la ficha al día. */
    private function accion(callable $fn): void
    {
        $this->escribir('u', function (int $u) use ($fn): array {
            $id = (int) ($_POST['id'] ?? 0);
            $this->exigirSeccion('llamadas');
            $this->exigirPropio($this->service->getSeguimiento($id));
            [$msg, $wa] = $this->ejecutar($fn, $id, $u);
            return ['mensaje' => $msg, 'wa' => $wa, 'ficha' => $this->fichaJs($id)];
        });
    }

    private function accionHijo(string $tabla, callable $fn): void
    {
        $this->escribir('u', function (int $u) use ($tabla, $fn): array {
            $id = (int) ($_POST['id'] ?? 0);
            $this->exigirSeccion(['seguimiento_pendientes' => 'pendientes', 'seguimiento_referidos' => 'referidos'][$tabla] ?? 'llamadas');
            $this->exigirPropio($this->service->getHijo($tabla, $id));
            [$msg, $wa] = $this->ejecutar($fn, $id, $u);
            $r = $this->service->getHijo($tabla, $id);
            return ['mensaje' => $msg, 'wa' => $wa]
                + ($tabla === 'seguimiento_videos' ? ['ficha' => $this->fichaJs((int) $r['id_seguimiento'])] : ['registro' => self::hijoJs($tabla, $r)]);
        });
    }

    /** @return array{0:string,1:?string} */
    private function ejecutar(callable $fn, int $id, int $u): array
    {
        // Se resuelven antes de soltar la sesión: el correo puede tardar y no debe bloquear otras pestañas.
        $this->nombre();
        $this->getPermisos();
        if (($_POST['medio'] ?? '') === 'correo' && session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $r = $fn($id, $u);
        return is_array($r) ? [$r[0], $r[1] ?? null] : [$r, null];
    }

    private function responder(callable $fn): void
    {
        try {
            $r = $fn();
        } catch (\InvalidArgumentException $e) {
            $this->json(['ok' => false, 'mensaje' => $e->getMessage()]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3)[2]['function'] ?? '']);
            $this->json(['ok' => false, 'mensaje' => 'No se pudo completar la acción.']);
        }
        $this->json(['ok' => true] + $r);
    }
}
