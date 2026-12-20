<?php
/**
 * Controles por estado del asistente de ajustes (fase 4, docs/diseno/asistente-ajustes-eeff.md §14):
 *
 * - ECP: resultado del ejercicio vs. Estado de Resultados, saldo final vs. inicial + cambios por
 *   componente, cuentas de patrimonio sin mapeo, apertura del patrimonio vs. cierre del período
 *   anterior y reserva legal (tope y apropiación según el tipo de compañía).
 * - EFE: efectivo final vs. ESF, movimiento de efectivo, método indirecto vs. directo, efectivo
 *   inicial vs. cierre anterior, clasificación de actividades («otros» sin regla, cuentas sin conciliar).
 * - ERI: cuentas de resultados sin casillero ERI, otro resultado integral (ESF 305) y, al cierre
 *   del año, participación de trabajadores e impuesto a la renta sin registrar.
 * - Consolidado por RUC: cuadre de cada establecimiento y del total general, y saldos entre
 *   establecimientos que no se eliminan.
 *
 * Solo lectura. Cada control devuelve {control, resultado: ok|aviso|error|info, detalle, valores?}.
 * Los porcentajes legales (reserva legal) son orientativos: la IA los confirma con buscar_normativa.
 */

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\AjustesEeffRepository;
use App\repositories\modulos\EstadosFinancierosRepository;
use App\Services\ReportService;

class AjustesEeffControlesService
{
    public const ESTADOS = ['cambios_patrimonio', 'flujo_efectivo', 'resultados', 'consolidado', 'todos'];

    /** Reserva legal por tipo de compañía: [% de la utilidad, tope como % del capital]. */
    private const RESERVA_LEGAL = ['SA' => [10, 50], 'CIA_LTDA' => [5, 20]];

    private const TOL = 0.005;

    private EstadosFinancierosService $eeff;
    private array $evaluacion = [];

    public function __construct(
        private AjustesEeffRepository $repo,
        ?EstadosFinancierosService $eeff = null,
    ) {
        $this->eeff = $eeff ?? new EstadosFinancierosService(new EstadosFinancierosRepository(), new ReportService());
    }

    /**
     * @return array{estado:string, controles:list<array>, resumen:array<string,int>}
     */
    public function revisar(string $estado, int $e, string $desde, string $hasta, ?int $cc, ?int $pr, int $idUsuario): array
    {
        if (!in_array($estado, self::ESTADOS, true)) {
            throw new \InvalidArgumentException('estado: use ' . implode(', ', self::ESTADOS) . '.');
        }
        $this->evaluacion = [];
        $c = [];
        if (in_array($estado, ['cambios_patrimonio', 'todos'], true)) {
            $c = array_merge($c, $this->patrimonio($e, $desde, $hasta, $cc, $pr));
        }
        if (in_array($estado, ['flujo_efectivo', 'todos'], true)) {
            $c = array_merge($c, $this->flujo($e, $desde, $hasta, $cc, $pr));
        }
        if (in_array($estado, ['resultados', 'todos'], true)) {
            $c = array_merge($c, $this->resultados($e, $desde, $hasta, $cc, $pr));
        }
        if (in_array($estado, ['consolidado', 'todos'], true)) {
            $c = array_merge($c, $this->consolidado($e, $desde, $hasta, $idUsuario));
        }
        $resumen = ['ok' => 0, 'aviso' => 0, 'error' => 0, 'info' => 0];
        foreach ($c as $x) {
            $resumen[$x['resultado']]++;
        }
        return ['estado' => $estado, 'controles' => $c, 'resumen' => $resumen];
    }

    // ── ECP ─────────────────────────────────────────────────────────────────

