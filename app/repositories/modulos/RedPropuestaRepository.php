<?php
declare(strict_types=1);

namespace App\repositories\modulos;

use App\core\Database;
use PDO;

/**
 * Propuestas de cuenta de la Red Contable (red_propuestas_cuenta, fase 2 paso 5): con qué cuenta
 * de la empresa contabilizar los documentos sin asiento de una tarea «Cuentas para asientos».
 * Solo acceso a datos; las reglas viven en RedPropuestaService.
 */
class RedPropuestaRepository
{
    private PDO $db;

    /** Columnas que la pantalla necesita (sin datos de la empresa). */
    private const SELECT = "SELECT p.id, p.id_tarea, p.id_empresa, p.tipo_asiento, p.id_asiento_tipo, p.concepto,
                                   p.tipo_referencia, p.id_referencia, p.referencia_texto, p.referencia_etiqueta, p.documentos,
                                   p.id_cuenta, p.cuenta_nueva_nombre, p.cuenta_nueva_codigo, p.cuenta_nueva_madre, p.justificacion,
                                   p.estado, p.aprobado_como, p.observacion_revisor, p.decidido_at, p.id_cuenta_creada, p.id_regla,
                                   p.resultado, p.created_at, p.created_by, p.updated_at,
                                   pc.codigo AS cuenta_codigo, pc.nombre AS cuenta_nombre,
                                   pm.codigo AS madre_codigo, pm.nombre AS madre_nombre,
                                   pn.codigo AS creada_codigo, pn.nombre AS creada_nombre
                              FROM red_propuestas_cuenta p
                              LEFT JOIN plan_cuentas pc ON pc.id = p.id_cuenta AND pc.id_empresa = p.id_empresa
                              LEFT JOIN plan_cuentas pm ON pm.id = p.cuenta_nueva_madre AND pm.id_empresa = p.id_empresa
                              LEFT JOIN plan_cuentas pn ON pn.id = p.id_cuenta_creada AND pn.id_empresa = p.id_empresa";

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function crear(array $d, int $idUsuario): int
    {
        $st = $this->db->prepare(
            "INSERT INTO red_propuestas_cuenta
                (id_tarea, id_empresa, tipo_asiento, id_asiento_tipo, concepto, tipo_referencia, id_referencia,
                 referencia_texto, referencia_etiqueta, documentos, id_cuenta, cuenta_nueva_nombre, cuenta_nueva_codigo,
                 cuenta_nueva_madre, justificacion, estado, created_by, created_at)
             VALUES (:t, :e, :ta, :at, :con, :tr, :ir, :rt, :re, CAST(:docs AS jsonb), :c, :nn, :nc, :nm, :j, 'pendiente', :u, now())
             RETURNING id"
        );
        $st->execute([
            ':t' => $d['id_tarea'], ':e' => $d['id_empresa'], ':ta' => $d['tipo_asiento'], ':at' => $d['id_asiento_tipo'],
            ':con' => $d['concepto'], ':tr' => $d['tipo_referencia'], ':ir' => $d['id_referencia'],
            ':rt' => $d['referencia_texto'], ':re' => $d['referencia_etiqueta'], ':docs' => $d['documentos'],
            ':c' => $d['id_cuenta'], ':nn' => $d['cuenta_nueva_nombre'], ':nc' => $d['cuenta_nueva_codigo'],
            ':nm' => $d['cuenta_nueva_madre'], ':j' => $d['justificacion'], ':u' => $idUsuario,
        ]);
        return (int) $st->fetchColumn();
    }

