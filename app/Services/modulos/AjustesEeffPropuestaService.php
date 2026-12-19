<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\AjustesEeffRepository;
use App\repositories\modulos\AsientoContableRepository;
use App\repositories\modulos\EstadosFinancierosRepository;
use App\repositories\modulos\PeriodosContablesRepository;
use App\Rules\modulos\AjustesEeffRules;
use App\Rules\modulos\AsientoContableRules;
use App\Rules\modulos\PeriodosContablesRules;
use App\Services\LogSistemaService;
use App\Services\ReportService;

/**
 * Propuestas de asiento del asistente de ajustes (fase 2, docs/diseno/asistente-ajustes-eeff.md
 * §4.3, §5.1 y §7).
 *
 * - proponer(): lo único que la IA puede «escribir». Valida en PHP (la IA no puede saltárselo),
 *   clasifica el riesgo de cada línea, simula los cuatro estados en memoria y guarda la
 *   propuesta como pendiente. No toca la contabilidad.
 * - crearBorrador(): lo hace una PERSONA desde la tarjeta (sin IA). Registra el asiento como
 *   borrador en Asientos Contables por AsientoContableService (mismas validaciones de siempre:
 *   cuentas utilizables, período abierto). Contabilizarlo es otro paso, en Asientos Contables.
 *
 * El asiento queda como asiento de Diario manual (modulo_origen 'manual'): así lo tratan igual
 * Libro Diario, Control Bancario y Auditoría contable. El vínculo con la propuesta queda en
 * eeff_ajustes_propuestas.id_asiento_contable, en las observaciones del asiento y en log_sistema.
 */
class AjustesEeffPropuestaService
{
    public const RIESGO_ORDEN = ['verde' => 0, 'amarillo' => 1, 'rojo' => 2];

    private EstadosFinancierosService $eeff;

    public function __construct(
        private AjustesEeffRepository $repo,
        private LogSistemaService $log,
        ?EstadosFinancierosService $eeff = null,
        private ?AsientoContableService $asientos = null,
        private ?PeriodosContablesService $periodos = null
    ) {
        $this->eeff = $eeff ?? new EstadosFinancierosService(new EstadosFinancierosRepository(), new ReportService());
    }

    public static function crear(): self
    {
        return new self(new AjustesEeffRepository(), new LogSistemaService());
    }

    private function asientos(): AsientoContableService
    {
        return $this->asientos ??= new AsientoContableService(new AsientoContableRepository(), new AsientoContableRules(), $this->log);
    }

    private function periodos(): PeriodosContablesService
    {
        return $this->periodos ??= new PeriodosContablesService(new PeriodosContablesRepository(), new PeriodosContablesRules(), $this->log);
    }

    // ── Proponer (herramienta de la IA) ─────────────────────────────────────

