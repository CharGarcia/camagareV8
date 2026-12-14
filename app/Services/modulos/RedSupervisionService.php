<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\RedContadores;
use App\repositories\modulos\RedSupervisionRepository;
use App\repositories\modulos\RedTareaRepository;
use App\Rules\modulos\RedEmpresaRules;
use App\Rules\modulos\RedSupervisionRules;
use App\Services\ErrorLogService;
use App\Services\LogSistemaService;
use PDO;

/**
 * Red Contable — el SUPERVISOR de CMG atiende las solicitudes de trabajo de las
 * empresas: asigna quién hace el trabajo y quién lo revisa, fija hasta cuándo tiene
 * acceso, escribe a la empresa y a la Red, y cancela.
 *
 * Paso 4 del diseño (docs/diseno/red-contadores-fase1.md). Entrar a trabajar (modo
 * tarea) es el paso 5.
 */
class RedSupervisionService
{
    private PDO $db;
    private RedSupervisionRepository $repo;
    private RedTareaRepository $tareaRepo;
    private LogSistemaService $log;
    /** @var callable(array,string,string):bool */
    private $enviarCorreo;

    public function __construct(
        ?RedSupervisionRepository $repo = null,
        ?RedTareaRepository $tareaRepo = null,
        ?LogSistemaService $log = null,
        ?callable $enviarCorreo = null
    ) {
        $this->db        = Database::getConnection();
        $this->repo      = $repo ?? new RedSupervisionRepository();
        $this->tareaRepo = $tareaRepo ?? new RedTareaRepository();
        $this->log       = $log ?? new LogSistemaService();
        $this->enviarCorreo = $enviarCorreo ?? static function (array $para, string $asunto, string $html): bool {
            require_once MVC_APP . '/helpers/mail.php';
            return enviar_correo_reporte($para, $asunto, $html);
        };
    }

    public static function crear(): self
    {
        return new self();
    }

    // ─── Consultas ──────────────────────────────────────────────────────────────

    public function getListado(array $estados, string $buscar, int $page, int $perPage, array $orden): array
    {
        return $this->repo->getListado($estados, $buscar, $page, $perPage, $orden);
    }

    public function contarPorEstado(): array
    {
        return $this->repo->contarPorEstado();
    }

    /** Tarea con adjuntos, mensajes de los dos canales y los miembros que pueden tomarla. */
    public function getTarea(int $id): ?array
    {
        $t = $this->repo->getPorId($id);
        if ($t === null) {
            return null;
        }
        $t['adjuntos'] = $this->repo->getAdjuntos($id);
        $t['mensajes'] = $this->repo->getMensajes($id);
        $t['miembros'] = $this->miembrosParaTarea($t);
        return $t;
    }

    /**
     * Miembros activos con lo necesario para elegir: si su nivel alcanza para el trabajo,
     * su carga abierta y si ya conoce la empresa (contador registrado o usuario asignado).
     */
    private function miembrosParaTarea(array $t): array
    {
        $out = [];
        foreach ($this->repo->getMiembrosActivos((int) $t['id_empresa'], RedContadores::ESTADOS_ABIERTOS) as $m) {
            $out[] = [
                'id'                  => (int) $m['id'],
                'nombres'             => (string) $m['nombres'],
                'nivel'               => (string) $m['nivel'],
                'nivel_txt'           => RedContadores::etiquetaNivel($m['nivel']),
                'ciudad'              => (string) ($m['ciudad'] ?? ''),
                'carga'               => (int) $m['carga'],
                'alcanza'             => RedContadores::nivelAlcanzaTrabajo((string) $m['nivel'], (string) $t['tipo']),
                'es_contador_empresa' => !empty($m['es_contador_empresa']),
                'conoce_empresa'      => !empty($m['conoce_empresa']),
            ];
        }
        return $out;
    }

    /** @return array{ruta:string, nombre:string}|null */
    public function getArchivoAdjunto(int $idAdjunto): ?array
    {
        $adj = $this->repo->getAdjunto($idAdjunto);
        if ($adj === null) {
            return null;
        }
        $ruta = RedContadores::directorioAdjuntos() . '/' . ltrim((string) $adj['ruta'], '/');
        return is_file($ruta) ? ['ruta' => $ruta, 'nombre' => (string) $adj['nombre'], 'id_tarea' => (int) $adj['id_tarea']] : null;
    }

