<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\AjustesEeffRepository;
use App\repositories\modulos\EstadosFinancierosRepository;
use App\repositories\modulos\PlanCuentaRepository;
use App\Rules\modulos\AjustesEeffRules;
use App\Services\ReportService;

/**
 * Herramientas de SOLO LECTURA del asistente de ajustes en Estados Financieros (fase 1,
 * docs/diseno/asistente-ajustes-eeff.md §5). Reutilizan lo que el módulo ya calcula, con los
 * mismos filtros del reporte (empresa/establecimiento, rango, centro de costo y proyecto) y solo
 * documentos de producción. Ninguna escribe nada. Devuelven JSON resumido: la IA no recibe
 * listados completos (cuestan tokens y no aportan).
 *
 * El contexto ($ctx) lo arma el servidor a partir de la conversación, nunca de lo que escribe
 * el usuario o la IA: id_empresa del reporte, fechas, centro de costo y proyecto.
 */
class AjustesEeffHerramientasService
{
    /** Tope de caracteres que se le devuelven a la IA por herramienta. */
    public const MAX_SALIDA = 14000;

    private EstadosFinancierosService $eeff;

    public function __construct(
        private AjustesEeffRepository $repo,
        ?EstadosFinancierosService $eeff = null
    ) {
        $this->eeff = $eeff ?? new EstadosFinancierosService(new EstadosFinancierosRepository(), new ReportService());
    }

