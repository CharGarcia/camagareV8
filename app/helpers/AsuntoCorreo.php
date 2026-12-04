<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Asunto del correo de los comprobantes electrónicos (Empresa > Configuración Correo).
 *
 * El asunto que escribe la empresa puede llevar etiquetas entre llaves —p. ej.
 * "{ruc} {tipo_documento} {numero}"— que se reemplazan con los datos de cada
 * comprobante al momento de enviarlo. Un asunto sin etiquetas sale tal cual,
 * igual que siempre.
 *
 * ETIQUETAS es la única fuente: de aquí sale lo que ofrece la pantalla y lo
 * que se reemplaza al enviar.
 */
final class AsuntoCorreo
{
    public const POR_DEFECTO = 'Comprobante Electrónico Autorizado';

    /** Largo de empresa_correo.asunto_correo; también evita asuntos desmedidos. */
    public const LARGO_MAXIMO = 255;

    /** etiqueta => [descripción para la pantalla, ejemplo]. */
    public const ETIQUETAS = [
        'tipo_documento' => ['Tipo de documento', 'Factura'],
        'numero'         => ['Número del comprobante', '001-001-000000123'],
        'numero_sin_guiones' => ['Número del comprobante, todo junto y sin guiones', '001001000000123'],
        'ruc'            => ['RUC de la empresa que emite', '1790012345001'],
        'empresa'        => ['Nombre de la empresa que emite', 'Mi Empresa S.A.'],
        'cliente'        => ['Nombre del cliente o proveedor que recibe', 'Juan Pérez'],
        'ruc_cliente'    => ['RUC o cédula del cliente o proveedor que recibe', '1712345678001'],
        'fecha'          => ['Fecha de emisión', '04-12-2026'],
        'total'          => ['Valor total', '115.00'],
        'clave_acceso'   => ['Clave de acceso / autorización', '0412202601179001234500120010010000001231234567811'],
    ];

    /**
     * Reemplaza las etiquetas de la plantilla con los valores del comprobante.
     *
     * - Las etiquetas no distinguen mayúsculas: {RUC} = {ruc}.
     * - Una etiqueta que no existe se deja como está, para que se note el error al recibir el correo.
     * - Una etiqueta conocida sin dato (p. ej. {total} en una guía de remisión) queda vacía.
     * - Plantilla vacía, o resultado vacío, devuelve el asunto por defecto.
     *
     * @param array<string,string> $valores etiqueta => valor
     */
    public static function armar(?string $plantilla, array $valores): string
    {
        $plantilla = trim((string) $plantilla);
        if ($plantilla === '') {
            return self::POR_DEFECTO;
        }

        $huboVacia = false;
        $asunto = preg_replace_callback(
            '/\{\s*([a-zA-Z_]+)\s*\}/',
            static function (array $m) use ($valores, &$huboVacia): string {
                $clave = strtolower($m[1]);
                if (!isset(self::ETIQUETAS[$clave])) {
                    return $m[0];
                }
                // Sin saltos de línea: el valor viene del documento y va a una cabecera del correo.
                $valor = trim((string) preg_replace('/\s+/u', ' ', (string) ($valores[$clave] ?? '')));
                if ($valor === '') {
                    $huboVacia = true;
                }
                return $valor;
            },
            $plantilla
        ) ?? $plantilla;

        // Un asunto es una sola línea, sin espacios repetidos.
        $asunto = trim((string) preg_replace('/\s+/u', ' ', $asunto));
        // Separadores que quedaron colgando porque una etiqueta salió vacía
        // (solo en ese caso: un asunto fijo no se toca).
        if ($huboVacia) {
            $asunto = (string) preg_replace('/^[\s\-–—|\/,;:]+|[\s\-–—|\/,;:]+$/u', '', $asunto);
        }

        if ($asunto === '') {
            return self::POR_DEFECTO;
        }

        return mb_strlen($asunto) > self::LARGO_MAXIMO
            ? mb_substr($asunto, 0, self::LARGO_MAXIMO)
            : $asunto;
    }

    /** Asunto de muestra con los ejemplos del catálogo (para la vista previa en pantalla). */
    public static function ejemplos(): array
    {
        return array_map(static fn(array $e): string => $e[1], self::ETIQUETAS);
    }
}
