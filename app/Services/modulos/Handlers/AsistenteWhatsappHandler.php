<?php
declare(strict_types=1);

namespace App\Services\modulos\Handlers;

use App\Services\modulos\AsistenteProgramadosService;

/**
 * Automatizaciones → «Asistente WhatsApp» (fase 4 del asistente,
 * docs/diseno/asistente-whatsapp.md). El reporte se envía a quien creó la automatización
 * ($idUsuario = created_by), con sus permisos.
 */
class AsistenteWhatsappHandler extends BaseHandler
{
    public function ejecutar(int $idEmpresa, ?int $idEstablecimiento, int $idUsuario, array $parametros): array
    {
        return match ($this->accion) {
            'enviar_reporte' => AsistenteProgramadosService::crear()->enviarReporte($idEmpresa, $idUsuario, $parametros),
            default => throw new \RuntimeException("Acción '{$this->accion}' no implementada en AsistenteWhatsappHandler."),
        };
    }
}
