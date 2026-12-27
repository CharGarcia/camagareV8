<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\models\PermisoSubmodulo;
use App\repositories\modulos\MisFinanzasRepository;
use App\Services\EnvioDocumentosSRIService;

/**
 * Mis Finanzas: correo diario a quien lo activó y tiene algo que atender.
 *
 * Lo llama app/cron/cron_runner.php cada minuto; la columna mf_perfil.correo_ultimo limita a una
 * revisión por persona y día. El correo solo dice CUÁNTOS avisos hay: sale de un buzón de CaMaGaRe
 * que otras personas pueden leer, así que nunca lleva nombres, conceptos ni valores.
 */
class MisFinanzasAvisoService
{
    /** Hora desde la que se envía. */
    private const HORA_ENVIO = 6;

    private const RUTA = 'modulos/mis-finanzas';

    /** @return array{revisados:int, correos:int} */
    public function ejecutarSiCorresponde(?string $hoy = null, ?int $hora = null): array
    {
        $out  = ['revisados' => 0, 'correos' => 0];
        $repo = new MisFinanzasRepository();
        if (($hora ?? (int) date('G')) < self::HORA_ENVIO || !$repo->conRecordatorios()) {
            return $out;
        }
        $hoy ??= date('Y-m-d');
        foreach ($repo->apartarCorreosDelDia($hoy) as $p) {
            $out['revisados']++;
            try {
                $n = $this->puedeAbrir((int) $p['id_usuario'], (int) $p['nivel'])
                    ? MisFinanzasService::crear($hoy)->avisosHoy((int) $p['id_usuario']) : 0;
                if ($n > 0 && $this->enviar(trim((string) $p['mail']), trim((string) $p['nombre']), $n)) {
                    $out['correos']++;
                }
            } catch (\Throwable $e) {
                // Uno que falla no deja sin correo a los demás. Sin el mensaje: podría llevar datos privados.
                error_log('Mis Finanzas, correo diario: ' . get_class($e) . ' en ' . basename($e->getFile()) . ':' . $e->getLine());
            }
        }
        return $out;
    }

    /** Quien perdió el módulo no podría apagar el correo: se le deja de enviar. */
    private function puedeAbrir(int $idUsuario, int $nivel): bool
    {
        if ($nivel >= 3) {
            return true;
        }
        $m = new PermisoSubmodulo();
        return $m->tienePermisoEnAlgunaEmpresa($idUsuario, $m->getIdsSubmoduloPorRutaMvc(self::RUTA), 'r');
    }

    protected function enviar(string $correo, string $nombre, int $n): bool
    {
        $que  = $n === 1 ? '1 aviso' : $n . ' avisos';
        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#333;max-width:560px;">'
            . '<p>Hola' . ($nombre !== '' ? ' <b>' . htmlspecialchars($nombre, ENT_QUOTES) . '</b>' : '') . ':</p>'
            . "<p>Hoy tiene <b>{$que}</b> en <b>Mis Finanzas</b> de CaMaGaRe. Ingrese al sistema para ver el detalle.</p>"
            . '<p style="color:#888;font-size:12px;">Por privacidad, este correo no incluye nombres ni valores. Para dejar de recibirlo, apáguelo en Mis Finanzas, pestaña Recordatorios.</p></div>';
        return (new EnvioDocumentosSRIService())->enviarCorreoSistema($correo, $nombre, 'Tiene ' . $que . ' en Mis Finanzas', $html, 'CaMaGaRe');
    }
}
