<?php

declare(strict_types=1);

namespace App\Services\Sri\Anulacion;

use App\Helpers\Correos;
use App\repositories\modulos\LiquidacionCompraRepository;
use App\Rules\modulos\LiquidacionCompraRules;
use App\Services\LogSistemaService;
use App\Services\modulos\LiquidacionCompraService;

/**
 * Liquidación de compra (código SRI 03) para la anulación en el SRI.
 *
 * El receptor del comprobante es el PROVEEDOR: su identificación y su correo salen del
 * XML autorizado (liquidaciones_cabecera.detalle_xml: identificacionProveedor y el campo
 * adicional «correo del proveedor») y, si faltan, de la ficha del proveedor. Del correo se
 * envía solo el primero. El SRI la anula directamente (sin aceptación del proveedor).
 */
final class LiquidacionCompraAnulable implements DocumentoAnulableSri
{
    private LiquidacionCompraRepository $repository;
    private LiquidacionCompraService $service;

    public function __construct(?LiquidacionCompraRepository $repository = null, ?LiquidacionCompraService $service = null)
    {
        $this->repository = $repository ?? new LiquidacionCompraRepository();
        $this->service = $service ?? new LiquidacionCompraService($this->repository, new LiquidacionCompraRules(), new LogSistemaService());
    }

    public function modulo(): string
    {
        return 'liquidacion_compra';
    }

    public function rutaModulo(): string
    {
        return 'modulos/liquidacion-compra';
    }

    public function datos(int $id, int $idEmpresa): ?array
    {
        $cab = $this->repository->getPorId($id); // l.* (incluye detalle_xml) + datos del proveedor
        if (!$cab || (int) $cab['id_empresa'] !== $idEmpresa) {
            return null;
        }
        $xml = XmlComprobanteSri::datos((string) ($cab['detalle_xml'] ?? ''));
        unset($cab['detalle_xml'], $cab['xml_autorizado']);

        $fechaAut = $cab['fecha_autorizacion'] ?? null;
        $fechaAut = $fechaAut ? substr((string) $fechaAut, 0, 10) : ($xml['fecha_autorizacion'] ?? null);

        return [
            'id'                      => $id,
            'estado'                  => (string) ($cab['estado'] ?? ''),
            'tipo_ambiente'           => (string) ($cab['tipo_ambiente'] ?? ''),
            'created_by'              => (int) ($cab['created_by'] ?? 0),
            'id_usuario'              => (int) ($cab['id_usuario'] ?? 0),
            'fecha_emision'           => (string) ($cab['fecha_emision'] ?? ''),
            'numero'                  => sprintf('%03d-%03d-%09d', (int) ($cab['establecimiento'] ?? 0), (int) ($cab['punto_emision'] ?? 0), (int) ($cab['secuencial'] ?? 0)),
            'clave_acceso'            => trim((string) ($cab['clave_acceso'] ?? '')),
            'tipo_comprobante'        => '03',
            'tipo_texto'              => 'Liquidación de compra de bienes y prestación de servicios', // texto exacto del portal
            'fecha_autorizacion'      => $fechaAut,
            'identificacion_receptor' => $xml['identificacion'] ?? trim((string) ($cab['proveedor_ruc'] ?? '')),
            'correo_receptor'         => Correos::primero($xml['correo'] ?? null) ?? Correos::primero($cab['proveedor_email'] ?? null),
            '_cabecera'               => $cab,
        ];
    }

    public function validar(array $datos, int $idEmpresa): void
    {
        $this->service->validarAnulableEnSri($datos['_cabecera'], $idEmpresa);
    }

    public function anularEnSistema(int $id, int $idEmpresa, int $idUsuario, int $idAnulacionSri): void
    {
        $this->service->anular($id, $idEmpresa, $idUsuario, $idAnulacionSri);
    }
}