    /**
     * @param array $in  Lo que mandó la IA (fecha, glosa, lineas[{codigo,debe,haber,glosa}], justificacion, soporte?, cifra_objetivo?).
     * @param array $ctx Contexto del reporte armado por el servidor (id_empresa, fechas…).
     * @return array Respuesta para la IA: {ok, id_propuesta, riesgo, validacion, simulacion} o {error}.
     *               Lanza InvalidArgumentException si la forma o las cuentas no sirven (la IA corrige).
     */
    public function proponer(array $in, array $ctx, int $idEmpresaActiva, int $idUsuario, int $idConversacion, ?int $idAccion): array
    {
        if (!$this->repo->propuestasDisponibles()) {
            throw new \InvalidArgumentException('Las propuestas de asiento todavía no están instaladas en este servidor; explica la corrección en texto.');
        }
        if ((int) $ctx['id_empresa'] !== $idEmpresaActiva) {
            throw new \InvalidArgumentException('El reporte abierto es de otro establecimiento: el asiento solo se puede proponer en la empresa activa. '
                . 'Pide al usuario que entre a ese establecimiento.');
        }
        $p = AjustesEeffRules::propuesta($in);
        if ($p['fecha'] < $ctx['fecha_inicio'] || $p['fecha'] > $ctx['fecha_fin']) {
            throw new \InvalidArgumentException('fecha: debe estar dentro del rango del reporte (' . $ctx['fecha_inicio'] . ' a ' . $ctx['fecha_fin'] . ').');
        }

        // Cuentas: del plan de la empresa, vigentes y de movimiento (nivel 5), clases 1 a 6.
        $cuentas = $this->repo->cuentasPorCodigo($idEmpresaActiva, array_column($p['lineas'], 'codigo'));
        $errores = [];
        foreach ($p['lineas'] as $i => $l) {
            $c = $cuentas[$l['codigo']] ?? null;
            $n = $i + 1;
            if ($c === null) {
                $errores[] = "línea {$n}: la cuenta {$l['codigo']} no existe en el plan de cuentas (búscala con buscar_cuenta)";
            } elseif ($c['nivel'] !== 5) {
                $errores[] = "línea {$n}: {$l['codigo']} {$c['nombre']} es una cuenta de grupo; usa una de sus cuentas de movimiento (nivel 5)";
            } elseif (!in_array(self::clase($l['codigo']), [1, 2, 3, 4, 5, 6], true)) {
                $errores[] = "línea {$n}: solo se ajustan cuentas de las clases 1 a 6";
            }
        }
        if ($errores) {
            throw new \InvalidArgumentException('Cuentas no válidas: ' . implode('; ', $errores) . '.');
        }

        [$lineas, $validacion, $riesgo] = $this->evaluarRiesgo($p, $cuentas, $idEmpresaActiva);
        $simulacion = $this->simular($lineas, $ctx, $idEmpresaActiva);

        $id = $this->repo->crearPropuesta([
            'id_empresa' => $idEmpresaActiva, 'id_usuario' => $idUsuario, 'id_conversacion' => $idConversacion, 'id_accion' => $idAccion,
            'fecha' => $p['fecha'], 'glosa' => $p['glosa'], 'lineas' => $lineas, 'justificacion' => $p['justificacion'],
            'soporte' => $p['soporte'], 'cifra_objetivo' => $p['cifra_objetivo'], 'total' => $p['total'],
            'riesgo' => $riesgo, 'validacion' => $validacion, 'simulacion' => $simulacion,
        ]);
        $this->log->registrar($idUsuario, $idEmpresaActiva, 'propuesta_ia', 'eeff_ajustes_propuestas', $id, null, [
            'fecha' => $p['fecha'], 'glosa' => $p['glosa'], 'total' => $p['total'], 'riesgo' => $riesgo,
            'lineas' => array_map(fn ($l) => [$l['codigo'], $l['debe'], $l['haber'], $l['riesgo']], $lineas),
            'id_conversacion' => $idConversacion, 'id_accion' => $idAccion,
        ]);

        return [
            'ok' => true, 'id_propuesta' => $id, 'riesgo' => $riesgo,
            'validacion' => $validacion,
            'simulacion' => $simulacion,
            'nota' => $riesgo === 'rojo'
                ? 'La propuesta quedó BLOQUEADA: explícale al usuario por qué y qué procede. No la presentes como lista para crear.'
                : 'La propuesta se muestra al usuario como tarjeta con botón «Crear en borrador». Resúmela en tu respuesta; no repitas la tabla de líneas.',
        ];
    }

