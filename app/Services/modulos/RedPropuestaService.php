<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\RedContadores;
use App\repositories\modulos\AsientoProgramadoRepository;
use App\repositories\modulos\PlanCuentaRepository;
use App\repositories\modulos\RedLecturaRepository;
use App\repositories\modulos\RedPropuestaRepository;
use App\repositories\modulos\RedRevisionRepository;
use App\repositories\modulos\RedSupervisionRepository;
use App\Rules\modulos\PlanCuentaRules;
use App\Rules\modulos\RedPropuestaRules;
use App\Services\ErrorLogService;
use App\Services\LogSistemaService;
use InvalidArgumentException;

/**
 * Propuestas de cuenta de la Red Contable (diseño fase 2, §5.2 y §9; paso 5).
 *
 * El miembro de una tarea «Cuentas para asientos» propone, para cada cuenta que falta según el
 * diagnóstico (pestaña Sin asiento), una cuenta que la empresa ya tiene o el nombre de una nueva.
 * Entrega a revisión y deciden:
 *  - el revisor de la Red: solo las de cuenta existente;
 *  - la empresa (nivel 2/3 o su contador registrado) y el supervisor de CMG: todas.
 * Aprobar guarda la regla en Configuración Contable con la misma pieza que el aviso de asientos
 * pendientes (AsientoProgramadoService::asignarCuentaDesdeAviso: solo llena el hueco, nunca pisa
 * una cuenta puesta) y, después del COMMIT, genera los asientos del periodo y renueva el
 * diagnóstico. Nada de esto le muestra al miembro el nombre de la empresa.
 */
class RedPropuestaService
{
    /** Quién decide => etiqueta para el miembro (nunca el nombre de la persona). */
    public const COMO = ['red' => 'Revisor de la Red', 'empresa' => 'La empresa', 'supervisor' => 'Supervisor de CMG'];

    public const ESTADOS = [
        'pendiente' => ['Por revisar', 'warning'],
        'devuelta'  => ['Devuelta', 'danger'],
        'aprobada'  => ['Aprobada', 'success'],
        'rechazada' => ['Rechazada', 'secondary'],
        'resuelta'  => ['Ya resuelta', 'info'],
    ];

    /** Nivel de la fila del diagnóstico => tipo_referencia que se guarda en la propuesta. */
    private const TIPO_REFERENCIA_FILA = [
        'cliente' => 'cliente', 'proveedor' => 'proveedor', 'item_compra' => 'item_compra',
        'producto' => 'producto', 'categoria' => 'categoria', 'marca' => 'marca',
    ];

    private RedPropuestaRepository $repo;
    private RedRevisionRepository $tareas;
    private LogSistemaService $log;
    /** @var callable(array,string,string):bool|null */
    private $enviarCorreo;
    /** Tras aprobar: generar asientos y renovar la foto (las pruebas lo apagan para ir rápido). */
    public bool $trabajoPosterior = true;

    public function __construct(?RedPropuestaRepository $repo = null, ?RedRevisionRepository $tareas = null,
                                ?LogSistemaService $log = null, ?callable $enviarCorreo = null)
    {
        $this->repo = $repo ?? new RedPropuestaRepository();
        $this->tareas = $tareas ?? new RedRevisionRepository();
        $this->log = $log ?? new LogSistemaService();
        $this->enviarCorreo = $enviarCorreo;
    }

    public static function crear(): self
    {
        return new self();
    }

    // ─── Miembro: proponer, corregir, quitar y entregar ─────────────────────────

