<?php

declare(strict_types=1);

namespace App\Rules;

use App\Helpers\Correos;
use Exception;

/**
 * Reglas comunes de la anulación en el SRI desde el sistema (cualquier módulo).
 * Las propias de cada documento (plazo, consumidor final, NC vigentes, período)
 * las aplica su adaptador (App\Services\Sri\Anulacion\DocumentoAnulableSri).
 * Diseño: docs/diseno/anulacion-sri-fase1.md §5
 */
class SriAnulacionRules
{
    /** ¿El documento debe anularse en el SRI? (autorizado, con clave y de PRODUCCIÓN) */
    public function requiereSri(array $datos): bool
    {
        return in_array(strtolower($datos['estado'] ?? ''), ['autorizado', 'autorizada'], true) // retenciones: «autorizada»
            && preg_match('/^\d{49}$/', (string) ($datos['clave_acceso'] ?? '')) === 1
            && (string) ($datos['tipo_ambiente'] ?? '') === '2';
    }

    /** Lo que el portal exige que esté completo antes de abrirlo. */
    public function validarDatosSolicitud(array $datos): void
    {
        if (preg_match('/^\d{49}$/', (string) ($datos['clave_acceso'] ?? '')) !== 1) {
            throw new Exception('La clave de acceso del comprobante no es válida (49 dígitos).');
        }
        if (empty($datos['fecha_autorizacion']) || strtotime((string) $datos['fecha_autorizacion']) === false) {
            throw new Exception('El comprobante no tiene fecha de autorización; no se puede pedir la anulación al SRI.');
        }
        if (trim((string) ($datos['identificacion_receptor'] ?? '')) === '') {
            throw new Exception('El comprobante no tiene la identificación del receptor.');
        }
        if (Correos::primero($datos['correo_receptor'] ?? null) === null) {
            throw new Exception('Falta el correo del receptor: el SRI lo exige para pedir la anulación.');
        }
    }

    /** Las credenciales del SRI de la empresa deben existir y no estar bloqueadas. */
    public function credencialesUsables(?array $config): bool
    {
        return $config !== null
            && trim((string) ($config['sri_usuario'] ?? '')) !== ''
            && trim((string) ($config['sri_clave'] ?? '')) !== ''
            && !\App\Helpers\Booleano::es($config['login_bloqueado'] ?? false);
    }
}
