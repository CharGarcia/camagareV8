<?php

declare(strict_types=1);

namespace App\Rules\modulos;

/**
 * Validaciones del asistente por WhatsApp (docs/diseno/asistente-whatsapp.md).
 * Lanza \InvalidArgumentException con un mensaje para el usuario.
 */
class AsistenteWhatsappRules
{
    public const MODOS = ['apagado', 'compartido', 'propio'];

    /** Modelos ofrecidos para el modo compartido (decisión 5: Haiku por defecto). */
    public const MODELOS = [
        'claude-haiku-5-5'  => 'Claude Haiku 5.5 (el más económico)',
        'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
        'claude-opus-5-5'   => 'Claude Opus 5.5 (el más capaz)',
    ];

    /** Mensajes por minuto de un mismo usuario antes de frenar. */
    public const MAX_MENSAJES_MINUTO = 10;
    /** Turnos sin crédito (charla sin consultar datos) por usuario y día. */
    public const MAX_TURNOS_SIN_CREDITO_DIA = 40;
    /** Intentos fallidos de vinculación por teléfono en una hora. */
    public const MAX_INTENTOS_VINCULACION = 5;
    public const MINUTOS_CODIGO = 15;
    /** Reportes en Excel/PDF (fase 2): por mensaje y por usuario y día. */
    public const MAX_REPORTES_MENSAJE = 2;
    public const MAX_REPORTES_DIA = 20;

    /**
     * Teléfono a solo dígitos con código de país. Un celular ecuatoriano escrito como
     * 09XXXXXXXX se convierte a 5939XXXXXXXX. Devuelve '' si no es válido.
     */
    public static function normalizarTelefono(string $tel): string
    {
        $d = preg_replace('/\D+/', '', $tel) ?? '';
        if (strlen($d) === 10 && str_starts_with($d, '09')) {
            $d = '593' . substr($d, 1);
        }
        return (strlen($d) >= 8 && strlen($d) <= 15) ? $d : '';
    }

    /** «VINCULAR 123456» → '123456'; cualquier otro texto → null. */
    public static function codigoVinculacion(string $texto): ?string
    {
        return preg_match('/^\s*vincular\s*(\d{6})\s*$/iu', $texto, $m) ? $m[1] : null;
    }

    /** @return array<string, mixed> campos limpios para asistente_config_global (sin secretos) */
    public function validarConfigGlobal(array $in): array
    {
        $modelo = trim((string) ($in['ia_modelo'] ?? 'claude-haiku-5-5'));
        if (!isset(self::MODELOS[$modelo])) {
            throw new \InvalidArgumentException('Elija un modelo de la lista.');
        }
        $numero = trim((string) ($in['numero_visible'] ?? ''));
        if ($numero !== '') {
            $numero = self::normalizarTelefono($numero);
            if ($numero === '') {
                throw new \InvalidArgumentException('El número visible no es válido. Escríbalo con el código de país, p. ej. 593991234567.');
            }
        }
        $tope = trim(str_replace(',', '.', (string) ($in['tope_usd_mes'] ?? '')));
        if ($tope !== '' && (!is_numeric($tope) || (float) $tope < 0)) {
            throw new \InvalidArgumentException('El tope mensual debe ser un valor en dólares mayor o igual a cero.');
        }
        foreach (['phone_number_id', 'waba_id'] as $c) {
            $v = trim((string) ($in[$c] ?? ''));
            if ($v !== '' && !preg_match('/^\d{5,30}$/', $v)) {
                throw new \InvalidArgumentException('Los identificadores de Meta solo llevan números.');
            }
        }
        return [
            'phone_number_id' => trim((string) ($in['phone_number_id'] ?? '')) ?: null,
            'waba_id'         => trim((string) ($in['waba_id'] ?? '')) ?: null,
            'numero_visible'  => $numero !== '' ? $numero : null,
            'ia_proveedor'    => 'anthropic',
            'ia_modelo'       => $modelo,
            'tope_usd_mes'    => $tope === '' ? null : round((float) $tope, 2),
        ];
    }

