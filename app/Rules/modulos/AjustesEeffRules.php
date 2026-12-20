<?php

declare(strict_types=1);

namespace App\Rules\modulos;

/**
 * Validaciones del asistente de ajustes con IA en Estados Financieros
 * (docs/diseno/asistente-ajustes-eeff.md). Fase 1: acceso, mensaje, contexto del reporte y
 * entradas de las herramientas de solo lectura. Fase 2: forma de una propuesta de asiento
 * (lo que depende de la base —cuentas, período, riesgo— lo revisa AjustesEeffPropuestaService).
 */
class AjustesEeffRules
{
    public const MAX_MENSAJE = 2000;
    public const MAX_MOVIMIENTOS = 60;
    /** Años máximos de un rango (consultas más largas son lentas y no aportan al diagnóstico). */
    public const MAX_ANIOS_RANGO = 3;
    /** Mensajes del historial que se le mandan a la IA en cada turno. */
    public const MAX_HISTORIAL = 20;
    /** Turnos con IA por usuario y día (freno anti-abuso, además de los créditos). */
    public const MAX_TURNOS_DIA = 60;

    /** Decisión 8: líneas por propuesta (evita «asientos escoba»). Sin tope de monto por defecto. */
    /** Tope de líneas por defecto (decisión 8); cada empresa lo ajusta entre 2 y MAX_LINEAS_CONFIG. */
    public const MAX_LINEAS_PROPUESTA = 20;
    public const MAX_LINEAS_CONFIG = 50;
    /** Citas de normativa por propuesta. */
    public const MAX_NORMAS = 10;
    /** Tope técnico de un importe (no es el tope de negocio, que no existe por defecto). */
    public const MAX_IMPORTE = 999999999.99;
    /** Créditos de una propuesta (decisión 5: 3 en total; el turno ya cobró 1 de consulta). */
    public const CREDITOS_PROPUESTA_EXTRA = 2;

    public const TIPOS_ESTADO = ['situacion', 'resultados', 'cambios_patrimonio', 'flujo_efectivo'];
    /** Tipos de reporte de la pantalla desde los que se abre el panel. */
    public const TIPOS_REPORTE = ['situacion', 'resultados', 'situacion_periodos', 'resultados_periodos', 'patente', 'ecp', 'efe'];

    /**
     * §9 del diseño (decisión 1): niveles 2 y 3, y nivel 1 con permiso Crear en Asientos
     * Contables. El acceso al módulo (Ver) lo exige antes el controlador.
     */
    public static function puedeUsar(int $nivel, array $permAsientos): bool
    {
        return $nivel >= 2 || !empty($permAsientos['crear']);
    }

    public static function mensaje(string $texto): string
    {
        $texto = trim($texto);
        if ($texto === '') {
            throw new \InvalidArgumentException('Escriba su consulta.');
        }
        if (mb_strlen($texto) > self::MAX_MENSAJE) {
            throw new \InvalidArgumentException('El mensaje es muy largo (máximo ' . self::MAX_MENSAJE . ' caracteres).');
        }
        return $texto;
    }

    public static function tipoReporte(string $tipo): string
    {
        return in_array($tipo, self::TIPOS_REPORTE, true) ? $tipo : 'situacion';
    }

    /** @return array{0:string,1:string} fechas válidas, inicio <= fin, rango acotado */
    public static function rango(string $desde, string $hasta): array
    {
        $d = self::fecha($desde);
        $h = self::fecha($hasta);
        if ($d === null || $h === null) {
            throw new \InvalidArgumentException('Las fechas del reporte no son válidas.');
        }
        if ($d > $h) {
            throw new \InvalidArgumentException('La fecha inicial es posterior a la final.');
        }
        if ((new \DateTimeImmutable($d))->modify('+' . self::MAX_ANIOS_RANGO . ' years') < new \DateTimeImmutable($h)) {
            throw new \InvalidArgumentException('El rango no puede pasar de ' . self::MAX_ANIOS_RANGO . ' años.');
        }
        return [$d, $h];
    }

    /** Rango de una herramienta: el que pidió la IA (validado) o el del reporte abierto. */
    public static function rangoHerramienta(array $in, string $desdeReporte, string $hastaReporte): array
    {
        $d = isset($in['desde']) && $in['desde'] !== '' ? (string) $in['desde'] : $desdeReporte;
        $h = isset($in['hasta']) && $in['hasta'] !== '' ? (string) $in['hasta'] : $hastaReporte;
        return self::rango($d, $h);
    }

