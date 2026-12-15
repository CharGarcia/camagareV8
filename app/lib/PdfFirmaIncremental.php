<?php

declare(strict_types=1);

namespace App\lib;

use RuntimeException;

/**
 * Firma electrónica de un PDF por actualización incremental (PAdES básico,
 * adbe.pkcs7.detached): agrega al final del archivo un campo de firma (invisible, o con un
 * sello visible en la página y el recuadro que se indiquen), su
 * diccionario de firma (CMS/PKCS#7 desprendido, SHA-256) y una nueva tabla xref, sin tocar
 * los bytes anteriores. Así un PDF puede recibir varias firmas, una tras otra, y cada firma
 * anterior sigue siendo válida (cubre la versión del archivo que existía cuando se firmó).
 *
 * Soporta PDF con tablas xref clásicas (las que generan TCPDF y esta misma clase). Un PDF
 * con xref en streams o con objetos comprimidos se rechaza con un mensaje claro.
 *
 *   $firmado = (new PdfFirmaIncremental())->firmar($pdf, $cert, $clave, $cadena, ['nombre' => …, 'razon' => …]);
 *   $firmas  = PdfFirmaIncremental::verificar($firmado);   // lista de firmas con su validez
 */
class PdfFirmaIncremental
{
    /** Espacio reservado para la firma CMS (en bytes; se escribe en hexadecimal). */
    private const TAMANO_FIRMA = 16384;

