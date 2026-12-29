<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;

class SincronizadorAsientosService
{
    private array $warnings = [];
    /** Notas informativas (no son errores): explican comportamientos intencionales. */
    private array $info = [];

    /** Asientos que el último aviso de integridad señala para corregir (ver asientosPorCorregir()). */
    private array $porCorregir = [];

    /** @var list<int> Empresas sin saldos iniciales según el último aviso (ver empresasSinApertura()). */
    private array $sinApertura = [];

    /** Cuántos asientos por corregir se listan de cada tipo; el texto del aviso cita solo EJEMPLOS_AVISO. */
    private const MAX_POR_CORREGIR = 50;
    private const EJEMPLOS_AVISO = 5;
    private int $generados = 0;
    /**
     * Resumen corto de documentos con problema, agrupado por módulo: ['Facturas de Venta' => 20, ...].
     * Es lo que se muestra por defecto al usuario (ej. "Hay 20 asiento(s) por generar en Facturas de
     * Venta"); el detalle motivo-por-motivo (qué cuenta falta, qué documentos) se guarda aparte en
     * $detalle, que ya no se muestra al usuario: queda para soporte y para el log del servidor.
     */
    private array $resumenPorModulo = [];
    /** Detalle motivo-por-motivo (mismo contenido que antes iba directo a $warnings). */
    private array $detalle = [];
    /**
     * Lo que el usuario tiene que HACER, sin cifras: una línea por sección de Configuración
     * Contable (ej. "Falta configurar la Cuenta por Pagar en algunos proveedores"), sin repetir
     * aunque 70 documentos fallen por la misma causa. Es el mensaje principal del aviso; el
     * conteo por módulo y el detalle por documento ya no se muestran (solo log). Ver
     * registrarAccion().
     */
    private array $acciones = [];
    /**
     * Formas de cobro/pago sin cuenta que usan los documentos que fallaron, por flujo
     * ('cobro' | 'pago') => [nombre => inactiva]. Para que el aviso diga CUÁLES son (y cuáles están
     * inactivas) en vez del genérico «algunas formas…». Ver accionFormaSinCuenta().
     */
    private array $formasSinCuenta = ['cobro' => [], 'pago' => []];
    /** Igual que $formasSinCuenta para los conceptos de Ingresos y Egresos: flujo => [nombre => inactivo]. */
    private array $conceptosSinCuenta = ['ingreso' => [], 'egreso' => []];
    /** Línea de detalle del lote que se está registrando (ver registrarAccion/adjuntarDetalle). */
    private ?string $detalleActual = null;
    /**
     * Documentos sin asiento que NO se deben generar: sin valor que contabilizar, o que cobran/pagan
     * documentos de un módulo apagado en «Módulos que contabilizan». Se restan del total de
     * pendientes (getPendientes()) para que el aviso cuente solo lo que en realidad falta generar.
     */
    private int $noGenerables = 0;
    /**
     * Cuentas que el usuario puede asignar AHÍ MISMO desde el aviso (asientos_pendientes.js):
     * una fila por proveedor + concepto que le falta («Subtotal factura de compras», …), con cuántos
     * documentos detiene y si el proveedor ya tiene cuentas propias. Ver registrarAsignables().
     */
    private array $asignables = [];
    /** Conceptos de cada tipo de asiento por nombre (minúsculas) — caché de registrarAsignables(). */
    private array $conceptosPorTipo = [];
    /** Filas que se envían por concepto en un paso; el resto solo se cuenta. Ver agregarAsignable(). */
    private const MAX_ASIGNABLES_POR_CONCEPTO = 100;
    /** Ítems comprados que se envían por proveedor (los más repetidos); del resto solo se dice cuántos. */
    private const MAX_ITEMS_POR_FILA = 10;
    /** Filas en la lista por clave de concepto (para el tope). */
    private array $filasPorConcepto = [];
    /** Lo omitido por el tope: clave de concepto => [filas, documentos, vistas (claves ya contadas)]. */
    private array $asignablesOmitidos = [];

    /**
     * Módulos cuyos conceptos faltantes se ofrecen para asignar desde el aviso: clave del trabajo =>
     *  - tipo / seccion: tipo de asiento y pestaña del aviso.
     *  - entidad: [tipo de tercero, tabla del documento, columna del tercero] (cascada "la entidad manda").
     *  - detalle: [tabla de detalle, columna de cabecera] de las líneas del documento.
     *  - items:   true en compras: la cuenta por línea se configura por NOMBRE del ítem ('item_compra').
     *  - dimensiones: dimensiones por línea (vía el producto) que se ofrecen si la empresa ya las usa
     *    en sus reglas (ver contarReglasPorDimension()). Compras no usa 'producto' sino el ítem.
     * Las formas de cobro/pago y los conceptos de Ingresos/Egresos se ofrecen en cualquier módulo
     * (ver registrarAsignablesFormas()).
     */
    private const ASIGNABLES = [
        'compras'              => ['tipo' => 'adquisiciones_compras', 'seccion' => 'Adquisiciones de Compras', 'entidad' => ['proveedor', 'compras_cabecera', 'id_proveedor'],       'detalle' => ['compras_detalle', 'id_compra'],               'items' => true, 'dimensiones' => ['categoria', 'marca']],
        'liquidaciones_compra' => ['tipo' => 'adquisiciones_compras', 'seccion' => 'Adquisiciones de Compras', 'entidad' => ['proveedor', 'liquidaciones_cabecera', 'id_proveedor'], 'detalle' => ['liquidaciones_detalle', 'id_cabecera'],       'items' => true, 'dimensiones' => ['categoria', 'marca']],
        'facturas_venta'       => ['tipo' => 'ventas_factura',        'seccion' => 'Ventas con Factura',       'entidad' => ['cliente', 'ventas_cabecera', 'id_cliente'],              'detalle' => ['ventas_detalle', 'id_venta'],                 'dimensiones' => ['producto', 'categoria', 'marca']],
        'notas_credito'        => ['tipo' => 'ventas_factura',        'seccion' => 'Ventas con Factura',       'entidad' => ['cliente', 'notas_credito_cabecera', 'id_cliente'],       'detalle' => ['notas_credito_detalle', 'id_nota_credito'],   'dimensiones' => ['producto', 'categoria', 'marca']],
        'recibos_venta'        => ['tipo' => 'recibos_venta',         'seccion' => 'Recibos de Venta',         'entidad' => ['cliente', 'recibos_venta_cabecera', 'id_cliente'],       'detalle' => ['recibos_venta_detalle', 'id_recibo'],         'dimensiones' => ['producto', 'categoria', 'marca']],
    ];
    /** Reglas con cuenta por dimensión de cada tipo de asiento (caché por paso). Ver usoDimensiones(). */
    private array $usoDimensiones = [];

    /**
     * Sección de Configuración Contable de la que sale el asiento de cada módulo (clave del
     * trabajo => tipo de asiento del selector de esa pantalla + nombre visible). 'entidad' marca
     * los módulos donde un cliente/proveedor puede tener cuentas propias que mandan sobre la
     * General (cascada "la entidad manda"): [tipo_referencia, tabla del documento, columna].
     * Liquidaciones de Compra no la lleva: su asiento no aplica reglas por proveedor.
     */
    /**
     * Módulos que el sistema anterior contabilizaba (entidad de migracion_mysql_map => prefijo del
     * codigo_unico de su asiento en encabezado_diario; ver MigracionMysqlService::docDeDiario()).
     * Solo estos migrados se generan aquí cuando el histórico no trae su asiento.
     */
    /**
     * Segundos de generación por llamada de ejecutarPaso() en un módulo con muchos documentos.
     * Al cumplirse, la llamada vuelve con lo hecho y la UI pide el resto (muy por debajo del
     * set_time_limit(120) del endpoint y del tope de 180 s del navegador).
     */
    private const LOTE_SEGUNDOS = 15.0;

    /** Desde cuántos ms el conteo de pendientes se registra en el log con su detalle por módulo. */
    private const CONTEO_LENTO_MS = 3000;

    private const PREFIJO_DIARIO_MIGRACION = [
        'facturas'           => 'FAC',
        'recibos'            => 'REC',
        'notas_credito'      => 'NCV',
        'compras'            => 'COM',
        'ingresos'           => 'ING',
        'egresos'            => 'EGR',
        'retenciones_venta'  => 'RET',
        'retenciones_compra' => 'RET',
    ];

    private const AREAS = [
        'facturas_venta'        => ['tipo' => 'ventas_factura',            'nombre' => 'Ventas con Factura',          'entidad' => ['cliente', 'ventas_cabecera', 'id_cliente']],
        'recibos_venta'         => ['tipo' => 'recibos_venta',             'nombre' => 'Recibos de Venta',            'entidad' => ['cliente', 'recibos_venta_cabecera', 'id_cliente']],
        'notas_credito'         => ['tipo' => 'ventas_factura',            'nombre' => 'Ventas con Factura',          'entidad' => ['cliente', 'notas_credito_cabecera', 'id_cliente']],
        'notas_debito'          => ['tipo' => 'ventas_factura',            'nombre' => 'Ventas con Factura'],
        'compras'               => ['tipo' => 'adquisiciones_compras',     'nombre' => 'Adquisiciones de Compras',    'entidad' => ['proveedor', 'compras_cabecera', 'id_proveedor']],
        'liquidaciones_compra'  => ['tipo' => 'adquisiciones_compras',     'nombre' => 'Adquisiciones de Compras'],
        'importaciones'         => ['tipo' => 'adquisiciones_importacion', 'nombre' => 'Importaciones'],
        'factura_reembolso'     => ['tipo' => 'factura_reembolso',         'nombre' => 'Factura de Reembolso'],
        'retenciones_venta'     => ['tipo' => 'retenciones_venta',         'nombre' => 'Retenciones en Venta'],
        'retenciones_compra'    => ['tipo' => 'retenciones_compra',        'nombre' => 'Retenciones en Compra'],
        'ingresos'              => ['tipo' => 'ingresos_egresos',          'nombre' => 'Ingresos y Egresos'],
        'egresos'               => ['tipo' => 'ingresos_egresos',          'nombre' => 'Ingresos y Egresos'],
        'consignaciones'        => ['tipo' => 'consignacion_venta',        'nombre' => 'Consignaciones en Ventas'],
        'retornos_cv'           => ['tipo' => 'consignacion_venta',        'nombre' => 'Consignaciones en Ventas'],
        'cambios_producto_cv'   => ['tipo' => 'consignacion_venta',        'nombre' => 'Consignaciones en Ventas'],
        'facturacion_cv'        => ['tipo' => 'consignacion_venta',        'nombre' => 'Consignaciones en Ventas'],
        'roles_pago'            => ['tipo' => 'nomina',                    'nombre' => 'Nómina'],
        'conciliacion_tarjetas' => ['tipo' => 'cobros_pagos',              'nombre' => 'Cobros y Pagos (formas de cobro con tarjeta)', 'seccion' => 'cobros'],
        'traspasos'             => ['tipo' => 'cobros_pagos',              'nombre' => 'Cobros y Pagos'],
        'cobros_cheques'        => ['tipo' => 'cobros_pagos',              'nombre' => 'Cobros y Pagos'],
        'activos_fijos_alta'    => ['tipo' => 'activos_fijos_alta',        'nombre' => 'Activos Fijos - Alta'],
        'produccion'            => ['tipo' => 'produccion',                'nombre' => 'Producción'],
    ];

    /**
     * Fecha del documento que decide si cae en un período contable cerrado, por clave del trabajo
     * (alias `_d` = tablaVerif). Es la misma fecha con la que su service arma el asiento. Un
     * trabajo sin entrada aquí (Producción: la fecha sale de sus movimientos) no se filtra.
     */
    private const FECHA_DOCUMENTO = [
        'facturas_venta'        => '_d.fecha_emision',
        'recibos_venta'         => '_d.fecha_emision',
        'liquidaciones_compra'  => '_d.fecha_emision',
        'compras'               => '_d.fecha_emision',
        'notas_credito'         => '_d.fecha_emision',
        'retenciones_venta'     => '_d.fecha_emision',
        'retenciones_compra'    => '_d.fecha_emision',
        'ingresos'              => '_d.fecha_emision',
        'egresos'               => '_d.fecha_emision',
        'consignaciones'        => '_d.fecha_emision',
        'retornos_cv'           => '_d.fecha_retorno',
        'cambios_producto_cv'   => '_d.fecha_cambio',
        'ajustes_inventario'    => 'CAST(_d.fecha_movimiento AS DATE)',
        'facturacion_cv'        => '_d.fecha_emision',
        // Igual que RolAsientoService: fecha de pago o, sin ella, el último día del mes del rol.
        'roles_pago'            => "COALESCE(_d.fecha_pago, CAST(make_date(_d.periodo_anio, _d.periodo_mes, 1) + INTERVAL '1 month - 1 day' AS DATE))",
        'importaciones'         => '_d.fecha_nacionalizacion',
        'conciliacion_tarjetas' => '_d.fecha_conciliacion',
        'notas_debito'          => '_d.fecha_emision',
        'factura_reembolso'     => '_d.fecha_emision',
        'traspasos'             => '_d.fecha_emision',
        'cobros_cheques'        => '_d.fecha_banco',
        'activos_fijos_alta'    => '_d.fecha_adquisicion',
    ];

    /** Condición «la fecha del documento cae en un período cerrado de su empresa» (alias `_d`). */
    private static function sqlEnPeriodoCerrado(string $exprFecha): string
    {
        return \App\repositories\modulos\PeriodosContablesRepository::sqlEnPeriodoCerrado($exprFecha, '_d.id_empresa');
    }

    /**
     * Envuelve el SQL de detección de un trabajo para dejar fuera los documentos con fecha en un
     * período cerrado. Todos los SQL devuelven la columna `id` de su tablaVerif. La tabla y la
     * expresión son literales del código, no entrada de usuario.
     */
    private function excluirPeriodosCerrados(array $t): string
    {
        $expr  = self::FECHA_DOCUMENTO[$t['clave'] ?? ''] ?? null;
        $tabla = $t['tablaVerif'] ?? null;
        if ($expr === null || $tabla === null) {
            return $t['sql'];
        }
        return "SELECT _pc.id FROM ({$t['sql']}) AS _pc
                 WHERE NOT EXISTS (SELECT 1 FROM {$tabla} _d
                                    WHERE _d.id = _pc.id AND " . self::sqlEnPeriodoCerrado($expr) . ")";
    }

    /**
     * Aviso informativo: cuántos documentos sin asiento quedaron fuera por estar en un período
     * cerrado, para que cerrar un mes sin haber generado antes sus asientos no pase inadvertido.
     * Solo en la sincronización manual (una consulta más por módulo); el conteo y la generación
     * automática no lo calculan.
     */
    private function informarPeriodosCerrados(\PDO $db, array $trabajos): void
    {
        $porModulo = $this->conteoEnPeriodosCerrados($db, $trabajos);
        if (!$porModulo) {
            return;
        }
        $this->info[] = "Hay " . array_sum($porModulo) . " documento(s) sin asiento con fecha en períodos contables cerrados ("
            . self::listaPorModulo($porModulo) . "). No se generan ni se cuentan como pendientes; "
            . "si deben contabilizarse, reabra el período en Períodos Contables.";
    }

