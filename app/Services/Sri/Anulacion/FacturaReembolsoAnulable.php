<?php

declare(strict_types=1);

namespace App\Services\Sri\Anulacion;

use App\Helpers\Correos;
use App\repositories\modulos\FacturaReembolsoRepository;
use App\Rules\modulos\FacturaReembolsoRules;
use App\Services\LogSistemaService;
use App\Services\modulos\FacturaReembolsoService;

/**
 * Factura de reembolso (código SRI 01, factura con reembolso de gastos) para la anulación
 * en el SRI. En el portal es una «Factura».
 *
 * El receptor es el CLIENTE: su identificación y su correo salen del XML autorizado
 * (infoFactura/identificacionComprador y el campo adicional de correo) y, si faltan, de la
 * ficha del cliente. Del correo se envía solo el primero. El SRI la anula en el acto.
 */
final class FacturaReembolsoAnulable implements DocumentoAnulableSri
{
    private FacturaReembolsoRepository $repository;
    private FacturaReembolsoService $service;

    public function __construct(?FacturaReembolsoRepository $repository = null, ?FacturaReembolsoService $service = null)
    {
        $this->repository = $repository ?? new FacturaReembolsoRepository();
        $this->service = $service ?? new FacturaReembolsoService($this->repository, new FacturaReembolsoRules(), new LogSistemaService());
    }

    public function modulo(): string
    {
        return 'factura_reembolso';
    }

    public function rutaModulo(): string
    {
        return 'modulos/factura-reembolso';
    }

    public function datos(int $id, int $idEmpresa): ?array
    {
        $cab = $this->repository->getPorId($id); // fr.* (incluye detalle_xml) + datos del cliente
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
            'tipo_comprobante'        => '01',
            'tipo_texto'              => 'Factura', // texto del portal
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
        $this->service->anular($id, $idEmpresa, $idUsuario, $idAnulacionSri);
    }
}
