<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\AmbienteReporte;
use App\repositories\BaseRepository;
use PDO;

/**
 * Ubicación GPS de cada acción registrada desde la app móvil (tabla
 * actividad_ubicaciones) y lectura del recorrido de un usuario.
 *
 * El recorrido une tres fuentes en orden de hora:
 *  - actividad_ubicaciones: pedidos, facturas, cobros, proformas, clientes,
 *    proveedores, órdenes de servicio, compras y pagos hechos en la app;
 *  - consignaciones_ventas_entregas (canal 'movil'): entregas confirmadas;
 *  - asistencia_marcaciones: marcaciones del empleado vinculado al usuario
 *    (empleados.id_usuario_sistema).
 *
 * Diseño: docs/diseno/recorrido-usuarios-app-movil.md
 */
class ActividadUbicacionRepository extends BaseRepository
{
    /**
     * Documentos que pueden dejar una parada: tabla => cómo armar su referencia,
     * su tercero y su ambiente. Es la whitelist de `tabla`: nada fuera de aquí
     * llega al SQL.
     */
    private const DOCUMENTOS = [
        'pedidos_cabecera' => [
            'titulo' => 'Pedido',
            'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || LPAD(d.secuencial::text, 9, '0')",
            'tercero' => 'cliente', 'col_tercero' => 'd.id_cliente', 'ambiente' => 'd.tipo_ambiente',
        ],
        'ventas_cabecera' => [
            'titulo' => 'Factura',
            'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || LPAD(d.secuencial::text, 9, '0')",
            'tercero' => 'cliente', 'col_tercero' => 'd.id_cliente', 'ambiente' => 'd.tipo_ambiente',
        ],
        'proformas_cabecera' => [
            'titulo' => 'Proforma',
            'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || LPAD(d.secuencial::text, 9, '0')",
            'tercero' => 'cliente', 'col_tercero' => 'd.id_cliente', 'ambiente' => 'd.tipo_ambiente',
        ],
        'servicioexterno_ordenes' => [
            'titulo' => 'Orden de servicio',
            'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || LPAD(d.secuencial::text, 9, '0')",
            'tercero' => 'cliente', 'col_tercero' => 'd.id_cliente', 'ambiente' => 'd.tipo_ambiente',
        ],
        'ingresos_cabecera' => [
            'titulo' => 'Cobro',
            'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || LPAD(d.secuencial::text, 9, '0')",
            'tercero' => 'cliente', 'col_tercero' => 'd.id_cliente', 'ambiente' => 'd.tipo_ambiente',
        ],
        'compras_cabecera' => [
            'titulo' => 'Compra',
            'numero' => "d.establecimiento_prov || '-' || d.punto_emision_prov || '-' || LPAD(d.secuencial_prov::text, 9, '0')",
            'tercero' => 'proveedor', 'col_tercero' => 'd.id_proveedor', 'ambiente' => 'd.tipo_ambiente',
        ],
        'egresos_cabecera' => [
            'titulo' => 'Pago',
            'numero' => "d.establecimiento || '-' || d.punto_emision || '-' || LPAD(d.secuencial::text, 9, '0')",
            'tercero' => 'proveedor', 'col_tercero' => 'd.id_proveedor', 'ambiente' => 'd.tipo_ambiente',
        ],
        'clientes' => [
            'titulo' => 'Cliente nuevo',
            'numero' => 'd.nombre',
            'tercero' => 'cliente', 'col_tercero' => 'd.id', 'ambiente' => 'NULL',
        ],
        'proveedores' => [
            'titulo' => 'Proveedor nuevo',
            'numero' => 'd.razon_social',
            'tercero' => 'proveedor', 'col_tercero' => 'd.id', 'ambiente' => 'NULL',
        ],
    ];

    public function __construct()
    {
        parent::__construct('actividad_ubicaciones');
    }

    public static function tablaPermitida(string $tabla): bool
    {
        return isset(self::DOCUMENTOS[$tabla]);
    }