    /**
     * Documentos sin asiento con fecha en un período cerrado, por módulo (nombre => cantidad).
     * Con $desde/$hasta, solo los de ese rango de fechas.
     *
     * @return array<string,int>
     */
    private function conteoEnPeriodosCerrados(\PDO $db, array $trabajos, ?string $desde = null, ?string $hasta = null): array
    {
        $porModulo = [];
        foreach ($trabajos as $t) {
            $expr  = self::FECHA_DOCUMENTO[$t['clave'] ?? ''] ?? null;
            $tabla = $t['tablaVerif'] ?? null;
            if ($expr === null || $tabla === null || !isset($t['sqlBase'])) {
                continue;
            }
            $rango  = $desde !== null ? " AND CAST({$expr} AS DATE) BETWEEN CAST(? AS DATE) AND CAST(? AS DATE)" : '';
            $params = $desde !== null ? array_merge(array_values($t['params']), [$desde, $hasta]) : $t['params'];
            // Dentro de una transacción, un módulo al que le falta una columna abortaría la
            // transacción entera (25P02) y los demás conteos saldrían en cero: SAVEPOINT por módulo.
            $enTx = $db->inTransaction();
            try {
                if ($enTx) { $db->exec('SAVEPOINT conteo_periodo_cerrado'); }
                $st = $db->prepare("SELECT COUNT(*) FROM ({$t['sqlBase']}) AS _pc
                                     WHERE EXISTS (SELECT 1 FROM {$tabla} _d
                                                    WHERE _d.id = _pc.id{$rango} AND " . self::sqlEnPeriodoCerrado($expr) . ")");
                $st->execute($params);
                $n = (int) $st->fetchColumn();
                if ($enTx) { $db->exec('RELEASE SAVEPOINT conteo_periodo_cerrado'); }
            } catch (\Throwable $e) {
                if ($enTx) { $db->exec('ROLLBACK TO SAVEPOINT conteo_periodo_cerrado'); }
                continue; // tabla o columna inexistente: ya se omite en el trabajo
            }
            if ($n > 0) {
                $porModulo[$t['nombre']] = ($porModulo[$t['nombre']] ?? 0) + $n;
            }
        }
        return $porModulo;
    }

    /** «Facturas de Venta 40, Compras 5» */
    private static function listaPorModulo(array $porModulo): string
    {
        return implode(', ', array_map(fn ($nom, $n) => "{$nom} {$n}", array_keys($porModulo), $porModulo));
    }

    /**
     * Aviso para los reportes contables (Estados Financieros, Balance de Comprobación): el rango
     * pedido incluye documentos sin asiento de períodos cerrados, que esos reportes no reflejan.
     * Como ya no cuentan como pendientes, sin este aviso el reporte de un período cerrado saldría
     * incompleto en silencio. Solo mira el rango del reporte: lo anterior que se decidió no
     * contabilizar (p. ej. 2022 en una empresa migrada) no se repite en cada balance posterior.
     * Nunca rompe el reporte: ante cualquier error devuelve null.
     *
     * @param array<int,?string> $empresas id_empresa => etiqueta del establecimiento (null = una sola empresa)
     */
    public function avisoPeriodosCerrados(array $empresas, string $desde, string $hasta): ?string
    {
        try {
            $db = Database::getConnection();
            $periodos = new \App\repositories\modulos\PeriodosContablesRepository();
            $excMig = $this->construirExclusionMigracion($db);
            $total = 0;
            $partes = [];
            $borradores = $this->avisoBorradores($empresas, $desde, $hasta);
            foreach ($empresas as $idEmpresa => $etiqueta) {
                // Lo barato primero: sin un período cerrado que toque el rango no hay nada que contar.
                if (!$periodos->hayCerradoEnRango((int) $idEmpresa, $desde, $hasta)) {
                    continue;
                }
                $porModulo = $this->conteoEnPeriodosCerrados($db, $this->construirTrabajos((int) $idEmpresa, $excMig), $desde, $hasta);
                if (!$porModulo) {
                    continue;
                }
                $total += array_sum($porModulo);
                $partes[] = ($etiqueta !== null ? $etiqueta . ': ' : '') . self::listaPorModulo($porModulo);
            }
            $cerrados = $total === 0 ? null
                : "Este reporte no incluye {$total} documento(s) sin asiento contable de períodos cerrados dentro de las fechas elegidas ("
                  . implode('; ', $partes) . "). Si deben reflejarse, reabra el período en Períodos Contables y genere sus asientos.";
            // Una línea por problema (la vista respeta los saltos de línea): primero lo que falta
            // contabilizar, luego lo que suma mal, al final lo que el reporte no puede ver.
            $avisos = array_values(array_filter(array_merge(
                $this->avisoIntegridad($db, $empresas, $desde, $hasta, $excMig),
                [$cerrados, $borradores]
            )));
            return $avisos ? implode("\n", $avisos) : null;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            return null;
        }
    }

    /**
     * Asientos que no suman (borrador) o que están descuadrados según el último aviso pedido, para
     * abrirlos y corregirlos desde el reporte. Solo los que el modal de Asientos Contables puede abrir.
     *
     * @return list<array{id:int, numero:string, detalle:string, id_empresa:int}>
     */
    public function asientosPorCorregir(): array
    {
        return $this->porCorregir;
    }

    /**
     * Empresas a las que les falta el asiento de apertura en la fecha inicial del último aviso pedido,
     * para ofrecer la solución desde el reporte.
     *
     * @return list<int>
     */
    public function empresasSinApertura(): array
    {
        return $this->sinApertura;
    }

    /** Anota los asientos que se pueden abrir y devuelve los ejemplos que cita el texto. */
    private function anotarPorCorregir(int $idEmpresa, array $muestra, callable $detalle): array
    {
        foreach ($muestra as $a) {
            if ($a['abrible']) {
                $this->porCorregir[] = ['id' => $a['id'], 'numero' => $a['numero'], 'detalle' => $detalle($a), 'id_empresa' => $idEmpresa];
            }
        }
        return array_slice($muestra, 0, self::EJEMPLOS_AVISO);
    }

    /**
     * Controles de integridad del rango del reporte (ver IntegridadBalanceRepository), con los
     * mismos filtros con que Estados Financieros y Balance de Comprobación suman. Cada problema es
     * una línea del aviso: qué es, cuántos, hasta cinco ejemplos y cómo se corrige. Más los
     * documentos del rango que siguen sin asiento en períodos abiertos (el reporte no los refleja).
     *
     * @param array<int,?string> $empresas id_empresa => etiqueta del establecimiento (null = una sola empresa)
     * @return list<string>
     */
    private function avisoIntegridad(\PDO $db, array $empresas, string $desde, string $hasta, ?callable $excMig = null): array
    {
        $repo = new \App\repositories\modulos\IntegridadBalanceRepository();
        $monto = fn (float $v): string => number_format($v, 2, '.', ',');
        $fecha = fn (string $f): string => date('d-m-Y', strtotime($f));
        $acum = ['pend' => [], 'desc' => [], 'doc' => [], 'dup' => [], 'nosum' => [], 'apertura' => []];
        $this->porCorregir = [];
        $this->sinApertura = [];
        $tot  = ['pend' => 0, 'desc' => 0, 'doc' => 0, 'dup' => 0, 'nosum' => 0];
        foreach ($empresas as $idEmpresa => $etiqueta) {
            $idEmpresa = (int) $idEmpresa;
            $pre = $etiqueta !== null ? $etiqueta . ': ' : '';

            if ($excMig !== null) {
                $porModulo = $this->conteoPendientesEnRango($db, $this->construirTrabajos($idEmpresa, $excMig), $desde, $hasta);
                if ($porModulo) {
                    $tot['pend'] += array_sum($porModulo);
                    $acum['pend'][] = $pre . self::listaPorModulo($porModulo);
                }
            }

            $r = $repo->descuadrados($idEmpresa, $desde, $hasta, self::MAX_POR_CORREGIR);
            if ($r['total'] > 0) {
                $r['muestra'] = $this->anotarPorCorregir($idEmpresa, $r['muestra'], fn ($a) => 'descuadrado');
                $tot['desc'] += $r['total'];
                $acum['desc'][] = $pre . implode(', ', array_map(fn ($a) => "{$a['numero']} (Debe {$monto($a['debe'])} / Haber {$monto($a['haber'])})", $r['muestra']))
                    . self::yMas($r['total'], count($r['muestra']));
            }

            $r = $repo->deDocumentosQueNoValen($idEmpresa, $desde, $hasta);
            if ($r['total'] > 0) {
                $tot['doc'] += $r['total'];
                $acum['doc'][] = $pre . implode(', ', array_map(fn ($a) => "{$a['numero']} ({$a['documento']} {$a['motivo']})", $r['muestra']))
                    . self::yMas($r['total'], count($r['muestra']));
            }

            $r = $repo->documentosConVariosAsientos($idEmpresa, $desde, $hasta);
            if ($r['total'] > 0) {
                $tot['dup'] += $r['total'];
                $acum['dup'][] = $pre . implode(', ', array_map(fn ($a) => "{$a['documento']}: asientos {$a['asientos']}", $r['muestra']))
                    . self::yMas($r['total'], count($r['muestra']));
            }

            $r = $repo->noSumados($idEmpresa, $desde, $hasta, self::MAX_POR_CORREGIR);
            if ($r['total'] > 0) {
                $r['muestra'] = $this->anotarPorCorregir($idEmpresa, $r['muestra'], fn ($a) => $a['estado']);
                $tot['nosum'] += $r['total'];
                $acum['nosum'][] = $pre . implode(', ', array_map(fn ($a) => "{$a['numero']} ({$a['estado']})", $r['muestra']))
                    . self::yMas($r['total'], count($r['muestra']));
            }

            $primero = $repo->faltaApertura($idEmpresa, $desde);
            if ($primero !== null) {
                $this->sinApertura[] = $idEmpresa;
                $acum['apertura'][] = $pre . 'desde el ' . $fecha($primero);
            }
        }

        $out = [];
        if ($tot['pend'] > 0) {
            $out[] = "Faltan asientos: {$tot['pend']} documento(s) con fecha dentro del rango siguen sin asiento contable ("
                . implode('; ', $acum['pend']) . "), así que este reporte no los refleja. Pulse «Generar ahora» en el aviso de asientos pendientes; "
                . 'si alguno no se genera, el aviso dice qué cuenta falta.';
        }
        if ($tot['desc'] > 0) {
            $out[] = "Partida doble: {$tot['desc']} asiento(s) del rango tienen un Debe distinto de su Haber (" . implode('; ', $acum['desc'])
                . '). Descuadran este reporte: corríjalos a mano en Asientos Contables o desde la pestaña Asiento contable del documento.';
        }
        if ($tot['doc'] > 0) {
            $out[] = "Asientos de documentos que no valen: {$tot['doc']} asiento(s) suman en este reporte aunque su documento está anulado, eliminado o es de pruebas ("
                . implode('; ', $acum['doc']) . '). Anúlelos en Asientos Contables o desde Auditoría Contable.';
        }
        if ($tot['dup'] > 0) {
            $out[] = "Asientos repetidos: {$tot['dup']} documento(s) tienen más de un asiento contabilizado y su valor se cuenta más de una vez ("
                . implode('; ', $acum['dup']) . '). Deje uno solo: anule los demás en Asientos Contables o use «Regenerar» en Auditoría Contable.';
        }
        if ($tot['nosum'] > 0) {
            $out[] = "Asientos que no se suman: {$tot['nosum']} asiento(s) del rango no están contabilizados o no tienen ambiente, y este reporte no los incluye ("
                . implode('; ', $acum['nosum']) . '). Contabilícelos o anúlelos en Asientos Contables.';
        }
        if ($acum['apertura']) {
            $out[] = 'Saldos iniciales: este reporte no incluye los saldos que vienen de antes del ' . $fecha($desde)
                . ' (hay movimientos ' . implode('; ', $acum['apertura']) . '), porque falta el asiento de apertura de esa fecha. '
                . 'El Estado de Situación Financiera y los saldos del Balance de Comprobación salen incompletos. '
                . (str_ends_with($desde, '-01-01')
                    ? 'Se corrige con el Cierre del Ejercicio del año anterior, que registra esos saldos.'
                    : 'Consulte el reporte desde el 01-01 de ese año.');
        }
        return $out;
    }

    /**
     * Facturas de venta sin asiento del rango que el motor NO puede contabilizar porque no tienen
     * valor (p. ej. descuento del 100 % sin cuenta de Descuento configurada): el SQL de detección
     * solo descarta las que están en cero sin descuento, propina ni costo, así que estas seguían
     * contándose como «Faltan asientos» en el reporte mientras el aviso de pendientes decía que
     * no requieren configuración. Se le pregunta al mismo builder en vista previa (no guarda nada)
     * solo por las candidatas en cero —pocas—, para que los dos avisos digan lo mismo.
     * Sin rango ($desde/$hasta null) mira todas: lo usa el conteo del aviso de pendientes.
     * Corre dentro de una transacción propia que siempre se revierte si quien llama no tiene una.
     */
    private function facturasEnCeroSinValor(\PDO $db, array $t, ?string $desde = null, ?string $hasta = null): int
    {
        $idEmpresa = (int) (array_values($t['params'])[0] ?? 0);
        if ($idEmpresa <= 0) {
            return 0;
        }
        $propia = !$db->inTransaction();
        if ($propia) { $db->beginTransaction(); }
        $enTx = true;
        $conRango = $desde !== null && $hasta !== null;
        try {
            if ($enTx) { $db->exec('SAVEPOINT facturas_en_cero'); }
            $st = $db->prepare("SELECT v.id, v.id_cliente
                                  FROM ({$t['sql']}) AS _pr
                                  JOIN ventas_cabecera v ON v.id = _pr.id
                                 WHERE v.id_asiento_contable IS NULL
                                   AND COALESCE(v.importe_total, 0) <= 0
                                   AND COALESCE(v.total_sin_impuestos, 0) <= 0
                                   " . ($conRango ? "AND CAST(v.fecha_emision AS DATE) BETWEEN CAST(? AS DATE) AND CAST(? AS DATE)" : '') . "
                                 LIMIT 200");
            $st->execute(array_merge(array_values($t['params']), $conRango ? [$desde, $hasta] : []));
            $candidatas = $st->fetchAll(\PDO::FETCH_ASSOC);
            if ($enTx) { $db->exec('RELEASE SAVEPOINT facturas_en_cero'); }
        } catch (\Throwable $e) {
            if ($enTx) { $db->exec('ROLLBACK TO SAVEPOINT facturas_en_cero'); }
            if ($propia && $db->inTransaction()) { $db->rollBack(); }
            return 0;
        }

        $sinValor = 0;
        $builder  = new \App\Services\modulos\AsientoBuilderService();
        foreach ($candidatas as $c) {
            if ($enTx) { $db->exec('SAVEPOINT factura_en_cero_previa'); }
            try {
                $builder->generarAsientoSugerido($idEmpresa, 'ventas_factura', [
                    'id_venta'         => (int) $c['id'],
                    'id_empresa'       => $idEmpresa,
                    'id_cliente'       => (int) ($c['id_cliente'] ?? 0),
                    '__vista_previa__' => true,
                ]);
            } catch (\Throwable $e) {
                if (str_contains(mb_strtolower($e->getMessage(), 'UTF-8'), 'que contabilizar')) {
                    $sinValor++;
                }
            }
            if ($enTx) { $db->exec('ROLLBACK TO SAVEPOINT factura_en_cero_previa'); }
        }
        if ($propia && $db->inTransaction()) { $db->rollBack(); }
        return $sinValor;
    }

    /** « y 12 más» cuando la muestra no los lista todos. */
    private static function yMas(int $total, int $mostrados): string
    {
        $resto = $total - $mostrados;
        return $resto > 0 ? " y {$resto} más" : '';
    }

    /**
     * Documentos SIN asiento con fecha en el rango que el aviso de pendientes sí ofrece generar
     * (el mismo SQL de detección, que ya deja fuera los de períodos cerrados), por módulo.
     *
     * @return array<string,int>
     */
    private function conteoPendientesEnRango(\PDO $db, array $trabajos, string $desde, string $hasta): array
    {
        $porModulo = [];
        foreach ($trabajos as $t) {
            $expr  = self::FECHA_DOCUMENTO[$t['clave'] ?? ''] ?? null;
            $tabla = $t['tablaVerif'] ?? null;
            if ($expr === null || $tabla === null || !isset($t['sql'])) {
                continue;
            }
            $enTx = $db->inTransaction();
            try {
                if ($enTx) { $db->exec('SAVEPOINT conteo_pendientes_rango'); }
                $st = $db->prepare("SELECT COUNT(*) FROM ({$t['sql']}) AS _pr
                                     WHERE EXISTS (SELECT 1 FROM {$tabla} _d
                                                    WHERE _d.id = _pr.id
                                                      AND CAST({$expr} AS DATE) BETWEEN CAST(? AS DATE) AND CAST(? AS DATE))");
                $st->execute(array_merge(array_values($t['params']), [$desde, $hasta]));
                $n = (int) $st->fetchColumn();
                if ($enTx) { $db->exec('RELEASE SAVEPOINT conteo_pendientes_rango'); }
            } catch (\Throwable $e) {
                if ($enTx) { $db->exec('ROLLBACK TO SAVEPOINT conteo_pendientes_rango'); }
                continue;
            }
            if ($n > 0 && ($t['clave'] ?? '') === 'facturas_venta') {
                $n -= $this->facturasEnCeroSinValor($db, $t, $desde, $hasta);
            }
            if ($n > 0) {
                $porModulo[$t['nombre']] = ($porModulo[$t['nombre']] ?? 0) + $n;
            }
        }
        return $porModulo;
    }

    /**
     * Parte del aviso de los reportes contables: facturas, notas de crédito y notas de débito de
     * venta en BORRADOR con fecha en el rango. No llevan asiento hasta autorizarlas (y no se
     * generan), pero ya suman en Cuentas por Cobrar: sin esto, el reporte no las reflejaba y
     * nada lo decía. Hasta 5 números por módulo.
     *
     * @param array<int,?string> $empresas id_empresa => etiqueta del establecimiento (null = una sola empresa)
     */
    private function avisoBorradores(array $empresas, string $desde, string $hasta): ?string
    {
        $repo = new \App\repositories\modulos\DocumentosSinAsientoRepository();
        $total = 0;
        $partes = [];
        foreach ($empresas as $idEmpresa => $etiqueta) {
            $porModulo = $repo->borradoresEnRango((int) $idEmpresa, $desde, $hasta);
            $lista = [];
            foreach ($porModulo as $nombre => $nums) {
                $total += count($nums);
                $resto = count($nums) - min(count($nums), 5);
                $lista[] = $nombre . ' ' . implode(', ', array_slice($nums, 0, 5)) . ($resto > 0 ? " y {$resto} más" : '');
            }
            if ($lista) {
                $partes[] = ($etiqueta !== null ? $etiqueta . ': ' : '') . implode('; ', $lista);
            }
        }
        if ($total === 0) {
            return null;
        }
        return "Hay {$total} documento(s) de venta en borrador dentro de las fechas elegidas (" . implode('; ', $partes)
            . "). No tienen asiento contable hasta autorizarlos, así que este reporte no los refleja aunque ya sumen en Cuentas por Cobrar: autorícelos o anúlelos.";
    }

    /**
     * Enlaza los documentos MIGRADOS cuyo asiento del sistema anterior ya está en la base pero quedó
     * sin enlazar (ver DocumentosSinAsientoRepository). La detección de pendientes los deja fuera
     * a propósito (generarlos duplicaría el asiento), así que sin esto se quedaban sin asiento en
     * silencio. Solo enlaza cuando el asiento está vivo, es de la misma empresa, tiene el mismo
     * valor y no está enlazado a otro documento; los demás se avisan para revisarlos a mano.
     * No crea ni cambia asientos. Cada documento queda en la auditoría.
     */
    private function enlazarAsientosMigrados(\PDO $db, int $idEmpresa, int $idUsuario): void
    {
        $repo = new \App\repositories\modulos\DocumentosSinAsientoRepository($db);
        if (!$repo->hayMapaMigracion()) {
            return;
        }
        $log = new \App\Services\LogSistemaService();
        $enlazados = [];
        $revisar = [];
        foreach (\App\repositories\modulos\DocumentosSinAsientoRepository::MIGRADOS as $entidad => $m) {
            $filas = $repo->migradosSinEnlazar($idEmpresa, $entidad);
            if (!$filas) {
                continue;
            }
            $propia = !$db->inTransaction();
            try {
                // Dentro de la transacción de quien llama: SAVEPOINT, para que un fallo aquí no la aborte.
                $propia ? $db->beginTransaction() : $db->exec("SAVEPOINT enlace_migrados");
                foreach ($filas as $f) {
                    if ($f['resultado'] !== 'ok') {
                        $revisar[$m['nombre']][] = $f['numero'];
                        continue;
                    }
                    if ($repo->enlazar($entidad, $idEmpresa, $f['id'], $f['id_asiento'], $idUsuario)) {
                        $enlazados[$m['nombre']] = ($enlazados[$m['nombre']] ?? 0) + 1;
                        $log->registrar($idUsuario, $idEmpresa, 'ENLAZAR_ASIENTO_MIGRADO', $m['tabla'], $f['id'],
                            ['id_asiento_contable' => null],
                            ['id_asiento_contable' => $f['id_asiento'], 'motivo' => 'Asiento del sistema anterior que la migración dejó sin enlazar']);
                    }
                }
                $propia ? $db->commit() : $db->exec("RELEASE SAVEPOINT enlace_migrados");
            } catch (\Throwable $e) {
                if ($propia && $db->inTransaction()) {
                    $db->rollBack();
                } elseif (!$propia) {
                    try { $db->exec("ROLLBACK TO SAVEPOINT enlace_migrados"); } catch (\Throwable $e2) { /* sin savepoint */ }
                }
                \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__, 'entidad' => $entidad]);
                unset($enlazados[$m['nombre']]);
            }
        }
        if ($enlazados) {
            $this->info[] = 'Se enlazaron ' . array_sum($enlazados) . ' documento(s) migrados con su asiento del sistema anterior, '
                . 'que ya estaba en la contabilidad pero sin enlazar (' . self::listaPorModulo($enlazados) . '). No se creó ningún asiento.';
        }
        if ($revisar) {
            $lista = [];
            foreach ($revisar as $nombre => $nums) {
                $resto = count($nums) - min(count($nums), 5);
                $lista[] = $nombre . ' ' . implode(', ', array_slice($nums, 0, 5)) . ($resto > 0 ? " y {$resto} más" : '');
            }
            $this->warnings[] = 'Hay ' . (count($revisar, COUNT_RECURSIVE) - count($revisar)) . ' documento(s) migrados sin asiento enlazado cuyo asiento del sistema anterior '
                . 'no coincide en valor, está anulado o ya está enlazado a otro documento (' . implode('; ', $lista) . '). '
                . 'No se enlazan solos: abra cada documento y registre o corrija su asiento en la pestaña Asiento contable.';
        }
    }

    /** Empresa de la corrida en curso: la usa registrarAccion() para consultar el interruptor. */
    private int $idEmpresa = 0;

    public function sincronizar(int $idEmpresa, int $idUsuario): void
    {
        $this->idEmpresa = $idEmpresa;
        $db = Database::getConnection();
        $this->prepararEsquema($db);

        $excMig = $this->construirExclusionMigracion($db);
        $trabajos = $this->construirTrabajos($idEmpresa, $excMig);

        foreach ($trabajos as $t) {
            $this->sincronizarModulo(
                $db,
                $t['sql'],
                $t['params'],
                $t['factory'],
                $t['nombre'],
                $t['dondeConfigurar'],
                $t['tablaVerif'],
                $t['colAsiento'],
                $t['colsDoc'] ?? [],
                (string) ($t['clave'] ?? '')
            );
        }

        // Migrados con su asiento del sistema anterior en la base pero sin enlazar: se enlazan.
        $this->enlazarAsientosMigrados($db, $idEmpresa, $idUsuario);

        // Verificación proactiva: conceptos y formas SIN cuenta contable configurada
        // (avisa aunque todavía no existan documentos pendientes).
        $this->verificarConfiguracionCuentas($db, $idEmpresa);
        $this->informarPeriodosCerrados($db, $trabajos);

        // Consignaciones con costo en Kardex que no se pueden contabilizar por falta
        // de la cuenta «Mercadería en Consignación» configurada.
        $this->verificarConsignacionesPendientes($db, $idEmpresa);

        // Facturas con costo en Kardex que no se puede contabilizar porque faltan las
        // cuentas de Costo de Ventas e Inventario.
        $this->verificarCosteoVentasPendiente($db, $idEmpresa);
    }

    /**
     * Total de "pasos" en los que se puede dividir sincronizar(): uno por cada trabajo (módulo)
     * más las 3 verificaciones fijas del final. Lo usa la UI para calcular el % de la barra de
     * progreso — debe coincidir exactamente con lo que recorre ejecutarPaso().
     */
    public function contarPasos(int $idEmpresa): int
    {
        $db = Database::getConnection();
        $excMig = $this->construirExclusionMigracion($db);
        return count($this->construirTrabajos($idEmpresa, $excMig)) + 3;
    }

    /**
     * Ejecuta UN solo paso de sincronizar() (0-indexado) y devuelve lo generado/avisado en ESE
     * paso — no acumula entre llamadas. Existe para que la UI pueda mostrar una barra de progreso
     * real y permitir cancelar entre pasos: cada llamada HTTP procesa un módulo (o una
     * verificación) y vuelve, en vez de bloquear hasta terminar todo de una vez como sincronizar().
     * El llamador (JS) es quien acumula generados/warnings/detalle de cada paso y arma el resumen
     * final — ver public/js/modulos/asientos_pendientes.js.
     */
    public function ejecutarPaso(int $idEmpresa, int $idUsuario, int $paso, int $desdeId = 0): array
    {
        $this->idEmpresa = $idEmpresa;
        $db = Database::getConnection();
        $this->prepararEsquema($db);
        $excMig = $this->construirExclusionMigracion($db);
        $trabajos = $this->construirTrabajos($idEmpresa, $excMig);
        $totalPasos = count($trabajos) + 3;

        $nombrePaso = null;
        $lote = null;
        if ($paso >= 0 && $paso < count($trabajos)) {
            $t = $trabajos[$paso];
            $nombrePaso = $t['nombre'];
            // Un módulo con muchos documentos se procesa por lotes de tiempo: la llamada vuelve
            // a los LOTE_SEGUNDOS con 'continuar' y la UI repite el mismo paso desde 'desdeId',
            // así la barra avanza y se puede cancelar en medio de un módulo grande.
            $lote = $this->sincronizarModulo(
                $db, $t['sql'], $t['params'], $t['factory'], $t['nombre'],
                $t['dondeConfigurar'], $t['tablaVerif'], $t['colAsiento'], $t['colsDoc'] ?? [],
                (string) ($t['clave'] ?? ''), $desdeId, self::LOTE_SEGUNDOS
            );
        } elseif ($paso === count($trabajos)) {
            $nombrePaso = 'Configuración de cuentas (Ingresos/Egresos, Cobros/Pagos, Productos en ventas)';
            $this->enlazarAsientosMigrados($db, $idEmpresa, $idUsuario);
            $this->verificarConfiguracionCuentas($db, $idEmpresa);
            $this->informarPeriodosCerrados($db, $trabajos);
        } elseif ($paso === count($trabajos) + 1) {
            $nombrePaso = 'Consignaciones en Ventas pendientes';
            $this->verificarConsignacionesPendientes($db, $idEmpresa);
        } elseif ($paso === count($trabajos) + 2) {
            $nombrePaso = 'Costeo de Ventas pendiente';
            $this->verificarCosteoVentasPendiente($db, $idEmpresa);
        }

        $continuar = $lote !== null && $lote['quedan'] > 0;
        $pasoSiguiente = $continuar ? $paso : $paso + 1;
        $nombreSiguiente = null;
        if ($pasoSiguiente < count($trabajos)) {
            $nombreSiguiente = $trabajos[$pasoSiguiente]['nombre'];
        } elseif ($pasoSiguiente < $totalPasos) {
            $nombreSiguiente = 'Verificaciones finales';
        }

        return [
            'paso'             => $paso,
            'totalPasos'       => $totalPasos,
            'nombrePaso'       => $nombrePaso,
            'nombreSiguiente'  => $nombreSiguiente,
            // Lote de documentos del módulo (solo pasos de módulo): procesados en esta llamada,
            // pendientes al empezarla (desde 'desdeId') y desde qué id sigue la próxima.
            'continuar'        => $continuar,
            'desdeId'          => $lote['ultimoId'] ?? 0,
            'loteProcesados'   => $lote['procesados'] ?? 0,
            'loteTotal'        => $lote['total'] ?? 0,
            'terminado'        => !$continuar && $paso >= $totalPasos - 1,
            'generados'        => $this->generados,
            'warnings'         => $this->warnings,
            'detalle'          => $this->detalle,
            'resumenPorModulo' => $this->resumenPorModulo,
            'pendientes'       => $this->getPendientes(),
            'acciones'         => array_values($this->acciones),
            'puedeConfigurar'  => $this->puedeConfigurar(),
            'asignables'       => array_values($this->asignables),
            'asignablesOmitidos' => $this->getAsignablesOmitidos(),
            'usoDimensiones'   => $this->getUsoDimensiones(),
            'puedeAsignar'     => $this->puedeAsignar(),
            'info'             => $this->info,
        ];
    }

    /**
     * Cuenta cuántos documentos operativos están pendientes de generar su asiento contable,
     * SIN generarlos. Reutiliza exactamente las mismas consultas de detección que sincronizar()
     * (envolviéndolas en un COUNT), para que la cifra mostrada al usuario coincida con lo que
     * realmente se intentará generar. Los módulos cuya tabla/columna aún no exista (migración
     * pendiente) se omiten silenciosamente.
     */
    public function contarPendientes(int $idEmpresa): int
    {
        $db = Database::getConnection();
        $this->prepararEsquema($db);

        return $this->contarPendientesSinEsquema($db, $idEmpresa);
    }

    /**
     * contarPendientes() de varias empresas (los establecimientos de un RUC, vistos desde la
     * matriz en Estados Financieros) preparando el esquema una sola vez.
     *
     * @param int[] $idsEmpresa
     * @return array<int,int> id_empresa => documentos pendientes
     */
    public function contarPendientesEmpresas(array $idsEmpresa): array
    {
        $db = Database::getConnection();
        $this->prepararEsquema($db);

        $out = [];
        foreach ($idsEmpresa as $id) {
            $out[(int) $id] = $this->contarPendientesSinEsquema($db, (int) $id);
        }
        return $out;
    }

    private function contarPendientesSinEsquema(\PDO $db, int $idEmpresa): int
    {
        $excMig = $this->construirExclusionMigracion($db);
        $trabajos = $this->construirTrabajos($idEmpresa, $excMig);

        $total = 0;
        $inicio = microtime(true);
        $tiempos = [];
        foreach ($trabajos as $t) {
            $t0 = microtime(true);
            try {
                $st = $db->prepare("SELECT COUNT(*) FROM (" . $t['sql'] . ") AS _pend");
                $st->execute($t['params']);
                $n = (int) $st->fetchColumn();
                // Facturas en cero que el motor no contabiliza ("no requieren configuración"):
                // no son pendientes, o el aviso pediría generar algo que nunca se generará.
                if ($n > 0 && ($t['clave'] ?? '') === 'facturas_venta') {
                    $n = max(0, $n - $this->facturasEnCeroSinValor($db, $t));
                }
                $total += $n;
            } catch (\Throwable $e) {
                // Tabla o columna inexistente (migración pendiente): se omite sin romper.
            }
            $tiempos[$t['clave'] ?? '?'] = (int) round((microtime(true) - $t0) * 1000);
        }

        // Migrados con su asiento del sistema anterior sin enlazar: «Generar ahora» los enlaza.
        $t0 = microtime(true);
        $total += (new \App\repositories\modulos\DocumentosSinAsientoRepository($db))->contarEnlazables($idEmpresa);
        $tiempos["enlace_migrados"] = (int) round((microtime(true) - $t0) * 1000);

        // Si el conteo tarda, deja en el log del servidor cuánto tomó cada módulo (el aviso al
        // abrir Estados Financieros espera esta respuesta) para ubicar la consulta lenta.
        $totalMs = (int) round((microtime(true) - $inicio) * 1000);
        if ($totalMs >= self::CONTEO_LENTO_MS) {
            arsort($tiempos);
            $lentos = array_map(fn ($k, $v) => "{$k} {$v} ms", array_keys($tiempos), $tiempos);
            error_log("[contarPendientes] empresa {$idEmpresa}: {$totalMs} ms ({$total} pendientes). Por módulo: "
                . implode(', ', array_slice($lentos, 0, 8)));
        }

        return $total;
    }

    /**
     * Trabajo (SQL de detección + service que genera) de UN módulo, identificado por su 'clave'.
     *
     * Lo usa ContabilidadAutoService para la generación automática y silenciosa que se dispara al
     * abrir un módulo: en vez de recorrer los 15 módulos como sincronizar(), procesa solo el que
     * el usuario está mirando. Comparte esta misma definición a propósito — el SQL que decide "a
     * este documento le falta el asiento" debe ser uno solo, o el aviso de la pantalla de Asientos
     * y lo que genera el automatismo dejarían de coincidir.
     *
     * $prepararEsquema viene en false a propósito. prepararEsquema() lanza nueve
     * ALTER TABLE ... ADD COLUMN IF NOT EXISTS sobre las tablas más transitadas del sistema
     * (ventas_cabecera, compras_cabecera, ingresos_cabecera…), y aunque no tengan nada que hacer
     * cada uno toma brevemente un lock exclusivo sobre la tabla. Eso es tolerable en la
     * sincronización manual, que alguien lanza de vez en cuando; repetirlo cada vez que un usuario
     * abre un módulo sería una fuente permanente de contención. Si a esta base todavía le falta la
     * columna, el SQL de detección falla y el llamador omite ese módulo sin romper nada — es la
     * migración pendiente lo que hay que aplicar, no el lock lo que hay que pagar.
     *
     * @return array|null null si esa clave no existe (mapa mal configurado).
     */
    public function getTrabajoPorClave(int $idEmpresa, string $clave, bool $prepararEsquema = false): ?array
    {
        $db = Database::getConnection();
        if ($prepararEsquema) {
            $this->prepararEsquema($db);
        }
        $excMig = $this->construirExclusionMigracion($db);

        foreach ($this->construirTrabajos($idEmpresa, $excMig) as $t) {
            if (($t['clave'] ?? null) === $clave) {
                return $t;
            }
        }
        return null;
    }

    /**
     * ENSAYO de generación de los documentos sin asiento con fecha entre $desde y $hasta (Red
     * Contable, diseño fase 2 §8): intenta generar cada asiento con el MISMO service y la misma
     * detección que la sincronización real, y devuelve por qué falla cada uno, en datos: el motivo
     * del builder y las filas «asignables» del aviso de Asientos pendientes (qué concepto le falta a
     * qué proveedor, cliente, ítem, producto, categoría, marca, forma de cobro/pago o concepto).
     *
     * NO DEJA NADA GRABADO solo si se llama sobre una conexión de ensayo (App\core\ConexionEnsayo,
     * ver DiagnosticoAsientosService): cada documento corre además en su SAVEPOINT y se deshace al
     * terminar, para que el siguiente vea la base como estaba. Se detiene a los $maxDocumentos o
     * $limiteSeg (queda 'truncado').
     *
     * @return array{modulos: array, asignables: array, omitidos: array, truncado: bool, ensayados: int}
     */
    public function ensayarEnRango(int $idEmpresa, string $desde, string $hasta, int $maxDocumentos = 300, float $limiteSeg = 25.0): array
    {
        $db = Database::getConnection();
        if (!$db instanceof \App\core\ConexionEnsayo) {
            // Sin conexión de ensayo, los asientos que sí se puedan generar quedarían grabados.
            throw new \LogicException('ensayarEnRango() solo corre sobre una conexión de ensayo (DiagnosticoAsientosService).');
        }
        $this->idEmpresa = $idEmpresa;
        $inicio = microtime(true);
        $excMig = $this->construirExclusionMigracion($db);
        $trabajos = $this->construirTrabajos($idEmpresa, $excMig);

        $modulos = [];
        $ensayados = 0;
        $truncado = false;

        foreach ($trabajos as $t) {
            $clave = (string) ($t['clave'] ?? '');
            $expr = self::FECHA_DOCUMENTO[$clave] ?? null;
            $tabla = $t['tablaVerif'] ?? null;
            if ($expr === null || $tabla === null) {
                continue; // sin fecha de documento no se puede acotar al periodo
            }
            $ids = $this->idsEnRango($db, $t, $desde, $hasta);
            if (!$ids) {
                continue;
            }

            $mod = ['clave' => $clave, 'nombre' => (string) $t['nombre'], 'pendientes' => count($ids),
                    'ensayados' => 0, 'generables' => 0, 'problemas' => []];
            $porMotivo = [];
            $service = null;
            foreach ($ids as $id) {
                if ($ensayados >= $maxDocumentos || (microtime(true) - $inicio) >= $limiteSeg) {
                    $truncado = true;
                    break;
                }
                $ensayados++;
                $mod['ensayados']++;
                $motivo = $this->ensayarDocumento($db, $t, $service, $id);
                if ($motivo === null) {
                    $mod['generables']++;
                } else {
                    $porMotivo[$motivo][] = $id;
                }
            }

            $numeros = $porMotivo && !empty($t['colsDoc'])
                ? $this->resolverNumerosDocumento($db, $tabla, $t['colsDoc'], array_merge(...array_values($porMotivo)))
                : [];
            foreach ($porMotivo as $motivo => $idsMotivo) {
                $this->registrarAsignables($clave, (string) $motivo, $idsMotivo);
                $mod['problemas'][] = [
                    'motivo'     => AsientoBuilderService::resumirSinClasificacion((string) $motivo),
                    'total'      => count($idsMotivo),
                    'documentos' => array_map(static fn (int $id): array => ['id' => $id, 'numero' => (string) ($numeros[$id] ?? '')],
                                              array_slice($idsMotivo, 0, 50)),
                ];
            }
            usort($mod['problemas'], static fn (array $a, array $b): int => $b['total'] <=> $a['total']);
            $modulos[] = $mod;
            if ($truncado) {
                break;
            }
        }

        return [
            'modulos'    => $modulos,
            'asignables' => array_values($this->asignables),
            'omitidos'   => $this->getAsignablesOmitidos(),
            'truncado'   => $truncado,
            'ensayados'  => $ensayados,
        ];
    }

    /**
     * Genera DE VERDAD los asientos de los documentos sin asiento con fecha entre $desde y $hasta,
     * con el mismo service de la sincronización. Lo usa la Red Contable después de aprobar una
     * propuesta de cuenta (diseño fase 2 §9, paso 6): los documentos que la cuenta nueva destraba
     * salen ya contabilizados. Cada documento va en la transacción de su propio service; un
     * documento que falla no detiene a los demás. Periodos cerrados y módulos apagados quedan
     * fuera, como en la sincronización. No se llama dentro de una transacción.
     *
     * @return array{generados:int, siguen:int, truncado:bool}
     */
    public function generarEnRango(int $idEmpresa, string $desde, string $hasta, int $maxDocumentos = 300, float $limiteSeg = 25.0): array
    {
        $db = Database::getConnection();
        if ($db->inTransaction() && !$db instanceof \App\core\ConexionEnsayo) {
            throw new \LogicException('generarEnRango() no puede correr dentro de una transacción.');
        }
        $this->idEmpresa = $idEmpresa;
        $inicio = microtime(true);
        $trabajos = $this->construirTrabajos($idEmpresa, $this->construirExclusionMigracion($db));
        $generados = $siguen = $hechos = 0;
        $truncado = false;
        foreach ($trabajos as $t) {
            $ids = $this->idsEnRango($db, $t, $desde, $hasta);
            if (!$ids) {
                continue;
            }
            $service = null;
            foreach ($ids as $id) {
                if ($hechos >= $maxDocumentos || (microtime(true) - $inicio) >= $limiteSeg) {
                    $truncado = true;
                    break 2;
                }
                $hechos++;
                try {
                    $service ??= ($t['factory'])();
                    $service->procesarAsientoContablePorSincronizacion($id);
                } catch (\Throwable $e) {
                    // Sigue sin asiento: lo dirá el próximo diagnóstico.
                }
                $st = $db->prepare("SELECT 1 FROM ({$t['sql']}) AS _pc WHERE _pc.id = ?");
                $st->execute(array_merge(array_values($t['params']), [$id]));
                $st->fetchColumn() ? $siguen++ : $generados++;
            }
        }
        return ['generados' => $generados, 'siguen' => $siguen, 'truncado' => $truncado];
    }

    /** Ids de los documentos sin asiento del módulo con fecha en el rango ([] si no se puede acotar). */
    private function idsEnRango(\PDO $db, array $t, string $desde, string $hasta): array
    {
        $expr = self::FECHA_DOCUMENTO[(string) ($t['clave'] ?? '')] ?? null;
        $tabla = $t['tablaVerif'] ?? null;
        if ($expr === null || $tabla === null) {
            return [];
        }
        // En la conexión de ensayo siempre hay una transacción real abierta (aunque inTransaction()
        // diga que no): una consulta que falla la abortaría entera sin su SAVEPOINT.
        $sp = $db->inTransaction() || $db instanceof \App\core\ConexionEnsayo;
        try {
            if ($sp) { $db->exec('SAVEPOINT ids_rango'); }
            $st = $db->prepare("SELECT _pc.id FROM ({$t['sql']}) AS _pc JOIN {$tabla} _d ON _d.id = _pc.id
                                 WHERE CAST({$expr} AS DATE) BETWEEN CAST(? AS DATE) AND CAST(? AS DATE) ORDER BY _pc.id");
            $st->execute(array_merge(array_values($t['params']), [$desde, $hasta]));
            $ids = array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
            if ($sp) { $db->exec('RELEASE SAVEPOINT ids_rango'); }
            return $ids;
        } catch (\Throwable $e) {
            if ($sp) { $db->exec('ROLLBACK TO SAVEPOINT ids_rango'); }
            return []; // tabla o columna inexistente en esta instalación
        }
    }

    private const MOTIVO_OCUPADO = 'Otro usuario estaba modificando este documento o su configuración: vuelve a diagnosticar en un momento.';

    /** Candado de otro usuario (lock_timeout) o consulta cortada por el tope del ensayo. */
    private static function esEsperaAgotada(\Throwable $e): bool
    {
        for ($x = $e; $x !== null; $x = $x->getPrevious()) {
            if ($x instanceof \PDOException && in_array((string) $x->getCode(), ['55P03', '57014'], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Ensaya UN documento dentro de su SAVEPOINT y lo deshace. Devuelve null si su asiento se
     * habría generado, o el motivo por el que no (mismos criterios que sincronizarModulo()).
     */
    private function ensayarDocumento(\PDO $db, array $t, ?object &$service, int $id): ?string
    {
        $nivel = $db instanceof \App\core\ConexionEnsayo ? $db->nivel() : 0;
        $db->exec('SAVEPOINT ensayo_doc');
        try {
            $motivo = null;
            try {
                $service ??= ($t['factory'])();
                if (!method_exists($service, 'procesarAsientoContablePorSincronizacion')) {
                    $motivo = 'Este tipo de documento no genera su asiento desde la sincronización.';
                } else {
                    $service->procesarAsientoContablePorSincronizacion($id);
                }
            } catch (\Throwable $e) {
                $motivo = self::esEsperaAgotada($e)
                    ? self::MOTIVO_OCUPADO
                    : (trim($e->getMessage()) !== '' ? trim($e->getMessage()) : 'Error no especificado (' . get_class($e) . ')');
            }
            if ($motivo === null) {
                // ¿La detección del módulo lo sigue trayendo? Entonces no se resolvió.
                $st = $db->prepare("SELECT 1 FROM ({$t['sql']}) AS _pc WHERE _pc.id = ?");
                $st->execute(array_merge(array_values($t['params']), [$id]));
                if ($st->fetchColumn()) {
                    $st = $db->query("SELECT {$t['colAsiento']} FROM {$t['tablaVerif']} WHERE id = " . (int) $id);
                    $tieneAsiento = !empty($st->fetchColumn());
                    if (!$tieneAsiento) {
                        $motivo = $this->motivosSinAsiento($db, $t['tablaVerif'], [$id])[$id]
                            ?? 'El documento no generó su asiento (el sistema no indicó el motivo).';
                    } else {
                        $costo = AsientoBuilderService::costoSinCuenta((string) ($t['tipoCosteo'] ?? ''), $id);
                        $motivo = $costo ? 'Costo de ventas: ' . implode('; ', $costo) : 'Falta el asiento del costo de ventas.';
                    }
                }
            }
        } catch (\Throwable $e) {
            $motivo = self::esEsperaAgotada($e) ? self::MOTIVO_OCUPADO : 'No se pudo comprobar el documento: ' . $e->getMessage();
        } finally {
            $db->exec('ROLLBACK TO SAVEPOINT ensayo_doc');
            $db->exec('RELEASE SAVEPOINT ensayo_doc');
            if ($db instanceof \App\core\ConexionEnsayo) {
                $db->fijarNivel($nivel);
            }
        }
        return $motivo;
    }

    /**
     * Asegura que la columna id_asiento_contable exista en todas las tablas operativas
     * antes de realizar cualquier consulta SELECT sobre ellas.
     */
    private function prepararEsquema(\PDO $db): void
    {
        // Antes se lanzaban los 9 ALTER TABLE … ADD COLUMN IF NOT EXISTS SIEMPRE, en cada paso de
        // la generación (y al contar pendientes). Aunque la columna ya exista, el ALTER pide un
        // bloqueo exclusivo de la tabla y ESPERA sin límite a que termine cualquier transacción
        // abierta sobre ella (otro usuario guardando una compra, un reporte largo…); mientras
        // espera, además, todas las demás consultas a esa tabla quedan en fila detrás de él. Así
        // la generación se quedaba para siempre en "Preparando…" (reproducido el 23-09-2026 con
        // una transacción abierta sobre compras_cabecera). Ahora se mira el catálogo —que no
        // bloquea nada— y solo se altera la tabla a la que de verdad le falta la columna, con un
        // tope de espera.
        $tablas = [
            'compras_cabecera', 'liquidaciones_cabecera', 'notas_credito_cabecera',
            'nota_debito_cabecera', 'retencion_venta_cabecera', 'retencion_compra_cabecera',
            'ingresos_cabecera', 'egresos_cabecera', 'consignaciones_ventas',
        ];
        try {
            $st = $db->prepare(
                "SELECT c.relname
                 FROM pg_class c
                 JOIN pg_namespace n ON n.oid = c.relnamespace AND n.nspname = current_schema()
                 WHERE c.relname = ANY(string_to_array(:tablas, ','))
                   AND c.relkind = 'r'
                   AND NOT EXISTS (SELECT 1 FROM pg_attribute a
                                   WHERE a.attrelid = c.oid AND a.attname = 'id_asiento_contable'
                                     AND a.attnum > 0 AND NOT a.attisdropped)"
            );
            $st->execute([':tablas' => implode(',', $tablas)]);
            $faltantes = $st->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Throwable $e) {
            return;
        }
        if (!$faltantes) {
            return;
        }

        try {
            $db->exec("SET lock_timeout = '3s'");
            foreach ($faltantes as $tabla) {
                if (!in_array($tabla, $tablas, true)) {
                    continue;
                }
                try {
                    $db->exec("ALTER TABLE {$tabla} ADD COLUMN IF NOT EXISTS id_asiento_contable INTEGER");
                } catch (\Throwable $e) {
                    // Sin permisos o tabla ocupada: el SQL de detección de ese módulo fallará y se
                    // omitirá sin romper; la columna se agrega en el próximo intento.
                }
            }
        } finally {
            try { $db->exec("SET lock_timeout = 0"); } catch (\Throwable $e) {}
        }
    }

    /**
     * Devuelve un closure que genera el fragmento SQL para excluir los documentos INSERTADOS
     * por la migración del sistema viejo (o '' si no aplica). Su contabilidad viene del histórico
     * migrado (modulo_origen='migracion'), así que NO deben generar asiento automático.
     * Se excluyen solo los que la migración creó (vinculado IS NOT TRUE); los 'vinculado'=true
     * son documentos NATIVOS que la migración solo enlazó por número SRI, así que deben seguir
     * generando su asiento normalmente.
     */
    private function construirExclusionMigracion(\PDO $db): callable
    {
        $tieneMapMig = false;
        try {
            $tieneMapMig = (bool) $db->query("SELECT to_regclass('public.migracion_mysql_map')")->fetchColumn();
        } catch (\Throwable $e) {
            $tieneMapMig = false;
        }

        // $entidad e $idExpr son literales del código (no entrada de usuario) → seguros de interpolar.
        return function (string $entidad, string $idExpr) use ($tieneMapMig): string {
            $sql = '';
            $aliasDoc = preg_replace('/\.id$/', '', $idExpr);
            if ($tieneMapMig) {
                // Un migrado SIN asiento en el sistema anterior (caso: egreso 001-001-000000492 de la
                // empresa 122) sí se genera aquí, como cualquier documento del sistema. Sigue fuera
                // si el histórico trae su asiento (clave del diario = prefijo + id viejo: hay que
                // volver a migrar la Contabilidad, que lo enlaza; generarlo duplicaría), si su fecha
                // está en un período contable cerrado, o si su módulo no se contabilizaba en el
                // sistema anterior (consignaciones, retornos, cambios, liquidaciones, importaciones…).
                // Búsqueda del histórico por (id_empresa, entidad, clave_natural): índice
                // idx_migmap_clave_natural (database/20261028_migmap_clave_natural.sql).
                $prefijo = self::PREFIJO_DIARIO_MIGRACION[$entidad] ?? null;
                $sigueFuera = '';
                if ($prefijo !== null && $aliasDoc !== null && $aliasDoc !== '' && $aliasDoc !== $idExpr) {
                    $sigueFuera = " AND (EXISTS (SELECT 1 FROM migracion_mysql_map mc WHERE mc.id_empresa = mm.id_empresa AND mc.entidad = 'contabilidad' AND mc.clave_natural = '{$prefijo}' || mm.id_origen)"
                        . " OR EXISTS (SELECT 1 FROM periodos_contables pcx WHERE pcx.id_empresa = {$aliasDoc}.id_empresa AND pcx.eliminado = false AND pcx.status = 0"
                        . " AND CAST({$aliasDoc}.fecha_emision AS DATE) BETWEEN pcx.fecha_inicial AND pcx.fecha_final))";
                }
                $sql .= " AND NOT EXISTS (SELECT 1 FROM migracion_mysql_map mm WHERE mm.entidad = '{$entidad}' AND mm.id_destino = {$idExpr} AND mm.vinculado IS NOT TRUE{$sigueFuera}) ";
            }
            // Segunda condición, independiente del mapa: el documento ya está ENLAZADO a un
            // asiento migrado vivo (documento.id_asiento_contable → modulo_origen = 'migracion').
            // El mapa no cubre a los documentos NATIVOS que la migración solo enlazó por número
            // (vinculado = true) ni a los que perdieron su fila del mapa; pero si su contabilidad
            // ya vino del histórico, tampoco deben entrar a las ramas que regeneran documentos con
            // asiento (costeo pendiente / sin fila de seguimiento en Facturas, Recibos y NC).
            // Mismo criterio que AsientoContableService::guardarAsiento(), que además corta a
            // cualquier otro camino de generación. Todos los $idExpr son "alias.id".
            if ($aliasDoc !== null && $aliasDoc !== '' && $aliasDoc !== $idExpr) {
                $sql .= " AND NOT EXISTS (SELECT 1 FROM asientos_contables_cabecera am WHERE am.id = {$aliasDoc}.id_asiento_contable AND am.modulo_origen = 'migracion' AND am.eliminado = false AND am.estado <> 'anulado') ";
            }
            return $sql;
        };
    }

    /**
     * Exclusión de los documentos DERIVADOS de una consignación migrada (retornos y facturaciones
     * de consignación).
     *
     * Existe porque `construirExclusionMigracion()` no alcanza para ellos: migracion_mysql_map solo
     * registra la entidad 'consignaciones' — nunca 'retornos_cv' ni 'consignaciones_facturas' —, así
     * que el documento derivado no aparece como migrado aunque su consignación madre sí lo esté.
     *
     * Y no es solo una cuestión de ruido: el retorno y el reingreso por facturación son el asiento
     * INVERSO de la consignación (Debe Inventario / Haber Mercadería en Consignación). Si la madre
     * está excluida por migrada y nunca hizo su asiento, generar el inverso acreditaría una cuenta de
     * activo que jamás se debitó, dejándola con saldo acreedor. Regla: si la consignación de origen
     * no se contabiliza, sus derivados tampoco.
     *
     * @return callable(string,string,string):string (tablaDetalle, columnaDocumento, expresiónId)
     */
    private function construirExclusionConsignacionMigrada(\PDO $db): callable
    {
        $tieneMapMig = false;
        try {
            $tieneMapMig = (bool) $db->query("SELECT to_regclass('public.migracion_mysql_map')")->fetchColumn();
        } catch (\Throwable $e) {
            $tieneMapMig = false;
        }

        // Los tres argumentos son literales del código (no entrada de usuario) → seguros de interpolar.
        return function (string $tablaDetalle, string $colDoc, string $idExpr) use ($tieneMapMig): string {
            if (!$tieneMapMig) { return ''; }
            return " AND NOT EXISTS (
                        SELECT 1
                          FROM {$tablaDetalle} dmig
                          JOIN migracion_mysql_map mmc
                            ON mmc.entidad     = 'consignaciones'
                           AND mmc.id_destino  = dmig.id_consignacion
                           AND mmc.vinculado IS NOT TRUE
                         WHERE dmig.{$colDoc} = {$idExpr}
                           AND dmig.eliminado = false
                     ) ";
        };
    }

    /**
     * Construye la lista de "trabajos" de sincronización: cada entrada describe la consulta que
     * detecta los documentos pendientes de un módulo y cómo generar su asiento. La usan tanto
     * sincronizar() (para generar) como contarPendientes() (para solo contar), garantizando que
     * ambos miren exactamente los mismos documentos.
     *
     * 'tipoCosteo' (solo Facturas, Recibos y Notas de Crédito) es el tipo_documento de ese módulo en
     * ventas_costeo_seguimiento, el mismo literal que usa su SQL. No lo lee la sincronización manual:
     * lo usa ContabilidadAutoService para no regenerar en cada pasada lo que sigue con el costo pendiente.
     *
     * @return array<int, array{sql:string, params:array, factory:callable, nombre:string, dondeConfigurar:string, tablaVerif:?string, colAsiento:string, tipoCosteo?:string}>
     */
    private function construirTrabajos(int $idEmpresa, callable $excMig): array
    {
        $trabajos = [];

        // Exclusión de los derivados de una consignación migrada (ver el método por qué el
        // $excMig normal no basta para ellos). Se arma aquí y no se recibe por parámetro para no
        // cambiar la firma en los cinco llamadores; la conexión es la misma instancia compartida.
        $excMigConsig = $this->construirExclusionConsignacionMigrada(Database::getConnection());

        // Herencia de la madre: Retornos y Facturación CV solo tienen asiento inverso si al menos
        // una de sus líneas viene de una consignación con asiento. Debe decir lo mismo que el
        // builder (misma condición), o el documento se vería pendiente y fallaría en cada pasada.
        $conMadreContab = static fn(string $tablaDetalle, string $colDoc, string $idExpr): string =>
            " AND EXISTS (SELECT 1 FROM {$tablaDetalle} dh
                           WHERE dh.{$colDoc} = {$idExpr} AND dh.eliminado = false
                             AND " . \App\repositories\modulos\ConsignacionVentaRepository::sqlContabilizada('dh.id_consignacion') . ") ";

        // 1. Facturas de Venta
        //    Se (re)generan tres grupos:
        //    (a) las que no tienen ningún asiento todavía,
        //    (b) las que YA tienen asiento pero ventas_costeo_seguimiento dice explícitamente
        //        que el bloque de costo sigue pendiente (requiere_costo=true, costo_generado=false).
        //        Esa tabla la escribe AsientoBuilderService con el resultado REAL de la cascada
        //        completa (General/Cliente/Producto/Categoría/Marca) cada vez que arma el asiento —
        //        a diferencia de la heurística anterior, que solo veía la cuenta General y quedaba
        //        ciega a cuentas configuradas por Categoría/Producto/Marca (ver
        //        database/ventas_costeo_seguimiento.sql), y
        //    (c) las que YA tienen asiento pero todavía NO tienen fila en ventas_costeo_seguimiento
        //        (documentos generados antes de que esta tabla existiera). Se reprocesan una vez
        //        para que AsientoBuilderService resuelva su costo real y quede registrado — mismo
        //        mecanismo de "cuenta pendientes → el usuario confirma → genera" que ya usa el resto
        //        del sistema (Compras, Liquidaciones, etc.), acotado a la empresa activa.
        //    Factura COMPLETAMENTE en cero (total, subtotal, descuento y propina en 0, y sin costo de
        //    ventas en el Kardex): no hay nada que contabilizar, igual que una compra en cero, así
        //    que no se cuenta como pendiente ni se avisa. A diferencia de compras, NO basta el total
        //    en cero: una factura con descuento del 100 % sí tiene asiento (venta bruta contra
        //    descuento) y una que saca inventario tiene su costo de ventas.
        $sqlFacturas = "SELECT v.id
                        FROM ventas_cabecera v
                        WHERE v.id_empresa = ?
                          AND v.eliminado = false
                          AND v.estado IN ('autorizado', 'contabilizado')
                          AND NOT (
                                ABS(COALESCE(v.importe_total, 0)) < 0.01
                            AND ABS(COALESCE(v.total_sin_impuestos, 0)) < 0.01
                            AND ABS(COALESCE(v.total_descuento, 0)) < 0.01
                            AND ABS(COALESCE(v.propina, 0)) < 0.01
                            AND NOT EXISTS (
                                    SELECT 1 FROM inventario_kardex k
                                    WHERE k.referencia_tipo = 'factura_venta'
                                      AND k.referencia_id = v.id
                                      AND k.tipo_movimiento = 'salida'
                                      AND k.eliminado = false
                                      AND ABS(COALESCE(k.costo_total, 0)) >= 0.01
                                )
                          )
                          AND (
                                v.id_asiento_contable IS NULL
                             OR NOT EXISTS (
                                    SELECT 1 FROM ventas_costeo_seguimiento cs
                                    WHERE cs.id_empresa = v.id_empresa
                                      AND cs.tipo_documento = 'factura_venta'
                                      AND cs.id_documento = v.id
                                      AND cs.eliminado = false
                                )
                             OR EXISTS (
                                    SELECT 1 FROM ventas_costeo_seguimiento cs
                                    WHERE cs.id_empresa = v.id_empresa
                                      AND cs.tipo_documento = 'factura_venta'
                                      AND cs.id_documento = v.id
                                      AND cs.eliminado = false
                                      AND cs.requiere_costo = true
                                      AND cs.costo_generado = false
                                )
                          )" . $excMig('facturas', 'v.id');

        $trabajos[] = [
            'sql'    => $sqlFacturas,
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\FacturaVentaService(
                    new \App\repositories\modulos\FacturaVentaRepository(),
                    new \App\Rules\modulos\FacturaVentaRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'facturas_venta',
            'nombre' => 'Facturas de Venta',
            'dondeConfigurar' => 'Asientos Programados',
            'tablaVerif' => 'ventas_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['establecimiento', 'punto_emision', 'secuencial'],
            'tipoCosteo' => 'factura_venta',
        ];

        // 1b. Recibos de Venta (espejo de la factura, reusa el concepto 'ventas_factura').
        //     Mismo criterio que la factura: solo se contabiliza el documento vigente ya emitido,
        //     nunca el borrador. Estados: borrador → emitido → facturado/anulado.
        //     Se excluyen además 'facturado' y 'anulado' porque su asiento se anula al facturar
        //     (ahí manda el de la factura, para no duplicar la venta) y al anular/eliminar.
        // Igual que Facturas: se suman las ramas (b) "costo pendiente según ventas_costeo_seguimiento"
        // y (c) "sin fila todavía" (histórico anterior a esta tabla) — antes los Recibos no tenían
        // ninguna de las dos.
        $sqlRecibos = "SELECT r.id
                       FROM recibos_venta_cabecera r
                       WHERE r.id_empresa = ? AND r.eliminado = false AND r.estado = 'emitido'
                         AND (
                               r.id_asiento_contable IS NULL
                            OR NOT EXISTS (
                                   SELECT 1 FROM ventas_costeo_seguimiento cs
                                   WHERE cs.id_empresa = r.id_empresa
                                     AND cs.tipo_documento = 'recibo_venta'
                                     AND cs.id_documento = r.id
                                     AND cs.eliminado = false
                               )
                            OR EXISTS (
                                   SELECT 1 FROM ventas_costeo_seguimiento cs
                                   WHERE cs.id_empresa = r.id_empresa
                                     AND cs.tipo_documento = 'recibo_venta'
                                     AND cs.id_documento = r.id
                                     AND cs.eliminado = false
                                     AND cs.requiere_costo = true
                                     AND cs.costo_generado = false
                               )
                         )" . $excMig('recibos', 'r.id');
        $trabajos[] = [
            'sql'    => $sqlRecibos,
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\ReciboVentaService(
                    new \App\repositories\modulos\ReciboVentaRepository(),
                    new \App\Rules\modulos\ReciboVentaRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'recibos_venta',
            'nombre' => 'Recibos de Venta',
            'dondeConfigurar' => 'Asientos Programados',
            'tablaVerif' => 'recibos_venta_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['establecimiento', 'punto_emision', 'secuencial'],
            'tipoCosteo' => 'recibo_venta',
        ];

        // 2. Liquidaciones de Compra
        //    Igual que Facturas de Compra: con importe total CERO no hay nada que contabilizar, así
        //    que no se cuenta como pendiente ni se avisa (vuelve sola si se le corrige el total).
        $trabajos[] = [
            'sql'    => "SELECT id FROM liquidaciones_cabecera WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL AND estado IN ('autorizado', 'contabilizado')"
                      . " AND ABS(COALESCE(importe_total, 0)) >= 0.01"
                      . $excMig('liquidaciones', 'liquidaciones_cabecera.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\LiquidacionCompraService(
                    new \App\repositories\modulos\LiquidacionCompraRepository(),
                    new \App\Rules\modulos\LiquidacionCompraRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'liquidaciones_compra',
            'nombre' => 'Liquidaciones de Compra',
            'dondeConfigurar' => 'Asientos Programados',
            'tablaVerif' => 'liquidaciones_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['establecimiento', 'punto_emision', 'secuencial'],
        ];

        // 3. Compras (no tiene columna estado)
        $trabajos[] = [
            // Estados que NO se contabilizan, y por qué este SQL tiene que conocerlos:
            //   'anulado'              — el módulo permite dejar la compra en ese estado (el
            //                            selector de la vista ofrece borrador/registrado/anulado)
            //                            y hasta ahora este SQL no lo miraba: se le generaba el
            //                            asiento igual.
            //   'pendiente_aprobacion' — mientras espera el checkpoint de aprobación la compra
            //   'rechazada'              existe como documento recibido pero no produce efectos.
            //                            ComprasService::procesarAsientoContablePorSincronizacion
            //                            ya los descarta, pero lo hace RETORNANDO EN SILENCIO: si
            //                            el SQL los sigue trayendo, la verificación posterior los
            //                            da por "documento que quedó sin asiento" y los anota como
            //                            fallo — un falso positivo que además los dejaría marcados
            //                            y sin reintentar cuando se aprueben. Filtrarlos aquí es lo
            //                            que mantiene alineadas la detección y la generación.
            // Se compara normalizado porque los documentos migrados guardan el estado en
            // mayúsculas. COALESCE a '' para no perder las compras con estado NULL, que son
            // registros válidos anteriores a la columna.
            // Compra con importe total CERO: no hay nada que contabilizar (el builder no arma
            // ninguna línea y el aviso pedía "revise el documento / comuníquese con soporte").
            // Igual que las retenciones en cero, no se cuenta como pendiente ni se avisa; si luego
            // se le corrige el total, vuelve a aparecer sola.
            'sql'    => "SELECT id FROM compras_cabecera WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL AND UPPER(TRIM(COALESCE(estado, ''))) NOT IN ('ANULADO', 'PENDIENTE_APROBACION', 'RECHAZADA')"
                      . " AND ABS(COALESCE(importe_total, 0)) >= 0.01"
                      . $excMig('compras', 'compras_cabecera.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\ComprasService();
            },
            'clave'  => 'compras',
            'nombre' => 'Facturas de Compra',
            'dondeConfigurar' => 'Asientos Programados',
            'tablaVerif' => 'compras_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['establecimiento_prov', 'punto_emision_prov', 'secuencial_prov'],
        ];

        // 4. Notas de Crédito — mismas ramas (b) y (c) que Facturas/Recibos.
        $sqlNotasCredito = "SELECT n.id
                            FROM notas_credito_cabecera n
                            WHERE n.id_empresa = ? AND n.eliminado = false
                              AND n.estado IN ('autorizado', 'contabilizado')
                              AND (
                                    n.id_asiento_contable IS NULL
                                 OR NOT EXISTS (
                                        SELECT 1 FROM ventas_costeo_seguimiento cs
                                        WHERE cs.id_empresa = n.id_empresa
                                          AND cs.tipo_documento = 'nota_credito_venta'
                                          AND cs.id_documento = n.id
                                          AND cs.eliminado = false
                                    )
                                 OR EXISTS (
                                        SELECT 1 FROM ventas_costeo_seguimiento cs
                                        WHERE cs.id_empresa = n.id_empresa
                                          AND cs.tipo_documento = 'nota_credito_venta'
                                          AND cs.id_documento = n.id
                                          AND cs.eliminado = false
                                          AND cs.requiere_costo = true
                                          AND cs.costo_generado = false
                                    )
                              )" . $excMig('notas_credito', 'n.id');
        $trabajos[] = [
            'sql'    => $sqlNotasCredito,
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\NotaCreditoService(
                    new \App\repositories\modulos\NotaCreditoRepository(),
                    new \App\Rules\modulos\NotaCreditoRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'notas_credito',
            'nombre' => 'Notas de Crédito',
            'dondeConfigurar' => 'Asientos Programados',
            'tablaVerif' => 'notas_credito_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['establecimiento', 'punto_emision', 'secuencial'],
            'tipoCosteo' => 'nota_credito_venta',
        ];

        // 5. Retenciones en Ventas (no se autorizan en SRI: solo se filtra por asiento faltante)
        //    Una retención con valor retenido CERO no tiene nada que contabilizar: el builder devuelve
        //    un asiento vacío y nunca se le enlaza asiento, así que quedaba "pendiente" para siempre.
        //    Se considera con valor si lo tiene la cabecera (totales) o alguna línea del detalle.
        $trabajos[] = [
            'sql'    => "SELECT id FROM retencion_venta_cabecera
                         WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL
                           AND (
                                 ABS(COALESCE(total_iva, 0)) + ABS(COALESCE(total_renta, 0)) + ABS(COALESCE(total_isd, 0)) >= 0.01
                              OR EXISTS (
                                     SELECT 1 FROM retencion_venta_detalle rvd
                                     WHERE rvd.id_retencion = retencion_venta_cabecera.id
                                       AND ABS(COALESCE(rvd.valor_retenido, 0)) >= 0.01
                                 )
                           )" . $excMig('retenciones_venta', 'retencion_venta_cabecera.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\RetencionVentaService(
                    new \App\repositories\modulos\RetencionVentaRepository(),
                    new \App\Rules\modulos\RetencionVentaRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'retenciones_venta',
            'nombre' => 'Retenciones en Ventas',
            'dondeConfigurar' => 'Asientos Programados',
            'tablaVerif' => 'retencion_venta_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['establecimiento', 'punto_emision', 'secuencial'],
        ];

        // 5b. Retenciones en Compras: mismo criterio que facturas/NC/liquidaciones, solo se
        //     contabiliza el documento vigente ya autorizado por el SRI, nunca el borrador.
        //     Igual que en Ventas, una retención con valor retenido CERO no tiene nada que
        //     contabilizar (quedaba como "sin asiento" para siempre). La cabecera de compras no
        //     guarda totales, así que el valor se toma solo de las líneas del detalle.
        $trabajos[] = [
            'sql'    => "SELECT id FROM retencion_compra_cabecera
                         WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL AND estado = 'autorizada'
                           AND EXISTS (
                                 SELECT 1 FROM retencion_compra_detalle rcd
                                 WHERE rcd.id_retencion = retencion_compra_cabecera.id
                                   AND ABS(COALESCE(rcd.valor_retenido, 0)) >= 0.01
                           )" . $excMig('retenciones_compra', 'retencion_compra_cabecera.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\RetencionCompraService(
                    new \App\repositories\modulos\RetencionCompraRepository(),
                    new \App\Rules\modulos\RetencionCompraRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'retenciones_compra',
            'nombre' => 'Retenciones en Compras',
            'dondeConfigurar' => 'Asientos Programados',
            'tablaVerif' => 'retencion_compra_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['establecimiento', 'punto_emision', 'secuencial'],
        ];

        // 6. Ingresos (cobros): contrapartida del concepto + formas de cobro.
        //    Sin ningún cobro con monto > 0 no hay valor que contabilizar (el builder devuelve un
        //    asiento vacío, ver motivosSinAsiento()): no se cuentan como pendientes, o el aviso los
        //    reclamaría en cada apertura sin que se pueda generar nada. Si luego se les agrega un
        //    cobro, vuelven a aparecer solos. Uno con cobro y forma inexistente sí sigue (es un error).
        $trabajos[] = [
            'sql'    => "SELECT id FROM ingresos_cabecera WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL AND UPPER(TRIM(COALESCE(estado, ''))) NOT IN ('ANULADO', 'EN_REVISION')"
                      . " AND EXISTS (SELECT 1 FROM ingresos_pagos ipv WHERE ipv.id_ingreso = ingresos_cabecera.id AND ipv.monto > 0)"
                      . $excMig('ingresos', 'ingresos_cabecera.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\IngresoService(
                    new \App\repositories\modulos\IngresoRepository(),
                    new \App\Rules\modulos\IngresoRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'ingresos',
            'nombre' => 'Ingresos',
            'dondeConfigurar' => 'Configuración Contable (Ingresos/Egresos y Cobros/Pagos)',
            'tablaVerif' => 'ingresos_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['numero_ingreso'],
        ];

        // 7. Egresos (pagos): contrapartida del concepto + formas de pago. Los que pagan
        //    un rol MENSUAL SÍ generan su propio asiento (a partir de este cambio):
        //    cancelan la cuenta "Sueldos por Pagar" que RolAsientoService acreditó al
        //    contabilizar el rol (base devengado) — ver
        //    AsientoBuilderService::generarAsientoEgreso(). Ya no se duplica el gasto
        //    porque el rol ya no acredita Bancos directamente, solo el pasivo.
        //    Igual que Ingresos: sin un pago vigente con monto > 0 (p. ej. todos los cheques
        //    anulados) no hay valor que contabilizar y no se cuenta como pendiente.
        $trabajos[] = [
            'sql'    => "SELECT id FROM egresos_cabecera WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL AND UPPER(TRIM(COALESCE(estado, ''))) NOT IN ('ANULADO', 'EN_REVISION')"
                      . " AND EXISTS (SELECT 1 FROM egresos_pagos epv WHERE epv.id_egreso = egresos_cabecera.id AND epv.eliminado = false"
                      . " AND COALESCE(epv.estado_cheque, 'vigente') <> 'anulado' AND epv.monto > 0)"
                      . $excMig('egresos', 'egresos_cabecera.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\EgresoService(
                    new \App\repositories\modulos\EgresoRepository(),
                    new \App\Rules\modulos\EgresoRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'egresos',
            'nombre' => 'Egresos',
            'dondeConfigurar' => 'Configuración Contable (Ingresos/Egresos y Cobros/Pagos)',
            'tablaVerif' => 'egresos_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['numero_egreso'],
        ];

        // 7b. Consignaciones en Ventas (reclasificación de inventario a costo).
        //     Se generan las que tengan las cuentas configuradas; el resto se avisa abajo.
        $trabajos[] = [
            // Comparación normalizada (antes era `estado <> 'Anulada'`, sensible a mayúsculas):
            // una consignación guardada como 'ANULADA' o 'anulada' —caso típico de los
            // documentos migrados— se colaba y se le generaba el asiento.
            'sql'    => "SELECT id FROM consignaciones_ventas WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL AND UPPER(TRIM(COALESCE(estado, ''))) <> 'ANULADA'" . $excMig('consignaciones', 'consignaciones_ventas.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\ConsignacionVentaService(
                    new \App\repositories\modulos\ConsignacionVentaRepository(),
                    new \App\Rules\modulos\ConsignacionVentaRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'consignaciones',
            'nombre' => 'Consignaciones en Ventas',
            'dondeConfigurar' => 'Configuración Contable (Consignaciones en Ventas)',
            'tablaVerif' => 'consignaciones_ventas',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['serie', 'secuencial'],
        ];

        // 7c. Retornos de Consignaciones en Ventas (devolución del cliente: entrada de inventario).
        //     Solo los 'Emitida' tienen impacto contable (Borrador/Anulada no se contabilizan).
        $trabajos[] = [
            // El $excMig por 'retornos_cv' se mantiene por si algún día el migrador registra esa
            // entidad, pero hoy no excluye nada: quien de verdad filtra los retornos migrados es
            // $excMigConsig, que mira la consignación de origen.
            'sql'    => "SELECT id FROM retornos_cv WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL AND estado = 'Emitida'"
                        . $excMig('retornos_cv', 'retornos_cv.id')
                        . $excMigConsig('retornos_cv_detalles', 'id_retorno', 'retornos_cv.id')
                        . $conMadreContab('retornos_cv_detalles', 'id_retorno', 'retornos_cv.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\RetornoCvService(
                    new \App\repositories\modulos\RetornoCvRepository(),
                    new \App\Rules\modulos\RetornoCvRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'retornos_cv',
            'nombre' => 'Retornos de Consignaciones',
            'dondeConfigurar' => 'Configuración Contable (Retornos de Consignaciones)',
            'tablaVerif' => 'retornos_cv',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['serie', 'secuencial'],
        ];

        // 7c-bis. Cambios de productos (devuelve/entrega): asiento a costo del inventario movido.
        //         Solo los 'Emitida' tienen impacto contable (Borrador/Anulada no se contabilizan).
        //         Los migrados tampoco: el sistema anterior no contabilizaba consignaciones ni cambios.
        $trabajos[] = [
            'sql'    => "SELECT id FROM cambios_producto_cv WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL AND estado = 'Emitida'"
                        . $excMig('cambios_producto', 'cambios_producto_cv.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\CambioProductoCvService(
                    new \App\repositories\modulos\CambioProductoCvRepository(),
                    new \App\Rules\modulos\CambioProductoCvRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'cambios_producto_cv',
            'nombre' => 'Cambios de Productos',
            'dondeConfigurar' => 'Configuración Contable (Cambios de productos)',
            'tablaVerif' => 'cambios_producto_cv',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['serie', 'secuencial'],
        ];

        // 7c-ter. Ajustes de inventario del módulo Inventario: una fila del kardex = un asiento.
        //         Solo los marcados (contabiliza_ajuste, desde el 08-10-2026) y con costo. Sin las
        //         columnas (SQL 20261008 pendiente) no se agrega el trabajo, para no mostrar un
        //         aviso de "revise la migración" en Estados Financieros.
        if ((new \App\repositories\modulos\InventarioRepository())->tieneColumnasAjusteContable()) {
            $trabajos[] = [
                'sql'    => "SELECT id FROM inventario_kardex
                             WHERE id_empresa = ? AND eliminado = false AND contabiliza_ajuste = true
                               AND id_asiento_contable IS NULL AND referencia_tipo = 'ajuste_manual'
                               AND ABS(COALESCE(costo_total, 0)) >= 0.005",
                'params' => [$idEmpresa],
                'factory' => function() {
                    return new \App\Services\modulos\AjusteInventarioAsientoService();
                },
                'clave'  => 'ajustes_inventario',
                'nombre' => 'Ajustes de Inventario',
                'dondeConfigurar' => 'Configuración Contable (Ajustes de Inventario)',
                'tablaVerif' => 'inventario_kardex',
                'colAsiento' => 'id_asiento_contable',
                'colsDoc' => [], // sin número propio: el aviso los muestra como "#id" del movimiento
            ];
        }

        // 7c-quater. Órdenes de producción CERRADAS sin su asiento de cierre o con algún consumo
        //            sin asiento (ProduccionAsientoService arma los que falten). Las abiertas se
        //            contabilizan en cada consumo. Sin las tablas (SQL 2026-11-03 pendiente) no se
        //            agrega el trabajo; una empresa que no usa Producción no tiene filas.
        if ((new \App\repositories\modulos\ProduccionConfiguracionRepository())->instalado()) {
            $trabajos[] = [
                'sql'    => "SELECT o.id FROM produccion_ordenes o
                             WHERE o.id_empresa = ? AND o.eliminado = false AND o.estado = 'cerrada'
                               AND (o.id_asiento_cierre IS NULL
                                    OR EXISTS (SELECT 1 FROM produccion_ordenes_movimientos m
                                                WHERE m.id_orden = o.id AND m.eliminado = false
                                                  AND m.tipo = 'consumo' AND m.id_asiento IS NULL))",
                'params' => [$idEmpresa],
                'factory' => function() {
                    return new \App\Services\modulos\ProduccionAsientoService();
                },
                'clave'  => 'produccion',
                'nombre' => 'Producción',
                'dondeConfigurar' => 'Configuración Contable (Producción)',
                'tablaVerif' => 'produccion_ordenes',
                'colAsiento' => 'id_asiento_cierre',
                'colsDoc' => ['numero'],
            ];
        }

        // 7d. Facturación de Consignaciones (asiento INVERSO del reingreso de inventario).
        //     Solo las ya 'facturada' lo tienen; el enlace es id_asiento_reingreso (no id_asiento_contable).
        $trabajos[] = [
            // Igual que en Retornos: el reingreso es el asiento inverso de la consignación, así que
            // si la consignación de origen está excluida por migrada, su facturación también.
            // Los registros que genera un cambio de productos no tienen reingreso: su asiento es el del cambio.
            'sql'    => "SELECT id FROM consignaciones_facturas WHERE id_empresa = ? AND eliminado = false AND id_asiento_reingreso IS NULL AND estado = 'facturada'"
                        . \App\repositories\modulos\CambioProductoCvRepository::sqlNoEsRegistroDeCambio('consignaciones_facturas')
                        . $excMigConsig('consignaciones_facturas_detalles', 'id_consignacion_factura', 'consignaciones_facturas.id')
                        . $conMadreContab('consignaciones_facturas_detalles', 'id_consignacion_factura', 'consignaciones_facturas.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\ConsignacionFacturaService(
                    new \App\repositories\modulos\ConsignacionFacturaRepository(),
                    new \App\Rules\modulos\ConsignacionFacturaRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'facturacion_cv',
            'nombre' => 'Facturación de Consignaciones',
            'dondeConfigurar' => 'Configuración Contable (Consignaciones en Ventas)',
            'tablaVerif' => 'consignaciones_facturas',
            'colAsiento' => 'id_asiento_reingreso',
            'colsDoc' => ['numero_factura'],
        ];

        // 8. Roles de Pago (Nómina): solo el rol MENSUAL contabiliza (las quincenas/
        //    semanas se netean en el mensual, ver RolCalculoService). Base DEVENGADO:
        //    se contabiliza en cuanto está 'generado' (no espera a que se pague) — y
        //    se REGENERA (edita el mismo asiento, no lo duplica) cada vez que el rol
        //    se recalcula después de contabilizado y queda más nuevo que su asiento
        //    (rol_cabecera.updated_at > asiento.updated_at). 'anulado' queda fuera.
        //    Los roles que INSERTÓ la migración quedan fuera: su contabilidad es el asiento
        //    ROL_PAGOS del diario viejo (modulo_origen = 'migracion'); generarles uno propio
        //    duplicaba la nómina del mes (asiento general migrado + uno por empleado nuevo).
        //    No se usa $excMig: su segunda condición lee "alias.id_asiento_contable" y en
        //    rol_cabecera la columna es id_asiento. RolAsientoService repite la validación.
        $excMigRol = '';
        try {
            if (Database::getConnection()->query("SELECT to_regclass('public.migracion_mysql_map')")->fetchColumn()) {
                $excMigRol = " AND NOT EXISTS (SELECT 1 FROM migracion_mysql_map mm WHERE mm.entidad = 'roles_pago' AND mm.id_destino = rc2.id AND mm.vinculado IS NOT TRUE) ";
            }
        } catch (\Throwable $e) {
            $excMigRol = '';
        }
        //    Tampoco se genera el PRIMER asiento de un rol cuyo mes ya tiene asiento de nómina
        //    migrado (el diario viejo no lo enlaza a ningún rol: se reconoce por período). Mismo
        //    criterio que RolAsientoService::persistir(); aquí evita que salga como aviso en cada
        //    sincronización.
        $excMigRol .= " AND NOT (rc2.id_asiento IS NULL AND EXISTS (
                            SELECT 1 FROM asientos_contables_cabecera am
                             WHERE am.id_empresa = rc2.id_empresa AND am.eliminado = false AND am.estado <> 'anulado'
                               AND am.modulo_origen = 'migracion' AND am.tipo_comprobante = 'nomina'
                               AND am.fecha_asiento >= make_date(rc2.periodo_anio, rc2.periodo_mes, 1)
                               AND am.fecha_asiento <  make_date(rc2.periodo_anio, rc2.periodo_mes, 1) + INTERVAL '1 month')) ";
        $trabajos[] = [
            'sql'    => "SELECT rc2.id FROM rol_cabecera rc2
                         LEFT JOIN asientos_contables_cabecera ac2 ON ac2.id = rc2.id_asiento
                         WHERE rc2.id_empresa = ? AND rc2.eliminado = false
                           AND rc2.tipo_rol = 'MENSUAL' AND rc2.estado IN ('generado', 'pagado', 'contabilizado')
                           AND (rc2.id_asiento IS NULL OR ac2.updated_at < rc2.updated_at)" . $excMigRol,
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\RolAsientoService(
                    new \App\repositories\modulos\RolPagoRepository(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'roles_pago',
            'nombre' => 'Roles de Pago',
            'dondeConfigurar' => 'Asientos Programados (tipo «Nómina»)',
            'tablaVerif' => 'rol_cabecera',
            'colAsiento' => 'id_asiento',
            'colsDoc' => ['periodo_mes', 'periodo_anio'],
        ];

        // 9. Importaciones (nacionalizadas/cerradas): registra crédito de IVA/ISD e inventario
        //    nacionalizado. 'borrador'/'registrada' no generan asiento (no tocan inventario
        //    todavía), por eso se filtran aquí igual que ImportacionesService::procesarInventario().
        $trabajos[] = [
            'sql'    => "SELECT id FROM importaciones_cabecera WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL AND estado IN ('nacionalizada', 'cerrada')" . $excMig('importaciones', 'importaciones_cabecera.id'),
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\ImportacionesService();
            },
            'clave'  => 'importaciones',
            'nombre' => 'Importaciones',
            'dondeConfigurar' => 'Configuración Contable (tipo de asiento «Importaciones»)',
            'tablaVerif' => 'importaciones_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['establecimiento', 'punto_emision', 'secuencial'],
        ];

        // 10. Conciliación de Tarjetas: el asiento del depósito (banco + comisión + retenciones
        //     contra la cuenta puente) se genera al cerrar; si en ese momento faltaba una cuenta
        //     o el período estaba cerrado, la conciliación queda cerrada sin asiento y se completa aquí.
        $trabajos[] = [
            'sql'    => "SELECT id FROM conciliacion_tarjetas_cabecera WHERE id_empresa = ? AND eliminado = false AND estado = 'cerrada' AND id_asiento_contable IS NULL",
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\ConciliacionTarjetasService(
                    new \App\repositories\modulos\ConciliacionTarjetasRepository(),
                    new \App\Rules\modulos\ConciliacionTarjetasRules(),
                    new \App\Services\modulos\ConciliacionTarjetasImportService(),
                    new \App\Services\modulos\ConciliacionTarjetasMatchService(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'conciliacion_tarjetas',
            'nombre' => 'Conciliación de Tarjetas',
            'dondeConfigurar' => 'Formas de Cobro (cuenta puente y banco) y la pestaña «Configuración» de la conciliación',
            'tablaVerif' => 'conciliacion_tarjetas_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['numero'],
        ];

        // 11. Notas de Débito de venta: el asiento se genera al autorizarse en el SRI.
        $trabajos[] = [
            'sql'    => "SELECT id FROM nota_debito_cabecera WHERE id_empresa = ? AND eliminado = false AND estado = 'autorizado' AND id_asiento_contable IS NULL",
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\NotaDebitoService(
                    new \App\repositories\modulos\NotaDebitoRepository(),
                    new \App\Rules\modulos\NotaDebitoRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'notas_debito',
            'nombre' => 'Notas de Débito',
            'dondeConfigurar' => 'Configuración Contable (Facturas de Venta)',
            'tablaVerif' => 'nota_debito_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['establecimiento', 'punto_emision', 'secuencial'],
        ];

        // 12. Facturas de Reembolso: asiento «cuenta puente» al autorizarse en el SRI.
        $trabajos[] = [
            'sql'    => "SELECT id FROM factura_reembolso_cabecera WHERE id_empresa = ? AND eliminado = false AND estado = 'autorizado' AND id_asiento_contable IS NULL",
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\FacturaReembolsoService(
                    new \App\repositories\modulos\FacturaReembolsoRepository(),
                    new \App\Rules\modulos\FacturaReembolsoRules(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'factura_reembolso',
            'nombre' => 'Facturas de Reembolso',
            'dondeConfigurar' => 'Configuración Contable (Factura de Reembolso)',
            'tablaVerif' => 'factura_reembolso_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['establecimiento', 'punto_emision', 'secuencial'],
        ];

        // 13. Traspasos de fondos entre formas de cobro/pago.
        $trabajos[] = [
            'sql'    => "SELECT id FROM traspasos_cabecera WHERE id_empresa = ? AND eliminado = false AND id_asiento_contable IS NULL AND UPPER(TRIM(COALESCE(estado, ''))) <> 'ANULADO'",
            'params' => [$idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\TraspasoService(
                    new \App\repositories\modulos\TraspasoRepository(),
                    new \App\Rules\modulos\TraspasoRules(),
                    new \App\repositories\modulos\FormaPagoRepository(),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'traspasos',
            'nombre' => 'Traspasos',
            'dondeConfigurar' => 'Configuración Contable (Cobros y Pagos)',
            'tablaVerif' => 'traspasos_cabecera',
            'colAsiento' => 'id_asiento_contable',
            'colsDoc' => ['numero_traspaso'],
        ];

        // 13b. Cobro de cheques posfechados: los que ya tienen Fecha Banco en Control Bancario y
        //      cuyo ingreso/egreso usa la cuenta puente, sin asiento de cobro (p. ej. si al poner
        //      la fecha faltaba la cuenta de la forma). Ver ChequePosfechadoService.
        $trabajos[] = [
            'sql'    => \App\repositories\modulos\ChequePosfechadoRepository::sqlPendientesDeCobro(),
            'params' => [$idEmpresa, $idEmpresa],
            'factory' => function() {
                return new \App\Services\modulos\ChequePosfechadoService();
            },
            'clave'  => 'cobros_cheques',
            'nombre' => 'Cobro de cheques posfechados',
            'dondeConfigurar' => 'Configuración Contable (Cobros y Pagos)',
            'tablaVerif' => 'control_bancario_movimientos',
            'colAsiento' => 'id_asiento_cobro',
            'colsDoc' => ['numero_cheque'],
        ];

        // 14. Activos Fijos: asiento de ALTA de los activos manuales (los de una compra ya
        //     quedaron contabilizados por la compra). La depreciación no entra aquí: el lote
        //     mensual se contabiliza en la misma transacción o no se crea.
        $trabajos[] = [
            'sql'    => "SELECT id FROM activos_fijos WHERE id_empresa = ? AND eliminado = false AND origen = 'manual' AND id_asiento_alta IS NULL AND valor_adquisicion > 0",
            'params' => [$idEmpresa],
            'factory' => function() {
                $repo    = new \App\repositories\modulos\ActivoFijoRepository();
                $catRepo = new \App\repositories\modulos\ActivoFijoCategoriaRepository();
                return new \App\Services\modulos\ActivoFijoService(
                    $repo,
                    $catRepo,
                    new \App\repositories\modulos\ActivoFijoLoteRepository(),
                    new \App\repositories\modulos\ComprasRepository(),
                    new \App\Rules\modulos\ActivoFijoRules($repo, $catRepo),
                    new \App\Services\LogSistemaService()
                );
            },
            'clave'  => 'activos_fijos_alta',
            'nombre' => 'Activos Fijos (alta)',
            'dondeConfigurar' => 'el propio activo o Configuración Contable (Activos Fijos - Alta)',
            'tablaVerif' => 'activos_fijos',
            'colAsiento' => 'id_asiento_alta',
            'colsDoc' => ['codigo', 'nombre'],
        ];

        // Documentos con fecha en un período contable CERRADO: no se generan ni se cuentan como
        // pendientes (el período cerrado ya prohíbe tocar sus documentos; su asiento fallaría igual
        // con «período cerrado»). Es la forma de que una empresa migrada deje fuera los años que no
        // va a contabilizar: cerrarlos en Períodos Contables. Reabrir el período los devuelve.
        // Se aplica aquí, igual que el interruptor de abajo, para que el conteo, la generación
        // manual y la automática miren los mismos documentos. 'sqlBase' guarda la consulta sin
        // este filtro para el aviso informativo (informarPeriodosCerrados()).
        foreach ($trabajos as &$t) {
            $t['sqlBase'] = $t['sql'];
            $t['sql'] = $this->excluirPeriodosCerrados($t);
        }
        unset($t);

        // Módulos que la empresa apagó en «Módulos que contabilizan»: no se generan ni se cuentan
        // como pendientes (el aviso de Estados Financieros / Balance no debe reclamarlos). Filtrar
        // aquí cubre de una vez sincronizar(), ejecutarPaso(), contarPasos(), contarPendientes()
        // y getTrabajoPorClave(), que comparten esta lista.
        $interruptor = ContabilidadInterruptorService::crear();
        return array_values(array_filter(
            $trabajos,
            static fn(array $t): bool => $interruptor->contabiliza($idEmpresa, (string) ($t['clave'] ?? ''))
        ));
    }

    /**
     * Revisa la configuración contable de Ingresos/Egresos y Cobros/Pagos y genera un aviso
     * si hay conceptos (opciones) o formas activas sin cuenta contable asignada.
     */
    private function verificarConfiguracionCuentas(\PDO $db, int $idEmpresa): void
    {
        $programadoRepo = new \App\repositories\modulos\AsientoProgramadoRepository();

        // Conceptos y formas de cobro/pago solo los usan Ingresos y Egresos: si la empresa apagó
        // ambos módulos, que les falte la cuenta no impide nada y no se avisa.
        $interruptor = ContabilidadInterruptorService::crear();
        $tesoreria   = $interruptor->contabiliza($idEmpresa, 'ingresos') || $interruptor->contabiliza($idEmpresa, 'egresos');

        // Conceptos (opciones de Ingreso/Egreso) sin cuenta contable que ya USAN ingresos/egresos
        // vigentes (OpcionIngresoEgresoRepository::getUsadosSinCuenta()): uno que nadie usa no deja
        // ningún asiento pendiente. Precisiones para no dar un aviso falso:
        //  1. La cuenta vive en DOS sitios y el resto del sistema la lee con
        //     COALESCE(asientos_programados.id_cuenta, o.id_cuenta_contable) — ver
        //     AsientoProgramadoRepository::getReglasOpcionesIngresoEgreso(). Mirar solo la columna
        //     del módulo daba por "sin configurar" toda regla creada por siembra del plan modelo o
        //     por la importación de configuración contable, que solo escribe en asientos_programados.
        //  2. Los conceptos con cuenta OFICIAL por comportamiento (COMPRA, LIQUIDACION,
        //     FACTURA_VENTA, RECIBO_VENTA, ROL) nunca tienen cuenta propia A PROPÓSITO: la toman
        //     de la configuración de su módulo vía getCuentaOficialPorComportamiento(). Configuración
        //     Contable ni siquiera los muestra, así que no se avisan.
        //  3. Activos → se configuran en Configuración Contable. Inactivos → ahí no aparecen: se
        //     manda al módulo Opciones de Ingreso/Egreso, que permite editarlos inactivos.
        try {
            $activos = $inactivos = [];
            if ($tesoreria) {
                foreach ((new \App\repositories\modulos\OpcionIngresoEgresoRepository())->getUsadosSinCuenta($idEmpresa) as $opcion) {
                    if ($programadoRepo->tieneCuentaOficialPorComportamiento((string) ($opcion['comportamiento'] ?? ''))) {
                        continue; // su cuenta se configura en el módulo, no aquí
                    }
                    if ($opcion['activo']) {
                        $activos[] = $opcion['nombre'];
                    } else {
                        $inactivos[] = $opcion['nombre'];
                    }
                }
            }
            $lista = function (array $nombres): string {
                $nombres = array_values(array_unique($nombres));
                $n = count($nombres);
                return implode(', ', array_slice($nombres, 0, 5)) . ($n > 5 ? ' y ' . ($n - 5) . ' más' : '');
            };
            if ($activos) {
                $this->warnings[] = 'Hay ' . count(array_unique($activos)) . ' concepto(s) de Ingresos/Egresos sin cuenta contable asignada que ya se usan en documentos ('
                    . $lista($activos) . '). Configúrelos en Configuración Contable (tipo de asiento «Ingresos y Egresos»).';
            }
            if ($inactivos) {
                $this->warnings[] = 'Hay ' . count(array_unique($inactivos)) . ' concepto(s) de Ingresos/Egresos INACTIVO(S) sin cuenta contable que ya se usan en documentos ('
                    . $lista($inactivos) . '). Por estar inactivos no aparecen en Configuración Contable: asígneles la cuenta en '
                    . 'Opciones de Ingreso/Egreso (editar el concepto → Cuenta contable).';
            }
        } catch (\Throwable $e) {
            // Tabla inexistente (migración pendiente): omitir sin romper.
        }

        // Reglas cuya cuenta contradice la naturaleza del concepto (p. ej. la cuenta de Ventas
        // puesta en "Cuenta por cobrar"). No basta con que la pantalla lo impida hoy: una regla
        // grabada antes de esa validación, o importada del sistema viejo, sigue viva — y aquí se
        // van a generar asientos en masa con ella. Vale más avisarlo ANTES de contabilizar miles
        // de documentos que descubrirlo revisando el balance (caso real: empresas 1 y 37, ver
        // database/diagnosticos/20260819_cxc_ventas_cuenta_incorrecta.sql).
        try {
            $st = $db->prepare(
                "SELECT at.referencia AS concepto, at.tipo_cuenta, ap.tipo_referencia,
                        pc.codigo AS cuenta_codigo, pc.nombre AS cuenta_nombre
                   FROM asientos_programados ap
                   JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo
                   JOIN plan_cuentas pc  ON pc.id = ap.id_cuenta
                  WHERE ap.id_empresa = ? AND ap.eliminado = false
                    AND COALESCE(TRIM(at.tipo_cuenta), '') <> ''
                  ORDER BY at.referencia"
            );
            $st->execute([$idEmpresa]);
            $incompatibles = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $regla) {
                if (\App\Services\modulos\AsientoProgramadoService::cuentaCompatible($regla['tipo_cuenta'], $regla['cuenta_codigo'])) {
                    continue;
                }
                $nivel = in_array($regla['tipo_referencia'], ['asientos tipo', ''], true) || str_contains((string) $regla['tipo_referencia'], '_')
                    ? 'General'
                    : ucfirst((string) $regla['tipo_referencia']);
                $incompatibles[] = sprintf(
                    '«%s» (%s) → %s %s, que es de tipo distinto a: %s',
                    $regla['concepto'], $nivel, $regla['cuenta_codigo'], $regla['cuenta_nombre'],
                    str_replace(',', ', ', (string) $regla['tipo_cuenta'])
                );
            }
            if (!empty($incompatibles)) {
                $this->warnings[] = 'Hay ' . count($incompatibles) . ' cuenta(s) configurada(s) con una naturaleza que no corresponde al concepto. '
                    . 'Los asientos que se generen las usarán tal cual: corríjalas en Configuración Contable antes de continuar. '
                    . implode(' · ', array_slice($incompatibles, 0, 5))
                    . (count($incompatibles) > 5 ? ' · y ' . (count($incompatibles) - 5) . ' más.' : '');
            }
        } catch (\Throwable $e) {
            // Catálogo o columnas aún sin migrar: omitir sin romper la sincronización.
        }

        // Formas de Cobro/Pago sin cuenta contable: solo las USADAS en documentos que se contabilizan
        // (ver FormaPagoRepository::getUsadasSinCuenta()); una que ningún documento usa no deja
        // ningún asiento pendiente. Activas → Configuración Contable. Inactivas → no aparecen ahí,
        // así que se manda al módulo Formas de Cobros y Pagos (permite editarlas inactivas).
        try {
            $formas = $tesoreria
                ? (new \App\repositories\modulos\FormaPagoRepository())->getUsadasSinCuenta($idEmpresa)
                : [];
            $lista = function (array $nombres): string {
                $n = count($nombres);
                return implode(', ', array_slice($nombres, 0, 5)) . ($n > 5 ? ' y ' . ($n - 5) . ' más' : '');
            };
            $activas   = array_values(array_unique(array_column(array_filter($formas, fn($f) => $f['activo']), 'nombre')));
            $inactivas = array_values(array_unique(array_column(array_filter($formas, fn($f) => !$f['activo']), 'nombre')));
            if ($activas) {
                $this->warnings[] = 'Hay ' . count($activas) . ' forma(s) de Cobro/Pago sin cuenta contable asignada ('
                    . $lista($activas) . '). Configúrelas en Configuración Contable (tipo de asiento «Cobros y Pagos»).';
            }
            if ($inactivas) {
                $this->warnings[] = 'Hay ' . count($inactivas) . ' forma(s) de Cobro/Pago INACTIVA(S) sin cuenta contable que ya se usan en documentos ('
                    . $lista($inactivas) . '). Por estar inactivas no aparecen en Configuración Contable: asígneles la cuenta en '
                    . 'Formas de Cobros y Pagos (editar la forma → Cuenta Contable).';
            }
        } catch (\Throwable $e) {
            // Tabla inexistente (migración pendiente): omitir sin romper.
        }

        // Productos/servicios sin la categoría (o marca) con la que se contabiliza el asiento: si un
        // tipo de asiento tiene reglas por categoría/marca, todo producto debe tenerla asignada —
        // lo que falta ahí es ASIGNARLA en Productos, no una cuenta (ver getProductosSinClasificacion()).
        // Después, los que SÍ la tienen pero su categoría/marca no tiene la cuenta y no hay General
        // (getProductosSinCuentaVentas()): esos sí bloquean sus facturas por falta de cuenta.
        try {
            $lista = function (array $items, int $total): string {
                $nombres = array_map(fn($p) => $p['nombre'], array_slice($items, 0, 5));
                return implode(', ', $nombres) . ($total > 5 ? ' y ' . ($total - 5) . ' más' : '');
            };
            $tiposProducto = [
                'ventas_factura'        => ['facturas_venta', 'Ventas con Factura'],
                'recibos_venta'         => ['recibos_venta', 'Recibos de Venta'],
                'adquisiciones_compras' => ['compras', 'Compras'],
            ];
            $faltaClasif = ['categoria' => false, 'marca' => false]; // en Ventas con Factura
            foreach ($tiposProducto as $tipo => [$clave, $nombreTipo]) {
                if (!$interruptor->contabiliza($idEmpresa, $clave)) continue;
                $sc = $programadoRepo->getProductosSinClasificacion($idEmpresa, $tipo, 100);
                foreach (['categoria' => ['categorías', 'categoría'], 'marca' => ['marcas', 'marca']] as $dim => [$plural, $singular]) {
                    $d = $sc[$dim] ?? null;
                    if (!$d || !$d['total']) continue;
                    if ($tipo === 'ventas_factura') $faltaClasif[$dim] = true;
                    $this->warnings[] = "{$nombreTipo} se contabiliza por {$plural}, pero hay {$d['total']} producto(s)/servicio(s) sin {$singular} asignada ("
                        . $lista($d['items'], $d['total']) . "). Asígnesela en Productos (editar el producto → "
                        . ucfirst($singular) . "): mientras no la tengan no usan las cuentas de su {$singular} "
                        . '(toman la cuenta General o, si no la hay, su documento no genera asiento).';
                }
            }
            if ($interruptor->contabiliza($idEmpresa, 'facturas_venta')) {
                // Los que ya salieron arriba por no tener categoría/marca no se repiten aquí.
                $productos = array_values(array_filter(
                    $programadoRepo->getProductosSinCuentaVentas($idEmpresa, 100),
                    fn($p) => !(($faltaClasif['categoria'] && $p['sin_categoria']) || ($faltaClasif['marca'] && $p['sin_marca']))
                ));
                if ($productos) {
                    $nombres = array_map(fn($p) => $p['nombre'] . ' → falta: ' . $p['faltan'], array_slice($productos, 0, 5));
                    $n = count($productos);
                    $this->warnings[] = "Hay {$n} producto(s)/servicio(s) cuya categoría, marca o tipo de producción no tiene la cuenta de Ventas con Factura "
                        . '(y no hay cuenta General): sus facturas no generarán asiento. ' . implode(' · ', $nombres)
                        . ($n > 5 ? ' · y ' . ($n - 5) . ' más' : '') . '. '
                        . 'Configure la cuenta en Configuración Contable (Ventas con Factura) en la regla de su categoría, marca o tipo de producción.';
                }
            }
        } catch (\Throwable $e) {
            // Catálogo sin migrar: omitir sin romper la sincronización.
        }
    }

    /**
     * Avisa, documento por documento y con el MOTIVO real, cuándo el costo de venta sigue
     * pendiente — leyendo ventas_costeo_seguimiento (escrita por AsientoBuilderService con el
     * resultado real de la cascada completa) en vez de reconstruir la heurística de cuentas.
     */
    private function verificarCosteoVentasPendiente(\PDO $db, int $idEmpresa): void
    {
        try {
            // Los documentos con fecha en un período cerrado no se regeneran (ver
            // excluirPeriodosCerrados()), así que su costo pendiente tampoco se reclama.
            $cerrado = fn(string $tabla): string => "EXISTS (SELECT 1 FROM {$tabla} _d WHERE _d.id = cs.id_documento AND "
                . self::sqlEnPeriodoCerrado('_d.fecha_emision') . ")";
            $sql = "SELECT cs.tipo_documento, cs.motivo_pendiente, COUNT(*) AS total
                    FROM ventas_costeo_seguimiento cs
                    WHERE cs.id_empresa = ? AND cs.eliminado = false
                      AND cs.requiere_costo = true AND cs.costo_generado = false
                      AND NOT CASE cs.tipo_documento
                                WHEN 'factura_venta'      THEN " . $cerrado('ventas_cabecera') . "
                                WHEN 'recibo_venta'       THEN " . $cerrado('recibos_venta_cabecera') . "
                                WHEN 'nota_credito_venta' THEN " . $cerrado('notas_credito_cabecera') . "
                                ELSE false
                              END
                    GROUP BY cs.tipo_documento, cs.motivo_pendiente
                    ORDER BY cs.tipo_documento";
            $st = $db->prepare($sql);
            $st->execute([$idEmpresa]);
            $rows = $st->fetchAll(\PDO::FETCH_ASSOC);
            if (empty($rows)) {
                return;
            }

            $nombres = [
                'factura_venta'      => 'factura(s) de venta',
                'recibo_venta'       => 'recibo(s) de venta',
                'nota_credito_venta' => 'nota(s) de crédito',
            ];
            // Documentos de un módulo que la empresa no contabiliza: su costo pendiente no se avisa.
            $interruptor = ContabilidadInterruptorService::crear();
            $clavePorTipo = [
                'factura_venta'      => 'facturas_venta',
                'recibo_venta'       => 'recibos_venta',
                'nota_credito_venta' => 'notas_credito',
            ];
            $rows = array_filter(
                $rows,
                static fn(array $r): bool => !isset($clavePorTipo[$r['tipo_documento']])
                    || $interruptor->contabiliza($idEmpresa, $clavePorTipo[$r['tipo_documento']])
            );

            $motivos = [
                'cuenta_no_configurada'         =>'falta configurar la cuenta de Costo de Ventas y/o Inventario (a nivel General, o por Cliente/Producto/Categoría/Marca)',
                'bloque_incompleto_descuadrado' => 'hay productos con solo una de las dos cuentas del costo (Costo de Ventas o Inventario) en su regla por producto/categoría/marca y sin la otra en la General',
            ];

            foreach ($rows as $row) {
                $tipo   = $nombres[$row['tipo_documento']] ?? $row['tipo_documento'];
                $motivo = $motivos[$row['motivo_pendiente']] ?? 'revise la configuración de cuentas';
                $this->warnings[] = "Hay {$row['total']} {$tipo} con costo de venta sin contabilizar: {$motivo}. "
                    . "Al corregirlo, se completará automáticamente la próxima vez que abra esta pantalla.";
            }
        } catch (\Throwable $e) {
            // Tabla inexistente (migración pendiente): omitir sin romper.
        }
    }

    /**
     * Subconsulta que devuelve los id_cuenta configurados para el concepto de Consignaciones
     * cuyo asiento_tipo (código o referencia) contiene la palabra clave dada (p. ej. 'CONSIGNACION').
     * Lleva un parámetro posicional (?) que debe enlazarse a id_empresa.
     */
    private function sqlCuentaConsignacionPorPalabra(string $palabra): string
    {
        $kw = strtoupper(preg_replace('/[^A-Za-z]/', '', $palabra));
        return "SELECT ap.id_cuenta
                FROM asientos_tipo at
                JOIN asientos_programados ap
                  ON ap.id_asiento_tipo = at.id
                 AND ap.id_empresa = ?
                 AND ap.id_referencia = at.id
                 AND (ap.tipo_referencia = 'asientos tipo' OR ap.tipo_referencia = at.tipo_asiento)
                 AND ap.eliminado = false
                WHERE at.tipo_asiento = 'consignacion_venta' AND at.eliminado = false
                  AND ap.id_cuenta IS NOT NULL
                  AND (UPPER(COALESCE(at.codigo, '')) LIKE '%{$kw}%'
                       OR UPPER(COALESCE(at.referencia, '')) LIKE '%{$kw}%')";
    }

    /**
     * Avisa si hay consignaciones en venta con costo en el Kardex (costo_total > 0) cuyo asiento
     * de reclasificación no se puede generar porque falta configurar la cuenta «Mercadería en
     * Consignación» en el tipo de asiento «Consignaciones en Ventas». No se reprocesan aquí:
     * solo se cuentan para avisar. Al configurar la cuenta se generarán automáticamente.
     */
    private function verificarConsignacionesPendientes(\PDO $db, int $idEmpresa): void
    {
        // La empresa decidió no contabilizar consignaciones: que no tengan asiento es lo esperado.
        if (!ContabilidadInterruptorService::crear()->contabiliza($idEmpresa, 'consignaciones')) {
            return;
        }
        try {
            $subMercaderia = $this->sqlCuentaConsignacionPorPalabra('CONSIGNACION');

            $sql = "SELECT COUNT(*)
                    FROM consignaciones_ventas cv
                    WHERE cv.id_empresa = ?
                      AND cv.eliminado = false
                      AND cv.estado <> 'Anulada'
                      AND cv.id_asiento_contable IS NULL
                      AND NOT " . \App\repositories\modulos\PeriodosContablesRepository::sqlEnPeriodoCerrado('cv.fecha_emision', 'cv.id_empresa') . "
                      AND EXISTS (SELECT 1 FROM inventario_kardex k
                                  WHERE k.referencia_tipo = 'CONSIGNACION_VENTA'
                                    AND k.referencia_id   = cv.id
                                    AND k.tipo_movimiento = 'salida'
                                    AND k.eliminado       = false
                                    AND k.costo_total      > 0)
                      AND NOT EXISTS ($subMercaderia)";
            $st = $db->prepare($sql);
            $st->execute([$idEmpresa, $idEmpresa]);
            $n = (int) $st->fetchColumn();
            if ($n > 0) {
                $this->warnings[] = "Hay {$n} consignación(es) en venta sin asiento contable. "
                    . "Configure la cuenta «Mercadería en Consignación» (y su contrapartida de Inventario) en "
                    . "Configuración Contable (tipo de asiento «Consignaciones en Ventas»); al volver a abrir "
                    . "Estados Financieros, los asientos se generarán automáticamente.";
            }
        } catch (\Throwable $e) {
            // Tabla/columna inexistente (migración pendiente): omitir sin romper.
        }
    }

    /**
     * @param string|null $tablaVerif Tabla cabecera del módulo. Si se indica, tras intentar generar
     *                                se comprueba DOCUMENTO POR DOCUMENTO que realmente haya quedado
     *                                con asiento. Necesario porque varios services retornan en
     *                                silencio (sin excepción) cuando el asiento queda vacío, y sin
     *                                esto se contarían como generados.
     * @param string $colAsiento      Columna que enlaza el documento con su asiento. Casi todos usan
     *                                'id_asiento_contable'; Facturación CV usa 'id_asiento_reingreso'.
     * @param array  $colsDoc         Columna(s) de $tablaVerif que forman el número de documento visible
     *                                al usuario (ej. ['establecimiento','punto_emision','secuencial']),
     *                                para mostrar "001-001-000000123" en los avisos en vez del id interno.
     *                                Vacío = se muestra "#id" (no hay columna de número conocida).
     * @param int    $desdeId         Lotes: solo procesa los documentos con id mayor (los anteriores ya
     *                                se intentaron en una llamada previa; los que fallaron siguen sin
     *                                asiento y no deben repetirse en la misma corrida).
     * @param float|null $limiteSeg   Lotes: deja de procesar al cumplirse (siempre procesa al menos uno).
     *                                Null = todos, como en sincronizar().
     * @return array{procesados:int, total:int, quedan:int, ultimoId:int}
     */
    private function sincronizarModulo(\PDO $db, string $sql, array $params, callable $serviceFactory, string $nombreModulo, string $dondeConfigurar = 'Asientos Programados', ?string $tablaVerif = null, string $colAsiento = 'id_asiento_contable', array $colsDoc = [], string $clave = '', int $desdeId = 0, ?float $limiteSeg = null): array
    {
        $sinLote = ['procesados' => 0, 'total' => 0, 'quedan' => 0, 'ultimoId' => $desdeId];
        try {
            $st = $db->prepare($sql);
            $st->execute($params);
            $ids = $st->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\Throwable $e) {
            // Tabla o columna inexistente (p. ej. migración pendiente en producción):
            // se omite el módulo sin romper la carga de Estados Financieros / Asientos.
            $this->warnings[] = "No se pudo verificar asientos pendientes en $nombreModulo (revise la migración de la base de datos).";
            return $sinLote;
        }

        $ids = array_values(array_filter(array_map('intval', $ids), fn (int $id) => $id > $desdeId));
        sort($ids);
        if (empty($ids)) {
            return $sinLote;
        }

        $service = $serviceFactory();

        if (!method_exists($service, 'procesarAsientoContablePorSincronizacion')) {
            return $sinLote;
        }

        // Se agrupan los fallos por MOTIVO real (mensaje de la excepción) para que el aviso diga
        // qué corregir. Antes se descartaba el mensaje y siempre se culpaba a las cuentas, lo que
        // ocultaba errores reales (p. ej. de BD) detrás de un "Configure las cuentas".
        $errores    = [];
        $intentados = [];
        $inicio     = microtime(true);
        $procesados = 0;
        $ultimoId   = $desdeId;

        foreach ($ids as $id) {
            if ($limiteSeg !== null && $procesados > 0 && (microtime(true) - $inicio) >= $limiteSeg) {
                break;
            }
            $procesados++;
            $ultimoId = (int) $id;
            try {
                $service->procesarAsientoContablePorSincronizacion((int)$id);
                $intentados[] = (int) $id;
            } catch (\Throwable $e) {
                $motivo = trim($e->getMessage());
                if ($motivo === '') {
                    $motivo = 'Error no especificado (' . get_class($e) . ')';
                }
                $errores[$motivo][] = (int) $id;
            }
        }

        // Comprobación DOCUMENTO POR DOCUMENTO: varios services retornan en silencio (sin excepción)
        // cuando el asiento queda vacío —p. ej. sin reglas/cuentas configuradas el builder devuelve []
        // y FacturaVentaService hace `if (empty($detalles)) return;`—. Sin esto, esos documentos se
        // contarían como generados y el usuario no vería ningún aviso pese a quedarse sin asiento.
        $sinAsiento = [];
        if ($tablaVerif !== null && !empty($intentados)) {
            try {
                $in  = implode(',', array_map('intval', $intentados));
                $stV = $db->query("SELECT id FROM {$tablaVerif} WHERE id IN ({$in}) AND {$colAsiento} IS NULL");
                $sinAsiento = array_map('intval', $stV->fetchAll(\PDO::FETCH_COLUMN));
            } catch (\Throwable $e) {
                // Sin tabla/columna para verificar: se omite la comprobación sin romper la carga.
            }
        }

        // Segunda comprobación: los que YA tenían asiento y se detectan por otra razón (Facturas,
        // Recibos y NC con el costo de venta pendiente) pasan la de arriba aunque nada haya
        // cambiado. Si tras procesarlos la misma consulta de detección los sigue trayendo, no se
        // resolvieron: no cuentan como generados y se avisa la causa. Sin esto el resultado decía
        // «Se generaron N» y al volver a entrar el aviso reclamaba los mismos N, sin fin.
        $sinResolver = $this->idsQueSiguenPendientes($db, $sql, $params, array_values(array_diff($intentados, $sinAsiento)));

        $this->generados += count($intentados) - count($sinAsiento) - count($sinResolver);

        // Resuelve el número de documento (serie-secuencial) de todos los ids que van a aparecer
        // en algún aviso, para mostrar "001-001-000000123" en vez de un id interno sin significado.
        $idsParaNumero = $sinAsiento;
        foreach ($errores as $idsFallidos) {
            $idsParaNumero = array_merge($idsParaNumero, $idsFallidos);
        }
        $idsParaNumero = array_unique($idsParaNumero);
        $numeros = ($tablaVerif !== null && !empty($colsDoc))
            ? $this->resolverNumerosDocumento($db, $tablaVerif, $colsDoc, $idsParaNumero)
            : [];

        // El aviso corto ("Hay 20 en Facturas de Venta") va en $resumenPorModulo; el motivo real
        // (qué cuenta falta) y los documentos afectados quedan en $detalle (ya no se muestra)
        // y queda en el log del servidor por si hace falta revisar fuera del navegador.
        $totalConProblema = 0;
        foreach ($errores as $motivo => $idsFallidos) {
            $n = count($idsFallidos);
            $totalConProblema += $n;
            $docs = $this->listarDocumentos($idsFallidos, $numeros);
            $this->detalle[] = "{$nombreModulo} — {$n} asiento(s): {$motivo} (documento(s): {$docs})";
            $this->registrarAccion($db, $clave, $nombreModulo, $motivo, $idsFallidos, $numeros);
            error_log("[SincronizadorAsientos] {$nombreModulo}: {$n} fallo(s) — {$motivo} — docs: {$docs} — ids: " . implode(',', $idsFallidos));
        }

        if (!empty($sinAsiento)) {
            $totalConProblema += count($sinAsiento);
            // Agrupar por MOTIVO real cuando se puede diagnosticar. Un ingreso/egreso sin formas
            // de cobro/pago vigentes (caso típico: un egreso cuyos cheques se anularon todos, que
            // AsientoBuilderService::lineasFormas() ya no cuenta) devuelve un asiento vacío SIN
            // lanzar excepción: antes caía en el mensaje genérico y el usuario lo perseguía en
            // Configuración Contable, donde no había nada que corregir.
            $motivos   = $this->motivosSinAsiento($db, $tablaVerif, $sinAsiento);
            $porMotivo = [];
            foreach ($sinAsiento as $id) {
                $porMotivo[$motivos[$id] ?? ''][] = $id;
            }
            foreach ($porMotivo as $motivo => $idsMotivo) {
                $n    = count($idsMotivo);
                $docs = $this->listarDocumentos($idsMotivo, $numeros);
                $texto = $motivo !== ''
                    ? "{$nombreModulo} — {$n} documento(s) sin asiento: {$motivo} (documento(s): {$docs})"
                    : "{$nombreModulo} — {$n} documento(s) sin asiento (documento(s): {$docs})";
                $this->detalle[] = $texto;
                $this->registrarAccion($db, $clave, $nombreModulo, $motivo, $idsMotivo, $numeros);
                error_log("[SincronizadorAsientos] {$texto} — ids: " . implode(',', $idsMotivo));
            }
        }

        if (!empty($sinResolver)) {
            $totalConProblema += count($sinResolver);
            $this->avisarSinResolver($tablaVerif, $nombreModulo, $sinResolver, $numeros + ($tablaVerif !== null && !empty($colsDoc)
                ? $this->resolverNumerosDocumento($db, $tablaVerif, $colsDoc, $sinResolver)
                : []));
        }

        if ($totalConProblema > 0) {
            $this->resumenPorModulo[$nombreModulo] = ($this->resumenPorModulo[$nombreModulo] ?? 0) + $totalConProblema;
        }

        return [
            'procesados' => $procesados,
            'total'      => count($ids),
            'quedan'     => count($ids) - $procesados,
            'ultimoId'   => $ultimoId,
        ];
    }

    /**
     * De $ids (ya procesados y con asiento), los que la consulta de detección del módulo sigue
     * trayendo. Una falla de la consulta no cambia nada (devuelve []).
     *
     * @return int[]
     */
    private function idsQueSiguenPendientes(\PDO $db, string $sql, array $params, array $ids): array
    {
        if (empty($ids)) {
            return [];
        }
        try {
            $in = implode(',', array_map('intval', $ids));
            $st = $db->prepare("SELECT _p.id FROM ({$sql}) AS _p WHERE _p.id IN ({$in})");
            $st->execute($params);
            return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Tabla cabecera => [tipo en ventas_costeo_seguimiento, tipo de asiento de Configuración Contable, nombre]. */
    private const COSTEO_POR_TABLA = [
        'ventas_cabecera'        => ['factura_venta',      'ventas_factura', 'Ventas con Factura'],
        'recibos_venta_cabecera' => ['recibo_venta',       'recibos_venta',  'Recibos de Venta'],
        'notas_credito_cabecera' => ['nota_credito_venta', 'ventas_factura', 'Ventas con Factura'],
    ];

    /**
     * Acción del resultado para los documentos que siguen pendientes aunque se procesaron (ver
     * idsQueSiguenPendientes()). El caso conocido es el costo de venta: el asiento se arma, pero
     * sin las cuentas de Costo de Ventas / Inventario su bloque de costo no se puede contabilizar.
     */
    private function avisarSinResolver(?string $tablaVerif, string $nombreModulo, array $ids, array $numeros): void
    {
        $costeo = self::COSTEO_POR_TABLA[$tablaVerif ?? ''] ?? null;
        $motivos = $costeo !== null
            ? (new \App\repositories\modulos\CosteoVentaSeguimientoRepository())->getMotivosPendientes($this->idEmpresa, $costeo[0], $ids)
            : [];

        $porMotivo = [];
        foreach ($ids as $id) {
            $porMotivo[$motivos[$id] ?? "\0"][] = $id;
        }
        foreach ($porMotivo as $motivo => $idsMotivo) {
            $motivo = $motivo === "\0" ? null : (string) $motivo;
            if ($motivo === null) {
                $this->detalleActual = "{$nombreModulo}: " . $this->listarDocumentos($idsMotivo, $numeros);
                $this->agregarAccion('', '',
                    "Algunos documentos de {$nombreModulo} ya tienen asiento pero no se pudieron completar: revise su pestaña Asiento contable");
                continue;
            }

            // El builder arma el bloque de costo línea por línea (cuenta del producto, su categoría,
            // marca o tipo de producción, o la General): si en alguna línea solo una de las dos
            // cuentas resuelve, el Debe y el Haber del costo no cuadran y se omite.
            $texto = $motivo === 'bloque_incompleto_descuadrado'
                ? "En {$costeo[2]} hay productos que solo tienen una de las dos cuentas del costo (Costo de Ventas o Inventario) "
                  . 'en su regla por producto, categoría, marca o tipo de producción, y la otra tampoco está en la General: '
                  . 'configure las dos en la misma regla (o ambas en la General)'
                : "Falta configurar la cuenta de Costo de Ventas y/o Inventario en {$costeo[2]} (General, o por Cliente/Producto/Categoría/Marca): "
                  . 'sin ella el costo de venta de esos documentos no se contabiliza';
            $generico = "Falta configurar las cuentas del costo de venta (Costo de Ventas e Inventario) en {$costeo[2]}";

            // Qué producto, categoría o marca no resolvió cuenta: lo anotó el builder al armar
            // cada documento en esta misma petición (AsientoBuilderService::costoSinCuenta()).
            // Una línea de detalle por causa, con los documentos que la tienen.
            // Los productos sin categoría/marca de TODOS los documentos van juntos en una sola línea
            // (con pocos ejemplos, ver resumirSinClasificacion()): uno por documento repetía el
            // mismo aviso decenas de veces.
            $porCausa = [];
            $sinClasif = [];   // texto «Producto» no tiene … asignada => ids
            foreach ($idsMotivo as $id) {
                foreach (\App\Services\modulos\AsientoBuilderService::costoSinCuenta($costeo[0], (int) $id) as $causa) {
                    $resto = [];
                    foreach (explode('; ', $causa) as $parte) {
                        if (preg_match('/^«.+» no tiene .+ asignada$/u', $parte)) {
                            $sinClasif[$parte][] = $id;
                        } else {
                            $resto[] = $parte;
                        }
                    }
                    if ($resto) {
                        $porCausa[implode('; ', $resto)][] = $id;
                    }
                }
            }
            if ($sinClasif) {
                $idsClasif = array_values(array_unique(array_merge(...array_values($sinClasif))));
                $porCausa[\App\Services\modulos\AsientoBuilderService::resumirSinClasificacion(implode('; ', array_keys($sinClasif)))] = $idsClasif;
            }
            if (!$porCausa) {
                $porCausa[''] = $idsMotivo;
            }
            foreach ($porCausa as $causa => $idsCausa) {
                $docs = $this->listarDocumentos($idsCausa, $numeros);
                // La causa llega como «Inventario» para Producto A, B… o como «la categoría «X» (de
                // «Producto») no tiene la cuenta «Inventario»» (ver motivoLineasSinCuenta()).
                $causa = (string) $causa;
                $leyenda = preg_match('/^«[^»]+» para /u', $causa) ? 'Sin cuenta ' . $causa : mb_strtoupper(mb_substr($causa, 0, 1)) . mb_substr($causa, 1);
                $this->detalleActual = $causa !== ''
                    ? "{$leyenda} — {$nombreModulo} {$docs}"
                    : "{$nombreModulo}: {$docs}";
                $this->agregarAccion($costeo[1], 'general', $texto, $generico);
            }
        }
        $this->detalleActual = null;

        $docs = $this->listarDocumentos($ids, $numeros);
        $this->detalle[] = "{$nombreModulo} — " . count($ids) . " documento(s) procesados que siguen pendientes (documento(s): {$docs})";
        error_log("[SincronizadorAsientos] {$nombreModulo}: " . count($ids) . " documento(s) procesados que siguen pendientes — ids: " . implode(',', $ids));
    }

    /**
     * Explica, cuando se puede, POR QUÉ un ingreso/egreso quedó sin asiento aunque la
     * configuración contable esté completa: el builder devuelve un asiento vacío —sin lanzar
     * excepción— si el documento no tiene formas de cobro/pago vigentes con monto. El caso real
     * es el egreso al que se le anularon todos los cheques: el documento sigue "registrado" (no
     * anulado), pero ya no queda pago que contabilizar, así que reportarlo como un problema de
     * cuentas mandaba al usuario a corregir algo que estaba bien.
     *
     * @return array<int, string> id de documento => motivo. Los ids que no se pueden diagnosticar
     *                            no aparecen (el llamador cae al mensaje genérico).
     */
    private function motivosSinAsiento(\PDO $db, ?string $tablaVerif, array $ids): array
    {
        $mapa = [
            'ingresos_cabecera' => ['tabla' => 'ingresos_pagos', 'col' => 'id_ingreso', 'colForma' => 'id_forma_cobro', 'flujo' => 'cobro',  'doc' => 'El ingreso'],
            'egresos_cabecera'  => ['tabla' => 'egresos_pagos',  'col' => 'id_egreso',  'colForma' => 'id_forma_pago',  'flujo' => 'pago',   'doc' => 'El egreso'],
        ];
        if ($tablaVerif === null || !isset($mapa[$tablaVerif]) || empty($ids)) {
            return [];
        }
        $cfg = $mapa[$tablaVerif];

        // Solo egresos_pagos tiene eliminado / estado_cheque (ver AsientoBuilderService::lineasFormas).
        $esEgreso   = $tablaVerif === 'egresos_cabecera';
        $filtroElim = $esEgreso ? " AND p.eliminado = FALSE" : '';
        $condVigente = $esEgreso ? "COALESCE(p.estado_cheque, 'vigente') <> 'anulado'" : 'TRUE';
        $in = implode(',', array_map('intval', $ids));

        try {
            $sql = "SELECT p.{$cfg['col']} AS id_doc,
                           COUNT(*) AS total,
                           COALESCE(SUM(CASE WHEN {$condVigente} AND p.monto > 0 THEN p.monto ELSE 0 END), 0) AS monto_vigente,
                           SUM(CASE WHEN NOT ({$condVigente}) THEN 1 ELSE 0 END) AS anulados,
                           -- Pagos vigentes cuya forma de cobro/pago ya no existe: lineasFormas()
                           -- los cruza con INNER JOIN y los descarta sin avisar.
                           SUM(CASE WHEN {$condVigente} AND p.monto > 0
                                     AND NOT EXISTS (SELECT 1 FROM empresa_formas_pago f WHERE f.id = p.{$cfg['colForma']})
                                    THEN 1 ELSE 0 END) AS sin_forma
                      FROM {$cfg['tabla']} p
                     WHERE p.{$cfg['col']} IN ({$in}){$filtroElim}
                     GROUP BY p.{$cfg['col']}";
            $filas = $db->query($sql)->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable $e) {
            return []; // Tabla/columna inexistente (migración pendiente): sin diagnóstico.
        }

        $porDoc = [];
        foreach ($filas as $f) {
            $porDoc[(int) $f['id_doc']] = $f;
        }

        $motivos = [];
        foreach ($ids as $id) {
            $id = (int) $id;
            $f  = $porDoc[$id] ?? null;
            if ($f === null || (int) $f['total'] === 0) {
                $motivos[$id] = "{$cfg['doc']} no tiene formas de {$cfg['flujo']} registradas: no hay nada que contabilizar.";
                continue;
            }
            if ((int) ($f['sin_forma'] ?? 0) > 0) {
                $motivos[$id] = "{$cfg['doc']} tiene un {$cfg['flujo']} con una forma de {$cfg['flujo']} que ya no existe: "
                              . "edítelo y elija la forma de {$cfg['flujo']} correcta.";
                continue;
            }
            if (round((float) $f['monto_vigente'], 2) > 0) {
                continue; // sí hay monto vigente: el motivo es otro (cuentas, cascada, etc.)
            }
            $motivos[$id] = ((int) $f['anulados'] > 0)
                ? "{$cfg['doc']} no tiene ningún cheque vigente (todos anulados): no queda pago que contabilizar."
                : "Las formas de {$cfg['flujo']} de este documento suman 0.00: no hay valor que contabilizar.";
        }

        return $motivos;
    }

    /**
     * Lee, para un lote de ids, el número de documento visible al usuario (serie-secuencial),
     * concatenando las columnas indicadas (ej. establecimiento-punto_emision-secuencial). Las
     * partes vacías se omiten; si ninguna columna tiene valor, el id se resuelve como "" (el
     * llamador cae a "#id"). Falla en silencio (devuelve []) si la tabla/columna no existe.
     */
    private function resolverNumerosDocumento(\PDO $db, string $tabla, array $cols, array $ids): array
    {
        if (empty($ids)) return [];
        // $tabla y $cols son literales del propio código (no entrada de usuario) → seguros de interpolar.
        $colsSql = implode(', ', $cols);
        $in = implode(',', array_map('intval', $ids));
        try {
            $st = $db->query("SELECT id, {$colsSql} FROM {$tabla} WHERE id IN ({$in})");
            $out = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $partes = [];
                foreach ($cols as $c) {
                    $v = trim((string)($row[$c] ?? ''));
                    if ($v !== '') $partes[] = $v;
                }
                $out[(int)$row['id']] = implode('-', $partes);
            }
            return $out;
        } catch (\Throwable $e) {
            // Columna inexistente (migración pendiente) u otro error: se omite sin romper el aviso.
            return [];
        }
    }

    /** Formatea una lista de ids para los avisos, mostrando el número de documento si se conoce
     *  (ej. "001-001-000000123, 001-001-000000456 y 9 más") y cayendo a "#id" si no. */
    private function listarDocumentos(array $ids, array $numeros, int $max = 5): string
    {
        $muestra = array_slice($ids, 0, $max);
        $etiquetas = array_map(function ($id) use ($numeros) {
            $num = trim((string)($numeros[$id] ?? ''));
            return $num !== '' ? $num : ('#' . $id);
        }, $muestra);
        $txt   = implode(', ', $etiquetas);
        $resto = count($ids) - count($muestra);
        return $resto > 0 ? $txt . ' y ' . $resto . ' más' : $txt;
    }

    /** Notas informativas de la última corrida (no son errores ni pendientes). */
    public function getInfo(): array
    {
        return $this->info;
    }

    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /** Cantidad de asientos efectivamente generados en la última corrida de sincronizar(). */
    public function getGenerados(): int
    {
        return $this->generados;
    }

    /** Resumen corto por módulo: ['Facturas de Venta' => 20, 'Facturas de Compra' => 3, ...]. */
    public function getResumenPorModulo(): array
    {
        return $this->resumenPorModulo;
    }

    /**
     * Detalle real de cada motivo (qué cuenta falta, qué documentos), uno por línea. La UI
     * ya no lo muestra (solo la lista de acciones); queda en el log del servidor para soporte.
     */
    public function getDetalle(): array
    {
        return $this->detalle;
    }

    /**
     * Acciones a realizar (ver $acciones): [{clave, texto, textoGenerico, tipo, seccion, dependeDe}]. `tipo` y
     * `seccion` arman el enlace a Configuración Contable (se pasan por sesión, la URL queda limpia); `tipo` vacío = sin
     * enlace. `dependeDe` es el módulo del que depende (ej. un egreso que paga compras sin asiento):
     * si ese módulo también quedó con pendientes, la acción sobra y la UI la convierte en nota.
     */
    public function getAcciones(): array
    {
        return array_values($this->acciones);
    }

    /**
     * Mensaje corto que ve el usuario: QUÉ configurar, sin cifras (ej. "Para
     * generar los asientos que faltan: Falta configurar la Cuenta por Pagar en algunos proveedores con
     * cuentas propias (Adquisiciones de Compras); Configure las cuentas contables de Nómina.").
     * El detalle por documento sigue en getDetalle() (y en el log del servidor) para soporte.
     * La UI con barra de progreso arma lo mismo desde getAcciones() — ver asientos_pendientes.js.
     */
    public function getResumenMensaje(): ?string
    {
        $lineas = [];
        foreach ($this->acciones as $a) {
            if ($a['dependeDe'] !== null && isset($this->resumenPorModulo[$a['dependeDe']])) {
                continue;
            }
            // Qué documentos / de quién / qué cuentas (hasta 3 lotes; el resto se cuenta).
            $det   = $a['detalles'] ?? [];
            $extra = '';
            if ($det) {
                $resto = count($det) - min(count($det), 3);
                $extra = ' (' . implode('; ', array_slice($det, 0, 3)) . ($resto > 0 ? "; y {$resto} grupo(s) más" : '') . ')';
            }
            $lineas[] = $a['texto'] . $extra;
        }
        $pendientes = $this->getPendientes();
        $cierre = $pendientes > 0 ? " Quedan pendientes {$pendientes} asiento(s) por generar." : '';
        if (!$lineas) {
            return $cierre !== '' ? ltrim($cierre) : null;
        }
        return 'Para generar los asientos que faltan: ' . implode('; ', $lineas) . '.' . $cierre;
    }

    /**
     * Asientos que quedaron por generar y que SÍ se deben generar: solo módulos encendidos (los
     * apagados ni se revisan, ver construirTrabajos()) y sin contar los documentos que no llevan
     * asiento ($noGenerables).
     */
    public function getPendientes(): int
    {
        return max(0, array_sum($this->resumenPorModulo) - $this->noGenerables);
    }

    /** ¿El usuario puede crear reglas en Configuración Contable? Si no, el aviso no ofrece «Asignar». */
    private function puedeAsignar(): bool
    {
        try {
            return !empty(\App\Helpers\Permisos::porRuta('modulos/configuracion-contable')['crear']);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** ¿El usuario puede abrir Configuración Contable? Si no, el aviso no le muestra enlaces. */
    private function puedeConfigurar(): bool
    {
        try {
            return \App\Helpers\Permisos::puedeVer('modulos/configuracion-contable');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Traduce UN motivo de fallo (texto de la excepción o del diagnóstico) a la acción que el
     * usuario tiene que hacer, agrupada por sección de Configuración Contable. Un mismo motivo
     * puede traer varias causas concatenadas (AsientoBuilderService::verificarCuadre() une todas
     * las cuentas faltantes en una sola excepción), por eso cada regla se evalúa por separado y
     * solo se cae a la acción genérica del módulo si ninguna coincidió.
     */
    private function registrarAccion(\PDO $db, string $clave, string $nombreModulo, string $motivo, array $ids, array $numeros = []): void
    {
        // Detalle concreto de este lote (qué documentos, de quién y qué cuentas faltan): se adjunta
        // a cada acción que registre registrarAccionInterna() — ver agregarAccion()/fijarAccion().
        $this->detalleActual = $this->detalleDeLote($clave, $nombreModulo, $motivo, $ids, $numeros);
        try {
            $this->registrarAccionInterna($db, $clave, $nombreModulo, $motivo, $ids);
        } finally {
            $this->detalleActual = null;
        }
        $this->registrarAsignables($clave, $motivo, $ids);
    }

    /**
     * Filas «asignar la cuenta aquí mismo» del aviso (asientos_pendientes.js), a partir del motivo de
     * fallo de un lote. Cuatro clases de fila:
     *  - 'entidad'  proveedor/cliente del lote × concepto que falta (nombres «…» = asientos_tipo.referencia):
     *               se guarda en la General o como cuenta propia del tercero.
     *  - 'item'     línea de compra sin cuenta en el reparto por ítem («concepto» para A, B…): en la
     *               General o solo para ese ítem (regla 'item_compra').
     *  - 'forma'    forma de cobro/pago sin cuenta.
     *  - 'opcion'   concepto de Ingresos/Egresos sin cuenta.
     * Lo que no se puede identificar sin ambigüedad (IVA por tarifa, cuentas eliminadas, nombres
     * repetidos o con comas) no se ofrece: se configura en Configuración Contable.
     * Nunca interrumpe la generación: ante cualquier error, simplemente no ofrece filas.
     */
    private function registrarAsignables(string $clave, string $motivo, array $ids): void
    {
        if (!$ids || $this->idEmpresa <= 0) {
            return;
        }
        try {
            $repo = new \App\repositories\modulos\AsientoProgramadoRepository();
            $this->registrarAsignablesFormas($repo, $clave, $motivo, count($ids));

            $cfg = self::ASIGNABLES[$clave] ?? null;
            if ($cfg === null) {
                return;
            }
            $tipoAsiento = $cfg['tipo'];
            $conceptos = [];
            foreach (self::conceptosFaltantes($motivo) as $f) {
                $r = $this->conceptoPorNombre($repo, $tipoAsiento, $f);
                if ($r !== null) {
                    $conceptos[(int) $r['id_asiento_tipo']] = $r;
                }
            }
            if (!$conceptos) {
                return;
            }

            [$tipoEntidad, $tablaDoc, $colEntidad] = $cfg['entidad'];
            [$tablaDet, $colCab] = $cfg['detalle'];
            // En compras, qué le compraron a cada proveedor en estos documentos: ayuda a elegir la cuenta.
            $itemsPorEntidad = !empty($cfg['items'])
                ? $repo->getItemsPorEntidadEnDocumentos($tablaDoc, $colEntidad, $tablaDet, $colCab, $ids, self::MAX_ITEMS_POR_FILA)
                : [];
            foreach ($repo->getEntidadesPorDocumento($tablaDoc, $colEntidad, $tipoEntidad, $tipoAsiento, $ids) as $p) {
                $items = $itemsPorEntidad[$p['id']] ?? null;
                foreach ($conceptos as $idAt => $r) {
                    $this->agregarAsignable("e:{$tipoAsiento}:{$tipoEntidad}:{$p['id']}:{$idAt}", $p['documentos'], [
                        'clase'               => 'entidad',
                        'entidad'             => $tipoEntidad,
                        'id_entidad'          => $p['id'],
                        'nombre'              => $p['nombre'],
                        'con_cuentas_propias' => $p['con_cuentas_propias'],
                    ] + ($items ? ['items' => $items['items'], 'items_total' => $items['total']] : [])
                      + $this->datosConcepto($tipoAsiento, $cfg['seccion'], $idAt, $r));
                }
            }

            // Cuenta por ítem de compra: solo cuando el motivo viene del reparto por línea.
            if (!empty($cfg['items'])) {
                foreach (self::itemsSinCuenta($motivo) as $concepto => $nombres) {
                    $r = $this->conceptoPorNombre($repo, $tipoAsiento, $concepto);
                    if ($r === null) {
                        continue;
                    }
                    $idAt = (int) $r['id_asiento_tipo'];
                    $itemsDocs = $repo->getItemsCompraEnDocumentos($tablaDet, $colCab, $ids, $nombres);
                    // Para la vista «Por palabra clave» del aviso: palabras sugeribles de cada ítem y la
                    // regla general que hoy lo toma (si la hay, le falta la cuenta de este concepto).
                    $reglasItems = $itemsDocs ? $this->reglasPalabra()->reglaGeneralDeItems($this->idEmpresa, array_map('strval', array_keys($itemsDocs))) : [];
                    foreach ($itemsDocs as $item => $docs) {
                        $item = (string) $item;
                        $this->agregarAsignable('i:' . $tipoAsiento . ':' . $idAt . ':' . md5($item), $docs, [
                            'clase'            => 'item',
                            'entidad'          => 'item_compra',
                            'referencia_texto' => $item,
                            'nombre'           => $item,
                            'palabras'         => $this->reglasPalabra()->disponible() ? \App\Helpers\PalabraClave::tokens($item) : [],
                        ] + (isset($reglasItems[$item]) ? ['regla' => $reglasItems[$item]] : [])
                          + $this->datosConcepto($tipoAsiento, $cfg['seccion'], $idAt, $r));
                    }
                }
            }

            // Producto / categoría / marca de las líneas: solo las dimensiones que la empresa ya usa
            // en sus reglas de este tipo de asiento (si no las usa, no se consultan ni se ofrecen).
            $uso = $this->usoDimensiones($repo, $tipoAsiento);
            foreach ($cfg['dimensiones'] ?? [] as $dim) {
                if (($uso[$dim] ?? 0) <= 0) {
                    continue;
                }
                foreach ($repo->getDimensionesSinCuentaEnDocumentos($this->idEmpresa, $dim, $tablaDet, $colCab, $ids, array_keys($conceptos)) as $x) {
                    $r = $conceptos[$x['id_asiento_tipo']] ?? null;
                    if ($r === null) {
                        continue;
                    }
                    $this->agregarAsignable("d:{$tipoAsiento}:{$dim}:{$x['id']}:{$x['id_asiento_tipo']}", $x['documentos'], [
                        'clase'      => 'dimension',
                        'entidad'    => $dim,
                        'id_entidad' => $x['id'],
                        'nombre'     => $x['nombre'],
                    ] + $this->datosConcepto($tipoAsiento, $cfg['seccion'], $x['id_asiento_tipo'], $r));
                }
            }
        } catch (\Throwable $e) {
            error_log('[SincronizadorAsientos] registrarAsignables: ' . $e->getMessage());
        }
    }

    /** Reglas con cuenta por dimensión del tipo de asiento (una consulta por tipo y paso). */
    private function usoDimensiones(\App\repositories\modulos\AsientoProgramadoRepository $repo, string $tipoAsiento): array
    {
        return $this->usoDimensiones[$tipoAsiento] ??= $repo->contarReglasPorDimension($this->idEmpresa, $tipoAsiento);
    }

    /**
     * Uso de cada dimensión por tipo de asiento de las filas ofrecidas, para que el aviso abra cada
     * pestaña en la vista de la dimensión que la empresa más usa ('entidad' agrupa proveedor/cliente).
     *
     * @return array<string, array<string,int>> tipo_asiento => [vista => reglas]
     */
    private function getUsoDimensiones(): array
    {
        $tipos = [];
        foreach ($this->asignables as $a) {
            if (!empty($a['tipo_asiento'])) {
                $tipos[$a['tipo_asiento']] = true;
            }
        }
        $repo = new \App\repositories\modulos\AsientoProgramadoRepository();
        $out = [];
        foreach (array_keys($tipos) as $t) {
            $out[$t] = [];
            foreach ($this->usoDimensiones($repo, $t) as $ref => $n) {
                $vista = in_array($ref, ['proveedor', 'cliente'], true) ? 'entidad' : $ref;
                $out[$t][$vista] = ($out[$t][$vista] ?? 0) + $n;
            }
        }
        return $out;
    }

    /**
     * Filas de formas de cobro/pago y conceptos de Ingresos/Egresos sin cuenta, con el mismo texto
     * que leen accionFormaSinCuenta() / accionConceptoSinCuenta(). El motivo solo trae el NOMBRE: se
     * ofrece la fila si en la empresa hay exactamente una forma/concepto con ese nombre y sin cuenta.
     */
    private function registrarAsignablesFormas(\App\repositories\modulos\AsientoProgramadoRepository $repo, string $clave, string $motivo, int $documentos): void
    {
        // «La forma de cobro «X» (inactiva)…», «La forma de cobro destino "X"…» (Conciliación de Tarjetas).
        if (preg_match_all('/forma de (cobro|pago)(?: destino)? [«"]([^»"]+)[»"]/iu', $motivo, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $x) {
                $flujo = mb_strtolower($x[1], 'UTF-8');
                $tipoRef = $flujo === 'cobro' ? 'forma_cobro' : 'forma_pago';
                $encontradas = $repo->getFormasSinCuentaPorNombre($this->idEmpresa, trim($x[2]), $tipoRef);
                if (count($encontradas) !== 1) {
                    continue;
                }
                $f = $encontradas[0];
                $this->agregarAsignable("f:{$tipoRef}:{$f['id']}", $documentos, [
                    'clase'       => 'forma',
                    'id_forma'    => $f['id'],
                    'flujo'       => $flujo,
                    'nombre'      => $f['nombre'],
                    'inactiva'    => !$f['activo'],
                    'concepto'    => $flujo === 'cobro' ? 'forma de cobro' : 'forma de pago',
                    'seccion'     => 'Cobros y Pagos',
                    'tipo_cuenta' => $f['tipo_cuenta'],
                ]);
            }
        }
        // «El concepto «X» (inactivo) no tiene cuenta contable asignada…» (Ingresos / Egresos).
        if (in_array($clave, ['ingresos', 'egresos'], true)
            && preg_match_all('/concepto [«"]([^»"]+)[»"](?: \(inactivo\))? no tiene cuenta/iu', $motivo, $mm, PREG_SET_ORDER)) {
            $naturaleza = $clave === 'egresos' ? 'egreso' : 'ingreso';
            $tipoRef = 'opcion_' . $naturaleza;
            foreach ($mm as $x) {
                $encontradas = $repo->getOpcionesSinCuentaPorNombre($this->idEmpresa, trim($x[1]), $tipoRef);
                if (count($encontradas) !== 1) {
                    continue;
                }
                $o = $encontradas[0];
                $this->agregarAsignable("o:{$tipoRef}:{$o['id']}", $documentos, [
                    'clase'       => 'opcion',
                    'id_opcion'   => $o['id'],
                    'naturaleza'  => $naturaleza,
                    'nombre'      => $o['nombre'],
                    'inactiva'    => !$o['activo'],
                    'concepto'    => 'concepto de ' . ($naturaleza === 'egreso' ? 'egresos' : 'ingresos'),
                    'seccion'     => 'Ingresos y Egresos',
                    'tipo_cuenta' => $o['tipo_cuenta'],
                ]);
            }
        }
    }

    /** Agrega una fila asignable o, si ya estaba (otro lote del mismo paso), suma sus documentos. */
    private function agregarAsignable(string $clave, int $documentos, array $datos): void
    {
        if (isset($this->asignables[$clave])) {
            $this->asignables[$clave]['documentos'] += $documentos;
            // El mismo proveedor en otro lote del paso: se suman sus ítems (sin repetir, con tope).
            if (!empty($datos['items'])) {
                $prev = $this->asignables[$clave]['items'] ?? [];
                $todos = array_values(array_unique(array_merge($prev, $datos['items'])));
                $this->asignables[$clave]['items'] = array_slice($todos, 0, self::MAX_ITEMS_POR_FILA);
                $this->asignables[$clave]['items_total'] = max(count($todos), (int) ($this->asignables[$clave]['items_total'] ?? 0), (int) ($datos['items_total'] ?? 0));
            }
            return;
        }
        // Tope por concepto: sin cuentas General, cada proveedor e ítem de cada compra sería una fila
        // (3.642 filas, 1,3 MB en un solo paso con 783 compras). La ventana dibuja 25 por grupo y
        // la fila resumen «Asignar en la General» resuelve el resto, así que lo que pasa del tope
        // solo se CUENTA (filas y documentos) para que el resumen diga el total real.
        $concepto = self::claveConceptoAsignable($datos);
        if ($concepto !== null) {
            $o = &$this->asignablesOmitidos[$concepto];
            $o ??= ['clave_concepto' => $concepto, 'filas' => 0, 'documentos' => 0, 'vistas' => []];
            if (isset($o['vistas'][$clave])) {
                $o['documentos'] += $documentos; // ya omitida en este paso: solo suma documentos
                unset($o);
                return;
            }
            $enLista = $this->filasPorConcepto[$concepto] ?? 0;
            if ($enLista >= self::MAX_ASIGNABLES_POR_CONCEPTO) {
                $o['vistas'][$clave] = true;
                $o['filas']++;
                $o['documentos'] += $documentos;
                unset($o);
                return;
            }
            unset($o);
            $this->filasPorConcepto[$concepto] = $enLista + 1;
        }
        $this->asignables[$clave] = ['clave' => $clave, 'documentos' => $documentos] + $datos;
    }

    /**
     * Clave del concepto de una fila de proveedor/cliente/ítem (null en formas y conceptos de
     * ingresos/egresos). Mismo formato que claveConcepto() de asientos_pendientes.js.
     */
    private static function claveConceptoAsignable(array $d): ?string
    {
        if (!in_array($d['clase'] ?? '', ['entidad', 'item', 'dimension'], true)) {
            return null;
        }
        return $d['clase'] . '|' . ($d['entidad'] ?? '') . '|' . ($d['tipo_asiento'] ?? '') . '|' . ($d['id_asiento_tipo'] ?? '');
    }

    /** Filas omitidas por el tope, por concepto, para la respuesta (sin el control interno 'vistas'). */
    private function getAsignablesOmitidos(): array
    {
        $out = [];
        foreach ($this->asignablesOmitidos as $o) {
            if ($o['filas'] > 0) {
                $out[] = ['clave_concepto' => $o['clave_concepto'], 'filas' => $o['filas'], 'documentos' => $o['documentos']];
            }
        }
        return $out;
    }

    private ?ReglaPalabraClaveService $reglasPalabra = null;

    private function reglasPalabra(): ReglaPalabraClaveService
    {
        return $this->reglasPalabra ??= new ReglaPalabraClaveService();
    }

    /** Campos comunes de una fila de concepto (entidad o ítem). */
    private function datosConcepto(string $tipoAsiento, string $seccion, int $idAsientoTipo, array $r): array
    {
        return [
            'tipo_asiento'    => $tipoAsiento,
            'seccion'         => $seccion,
            'id_asiento_tipo' => $idAsientoTipo,
            'concepto'        => (string) $r['concepto'],
            'tipo_cuenta'     => (string) ($r['tipo_cuenta'] ?? ''),
        ];
    }

    /** Concepto (asientos_tipo) de un tipo de asiento por su nombre, sin distinguir mayúsculas. */
    private function conceptoPorNombre(\App\repositories\modulos\AsientoProgramadoRepository $repo, string $tipoAsiento, string $nombre): ?array
    {
        if (!isset($this->conceptosPorTipo[$tipoAsiento])) {
            $this->conceptosPorTipo[$tipoAsiento] = [];
            foreach ($repo->getReglasGeneralesPorConcepto($this->idEmpresa, $tipoAsiento) as $r) {
                $n = mb_strtolower(trim((string) ($r['concepto'] ?? '')), 'UTF-8');
                if ($n !== '') {
                    $this->conceptosPorTipo[$tipoAsiento][$n] = $r;
                }
            }
        }
        return $this->conceptosPorTipo[$tipoAsiento][mb_strtolower(trim($nombre), 'UTF-8')] ?? null;
    }

    /**
     * Líneas sin cuenta del reparto por ítem que nombra el motivo (AsientoBuilderService::
     * repartirAdquisicionPorLinea / lanzarLineasSinCuenta): «concepto» para A, B, C — separados de
     * la siguiente falta por «, «» o «; «», y del cierre por «. » o « (no tienen…».
     *
     * @return array<string, string[]> concepto => nombres candidatos (se verifican contra la base)
     */
    private static function itemsSinCuenta(string $motivo): array
    {
        $out = [];
        if (preg_match_all('/«([^»]+)» para (.+?)(?=\s*[;,]\s*«|\.\s|\.$| \(no tienen|$)/u', $motivo, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $x) {
                $nombres = array_filter(array_map('trim', explode(',', $x[2])), fn($n) => $n !== '' && $n !== 'algunas líneas');
                if ($nombres) {
                    $out[trim($x[1])] = array_values(array_unique(array_merge($out[trim($x[1])] ?? [], $nombres)));
                }
            }
        }
        return $out;
    }

    /**
     * Línea de detalle de un lote de documentos que no se pudieron contabilizar por el mismo motivo:
     * "Facturas de Compra 001-001-000000123, 001-001-000000456 · proveedores: ACME S.A., XYZ —
     * falta: «Subtotal factura de compras», «IVA compras tarifa 15%»". Es lo que permite al usuario
     * saber EXACTAMENTE qué configurar (el texto de la acción solo dice la sección).
     */
    private function detalleDeLote(string $clave, string $nombreModulo, string $motivo, array $ids, array $numeros): ?string
    {
        if (!$ids) {
            return null;
        }
        $linea = $nombreModulo . ' ' . $this->listarDocumentos($ids, $numeros);

        $area = self::AREAS[$clave] ?? null;
        if (!empty($area['entidad'])) {
            [$tipoRef, $tablaDoc, $colEntidad] = $area['entidad'];
            $nombres = array_values(array_unique(array_filter(
                (new \App\repositories\modulos\AsientoProgramadoRepository())
                    ->getNombresEntidadPorDocumento($tablaDoc, $colEntidad, $tipoRef, $ids)
            )));
            if ($nombres) {
                $resto = count($nombres) - min(count($nombres), 4);
                $linea .= ' · ' . ($tipoRef === 'proveedor' ? 'proveedor' : 'cliente') . (count($nombres) > 1 ? ($tipoRef === 'proveedor' ? 'es' : 's') : '')
                        . ': ' . implode(', ', array_slice($nombres, 0, 4)) . ($resto > 0 ? " y {$resto} más" : '');
            }
        }

        $faltan = self::conceptosFaltantes($motivo);
        if ($faltan) {
            $linea .= ' — falta: ' . implode(', ', array_map(fn($c) => '«' . $c . '»', $faltan));
        }
        $noUsables = self::cuentasNoUtilizables($motivo);
        if ($noUsables) {
            $linea .= ' — cuentas configuradas que no se pueden usar: ' . implode(', ', $noUsables);
        }
        // El motivo no nombra ninguna cuenta («La fila 3 no tiene una cuenta contable asignada»,
        // «No se ha configurado ninguna cuenta…», «El asiento no está cuadrado…»): la acción solo
        // diría "Configure las cuentas de …" y el usuario no sabría qué buscar. Se muestra el motivo
        // tal cual; si es técnico (error de BD), queda en el log del servidor. Solo los motivos de
        // cuentas/cuadre: los demás ya van completos en el texto de la acción (registrarAccionInterna).
        if (!$faltan && !$noUsables && preg_match('/cuenta|configur|cuadr/iu', $motivo) && !self::esMotivoTecnico($motivo)) {
            $linea .= ' — motivo: ' . rtrim(trim($motivo), '. ');
        }
        return $linea;
    }

    /** Error técnico (BD, clases PHP) que no se le muestra al usuario: va al log para soporte. */
    private static function esMotivoTecnico(string $motivo): bool
    {
        return (bool) preg_match('/sqlstate|pdoexception|exception|error de sintaxis|undefined|stack trace|\.php/i', $motivo)
            || mb_strlen($motivo) > 400;
    }

    /**
     * Cuentas que AsientoContableService::validarCuentasUtilizables() rechazó al grabar el asiento
     * («la cuenta 1.1.02 - Clientes está eliminada del plan de cuentas»): están configuradas, pero
     * apuntan a una cuenta eliminada, de otra empresa o inexistente.
     *
     * @return string[] "«1.1.02 - Clientes» (eliminada)"
     */
    private static function cuentasNoUtilizables(string $motivo): array
    {
        if (!preg_match_all('/la cuenta (.+?) (está eliminada del plan de cuentas|pertenece a otra empresa|no existe en el plan de cuentas)/u', $motivo, $mm, PREG_SET_ORDER)) {
            return [];
        }
        $out = [];
        foreach ($mm as $x) {
            $estado = match (true) {
                str_contains($x[2], 'eliminada') => 'eliminada',
                str_contains($x[2], 'otra')      => 'de otra empresa',
                default                          => 'no existe',
            };
            $out[] = '«' . trim($x[1]) . "» ({$estado})";
        }
        return array_values(array_unique($out));
    }

    /**
     * Nombres de las cuentas/conceptos que el motivo de fallo dice que faltan: lo que va entre
     * «comillas» (AsientoBuilderService::registrarFaltante*) y las listas "Falta asignar la cuenta
     * contable de: A, B." (ensamblado de compras/ventas) y "Configure las cuentas de nómina en
     * Configuración Contable: A, B." (RolAsientoService).
     *
     * @return string[]
     */
    private static function conceptosFaltantes(string $motivo): array
    {
        $out = [];
        // La coletilla "Configúrela en Contabilidad → Configuración contable, concepto «compras»" dice
        // DÓNDE configurar, no qué falta: se quita para que «compras» no aparezca como cuenta.
        $motivo = (string) preg_replace('/Config[úu]rela en .*$/u', '', $motivo);
        if (preg_match_all('/«([^»]+)»/u', $motivo, $mm)) {
            foreach ($mm[1] as $c) {
                $out[] = trim($c);
            }
        }
        foreach (['/cuenta contable de:\s*(.+?)\.(?:\s|$)/u', '/cuentas de nómina en Configuración Contable:\s*(.+?)\.?$/u'] as $re) {
            if (preg_match($re, $motivo, $m1)) {
                foreach (explode(',', $m1[1]) as $c) {
                    $c = trim($c);
                    if ($c !== '') {
                        $out[] = $c;
                    }
                }
            }
        }
        return array_slice(array_values(array_unique($out)), 0, 8);
    }

    /** Adjunta a una acción la línea de detalle del lote en curso (sin repetir). */
    private function adjuntarDetalle(string $clave): void
    {
        if ($this->detalleActual === null || !isset($this->acciones[$clave])) {
            return;
        }
        $this->acciones[$clave]['detalles'] ??= [];
        if (!in_array($this->detalleActual, $this->acciones[$clave]['detalles'], true)) {
            $this->acciones[$clave]['detalles'][] = $this->detalleActual;
        }
    }

    private function registrarAccionInterna(\PDO $db, string $clave, string $nombreModulo, string $motivo, array $ids): void
    {
        $m    = mb_strtolower($motivo, 'UTF-8');
        $area = self::AREAS[$clave] ?? null;

        // Sin valor que contabilizar (egreso con todos los cheques anulados, formas en 0, factura de
        // venta en cero sin costo, etc.): no hay nada que configurar, así que no es una acción sino
        // una nota informativa.
        if (str_contains($m, 'que contabilizar')) {
            $nota = "Algunos documentos de {$nombreModulo} no tienen valor que contabilizar "
                  . '(están en cero): no requieren configuración.';
            if (!in_array($nota, $this->info, true)) {
                $this->info[] = $nota;
            }
            $this->noGenerables += count($ids);
            return;
        }

        // Pago con una forma de pago que ya no existe: se corrige en el documento, no en
        // Configuración Contable (ver motivosSinAsiento()).
        if (str_contains($m, 'que ya no existe')) {
            $this->agregarAccion('', '', "Algunos {$nombreModulo} usan una forma de cobro/pago que ya no existe: edítelos y elija la forma correcta");
            return;
        }

        // El documento quedó sin asiento y ni el service ni el diagnóstico dijeron por qué (el
        // builder devolvió un asiento vacío sin lanzar excepción). No es un error del sistema:
        // falta un dato que el asiento necesita. Se dice eso, no "error inesperado".
        if (trim($m) === '') {
            $this->agregarAccion('', '', "Algunos {$nombreModulo} quedaron sin asiento porque les falta un dato que el asiento necesita "
                . '(revise que tengan valores y formas de cobro/pago); si todo está completo, comuníquese con soporte');
            return;
        }

        // La cuenta SÍ está configurada, pero apunta a una cuenta eliminada del plan de cuentas, de
        // otra empresa o inexistente (AsientoContableService::validarCuentasUtilizables()).
        // Configuración Contable la sigue mostrando como asignada, así que decir "Configure las
        // cuentas" mandaba al usuario a revisar una pantalla que se ve completa.
        if (str_contains($m, 'no se puede registrar el asiento') && self::cuentasNoUtilizables($motivo)) {
            $donde = $area['nombre'] ?? $nombreModulo;
            $this->agregarAccion(
                $area['tipo'] ?? '', $area['seccion'] ?? 'general',
                "Algunas cuentas configuradas en {$donde} ya no se pueden usar (eliminadas del plan de cuentas o de otra empresa): "
                . 'reactívelas en el Plan de Cuentas o cámbielas en Configuración Contable (regla General o del cliente/proveedor)'
            );
            return;
        }

        $coincidio = false;

        // Cobro/pago de documentos que todavía no tienen su propio asiento: se arregla al
        // configurar ESE módulo. Si ese módulo también quedó pendiente en esta corrida, la acción
        // sobra (dependeDe) y el aviso solo lo menciona como nota.
        //
        // Los módulos apagados en «Módulos que contabilizan» ya no llegan aquí (construirTrabajos()
        // los filtra), pero sí puede llegar un cobro/pago de un módulo encendido que depende de uno
        // apagado. No se pide configurar un módulo que la empresa decidió no contabilizar: queda
        // como nota informativa y el motivo exacto en el log del servidor.
        $dependencias = [
            'genere primero los de facturas de compra' => ['Facturas de Compra', 'adquisiciones_compras', 'la Cuenta por Pagar', 'Adquisiciones de Compras', ['compras', 'liquidaciones_compra']],
            'genere primero los de facturas de venta'  => ['Facturas de Venta', 'ventas_factura', 'la Cuenta por Cobrar', 'Ventas con Factura', ['facturas_venta']],
            'los recibos que cobra'                    => ['Recibos de Venta', 'recibos_venta', 'la Cuenta por Cobrar', 'Recibos de Venta', ['recibos_venta']],
        ];
        foreach ($dependencias as $patron => [$modDep, $tipoDep, $que, $nombreDep, $clavesDep]) {
            if (str_contains($m, $patron)) {
                $coincidio = true;
                if (!$this->algunoContabiliza($clavesDep)) {
                    $nota = "Algunos documentos de {$nombreModulo} cobran o pagan {$modDep}, un módulo que "
                          . 'esta empresa no contabiliza, por eso no se genera su asiento.';
                    if (!in_array($nota, $this->info, true)) {
                        $this->info[] = $nota;
                    }
                    $this->noGenerables += count($ids);
                    return; // no se generará mientras el módulo siga apagado: nada más que pedir
                }
                $this->agregarAccion(
                    $tipoDep, 'general', "Falta configurar {$que} en {$nombreDep}",
                    "Configure las cuentas contables de {$nombreDep}", $modDep
                );
            }
        }

        if (str_contains($m, 'la forma de cobro')) {
            $this->accionFormaSinCuenta('cobro', $motivo);
            $coincidio = true;
        }
        if (str_contains($m, 'la forma de pago')) {
            $this->accionFormaSinCuenta('pago', $motivo);
            $coincidio = true;
        }
        // Concepto (opción) de Ingresos/Egresos sin cuenta. Si está inactivo, el motivo manda a
        // «Opciones de Ingreso/Egreso» en vez de a Configuración Contable (ahí no aparece).
        if (str_contains($m, 'no tiene cuenta contable asignada')
            && (str_contains($m, 'ingresos y egresos') || str_contains($m, 'opciones de ingreso/egreso'))) {
            $this->accionConceptoSinCuenta($clave === 'egresos', $motivo);
            $coincidio = true;
        }
        // Contrapartida de una retención: la cartera no se configura en Retenciones sino en la
        // sección de Ventas / Compras (AsientoBuilderService::generarAsientoRetencionVenta/Compra).
        if (str_contains($m, 'contrapartida de la retención')) {
            if (str_contains($m, 'por cobrar')) {
                $this->agregarAccion('ventas_factura', 'general', 'Falta configurar la Cuenta por Cobrar en Ventas con Factura', 'Configure las cuentas contables de Ventas con Factura');
            } else {
                $this->agregarAccion('adquisiciones_compras', 'general', 'Falta configurar la Cuenta por Pagar en Adquisiciones de Compras', 'Configure las cuentas contables de Adquisiciones de Compras');
            }
            $coincidio = true;
        }
        // Código fuera del catálogo del SRI: no se le puede asignar cuenta (Configuración Contable
        // lo muestra marcado y sin campo). Se corrige en el documento, así que va sin enlace.
        if (str_contains($m, 'no existe en el catálogo de retenciones')) {
            $this->agregarAccion('', '', "Algunas {$nombreModulo} usan un código de retención que no existe en el catálogo del SRI: corrija el código en esas retenciones");
            $coincidio = true;
        }
        if (str_contains($m, 'el código de retención') && str_contains($m, 'no tiene cuenta contable')) {
            $esCompra = ($clave === 'retenciones_compra');
            $this->agregarAccion(
                $esCompra ? 'retenciones_compra' : 'retenciones_venta',
                'general',
                'Algunos códigos de retención no tienen cuenta contable (Retenciones en ' . ($esCompra ? 'Compra' : 'Venta') . ')'
            );
            $coincidio = true;
        }
        if ($clave !== 'roles_pago' && (str_contains($m, 'sueldos por pagar') || str_contains($m, 'cuentas de nómina'))) {
            $this->agregarAccion('nomina', 'general', 'Configure las cuentas contables de Nómina');
            $coincidio = true;
        }
        if ($coincidio) {
            return;
        }

        // Un error que no habla de cuentas ni de configuración (período cerrado, error de base de
        // datos…) no se disfraza de "configure las cuentas": se avisa sin enlace. El motivo exacto
        // queda en el log del servidor (error_log de sincronizarModulo) para soporte.
        if (str_contains($m, 'período') && str_contains($m, 'cerrado')) {
            $this->agregarAccion('', '', "Algunos documentos de {$nombreModulo} son de un período contable cerrado: reábralo si deben contabilizarse");
            return;
        }
        // Descuadre por encima del tope de redondeo con TODAS las cuentas asignadas
        // (AsientoBuilderService::aplicarAjusteRedondeo, rama sin $reglasSinCuenta): el importe
        // total del documento no es subtotal + IVA (ICE u otro impuesto que el asiento no
        // contempla, totales inconsistentes del comprobante). No es configuración: mandar al
        // usuario a "configurar cuentas en proveedores con cuentas propias" (que ya están) lo
        // hacía perseguir un problema inexistente. Se dice lo que es, sin enlace.
        // «El asiento no está cuadrado. Total Debe (X) no coincide con Total Haber (Y)» SIN ninguna
        // cuenta faltante (si faltara una, el Service lo dice con su nombre antes de llegar aquí):
        // las reglas arman un asiento cojo con todas las cuentas puestas — un caso que el armado no
        // contempla (p. ej. el egreso 001-001-000000293, que cruzaba una nota de crédito). Mandar a
        // «Configure las cuentas» hacía buscar una cuenta que ya estaba. Se dice lo que es y cómo
        // corregirlo: la pestaña Asiento contable propone las líneas y deja guardarlas a mano.
        if (str_contains($m, 'no está cuadrado')) {
            $this->agregarAccion('', '', "Algunos asientos de {$nombreModulo} no cuadran aunque las cuentas estén configuradas "
                . '(el Debe y el Haber que arman las reglas no coinciden). Abra cada documento → pestaña Asiento contable: '
                . 'revise las líneas que propone, corrija la que falta o sobra y pulse «Guardar asiento»');
            return;
        }
        if (str_contains($m, 'supera el máximo de ajuste')) {
            // En compras el comprobante electrónico no se puede corregir: la pestaña deja
            // registrar el asiento a mano (ComprasService::registrarAsientoManual).
            $comoSeResuelve = $clave === 'compras'
                ? 'Abra el documento → pestaña Asiento contable: si es electrónico, registre ahí el asiento a mano; si es físico, corrija sus totales'
                : 'Abra el documento → pestaña Asiento contable para ver el detalle exacto';
            $this->agregarAccion('', '', "Algunos asientos de {$nombreModulo} no cuadran aunque las cuentas estén configuradas: "
                . 'el importe total no es subtotal + IVA (ICE u otro impuesto, o totales del comprobante inconsistentes). '
                . $comoSeResuelve);
            return;
        }
        // Asiento sin ninguna línea con valor con las cuentas ya asignadas (ensamblarAdquisicion):
        // el documento no tiene detalle, o lo tiene en cero. Tampoco es configuración.
        if (str_contains($m, 'el detalle está vacío o en cero')) {
            $this->agregarAccion('', '', "Algunos documentos de {$nombreModulo} no tienen líneas con valor (detalle vacío o en cero): "
                . 'revise el documento; si está bien, comuníquese con soporte');
            return;
        }
        // "El asiento no está cuadrado" / "no cuadra" también es configuración: el builder omite la
        // línea cuya cuenta no encontró y el asiento queda cojo. Cae a la acción de la sección.
        if (!str_contains($m, 'cuenta') && !str_contains($m, 'configur') && !str_contains($m, 'cuadr')) {
            // Los mensajes de negocio (asiento migrado, documento sin datos, etc.) se entienden
            // solos: se muestran tal cual. Solo lo técnico (errores de base de datos, clases PHP)
            // se reemplaza por "comuníquese con soporte"; el texto real queda en el log.
            $esTecnico = preg_match('/sqlstate|pdoexception|exception|error de sintaxis|undefined|stack trace|\.php/i', $motivo)
                || mb_strlen($motivo) > 220;
            $this->agregarAccion('', '', $esTecnico
                ? "Algunos asientos de {$nombreModulo} no se pudieron generar por un error técnico: comuníquese con soporte"
                : "Algunos asientos de {$nombreModulo} no se pudieron generar: " . rtrim($motivo, ". "));
            return;
        }

        if ($area === null) {
            $this->agregarAccion('', '', "Revise la configuración contable de {$nombreModulo}");
            return;
        }

        // Solo en ventas/compras vale la pena nombrar la cartera: es la cuenta que el usuario
        // reconoce y la que más falta. En el resto el texto genérico de la sección basta.
        $concepto = null;
        if (in_array($area['tipo'], ['ventas_factura', 'recibos_venta', 'adquisiciones_compras'], true)) {
            if (str_contains($m, 'por pagar')) {
                $concepto = 'la Cuenta por Pagar';
            } elseif (str_contains($m, 'por cobrar')) {
                $concepto = 'la Cuenta por Cobrar';
            }
        }

        // Cascada "la entidad manda": si el cliente/proveedor del documento tiene cuentas propias,
        // el hueco está en SU configuración (o en la General que la complementa), no solo en la
        // General — se dice "en algunos proveedores" y el enlace abre esa sección.
        $conReglas = 0;
        if (!empty($area['entidad'])) {
            [$tipoRef, $tablaDoc, $colEntidad] = $area['entidad'];
            $conReglas = (new \App\repositories\modulos\AsientoProgramadoRepository())
                ->contarDocumentosConEntidadConReglas($tablaDoc, $colEntidad, $tipoRef, $area['tipo'], $ids);
            if ($conReglas > 0) {
                $plural = $tipoRef === 'proveedor' ? 'proveedores' : 'clientes';
                $this->agregarAccion(
                    $area['tipo'],
                    $tipoRef,
                    'Falta configurar ' . ($concepto ?? 'algunas cuentas contables') . " en algunos {$plural} con cuentas propias ({$area['nombre']})",
                    "Falta configurar algunas cuentas contables en algunos {$plural} con cuentas propias ({$area['nombre']})"
                );
            }
        }
        if ($conReglas < count($ids)) {
            $generico = "Configure las cuentas contables de {$area['nombre']}";
            $this->agregarAccion(
                $area['tipo'],
                $area['seccion'] ?? 'general',
                $concepto !== null ? "Falta configurar {$concepto} en {$area['nombre']}" : $generico,
                $generico
            );
        }
    }

    /** ¿Al menos uno de estos módulos genera asientos en la empresa de la corrida? */
    private function algunoContabiliza(array $claves): bool
    {
        if ($this->idEmpresa <= 0) {
            return true;
        }
        $interruptor = ContabilidadInterruptorService::crear();
        foreach ($claves as $c) {
            if ($interruptor->contabiliza($this->idEmpresa, $c)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Acción «formas de cobro/pago sin cuenta» NOMBRANDO las formas, que toma del motivo
     * (AsientoBuilderService::lineasFormas(): «La forma de pago «X» (inactiva) no tiene cuenta…»;
     * Conciliación de Tarjetas usa comillas rectas). Son formas que un documento YA usa.
     */
    private function accionFormaSinCuenta(string $flujo, string $motivo): void
    {
        if (preg_match_all('/forma de ' . $flujo . '(?: destino)? [«"]([^»"]+)[»"]( \(inactiva\))?/iu', $motivo, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $x) {
                $this->formasSinCuenta[$flujo][trim($x[1])] = !empty($x[2]);
            }
        }
        $this->accionesSinCuenta(
            $this->formasSinCuenta[$flujo],
            ['la forma de ' . $flujo, 'las formas de ' . $flujo, 'inactiva', 'inactivas', 'la', 'las'],
            'cobros_pagos', $flujo === 'cobro' ? 'cobros' : 'pagos', 'Cobros y Pagos',
            'Formas de Cobros y Pagos (editar la forma → Cuenta Contable)',
            "Algunas formas de {$flujo} no tienen cuenta contable (Cobros y Pagos)"
        );
    }

    /**
     * Igual que accionFormaSinCuenta() para los conceptos (opciones) de Ingresos y Egresos, que
     * AsientoBuilderService::registrarFaltanteContrapartida() nombra: «El concepto «X» (inactivo)…».
     */
    private function accionConceptoSinCuenta(bool $esEgreso, string $motivo): void
    {
        $flujo = $esEgreso ? 'egreso' : 'ingreso';
        if (preg_match_all('/concepto [«"]([^»"]+)[»"]( \(inactivo\))? no tiene cuenta/iu', $motivo, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $x) {
                $this->conceptosSinCuenta[$flujo][trim($x[1])] = !empty($x[2]);
            }
        }
        $plural = $esEgreso ? 'egresos' : 'ingresos';
        $this->accionesSinCuenta(
            $this->conceptosSinCuenta[$flujo],
            ["el concepto de {$plural}", "los conceptos de {$plural}", 'inactivo', 'inactivos', 'lo', 'los'],
            'ingresos_egresos', $plural, 'Ingresos y Egresos',
            'Opciones de Ingreso/Egreso (editar el concepto → Cuenta contable)',
            "Algunos conceptos de {$plural} no tienen cuenta contable (Ingresos y Egresos)"
        );
    }

    /**
     * Arma las líneas del aviso para formas / conceptos sin cuenta, en DOS grupos:
     *  - Activos: enlace a su sección de Configuración Contable (tipo + sección), donde aparecen.
     *  - Inactivos: Configuración Contable solo lista los activos, así que no aparecerían ahí; la
     *    línea dice que se configuran en el módulo propio ($dondeInactivos) — sin enlace — y que
     *    siguen necesitando cuenta porque hay documentos que ya los usan.
     * Cada línea se reescribe al sumarse nombres de otros documentos (una por grupo y flujo).
     *
     * @param array<string,bool> $items  nombre => inactivo
     * @param string[] $txt  [singular, plural, «inactivo» singular, plural, pronombre singular, plural]
     */
    private function accionesSinCuenta(array $items, array $txt, string $tipo, string $seccion,
                                       string $nombreSeccion, string $dondeInactivos, string $generico): void
    {
        [$sing, $plur, $inacS, $inacP, $pronS, $pronP] = $txt;
        $lista = function (array $nombres, string $sufijo) use ($sing, $plur): string {
            $muestra = array_map(fn($n) => '«' . $n . '»', array_slice($nombres, 0, 5));
            $resto = count($nombres) - count($muestra);
            return ucfirst(count($nombres) === 1 ? $sing : $plur) . ' ' . implode(', ', $muestra)
                . ($resto > 0 ? " y {$resto} más" : '')
                . (count($nombres) === 1 ? ' no tiene' : ' no tienen') . ' cuenta contable' . $sufijo;
        };

        $activos   = array_keys(array_filter($items, fn($inactivo) => !$inactivo));
        $inactivos = array_keys(array_filter($items, fn($inactivo) => $inactivo));

        // Sin nombres en el motivo (texto antiguo o sin nombre): la línea genérica de siempre.
        if (!$items) {
            $this->fijarAccion($tipo . '|' . $seccion, $tipo, $seccion, $generico);
            return;
        }
        if ($activos) {
            $this->fijarAccion($tipo . '|' . $seccion, $tipo, $seccion, $lista($activos, " ({$nombreSeccion})"));
        }
        if ($inactivos) {
            $esUno = count($inactivos) === 1;
            $this->fijarAccion(
                'inactivos|' . $tipo . '|' . $seccion, '', '',
                $lista($inactivos, '') . ' y ' . ($esUno ? "está {$inacS}" : "están {$inacP}")
                . ': por eso no ' . ($esUno ? 'aparece' : 'aparecen') . ' en Configuración Contable. '
                . ($esUno ? 'Asígnele' : 'Asígneles') . " la cuenta en {$dondeInactivos}; "
                . 'aunque ' . ($esUno ? "esté {$inacS}" : "estén {$inacP}") . ', hay documentos que ya ' . ($esUno ? $pronS : $pronP) . ' usan'
            );
        }
    }

    /** Crea o reescribe una acción por su clave (líneas que se completan con cada documento). */
    private function fijarAccion(string $clave, string $tipo, string $seccion, string $texto): void
    {
        $this->acciones[$clave] = [
            'clave'         => $clave,
            'texto'         => $texto,
            'textoGenerico' => $texto,
            'tipo'          => $tipo,
            'seccion'       => $seccion,
            'dependeDe'     => null,
            'detalles'      => $this->acciones[$clave]['detalles'] ?? [], // se conservan al reescribir
        ];
        $this->adjuntarDetalle($clave);
    }

    /**
     * Agrega una acción: UNA línea por sección de Configuración Contable (tipo + sección). Si a la
     * misma sección le llegan faltas distintas (ej. la Cuenta por Pagar en unas compras y el IVA en
     * otras), la línea pasa a su texto genérico ("Configure las cuentas contables de …") en vez de
     * repetir la sección. Las acciones sin enlace (tipo vacío) se distinguen por su texto.
     */
    private function agregarAccion(string $tipo, string $seccion, string $texto, ?string $textoGenerico = null, ?string $dependeDe = null): void
    {
        $textoGenerico ??= $texto;
        // Sin enlace (tipo vacío) la línea se agrupa por su texto, ignorando los números: un mismo
        // motivo que cita "asiento #123" y "asiento #456" es una sola línea, no una por documento.
        $clave = $tipo !== '' ? $tipo . '|' . $seccion : '|' . preg_replace('/\d+/', '#', $texto);
        if (isset($this->acciones[$clave])) {
            $previa = &$this->acciones[$clave];
            if ($previa['texto'] !== $texto) {
                $previa['texto'] = $previa['textoGenerico'];
            }
            // Si la misma falta llega también de forma directa, ya no es solo una dependencia.
            if ($dependeDe === null) {
                $previa['dependeDe'] = null;
            }
            unset($previa);
            $this->adjuntarDetalle($clave);
            return;
        }
        $this->acciones[$clave] = [
            'clave'         => $clave,
            'texto'         => $texto,
            'textoGenerico' => $textoGenerico,
            'tipo'          => $tipo,
            'seccion'       => $seccion,
            'dependeDe'     => $dependeDe,
            'detalles'      => [], // qué documentos / de quién / qué cuentas (ver detalleDeLote)
        ];
        $this->adjuntarDetalle($clave);
    }
}