    /** @return list<array{nombre:string, descripcion:string, esquema:array}> */
    public function definiciones(): array
    {
        $rango = [
            'desde' => ['type' => 'string', 'description' => 'Fecha inicial AAAA-MM-DD. Si no se da, la del reporte abierto.'],
            'hasta' => ['type' => 'string', 'description' => 'Fecha final AAAA-MM-DD. Si no se da, la del reporte abierto.'],
        ];
        return [
            [
                'nombre' => 'estado_financiero',
                'descripcion' => 'Un estado financiero del rango: situacion (Estado de Situación Financiera), resultados (Estado de Resultados / ERI), '
                    . 'cambios_patrimonio (ECP, formato Supercías) o flujo_efectivo (EFE, formato Supercías). Devuelve cuentas con saldo y totales.',
                'esquema' => ['type' => 'object', 'properties' => [
                    'tipo'  => ['type' => 'string', 'enum' => AjustesEeffRules::TIPOS_ESTADO],
                    'nivel' => ['type' => 'integer', 'description' => 'Nivel de cuentas 1 a 5 (por defecto 3 para un resumen; 5 = detalle).'],
                ] + $rango, 'required' => ['tipo']],
            ],
            [
                'nombre' => 'saldos_contrarios',
                'descripcion' => 'Cuentas de detalle (nivel 5) con saldo contrario a su naturaleza en el rango: activos o gastos acreedores, '
                    . 'pasivos, patrimonio o ingresos deudores (p. ej. Caja o Bancos en negativo). Marca las que pueden ser correctoras '
                    . '(depreciación, amortización, provisiones), cuyo saldo contrario es normal.',
                'esquema' => ['type' => 'object', 'properties' => $rango],
            ],
            [
                'nombre' => 'mayor_cuenta',
                'descripcion' => 'Mayor auxiliar de una cuenta (por código; incluye sus subcuentas): saldo inicial, totales, saldo final, '
                    . 'totales por módulo de origen y los movimientos más grandes o los últimos, con su documento.',
                'esquema' => ['type' => 'object', 'properties' => [
                    'codigo' => ['type' => 'string', 'description' => 'Código de la cuenta, p. ej. 1.1.01.01'],
                    'orden'  => ['type' => 'string', 'enum' => ['mayores', 'ultimos'], 'description' => 'mayores = los de mayor valor (defecto); ultimos = los más recientes'],
                    'limite' => ['type' => 'integer', 'description' => 'Movimientos a listar, máximo ' . AjustesEeffRules::MAX_MOVIMIENTOS . ' (defecto 25).'],
                ] + $rango, 'required' => ['codigo']],
            ],
            [
                'nombre' => 'controles_integridad',
                'descripcion' => 'Controles del balance del rango: documentos sin asiento, asientos descuadrados, de documentos anulados, repetidos, '
                    . 'no contabilizados, falta de asiento de apertura y documentos de períodos cerrados.',
                'esquema' => ['type' => 'object', 'properties' => $rango],
            ],
            [
                'nombre' => 'diagnostico_descuadre',
                'descripcion' => 'Si el Estado de Situación no cuadra (Activo ≠ Pasivo + Patrimonio): los asientos que causan la diferencia y por qué.',
                'esquema' => ['type' => 'object', 'properties' => $rango],
            ],
            [
                'nombre' => 'cuadre_modulos',
                'descripcion' => 'Saldo de cada módulo contra la contabilidad. estado=situacion: bancos, caja, tarjetas, cuentas por cobrar y por pagar, '
                    . 'inventarios, anticipos, activos fijos. estado=resultados: ventas, costo de ventas y gastos de compras del período.',
                'esquema' => ['type' => 'object', 'properties' => [
                    'estado' => ['type' => 'string', 'enum' => ['situacion', 'resultados']],
                ] + $rango, 'required' => ['estado']],
            ],
            [
                'nombre' => 'cuadre_por_mes',
                'descripcion' => 'Para un módulo de cuadre_modulos (su campo modulo, salvo banco/caja/tarjetas): módulo vs. contabilidad mes a mes, '
                    . 'para saber en qué mes nace la diferencia.',
                'esquema' => ['type' => 'object', 'properties' => [
                    'modulo' => ['type' => 'string', 'description' => 'Clave del módulo devuelta por cuadre_modulos (p. ej. cuentas_por_cobrar, ventas).'],
                ] + $rango, 'required' => ['modulo']],
            ],
            [
                'nombre' => 'conciliacion_bancaria',
                'descripcion' => 'Conciliaciones bancarias cerradas en el rango: saldo del sistema y saldo del estado de cuenta del banco. '
                    . 'Es el respaldo de cualquier cifra objetivo de Bancos.',
                'esquema' => ['type' => 'object', 'properties' => $rango],
            ],
            [
                'nombre' => 'declaraciones_presentadas',
                'descripcion' => 'Declaraciones de IVA y de retenciones (F103) guardadas para el rango (meses declarados).',
                'esquema' => ['type' => 'object', 'properties' => $rango],
            ],
            [
                'nombre' => 'controles_estado',
                'descripcion' => 'Controles de cuadre de cada estado (pide primero este si la pregunta es si un estado «está bien»): '
                    . 'cambios_patrimonio (resultado vs. ER, saldo final = inicial + cambios, cuentas sin columna, apertura vs. cierre anterior, reserva legal), '
                    . 'flujo_efectivo (efectivo final vs. ESF, variación vs. movimiento, indirecto vs. directo, efectivo inicial vs. cierre anterior, «otros» sin regla), '
                    . 'resultados (cuentas sin casillero ERI, otro resultado integral, participación e impuesto al cierre del año), '
                    . 'consolidado (cuadre por establecimiento y del RUC, saldos entre establecimientos) o todos. '
                    . 'Cada control trae resultado ok | aviso | error | info y el detalle; los de mapeo se corrigen en el plan de cuentas, no con asientos.',
                'esquema' => ['type' => 'object', 'properties' => [
                    'estado' => ['type' => 'string', 'enum' => AjustesEeffControlesService::ESTADOS],
                ] + $rango, 'required' => ['estado']],
            ],
            [
                'nombre' => 'buscar_cuenta',
                'descripcion' => 'Busca cuentas del plan de cuentas por código o nombre. Devuelve código, nombre, nivel y código SRI.',
                'esquema' => ['type' => 'object', 'properties' => [
                    'texto' => ['type' => 'string'],
                    'tipo'  => ['type' => 'string', 'enum' => ['', 'activo', 'pasivo', 'patrimonio', 'ingreso', 'costo_gasto']],
                ], 'required' => ['texto']],
            ],
        ];
    }

