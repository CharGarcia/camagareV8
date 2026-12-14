<?php

declare(strict_types=1);

namespace App\Services\MigracionMysql;

use App\core\Database;
use PDO;
use Throwable;

/**
 * Migración desde la BD MySQL del sistema anterior hacia el sistema nuevo (PostgreSQL).
 * Fase actual: ANÁLISIS/RESUMEN (solo lectura) — cuenta cuántos registros hay por
 * entidad para la empresa seleccionada, antes de migrar.
 * La transferencia real por entidad se implementa por fases (catálogos → documentos → cobros).
 */
class MigracionMysqlService
{
    // Alumnos (campus, niveles, alumnos activos con matrícula, horario, servicios y descuentos).
    use MigracionAlumnosTrait;

    /**
     * Entidades migrables: clave => [label, tabla, fecha (columna de fecha o null), tipo].
     * `tipo` (catalogo|documento) ajusta la estimación de tiempo. Todas filtran por ruc_empresa.
     */
    public const ENTIDADES = [
        // Prerequisito de Contabilidad y de la configuración contable: ambas apuntan a cuentas.
        'plan_cuentas'      => ['label' => 'Plan de cuentas',                  'tabla' => 'plan_cuentas',               'fecha' => null,             'tipo' => 'catalogo'],
        // Vendedores va ANTES que Clientes: cada cliente trae su vendedor asignado (viejo
        // `clientes.id_vendedor`) y necesita el mapa de vendedores ya construido para resolverlo.
        'vendedores'        => ['label' => 'Vendedores',                       'tabla' => 'vendedores',                 'fecha' => 'fecha_registro', 'tipo' => 'catalogo'],
        'clientes'          => ['label' => 'Clientes',                         'tabla' => 'clientes',                   'fecha' => 'fecha_agregado', 'tipo' => 'catalogo'],
        // Marcas va ANTES que Productos: el viejo guarda la marca del producto en la tabla puente
        // `marca_producto` (no en `productos_servicios`), así que el enlace producto → marca necesita el
        // mapa de marcas ya construido. Si se migra después, al re-correr Marcas los productos ya
        // migrados se enlazan igual (ver enlazarMarcasEnProductos).
        'marcas'            => ['label' => 'Marcas',                           'tabla' => 'marca',                      'fecha' => null,             'tipo' => 'catalogo'],
        'productos'         => ['label' => 'Productos y servicios',            'tabla' => 'productos_servicios',        'fecha' => 'fecha_agregado', 'tipo' => 'catalogo'],
        'proveedores'       => ['label' => 'Proveedores',                      'tabla' => 'proveedores',                'fecha' => 'fecha_agregado', 'tipo' => 'catalogo'],
        'bodegas'           => ['label' => 'Bodegas',                          'tabla' => 'bodega',                     'fecha' => null,             'tipo' => 'catalogo'],
        // Módulo Alumnos: DESPUÉS de Clientes y Productos (cada alumno enlaza su representante y sus
        // servicios). Campus y niveles ANTES que alumnos (la matrícula vigente apunta a ellos).
        'alumnos_campus'    => ['label' => 'Alumnos: campus',                  'tabla' => 'campus_alumnos',             'fecha' => null,             'tipo' => 'catalogo'],
        'alumnos_niveles'   => ['label' => 'Alumnos: niveles / cursos',        'tabla' => 'nivel_alumnos',              'fecha' => null,             'tipo' => 'catalogo'],
        // Solo ACTIVOS (estado_alumno = '1'); los pasivos no se migran. Trae matrícula, horario,
        // servicios a facturar (detalle_por_facturar) con su descuento, cliente y serie.
        'alumnos'           => ['label' => 'Alumnos activos (con horario, servicios y descuentos)', 'tabla' => 'alumnos', 'fecha' => null,         'tipo' => 'catalogo', 'filtro' => "estado_alumno = '1'"],
        // Responsables de traslado/entrega (repartidores) del viejo `responsable_traslado` (por ruc_empresa).
        // Se relacionan luego en pedidos y consignaciones. Conviene migrarlo ANTES de esos documentos.
        'responsables_traslado' => ['label' => 'Responsables de traslado/entrega', 'tabla' => 'responsable_traslado', 'fecha' => null,      'tipo' => 'catalogo', 'filtro' => 'status = 1'],
        // Vehículos del viejo: `vehiculos` guarda UNA copia por orden de servicio (snapshot), así que
        // se consolida por PLACA (un vehículo por placa, con los datos de su orden más reciente).
        // DESPUÉS de Clientes (enlaza el cliente de la última orden) y ANTES de Car-Wash (las órdenes
        // reutilizan el vehículo por placa). 'contar' = placas distintas, no filas.
        'vehiculos'         => ['label' => 'Vehículos (uno por placa)',         'tabla' => 'vehiculos',                  'fecha' => null,             'tipo' => 'catalogo', 'filtro' => "TRIM(placa) <> ''",
                                'contar' => "COUNT(DISTINCT UPPER(REGEXP_REPLACE(placa, '[^A-Za-z0-9]', '')))"],
        // La tabla vieja de empleados filtra por id_empresa (id viejo), NO por ruc_empresa; se resuelve
        // vía empresas (LEFT(ruc,10)). Marcado con 'ruc_via_empresa' para el conteo/análisis.
        'empleados'         => ['label' => 'Empleados',                        'tabla' => 'empleados',                  'fecha' => null,             'tipo' => 'catalogo', 'ruc_via_empresa' => true],
        // Novedades de nómina del viejo → tabla `novedades` nueva. Filtra por id_empresa (id viejo) vía
        // empresas, igual que empleados. DEBE ir DESPUÉS de Empleados (enlaza al empleado ya migrado).
        'novedades'         => ['label' => 'Novedades de nómina',              'tabla' => 'novedades',                  'fecha' => 'fecha_novedad',  'tipo' => 'catalogo', 'ruc_via_empresa' => true],
        // Roles de pago y quincenas del viejo (agregados por empleado/mes) → rol_cabecera/rol_detalle/
        // rol_detalle_rubro (resumen). DESPUÉS de Empleados y Novedades: enlazan al empleado y concilian
        // las novedades de su período (aplica_en) como pagadas.
        'roles_pago'        => ['label' => 'Roles de pago (mensual)',           'tabla' => 'rolespago',                  'fecha' => 'datecreated',    'tipo' => 'catalogo', 'ruc_via_empresa' => true],
        'quincenas'         => ['label' => 'Quincenas',                        'tabla' => 'quincenas',                  'fecha' => 'datecreated',    'tipo' => 'catalogo', 'ruc_via_empresa' => true],
        // Formas de cobro/pago (opciones: efectivo, caja chica…) y cuentas bancarias → empresa_formas_pago.
        // DEBEN ir antes de ingresos/egresos: sus pagos enlazan a estas formas.
        'formas_pago'       => ['label' => 'Formas de cobro/pago (efectivo, caja…)', 'tabla' => 'opciones_cobros_pagos', 'fecha' => null,             'tipo' => 'catalogo'],
        'cuentas_bancarias' => ['label' => 'Cuentas bancarias (formas de pago)', 'tabla' => 'cuentas_bancarias',        'fecha' => null,             'tipo' => 'catalogo'],
        // Facturas y recibos PROGRAMADOS del viejo (clientes_*_programados + detalle_por_facturar con
        // referencia CLIENTE{id} / RECIBO{id}) → módulo Suscripciones. Después de Clientes y Productos.
        // Solo programas con productos y cuyo cliente tuvo documentos desde 2025 (ver migrarSuscripciones).
        'suscripciones_fact' => ['label' => 'Suscripciones: facturas programadas', 'tabla' => 'clientes_facturas_programadas', 'fecha' => null, 'tipo' => 'catalogo'],
        'suscripciones_rec'  => ['label' => 'Suscripciones: recibos programados',  'tabla' => 'clientes_recibos_programados',  'fecha' => null, 'tipo' => 'catalogo'],
        'facturas'          => ['label' => 'Facturas de venta',                'tabla' => 'encabezado_factura',         'fecha' => 'fecha_factura',  'tipo' => 'documento'],
        'notas_credito'     => ['label' => 'Notas de crédito',                 'tabla' => 'encabezado_nc',              'fecha' => 'fecha_nc',       'tipo' => 'documento'],
        'retenciones_venta' => ['label' => 'Retenciones en venta',             'tabla' => 'encabezado_retencion_venta', 'fecha' => 'fecha_emision',  'tipo' => 'documento'],
        'retenciones_compra' => ['label' => 'Retenciones en compra',           'tabla' => 'encabezado_retencion',       'fecha' => 'fecha_emision',  'tipo' => 'documento'],
        'recibos'           => ['label' => 'Recibos de venta',                 'tabla' => 'encabezado_recibo',          'fecha' => 'fecha_recibo',   'tipo' => 'documento'],
        'liquidaciones'     => ['label' => 'Liquidaciones de compra',           'tabla' => 'encabezado_liquidacion',     'fecha' => 'fecha_liquidacion', 'tipo' => 'documento'],
        'guias'             => ['label' => 'Guías de remisión',                 'tabla' => 'encabezado_gr',              'fecha' => 'fecha_gr',       'tipo' => 'documento'],
        'compras'           => ['label' => 'Compras',                          'tabla' => 'encabezado_compra',          'fecha' => 'fecha_compra',   'tipo' => 'documento'],
        'ingresos'          => ['label' => 'Cobros (ingresos)',                 'tabla' => 'ingresos_egresos',           'fecha' => 'fecha_ing_egr',  'tipo' => 'documento', 'filtro' => "tipo_ing_egr = 'INGRESO'"],
        'egresos'           => ['label' => 'Pagos (egresos)',                   'tabla' => 'ingresos_egresos',           'fecha' => 'fecha_ing_egr',  'tipo' => 'documento', 'filtro' => "tipo_ing_egr = 'EGRESO'"],
        'contabilidad'      => ['label' => 'Contabilidad (asientos)',            'tabla' => 'encabezado_diario',          'fecha' => 'fecha_asiento',  'tipo' => 'documento'],
        'proformas'         => ['label' => 'Proformas (cotizaciones)',           'tabla' => 'encabezado_proforma',        'fecha' => 'fecha_proforma', 'tipo' => 'documento'],
        'pedidos'           => ['label' => 'Pedidos',                          'tabla' => 'encabezado_pedido',          'fecha' => 'datecreated',    'tipo' => 'documento'],
        'consignaciones'    => ['label' => 'Consignaciones de venta',            'tabla' => 'encabezado_consignacion',    'fecha' => 'fecha_consignacion', 'tipo' => 'documento', 'filtro' => "operacion = 'ENTRADA'"],
        'consignaciones_fact' => ['label' => 'Facturación de consignación',       'tabla' => 'encabezado_consignacion',    'fecha' => 'fecha_consignacion', 'tipo' => 'documento', 'filtro' => "operacion = 'FACTURA'"],
        'consignaciones_ret' => ['label' => 'Retornos de consignación',           'tabla' => 'encabezado_consignacion',    'fecha' => 'fecha_consignacion', 'tipo' => 'documento', 'filtro' => "operacion LIKE 'DEVOL%'"],
        'cambios_producto'  => ['label' => 'Cambios de productos',               'tabla' => 'cambio_productos_facturados', 'fecha' => 'fecha_cambio',  'tipo' => 'documento'],
        // Órdenes de servicio del viejo (módulo orden_mecanica) → módulo Car-Wash. DESPUÉS de Facturas y
        // Recibos: enlaza cada orden con el documento en que se emitió (registros_facturados).
        'carwash'           => ['label' => 'Órdenes de servicio (Car-Wash / mecánica)', 'tabla' => 'encabezado_mecanica', 'fecha' => 'fecha_recepcion', 'tipo' => 'documento'],
        // Historial de "aprobar inventario" (cargas por Excel en cuarentena) → inventario_cargas.
        // Solo registro: NO re-aplica al kardex (ese se migra en 'inventario'). El detalle solo se
        // recupera para las APROBADAS (sus movimientos quedaron en `inventarios` por `referencia`).
        'cargas_inventario' => ['label' => 'Cargas de inventario (aprobaciones)', 'tabla' => 'aprobaciones_inventario',  'fecha' => 'fecha_registro', 'tipo' => 'documento', 'filtro' => "modulo = 'INVENTARIOS'"],
        // Inventario va al FINAL: es el libro (kardex) que consolida los movimientos de todos los
        // documentos. Al migrarlo después de consignaciones/retornos, sus movimientos migrados se
        // ENLAZAN a esos documentos (referencia_tipo/id) desde la primera pasada. Ver migrarInventario().
        'inventario'        => ['label' => 'Inventario (kardex)',               'tabla' => 'inventarios',                'fecha' => 'fecha_registro', 'tipo' => 'catalogo'],
    ];

    /** Segundos estimados por registro según tipo (aprox., calibrado en pruebas). */
    private const SEG_POR_REG = ['catalogo' => 0.012, 'documento' => 0.04];

    /**
     * Resumen de cuántos registros hay por entidad para la empresa (por RUC base,
     * incluye todos los establecimientos del contribuyente). Solo lectura.
     *
     * @param string[] $entidades  claves a incluir; vacío = todas
     * @return array<string,array{label:string,tabla:string,total:?int,error:?string}>
     */
    public function analizar(string $rucEmpresa, array $entidades = []): array
    {
        $pdo  = LegacyMysqlConnection::get();
        $base = substr(preg_replace('/\D+/', '', $rucEmpresa), 0, 10);

        $out = [];
        foreach (self::ENTIDADES as $key => $def) {
            if (!empty($entidades) && !in_array($key, $entidades, true)) {
                continue;
            }
            $fecha = $def['fecha'] ?? null;
            $fila = ['label' => $def['label'], 'tabla' => $def['tabla'], 'total' => null, 'fecha_min' => null, 'fecha_max' => null, 'est_segundos' => 0, 'error' => null];
            try {
                $sel = ($def['contar'] ?? 'COUNT(*)') . " AS n";
                if ($fecha) {
                    $sel .= ", MIN(CASE WHEN `$fecha` >= '2000-01-01' THEN `$fecha` END) AS fmin, MAX(`$fecha`) AS fmax";
                }
                $whereF = (!empty($def['ruc_via_empresa'])
                        ? "id_empresa IN (SELECT id FROM empresas WHERE LEFT(ruc, 10) = :b)"
                        : "ruc_empresa LIKE CONCAT(:b, '%')")
                    . (!empty($def['filtro']) ? " AND " . $def['filtro'] : "");
                $st = $pdo->prepare("SELECT $sel FROM `{$def['tabla']}` WHERE $whereF");
                $st->execute([':b' => $base]);
                $row = $st->fetch();
                $fila['total'] = (int) $row['n'];
                if ($fecha) {
                    $fila['fecha_min'] = self::fechaCorta($row['fmin'] ?? null);
                    $fila['fecha_max'] = self::fechaCorta($row['fmax'] ?? null);
                }
                $rate = self::SEG_POR_REG[$def['tipo'] ?? 'catalogo'] ?? 0.02;
                $fila['est_segundos'] = (int) ceil($fila['total'] * $rate);
            } catch (Throwable $e) {
                $fila['error'] = substr($e->getMessage(), 0, 140);
            }
            $out[$key] = $fila;
        }
        return $out;
    }

    /**
     * Verificación de la migración de una empresa (SOLO LECTURA). Devuelve:
     *  - 'cobertura': por entidad, cuántas hay en el viejo (base) vs. cuántas quedaron migradas (mapa) → faltan.
     *  - 'hallazgos': problemas de integridad/relaciones en lo ya migrado (cabeceras sin detalle, retención sin
     *    documento, asientos descuadrados/sin líneas, registros migrados que luego se eliminaron, etc.).
     * No modifica nada. Cada chequeo va en try/catch: si una tabla/columna no existe, se omite ese chequeo.
     */
    public function verificarMigracion(int $idEmpresa, string $ruc): array
    {
        $pg = Database::getConnection();

        // A) Cobertura: viejo (conteo por RUC base) vs migrado (conteo del mapa).
        // Guarda: sin un RUC base de 10 dígitos, analizar() haría `LIKE '%'` y contaría TODA la base
        // vieja (todas las empresas). Si el RUC no es válido, se omite el conteo viejo (queda en 0).
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $viejo = (strlen($base) === 10) ? $this->analizar($ruc) : [];
        $mapCounts = [];
        $stm = $pg->prepare("SELECT entidad, COUNT(*) AS n FROM migracion_mysql_map WHERE id_empresa = ? GROUP BY entidad");
        $stm->execute([$idEmpresa]);
        foreach ($stm->fetchAll(PDO::FETCH_ASSOC) as $r) { $mapCounts[(string) $r['entidad']] = (int) $r['n']; }

        $cobertura = [];
        foreach (self::ENTIDADES as $key => $def) {
            $vi = (int) ($viejo[$key]['total'] ?? 0);
            $mi = (int) ($mapCounts[$key] ?? 0);
            if ($vi === 0 && $mi === 0) { continue; } // entidad sin datos en ambos lados: no aplica
            $cobertura[] = ['label' => $def['label'], 'viejo' => $vi, 'migrado' => $mi, 'faltan' => max(0, $vi - $mi)];
        }

        // B) Hallazgos de integridad. Cada chequeo recibe el SQL de las filas "ofensoras" (con una columna
        // `clave` para la muestra) y reporta cuántas hay + hasta 5 ejemplos.
        $hallazgos = [];
        $chk = function (string $tipo, string $desc, string $ofensores, array $params) use ($pg, &$hallazgos): void {
            try {
                $sc = $pg->prepare("SELECT COUNT(*) FROM ($ofensores) x");
                $sc->execute($params);
                $n = (int) $sc->fetchColumn();
                if ($n <= 0) { return; }
                $sm = $pg->prepare("SELECT clave FROM ($ofensores) x WHERE clave IS NOT NULL AND clave <> '' LIMIT 5");
                $sm->execute($params);
                $muestra = implode(', ', array_map('strval', $sm->fetchAll(PDO::FETCH_COLUMN)));
                $hallazgos[] = ['tipo' => $tipo, 'descripcion' => $desc, 'cantidad' => $n, 'muestra' => $muestra];
            } catch (Throwable $e) { /* tabla/columna ausente en esta instalación → se omite el chequeo */ }
        };
        $qEnt = fn(string $e): string => $pg->quote($e);

        // Cabeceras migradas sin ninguna línea de detalle (genérico, por REVERT_DOC: el 1er "hijo" es el detalle).
        foreach (self::REVERT_DOC as $ent => $def) {
            $hijos = $def['hijos'] ?? [];
            if (empty($hijos)) { continue; }
            [$detTabla, $fk] = $hijos[0];
            $lbl = self::ENTIDADES[$ent]['label'] ?? $ent;
            $chk('sin_detalle', "$lbl: cabeceras migradas SIN detalle",
                "SELECT m.clave_natural AS clave
                   FROM {$def['cab']} c
                   JOIN migracion_mysql_map m ON m.id_destino = c.id AND m.entidad = {$qEnt($ent)} AND m.id_empresa = c.id_empresa AND m.vinculado = false
                  WHERE c.id_empresa = :e AND c.eliminado = false
                    AND NOT EXISTS (SELECT 1 FROM $detTabla d WHERE d.$fk = c.id)",
                [':e' => $idEmpresa]);
        }

        // Retención de compra migrada sin documento sustentado (ni factura ni liquidación).
        $chk('ret_sin_doc', "Retención de compra sin factura ni liquidación vinculada",
            "SELECT (rc.establecimiento || '-' || rc.punto_emision || '-' || rc.secuencial) AS clave
               FROM retencion_compra_cabecera rc
               JOIN migracion_mysql_map m ON m.id_destino = rc.id AND m.entidad = 'retenciones_compra' AND m.id_empresa = rc.id_empresa AND m.vinculado = false
              WHERE rc.id_empresa = :e AND rc.eliminado = false AND rc.id_compra IS NULL AND rc.id_liquidacion IS NULL",
            [':e' => $idEmpresa]);

        // Cobros migrados cuya línea de factura/recibo no enlaza a ningún documento vivo: el cobro
        // existe pero la factura sigue apareciendo pendiente. Se corrige re-ejecutando Ingresos,
        // Facturas o Recibos (cruzarCobrosConDocumentos).
        foreach (['FACTURA' => ['ventas_cabecera', 'factura'], 'RECIBO' => ['recibos_venta_cabecera', 'recibo']] as $tipoDoc => [$tablaDoc, $nombreDoc]) {
            $chk('cobro_sin_enlace', "Cobros migrados sin enlazar a su $nombreDoc (el documento aparece pendiente aunque esté cobrado)",
                "SELECT (c.numero_ingreso || ' → ' || COALESCE(d.numero_documento, 's/n')) AS clave
                   FROM ingresos_detalle d
                   JOIN ingresos_cabecera c   ON c.id = d.id_ingreso
                   JOIN migracion_mysql_map m ON m.id_empresa = c.id_empresa AND m.entidad = 'ingresos' AND m.id_destino = c.id
                  WHERE c.id_empresa = :e AND c.eliminado = false AND c.estado <> 'anulado'
                    AND d.tipo_documento = {$qEnt($tipoDoc)}
                    AND (d.id_referencia_documento IS NULL
                         OR NOT EXISTS (SELECT 1 FROM $tablaDoc z
                                         WHERE z.id = d.id_referencia_documento
                                           AND z.id_empresa = c.id_empresa AND z.eliminado = false))",
                [':e' => $idEmpresa]);
        }

        // Asientos migrados descuadrados o sin detalle.
        $chk('asiento_descuadrado', "Asientos contables descuadrados (debe ≠ haber)",
            "SELECT numero_comprobante AS clave FROM asientos_contables_cabecera
              WHERE id_empresa = :e AND eliminado = false AND modulo_origen = 'migracion' AND ABS(total_debe - total_haber) > 0.01",
            [':e' => $idEmpresa]);
        $chk('asiento_sin_detalle', "Asientos contables migrados sin líneas de detalle",
            "SELECT numero_comprobante AS clave FROM asientos_contables_cabecera ac
              WHERE ac.id_empresa = :e AND ac.eliminado = false AND ac.modulo_origen = 'migracion'
                AND NOT EXISTS (SELECT 1 FROM asientos_contables_detalle d WHERE d.id_asiento = ac.id)",
            [':e' => $idEmpresa]);

        // Registros migrados por esta migración (vinculado=false) que luego fueron ELIMINADOS (genérico por DESTINO_TABLA).
        foreach (self::DESTINO_TABLA as $ent => $tabla) {
            $lbl = self::ENTIDADES[$ent]['label'] ?? $ent;
            $chk('destino_eliminado', "$lbl: registros migrados que fueron eliminados",
                "SELECT m.clave_natural AS clave
                   FROM migracion_mysql_map m
                   JOIN $tabla t ON t.id = m.id_destino AND t.id_empresa = m.id_empresa
                  WHERE m.id_empresa = :e AND m.entidad = {$qEnt($ent)} AND m.vinculado = false AND t.eliminado = true",
                [':e' => $idEmpresa]);
        }

        return ['cobertura' => $cobertura, 'hallazgos' => $hallazgos];
    }

    /**
     * Filtro por establecimiento (opcional). Cuando están fijados:
     *  - estabOrigen (3 díg.): solo se traen los documentos del viejo cuyo ruc_empresa termina en ese
     *    establecimiento (ver clausulaEstabOrigen).
     *  - estabDestino (3 díg.): TODO cae en ese establecimiento del sistema nuevo (getEstablecimientoId
     *    lo respeta), sin cambiar la serie del documento.
     */
    private ?string $estabOrigen = null;
    private ?string $estabDestino = null;

    /** Normaliza un código de establecimiento a 3 dígitos, o null si viene vacío. */
    private static function normEstab($v): ?string
    {
        $d = preg_replace('/\D/', '', (string) $v);
        return $d === '' ? null : str_pad($d, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Cláusula SQL para filtrar el ORIGEN por establecimiento: `AND {col} = 'baseEstab'` (ruc de 13
     * dígitos). Devuelve '' si no hay filtro de establecimiento. $col suele ser 'ruc_empresa' o un alias.
     */
    private function clausulaEstabOrigen(string $col, string $base, PDO $mysql): string
    {
        if ($this->estabOrigen === null) { return ''; }
        return " AND $col = " . $mysql->quote($base . $this->estabOrigen);
    }

    /**
     * Migra una entidad de la empresa (idempotente vía migracion_mysql_map).
     * @return array contadores del proceso
     */
    public function migrar(string $entidad, int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null, $estabOrigen = null, $estabDestino = null): array
    {
        $this->estabOrigen  = self::normEstab($estabOrigen);
        $this->estabDestino = self::normEstab($estabDestino);
        $pg = Database::getConnection();
        // ANTES de cualquier reconciliación/salto por mapa: sana las entradas COLGADAS del mapa
        // (documentos que el mapa dice migrados pero cuya fila destino ya no existe, borrada por
        // fuera). Sin esto, la re-corrida los da por "ya migrados" y NUNCA los re-inserta → el
        // módulo queda vacío aunque el resumen diga que sí los trae. Cubre TODAS las entidades
        // (documentos y catálogos) porque el bug aplica a cualquier reconcile/yaMigradoDoc/$done.
        $this->purgarMapaColgado($pg, $idEmpresa, $entidad);
        // Y REVIVE los documentos que la migración insertó y quedaron ELIMINADOS (soft-delete): al
        // re-migrar deben reaparecer. Sin esto, la reconciliación refresca el ambiente pero deja
        // eliminado=true → el listado (filtra eliminado=false) no los muestra aunque diga "ya estaban".
        $revividos = $this->revivirMigrados($pg, $idEmpresa, $entidad);

        $res = $this->ejecutarMigracion($entidad, $idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
        if ($revividos > 0) { $res['revividos'] = $revividos; }
        // Cobros migrados que quedaron sin su factura/recibo: pasa cuando las facturas (o recibos) se
        // eliminan y se vuelven a migrar DESPUÉS de los ingresos — el documento renace con otro id y
        // el cobro queda con el enlace vacío, así que la factura aparece pendiente aunque esté cobrada.
        // Se re-enlaza al terminar cualquiera de las tres entidades, sin importar el orden.
        if (in_array($entidad, ['facturas', 'recibos', 'ingresos'], true)) {
            $reenlazados = $this->cruzarCobrosConDocumentos($pg, $idEmpresa);
            if ($reenlazados > 0) { $res['cobros_reenlazados'] = $reenlazados; }
        }
        return $res;
    }

    /**
     * Cruza los cobros (ingresos) migrados con su FACTURA o RECIBO de venta: llena
     * id_referencia_documento de las líneas 'FACTURA' / 'RECIBO' que quedaron sin documento (vacío, o
     * apuntando a uno que ya no existe) porque el documento se migró —o se re-migró— después del cobro.
     * Empareja por número (establecimiento-punto-secuencial, que la migración guarda en
     * numero_documento) dentro de la empresa; ante números repetidos prefiere el ambiente del ingreso
     * y luego su cliente y, si sigue ambiguo, no enlaza (mejor sin enlace que con uno equivocado).
     * Solo toca ingresos del mapa de migración: nunca los registrados en el sistema nuevo. No cambia
     * valores ni estados. Idempotente. Lo llama migrar() al terminar facturas, recibos e ingresos.
     */
    private function cruzarCobrosConDocumentos(PDO $pg, int $idEmpresa): int
    {
        $total = 0;
        foreach (['FACTURA' => 'ventas_cabecera', 'RECIBO' => 'recibos_venta_cabecera'] as $tipoDoc => $tabla) {
            try {
                $st = $pg->prepare(
                    "UPDATE ingresos_detalle d
                        SET id_referencia_documento = x.id_doc
                       FROM (
                            SELECT d2.id AS id_det,
                                   CASE
                                     WHEN COUNT(v.id) = 1 THEN MIN(v.id)
                                     WHEN COUNT(v.id) FILTER (WHERE v.tipo_ambiente = c.tipo_ambiente) = 1
                                          THEN MIN(v.id) FILTER (WHERE v.tipo_ambiente = c.tipo_ambiente)
                                     WHEN COUNT(v.id) FILTER (WHERE v.tipo_ambiente = c.tipo_ambiente AND v.id_cliente = c.id_cliente) = 1
                                          THEN MIN(v.id) FILTER (WHERE v.tipo_ambiente = c.tipo_ambiente AND v.id_cliente = c.id_cliente)
                                   END AS id_doc
                              FROM ingresos_detalle d2
                              JOIN ingresos_cabecera c   ON c.id = d2.id_ingreso
                              JOIN migracion_mysql_map m ON m.id_empresa = c.id_empresa AND m.entidad = 'ingresos' AND m.id_destino = c.id
                              JOIN $tabla v
                                ON v.id_empresa = c.id_empresa AND v.eliminado = false
                               AND (COALESCE(v.establecimiento,'') || COALESCE(v.punto_emision,'') || COALESCE(v.secuencial,''))
                                   = (LPAD(SPLIT_PART(d2.numero_documento, '-', 1), 3, '0')
                                      || LPAD(SPLIT_PART(d2.numero_documento, '-', 2), 3, '0')
                                      || LPAD(SPLIT_PART(d2.numero_documento, '-', 3), 9, '0'))
                             WHERE c.id_empresa = :e AND c.eliminado = false
                               AND d2.tipo_documento = :t
                               AND d2.numero_documento ~ '^[0-9]{1,3}-[0-9]{1,3}-[0-9]{1,9}$'
                               AND (d2.id_referencia_documento IS NULL
                                    OR NOT EXISTS (SELECT 1 FROM $tabla z
                                                    WHERE z.id = d2.id_referencia_documento
                                                      AND z.id_empresa = c.id_empresa AND z.eliminado = false))
                             GROUP BY d2.id, c.tipo_ambiente, c.id_cliente
                       ) x
                      WHERE d.id = x.id_det AND x.id_doc IS NOT NULL"
                );
                $st->execute([':e' => $idEmpresa, ':t' => $tipoDoc]);
                $total += $st->rowCount();
            } catch (\Throwable $e) {
                // tabla/columna ausente en esta instalación: se omite ese cruce
            }
        }
        return $total;
    }

    /** Despacha la migración de la entidad a su método específico. */
    private function ejecutarMigracion(string $entidad, int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        switch ($entidad) {
            case 'plan_cuentas':
                return $this->migrarPlanCuentasEntidad($idEmpresa, $ruc, $idUsuario);
            case 'clientes':
                return $this->migrarClientes($idEmpresa, $ruc, $idUsuario);
            case 'marcas':
                return $this->migrarMarcas($idEmpresa, $ruc, $idUsuario);
            case 'productos':
                return $this->migrarProductos($idEmpresa, $ruc, $idUsuario);
            case 'proveedores':
                return $this->migrarProveedores($idEmpresa, $ruc, $idUsuario);
            case 'vendedores':
                return $this->migrarVendedores($idEmpresa, $ruc, $idUsuario);
            case 'bodegas':
                return $this->migrarBodegas($idEmpresa, $ruc, $idUsuario);
            case 'responsables_traslado':
                return $this->migrarResponsablesTraslado($idEmpresa, $ruc, $idUsuario);
            case 'vehiculos':
                return $this->migrarVehiculos($idEmpresa, $ruc, $idUsuario);
            case 'alumnos_campus':
            case 'alumnos_niveles':
                return $this->migrarAlumnosCatalogo($entidad, $idEmpresa, $ruc, $idUsuario);
            case 'alumnos':
                return $this->migrarAlumnos($idEmpresa, $ruc, $idUsuario);
            case 'empleados':
                return $this->migrarEmpleados($idEmpresa, $ruc, $idUsuario);
            case 'novedades':
                return $this->migrarNovedades($idEmpresa, $ruc, $idUsuario);
            case 'roles_pago':
                return $this->migrarRolesPago($idEmpresa, $ruc, $idUsuario);
            case 'quincenas':
                return $this->migrarQuincenas($idEmpresa, $ruc, $idUsuario);
            case 'cuentas_bancarias':
                return $this->migrarCuentasBancarias($idEmpresa, $ruc, $idUsuario);
            case 'formas_pago':
                return $this->migrarFormasPago($idEmpresa, $ruc, $idUsuario);
            case 'facturas':
                return $this->migrarFacturas($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'compras':
                return $this->migrarCompras($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'notas_credito':
                return $this->migrarNotasCredito($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'retenciones_compra':
                return $this->migrarRetencionesCompra($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'retenciones_venta':
                return $this->migrarRetencionesVenta($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'recibos':
                return $this->migrarRecibos($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'liquidaciones':
                return $this->migrarLiquidaciones($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'guias':
                return $this->migrarGuias($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'ingresos':
                return $this->migrarIngresos($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'egresos':
                return $this->migrarEgresos($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'inventario':
                return $this->migrarInventario($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'contabilidad':
                return $this->migrarContabilidad($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'proformas':
                return $this->migrarProformas($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'pedidos':
                return $this->migrarPedidos($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'consignaciones':
                return $this->migrarConsignaciones($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'consignaciones_fact':
                return $this->migrarConsignacionesDerivado($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta, 'FACTURA');
            case 'consignaciones_ret':
                return $this->migrarConsignacionesDerivado($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta, 'DEVOLUCION');
            case 'cambios_producto':
                return $this->migrarCambiosProducto($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'suscripciones_fact':
                return $this->migrarSuscripciones('factura', $idEmpresa, $ruc, $idUsuario);
            case 'suscripciones_rec':
                return $this->migrarSuscripciones('recibo', $idEmpresa, $ruc, $idUsuario);
            case 'carwash':
                return $this->migrarCarwash($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            case 'cargas_inventario':
                return $this->migrarCargasInventario($idEmpresa, $ruc, $idUsuario, $limite, $desde, $hasta);
            default:
                return [
                    'entidad' => $entidad, 'total' => 0, 'migrados' => 0, 'vinculados' => 0,
                    'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0, 'no_implementado' => true,
                ];
        }
    }

    /**
     * Mapa de borrado por entidad de DOCUMENTO (no catálogos): cabecera destino + hijos y nietos.
     * 'nietos' = tablas de impuestos que cuelgan del detalle: [tabla, fk, tablaDetalle, fkDetalle].
     * 'hijos'  = tablas que cuelgan de la cabecera: [tabla, fk].
     * Se borran nietos → hijos → cabecera. Las FK cruzadas SET NULL (retenciones ↔ factura/compra)
     * se resuelven solas; las NO ACTION (activos fijos, importaciones, conciliación, transferencias,
     * entregas de consignación) que referencien un doc migrado harían fallar la transacción (rollback
     * limpio con mensaje). Contabilidad e inventario tienen su propio manejador.
     */
    private const REVERT_DOC = [
        'facturas' => ['cab' => 'ventas_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [['ventas_detalle_impuestos', 'id_venta_detalle', 'ventas_detalle', 'id_venta']],
            'hijos'  => [['ventas_detalle', 'id_venta'], ['ventas_pagos', 'id_venta'], ['ventas_adicional', 'id_venta']]],
        'notas_credito' => ['cab' => 'notas_credito_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [['notas_credito_detalle_impuestos', 'id_nota_credito_detalle', 'notas_credito_detalle', 'id_nota_credito']],
            'hijos'  => [['notas_credito_detalle', 'id_nota_credito'], ['notas_credito_adicional', 'id_nota_credito']]],
        'retenciones_venta' => ['cab' => 'retencion_venta_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [], 'hijos' => [['retencion_venta_detalle', 'id_retencion']]],
        'retenciones_compra' => ['cab' => 'retencion_compra_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [], 'hijos' => [['retencion_compra_detalle', 'id_retencion']]],
        'recibos' => ['cab' => 'recibos_venta_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [['recibos_venta_detalle_impuestos', 'id_recibo_detalle', 'recibos_venta_detalle', 'id_recibo']],
            'hijos'  => [['recibos_venta_detalle', 'id_recibo'], ['recibos_venta_pagos', 'id_recibo'], ['recibos_venta_adicional', 'id_recibo']]],
        'liquidaciones' => ['cab' => 'liquidaciones_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [['liquidaciones_detalle_impuestos', 'id_detalle', 'liquidaciones_detalle', 'id_cabecera']],
            'hijos'  => [['liquidaciones_detalle', 'id_cabecera'], ['liquidaciones_adicional', 'id_cabecera'], ['liquidaciones_pagos', 'id_cabecera']]],
        'guias' => ['cab' => 'guias_remision_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [], 'hijos' => [['guias_remision_detalle', 'id_guia_remision'], ['guias_remision_adicional', 'id_guia_remision']]],
        'compras' => ['cab' => 'compras_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [['compras_detalle_impuestos', 'id_compra_detalle', 'compras_detalle', 'id_compra']],
            'hijos'  => [['compras_detalle', 'id_compra'], ['compras_pagos', 'id_compra'], ['compras_adicional', 'id_compra']]],
        'ingresos' => ['cab' => 'ingresos_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [], 'hijos' => [['ingresos_detalle', 'id_ingreso'], ['ingresos_pagos', 'id_ingreso']]],
        'egresos' => ['cab' => 'egresos_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [], 'hijos' => [['egresos_detalle', 'id_egreso'], ['egresos_pagos', 'id_egreso']]],
        'proformas' => ['cab' => 'proformas_cabecera', 'fecha' => 'fecha_emision',
            'nietos' => [['proformas_detalle_impuestos', 'id_proforma_detalle', 'proformas_detalle', 'id_proforma']],
            'hijos'  => [['proformas_detalle', 'id_proforma'], ['proformas_adicional', 'id_proforma']]],
        'consignaciones' => ['cab' => 'consignaciones_ventas', 'fecha' => 'fecha_emision',
            'nietos' => [], 'hijos' => [['consignaciones_ventas_detalles', 'id_consignacion']]],
        'consignaciones_fact' => ['cab' => 'consignaciones_facturas', 'fecha' => 'fecha_emision',
            'nietos' => [], 'hijos' => [['consignaciones_facturas_detalles', 'id_consignacion_factura']]],
        'consignaciones_ret' => ['cab' => 'retornos_cv', 'fecha' => 'fecha_retorno',
            'nietos' => [], 'hijos' => [['retornos_cv_detalles', 'id_retorno']]],
        'cambios_producto' => ['cab' => 'cambios_producto_cv', 'fecha' => 'fecha_cambio',
            'nietos' => [], 'hijos' => [['cambios_producto_cv_detalles', 'id_cambio']]],
        'pedidos' => ['cab' => 'pedidos_cabecera', 'fecha' => 'fecha_pedido',
            'nietos' => [], 'hijos' => [['pedidos_detalle', 'id_pedido']]],
        'cargas_inventario' => ['cab' => 'inventario_cargas', 'fecha' => 'fecha',
            'nietos' => [], 'hijos' => [['inventario_cargas_detalle', 'id_carga']]],
        // Novedades e historial de documentos (carwash_ordenes_documentos) caen por ON DELETE CASCADE.
        'carwash' => ['cab' => 'carwash_ordenes', 'fecha' => 'fecha_ingreso',
            'nietos' => [], 'hijos' => [['carwash_ordenes_detalle', 'id_orden']]],
        'roles_pago' => ['cab' => 'rol_cabecera', 'fecha' => 'fecha_pago',
            'nietos' => [['rol_detalle_rubro', 'id_detalle', 'rol_detalle', 'id_rol']],
            'hijos'  => [['rol_detalle', 'id_rol']]],
        'quincenas' => ['cab' => 'rol_cabecera', 'fecha' => 'fecha_pago',
            'nietos' => [['rol_detalle_rubro', 'id_detalle', 'rol_detalle', 'id_rol']],
            'hijos'  => [['rol_detalle', 'id_rol']]],
    ];

    /** Cabecera + columna de fecha de las entidades con manejador especial (para acotar por rango). */
    private const REVERT_ESPECIAL = [
        'contabilidad' => ['cab' => 'asientos_contables_cabecera', 'fecha' => 'fecha_asiento'],
        'inventario'   => ['cab' => 'inventario_kardex',           'fecha' => 'fecha_movimiento'],
    ];

    /** Tabla destino (sistema nuevo) por entidad. Se usa para avisar de registros ya existentes. */
    private const DESTINO_TABLA = [
        'plan_cuentas' => 'plan_cuentas', 'clientes' => 'clientes', 'productos' => 'productos', 'marcas' => 'marcas',
        'proveedores' => 'proveedores', 'vendedores' => 'vendedores', 'bodegas' => 'bodegas', 'empleados' => 'empleados', 'novedades' => 'novedades',
        'roles_pago' => 'rol_cabecera', 'quincenas' => 'rol_cabecera',
        'responsables_traslado' => 'responsables_traslado', 'vehiculos' => 'vehiculos',
        'alumnos_campus' => 'alumnos_campus', 'alumnos_niveles' => 'alumnos_niveles', 'alumnos' => 'alumnos',
        'cuentas_bancarias' => 'empresa_formas_pago', 'formas_pago' => 'empresa_formas_pago',
        'facturas' => 'ventas_cabecera', 'notas_credito' => 'notas_credito_cabecera',
        'retenciones_venta' => 'retencion_venta_cabecera', 'retenciones_compra' => 'retencion_compra_cabecera',
        'recibos' => 'recibos_venta_cabecera', 'liquidaciones' => 'liquidaciones_cabecera',
        'guias' => 'guias_remision_cabecera', 'compras' => 'compras_cabecera',
        'ingresos' => 'ingresos_cabecera', 'egresos' => 'egresos_cabecera',
        'inventario' => 'inventario_kardex', 'contabilidad' => 'asientos_contables_cabecera',
        'proformas' => 'proformas_cabecera', 'consignaciones' => 'consignaciones_ventas',
        'consignaciones_fact' => 'consignaciones_facturas', 'consignaciones_ret' => 'retornos_cv',
        'cambios_producto' => 'cambios_producto_cv', 'pedidos' => 'pedidos_cabecera',
        'cargas_inventario' => 'inventario_cargas', 'carwash' => 'carwash_ordenes', 'suscripciones_fact' => 'suscripciones', 'suscripciones_rec' => 'suscripciones',
    ];

    /**
     * Cuántos registros hay YA en el módulo destino que NO provienen de la migración (nativos:
     * capturados en el sistema nuevo o por otra vía). Sirve para AVISAR antes de migrar que esos
     * documentos podrían duplicarse. La migración deduplica por número/identificación (docExistente),
     * pero este aviso da visibilidad al usuario. Nativo = fila viva (eliminado=false) del módulo cuyo
     * id NO está en el mapa de migración de esa entidad; para contabilidad = asiento con
     * modulo_origen <> 'migracion' (los migrados y sus cierres son 'migracion').
     *
     * @param string[] $entidades
     * @return array<string,array{label:string,nativos:int}>
     */
    public function contarDestinoNoMigrado(array $entidades, int $idEmpresa, ?string $desde = null, ?string $hasta = null): array
    {
        $pg = Database::getConnection();
        [$desde, $hasta] = [self::fechaNz($desde), self::fechaNz($hasta)];
        $out = [];
        foreach ($entidades as $ent) {
            if (!isset(self::DESTINO_TABLA[$ent]) || !isset(self::ENTIDADES[$ent])) { continue; }
            $tabla = self::DESTINO_TABLA[$ent];
            $label = self::ENTIDADES[$ent]['label'] ?? $ent;
            // El rango de fechas solo aplica a documentos (tienen columna de fecha); los catálogos se
            // migran completos, así que su aviso ignora el rango.
            [, $fcol] = $this->cabFecha($ent);
            $castDate = ($fcol === 'fecha_movimiento');
            if ($ent === 'contabilidad') {
                [$cond, $params] = $this->condFecha('fecha_asiento', $desde, $hasta, false);
                $st = $pg->prepare("SELECT COUNT(*) FROM asientos_contables_cabecera WHERE id_empresa = ? AND eliminado = false AND modulo_origen <> 'migracion'" . $cond);
                $st->execute(array_merge([$idEmpresa], $params));
            } else {
                [$cond, $params] = $fcol ? $this->condFecha('t.' . $fcol, $desde, $hasta, $castDate) : ['', []];
                $st = $pg->prepare("SELECT COUNT(*) FROM $tabla t WHERE t.id_empresa = ? AND t.eliminado = false
                    AND NOT EXISTS (SELECT 1 FROM migracion_mysql_map m WHERE m.id_empresa = t.id_empresa AND m.entidad = ? AND m.id_destino = t.id)" . $cond);
                $st->execute(array_merge([$idEmpresa, $ent], $params));
            }
            $n = (int) $st->fetchColumn();
            if ($n > 0) { $out[$ent] = ['label' => $label, 'nativos' => $n]; }
        }
        return $out;
    }

    /**
     * Guardarraíl: ¿el RUC de $idEmpresa ya tiene datos migrados bajo OTRA fila de `empresas`
     * (mismo RUC, distinto establecimiento)? El origen se filtra por los primeros 10 dígitos del
     * RUC (ver $base en analizar()), sin distinguir establecimiento — así que dos filas de
     * `empresas` con el mismo RUC traen exactamente el mismo histórico del sistema viejo. El
     * anti-reproceso (migracion_mysql_map, docExistente) está scoped por id_empresa, no por RUC,
     * así que migrar el mismo RUC dos veces bajo filas distintas duplica todo el histórico sin
     * que nada lo detecte. Se usa como aviso previo (UI), no bloquea el endpoint de migrar.
     *
     * @return array{id:int,establecimiento:string,nombre:string}|null Datos de la empresa hermana
     *         con migración ya existente, o null si no hay ninguna.
     */
    public function empresaHermanaConMigracion(int $idEmpresa, string $ruc): ?array
    {
        $pg   = Database::getConnection();
        $base = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        if ($base === '') { return null; }

        $st = $pg->prepare(
            "SELECT e.id, e.establecimiento, COALESCE(NULLIF(e.nombre_comercial,''), e.nombre) AS nombre
               FROM empresas e
              WHERE e.id <> :actual
                AND e.eliminado = false
                AND LEFT(regexp_replace(e.ruc, '[^0-9]', '', 'g'), 10) = :base
                AND EXISTS (SELECT 1 FROM migracion_mysql_map m WHERE m.id_empresa = e.id)
              ORDER BY e.establecimiento ASC
              LIMIT 1"
        );
        $st->execute([':actual' => $idEmpresa, ':base' => $base]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** Catálogos: NO se eliminan con esta herramienta (se auto-corrigen al re-migrar por reconciliación). */
    private const ELIMINAR_VEDADAS = ['plan_cuentas', 'clientes', 'productos', 'marcas', 'proveedores', 'vendedores', 'bodegas', 'empleados', 'novedades', 'cuentas_bancarias', 'formas_pago', 'alumnos_campus', 'alumnos_niveles', 'alumnos', 'vehiculos', 'suscripciones_fact', 'suscripciones_rec'];

    /**
     * Cuántos registros ELIMINARÍA por entidad (para la confirmación previa). Solo cuenta lo que la
     * migración INSERTÓ (vinculado IS NOT TRUE); los vinculados son nativos y no se borran (aunque su
     * fila del mapa sí se limpia al eliminar). Para contabilidad cuenta los asientos 'migracion'
     * (incluye los cierres autogenerados, que no viven en el mapa).
     *
     * @param string[] $entidades
     * @return array<string,array{insertados:int,vinculados:int,label:string}>
     */
    public function contarMigrados(array $entidades, int $idEmpresa, ?string $desde = null, ?string $hasta = null): array
    {
        $pg = Database::getConnection();
        [$desde, $hasta] = [self::fechaNz($desde), self::fechaNz($hasta)];
        $rango = ($desde !== null || $hasta !== null);
        $out = [];
        foreach ($entidades as $ent) {
            if (in_array($ent, self::ELIMINAR_VEDADAS, true) || !isset(self::ENTIDADES[$ent])) { continue; }
            $label = self::ENTIDADES[$ent]['label'] ?? $ent;
            [$cab, $fcol] = $this->cabFecha($ent);

            if ($ent === 'contabilidad') {
                // Asientos migrados (histórico + cierres autogenerados que no viven en el mapa).
                [$cond, $params] = $this->condFecha($fcol, $desde, $hasta, false);
                $sql = "SELECT COUNT(*) FROM asientos_contables_cabecera WHERE id_empresa = ? AND modulo_origen = 'migracion' AND eliminado = false" . $cond;
                $st = $pg->prepare($sql);
                $st->execute(array_merge([$idEmpresa], $params));
                $ins = (int) $st->fetchColumn();
                $vin = 0;
            } elseif ($rango && $cab) {
                // Acotado por fecha: unir el mapa a la cabecera y contar por su fecha.
                [$cond, $params] = $this->condFecha('c.' . $fcol, $desde, $hasta, $fcol === 'fecha_movimiento');
                $st = $pg->prepare("SELECT COUNT(*) FILTER (WHERE m.vinculado IS NOT TRUE) AS ins, COUNT(*) FILTER (WHERE m.vinculado) AS vin
                    FROM migracion_mysql_map m JOIN $cab c ON c.id = m.id_destino
                    WHERE m.id_empresa = ? AND m.entidad = ?" . $cond);
                $st->execute(array_merge([$idEmpresa, $ent], $params));
                $r = $st->fetch(PDO::FETCH_ASSOC);
                $ins = (int) ($r['ins'] ?? 0);
                $vin = (int) ($r['vin'] ?? 0);
            } else {
                $q = $pg->prepare("SELECT COUNT(*) FILTER (WHERE vinculado IS NOT TRUE) AS ins, COUNT(*) FILTER (WHERE vinculado) AS vin FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = ?");
                $q->execute([$idEmpresa, $ent]);
                $r = $q->fetch(PDO::FETCH_ASSOC);
                $ins = (int) ($r['ins'] ?? 0);
                $vin = (int) ($r['vin'] ?? 0);
            }
            $out[$ent] = ['insertados' => $ins, 'vinculados' => $vin, 'label' => $label];
        }
        return $out;
    }

    /** Normaliza una fecha 'YYYY-MM-DD' de entrada: vacío → null. */
    private static function fechaNz(?string $f): ?string
    {
        $f = trim((string) $f);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) ? $f : null;
    }

    /** [tabla cabecera, columna de fecha] de una entidad eliminable (documento o especial). */
    private function cabFecha(string $ent): array
    {
        if (isset(self::REVERT_DOC[$ent]))      { return [self::REVERT_DOC[$ent]['cab'], self::REVERT_DOC[$ent]['fecha']]; }
        if (isset(self::REVERT_ESPECIAL[$ent])) { return [self::REVERT_ESPECIAL[$ent]['cab'], self::REVERT_ESPECIAL[$ent]['fecha']]; }
        return [null, null];
    }

    /**
     * Arma "AND <col> >= ? AND <col> <= ?" con sus parámetros (posicionales). $castDate castea a ::date
     * (para columnas timestamp como fecha_movimiento). Devuelve ['', []] si no hay rango.
     * @return array{0:string,1:array<int,string>}
     */
    private function condFecha(string $col, ?string $desde, ?string $hasta, bool $castDate): array
    {
        $expr = $castDate ? "$col::date" : $col;
        $cond = ''; $params = [];
        if ($desde !== null) { $cond .= " AND $expr >= ?"; $params[] = $desde; }
        if ($hasta !== null) { $cond .= " AND $expr <= ?"; $params[] = $hasta; }
        return [$cond, $params];
    }

    /**
     * Resuelve los ids a borrar (insertados) y los ids cuyo mapa se limpia. Sin rango: [insertados, null]
     * (null = borrar TODO el mapa de la entidad). Con rango: [insertados en rango, todos en rango].
     * @return array{0:int[],1:?int[]}
     */
    private function idsEliminar(PDO $pg, int $idEmpresa, string $entidad, string $cab, string $fcol, ?string $desde, ?string $hasta): array
    {
        if ($desde === null && $hasta === null) {
            $q = $pg->prepare("SELECT id_destino FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = ? AND vinculado IS NOT TRUE");
            $q->execute([$idEmpresa, $entidad]);
            return [array_values(array_filter(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN)))), null];
        }
        [$cond, $params] = $this->condFecha('c.' . $fcol, $desde, $hasta, $fcol === 'fecha_movimiento');
        $base = "FROM migracion_mysql_map m JOIN $cab c ON c.id = m.id_destino WHERE m.id_empresa = ? AND m.entidad = ?" . $cond;
        $qi = $pg->prepare("SELECT m.id_destino $base AND m.vinculado IS NOT TRUE");
        $qi->execute(array_merge([$idEmpresa, $entidad], $params));
        $ins = array_values(array_filter(array_map('intval', $qi->fetchAll(PDO::FETCH_COLUMN))));
        $qa = $pg->prepare("SELECT m.id_destino $base");
        $qa->execute(array_merge([$idEmpresa, $entidad], $params));
        $all = array_values(array_filter(array_map('intval', $qa->fetchAll(PDO::FETCH_COLUMN))));
        return [$ins, $all];
    }

    /**
     * Elimina lo que la migración INSERTÓ para una entidad de documento/contabilidad/inventario, para
     * poder re-migrar y corregir. Borra hijos→cabecera SOLO de los registros insertados por la
     * migración (vinculado IS NOT TRUE); nunca toca registros nativos. Luego limpia TODO el mapa de la
     * entidad (los vinculados se vuelven a detectar por número al re-migrar). Transaccional.
     */
    public function eliminarMigrados(string $entidad, int $idEmpresa, int $idUsuario, ?string $desde = null, ?string $hasta = null): array
    {
        if (in_array($entidad, self::ELIMINAR_VEDADAS, true)) {
            throw new \RuntimeException('Los catálogos no se eliminan aquí: se auto-corrigen al re-migrar.');
        }
        [$desde, $hasta] = [self::fechaNz($desde), self::fechaNz($hasta)];
        $pg = Database::getConnection();
        if ($entidad === 'contabilidad') { return $this->eliminarContabilidadMigrada($idEmpresa, $idUsuario, $pg, $desde, $hasta); }
        if ($entidad === 'inventario')   { return $this->eliminarInventarioMigrado($idEmpresa, $pg, $desde, $hasta); }
        if (!isset(self::REVERT_DOC[$entidad])) {
            throw new \RuntimeException("Entidad no válida para eliminar: $entidad");
        }
        $map = self::REVERT_DOC[$entidad];
        $res = ['entidad' => $entidad, 'cabeceras' => 0, 'hijos' => 0, 'mapa' => 0, 'vinculados_intactos' => 0,
                'rango' => ($desde !== null || $hasta !== null)];

        // ids INSERTADOS a borrar (opcionalmente acotados por la fecha de la cabecera) e ids cuyo mapa
        // se limpia. Los vinculados (nativos) NO se borran; solo se limpia su fila del mapa.
        [$ids, $idsMapa] = $this->idsEliminar($pg, $idEmpresa, $entidad, $map['cab'], $map['fecha'], $desde, $hasta);
        $res['vinculados_intactos'] = (int) $pg->query("SELECT COUNT(*) FROM migracion_mysql_map WHERE id_empresa = " . (int) $idEmpresa . " AND entidad = " . $pg->quote($entidad) . " AND vinculado")->fetchColumn();

        $pg->beginTransaction();
        try {
            if ($ids) {
                $in = implode(',', $ids); // ya casteados a int → seguro para interpolar
                foreach ($map['nietos'] as [$tabla, $fk, $det, $detFk]) {
                    $pg->exec("DELETE FROM $tabla WHERE $fk IN (SELECT id FROM $det WHERE $detFk IN ($in))");
                }
                foreach ($map['hijos'] as [$tabla, $fk]) {
                    $res['hijos'] += (int) $pg->exec("DELETE FROM $tabla WHERE $fk IN ($in)");
                }
                $res['cabeceras'] = (int) $pg->exec("DELETE FROM {$map['cab']} WHERE id IN ($in)");
            }
            $res['mapa'] = $this->limpiarMapa($pg, $idEmpresa, $entidad, $idsMapa);
            $pg->commit();
        } catch (Throwable $e) {
            if ($pg->inTransaction()) { $pg->rollBack(); }
            throw new \RuntimeException("No se pudo eliminar '{$entidad}': " . $e->getMessage(), 0, $e);
        }
        return $res;
    }

    /**
     * Limpia el mapa de una entidad. $ids null = TODO el mapa de la entidad (borrado completo); si es
     * un arreglo = solo esas filas (borrado acotado por fecha; incluye vinculados en rango para que se
     * re-detecten al re-migrar). DEBE ir dentro de la misma transacción del borrado.
     */
    private function limpiarMapa(PDO $pg, int $idEmpresa, string $entidad, ?array $ids): int
    {
        if ($ids === null) {
            $qd = $pg->prepare("DELETE FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = ?");
            $qd->execute([$idEmpresa, $entidad]);
            return $qd->rowCount();
        }
        if (!$ids) { return 0; }
        return (int) $pg->exec("DELETE FROM migracion_mysql_map WHERE id_empresa = " . (int) $idEmpresa
            . " AND entidad = " . $pg->quote($entidad) . " AND id_destino IN (" . implode(',', $ids) . ")");
    }

    /**
     * Borra los asientos migrados (modulo_origen='migracion' → incluye el histórico y los cierres
     * autogenerados) + su detalle, desengancha id_asiento_contable de los documentos y limpia el mapa.
     * NO toca el plan de cuentas (es catálogo) ni los asientos nativos. Réplica de reset_contabilidad_migrada.sql.
     */
    private function eliminarContabilidadMigrada(int $idEmpresa, int $idUsuario, PDO $pg, ?string $desde = null, ?string $hasta = null): array
    {
        $res = ['entidad' => 'contabilidad', 'cabeceras' => 0, 'hijos' => 0, 'mapa' => 0, 'vinculados_intactos' => 0,
                'rango' => ($desde !== null || $hasta !== null)];
        // Tablas que guardan un id de asiento; se desenganchan por el id del asiento migrado.
        $docs = [
            ['compras_cabecera', 'id_asiento_contable'], ['ventas_cabecera', 'id_asiento_contable'],
            ['ingresos_cabecera', 'id_asiento_contable'], ['egresos_cabecera', 'id_asiento_contable'],
            ['retencion_venta_cabecera', 'id_asiento_contable'], ['retencion_compra_cabecera', 'id_asiento_contable'],
            ['notas_credito_cabecera', 'id_asiento_contable'], ['recibos_venta_cabecera', 'id_asiento_contable'],
            ['liquidaciones_cabecera', 'id_asiento_contable'], ['consignaciones_ventas', 'id_asiento_contable'],
            ['cambios_producto_cv', 'id_asiento_contable'], ['retornos_cv', 'id_asiento_contable'],
        ];
        // Asientos migrados (histórico + cierres autogenerados), opcionalmente acotados por fecha.
        [$cond, $params] = $this->condFecha('fecha_asiento', $desde, $hasta, false);
        $q = $pg->prepare("SELECT id FROM asientos_contables_cabecera WHERE id_empresa = ? AND modulo_origen = 'migracion'" . $cond);
        $q->execute(array_merge([$idEmpresa], $params));
        $ids = array_values(array_filter(array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN))));

        $pg->beginTransaction();
        try {
            if ($ids) {
                $in = implode(',', $ids);
                foreach ($docs as [$tabla, $col]) {
                    // Solo tablas existentes con esa columna (defensivo).
                    $ok = $pg->query("SELECT to_regclass('public.$tabla')")->fetchColumn();
                    if (!$ok) { continue; }
                    $pg->exec("UPDATE $tabla SET $col = NULL WHERE $col IN ($in)");
                }
                $res['hijos'] = (int) $pg->exec("DELETE FROM asientos_contables_detalle WHERE id_asiento IN ($in)");
                $res['cabeceras'] = (int) $pg->exec("DELETE FROM asientos_contables_cabecera WHERE id IN ($in)");
            }
            // Sin rango: limpiar todo el mapa; con rango: solo el de los asientos borrados.
            $res['mapa'] = $this->limpiarMapa($pg, $idEmpresa, 'contabilidad', ($res['rango'] ? $ids : null));
            $pg->commit();
        } catch (Throwable $e) {
            if ($pg->inTransaction()) { $pg->rollBack(); }
            throw new \RuntimeException('No se pudo eliminar la contabilidad migrada: ' . $e->getMessage(), 0, $e);
        }
        return $res;
    }

    /**
     * Fija productos_bodegas.stock_actual = kardex vigente (mismo cálculo que getStockActual) para
     * cada par [id_producto, id_bodega]. Sin esto, borrar o corregir kardex migrado dejaba el saldo
     * de Existencias distinto del kardex (caso 1793209472001: la re-migración corrigió el signo
     * de las salidas y el saldo siguió sumándolas).
     *
     * Llamar DESPUÉS del commit que cambió el kardex: cada saldo va en su propia transacción corta
     * con su candado de stock (CLAUDE.md §8). Juntar miles de candados en una sola transacción
     * agota la memoria de candados de PostgreSQL ("out of shared memory").
     *
     * @param array<string, array{0:int,1:int}> $claves
     */
    private function recalcularSaldosKardex(PDO $pg, int $idEmpresa, array $claves, int $idUsuario): void
    {
        $inv = new \App\repositories\modulos\InventarioRepository();
        foreach ($claves as [$idProd, $idBod]) {
            $pg->beginTransaction();
            try {
                $inv->lockStock((int) $idProd, (int) $idBod, $idEmpresa);
                $inv->actualizarStock((int) $idProd, (int) $idBod, $idEmpresa,
                    $inv->getStockActual((int) $idProd, (int) $idBod, $idEmpresa), $idUsuario);
                $pg->commit();
            } catch (Throwable $e) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                // El kardex ya quedó bien; el saldo se corrige con el siguiente movimiento o desde
                // Reporte de inventarios › Auditoría. Se deja constancia para ubicarlo.
                error_log("[MigracionMysql] Saldo no recalculado (prod {$idProd}, bodega {$idBod}): " . $e->getMessage());
            }
        }
    }

    /**
     * Borra el kardex migrado (inventario_kardex insertado por la migración) y su mapa, y deja el
     * saldo de cada producto/bodega afectado igual al kardex que queda. Los saldos corridos
     * (stock_anterior/posterior) de los movimientos restantes no se recalculan.
     */
    private function eliminarInventarioMigrado(int $idEmpresa, PDO $pg, ?string $desde = null, ?string $hasta = null): array
    {
        $res = ['entidad' => 'inventario', 'cabeceras' => 0, 'hijos' => 0, 'mapa' => 0, 'vinculados_intactos' => 0,
                'rango' => ($desde !== null || $hasta !== null)];
        [$ids, $idsMapa] = $this->idsEliminar($pg, $idEmpresa, 'inventario', 'inventario_kardex', 'fecha_movimiento', $desde, $hasta);

        $claves = [];
        $pg->beginTransaction();
        try {
            if ($ids) {
                foreach ($pg->query("SELECT DISTINCT id_producto, id_bodega FROM inventario_kardex WHERE id IN (" . implode(',', $ids) . ")")
                             ->fetchAll(PDO::FETCH_NUM) as [$p, $b]) {
                    $claves[sprintf('%012d-%012d', $p, $b)] = [(int) $p, (int) $b];
                }
                $res['cabeceras'] = (int) $pg->exec("DELETE FROM inventario_kardex WHERE id IN (" . implode(',', $ids) . ")");
            }
            $res['mapa'] = $this->limpiarMapa($pg, $idEmpresa, 'inventario', $idsMapa);
            $pg->commit();
            if (!empty($claves)) {
                $this->recalcularSaldosKardex($pg, $idEmpresa, $claves, (int) ($_SESSION['id_usuario'] ?? 0));
            }
        } catch (Throwable $e) {
            if ($pg->inTransaction()) { $pg->rollBack(); }
            throw new \RuntimeException('No se pudo eliminar el inventario migrado: ' . $e->getMessage(), 0, $e);
        }
        return $res;
    }

    /** Migra los clientes del contribuyente (todos los establecimientos). */
    private function migrarClientes(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'clientes', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'cliente sin identificación (RUC/cédula)', 'errores' => 0, 'vendedores_asignados' => 0];

        // Ya migrados (anti-reproceso). Se guarda el id DESTINO —no solo un booleano— para poder
        // reconciliar en la re-corrida lo que la primera pasada no trajo (el vendedor asignado).
        $done = []; // id_origen => id_destino
        $q = $pg->prepare("SELECT id_origen, id_destino FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'clientes'");
        $q->execute([$idEmpresa]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $done[(string) $o['id_origen']] = (int) $o['id_destino'];
        }

        // Vendedor asignado al cliente: viejo `clientes.id_vendedor` → nuevo `clientes.id_vendedor`,
        // mapeando el id viejo al nuevo con el mapa de la entidad 'vendedores' (por eso Vendedores va
        // ANTES que Clientes en ENTIDADES). Si los vendedores aún no se migraron queda null, y se
        // completa al volver a correr Clientes (ver $updVend).
        $mapVend = $this->mapaDe($pg, $idEmpresa, 'vendedores');
        $vendNuevo = static function ($oldVend) use ($mapVend): ?int {
            $ov = (int) $oldVend;
            return ($ov > 0 && isset($mapVend[(string) $ov])) ? (int) $mapVend[(string) $ov] : null;
        };

        // Buscar SIN filtrar eliminado: la restricción unique_cliente_empresa cubre TODAS las filas
        // (incluidas las soft-deleted); si existe una borrada, hay que enlazar a ella, no insertar.
        $buscar = $pg->prepare("SELECT id FROM clientes WHERE id_empresa = :e AND identificacion = :ident LIMIT 1");
        $ins = $pg->prepare(
            "INSERT INTO clientes (id_empresa, id_usuario, nombre, tipo_id, identificacion, telefono, email, direccion, plazo, provincia, ciudad, status, id_vendedor, created_by)
             VALUES (:e, :u, :nom, :tipo, :ident, :tel, :mail, :dir, :plazo, :prov, :ciu, :status, :vend, :cb) RETURNING id"
        );
        // Completa el vendedor asignado de un cliente que YA existía (migrado en una corrida anterior
        // o vinculado a uno nativo del sistema). Solo cuando aún no tiene vendedor: nunca pisa una
        // asignación hecha a mano en el sistema nuevo.
        $updVend = $pg->prepare("UPDATE clientes SET id_vendedor = :v, updated_at = now(), updated_by = :u WHERE id = :id AND id_empresa = :e AND id_vendedor IS NULL");
        $insMap = $pg->prepare(
            "INSERT INTO migracion_mysql_map (id_empresa, entidad, id_origen, id_destino, clave_natural, vinculado, created_by)
             VALUES (:e, 'clientes', :o, :d, :cn, :vin, :cb)
             ON CONFLICT (id_empresa, entidad, id_origen) DO NOTHING"
        );

        $stmt = $mysql->query(
            "SELECT id, nombre, tipo_id, ruc, telefono, email, direccion, plazo, provincia, ciudad, status, id_vendedor
               FROM clientes WHERE ruc_empresa LIKE " . $mysql->quote($base . '%')
        );

        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $r['id'];
            $idVend = $vendNuevo($r['id_vendedor'] ?? 0);
            if (isset($done[(string) $old])) {
                // Ya migrado: completa el vendedor asignado si quedó vacío (corridas anteriores no
                // traían el dato, o migraron los clientes antes que los vendedores).
                if ($idVend !== null) {
                    $updVend->execute([':v' => $idVend, ':u' => $idUsuario, ':id' => $done[(string) $old], ':e' => $idEmpresa]);
                    $res['vendedores_asignados'] += $updVend->rowCount();
                }
                $res['ya_migrados']++;
                continue;
            }
            $ident = trim((string) $r['ruc']);
            if ($ident === '') {
                $res['omitidos']++;
                continue;
            }
            $nombre = trim((string) $r['nombre']);
            if ($nombre === '') {
                $nombre = $ident;
            }
            $tipo = trim((string) $r['tipo_id']);
            if ($tipo === '') {
                $tipo = self::inferirTipoId($ident);
            }

            try {
                $pg->beginTransaction();
                $buscar->execute([':e' => $idEmpresa, ':ident' => $ident]);
                $existente = $buscar->fetchColumn();
                if ($existente !== false) {
                    $idDest = (int) $existente;
                    $vin = true;
                    // Cliente nativo del sistema nuevo: solo se le completa el vendedor si no tiene.
                    if ($idVend !== null) {
                        $updVend->execute([':v' => $idVend, ':u' => $idUsuario, ':id' => $idDest, ':e' => $idEmpresa]);
                        $res['vendedores_asignados'] += $updVend->rowCount();
                    }
                    $res['vinculados']++;
                    if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = $nombre; }
                } else {
                    $ins->execute([
                        ':e' => $idEmpresa, ':u' => $idUsuario, ':nom' => $nombre, ':tipo' => $tipo, ':ident' => $ident,
                        ':tel' => self::nz($r['telefono']), ':mail' => self::nz($r['email']), ':dir' => self::nz($r['direccion']),
                        ':plazo' => (int) ($r['plazo'] ?? 0), ':prov' => self::nz($r['provincia']), ':ciu' => self::nz($r['ciudad']),
                        ':status' => (int) ($r['status'] ?? 1), ':vend' => $idVend, ':cb' => $idUsuario,
                    ]);
                    $idDest = (int) $ins->fetchColumn();
                    if ($idVend !== null) { $res['vendedores_asignados']++; }
                    $vin = false;
                    $res['migrados']++;
                }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idDest, ':cn' => substr($ident, 0, 120), ':vin' => $vin ? 't' : 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = $idDest;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) {
                    $pg->rollBack();
                }
                $res['errores']++;
            }
        }
        return $res;
    }

    /** Migra los productos/servicios del contribuyente. */
    /**
     * Mapa de unidad de medida vieja → nueva. El catálogo viejo (unidad_medida) es GLOBAL con ids
     * propios (p.ej. 17='Unidad'); el nuevo (unidades_medida) es POR EMPRESA con otros ids/códigos
     * (sembrado por CatalogoMedidas). Se casa por NOMBRE y luego ABREVIATURA (normalizados: mayúsculas,
     * sin plural final, sin prefijo "UN "). Todo lo que no case —incluido id 0 (sin unidad)— cae a UNIDAD.
     * Devuelve ['map' => [old_id => [id_medida_new, id_tipo_new]], 'default' => [id, tipo]|null].
     */
    private function mapaUnidades(int $idEmpresa, PDO $mysql, PDO $pg): array
    {
        // Normaliza: sin acentos, mayúsculas, espacios colapsados (para casar "Galones"↔"GALÓN").
        $norm = static function ($s): string {
            $s = strtr((string) $s, ['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U','Ñ'=>'N','á'=>'A','é'=>'E','í'=>'I','ó'=>'O','ú'=>'U','ü'=>'U','ñ'=>'N']);
            return strtoupper(trim(preg_replace('/\s+/', ' ', $s)));
        };
        // Ordena es_base primero: si la empresa tiene unidades DUPLICADAS por nombre (catálogos viejos
        // con "UNIDAD" en dos tipos), se prefiere la base (la canónica) al indexar.
        $porNom = []; $porAbre = [];
        foreach ($pg->query("SELECT id, nombre, abreviatura, id_tipo FROM unidades_medida WHERE id_empresa = " . (int) $idEmpresa . " AND eliminado = false ORDER BY es_base DESC, id ASC") as $u) {
            $par = [(int) $u['id'], (int) $u['id_tipo']];
            $n = $norm($u['nombre']); $a = $norm($u['abreviatura']);
            if ($n !== '' && !isset($porNom[$n]))  { $porNom[$n]  = $par; }
            if ($a !== '' && !isset($porAbre[$a])) { $porAbre[$a] = $par; }
        }
        // Default (id 0 / no casado) = la unidad UNIDAD de la empresa (misma que casa el id 17).
        $default = $porNom['UNIDAD'] ?? null;
        $viejo = [];
        foreach ($mysql->query("SELECT id_medida, nombre_medida, abre_medida FROM unidad_medida") as $v) {
            $viejo[(int) $v['id_medida']] = [$norm($v['nombre_medida']), $norm($v['abre_medida'])];
        }
        $map = [];
        foreach ($viejo as $oid => $par) {
            [$nom, $abre] = $par;
            // exacto por nombre → por abreviatura → singular (quita "S"/"ES": GALONES→GALON, METROS→METRO)
            $hit = $porNom[$nom] ?? $porAbre[$abre] ?? $porNom[preg_replace('/E?S$/', '', $nom)] ?? null;
            if (!$hit) { // sin prefijo "UN "/"UNA " (Un rollo → ROLLO)
                $nom2 = preg_replace('/^UN[A]? /', '', $nom);
                $hit = $porNom[$nom2] ?? $porNom[preg_replace('/E?S$/', '', $nom2)] ?? null;
            }
            $map[$oid] = $hit ?? $default;
        }
        return ['map' => $map, 'default' => $default];
    }

    /**
     * Migra el catálogo de MARCAS del contribuyente (viejo `marca` → nuevo `marcas`).
     *
     * El sistema viejo no guarda la marca dentro del producto: la relación vive en la tabla puente
     * `marca_producto` (id_producto, id_marca). El nuevo sí la guarda en `productos.id_marca` (una
     * marca por producto). Por eso esta entidad hace DOS cosas:
     *   1) trae el catálogo (dedup por nombre, insensible a mayúsculas/espacios, como en bodegas), y
     *   2) enlaza los productos YA migrados con su marca (ver enlazarMarcasEnProductos), de modo que
     *      funcione en cualquier orden: si Marcas corre antes que Productos, el enlace lo hace
     *      Productos al final; si corre después (empresas ya migradas), lo hace esta entidad.
     */
    private function migrarMarcas(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $res = ['entidad' => 'marcas', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'marca sin nombre', 'errores' => 0];

        $done = $this->idsMigrados($pg, $idEmpresa, 'marcas');
        // Dedup INSENSIBLE a mayúsculas y espacios: el mismo RUC base puede traer la marca repetida
        // desde varios establecimientos ("ACE" del 001 y del 002) y no debe duplicarse. Prefiere la
        // marca viva (eliminado = false ordena primero) con el id más bajo.
        $buscar = $pg->prepare("SELECT id FROM marcas WHERE id_empresa = :e AND UPPER(TRIM(nombre)) = UPPER(TRIM(:nom)) ORDER BY eliminado, id LIMIT 1");
        $ins = $pg->prepare("INSERT INTO marcas (id_empresa, id_usuario, nombre, status, created_by) VALUES (:e, :u, :nom, 1, :cb) RETURNING id");
        $insMap = $this->stmtMap($pg, 'marcas');

        $stmt = $mysql->query("SELECT id_marca, nombre_marca FROM marca WHERE ruc_empresa LIKE " . $mysql->quote($base . '%'));
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $r['id_marca'];
            if (isset($done[(string) $old])) { $res['ya_migrados']++; continue; }
            // Mismo criterio que el módulo Marcas (MarcaService::crear): el nombre se guarda en
            // MAYÚSCULAS. Capado al largo de la columna destino (varchar 150).
            $nombre = mb_substr(mb_strtoupper(trim((string) $r['nombre_marca']), 'UTF-8'), 0, 150, 'UTF-8');
            if ($nombre === '') { $res['omitidos']++; continue; }
            try {
                $pg->beginTransaction();
                $buscar->execute([':e' => $idEmpresa, ':nom' => $nombre]);
                $ex = $buscar->fetchColumn();
                if ($ex !== false) { $idDest = (int) $ex; $vin = true; $res['vinculados']++; if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = $nombre; } }
                else {
                    $ins->execute([':e' => $idEmpresa, ':u' => $idUsuario, ':nom' => $nombre, ':cb' => $idUsuario]);
                    $idDest = (int) $ins->fetchColumn(); $vin = false; $res['migrados']++;
                }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idDest, ':cn' => substr($nombre, 0, 120), ':vin' => $vin ? 't' : 'f', ':cb' => $idUsuario]);
                $pg->commit(); $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) $pg->rollBack();
                $res['errores']++;
            }
        }
        // Enlaza los productos que ya estaban migrados (empresas migradas antes de que existiera esta
        // entidad). Si Productos aún no se migra, no hay nada que enlazar y devuelve 0.
        $res['productos_marcados'] = $this->enlazarMarcasEnProductos($idEmpresa, $idUsuario, $pg, $mysql);
        return $res;
    }

    /**
     * Mapa `id_producto (viejo) => id_marca (nueva)` a partir de la tabla puente vieja `marca_producto`
     * y del mapa de marcas ya migradas de la empresa. Devuelve [] si aún no se migró el catálogo.
     *
     * Se filtra por `id_marca` (no por `ruc_empresa`): hay filas de `marca_producto` con el
     * ruc_empresa en blanco cuya marca sí pertenece a la empresa, y filtrando por RUC se perderían.
     * El viejo admite varias filas por producto — casi siempre la MISMA marca repetida —; se queda con
     * la última (mayor id_marca_producto).
     *
     * @return array<int,int>
     */
    private function mapaMarcaPorProducto(int $idEmpresa, PDO $pg, PDO $mysql): array
    {
        $mapMarca = [];
        $q = $pg->prepare("SELECT id_origen, id_destino FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'marcas'");
        $q->execute([$idEmpresa]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) { $mapMarca[(int) $r['id_origen']] = (int) $r['id_destino']; }
        if (!$mapMarca) { return []; }

        $out = [];
        $ids = array_map('intval', array_keys($mapMarca)); // ya casteados a int → seguro para interpolar
        foreach (array_chunk($ids, 500) as $chunk) {
            $st = $mysql->query("SELECT id_producto, id_marca FROM marca_producto WHERE id_marca IN (" . implode(',', $chunk) . ") ORDER BY id_marca_producto");
            while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
                $idm = $mapMarca[(int) $r['id_marca']] ?? null;
                if ($idm !== null) { $out[(int) $r['id_producto']] = $idm; } // la última fila gana
            }
        }
        return $out;
    }

    /**
     * Escribe `productos.id_marca` en los productos migrados de la empresa, según la tabla puente vieja.
     * Devuelve cuántos productos quedaron marcados (solo cuenta los que cambiaron).
     *
     * A los productos que la migración INSERTÓ se les fija/corrige la marca; a los VINCULADOS (nativos
     * del sistema nuevo) solo se les completa si no tienen ninguna — igual que en el resto de la
     * migración, un registro nativo no se machaca. Todo en una sola transacción.
     */
    private function enlazarMarcasEnProductos(int $idEmpresa, int $idUsuario, PDO $pg, PDO $mysql): int
    {
        $marcaDe = $this->mapaMarcaPorProducto($idEmpresa, $pg, $mysql);
        if (!$marcaDe) { return 0; }

        $q = $pg->prepare("SELECT id_origen, id_destino, vinculado FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'productos'");
        $q->execute([$idEmpresa]);
        $prods = $q->fetchAll(PDO::FETCH_ASSOC);
        if (!$prods) { return 0; }

        // Placeholders distintos para el mismo valor (:m / :m2): PDO/pgsql no admite repetir un
        // placeholder con nombre en la misma sentencia.
        $upd = $pg->prepare("UPDATE productos SET id_marca = :m, updated_at = now(), updated_by = :u
                              WHERE id = :p AND id_empresa = :e AND id_marca IS DISTINCT FROM :m2");
        $updVin = $pg->prepare("UPDATE productos SET id_marca = :m, updated_at = now(), updated_by = :u
                                 WHERE id = :p AND id_empresa = :e AND id_marca IS NULL");
        $n = 0;
        $pg->beginTransaction();
        try {
            foreach ($prods as $row) {
                $idMarca = $marcaDe[(int) $row['id_origen']] ?? null;
                if ($idMarca === null) { continue; }
                $vinculado = in_array((string) $row['vinculado'], ['1', 't', 'true'], true); // pgsql/PDO devuelve '1' / ''
                $st  = $vinculado ? $updVin : $upd;
                $par = [':m' => $idMarca, ':u' => $idUsuario, ':p' => (int) $row['id_destino'], ':e' => $idEmpresa];
                if (!$vinculado) { $par[':m2'] = $idMarca; }
                $st->execute($par);
                $n += $st->rowCount();
            }
            $pg->commit();
        } catch (Throwable $ex) {
            if ($pg->inTransaction()) $pg->rollBack();
            throw $ex;
        }
        return $n;
    }

    /**
     * Categoría de cada producto. El viejo guarda el catálogo de categorías en `grupo_familiar_producto`
     * (id_grupo, nombre_grupo, por ruc_empresa) y la asignación en la tabla puente
     * `grupo_producto_asignado` (id_producto → id_grupo); `productos_servicios` no tiene columna de
     * categoría. Cada grupo se crea (o reutiliza por nombre, sin distinguir mayúsculas) en `categorias`
     * de la empresa y se fija `productos.id_categoria`: en los productos que INSERTÓ la migración manda
     * el viejo; en los vinculados (nativos) solo se completa si no tenían categoría. Idempotente.
     *
     * @return array{creadas:int, enlazados:int}
     */
    private function enlazarCategoriasEnProductos(int $idEmpresa, string $base, int $idUsuario, PDO $pg, PDO $mysql): array
    {
        $out = ['creadas' => 0, 'enlazados' => 0];
        $qBase = $mysql->quote($base . '%');

        $grupos = [];
        foreach ($mysql->query("SELECT id_grupo, nombre_grupo FROM grupo_familiar_producto WHERE ruc_empresa LIKE $qBase") as $g) {
            $nom = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $g['nombre_grupo'])), 0, 100);
            if ($nom !== '') { $grupos[(int) $g['id_grupo']] = $nom; }
        }
        if (!$grupos) { return $out; }

        // Asignación vigente por producto: la más reciente (en el viejo casi nunca hay más de una).
        $grupoDe = [];
        foreach ($mysql->query("SELECT id_producto, id_grupo FROM grupo_producto_asignado WHERE ruc_empresa LIKE $qBase ORDER BY id_grupo_producto") as $a) {
            if (isset($grupos[(int) $a['id_grupo']])) { $grupoDe[(int) $a['id_producto']] = (int) $a['id_grupo']; }
        }

        $q = $pg->prepare("SELECT id_origen, id_destino, vinculado FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'productos'");
        $q->execute([$idEmpresa]);
        $prods = $q->fetchAll(PDO::FETCH_ASSOC);

        // Categorías existentes de la empresa por nombre normalizado (vivas primero). La unicidad
        // (id_empresa, nombre) incluye las eliminadas: si la única coincidencia está eliminada se reactiva.
        $catPorNombre = [];
        $qc = $pg->prepare("SELECT id, nombre, COALESCE(eliminado, false) AS eliminado FROM categorias WHERE id_empresa = ? ORDER BY COALESCE(eliminado, false), id");
        $qc->execute([$idEmpresa]);
        foreach ($qc->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $k = mb_strtoupper(trim((string) $c['nombre']));
            if (!isset($catPorNombre[$k])) { $catPorNombre[$k] = ['id' => (int) $c['id'], 'eliminado' => !empty($c['eliminado'])]; }
        }
        $insCat = $pg->prepare("INSERT INTO categorias (id_empresa, id_usuario, nombre, status, created_by, eliminado) VALUES (?, ?, ?, 1, ?, false) RETURNING id");
        $revCat = $pg->prepare("UPDATE categorias SET eliminado = false, deleted_at = NULL, deleted_by = NULL, updated_at = now(), updated_by = ? WHERE id = ? AND id_empresa = ?");
        $upd    = $pg->prepare("UPDATE productos SET id_categoria = :c, updated_at = now(), updated_by = :u
                                 WHERE id = :p AND id_empresa = :e AND id_categoria IS DISTINCT FROM :c2");
        $updVin = $pg->prepare("UPDATE productos SET id_categoria = :c, updated_at = now(), updated_by = :u
                                 WHERE id = :p AND id_empresa = :e AND id_categoria IS NULL");

        $pg->beginTransaction();
        try {
            // Solo se crean las categorías que tienen al menos un producto migrado asignado.
            $usados = [];
            foreach ($prods as $row) {
                $g = $grupoDe[(int) $row['id_origen']] ?? null;
                if ($g !== null) { $usados[$g] = true; }
            }
            $catDeGrupo = [];
            foreach (array_keys($usados) as $g) {
                $k = mb_strtoupper($grupos[$g]);
                if (!isset($catPorNombre[$k])) {
                    $insCat->execute([$idEmpresa, $idUsuario, $grupos[$g], $idUsuario]);
                    $catPorNombre[$k] = ['id' => (int) $insCat->fetchColumn(), 'eliminado' => false];
                    $out['creadas']++;
                } elseif ($catPorNombre[$k]['eliminado']) {
                    $revCat->execute([$idUsuario, $catPorNombre[$k]['id'], $idEmpresa]);
                    $catPorNombre[$k]['eliminado'] = false;
                }
                $catDeGrupo[$g] = $catPorNombre[$k]['id'];
            }
            foreach ($prods as $row) {
                $g = $grupoDe[(int) $row['id_origen']] ?? null;
                if ($g === null || !isset($catDeGrupo[$g])) { continue; }
                $vinculado = in_array((string) $row['vinculado'], ['1', 't', 'true'], true); // pgsql/PDO devuelve '1' / ''
                $par = [':c' => $catDeGrupo[$g], ':u' => $idUsuario, ':p' => (int) $row['id_destino'], ':e' => $idEmpresa];
                if ($vinculado) { $updVin->execute($par); $out['enlazados'] += $updVin->rowCount(); }
                else { $par[':c2'] = $catDeGrupo[$g]; $upd->execute($par); $out['enlazados'] += $upd->rowCount(); }
            }
            $pg->commit();
        } catch (Throwable $ex) {
            if ($pg->inTransaction()) $pg->rollBack();
            throw $ex;
        }
        return $out;
    }

    private function migrarProductos(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'productos', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'producto sin código ni nombre', 'errores' => 0];

        $done = []; // id_origen => ['id' => id_destino, 'vin' => bool]
        $q = $pg->prepare("SELECT id_origen, id_destino, vinculado FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'productos'");
        $q->execute([$idEmpresa]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $done[(string) $o['id_origen']] = ['id' => (int) $o['id_destino'], 'vin' => (bool) $o['vinculado']];
        }

        $um = $this->mapaUnidades($idEmpresa, $mysql, $pg); // unidad de medida vieja → nueva (por nombre)

        // Dedup por (id_empresa, codigo) — no hay unique constraint, se controla aquí.
        $buscar = $pg->prepare("SELECT id FROM productos WHERE id_empresa = :e AND codigo = :cod LIMIT 1");
        // Al re-migrar: corrige el IVA y la UNIDAD de medida de los productos que insertó la migración
        // (corridas viejas guardaban el CÓDIGO SRI en tarifa_iva y no traían la unidad). COALESCE en IVA
        // para no borrarlo si esta corrida no lo resuelve.
        $updIva = $pg->prepare("UPDATE productos SET id_medida = ?, id_tipo_medida = ?, tarifa_iva = COALESCE(?, tarifa_iva), updated_at = now(), updated_by = ? WHERE id = ? AND id_empresa = ?");
        $ins = $pg->prepare(
            "INSERT INTO productos (id_empresa, codigo, nombre, codigo_auxiliar, codigo_barras, precio_base, tipo_produccion, tarifa_iva, id_medida, id_tipo_medida, status, inventariable, id_usuario, created_by)
             VALUES (:e, :cod, :nom, :aux, :barras, :precio, :tipo, :iva, :medida, :tipomedida, :status, :inv, :u, :cb) RETURNING id"
        );
        $insMap = $pg->prepare(
            "INSERT INTO migracion_mysql_map (id_empresa, entidad, id_origen, id_destino, clave_natural, vinculado, created_by)
             VALUES (:e, 'productos', :o, :d, :cn, :vin, :cb) ON CONFLICT (id_empresa, entidad, id_origen) DO NOTHING"
        );

        $stmt = $mysql->query(
            "SELECT id, codigo_producto, nombre_producto, codigo_auxiliar, precio_producto, tipo_produccion, tarifa_iva, status, id_unidad_medida
               FROM productos_servicios WHERE ruc_empresa LIKE " . $mysql->quote($base . '%')
        );

        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $r['id'];
            // Unidad de medida: casa la vieja con la nueva de la empresa (id 0/no casado → UNIDAD).
            $oldUm = (int) $r['id_unidad_medida'];
            $par   = ($oldUm > 0 ? ($um['map'][$oldUm] ?? null) : null) ?? $um['default'];
            [$idMedida, $idTipoMed] = $par ?? [null, null];
            if (isset($done[(string) $old])) {
                // Ya migrado: reconciliar IVA y UNIDAD solo si lo INSERTÓ la migración (los 'vinculado' son
                // productos nativos del sistema nuevo y no se tocan).
                if (!$done[(string) $old]['vin']) {
                    $ivaOk = $this->ivaIdPorCodigo($pg, (string) $r['tarifa_iva']);
                    $updIva->execute([$idMedida, $idTipoMed, $ivaOk, $idUsuario, $done[(string) $old]['id'], $idEmpresa]);
                }
                $res['ya_migrados']++;
                continue;
            }
            $codigo = trim((string) $r['codigo_producto']);
            $nombre = trim((string) $r['nombre_producto']);
            if ($codigo === '' && $nombre === '') {
                $res['omitidos']++;
                continue;
            }
            if ($codigo === '') {
                $codigo = 'MIG-' . $old; // sin código: se genera uno estable
            }
            if ($nombre === '') {
                $nombre = $codigo;
            }
            $tipo = trim((string) $r['tipo_produccion']);
            if ($tipo === '') {
                $tipo = '01';
            }
            // IVA por CÓDIGO SRI → id de tarifa_iva (ver ivaIdPorCodigo: nunca por porcentaje).
            $iva = $this->ivaIdPorCodigo($pg, (string) $r['tarifa_iva']);

            try {
                $pg->beginTransaction();
                $buscar->execute([':e' => $idEmpresa, ':cod' => $codigo]);
                $existente = $buscar->fetchColumn();
                if ($existente !== false) {
                    $idDest = (int) $existente;
                    $vin = true;
                    $res['vinculados']++;
                    if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = $codigo . ' · ' . $nombre; }
                } else {
                    $ins->execute([
                        ':e' => $idEmpresa, ':cod' => $codigo, ':nom' => $nombre,
                        ':aux' => trim((string) ($r['codigo_auxiliar'] ?? '')), ':barras' => '',
                        ':precio' => (float) ($r['precio_producto'] ?? 0), ':tipo' => $tipo, ':iva' => $iva,
                        ':medida' => $idMedida, ':tipomedida' => $idTipoMed,
                        ':status' => (int) ($r['status'] ?? 1), ':inv' => $tipo === '01' ? 't' : 'f',
                        ':u' => $idUsuario, ':cb' => $idUsuario,
                    ]);
                    $idDest = (int) $ins->fetchColumn();
                    $vin = false;
                    $res['migrados']++;
                }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idDest, ':cn' => substr($codigo, 0, 120), ':vin' => $vin ? 't' : 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = ['id' => $idDest, 'vin' => $vin];
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) {
                    $pg->rollBack();
                }
                $res['errores']++;
            }
        }
        // Marca de cada producto: el viejo la guarda en la tabla puente `marca_producto`, no en
        // `productos_servicios`. Requiere el catálogo de Marcas ya migrado (si no, devuelve 0).
        $res['productos_marcados'] = $this->enlazarMarcasEnProductos($idEmpresa, $idUsuario, $pg, $mysql);
        // Categoría de cada producto: catálogo `grupo_familiar_producto` + puente `grupo_producto_asignado`.
        $cat = $this->enlazarCategoriasEnProductos($idEmpresa, $base, $idUsuario, $pg, $mysql);
        $res['categorias_creadas']      = $cat['creadas'];
        $res['productos_categorizados'] = $cat['enlazados'];
        return $res;
    }

    /** Migra los proveedores del contribuyente. */
    private function migrarProveedores(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'proveedores', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'proveedor sin identificación (RUC/cédula)', 'errores' => 0];

        $done = []; // id_origen => ['id' => id_destino, 'vin' => bool]
        $q = $pg->prepare("SELECT id_origen, id_destino, vinculado FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'proveedores'");
        $q->execute([$idEmpresa]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $done[(string) $o['id_origen']] = ['id' => (int) $o['id_destino'], 'vin' => (bool) $o['vinculado']];
        }

        // Dedup por (id_empresa, identificacion) — sin unique constraint, se controla aquí.
        $buscar = $pg->prepare("SELECT id FROM proveedores WHERE id_empresa = :e AND identificacion = :ident LIMIT 1");
        // Al re-migrar: corrige "parte relacionada" de los proveedores que insertó la migración.
        $updRel = $pg->prepare("UPDATE proveedores SET relacionado = false, updated_at = now(), updated_by = ? WHERE id = ? AND id_empresa = ?");
        $ins = $pg->prepare(
            "INSERT INTO proveedores (id_empresa, id_usuario, razon_social, nombre_comercial, tipo_id_proveedor, identificacion, email, direccion, telefono, tipo_empresa, plazo, unidad_tiempo, relacionado, tipo_cta, numero_cta, created_by)
             VALUES (:e, :u, :rs, :nc, :tipo, :ident, :mail, :dir, :tel, :temp, :plazo, :ut, :rel, :tcta, :ncta, :cb) RETURNING id"
        );
        $insMap = $pg->prepare(
            "INSERT INTO migracion_mysql_map (id_empresa, entidad, id_origen, id_destino, clave_natural, vinculado, created_by)
             VALUES (:e, 'proveedores', :o, :d, :cn, :vin, :cb) ON CONFLICT (id_empresa, entidad, id_origen) DO NOTHING"
        );

        $stmt = $mysql->query(
            "SELECT id_proveedor, razon_social, nombre_comercial, tipo_id_proveedor, ruc_proveedor, mail_proveedor, dir_proveedor, telf_proveedor, tipo_empresa, plazo, unidad_tiempo, relacionado, tipo_cta, numero_cta
               FROM proveedores WHERE ruc_empresa LIKE " . $mysql->quote($base . '%')
        );

        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $r['id_proveedor'];
            if (isset($done[(string) $old])) {
                // Ya migrado: corregir "parte relacionada" a NO solo si lo INSERTÓ la migración
                // (los 'vinculado' son proveedores nativos del sistema nuevo y no se tocan).
                if (!$done[(string) $old]['vin']) {
                    $updRel->execute([$idUsuario, $done[(string) $old]['id'], $idEmpresa]);
                }
                $res['ya_migrados']++;
                continue;
            }
            $ident = trim((string) $r['ruc_proveedor']);
            if ($ident === '') {
                $res['omitidos']++;
                continue;
            }
            $rs = trim((string) $r['razon_social']);
            if ($rs === '') {
                $rs = trim((string) $r['nombre_comercial']) ?: $ident;
            }
            $tipo = trim((string) $r['tipo_id_proveedor']);
            if ($tipo === '') {
                $tipo = self::inferirTipoId($ident);
            }
            // "Parte relacionada" (concepto tributario SRI): el campo `relacionado` del sistema viejo
            // NO significa eso (48.683 proveedores traen '1'), así que se migra SIEMPRE como NO.
            $rel = 'f';
            $plazo = is_numeric($r['plazo']) ? (int) $r['plazo'] : null;

            try {
                $pg->beginTransaction();
                $buscar->execute([':e' => $idEmpresa, ':ident' => $ident]);
                $existente = $buscar->fetchColumn();
                if ($existente !== false) {
                    $idDest = (int) $existente;
                    $vin = true;
                    $res['vinculados']++;
                    if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = $rs; }
                } else {
                    $ins->execute([
                        ':e' => $idEmpresa, ':u' => $idUsuario, ':rs' => $rs, ':nc' => self::nz($r['nombre_comercial']),
                        ':tipo' => $tipo, ':ident' => $ident, ':mail' => self::nz($r['mail_proveedor']),
                        ':dir' => self::nz($r['dir_proveedor']), ':tel' => self::nz($r['telf_proveedor']),
                        ':temp' => self::nz($r['tipo_empresa']), ':plazo' => $plazo, ':ut' => self::nz($r['unidad_tiempo']) ?? 'Días',
                        ':rel' => $rel, ':tcta' => self::nz($r['tipo_cta']), ':ncta' => self::nz($r['numero_cta']), ':cb' => $idUsuario,
                    ]);
                    $idDest = (int) $ins->fetchColumn();
                    $vin = false;
                    $res['migrados']++;
                }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idDest, ':cn' => substr($ident, 0, 120), ':vin' => $vin ? 't' : 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = ['id' => $idDest, 'vin' => $vin];
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) {
                    $pg->rollBack();
                }
                $res['errores']++;
            }
        }
        return $res;
    }

    /** Migra los vendedores del contribuyente. */
    private function migrarVendedores(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $res = ['entidad' => 'vendedores', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];

        $done = $this->idsMigrados($pg, $idEmpresa, 'vendedores');
        $buscar = $pg->prepare("SELECT id FROM vendedores WHERE id_empresa = :e AND identificacion = :ident LIMIT 1");
        $ins = $pg->prepare(
            "INSERT INTO vendedores (id_empresa, id_usuario, identificacion, nombre, correo, telefono, direccion, created_by)
             VALUES (:e, :u, :ident, :nom, :cor, :tel, :dir, :cb) RETURNING id"
        );
        $insMap = $this->stmtMap($pg,'vendedores');

        $stmt = $mysql->query("SELECT id_vendedor, numero_id, nombre, correo, telefono, direccion FROM vendedores WHERE ruc_empresa LIKE " . $mysql->quote($base . '%'));
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $r['id_vendedor'];
            if (isset($done[(string) $old])) { $res['ya_migrados']++; continue; }
            $ident = trim((string) $r['numero_id']) ?: ('V-' . $old);
            $nombre = trim((string) $r['nombre']) ?: $ident;
            try {
                $pg->beginTransaction();
                $buscar->execute([':e' => $idEmpresa, ':ident' => $ident]);
                $ex = $buscar->fetchColumn();
                if ($ex !== false) { $idDest = (int) $ex; $vin = true; $res['vinculados']++; if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = $nombre; } }
                else {
                    $ins->execute([':e' => $idEmpresa, ':u' => $idUsuario, ':ident' => $ident, ':nom' => $nombre,
                        ':cor' => self::nz($r['correo']), ':tel' => self::nz($r['telefono']), ':dir' => self::nz($r['direccion']), ':cb' => $idUsuario]);
                    $idDest = (int) $ins->fetchColumn(); $vin = false; $res['migrados']++;
                }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idDest, ':cn' => substr($ident, 0, 120), ':vin' => $vin ? 't' : 'f', ':cb' => $idUsuario]);
                $pg->commit(); $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) $pg->rollBack();
                $res['errores']++;
            }
        }
        return $res;
    }

    /** Migra las bodegas del contribuyente. */
    private function migrarBodegas(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $res = ['entidad' => 'bodegas', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'bodega sin nombre', 'errores' => 0];

        $done = $this->idsMigrados($pg, $idEmpresa, 'bodegas');
        // Dedup INSENSIBLE a mayúsculas y espacios: así "Central" no crea un duplicado de "CENTRAL".
        // Prefiere la bodega viva (eliminado=false ordena primero) con el id más bajo.
        $buscar = $pg->prepare("SELECT id FROM bodegas WHERE id_empresa = :e AND UPPER(TRIM(nombre)) = UPPER(TRIM(:nom)) ORDER BY eliminado, id LIMIT 1");
        $ins = $pg->prepare("INSERT INTO bodegas (id_empresa, id_usuario, nombre, created_by) VALUES (:e, :u, :nom, :cb) RETURNING id");
        $insMap = $this->stmtMap($pg,'bodegas');

        $stmt = $mysql->query("SELECT id_bodega, nombre_bodega FROM bodega WHERE ruc_empresa LIKE " . $mysql->quote($base . '%'));
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $r['id_bodega'];
            if (isset($done[(string) $old])) { $res['ya_migrados']++; continue; }
            $nombre = trim((string) $r['nombre_bodega']);
            if ($nombre === '') { $res['omitidos']++; continue; }
            try {
                $pg->beginTransaction();
                $buscar->execute([':e' => $idEmpresa, ':nom' => $nombre]);
                $ex = $buscar->fetchColumn();
                if ($ex !== false) { $idDest = (int) $ex; $vin = true; $res['vinculados']++; if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = $nombre; } }
                else {
                    $ins->execute([':e' => $idEmpresa, ':u' => $idUsuario, ':nom' => $nombre, ':cb' => $idUsuario]);
                    $idDest = (int) $ins->fetchColumn(); $vin = false; $res['migrados']++;
                }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idDest, ':cn' => substr($nombre, 0, 120), ':vin' => $vin ? 't' : 'f', ':cb' => $idUsuario]);
                $pg->commit(); $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) $pg->rollBack();
                $res['errores']++;
            }
        }
        return $res;
    }

    /**
     * Migra los empleados del contribuyente. La tabla vieja `empleados` filtra por `id_empresa` (id
     * viejo), no por `ruc_empresa`: se resuelven todos los id de empresa del RUC base vía `empresas`.
     * Catálogo maestro (solo id_empresa, sin tipo_ambiente; ver regla del módulo Empleados).
     */
    private function migrarEmpleados(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $res = ['entidad' => 'empleados', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'empleado sin identificación', 'errores' => 0];

        // id de empresa viejos que comparten el RUC base (todos los establecimientos).
        $empIds = [];
        $qe = $mysql->prepare("SELECT id FROM empresas WHERE LEFT(ruc, 10) = :b");
        $qe->execute([':b' => $base]);
        foreach ($qe->fetchAll(PDO::FETCH_COLUMN) as $eid) { $empIds[] = (int) $eid; }
        if (empty($empIds)) { return $res; }
        $inList = implode(',', array_map('intval', $empIds));

        // Mapa banco viejo (id_bancos) -> banco nuevo (bancos_ecuador.id) por codigo_banco (código SRI estable).
        $oldCod = [];
        foreach ($mysql->query("SELECT id_bancos, codigo_banco FROM bancos_ecuador") as $b) { $oldCod[(int) $b['id_bancos']] = (string) $b['codigo_banco']; }
        $newByCod = [];
        foreach ($pg->query("SELECT id, codigo_banco FROM bancos_ecuador") as $b) { $newByCod[(string) $b['codigo_banco']] = (int) $b['id']; }

        $done  = $this->idsMigrados($pg, $idEmpresa, 'empleados');
        $mapEmp = $this->mapaDe($pg, $idEmpresa, 'empleados'); // old→new, para enriquecer los ya migrados en re-corrida
        // Dedup por identificación dentro de la empresa (prefiere el vivo con id más bajo).
        $buscar = $pg->prepare("SELECT id FROM empleados WHERE id_empresa = :e AND identificacion = :ident ORDER BY eliminado, id LIMIT 1");
        $ins = $pg->prepare(
            "INSERT INTO empleados (id_empresa, tipo_id, identificacion, nombres_apellidos, direccion, email, telefono,
                                    sexo, fecha_nacimiento, estado, id_banco_ecuador, tipo_cuenta, numero_cuenta,
                                    sueldo_base, valor_quincena, decimo_tercero, decimo_cuarto, fondos_reserva, aporta_iess,
                                    aporte_personal, aporte_patronal, cargo, codigo_sectorial_iess, departamento, region, created_by)
             VALUES (:e, :tid, :ident, :nom, :dir, :cor, :tel, :sexo, :fnac, :est, :banco, :tcta, :ncta,
                     :sb, :vq, :d13, :d14, :fr, :iess, :ape, :app, :cargo, :ciess, :dep, :reg, :cb) RETURNING id"
        );
        $insMap = $this->stmtMap($pg, 'empleados');
        // Completa la ficha de nómina desde `empleados` ya migrados (re-corrida) sin duplicar.
        $updFicha = $pg->prepare(
            "UPDATE empleados SET sueldo_base = ?, valor_quincena = ?, decimo_tercero = ?, decimo_cuarto = ?,
                    fondos_reserva = ?, aporta_iess = ?, aporte_personal = ?, aporte_patronal = ?, cargo = ?,
                    codigo_sectorial_iess = ?, departamento = ?, region = ?, updated_at = now(), updated_by = ? WHERE id = ?"
        );

        // Datos de nómina del viejo (tabla `sueldos`, solo status=1 = ficha vigente). Único por empleado.
        $sueldoByEmp = [];
        foreach ($mysql->query("SELECT id_empleado, sueldo, quincena, decimo_tercero_mensual, decimo_cuarto_mensual, fondo_reserva, aporta_al_iess, ap_personal, ap_patronal, cargo_empresa, cargo_iess, departamento, region, fecha_ingreso FROM sueldos WHERE status = 1 AND id_empresa IN ($inList)") as $s) {
            $sueldoByEmp[(int) $s['id_empleado']] = $s;
        }
        // Nombre de departamento (FK viejo → texto para empleados.departamento).
        $depNombre = [];
        foreach ($mysql->query("SELECT id, nombre FROM departamentos WHERE id_empresa IN ($inList)") as $d) { $depNombre[(int) $d['id']] = (string) $d['nombre']; }
        // fecha_ingreso → un periodo en `empleado_periodos` (sin fecha_salida). Idempotente por (empleado, fecha).
        $periodoExiste = $pg->prepare("SELECT 1 FROM empleado_periodos WHERE id_empleado = ? AND fecha_ingreso = ? AND eliminado = false LIMIT 1");
        $insPeriodo    = $pg->prepare("INSERT INTO empleado_periodos (id_empleado, id_empresa, fecha_ingreso, created_by) VALUES (?, ?, ?, ?)");

        // Convierte una fila de `sueldos` a los valores de la ficha nueva (o nulos si no hay fila).
        $fichaDeSueldo = function (?array $s) use ($depNombre): array {
            if ($s === null) {
                return ['sb'=>null,'vq'=>null,'d13'=>null,'d14'=>null,'fr'=>null,'iess'=>null,'ape'=>null,'app'=>null,'cargo'=>null,'ciess'=>null,'dep'=>null,'reg'=>null,'fing'=>null];
            }
            $modoDecimo = static fn($v) => ((int) $v === 1) ? 'mensualiza' : 'acumula'; // *_mensual: 1=mensualiza, 0=acumula
            $fr  = ['1' => 'rol', '2' => 'planilla', '4' => 'no_se_paga'][(string) (int) $s['fondo_reserva']] ?? 'no_se_paga'; // 3 (raro) → no_se_paga
            $reg = ((int) $s['region'] === 1) ? 'costa' : 'sierra'; // 1=costa, 2 y 3=sierra
            $cargo = trim((string) $s['cargo_empresa']);
            $ciess = trim((string) $s['cargo_iess']);
            return [
                'sb'   => (float) $s['sueldo'],
                'vq'   => (float) $s['quincena'],
                'd13'  => $modoDecimo($s['decimo_tercero_mensual']),
                'd14'  => $modoDecimo($s['decimo_cuarto_mensual']),
                'fr'   => $fr,
                'iess' => ((int) $s['aporta_al_iess'] === 1),
                'ape'  => (float) $s['ap_personal'],
                'app'  => (float) $s['ap_patronal'],
                'cargo'=> $cargo !== '' ? mb_substr($cargo, 0, 255) : null,
                'ciess'=> $ciess !== '' ? mb_substr($ciess, 0, 50) : null,
                'dep'  => isset($depNombre[(int) $s['departamento']]) ? mb_substr($depNombre[(int) $s['departamento']], 0, 255) : null,
                'reg'  => $reg,
                'fing' => self::fechaCorta($s['fecha_ingreso']),
            ];
        };

        // Rubros fijos del viejo (`detalle_sueldos`, enlaza por id_sueldo → sueldos.id → id_empleado; solo status=1)
        // → `empleado_rubros_fijos`. tipo 1=ingreso, 2=egreso; aporta_al_iess viene como texto 'true'/'false'.
        $rubrosByEmp = [];
        foreach ($mysql->query("SELECT s.id_empleado, ds.tipo, ds.valor, ds.detalle, ds.aporta_al_iess
                                  FROM detalle_sueldos ds JOIN sueldos s ON s.id = ds.id_sueldo
                                 WHERE s.status = 1 AND s.id_empresa IN ($inList)") as $d) {
            $rubrosByEmp[(int) $d['id_empleado']][] = $d;
        }
        $rubroExiste = $pg->prepare("SELECT 1 FROM empleado_rubros_fijos WHERE id_empleado = ? AND id_empresa = ? AND tipo = ? AND nombre = ? AND ROUND(COALESCE(valor,0),2) = ? AND eliminado = false LIMIT 1");
        $insRubro    = $pg->prepare("INSERT INTO empleado_rubros_fijos (id_empleado, id_empresa, tipo, nombre, valor, aporta_iess, frecuencia, created_by) VALUES (?, ?, ?, ?, ?, ?, 'mensual', ?)");
        // Inserta los rubros fijos de un empleado (idempotente: no duplica por tipo+nombre+valor; respeta manuales).
        $aplicarRubros = function (int $idDest, int $oldEmp) use (&$rubrosByEmp, $idEmpresa, $idUsuario, $rubroExiste, $insRubro): void {
            foreach ($rubrosByEmp[$oldEmp] ?? [] as $d) {
                $tipo   = ((int) $d['tipo'] === 1) ? 'ingreso' : 'egreso';
                $nombre = trim((string) $d['detalle']);
                if ($nombre === '') { $nombre = ($tipo === 'ingreso') ? 'Ingreso' : 'Egreso'; }
                $nombre = mb_substr($nombre, 0, 100);
                $valor  = round((float) $d['valor'], 2);
                $ai     = (strtolower(trim((string) $d['aporta_al_iess'])) === 'true') ? 't' : 'f';
                $rubroExiste->execute([$idDest, $idEmpresa, $tipo, $nombre, $valor]);
                if ($rubroExiste->fetchColumn() === false) {
                    $insRubro->execute([$idDest, $idEmpresa, $tipo, $nombre, $valor, $ai, $idUsuario]);
                }
            }
        };

        $stmt = $mysql->query("SELECT id, tipo_id, documento, nombres_apellidos, direccion, email, telefono, sexo, fecha_nacimiento, status, id_banco, tipo_cta, numero_cta FROM empleados WHERE id_empresa IN ($inList)");
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $r['id'];
            if (isset($done[(string) $old])) {
                $res['ya_migrados']++;
                // Ya migrado: en re-corrida completar la ficha de nómina + periodo desde `sueldos`.
                $sYa = $sueldoByEmp[$old] ?? null;
                $idYa = (int) ($mapEmp[(string) $old] ?? 0);
                if ($idYa > 0 && ($sYa !== null || !empty($rubrosByEmp[$old]))) {
                    try {
                        $pg->beginTransaction();
                        if ($sYa !== null) {
                            $fYa = $fichaDeSueldo($sYa);
                            $updFicha->execute([$fYa['sb'], $fYa['vq'], $fYa['d13'], $fYa['d14'], $fYa['fr'], $fYa['iess'] ? 't' : 'f', $fYa['ape'], $fYa['app'], $fYa['cargo'], $fYa['ciess'], $fYa['dep'], $fYa['reg'], $idUsuario, $idYa]);
                            if ($fYa['fing'] !== null && $fYa['fing'] >= '1900-01-01') {
                                $periodoExiste->execute([$idYa, $fYa['fing']]);
                                if ($periodoExiste->fetchColumn() === false) { $insPeriodo->execute([$idYa, $idEmpresa, $fYa['fing'], $idUsuario]); }
                            }
                        }
                        $aplicarRubros($idYa, $old); // rubros fijos desde detalle_sueldos
                        $pg->commit();
                    } catch (Throwable $ex) { if ($pg->inTransaction()) { $pg->rollBack(); } }
                }
                continue;
            }
            $ident = trim((string) $r['documento']);
            if ($ident === '') { $res['omitidos']++; continue; }
            $nombre = trim((string) $r['nombres_apellidos']) ?: $ident;

            // Mapeos de códigos viejos -> valores del sistema nuevo.
            $tipoId = ((int) $r['tipo_id'] === 3) ? 'pasaporte' : 'cedula';          // legacy: casi todo 1 (cédula)
            $sexo   = ['1' => 'M', '2' => 'F'][(string) $r['sexo']] ?? null;
            $estado = ((int) $r['status'] === 1) ? 'activo' : 'inactivo';
            $tcta   = ['1' => 'ahorros', '2' => 'corriente'][(string) $r['tipo_cta']] ?? null;
            $oldB   = (int) $r['id_banco'];
            $banco  = ($oldB > 0 && isset($oldCod[$oldB], $newByCod[$oldCod[$oldB]])) ? $newByCod[$oldCod[$oldB]] : null;

            $s = $sueldoByEmp[$old] ?? null; // ficha de nómina (o null si el empleado no está en `sueldos`)
            $f = $fichaDeSueldo($s);
            try {
                $pg->beginTransaction();
                $buscar->execute([':e' => $idEmpresa, ':ident' => $ident]);
                $ex = $buscar->fetchColumn();
                if ($ex !== false) {
                    $idDest = (int) $ex; $vin = true; $res['vinculados']++;
                    if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = $nombre; }
                    // Empleado ya existente: completar la ficha de nómina desde `sueldos` (si la hay).
                    if ($s !== null) {
                        $updFicha->execute([$f['sb'], $f['vq'], $f['d13'], $f['d14'], $f['fr'], $f['iess'] ? 't' : 'f', $f['ape'], $f['app'], $f['cargo'], $f['ciess'], $f['dep'], $f['reg'], $idUsuario, $idDest]);
                    }
                } else {
                    $ins->execute([
                        ':e' => $idEmpresa, ':tid' => $tipoId, ':ident' => $ident, ':nom' => $nombre,
                        ':dir' => self::nz($r['direccion']), ':cor' => self::nz($r['email']), ':tel' => self::nz($r['telefono']),
                        ':sexo' => $sexo, ':fnac' => self::fechaCorta($r['fecha_nacimiento']), ':est' => $estado,
                        ':banco' => $banco, ':tcta' => $tcta, ':ncta' => self::nz($r['numero_cta']),
                        ':sb' => $f['sb'], ':vq' => $f['vq'], ':d13' => $f['d13'], ':d14' => $f['d14'], ':fr' => $f['fr'],
                        ':iess' => ($s !== null ? ($f['iess'] ? 't' : 'f') : null), ':ape' => $f['ape'], ':app' => $f['app'],
                        ':cargo' => $f['cargo'], ':ciess' => $f['ciess'], ':dep' => $f['dep'], ':reg' => $f['reg'], ':cb' => $idUsuario,
                    ]);
                    $idDest = (int) $ins->fetchColumn(); $vin = false; $res['migrados']++;
                }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idDest, ':cn' => substr($ident, 0, 120), ':vin' => $vin ? 't' : 'f', ':cb' => $idUsuario]);
                // fecha_ingreso → periodo laboral (idempotente: no duplica si ya existe ese ingreso).
                if ($f['fing'] !== null && $f['fing'] >= '1900-01-01') {
                    $periodoExiste->execute([$idDest, $f['fing']]);
                    if ($periodoExiste->fetchColumn() === false) {
                        $insPeriodo->execute([$idDest, $idEmpresa, $f['fing'], $idUsuario]);
                    }
                }
                $aplicarRubros($idDest, $old); // rubros fijos desde detalle_sueldos
                $pg->commit(); $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /**
     * Novedades de nómina del viejo (`novedades`, solo status=1) → tabla `novedades` del nuevo.
     * Requiere que Empleados ya esté migrado (enlaza por el empleado). El `id_novedad` viejo = codigo
     * del catálogo `App\models\CatalogoNovedades` (1=Otros Ingresos … 14=Aviso de salida); el
     * `motivo_salida` (V/T/R/B/S/D/I/F/A) = motivos del mismo catálogo. aplica_en: R→rol, Q→quincena.
     */
    private function migrarNovedades(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $res = ['entidad' => 'novedades', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'empleado no migrado o tipo desconocido', 'errores' => 0];

        // id de empresa viejos que comparten el RUC base (todos los establecimientos).
        $empIds = [];
        $qe = $mysql->prepare("SELECT id FROM empresas WHERE LEFT(ruc, 10) = :b");
        $qe->execute([':b' => $base]);
        foreach ($qe->fetchAll(PDO::FETCH_COLUMN) as $eid) { $empIds[] = (int) $eid; }
        if (empty($empIds)) { return $res; }
        $inList = implode(',', array_map('intval', $empIds));

        $mapEmp = $this->mapaDe($pg, $idEmpresa, 'empleados'); // id empleado viejo → nuevo
        $done   = $this->idsMigrados($pg, $idEmpresa, 'novedades');
        $insMap = $this->stmtMap($pg, 'novedades');
        // tipo_ambiente = el de la empresa (el default '1' de la columna ocultaría las novedades migradas
        // si la empresa opera en ambiente '2'). Mismo criterio que el resto de la migración.
        $amb    = $this->ambienteEmpresa($pg, $idEmpresa);
        // Anticipo (3) y Préstamo Empresa (9): en el viejo se registraban YA pagados/desembolsados
        // (sin egreso). Se marca `desembolsado_migrado=true` para que el módulo de nómina los trate
        // como desembolsados (no los muestre pendientes ni los vuelva a pedir por egreso). Ver Camino 1.
        $insNov = $pg->prepare(
            "INSERT INTO novedades (id_empresa, id_empleado, tipo_codigo, tipo_nombre, fecha, periodo_mes, periodo_anio, valor, motivo_codigo, motivo_nombre, observacion, aplica_en, estado, tipo_ambiente, desembolsado_migrado, created_by)
             VALUES (:e, :emp, :tc, :tn, :fe, :pm, :pa, :val, :mc, :mn, :obs, :ap, 'activo', :amb, :dm, :cb) RETURNING id"
        );

        $stmt = $mysql->query("SELECT id, id_empleado, id_novedad, fecha_novedad, mes_ano, valor, detalle, motivo_salida, aplica_en FROM novedades WHERE status = 1 AND id_empresa IN ($inList) ORDER BY id");
        while ($n = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $n['id'];
            if (isset($done[(string) $old])) { $res['ya_migrados']++; continue; }
            $idEmp = (int) ($mapEmp[(string) $n['id_empleado']] ?? 0);
            if ($idEmp <= 0) { $res['omitidos']++; continue; } // empleado no migrado

            $tipoCod = (string) (int) $n['id_novedad'];
            $tipoNom = \App\models\CatalogoNovedades::nombreTipo($tipoCod);
            if ($tipoNom === null) { $res['omitidos']++; continue; } // tipo fuera del catálogo

            $mes = 0; $anio = 0;
            if (preg_match('/^(\d{1,2})-(\d{4})$/', trim((string) $n['mes_ano']), $mm)) { $mes = (int) $mm[1]; $anio = (int) $mm[2]; }
            $fecha = self::fechaCorta($n['fecha_novedad']);
            if (($mes < 1 || $mes > 12 || $anio < 1900) && $fecha !== null) { $mes = (int) substr($fecha, 5, 2); $anio = (int) substr($fecha, 0, 4); }
            if ($fecha === null && $anio >= 1900 && $mes >= 1) { $fecha = sprintf('%04d-%02d-01', $anio, $mes); }
            if ($fecha === null || $mes < 1 || $mes > 12 || $anio < 1900) { $res['omitidos']++; continue; }

            $aplica = (strtoupper(trim((string) $n['aplica_en'])) === 'Q') ? 'quincena' : 'rol';
            $mot    = trim((string) $n['motivo_salida']);
            $motCod = \App\models\CatalogoNovedades::esMotivoValido($mot) ? $mot : null;
            $motNom = $motCod !== null ? \App\models\CatalogoNovedades::nombreMotivo($motCod) : null;
            $det    = trim((string) $n['detalle']);
            $obs    = ($det === '') ? null : mb_substr($det, 0, 2000);
            $valor  = round((float) $n['valor'], 2);

            try {
                $pg->beginTransaction();
                $insNov->execute([
                    ':e' => $idEmpresa, ':emp' => $idEmp, ':tc' => $tipoCod, ':tn' => $tipoNom, ':fe' => $fecha,
                    ':pm' => $mes, ':pa' => $anio, ':val' => $valor, ':mc' => $motCod, ':mn' => $motNom,
                    ':obs' => $obs, ':ap' => $aplica, ':amb' => $amb,
                    ':dm' => in_array($tipoCod, ['3', '9'], true) ? 't' : 'f', ':cb' => $idUsuario,
                ]);
                $idNv = (int) $insNov->fetchColumn();
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idNv, ':cn' => "$tipoCod-$mes/$anio", ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }

        // Reconcile de tipo_ambiente en LOTE: las novedades ya migradas (que el loop salta como
        // "ya migradas") pudieron quedar en el ambiente por defecto '1'; se re-estampan al ambiente
        // ACTUAL de la empresa. Así una re-migración corrige las que quedaron invisibles. Solo las
        // insertadas por la migración (vinculado=false).
        try {
            $updAmb = $pg->prepare("UPDATE novedades nv SET tipo_ambiente = :amb, updated_at = now()
                WHERE nv.id_empresa = :e AND nv.eliminado = false AND CAST(nv.tipo_ambiente AS VARCHAR(1)) <> :amb2
                  AND EXISTS (SELECT 1 FROM migracion_mysql_map m WHERE m.id_empresa = nv.id_empresa AND m.entidad = 'novedades' AND m.id_destino = nv.id AND m.vinculado = false)");
            $updAmb->execute([':amb' => $amb, ':e' => $idEmpresa, ':amb2' => $amb]);
            $res['ambiente_corregido'] = $updAmb->rowCount();
        } catch (Throwable $ex) {
            if (empty($res['error_muestra'])) { $res['error_muestra'] = 'ambiente lote: ' . substr($ex->getMessage(), 0, 150); }
        }

        // Reconcile en LOTE del flag de desembolso: marca desembolsado_migrado=true en anticipos (3) y
        // préstamos empresa (9) migrados que aún estén en false (las ya migradas que el loop salta). Así
        // una re-migración deja saldadas las que quedaron pendientes. Solo las insertadas por la migración.
        try {
            $updDes = $pg->prepare("UPDATE novedades nv SET desembolsado_migrado = true, updated_at = now()
                WHERE nv.id_empresa = :e AND nv.eliminado = false AND nv.tipo_codigo IN ('3','9') AND nv.desembolsado_migrado = false
                  AND EXISTS (SELECT 1 FROM migracion_mysql_map m WHERE m.id_empresa = nv.id_empresa AND m.entidad = 'novedades' AND m.id_destino = nv.id AND m.vinculado = false)");
            $updDes->execute([':e' => $idEmpresa]);
            $res['desembolso_marcado'] = $updDes->rowCount();
        } catch (Throwable $ex) {
            if (empty($res['error_muestra'])) { $res['error_muestra'] = 'desembolso lote: ' . substr($ex->getMessage(), 0, 150); }
        }

        // Conciliar contra los roles/quincenas YA migrados: si estos se migraron antes que las novedades,
        // la conciliación que corre al migrar roles no alcanzó a estas novedades y quedaban "Pendiente".
        try {
            $res['novedades_conciliadas'] = $this->conciliarNovedadesMigradas($pg, $idEmpresa, 'rol', 'roles_pago')
                + $this->conciliarNovedadesMigradas($pg, $idEmpresa, 'quincena', 'quincenas');
        } catch (Throwable $ex) {
            if (empty($res['error_muestra'])) { $res['error_muestra'] = 'conciliación: ' . substr($ex->getMessage(), 0, 150); }
        }

        return $res;
    }

    /**
     * Roles de pago MENSUALES del viejo (rolespago + detalle_rolespago, agregados por empleado/mes) →
     * rol_cabecera (MENSUAL) + rol_detalle + rol_detalle_rubro (resumen). El viejo no guarda el detalle
     * línea por línea, así que se arma un resumen que cuadra con los totales (a_recibir verificado).
     * Al final concilia por período las novedades aplica_en='rol' (Pieza B). Requiere Empleados migrado.
     */
    private function migrarRolesPago(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        return $this->migrarRolGenerico($idEmpresa, $ruc, $idUsuario, 'roles_pago');
    }

    /** Quincenas del viejo (quincenas + detalle_quincena) → rol_cabecera (QUINCENA). Ver migrarRolesPago. */
    private function migrarQuincenas(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        return $this->migrarRolGenerico($idEmpresa, $ruc, $idUsuario, 'quincenas');
    }

    /**
     * Núcleo común de la migración de roles/quincenas. $modo = 'roles_pago' (MENSUAL, tabla rolespago) o
     * 'quincenas' (QUINCENA, tabla quincenas). Mapea el agregado viejo al rol granular nuevo (resumen).
     */
    private function migrarRolGenerico(int $idEmpresa, string $ruc, int $idUsuario, string $modo): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $esQuincena = ($modo === 'quincenas');
        $tipoRol   = $esQuincena ? 'QUINCENA' : 'MENSUAL';
        $numPeriodo = $esQuincena ? 1 : 0;
        $aplicaEn  = $esQuincena ? 'quincena' : 'rol';
        $tablaCab  = $esQuincena ? 'quincenas' : 'rolespago';
        $tablaDet  = $esQuincena ? 'detalle_quincena' : 'detalle_rolespago';
        $fkDet     = $esQuincena ? 'id_quincena' : 'id_rol';

        $res = ['entidad' => $modo, 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'empleado(s) no migrado(s) o período inválido', 'errores' => 0];

        // Empresas viejas que comparten el RUC base (todos los establecimientos).
        $empIds = [];
        $qe = $mysql->prepare("SELECT id FROM empresas WHERE LEFT(ruc, 10) = :b");
        $qe->execute([':b' => $base]);
        foreach ($qe->fetchAll(PDO::FETCH_COLUMN) as $eid) { $empIds[] = (int) $eid; }
        if (empty($empIds)) { return $res; }
        $inList = implode(',', array_map('intval', $empIds));

        $mapEmp = $this->mapaDe($pg, $idEmpresa, 'empleados');
        $done   = $this->idsMigrados($pg, $idEmpresa, $modo);
        $insMap = $this->stmtMap($pg, $modo);

        $oldEmps = $mysql->query("SELECT DISTINCT d.id_empleado FROM $tablaDet d JOIN $tablaCab c ON c.id = d.$fkDet WHERE c.id_empresa IN ($inList)")->fetchAll(PDO::FETCH_COLUMN);
        $mapEmp = $this->completarMapaEmpleados($pg, $mysql, $idEmpresa, $mapEmp, $oldEmps);
        // Roles que esta herramienta INSERTÓ (no los vinculados a un rol nativo): old → rol_cabecera.
        $insertados = [];
        $qi = $pg->prepare("SELECT id_origen, id_destino FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = ? AND vinculado = false");
        $qi->execute([$idEmpresa, $modo]);
        foreach ($qi->fetchAll(PDO::FETCH_ASSOC) as $r) { $insertados[(string) $r['id_origen']] = (int) $r['id_destino']; }

        // Ambiente de la empresa: SIN esto el rol migrado queda en el ambiente por defecto ('1') y el
        // listado de Roles de Pago (que filtra por tipo_ambiente) NO lo muestra cuando la empresa está en
        // producción ('2'). Mismo gotcha que pedidos/kardex/facturas migrados.
        $amb = $this->ambienteEmpresa($pg, $idEmpresa);
        $insCab = $pg->prepare("INSERT INTO rol_cabecera (id_empresa, tipo_rol, periodo_anio, periodo_mes, numero_periodo, descripcion, estado, total_ingresos, total_egresos, total_neto, total_aporte_patronal, tipo_ambiente, created_by)
                                VALUES (:e, :tr, :pa, :pm, :np, :desc, :est, :ti, :teg, :tn, :tap, :amb, :cb) RETURNING id");
        $insDet = $pg->prepare("INSERT INTO rol_detalle (id_rol, id_empresa, id_empleado, dias_trabajados, sueldo_base, total_ingresos, total_egresos, aporte_iess, aporte_patronal, neto)
                                VALUES (:r, :e, :emp, :dias, :sb, :ti, :teg, :ai, :ap, :neto) RETURNING id");
        $insRub = $pg->prepare("INSERT INTO rol_detalle_rubro (id_detalle, id_empresa, tipo, concepto, codigo, origen, valor, aporta_iess, id_novedad)
                                VALUES (:d, :e, :tipo, :con, :cod, :ori, :val, :ai, :idn)");
        // Mismo ambiente que el índice único uk_rol_cabecera_periodo: un rol de PRUEBAS del mismo período no
        // debe absorber al migrado (quedaría vinculado a un rol que el listado de producción no muestra).
        $buscar = $pg->prepare("SELECT id FROM rol_cabecera WHERE id_empresa = :e AND tipo_ambiente = :amb AND tipo_rol = :tr AND periodo_anio = :pa AND periodo_mes = :pm AND numero_periodo = :np AND eliminado = false ORDER BY id LIMIT 1");
        $updTot = $pg->prepare("UPDATE rol_cabecera SET total_ingresos = :ti, total_egresos = :teg, total_neto = :tn, total_aporte_patronal = :tap, updated_at = now(), updated_by = :cb WHERE id = :id");

        foreach ($mysql->query("SELECT id, mes_ano, status FROM $tablaCab WHERE id_empresa IN ($inList) ORDER BY id") as $rc) {
            $res['total']++;
            $old = (int) $rc['id'];
            $yaMigrado = isset($done[(string) $old]);
            if ($yaMigrado && !isset($insertados[(string) $old])) { $res['ya_migrados']++; continue; } // vinculado a un rol nativo: no se toca
            if (!preg_match('/^(\d{1,2})-(\d{4})$/', trim((string) $rc['mes_ano']), $mm)) { $res[$yaMigrado ? 'ya_migrados' : 'omitidos']++; continue; }
            $mes = (int) $mm[1]; $anio = (int) $mm[2];
            if ($mes < 1 || $mes > 12 || $anio < 1900) { $res['omitidos']++; continue; }
            $estado = ((int) $rc['status'] === 0) ? 'anulado' : 'pagado';

            // Construir las líneas (empleados) del rol; omitir las de empleados no migrados.
            $lineas = [];
            $stD = $mysql->prepare("SELECT * FROM $tablaDet WHERE $fkDet = :id");
            $stD->execute([':id' => $old]);
            foreach ($stD->fetchAll(PDO::FETCH_ASSOC) as $d) {
                $idEmp = (int) ($mapEmp[(string) (int) $d['id_empleado']] ?? 0);
                if ($idEmp <= 0) { continue; }
                $lineas[] = $esQuincena ? $this->lineaRolQuincena($d, $idEmp) : $this->lineaRolMensual($d, $idEmp);
            }
            // Ya migrado (insertado por esta herramienta): si en el sistema nuevo se recalculó y perdió
            // líneas o cambió valores, se restaura desde el viejo.
            if ($yaMigrado) {
                $res['ya_migrados']++;
                if (!empty($lineas)) {
                    try {
                        if ($this->reconstruirRolMigrado($pg, (int) $insertados[(string) $old], $idEmpresa, $lineas, $estado, $idUsuario)) {
                            $res['reconstruidos'] = ($res['reconstruidos'] ?? 0) + 1;
                        }
                    } catch (Throwable $ex) {
                        if ($pg->inTransaction()) { $pg->rollBack(); }
                        $res['errores']++;
                        if (empty($res['error_muestra'])) { $res['error_muestra'] = 'reconstruir: ' . substr($ex->getMessage(), 0, 160); }
                    }
                }
                continue;
            }
            if (empty($lineas)) { $res['omitidos']++; continue; }

            // Si ya existe un rol de ese período (nativo o previo), se vincula (no duplica por el índice único).
            $buscar->execute([':e' => $idEmpresa, ':amb' => $amb, ':tr' => $tipoRol, ':pa' => $anio, ':pm' => $mes, ':np' => $numPeriodo]);
            $yaId = $buscar->fetchColumn();
            if ($yaId) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, (int) $yaId, "$tipoRol $mes/$anio", $idUsuario); continue; }

            try {
                $pg->beginTransaction();
                $descripcion = ($esQuincena ? 'Quincena ' : 'Rol ') . $mes . '/' . $anio . ' (migrado)';
                $insCab->execute([':e' => $idEmpresa, ':tr' => $tipoRol, ':pa' => $anio, ':pm' => $mes, ':np' => $numPeriodo,
                    ':desc' => $descripcion, ':est' => $estado, ':ti' => 0, ':teg' => 0, ':tn' => 0, ':tap' => 0, ':amb' => $amb, ':cb' => $idUsuario]);
                $idRol = (int) $insCab->fetchColumn();
                $tot = ['ti' => 0.0, 'teg' => 0.0, 'tn' => 0.0, 'tap' => 0.0];
                foreach ($lineas as $ln) {
                    $insDet->execute([':r' => $idRol, ':e' => $idEmpresa, ':emp' => $ln['id_empleado'], ':dias' => $ln['dias'],
                        ':sb' => $ln['sueldo_base'], ':ti' => $ln['ingresos'], ':teg' => $ln['egresos'], ':ai' => $ln['aporte_iess'], ':ap' => $ln['aporte_patronal'], ':neto' => $ln['neto']]);
                    $idDet = (int) $insDet->fetchColumn();
                    foreach ($ln['rubros'] as $rb) {
                        $insRub->execute([':d' => $idDet, ':e' => $idEmpresa, ':tipo' => $rb[0], ':con' => $rb[1], ':cod' => $rb[2], ':ori' => $rb[3], ':val' => $rb[4], ':ai' => $rb[5] ? 't' : 'f', ':idn' => null]);
                    }
                    $tot['ti'] += $ln['ingresos']; $tot['teg'] += $ln['egresos']; $tot['tn'] += $ln['neto']; $tot['tap'] += $ln['aporte_patronal'];
                }
                $updTot->execute([':ti' => round($tot['ti'], 2), ':teg' => round($tot['teg'], 2), ':tn' => round($tot['tn'], 2), ':tap' => round($tot['tap'], 2), ':cb' => $idUsuario, ':id' => $idRol]);
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idRol, ':cn' => "$tipoRol $mes/$anio", ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }

        // Conciliación por período de las novedades contra los roles migrados (ver conciliarNovedadesMigradas).
        try {
            $res['novedades_conciliadas'] = $this->conciliarNovedadesMigradas($pg, $idEmpresa, $aplicaEn, $modo);
        } catch (Throwable $ex) {
            if (empty($res['error_muestra'])) { $res['error_muestra'] = 'conciliación: ' . substr($ex->getMessage(), 0, 150); }
        }

        // Enlaza los pagos de nómina ya migrados (egresos ROL) con las líneas de este rol → "pagado" por empleado.
        $res['pagos_rol_enlazados'] = $this->cruzarEgresosConRoles($idEmpresa);

        // Reconcile en LOTE de los roles MENSUALES ya migrados con el Sueldo sin la marca "aporta
        // IESS" (antes lineaRolMensual lo guardaba en false). Solo los insertados por la migración
        // (vinculado = false): los vinculados son roles nativos. Mismo criterio que
        // database/20260918_roles_migrados_sueldo_aporta_iess.sql. No toca rol_cabecera.updated_at
        // a propósito (el sincronizador de asientos volvería a contabilizar el rol).
        if (!$esQuincena) {
            try {
                $updIess = $pg->prepare("UPDATE rol_detalle_rubro rr SET aporta_iess = true
                    FROM rol_detalle rd JOIN rol_cabecera rc ON rc.id = rd.id_rol AND rc.id_empresa = rd.id_empresa
                    WHERE rr.id_detalle = rd.id AND rr.id_empresa = rd.id_empresa
                      AND rc.id_empresa = :e AND rc.tipo_rol = 'MENSUAL' AND rc.eliminado = false
                      AND rr.tipo = 'ingreso' AND rr.origen = 'sueldo' AND rr.aporta_iess = false
                      AND EXISTS (SELECT 1 FROM migracion_mysql_map m WHERE m.id_empresa = rc.id_empresa AND m.entidad = :ent
                                  AND m.id_destino = rc.id AND m.vinculado = false)");
                $updIess->execute([':e' => $idEmpresa, ':ent' => $modo]);
                $res['sueldo_iess_corregido'] = $updIess->rowCount();
            } catch (Throwable $ex) {
                if (empty($res['error_muestra'])) { $res['error_muestra'] = 'marca IESS del sueldo: ' . substr($ex->getMessage(), 0, 150); }
            }
        }

        return $res;
    }

    /**
     * Restaura desde el sistema anterior un rol/quincena que esta herramienta insertó y que luego se
     * recalculó en el sistema nuevo (abrirlo lo regeneraba: borraba las líneas de los empleados
     * inactivos y cambiaba los valores de los demás). Por empleado: actualiza EN EL SITIO la línea
     * existente (mismo id, así no se rompe el enlace con su pago), inserta la que falta y borra la que
     * el viejo no tiene SOLO si no tiene pago. Un rol 'generado' (o 'contabilizado' sin asiento vivo)
     * vuelve a su estado migrado; 'pagado', 'anulado' y 'contabilizado' con asiento vivo se respetan. Si ya coincide con el viejo no toca nada (false).
     */
    private function reconstruirRolMigrado(PDO $pg, int $idRol, int $idEmpresa, array $lineas, string $estadoViejo, int $idUsuario): bool
    {
        $stCab = $pg->prepare("SELECT id, estado, total_ingresos, total_egresos, total_neto, total_aporte_patronal FROM rol_cabecera WHERE id = ? AND id_empresa = ? AND eliminado = false");
        $stCab->execute([$idRol, $idEmpresa]);
        $cab = $stCab->fetch(PDO::FETCH_ASSOC);
        if (!$cab) { return false; }

        $stDet = $pg->prepare("SELECT id_empleado, id, total_ingresos, total_egresos, neto FROM rol_detalle WHERE id_rol = ?");
        $stDet->execute([$idRol]);
        $actual = [];
        foreach ($stDet->fetchAll(PDO::FETCH_ASSOC) as $r) { $actual[(int) $r['id_empleado']] = $r; }

        $porEmp = [];
        foreach ($lineas as $ln) { $porEmp[(int) $ln['id_empleado']] = $ln; }
        $nuevoEstado = (string) $cab['estado'];
        if ($nuevoEstado === 'generado') {
            $nuevoEstado = $estadoViejo;
        } elseif ($nuevoEstado === 'contabilizado') {
            // 'contabilizado' sin ningún asiento de nómina vivo (todos anulados) no refleja nada real.
            $stAs = $pg->prepare("SELECT 1 FROM asientos_contables_cabecera WHERE id_empresa = ? AND modulo_origen = 'nomina'
                                    AND id_referencia_origen = ? AND eliminado = false AND estado != 'anulado' LIMIT 1");
            $stAs->execute([$idEmpresa, $idRol]);
            if ($stAs->fetchColumn() === false) { $nuevoEstado = $estadoViejo; }
        }

        // ¿Ya coincide con el viejo? (mismos empleados y mismos totales por línea, y estado sin tocar)
        $igual = ($nuevoEstado === $cab['estado']) && count($actual) === count($porEmp);
        if ($igual) {
            foreach ($porEmp as $idEmp => $ln) {
                $a = $actual[$idEmp] ?? null;
                if ($a === null || abs((float) $a['neto'] - $ln['neto']) > 0.004
                    || abs((float) $a['total_ingresos'] - $ln['ingresos']) > 0.004 || abs((float) $a['total_egresos'] - $ln['egresos']) > 0.004) {
                    $igual = false; break;
                }
            }
        }
        if ($igual) { return false; }

        $pagados = [];
        $stPag = $pg->prepare("SELECT DISTINCT d.id_empleado FROM rol_detalle d
                                 JOIN egresos_detalle ed ON ed.id_referencia_documento = d.id AND ed.tipo_documento = 'ROL'
                                 JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                                WHERE d.id_rol = ? AND ec.estado != 'anulado' AND ec.eliminado = false AND ed.eliminado = false");
        $stPag->execute([$idRol]);
        foreach ($stPag->fetchAll(PDO::FETCH_COLUMN) as $e) { $pagados[(int) $e] = true; }

        $updDet = $pg->prepare("UPDATE rol_detalle SET dias_trabajados = :dias, sueldo_base = :sb, total_ingresos = :ti, total_egresos = :teg,
                                       aporte_iess = :ai, aporte_patronal = :ap, neto = :neto WHERE id = :id");
        $insDet = $pg->prepare("INSERT INTO rol_detalle (id_rol, id_empresa, id_empleado, dias_trabajados, sueldo_base, total_ingresos, total_egresos, aporte_iess, aporte_patronal, neto)
                                VALUES (:r, :e, :emp, :dias, :sb, :ti, :teg, :ai, :ap, :neto) RETURNING id");
        $delRub = $pg->prepare("DELETE FROM rol_detalle_rubro WHERE id_detalle = ?");
        $insRub = $pg->prepare("INSERT INTO rol_detalle_rubro (id_detalle, id_empresa, tipo, concepto, codigo, origen, valor, aporta_iess, id_novedad)
                                VALUES (:d, :e, :tipo, :con, :cod, :ori, :val, :ai, NULL)");
        $delDet = $pg->prepare("DELETE FROM rol_detalle WHERE id = ?");

        $pg->beginTransaction();
        foreach ($porEmp as $idEmp => $ln) {
            $vals = [':dias' => $ln['dias'], ':sb' => $ln['sueldo_base'], ':ti' => $ln['ingresos'], ':teg' => $ln['egresos'],
                     ':ai' => $ln['aporte_iess'], ':ap' => $ln['aporte_patronal'], ':neto' => $ln['neto']];
            if (isset($actual[$idEmp])) {
                $idDet = (int) $actual[$idEmp]['id'];
                $updDet->execute($vals + [':id' => $idDet]);
                $delRub->execute([$idDet]);
            } else {
                $insDet->execute($vals + [':r' => $idRol, ':e' => $idEmpresa, ':emp' => $idEmp]);
                $idDet = (int) $insDet->fetchColumn();
            }
            foreach ($ln['rubros'] as $rb) {
                $insRub->execute([':d' => $idDet, ':e' => $idEmpresa, ':tipo' => $rb[0], ':con' => $rb[1], ':cod' => $rb[2], ':ori' => $rb[3], ':val' => $rb[4], ':ai' => $rb[5] ? 't' : 'f']);
            }
        }
        foreach ($actual as $idEmp => $a) {
            if (!isset($porEmp[$idEmp]) && !isset($pagados[$idEmp])) { $delDet->execute([(int) $a['id']]); }
        }
        $pg->prepare("UPDATE rol_cabecera rc SET estado = :est,
                             total_ingresos = t.ti, total_egresos = t.teg, total_neto = t.tn, total_aporte_patronal = t.tap,
                             updated_at = now(), updated_by = :u
                        FROM (SELECT COALESCE(SUM(total_ingresos), 0) ti, COALESCE(SUM(total_egresos), 0) teg,
                                     COALESCE(SUM(neto), 0) tn, COALESCE(SUM(aporte_patronal), 0) tap
                                FROM rol_detalle WHERE id_rol = :r) t
                       WHERE rc.id = :r")->execute([':est' => $nuevoEstado, ':u' => $idUsuario, ':r' => $idRol]);
        $stCab->execute([$idRol, $idEmpresa]);
        $despues = $stCab->fetch(PDO::FETCH_ASSOC) ?: null;
        (new \App\Services\LogSistemaService())->registrar($idUsuario, $idEmpresa, 'RESTAURAR_MIGRADO', 'rol_cabecera', $idRol, $cab, $despues);
        $pg->commit();
        return true;
    }

    /**
     * Completa el mapa de empleados viejo→nuevo para los $oldIds que NO están en migracion_mysql_map
     * (empleado creado a mano o importado en el sistema nuevo, o Empleados no migrado con la herramienta):
     * los ubica por identificación (documento del viejo), sin importar si están activos o inactivos.
     * Sin esto, las líneas de rol de esos empleados se descartaban y el rol entero quedaba "omitido".
     */
    private function completarMapaEmpleados(PDO $pg, PDO $mysql, int $idEmpresa, array $mapEmp, array $oldIds): array
    {
        $faltan = [];
        foreach ($oldIds as $o) {
            $o = (int) $o;
            if ($o > 0 && !isset($mapEmp[(string) $o])) { $faltan[$o] = true; }
        }
        if (!$faltan) { return $mapEmp; }
        $in = implode(',', array_keys($faltan));
        $buscar = $pg->prepare("SELECT id FROM empleados WHERE id_empresa = :e AND identificacion = :ident ORDER BY eliminado, id LIMIT 1");
        foreach ($mysql->query("SELECT id, documento FROM empleados WHERE id IN ($in)") as $e) {
            $ident = trim((string) $e['documento']);
            if ($ident === '') { continue; }
            $buscar->execute([':e' => $idEmpresa, ':ident' => $ident]);
            $id = (int) ($buscar->fetchColumn() ?: 0);
            if ($id > 0) { $mapEmp[(string) (int) $e['id']] = $id; }
        }
        return $mapEmp;
    }

    /**
     * Conciliación por período: toda novedad con ese aplica_en cuyo (empleado, mes, año) tenga un rol
     * migrado de ese tipo pasa a conciliada_migrada=true → se ve "Pagada" (el viejo consideraba pagada =
     * estar en el rol de ese período). Set-based e idempotente. Se llama al migrar roles/quincenas Y al
     * migrar novedades: si las novedades se migran DESPUÉS que los roles, sin esto quedaban "Pendiente".
     */
    private function conciliarNovedadesMigradas(PDO $pg, int $idEmpresa, string $aplicaEn, string $entidadRol): int
    {
        $conc = $pg->prepare("UPDATE novedades nv SET conciliada_migrada = true, updated_at = now()
            WHERE nv.id_empresa = :e AND nv.eliminado = false AND nv.aplica_en = :ap AND nv.conciliada_migrada = false
              AND EXISTS (SELECT 1 FROM rol_detalle rd JOIN rol_cabecera rc ON rc.id = rd.id_rol
                          JOIN migracion_mysql_map m ON m.id_destino = rc.id AND m.entidad = :ent AND m.id_empresa = rc.id_empresa
                          WHERE rc.id_empresa = nv.id_empresa AND rc.eliminado = false
                            AND rd.id_empleado = nv.id_empleado
                            AND rc.periodo_anio = nv.periodo_anio AND rc.periodo_mes = nv.periodo_mes)");
        $conc->execute([':e' => $idEmpresa, ':ap' => $aplicaEn, ':ent' => $entidadRol]);
        return $conc->rowCount();
    }

    /** Arma una línea de rol_detalle (+ rubros resumen) desde una fila de detalle_rolespago (MENSUAL). */
    private function lineaRolMensual(array $d, int $idEmp): array
    {
        $sueldo = (float) ($d['sueldo'] ?? 0);
        $ig = (float) ($d['ingresos_gravados'] ?? 0);
        $ie = (float) ($d['ingresos_excentos'] ?? 0);
        $fr = (float) ($d['fondo_reserva'] ?? 0);
        $d3 = (float) ($d['tercero'] ?? 0);
        $d4 = (float) ($d['cuarto'] ?? 0);
        $ap = (float) ($d['aporte_personal'] ?? 0);
        $app = (float) ($d['aporte_patronal'] ?? 0);
        $pr = (float) ($d['prestamos'] ?? 0);
        $de = (float) ($d['descuentos'] ?? 0);
        $qn = (float) ($d['quincena'] ?? 0);
        $totEgr = (float) ($d['total_egresos'] ?? 0);
        $neto   = (float) ($d['a_recibir'] ?? 0);
        $ingresos = round($sueldo + $ig + $ie + $fr + $d3 + $d4, 2);
        // El Sueldo del rol mensual aporta IESS siempre, igual que en RolCalculoService: de esa
        // marca salen la base «Solo IESS» del décimo tercero y la de las provisiones. Si el
        // empleado aportó o no ese mes ya queda en aporte_iess de la línea, no en esta marca.
        $rubros = [['ingreso', 'Sueldo', null, 'sueldo', round($sueldo, 2), true]];
        if ($fr > 0) { $rubros[] = ['ingreso', 'Fondo de reserva', null, 'fondos', round($fr, 2), false]; }
        if ($d3 > 0) { $rubros[] = ['ingreso', 'Décimo tercero', null, 'decimo', round($d3, 2), false]; }
        if ($d4 > 0) { $rubros[] = ['ingreso', 'Décimo cuarto', null, 'decimo', round($d4, 2), false]; }
        if ($ig > 0) { $rubros[] = ['ingreso', 'Ingresos gravados', null, 'rubro_fijo', round($ig, 2), true]; }
        if ($ie > 0) { $rubros[] = ['ingreso', 'Ingresos exentos', null, 'rubro_fijo', round($ie, 2), false]; }
        if ($ap > 0) { $rubros[] = ['egreso', 'Aporte IESS personal', null, 'iess', round($ap, 2), false]; }
        if ($pr > 0) { $rubros[] = ['egreso', 'Préstamos', null, 'novedad', round($pr, 2), false]; }
        if ($de > 0) { $rubros[] = ['egreso', 'Descuentos', null, 'novedad', round($de, 2), false]; }
        if ($qn > 0) { $rubros[] = ['egreso', 'Quincena (adelanto)', null, 'neteo', round($qn, 2), false]; }
        return [
            'id_empleado' => $idEmp, 'dias' => (float) ($d['dias_laborados'] ?? 30), 'sueldo_base' => round($sueldo, 2),
            'ingresos' => $ingresos, 'egresos' => round($totEgr, 2), 'aporte_iess' => round($ap, 2),
            'aporte_patronal' => round($app, 2), 'neto' => round($neto, 2), 'rubros' => $rubros,
        ];
    }

    /** Arma una línea de rol_detalle (+ rubros resumen) desde una fila de detalle_quincena. */
    private function lineaRolQuincena(array $d, int $idEmp): array
    {
        $quincena = (float) ($d['quincena'] ?? 0);
        $adic = (float) ($d['adicional'] ?? 0);
        $desc = (float) ($d['descuento'] ?? 0);
        $neto = (float) ($d['arecibir'] ?? 0);
        $rubros = [['ingreso', 'Quincena', null, 'sueldo', round($quincena, 2), false]];
        if ($adic > 0) { $rubros[] = ['ingreso', 'Adicional', null, 'rubro_fijo', round($adic, 2), false]; }
        if ($desc > 0) { $rubros[] = ['egreso', 'Descuento', null, 'novedad', round($desc, 2), false]; }
        return [
            'id_empleado' => $idEmp, 'dias' => 15.0, 'sueldo_base' => round($quincena, 2),
            'ingresos' => round($quincena + $adic, 2), 'egresos' => round($desc, 2), 'aporte_iess' => 0.0,
            'aporte_patronal' => 0.0, 'neto' => round($neto, 2), 'rubros' => $rubros,
        ];
    }

    /**
     * Mapa de bancos viejo↔nuevo (cache por proceso). Devuelve [oldCod, newByCod, newNameById]:
     * oldCod = id_bancos viejo → codigo_banco; newByCod = codigo_banco → id nuevo; newNameById = id nuevo → nombre.
     * El catálogo bancos_ecuador viejo y nuevo comparten codigo_banco (código SRI estable).
     */
    private ?array $bancoMapsCache = null;
    private function bancoMaps(PDO $mysql, PDO $pg): array
    {
        if ($this->bancoMapsCache !== null) { return $this->bancoMapsCache; }
        $oldCod = [];
        foreach ($mysql->query("SELECT id_bancos, codigo_banco FROM bancos_ecuador") as $b) { $oldCod[(int) $b['id_bancos']] = (string) $b['codigo_banco']; }
        $newByCod = []; $newNameById = [];
        foreach ($pg->query("SELECT id, codigo_banco, nombre_banco FROM bancos_ecuador") as $b) {
            $newByCod[(string) $b['codigo_banco']] = (int) $b['id'];
            $newNameById[(int) $b['id']] = (string) $b['nombre_banco'];
        }
        return $this->bancoMapsCache = [$oldCod, $newByCod, $newNameById];
    }

    /**
     * id_tipo_cuenta viejo → tipo_cuenta del sistema nuevo (mayúsculas, como el módulo Formas de pago).
     * Solo se distinguen 1=AHORROS y 2=CORRIENTE; cualquier otro (3, y 4=tarjeta) va a AHORROS por defecto.
     */
    private static function tipoCuentaBanco(int $idTipo): string
    {
        return ['1' => 'AHORROS', '2' => 'CORRIENTE'][(string) $idTipo] ?? 'AHORROS';
    }

    /**
     * get-or-create de una FORMA DE PAGO bancaria (empresa_formas_pago tipo='BANCO', aplica_en='AMBAS')
     * a partir de una fila de cuentas_bancarias viejas. Dedup por numero_cuenta dentro de la empresa.
     * Inserta también el mapa (entidad 'cuentas_bancarias', old id_cuenta → forma nueva). Idempotente.
     * Devuelve ['id'=>int, 'nuevo'=>bool].
     */
    private function getOrCreateFormaBanco(int $idEmpresa, int $idUsuario, array $cta, PDO $mysql, PDO $pg, \PDOStatement $insMap): array
    {
        [$oldCod, $newByCod, $newNameById] = $this->bancoMaps($mysql, $pg);
        $oldCuenta = (int) $cta['id_cuenta'];
        $num = trim((string) $cta['numero_cuenta']);
        if ($num === '') { $num = 'CTA-' . $oldCuenta; }
        $oldB   = (int) $cta['id_banco'];
        $banco  = ($oldB > 0 && isset($oldCod[$oldB], $newByCod[$oldCod[$oldB]])) ? $newByCod[$oldCod[$oldB]] : null;
        $tcta   = self::tipoCuentaBanco((int) $cta['id_tipo_cuenta']);
        $nomBco = $banco !== null ? ($newNameById[$banco] ?? 'BANCO') : 'BANCO';
        $nombre = mb_substr($nomBco . ' - ' . $num, 0, 100);

        // Dedup por número de cuenta (prefiere la viva con id más bajo).
        $buscar = $pg->prepare("SELECT id FROM empresa_formas_pago WHERE id_empresa = :e AND tipo = 'BANCO' AND numero_cuenta = :n ORDER BY eliminado, id LIMIT 1");
        $buscar->execute([':e' => $idEmpresa, ':n' => $num]);
        $ex = $buscar->fetchColumn();
        if ($ex !== false) {
            $idForma = (int) $ex; $nuevo = false;
        } else {
            // aplica_en='AMBAS' (ingresos y egresos). id_banco puede ser null si el banco viejo no mapeó.
            $ins = $pg->prepare("INSERT INTO empresa_formas_pago (id_empresa, nombre, activo, tipo, aplica_en, id_banco, tipo_cuenta, numero_cuenta, created_by)
                                 VALUES (:e, :nom, true, 'BANCO', 'AMBAS', :banco, :tcta, :num, :cb) RETURNING id");
            $ins->execute([':e' => $idEmpresa, ':nom' => $nombre, ':banco' => $banco, ':tcta' => $tcta, ':num' => $num, ':cb' => $idUsuario]);
            $idForma = (int) $ins->fetchColumn(); $nuevo = true;
        }
        $insMap->execute([':e' => $idEmpresa, ':o' => $oldCuenta, ':d' => $idForma, ':cn' => substr($num, 0, 120), ':vin' => $nuevo ? 'f' : 't', ':cb' => $idUsuario]);
        return ['id' => $idForma, 'nuevo' => $nuevo];
    }

    /**
     * Resuelve la forma de cobro/pago de una línea de formas_pagos_ing_egr:
     *  - id_cuenta>0  → forma BANCARIA (cuenta migrada; get-or-create de respaldo si no está en el mapa).
     *  - id_cuenta=0  → opción por codigo_forma_pago (efectivo/caja…): mapa de formas_pago, luego el
     *    cache por nombre y, en último caso, la forma por defecto (Efectivo).
     * No cachea los resultados creados al vuelo (viven dentro de la transacción del ingreso/egreso; un
     * rollback los eliminaría). Los pre-migrados sí vienen en los mapas.
     */
    private function resolverFormaCobroPago(int $oldCuenta, string $cfp, int $idEmpresa, int $idUsuario, array $mapCuenta, array $mapFormaP, array $formaCache, int $formaDef, \PDOStatement $ctaStmt, \PDOStatement $insMapCta, PDO $mysql, PDO $pg): int
    {
        if ($oldCuenta > 0) {
            if (isset($mapCuenta[(string) $oldCuenta])) { return (int) $mapCuenta[(string) $oldCuenta]; }
            $ctaStmt->execute([':id' => $oldCuenta]);
            $cta = $ctaStmt->fetch(PDO::FETCH_ASSOC);
            if ($cta) { return $this->getOrCreateFormaBanco($idEmpresa, $idUsuario, $cta, $mysql, $pg, $insMapCta)['id']; }
            return $formaDef;
        }
        return $mapFormaP[$cfp] ?? $formaCache[$cfp] ?? $formaDef;
    }

    /**
     * Migra las cuentas bancarias del contribuyente a formas de cobro/pago (tipo BANCO, aplica AMBAS).
     * DEBE correrse ANTES de ingresos/egresos: sus pagos con id_cuenta>0 enlazan a estas formas.
     */
    private function migrarCuentasBancarias(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $res = ['entidad' => 'cuentas_bancarias', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];

        $done   = $this->idsMigrados($pg, $idEmpresa, 'cuentas_bancarias');
        $insMap = $this->stmtMap($pg, 'cuentas_bancarias');

        $stmt = $mysql->query("SELECT id_cuenta, id_banco, id_tipo_cuenta, numero_cuenta FROM cuentas_bancarias WHERE ruc_empresa LIKE " . $mysql->quote($base . '%'));
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $r['id_cuenta'];
            if (isset($done[(string) $old])) { $res['ya_migrados']++; continue; }
            try {
                $pg->beginTransaction();
                $out = $this->getOrCreateFormaBanco($idEmpresa, $idUsuario, $r, $mysql, $pg, $insMap);
                if ($out['nuevo']) { $res['migrados']++; }
                else { $res['vinculados']++; if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = trim((string) $r['numero_cuenta']); } }
                $pg->commit(); $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /**
     * Migra las formas de cobro/pago (catálogo viejo opciones_cobros_pagos: efectivo, caja chica…) a
     * empresa_formas_pago (tipo EFECTIVO, aplica AMBAS) y registra el mapa (old opciones.id → forma nueva).
     * DEBE correrse ANTES de ingresos/egresos: sus pagos con id_cuenta=0 enlazan a estas formas por
     * codigo_forma_pago (= opciones.id). Dedup por nombre (reusa getOrCreateFormaPago).
     */
    private function migrarFormasPago(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $res = ['entidad' => 'formas_pago', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'opción sin descripción', 'errores' => 0];

        $done   = $this->idsMigrados($pg, $idEmpresa, 'formas_pago');
        $insMap = $this->stmtMap($pg, 'formas_pago');
        $chk    = $pg->prepare("SELECT id FROM empresa_formas_pago WHERE id_empresa = :e AND nombre = :n AND eliminado = false LIMIT 1");

        $stmt = $mysql->query("SELECT id, descripcion FROM opciones_cobros_pagos WHERE ruc_empresa LIKE " . $mysql->quote($base . '%'));
        while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $r['id'];
            if (isset($done[(string) $old])) { $res['ya_migrados']++; continue; }
            $nombre = trim((string) $r['descripcion']);
            if ($nombre === '') { $res['omitidos']++; continue; }
            try {
                $pg->beginTransaction();
                $chk->execute([':e' => $idEmpresa, ':n' => $nombre]);
                $ya = $chk->fetchColumn();                       // ¿ya existía una forma con ese nombre?
                $idForma = $this->getOrCreateFormaPago($idEmpresa, $idUsuario, $nombre, $pg);
                if ($ya !== false) { $res['vinculados']++; if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = $nombre; } }
                else { $res['migrados']++; }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idForma, ':cn' => substr($nombre, 0, 120), ':vin' => $ya !== false ? 't' : 'f', ':cb' => $idUsuario]);
                $pg->commit(); $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /** % de IVA por código SRI (para derivar impuestos del detalle). */
    private const IVA_PCT = ['0' => 0, '2' => 12, '3' => 14, '4' => 15, '5' => 5, '6' => 0, '7' => 0, '8' => 8, '10' => 13];

    /** get-or-create de un responsable de traslado desde el catálogo viejo (responsable_traslado). */
    private function getOrCreateResponsableTraslado(int $idEmpresa, int $idUsuario, int $oldRespId, PDO $mysql, PDO $pg, array &$cache): ?int
    {
        if ($oldRespId <= 0) { return null; }
        if (array_key_exists($oldRespId, $cache)) { return $cache[$oldRespId]; }
        $q = $mysql->prepare("SELECT nombre, correo FROM responsable_traslado WHERE id = :id LIMIT 1");
        $q->execute([':id' => $oldRespId]);
        $r = $q->fetch(PDO::FETCH_ASSOC);
        if (!$r) { return $cache[$oldRespId] = null; }
        $nombre = trim((string) $r['nombre']) !== '' ? trim((string) $r['nombre']) : ('Responsable ' . $oldRespId);
        $sel = $pg->prepare("SELECT id FROM responsables_traslado WHERE id_empresa = ? AND nombre = ? LIMIT 1");
        $sel->execute([$idEmpresa, $nombre]);
        $ex = $sel->fetchColumn();
        if ($ex !== false) { return $cache[$oldRespId] = (int) $ex; }
        $ins = $pg->prepare("INSERT INTO responsables_traslado (id_empresa, nombre, email, created_by) VALUES (?, ?, ?, ?) RETURNING id");
        $ins->execute([$idEmpresa, $nombre, self::nz($r['correo']), $idUsuario]);
        return $cache[$oldRespId] = (int) $ins->fetchColumn();
    }

    /**
     * Precarga el detalle de consignación SOLO de los códigos dados (los de las cabeceras ya
     * filtradas por rango de fechas), en lotes por `codigo_unico IN (...)` — que usa el índice
     * `codigo_unico`. Antes se traía TODO el historial del RUC con `ruc_empresa LIKE 'base%'`, y
     * `detalle_consignacion` tiene cientos de miles de filas (p. ej. 458k para un RUC de 8 años):
     * armar ese arreglo desde el MySQL remoto colgaba la migración aunque solo se pidiera 1 mes.
     * Devuelve [codigo_unico => filas[]].
     */
    private function precargarDetalleConsignacion(\PDO $mysql, string $base, string $columnas, array $codigos): array
    {
        $out = [];
        $codigos = array_values(array_unique(array_filter(array_map('strval', $codigos), 'strlen')));
        if (!$codigos) { return $out; }
        $qBase = $mysql->quote($base . '%');
        foreach (array_chunk($codigos, 800) as $chunk) {
            $in = implode(',', array_map([$mysql, 'quote'], $chunk));
            foreach ($mysql->query("SELECT $columnas FROM detalle_consignacion WHERE ruc_empresa LIKE $qBase AND codigo_unico IN ($in)") as $d) {
                $out[(string) $d['codigo_unico']][] = $d;
            }
        }
        return $out;
    }

    /** Migra las consignaciones de venta base (operacion=ENTRADA) → consignaciones_ventas + detalles. */
    private function migrarConsignaciones(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'consignaciones', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done        = $this->idsMigrados($pg, $idEmpresa, 'consignaciones');
        $mapCliente  = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $mapVend     = $this->mapaDe($pg, $idEmpresa, 'vendedores');
        $mapProd     = $this->mapaDe($pg, $idEmpresa, 'productos');
        $mapBod      = $this->mapaDe($pg, $idEmpresa, 'bodegas');
        $prodPorCod  = $this->productosPorCodigo($pg, $idEmpresa);
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $insMap      = $this->stmtMap($pg,'consignaciones');
        $respCache   = [];
        // Reconcile (re-migrar): mapa old→[id,vinculado] para actualizar los ya migrados (solo los que
        // INSERTÓ la migración; los nativos vinculados NO se tocan) sin tener que "Eliminar migrados".
        $mapDest = [];
        $qmd = $pg->prepare("SELECT id_origen, id_destino, vinculado FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'consignaciones'");
        $qmd->execute([$idEmpresa]);
        foreach ($qmd->fetchAll(PDO::FETCH_ASSOC) as $o) { $mapDest[(string) $o['id_origen']] = ['id' => (int) $o['id_destino'], 'vin' => (bool) $o['vinculado']]; }
        // Reconcile de estado: solo APLICA un estado definido (Entregada/Anulada); nunca degrada a Emitida
        // (una consignación ya facturada quedó 'Entregada' por el paso de facturación y no se debe pisar).
        $updEntrega = $pg->prepare("UPDATE consignaciones_ventas SET fecha_entrega = :fe, hora_entrega_desde = :hd, hora_entrega_hasta = :hh, estado = CASE WHEN :aplica_est = 'S' THEN :est_val ELSE estado END, updated_at = now(), updated_by = :u WHERE id = :id");
        // Reconcile de la caducidad por línea (re-migrar rellena fecha_caducidad sin "Eliminar migrados").
        // Match ROBUSTO: si el producto es único en la consignación, casa SOLO por (consignación, producto)
        // —independiente del lote, que a veces no coincide entre viejo y nuevo—; si el mismo producto aparece
        // varias veces (lotes distintos), se desempata por lote.
        $updDetCadProd = $pg->prepare("UPDATE consignaciones_ventas_detalles SET fecha_caducidad = :cad, updated_at = now() WHERE id_consignacion = :cons AND id_producto = :prod");
        $updDetCad     = $pg->prepare("UPDATE consignaciones_ventas_detalles SET fecha_caducidad = :cad, updated_at = now() WHERE id_consignacion = :cons AND id_producto = :prod AND COALESCE(lote,'') = COALESCE(:lote,'')");

        $insCab  = $pg->prepare(
            "INSERT INTO consignaciones_ventas (id_empresa, fecha_emision, serie, secuencial, id_cliente, id_vendedor, id_responsable_traslado, punto_partida, punto_llegada, fecha_entrega, hora_entrega_desde, hora_entrega_hasta, observaciones, estado, subtotal, impuesto, total, establecimiento, punto_emision, id_punto_emision, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?) RETURNING id"
        );
        $insDet = $pg->prepare(
            "INSERT INTO consignaciones_ventas_detalles (id_consignacion, id_empresa, id_producto, cantidad, precio_unitario, subtotal, total, id_bodega, lote, nup, fecha_caducidad)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        $sql = "SELECT id_consignacion, codigo_unico, fecha_consignacion, numero_consignacion, serie_sucursal, id_cli_pro, responsable, traslado_por, punto_partida, punto_llegada, observaciones, status, fecha_entrega, hora_entrega_desde, hora_entrega_hasta
                  FROM encabezado_consignacion WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . " AND operacion = 'ENTRADA'" . $this->clausulaFecha('fecha_consignacion', $desde, $hasta, $mysql) . " ORDER BY id_consignacion";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        // Cabeceras del rango PRIMERO; el detalle se precarga SOLO de esas cabeceras (por codigo_unico IN),
        // no todo el historial del RUC — evita traer cientos de miles de filas y colgar la migración.
        $cabs = $mysql->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $detByCod = $this->precargarDetalleConsignacion($mysql, $base, "codigo_unico, id_producto, codigo_producto, nombre_producto, cant_consignacion, precio, descuento, id_bodega, lote, nup, vencimiento", array_column($cabs, 'codigo_unico'));

        foreach ($cabs as $ec) {
            $res['total']++;
            $old = (int) $ec['id_consignacion'];
            if (isset($mapDest[(string) $old])) { // ya migrada: reconciliar fecha/hora de entrega + caducidad del detalle (solo insertadas)
                if (!$mapDest[(string) $old]['vin']) {
                    $dest = $mapDest[(string) $old]['id'];
                    $hd = self::nz($ec['hora_entrega_desde']); if ($hd === '00:00:00') { $hd = null; }
                    $hh = self::nz($ec['hora_entrega_hasta']); if ($hh === '00:00:00') { $hh = null; }
                    $estR = self::estadoConsignacion($ec['status'], $ec['fecha_entrega']);
                    $aplicaEst = in_array($estR, ['Entregada', 'Anulada'], true) ? 'S' : 'N';
                    try {
                        $updEntrega->execute([':fe' => self::fechaCorta($ec['fecha_entrega']), ':hd' => $hd, ':hh' => $hh, ':aplica_est' => $aplicaEst, ':est_val' => $estR, ':u' => $idUsuario, ':id' => $dest]);
                        // Caducidad: se agrupa el detalle viejo por producto resuelto. Producto único →
                        // match sin lote (robusto); repetido → por lote. (Sin crear productos.)
                        $porProd = [];
                        foreach ($detByCod[(string) $ec['codigo_unico']] ?? [] as $d) {
                            $idProdR = $mapProd[(string) (int) $d['id_producto']] ?? ($prodPorCod[(string) $d['codigo_producto']] ?? null);
                            if ($idProdR) { $porProd[$idProdR][] = $d; }
                        }
                        foreach ($porProd as $idProdR => $ls) {
                            if (count($ls) === 1) {
                                $updDetCadProd->execute([':cad' => self::caducidadODef($ls[0]['vencimiento'], $ec['fecha_consignacion']), ':cons' => $dest, ':prod' => $idProdR]);
                            } else {
                                foreach ($ls as $d) {
                                    $updDetCad->execute([':cad' => self::caducidadODef($d['vencimiento'], $ec['fecha_consignacion']), ':cons' => $dest, ':prod' => $idProdR, ':lote' => self::nz($d['lote'])]);
                                }
                            }
                        }
                    }
                    catch (Throwable $ex) { $res['errores']++; if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); } }
                }
                $res['ya_migrados']++; continue;
            }

            $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ec['id_cli_pro'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idCliente) { $res['omitidos']++; continue; }

            $partes = explode('-', trim((string) $ec['serie_sucursal']));
            $estab  = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto    = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $sec    = str_pad(preg_replace('/\D+/', '', (string) $ec['numero_consignacion']), 9, '0', STR_PAD_LEFT);

            $ye = $this->docExistente($pg, 'consignaciones_ventas', ['id_empresa' => $idEmpresa, 'establecimiento' => $estab, 'punto_emision' => $pto, 'secuencial' => $sec]);
            if ($ye) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, $ye, "$estab-$pto-$sec", $idUsuario); continue; }

            try {
                $pg->beginTransaction();
                $idVend = $mapVend[(string) (int) $ec['responsable']] ?? null;
                $idResp = $this->getOrCreateResponsableTraslado($idEmpresa, $idUsuario, (int) $ec['traslado_por'], $mysql, $pg, $respCache);

                $dets = $detByCod[(string) $ec['codigo_unico']] ?? [];
                $sub = 0.0;
                foreach ($dets as $d) { $sub += (float) $d['cant_consignacion'] * (float) $d['precio']; }
                $est = self::estadoConsignacion($ec['status'], $ec['fecha_entrega']); // status/fecha_entrega → Anulada/Entregada/Emitida

                $hd = self::nz($ec['hora_entrega_desde']); if ($hd === '00:00:00') { $hd = null; } // hora vacía → null (no medianoche)
                $hh = self::nz($ec['hora_entrega_hasta']); if ($hh === '00:00:00') { $hh = null; }
                // La consignación SÍ trae serie propia (serie_sucursal): se respeta y el punto de emisión
                // se resuelve de ESA serie, no de la serie por defecto de la empresa.
                $idPtoCons = $this->getPuntoEmisionId($idEmpresa, $estab, $pto, $idUsuario);
                $insCab->execute([$idEmpresa, substr((string) $ec['fecha_consignacion'], 0, 10), "$estab-$pto", $sec, $idCliente, $idVend, $idResp, (string) ($ec['punto_partida'] ?? ''), (string) ($ec['punto_llegada'] ?? ''), self::fechaCorta($ec['fecha_entrega']), $hd, $hh, self::nz($ec['observaciones']), $est, round($sub, 2), round($sub, 2), $estab, $pto, $idPtoCons, $idUsuario]);
                $idCons = (int) $insCab->fetchColumn();

                foreach ($dets as $d) {
                    $idProd = $this->resolverOCrearProducto($prodPorCod, $mapProd, (int) $d['id_producto'], (string) $d['codigo_producto'], (string) $d['nombre_producto'], '0', $idEmpresa, $idUsuario, $pg);
                    $cant = (float) $d['cant_consignacion'];
                    $pu   = (float) $d['precio'];
                    $st   = round($cant * $pu, 2);
                    $idBod = ((int) $d['id_bodega'] > 0) ? ($mapBod[(string) (int) $d['id_bodega']] ?? null) : null;
                    // Caducidad por línea (regla del cero: si el vencimiento viene en cero/nulo, la fecha de la consignación).
                    $cadDet = self::caducidadODef($d['vencimiento'], $ec['fecha_consignacion']);
                    $insDet->execute([$idCons, $idEmpresa, $idProd, $cant, $pu, $st, $st, $idBod, self::nz($d['lote']), self::nz($d['nup']), $cadDet]);
                }

                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idCons, ':cn' => (string) $ec['numero_consignacion'], ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }

        // Estado 'Entregada' en LOTE (set-based, una sola vez): toda consignación migrada por esta
        // migración (vinculado=false) de la empresa que tenga fecha_entrega y siga en 'Emitida' pasa a
        // 'Entregada' — en el viejo "entregado" = tener fecha_entrega. Así una sola re-migración corrige
        // el estado de TODA la empresa en segundos, sin depender del recorrido fila por fila (que solo
        // toca el rango de fechas seleccionado). No degrada Anuladas ni pisa las ya Entregadas/facturadas.
        try {
            $stEnt = $pg->prepare("UPDATE consignaciones_ventas cv SET estado = 'Entregada', updated_at = now(), updated_by = :u
                WHERE cv.id_empresa = :e AND cv.eliminado = false AND cv.estado = 'Emitida' AND cv.fecha_entrega IS NOT NULL
                  AND EXISTS (SELECT 1 FROM migracion_mysql_map m WHERE m.id_empresa = cv.id_empresa AND m.entidad = 'consignaciones' AND m.id_destino = cv.id AND m.vinculado = false)");
            $stEnt->execute([':u' => $idUsuario, ':e' => $idEmpresa]);
            $res['estado_entregada'] = $stEnt->rowCount();
        } catch (Throwable $ex) {
            if (empty($res['error_muestra'])) { $res['error_muestra'] = 'estado lote: ' . substr($ex->getMessage(), 0, 150); }
        }

        return $res;
    }

    /**
     * Elige, entre las líneas de una consignación de ENTRADA, la que corresponde a una línea del
     * documento derivado (facturación o retorno). Casa por especificidad decreciente —
     * producto+lote+NUP → producto+lote → producto — y NUNCA devuelve una línea ya consumida por
     * otra línea del mismo documento ($usadas), para que N líneas del mismo producto (una por NUP)
     * queden enlazadas a N líneas distintas y no todas a la primera.
     * Como último recurso reutiliza la primera del producto: es preferible un enlace repetido a
     * perder el documento entero (id_consignacion_detalle es NOT NULL).
     *
     * @param array<int,array{id:int|string,id_producto:int|string,lote:string,nup:string}> $lineasEntrada
     * @param array<int,bool> $usadas ids ya consumidos por este documento
     */
    private static function casarLineaEntrada(array $lineasEntrada, ?int $idProducto, ?string $lote, ?string $nup, array $usadas): ?int
    {
        if (!$idProducto) { return null; }
        $lote = (string) ($lote ?? '');
        $nup  = (string) ($nup ?? '');
        $delProducto = [];
        foreach ($lineasEntrada as $e) {
            if ((int) $e['id_producto'] === $idProducto) { $delProducto[] = $e; }
        }
        if (!$delProducto) { return null; }

        foreach ([2, 1, 0] as $nivel) {
            foreach ($delProducto as $e) {
                if (isset($usadas[(int) $e['id']])) { continue; }
                if ($nivel >= 1 && (string) $e['lote'] !== $lote) { continue; }
                if ($nivel >= 2 && (string) $e['nup'] !== $nup)  { continue; }
                return (int) $e['id'];
            }
        }
        return (int) $delProducto[0]['id']; // todas consumidas: se repite antes que descartar el documento
    }

    /**
     * Migra los documentos derivados de una consignación: FACTURA → consignaciones_facturas,
     * DEVOLUCION → retornos_cv. Cada línea se enlaza a la línea de su ENTRADA (numero_orden_entrada)
     * que le corresponde por producto + lote + NUP. Requiere las consignaciones base migradas antes.
     */
    private function migrarConsignacionesDerivado(int $idEmpresa, string $ruc, int $idUsuario, int $limite, ?string $desde, ?string $hasta, string $modo): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $esFactura = ($modo === 'FACTURA');
        $entidad   = $esFactura ? 'consignaciones_fact' : 'consignaciones_ret';

        $res = ['entidad' => $entidad, 'total' => 0, 'migrados' => 0, 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'sin la consignación de origen migrada, o línea no casada', 'errores' => 0];
        $done       = $this->idsMigrados($pg, $idEmpresa, $entidad);
        $mapCliente = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $mapVend    = $this->mapaDe($pg, $idEmpresa, 'vendedores');
        $mapProd    = $this->mapaDe($pg, $idEmpresa, 'productos');
        $mapFactura = $esFactura ? $this->mapaDe($pg, $idEmpresa, 'facturas') : [];
        $prodPorCod = $this->productosPorCodigo($pg, $idEmpresa);
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $insMap     = $this->stmtMap($pg,$entidad);
        $respCache  = [];

        // numero_consignacion (ENTRADA) → id consignación nueva. Se llena MÁS ABAJO, acotado a las
        // entradas realmente referenciadas por el detalle del rango (una factura de este mes puede
        // consumir una ENTRADA de meses previos, por eso no se limita por fecha sino por referencia).
        $mapCons = $this->mapaDe($pg, $idEmpresa, 'consignaciones');
        $mapEntrada = [];
        // Líneas de la ENTRADA por consignación, con lote y NUP. NO basta con (consignación,
        // producto): cuando el producto se maneja por NUP, la ENTRADA trae una línea por número
        // de serie y el documento derivado también — casar solo por producto engancharía TODAS
        // esas líneas a la misma línea de entrada (enlace colapsado: el saldo facturable de esa
        // línea se va a negativo y las demás quedan como facturables aunque ya se vendieron).
        // fecha_caducidad viene de aquí, no del detalle viejo: `detalle_consignacion` de una
        // FACTURA/DEVOLUCIÓN no trae `vencimiento` utilizable, mientras que la línea de ENTRADA ya
        // lo tiene al 100% (migrarConsignaciones lo pasa por caducidadODef). Es la misma unidad
        // física, así que la fecha es la de su entrada.
        $lineLookup = $pg->prepare("SELECT id, id_producto, COALESCE(lote,'') AS lote, COALESCE(nup,'') AS nup,
                                           fecha_caducidad
                                      FROM consignaciones_ventas_detalles
                                     WHERE id_consignacion = ? AND eliminado = false ORDER BY id");
        $lineCache = [];
        // Bodega del ítem (old id_bodega → nueva) + una por defecto; y el número de la factura vieja.
        $mapBod = $this->mapaDe($pg, $idEmpresa, 'bodegas');
        $bodDef = (int) $pg->query("SELECT id FROM bodegas WHERE id_empresa = " . (int) $idEmpresa . " AND eliminado = false ORDER BY id LIMIT 1")->fetchColumn();
        // OJO: encabezado_consignacion.factura_venta es el SECUENCIAL de la factura (NO su id): se busca la
        // factura por RUC base + serie (= serie_sucursal) + secuencial = factura_venta. NO se filtra por
        // cliente: en datos viejos el id_cli_pro de la consignación a veces apunta a un cliente de OTRA
        // empresa (referencia corrupta), pero el secuencial sí identifica la factura correcta (fecha coincide).
        // Reconcile (re-migrar): actualiza los ya migrados (solo insertados, no vinculados) sin "Eliminar migrados".
        // La bodega del detalle se toma de la línea de ENTRADA (consignaciones_ventas_detalles) que ya la tiene.
        $mapDest = [];
        $qmd = $pg->prepare("SELECT id_origen, id_destino, vinculado FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = ?");
        $qmd->execute([$idEmpresa, $entidad]);
        foreach ($qmd->fetchAll(PDO::FETCH_ASSOC) as $o) { $mapDest[(string) $o['id_origen']] = ['id' => (int) $o['id_destino'], 'vin' => (bool) $o['vinculado']]; }
        if ($esFactura) {
            $updFacCab = $pg->prepare("UPDATE consignaciones_facturas SET numero_factura = :nf, id_factura = :idf, id_cliente = COALESCE(:cli, id_cliente), estado = 'facturada', updated_at = now(), updated_by = :u WHERE id = :id");
            $updDetBod = $pg->prepare("UPDATE consignaciones_facturas_detalles AS d SET id_bodega = e.id_bodega FROM consignaciones_ventas_detalles AS e WHERE e.id = d.id_consignacion_detalle AND d.id_consignacion_factura = :id AND d.id_bodega IS NULL");
            // Igual que la bodega: el vencimiento se rellena desde la línea de ENTRADA. Así
            // RE-MIGRAR corrige lo ya migrado sin "Eliminar migrados" (hasta el 21-09-2026 el
            // INSERT no traía fecha_caducidad y quedaron en NULL: empresa 23, 136.638 líneas).
            // Las dos ramas (facturación y retornos) hacen lo mismo sobre su tabla de detalle.
            $updDetCad = $pg->prepare("UPDATE consignaciones_facturas_detalles AS d SET fecha_caducidad = e.fecha_caducidad FROM consignaciones_ventas_detalles AS e WHERE e.id = d.id_consignacion_detalle AND d.id_consignacion_factura = :id AND d.fecha_caducidad IS NULL AND e.fecha_caducidad IS NOT NULL");
        } else {
            $updFacCab = null;
            $updDetBod = $pg->prepare("UPDATE retornos_cv_detalles AS d SET id_bodega = e.id_bodega FROM consignaciones_ventas_detalles AS e WHERE e.id = d.id_consignacion_detalle AND d.id_retorno = :id AND d.id_bodega IS NULL");
            $updDetCad = $pg->prepare("UPDATE retornos_cv_detalles AS d SET fecha_caducidad = e.fecha_caducidad FROM consignaciones_ventas_detalles AS e WHERE e.id = d.id_consignacion_detalle AND d.id_retorno = :id AND d.fecha_caducidad IS NULL AND e.fecha_caducidad IS NOT NULL");
        }

        $opFilter = $esFactura ? "operacion = 'FACTURA'" : "operacion LIKE 'DEVOL%'";

        if ($esFactura) {
            $insCab = $pg->prepare("INSERT INTO consignaciones_facturas (id_empresa, id_consignacion, id_factura, numero_factura, fecha_emision, serie, secuencial, id_cliente, id_vendedor, subtotal, impuesto, total, estado, observaciones, establecimiento, punto_emision, id_punto_emision, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 'facturada', ?, ?, ?, ?, ?) RETURNING id");
            $insDet = $pg->prepare("INSERT INTO consignaciones_facturas_detalles (id_consignacion_factura, id_empresa, id_consignacion, id_consignacion_detalle, id_producto, cantidad, precio_unitario, subtotal, total, id_bodega, lote, nup, fecha_caducidad) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        } else {
            $insCab = $pg->prepare("INSERT INTO retornos_cv (id_empresa, fecha_retorno, serie, secuencial, id_cliente, id_responsable_traslado, punto_partida, punto_llegada, observaciones, estado, subtotal, impuesto, total, establecimiento, punto_emision, id_punto_emision, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, ?) RETURNING id");
            $insDet = $pg->prepare("INSERT INTO retornos_cv_detalles (id_retorno, id_empresa, id_consignacion, id_consignacion_detalle, id_producto, cantidad, precio_unitario, subtotal, total, id_bodega, lote, nup, fecha_caducidad) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        }

        $sql = "SELECT id_consignacion, codigo_unico, fecha_consignacion, numero_consignacion, serie_sucursal, id_cli_pro, responsable, traslado_por, punto_partida, punto_llegada, observaciones, status, factura_venta
                  FROM encabezado_consignacion WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . " AND " . $opFilter . $this->clausulaFecha('fecha_consignacion', $desde, $hasta, $mysql) . " ORDER BY id_consignacion";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        // Cabeceras del rango PRIMERO; el resto de precargas se acotan a lo realmente referenciado por
        // esas cabeceras — no todo el historial del RUC (que cuelga la migración: detalle ~cientos de
        // miles de filas, facturas decenas de miles).
        $cabs = $mysql->query($sql)->fetchAll(PDO::FETCH_ASSOC);

        // Detalle: solo el de estas cabeceras (por codigo_unico IN, índice).
        $detByCod = $this->precargarDetalleConsignacion($mysql, $base, "codigo_unico, id_producto, codigo_producto, nombre_producto, cant_consignacion, precio, numero_orden_entrada, id_bodega, lote, nup", array_column($cabs, 'codigo_unico'));

        // mapEntrada: solo las ENTRADAS referenciadas por numero_orden_entrada del detalle (por
        // numero_consignacion IN, índice) — puede haber entradas de meses previos.
        $numEnt = [];
        foreach ($detByCod as $filas) { foreach ($filas as $d) { $n = (int) $d['numero_orden_entrada']; if ($n > 0) { $numEnt[$n] = true; } } }
        if ($numEnt) {
            $qBase = $mysql->quote($base . '%');
            foreach (array_chunk(array_keys($numEnt), 800) as $chunk) {
                $in = implode(',', array_map([$mysql, 'quote'], $chunk));
                foreach ($mysql->query("SELECT id_consignacion, numero_consignacion FROM encabezado_consignacion WHERE ruc_empresa LIKE $qBase" . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . " AND operacion = 'ENTRADA' AND numero_consignacion IN ($in)") as $e) {
                    $nid = $mapCons[(string) (int) $e['id_consignacion']] ?? null;
                    if ($nid) { $mapEntrada[(string) (int) $e['numero_consignacion']] = $nid; }
                }
            }
        }

        // facByKey: solo las facturas referenciadas por factura_venta (por secuencial_factura IN, índice).
        $facByKey = [];
        if ($esFactura) {
            $secs = [];
            foreach ($cabs as $ec) { $s = (int) $ec['factura_venta']; if ($s > 0) { $secs[$s] = true; } }
            if ($secs) {
                $qBase = $mysql->quote($base . '%');
                foreach (array_chunk(array_keys($secs), 800) as $chunk) {
                    $in = implode(',', array_map([$mysql, 'quote'], $chunk));
                    foreach ($mysql->query("SELECT id_encabezado_factura, serie_factura, secuencial_factura, id_cliente
                                              FROM encabezado_factura WHERE ruc_empresa LIKE $qBase AND secuencial_factura IN ($in) ORDER BY id_encabezado_factura") as $f) {
                        $k = (string) $f['serie_factura'] . '|' . (int) $f['secuencial_factura'];
                        if (!isset($facByKey[$k])) { $facByKey[$k] = $f; } // primera por serie+secuencial (como el LIMIT 1 original)
                    }
                }
            }
        }
        // Busca la factura vieja por serie+secuencial (factura_venta) — o null.
        $facLookup = static function (array $ec) use (&$facByKey): ?array {
            if ((int) $ec['factura_venta'] <= 0) { return null; }
            return $facByKey[(string) $ec['serie_sucursal'] . '|' . (int) $ec['factura_venta']] ?? null;
        };

        foreach ($cabs as $ec) {
            $res['total']++;
            $old = (int) $ec['id_consignacion'];
            if (isset($mapDest[(string) $old])) { // ya migrada: reconciliar número de factura + bodega del detalle (solo insertadas)
                if (!$mapDest[(string) $old]['vin']) {
                    $dest = $mapDest[(string) $old]['id'];
                    try {
                        $pg->beginTransaction();
                        if ($esFactura) {
                            $numFac = null; $idFac = null; $cliFac = null;
                            $ff = $facLookup($ec);
                            if ($ff) {
                                $numFac = trim((string) $ff['serie_factura']) . '-' . str_pad(preg_replace('/\D+/', '', (string) $ff['secuencial_factura']), 9, '0', STR_PAD_LEFT);
                                $idFac  = $mapFactura[(string) (int) $ff['id_encabezado_factura']] ?? null;
                                $cliFac = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ff['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg) ?: null;
                            }
                            $updFacCab->execute([':nf' => $numFac, ':idf' => $idFac, ':cli' => $cliFac, ':u' => $idUsuario, ':id' => $dest]);
                        }
                        $updDetBod->execute([':id' => $dest]);
                        $updDetCad->execute([':id' => $dest]);
                        $pg->commit();
                    } catch (Throwable $ex) {
                        if ($pg->inTransaction()) { $pg->rollBack(); }
                        $res['errores']++; if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); }
                    }
                }
                $res['ya_migrados']++; continue;
            }

            $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ec['id_cli_pro'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idCliente) { $res['omitidos']++; continue; }

            // Resolver todas las líneas contra su ENTRADA origen ANTES de insertar (id_consignacion_detalle es NOT NULL)
            $dets = $detByCod[(string) $ec['codigo_unico']] ?? [];
            $lineas = [];
            $sub = 0.0;
            $incompleto = false;
            $usadas = []; // líneas de ENTRADA ya consumidas por ESTE documento (id => true)
            foreach ($dets as $d) {
                $numEnt  = (int) $d['numero_orden_entrada'];
                $idCons  = $mapEntrada[(string) $numEnt] ?? null;
                $idProd  = $this->resolverOCrearProducto($prodPorCod, $mapProd, (int) $d['id_producto'], (string) $d['codigo_producto'], (string) $d['nombre_producto'], '0', $idEmpresa, $idUsuario, $pg);
                if (!$idCons) { $incompleto = true; break; }
                if (!array_key_exists($idCons, $lineCache)) {
                    $lineLookup->execute([$idCons]);
                    $lineCache[$idCons] = $lineLookup->fetchAll(PDO::FETCH_ASSOC);
                }
                $idConsDet = self::casarLineaEntrada($lineCache[$idCons], $idProd, self::nz($d['lote']), self::nz($d['nup']), $usadas);
                if (!$idConsDet) { $incompleto = true; break; }
                $usadas[$idConsDet] = true;
                $cant = (float) $d['cant_consignacion'];
                $pu   = (float) $d['precio'];
                $st   = round($cant * $pu, 2);
                $sub += $st;
                $idBod = $mapBod[(string) (int) $d['id_bodega']] ?? ($bodDef ?: null); // bodega del ítem (mapeada), o la por defecto
                // Vencimiento de la línea de ENTRADA con la que se casó (ver $lineLookup).
                $cadDet = null;
                foreach ($lineCache[$idCons] as $le) {
                    if ((int) $le['id'] === $idConsDet) { $cadDet = $le['fecha_caducidad']; break; }
                }
                $lineas[] = [$idCons, $idConsDet, $idProd, $cant, $pu, $st, self::nz($d['lote']), self::nz($d['nup']), $idBod, $cadDet];
            }
            if ($incompleto || !$lineas) { $res['omitidos']++; continue; } // sin ENTRADA origen migrada / línea no casada

            $partes = explode('-', trim((string) $ec['serie_sucursal']));
            $estab  = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto    = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $sec    = str_pad(preg_replace('/\D+/', '', (string) $ec['numero_consignacion']), 9, '0', STR_PAD_LEFT);
            $fe     = substr((string) $ec['fecha_consignacion'], 0, 10);
            $idConsCab = $lineas[0][0];
            // Retornos y facturación de consignación heredan la serie del documento de origen: el punto
            // de emisión se resuelve de esa serie (no de la serie por defecto de la empresa).
            $idPtoCons = $this->getPuntoEmisionId($idEmpresa, $estab, $pto, $idUsuario);

            try {
                $pg->beginTransaction();
                if ($esFactura) {
                    $idVend = $mapVend[(string) (int) $ec['responsable']] ?? null;
                    // factura_venta = SECUENCIAL de la factura → número real + id real (por RUC+serie+secuencial).
                    $numFac = null; $idFactura = null;
                    $ff = $facLookup($ec);
                    if ($ff) {
                        {
                            $numFac    = trim((string) $ff['serie_factura']) . '-' . str_pad(preg_replace('/\D+/', '', (string) $ff['secuencial_factura']), 9, '0', STR_PAD_LEFT);
                            $idFactura = $mapFactura[(string) (int) $ff['id_encabezado_factura']] ?? null;
                            // El cliente correcto es el de la FACTURA (el id_cli_pro de la consignación a veces
                            // es cross-company). Solo se sobrescribe si el de la factura resuelve.
                            $cliFac = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ff['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg);
                            if ($cliFac) { $idCliente = $cliFac; }
                        }
                    }
                    $insCab->execute([$idEmpresa, $idConsCab, $idFactura, $numFac, $fe, "$estab-$pto", $sec, $idCliente, $idVend, round($sub, 2), round($sub, 2), self::nz($ec['observaciones']), $estab, $pto, $idPtoCons, $idUsuario]);
                    $idParent = (int) $insCab->fetchColumn();
                    foreach ($lineas as $ln) {
                        $insDet->execute([$idParent, $idEmpresa, $ln[0], $ln[1], $ln[2], $ln[3], $ln[4], $ln[5], $ln[5], $ln[8], $ln[6], $ln[7], $ln[9]]);
                    }
                } else {
                    $idResp = $this->getOrCreateResponsableTraslado($idEmpresa, $idUsuario, (int) $ec['traslado_por'], $mysql, $pg, $respCache);
                    $est = ((int) $ec['status'] === 0) ? 'Anulada' : 'Emitida';
                    $insCab->execute([$idEmpresa, $fe, "$estab-$pto", $sec, $idCliente, $idResp, (string) ($ec['punto_partida'] ?? ''), (string) ($ec['punto_llegada'] ?? ''), self::nz($ec['observaciones']), $est, round($sub, 2), round($sub, 2), $estab, $pto, $idPtoCons, $idUsuario]);
                    $idParent = (int) $insCab->fetchColumn();
                    foreach ($lineas as $ln) {
                        $insDet->execute([$idParent, $idEmpresa, $ln[0], $ln[1], $ln[2], $ln[3], $ln[4], $ln[5], $ln[5], $ln[8], $ln[6], $ln[7], $ln[9]]);
                    }
                }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idParent, ':cn' => (string) $ec['numero_consignacion'], ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }

        // RE-ENLACE en LOTE de los documentos ya migrados (set-based, toda la empresa de una vez, no
        // solo el rango de fechas). Las migraciones anteriores casaban la línea de ENTRADA solo por
        // (consignación, producto): con NUP individuales, las N líneas del mismo producto quedaban
        // apuntando a la MISMA línea de entrada. Se corrige emparejando 1:1 por
        // (consignación, producto, lote, NUP) — datos que el detalle migrado ya guarda bien, así que
        // no hace falta volver a leer la base vieja. Solo toca documentos INSERTADOS por la migración
        // (migracion_mysql_map.vinculado = false); los nativos no se tocan. Idempotente.
        try {
            $res['reenlazados'] = $this->reenlazarDetalleDerivado($pg, $idEmpresa, $esFactura);
        } catch (Throwable $ex) {
            if (empty($res['error_muestra'])) { $res['error_muestra'] = 'reenlace detalle: ' . substr($ex->getMessage(), 0, 150); }
        }

        // Toda consignación de venta que YA fue facturada debe quedar 'Entregada' (el módulo exige que una
        // consignación esté Entregada para poder facturarla). Se mira el DETALLE de la facturación (una
        // factura puede cubrir VARIAS consignaciones — multi-consignación). No toca anuladas ni ya entregadas.
        if ($esFactura) {
            try {
                $st = $pg->prepare("UPDATE consignaciones_ventas cv SET estado = 'Entregada', updated_at = now(), updated_by = :u
                    WHERE cv.id_empresa = :e AND cv.eliminado = false AND cv.estado NOT IN ('Entregada', 'Anulada')
                      AND EXISTS (SELECT 1 FROM consignaciones_facturas_detalles cfd
                                  JOIN consignaciones_facturas cf ON cf.id = cfd.id_consignacion_factura
                                  WHERE cfd.id_consignacion = cv.id AND cf.id_empresa = :e AND cf.eliminado = false)");
                $st->execute([':u' => $idUsuario, ':e' => $idEmpresa]);
                $res['consignaciones_entregadas'] = $st->rowCount();
            } catch (Throwable $ex) {
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); }
            }
        }
        // Facturación de consignación: completa lote/NUP/caducidad de las facturas desde esta facturación
        // (esos datos vienen de la consignación; cuerpo_factura del viejo no los trae todos). Idempotente.
        if ($esFactura) {
            $res['lote_nup_consignacion'] = $this->cruzarLoteNupConsignacion($pg, $idEmpresa);
        }
        // Cambios de productos ya migrados: su entrega es registro de la facturación que el viejo creó
        // con cada cambio (ver enlazarCambiosMigrados). Va también aquí porque volver a migrar la
        // facturación la crea con otro id: sin re-enlazar, esa unidad contaría a la vez como facturada
        // y como entregada a cambio.
        if ($esFactura) {
            try {
                self::sumarEnlaceCambios($res, $this->enlazarCambiosMigrados($pg, $mysql, $idEmpresa, $base, $idUsuario), false);
            } catch (Throwable $ex) {
                if (empty($res['error_muestra'])) { $res['error_muestra'] = 'enlace de cambios: ' . substr($ex->getMessage(), 0, 160); }
            }
        }
        return $res;
    }

    /**
     * Repara el enlace `id_consignacion_detalle` de los documentos derivados YA migrados
     * (facturación de consignación / retornos), emparejando cada línea con la línea de la ENTRADA
     * que le corresponde por (consignación, producto, lote, NUP).
     *
     * El emparejamiento es 1:1: ROW_NUMBER() sobre esa misma clave a ambos lados — la n-ésima línea
     * del documento con ese producto/lote/NUP va a la n-ésima línea de la entrada. Si no hay
     * contraparte (p. ej. dos documentos facturan el mismo NUP), la fila se queda con su enlace
     * actual en lugar de apuntar a cualquier otra.
     *
     * Solo documentos insertados por la migración; no toca los nativos ni los vinculados.
     */
    private function reenlazarDetalleDerivado(PDO $pg, int $idEmpresa, bool $esFactura): int
    {
        $tablaDet = $esFactura ? 'consignaciones_facturas_detalles' : 'retornos_cv_detalles';
        $tablaCab = $esFactura ? 'consignaciones_facturas'          : 'retornos_cv';
        $fkCab    = $esFactura ? 'id_consignacion_factura'          : 'id_retorno';
        $entidad  = $esFactura ? 'consignaciones_fact'              : 'consignaciones_ret';

        $sql = "WITH det AS (
                    SELECT d.id AS det_id, d.id_consignacion, d.id_producto,
                           COALESCE(d.lote, '') AS lote, COALESCE(d.nup, '') AS nup,
                           ROW_NUMBER() OVER (PARTITION BY d.$fkCab, d.id_consignacion, d.id_producto,
                                                           COALESCE(d.lote, ''), COALESCE(d.nup, '')
                                              ORDER BY d.id) AS rn
                      FROM $tablaDet d
                      JOIN $tablaCab c ON c.id = d.$fkCab
                      JOIN migracion_mysql_map m
                        ON m.id_empresa = c.id_empresa AND m.entidad = :ent
                       AND m.id_destino = c.id AND m.vinculado = false
                     WHERE c.id_empresa = :e AND c.eliminado = false
                       AND (d.eliminado = false OR d.eliminado IS NULL)
                ), ent AS (
                    SELECT e.id AS ent_id, e.id_consignacion, e.id_producto,
                           COALESCE(e.lote, '') AS lote, COALESCE(e.nup, '') AS nup,
                           ROW_NUMBER() OVER (PARTITION BY e.id_consignacion, e.id_producto,
                                                           COALESCE(e.lote, ''), COALESCE(e.nup, '')
                                              ORDER BY e.id) AS rn
                      FROM consignaciones_ventas_detalles e
                      JOIN consignaciones_ventas cv ON cv.id = e.id_consignacion
                     WHERE cv.id_empresa = :e AND cv.eliminado = false AND e.eliminado = false
                )
                UPDATE $tablaDet t
                   SET id_consignacion_detalle = ent.ent_id
                  FROM det, ent
                 WHERE t.id = det.det_id
                   AND ent.id_consignacion = det.id_consignacion
                   AND ent.id_producto     = det.id_producto
                   AND ent.lote            = det.lote
                   AND ent.nup             = det.nup
                   AND ent.rn              = det.rn
                   AND t.id_consignacion_detalle IS DISTINCT FROM ent.ent_id";
        $st = $pg->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':ent' => $entidad]);
        return $st->rowCount();
    }

    /** Migra los cambios de productos facturados (cambio_productos_facturados) → cambios_producto_cv (2 líneas: devuelto/entregado). */
    private function migrarCambiosProducto(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'cambios_producto', 'total' => 0, 'migrados' => 0, 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done        = $this->idsMigrados($pg, $idEmpresa, 'cambios_producto');
        $mapCliente  = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $mapProd     = $this->mapaDe($pg, $idEmpresa, 'productos');
        $mapBod      = $this->mapaDe($pg, $idEmpresa, 'bodegas');
        $prodPorCod  = $this->productosPorCodigo($pg, $idEmpresa);
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $insMap      = $this->stmtMap($pg,'cambios_producto');
        $oldProd     = $mysql->prepare("SELECT codigo_producto, nombre_producto FROM productos_servicios WHERE id = :id LIMIT 1");

        // cambio_productos_facturados no tiene número ni serie en el viejo: el secuencial se deriva del
        // id_cambio y la serie se completa con la activa de la empresa (serieDefecto).
        $serie  = $this->serieDefecto($idEmpresa, $idUsuario);
        $insCab = $pg->prepare("INSERT INTO cambios_producto_cv (id_empresa, fecha_cambio, id_punto_emision, establecimiento, punto_emision, serie, secuencial, id_cliente, observaciones, estado, subtotal_devuelto, subtotal_entregado, diferencia, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Emitida', 0, 0, 0, ?) RETURNING id");
        $insDet = $pg->prepare("INSERT INTO cambios_producto_cv_detalles (id_cambio, id_empresa, tipo_linea, id_producto, cantidad, id_bodega, lote) VALUES (?, ?, ?, ?, ?, ?, ?)");

        $sql = "SELECT id_cambio, fecha_cambio, id_cliente, id_producto_anterior, id_nuevo_producto, cant_cambiada, lote_anterior, nuevo_lote, id_bodega_anterior, id_nueva_bodega, observaciones
                  FROM cambio_productos_facturados WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . $this->clausulaFecha('fecha_cambio', $desde, $hasta, $mysql) . " ORDER BY id_cambio";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        $resolverProd = function (int $oldId) use (&$prodPorCod, $mapProd, $oldProd, $idEmpresa, $idUsuario, $pg) {
            $oldProd->execute([':id' => $oldId]);
            $p = $oldProd->fetch(PDO::FETCH_ASSOC) ?: ['codigo_producto' => '', 'nombre_producto' => ''];
            return $this->resolverOCrearProducto($prodPorCod, $mapProd, $oldId, (string) $p['codigo_producto'], (string) $p['nombre_producto'], '0', $idEmpresa, $idUsuario, $pg);
        };

        while ($c = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $c['id_cambio'];
            if ($this->yaMigradoDoc($idEmpresa, 'cambios_producto', 'cambios_producto_cv', $old, $pg)) { $res['ya_migrados']++; continue; }

            $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $c['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idCliente) { $res['omitidos']++; continue; }

            $sec = str_pad((string) $old, 9, '0', STR_PAD_LEFT);
            $cant = (float) $c['cant_cambiada'];

            try {
                $pg->beginTransaction();
                $prodAnt = $resolverProd((int) $c['id_producto_anterior']);
                $prodNew = $resolverProd((int) $c['id_nuevo_producto']);
                $insCab->execute([$idEmpresa, substr((string) $c['fecha_cambio'], 0, 10), $serie['id_punto_emision'], $serie['establecimiento'], $serie['punto_emision'], $serie['establecimiento'] . '-' . $serie['punto_emision'], $sec, $idCliente, self::nz($c['observaciones']), $idUsuario]);
                $idCambio = (int) $insCab->fetchColumn();
                $insDet->execute([$idCambio, $idEmpresa, 'devolucion', $prodAnt, $cant, (((int) $c['id_bodega_anterior'] > 0) ? ($mapBod[(string) (int) $c['id_bodega_anterior']] ?? null) : null), self::nz($c['lote_anterior'])]);
                $insDet->execute([$idCambio, $idEmpresa, 'entrega', $prodNew, $cant, (((int) $c['id_nueva_bodega'] > 0) ? ($mapBod[(string) (int) $c['id_nueva_bodega']] ?? null) : null), self::nz($c['nuevo_lote'])]);
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idCambio, ':cn' => (string) $old, ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }

        // Lo que el viejo guardaba y el INSERT de arriba no copia: la factura de lo devuelto, los NUP y
        // el registro de la entrega en Facturación de consignaciones. Completa también los cambios
        // migrados en corridas anteriores, así que basta con volver a ejecutar esta entidad.
        try {
            self::sumarEnlaceCambios($res, $this->enlazarCambiosMigrados($pg, $mysql, $idEmpresa, $base, $idUsuario), true);
        } catch (Throwable $ex) {
            if (empty($res['error_muestra'])) { $res['error_muestra'] = 'enlace de cambios: ' . substr($ex->getMessage(), 0, 160); }
        }
        return $res;
    }

    /**
     * Completa los cambios de productos que INSERTÓ la migración con lo que el sistema anterior sí
     * guardaba y la migración no copiaba. Idempotente: solo llena lo vacío o rehace un enlace que ya
     * no apunta a nada (p. ej. tras volver a migrar facturas o consignaciones); no cambia un enlace
     * válido ni toca cambios nativos.
     *
     * 1. Entrega. Con cada cambio, el viejo creaba una facturación de consignación
     *    (encabezado_consignacion, operacion 'FACTURA', mismo codigo_unico) con la unidad entregada, que
     *    la entidad 'consignaciones_fact' migra a consignaciones_facturas. Se enlaza como REGISTRO del
     *    cambio (id_cambio_producto / id_cambio_detalle), igual que al emitir un cambio nativo: la unidad
     *    sigue contando como facturada, ya no se ofrece dos veces para devolverla y la entrega toma de
     *    esa línea su origen (la consignación), NUP, lote y bodega.
     * 2. Devolución, en el orden del viejo. `factura` guarda el número de la factura de venta, también
     *    en un recambio (repite la factura original). Con UNA sola candidata con saldo se enlaza a la
     *    entrega de un cambio anterior de esa factura (recambio) o a la línea de su facturación de
     *    consignación; si no, a la línea de la factura de venta con ese producto (formato de los cambios
     *    anteriores al 16-09-2026), que solo identifica la factura. El viejo no guardaba el NUP de lo
     *    devuelto: se copia solo de una línea de una unidad.
     *
     * Un cambio por transacción: si uno falla, los demás siguen.
     */
    private function enlazarCambiosMigrados(PDO $pg, PDO $mysql, int $idEmpresa, string $base, int $idUsuario): array
    {
        $out = ['registros_enlazados' => 0, 'facturas_enlazadas' => 0, 'nup_completados' => 0, 'nup_reconsignacion' => 0,
                'sin_factura' => 0, 'sin_factura_muestra' => [], 'errores' => 0];
        $conRegistro = \App\repositories\modulos\CambioProductoCvRepository::registroFacturacionDisponible();

        // Líneas de los cambios insertados por la migración, con dos marcas: resuelve = su origen apunta
        // a una fila que existe (mismos cruces que la pantalla, ver CambioProductoCvRepository) y
        // registrada = la entrega ya es registro vigente de su cambio en Facturación de consignaciones.
        $registrada = $conRegistro
            ? "EXISTS (SELECT 1 FROM consignaciones_facturas_detalles r
                         JOIN consignaciones_facturas rf ON rf.id = r.id_consignacion_factura
                        WHERE r.id_cambio_detalle = d.id AND COALESCE(r.eliminado, false) = false
                          AND rf.eliminado = false AND rf.estado = 'facturada' AND rf.id_cambio_producto = d.id_cambio)"
            : 'false';
        $st = $pg->prepare(
            "SELECT m.id_origen AS id_viejo, c.id AS id_cambio, c.id_cliente, c.serie, c.secuencial,
                    d.id, d.tipo_linea, COALESCE(d.origen_tipo, '') AS origen_tipo, d.id_origen, d.id_origen_detalle,
                    d.id_producto, d.cantidad, COALESCE(d.lote, '') AS lote, COALESCE(d.nup, '') AS nup, d.id_bodega,
                    CASE COALESCE(d.origen_tipo, '')
                        WHEN '' THEN false
                        WHEN 'FACTURA' THEN EXISTS (SELECT 1 FROM consignaciones_facturas_detalles x
                                                     WHERE x.id = d.id_origen_detalle AND x.id_consignacion_factura = d.id_origen
                                                       AND x.id_producto = d.id_producto)
                                         OR EXISTS (SELECT 1 FROM ventas_detalle x
                                                     WHERE x.id = d.id_origen_detalle AND x.id_venta = d.id_origen
                                                       AND x.id_producto = d.id_producto)
                        WHEN 'CAMBIO' THEN EXISTS (SELECT 1 FROM cambios_producto_cv_detalles x
                                                     JOIN cambios_producto_cv xc ON xc.id = x.id_cambio AND xc.eliminado = false
                                                    WHERE x.id = d.id_origen_detalle AND x.id_cambio = d.id_origen
                                                      AND x.tipo_linea = 'entrega' AND COALESCE(x.eliminado, false) = false)
                        WHEN 'CONSIGNACION' THEN EXISTS (SELECT 1 FROM consignaciones_ventas_detalles x
                                                          WHERE x.id = d.id_origen_detalle AND x.id_consignacion = d.id_origen
                                                            AND x.eliminado = false)
                        ELSE true
                    END AS resuelve,
                    (COALESCE(d.origen_tipo, '') = 'FACTURA'
                     AND NOT EXISTS (SELECT 1 FROM consignaciones_facturas_detalles x
                                      WHERE x.id = d.id_origen_detalle AND x.id_consignacion_factura = d.id_origen
                                        AND x.id_producto = d.id_producto)
                     AND EXISTS (SELECT 1 FROM ventas_detalle x
                                  WHERE x.id = d.id_origen_detalle AND x.id_venta = d.id_origen
                                    AND x.id_producto = d.id_producto)) AS a_linea_venta,
                    $registrada AS registrada
               FROM migracion_mysql_map m
               JOIN cambios_producto_cv c ON c.id = m.id_destino AND c.id_empresa = m.id_empresa AND c.eliminado = false
               JOIN cambios_producto_cv_detalles d ON d.id_cambio = c.id AND COALESCE(d.eliminado, false) = false
              WHERE m.id_empresa = ? AND m.entidad = 'cambios_producto' AND m.vinculado IS NOT TRUE
              ORDER BY m.id_origen, d.id"
        );
        $st->execute([$idEmpresa]);
        $esVerdad = static fn($v): bool => in_array($v, [true, 1, '1', 't', 'true'], true);
        $cambios = []; // id viejo → cambio con su devolución y su entrega
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $idViejo = (int) $r['id_viejo'];
            $cambios[$idViejo] ??= ['id' => (int) $r['id_cambio'], 'id_cliente' => (int) $r['id_cliente'],
                                    'numero' => $r['serie'] . '-' . $r['secuencial'], 'dev' => [], 'ent' => []];
            $r['resuelve']      = $esVerdad($r['resuelve']);
            $r['a_linea_venta'] = $esVerdad($r['a_linea_venta']);
            $r['registrada']    = $esVerdad($r['registrada']);
            $cambios[$idViejo][$r['tipo_linea'] === 'devolucion' ? 'dev' : 'ent'][] = $r;
        }
        // Un cambio migrado tiene una línea de cada lado; si se editó después, se deja como está.
        $cambios = array_filter($cambios, fn($c) => count($c['dev']) === 1 && count($c['ent']) === 1);
        if (!$cambios) { return $out; }
        ksort($cambios);

        $qBase  = $mysql->quote($base . '%');
        $viejos = [];
        foreach (array_chunk(array_keys($cambios), 800) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            foreach ($mysql->query("SELECT id_cambio, codigo_unico, factura FROM cambio_productos_facturados WHERE ruc_empresa LIKE $qBase AND id_cambio IN ($in)") as $r) {
                $viejos[(int) $r['id_cambio']] = $r;
            }
        }

        // Factura de cada cambio, y cambios por factura (en el orden del viejo) para los recambios.
        $factura = [];
        $porFactura = [];
        foreach ($cambios as $idViejo => $c) {
            $f = self::facturaDeCambioViejo((string) ($viejos[$idViejo]['factura'] ?? ''));
            if ($f !== null) {
                $factura[$idViejo] = $f;
                $porFactura[$f['numero']][] = $idViejo;
            }
        }
        // Factura vieja por número (la primera, como facLookup) → factura nueva por el mapa o por su número.
        $facturasViejas = [];
        foreach (array_chunk(array_values(array_unique(array_column($factura, 'sec'))), 800) as $chunk) {
            $in = implode(',', array_map('intval', $chunk));
            foreach ($mysql->query("SELECT id_encabezado_factura, serie_factura, secuencial_factura FROM encabezado_factura
                                     WHERE ruc_empresa LIKE $qBase AND secuencial_factura IN ($in) ORDER BY id_encabezado_factura") as $r) {
                $f = self::facturaDeCambioViejo($r['serie_factura'] . '-' . $r['secuencial_factura']);
                if ($f !== null && !isset($facturasViejas[$f['numero']])) { $facturasViejas[$f['numero']] = (int) $r['id_encabezado_factura']; }
            }
        }
        $mapFacturas = $this->mapaDe($pg, $idEmpresa, 'facturas');
        $ventaViva   = $pg->prepare("SELECT id FROM ventas_cabecera WHERE id = ? AND id_empresa = ? AND eliminado = false");
        $ventaNumero = $pg->prepare("SELECT id FROM ventas_cabecera WHERE id_empresa = ? AND eliminado = false
                                        AND establecimiento = ? AND punto_emision = ? AND secuencial = ? ORDER BY id LIMIT 1");
        $ventas = [];
        $ventaDe = function (array $f) use (&$ventas, $facturasViejas, $mapFacturas, $ventaViva, $ventaNumero, $idEmpresa): ?int {
            if (!array_key_exists($f['numero'], $ventas)) {
                $id = null;
                $idNuevo = $mapFacturas[(string) ($facturasViejas[$f['numero']] ?? '')] ?? null;
                if ($idNuevo !== null) {
                    $ventaViva->execute([$idNuevo, $idEmpresa]);
                    $id = $ventaViva->fetchColumn() !== false ? $idNuevo : null;
                }
                if ($id === null) { // factura nativa o vinculada: por su número
                    $ventaNumero->execute([$idEmpresa, $f['est'], $f['pto'], $f['sec9']]);
                    $v = $ventaNumero->fetchColumn();
                    $id = $v !== false ? (int) $v : null;
                }
                $ventas[$f['numero']] = $id;
            }
            return $ventas[$f['numero']];
        };

        // Facturación de consignación que el viejo creó con cada cambio, y su detalle (una fila por cambio).
        $codigos = array_values(array_unique(array_filter(array_map(fn($v) => trim((string) ($v['codigo_unico'] ?? '')), $viejos), 'strlen')));
        $factCvViejas = [];
        foreach (array_chunk($codigos, 800) as $chunk) {
            $in = implode(',', array_map([$mysql, 'quote'], $chunk));
            foreach ($mysql->query("SELECT id_consignacion, codigo_unico FROM encabezado_consignacion
                                     WHERE ruc_empresa LIKE $qBase AND operacion = 'FACTURA' AND codigo_unico IN ($in)") as $r) {
                $factCvViejas[trim((string) $r['codigo_unico'])][] = (int) $r['id_consignacion'];
            }
        }
        $detalleViejo = $this->precargarDetalleConsignacion($mysql, $base, 'codigo_unico, lote, nup', $codigos);
        $mapFactCv    = $this->mapaDe($pg, $idEmpresa, 'consignaciones_fact');
        // Esas facturaciones son unidades ENTREGADAS a cambio: nunca son la factura de lo que se devuelve,
        // estén o no enlazadas ya como registro (sin la migración 20260916 no se pueden enlazar).
        $cfDeCambios = [];
        foreach ($factCvViejas as $idsViejos) {
            foreach ($idsViejos as $o) {
                if (isset($mapFactCv[(string) $o])) { $cfDeCambios[$mapFactCv[(string) $o]] = true; }
            }
        }
        // Facturaciones que quedaron sin enlace a su venta (solo guardan el número), para buscarlas por
        // número sin recorrer la tabla en cada consulta.
        $cfSinVenta = [];
        $st = $pg->prepare("SELECT id, TRIM(numero_factura) AS numero FROM consignaciones_facturas
                             WHERE id_empresa = ? AND eliminado = false AND estado = 'facturada' AND id_factura IS NULL
                               AND COALESCE(TRIM(numero_factura), '') <> ''");
        $st->execute([$idEmpresa]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) { $cfSinVenta[$r['numero']][] = (int) $r['id']; }
        $idsSinVenta = static fn(string $numero): string => '{' . implode(',', $cfSinVenta[$numero] ?? []) . '}';

        $bloquear   = $pg->prepare("SELECT id FROM cambios_producto_cv WHERE id = ? FOR UPDATE");
        $updLinea   = $pg->prepare("UPDATE cambios_producto_cv_detalles SET origen_tipo = ?, id_origen = ?, id_origen_detalle = ?,
                                           lote = ?, nup = ?, id_bodega = ?, updated_at = now() WHERE id = ?");
        $guardarLinea = function (array $l, array $origen, string $lote, string $nup, $bodega) use ($updLinea, &$out): void {
            $bodega  = $bodega === null ? null : (int) $bodega;
            $antes   = [$l['origen_tipo'] === '' ? null : $l['origen_tipo'],
                        $l['id_origen'] === null ? null : (int) $l['id_origen'],
                        $l['id_origen_detalle'] === null ? null : (int) $l['id_origen_detalle'],
                        $l['lote'], $l['nup'], $l['id_bodega'] === null ? null : (int) $l['id_bodega']];
            $despues = [$origen[0], $origen[1], $origen[2], $lote, $nup, $bodega];
            if ($antes === $despues) { return; }
            $updLinea->execute([$origen[0], $origen[1], $origen[2], self::nz($lote), self::nz($nup), $bodega, (int) $l['id']]);
            if ($l['nup'] === '' && $nup !== '') { $out['nup_completados']++; }
        };
        $fallo = function (Throwable $ex, array $c) use ($pg, &$out): void {
            if ($pg->inTransaction()) { $pg->rollBack(); }
            $out['errores']++;
            $out['error_muestra'] ??= 'cambio ' . $c['numero'] . ': ' . substr($ex->getMessage(), 0, 140);
        };

        // ── 1. Entregas: registro en Facturación de consignaciones, origen, NUP, lote y bodega ──
        if ($conRegistro) {
            $selCf      = $pg->prepare("SELECT id, estado, id_cambio_producto FROM consignaciones_facturas WHERE id = ? AND id_empresa = ? AND eliminado = false FOR UPDATE");
            $selCfd     = $pg->prepare("SELECT id, id_consignacion, id_consignacion_detalle, id_producto, id_bodega,
                                               COALESCE(lote, '') AS lote, COALESCE(nup, '') AS nup, id_cambio_detalle
                                          FROM consignaciones_facturas_detalles
                                         WHERE id_consignacion_factura = ? AND COALESCE(eliminado, false) = false");
            $cambioVivo = $pg->prepare("SELECT 1 FROM cambios_producto_cv WHERE id = ? AND eliminado = false");
            $lineaViva  = $pg->prepare("SELECT 1 FROM cambios_producto_cv_detalles d JOIN cambios_producto_cv c ON c.id = d.id_cambio AND c.eliminado = false
                                         WHERE d.id = ? AND COALESCE(d.eliminado, false) = false");
            $cvdVivo    = $pg->prepare("SELECT 1 FROM consignaciones_ventas_detalles WHERE id = ? AND id_consignacion = ? AND eliminado = false");
            $updCf      = $pg->prepare("UPDATE consignaciones_facturas SET id_cambio_producto = ?, updated_at = now(), updated_by = ?
                                         WHERE id = ? AND id_cambio_producto IS DISTINCT FROM ?");
            $updCfd     = $pg->prepare("UPDATE consignaciones_facturas_detalles SET id_cambio_detalle = ? WHERE id = ? AND id_cambio_detalle IS DISTINCT FROM ?");
            // Un enlace del registro está libre si no hay, es de este cambio o apunta a algo que ya no existe.
            $libre = static function ($id, int $propio, \PDOStatement $vivo): bool {
                if ($id === null || (int) $id === $propio) { return true; }
                $vivo->execute([(int) $id]);
                return $vivo->fetchColumn() === false;
            };
        }
        foreach ($cambios as $idViejo => $c) {
            $ent    = $c['ent'][0];
            $codigo = trim((string) ($viejos[$idViejo]['codigo_unico'] ?? ''));
            if ($codigo === '' || ($ent['resuelve'] && $ent['nup'] !== '' && (!$conRegistro || $ent['registrada']))) { continue; }
            try {
                $pg->beginTransaction();
                $bloquear->execute([$c['id']]);
                $origen = self::origenLinea($ent);
                $lote   = $ent['lote'];
                $nup    = $ent['nup'];
                $bodega = $ent['id_bodega'];

                $idsCf = array_values(array_unique(array_filter(array_map(fn($o) => $mapFactCv[(string) $o] ?? null, $factCvViejas[$codigo] ?? []))));
                if ($conRegistro && count($idsCf) === 1) {
                    $selCf->execute([$idsCf[0], $idEmpresa]);
                    $cf = $selCf->fetch(PDO::FETCH_ASSOC);
                    $selCfd->execute([$idsCf[0]]);
                    $lineasCf = $selCfd->fetchAll(PDO::FETCH_ASSOC);
                    $l = count($lineasCf) === 1 ? $lineasCf[0] : null;
                    if ($cf && $cf['estado'] === 'facturada' && $l && (int) $l['id_producto'] === (int) $ent['id_producto']) {
                        $cvdVivo->execute([(int) $l['id_consignacion_detalle'], (int) $l['id_consignacion']]);
                        if ($cvdVivo->fetchColumn() !== false
                            && $libre($cf['id_cambio_producto'], $c['id'], $cambioVivo)
                            && $libre($l['id_cambio_detalle'], (int) $ent['id'], $lineaViva)) {
                            $updCf->execute([$c['id'], $idUsuario, $idsCf[0], $c['id']]);
                            $enlazados = $updCf->rowCount();
                            $updCfd->execute([(int) $ent['id'], (int) $l['id'], (int) $ent['id']]);
                            $enlazados += $updCfd->rowCount();
                            if ($enlazados > 0) { $out['registros_enlazados']++; }
                            if ($origen[0] === null) { $origen = ['CONSIGNACION', (int) $l['id_consignacion'], (int) $l['id_consignacion_detalle']]; }
                            if ($nup === '')  { $nup  = trim((string) $l['nup']); }
                            if ($lote === '') { $lote = trim((string) $l['lote']); }
                            if ($bodega === null && $l['id_bodega'] !== null) { $bodega = (int) $l['id_bodega']; }
                        }
                    }
                }
                // Sin registro que enlazar, el NUP sale igual del detalle que el viejo guardó con el cambio.
                $det = $detalleViejo[$codigo] ?? [];
                if ($nup === '' && count($det) === 1) {
                    $nup = trim((string) $det[0]['nup']);
                    if ($lote === '') { $lote = trim((string) $det[0]['lote']); }
                }
                $guardarLinea($ent, $origen, $lote, $nup, $bodega);
                $pg->commit();
            } catch (Throwable $ex) {
                $fallo($ex, $c);
            }
        }

        // ── 2. Devoluciones: la factura de venta (o el cambio anterior) de la que viene la unidad ──
        // El viejo no guardaba el NUP de lo devuelto: sale de la unidad enlazada cuando es UNA sola. Se
        // revisan las que no tienen enlace, las que no tienen NUP y las enlazadas solo a la línea de la
        // factura de venta, así una corrida posterior completa lo que antes no se pudo.
        $saldoDevuelto = "COALESCE((SELECT SUM(x.cantidad)
                                      FROM cambios_producto_cv_detalles x
                                      JOIN cambios_producto_cv xc ON xc.id = x.id_cambio
                                     WHERE x.tipo_linea = 'devolucion' AND x.origen_tipo = ? AND x.id_origen_detalle = %s
                                       AND x.id_origen = %s AND x.id <> ? AND COALESCE(x.eliminado, false) = false
                                       AND xc.eliminado = false AND xc.estado = 'Emitida'), 0)";
        $selRecambio = $pg->prepare(
            "SELECT e.id, e.id_cambio, e.cantidad, COALESCE(e.lote, '') AS lote, COALESCE(e.nup, '') AS nup,
                    e.cantidad - " . sprintf($saldoDevuelto, 'e.id', 'e.id_cambio') . " AS saldo
               FROM cambios_producto_cv_detalles e
               JOIN cambios_producto_cv pc ON pc.id = e.id_cambio
              WHERE pc.id_empresa = ? AND pc.eliminado = false AND pc.estado = 'Emitida' AND pc.id_cliente = ?
                AND pc.id = ANY (CAST(? AS INTEGER[]))
                AND e.tipo_linea = 'entrega' AND COALESCE(e.eliminado, false) = false AND e.id_producto = ?"
        );
        // Líneas de la facturación de consignación de la venta: por su id o, si la facturación quedó sin
        // enlazar a la venta, por el número de factura que guardó ($idsSinVenta).
        $selLineaCf = $pg->prepare(
            "SELECT d.id, d.id_consignacion_factura AS id_cf, d.id_consignacion, d.cantidad,
                    COALESCE(d.lote, '') AS lote, COALESCE(d.nup, '') AS nup,
                    d.cantidad - " . sprintf($saldoDevuelto, 'd.id', 'd.id_consignacion_factura') . " AS saldo
               FROM consignaciones_facturas_detalles d
               JOIN consignaciones_facturas cf ON cf.id = d.id_consignacion_factura
              WHERE cf.id_empresa = ? AND cf.eliminado = false AND cf.estado = 'facturada'
                AND (cf.id_factura = ? OR cf.id = ANY (CAST(? AS INTEGER[])))
                " . \App\repositories\modulos\CambioProductoCvRepository::sqlNoEsRegistroDeCambio('cf') . "
                AND COALESCE(d.eliminado, false) = false AND d.id_producto = ?"
        );
        $selLineaVenta = $pg->prepare("SELECT id, cantidad, COALESCE(numero_lote, '') AS lote, COALESCE(nup, '') AS nup
                                         FROM ventas_detalle WHERE id_venta = ? AND id_producto = ? ORDER BY id");
        // Unidad a la que ya apunta una devolución (para completar solo su NUP).
        $unidadEnlazada = [
            'FACTURA' => $pg->prepare("SELECT cantidad, COALESCE(nup, '') AS nup FROM consignaciones_facturas_detalles WHERE id = ? AND id_consignacion_factura = ?"),
            'CAMBIO'  => $pg->prepare("SELECT cantidad, COALESCE(nup, '') AS nup FROM cambios_producto_cv_detalles WHERE id = ? AND id_cambio = ?"),
        ];
        // Candidatas con saldo; si lo devuelto trae lote, las de ese lote o, si ninguna lo tiene, las que no tienen lote.
        $depurar = static function (array $filas, float $cantidad, string $loteDev): array {
            $filas = array_values(array_filter($filas, fn($x) => (float) $x['saldo'] + 0.000001 >= $cantidad));
            if ($loteDev === '') { return $filas; }
            $mismo = array_values(array_filter($filas, fn($x) => self::loteComparable($x['lote']) === $loteDev));
            return $mismo ?: array_values(array_filter($filas, fn($x) => self::loteComparable($x['lote']) === ''));
        };
        foreach ($cambios as $idViejo => $c) {
            $dev    = $c['dev'][0];
            $valida = $dev['origen_tipo'] !== '' && $dev['resuelve'];
            if ($valida && !$dev['a_linea_venta'] && $dev['nup'] !== '') { continue; }
            $f = $factura[$idViejo] ?? null;
            try {
                $pg->beginTransaction();
                $bloquear->execute([$c['id']]);
                $origen = self::origenLinea($dev);
                $lote   = $dev['lote'];
                $nup    = $dev['nup'];

                if ($valida && !$dev['a_linea_venta']) {
                    // Ya apunta a su unidad (línea de facturación o entrega de un cambio): solo falta el NUP.
                    $st = $unidadEnlazada[$dev['origen_tipo']] ?? null;
                    if ($st) {
                        $st->execute([(int) $dev['id_origen_detalle'], (int) $dev['id_origen']]);
                        $u = $st->fetch(PDO::FETCH_ASSOC);
                        if ($u && (float) $u['cantidad'] <= 1.000001) { $nup = trim((string) $u['nup']); }
                    }
                } else {
                    $motivo  = 'el sistema anterior no guardó el número de la factura';
                    $idVenta = $f !== null ? $ventaDe($f) : null;
                    if ($f !== null && $idVenta === null) {
                        $motivo = 'la factura ' . $f['numero'] . ' no está en el sistema';
                    } elseif ($idVenta !== null) {
                        $loteDev  = self::loteComparable($dev['lote']);
                        $cantidad = (float) $dev['cantidad'];
                        // Recambio: la entrega de un cambio migrado ANTERIOR del mismo cliente con esa factura.
                        $previos = [];
                        foreach ($porFactura[$f['numero']] ?? [] as $o) {
                            if ($o < $idViejo) { $previos[] = $cambios[$o]['id']; }
                        }
                        $candCambio = [];
                        if ($previos) {
                            $selRecambio->execute(['CAMBIO', (int) $dev['id'], $idEmpresa, $c['id_cliente'], '{' . implode(',', $previos) . '}', (int) $dev['id_producto']]);
                            $candCambio = $depurar($selRecambio->fetchAll(PDO::FETCH_ASSOC), $cantidad, $loteDev);
                        }
                        // La unidad vendida en la facturación de consignación de esa venta.
                        $selLineaCf->execute(['FACTURA', (int) $dev['id'], $idEmpresa, $idVenta, $idsSinVenta($f['numero']), (int) $dev['id_producto']]);
                        $filasCf     = array_values(array_filter($selLineaCf->fetchAll(PDO::FETCH_ASSOC), fn($x) => !isset($cfDeCambios[(int) $x['id_cf']])));
                        $candFactura = $depurar($filasCf, $cantidad, $loteDev);

                        if (count($candCambio) + count($candFactura) === 1) {
                            $x = $candCambio[0] ?? $candFactura[0];
                            $origen = $candCambio ? ['CAMBIO', (int) $x['id_cambio'], (int) $x['id']] : ['FACTURA', (int) $x['id_cf'], (int) $x['id']];
                            if ($nup === '' && (float) $x['cantidad'] <= 1.000001) { $nup = trim((string) $x['nup']); }
                            if ($lote === '') { $lote = trim((string) $x['lote']); }
                        } elseif (!$valida) {
                            // Ninguna o varias candidatas: la línea de la factura de venta con ese producto solo identifica la factura.
                            $selLineaVenta->execute([$idVenta, (int) $dev['id_producto']]);
                            $lineas    = $selLineaVenta->fetchAll(PDO::FETCH_ASSOC);
                            $mismoLote = $loteDev !== '' ? array_values(array_filter($lineas, fn($x) => self::loteComparable($x['lote']) === $loteDev)) : [];
                            $elegibles = $mismoLote ?: $lineas;
                            if ($elegibles) {
                                $origen = ['FACTURA', $idVenta, (int) $elegibles[0]['id']];
                                if (count($elegibles) === 1 && $nup === '' && (float) $elegibles[0]['cantidad'] <= 1.000001) {
                                    $nup = trim((string) $elegibles[0]['nup']);
                                }
                            } else {
                                $motivo = 'la factura ' . $f['numero'] . ' no tiene ese producto';
                            }
                        }
                    }
                    if (!$valida) {
                        if ($origen[0] !== null) {
                            $out['facturas_enlazadas']++;
                        } else {
                            $out['sin_factura']++;
                            if (count($out['sin_factura_muestra']) < 8) { $out['sin_factura_muestra'][] = 'Cambio ' . $c['numero'] . ': ' . $motivo; }
                        }
                    }
                }
                $guardarLinea($dev, $origen, $lote, $nup, $dev['id_bodega']);
                $pg->commit();
            } catch (Throwable $ex) {
                $fallo($ex, $c);
            }
        }

        // ── 3. NUP de lo devuelto que sigue sin determinar: por reconsignación ──
        // Queda sin NUP cuando la factura vendió varias unidades del producto. Una unidad vendida solo
        // vuelve a aparecer en otra consignación si regresó a la empresa. Por factura y producto: si las
        // unidades que volvieron a consignarse desde el primero de esos cambios son tantas como los
        // cambios, y recorriéndolos del más reciente al más antiguo a cada uno le corresponde UNA sola
        // unidad consignada de nuevo desde su fecha, esa es la que devolvió. Si algo no calza en el
        // grupo, no se asigna nada en él.
        $st = $pg->prepare(
            "SELECT m.id_origen AS id_viejo, d.id, d.id_cambio, c.fecha_cambio, c.serie, c.secuencial,
                    d.id_producto, d.cantidad, COALESCE(d.origen_tipo, '') AS origen_tipo, d.id_origen, d.id_origen_detalle,
                    COALESCE(d.lote, '') AS lote, COALESCE(d.nup, '') AS nup, d.id_bodega,
                    vc.id AS id_venta, vc.fecha_emision AS fecha_venta,
                    vc.establecimiento || '-' || vc.punto_emision || '-' || vc.secuencial AS numero_venta
               FROM migracion_mysql_map m
               JOIN cambios_producto_cv c
                 ON c.id = m.id_destino AND c.id_empresa = m.id_empresa AND c.eliminado = false AND c.estado = 'Emitida'
               JOIN cambios_producto_cv_detalles d
                 ON d.id_cambio = c.id AND d.tipo_linea = 'devolucion' AND d.origen_tipo = 'FACTURA'
                AND COALESCE(d.eliminado, false) = false AND COALESCE(TRIM(d.nup), '') = ''
               JOIN ventas_detalle vd ON vd.id = d.id_origen_detalle AND vd.id_venta = d.id_origen AND vd.id_producto = d.id_producto
               JOIN ventas_cabecera vc ON vc.id = vd.id_venta
              WHERE m.id_empresa = ? AND m.entidad = 'cambios_producto' AND m.vinculado IS NOT TRUE
                AND NOT EXISTS (SELECT 1 FROM consignaciones_facturas_detalles z
                                 WHERE z.id = d.id_origen_detalle AND z.id_consignacion_factura = d.id_origen
                                   AND z.id_producto = d.id_producto)
              ORDER BY vc.id, d.id_producto, c.fecha_cambio DESC, d.id DESC"
        );
        $st->execute([$idEmpresa]);
        $grupos = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $grupos[$r['id_venta'] . ':' . $r['id_producto']][] = $r;   // cada grupo, del cambio más reciente al más antiguo
        }
        $lotesCompatibles = static function (string $a, string $b): bool {
            $a = self::loteComparable($a);
            $b = self::loteComparable($b);
            return $a === '' || $b === '' || $a === $b;
        };
        foreach ($grupos as $devs) {
            if (array_filter($devs, fn($d) => (float) $d['cantidad'] > 1.000001)) { continue; }
            $g      = $devs[0];
            $numero = $factura[(int) $g['id_viejo']]['numero'] ?? $g['numero_venta'];
            // Unidades de ese producto en la facturación de la venta, de una unidad, con NUP y todavía sin devolver.
            $selLineaCf->execute(['FACTURA', 0, $idEmpresa, (int) $g['id_venta'], $idsSinVenta($numero), (int) $g['id_producto']]);
            $unidades = [];
            foreach ($selLineaCf->fetchAll(PDO::FETCH_ASSOC) as $u) {
                $u['nup_norm'] = mb_strtoupper(trim((string) $u['nup']));
                if (!isset($cfDeCambios[(int) $u['id_cf']]) && $u['nup_norm'] !== ''
                    && (float) $u['cantidad'] <= 1.000001 && (float) $u['saldo'] >= 0.999999) {
                    $unidades[] = $u;
                }
            }
            if (count($unidades) < count($devs)) { continue; }

            // Primera vez que cada unidad volvió a una consignación (distinta de la suya) después de venderse.
            $vueltas = [];
            $stV = $pg->prepare("SELECT UPPER(TRIM(r.nup)) AS nup, r.id_consignacion, rv.fecha_emision
                                   FROM consignaciones_ventas_detalles r
                                   JOIN consignaciones_ventas rv ON rv.id = r.id_consignacion AND rv.eliminado = false
                                  WHERE r.id_empresa = ? AND r.id_producto = ? AND r.eliminado = false
                                    AND UPPER(TRIM(r.nup)) IN (" . implode(',', array_fill(0, count($unidades), '?')) . ")");
            $stV->execute(array_merge([$idEmpresa, (int) $g['id_producto']], array_column($unidades, 'nup_norm')));
            foreach ($stV->fetchAll(PDO::FETCH_ASSOC) as $v) { $vueltas[$v['nup']][] = $v; }
            $desde     = min(array_column($devs, 'fecha_cambio'));
            $volvieron = [];
            foreach ($unidades as $u) {
                $primera = null;
                foreach ($vueltas[$u['nup_norm']] ?? [] as $v) {
                    if ((int) $v['id_consignacion'] !== (int) $u['id_consignacion'] && $v['fecha_emision'] >= $g['fecha_venta']
                        && ($primera === null || $v['fecha_emision'] < $primera)) {
                        $primera = $v['fecha_emision'];
                    }
                }
                if ($primera !== null && $primera >= $desde) {
                    $u['volvio'] = $primera;
                    $volvieron[] = $u;
                }
            }
            if (count($volvieron) !== count($devs)) { continue; }

            $asignacion = [];
            foreach ($devs as $d) {
                $eleg = array_keys(array_filter($volvieron, fn($u) => $u['volvio'] >= $d['fecha_cambio'] && $lotesCompatibles($d['lote'], $u['lote'])));
                if (count($eleg) !== 1) { $asignacion = []; break; }
                $asignacion[] = [$d, $volvieron[$eleg[0]]];
                unset($volvieron[$eleg[0]]);
            }
            if (!$asignacion) { continue; }
            try {
                $pg->beginTransaction();
                foreach ($asignacion as [$d, $u]) {
                    $bloquear->execute([(int) $d['id_cambio']]);
                    $guardarLinea($d, ['FACTURA', (int) $u['id_cf'], (int) $u['id']],
                                  $d['lote'] !== '' ? $d['lote'] : trim((string) $u['lote']), trim((string) $u['nup']), $d['id_bodega']);
                }
                $pg->commit();
                $out['nup_reconsignacion'] += count($asignacion);
            } catch (Throwable $ex) {
                $fallo($ex, ['numero' => $g['serie'] . '-' . $g['secuencial']]);
            }
        }
        return $out;
    }

    /**
     * Suma a $res el resultado de enlazarCambiosMigrados() con las claves que pinta la pantalla de
     * migración. $conSinFactura = false en la facturación de consignación: allí solo interesa lo enlazado.
     */
    private static function sumarEnlaceCambios(array &$res, array $enlace, bool $conSinFactura): void
    {
        foreach (['registros_enlazados', 'facturas_enlazadas', 'nup_completados', 'nup_reconsignacion'] as $k) {
            $res[$k] = ($res[$k] ?? 0) + (int) ($enlace[$k] ?? 0);
        }
        if ($conSinFactura) {
            $res['sin_factura']         = (int) ($enlace['sin_factura'] ?? 0);
            $res['sin_factura_muestra'] = $enlace['sin_factura_muestra'] ?? [];
        }
        if (!empty($enlace['errores'])) {
            $res['errores'] = ($res['errores'] ?? 0) + (int) $enlace['errores'];
            if (empty($res['error_muestra'])) { $res['error_muestra'] = 'enlace de cambios: ' . ($enlace['error_muestra'] ?? ''); }
        }
    }

    /** Origen vigente de una línea de cambio leída en enlazarCambiosMigrados(): [tipo, id, detalle], o nulos si está vacío o colgado. */
    private static function origenLinea(array $l): array
    {
        if ($l['origen_tipo'] === '' || !$l['resuelve']) { return [null, null, null]; }
        return [$l['origen_tipo'],
                $l['id_origen'] === null ? null : (int) $l['id_origen'],
                $l['id_origen_detalle'] === null ? null : (int) $l['id_origen_detalle']];
    }

    /**
     * Número de factura guardado por el viejo ("001-001-000012345" o "001-001-12345") en partes
     * normalizadas; null si no es un número de factura.
     */
    private static function facturaDeCambioViejo(string $texto): ?array
    {
        if (!preg_match('/^\s*(\d{1,3})\s*-\s*(\d{1,3})\s*-\s*0*(\d{1,9})\s*$/', $texto, $m) || (int) $m[3] === 0) {
            return null;
        }
        $est = str_pad($m[1], 3, '0', STR_PAD_LEFT);
        $pto = str_pad($m[2], 3, '0', STR_PAD_LEFT);
        $sec = str_pad($m[3], 9, '0', STR_PAD_LEFT);
        return ['numero' => "$est-$pto-$sec", 'est' => $est, 'pto' => $pto, 'sec9' => $sec, 'sec' => (int) $m[3]];
    }

    /** Lote para comparar: sin espacios, en mayúsculas y 'sin_lote' como vacío. */
    private static function loteComparable($lote): string
    {
        $l = mb_strtoupper(trim((string) $lote));
        return $l === 'SIN_LOTE' ? '' : $l;
    }

    /** Migra proformas (cabecera + detalle + impuestos). El producto es opcional (no se auto-crea). */
    private function migrarProformas(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'proformas', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done        = $this->idsMigrados($pg, $idEmpresa, 'proformas');
        $mapCliente  = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $mapProd     = $this->mapaDe($pg, $idEmpresa, 'productos');
        $insMap      = $this->stmtMap($pg,'proformas');
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);

        $insCab = $pg->prepare(
            "INSERT INTO proformas_cabecera (id_empresa, id_establecimiento, id_punto_emision, id_cliente, id_usuario, fecha_emision, establecimiento, punto_emision, secuencial, total_sin_impuestos, total_descuento, importe_total, moneda, estado, observaciones, tipo_ambiente, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'DOLAR', ?, ?, ?, ?) RETURNING id"
        );
        $insDet = $pg->prepare(
            "INSERT INTO proformas_detalle (id_proforma, id_producto, codigo_principal, descripcion, cantidad, precio_unitario, descuento, precio_total_sin_impuesto)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?) RETURNING id"
        );
        $insImp = $pg->prepare(
            "INSERT INTO proformas_detalle_impuestos (id_proforma_detalle, codigo_impuesto, codigo_porcentaje, tarifa, base_imponible, valor)
             VALUES (?, '2', ?, ?, ?, ?)"
        );
        $cuerpoStmt = $mysql->prepare("SELECT id_producto, cantidad, valor_unitario, subtotal, descuento, tarifa_iva, codigo_producto, nombre_producto FROM cuerpo_proforma WHERE codigo_unico = :cu AND LEFT(ruc_empresa, 10) = :base");

        $sql = "SELECT id_encabezado_proforma, fecha_proforma, serie_proforma, secuencial_proforma, id_cliente, total_proforma, estado_proforma, codigo_unico
                  FROM encabezado_proforma WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . $this->clausulaFecha('fecha_proforma', $desde, $hasta, $mysql) . " ORDER BY id_encabezado_proforma";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ep = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ep['id_encabezado_proforma'];
            if ($this->yaMigradoDoc($idEmpresa, 'proformas', 'proformas_cabecera', $old, $pg)) { $res['ya_migrados']++; continue; }

            $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ep['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idCliente) { $res['omitidos']++; continue; }

            $partes = explode('-', trim((string) $ep['serie_proforma']));
            $estab  = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto    = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $sec    = str_pad(preg_replace('/\D+/', '', (string) $ep['secuencial_proforma']), 9, '0', STR_PAD_LEFT);

            $ye = $this->docExistente($pg, 'proformas_cabecera', ['id_empresa' => $idEmpresa, 'establecimiento' => $estab, 'punto_emision' => $pto, 'secuencial' => $sec]);
            if ($ye) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, $ye, "$estab-$pto-$sec", $idUsuario); continue; }

            try {
                $pg->beginTransaction();
                $idEst = $this->getEstablecimientoId($idEmpresa, $estab, $idUsuario);
                $idPto = $this->getPuntoEmisionId($idEmpresa, $estab, $pto, $idUsuario);

                $cuerpoStmt->execute([':cu' => (string) $ep['codigo_unico'], ':base' => $base]);
                $lineas = $cuerpoStmt->fetchAll(PDO::FETCH_ASSOC);
                $totalSinImp = 0.0; $totalDesc = 0.0;
                foreach ($lineas as $l) {
                    $totalSinImp += (float) $l['subtotal'] - (float) $l['descuento'];
                    $totalDesc   += (float) $l['descuento'];
                }
                $est = (stripos((string) $ep['estado_proforma'], 'anul') !== false) ? 'ANULADA' : 'EMITIDA';

                $insCab->execute([$idEmpresa, $idEst, $idPto, $idCliente, $idUsuario, substr((string) $ep['fecha_proforma'], 0, 10), $estab, $pto, $sec, round($totalSinImp, 2), round($totalDesc, 2), (float) $ep['total_proforma'], $est, null, $this->ambienteEmpresa($pg, $idEmpresa), $idUsuario]);
                $idProf = (int) $insCab->fetchColumn();

                foreach ($lineas as $l) {
                    $base_i = (float) $l['subtotal'] - (float) $l['descuento'];
                    $insDet->execute([$idProf, ($mapProd[(string) (int) $l['id_producto']] ?? null), (string) $l['codigo_producto'], ((string) $l['nombre_producto'] !== '' ? (string) $l['nombre_producto'] : 'ITEM'), (float) $l['cantidad'], (float) $l['valor_unitario'], (float) $l['descuento'], round($base_i, 2)]);
                    $idDet = (int) $insDet->fetchColumn();
                    $cod = trim((string) $l['tarifa_iva']);
                    $pct = self::IVA_PCT[$cod] ?? 0;
                    $insImp->execute([$idDet, $cod, $pct, round($base_i, 2), round($base_i * $pct / 100, 2)]);
                }

                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idProf, ':cn' => "$estab-$pto-$sec", ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /** Chasis y propietario que el formulario viejo precargaba por defecto (no son datos reales). */
    private const VEH_CHASIS_RELLENO      = ['123456789', 'N/A', 'NA', 'S/N', 'SN'];
    private const VEH_PROPIETARIO_RELLENO = ['PRIVADO', 'SN', 'S/N', 'SIN NOMBRE', 'N/A', 'NA'];

    /**
     * Datos de un vehículo del viejo SIN los valores de relleno del formulario anterior: chasis
     * '123456789', propietario 'Privado' y año 2022 venían precargados y casi nadie los cambió
     * (≈98% de las filas). El año 2022 solo se descarta si el chasis también es el de relleno
     * (coinciden fila a fila: es el mismo valor por defecto); con chasis real, 2022 es un año real.
     *
     * @return array{marca:?string,chasis:?string,anio:?int,propietario:?string}
     */
    private static function vehiculoLimpio(array $v): array
    {
        $chasis = strtoupper(trim((string) ($v['chasis'] ?? '')));
        $chasisRelleno = in_array($chasis, self::VEH_CHASIS_RELLENO, true);
        $prop = trim(preg_replace('/\s+/u', ' ', (string) ($v['propietario'] ?? '')));
        $anio = (int) ($v['anio'] ?? 0);
        if ($anio <= 1900 || $anio > (int) date('Y') + 1 || ($anio === 2022 && $chasisRelleno)) { $anio = null; }
        return [
            'marca'       => self::nz(mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($v['marca'] ?? ''))), 0, 100)),
            'chasis'      => ($chasisRelleno || $chasis === '') ? null : mb_substr(trim((string) $v['chasis']), 0, 100),
            'anio'        => $anio,
            'propietario' => in_array(mb_strtoupper($prop), self::VEH_PROPIETARIO_RELLENO, true) ? null : self::nz(mb_substr($prop, 0, 200)),
        ];
    }

    /**
     * Vehículos del sistema anterior → `vehiculos`, uno por PLACA.
     *
     * El viejo no tiene catálogo de vehículos: `vehiculos` guarda una copia por cada orden de
     * servicio (enlazada por `codigo_unico`). Aquí se agrupan esas copias por placa normalizada
     * (sin guiones/espacios, en mayúsculas) y se toma, campo por campo, el dato más reciente que
     * no sea de relleno (ver vehiculoLimpio); el cliente es el de la orden más reciente que lo tenga.
     * A diferencia de la entidad Car-Wash, entran TODAS las placas: también las de órdenes sin
     * servicios/productos y las copias huérfanas sin orden.
     *
     * Mapa: id_origen = id_vehiculo MÁS ANTIGUO de la placa (estable aunque el viejo siga creando
     * órdenes). Contra el sistema nuevo:
     *  - placa inexistente → se crea.
     *  - placa de un vehículo registrado a mano → se VINCULA sin tocar sus datos.
     *  - placa de un vehículo que creó la migración (esta entidad, o Car-Wash al migrar sus órdenes)
     *    → se actualiza: si nadie lo editó después (updated_at = created_at) toma los datos
     *    consolidados; si fue editado, solo se limpian los valores de relleno y se completan vacíos.
     *    Así se corrigen los vehículos ya migrados con chasis 123456789 / año 2022 / "Privado".
     * Idempotente: re-correrla solo re-sincroniza los vehículos de la migración.
     */
    private function migrarVehiculos(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'vehiculos', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [],
                'ya_migrados' => 0, 'actualizados' => 0, 'omitidos' => 0, 'errores' => 0];

        $normPlaca   = static fn($p): string => preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $p)));
        $mapVeh      = $this->mapaDe($pg, $idEmpresa, 'vehiculos');
        $mapCliente  = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $insMap      = $this->stmtMap($pg, 'vehiculos');
        $qBase       = $mysql->quote($base . '%');

        // Vehículos del sistema nuevo por placa normalizada (incluye eliminados: la placa es única por
        // empresa). 'de_migracion' = lo creó esta entidad o Car-Wash al migrar una orden (el vehículo
        // y la fila del mapa de esa orden se insertan en la misma transacción → mismo created_at).
        $qv = $pg->prepare("SELECT v.id, v.placa, v.marca, v.chasis, v.anio, v.propietario, v.id_cliente, v.eliminado,
                                   (v.updated_at IS NOT DISTINCT FROM v.created_at) AS intacto,
                                   (EXISTS (SELECT 1 FROM migracion_mysql_map m
                                             WHERE m.id_empresa = v.id_empresa AND m.entidad = 'vehiculos' AND m.id_destino = v.id AND m.vinculado = false)
                                    OR EXISTS (SELECT 1 FROM carwash_ordenes o
                                                 JOIN migracion_mysql_map m ON m.id_empresa = o.id_empresa AND m.entidad = 'carwash'
                                                                           AND m.id_destino = o.id AND m.vinculado = false
                                                WHERE o.id_empresa = v.id_empresa AND o.id_vehiculo = v.id AND m.created_at = v.created_at)) AS de_migracion
                              FROM vehiculos v
                             WHERE v.id_empresa = ?
                             ORDER BY v.eliminado, v.id");
        $qv->execute([$idEmpresa]);
        $nuevoPorPlaca = [];
        foreach ($qv->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $k = $normPlaca($v['placa']);
            if ($k !== '' && !isset($nuevoPorPlaca[$k])) { $nuevoPorPlaca[$k] = $v; }
        }

        // Cliente de cada orden vieja (codigo_unico → id_cliente). Se lee aparte: el JOIN por
        // codigo_unico en el MySQL viejo no tiene índice y es muy lento.
        $cliOrden = [];
        foreach ($mysql->query("SELECT ruc_empresa, codigo_unico, id_cliente FROM encabezado_mecanica WHERE ruc_empresa LIKE $qBase AND id_cliente > 0") as $o) {
            $cliOrden[$o['ruc_empresa'] . '|' . $o['codigo_unico']] = (int) $o['id_cliente'];
        }

        // Copias viejas agrupadas por placa, en orden cronológico (id_vehiculo creciente).
        $grupos = [];
        $sql = "SELECT id_vehiculo, ruc_empresa, marca, placa, chasis, anio, propietario, codigo_unico
                  FROM vehiculos
                 WHERE ruc_empresa LIKE $qBase AND TRIM(placa) <> ''" . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . "
                 ORDER BY id_vehiculo";
        foreach ($mysql->query($sql) as $v) {
            $k = $normPlaca($v['placa']);
            if ($k === '') { continue; }
            $v['id_cliente_orden'] = $cliOrden[$v['ruc_empresa'] . '|' . $v['codigo_unico']] ?? 0;
            $grupos[$k][] = $v;
        }

        // Identificación de los clientes viejos involucrados, en lote: resolverlos uno a uno contra el
        // MySQL remoto es un viaje de red por placa (miles). Solo se llama a resolverOCrearCliente
        // para los que aún no existen en el sistema nuevo (y hay que crearlos).
        $rucClienteViejo = [];
        $idsCli = array_values(array_diff(array_unique(array_filter($cliOrden)), array_map('intval', array_keys($mapCliente))));
        foreach (array_chunk($idsCli, 1000) as $lote) {
            foreach ($mysql->query("SELECT id, ruc FROM clientes WHERE id IN (" . implode(',', array_map('intval', $lote)) . ")") as $c) {
                $rucClienteViejo[(int) $c['id']] = trim((string) $c['ruc']);
            }
        }
        $clienteNuevo = function (int $oldId) use (&$cliPorIdent, $mapCliente, $rucClienteViejo, $idEmpresa, $idUsuario, $mysql, $pg): ?int {
            if (isset($mapCliente[(string) $oldId])) { return $mapCliente[(string) $oldId]; }
            $ident = $rucClienteViejo[$oldId] ?? '';
            if ($ident === '') { return null; }
            return $cliPorIdent[$ident] ?? $this->resolverOCrearCliente($cliPorIdent, $mapCliente, $oldId, $idEmpresa, $idUsuario, $mysql, $pg);
        };

        $insVeh = $pg->prepare("INSERT INTO vehiculos (id_empresa, id_usuario, marca, placa, chasis, anio, propietario, estado, id_cliente, eliminado, created_by, updated_by)
                                VALUES (?, ?, ?, ?, ?, ?, ?, 'activo', ?, false, ?, ?) RETURNING id");
        // Sin tocar updated_at: es una re-sincronización de datos migrados, no una edición del usuario
        // (así una re-corrida posterior lo sigue reconociendo como "intacto").
        $updVeh = $pg->prepare("UPDATE vehiculos SET marca = ?, chasis = ?, anio = ?, propietario = ?, id_cliente = ?, updated_by = ?
                                 WHERE id = ? AND id_empresa = ?");

        foreach ($grupos as $k => $copias) {
            $res['total']++;
            $oldId  = (int) $copias[0]['id_vehiculo'];
            $ultima = end($copias);
            $placa  = mb_substr(strtoupper(trim((string) $ultima['placa'])), 0, 20);

            // Consolidado: por campo, el dato más reciente que no sea de relleno.
            $dato = ['marca' => null, 'chasis' => null, 'anio' => null, 'propietario' => null];
            $oldCliente = 0;
            foreach (array_reverse($copias) as $c) {
                foreach (self::vehiculoLimpio($c) as $campo => $val) {
                    if ($dato[$campo] === null && $val !== null) { $dato[$campo] = $val; }
                }
                if ($oldCliente === 0 && $c['id_cliente_orden'] > 0) { $oldCliente = $c['id_cliente_orden']; }
            }

            $snapCli = $cliPorIdent;
            try {
                $pg->beginTransaction();
                $existe = $nuevoPorPlaca[$k] ?? null;
                // El cliente solo se resuelve (o crea) si el vehículo va a llevar datos de la migración.
                $idCliente = ($oldCliente > 0 && (!$existe || !empty($existe['de_migracion'])))
                    ? $clienteNuevo($oldCliente)
                    : null;

                if (!$existe) {
                    $insVeh->execute([$idEmpresa, $idUsuario, $dato['marca'], $placa, $dato['chasis'], $dato['anio'],
                        $dato['propietario'], $idCliente, $idUsuario, $idUsuario]);
                    $idNuevo = (int) $insVeh->fetchColumn();
                    $insMap->execute([':e' => $idEmpresa, ':o' => $oldId, ':d' => $idNuevo, ':cn' => $placa, ':vin' => 'f', ':cb' => $idUsuario]);
                    $pg->commit();
                    $nuevoPorPlaca[$k] = ['id' => $idNuevo, 'de_migracion' => true];
                    $mapVeh[(string) $oldId] = $idNuevo;
                    $res['migrados']++;
                    continue;
                }

                $idDest = (int) $existe['id'];
                if (empty($existe['de_migracion'])) {
                    // Registrado a mano en el sistema nuevo: se vincula y no se toca.
                    if (!isset($mapVeh[(string) $oldId])) {
                        $this->marcarVinculado($res, $mapVeh, $pg, $idEmpresa, $oldId, $idDest, $placa, $idUsuario);
                    } else {
                        $res['ya_migrados']++;
                    }
                    $pg->commit();
                    continue;
                }

                // Vehículo creado por la migración: re-sincronizar (salvo que el usuario lo haya eliminado).
                if (isset($mapVeh[(string) $oldId])) {
                    $res['ya_migrados']++;
                } else {
                    // Lo creó Car-Wash (sin fila en el mapa de vehículos): pasa a ser de esta entidad.
                    $insMap->execute([':e' => $idEmpresa, ':o' => $oldId, ':d' => $idDest, ':cn' => $placa, ':vin' => 'f', ':cb' => $idUsuario]);
                    $mapVeh[(string) $oldId] = $idDest;
                    $res['migrados']++;
                }
                if (empty($existe['eliminado'])) {
                    $actual = self::vehiculoLimpio($existe);
                    $intacto = !empty($existe['intacto']);
                    $nuevo = [];
                    foreach ($dato as $campo => $val) {
                        // Intacto: manda el consolidado. Editado: manda lo del usuario (ya sin relleno).
                        $nuevo[$campo] = $intacto ? ($val ?? $actual[$campo]) : ($actual[$campo] ?? $val);
                    }
                    $nuevoCli = $intacto ? ($idCliente ?? $existe['id_cliente']) : ($existe['id_cliente'] ?? $idCliente);
                    $cambia = (string) $nuevo['marca'] !== (string) $existe['marca']
                           || (string) $nuevo['chasis'] !== (string) $existe['chasis']
                           || (string) $nuevo['anio'] !== (string) $existe['anio']
                           || (string) $nuevo['propietario'] !== (string) $existe['propietario']
                           || (string) $nuevoCli !== (string) $existe['id_cliente'];
                    if ($cambia) {
                        $updVeh->execute([$nuevo['marca'], $nuevo['chasis'], $nuevo['anio'], $nuevo['propietario'],
                            $nuevoCli !== null ? (int) $nuevoCli : null, $idUsuario, $idDest, $idEmpresa]);
                        $res['actualizados']++;
                    }
                }
                $pg->commit();
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $cliPorIdent = $snapCli;
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = 'Placa ' . $placa . ': ' . substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /** Programas viejos sin documentos del cliente desde esta fecha no se migran (están en desuso). */
    private const SUSC_ULTIMO_DOC_DESDE = '2025-01-01';

    /** Periodicidad vieja (periodo_a_facturar.codigo_periodo) → código de suscripcion_periodicidades. '03' (Una sola vez) no tiene equivalente. */
    private const SUSC_PERIODICIDAD = ['01' => 'semanal', '02' => 'mensual', '04' => 'trimestral', '05' => 'semestral', '06' => 'anual', '07' => 'quincenal'];

    /**
     * Facturas o recibos PROGRAMADOS del sistema anterior → módulo Suscripciones (una por programa).
     *
     * Origen: `clientes_facturas_programadas` / `clientes_recibos_programados` (id_fp, cliente, fecha de
     * alta) y sus productos en `detalle_por_facturar` con id_referencia 'CLIENTE{id_fp}' (facturas) o
     * 'RECIBO{id_fp}' (recibos): producto, cantidad, precio y periodicidad (cuando_facturar). Cada
     * programa tiene una sola periodicidad. El viejo no guarda la próxima fecha de cobro (se factura a mano
     * por mes): se calcula como el periodo siguiente al ÚLTIMO documento (factura/recibo) del cliente y
     * nunca queda en el pasado, para que la facturación automática no "se ponga al día" con periodos que
     * ya se facturaron en el viejo.
     *
     * Se OMITEN (decisión del usuario, 2026-10-05): programas sin productos y programas cuyo cliente no
     * tiene documentos desde SUSC_ULTIMO_DOC_DESDE. Se crean ACTIVAS, crédito, cobro anticipado, vía
     * SuscripcionesService::crear() (mismas validaciones y auditoría que el alta manual / carga masiva).
     * Idempotente: una suscripción ya migrada no se vuelve a tocar (pudo editarse o facturarse aquí).
     */
    private function migrarSuscripciones(string $tipo, int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $esRecibo = $tipo === 'recibo';
        $entidad  = $esRecibo ? 'suscripciones_rec' : 'suscripciones_fact';
        $tabla    = $esRecibo ? 'clientes_recibos_programados' : 'clientes_facturas_programadas';
        $prefijo  = $esRecibo ? 'RECIBO' : 'CLIENTE';
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $qBase = $mysql->quote($base . '%');

        $res = ['entidad' => $entidad, 'total' => 0, 'migrados' => 0, 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0,
                'omitidos_sin_productos' => 0, 'omitidos_antiguos' => 0, 'lineas_una_vez' => 0,
                'omitidos_motivo' => 'programa sin productos, o cliente sin facturas/recibos desde ' . substr(self::SUSC_ULTIMO_DOC_DESDE, 0, 4)];

        $done        = $this->idsMigrados($pg, $idEmpresa, $entidad);
        $insMap      = $this->stmtMap($pg, $entidad);
        $mapCliente  = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $mapProd     = $this->mapaDe($pg, $idEmpresa, 'productos');
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $prodPorCod  = $this->productosPorCodigo($pg, $idEmpresa);

        // Periodicidades del sistema nuevo (catálogo global) por código.
        $perPorCodigo = [];
        foreach ($pg->query("SELECT id, codigo, meses FROM suscripcion_periodicidades") as $p) {
            $perPorCodigo[strtolower(trim((string) $p['codigo']))] = ['id' => (int) $p['id'], 'meses' => (int) $p['meses'], 'codigo' => (string) $p['codigo']];
        }

        // Programas, sus líneas, los productos viejos involucrados y el último documento de cada cliente.
        $programas = $mysql->query("SELECT id_fp, ruc_empresa, id_cliente, fecha_agregado FROM $tabla
                                     WHERE ruc_empresa LIKE $qBase" . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . " ORDER BY id_fp")->fetchAll(PDO::FETCH_ASSOC);
        $lineas = [];
        foreach ($mysql->query("SELECT id_referencia, id_producto, cant_producto, precio_producto, cuando_facturar
                                  FROM detalle_por_facturar WHERE ruc_empresa LIKE $qBase AND id_referencia LIKE " . $mysql->quote($prefijo . '%') . " ORDER BY id_detalle_pf") as $l) {
            $lineas[(string) $l['id_referencia']][] = $l;
        }
        $idsProd = [];
        foreach ($lineas as $ls) { foreach ($ls as $l) { $idsProd[(int) $l['id_producto']] = true; } }
        $prodViejo = [];
        foreach (array_chunk(array_keys($idsProd), 1000) as $lote) {
            foreach ($mysql->query("SELECT id, codigo_producto, nombre_producto, tarifa_iva FROM productos_servicios WHERE id IN (" . implode(',', array_map('intval', $lote)) . ")") as $p) {
                $prodViejo[(int) $p['id']] = $p;
            }
        }
        $docTabla = $esRecibo ? 'encabezado_recibo' : 'encabezado_factura';
        $docFecha = $esRecibo ? 'fecha_recibo' : 'fecha_factura';
        $ultimoDoc = [];
        foreach ($mysql->query("SELECT id_cliente, MAX(DATE($docFecha)) f FROM $docTabla WHERE ruc_empresa LIKE $qBase GROUP BY id_cliente") as $d) {
            $ultimoDoc[(int) $d['id_cliente']] = (string) $d['f'];
        }

        // Aviso (no bloqueo, como en la carga masiva): el cliente ya tiene una suscripción viva creada en el
        // sistema nuevo (no migrada) → riesgo de facturarle dos veces.
        $res['clientes_con_suscripcion_previa'] = 0;
        $res['clientes_con_suscripcion_previa_muestra'] = [];
        $qPrevia = $pg->prepare("SELECT 1 FROM suscripciones s
                                  WHERE s.id_empresa = ? AND s.id_cliente = ? AND s.eliminado = false AND s.estado <> 'cancelado'
                                    AND NOT EXISTS (SELECT 1 FROM migracion_mysql_map m WHERE m.id_empresa = s.id_empresa
                                                     AND m.entidad IN ('suscripciones_fact', 'suscripciones_rec') AND m.id_destino = s.id)
                                  LIMIT 1");

        $suscService = new \App\Services\modulos\SuscripcionesService(
            new \App\repositories\modulos\SuscripcionesRepository(), new \App\Rules\modulos\SuscripcionesRules(), new \App\Services\LogSistemaService()
        );
        $hoy = date('Y-m-d');

        foreach ($programas as $pr) {
            $res['total']++;
            $old = (int) $pr['id_fp'];
            if (isset($done[(string) $old])) { $res['ya_migrados']++; continue; }

            // Líneas con periodicidad conocida ('03' = Una sola vez no tiene equivalente: se omite la línea).
            $ls = [];
            foreach ($lineas[$prefijo . $old] ?? [] as $l) {
                $cod = str_pad(trim((string) $l['cuando_facturar']), 2, '0', STR_PAD_LEFT);
                $per = $perPorCodigo[self::SUSC_PERIODICIDAD[$cod] ?? ''] ?? null;
                if ($per === null) { $res['lineas_una_vez']++; continue; }
                if ((float) $l['cant_producto'] <= 0) { continue; }
                $ls[] = $l + ['per' => $per];
            }
            if (!$ls) { $res['omitidos']++; $res['omitidos_sin_productos']++; continue; }

            $ult = $ultimoDoc[(int) $pr['id_cliente']] ?? null;
            if ($ult === null || $ult < self::SUSC_ULTIMO_DOC_DESDE) { $res['omitidos']++; $res['omitidos_antiguos']++; continue; }

            try {
                // Cliente y productos (se crean si faltan, como en el resto de la migración).
                $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $pr['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg);
                if (!$idCliente) { $res['omitidos']++; $res['omitidos_sin_productos']++; continue; }
                $qPrevia->execute([$idEmpresa, $idCliente]);
                if ($qPrevia->fetchColumn()) {
                    $res['clientes_con_suscripcion_previa']++;
                    if (count($res['clientes_con_suscripcion_previa_muestra']) < 8) {
                        $res['clientes_con_suscripcion_previa_muestra'][] = (string) ($pg->query("SELECT nombre FROM clientes WHERE id = " . (int) $idCliente)->fetchColumn() ?: $idCliente);
                    }
                }
                $per = $ls[0]['per'];
                $detalle = [];
                foreach ($ls as $i => $l) {
                    $pv = $prodViejo[(int) $l['id_producto']] ?? [];
                    $codIva = trim((string) ($pv['tarifa_iva'] ?? '0'));
                    $idProd = $this->resolverOCrearProducto($prodPorCod, $mapProd, (int) $l['id_producto'],
                        (string) ($pv['codigo_producto'] ?? ''), (string) ($pv['nombre_producto'] ?? ''), $codIva, $idEmpresa, $idUsuario, $pg);
                    $detalle[] = [
                        'id_producto'     => $idProd,
                        'descripcion'     => mb_substr(trim((string) ($pv['nombre_producto'] ?? '')) ?: 'ITEM', 0, 300),
                        'cantidad'        => (float) $l['cant_producto'],
                        'precio_unitario' => (float) $l['precio_producto'],
                        'id_tarifa_iva'   => $this->ivaIdPorCodigo($pg, $codIva),
                        'porcentaje_iva'  => (float) (self::IVA_PCT[$codIva] ?? 0),
                        'orden'           => $i,
                        'id_usuario'      => $idUsuario,
                    ];
                }

                // Próximo cobro: el periodo siguiente al último documento, nunca en el pasado.
                $prox = $suscService->calcularProximoCobro($ult, $per['meses'], strtoupper($per['codigo']));
                for ($guard = 0; $prox < $hoy && $guard < 2000; $guard++) {
                    $prox = $suscService->calcularProximoCobro($prox, $per['meses'], strtoupper($per['codigo']));
                }
                $inicio = self::fechaCorta($pr['fecha_agregado']) ?? $ult;

                // crear() abre y cierra su propia transacción (BaseRepository no anida): el mapa se graba
                // inmediatamente después para que una re-corrida no la duplique.
                $idSusc = $suscService->crear([
                    'id_empresa'       => $idEmpresa,
                    'id_usuario'       => $idUsuario,
                    'created_by'       => $idUsuario,
                    'id_cliente'       => $idCliente,
                    'id_periodicidad'  => $per['id'],
                    'fecha_inicio'     => $inicio,
                    'fecha_fin'        => null,
                    'proximo_cobro'    => $prox,
                    'forma_cobro'      => 'credito',
                    'estado'           => 'activo',
                    'tipo_comprobante' => $tipo,
                    'modalidad_cobro'  => 'anticipado',
                    'reconocimiento'   => 'inmediato',
                    'observaciones'    => 'Migrada del sistema anterior (' . ($esRecibo ? 'recibo' : 'factura') . ' programada N° ' . $old . ').',
                    'info_adicional'   => [],
                    'detalle'          => $detalle,
                ]);
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idSusc, ':cn' => $prefijo . $old, ':vin' => 'f', ':cb' => $idUsuario]);
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = "Programa $old: " . substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /**
     * Órdenes de servicio del sistema anterior (módulo "orden_mecanica") → módulo Car-Wash.
     *
     * Origen (todo enlazado por `codigo_unico` + ruc_empresa):
     *  - `encabezado_mecanica`: la orden (numero_orden correlativo por ruc_empresa, cliente, fecha/hora
     *    de recepción y entrega, persona a cargo del vehículo, próximo chequeo, estado EN ESPERA /
     *    EN TALLER / CERRADA).
     *  - `vehiculos` (viejo): UN registro por orden (snapshot) → se consolida por PLACA en `vehiculos`
     *    del sistema nuevo (get-or-create; la placa es única por empresa). Lo normal es que ya los haya
     *    creado la entidad "Vehículos" (migrarVehiculos), que trae además las placas sin orden válida.
     *  - `detalle_factura_mecanica`: servicios/productos (precio SIN IVA, subtotal neto de descuento,
     *    tarifa_iva = código SRI, bodega).
     *  - `observaciones_mecanica`: observaciones de entrada y demás notas → Info. Adicional.
     *  - `registros_facturados` (emitido_desde = 'orden_mecanica'): en qué Factura/Recibo se emitió
     *    cada orden (puede haber más de uno). Se enlaza con el documento YA migrado del sistema nuevo
     *    por serie + secuencial → pestaña Facturación (carwash_ordenes_documentos).
     *
     * NO mueve inventario: el kardex del sistema anterior se migra como dato en la entidad
     * "Inventario". Conviene migrar antes Clientes, Productos, Bodegas, Facturas y Recibos; si las
     * facturas/recibos se migran después, basta re-correr esta entidad: re-enlaza los documentos.
     *
     * Numeración: el viejo no tiene serie propia para la orden, solo un correlativo por RUC. Todas
     * las órdenes caen en UNA serie (la más usada en sus facturas, o la serie por defecto) con
     * secuencial = número de orden del viejo, para que el N° que conoce el cliente se conserve. Si
     * ese secuencial ya está ocupado (orden nativa o de otro establecimiento), se renumera al
     * siguiente libre por encima del número viejo más alto.
     */
    private function migrarCarwash(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'carwash', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [],
                'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0, 'renumerados' => 0, 'documentos_enlazados' => 0,
                'omitidos_motivo' => 'la orden del sistema anterior no tiene servicios ni productos'];

        $mapOrden    = $this->mapaDe($pg, $idEmpresa, 'carwash');
        $mapCliente  = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $mapProd     = $this->mapaDe($pg, $idEmpresa, 'productos');
        $mapBodega   = $this->mapaDe($pg, $idEmpresa, 'bodegas');
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $prodPorCod  = $this->productosPorCodigo($pg, $idEmpresa);
        $insMap      = $this->stmtMap($pg, 'carwash');
        $amb         = $this->ambienteEmpresa($pg, $idEmpresa);
        $conTablaDocs = (bool) $pg->query("SELECT to_regclass('public.carwash_ordenes_documentos') IS NOT NULL")->fetchColumn();

        // Vehículos del sistema nuevo por placa normalizada (incluye eliminados: la placa es única por empresa).
        $normPlaca = static fn($p): string => preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $p)));
        $vehPorPlaca = [];
        $qv = $pg->prepare("SELECT id, placa FROM vehiculos WHERE id_empresa = ? ORDER BY eliminado, id");
        $qv->execute([$idEmpresa]);
        foreach ($qv->fetchAll(PDO::FETCH_ASSOC) as $v) {
            $k = $normPlaca($v['placa']);
            if ($k !== '' && !isset($vehPorPlaca[$k])) { $vehPorPlaca[$k] = (int) $v['id']; }
        }

        // Serie de las órdenes: la más usada en el detalle (= serie de sus facturas), o la de defecto.
        $qBase = $mysql->quote($base . '%');
        $serieTop = (string) ($mysql->query("SELECT serie FROM detalle_factura_mecanica
                 WHERE ruc_empresa LIKE $qBase AND serie REGEXP '^[0-9]{3}-[0-9]{3}$'
                 GROUP BY serie ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn() ?: '');
        if ($serieTop !== '') {
            [$e, $p] = explode('-', $serieTop);
            $serie = [
                'establecimiento'    => $this->estabDestino ?? $e,
                'punto_emision'      => $p,
                'id_establecimiento' => $this->getEstablecimientoId($idEmpresa, $e, $idUsuario),
                'id_punto_emision'   => $this->getPuntoEmisionId($idEmpresa, $e, $p, $idUsuario),
            ];
        } else {
            $serie = $this->serieDefecto($idEmpresa, $idUsuario);
        }
        $idPunto = (int) $serie['id_punto_emision'];

        // ── Precargas del viejo (tablas por empresa; se leen una sola vez) ──
        $vehViejo = [];
        foreach ($mysql->query("SELECT codigo_unico, marca, placa, chasis, anio, propietario FROM vehiculos WHERE ruc_empresa LIKE $qBase") as $v) {
            $vehViejo[(string) $v['codigo_unico']] = $v;
        }
        $obsViejo = [];
        foreach ($mysql->query("SELECT codigo_unico, concepto, detalle FROM observaciones_mecanica WHERE ruc_empresa LIKE $qBase ORDER BY id_obs") as $o) {
            $obsViejo[(string) $o['codigo_unico']][] = $o;
        }
        $regViejo = [];
        foreach ($mysql->query("SELECT ruc_empresa, documento_generado, numero_orden, serie, numero_documento, total, fecha
                                  FROM registros_facturados
                                 WHERE emitido_desde = 'orden_mecanica' AND ruc_empresa LIKE $qBase ORDER BY fecha, id") as $r) {
            $regViejo[$r['ruc_empresa'] . '|' . (int) trim((string) $r['numero_orden'])][] = $r;
        }

        // ── Cabeceras ──
        $sql = "SELECT id_enc_mecanica, ruc_empresa, numero_orden, id_cliente, nombre_usuario, contacto_usuario, correo_usuario,
                       fecha_recepcion, hora_recepcion, fecha_entrega, hora_entrega, fecha_registro, codigo_unico,
                       proximo_chequeo, obs_prox_chequeo, estado
                  FROM encabezado_mecanica
                 WHERE ruc_empresa LIKE $qBase" . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql)
               . $this->clausulaFecha('fecha_recepcion', $desde, $hasta, $mysql) . " ORDER BY id_enc_mecanica";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $cabeceras = $mysql->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $maxNumViejo = 0;
        foreach ($cabeceras as $c) { $maxNumViejo = max($maxNumViejo, (int) $c['numero_orden']); }

        // ── Sentencias del sistema nuevo ──
        $insVeh = $pg->prepare("INSERT INTO vehiculos (id_empresa, id_usuario, marca, placa, chasis, anio, propietario, estado, id_cliente, eliminado, created_by, updated_by)
                                VALUES (?, ?, ?, ?, ?, ?, ?, 'activo', ?, false, ?, ?) RETURNING id");
        $insCab = $pg->prepare("INSERT INTO carwash_ordenes (id_empresa, id_establecimiento, id_punto_emision, establecimiento, punto_emision, secuencial, tipo_ambiente,
                                    numero_orden, id_vehiculo, id_cliente, id_bodega, placa, marca, modelo, fecha_ingreso, fecha_entrega, estado,
                                    observaciones, info_adicional, proxima_cita, subtotal, descuento, iva, total,
                                    tipo_documento, id_documento, numero_documento, created_at, updated_at, created_by, updated_by, eliminado)
                                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, CAST(? AS JSONB), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, false) RETURNING id");
        $insDet = $pg->prepare("INSERT INTO carwash_ordenes_detalle (id_orden, id_empresa, id_producto, tipo_linea, es_libre, descripcion, id_bodega,
                                    cantidad, precio_unitario, descuento, porcentaje_iva, valor_iva, total_linea, id_tarifa_iva, eliminado)
                                VALUES (?, ?, ?, ?, false, ?, ?, ?, ?, ?, ?, ?, ?, ?, false)");
        $qOcupado = $pg->prepare("SELECT o.id, o.placa, o.fecha_ingreso::date AS f,
                                         EXISTS (SELECT 1 FROM migracion_mysql_map m WHERE m.id_empresa = o.id_empresa AND m.entidad = 'carwash' AND m.id_destino = o.id) AS migrada
                                    FROM carwash_ordenes o
                                   WHERE o.id_empresa = ? AND o.id_punto_emision = ? AND o.secuencial = ? AND o.tipo_ambiente = ? AND o.eliminado = false LIMIT 1");
        $qFactura = $pg->prepare("SELECT id FROM ventas_cabecera WHERE id_empresa = ? AND establecimiento = ? AND punto_emision = ? AND secuencial = ? ORDER BY eliminado, id LIMIT 1");
        $qRecibo  = $pg->prepare("SELECT id FROM recibos_venta_cabecera WHERE id_empresa = ? AND establecimiento = ? AND punto_emision = ? AND secuencial = ? ORDER BY eliminado, id LIMIT 1");
        $delDocs  = $conTablaDocs ? $pg->prepare("DELETE FROM carwash_ordenes_documentos WHERE id_orden = ? AND origen = 'migracion'") : null;
        $insDoc   = $conTablaDocs ? $pg->prepare("INSERT INTO carwash_ordenes_documentos (id_empresa, id_orden, tipo_documento, id_documento, numero_documento, fecha_emision, total, origen, created_by, updated_by)
                                                   VALUES (?, ?, ?, ?, ?, ?, ?, 'migracion', ?, ?)") : null;
        $updDocCab = $pg->prepare("UPDATE carwash_ordenes SET tipo_documento = ?, id_documento = ?, numero_documento = ?, estado = 'facturado', tipo_ambiente = ? WHERE id = ? AND id_empresa = ?");

        // Documentos (Factura/Recibo) del viejo de una orden, resueltos contra el sistema nuevo.
        $documentosDe = function (array $c) use ($regViejo, $qFactura, $qRecibo, $idEmpresa): array {
            $out = [];
            foreach ($regViejo[$c['ruc_empresa'] . '|' . (int) $c['numero_orden']] ?? [] as $r) {
                $esFactura = stripos((string) $r['documento_generado'], 'fact') !== false;
                $partes = explode('-', trim((string) $r['serie']));
                $e = str_pad(preg_replace('/\D/', '', $partes[0] ?? '') ?: '001', 3, '0', STR_PAD_LEFT);
                $p = str_pad(preg_replace('/\D/', '', $partes[1] ?? '') ?: '001', 3, '0', STR_PAD_LEFT);
                $sec = str_pad(preg_replace('/\D/', '', (string) $r['numero_documento']), 9, '0', STR_PAD_LEFT);
                $q = $esFactura ? $qFactura : $qRecibo;
                $q->execute([$idEmpresa, $e, $p, $sec]);
                $idDoc = $q->fetchColumn();
                $out[] = [
                    'tipo'   => $esFactura ? 'FACTURA' : 'RECIBO',
                    'id'     => $idDoc !== false ? (int) $idDoc : null,
                    'numero' => "$e-$p-$sec",
                    'fecha'  => self::fechaCorta($r['fecha']) ? substr((string) $r['fecha'], 0, 19) : date('Y-m-d H:i:s'),
                    'total'  => (float) $r['total'],
                ];
            }
            return $out;
        };
        // Guarda el historial de documentos y enlaza el último en la cabecera.
        $enlazarDocs = function (int $idOrden, array $docs) use ($delDocs, $insDoc, $updDocCab, $idEmpresa, $idUsuario, $amb, &$res): void {
            if ($delDocs) { $delDocs->execute([$idOrden]); }
            foreach ($docs as $d) {
                if ($insDoc) { $insDoc->execute([$idEmpresa, $idOrden, $d['tipo'], $d['id'], $d['numero'], $d['fecha'], $d['total'], $idUsuario, $idUsuario]); }
                if ($d['id']) { $res['documentos_enlazados']++; }
            }
            if ($docs) {
                $ult = end($docs);
                $updDocCab->execute([$ult['tipo'], $ult['id'], $ult['numero'], $amb, $idOrden, $idEmpresa]);
            }
        };

        foreach (array_chunk($cabeceras, 300) as $lote) {
            // Detalle del lote + nombres/códigos de sus productos (el detalle viejo no trae nombre).
            $codigos = array_map(fn($c) => (string) $c['codigo_unico'], $lote);
            $detalles = [];
            $in = implode(',', array_map([$mysql, 'quote'], $codigos));
            foreach ($mysql->query("SELECT codigo_unico, id_producto, precio, cantidad, subtotal, descuento, id_bodega, tipo_produccion, tarifa_iva
                                      FROM detalle_factura_mecanica WHERE ruc_empresa LIKE $qBase AND codigo_unico IN ($in) ORDER BY id_detalle") as $d) {
                $detalles[(string) $d['codigo_unico']][] = $d;
            }
            $idsProd = [];
            foreach ($detalles as $ls) { foreach ($ls as $l) { $idsProd[(int) $l['id_producto']] = true; } }
            $prodViejo = [];
            if ($idsProd) {
                $inP = implode(',', array_map('intval', array_keys($idsProd)));
                foreach ($mysql->query("SELECT id, codigo_producto, nombre_producto, tipo_produccion, tarifa_iva FROM productos_servicios WHERE id IN ($inP)") as $p) {
                    $prodViejo[(int) $p['id']] = $p;
                }
            }

            foreach ($lote as $c) {
                $res['total']++;
                $old = (int) $c['id_enc_mecanica'];

                // Ya migrada: solo se re-enlazan sus documentos (por si Facturas/Recibos se migraron después).
                if (isset($mapOrden[(string) $old])) {
                    $res['ya_migrados']++;
                    try {
                        $pg->beginTransaction();
                        $docs = $documentosDe($c);
                        if ($docs) { $enlazarDocs($mapOrden[(string) $old], $docs); }
                        $pg->commit();
                    } catch (Throwable $ex) {
                        if ($pg->inTransaction()) { $pg->rollBack(); }
                    }
                    continue;
                }

                $lineas = $detalles[(string) $c['codigo_unico']] ?? [];
                if (!$lineas) { $res['omitidos']++; continue; }

                $vv = $vehViejo[(string) $c['codigo_unico']] ?? [];
                $placa = mb_substr(strtoupper(trim((string) ($vv['placa'] ?? ''))), 0, 20);
                if ($placa === '') { $placa = 'SIN-PLACA'; }
                $kPlaca = $normPlaca($placa);

                // Fechas.
                $fRec = self::fechaCorta($c['fecha_recepcion']) ?? self::fechaCorta($c['fecha_registro']) ?? date('Y-m-d');
                $hRec = preg_match('/^\d{2}:\d{2}(:\d{2})?$/', (string) $c['hora_recepcion']) ? substr((string) $c['hora_recepcion'], 0, 8) : '00:00:00';
                $fechaIngreso = $fRec . ' ' . (strlen($hRec) === 5 ? $hRec . ':00' : $hRec);
                $fEnt = self::fechaCorta($c['fecha_entrega']);
                $fechaEntrega = $fEnt ? $fEnt . ' ' . (preg_match('/^\d{2}:\d{2}:\d{2}$/', (string) $c['hora_entrega']) ? $c['hora_entrega'] : '00:00:00') : null;
                $creado = self::fechaCorta($c['fecha_registro']) ? substr((string) $c['fecha_registro'], 0, 19) : $fechaIngreso;

                // Número: secuencial = N° de orden del viejo; si está ocupado, se renumera. Se decide
                // ANTES de abrir la transacción (y de crear cliente/vehículo) para que un vínculo no
                // deje en caché ids de filas revertidas.
                $sec = str_pad((string) (int) $c['numero_orden'], 9, '0', STR_PAD_LEFT);
                $qOcupado->execute([$idEmpresa, $idPunto, $sec, $amb]);
                $ocup = $qOcupado->fetch(PDO::FETCH_ASSOC);
                if ($ocup) {
                    $mismaOrden = empty($ocup['migrada']) && $normPlaca($ocup['placa']) === $kPlaca && (string) $ocup['f'] === $fRec;
                    if ($mismaOrden) {
                        // Misma placa y fecha: es la misma orden registrada a mano → se vincula, no se duplica.
                        $this->marcarVinculado($res, $mapOrden, $pg, $idEmpresa, $old, (int) $ocup['id'], self::numeroDoc($serie, $sec), $idUsuario);
                        $mapOrden[(string) $old] = (int) $ocup['id'];
                        continue;
                    }
                    $qMax = $pg->prepare("SELECT COALESCE(MAX(NULLIF(regexp_replace(secuencial, '[^0-9]', '', 'g'), '')::bigint), 0)
                                            FROM carwash_ordenes WHERE id_empresa = ? AND id_punto_emision = ? AND tipo_ambiente = ?");
                    $qMax->execute([$idEmpresa, $idPunto, $amb]);
                    $sec = str_pad((string) (max((int) $qMax->fetchColumn(), $maxNumViejo) + 1), 9, '0', STR_PAD_LEFT);
                    $res['renumerados']++;
                }
                $numero = self::numeroDoc($serie, $sec);

                // Si la transacción falla, las cachés no deben quedarse con ids de filas revertidas.
                [$snapVeh, $snapCli, $snapProd] = [$vehPorPlaca, $cliPorIdent, $prodPorCod];
                try {
                    $pg->beginTransaction();

                    // Cliente (opcional en la orden).
                    $idCliente = (int) $c['id_cliente'] > 0
                        ? $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $c['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg)
                        : null;

                    // Vehículo: get-or-create por placa.
                    // Lo normal es que ya exista (entidad "Vehículos", que consolida por placa); si no, se
                    // crea con los datos de esta orden, sin los valores de relleno del formulario viejo.
                    if (!isset($vehPorPlaca[$kPlaca])) {
                        $vl = self::vehiculoLimpio($vv);
                        $pg->exec('SAVEPOINT sp_veh');
                        try {
                            $insVeh->execute([$idEmpresa, $idUsuario, $vl['marca'], $placa, $vl['chasis'], $vl['anio'],
                                $vl['propietario'], $idCliente, $idUsuario, $idUsuario]);
                            $vehPorPlaca[$kPlaca] = (int) $insVeh->fetchColumn();
                            $pg->exec('RELEASE SAVEPOINT sp_veh');
                        } catch (Throwable $e) {
                            $pg->exec('ROLLBACK TO SAVEPOINT sp_veh');
                            $q = $pg->prepare("SELECT id FROM vehiculos WHERE id_empresa = ? AND UPPER(placa) = ? LIMIT 1");
                            $q->execute([$idEmpresa, $placa]);
                            $idV = (int) $q->fetchColumn();
                            if (!$idV) { throw $e; }
                            $vehPorPlaca[$kPlaca] = $idV;
                        }
                    }
                    $idVehiculo = $vehPorPlaca[$kPlaca];

                    // Líneas y totales.
                    $filas = []; $sub = 0.0; $desc = 0.0; $iva = 0.0; $idBodegaCab = null;
                    foreach ($lineas as $l) {
                        $pv = $prodViejo[(int) $l['id_producto']] ?? [];
                        $codIva = trim((string) ($l['tarifa_iva'] ?? '')) !== '' ? trim((string) $l['tarifa_iva']) : trim((string) ($pv['tarifa_iva'] ?? '0'));
                        $idProd = $this->resolverOCrearProducto($prodPorCod, $mapProd, (int) $l['id_producto'],
                            (string) ($pv['codigo_producto'] ?? ''), (string) ($pv['nombre_producto'] ?? ''), $codIva, $idEmpresa, $idUsuario, $pg);
                        $pct  = (float) (self::IVA_PCT[$codIva] ?? 0);
                        $baseL = round((float) $l['subtotal'], 2);
                        $ivaL = round($baseL * $pct / 100, 2);
                        $idBod = $mapBodega[(string) (int) $l['id_bodega']] ?? null;
                        if ($idBodegaCab === null && $idBod) { $idBodegaCab = $idBod; }
                        $tp = trim((string) ($l['tipo_produccion'] ?: ($pv['tipo_produccion'] ?? '01')));
                        $filas[] = [$idProd, $tp === '02' ? 'servicio' : 'producto',
                            mb_substr(trim((string) ($pv['nombre_producto'] ?? '')) ?: 'ITEM', 0, 300), $idBod,
                            (float) $l['cantidad'], (float) $l['precio'], round((float) $l['descuento'], 2),
                            $pct, $ivaL, round($baseL + $ivaL, 2), $this->ivaIdPorCodigo($pg, $codIva)];
                        $sub += $baseL; $desc += (float) $l['descuento']; $iva += $ivaL;
                    }

                    // Info adicional: observaciones de la orden + persona a cargo del vehículo.
                    $info = [];
                    foreach ($obsViejo[(string) $c['codigo_unico']] ?? [] as $o) {
                        $val = trim(preg_replace('/\s+/u', ' ', (string) $o['detalle']));
                        if ($val !== '') { $info[] = ['nombre' => mb_substr(trim((string) $o['concepto']) ?: 'Observación', 0, 100), 'valor' => mb_substr($val, 0, 300)]; }
                    }
                    $contacto = trim((string) $c['nombre_usuario']);
                    if ($contacto !== '' && strcasecmp($contacto, 'Usuario final') !== 0) {
                        $tel = trim((string) $c['contacto_usuario']);
                        $info[] = ['nombre' => 'A cargo del vehículo', 'valor' => mb_substr($contacto . ($tel !== '' ? " · $tel" : ''), 0, 300)];
                    }
                    if (trim((string) $c['obs_prox_chequeo']) !== '') {
                        $info[] = ['nombre' => 'Próximo chequeo', 'valor' => mb_substr(trim((string) $c['obs_prox_chequeo']), 0, 300)];
                    }

                    $docs = $documentosDe($c);
                    $ult  = $docs ? end($docs) : null;
                    // CERRADA = la orden se terminó en el sistema anterior (con o sin documento enlazado).
                    $estado = ($ult || stripos((string) $c['estado'], 'CERRAD') !== false) ? 'facturado' : 'borrador';

                    $insCab->execute([
                        $idEmpresa, (int) $serie['id_establecimiento'], $idPunto, $serie['establecimiento'], $serie['punto_emision'], $sec, $amb,
                        $numero, $idVehiculo, $idCliente, $idBodegaCab, $placa, self::nz(mb_substr((string) ($vv['marca'] ?? ''), 0, 100)),
                        $fechaIngreso, $fechaEntrega, $estado,
                        'Migrado del sistema anterior (orden N° ' . (int) $c['numero_orden'] . ')',
                        $info ? json_encode($info, JSON_UNESCAPED_UNICODE) : null,
                        self::fechaCorta($c['proximo_chequeo']),
                        round($sub, 2), round($desc, 2), round($iva, 2), round($sub + $iva, 2),
                        $ult['tipo'] ?? null, $ult['id'] ?? null, $ult['numero'] ?? null,
                        $creado, $creado, $idUsuario, $idUsuario,
                    ]);
                    $idOrden = (int) $insCab->fetchColumn();

                    foreach ($filas as $f) {
                        $insDet->execute([$idOrden, $idEmpresa, $f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6], $f[7], $f[8], $f[9], $f[10]]);
                    }
                    if ($docs) { $enlazarDocs($idOrden, $docs); }

                    $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idOrden, ':cn' => $numero, ':vin' => 'f', ':cb' => $idUsuario]);
                    $pg->commit();
                    $mapOrden[(string) $old] = $idOrden;
                    $res['migrados']++;
                } catch (Throwable $ex) {
                    if ($pg->inTransaction()) { $pg->rollBack(); }
                    [$vehPorPlaca, $cliPorIdent, $prodPorCod] = [$snapVeh, $snapCli, $snapProd];
                    $res['errores']++;
                    if (empty($res['error_muestra'])) { $res['error_muestra'] = 'Orden ' . (int) $c['numero_orden'] . ': ' . substr($ex->getMessage(), 0, 180); }
                }
            }
        }
        return $res;
    }

    /**
     * Resuelve la cuenta contable de una línea vieja (id_cuenta) → id de plan_cuentas nuevo,
     * puenteando por código; si el código no existe en el plan nuevo, lo CREA. Null si no hay dato.
     *
     * $mysql (opcional): si la cuenta referenciada NO pertenece a la empresa (asientos manuales
     * viejos que apuntaban a cuentas de OTRA empresa, porque el id_cuenta era global), se busca su
     * código directamente en el plan viejo y se puentea por código a la empresa actual.
     */
    private function resolverOCrearCuenta(array &$mapCuenta, array &$cuentaPorCod, array $oldCuentas, int $oldId, int $idEmpresa, int $idUsuario, PDO $pg, ?PDO $mysql = null): ?int
    {
        if (isset($mapCuenta[$oldId])) { return $mapCuenta[$oldId]; }
        $info = $oldCuentas[$oldId] ?? null;
        // Cuenta de otra empresa (id_cuenta global): traer su código del plan viejo y puentear igual.
        if (!$info && $mysql) {
            static $ext = [];
            if (!array_key_exists($oldId, $ext)) {
                $q = $mysql->prepare("SELECT codigo_cuenta AS codigo, nombre_cuenta AS nombre, nivel_cuenta AS nivel FROM plan_cuentas WHERE id_cuenta = ? LIMIT 1");
                $q->execute([$oldId]);
                $ext[$oldId] = $q->fetch(PDO::FETCH_ASSOC) ?: null;
            }
            $info = $ext[$oldId];
        }
        if (!$info) { return null; }
        $cod = trim((string) $info['codigo']);
        if ($cod === '') { return null; }
        $cod = self::codigoCasa($cod); // reformatea al plan nuevo (nivel 3 a 1 dígito)
        if (isset($cuentaPorCod[$cod])) { return $mapCuenta[$oldId] = $cuentaPorCod[$cod]; }
        $nivel = (int) ($info['nivel'] ?: (substr_count($cod, '.') + 1));
        $usaSp = $pg->inTransaction();
        if ($usaSp) { $pg->exec('SAVEPOINT sp_cta'); }
        try {
            $ins = $pg->prepare("INSERT INTO plan_cuentas (id_empresa, id_usuario, codigo, nivel, nombre, status, created_by) VALUES (?, ?, ?, ?, ?, 1, ?) RETURNING id");
            $ins->execute([$idEmpresa, $idUsuario, $cod, $nivel, ((string) $info['nombre'] !== '' ? (string) $info['nombre'] : $cod), $idUsuario]);
            $id = (int) $ins->fetchColumn();
            if ($usaSp) { $pg->exec('RELEASE SAVEPOINT sp_cta'); }
        } catch (Throwable $e) {
            if ($usaSp) { $pg->exec('ROLLBACK TO SAVEPOINT sp_cta'); }
            $q = $pg->prepare("SELECT id FROM plan_cuentas WHERE id_empresa = ? AND codigo = ? LIMIT 1");
            $q->execute([$idEmpresa, $cod]);
            $id = (int) $q->fetchColumn();
            if (!$id) { throw $e; }
        }
        $cuentaPorCod[$cod] = $id;
        return $mapCuenta[$oldId] = $id;
    }

    /**
     * Ajusta un código de cuenta viejo al formato del plan NUEVO (de la casa): el nivel 3 usa 1
     * dígito, mientras el plan viejo lo trae con 2 (0X). Solo se reduce el 3er segmento cuando es 0X
     * (valor 1–9); si es >= 10 (no cabe en 1 dígito) se deja igual. Los demás segmentos no cambian.
     * Las cuentas de movimiento (las que usan los asientos) son todas de nivel 5, p. ej.
     * '3.1.01.01.001' -> '3.1.1.01.001'.
     */
    /** Igual que codigoCasa(), expuesto para reusar la MISMA conversión desde otros servicios. */
    public static function codigoCasaPublico(string $cod): string
    {
        return self::codigoCasa($cod);
    }

    private static function codigoCasa(string $cod): string
    {
        $s = explode('.', $cod);
        if (count($s) >= 3 && strlen($s[2]) === 2 && $s[2][0] === '0') {
            $s[2] = (string) (int) $s[2]; // '01'->'1', '09'->'9'
        }
        return implode('.', $s);
    }

    /**
     * Mapea el `tipo` del diario viejo (MAYÚSCULAS, p. ej. 'DIARIO', 'COMPRAS_SERVICIOS') al
     * vocabulario de `tipo_comprobante` del sistema nuevo (minúsculas: 'diario', 'compras', …),
     * para que el asiento migrado se reconozca/filtre igual que los nativos.
     */
    private static function tipoComprobanteCasa(?string $tipo): string
    {
        static $mapa = [
            'COMPRAS_SERVICIOS'   => 'compras',
            'VENTAS'              => 'ventas',
            'INGRESOS'            => 'ingresos',
            'EGRESOS'             => 'egresos',
            'RETENCIONES_COMPRAS' => 'retenciones_compras',
            'RETENCIONES_VENTAS'  => 'retenciones_ventas',
            'RECIBOS'             => 'ventas',
            'NC_VENTAS'           => 'ventas',
            'DIARIO'              => 'diario',
            'BALANCE_INICIAL'     => 'apertura',
            'ROL_PAGOS'           => 'nomina',
        ];
        $t = strtoupper(trim((string) $tipo));
        return $mapa[$t] ?? 'diario';
    }

    /**
     * Resuelve el documento nuevo al que pertenece un asiento del diario viejo, a partir de su
     * 'tipo' (COMPRAS_SERVICIOS, VENTAS, …) y su codigo_unico (prefijo de letras + id del documento
     * viejo, p. ej. 'COM375496'). Devuelve [tabla, idDocNuevo] o null si el tipo no lleva documento
     * (ROL_PAGOS/DIARIO/BALANCE_INICIAL) o el documento no está migrado. `$cache` acumula los mapas
     * por entidad para no recargarlos en cada llamada.
     *
     * @return array{0:string,1:int}|null
     */
    private function docDeDiario(PDO $pg, int $idEmpresa, string $tipo, string $codigoUnico, array &$cache): ?array
    {
        static $tipoDoc = [
            'COMPRAS_SERVICIOS'   => ['compras',            'compras_cabecera'],
            'VENTAS'              => ['facturas',           'ventas_cabecera'],
            'INGRESOS'            => ['ingresos',           'ingresos_cabecera'],
            'EGRESOS'             => ['egresos',            'egresos_cabecera'],
            'RETENCIONES_COMPRAS' => ['retenciones_compra', 'retencion_compra_cabecera'],
            'RETENCIONES_VENTAS'  => ['retenciones_venta',  'retencion_venta_cabecera'],
            'RECIBOS'             => ['recibos',            'recibos_venta_cabecera'],
            'NC_VENTAS'           => ['notas_credito',      'notas_credito_cabecera'],
        ];
        $tipo = strtoupper(trim($tipo));
        if (!isset($tipoDoc[$tipo])) { return null; }
        [$entidad, $tabla] = $tipoDoc[$tipo];
        $oldDoc = (int) preg_replace('/\D+/', '', $codigoUnico); // quita el prefijo de letras
        if ($oldDoc <= 0) { return null; }
        if (!isset($cache[$entidad])) { $cache[$entidad] = $this->mapaDe($pg, $idEmpresa, $entidad); }
        $idDocNuevo = $cache[$entidad][(string) $oldDoc] ?? null;
        return $idDocNuevo ? [$tabla, (int) $idDocNuevo] : null;
    }

    /**
     * Prepara/migra el PLAN DE CUENTAS viejo hacia la empresa nueva, con el formato de código de la
     * casa (codigoCasa). Reglas:
     *   - Si la cuenta (por su código de la casa) YA EXISTE en el plan nuevo: se reusa y se
     *     sobreescribe su NOMBRE con el del sistema viejo. No se duplica.
     *   - Si NO existe: se crea. Con `$crearSiempre=false` (uso interno desde Contabilidad) solo se
     *     crea si la empresa nueva no tenía plan, para no ensuciar uno ya armado; las faltantes se
     *     crean bajo demanda (resolverOCrearCuenta) cuando un asiento las referencia. Con
     *     `$crearSiempre=true` (entidad "Plan de cuentas", paso explícito del usuario) se crean todas.
     * Deja `$mapCuenta` (id_cuenta viejo → id nuevo) y `$cuentaPorCod` (código casa → id) listos.
     * Si se pasa `$res`, cuenta migradas/vinculadas/omitidas para el reporte del módulo.
     */
    private function migrarPlanCuentas(int $idEmpresa, int $idUsuario, PDO $pg, array $oldCuentas, array &$mapCuenta, array &$cuentaPorCod, bool $crearSiempre = false, ?array &$res = null): void
    {
        $nuevoVacio = ((int) $pg->query("SELECT COUNT(*) FROM plan_cuentas WHERE id_empresa = " . (int) $idEmpresa . " AND eliminado = false")->fetchColumn()) === 0;
        $ins    = $pg->prepare("INSERT INTO plan_cuentas (id_empresa, id_usuario, codigo, nivel, nombre, status, created_by) VALUES (?, ?, ?, ?, ?, 1, ?) RETURNING id");
        $updNom = $pg->prepare("UPDATE plan_cuentas SET nombre = ?, updated_at = now(), updated_by = ? WHERE id = ?");
        foreach ($oldCuentas as $oldId => $c) {
            if ($res !== null) { $res['total']++; }
            $cod = trim((string) $c['codigo']);
            if ($cod === '') { if ($res !== null) { $res['omitidos']++; } continue; }
            $house  = self::codigoCasa($cod);
            $nombre = ((string) $c['nombre'] !== '') ? (string) $c['nombre'] : $house;
            if (isset($cuentaPorCod[$house])) {
                // Ya existe en el nuevo: reusar y sobreescribir el nombre con el del viejo.
                $newId = (int) $cuentaPorCod[$house];
                $updNom->execute([$nombre, $idUsuario, $newId]);
                $mapCuenta[(int) $oldId] = $newId;
                if ($res !== null) {
                    $res['vinculados']++;
                    if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = $house . ' · ' . $nombre; }
                }
            } elseif ($crearSiempre || $nuevoVacio) {
                $nivel = (int) ($c['nivel'] ?: (substr_count($house, '.') + 1));
                $ins->execute([$idEmpresa, $idUsuario, $house, $nivel, $nombre, $idUsuario]);
                $newId = (int) $ins->fetchColumn();
                $cuentaPorCod[$house]    = $newId;
                $mapCuenta[(int) $oldId] = $newId;
                if ($res !== null) { $res['migrados']++; }
            } elseif ($res !== null) {
                $res['omitidos']++;
            }
        }
    }

    /**
     * Entidad "Plan de cuentas": migra el plan viejo como PASO PROPIO (prerequisito para importar la
     * configuración contable, que apunta a cuentas). A diferencia del uso interno desde Contabilidad,
     * aquí SÍ se crean las cuentas faltantes aunque la empresa ya tenga plan.
     */
    private function migrarPlanCuentasEntidad(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'plan_cuentas', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'cuenta sin código en el plan viejo', 'errores' => 0];

        // Plan nuevo actual (código de la casa → id) y plan viejo de la empresa.
        $cuentaPorCod = [];
        $qn = $pg->prepare("SELECT codigo, id FROM plan_cuentas WHERE id_empresa = ? AND eliminado = false");
        $qn->execute([$idEmpresa]);
        foreach ($qn->fetchAll(PDO::FETCH_ASSOC) as $r) { $cuentaPorCod[(string) $r['codigo']] = (int) $r['id']; }

        $oldCuentas = [];
        foreach ($mysql->query("SELECT id_cuenta, codigo_cuenta, nombre_cuenta, nivel_cuenta FROM plan_cuentas WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . " ORDER BY codigo_cuenta") as $r) {
            $oldCuentas[(int) $r['id_cuenta']] = ['codigo' => $r['codigo_cuenta'], 'nombre' => $r['nombre_cuenta'], 'nivel' => $r['nivel_cuenta']];
        }

        $mapCuenta = [];
        try {
            $this->migrarPlanCuentas($idEmpresa, $idUsuario, $pg, $oldCuentas, $mapCuenta, $cuentaPorCod, true, $res);
        } catch (Throwable $ex) {
            $res['errores']++;
            if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
        }
        return $res;
    }

    /** Migra la contabilidad histórica (encabezado_diario + detalle_diario_contable) → asientos, tal cual (modulo_origen='migracion'). */
    private function migrarContabilidad(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'contabilidad', 'total' => 0, 'migrados' => 0, 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'asiento roto en el diario viejo: sin detalle, o con líneas sin cuenta contable (id_cuenta 0)', 'errores' => 0];
        $done   = $this->idsMigrados($pg, $idEmpresa, 'contabilidad');
        $insMap = $this->stmtMap($pg,'contabilidad');

        // Plan de cuentas: código → id nuevo, y old id_cuenta → info (para puentear/crear)
        $cuentaPorCod = [];
        $qn = $pg->prepare("SELECT codigo, id FROM plan_cuentas WHERE id_empresa = ? AND eliminado = false");
        $qn->execute([$idEmpresa]);
        foreach ($qn->fetchAll(PDO::FETCH_ASSOC) as $r) { $cuentaPorCod[(string) $r['codigo']] = (int) $r['id']; }
        $oldCuentas = [];
        foreach ($mysql->query("SELECT id_cuenta, codigo_cuenta, nombre_cuenta, nivel_cuenta FROM plan_cuentas WHERE ruc_empresa LIKE " . $mysql->quote($base . '%')) as $r) {
            $oldCuentas[(int) $r['id_cuenta']] = ['codigo' => $r['codigo_cuenta'], 'nombre' => $r['nombre_cuenta'], 'nivel' => $r['nivel_cuenta']];
        }
        $mapCuenta = [];

        // Migrar/reconciliar el plan de cuentas viejo al formato de la casa ANTES de los asientos:
        // deja $mapCuenta y $cuentaPorCod listos (por código de la casa).
        $this->migrarPlanCuentas($idEmpresa, $idUsuario, $pg, $oldCuentas, $mapCuenta, $cuentaPorCod);

        // CRÍTICO: filtrar TAMBIÉN por ruc_empresa. El codigo_unico SÍ se repite entre empresas en la
        // base vieja (p.ej. 'FAC204315' existe en 2 contribuyentes), así que sin este filtro el detalle
        // de un asiento traería líneas de OTRA empresa y lo corrompería (líneas extra, descuadre, cuentas ajenas).
        $detStmt = $mysql->prepare("SELECT id_cuenta, debe, haber, detalle_item, id_cli_pro FROM detalle_diario_contable WHERE codigo_unico = :cu AND LEFT(ruc_empresa, 10) = :base");
        $insCab  = $pg->prepare("INSERT INTO asientos_contables_cabecera (id_empresa, fecha_asiento, tipo_comprobante, numero_comprobante, concepto, estado, modulo_origen, total_debe, total_haber, tipo_ambiente, created_by) VALUES (?, ?, ?, ?, ?, ?, 'migracion', ?, ?, ?, ?) RETURNING id");
        $insDet  = $pg->prepare("INSERT INTO asientos_contables_detalle (id_empresa, id_asiento, id_cuenta_contable, debe, haber, referencia_detalle, documento_referencia, id_entidad, tipo_entidad, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        // Terceros por línea (id_cli_pro viejo → id/tipo nuevo, según el tipo de asiento).
        $mapProvC = $this->mapaDe($pg, $idEmpresa, 'proveedores');
        $mapCliC  = $this->mapaDe($pg, $idEmpresa, 'clientes');

        // Mapa de la propia contabilidad (id_diario viejo → id asiento nuevo) y ajuste de ambiente,
        // para reconciliar / (re)enlazar en re-corridas sin re-insertar.
        $mapContab = $this->mapaDe($pg, $idEmpresa, 'contabilidad');
        // Reconcile COMPLETO (re-migrar): actualiza toda la cabecera y RECONSTRUYE el detalle, para que un
        // asiento editado en el viejo (fecha/valores/líneas) se corrija al volver a migrar. Antes solo se
        // actualizaba ambiente/estado/tipo, así que los editados quedaban con los datos de la 1ª migración.
        $updCabFull = $pg->prepare("UPDATE asientos_contables_cabecera SET fecha_asiento = ?, tipo_comprobante = ?, numero_comprobante = ?, concepto = ?, estado = ?, total_debe = ?, total_haber = ?, tipo_ambiente = ?, updated_at = now(), updated_by = ? WHERE id = ?");
        $delDet     = $pg->prepare("DELETE FROM asientos_contables_detalle WHERE id_asiento = ?");

        // Enlace documento ↔ asiento migrado. `docDeDiario()` resuelve el documento nuevo por el
        // 'tipo' del diario y el codigo_unico (prefijo+id viejo); aquí se setea
        // documento.id_asiento_contable + asiento.id_referencia_origen (1→1).
        $docMapCache  = [];
        $updDocStmts  = [];
        $updRefOrigen = $pg->prepare("UPDATE asientos_contables_cabecera SET id_referencia_origen = ? WHERE id = ? AND id_empresa = ?");
        // Vínculo REAL egreso/ingreso ↔ asiento del viejo: ingresos_egresos.codigo_contable = id_diario.
        // El codigo_unico del asiento ('EGR'/'ING' + id) NO siempre trae el id del documento (egresos
        // renumerados en el viejo: el egreso 14828 tiene el asiento 'EGR203157', que no existe o es de
        // otra empresa) y por él el asiento se migraba pero el egreso quedaba "sin asiento". Se usa
        // primero este vínculo y, para el resto de documentos, el codigo_unico (docDeDiario).
        $docPorDiario = [];   // id_diario → [entidad, id viejo del documento]
        $diarioPorDoc = [];   // 'egresos|id' → id_diario (para que el respaldo por código no pise el vínculo real)
        foreach ($mysql->query("SELECT id_ing_egr, codigo_contable, tipo_ing_egr FROM ingresos_egresos
                                 WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . " AND codigo_contable > 0") as $r) {
            $entDoc = strtoupper((string) $r['tipo_ing_egr']) === 'EGRESO' ? 'egresos' : 'ingresos';
            $docPorDiario[(int) $r['codigo_contable']] ??= [$entDoc, (int) $r['id_ing_egr']];
            $diarioPorDoc[$entDoc . '|' . (int) $r['id_ing_egr']] = (int) $r['codigo_contable'];
        }
        // Documento con asiento PROPIO del sistema nuevo (un migrado al que el sistema anterior no le
        // había hecho asiento y aquí se le generó): el asiento que llega ahora del viejo no lo reemplaza;
        // se cuenta en 'asientos_con_propio' para que se revise el posible duplicado en la contabilidad.
        $asientoPropioVivo = $pg->prepare("SELECT 1 FROM asientos_contables_cabecera WHERE id = ? AND id_empresa = ? AND eliminado = false AND estado <> 'anulado' AND COALESCE(modulo_origen, '') <> 'migracion'");
        $res['asientos_con_propio'] = 0;
        $res['asientos_con_propio_muestra'] = [];
        $enlazar = function (array $e, int $idAsiento) use (&$docMapCache, &$updDocStmts, &$res, $idEmpresa, $pg, $updRefOrigen, $docPorDiario, $diarioPorDoc, $asientoPropioVivo): void {
            $r = null;
            $idDiario = (int) $e['id_diario'];
            if (isset($docPorDiario[$idDiario])) {
                // Vínculo real: si el documento aún no está migrado, no se enlaza nada (ni por código).
                [$entDoc, $oldDoc] = $docPorDiario[$idDiario];
                if (!isset($docMapCache[$entDoc])) { $docMapCache[$entDoc] = $this->mapaDe($pg, $idEmpresa, $entDoc); }
                $idDoc = $docMapCache[$entDoc][(string) $oldDoc] ?? null;
                if (!$idDoc) { return; }
                $r = [$entDoc === 'egresos' ? 'egresos_cabecera' : 'ingresos_cabecera', (int) $idDoc];
            } else {
                $tipoE = strtoupper(trim((string) $e['tipo']));
                if ($tipoE === 'EGRESOS' || $tipoE === 'INGRESOS') {
                    // Respaldo por código solo si ese egreso/ingreso no tiene OTRO asiento propio.
                    $oldDoc = (int) preg_replace('/\D+/', '', (string) $e['codigo_unico']);
                    $propio = $diarioPorDoc[($tipoE === 'EGRESOS' ? 'egresos' : 'ingresos') . '|' . $oldDoc] ?? null;
                    if ($propio !== null && $propio !== $idDiario) { return; }
                }
            }
            $r ??= $this->docDeDiario($pg, $idEmpresa, (string) $e['tipo'], (string) $e['codigo_unico'], $docMapCache);
            if ($r === null) { return; }                                             // sin documento o documento no migrado
            [$tabla, $idDocNuevo] = $r;
            $actual = $pg->prepare("SELECT id_asiento_contable FROM $tabla WHERE id = ? AND id_empresa = ?");
            $actual->execute([$idDocNuevo, $idEmpresa]);
            $idActual = (int) $actual->fetchColumn();
            if ($idActual > 0 && $idActual !== $idAsiento) {
                $asientoPropioVivo->execute([$idActual, $idEmpresa]);
                if ($asientoPropioVivo->fetchColumn()) {
                    $res['asientos_con_propio']++;
                    if (count($res['asientos_con_propio_muestra']) < 10) {
                        $res['asientos_con_propio_muestra'][] = (string) $e['codigo_unico'];
                    }
                    return;
                }
            }
            if (!isset($updDocStmts[$tabla])) { $updDocStmts[$tabla] = $pg->prepare("UPDATE $tabla SET id_asiento_contable = ? WHERE id = ? AND id_empresa = ?"); }
            $updDocStmts[$tabla]->execute([$idAsiento, $idDocNuevo, $idEmpresa]);
            $updRefOrigen->execute([$idDocNuevo, $idAsiento, $idEmpresa]);
        };

        // Rango "Desde": además de los asientos FECHADOS desde ese día, trae los REGISTRADOS (o editados)
        // desde ese día aunque tengan fecha anterior. El sistema viejo sigue en uso y muchos asientos se
        // registran semanas después de su fecha (p. ej. egreso del 18-06 contabilizado el 15-07): filtrar
        // solo por fecha_asiento los dejaba fuera en una re-sincronización con "Desde" reciente.
        $fechaCl = $this->clausulaFechaConRegistro('fecha_asiento', 'fecha_registro', $desde, $hasta, $mysql);
        // Los asientos ELIMINADOS en el sistema viejo se marcan con estado='Anulado' → NO se migran.
        $sql = "SELECT id_diario, codigo_unico, fecha_asiento, concepto_general, estado, tipo, id_documento
                  FROM encabezado_diario WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . " AND codigo_unico <> '' AND LOWER(TRIM(estado)) <> 'anulado'" . $fechaCl . " ORDER BY id_diario";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($e = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $e['id_diario'];
            // Estado del asiento: los migrados se dan por posteados = 'contabilizado' (los anulados
            // ya se excluyeron arriba; se mantiene el mapeo por robustez).
            $est = (stripos((string) $e['estado'], 'anul') !== false) ? 'anulado' : 'contabilizado';
            $tcomp = self::tipoComprobanteCasa($e['tipo'] ?? null); // vocabulario del sistema nuevo
            // Tercero de las líneas según el tipo de asiento (id_cli_pro viejo → proveedor o cliente).
            $tipoTercero = in_array($tcomp, ['compras', 'egresos', 'retenciones_compras'], true) ? 'proveedor'
                         : (in_array($tcomp, ['ventas', 'ingresos', 'retenciones_ventas'], true) ? 'cliente' : null);

            $detStmt->execute([':cu' => (string) $e['codigo_unico'], ':base' => $base]);
            $dets = $detStmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$dets) { $res['omitidos']++; continue; } // encabezado sin detalle (huérfano)

            $idExist = isset($mapContab[(string) $old]) ? (int) $mapContab[(string) $old] : 0;

            try {
                $pg->beginTransaction();
                $lineas = [];
                $esIvaLinea = [];
                $td = 0.0;
                $th = 0.0;
                $sinCuenta = false;
                foreach ($dets as $d) {
                    $idc = $this->resolverOCrearCuenta($mapCuenta, $cuentaPorCod, $oldCuentas, (int) $d['id_cuenta'], $idEmpresa, $idUsuario, $pg, $mysql);
                    // Línea sin cuenta en el diario viejo (id_cuenta 0 o inexistente): el asiento está
                    // roto/incompleto en origen (a veces sin NINGUNA cuenta y descuadrado). No se puede
                    // migrar sin inventar datos → se OMITE entero (no es un error de la migración).
                    if (!$idc) { $sinCuenta = true; break; }
                    // referencia_detalle es varchar(500) (ver database/ensanchar_referencia_detalle.sql);
                    // truncado defensivo por si algún detalle superara ese límite.
                    $ref = self::nz($d['detalle_item']);
                    if ($ref !== null) { $ref = mb_substr((string) $ref, 0, 500); }
                    // Tercero (id_entidad/tipo_entidad) desde id_cli_pro, resuelto por el mapa según el tipo.
                    $idEnt = null; $tipEnt = null;
                    $cliPro = (int) ($d['id_cli_pro'] ?? 0);
                    if ($cliPro > 0 && $tipoTercero !== null) {
                        $idEnt = ($tipoTercero === 'proveedor' ? ($mapProvC[(string) $cliPro] ?? null) : ($mapCliC[(string) $cliPro] ?? null));
                        if ($idEnt) { $tipEnt = $tipoTercero; } else { $idEnt = null; }
                    }
                    // Un monto negativo pasa al otro lado: el viejo restaba la nota de crédito
                    // aplicada en un egreso/ingreso como DEBE -225 (caso EGR162380), y el Mayor la
                    // mostraba como un débito negativo. Debe -X ≡ Haber +X: el saldo no cambia.
                    [$lnDebe, $lnHaber] = self::montosSinNegativos((float) $d['debe'], (float) $d['haber']);
                    $lineas[] = [$idc, $lnDebe, $lnHaber, $ref, $idEnt, $tipEnt];
                    $esIvaLinea[] = self::esCuentaIvaCompras((string) ($oldCuentas[(int) $d['id_cuenta']]['nombre'] ?? ''));
                    $td += $lnDebe;
                    $th += $lnHaber;
                }
                if ($sinCuenta) {
                    $pg->rollBack();
                    $res['omitidos']++;
                    continue;
                }
                // El sistema viejo grabó algunos asientos de compra con el IVA multiplicado x1000
                // (caso COM377787: IVA 37303.20 por 37.30). Se corrige al importar, porque re-migrar
                // reconstruye el detalle y traería de vuelta el valor malo.
                if ($tcomp === 'compras') {
                    $corr = self::corregirIvaX1000($lineas, $esIvaLinea);
                    if ($corr !== null) {
                        $td = $corr['debe'];
                        $th = $corr['haber'];
                        $res['iva_x1000_corregidos'] = ($res['iva_x1000_corregidos'] ?? 0) + 1;
                        if (count($res['iva_x1000_muestra'] ?? []) < 10) {
                            $res['iva_x1000_muestra'][] = (string) $e['codigo_unico'] . ' (IVA ' . number_format($corr['iva_antes'], 2, '.', '') . ' → ' . number_format($corr['iva_despues'], 2, '.', '') . ')';
                        }
                    }
                }
                $fe   = substr((string) $e['fecha_asiento'], 0, 10);
                $conc = (self::nz($e['concepto_general']) !== null ? (string) $e['concepto_general'] : (string) $e['codigo_unico']);
                $amb  = $this->ambienteEmpresa($pg, $idEmpresa);
                // Número de comprobante del asiento nuevo. Los asientos de documentos traen un
                // codigo_unico legible (prefijo + id del documento viejo: FAC145065, EGR67320,
                // RETVEN65096) y se conserva. Los asientos MANUALES del viejo (DIARIO,
                // BALANCE_INICIAL) traen un token aleatorio de 20 caracteres
                // ('sJCe1fMeygv5Xdx8STC3') que en Mayores/Asientos no identifica nada: para esos
                // se arma TIPO-id_diario (DIARIO-682949, APERTURA-1234), que sí referencia al
                // asiento y permite ubicarlo en el sistema viejo. No usar el prefijo corto del
                // numerador nuevo ('DI-'): generarNumeroComprobante() toma el mayor 'DI-NNN' de
                // la empresa y seguiría contando desde el id viejo. El mapa de migración sigue
                // guardando el codigo_unico como clave natural (no cambia la deduplicación).
                // Mismo criterio que database/2026-10-06_asientos_migrados_numero_legible.sql.
                $numComp = preg_match('/^[A-Z]+\d+$/', (string) $e['codigo_unico'])
                    ? (string) $e['codigo_unico']
                    : mb_substr(strtoupper($tcomp) . '-' . $old, 0, 50);
                // Documento de referencia del asiento: el número legible (EEE-PPP-SSSSSSSSS) que trae
                // el concepto viejo; si no, el código de documento (id_documento). En egresos/ingresos
                // cada línea puede nombrar el suyo (ver documentoRefLinea()).
                $docRef = null;
                if (preg_match('/\d{3}-\d{3}-\d{6,}/', (string) $e['concepto_general'], $mmref)) {
                    $docRef = $mmref[0];
                } else {
                    $d0 = self::nz($e['id_documento']);
                    $docRef = ($d0 === '0') ? null : ($d0 !== null ? mb_substr($d0, 0, 100) : null);
                }
                if ($idExist) {
                    // Re-migrar: actualiza cabecera COMPLETA + reconstruye el detalle (corrige editados).
                    $updCabFull->execute([$fe, $tcomp, $numComp, $conc, $est, $td, $th, $amb, $idUsuario, $idExist]);
                    $delDet->execute([$idExist]);
                    $idAsiento = $idExist;
                } else {
                    $insCab->execute([$idEmpresa, $fe, $tcomp, $numComp, $conc, $est, $td, $th, $amb, $idUsuario]);
                    $idAsiento = (int) $insCab->fetchColumn();
                    $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idAsiento, ':cn' => (string) $e['codigo_unico'], ':vin' => 'f', ':cb' => $idUsuario]);
                }
                foreach ($lineas as $ln) {
                    $insDet->execute([$idEmpresa, $idAsiento, $ln[0], $ln[1], $ln[2], $ln[3], self::documentoRefLinea($tcomp, $ln[3], $docRef), $ln[4], $ln[5], $idUsuario]);
                }
                $enlazar($e, $idAsiento); // enlaza el documento nuevo con este asiento (id_asiento_contable)
                $pg->commit();
                $done[(string) $old] = true;
                if ($idExist) { $res['ya_migrados']++; } else { $res['migrados']++; }
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        // Cierre del ejercicio POR AÑO: salda las cuentas PIVOT (clase 7 = RESUMEN RESULTADOS)
        // contra la cuenta de Utilidad/Pérdida configurada en 'cierre_ejercicio'.
        $this->cerrarEjercicioMigrado($idEmpresa, $idUsuario, $pg, $res);
        return $res;
    }

    /** Cuenta de IVA en compras (crédito tributario): nombre con "IVA", sin ser de retención. */
    private static function esCuentaIvaCompras(string $nombre): bool
    {
        return stripos($nombre, 'IVA') !== false && stripos($nombre, 'RET') === false;
    }

    /**
     * Detecta y corrige un asiento de compra del sistema viejo con el IVA multiplicado x1000
     * (la base viene bien; la tarifa aparente sale en ~15000 % en vez de 15 %). Criterio:
     * IVA / (total - IVA) entre 40 y 160, es decir 5 %..15 % por 1000. Los descuadres que no
     * siguen ese patrón no se tocan (revisión manual).
     *
     * Corrige in situ: cada línea de IVA se divide para 1000 y la contrapartida (la línea
     * no-IVA con el importe total, normalmente Cuentas por pagar) baja en la misma diferencia,
     * así el asiento sigue cuadrado. Si no hay una contrapartida clara, no corrige nada.
     *
     * @param array $lineas     [[idCuenta, debe, haber, ...], ...] (se modifica por referencia)
     * @param bool[] $esIvaLinea misma posición que $lineas
     * @return array{debe:float, haber:float, iva_antes:float, iva_despues:float}|null  null = no aplica
     */
    /**
     * Debe/haber de una línea migrada sin montos negativos: el negativo de un lado se suma
     * positivo al otro (Debe -X ≡ Haber +X), así el saldo de la cuenta no cambia.
     *
     * @return array{0: float, 1: float} [debe, haber]
     */
    private static function montosSinNegativos(float $debe, float $haber): array
    {
        if ($debe < 0) { $haber += -$debe; $debe = 0.0; }
        if ($haber < 0) { $debe += -$haber; $haber = 0.0; }
        return [round($debe, 2), round($haber, 2)];
    }

    /**
     * Documento de referencia de una línea migrada. Un egreso/ingreso del viejo paga o cobra
     * varios documentos en un mismo asiento (factura 008, factura 007, NC 002 — EGR162380) y
     * cada línea nombra el suyo en el detalle: se toma de ahí. Si la línea no nombra ninguno
     * (la del banco) o el asiento es de otro tipo, queda el documento del asiento.
     * Mismo criterio que database/2026-12-13_asientos_migrados_negativos_doc_linea.sql.
     */
    private static function documentoRefLinea(string $tcomp, ?string $detalle, ?string $docAsiento): ?string
    {
        if (in_array($tcomp, ['egresos', 'ingresos'], true)
            && $detalle !== null
            && preg_match('/\d{3}-\d{3}-\d{6,}/', $detalle, $m)) {
            return mb_substr($m[0], 0, 100);
        }
        return $docAsiento;
    }

    private static function corregirIvaX1000(array &$lineas, array $esIvaLinea): ?array
    {
        $iva = 0.0; $td = 0.0; $th = 0.0;
        foreach ($lineas as $i => $ln) {
            $td += $ln[1];
            $th += $ln[2];
            if (!empty($esIvaLinea[$i])) { $iva += $ln[1] + $ln[2]; }
        }
        $total = round(max($td, $th), 2);
        $iva   = round($iva, 2);
        $base  = round($total - $iva, 2);
        if ($iva <= 0 || $base <= 0.01) return null;
        $ratio = $iva / $base;
        if ($ratio < 40 || $ratio > 160) return null;

        // Contrapartida: la línea no-IVA que lleva el importe total.
        $idxContra = null;
        foreach ($lineas as $i => $ln) {
            if (empty($esIvaLinea[$i]) && abs(($ln[1] + $ln[2]) - $total) < 0.005) { $idxContra = $i; break; }
        }
        if ($idxContra === null) return null;

        $ivaNuevo = 0.0;
        foreach ($lineas as $i => &$ln) {
            if (empty($esIvaLinea[$i])) continue;
            $ln[1] = round($ln[1] / 1000, 2);
            $ln[2] = round($ln[2] / 1000, 2);
            $ivaNuevo += $ln[1] + $ln[2];
        }
        unset($ln);
        $delta = round($iva - $ivaNuevo, 2);
        if ($lineas[$idxContra][1] > 0) { $lineas[$idxContra][1] = round($lineas[$idxContra][1] - $delta, 2); }
        else                            { $lineas[$idxContra][2] = round($lineas[$idxContra][2] - $delta, 2); }

        $td = 0.0; $th = 0.0;
        foreach ($lineas as $ln) { $td += $ln[1]; $th += $ln[2]; }
        return ['debe' => round($td, 2), 'haber' => round($th, 2), 'iva_antes' => $iva, 'iva_despues' => round($ivaNuevo, 2)];
    }

    /** Cuentas configuradas del tipo 'cierre_ejercicio': id de la cuenta de Utilidad y de Pérdida. */
    private function cuentasCierreConfig(int $idEmpresa, PDO $pg): array
    {
        $st = $pg->prepare(
            "SELECT at.codigo AS slot, ap.id_cuenta
               FROM asientos_tipo at
               JOIN asientos_programados ap
                 ON ap.id_asiento_tipo = at.id AND ap.id_empresa = ?
                AND ap.id_referencia = at.id
                AND (ap.tipo_referencia = 'asientos tipo' OR ap.tipo_referencia = at.tipo_asiento)
                AND ap.eliminado = false
              WHERE at.tipo_asiento = 'cierre_ejercicio' AND at.eliminado = false
                AND at.codigo IN ('UTILIDADEJERCICIOCIERRE', 'PERDIDAEJERCICIOCIERRE')"
        );
        $st->execute([$idEmpresa]);
        $r = ['utilidad' => null, 'perdida' => null];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $x) {
            $k = $x['slot'] === 'UTILIDADEJERCICIOCIERRE' ? 'utilidad' : 'perdida';
            $r[$k] = (int) $x['id_cuenta'];
        }
        return $r;
    }

    /**
     * Genera, por cada año fiscal, un asiento de cierre (fechado 31-dic) que salda las cuentas PIVOT
     * (clase 7, nivel 5) contra la cuenta de Utilidad (resultado positivo) o Pérdida (negativo)
     * configurada. IDEMPOTENTE: el saldo de clase 7 se calcula incluyendo cierres previos
     * (modulo_origen='migracion'), así al re-correr el neto es 0 y no duplica. El reset de
     * contabilidad borra estos cierres (son 'migracion') para regenerarlos.
     */
    private function cerrarEjercicioMigrado(int $idEmpresa, int $idUsuario, PDO $pg, array &$res): void
    {
        $ctas = $this->cuentasCierreConfig($idEmpresa, $pg);
        if (!$ctas['utilidad'] && !$ctas['perdida']) {
            $res['cierre_aviso'] = 'Cuentas de cierre (Utilidad/Pérdida) no configuradas en Configuración Contable: no se generó el cierre del ejercicio.';
            return;
        }

        // AÑOS QUE YA TRAEN SU CIERRE DEL SISTEMA VIEJO.
        // Si un asiento migrado (que no sea de este mismo generador) mueve la cuenta PIVOT,
        // significa que el sistema viejo YA cerró ese ejercicio: típicamente debita el
        // «Resumen de Resultados» y acredita el impuesto a la renta y la utilidad del
        // ejercicio en patrimonio. En esos años NO hay nada que cerrar: el saldo que queda
        // en la PIVOT es el contrapeso de las cuentas 4/5/6 —que siguen abiertas— y el
        // Balance ya lo usa en su cierre virtual (EstadosFinancierosService::getBalanceGeneral).
        // Generar un cierre encima interpretaba ese saldo deudor como pérdida e inventaba una
        // «Pérdida del ejercicio» inexistente, subvaluando el patrimonio en ese importe.
        $yaCerrados = [];
        $qc = $pg->prepare(
            "SELECT DISTINCT EXTRACT(YEAR FROM a.fecha_asiento)::int AS anio
               FROM asientos_contables_cabecera a
               JOIN asientos_contables_detalle d ON d.id_asiento = a.id AND d.eliminado = false
               JOIN plan_cuentas pc ON pc.id = d.id_cuenta_contable
              WHERE a.id_empresa = ? AND a.eliminado = false
                AND a.modulo_origen = 'migracion' AND a.tipo_comprobante <> 'cierre'
                AND pc.id_empresa = ? AND pc.codigo LIKE '7%' AND pc.nivel = '5'"
        );
        $qc->execute([$idEmpresa, $idEmpresa]);
        foreach ($qc->fetchAll(PDO::FETCH_COLUMN) as $a) { $yaCerrados[(int) $a] = true; }

        // Saldo de clase 7 (nivel 5) por año y cuenta. Se aplican los MISMOS filtros que usa
        // el Balance (EstadosFinancierosRepository::getSaldos): solo asientos 'contabilizado',
        // del ambiente activo y sobre cuentas vivas del plan. Sin esto el cierre sumaba
        // asientos que el Balance no ve —anular desde el módulo de Asientos deja
        // estado='anulado' pero eliminado=false— y trasladaba a patrimonio un importe distinto.
        $q = $pg->prepare(
            "SELECT EXTRACT(YEAR FROM a.fecha_asiento)::int AS anio, d.id_cuenta_contable AS idc,
                    ROUND(SUM(d.haber) - SUM(d.debe), 2) AS saldo
               FROM asientos_contables_cabecera a
               JOIN asientos_contables_detalle d ON d.id_asiento = a.id AND d.eliminado = false
               JOIN plan_cuentas pc ON pc.id = d.id_cuenta_contable
              WHERE a.id_empresa = ? AND a.eliminado = false
                AND a.estado = 'contabilizado'
                AND CAST(a.tipo_ambiente AS VARCHAR(1)) = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = ?)
                AND pc.id_empresa = ? AND pc.eliminado = false
                AND pc.codigo LIKE '7%' AND pc.nivel = '5'
              GROUP BY anio, d.id_cuenta_contable"
        );
        $q->execute([$idEmpresa, $idEmpresa, $idEmpresa]);
        $porAnio = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $x) {
            $s = (float) $x['saldo'];
            if ($s != 0.0) { $porAnio[(int) $x['anio']][(int) $x['idc']] = $s; }
        }
        if (!$porAnio) { return; }

        // El ejercicio en curso no se cierra: todavía está vivo.
        $anioActual = (int) date('Y');

        $amb    = $this->ambienteEmpresa($pg, $idEmpresa);
        $insCab = $pg->prepare("INSERT INTO asientos_contables_cabecera (id_empresa, fecha_asiento, tipo_comprobante, numero_comprobante, concepto, estado, modulo_origen, total_debe, total_haber, tipo_ambiente, created_by) VALUES (?, ?, 'cierre', ?, ?, 'contabilizado', 'migracion', ?, ?, ?, ?) RETURNING id");
        $insDet = $pg->prepare("INSERT INTO asientos_contables_detalle (id_empresa, id_asiento, id_cuenta_contable, debe, haber, referencia_detalle, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");

        ksort($porAnio);
        foreach ($porAnio as $anio => $cuentas) {
            if (isset($yaCerrados[$anio])) {
                $res['cierre_ya_migrado'] = ($res['cierre_ya_migrado'] ?? 0) + 1;
                continue;
            }
            if ($anio >= $anioActual) {
                $res['cierre_anio_en_curso'] = ($res['cierre_anio_en_curso'] ?? 0) + 1;
                continue;
            }
            $neto = round(array_sum($cuentas), 2);
            if ($neto == 0.0) { continue; }
            $ctaResultado = $neto > 0 ? $ctas['utilidad'] : $ctas['perdida'];
            if (!$ctaResultado) { $res['cierre_omitidos'] = ($res['cierre_omitidos'] ?? 0) + 1; continue; }

            try {
                $pg->beginTransaction();
                $lineas = []; $td = 0.0; $th = 0.0;
                foreach ($cuentas as $idc => $s) {          // reverso de cada cuenta clase-7
                    $debe = $s > 0 ? $s : 0.0;               // saldo crédito -> debitar para saldar
                    $haber = $s < 0 ? -$s : 0.0;             // saldo débito  -> acreditar
                    $lineas[] = [$idc, $debe, $haber]; $td += $debe; $th += $haber;
                }
                if ($neto > 0) { $lineas[] = [$ctaResultado, 0.0, $neto]; $th += $neto; }   // utilidad = crédito a patrimonio
                else           { $lineas[] = [$ctaResultado, -$neto, 0.0]; $td += -$neto; } // pérdida  = débito a patrimonio

                $insCab->execute([$idEmpresa, "$anio-12-31", "CIERRE-$anio", "Cierre del ejercicio $anio (migración)", round($td, 2), round($th, 2), $amb, $idUsuario]);
                $idAsiento = (int) $insCab->fetchColumn();
                foreach ($lineas as $ln) {
                    $insDet->execute([$idEmpresa, $idAsiento, $ln[0], round($ln[1], 2), round($ln[2], 2), "Cierre del ejercicio $anio", $idUsuario]);
                }
                $pg->commit();
                $res['cierres_generados'] = ($res['cierres_generados'] ?? 0) + 1;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
    }

    /**
     * Migra los pedidos (encabezado_pedido/detalle_pedido → pedidos_cabecera/pedidos_detalle).
     * El detalle viejo NO tiene precio (solo cantidad): el precio se toma del producto (precio_base) y el
     * IVA se deja en 0 (los pedidos no calculan impuesto en el sistema viejo). Requiere cliente.
     * tipo_ambiente se fija al de la empresa (el default '1' ocultaría los migrados en producción).
     */
    /**
     * Migra el catálogo de responsables de traslado/entrega del viejo (`responsable_traslado`, por
     * `ruc_empresa`) → `responsables_traslado` de la empresa, con mapa (old id → new id). Se relaciona
     * luego en pedidos (`id_responsable_entrega`) y consignaciones (`id_responsable_traslado`) vía
     * `getOrCreateResponsableTraslado` (mismo get-or-create por nombre). Idempotente.
     */
    private function migrarResponsablesTraslado(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $res = ['entidad' => 'responsables_traslado', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done   = $this->idsMigrados($pg, $idEmpresa, 'responsables_traslado');
        $insMap = $this->stmtMap($pg, 'responsables_traslado');
        $cache  = [];
        $q = "SELECT id, nombre FROM responsable_traslado WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . " AND status = 1 ORDER BY id";
        foreach ($mysql->query($q) as $r) {
            $res['total']++;
            $old = (int) $r['id'];
            if (isset($done[(string) $old])) { $res['ya_migrados']++; continue; }
            try {
                // get-or-create por nombre en la empresa (mismo criterio que getOrCreateResponsableTraslado).
                $nuevo = $this->getOrCreateResponsableTraslado($idEmpresa, $idUsuario, $old, $mysql, $pg, $cache);
                if (!$nuevo) { $res['omitidos']++; continue; }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $nuevo, ':cn' => mb_substr(trim((string) $r['nombre']), 0, 120), ':vin' => 'f', ':cb' => $idUsuario]);
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); }
            }
        }
        return $res;
    }

    private function migrarPedidos(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'pedidos', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'pedido sin cliente', 'errores' => 0, 'serie_omitida' => 0];

        $done        = $this->idsMigrados($pg, $idEmpresa, 'pedidos');
        $insMap      = $this->stmtMap($pg, 'pedidos');
        $mapCliente  = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $mapProd     = $this->mapaDe($pg, $idEmpresa, 'productos');
        $prodPorCod  = $this->productosPorCodigo($pg, $idEmpresa);
        $amb         = $this->ambienteEmpresa($pg, $idEmpresa);
        $respCache   = []; // responsable de entrega: usuario viejo (encabezado_pedido.responsable) → responsables_traslado

        // Precio por producto nuevo (precio_base): el detalle viejo no trae precio.
        $precioProd = [];
        foreach ($pg->query("SELECT id, COALESCE(precio_base, 0) pb FROM productos WHERE id_empresa = " . (int) $idEmpresa) as $p) { $precioProd[(int) $p['id']] = (float) $p['pb']; }

        // El viejo (encabezado_pedido) no guarda establecimiento/punto en el número, pero SÍ trae el
        // establecimiento real en ruc_empresa (13 díg.). Cada pedido se numera en el punto '001' de SU
        // propio establecimiento (o en el destino elegido) — así dos establecimientos con el mismo
        // numero_pedido NO chocan en uq_pedidos_secuencial (cada uno en su punto).
        // Detección de duplicado alineada con uq_pedidos_secuencial (id_empresa, id_punto_emision,
        // secuencial, tipo_ambiente): así se vincula al pedido que ya ocupa ese número en el punto en
        // vez de chocar con la constraint (el viejo numera por establecimiento y puede repetir).
        $buscar  = $pg->prepare("SELECT id FROM pedidos_cabecera WHERE id_empresa = :e AND id_punto_emision = :ipto AND secuencial = :sec AND tipo_ambiente = :amb ORDER BY eliminado, id LIMIT 1");
        $insCab  = $pg->prepare("INSERT INTO pedidos_cabecera (id_empresa, id_cliente, fecha_pedido, estado, observaciones, observaciones_internas, fecha_entrega, hora_inicial_entrega, hora_maxima_entrega, id_establecimiento, id_punto_emision, establecimiento, punto_emision, secuencial, tipo_ambiente, id_responsable_entrega, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id");
        $insDet  = $pg->prepare("INSERT INTO pedidos_detalle (id_pedido, id_producto, cantidad, precio_unitario, subtotal, iva, total) VALUES (?, ?, ?, ?, ?, 0, ?)");
        $detStmt = $mysql->prepare("SELECT id_producto, codigo_producto, producto, cantidad FROM detalle_pedido WHERE id_pedido = :id");
        // Reconcile (re-migrar): actualiza la cabecera (estado/entrega/observaciones) de los ya migrados
        // (solo los que insertó la migración, no los nativos) sin tener que "Eliminar migrados".
        $mapDest = [];
        $qmd = $pg->prepare("SELECT id_origen, id_destino, vinculado FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'pedidos'");
        $qmd->execute([$idEmpresa]);
        foreach ($qmd->fetchAll(PDO::FETCH_ASSOC) as $o) { $mapDest[(string) $o['id_origen']] = ['id' => (int) $o['id_destino'], 'vin' => (bool) $o['vinculado']]; }
        $updCab = $pg->prepare("UPDATE pedidos_cabecera SET estado = :est, fecha_entrega = :fent, hora_inicial_entrega = :hi, hora_maxima_entrega = :hm, observaciones = :obs, observaciones_internas = :obsi, id_responsable_entrega = COALESCE(:idresp, id_responsable_entrega), updated_at = now(), updated_by = :u WHERE id = :id");
        $updSerie = $pg->prepare("UPDATE pedidos_cabecera
                                     SET id_establecimiento = COALESCE(id_establecimiento, :iest),
                                         id_punto_emision   = COALESCE(id_punto_emision, :ipto),
                                         establecimiento    = COALESCE(NULLIF(establecimiento, ''), :est),
                                         punto_emision      = COALESCE(NULLIF(punto_emision, ''), :pto)
                                   WHERE id = :id AND id_punto_emision IS NULL");

        // Número de pedido más alto del viejo (para renumerar duplicados POR ENCIMA de todos y no pisar
        // a los pedidos que vienen con esos números — evita el efecto cascada al renumerar).
        $maxOldNumero = (int) $mysql->query("SELECT COALESCE(MAX(CAST(numero_pedido AS UNSIGNED)),0) FROM encabezado_pedido WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql))->fetchColumn();

        $sql = "SELECT id, ruc_empresa, numero_pedido, id_cliente, datecreated, fecha_entrega, hora_entrega_desde, hora_entrega_hasta, observaciones_cliente, observaciones_interna, status, responsable
                  FROM encabezado_pedido WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . $this->clausulaFecha('datecreated', $desde, $hasta, $mysql) . " ORDER BY id";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ep = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ep['id'];
            // status viejo → estado nuevo (confirmado por el usuario): 1=Pendiente, 2=Procesado, 3=Anulado.
            $est  = ['1' => 'Pendiente', '2' => 'Procesado', '3' => 'Anulado'][(string) $ep['status']] ?? 'Pendiente';
            $sec  = str_pad(preg_replace('/\D+/', '', (string) $ep['numero_pedido']), 9, '0', STR_PAD_LEFT);
            // Serie del pedido: su propio establecimiento (del ruc_empresa de 13 díg.), o el destino elegido.
            $estabPed = str_pad(substr(preg_replace('/\D/', '', (string) $ep['ruc_empresa']), 10, 3) ?: '001', 3, '0', STR_PAD_LEFT);
            $serie = $this->serieParaEstab($idEmpresa, $estabPed, $idUsuario);
            // Responsable de entrega: el viejo `responsable` es un id de `responsable_traslado` (catálogo de
            // repartidores de la empresa, p. ej. "Logística", "Jesús Rojas"). Se resuelve al responsable de
            // traslado migrado de ESA empresa (mismo helper que usa consignaciones), no a un usuario global.
            $idResp = $this->getOrCreateResponsableTraslado($idEmpresa, $idUsuario, (int) $ep['responsable'], $mysql, $pg, $respCache);
            if (isset($mapDest[(string) $old])) { // ya migrado: reconciliar estado + entrega (solo insertados)
                if (!$mapDest[(string) $old]['vin']) {
                    try { $updCab->execute([':est' => $est, ':fent' => self::fechaCorta($ep['fecha_entrega']), ':hi' => self::nz($ep['hora_entrega_desde']), ':hm' => self::nz($ep['hora_entrega_hasta']), ':obs' => self::nz($ep['observaciones_cliente']), ':obsi' => self::nz($ep['observaciones_interna']), ':idresp' => $idResp, ':u' => $idUsuario, ':id' => $mapDest[(string) $old]['id']]); }
                    catch (Throwable $ex) { $res['errores']++; if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); } }
                    // Completar la serie de los pedidos migrados antes de que se guardara. Va en su propio
                    // try: uq_pedidos_secuencial rechaza el UPDATE si otro pedido ya ocupa ese número en el
                    // punto (el viejo numera por establecimiento y puede repetir). Ese caso se cuenta y se
                    // reporta en vez de abortar la reconciliación del resto.
                    try { $updSerie->execute([':iest' => $serie['id_establecimiento'], ':ipto' => $serie['id_punto_emision'], ':est' => $serie['establecimiento'], ':pto' => $serie['punto_emision'], ':id' => $mapDest[(string) $old]['id']]); }
                    catch (Throwable $ex) { $res['serie_omitida']++; if (empty($res['serie_omitida_muestra'])) { $res['serie_omitida_muestra'] = self::numeroDoc($serie, $sec); } }
                }
                $res['ya_migrados']++; continue;
            }

            $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ep['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idCliente) { $res['omitidos']++; continue; }
            $fped = self::fechaCorta($ep['datecreated']);
            $fent = self::fechaCorta($ep['fecha_entrega']);

            try {
                $pg->beginTransaction();
                // Si el número del viejo ya está ocupado en el punto (numero_pedido repetido dentro del
                // mismo establecimiento = dato duplicado del viejo), se RENUMERA al siguiente libre para
                // NO perder el pedido (los pedidos son internos, no documentos SRI: renumerar es válido).
                $secFinal = $sec; $vin = false;
                $buscar->execute([':e' => $idEmpresa, ':ipto' => $serie['id_punto_emision'], ':sec' => $secFinal, ':amb' => $amb]);
                if ($buscar->fetchColumn() !== false) {
                    $secFinal = $this->siguienteSecuencialLibre($pg, $idEmpresa, (int) $serie['id_punto_emision'], (string) $amb, $maxOldNumero);
                    $res['renumerados'] = ($res['renumerados'] ?? 0) + 1;
                    if (count($res['renumerados_muestra'] ?? []) < 8) { $res['renumerados_muestra'][] = self::numeroDoc($serie, $sec) . ' → ' . self::numeroDoc($serie, $secFinal); }
                }
                // Red de seguridad: si aun así choca (imposible en un solo hilo), se OMITE sin abortar.
                $pg->exec('SAVEPOINT sp_ped');
                try {
                    $insCab->execute([$idEmpresa, $idCliente, $fped, $est, self::nz($ep['observaciones_cliente']), self::nz($ep['observaciones_interna']), $fent, self::nz($ep['hora_entrega_desde']), self::nz($ep['hora_entrega_hasta']), $serie['id_establecimiento'], $serie['id_punto_emision'], $serie['establecimiento'], $serie['punto_emision'], $secFinal, $amb, $idResp, $idUsuario]);
                    $idPed = (int) $insCab->fetchColumn(); $res['migrados']++;
                    $pg->exec('RELEASE SAVEPOINT sp_ped');
                } catch (Throwable $exI) {
                    $pg->exec('ROLLBACK TO SAVEPOINT sp_ped');
                    $res['serie_omitida']++;
                    if (empty($res['serie_omitida_muestra'])) { $res['serie_omitida_muestra'] = self::numeroDoc($serie, $secFinal); }
                    $pg->commit();
                    continue;
                }

                if (!$vin) { // no tocar el detalle de un pedido nativo enlazado
                    $detStmt->execute([':id' => $old]);
                    foreach ($detStmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
                        $idProd = $this->resolverOCrearProducto($prodPorCod, $mapProd, (int) $d['id_producto'], (string) $d['codigo_producto'], (string) $d['producto'], '0', $idEmpresa, $idUsuario, $pg);
                        if (!$idProd) { continue; }
                        $cant = (float) $d['cantidad'];
                        $pu   = $precioProd[$idProd] ?? 0.0;
                        $stl  = round($cant * $pu, 2);
                        $insDet->execute([$idPed, $idProd, $cant, $pu, $stl, $stl]);
                    }
                }
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idPed, ':cn' => (string) $ep['numero_pedido'], ':vin' => $vin ? 't' : 'f', ':cb' => $idUsuario]);
                $pg->commit(); $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /** Migra el kardex (tabla inventarios) → inventario_kardex, con saldo corrido por producto/bodega. */
    private function migrarInventario(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'inventario', 'total' => 0, 'migrados' => 0, 'ya_migrados' => 0, 'omitidos' => 0, 'omitidos_motivo' => 'movimientos en cero (no afectan el stock)', 'errores' => 0];
        $done       = $this->idsMigrados($pg, $idEmpresa, 'inventario');
        $mapProd    = $this->mapaDe($pg, $idEmpresa, 'productos');
        $prodPorCod = $this->productosPorCodigo($pg, $idEmpresa);
        $mapBod     = $this->mapaDe($pg, $idEmpresa, 'bodegas');
        $insMap     = $this->stmtMap($pg,'inventario');

        $bodDef = (int) $pg->query("SELECT id FROM bodegas WHERE id_empresa = " . (int) $idEmpresa . " AND eliminado = false ORDER BY id LIMIT 1")->fetchColumn();
        if ($bodDef <= 0) {
            throw new \RuntimeException('La empresa no tiene bodegas activas; cree una antes de migrar inventario.');
        }

        // Convención canónica del sistema (nativa): inventario_kardex.cantidad va CON SIGNO (entrada +,
        // salida −). El stock corriente = SUM(cantidad) directo — igual que getStockActual() y el reporte de
        // movimientos, que clasifican entrada/salida por el SIGNO de cantidad, no por tipo_movimiento.
        $qStock = $pg->prepare("SELECT COALESCE(SUM(cantidad), 0) FROM inventario_kardex WHERE id_empresa = ? AND id_producto = ? AND id_bodega = ? AND eliminado = false");
        // La unidad del kardex (id_medida) sale de la del producto (el listado usa k.id_medida sin fallback
        // al producto). Guard por si el esquema no tuviera la columna (el repo nativo también la verifica).
        $tieneMedida = (bool) $pg->query("SELECT 1 FROM information_schema.columns WHERE table_name = 'inventario_kardex' AND column_name = 'id_medida'")->fetchColumn();
        $medStmt = $pg->prepare("SELECT id_medida FROM productos WHERE id = ? LIMIT 1");
        $medCache = [];
        // referencia_tipo/referencia_id ahora son parámetros: los movimientos de consignación/retorno
        // migrados se ENLAZAN a su documento (CONSIGNACION_VENTA/RETORNO_CV); el resto queda 'migracion'.
        $ins = $pg->prepare($tieneMedida
            ? "INSERT INTO inventario_kardex (id_empresa, id_producto, id_bodega, id_medida, tipo_movimiento, referencia_tipo, referencia_id, fecha_movimiento, cantidad, costo_unitario, costo_total, stock_anterior, stock_posterior, numero_lote, fecha_caducidad, observaciones, tipo_ambiente, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id"
            : "INSERT INTO inventario_kardex (id_empresa, id_producto, id_bodega, tipo_movimiento, referencia_tipo, referencia_id, fecha_movimiento, cantidad, costo_unitario, costo_total, stock_anterior, stock_posterior, numero_lote, fecha_caducidad, observaciones, tipo_ambiente, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id");
        // El kardex migrado por sí solo no alimenta productos_bodegas (el reporte de Existencias/
        // Valorización lee de ahí, no del kardex): sin este upsert el stock migrado queda invisible
        // en esas dos pestañas aunque el Kardex sí lo muestre.
        $upsertStock = $pg->prepare("INSERT INTO productos_bodegas (id_empresa, id_producto, id_bodega, stock_actual, created_by, updated_by)
                VALUES (?, ?, ?, ?, ?, ?)
                ON CONFLICT (id_producto, id_bodega)
                DO UPDATE SET stock_actual = EXCLUDED.stock_actual, updated_by = EXCLUDED.updated_by,
                              updated_at = CURRENT_TIMESTAMP, eliminado = false");
        $invRepoMig    = new \App\repositories\modulos\InventarioRepository();
        $reconciliados = []; // producto/bodega de los movimientos ya migrados que el reconcile corrige
        // Enlace de los movimientos de consignación/retorno al documento migrado. El texto viejo
        // `referencia` trae el número ("Consignación en venta N: 4" / "Retorno consignación en venta N: 4");
        // ese número = clave_natural en el mapa (numero_consignacion de la ENTRADA / del DEVOL). El stock
        // NO cambia (ya sale del propio kardex): solo se enlaza referencia_tipo/id para trazabilidad y para
        // que el módulo de consignaciones reconozca la salida/entrada como suya (reversos, reportes).
        $mapConsigNum = [];
        $qcn = $pg->prepare("SELECT clave_natural, id_destino FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'consignaciones'");
        $qcn->execute([$idEmpresa]);
        foreach ($qcn->fetchAll(PDO::FETCH_ASSOC) as $m) { $mapConsigNum[(string) $m['clave_natural']] = (int) $m['id_destino']; }
        $mapRetNum = [];
        $qrn = $pg->prepare("SELECT clave_natural, id_destino FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'consignaciones_ret'");
        $qrn->execute([$idEmpresa]);
        foreach ($qrn->fetchAll(PDO::FETCH_ASSOC) as $m) { $mapRetNum[(string) $m['clave_natural']] = (int) $m['id_destino']; }
        // Clasifica la referencia vieja → [referencia_tipo, referencia_id]; ['migracion', null] si no aplica
        // o si el documento aún no está migrado (se enlaza al re-migrar Inventario, vía el reconcile).
        $clasificarRef = static function ($texto) use ($mapConsigNum, $mapRetNum): array {
            $t = (string) $texto;
            if (preg_match('/^\s*Consignaci.n en venta N[^0-9]*([0-9]+)/iu', $t, $m)) {
                $id = $mapConsigNum[$m[1]] ?? null;
                if ($id) { return ['CONSIGNACION_VENTA', $id]; }
            } elseif (preg_match('/^\s*Retorno consignaci.n en venta N[^0-9]*([0-9]+)/iu', $t, $m)) {
                $id = $mapRetNum[$m[1]] ?? null;
                if ($id) { return ['RETORNO_CV', $id]; }
            }
            return ['migracion', null];
        };

        // Reconcile (re-migrar): en vez de saltar los ya migrados, actualiza su fecha_caducidad (y refresca
        // la unidad) y ENLAZA su referencia_tipo/id si corresponde. Así re-migrar CORRIGE la caducidad y el
        // enlace a consignación/retorno sin tener que "Eliminar migrados" primero (no degrada lo ya enlazado).
        $mapInv = $this->mapaDe($pg, $idEmpresa, 'inventario');
        // Reconcile actualiza también el SIGNO de cantidad (migraciones viejas la guardaban positiva en salidas):
        // re-migrar Inventario corrige el signo sin "Eliminar migrados". No toca stock_anterior/posterior (son
        // niveles absolutos, ya correctos) ni productos_bodegas.
        $updRec = $pg->prepare($tieneMedida
            ? "UPDATE inventario_kardex SET cantidad = :cant, fecha_caducidad = :cad, id_medida = COALESCE((SELECT id_medida FROM productos WHERE id = inventario_kardex.id_producto), id_medida), referencia_tipo = COALESCE(:rt, referencia_tipo), referencia_id = COALESCE(:rid, referencia_id), updated_at = now(), updated_by = :u WHERE id = :id RETURNING id_producto, id_bodega"
            : "UPDATE inventario_kardex SET cantidad = :cant, fecha_caducidad = :cad, referencia_tipo = COALESCE(:rt, referencia_tipo), referencia_id = COALESCE(:rid, referencia_id), updated_at = now(), updated_by = :u WHERE id = :id RETURNING id_producto, id_bodega");

        $sql = "SELECT id_inventario, id_producto, id_bodega, codigo_producto, nombre_producto, cantidad_entrada, cantidad_salida, costo_unitario, precio, operacion, fecha_registro, referencia, lote, fecha_vencimiento
                  FROM inventarios WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql)
               // "Desde" incluye también lo REGISTRADO desde ese día con fecha anterior (fecha_agregado): una
               // compra del 16-07 ingresada el 21-07 quedaba fuera de una re-sincronización "Desde 20-07" y el
               // saldo migrado quedaba corto (caso BAU-3084C de 1002282687001). Ver clausulaFechaConRegistro.
               . $this->clausulaFechaConRegistro('fecha_registro', 'fecha_agregado', $desde, $hasta, $mysql) . " ORDER BY fecha_registro, id_inventario";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($iv = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $iv['id_inventario'];
            // Ya migrado: reconciliar el SIGNO de cantidad, la fecha_caducidad (regla del cero) y el enlace
            // consignación/retorno, sin recomputar el stock. Si no clasifica, :rt/:rid van null y COALESCE
            // conserva lo existente.
            if (isset($mapInv[(string) $old])) {
                $cadR = self::caducidadODef($iv['fecha_vencimiento'], $iv['fecha_registro']);
                [$rtR, $ridR] = $clasificarRef($iv['referencia']);
                $entR  = strtoupper(trim((string) $iv['operacion'])) === 'ENTRADA';
                $magR  = $entR ? (float) $iv['cantidad_entrada'] : (float) $iv['cantidad_salida'];
                $cantR = $entR ? $magR : -$magR;
                try {
                    $updRec->execute([':cant' => $cantR, ':cad' => $cadR, ':rt' => ($rtR === 'migracion' ? null : $rtR), ':rid' => $ridR, ':u' => $idUsuario, ':id' => (int) $mapInv[(string) $old]]);
                    if ($pb = $updRec->fetch(PDO::FETCH_NUM)) {
                        $reconciliados[sprintf('%012d-%012d', $pb[0], $pb[1])] = [(int) $pb[0], (int) $pb[1]];
                    }
                }
                catch (Throwable $ex) { $res['errores']++; if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); } }
                $res['ya_migrados']++;
                continue;
            }

            $esEntrada = strtoupper(trim((string) $iv['operacion'])) === 'ENTRADA';
            $cant = $esEntrada ? (float) $iv['cantidad_entrada'] : (float) $iv['cantidad_salida'];
            if ($cant <= 0) { $res['omitidos']++; continue; } // movimiento en cero: ruido, no afecta stock

            try {
                $pg->beginTransaction();
                $idProd = $this->resolverOCrearProducto($prodPorCod, $mapProd, (int) $iv['id_producto'], (string) $iv['codigo_producto'], (string) $iv['nombre_producto'], '0', $idEmpresa, $idUsuario, $pg);
                $idBod  = $mapBod[(string) (int) $iv['id_bodega']] ?? $bodDef;
                $cu     = (float) ($iv['costo_unitario'] ?: $iv['precio']);

                // Saldo de partida leído del kardex BAJO candado en cada movimiento (CLAUDE.md §8), con
                // el mismo cálculo que el resto del sistema. Antes se arrastraba en memoria toda la
                // corrida (y sumando todos los ambientes): una venta hecha mientras corría una
                // re-sincronización quedaba pisada en el saldo de bodega.
                $invRepoMig->lockStock($idProd, $idBod, $idEmpresa);
                $ant  = $invRepoMig->getStockActual($idProd, $idBod, $idEmpresa);
                $post = $esEntrada ? $ant + $cant : $ant - $cant;

                if (!array_key_exists($idProd, $medCache)) { $medStmt->execute([$idProd]); $medCache[$idProd] = ($medStmt->fetchColumn() ?: null); }
                $idMed = $medCache[$idProd];
                $movParams = [$idEmpresa, $idProd, $idBod];
                if ($tieneMedida) { $movParams[] = $idMed; }
                // Fecha de caducidad: vencimiento, o la fecha del movimiento si viene en cero (ningún ítem sin caducidad).
                $cad = self::caducidadODef($iv['fecha_vencimiento'], $iv['fecha_registro']);
                // Enlace al documento de consignación/retorno (o 'migracion' + null si no aplica).
                [$refTipo, $refId] = $clasificarRef($iv['referencia']);
                // cantidad CON SIGNO (entrada +, salida −); costo_total siempre positivo (magnitud), como el nativo.
                $cantSigned = $esEntrada ? $cant : -$cant;
                array_push($movParams, $esEntrada ? 'entrada' : 'salida', $refTipo, $refId, substr((string) $iv['fecha_registro'], 0, 19), $cantSigned, $cu, $cant * $cu, $ant, $post, self::nz($iv['lote']), $cad, self::nz($iv['referencia']), $this->ambienteEmpresa($pg, $idEmpresa), $idUsuario);
                $ins->execute($movParams);
                $kid = (int) $ins->fetchColumn();

                // Saldo = kardex ya con este movimiento (si es de otro ambiente, el saldo no cambia).
                $upsertStock->execute([$idEmpresa, $idProd, $idBod, $invRepoMig->getStockActual($idProd, $idBod, $idEmpresa), $idUsuario, $idUsuario]);

                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $kid, ':cn' => (string) $old, ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }

        // El reconcile cambia la cantidad (p. ej. el signo de salidas que migraciones viejas guardaron
        // en positivo) de movimientos ya migrados: su saldo de bodega se recalcula desde el kardex.
        if ($reconciliados) {
            $this->recalcularSaldosKardex($pg, $idEmpresa, $reconciliados, $idUsuario);
        }
        return $res;
    }

    /**
     * Migra el historial de "aprobar inventario" del viejo (aprobaciones_inventario, modulo='INVENTARIOS')
     * → inventario_cargas (+ detalle). SOLO REGISTRO: NO re-aplica al kardex (el kardex viejo `inventarios`
     * se migra aparte, entidad 'inventario') para no duplicar stock.
     *
     * Estado: status 1 → 'pendiente', 2 → 'aprobada', 3 → 'rechazada'.
     * Detalle: la tabla NO guarda líneas (vivían en el Excel `dir_documento`). Solo para las APROBADAS
     * (status 2) el detalle es recuperable: sus movimientos quedaron en `inventarios` con la misma
     * `referencia`. Las pendientes/rechazadas nunca llegaron al kardex → van solo cabecera (y así se evita
     * el choque cuando una rechazada y una aprobada comparten la referencia). Idempotente por el mapa.
     */
    private function migrarCargasInventario(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'cargas_inventario', 'total' => 0, 'migrados' => 0, 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done       = $this->idsMigrados($pg, $idEmpresa, 'cargas_inventario');
        $mapProd    = $this->mapaDe($pg, $idEmpresa, 'productos');
        $prodPorCod = $this->productosPorCodigo($pg, $idEmpresa);
        $mapBod     = $this->mapaDe($pg, $idEmpresa, 'bodegas');
        $insMap     = $this->stmtMap($pg, 'cargas_inventario');

        $bodDef = (int) $pg->query("SELECT id FROM bodegas WHERE id_empresa = " . (int) $idEmpresa . " AND eliminado = false ORDER BY id LIMIT 1")->fetchColumn();
        // Correlativo interno (numero) por empresa: arranca en el MAX actual (respeta cargas nativas).
        $numSig = (int) $pg->query("SELECT COALESCE(MAX(numero),0) FROM inventario_cargas WHERE id_empresa = " . (int) $idEmpresa)->fetchColumn();

        $insCab = $pg->prepare(
            "INSERT INTO inventario_cargas
                (id_empresa, numero, fecha, tipo_movimiento, observacion, estado, validada,
                 total_lineas, created_by, created_at, aprobada_por, aprobada_at, motivo_rechazo, eliminado)
             VALUES
                (:e, :num, :fecha, :tipo, :obs, :estado, true,
                 :total, :cb, :creado, :apr, :apr_at, :motivo, false)
             RETURNING id"
        );
        $insDet = $pg->prepare(
            "INSERT INTO inventario_cargas_detalle
                (id_carga, id_empresa, id_producto, id_bodega, cantidad, costo_unitario,
                 numero_lote, fecha_caducidad, nup, observacion, linea_valida, error_linea,
                 cod_producto_raw, cod_bodega_raw, created_by, created_at, eliminado)
             VALUES
                (:c, :e, :prod, :bod, :cant, :costo, :lote, :cad, NULL, NULL, true, NULL,
                 :codp, NULL, :cb, CURRENT_TIMESTAMP, false)"
        );
        // Detalle desde el kardex viejo por referencia (solo aprobadas).
        $detStmt = $mysql->prepare(
            "SELECT id_producto, id_bodega, codigo_producto, nombre_producto, cantidad_entrada, cantidad_salida,
                    costo_unitario, precio, operacion, lote, fecha_vencimiento
               FROM inventarios
              WHERE ruc_empresa LIKE :r AND TRIM(referencia) = :ref"
        );

        $estadoMap = [1 => 'pendiente', 2 => 'aprobada', 3 => 'rechazada'];

        $sql = "SELECT id, fecha_registro, fecha_aprobado, status, id_usuario, id_usuario_aprobado, referencia, dir_documento
                  FROM aprobaciones_inventario
                 WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . " AND modulo = 'INVENTARIOS'"
             . $this->clausulaFecha('fecha_registro', $desde, $hasta, $mysql)
             . " ORDER BY fecha_registro, id";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ap = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ap['id'];
            if (isset($done[(string) $old])) { $res['ya_migrados']++; continue; }

            $estado = $estadoMap[(int) $ap['status']] ?? 'pendiente';
            $ref    = trim((string) $ap['referencia']);

            // Detalle solo para aprobadas con referencia (las demás nunca tocaron el kardex).
            $lineas = [];
            $tipos  = [];
            if ($estado === 'aprobada' && $ref !== '') {
                $detStmt->execute([':r' => $base . '%', ':ref' => $ref]);
                foreach ($detStmt->fetchAll(PDO::FETCH_ASSOC) as $d) {
                    $esEnt = strtoupper(trim((string) $d['operacion'])) === 'ENTRADA';
                    $cant  = $esEnt ? (float) $d['cantidad_entrada'] : (float) $d['cantidad_salida'];
                    if ($cant <= 0) { continue; } // movimiento en cero: ruido
                    $lineas[] = $d;
                    $tipos[$esEnt ? 'entrada' : 'salida'] = true;
                }
            }
            // tipo_movimiento: por el kardex (entrada / salida / mixto=ajuste); heurística por referencia;
            // default 'entrada' (las cargas por Excel al inventario son entradas).
            if (count($tipos) > 1)              { $tipo = 'ajuste'; }
            elseif (isset($tipos['salida']))    { $tipo = 'salida'; }
            elseif (isset($tipos['entrada']))   { $tipo = 'entrada'; }
            elseif (stripos($ref, 'AJUSTE') !== false) { $tipo = 'ajuste'; }
            else                                { $tipo = 'entrada'; }

            $fApr = (self::fechaCorta($ap['fecha_aprobado']) !== null) ? substr((string) $ap['fecha_aprobado'], 0, 19) : null;
            $obs  = 'Migrado de aprobar inventario (sistema anterior). Archivo: ' . (self::nz($ap['dir_documento']) ?? '—')
                  . ' · Ref: ' . ($ref !== '' ? $ref : '—')
                  . ' · Usuario orig: ' . (int) $ap['id_usuario']
                  . ' · Aprobó orig: ' . (int) $ap['id_usuario_aprobado'];

            try {
                $pg->beginTransaction();
                $numSig++;
                $insCab->execute([
                    ':e'      => $idEmpresa,
                    ':num'    => $numSig,
                    ':fecha'  => substr((string) $ap['fecha_registro'], 0, 10),
                    ':tipo'   => $tipo,
                    ':obs'    => $obs,
                    ':estado' => $estado,
                    ':total'  => count($lineas),
                    ':cb'     => $idUsuario,
                    ':creado' => substr((string) $ap['fecha_registro'], 0, 19),
                    ':apr'    => ($estado === 'aprobada' ? $idUsuario : null),
                    ':apr_at' => ($estado === 'aprobada' ? $fApr : null),
                    ':motivo' => ($estado === 'rechazada' ? 'Rechazada en el sistema anterior' : null),
                ]);
                $idCarga = (int) $insCab->fetchColumn();

                foreach ($lineas as $d) {
                    $esEnt  = strtoupper(trim((string) $d['operacion'])) === 'ENTRADA';
                    $cant   = $esEnt ? (float) $d['cantidad_entrada'] : (float) $d['cantidad_salida'];
                    $idProd = $this->resolverOCrearProducto($prodPorCod, $mapProd, (int) $d['id_producto'], (string) $d['codigo_producto'], (string) $d['nombre_producto'], '0', $idEmpresa, $idUsuario, $pg);
                    $idBod  = $mapBod[(string) (int) $d['id_bodega']] ?? ($bodDef ?: null);
                    $cu     = (float) ($d['costo_unitario'] ?: $d['precio']);
                    $insDet->execute([
                        ':c'    => $idCarga,
                        ':e'    => $idEmpresa,
                        ':prod' => $idProd ?: null,
                        ':bod'  => $idBod ?: null,
                        ':cant' => $cant,
                        ':costo'=> $cu,
                        ':lote' => self::nz($d['lote']),
                        ':cad'  => self::caducidadODef($d['fecha_vencimiento'], $ap['fecha_registro']),
                        ':codp' => self::nz($d['codigo_producto']),
                        ':cb'   => $idUsuario,
                    ]);
                }

                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idCarga, ':cn' => ($ref !== '' ? mb_substr($ref, 0, 120) : (string) $old), ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /** get-or-create de una forma de cobro/pago por nombre. */
    private function getOrCreateFormaPago(int $idEmpresa, int $idUsuario, string $nombre, PDO $pg): int
    {
        $nombre = trim($nombre) !== '' ? trim($nombre) : 'Efectivo';
        $st = $pg->prepare("SELECT id FROM empresa_formas_pago WHERE id_empresa = ? AND nombre = ? LIMIT 1");
        $st->execute([$idEmpresa, $nombre]);
        $r = $st->fetchColumn();
        if ($r !== false) { return (int) $r; }
        $ins = $pg->prepare("INSERT INTO empresa_formas_pago (id_empresa, nombre, activo, tipo, aplica_en, created_by) VALUES (?, ?, true, 'EFECTIVO', 'AMBAS', ?) RETURNING id");
        $ins->execute([$idEmpresa, $nombre, $idUsuario]);
        return (int) $ins->fetchColumn();
    }

    /**
     * Concepto genérico (get-or-create por empresa) para los ingresos/egresos migrados que NO
     * están atados a una factura/compra ("otros conceptos"). Con esto la cabecera queda como
     * ingreso/egreso "por concepto" (tipo OTRO/GENERAL) y su detalle es de texto libre, evitando
     * que la vista pinte un documento clickeable con id nulo. $tipo = 'ingreso' | 'egreso'.
     */
    private function getOrCreateConceptoMigracion(int $idEmpresa, int $idUsuario, string $tipo, PDO $pg): int
    {
        static $cache = [];
        $key = $idEmpresa . '|' . $tipo;
        if (isset($cache[$key])) { return $cache[$key]; }

        $nombre = $tipo === 'ingreso' ? 'Otros ingresos (migración)' : 'Otros egresos (migración)';
        $sel = $pg->prepare("SELECT id FROM empresa_opciones_ingreso_egreso WHERE id_empresa = :e AND nombre = :n AND eliminado = false LIMIT 1");
        $sel->execute([':e' => $idEmpresa, ':n' => $nombre]);
        $id = $sel->fetchColumn();
        if ($id !== false) { return $cache[$key] = (int) $id; }

        // PDO+pgsql: los boolean se pasan como literal 'true'/'false' (no false de PHP).
        $ins = $pg->prepare("INSERT INTO empresa_opciones_ingreso_egreso (id_empresa, nombre, aplica_ingresos, aplica_egresos, comportamiento, estado, created_by) VALUES (:e, :n, :ai, :ae, 'GENERAL', 'ACTIVO', :u) RETURNING id");
        $ins->execute([
            ':e'  => $idEmpresa,
            ':n'  => $nombre,
            ':ai' => $tipo === 'ingreso' ? 'true' : 'false',
            ':ae' => $tipo === 'egreso'  ? 'true' : 'false',
            ':u'  => $idUsuario,
        ]);
        return $cache[$key] = (int) $ins->fetchColumn();
    }

    /** Migra cobros (ingresos): cabecera + detalle (enlaza facturas por el mapa) + pagos (forma de cobro). */
    private function migrarIngresos(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'ingresos', 'total' => 0, 'migrados' => 0, 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0,
                'recibos_enlazados' => 0, 'recibos_sin_migrar' => 0];
        $done       = $this->idsMigrados($pg, $idEmpresa, 'ingresos');
        $mapFactura = $this->mapaDe($pg, $idEmpresa, 'facturas');
        $insMap     = $this->stmtMap($pg,'ingresos');

        // Cobros de RECIBOS de venta: el viejo los guarda con tipo_ing_egr 'CCXRC' y
        // codigo_documento_cv = 'RV' + id_encabezado_recibo (texto, no número). Se enlazan al recibo
        // migrado (tipo_documento 'RECIBO') para que su saldo en Recibos / Cuentas por cobrar se cruce.
        $mapRecibo = $this->mapaDe($pg, $idEmpresa, 'recibos');
        $reciboNuevo = []; // id nuevo → [id_cliente, número]
        $qr = $pg->prepare("SELECT id, id_cliente, establecimiento || '-' || punto_emision || '-' || secuencial AS numero FROM recibos_venta_cabecera WHERE id_empresa = ?");
        $qr->execute([$idEmpresa]);
        foreach ($qr->fetchAll(PDO::FETCH_ASSOC) as $r) { $reciboNuevo[(int) $r['id']] = $r; }
        // Documento que cobra una línea vieja: ['FACTURA', id viejo] | ['RECIBO', id viejo] | null (concepto).
        $docDeLinea = static function (array $d): ?array {
            $cv = trim((string) $d['codigo_documento_cv']);
            if (preg_match('/^RV(\d+)$/i', $cv, $m)) { return ['RECIBO', (int) $m[1]]; }
            if (ctype_digit($cv) && (int) $cv > 0) { return ['FACTURA', (int) $cv]; }
            return null;
        };

        // Formas de cobro: pre-crear desde el catálogo viejo (fuera de transacción) + una por defecto
        $formaCache = [];
        foreach ($mysql->query("SELECT id, descripcion FROM opciones_cobros_pagos WHERE ruc_empresa LIKE " . $mysql->quote($base . '%')) as $o) {
            $formaCache[(string) $o['id']] = $this->getOrCreateFormaPago($idEmpresa, $idUsuario, (string) $o['descripcion'], $pg);
        }
        $formaDef = $this->getOrCreateFormaPago($idEmpresa, $idUsuario, 'Efectivo', $pg);

        // PRE-CARGA por lote (evita ~3 round-trips al MySQL viejo por documento): detalle (con el cliente de
        // la factura referenciada vía LEFT JOIN) y formas de pago del RANGO completo, agrupados por documento.
        // "Desde" incluye lo registrado desde ese día aunque tenga fecha anterior (mismo criterio que el SELECT principal).
        $dateCl = $this->clausulaFechaConRegistro('ie.fecha_ing_egr', 'ie.fecha_agregado', $desde, $hasta, $mysql);
        $detByDoc = [];
        foreach ($mysql->query("SELECT d.codigo_documento AS cd, d.valor_ing_egr, d.detalle_ing_egr, d.codigo_documento_cv, ef.id_cliente AS fac_cliente
                                  FROM detalle_ingresos_egresos d
                                  JOIN ingresos_egresos ie ON ie.codigo_documento = d.codigo_documento
                                  LEFT JOIN encabezado_factura ef ON ef.id_encabezado_factura = d.codigo_documento_cv
                                 WHERE d.tipo_documento = 'INGRESO' AND ie.tipo_ing_egr = 'INGRESO' AND ie.ruc_empresa LIKE " . $mysql->quote($base . '%') . $dateCl) as $r) {
            $detByDoc[(string) $r['cd']][] = $r;
        }
        $formaByDoc = [];
        foreach ($mysql->query("SELECT f.codigo_documento AS cd, f.valor_forma_pago, f.codigo_forma_pago, f.id_cuenta, f.fecha_pago, f.fecha_entrega, f.estado_pago, f.cheque, f.detalle_pago
                                  FROM formas_pagos_ing_egr f
                                  JOIN ingresos_egresos ie ON ie.codigo_documento = f.codigo_documento
                                 WHERE f.tipo_documento = 'INGRESO' AND ie.tipo_ing_egr = 'INGRESO' AND ie.ruc_empresa LIKE " . $mysql->quote($base . '%') . $dateCl) as $r) {
            $formaByDoc[(string) $r['cd']][] = $r;
        }
        // Forma de cobro BANCARIA: cuando el pago viejo trae id_cuenta>0 (codigo_forma_pago='0'), enlaza a la
        // cuenta bancaria migrada (empresa_formas_pago tipo BANCO). Preferir el mapa; get-or-create de respaldo.
        $mapCuenta  = $this->mapaDe($pg, $idEmpresa, 'cuentas_bancarias'); // old id_cuenta -> forma
        $mapFormaP  = $this->mapaDe($pg, $idEmpresa, 'formas_pago');       // old opciones.id -> forma
        $ctaStmt    = $mysql->prepare("SELECT id_cuenta, id_banco, id_tipo_cuenta, numero_cuenta FROM cuentas_bancarias WHERE id_cuenta = :id LIMIT 1");
        $insMapCta  = $this->stmtMap($pg, 'cuentas_bancarias');
        $mapCliente  = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $mapIngreso  = $this->mapaDe($pg, $idEmpresa, 'ingresos'); // para reconciliar al re-correr
        $mapContab   = $this->mapaDe($pg, $idEmpresa, 'contabilidad'); // asiento ya migrado (id_diario viejo → id)
        $res['asientos_enlazados'] = 0;
        $res['asientos_anulados']  = 0;
        $updCab      = $pg->prepare("UPDATE ingresos_cabecera SET fecha_emision = ?, tipo_ingreso = ?, id_ingreso_concepto = ?, id_cliente = ?, monto_total = ?, observaciones = ?, estado = ?, recibo_de = ?, id_recibo_cliente = ?, tipo_ambiente = ?, updated_at = now(), updated_by = ? WHERE id = ?");
        $delDet      = $pg->prepare("DELETE FROM ingresos_detalle WHERE id_ingreso = ?");
        $delPag      = $pg->prepare("DELETE FROM ingresos_pagos WHERE id_ingreso = ?");
        // Re-correr la migración completa la serie de los ingresos migrados ANTES de que se guardara
        // (quedaron con establecimiento/punto/id_punto_emision en NULL). Solo toca los que la tienen
        // incompleta: nunca pisa una serie ya asignada.
        $updSerie    = $pg->prepare("UPDATE ingresos_cabecera
                                        SET id_establecimiento = COALESCE(id_establecimiento, ?),
                                            id_punto_emision   = COALESCE(id_punto_emision, ?),
                                            establecimiento    = COALESCE(NULLIF(establecimiento, ''), ?),
                                            punto_emision      = COALESCE(NULLIF(punto_emision, ''), ?),
                                            numero_ingreso     = ?,
                                            updated_at = now(), updated_by = ?
                                      WHERE id = ?
                                        AND (id_punto_emision IS NULL
                                             OR establecimiento IS NULL OR establecimiento = ''
                                             OR punto_emision   IS NULL OR punto_emision   = '')");
        // Conciliación bancaria: al re-migrar, borra los movimientos de banco (cheques cobrados) de los pagos viejos.
        $delCbm      = $pg->prepare("DELETE FROM control_bancario_movimientos WHERE origen_tipo = 'ingreso' AND origen_id IN (SELECT id FROM ingresos_pagos WHERE id_ingreso = ?)");

        // El viejo (ingresos_egresos) NO guarda establecimiento/punto: solo numero_ing_egr. La serie
        // se completa con la activa de la empresa (ver serieDefecto) para que el ingreso sea visible
        // al generador de secuenciales, que filtra por id_punto_emision.
        $serie   = $this->serieDefecto($idEmpresa, $idUsuario);
        $insCab  = $pg->prepare("INSERT INTO ingresos_cabecera (id_empresa, id_usuario, fecha_emision, id_establecimiento, id_punto_emision, establecimiento, punto_emision, secuencial, numero_ingreso, tipo_ingreso, id_ingreso_concepto, id_cliente, monto_total, observaciones, estado, recibo_de, id_recibo_cliente, tipo_ambiente, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id");
        $insDet  = $pg->prepare("INSERT INTO ingresos_detalle (id_ingreso, tipo_documento, id_referencia_documento, numero_documento, descripcion, monto_documento, monto_cobrado) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $insPago = $pg->prepare("INSERT INTO ingresos_pagos (id_ingreso, id_forma_cobro, monto, fecha_cobro, numero_cheque, tipo_operacion_bancaria) VALUES (?, ?, ?, ?, ?, ?) RETURNING id");
        // Cheque COBRADO en el viejo (estado_pago='PAGADO') → fila en control_bancario_movimientos con
        // fecha_banco = fecha_pago, para que afecte el saldo bancario (girado no afecta hasta cobrarse).
        $insCbm  = $pg->prepare("INSERT INTO control_bancario_movimientos (id_empresa, id_forma_pago, tipo_transaccion, cheque_direccion, numero_cheque, fecha_cheque, fecha_banco, origen_tipo, origen_id, eliminado, created_at, updated_at, created_by) VALUES (?, ?, 'CHEQUE', 'RECIBIDO', ?, ?, ?, 'ingreso', ?, false, now(), now(), ?)");

        $sql = "SELECT id_ing_egr, codigo_documento, numero_ing_egr, valor_ing_egr, fecha_ing_egr, detalle_adicional, estado, nombre_ing_egr, id_cli_pro, codigo_contable
                  FROM ingresos_egresos WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . " AND tipo_ing_egr = 'INGRESO'" . $this->clausulaFechaConRegistro('fecha_ing_egr', 'fecha_agregado', $desde, $hasta, $mysql) . " ORDER BY id_ing_egr";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ie = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ie['id_ing_egr'];
            $idIngExist = $mapIngreso[(string) $old] ?? null;
            $cod = (string) $ie['codigo_documento'];
            $sec = str_pad(preg_replace('/\D+/', '', (string) $ie['numero_ing_egr']), 9, '0', STR_PAD_LEFT);

            try {
                $pg->beginTransaction();
                $dets = $detByDoc[$cod] ?? [];

                // Cliente: desde la factura vieja referenciada (funciona aunque la factura no se haya migrado).
                // El id_cliente de la factura viene pre-cargado en el batch (LEFT JOIN encabezado_factura).
                // Si cobra un recibo, el cliente es el del recibo ya migrado.
                $idCliente = null;
                foreach ($dets as $d) {
                    $doc = $docDeLinea($d);
                    if ($doc === null) { continue; }
                    if ($doc[0] === 'RECIBO') {
                        $idRec = $mapRecibo[(string) $doc[1]] ?? null;
                        $idCliente = $idRec ? ((int) ($reciboNuevo[$idRec]['id_cliente'] ?? 0) ?: null) : null;
                        if ($idCliente) { break; }
                        continue;
                    }
                    $oldCli = (int) ($d['fac_cliente'] ?? 0);
                    if ($oldCli > 0) {
                        $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, $oldCli, $idEmpresa, $idUsuario, $mysql, $pg);
                        if ($idCliente) { break; }
                    }
                }

                // "Recibido de": texto libre siempre presente en el viejo (nombre_ing_egr).
                // Es la fuente que el listado prioriza (COALESCE(recibo_de, cliente.nombre, '—')).
                $reciboDe = self::nz($ie['nombre_ing_egr']);
                // Fallback de cliente por id_cli_pro (referencia directa del ingreso viejo) cuando
                // el ingreso no apunta a una factura. El "recibo de" enlaza al mismo cliente resuelto.
                if (!$idCliente && (int) $ie['id_cli_pro'] > 0) {
                    $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ie['id_cli_pro'], $idEmpresa, $idUsuario, $mysql, $pg) ?: null;
                }
                $idReciboCli = $idCliente;

                // Clasificación: ¿es de "otros conceptos"? (ninguna línea referencia una factura vieja).
                // Los de concepto se guardan como ingreso tipo OTRO + concepto genérico, con detalle de
                // texto libre (tipo_documento='OTRO'), para que la vista NO pinte un documento clickeable
                // con id nulo. Los que sí referencian factura quedan como FACTURA_VENTA (como antes).
                // Cobro de recibos (sin facturas) → RECIBO_VENTA, como lo registra el sistema nuevo; si
                // mezcla facturas y recibos queda FACTURA_VENTA (el cruce va por el tipo de cada línea).
                $tiposDoc = [];
                foreach ($dets as $d) { if ($doc = $docDeLinea($d)) { $tiposDoc[$doc[0]] = true; } }
                if (!$tiposDoc) {
                    $tipoIngreso = 'OTRO';
                    $idConcepto  = $this->getOrCreateConceptoMigracion($idEmpresa, $idUsuario, 'ingreso', $pg);
                } else {
                    $tipoIngreso = isset($tiposDoc['FACTURA']) ? 'FACTURA_VENTA' : 'RECIBO_VENTA';
                    $idConcepto  = null;
                }

                $fe  = substr((string) $ie['fecha_ing_egr'], 0, 10);
                $amb = $this->ambienteEmpresa($pg, $idEmpresa);
                // Igual que egresos: los ANULADOS del viejo se marcan 'anulado' para no contar como cobro.
                $estado = (stripos((string) $ie['estado'], 'anul') !== false) ? 'anulado' : 'registrado';
                if ($idIngExist) { // re-correr: reconciliar cabecera + reconstruir detalle/pagos
                    $idIng = (int) $idIngExist;
                    $updCab->execute([$fe, $tipoIngreso, $idConcepto, $idCliente, (float) $ie['valor_ing_egr'], self::nz($ie['detalle_adicional']), $estado, $reciboDe, $idReciboCli, $amb, $idUsuario, $idIng]);
                    $updSerie->execute([$serie['id_establecimiento'], $serie['id_punto_emision'], $serie['establecimiento'], $serie['punto_emision'], self::numeroDoc($serie, $sec), $idUsuario, $idIng]);
                    $delDet->execute([$idIng]);
                    $delCbm->execute([$idIng]); // antes de delPag: borra los movimientos de banco de los pagos viejos
                    $delPag->execute([$idIng]);
                    $res['ya_migrados']++;
                } else {
                    $insCab->execute([$idEmpresa, $idUsuario, $fe, $serie['id_establecimiento'], $serie['id_punto_emision'], $serie['establecimiento'], $serie['punto_emision'], $sec, self::numeroDoc($serie, $sec), $tipoIngreso, $idConcepto, $idCliente, (float) $ie['valor_ing_egr'], self::nz($ie['detalle_adicional']), $estado, $reciboDe, $idReciboCli, $amb, $idUsuario]);
                    $idIng = (int) $insCab->fetchColumn();
                    $res['migrados']++;
                }

                foreach ($dets as $d) {
                    $doc = $docDeLinea($d);
                    if ($doc !== null && $doc[0] === 'FACTURA') { // línea de documento: factura de venta
                        $tdoc   = 'FACTURA';
                        $idRef  = $mapFactura[(string) $doc[1]] ?? null;
                        $numDoc = (preg_match('/(\d{1,3}-\d{1,3}-\d+)/', (string) $d['detalle_ing_egr'], $mnum) ? $mnum[1] : null);
                    } elseif ($doc !== null) { // línea de documento: recibo de venta
                        $tdoc   = 'RECIBO';
                        $idRef  = $mapRecibo[(string) $doc[1]] ?? null;
                        $numDoc = $idRef ? ($reciboNuevo[$idRef]['numero'] ?? null) : null;
                        if (!$numDoc && preg_match('/(\d{1,3}-\d{1,3}-\d+)/', (string) $d['detalle_ing_egr'], $mnum)) { $numDoc = $mnum[1]; }
                        $res[$idRef ? 'recibos_enlazados' : 'recibos_sin_migrar']++;
                    } else { // línea de concepto: texto libre, sin documento clickeable
                        $tdoc   = 'OTRO';
                        $idRef  = null;
                        $numDoc = null;
                    }
                    $insDet->execute([$idIng, $tdoc, $idRef, $numDoc, self::nz($d['detalle_ing_egr']), (float) $d['valor_ing_egr'], (float) $d['valor_ing_egr']]);
                }

                foreach ($formaByDoc[$cod] ?? [] as $f) {
                    $idForma = $this->resolverFormaCobroPago((int) $f['id_cuenta'], (string) $f['codigo_forma_pago'], $idEmpresa, $idUsuario, $mapCuenta, $mapFormaP, $formaCache, $formaDef, $ctaStmt, $insMapCta, $mysql, $pg);
                    $numCheque = ((int) $f['cheque']) ?: null;
                    $insPago->execute([$idIng, $idForma, (float) $f['valor_forma_pago'], self::fechaCorta($f['fecha_pago']), $numCheque, self::tipoOperacionBancaria($f['detalle_pago'] ?? null, (int) $f['id_cuenta'], $f['cheque'] ?? null)]);
                    $idPago = (int) $insPago->fetchColumn();
                    // Cheque COBRADO (estado_pago='PAGADO') en cuenta bancaria → marca cobrado (afecta el saldo).
                    if ($numCheque !== null && (int) $f['id_cuenta'] > 0 && strtoupper(trim((string) ($f['estado_pago'] ?? ''))) === 'PAGADO') {
                        $fBanco = self::fechaCorta($f['fecha_pago']);
                        if ($fBanco !== null) {
                            $insCbm->execute([$idEmpresa, $idForma, (string) $numCheque, self::fechaCorta($f['fecha_entrega']) ?: $fBanco, $fBanco, $idPago, $idUsuario]);
                        }
                    }
                }

                if (!$idIngExist) {
                    $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idIng, ':cn' => (string) $ie['numero_ing_egr'], ':vin' => 'f', ':cb' => $idUsuario]);
                }
                // Su asiento, si la Contabilidad ya se migró antes que este cobro. Si llega ANULADO, su
                // asiento migrado (si quedó vivo) se anula en vez de enlazarse.
                if ($estado === 'anulado') {
                    if ($this->anularAsientoMigradoDeAnulado($pg, $idEmpresa, 'ingresos_cabecera', $idIng, $idUsuario)) { $res['asientos_anulados']++; }
                } elseif ($this->enlazarAsientoMigrado($pg, $idEmpresa, 'ingresos_cabecera', $idIng, (int) $ie['codigo_contable'], $mapContab)) { $res['asientos_enlazados']++; }
                $pg->commit();
                $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }

        // Cierre de recibos: el recibo migrado nace en BORRADOR (editable); si ya tiene un cobro
        // cruzado (no anulado) se pasa a EMITIDO, que es inmutable, para que no se pueda editar un
        // recibo que ya se cobró. Solo recibos que INSERTÓ la migración (los vinculados son nativos)
        // y solo los que siguen en borrador (no toca anulados ni facturados). Idempotente; cubre
        // también los migrados en corridas anteriores.
        $cerrar = $pg->prepare("UPDATE recibos_venta_cabecera r
                                   SET estado = 'emitido', updated_at = now(), updated_by = ?
                                 WHERE r.id_empresa = ? AND r.estado = 'borrador' AND r.eliminado = false
                                   AND EXISTS (SELECT 1 FROM migracion_mysql_map m
                                                WHERE m.id_empresa = r.id_empresa AND m.entidad = 'recibos'
                                                  AND m.id_destino = r.id AND m.vinculado = false)
                                   AND EXISTS (SELECT 1 FROM ingresos_detalle d
                                                 JOIN ingresos_cabecera c ON c.id = d.id_ingreso
                                                WHERE d.tipo_documento = 'RECIBO' AND d.id_referencia_documento = r.id
                                                  AND c.id_empresa = r.id_empresa AND c.estado <> 'anulado' AND c.eliminado = false)");
        $cerrar->execute([$idUsuario, $idEmpresa]);
        $res['recibos_cerrados'] = $cerrar->rowCount();
        return $res;
    }

    /** Migra pagos (egresos): cabecera + detalle (enlaza compras) + pagos (forma de pago). */
    private function migrarEgresos(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'egresos', 'total' => 0, 'migrados' => 0, 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0, 'pagos_liquidacion' => 0, 'pagos_liquidacion_sin_doc' => 0];
        $done      = $this->idsMigrados($pg, $idEmpresa, 'egresos');
        $mapCompra = $this->mapaDe($pg, $idEmpresa, 'compras');
        $insMap    = $this->stmtMap($pg,'egresos');

        // codigo_documento (string, viejo) → id compra nueva
        $compraPorCod = [];
        foreach ($mysql->query("SELECT id_encabezado_compra, codigo_documento FROM encabezado_compra WHERE ruc_empresa LIKE " . $mysql->quote($base . '%')) as $c) {
            $nid = $mapCompra[(string) (int) $c['id_encabezado_compra']] ?? null;
            if ($nid) { $compraPorCod[(string) $c['codigo_documento']] = $nid; }
        }

        // Formas de pago (mismo catálogo que cobros)
        $formaCache = [];
        foreach ($mysql->query("SELECT id, descripcion FROM opciones_cobros_pagos WHERE ruc_empresa LIKE " . $mysql->quote($base . '%')) as $o) {
            $formaCache[(string) $o['id']] = $this->getOrCreateFormaPago($idEmpresa, $idUsuario, (string) $o['descripcion'], $pg);
        }
        $formaDef = $this->getOrCreateFormaPago($idEmpresa, $idUsuario, 'Efectivo', $pg);

        // PRE-CARGA por lote (evita ~3 round-trips al MySQL viejo por documento): detalle + formas de pago del
        // RANGO, agrupados por documento; y el proveedor de la compra referenciada en un mapa (código → proveedor).
        // "Desde" incluye lo registrado desde ese día aunque tenga fecha anterior (mismo criterio que el SELECT principal).
        $dateCl = $this->clausulaFechaConRegistro('ie.fecha_ing_egr', 'ie.fecha_agregado', $desde, $hasta, $mysql);
        $detByDoc = [];
        foreach ($mysql->query("SELECT d.codigo_documento AS cd, d.valor_ing_egr, d.detalle_ing_egr, d.codigo_documento_cv
                                  FROM detalle_ingresos_egresos d
                                  JOIN ingresos_egresos ie ON ie.codigo_documento = d.codigo_documento
                                 WHERE d.tipo_documento = 'EGRESO' AND ie.tipo_ing_egr = 'EGRESO' AND ie.ruc_empresa LIKE " . $mysql->quote($base . '%') . $dateCl) as $r) {
            $detByDoc[(string) $r['cd']][] = $r;
        }
        $formaByDoc = [];
        foreach ($mysql->query("SELECT f.codigo_documento AS cd, f.valor_forma_pago, f.codigo_forma_pago, f.id_cuenta, f.fecha_pago, f.fecha_entrega, f.estado_pago, f.cheque, f.detalle_pago
                                  FROM formas_pagos_ing_egr f
                                  JOIN ingresos_egresos ie ON ie.codigo_documento = f.codigo_documento
                                 WHERE f.tipo_documento = 'EGRESO' AND ie.tipo_ing_egr = 'EGRESO' AND ie.ruc_empresa LIKE " . $mysql->quote($base . '%') . $dateCl) as $r) {
            $formaByDoc[(string) $r['cd']][] = $r;
        }
        $compProvByCod = []; // codigo_documento de la compra → id_proveedor (para el proveedor del egreso desde su compra)
        // Las LIQUIDACIONES de compra también viven en encabezado_compra (id_comprobante = 3) y el egreso
        // viejo las paga igual que a una factura (codigo_documento_cv = su codigo_documento). Pero
        // migrarCompras las EXCLUYE (van a liquidaciones_cabecera desde encabezado_liquidacion), así que
        // no están en el mapa de compras: el pago quedaba como COMPRA sin documento y la liquidación
        // seguía "pendiente de pago". Se guarda su número (15 dígitos) para enlazar el pago a ella.
        $liqNumPorCod = [];
        foreach ($mysql->query("SELECT codigo_documento, id_proveedor, id_comprobante, numero_documento FROM encabezado_compra WHERE ruc_empresa LIKE " . $mysql->quote($base . '%')) as $r) {
            $compProvByCod[(string) $r['codigo_documento']] = (int) $r['id_proveedor'];
            if ((int) $r['id_comprobante'] === 3) {
                $liqNumPorCod[(string) $r['codigo_documento']] = \App\Helpers\AbonosVentaSql::normalizarValor((string) $r['numero_documento']);
            }
        }
        // Liquidaciones del sistema nuevo (migradas o nativas) por número de 15 dígitos. Ante números
        // repetidos (p. ej. el mismo en pruebas y en producción) se prefiere el ambiente de la empresa y
        // luego el proveedor del egreso; si aun así queda más de una, no se enlaza (mejor sin enlace
        // que con uno equivocado). Misma regla que cruzarEgresosConLiquidaciones().
        $liqPorNum = [];
        $stLiq = $pg->prepare("SELECT id, id_proveedor, tipo_ambiente, COALESCE(establecimiento, '') || COALESCE(punto_emision, '') || COALESCE(secuencial, '') AS num FROM liquidaciones_cabecera WHERE id_empresa = ? AND eliminado = false");
        $stLiq->execute([$idEmpresa]);
        foreach ($stLiq->fetchAll(PDO::FETCH_ASSOC) as $l) { $liqPorNum[(string) $l['num']][] = $l; }
        $ambEmp = $this->ambienteEmpresa($pg, $idEmpresa);
        $liqDe = function (string $num, ?int $idProv) use ($liqPorNum, $ambEmp): ?int {
            $c = $liqPorNum[$num] ?? [];
            if (count($c) > 1) { $c = array_values(array_filter($c, fn($l) => (string) $l['tipo_ambiente'] === $ambEmp)); }
            if (count($c) > 1) { $c = array_values(array_filter($c, fn($l) => $idProv && (int) $l['id_proveedor'] === $idProv)); }
            return count($c) === 1 ? (int) $c[0]['id'] : null;
        };
        // Concepto/tipo del egreso viejo: ingresos_egresos.codigo_contable → opciones_ingresos_egresos.id
        // (descripción como "Sueldos", "Anticípo sueldos", "décimo tercero", "fondos de reserva"...).
        // Sirve para reconocer los egresos de NÓMINA y marcarlos como tipo ROL + sujeto EMPLEADO.
        $opcionById = [];
        foreach ($mysql->query("SELECT id, descripcion FROM opciones_ingresos_egresos WHERE ruc_empresa LIKE " . $mysql->quote($base . '%')) as $o) {
            $opcionById[(int) $o['id']] = (string) $o['descripcion'];
        }
        // Empleados ya migrados de esta empresa, indexados por nombre normalizado (tokens ordenados,
        // sin acentos) para enlazar id_empleado en los egresos de nómina por el nombre del "Pagado a".
        // Se descartan claves ambiguas (dos empleados con el mismo conjunto de nombres) para no enlazar mal.
        $empByTokens = []; $empAmbig = [];
        foreach ($pg->query("SELECT id, nombres_apellidos FROM empleados WHERE id_empresa = " . (int) $idEmpresa . " AND eliminado IS NOT TRUE") as $e) {
            $k = self::tokensNombre((string) $e['nombres_apellidos']);
            if ($k === '' || strpos($k, ' ') === false) { continue; } // requiere >= 2 tokens
            if (isset($empByTokens[$k]) && $empByTokens[$k] !== (int) $e['id']) { $empAmbig[$k] = true; continue; }
            $empByTokens[$k] = (int) $e['id'];
        }
        foreach (array_keys($empAmbig) as $k) { unset($empByTokens[$k]); }
        // Forma de pago BANCARIA por id_cuenta (ver ingresos): enlaza a la cuenta bancaria migrada.
        $mapCuenta = $this->mapaDe($pg, $idEmpresa, 'cuentas_bancarias');
        $mapFormaP = $this->mapaDe($pg, $idEmpresa, 'formas_pago');
        $ctaStmt   = $mysql->prepare("SELECT id_cuenta, id_banco, id_tipo_cuenta, numero_cuenta FROM cuentas_bancarias WHERE id_cuenta = :id LIMIT 1");
        $insMapCta = $this->stmtMap($pg, 'cuentas_bancarias');

        $mapProv     = $this->mapaDe($pg, $idEmpresa, 'proveedores');
        $provPorIdent = $this->proveedoresPorIdentificacion($pg, $idEmpresa);
        $mapEgreso   = $this->mapaDe($pg, $idEmpresa, 'egresos'); // para reconciliar al re-correr
        $mapContab   = $this->mapaDe($pg, $idEmpresa, 'contabilidad'); // asiento ya migrado (id_diario viejo → id)
        $res['asientos_enlazados'] = 0;
        $res['asientos_anulados']  = 0;
        $updCab      = $pg->prepare("UPDATE egresos_cabecera SET fecha_emision = ?, tipo_egreso = ?, tipo_sujeto = ?, id_egreso_concepto = ?, id_proveedor = ?, id_empleado = ?, monto_total = ?, observaciones = ?, estado = ?, beneficiario_nombre = ?, tipo_ambiente = ?, updated_at = now(), updated_by = ? WHERE id = ?");
        $delDet      = $pg->prepare("DELETE FROM egresos_detalle WHERE id_egreso = ?");
        $delPag      = $pg->prepare("DELETE FROM egresos_pagos WHERE id_egreso = ?");
        $delCbm      = $pg->prepare("DELETE FROM control_bancario_movimientos WHERE origen_tipo = 'egreso' AND origen_id IN (SELECT id FROM egresos_pagos WHERE id_egreso = ?)");

        // Igual que ingresos: el viejo no guarda establecimiento/punto, se completa con la serie activa
        // de la empresa (serieDefecto). egresos_cabecera no tiene columna id_establecimiento.
        $serie   = $this->serieDefecto($idEmpresa, $idUsuario);
        $insCab  = $pg->prepare("INSERT INTO egresos_cabecera (id_empresa, fecha_emision, id_punto_emision, establecimiento, punto_emision, numero_egreso, secuencial, tipo_egreso, tipo_sujeto, id_proveedor, id_empleado, id_egreso_concepto, monto_total, observaciones, estado, beneficiario_nombre, tipo_ambiente, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id");
        $updSerie = $pg->prepare("UPDATE egresos_cabecera
                                     SET id_punto_emision = COALESCE(id_punto_emision, ?),
                                         establecimiento  = COALESCE(NULLIF(establecimiento, ''), ?),
                                         punto_emision    = COALESCE(NULLIF(punto_emision, ''), ?),
                                         numero_egreso    = ?,
                                         updated_at = now(), updated_by = ?
                                   WHERE id = ?
                                     AND (id_punto_emision IS NULL
                                          OR establecimiento IS NULL OR establecimiento = ''
                                          OR punto_emision   IS NULL OR punto_emision   = '')");
        $insDet  = $pg->prepare("INSERT INTO egresos_detalle (id_egreso, tipo_documento, id_referencia_documento, numero_documento, descripcion, monto_documento, monto_pagado) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $insPago = $pg->prepare("INSERT INTO egresos_pagos (id_egreso, id_forma_pago, monto, fecha_cobro, numero_cheque, tipo_operacion_bancaria) VALUES (?, ?, ?, ?, ?, ?) RETURNING id");
        // Cheque COBRADO (estado_pago='PAGADO') → fila en control_bancario_movimientos (fecha_banco=fecha_pago)
        // para que el cheque emitido afecte el saldo bancario (girado no afecta hasta cobrarse).
        $insCbm  = $pg->prepare("INSERT INTO control_bancario_movimientos (id_empresa, id_forma_pago, tipo_transaccion, cheque_direccion, numero_cheque, fecha_cheque, fecha_banco, origen_tipo, origen_id, eliminado, created_at, updated_at, created_by) VALUES (?, ?, 'CHEQUE', 'EMITIDO', ?, ?, ?, 'egreso', ?, false, now(), now(), ?)");

        $sql = "SELECT id_ing_egr, codigo_documento, numero_ing_egr, valor_ing_egr, fecha_ing_egr, detalle_adicional, estado, nombre_ing_egr, id_cli_pro, codigo_contable
                  FROM ingresos_egresos WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . " AND tipo_ing_egr = 'EGRESO'" . $this->clausulaFechaConRegistro('fecha_ing_egr', 'fecha_agregado', $desde, $hasta, $mysql) . " ORDER BY id_ing_egr";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ie = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ie['id_ing_egr'];
            $idEgrExist = $mapEgreso[(string) $old] ?? null;
            $cod = (string) $ie['codigo_documento'];
            $sec = str_pad(preg_replace('/\D+/', '', (string) $ie['numero_ing_egr']), 9, '0', STR_PAD_LEFT);

            try {
                $pg->beginTransaction();
                $dets = $detByDoc[$cod] ?? [];

                // Proveedor: desde la compra vieja referenciada (funciona aunque la compra no se haya migrado).
                // El proveedor de la compra viene del mapa pre-cargado (codigo_documento → id_proveedor).
                $idProv = null;
                foreach ($dets as $d) {
                    $cdv = (string) $d['codigo_documento_cv'];
                    if ($cdv === '') { continue; }
                    $oldP = $compProvByCod[$cdv] ?? 0;
                    if ($oldP > 0) {
                        $idProv = $this->resolverOCrearProveedor($provPorIdent, $mapProv, $oldP, $idEmpresa, $idUsuario, $mysql, $pg);
                        if ($idProv) { break; }
                    }
                }
                // "Pagado a" de texto libre: siempre presente en el viejo (nombre_ing_egr). Se muestra en el
                // listado vía COALESCE(proveedor, empleado, beneficiario_nombre, 'N/A') cuando no hay proveedor.
                $benef = self::nz($ie['nombre_ing_egr']);

                // Clasificación: ¿es de "otros conceptos"? (ninguna línea referencia una compra vieja).
                // Los de concepto se guardan como egreso tipo GENERAL + concepto genérico, con detalle de
                // texto libre (tipo_documento='MANUAL'), para que la vista NO pinte un documento clickeable
                // con id nulo. Los que sí referencian compra quedan como COMPRA (como antes).
                // Una línea es de COMPRA solo si su codigo_documento_cv es una compra REAL (existe en
                // encabezado_compra de la empresa). Los pagos de ROL DE PAGO / QUINCENA traen un cv como
                // "ROL_PAGOS523" / "QUINCENA125" que NO es una compra: si se toma como tal, el egreso se
                // clasifica mal (COMPRA) y se engancha un proveedor equivocado por id_cli_pro.
                $esConcepto = true;
                foreach ($dets as $d) {
                    $cdv = (string) $d['codigo_documento_cv'];
                    if ($cdv !== '' && $cdv !== '0' && isset($compProvByCod[$cdv])) { $esConcepto = false; break; }
                }
                $tipoSujeto = 'PROVEEDOR';
                $idEmpleado = null;
                if ($esConcepto) {
                    // ¿Es NÓMINA? Señal más fuerte: alguna línea referencia un ROL DE PAGO / QUINCENA
                    // (cv "ROL_PAGOS###" / "QUINCENA###"). Si no, por el concepto viejo (codigo_contable →
                    // opciones_ingresos_egresos) y, en su defecto (los más antiguos), por el texto libre.
                    $esNomina = false;
                    foreach ($dets as $d) {
                        if (preg_match('/^(ROL[_ ]?PAGO|QUINCENA|NOMINA)/i', trim((string) $d['codigo_documento_cv']))) { $esNomina = true; break; }
                    }
                    if (!$esNomina) {
                        $concepto = $opcionById[(int) $ie['codigo_contable']] ?? '';
                        if ($concepto !== '') {
                            $esNomina = self::esTextoNomina($concepto);
                        } else {
                            $txt = (string) $ie['nombre_ing_egr'] . ' ' . self::nz($ie['detalle_adicional']);
                            foreach ($dets as $d) { $txt .= ' ' . (string) $d['detalle_ing_egr']; }
                            $esNomina = self::esTextoNomina($txt);
                        }
                    }
                    if ($esNomina) {
                        // Egreso de nómina: tipo ROL + sujeto EMPLEADO. Se intenta enlazar el empleado
                        // migrado por el nombre del "Pagado a" (match exacto de tokens); si no hay match
                        // confiable, id_empleado queda NULL y el nombre se conserva en beneficiario_nombre.
                        $tipoEgreso = 'ROL';
                        $tipoSujeto = 'EMPLEADO';
                        $idConcepto = null;
                        $kEmp = self::tokensNombre($benef);
                        $idEmpleado = ($kEmp !== '' && strpos($kEmp, ' ') !== false && isset($empByTokens[$kEmp])) ? $empByTokens[$kEmp] : null;
                    } else {
                        $tipoEgreso = 'GENERAL';
                        $idConcepto = $this->getOrCreateConceptoMigracion($idEmpresa, $idUsuario, 'egreso', $pg);
                    }
                    // NO enganchar proveedor por id_cli_pro en egresos de concepto (nómina / pagos a
                    // personas): en el viejo ese id NO es fiable (a veces cae en un proveedor AJENO con
                    // el mismo id → "otros nombres"). El "Pagado a" correcto es el texto libre
                    // nombre_ing_egr (beneficiario_nombre), que ya se muestra cuando id_proveedor es NULL.
                } else {
                    // Igual que el egreso nativo (su tipo = comportamiento del concepto): LIQUIDACION si todo
                    // lo que paga son liquidaciones de compra; COMPRA en cualquier otro caso.
                    $soloLiq = true;
                    foreach ($dets as $d) {
                        $cdv = (string) $d['codigo_documento_cv'];
                        if ($cdv !== '' && $cdv !== '0' && isset($compProvByCod[$cdv]) && !isset($liqNumPorCod[$cdv])) { $soloLiq = false; break; }
                    }
                    $tipoEgreso = $soloLiq ? 'LIQUIDACION' : 'COMPRA';
                    $idConcepto = null;
                    // Fallback SOLO para egresos de compra cuyo proveedor no se resolvió desde la compra
                    // referenciada: usar id_cli_pro del egreso viejo (aquí sí apunta al proveedor).
                    if (!$idProv && (int) $ie['id_cli_pro'] > 0) {
                        $idProv = $this->resolverOCrearProveedor($provPorIdent, $mapProv, (int) $ie['id_cli_pro'], $idEmpresa, $idUsuario, $mysql, $pg) ?: null;
                    }
                }

                $fe  = substr((string) $ie['fecha_ing_egr'], 0, 10);
                $amb = $this->ambienteEmpresa($pg, $idEmpresa);
                // Estado del egreso: los ANULADOS del viejo se marcan 'anulado' para NO contar como
                // pago (el "total_pagado" de compras excluye estado='anulado'); el resto, 'registrado'.
                $estado = (stripos((string) $ie['estado'], 'anul') !== false) ? 'anulado' : 'registrado';
                if ($idEgrExist) { // re-correr: reconciliar cabecera + reconstruir detalle/pagos
                    $idEgr = (int) $idEgrExist;
                    $updCab->execute([$fe, $tipoEgreso, $tipoSujeto, $idConcepto, $idProv, $idEmpleado, (float) $ie['valor_ing_egr'], self::nz($ie['detalle_adicional']), $estado, $benef, $amb, $idUsuario, $idEgr]);
                    $updSerie->execute([$serie['id_punto_emision'], $serie['establecimiento'], $serie['punto_emision'], self::numeroDoc($serie, $sec), $idUsuario, $idEgr]);
                    $delDet->execute([$idEgr]);
                    $delCbm->execute([$idEgr]); // antes de delPag
                    $delPag->execute([$idEgr]);
                    $res['ya_migrados']++;
                } else {
                    $insCab->execute([$idEmpresa, $fe, $serie['id_punto_emision'], $serie['establecimiento'], $serie['punto_emision'], self::numeroDoc($serie, $sec), $sec, $tipoEgreso, $tipoSujeto, $idProv, $idEmpleado, $idConcepto, (float) $ie['valor_ing_egr'], self::nz($ie['detalle_adicional']), $estado, $benef, $amb, $idUsuario]);
                    $idEgr = (int) $insCab->fetchColumn();
                    $res['migrados']++;
                }

                $liqOk = 0; $liqSin = 0; // pagos de liquidación enlazados / sin enlazar (se suman tras el commit)
                foreach ($dets as $d) {
                    $cdv = (string) $d['codigo_documento_cv'];
                    if ($cdv !== '' && $cdv !== '0' && isset($liqNumPorCod[$cdv])) { // línea de documento: LIQUIDACIÓN de compra
                        // Sin la liquidación aún migrada queda LIQUIDACION sin documento; al migrar
                        // Liquidaciones de compra, cruzarEgresosConLiquidaciones() completa el enlace.
                        $num    = $liqNumPorCod[$cdv];
                        $tdoc   = 'LIQUIDACION';
                        $idRef  = strlen($num) === 15 ? $liqDe($num, $idProv) : null;
                        $numDoc = self::formatoNumDoc($num);
                        if ($idRef) { $liqOk++; } else { $liqSin++; }
                    } elseif ($cdv !== '' && $cdv !== '0' && isset($compProvByCod[$cdv])) { // línea de documento: compra REAL
                        $tdoc   = 'COMPRA';
                        $idRef  = $compraPorCod[$cdv] ?? null;
                        $numDoc = (preg_match('/(\d{1,3}-\d{1,3}-\d+)/', (string) $d['detalle_ing_egr'], $mnum) ? $mnum[1] : null);
                    } else { // línea de concepto / rol de pago: texto libre, sin documento clickeable
                        $tdoc   = 'MANUAL';
                        $idRef  = null;
                        $numDoc = null;
                        // Pago de NÓMINA: el cv 'ROL_PAGOS<n>' / 'QUINCENA<n>' referencia la línea POR
                        // EMPLEADO del rol viejo (n = detalle_rolespago.id / detalle_quincena.id). Se guarda
                        // como línea 'ROL' con la llave natural en numero_documento; cruzarEgresosConRoles
                        // rellena id_referencia_documento (→ rol_detalle) para que el rol se vea PAGADO por
                        // empleado (getPagadoPorDetalle). Sin esto el rol migrado sale "pendiente de pago".
                        if (preg_match('/^(ROL[_ ]?PAGOS?|QUINCENA)\d+$/i', trim($cdv))) {
                            $tdoc   = 'ROL';
                            $numDoc = trim($cdv);
                        }
                    }
                    $insDet->execute([$idEgr, $tdoc, $idRef, $numDoc, self::nz($d['detalle_ing_egr']), (float) $d['valor_ing_egr'], (float) $d['valor_ing_egr']]);
                }

                foreach ($formaByDoc[$cod] ?? [] as $f) {
                    $idForma = $this->resolverFormaCobroPago((int) $f['id_cuenta'], (string) $f['codigo_forma_pago'], $idEmpresa, $idUsuario, $mapCuenta, $mapFormaP, $formaCache, $formaDef, $ctaStmt, $insMapCta, $mysql, $pg);
                    $numCheque = ((int) $f['cheque']) ?: null;
                    $insPago->execute([$idEgr, $idForma, (float) $f['valor_forma_pago'], self::fechaCorta($f['fecha_pago']), $numCheque, self::tipoOperacionBancaria($f['detalle_pago'] ?? null, (int) $f['id_cuenta'], $f['cheque'] ?? null)]);
                    $idPago = (int) $insPago->fetchColumn();
                    // Cheque emitido COBRADO (estado_pago='PAGADO') → marca cobrado (afecta el saldo bancario).
                    if ($numCheque !== null && (int) $f['id_cuenta'] > 0 && strtoupper(trim((string) ($f['estado_pago'] ?? ''))) === 'PAGADO') {
                        $fBanco = self::fechaCorta($f['fecha_pago']);
                        if ($fBanco !== null) {
                            $insCbm->execute([$idEmpresa, $idForma, (string) $numCheque, self::fechaCorta($f['fecha_entrega']) ?: $fBanco, $fBanco, $idPago, $idUsuario]);
                        }
                    }
                }

                if (!$idEgrExist) {
                    $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idEgr, ':cn' => (string) $ie['numero_ing_egr'], ':vin' => 'f', ':cb' => $idUsuario]);
                }
                // Su asiento, si la Contabilidad ya se migró antes que este pago. Si llega ANULADO, su
                // asiento migrado (si quedó vivo) se anula en vez de enlazarse.
                if ($estado === 'anulado') {
                    if ($this->anularAsientoMigradoDeAnulado($pg, $idEmpresa, 'egresos_cabecera', $idEgr, $idUsuario)) { $res['asientos_anulados']++; }
                } elseif ($this->enlazarAsientoMigrado($pg, $idEmpresa, 'egresos_cabecera', $idEgr, (int) $ie['codigo_contable'], $mapContab)) { $res['asientos_enlazados']++; }
                $pg->commit();
                $done[(string) $old] = true;
                $res['pagos_liquidacion']         += $liqOk;
                $res['pagos_liquidacion_sin_doc'] += $liqSin;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        // Enlaza los pagos de nómina recién migrados con su línea de rol (si los roles ya están migrados).
        $res['pagos_rol_enlazados'] = $this->cruzarEgresosConRoles($idEmpresa);
        return $res;
    }

    /** Migra guías de remisión (cabecera + detalle, sin importes). */
    private function migrarGuias(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'guias', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done       = $this->idsMigrados($pg, $idEmpresa, 'guias');
        $mapCliente = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $mapProd    = $this->mapaDe($pg, $idEmpresa, 'productos');
        $insMap     = $this->stmtMap($pg,'guias');
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $oldCliRuc   = $mysql->prepare("SELECT ruc FROM clientes WHERE id = :id LIMIT 1");

        $insCab = $pg->prepare(
            "INSERT INTO guias_remision_cabecera (id_empresa, id_establecimiento, id_punto_emision, id_cliente, id_transportista, id_usuario, fecha_emision, establecimiento, punto_emision, secuencial, clave_acceso, placa, fecha_inicio_transporte, fecha_fin_transporte, direccion_partida, direccion_destino, motivo_traslado, num_doc_sustento, tipo_ambiente, estado, estado_correo, created_by)
             VALUES (:e, :est, :pto, :cli, :tra, :u, :fe, :estc, :ptoc, :sec, :clave, :placa, :fini, :ffin, :dpart, :ddest, :mot, :nds, :amb, :estado, :ecorreo, :cb) RETURNING id"
        );
        $insDet = $pg->prepare(
            "INSERT INTO guias_remision_detalle (id_guia_remision, id_producto, codigo_principal, descripcion, cantidad)
             VALUES (:g, :prod, :cod, :desc, :cant)"
        );
        $cuerpoStmt = $mysql->prepare("SELECT id_producto, cantidad_gr, codigo_producto, nombre_producto FROM cuerpo_gr WHERE ruc_empresa = :r AND serie_gr = :s AND secuencial_gr = :sec");
        $transStmt  = $mysql->prepare("SELECT ruc, nombre, tipo_id FROM clientes WHERE id = :id LIMIT 1");

        $sql = "SELECT id_encabezado_gr, ruc_empresa, fecha_gr, fecha_salida, fecha_llegada, serie_gr, secuencial_gr, factura_aplica, origen, destino, id_transportista, id_cliente, placa, estado_sri, ambiente, aut_sri, motivo
                  FROM encabezado_gr WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . $this->clausulaFecha('fecha_gr', $desde, $hasta, $mysql) . " ORDER BY id_encabezado_gr";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ec = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ec['id_encabezado_gr'];
            if ($this->yaMigradoDoc($idEmpresa, 'guias', 'guias_remision_cabecera', $old, $pg)) { $res['ya_migrados']++; continue; }
            $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ec['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idCliente) { $res['omitidos']++; continue; }

            $serie = trim((string) $ec['serie_gr']);
            $partes = explode('-', $serie);
            $estab = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto   = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $sec   = str_pad(preg_replace('/\D+/', '', (string) $ec['secuencial_gr']), 9, '0', STR_PAD_LEFT);
            $ye = $this->docExistente($pg, 'guias_remision_cabecera', ['id_empresa' => $idEmpresa, 'establecimiento' => $estab, 'punto_emision' => $pto, 'secuencial' => $sec]);
            if ($ye) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, $ye, "$estab-$pto-$sec", $idUsuario); continue; }
            $fe    = substr((string) $ec['fecha_gr'], 0, 10);
            $fini  = self::fechaCorta($ec['fecha_salida']) ?: $fe;
            $ffin  = self::fechaCorta($ec['fecha_llegada']) ?: $fe;

            try {
                $pg->beginTransaction();
                $idEst = $this->getEstablecimientoId($idEmpresa, $estab, $idUsuario);
                $idPto = $this->getPuntoEmisionId($idEmpresa, $estab, $pto, $idUsuario);
                // Transportista: get-or-create desde el cliente viejo
                $transStmt->execute([':id' => (int) $ec['id_transportista']]);
                $t = $transStmt->fetch(PDO::FETCH_ASSOC);
                $tIdent = $t ? trim((string) $t['ruc']) : '';
                if ($tIdent === '') { throw new \RuntimeException('transportista sin identificación'); }
                $idTra = $this->getOrCreateTransportista($idEmpresa, $idUsuario, $tIdent, (($t['nombre'] ?? '') ?: $tIdent), (trim((string) $t['tipo_id']) ?: '04'), (string) ($ec['placa'] ?? ''));
                $insCab->execute([
                    ':e' => $idEmpresa, ':est' => $idEst, ':pto' => $idPto, ':cli' => $idCliente, ':tra' => $idTra, ':u' => $idUsuario,
                    ':fe' => $fe, ':estc' => $estab, ':ptoc' => $pto, ':sec' => $sec, ':clave' => $this->claveLibre($pg, 'guias_remision_cabecera', $idEmpresa, self::claveAcceso($ec['aut_sri'])),
                    ':placa' => (string) ($ec['placa'] ?? ''), ':fini' => $fini, ':ffin' => $ffin,
                    ':dpart' => (string) ($ec['origen'] ?? ''), ':ddest' => (string) ($ec['destino'] ?? ''),
                    ':mot' => (string) ($ec['motivo'] ?: 'Venta'), ':nds' => self::nz($ec['factura_aplica']),
                    ':amb' => $this->ambienteEmpresa($pg, $idEmpresa), ':estado' => ($estadoG = $this->estadoFacturaSri((string) $ec['estado_sri'])),
                    ':ecorreo' => $this->estadoCorreoSri($estadoG), ':cb' => $idUsuario,
                ]);
                $idGr = (int) $insCab->fetchColumn();

                $cuerpoStmt->execute([':r' => $ec['ruc_empresa'], ':s' => $serie, ':sec' => $ec['secuencial_gr']]);
                foreach ($cuerpoStmt->fetchAll(PDO::FETCH_ASSOC) as $l) {
                    $insDet->execute([
                        ':g' => $idGr, ':prod' => $mapProd[(string) $l['id_producto']] ?? null, ':cod' => (string) $l['codigo_producto'],
                        ':desc' => (string) ($l['nombre_producto'] ?: 'ITEM'), ':cant' => (float) $l['cantidad_gr'],
                    ]);
                }

                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idGr, ':cn' => "$estab-$pto-$sec", ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /** Migra liquidaciones de compra (cabecera + detalle + impuestos) resolviendo proveedor. */
    private function migrarLiquidaciones(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'liquidaciones', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done    = $this->idsMigrados($pg, $idEmpresa, 'liquidaciones');
        $mapProv = $this->mapaDe($pg, $idEmpresa, 'proveedores');
        $insMap  = $this->stmtMap($pg,'liquidaciones');
        $provPorIdent = $this->proveedoresPorIdentificacion($pg, $idEmpresa);
        $oldProvRuc   = $mysql->prepare("SELECT ruc_proveedor FROM proveedores WHERE id_proveedor = :id LIMIT 1");

        $insCab = $pg->prepare(
            "INSERT INTO liquidaciones_cabecera (id_empresa, id_establecimiento, id_punto_emision, id_proveedor, id_usuario, fecha_emision, establecimiento, punto_emision, secuencial, clave_acceso, numero_autorizacion, total_sin_impuestos, total_descuento, importe_total, moneda, estado, estado_correo, id_sustento_tributario, tipo_ambiente, created_by)
             VALUES (:e, :est, :pto, :prov, :u, :fe, :estc, :ptoc, :sec, :clave, :aut, :tsi, :tdes, :tot, 'DOLAR', :estado, :ecorreo, :sust, :amb, :cb) RETURNING id"
        );
        $insDet = $pg->prepare(
            "INSERT INTO liquidaciones_detalle (id_cabecera, codigo_principal, descripcion, cantidad, precio_unitario, descuento, precio_total_sin_impuesto)
             VALUES (:c, :cod, :desc, :cant, :pu, :desc2, :baseCol) RETURNING id"
        );
        $insImp = $pg->prepare(
            "INSERT INTO liquidaciones_detalle_impuestos (id_detalle, codigo_impuesto, codigo_porcentaje, tarifa, base_imponible, valor)
             VALUES (:d, '2', :cp, :tar, :base, :val)"
        );
        $cuerpoStmt = $mysql->prepare("SELECT cantidad, valor_unitario, subtotal, tarifa_iva, descuento, codigo_producto, nombre_producto FROM cuerpo_liquidacion WHERE ruc_empresa = :r AND serie_liquidacion = :s AND secuencial_liquidacion = :sec");

        // SUSTENTO TRIBUTARIO: encabezado_liquidacion NO lo trae, pero el mismo doc está en
        // encabezado_compra (id_comprobante=3) con id_sustento. Se cruza por numero_documento
        // (solo dígitos = estab+pto+secuencial). Solo se acepta un id que exista en sustento_tributario.
        $sustValidos = [];
        foreach ($pg->query("SELECT id FROM sustento_tributario") as $s) { $sustValidos[(int) $s['id']] = true; }
        $sustPorNum = [];
        foreach ($mysql->query("SELECT numero_documento, id_sustento FROM encabezado_compra WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . " AND id_comprobante = 3") as $r) {
            $k = preg_replace('/\D/', '', (string) $r['numero_documento']);
            if ($k !== '') { $sustPorNum[$k] = (int) $r['id_sustento']; }
        }
        $sustentoDe = function (string $estab, string $pto, string $sec) use ($sustPorNum, $sustValidos): ?int {
            $id = $sustPorNum[$estab . $pto . $sec] ?? 0;
            return ($id > 0 && isset($sustValidos[$id])) ? $id : null;
        };

        // Info adicional (detalle_adicional_liquidacion) + formas de pago SRI (formas_pago_liquidacion),
        // ambas enlazan por serie+secuencial. Precarga en memoria (tablas pequeñas). Idempotente.
        $insAdic = $pg->prepare("INSERT INTO liquidaciones_adicional (id_cabecera, nombre, valor) VALUES (?, ?, ?)");
        $delAdic = $pg->prepare("DELETE FROM liquidaciones_adicional WHERE id_cabecera = ?");
        $insPago = $pg->prepare("INSERT INTO liquidaciones_pagos (id_cabecera, forma_pago, total, plazo, unidad_tiempo) VALUES (?, ?, ?, ?, ?)");
        $delPago = $pg->prepare("DELETE FROM liquidaciones_pagos WHERE id_cabecera = ?");
        $adicMap = null; $pagosMap = null;
        $precargar = function () use ($mysql, $base, &$adicMap, &$pagosMap): void {
            if ($adicMap !== null) { return; }
            $adicMap = []; $pagosMap = [];
            foreach ($mysql->query("SELECT serie_liquidacion, secuencial_liquidacion, adicional_concepto, adicional_descripcion FROM detalle_adicional_liquidacion WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . " ORDER BY id_detalle") as $r) {
                $adicMap[$r['serie_liquidacion'] . '|' . (int) $r['secuencial_liquidacion']][] = ['n' => $r['adicional_concepto'], 'd' => $r['adicional_descripcion']];
            }
            foreach ($mysql->query("SELECT serie_liquidacion, secuencial_liquidacion, id_forma_pago, valor_pago FROM formas_pago_liquidacion WHERE ruc_empresa LIKE " . $mysql->quote($base . '%')) as $r) {
                $pagosMap[$r['serie_liquidacion'] . '|' . (int) $r['secuencial_liquidacion']][] = ['fp' => $r['id_forma_pago'], 'val' => $r['valor_pago']];
            }
        };
        // Copia info adicional + formas de pago de una liquidación (delete+insert, idempotente).
        $migrarHijos = function (int $idLiq, array $ec) use ($precargar, &$adicMap, &$pagosMap, $insAdic, $delAdic, $insPago, $delPago): void {
            $precargar();
            $k = $ec['serie_liquidacion'] . '|' . (int) $ec['secuencial_liquidacion'];
            $delAdic->execute([$idLiq]);
            foreach ($adicMap[$k] ?? [] as $a) {
                $nom = trim((string) $a['n']);
                if ($nom === '') { continue; }
                $insAdic->execute([$idLiq, mb_substr($nom, 0, 300), mb_substr(trim((string) $a['d']), 0, 300)]);
            }
            $delPago->execute([$idLiq]);
            foreach ($pagosMap[$k] ?? [] as $f) {
                $fp = str_pad(trim((string) $f['fp']), 2, '0', STR_PAD_LEFT); // id_forma_pago = código SRI
                if ($fp === '' || $fp === '00') { continue; }
                $insPago->execute([$idLiq, $fp, (float) $f['val'], 0, 'dias']);
            }
        };

        // Reconciliación por mapa (reemplaza yaMigradoDoc): al re-correr completa sustento/estado/
        // ambiente + info adicional + formas de pago de las liquidaciones ya migradas.
        $mapLiq = $this->mapaDe($pg, $idEmpresa, 'liquidaciones');
        $updCab = $pg->prepare("UPDATE liquidaciones_cabecera SET id_proveedor = ?, fecha_emision = ?, estado = ?, estado_correo = ?, id_sustento_tributario = ?, tipo_ambiente = ?, updated_at = now(), updated_by = ? WHERE id = ?");

        $sql = "SELECT id_encabezado_liq, ruc_empresa, fecha_liquidacion, serie_liquidacion, secuencial_liquidacion, id_proveedor, estado_sri, total_liquidacion, ambiente, aut_sri
                  FROM encabezado_liquidacion WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . $this->clausulaFecha('fecha_liquidacion', $desde, $hasta, $mysql) . " ORDER BY id_encabezado_liq";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ec = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ec['id_encabezado_liq'];
            $idLiqExist = $mapLiq[(string) $old] ?? null;
            $idProv = $this->resolverOCrearProveedor($provPorIdent, $mapProv, (int) $ec['id_proveedor'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idProv) { $res['omitidos']++; continue; }

            $serie = trim((string) $ec['serie_liquidacion']);
            $partes = explode('-', $serie);
            $estab = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto   = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $sec   = str_pad(preg_replace('/\D+/', '', (string) $ec['secuencial_liquidacion']), 9, '0', STR_PAD_LEFT);
            if (!$idLiqExist) {
                $ye = $this->docExistente($pg, 'liquidaciones_cabecera', ['id_empresa' => $idEmpresa, 'establecimiento' => $estab, 'punto_emision' => $pto, 'secuencial' => $sec]);
                if ($ye) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, $ye, "$estab-$pto-$sec", $idUsuario); continue; }
            }
            $fe     = substr((string) $ec['fecha_liquidacion'], 0, 10);
            $estado = $this->estadoFacturaSri((string) $ec['estado_sri']);
            $sust   = $sustentoDe($estab, $pto, $sec);

            try {
                $pg->beginTransaction();
                if ($idLiqExist) { // re-correr: reconciliar cabecera + info adicional + pagos
                    $idLiq = (int) $idLiqExist;
                    $updCab->execute([$idProv, $fe, $estado, $this->estadoCorreoSri($estado), $sust, $this->ambienteEmpresa($pg, $idEmpresa), $idUsuario, $idLiq]);
                    $res['ya_migrados']++;
                } else {
                    $idEst = $this->getEstablecimientoId($idEmpresa, $estab, $idUsuario);
                    $idPto = $this->getPuntoEmisionId($idEmpresa, $estab, $pto, $idUsuario);
                    $cuerpoStmt->execute([':r' => $ec['ruc_empresa'], ':s' => $serie, ':sec' => $ec['secuencial_liquidacion']]);
                    $lineas = $cuerpoStmt->fetchAll(PDO::FETCH_ASSOC);
                    $tsi = 0.0; $tdes = 0.0;
                    foreach ($lineas as $l) { $tsi += (float) $l['subtotal'] - (float) $l['descuento']; $tdes += (float) $l['descuento']; }

                    $insCab->execute([
                        ':e' => $idEmpresa, ':est' => $idEst, ':pto' => $idPto, ':prov' => $idProv, ':u' => $idUsuario,
                        ':fe' => $fe, ':estc' => $estab, ':ptoc' => $pto, ':sec' => $sec,
                        ':clave' => $this->claveLibre($pg, 'liquidaciones_cabecera', $idEmpresa, self::claveAcceso($ec['aut_sri'])), ':aut' => self::numAutorizacion($ec['aut_sri']), ':tsi' => round($tsi, 2), ':tdes' => round($tdes, 2),
                        ':tot' => (float) $ec['total_liquidacion'], ':estado' => $estado, ':ecorreo' => $this->estadoCorreoSri($estado), ':sust' => $sust,
                        ':amb' => $this->ambienteEmpresa($pg, $idEmpresa), ':cb' => $idUsuario,
                    ]);
                    $idLiq = (int) $insCab->fetchColumn();

                    foreach ($lineas as $l) {
                        $base_i = (float) $l['subtotal'] - (float) $l['descuento'];
                        $insDet->execute([
                            ':c' => $idLiq, ':cod' => (string) $l['codigo_producto'], ':desc' => (string) ($l['nombre_producto'] ?: 'ITEM'),
                            ':cant' => (float) $l['cantidad'], ':pu' => (float) $l['valor_unitario'], ':desc2' => (float) $l['descuento'], ':baseCol' => round($base_i, 2),
                        ]);
                        $idDet = (int) $insDet->fetchColumn();
                        $cod = trim((string) $l['tarifa_iva']);
                        $pct = self::IVA_PCT[$cod] ?? 0;
                        $insImp->execute([':d' => $idDet, ':cp' => ($cod === '' ? '0' : $cod), ':tar' => $pct, ':base' => round($base_i, 2), ':val' => round($base_i * $pct / 100, 2)]);
                    }
                    $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idLiq, ':cn' => "$estab-$pto-$sec", ':vin' => 'f', ':cb' => $idUsuario]);
                    $res['migrados']++;
                }

                $migrarHijos($idLiq, $ec); // info adicional + formas de pago SRI
                $pg->commit();
                $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        // Cruce retención de compra → liquidación: ahora que las liquidaciones existen, se completa el
        // id_liquidacion de las retenciones (03) ya migradas que sustentan contra ellas.
        $res['retenciones_cruzadas'] = $this->cruzarRetencionesConLiquidaciones($pg, $idEmpresa);
        // Cruce pago (egreso) → liquidación: si Pagos (egresos) se migró ANTES, sus líneas LIQUIDACION
        // quedaron sin documento; ahora que las liquidaciones existen, se completa el enlace.
        $res['pagos_enlazados'] = $this->cruzarEgresosConLiquidaciones($pg, $idEmpresa);
        $res['pagadas_sistema_anterior'] = $this->marcarLiquidacionesPagadasSistemaAnterior($pg, $idEmpresa, $idUsuario);
        return $res;
    }

    /**
     * El sistema anterior no registraba pagos de liquidaciones hasta 2020: al migrarlas quedaban
     * "pendientes de pago" aunque estaban pagadas. Marca como pagadas en el sistema anterior
     * (liquidaciones_cabecera.pagada_sistema_anterior, ver App\Helpers\LiquidacionPagoAnterior) las
     * liquidaciones que INSERTÓ la migración (no las vinculadas, que son nativas), vigentes, con fecha
     * de emisión hasta LiquidacionPagoAnterior::FECHA_CORTE y con saldo pendiente — total o parcial —
     * descontando pagos (egresos no anulados) y retenciones. No crea egresos ni mueve caja/bancos.
     * Idempotente; cubre también lo migrado en corridas anteriores. Sin la columna (SQL no aplicado) no hace nada.
     */
    private function marcarLiquidacionesPagadasSistemaAnterior(PDO $pg, int $idEmpresa, int $idUsuario): int
    {
        if (!\App\Helpers\LiquidacionPagoAnterior::existe()) { return 0; }
        $liqVigente = \App\Helpers\TiposComprobanteCompra::sqlLiquidacionVigente('l.estado');
        $st = $pg->prepare(
            "UPDATE liquidaciones_cabecera l
                SET pagada_sistema_anterior = true, updated_at = now(), updated_by = :u
              WHERE l.id_empresa = :e AND l.eliminado = false
                AND COALESCE(l.pagada_sistema_anterior, false) = false
                AND l.fecha_emision <= CAST(:corte AS date)
                AND {$liqVigente}
                AND EXISTS (SELECT 1 FROM migracion_mysql_map m
                             WHERE m.id_empresa = l.id_empresa AND m.entidad = 'liquidaciones'
                               AND m.id_destino = l.id AND m.vinculado = false)
                AND ROUND(l.importe_total
                    - COALESCE((SELECT SUM(ed.monto_pagado) FROM egresos_detalle ed JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                                 WHERE ed.tipo_documento = 'LIQUIDACION' AND ed.id_referencia_documento = l.id
                                   AND ed.eliminado = false AND ec.eliminado = false AND ec.estado != 'anulado'), 0)
                    - COALESCE((SELECT SUM(r.total_retenido) FROM retencion_compra_cabecera r
                                 WHERE r.id_liquidacion = l.id AND r.id_empresa = l.id_empresa
                                   AND r.eliminado = false AND r.estado != 'anulada'), 0), 2) > 0"
        );
        $st->execute([':u' => $idUsuario, ':e' => $idEmpresa, ':corte' => \App\Helpers\LiquidacionPagoAnterior::FECHA_CORTE]);
        return $st->rowCount();
    }

    /**
     * Migra facturas de venta (cabecera + detalle + impuestos) resolviendo cliente/producto/
     * bodega vía el mapa. Requiere clientes/productos migrados. $limite>0 = solo para pruebas.
     */
    private function migrarFacturas(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        $repo  = new \App\repositories\modulos\FacturaVentaRepository();

        $res = ['entidad' => 'facturas', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];

        $done       = $this->idsMigrados($pg, $idEmpresa, 'facturas');
        $mapCliente = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $mapProd    = $this->mapaDe($pg, $idEmpresa, 'productos');
        $mapBodega  = $this->mapaDe($pg, $idEmpresa, 'bodegas');
        $insMap     = $this->stmtMap($pg,'facturas');

        // Fallback: clientes existentes en el sistema nuevo por identificación (aunque no estén
        // en el mapa de migración; p.ej. creados por el importador XML). Prefiere el no eliminado.
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $oldCliRuc   = $mysql->prepare("SELECT ruc FROM clientes WHERE id = :id LIMIT 1");

        $cuerpoStmt = $mysql->prepare(
            "SELECT id_producto, cantidad_factura, valor_unitario_factura, subtotal_factura, descuento, tarifa_iva, codigo_producto, nombre_producto, id_bodega, lote, vencimiento, tarifa_bp
               FROM cuerpo_factura WHERE ruc_empresa = :r AND serie_factura = :s AND secuencial_factura = :sec ORDER BY id_cuerpo_factura"
        );
        // Detalle adicional del ítem: el viejo lo guardaba en cuerpo_factura.tarifa_bp ('0' = sin dato;
        // así lo leía EnviarFactura() para el <detAdicional>) → nuevo ventas_detalle.info_adicional.
        $adicItem = static function ($v): ?string {
            $t = trim((string) $v);
            return ($t === '' || $t === '0') ? null : mb_substr($t, 0, 300);
        };
        $prodPorCod = $this->productosPorCodigo($pg, $idEmpresa);

        // Lotes de una factura ya migrada: reaplica numero_lote/fecha_caducidad a las líneas del detalle
        // emparejando por ORDEN (la migración inserta el detalle en el mismo orden del cuerpo viejo).
        // Se usa en la reconciliación (la re-corrida NO reconstruye el detalle de facturas).
        // También completa el detalle adicional del ítem, solo donde hoy está vacío (no pisa lo editado a mano).
        $loteStmt   = $mysql->prepare("SELECT lote, vencimiento, tarifa_bp FROM cuerpo_factura WHERE ruc_empresa = :r AND serie_factura = :s AND secuencial_factura = :sec ORDER BY id_cuerpo_factura");
        $detIdsStmt = $pg->prepare("SELECT id FROM ventas_detalle WHERE id_venta = ? ORDER BY id");
        $updAdicDet = $pg->prepare("UPDATE ventas_detalle SET info_adicional = ? WHERE id = ? AND (info_adicional IS NULL OR btrim(info_adicional) = '')");
        $reaplicarLotes = function (int $idVenta, array $ef) use ($loteStmt, $detIdsStmt, $updAdicDet, $adicItem, $repo): void {
            $loteStmt->execute([':r' => $ef['ruc_empresa'], ':s' => $ef['serie_factura'], ':sec' => $ef['secuencial_factura']]);
            $lotes = $loteStmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$lotes) { return; }
            $detIdsStmt->execute([$idVenta]);
            $ids = $detIdsStmt->fetchAll(PDO::FETCH_COLUMN);
            foreach ($ids as $i => $idDet) {
                $l = $lotes[$i] ?? null;
                if ($l === null) { break; }
                $adic = $adicItem($l['tarifa_bp'] ?? null);
                if ($adic !== null) { $updAdicDet->execute([$adic, (int) $idDet]); }
                $lote = trim((string) $l['lote']);
                // NO pisar las líneas cuyo cuerpo_factura viejo viene SIN lote: en las empresas
                // que facturan desde consignación, el lote/caducidad de la factura NO está en
                // cuerpo_factura (viene vacío) sino en la consignación, y lo completa el cruce
                // cruzarLoteNupConsignacion(). Si aquí escribiéramos lote=NULL y caducidad=fecha
                // de la factura, borraríamos lo que el cruce ya recuperó. Solo se reaplica cuando
                // cuerpo_factura SÍ trae un lote real.
                if ($lote === '') { continue; }
                // updateDetalleLoteCaducidad (no updateDetalleLoteNup): la tabla vieja cuerpo_factura
                // no tiene columna de NUP, así que esta reconciliación no debe tocar esa columna —
                // updateDetalleLoteNup la habría forzado a NULL y pisado un NUP cargado a mano.
                $repo->updateDetalleLoteCaducidad((int) $idDet, mb_substr($lote, 0, 100), self::caducidadODef($l['vencimiento'], $ef['fecha_factura']));
            }
        };

        // Facturas ya migradas POR ESTA HERRAMIENTA (vinculado IS NOT TRUE): al re-correr se les
        // completan las formas de pago, la info adicional y los días de crédito. Las "vinculadas"
        // son documentos nativos del sistema nuevo y no se tocan.
        $mapFact = [];
        $qMap = $pg->prepare("SELECT id_origen, id_destino FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'facturas' AND vinculado IS NOT TRUE");
        $qMap->execute([$idEmpresa]);
        foreach ($qMap->fetchAll(PDO::FETCH_ASSOC) as $r) { $mapFact[(string) $r['id_origen']] = (int) $r['id_destino']; }

        // Formas de pago SRI (viejo formas_pago_ventas → nuevo ventas_pagos) e info adicional
        // (viejo detalle_adicional_factura → nuevo ventas_adicional).
        // RENDIMIENTO: la BD vieja está en OTRO servidor y detalle_adicional_factura NO tiene índice
        // (una consulta por factura = escaneo completo de ~1.1M filas + viaje de red). Por eso se
        // PRECARGAN ambas tablas del tenant en memoria UNA sola vez (1 escaneo, no N), agrupadas por
        // serie|secuencial. La clave se normaliza a (int) el secuencial (viejo lo guarda ora varchar
        // ora int). La carga es perezosa: no se toca la BD vieja si no hay facturas que procesar.
        $insPagoV = $pg->prepare("INSERT INTO ventas_pagos (id_venta, forma_pago, total, plazo, unidad_tiempo) VALUES (?, ?, ?, ?, ?)");
        $delPagoV = $pg->prepare("DELETE FROM ventas_pagos WHERE id_venta = ?");
        $insAdic  = $pg->prepare("INSERT INTO ventas_adicional (id_venta, nombre, valor) VALUES (?, ?, ?)");
        $delAdic  = $pg->prepare("DELETE FROM ventas_adicional WHERE id_venta = ?");

        // Vendedor de cada factura: viejo vendedores_ventas (id_venta = id_encabezado_factura →
        // id_vendedor) → nuevo ventas_cabecera.id_vendedor, mapeando el id viejo al nuevo con el
        // mapa de la entidad 'vendedores' (requiere haberlos migrado antes; si no, queda null).
        $mapVend = $this->mapaDe($pg, $idEmpresa, 'vendedores');

        $pagosMap = null; $adicMap = null; $vendMap = null; // se llenan en la 1ª llamada a $migrarHijos
        $precargar = function () use ($mysql, $base, &$pagosMap, &$adicMap, &$vendMap): void {
            if ($pagosMap !== null) { return; }
            $pagosMap = []; $adicMap = []; $vendMap = [];
            $q = $mysql->query("SELECT serie_factura, secuencial_factura, id_forma_pago, valor_pago FROM formas_pago_ventas WHERE ruc_empresa LIKE " . $mysql->quote($base . '%'));
            foreach ($q as $r) {
                $k = $r['serie_factura'] . '|' . (int) $r['secuencial_factura'];
                $pagosMap[$k][] = ['fp' => $r['id_forma_pago'], 'val' => $r['valor_pago']];
            }
            $q = $mysql->query("SELECT serie_factura, secuencial_factura, adicional_concepto, adicional_descripcion FROM detalle_adicional_factura WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . " ORDER BY id_detalle");
            foreach ($q as $r) {
                $k = $r['serie_factura'] . '|' . (int) $r['secuencial_factura'];
                $adicMap[$k][] = ['n' => $r['adicional_concepto'], 'd' => $r['adicional_descripcion']];
            }
            // Solo las ventas cuyo id_venta es una factura de este tenant (id_venta = id_encabezado_factura).
            $q = $mysql->query("SELECT vv.id_venta, vv.id_vendedor FROM vendedores_ventas vv JOIN encabezado_factura ef ON ef.id_encabezado_factura = vv.id_venta WHERE ef.ruc_empresa LIKE " . $mysql->quote($base . '%'));
            foreach ($q as $r) { $vendMap[(int) $r['id_venta']] = (int) $r['id_vendedor']; }
        };
        // Devuelve el id_vendedor NUEVO de una factura vieja (o null). Fuerza la precarga.
        $vendedorDe = function (int $oldFactura) use ($precargar, &$vendMap, $mapVend): ?int {
            $precargar();
            $ov = $vendMap[$oldFactura] ?? 0;
            return ($ov > 0 && isset($mapVend[(string) $ov])) ? (int) $mapVend[(string) $ov] : null;
        };

        // Copia pagos SRI + info adicional de una factura. Idempotente (borra antes de insertar):
        // re-correr la migración completa los datos sin duplicarlos.
        $migrarHijos = function (int $idVenta, array $ef, int $dias) use (&$pagosMap, &$adicMap, $precargar, $insPagoV, $delPagoV, $insAdic, $delAdic): void {
            $precargar();
            $k = $ef['serie_factura'] . '|' . (int) $ef['secuencial_factura'];

            $delPagoV->execute([$idVenta]);
            foreach ($pagosMap[$k] ?? [] as $f) {
                $fp = str_pad(trim((string) $f['fp']), 2, '0', STR_PAD_LEFT);
                if ($fp === '' || $fp === '00') { continue; }
                $insPagoV->execute([$idVenta, $fp, (float) $f['val'], $dias, 'dias']);
            }

            $delAdic->execute([$idVenta]);
            foreach ($adicMap[$k] ?? [] as $a) {
                $nom = trim((string) $a['n']);
                if ($nom === '') { continue; }
                $insAdic->execute([$idVenta, mb_substr($nom, 0, 300), mb_substr(trim((string) $a['d']), 0, 300)]);
            }
        };

        // Días de crédito: el sistema viejo no los guarda por factura, solo el plazo del cliente
        // (clientes.plazo, que sí se migra). Es la misma fuente que usa el sistema nuevo al facturar.
        $qPlazo   = $pg->prepare("SELECT COALESCE(plazo, 0) FROM clientes WHERE id = ?");
        $plazoCli = [];
        $diasDe = function (int $idCliente) use (&$plazoCli, $qPlazo): int {
            if (!array_key_exists($idCliente, $plazoCli)) {
                $qPlazo->execute([$idCliente]);
                $plazoCli[$idCliente] = (int) $qPlazo->fetchColumn();
            }
            return $plazoCli[$idCliente];
        };
        $updCabV = $pg->prepare("UPDATE ventas_cabecera SET estado = ?, estado_correo = ?, dias_credito = ?, id_vendedor = ?, tipo_ambiente = ?, updated_at = now(), updated_by = ? WHERE id = ?");
        $qCliDe  = $pg->prepare("SELECT id_cliente FROM ventas_cabecera WHERE id = ?");

        $sql = "SELECT id_encabezado_factura, ruc_empresa, fecha_factura, serie_factura, secuencial_factura, id_cliente, observaciones_factura, estado_sri, total_factura, ambiente, aut_sri, propina
                  FROM encabezado_factura WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . $this->clausulaFecha('fecha_factura', $desde, $hasta, $mysql) . " ORDER BY id_encabezado_factura";
        if ($limite > 0) {
            $sql .= " LIMIT " . (int) $limite;
        }
        $stmt = $mysql->query($sql);

        while ($ef = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ef['id_encabezado_factura'];

            // Ya migrada por la herramienta: reconciliar (formas de pago SRI, info adicional y días
            // de crédito). Así una re-corrida completa lo que corridas anteriores no trajeron.
            if (isset($mapFact[(string) $old])) {
                $idExist = $mapFact[(string) $old];
                try {
                    $pg->beginTransaction();
                    $qCliDe->execute([$idExist]);
                    $dias = $diasDe((int) $qCliDe->fetchColumn());
                    $estadoRec = $this->estadoFacturaSri((string) $ef['estado_sri']);
                    $updCabV->execute([$estadoRec, $this->estadoCorreoSri($estadoRec), $dias, $vendedorDe($old), $this->ambienteEmpresa($pg, $idEmpresa), $idUsuario, $idExist]);
                    $migrarHijos($idExist, $ef, $dias);
                    $reaplicarLotes($idExist, $ef); // completa el lote en facturas ya migradas
                    $pg->commit();
                    $res['ya_migrados']++;
                } catch (Throwable $ex) {
                    if ($pg->inTransaction()) { $pg->rollBack(); }
                    $res['errores']++;
                    if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); }
                }
                continue;
            }
            if ($this->yaMigradoDoc($idEmpresa, 'facturas', 'ventas_cabecera', $old, $pg)) { $res['ya_migrados']++; continue; }

            $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ef['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idCliente) { $res['omitidos']++; continue; } // cliente viejo sin identificación

            $serie = trim((string) $ef['serie_factura']);
            $partes = explode('-', $serie);
            $estab = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto   = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $secuencial = str_pad(preg_replace('/\D+/', '', (string) $ef['secuencial_factura']), 9, '0', STR_PAD_LEFT);

            $ye = $this->docExistente($pg, 'ventas_cabecera', ['id_empresa' => $idEmpresa, 'establecimiento' => $estab, 'punto_emision' => $pto, 'secuencial' => $secuencial]);
            if ($ye) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, $ye, "$estab-$pto-$secuencial", $idUsuario); continue; }

            try {
                $pg->beginTransaction();
                $idEst = $this->getEstablecimientoId($idEmpresa, $estab, $idUsuario);
                $idPto = $this->getPuntoEmisionId($idEmpresa, $estab, $pto, $idUsuario);

                // Detalle: leer líneas y totales
                $cuerpoStmt->execute([':r' => $ef['ruc_empresa'], ':s' => $serie, ':sec' => $ef['secuencial_factura']]);
                $lineas = $cuerpoStmt->fetchAll(PDO::FETCH_ASSOC);
                $totalSinImp = 0.0; $totalDesc = 0.0;
                foreach ($lineas as $l) {
                    $totalSinImp += (float) $l['subtotal_factura'] - (float) $l['descuento'];
                    $totalDesc   += (float) $l['descuento'];
                }

                $estado = $this->estadoFacturaSri((string) $ef['estado_sri']);
                $idVenta = $repo->insertCabecera([
                    'id_empresa' => $idEmpresa, 'id_establecimiento' => $idEst, 'id_punto_emision' => $idPto,
                    'id_cliente' => $idCliente, 'id_usuario' => $idUsuario,
                    'fecha_emision' => substr((string) $ef['fecha_factura'], 0, 10),
                    'establecimiento' => $estab, 'punto_emision' => $pto, 'secuencial' => $secuencial,
                    'total_sin_impuestos' => round($totalSinImp, 2), 'total_descuento' => round($totalDesc, 2),
                    'importe_total' => (float) $ef['total_factura'], 'propina' => (float) $ef['propina'],
                    'moneda' => 'DOLAR', 'estado' => $estado, 'estado_correo' => $this->estadoCorreoSri($estado),
                    'observaciones' => self::nz($ef['observaciones_factura']),
                    'clave_acceso' => $this->claveLibre($pg, 'ventas_cabecera', $idEmpresa, self::claveAcceso($ef['aut_sri'])),
                    'dias_credito' => $diasDe($idCliente),
                    'id_vendedor' => $vendedorDe($old),
                    'tipo_ambiente' => $this->ambienteEmpresa($pg, $idEmpresa),
                    'tipo_registro' => 'migrado',
                ]);

                foreach ($lineas as $l) {
                    $base_i = (float) $l['subtotal_factura'] - (float) $l['descuento'];
                    $idDet = $repo->insertDetalle([
                        'id_venta' => $idVenta,
                        'id_producto' => $this->resolverOCrearProducto($prodPorCod, $mapProd, (int) $l['id_producto'], (string) $l['codigo_producto'], (string) $l['nombre_producto'], trim((string) $l['tarifa_iva']), $idEmpresa, $idUsuario, $pg),
                        'id_bodega' => ((int) $l['id_bodega'] > 0) ? ($mapBodega[(string) $l['id_bodega']] ?? null) : null,
                        'codigo_principal' => mb_substr((string) $l['codigo_producto'], 0, 25),
                        'descripcion' => mb_substr((string) $l['nombre_producto'], 0, 300),
                        'cantidad' => (float) $l['cantidad_factura'],
                        'precio_unitario' => (float) $l['valor_unitario_factura'],
                        'descuento' => (float) $l['descuento'],
                        'precio_total_sin_impuesto' => round($base_i, 2),
                        'info_adicional' => $adicItem($l['tarifa_bp'] ?? null),
                    ]);
                    $cod = trim((string) $l['tarifa_iva']); // el valor viejo puede traer espacios
                    $pct = self::IVA_PCT[$cod] ?? 0;
                    $repo->insertImpuesto([
                        'id_venta_detalle' => $idDet, 'codigo_impuesto' => '2', 'codigo_porcentaje' => $cod,
                        'tarifa' => $pct, 'base_imponible' => round($base_i, 2), 'valor' => round($base_i * $pct / 100, 2),
                    ]);
                    // Lote / vencimiento por línea (viejo cuerpo_factura.lote/vencimiento → ventas_detalle).
                    // Caducidad a TODAS las líneas: vencimiento, o la fecha de la factura si viene en cero.
                    $lote = trim((string) ($l['lote'] ?? ''));
                    $repo->updateDetalleLoteCaducidad((int) $idDet, ($lote !== '' ? mb_substr($lote, 0, 100) : null), self::caducidadODef($l['vencimiento'] ?? null, $ef['fecha_factura']));
                }

                $migrarHijos($idVenta, $ef, $diasDe($idCliente)); // formas de pago SRI + info adicional

                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idVenta, ':cn' => "$estab-$pto-$secuencial", ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); }
            }
        }
        // lote/NUP/caducidad de facturas de consignación: cuerpo_factura del viejo no trae NUP (y a veces le
        // falta lote/caducidad), pero la consignación sí. Se completa desde la facturación de consignación.
        // Se corre también al final de la Facturación de consignación (facturas se migran antes).
        $res['lote_nup_consignacion'] = $this->cruzarLoteNupConsignacion($pg, $idEmpresa);
        return $res;
    }

    /**
     * Completa lote / NUP / caducidad de las líneas de factura que provienen de una consignación:
     * `cuerpo_factura` (viejo) no trae NUP y a veces le falta lote/caducidad, pero la consignación sí los
     * tiene y quedaron en `consignaciones_facturas_detalles` (lote, nup, fecha_caducidad). Enlace:
     * factura (`ventas_cabecera`) → `consignaciones_facturas` (id_factura) → `consignaciones_facturas_detalles`.
     * Idempotente (solo rellena lo vacío). Se llama al final de migrarFacturas Y de la facturación de
     * consignación (el orden por defecto migra facturas antes que consignaciones → quien corra 2º completa).
     */
    private function cruzarLoteNupConsignacion(PDO $pg, int $idEmpresa): int
    {
        $total = 0;
        // Los registros que genera un Cambio de productos apuntan a una factura que NO contiene sus
        // líneas (son unidades entregadas a cambio): no sirven para completar esa factura.
        $sinRegistroCambio = \App\repositories\modulos\CambioProductoCvRepository::sqlNoEsRegistroDeCambio('cf');

        // A) Por producto + lote (cuando el lote YA coincide): completa NUP y caducidad vacíos.
        try {
            $st = $pg->prepare(
                "UPDATE ventas_detalle vd
                    SET nup = COALESCE(NULLIF(vd.nup, ''), cfd.nup),
                        fecha_caducidad = COALESCE(vd.fecha_caducidad, cfd.fecha_caducidad)
                   FROM ventas_cabecera vc, consignaciones_facturas cf
                   JOIN consignaciones_facturas_detalles cfd ON cfd.id_consignacion_factura = cf.id
                  WHERE vd.id_venta = vc.id AND vc.eliminado = false AND vc.id_empresa = :e
                    AND cf.id_factura = vc.id AND cf.id_empresa = vc.id_empresa AND cf.eliminado = false {$sinRegistroCambio}
                    AND cfd.id_producto = vd.id_producto
                    AND COALESCE(cfd.lote, '') = COALESCE(vd.numero_lote, '')
                    AND ( (cfd.nup IS NOT NULL AND cfd.nup <> '' AND (vd.nup IS NULL OR vd.nup = ''))
                       OR (cfd.fecha_caducidad IS NOT NULL AND vd.fecha_caducidad IS NULL) )"
            );
            $st->execute([':e' => $idEmpresa]);
            $total += $st->rowCount();
        } catch (\Throwable $e) { /* columnas ausentes → se omite */ }

        // B) Por producto, para líneas SIN lote, y SOLO cuando ese producto tiene UN único lote en la
        //    facturación de esa factura (sin ambigüedad): completa lote + NUP + caducidad.
        try {
            $st = $pg->prepare(
                "UPDATE ventas_detalle vd
                    SET numero_lote = u.lote,
                        nup = COALESCE(NULLIF(vd.nup, ''), u.nup),
                        fecha_caducidad = COALESCE(vd.fecha_caducidad, u.fecha_caducidad)
                   FROM ventas_cabecera vc,
                        (SELECT cf.id_factura, cfd.id_producto,
                                MAX(cfd.lote) AS lote, MAX(cfd.nup) AS nup, MAX(cfd.fecha_caducidad) AS fecha_caducidad
                           FROM consignaciones_facturas cf
                           JOIN consignaciones_facturas_detalles cfd ON cfd.id_consignacion_factura = cf.id
                          WHERE cf.id_empresa = :e AND cf.eliminado = false {$sinRegistroCambio}
                          GROUP BY cf.id_factura, cfd.id_producto
                         HAVING COUNT(DISTINCT COALESCE(cfd.lote, '')) = 1 AND MAX(COALESCE(cfd.lote, '')) <> '') u
                  WHERE vd.id_venta = vc.id AND vc.eliminado = false AND vc.id_empresa = :e2
                    AND vc.id = u.id_factura AND vd.id_producto = u.id_producto
                    AND (vd.numero_lote IS NULL OR vd.numero_lote = '')"
            );
            $st->execute([':e' => $idEmpresa, ':e2' => $idEmpresa]);
            $total += $st->rowCount();
        } catch (\Throwable $e) { /* columnas ausentes → se omite */ }

        // C) Caducidad REAL desde la ENTRADA de consignación. `consignaciones_facturas_detalles`
        //    (la facturación) NO guarda fecha_caducidad, pero `consignaciones_ventas_detalles`
        //    (la entrada, de donde salió la línea) SÍ la tiene, migrada desde detalle_consignacion.
        //    Se casa por producto+lote y se REEMPLAZA el fallback (la fecha de emisión de la
        //    factura, que caducidadODef puso cuando cuerpo_factura.vencimiento venía en cero).
        //    Solo toca líneas con lote y cuya caducidad actual es NULL o == la fecha de la factura
        //    (no pisa una caducidad ya real ni una cargada a mano distinta del fallback).
        try {
            $st = $pg->prepare(
                "UPDATE ventas_detalle vd
                    SET fecha_caducidad = src.cad
                   FROM ventas_cabecera vc,
                        (SELECT cf.id_factura, cvd.id_producto, cvd.lote AS lote,
                                MAX(cvd.fecha_caducidad) AS cad
                           FROM consignaciones_facturas cf
                           JOIN consignaciones_ventas_detalles cvd ON cvd.id_consignacion = cf.id_consignacion
                          WHERE cf.id_empresa = :e AND cf.eliminado = false AND cvd.fecha_caducidad IS NOT NULL {$sinRegistroCambio}
                          GROUP BY cf.id_factura, cvd.id_producto, cvd.lote) src
                  WHERE vd.id_venta = vc.id AND vc.eliminado = false AND vc.id_empresa = :e2
                    AND vc.id = src.id_factura
                    AND vd.id_producto = src.id_producto
                    AND COALESCE(vd.numero_lote, '') = COALESCE(src.lote, '')
                    AND vd.numero_lote IS NOT NULL AND vd.numero_lote <> ''
                    AND (vd.fecha_caducidad IS NULL OR vd.fecha_caducidad = vc.fecha_emision::date)
                    AND vd.fecha_caducidad IS DISTINCT FROM src.cad"
            );
            $st->execute([':e' => $idEmpresa, ':e2' => $idEmpresa]);
            $total += $st->rowCount();
        } catch (\Throwable $e) { /* columnas ausentes → se omite */ }

        return $total;
    }

    private static function xmlEsc($v): string
    {
        return htmlspecialchars((string) $v, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** Normaliza un número de documento a "estab-punto-secuencial" (p.ej. '001001000001108' -> '001-001-000001108'). */
    private static function formatoNumDoc($v): ?string
    {
        $d = preg_replace('/\D/', '', (string) $v);
        if (strlen($d) === 15) { return substr($d, 0, 3) . '-' . substr($d, 3, 3) . '-' . substr($d, 6, 9); }
        return self::nz($v);
    }

    /**
     * Reconstruye el detalle_xml (sobre de autorización SRI + comprobante factura en CDATA) de una
     * compra YA migrada, leyendo sus datos del sistema nuevo. Así el PDF (que parsea detalle_xml) y la
     * descarga del XML funcionan para las compras migradas. Es una reconstrucción SIN firma.
     */
    private function generarXmlCompraGuardada(int $idCompra, PDO $pg): void
    {
        $q = $pg->prepare(
            "SELECT cc.establecimiento_prov, cc.punto_emision_prov, cc.secuencial_prov, cc.numero_autorizacion,
                    cc.fecha_emision, cc.tipo_ambiente, cc.importe_total, cc.total_sin_impuestos, cc.tipo_comprobante, cc.documento_modificado,
                    p.razon_social AS prov_razon, p.identificacion AS prov_ruc, COALESCE(p.direccion,'') AS prov_dir,
                    COALESCE(NULLIF(e.nombre_comercial,''), e.nombre) AS emp_razon, e.ruc AS emp_ruc, COALESCE(e.direccion,'') AS emp_dir
               FROM compras_cabecera cc
               JOIN proveedores p ON p.id = cc.id_proveedor
               JOIN empresas e ON e.id = cc.id_empresa
              WHERE cc.id = ? LIMIT 1"
        );
        $q->execute([$idCompra]);
        $c = $q->fetch(PDO::FETCH_ASSOC);
        if (!$c) { return; }

        $qd = $pg->prepare("SELECT id, codigo_principal, descripcion, cantidad, precio_unitario, descuento, precio_total_sin_impuesto FROM compras_detalle WHERE id_compra = ? ORDER BY id");
        $qd->execute([$idCompra]);
        $qi = $pg->prepare("SELECT codigo_impuesto, codigo_porcentaje, tarifa, base_imponible, valor FROM compras_detalle_impuestos WHERE id_compra_detalle = ? LIMIT 1");
        $dets = [];
        foreach ($qd->fetchAll(PDO::FETCH_ASSOC) as $d) {
            $qi->execute([(int) $d['id']]);
            $d['imp'] = $qi->fetch(PDO::FETCH_ASSOC) ?: [];
            $dets[] = $d;
        }
        $qp = $pg->prepare("SELECT forma_pago, total, plazo, unidad_tiempo FROM compras_pagos WHERE id_compra = ?");
        $qp->execute([$idCompra]);
        $pagos = $qp->fetchAll(PDO::FETCH_ASSOC);

        $xml = $this->construirDetalleXmlCompra($c, $dets, $pagos);
        $upd = $pg->prepare("UPDATE compras_cabecera SET detalle_xml = ? WHERE id = ?");
        $upd->execute([$xml, $idCompra]);
    }

    /**
     * Corrige las compras migradas ANTES del 17-08-2026 (commit «fix compras descuentos»), en las
     * que el descuento se restó dos veces: `cuerpo_compra.subtotal` del sistema anterior ya venía
     * neto y la corrida vieja le volvió a restar el descuento. Quedaron con la base de cada línea,
     * el IVA de la línea y `total_sin_impuestos` por debajo de lo real; el `importe_total` está bien.
     *
     * A diferencia de re-migrar, NO lee el sistema anterior ni toca sustento, deducible, ambiente,
     * pagos ni información adicional: solo devuelve el descuento a la base de cada línea, recalcula
     * el IVA de la línea con su tarifa, actualiza el subtotal de la cabecera y reconstruye el
     * detalle_xml (del que sale el PDF).
     *
     * Una compra se corrige solo si es migrada, tiene descuento, HOY no cuadra y, al devolver el
     * descuento, subtotal + IVA + propina + ICE + otros rubros da el importe total (tolerancia 0,05).
     * Por eso es idempotente: una compra ya corregida deja de cumplir la condición.
     *
     * @param bool $aplicar false = solo informa (modo prueba), true = escribe.
     * @return array{revisadas:int, corregibles:int, corregidas:int, ya_correctas:int, no_cuadran:int,
     *               errores:int, subtotal_antes:float, subtotal_despues:float, iva_antes:float,
     *               iva_despues:float, detalle:array<int,array<string,mixed>>}
     */
    public function corregirDobleDescuentoCompras(int $idEmpresa, string $desde, string $hasta, bool $aplicar, int $idUsuario): array
    {
        $pg  = Database::getConnection();
        $res = [
            'revisadas' => 0, 'corregibles' => 0, 'corregidas' => 0, 'ya_correctas' => 0, 'no_cuadran' => 0,
            'errores' => 0, 'subtotal_antes' => 0.0, 'subtotal_despues' => 0.0, 'iva_antes' => 0.0,
            'iva_despues' => 0.0, 'detalle' => [],
        ];
        $tolerancia = 0.05;

        $qCab = $pg->prepare(
            "SELECT c.id, c.establecimiento_prov || '-' || c.punto_emision_prov || '-' || c.secuencial_prov AS numero,
                    c.fecha_emision, c.importe_total, c.total_sin_impuestos, c.total_descuento,
                    COALESCE(c.propina, 0) AS propina, COALESCE(c.total_ice, 0) AS total_ice,
                    COALESCE(c.otros_rubros_terceros, 0) AS otros_rubros_terceros
               FROM compras_cabecera c
              WHERE c.id_empresa = :e
                AND c.eliminado = false
                AND c.total_descuento > 0
                AND c.fecha_emision BETWEEN :desde AND :hasta
                AND EXISTS (SELECT 1 FROM migracion_mysql_map m
                             WHERE m.id_empresa = c.id_empresa AND m.entidad = 'compras' AND m.id_destino = c.id)
              ORDER BY c.fecha_emision, c.id"
        );
        $qCab->execute([':e' => $idEmpresa, ':desde' => $desde, ':hasta' => $hasta]);
        $compras = $qCab->fetchAll(PDO::FETCH_ASSOC);

        $qDet = $pg->prepare("SELECT id, descuento, precio_total_sin_impuesto FROM compras_detalle WHERE id_compra = ? ORDER BY id");
        $qImp = $pg->prepare("SELECT id, tarifa, base_imponible, valor FROM compras_detalle_impuestos WHERE id_compra_detalle = ? ORDER BY id");
        $updDet = $pg->prepare("UPDATE compras_detalle SET precio_total_sin_impuesto = ? WHERE id = ?");
        $updImp = $pg->prepare("UPDATE compras_detalle_impuestos SET base_imponible = ?, valor = ? WHERE id = ?");
        $updCab = $pg->prepare("UPDATE compras_cabecera SET total_sin_impuestos = ?, updated_at = now(), updated_by = ? WHERE id = ? AND id_empresa = ?");
        $qCas   = $pg->prepare("SELECT 1 FROM casilleros_declaracion_sri WHERE id_empresa = ? AND origen = 'compras' AND id_origen = ? LIMIT 1");
        $log    = new \App\Services\LogSistemaService();

        foreach ($compras as $c) {
            $res['revisadas']++;
            $idCompra = (int) $c['id'];
            $resto    = (float) $c['importe_total'] - (float) $c['propina'] - (float) $c['total_ice'] - (float) $c['otros_rubros_terceros'];

            // Estado actual y estado propuesto, línea por línea.
            $qDet->execute([$idCompra]);
            $lineas = $qDet->fetchAll(PDO::FETCH_ASSOC);
            $subAntes = 0.0; $subDespues = 0.0; $ivaAntes = 0.0; $ivaDespues = 0.0; $descLineas = 0.0;
            $cambios = [];
            foreach ($lineas as $l) {
                $desc      = round((float) $l['descuento'], 2);
                $baseAntes = round((float) $l['precio_total_sin_impuesto'], 2);
                $baseNueva = round($baseAntes + $desc, 2);
                $subAntes += $baseAntes; $subDespues += $baseNueva; $descLineas += $desc;
                $qImp->execute([(int) $l['id']]);
                $imps = [];
                foreach ($qImp->fetchAll(PDO::FETCH_ASSOC) as $i) {
                    $valorNuevo = round($baseNueva * (float) $i['tarifa'] / 100, 2);
                    $ivaAntes += (float) $i['valor']; $ivaDespues += $valorNuevo;
                    $imps[] = ['id' => (int) $i['id'], 'base' => $baseNueva, 'valor' => $valorNuevo];
                }
                $cambios[] = ['id' => (int) $l['id'], 'base' => $baseNueva, 'imps' => $imps];
            }
            $subAntes = round($subAntes, 2); $subDespues = round($subDespues, 2);
            $ivaAntes = round($ivaAntes, 2); $ivaDespues = round($ivaDespues, 2);

            $fila = [
                'id' => $idCompra, 'numero' => (string) $c['numero'], 'fecha' => (string) $c['fecha_emision'],
                'total' => (float) $c['importe_total'], 'subtotal_antes' => (float) $c['total_sin_impuestos'],
                'subtotal_despues' => $subDespues, 'iva_antes' => $ivaAntes, 'iva_despues' => $ivaDespues,
            ];

            // Ya cuadra tal como está: no es una compra con el doble descuento (o ya se corrigió).
            if (abs($resto - (float) $c['total_sin_impuestos'] - $ivaAntes) <= $tolerancia) {
                $res['ya_correctas']++;
                continue;
            }
            // Debe cuadrar al devolver el descuento, y el detalle debe ser coherente con la cabecera.
            $cuadra = abs($resto - $subDespues - $ivaDespues) <= $tolerancia
                && abs($subAntes - (float) $c['total_sin_impuestos']) <= 0.01
                && abs(round($descLineas, 2) - (float) $c['total_descuento']) <= 0.01;
            if (!$cuadra) {
                $res['no_cuadran']++;
                $res['detalle'][] = $fila + ['estado' => 'no_cuadra'];
                continue;
            }

            $res['corregibles']++;
            $res['subtotal_antes'] += (float) $c['total_sin_impuestos']; $res['subtotal_despues'] += $subDespues;
            $res['iva_antes'] += $ivaAntes; $res['iva_despues'] += $ivaDespues;
            if (!$aplicar) {
                $res['detalle'][] = $fila + ['estado' => 'por_corregir'];
                continue;
            }

            try {
                $pg->beginTransaction();
                foreach ($cambios as $cm) {
                    $updDet->execute([$cm['base'], $cm['id']]);
                    foreach ($cm['imps'] as $im) {
                        $updImp->execute([$im['base'], $im['valor'], $im['id']]);
                    }
                }
                $updCab->execute([$subDespues, $idUsuario, $idCompra, $idEmpresa]);
                $this->generarXmlCompraGuardada($idCompra, $pg); // el PDF se arma desde detalle_xml
                $log->registrar(
                    $idUsuario, $idEmpresa, 'CORREGIR_DOBLE_DESCUENTO', 'compras_cabecera', $idCompra,
                    ['total_sin_impuestos' => (float) $c['total_sin_impuestos'], 'iva' => $ivaAntes],
                    ['total_sin_impuestos' => $subDespues, 'iva' => $ivaDespues]
                );
                $pg->commit();
                $res['corregidas']++;
                $res['detalle'][] = $fila + ['estado' => 'corregida'];
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                $res['detalle'][] = $fila + ['estado' => 'error', 'error' => substr($ex->getMessage(), 0, 200)];
                continue;
            }

            // Casilleros de la Declaración de IVA: solo si la compra ya los tenía (las migradas no los
            // generan). Fuera de la transacción: un fallo aquí no revierte la corrección ya guardada.
            try {
                $qCas->execute([$idEmpresa, $idCompra]);
                if ($qCas->fetchColumn()) {
                    (new \App\Services\modulos\ComprasService())->sincronizarCasilleros($idCompra);
                }
            } catch (Throwable $ex) { /* la compra ya quedó corregida; los casilleros se resincronizan al guardarla */ }
        }

        foreach (['subtotal_antes', 'subtotal_despues', 'iva_antes', 'iva_despues'] as $k) {
            $res[$k] = round($res[$k], 2);
        }
        return $res;
    }

    /** Arma el string del detalle_xml (sobre + comprobante factura) a partir de los datos ya migrados. */
    private function construirDetalleXmlCompra(array $c, array $dets, array $pagos): string
    {
        $amb    = ((string) $c['tipo_ambiente'] === '2') ? '2' : '1';
        $ambTxt = $amb === '2' ? 'PRODUCCION' : 'PRUEBAS';
        $cod    = trim((string) ($c['tipo_comprobante'] ?? '01')) ?: '01';
        $mapa   = ['01' => ['factura', 'infoFactura'], '03' => ['liquidacionCompra', 'infoLiquidacionCompra'], '04' => ['notaCredito', 'infoNotaCredito'], '05' => ['notaDebito', 'infoNotaDebito']];
        [$rootEl, $infoEl] = $mapa[$cod] ?? ['factura', 'infoFactura'];
        $fEmi   = ($c['fecha_emision'] ? date('d/m/Y', strtotime((string) $c['fecha_emision'])) : '');
        $fAut   = ($c['fecha_emision'] ? date('Y-m-d\TH:i:s', strtotime((string) $c['fecha_emision'])) . '-05:00' : '');
        $n2 = fn($v) => number_format((float) $v, 2, '.', '');
        $n6 = fn($v) => number_format((float) $v, 6, '.', '');

        $comp  = '<?xml version="1.0" encoding="UTF-8"?><' . $rootEl . ' id="comprobante" version="1.1.0">';
        $comp .= '<infoTributaria>';
        $comp .= '<ambiente>' . $amb . '</ambiente><tipoEmision>1</tipoEmision>';
        $comp .= '<razonSocial>' . self::xmlEsc($c['prov_razon']) . '</razonSocial>';
        $comp .= '<ruc>' . self::xmlEsc($c['prov_ruc']) . '</ruc>';
        $comp .= '<claveAcceso>' . self::xmlEsc($c['numero_autorizacion']) . '</claveAcceso>';
        $comp .= '<codDoc>' . $cod . '</codDoc>';
        $comp .= '<estab>' . self::xmlEsc($c['establecimiento_prov']) . '</estab>';
        $comp .= '<ptoEmi>' . self::xmlEsc($c['punto_emision_prov']) . '</ptoEmi>';
        $comp .= '<secuencial>' . self::xmlEsc($c['secuencial_prov']) . '</secuencial>';
        $comp .= '<dirMatriz>' . self::xmlEsc($c['prov_dir']) . '</dirMatriz>';
        $comp .= '</infoTributaria>';
        $comp .= '<' . $infoEl . '>';
        $comp .= '<fechaEmision>' . self::xmlEsc($fEmi) . '</fechaEmision>';
        $comp .= '<tipoIdentificacionComprador>04</tipoIdentificacionComprador>';
        $comp .= '<razonSocialComprador>' . self::xmlEsc($c['emp_razon']) . '</razonSocialComprador>';
        $comp .= '<identificacionComprador>' . self::xmlEsc($c['emp_ruc']) . '</identificacionComprador>';
        $comp .= '<direccionComprador>' . self::xmlEsc($c['emp_dir']) . '</direccionComprador>';
        // Documento modificado (solo NC '04' / ND '05')
        $docMod = trim((string) ($c['documento_modificado'] ?? ''));
        if (in_array($cod, ['04', '05'], true) && $docMod !== '') {
            $comp .= '<codDocModificado>01</codDocModificado>';
            $comp .= '<numDocModificado>' . self::xmlEsc($docMod) . '</numDocModificado>';
            $comp .= '<fechaEmisionDocSustento>' . self::xmlEsc($fEmi) . '</fechaEmisionDocSustento>';
        }
        $comp .= '<totalSinImpuestos>' . $n2($c['total_sin_impuestos']) . '</totalSinImpuestos>';
        $comp .= '<importeTotal>' . $n2($c['importe_total']) . '</importeTotal>';
        if ($pagos) {
            $comp .= '<pagos>';
            foreach ($pagos as $p) {
                $comp .= '<pago><formaPago>' . self::xmlEsc($p['forma_pago']) . '</formaPago><total>' . $n2($p['total']) . '</total>';
                $comp .= '<plazo>' . (int) $p['plazo'] . '</plazo><unidadTiempo>' . self::xmlEsc($p['unidad_tiempo'] ?: 'dias') . '</unidadTiempo></pago>';
            }
            $comp .= '</pagos>';
        }
        $comp .= '</' . $infoEl . '>';
        $comp .= '<detalles>';
        foreach ($dets as $d) {
            $imp = $d['imp'] ?? [];
            $comp .= '<detalle>';
            $comp .= '<codigoPrincipal>' . self::xmlEsc($d['codigo_principal']) . '</codigoPrincipal>';
            $comp .= '<descripcion>' . self::xmlEsc($d['descripcion']) . '</descripcion>';
            $comp .= '<cantidad>' . $n6($d['cantidad']) . '</cantidad>';
            $comp .= '<precioUnitario>' . $n6($d['precio_unitario']) . '</precioUnitario>';
            $comp .= '<descuento>' . $n2($d['descuento']) . '</descuento>';
            $comp .= '<precioTotalSinImpuesto>' . $n2($d['precio_total_sin_impuesto']) . '</precioTotalSinImpuesto>';
            $comp .= '<impuestos><impuesto>';
            $comp .= '<codigo>' . self::xmlEsc($imp['codigo_impuesto'] ?? '2') . '</codigo>';
            $comp .= '<codigoPorcentaje>' . self::xmlEsc($imp['codigo_porcentaje'] ?? '0') . '</codigoPorcentaje>';
            $comp .= '<tarifa>' . $n2($imp['tarifa'] ?? 0) . '</tarifa>';
            $comp .= '<baseImponible>' . $n2($imp['base_imponible'] ?? $d['precio_total_sin_impuesto']) . '</baseImponible>';
            $comp .= '<valor>' . $n2($imp['valor'] ?? 0) . '</valor>';
            $comp .= '</impuesto></impuestos>';
            $comp .= '</detalle>';
        }
        $comp .= '</detalles>';
        $comp .= '</' . $rootEl . '>';

        $x  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $x .= '<autorizaciones><autorizacion>';
        $x .= '<estado>AUTORIZADO</estado>';
        $x .= '<numeroAutorizacion>' . self::xmlEsc($c['numero_autorizacion']) . '</numeroAutorizacion>';
        $x .= '<fechaAutorizacion>' . self::xmlEsc($fAut) . '</fechaAutorizacion>';
        $x .= '<ambiente>' . $ambTxt . '</ambiente>';
        $x .= '<comprobante><![CDATA[' . $comp . ']]></comprobante>';
        $x .= '</autorizacion></autorizaciones>';
        return $x;
    }

    /**
     * Migra compras (cabecera + detalle + impuestos) resolviendo proveedor vía el mapa.
     * El cuerpo liga por codigo_documento. $limite>0 = solo pruebas.
     */
    private function migrarCompras(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'compras', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done      = $this->idsMigrados($pg, $idEmpresa, 'compras');
        $mapCompra = $this->mapaDe($pg, $idEmpresa, 'compras'); // id viejo → id compra nueva (para reconciliar en re-corrida)
        $mapProv   = $this->mapaDe($pg, $idEmpresa, 'proveedores');
        $insMap    = $this->stmtMap($pg,'compras');
        $provPorIdent = $this->proveedoresPorIdentificacion($pg, $idEmpresa);
        $oldProvRuc   = $mysql->prepare("SELECT ruc_proveedor FROM proveedores WHERE id_proveedor = :id LIMIT 1");

        // Ids válidos de sustento tributario en el sistema nuevo (para no romper la FK; viejo y nuevo comparten ids)
        $sustValidos = [];
        foreach ($pg->query("SELECT id FROM sustento_tributario") as $s) { $sustValidos[(int) $s['id']] = true; }
        // Claves ELECTRÓNICAS (49 díg.) ya usadas en la empresa → id de la compra dueña. El viejo a veces
        // repite la MISMA clave en varias compras (dato duplicado) y el índice único uq_compras_numaut_activo
        // (solo 49 díg.) lo rechaza (23505); la 2ª+ ocurrencia va con numero_autorizacion NULL. Se guarda el
        // id dueño para que al RECONCILIAR una compra no se anule su PROPIA clave. Las FÍSICAS (10 díg.) se
        // comparten entre documentos del talonario y NO se deduplican, así que no se cargan aquí.
        $authUsadas = [];
        foreach ($pg->query("SELECT id, numero_autorizacion FROM compras_cabecera WHERE id_empresa = " . (int) $idEmpresa . " AND eliminado = false AND numero_autorizacion IS NOT NULL AND length(regexp_replace(numero_autorizacion, '[^0-9]', '', 'g')) = 49") as $a) {
            $authUsadas[(string) $a['numero_autorizacion']] = (int) $a['id'];
        }
        // id_comprobante viejo -> código SRI (01 factura, 03 liquidación, 04 NC, 05 ND...). NO todos son facturas.
        $mapComprobante = [];
        foreach ($mysql->query("SELECT id_comprobante, codigo_comprobante FROM comprobantes_autorizados") as $cc2) {
            $mapComprobante[(int) $cc2['id_comprobante']] = trim((string) $cc2['codigo_comprobante']);
        }

        // Establecimiento propio por defecto = MATRIZ (menor código). Las compras las emite el
        // proveedor (su serie va en *_prov); nuestra atribución de sucursal se inicia en la matriz y
        // se corrige luego con el módulo "Reasignar establecimiento". Los demás documentos migrados
        // ya fijan id_establecimiento; compras faltaba (quedaba NULL).
        // Establecimiento propio de las compras: si se eligió un destino, va ahí; si no, la matriz.
        $idEstMatriz = $this->estabDestino !== null
            ? $this->getEstablecimientoId($idEmpresa, $this->estabDestino, $idUsuario)
            : ((int) $pg->query("SELECT id FROM empresa_establecimiento WHERE id_empresa = " . (int) $idEmpresa . " AND eliminado = false ORDER BY codigo ASC LIMIT 1")->fetchColumn() ?: null);

        $insCab = $pg->prepare(
            // estado = 'registrado' explícito: el DEFAULT de la columna es 'borrador',
            // un estado que Compras no usa. Desde que el listado lee el estado real
            // (aprobación de compras), dejarlo al DEFAULT mostraría las migradas como
            // borrador. Una compra migrada ya ocurrió: no se somete a aprobación.
            "INSERT INTO compras_cabecera (id_empresa, id_proveedor, establecimiento_prov, punto_emision_prov, secuencial_prov, numero_autorizacion, fecha_emision, fecha_registro, importe_total, total_sin_impuestos, total_descuento, propina, observaciones, tipo_registro, tipo_comprobante, documento_modificado, id_sustento_tributario, autorizacion_desde, autorizacion_hasta, fecha_caducidad, deducible, tipo_ambiente, id_usuario, created_by, id_establecimiento, estado)
             VALUES (:e, :prov, :est, :pto, :sec, :aut, :fe, :fr, :tot, :tsi, :tdes, :prop, :obs, :treg, :tcomp, :docmod, :sust, :ad, :ah, :fcad, :ded, :amb, :u, :cb, :idest, 'registrado') RETURNING id"
        );
        $insDet = $pg->prepare(
            "INSERT INTO compras_detalle (id_compra, id_producto, codigo_principal, descripcion, cantidad, precio_unitario, descuento, precio_total_sin_impuesto)
             VALUES (:c, NULL, :cod, :desc, :cant, :pu, :desc2, :base) RETURNING id"
        );
        $insImp = $pg->prepare(
            "INSERT INTO compras_detalle_impuestos (id_compra_detalle, codigo_impuesto, codigo_porcentaje, tarifa, base_imponible, valor)
             VALUES (:d, '2', :cp, :tar, :base, :val)"
        );
        $cuerpoStmt = $mysql->prepare("SELECT codigo_producto, detalle_producto, cantidad, precio, descuento, impuesto, det_impuesto, subtotal FROM cuerpo_compra WHERE codigo_documento = :cd");
        // (Re)construye el detalle + impuestos de una compra desde el cuerpo viejo. Se usa al
        // RECONCILIAR (re-corrida) para corregir corridas viejas que guardaron mal el IVA.
        $delDetImp = $pg->prepare("DELETE FROM compras_detalle_impuestos WHERE id_compra_detalle IN (SELECT id FROM compras_detalle WHERE id_compra = ?)");
        $delDet    = $pg->prepare("DELETE FROM compras_detalle WHERE id_compra = ?");
        // Al re-correr: actualiza el ambiente y los datos tributarios de una compra ya migrada, según la empresa actual
        $updCab = $pg->prepare("UPDATE compras_cabecera SET numero_autorizacion = :aut, tipo_ambiente = :amb, tipo_comprobante = :tcomp, documento_modificado = :docmod, id_sustento_tributario = :sust, autorizacion_desde = :ad, autorizacion_hasta = :ah, fecha_caducidad = :fcad, tipo_registro = :treg, deducible = :ded, total_sin_impuestos = :tsi, total_descuento = :tdes, id_establecimiento = COALESCE(id_establecimiento, :idest), updated_at = now(), updated_by = :u WHERE id = :id");
        // Formas de pago SRI de la compra: viejo formas_pago_compras → nuevo compras_pagos (enlaza por codigo_documento)
        $fpStmt  = $mysql->prepare("SELECT forma_pago, total_pago, plazo_pago, tiempo_pago FROM formas_pago_compras WHERE codigo_documento = :cd");
        $insPago = $pg->prepare("INSERT INTO compras_pagos (id_compra, forma_pago, total, plazo, unidad_tiempo) VALUES (?, ?, ?, ?, ?)");
        $delPago = $pg->prepare("DELETE FROM compras_pagos WHERE id_compra = ?");
        $migrarPagos = function (int $idCompra, string $codigoDoc) use ($fpStmt, $insPago, $delPago) {
            $delPago->execute([$idCompra]); // idempotente (re-correr no duplica)
            $fpStmt->execute([':cd' => $codigoDoc]);
            foreach ($fpStmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
                $fp = trim((string) $f['forma_pago']);
                if ($fp === '') { continue; }
                $ut = (stripos((string) $f['tiempo_pago'], 'mes') !== false) ? 'meses' : 'dias';
                $insPago->execute([$idCompra, $fp, (float) $f['total_pago'], (is_numeric($f['plazo_pago']) ? (int) $f['plazo_pago'] : 0), $ut]);
            }
        };
        // Info adicional de la compra: viejo detalle_adicional_compra (enlaza por codigo_documento,
        // igual que el cuerpo y las formas de pago) → nuevo compras_adicional. RENDIMIENTO: la tabla
        // vieja no tiene índice útil por documento y está en otro servidor, así que se precarga TODO
        // el RUC en UNA consulta y se agrupa por codigo_documento. Idempotente (delete+insert):
        // re-correr la migración completa la info adicional sin duplicarla.
        $insAdic = $pg->prepare("INSERT INTO compras_adicional (id_compra, nombre, valor) VALUES (?, ?, ?)");
        $delAdic = $pg->prepare("DELETE FROM compras_adicional WHERE id_compra = ?");
        $adicByDoc = null;
        $precargarAdic = function () use (&$adicByDoc, $mysql, $base): void {
            if ($adicByDoc !== null) { return; }
            $adicByDoc = [];
            $q = $mysql->query("SELECT codigo_documento, adicional_concepto, adicional_descripcion FROM detalle_adicional_compra WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . " ORDER BY id_detalle");
            foreach ($q as $r) {
                $adicByDoc[(string) $r['codigo_documento']][] = ['n' => $r['adicional_concepto'], 'd' => $r['adicional_descripcion']];
            }
        };
        $migrarAdic = function (int $idCompra, string $codigoDoc) use (&$adicByDoc, $precargarAdic, $insAdic, $delAdic): void {
            $precargarAdic();
            $delAdic->execute([$idCompra]); // idempotente (re-correr no duplica)
            foreach ($adicByDoc[$codigoDoc] ?? [] as $a) {
                $nom = trim((string) $a['n']);
                if ($nom === '') { continue; }
                $insAdic->execute([$idCompra, mb_substr($nom, 0, 300), mb_substr(trim((string) $a['d']), 0, 300)]);
            }
        };

        // Las liquidaciones de compra (id_comprobante = 3, código '03') NO se migran al
        // módulo de compras: tienen su propio módulo (migrarLiquidaciones → liquidaciones_cabecera).
        $sql = "SELECT id_encabezado_compra, codigo_documento, numero_documento, id_proveedor, aut_sri, fecha_compra, fecha_registro, total_compra, propina, id_sustento, `desde`, `hasta`, fecha_caducidad, tipo_comprobante, deducible_en, id_comprobante, factura_aplica_nc_nd
                  FROM encabezado_compra WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . " AND id_comprobante <> 3" . $this->clausulaFecha('fecha_compra', $desde, $hasta, $mysql) . " ORDER BY id_encabezado_compra";
        if ($limite > 0) {
            $sql .= " LIMIT " . (int) $limite;
        }
        $stmt = $mysql->query($sql);

        while ($ec = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ec['id_encabezado_compra'];
            // Campos tributarios (para insertar o, en re-corrida, actualizar)
            $tc   = strtoupper(trim((string) $ec['tipo_comprobante']));
            $treg = (strpos($tc, 'ELEC') !== false) ? 'electronico' : 'fisica'; // ELECTRÓNICA / FÍSICA
            $sust = isset($sustValidos[(int) $ec['id_sustento']]) ? (int) $ec['id_sustento'] : null;
            $ad   = ((int) $ec['desde'] > 0) ? str_pad((string) (int) $ec['desde'], 9, '0', STR_PAD_LEFT) : null;
            $ah   = ((int) $ec['hasta'] > 0) ? str_pad((string) (int) $ec['hasta'], 9, '0', STR_PAD_LEFT) : null;
            $ded  = (trim((string) $ec['deducible_en']) === '05') ? 'gasto_personal' : 'declaracion_iva'; // 04=deducible IVA, 05=gasto personal
            $tcomp = $mapComprobante[(int) $ec['id_comprobante']] ?? '01'; // 01 factura, 03 liquidación, 04 NC, 05 ND...
            // Documento que modifica (solo NC '04' / ND '05'): viejo factura_aplica_nc_nd (ya viene con guiones)
            $docmod = in_array($tcomp, ['04', '05'], true) ? (trim((string) $ec['factura_aplica_nc_nd']) ?: null) : null;
            // Autorización SRI: física (10 díg.) se conserva tal cual; electrónica (49 díg.) es única por
            // empresa (índice) → se dedup contra otras compras (no contra sí misma).
            $aut = self::numAutorizacion($ec['aut_sri']);
            $autEsElectronica = ($aut !== null && strlen(preg_replace('/\D/', '', $aut)) === 49);
            // Ya migrada: reconciliar ambiente + datos tributarios con la configuración ACTUAL de la empresa (re-corrida)
            if (isset($mapCompra[(string) $old])) {
                $idExist = (int) $mapCompra[(string) $old];
                // dedup electrónica excluyendo la PROPIA compra (su clave ya está en $authUsadas apuntando a sí misma)
                $autRec = ($autEsElectronica && isset($authUsadas[$aut]) && $authUsadas[$aut] !== $idExist) ? null : $aut;
                try {
                    $pg->beginTransaction();
                    // Totales de cabecera desde el cuerpo viejo (subtotal YA es neto → no restar descuento):
                    // re-migrar CORRIGE también el total_sin_impuestos/total_descuento de corridas viejas.
                    $cuerpoStmt->execute([':cd' => $ec['codigo_documento']]);
                    $lineasRec = $cuerpoStmt->fetchAll(PDO::FETCH_ASSOC);
                    $tsiRec = 0.0; $tdesRec = 0.0;
                    foreach ($lineasRec as $l) { $tsiRec += (float) $l['subtotal']; $tdesRec += (float) $l['descuento']; }
                    $updCab->execute([':aut' => $autRec, ':amb' => $this->ambienteEmpresa($pg, $idEmpresa), ':tcomp' => $tcomp, ':docmod' => $docmod, ':sust' => $sust, ':ad' => $ad, ':ah' => $ah, ':fcad' => self::fechaCorta($ec['fecha_caducidad']), ':treg' => $treg, ':ded' => $ded, ':tsi' => round($tsiRec, 2), ':tdes' => round($tdesRec, 2), ':idest' => $idEstMatriz, ':u' => $idUsuario, ':id' => $idExist]);
                    if ($autEsElectronica && $autRec !== null) { $authUsadas[$aut] = $idExist; }
                    // Rehacer detalle + impuestos desde el cuerpo viejo: corrige el IVA de corridas
                    // viejas que usaban `impuesto` (siempre '2'=12%) en vez de `det_impuesto`.
                    $delDetImp->execute([$idExist]);
                    $delDet->execute([$idExist]);
                    foreach ($lineasRec as $l) {
                        // cuerpo_compra.subtotal YA viene neto (cantidad·precio − descuento): NO restar el descuento otra vez.
                        $base_i = (float) $l['subtotal'];
                        $insDet->execute([
                            ':c' => $idExist, ':cod' => (string) $l['codigo_producto'],
                            ':desc' => (string) ($l['detalle_producto'] ?: $l['codigo_producto'] ?: 'ITEM'),
                            ':cant' => (float) $l['cantidad'], ':pu' => (float) $l['precio'],
                            ':desc2' => (float) $l['descuento'], ':base' => round($base_i, 2),
                        ]);
                        $idDet = (int) $insDet->fetchColumn();
                        $cod = (trim((string) $l['impuesto']) === '2') ? trim((string) $l['det_impuesto']) : '0';
                        if (!isset(self::IVA_PCT[$cod])) { $cod = '0'; }
                        $pct = self::IVA_PCT[$cod];
                        $insImp->execute([':d' => $idDet, ':cp' => $cod, ':tar' => $pct, ':base' => round($base_i, 2), ':val' => round($base_i * $pct / 100, 2)]);
                    }
                    $migrarPagos($idExist, (string) $ec['codigo_documento']); // formas de pago SRI
                    $migrarAdic($idExist, (string) $ec['codigo_documento']); // info adicional
                    $this->generarXmlCompraGuardada($idExist, $pg); // reconstruye detalle_xml (PDF/descarga XML)
                    $pg->commit();
                } catch (Throwable $ex) {
                    if ($pg->inTransaction()) { $pg->rollBack(); }
                    $res['errores']++;
                    if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); }
                }
                $res['ya_migrados']++;
                continue;
            }
            $idProv = $this->resolverOCrearProveedor($provPorIdent, $mapProv, (int) $ec['id_proveedor'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idProv) { $res['omitidos']++; continue; } // proveedor no migrado

            $num = explode('-', trim((string) $ec['numero_documento']));
            $est = str_pad($num[0] ?? '', 3, '0', STR_PAD_LEFT);
            $pto = str_pad($num[1] ?? '', 3, '0', STR_PAD_LEFT);
            $sec = str_pad(preg_replace('/\D+/', '', $num[2] ?? ''), 9, '0', STR_PAD_LEFT);

            // Clave de identidad de la compra: proveedor + número (estab-punto-secuencial) + tipo de
            // comprobante + FECHA DE EMISIÓN. Sin tipo, una NC(04) hacía match con la factura(01) del mismo
            // número (numeraciones SRI independientes). Sin fecha, el viejo REUSA el mismo número entre años
            // (ej. factura 001-001-000000001 en 2021 y en 2024) y el 2º documento se colapsaba/perdía.
            // Verificado en la base vieja: 61 grupos factura/NC mismo número, y 29 grupos mismo número+tipo
            // con fechas distintas. Con esta clave, cada documento real se migra por separado.
            $fe = substr((string) $ec['fecha_compra'], 0, 10);
            $ye = $this->docExistente($pg, 'compras_cabecera', ['id_empresa' => $idEmpresa, 'id_proveedor' => $idProv, 'establecimiento_prov' => $est, 'punto_emision_prov' => $pto, 'secuencial_prov' => $sec, 'tipo_comprobante' => $tcomp, 'fecha_emision' => $fe]);
            if ($ye) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, $ye, "$est-$pto-$sec", $idUsuario); continue; }

            try {
                $pg->beginTransaction();
                $cuerpoStmt->execute([':cd' => $ec['codigo_documento']]);
                $lineas = $cuerpoStmt->fetchAll(PDO::FETCH_ASSOC);
                $tsi = 0.0; $tdes = 0.0;
                foreach ($lineas as $l) { $tsi += (float) $l['subtotal']; $tdes += (float) $l['descuento']; } // cuerpo_compra.subtotal ya es NETO

                // $aut / $autEsElectronica ya calculados arriba. Solo las electrónicas (49 díg.) se deduplican
                // (evita 23505); las físicas (10 díg., compartidas por talonario) se conservan siempre.
                $autIns = ($autEsElectronica && isset($authUsadas[$aut])) ? null : $aut;
                $insCab->execute([
                    ':e' => $idEmpresa, ':prov' => $idProv, ':est' => $est, ':pto' => $pto, ':sec' => $sec,
                    ':aut' => $autIns, ':fe' => $fe,
                    ':fr' => substr((string) $ec['fecha_registro'], 0, 19) ?: null, ':tot' => (float) $ec['total_compra'],
                    ':tsi' => round($tsi, 2), ':tdes' => round($tdes, 2), ':prop' => (float) $ec['propina'],
                    ':obs' => null, ':treg' => $treg, ':tcomp' => $tcomp, ':docmod' => $docmod, ':sust' => $sust, ':ad' => $ad, ':ah' => $ah,
                    ':fcad' => self::fechaCorta($ec['fecha_caducidad']), ':ded' => $ded,
                    ':amb' => $this->ambienteEmpresa($pg, $idEmpresa), ':u' => $idUsuario, ':cb' => $idUsuario, ':idest' => $idEstMatriz,
                ]);
                $idCompra = (int) $insCab->fetchColumn();
                if ($autEsElectronica && $autIns !== null) { $authUsadas[$aut] = $idCompra; }

                foreach ($lineas as $l) {
                    // cuerpo_compra.subtotal YA viene neto (cantidad·precio − descuento): NO restar el descuento otra vez.
                    $base_i = (float) $l['subtotal'];
                    $insDet->execute([
                        ':c' => $idCompra, ':cod' => (string) $l['codigo_producto'], ':desc' => (string) ($l['detalle_producto'] ?: $l['codigo_producto'] ?: 'ITEM'),
                        ':cant' => (float) $l['cantidad'], ':pu' => (float) $l['precio'], ':desc2' => (float) $l['descuento'], ':base' => round($base_i, 2),
                    ]);
                    $idDet = (int) $insDet->fetchColumn();
                    // OJO: en el viejo `impuesto` es el CÓDIGO DEL IMPUESTO SRI (2=IVA, 3=ICE), NO la
                    // tarifa; el codigoPorcentaje (0,2,3,4,5,6,7,8,10) vive en `det_impuesto`. Usar
                    // `impuesto` daba siempre '2' => 12%, cuando lo real suele ser '4' => 15%.
                    $cod = (trim((string) $l['impuesto']) === '2') ? trim((string) $l['det_impuesto']) : '0';
                    if (!isset(self::IVA_PCT[$cod])) { $cod = '0'; } // ICE u otro: sin IVA
                    $pct = self::IVA_PCT[$cod];
                    $insImp->execute([':d' => $idDet, ':cp' => $cod, ':tar' => $pct, ':base' => round($base_i, 2), ':val' => round($base_i * $pct / 100, 2)]);
                }

                $migrarPagos($idCompra, (string) $ec['codigo_documento']); // formas de pago SRI
                $migrarAdic($idCompra, (string) $ec['codigo_documento']); // info adicional
                $this->generarXmlCompraGuardada($idCompra, $pg); // reconstruye detalle_xml (PDF/descarga XML)
                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idCompra, ':cn' => "$est-$pto-$sec", ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); }
            }
        }
        // Cruce retención de compra → factura de compra: ahora que las compras existen, se completa el
        // id_compra de las retenciones ya migradas que sustentan contra ellas (retenciones se migran antes).
        $res['retenciones_cruzadas'] = $this->cruzarRetencionesConCompras($pg, $idEmpresa);
        return $res;
    }

    /** Migra notas de crédito (cabecera + detalle + impuestos). Mismo patrón que facturas. */
    private function migrarNotasCredito(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'notas_credito', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done       = $this->idsMigrados($pg, $idEmpresa, 'notas_credito');
        $mapCliente = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $mapProd    = $this->mapaDe($pg, $idEmpresa, 'productos');
        $insMap     = $this->stmtMap($pg,'notas_credito');
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $oldCliRuc   = $mysql->prepare("SELECT ruc FROM clientes WHERE id = :id LIMIT 1");

        // Info adicional: viejo detalle_adicional_nc → nuevo notas_credito_adicional. La NC destino
        // NO tiene columna de vendedor ni tabla de formas de pago (las NC no llevan <pagos>), así que
        // solo se completa la info adicional. RENDIMIENTO: detalle_adicional_nc no tiene índice útil
        // → se PRECARGA una vez el tenant en memoria (por serie|secuencial), carga perezosa.
        $insAdicNc = $pg->prepare("INSERT INTO notas_credito_adicional (id_nota_credito, nombre, valor) VALUES (?, ?, ?)");
        $delAdicNc = $pg->prepare("DELETE FROM notas_credito_adicional WHERE id_nota_credito = ?");
        $adicMapNc = null;
        $migrarAdicNc = function (int $idNc, array $ec) use ($mysql, $base, &$adicMapNc, $insAdicNc, $delAdicNc): void {
            if ($adicMapNc === null) {
                $adicMapNc = [];
                $q = $mysql->query("SELECT serie_nc, secuencial_nc, adicional_concepto, adicional_descripcion FROM detalle_adicional_nc WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . " ORDER BY id_detalle");
                foreach ($q as $r) { $adicMapNc[$r['serie_nc'] . '|' . (int) $r['secuencial_nc']][] = ['n' => $r['adicional_concepto'], 'd' => $r['adicional_descripcion']]; }
            }
            $delAdicNc->execute([$idNc]); // idempotente
            foreach ($adicMapNc[$ec['serie_nc'] . '|' . (int) $ec['secuencial_nc']] ?? [] as $a) {
                $nom = trim((string) $a['n']);
                if ($nom === '') { continue; }
                $insAdicNc->execute([$idNc, mb_substr($nom, 0, 300), mb_substr(trim((string) $a['d']), 0, 300)]);
            }
        };
        // NC ya migradas por la herramienta (vinculado IS NOT TRUE): al re-correr se les completa la info adicional.
        $mapNc = [];
        $qMapNc = $pg->prepare("SELECT id_origen, id_destino FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'notas_credito' AND vinculado IS NOT TRUE");
        $qMapNc->execute([$idEmpresa]);
        foreach ($qMapNc->fetchAll(PDO::FETCH_ASSOC) as $r) { $mapNc[(string) $r['id_origen']] = (int) $r['id_destino']; }

        $insCab = $pg->prepare(
            "INSERT INTO notas_credito_cabecera (id_empresa, id_establecimiento, id_punto_emision, id_cliente, id_usuario, fecha_emision, establecimiento, punto_emision, secuencial, cod_doc_modificado, num_doc_modificado, fecha_emision_docs_sustento, motivo, total_sin_impuestos, total_descuento, importe_total, estado, estado_correo, clave_acceso, tipo_ambiente, created_by)
             VALUES (:e, :est, :pto, :cli, :u, :fe, :estc, :ptoc, :sec, '01', :ndm, :fds, :mot, :tsi, :tdes, :tot, :estado, :ecorreo, :clave, :amb, :cb) RETURNING id"
        );
        $insDet = $pg->prepare(
            "INSERT INTO notas_credito_detalle (id_nota_credito, id_producto, codigo_principal, descripcion, cantidad, precio_unitario, descuento, precio_total_sin_impuesto)
             VALUES (:n, :prod, :cod, :desc, :cant, :pu, :desc2, :baseCol) RETURNING id"
        );
        $insImp = $pg->prepare(
            "INSERT INTO notas_credito_detalle_impuestos (id_nota_credito_detalle, codigo_impuesto, codigo_porcentaje, tarifa, base_imponible, valor)
             VALUES (:d, '2', :cp, :tar, :base, :val)"
        );
        $cuerpoStmt = $mysql->prepare("SELECT id_producto, cantidad_nc, valor_unitario_nc, subtotal_nc, descuento, tarifa_iva, codigo_producto, nombre_producto FROM cuerpo_nc WHERE ruc_empresa = :r AND serie_nc = :s AND secuencial_nc = :sec");
        // Ambiente: el de la EMPRESA, como el resto de documentos migrados. Antes se tomaba
        // encabezado_nc.ambiente ('2' → producción, cualquier otro → pruebas), pero el viejo deja
        // ambiente = 0 en NC autorizadas (p. ej. 001-101-000002406 de 1792708389001): se migraban en
        // pruebas y no aparecían en el listado de una empresa en producción. Al re-correr se corrige.
        $ambNc = $this->ambienteEmpresa($pg, $idEmpresa);
        $updEstadoNc = $pg->prepare("UPDATE notas_credito_cabecera SET estado = ?, estado_correo = ?, tipo_ambiente = ?, updated_at = now(), updated_by = ? WHERE id = ?");

        $sql = "SELECT id_encabezado_nc, ruc_empresa, fecha_nc, serie_nc, secuencial_nc, factura_modificada, id_cliente, estado_sri, total_nc, ambiente, aut_sri, motivo, fecha_factura
                  FROM encabezado_nc WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . $this->clausulaFecha('fecha_nc', $desde, $hasta, $mysql) . " ORDER BY id_encabezado_nc";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ec = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ec['id_encabezado_nc'];

            // Ya migrada por la herramienta: reconciliar info adicional (completa re-corridas viejas).
            if (isset($mapNc[(string) $old])) {
                try {
                    $pg->beginTransaction();
                    $migrarAdicNc($mapNc[(string) $old], $ec);
                    $estadoNcRec = $this->estadoFacturaSri((string) $ec['estado_sri']);
                    $updEstadoNc->execute([$estadoNcRec, $this->estadoCorreoSri($estadoNcRec), $ambNc, $idUsuario, $mapNc[(string) $old]]);
                    $pg->commit();
                    $res['ya_migrados']++;
                } catch (Throwable $ex) {
                    if ($pg->inTransaction()) { $pg->rollBack(); }
                    $res['errores']++;
                    if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); }
                }
                continue;
            }
            if ($this->yaMigradoDoc($idEmpresa, 'notas_credito', 'notas_credito_cabecera', $old, $pg)) { $res['ya_migrados']++; continue; }
            $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ec['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idCliente) { $res['omitidos']++; continue; }

            $serie = trim((string) $ec['serie_nc']);
            $partes = explode('-', $serie);
            $estab = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto   = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $sec   = str_pad(preg_replace('/\D+/', '', (string) $ec['secuencial_nc']), 9, '0', STR_PAD_LEFT);
            $ye = $this->docExistente($pg, 'notas_credito_cabecera', ['id_empresa' => $idEmpresa, 'establecimiento' => $estab, 'punto_emision' => $pto, 'secuencial' => $sec]);
            if ($ye) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, $ye, "$estab-$pto-$sec", $idUsuario); continue; }
            $fe    = substr((string) $ec['fecha_nc'], 0, 10);
            $fds   = substr((string) $ec['fecha_factura'], 0, 10);
            if ($fds === '' || strpos($fds, '0000') === 0) { $fds = $fe; }

            try {
                $pg->beginTransaction();
                $idEst = $this->getEstablecimientoId($idEmpresa, $estab, $idUsuario);
                $idPto = $this->getPuntoEmisionId($idEmpresa, $estab, $pto, $idUsuario);
                $cuerpoStmt->execute([':r' => $ec['ruc_empresa'], ':s' => $serie, ':sec' => $ec['secuencial_nc']]);
                $lineas = $cuerpoStmt->fetchAll(PDO::FETCH_ASSOC);
                $tsi = 0.0; $tdes = 0.0;
                foreach ($lineas as $l) { $tsi += (float) $l['subtotal_nc'] - (float) $l['descuento']; $tdes += (float) $l['descuento']; }

                $insCab->execute([
                    ':e' => $idEmpresa, ':est' => $idEst, ':pto' => $idPto, ':cli' => $idCliente, ':u' => $idUsuario,
                    ':fe' => $fe, ':estc' => $estab, ':ptoc' => $pto, ':sec' => $sec, ':ndm' => (string) $ec['factura_modificada'],
                    ':fds' => $fds, ':mot' => (string) ($ec['motivo'] ?: 'Migración'), ':tsi' => round($tsi, 2), ':tdes' => round($tdes, 2),
                    ':tot' => (float) $ec['total_nc'], ':estado' => ($estadoNc = $this->estadoFacturaSri((string) $ec['estado_sri'])),
                    ':ecorreo' => $this->estadoCorreoSri($estadoNc),
                    ':clave' => $this->claveLibre($pg, 'notas_credito_cabecera', $idEmpresa, self::claveAcceso($ec['aut_sri'])), ':amb' => $ambNc, ':cb' => $idUsuario,
                ]);
                $idNc = (int) $insCab->fetchColumn();

                foreach ($lineas as $l) {
                    $base_i = (float) $l['subtotal_nc'] - (float) $l['descuento'];
                    $insDet->execute([
                        ':n' => $idNc, ':prod' => $mapProd[(string) $l['id_producto']] ?? null, ':cod' => (string) $l['codigo_producto'],
                        ':desc' => (string) $l['nombre_producto'], ':cant' => (float) $l['cantidad_nc'], ':pu' => (float) $l['valor_unitario_nc'],
                        ':desc2' => (float) $l['descuento'], ':baseCol' => round($base_i, 2),
                    ]);
                    $idDet = (int) $insDet->fetchColumn();
                    $cod = trim((string) $l['tarifa_iva']);
                    $pct = self::IVA_PCT[$cod] ?? 0;
                    $insImp->execute([':d' => $idDet, ':cp' => ($cod === '' ? '0' : $cod), ':tar' => $pct, ':base' => round($base_i, 2), ':val' => round($base_i * $pct / 100, 2)]);
                }

                $migrarAdicNc($idNc, $ec); // info adicional

                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idNc, ':cn' => "$estab-$pto-$sec", ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); }
            }
        }
        return $res;
    }

    /** Migra retenciones de compra (cabecera + detalle) resolviendo proveedor vía el mapa. */
    private function migrarRetencionesCompra(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'retenciones_compra', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done    = $this->idsMigrados($pg, $idEmpresa, 'retenciones_compra');
        $mapProv = $this->mapaDe($pg, $idEmpresa, 'proveedores');
        $insMap  = $this->stmtMap($pg,'retenciones_compra');
        $provPorIdent = $this->proveedoresPorIdentificacion($pg, $idEmpresa);
        $oldProvRuc   = $mysql->prepare("SELECT ruc_proveedor FROM proveedores WHERE id_proveedor = :id LIMIT 1");

        $insCab = $pg->prepare(
            "INSERT INTO retencion_compra_cabecera (id_empresa, id_proveedor, id_usuario, id_establecimiento, id_punto_emision, fecha_emision, establecimiento, punto_emision, secuencial, clave_acceso, numero_autorizacion, tipo_ambiente, tipo_doc_sustento, num_doc_sustento, fecha_emision_doc_sustento, total_retenido, periodo_fiscal, estado, estado_correo, created_by)
             VALUES (:e, :prov, :u, :est, :pto, :fe, :estc, :ptoc, :sec, :clave, :aut, :amb, :tds, :nds, :fds, :tot, :per, :estado, :ecorreo, :cb) RETURNING id"
        );
        $insDet = $pg->prepare(
            "INSERT INTO retencion_compra_detalle (id_empresa, id_retencion, codigo_impuesto, codigo_retencion, concepto, base_imponible, porcentaje_retener, valor_retenido)
             VALUES (:e, :r, :ci, :cr, :con, :bi, :pct, :val)"
        );
        $cuerpoStmt = $mysql->prepare("SELECT codigo_impuesto, impuesto, id_retencion, base_imponible, porcentaje_retencion, valor_retenido, nombre_retencion, ejercicio_fiscal FROM cuerpo_retencion WHERE ruc_empresa = :r AND serie_retencion = :s AND secuencial_retencion = :sec");
        // Reconciliación al re-correr: completa periodo_fiscal/estado y reconstruye el detalle de las ya migradas.
        // Solo se reconcilian las que la migración INSERTÓ: las vinculadas por número son retenciones
        // propias del sistema nuevo y una re-migración no debe pisar su estado, total ni detalle.
        $mapRetC = [];
        $vincRetC = [];
        $qMap = $pg->prepare("SELECT id_origen, id_destino, vinculado FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'retenciones_compra'");
        $qMap->execute([$idEmpresa]);
        foreach ($qMap->fetchAll(PDO::FETCH_ASSOC) as $m) {
            if ($m['vinculado'] === true || $m['vinculado'] === 't' || $m['vinculado'] === 1 || $m['vinculado'] === '1') {
                $vincRetC[(string) $m['id_origen']] = true;
            } else {
                $mapRetC[(string) $m['id_origen']] = (int) $m['id_destino'];
            }
        }
        $estadoActual = $pg->prepare("SELECT estado FROM retencion_compra_cabecera WHERE id = ?");
        $updCab  =$pg->prepare("UPDATE retencion_compra_cabecera SET id_proveedor = ?, fecha_emision = ?, periodo_fiscal = ?, estado = ?, estado_correo = ?, total_retenido = ?, tipo_ambiente = ?, updated_at = now(), updated_by = ? WHERE id = ?");
        $delDet  = $pg->prepare("DELETE FROM retencion_compra_detalle WHERE id_retencion = ?");

        $sql = "SELECT id_encabezado_retencion, ruc_empresa, id_proveedor, serie_retencion, secuencial_retencion, total_retencion, aut_sri, fecha_emision, fecha_documento, tipo_comprobante, numero_comprobante, ambiente, estado_sri
                  FROM encabezado_retencion WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . $this->clausulaFecha('fecha_emision', $desde, $hasta, $mysql) . " ORDER BY id_encabezado_retencion";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ec = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ec['id_encabezado_retencion'];
            if (isset($vincRetC[(string) $old])) { $res['ya_migrados']++; continue; } // retención nativa: no se toca
            $idRetExist = $mapRetC[(string) $old] ?? null;
            if ($idRetExist) {
                // Una migrada en borrador (PENDIENTE en el sistema anterior) que ya se envió o autorizó
                // desde el sistema nuevo no se regresa a borrador ni se le reconstruye el detalle.
                $estadoActual->execute([(int) $idRetExist]);
                $estAct = $estadoActual->fetchColumn();
                if ($estAct !== false && $estAct !== 'borrador'
                    && $this->estadoRetencionSri((string) $ec['estado_sri']) === 'borrador') {
                    $res['ya_migrados']++;
                    $res['conservadas'] = ($res['conservadas'] ?? 0) + 1;
                    continue;
                }
            }
            $idProv = $this->resolverOCrearProveedor($provPorIdent, $mapProv, (int) $ec['id_proveedor'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idProv) { $res['omitidos']++; continue; }

            $serie = trim((string) $ec['serie_retencion']);
            $partes = explode('-', $serie);
            $estab = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto   = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $sec   = str_pad(preg_replace('/\D+/', '', (string) $ec['secuencial_retencion']), 9, '0', STR_PAD_LEFT);
            if (!$idRetExist) {
                $ye = $this->docExistente($pg, 'retencion_compra_cabecera', ['id_empresa' => $idEmpresa, 'establecimiento' => $estab, 'punto_emision' => $pto, 'secuencial' => $sec]);
                if ($ye) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, $ye, "$estab-$pto-$sec", $idUsuario); continue; }
            }
            $fe    = substr((string) $ec['fecha_emision'], 0, 10);
            $fds   = substr((string) $ec['fecha_documento'], 0, 10);
            if ($fds === '' || strpos($fds, '0000') === 0) { $fds = $fe; }
            // Periodo fiscal MM/YYYY desde la fecha (fallback al ejercicio_fiscal del cuerpo).
            $per = ($fe !== '' && strpos($fe, '0000') !== 0) ? (substr($fe, 5, 2) . '/' . substr($fe, 0, 4)) : '';
            // Estado desde el estado_sri del viejo: AUTORIZADO→autorizada, ANULAD*→anulada,
            // PENDIENTE (y demás no autorizados)→borrador.
            $estado = $this->estadoRetencionSri((string) $ec['estado_sri']);

            try {
                $pg->beginTransaction();
                $cuerpoStmt->execute([':r' => $ec['ruc_empresa'], ':s' => $serie, ':sec' => $ec['secuencial_retencion']]);
                $lineas = $cuerpoStmt->fetchAll(PDO::FETCH_ASSOC);
                if ($per === '' && !empty($lineas[0]['ejercicio_fiscal'])) { $per = (string) $lineas[0]['ejercicio_fiscal']; }
                $per = $per ?: '01/1900';

                if ($idRetExist) { // re-correr: reconciliar cabecera + reconstruir detalle
                    $idRet = (int) $idRetExist;
                    $updCab->execute([$idProv, $fe, $per, $estado, $this->estadoCorreoSri($estado), (float) $ec['total_retencion'], $this->ambienteEmpresa($pg, $idEmpresa), $idUsuario, $idRet]);
                    $delDet->execute([$idRet]);
                    $res['ya_migrados']++;
                } else {
                    $idEst = $this->getEstablecimientoId($idEmpresa, $estab, $idUsuario);
                    $idPto = $this->getPuntoEmisionId($idEmpresa, $estab, $pto, $idUsuario);
                    $insCab->execute([
                        ':e' => $idEmpresa, ':prov' => $idProv, ':u' => $idUsuario, ':est' => $idEst, ':pto' => $idPto,
                        ':fe' => $fe, ':estc' => $estab, ':ptoc' => $pto, ':sec' => $sec, ':clave' => $this->claveLibre($pg, 'retencion_compra_cabecera', $idEmpresa, self::claveAcceso($ec['aut_sri'])),
                        ':aut' => self::numAutorizacion($ec['aut_sri']), ':amb' => $this->ambienteEmpresa($pg, $idEmpresa),
                        ':tds' => (string) ($ec['tipo_comprobante'] ?: '01'), ':nds' => self::nz($ec['numero_comprobante']),
                        ':fds' => $fds, ':tot' => (float) $ec['total_retencion'], ':per' => $per, ':estado' => $estado, ':ecorreo' => $this->estadoCorreoSri($estado), ':cb' => $idUsuario,
                    ]);
                    $idRet = (int) $insCab->fetchColumn();
                    $res['migrados']++;
                }

                foreach ($lineas as $l) {
                    // codigo_impuesto = TIPO SRI (1 renta / 2 iva / 6 isd) desde el texto viejo `impuesto`;
                    // codigo_retencion = el código SRI específico del viejo `codigo_impuesto` (312, 304…).
                    $insDet->execute([
                        ':e' => $idEmpresa, ':r' => $idRet, ':ci' => self::tipoImpuestoRet($l['impuesto']),
                        ':cr' => trim((string) $l['codigo_impuesto']), ':con' => self::nz($l['nombre_retencion']),
                        ':bi' => (float) $l['base_imponible'], ':pct' => (float) $l['porcentaje_retencion'], ':val' => (float) $l['valor_retenido'],
                    ]);
                }

                if (!$idRetExist) { $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idRet, ':cn' => "$estab-$pto-$sec", ':vin' => 'f', ':cb' => $idUsuario]); }
                $pg->commit();
                $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        // Cruce con el documento sustentado: factura de compra (id_compra) o liquidación (id_liquidacion).
        // Se corre también al final de Compras y Liquidaciones, porque el orden por defecto migra las
        // retenciones ANTES que ellas.
        $res['cruzadas_compra'] = $this->cruzarRetencionesConCompras($pg, $idEmpresa);
        $res['cruzadas_liquidacion'] = $this->cruzarRetencionesConLiquidaciones($pg, $idEmpresa);
        return $res;
    }

    /**
     * Cruza las retenciones de compra migradas con su factura de compra: llena id_compra buscando la
     * compra del MISMO proveedor cuyo número del proveedor (establecimiento_prov-punto_emision_prov-
     * secuencial_prov, solo dígitos) coincide con el num_doc_sustento de la retención. Idempotente
     * (solo toca id_compra NULL). Se llama al final de migrarRetencionesCompra Y de migrarCompras
     * (el orden por defecto migra retenciones antes que compras, así que quien corra 2º completa el enlace).
     */
    private function cruzarRetencionesConCompras(PDO $pg, int $idEmpresa): int
    {
        try {
            $st = $pg->prepare(
                "UPDATE retencion_compra_cabecera rc
                    SET id_compra = c.id, updated_at = now()
                   FROM compras_cabecera c
                  WHERE rc.id_empresa = :e AND rc.eliminado = false AND rc.id_compra IS NULL
                    AND rc.tipo_doc_sustento IS DISTINCT FROM '03'
                    AND rc.num_doc_sustento IS NOT NULL AND rc.num_doc_sustento <> ''
                    AND c.id_empresa = rc.id_empresa AND c.eliminado = false
                    AND c.id_proveedor = rc.id_proveedor
                    AND (COALESCE(c.establecimiento_prov,'') || COALESCE(c.punto_emision_prov,'') || COALESCE(c.secuencial_prov,''))
                        = regexp_replace(rc.num_doc_sustento, '[^0-9]', '', 'g')"
            );
            $st->execute([':e' => $idEmpresa]);
            return $st->rowCount();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Cruza las retenciones de compra que sustentan contra una LIQUIDACIÓN de compra (tipo_doc_sustento
     * '03'): llena id_liquidacion emparejando mismo proveedor + número (establecimiento||punto_emision||
     * secuencial de liquidaciones_cabecera, solo dígitos) con el num_doc_sustento. Idempotente. Se llama
     * al final de migrarRetencionesCompra Y de migrarLiquidaciones (retenciones se migran antes).
     */
    private function cruzarRetencionesConLiquidaciones(PDO $pg, int $idEmpresa): int
    {
        try {
            $st = $pg->prepare(
                "UPDATE retencion_compra_cabecera rc
                    SET id_liquidacion = l.id, updated_at = now()
                   FROM liquidaciones_cabecera l
                  WHERE rc.id_empresa = :e AND rc.eliminado = false AND rc.id_liquidacion IS NULL
                    AND rc.tipo_doc_sustento = '03'
                    AND rc.num_doc_sustento IS NOT NULL AND rc.num_doc_sustento <> ''
                    AND l.id_empresa = rc.id_empresa AND l.eliminado = false
                    AND l.id_proveedor = rc.id_proveedor
                    AND (COALESCE(l.establecimiento,'') || COALESCE(l.punto_emision,'') || COALESCE(l.secuencial,''))
                        = regexp_replace(rc.num_doc_sustento, '[^0-9]', '', 'g')"
            );
            $st->execute([':e' => $idEmpresa]);
            return $st->rowCount();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Cruza los pagos (egresos) migrados con su LIQUIDACIÓN de compra: llena id_referencia_documento de las
     * líneas tipo 'LIQUIDACION' que migrarEgresos dejó sin documento porque la liquidación aún no estaba
     * migrada. Empareja por número (establecimiento||punto_emision||secuencial, 15 dígitos) dentro de la
     * empresa; ante números repetidos prefiere el ambiente del egreso y luego su proveedor (misma regla que
     * $liqDe en migrarEgresos) y, si sigue ambiguo, no enlaza. Solo toca egresos del mapa de migración.
     * Idempotente (solo líneas sin documento). Se llama al final de migrarLiquidaciones.
     */
    private function cruzarEgresosConLiquidaciones(PDO $pg, int $idEmpresa): int
    {
        try {
            $st = $pg->prepare(
                "UPDATE egresos_detalle d
                    SET id_referencia_documento = x.id_liq
                   FROM (
                        SELECT d2.id AS id_det,
                               CASE
                                 WHEN COUNT(l.id) = 1 THEN MIN(l.id)
                                 WHEN COUNT(l.id) FILTER (WHERE l.tipo_ambiente = e.tipo_ambiente) = 1
                                      THEN MIN(l.id) FILTER (WHERE l.tipo_ambiente = e.tipo_ambiente)
                                 WHEN COUNT(l.id) FILTER (WHERE l.tipo_ambiente = e.tipo_ambiente AND l.id_proveedor = e.id_proveedor) = 1
                                      THEN MIN(l.id) FILTER (WHERE l.tipo_ambiente = e.tipo_ambiente AND l.id_proveedor = e.id_proveedor)
                               END AS id_liq
                          FROM egresos_detalle d2
                          JOIN egresos_cabecera e    ON e.id = d2.id_egreso
                          JOIN migracion_mysql_map m ON m.id_empresa = e.id_empresa AND m.entidad = 'egresos' AND m.id_destino = e.id
                          JOIN liquidaciones_cabecera l
                            ON l.id_empresa = e.id_empresa AND l.eliminado = false
                           AND (COALESCE(l.establecimiento,'') || COALESCE(l.punto_emision,'') || COALESCE(l.secuencial,''))
                               = regexp_replace(d2.numero_documento, '[^0-9]', '', 'g')
                         WHERE e.id_empresa = :e AND e.eliminado = false
                           AND d2.tipo_documento = 'LIQUIDACION' AND d2.id_referencia_documento IS NULL
                           AND d2.eliminado = false AND d2.numero_documento IS NOT NULL AND d2.numero_documento <> ''
                         GROUP BY d2.id, e.tipo_ambiente, e.id_proveedor
                   ) x
                  WHERE d.id = x.id_det AND x.id_liq IS NOT NULL"
            );
            $st->execute([':e' => $idEmpresa]);
            return $st->rowCount();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Cruza los pagos (egresos) de NÓMINA migrados con la línea de rol de cada empleado: llena
     * id_referencia_documento de las líneas 'ROL' que migrarEgresos dejó con la llave natural en
     * numero_documento ('ROL_PAGOS<n>' / 'QUINCENA<n>', donde <n> = detalle_rolespago.id /
     * detalle_quincena.id del viejo, la línea POR EMPLEADO). Resuelve <n> → (rol viejo, empleado
     * viejo) en MySQL, y esos → rol_cabecera / empleado nuevos vía el mapa de migración, para ubicar
     * el rol_detalle exacto. NO empareja por monto (los netos se repiten entre empleados) ni depende
     * del nombre. Idempotente (solo líneas ROL sin documento). Se llama al final de migrarEgresos y de
     * migrarRolGenerico, así el enlace se completa sin importar el orden de migración.
     */
    private function cruzarEgresosConRoles(int $idEmpresa): int
    {
        try {
            $pg = Database::getConnection();
            // 0) Número legible (mes del rol) en las líneas ROL migradas YA enlazadas que aún guardan la
            //    llave técnica del viejo ('ROL_PAGOS22882' / 'QUINCENA2722'): el detalle del egreso muestra
            //    numero_documento y no decía de qué mes era el rol. Mismo texto que un egreso nativo
            //    (EgresoRepository: 'Rol Mensual MM/AAAA', 'Quincena MM/AAAA'). Cubre migraciones anteriores.
            $pg->prepare(
                "UPDATE egresos_detalle d
                    SET numero_documento = (CASE rc.tipo_rol WHEN 'MENSUAL' THEN 'Rol Mensual' WHEN 'QUINCENA' THEN 'Quincena' WHEN 'SEMANAL' THEN 'Semanal' ELSE 'Rol' END)
                                           || ' ' || rc.periodo_mes || '/' || rc.periodo_anio
                   FROM egresos_cabecera e, rol_detalle rd, rol_cabecera rc
                  WHERE e.id = d.id_egreso AND e.id_empresa = :e
                    AND d.tipo_documento = 'ROL' AND d.eliminado = false
                    AND rd.id = d.id_referencia_documento AND rd.id_empresa = e.id_empresa
                    AND rc.id = rd.id_rol
                    AND d.numero_documento ~* '^(ROL[_ ]?PAGOS?|QUINCENA)[0-9]+$'
                    AND EXISTS (SELECT 1 FROM migracion_mysql_map m WHERE m.id_empresa = e.id_empresa AND m.entidad = 'egresos' AND m.id_destino = e.id)"
            )->execute([':e' => $idEmpresa]);

            // 1) Candidatas: líneas ROL migradas sin enlazar, con su llave natural (cv) en numero_documento.
            $sel = $pg->prepare(
                "SELECT d.id AS id_det, d.numero_documento AS cv
                   FROM egresos_detalle d
                   JOIN egresos_cabecera e    ON e.id = d.id_egreso
                   JOIN migracion_mysql_map m ON m.id_empresa = e.id_empresa AND m.entidad = 'egresos' AND m.id_destino = e.id
                  WHERE e.id_empresa = :e AND e.eliminado = false
                    AND d.tipo_documento = 'ROL' AND d.id_referencia_documento IS NULL AND d.eliminado = false
                    AND d.numero_documento IS NOT NULL AND d.numero_documento <> ''"
            );
            $sel->execute([':e' => $idEmpresa]);
            $cands = $sel->fetchAll(PDO::FETCH_ASSOC);
            if (!$cands) { return 0; }

            // Separar por tipo (rol vs quincena) y agrupar las líneas nuevas por id de detalle viejo.
            $rolIds = []; $qIds = []; $porDet = []; // clave 'r:'|'q:' . oldDet => [id_det nuevo, ...]
            foreach ($cands as $c) {
                $cv = strtoupper(trim((string) $c['cv']));
                if (!preg_match('/^(ROL[_ ]?PAGOS?|QUINCENA)0*(\d+)$/', $cv, $mm)) { continue; }
                $oldDet = (int) $mm[2];
                if ($oldDet <= 0) { continue; }
                $key = (strpos($cv, 'QUINCENA') === 0 ? 'q:' : 'r:') . $oldDet;
                if ($key[0] === 'q') { $qIds[$oldDet] = true; } else { $rolIds[$oldDet] = true; }
                $porDet[$key][] = (int) $c['id_det'];
            }
            if (!$rolIds && !$qIds) { return 0; }

            // 2) MySQL: old detalle id => (old cabecera, old empleado).
            $mysql   = LegacyMysqlConnection::get();
            $detInfo = [];
            if ($rolIds) {
                $in = implode(',', array_map('intval', array_keys($rolIds)));
                foreach ($mysql->query("SELECT id, id_rol, id_empleado FROM detalle_rolespago WHERE id IN ($in)") as $r) {
                    $detInfo['r:' . (int) $r['id']] = ['cab' => (int) $r['id_rol'], 'emp' => (int) $r['id_empleado']];
                }
            }
            if ($qIds) {
                $in = implode(',', array_map('intval', array_keys($qIds)));
                foreach ($mysql->query("SELECT id, id_quincena, id_empleado FROM detalle_quincena WHERE id IN ($in)") as $r) {
                    $detInfo['q:' . (int) $r['id']] = ['cab' => (int) $r['id_quincena'], 'emp' => (int) $r['id_empleado']];
                }
            }
            if (!$detInfo) { return 0; }

            // 3) Mapas viejo→nuevo (cabecera de rol/quincena y empleado).
            $mapRol = $this->mapaDe($pg, $idEmpresa, 'roles_pago'); // oldRol       => newCab
            $mapQ   = $this->mapaDe($pg, $idEmpresa, 'quincenas');  // oldQuincena  => newCab
            $mapEmp = $this->completarMapaEmpleados($pg, $mysql, $idEmpresa, $this->mapaDe($pg, $idEmpresa, 'empleados'),
                array_column($detInfo, 'emp')); // oldEmpleado => newEmpleado

            // 4) Ubicar el rol_detalle (cabecera+empleado) y enlazar. Sirve también para cabeceras
            //    ya existentes/vinculadas (empareja por rol+empleado, no por nuestra inserción).
            $buscarRd = $pg->prepare(
                "SELECT rd.id FROM rol_detalle rd JOIN rol_cabecera rc ON rc.id = rd.id_rol
                  WHERE rd.id_empresa = :e AND rd.id_rol = :cab AND rd.id_empleado = :emp AND rc.eliminado = false
                  ORDER BY rd.id LIMIT 1"
            );
            // Al enlazar, el número pasa de la llave técnica al período del rol (como el egreso nativo).
            $upd = $pg->prepare(
                "UPDATE egresos_detalle d
                    SET id_referencia_documento = :rd,
                        numero_documento = (SELECT (CASE rc.tipo_rol WHEN 'MENSUAL' THEN 'Rol Mensual' WHEN 'QUINCENA' THEN 'Quincena' WHEN 'SEMANAL' THEN 'Semanal' ELSE 'Rol' END)
                                                   || ' ' || rc.periodo_mes || '/' || rc.periodo_anio
                                              FROM rol_detalle rd JOIN rol_cabecera rc ON rc.id = rd.id_rol WHERE rd.id = :rd2)
                  WHERE d.id = :d AND d.id_referencia_documento IS NULL"
            );
            $n = 0;
            foreach ($detInfo as $key => $info) {
                $esQ    = ($key[0] === 'q');
                $newCab = $esQ ? (int) ($mapQ[(string) $info['cab']] ?? 0) : (int) ($mapRol[(string) $info['cab']] ?? 0);
                $newEmp = (int) ($mapEmp[(string) $info['emp']] ?? 0);
                if ($newCab <= 0 || $newEmp <= 0) { continue; }
                $buscarRd->execute([':e' => $idEmpresa, ':cab' => $newCab, ':emp' => $newEmp]);
                $rdId = (int) ($buscarRd->fetchColumn() ?: 0);
                if ($rdId <= 0) { continue; }
                foreach ($porDet[$key] ?? [] as $egDetId) {
                    $upd->execute([':rd' => $rdId, ':rd2' => $rdId, ':d' => $egDetId]);
                    $n += $upd->rowCount();
                }
            }
            return $n;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Migra retenciones de venta (cabecera + detalle) resolviendo cliente vía el mapa. */
    private function migrarRetencionesVenta(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'retenciones_venta', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0];
        $done       = $this->idsMigrados($pg, $idEmpresa, 'retenciones_venta');
        $mapCliente = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $insMap     = $this->stmtMap($pg,'retenciones_venta');
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $oldCliRuc   = $mysql->prepare("SELECT ruc FROM clientes WHERE id = :id LIMIT 1");

        $insCab = $pg->prepare(
            "INSERT INTO retencion_venta_cabecera (id_empresa, id_cliente, fecha_emision, establecimiento, punto_emision, secuencial, clave_acceso, periodo_fiscal, total_isd, total_iva, total_renta, tipo_ambiente, created_by, updated_by)
             VALUES (:e, :cli, :fe, :est, :pto, :sec, :clave, :per, :isd, :iva, :renta, :amb, :cb, :cb) RETURNING id"
        );
        $insDet = $pg->prepare(
            "INSERT INTO retencion_venta_detalle (id_retencion, cod_doc_sustento, fecha_emision_doc_sustento, codigo_impuesto, codigo_retencion, base_imponible, porcentaje_retencion, valor_retenido, num_doc_sustento)
             VALUES (:r, :cds, :fds, :ci, :cr, :bi, :pct, :val, :nds)"
        );
        $cuerpoStmt = $mysql->prepare("SELECT ejercicio_fiscal, base_imponible, codigo_impuesto, impuesto, porcentaje_retencion, valor_retenido, tipo_documento, numero_documento FROM cuerpo_retencion_venta WHERE codigo_unico = :cu AND LEFT(ruc_empresa, 10) = :base");
        $mapRet = $this->mapaDe($pg, $idEmpresa, 'retenciones_venta'); // para reconciliar al re-correr
        // En retenciones de VENTA el número (estab-pto-sec) es del CLIENTE: cada agente de retención emite con
        // su propia serie, así que dos clientes distintos pueden tener el mismo número y ambos documentos son
        // válidos. La deduplicación incluye id_cliente (igual que el módulo: RetencionVentaRepository::existeNumero).
        // Corridas anteriores no lo hacían: el segundo documento quedaba "vinculado" al del otro cliente y nunca
        // se insertaba. Esos vínculos falsos se detectan aquí y se deshacen para que el documento se inserte.
        $qVinc  = $pg->prepare("SELECT m.vinculado, r.id_cliente FROM migracion_mysql_map m JOIN retencion_venta_cabecera r ON r.id = m.id_destino WHERE m.id_empresa = ? AND m.entidad = 'retenciones_venta' AND m.id_origen = ?");
        $delMap = $pg->prepare("DELETE FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'retenciones_venta' AND id_origen = ?");
        $updCab = $pg->prepare("UPDATE retencion_venta_cabecera SET id_cliente = ?, fecha_emision = ?, periodo_fiscal = ?, total_isd = ?, total_iva = ?, total_renta = ?, tipo_ambiente = ?, updated_at = now(), updated_by = ? WHERE id = ?");
        $delDet = $pg->prepare("DELETE FROM retencion_venta_detalle WHERE id_retencion = ?");

        $sql = "SELECT id_encabezado_retencion, ruc_empresa, id_cliente, serie_retencion, secuencial_retencion, aut_sri, fecha_emision, codigo_unico, numero_documento
                  FROM encabezado_retencion_venta WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . $this->clausulaFecha('fecha_emision', $desde, $hasta, $mysql) . " ORDER BY id_encabezado_retencion";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ec = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ec['id_encabezado_retencion'];
            $idRetExist = $mapRet[(string) $old] ?? null;
            $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ec['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idCliente) {
                // El id_cliente viejo es 0/roto (agente de retención no enlazado), pero la clave de acceso
                // (aut_sri, 49 díg.) trae el RUC del EMISOR = el cliente. Se recupera de ahí.
                $idCliente = $this->resolverClientePorClaveAcceso($ec['aut_sri'], $cliPorIdent, $mapCliente, $idEmpresa, $idUsuario, $mysql, $pg);
            }
            if (!$idCliente) { $res['omitidos']++; continue; }

            $serie = trim((string) $ec['serie_retencion']);
            $partes = explode('-', $serie);
            $estab = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto   = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $sec   = str_pad(preg_replace('/\D+/', '', (string) $ec['secuencial_retencion']), 9, '0', STR_PAD_LEFT);
            if ($idRetExist) {
                // Vínculo falso de una corrida anterior: apunta a la retención de OTRO cliente con el mismo número.
                $qVinc->execute([$idEmpresa, $old]);
                $vi = $qVinc->fetch(PDO::FETCH_ASSOC);
                if ($vi && !empty($vi['vinculado']) && (int) $vi['id_cliente'] !== (int) $idCliente) {
                    $delMap->execute([$idEmpresa, $old]);
                    unset($mapRet[(string) $old], $done[(string) $old]);
                    $idRetExist = null;
                }
            }
            if (!$idRetExist) {
                $ye = $this->docExistente($pg, 'retencion_venta_cabecera', ['id_empresa' => $idEmpresa, 'id_cliente' => $idCliente, 'establecimiento' => $estab, 'punto_emision' => $pto, 'secuencial' => $sec]);
                if ($ye) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, $ye, "$estab-$pto-$sec", $idUsuario); continue; }
            }
            $fe    = substr((string) $ec['fecha_emision'], 0, 10);
            $per   = ($fe !== '' && strpos($fe, '0000') !== 0) ? (substr($fe, 5, 2) . '/' . substr($fe, 0, 4)) : '';

            try {
                $pg->beginTransaction();
                $cuerpoStmt->execute([':cu' => $ec['codigo_unico'], ':base' => $base]);
                $lineas = $cuerpoStmt->fetchAll(PDO::FETCH_ASSOC);
                $tRenta = 0.0; $tIva = 0.0; $tIsd = 0.0;
                foreach ($lineas as $l) {
                    $tipo = trim((string) $l['impuesto']);
                    $v = (float) $l['valor_retenido'];
                    if ($tipo === '2') $tIva += $v; elseif ($tipo === '6') $tIsd += $v; else $tRenta += $v;
                }
                if ($per === '' && !empty($lineas[0]['ejercicio_fiscal'])) { $per = (string) $lineas[0]['ejercicio_fiscal']; }

                if ($idRetExist) { // re-correr: reconciliar cabecera + reconstruir detalle
                    $idRet = (int) $idRetExist;
                    $updCab->execute([$idCliente, $fe, ($per ?: '01/1900'), round($tIsd, 2), round($tIva, 2), round($tRenta, 2), $this->ambienteEmpresa($pg, $idEmpresa), $idUsuario, $idRet]);
                    $delDet->execute([$idRet]);
                    $res['ya_migrados']++;
                } else {
                    $insCab->execute([
                        ':e' => $idEmpresa, ':cli' => $idCliente, ':fe' => $fe, ':est' => $estab, ':pto' => $pto, ':sec' => $sec,
                        ':clave' => $this->claveLibre($pg, 'retencion_venta_cabecera', $idEmpresa, self::claveAcceso($ec['aut_sri'])), ':per' => ($per ?: '01/1900'), ':isd' => round($tIsd, 2),
                        ':iva' => round($tIva, 2), ':renta' => round($tRenta, 2), ':amb' => $this->ambienteEmpresa($pg, $idEmpresa), ':cb' => $idUsuario,
                    ]);
                    $idRet = (int) $insCab->fetchColumn();
                    $res['migrados']++;
                }

                foreach ($lineas as $l) {
                    $insDet->execute([
                        ':r' => $idRet, ':cds' => (string) ($l['tipo_documento'] ?: '01'), ':fds' => $fe,
                        ':ci' => trim((string) $l['impuesto']) ?: '1', ':cr' => trim((string) $l['codigo_impuesto']),
                        ':bi' => (float) $l['base_imponible'], ':pct' => (float) $l['porcentaje_retencion'], ':val' => (float) $l['valor_retenido'],
                        ':nds' => self::formatoNumDoc($l['numero_documento']),
                    ]);
                }

                if (!$idRetExist) { $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idRet, ':cn' => "$estab-$pto-$sec", ':vin' => 'f', ':cb' => $idUsuario]); }
                $pg->commit();
                $done[(string) $old] = true;
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /** Migra recibos de venta (cabecera + detalle + impuestos). Patrón de facturas. */
    private function migrarRecibos(int $idEmpresa, string $ruc, int $idUsuario, int $limite = 0, ?string $desde = null, ?string $hasta = null): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['entidad' => 'recibos', 'total' => 0, 'migrados' => 0, 'vinculados' => 0, 'vinculados_muestra' => [], 'ya_migrados' => 0, 'omitidos' => 0, 'errores' => 0,
                'anulados' => 0, 'cerrados' => 0];
        $done       = $this->idsMigrados($pg, $idEmpresa, 'recibos');
        $mapCliente = $this->mapaDe($pg, $idEmpresa, 'clientes');
        $mapProd    = $this->mapaDe($pg, $idEmpresa, 'productos');
        $mapBodega  = $this->mapaDe($pg, $idEmpresa, 'bodegas');
        $insMap     = $this->stmtMap($pg,'recibos');
        $cliPorIdent = $this->clientesPorIdentificacion($pg, $idEmpresa);
        $oldCliRuc   = $mysql->prepare("SELECT ruc FROM clientes WHERE id = :id LIMIT 1");

        // Info adicional (viejo detalle_adicional_recibo, enlaza por id_encabezado_recibo → nuevo
        // recibos_venta_adicional) + vendedor (viejo vendedores_recibos: id_recibo → id_vendedor,
        // mapeado a nuevo vía la entidad 'vendedores') + días de crédito (del cliente, como facturas).
        // El viejo NO tiene formas de pago propias de recibos. RENDIMIENTO: detalle_adicional_recibo
        // (118K filas) no tiene índice útil → se PRECARGA el tenant en memoria una vez (perezoso).
        $mapVend   = $this->mapaDe($pg, $idEmpresa, 'vendedores');
        $insAdicR  = $pg->prepare("INSERT INTO recibos_venta_adicional (id_recibo, nombre, valor) VALUES (?, ?, ?)");
        $delAdicR  = $pg->prepare("DELETE FROM recibos_venta_adicional WHERE id_recibo = ?");
        $adicMapR = null; $vendMapR = null;
        $precargarR = function () use ($mysql, $base, &$adicMapR, &$vendMapR): void {
            if ($adicMapR !== null) { return; }
            $adicMapR = []; $vendMapR = [];
            // detalle_adicional_recibo se enlaza por id_encabezado_recibo, pero esa tabla no trae
            // ruc_empresa → se acota por JOIN al encabezado del tenant.
            $q = $mysql->query("SELECT da.id_encabezado_recibo, da.adicional_concepto, da.adicional_descripcion
                                  FROM detalle_adicional_recibo da JOIN encabezado_recibo er ON er.id_encabezado_recibo = da.id_encabezado_recibo
                                 WHERE er.ruc_empresa LIKE " . $mysql->quote($base . '%') . " ORDER BY da.id");
            foreach ($q as $r) { $adicMapR[(int) $r['id_encabezado_recibo']][] = ['n' => $r['adicional_concepto'], 'd' => $r['adicional_descripcion']]; }
            $q = $mysql->query("SELECT vr.id_recibo, vr.id_vendedor
                                  FROM vendedores_recibos vr JOIN encabezado_recibo er ON er.id_encabezado_recibo = vr.id_recibo
                                 WHERE er.ruc_empresa LIKE " . $mysql->quote($base . '%'));
            foreach ($q as $r) { $vendMapR[(int) $r['id_recibo']] = (int) $r['id_vendedor']; }
        };
        $vendedorRDe = function (int $oldRecibo) use ($precargarR, &$vendMapR, $mapVend): ?int {
            $precargarR();
            $ov = $vendMapR[$oldRecibo] ?? 0;
            return ($ov > 0 && isset($mapVend[(string) $ov])) ? (int) $mapVend[(string) $ov] : null;
        };
        $migrarAdicR = function (int $idRec, int $oldRecibo) use ($precargarR, &$adicMapR, $insAdicR, $delAdicR): void {
            $precargarR();
            $delAdicR->execute([$idRec]); // idempotente
            foreach ($adicMapR[$oldRecibo] ?? [] as $a) {
                $nom = trim((string) $a['n']);
                if ($nom === '') { continue; }
                $insAdicR->execute([$idRec, mb_substr($nom, 0, 300), mb_substr(trim((string) $a['d']), 0, 300)]);
            }
        };
        // Días de crédito del cliente (misma fuente que facturas).
        $qPlazoR = $pg->prepare("SELECT COALESCE(plazo, 0) FROM clientes WHERE id = ?");
        $plazoRCache = [];
        $diasRDe = function (int $idCliente) use (&$plazoRCache, $qPlazoR): int {
            if (!array_key_exists($idCliente, $plazoRCache)) {
                $qPlazoR->execute([$idCliente]);
                $plazoRCache[$idCliente] = (int) $qPlazoR->fetchColumn();
            }
            return $plazoRCache[$idCliente];
        };
        // Recibos ya migrados por la herramienta (vinculado IS NOT TRUE): reconciliar hijos + cabecera.
        $mapRec = [];
        $qMapRec = $pg->prepare("SELECT id_origen, id_destino FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = 'recibos' AND vinculado IS NOT TRUE");
        $qMapRec->execute([$idEmpresa]);
        foreach ($qMapRec->fetchAll(PDO::FETCH_ASSOC) as $r) { $mapRec[(string) $r['id_origen']] = (int) $r['id_destino']; }
        $updCabR = $pg->prepare("UPDATE recibos_venta_cabecera SET id_vendedor = ?, dias_credito = ?, tipo_ambiente = ?, updated_at = now(), updated_by = ? WHERE id = ?");
        // Estado: el viejo guarda encabezado_recibo.status 1 = Abierto, 2 = Anulado (su cobro también se
        // anula y sus líneas se borran), 3 = Cerrado (lo pone al registrar el cobro que deja saldo 0).
        // → borrador / anulado / emitido (emitido = cerrado, inmutable). Sin esto los anulados llegaban
        // en borrador y figuraban como pendientes de cobro en Cuentas por cobrar.
        $estadoRecibo = static fn($status): string => match ((int) $status) { 2 => 'anulado', 3 => 'emitido', default => 'borrador' };
        // Re-corrida: solo AVANZA el estado de lo migrado (borrador → emitido/anulado, emitido → anulado);
        // nunca reabre ni pisa un facturado o un cierre hecho por el cruce de cobros.
        $updEstR = $pg->prepare("UPDATE recibos_venta_cabecera SET estado = :n, updated_at = now(), updated_by = :u
                                  WHERE id = :id AND :n2 <> 'borrador'
                                    AND (estado = 'borrador' OR (estado = 'emitido' AND :n3 = 'anulado'))");
        $qCliRDe = $pg->prepare("SELECT id_cliente FROM recibos_venta_cabecera WHERE id = ?");

        $insCab = $pg->prepare(
            "INSERT INTO recibos_venta_cabecera (id_empresa, id_establecimiento, id_punto_emision, id_cliente, id_usuario, id_vendedor, dias_credito, fecha_emision, establecimiento, punto_emision, secuencial, recibo_numero, con_impuestos, total_sin_impuestos, total_descuento, importe_total, propina, moneda, tipo_ambiente, estado, created_by)
             VALUES (:e, :est, :pto, :cli, :u, :vend, :dias, :fe, :estc, :ptoc, :sec, :num, :ci, :tsi, :tdes, :tot, :prop, 'DOLAR', :amb, :estado, :cb) RETURNING id"
        );
        $insDet = $pg->prepare(
            "INSERT INTO recibos_venta_detalle (id_recibo, id_producto, id_bodega, codigo_principal, descripcion, cantidad, precio_unitario, descuento, precio_total_sin_impuesto)
             VALUES (:r, :prod, :bod, :cod, :desc, :cant, :pu, :desc2, :baseCol) RETURNING id"
        );
        $insImp = $pg->prepare(
            "INSERT INTO recibos_venta_detalle_impuestos (id_recibo_detalle, codigo_impuesto, codigo_porcentaje, tarifa, base_imponible, valor)
             VALUES (:d, '2', :cp, :tar, :base, :val)"
        );
        $cuerpoStmt = $mysql->prepare("SELECT id_producto, cantidad, valor_unitario, subtotal, descuento, tarifa_iva, codigo_producto, nombre_producto, id_bodega FROM cuerpo_recibo WHERE id_encabezado_recibo = :id");

        $sql = "SELECT id_encabezado_recibo, fecha_recibo, serie_recibo, secuencial_recibo, id_cliente, total_recibo, propina, status
                  FROM encabezado_recibo WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . $this->clausulaFecha('fecha_recibo', $desde, $hasta, $mysql) . " ORDER BY id_encabezado_recibo";
        if ($limite > 0) { $sql .= " LIMIT " . (int) $limite; }
        $stmt = $mysql->query($sql);

        while ($ec = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $res['total']++;
            $old = (int) $ec['id_encabezado_recibo'];

            // Ya migrado por la herramienta: reconciliar vendedor + días de crédito + info adicional.
            if (isset($mapRec[(string) $old])) {
                $idExist = $mapRec[(string) $old];
                try {
                    $pg->beginTransaction();
                    $qCliRDe->execute([$idExist]);
                    $updCabR->execute([$vendedorRDe($old), $diasRDe((int) $qCliRDe->fetchColumn()), $this->ambienteEmpresa($pg, $idEmpresa), $idUsuario, $idExist]);
                    $nuevoEst = $estadoRecibo($ec['status']);
                    $updEstR->execute([':n' => $nuevoEst, ':n2' => $nuevoEst, ':n3' => $nuevoEst, ':u' => $idUsuario, ':id' => $idExist]);
                    if ($updEstR->rowCount() > 0) { $res[$nuevoEst === 'anulado' ? 'anulados' : 'cerrados']++; }
                    $migrarAdicR($idExist, $old);
                    $pg->commit();
                    $res['ya_migrados']++;
                } catch (Throwable $ex) {
                    if ($pg->inTransaction()) { $pg->rollBack(); }
                    $res['errores']++;
                    if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 160); }
                }
                continue;
            }
            if ($this->yaMigradoDoc($idEmpresa, 'recibos', 'recibos_venta_cabecera', $old, $pg)) { $res['ya_migrados']++; continue; }
            $idCliente = $this->resolverOCrearCliente($cliPorIdent, $mapCliente, (int) $ec['id_cliente'], $idEmpresa, $idUsuario, $mysql, $pg);
            if (!$idCliente) { $res['omitidos']++; continue; }

            $serie = trim((string) $ec['serie_recibo']);
            $partes = explode('-', $serie);
            $estab = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto   = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $sec   = str_pad(preg_replace('/\D+/', '', (string) $ec['secuencial_recibo']), 9, '0', STR_PAD_LEFT);

            $ye = $this->docExistente($pg, 'recibos_venta_cabecera', ['id_empresa' => $idEmpresa, 'establecimiento' => $estab, 'punto_emision' => $pto, 'secuencial' => $sec]);
            if ($ye) { $this->marcarVinculado($res, $done, $pg, $idEmpresa, $old, $ye, "$estab-$pto-$sec", $idUsuario); continue; }

            try {
                $pg->beginTransaction();
                $idEst = $this->getEstablecimientoId($idEmpresa, $estab, $idUsuario);
                $idPto = $this->getPuntoEmisionId($idEmpresa, $estab, $pto, $idUsuario);
                $cuerpoStmt->execute([':id' => $old]);
                $lineas = $cuerpoStmt->fetchAll(PDO::FETCH_ASSOC);
                $tsi = 0.0; $tdes = 0.0; $ivaTot = 0.0;
                foreach ($lineas as $l) {
                    $b = (float) $l['subtotal'] - (float) $l['descuento'];
                    $tsi += $b; $tdes += (float) $l['descuento'];
                    $ivaTot += $b * (self::IVA_PCT[trim((string) $l['tarifa_iva'])] ?? 0) / 100;
                }
                $conImp = $ivaTot > 0.005 ? 't' : 'f';

                $insCab->execute([
                    ':e' => $idEmpresa, ':est' => $idEst, ':pto' => $idPto, ':cli' => $idCliente, ':u' => $idUsuario,
                    ':vend' => $vendedorRDe($old), ':dias' => $diasRDe($idCliente),
                    ':fe' => substr((string) $ec['fecha_recibo'], 0, 10), ':estc' => $estab, ':ptoc' => $pto, ':sec' => $sec,
                    ':num' => "$estab-$pto-$sec", ':ci' => $conImp, ':tsi' => round($tsi, 2), ':tdes' => round($tdes, 2),
                    ':tot' => (float) $ec['total_recibo'], ':prop' => (float) $ec['propina'], ':amb' => $this->ambienteEmpresa($pg, $idEmpresa),
                    ':estado' => $estadoRecibo($ec['status']), ':cb' => $idUsuario,
                ]);
                $idRec = (int) $insCab->fetchColumn();

                foreach ($lineas as $l) {
                    $base_i = (float) $l['subtotal'] - (float) $l['descuento'];
                    $insDet->execute([
                        ':r' => $idRec, ':prod' => $mapProd[(string) $l['id_producto']] ?? null,
                        ':bod' => ((int) $l['id_bodega'] > 0) ? ($mapBodega[(string) $l['id_bodega']] ?? null) : null,
                        ':cod' => (string) $l['codigo_producto'], ':desc' => (string) $l['nombre_producto'],
                        ':cant' => (float) $l['cantidad'], ':pu' => (float) $l['valor_unitario'], ':desc2' => (float) $l['descuento'], ':baseCol' => round($base_i, 2),
                    ]);
                    $idDet = (int) $insDet->fetchColumn();
                    $cod = trim((string) $l['tarifa_iva']);
                    $pct = self::IVA_PCT[$cod] ?? 0;
                    $insImp->execute([':d' => $idDet, ':cp' => ($cod === '' ? '0' : $cod), ':tar' => $pct, ':base' => round($base_i, 2), ':val' => round($base_i * $pct / 100, 2)]);
                }

                $migrarAdicR($idRec, $old); // info adicional

                $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idRec, ':cn' => "$estab-$pto-$sec", ':vin' => 'f', ':cb' => $idUsuario]);
                $pg->commit();
                $done[(string) $old] = true;
                $res['migrados']++;
                $estIns = $estadoRecibo($ec['status']);
                if ($estIns !== 'borrador') { $res[$estIns === 'anulado' ? 'anulados' : 'cerrados']++; }
            } catch (Throwable $ex) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $res['errores']++;
                if (empty($res['error_muestra'])) { $res['error_muestra'] = substr($ex->getMessage(), 0, 180); }
            }
        }
        return $res;
    }

    /**
     * Verifica en la base vieja qué facturas están anuladas (estado_sri) y ANULA en el
     * sistema nuevo las que existan (sin importar cómo entraron: XML, migración, manual).
     * Empareja por NÚMERO de factura (establecimiento-punto-secuencial), no por el mapa,
     * y usa el anular() oficial (reversa inventario/asiento/cobros si los hay). Idempotente.
     */
    public function verificarAnuladasFacturas(int $idEmpresa, string $ruc, int $idUsuario): array
    {
        $base  = substr(preg_replace('/\D+/', '', $ruc), 0, 10);
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['anuladas_en_viejo' => 0, 'anuladas_ahora' => 0, 'ya_anuladas' => 0, 'no_estan_en_nuevo' => 0, 'errores' => 0];

        $facturaService = new \App\Services\modulos\FacturaVentaService(
            new \App\repositories\modulos\FacturaVentaRepository(),
            new \App\Rules\modulos\FacturaVentaRules(),
            new \App\Services\LogSistemaService()
        );
        // Se refleja lo que el sistema anterior ya tenía anulado: si el mes de esas
        // facturas está cerrado, la migración debe poder dejarlo igual al original.
        $facturaService->omitirValidacionPeriodo = true;

        $chk = $pg->prepare("SELECT id, estado FROM ventas_cabecera WHERE id_empresa = :e AND establecimiento = :est AND punto_emision = :pto AND secuencial = :sec AND eliminado = false LIMIT 1");
        $st  = $mysql->query("SELECT serie_factura, secuencial_factura FROM encabezado_factura WHERE ruc_empresa LIKE " . $mysql->quote($base . '%') . $this->clausulaEstabOrigen('ruc_empresa', $base, $mysql) . " AND UPPER(estado_sri) LIKE '%ANULAD%'");

        while ($r = $st->fetch(PDO::FETCH_ASSOC)) {
            $res['anuladas_en_viejo']++;
            $partes = explode('-', trim((string) $r['serie_factura']));
            $est = str_pad($partes[0] ?? '001', 3, '0', STR_PAD_LEFT);
            $pto = str_pad($partes[1] ?? '001', 3, '0', STR_PAD_LEFT);
            $sec = str_pad(preg_replace('/\D+/', '', (string) $r['secuencial_factura']), 9, '0', STR_PAD_LEFT);

            $chk->execute([':e' => $idEmpresa, ':est' => $est, ':pto' => $pto, ':sec' => $sec]);
            $row = $chk->fetch(PDO::FETCH_ASSOC);
            if (!$row) { $res['no_estan_en_nuevo']++; continue; }
            if ($row['estado'] === 'anulado') { $res['ya_anuladas']++; continue; }
            try {
                $facturaService->anular((int) $row['id'], $idEmpresa, $idUsuario, false); // sin candado SRI
                $res['anuladas_ahora']++;
            } catch (Throwable $e) {
                $res['errores']++;
            }
        }
        return $res;
    }

    /** Cláusula SQL de filtro por rango de fechas (sobre la columna de fecha del documento). */
    /**
     * Como clausulaFecha, pero el "Desde" incluye también lo REGISTRADO en el viejo desde ese día aunque
     * su fecha sea anterior ($colRegistro = fecha de registro/edición). El viejo sigue en uso y muchos
     * documentos/asientos se registran semanas después de su fecha: con solo la fecha, una
     * re-sincronización con "Desde" reciente los dejaba fuera. El "Hasta" sigue siendo por la fecha.
     * $col y $colRegistro van tal cual (pueden llevar alias, p. ej. 'ie.fecha_ing_egr').
     */
    private function clausulaFechaConRegistro(string $col, string $colRegistro, ?string $desde, ?string $hasta, PDO $mysql): string
    {
        $c = '';
        if ($desde && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $d = $mysql->quote($desde);
            $c .= " AND (DATE($col) >= $d OR $colRegistro >= $d)";
        }
        if ($hasta && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            $c .= " AND DATE($col) <= " . $mysql->quote($hasta);
        }
        return $c;
    }

    private function clausulaFecha(string $col, ?string $desde, ?string $hasta, PDO $mysql): string
    {
        $c = '';
        if ($desde && preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $c .= " AND DATE(`$col`) >= " . $mysql->quote($desde);
        }
        if ($hasta && preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            $c .= " AND DATE(`$col`) <= " . $mysql->quote($hasta);
        }
        return $c;
    }

    /** Mapa identificacion => id de los clientes del sistema nuevo (prefiere el no eliminado). */
    private function clientesPorIdentificacion(PDO $pg, int $idEmpresa): array
    {
        $m = [];
        $q = $pg->prepare("SELECT DISTINCT ON (identificacion) identificacion, id FROM clientes WHERE id_empresa = ? ORDER BY identificacion, eliminado, id");
        $q->execute([$idEmpresa]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $m[(string) $r['identificacion']] = (int) $r['id'];
        }
        return $m;
    }

    /** Mapa identificacion => id de los proveedores del sistema nuevo. */
    private function proveedoresPorIdentificacion(PDO $pg, int $idEmpresa): array
    {
        $m = [];
        $q = $pg->prepare("SELECT DISTINCT ON (identificacion) identificacion, id FROM proveedores WHERE id_empresa = ? ORDER BY identificacion, eliminado, id");
        $q->execute([$idEmpresa]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $m[(string) $r['identificacion']] = (int) $r['id'];
        }
        return $m;
    }

    /**
     * Resuelve el id nuevo de un cliente/proveedor: primero por el mapa de migración,
     * y si no está, por identificación contra los existentes en el sistema nuevo.
     */
    private function resolverEntidadPorId(array $mapMig, array $porIdent, \PDOStatement $oldRucStmt, int $oldId): ?int
    {
        if (isset($mapMig[(string) $oldId])) {
            return $mapMig[(string) $oldId];
        }
        $oldRucStmt->execute([':id' => $oldId]);
        $ruc = trim((string) $oldRucStmt->fetchColumn());
        return $ruc !== '' ? ($porIdent[$ruc] ?? null) : null;
    }

    /**
     * Resuelve el cliente de un documento: mapa → identificación → y si no existe, lo CREA
     * desde la base vieja (para que los documentos no fallen aunque no se migraron catálogos).
     * Actualiza $cliPorIdent por referencia. Devuelve id nuevo o null (si el viejo no tiene RUC).
     */
    private function resolverOCrearCliente(array &$cliPorIdent, array $mapMig, int $oldId, int $idEmpresa, int $idUsuario, PDO $mysql, PDO $pg): ?int
    {
        if (isset($mapMig[(string) $oldId])) {
            return $mapMig[(string) $oldId];
        }
        $st = $mysql->prepare("SELECT ruc, nombre, tipo_id, telefono, email, direccion, plazo FROM clientes WHERE id = :id LIMIT 1");
        $st->execute([':id' => $oldId]);
        $c = $st->fetch(PDO::FETCH_ASSOC);
        $ident = $c ? trim((string) $c['ruc']) : '';
        if ($ident === '') {
            return null;
        }
        if (isset($cliPorIdent[$ident])) {
            return $cliPorIdent[$ident];
        }
        $tipo   = trim((string) $c['tipo_id']) ?: self::inferirTipoId($ident);
        $nombre = trim((string) $c['nombre']) ?: $ident;
        // SAVEPOINT: si el INSERT falla (p. ej. identificación duplicada), un ROLLBACK TO SAVEPOINT
        // "des-aborta" la transacción del llamador para poder hacer el SELECT de respaldo sin 25P02.
        $usaSp = $pg->inTransaction();
        if ($usaSp) { $pg->exec('SAVEPOINT sp_cli'); }
        try {
            $ins = $pg->prepare("INSERT INTO clientes (id_empresa, id_usuario, nombre, tipo_id, identificacion, telefono, email, direccion, plazo, status, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?) RETURNING id");
            $ins->execute([$idEmpresa, $idUsuario, $nombre, $tipo, $ident, self::nz($c['telefono']), self::nz($c['email']), self::nz($c['direccion']), (int) ($c['plazo'] ?? 0), $idUsuario]);
            $id = (int) $ins->fetchColumn();
            if ($usaSp) { $pg->exec('RELEASE SAVEPOINT sp_cli'); }
        } catch (Throwable $e) {
            if ($usaSp) { $pg->exec('ROLLBACK TO SAVEPOINT sp_cli'); }
            $q = $pg->prepare("SELECT id FROM clientes WHERE id_empresa = ? AND identificacion = ? LIMIT 1");
            $q->execute([$idEmpresa, $ident]);
            $id = (int) $q->fetchColumn();
            if (!$id) { return null; }
        }
        $cliPorIdent[$ident] = $id;
        return $id;
    }

    /** Igual que resolverOCrearCliente pero para proveedores. */
    private function resolverOCrearProveedor(array &$provPorIdent, array $mapMig, int $oldId, int $idEmpresa, int $idUsuario, PDO $mysql, PDO $pg): ?int
    {
        if (isset($mapMig[(string) $oldId])) {
            return $mapMig[(string) $oldId];
        }
        $st = $mysql->prepare("SELECT ruc_proveedor, razon_social, nombre_comercial, tipo_id_proveedor, mail_proveedor, dir_proveedor, telf_proveedor FROM proveedores WHERE id_proveedor = :id LIMIT 1");
        $st->execute([':id' => $oldId]);
        $c = $st->fetch(PDO::FETCH_ASSOC);
        $ident = $c ? trim((string) $c['ruc_proveedor']) : '';
        if ($ident === '') {
            return null;
        }
        if (isset($provPorIdent[$ident])) {
            return $provPorIdent[$ident];
        }
        $tipo = trim((string) $c['tipo_id_proveedor']) ?: self::inferirTipoId($ident);
        $rs   = trim((string) $c['razon_social']) ?: (trim((string) $c['nombre_comercial']) ?: $ident);
        $usaSp = $pg->inTransaction();
        if ($usaSp) { $pg->exec('SAVEPOINT sp_prov'); }
        try {
            $ins = $pg->prepare("INSERT INTO proveedores (id_empresa, id_usuario, razon_social, nombre_comercial, tipo_id_proveedor, identificacion, email, direccion, telefono, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id");
            $ins->execute([$idEmpresa, $idUsuario, $rs, self::nz($c['nombre_comercial']), $tipo, $ident, self::nz($c['mail_proveedor']), self::nz($c['dir_proveedor']), self::nz($c['telf_proveedor']), $idUsuario]);
            $id = (int) $ins->fetchColumn();
            if ($usaSp) { $pg->exec('RELEASE SAVEPOINT sp_prov'); }
        } catch (Throwable $e) {
            if ($usaSp) { $pg->exec('ROLLBACK TO SAVEPOINT sp_prov'); }
            $q = $pg->prepare("SELECT id FROM proveedores WHERE id_empresa = ? AND identificacion = ? LIMIT 1");
            $q->execute([$idEmpresa, $ident]);
            $id = (int) $q->fetchColumn();
            if (!$id) { return null; }
        }
        $provPorIdent[$ident] = $id;
        return $id;
    }

    /**
     * RUC del emisor embebido en la clave de acceso SRI (49 díg.): posiciones 11–23 (offset 10, largo 13).
     * Estructura: 8 fecha + 2 tipoComprobante + 13 RUC + 1 ambiente + 6 serie + 9 secuencial + 8 código + 1 emisión + 1 verificador.
     */
    private static function rucDeClaveAcceso($autSri): ?string
    {
        $clave = preg_replace('/\D+/', '', (string) $autSri);
        if (strlen($clave) !== 49) { return null; }
        $ruc = substr($clave, 10, 13);
        return preg_match('/^\d{13}$/', $ruc) ? $ruc : null;
    }

    /**
     * Fallback para retenciones de VENTA cuyo id_cliente viejo es 0/roto: el emisor del comprobante
     * (el agente de retención = el cliente) está en la clave de acceso. Se recupera su RUC de ahí y se
     * resuelve/crea el cliente. Reusa resolverOCrearCliente cuando el RUC existe en `clientes` viejo
     * (para traer nombre/datos); si no, crea uno mínimo con la identificación de la clave.
     */
    private function resolverClientePorClaveAcceso($autSri, array &$cliPorIdent, array $mapCliente, int $idEmpresa, int $idUsuario, PDO $mysql, PDO $pg): ?int
    {
        $ruc = self::rucDeClaveAcceso($autSri);
        if ($ruc === null) { return null; }
        if (isset($cliPorIdent[$ruc])) { return $cliPorIdent[$ruc]; }

        // ¿Existe un cliente viejo con ese RUC? → resolver normal (trae nombre/datos + dedup + caché).
        $st = $mysql->prepare("SELECT id FROM clientes WHERE TRIM(ruc) = :r ORDER BY id LIMIT 1");
        $st->execute([':r' => $ruc]);
        $oldId = (int) $st->fetchColumn();
        if ($oldId > 0) {
            return $this->resolverOCrearCliente($cliPorIdent, $mapCliente, $oldId, $idEmpresa, $idUsuario, $mysql, $pg);
        }

        // Sin cliente viejo con ese RUC: crear uno mínimo (identificación desde la clave).
        $usaSp = $pg->inTransaction();
        if ($usaSp) { $pg->exec('SAVEPOINT sp_click'); }
        try {
            $ins = $pg->prepare("INSERT INTO clientes (id_empresa, id_usuario, nombre, tipo_id, identificacion, status, created_by) VALUES (?, ?, ?, ?, ?, 1, ?) RETURNING id");
            $ins->execute([$idEmpresa, $idUsuario, $ruc, self::inferirTipoId($ruc), $ruc, $idUsuario]);
            $id = (int) $ins->fetchColumn();
            if ($usaSp) { $pg->exec('RELEASE SAVEPOINT sp_click'); }
        } catch (Throwable $e) {
            if ($usaSp) { $pg->exec('ROLLBACK TO SAVEPOINT sp_click'); }
            $q = $pg->prepare("SELECT id FROM clientes WHERE id_empresa = ? AND identificacion = ? LIMIT 1");
            $q->execute([$idEmpresa, $ruc]);
            $id = (int) $q->fetchColumn();
            if (!$id) { return null; }
        }
        $cliPorIdent[$ruc] = $id;
        return $id;
    }

    /** Mapa codigo => id de los productos del sistema nuevo. */
    private function productosPorCodigo(PDO $pg, int $idEmpresa): array
    {
        $m = [];
        $q = $pg->prepare("SELECT DISTINCT ON (codigo) codigo, id FROM productos WHERE id_empresa = ? ORDER BY codigo, id");
        $q->execute([$idEmpresa]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $m[(string) $r['codigo']] = (int) $r['id'];
        }
        return $m;
    }

    /**
     * Resuelve el producto de una línea: mapa → código → y si no existe, lo CREA
     * (ventas_detalle.id_producto es NOT NULL). Devuelve siempre un id válido.
     */
    /**
     * id de `tarifa_iva` a partir del CÓDIGO SRI del IVA. Regla del sistema: SIEMPRE por código,
     * nunca por porcentaje (los códigos 0/6/7 comparten 0% y por % serían indistinguibles).
     * `productos.tarifa_iva` guarda ese **id**, NO el código (el id no coincide con el código: p. ej.
     * código '4'=15% es id 7, mientras el id 4 es el código '6'=0%). Respaldo: si el valor no es un
     * código válido pero sí un % inequívoco (dato sucio viejo, p. ej. '15'), se usa. Si no, 0%.
     * `tarifa_iva` es catálogo global → cache estático.
     */
    private function ivaIdPorCodigo(PDO $pg, string $valor): ?int
    {
        static $porCodigo = null, $porPct = null, $default = null;
        if ($porCodigo === null) {
            $porCodigo = []; $porPct = []; $cnt = [];
            foreach ($pg->query("SELECT id, codigo, porcentaje_iva FROM tarifa_iva") as $t) {
                $porCodigo[trim((string) $t['codigo'])] = (int) $t['id'];
                $p = (string) (int) $t['porcentaje_iva'];
                $cnt[$p] = ($cnt[$p] ?? 0) + 1;
                $porPct[$p] = (int) $t['id'];
            }
            foreach ($cnt as $p => $n) { if ($n > 1) { unset($porPct[$p]); } } // 0% ambiguo (0/6/7)
            $default = $porCodigo['0'] ?? null;
        }
        $v = trim($valor);
        if (isset($porCodigo[$v])) { return $porCodigo[$v]; }   // 1º: código SRI
        if ($v !== '' && isset($porPct[$v])) { return $porPct[$v]; } // 2º: % inequívoco (dato sucio)
        return $default;
    }

    private function resolverOCrearProducto(array &$prodPorCod, array $mapProd, int $oldId, string $codigo, string $nombre, string $ivaCode, int $idEmpresa, int $idUsuario, PDO $pg): int
    {
        if (isset($mapProd[(string) $oldId])) {
            return $mapProd[(string) $oldId];
        }
        $codigo = trim($codigo) !== '' ? trim($codigo) : ('MIG-' . $oldId);
        $codigo = mb_substr($codigo, 0, 100); // productos.codigo es varchar(100)
        if (isset($prodPorCod[$codigo])) {
            return $prodPorCod[$codigo];
        }
        $iva = $this->ivaIdPorCodigo($pg, $ivaCode); // id de tarifa_iva por CÓDIGO SRI (no el código)
        $nombreProd = mb_substr(($nombre !== '' ? $nombre : $codigo), 0, 255); // productos.nombre es varchar(255)
        $usaSp = $pg->inTransaction();
        if ($usaSp) { $pg->exec('SAVEPOINT sp_prod'); }
        try {
            $ins = $pg->prepare("INSERT INTO productos (id_empresa, codigo, nombre, codigo_auxiliar, codigo_barras, precio_base, tipo_produccion, tarifa_iva, status, inventariable, id_usuario, created_by) VALUES (?, ?, ?, '', '', 0, '01', ?, 1, false, ?, ?) RETURNING id");
            $ins->execute([$idEmpresa, $codigo, $nombreProd, $iva, $idUsuario, $idUsuario]);
            $id = (int) $ins->fetchColumn();
            if ($usaSp) { $pg->exec('RELEASE SAVEPOINT sp_prod'); }
        } catch (Throwable $e) {
            if ($usaSp) { $pg->exec('ROLLBACK TO SAVEPOINT sp_prod'); }
            $q = $pg->prepare("SELECT id FROM productos WHERE id_empresa = ? AND codigo = ? LIMIT 1");
            $q->execute([$idEmpresa, $codigo]);
            $id = (int) $q->fetchColumn();
            if (!$id) { throw $e; }
        }
        $prodPorCod[$codigo] = $id;
        return $id;
    }

    /** tipo_ambiente vigente de la empresa ('1' pruebas / '2' producción). Cacheado. Los documentos
     *  migrados deben llevar el ambiente de la empresa, porque los listados filtran por él. */
    private function ambienteEmpresa(PDO $pg, int $idEmpresa): string
    {
        static $cache = [];
        if (isset($cache[$idEmpresa])) { return $cache[$idEmpresa]; }
        $st = $pg->prepare("SELECT tipo_ambiente FROM empresas WHERE id = ? LIMIT 1");
        $st->execute([$idEmpresa]);
        $v = (string) $st->fetchColumn();
        return $cache[$idEmpresa] = ($v === '2' ? '2' : '1');
    }

    /**
     * ¿El documento ya está migrado (en el mapa)? Si sí, reconcilia su tipo_ambiente con la
     * configuración ACTUAL de la empresa (re-correr la migración = re-estampar el ambiente) y
     * devuelve true. Si no, false. Cachea el mapa por entidad y el statement por tabla.
     */
    private function yaMigradoDoc(int $idEmpresa, string $entidad, string $tabla, int $old, PDO $pg): bool
    {
        static $maps = [];
        $key = $idEmpresa . ':' . $entidad;
        if (!isset($maps[$key])) { $maps[$key] = $this->mapaDe($pg, $idEmpresa, $entidad); }
        if (!isset($maps[$key][(string) $old])) { return false; }
        static $upd = [];
        if (!isset($upd[$tabla])) { $upd[$tabla] = $pg->prepare("UPDATE $tabla SET tipo_ambiente = ? WHERE id = ?"); }
        $upd[$tabla]->execute([$this->ambienteEmpresa($pg, $idEmpresa), (int) $maps[$key][(string) $old]]);
        return true;
    }

    /**
     * ¿Ya existe el documento en el sistema nuevo por su clave natural? Devuelve su id o null.
     * Las columnas son fijas del código (no entran del usuario). Filtra eliminado = false.
     */
    private function docExistente(PDO $pg, string $tabla, array $cond): ?int
    {
        $wh = [];
        $params = [];
        foreach ($cond as $col => $val) {
            $wh[] = "$col = :$col";
            $params[":$col"] = $val;
        }
        $st = $pg->prepare("SELECT id FROM $tabla WHERE " . implode(' AND ', $wh) . " AND eliminado = false LIMIT 1");
        $st->execute($params);
        $r = $st->fetchColumn();
        return $r !== false ? (int) $r : null;
    }

    /**
     * Registra en el mapa un documento que YA EXISTÍA en el sistema nuevo (vinculado, no duplicado)
     * y actualiza los contadores del resultado. Devuelve true (para hacer `continue`).
     */
    private function marcarVinculado(array &$res, array &$done, PDO $pg, int $idEmpresa, int $old, int $idExistente, string $clave, int $idUsuario): bool
    {
        $insMap = $this->stmtMap($pg,(string) $res['entidad']);
        $insMap->execute([':e' => $idEmpresa, ':o' => $old, ':d' => $idExistente, ':cn' => substr($clave, 0, 120), ':vin' => 't', ':cb' => $idUsuario]);
        $done[(string) $old] = true;
        $res['vinculados'] = ($res['vinculados'] ?? 0) + 1;
        if (!isset($res['vinculados_muestra'])) { $res['vinculados_muestra'] = []; }
        if (count($res['vinculados_muestra']) < 8) { $res['vinculados_muestra'][] = $clave; }
        return true;
    }

    /** Mapa id_origen(string) => id_destino(int) de una entidad ya migrada. */
    private function mapaDe(PDO $pg, int $idEmpresa, string $entidad): array
    {
        $m = [];
        $q = $pg->prepare("SELECT id_origen, id_destino FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = ?");
        $q->execute([$idEmpresa, $entidad]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $m[(string) $r['id_origen']] = (int) $r['id_destino'];
        }
        return $m;
    }

    /**
     * Purga del mapa las entradas COLGADAS: aquellas cuyo documento destino ya NO existe físicamente
     * (fue borrado por fuera de esta herramienta, dejando el mapa apuntando a la nada). Sin esto, la
     * reconciliación de la re-corrida cree que el documento "ya está migrado" (lo cuenta en
     * ya_migrados) y NUNCA lo vuelve a insertar → el usuario ve "sí las trae" pero el módulo queda
     * vacío. Al purgar, esos documentos caen en la rama de inserción y se recrean. Devuelve cuántas
     * entradas colgadas se limpiaron. Debe llamarse ANTES de armar el mapa de reconciliación.
     */
    private function purgarMapaColgado(PDO $pg, int $idEmpresa, string $entidad): int
    {
        $tabla = self::DESTINO_TABLA[$entidad] ?? null;
        if ($tabla === null) { return 0; }
        $st = $pg->prepare("DELETE FROM migracion_mysql_map m
             WHERE m.id_empresa = ? AND m.entidad = ?
               AND NOT EXISTS (SELECT 1 FROM $tabla t WHERE t.id = m.id_destino)");
        $st->execute([$idEmpresa, $entidad]);
        return $st->rowCount();
    }

    /**
     * REVIVE (quita el soft-delete) los documentos que la migración MAPEÓ (insertados O vinculados) y
     * que quedaron eliminado=true. Al re-migrar, el histórico del sistema viejo debe estar presente y
     * visible; un documento que el mapa asocia a esa migración pero está borrado deja el módulo
     * incompleto (caso real: 39 facturas vinculadas + eliminadas que no se mostraban). Se incluyen los
     * VINCULADOS porque un vínculo a una fila borrada no cumple su función (representar el doc viejo):
     * reactivarlo la restaura sin duplicar. Solo toca filas en el mapa de ESTA entidad y solo las
     * eliminado=true. Devuelve cuántos revivió.
     */
    private function revivirMigrados(PDO $pg, int $idEmpresa, string $entidad): int
    {
        $tabla = self::DESTINO_TABLA[$entidad] ?? null;
        if ($tabla === null) { return 0; }
        // Un rol/quincena borrado que el usuario reemplazó por uno hecho aquí (mismo período) no se
        // revive: chocaría con uk_rol_cabecera_periodo y abortaría toda la migración.
        $sinReemplazo = ($tabla === 'rol_cabecera')
            ? " AND NOT EXISTS (SELECT 1 FROM rol_cabecera v WHERE v.id_empresa = t.id_empresa AND v.eliminado = false
                                 AND v.tipo_ambiente = t.tipo_ambiente AND v.tipo_rol = t.tipo_rol AND v.periodo_anio = t.periodo_anio
                                 AND v.periodo_mes = t.periodo_mes AND v.numero_periodo = t.numero_periodo)"
            : '';
        $st = $pg->prepare("UPDATE $tabla t
                SET eliminado = false, deleted_at = NULL, deleted_by = NULL
              WHERE t.id_empresa = ? AND t.eliminado = true
                AND EXISTS (SELECT 1 FROM migracion_mysql_map m
                             WHERE m.id_empresa = t.id_empresa AND m.entidad = ?
                               AND m.id_destino = t.id)" . $sinReemplazo);
        $st->execute([$idEmpresa, $entidad]);
        return $st->rowCount();
    }

    /**
     * Mapea el estado_sri del sistema viejo al estado del nuevo (documentos con vocabulario
     * masculino: facturas, NC, liquidaciones, guías).
     *   AUTORIZADO → autorizado · ANULAD* → anulado · PENDIENTE (y demás no autorizados) → borrador.
     * NO APLICA y vacío se asumen emitidos (documento físico / histórico sin autorización electrónica).
     */
    private function estadoFacturaSri(string $e): string
    {
        $e = strtoupper(trim($e));
        if (strpos($e, 'ANULAD') !== false) return 'anulado';
        if ($e === 'AUTORIZADO') return 'autorizado';
        if ($e === '' || $e === 'NO APLICA') return 'autorizado'; // histórico / documento físico
        return 'borrador'; // PENDIENTE, NO AUTORIZADO, DEVUELTA, ERROR, ENVIANDO, PROCESANDOSE…
    }

    /** Estado del correo del documento migrado: 'enviado' si el documento quedó AUTORIZADO
     *  (autorizado/autorizada), 'pendiente' en cualquier otro caso (borrador/anulado). */
    private function estadoCorreoSri(string $estadoDoc): string
    {
        return in_array($estadoDoc, ['autorizado', 'autorizada'], true) ? 'enviado' : 'pendiente';
    }

    /** Igual que estadoFacturaSri pero con el vocabulario FEMENINO de retención de compra
     *  (CHECK: borrador/pendiente/autorizada/no_autorizada/anulada). */
    private function estadoRetencionSri(string $e): string
    {
        $e = strtoupper(trim($e));
        if (strpos($e, 'ANULAD') !== false) return 'anulada';
        if ($e === 'AUTORIZADO') return 'autorizada';
        if ($e === '' || $e === 'NO APLICA') return 'autorizada';
        return 'borrador';
    }

    /** Transportista (get-or-create) por (id_empresa, identificacion). */
    private function getOrCreateTransportista(int $idEmpresa, int $idUsuario, string $ident, string $nombre, string $tipoId, string $placa): int
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT id FROM transportistas WHERE id_empresa = ? AND identificacion = ? LIMIT 1");
        $st->execute([$idEmpresa, $ident]);
        $r = $st->fetchColumn();
        if ($r !== false) {
            return (int) $r;
        }
        $ins = $db->prepare("INSERT INTO transportistas (id_empresa, id_usuario, tipo_id, identificacion, nombre, placa, created_by) VALUES (?, ?, ?, ?, ?, ?, ?) RETURNING id");
        $ins->execute([$idEmpresa, $idUsuario, $tipoId, $ident, $nombre, $placa, $idUsuario]);
        return (int) $ins->fetchColumn();
    }

    /** Establecimiento (get-or-create). Réplica de DocumentoAutomatedRegisterService. */
    private function getEstablecimientoId(int $idEmpresa, string $cod, int $idUsuario): int
    {
        // Si se eligió un establecimiento de DESTINO para esta migración, TODO cae ahí (no en el
        // establecimiento de la serie del documento). La serie del documento no se altera.
        if ($this->estabDestino !== null) { $cod = $this->estabDestino; }
        $cod = str_pad(preg_replace('/\D/', '', $cod) ?: '', 3, '0', STR_PAD_LEFT);
        $db = Database::getConnection();
        // Match tolerante al formato del código (p. ej. '1' vs '001') y reutiliza aunque
        // esté eliminado, para NO crear un establecimiento duplicado con el mismo número.
        $st = $db->prepare("SELECT id, eliminado, estado FROM empresa_establecimiento
                             WHERE id_empresa = ? AND LPAD(REGEXP_REPLACE(codigo, '[^0-9]', '', 'g'), 3, '0') = ?
                             ORDER BY eliminado ASC, id ASC LIMIT 1");
        $st->execute([$idEmpresa, $cod]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row !== false) {
            // Reactivar si está eliminado o inactivo: la serie de un documento migrado debe quedar ACTIVA,
            // si no, el módulo (que filtra por estado activo) no muestra la serie del documento.
            if (!empty($row['eliminado']) || (string) ($row['estado'] ?? '') !== 'activo') {
                $db->prepare("UPDATE empresa_establecimiento SET eliminado = false, estado = 'activo' WHERE id = ?")->execute([(int) $row['id']]);
            }
            return (int) $row['id'];
        }
        $ins = $db->prepare("INSERT INTO empresa_establecimiento (id_empresa, nombre, codigo, direccion, tipo, logo_ruta, leyenda_pdf_titulo, leyenda_pdf_mensaje, estado, created_by, updated_by) VALUES (?, ?, ?, '', 'otro', '', '', '', 'activo', ?, ?) RETURNING id");
        $ins->execute([$idEmpresa, "Establecimiento $cod", $cod, $idUsuario, $idUsuario]);
        return (int) $ins->fetchColumn();
    }

    /** Punto de emisión (get-or-create). No duplica si ya existe uno con el mismo número. */
    private function getPuntoEmisionId(int $idEmpresa, string $estab, string $pto, int $idUsuario): int
    {
        $pto = str_pad(preg_replace('/\D/', '', $pto) ?: '', 3, '0', STR_PAD_LEFT);
        $idEst = $this->getEstablecimientoId($idEmpresa, $estab, $idUsuario);
        $db = Database::getConnection();
        // Match tolerante al formato ('1' vs '001') y reutiliza aunque esté eliminado:
        // si ya hay un punto con el mismo número en el establecimiento, NO se crea otro.
        $st = $db->prepare("SELECT id, eliminado, estado FROM empresa_punto_emision
                             WHERE id_establecimiento = ? AND LPAD(REGEXP_REPLACE(codigo_punto, '[^0-9]', '', 'g'), 3, '0') = ?
                             ORDER BY eliminado ASC, id ASC LIMIT 1");
        $st->execute([$idEst, $pto]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row !== false) {
            // Reactivar si está eliminado o inactivo: la serie del documento migrado debe quedar ACTIVA.
            if (!empty($row['eliminado']) || (string) ($row['estado'] ?? '') !== 'activo') {
                $db->prepare("UPDATE empresa_punto_emision SET eliminado = false, estado = 'activo' WHERE id = ?")->execute([(int) $row['id']]);
            }
            return (int) $row['id'];
        }
        $ins = $db->prepare("INSERT INTO empresa_punto_emision (id_empresa, id_establecimiento, nombre, codigo_punto, logo_ruta, estado, created_by, updated_by) VALUES (?, ?, ?, ?, '', 'activo', ?, ?) RETURNING id");
        $ins->execute([$idEmpresa, $idEst, "Punto $pto", $pto, $idUsuario, $idUsuario]);
        return (int) $ins->fetchColumn();
    }

    /**
     * Serie a usar para los documentos cuyo ORIGEN no guarda establecimiento/punto de emisión
     * (ingresos, egresos, pedidos, cambios de producto: el viejo solo tiene un número correlativo).
     *
     * Regla: establecimiento ACTIVO + punto de emisión ACTIVO de MENOR código, saltando el punto
     * dedicado a "Facturas de reembolso" (ver SecuencialRepository::getSerieDefecto). Si se eligió un
     * establecimiento de DESTINO para la migración, manda ese. Si la empresa no tiene ningún punto,
     * se crea 001-001 como respaldo (mismo get-or-create que el resto del migrador).
     *
     * NO se aplica a los documentos que sí traen serie propia (facturas, notas de crédito, guías,
     * liquidaciones, retenciones, consignaciones…): ésos conservan SIEMPRE la del sistema anterior.
     *
     * @return array{establecimiento:string,punto_emision:string,id_establecimiento:int,id_punto_emision:int}
     */
    private function serieDefecto(int $idEmpresa, int $idUsuario): array
    {
        $cacheKey = $idEmpresa . '|' . ($this->estabDestino ?? '');
        if (isset($this->serieDefectoCache[$cacheKey])) {
            return $this->serieDefectoCache[$cacheKey];
        }

        $serie = (new \App\repositories\SecuencialRepository())->getSerieDefecto($idEmpresa);

        if ($serie === null) { // empresa sin puntos de emisión: respaldo 001-001
            $serie = ['establecimiento' => '001', 'punto_emision' => '001', 'id_establecimiento' => 0, 'id_punto_emision' => 0];
        }
        // getPuntoEmisionId aplica estabDestino y crea el punto si hiciera falta; con eso los ids
        // quedan siempre consistentes con el establecimiento en el que realmente cae la migración.
        $idPto = $this->getPuntoEmisionId($idEmpresa, $serie['establecimiento'], $serie['punto_emision'], $idUsuario);
        $idEst = $this->getEstablecimientoId($idEmpresa, $serie['establecimiento'], $idUsuario);
        if ($this->estabDestino !== null) { $serie['establecimiento'] = $this->estabDestino; }

        $this->serieDefectoCache[$cacheKey] = [
            'establecimiento'    => $serie['establecimiento'],
            'punto_emision'      => $serie['punto_emision'],
            'id_establecimiento' => $idEst,
            'id_punto_emision'   => $idPto,
        ];
        return $this->serieDefectoCache[$cacheKey];
    }

    /** Cache de serieDefecto() por empresa + establecimiento destino. */
    private array $serieDefectoCache = [];

    /**
     * Serie (punto '001') de un establecimiento dado. Respeta el destino (estabDestino) si está fijado;
     * si no, usa el establecimiento propio del documento. Crea el establecimiento/punto si faltan.
     */
    private array $serieEstabCache = [];
    private function serieParaEstab(int $idEmpresa, string $estab, int $idUsuario): array
    {
        $estab = str_pad(preg_replace('/\D/', '', $estab) ?: '001', 3, '0', STR_PAD_LEFT);
        $key = $idEmpresa . '|' . $estab . '|' . ($this->estabDestino ?? '');
        if (isset($this->serieEstabCache[$key])) { return $this->serieEstabCache[$key]; }
        // getEstablecimientoId/getPuntoEmisionId aplican estabDestino cuando está fijado.
        $idEst = $this->getEstablecimientoId($idEmpresa, $estab, $idUsuario);
        $idPto = $this->getPuntoEmisionId($idEmpresa, $estab, '001', $idUsuario);
        $estabField = $this->estabDestino ?? $estab; // dónde queda atribuido el pedido
        return $this->serieEstabCache[$key] = [
            'establecimiento'    => $estabField,
            'punto_emision'      => '001',
            'id_establecimiento' => $idEst,
            'id_punto_emision'   => $idPto,
        ];
    }

    /**
     * Siguiente secuencial LIBRE (9 díg.) de un punto de pedidos: MAX numérico existente + 1. Como el
     * máximo es el más alto, max+1 está garantizado libre (incluso frente al índice único). Se usa para
     * RENUMERAR un pedido cuyo número del viejo ya está ocupado, sin perderlo.
     */
    private function siguienteSecuencialLibre(PDO $pg, int $idEmpresa, int $idPunto, string $amb, int $piso = 0): string
    {
        $q = $pg->prepare("SELECT COALESCE(MAX(NULLIF(regexp_replace(secuencial, '[^0-9]', '', 'g'), '')::bigint), 0)
                             FROM pedidos_cabecera WHERE id_empresa = ? AND id_punto_emision = ? AND tipo_ambiente = ?");
        $q->execute([$idEmpresa, $idPunto, $amb]);
        // max(secuencial ya existente en el punto, número más alto del viejo) + 1: así el renumerado
        // queda por encima de todos los números originales y no colisiona con los que faltan por migrar.
        return str_pad((string) (max((int) $q->fetchColumn(), $piso) + 1), 9, '0', STR_PAD_LEFT);
    }

    /** Número de documento completo "EEE-PPP-SSSSSSSSS" a partir de una serie y un secuencial. */
    private static function numeroDoc(array $serie, string $secuencial): string
    {
        return $serie['establecimiento'] . '-' . $serie['punto_emision'] . '-' . $secuencial;
    }

    /** Ids ya migrados de una entidad (anti-reproceso). */
    private function idsMigrados(PDO $pg, int $idEmpresa, string $entidad): array
    {
        $done = [];
        $q = $pg->prepare("SELECT id_origen FROM migracion_mysql_map WHERE id_empresa = ? AND entidad = ?");
        $q->execute([$idEmpresa, $entidad]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $o) {
            $done[(string) $o] = true;
        }
        return $done;
    }

    /** Prepared statement de inserción en el mapa (idempotente). */
    private function stmtMap(PDO $pg, string $entidad): \PDOStatement
    {
        return $pg->prepare(
            "INSERT INTO migracion_mysql_map (id_empresa, entidad, id_origen, id_destino, clave_natural, vinculado, created_by)
             VALUES (:e, " . $pg->quote($entidad) . ", :o, :d, :cn, :vin, :cb) ON CONFLICT (id_empresa, entidad, id_origen) DO NOTHING"
        );
    }

    /**
     * Enlaza un egreso/ingreso migrado con SU asiento, si la Contabilidad ya se migró: el viejo los une
     * por ingresos_egresos.codigo_contable = encabezado_diario.id_diario, y el mapa 'contabilidad' guarda
     * id_diario → asiento nuevo. Sin esto, un pago migrado DESPUÉS que la Contabilidad quedaba sin asiento
     * hasta volver a migrar la Contabilidad. No pisa un asiento distinto ya enlazado. True si enlazó.
     */
    private function enlazarAsientoMigrado(PDO $pg, int $idEmpresa, string $tabla, int $idDoc, int $codigoContable, array $mapContab): bool
    {
        $idAsiento = $codigoContable > 0 ? ($mapContab[(string) $codigoContable] ?? null) : null;
        if (!$idAsiento) { return false; }
        $st = $pg->prepare("UPDATE $tabla SET id_asiento_contable = ? WHERE id = ? AND id_empresa = ? AND id_asiento_contable IS NULL");
        $st->execute([(int) $idAsiento, $idDoc, $idEmpresa]);
        if ($st->rowCount() === 0) { return false; }
        $pg->prepare("UPDATE asientos_contables_cabecera SET id_referencia_origen = ? WHERE id = ? AND id_empresa = ?")
           ->execute([$idDoc, (int) $idAsiento, $idEmpresa]);
        return true;
    }

    /**
     * Documento que llega ANULADO del viejo con un asiento migrado VIVO enlazado. Al anular, el viejo
     * desvincula su diario (codigo_contable = 0, valor 0), pero si la Contabilidad se migró antes de
     * esa anulación el asiento ya estaba aquí y ninguna re-migración lo tocaba: Contabilidad solo lee
     * diarios vigentes y nunca se entera de que este desapareció. Se anula en la MISMA transacción
     * del documento (un período cerrado propaga el error y ese documento no se reconcilia). Solo
     * asientos 'migracion': el de un documento nativo es de su módulo. True si anuló.
     */
    private function anularAsientoMigradoDeAnulado(PDO $pg, int $idEmpresa, string $tabla, int $idDoc, int $idUsuario): bool
    {
        $st = $pg->prepare("SELECT a.id FROM $tabla d
                              JOIN asientos_contables_cabecera a ON a.id = d.id_asiento_contable
                             WHERE d.id = ? AND d.id_empresa = ?
                               AND a.modulo_origen = 'migracion' AND a.eliminado = false AND a.estado <> 'anulado'
                               AND a.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = d.id_empresa)");
        $st->execute([$idDoc, $idEmpresa]);
        $idAsiento = (int) $st->fetchColumn();
        if ($idAsiento <= 0) { return false; }

        (new \App\Services\modulos\AsientoContableService(
            new \App\repositories\modulos\AsientoContableRepository(),
            new \App\Rules\modulos\AsientoContableRules(),
            new \App\Services\LogSistemaService()
        ))->anularDeDocumento($idAsiento, $idEmpresa, $idUsuario, $tabla === 'egresos_cabecera' ? 'del egreso' : 'del ingreso');
        $pg->prepare("UPDATE $tabla SET id_asiento_contable = NULL WHERE id = ? AND id_empresa = ?")->execute([$idDoc, $idEmpresa]);
        return true;
    }

    /** Fecha a 'Y-m-d' o null (descarta ceros / vacíos). */
    private static function fechaCorta($v): ?string
    {
        $v = trim((string) $v);
        if ($v === '' || strpos($v, '0000') === 0) {
            return null;
        }
        return substr($v, 0, 10);
    }

    /**
     * Estado de una consignación de venta según el sistema viejo: status=0 → Anulada;
     * si tiene fecha_entrega válida → Entregada ("entregado" en el viejo); si no → Emitida.
     * El viejo no guarda un estado literal; "entregado" equivale a tener fecha_entrega.
     */
    private static function estadoConsignacion($status, $fechaEntrega): string
    {
        if ((int) $status === 0) { return 'Anulada'; }
        return self::fechaCorta($fechaEntrega) ? 'Entregada' : 'Emitida';
    }

    /** Cadena vacía -> null (para columnas nullable). */
    private static function nz($v): ?string
    {
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }

    /**
     * Tipo de impuesto SRI de una línea de retención de compra: el viejo `cuerpo_retencion.impuesto`
     * trae el tipo en TEXTO (RENTA/IVA/ISD). El módulo nuevo clasifica renta/iva/isd por el
     * codigo_impuesto = '1' (Renta) / '2' (IVA) / '6' (ISD). Si ya viniera numérico, se respeta.
     */
    private static function tipoImpuestoRet($v): string
    {
        $s = strtoupper(trim((string) $v));
        if ($s === 'IVA') { return '2'; }
        if ($s === 'ISD') { return '6'; }
        if ($s === 'RENTA') { return '1'; }
        return in_array($s, ['1', '2', '6'], true) ? $s : '1';
    }

    /**
     * Normaliza la CLAVE DE ACCESO SRI: solo es válida si tiene exactamente 49 dígitos. Cualquier otra
     * cosa (vacío, o el placeholder '0' que el sistema viejo usa en docs sin autorización) → NULL, para
     * no chocar con los índices únicos parciales sobre clave_acceso (que aplican WHERE clave_acceso IS
     * NOT NULL): varias retenciones con clave '0' reventaban con 23505.
     */
    private static function claveAcceso($v): ?string
    {
        $s = preg_replace('/\D/', '', (string) $v);
        return (strlen((string) $s) === 49) ? $s : null;
    }

    /**
     * Normaliza el NÚMERO DE AUTORIZACIÓN SRI: válido = al menos 10 dígitos (autorización antigua de 10
     * o clave de 49). Cualquier cosa más corta (vacío, o el placeholder '0' del viejo en docs sin
     * autorización) → NULL, para no chocar con el índice único parcial `uq_compras_numaut_activo`
     * (id_empresa, numero_autorizacion) WHERE numero_autorizacion IS NOT NULL AND <> '' — varias
     * compras con numero_autorizacion='0' reventaban con 23505.
     */
    private static function numAutorizacion($v): ?string
    {
        // Solo dígitos: el viejo a veces trae espacios, guiones o texto pegado a la clave, y el valor
        // crudo excedía el VARCHAR(49) de numero_autorizacion (SQLSTATE 22001). Si hay una clave de 49
        // dígitos dentro del texto se toma esa; si no, 10-49 dígitos; más de 49 sin clave clara → NULL.
        $s = (string) $v;
        if (preg_match('/(?<!\d)\d{49}(?!\d)/', $s, $m)) { return $m[0]; }
        $d = (string) preg_replace('/\D/', '', $s);
        $n = strlen($d);
        return ($n >= 10 && $n <= 49) ? $d : null;
    }

    /**
     * Devuelve la clave de acceso solo si ninguna OTRA fila activa de la empresa ya la usa en esa tabla;
     * si ya está tomada → NULL. El viejo a veces repite la MISMA clave en dos documentos distintos
     * (copias o renumeraciones) y los índices únicos parciales (uq_ventas_clave_activo, uq_nc_clave_activo,
     * etc.) rechazaban el 2.º con 23505. Mismo criterio que la dedup de compras: la 1.ª ocurrencia
     * conserva la clave y las siguientes se migran sin ella.
     */
    private function claveLibre(PDO $pg, string $tabla, int $idEmpresa, ?string $clave): ?string
    {
        static $permitidas = [
            'ventas_cabecera', 'notas_credito_cabecera', 'liquidaciones_cabecera', 'guias_remision_cabecera',
            'retencion_compra_cabecera', 'retencion_venta_cabecera',
        ];
        if ($clave === null || !in_array($tabla, $permitidas, true)) { return $clave; }
        $q = $pg->prepare("SELECT 1 FROM {$tabla} WHERE id_empresa = :e AND clave_acceso = :c AND eliminado = false LIMIT 1");
        $q->execute([':e' => $idEmpresa, ':c' => $clave]);
        return $q->fetchColumn() ? null : $clave;
    }

    /** Normaliza un nombre: mayúsculas, sin acentos, espacios colapsados. */
    private static function normalizarNombre(string $s): string
    {
        $s = strtr($s, ['Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U','Ü'=>'U','Ñ'=>'N','á'=>'A','é'=>'E','í'=>'I','ó'=>'O','ú'=>'U','ü'=>'U','ñ'=>'N']);
        return strtoupper(trim(preg_replace('/\s+/', ' ', $s)));
    }

    /**
     * Clave de nombre por conjunto de tokens ORDENADOS (normalizados), para casar nombres con el orden
     * de apellidos/nombres invertido ("GUSTAVO IDROVO MERA" ↔ "IDROVO MERA GUSTAVO"). Descarta tokens
     * de 1 letra (iniciales) para no casar por una inicial suelta.
     */
    private static function tokensNombre(string $s): string
    {
        $s = self::normalizarNombre($s);
        if ($s === '') { return ''; }
        $tk = array_values(array_filter(explode(' ', $s), static fn($w) => strlen($w) >= 2));
        sort($tk);
        return implode(' ', $tk);
    }

    /**
     * ¿El texto (concepto del egreso o descripción libre) corresponde a NÓMINA (pago a empleados)?
     * Cubre sueldos, quincenas, roles de pago, décimos y fondos de reserva. NO incluye IESS ni SRI
     * (esos pagos NO van al empleado, sino a la institución) ni anticipos a proveedores.
     */
    private static function esTextoNomina(string $s): bool
    {
        $t = self::normalizarNombre($s);
        if ($t === '') { return false; }
        foreach (['SUELDO', 'QUINCENA', 'NOMINA', 'ROL DE PAGO', 'ROL PAGO', 'ROLES DE PAGO', 'DECIMO', 'FONDO DE RESERVA', 'FONDOS DE RESERVA', 'ANTICIPO SUELDO', 'REMUNERAC', 'SALARIO'] as $kw) {
            if (strpos($t, $kw) !== false) { return true; }
        }
        return false;
    }

    /**
     * fecha_caducidad de un ítem: la del vencimiento; si viene en CERO/basura (nula, 0000, epoch
     * anterior a 2000) usa la FECHA DEL ÍTEM (fallback) — factura para líneas de factura, fecha del
     * movimiento para el kardex. Decisión del usuario: ningún ítem queda sin caducidad.
     */
    private static function caducidadODef($vencimiento, $fechaItem): ?string
    {
        $cad = self::fechaCorta($vencimiento);
        if ($cad === null || $cad < '2000-01-01') { $cad = self::fechaCorta($fechaItem); }
        return $cad;
    }

    /**
     * Tipo de operación bancaria para el pago migrado de un ingreso/egreso. Solo aplica cuando el pago
     * usa una CUENTA de banco ($idCuenta > 0); en efectivo/otras formas devuelve null. El viejo guarda
     * la letra en `formas_pagos_ing_egr.detalle_pago`: T=Transferencia, D=Depósito, C=Cheque. Mapea a
     * los valores del módulo nuevo (DEPOSITO/TRANSFERENCIA/CHEQUE). Fallback: si hay nº de cheque → CHEQUE,
     * si no → TRANSFERENCIA.
     */
    private static function tipoOperacionBancaria($detalle, int $idCuenta, $cheque): ?string
    {
        if ($idCuenta <= 0) { return null; }
        // Si hay número de cheque, ES un cheque — tiene prioridad sobre la letra de detalle_pago.
        // (Un cheque girado no afecta el saldo hasta cobrarse; marcarlo como TRANSFERENCIA por la
        //  letra lo haría afectar de inmediato y descuadraría la conciliación bancaria.)
        if ((int) $cheque > 0) { return 'CHEQUE'; }
        $d = strtoupper(trim((string) $detalle));
        if ($d !== '') {
            switch ($d[0]) {
                case 'T': return 'TRANSFERENCIA';
                case 'D': return 'DEPOSITO';
                case 'C': return 'CHEQUE';
            }
        }
        return 'TRANSFERENCIA';
    }

    /** Infiere el tipo de identificación SRI a partir del número. */
    private static function inferirTipoId(string $ident): string
    {
        $d = preg_replace('/\D+/', '', $ident);
        if (strlen($d) === 13) return '04'; // RUC
        if (strlen($d) === 10) return '05'; // Cédula
        return '06';                         // Pasaporte / otro
    }

    // ─────────────────────────────────────────────────────────────────
    // MIGRACIÓN DE LAS EMPRESAS (registro de las empresas activas del sistema
    // anterior en el nuevo). Se consolida por RUC base (10 díg.): una empresa
    // por contribuyente + N establecimientos. NO se envía ningún correo: solo
    // se marca `notificacion_pendiente`. La invitación del usuario nuevo y los
    // documentos legales se envían cuando el superadmin ACTUALIZA la empresa
    // (ver EmpresasSistemaController::update()).
    // ─────────────────────────────────────────────────────────────────

    /**
     * Asegura la columna `notificacion_pendiente` en `empresas` (idempotente).
     * Chequea PRIMERO con una lectura barata a information_schema y solo hace el ALTER si falta:
     * `empresas` es una tabla caliente (se lee en cada request); correr el ALTER en cada migración
     * toma un lock ACCESS EXCLUSIVE que puede quedarse esperando y colgar la migración y la app.
     */
    public static function asegurarColumnaNotificacion(PDO $pg): void
    {
        $existe = $pg->query("SELECT 1 FROM information_schema.columns WHERE table_name = 'empresas' AND column_name = 'notificacion_pendiente' LIMIT 1")->fetchColumn();
        if ($existe !== false) { return; }
        $pg->exec("ALTER TABLE empresas ADD COLUMN IF NOT EXISTS notificacion_pendiente boolean NOT NULL DEFAULT false");
    }

    /**
     * Lista los establecimientos del sistema anterior en estado activo
     * (estado='1') cuyo RUC completo todavía NO existe como empresa en el
     * sistema nuevo — agrupados por RUC base (10 díg.) solo para presentarlos
     * juntos en la pantalla. Cada establecimiento migra, por defecto, como su
     * propia empresa nueva (ver migrarEmpresas()): un RUC base con varias
     * filas no es necesariamente un solo negocio con varias sucursales, sino
     * varios clientes distintos que comparten RUC.
     *
     * Si un establecimiento de la base YA existe en el sistema nuevo (se migró
     * antes), no aparece en 'establecimientos' — así una base parcialmente
     * migrada sigue apareciendo con lo que falta, en vez de desaparecer
     * entera. Si no queda ninguno pendiente, la base completa se omite.
     *
     * @return array<int,array{base:string,ruc:string,nombre:string,razon:string,mail:string,tiene_mail:bool,ests:string,n_est:int,establecimientos:array<int,array{ruc:string,codigo:string,nombre:string,nombre_comercial:string,direccion:string,mail:string}>}>
     */
    public function listarEmpresasParaMigrar(): array
    {
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        // RUCs completos (13 díg., por establecimiento) ya presentes en el
        // sistema nuevo → se excluyen esos establecimientos puntuales, no toda
        // la base a la que pertenecen.
        $existentes = [];
        foreach ($pg->query("SELECT DISTINCT ruc FROM empresas WHERE eliminado = false") as $r) {
            $existentes[(string) $r['ruc']] = true;
        }

        // Activas del viejo. Se agrupan en PHP para armar la lista de establecimientos
        // candidatos por RUC base — el usuario decide, por establecimiento, cómo
        // migrar cada uno (ver migrarEmpresas()): un RUC base con varias filas no
        // siempre es una sola empresa con varias sucursales reales; puede haber
        // filas viejas/de prueba, o varios clientes distintos que comparten RUC.
        $rows = $mysql->query(
            "SELECT id, nombre, nombre_comercial, ruc, mail, direccion
               FROM empresas
              WHERE estado = '1'
              ORDER BY ruc"
        )->fetchAll(PDO::FETCH_ASSOC);

        $porBase = [];
        foreach ($rows as $r) {
            if (isset($existentes[(string) $r['ruc']])) { continue; } // ese establecimiento ya se migró
            $porBase[substr((string) $r['ruc'], 0, 10)][] = $r;
        }

        $out = [];
        foreach ($porBase as $base => $filas) {
            $default = $filas[0]; // ordenadas por ruc ASC — solo se usa como preselección, no como decisión
            $ests    = array_map(static fn($f) => substr((string) $f['ruc'], -3), $filas);
            $mail    = trim((string) ($default['mail'] ?? ''));
            $nombre  = trim((string) ($default['nombre_comercial'] ?? '')) ?: trim((string) $default['nombre']);

            $establecimientos = array_map(static function ($f) {
                return [
                    'ruc'              => (string) $f['ruc'],
                    'codigo'           => substr((string) $f['ruc'], -3),
                    'nombre'           => trim((string) $f['nombre']),
                    'nombre_comercial' => trim((string) ($f['nombre_comercial'] ?? '')),
                    'direccion'        => trim((string) ($f['direccion'] ?? '')),
                    'mail'             => trim((string) ($f['mail'] ?? '')),
                ];
            }, $filas);

            $out[] = [
                'base'              => (string) $base,
                'ruc'               => (string) $default['ruc'],
                'nombre'            => $nombre,
                'razon'             => trim((string) $default['nombre']),
                'mail'              => $mail,
                'tiene_mail'        => $mail !== '' && filter_var($mail, FILTER_VALIDATE_EMAIL) !== false,
                'ests'              => implode(', ', $ests),
                'n_est'             => count($filas),
                'establecimientos'  => $establecimientos,
            ];
        }

        usort($out, static fn($a, $b) => strcasecmp($a['nombre'], $b['nombre']));
        return $out;
    }

    /**
     * Registra en el sistema nuevo las empresas del viejo indicadas por su RUC
     * base. Cada establecimiento del sistema anterior es, para esta plataforma,
     * un CLIENTE distinto (una empresa nueva propia) aunque comparta RUC con
     * otro — el mismo RUC puede repetirse entre varias empresas, pero nunca el
     * mismo establecimiento. Por eso, cuando un RUC base tiene más de un
     * establecimiento en el sistema anterior, por defecto cada uno se migra
     * como una empresa separada.
     *
     * $seleccionPorRuc permite decidir, establecimiento por establecimiento
     * (clave = RUC completo, 13 díg., del sistema anterior):
     * - 'separado' (default si no se especifica): se migra como su propia
     *   empresa nueva.
     * - 'no_migrar': no se migra en absoluto.
     * - 'fusion' + 'fusiona_en' (RUC completo de OTRO establecimiento de la
     *   MISMA base, que debe estar en modo 'separado'): sus datos NO generan
     *   una empresa propia — se descartan y solo queda constancia en el
     *   detalle de la migración; el establecimiento destino ('fusiona_en') es
     *   el único que se migra, con sus propios datos (no se combinan campos).
     *
     * Por cada empresa resultante: la crea (con su único establecimiento), la
     * inicializa, crea el usuario administrador (nivel 2, SIN enviar correo) y
     * la marca `notificacion_pendiente`. Idempotente por establecimiento: si
     * ese RUC completo ya existe como empresa en el sistema nuevo, se omite
     * (no toda la base, para no bloquear a los demás establecimientos de la
     * misma base que aún no se hayan migrado).
     *
     * @param string[] $basesSeleccionadas  RUC base (10 díg.)
     * @param array<string,array{modo:string,fusiona_en?:?string}> $seleccionPorRuc RUC completo (13 díg.) => modo elegido para ese establecimiento
     * @return array{migradas:int,omitidas:int,detalle:array<int,array<string,mixed>>}
     */
    public function migrarEmpresas(array $basesSeleccionadas, int $idUsuario, bool $crearAdmin = false, array $seleccionPorRuc = []): array
    {
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();
        self::asegurarColumnaNotificacion($pg);

        $bases = array_values(array_unique(array_filter(
            array_map(static fn($b) => preg_replace('/\D+/', '', (string) $b), $basesSeleccionadas),
            static fn($b) => strlen((string) $b) === 10
        )));

        $res = ['migradas' => 0, 'omitidas' => 0, 'detalle' => []];
        if (!$bases) { return $res; }

        $modelEmpresa  = new \App\models\Empresa();
        $modelUsuario  = new \App\models\Usuario();
        $asignada      = new \App\models\EmpresaAsignada();
        $inicializador = new \App\Services\EmpresaInicializadorService();

        foreach ($bases as $base) {
            // Establecimientos activos del contribuyente en el viejo, para esta base.
            $st = $mysql->prepare(
                "SELECT id, nombre, nombre_comercial, ruc, direccion, telefono, tipo,
                        nom_rep_legal, ced_rep_legal, mail, cod_prov, cod_ciudad,
                        nombre_contador, ruc_contador
                   FROM empresas
                  WHERE LEFT(ruc,10) = :b AND estado = '1'
                  ORDER BY ruc"
            );
            $st->execute([':b' => $base]);
            $filas = $st->fetchAll(PDO::FETCH_ASSOC);
            if (!$filas) {
                $res['omitidas']++;
                $res['detalle'][] = ['base' => $base, 'ok' => false, 'nombre' => '', 'establecimientos' => 0, 'usuario' => '', 'msg' => 'Sin establecimientos activos en el sistema anterior.'];
                continue;
            }
            $filasPorRuc = [];
            foreach ($filas as $f) { $filasPorRuc[(string) $f['ruc']] = $f; }

            // Resolver, por establecimiento, si migra solo, se fusiona en otro, o
            // se descarta. Agrupa por RUC "objetivo": cada objetivo termina en UNA
            // empresa nueva, con la data de sus fusionados solo como referencia.
            $grupos = [];
            foreach ($filas as $f) {
                $ruc = (string) $f['ruc'];
                $sel = $seleccionPorRuc[$ruc] ?? ['modo' => 'separado'];
                $modo = (string) ($sel['modo'] ?? 'separado');

                if ($modo === 'no_migrar') {
                    continue;
                }

                if ($modo === 'fusion') {
                    $objetivo = trim((string) ($sel['fusiona_en'] ?? ''));
                    // El objetivo debe ser otro establecimiento real de esta misma
                    // base; si no vino válido, se trata como separado (nunca se
                    // pierde silenciosamente por un dato mal formado del frontend).
                    if ($objetivo === '' || !isset($filasPorRuc[$objetivo]) || $objetivo === $ruc) {
                        $grupos[$ruc]['objetivo']   = $f;
                        $grupos[$ruc]['fusionados'] = $grupos[$ruc]['fusionados'] ?? [];
                    } else {
                        $grupos[$objetivo]['fusionados'][] = $f;
                    }
                    continue;
                }

                // separado (default)
                $grupos[$ruc]['objetivo']   = $f;
                $grupos[$ruc]['fusionados'] = $grupos[$ruc]['fusionados'] ?? [];
            }

            if (!$grupos) {
                $res['omitidas']++;
                $res['detalle'][] = ['base' => $base, 'ok' => false, 'nombre' => '', 'establecimientos' => 0, 'usuario' => '', 'msg' => 'No se seleccionó ningún establecimiento para migrar de este RUC base.'];
                continue;
            }

            foreach ($grupos as $rucObjetivo => $grupo) {
                $matriz = $grupo['objetivo'] ?? ($filasPorRuc[$rucObjetivo] ?? null);
                if ($matriz === null) { continue; } // no debería ocurrir

                $det = ['base' => $base, 'ok' => false, 'nombre' => '', 'establecimientos' => 0, 'usuario' => '', 'msg' => ''];
                try {
                    // La empresa nueva SIEMPRE se crea con el RUC del contribuyente = base(10) + '001'
                    // y establecimiento matriz '001' (estándar del sistema nuevo), sin importar de qué
                    // establecimiento del viejo provenga la data. Los demás establecimientos se crean
                    // como sucursales al migrar sus documentos (con el filtro de establecimiento).
                    $ruc001 = substr((string) $matriz['ruc'], 0, 10) . '001';

                    // Idempotencia: si ya existe la empresa (RUC base+001) en el nuevo, se omite.
                    $chk = $pg->prepare("SELECT 1 FROM empresas WHERE ruc = :r AND eliminado = false LIMIT 1");
                    $chk->execute([':r' => $ruc001]);
                    if ($chk->fetchColumn() !== false) {
                        $res['omitidas']++; $det['msg'] = 'Ya existe en el sistema nuevo.';
                        $res['detalle'][] = $det; continue;
                    }

                    $det['nombre'] = trim((string) ($matriz['nombre_comercial'] ?: $matriz['nombre']));

                    // 1) Crear la empresa. Empresa::crear() ya inserta su único
                    //    establecimiento y la bodega Central por defecto.
                    $idEmpresa = $modelEmpresa->crear([
                        'nombre'           => (string) $matriz['nombre'],
                        'nombre_comercial' => (string) $matriz['nombre_comercial'],
                        'ruc'              => $ruc001,
                        'establecimiento'  => '001',
                        'direccion'        => (string) $matriz['direccion'],
                        'telefono'         => (string) $matriz['telefono'],
                        'tipo'             => (string) ($matriz['tipo'] ?: '1'),
                        'nom_rep_legal'    => (string) $matriz['nom_rep_legal'],
                        'ced_rep_legal'    => (string) $matriz['ced_rep_legal'],
                        'mail'             => (string) $matriz['mail'],
                        'cod_prov'         => (string) $matriz['cod_prov'],
                        'cod_ciudad'       => (string) $matriz['cod_ciudad'],
                        'nombre_contador'  => (string) $matriz['nombre_contador'],
                        'ruc_contador'     => (string) $matriz['ruc_contador'],
                        'estado'           => '1',
                        'estado_pago'      => 'pendiente',
                        'max_usuarios'     => 3,
                        'id_usuario'       => (string) $idUsuario,
                    ]);

                    // Ambiente producción + marca de notificación pendiente (correo al actualizar).
                    $up = $pg->prepare("UPDATE empresas SET tipo_ambiente = 2, notificacion_pendiente = true WHERE id = :id");
                    $up->execute([':id' => $idEmpresa]);

                    // Asignar al superadmin que migra (paridad con la creación manual).
                    $asignada->asignar($idEmpresa, $idUsuario, $idUsuario);

                    // 2) Inicializar (punto de emisión, unidades, formas de pago, secuenciales, config facturación).
                    $inicializador->inicializar($idEmpresa, $idUsuario);
                    $det['establecimientos'] = 1;

                    $fusionados = $grupo['fusionados'] ?? [];
                    if ($fusionados) {
                        $codigos = array_map(static fn($f) => substr((string) $f['ruc'], -3), $fusionados);
                        $det['msg'] = 'Se fusionaron aquí los establecimientos ' . implode(', ', $codigos) . ' (sus datos no se migraron por separado).';
                    }

                    // 3) Usuario administrador (nivel 2) SIN enviar correo. Solo si se solicitó.
                    if (!$crearAdmin) {
                        $det['usuario'] = 'no solicitado';
                    } else {
                        $correo = trim((string) $matriz['mail']);
                        if ($correo !== '' && filter_var($correo, FILTER_VALIDATE_EMAIL)) {
                            if ($modelUsuario->existePorCorreo($correo)) {
                                $det['usuario'] = 'omitido (correo ya registrado)';
                            } else {
                                $nombreU = trim((string) $matriz['nom_rep_legal']);
                                if ($nombreU === '') { $nombreU = trim((string) ($matriz['nombre_comercial'] ?: $matriz['nombre'])) ?: 'Administrador'; }
                                $u = $modelUsuario->crearPorCorreo($nombreU, $correo, $idUsuario, 2);
                                $asignada->asignar($idEmpresa, (int) $u['id'], $idUsuario);
                                $det['usuario'] = 'creado';
                            }
                        } else {
                            $det['usuario'] = 'sin correo válido';
                        }
                    }

                    // 4) Registro en el mapa (trazabilidad; no participa de "Eliminar migrados").
                    $map = $pg->prepare(
                        "INSERT INTO migracion_mysql_map (id_empresa, entidad, id_origen, id_destino, clave_natural, vinculado, created_by, created_at)
                         VALUES (:e, 'empresa_registro', :orig, :dest, :cn, false, :u, NOW())
                         ON CONFLICT DO NOTHING"
                    );
                    $map->execute([':e' => $idEmpresa, ':orig' => (int) $matriz['id'], ':dest' => $idEmpresa, ':cn' => (string) $matriz['ruc'], ':u' => $idUsuario]);
                    foreach ($fusionados as $f) {
                        $map->execute([':e' => $idEmpresa, ':orig' => (int) $f['id'], ':dest' => $idEmpresa, ':cn' => (string) $f['ruc'], ':u' => $idUsuario]);
                    }

                    // No pisar el aviso de fusión si ya se puso arriba.
                    $det['ok'] = true; $det['id_destino'] = $idEmpresa;
                    if ($det['msg'] === '') { $det['msg'] = 'Migrada.'; }
                    $res['migradas']++;
                } catch (Throwable $e) {
                    $det['msg'] = 'Error: ' . $e->getMessage();
                }
                $res['detalle'][] = $det;
            }
        }

        return $res;
    }

    // ─────────────────────────────────────────────────────────────────
    // MIGRACIÓN DE USUARIOS (usuarios activos del sistema anterior → usuarios
    // NIVEL 1 en el nuevo). Se dedupe por correo, se omiten los ya registrados,
    // se crean con token de registro (contraseñas viejas son MD5, incompatibles;
    // NO se envía correo) y se asignan a las empresas nuevas que correspondan por
    // RUC (vía empresa_asignada del viejo), si ya están migradas.
    // ─────────────────────────────────────────────────────────────────

    /** base RUC (10 díg.) de una empresa NUEVA, o null si no existe. */
    private function baseRucEmpresaNueva(PDO $pg, int $idEmpresa): ?string
    {
        $st = $pg->prepare("SELECT LEFT(ruc,10) FROM empresas WHERE id = ? AND eliminado = false LIMIT 1");
        $st->execute([$idEmpresa]);
        $b = $st->fetchColumn();
        return $b === false ? null : (string) $b;
    }

    /**
     * Usuarios activos (estado=1) del viejo asignados a la(s) empresa(s) del MISMO RUC de la empresa
     * NUEVA seleccionada, con correo, deduplicados por correo y EXCLUYENDO los que ya existen en el
     * nuevo. Se muestran para migrarlos a esa misma empresa.
     *
     * @return array<int,array{mail:string,nombre:string,cedula:string,telefono:string}>
     */
    public function listarUsuariosParaMigrar(int $idEmpresa): array
    {
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $base = $this->baseRucEmpresaNueva($pg, $idEmpresa);
        if ($base === null) { return []; }

        // Empresas VIEJAS con ese RUC base.
        $qe = $mysql->prepare("SELECT id FROM empresas WHERE LEFT(ruc,10) = :b");
        $qe->execute([':b' => $base]);
        $oldEmpIds = array_map('intval', $qe->fetchAll(PDO::FETCH_COLUMN));
        if (!$oldEmpIds) { return []; }
        $in = implode(',', $oldEmpIds);

        // Usuarios activos asignados a esas empresas viejas (con correo).
        $rows = $mysql->query(
            "SELECT DISTINCT u.id, u.nombre, u.cedula, u.mail, u.telefono
               FROM usuarios u JOIN empresa_asignada ea ON ea.id_usuario = u.id
              WHERE ea.id_empresa IN ($in) AND u.estado = 1 AND TRIM(COALESCE(u.mail,'')) <> ''
              ORDER BY u.id"
        )->fetchAll(PDO::FETCH_ASSOC);

        // Correos ya en el nuevo → se excluyen (no repetir correo, no re-registrar).
        $existentes = [];
        foreach ($pg->query("SELECT LOWER(TRIM(mail)) AS m FROM usuarios WHERE mail IS NOT NULL AND TRIM(mail) <> '' AND eliminado = false") as $r) {
            $existentes[(string) $r['m']] = true;
        }

        $porMail = [];
        foreach ($rows as $r) {
            $mail = strtolower(trim((string) $r['mail']));
            if (isset($existentes[$mail]) || isset($porMail[$mail])) { continue; } // ya registrado o duplicado
            $porMail[$mail] = [
                'mail'     => trim((string) $r['mail']),
                'nombre'   => trim((string) $r['nombre']),
                'cedula'   => trim((string) $r['cedula']),
                'telefono' => trim((string) $r['telefono']),
            ];
        }
        $out = array_values($porMail);
        usort($out, static fn($a, $b) => strcasecmp($a['nombre'], $b['nombre']));
        return $out;
    }

    /**
     * Crea en el nuevo los usuarios indicados por correo, como NIVEL 1, con token de registro (sin
     * enviar correo), y los asigna a la empresa destino seleccionada. Idempotente: omite los correos
     * que ya existen en el nuevo. Cada usuario debe ser un usuario activo del viejo asignado a una
     * empresa del mismo RUC que la destino.
     *
     * @param string[] $mailsSeleccionados
     * @return array{migrados:int,omitidos:int,asignaciones:int,detalle:array<int,array<string,mixed>>,mensaje:string}
     */
    public function migrarUsuarios(array $mailsSeleccionados, int $idEmpresaDestino, int $idUsuario): array
    {
        $mysql = LegacyMysqlConnection::get();
        $pg    = Database::getConnection();

        $res = ['migrados' => 0, 'omitidos' => 0, 'asignaciones' => 0, 'detalle' => [], 'mensaje' => ''];
        $base = $this->baseRucEmpresaNueva($pg, $idEmpresaDestino);
        if ($base === null) { $res['mensaje'] = 'La empresa destino no es válida.'; return $res; }

        $mails = array_values(array_unique(array_filter(array_map(static fn($m) => strtolower(trim((string) $m)), $mailsSeleccionados), static fn($m) => $m !== '')));
        if (!$mails) { $res['mensaje'] = 'No se seleccionó ningún usuario.'; return $res; }

        $asignada = new \App\models\EmpresaAsignada();

        // Correos y cédulas ya usados (unicidad).
        $mailUsados = []; $cedUsadas = [];
        foreach ($pg->query("SELECT LOWER(TRIM(mail)) AS m, cedula FROM usuarios WHERE eliminado = false") as $r) {
            if ($r['m'] !== null) { $mailUsados[(string) $r['m']] = true; }
            if ($r['cedula'] !== null) { $cedUsadas[(string) $r['cedula']] = true; }
        }

        $selUser = $mysql->prepare("SELECT id, nombre, cedula, telefono FROM usuarios WHERE estado = 1 AND LOWER(TRIM(mail)) = :m ORDER BY id LIMIT 1");
        $insUser = $pg->prepare("INSERT INTO usuarios (nombre, cedula, password, nivel, estado, mail, token, telefono) VALUES (:n, :c, :p, 1, 1, :m, :t, :tel) RETURNING id");
        $insUA   = $pg->prepare("INSERT INTO usuario_asignado (id_usuario, id_adm) SELECT :u, :a WHERE NOT EXISTS (SELECT 1 FROM usuario_asignado WHERE id_usuario = :u AND id_adm = :a)");

        foreach ($mails as $mail) {
            $det = ['mail' => $mail, 'ok' => false, 'nombre' => '', 'asignadas' => 0, 'msg' => ''];
            try {
                if (isset($mailUsados[$mail])) { $res['omitidos']++; $det['msg'] = 'Ya registrado en el sistema nuevo.'; $res['detalle'][] = $det; continue; }
                $selUser->execute([':m' => $mail]);
                $u = $selUser->fetch(PDO::FETCH_ASSOC);
                if (!$u) { $res['omitidos']++; $det['msg'] = 'No se encontró usuario activo con ese correo.'; $res['detalle'][] = $det; continue; }

                $det['nombre'] = trim((string) $u['nombre']);
                $ced = trim((string) $u['cedula']);
                if ($ced === '' || isset($cedUsadas[$ced])) { $ced = substr(md5($mail), 0, 15); } // cédula única obligatoria
                $token  = bin2hex(random_bytes(16));
                $hash   = password_hash($token, PASSWORD_DEFAULT) ?: md5($token);
                $nombre = trim((string) $u['nombre']) !== '' ? trim((string) $u['nombre']) : $mail;
                $tel    = trim((string) $u['telefono']); // NOT NULL → '' si vacío

                $pg->beginTransaction();
                $insUser->execute([':n' => $nombre, ':c' => $ced, ':p' => $hash, ':m' => $mail, ':t' => $token, ':tel' => $tel]);
                $idNuevo = (int) $insUser->fetchColumn();
                $insUA->execute([':u' => $idNuevo, ':a' => $idUsuario]);
                // Asignar a la EMPRESA DESTINO seleccionada.
                $asignada->asignar($idEmpresaDestino, $idNuevo, $idUsuario);
                $det['asignadas'] = 1; $res['asignaciones']++;
                $pg->commit();

                $mailUsados[$mail] = true; $cedUsadas[$ced] = true;
                $det['ok'] = true; $det['msg'] = 'Creado (nivel 1) y asignado.'; $res['migrados']++;
            } catch (Throwable $e) {
                if ($pg->inTransaction()) { $pg->rollBack(); }
                $det['msg'] = 'Error: ' . substr($e->getMessage(), 0, 150);
            }
            $res['detalle'][] = $det;
        }

        return $res;
    }
}