    /**
     * Matriz de riesgo de la fase 2 (§7). Por línea, con la clase de la cuenta:
     * - 1 y 2 (activo, pasivo) → verde: reclasificación sin efecto en resultados ni impuestos.
     * - 3 (patrimonio) → amarillo: requiere acta o documento.
     * - 4, 5, 6 (resultados) → amarillo: cambia la base del impuesto a la renta y del 15 %.
     * Propuesta: cifra objetivo → amarillo (la verificación contra la conciliación es de la fase 3);
     * fecha en período cerrado → rojo (no se puede crear).
     *
     * @return array{0:list<array>, 1:list<array{nivel:string,texto:string}>, 2:string}
     */
    private function evaluarRiesgo(array $p, array $cuentas, int $idEmpresa): array
    {
        $validacion = [
            ['nivel' => 'ok', 'texto' => sprintf('Partida doble exacta: Debe = Haber = %s.', self::monto($p['total']))],
            ['nivel' => 'ok', 'texto' => 'Todas las cuentas son de movimiento, vigentes y de la empresa.'],
        ];
        $riesgo = 'verde';
        $lineas = [];
        $afectaResultados = false;
        $tocaPatrimonio = false;
        foreach ($p['lineas'] as $l) {
            $c = $cuentas[$l['codigo']];
            $clase = self::clase($l['codigo']);
            [$r, $motivo] = match (true) {
                $clase >= 4 => ['amarillo', 'Afecta resultados'],
                $clase === 3 => ['amarillo', 'Patrimonio: requiere acta o documento'],
                default => ['verde', 'Reclasificación de balance'],
            };
            $afectaResultados = $afectaResultados || $clase >= 4;
            $tocaPatrimonio = $tocaPatrimonio || $clase === 3;
            $riesgo = self::peor($riesgo, $r);
            $lineas[] = ['id_cuenta' => $c['id'], 'codigo' => $c['codigo'], 'nombre' => $c['nombre'],
                'debe' => $l['debe'], 'haber' => $l['haber'], 'glosa' => $l['glosa'], 'riesgo' => $r, 'motivo' => $motivo,
                'efectivo' => $c['supercias_esf'] !== null && str_starts_with($c['supercias_esf'], '10101')];
        }

        if ($afectaResultados) {
            $validacion[] = ['nivel' => 'aviso', 'texto' => 'Afecta resultados: cambia la utilidad y con ella la base del impuesto a la renta y del 15 % de participación de trabajadores. '
                . 'Necesita documento de soporte; si toca un período ya declarado, revise si corresponde una declaración sustitutiva.'];
        } else {
            $validacion[] = ['nivel' => 'ok', 'texto' => 'No afecta resultados ni impuestos (reclasificación de balance).'];
        }
        if ($tocaPatrimonio) {
            $validacion[] = ['nivel' => 'aviso', 'texto' => 'Toca cuentas de patrimonio: capital y reservas solo se modifican con acta de junta o documento equivalente.'];
        }
        if ($p['cifra_objetivo'] !== null) {
            $riesgo = self::peor($riesgo, 'amarillo');
            $validacion[] = ['nivel' => 'aviso', 'texto' => 'Busca llegar a una cifra objetivo (' . $p['cifra_objetivo'] . '): confirme que la respalda un documento '
                . '(estado de cuenta, conciliación, arqueo) antes de crear el asiento.'];
        }
        if ($this->periodos()->esFechaEnPeriodoCerrado($p['fecha'], $idEmpresa)) {
            $riesgo = 'rojo';
            $validacion[] = ['nivel' => 'error', 'texto' => 'La fecha ' . self::fechaVista($p['fecha']) . ' está en un período contable cerrado: no se puede registrar. '
                . 'Primero se reabre el período en Períodos Contables (o se usa una fecha de un período abierto).'];
        } else {
            $validacion[] = ['nivel' => 'ok', 'texto' => 'La fecha está en un período contable abierto.'];
        }
        if ($this->repo->ambienteEmpresa($idEmpresa) !== \App\Helpers\AmbienteReporte::PRODUCCION) {
            $validacion[] = ['nivel' => 'aviso', 'texto' => 'La empresa está en ambiente de PRUEBAS: el asiento se grabará en pruebas y los estados financieros '
                . '(que solo muestran producción) no lo reflejarán.'];
        }
        $validacion[] = ['nivel' => 'info', 'texto' => 'Revise que no toque IVA, retenciones ni impuesto a la renta de meses ya declarados: '
            . 'el cruce automático con las declaraciones llega en una próxima versión.'];

        return [$lineas, $validacion, $riesgo];
    }

