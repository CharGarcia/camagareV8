<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Seguimiento a clientes (postventa): catálogos, etiquetas y textos comunes a la
 * pantalla del asesor, el formulario público y las exportaciones.
 * Diseño: docs/diseno/seguimiento-clientes.md
 */
final class Seguimiento
{
    public const RUTA = 'modulos/seguimiento-clientes';

    public const ETAPAS = [
        'bienvenida' => 'Primeros días',
        'mes'        => 'Primer mes',
        'semestral'  => 'Periódico',
        'inactivo'   => 'Dejó de usar',
        'manual'     => 'Manual',
    ];

    /** clave => [etiqueta, color] */
    public const ESTADOS = [
        'pendiente'     => ['Por llamar', 'primary'],
        'enviado'       => ['Formulario enviado', 'info'],
        'completado'    => ['Completado', 'success'],
        'sin_respuesta' => ['Sin respuesta', 'secondary'],
        'no_desea'      => ['No desea llamadas', 'dark'],
        'cancelado'     => ['Cancelado', 'secondary'],
    ];

    public const RESULTADOS = [
        'contesto'       => 'Contestó',
        'no_contesto'    => 'No contestó',
        'llamar_despues' => 'Llamar después',
        'equivocado'     => 'Número equivocado',
        'no_desea'       => 'No desea llamadas',
        'enlace'         => 'Se envió el formulario',
        'recordatorio'   => 'Se envió un recordatorio',
    ];

    public const MOTIVOS = [
        'error'        => 'Error del sistema',
        'capacitacion' => 'No sabe cómo usarlo',
        'lentitud'     => 'Está lento',
        'otro'         => 'Otro',
    ];

    public const TIPOS_PENDIENTE = ['problema' => 'Problema', 'sugerencia' => 'Sugerencia'];

    public const ESTADOS_PENDIENTE = [
        'abierto'    => ['Abierto', 'danger'],
        'en_proceso' => ['En proceso', 'warning'],
        'resuelto'   => ['Resuelto', 'success'],
        'descartado' => ['Descartado', 'secondary'],
    ];

    public const ESTADOS_REFERIDO = [
        'registrado'  => ['Registrado', 'primary'],
        'contactado'  => ['Contactado', 'info'],
        'contrato'    => ['Contrató', 'warning'],
        'por_pagar'   => ['Comisión por pagar', 'danger'],
        'pagada'      => ['Comisión pagada', 'success'],
        'no_contrato' => ['No contrató', 'secondary'],
        'vencido'     => ['Vencido', 'secondary'],
        'no_valido'   => ['No válido', 'dark'],
    ];

    public const TIPOS_PREGUNTA = [
        'escala5'    => 'Calificación del 1 al 5 (cuenta para la calificación)',
        'escala10'   => 'Recomendación del 0 al 10',
        'opciones'   => 'Opciones',
        'texto'      => 'Texto libre',
        'sugerencia' => 'Sugerencia (crea un pendiente)',
        'dificultad' => 'Dificultad por módulo (crea pendientes)',
    ];

    public const FORMAS_ENTREGA = ['transferencia' => 'Transferencia', 'descuento' => 'Descuento en su suscripción'];

    public static function etapa(?string $e): string
    {
        return self::ETAPAS[$e ?? ''] ?? (string) $e;
    }

    /** @param array<string,array{0:string,1:string}> $catalogo */
    public static function badge(array $catalogo, ?string $clave): string
    {
        [$txt, $color] = $catalogo[$clave ?? ''] ?? [(string) $clave, 'secondary'];
        return '<span class="badge bg-' . $color . ' bg-opacity-10 text-' . $color . ' border border-' . $color
            . ' border-opacity-25">' . htmlspecialchars($txt, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    /** Reemplaza {contacto}, {empresa}… en un texto del guion. */
    public static function texto(string $plantilla, array $datos): string
    {
        $pares = [];
        foreach ($datos as $k => $v) {
            $pares['{' . $k . '}'] = (string) $v;
        }
        return strtr($plantilla, $pares);
    }

    /** 20.00 → «20»; 12.50 → «12,5». */
    public static function numero($n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');
    }

    public static function fecha($f, bool $hora = true): string
    {
        return empty($f) ? '' : date($hora ? 'd-m-Y H:i:s' : 'd-m-Y', strtotime((string) $f));
    }

    /** Teléfono de Ecuador en formato internacional para wa.me, o '' si no sirve. */
    public static function telefonoWa(?string $tel): string
    {
        $crudo = trim((string) $tel);
        $n = preg_replace('/\D/', '', $crudo) ?? '';
        if (str_starts_with($n, '00')) {
            $n = substr($n, 2);
        }
        if (preg_match('/^09\d{8}$/', $n)) {
            return '593' . substr($n, 1);
        }
        if (preg_match('/^9\d{8}$/', $n) && !str_starts_with($crudo, '+')) {
            return '593' . $n;
        }
        if (preg_match('/^5930?9\d{8}$/', $n)) {
            return '593' . substr($n, -9);
        }
        // Otro país: solo si viene completo con código internacional.
        return str_starts_with($crudo, '+') && strlen($n) >= 9 && strlen($n) <= 15 ? $n : '';
    }

    public static function urlWa(string $telefonoWa, string $mensaje): string
    {
        return 'https://wa.me/' . $telefonoWa . '?text=' . rawurlencode($mensaje);
    }

    /**
     * Cuerpo HTML de los correos del módulo.
     * @param string[] $parrafos
     * @param array<int,array{0:string,1:string}> $enlaces [texto, url]
     */
    public static function correoHtml(string $saludo, array $parrafos, array $enlaces, string $firma): string
    {
        $e = static fn (string $t): string => nl2br(htmlspecialchars($t, ENT_QUOTES, 'UTF-8'));
        $html = '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:0 auto;color:#1f2937">'
            . '<div style="background:#0f172a;color:#fff;padding:18px 22px;border-radius:10px 10px 0 0;font-size:18px;font-weight:600">CaMaGaRe</div>'
            . '<div style="border:1px solid #e5e7eb;border-top:0;padding:22px;border-radius:0 0 10px 10px"><p style="margin-top:0">' . $e($saludo) . '</p>';
        foreach ($parrafos as $p) {
            $html .= '<p>' . $e($p) . '</p>';
        }
        foreach ($enlaces as [$txt, $url]) {
            $html .= '<p style="margin:18px 0"><a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8')
                . '" style="background:#0d6efd;color:#fff;text-decoration:none;padding:11px 20px;border-radius:8px;display:inline-block;font-weight:600">'
                . $e($txt) . '</a></p>';
        }
        return $html . '<p style="margin-bottom:0">' . $e($firma) . '</p></div></div>';
    }
}