    /**
     * Ejecuta una herramienta. Nunca lanza: un error se devuelve como texto para que la IA lo diga.
     *
     * @param array{id_empresa:int, fecha_inicio:string, fecha_fin:string, centro_costo:?int, proyecto:?int} $ctx
     */
    public function ejecutar(string $nombre, array $in, array $ctx): string
    {
        try {
            [$desde, $hasta] = AjustesEeffRules::rangoHerramienta($in, $ctx['fecha_inicio'], $ctx['fecha_fin']);
            $e  = (int) $ctx['id_empresa'];
            $cc = $ctx['centro_costo'] ?? null;
            $pr = $ctx['proyecto'] ?? null;
            $r = match ($nombre) {
                'estado_financiero'         => $this->estadoFinanciero((string) ($in['tipo'] ?? ''), (int) ($in['nivel'] ?? 3), $e, $desde, $hasta, $cc, $pr),
                'saldos_contrarios'         => $this->saldosContrarios($e, $desde, $hasta, $cc, $pr),
                'mayor_cuenta'              => $this->mayorCuenta($in, $e, $desde, $hasta, $cc, $pr),
                'controles_integridad'      => $this->controles($e, $desde, $hasta),
                'diagnostico_descuadre'     => $this->eeff->diagnosticarDescuadreBalance($e, $desde, $hasta, $cc, $pr),
                'cuadre_modulos'            => $this->cuadreModulos((string) ($in['estado'] ?? 'situacion'), $e, $desde, $hasta),
                'cuadre_por_mes'            => $this->cuadrePorMes((string) ($in['modulo'] ?? ''), $e, $desde, $hasta),
                'conciliacion_bancaria'     => ['conciliaciones' => $this->repo->conciliacionesBancarias($e, $desde, $hasta)],
                'declaraciones_presentadas' => ['declaraciones' => $this->repo->declaracionesPresentadas($e, $desde, $hasta)],
                'buscar_cuenta'             => $this->buscarCuenta($in, $e),
                'controles_estado'          => $this->controles4()->revisar((string) ($in['estado'] ?? 'todos'), $e, $desde, $hasta, $cc, $pr,
                                                   (int) ($ctx['id_usuario'] ?? $_SESSION['id_usuario'] ?? 0)),
                default                     => throw new \InvalidArgumentException('Herramienta no disponible.'),
            };
            return self::json(['desde' => $desde, 'hasta' => $hasta] + (is_array($r) ? $r : ['resultado' => $r]));
        } catch (\InvalidArgumentException $ex) {
            return self::json(['error' => $ex->getMessage()]);
        } catch (\Throwable $ex) {
            \App\Services\ErrorLogService::registrar($ex, ['ruta' => static::class, 'accion' => 'herramienta:' . $nombre]);
            return self::json(['error' => 'No se pudo consultar esa información en este momento.']);
        }
    }

    // ── Implementación ──────────────────────────────────────────────────────

    private ?AjustesEeffControlesService $controles4 = null;

    private function controles4(): AjustesEeffControlesService
    {
        return $this->controles4 ??= new AjustesEeffControlesService($this->repo, $this->eeff);
    }

    private function estadoFinanciero(string $tipo, int $nivel, int $e, string $desde, string $hasta, ?int $cc, ?int $pr): array
    {
        if (!in_array($tipo, AjustesEeffRules::TIPOS_ESTADO, true)) {
            throw new \InvalidArgumentException('Tipo de estado no reconocido.');
        }
        $nivel = max(1, min(5, $nivel));
        if ($tipo === 'situacion' || $tipo === 'resultados') {
            $d = $this->eeff->getReporte($tipo, $e, $desde, $hasta, $cc, $pr, $nivel);
            $out = ['nivel' => $nivel, 'totales' => self::redondear($d['totales'] ?? [])];
            foreach ($d as $grupo => $filas) {
                if ($grupo === 'totales' || !is_array($filas)) {
                    continue;
                }
                $out[$grupo] = array_map(fn ($f) => [
                    'codigo' => (string) ($f['codigo'] ?? ''), 'nombre' => (string) ($f['nombre'] ?? ''),
                    'nivel' => (int) ($f['nivel'] ?? 0), 'saldo' => round((float) ($f['saldo_final'] ?? 0), 2),
                ], $filas);
            }
            if ($tipo === 'situacion') {
                $t = $d['totales'] ?? [];
                $out['diferencia_activo_vs_pasivo_patrimonio'] = round((float) ($t['activos'] ?? 0) - (float) ($t['pasivo_patrimonio'] ?? 0), 2);
            }
            return $out;
        }
        if ($tipo === 'cambios_patrimonio') {
            $d = $this->eeff->getEcpMatriz($e, $desde, $hasta, $cc, $pr);
            $filas = [];
            foreach ($d['valores'] ?? [] as $fila => $cols) {
                $cols = array_filter(array_map(fn ($v) => round((float) $v, 2), $cols), fn ($v) => $v != 0.0);
                if ($cols) {
                    $filas[] = ['fila' => (string) $fila, 'nombre' => (string) (($d['filas'][$fila] ?? '') ?: $fila), 'valores' => $cols];
                }
            }
            return [
                'columnas' => $d['columnas'] ?? [],
                'filas' => $filas,
                'diferencias_saldo_final_vs_inicial_mas_cambios' => array_filter($d['diferencias'] ?? [], fn ($v) => (float) $v != 0.0),
                'resultado_ejercicio' => round((float) ($d['resultado_ejercicio'] ?? 0), 2),
                'cuentas_patrimonio_sin_mapeo_supercias' => array_slice((array) ($d['sin_mapeo'] ?? []), 0, 20),
            ];
        }
        $d = $this->eeff->getEfeDetalle($e, $desde, $hasta, $cc, $pr);
        return [
            'casilleros' => array_values(array_map(fn ($f) => ['codigo' => $f['codigo'], 'nombre' => $f['nombre'], 'valor' => $f['valor'], 'sin_regla' => $f['otros']],
                array_filter($d['filas'] ?? [], fn ($f) => (float) $f['valor'] != 0.0))),
            'controles' => $d['controles'] ?? [],
            'asientos_de_efectivo' => count((array) ($d['asientos'] ?? [])),
            'sin_cuenta_de_efectivo_mapeada' => $d['sin_efectivo'] ?? null,
            'sin_conciliar' => $d['sin_conciliar'] ?? null,
            'total_clasificado_en_otros' => $d['total_otros'] ?? 0,
        ];
    }

