<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\MayoresRepository;
use App\Services\ReportService;
use App\Helpers\ReportePdf;
use App\Helpers\ColumnasReporte;

class MayoresService
{
    private MayoresRepository $repository;
    private ReportService $reportService;

    public function __construct(MayoresRepository $repository, ReportService $reportService)
    {
        $this->repository = $repository;
        $this->reportService = $reportService;
    }

    public function getAniosDisponibles(int $idEmpresa): array
    {
        return $this->repository->getAniosDisponibles($idEmpresa);
    }

    public function getCentrosCostoActivos(int $idEmpresa): array
    {
        return $this->repository->getCentrosCostoActivos($idEmpresa);
    }

    public function getProyectosActivos(int $idEmpresa): array
    {
        return $this->repository->getProyectosActivos($idEmpresa);
    }

    /**
     * Arma el Mayor agrupado por cuenta. Cada cuenta abre con su SALDO INICIAL (el saldo al día
     * anterior a fecha_inicio, ver calcularSaldosIniciales()) y el saldo acumulado parte de él.
     * Aparecen también las cuentas con saldo inicial que no se movieron en el rango.
     *
     * Rango que cruza de año: la apertura que genera Cierre del Ejercicio es una foto completa de
     * los saldos, así que en su fecha el saldo de cada cuenta se REINICIA al valor de la apertura
     * (a cero si la cuenta no está en ella: resultados y Utilidad del Ejercicio) en lugar de
     * sumarse, que duplicaría las cuentas de balance. Esas filas ('apertura' => true) no entran
     * en los subtotales ni en los totales Debe/Haber. Con filtro por tercero, centro de costo o
     * proyecto no aplica: las líneas de la apertura no llevan esos datos.
     */
    public function generarMayor(int $idEmpresa, array $filtros): array
    {
        $movimientos = $this->repository->getMovimientos($idEmpresa, $filtros);
        $desglosables = $this->documentosDesglosables($idEmpresa, $movimientos);
        $filtrado = $this->esFiltroDetallado($filtros);
        $saldosIniciales = $this->calcularSaldosIniciales($idEmpresa, $filtros, $filtrado);

        // Aperturas del Cierre del Ejercicio dentro del rango (no en su primer día).
        $aperturas = $filtrado ? [] : array_map(static fn (array $a): array => [
            'id'     => (int) $a['id'],
            'fecha'  => (string) $a['fecha_asiento'],
            'numero' => (string) $a['numero_comprobante'],
        ], $this->repository->getAperturasGeneradasEnRango($idEmpresa, $filtros['fecha_inicio'], $filtros['fecha_fin']));
        $idsApertura = array_column($aperturas, 'id');

        // Movimientos agrupados por cuenta (ya vienen ordenados por código, fecha y asiento).
        $cuentas = [];
        foreach ($movimientos as $mov) {
            $idCuenta = (int) $mov['id_cuenta'];
            if (!isset($cuentas[$idCuenta])) {
                $cuentas[$idCuenta] = ['id_cuenta' => $idCuenta, 'codigo' => (string) $mov['codigo_cuenta'],
                    'nombre' => $mov['nombre_cuenta'], 'movs' => []];
            }
            $cuentas[$idCuenta]['movs'][] = $mov;
        }
        // Cuentas que solo tienen saldo inicial.
        foreach ($saldosIniciales as $idCuenta => $si) {
            if (!isset($cuentas[$idCuenta])) {
                $cuentas[$idCuenta] = ['id_cuenta' => $idCuenta, 'codigo' => $si['codigo'], 'nombre' => $si['nombre'], 'movs' => []];
            }
        }
        uasort($cuentas, static fn (array $a, array $b): int => strcmp($a['codigo'], $b['codigo']) ?: $a['id_cuenta'] <=> $b['id_cuenta']);

        $resultado = [];
        $totalDebe = 0.0;
        $totalHaber = 0.0;

        foreach ($cuentas as $idCuenta => $c) {
            $codigo = $c['codigo'];
            $prefijo = $codigo !== '' ? $codigo[0] : '1';
            // 1=Activo (Deudora), 2=Pasivo (Acreedora), 3=Patrimonio (Acreedora), 4=Ingresos (Acreedora), 5=Costos (Deudora), 6=Gastos (Deudora)
            $signo = in_array($prefijo, ['1', '5', '6'], true) ? 1.0 : -1.0;

            $saldoInicial = round($signo * ($saldosIniciales[$idCuenta]['saldo'] ?? 0.0), 2);
            $saldo = $saldoInicial;
            $subDebe = 0.0;
            $subHaber = 0.0;
            $filas = [];
            $pendientes = $aperturas; // aperturas del rango que esta cuenta aún no cruzó

            // Cruza las aperturas anteriores a $fecha (o todas, con null) en las que la cuenta no
            // tuvo línea: su saldo vuelve a cero.
            $aCero = function () use (&$pendientes, &$saldo, &$filas): void {
                $ap = array_shift($pendientes);
                if (abs($saldo) >= 0.005) {
                    $filas[] = $this->filaApertura($ap, 0.0, 0.0, 0.0);
                }
                $saldo = 0.0;
            };
            $cruzar = function (?string $fecha) use (&$pendientes, $aCero): void {
                while ($pendientes && ($fecha === null || $pendientes[0]['fecha'] <= $fecha)) {
                    $aCero();
                }
            };

            foreach ($c['movs'] as $mov) {
                $debe = (float) $mov['debe'];
                $haber = (float) $mov['haber'];
                $idAsiento = (int) $mov['id_asiento'];

                if ($pendientes && in_array($idAsiento, $idsApertura, true)) {
                    // Línea de una apertura generada: las anteriores que no tocaron la cuenta la
                    // dejan en cero y esta fija el saldo (no se suma).
                    while ($pendientes && $pendientes[0]['id'] !== $idAsiento) {
                        $aCero();
                    }
                    if ($pendientes) {
                        $ap = array_shift($pendientes);
                        $saldo = round($signo * ($debe - $haber), 2);
                        $filas[] = $this->filaApertura($ap, $debe, $haber, $saldo);
                        continue;
                    }
                }
                $cruzar((string) $mov['fecha_asiento']);

                $saldo = round($saldo + $signo * ($debe - $haber), 2);
                $subDebe += $debe;
                $subHaber += $haber;

                $filas[] = [
                    'id_asiento' => $mov['id_asiento'],
                    'fecha_asiento' => $mov['fecha_asiento'],
                    'numero_comprobante' => $mov['numero_comprobante'],
                    'documento_referencia' => $mov['documento_referencia'],
                    'referencia_detalle' => $mov['referencia_detalle'],
                    'concepto' => $mov['concepto'],
                    'tercero' => $mov['nombre_entidad'],
                    // Documento origen: con esto la vista enlaza "Documento Ref." a su modal.
                    'modulo_documento' => $mov['modulo_documento'],
                    'id_documento' => $mov['id_documento'],
                    // Línea del asiento + si se puede abrir el desglose por líneas del documento.
                    'id_linea' => (int) $mov['id_linea'],
                    'desglosable' => $this->esDesglosable($mov, $desglosables),
                    'apertura' => false,
                    'debe' => $debe,
                    'haber' => $haber,
                    'saldo_acumulado' => $saldo,
                ];
            }
            $cruzar(null);

            // Una cuenta que no tiene saldo inicial, ni movimientos propios, ni saldo final (solo
            // la tocó una apertura que la dejó en cero) no aporta nada.
            if (!$c['movs'] && abs($saldoInicial) < 0.005 && abs($saldo) < 0.005) {
                continue;
            }

            $totalDebe += $subDebe;
            $totalHaber += $subHaber;
            $resultado[] = [
                'id_cuenta' => $c['id_cuenta'],
                'codigo' => $codigo,
                'nombre' => $c['nombre'],
                'saldo_inicial' => $saldoInicial,
                'movimientos' => $filas,
                'subtotal_debe' => $subDebe,
                'subtotal_haber' => $subHaber,
                'saldo_final' => $saldo,
            ];
        }

        return [
            'cuentas' => $resultado,
            'fecha_saldo_inicial' => $filtros['fecha_inicio'],
            'fecha_saldo_final' => $filtros['fecha_fin'],
            'totales' => [
                'debe' => $totalDebe,
                'haber' => $totalHaber,
            ],
        ];
    }

