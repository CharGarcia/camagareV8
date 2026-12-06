<?php

declare(strict_types=1);

namespace App\Rules\modulos;

/**
 * Qué archivo se acepta como foto/PDF del documento físico de una compra.
 * La extensión no basta: se comprueba el contenido real (firma del PDF o imagen válida).
 */
class CompraAdjuntoRules
{
    /** 10 MB por archivo: una foto de celular sin comprimir o un PDF escaneado de varias hojas. */
    public const MAX_BYTES = 10 * 1024 * 1024;

    /** Frente, reverso y alguna hoja más; más que esto ya no es «el documento». */
    public const MAX_ARCHIVOS = 10;

    /** extensión => tipo MIME que se guarda y con el que se sirve. */
    public const TIPOS = [
        'pdf'  => 'application/pdf',
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
    ];

    /**
     * Valida un elemento de $_FILES y devuelve [extensión, mime].
     *
     * @return array{0:string,1:string}
     */
    public static function validarArchivo(array $f): array
    {
        $nombre = (string) ($f['name'] ?? '');
        $error  = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new \InvalidArgumentException('«' . $nombre . '» supera el tamaño permitido por el servidor.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('No se pudo subir «' . $nombre . '». Intente nuevamente.');
        }
        $tamano = (int) ($f['size'] ?? 0);
        if ($tamano <= 0) {
            throw new \InvalidArgumentException('El archivo «' . $nombre . '» está vacío.');
        }
        if ($tamano > self::MAX_BYTES) {
            throw new \InvalidArgumentException('«' . $nombre . '» supera el máximo de ' . (self::MAX_BYTES / 1048576) . ' MB.');
        }

        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        if (!isset(self::TIPOS[$ext])) {
            throw new \InvalidArgumentException('«' . $nombre . '»: solo se aceptan fotos (JPG, PNG, WEBP) o PDF.');
        }

        $tmp = (string) ($f['tmp_name'] ?? '');
        if ($ext === 'pdf') {
            $cab = (string) @file_get_contents($tmp, false, null, 0, 5);
            if ($cab !== '%PDF-') {
                throw new \InvalidArgumentException('«' . $nombre . '» no es un PDF válido.');
            }
        } else {
            $info = @getimagesize($tmp);
            if ($info === false || !in_array($info['mime'] ?? '', ['image/jpeg', 'image/png', 'image/webp'], true)) {
                throw new \InvalidArgumentException('«' . $nombre . '» no es una imagen válida.');
            }
            // El MIME real manda (una .jpg que en verdad es PNG se sirve como PNG).
            return [$ext, (string) $info['mime']];
        }

        return [$ext, self::TIPOS[$ext]];
    }

    public static function validarCantidad(int $existentes, int $nuevos): void
    {
        if ($existentes + $nuevos > self::MAX_ARCHIVOS) {
            throw new \InvalidArgumentException('Una compra admite hasta ' . self::MAX_ARCHIVOS . ' archivos adjuntos.');
        }
    }

    /** La compra debe existir en la empresa. */
    public static function validarCompra(?array $compra): void
    {
        if ($compra === null) {
            throw new \InvalidArgumentException('La compra no existe o fue eliminada.');
        }
    }
}
