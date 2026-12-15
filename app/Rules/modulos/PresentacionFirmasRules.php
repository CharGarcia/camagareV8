<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use InvalidArgumentException;

/**
 * Validaciones de las firmas electrónicas de la presentación anual (Presentación Supercias,
 * Fase 4): a quién pertenece un certificado, su vigencia, el archivo .p12 que sube un firmante
 * y el correo al que se envía el enlace.
 */
class PresentacionFirmasRules
{
    public const DOCUMENTOS = [
        'estados'           => 'Estados financieros y notas',
        'informe_gerencia'  => 'Informe de gerencia',
        'informe_comisario' => 'Informe del comisario',
        'acta_junta'        => 'Acta de la junta general',
        'nomina'            => 'Nómina de administradores y socios',
    ];

    /** Intentos fallidos (clave o certificado equivocado) permitidos por enlace. */
    public const MAX_INTENTOS = 8;

    /** Un .p12 pesa pocos KB; más de esto no es un certificado. */
    public const MAX_BYTES_P12 = 512 * 1024;

    /**
     * Identificación comparable con la del certificado: sin espacios ni guiones, en mayúsculas;
     * un RUC de persona natural (cédula + 001) se reduce a la cédula.
     */
    public function normalizarIdentificacion(?string $id): string
    {
        $id = strtoupper(preg_replace('/[\s.\-]+/', '', (string) $id) ?? '');
        if (preg_match('/^(\d{10})001$/', $id, $m)) {
            return $m[1];
        }
        return $id;
    }

    /**
     * El certificado debe estar vigente y traer la identificación del firmante (las CA del
     * Ecuador la ponen en el sujeto o en una extensión propia; se busca en el certificado
     * completo). Devuelve los datos que se guardan en la bitácora.
     *
     * @param \OpenSSLCertificate|string $cert
     * @return array{sujeto:string, emisor:string, serie:string, vence:string, nombre:string}
     */
    public function validarCertificado($cert, string $identificacion, string $quien): array
    {
        $p = openssl_x509_parse($cert);
        if (!$p) {
            throw new InvalidArgumentException('No se pudo leer el certificado.');
        }
        $ahora = time();
        if (($p['validTo_time_t'] ?? 0) < $ahora) {
            throw new InvalidArgumentException('El certificado de ' . $quien . ' está caducado (venció el '
                . date('d-m-Y', (int) $p['validTo_time_t']) . ').');
        }
        if (($p['validFrom_time_t'] ?? 0) > $ahora) {
            throw new InvalidArgumentException('El certificado de ' . $quien . ' todavía no está vigente.');
        }
        $id = $this->normalizarIdentificacion($identificacion);
        if ($id === '') {
            throw new InvalidArgumentException('Falta la identificación de ' . $quien . '.');
        }
        openssl_x509_export($cert, $pem);
        $der = base64_decode(preg_replace('/-----[^-]+-----|\s+/', '', (string) $pem)) ?: '';
        // La identificación debe aparecer completa dentro de algún texto del certificado (campos
        // del sujeto o extensiones de la entidad certificadora), sin otros dígitos pegados: evita
        // que una cédula coincida dentro de un número más largo. Se compara texto por texto y no
        // sobre los bytes crudos, donde el byte que sigue (p. ej. 0x30 = «0») rompería el límite.
        $patron = '/(?<![0-9A-Za-z])' . preg_quote($id, '/') . '(?![0-9A-Za-z])/';
        $encontrada = false;
        foreach (self::textosDer($der) as $t) {
            if (preg_match($patron, $t)) {
                $encontrada = true;
                break;
            }
        }
        if (!$encontrada) {
            throw new InvalidArgumentException('El certificado no pertenece a ' . $quien . ' (identificación ' . $id . '). '
                . 'Use la firma electrónica de esa persona.');
        }
        $s = $p['subject'] ?? [];
        $e = $p['issuer'] ?? [];
        $txt = static fn (array $a): string => implode(', ', array_map(
            static fn ($k, $v) => $k . '=' . (is_array($v) ? implode('/', $v) : $v), array_keys($a), $a));
        return [
            'sujeto' => mb_substr($txt($s), 0, 1000),
            'emisor' => mb_substr($txt($e), 0, 1000),
            'serie'  => mb_substr((string) ($p['serialNumberHex'] ?? $p['serialNumber'] ?? ''), 0, 100),
            'vence'  => date('Y-m-d H:i:s', (int) $p['validTo_time_t']),
            'nombre' => (string) (is_array($s['CN'] ?? null) ? implode(' ', $s['CN']) : ($s['CN'] ?? '')),
        ];
    }

