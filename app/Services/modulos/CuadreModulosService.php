<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ActivoFijoRepository;
use App\repositories\modulos\ComprasRepository;
use App\repositories\modulos\ControlBancarioRepository;
use App\repositories\modulos\CuentasPorCobrarRepository;
use App\repositories\modulos\CuentasPorPagarRepository;
use App\repositories\modulos\FormaPagoRepository;
use App\repositories\modulos\ReporteInventarioRepository;
use App\repositories\modulos\ReporteVentasRepository;
use App\Rules\modulos\ControlBancarioRules;
use App\Services\ComprobacionContableService;
use App\Services\LogSistemaService;
use App\Services\ReportService;

/**
 * "Cuadre con módulos" de Estados Financieros: la Comprobación con Contabilidad vista desde
 * la contabilidad. Para cada módulo con saldo propio (cada cuenta bancaria, Cuentas por
 * Cobrar, Cuentas por Pagar, Inventarios, cada caja y los anticipos de clientes y
 * proveedores) da el saldo según el módulo y según sus cuentas
 * contables, y el detalle documento por documento con la misma pantalla común
 * (public/js/comprobacion_contable.js). Solo lectura.
 *
 * Los cálculos son los mismos que usa cada módulo: aquí solo se reúnen.
 */
class CuadreModulosService
{
    /** Módulos con definición en el motor común: clave => [repositorio, nombre]. */
    private const MODULOS = [
        'cxc'        => [CuentasPorCobrarRepository::class, 'Cuentas por Cobrar'],
        'cxp'        => [CuentasPorPagarRepository::class, 'Cuentas por Pagar'],
        'inventario' => [ReporteInventarioRepository::class, 'Inventarios'],
    ];

    private ComprobacionContableService $comprobacion;
    private ControlBancarioService $bancos;
    private FormaPagoRepository $formas;

    public function __construct(?ComprobacionContableService $comprobacion = null, ?ControlBancarioService $bancos = null)
    {
        $this->formas = new FormaPagoRepository();
        $this->comprobacion = $comprobacion ?? new ComprobacionContableService();
        $this->bancos = $bancos ?? new ControlBancarioService(
            new ControlBancarioRepository(),
            new ControlBancarioRules(),
            new LogSistemaService(),
            new ReportService()
        );
    }

    private function validarPeriodo(string $fechaInicio, string $fechaFin): void
    {
        if ($fechaInicio === '' || $fechaFin === '') {
            throw new \InvalidArgumentException('Debe indicar el período a comprobar (Desde y Hasta).');
        }
        (new \App\Rules\RangoFechasRules())->validar($fechaInicio, $fechaFin);
    }

    private function definicion(string $modulo): array
    {
        if (!isset(self::MODULOS[$modulo])) {
            throw new \InvalidArgumentException('Módulo no reconocido para el cuadre.');
        }
        $clase = self::MODULOS[$modulo][0];
        $repo = new $clase();
        return $repo->definicionComprobacionContable();
    }