    /**
     * §5.1: suma las líneas a los saldos reales en memoria y devuelve lo que cambia en cada estado.
     * Usa el rango del reporte SIN centro de costo ni proyecto (las líneas propuestas no los llevan).
     */
    public function simular(array $lineas, array $ctx, int $idEmpresa): array
    {
        $desde = $ctx['fecha_inicio'];
        $hasta = $ctx['fecha_fin'];
        $esf = $this->eeff->getReporte('situacion', $idEmpresa, $desde, $hasta, null, null, 5);
        $er  = $this->eeff->getReporte('resultados', $idEmpresa, $desde, $hasta, null, null, 5);

        // Variación con el signo de cada estado: activo/costo/gasto = debe − haber; el resto, haber − debe.
        $delta = [];
        foreach ($lineas as $l) {
            $s = in_array(self::clase($l['codigo']), [1, 5, 6], true) ? $l['debe'] - $l['haber'] : $l['haber'] - $l['debe'];
            $delta[$l['codigo']] = ['nombre' => $l['nombre'], 'v' => ($delta[$l['codigo']]['v'] ?? 0.0) + $s];
        }
        $porClase = array_fill(1, 6, 0.0);
        foreach ($delta as $cod => $d) {
            $porClase[self::clase((string) $cod)] += $d['v'];
        }
        $dUtilidad = $porClase[4] - $porClase[5] - $porClase[6];

        $saldo = function (array $rep, array $grupos, string $codigo): float {
            foreach ($grupos as $g) {
                foreach ($rep[$g] ?? [] as $f) {
                    if ((string) ($f['codigo'] ?? '') === $codigo && (int) ($f['nivel'] ?? 0) === 5) {
                        return (float) $f['saldo_final'];
                    }
                }
            }
            return 0.0;
        };
        $fila = fn (string $rubro, float $antes, float $cambio) => ['rubro' => $rubro, 'antes' => round($antes, 2), 'despues' => round($antes + $cambio, 2)];

        $tE = $esf['totales'] ?? [];
        $filasEsf = [];
        foreach ($delta as $cod => $d) {
            if (self::clase((string) $cod) <= 3) {
                $filasEsf[] = $fila($cod . ' ' . $d['nombre'], $saldo($esf, ['activos', 'pasivos', 'patrimonio'], (string) $cod), $d['v']);
            }
        }
        $filasEsf[] = $fila('Total activos', (float) ($tE['activos'] ?? 0), $porClase[1]);
        $filasEsf[] = $fila('Total pasivos', (float) ($tE['pasivos'] ?? 0), $porClase[2]);
        $filasEsf[] = $fila('Total patrimonio (incluye resultado del ejercicio)', (float) ($tE['patrimonio'] ?? 0), $porClase[3] + $dUtilidad);
        $difAntes = (float) ($tE['activos'] ?? 0) - (float) ($tE['pasivo_patrimonio'] ?? 0);
        $filasEsf[] = $fila('Diferencia Activo − (Pasivo + Patrimonio)', $difAntes, $porClase[1] - $porClase[2] - $porClase[3] - $dUtilidad);

        $tR = $er['totales'] ?? [];
        $filasEr = [];
        foreach ($delta as $cod => $d) {
            if (self::clase((string) $cod) >= 4) {
                $filasEr[] = $fila($cod . ' ' . $d['nombre'], $saldo($er, ['ingresos', 'costos', 'gastos'], (string) $cod), $d['v']);
            }
        }
        $filasEr[] = $fila('Utilidad bruta', (float) ($tR['utilidad_bruta'] ?? 0), $porClase[4] - $porClase[5]);
        $filasEr[] = $fila('Utilidad neta del ejercicio', (float) ($tR['utilidad_neta'] ?? 0), $dUtilidad);

        $filasEcp = [
            $fila('Resultado del ejercicio', (float) ($tR['utilidad_neta'] ?? 0), $dUtilidad),
            $fila('Total patrimonio', (float) ($tE['patrimonio'] ?? 0), $porClase[3] + $dUtilidad),
        ];

        $efectivo = array_flip($this->repo->codigosEfectivo($idEmpresa));
        $efAntes = 0.0;
        foreach ($esf['activos'] ?? [] as $f) {
            if ((int) ($f['nivel'] ?? 0) === 5 && isset($efectivo[(string) $f['codigo']])) {
                $efAntes += (float) $f['saldo_final'];
            }
        }
        $dEfectivo = 0.0;
        foreach ($lineas as $l) {
            if (!empty($l['efectivo'])) {
                $dEfectivo += $l['debe'] - $l['haber'];
            }
        }
        $filasEfe = [$fila('Efectivo y equivalentes al final del período', $efAntes, $dEfectivo)];
        if (!$efectivo) {
            $filasEfe[0]['nota'] = 'Sin cuentas de efectivo mapeadas en Supercías (ESF 10101).';
        }

        return [
            'rango' => [$desde, $hasta],
            'nota' => 'Simulación en memoria sobre los saldos contabilizados de producción del rango, sin centro de costo ni proyecto. No se grabó nada.',
            'estados' => [
                ['estado' => 'Estado de Situación Financiera', 'filas' => $filasEsf],
                ['estado' => 'Estado de Resultados (ERI)', 'filas' => $filasEr],
                ['estado' => 'Estado de Cambios en el Patrimonio', 'filas' => $filasEcp],
                ['estado' => 'Estado de Flujos de Efectivo', 'filas' => $filasEfe],
            ],
        ];
    }

