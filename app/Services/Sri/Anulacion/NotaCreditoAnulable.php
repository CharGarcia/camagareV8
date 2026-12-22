<?php

declare(strict_types=1);

namespace App\Services\Sri\Anulacion;

use App\Helpers\Correos;
use App\repositories\modulos\NotaCreditoRepository;
use App\Rules\modulos\NotaCreditoRules;
use App\Services\LogSistemaService;
use App\Services\modulos\NotaCreditoService;

/**
 * Nota de crédito (código SRI 04) para la anulación en el SRI.
 *
 * El receptor es el CLIENTE: su identificación y su correo salen del XML autorizado
 * (infoNotaCredito/identificacionComprador y el campo adicional de correo) y, si faltan,
 * de la ficha del cliente. Del correo se envía solo el primero. El SRI espera que el
 * cliente acepte la anulación (pendiente_receptor): el seguimiento la completa después.
 */
final class NotaCreditoAnulable implements DocumentoAnulableSri
{
    private NotaCreditoRepository $repository;
    private NotaCreditoService $service;

    public function __construct(?NotaCreditoRepository $repository = null, ?NotaCreditoService $service = null)
    {
        $this->repository = $repository ?? new NotaCreditoRepository();
        $this->service = $service ?? new NotaCreditoService($this->repository, new NotaCreditoRules(), new LogSistemaService());
    }

    public function modulo(): string
    {
        return 'nota_credito';
    }

    public function rutaModulo(): string
    {
        return 'modulos/notas_credito';
    }

    public function datos(int $id, int $idEmpresa): ?array
    {
        $cab = $this->repository->getPorId($id); // nc.* (incluye detalle_xml) + datos del cliente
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
            'tipo_comprobante'        => '04',
            'tipo_texto'              => 'Notas de Crédito', // texto del portal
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