    /**
     * Textos contenidos en un DER (cadenas ASN.1 y el contenido de OCTET STRING que no sea otra
     * estructura), recorriendo la estructura completa. Tolera DER mal formado: corta y devuelve
     * lo que alcanzó a leer.
     *
     * @return string[]
     */
    public static function textosDer(string $der, int $nivel = 0): array
    {
        $out = [];
        $i = 0;
        $n = strlen($der);
        while ($i + 2 <= $n && $nivel < 30) {
            $tag = ord($der[$i++]);
            $len = ord($der[$i++]);
            if ($len & 0x80) {
                $bytes = $len & 0x7F;
                if ($bytes < 1 || $bytes > 4 || $i + $bytes > $n) break;
                $len = 0;
                for ($k = 0; $k < $bytes; $k++) $len = ($len << 8) | ord($der[$i++]);
            }
            if ($i + $len > $n) break;
            $v = substr($der, $i, $len);
            $i += $len;
            if ($tag & 0x20) {                                  // construido: SEQUENCE, SET, [n]
                array_push($out, ...self::textosDer($v, $nivel + 1));
            } elseif (in_array($tag, [0x0C, 0x12, 0x13, 0x14, 0x16, 0x1A], true)) {
                $out[] = $v;                                    // UTF8, Numeric, Printable, T61, IA5, Visible
            } elseif ($tag === 0x1E) {                          // BMPString (UTF-16BE)
                $out[] = (string) @mb_convert_encoding($v, 'UTF-8', 'UTF-16BE');
            } elseif ($tag === 0x04 || $tag === 0x03) {         // OCTET / BIT STRING: puede envolver otra estructura
                $c = $tag === 0x03 ? substr($v, 1) : $v;
                $sub = $c !== '' && in_array(ord($c[0]), [0x30, 0x31, 0x0C, 0x13, 0x16, 0x04], true) ? self::textosDer($c, $nivel + 1) : [];
                $out = array_merge($out, $sub ?: [$c]);
            }
        }
        return $out;
    }

    /** Archivo .p12/.pfx subido desde el enlace: existe, pesa lo de un certificado y tiene clave. */
    public function validarArchivoP12(?array $file, string $clave): string
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('Seleccione el archivo de su firma electrónica (.p12 o .pfx).');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new InvalidArgumentException('No se pudo recibir el archivo. Intente de nuevo.');
        }
        $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['p12', 'pfx'], true)) {
            throw new InvalidArgumentException('El archivo debe ser .p12 o .pfx.');
        }
        if ((int) $file['size'] <= 0 || (int) $file['size'] > self::MAX_BYTES_P12) {
            throw new InvalidArgumentException('El archivo no parece una firma electrónica (tamaño no válido).');
        }
        if ($clave === '') {
            throw new InvalidArgumentException('Escriba la clave de su firma electrónica.');
        }
        return (string) $file['tmp_name'];
    }

    public function normalizarCorreo(?string $correo): ?string
    {
        $correo = trim((string) $correo);
        if ($correo === '') {
            return null;
        }
        if (mb_strlen($correo) > 150 || !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('El correo no es válido.');
        }
        return mb_strtolower($correo);
    }

    public function normalizarDocumento(string $doc): string
    {
        if (!isset(self::DOCUMENTOS[$doc])) {
            throw new InvalidArgumentException('El documento no es válido.');
        }
        return $doc;
    }
}