    private function patrimonio(int $e, string $desde, string $hasta, ?int $cc, ?int $pr): array
    {
        $out = [];
        $m = $this->eeff->getEcpMatriz($e, $desde, $hasta, $cc, $pr, $this->evaluacion($e, $desde, $hasta, $cc, $pr));
        $er = $this->eeff->getReporte('resultados', $e, $desde, $hasta, $cc, $pr, 5);
        $esf = $this->eeff->getReporte('situacion', $e, $desde, $hasta, $cc, $pr, 5);
        $resEcp = round((float) ($m['resultado_ejercicio'] ?? 0), 2);
        $resEr = round((float) ($er['totales']['utilidad_neta'] ?? 0), 2);

        $dif = round($resEcp - $resEr, 2);
        $out[] = self::c('ECP · Resultado del ejercicio vs. Estado de Resultados', abs($dif) < self::TOL ? 'ok' : 'aviso',
            abs($dif) < self::TOL
                ? 'El resultado del ejercicio del ECP (' . self::m($resEcp) . ') es igual a la utilidad neta del Estado de Resultados.'
                : 'El ECP toma ' . self::m($resEcp) . ' del balance y el Estado de Resultados da ' . self::m($resEr) . ' (diferencia ' . self::m($dif)
                    . '). Suele venir de la cuenta pivote de clase 7 de cierres migrados o de movimientos de resultados fuera de las clases 4-6.',
            ['ecp' => $resEcp, 'estado_resultados' => $resEr, 'diferencia' => $dif]);

        $difs = array_filter($m['diferencias'] ?? [], fn ($v) => abs((float) $v) >= self::TOL);
        $out[] = self::c('ECP · Saldo final = saldo inicial + cambios del año', $difs ? 'error' : 'ok',
            $difs
                ? 'Componentes que no cuadran (fila 99 menos 9901 + 9902): ' . implode('; ', array_map(
                    fn ($col, $v) => ($m['columnas'][$col] ?? $col) . ' (' . $col . ') ' . self::m((float) $v), array_keys($difs), $difs))
                    . '. Revise el mapeo ECP de esas cuentas y las fórmulas de la fila 99 en Configuración Supercías.'
                : 'Cada componente del patrimonio cuadra: saldo final = saldo inicial + cambios.',
            $difs ? ['diferencias' => $difs] : null);

        $sinMapeo = (array) ($m['sin_mapeo'] ?? []);
        $out[] = self::c('ECP · Cuentas de patrimonio sin columna', $sinMapeo ? 'aviso' : 'ok',
            $sinMapeo
                ? count($sinMapeo) . ' cuenta(s) de patrimonio con valor no entran al ECP: ' . implode('; ', array_map(
                    fn ($x) => $x['codigo'] . ' ' . $x['nombre'] . ' (' . $x['motivo'] . ')', array_slice($sinMapeo, 0, 10)))
                    . '. Se corrige en el plan de cuentas (Supercias ECP Subcódigo), no con un asiento.'
                : 'Todas las cuentas de patrimonio con valor tienen su columna del ECP.');

        // Apertura del patrimonio vs. cierre del período anterior.
        $apertura = 0.0;
        foreach (array_merge((array) ($m['detalle'] ?? []), $sinMapeo) as $x) {
            $apertura += (float) $x['saldo_inicial'];
        }
        $apertura = round($apertura, 2);
        [$pDesde, $pHasta] = self::periodoAnterior($desde, $hasta);
        $prev = $this->eeff->getReporte('situacion', $e, $pDesde, $pHasta, $cc, $pr, 5);
        $patPrev = round((float) ($prev['totales']['patrimonio'] ?? 0), 2);
        $hayPrev = abs((float) ($prev['totales']['activos'] ?? 0)) >= self::TOL || abs($patPrev) >= self::TOL;
        if (!$hayPrev) {
            $out[] = self::c('ECP · Apertura del patrimonio vs. cierre anterior', 'info',
                'No hay movimientos en el período anterior (' . self::f($pDesde) . ' al ' . self::f($pHasta) . '): no se puede comparar la apertura.');
        } else {
            $d = round($apertura - $patPrev, 2);
            $out[] = self::c('ECP · Apertura del patrimonio vs. cierre anterior', abs($d) < self::TOL ? 'ok' : 'error',
                abs($d) < self::TOL
                    ? 'El asiento de apertura del patrimonio (' . self::m($apertura) . ') es igual al patrimonio al cierre del período anterior.'
                    : 'La apertura del patrimonio del período (' . self::m($apertura) . ', asientos tipo apertura) no coincide con el patrimonio al '
                        . self::f($pHasta) . ' (' . self::m($patPrev) . ', incluye el resultado de ese período): diferencia ' . self::m($d)
                        . '. Revise el asiento de apertura o el cierre del ejercicio anterior.',
                ['apertura' => $apertura, 'cierre_anterior' => $patPrev, 'diferencia' => $d, 'periodo_anterior' => [$pDesde, $pHasta]]);
        }

        $out[] = $this->reservaLegal($e, $esf, $resEr);
        return $out;
    }

