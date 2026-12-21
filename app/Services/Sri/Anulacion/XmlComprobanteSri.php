<?php

declare(strict_types=1);

namespace App\Services\Sri\Anulacion;

use App\Helpers\Correos;

/**
 * Lee del XML autorizado los datos que pide el portal del SRI para anular: identificación
 * del receptor, correo (campo adicional) y fecha de autorización. Común a todos los
 * comprobantes (el portal exige que coincidan con lo «consignado en el comprobante»).
 *
 * Acepta las tres formas en que el sistema guarda el XML:
 *   <factura …> suelto | <autorizacion><comprobante> | <autorizaciones><autorizacion><comprobante>
 */
final class XmlComprobanteSri
{
    /** Raíz del comprobante → [nodo de información, etiqueta de la identificación del receptor]. */
    private const IDENTIFICACION = [
        'factura'              => ['infoFactura', 'identificacionComprador'],
        'liquidacionCompra'    => ['infoLiquidacionCompra', 'identificacionProveedor'],
        'notaCredito'          => ['infoNotaCredito', 'identificacionComprador'],
        'notaDebito'           => ['infoNotaDebito', 'identificacionComprador'],
        'comprobanteRetencion' => ['infoCompRetencion', 'identificacionSujetoRetenido'],
    ];

    /** Campos adicionales que el propio sistema escribe con el correo del receptor. */
    private const CORREO_PREFERIDO = ['correo del cliente', 'correo del proveedor'];

    /** @return array{identificacion?:string, correo?:string, fecha_autorizacion?:string} */
    public static function datos(string $xml): array
    {
        $xml = trim($xml);
        if ($xml === '') {
            return [];
        }
        $prev = libxml_use_internal_errors(true);
        try {
            $doc = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if ($doc === false) {
                return [];
            }
            $out = [];
            if ($doc->getName() === 'autorizaciones' && isset($doc->autorizacion)) {
                $doc = $doc->autorizacion[0];
            }
            if ($doc->getName() === 'autorizacion' || isset($doc->comprobante)) {
                $f = trim((string) ($doc->fechaAutorizacion ?? ''));
                if ($f !== '' && ($ts = strtotime($f)) !== false) {
                    $out['fecha_autorizacion'] = date('Y-m-d', $ts);
                }
                $interno = trim((string) ($doc->comprobante ?? ''));
                if ($interno === '') {
                    return $out;
                }
                $doc = simplexml_load_string($interno, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
                if ($doc === false) {
                    return $out;
                }
            }

            [$info, $etiqueta] = self::IDENTIFICACION[$doc->getName()] ?? [null, null];
            if ($info !== null) {
                $ident = trim((string) ($doc->{$info}->{$etiqueta} ?? ''));
                if ($ident !== '') {
                    $out['identificacion'] = $ident;
                }
            }

            // Correo: el campo que pone el sistema («Correo del cliente/proveedor») y, si
            // no está, cualquier campo adicional cuyo nombre hable de correo/email.
            $correo = null;
            foreach ($doc->infoAdicional->campoAdicional ?? [] as $ca) {
                $nombre = mb_strtolower(trim((string) ($ca['nombre'] ?? '')));
                $valor = trim((string) $ca);
                if (in_array($nombre, self::CORREO_PREFERIDO, true)) {
                    $correo = $valor;
                    break;
                }
                if ($correo === null && preg_match('/correo|e-?mail/u', $nombre) && Correos::primero($valor) !== null) {
                    $correo = $valor;
                }
            }
            if ($correo !== null && $correo !== '') {
                $out['correo'] = $correo;
            }
            return $out;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }
}