    public static function fecha(string $f): ?string
    {
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($f));
        return $dt && $dt->format('Y-m-d') === trim($f) ? $dt->format('Y-m-d') : null;
    }

    /** Código de cuenta: dígitos y puntos (va a un LIKE preparado, pero se acota igual). */
    public static function codigoCuenta(string $codigo): string
    {
        $codigo = trim($codigo);
        if (!preg_match('/^\d+(\.\d+)*$/', $codigo) || strlen($codigo) > 40) {
            throw new \InvalidArgumentException('Código de cuenta no válido: use el código del plan de cuentas (p. ej. 1.1.01.01).');
        }
        return $codigo;
    }

    public static function claveModulo(string $modulo): string
    {
        $modulo = trim($modulo);
        if (!preg_match('/^[a-z_]{2,40}$/', $modulo)) {
            throw new \InvalidArgumentException('Módulo no reconocido para el cuadre.');
        }
        return $modulo;
    }

    public static function textoBusqueda(string $texto): string
    {
        $texto = trim(mb_substr($texto, 0, 80));
        if (mb_strlen($texto) < 2) {
            throw new \InvalidArgumentException('Escriba al menos 2 caracteres para buscar una cuenta.');
        }
        return $texto;
    }
    /**
     * Forma de una propuesta que manda la IA (herramienta proponer_asiento). Lanza
     * InvalidArgumentException con un texto que la IA entiende y corrige; no consulta la base.
     *
     * @return array{fecha:string, glosa:string, justificacion:string, soporte:?string, cifra_objetivo:?string,
     *               lineas:list<array{codigo:string, debe:float, haber:float, glosa:string}>, total:float}
     */
    public static function propuesta(array $in, int $maxLineas = self::MAX_LINEAS_PROPUESTA): array
    {
        $fecha = self::fecha((string) ($in['fecha'] ?? ''));
        if ($fecha === null) {
            throw new \InvalidArgumentException('fecha: use AAAA-MM-DD dentro del rango del reporte.');
        }
        $glosa = self::textoLibre($in['glosa'] ?? '', 5, 300, 'glosa');
        $justificacion = self::textoLibre($in['justificacion'] ?? '', 20, 3000, 'justificacion');
        $soporte = trim((string) ($in['soporte'] ?? '')) !== '' ? self::textoLibre($in['soporte'], 3, 500, 'soporte') : null;
        $cifra = trim((string) ($in['cifra_objetivo'] ?? '')) !== '' ? self::textoLibre($in['cifra_objetivo'], 1, 200, 'cifra_objetivo') : null;

        $lineasIn = $in['lineas'] ?? null;
        if (!is_array($lineasIn) || count($lineasIn) < 2) {
            throw new \InvalidArgumentException('lineas: un asiento necesita al menos dos líneas.');
        }
        if (count($lineasIn) > $maxLineas) {
            throw new \InvalidArgumentException('lineas: máximo ' . $maxLineas . ' líneas por propuesta en esta empresa; divídala en varias propuestas independientes.');
        }
        $lineas = [];
        $debe = 0.0;
        $haber = 0.0;
        foreach (array_values($lineasIn) as $i => $l) {
            $n = $i + 1;
            if (!is_array($l)) {
                throw new \InvalidArgumentException("Línea {$n}: formato no válido.");
            }
            try {
                $codigo = self::codigoCuenta((string) ($l['codigo'] ?? ''));
            } catch (\InvalidArgumentException $e) {
                throw new \InvalidArgumentException("Línea {$n}: " . $e->getMessage());
            }
            $d = self::importe($l['debe'] ?? 0, "Línea {$n}, debe");
            $h = self::importe($l['haber'] ?? 0, "Línea {$n}, haber");
            if (($d > 0) === ($h > 0)) {
                throw new \InvalidArgumentException("Línea {$n}: va en el Debe o en el Haber (uno mayor a cero y el otro en cero).");
            }
            $lineas[] = ['codigo' => $codigo, 'debe' => $d, 'haber' => $h,
                'glosa' => self::textoLibre($l['glosa'] ?? '', 3, 300, "glosa de la línea {$n}")];
            $debe += $d;
            $haber += $h;
        }
        $debe = round($debe, 2);
        $haber = round($haber, 2);
        if ($debe !== $haber) {
            throw new \InvalidArgumentException(sprintf('No cuadra: Debe %.2f y Haber %.2f (diferencia %.2f). La partida doble debe ser exacta.', $debe, $haber, abs($debe - $haber)));
        }
        // Citas: ids de fragmentos devueltos por buscar_normativa (el Service comprueba que existan y rijan).
        $normas = [];
        if (isset($in['normas']) && $in['normas'] !== null && $in['normas'] !== '') {
            if (!is_array($in['normas'])) {
                throw new \InvalidArgumentException('normas: lista de id_fragmento devueltos por buscar_normativa.');
            }
            foreach ($in['normas'] as $n) {
                if (!is_numeric($n) || (int) $n <= 0 || (string) (int) $n !== trim((string) $n)) {
                    throw new \InvalidArgumentException('normas: cada cita es un id_fragmento (número) devuelto por buscar_normativa.');
                }
                $normas[] = (int) $n;
            }
            $normas = array_values(array_unique($normas));
            if (count($normas) > self::MAX_NORMAS) {
                throw new \InvalidArgumentException('normas: cite como máximo ' . self::MAX_NORMAS . ' fragmentos.');
            }
        }
        // Cifra objetivo estructurada: cuenta (código) y saldo al que debe llegar.
        $cifraCuenta = null;
        $cifraValor = null;
        $cc = trim((string) ($in['cifra_cuenta'] ?? ''));
        $cv = $in['cifra_valor'] ?? null;
        if ($cc !== '' || ($cv !== null && $cv !== '')) {
            if ($cc === '' || $cv === null || $cv === '') {
                throw new \InvalidArgumentException('cifra_cuenta y cifra_valor van juntas (código de la cuenta y saldo final que se busca).');
            }
            try {
                $cifraCuenta = self::codigoCuenta($cc);
            } catch (\InvalidArgumentException $e) {
                throw new \InvalidArgumentException('cifra_cuenta: ' . $e->getMessage());
            }
            if (!is_numeric($cv) || abs((float) $cv) > self::MAX_IMPORTE) {
                throw new \InvalidArgumentException('cifra_valor: debe ser un número (el saldo final, puede ser negativo).');
            }
            $cifraValor = round((float) $cv, 2);
            $cifra ??= $cifraCuenta . ' ' . number_format($cifraValor, 2, ',', '.');
        }
        return ['fecha' => $fecha, 'glosa' => $glosa, 'justificacion' => $justificacion, 'soporte' => $soporte,
            'cifra_objetivo' => $cifra, 'lineas' => $lineas, 'total' => $debe,
            'normas' => $normas, 'cifra_cuenta' => $cifraCuenta, 'cifra_valor' => $cifraValor];
    }

    /** Topes por empresa (decisión 8): líneas entre 2 y 50; monto vacío = sin tope. */
    public static function config(array $in): array
    {
        $l = trim((string) ($in['max_lineas'] ?? ''));
        if (!ctype_digit($l) || (int) $l < 2 || (int) $l > self::MAX_LINEAS_CONFIG) {
            throw new \InvalidArgumentException('El tope de líneas debe ser un número entre 2 y ' . self::MAX_LINEAS_CONFIG . '.');
        }
        $m = trim(str_replace(',', '.', (string) ($in['max_monto'] ?? '')));
        if ($m === '') {
            return ['max_lineas' => (int) $l, 'max_monto' => null];
        }
        if (!is_numeric($m) || (float) $m <= 0 || (float) $m > self::MAX_IMPORTE) {
            throw new \InvalidArgumentException('El tope de monto debe ser mayor a cero (o déjelo vacío para no tener tope).');
        }
        return ['max_lineas' => (int) $l, 'max_monto' => round((float) $m, 2)];
    }

    /** Cuenta protegida: código de cuenta, nivel (rojo | amarillo) y motivo. */
    public static function protegida(array $in): array
    {
        $codigo = self::codigoCuenta(trim(explode(' ', trim((string) ($in['codigo'] ?? '')))[0]));
        $nivel = (string) ($in['nivel'] ?? '');
        if (!in_array($nivel, ['rojo', 'amarillo'], true)) {
            throw new \InvalidArgumentException('Elija si la cuenta queda bloqueada (rojo) o con advertencia (amarillo).');
        }
        return ['codigo' => $codigo, 'nivel' => $nivel, 'motivo' => self::textoLibre($in['motivo'] ?? '', 5, 300, 'El motivo')];
    }

    /** Lo que escribe la persona al crear una propuesta amarilla: el documento de soporte. */
    public static function soporteConfirmado(?string $soporte, bool $obligatorio): ?string
    {
        $soporte = trim((string) $soporte);
        if ($soporte === '') {
            if ($obligatorio) {
                throw new \InvalidArgumentException('Indique el documento de soporte del ajuste (estado de cuenta, arqueo, acta, factura…).');
            }
            return null;
        }
        if (mb_strlen($soporte) < 5) {
            throw new \InvalidArgumentException('Describa el documento de soporte con un poco más de detalle.');
        }
        return mb_substr($soporte, 0, 500);
    }

    private static function textoLibre(mixed $v, int $min, int $max, string $campo): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
        if (mb_strlen($t) < $min) {
            throw new \InvalidArgumentException("{$campo}: es obligatorio" . ($min > 3 ? " (mínimo {$min} caracteres)" : '') . '.');
        }
        return mb_substr($t, 0, $max);
    }

    private static function importe(mixed $v, string $campo): float
    {
        if (!is_int($v) && !is_float($v) && !(is_string($v) && is_numeric($v))) {
            throw new \InvalidArgumentException("{$campo}: debe ser un número (use punto decimal).");
        }
        $f = round((float) $v, 2);
        if ($f < 0 || $f > self::MAX_IMPORTE) {
            throw new \InvalidArgumentException("{$campo}: el importe no es válido.");
        }
        return $f;
    }
}