    private function reservaLegal(int $e, array $esf, float $utilidad): array
    {
        $tipo = $this->repo->tipoCompania($e);
        $mapa = $this->repo->mapeoSupercias($e);
        $capital = 0.0;
        $reserva = 0.0;
        foreach ($esf['patrimonio'] ?? [] as $f) {
            if ((int) ($f['nivel'] ?? 0) !== 5 || !isset($mapa[(string) $f['codigo']])) {
                continue;
            }
            $x = $mapa[(string) $f['codigo']];
            if (str_starts_with($x['esf'], '301')) {
                $capital += (float) $f['saldo_final'];
            } elseif (str_starts_with($x['esf'], '30401') || (str_starts_with($x['esf'], '304') && preg_match('/legal/iu', $x['nombre']))) {
                $reserva += (float) $f['saldo_final'];
            }
        }
        $capital = round($capital, 2);
        $reserva = round($reserva, 2);
        $nombre = 'ECP · Reserva legal';
        if (!isset(self::RESERVA_LEGAL[(string) $tipo])) {
            return self::c($nombre, 'info', ($tipo === null ? 'La empresa no tiene el tipo de compañía en Datos societarios' : 'El tipo de compañía no tiene una regla de reserva legal en el sistema')
                . '. Reserva legal actual ' . self::m($reserva) . ', capital ' . self::m($capital) . '. Confirme la obligación con buscar_normativa (Ley de Compañías).',
                ['capital' => $capital, 'reserva_legal' => $reserva, 'tipo_compania' => $tipo]);
        }
        [$pct, $topePct] = self::RESERVA_LEGAL[$tipo];
        $tope = round($capital * $topePct / 100, 2);
        $falta = round(max(0.0, $tope - $reserva), 2);
        $valores = ['tipo_compania' => $tipo, 'capital' => $capital, 'reserva_legal' => $reserva, 'porcentaje_utilidad' => $pct,
            'tope_porcentaje_capital' => $topePct, 'tope' => $tope, 'falta_para_tope' => $falta, 'utilidad_del_periodo' => round($utilidad, 2)];
        if ($capital <= 0) {
            return self::c($nombre, 'info', 'No hay capital registrado en cuentas ESF 301: no se puede calcular el tope de la reserva legal.', $valores);
        }
        if ($falta < self::TOL) {
            return self::c($nombre, 'ok', 'La reserva legal (' . self::m($reserva) . ') ya alcanzó el tope de referencia (' . $topePct . ' % del capital = ' . self::m($tope) . ').', $valores);
        }
        $sugerida = $utilidad > 0 ? round(min($utilidad * $pct / 100, $falta), 2) : 0.0;
        $valores['apropiacion_referencial'] = $sugerida;
        return self::c($nombre, 'info', 'Reserva legal ' . self::m($reserva) . ' de un tope de referencia ' . self::m($tope) . ' (' . $topePct . ' % del capital); faltan ' . self::m($falta) . '. '
            . ($utilidad > 0
                ? 'Si la junta aprueba la utilidad del período (' . self::m($utilidad) . '), la apropiación de referencia es ' . $pct . ' % = ' . self::m($sugerida) . ', contra resultados acumulados y con acta. '
                : 'El período no tiene utilidad: no corresponde apropiar. ')
            . 'Porcentajes orientativos: confírmelos con buscar_normativa (Ley de Compañías) antes de proponer.', $valores);
    }

    // ── EFE ─────────────────────────────────────────────────────────────────

