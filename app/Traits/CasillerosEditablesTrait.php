<?php

declare(strict_types=1);

namespace App\Traits;

/**
 * Casilleros cambiados a mano en la pestaña de detalle de las declaraciones (F104 IVA y F103
 * Retenciones), que comparten la tabla casilleros_declaracion_sri: guarda el cambio y lo conserva
 * cuando los casilleros del documento se borran y se vuelven a calcular.
 *
 * El repositorio que lo usa extiende BaseRepository, define query() y la constante FORMULARIO; borra
 * con borrarCasilleros() e inserta consultando antes tomarEdicion(), en la misma transacción.
 */
trait CasillerosEditablesTrait
{
    /**
     * Casilleros cambiados a mano que tenían los documentos recién limpiados: se vuelven a poner
     * al insertar sus filas nuevas (ver borrarCasilleros() y tomarEdicion()).
     *
     * @var array<string, array<int, string>> clave de la fila => casilleros elegidos por el usuario
     */
    private static array $ediciones = [];

    /** Una sola sincronización a la vez por empresa: dos GENERAR simultáneos duplicarían filas. */
    public function bloquearSincronizacion(int $idEmpresa): void
    {
        $this->query('SELECT pg_advisory_xact_lock(hashtext(:clave))', [':clave' => 'casilleros_sync:' . self::FORMULARIO . ':' . $idEmpresa]);
    }

    /**
     * Borra los casilleros de los documentos y recuerda los que el usuario había cambiado a mano,
     * para que regenerarlos (GENERAR o volver a guardar el documento) no pierda el cambio.
     *
     * @param int[] $ids
     */
    private function borrarCasilleros(int $idEmpresa, string $origen, array $ids): void
    {
        $borrar = 'DELETE FROM casilleros_declaracion_sri
                   WHERE id_empresa = :emp AND formulario = :formulario AND origen = :origen AND id_origen = ANY(CAST(:ids AS int[]))';
        $params = [':emp' => $idEmpresa, ':formulario' => self::FORMULARIO, ':origen' => $origen, ':ids' => '{' . implode(',', array_map('intval', $ids)) . '}'];
        if (!$this->guardaCasilleroOriginal()) {
            $this->query($borrar, $params);
            return;
        }
        $editadas = $this->query(
            "WITH borradas AS ({$borrar} RETURNING *)
             SELECT id_empresa, origen, id_origen, casillero_original, casillero, valor, concepto
             FROM borradas
             WHERE editado_manualmente AND casillero_original IS NOT NULL
             ORDER BY id",
            $params
        )->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($editadas as $e) {
            self::$ediciones[self::claveEdicion($e, (string) $e['casillero_original'])][] = (string) $e['casillero'];
        }
    }

    /** Falso mientras no se aplique database/2026-12-23_casilleros_sri_casillero_original.sql. */
    private function guardaCasilleroOriginal(): bool
    {
        return $this->columnaExiste('casilleros_declaracion_sri', 'casillero_original');
    }

    /**
     * Identifica el valor editado: mismo documento, ítem, importe y casillero calculado. Si el
     * documento cambió de importe o la configuración apunta a otro casillero, la edición ya no
     * corresponde y manda lo calculado.
     */
    private static function claveEdicion(array $fila, string $casilleroCalculado): string
    {
        return implode('|', [
            (int) $fila['id_empresa'], $fila['origen'], (int) $fila['id_origen'], $casilleroCalculado,
            number_format((float) $fila['valor'], 2, '.', ''), (string) ($fila['concepto'] ?? ''),
        ]);
    }

    /** Casillero que el usuario había elegido para esta fila, o null. Cada edición se usa una vez. */
    private static function tomarEdicion(array $fila): ?string
    {
        $clave = self::claveEdicion($fila, (string) $fila['casillero']);
        return empty(self::$ediciones[$clave]) ? null : array_shift(self::$ediciones[$clave]);
    }

    /**
     * Fila de casillero de este formulario, solo si pertenece a una de las empresas indicadas.
     *
     * @param int[] $idsEmpresa
     */
    public function getCasillero(int $id, array $idsEmpresa): ?array
    {
        $fila = $this->query(
            "SELECT * FROM casilleros_declaracion_sri
             WHERE id = :id AND formulario = :formulario AND id_empresa = ANY(CAST(:emps AS int[]))
             FOR UPDATE",
            [':id' => $id, ':formulario' => self::FORMULARIO, ':emps' => '{' . implode(',', array_map('intval', $idsEmpresa)) . '}']
        )->fetch(\PDO::FETCH_ASSOC);
        return $fila ?: null;
    }

    /**
     * Cambia a mano el casillero de una fila y recuerda el calculado por el sistema, para conservar
     * el cambio al regenerar. Volver a poner el calculado deshace la edición.
     */
    public function actualizarCasilleroManual(int $id, string $nuevoCasillero): void
    {
        if (!$this->guardaCasilleroOriginal()) {
            $this->query('UPDATE casilleros_declaracion_sri SET casillero = ?, editado_manualmente = TRUE WHERE id = ?', [$nuevoCasillero, $id]);
            return;
        }
        $this->query(
            'UPDATE casilleros_declaracion_sri
             SET casillero = :nuevo,
                 editado_manualmente = (COALESCE(casillero_original, casillero) <> :nuevo2),
                 casillero_original = NULLIF(COALESCE(casillero_original, casillero), :nuevo3)
             WHERE id = :id',
            [':nuevo' => $nuevoCasillero, ':nuevo2' => $nuevoCasillero, ':nuevo3' => $nuevoCasillero, ':id' => $id]
        );
    }
}