    /**
     * @param \OpenSSLCertificate|string $certificado
     * @param \OpenSSLAsymmetricKey|string $clavePrivada
     * @param list<\OpenSSLCertificate|string> $cadena certificados intermedios (opcional)
     * @param array{nombre?:string, razon?:string, lugar?:string, campo?:string, visible?:?array} $info
     *        visible: sello en la página: ['pagina' => n (desde 1), 'rect' => [x1, y1, x2, y2] en puntos,
     *        'lineas' => [[texto, negrita], …]]. Sin él, la firma es invisible.
     */
    public function firmar(string $pdf, $certificado, $clavePrivada, array $cadena = [], array $info = []): string
    {
        if (!str_starts_with($pdf, '%PDF-')) {
            throw new RuntimeException('El archivo no es un PDF.');
        }
        $xref = $this->leerXref($pdf);
        $trailer = $xref['trailer'];
        $raiz = $this->ref($trailer['Root'] ?? '');
        if ($raiz === null) {
            throw new RuntimeException('El PDF no tiene catálogo (/Root).');
        }

        $catalogo = $this->dict($this->objeto($pdf, $xref['offsets'], $raiz[0]));
        $visible = !empty($info['visible']['rect']) && count($info['visible']['rect']) === 4 ? $info['visible'] : null;
        $pagina = $this->pagina($pdf, $xref['offsets'], $catalogo, $visible ? max(1, (int) ($info['visible']['pagina'] ?? 1)) : 1);
        $paginaDict = $this->dict($this->objeto($pdf, $xref['offsets'], $pagina));

        $siguiente = (int) ($trailer['Size'] ?? 0);
        $nSig = $siguiente++;
        $nCampo = $siguiente++;
        $nForm = $siguiente++;
        [$nAp, $nF1, $nF2] = $visible ? [$siguiente++, $siguiente++, $siguiente++] : [0, 0, 0];
        $nuevoSize = $siguiente;

        // Campos de firma ya existentes (de firmas anteriores)
        $campos = [];
        $nombresUsados = [];
        if (isset($catalogo['AcroForm'])) {
            $af = $catalogo['AcroForm'];
            $afRef = $this->ref($af);
            $afDict = $this->dict($afRef ? $this->objeto($pdf, $xref['offsets'], $afRef[0]) : $af);
            if (isset($afDict['Fields'])) {
                $f = $afDict['Fields'];
                $fRef = $this->ref($f);
                $arr = $fRef ? $this->objeto($pdf, $xref['offsets'], $fRef[0]) : $f;
                $campos = $this->refs($arr);
            }
            foreach ($campos as $c) {
                $cd = $this->dict($this->objeto($pdf, $xref['offsets'], $c));
                if (isset($cd['T'])) $nombresUsados[] = $cd['T'];
            }
        }
        $nombreCampo = $info['campo'] ?? ('Firma' . (count($campos) + 1));

        // Anotaciones de la página del campo + el nuevo campo
        $anotaciones = [];
        $annotsRef = null;
        if (isset($paginaDict['Annots'])) {
            $annotsRef = $this->ref($paginaDict['Annots']);
            $anotaciones = $this->refs($annotsRef ? $this->objeto($pdf, $xref['offsets'], $annotsRef[0]) : $paginaDict['Annots']);
        }
        $anotaciones[] = $nCampo;

        $objetos = [];
        $fecha = $this->fechaPdf(time());
        $byteRangeVacio = '/ByteRange [0 ' . str_repeat(' ', 10) . ' ' . str_repeat(' ', 10) . ' ' . str_repeat(' ', 10) . ']';
        $objetos[$nSig] = '<< /Type /Sig /Filter /Adobe.PPKLite /SubFilter /adbe.pkcs7.detached '
            . $byteRangeVacio
            . ' /Contents <' . str_repeat('0', self::TAMANO_FIRMA * 2) . '>'
            . ' /M (' . $fecha . ')'
            . (!empty($info['nombre']) ? ' /Name ' . $this->texto($info['nombre']) : '')
            . (!empty($info['razon']) ? ' /Reason ' . $this->texto($info['razon']) : '')
            . (!empty($info['lugar']) ? ' /Location ' . $this->texto($info['lugar']) : '')
            . ' >>';
        if ($visible) {
            [$x1, $y1, $x2, $y2] = array_map(static fn ($v): float => round((float) $v, 2), $visible['rect']);
            $objetos[$nF1] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
            $objetos[$nF2] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
            $flujo = $this->apariencia($x2 - $x1, $y2 - $y1, $visible['lineas'] ?? []);
            $objetos[$nAp] = '<< /Type /XObject /Subtype /Form /BBox [0 0 ' . ($x2 - $x1) . ' ' . ($y2 - $y1) . ']'
                . ' /Resources << /Font << /F1 ' . $nF1 . ' 0 R /F2 ' . $nF2 . ' 0 R >> >> /Length ' . strlen($flujo) . " >>\nstream\n" . $flujo . "\nendstream";
            $objetos[$nCampo] = '<< /Type /Annot /Subtype /Widget /FT /Sig /Rect [' . "$x1 $y1 $x2 $y2" . '] /F 4 /T ' . $this->texto($nombreCampo)
                . ' /V ' . $nSig . ' 0 R /P ' . $pagina . ' 0 R /AP << /N ' . $nAp . ' 0 R >> >>';
        } else {
            $objetos[$nCampo] = '<< /Type /Annot /Subtype /Widget /FT /Sig /Rect [0 0 0 0] /F 132 /T ' . $this->texto($nombreCampo)
                . ' /V ' . $nSig . ' 0 R /P ' . $pagina . ' 0 R >>';
        }
        $objetos[$nForm] = '<< /Fields [' . implode(' ', array_map(static fn (int $n): string => $n . ' 0 R', array_merge($campos, [$nCampo]))) . '] /SigFlags 3 >>';

        $refsAnnots = '[' . implode(' ', array_map(static fn (int $n): string => $n . ' 0 R', $anotaciones)) . ']';
        if ($annotsRef) {
            $objetos[$annotsRef[0]] = $refsAnnots;
        } else {
            $paginaDict['Annots'] = $refsAnnots;
            $objetos[$pagina] = $this->armarDict($paginaDict);
        }
        $catalogo['AcroForm'] = $nForm . ' 0 R';
        $objetos[$raiz[0]] = $this->armarDict($catalogo);

        // Actualización incremental: objetos + xref + trailer
        $salida = $pdf;
        if (!str_ends_with($salida, "\n")) {
            $salida .= "\n";
        }
        $offsets = [];
        ksort($objetos);
        foreach ($objetos as $num => $cuerpo) {
            $offsets[$num] = strlen($salida);
            $salida .= $num . " 0 obj\n" . $cuerpo . "\nendobj\n";
        }
        $inicioXref = strlen($salida);
        $salida .= "xref\n";
        foreach ($offsets as $num => $off) {
            $salida .= $num . " 1\n" . sprintf('%010d 00000 n', $off) . " \n";
        }
        $nuevoTrailer = ['Size' => (string) $nuevoSize, 'Root' => $trailer['Root']];
        foreach (['Info', 'ID'] as $k) {
            if (isset($trailer[$k])) $nuevoTrailer[$k] = $trailer[$k];
        }
        $nuevoTrailer['Prev'] = (string) $xref['inicio'];
        $salida .= "trailer\n" . $this->armarDict($nuevoTrailer) . "\nstartxref\n" . $inicioXref . "\n%%EOF\n";

        // ByteRange: todo el archivo menos el hueco de /Contents
        $posSig = $offsets[$nSig];
        $a = strpos($salida, '/Contents <', $posSig) + strlen('/Contents ');
        $b = $a + self::TAMANO_FIRMA * 2 + 2;
        $total = strlen($salida);
        $br = '/ByteRange [0 ' . str_pad((string) $a, 10) . ' ' . str_pad((string) $b, 10) . ' ' . str_pad((string) ($total - $b), 10) . ']';
        $posBr = strpos($salida, $byteRangeVacio, $posSig);
        $salida = substr_replace($salida, $br, $posBr, strlen($byteRangeVacio));

        $datos = substr($salida, 0, $a) . substr($salida, $b);
        $cms = $this->firmarCms($datos, $certificado, $clavePrivada, $cadena);
        $hex = bin2hex($cms);
        if (strlen($hex) > self::TAMANO_FIRMA * 2) {
            throw new RuntimeException('La firma no cabe en el espacio reservado del PDF.');
        }
        $salida = substr_replace($salida, str_pad($hex, self::TAMANO_FIRMA * 2, '0'), $a + 1, self::TAMANO_FIRMA * 2);

        // Comprobación inmediata: la firma recién hecha debe validar.
        $ultima = self::verificar($salida);
        $ultima = end($ultima);
        if (!$ultima || !$ultima['valida'] || !$ultima['cubre_hasta_el_final']) {
            throw new RuntimeException('La firma generada no pasó la verificación. No se guardó.');
        }
        return $salida;
    }

