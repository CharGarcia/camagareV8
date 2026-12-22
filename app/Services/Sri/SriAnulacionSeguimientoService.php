<?php

declare(strict_types=1);

namespace App\Services\Sri;

use App\repositories\modulos\SriAnulacionRepository;

/**
 * Cron de la anulación en el SRI (app/cron/cron_runner.php). Cierra las solicitudes que
 * quedaron a medias. Nunca vuelve a enviar nada al portal: solo consulta el webservice
 * de autorización (sin captcha) y, si corresponde, anula en el sistema.
 *
 *   procesando > 10 min   la petición web murió: se trata como error_verificar
 *   error_verificar       si el SRI ya no la reporta AUTORIZADO → anulada → anular en el sistema;
 *                         si sigue AUTORIZADO pasadas 24 h → rechazada_sri («puede enviarla otra vez»)
 *   enviada / anulada_sri el SRI la aceptó: reintentar la anulación en el sistema
 *
 * Diseño: docs/diseno/anulacion-sri-fase1.md §7.5
 */
class SriAnulacionSeguimientoService
{
    public function __construct(
        private ?SriAnulacionRepository $repo = null,
        private ?SriAnulacionService $service = null,
    ) {
        $this->repo ??= new SriAnulacionRepository();
        $this->service ??= SriAnulacionService::crear();
    }

    /** @return array{revisadas:int, completadas:int, rechazadas:int, pendientes:int} */
    public function procesar(): array
    {
        $res = ['revisadas' => 0, 'completadas' => 0, 'rechazadas' => 0, 'pendientes' => 0];
        foreach ($this->repo->getParaSeguimiento() as $sol) {
            $res['revisadas']++;
            try {
                $estado = $this->revisar($sol);
            } catch (\Throwable $e) {
                error_log('[Anulación SRI] Seguimiento #' . $sol['id'] . ': ' . $e->getMessage());
                $estado = 'pendiente';
            }
            if ($estado === 'completada') {
                $res['completadas']++;
            } elseif ($estado === 'rechazada_sri') {
                $res['rechazadas']++;
            } else {
                $res['pendientes']++;
            }
        }
        return $res;
    }

    private function revisar(array $sol): string
    {
        $idSol = (int) $sol['id'];
        $idEmpresa = (int) $sol['id_empresa'];
        $idUsuario = (int) ($sol['created_by'] ?? 0); // la anulación se hace a nombre de quien la pidió
        $doc = SriAnulacionService::documento((string) $sol['modulo']);

        if (in_array($sol['estado'], ['enviada', 'anulada_sri'], true)) {
            return $this->service->completarSistema($doc, $sol, $idUsuario)['estado'];
        }

        // procesando abandonada o error_verificar: preguntar al webservice.
        // «no_vigente» incluye que el SRI ya no devuelva ninguna autorización para la clave (así
        // responde a veces con los anulados); aquí nadie lo mira, así que solo vale si la
        // solicitud llegó a enviarse.
        $vigencia = $this->service->vigenciaEnSri((string) $sol['clave_acceso']);

        if ($vigencia === 'no_vigente' && !empty($sol['enviado_at'])) {
            $this->service->cerrar($idSol, $idEmpresa, 'anulada_sri', ['confirmado_at' => 'NOW()',
                'mensaje_sistema' => 'Confirmado por el webservice del SRI: el comprobante ya no está autorizado.'], null);
            return $this->service->completarSistema($doc, $this->repo->getPorIdEmpresa($idSol, $idEmpresa), $idUsuario)['estado'];
        }

        $edadHoras = (time() - strtotime((string) ($sol['enviado_at'] ?? $sol['created_at']))) / 3600;
        if ($sol['estado'] === 'pendiente_receptor') {
            // El SRI da 5 días hábiles al receptor para aceptar; pasado eso (10 días corridos, con
            // margen) la solicitud quedó sin efecto y el comprobante sigue vigente.
            if ($edadHoras >= 240) {
                $this->service->cerrar($idSol, $idEmpresa, 'sin_efecto', ['mensaje_sistema' =>
                    'El receptor no aceptó la anulación en el plazo del SRI: el comprobante sigue AUTORIZADO. Puede pulsar Anular otra vez.'], null);
                return 'rechazada_sri';
            }
            $this->repo->tocar($idSol);
            return 'pendiente';
        }
        // Factura y liquidación se anulan en el acto: 15 min bastan para saber que no se registró.
        $horasTope = in_array((string) ($sol['tipo_comprobante'] ?? ''), ['01', '03'], true) ? 0.25 : 24;
        if ($vigencia === 'autorizado' && $edadHoras >= $horasTope) {
            $this->service->cerrar($idSol, $idEmpresa, 'rechazada_sri', ['mensaje_sistema' =>
                'Pasado el tiempo de espera, el SRI sigue reportando el comprobante como AUTORIZADO: la solicitud no se registró. Puede pulsar Anular otra vez.'], null);
            return 'rechazada_sri';
        }
        if ($sol['estado'] === 'procesando') {
            $this->service->cerrar($idSol, $idEmpresa, 'error_verificar', ['mensaje_sistema' =>
                'La petición se interrumpió mientras se enviaba al SRI. Se está verificando si el SRI la recibió.'], null);
        } else {
            $this->repo->tocar($idSol);
        }
        return 'pendiente';
    }
}
