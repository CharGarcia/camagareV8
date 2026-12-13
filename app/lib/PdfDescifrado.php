<?php

declare(strict_types=1);

namespace App\lib;

/**
 * Quita la protección de un PDF que se abre SIN contraseña pero viene cifrado
 * (caso típico: estados de cuenta de bancos como el Pacífico, que protegen el
 * archivo contra edición/copia). El lector de texto (smalot/pdfparser) rechaza
 * esos archivos con "Secured pdf file are currently not supported".
 *
 * Soporta el manejador estándar con RC4 (/V 1 o 2, /R 2 o 3) y contraseña de
 * usuario vacía: se deriva la clave del archivo (algoritmo 2 de la norma PDF),
 * se comprueba contra /U y se descifra cada stream en el mismo lugar (RC4 no
 * cambia la longitud, así que las posiciones del xref siguen siendo válidas).
 * El resultado se lee con la opción "ignorar cifrado" del parser.
 *
 * No soporta AES ni archivos que piden contraseña para abrirse: en esos casos
 * lanza RuntimeException con un mensaje para el usuario.
 */
class PdfDescifrado
{
    private const RELLENO = "\x28\xBF\x4E\x5E\x4E\x75\x8A\x41\x64\x00\x4E\x56\xFF\xFA\x01\x08"
        . "\x2E\x2E\x00\xB6\xD0\x68\x3E\x80\x2F\x0C\xA9\xFE\x64\x53\x69\x7A";

    private const MSG_NO_SOPORTADO = 'El PDF viene protegido por el banco con un cifrado que el sistema no puede abrir. '
        . 'Ábralo y use "Imprimir → Microsoft Print to PDF" para obtener una copia sin protección, o descargue el extracto en Excel.';

    /** ¿El PDF declara cifrado en su trailer? */
    public static function estaCifrado(string $bytes): bool
    {
        return preg_match('/\/Encrypt\s+\d+\s+\d+\s+R/', $bytes) === 1;
    }

    /** Devuelve los bytes del PDF con los streams ya descifrados (el trailer conserva /Encrypt). */
    public static function descifrar(string $bytes): string
    {
        if (!preg_match('/\/Encrypt\s+(\d+)\s+(\d+)\s+R/', $bytes, $m)) {
            return $bytes;
        }
        $idEncrypt = (int) $m[1];

        if (!preg_match('/(?<!\d)' . $idEncrypt . '\s+' . (int) $m[2] . '\s+obj(.*?)endobj/s', $bytes, $mo)) {
            throw new \RuntimeException(self::MSG_NO_SOPORTADO);
        }
        $dic = $mo[1];

        $v = self::entero($dic, 'V') ?? 0;
        $r = self::entero($dic, 'R') ?? 0;
        $largoBits = self::entero($dic, 'Length') ?? 40;
        $p = self::entero($dic, 'P');
        $o = self::cadena($dic, 'O');
        $u = self::cadena($dic, 'U');
        $id0 = self::primerId($bytes);

        if (!str_contains($dic, '/Standard') || !in_array($v, [1, 2], true) || !in_array($r, [2, 3], true)
            || $p === null || $o === null || $u === null || $id0 === null) {
            throw new \RuntimeException(self::MSG_NO_SOPORTADO);
        }

        $n = $r === 2 ? 5 : max(5, min(16, intdiv($largoBits, 8)));
        $clave = self::claveArchivo($o, $p, $id0, $r, $n);

        if (!self::claveValida($clave, $u, $id0, $r)) {
            throw new \RuntimeException('El PDF está protegido con contraseña de apertura y el sistema no lo puede leer. '
                . 'Ábralo, imprímalo a PDF (Microsoft Print to PDF) y suba esa copia, o descargue el extracto en Excel.');
        }

        return self::descifrarStreams($bytes, $clave, $idEncrypt);
    }

    // ── Clave (algoritmos 2, 4 y 5 de la norma PDF 1.7) ─────────────────────

    private static function claveArchivo(string $o, int $p, string $id0, int $r, int $n): string
    {
        $hash = md5(self::RELLENO . substr(str_pad($o, 32, "\0"), 0, 32) . pack('V', $p & 0xFFFFFFFF) . $id0, true);
        if ($r >= 3) {
            for ($i = 0; $i < 50; $i++) {
                $hash = md5(substr($hash, 0, $n), true);
            }
        }
        return substr($hash, 0, $n);
    }

    private static function claveValida(string $clave, string $u, string $id0, int $r): bool
    {
        if ($r === 2) {
            return self::rc4($clave, self::RELLENO) === substr($u, 0, 32);
        }

        $valor = self::rc4($clave, md5(self::RELLENO . $id0, true));
        for ($i = 1; $i <= 19; $i++) {
            $claveI = '';
            for ($j = 0, $len = strlen($clave); $j < $len; $j++) {
                $claveI .= chr(ord($clave[$j]) ^ $i);
            }
            $valor = self::rc4($claveI, $valor);
        }
        return substr($valor, 0, 16) === substr($u, 0, 16);
    }

    // ── Recorrido de objetos ────────────────────────────────────────────────