    /**
     * Firmas del PDF, en orden: certificado del firmante, si la firma corresponde al contenido
     * que cubre y si cubre el archivo hasta el final (la última siempre debe hacerlo).
     *
     * @return list<array{valida:bool, cubre_hasta_el_final:bool, fin:int, sujeto:array, emisor:array, serie:string, desde:int, hasta:int, der:string}>
     */
    public static function verificar(string $pdf): array
    {
        $out = [];
        if (!preg_match_all('#/ByteRange\s*\[\s*(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*\]#', $pdf, $m, PREG_SET_ORDER)) {
            return [];
        }
        foreach ($m as $br) {
            [$o1, $l1, $o2, $l2] = [(int) $br[1], (int) $br[2], (int) $br[3], (int) $br[4]];
            if ($o1 !== 0 || $o2 < $l1 || $o2 + $l2 > strlen($pdf)) {
                continue;
            }
            $hex = substr($pdf, $l1 + 1, $o2 - $l1 - 2);
            $hex = rtrim($hex, '0');
            if (strlen($hex) % 2) $hex .= '0';
            $der = (string) hex2bin($hex);
            $datos = substr($pdf, 0, $l1) . substr($pdf, $o2, $l2);
            $r = self::verificarCms($der, $datos);
            $r['cubre_hasta_el_final'] = $o2 + $l2 === strlen(rtrim($pdf, "\r\n")) || $o2 + $l2 === strlen($pdf);
            $r['fin'] = $o2 + $l2;
            $out[] = $r;
        }
        return $out;
    }

    // ─── Firma y verificación CMS ─────────────────────────────────────────

