<?php

declare(strict_types=1);

namespace App\Services\Sri\Anulacion;

use App\Helpers\Correos;
use App\repositories\modulos\RetencionCompraRepository;
use App\Rules\modulos\RetencionCompraRules;
use App\Services\LogSistemaService;
use App\Services\modulos\RetencionCompraService;

/**
 * Comprobante de retención de compra (código SRI 07) para la anulación en el SRI.
 *
 * El receptor es el PROVEEDOR (sujeto retenido): su identificación y su correo salen del
 * XML autorizado (infoCompRetencion/identificacionSujetoRetenido y el campo adicional de
 * correo) y, si faltan, de la ficha del proveedor. Del correo se envía solo el primero.
 * El SRI espera que el proveedor acepte la anulación (pendiente_receptor): el seguimiento
 * la completa después. Estado propio del módulo: «autorizada» / «anulada».
 */
final class RetencionCompraAnulable implements DocumentoAnulableSri
{
    private RetencionCompraRepository $repository;
    private RetencionCompraService $service;

    public function __construct(?RetencionCompraRepository $repository = null, ?RetencionCompraService $service = null)
    {
        $this->repository = $repository ?? new RetencionCompraRepository();
        $this->service = $service ?? new RetencionCompraService($this->repository, new RetencionCompraRules(), new LogSistemaService());
    }

    public function modulo(): string
    {
        return 'retencion_compra';
    }

    public function rutaModulo(): string
    {
        return 'modulos/retenciones_compras';
    }

    public function datos(int $id, int $idEmpresa): ?array
    {
        $cab = $this->repository->getPorId($id, $idEmpresa); // r.* (incluye detalle_xml) + datos del proveedor
        if (!$cab || (int) $cab['id_empresa'] !== $idEmpresa) {
            return null;
        }
        $xml = XmlComprobanteSri::datos((string) ($cab['detalle_xml'] ?: ($cab['xml_autorizado'] ?? '')));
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
            'tipo_comprobante'        => '07',
            'tipo_texto'              => 'Comprobante de Retención', // texto del portal
            'fecha_autorizacion'      => $fechaAut,
            'identificacion_receptor' => $xml['identificacion'] ?? trim((string) ($cab['proveedor_identificacion'] ?? '')),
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
        // Dentro del plazo (ya validado): sin excepción de superadmin.
        $this->service->anular($id, $idEmpresa, $idUsuario, null, false, $idAnulacionSri);
    }
}
