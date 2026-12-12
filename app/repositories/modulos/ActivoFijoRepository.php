<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;

class ActivoFijoRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('activos_fijos');
    }

    public function query(string $sql, array $params = []): \PDOStatement
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /** Categorías que tienen activos (opciones del filtro Categoría del listado). */
    public function getCategoriasConActivos(int $idEmpresa): array
    {
        return $this->query(
            "SELECT DISTINCT cat.id, cat.nombre
             FROM activos_fijos a
             JOIN activos_fijos_categorias cat ON cat.id = a.id_categoria
             WHERE a.id_empresa = :id_empresa AND a.eliminado = false
             ORDER BY cat.nombre",
            [':id_empresa' => $idEmpresa]
        )->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Usuarios que registraron activos (opciones del filtro Usuario que registró). */
    public function getUsuariosConActivos(int $idEmpresa): array
    {
        return $this->query(
            "SELECT DISTINCT u.id, u.nombre
             FROM activos_fijos a
             JOIN usuarios u ON u.id = a.created_by
             WHERE a.id_empresa = :id_empresa AND a.eliminado = false
             ORDER BY u.nombre",
            [':id_empresa' => $idEmpresa]
        )->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function getListado(
        int $idEmpresa,
        string $buscar = '',
        int $page = 1,
        int $perPage = 20,
        string $ordenCol = 'fecha_adquisicion',
        string $ordenDir = 'DESC',
        ?int $idUsuario = null
    ): array {
        $offset = ($page - 1) * $perPage;
        $params = [':id_empresa' => $idEmpresa];

        $where = "WHERE a.id_empresa = :id_empresa AND a.eliminado = false";

        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                // Texto libre: columnas visibles del listado (sin Estado ni Origen, que se
                // filtran desde el embudo). Fecha en el formato de pantalla y montos como texto.
                [
                    'a.nombre', 'a.codigo', 'cat.nombre', 'p.razon_social', 'a.proveedor_texto',
                    "to_char(a.fecha_adquisicion, 'DD-MM-YYYY')",
                    'a.valor_adquisicion::text', 'a.valor_en_libros::text',
                    'pa.codigo', 'pa.nombre', 'pd.codigo', 'pd.nombre', 'pg.codigo', 'pg.nombre',
                ],
                $parsed['texto_libre'],
                $params,
                'tl'
            );
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }
        // Claves del buscador (embudo de la vista). `proveedor` busca también el proveedor
        // escrito a mano (activos manuales sin proveedor del catálogo).
        \App\Helpers\FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto'    => [
                'nombre'    => 'a.nombre',
                'codigo'    => 'a.codigo',
                'categoria' => 'cat.nombre',
                'proveedor' => "COALESCE(p.razon_social, a.proveedor_texto, '')",
            ],
            'exacto'   => [
                'estado'       => 'a.estado',
                'origen'       => 'a.origen',
                'id_categoria' => 'a.id_categoria',
                'id_usuario'   => 'a.created_by',
            ],
            'fecha'    => ['fecha' => 'a.fecha_adquisicion', 'fecha_adquisicion' => 'a.fecha_adquisicion'],
            'numerico' => [
                'valor'        => 'a.valor_adquisicion',
                'monto'        => 'a.valor_adquisicion',
                'libros'       => 'a.valor_en_libros',
                'depreciacion' => 'a.depreciacion_acumulada',
            ],
        ]);

        if ($idUsuario !== null) {
            $where .= " AND a.created_by = :id_usuario_filtro";
            $params[':id_usuario_filtro'] = $idUsuario;
        }

        $sqlCount = "SELECT COUNT(*)
                     FROM activos_fijos a
                     INNER JOIN activos_fijos_categorias cat ON a.id_categoria = cat.id
                     LEFT  JOIN proveedores p ON a.id_proveedor = p.id
                     LEFT  JOIN plan_cuentas pa ON pa.id = a.id_cuenta_activo
                     LEFT  JOIN plan_cuentas pd ON pd.id = a.id_cuenta_depreciacion_acumulada
                     LEFT  JOIN plan_cuentas pg ON pg.id = a.id_cuenta_gasto_depreciacion
                     $where";
        $total = $this->query($sqlCount, $params)->fetchColumn();

        $allowedCols = ['id', 'codigo', 'nombre', 'fecha_adquisicion', 'valor_adquisicion', 'valor_en_libros', 'depreciacion_acumulada', 'estado', 'categoria_nombre'];
        if (!in_array($ordenCol, $allowedCols, true)) $ordenCol = 'fecha_adquisicion';
        $ordenDir = strtoupper($ordenDir) === 'ASC' ? 'ASC' : 'DESC';
        $ordenExpr = $ordenCol === 'categoria_nombre' ? 'cat.nombre' : "a.$ordenCol";

        $sql = "SELECT a.*,
                       cat.nombre AS categoria_nombre,
                       cat.porcentaje_depreciacion_anual AS categoria_porcentaje,
                       p.razon_social AS proveedor_nombre,
                       pa.codigo AS cuenta_activo_codigo, pa.nombre AS cuenta_activo_nombre,
                       pd.codigo AS cuenta_dep_acum_codigo, pd.nombre AS cuenta_dep_acum_nombre,
                       pg.codigo AS cuenta_gasto_codigo, pg.nombre AS cuenta_gasto_nombre
                FROM activos_fijos a
                INNER JOIN activos_fijos_categorias cat ON a.id_categoria = cat.id
                LEFT  JOIN proveedores p ON a.id_proveedor = p.id
                LEFT  JOIN plan_cuentas pa ON pa.id = a.id_cuenta_activo
                LEFT  JOIN plan_cuentas pd ON pd.id = a.id_cuenta_depreciacion_acumulada
                LEFT  JOIN plan_cuentas pg ON pg.id = a.id_cuenta_gasto_depreciacion
                $where
                ORDER BY $ordenExpr $ordenDir, a.id DESC
                " . ($perPage > 0 ? "LIMIT $perPage OFFSET $offset" : "");

        $rows = $this->query($sql, $params)->fetchAll();

        return ['rows' => $rows, 'total' => (int) $total];
    }

    /**
     * Empresa y creador del documento, para generar su asiento por sincronización (que
     * recibe solo el id, sin sesión de empresa garantizada).
     */
    public function getOrigenSincronizacion(int $id): ?array
    {
        $st = $this->db->prepare("SELECT id_empresa, created_by, origen FROM activos_fijos WHERE id = ? AND eliminado = false");
        $st->execute([$id]);
        return $st->fetch(\PDO::FETCH_ASSOC) ?: null;
    }

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT a.*,
                       cat.nombre AS categoria_nombre,
                       cat.porcentaje_depreciacion_anual AS categoria_porcentaje,
                       p.razon_social AS proveedor_nombre,
                       pa.codigo AS cuenta_activo_codigo, pa.nombre AS cuenta_activo_nombre,
                       pd.codigo AS cuenta_dep_acum_codigo, pd.nombre AS cuenta_dep_acum_nombre,
                       pg.codigo AS cuenta_gasto_codigo, pg.nombre AS cuenta_gasto_nombre,
                       pc.codigo AS cuenta_contrapartida_codigo, pc.nombre AS cuenta_contrapartida_nombre
                FROM activos_fijos a
                INNER JOIN activos_fijos_categorias cat ON a.id_categoria = cat.id
                LEFT  JOIN proveedores p ON a.id_proveedor = p.id
                LEFT  JOIN plan_cuentas pa ON pa.id = a.id_cuenta_activo
                LEFT  JOIN plan_cuentas pd ON pd.id = a.id_cuenta_depreciacion_acumulada
                LEFT  JOIN plan_cuentas pg ON pg.id = a.id_cuenta_gasto_depreciacion
                LEFT  JOIN plan_cuentas pc ON pc.id = a.id_cuenta_contrapartida_alta
                WHERE a.id = :id AND a.id_empresa = :id_empresa AND a.eliminado = false";
        $row = $this->query($sql, [':id' => $id, ':id_empresa' => $idEmpresa])->fetch();
        return $row ?: null;
    }

    /**
     * Suma del valor en libros de todos los activos de la empresa (activo fijo neto),
     * usado por el módulo de Índices Financieros (fuente ACTIVO_FIJO_NETO).
     */
    public function getValorNetoAgregado(int $idEmpresa): float
    {
        return (float) $this->query(
            "SELECT COALESCE(SUM(valor_en_libros), 0) FROM activos_fijos WHERE id_empresa = :id_empresa AND eliminado = false",
            [':id_empresa' => $idEmpresa]
        )->fetchColumn();
    }

    public function compraDetalleVinculado(int $idCompraDetalle): bool
    {
        return (bool) $this->query(
            "SELECT 1 FROM activos_fijos WHERE id_compra_detalle = ? AND eliminado = false LIMIT 1",
            [$idCompraDetalle]
        )->fetchColumn();
    }

    public function tieneDepreciacionesGeneradas(int $idActivo): bool
    {
        return (bool) $this->query(
            "SELECT 1 FROM activos_fijos_depreciaciones WHERE id_activo = ? AND eliminado = false LIMIT 1",
            [$idActivo]
        )->fetchColumn();
    }

    public function insert(array $data): int
    {
        $sql = "INSERT INTO activos_fijos (
                    id_empresa, id_categoria, codigo, nombre, descripcion,
                    origen, id_compra, id_compra_detalle, id_proveedor, proveedor_texto,
                    fecha_adquisicion, fecha_inicio_depreciacion,
                    valor_adquisicion, valor_residual, porcentaje_depreciacion_anual, valor_depreciable, meses_vida_util,
                    depreciacion_acumulada, valor_en_libros, estado,
                    id_cuenta_activo, id_cuenta_depreciacion_acumulada, id_cuenta_gasto_depreciacion,
                    id_cuenta_contrapartida_alta, observaciones, created_by, updated_by
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                RETURNING id";

        return (int) $this->query($sql, [
            (int) $data['id_empresa'],
            (int) $data['id_categoria'],
            $data['codigo'] ?? null,
            $data['nombre'],
            $data['descripcion'] ?? null,
            $data['origen'],
            !empty($data['id_compra']) ? (int) $data['id_compra'] : null,
            !empty($data['id_compra_detalle']) ? (int) $data['id_compra_detalle'] : null,
            !empty($data['id_proveedor']) ? (int) $data['id_proveedor'] : null,
            $data['proveedor_texto'] ?? null,
            $data['fecha_adquisicion'],
            $data['fecha_inicio_depreciacion'],
            (float) $data['valor_adquisicion'],
            (float) $data['valor_residual'],
            (float) $data['porcentaje_depreciacion_anual'],
            (float) $data['valor_depreciable'],
            (int) $data['meses_vida_util'],
            (float) ($data['depreciacion_acumulada'] ?? 0),
            (float) $data['valor_en_libros'],
            $data['estado'] ?? 'activo',
            (int) $data['id_cuenta_activo'],
            (int) $data['id_cuenta_depreciacion_acumulada'],
            (int) $data['id_cuenta_gasto_depreciacion'],
            !empty($data['id_cuenta_contrapartida_alta']) ? (int) $data['id_cuenta_contrapartida_alta'] : null,
            $data['observaciones'] ?? null,
            (int) $data['id_usuario'],
            (int) $data['id_usuario'],
        ])->fetchColumn();
    }

    /**
     * Categoría, valor de adquisición y fecha quedan fijos desde la creación (afectan el
     * cálculo de depreciación); aquí solo se tocan campos descriptivos + valor_residual
     * (y su valor_depreciable derivado), usado cuando el activo AÚN no tiene depreciaciones.
     */
    public function update(int $id, array $data): void
    {
        $sql = "UPDATE activos_fijos SET
                    codigo = ?, nombre = ?, descripcion = ?,
                    valor_residual = ?, valor_depreciable = ?,
                    id_cuenta_activo = ?, id_cuenta_depreciacion_acumulada = ?, id_cuenta_gasto_depreciacion = ?,
                    id_cuenta_contrapartida_alta = ?, observaciones = ?,
                    updated_by = ?, updated_at = NOW()
                WHERE id = ? AND id_empresa = ? AND eliminado = false";

        $this->query($sql, [
            $data['codigo'] ?? null,
            $data['nombre'],
            $data['descripcion'] ?? null,
            (float) $data['valor_residual'],
            (float) $data['valor_depreciable'],
            (int) $data['id_cuenta_activo'],
            (int) $data['id_cuenta_depreciacion_acumulada'],
            (int) $data['id_cuenta_gasto_depreciacion'],
            !empty($data['id_cuenta_contrapartida_alta']) ? (int) $data['id_cuenta_contrapartida_alta'] : null,
            $data['observaciones'] ?? null,
            (int) $data['id_usuario'],
            $id,
            (int) $data['id_empresa'],
        ]);
    }

    /**
     * Campos descriptivos + cuentas contables (sin tocar montos ni fechas): usado cuando el
     * activo ya tiene depreciaciones generadas y esos valores quedan inmutables. Las cuentas
     * sí se pueden corregir: los asientos ya contabilizados no cambian, pero los siguientes
     * períodos usan las cuentas nuevas.
     */
    public function updateDescriptivo(int $id, array $data): void
    {
        $sql = "UPDATE activos_fijos SET
                    codigo = ?, nombre = ?, descripcion = ?, observaciones = ?,
                    id_cuenta_activo = ?, id_cuenta_depreciacion_acumulada = ?, id_cuenta_gasto_depreciacion = ?,
                    id_cuenta_contrapartida_alta = ?,
                    updated_by = ?, updated_at = NOW()
                WHERE id = ? AND id_empresa = ? AND eliminado = false";

        $this->query($sql, [
            $data['codigo'] ?? null,
            $data['nombre'],
            $data['descripcion'] ?? null,
            $data['observaciones'] ?? null,
            (int) $data['id_cuenta_activo'],
            (int) $data['id_cuenta_depreciacion_acumulada'],
            (int) $data['id_cuenta_gasto_depreciacion'],
            !empty($data['id_cuenta_contrapartida_alta']) ? (int) $data['id_cuenta_contrapartida_alta'] : null,
            (int) $data['id_usuario'],
            $id,
            (int) $data['id_empresa'],
        ]);
    }

    public function softDelete(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->query(
            "UPDATE activos_fijos SET eliminado = true, deleted_at = NOW(), deleted_by = ? WHERE id = ? AND id_empresa = ?",
            [$idUsuario, $id, $idEmpresa]
        );
    }

    /** $idAsiento = null desvincula el asiento de alta (se usa al anularlo). */
    public function setAsientoAlta(int $id, ?int $idAsiento): void
    {
        $this->query("UPDATE activos_fijos SET id_asiento_alta = ? WHERE id = ?", [$idAsiento, $id]);
    }

    /**
     * Activos elegibles para depreciar en el período indicado:
     * activos, con % > 0, cuyo inicio de depreciación ya llegó, y que aún no
     * agotan su valor depreciable.
     */
    public function getActivosDepreciables(int $idEmpresa, int $anio, int $mes): array
    {
        $finPeriodo = date('Y-m-t', mktime(0, 0, 0, $mes, 1, $anio));

        $sql = "SELECT a.*, cat.nombre AS categoria_nombre
                FROM activos_fijos a
                INNER JOIN activos_fijos_categorias cat ON a.id_categoria = cat.id
                WHERE a.id_empresa = :id_empresa
                  AND a.eliminado = false
                  AND a.estado = 'activo'
                  AND a.porcentaje_depreciacion_anual > 0
                  AND a.fecha_inicio_depreciacion <= :fin_periodo
                  AND a.depreciacion_acumulada < a.valor_depreciable
                ORDER BY cat.nombre ASC, a.nombre ASC";

        return $this->query($sql, [':id_empresa' => $idEmpresa, ':fin_periodo' => $finPeriodo])->fetchAll();
    }

    public function actualizarTrasDepreciacion(int $id, float $nuevoAcumulado, float $nuevoValorLibros, string $nuevoEstado): void
    {
        $this->query(
            "UPDATE activos_fijos SET depreciacion_acumulada = ?, valor_en_libros = ?, estado = ?, updated_at = NOW() WHERE id = ?",
            [$nuevoAcumulado, $nuevoValorLibros, $nuevoEstado, $id]
        );
    }

    public function getHistorialDepreciaciones(int $idActivo): array
    {
        return $this->query(
            "SELECT d.* FROM activos_fijos_depreciaciones d
             WHERE d.id_activo = ? AND d.eliminado = false
             ORDER BY d.periodo_anio ASC, d.periodo_mes ASC",
            [$idActivo]
        )->fetchAll();
    }

    // ─────────────────────────────────────────────────────────────────────
    // COMPROBACIÓN CON CONTABILIDAD (Cuadre con Módulos de Estados Financieros)
    //
    // Definiciones para App\Services\ComprobacionContableService (formato en
    // App\repositories\ComprobacionContableRepository): el costo de los activos contra sus
    // cuentas de activo, y la depreciación acumulada contra sus cuentas de depreciación
    // acumulada. Las cuentas son las de cada activo (id_cuenta_activo /
    // id_cuenta_depreciacion_acumulada), que es con las que se contabiliza.
    // ─────────────────────────────────────────────────────────────────────

    /** Cuentas distintas de una columna de cuenta de los activos de la empresa. */
    private function cuentasDeActivos(int $idEmpresa, string $columna): array
    {
        $columna = in_array($columna, ['id_cuenta_activo', 'id_cuenta_depreciacion_acumulada'], true) ? $columna : 'id_cuenta_activo';
        return array_map('intval', $this->query(
            "SELECT DISTINCT {$columna} FROM activos_fijos
             WHERE id_empresa = ? AND eliminado = false AND {$columna} IS NOT NULL",
            [$idEmpresa]
        )->fetchAll(\PDO::FETCH_COLUMN) ?: []);
    }

    /**
     * Costo: el valor de adquisición de cada activo, en su fecha de adquisición. El alta manual
     * tiene asiento propio ('activos_fijos_alta'); el que viene de una compra se contabiliza
     * con el asiento de la COMPRA, así que se agrupa por compra (si ese asiento no lleva la
     * cuenta del activo, sale como "Asiento sin cuenta…").
     */
    public function definicionComprobacionCosto(int $idEmpresa): array
    {
        $docs = "SELECT 'activo_fijo' AS tipo, a.id AS id_doc, a.fecha_adquisicion AS fecha, a.valor_adquisicion AS monto
                 FROM activos_fijos a
                 WHERE a.id_empresa = :e AND a.eliminado = FALSE AND COALESCE(a.origen, 'manual') <> 'compra'
                 UNION ALL
                 SELECT 'compra', a.id_compra, a.fecha_adquisicion, a.valor_adquisicion
                 FROM activos_fijos a
                 WHERE a.id_empresa = :e AND a.eliminado = FALSE AND a.origen = 'compra' AND a.id_compra IS NOT NULL";

        return [
            'cuentas_ids' => $this->cuentasDeActivos($idEmpresa, 'id_cuenta_activo'),
            'conceptos_texto' => 'la cuenta de activo de los activos fijos',
            'signo' => 1,
            'docs' => $docs,
            'nativos' => ['activos_fijos_alta' => 'activo_fijo', 'compra' => 'compra'],
            'migrados' => "SELECT id_asiento_alta AS id_asiento, 'activo_fijo' AS tipo, id AS id_doc FROM activos_fijos
                           WHERE id_empresa = :e AND id_asiento_alta IS NOT NULL
                           UNION ALL SELECT c.id_asiento_contable, 'compra', c.id FROM compras_cabecera c
                           WHERE c.id_empresa = :e AND c.id_asiento_contable IS NOT NULL
                             AND c.id IN (SELECT id_compra FROM activos_fijos WHERE id_empresa = :e AND id_compra IS NOT NULL)",
            'apertura' => true,
            'numeros' => [
                'activo_fijo' => ['activos_fijos', "CONCAT(x.codigo, ' ', x.nombre)"],
                'compra' => ['compras_cabecera', "CONCAT(x.establecimiento_prov, '-', x.punto_emision_prov, '-', x.secuencial_prov)"],
            ],
        ];
    }

    /**
     * Depreciación acumulada (acreedora): lo depreciado en cada lote mensual contabilizado, al
     * último día de su mes (la fecha de su asiento). La depreciación anterior al sistema
     * (activos migrados ya depreciados) solo existe en contabilidad: sale en el saldo inicial.
     */
    public function definicionComprobacionDepreciacion(int $idEmpresa): array
    {
        $docs = "SELECT 'depreciacion' AS tipo, l.id AS id_doc,
                        (MAKE_DATE(l.periodo_anio, l.periodo_mes, 1) + INTERVAL '1 month - 1 day')::DATE AS fecha,
                        d.valor_depreciado AS monto
                 FROM activos_fijos_lotes l
                 JOIN activos_fijos_depreciaciones d ON d.id_lote = l.id AND d.eliminado = FALSE
                 WHERE l.id_empresa = :e AND l.eliminado = FALSE AND l.estado = 'contabilizado'";

        return [
            'cuentas_ids' => $this->cuentasDeActivos($idEmpresa, 'id_cuenta_depreciacion_acumulada'),
            'conceptos_texto' => 'la cuenta de depreciación acumulada de los activos fijos',
            'signo' => -1,
            'docs' => $docs,
            'nativos' => ['activos_fijos_depreciacion' => 'depreciacion'],
            'migrados' => "SELECT id_asiento_contable AS id_asiento, 'depreciacion' AS tipo, id AS id_doc FROM activos_fijos_lotes
                           WHERE id_empresa = :e AND id_asiento_contable IS NOT NULL",
            'apertura' => true,
            'numeros' => [
                'depreciacion' => ['activos_fijos_lotes', "CONCAT('Depreciación ', LPAD(x.periodo_mes::TEXT, 2, '0'), '-', x.periodo_anio)"],
            ],
        ];
    }
}
