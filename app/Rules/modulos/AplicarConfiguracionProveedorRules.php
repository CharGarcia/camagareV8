<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use Exception;

/**
 * Validaciones de «Aplicar a documentos ya contabilizados» (pestaña Contable del proveedor).
 */
class AplicarConfiguracionProveedorRules
{
    /**
     * Valida el rango de fechas de emisión. Devuelve [desde, hasta] en 'Y-m-d'.
     */
    public function validarRango(string $desde, string $hasta): array
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($desde));
        $h = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($hasta));
        if (!$d || $d->format('Y-m-d') !== trim($desde) || !$h || $h->format('Y-m-d') !== trim($hasta)) {
            throw new Exception('Indique las fechas Desde y Hasta.');
        }
        if ($d > $h) {
            throw new Exception('La fecha Desde no puede ser posterior a la fecha Hasta.');
        }
        return [$d->format('Y-m-d'), $h->format('Y-m-d')];
    }

    public function validarProveedor(int $idProveedor, ?string $nombre): void
    {
        if ($idProveedor <= 0 || $nombre === null) {
            throw new Exception('Guarde el proveedor antes de aplicar su configuración.');
        }
    }
}
