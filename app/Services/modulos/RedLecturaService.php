<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\RedContadores;
use App\repositories\modulos\BalanceComprobacionRepository;
use App\repositories\modulos\MayoresRepository;
use App\repositories\modulos\RedLecturaRepository;
use App\repositories\modulos\RedModoTareaRepository;
use App\Services\LogSistemaService;
use App\Services\ReportService;
use PDO;

/**
 * Red Contable — expediente de SOLO LECTURA de una tarea (fase 2, paso 3).
 *
 * Única puerta del miembro a la contabilidad de la empresa en los trabajos de lectura
 * (Revisión contable, Cuentas para asientos): docs/diseno/red-contadores-fase2.md §6 y §7.
 *
 *   - Solo quien hace la tarea o quien la revisa, con la tarea abierta y el acceso vigente
 *     (RedLecturaRepository::getTareaLegible). Cada llamada lo vuelve a comprobar.
 *   - Todo se acota a la empresa y al PERIODO de la tarea, en producción: el miembro no puede
 *     pedir otros meses ni otra empresa cambiando la URL.
 *   - No usa empresa_asignada ni el modo tarea: el miembro sigue en su panel.
 *   - Nunca devuelve el nombre ni el RUC de la empresa, solo su seudónimo.
 *   - Abrir el expediente y cada mayor o asiento que se consulta quedan en log_sistema.
 */
class RedLecturaService
{
    private const MENSAJE_NO_DISPONIBLE = 'Este expediente no está disponible: puede que la tarea se haya cerrado, que tu acceso haya vencido o que la empresa haya pausado la Red. Consulta al supervisor de CMG.';

    private PDO $db;
    private RedLecturaRepository $repo;
    private LogSistemaService $log;
    private ?BalanceComprobacionService $balance;
    private ?MayoresService $mayores;

    public function __construct(
        ?RedLecturaRepository $repo = null,
        ?LogSistemaService $log = null,
        ?BalanceComprobacionService $balance = null,
        ?MayoresService $mayores = null
    ) {
        $this->db      = Database::getConnection();
        $this->repo    = $repo ?? new RedLecturaRepository();
        $this->log     = $log ?? new LogSistemaService();
        $this->balance = $balance;
        $this->mayores = $mayores;
    }

    public static function crear(): self
    {
        return new self();
    }

