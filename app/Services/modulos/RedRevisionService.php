<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\RedContadores;
use App\Helpers\RedTarea;
use App\repositories\modulos\EgresoRepository;
use App\repositories\modulos\IngresoRepository;
use App\repositories\modulos\RedRevisionRepository;
use App\Rules\modulos\EgresoRules;
use App\Rules\modulos\IngresoRules;
use App\Services\ErrorLogService;
use App\Services\LogSistemaService;
use InvalidArgumentException;

/**
 * Red Contable — documentos «en revisión» (diseño §7 y §8). Un solo lugar para las reglas
 * que comparten Ingresos y Egresos:
 *
 *  - Lo que se registra en modo tarea nace en_revision: reserva el saldo de lo que cobra o
 *    paga, pero no tiene asiento ni cuenta en bancos ni en reportes hasta que se aprueba.
 *  - Lo decide el servidor (la sesión), nunca el formulario: nadie más puede crear un
 *    documento en_revision.
 *  - En modo tarea solo se edita lo que el miembro registró en ESA tarea y aún no se aprueba.
 *  - Fuera del modo tarea un documento en_revision no se edita, anula ni elimina: lo
 *    resuelve la revisión de la Red (paso 7).
 */
class RedRevisionService
{
    public const ESTADO = 'en_revision';

    private RedRevisionRepository $repo;
    private ?LogSistemaService $log;
    /** @var callable(array,string,string):bool|null */
    private $enviarCorreo;

    public function __construct(?RedRevisionRepository $repo = null, ?LogSistemaService $log = null, ?callable $enviarCorreo = null)
    {
        $this->repo = $repo ?? new RedRevisionRepository();
        $this->log  = $log;
        $this->enviarCorreo = $enviarCorreo;
    }

    public static function crear(): self
    {
        return new self();
    }

    public static function esEnRevision(?array $doc): bool
    {
        return ($doc['estado'] ?? null) === self::ESTADO;
    }

    /**
     * Estado con el que se guarda un documento nuevo: en_revision en modo tarea; si no, el
     * que pidió el llamador, salvo en_revision, que fuera del modo tarea no se acepta.
     */
    public static function estadoAlCrear(?string $pedido): string
    {
        if (RedTarea::activa()) {
            return self::ESTADO;
        }
        return ($pedido === null || $pedido === '' || $pedido === self::ESTADO) ? 'registrado' : $pedido;
    }

    /**
     * ¿Se puede modificar este documento? Llamar con el registro ORIGINAL (antes de editar).
     *
     * @param string $tabla ingresos_cabecera | egresos_cabecera
     */
    public function validarEdicion(array $original, string $tabla, int $idRegistro, int $idEmpresa, int $idUsuario): void
    {
        if (RedTarea::activa()) {
            $d = RedTarea::datos();
            $item = self::esEnRevision($original) ? $this->repo->getItemDeRegistro($tabla, $idRegistro, $idEmpresa) : null;
            if ($item === null
                || (int) $item['id_tarea'] !== (int) $d['id']
                || (int) ($original['created_by'] ?? 0) !== $idUsuario
                || !in_array($item['estado_revision'], ['pendiente', 'devuelto'], true)) {
                throw new InvalidArgumentException('En la tarea solo puedes modificar lo que registraste en ella y aún no se revisa.');
            }
            return;
        }
        if (self::esEnRevision($original)) {
            throw new InvalidArgumentException('Este documento lo registró la Red Contable y espera revisión: no se puede modificar hasta que se apruebe o se rechace.');
        }
    }

    /** Anular o eliminar: nunca a un documento en revisión (fuera del flujo de revisión). */
    public static function validarNoEnRevision(?array $doc, string $accion): void
    {
        if (self::esEnRevision($doc)) {
            throw new InvalidArgumentException('Este documento lo registró la Red Contable y espera revisión: no se puede ' . $accion . ' hasta que se apruebe o se rechace.');
        }
    }

    /**
     * Seguimiento automático (diseño §8): lo llama LogSistemaService::registrar() en la misma
     * conexión y transacción del Service. Anota el documento en la tarea cuando, en modo
     * tarea, se crea o modifica un registro de la tabla del trabajo en la empresa de la tarea.
     */
    public function seguir(int $idUsuario, ?int $idEmpresa, string $accion, string $tabla, ?int $idRegistro): void
    {
        $d = RedTarea::datos();
        $t = RedTarea::trabajo();
        if ($d === null || $t === null || $idRegistro === null || $idRegistro <= 0
            || $tabla !== ($t['tabla'] ?? null) || (int) $idEmpresa !== (int) $d['id_empresa']
            || !self::esAccionDeSeguimiento($accion)) {
            return;
        }
        $this->repo->registrarItem((int) $d['id'], (int) $d['id_empresa'], $tabla, $idRegistro, $idUsuario);
    }