    /**
     * Nueva propuesta para una fila del diagnóstico ($d: clave, nivel fila|general, id_cuenta o
     * cuenta_nueva_nombre + cuenta_nueva_madre [+ cuenta_nueva_codigo], justificacion).
     */
    public function proponer(int $idUsuario, int $idTarea, array $d): int
    {
        $ctx = $this->contextoAutor($idUsuario, $idTarea);
        $fila = $this->filaDelDiagnostico($idTarea, (string) ($d['clave'] ?? ''));
        $nivel = (string) ($d['nivel'] ?? 'fila');
        if (!in_array($nivel, RedPropuestaRules::NIVELES, true)) {
            throw new InvalidArgumentException('Elige dónde poner la cuenta.');
        }
        $hueco = self::hueco($fila, $nivel);
        $cuenta = $this->cuentaPropuesta($ctx['id_empresa'], $d);
        $justificacion = RedPropuestaRules::normalizarJustificacion((string) ($d['justificacion'] ?? ''));

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $this->repo->lockTareaPropuestas($idTarea);
            if ($this->repo->existeViva($idTarea, $hueco['tipo_asiento'], $hueco['id_asiento_tipo'], $hueco['tipo_referencia'],
                $hueco['id_referencia'], $hueco['referencia_texto'])) {
                throw new InvalidArgumentException('Ya hay una propuesta para esa cuenta en este trabajo: corrígela en la pestaña Propuestas.');
            }
            $id = $this->repo->crear($hueco + $cuenta + [
                'id_tarea' => $idTarea, 'id_empresa' => $ctx['id_empresa'], 'justificacion' => $justificacion,
            ], $idUsuario);
            $this->log->registrar($idUsuario, $ctx['id_empresa'], 'RED_PROPUESTA_CREAR', 'red_propuestas_cuenta', $id, null,
                ['id_tarea' => $idTarea, 'concepto' => $hueco['concepto'], 'donde' => $hueco['referencia_etiqueta']]
                + array_filter($cuenta, static fn ($v) => $v !== null));
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        return $id;
    }

    /** El autor corrige su propuesta pendiente o devuelta (una devuelta vuelve a «por revisar»). */
    public function corregir(int $idUsuario, int $idPropuesta, array $d): void
    {
        $this->accionAutor($idUsuario, $idPropuesta, function (array $p, array $ctx) use ($idUsuario, $d): void {
            $cuenta = $this->cuentaPropuesta($ctx['id_empresa'], $d);
            $justificacion = RedPropuestaRules::normalizarJustificacion((string) ($d['justificacion'] ?? ''));
            $this->repo->actualizarPropuesta((int) $p['id'], $cuenta + ['justificacion' => $justificacion], $idUsuario);
            $this->log->registrar($idUsuario, $ctx['id_empresa'], 'RED_PROPUESTA_CORREGIR', 'red_propuestas_cuenta', (int) $p['id'],
                ['estado' => $p['estado'], 'id_cuenta' => $p['id_cuenta'], 'cuenta_nueva_nombre' => $p['cuenta_nueva_nombre']],
                ['estado' => 'pendiente'] + array_filter($cuenta, static fn ($v) => $v !== null));
        });
    }

    public function quitar(int $idUsuario, int $idPropuesta): void
    {
        $this->accionAutor($idUsuario, $idPropuesta, function (array $p, array $ctx) use ($idUsuario): void {
            $this->repo->eliminar((int) $p['id'], $idUsuario);
            $this->log->registrar($idUsuario, $ctx['id_empresa'], 'RED_PROPUESTA_QUITAR', 'red_propuestas_cuenta', (int) $p['id'],
                ['estado' => $p['estado']], ['eliminado' => true]);
        });
    }

    /** Entrega las propuestas a revisión: al menos una por revisar y ninguna devuelta sin corregir. */
    public function entregar(int $idUsuario, int $idTarea): array
    {
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $t = $this->tareas->lockTarea($idTarea);
            if ($t === null || $t['tipo'] !== 'cuentas_asientos' || (int) ($t['contador_usuario'] ?? 0) !== $idUsuario
                || ($t['contador_estado'] ?? '') !== 'aprobado') {
                throw new InvalidArgumentException('Esta tarea no está disponible.');
            }
            if (!in_array($t['estado'], RedContadores::ESTADOS_ENTREGABLES, true)) {
                throw new InvalidArgumentException('Solo se entrega una tarea en proceso o devuelta para corregir (esta está «'
                    . mb_strtolower(RedContadores::etiquetaEstado((string) $t['estado'])) . '»).');
            }
            $n = $this->repo->contar($idTarea);
            if ($n['devuelta'] > 0) {
                throw new InvalidArgumentException('Tienes ' . $n['devuelta'] . ' propuesta(s) devuelta(s): corrígelas antes de entregar.');
            }
            if ($n['pendiente'] === 0) {
                throw new InvalidArgumentException('No hay propuestas nuevas para revisar. Propón al menos una cuenta desde la pestaña Sin asiento o, si no había nada que proponer, escribe al supervisor.');
            }
            $this->tareas->cambiarEstadoTarea($idTarea, 'entregada', $idUsuario);
            $this->log->registrar($idUsuario, (int) $t['id_empresa'], 'RED_TAREA_ENTREGAR', 'red_tareas', $idTarea,
                ['estado' => $t['estado']], ['estado' => 'entregada', 'propuestas' => $n['pendiente']]);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        if (!empty($t['revisor_correo'])) {
            $this->avisar((string) $t['revisor_correo'], (string) $t['revisor_nombres'], 'Propuestas por revisar #' . $idTarea,
                ['Te entregaron para revisar el trabajo #' . $idTarea . ' (Cuentas para asientos, cliente ' . $t['seudonimo'] . '): '
                 . $n['pendiente'] . ' propuesta(s) de cuenta. Ábrelas en el Expediente, pestaña Propuestas.']);
        }
        return $n;
    }

