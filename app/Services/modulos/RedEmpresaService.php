<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\RedContadores;
use App\repositories\modulos\RedEmpresaRepository;
use App\repositories\modulos\RedTareaRepository;
use App\Rules\modulos\RedEmpresaRules;
use App\Services\GuardadoUnicoService;
use App\Services\LogSistemaService;
use PDO;

/**
 * Red Contable — lo que hace la EMPRESA: activar o desactivar la Red, elegir
 * qué trabajos delega, solicitar trabajos (con adjuntos) y escribirle al supervisor.
 *
 * Diseño: docs/diseno/red-contadores-fase1.md
 * Manual: docs/manual/modulos/red-contadores-empresa.md
 */
class RedEmpresaService
{
    /** Clave de GuardadoUnicoService para las solicitudes nuevas. */
    private const MODULO_GUARDADO = 'red_solicitud';

    private PDO $db;
    private RedEmpresaRepository $redRepo;
    private RedTareaRepository $tareaRepo;
    private LogSistemaService $log;
    private GuardadoUnicoService $guardado;

    public function __construct(
        ?RedEmpresaRepository $redRepo = null,
        ?RedTareaRepository $tareaRepo = null,
        ?LogSistemaService $log = null,
        ?GuardadoUnicoService $guardado = null
    ) {
        $this->db        = Database::getConnection();
        $this->redRepo   = $redRepo ?? new RedEmpresaRepository();
        $this->tareaRepo = $tareaRepo ?? new RedTareaRepository();
        $this->log       = $log ?? new LogSistemaService();
        $this->guardado  = $guardado ?? new GuardadoUnicoService();
    }

    public static function crear(): self
    {
        return new self();
    }

    // ─── Activación de la Red ───────────────────────────────────────────────────

    /** Configuración de la Red de la empresa, o null si nunca la activó. */
    public function getRed(int $idEmpresa): ?array
    {
        return $this->redRepo->getPorEmpresa($idEmpresa);
    }

