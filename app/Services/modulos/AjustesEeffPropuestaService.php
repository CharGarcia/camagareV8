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
 * El asiento queda como asiento de Diario (editable, duplicable, sin documento de origen) con
 * modulo_origen 'ajuste_ia' («Ajuste asistido (IA)» en App\Helpers\OrigenAsiento), sin
 * id_referencia_origen: Control Bancario lo trata como manual. El vínculo con la propuesta queda en
 * eeff_ajustes_propuestas.id_asiento_contable, en las observaciones del asiento y en log_sistema.
 */
class AjustesEeffPropuestaService
{
    public const RIESGO_ORDEN = ['verde' => 0, 'amarillo' => 1, 'rojo' => 2];

    /** modulo_origen de los asientos creados desde una propuesta («Ajuste asistido»). */
    public const ORIGEN_ASIENTO = 'ajuste_ia';

    private EstadosFinancierosService $eeff;

    public function __construct(
        private AjustesEeffRepository $repo,
        private LogSistemaService $log,
        ?EstadosFinancierosService $eeff = null,
        private ?AsientoContableService $asientos = null,
        private ?PeriodosContablesService $periodos = null,
        private ?\App\Services\NormativaIaService $normativa = null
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

    private function normativa(): \App\Services\NormativaIaService
    {
        return $this->normativa ??= \App\Services\NormativaIaService::crear();
    }

    /** Topes de la empresa (decisión 8): líneas (20 por defecto) y monto (sin tope por defecto). */
    public function topes(int $idEmpresa): array
    {
        $c = $this->repo->config($idEmpresa);
        return ['max_lineas' => $c ? (int) $c['max_lineas'] : AjustesEeffRules::MAX_LINEAS_PROPUESTA,
            'max_monto' => $c && $c['max_monto'] !== null ? (float) $c['max_monto'] : null];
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
        $topes = $this->topes($idEmpresaActiva);
        $p = AjustesEeffRules::propuesta($in, $topes['max_lineas']);
        if ($topes['max_monto'] !== null && $p['total'] > $topes['max_monto']) {
            throw new \InvalidArgumentException('El total (' . self::monto($p['total']) . ') supera el tope por propuesta de la empresa (' . self::monto($topes['max_monto'])
                . '). Divide la corrección en propuestas por documento o explícale al usuario que el tope se cambia en la configuración del asistente.');
        }
        if ($p['fecha'] < $ctx['fecha_inicio'] || $p['fecha'] > $ctx['fecha_fin']) {
            throw new \InvalidArgumentException('fecha: debe estar dentro del rango del reporte (' . $ctx['fecha_inicio'] . ' a ' . $ctx['fecha_fin'] . ').');
        }

        // Cuentas: del plan de la empresa, vigentes y de movimiento (nivel 5), clases 1 a 6.
        $cuentas = $this->repo->cuentasPorCodigo($idEmpresaActiva, array_merge(array_column($p['lineas'], 'codigo'), array_filter([$p['cifra_cuenta']])));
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
        if ($p['cifra_cuenta'] !== null && ($cuentas[$p['cifra_cuenta']]['nivel'] ?? 0) !== 5) {
            $errores[] = 'cifra_cuenta ' . $p['cifra_cuenta'] . ' no es una cuenta de movimiento de la empresa';
        }
        if ($errores) {
            throw new \InvalidArgumentException('Cuentas no válidas: ' . implode('; ', $errores) . '.');
        }
        $citas = $p['normas'] ? $this->normativa()->citasVigentes($p['normas'], $p['fecha']) : [];

        $lineas = self::lineasConCuenta($p['lineas'], $cuentas);
        $simulacion = $this->simular($lineas, $ctx, $idEmpresaActiva);
        [$lineas, $validacion, $riesgo] = $this->evaluarRiesgo($p, $lineas, $cuentas, $citas, $simulacion, $ctx, $idEmpresaActiva);

        $id = $this->repo->crearPropuesta([
            'id_empresa' => $idEmpresaActiva, 'id_usuario' => $idUsuario, 'id_conversacion' => $idConversacion, 'id_accion' => $idAccion,
            'fecha' => $p['fecha'], 'glosa' => $p['glosa'], 'lineas' => $lineas, 'justificacion' => $p['justificacion'],
            'soporte' => $p['soporte'], 'cifra_objetivo' => $p['cifra_objetivo'], 'total' => $p['total'],
            'riesgo' => $riesgo, 'validacion' => $validacion, 'simulacion' => $simulacion,
            'normas' => $citas, 'cifra_cuenta' => $p['cifra_cuenta'], 'cifra_valor' => $p['cifra_valor'],
        ]);
        $this->log->registrar($idUsuario, $idEmpresaActiva, 'propuesta_ia', 'eeff_ajustes_propuestas', $id, null, [
            'fecha' => $p['fecha'], 'glosa' => $p['glosa'], 'total' => $p['total'], 'riesgo' => $riesgo,
            'lineas' => array_map(fn ($l) => [$l['codigo'], $l['debe'], $l['haber'], $l['riesgo']], $lineas),
            'normas' => array_column($citas, 'id'), 'cifra' => $p['cifra_cuenta'] !== null ? [$p['cifra_cuenta'], $p['cifra_valor']] : null,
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

    /** Líneas validadas con los datos de su cuenta (antes de clasificar el riesgo). */
    private static function lineasConCuenta(array $lineasIn, array $cuentas): array
    {
        return array_map(function (array $l) use ($cuentas): array {
            $c = $cuentas[$l['codigo']];
            return ['id_cuenta' => $c['id'], 'codigo' => $c['codigo'], 'nombre' => $c['nombre'],
                'debe' => $l['debe'], 'haber' => $l['haber'], 'glosa' => $l['glosa'], 'riesgo' => 'verde', 'motivo' => '',
                'efectivo' => $c['supercias_esf'] !== null && str_starts_with($c['supercias_esf'], '10101')];
        }, $lineasIn);
    }

    /**
     * Matriz de riesgo (§7), en PHP: la IA no puede saltársela. Por línea gana el peor caso:
     *
     * 🔴 rojo (no se crea): cuenta protegida en rojo; cuenta de impuestos (IVA, retenciones, renta)
     *    en un mes con declaración presentada; ingresos rebajados en un mes con IVA declarado;
     *    capital o reserva legal sin acta; fecha en período cerrado; cifra objetivo que contradice
     *    la conciliación bancaria; resultados o patrimonio de un ejercicio con renta presentada
     *    (fase 5); gasto no deducible pasado a un gasto deducible sin documento en el soporte.
     * 🟡 amarillo (soporte + casilla): afecta resultados (clases 4-6); patrimonio; cuenta de
     *    impuestos sin declaración del mes; cuenta protegida en amarillo; cifra objetivo sin
     *    respaldo; sin cita normativa vigente; reclasificación de balance de un ejercicio con renta
     *    presentada; gasto no deducible reducido (o pasado a deducible con documento).
     * 🟢 verde: reclasificación de balance (clases 1 y 2) con cita normativa.
     *
     * @return array{0:list<array>, 1:list<array{nivel:string,texto:string}>, 2:string}
     */
    private function evaluarRiesgo(array $p, array $lineas, array $cuentas, array $citas, array $simulacion, array $ctx, int $idEmpresa): array
    {
        $validacion = [
            ['nivel' => 'ok', 'texto' => sprintf('Partida doble exacta: Debe = Haber = %s.', self::monto($p['total']))],
            ['nivel' => 'ok', 'texto' => 'Todas las cuentas son de movimiento, vigentes y de la empresa.'],
        ];
        $declaraciones = $this->repo->declaracionesDeLaFecha($idEmpresa, $p['fecha']);
        $declaradoIva = (bool) array_filter($declaraciones, fn ($d) => $d['tipo'] === 'IVA');
        $txtDecl = implode(' y ', array_map(fn ($d) => $d['tipo'] . ' del ' . $d['periodo'], $declaraciones));
        $impuestos = $this->repo->cuentasImpuestos($idEmpresa);
        $protegidas = $this->repo->protegidas($idEmpresa);
        $conActa = $p['soporte'] !== null && preg_match('/\bacta\b/iu', $p['soporte']);
        $renta = array_values(array_filter($declaraciones, fn ($d) => !empty($d['renta'])))[0] ?? null;
        $noDeducibles = $this->repo->noDeducibles($idEmpresa);
        $conDocumento = $p['soporte'] !== null && preg_match('/\b(factura|comprobante|liquidaci[oó]n|nota de venta|contrato)\b/iu', $p['soporte']);
        // ¿Alguna línea DEBITA un costo o gasto deducible? (para detectar «no deducible → deducible»)
        $debitaDeducible = (bool) array_filter($lineas, fn ($x) => $x['debe'] > 0 && self::clase($x['codigo']) >= 5
            && !isset($noDeducibles[$cuentas[$x['codigo']]['id']]));
        $reduceNoDeducible = false;

        $riesgo = 'verde';
        $afectaResultados = false;
        $tocaPatrimonio = false;
        $tocaImpuestos = false;
        foreach ($lineas as &$l) {
            $c = $cuentas[$l['codigo']];
            $clase = self::clase($l['codigo']);
            $esf = (string) ($c['supercias_esf'] ?? '');
            $casos = [];
            if ($clase >= 4) {
                $casos[] = ['amarillo', 'Afecta resultados'];
                $afectaResultados = true;
            } elseif ($clase === 3) {
                $casos[] = ['amarillo', 'Patrimonio: requiere acta o documento'];
                $tocaPatrimonio = true;
            } else {
                $casos[] = ['verde', 'Reclasificación de balance'];
            }
            if ($renta && ($clase >= 4 || $clase === 3)) {
                $casos[] = ['rojo', 'El ejercicio ' . substr($p['fecha'], 0, 4) . ' ya tiene declaración de ' . $renta['tipo'] . ' (' . $renta['periodo'] . '): '
                    . 'cambiar su resultado o su patrimonio exige declaración sustitutiva; corrija en el ejercicio en curso contra resultados acumulados (NIC 8 / sección 10)'];
            }
            if (isset($noDeducibles[$c['id']]) && $l['haber'] > 0) {
                $reduceNoDeducible = true;
                $casos[] = $debitaDeducible
                    ? ($conDocumento
                        ? ['amarillo', 'Pasa un gasto no deducible (' . $noDeducibles[$c['id']] . ') a una cuenta deducible, con documento indicado en el soporte: confirme que el comprobante cumple los requisitos de deducibilidad']
                        : ['rojo', 'Pasa un gasto no deducible (' . $noDeducibles[$c['id']] . ') a una cuenta deducible sin documento: rebaja el impuesto a la renta. Solo con la factura o el comprobante que lo vuelve deducible (indíquelo en el soporte)'])
                    : ['amarillo', 'Reduce un gasto no deducible (' . $noDeducibles[$c['id']] . '): si el gasto existió debe quedar registrado y sumarse en la conciliación tributaria; no se elimina para ocultarlo'];
            }
            if ($clase === 4 && $declaradoIva) {
                $casos[] = $l['debe'] > 0
                    ? ['rojo', 'Rebaja ingresos de un mes con IVA declarado (' . $txtDecl . '): corresponde declaración sustitutiva']
                    : ['amarillo', 'Ingresos de un mes con IVA declarado: revise si corresponde declaración sustitutiva'];
            }
            if (isset($impuestos[$c['id']])) {
                $tocaImpuestos = true;
                $casos[] = $declaraciones
                    ? ['rojo', 'Cuenta de impuestos de un mes ya declarado (' . $txtDecl . '): se corrige con declaración sustitutiva, no con un ajuste']
                    : ['amarillo', 'Cuenta de impuestos (' . $impuestos[$c['id']] . '): confirme que el mes no esté declarado'];
            }
            if (str_starts_with($esf, '301') || str_starts_with($esf, '30401')
                || (str_starts_with($esf, '304') && preg_match('/legal/iu', $c['nombre']))) {
                $casos[] = $conActa
                    ? ['amarillo', 'Capital o reserva legal: con acta indicada en el soporte']
                    : ['rojo', 'Capital o reserva legal: solo con acta de junta (indíquela en el soporte)'];
            }
            if (isset($protegidas[$c['id']])) {
                $pr = $protegidas[$c['id']];
                $casos[] = [$pr['nivel'], 'Cuenta protegida por la empresa: ' . $pr['motivo']];
            }
            usort($casos, fn ($a, $b) => self::RIESGO_ORDEN[$b[0]] <=> self::RIESGO_ORDEN[$a[0]]);
            $l['riesgo'] = $casos[0][0];
            $l['motivo'] = implode(' · ', array_unique(array_column(array_filter($casos, fn ($x) => $x[0] === $casos[0][0]), 1)));
            $riesgo = self::peor($riesgo, $l['riesgo']);
            foreach ($casos as $x) {
                if ($x[0] === 'rojo') {
                    $validacion[] = ['nivel' => 'error', 'texto' => $l['codigo'] . ' ' . $l['nombre'] . ': ' . $x[1] . '.'];
                }
            }
        }
        unset($l);

        if ($afectaResultados) {
            $validacion[] = ['nivel' => 'aviso', 'texto' => 'Afecta resultados: cambia la utilidad y con ella la base del impuesto a la renta y del 15 % de participación de trabajadores. '
                . 'Necesita documento de soporte; si toca un período ya declarado, revise si corresponde una declaración sustitutiva.'];
            if ((int) substr($p['fecha'], 0, 4) < (int) date('Y')) {
                $validacion[] = ['nivel' => 'aviso', 'texto' => 'La fecha es de un ejercicio anterior. Si corrige un error de un ejercicio ya cerrado, la NIC 8 / sección 10 de la NIIF para las PYMES '
                    . 'lo llevan contra resultados acumulados (no contra los resultados del año) y puede requerir sustitutiva del impuesto a la renta.'];
            }
        } else {
            $validacion[] = ['nivel' => 'ok', 'texto' => 'No afecta resultados (reclasificación de balance).'];
        }
        if ($tocaPatrimonio) {
            $validacion[] = ['nivel' => 'aviso', 'texto' => 'Toca cuentas de patrimonio: capital y reservas solo se modifican con acta de junta o documento equivalente.'];
        }
        if ($renta) {
            if (!$afectaResultados && !$tocaPatrimonio) {
                $riesgo = self::peor($riesgo, 'amarillo');
            }
            $validacion[] = ['nivel' => $afectaResultados || $tocaPatrimonio ? 'error' : 'aviso', 'texto' => 'El ejercicio ' . substr($p['fecha'], 0, 4)
                . ' ya tiene declaración de ' . $renta['tipo'] . ' (' . $renta['periodo'] . ').'
                . ($afectaResultados || $tocaPatrimonio
                    ? ' Un ajuste que cambia su resultado o su patrimonio requiere declaración sustitutiva: corrija en el ejercicio en curso contra resultados acumulados.'
                    : ' Aunque no cambie el resultado, modifica los estados financieros que ya se presentaron con esa declaración (y a la Superintendencia de Compañías).')];
        } elseif ($this->repo->fase5Disponible()) {
            $validacion[] = ['nivel' => 'ok', 'texto' => 'El ejercicio ' . substr($p['fecha'], 0, 4) . ' no tiene declaración de impuesto a la renta registrada como presentada.'];
        }
        if ($reduceNoDeducible) {
            $validacion[] = ['nivel' => 'aviso', 'texto' => 'Toca gastos no deducibles: el gasto no deducible se suma en la conciliación tributaria; reclasificarlo o eliminarlo cambia el impuesto a la renta y solo procede con el documento que lo respalde.'];
        }
        if ($declaraciones) {
            $validacion[] = ['nivel' => $tocaImpuestos || ($declaradoIva && array_filter($lineas, fn ($x) => self::clase($x['codigo']) === 4)) ? 'aviso' : 'info',
                'texto' => 'La fecha tiene declaraciones presentadas: ' . $txtDecl . '. Las cuentas de impuestos e ingresos de ese período no se ajustan sin sustitutiva.'];
        } else {
            $validacion[] = ['nivel' => 'ok', 'texto' => 'No hay declaraciones de IVA ni de retenciones guardadas para el mes de la fecha.'];
        }

        // Cifra objetivo contra el respaldo (§4.2).
        if ($p['cifra_cuenta'] !== null) {
            [$nivel, $textos] = $this->evaluarCifra($p, $cuentas[$p['cifra_cuenta']], $simulacion, $ctx, $idEmpresa);
            $riesgo = self::peor($riesgo, $nivel);
            foreach ($textos as $t) {
                $validacion[] = $t;
            }
        } elseif ($p['cifra_objetivo'] !== null) {
            $riesgo = self::peor($riesgo, 'amarillo');
            $validacion[] = ['nivel' => 'aviso', 'texto' => 'Busca llegar a una cifra objetivo (' . $p['cifra_objetivo'] . ') sin cuenta y valor verificables: '
                . 'cifra sin respaldo, confirme el documento (estado de cuenta, arqueo) antes de crear el asiento.'];
        }

        // Normativa (§6): solo citas de la biblioteca, vigentes a la fecha.
        if ($citas) {
            $validacion[] = ['nivel' => 'ok', 'texto' => 'Normativa citada: ' . implode('; ', array_map(fn ($n) => $n['fuente'] . ' ' . $n['referencia'], $citas)) . '.'];
        } else {
            $riesgo = self::peor($riesgo, 'amarillo');
            $validacion[] = ['nivel' => 'aviso', 'texto' => 'Sin cita normativa' . ($this->normativa()->hayVigentes($p['fecha'])
                ? ': la propuesta no cita ninguna norma de la biblioteca vigente a la fecha.'
                : ': la biblioteca de normativa no tiene documentos vigentes a la fecha (la carga el superadministrador).')];
        }
        if (count($citas) < count($p['normas'])) {
            $validacion[] = ['nivel' => 'aviso', 'texto' => 'Se descartaron ' . (count($p['normas']) - count($citas)) . ' cita(s) que no existen en la biblioteca o no rigen a la fecha.'];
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
        return [$lineas, $validacion, $riesgo];
    }

    /**
     * Cifra objetivo (§4.2): el saldo al que llegaría la cuenta contra la conciliación bancaria.
     * Coincide → respaldo; no hay conciliación al cierre del reporte → amarillo «sin respaldo»;
     * la contradice → rojo.
     * @return array{0:string, 1:list<array{nivel:string,texto:string}>}
     */
    private function evaluarCifra(array $p, array $cuenta, array $simulacion, array $ctx, int $idEmpresa): array
    {
        $out = [];
        $nombre = $cuenta['codigo'] . ' ' . $cuenta['nombre'];
        $fila = null;
        foreach ($simulacion['estados'][0]['filas'] ?? [] as $f) {
            if (str_starts_with((string) $f['rubro'], $cuenta['codigo'] . ' ')) {
                $fila = $f;
            }
        }
        if ($fila === null) {
            $out[] = ['nivel' => 'aviso', 'texto' => "La propuesta no mueve {$nombre}, la cuenta de la cifra objetivo."];
        } elseif (abs((float) $fila['despues'] - (float) $p['cifra_valor']) >= 0.005) {
            $out[] = ['nivel' => 'aviso', 'texto' => "Con el ajuste, {$nombre} cerraría en " . self::monto((float) $fila['despues'])
                . ' y no en la cifra objetivo ' . self::monto((float) $p['cifra_valor']) . '.'];
        } else {
            $out[] = ['nivel' => 'ok', 'texto' => "Con el ajuste, {$nombre} cierra en la cifra objetivo " . self::monto((float) $p['cifra_valor']) . '.'];
        }

        $fp = $this->repo->formaPagoDeCuenta($idEmpresa, (int) $cuenta['id']);
        $conc = $fp ? $this->repo->conciliacionAl($idEmpresa, (int) $fp['id'], $ctx['fecha_fin']) : null;
        if ($conc && $conc['fecha_fin'] === $ctx['fecha_fin'] && $conc['saldo_banco'] !== null) {
            $banco = (float) $conc['saldo_banco'];
            if (abs($banco - (float) $p['cifra_valor']) < 0.005) {
                $out[] = ['nivel' => 'ok', 'texto' => 'Respaldo: la conciliación bancaria de ' . $fp['nombre'] . ' al ' . self::fechaVista($conc['fecha_fin'])
                    . ' tiene saldo del estado de cuenta ' . self::monto($banco) . ', igual a la cifra objetivo.'];
                return [($fila !== null && abs((float) $fila['despues'] - $banco) < 0.005) ? 'verde' : 'amarillo', $out];
            }
            $out[] = ['nivel' => 'error', 'texto' => 'La cifra objetivo ' . self::monto((float) $p['cifra_valor']) . ' CONTRADICE la conciliación bancaria de ' . $fp['nombre']
                . ' al ' . self::fechaVista($conc['fecha_fin']) . ' (saldo del estado de cuenta ' . self::monto($banco) . '): no se ajusta a una cifra sin respaldo.'];
            return ['rojo', $out];
        }
        $out[] = ['nivel' => 'aviso', 'texto' => 'Cifra sin respaldo: ' . ($fp
            ? 'no hay conciliación bancaria de ' . $fp['nombre'] . ' al ' . self::fechaVista($ctx['fecha_fin'])
                . ($conc ? ' (la última es al ' . self::fechaVista($conc['fecha_fin']) . ', saldo del estado de cuenta ' . self::monto((float) $conc['saldo_banco']) . ')' : '')
            : 'la cuenta no es una cuenta bancaria con conciliación') . '. Indique el documento que respalda la cifra.'];
        return ['amarillo', $out];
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
                . ($soporte !== null ? ' Soporte: ' . $soporte . '.' : ($p['soporte'] ? ' Soporte indicado: ' . $p['soporte'] . '.' : ''))
                . (!empty($p['normas']) ? ' Normativa: ' . implode('; ', array_map(fn ($n) => $n['fuente'] . ' ' . $n['referencia'], $p['normas'])) . '.' : '');
            $detalles = array_map(fn ($l) => [
                'id_cuenta_contable' => (int) $l['id_cuenta'], 'debe' => (float) $l['debe'], 'haber' => (float) $l['haber'],
                'referencia_detalle' => (string) $l['glosa'],
            ], $p['lineas']);
            $idAsiento = $this->asientos()->guardarAsiento([
                'fecha_asiento' => substr((string) $p['fecha'], 0, 10),
                'tipo_comprobante' => 'diario',
                'concepto' => mb_substr('Ajuste asistido (IA): ' . $p['glosa'], 0, 300),
                'estado' => 'borrador',
                // Origen propio (fase 5): sigue siendo un asiento de Diario editable, pero se distingue
                // en Asientos Contables (columna Origen, búsqueda «origen:ajuste_ia») y en los mayores.
                'modulo_origen' => self::ORIGEN_ASIENTO,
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
            'validacion' => $p['validacion'], 'simulacion' => $p['simulacion'], 'normas' => $p['normas'] ?? [],
            'id_asiento' => $p['id_asiento_contable'] !== null ? (int) $p['id_asiento_contable'] : null,
            'numero_asiento' => $p['numero_comprobante'] ?? null, 'estado_asiento' => $p['estado_asiento'] ?? null,
        ];
    }

    // ── Asiento manual desde Estados Financieros ────────────────────────────

    /** Origen de los asientos que el usuario hace a mano desde Estados Financieros. */
    public const ORIGEN_MANUAL = 'ajuste_eeff';

    /**
     * Avisos (no bloqueos) para un asiento manual hecho desde Estados Financieros: las mismas
     * protecciones que frenan al asistente —cuentas protegidas, no deducibles, impuestos o
     * ingresos de un mes declarado, renta declarada—, para que el usuario decida informado.
     * Solo lee: no escribe nada ni registra auditoría (el asiento la registra al guardarse).
     *
     * @return list<array{nivel:string,texto:string}>
     */
    public function avisosAsientoManual(array $in, int $idEmpresa): array
    {
        $e = AjustesEeffRules::entradaAvisosManual($in);
        if (!$e['lineas']) {
            return [];
        }
        $cuentas = $this->repo->cuentasPorId($idEmpresa, array_column($e['lineas'], 'id'));
        if (!$cuentas) {
            return [];
        }
        return AjustesEeffRules::avisosManual($e['lineas'], $cuentas, $this->repo->protegidas($idEmpresa),
            $this->repo->noDeducibles($idEmpresa), $this->repo->cuentasImpuestos($idEmpresa),
            $this->repo->declaracionesDeLaFecha($idEmpresa, $e['fecha']), $e['fecha']);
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