    // ─── Decidir: revisor de la Red, empresa o supervisor ───────────────────────

    /**
     * Aprueba, devuelve o rechaza una propuesta. $como = red | empresa | supervisor (lo fija el
     * controlador según por dónde entra; la empresa ya viene acotada a la suya: $idEmpresaSesion).
     * $ajustes (solo empresa y supervisor, cuenta nueva): nombre, codigo, id_madre corregidos.
     *
     * @return array{estado:string, mensaje:string, estado_tarea:string}
     */
    public function decidir(int $idUsuario, int $idPropuesta, string $decision, string $observacion, string $como,
                            ?int $idEmpresaSesion = null, array $ajustes = []): array
    {
        $estado = RedPropuestaRules::validarDecision($decision);
        $obs = RedPropuestaRules::normalizarObservacion($observacion, $decision);
        if (!isset(self::COMO[$como])) {
            throw new InvalidArgumentException('Decisión no válida.');
        }

        $db = Database::getConnection();
        $mensaje = '';
        $aplicado = null;
        $db->beginTransaction();
        try {
            // Orden de bloqueo fijo: tarea → propuesta → hueco.
            $idTarea = $this->repo->getIdTarea($idPropuesta);
            $t = $idTarea !== null ? $this->tareas->lockTarea($idTarea) : null;
            $p = $t !== null ? $this->repo->lock($idPropuesta) : null;
            if ($t === null || $p === null || !$this->puedeDecidir($t, $p, $como, $idUsuario, $idEmpresaSesion)) {
                throw new InvalidArgumentException('Esta propuesta ya fue decidida o no te toca revisarla.');
            }
            $esNueva = $p['id_cuenta'] === null;
            if ($esNueva && $como === 'red') {
                throw new InvalidArgumentException('Una cuenta nueva la aprueba la empresa o el supervisor de CMG.');
            }

            $idCreada = null;
            $idRegla = null;
            if ($estado === 'aprobada') {
                [$estado, $mensaje, $idCreada, $idRegla] = $this->aplicar($p, $idUsuario, $ajustes);
                $aplicado = $estado === 'aprobada';
                if ($estado === 'resuelta') {
                    $obs = $mensaje;
                }
            }
            $this->repo->decidir($idPropuesta, $estado, $estado === 'aprobada' ? $como : null, $obs !== '' ? $obs : null,
                $idUsuario, $idCreada, $idRegla);
            $this->log->registrar($idUsuario, (int) $p['id_empresa'], 'RED_PROPUESTA_' . strtoupper($decision), 'red_propuestas_cuenta',
                $idPropuesta, ['estado' => $p['estado']],
                ['estado' => $estado, 'por' => $como, 'observacion' => $obs, 'id_cuenta_creada' => $idCreada, 'id_regla' => $idRegla]);

            $nuevo = $this->estadoTareaTrasDecidir($t, $idUsuario);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        if ($aplicado) {
            $this->despuesDeAprobar($idPropuesta, $t);
        }
        if ($nuevo !== $t['estado'] && in_array($nuevo, ['devuelta', 'aprobada'], true) && !empty($t['contador_correo'])) {
            $this->avisar((string) $t['contador_correo'], (string) $t['contador_nombres'],
                ($nuevo === 'aprobada' ? 'Propuestas revisadas #' : 'Propuestas devueltas para corregir #') . $t['id'],
                [$nuevo === 'aprobada'
                    ? 'Se revisaron todas las propuestas del trabajo #' . $t['id'] . ' (cliente ' . $t['seudonimo'] . '). Míralas en el Expediente.'
                    : 'Te devolvieron propuestas del trabajo #' . $t['id'] . ' (cliente ' . $t['seudonimo'] . ') para corregir. En el Expediente verás qué cambiar; luego vuelve a entregar.']);
        }
        $textos = ['aprobada' => 'Propuesta aprobada: la cuenta quedó en la Configuración Contable de la empresa.',
                   'devuelta' => 'Propuesta devuelta para corregir.', 'rechazada' => 'Propuesta rechazada.',
                   'resuelta' => 'No se guardó nada: ' . $mensaje];
        return ['estado' => $estado, 'mensaje' => $textos[$estado] ?? '', 'estado_tarea' => $nuevo];
    }

    // ─── Consultas ──────────────────────────────────────────────────────────────

    /** Propuestas de la tarea para el miembro (autor o revisor): sin nombres de personas de la empresa. */
    public function paraMiembro(int $idUsuario, int $idTarea): array
    {
        $ctx = RedLecturaService::crear()->contexto($idUsuario, $idTarea);
        if ($ctx['tipo'] !== 'cuentas_asientos') {
            throw new InvalidArgumentException('Esta consulta no es parte de este trabajo.');
        }
        $t = $this->tareas->getTarea($idTarea);
        $esAutor = $ctx['papel'] === 'trabajo';
        $editable = $esAutor && in_array($ctx['estado'], RedContadores::ESTADOS_ENTREGABLES, true);
        $revisa = !$esAutor && $t !== null && in_array($t['estado'], RedContadores::ESTADOS_REVISABLES, true);
        $filas = array_map(function (array $p) use ($editable, $revisa): array {
            $f = self::formatear($p);
            $f['editable'] = $editable && in_array($p['estado'], ['pendiente', 'devuelta'], true);
            $f['puede_decidir'] = $revisa && $p['estado'] === 'pendiente' && $p['id_cuenta'] !== null;
            return $f;
        }, $this->repo->listarDeTarea($idTarea));
        return [
            'papel'     => $ctx['papel'],
            'editable'  => $editable,
            'entregable'=> $editable,
            'revisa'    => $revisa,
            'conteo'    => $this->repo->contar($idTarea),
            'filas'     => $filas,
        ];
    }

    /**
     * Propuestas de una tarea para la empresa (acotada a la suya) o el supervisor: con flags de lo
     * que puede decidir quien mira.
     */
    public function paraDecidir(int $idUsuario, int $idTarea, string $como, ?int $idEmpresaSesion = null): array
    {
        $t = $this->tareas->getTarea($idTarea);
        if ($t === null || ($como === 'empresa' && (int) $t['id_empresa'] !== (int) $idEmpresaSesion)) {
            throw new InvalidArgumentException('La solicitud no existe.');
        }
        $filas = array_map(function (array $p) use ($t, $como, $idUsuario, $idEmpresaSesion): array {
            $f = self::formatear($p, true);
            $f['puede_decidir'] = $this->puedeDecidir($t, $p, $como, $idUsuario, $idEmpresaSesion);
            return $f;
        }, $this->repo->listarDeTarea($idTarea));
        return ['conteo' => $this->repo->contar($idTarea), 'filas' => $filas,
                'puede_decidir' => $como === 'supervisor' || $this->esDecisorEmpresa($idUsuario, (int) $t['id_empresa'])];
    }

    /** ¿Puede este usuario decidir propuestas como empresa? (nivel 2/3 o su contador registrado). */
    public function esDecisorEmpresa(int $idUsuario, int $idEmpresa): bool
    {
        return (int) ($_SESSION['nivel'] ?? 0) >= 2 || $this->repo->esContadorDeEmpresa($idUsuario, $idEmpresa);
    }

    /** Buscador de cuentas de movimiento de la empresa (miembro: la del contexto; nunca otra). */
    public function buscarCuentas(int $idEmpresa, string $q, string $tipo = ''): array
    {
        $q = mb_substr(trim($q), 0, 60);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $tipo = preg_match('/^[a-z_,]{0,60}$/', $tipo) ? $tipo : '';
        return array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'codigo' => (string) $c['codigo'], 'nombre' => (string) $c['nombre']],
            (new PlanCuentaRepository())->searchCuentas($idEmpresa, $q, $tipo, 15));
    }

    /** Buscador de cuentas de nivel 4 (madre de una cuenta nueva). */
    public function buscarMadres(int $idEmpresa, string $q): array
    {
        $q = mb_substr(trim($q), 0, 60);
        if (mb_strlen($q) < 2) {
            return [];
        }
        return array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'codigo' => (string) $c['codigo'], 'nombre' => (string) $c['nombre']],
            $this->repo->buscarCuentasMadre($idEmpresa, $q));
    }

    /** Fila lista para la pantalla. $conPersonas: empresa/supervisor (pueden ver más detalle). */
    public static function formatear(array $p, bool $conPersonas = false): array
    {
        [$txt, $color] = self::ESTADOS[$p['estado']] ?? [ucfirst((string) $p['estado']), 'secondary'];
        $resultado = $p['resultado'] !== null ? json_decode((string) $p['resultado'], true) : null;
        $docs = json_decode((string) ($p['documentos'] ?? ''), true);
        return [
            'id'            => (int) $p['id'],
            'concepto'      => (string) $p['concepto'],
            'donde'         => (string) ($p['referencia_etiqueta'] ?? ''),
            'documentos'    => (int) ($docs['total'] ?? 0),
            'es_nueva'      => $p['id_cuenta'] === null,
            'id_cuenta'     => $p['id_cuenta'] !== null ? (int) $p['id_cuenta'] : null,
            'cuenta'        => $p['id_cuenta'] !== null ? trim($p['cuenta_codigo'] . ' - ' . $p['cuenta_nombre']) : '',
            'nueva_nombre'  => (string) ($p['cuenta_nueva_nombre'] ?? ''),
            'nueva_codigo'  => (string) ($p['cuenta_nueva_codigo'] ?? ''),
            'id_madre'      => $p['cuenta_nueva_madre'] !== null ? (int) $p['cuenta_nueva_madre'] : null,
            'madre'         => $p['madre_codigo'] !== null ? trim($p['madre_codigo'] . ' - ' . $p['madre_nombre']) : '',
            'creada'        => $p['creada_codigo'] !== null ? trim($p['creada_codigo'] . ' - ' . $p['creada_nombre']) : '',
            'justificacion' => (string) $p['justificacion'],
            'estado'        => (string) $p['estado'],
            'estado_txt'    => $txt,
            'estado_color'  => $color,
            'como'          => $p['aprobado_como'] !== null ? (self::COMO[$p['aprobado_como']] ?? '') : '',
            'observacion'   => (string) ($p['observacion_revisor'] ?? ''),
            'decidido'      => !empty($p['decidido_at']) ? date('d-m-Y H:i:s', strtotime((string) $p['decidido_at'])) : '',
            'resultado'     => is_array($resultado) ? $resultado : null,
            'fecha'         => date('d-m-Y H:i:s', strtotime((string) $p['created_at'])),
        ];
    }

    // ─── Internos ───────────────────────────────────────────────────────────────

    /** El miembro que hace la tarea, con la tarea en un estado en que puede proponer. */
    private function contextoAutor(int $idUsuario, int $idTarea): array
    {
        $ctx = RedLecturaService::crear()->contexto($idUsuario, $idTarea);
        if ($ctx['tipo'] !== 'cuentas_asientos' || $ctx['papel'] !== 'trabajo') {
            throw new InvalidArgumentException('Solo quien hace un trabajo de Cuentas para asientos puede proponer cuentas.');
        }
        if (!in_array($ctx['estado'], RedContadores::ESTADOS_ENTREGABLES, true)) {
            throw new InvalidArgumentException('Las propuestas se hacen con la tarea en proceso o devuelta para corregir (esta está «'
                . mb_strtolower(RedContadores::etiquetaEstado($ctx['estado'])) . '»).');
        }
        return $ctx;
    }

    private function accionAutor(int $idUsuario, int $idPropuesta, callable $fn): void
    {
        $idTarea = $this->repo->getIdTarea($idPropuesta);
        if ($idTarea === null) {
            throw new InvalidArgumentException('La propuesta ya no existe.');
        }
        $ctx = $this->contextoAutor($idUsuario, $idTarea);
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $this->repo->lockTareaPropuestas($idTarea);
            $p = $this->repo->lock($idPropuesta);
            if ($p === null || (int) $p['created_by'] !== $idUsuario || !in_array($p['estado'], ['pendiente', 'devuelta'], true)) {
                throw new InvalidArgumentException('Esta propuesta ya fue revisada: no se puede cambiar.');
            }
            $fn($p, $ctx);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** La fila del diagnóstico guardado en la tarea con esa clave (lo que el miembro vio). */
    private function filaDelDiagnostico(int $idTarea, string $clave): array
    {
        $foto = (new RedLecturaRepository())->getDiagnostico($idTarea);
        foreach ($foto['grupos'] ?? [] as $g) {
            foreach ($g['filas'] ?? [] as $f) {
                if ($clave !== '' && ($f['ref']['clave'] ?? null) === $clave) {
                    return $f + ['grupo_titulo' => (string) $g['titulo']];
                }
            }
        }
        throw new InvalidArgumentException('Esa cuenta ya no aparece en el diagnóstico. Pide al supervisor que lo actualice.');
    }

    /** Hueco que resuelve la propuesta (columnas de red_propuestas_cuenta) a partir de la fila. */
    private static function hueco(array $f, string $nivel): array
    {
        $ref = $f['ref'] ?? [];
        $clase = (string) ($ref['clase'] ?? '');
        $docs = json_encode(['total' => (int) ($f['documentos'] ?? 0)]);
        $base = ['concepto' => mb_substr((string) $f['grupo_titulo'], 0, 150), 'documentos' => $docs,
                 'id_referencia' => null, 'referencia_texto' => null];

        if ($clase === 'forma' || $clase === 'opcion') {
            if ($nivel !== 'fila') {
                throw new InvalidArgumentException('Esta cuenta solo se pone en su forma o concepto.');
            }
            $tipo = $clase === 'forma' ? 'forma_' . ($ref['flujo'] ?? '') : 'opcion_' . ($ref['naturaleza'] ?? '');
            if (!in_array($tipo, ['forma_cobro', 'forma_pago', 'opcion_ingreso', 'opcion_egreso'], true)) {
                throw new InvalidArgumentException('Esa fila del diagnóstico no se puede proponer.');
            }
            return ['tipo_asiento' => $clase === 'forma' ? 'formas_cobro_pago' : 'ingresos_egresos', 'id_asiento_tipo' => null,
                'tipo_referencia' => $tipo, 'id_referencia' => (int) ($clase === 'forma' ? $ref['id_forma'] : $ref['id_opcion']),
                'referencia_etiqueta' => mb_substr($f['nivel_txt'] . ' «' . $f['nombre'] . '»', 0, 300)] + $base;
        }
        if (!in_array($clase, ['entidad', 'item', 'dimension'], true) || empty($ref['tipo_asiento']) || empty($ref['id_asiento_tipo'])) {
            throw new InvalidArgumentException('Esa fila del diagnóstico no se puede proponer.');
        }
        $base += ['tipo_asiento' => (string) $ref['tipo_asiento'], 'id_asiento_tipo' => (int) $ref['id_asiento_tipo']];
        if ($nivel === 'general') {
            return ['tipo_referencia' => 'general', 'referencia_etiqueta' => 'General (todos los documentos)'] + $base;
        }
        $tipo = self::TIPO_REFERENCIA_FILA[(string) ($ref['entidad'] ?? '')] ?? null;
        if ($tipo === null) {
            throw new InvalidArgumentException('Esa fila del diagnóstico no se puede proponer.');
        }
        $etiqueta = mb_substr($f['nivel_txt'] . ' «' . $f['nombre'] . '»', 0, 300);
        return $tipo === 'item_compra'
            ? ['tipo_referencia' => $tipo, 'referencia_texto' => mb_substr((string) ($ref['referencia_texto'] ?? $f['nombre']), 0, 300),
               'referencia_etiqueta' => $etiqueta] + $base
            : ['tipo_referencia' => $tipo, 'id_referencia' => (int) ($ref['id_entidad'] ?? 0), 'referencia_etiqueta' => $etiqueta] + $base;
    }

    /** Lo que se propone: una cuenta de movimiento de la empresa o una cuenta nueva bajo una de nivel 4. */
    private function cuentaPropuesta(int $idEmpresa, array $d): array
    {
        $idCuenta = (int) ($d['id_cuenta'] ?? 0);
        $nombreNueva = trim((string) ($d['cuenta_nueva_nombre'] ?? ''));
        if ($idCuenta > 0) {
            if ((new AsientoProgramadoRepository())->getCuentaMovimientoEmpresa($idEmpresa, $idCuenta) === null) {
                throw new InvalidArgumentException('Elige una cuenta de movimiento del plan de cuentas de la empresa.');
            }
            return ['id_cuenta' => $idCuenta, 'cuenta_nueva_nombre' => null, 'cuenta_nueva_codigo' => null, 'cuenta_nueva_madre' => null];
        }
        if ($nombreNueva === '') {
            throw new InvalidArgumentException('Elige una cuenta de la empresa o sugiere el nombre de una cuenta nueva.');
        }
        $madre = $this->repo->getCuentaMadre($idEmpresa, (int) ($d['cuenta_nueva_madre'] ?? 0));
        if ($madre === null) {
            throw new InvalidArgumentException('Elige la cuenta madre (nivel 4) de la cuenta nueva.');
        }
        return [
            'id_cuenta'           => null,
            'cuenta_nueva_nombre' => RedPropuestaRules::normalizarNombreCuenta($nombreNueva),
            'cuenta_nueva_codigo' => RedPropuestaRules::normalizarCodigoNuevo((string) ($d['cuenta_nueva_codigo'] ?? ''), (string) $madre['codigo']) ?: null,
            'cuenta_nueva_madre'  => (int) $madre['id'],
        ];
    }

    private function puedeDecidir(array $t, array $p, string $como, int $idUsuario, ?int $idEmpresaSesion): bool
    {
        $activa = self::verdadero($t['empresa_activa'] ?? false) && self::verdadero($t['red_activa'] ?? false);
        return match ($como) {
            'red' => $activa && $p['estado'] === 'pendiente' && $p['id_cuenta'] !== null
                && in_array($t['estado'], RedContadores::ESTADOS_REVISABLES, true)
                && (int) ($t['revisor_usuario'] ?? 0) === $idUsuario && ($t['revisor_estado'] ?? '') === 'aprobado'
                && (int) ($t['contador_usuario'] ?? 0) !== $idUsuario,
            'empresa' => $activa && $p['estado'] === 'pendiente'
                && (int) $t['id_empresa'] === (int) $idEmpresaSesion
                && in_array($t['estado'], RedContadores::ESTADOS_REVISABLES, true)
                && $this->esDecisorEmpresa($idUsuario, (int) $t['id_empresa']),
            'supervisor' => in_array($p['estado'], ['pendiente', 'devuelta'], true)
                && in_array($t['estado'], RedContadores::ESTADOS_REVISABLES_SUPERVISOR, true),
            default => false,
        };
    }

    /**
     * Guarda la cuenta en la configuración de la empresa (dentro de la transacción del llamador).
     * Si el hueco ya se llenó mientras tanto, no guarda nada y la propuesta queda «Ya resuelta».
     *
     * @return array{0:string, 1:string, 2:?int, 3:?int} estado, mensaje, id cuenta creada, id regla
     */
    private function aplicar(array $p, int $idUsuario, array $ajustes): array
    {
        $db = Database::getConnection();
        $idEmpresa = (int) $p['id_empresa'];
        $this->repo->lockHueco($idEmpresa, $p['tipo_asiento'] . ':' . $p['id_asiento_tipo'] . ':' . $p['tipo_referencia'] . ':'
            . ($p['id_referencia'] ?? $p['referencia_texto']));
        $db->exec('SAVEPOINT red_aplicar_propuesta');
        try {
            $idCreada = null;
            $idCuenta = $p['id_cuenta'] !== null ? (int) $p['id_cuenta'] : 0;
            if ($idCuenta === 0) {
                $idMadre = (int) ($ajustes['id_madre'] ?? 0) ?: (int) $p['cuenta_nueva_madre'];
                $madre = $this->repo->getCuentaMadre($idEmpresa, $idMadre);
                if ($madre === null) {
                    throw new InvalidArgumentException('Elige la cuenta madre (nivel 4) de la cuenta nueva.');
                }
                $nombre = RedPropuestaRules::normalizarNombreCuenta((string) (($ajustes['nombre'] ?? '') !== '' ? $ajustes['nombre'] : $p['cuenta_nueva_nombre']));
                $codigo = RedPropuestaRules::normalizarCodigoNuevo((string) ($ajustes['codigo'] ?? $p['cuenta_nueva_codigo'] ?? ''), (string) $madre['codigo']);
                $plan = new PlanCuentaService(new PlanCuentaRepository(), new PlanCuentaRules(), $this->log);
                $creada = $plan->crearMovimientoEnTransaccion($idEmpresa, $idUsuario, (int) $madre['id'], $nombre, $codigo);
                $idCreada = $creada['id'];
                $idCuenta = $creada['id'];
            }
            $res = (new AsientoProgramadoService())->asignarCuentaDesdeAviso(self::datosAviso($p) + ['id_cuenta' => $idCuenta],
                $idEmpresa, $idUsuario, 'Red Contable (propuesta ' . $p['id'] . ')');
            $db->exec('RELEASE SAVEPOINT red_aplicar_propuesta');
            return ['aprobada', (string) ($res['mensaje'] ?? ''), $idCreada,
                    isset($res['id_asiento_programado']) ? (int) $res['id_asiento_programado'] : null];
        } catch (\PDOException $e) {
            throw $e;
        } catch (\Exception $e) {
            $db->exec('ROLLBACK TO SAVEPOINT red_aplicar_propuesta');
            if (str_contains($e->getMessage(), ' ya tiene la cuenta ')) {
                return ['resuelta', $e->getMessage(), null, null];
            }
            throw $e instanceof InvalidArgumentException ? $e : new InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    /** Lo que espera asignarCuentaDesdeAviso() para el hueco de la propuesta. */
    private static function datosAviso(array $p): array
    {
        $tr = (string) $p['tipo_referencia'];
        $at = (int) $p['id_asiento_tipo'];
        return match (true) {
            $tr === 'general'                       => ['clase' => 'entidad', 'destino' => 'general', 'id_asiento_tipo' => $at],
            in_array($tr, ['cliente', 'proveedor'], true)
                                                    => ['clase' => 'entidad', 'destino' => 'entidad', 'id_asiento_tipo' => $at, 'id_entidad' => (int) $p['id_referencia']],
            $tr === 'item_compra'                   => ['clase' => 'item', 'destino' => 'entidad', 'id_asiento_tipo' => $at, 'referencia_texto' => (string) $p['referencia_texto']],
            in_array($tr, ['producto', 'categoria', 'marca'], true)
                                                    => ['clase' => 'dimension', 'destino' => 'entidad', 'id_asiento_tipo' => $at, 'dimension' => $tr, 'id_entidad' => (int) $p['id_referencia']],
            str_starts_with($tr, 'forma_')          => ['clase' => 'forma', 'id_forma' => (int) $p['id_referencia'], 'flujo' => substr($tr, 6)],
            str_starts_with($tr, 'opcion_')         => ['clase' => 'opcion', 'id_opcion' => (int) $p['id_referencia'], 'naturaleza' => substr($tr, 7)],
            default => throw new InvalidArgumentException('No se reconoce dónde guardar la cuenta.'),
        };
    }

    /** Mismo criterio que la fase 1: sin nada por revisar, la tarea se cierra (aprobada o devuelta). */
    private function estadoTareaTrasDecidir(array $t, int $idUsuario): string
    {
        $n = $this->repo->contar((int) $t['id']);
        $nuevo = $t['estado'] === 'entregada' ? 'en_revision' : (string) $t['estado'];
        if ($n['pendiente'] === 0 && $t['estado'] !== 'en_progreso') {
            $nuevo = $n['devuelta'] > 0 ? 'devuelta' : 'aprobada';
        }
        if ($nuevo !== $t['estado']) {
            $this->tareas->cambiarEstadoTarea((int) $t['id'], $nuevo, $idUsuario);
            $this->log->registrar($idUsuario, (int) $t['id_empresa'], 'RED_TAREA_REVISION', 'red_tareas', (int) $t['id'],
                ['estado' => $t['estado']], ['estado' => $nuevo] + $n);
        }
        return $nuevo;
    }

    /**
     * Después del COMMIT: genera los asientos del periodo que la cuenta destrabó y renueva la foto
     * del diagnóstico. Si falla, la aprobación queda igual (se reintenta con Diagnosticar).
     */
    private function despuesDeAprobar(int $idPropuesta, array $t): void
    {
        if (!$this->trabajoPosterior || empty($t['periodo_desde'])) {
            return;
        }
        try {
            $r = (new SincronizadorAsientosService())->generarEnRango((int) $t['id_empresa'], (string) $t['periodo_desde'], (string) $t['periodo_hasta']);
            $this->repo->guardarResultado($idPropuesta, $r + ['fecha' => date('Y-m-d H:i:s')]);
            $diag = DiagnosticoAsientosService::crear()->ensayar((int) $t['id_empresa'], (string) $t['periodo_desde'], (string) $t['periodo_hasta']);
            $foto = RedContadores::fotoDiagnostico($diag, (string) $t['periodo_desde'], (string) $t['periodo_hasta']);
            (new RedSupervisionRepository())->guardarDiagnostico((int) $t['id'], json_encode($foto, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                (int) ($_SESSION['id_usuario'] ?? 0));
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'despuesDeAprobar', 'id_propuesta' => $idPropuesta]);
        }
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
