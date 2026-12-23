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

    /** Ejercicio con renta presentada: año, formulario, fecha de presentación, número, sustitutiva. */
    public static function renta(array $in): array
    {
        $anio = trim((string) ($in['anio'] ?? ''));
        if (!ctype_digit($anio) || (int) $anio < 2000 || (int) $anio > (int) date('Y')) {
            throw new \InvalidArgumentException('El ejercicio debe ser un año entre 2000 y ' . date('Y') . '.');
        }
        $form = (string) ($in['formulario'] ?? 'F101');
        if (!in_array($form, ['F101', 'F102'], true)) {
            throw new \InvalidArgumentException('Elija el formulario (F101 sociedades o F102 personas naturales).');
        }
        $f = trim((string) ($in['fecha_presentacion'] ?? ''));
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $f);
        if (!$dt || $dt->format('Y-m-d') !== $f) {
            throw new \InvalidArgumentException('La fecha de presentación no es válida.');
        }
        if ((int) $dt->format('Y') <= (int) $anio) {
            throw new \InvalidArgumentException('La renta del ejercicio ' . $anio . ' se presenta en ' . ((int) $anio + 1) . ' o después: revise la fecha de presentación.');
        }
        if ($dt > new \DateTimeImmutable('today')) {
            throw new \InvalidArgumentException('La fecha de presentación no puede ser futura.');
        }
        $num = trim((string) ($in['numero_formulario'] ?? ''));
        if ($num !== '' && !preg_match('/^[A-Za-z0-9\-]{1,40}$/', $num)) {
            throw new \InvalidArgumentException('El número de formulario solo admite letras, números y guiones (hasta 40).');
        }
        $obs = trim(preg_replace('/\s+/u', ' ', (string) ($in['observaciones'] ?? '')) ?? '');
        return ['anio' => (int) $anio, 'formulario' => $form, 'fecha_presentacion' => $f, 'numero_formulario' => $num !== '' ? $num : null,
            'sustitutiva' => in_array($in['sustitutiva'] ?? '', ['1', 'true', 'on', true, 1], true),
            'observaciones' => $obs !== '' ? mb_substr($obs, 0, 500) : null];
    }

    /** Cuenta no deducible: código de cuenta (de costos o gastos) y motivo opcional. */
    public static function noDeducible(array $in): array
    {
        $codigo = self::codigoCuenta(trim(explode(' ', trim((string) ($in['codigo'] ?? '')))[0]));
        if (!in_array($codigo[0] ?? '', ['5', '6'], true)) {
            throw new \InvalidArgumentException('Solo las cuentas de costos o gastos (clases 5 y 6) pueden marcarse como no deducibles.');
        }
        $motivo = trim(preg_replace('/\s+/u', ' ', (string) ($in['motivo'] ?? '')) ?? '');
        return ['codigo' => $codigo, 'motivo' => mb_substr($motivo, 0, 300)];
    }

    /** Modelos que puede elegir el nivel 3 para el asistente de ajustes (vacío = el más capaz). */
    public const MODELOS_GLOBAL = [
        'claude-opus-5-5'   => 'Claude Opus 5.5 (el más capaz, recomendado)',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (más económico)',
    ];

    /** Configuración global del asistente (nivel 3). */
    public static function configGlobal(array $in): array
    {
        $ent = function (string $k, int $min, int $max, string $campo) use ($in): int {
            $v = trim((string) ($in[$k] ?? ''));
            if (!ctype_digit($v) || (int) $v < $min || (int) $v > $max) {
                throw new \InvalidArgumentException("{$campo}: un número entre {$min} y {$max}.");
            }
            return (int) $v;
        };
        $modelo = trim((string) ($in['modelo'] ?? ''));
        if ($modelo !== '' && !isset(self::MODELOS_GLOBAL[$modelo])) {
            throw new \InvalidArgumentException('El modelo no está en la lista.');
        }
        $tope = str_replace(',', '.', trim((string) ($in['tope_usd_mes'] ?? '')));
        if ($tope !== '' && (!preg_match('/^\d{1,7}(\.\d{1,2})?$/', $tope) || (float) $tope <= 0)) {
            throw new \InvalidArgumentException('Tope de gasto por mes: un valor en dólares mayor que cero (p. ej. 50 o 50,00), o vacío.');
        }
        $msg = trim(preg_replace('/\s+/u', ' ', (string) ($in['mensaje_inactivo'] ?? '')) ?? '');
        return [
            'activo' => in_array($in['activo'] ?? '', ['1', 'true', 'on', true, 1], true),
            'mensaje_inactivo' => $msg !== '' ? mb_substr($msg, 0, 300) : null,
            'modelo' => $modelo !== '' ? $modelo : null,
            'creditos_consulta' => $ent('creditos_consulta', 0, 20, 'Créditos por consulta'),
            'creditos_propuesta' => $ent('creditos_propuesta', 0, 20, 'Créditos por propuesta'),
            'max_turnos_dia' => $ent('max_turnos_dia', 1, 500, 'Consultas por usuario y día'),
            'max_vueltas' => $ent('max_vueltas', 2, 15, 'Consultas a herramientas por pregunta'),
            'tope_usd_mes' => $tope !== '' ? round((float) $tope, 2) : null,
        ];
    }

    /** De dónde sale la IA de una empresa en Estados Financieros (la asigna el nivel 3). */
    public const ORIGENES_IA = ['asistente', 'compartido', 'propio'];

    /**
     * Asignación de la IA a una empresa. $whatsappCompartido: su Asistente WhatsApp ya usa los
     * créditos de CaMaGaRe, así que comparte ese saldo y ese plan y no necesita uno aparte.
     *
     * @return array{ia_origen:string, id_plan:?int}
     */
    public static function asignacionIa(string $origen, ?array $plan, bool $whatsappCompartido): array
    {
        if (!in_array($origen, self::ORIGENES_IA, true)) {
            throw new \InvalidArgumentException('Elija qué IA usa la empresa.');
        }
        if ($origen !== 'compartido' || $whatsappCompartido) {
            return ['ia_origen' => $origen, 'id_plan' => null];
        }
        if (!$plan || !in_array($plan['activo'], [true, 't', 'true', 1, '1'], true)) {
            throw new \InvalidArgumentException('Para usar los créditos de CaMaGaRe elija un plan activo.');
        }
        return ['ia_origen' => $origen, 'id_plan' => (int) $plan['id']];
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
    // ── Asiento manual desde Estados Financieros (origen 'ajuste_eeff') ──────
    // A diferencia de las propuestas de la IA, aquí nada se bloquea: el usuario hace el asiento
    // y responde por él. Las mismas protecciones del asistente se le muestran como avisos.

    /** Líneas máximas que se revisan (el asiento en sí lo valida Asientos Contables). */
    public const MAX_LINEAS_AVISO = 300;

    /**
     * Entrada de la revisión de avisos: fecha y líneas {id_cuenta_contable, debe, haber}.
     * @return array{fecha:string, lineas:list<array{id:int,debe:float,haber:float}>}
     */
    public static function entradaAvisosManual(array $in): array
    {
        $fecha = self::fecha((string) ($in['fecha'] ?? ''));
        if ($fecha === null) {
            throw new \InvalidArgumentException('Indique una fecha válida para el asiento.');
        }
        $lineas = [];
        foreach (array_slice(is_array($in['lineas'] ?? null) ? $in['lineas'] : [], 0, self::MAX_LINEAS_AVISO) as $l) {
            $id = (int) ($l['id_cuenta_contable'] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $lineas[] = ['id' => $id, 'debe' => max(0.0, round((float) ($l['debe'] ?? 0), 2)), 'haber' => max(0.0, round((float) ($l['haber'] ?? 0), 2))];
        }
        return ['fecha' => $fecha, 'lineas' => $lineas];
    }

    /**
     * Avisos para un asiento manual: cuentas protegidas, gastos no deducibles, cuentas de
     * impuestos o ingresos de un mes declarado y ejercicio con renta declarada.
     *
     * @param list<array{id:int,debe:float,haber:float}> $lineas
     * @param array<int,array{codigo:string,nombre:string}> $cuentas id → cuenta
     * @param array<int,array{nivel:string,motivo:string}> $protegidas
     * @param array<int,string> $noDeducibles
     * @param array<int,string> $impuestos
     * @param list<array{tipo:string,periodo:string,renta?:bool}> $declaraciones de la fecha
     * @return list<array{nivel:string,texto:string}> nivel 'alto' (rojo en el asistente) o 'medio'
     */
    public static function avisosManual(array $lineas, array $cuentas, array $protegidas, array $noDeducibles,
                                        array $impuestos, array $declaraciones, string $fecha): array
    {
        $mes = array_values(array_filter($declaraciones, fn ($d) => empty($d['renta'])));
        $txtMes = implode(' y ', array_map(fn ($d) => $d['tipo'] . ' del ' . $d['periodo'], $mes));
        $ivaDeclarado = (bool) array_filter($mes, fn ($d) => $d['tipo'] === 'IVA');
        $renta = array_values(array_filter($declaraciones, fn ($d) => !empty($d['renta'])))[0] ?? null;

        $out = [];
        $add = function (string $nivel, string $texto) use (&$out): void {
            $out[$nivel . '|' . $texto] = ['nivel' => $nivel, 'texto' => $texto];
        };
        $tocaResultadoOPatrimonio = false;
        foreach ($lineas as $l) {
            $c = $cuentas[$l['id']] ?? null;
            if ($c === null) {
                continue;
            }
            $etq = $c['codigo'] . ' ' . $c['nombre'];
            $clase = (int) substr(ltrim($c['codigo']), 0, 1);
            if ($clase >= 3 && ($l['debe'] > 0 || $l['haber'] > 0)) {
                $tocaResultadoOPatrimonio = true;
            }
            if (isset($protegidas[$l['id']])) {
                $p = $protegidas[$l['id']];
                $add($p['nivel'] === 'rojo' ? 'alto' : 'medio', "{$etq}: cuenta protegida por la empresa ({$p['motivo']}).");
            }
            if (isset($noDeducibles[$l['id']]) && $l['haber'] > 0) {
                $add('medio', "{$etq}: reduce un gasto no deducible ({$noDeducibles[$l['id']]}). Cambia la conciliación tributaria "
                    . 'y el impuesto a la renta; procede solo con el documento que lo respalde.');
            }
            if (isset($impuestos[$l['id']]) && $mes) {
                $add('alto', "{$etq}: cuenta de impuestos de un mes ya declarado ({$txtMes}). Normalmente se corrige con una declaración sustitutiva, no con un ajuste.");
            }
            if ($clase === 4 && $ivaDeclarado) {
                $add($l['debe'] > 0 ? 'alto' : 'medio', "{$etq}: " . ($l['debe'] > 0 ? 'rebaja' : 'cambia') . " ingresos de un mes con IVA declarado ({$txtMes}): revise si corresponde declaración sustitutiva.");
            }
        }
        if ($renta) {
            $anio = substr($fecha, 0, 4);
            $add($tocaResultadoOPatrimonio ? 'alto' : 'medio', "El ejercicio {$anio} ya tiene declaración de {$renta['tipo']} ({$renta['periodo']}). "
                . ($tocaResultadoOPatrimonio
                    ? 'Cambiar su resultado o su patrimonio exige declaración sustitutiva; si corrige un error, hágalo en el ejercicio en curso contra resultados acumulados (sección 10 de la NIIF para las PYMES).'
                    : 'Aunque no cambie el resultado, modifica los estados financieros que ya se presentaron con esa declaración y a la Superintendencia de Compañías.'));
        }
        $lista = array_values($out);
        usort($lista, fn ($a, $b) => ($a['nivel'] === 'alto' ? 0 : 1) <=> ($b['nivel'] === 'alto' ? 0 : 1));
        return $lista;
    }
}
