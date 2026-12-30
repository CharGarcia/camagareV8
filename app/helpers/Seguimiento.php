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

    /** Cuando una empresa sigue a sus propios clientes: los momentos salen de sus facturas. */
    public const ETAPAS_EMPRESA = [
        'bienvenida' => 'Primera compra',
        'semestral'  => 'Periódico',
        'inactivo'   => 'Dejó de comprar',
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

    public const MOTIVOS_EMPRESA = [
        'atencion' => 'Atención',
        'entrega'  => 'Entrega',
        'calidad'  => 'Calidad',
        'precio'   => 'Precio',
        'otro'     => 'Otro',
    ];

    /** Configuración con la que empieza una empresa que sigue a sus propios clientes (después la cambia). */
    public const CONFIG_EMPRESA = [
        'contacto_tipo' => 'cliente', 'dias_bienvenida' => 5, 'dias_ciclo' => 180, 'dias_inactivo' => 60, 'dias_minimo' => 60, 'cupo_diario' => 10,
        'guion_presentacion' => 'Buenos días, ¿hablo con {contacto}? Le saluda {asesor}, de {negocio}. Le llamo para saber cómo le fue con su compra y con nuestra atención.',
        'guion_modalidad'    => 'Son pocas preguntas y toman unos 3 minutos. ¿Las resolvemos ahora o prefiere que le envíe el formulario por WhatsApp o por correo?',
        'guion_cierre'       => 'Anoto lo que me comentó y lo reviso con el equipo. Le avisamos cuando tengamos respuesta. Muchas gracias por su tiempo, {contacto}.',
        // No se usan en este modo; la columna los exige.
        'guion_video' => '', 'guion_referido' => '', 'condiciones_referido' => '',
    ];

    public const PREGUNTAS_EMPRESA = [
        ['texto' => '¿Cómo se ha sentido con nosotros?', 'tipo' => 'escala5', 'etapas' => 'bienvenida,semestral,inactivo,manual', 'obligatoria' => true, 'orden' => 10],
        ['texto' => '¿Lo que compró cumplió lo que esperaba?', 'tipo' => 'opciones', 'opciones' => 'Sí|En parte|No', 'etapas' => 'bienvenida,semestral', 'orden' => 20],
        ['texto' => '¿Por qué no ha vuelto a comprarnos?', 'tipo' => 'opciones',
         'opciones' => 'No lo he necesitado|Por el precio|Por la atención|Por la entrega|Compro en otro lugar|Otro motivo', 'etapas' => 'inactivo', 'orden' => 30],
        ['texto' => '¿Tuvo algún problema con un producto, un servicio o la atención?', 'tipo' => 'dificultad', 'etapas' => 'bienvenida,semestral,inactivo,manual', 'orden' => 40],
        ['texto' => '¿Qué le gustaría que mejoremos?', 'tipo' => 'sugerencia', 'etapas' => 'bienvenida,semestral,inactivo,manual', 'orden' => 50],
        ['texto' => '¿Qué tan probable es que nos recomiende?', 'tipo' => 'escala10', 'etapas' => 'semestral', 'orden' => 60],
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
        'dificultad' => 'Problemas (crea pendientes)',
    ];

    public const FORMAS_ENTREGA = ['transferencia' => 'Transferencia', 'descuento' => 'Descuento en su suscripción'];

    /** @param bool $sistema true = la empresa vende el sistema; false = sigue a sus propios clientes */
    public static function etapas(bool $sistema): array
    {
        return $sistema ? self::ETAPAS : self::ETAPAS_EMPRESA;
    }

    public static function etapa(?string $e, bool $sistema = true): string
    {
        return self::etapas($sistema)[$e ?? ''] ?? self::ETAPAS[$e ?? ''] ?? (string) $e;
    }

    public static function motivos(bool $sistema): array
    {
        return $sistema ? self::MOTIVOS : self::MOTIVOS_EMPRESA;
    }

    public static function motivo(?string $m): string
    {
        return (self::MOTIVOS + self::MOTIVOS_EMPRESA)[$m ?? ''] ?? '';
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
    public static function correoHtml(string $saludo, array $parrafos, array $enlaces, string $firma, string $marca = 'CaMaGaRe', string $logo = ''): string
    {
        $e = static fn (string $t): string => nl2br(htmlspecialchars($t, ENT_QUOTES, 'UTF-8'));
        $img = $logo === '' ? '' : '<img src="' . htmlspecialchars($logo, ENT_QUOTES, 'UTF-8') . '" alt="" height="40" style="vertical-align:middle;margin-right:12px">';
        $html = '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:0 auto;color:#1f2937">'
            . '<div style="' . ($logo === '' ? 'background:#0f172a;color:#fff' : 'background:#fff;color:#1f2937;border:1px solid #e5e7eb;border-bottom:0')
            . ';padding:18px 22px;border-radius:10px 10px 0 0;font-size:18px;font-weight:600">' . $img . $e($marca) . '</div>'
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