    /** CREAR, ACTUALIZAR y sus variantes (ACTUALIZAR_EGRESO…); nunca anular ni eliminar. */
    private static function esAccionDeSeguimiento(string $accion): bool
    {
        return $accion === 'CREAR' || str_starts_with($accion, 'ACTUALIZAR');
    }

    // ═══ Paso 7: entregar, revisar y cerrar la tarea ═══════════════════════════════

    /**
     * Quien hizo el trabajo lo entrega a revisión. Hace falta al menos un registro por
     * revisar y ninguno devuelto sin corregir (al corregirlo vuelve a «por revisar», §8).
     *
     * @return array la tarea (para el aviso)
     */
    public function entregar(int $idUsuario, int $idTarea): array
    {
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $t = $this->repo->lockTarea($idTarea);
            if ($t === null || (int) ($t['contador_usuario'] ?? 0) !== $idUsuario || ($t['contador_estado'] ?? '') !== 'aprobado') {
                throw new InvalidArgumentException('Esta tarea no está disponible.');
            }
            if (!in_array($t['estado'], RedContadores::ESTADOS_ENTREGABLES, true)) {
                throw new InvalidArgumentException('Solo se entrega una tarea en proceso o devuelta para corregir (esta está «'
                    . mb_strtolower(RedContadores::etiquetaEstado((string) $t['estado'])) . '»).');
            }
            $n = $this->repo->contarItems($idTarea);
            if ($n['devuelto'] > 0) {
                throw new InvalidArgumentException('Tienes ' . $n['devuelto'] . ' registro(s) devuelto(s): corrígelos en la tarea antes de entregar. Si no estás de acuerdo con la observación, escribe al supervisor.');
            }
            if ($n['pendiente'] === 0) {
                throw new InvalidArgumentException('No hay registros nuevos para revisar. Registra al menos un documento en la tarea o, si no había nada que hacer, escribe al supervisor.');
            }
            $this->repo->cambiarEstadoTarea($idTarea, 'entregada', $idUsuario);
            $this->log()->registrar($idUsuario, (int) $t['id_empresa'], 'RED_TAREA_ENTREGAR', 'red_tareas', $idTarea,
                ['estado' => $t['estado']], ['estado' => 'entregada', 'por_revisar' => $n['pendiente']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        if (!empty($t['revisor_correo'])) {
            $this->avisar((string) $t['revisor_correo'], (string) $t['revisor_nombres'], 'Registros por revisar #' . $idTarea,
                ['Te entregaron para revisar el trabajo #' . $idTarea . ' (' . RedContadores::etiquetaTrabajo((string) $t['tipo'])
                 . ', cliente ' . $t['seudonimo'] . '): ' . $n['pendiente'] . ' registro(s).']);
        }
        return $t;
    }

    /**
     * Lo que ve quien revisa: la tarea (con seudónimo), sus registros con el documento
     * completo (líneas y formas de pago) y si puede decidir ahora.
     */
    public function getRevision(int $idUsuario, int $idTarea, bool $esSupervisor): array
    {
        $t = $this->repo->getTarea($idTarea);
        if ($t === null || (!$esSupervisor && !$this->esSuRevision($t, $idUsuario))) {
            throw new InvalidArgumentException('Esta revisión no está disponible.');
        }
        $items = $this->repo->getItemsDeTareas([$idTarea])[$idTarea] ?? [];
        $porTabla = [];
        foreach ($items as &$it) {
            $tabla = (string) $it['tabla'];
            $porTabla[$tabla] ??= $this->servicioDocumento($tabla);
            $doc = $porTabla[$tabla]->getPorId((int) $it['id_registro'], (int) $it['id_empresa']);
            $it['detalles'] = $doc['detalles'] ?? [];
            $it['pagos']    = $doc['pagos'] ?? [];
            $it['observaciones_documento'] = (string) ($doc['observaciones'] ?? '');
            $it['concepto'] = (string) ($doc['concepto_documento']['nombre'] ?? '');
            $it['puede_decidir'] = $this->puedeDecidirItem($t, $it, $esSupervisor);
        }
        unset($it);
        return [
            'tarea'  => $t,
            'items'  => $items,
            'conteo' => $this->repo->contarItems($idTarea),
            'abierta_a_revision' => in_array($t['estado'], $esSupervisor ? RedContadores::ESTADOS_REVISABLES_SUPERVISOR : RedContadores::ESTADOS_REVISABLES, true),
        ];
    }

    /**
     * Aprobar, devolver o rechazar un registro. Todo en una transacción con la tarea
     * bloqueada: el documento (registrado / sigue en revisión / anulado), el registro y el
     * estado de la tarea. Sin registros por revisar, la tarea se cierra: «aprobada» si no
     * quedó nada devuelto, «devuelta» si sí (vuelve a quien la hizo para corregir).
     *
     * @return array{estado_tarea:string, cambio:bool, conteo:array}
     */
    public function resolver(int $idUsuario, int $idItem, string $decision, string $observacion, bool $esSupervisor): array
    {
        $estadoItem = RedContadores::DECISIONES[$decision] ?? null;
        if ($estadoItem === null) {
            throw new InvalidArgumentException('Decisión no válida.');
        }
        $obs = self::normalizarObservacion($observacion);
        if ($decision !== 'aprobar' && mb_strlen($obs) < 5) {
            throw new InvalidArgumentException($decision === 'devolver'
                ? 'Escribe qué hay que corregir: es lo que verá quien hizo el trabajo.'
                : 'Escribe por qué se rechaza: el documento se anulará.');
        }

        $db = Database::getConnection();
        $post = null;
        $svc = null;
        $db->beginTransaction();
        try {
            // Orden de bloqueo fijo: tarea → registro.
            $idTarea = $this->repo->getIdTareaDeItem($idItem);
            $t = $idTarea !== null ? $this->repo->lockTarea($idTarea) : null;
            if ($t === null || (!$esSupervisor && !$this->esSuRevision($t, $idUsuario))) {
                throw new InvalidArgumentException('Esta revisión no está disponible.');
            }
            $item = $this->repo->lockItem($idItem);
            if ($item === null || (int) $item['id_tarea'] !== (int) $t['id']) {
                throw new InvalidArgumentException('Este registro ya no está en la revisión.');
            }
            if (!$this->puedeDecidirItem($t, $item, $esSupervisor)) {
                throw new InvalidArgumentException('Este registro ya fue revisado o la tarea no está en revisión.');
            }

            $svc = $this->servicioDocumento((string) $item['tabla']);
            $idDoc = (int) $item['id_registro'];
            $idEmpresa = (int) $item['id_empresa'];
            try {
                if ($decision === 'aprobar') {
                    $post = $svc->aprobarRevision($idDoc, $idEmpresa, $idUsuario);
                } elseif ($decision === 'rechazar') {
                    $svc->anular($idDoc, $idEmpresa, $idUsuario, true);
                }
            } catch (\PDOException | InvalidArgumentException $e) {
                throw $e;
            } catch (\Exception $e) {
                // Los servicios avisan con \Exception (período cerrado, pago con tarjeta…).
                throw new InvalidArgumentException($e->getMessage(), 0, $e);
            }

            $this->repo->resolverItem($idItem, $estadoItem, $obs !== '' ? $obs : null, $idUsuario);
            $this->log()->registrar($idUsuario, $idEmpresa, 'RED_ITEM_' . strtoupper($decision), 'red_tareas_items', $idItem,
                ['estado_revision' => $item['estado_revision']],
                ['estado_revision' => $estadoItem, 'observacion' => $obs, 'tabla' => $item['tabla'], 'id_registro' => $idDoc,
                 'por' => $esSupervisor ? 'supervisor' : 'revisor']);

            $n = $this->repo->contarItems((int) $t['id']);
            $nuevo = $t['estado'] === 'entregada' ? 'en_revision' : (string) $t['estado'];
            // Una tarea aún en proceso (el supervisor destraba una abandonada) no se cierra sola.
            if ($n['pendiente'] === 0 && $t['estado'] !== 'en_progreso') {
                $nuevo = $n['devuelto'] > 0 ? 'devuelta' : 'aprobada';
            }
            if ($nuevo !== $t['estado']) {
                $this->repo->cambiarEstadoTarea((int) $t['id'], $nuevo, $idUsuario);
                $this->log()->registrar($idUsuario, (int) $t['id_empresa'], 'RED_TAREA_REVISION', 'red_tareas', (int) $t['id'],
                    ['estado' => $t['estado']], ['estado' => $nuevo] + $n);
            }
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Asiento, recibos emitidos y saldos: FUERA de la transacción, como al guardar.
        if ($post !== null) {
            try {
                $svc->tareasPostCommit((int) $item['id_registro'], $post);
            } catch (\Throwable $e) {
                ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'resolver.tareasPostCommit']);
            }
        }

        if ($nuevo !== $t['estado'] && in_array($nuevo, ['devuelta', 'aprobada'], true) && !empty($t['contador_correo'])) {
            $this->avisar((string) $t['contador_correo'], (string) $t['contador_nombres'],
                ($nuevo === 'aprobada' ? 'Trabajo aprobado #' : 'Trabajo devuelto para corregir #') . $t['id'],
                $nuevo === 'aprobada'
                    ? ['Se revisó tu trabajo #' . $t['id'] . ' (cliente ' . $t['seudonimo'] . '): ' . $n['aprobado'] . ' registro(s) aprobado(s)'
                       . ($n['rechazado'] > 0 ? ' y ' . $n['rechazado'] . ' rechazado(s)' : '') . '.']
                    : ['Te devolvieron ' . $n['devuelto'] . ' registro(s) del trabajo #' . $t['id'] . ' (cliente ' . $t['seudonimo']
                       . ') para corregir. En tu panel verás qué hay que corregir; luego vuelve a entregarlo.']);
        }
        return ['estado_tarea' => $nuevo, 'cambio' => $nuevo !== $t['estado'], 'conteo' => $n];
    }

    /** Resumen de los registros de varias tareas (para el panel del miembro). */
    public function getItemsDeTareas(array $idsTareas): array
    {
        return $this->repo->getItemsDeTareas($idsTareas);
    }

    /** Cuántos registros de la tarea hay en cada estado de revisión. */
    public function contarItems(int $idTarea): array
    {
        return $this->repo->contarItems($idTarea);
    }

    public function contarAprobadosDeMiembro(int $idContador): int
    {
        return $this->repo->contarAprobadosDeMiembro($idContador);
    }

    // ─── Apoyo del paso 7 ───────────────────────────────────────────────────────

    /** ¿Es el revisor (miembro activo) de la tarea, con la empresa y su Red activas? */
    private function esSuRevision(array $t, int $idUsuario): bool
    {
        return $t['id_revisor'] !== null
            && (int) ($t['revisor_usuario'] ?? 0) === $idUsuario
            && ($t['revisor_estado'] ?? '') === 'aprobado'
            && (int) ($t['contador_usuario'] ?? 0) !== $idUsuario
            && self::verdadero($t['empresa_activa'] ?? false)
            && self::verdadero($t['red_activa'] ?? false);
    }

    /**
     * El revisor decide lo «por revisar» con la tarea entregada o en revisión. El supervisor
     * además lo devuelto, y también con la tarea devuelta (última palabra).
     */
    private function puedeDecidirItem(array $t, array $item, bool $esSupervisor): bool
    {
        if ($esSupervisor) {
            return in_array($t['estado'], RedContadores::ESTADOS_REVISABLES_SUPERVISOR, true)
                && in_array($item['estado_revision'], ['pendiente', 'devuelto'], true);
        }
        return in_array($t['estado'], RedContadores::ESTADOS_REVISABLES, true) && $item['estado_revision'] === 'pendiente';
    }

    /** @return IngresoService|EgresoService */
    private function servicioDocumento(string $tabla): object
    {
        return match ($tabla) {
            'ingresos_cabecera' => new IngresoService(new IngresoRepository(), new IngresoRules(), new LogSistemaService()),
            'egresos_cabecera'  => new EgresoService(new EgresoRepository(), new EgresoRules(), new LogSistemaService()),
            default             => throw new InvalidArgumentException('Este tipo de registro no se revisa en la Red.'),
        };
    }

    private static function normalizarObservacion(string $txt): string
    {
        $txt = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r\n", "\n", $txt)) ?? '');
        return mb_substr($txt, 0, 1000);
    }

    private static function verdadero($v): bool
    {
        return $v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1';
    }

    private function log(): LogSistemaService
    {
        return $this->log ??= new LogSistemaService();
    }

    /** Aviso por correo: solo el seudónimo del cliente, nunca la empresa. No rompe el flujo. */
    private function avisar(string $correo, string $nombres, string $asunto, array $lineas): void
    {
        try {
            $enviar = $this->enviarCorreo ?? static function (array $para, string $asunto, string $html): bool {
                require_once MVC_APP . '/helpers/mail.php';
                return enviar_correo_reporte($para, $asunto, $html);
            };
            $html = RedContadores::plantillaCorreo('Hola ' . $nombres, $lineas, 'Ir a mi panel', url_absoluta('/red-contadores'),
                'Toda consulta sobre este trabajo se hace al supervisor de CMG, nunca a la empresa.');
            if (!$enviar([$correo], $asunto . ' — Red Contable CaMaGaRe', $html)) {
                error_log('Red Contable: no se envió el correo «' . $asunto . '»: ' . ($GLOBALS['LAST_EMAIL_ERROR'] ?? ''));
            }
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'avisar']);
        }
    }
}