    private function flujo(int $e, string $desde, string $hasta, ?int $cc, ?int $pr): array
    {
        $out = [];
        $d = $this->eeff->getEfeDetalle($e, $desde, $hasta, $cc, $pr, $this->evaluacion($e, $desde, $hasta, $cc, $pr));
        $k = $d['controles'] ?? [];
        $v = [];
        foreach ($d['filas'] ?? [] as $f) {
            $v[(string) $f['codigo']] = (float) $f['valor'];
        }
        if (!empty($d['sin_efectivo'])) {
            return [self::c('EFE · Cuentas de efectivo', 'error', 'Ninguna cuenta del plan está mapeada como efectivo (ESF Supercías 10101): el flujo de efectivo no se puede armar. '
                . 'Se corrige en el plan de cuentas.')];
        }
        $dif = (float) ($k['dif_9507_vs_esf'] ?? 0);
        $out[] = self::c('EFE · Efectivo final vs. Estado de Situación', abs($dif) < self::TOL ? 'ok' : 'error',
            abs($dif) < self::TOL
                ? 'El efectivo al final del EFE (9507) es igual al efectivo del ESF (10101): ' . self::m((float) ($k['efectivo_final_esf'] ?? 0)) . '.'
                : 'El efectivo final del EFE (9507 = ' . self::m($v['9507'] ?? 0) . ') no es igual al del ESF (10101 = ' . self::m((float) ($k['efectivo_final_esf'] ?? 0))
                    . '): diferencia ' . self::m($dif) . '. Suele ser una cuenta de efectivo mal mapeada o la fórmula del casillero 10101.',
            ['eef_9507' => $v['9507'] ?? null, 'esf_10101' => $k['efectivo_final_esf'] ?? null, 'diferencia' => $dif]);

        $dm = (float) ($k['dif_9505_vs_movimiento'] ?? 0);
        $out[] = self::c('EFE · Variación del efectivo vs. movimiento de las cuentas', abs($dm) < self::TOL ? 'ok' : 'error',
            abs($dm) < self::TOL
                ? 'La variación neta del efectivo (9505) es igual al movimiento de las cuentas de efectivo.'
                : 'La variación neta del efectivo (9505) difiere del movimiento real de las cuentas de efectivo en ' . self::m($dm) . '.',
            ['diferencia' => $dm, 'movimiento_efectivo' => $k['movimiento_efectivo'] ?? null]);

        $di = (float) ($k['dif_9820_vs_9501'] ?? 0);
        $out[] = self::c('EFE · Método indirecto (9820) vs. directo (9501)', abs($di) < self::TOL ? 'ok' : 'aviso',
            abs($di) < self::TOL
                ? 'El flujo de operación por el método indirecto es igual al del método directo.'
                : 'El flujo de operación indirecto (9820) y el directo (9501) difieren en ' . self::m($di)
                    . '. Revise las cuentas sin conciliar y los movimientos clasificados en «otros».',
            ['diferencia' => $di]);

        // Efectivo inicial vs. cierre anterior.
        [$pDesde, $pHasta] = self::periodoAnterior($desde, $hasta);
        $prev = $this->eeff->getReporte('situacion', $e, $pDesde, $pHasta, $cc, $pr, 5);
        $ef = array_flip($this->repo->codigosEfectivo($e));
        $efPrev = 0.0;
        $hay = false;
        foreach ($prev['activos'] ?? [] as $f) {
            if ((int) ($f['nivel'] ?? 0) === 5) {
                $hay = true;
                if (isset($ef[(string) $f['codigo']])) {
                    $efPrev += (float) $f['saldo_final'];
                }
            }
        }
        $efPrev = round($efPrev, 2);
        $ini = round((float) ($v['9506'] ?? 0), 2);
        if (!$hay) {
            $out[] = self::c('EFE · Efectivo inicial vs. cierre anterior', 'info', 'No hay movimientos en el período anterior: no se compara el efectivo inicial.');
        } else {
            $dd = round($ini - $efPrev, 2);
            $out[] = self::c('EFE · Efectivo inicial vs. cierre anterior', abs($dd) < self::TOL ? 'ok' : 'error',
                abs($dd) < self::TOL
                    ? 'El efectivo al inicio (9506 = ' . self::m($ini) . ') es igual al efectivo al cierre del período anterior.'
                    : 'El efectivo al inicio (9506 = ' . self::m($ini) . ', de los asientos de apertura) no es igual al efectivo al ' . self::f($pHasta) . ' ('
                        . self::m($efPrev) . '): diferencia ' . self::m($dd) . '. Revise la apertura de Caja y Bancos.',
                ['inicial' => $ini, 'cierre_anterior' => $efPrev, 'diferencia' => $dd]);
        }

        $otros = (float) ($d['total_otros'] ?? 0);
        $casOtros = array_values(array_map(fn ($f) => $f['codigo'] . ' ' . $f['nombre'], array_filter($d['filas'] ?? [], fn ($f) => !empty($f['otros']))));
        $out[] = self::c('EFE · Clasificación de actividades', $otros >= self::TOL ? 'aviso' : 'ok',
            $otros >= self::TOL
                ? self::m($otros) . ' de movimientos de efectivo cayeron en casilleros «otros» por falta de regla (' . implode('; ', array_slice($casOtros, 0, 8))
                    . '). Se corrige con el mapeo Supercías de las contrapartidas (operación, inversión o financiamiento), no con un asiento.'
                : 'Todos los movimientos de efectivo quedaron clasificados en operación, inversión o financiamiento.',
            $otros >= self::TOL ? ['total_otros' => $otros] : null);

        $sinC = (array) ($d['sin_conciliar'] ?? []);
        $out[] = self::c('EFE · Cuentas que no entran al flujo', $sinC ? 'aviso' : 'ok',
            $sinC
                ? count($sinC) . ' cuenta(s) con movimiento no entran ni al resultado ni a los cambios del capital de trabajo: ' . implode('; ', array_map(
                    fn ($x) => $x['codigo'] . ' ' . $x['nombre'] . ' (' . $x['motivo'] . ', ' . self::m((float) $x['movimiento']) . ')', array_slice($sinC, 0, 10))) . '.'
                : 'Todas las cuentas con movimiento entran al flujo.');
        return $out;
    }