    private function firmarCms(string $datos, $cert, $clave, array $cadena): string
    {
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cmgfirma_' . bin2hex(random_bytes(8));
        $in = $tmp . '.dat';
        $sal = $tmp . '.p7s';
        $cad = $tmp . '.pem';
        try {
            file_put_contents($in, $datos);
            $pemCadena = '';
            foreach ($cadena as $c) {
                if (openssl_x509_export($c, $p)) $pemCadena .= $p;
            }
            if ($pemCadena !== '') file_put_contents($cad, $pemCadena);
            $ok = openssl_cms_sign($in, $sal, $cert, $clave, null,
                OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY, OPENSSL_ENCODING_DER, $pemCadena !== '' ? $cad : null);
            if (!$ok) {
                throw new RuntimeException('No se pudo firmar: ' . (openssl_error_string() ?: 'error de OpenSSL'));
            }
            return (string) file_get_contents($sal);
        } finally {
            foreach ([$in, $sal, $cad] as $f) {
                if (is_file($f)) @unlink($f);
            }
        }
    }

    private static function verificarCms(string $der, string $datos): array
    {
        $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cmgverif_' . bin2hex(random_bytes(8));
        $fDatos = $tmp . '.dat';
        $fSig = $tmp . '.p7s';
        $fCert = $tmp . '.crt';
        $fOut = $tmp . '.out';
        $r = ['valida' => false, 'sujeto' => [], 'emisor' => [], 'serie' => '', 'desde' => 0, 'hasta' => 0, 'der' => ''];
        try {
            file_put_contents($fDatos, $datos);
            file_put_contents($fSig, $der);
            // NOVERIFY: comprueba que la firma corresponde al contenido; la cadena de
            // confianza de la CA no se valida aquí (no hay almacén de CA en el servidor).
            $r['valida'] = openssl_cms_verify($fDatos, OPENSSL_CMS_DETACHED | OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY,
                $fCert, [], null, $fOut, null, $fSig, OPENSSL_ENCODING_DER) === true;
            if (is_file($fCert) && ($pem = file_get_contents($fCert))) {
                // Puede traer la cadena: el primero es el del firmante.
                if (preg_match('/-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----/s', $pem, $mm)) {
                    $p = openssl_x509_parse($mm[0]) ?: [];
                    $r['sujeto'] = $p['subject'] ?? [];
                    $r['emisor'] = $p['issuer'] ?? [];
                    $r['serie'] = (string) ($p['serialNumber'] ?? '');
                    $r['desde'] = (int) ($p['validFrom_time_t'] ?? 0);
                    $r['hasta'] = (int) ($p['validTo_time_t'] ?? 0);
                    $r['der'] = $mm[0];
                }
            }
        } finally {
            foreach ([$fDatos, $fSig, $fCert, $fOut] as $f) {
                if (is_file($f)) @unlink($f);
            }
            while (openssl_error_string() !== false) {
                // vaciar la cola de errores de OpenSSL
            }
        }
        return $r;
    }

    // ─── Lectura de la estructura del PDF ─────────────────────────────────