    /**
     * Saldo de cada cuenta del asiento JUSTO ANTES de él, para el modal del asiento: id_cuenta
     * => saldo (según la naturaleza de la cuenta, como en el Mayor). Es el mismo valor que el
     * Mayor tiene en la fila anterior a la primera línea de este asiento en esa cuenta: saldo
     * inicial del día + lo que se registró ese día antes que el asiento.
     *
     * Solo para asientos contabilizados de producción (lo único que mayoriza); para los demás
     * devuelve [] y el modal no muestra la columna.
     *
     * @param int[] $idsCuenta
     */
    public function saldosAntesDeAsiento(int $idEmpresa, array $asiento, array $idsCuenta): array
    {
        $idAsiento = (int) ($asiento['id'] ?? 0);
        $fecha = substr((string) ($asiento['fecha_asiento'] ?? ''), 0, 10);
        $idsCuenta = array_values(array_unique(array_filter(array_map('intval', $idsCuenta))));
        if ($idAsiento <= 0 || $fecha === '' || !$idsCuenta
            || strtolower((string) ($asiento['estado'] ?? '')) !== 'contabilizado'
            || (string) ($asiento['tipo_ambiente'] ?? '') !== '2') {
            return [];
        }

        $mayor = $this->generarMayor($idEmpresa, ['fecha_inicio' => $fecha, 'fecha_fin' => $fecha, 'ids_cuenta' => $idsCuenta]);

        $res = [];
        foreach ($mayor['cuentas'] as $c) {
            $anterior = (float) $c['saldo_inicial'];
            foreach ($c['movimientos'] as $m) {
                if ((int) $m['id_asiento'] === $idAsiento) {
                    $res[(int) $c['id_cuenta']] = round($anterior, 2) + 0.0; // + 0.0: sin «-0»
                    break;
                }
                $anterior = (float) $m['saldo_acumulado'];
            }
        }
        return $res;
    }

    /**
     * Saldo de cada cuenta DESPUÉS del asiento: saldo antes (saldosAntesDeAsiento()) + lo que
     * mueven todas sus líneas en el asiento, según la naturaleza de la cuenta (1, 5 y 6
     * deudoras). Mismo valor que el Mayor tras el asiento y que la columna «Saldo final» del
     * modal (actualizarSaldosFinales()). Lo usan el PDF y el Excel del asiento.
     *
     * @param array $detalles líneas del asiento (id_cuenta_contable, codigo_cuenta, debe, haber)
     * @param array $saldosAntes id_cuenta => saldo antes del asiento
     * @return array id_cuenta => saldo después
     */
    public static function saldosDespuesDeAsiento(array $detalles, array $saldosAntes): array
    {
        $mov = [];
        $signo = [];
        foreach ($detalles as $d) {
            $cta = (int) ($d['id_cuenta_contable'] ?? 0);
            $mov[$cta] = ($mov[$cta] ?? 0.0) + (float) ($d['debe'] ?? 0) - (float) ($d['haber'] ?? 0);
            $signo[$cta] = in_array(substr((string) ($d['codigo_cuenta'] ?? ''), 0, 1), ['1', '5', '6'], true) ? 1.0 : -1.0;
        }
        $res = [];
        foreach ($saldosAntes as $cta => $ini) {
            if (isset($mov[$cta])) {
                $res[$cta] = round((float) $ini + $signo[$cta] * $mov[$cta], 2) + 0.0; // + 0.0: sin «-0»
            }
        }
        return $res;
    }

    /**
     * Saldo inicial (al día anterior a fecha_inicio) de una cuenta o de todas las que cuelgan de
     * un código padre, sumado según la naturaleza de cada cuenta. Misma regla que el SALDO
     * INICIAL del Mayor (calcularSaldosIniciales()). Lo usa el mayor auxiliar de Estados
     * Financieros.
     *
     * $filtros: fecha_inicio, codigo_prefijo y, opcionales, id_centro_costo / id_proyecto.
     */
    public function saldoInicialAgregado(int $idEmpresa, array $filtros): float
    {
        $saldos = $this->calcularSaldosIniciales($idEmpresa, $filtros, $this->esFiltroDetallado($filtros));
        $total = 0.0;
        foreach ($saldos as $s) {
            $signo = in_array(substr((string) $s['codigo'], 0, 1), ['1', '5', '6'], true) ? 1.0 : -1.0;
            $total += $signo * (float) $s['saldo'];
        }
        return round($total, 2) + 0.0; // + 0.0: sin «-0»
    }