    /**
     * Una fila por cuenta bancaria (las que comparten cuenta contable van juntas, como en
     * Control Bancario) y una por cada módulo, con los saldos de cada lado.
     */
    public function resumen(int $idEmpresa, string $fechaInicio, string $fechaFin): array
    {
        $this->validarPeriodo($fechaInicio, $fechaFin);
        $filas = [];

        $vistas = [];
        foreach ($this->bancos->getFormasBancarias($idEmpresa) as $forma) {
            $idForma = (int) $forma['id'];
            if (isset($vistas[$idForma])) {
                continue; // ya entró junto con otra que comparte su cuenta contable
            }
            $r = $this->bancos->getComprobacionContable($idEmpresa, $idForma, $fechaInicio, $fechaFin, false);
            if (!empty($r['sin_cuenta_contable'])) {
                $filas[] = ['modulo' => 'banco', 'id_forma' => $idForma, 'nombre' => 'Banco: ' . $forma['nombre'], 'sin_cuentas' => true];
                continue;
            }
            foreach ($r['formas'] as $f) {
                $vistas[(int) $f['id']] = true;
            }
            $filas[] = [
                'modulo' => 'banco',
                'id_forma' => $idForma,
                'nombre' => 'Banco: ' . implode(', ', array_column($r['formas'], 'nombre')),
                'sin_cuentas' => false,
                'cuentas' => $r['cuentas'],
                'inicio' => $r['inicio'],
                'fin' => $r['fin'],
            ];
        }

        // Caja y tarjetas: una fila por forma de pago no bancaria (las que comparten cuenta, juntas).
        foreach (self::POR_FORMA as $modulo => $prefijo) {
            $formas = $this->formasDe($modulo, $idEmpresa);
            $vistas = [];
            foreach ($formas as $forma) {
                $idForma = (int) $forma['id'];
                if (isset($vistas[$idForma])) {
                    continue;
                }
                $grupo = $this->grupoCaja($formas, $idForma);
                if (!$grupo['cuentas']) {
                    $filas[] = ['modulo' => $modulo, 'id_forma' => $idForma, 'nombre' => $prefijo . $forma['nombre'], 'sin_cuentas' => true];
                    continue;
                }
                foreach ($grupo['formas'] as $idF) {
                    $vistas[$idF] = true;
                }
                $r = $this->comprobacion->resumir($this->definicionGrupo($modulo, $grupo), $idEmpresa, $fechaInicio, $fechaFin);
                $filas[] = ['modulo' => $modulo, 'id_forma' => $idForma, 'nombre' => $prefijo . implode(', ', $grupo['nombres'])] + $r;
            }
        }

        foreach (self::MODULOS as $clave => [, $nombre]) {
            $r = $this->comprobacion->resumir($this->definicion($clave), $idEmpresa, $fechaInicio, $fechaFin);
            $filas[] = ['modulo' => $clave, 'id_forma' => null, 'nombre' => $nombre] + $r;
        }

        foreach (self::ANTICIPOS as $clave => [$proveedor, $nombre]) {
            $r = $this->comprobacion->resumir($this->definicionAnticipos($idEmpresa, $proveedor), $idEmpresa, $fechaInicio, $fechaFin);
            $filas[] = ['modulo' => $clave, 'id_forma' => null, 'nombre' => $nombre] + $r;
        }

        foreach (self::ACTIVOS as $clave => [$depreciacion, $nombre]) {
            $r = $this->comprobacion->resumir($this->definicionActivos($idEmpresa, $depreciacion), $idEmpresa, $fechaInicio, $fechaFin);
            $filas[] = ['modulo' => $clave, 'id_forma' => null, 'nombre' => $nombre] + $r;
        }

        return ['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin, 'filas' => $filas];
    }

    /**
     * Estado de Resultados: ventas y costo de ventas según los documentos contra sus cuentas,
     * medidos solo dentro del período (ver ReporteVentasRepository, 'solo_periodo').
     * clave => [repositorio, método de la definición, nombre].
     */
    private const RESULTADOS = [
        'ventas'         => [ReporteVentasRepository::class, 'definicionComprobacionVentas', 'Ventas (Facturas, Recibos y Notas de Crédito)'],
        'costo_ventas'   => [ReporteVentasRepository::class, 'definicionComprobacionCostoVentas', 'Costo de Ventas (Kardex)'],
        'gastos_compras' => [ComprasRepository::class, 'definicionComprobacionGastosCompras', 'Gastos de Compras (Compras y Liquidaciones)'],
    ];

    private function definicionResultados(string $modulo): array
    {
        [$clase, $metodo] = self::RESULTADOS[$modulo];
        return (new $clase())->{$metodo}();
    }

    /** Una fila por comparación del Estado de Resultados, con lo movido en el período de cada lado. */
    public function resumenResultados(int $idEmpresa, string $fechaInicio, string $fechaFin): array
    {
        $this->validarPeriodo($fechaInicio, $fechaFin);
        $filas = [];
        foreach (self::RESULTADOS as $clave => [, , $nombre]) {
            $r = $this->comprobacion->resumir($this->definicionResultados($clave), $idEmpresa, $fechaInicio, $fechaFin);
            $filas[] = ['modulo' => $clave, 'id_forma' => null, 'nombre' => $nombre] + $r;
        }
        return ['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin, 'filas' => $filas];
    }

    /**
     * Botones «Comparar con ventas / compras» del Estado de Resultados: qué columnas de
     * documentos muestra cada comparación. Clave de columna => tipo del cruce; con ':resta'
     * cuenta solo los documentos de ese tipo que restan (notas de crédito de compra, que en
     * la definición de compras son 'compra' con monto negativo).
     */
    private const COMPARAR = [
        'ventas' => [
            'titulo'      => 'Ventas vs. Ingresos',
            'contabilidad' => 'Ingresos por ventas (contabilidad)',
            'columnas'    => ['facturas' => 'factura_venta', 'recibos' => 'recibo_venta', 'notas_credito' => 'nota_credito'],
            'nombres'     => ['facturas' => 'Facturas', 'recibos' => 'Recibos', 'notas_credito' => '(−) Notas de crédito'],
        ],
        'costo_ventas' => [
            'titulo'      => 'Costo de Ventas vs. Kardex',
            'contabilidad' => 'Costo de ventas (contabilidad)',
            'columnas'    => ['facturas' => 'factura_venta', 'recibos' => 'recibo_venta', 'notas_credito' => 'nota_credito'],
            'nombres'     => ['facturas' => 'Facturas', 'recibos' => 'Recibos', 'notas_credito' => '(−) Notas de crédito'],
        ],
        'gastos_compras' => [
            'titulo'      => 'Compras vs. Gastos',
            'contabilidad' => 'Gastos de compras (contabilidad)',
            'columnas'    => ['compras' => 'compra', 'liquidaciones' => 'liquidacion_compra', 'notas_credito' => 'compra:resta'],
            'nombres'     => ['compras' => 'Compras', 'liquidaciones' => 'Liquidaciones', 'notas_credito' => '(−) Notas de crédito'],
        ],
    ];

    private const MESES = ['', 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
        'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    /**
     * Estado de Resultados: documentos del período (por tipo) contra la contabilidad, mes a
     * mes. Es el mismo cruce del aviso de descuadre (resumenResultados), desglosado.
     */
    public function comparacionMensual(int $idEmpresa, string $modulo, string $fechaInicio, string $fechaFin): array
    {
        $this->validarPeriodo($fechaInicio, $fechaFin);
        if (!isset(self::COMPARAR[$modulo])) {
            throw new \InvalidArgumentException('Comparación no reconocida.');
        }
        $conf = self::COMPARAR[$modulo];
        $base = [
            'modulo' => $modulo,
            'nombre' => self::RESULTADOS[$modulo][2],
            'titulo' => $conf['titulo'],
            'etiqueta_contabilidad' => $conf['contabilidad'],
            'columnas' => $conf['nombres'],
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
        ];
        $r = $this->comprobacion->resumirPorMes($this->definicionResultados($modulo), $idEmpresa, $fechaInicio, $fechaFin);
        if (!empty($r['sin_cuentas'])) {
            return $base + ['sin_cuentas' => true];
        }

        // Todos los meses del período, aunque no tengan movimiento.
        $vacio = array_fill_keys(array_keys($conf['columnas']), 0.0) + ['otros' => 0.0, 'documentos' => 0.0, 'contabilidad' => 0.0];
        $meses = [];
        $d = new \DateTimeImmutable(substr($fechaInicio, 0, 7) . '-01');
        $fin = substr($fechaFin, 0, 7);
        while ($d->format('Y-m') <= $fin) {
            $meses[$d->format('Y-m')] = $vacio;
            $d = $d->modify('+1 month');
        }

        $porTipo = array_flip($conf['columnas']);
        foreach ($r['filas'] as $f) {
            if (!isset($meses[$f['mes']])) {
                continue;
            }
            if ($f['tipo'] === null) {
                $meses[$f['mes']]['contabilidad'] += $f['cont'];
                continue;
            }
            $col = ($f['resta'] && isset($porTipo[$f['tipo'] . ':resta'])) ? $porTipo[$f['tipo'] . ':resta']
                : ($porTipo[$f['tipo']] ?? 'otros');
            $meses[$f['mes']][$col] += $f['doc'];
            $meses[$f['mes']]['documentos'] += $f['doc'];
        }

        $filas = [];
        $total = ['mes' => '', 'etiqueta' => 'TOTAL'] + $vacio;
        foreach ($meses as $mes => $v) {
            $fila = ['mes' => $mes, 'etiqueta' => self::MESES[(int) substr($mes, 5, 2)] . ' ' . substr($mes, 0, 4),
                     // Fechas del mes dentro del período, para abrir su detalle documento por documento.
                     'desde' => max($fechaInicio, $mes . '-01'),
                     'hasta' => min($fechaFin, (new \DateTimeImmutable($mes . '-01'))->format('Y-m-t'))];
            foreach ($v as $k => $monto) {
                $fila[$k] = round($monto, 2);
                $total[$k] += $monto;
            }
            $fila['diferencia'] = round($fila['documentos'] - $fila['contabilidad'], 2);
            $filas[] = $fila;
        }
        foreach ($vacio as $k => $_) {
            $total[$k] = round($total[$k], 2);
        }
        $total['diferencia'] = round($total['documentos'] - $total['contabilidad'], 2);

        return $base + [
            'sin_cuentas' => false,
            'cuentas' => array_map(static fn (array $c): array => ['codigo' => $c['codigo'] ?? '', 'nombre' => $c['nombre'] ?? ''], $r['cuentas']),
            'filas' => $filas,
            'total' => $total,
        ];
    }

    /**
     * Estado de Situación Financiera: comparaciones de SALDO (no de movimiento) entre un módulo y
     * su cuenta contable, al cierre de cada mes. clave => [título, etiqueta del lado del módulo].
     */
    private const COMPARAR_SALDOS = [
        'bancos'                => ['Bancos vs. Contabilidad', 'Según Ingresos/Egresos'],
        'caja'                  => ['Caja vs. Contabilidad', 'Según Ingresos/Egresos'],
        'tarjetas'              => ['Tarjetas por liquidar vs. Contabilidad', 'Según Ingresos/Conciliación'],
        'cxc'                   => ['Cuentas por Cobrar vs. Contabilidad', 'Según Cartera'],
        'inventario'            => ['Inventarios vs. Contabilidad', 'Según Kardex'],
        'anticipos_proveedores' => ['Anticipos a Proveedores vs. Contabilidad', 'Según Anticipos'],
        'activos_costo'         => ['Activos Fijos (costo) vs. Contabilidad', 'Según Activos Fijos'],
        'activos_depreciacion'  => ['Depreciación acumulada vs. Contabilidad', 'Según Activos Fijos'],
        'cxp'                   => ['Cuentas por Pagar vs. Contabilidad', 'Según Cartera'],
        'anticipos_clientes'    => ['Anticipos de Clientes vs. Contabilidad', 'Según Anticipos'],
    ];

    /**
     * Menú «Comparar» de Estados Financieros, sección Estado de Situación: saldo del módulo
     * contra el de sus cuentas contables al inicio del período y al cierre de cada mes, con lo
     * que se movió cada mes de cada lado. Es el mismo cruce de la columna «Cuadre» (resumen()),
     * mes a mes. Bancos, caja y tarjetas traen además una fila por forma de pago (las que
     * comparten cuenta contable, juntas). Solo lectura.
     */
    public function comparacionSaldos(int $idEmpresa, string $grupo, string $fechaInicio, string $fechaFin): array
    {
        $this->validarPeriodo($fechaInicio, $fechaFin);
        if (!isset(self::COMPARAR_SALDOS[$grupo])) {
            throw new \InvalidArgumentException('Comparación no reconocida.');
        }
        [$titulo, $etiqueta] = self::COMPARAR_SALDOS[$grupo];

        // Partes que se suman: una por módulo, o una por cuenta bancaria. Cada una sabe calcular
        // sus saldos (inicio = $fechaInicio, fin = la fecha que se le pida).
        $partes = [];
        if ($grupo === 'bancos') {
            $vistas = [];
            foreach ($this->bancos->getFormasBancarias($idEmpresa) as $forma) {
                $idForma = (int) $forma['id'];
                if (isset($vistas[$idForma])) {
                    continue;
                }
                $r = $this->bancos->getComprobacionContable($idEmpresa, $idForma, $fechaInicio, $fechaFin, false);
                if (!empty($r['sin_cuenta_contable'])) {
                    $partes[] = ['modulo' => 'banco', 'id_forma' => $idForma, 'nombre' => 'Banco: ' . $forma['nombre'], 'sin_cuentas' => true];
                    continue;
                }
                foreach ($r['formas'] as $f) {
                    $vistas[(int) $f['id']] = true;
                }
                $partes[] = [
                    'modulo' => 'banco', 'id_forma' => $idForma, 'sin_cuentas' => false,
                    'nombre' => 'Banco: ' . implode(', ', array_column($r['formas'], 'nombre')),
                    'cuentas' => $r['cuentas'], 'inicio' => $r['inicio'], 'fin' => $r['fin'],
                    'calc' => fn (string $hasta): array => $this->bancos->getComprobacionContable($idEmpresa, $idForma, $fechaInicio, $hasta, false),
                ];
            }
        } elseif (isset(self::POR_FORMA[$grupo])) {
            // Caja y tarjetas: una parte por forma (las que comparten cuenta, juntas), como en resumen().
            $formas = $this->formasDe($grupo, $idEmpresa);
            $vistas = [];
            foreach ($formas as $forma) {
                $idForma = (int) $forma['id'];
                if (isset($vistas[$idForma])) {
                    continue;
                }
                $grp = $this->grupoCaja($formas, $idForma);
                if (!$grp['cuentas']) {
                    $partes[] = ['modulo' => $grupo, 'id_forma' => $idForma, 'nombre' => self::POR_FORMA[$grupo] . $forma['nombre'], 'sin_cuentas' => true];
                    continue;
                }
                foreach ($grp['formas'] as $idF) {
                    $vistas[$idF] = true;
                }
                $partes[] = $this->parteMotor($this->definicionGrupo($grupo, $grp), $grupo, $idForma,
                    self::POR_FORMA[$grupo] . implode(', ', $grp['nombres']), $idEmpresa, $fechaInicio, $fechaFin);
            }
        } else {
            [$def, $nombre] = match (true) {
                isset(self::MODULOS[$grupo])   => [$this->definicion($grupo), self::MODULOS[$grupo][1]],
                isset(self::ANTICIPOS[$grupo]) => [$this->definicionAnticipos($idEmpresa, self::ANTICIPOS[$grupo][0]), self::ANTICIPOS[$grupo][1]],
                default                        => [$this->definicionActivos($idEmpresa, self::ACTIVOS[$grupo][0]), self::ACTIVOS[$grupo][1]],
            };
            $partes[] = $this->parteMotor($def, $grupo, null, $nombre, $idEmpresa, $fechaInicio, $fechaFin);
        }

        $base = [
            'grupo' => $grupo, 'titulo' => $titulo, 'etiqueta_libros' => $etiqueta,
            'fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin,
        ];
        $conCuentas = array_values(array_filter($partes, fn ($p) => empty($p['sin_cuentas'])));
        if (!$conCuentas) {
            return $base + ['sin_cuentas' => true, 'partes' => array_map(fn ($p) => array_diff_key($p, ['calc' => 1]), $partes)];
        }

        // Saldo al inicio (el mismo para todos los meses) y al cierre de cada mes. El último mes
        // ya lo trae el cálculo de todo el período: no se repite.
        $inicio = ['libros' => 0.0, 'contable' => 0.0];
        foreach ($conCuentas as $p) {
            $inicio['libros'] += $p['inicio']['libros'];
            $inicio['contable'] += $p['inicio']['contable'];
        }
        $filas = [];
        $prev = $inicio;
        $d = new \DateTimeImmutable(substr($fechaInicio, 0, 7) . '-01');
        $ultimoMes = substr($fechaFin, 0, 7);
        while ($d->format('Y-m') <= $ultimoMes) {
            $mes = $d->format('Y-m');
            $hastaMes = min($fechaFin, $d->format('Y-m-t'));
            $fila = [
                'mes' => $mes, 'etiqueta' => self::MESES[(int) $d->format('n')] . ' ' . $d->format('Y'),
                'desde' => max($fechaInicio, $mes . '-01'), 'hasta' => $hastaMes,
                'libros' => 0.0, 'contable' => 0.0, 'partes' => [],
            ];
            foreach ($conCuentas as $i => $p) {
                $fin = $hastaMes === $fechaFin ? $p['fin'] : ($p['calc']($hastaMes)['fin'] ?? ['libros' => 0, 'contable' => 0]);
                $fila['libros'] += (float) $fin['libros'];
                $fila['contable'] += (float) $fin['contable'];
                $dif = round((float) $fin['libros'] - (float) $fin['contable'], 2);
                if (abs($dif) >= 0.005) {
                    $fila['partes'][] = ['i' => $i, 'diferencia' => $dif];
                }
            }
            $fila['libros'] = round($fila['libros'], 2);
            $fila['contable'] = round($fila['contable'], 2);
            $fila['mov_libros'] = round($fila['libros'] - $prev['libros'], 2);
            $fila['mov_contable'] = round($fila['contable'] - $prev['contable'], 2);
            $fila['diferencia'] = round($fila['libros'] - $fila['contable'], 2);
            $filas[] = $fila;
            $prev = $fila;
            $d = $d->modify('+1 month');
        }

        $inicio = ['libros' => round($inicio['libros'], 2), 'contable' => round($inicio['contable'], 2)];
        $inicio['diferencia'] = round($inicio['libros'] - $inicio['contable'], 2);
        return $base + [
            'sin_cuentas' => false,
            'inicio' => $inicio,
            'filas' => $filas,
            // Por cuenta bancaria (o el módulo): saldos al inicio y al fin del período.
            'partes' => array_map(fn ($p) => array_diff_key($p, ['calc' => 1]), $conCuentas),
            'sin_cuenta' => array_values(array_map(fn ($p) => $p['nombre'], array_filter($partes, fn ($p) => !empty($p['sin_cuentas'])))),
        ];
    }

    /** Parte de comparacionSaldos() calculada con el motor común (todo menos bancos). */
    private function parteMotor(array $def, string $modulo, ?int $idForma, string $nombre, int $idEmpresa, string $fechaInicio, string $fechaFin): array
    {
        $r = $this->comprobacion->resumir($def, $idEmpresa, $fechaInicio, $fechaFin);
        $parte = ['modulo' => $modulo, 'id_forma' => $idForma, 'nombre' => $nombre] + $r;
        if (empty($r['sin_cuentas'])) {
            $parte['calc'] = fn (string $hasta): array => $this->comprobacion->resumir($def, $idEmpresa, $fechaInicio, $hasta);
        }
        return $parte;
    }

    /** Filas por forma de pago no bancaria: módulo => prefijo del nombre. */
    private const POR_FORMA = [
        'caja'     => 'Caja: ',
        'tarjetas' => 'Tarjetas por liquidar: ',
    ];

    /** Activos fijos: clave => [¿depreciación acumulada? (si no, costo), nombre]. */
    private const ACTIVOS = [
        'activos_costo'        => [false, 'Activos Fijos: costo'],
        'activos_depreciacion' => [true, 'Activos Fijos: depreciación acumulada'],
    ];

    private function formasDe(string $modulo, int $idEmpresa): array
    {
        return $modulo === 'tarjetas'
            ? $this->formas->getFormasTarjetaConCuentas($idEmpresa)
            : $this->formas->getFormasCajaConCuentas($idEmpresa);
    }

    private function definicionGrupo(string $modulo, array $grupo): array
    {
        return $modulo === 'tarjetas'
            ? $this->formas->definicionComprobacionTarjetas($grupo['cuentas'], $grupo['cobro'], $grupo['pago'], $grupo['formas'])
            : $this->formas->definicionComprobacionCaja($grupo['cuentas'], $grupo['cobro'], $grupo['pago'], $grupo['formas']);
    }

    private function definicionActivos(int $idEmpresa, bool $depreciacion): array
    {
        $repo = new ActivoFijoRepository();
        return $depreciacion
            ? $repo->definicionComprobacionDepreciacion($idEmpresa)
            : $repo->definicionComprobacionCosto($idEmpresa);
    }

    /** Anticipos: clave => [¿de proveedores?, nombre]. */
    private const ANTICIPOS = [
        'anticipos_clientes'    => [false, 'Anticipos de Clientes'],
        'anticipos_proveedores' => [true, 'Anticipos a Proveedores'],
    ];

    private function definicionAnticipos(int $idEmpresa, bool $proveedor): array
    {
        return $this->formas->definicionComprobacionAnticipos(
            $proveedor,
            $this->formas->getCuentasAnticipos($idEmpresa, $proveedor)
        );
    }

    /**
     * Grupo de caja de una forma, con el mismo criterio que Control Bancario: las cuentas
     * efectivas (cobro y pago) de la forma, y de cada forma de caja el flujo que va a ellas.
     */
    private function grupoCaja(array $formasCaja, int $idForma): array
    {
        $base = null;
        foreach ($formasCaja as $f) {
            if ((int) $f['id'] === $idForma) {
                $base = $f;
                break;
            }
        }
        if ($base === null) {
            throw new \InvalidArgumentException('La forma de pago indicada no corresponde a esta fila del cuadre.');
        }
        $cuentas = array_values(array_unique(array_filter([(int) $base['id_cuenta_cobro'], (int) $base['id_cuenta_pago']])));
        $grupo = ['cuentas' => $cuentas, 'cobro' => [], 'pago' => [], 'formas' => [], 'nombres' => []];
        foreach ($formasCaja as $f) {
            $usaCobro = in_array((int) $f['id_cuenta_cobro'], $cuentas, true);
            $usaPago = in_array((int) $f['id_cuenta_pago'], $cuentas, true);
            if (!$usaCobro && !$usaPago) {
                continue;
            }
            if ($usaCobro) {
                $grupo['cobro'][] = (int) $f['id'];
            }
            if ($usaPago) {
                $grupo['pago'][] = (int) $f['id'];
            }
            $grupo['formas'][] = (int) $f['id'];
            $grupo['nombres'][] = $f['nombre'];
        }
        return $grupo;
    }

    /** Detalle documento por documento de una fila del resumen (formato de la pantalla común). */
    public function detalle(int $idEmpresa, string $modulo, int $idForma, string $fechaInicio, string $fechaFin): array
    {
        $this->validarPeriodo($fechaInicio, $fechaFin);
        if (isset(self::POR_FORMA[$modulo])) {
            $grupo = $this->grupoCaja($this->formasDe($modulo, $idEmpresa), $idForma);
            return $this->comprobacion->comprobar($this->definicionGrupo($modulo, $grupo), $idEmpresa, $fechaInicio, $fechaFin);
        }
        if (isset(self::RESULTADOS[$modulo])) {
            return $this->comprobacion->comprobar($this->definicionResultados($modulo), $idEmpresa, $fechaInicio, $fechaFin);
        }
        if (isset(self::ACTIVOS[$modulo])) {
            return $this->comprobacion->comprobar($this->definicionActivos($idEmpresa, self::ACTIVOS[$modulo][0]), $idEmpresa, $fechaInicio, $fechaFin);
        }
        if (isset(self::ANTICIPOS[$modulo])) {
            $def = $this->definicionAnticipos($idEmpresa, self::ANTICIPOS[$modulo][0]);
            $def['conceptos_texto'] = 'las opciones y formas de pago de anticipo';
            return $this->comprobacion->comprobar($def, $idEmpresa, $fechaInicio, $fechaFin);
        }
        if ($modulo !== 'banco') {
            return $this->comprobacion->comprobar($this->definicion($modulo), $idEmpresa, $fechaInicio, $fechaFin);
        }

        $r = $this->bancos->getComprobacionContable($idEmpresa, $idForma, $fechaInicio, $fechaFin);
        if (!empty($r['sin_cuenta_contable'])) {
            return ['sin_cuentas' => true, 'conceptos' => 'la forma de pago ' . $r['forma']];
        }
        $r['sin_cuentas'] = false;
        $r['signo'] = 1; // cuenta de banco: deudora
        $r['cuentas'] = $this->comprobacion->saldosPorCuentas(
            array_column($r['cuentas'], 'id'), 1, $idEmpresa, $fechaInicio, $fechaFin
        );
        return $r;
    }
}