    /** @return array{inicio:int, trailer:array<string,string>, offsets:array<int,int>} */
    private function leerXref(string $pdf): array
    {
        $pos = strrpos($pdf, 'startxref');
        if ($pos === false || !preg_match('/startxref\s+(\d+)/', $pdf, $m, 0, $pos)) {
            throw new RuntimeException('El PDF está dañado (sin startxref).');
        }
        $inicio = (int) $m[1];
        $offsets = [];
        $trailer = null;
        $visto = [];
        $actual = $inicio;
        while ($actual !== null && !isset($visto[$actual])) {
            $visto[$actual] = true;
            if (substr($pdf, $actual, 4) !== 'xref') {
                throw new RuntimeException('Este PDF usa un formato (xref comprimido) que no se puede firmar aquí.');
            }
            $fin = strpos($pdf, 'trailer', $actual);
            if ($fin === false) {
                throw new RuntimeException('El PDF está dañado (sin trailer).');
            }
            $lineas = preg_split('/\r\n|\r|\n/', trim(substr($pdf, $actual + 4, $fin - $actual - 4)));
            $num = 0;
            foreach ($lineas as $l) {
                $l = trim($l);
                if ($l === '') continue;
                if (preg_match('/^(\d+)\s+(\d+)$/', $l, $s)) {
                    $num = (int) $s[1];
                    continue;
                }
                if (preg_match('/^(\d{10})\s+(\d{5})\s+([nf])$/', $l, $e)) {
                    if ($e[3] === 'n' && !isset($offsets[$num])) {
                        $offsets[$num] = (int) $e[1];
                    }
                    $num++;
                }
            }
            $i = strpos($pdf, '<<', $fin);
            $t = $this->dict($this->valor($pdf, $i));
            $trailer ??= $t;
            $actual = isset($t['Prev']) ? (int) $t['Prev'] : null;
        }
        return ['inicio' => $inicio, 'trailer' => $trailer ?? [], 'offsets' => $offsets];
    }

    /** Cuerpo (texto) de un objeto, sin "N G obj" ni "endobj". */
    private function objeto(string $pdf, array $offsets, int $num): string
    {
        if (!isset($offsets[$num])) {
            throw new RuntimeException("El PDF no tiene el objeto {$num} (puede estar comprimido).");
        }
        $off = $offsets[$num];
        if (!preg_match('/\G\s*' . $num . '\s+\d+\s+obj/', $pdf, $m, 0, $off)) {
            throw new RuntimeException("El PDF está dañado (objeto {$num}).");
        }
        $i = $off + strlen($m[0]);
        while ($i < strlen($pdf) && ctype_space($pdf[$i])) $i++;
        return $this->valor($pdf, $i);
    }

    /** Objeto de la página número $numero (desde 1), recorriendo el árbol de páginas en orden. */
    private function pagina(string $pdf, array $offsets, array $catalogo, int $numero): int
    {
        $raiz = $this->ref($catalogo['Pages'] ?? '');
        $pila = $raiz ? [$raiz[0]] : [];
        $vistas = 0;
        $pasos = 0;
        while ($pila && $pasos++ < 20000) {
            $num = array_shift($pila);
            $d = $this->dict($this->objeto($pdf, $offsets, $num));
            if (trim($d['Type'] ?? '') === '/Page') {
                if (++$vistas === $numero) {
                    return $num;
                }
                continue;
            }
            array_unshift($pila, ...$this->refs($d['Kids'] ?? ''));
        }
        throw new RuntimeException('No se encontró la página ' . $numero . ' del PDF.');
    }

