<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\core\ConexionEnsayo;
use App\core\Database;

/**
 * Diagnóstico de los documentos sin asiento de un periodo, SIN grabar nada (Red Contable, diseño
 * fase 2 §8): ensaya la generación real de cada asiento (SincronizadorAsientosService::
 * ensayarEnRango) sobre una conexión de ensayo que se revierte siempre, y devuelve qué le falta a
 * cada documento en datos (motivo del builder + filas asignables: concepto × proveedor / cliente /
 * ítem / producto / categoría / marca / forma / concepto de ingresos-egresos).
 *
 * Es pesado (genera de verdad cada asiento y lo deshace) y toma candados por unos segundos: lo
 * lanza el supervisor de CMG, no cada consulta de un miembro. El resultado se guarda como «foto»
 * en la tarea (RedSupervisionService::actualizarDiagnostico).
 */
class DiagnosticoAsientosService
{
    public const MAX_DOCUMENTOS = 300;
    public const LIMITE_SEGUNDOS = 25.0;

    public static function crear(): self
    {
        return new self();
    }

    /**
     * @return array{modulos: array, asignables: array, omitidos: array, truncado: bool, ensayados: int}
     */
    public function ensayar(int $idEmpresa, string $desde, string $hasta,
                            int $maxDocumentos = self::MAX_DOCUMENTOS, float $limiteSeg = self::LIMITE_SEGUNDOS): array
    {
        $actual = Database::getConnection();
        $sincronizador = new SincronizadorAsientosService();

        if ($actual instanceof ConexionEnsayo) {
            // Ya se está en un ensayo (las pruebas, tools/test_red_contable.php): se anida en un
            // SAVEPOINT de esa misma conexión, que ve lo que el ensayo de afuera preparó.
            $nivel = $actual->nivel();
            $actual->exec('SAVEPOINT diagnostico_asientos');
            try {
                return $sincronizador->ensayarEnRango($idEmpresa, $desde, $hasta, $maxDocumentos, $limiteSeg);
            } finally {
                $actual->exec('ROLLBACK TO SAVEPOINT diagnostico_asientos');
                $actual->exec('RELEASE SAVEPOINT diagnostico_asientos');
                $actual->fijarNivel($nivel);
            }
        }

        if ($actual->inTransaction()) {
            // Una conexión aparte no vería lo que la transacción abierta aún no confirmó.
            throw new \LogicException('El diagnóstico no puede correr dentro de una transacción.');
        }

        $ensayo = ConexionEnsayo::abrir();
        $anterior = Database::reemplazarConexion($ensayo);
        try {
            return $sincronizador->ensayarEnRango($idEmpresa, $desde, $hasta, $maxDocumentos, $limiteSeg);
        } finally {
            try {
                $ensayo->revertir();
            } finally {
                Database::reemplazarConexion($anterior);
            }
        }
    }
}