    /** @return array{nombre:string, creditos:int, activo:bool, orden:int} */
    public function validarPlan(array $in): array
    {
        $nombre = trim((string) ($in['nombre'] ?? ''));
        if ($nombre === '' || mb_strlen($nombre) > 60) {
            throw new \InvalidArgumentException('Escriba el nombre del plan (hasta 60 caracteres).');
        }
        $creditos = filter_var($in['creditos_mes'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 1000000]]);
        if ($creditos === false) {
            throw new \InvalidArgumentException('Los créditos por mes deben ser un número entero desde 0.');
        }
        return [
            'nombre'   => $nombre,
            'creditos' => (int) $creditos,
            'activo'   => filter_var($in['activo'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'orden'    => (int) ($in['orden'] ?? 0),
        ];
    }

    /** Asignación del superadmin: modo y plan. */
    public function validarAsignacion(string $modo, ?int $idPlan, ?array $plan): array
    {
        if (!in_array($modo, self::MODOS, true)) {
            throw new \InvalidArgumentException('Modo no válido.');
        }
        if ($modo === 'compartido' && (!$plan || !in_array($plan['activo'], [true, 't', 'true', 1, '1'], true))) {
            throw new \InvalidArgumentException('Para el modo compartido elija un plan activo.');
        }
        return ['modo' => $modo, 'id_plan' => $modo === 'compartido' ? $idPlan : null];
    }

    /**
     * Ajustes que hace la propia empresa. Un modo compartido lo decide el superadmin:
     * la empresa no puede activarlo ni cambiarlo desde aquí.
     */
    public function validarConfigEmpresa(array $in, ?array $actual): array
    {
        $modoActual = (string) ($actual['modo'] ?? 'apagado');
        $modo = trim((string) ($in['modo'] ?? $modoActual));
        if ($modoActual === 'compartido') {
            $modo = 'compartido';
        } elseif (!in_array($modo, ['apagado', 'propio'], true)) {
            throw new \InvalidArgumentException('El modo compartido lo activa CaMaGaRe. Aquí puede elegir apagado o propio.');
        }

        $limite = trim((string) ($in['limite_creditos_propio'] ?? ''));
        if ($limite !== '' && filter_var($limite, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
            throw new \InvalidArgumentException('El límite de créditos debe ser un número entero desde 0, o quedar vacío.');
        }

        [$desde, $hasta] = [trim((string) ($in['hora_desde'] ?? '')), trim((string) ($in['hora_hasta'] ?? ''))];
        if (($desde === '') !== ($hasta === '')) {
            throw new \InvalidArgumentException('Indique la hora de inicio y la de fin, o deje las dos vacías (todo el día).');
        }
        foreach ([$desde, $hasta] as $h) {
            if ($h !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', substr($h, 0, 5))) {
                throw new \InvalidArgumentException('Escriba las horas como HH:MM.');
            }
        }
        if ($desde !== '' && substr($desde, 0, 5) === substr($hasta, 0, 5)) {
            throw new \InvalidArgumentException('La hora de inicio y la de fin no pueden ser iguales.');
        }

        return [
            'modo'                   => $modo,
            'limite_creditos_propio' => $modo === 'propio' && $limite !== '' ? (int) $limite : null,
            'hora_desde'             => $desde !== '' ? substr($desde, 0, 5) : null,
            'hora_hasta'             => $hasta !== '' ? substr($hasta, 0, 5) : null,
        ];
    }

    /** ¿La hora está dentro del horario de la empresa? Sin horario: siempre. Admite cruzar la medianoche. */
    public static function dentroDeHorario(?array $config, ?\DateTimeInterface $ahora = null): bool
    {
        $desde = substr((string) ($config['hora_desde'] ?? ''), 0, 5);
        $hasta = substr((string) ($config['hora_hasta'] ?? ''), 0, 5);
        if ($desde === '' || $hasta === '') {
            return true;
        }
        $h = ($ahora ?? new \DateTimeImmutable())->format('H:i');
        return $desde < $hasta ? ($h >= $desde && $h < $hasta) : ($h >= $desde || $h < $hasta);
    }

    /** Créditos de un paquete o ajuste. */
    public function validarCreditos(mixed $v): int
    {
        $n = filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
        if ($n === false) {
            throw new \InvalidArgumentException('Los créditos deben ser un número entero mayor que cero.');
        }
        return (int) $n;
    }
}
