<?php
/**
 * Validaciones de la biblioteca global de normativa que cita el Asistente IA de Estados
 * Financieros (/config/normativa-ia, solo nivel 3). Diseño: docs/diseno/asistente-ajustes-eeff.md §6.
 */

declare(strict_types=1);

namespace App\Rules;

class NormativaIaRules
{
    /** Marco al que pertenece cada documento; los NIIF se filtran por el marco contable de la empresa. */
    public const MARCOS = [
        'NIIF_PYMES'     => 'NIIF para las PYMES',
        'NIIF_COMPLETAS' => 'NIIF completas / NIC',
        'TRIBUTARIO'     => 'Tributario (LORTI, Reglamento, SRI)',
        'SOCIETARIO'     => 'Societario (Ley de Compañías, Supercías)',
        'OTRO'           => 'Otro',
    ];

    public const MAX_PDF_BYTES = 25 * 1024 * 1024;
    public const MAX_TEXTO = 2000000;
    public const MIN_TEXTO = 200;

    /**
     * Datos de un documento nuevo. El texto llega pegado o del PDF (lo extrae el Service).
     * @return array{titulo:string,fuente:string,marco:string,version:?string,vigente_desde:string,vigente_hasta:?string,observaciones:?string}
     */
    public static function documento(array $in): array
    {
        $titulo = self::texto($in['titulo'] ?? '', 5, 300, 'El título');
        $fuente = self::texto($in['fuente'] ?? '', 2, 200, 'La fuente');
        $marco = strtoupper(trim((string) ($in['marco'] ?? '')));
        if (!isset(self::MARCOS[$marco])) {
            throw new \InvalidArgumentException('Elija el marco del documento.');
        }
        $version = trim((string) ($in['version'] ?? ''));
        if (mb_strlen($version) > 100) {
            throw new \InvalidArgumentException('La versión admite hasta 100 caracteres.');
        }
        $desde = self::fecha($in['vigente_desde'] ?? '', 'La fecha de vigencia desde');
        if ($desde === null) {
            throw new \InvalidArgumentException('Indique desde cuándo rige el documento.');
        }
        $hasta = self::fecha($in['vigente_hasta'] ?? '', 'La fecha de vigencia hasta');
        if ($hasta !== null && $hasta < $desde) {
            throw new \InvalidArgumentException('La vigencia «hasta» no puede ser anterior a «desde».');
        }
        $obs = trim((string) ($in['observaciones'] ?? ''));
        return [
            'titulo' => $titulo, 'fuente' => $fuente, 'marco' => $marco,
            'version' => $version !== '' ? $version : null,
            'vigente_desde' => $desde, 'vigente_hasta' => $hasta,
            'observaciones' => $obs !== '' ? mb_substr($obs, 0, 2000) : null,
        ];
    }

    /** Texto extraído o pegado: largo mínimo y máximo. */
    public static function contenido(string $texto): string
    {
        $t = trim(preg_replace('/[ \t]+/u', ' ', str_replace("\r", '', $texto)) ?? '');
        if (mb_strlen($t) < self::MIN_TEXTO) {
            throw new \InvalidArgumentException('El documento no tiene texto suficiente (mínimo ' . self::MIN_TEXTO
                . ' caracteres). Si es un PDF escaneado, pegue el texto.');
        }
        if (mb_strlen($t) > self::MAX_TEXTO) {
            throw new \InvalidArgumentException('El texto es demasiado largo: divídalo en varios documentos.');
        }
        return $t;
    }

    /** Archivo subido ($_FILES[...]): PDF real y de tamaño acotado. */
    public static function pdf(?array $f): ?string
    {
        if ($f === null || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            throw new \InvalidArgumentException('No se pudo recibir el archivo. Vuelva a intentarlo.');
        }
        if ((int) $f['size'] > self::MAX_PDF_BYTES) {
            throw new \InvalidArgumentException('El PDF supera los 25 MB.');
        }
        $cabecera = (string) file_get_contents((string) $f['tmp_name'], false, null, 0, 5);
        if ($cabecera !== '%PDF-') {
            throw new \InvalidArgumentException('El archivo no es un PDF.');
        }
        return (string) $f['tmp_name'];
    }

    private static function texto($v, int $min, int $max, string $campo): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
        $n = mb_strlen($t);
        if ($n < $min || $n > $max) {
            throw new \InvalidArgumentException("{$campo} debe tener entre {$min} y {$max} caracteres.");
        }
        return $t;
    }

    private static function fecha($v, string $campo): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $d = \DateTime::createFromFormat('!Y-m-d', $v);
        if (!$d || $d->format('Y-m-d') !== $v) {
            throw new \InvalidArgumentException("{$campo} no es válida.");
        }
        return $v;
    }
}