    private function saldosContrarios(int $e, string $desde, string $hasta, ?int $cc, ?int $pr): array
    {
        $out = [];
        $correctora = fn (string $n): bool => (bool) preg_match('/deprecia|amortiza|provisi|deterior|estimaci|incobrab|reserva para/iu', $n);
        $esf = $this->eeff->getReporte('situacion', $e, $desde, $hasta, $cc, $pr, 5);
        foreach (['activos' => 'activo', 'pasivos' => 'pasivo', 'patrimonio' => 'patrimonio'] as $g => $clase) {
            foreach ($esf[$g] ?? [] as $f) {
                if ((int) ($f['nivel'] ?? 0) === 5 && round((float) $f['saldo_final'], 2) < 0) {
                    $out[] = ['codigo' => $f['codigo'], 'nombre' => $f['nombre'], 'clase' => $clase,
                        'saldo' => round((float) $f['saldo_final'], 2), 'posible_correctora' => $correctora((string) $f['nombre'])];
                }
            }
        }
        $er = $this->eeff->getReporte('resultados', $e, $desde, $hasta, $cc, $pr, 5);
        foreach (['ingresos' => 'ingreso', 'costos' => 'costo', 'gastos' => 'gasto'] as $g => $clase) {
            foreach ($er[$g] ?? [] as $f) {
                if ((int) ($f['nivel'] ?? 0) === 5 && round((float) $f['saldo_final'], 2) < 0) {
                    $out[] = ['codigo' => $f['codigo'], 'nombre' => $f['nombre'], 'clase' => $clase,
                        'saldo' => round((float) $f['saldo_final'], 2), 'posible_correctora' => (bool) preg_match('/devoluc|descuento|rebaja/iu', (string) $f['nombre'])];
                }
            }
        }
        usort($out, fn ($a, $b) => $a['saldo'] <=> $b['saldo']);
        return ['nota' => 'saldo negativo = contrario a la naturaleza de la clase', 'cuentas' => array_slice($out, 0, 60), 'total_cuentas' => count($out)];
    }

    private function mayorCuenta(array $in, int $e, string $desde, string $hasta, ?int $cc, ?int $pr): array
    {
        $codigo = AjustesEeffRules::codigoCuenta((string) ($in['codigo'] ?? ''));
        $limite = max(1, min(AjustesEeffRules::MAX_MOVIMIENTOS, (int) ($in['limite'] ?? 25)));
        $d = $this->eeff->generarMayorAuxiliar($e, $codigo, $desde, $hasta, $cc, $pr);
        $movs = $d['movimientos'] ?? [];
        $debe = $haber = 0.0;
        $porModulo = [];
        foreach ($movs as $m) {
            $debe += (float) $m['debe'];
            $haber += (float) $m['haber'];
            $mod = (string) ($m['modulo_documento'] ?: 'asiento manual / sin documento');
            $porModulo[$mod] ??= ['debe' => 0.0, 'haber' => 0.0, 'movimientos' => 0];
            $porModulo[$mod]['debe'] += (float) $m['debe'];
            $porModulo[$mod]['haber'] += (float) $m['haber'];
            $porModulo[$mod]['movimientos']++;
        }
        $lista = $movs;
        if (($in['orden'] ?? 'mayores') === 'ultimos') {
            $lista = array_reverse($lista);
        } else {
            usort($lista, fn ($a, $b) => max((float) $b['debe'], (float) $b['haber']) <=> max((float) $a['debe'], (float) $a['haber']));
        }
        $ultimo = $movs ? end($movs) : null;
        return [
            'codigo' => $codigo,
            'saldo_inicial' => round((float) ($d['saldo_inicial'] ?? 0), 2),
            'total_debe' => round($debe, 2),
            'total_haber' => round($haber, 2),
            'saldo_final' => round((float) ($ultimo['saldo_acumulado'] ?? ($d['saldo_inicial'] ?? 0)), 2),
            'cantidad_movimientos' => count($movs),
            'por_modulo' => array_map(fn ($x) => self::redondear($x), $porModulo),
            'movimientos' => array_map(fn ($m) => [
                'fecha' => $m['fecha_asiento'] ? date('d-m-Y', strtotime((string) $m['fecha_asiento'])) : '',
                'comprobante' => $m['numero_comprobante'],
                'cuenta' => $m['codigo_cuenta'],
                'documento' => $m['documento_referencia'],
                'modulo' => $m['modulo_documento'],
                'detalle' => mb_substr((string) $m['referencia_detalle'], 0, 120),
                'debe' => round((float) $m['debe'], 2),
                'haber' => round((float) $m['haber'], 2),
            ], array_slice($lista, 0, $limite)),
        ];
    }