    /**
     * Abre el expediente: valida el acceso y, la primera vez que quien hace el trabajo lo abre,
     * la tarea pasa de «asignada» a «en proceso». Queda registrado en log_sistema.
     *
     * @return array contexto de la tarea (ver contexto())
     */
    public function abrir(int $idUsuario, int $idTarea): array
    {
        $this->db->beginTransaction();
        try {
            $t = $this->legible($idUsuario, $idTarea, true);
            $empezo = false;
            if ($t['papel'] === 'trabajo' && $t['estado'] === 'asignada') {
                $empezo = (new RedModoTareaRepository())->marcarEnProgreso($idTarea, $idUsuario);
            }
            $this->log->registrar($idUsuario, (int) $t['id_empresa'], 'RED_EXPEDIENTE_ABRIR', 'red_tareas', $idTarea,
                ['estado' => $t['estado']], ['estado' => $empezo ? 'en_progreso' : $t['estado'], 'papel' => $t['papel']]);
            $this->db->commit();
            if ($empezo) {
                $t['estado'] = 'en_progreso';
            }
            return $this->armarContexto($t);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** Contexto para cada consulta del expediente (vuelve a validar el acceso). */
    public function contexto(int $idUsuario, int $idTarea): array
    {
        return $this->armarContexto($this->legible($idUsuario, $idTarea, false));
    }

    /** Totales del periodo: asientos, cuadre y de qué módulos vienen. */
    public function resumen(array $ctx): array
    {
        $r = $this->repo->getResumenAsientos($ctx['id_empresa'], $ctx['desde'], $ctx['hasta']);
        $origen = [];
        foreach ($this->repo->getAsientosPorOrigen($ctx['id_empresa'], $ctx['desde'], $ctx['hasta']) as $mod => $n) {
            $origen[] = ['origen' => RedContadores::etiquetaOrigenAsiento((string) $mod), 'asientos' => $n];
        }
        $debe = round((float) ($r['total_debe'] ?? 0), 2);
        $haber = round((float) ($r['total_haber'] ?? 0), 2);
        return [
            'asientos'     => (int) ($r['contabilizados'] ?? 0),
            'otros'        => (int) ($r['otros'] ?? 0),
            'descuadrados' => (int) ($r['descuadrados'] ?? 0),
            'sin_lineas'   => (int) ($r['sin_lineas'] ?? 0),
            'total_debe'   => $debe,
            'total_haber'  => $haber,
            'cuadrado'     => abs($debe - $haber) < 0.01,
            'por_origen'   => $origen,
        ];
    }

    /** Balance de comprobación del periodo (movimientos del periodo, hasta el nivel 5). */
    public function balance(array $ctx): array
    {
        $this->exigirPestana($ctx, 'balance');
        return $this->servicioBalance()->generar($ctx['id_empresa'], $ctx['desde'], $ctx['hasta']);
    }

    /** Cuentas de movimiento con algo en el periodo: el selector de la pestaña Mayores. */
    public function cuentasConMovimiento(array $ctx): array
    {
        $this->exigirPestana($ctx, 'mayores');
        $datos = $this->servicioBalance()->generar($ctx['id_empresa'], $ctx['desde'], $ctx['hasta']);
        $cuentas = [];
        foreach ($datos['cuentas'] as $c) {
            if ((int) $c['nivel'] === 5) {
                $cuentas[] = ['id_cuenta' => $c['id_cuenta'], 'codigo' => $c['codigo'], 'nombre' => $c['nombre']];
            }
        }
        return $cuentas;
    }

    /** Mayor de UNA cuenta de la empresa en el periodo, con su saldo inicial. */
    public function mayor(array $ctx, int $idCuenta, int $idUsuario): array
    {
        $this->exigirPestana($ctx, 'mayores');
        $cuenta = $this->repo->getCuenta($ctx['id_empresa'], $idCuenta);
        if ($cuenta === null) {
            throw new \InvalidArgumentException('La cuenta no existe.');
        }
        $datos = $this->servicioMayores()->generarMayor($ctx['id_empresa'], [
            'fecha_inicio' => $ctx['desde'],
            'fecha_fin'    => $ctx['hasta'],
            'id_cuenta'    => $idCuenta,
        ]);
        $this->registrarConsulta($idUsuario, $ctx, ['vista' => 'mayor', 'cuenta' => $cuenta['codigo']]);

        $c = $datos['cuentas'][0] ?? null;
        $movs = [];
        foreach ($c['movimientos'] ?? [] as $m) {
            $movs[] = [
                'id_asiento' => (int) ($m['id_asiento'] ?? 0),
                'fecha'      => self::fecha($m['fecha_asiento'] ?? null),
                'comprobante' => (string) ($m['numero_comprobante'] ?? ''),
                'documento'  => (string) ($m['documento_referencia'] ?? ''),
                'tercero'    => (string) ($m['tercero'] ?? ''),
                'concepto'   => (string) ($m['concepto'] ?? ''),
                'apertura'   => !empty($m['apertura']),
                'debe'       => round((float) $m['debe'], 2),
                'haber'      => round((float) $m['haber'], 2),
                'saldo'      => round((float) $m['saldo_acumulado'], 2),
            ];
        }
        return [
            'cuenta'         => ['id' => (int) $cuenta['id'], 'codigo' => $cuenta['codigo'], 'nombre' => $cuenta['nombre']],
            'saldo_inicial'  => round((float) ($c['saldo_inicial'] ?? 0), 2),
            'movimientos'    => $movs,
            'total_debe'     => round((float) ($c['subtotal_debe'] ?? 0), 2),
            'total_haber'    => round((float) ($c['subtotal_haber'] ?? 0), 2),
            'saldo_final'    => round((float) ($c['saldo_final'] ?? 0), 2),
        ];
    }

    /** Listado paginado de los asientos del periodo. */
    public function asientos(array $ctx, string $buscar, int $pagina, int $porPagina = 50): array
    {
        $this->exigirPestana($ctx, 'asientos');
        $pagina = max(1, $pagina);
        $r = $this->repo->listarAsientos($ctx['id_empresa'], $ctx['desde'], $ctx['hasta'], mb_substr(trim($buscar), 0, 200), $pagina, $porPagina);
        $filas = [];
        foreach ($r['filas'] as $a) {
            $debe = round((float) $a['debe'], 2);
            $haber = round((float) $a['haber'], 2);
            $filas[] = [
                'id'          => (int) $a['id'],
                'fecha'       => self::fecha($a['fecha_asiento']),
                'comprobante' => trim($a['tipo_comprobante'] . ' ' . $a['numero_comprobante']),
                'concepto'    => (string) $a['concepto'],
                'origen'      => RedContadores::etiquetaOrigenAsiento($a['modulo_origen']),
                'estado'      => (string) $a['estado'],
                'debe'        => $debe,
                'haber'       => $haber,
                'cuadrado'    => abs($debe - $haber) < 0.01,
            ];
        }
        return ['filas' => $filas, 'total' => $r['total'], 'pagina' => $pagina, 'paginas' => max(1, (int) ceil($r['total'] / max(1, $porPagina)))];
    }

    /** Un asiento del periodo con sus líneas (abierto desde el mayor o el listado). */
    public function asiento(array $ctx, int $idAsiento, int $idUsuario): array
    {
        $a = $this->repo->getAsiento($ctx['id_empresa'], $idAsiento, $ctx['desde'], $ctx['hasta']);
        if ($a === null) {
            throw new \InvalidArgumentException('El asiento no existe o es de fuera del periodo de la tarea.');
        }
        $this->registrarConsulta($idUsuario, $ctx, ['vista' => 'asiento', 'asiento' => $a['numero_comprobante']]);

        $doc = null;
        if (!empty($a['id_referencia_origen'])) {
            $d = (new \App\repositories\modulos\AsientoContableRepository())
                ->getDatosDocumentoOrigen((string) $a['modulo_origen'], (int) $a['id_referencia_origen'], $ctx['id_empresa']);
            $doc = $d['numero_documento'] ?? null;
        }
        $lineas = [];
        $debe = 0.0;
        $haber = 0.0;
        foreach ($a['lineas'] as $l) {
            $debe += (float) $l['debe'];
            $haber += (float) $l['haber'];
            $lineas[] = [
                'cuenta'     => trim(($l['codigo_cuenta'] ?? '') . ' ' . ($l['nombre_cuenta'] ?? '')),
                'id_cuenta'  => (int) ($l['id_cuenta'] ?? 0),
                'tercero'    => (string) ($l['tercero'] ?? ''),
                'detalle'    => (string) ($l['referencia_detalle'] ?: ($l['documento_referencia'] ?? '')),
                'centro'     => trim(($l['centro_costo'] ?? '') . (($l['proyecto'] ?? '') !== '' ? ' · ' . $l['proyecto'] : '')),
                'debe'       => round((float) $l['debe'], 2),
                'haber'      => round((float) $l['haber'], 2),
            ];
        }
        return [
            'id'          => (int) $a['id'],
            'fecha'       => self::fecha($a['fecha_asiento']),
            'comprobante' => trim($a['tipo_comprobante'] . ' ' . $a['numero_comprobante']),
            'concepto'    => (string) $a['concepto'],
            'observaciones' => (string) ($a['observaciones'] ?? ''),
            'estado'      => (string) $a['estado'],
            'origen'      => RedContadores::etiquetaOrigenAsiento($a['modulo_origen']),
            'documento'   => $doc,
            'lineas'      => $lineas,
            'total_debe'  => round($debe, 2),
            'total_haber' => round($haber, 2),
            'cuadrado'    => abs($debe - $haber) < 0.01,
        ];
    }

    /**
     * Documentos del periodo que todavía no tienen asiento y qué cuenta les falta, desde la foto
     * que tomó el supervisor (RedSupervisionService::actualizarDiagnostico). El miembro nunca
     * dispara el ensayo: es pesado y toca la base de la empresa.
     */
    public function sinAsiento(array $ctx): array
    {
        $this->exigirPestana($ctx, 'sin_asiento');
        $foto = $this->repo->getDiagnostico($ctx['id_tarea']);
        if ($foto === null) {
            return ['disponible' => false];
        }
        return [
            'disponible'   => true,
            'tomado'       => date('d-m-Y H:i:s', strtotime((string) $foto['tomado_at'])),
            // El periodo de la tarea cambió después de la foto: lo que muestra ya no es de este periodo.
            'otro_periodo' => ($foto['desde'] ?? '') !== $ctx['desde'] || ($foto['hasta'] ?? '') !== $ctx['hasta'],
            'totales'      => $foto['totales'] ?? [],
            'modulos'      => $foto['modulos'] ?? [],
            'grupos'       => $foto['grupos'] ?? [],
        ];
    }

    /** Hallazgos de Auditoría Contable del periodo, desde la foto que tomó el supervisor. */
    public function hallazgos(array $ctx): array
    {
        $this->exigirPestana($ctx, 'hallazgos');
        $foto = $this->repo->getHallazgos($ctx['id_tarea']);
        if ($foto === null) {
            return ['disponible' => false];
        }
        return [
            'disponible'   => true,
            'tomado'       => date('d-m-Y H:i:s', strtotime((string) $foto['tomado_at'])),
            'otro_periodo' => ($foto['desde'] ?? '') !== $ctx['desde'] || ($foto['hasta'] ?? '') !== $ctx['hasta'],
            'total'        => (int) ($foto['total'] ?? 0),
            'truncado'     => !empty($foto['truncado']),
            'tipos'        => $foto['tipos'] ?? [],
            'filas'        => $foto['filas'] ?? [],
        ];
    }

    // ─── Internos ──────────────────────────────────────────────────────────────

    private function legible(int $idUsuario, int $idTarea, bool $bloquear): array
    {
        $t = $this->repo->getTareaLegible($idTarea, $idUsuario, RedContadores::TRABAJOS_CON_PERIODO,
            RedContadores::ESTADOS_LECTURA, $bloquear);
        if ($t === null) {
            // Mismo mensaje para todo: no se revela si la tarea existe ni por qué no vale.
            throw new \InvalidArgumentException(self::MENSAJE_NO_DISPONIBLE);
        }
        return $t;
    }

    /** Lo que la pantalla puede saber de la tarea: nunca el nombre ni el RUC de la empresa. */
    private function armarContexto(array $t): array
    {
        return [
            'id_tarea'   => (int) $t['id'],
            'id_empresa' => (int) $t['id_empresa'],
            'tipo'       => (string) $t['tipo'],
            'estado'     => (string) $t['estado'],
            'papel'      => (string) $t['papel'],
            'seudonimo'  => (string) $t['seudonimo'],
            'desde'      => (string) $t['periodo_desde'],
            'hasta'      => (string) $t['periodo_hasta'],
            'acceso_hasta' => (string) $t['acceso_hasta'],
            'pestanas'   => RedContadores::PESTANAS_EXPEDIENTE[(string) $t['tipo']] ?? ['resumen'],
        ];
    }

    private function exigirPestana(array $ctx, string $pestana): void
    {
        if (!in_array($pestana, $ctx['pestanas'], true)) {
            throw new \InvalidArgumentException('Esta consulta no es parte de este trabajo.');
        }
    }

    private function registrarConsulta(int $idUsuario, array $ctx, array $que): void
    {
        $this->log->registrar($idUsuario, $ctx['id_empresa'], 'RED_EXPEDIENTE_CONSULTA', 'red_tareas', $ctx['id_tarea'], null, $que);
    }

    private function servicioBalance(): BalanceComprobacionService
    {
        return $this->balance ??= new BalanceComprobacionService(new BalanceComprobacionRepository(), new ReportService());
    }

    private function servicioMayores(): MayoresService
    {
        return $this->mayores ??= new MayoresService(new MayoresRepository(), new ReportService());
    }

    private static function fecha($valor): string
    {
        return $valor ? date('d-m-Y', strtotime((string) $valor)) : '';
    }
}
