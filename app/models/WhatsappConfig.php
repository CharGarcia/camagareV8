<?php
/**
 * Modelo WhatsappConfig
 * Gestiona la configuración de la API de WhatsApp por empresa.
 *
 * Secretos (docs/diseno/asistente-whatsapp.md §12): access_token y
 * app_secret_cifrado se guardan cifrados (App\Helpers\SecretoGuardado).
 * obtenerConfiguracion() los entrega ya descifrados en 'access_token' y
 * 'app_secret', así ninguno de sus llamadores cambia.
 */

declare(strict_types=1);

namespace App\models;

use App\Helpers\SecretoGuardado;

class WhatsappConfig extends BaseModel
{
    private ?bool $tieneAppSecret = null;

    /**
     * Configuración de WhatsApp de una empresa, con los secretos en claro.
     */
    public function obtenerConfiguracion(int $idEmpresa): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM empresa_whatsapp_config
              WHERE id_empresa = ? AND eliminado = false
              ORDER BY id
              LIMIT 1"
        );
        $stmt->execute([$idEmpresa]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ? self::descifrar($row) : null;
    }

    /**
     * Verificación GET del webhook: ¿el token coincide con alguna empresa activa?
     * (una App de Meta puede atender varias WABA/empresas).
     */
    public function verificarWebhookToken(string $token): bool
    {
        if (trim($token) === '') {
            return false;
        }
        $stmt = $this->db->prepare(
            "SELECT 1
               FROM empresa_whatsapp_config w
               INNER JOIN empresas e ON e.id = w.id_empresa
              WHERE w.webhook_verify_token = ?
                AND w.eliminado = false
                AND e.estado = '1' AND e.eliminado = false
              LIMIT 1"
        );
        $stmt->execute([$token]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Guarda o actualiza la configuración.
     * access_token y app_secret: '' = conservar el que ya está guardado.
     */
    public function guardarConfiguracion(int $idEmpresa, array $datos, int $idUsuario): bool
    {
        $actual = $this->obtenerConfiguracion($idEmpresa);

        $token = trim((string) ($datos['access_token'] ?? ''));
        $tokenGuardar = $token !== ''
            ? SecretoGuardado::cifrar($token)
            : SecretoGuardado::cifrar((string) ($actual['access_token'] ?? ''));

        $campos = [
            'access_token'         => $tokenGuardar,
            'phone_number_id'      => trim((string) ($datos['phone_number_id'] ?? '')),
            'waba_id'              => trim((string) ($datos['waba_id'] ?? '')),
            'app_id'               => trim((string) ($datos['app_id'] ?? '')),
            'webhook_verify_token' => trim((string) ($datos['webhook_verify_token'] ?? '')),
        ];

        if ($this->columnaAppSecret()) {
            $secreto = trim((string) ($datos['app_secret'] ?? ''));
            $campos['app_secret_cifrado'] = $secreto !== ''
                ? SecretoGuardado::cifrar($secreto)
                : SecretoGuardado::cifrar((string) ($actual['app_secret'] ?? ''));
        }

        if ($actual) {
            $sets = [];
            foreach (array_keys($campos) as $c) {
                $sets[] = "{$c} = :{$c}";
            }
            $sql = "UPDATE empresa_whatsapp_config
                       SET " . implode(', ', $sets) . ",
                           updated_by = :id_usuario, updated_at = CURRENT_TIMESTAMP
                     WHERE id_empresa = :id_empresa AND eliminado = false";
        } else {
            $sql = "INSERT INTO empresa_whatsapp_config
                        (id_empresa, " . implode(', ', array_keys($campos)) . ", created_by)
                    VALUES (:id_empresa, :" . implode(', :', array_keys($campos)) . ", :id_usuario)";
        }

        $params = [':id_empresa' => $idEmpresa, ':id_usuario' => $idUsuario];
        foreach ($campos as $c => $v) {
            $params[":{$c}"] = $v;
        }
        return $this->db->prepare($sql)->execute($params);
    }

    /**
     * Cifra los tokens/claves que aún estén en claro. Idempotente.
     * Lo usa tools/whatsapp_cifrar_tokens.php. Devuelve cuántas filas cambió.
     */
    public function cifrarSecretosPendientes(): int
    {
        $columnas = ['access_token'];
        if ($this->columnaAppSecret()) {
            $columnas[] = 'app_secret_cifrado';
        }

        $filas = $this->db->query(
            "SELECT id, " . implode(', ', $columnas) . " FROM empresa_whatsapp_config"
        )->fetchAll(\PDO::FETCH_ASSOC);

        $cambiadas = 0;
        $upd = [];
        foreach ($columnas as $c) {
            $upd[$c] = $this->db->prepare("UPDATE empresa_whatsapp_config SET {$c} = ? WHERE id = ?");
        }
        foreach ($filas as $f) {
            $tocada = false;
            foreach ($columnas as $c) {
                $v = trim((string) ($f[$c] ?? ''));
                if ($v === '' || SecretoGuardado::estaCifrado($v)) {
                    continue;
                }
                $upd[$c]->execute([SecretoGuardado::cifrar($v), (int) $f['id']]);
                $tocada = true;
            }
            $cambiadas += $tocada ? 1 : 0;
        }
        return $cambiadas;
    }

    /** Fila de BD → configuración con secretos en claro. */
    public static function descifrar(array $row): array
    {
        $row['access_token'] = SecretoGuardado::leer($row['access_token'] ?? '');
        $row['app_secret']   = SecretoGuardado::leer($row['app_secret_cifrado'] ?? '');
        unset($row['app_secret_cifrado']);
        return $row;
    }

    /** La columna llega con database/2026-12-16_whatsapp_webhook_seguridad.sql. */
    private function columnaAppSecret(): bool
    {
        if ($this->tieneAppSecret === null) {
            $stmt = $this->db->prepare(
                "SELECT 1 FROM information_schema.columns
                  WHERE table_name = 'empresa_whatsapp_config' AND column_name = 'app_secret_cifrado'
                  LIMIT 1"
            );
            $stmt->execute();
            $this->tieneAppSecret = (bool) $stmt->fetchColumn();
        }
        return $this->tieneAppSecret;
    }
}
