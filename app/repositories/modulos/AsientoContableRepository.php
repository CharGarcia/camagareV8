<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\models\AsientoContableCabecera;
use App\models\AsientoContableDetalle;

class AsientoContableRepository
{
    private AsientoContableCabecera $modelCabecera;
    private AsientoContableDetalle $modelDetalle;

    public function __construct()
    {
        $this->modelCabecera = new AsientoContableCabecera();
        $this->modelDetalle = new AsientoContableDetalle();
    }

    /**
     * Debe/Haber de la pestaña Detalles: se formatean por línea, así que solo se miran si la
     * palabra PUEDE estar dentro de un monto (un monto no lleva guion salvo al inicio). Así un
     * número de documento («001-001-000012345») no convierte a texto cada línea de la empresa.
     * `%` y `_` son comodines de LIKE y `\` su escape.
     */
    private const SI_CABE_EN_MONTO = '/^(?=.*\d)-?[\d.,_%\\\\]+$/';

    /** Asientos más recientes que revisa el primer paso de buscarEnDetalles(). */
    private const DETALLES_ASIENTOS_RECIENTES = 3000;

    /** Prepara y ejecuta una consulta de lectura (punto único usado por el listado y su buscador). */
    protected function ejecutarLectura(string $sql, array $params = []): \PDOStatement
    {
        $stmt = \App\core\Database::getConnection()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /**
     * Texto del asiento que busca el listado: comprobante, concepto, observaciones, fecha
     * (Y-m-d, como se ve en la tabla, y d-m-Y) y total. Expresión INMUTABLE (sin TO_CHAR ni
     * casts de fecha a texto) porque es también la del índice idx_trgm_asientos_cabecera.
     */
    private static function exprAsiento(string $a = ''): string
    {
        $m = \App\Helpers\MotorBusqueda::class;
        return "COALESCE({$a}numero_comprobante, '')"
             . " || ' ' || COALESCE({$a}concepto, '')"
             . " || ' ' || COALESCE({$a}observaciones, '')"
             . " || ' ' || " . $m::fechaIso("{$a}fecha_asiento")
             . " || ' ' || " . $m::fechaDmy("{$a}fecha_asiento")
             . " || ' ' || COALESCE({$a}total_debe::text, '')";
    }

    /** Referencias de una línea (Egreso 001-..., Factura ...). También es la de idx_trgm_asientos_det_ref. */
    private static function exprReferenciasLinea(string $d = ''): string
    {
        return "COALESCE({$d}documento_referencia, '') || ' ' || COALESCE({$d}referencia_detalle, '')";
    }

    /**
     * Fuentes del texto libre del listado. Mismo alcance que antes: columnas del listado,
     * usuario que registró y referencias de las líneas. Decisión del usuario: Tipo, Origen y
     * Estado NO entran en el texto libre (se filtran desde el modal), y las cuentas de las
     * líneas se buscan en la pestaña Detalles (en el texto libre casi todo asiento coincidiría
     * con cualquier cuenta de uso común).
     *
     * Cada fuente es un `conjunto`: una consulta que devuelve ids de asiento de la empresa, con
     * `{cond}` donde va la comparación de la palabra. `indice` usa el mismo formato que
     * App\Helpers\MotorBusqueda::sqlIndices(), así que el índice sale de la misma expresión.
     */
    private function fuentesBusqueda(): array
    {
        return [
            // Datos propios del asiento
            [
                'conjunto' => 'SELECT ax.id FROM asientos_contables_cabecera ax WHERE ax.id_empresa = :id_empresa AND {cond}',
                'expr'     => self::exprAsiento('ax.'),
                'indice'   => ['tabla' => 'asientos_contables_cabecera', 'nombre' => 'idx_trgm_asientos_cabecera', 'expr' => self::exprAsiento()],
            ],
            // Total escrito con coma decimal ("34,78"): el texto indexado lo guarda con punto.
            [
                'conjunto' => 'SELECT ax.id FROM asientos_contables_cabecera ax WHERE ax.id_empresa = :id_empresa AND {cond}',
                'expr'     => 'ax.total_debe', 'crudo' => true, 'si' => '/^\d+,\d{1,2}$/',
            ],
            // Usuario que registró: tabla chica, sin índice.
            [
                'conjunto' => 'SELECT ax.id FROM asientos_contables_cabecera ax WHERE ax.id_empresa = :id_empresa
                                  AND ax.created_by IN (SELECT ux.id FROM usuarios ux WHERE {cond})',
                'expr'     => "COALESCE(ux.nombre, '')",
            ],
            // Documentos y referencias de las líneas (Egreso 001-..., Factura ...)
            [
                'conjunto' => 'SELECT dx.id_asiento FROM asientos_contables_detalle dx
                               WHERE dx.id_empresa = :id_empresa AND dx.eliminado = false AND {cond}',
                'expr'     => self::exprReferenciasLinea('dx.'),
                'indice'   => ['tabla' => 'asientos_contables_detalle', 'nombre' => 'idx_trgm_asientos_det_ref', 'expr' => self::exprReferenciasLinea()],
            ],
        ];
    }

    /**
     * Condición del texto libre: todas las palabras (en cualquier orden) deben aparecer en
     * alguna fuente; insensible a mayúsculas y tildes. Por palabra, UN solo
     * `a.id IN (fuente1 UNION fuente2 …)`.
     *
     * Rendimiento (23-09-2026, medido con 150.000 asientos por empresa y 4 líneas cada uno):
     *  - Antes era FiltrosBusqueda::condicionTexto(): unaccent() fila por fila (no indexable),
     *    y las referencias de las líneas en un EXISTS que PostgreSQL 18 convierte en un
     *    conjunto de TODA la tabla de líneas —todas las empresas, sin filtrar id_empresa—,
     *    quitándole las tildes a cada una, una vez por palabra.
     *  - NO usar MotorBusqueda::condicion() aquí: arma un `a.id IN (…) OR a.id IN (…)` por
     *    palabra, y dentro de un OR PostgreSQL no puede hacer semi-join. Con una palabra que
     *    está en casi todos los asientos ("factura") el conjunto no cabe en work_mem, deja de
     *    hashearse y se recorre por cada fila: la búsqueda "factura 001" pasó de 8 minutos sin
     *    terminar. Con la UNION, cada palabra es un semi-join por hash, lineal.
     */
    private function condicionTextoLibre(string $texto, array &$params): string
    {
        $palabras = array_values(array_filter(preg_split('/\s+/u', trim($texto)) ?: [], fn($p) => $p !== ''));
        $m = \App\Helpers\MotorBusqueda::class;

        $condiciones = [];
        foreach ($palabras as $i => $palabra) {
            $ph = ":tl_{$i}";
            $phNum = ":tl_{$i}_n";
            $usaPh = $usaPhNum = false;

            $selects = [];
            foreach ($this->fuentesBusqueda() as $f) {
                if (!empty($f['si']) && !preg_match((string) $f['si'], $palabra)) {
                    continue;
                }
                if (!empty($f['crudo'])) {
                    // Solo llega aquí una palabra con coma decimal: se compara con punto.
                    $cond = "({$f['expr']})::text ILIKE {$phNum}";
                    $usaPhNum = true;
                } else {
                    $cond = $m::sinTildes((string) $f['expr']) . ' ILIKE ' . $m::sinTildes($ph);
                    $usaPh = true;
                }
                $selects[] = str_replace('{cond}', $cond, (string) $f['conjunto']);
            }

            if ($usaPh) {
                $params[$ph] = '%' . $palabra . '%';
            }
            if ($usaPhNum) {
                $params[$phNum] = '%' . str_replace(',', '.', $palabra) . '%';
            }
            $condiciones[] = $selects === [] ? 'FALSE' : 'a.id IN (' . implode(' UNION ', $selects) . ')';
        }

        return $condiciones === [] ? '' : '(' . implode(' AND ', $condiciones) . ')';
    }

    /** SQL de los índices que necesita la búsqueda de este módulo (para database/*.sql). */
    public function sqlIndicesBusqueda(): array
    {
        return \App\Helpers\MotorBusqueda::sqlIndices($this->fuentesBusqueda());
    }

    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir): array
    {
        $offset = ($page - 1) * $perPage;

        $where = "WHERE a.id_empresa = :id_empresa AND a.eliminado = false
                  AND a.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";

        $params = [':id_empresa' => $idEmpresa];

        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            // Conjuntos indexables (ver condicionTextoLibre()): cada fuente se resuelve una vez
            // por palabra con su índice trigram, en vez de quitarle las tildes a cada asiento y
            // a cada línea de la empresa.
            $condicion = $this->condicionTextoLibre($parsed['texto_libre'], $params);
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }
        // Claves del modal de filtros (las viejas se conservan: viajan en URLs guardadas).
        \App\Helpers\FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'    => [
                'concepto'      => 'a.concepto',
                'numero'        => 'a.numero_comprobante',
                'origen'        => 'a.modulo_origen',
                'observaciones' => 'a.observaciones',
            ],
            'exacto'   => [
                'estado'   => 'a.estado',
                // Hay tipos guardados en mayúsculas (VENTAS, EGRESOS…): se compara en minúsculas.
                'tipo'     => 'LOWER(a.tipo_comprobante)',
                'modulo'   => 'a.modulo_origen',
                'usuario'  => 'a.created_by',
                // cuadrado:si / cuadrado:no — Debe = Haber
                'cuadrado' => "CASE WHEN COALESCE(a.total_debe, 0) = COALESCE(a.total_haber, 0) THEN 'si' ELSE 'no' END",
                // editado:si / editado:no — asiento automático corregido a mano
                'editado'  => "CASE WHEN a.editado_manual THEN 'si' ELSE 'no' END",
            ],
            'fecha'    => [
                'fecha'    => 'a.fecha_asiento',
                'registro' => 'a.created_at',
            ],
            'numerico' => [
                'total' => 'a.total_debe',
            ],
            // Lo que vive en las líneas: el asiento entra si ALGUNA línea cumple.
            'existe'   => [
                'cuenta'     => ['tipo' => 'texto', 'col' => "CONCAT_WS(' ', pc.codigo, pc.nombre)",
                                 'sql'  => 'EXISTS (SELECT 1 FROM asientos_contables_detalle d LEFT JOIN plan_cuentas pc ON pc.id = d.id_cuenta_contable WHERE d.id_asiento = a.id AND d.eliminado = false AND {cond})'],
                'referencia' => ['tipo' => 'texto', 'col' => "CONCAT_WS(' ', d.documento_referencia, d.referencia_detalle)",
                                 'sql'  => 'EXISTS (SELECT 1 FROM asientos_contables_detalle d WHERE d.id_asiento = a.id AND d.eliminado = false AND {cond})'],
            ],
        ]);

        // Debe cubrir TODAS las columnas con `data-sort` del thead de la vista: las que
        // falten se descartan acá en silencio y el listado se ordena por fecha_asiento, así
        // que el usuario ve el encabezado marcado pero las filas sin reordenar.
        // 'tipo_comprobante' y 'modulo_origen' faltaban y sí se ofrecen como ordenables.
        $ordenColPermitidas = [
            'fecha_asiento', 'numero_comprobante', 'tipo_comprobante',
            'concepto', 'modulo_origen', 'total_debe', 'estado',
        ];
        $ordenCol = in_array($ordenCol, $ordenColPermitidas, true) ? $ordenCol : 'fecha_asiento';
        $ordenDir = in_array(strtoupper($ordenDir), ['ASC', 'DESC'], true) ? strtoupper($ordenDir) : 'DESC';

        // Desempate por id: ninguna columna ordenable es única (varios asientos
        // comparten fecha_asiento), y sin un criterio estable LIMIT/OFFSET puede
        // repetir una fila en dos páginas y saltarse otra.
        // Conteo y página en una sola consulta (el WHERE con búsqueda se evalúa una vez).
        return \App\Helpers\ListadoPaginado::consultar(
            fn(string $sql, array $p): array => $this->ejecutarLectura($sql, $p)->fetchAll(\PDO::FETCH_ASSOC),
            [
                'tabla'       => 'asientos_contables_cabecera',
                'alias'       => 'a',
                'where'       => $where,
                'orderBy'     => "ORDER BY a.{$ordenCol} {$ordenDir}, a.id DESC",
                'select'      => 'a.id, a.fecha_asiento, a.tipo_comprobante, a.numero_comprobante, a.concepto, a.estado, a.modulo_origen, a.total_debe, a.total_haber',
                'perPage'     => $perPage,
                'offset'      => $offset,
                'conBusqueda' => trim($buscar) !== '',
            ],
            $params
        );
    }

    /**
     * Opciones de los selects del modal de filtros del listado: solo lo que la empresa
     * ya usó (tipos de comprobante en minúsculas, orígenes y usuarios que registraron).
     *
     * @return array{tipos: string[], modulos: string[], usuarios: array<int, array{id:int, nombre:string}>}
     */
    public function getOpcionesFiltroListado(int $idEmpresa): array
    {
        $params = [':id_empresa' => $idEmpresa];
        $whereBase = "a.id_empresa = :id_empresa AND a.eliminado = false
                      AND a.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";

        $tipos = $this->ejecutarLectura(
            "SELECT DISTINCT LOWER(a.tipo_comprobante) AS tipo FROM asientos_contables_cabecera a
             WHERE $whereBase AND COALESCE(a.tipo_comprobante, '') <> '' ORDER BY 1",
            $params
        )->fetchAll(\PDO::FETCH_COLUMN);
        $modulos = $this->ejecutarLectura(
            "SELECT DISTINCT a.modulo_origen FROM asientos_contables_cabecera a
             WHERE $whereBase AND COALESCE(a.modulo_origen, '') <> '' ORDER BY 1",
            $params
        )->fetchAll(\PDO::FETCH_COLUMN);
        $usuarios = $this->ejecutarLectura(
            "SELECT DISTINCT u.id, u.nombre FROM asientos_contables_cabecera a
             JOIN usuarios u ON u.id = a.created_by
             WHERE $whereBase ORDER BY u.nombre",
            $params
        )->fetchAll(\PDO::FETCH_ASSOC);

        return ['tipos' => $tipos, 'modulos' => $modulos, 'usuarios' => $usuarios];
    }

    /**
     * Búsqueda libre DENTRO de los asientos (pestaña "Detalles" del modal de filtros):
     * cada línea (cuenta, referencias, tercero, centro de costo, proyecto, debe/haber)
     * que coincide con el texto, junto con el asiento al que pertenece. Mismo alcance
     * que el listado (empresa, no eliminados, ambiente) y, si se indica, solo los
     * asientos registrados por ese usuario.
     *
     * @return array<int, array<string, mixed>>
     */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $params = [':id_empresa' => $idEmpresa];
        $whereBase = "a.id_empresa = :id_empresa AND a.eliminado = false
                      AND a.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";
        if ($idUsuario !== null) {
            $whereBase .= " AND a.created_by = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }

        // Rendimiento (17-09-2026, medido con 200.000 asientos y 800.000 líneas). Antes cada línea
        // de la empresa se cruzaba con cuenta, centro de costo, proyecto y tercero y se le
        // quitaban tildes a todo junto: una palabra frecuente tardaba 0,1-1,8 s y una rara (un
        // número de documento, un monto) 2,5-40 s. Ahora:
        //  - Cuentas, centros, proyectos y terceros que coinciden se calculan una vez por palabra
        //    (solo los de la empresa) como arreglo: `= ANY(ARRAY(...))` y no `IN (SELECT ...)`,
        //    porque el IN deja la lectura de las líneas en un solo proceso y el arreglo permite
        //    que PostgreSQL la reparta entre varios.
        //  - El Debe/Haber solo se mira si la palabra cabe en un monto.
        //  - Se busca en dos pasos (abajo) y los cruces para mostrar se hacen solo para las
        //    filas que se devuelven.
        $condDet = \App\Helpers\FiltrosBusqueda::condicionTexto(
            [
                'd.referencia_detalle', 'd.documento_referencia',
                ['sql' => 'd.debe::text',  'si' => self::SI_CABE_EN_MONTO],
                ['sql' => 'd.haber::text', 'si' => self::SI_CABE_EN_MONTO],
                ['col' => "CONCAT_WS(' ', pc.codigo, pc.nombre)",
                 'sql' => 'd.id_cuenta_contable = ANY(ARRAY(SELECT pc.id FROM plan_cuentas pc WHERE pc.id_empresa = :id_empresa AND {cond}))'],
                ['col' => 'cc.nombre',
                 'sql' => 'd.id_centro_costo = ANY(ARRAY(SELECT cc.id FROM centro_costos cc WHERE cc.id_empresa = :id_empresa AND {cond}))'],
                ['col' => 'pr.nombre',
                 'sql' => 'd.id_proyecto = ANY(ARRAY(SELECT pr.id FROM proyectos pr WHERE pr.id_empresa = :id_empresa AND {cond}))'],
                ['col' => "CONCAT_WS(' ', cl.nombre, cl.identificacion)",
                 'sql' => "d.tipo_entidad = 'cliente' AND d.id_entidad = ANY(ARRAY(SELECT cl.id FROM clientes cl WHERE cl.id_empresa = :id_empresa AND {cond}))"],
                ['col' => "CONCAT_WS(' ', pv.razon_social, pv.nombre_comercial, pv.identificacion)",
                 'sql' => "d.tipo_entidad = 'proveedor' AND d.id_entidad = ANY(ARRAY(SELECT pv.id FROM proveedores pv WHERE pv.id_empresa = :id_empresa AND {cond}))"],
                ['col' => "CONCAT_WS(' ', em.nombres_apellidos, em.identificacion)",
                 'sql' => "d.tipo_entidad = 'empleado' AND d.id_entidad = ANY(ARRAY(SELECT em.id FROM empleados em WHERE em.id_empresa = :id_empresa AND {cond}))"],
            ],
            $q, $params, 'dt'
        );
        if ($condDet === '') {
            return [];
        }

        $limit = max(1, min(200, $limit));

        // Paso 1: solo las líneas de los asientos más recientes. Si ahí ya hay $limit
        // coincidencias, son exactamente las primeras del orden completo (fecha e id
        // descendentes): cualquier asiento que quedó fuera va después. Resuelve al instante lo
        // frecuente (una cuenta, un cliente habitual).
        $filas = $this->ejecutarLectura(
            "WITH recientes AS MATERIALIZED (
                 SELECT a.id, a.numero_comprobante, a.fecha_asiento, a.concepto, a.estado
                 FROM asientos_contables_cabecera a
                 WHERE $whereBase
                 ORDER BY a.fecha_asiento DESC, a.id DESC
                 LIMIT " . self::DETALLES_ASIENTOS_RECIENTES . "
             ),
             top AS MATERIALIZED (
                 SELECT d.id AS id_detalle, r.id AS id_asiento, r.numero_comprobante, r.fecha_asiento, r.concepto, r.estado
                 FROM recientes r
                 JOIN asientos_contables_detalle d ON d.id_asiento = r.id
                 WHERE d.id_empresa = :id_empresa AND d.eliminado = false
                   AND $condDet
                 ORDER BY r.fecha_asiento DESC, r.id DESC, d.id
                 LIMIT $limit
             )
             " . $this->sqlFilasDetalles(),
            $params
        )->fetchAll(\PDO::FETCH_ASSOC);
        if (count($filas) >= $limit) {
            return $filas;
        }

        // Paso 2: no alcanzó (lo buscado es raro). Se leen de corrido todas las líneas de la
        // empresa y recién las que coinciden se cruzan con su asiento para ordenar. Recorrer los
        // asientos por fecha y buscar sus líneas una por una era mucho más lento en este caso.
        return $this->ejecutarLectura(
            "WITH coincidencias AS MATERIALIZED (
                 SELECT d.id, d.id_asiento
                 FROM asientos_contables_detalle d
                 WHERE d.id_empresa = :id_empresa AND d.eliminado = false
                   AND $condDet
             ),
             top AS MATERIALIZED (
                 SELECT c.id AS id_detalle, a.id AS id_asiento, a.numero_comprobante, a.fecha_asiento, a.concepto, a.estado
                 FROM coincidencias c
                 JOIN asientos_contables_cabecera a ON a.id = c.id_asiento
                 WHERE $whereBase
                 ORDER BY a.fecha_asiento DESC, a.id DESC, c.id
                 LIMIT $limit
             )
             " . $this->sqlFilasDetalles(),
            $params
        )->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Parte final de buscarEnDetalles(): arma cada fila (cuenta, centro de costo, proyecto,
     * tercero) solo para las líneas elegidas en el CTE `top`.
     */
    private function sqlFilasDetalles(): string
    {
        return "SELECT t.id_asiento, t.numero_comprobante, t.fecha_asiento, t.concepto, t.estado,
                       d.id AS id_detalle, pc.codigo AS cuenta_codigo, pc.nombre AS cuenta_nombre,
                       d.debe, d.haber, d.referencia_detalle, d.documento_referencia,
                       cc.nombre AS centro_costo, pr.nombre AS proyecto,
                       COALESCE(cl.nombre, pv.razon_social, em.nombres_apellidos) AS tercero
                FROM top t
                JOIN asientos_contables_detalle d ON d.id = t.id_detalle
                LEFT JOIN plan_cuentas  pc ON pc.id = d.id_cuenta_contable
                LEFT JOIN centro_costos cc ON cc.id = d.id_centro_costo
                LEFT JOIN proyectos     pr ON pr.id = d.id_proyecto
                LEFT JOIN clientes      cl ON d.tipo_entidad = 'cliente'   AND cl.id = d.id_entidad
                LEFT JOIN proveedores   pv ON d.tipo_entidad = 'proveedor' AND pv.id = d.id_entidad
                LEFT JOIN empleados     em ON d.tipo_entidad = 'empleado'  AND em.id = d.id_entidad
                ORDER BY t.fecha_asiento DESC, t.id_asiento DESC, t.id_detalle";
    }

    public function getDetalleAsiento(int $idAsiento, int $idEmpresa): array
    {
        $sql = "SELECT a.* 
                FROM asientos_contables_cabecera a 
                WHERE a.id = :id AND a.id_empresa = :id_empresa AND a.eliminado = false
                AND a.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $idAsiento, ':id_empresa' => $idEmpresa]);
        $cabecera = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$cabecera) {
            return [];
        }

        // Obtener detalles con la cuenta contable, centro de costo y proyecto
        $sqlDet = "SELECT d.*, c.codigo as codigo_cuenta, c.nombre as nombre_cuenta,
                          cc.nombre as nombre_centro_costo, p.nombre as nombre_proyecto
                   FROM asientos_contables_detalle d
                   LEFT JOIN plan_cuentas c ON d.id_cuenta_contable = c.id
                   LEFT JOIN centro_costos cc ON d.id_centro_costo = cc.id
                   LEFT JOIN proyectos p ON d.id_proyecto = p.id
                   WHERE d.id_asiento = :id_asiento AND d.eliminado = false
                   ORDER BY CASE WHEN d.debe > 0 THEN 1 ELSE 2 END ASC, d.id ASC";
        $stmtDet = $pdo->prepare($sqlDet);
        $stmtDet->execute([':id_asiento' => $idAsiento]);
        $cabecera['detalles'] = $stmtDet->fetchAll(\PDO::FETCH_ASSOC);

        return $cabecera;
    }

    /**
     * Candado transaccional del asiento de UN documento. Regla §8: todo
     * "leer → decidir → escribir" sobre un valor compartido va bloqueado, y aquí el valor
     * compartido es «¿este documento ya tiene asiento?» — sin candado, dos procesos
     * simultáneos (dos corridas del sincronizador, o el sincronizador y un guardado) leen
     * ambos "no tiene" e insertan dos asientos para el mismo documento.
     *
     * Se libera solo con el COMMIT/ROLLBACK de la transacción en curso, así que **debe
     * llamarse con una transacción abierta**: fuera de transacción, PostgreSQL la cierra
     * en el mismo statement y el candado no protege nada.
     *
     * La clave incluye el módulo, así que no bloquea documentos que no se relacionan
     * entre sí (una compra no espera por una factura de venta).
     */
    public function lockAsientoOrigen(int $idEmpresa, string $moduloOrigen, int $idReferenciaOrigen): void
    {
        $sql = "SELECT pg_advisory_xact_lock(hashtext('asiento_origen:' || :e || ':' || :m || ':' || :r))";
        $stmt = \App\core\Database::getConnection()->prepare($sql);
        $stmt->execute([':e' => $idEmpresa, ':m' => $moduloOrigen, ':r' => $idReferenciaOrigen]);
    }

    /**
     * Candado del contador de `numero_comprobante`. `generarNumeroComprobante()` es un
     * MAX+1 (leer → calcular → escribir), así que sin candado dos asientos creados a la vez
     * en la misma empresa y tipo salen con el MISMO número. Va por (empresa, tipo) para no
     * serializar tipos distintos entre sí.
     */
    public function lockNumeroComprobante(int $idEmpresa, string $tipoComprobante): void
    {
        $sql = "SELECT pg_advisory_xact_lock(hashtext('asiento_numero:' || :e || ':' || :t))";
        $stmt = \App\core\Database::getConnection()->prepare($sql);
        $stmt->execute([':e' => $idEmpresa, ':t' => strtolower(trim($tipoComprobante))]);
    }

    /**
     * Asiento MIGRADO (modulo_origen = 'migracion', vivo) al que ya apunta el documento por su
     * columna de enlace (`documento.id_asiento_contable`, o `id_asiento_reingreso` en
     * facturaciones de consignación). Es la señal de que la contabilidad de ese documento vino
     * del diario histórico del sistema anterior: si existe, el documento NO debe recibir un
     * asiento automático (lo duplicaría), tenga o no fila en `migracion_mysql_map`.
     *
     * Se mira el ENLACE del documento y no `asientos.id_referencia_origen`, porque todos los
     * asientos migrados comparten modulo_origen='migracion' y ese id colisiona entre módulos
     * (la factura 5 y la nota de crédito 5 apuntarían al mismo asiento).
     *
     * $tabla y $colAsiento salen del mapa fijo DocumentoOrigenAsiento (literales del código,
     * nunca entrada de usuario); igualmente se validan como identificadores antes de interpolar.
     *
     * @return int|null id del asiento migrado vivo, o null si el documento no apunta a uno.
     */
    public function getAsientoMigradoDeDocumento(string $tabla, string $colAsiento, int $idDocumento, int $idEmpresa): ?int
    {
        return $this->asientoEnlazadoDeDocumento($tabla, $colAsiento, $idDocumento, $idEmpresa, true);
    }

    /**
     * Asiento VIVO (no eliminado ni anulado) al que apunta el documento por su columna de enlace,
     * sea cual sea su modulo_origen. Lo usa la pestaña «Asiento contable» para mostrar y dejar
     * corregir el asiento de un documento migrado o vinculado cuando su modulo_origen /
     * id_referencia_origen no coinciden con el documento (getAsientoPorOrigen no lo encuentra).
     * Para decidir si se genera un asiento automático se sigue usando getAsientoMigradoDeDocumento().
     */
    public function getAsientoEnlazadoDeDocumento(string $tabla, string $colAsiento, int $idDocumento, int $idEmpresa): ?int
    {
        return $this->asientoEnlazadoDeDocumento($tabla, $colAsiento, $idDocumento, $idEmpresa, false);
    }

    private function asientoEnlazadoDeDocumento(string $tabla, string $colAsiento, int $idDocumento, int $idEmpresa, bool $soloMigrado): ?int
    {
        if (!preg_match('/^[a-z_]+$/', $tabla) || !preg_match('/^[a-z_]+$/', $colAsiento) || $idDocumento <= 0) {
            return null;
        }
        $pdo = \App\core\Database::getConnection();

        // Se comprueba que la columna exista ANTES de consultarla: este método corre dentro de
        // la transacción de guardarAsiento(), y en PostgreSQL un error de "columna inexistente"
        // (base con la migración de esquema pendiente) abortaría toda la transacción aunque se
        // capture la excepción. Se cachea por proceso: el catálogo no cambia durante la petición.
        static $columnaExiste = [];
        $clave = $tabla . '.' . $colAsiento;
        if (!array_key_exists($clave, $columnaExiste)) {
            $stc = $pdo->prepare(
                "SELECT 1 FROM information_schema.columns
                  WHERE table_schema = current_schema() AND table_name = :t AND column_name = :c LIMIT 1"
            );
            $stc->execute([':t' => $tabla, ':c' => $colAsiento]);
            $columnaExiste[$clave] = $stc->fetchColumn() !== false;
        }
        if (!$columnaExiste[$clave]) {
            return null;
        }

        $sql = "SELECT a.id
                  FROM {$tabla} t
                  JOIN asientos_contables_cabecera a ON a.id = t.{$colAsiento}
                 WHERE t.id = :id_doc
                   AND t.id_empresa = :id_empresa
                   AND a.id_empresa = :id_empresa
                   " . ($soloMigrado ? "AND a.modulo_origen = 'migracion'" : '') . "
                   AND a.eliminado = false
                   AND a.estado <> 'anulado'
                 LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id_doc' => $idDocumento, ':id_empresa' => $idEmpresa]);
        $id = $stmt->fetchColumn();
        return $id ? (int) $id : null;
    }

    public function getAsientoPorOrigen(string $moduloOrigen, int $idReferenciaOrigen, int $idEmpresa): ?array
    {
        $sql = "SELECT id FROM asientos_contables_cabecera
                WHERE modulo_origen = :modulo AND id_referencia_origen = :id_ref
                AND id_empresa = :id_empresa AND eliminado = false AND estado != 'anulado'
                AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                ORDER BY id DESC LIMIT 1";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':modulo' => $moduloOrigen,
            ':id_ref' => $idReferenciaOrigen,
            ':id_empresa' => $idEmpresa
        ]);
        
        $id = $stmt->fetchColumn();
        if ($id) {
            return $this->getDetalleAsiento((int)$id, $idEmpresa);
        }
        return null;
    }

    /**
     * Todos los ids de cabeceras ACTIVAS para un origen — a diferencia de getAsientoPorOrigen
     * (que asume una sola y trae la más reciente), un mismo origen puede tener varios asientos
     * a la vez (p. ej. nómina contabilizada por empleado, uno por cada uno).
     */
    public function getIdsAsientosPorOrigen(string $moduloOrigen, int $idReferenciaOrigen, int $idEmpresa): array
    {
        $sql = "SELECT id FROM asientos_contables_cabecera
                WHERE modulo_origen = :modulo AND id_referencia_origen = :id_ref
                  AND id_empresa = :id_empresa AND eliminado = false AND estado != 'anulado'
                  AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                ORDER BY id";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':modulo' => $moduloOrigen,
            ':id_ref' => $idReferenciaOrigen,
            ':id_empresa' => $idEmpresa
        ]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Asientos de nómina MIGRADOS del sistema anterior (diario 'ROL_PAGOS' → modulo_origen =
     * 'migracion', tipo_comprobante = 'nomina') vivos en un mes. El migrador no los enlaza con
     * ningún rol (no hay columna de enlace que sirva: el diario viejo no trae el id del rol), así
     * que la única forma de saber que la nómina de ese mes ya está contabilizada es por período.
     * Lo usa RolAsientoService para no generar encima un segundo juego de asientos del mismo rol.
     *
     * @return array<int, array{id:int, numero_comprobante:string, fecha_asiento:string, total_debe:float}>
     */
    public function getAsientosMigradosNominaPeriodo(int $idEmpresa, int $anio, int $mes): array
    {
        $sql = "SELECT id, numero_comprobante, fecha_asiento, total_debe
                  FROM asientos_contables_cabecera
                 WHERE id_empresa = :id_empresa AND eliminado = false AND estado <> 'anulado'
                   AND modulo_origen = 'migracion' AND tipo_comprobante = 'nomina'
                   AND fecha_asiento >= make_date(:anio, :mes, 1)
                   AND fecha_asiento <  make_date(:anio2, :mes2, 1) + INTERVAL '1 month'
                   AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa2)
                 ORDER BY id";
        $stmt = \App\core\Database::getConnection()->prepare($sql);
        $stmt->execute([
            ':id_empresa' => $idEmpresa, ':id_empresa2' => $idEmpresa,
            ':anio' => $anio, ':mes' => $mes, ':anio2' => $anio, ':mes2' => $mes,
        ]);
        return array_map(static fn (array $r): array => [
            'id'                 => (int) $r['id'],
            'numero_comprobante' => (string) $r['numero_comprobante'],
            'fecha_asiento'      => (string) $r['fecha_asiento'],
            'total_debe'         => (float) $r['total_debe'],
        ], $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * id_entidad distintos (de un tipo_entidad dado) que cubren las líneas de un asiento ya
     * guardado — para emparejar, en una regeneración, cada asiento existente con "su" entidad
     * (p. ej. qué empleado le corresponde a cada asiento de nómina por empleado).
     */
    public function getEntidadesDeAsiento(int $idAsiento, string $tipoEntidad): array
    {
        $sql = "SELECT DISTINCT id_entidad FROM asientos_contables_detalle
                WHERE id_asiento = :id AND tipo_entidad = :tipo
                  AND eliminado = false AND id_entidad IS NOT NULL";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $idAsiento, ':tipo' => $tipoEntidad]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * updated_at más reciente entre varias cabeceras. Sirve para resincronizar el updated_at
     * del documento de origen (p. ej. rol_cabecera) justo después de vincular su asiento — ver
     * RolAsientoService::contabilizar(), que lo necesita para no quedar "más nuevo" que su
     * propio asiento recién generado (eso lo marcaría como pendiente otra vez en
     * SincronizadorAsientosService, en un ciclo infinito).
     */
    public function getMaxUpdatedAt(array $ids): ?string
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (empty($ids)) {
            return null;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare("SELECT MAX(updated_at) FROM asientos_contables_cabecera WHERE id IN ($in)");
        $stmt->execute($ids);
        $v = $stmt->fetchColumn();
        return $v ?: null;
    }

    public function generarNumeroComprobante(int $idEmpresa, string $tipoComprobante): string
    {
        $tipoComprobante = strtolower(trim($tipoComprobante));
        $prefijos = [
            'diario'               => 'DI',
            'apertura'             => 'AP',
            'cierre'               => 'CI',
            'adquisiciones'        => 'AD', // valor histórico sin uso: los Services reales graban tipo_comprobante='compras'
            'compras'              => 'CO',
            'egresos'              => 'EG',
            'ingresos'             => 'IN',
            'ventas'               => 'VE',
            'retenciones_ventas'   => 'RV', // sin uso hoy: retenciones de venta graban tipo_comprobante='ventas'
            'retenciones_compras'  => 'RC', // sin uso hoy: retenciones de compra graban tipo_comprobante='compras'
            'nomina'               => 'NO',
            'consignacion'         => 'CV',
            'retorno_consignacion' => 'RT',
            'cambio_producto'      => 'CP',
            'declaracion_retenciones' => 'DR',
            'declaracion_iva'      => 'DV',
            'importaciones'        => 'IM',
            'traspasos'            => 'TR',
            'cheques'              => 'CH', // cobro de cheques posfechados (ChequePosfechadoService)
            'ajuste_inventario'    => 'AI', // ajustes del módulo Inventario (AjusteInventarioAsientoService)
            'produccion'           => 'PR', // consumos y cierres de órdenes de producción (ProduccionAsientoService)
        ];
        // Sin esto, cualquier tipo_comprobante no listado cae en 'DI' y comparte numeración
        // con el diario real: dos documentos de tipos distintos pueden terminar con el MISMO
        // numero_comprobante (ej. una Compra y un asiento de diario, ambos "DI-000003").
        $prefijo = $prefijos[$tipoComprobante] ?? 'DI';

        // Filtra por el PREFIJO resuelto (no por tipo_comprobante crudo) y exige el formato
        // exacto "PREFIJO-NNNNNN". Antes tomaba "ORDER BY id DESC LIMIT 1" sin exigir formato:
        // si el último id de ese tipo_comprobante resultaba ser un código heredado de la
        // migración desde MySQL (ej. 'NCV2672', sin guion en esa posición), el parseo fallaba
        // silenciosamente y el contador volvía a 1, repitiendo números ya usados (ej. 'VE-000001'
        // otra vez para una factura nueva, chocando con una factura real de meses atrás).
        $sql = "SELECT numero_comprobante FROM asientos_contables_cabecera
                WHERE id_empresa = :id_empresa
                  AND numero_comprobante ~ :patron
                ORDER BY (SPLIT_PART(numero_comprobante, '-', 2))::int DESC
                LIMIT 1";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_empresa' => $idEmpresa,
            ':patron'     => '^' . $prefijo . '-[0-9]+$',
        ]);
        $ultimo = $stmt->fetchColumn();

        $siguiente = 1;
        if ($ultimo) {
            $partes = explode('-', $ultimo);
            $siguiente = (int)end($partes) + 1;
        }

        return $prefijo . '-' . str_pad((string)$siguiente, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Asientos vivos (contabilizados o en borrador) del rango que la carga de balances podría
     * duplicar: los de tipo apertura y los manuales que solo tienen cuentas de balance (clases
     * 1 a 3) con cuatro líneas o más, el mismo criterio de los avisos de Estados Financieros.
     */
    public function getPreviosCargaBalances(int $idEmpresa, string $desde, string $hasta): array
    {
        $st = \App\core\Database::getConnection()->prepare("
            SELECT ac.id, ac.numero_comprobante, ac.fecha_asiento,
                   (COALESCE(ac.tipo_comprobante, '') = 'apertura') AS es_apertura
            FROM asientos_contables_cabecera ac
            JOIN asientos_contables_detalle ad ON ad.id_asiento = ac.id AND ad.eliminado = false
            JOIN plan_cuentas pc ON pc.id = ad.id_cuenta_contable
            WHERE ac.id_empresa = :id_empresa
              AND ac.eliminado = false
              AND ac.estado IN ('contabilizado', 'borrador')
              AND ac.fecha_asiento BETWEEN :desde AND :hasta
              AND ac.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
              AND (COALESCE(ac.tipo_comprobante, '') = 'apertura' OR COALESCE(ac.modulo_origen, 'manual') = 'manual')
            GROUP BY ac.id, ac.numero_comprobante, ac.fecha_asiento, ac.tipo_comprobante
            HAVING COALESCE(ac.tipo_comprobante, '') = 'apertura'
                OR (COUNT(*) >= 4 AND BOOL_AND(LEFT(pc.codigo, 1) IN ('1', '2', '3')))
            ORDER BY ac.fecha_asiento, ac.id");
        $st->execute([':id_empresa' => $idEmpresa, ':desde' => $desde . ' 00:00:00', ':hasta' => $hasta . ' 23:59:59']);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Códigos de las cuentas indicadas que no son de activo, pasivo ni patrimonio (clases 1 a 3). */
    public function getCodigosFueraDeBalance(array $idsCuenta, int $idEmpresa): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsCuenta))));
        if (!$ids) {
            return [];
        }
        $st = \App\core\Database::getConnection()->prepare(
            'SELECT codigo FROM plan_cuentas WHERE id_empresa = ? AND eliminado = false
                AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ")
                AND LEFT(codigo, 1) NOT IN ('1', '2', '3') ORDER BY codigo"
        );
        $st->execute([$idEmpresa, ...$ids]);
        return $st->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** Asientos de apertura vivos de un año en el ambiente de la empresa, menos el indicado. */
    public function getAperturasDelAnio(int $idEmpresa, int $anio, int $exceptoId = 0): array
    {
        $st = \App\core\Database::getConnection()->prepare("
            SELECT id, numero_comprobante, fecha_asiento, modulo_origen
            FROM asientos_contables_cabecera
            WHERE id_empresa = :id_empresa AND eliminado = false
              AND estado IN ('contabilizado', 'borrador')
              AND LOWER(COALESCE(tipo_comprobante, '')) = 'apertura'
              AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
              AND fecha_asiento >= :desde AND fecha_asiento < :hasta
              AND id <> :excepto
            ORDER BY fecha_asiento, id");
        $st->execute([':id_empresa' => $idEmpresa, ':desde' => $anio . '-01-01', ':hasta' => ($anio + 1) . '-01-01', ':excepto' => $exceptoId]);
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Asientos vivos del rango, sin contar los de apertura. */
    public function contarAsientosRango(int $idEmpresa, string $desde, string $hasta): int
    {
        $st = \App\core\Database::getConnection()->prepare("
            SELECT COUNT(*) FROM asientos_contables_cabecera
            WHERE id_empresa = :id_empresa AND eliminado = false
              AND estado IN ('contabilizado', 'borrador')
              AND COALESCE(tipo_comprobante, '') <> 'apertura'
              AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
              AND fecha_asiento BETWEEN :desde AND :hasta");
        $st->execute([':id_empresa' => $idEmpresa, ':desde' => $desde . ' 00:00:00', ':hasta' => $hasta . ' 23:59:59']);
        return (int) $st->fetchColumn();
    }

    public function insertCabecera(array $data): int
    {
        $sql = "INSERT INTO asientos_contables_cabecera (
            id_empresa, fecha_asiento, tipo_comprobante, numero_comprobante, 
            concepto, estado, modulo_origen, id_referencia_origen, total_debe, total_haber, observaciones, created_by, tipo_ambiente
        ) VALUES (
            :id_empresa, :fecha_asiento, :tipo_comprobante, :numero_comprobante, 
            :concepto, :estado, :modulo_origen, :id_referencia_origen, :total_debe, :total_haber, :observaciones, :created_by,
            (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
        ) RETURNING id";
        
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_empresa' => $data['id_empresa'],
            ':fecha_asiento' => $data['fecha_asiento'],
            ':tipo_comprobante' => $data['tipo_comprobante'],
            ':numero_comprobante' => $data['numero_comprobante'],
            ':concepto' => $data['concepto'],
            ':estado' => $data['estado'],
            ':modulo_origen' => $data['modulo_origen'],
            ':id_referencia_origen' => $data['id_referencia_origen'],
            ':total_debe' => $data['total_debe'],
            ':total_haber' => $data['total_haber'],
            ':observaciones' => $data['observaciones'],
            ':created_by' => $data['created_by'] ?? null
        ]);
        return (int)$stmt->fetchColumn();
    }

    public function updateCabecera(int $id, array $data): void
    {
        $sql = "UPDATE asientos_contables_cabecera SET 
            fecha_asiento = :fecha_asiento, tipo_comprobante = :tipo_comprobante,
            concepto = :concepto, estado = :estado, modulo_origen = :modulo_origen,
            id_referencia_origen = :id_referencia_origen, total_debe = :total_debe,
            total_haber = :total_haber, observaciones = :observaciones,
            updated_by = :updated_by, updated_at = :updated_at,
            tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = (SELECT id_empresa FROM asientos_contables_cabecera WHERE id = :id))
            WHERE id = :id";
            
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id' => $id,
            ':fecha_asiento' => $data['fecha_asiento'],
            ':tipo_comprobante' => $data['tipo_comprobante'],
            ':concepto' => $data['concepto'],
            ':estado' => $data['estado'],
            ':modulo_origen' => $data['modulo_origen'],
            ':id_referencia_origen' => $data['id_referencia_origen'],
            ':total_debe' => $data['total_debe'],
            ':total_haber' => $data['total_haber'],
            ':observaciones' => $data['observaciones'],
            ':updated_by' => $data['updated_by'] ?? null,
            ':updated_at' => $data['updated_at'] ?? date('Y-m-d H:i:s')
        ]);
    }

    public function deleteDetalles(int $idAsiento): void
    {
        $sql = "DELETE FROM asientos_contables_detalle WHERE id_asiento = :id";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $idAsiento]);
    }

    /**
     * De las cuentas indicadas, devuelve las que NO se pueden usar en un asiento de la
     * empresa: eliminadas del plan de cuentas, de otra empresa o inexistentes. Cada fila:
     * id, codigo, nombre, motivo ('eliminada' | 'otra_empresa' | 'no_existe').
     *
     * El balance solo suma cuentas activas de la empresa: una línea en cualquiera de estas
     * queda fuera de los Estados Financieros y el balance deja de cuadrar sin aviso.
     *
     * @param int[] $idsCuenta
     */
    public function getCuentasNoUtilizables(array $idsCuenta, int $idEmpresa): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsCuenta), fn($id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $params = [':id_empresa' => $idEmpresa];
        $ph = [];
        foreach ($ids as $i => $id) {
            $ph[] = ":c{$i}";
            $params[":c{$i}"] = $id;
        }
        $in = implode(',', $ph);

        $sql = "SELECT pc.id, pc.codigo, pc.nombre,
                       CASE WHEN pc.id_empresa <> :id_empresa THEN 'otra_empresa' ELSE 'eliminada' END AS motivo
                FROM plan_cuentas pc
                WHERE pc.id IN ({$in})
                  AND (pc.eliminado = true OR pc.id_empresa <> :id_empresa)";
        $pdo  = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $malas = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        // Ids que ni siquiera existen en plan_cuentas
        $stE = $pdo->prepare("SELECT pc.id FROM plan_cuentas pc WHERE pc.id IN ({$in})");
        $stE->execute(array_diff_key($params, [':id_empresa' => true]));
        $existentes = array_map('intval', $stE->fetchAll(\PDO::FETCH_COLUMN));
        foreach (array_diff($ids, $existentes) as $id) {
            $malas[] = ['id' => $id, 'codigo' => '', 'nombre' => '', 'motivo' => 'no_existe'];
        }

        return $malas;
    }

    public function insertDetalle(array $data): void
    {
        $sql = "INSERT INTO asientos_contables_detalle (
            id_empresa, id_asiento, id_cuenta_contable, id_centro_costo, id_proyecto,
            debe, haber, referencia_detalle, documento_referencia, id_entidad, tipo_entidad, created_by
        ) VALUES (
            :id_empresa, :id_asiento, :id_cuenta_contable, :id_centro_costo, :id_proyecto,
            :debe, :haber, :referencia_detalle, :documento_referencia, :id_entidad, :tipo_entidad, :created_by
        )";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id_empresa' => $data['id_empresa'],
            ':id_asiento' => $data['id_asiento'],
            ':id_cuenta_contable' => $data['id_cuenta_contable'],
            ':id_centro_costo' => $data['id_centro_costo'],
            ':id_proyecto' => $data['id_proyecto'],
            ':debe' => $data['debe'],
            ':haber' => $data['haber'],
            ':referencia_detalle' => $data['referencia_detalle'],
            ':documento_referencia' => $data['documento_referencia'],
            ':id_entidad' => $data['id_entidad'],
            ':tipo_entidad' => $data['tipo_entidad'],
            ':created_by' => $data['created_by'] ?? null
        ]);
    }

    /**
     * Consulta "tolerante": si falla (tabla o columna que aún no existe en esta instalación), se
     * devuelve $alFallar($e) y el llamador sigue de largo, como siempre hicieron estos métodos.
     *
     * Lo que agrega es el SAVEPOINT. Estos métodos corren casi siempre DENTRO de la transacción de
     * guardarAsiento(): en PostgreSQL un error aborta la transacción entera, así que el catch de
     * antes devolvía el valor de respaldo pero la siguiente sentencia reventaba con 25P02
     * («transacción abortada»), que no dice nada del error real. Pasó el 23-09-2026 al regenerar el
     * asiento de 3 facturas en una base sin la columna editado_manual. Con el savepoint solo se
     * revierte esta consulta y la transacción sigue sana. Mismo arreglo que MigracionMysqlService
     * (resolverOCrear*).
     *
     * @template T
     * @param callable(\PDO): T $consulta
     * @param callable(\Throwable): T $alFallar
     * @return T
     */
    private function consultaTolerante(callable $consulta, callable $alFallar): mixed
    {
        $pdo = \App\core\Database::getConnection();
        $conSavepoint = $pdo->inTransaction();
        if ($conSavepoint) {
            $pdo->exec('SAVEPOINT sp_asiento_tolerante');
        }
        try {
            $resultado = $consulta($pdo);
            if ($conSavepoint) {
                $pdo->exec('RELEASE SAVEPOINT sp_asiento_tolerante');
            }
            return $resultado;
        } catch (\Throwable $e) {
            if ($conSavepoint) {
                $pdo->exec('ROLLBACK TO SAVEPOINT sp_asiento_tolerante');
                $pdo->exec('RELEASE SAVEPOINT sp_asiento_tolerante');
            }
            return $alFallar($e);
        }
    }

    /**
     * Tercero y número del documento que originó un asiento (factura, compra, egreso…), para
     * completar las líneas que no los traen. El mapa de módulos vive en
     * App\Helpers\DocumentoOrigenAsiento; devuelve null si el módulo no tiene documento con
     * tercero identificable (nómina, traspasos, activos fijos, declaraciones, asiento manual)
     * o si su tabla todavía no existe en esta instalación.
     *
     * @return array{tipo_entidad: ?string, id_entidad: ?int, numero_documento: ?string}|null
     */
    public function getDatosDocumentoOrigen(?string $moduloOrigen, int $idReferenciaOrigen, int $idEmpresa): ?array
    {
        $doc = \App\Helpers\DocumentoOrigenAsiento::paraModulo($moduloOrigen);
        if ($doc === null || $idReferenciaOrigen <= 0) {
            return null;
        }

        $row = $this->consultaTolerante(
            function (\PDO $pdo) use ($doc, $idReferenciaOrigen, $idEmpresa) {
                // Las expresiones del mapa son constantes del código; los valores van preparados.
                $stmt = $pdo->prepare(
                    "SELECT ({$doc['tipo']})::varchar AS tipo_entidad,
                            ({$doc['entidad']})::bigint AS id_entidad,
                            ({$doc['numero']})::varchar AS numero_documento
                     FROM {$doc['tabla']} t
                     WHERE t.id = :id AND t.id_empresa = :id_empresa
                     LIMIT 1"
                );
                $stmt->execute([':id' => $idReferenciaOrigen, ':id_empresa' => $idEmpresa]);
                return $stmt->fetch(\PDO::FETCH_ASSOC);
            },
            function (\Throwable $e) use ($moduloOrigen) {
                // Tabla o columna inexistente en esta instalación: el asiento se guarda igual.
                error_log('Asientos: no se pudo leer el documento origen (' . $moduloOrigen . '). ' . $e->getMessage());
                return null;
            }
        );

        if (!$row) {
            return null;
        }

        return [
            'tipo_entidad' => $row['tipo_entidad'] !== null && $row['tipo_entidad'] !== '' ? (string) $row['tipo_entidad'] : null,
            'id_entidad' => !empty($row['id_entidad']) ? (int) $row['id_entidad'] : null,
            'numero_documento' => !empty($row['numero_documento']) ? (string) $row['numero_documento'] : null,
        ];
    }

    /**
     * Importe del documento que originó el asiento (total de la factura, de la compra, del
     * ingreso…), con el que debe cuadrar el asiento. El mapa vive en
     * App\Helpers\CuadreDocumentoAsiento; devuelve null si ese origen no se compara con su
     * documento, si el documento ya no existe o si su tabla no está en esta instalación.
     */
    public function getTotalDocumentoOrigen(?string $moduloOrigen, int $idReferenciaOrigen, int $idEmpresa): ?float
    {
        $cfg = \App\Helpers\CuadreDocumentoAsiento::paraModulo($moduloOrigen);
        if ($cfg === null || $idReferenciaOrigen <= 0) {
            return null;
        }

        $total = $this->consultaTolerante(
            function (\PDO $pdo) use ($cfg, $idReferenciaOrigen, $idEmpresa) {
                // La expresión del total es una constante del código; los valores van preparados.
                $stmt = $pdo->prepare(
                    "SELECT ({$cfg['total']})::numeric AS total_documento
                     FROM {$cfg['tabla']} t
                     WHERE t.id = :id AND t.id_empresa = :id_empresa AND t.eliminado = false
                     LIMIT 1"
                );
                $stmt->execute([':id' => $idReferenciaOrigen, ':id_empresa' => $idEmpresa]);
                return $stmt->fetchColumn();
            },
            function (\Throwable $e) use ($moduloOrigen) {
                // Tabla o columna inexistente en esta instalación: no se comprueba el cuadre.
                error_log('Asientos: no se pudo leer el total del documento origen (' . $moduloOrigen . '). ' . $e->getMessage());
                return null;
            }
        );

        return $total === false || $total === null ? null : round((float) $total, 2);
    }

    /**
     * ¿El documento origen es una nota de crédito de compra, cuyo asiento invierte Debe/Haber?
     * Solo aplica a los orígenes con `reversa` en App\Helpers\CuadreDocumentoAsiento (hoy,
     * `compra`); los tipos salen de AsientoBuilderService::TIPOS_COMPRA_REVERSA, la misma lista
     * con la que se arma el asiento.
     */
    public function esDocumentoOrigenReversa(?string $moduloOrigen, int $idReferenciaOrigen, int $idEmpresa): bool
    {
        $cfg = \App\Helpers\CuadreDocumentoAsiento::paraModulo($moduloOrigen);
        if ($cfg === null || empty($cfg['reversa']['campo']) || $idReferenciaOrigen <= 0) {
            return false;
        }

        $tipos = \App\Services\modulos\AsientoBuilderService::TIPOS_COMPRA_REVERSA;
        $placeholders = [];
        $params = [':id' => $idReferenciaOrigen, ':id_empresa' => $idEmpresa];
        foreach ($tipos as $i => $tipo) {
            $placeholders[] = ':tipo' . $i;
            $params[':tipo' . $i] = $tipo;
        }

        return (bool) $this->consultaTolerante(
            function (\PDO $pdo) use ($cfg, $placeholders, $params) {
                // Tabla y columna son constantes del código; los valores van preparados.
                $stmt = $pdo->prepare(
                    "SELECT 1
                       FROM {$cfg['tabla']} t
                      WHERE t.id = :id AND t.id_empresa = :id_empresa AND t.eliminado = false
                        AND TRIM(COALESCE(t.{$cfg['reversa']['campo']}::text, '')) IN (" . implode(', ', $placeholders) . ")
                      LIMIT 1"
                );
                $stmt->execute($params);
                return $stmt->fetchColumn() !== false;
            },
            function (\Throwable $e) use ($moduloOrigen) {
                error_log('Asientos: no se pudo leer el tipo de comprobante del documento origen (' . $moduloOrigen . '). ' . $e->getMessage());
                return false;
            }
        );
    }

    /**
     * Cuentas contables con las que la empresa resuelve uno o varios slots de cartera
     * (PORCOBRARFACTURAVENTA, PORPAGARFACTURACOMPRA, FACTREEMB_CXC_CLIENTE…), según su
     * configuración contable. Mismo criterio que AsientoBuilderService::cuentasDelSlot(): sirve
     * para reconocer, dentro de un asiento editado a mano, cuáles de sus líneas son la cartera
     * del documento. Se aceptan varios códigos porque algunos documentos resuelven su cuenta con
     * fallback (la factura de reembolso usa la suya y, si no está configurada, la de ventas).
     *
     * @param string[] $codigosSlot
     * @return int[] ids de cuenta (vacío si la empresa no tiene ninguno de esos slots configurado)
     */
    public function getCuentasSlotCartera(int $idEmpresa, array $codigosSlot): array
    {
        $codigosSlot = array_values(array_filter($codigosSlot));
        if ($codigosSlot === []) {
            return [];
        }

        $placeholders = [];
        $params = [':id_empresa' => $idEmpresa];
        foreach ($codigosSlot as $i => $codigo) {
            $placeholders[] = ':codigo' . $i;
            $params[':codigo' . $i] = $codigo;
        }

        return $this->consultaTolerante(
            function (\PDO $pdo) use ($placeholders, $params) {
                $stmt = $pdo->prepare(
                    "SELECT DISTINCT ap.id_cuenta
                       FROM asientos_programados ap
                       JOIN asientos_tipo at ON at.id = ap.id_asiento_tipo
                      WHERE ap.id_empresa = :id_empresa
                        AND at.codigo IN (" . implode(', ', $placeholders) . ")
                        AND ap.eliminado = false
                        AND ap.id_cuenta IS NOT NULL"
                );
                $stmt->execute($params);
                return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
            },
            function (\Throwable $e) use ($codigosSlot) {
                // Sin catálogo de configuración contable no se puede identificar la cartera:
                // el llamador cae al criterio del total Debe.
                error_log('Asientos: no se pudieron leer las cuentas de los slots '
                    . implode(', ', $codigosSlot) . '. ' . $e->getMessage());
                return [];
            }
        );
    }

    /**
     * Número del documento origen para los módulos que no están en DocumentoOrigenAsiento pero sí
     * definen su propia expresión en CuadreDocumentoAsiento (hoy, la factura de reembolso).
     * Solo se usa para nombrar el documento en los mensajes de cuadre.
     */
    public function getNumeroDocumentoCuadre(?string $moduloOrigen, int $idReferenciaOrigen, int $idEmpresa): ?string
    {
        $cfg = \App\Helpers\CuadreDocumentoAsiento::paraModulo($moduloOrigen);
        if ($cfg === null || empty($cfg['numero']) || $idReferenciaOrigen <= 0) {
            return null;
        }

        $numero = $this->consultaTolerante(
            function (\PDO $pdo) use ($cfg, $idReferenciaOrigen, $idEmpresa) {
                // La expresión del número es una constante del código; los valores van preparados.
                $stmt = $pdo->prepare(
                    "SELECT ({$cfg['numero']})::varchar AS numero
                       FROM {$cfg['tabla']} t
                      WHERE t.id = :id AND t.id_empresa = :id_empresa
                      LIMIT 1"
                );
                $stmt->execute([':id' => $idReferenciaOrigen, ':id_empresa' => $idEmpresa]);
                return $stmt->fetchColumn();
            },
            function (\Throwable $e) use ($moduloOrigen) {
                error_log('Asientos: no se pudo leer el número del documento origen (' . $moduloOrigen . '). ' . $e->getMessage());
                return null;
            }
        );

        return $numero === false || $numero === null || $numero === '' ? null : (string) $numero;
    }

    /**
     * Marca (o desmarca) el asiento como editado a mano. Mientras esté marcado, el service del
     * módulo dueño del documento NO lo regenera desde AsientoBuilderService al reguardar el
     * documento: la corrección del usuario manda. Ver database/asientos_editado_manual.sql.
     *
     * Si la base todavía no tiene la columna (migración pendiente), no rompe nada: se ignora
     * en silencio y el sistema se comporta como antes — el asiento se sigue regenerando.
     */
    public function setEditadoManual(int $idAsiento, int $idEmpresa, int $updatedBy, bool $valor): void
    {
        $sql = "UPDATE asientos_contables_cabecera
                SET editado_manual = :valor, updated_by = :updated_by, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $this->consultaTolerante(
            function (\PDO $pdo) use ($sql, $idAsiento, $idEmpresa, $updatedBy, $valor) {
                $stmt = $pdo->prepare($sql);
                $stmt->execute([
                    ':id' => $idAsiento,
                    ':id_empresa' => $idEmpresa,
                    ':updated_by' => $updatedBy,
                    ':valor' => $valor ? 'true' : 'false',
                ]);
                return null;
            },
            function (\Throwable $e) {
                error_log('[Asientos] editado_manual no disponible (falta la migración): ' . $e->getMessage());
                return null;
            }
        );
    }

    /** ¿El asiento está marcado como editado a mano? false también si falta la columna. */
    public function esEditadoManual(int $idAsiento): bool
    {
        return $this->consultaTolerante(
            function (\PDO $pdo) use ($idAsiento) {
                $stmt = $pdo->prepare("SELECT editado_manual FROM asientos_contables_cabecera WHERE id = :id");
                $stmt->execute([':id' => $idAsiento]);
                $v = $stmt->fetchColumn();
                // PostgreSQL devuelve el boolean como 't'/'f' por PDO: false llega como cadena vacía.
                return $v === true || $v === 't' || $v === '1' || $v === 1;
            },
            function (\Throwable $e) {
                error_log('[Asientos] editado_manual no disponible (falta la migración): ' . $e->getMessage());
                return false;
            }
        );
    }

    public function updateEstado(int $idAsiento, string $estado, int $updatedBy): void
    {
        $sql = "UPDATE asientos_contables_cabecera SET estado = :estado, updated_by = :updated_by, updated_at = CURRENT_TIMESTAMP WHERE id = :id";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':id' => $idAsiento,
            ':estado' => $estado,
            ':updated_by' => $updatedBy
        ]);
    }

    /**
     * Desvincula el asiento contable de una factura de venta (pone id_asiento_contable = NULL).
     */
    public function desvincularAsientoVenta(int $idVenta): void
    {
        $sql = "UPDATE ventas_cabecera SET id_asiento_contable = NULL WHERE id = :id";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $idVenta]);
    }

    public function desvincularAsientoRetencionVenta(int $idRetencion): void
    {
        $sql = "UPDATE retencion_venta_cabecera SET id_asiento_contable = NULL WHERE id = :id";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $idRetencion]);
    }

    public function desvincularAsientoRetencionCompra(int $idRetencion): void
    {
        $sql = "UPDATE retencion_compra_cabecera SET id_asiento_contable = NULL WHERE id = :id";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $idRetencion]);
    }

    public function desvincularAsientoIngreso(int $idIngreso): void
    {
        $sql = "UPDATE ingresos_cabecera SET id_asiento_contable = NULL WHERE id = :id";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $idIngreso]);
    }

    public function desvincularAsientoEgreso(int $idEgreso): void
    {
        $sql = "UPDATE egresos_cabecera SET id_asiento_contable = NULL WHERE id = :id";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $idEgreso]);
    }

    public function desvincularAsientoTraspaso(int $idTraspaso): void
    {
        $sql = "UPDATE traspasos_cabecera SET id_asiento_contable = NULL WHERE id = :id";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $idTraspaso]);
    }

    /**
     * Desvincula genéricamente la columna de asiento de un documento (tabla + columna salen del
     * mapa fijo App\Helpers\DocumentoOrigenAsiento::DOCUMENTOS, nunca de entrada de usuario —
     * seguro interpolarlas). Evita repetir un método desvincularAsientoX() por cada módulo nuevo
     * que se agregue a ese mapa (ver AsientoContableService::anular()).
     */
    public function desvincularAsientoGenerico(string $tabla, string $columna, int $id): void
    {
        $sql = "UPDATE {$tabla} SET {$columna} = NULL WHERE id = :id";
        $pdo = \App\core\Database::getConnection();
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
    }
}