    /** Filtro por tercero, centro de costo o proyecto: datos que las aperturas no detallan. */
    private function esFiltroDetallado(array $filtros): bool
    {
        return (!empty($filtros['tipo_entidad']) && !empty($filtros['id_entidad']))
            || !empty($filtros['id_centro_costo'])
            || !empty($filtros['id_proyecto']);
    }

    /**
     * Saldo de cada cuenta al día anterior a fecha_inicio (id_cuenta => Σ debe − haber).
     *
     * Punto de partida = la última apertura hasta fecha_inicio: la de Cierre del Ejercicio o la
     * primera del último grupo de aperturas manuales/migradas (misma regla que usa el cierre,
     * CierreEjercicioRepository::getPuntoPartidaApertura()), la que sea más reciente. Lo anterior
     * a ella no se suma, porque la apertura ya lo resume; sumarlo duplicaría los saldos. Si la
     * apertura cae justo en fecha_inicio, el saldo inicial es cero y la apertura se ve como
     * primer movimiento. Sin aperturas, se suma todo el histórico.
     *
     * Las cuentas de resultados (4/5/6/7) nunca suman antes del 01-01 del año consultado.
     */
    private function calcularSaldosIniciales(int $idEmpresa, array $filtros, bool $filtrado): array
    {
        $fi = (string) $filtros['fecha_inicio'];
        $inicioAnio = substr($fi, 0, 4) . '-01-01';

        $desde = null;
        if (!$filtrado) {
            $grupo = (new \App\repositories\modulos\CierreEjercicioRepository())->getPuntoPartidaApertura($idEmpresa, $fi);
            $generada = $this->repository->getUltimaAperturaGenerada($idEmpresa, $fi);
            $desde = max((string) $grupo, (string) $generada) ?: null;
        }
        $desdeResultados = max((string) $desde, $inicioAnio);

        return $this->repository->getSaldosIniciales($idEmpresa, $filtros, $desde, $desdeResultados, $filtrado);
    }

    /** Fila del mayor para una apertura de Cierre del Ejercicio que reinicia el saldo. */
    private function filaApertura(array $ap, float $debe, float $haber, float $saldo): array
    {
        return [
            'id_asiento' => $ap['id'],
            'fecha_asiento' => $ap['fecha'],
            'numero_comprobante' => $ap['numero'],
            'documento_referencia' => '',
            'referencia_detalle' => 'Saldo de apertura (reinicia el saldo; no suma en los totales)',
            'concepto' => '',
            'tercero' => '',
            'modulo_documento' => null,
            'id_documento' => null,
            'id_linea' => 0,
            'desglosable' => false,
            'apertura' => true,
            'debe' => $debe,
            'haber' => $haber,
            'saldo_acumulado' => $saldo,
        ];
    }

    // ── Desglose por líneas del documento ──────────────────────────────────────────────
    //
    // El asiento de un ingreso/egreso SUMA por cuenta las líneas del documento: cinco «otros
    // conceptos» al mismo gasto o diecisiete facturas de compra pagadas quedan en una sola línea
    // del asiento, con la glosa de la primera. El mayor lee el asiento, así que no puede mostrar
    // ese detalle por sí solo. El desglose lo reconstruye desde el documento, SOLO para mostrarlo:
    // el saldo y los totales siguen saliendo del asiento.

    /** Lado del asiento donde el documento pone su contrapartida (lo que se desglosa). */
    private const LADO_CONTRAPARTIDA = ['egreso' => 'debe', 'ingreso' => 'haber'];

    /** tipo_documento de las líneas manuales («otros conceptos»). */
    private const TIPO_MANUAL = ['egreso' => 'MANUAL', 'ingreso' => 'OTRO'];

    /** Cómo se lee cada tipo de línea en el desglose. */
    private const ETIQUETA_TIPO_LINEA = [
        'MANUAL'            => 'Otro concepto',
        'OTRO'              => 'Otro concepto',
        'COMPRA'            => 'Factura de compra',
        'LIQUIDACION'       => 'Liquidación de compra',
        'ROL'               => 'Rol de pagos',
        'IMPORTACION'       => 'Importación',
        'FACTURA'           => 'Factura de venta',
        'RECIBO'            => 'Recibo de venta',
        'FACTURA_REEMBOLSO' => 'Factura de reembolso',
    ];

    /** Tope de líneas por petición de desglose («Expandir todo» las pide juntas). */
    private const MAX_LINEAS_DESGLOSE = 1000;

    /**
     * Documentos (ingresos/egresos) del mayor con dos o más líneas: modulo => [id => true].
     * Una consulta por tipo de documento, no una por fila.
     */
    private function documentosDesglosables(int $idEmpresa, array $movimientos): array
    {
        $ids = [];
        foreach ($movimientos as $mov) {
            $modulo = (string) ($mov['modulo_documento'] ?? '');
            if (isset(self::LADO_CONTRAPARTIDA[$modulo]) && !empty($mov['id_documento'])) {
                $ids[$modulo][(int) $mov['id_documento']] = true;
            }
        }

        $res = [];
        foreach ($ids as $modulo => $lista) {
            try {
                $conteo = $this->repository->contarLineasDocumentos($idEmpresa, $modulo, array_keys($lista));
            } catch (\PDOException $e) {
                // Sin la tabla de detalle el mayor sale igual, solo que sin desglose.
                error_log('Mayores: no se pudo contar las líneas de ' . $modulo . '. ' . $e->getMessage());
                continue;
            }
            foreach ($conteo as $idDoc => $n) {
                if ($n >= 2) {
                    $res[$modulo][$idDoc] = true;
                }
            }
        }
        return $res;
    }

    /** La fila es la contrapartida de un documento con varias líneas (no la pata de banco/caja). */
    private function esDesglosable(array $mov, array $desglosables): bool
    {
        $modulo = (string) ($mov['modulo_documento'] ?? '');
        $lado = self::LADO_CONTRAPARTIDA[$modulo] ?? null;
        return $lado !== null
            && isset($desglosables[$modulo][(int) $mov['id_documento']])
            && (float) $mov[$lado] > 0;
    }