    private function controles(int $e, string $desde, string $hasta): array
    {
        $aviso = (new SincronizadorAsientosService())->avisoPeriodosCerrados([$e => null], $desde, $hasta);
        return ['avisos' => $aviso ? explode("\n", $aviso) : [], 'sin_problemas' => $aviso === null];
    }

    private function cuadreModulos(string $estado, int $e, string $desde, string $hasta): array
    {
        $svc = new CuadreModulosService();
        $d = $estado === 'resultados' ? $svc->resumenResultados($e, $desde, $hasta) : $svc->resumen($e, $desde, $hasta);
        $filas = [];
        foreach ($d['filas'] ?? [] as $f) {
            $fila = ['modulo' => $f['modulo'] ?? '', 'nombre' => $f['nombre'] ?? ''];
            if (!empty($f['sin_cuentas'])) {
                $fila['sin_cuenta_contable_configurada'] = true;
            } else {
                foreach (['inicio', 'fin'] as $k) {
                    if (isset($f[$k])) {
                        $fila[$k] = self::redondear($f[$k]);
                    }
                }
                if (isset($f['diferencia_periodo'])) {
                    $fila['diferencia_periodo'] = round((float) $f['diferencia_periodo'], 2);
                }
                foreach (['movimiento', 'periodo', 'total'] as $k) {
                    if (isset($f[$k]) && is_array($f[$k])) {
                        $fila[$k] = self::redondear($f[$k]);
                    }
                }
            }
            $filas[] = $fila;
        }
        return ['nota' => 'libros = según el módulo; contable = según los asientos', 'filas' => $filas];
    }

    private function cuadrePorMes(string $modulo, int $e, string $desde, string $hasta): array
    {
        $modulo = AjustesEeffRules::claveModulo($modulo);
        $d = (new CuadreModulosService())->comparacionMensual($e, $modulo, $desde, $hasta);
        unset($d['cuentas']);
        return $d;
    }

    private function buscarCuenta(array $in, int $e): array
    {
        $texto = AjustesEeffRules::textoBusqueda((string) ($in['texto'] ?? ''));
        $tipo = (string) ($in['tipo'] ?? '');
        $filas = (new PlanCuentaRepository())->searchCuentas($e, $texto, $tipo === 'costo_gasto' ? 'costo,gasto' : $tipo, 15);
        return ['cuentas' => array_map(fn ($c) => array_intersect_key($c, array_flip(['codigo', 'nombre', 'nivel', 'codigo_sri', 'estado'])), $filas)];
    }

    // ── Utilidades ──────────────────────────────────────────────────────────

    private static function redondear(array $a): array
    {
        foreach ($a as $k => $v) {
            if (is_float($v) || is_int($v)) {
                $a[$k] = round((float) $v, 2);
            } elseif (is_array($v)) {
                $a[$k] = self::redondear($v);
            }
        }
        return $a;
    }

    /** JSON acotado: si se pasa del tope, se recorta y se avisa (la IA puede pedir menos detalle). */
    public static function json(array $d): string
    {
        $s = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}';
        if (mb_strlen($s) > self::MAX_SALIDA) {
            $s = mb_substr($s, 0, self::MAX_SALIDA) . '… [recortado: pida menos detalle, otro nivel o un rango más corto]';
        }
        return $s;
    }
}