    // ── ERI ─────────────────────────────────────────────────────────────────

    private function resultados(int $e, string $desde, string $hasta, ?int $cc, ?int $pr): array
    {
        $out = [];
        $er = $this->eeff->getReporte('resultados', $e, $desde, $hasta, $cc, $pr, 5);
        $mapa = $this->repo->mapeoSupercias($e);
        $sinEri = [];
        $sospechosas = [];
        foreach (['ingresos', 'costos', 'gastos'] as $g) {
            foreach ($er[$g] ?? [] as $f) {
                $cod = (string) ($f['codigo'] ?? '');
                if ((int) ($f['nivel'] ?? 0) !== 5 || abs((float) $f['saldo_final']) < self::TOL) {
                    continue;
                }
                if (($mapa[$cod]['eri'] ?? '') === '') {
                    $sinEri[] = $cod . ' ' . ($f['nombre'] ?? '') . ' (' . self::m((float) $f['saldo_final']) . ')';
                }
                if (preg_match('/(revaluaci|super[áa]vit|actuarial|diferencia(s)? de conversi|cobertura de flujo|otro(s)? resultado(s)? integral)/iu', (string) ($f['nombre'] ?? ''))) {
                    $sospechosas[] = $cod . ' ' . $f['nombre'];
                }
            }
        }
        $out[] = self::c('ERI · Cuentas de resultados sin casillero', $sinEri ? 'aviso' : 'ok',
            $sinEri
                ? count($sinEri) . ' cuenta(s) de ingresos, costos o gastos con saldo no tienen casillero ERI de Supercías: ' . implode('; ', array_slice($sinEri, 0, 10))
                    . '. No aparecen en el ERI que se presenta; se corrige en el plan de cuentas.'
                : 'Todas las cuentas de resultados con saldo tienen su casillero ERI.');

        // Otro resultado integral: movimientos del año en cuentas de patrimonio ESF 305.
        $m = $this->eeff->getEcpMatriz($e, $desde, $hasta, $cc, $pr, $this->evaluacion($e, $desde, $hasta, $cc, $pr));
        $ori = 0.0;
        $cuentasOri = [];
        foreach ((array) ($m['detalle'] ?? []) as $x) {
            if (str_starts_with((string) $x['columna'], '305') && abs((float) $x['movimiento']) >= self::TOL) {
                $ori += (float) $x['movimiento'];
                $cuentasOri[] = $x['codigo'] . ' ' . $x['nombre'] . ' ' . self::m((float) $x['movimiento']);
            }
        }
        $out[] = self::c('ERI · Otro resultado integral', $cuentasOri ? 'info' : 'ok',
            $cuentasOri
                ? 'Hay otro resultado integral en el período por ' . self::m($ori) . ' (' . implode('; ', $cuentasOri) . '): se presenta en el ERI después del resultado del ejercicio y no forma parte de la utilidad ni de la base del impuesto.'
                : 'No hay movimientos de otro resultado integral (ESF 305) en el período.');
        if ($sospechosas) {
            $out[] = self::c('ERI · Partidas de ORI dentro de resultados', 'aviso',
                'Cuentas de resultados cuyo nombre sugiere otro resultado integral (revaluación, actuarial, conversión, coberturas): ' . implode('; ', array_slice($sospechosas, 0, 10))
                . '. Si lo son, van a patrimonio (ESF 305), no a la utilidad: confírmelo con la NIC 1 / sección 5 en buscar_normativa.');
        }

        // Al cierre del año: participación de trabajadores e impuesto a la renta.
        if (substr($hasta, 5) === '12-31') {
            $cas = $this->evaluacion($e, $desde, $hasta, $cc, $pr)['casilleros']['ERI'] ?? [];
            $antes = round((float) ($cas['600']['valor'] ?? 0), 2);
            $part = round((float) ($cas['601']['valor'] ?? 0), 2);
            $imp = round((float) ($cas['603']['valor'] ?? 0), 2);
            $neta = round((float) ($er['totales']['utilidad_neta'] ?? 0), 2);
            $base = abs($antes) >= self::TOL ? $antes : $neta;
            if ($base > 0 && abs($part) < self::TOL) {
                $out[] = self::c('ERI · Participación de trabajadores', 'aviso', 'El ejercicio tiene utilidad (' . self::m($base) . ') y no registra participación de trabajadores (ERI 601). '
                    . 'Si corresponde, la referencia es el 15 % = ' . self::m(round($base * 0.15, 2)) . '; confírmelo con buscar_normativa antes de proponer el asiento.',
                    ['utilidad_antes' => $base, 'participacion' => $part]);
            } elseif ($base > 0) {
                $out[] = self::c('ERI · Participación de trabajadores', 'ok', 'Registrada: ' . self::m($part) . ' (ERI 601).', ['participacion' => $part]);
            }
            if ($base > 0 && abs($imp) < self::TOL) {
                $out[] = self::c('ERI · Impuesto a la renta', 'aviso', 'El ejercicio tiene utilidad y no registra impuesto a la renta del período (ERI 603). '
                    . 'Se calcula con la conciliación tributaria (utilidad menos participación, más gastos no deducibles, menos exenciones); revise la declaración de renta antes de proponer.',
                    ['impuesto' => $imp]);
            } elseif ($base > 0) {
                $out[] = self::c('ERI · Impuesto a la renta', 'ok', 'Registrado: ' . self::m($imp) . ' (ERI 603).', ['impuesto' => $imp]);
            }
        }
        return $out;
    }