    /** ¿Ya hay una parada para esta acción sobre este registro? (reintentos) */
    public function existe(int $idEmpresa, string $tabla, int $idRegistro, string $accion): bool
    {
        $st = $this->db->prepare(
            "SELECT 1 FROM actividad_ubicaciones
              WHERE id_empresa = :id_empresa AND eliminado = false
                AND tabla = :tabla AND id_registro = :id AND accion = :accion
              LIMIT 1"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':tabla' => $tabla, ':id' => $idRegistro, ':accion' => $accion]);
        return (bool) $st->fetchColumn();
    }

    /**
     * Referencia, tercero (con su ubicación registrada) y ambiente del documento.
     * Null si la tabla no está en la whitelist o el registro no es de la empresa.
     *
     * @return array{referencia:string, tipo_tercero:string, id_tercero:?int, tipo_ambiente:?string, tercero_lat:?float, tercero_lon:?float}|null
     */
    public function datosDocumento(string $tabla, int $idRegistro, int $idEmpresa): ?array
    {
        $def = self::DOCUMENTOS[$tabla] ?? null;
        if ($def === null) {
            return null;
        }
        $tablaTercero = $def['tercero'] === 'proveedor' ? 'proveedores' : 'clientes';

        $sql = "SELECT {$def['numero']} AS numero,
                       {$def['col_tercero']} AS id_tercero,
                       {$def['ambiente']} AS tipo_ambiente,
                       t.latitud AS tercero_lat, t.longitud AS tercero_lon
                  FROM {$tabla} d
                  LEFT JOIN {$tablaTercero} t ON t.id = {$def['col_tercero']}
                 WHERE d.id = :id AND d.id_empresa = :id_empresa";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $idRegistro, ':id_empresa' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return null;
        }

        $numero = trim((string) ($row['numero'] ?? ''));
        return [
            'referencia'    => mb_substr(trim($def['titulo'] . ' ' . $numero), 0, 160),
            'tipo_tercero'  => $def['tercero'],
            'id_tercero'    => $row['id_tercero'] !== null ? (int) $row['id_tercero'] : null,
            'tipo_ambiente' => $row['tipo_ambiente'] !== null ? (string) $row['tipo_ambiente'] : null,
            'tercero_lat'   => $row['tercero_lat'] !== null ? (float) $row['tercero_lat'] : null,
            'tercero_lon'   => $row['tercero_lon'] !== null ? (float) $row['tercero_lon'] : null,
        ];
    }

    /**
     * Id de la compra registrada con esa clave de acceso. La carga por número de
     * autorización puede registrar otro tipo de documento (venta, retención…),
     * cuyo id no es de compras_cabecera: se busca por la clave para no equivocarse.
     */
    public function compraPorAutorizacion(int $idEmpresa, string $clave): ?int
    {
        $st = $this->db->prepare(
            "SELECT id FROM compras_cabecera
              WHERE id_empresa = :id_empresa AND eliminado = false AND numero_autorizacion = :clave
              ORDER BY id DESC LIMIT 1"
        );
        $st->execute([':id_empresa' => $idEmpresa, ':clave' => $clave]);
        $id = $st->fetchColumn();
        return $id !== false ? (int) $id : null;
    }

