<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\RedContadores;
use App\repositories\modulos\RedLecturaRepository;
use App\repositories\modulos\RedObservacionRepository;
use App\repositories\modulos\RedRevisionRepository;
use App\repositories\modulos\RedTareaRepository;
use App\Rules\modulos\RedObservacionRules;
use App\Services\ErrorLogService;
use App\Services\LogSistemaService;
use InvalidArgumentException;

/**
 * Revisión contable de la Red (diseño fase 2, §5.1; paso 6).
 *
 * El miembro lee el expediente y escribe observaciones (tipo, importancia, qué encontró y qué
 * recomienda), cada una enlazada a lo que la originó (una cuenta, un asiento del periodo, un
 * hallazgo de la foto o general), más una conclusión. Entrega; el revisor de la Red (o el
 * supervisor) aprueba, devuelve o descarta cada observación. Con la tarea aprobada, el
 * supervisor publica el informe (conclusión + observaciones aprobadas) y la empresa lo ve y lo
 * descarga en PDF. El miembro solo observa: nada de esto cambia la contabilidad de la empresa.
 */
class RedObservacionService
{
    public const COMO = ['red', 'supervisor'];

    private RedObservacionRepository $repo;
    private RedRevisionRepository $tareas;
    private LogSistemaService $log;
    /** @var callable(array,string,string):bool|null */
    private $enviarCorreo;

    public function __construct(?RedObservacionRepository $repo = null, ?RedRevisionRepository $tareas = null,
                                ?LogSistemaService $log = null, ?callable $enviarCorreo = null)
    {
        $this->repo = $repo ?? new RedObservacionRepository();
        $this->tareas = $tareas ?? new RedRevisionRepository();
        $this->log = $log ?? new LogSistemaService();
        $this->enviarCorreo = $enviarCorreo;
    }

    public static function crear(): self
    {
        return new self();
    }

    // ─── Miembro ────────────────────────────────────────────────────────────────

