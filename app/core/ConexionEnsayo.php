<?php
declare(strict_types=1);

namespace App\core;

/**
 * Conexión de ENSAYO: una conexión aparte a la misma base, dentro de una transacción que
 * siempre se revierte. Las transacciones que abran los Services durante el ensayo se convierten
 * en SAVEPOINT dentro de ella, así que su COMMIT no graba nada de verdad.
 *
 * Uso (ver App\Services\modulos\DiagnosticoAsientosService):
 *     $ens = ConexionEnsayo::abrir();
 *     $anterior = Database::reemplazarConexion($ens);
 *     try { … } finally { $ens->revertir(); Database::reemplazarConexion($anterior); }
 *
 * Mismo mecanismo que las pruebas (tools/test_*.php, PdoSandbox), probado con todos los
 * Services de asientos. Tiene topes de espera: un candado que tenga otro usuario corta el
 * ensayo de ese documento en vez de dejar la petición colgada.
 */
final class ConexionEnsayo extends \PDO
{
    private int $nivel = 0;
    private bool $abierta = false;

    public static function abrir(int $esperaCandadoSeg = 3, int $topeConsultaSeg = 30): self
    {
        $c = require \MVC_CONFIG . '/database.php';
        $dsn = sprintf('pgsql:host=%s;port=%d;dbname=%s', $c['host'] ?? '127.0.0.1', (int) ($c['port'] ?? 5432), $c['name'] ?? '');
        $pdo = new self($dsn, $c['user'] ?? '', $c['pass'] ?? '', [
            \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("SET client_encoding TO 'UTF8'");
        $pdo->exec("SET TIME ZONE 'America/Guayaquil'");
        return $pdo->iniciar($esperaCandadoSeg, $topeConsultaSeg);
    }

    private function iniciar(int $esperaCandadoSeg, int $topeConsultaSeg): self
    {
        parent::beginTransaction();
        $this->abierta = true;
        $this->exec('SET LOCAL lock_timeout = ' . (max(1, $esperaCandadoSeg) * 1000));
        $this->exec('SET LOCAL statement_timeout = ' . (max(1, $topeConsultaSeg) * 1000));
        return $this;
    }

    public function beginTransaction(): bool
    {
        $this->exec('SAVEPOINT ensayo_' . $this->nivel++);
        return true;
    }

    public function commit(): bool
    {
        if ($this->nivel <= 0) {
            throw new \PDOException('No hay una transacción activa.');
        }
        $this->exec('RELEASE SAVEPOINT ensayo_' . --$this->nivel);
        return true;
    }

    public function rollBack(): bool
    {
        if ($this->nivel <= 0) {
            throw new \PDOException('No hay una transacción activa.');
        }
        $this->exec('ROLLBACK TO SAVEPOINT ensayo_' . --$this->nivel);
        return true;
    }

    public function inTransaction(): bool
    {
        return $this->nivel > 0;
    }

    /** Cuántas transacciones (SAVEPOINT) de los Services están abiertas ahora. */
    public function nivel(): int
    {
        return $this->nivel;
    }

    /**
     * Después de deshacer un paso con ROLLBACK TO SAVEPOINT, los SAVEPOINT que un Service dejó
     * abiertos dentro de él ya no existen: el conteo vuelve al que había antes del paso.
     */
    public function fijarNivel(int $nivel): void
    {
        $this->nivel = max(0, $nivel);
    }

    /** Deshace TODO lo hecho en el ensayo y cierra su transacción. Se puede llamar más de una vez. */
    public function revertir(): void
    {
        if ($this->abierta) {
            $this->abierta = false;
            $this->nivel = 0;
            parent::rollBack();
        }
    }
}
