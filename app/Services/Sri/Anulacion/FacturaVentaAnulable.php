<?php

declare(strict_types=1);

namespace App\Services\Sri\Anulacion;

use App\Helpers\Correos;
use App\repositories\modulos\FacturaVentaRepository;
use App\Rules\modulos\FacturaVentaRules;
use App\Services\LogSistemaService;
use App\Services\modulos\FacturaVentaService;

/**
 * Factura de venta para la anulación en el SRI (fase 1).
 *
 * El portal exige que los datos sean «iguales a la información consignada en el
 * comprobante electrónico», por eso la identificación y el correo se toman del XML
 * guardado en ventas_cabecera.detalle_xml y solo si falta, de la ficha del cliente.
 * Del correo se envía SOLO el primero (Correos::primero()).
 */
final class FacturaVentaAnulable implements DocumentoAnulableSri
{
    private FacturaVentaRepository $repository;
    private FacturaVentaService $service;

    public function __construct(?FacturaVentaRepository $repository = null, ?FacturaVentaService $service = null)
    {
        $this->repository = $repository ?? new FacturaVentaRepository();
        $this->service = $service ?? new FacturaVentaService($this->repository, new FacturaVentaRules(), new LogSistemaService());
    }

    public function modulo(): string
    {
        return 'factura_venta';
    }

    public function rutaModulo(): string
    {
        return 'modulos/factura-venta';
    }

    public function datos(int $id, int $idEmpresa): ?array
    {
        $cab = $this->repository->getPorId($id);
        if (!$cab || (int) $cab['id_empresa'] !== $idEmpresa) {
            return null;
        }
        $xml = self::datosDelXml((string) ($cab['detalle_xml'] ?? '')); // getPorId trae v.*
        unset($cab['detalle_xml']);

        $fechaAut = $cab['fecha_autorizacion'] ?? null;
        $fechaAut = $fechaAut ? substr((string) $fechaAut, 0, 10) : ($xml['fecha_autorizacion'] ?? null);

        return [
            'id'                      => $id,
            'estado'                  => (string) ($cab['estado'] ?? ''),
            'tipo_ambiente'           => (string) ($cab['tipo_ambiente'] ?? ''),
            'created_by'              => (int) ($cab['created_by'] ?? 0),
            'fecha_emision'           => (string) ($cab['fecha_emision'] ?? ''),
            'numero'                  => trim((string) ($cab['establecimiento'] ?? '') . '-' . ($cab['punto_emision'] ?? '') . '-' . ($cab['secuencial'] ?? ''), '-'),
            'clave_acceso'            => trim((string) ($cab['clave_acceso'] ?? '')),
            'tipo_comprobante'        => '01',
            'tipo_texto'              => 'Factura',
            'fecha_autorizacion'      => $fechaAut,
            'identificacion_receptor' => $xml['identificacion'] ?? trim((string) ($cab['cliente_ruc'] ?? '')),
            'correo_receptor'         => Correos::primero($xml['correo'] ?? null) ?? Correos::primero($cab['cliente_email'] ?? null),
            '_cabecera'               => $cab,
        ];
    }

    public function validar(array $datos, int $idEmpresa): void
    {
        $this->service->validarAnulableEnSri($datos['_cabecera'], $idEmpresa);
    }

    public function anularEnSistema(int $id, int $idEmpresa, int $idUsuario, int $idAnulacionSri): void
    {
        // esSuperAdmin=false: dentro de las reglas del SRI (ya validadas), sin excepción.
        $this->service->anular($id, $idEmpresa, $idUsuario, true, null, false, $idAnulacionSri);
    }

    /**
     * Identificación del comprador, correo (campo adicional) y fecha de autorización del
     * XML de la factura. Acepta el XML suelto o envuelto en <autorizacion><comprobante>.
     * Público y estático para probarlo sin base de datos.
     *
     * @return array{identificacion?:string, correo?:string, fecha_autorizacion?:string}
     */
    public static function datosDelXml(string $xml): array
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
            // Envoltura de autorización: fecha y el comprobante dentro (como texto).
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
            $ident = trim((string) ($doc->infoFactura->identificacionComprador ?? ''));
            if ($ident !== '') {
                $out['identificacion'] = $ident;
            }
            // Correo: el campo «Correo del cliente» que pone el sistema y, si no, cualquier
            // campo adicional cuyo nombre hable de correo/email.
            $correo = null;
            foreach ($doc->infoAdicional->campoAdicional ?? [] as $ca) {
                $nombre = mb_strtolower(trim((string) ($ca['nombre'] ?? '')));
                $valor = trim((string) $ca);
                if ($nombre === 'correo del cliente') {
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
