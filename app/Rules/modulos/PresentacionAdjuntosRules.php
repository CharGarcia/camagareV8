<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use InvalidArgumentException;

/**
 * Validaciones de los adjuntos de la presentación anual (Presentación Supercias, Fase 5):
 * solo PDF de verdad (por su contenido, no por lo que dice el navegador), con tamaño acotado.
 */
class PresentacionAdjuntosRules
{
    public const TIPOS = [
        'auditoria_externa' => 'Informe de auditoría externa',
        'otro'              => 'Otro anexo',
    ];

    public const MAX_BYTES = 20 * 1024 * 1024;

    /** @return array{tipo:string, descripcion:?string, tmp:string, nombre:string, tamano:int} */
    public function normalizar(array $in, ?array $file): array
    {
        $tipo = (string) ($in['tipo'] ?? '');
        if (!isset(self::TIPOS[$tipo])) {
            throw new InvalidArgumentException('Elija qué documento es.');
        }
        $desc = trim(preg_replace('/\s+/u', ' ', (string) ($in['descripcion'] ?? '')) ?? '');
        $desc = $desc !== '' ? mb_substr($desc, 0, 200) : null;
        if ($tipo === 'otro' && $desc === null) {
            throw new InvalidArgumentException('Escriba una descripción del anexo.');
        }
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('Seleccione el archivo PDF.');
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $file['size'] > self::MAX_BYTES) {
            throw new InvalidArgumentException('El archivo pasa de 20 MB.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new InvalidArgumentException('No se pudo recibir el archivo. Intente de nuevo.');
        }
        $this->exigirPdf((string) $file['tmp_name']);
        $nombre = trim(preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', basename((string) $file['name'])) ?? '');
        return ['tipo' => $tipo, 'descripcion' => $desc, 'tmp' => (string) $file['tmp_name'],
            'nombre' => mb_substr($nombre !== '' ? $nombre : 'documento.pdf', 0, 255), 'tamano' => (int) $file['size']];
    }

    /** El contenido debe ser un PDF (firma %PDF- y tipo detectado). */
    public function exigirPdf(string $ruta): void
    {
        $ini = (string) @file_get_contents($ruta, false, null, 0, 1024);
        $mime = function_exists('mime_content_type') ? (string) @mime_content_type($ruta) : 'application/pdf';
        if (!str_contains($ini, '%PDF-') || !in_array($mime, ['application/pdf', 'application/x-pdf'], true)) {
            throw new InvalidArgumentException('El archivo debe ser un PDF.');
        }
    }
}
