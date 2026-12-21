<?php

declare(strict_types=1);

namespace App\Services\Sri\Anulacion;

use App\Helpers\PlazoAnulacionSri;
use App\repositories\modulos\SriAnulacionRepository;
use App\Services\Sri\SriEnvioService;
use Exception;

/**
 * Revisiones comunes antes de anular un comprobante electrónico EN EL SISTEMA, para los
 * módulos que se conectaron a la anulación en el SRI después de la factura y la liquidación
 * (nota de crédito, retención de compra, factura de reembolso). Mismo criterio que
 * FacturaVentaService / LiquidacionCompraService:
 *
 *  - Mientras el SRI reporte el comprobante como AUTORIZADO, no se anula en el sistema
 *    (si además venció el plazo del SRI, lo dice).
 *  - Excepción: la anulación la pidió el propio sistema y el SRI la aceptó
 *    (sri_anulaciones en estado enviada / anulada_sri para ese documento y esa clave):
 *    el webservice puede tardar en reflejarla.
 *  - Si el webservice falla, el error corta la anulación (nunca se anula a ciegas).
 */
final class GuardiaAnulacionSri
{
    /** La anulación la pidió el sistema y el SRI la aceptó. */
    public static function aceptadaPorSistema(?int $idAnulacionSri, int $idEmpresa, string $modulo, int $idDocumento, string $claveAcceso): bool
    {
        if (!$idAnulacionSri) {
            return false;
        }
        $sol = (new SriAnulacionRepository())->getPorIdEmpresa($idAnulacionSri, $idEmpresa);
        return $sol !== null
            && $sol['modulo'] === $modulo
            && (int) $sol['id_documento'] === $idDocumento
            && $sol['clave_acceso'] === $claveAcceso
            && in_array($sol['estado'], ['enviada', 'anulada_sri'], true);
    }

    /**
     * Lanza Exception si el SRI todavía reporta el comprobante como AUTORIZADO.
     *
     * @param string $nombre p. ej. 'la nota de crédito' (para el mensaje)
     */
    public static function exigirNoAutorizada(array $cabecera, string $modulo, int $idDocumento, int $idEmpresa,
                                              ?int $idAnulacionSri, string $nombre): void
    {
        $claveAcceso = trim((string) ($cabecera['clave_acceso'] ?? ''));
        $estado = strtolower((string) ($cabecera['estado'] ?? ''));
        if (!in_array($estado, ['autorizado', 'autorizada'], true) || $claveAcceso === '') {
            return;
        }
        if (self::aceptadaPorSistema($idAnulacionSri, $idEmpresa, $modulo, $idDocumento, $claveAcceso)) {
            return;
        }
        $consulta = (new SriEnvioService())->verificarAutorizacion($claveAcceso, (string) ($cabecera['tipo_ambiente'] ?? '1'));
        if (strtoupper(trim((string) ($consulta['estado'] ?? ''))) !== 'AUTORIZADO') {
            return;
        }
        $vencio = PlazoAnulacionSri::vencido((string) ($cabecera['fecha_emision'] ?? ''));
        if ($vencio !== null) {
            throw new Exception(
                "No se puede anular: {$nombre} sigue AUTORIZADA en el SRI y el plazo para anularla allá venció el {$vencio} "
                . '(hasta el día 7 del mes siguiente a la emisión).'
            );
        }
        throw new Exception(
            "No se puede anular: {$nombre} sigue AUTORIZADA en el SRI. Anúlela primero en el SRI "
            . '(con el botón Anular, si la empresa tiene registrada la clave del SRI en Descargas SRI, o en el portal) y vuelva a intentarlo.'
        );
    }

    /** Reglas antes de ir al portal: no anulada y dentro del plazo del SRI. */
    public static function validarPlazo(array $cabecera, int $idEmpresa, string $nombre, string $nombreMayus): void
    {
        if ((int) ($cabecera['id_empresa'] ?? 0) !== $idEmpresa) {
            throw new Exception("{$nombreMayus} no encontrada.");
        }
        if (in_array(strtolower((string) ($cabecera['estado'] ?? '')), ['anulado', 'anulada'], true)) {
            throw new Exception("{$nombreMayus} ya está anulada.");
        }
        $vencio = PlazoAnulacionSri::vencido((string) ($cabecera['fecha_emision'] ?? ''));
        if ($vencio !== null) {
            throw new Exception("El plazo para anular {$nombre} en el SRI venció el {$vencio} (hasta el día 7 del mes siguiente a la emisión).");
        }
    }
}