    /** Nueva observación ($d: tipo, importancia, ref_tipo, ref_id, hallazgo, recomendacion). */
    public function observar(int $idUsuario, int $idTarea, array $d): int
    {
        $ctx = $this->contextoAutor($idUsuario, $idTarea);
        $texto = RedObservacionRules::normalizarTexto($d);
        $ref = $this->referencia($ctx, (string) ($d['ref_tipo'] ?? 'general'), (int) ($d['ref_id'] ?? 0));
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $this->repo->lockTareaObservaciones($idTarea);
            $id = $this->repo->crear($texto + $ref + ['id_tarea' => $idTarea, 'id_empresa' => $ctx['id_empresa']], $idUsuario);
            $this->log->registrar($idUsuario, $ctx['id_empresa'], 'RED_OBSERVACION_CREAR', 'red_observaciones', $id, null,
                ['id_tarea' => $idTarea, 'tipo' => $texto['tipo'], 'importancia' => $texto['importancia'], 'sobre' => $ref['ref_etiqueta']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $id;
    }

    public function corregir(int $idUsuario, int $idObservacion, array $d): void
    {
        $this->accionAutor($idUsuario, $idObservacion, function (array $o, array $ctx) use ($idUsuario, $d): void {
            $texto = RedObservacionRules::normalizarTexto($d);
            $this->repo->actualizar((int) $o['id'], $texto, $idUsuario);
            $this->log->registrar($idUsuario, $ctx['id_empresa'], 'RED_OBSERVACION_CORREGIR', 'red_observaciones', (int) $o['id'],
                ['estado' => $o['estado'], 'tipo' => $o['tipo'], 'importancia' => $o['importancia']],
                ['estado' => 'pendiente', 'tipo' => $texto['tipo'], 'importancia' => $texto['importancia']]);
        });
    }

    public function quitar(int $idUsuario, int $idObservacion): void
    {
        $this->accionAutor($idUsuario, $idObservacion, function (array $o, array $ctx) use ($idUsuario): void {
            $this->repo->eliminar((int) $o['id'], $idUsuario);
            $this->log->registrar($idUsuario, $ctx['id_empresa'], 'RED_OBSERVACION_QUITAR', 'red_observaciones', (int) $o['id'],
                ['estado' => $o['estado']], ['eliminado' => true]);
        });
    }

    public function guardarConclusion(int $idUsuario, int $idTarea, string $conclusion): void
    {
        $ctx = $this->contextoAutor($idUsuario, $idTarea);
        $conclusion = RedObservacionRules::normalizarConclusion($conclusion, false);
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $t = $this->tareas->lockTarea($idTarea);
            $antes = $this->repo->getInforme($idTarea);
            $this->repo->guardarConclusion($idTarea, $conclusion, $idUsuario);
            $this->log->registrar($idUsuario, $ctx['id_empresa'], 'RED_CONCLUSION', 'red_tareas', $idTarea,
                ['conclusion' => $antes['conclusion'] ?? null], ['conclusion' => $conclusion, 'estado' => $t['estado'] ?? null]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Entrega a revisión: con conclusión y sin observaciones devueltas sin corregir. */
    public function entregar(int $idUsuario, int $idTarea): array
    {
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $t = $this->tareas->lockTarea($idTarea);
            if ($t === null || $t['tipo'] !== 'revision_contable' || (int) ($t['contador_usuario'] ?? 0) !== $idUsuario
                || ($t['contador_estado'] ?? '') !== 'aprobado') {
                throw new InvalidArgumentException('Esta tarea no está disponible.');
            }
            if (!in_array($t['estado'], RedContadores::ESTADOS_ENTREGABLES, true)) {
                throw new InvalidArgumentException('Solo se entrega una tarea en proceso o devuelta para corregir (esta está «'
                    . mb_strtolower(RedContadores::etiquetaEstado((string) $t['estado'])) . '»).');
            }
            $inf = $this->repo->getInforme($idTarea);
            RedObservacionRules::normalizarConclusion((string) ($inf['conclusion'] ?? ''), true);
            $n = $this->repo->contar($idTarea);
            if ($n['devuelta'] > 0) {
                throw new InvalidArgumentException('Tienes ' . $n['devuelta'] . ' observación(es) devuelta(s): corrígelas antes de entregar.');
            }
            $this->tareas->cambiarEstadoTarea($idTarea, 'entregada', $idUsuario);
            $this->log->registrar($idUsuario, (int) $t['id_empresa'], 'RED_TAREA_ENTREGAR', 'red_tareas', $idTarea,
                ['estado' => $t['estado']], ['estado' => 'entregada', 'observaciones' => $n['pendiente']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        if (!empty($t['revisor_correo'])) {
            $this->avisar((string) $t['revisor_correo'], (string) $t['revisor_nombres'], 'Revisión contable por revisar #' . $idTarea,
                ['Te entregaron para revisar el trabajo #' . $idTarea . ' (Revisión contable, cliente ' . $t['seudonimo'] . '): '
                 . $n['pendiente'] . ' observación(es) y la conclusión. Ábrelo en el Expediente, pestaña Observaciones.']);
        }
        return $n;
    }

    // ─── Revisor de la Red y supervisor ─────────────────────────────────────────

    /**
     * Aprueba, devuelve o descarta una observación. $como = red | supervisor.
     *
     * @return array{estado:string, estado_tarea:string}
     */
    public function decidir(int $idUsuario, int $idObservacion, string $decision, string $observacion, string $como): array
    {
        $estado = RedObservacionRules::validarDecision($decision);
        $obs = RedObservacionRules::normalizarObservacionRevisor($observacion, $decision);
        if (!in_array($como, self::COMO, true)) {
            throw new InvalidArgumentException('Decisión no válida.');
        }
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $idTarea = $this->repo->getIdTarea($idObservacion);
            $t = $idTarea !== null ? $this->tareas->lockTarea($idTarea) : null;
            $o = $t !== null ? $this->repo->lock($idObservacion) : null;
            if ($t === null || $o === null || !$this->puedeRevisar($t, $como, $idUsuario)
                || !in_array($o['estado'], $como === 'supervisor' ? ['pendiente', 'devuelta'] : ['pendiente'], true)) {
                throw new InvalidArgumentException('Esta observación ya fue decidida o no te toca revisarla.');
            }
            $this->repo->decidir($idObservacion, $estado, $obs !== '' ? $obs : null, $idUsuario);
            $this->log->registrar($idUsuario, (int) $t['id_empresa'], 'RED_OBSERVACION_' . strtoupper($decision), 'red_observaciones',
                $idObservacion, ['estado' => $o['estado']], ['estado' => $estado, 'por' => $como, 'observacion' => $obs]);
            $nuevo = $this->cerrarSiTermino($t, $idUsuario, false);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        $this->avisarCierre($t, $nuevo);
        return ['estado' => $estado, 'estado_tarea' => $nuevo];
    }

    /**
     * Termina la revisión cuando no queda ninguna observación por revisar (p. ej. el miembro
     * entregó solo la conclusión): la tarea queda aprobada.
     */
    public function terminarRevision(int $idUsuario, int $idTarea, string $como): string
    {
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $t = $this->tareas->lockTarea($idTarea);
            if ($t === null || $t['tipo'] !== 'revision_contable' || !$this->puedeRevisar($t, $como, $idUsuario)
                || $t['estado'] === 'en_progreso') {
                throw new InvalidArgumentException('Esta revisión no está disponible.');
            }
            if ($this->repo->contar($idTarea)['pendiente'] > 0) {
                throw new InvalidArgumentException('Todavía hay observaciones por revisar.');
            }
            $nuevo = $this->cerrarSiTermino($t, $idUsuario, true);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        $this->avisarCierre($t, $nuevo);
        return $nuevo;
    }

    /** El supervisor publica el informe de una revisión aprobada; la empresa lo ve desde ese momento. */
    public function publicarInforme(int $idSupervisor, int $idTarea): void
    {
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $t = $this->tareas->lockTarea($idTarea);
            $inf = $t !== null ? $this->repo->getInforme($idTarea) : null;
            if ($t === null || $inf === null || $t['tipo'] !== 'revision_contable') {
                throw new InvalidArgumentException('La solicitud no existe.');
            }
            if ($t['estado'] !== 'aprobada') {
                throw new InvalidArgumentException('El informe se publica cuando la revisión está terminada.');
            }
            if (!empty($inf['informe_publicado_at'])) {
                throw new InvalidArgumentException('El informe ya está publicado.');
            }
            $n = $this->repo->contar($idTarea);
            $this->repo->publicarInforme($idTarea, $idSupervisor);
            (new RedTareaRepository())->insertarMensaje($idTarea, (int) $t['id_empresa'], $idSupervisor, 'empresa', 'supervisor',
                'El informe de la revisión contable está listo: ábrelo en la pestaña «Informe» de esta solicitud.');
            $this->log->registrar($idSupervisor, (int) $t['id_empresa'], 'RED_INFORME_PUBLICAR', 'red_tareas', $idTarea,
                null, ['observaciones_aprobadas' => $n['aprobada']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    // ─── Consultas ──────────────────────────────────────────────────────────────

    /** Observaciones y conclusión para el miembro (autor o revisor), desde el expediente. */
    public function paraMiembro(int $idUsuario, int $idTarea): array
    {
        $ctx = RedLecturaService::crear()->contexto($idUsuario, $idTarea);
        if ($ctx['tipo'] !== 'revision_contable') {
            throw new InvalidArgumentException('Esta consulta no es parte de este trabajo.');
        }
        $t = $this->tareas->getTarea($idTarea);
        $esAutor = $ctx['papel'] === 'trabajo';
        $editable = $esAutor && in_array($ctx['estado'], RedContadores::ESTADOS_ENTREGABLES, true);
        $revisa = !$esAutor && $t !== null && $this->puedeRevisar($t, 'red', $idUsuario);
        $n = $this->repo->contar($idTarea);
        $inf = $this->repo->getInforme($idTarea);
        return [
            'papel'      => $ctx['papel'],
            'editable'   => $editable,
            'revisa'     => $revisa,
            'puede_terminar' => $revisa && $n['pendiente'] === 0 && $t['estado'] !== 'en_progreso',
            'conteo'     => $n,
            'conclusion' => (string) ($inf['conclusion'] ?? ''),
            'filas'      => array_map(function (array $o) use ($editable, $revisa): array {
                $f = self::formatear($o);
                $f['editable'] = $editable && in_array($o['estado'], ['pendiente', 'devuelta'], true);
                $f['puede_decidir'] = $revisa && $o['estado'] === 'pendiente';
                return $f;
            }, $this->repo->listarDeTarea($idTarea)),
        ];
    }

    /** Observaciones, conclusión e informe para el supervisor. */
    public function paraSupervisor(int $idTarea): array
    {
        $t = $this->tareas->getTarea($idTarea);
        $inf = $this->repo->getInforme($idTarea);
        if ($t === null || $inf === null || $t['tipo'] !== 'revision_contable') {
            throw new InvalidArgumentException('La solicitud no existe.');
        }
        $revisa = in_array($t['estado'], RedContadores::ESTADOS_REVISABLES_SUPERVISOR, true);
        $n = $this->repo->contar($idTarea);
        return [
            'conteo'     => $n,
            'conclusion' => (string) ($inf['conclusion'] ?? ''),
            'publicado'  => !empty($inf['informe_publicado_at']) ? date('d-m-Y H:i:s', strtotime((string) $inf['informe_publicado_at'])) : '',
            'publicable' => $t['estado'] === 'aprobada' && empty($inf['informe_publicado_at']),
            'puede_terminar' => $revisa && $n['pendiente'] === 0 && $t['estado'] !== 'en_progreso',
            'filas'      => array_map(static function (array $o) use ($revisa): array {
                $f = self::formatear($o);
                $f['puede_decidir'] = $revisa && in_array($o['estado'], ['pendiente', 'devuelta'], true);
                return $f;
            }, $this->repo->listarDeTarea($idTarea)),
        ];
    }

    /**
     * Informe publicado para la empresa (solo la suya): conclusión y observaciones aprobadas.
     * Sin nombres de los miembros de la Red. null si todavía no está publicado.
     */
    public function informeEmpresa(int $idTarea, int $idEmpresa): ?array
    {
        $inf = $this->repo->getInforme($idTarea);
        if ($inf === null || (int) $inf['id_empresa'] !== $idEmpresa || $inf['tipo'] !== 'revision_contable'
            || empty($inf['informe_publicado_at'])) {
            return null;
        }
        $filas = array_map(static fn (array $o): array => self::formatear($o), $this->repo->listarDeTarea($idTarea, ['aprobada']));
        $porTipo = array_fill_keys(array_keys(RedContadores::OBS_TIPOS), 0);
        foreach ($filas as $f) {
            $porTipo[$f['tipo']]++;
        }
        return [
            'id'         => $idTarea,
            'periodo'    => RedContadores::textoPeriodo((string) $inf['periodo_desde'], (string) $inf['periodo_hasta']),
            'publicado'  => date('d-m-Y H:i:s', strtotime((string) $inf['informe_publicado_at'])),
            'conclusion' => (string) $inf['conclusion'],
            'por_tipo'   => $porTipo,
            'filas'      => $filas,
        ];
    }

    public static function formatear(array $o): array
    {
        [$txt, $color] = RedContadores::OBS_ESTADOS[$o['estado']] ?? [ucfirst((string) $o['estado']), 'secondary'];
        return [
            'id'              => (int) $o['id'],
            'tipo'            => (string) $o['tipo'],
            'tipo_txt'        => RedContadores::OBS_TIPOS[$o['tipo']] ?? (string) $o['tipo'],
            'importancia'     => (string) $o['importancia'],
            'importancia_txt' => RedContadores::OBS_IMPORTANCIAS[$o['importancia']] ?? (string) $o['importancia'],
            'ref_tipo'        => (string) $o['ref_tipo'],
            'sobre'           => (string) ($o['ref_etiqueta'] ?? 'General'),
            'id_asiento'      => $o['ref_tipo'] === 'asiento' ? (int) $o['ref_id'] : null,
            'hallazgo'        => (string) $o['hallazgo'],
            'recomendacion'   => (string) ($o['recomendacion'] ?? ''),
            'estado'          => (string) $o['estado'],
            'estado_txt'      => $txt,
            'estado_color'    => $color,
            'observacion'     => (string) ($o['observacion_revisor'] ?? ''),
            'decidido'        => !empty($o['decidido_at']) ? date('d-m-Y H:i:s', strtotime((string) $o['decidido_at'])) : '',
            'fecha'           => date('d-m-Y H:i:s', strtotime((string) $o['created_at'])),
        ];
    }

    // ─── Internos ───────────────────────────────────────────────────────────────

    private function contextoAutor(int $idUsuario, int $idTarea): array
    {
        $ctx = RedLecturaService::crear()->contexto($idUsuario, $idTarea);
        if ($ctx['tipo'] !== 'revision_contable' || $ctx['papel'] !== 'trabajo') {
            throw new InvalidArgumentException('Solo quien hace una Revisión contable puede escribir observaciones.');
        }
        if (!in_array($ctx['estado'], RedContadores::ESTADOS_ENTREGABLES, true)) {
            throw new InvalidArgumentException('Las observaciones se escriben con la tarea en proceso o devuelta para corregir (esta está «'
                . mb_strtolower(RedContadores::etiquetaEstado($ctx['estado'])) . '»).');
        }
        return $ctx;
    }

    private function accionAutor(int $idUsuario, int $idObservacion, callable $fn): void
    {
        $idTarea = $this->repo->getIdTarea($idObservacion);
        if ($idTarea === null) {
            throw new InvalidArgumentException('La observación ya no existe.');
        }
        $ctx = $this->contextoAutor($idUsuario, $idTarea);
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $this->repo->lockTareaObservaciones($idTarea);
            $o = $this->repo->lock($idObservacion);
            if ($o === null || (int) $o['created_by'] !== $idUsuario || !in_array($o['estado'], ['pendiente', 'devuelta'], true)) {
                throw new InvalidArgumentException('Esta observación ya fue revisada: no se puede cambiar.');
            }
            $fn($o, $ctx);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * A qué se refiere la observación, validado contra la empresa y el periodo de la tarea. La
     * etiqueta se arma aquí (no la manda el navegador).
     */
    private function referencia(array $ctx, string $tipo, int $id): array
    {
        $lec = new RedLecturaRepository();
        $sin = ['ref_tipo' => 'general', 'ref_id' => null, 'ref_origen' => null, 'ref_etiqueta' => 'General'];
        switch ($tipo) {
            case 'general':
                return $sin;
            case 'cuenta':
                $c = $id > 0 ? $lec->getCuenta($ctx['id_empresa'], $id) : null;
                if ($c === null) {
                    throw new InvalidArgumentException('La cuenta no existe en el plan de la empresa.');
                }
                return ['ref_tipo' => 'cuenta', 'ref_id' => (int) $c['id'], 'ref_origen' => null,
                        'ref_etiqueta' => mb_substr('Cuenta ' . $c['codigo'] . ' - ' . $c['nombre'], 0, 200)];
            case 'asiento':
                $a = $id > 0 ? $lec->getAsiento($ctx['id_empresa'], $id, $ctx['desde'], $ctx['hasta']) : null;
                if ($a === null) {
                    throw new InvalidArgumentException('El asiento no existe o es de fuera del periodo de la tarea.');
                }
                return ['ref_tipo' => 'asiento', 'ref_id' => (int) $a['id'], 'ref_origen' => (string) $a['modulo_origen'],
                        'ref_etiqueta' => mb_substr('Asiento ' . trim($a['tipo_comprobante'] . ' ' . $a['numero_comprobante'])
                            . ' del ' . date('d-m-Y', strtotime((string) $a['fecha_asiento'])), 0, 200)];
            case 'hallazgo':
                $foto = $lec->getHallazgos($ctx['id_tarea']);
                foreach ($foto['filas'] ?? [] as $h) {
                    if ((int) $h['n'] === $id) {
                        return ['ref_tipo' => 'hallazgo', 'ref_id' => $id, 'ref_origen' => null,
                                'ref_etiqueta' => mb_substr('Hallazgo ' . $id . ': ' . $h['tipo_txt'] . ' — ' . $h['origen_txt']
                                    . ($h['numero'] !== '' ? ' ' . $h['numero'] : ''), 0, 200)];
                    }
                }
                throw new InvalidArgumentException('Ese hallazgo ya no está en la foto. Recarga la pestaña Hallazgos.');
            default:
                throw new InvalidArgumentException('Indica sobre qué es la observación.');
        }
    }

    private function puedeRevisar(array $t, string $como, int $idUsuario): bool
    {
        if ($t['tipo'] !== 'revision_contable') {
            return false;
        }
        if ($como === 'supervisor') {
            return in_array($t['estado'], RedContadores::ESTADOS_REVISABLES_SUPERVISOR, true);
        }
        return $como === 'red'
            && self::verdadero($t['empresa_activa'] ?? false) && self::verdadero($t['red_activa'] ?? false)
            && in_array($t['estado'], RedContadores::ESTADOS_REVISABLES, true)
            && (int) ($t['revisor_usuario'] ?? 0) === $idUsuario && ($t['revisor_estado'] ?? '') === 'aprobado'
            && (int) ($t['contador_usuario'] ?? 0) !== $idUsuario;
    }

    /**
     * Mismo criterio que la fase 1: sin nada por revisar, la tarea se cierra (aprobada o devuelta).
     * $forzar: el revisor la termina aunque no se haya decidido nada en esta entrega.
     */
    private function cerrarSiTermino(array $t, int $idUsuario, bool $forzar): string
    {
        $n = $this->repo->contar((int) $t['id']);
        $nuevo = $t['estado'] === 'entregada' ? 'en_revision' : (string) $t['estado'];
        if ($n['pendiente'] === 0 && $t['estado'] !== 'en_progreso' && ($forzar || $n['aprobada'] + $n['devuelta'] + $n['descartada'] > 0)) {
            $nuevo = $n['devuelta'] > 0 ? 'devuelta' : 'aprobada';
        }
        if ($nuevo !== $t['estado']) {
            $this->tareas->cambiarEstadoTarea((int) $t['id'], $nuevo, $idUsuario);
            $this->log->registrar($idUsuario, (int) $t['id_empresa'], 'RED_TAREA_REVISION', 'red_tareas', (int) $t['id'],
                ['estado' => $t['estado']], ['estado' => $nuevo] + $n);
        }
        return $nuevo;
    }

    private function avisarCierre(array $t, string $nuevo): void
    {
        if ($nuevo === $t['estado'] || !in_array($nuevo, ['devuelta', 'aprobada'], true) || empty($t['contador_correo'])) {
            return;
        }
        $this->avisar((string) $t['contador_correo'], (string) $t['contador_nombres'],
            ($nuevo === 'aprobada' ? 'Revisión contable aprobada #' : 'Observaciones devueltas para corregir #') . $t['id'],
            [$nuevo === 'aprobada'
                ? 'Se revisó tu trabajo #' . $t['id'] . ' (Revisión contable, cliente ' . $t['seudonimo'] . '). El supervisor de CMG publicará el informe a la empresa.'
                : 'Te devolvieron observaciones del trabajo #' . $t['id'] . ' (cliente ' . $t['seudonimo'] . ') para corregir. En el Expediente, pestaña Observaciones, verás qué cambiar; luego vuelve a entregar.']);
    }

    private function avisar(string $correo, string $nombres, string $asunto, array $lineas): void
    {
        try {
            $enviar = $this->enviarCorreo ?? static function (array $para, string $asunto, string $html): bool {
                require_once MVC_APP . '/helpers/mail.php';
                return enviar_correo_reporte($para, $asunto, $html);
            };
            $html = RedContadores::plantillaCorreo('Hola ' . $nombres, $lineas, 'Ir a mi panel', url_absoluta('/red-contadores'),
                'Toda consulta sobre este trabajo se hace al supervisor de CMG, nunca a la empresa.');
            $enviar([$correo], $asunto . ' — Red Contable CaMaGaRe', $html);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'avisar']);
        }
    }

    private static function verdadero(mixed $v): bool
    {
        return $v === true || $v === 1 || $v === '1' || $v === 't' || $v === 'true';
    }
}