    // ── Consolidado por RUC ─────────────────────────────────────────────────

    private function consolidado(int $e, string $desde, string $hasta, int $idUsuario): array
    {
        $r = $this->eeff->getConsolidadoRuc($e, $idUsuario, $desde, $hasta, null, null, 5);
        if (empty($r['aplica'])) {
            return [self::c('Consolidado por RUC', 'info', 'El RUC tiene un solo establecimiento accesible: no hay consolidado que revisar.')];
        }
        $out = [];
        $descuadres = [];
        $inter = [];
        foreach ($r['por_establecimiento'] as $x) {
            $t = $x['situacion']['totales'] ?? [];
            $d = round((float) ($t['activos'] ?? 0) - (float) ($t['pasivo_patrimonio'] ?? 0), 2);
            if (abs($d) >= self::TOL) {
                $descuadres[] = $x['etiqueta'] . ' (' . self::m($d) . ')';
            }
            foreach (['activos' => 1, 'pasivos' => -1] as $g => $signo) {
                foreach ($x['situacion'][$g] ?? [] as $f) {
                    if ((int) ($f['nivel'] ?? 0) === 5 && abs((float) $f['saldo_final']) >= self::TOL
                        && preg_match('/(sucursal|matriz|establecimiento|interco|entre compa|relacionad)/iu', (string) ($f['nombre'] ?? ''))) {
                        $inter[] = ['est' => $x['etiqueta'], 'cuenta' => $f['codigo'] . ' ' . $f['nombre'], 'neto' => $signo * (float) $f['saldo_final']];
                    }
                }
            }
        }
        $out[] = self::c('Consolidado · Cuadre de cada establecimiento', $descuadres ? 'error' : 'ok',
            $descuadres ? 'Establecimientos con Activo ≠ Pasivo + Patrimonio: ' . implode('; ', $descuadres) . '. Corrija cada uno antes de consolidar.'
                : 'Los ' . count($r['por_establecimiento']) . ' establecimientos cuadran.');
        $tg = $r['total_general']['totales'] ?? [];
        $dg = round((float) ($tg['activo'] ?? 0) - (float) ($tg['pasivo_patrimonio'] ?? 0), 2);
        $out[] = self::c('Consolidado · Cuadre del total general', abs($dg) < self::TOL ? 'ok' : 'error',
            abs($dg) < self::TOL ? 'El total general del RUC cuadra.'
                : 'El total general del RUC no cuadra (Activo − Pasivo − Patrimonio = ' . self::m($dg) . '). Si cada establecimiento cuadra, revise los grupos de consolidación en modo ÚNICA (p. ej. capital).',
            ['diferencia' => $dg]);
        if ($inter) {
            $neto = round(array_sum(array_column($inter, 'neto')), 2);
            $out[] = self::c('Consolidado · Saldos entre establecimientos', abs($neto) < self::TOL ? 'info' : 'aviso',
                'Cuentas entre establecimientos (por nombre): ' . implode('; ', array_map(fn ($x) => $x['est'] . ': ' . $x['cuenta'] . ' ' . self::m($x['neto']), array_slice($inter, 0, 10)))
                . (abs($neto) < self::TOL ? '. Se compensan entre sí (neto 0,00); agrúpelas en Consolidación para que no inflen activo y pasivo.'
                    : '. No se compensan: neto ' . self::m($neto) . '. Lo que uno tiene por cobrar al otro debe estar por pagar en el otro por el mismo valor.'),
                ['neto' => $neto]);
        }
        return $out;
    }

