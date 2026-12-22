<?php

declare(strict_types=1);

namespace App\Services\Sri\Anulacion;

/**
 * Lo que un módulo aporta para que su botón «Anular» anule el comprobante en el SRI
 * (SriAnulacionService es común a todos). Fase 1: FacturaVentaAnulable.
 * Diseño: docs/diseno/anulacion-sri-fase1.md
 */
interface DocumentoAnulableSri
{
    /** Clave del módulo en sri_anulaciones.modulo (p. ej. 'factura_venta'). */
    public function modulo(): string;

    /** Ruta MVC del controlador (getRutaModulo()), para AccionesModulo. */
    public function rutaModulo(): string;

    /**
     * Datos del documento para la solicitud, o null si no existe en la empresa:
     *  id, estado, tipo_ambiente, created_by, id_usuario, numero (para mostrar),
     *  clave_acceso, tipo_comprobante ('01'…), tipo_texto (opción del portal),
     *  fecha_autorizacion ('Y-m-d' o null), identificacion_receptor, correo_receptor (solo el primero o null).
     */
    public function datos(int $id, int $idEmpresa): ?array;

    /**
     * Reglas propias del módulo antes de ir al SRI (plazo, consumidor final, NC vigentes,
     * período contable…). Lanza \Exception con el motivo si no se puede.
     */
    public function validar(array $datos, int $idEmpresa): void;

    /** Anula en el sistema, una vez que el SRI aceptó la solicitud $idAnulacionSri. */
    public function anularEnSistema(int $id, int $idEmpresa, int $idUsuario, int $idAnulacionSri): void;
}