    /**
     * Contenido del sello: recuadro celeste con las líneas de texto (Helvetica, WinAnsi),
     * achicando la letra si una línea no cabe en el ancho.
     *
     * @param list<array{0:string,1:bool}> $lineas
     */
    private function apariencia(float $w, float $h, array $lineas): string
    {
        $c = sprintf("q 0.93 0.96 1 rg 0.16 0.38 0.65 RG 0.6 w 0.3 0.3 %.2F %.2F re B Q\n", $w - 0.6, $h - 0.6);
        $n = max(1, count($lineas));
        $paso = min(9.0, ($h - 4) / $n);
        $y = $h - 2 - $paso * 0.85;
        foreach ($lineas as [$txt, $negrita]) {
            $txt = (string) @iconv('UTF-8', 'Windows-1252//TRANSLIT', (string) $txt);
            $tam = min($negrita ? 7.5 : 6.5, $paso * 0.9);
            while ($tam > 4 && strlen($txt) * $tam * ($negrita ? 0.6 : 0.55) > $w - 6) {
                $tam -= 0.25;
            }
            $esc = strtr($txt, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => ' ', "\n" => ' ']);
            $c .= sprintf("BT /%s %.2F Tf 0.08 0.22 0.45 rg 3 %.2F Td (%s) Tj ET\n", $negrita ? 'F2' : 'F1', $tam, $y, $esc);
            $y -= $paso;
        }
        return $c;
    }

    // ─── Mini analizador de valores PDF ───────────────────────────────────

    /** Lee un valor completo (diccionario, arreglo, cadena, nombre, número o referencia) desde $i. */
    private function valor(string $s, int $i): string
    {
        $ini = $i;
        $this->saltarValor($s, $i);
        return substr($s, $ini, $i - $ini);
    }

    private function saltarValor(string $s, int &$i): void
    {
        $n = strlen($s);
        while ($i < $n && ctype_space($s[$i])) $i++;
        $c = $s[$i] ?? '';
        if ($c === '<' && ($s[$i + 1] ?? '') === '<') {
            $i += 2;
            while ($i < $n) {
                while ($i < $n && ctype_space($s[$i])) $i++;
                if ($s[$i] === '>' && ($s[$i + 1] ?? '') === '>') { $i += 2; return; }
                $this->saltarValor($s, $i);
            }
            return;
        }
        if ($c === '[') {
            $i++;
            while ($i < $n) {
                while ($i < $n && ctype_space($s[$i])) $i++;
                if ($s[$i] === ']') { $i++; return; }
                $this->saltarValor($s, $i);
            }
            return;
        }
        if ($c === '(') {
            $prof = 0;
            for (; $i < $n; $i++) {
                if ($s[$i] === '\\') { $i++; continue; }
                if ($s[$i] === '(') $prof++;
                if ($s[$i] === ')' && --$prof === 0) { $i++; return; }
            }
            return;
        }
        if ($c === '<') {
            $i = strpos($s, '>', $i) + 1;
            return;
        }
        if ($c === '/') {
            $i++;
            while ($i < $n && !ctype_space($s[$i]) && !str_contains('/<>[]()%{}', $s[$i])) $i++;
            return;
        }
        // Número (o referencia "N G R"), true/false/null
        if (preg_match('/\G\d+\s+\d+\s+R\b/', $s, $m, 0, $i)) {
            $i += strlen($m[0]);
            return;
        }
        $ini = $i;
        while ($i < $n && !ctype_space($s[$i]) && !str_contains('/<>[]()%', $s[$i])) $i++;
        if ($i === $ini) $i++; // carácter inesperado: avanzar para no entrar en bucle
    }

    /** Diccionario → [clave sin "/" => valor crudo], en orden. */
    private function dict(string $s): array
    {
        $s = trim($s);
        if (!str_starts_with($s, '<<')) {
            throw new RuntimeException('Se esperaba un diccionario en el PDF.');
        }
        $out = [];
        $i = 2;
        $n = strlen($s);
        while ($i < $n) {
            while ($i < $n && ctype_space($s[$i])) $i++;
            if (substr($s, $i, 2) === '>>') break;
            $k = $this->valor($s, $i);
            $i += strlen($k);
            $v = $this->valor($s, $i);
            $i += strlen($v);
            $out[ltrim(trim($k), '/')] = trim($v);
        }
        return $out;
    }

    private function armarDict(array $d): string
    {
        $t = '<<';
        foreach ($d as $k => $v) {
            $t .= ' /' . $k . ' ' . $v;
        }
        return $t . ' >>';
    }

    /** "12 0 R" → [12, 0]; otra cosa → null. */
    private function ref(string $v): ?array
    {
        return preg_match('/^\s*(\d+)\s+(\d+)\s+R\s*$/', $v, $m) ? [(int) $m[1], (int) $m[2]] : null;
    }

    /** @return int[] números de objeto referidos en un arreglo */
    private function refs(string $v): array
    {
        preg_match_all('/(\d+)\s+\d+\s+R/', $v, $m);
        return array_map('intval', $m[1]);
    }

    /** Texto PDF en UTF-16BE (admite tildes y ñ). */
    private function texto(string $t): string
    {
        return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($t, 'UTF-16BE', 'UTF-8'))) . '>';
    }

    private function fechaPdf(int $t): string
    {
        $z = date('O', $t);
        return 'D:' . date('YmdHis', $t) . substr($z, 0, 3) . "'" . substr($z, 3, 2) . "'";
    }
}