    /**
     * Desglose de varias líneas del mayor: id_linea => [
     *   'lineas'       => [[tipo, numero, descripcion, monto], …]  líneas del documento en esa cuenta
     *   'total_cuenta' => lo que el asiento lleva en esa cuenta (lado de la contrapartida)
     *   'ajuste'       => total_cuenta − suma de las líneas (redondeo, saldo sin línea propia…)
     *   'lineas_asiento' => cuántas líneas tiene esa cuenta en el asiento (normalmente 1)
     * ]. Las líneas que no son de un ingreso/egreso, o no son su contrapartida, no aparecen.
     *
     * @param int[] $idsLinea
     */
    public function getDesglose(int $idEmpresa, array $idsLinea): array
    {
        $idsLinea = array_slice(array_values(array_unique(array_filter(array_map('intval', $idsLinea)))), 0, self::MAX_LINEAS_DESGLOSE);
        if (!$idsLinea) {
            return [];
        }

        $lineas = array_values(array_filter(
            $this->repository->getLineasParaDesglose($idEmpresa, $idsLinea),
            static fn (array $l): bool => isset(self::LADO_CONTRAPARTIDA[(string) $l['modulo_doc']]) && !empty($l['id_doc'])
        ));
        if (!$lineas) {
            return [];
        }

        // Asientos y documentos involucrados: una consulta por cada cosa, no por fila.
        $asientos = [];
        foreach ($this->repository->getLineasAsientos($idEmpresa, array_column($lineas, 'id_asiento')) as $la) {
            $asientos[(int) $la['id_asiento']][] = $la;
        }
        $docs = [];
        foreach (array_keys(self::LADO_CONTRAPARTIDA) as $modulo) {
            $ids = array_column(array_filter($lineas, static fn (array $l): bool => $l['modulo_doc'] === $modulo), 'id_doc');
            foreach ($this->repository->getLineasDocumentos($idEmpresa, $modulo, $ids) as $d) {
                $docs[$modulo][(int) $d['id_doc']][] = $d;
            }
        }

        $res = [];
        $asignados = []; // cache por asiento+documento: varias filas del mismo asiento
        foreach ($lineas as $l) {
            $modulo   = (string) $l['modulo_doc'];
            $lado     = self::LADO_CONTRAPARTIDA[$modulo];
            $idAs     = (int) $l['id_asiento'];
            $idDoc    = (int) $l['id_doc'];
            $idCuenta = (int) $l['id_cuenta_contable'];
            if ((float) $l[$lado] <= 0) {
                continue; // pata de banco/caja: no es la que agrupa líneas del documento
            }

            $clave = $idAs . ':' . $modulo . ':' . $idDoc;
            $asignados[$clave] ??= $this->asignarLineasACuentas($modulo, $docs[$modulo][$idDoc] ?? [], $asientos[$idAs] ?? []);
            [$detalles, $porCuenta] = $asignados[$clave];

            $filas = [];
            $suma  = 0.0;
            foreach ($detalles as $d) {
                if (($d['cuenta_asignada'] ?? 0) !== $idCuenta) {
                    continue;
                }
                $monto  = round((float) $d['monto'], 2);
                $suma   = round($suma + $monto, 2);
                $tipo   = strtoupper(trim((string) $d['tipo_documento']));
                $filas[] = [
                    'tipo'        => self::ETIQUETA_TIPO_LINEA[$tipo] ?? ucfirst(strtolower(str_replace('_', ' ', $tipo))),
                    'numero'      => (string) ($d['numero_documento'] ?? ''),
                    'descripcion' => (string) ($d['descripcion'] ?? ''),
                    'monto'       => $monto,
                ];
            }

            $total = round((float) ($porCuenta[$idCuenta]['monto'] ?? (float) $l[$lado]), 2);
            $res[(int) $l['id_linea']] = [
                'lineas'         => $filas,
                'total_cuenta'   => $total,
                'ajuste'         => round($total - $suma, 2),
                'lineas_asiento' => (int) ($porCuenta[$idCuenta]['n'] ?? 1),
            ];
        }
        return $res;
    }