    // ── Crear el borrador / descartar (una persona, sin IA) ─────────────────

    /**
     * Registra la propuesta como asiento BORRADOR. Solo el usuario a quien se le propuso; quien
     * llama ya verificó el permiso Crear en Asientos Contables.
     *
     * @return array{id_asiento:int, numero:string, ya_existia:bool}
     */
    public function crearBorrador(int $idPropuesta, int $idEmpresa, int $idUsuario, ?string $soporte, bool $aceptaEfecto): array
    {
        $db = \App\core\Database::getConnection();
        $propia = !$db->inTransaction();
        if ($propia) {
            $db->beginTransaction();
        }
        try {
            $p = $this->repo->getPropuesta($idPropuesta, $idEmpresa, $idUsuario, true);
            if (!$p) {
                throw new \InvalidArgumentException('La propuesta no existe.');
            }
            if ($p['estado'] === 'creada' && $p['id_asiento_contable']) {
                if ($propia) {
                    $db->commit();
                }
                return ['id_asiento' => (int) $p['id_asiento_contable'], 'numero' => '', 'ya_existia' => true];
            }
            if ($p['estado'] !== 'pendiente') {
                throw new \InvalidArgumentException('La propuesta fue descartada.');
            }
            if ($p['riesgo'] === 'rojo') {
                throw new \InvalidArgumentException('La propuesta está bloqueada (riesgo rojo): no se puede crear el asiento.');
            }
            $amarilla = $p['riesgo'] === 'amarillo';
            $soporte = AjustesEeffRules::soporteConfirmado($soporte, $amarilla);
            if ($amarilla && !$aceptaEfecto) {
                throw new \InvalidArgumentException('Marque «Entiendo el efecto contable y tributario» para crear este ajuste.');
            }

            $obs = 'Ajuste asistido (IA) — propuesta #' . $idPropuesta . ' del asistente de Estados Financieros. '
                . 'Justificación: ' . $p['justificacion']
                . ($soporte !== null ? ' Soporte: ' . $soporte . '.' : ($p['soporte'] ? ' Soporte indicado: ' . $p['soporte'] . '.' : ''));
            $detalles = array_map(fn ($l) => [
                'id_cuenta_contable' => (int) $l['id_cuenta'], 'debe' => (float) $l['debe'], 'haber' => (float) $l['haber'],
                'referencia_detalle' => (string) $l['glosa'],
            ], $p['lineas']);
            $idAsiento = $this->asientos()->guardarAsiento([
                'fecha_asiento' => substr((string) $p['fecha'], 0, 10),
                'tipo_comprobante' => 'diario',
                'concepto' => mb_substr('Ajuste asistido (IA): ' . $p['glosa'], 0, 300),
                'estado' => 'borrador',
                'modulo_origen' => 'manual',
                'observaciones' => mb_substr($obs, 0, 2000),
            ], $detalles, $idEmpresa, $idUsuario);

            $this->repo->marcarPropuestaCreada($idPropuesta, $idAsiento, $idUsuario, $soporte, $aceptaEfecto);
            $this->log->registrar($idUsuario, $idEmpresa, 'crear_asiento_borrador', 'eeff_ajustes_propuestas', $idPropuesta,
                ['estado' => 'pendiente'], ['estado' => 'creada', 'id_asiento_contable' => $idAsiento, 'riesgo' => $p['riesgo'],
                    'soporte' => $soporte, 'acepta_efecto' => $aceptaEfecto]);
            if ($propia) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($propia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        $numero = (string) ((new AsientoContableRepository())->getDetalleAsiento($idAsiento, $idEmpresa)['numero_comprobante'] ?? '');
        return ['id_asiento' => $idAsiento, 'numero' => $numero, 'ya_existia' => false];
    }

    public function descartar(int $idPropuesta, int $idEmpresa, int $idUsuario): void
    {
        $p = $this->repo->getPropuesta($idPropuesta, $idEmpresa, $idUsuario);
        if (!$p) {
            throw new \InvalidArgumentException('La propuesta no existe.');
        }
        if ($p['estado'] !== 'pendiente') {
            throw new \InvalidArgumentException($p['estado'] === 'creada' ? 'Esta propuesta ya tiene su asiento creado.' : 'La propuesta ya estaba descartada.');
        }
        $db = \App\core\Database::getConnection();
        $propia = !$db->inTransaction();
        if ($propia) {
            $db->beginTransaction();
        }
        try {
            $this->repo->descartarPropuesta($idPropuesta, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'descartar', 'eeff_ajustes_propuestas', $idPropuesta, ['estado' => 'pendiente'], ['estado' => 'descartada']);
            if ($propia) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($propia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Lo que la tarjeta muestra de una propuesta (sin datos internos). */
    public static function vista(array $p): array
    {
        return [
            'id' => (int) $p['id'], 'id_mensaje' => $p['id_mensaje'] !== null ? (int) $p['id_mensaje'] : null,
            'fecha' => substr((string) $p['fecha'], 0, 10), 'glosa' => (string) $p['glosa'],
            'justificacion' => (string) $p['justificacion'], 'soporte' => $p['soporte'], 'cifra_objetivo' => $p['cifra_objetivo'],
            'total' => (float) $p['total'], 'riesgo' => (string) $p['riesgo'], 'estado' => (string) $p['estado'],
            'lineas' => array_map(fn ($l) => ['codigo' => $l['codigo'], 'nombre' => $l['nombre'], 'debe' => (float) $l['debe'],
                'haber' => (float) $l['haber'], 'glosa' => $l['glosa'], 'riesgo' => $l['riesgo'], 'motivo' => $l['motivo']], $p['lineas']),
            'validacion' => $p['validacion'], 'simulacion' => $p['simulacion'],
            'id_asiento' => $p['id_asiento_contable'] !== null ? (int) $p['id_asiento_contable'] : null,
            'numero_asiento' => $p['numero_comprobante'] ?? null, 'estado_asiento' => $p['estado_asiento'] ?? null,
        ];
    }

    // ── Utilidades ──────────────────────────────────────────────────────────

    public static function clase(string $codigo): int
    {
        return (int) substr(ltrim($codigo), 0, 1);
    }

    private static function peor(string $a, string $b): string
    {
        return self::RIESGO_ORDEN[$b] > self::RIESGO_ORDEN[$a] ? $b : $a;
    }

    private static function monto(float $v): string
    {
        return number_format($v, 2, ',', '.');
    }

    private static function fechaVista(string $f): string
    {
        return date('d-m-Y', strtotime($f));
    }
}