    /**
     * Activa la Red (o la reactiva) con la aceptación de los términos vigentes.
     * Si ya está activa, solo actualiza los trabajos delegados.
     */
    public function activar(int $idEmpresa, array $trabajosCrudos, bool $acepta, string $version, int $idUsuario, int $nivel, ?string $ip): array
    {
        RedEmpresaRules::validarAdministrador($nivel);
        $trabajos = RedContadores::normalizarTrabajos($trabajosCrudos);
        RedEmpresaRules::validarTrabajos($trabajos);

        $this->db->beginTransaction();
        try {
            $this->redRepo->lockEmpresa($idEmpresa);
            $antes = $this->redRepo->getPorEmpresa($idEmpresa);

            if ($antes !== null && $antes['activo'] && (string) $antes['terminos_version'] === RedContadores::TERMINOS_VERSION) {
                // Ya activa con los términos vigentes: solo cambian los trabajos.
                $this->redRepo->actualizarTrabajos((int) $antes['id'], $trabajos, $idUsuario);
                $accion = 'RED_TRABAJOS';
            } elseif ($antes !== null && $antes['activo']) {
                // Activa con términos anteriores (p. ej. v0, que solo autorizaba registrar Ingresos y
                // Egresos): para cambiar los trabajos hay que aceptar los vigentes.
                RedEmpresaRules::validarAceptacion($acepta, $version);
                $this->redRepo->reactivar((int) $antes['id'], $trabajos, RedContadores::TERMINOS_VERSION, $idUsuario, $ip);
                $accion = 'RED_TERMINOS';
            } else {
                RedEmpresaRules::validarAceptacion($acepta, $version);
                if ($antes === null) {
                    $this->redRepo->lockSeudonimos();
                    $this->redRepo->insertar([
                        'id_empresa'       => $idEmpresa,
                        'seudonimo'        => $this->nuevoSeudonimo(),
                        'trabajos'         => $trabajos,
                        'terminos_version' => RedContadores::TERMINOS_VERSION,
                        'id_usuario'       => $idUsuario,
                        'ip'               => $ip,
                    ]);
                } else {
                    $this->redRepo->reactivar((int) $antes['id'], $trabajos, RedContadores::TERMINOS_VERSION, $idUsuario, $ip);
                }
                $accion = 'RED_ACTIVAR';
            }

            $despues = $this->redRepo->getPorEmpresa($idEmpresa);
            $this->log->registrar($idUsuario, $idEmpresa, $accion, 'empresas_red', (int) $despues['id'],
                $antes ? $this->resumenRed($antes) : null, $this->resumenRed($despues));

            $this->db->commit();
            return $despues;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Desactiva la Red. Las solicitudes abiertas no se cancelan solas: quedan
     * congeladas (nadie de la Red puede entrar) hasta que la empresa la reactive
     * o el supervisor las cierre.
     *
     * @return int solicitudes que quedaron abiertas
     */
    public function desactivar(int $idEmpresa, int $idUsuario, int $nivel): int
    {
        RedEmpresaRules::validarAdministrador($nivel);

        $this->db->beginTransaction();
        try {
            $this->redRepo->lockEmpresa($idEmpresa);
            $antes = $this->redRepo->getPorEmpresa($idEmpresa);
            if ($antes === null || !$antes['activo']) {
                throw new \InvalidArgumentException('La Red Contable ya está desactivada.');
            }
            $this->redRepo->desactivar((int) $antes['id'], $idUsuario);
            $abiertas = $this->tareaRepo->contarAbiertas($idEmpresa, RedContadores::ESTADOS_ABIERTOS);

            $this->log->registrar($idUsuario, $idEmpresa, 'RED_DESACTIVAR', 'empresas_red', (int) $antes['id'],
                $this->resumenRed($antes), ['activo' => false, 'solicitudes_abiertas' => $abiertas]);

            $this->db->commit();
            return $abiertas;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function contarAbiertas(int $idEmpresa): int
    {
        return $this->tareaRepo->contarAbiertas($idEmpresa, RedContadores::ESTADOS_ABIERTOS);
    }

    /** R-12345: el número no dice nada de la empresa y no se repite nunca. */
    private function nuevoSeudonimo(): string
    {
        for ($i = 0; $i < 50; $i++) {
            $s = 'R-' . random_int(10000, 99999);
            if (!$this->redRepo->existeSeudonimo($s)) {
                return $s;
            }
        }
        throw new \RuntimeException('No se pudo generar el seudónimo de la empresa.');
    }

    private function resumenRed(array $r): array
    {
        return [
            'activo'           => (bool) $r['activo'],
            'trabajos'         => $r['trabajos'],
            'terminos_version' => $r['terminos_version'],
            'aceptado_at'      => $r['aceptado_at'],
        ];
    }

    // ─── Solicitudes ────────────────────────────────────────────────────────────

    public function getListado(int $idEmpresa, ?int $idUsuarioFiltro, string $buscar, int $page, int $perPage, array $orden): array
    {
        return $this->tareaRepo->getListadoEmpresa($idEmpresa, $idUsuarioFiltro, $buscar, $page, $perPage, $orden);
    }

    /** Tarea con sus adjuntos y los mensajes del canal empresa. */
    public function getSolicitud(int $id, int $idEmpresa): ?array
    {
        $t = $this->tareaRepo->getPorId($id, $idEmpresa);
        if ($t === null) {
            return null;
        }
        $t['adjuntos'] = $this->tareaRepo->getAdjuntos($id, $idEmpresa);
        $t['mensajes'] = $this->tareaRepo->getMensajesEmpresa($id, $idEmpresa);
        return $t;
    }

    /**
     * Crea una solicitud con sus adjuntos. Un reintento con el mismo token devuelve
     * la solicitud ya creada (CLAUDE.md §8, guardado único).
     *
     * @param array $archivos lista de archivos ($_FILES normalizado)
     * @return array{id:int, existia:bool}
     */
    public function crearSolicitud(int $idEmpresa, array $data, array $archivos, $token, int $idUsuario): array
    {
        $datos = RedEmpresaRules::normalizarSolicitud($data);
        RedEmpresaRules::validarCantidadAdjuntos(0, count($archivos));
        foreach ($archivos as $f) {
            RedEmpresaRules::validarAdjunto($f);
        }

        $escritos = [];
        $this->db->beginTransaction();
        try {
            if ($previo = $this->guardado->previo($token, $idEmpresa, self::MODULO_GUARDADO)) {
                $this->db->rollBack();
                return ['id' => (int) $previo['id_registro'], 'existia' => true];
            }

            RedEmpresaRules::validarTrabajoOfrecido($datos['tipo']);
            RedEmpresaRules::validarRedActiva($this->redRepo->getPorEmpresa($idEmpresa), $datos['tipo']);

            $id = $this->tareaRepo->insertar($datos + ['id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario]);
            foreach ($archivos as $f) {
                $escritos[] = $this->guardarArchivo($idEmpresa, $id, $f, $idUsuario);
            }

            $this->log->registrar($idUsuario, $idEmpresa, 'RED_SOLICITUD_CREAR', 'red_tareas', $id, null,
                $datos + ['adjuntos' => count($archivos)]);
            $this->guardado->registrar($token, $idEmpresa, self::MODULO_GUARDADO, $id, '#' . $id, $idUsuario);

            $this->db->commit();
            return ['id' => $id, 'existia' => false];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->borrarArchivos($escritos);
            throw $e;
        }
    }

    public function actualizarSolicitud(int $id, int $idEmpresa, array $data, int $idUsuario): void
    {
        $datos = RedEmpresaRules::normalizarSolicitud($data);

        $this->db->beginTransaction();
        try {
            $antes = $this->tareaRepo->getParaActualizar($id, $idEmpresa);
            if ($antes === null) {
                throw new \InvalidArgumentException('La solicitud no existe.');
            }
            RedEmpresaRules::validarEditable($antes);
            if ($datos['tipo'] !== $antes['tipo']) {
                RedEmpresaRules::validarTrabajoOfrecido($datos['tipo']);
                RedEmpresaRules::validarRedActiva($this->redRepo->getPorEmpresa($idEmpresa), $datos['tipo']);
            }

            $this->tareaRepo->actualizarDatos($id, $idEmpresa, $datos, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'RED_SOLICITUD_EDITAR', 'red_tareas', $id,
                array_intersect_key($antes, $datos), $datos);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function cancelarSolicitud(int $id, int $idEmpresa, string $motivo, int $idUsuario): void
    {
        $motivo = RedEmpresaRules::normalizarMotivo($motivo);

        $this->db->beginTransaction();
        try {
            $antes = $this->tareaRepo->getParaActualizar($id, $idEmpresa);
            if ($antes === null) {
                throw new \InvalidArgumentException('La solicitud no existe.');
            }
            RedEmpresaRules::validarEditable($antes);

            $this->tareaRepo->cancelar($id, $idEmpresa, $motivo, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'RED_SOLICITUD_CANCELAR', 'red_tareas', $id,
                ['estado' => $antes['estado']], ['estado' => 'cancelada', 'motivo' => $motivo]);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    // ─── Adjuntos ───────────────────────────────────────────────────────────────

    /** @return int cantidad agregada */
    public function agregarAdjuntos(int $id, int $idEmpresa, array $archivos, int $idUsuario): int
    {
        if ($archivos === []) {
            throw new \InvalidArgumentException('Elige al menos un archivo.');
        }
        foreach ($archivos as $f) {
            RedEmpresaRules::validarAdjunto($f);
        }

        $escritos = [];
        $this->db->beginTransaction();
        try {
            $tarea = $this->tareaRepo->getParaActualizar($id, $idEmpresa);
            if ($tarea === null) {
                throw new \InvalidArgumentException('La solicitud no existe.');
            }
            RedEmpresaRules::validarAbierta($tarea);
            RedEmpresaRules::validarCantidadAdjuntos($this->tareaRepo->contarAdjuntos($id, $idEmpresa), count($archivos));

            $nombres = [];
            foreach ($archivos as $f) {
                $escritos[] = $this->guardarArchivo($idEmpresa, $id, $f, $idUsuario);
                $nombres[]  = (string) $f['name'];
            }
            $this->log->registrar($idUsuario, $idEmpresa, 'RED_ADJUNTO_AGREGAR', 'red_tareas', $id, null, ['archivos' => $nombres]);

            $this->db->commit();
            return count($archivos);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->borrarArchivos($escritos);
            throw $e;
        }
    }

    /**
     * Quita un adjunto (eliminación lógica: el archivo se conserva en disco para la
     * auditoría). Solo mientras nadie empezó a trabajar en la solicitud.
     */
    public function quitarAdjunto(int $idAdjunto, int $idEmpresa, int $idUsuario): int
    {
        $this->db->beginTransaction();
        try {
            $adj = $this->tareaRepo->getAdjunto($idAdjunto, $idEmpresa);
            if ($adj === null) {
                throw new \InvalidArgumentException('El archivo no existe.');
            }
            $tarea = $this->tareaRepo->getParaActualizar((int) $adj['id_tarea'], $idEmpresa);
            RedEmpresaRules::validarEditable($tarea ?? ['estado' => '']);

            $this->tareaRepo->eliminarAdjunto($idAdjunto, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'RED_ADJUNTO_QUITAR', 'red_tareas', (int) $adj['id_tarea'],
                ['archivo' => $adj['nombre']], null);

            $this->db->commit();
            return (int) $adj['id_tarea'];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Adjunto listo para descargar.
     *
     * @return array{ruta:string, nombre:string, tarea_created_by:int}|null
     */
    public function getArchivoAdjunto(int $idAdjunto, int $idEmpresa): ?array
    {
        $adj = $this->tareaRepo->getAdjunto($idAdjunto, $idEmpresa);
        if ($adj === null) {
            return null;
        }
        $ruta = self::directorioBase() . '/' . ltrim((string) $adj['ruta'], '/');
        if (!is_file($ruta)) {
            return null;
        }
        return ['ruta' => $ruta, 'nombre' => (string) $adj['nombre'], 'tarea_created_by' => (int) $adj['tarea_created_by']];
    }

    /** storage/red: fuera de public/, nunca accesible por URL directa. */
    private static function directorioBase(): string
    {
        return RedContadores::directorioAdjuntos();
    }

    /**
     * Mueve el archivo subido a storage/red/{empresa}/{tarea}/ con un nombre aleatorio
     * (el original solo se guarda en BD) y registra la fila.
     *
     * @return string ruta absoluta escrita (para borrarla si la transacción falla)
     */
    private function guardarArchivo(int $idEmpresa, int $idTarea, array $f, int $idUsuario): string
    {
        $ext = RedEmpresaRules::validarAdjunto($f);
        $relDir = $idEmpresa . '/' . $idTarea;
        $dir = self::directorioBase() . '/' . $relDir;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear la carpeta de adjuntos.');
        }
        $archivo = bin2hex(random_bytes(12)) . '.' . $ext;
        $destino = $dir . '/' . $archivo;

        $movido = is_uploaded_file((string) $f['tmp_name'])
            ? move_uploaded_file((string) $f['tmp_name'], $destino)
            : false;
        if (!$movido) {
            throw new \RuntimeException('No se pudo guardar el archivo «' . $f['name'] . '».');
        }

        $nombre = mb_substr(basename(str_replace('\\', '/', (string) $f['name'])), 0, 200);
        $this->tareaRepo->insertarAdjunto($idTarea, $idEmpresa, $relDir . '/' . $archivo, $nombre, (int) $f['size'], $idUsuario);
        return $destino;
    }

    private function borrarArchivos(array $rutas): void
    {
        foreach ($rutas as $r) {
            if (is_file($r)) {
                @unlink($r);
            }
        }
    }

    // ─── Mensajes ───────────────────────────────────────────────────────────────

    /** La empresa solo escribe en su canal con el supervisor; nunca le llega al contador. */
    public function enviarMensaje(int $id, int $idEmpresa, string $mensaje, int $idUsuario): array
    {
        $mensaje = RedEmpresaRules::normalizarMensaje($mensaje);

        $this->db->beginTransaction();
        try {
            $tarea = $this->tareaRepo->getParaActualizar($id, $idEmpresa);
            if ($tarea === null) {
                throw new \InvalidArgumentException('La solicitud no existe.');
            }
            RedEmpresaRules::validarAbierta($tarea);

            $idMensaje = $this->tareaRepo->insertarMensaje($id, $idEmpresa, $idUsuario, 'empresa', 'empresa', $mensaje);
            $this->log->registrar($idUsuario, $idEmpresa, 'RED_MENSAJE', 'red_tareas', $id, null, ['id_mensaje' => $idMensaje]);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
        return $this->tareaRepo->getMensajesEmpresa($id, $idEmpresa);
    }
}