    /**
     * A qué cuenta del asiento fue a parar cada línea del documento (`cuenta_asignada`, 0 si no
     * se pudo saber). Mismo orden de criterios que usó el asiento al armarse:
     *   1. Línea manual con su cuenta guardada.
     *   2. Línea manual sin cuenta (documentos antiguos) cuya descripción es la glosa de una
     *      sola cuenta (el asiento guarda la descripción de la primera línea de cada grupo).
     *   3. Documento de cartera (factura, compra…): la cuenta cuya referencia lo nombra
     *      ("Pago facturas de compra 42869, 42870").
     *   4. Lo que quede, por saldo: si una sola cuenta tiene saldo sin explicar que lo cubra
     *      (o el asiento tiene una sola cuenta en ese lado), va ahí.
     *   5. Manuales aún sin cuenta: el cruce de CuentasDetalleDesdeAsiento (el del modal del
     *      documento), solo si cabe en el saldo de esa cuenta. Va al final porque empata por
     *      monto y, antes de mirar saldos, mandaba una línea a la cuenta equivocada.
     * Lo que no se resuelve no se inventa: queda fuera y su monto se ve como «Ajuste».
     *
     * @return array{0: array, 1: array<int,array{monto: float, n: int}>} [detalles, cuentas del lado]
     */
    private function asignarLineasACuentas(string $modulo, array $detalles, array $lineasAsiento): array
    {
        $lado = self::LADO_CONTRAPARTIDA[$modulo];
        $tipoManual = self::TIPO_MANUAL[$modulo];
        $colMonto = \App\repositories\modulos\MayoresRepository::DESGLOSE_DOCUMENTOS[$modulo]['monto'];

        $porCuenta = [];
        foreach ($lineasAsiento as $la) {
            $m = round((float) ($la[$lado] ?? 0), 2);
            $id = (int) ($la['id_cuenta_contable'] ?? 0);
            if ($m <= 0 || $id <= 0) {
                continue;
            }
            $porCuenta[$id] ??= ['monto' => 0.0, 'n' => 0, 'refs' => []];
            $porCuenta[$id]['monto'] = round($porCuenta[$id]['monto'] + $m, 2);
            $porCuenta[$id]['n']++;
            $porCuenta[$id]['refs'][] = (string) ($la['referencia_detalle'] ?? '');
        }
        if (!$porCuenta || !$detalles) {
            return [$detalles, $porCuenta];
        }

        $esManual = static fn (array $d): bool => strtoupper(trim((string) $d['tipo_documento'])) === $tipoManual;
        $norm = static fn (string $s): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $s)));
        $sinCuentaGuardada = []; // índices de líneas manuales sin cuenta guardada (para el paso 5)

        foreach ($detalles as $i => $d) {
            $detalles[$i]['cuenta_asignada'] = 0;
            $cta = (int) ($d['id_cuenta_contable'] ?? 0);
            if ($esManual($d)) {
                if ($cta > 0 && isset($porCuenta[$cta])) {
                    // 1. Cuenta guardada en la línea.
                    $detalles[$i]['cuenta_asignada'] = $cta;
                    continue;
                }
                $sinCuentaGuardada[] = $i;
                // 2. La glosa del asiento es la descripción de la primera línea de cada cuenta.
                $desc = $norm((string) ($d['descripcion'] ?? ''));
                if ($desc !== '') {
                    $coinciden = array_keys(array_filter(
                        $porCuenta,
                        static fn (array $c): bool => in_array($desc, array_map($norm, $c['refs']), true)
                    ));
                    if (count($coinciden) === 1) {
                        $detalles[$i]['cuenta_asignada'] = $coinciden[0];
                    }
                }
            } else {
                // 3. Documento de cartera nombrado en la referencia de una sola cuenta.
                $num = \App\Services\modulos\AsientoBuilderService::secuencialCorto((string) ($d['numero_documento'] ?? ''));
                if ($num !== '') {
                    $patron = '/(?<!\d)' . preg_quote($num, '/') . '(?!\d)/u';
                    $coinciden = array_keys(array_filter(
                        $porCuenta,
                        static fn (array $c): bool => (bool) preg_grep($patron, $c['refs'])
                    ));
                    if (count($coinciden) === 1) {
                        $detalles[$i]['cuenta_asignada'] = $coinciden[0];
                    }
                }
            }
        }

        // 4. Por saldo sin explicar.
        $saldo = array_map(static fn (array $c): float => $c['monto'], $porCuenta);
        foreach ($detalles as $d) {
            if ($d['cuenta_asignada'] > 0) {
                $saldo[$d['cuenta_asignada']] = round($saldo[$d['cuenta_asignada']] - (float) $d['monto'], 2);
            }
        }
        // Se repite mientras haya avance: asignar una línea puede dejar a otra con una sola opción.
        do {
            $avance = false;
            foreach ($detalles as $i => $d) {
                if ($d['cuenta_asignada'] > 0) {
                    continue;
                }
                $monto = round((float) $d['monto'], 2);
                $candidatas = count($porCuenta) === 1
                    ? array_keys($porCuenta)
                    : array_keys(array_filter($saldo, static fn (float $s): bool => $s >= $monto - 0.005));
                if (count($candidatas) === 1) {
                    $detalles[$i]['cuenta_asignada'] = $candidatas[0];
                    $saldo[$candidatas[0]] = round($saldo[$candidatas[0]] - $monto, 2);
                    $avance = true;
                }
            }
        } while ($avance);

        // 5. Manuales que siguen sin cuenta: el cruce del modal del documento
        //    (CuentasDetalleDesdeAsiento: referencia que contiene la descripción, mismo monto…),
        //    aceptado solo si esa cuenta todavía tiene saldo que lo cubra.
        $pendientes = array_values(array_filter($sinCuentaGuardada, static fn (int $i): bool => $detalles[$i]['cuenta_asignada'] === 0));
        if ($pendientes) {
            $copia = $detalles;
            \App\Helpers\CuentasDetalleDesdeAsiento::aplicar($copia, $lineasAsiento, $lado, $tipoManual, $colMonto);
            foreach ($pendientes as $i) {
                $cta = (int) ($copia[$i]['id_cuenta_contable'] ?? 0);
                $monto = round((float) $detalles[$i]['monto'], 2);
                if ($cta > 0 && isset($saldo[$cta]) && $saldo[$cta] >= $monto - 0.005) {
                    $detalles[$i]['cuenta_asignada'] = $cta;
                    $saldo[$cta] = round($saldo[$cta] - $monto, 2);
                }
            }
        }

        return [$detalles, $porCuenta];
    }

    /** Ruta y vista del Mayor en el catálogo de personalización (App\Helpers\ColumnasReporte). */
    private const RUTA_PERSONALIZAR  = 'modulos/mayores';
    private const VISTA_PERSONALIZAR = 'MOVIMIENTOS';

    /** Columnas de texto del Mayor, en su orden: a su izquierda va todo lo que no es importe. */
    private const COLUMNAS_TEXTO = ['fecha', 'comprobante', 'documento', 'tercero', 'glosa'];

    /**
     * Columnas visibles de un medio (clave => definición del catálogo, en su orden). Sin
     * personalización recibida, todas: el reporte sale como siempre.
     */
    private static function columnasVisibles(?array $columnas): array
    {
        $todas = ColumnasReporte::columnas(self::RUTA_PERSONALIZAR, self::VISTA_PERSONALIZAR);
        if ($columnas === null) {
            return $todas;
        }
        $vis = array_intersect_key($todas, $columnas);
        return $vis ?: $todas;
    }

    /**
     * Columna de texto que lleva las etiquetas (SALDO INICIAL, SUBTOTAL…): la última columna
     * de texto visible (Glosa, o la que quede a su izquierda). Comprobante nunca se oculta.
     */
    private static function columnaEtiqueta(array $claves): string
    {
        $texto = array_values(array_intersect(self::COLUMNAS_TEXTO, $claves));
        return (string) end($texto);
    }

    /**
     * Excel del Mayor con el formato común de los reportes (ReportService::construirSpreadsheet):
     * nombre de la empresa, filtros aplicados + totales + fecha de generación, un único
     * encabezado (fijo al desplazarse) y montos con formato numérico. Cada cuenta abre con
     * una fila de título resaltada y cierra con su subtotal; al final, el TOTAL GENERAL.
     *
     * $columnas: las visibles en el Excel según «Personalizar» (clave => definición); null =
     * todas. Las etiquetas van en la última columna de texto visible; sin la columna Fecha, la
     * fecha del saldo va en la etiqueta, y sin la columna Saldo, el saldo también.
     */
    public function exportarExcel(int $idEmpresa, array $datos, array $filtros, string $empresaNombre, ?array $columnas = null): void
    {
        $cols    = self::columnasVisibles($columnas);
        $claves  = array_keys($cols);
        $n       = count($claves);
        $headers = array_map(static fn (array $c): string => $c['titulo'], array_values($cols));
        $lbl     = self::columnaEtiqueta($claves);
        $hay     = static fn (string $k): bool => isset($cols[$k]);
        $fecha = static function ($v): string {
            $ts = strtotime((string) $v);
            return $ts ? date('d-m-Y', $ts) : (string) $v;
        };
        $m = static fn ($v): string => number_format((float) $v, 2, '.', ',');
        // Fila del Excel a partir de clave => valor, en el orden de las columnas visibles.
        $fila = static fn (array $v): array => array_map(static fn (string $k) => $v[$k] ?? null, $claves);
        // SALDO INICIAL / SALDO FINAL: fecha y saldo en su columna o, si está oculta, en la etiqueta.
        $saldo = static function (string $texto, string $dia, float $valor) use ($hay, $lbl, $fila, $m): array {
            $etq = $texto . ($hay('fecha') ? '' : ' AL ' . $dia) . ($hay('saldo') ? '' : ': ' . $m($valor));
            return $fila(['fecha' => $dia, $lbl => $etq, 'saldo' => $valor]);
        };

        $data  = [];
        $tipos = []; // índice de fila de $data => 'grp' | 'ini' | 'sub' | 'fin' | 'tot'
        $nMovs = 0;
        foreach ($datos['cuentas'] as $k => $cuenta) {
            if ($k > 0) {
                $data[] = array_fill(0, $n, null);
            }
            $tipos[count($data)] = 'grp';
            $data[] = $fila([$claves[0] => $cuenta['codigo'] . ' - ' . $cuenta['nombre']]);
            $tipos[count($data)] = 'ini';
            $data[] = $saldo('SALDO INICIAL', $fecha($filtros['fecha_inicio']), (float) ($cuenta['saldo_inicial'] ?? 0));

            foreach ($cuenta['movimientos'] as $mov) {
                $nMovs++;
                $data[] = $fila([
                    'fecha'       => $fecha($mov['fecha_asiento']),
                    'comprobante' => $mov['numero_comprobante'] ?: 'S/N',
                    'documento'   => (string) ($mov['documento_referencia'] ?: ''),
                    'tercero'     => (string) ($mov['tercero'] ?: ''),
                    'glosa'       => (string) ($mov['referencia_detalle'] ?: $mov['concepto'] ?: ''),
                    'debe'        => (float) $mov['debe'],
                    'haber'       => (float) $mov['haber'],
                    'saldo'       => (float) $mov['saldo_acumulado'],
                ]);
            }

            // Subtotal con Debe y Haber; el saldo va en su propia fila SALDO FINAL (a la fecha
            // final), igual que el SALDO INICIAL abre la cuenta.
            $tipos[count($data)] = 'sub';
            $data[] = $fila([$lbl => 'SUBTOTAL ' . $cuenta['codigo'],
                'debe' => (float) $cuenta['subtotal_debe'], 'haber' => (float) $cuenta['subtotal_haber']]);
            $tipos[count($data)] = 'fin';
            $data[] = $saldo('SALDO FINAL', $fecha($filtros['fecha_fin']), (float) $cuenta['saldo_final']);
        }
        if ($data) {
            $data[] = array_fill(0, $n, null);
            $tipos[count($data)] = 'tot';
            $data[] = $fila([$lbl => 'TOTAL GENERAL', 'debe' => (float) $datos['totales']['debe'], 'haber' => (float) $datos['totales']['haber']]);
        }

        $debe   = (float) $datos['totales']['debe'];
        $haber  = (float) $datos['totales']['haber'];
        $dinero = static fn (float $v): string => ($v < 0 ? '-$' : '$') . number_format(abs($v), 2);
        $periodo = 'Del ' . $fecha($filtros['fecha_inicio']) . ' al ' . $fecha($filtros['fecha_fin']);
        $info = ['Reporte' => 'Mayores']
            + $this->describirFiltros($idEmpresa, $datos, $filtros, $periodo)
            + [
                'Totales'  => sprintf('%d cuentas  |  %d movimientos  |  Debe %s  |  Haber %s  |  Diferencia %s',
                    count($datos['cuentas']), $nMovs, $dinero($debe), $dinero($haber), $dinero($debe - $haber)),
                'Generado' => date('d-m-Y H:i:s'),
            ];

        // Letra de la columna de cada clave visible.
        $letra = [];
        foreach ($claves as $i => $k) {
            $letra[$k] = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
        }
        $ultimaLetra = $letra[$claves[$n - 1]];

        $formatos = [];
        foreach (['debe', 'haber', 'saldo'] as $k) {
            if ($hay($k)) {
                $formatos[array_search($k, $claves, true) + 1] = '#,##0.00';
            }
        }
        $libro = $this->reportService->construirSpreadsheet($headers, $data, 'Mayores', $empresaNombre, $info, $formatos);

        // Ajustes sobre las filas de datos (las últimas count($data) filas de la hoja).
        $hoja     = $libro->getActiveSheet();
        $ultima   = $hoja->getHighestRow();
        $primera  = $ultima - count($data) + 1;
        $hoja->freezePane('A' . $primera); // el encabezado queda visible al bajar

        // Glosa y Tercero: ancho fijo con ajuste de texto en lugar del ancho automático.
        foreach (['tercero' => 35, 'glosa' => 55] as $k => $ancho) {
            if (!$hay($k)) {
                continue;
            }
            $hoja->getColumnDimension($letra[$k])->setAutoSize(false)->setWidth($ancho);
            if ($data) {
                $hoja->getStyle("{$letra[$k]}{$primera}:{$letra[$k]}{$ultima}")->getAlignment()
                     ->setWrapText(true)->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_TOP);
            }
        }
        if ($data) {
            foreach (['fecha', 'comprobante', 'documento'] as $k) {
                if ($hay($k)) {
                    $hoja->getStyle("{$letra[$k]}{$primera}:{$letra[$k]}{$ultima}")->getAlignment()
                         ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                }
            }
        }

        $relleno = static fn (string $rgb): array => [
            'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb],
        ];
        $derecha = \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT;
        foreach ($tipos as $i => $tipo) {
            $f = $primera + $i;
            if ($tipo === 'grp') {
                // La fila de la cuenta ocupa todo el ancho (como en el PDF).
                if ($n > 1) {
                    $hoja->mergeCells("A{$f}:{$ultimaLetra}{$f}");
                }
                $hoja->getStyle("A{$f}:{$ultimaLetra}{$f}")->applyFromArray([
                    'font' => ['bold' => true], 'fill' => $relleno('D9E2F3'),
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT],
                ]);
            } elseif ($tipo === 'ini' || $tipo === 'fin') {
                $hoja->getStyle("A{$f}:{$ultimaLetra}{$f}")->applyFromArray(['font' => ['bold' => true, 'italic' => true], 'fill' => $relleno('FBFBFB')]);
                $hoja->getStyle("{$letra[$lbl]}{$f}")->getAlignment()->setHorizontal($derecha);
            } else {
                $hoja->getStyle("A{$f}:{$ultimaLetra}{$f}")->applyFromArray([
                    'font' => ['bold' => true], 'fill' => $relleno($tipo === 'tot' ? 'BDD7EE' : 'F2F2F2'),
                    'borders' => ['top' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]],
                ]);
                $hoja->getStyle("{$letra[$lbl]}{$f}")->getAlignment()->setHorizontal($derecha);
            }
        }

        $this->reportService->descargarSpreadsheet($libro, 'Mayores');
    }

    /**
     * PDF del Mayor con el formato común de los reportes (App\Helpers\ReportePdf): logo del
     * establecimiento, caja "Filtros aplicados", banda de indicadores y pie "Página x/y".
     *
     * El listado se escribe por bloques (App\Helpers\PdfPorBloques): una fila por writeHTML,
     * con la cabecera de columnas repetida en cada hoja. En un solo writeHTML el tiempo crece
     * al cuadrado de los movimientos. La cabecera de cada cuenta viaja con su primer
     * movimiento, para no quedar sola al pie de una hoja.
     *
     * $columnas: las visibles en el PDF según «Personalizar» (null = todas); el ancho se
     * reparte entre ellas. $horizontal: orientación de la hoja (por defecto, horizontal).
     */
    public function exportarPdf(int $idEmpresa, array $datos, array $filtros, string $empresaNombre, ?array $columnas = null, bool $horizontal = true): void
    {
        $pt = 7.0;
        $e  = static fn ($v): string => htmlspecialchars((string) $v);
        $m  = static fn ($v): string => number_format((float) $v, 2, '.', ',');
        $fecha = static function ($v): string {
            $ts = strtotime((string) $v);
            return $ts ? date('d-m-Y', $ts) : (string) $v;
        };

        $cols   = self::columnasVisibles($columnas);
        $claves = array_keys($cols);
        $hay    = static fn (string $k): bool => isset($cols[$k]);
        // Ancho (%) de cada columna visible, repartido según su peso en el catálogo.
        $an = ColumnasReporte::anchosPdf(array_map(static fn (array $c): float => $c['ancho'], $cols));
        $texto = static fn (string $t, string $k): string => ReportePdf::texto($t, ReportePdf::anchoPt($an[$k], $horizontal), $pt);
        $anTexto = array_sum(array_intersect_key($an, array_flip(self::COLUMNAS_TEXTO)));

        $th = '';
        foreach ($cols as $k => $c) {
            $th .= "<th style='width:{$an[$k]}%;'>" . $e($c['titulo']) . '</th>';
        }

        // Celdas de importes (Debe, Haber, Saldo) de una fila especial, solo las visibles.
        $importes = static function (array $valores, string $estilo = '') use ($hay, $an): string {
            $html = '';
            foreach (['debe', 'haber', 'saldo'] as $k) {
                if ($hay($k)) {
                    $v = $valores[$k] ?? '';
                    $html .= "<td" . ($v !== '' ? " class='text-end'" : '') . " style='width:{$an[$k]}%;{$estilo}'>{$v}</td>";
                }
            }
            return $html;
        };
        // SALDO INICIAL / FINAL: fecha en su columna (o en la etiqueta) y el saldo en la suya
        // (o junto a la etiqueta, si la columna Saldo no sale).
        $filaSaldo = static function (string $texto, string $dia, float $valor) use ($hay, $an, $anTexto, $m, $importes): string {
            $etq  = $texto . ($hay('fecha') ? '' : ' AL ' . $dia) . ($hay('saldo') ? '' : ': ' . $m($valor));
            $html = "<tr class='ini'>";
            if ($hay('fecha')) {
                $html .= "<td class='text-center' style='width:{$an['fecha']}%;'>{$dia}</td>";
            }
            $html .= "<td class='text-end' style='width:" . ($anTexto - ($hay('fecha') ? $an['fecha'] : 0)) . "%;'>{$etq}</td>";
            return $html . $importes(['saldo' => $m($valor)]) . '</tr>';
        };

        // Filas para PdfPorBloques: la cabecera de cada cuenta va junto con su primer
        // movimiento (nunca sola al pie de una hoja) y, si abre hoja, sin el separador.
        $filas = [];
        $nMovs = 0;
        foreach ($datos['cuentas'] as $k => $cuenta) {
            $grp = "<tr class='grp'><td style='width:100%;'>" . $e($cuenta['codigo'] . ' - ' . $cuenta['nombre']) . '</td></tr>';
            $sep = $k > 0 ? ["<tr class='sep'><td style='width:100%;'>&nbsp;</td></tr>"] : [];
            $ini = $filaSaldo('SALDO INICIAL', $fecha($filtros['fecha_inicio']), (float) ($cuenta['saldo_inicial'] ?? 0));
            $pendiente = [$grp, $ini];

            $i = 0;
            foreach ($cuenta['movimientos'] as $mov) {
                $nMovs++;
                $z = (++$i % 2 === 0) ? 'background:#f6f8fa;' : '';
                if (!empty($mov['apertura'])) {
                    $z = 'background:#fff8e1;font-style:italic;';
                }
                $celdas = [
                    'fecha'       => ['text-center', $fecha($mov['fecha_asiento'])],
                    'comprobante' => ['text-center', $texto((string) ($mov['numero_comprobante'] ?: 'S/N'), 'comprobante')],
                    'documento'   => ['', $hay('documento') ? $texto((string) $mov['documento_referencia'], 'documento') : ''],
                    'tercero'     => ['', $hay('tercero') ? $texto((string) $mov['tercero'], 'tercero') : ''],
                    'glosa'       => ['', $hay('glosa') ? $texto((string) ($mov['referencia_detalle'] ?: $mov['concepto']), 'glosa') : ''],
                    'debe'        => ['text-end', $m($mov['debe'])],
                    'haber'       => ['text-end', $m($mov['haber'])],
                    'saldo'       => ['text-end', $m($mov['saldo_acumulado']), 'font-weight:bold;'],
                ];
                $tr = '<tr>';
                foreach ($claves as $c) {
                    [$cls, $val] = $celdas[$c];
                    $tr .= '<td' . ($cls !== '' ? " class='{$cls}'" : '') . " style='width:{$an[$c]}%;{$z}" . ($celdas[$c][2] ?? '') . "'>{$val}</td>";
                }
                $tr .= '</tr>';
                if ($pendiente) {
                    $filas[] = ['html' => array_merge($sep, $pendiente, [$tr]), 'html_salto' => array_merge($pendiente, [$tr]), 'alto' => 28.0];
                    $pendiente = [];
                } else {
                    $filas[] = $tr;
                }
            }

            $sub = "<tr class='sub'>"
                . "<td class='text-end' style='width:{$anTexto}%;'>SUBTOTAL " . $e($cuenta['codigo']) . ':</td>'
                . $importes(['debe' => $m($cuenta['subtotal_debe']), 'haber' => $m($cuenta['subtotal_haber'])])
                . '</tr>';
            $fin = $filaSaldo('SALDO FINAL', $fecha($filtros['fecha_fin']), (float) $cuenta['saldo_final']);
            // Subtotal y saldo final viajan juntos (nunca el saldo solo al inicio de una hoja).
            $filas[] = $pendiente
                ? ['html' => array_merge($sep, $pendiente, [$sub, $fin]), 'html_salto' => array_merge($pendiente, [$sub, $fin]), 'alto' => 35.0]
                : ['html' => [$sub, $fin], 'html_salto' => [$sub, $fin], 'alto' => 14.0];
        }

        if (!$filas) {
            $filas[] = "<tr><td class='text-center' style='width:100%;padding:8px;'>Sin movimientos para los filtros aplicados.</td></tr>";
            $final   = '';
        } else {
            // El total general va en tabla aparte: un <tfoot> se repetiría al pie de cada hoja.
            $final = "<table class='tot'><tr>"
                . "<td class='text-end' style='width:{$anTexto}%;'>TOTAL GENERAL:</td>"
                . $importes(['debe' => $m($datos['totales']['debe']), 'haber' => $m($datos['totales']['haber'])])
                . '</tr></table>';
        }

        $debe  = (float) $datos['totales']['debe'];
        $haber = (float) $datos['totales']['haber'];
        $kpis = [
            ['Cuentas', (string) count($datos['cuentas'])],
            ['Movimientos', (string) $nMovs],
            ['Total Debe', '$' . $m($debe), false, '#146c43'],
            ['Total Haber', '$' . $m($haber), false, '#b02a37'],
            ['Diferencia', '$' . $m($debe - $haber), true],
        ];

        $subtitulo = 'Del ' . $fecha($filtros['fecha_inicio']) . ' al ' . $fecha($filtros['fecha_fin']);
        $css = "tr.grp td { background:#eaf1fb; border:1px solid #9aa7b4; font-weight:bold; font-size:8pt; padding:3px 5px; color:#1b2a3a; }
                tr.ini td { background:#fbfbfb; font-weight:bold; font-style:italic; color:#444; }
                tr.sub td { background:#f1f4f8; font-weight:bold; color:#2c4a6b; }
                tr.sep td { border:none; background:#fff; padding:0; font-size:4.5pt; }";

        $inicio = ReportePdf::inicio($pt,
            ReportePdf::encabezado($idEmpresa, $empresaNombre, 'MAYORES', $subtitulo)
            . ReportePdf::filtros($this->describirFiltros($idEmpresa, $datos, $filtros, $subtitulo))
            . ReportePdf::indicadores($kpis),
            $css);

        $autoload = \MVC_ROOT . '/vendor/autoload.php';
        if (file_exists($autoload)) require_once $autoload;
        $pdf = new \Spipu\Html2Pdf\Html2Pdf($horizontal ? 'L' : 'P', 'A4', 'es');
        // Por bloques: con un solo writeHTML el tiempo crece al cuadrado de los movimientos.
        \App\Helpers\PdfPorBloques::escribir($pdf, $inicio, "<tr>{$th}</tr>", $filas, $final);
        if (ob_get_length()) ob_end_clean();
        $pdf->output('Mayores_' . date('Ymd_His') . '.pdf', 'D');
        exit;
    }

    /**
     * Filtros en texto para el PDF. Los nombres de cuenta y tercero salen de los propios
     * movimientos (con el filtro puesto, todos son de esa cuenta / ese tercero); centro de
     * costo y proyecto, de sus catálogos de la empresa.
     */
    private function describirFiltros(int $idEmpresa, array $datos, array $filtros, string $periodo): array
    {
        $cuenta = 'Todas';
        if (!empty($filtros['id_cuenta'])) {
            $c = $datos['cuentas'][0] ?? null;
            $cuenta = $c ? $c['codigo'] . ' - ' . $c['nombre'] : 'Seleccionada (sin movimientos)';
        }

        $tipos   = ['cliente' => 'Cliente', 'proveedor' => 'Proveedor', 'empleado' => 'Empleado'];
        $tercero = 'Todos';
        if (!empty($filtros['tipo_entidad'])) {
            $tercero = $tipos[$filtros['tipo_entidad']] ?? $filtros['tipo_entidad'];
            if (!empty($filtros['id_entidad'])) {
                $nombre = $datos['cuentas'][0]['movimientos'][0]['tercero'] ?? '';
                $tercero .= ': ' . ($nombre !== '' ? $nombre : 'seleccionado (sin movimientos)');
            }
        }

        $buscar = static function (array $lista, $id): string {
            foreach ($lista as $r) {
                if ((int) $r['id'] === (int) $id) {
                    return $r['codigo'] . ' - ' . $r['nombre'];
                }
            }
            return 'Seleccionado';
        };
        $res = [
            'Período' => $periodo,
            'Cuenta'  => $cuenta,
            'Tercero' => $tercero,
        ];
        // Centro de costo y proyecto solo se listan si se filtró por ellos (muchas empresas no los usan).
        if (!empty($filtros['id_centro_costo'])) {
            $res['Centro de costo'] = $buscar($this->repository->getCentrosCostoActivos($idEmpresa), $filtros['id_centro_costo']);
        }
        if (!empty($filtros['id_proyecto'])) {
            $res['Proyecto'] = $buscar($this->repository->getProyectosActivos($idEmpresa), $filtros['id_proyecto']);
        }
        return $res;
    }
}
