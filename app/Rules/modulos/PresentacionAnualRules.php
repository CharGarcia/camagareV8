<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use InvalidArgumentException;

/**
 * Validaciones de la presentación anual de estados financieros (Presentación Supercias):
 * año y nivel de la presentación, estado editable y contenido de las notas.
 */
class PresentacionAnualRules
{
    public const ESTADOS = ['borrador' => 'Borrador', 'cerrada' => 'Cerrada'];

    /** Lo que una nota puede llevar al final, además de su texto. */
    public const ANEXOS = [
        'cuenta' => 'Detalle de una cuenta (de las cifras)',
        'socios' => 'Socios o accionistas (de Datos societarios)',
    ];

    public const NIVELES = [2, 3, 4, 5];
    public const NIVEL_DEFECTO = 4;

    /** Primer año que se puede presentar. */
    private const ANIO_MINIMO = 2000;

    /** Tope del HTML de una nota (texto enriquecido ya depurado). */
    private const MAX_CONTENIDO = 200000;

    /** @return array{anio:int, nivel:int, primer_ejercicio:bool} */
    public function normalizarCreacion(array $in): array
    {
        $anio = (int) ($in['anio'] ?? 0);
        $actual = (int) date('Y');
        if ($anio < self::ANIO_MINIMO || $anio > $actual) {
            throw new InvalidArgumentException('Elija un año entre ' . self::ANIO_MINIMO . ' y ' . $actual . '.');
        }
        return ['anio' => $anio, 'nivel' => $this->nivel($in['nivel'] ?? self::NIVEL_DEFECTO), 'primer_ejercicio' => self::siNo($in['primer_ejercicio'] ?? false)];
    }

    /** @return array{nivel:int, observaciones:?string, primer_ejercicio:bool} */
    public function normalizarDatos(array $in): array
    {
        $obs = trim((string) ($in['observaciones'] ?? ''));
        if (mb_strlen($obs) > 2000) {
            throw new InvalidArgumentException('Las observaciones no pueden pasar de 2000 caracteres.');
        }
        return ['nivel' => $this->nivel($in['nivel'] ?? self::NIVEL_DEFECTO), 'observaciones' => $obs === '' ? null : $obs,
            'primer_ejercicio' => self::siNo($in['primer_ejercicio'] ?? false)];
    }

    /** Casilla del formulario: '1', 'true', 'on' o true marcan; lo demás no. */
    public static function siNo(mixed $v): bool
    {
        return in_array(is_string($v) ? strtolower(trim($v)) : $v, [true, 1, '1', 'true', 'on', 't'], true);
    }

    public function normalizarEstado(string $estado): string
    {
        if (!isset(self::ESTADOS[$estado])) {
            throw new InvalidArgumentException('El estado no es válido.');
        }
        return $estado;
    }

    /** Una presentación cerrada no cambia: hay que reabrirla primero. */
    public function exigirBorrador(array $presentacion): void
    {
        if (($presentacion['estado'] ?? '') !== 'borrador') {
            throw new InvalidArgumentException('La presentación de ' . $presentacion['anio'] . ' está cerrada. Reábrala para modificarla.');
        }
    }

    /**
     * @param string[] $cuentasValidas códigos que se pueden anexar (los que tienen detalle en las cifras)
     * @return array{titulo:string, contenido:?string, anexo:?string, cuenta_codigo:?string}
     */
    public function normalizarNota(array $in, array $cuentasValidas): array
    {
        $titulo = trim(preg_replace('/\s+/u', ' ', (string) ($in['titulo'] ?? '')) ?? '');
        if ($titulo === '') {
            throw new InvalidArgumentException('Escriba el título de la nota.');
        }
        if (mb_strlen($titulo) > 200) {
            throw new InvalidArgumentException('El título de la nota no puede pasar de 200 caracteres.');
        }

        $contenido = $this->sanearHtml((string) ($in['contenido'] ?? ''));
        if (strlen($contenido) > self::MAX_CONTENIDO) {
            throw new InvalidArgumentException('El texto de la nota es demasiado largo.');
        }

        $anexo = trim((string) ($in['anexo'] ?? ''));
        $anexo = $anexo === '' ? null : $anexo;
        if ($anexo !== null && !isset(self::ANEXOS[$anexo])) {
            throw new InvalidArgumentException('Lo que se agrega al final de la nota no es válido.');
        }

        $cuenta = null;
        if ($anexo === 'cuenta') {
            $cuenta = trim((string) ($in['cuenta_codigo'] ?? ''));
            if ($cuenta === '') {
                throw new InvalidArgumentException('Elija la cuenta cuyo detalle se agrega a la nota.');
            }
            if (!in_array($cuenta, $cuentasValidas, true)) {
                throw new InvalidArgumentException('La cuenta elegida no tiene detalle en las cifras de esta presentación.');
            }
        }

        if ($contenido === '' && $anexo === null) {
            throw new InvalidArgumentException('Escriba el texto de la nota o agregue un detalle al final.');
        }

        return ['titulo' => $titulo, 'contenido' => $contenido === '' ? null : $contenido, 'anexo' => $anexo, 'cuenta_codigo' => $cuenta];
    }

    /**
     * HTML del editor (Quill) limitado a lo que el PDF sabe dibujar: párrafos, negrita,
     * cursiva, subrayado, listas, títulos pequeños, tablas simples y alineación. Todo lo
     * ejecutable se elimina (HTMLPurifier; si no estuviera, un respaldo que deja solo texto).
     */
    public function sanearHtml(string $html): string
    {
        $html = trim($html);
        if ($html === '' || preg_match('#^(<p>(<br\s*/?>|\s|&nbsp;)*</p>\s*)+$#i', $html)) {
            return '';
        }
        // Alineación de Quill (clases) → estilo, que es lo que entiende el PDF.
        $html = preg_replace_callback(
            '#<(p|h3|h4|li)([^>]*)\sclass="([^"]*)"#i',
            static function (array $m): string {
                return preg_match('/ql-align-(center|right|justify)/', $m[3], $a)
                    ? '<' . $m[1] . $m[2] . ' style="text-align:' . $a[1] . '"'
                    : '<' . $m[1] . $m[2];
            },
            $html
        ) ?? $html;

        if (!class_exists(\HTMLPurifier_Config::class)) {
            return nl2br(htmlspecialchars(trim(strip_tags(str_replace(['</p>', '<br>', '<br/>', '<br />'], "\n", $html))), ENT_QUOTES, 'UTF-8'));
        }
        $config = \HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        $config->set('HTML.Allowed',
            'p[style],br,strong,b,em,i,u,s,h3[style],h4[style],ul,ol,li[style],'
            . 'table,thead,tbody,tr,th[colspan],td[colspan]'
        );
        $config->set('CSS.AllowedProperties', ['text-align']);
        $config->set('AutoFormat.RemoveEmpty', true);
        return trim((new \HTMLPurifier($config))->purify($html));
    }

    private function nivel(mixed $v): int
    {
        $n = (int) $v;
        if (!in_array($n, self::NIVELES, true)) {
            throw new InvalidArgumentException('El nivel de cuentas no es válido.');
        }
        return $n;
    }
}