    public function insertar(array $d): int
    {
        $st = $this->db->prepare(
            "INSERT INTO actividad_ubicaciones
                (id_empresa, id_usuario, modulo, accion, tabla, id_registro, referencia,
                 tipo_tercero, id_tercero, tipo_ambiente, latitud, longitud, precision_m,
                 simulada, motivo_sin_ubicacion, distancia_tercero_m, capturado_en,
                 dispositivo_id, created_by)
             VALUES
                (:id_empresa, :id_usuario, :modulo, :accion, :tabla, :id_registro, :referencia,
                 :tipo_tercero, :id_tercero, :tipo_ambiente, :latitud, :longitud, :precision_m,
                 :simulada, :motivo, :distancia, :capturado_en,
                 :dispositivo_id, :created_by)
             ON CONFLICT DO NOTHING
             RETURNING id"
        );
        $st->bindValue(':id_empresa', $d['id_empresa'], PDO::PARAM_INT);
        $st->bindValue(':id_usuario', $d['id_usuario'], PDO::PARAM_INT);
        $st->bindValue(':modulo', $d['modulo']);
        $st->bindValue(':accion', $d['accion']);
        $st->bindValue(':tabla', $d['tabla']);
        $st->bindValue(':id_registro', $d['id_registro'], PDO::PARAM_INT);
        $st->bindValue(':referencia', $d['referencia']);
        $st->bindValue(':tipo_tercero', $d['tipo_tercero']);
        $st->bindValue(':id_tercero', $d['id_tercero'], $d['id_tercero'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $st->bindValue(':tipo_ambiente', $d['tipo_ambiente']);
        $st->bindValue(':latitud', $d['latitud']);
        $st->bindValue(':longitud', $d['longitud']);
        $st->bindValue(':precision_m', $d['precision_m']);
        $st->bindValue(':simulada', $d['simulada'], PDO::PARAM_BOOL);
        $st->bindValue(':motivo', $d['motivo_sin_ubicacion']);
        $st->bindValue(':distancia', $d['distancia_tercero_m'], $d['distancia_tercero_m'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $st->bindValue(':capturado_en', $d['capturado_en']);
        $st->bindValue(':dispositivo_id', $d['dispositivo_id']);
        $st->bindValue(':created_by', $d['id_usuario'], PDO::PARAM_INT);
        $st->execute();
        return (int) ($st->fetchColumn() ?: 0);
    }

    /**
     * Paradas de un usuario (o de todos, con $idUsuario null) entre dos instantes
     * (inclusive), en orden de hora.
     * Solo documentos de producción o sin ambiente (CLAUDE.md §4).
     *
     * Columnas: id_usuario, origen, accion, referencia, tercero, hora, latitud, longitud,
     * precision_m, simulada, motivo_sin_ubicacion, distancia_tercero_m,
     * tercero_lat, tercero_lon, estado, modulo, id_registro.
     */
    public function recorrido(int $idEmpresa, ?int $idUsuario, string $desde, string $hasta): array
    {
        $prod = AmbienteReporte::literal();
        $filtroUsuario = static fn (string $col): string => $idUsuario === null ? "{$col} IS NOT NULL" : "{$col} = :id_usuario";

        $sql = "
            SELECT au.id_usuario, 'app' AS origen, au.accion, au.modulo, au.id_registro, au.referencia,
                   COALESCE(c.nombre, p.razon_social) AS tercero,
                   au.capturado_en AS hora,
                   au.latitud, au.longitud, au.precision_m, au.simulada,
                   au.motivo_sin_ubicacion, au.distancia_tercero_m,
                   COALESCE(c.latitud, p.latitud)   AS tercero_lat,
                   COALESCE(c.longitud, p.longitud) AS tercero_lon,
                   NULL::text AS estado
              FROM actividad_ubicaciones au
              LEFT JOIN clientes c    ON au.tipo_tercero = 'cliente'   AND c.id = au.id_tercero
              LEFT JOIN proveedores p ON au.tipo_tercero = 'proveedor' AND p.id = au.id_tercero
             WHERE au.id_empresa = :id_empresa AND au.eliminado = false
               AND {$filtroUsuario('au.id_usuario')}
               AND au.capturado_en BETWEEN :desde AND :hasta
               AND (au.tipo_ambiente IS NULL OR au.tipo_ambiente = {$prod})

            UNION ALL

            SELECT e.created_by, 'entrega', 'entrega', 'modulos/entregas-consignaciones', cv.id,
                   'Entrega consignación ' || COALESCE(cv.establecimiento || '-' || cv.punto_emision || '-', '')
                       || LPAD(cv.secuencial::text, 9, '0'),
                   c.nombre,
                   e.capturado_en,
                   e.latitud, e.longitud, e.precision_m, false,
                   CASE WHEN e.latitud IS NULL THEN 'sin_senal' END,
                   NULL::int,
                   c.latitud, c.longitud,
                   e.estado
              FROM consignaciones_ventas_entregas e
              JOIN consignaciones_ventas cv ON cv.id = e.id_consignacion
              LEFT JOIN clientes c ON c.id = cv.id_cliente
             WHERE e.id_empresa = :id_empresa AND e.eliminado = false
               AND e.canal = 'movil'
               AND {$filtroUsuario('e.created_by')}
               AND e.capturado_en BETWEEN :desde AND :hasta
               AND " . AmbienteReporte::condicion('cv') . "

            UNION ALL

            SELECT emp.id_usuario_sistema, 'asistencia', 'asistencia', 'modulos/marcaciones', m.id,
                   'Asistencia: ' || m.tipo,
                   ap.nombre,
                   m.fecha_hora,
                   m.latitud, m.longitud, NULL::numeric, false,
                   CASE WHEN m.latitud IS NULL THEN 'sin_senal' END,
                   m.distancia_m,
                   ap.latitud, ap.longitud,
                   m.estado
              FROM asistencia_marcaciones m
              JOIN empleados emp ON emp.id = m.id_empleado
              LEFT JOIN asistencia_puntos ap ON ap.id = m.id_punto
             WHERE m.id_empresa = :id_empresa AND m.eliminado = false
               AND {$filtroUsuario('emp.id_usuario_sistema')}
               AND m.fecha_hora BETWEEN :desde AND :hasta

            ORDER BY hora, origen";

        $st = $this->db->prepare($sql);
        $st->bindValue(':id_empresa', $idEmpresa, PDO::PARAM_INT);
        if ($idUsuario !== null) {
            $st->bindValue(':id_usuario', $idUsuario, PDO::PARAM_INT);
        }
        $st->bindValue(':desde', $desde);
        $st->bindValue(':hasta', $hasta);
        $st->execute();
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Nombre de cada usuario por id, aunque esté inactivo o no esté asignado a la
     * empresa (p. ej. un superadministrador): su movimiento existe igual.
     *
     * @param int[] $ids
     * @return array<int,string>
     */
    public function nombresUsuarios(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $st = $this->db->prepare(
            'SELECT id, nombre FROM usuarios WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'
        );
        $st->execute(array_map('intval', array_values($ids)));
        return $st->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Usuarios asignados a la empresa (para el filtro Usuario), activos. */
    public function usuariosEmpresa(int $idEmpresa): array
    {
        $st = $this->db->prepare(
            "SELECT DISTINCT u.id, u.nombre
               FROM empresa_asignada ea
               JOIN usuarios u ON u.id = ea.id_usuario
              WHERE ea.id_empresa = :id_empresa AND u.eliminado = false AND u.estado = 1
              ORDER BY u.nombre"
        );
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }
}