    // ── Utilidades ──────────────────────────────────────────────────────────

    private function evaluacion(int $e, string $desde, string $hasta, ?int $cc, ?int $pr): array
    {
        $k = "{$e}|{$desde}|{$hasta}|{$cc}|{$pr}";
        return $this->evaluacion[$k] ??= $this->eeff->evaluarSupercias($e, $desde, $hasta, $cc, $pr);
    }

    /** Período anterior: el año anterior si el rango es un año calendario; si no, el mismo largo justo antes. */
    public static function periodoAnterior(string $desde, string $hasta): array
    {
        if (substr($desde, 5) === '01-01' && substr($hasta, 5) === '12-31' && substr($desde, 0, 4) === substr($hasta, 0, 4)) {
            $a = (int) substr($desde, 0, 4) - 1;
            return ["{$a}-01-01", "{$a}-12-31"];
        }
        $d = new \DateTimeImmutable($desde);
        $dias = (int) $d->diff(new \DateTimeImmutable($hasta))->days;
        $fin = $d->modify('-1 day');
        return [$fin->modify("-{$dias} days")->format('Y-m-d'), $fin->format('Y-m-d')];
    }

    private static function c(string $control, string $resultado, string $detalle, ?array $valores = null): array
    {
        $x = ['control' => $control, 'resultado' => $resultado, 'detalle' => $detalle];
        if ($valores !== null) {
            $x['valores'] = $valores;
        }
        return $x;
    }

    private static function m(float $v): string
    {
        return number_format($v, 2, ',', '.');
    }

    private static function f(string $d): string
    {
        return date('d-m-Y', strtotime($d));
    }
}
