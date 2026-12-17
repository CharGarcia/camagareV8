<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Services\PlantillasPdfRendererService;

/**
 * PDF (RIDE) del comprobante consultado en Descargas SRI › «Por Clave de Acceso».
 *
 * Se arma EXCLUSIVAMENTE desde el XML autorizado que devolvió el SRI (el que quedó en
 * la sesión al consultar), sin registrar nada, con los formatos que ya usa el sistema
 * para documentos recibidos:
 *  - Factura, liquidación de compra, nota de crédito y nota de débito: el formato del
 *    PDF de Compras (ComprasPdfService, o la plantilla «compras» de la empresa si tiene
 *    una activa), igual que ComprasController::exportarPdfAjax().
 *  - Comprobante de retención: el RIDE de retenciones desde XML (RetencionVentaPdfService).
 * La guía de remisión no tiene formato desde XML: no se ofrece.
 */
class DescargaSriClavePdfService
{
    /** Tipos de comprobante (codDoc) con PDF disponible. */
    public const TIPOS_CON_PDF = ['01', '03', '04', '05', '07'];

    /**
     * @return array{bytes: string, nombre: string}
     * @throws \RuntimeException si el XML no es válido o el tipo no tiene formato.
     */
    public function generar(string $xml, int $idEmpresa): array
    {
        $codDoc = self::codDoc($xml);
        if (!in_array($codDoc, self::TIPOS_CON_PDF, true)) {
            throw new \RuntimeException('Este tipo de comprobante no tiene formato PDF disponible.');
        }

        if ($codDoc === '07') {
            $bytes = (new RetencionVentaPdfService())->generarBytesDesdeXml($xml);
            return ['bytes' => $bytes, 'nombre' => 'Retencion_' . $this->numero($xml) . '.pdf'];
        }

        $parsed   = (new ComprasService())->parsearComprobanteXml($xml);
        $cabecera = $parsed['cabecera'];
        // Adquirente (receptor) tomado del XML, como en el PDF de Compras.
        $empresa = [
            'nombre'        => $parsed['comprador']['nombre'],
            'ruc'           => $parsed['comprador']['ruc'],
            'direccion'     => $parsed['comprador']['direccion'],
            'tipo_ambiente' => $cabecera['tipo_ambiente'] ?? '1',
        ];

        $renderer  = new PlantillasPdfRendererService();
        $plantilla = $renderer->getPlantillaActiva($idEmpresa, 'compras');
        $bytes = $plantilla
            ? $renderer->generar($plantilla, $cabecera, $parsed['detalles'], $parsed['pagos'], $parsed['infoAdicional'], $empresa, 'S')
            : (new ComprasPdfService())->generarBytes($cabecera, $parsed['detalles'], $parsed['pagos'], $parsed['infoAdicional'], $empresa);

        return ['bytes' => (string) $bytes, 'nombre' => 'Comprobante_' . $this->numero($xml) . '.pdf'];
    }

    /** codDoc del comprobante (con o sin el sobre <autorizacion>); '' si no se encuentra. */
    public static function codDoc(string $xml): string
    {
        return preg_match('#<codDoc>\s*(\d{2})\s*</codDoc>#', self::comprobante($xml), $m) ? $m[1] : '';
    }

    private function numero(string $xml): string
    {
        $c = self::comprobante($xml);
        $v = static fn (string $tag): string => preg_match('#<' . $tag . '>\s*([^<]*?)\s*</' . $tag . '>#', $c, $m) ? $m[1] : '';
        $num = trim($v('estab') . '-' . $v('ptoEmi') . '-' . $v('secuencial'), '-');
        return $num !== '' ? $num : 'documento';
    }

    /** El comprobante sin el sobre: el CDATA viene escapado o no según el emisor. */
    private static function comprobante(string $xml): string
    {
        if (preg_match('/<comprobante>\s*<!\[CDATA\[(.*?)\]\]>\s*<\/comprobante>/s', $xml, $m)) {
            return $m[1];
        }
        if (preg_match('/<comprobante>(.*?)<\/comprobante>/s', $xml, $m)) {
            return htmlspecialchars_decode($m[1]);
        }
        return $xml;
    }
}