    /** Tareas del miembro para su panel (con seudónimo, nunca la empresa real). */
    public function getTareasDeMiembro(int $idContador): array
    {
        $tareas = $this->repo->getTareasDeMiembro($idContador);
        $mensajes = $this->repo->getMensajesRed(array_column($tareas, 'id'));
        foreach ($tareas as &$t) {
            $t['mensajes'] = $mensajes[(int) $t['id']] ?? [];
        }
        return $tareas;
    }

    // ─── Asignar ────────────────────────────────────────────────────────────────

    /**
     * Asigna (o reasigna) la solicitud. Las instrucciones, si vienen, quedan como el
     * primer mensaje del supervisor en el canal de la Red.
     *
     * @return array{correos_enviados: bool, diagnostico: bool}
     */
    public function asignar(int $id, int $idMiembro, int $idRevisor, string $accesoHasta, string $instrucciones, int $idSupervisor, string $valorAcordado = ''): array
    {
        $instrucciones = trim($instrucciones) !== '' ? RedEmpresaRules::normalizarMensaje($instrucciones) : '';
        $valor = RedSupervisionRules::normalizarValorAcordado($valorAcordado);
        $avisar = [];

        $this->db->beginTransaction();
        try {
            $bloqueada = $this->repo->lockTarea($id);
            $tarea = $bloqueada ? $this->repo->getPorId($id) : null;
            if ($tarea === null) {
                throw new \InvalidArgumentException('La solicitud no existe.');
            }
            RedSupervisionRules::validarAbierta($tarea);
            RedSupervisionRules::validarEmpresaDisponible($tarea);

            // Bloqueo de los miembros en orden de id (evita esperas cruzadas).
            $ids = array_values(array_unique(array_filter([$idMiembro, $idRevisor], static fn (int $i): bool => $i > 0)));
            sort($ids);
            $filas = [];
            foreach ($ids as $i) {
                $filas[$i] = $this->repo->lockMiembroActivo($i);
            }
            $miembro = $idMiembro > 0 ? ($filas[$idMiembro] ?? null) : null;
            $revisor = $idRevisor > 0 ? ($filas[$idRevisor] ?? null) : null;
            RedSupervisionRules::validarAsignacion($tarea, $idMiembro, $miembro, $idRevisor, $revisor);
            $hasta = RedSupervisionRules::normalizarAccesoHasta($accesoHasta, $tarea['fecha_limite']);

            $idRev = $idRevisor > 0 ? $idRevisor : null;
            $this->repo->asignar($id, $idMiembro, $idRev, $hasta, $idSupervisor, $valor);
            if ($instrucciones !== '') {
                $this->tareaRepo->insertarMensaje($id, (int) $tarea['id_empresa'], $idSupervisor, 'red', 'supervisor', $instrucciones);
            }

            $antes = ['estado' => $tarea['estado'], 'id_contador' => $tarea['id_contador'], 'id_revisor' => $tarea['id_revisor'], 'acceso_hasta' => $tarea['acceso_hasta'],
                      'valor_acordado' => $tarea['valor_acordado'] ?? null];
            $despues = ['estado' => $tarea['estado'] === 'solicitada' ? 'asignada' : $tarea['estado'],
                        'id_contador' => $idMiembro, 'id_revisor' => $idRev, 'acceso_hasta' => $hasta, 'valor_acordado' => $valor,
                        'instrucciones' => $instrucciones !== ''];
            $this->log->registrar($idSupervisor, (int) $tarea['id_empresa'],
                $tarea['id_contador'] === null ? 'RED_TAREA_ASIGNAR' : 'RED_TAREA_REASIGNAR', 'red_tareas', $id, $antes, $despues);
            $this->db->commit();

            // Se avisa solo a quien recibe algo nuevo.
            if ((int) ($tarea['id_contador'] ?? 0) !== $idMiembro) {
                $avisar[] = [$miembro, 'trabajo'];
            }
            if ($revisor !== null && (int) ($tarea['id_revisor'] ?? 0) !== $idRevisor) {
                $avisar[] = [$revisor, 'revision'];
            }
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $ok = true;
        foreach ($avisar as [$m, $papel]) {
            $ok = $this->avisarAsignacion($m, $papel, $tarea, $hasta) && $ok;
        }

        // Primera asignación de un trabajo con periodo: se toma la foto de los documentos sin
        // asiento para que la Red la encuentre al entrar. No es parte de la asignación: si falla,
        // la asignación queda igual y el supervisor puede diagnosticar a mano.
        $diagnostico = false;
        if (empty($tarea['diagnostico_at']) && RedContadores::esTrabajoConPeriodo((string) $tarea['tipo'])) {
            try {
                $this->actualizarDiagnostico($id, $idSupervisor);
                $diagnostico = true;
            } catch (\Throwable $e) {
                ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'diagnostico_al_asignar', 'id_tarea' => $id]);
            }
        }
        // Revisión contable: también la foto de los hallazgos de Auditoría Contable del periodo.
        if (empty($tarea['hallazgos_at']) && (string) $tarea['tipo'] === 'revision_contable') {
            try {
                $this->actualizarHallazgos($id, $idSupervisor);
            } catch (\Throwable $e) {
                ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'hallazgos_al_asignar', 'id_tarea' => $id]);
            }
        }
        return ['correos_enviados' => $ok, 'diagnostico' => $diagnostico];
    }

    // ─── Mensajes ───────────────────────────────────────────────────────────────

    /** El supervisor escribe a la empresa (canal 'empresa') o a la Red (canal 'red'). */
    public function enviarMensaje(int $id, string $canal, string $mensaje, int $idSupervisor): array
    {
        $canal = RedSupervisionRules::normalizarCanal($canal);
        $mensaje = RedEmpresaRules::normalizarMensaje($mensaje);

        $this->db->beginTransaction();
        try {
            $tarea = $this->repo->lockTarea($id);
            if ($tarea === null) {
                throw new \InvalidArgumentException('La solicitud no existe.');
            }
            RedSupervisionRules::validarAbierta($tarea);
            RedSupervisionRules::validarCanalDisponible($tarea, $canal);
            $idMensaje = $this->tareaRepo->insertarMensaje($id, (int) $tarea['id_empresa'], $idSupervisor, $canal, 'supervisor', $mensaje);
            $this->log->registrar($idSupervisor, (int) $tarea['id_empresa'], 'RED_MENSAJE', 'red_tareas', $id, null,
                ['id_mensaje' => $idMensaje, 'canal' => $canal]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return $this->repo->getMensajes($id);
    }

    // ─── Cancelar ───────────────────────────────────────────────────────────────

    /** Cancela la solicitud y corta el acceso de la Red. El motivo lo ve la empresa. */
    public function cancelar(int $id, string $motivo, int $idSupervisor): void
    {
        $motivo = RedEmpresaRules::normalizarMotivo($motivo);
        $this->db->beginTransaction();
        try {
            $bloqueada = $this->repo->lockTarea($id);
            $tarea = $bloqueada ? $this->repo->getPorId($id) : null;
            if ($tarea === null) {
                throw new \InvalidArgumentException('La solicitud no existe.');
            }
            RedSupervisionRules::validarCancelable($tarea);
            $this->repo->cancelar($id, $motivo, $idSupervisor);
            $this->log->registrar($idSupervisor, (int) $tarea['id_empresa'], 'RED_TAREA_CANCELAR', 'red_tareas', $id,
                ['estado' => $tarea['estado']], ['estado' => 'cancelada', 'motivo' => $motivo, 'por' => 'supervisor']);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ─── Diagnóstico de documentos sin asiento ──────────────────────────────────

    /**
     * Toma la «foto» de los documentos sin asiento del periodo de la tarea: ensaya la generación
     * de cada asiento sin grabar nada (DiagnosticoAsientosService) y guarda en la tarea, en datos,
     * qué le falta a cada uno. La Red la consulta en la pestaña «Sin asiento» del expediente; se
     * toma aquí y no en cada consulta del miembro porque el ensayo es pesado.
     *
     * @return array{pendientes:int, ensayados:int, generables:int, huecos:int, truncado:bool}
     */
    public function actualizarDiagnostico(int $id, int $idSupervisor): array
    {
        $tarea = $this->repo->getPorId($id);
        if ($tarea === null) {
            throw new \InvalidArgumentException('La solicitud no existe.');
        }
        RedSupervisionRules::validarAbierta($tarea);
        RedSupervisionRules::validarEmpresaDisponible($tarea);
        RedSupervisionRules::validarDiagnosticable($tarea);

        // Fuera de toda transacción: el ensayo abre su propia conexión y la revierte.
        $r = DiagnosticoAsientosService::crear()->ensayar((int) $tarea['id_empresa'],
            (string) $tarea['periodo_desde'], (string) $tarea['periodo_hasta']);
        $foto = RedContadores::fotoDiagnostico($r, (string) $tarea['periodo_desde'], (string) $tarea['periodo_hasta']);

        $this->db->beginTransaction();
        try {
            $bloqueada = $this->repo->lockTarea($id);
            if ($bloqueada === null) {
                throw new \InvalidArgumentException('La solicitud no existe.');
            }
            $this->repo->guardarDiagnostico($id, json_encode($foto, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $idSupervisor);
            $this->log->registrar($idSupervisor, (int) $tarea['id_empresa'], 'RED_DIAGNOSTICO', 'red_tareas', $id,
                null, ['periodo' => $foto['desde'] . ' a ' . $foto['hasta']] + $foto['totales']);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return $foto['totales'];
    }

    /**
     * Toma la foto de los hallazgos de Auditoría Contable del periodo (solo detección: no guarda
     * incidencias ni toca el módulo de Auditoría Contable) y la deja en la tarea. La Red la lee en
     * la pestaña «Hallazgos» de su expediente. Solo Revisión contable.
     *
     * @return array{total:int, truncado:bool}
     */
    public function actualizarHallazgos(int $id, int $idSupervisor): array
    {
        $tarea = $this->repo->getPorId($id);
        if ($tarea === null) {
            throw new \InvalidArgumentException('La solicitud no existe.');
        }
        RedSupervisionRules::validarAbierta($tarea);
        RedSupervisionRules::validarEmpresaDisponible($tarea);
        RedSupervisionRules::validarConHallazgos($tarea);

        $hallazgos = (new \App\repositories\modulos\AuditoriaContableRepository())->detectarTodos((int) $tarea['id_empresa'], null,
            (string) $tarea['periodo_desde'], (string) $tarea['periodo_hasta']);
        $foto = RedContadores::fotoHallazgos($hallazgos, (string) $tarea['periodo_desde'], (string) $tarea['periodo_hasta']);

        $this->db->beginTransaction();
        try {
            if ($this->repo->lockTarea($id) === null) {
                throw new \InvalidArgumentException('La solicitud no existe.');
            }
            $this->repo->guardarHallazgos($id, json_encode($foto, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), $idSupervisor);
            $this->log->registrar($idSupervisor, (int) $tarea['id_empresa'], 'RED_HALLAZGOS', 'red_tareas', $id,
                null, ['periodo' => $foto['desde'] . ' a ' . $foto['hasta'], 'total' => $foto['total']]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return ['total' => $foto['total'], 'truncado' => $foto['truncado']];
    }

    // ─── Correos ────────────────────────────────────────────────────────────────

    /** Aviso al miembro: solo el seudónimo de la empresa, nunca su nombre. */
    private function avisarAsignacion(array $m, string $papel, array $tarea, string $hasta): bool
    {
        $trabajo = RedContadores::etiquetaTrabajo((string) $tarea['tipo']);
        $cliente = (string) ($tarea['seudonimo'] ?? '');
        $lineas = [
            $papel === 'trabajo'
                ? 'Tienes un trabajo nuevo en la Red Contable CaMaGaRe: ' . $trabajo . ' para el cliente ' . $cliente . ' (solicitud #' . $tarea['id'] . ').'
                : 'Te eligieron para revisar un trabajo de la Red Contable CaMaGaRe: ' . $trabajo . ' del cliente ' . $cliente . ' (solicitud #' . $tarea['id'] . ').',
        ];
        if (!empty($tarea['fecha_limite'])) {
            $lineas[] = 'Fecha límite: ' . date('d-m-Y', strtotime((string) $tarea['fecha_limite'])) . '.';
        }
        $lineas[] = 'Tu acceso vence el ' . date('d-m-Y H:i', strtotime($hasta)) . '. Las instrucciones están en tu panel de la Red.';

        $html = RedContadores::plantillaCorreo('Hola ' . $m['nombres'], $lineas, 'Ir a mi panel', url_absoluta('/red-contadores'),
            'Recuerda: toda consulta sobre este trabajo se hace al supervisor de CMG, nunca a la empresa.');
        $asunto = $papel === 'trabajo'
            ? 'Trabajo nuevo #' . $tarea['id'] . ' — Red Contable CaMaGaRe'
            : 'Revisión asignada #' . $tarea['id'] . ' — Red Contable CaMaGaRe';
        try {
            $ok = (bool) ($this->enviarCorreo)([(string) $m['correo']], $asunto, $html);
            if (!$ok) {
                error_log('Red Contable: no se envió el correo «' . $asunto . '»: ' . ($GLOBALS['LAST_EMAIL_ERROR'] ?? ''));
            }
            return $ok;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'avisarAsignacion']);
            return false;
        }
    }
}