    /** El autor corrige la cuenta propuesta y su justificación; una devuelta vuelve a «pendiente». */
    public function actualizarPropuesta(int $id, array $d, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_propuestas_cuenta
                SET id_cuenta = :c, cuenta_nueva_nombre = :nn, cuenta_nueva_codigo = :nc, cuenta_nueva_madre = :nm,
                    justificacion = :j, estado = 'pendiente', updated_by = :u, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':c' => $d['id_cuenta'], ':nn' => $d['cuenta_nueva_nombre'], ':nc' => $d['cuenta_nueva_codigo'],
                      ':nm' => $d['cuenta_nueva_madre'], ':j' => $d['justificacion'], ':u' => $idUsuario, ':id' => $id]);
    }

    public function eliminar(int $id, int $idUsuario): void
    {
        $st = $this->db->prepare(
            "UPDATE red_propuestas_cuenta SET eliminado = true, deleted_at = now(), deleted_by = :u, updated_by = :u2, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':u' => $idUsuario, ':u2' => $idUsuario, ':id' => $id]);
    }

    public function decidir(int $id, string $estado, ?string $como, ?string $observacion, int $idUsuario,
                            ?int $idCuentaCreada = null, ?int $idRegla = null): void
    {
        $st = $this->db->prepare(
            "UPDATE red_propuestas_cuenta
                SET estado = :s, aprobado_como = :como, observacion_revisor = :o, decidido_por = :u, decidido_at = now(),
                    id_cuenta_creada = COALESCE(:cc, id_cuenta_creada), id_regla = COALESCE(:r, id_regla),
                    updated_by = :u2, updated_at = now()
              WHERE id = :id AND eliminado = false"
        );
        $st->execute([':s' => $estado, ':como' => $como, ':o' => $observacion, ':u' => $idUsuario, ':cc' => $idCuentaCreada,
                      ':r' => $idRegla, ':u2' => $idUsuario, ':id' => $id]);
    }

    public function guardarResultado(int $id, array $resultado): void
    {
        $st = $this->db->prepare("UPDATE red_propuestas_cuenta SET resultado = CAST(:r AS jsonb) WHERE id = :id");
        $st->execute([':r' => json_encode($resultado, JSON_UNESCAPED_UNICODE), ':id' => $id]);
    }

    /** Bloquea la propuesta hasta el fin de la transacción. */
    public function lock(int $id): ?array
    {
        $st = $this->db->prepare("SELECT id FROM red_propuestas_cuenta WHERE id = :id AND eliminado = false FOR UPDATE");
        $st->execute([':id' => $id]);
        return $st->fetchColumn() === false ? null : $this->getPorId($id);
    }

    public function getPorId(int $id): ?array
    {
        $st = $this->db->prepare(self::SELECT . " WHERE p.id = :id AND p.eliminado = false");
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function getIdTarea(int $id): ?int
    {
        $st = $this->db->prepare("SELECT id_tarea FROM red_propuestas_cuenta WHERE id = :id AND eliminado = false");
        $st->execute([':id' => $id]);
        $v = $st->fetchColumn();
        return $v === false ? null : (int) $v;
    }

    /** @return array<int,array> */
    public function listarDeTarea(int $idTarea): array
    {
        $st = $this->db->prepare(self::SELECT . " WHERE p.id_tarea = :t AND p.eliminado = false ORDER BY p.id");
        $st->execute([':t' => $idTarea]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** ¿Ya hay una propuesta viva (no rechazada) para ese mismo hueco en la tarea? */
    public function existeViva(int $idTarea, string $tipoAsiento, ?int $idAsientoTipo, string $tipoReferencia,
                               ?int $idReferencia, ?string $referenciaTexto, int $excepto = 0): bool
    {
        $st = $this->db->prepare(
            "SELECT 1 FROM red_propuestas_cuenta
              WHERE id_tarea = :t AND eliminado = false AND estado IN ('pendiente', 'devuelta', 'aprobada')
                AND tipo_asiento = :ta AND id_asiento_tipo IS NOT DISTINCT FROM CAST(:at AS int)
                AND tipo_referencia = :tr AND id_referencia IS NOT DISTINCT FROM CAST(:ir AS int)
                AND referencia_texto IS NOT DISTINCT FROM CAST(:rt AS varchar) AND id <> :x
              LIMIT 1"
        );
        $st->execute([':t' => $idTarea, ':ta' => $tipoAsiento, ':at' => $idAsientoTipo, ':tr' => $tipoReferencia,
                      ':ir' => $idReferencia, ':rt' => $referenciaTexto, ':x' => $excepto]);
        return (bool) $st->fetchColumn();
    }

    /** @return array{pendiente:int, devuelta:int, aprobada:int, rechazada:int, resuelta:int} */
    public function contar(int $idTarea): array
    {
        $n = ['pendiente' => 0, 'devuelta' => 0, 'aprobada' => 0, 'rechazada' => 0, 'resuelta' => 0];
        $st = $this->db->prepare(
            "SELECT estado, COUNT(*) FROM red_propuestas_cuenta WHERE id_tarea = :t AND eliminado = false GROUP BY estado"
        );
        $st->execute([':t' => $idTarea]);
        foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $estado => $c) {
            $n[$estado] = (int) $c;
        }
        return $n;
    }

    /** Candado de un hueco de la empresa mientras se aprueba una propuesta (§8). */
    public function lockHueco(int $idEmpresa, string $clave): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('red_cuenta:' || :e || ':' || :k))");
        $st->execute([':e' => (string) $idEmpresa, ':k' => $clave]);
    }

    /** Candado de las propuestas de una tarea (evita dos iguales por doble clic). */
    public function lockTareaPropuestas(int $idTarea): void
    {
        $st = $this->db->prepare("SELECT pg_advisory_xact_lock(hashtext('red_propuesta:' || :t))");
        $st->execute([':t' => (string) $idTarea]);
    }

    /** Cuentas de nivel 4 de la empresa que coinciden (para elegir la madre de una cuenta nueva). */
    public function buscarCuentasMadre(int $idEmpresa, string $q, int $limite = 15): array
    {
        $st = $this->db->prepare(
            "SELECT id, codigo, nombre FROM plan_cuentas
              WHERE id_empresa = :e AND eliminado = false AND nivel = '4'
                AND (codigo ILIKE :q OR nombre ILIKE :q)
              ORDER BY codigo LIMIT " . max(1, min(50, $limite))
        );
        $st->execute([':e' => $idEmpresa, ':q' => '%' . $q . '%']);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Cuenta de nivel 4 de la empresa (madre de una cuenta nueva) o null. */
    public function getCuentaMadre(int $idEmpresa, int $id): ?array
    {
        $st = $this->db->prepare(
            "SELECT id, codigo, nombre FROM plan_cuentas WHERE id = :id AND id_empresa = :e AND eliminado = false AND nivel = '4'"
        );
        $st->execute([':id' => $id, ':e' => $idEmpresa]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * ¿El usuario es el contador registrado de la empresa (su cédula = los 10 primeros dígitos de
     * empresas.ruc_contador)? Lo pueden decidir él, los niveles 2 y 3 y el supervisor de CMG.
     */
    public function esContadorDeEmpresa(int $idUsuario, int $idEmpresa): bool
    {
        $st = $this->db->prepare(
            "SELECT 1 FROM usuarios u JOIN empresas e ON e.id = :e
              WHERE u.id = :u AND u.eliminado = false
                AND COALESCE(u.cedula, '') <> ''
                AND substr(regexp_replace(COALESCE(e.ruc_contador, ''), '\\D', '', 'g'), 1, 10) = u.cedula"
        );
        $st->execute([':e' => $idEmpresa, ':u' => $idUsuario]);
        return (bool) $st->fetchColumn();
    }
}