    private static function descifrarStreams(string $bytes, string $clave, int $idEncrypt): string
    {
        $pos = 0;
        $total = strlen($bytes);

        while ($pos < $total && preg_match('/(?<![\d])(\d+)\s+(\d+)\s+obj\b/', $bytes, $m, PREG_OFFSET_CAPTURE, $pos)) {
            $num = (int) $m[1][0];
            $gen = (int) $m[2][0];
            $inicio = $m[0][1] + strlen($m[0][0]);

            $finObj = strpos($bytes, 'endobj', $inicio);
            if (!preg_match('/stream\r?\n/', $bytes, $ms, PREG_OFFSET_CAPTURE, $inicio)
                || ($finObj !== false && $ms[0][1] > $finObj)) {
                $pos = $finObj !== false ? $finObj + 6 : $total;
                continue;
            }

            $dic = substr($bytes, $inicio, $ms[0][1] - $inicio);
            $iniData = $ms[0][1] + strlen($ms[0][0]);
            $largo = self::largoStream($bytes, $dic, $iniData);
            if ($largo === null) {
                $pos = $iniData;
                continue;
            }

            // El xref en stream y el diccionario de cifrado nunca van cifrados.
            if ($num !== $idEncrypt && !preg_match('/\/Type\s*\/XRef\b/', $dic)) {
                $claveObj = substr(md5($clave . substr(pack('V', $num), 0, 3) . substr(pack('V', $gen), 0, 2), true), 0, min(strlen($clave) + 5, 16));
                $bytes = substr_replace($bytes, self::rc4($claveObj, substr($bytes, $iniData, $largo)), $iniData, $largo);
            }

            $pos = $iniData + $largo;
        }

        return $bytes;
    }

    private static function largoStream(string $bytes, string $dic, int $iniData): ?int
    {
        if (preg_match('/\/Length\s+(\d+)(?!\s+\d+\s+R)/', $dic, $m)) {
            $largo = (int) $m[1];
            $tras = substr($bytes, $iniData + $largo, 12);
            if (preg_match('/^\s*endstream/', $tras)) {
                return $largo;
            }
        }

        // Longitud indirecta (o que no calza): se toma hasta "endstream", sin el salto de línea previo.
        $fin = strpos($bytes, 'endstream', $iniData);
        if ($fin === false) {
            return null;
        }
        if ($fin > $iniData && $bytes[$fin - 1] === "\n") {
            $fin--;
            if ($fin > $iniData && $bytes[$fin - 1] === "\r") {
                $fin--;
            }
        } elseif ($fin > $iniData && $bytes[$fin - 1] === "\r") {
            $fin--;
        }
        return $fin - $iniData;
    }

    // ── Lectura del diccionario de cifrado ──────────────────────────────────

    private static function entero(string $dic, string $clave): ?int
    {
        return preg_match('/\/' . $clave . '\s+(-?\d+)/', $dic, $m) ? (int) $m[1] : null;
    }

    /** Cadena PDF literal "(...)" (con escapes) o hexadecimal "<...>". */
    private static function cadena(string $dic, string $clave): ?string
    {
        if (!preg_match('/\/' . $clave . '\s*([(<])/', $dic, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $i = $m[1][1];

        if ($dic[$i] === '<') {
            $fin = strpos($dic, '>', $i);
            if ($fin === false) {
                return null;
            }
            $hex = preg_replace('/[^0-9A-Fa-f]/', '', substr($dic, $i + 1, $fin - $i - 1)) ?? '';
            if (strlen($hex) % 2 === 1) {
                $hex .= '0';
            }
            return (string) hex2bin($hex);
        }

        $salida = '';
        $nivel = 0;
        for ($k = $i + 1, $len = strlen($dic); $k < $len; $k++) {
            $c = $dic[$k];
            if ($c === '\\') {
                $k++;
                $s = $dic[$k] ?? '';
                $mapa = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0C"];
                if (isset($mapa[$s])) {
                    $salida .= $mapa[$s];
                } elseif ($s >= '0' && $s <= '7') {
                    $oct = $s;
                    while (strlen($oct) < 3 && isset($dic[$k + 1]) && $dic[$k + 1] >= '0' && $dic[$k + 1] <= '7') {
                        $oct .= $dic[++$k];
                    }
                    $salida .= chr(octdec($oct) & 0xFF);
                } elseif ($s === "\r") {
                    if (($dic[$k + 1] ?? '') === "\n") {
                        $k++;
                    }
                } elseif ($s !== "\n") {
                    $salida .= $s;
                }
                continue;
            }
            if ($c === '(') {
                $nivel++;
            } elseif ($c === ')') {
                if ($nivel === 0) {
                    return $salida;
                }
                $nivel--;
            }
            $salida .= $c;
        }
        return null;
    }

    private static function primerId(string $bytes): ?string
    {
        if (!preg_match_all('/\/ID\s*\[\s*<([0-9A-Fa-f\s]+)>/', $bytes, $m)) {
            return null;
        }
        $hex = preg_replace('/\s+/', '', end($m[1])) ?? '';
        return $hex !== '' ? (string) hex2bin($hex) : null;
    }

    private static function rc4(string $clave, string $datos): string
    {
        $s = range(0, 255);
        $largoClave = strlen($clave);
        for ($i = 0, $j = 0; $i < 256; $i++) {
            $j = ($j + $s[$i] + ord($clave[$i % $largoClave])) & 0xFF;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
        }

        $salida = '';
        $i = $j = 0;
        for ($k = 0, $n = strlen($datos); $k < $n; $k++) {
            $i = ($i + 1) & 0xFF;
            $j = ($j + $s[$i]) & 0xFF;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
            $salida .= chr(ord($datos[$k]) ^ $s[($s[$i] + $s[$j]) & 0xFF]);
        }
        return $salida;
    }
}
