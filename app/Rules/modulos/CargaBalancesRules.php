<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use InvalidArgumentException;

/**
 * Validaciones y cálculo de la carga de balances desde Excel (Asientos Contables → Cargar
 * balances): con el saldo inicial y el saldo final de cada cuenta arma el asiento de apertura
 * (los iniciales) y el de movimiento (final menos inicial). Los saldos se manejan con signo
 * deudor: Debe positivo, Haber negativo, en centavos para que las sumas sean exactas.
 */
class CargaBalancesRules
{
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** Clases de resultados (las mismas que salda el Cierre del Ejercicio). */
    private const CLASES_RESULTADO = ['4', '5', '6', '7'];

    /** @return string ruta temporal del Excel subido */
    public function validarArchivo(?array $archivo): string
    {
        if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('Seleccione el archivo de Excel con los balances.');
        }
        if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $archivo['tmp_name'])) {
            throw new InvalidArgumentException('No se pudo recibir el archivo. Intente de nuevo.');
        }
        if (!in_array(strtolower(pathinfo((string) $archivo['name'], PATHINFO_EXTENSION)), ['xlsx', 'xls'], true)) {
            throw new InvalidArgumentException('El archivo debe ser de Excel (.xlsx o .xls).');
        }
        if ((int) $archivo['size'] > self::MAX_BYTES) {
            throw new InvalidArgumentException('El archivo es demasiado grande (máximo 5 MB).');
        }
        return (string) $archivo['tmp_name'];
    }

    /** Fecha de corte válida (Y-m-d) y no futura. */
    public function validarFechaCorte(string $fecha): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($fecha));
        if (!$d || $d->format('Y-m-d') !== trim($fecha)) {
            throw new InvalidArgumentException('Indique la fecha de corte del saldo final.');
        }
        if ($d->format('Y-m-d') > date('Y-m-d')) {
            throw new InvalidArgumentException('La fecha de corte no puede ser futura.');
        }
        return $d->format('Y-m-d');
    }

    /**
     * Valor de una celda en centavos; null si no es un número. Acepta números y textos como
     * «1.234,56», «1,234.56», «$ 100» y «(50.00)» (negativo).
     */
    public static function centavos(mixed $v): ?int
    {
        if ($v === null) return 0;
        if (is_int($v) || is_float($v)) return (int) round($v * 100);
        $t = preg_replace('/[\s\x{00A0}$]+/u', '', (string) $v) ?? '';
        if ($t === '' || $t === '-') return 0;
        $signo = 1;
        if (preg_match('/^\((.+)\)$/', $t, $m)) {
            $signo = -1;
            $t = $m[1];
        }
        $coma = strrpos($t, ',');
        $punto = strrpos($t, '.');
        if ($coma !== false && $punto !== false) {
            // El último separador es el decimal.
            $t = $coma > $punto ? str_replace(',', '.', str_replace('.', '', $t)) : str_replace(',', '', $t);
        } elseif (preg_match('/^-?\d{1,3}([.,]\d{3})+$/', $t)) {
            $t = str_replace([',', '.'], '', $t); // solo separador de miles
        } else {
            $t = str_replace(',', '.', $t);
        }
        return is_numeric($t) ? $signo * (int) round((float) $t * 100) : null;
    }

    public static function esResultado(string $codigo): bool
    {
        return in_array(substr($codigo, 0, 1), self::CLASES_RESULTADO, true);
    }

    /**
     * @param array<int, array{id:int, codigo:string, nombre:string, inicial:int, final:int}> $cuentas
     * @return array{errores:list<string>, avisos:list<string>, totales:array, utilidad:int}
     */
    public function evaluar(array $cuentas, bool $conApertura): array
    {
        $errores = [];
        $avisos = [];
        $tot = array_fill_keys(['inicial_debe', 'inicial_haber', 'final_debe', 'final_haber', 'mov_debe', 'mov_haber'], 0);
        $utilidad = 0;
        $hayResultados = false;
        foreach ($cuentas as $c) {
            $mov = $c['final'] - $c['inicial'];
            foreach (['inicial' => $c['inicial'], 'final' => $c['final'], 'mov' => $mov] as $k => $v) {
                $tot[$k . ($v >= 0 ? '_debe' : '_haber')] += abs($v);
            }
            if (self::esResultado($c['codigo'])) {
                $utilidad -= $mov;
                $hayResultados = $hayResultados || $mov !== 0;
                if ($conApertura && $c['inicial'] !== 0) {
                    $errores[] = "La cuenta {$c['codigo']} {$c['nombre']} es de resultados y no puede tener saldo inicial en la apertura: "
                        . 'el resultado del año anterior va en una cuenta de patrimonio.';
                }
            }
        }
        foreach (['inicial' => 'inicial', 'final' => 'final'] as $k => $nombre) {
            $dif = $tot[$k . '_debe'] - $tot[$k . '_haber'];
            if ($dif !== 0) {
                $errores[] = "El saldo {$nombre} no cuadra: Debe " . self::dinero($tot[$k . '_debe']) . ', Haber '
                    . self::dinero($tot[$k . '_haber']) . ' (diferencia ' . self::dinero(abs($dif)) . ').';
            }
        }
        if ($tot['inicial_debe'] + $tot['inicial_haber'] === 0) {
            if ($conApertura) {
                $errores[] = 'El archivo no tiene saldos iniciales. Llénelos o desmarque «Crear el asiento de apertura».';
            } else {
                $avisos[] = 'El archivo no tiene saldos iniciales: el asiento de movimiento llevará el saldo final completo.';
            }
        }
        if ($tot['mov_debe'] + $tot['mov_haber'] === 0) {
            $errores[] = 'El saldo final es igual al inicial en todas las cuentas: no hay movimiento que registrar.';
        } elseif (!$hayResultados) {
            $avisos[] = 'No hay ingresos, costos ni gastos en el movimiento. Use el balance de comprobación antes del cierre; '
                . 'si no, el Estado de Resultados saldrá sin ese período.';
        }
        return ['errores' => $errores, 'avisos' => $avisos, 'totales' => $tot, 'utilidad' => $utilidad];
    }

    public static function dinero(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', ',');
    }
}
