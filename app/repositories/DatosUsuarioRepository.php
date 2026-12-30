<?php
declare(strict_types=1);

namespace App\repositories;

use PDO;

/** Datos de contacto del propio usuario. Tabla global `usuarios` (sin id_empresa). */
class DatosUsuarioRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('usuarios');
    }

    /** false mientras no se aplique database/2027-01-01_usuarios_actualizar_datos.sql */
    public function disponible(): bool
    {
        return $this->columnaExiste('usuarios', 'datos_confirmados_at');
    }

    public function get(int $id, bool $bloquear = false): ?array
    {
        $st = $this->db->prepare(
            'SELECT id, nombre, cedula, mail, telefono, nivel, solo_red, cargo, acepta_contacto, datos_pospuestos,
                    (EXTRACT(YEAR FROM age(NOW(), datos_confirmados_at)) * 12 + EXTRACT(MONTH FROM age(NOW(), datos_confirmados_at)))::int AS meses
               FROM usuarios WHERE id = :id AND eliminado = false AND estado = 1' . ($bloquear ? ' FOR UPDATE' : ''));
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Guarda y deja los datos confirmados a la fecha. $cedula null = no cambia. */
    public function guardar(int $id, array $d, ?string $cedula): void
    {
        $p = [':n' => $d['nombre'], ':m' => $d['mail'], ':t' => $d['telefono'], ':c' => $d['cargo'],
              ':a' => $d['acepta_contacto'] ? 'true' : 'false', ':a2' => $d['acepta_contacto'] ? 'true' : 'false', ':u' => $id, ':id' => $id];
        if ($cedula !== null) {
            $p[':ced'] = $cedula;
        }
        $this->db->prepare(
            'UPDATE usuarios SET nombre = :n, mail = :m, telefono = :t, cargo = :c' . ($cedula !== null ? ', cedula = :ced' : '') . ',
                    acepta_contacto_at = CASE WHEN acepta_contacto IS DISTINCT FROM :a::boolean THEN NOW() ELSE acepta_contacto_at END,
                    acepta_contacto = :a2::boolean, datos_confirmados_at = NOW(), datos_pospuestos = 0, updated_at = NOW(), updated_by = :u
              WHERE id = :id'
        )->execute($p);
    }

    public function posponer(int $id): void
    {
        $this->db->prepare('UPDATE usuarios SET datos_pospuestos = datos_pospuestos + 1 WHERE id = :id')->execute([':id' => $id]);
    }

    /** Los seguimientos postventa abiertos con esta persona pasan a usar el celular y correo que acaba de escribir. */
    public function actualizarSeguimientosAbiertos(int $id, array $d): void
    {
        if (!$this->tablaExiste('seguimientos')) {
            return;
        }
        $this->db->prepare(
            "UPDATE seguimientos SET contacto_nombre = :n, contacto_telefono = :t, contacto_correo = :m, updated_at = NOW()
              WHERE id_usuario_contacto = :id AND eliminado = false AND estado IN ('pendiente', 'enviado')"
        )->execute([':n' => $d['nombre'], ':t' => $d['telefono'] ?: null, ':m' => $d['mail'] ?: null, ':id' => $id]);
    }
}
