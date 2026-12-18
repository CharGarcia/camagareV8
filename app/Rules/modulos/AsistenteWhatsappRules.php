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

    /** Nombre del asistente: así se presenta y así firma cada respuesta por WhatsApp. */
    public const NOMBRE = 'Char';

    // ── Fase 3: documentos con confirmación ─────────────────────────────────
    /** Documentos que se pueden emitir por WhatsApp => ruta del módulo cuyo permiso «crear» exige. */
    public const DOCUMENTOS = [
        'factura'  => 'modulos/factura-venta',
        'pedido'   => 'modulos/pedidos',
        'proforma' => 'modulos/proformas',
        // Cobro de facturas de venta: crea un Ingreso (permiso Crear de Ingresos).
        'cobro'    => 'modulos/ingresos',
    ];
    public const NOMBRE_DOCUMENTO = ['factura' => 'factura', 'pedido' => 'pedido', 'proforma' => 'proforma', 'cobro' => 'cobro'];
    /** Facturas que puede cobrar un mismo cobro por WhatsApp. */
    public const MAX_FACTURAS_COBRO = 20;
    /** Minutos que una propuesta se puede confirmar con «SÍ». */
    public const MINUTOS_PROPUESTA = 10;
    /** Días antes del vencimiento de un paquete de créditos con saldo en que se avisa al usuario. */
    public const DIAS_AVISO_VENCE = 7;
    public const MAX_ITEMS_DOCUMENTO = 30;
    /** Documentos emitidos por usuario y día. */
    public const MAX_DOCUMENTOS_DIA = 30;
    /** Fotos que se leen por mensaje y tamaño máximo de cada una. */
    public const MAX_FOTOS_MENSAJE = 3;
    public const MAX_BYTES_FOTO = 5 * 1024 * 1024;
    public const MIME_FOTO = ['image/jpeg', 'image/png', 'image/webp'];

    // ── Fase 4 ──────────────────────────────────────────────────────────────
    /** Notas de voz que se transcriben por mensaje y tamaño máximo (~20 min de nota de voz). */
    public const MAX_AUDIOS_MENSAJE = 2;
    public const MAX_BYTES_AUDIO = 4 * 1024 * 1024;
    /** Formatos que acepta la transcripción (WhatsApp manda las notas de voz en audio/ogg). */
    public const MIME_AUDIO = ['audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/webm' => 'webm', 'audio/wav' => 'wav'];
    /** Períodos de los reportes programados. */
    public const PERIODOS_PROGRAMADOS = [
        'ayer'            => 'Ayer',
        'hoy'             => 'Hoy (hasta la hora de envío)',
        'semana_anterior' => 'Semana anterior (lunes a domingo)',
        'mes_en_curso'    => 'Mes en curso (hasta hoy)',
        'mes_anterior'    => 'Mes anterior',
    ];
    public const MAX_PAQUETES = 6;

    /**
     * Rango de fechas de un período de reporte programado.
     * @return array{0:string, 1:string, 2:string} [desde, hasta, texto para el mensaje]
     */
    public static function rangoPeriodo(string $periodo, ?\DateTimeImmutable $hoy = null): array
    {
        $hoy = ($hoy ?? new \DateTimeImmutable('today'))->setTime(0, 0);
        [$d, $h] = match ($periodo) {
            'hoy'             => [$hoy, $hoy],
            'semana_anterior' => [$hoy->modify('monday this week')->modify('-7 days'), $hoy->modify('monday this week')->modify('-1 day')],
            'mes_en_curso'    => [$hoy->modify('first day of this month'), $hoy],
            'mes_anterior'    => [$hoy->modify('first day of last month'), $hoy->modify('last day of last month')],
            'ayer'            => [$hoy->modify('-1 day'), $hoy->modify('-1 day')],
            default           => throw new \InvalidArgumentException('Período no válido.'),
        };
        $texto = $d == $h ? $d->format('d-m-Y') : $d->format('d-m-Y') . ' al ' . $h->format('d-m-Y');
        return [$d->format('Y-m-d'), $h->format('Y-m-d'), $texto];
    }

    /**
     * Paquetes que las empresas pueden solicitar, escritos como «50:5.00, 100:9» (créditos:precio;
     * el precio es opcional y referencial).
     * @return list<array{creditos:int, precio:?float}>
     */
    public function validarPaquetes(string $texto): array
    {
        $out = [];
        foreach (array_filter(array_map('trim', preg_split('/[,;\n]+/', $texto) ?: [])) as $parte) {
            if (!preg_match('/^(\d{1,6})(?:\s*:\s*\$?\s*(\d{1,7}(?:[.,]\d{1,2})?))?$/', $parte, $m)) {
                throw new \InvalidArgumentException("Paquete no válido: «{$parte}». Escríbalos como créditos:precio, p. ej. 50:5.00, 100:9.00");
            }
            $c = (int) $m[1];
            if ($c < 1 || $c > 100000) {
                throw new \InvalidArgumentException('Cada paquete debe tener entre 1 y 100.000 créditos.');
            }
            $out[$c] = ['creditos' => $c, 'precio' => isset($m[2]) && $m[2] !== '' ? round((float) str_replace(',', '.', $m[2]), 2) : null];
        }
        if (count($out) > self::MAX_PAQUETES) {
            throw new \InvalidArgumentException('Máximo ' . self::MAX_PAQUETES . ' paquetes.');
        }
        ksort($out);
        return array_values($out);
    }

    /** Nombre de una plantilla de Meta: minúsculas, números y guion bajo. */
    public function validarPlantilla(string $nombre, string $idioma): array
    {
        $nombre = trim($nombre);
        $idioma = trim($idioma) !== '' ? trim($idioma) : 'es';
        if ($nombre !== '' && !preg_match('/^[a-z0-9_]{1,100}$/', $nombre)) {
            throw new \InvalidArgumentException('El nombre de la plantilla solo lleva minúsculas, números y guion bajo, como en Meta.');
        }
        if (!preg_match('/^[a-z]{2}(_[A-Z]{2})?$/', $idioma)) {
            throw new \InvalidArgumentException('El idioma de la plantilla se escribe como en Meta: es, es_EC, en_US…');
        }
        return ['plantilla_reporte' => $nombre !== '' ? $nombre : null, 'plantilla_reporte_idioma' => $idioma];
    }

    /** Respuestas que confirman la propuesta pendiente (sin pasar por la IA). */
    public static function esConfirmacion(string $texto): bool
    {
        $t = self::normalizarRespuesta($texto);
        return in_array($t, ['si', 'sí', 'si emitir', 'sí emitir', 'confirmo', 'confirmar', 'si confirmo', 'sí confirmo', 'emitir', 'si enviar', 'sí enviar'], true);
    }

    /**
     * Respuesta con solo el número de una opción de la propuesta: «1» = SÍ, «2» = NO
     * (también «1.», «opción 2», «#1»). null si no es eso.
     */
    public static function respuestaNumerada(string $texto): ?string
    {
        $t = preg_replace('/^(opcion|opción|op|numero|número|nro|no|n)\s*/u', '', self::normalizarRespuesta(str_replace('#', '', $texto)));
        return match ($t) { '1' => 'si', '2' => 'no', default => null };
    }

    /**
     * Pie de una propuesta: las dos opciones numeradas (1 = SÍ, 2 = NO), para que el usuario
     * responda con el número o con la palabra.
     */
    public static function opcionesSiNo(string $si, string $no, bool $vence = true): string
    {
        return "Responde con el número:\n*1* — SÍ, {$si}\n*2* — NO, {$no}"
            . ($vence ? "\n_(Vence en " . self::MINUTOS_PROPUESTA . ' min.)_' : '');
    }

    /** Respuestas que cancelan la propuesta pendiente. */
    public static function esCancelacion(string $texto): bool
    {
        return in_array(self::normalizarRespuesta($texto), ['no', 'cancelar', 'cancela', 'cancelado', 'no gracias', 'anular propuesta'], true);
    }

    private static function normalizarRespuesta(string $texto): string
    {
        $t = mb_strtolower(trim($texto));
        $t = preg_replace('/[¡!¿?.,;:*_~"\']+/u', '', $t);
        return trim(preg_replace('/\s+/u', ' ', (string) $t));
    }

    /**
     * Documentos por WhatsApp (pestaña General): cuáles se permiten, la serie de cada uno,
     * la forma de pago de las facturas y el monto máximo. Una serie debe ser un punto de
     * emisión activo de la empresa ($puntos = ids válidos).
     */
    public function validarDocumentosEmpresa(array $in, array $puntos, array $formasPago, bool $conCobro = true): array
    {
        $out = [];
        foreach (array_keys(self::DOCUMENTOS) as $tipo) {
            if ($tipo === 'cobro' && !$conCobro) {
                continue;   // SQL de cobros aún no aplicado: sin columnas donde guardarlo
            }
            $permite = filter_var($in["permite_{$tipo}"] ?? false, FILTER_VALIDATE_BOOLEAN);
            $punto = (int) ($in["id_punto_{$tipo}"] ?? 0);
            if ($punto > 0 && !in_array($punto, $puntos, true)) {
                throw new \InvalidArgumentException('La serie elegida para ' . self::NOMBRE_DOCUMENTO[$tipo] . ' no es un punto de emisión activo de la empresa.');
            }
            if ($permite && $punto <= 0) {
                throw new \InvalidArgumentException('Elija la serie con la que se emitirá cada ' . self::NOMBRE_DOCUMENTO[$tipo] . ' por WhatsApp.');
            }
            $out["permite_{$tipo}"] = $permite ? 'true' : 'false';   // PDO: false llegaría como cadena vacía
            $out["id_punto_{$tipo}"] = $punto > 0 ? $punto : null;
        }
        $fp = trim((string) ($in['forma_pago_factura'] ?? '01'));
        if (!isset($formasPago[$fp])) {
            throw new \InvalidArgumentException('Forma de pago no válida.');
        }
        $out['forma_pago_factura'] = $fp;
        $monto = trim(str_replace(',', '.', (string) ($in['monto_maximo_documento'] ?? '')));
        if ($monto !== '' && (!is_numeric($monto) || (float) $monto <= 0)) {
            throw new \InvalidArgumentException('El monto máximo debe ser mayor que cero, o quedar vacío (sin límite).');
        }
        $out['monto_maximo_documento'] = $monto !== '' ? round((float) $monto, 2) : null;
        return $out;
    }

    /**
     * Facturas que la IA propone cobrar: [{numero, monto?}]. Sin monto = el saldo completo.
     * Los números se buscan entre las pendientes del cliente en el Service.
     * @return list<array{numero:string, monto:?float}>
     */
    public function validarCobros(mixed $facturas): array
    {
        if (!is_array($facturas) || !$facturas) {
            throw new \InvalidArgumentException('Indica al menos una factura (su número) a cobrar.');
        }
        if (count($facturas) > self::MAX_FACTURAS_COBRO) {
            throw new \InvalidArgumentException('Máximo ' . self::MAX_FACTURAS_COBRO . ' facturas por cobro desde WhatsApp.');
        }
        $out = [];
        foreach (array_values($facturas) as $i => $f) {
            $num = preg_replace('/[^0-9]/', '', (string) (is_array($f) ? ($f['numero'] ?? '') : $f));
            if ($num === '' || ltrim($num, '0') === '') {
                throw new \InvalidArgumentException('Factura ' . ($i + 1) . ': falta el número.');
            }
            $monto = is_array($f) ? ($f['monto'] ?? null) : null;
            if ($monto !== null && $monto !== '') {
                if (!is_numeric($monto) || (float) $monto <= 0) {
                    throw new \InvalidArgumentException('Factura ' . ($i + 1) . ': el monto debe ser mayor que cero.');
                }
                $monto = round((float) $monto, 2);
            } else {
                $monto = null;
            }
            $out[] = ['numero' => $num, 'monto' => $monto];
        }
        return $out;
    }

    /**
     * Ítems que propone la IA: [{id_producto, cantidad, precio_unitario?}]. Devuelve la lista
     * limpia; los productos se revisan contra el catálogo en el Service.
     */
    public function validarItems(mixed $items): array
    {
        if (!is_array($items) || !$items) {
            throw new \InvalidArgumentException('Indica al menos un producto (id_producto de buscar_producto) con su cantidad.');
        }
        if (count($items) > self::MAX_ITEMS_DOCUMENTO) {
            throw new \InvalidArgumentException('Máximo ' . self::MAX_ITEMS_DOCUMENTO . ' líneas por documento desde WhatsApp.');
        }
        $out = [];
        foreach (array_values($items) as $i => $it) {
            $id = (int) ($it['id_producto'] ?? 0);
            $cant = $it['cantidad'] ?? null;
            // Servicio nuevo (registro libre): nombre sin espacios dobles, como la factura.
            $nuevo = trim((string) preg_replace('/\s+/u', ' ', (string) ($it['servicio_nuevo'] ?? '')));
            if ($id <= 0 && $nuevo === '') {
                throw new \InvalidArgumentException('Línea ' . ($i + 1) . ': falta id_producto (búscalo con buscar_producto).');
            }
            if ($id <= 0) {
                if (mb_strlen($nuevo) < 3 || mb_strlen($nuevo) > 300) {
                    throw new \InvalidArgumentException('Línea ' . ($i + 1) . ': el nombre del servicio nuevo debe tener entre 3 y 300 caracteres.');
                }
                $pr = $it['precio_unitario'] ?? null;
                if (!is_numeric($pr) || (float) $pr <= 0) {
                    throw new \InvalidArgumentException('Línea ' . ($i + 1) . ': para crear el servicio «' . $nuevo . '» pregúntale al usuario el precio sin IVA.');
                }
            }
            if (!is_numeric($cant) || (float) $cant <= 0 || (float) $cant > 1000000) {
                throw new \InvalidArgumentException('Línea ' . ($i + 1) . ': la cantidad debe ser mayor que cero.');
            }
            $precio = $it['precio_unitario'] ?? null;
            if ($precio !== null && $precio !== '' && (!is_numeric($precio) || (float) $precio < 0)) {
                throw new \InvalidArgumentException('Línea ' . ($i + 1) . ': precio no válido.');
            }
            $out[] = ['id_producto' => $id, 'servicio_nuevo' => $id > 0 ? null : $nuevo, 'cantidad' => round((float) $cant, 4),
                'precio_unitario' => $precio === null || $precio === '' ? null : round((float) $precio, 6)];
        }
        return $out;
    }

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

    /**
     * Cómo quiere el usuario una consulta de saldos o ventas: 'pantalla' (en el chat),
     * 'excel' o 'pdf'. null si no lo dijo (hay que preguntarle).
     */
    public static function formatoSalida(string $texto): ?string
    {
        $t = self::normalizarTexto($texto);
        return match (true) {
            $t === '' => null,
            (bool) preg_match('/excel|xls|hoja/', $t) => 'excel',
            (bool) preg_match('/pdf/', $t) => 'pdf',
            (bool) preg_match('/pantalla|chat|aqui|texto|mensaje|whatsapp/', $t) => 'pantalla',
            default => null,
        };
    }

    /**
     * Operación de un cobro por una forma de tipo BANCO, como en Ingresos:
     * TRANSFERENCIA, DEPOSITO o CHEQUE. null si el texto no es ninguna.
     */
    public static function operacionBancaria(string $texto): ?string
    {
        $t = self::normalizarTexto($texto);
        return match (true) {
            $t === '' => null,
            (bool) preg_match('/^transf|transferencia|^spi\b/', $t) => 'TRANSFERENCIA',
            (bool) preg_match('/^deposit|deposito/', $t) => 'DEPOSITO',
            (bool) preg_match('/^cheque/', $t) => 'CHEQUE',
            default => null,
        };
    }

    /**
     * Fecha de cobro de un cheque: AAAA-MM-DD, DD-MM-AAAA, DD/MM/AAAA u «hoy»; como en Ingresos,
     * no más de un año adelante. Devuelve AAAA-MM-DD o null si no es válida.
     */
    public static function fechaCobroCheque(string $texto): ?string
    {
        $t = trim(mb_strtolower($texto));
        if ($t === 'hoy' || $t === 'al dia' || $t === 'al día') {
            return date('Y-m-d');
        }
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $t, $m)) {
            [$a, $mes, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$#', $t, $m)) {
            [$d, $mes, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }
        if (!checkdate($mes, $d, $a)) {
            return null;
        }
        $f = sprintf('%04d-%02d-%02d', $a, $mes, $d);
        return $f > date('Y-m-d', strtotime('+1 year')) ? null : $f;
    }

    /** Minúsculas, sin tildes ni signos, espacios simples (para comparar nombres y comandos). */
    public static function normalizarTexto(string $texto): string
    {
        $t = strtr(mb_strtolower(trim($texto)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9ñ ]+/u', ' ', $t)));
    }

    /**
     * ¿Pide cambiar de empresa? null = no es un pedido de cambio; '' = sin decir a cuál
     * («cambiar empresa», «empresas»); otro texto = la empresa pedida (número de la lista o nombre):
     * «cambiar a Ferretería Sur», «cambiar empresa 3», «empresa 2», «trabajar con Sur».
     */
    public static function pedidoCambioEmpresa(string $texto): ?string
    {
        $t = self::normalizarTexto($texto);
        if ($t === '' || mb_strlen($t) > 80) {
            return null;
        }
        if (preg_match('/^(cambiar|cambia|cambio)?( de)? ?(empresa|empresas)$/', $t)) {
            return '';
        }
        if (preg_match('/^(?:cambiar|cambia|cambiame|cambio|pasar|pasame|pasate)(?: de empresa| empresa)? (?:a|con)(?: la)?(?: empresa)? (.+)$/', $t, $m)
            || preg_match('/^(?:cambiar|cambia|cambio)(?: de)? empresa (.+)$/', $t, $m)
            || preg_match('/^(?:trabajar|trabajemos|usar|usemos)(?: con)?(?: la)? empresa (.+)$/', $t, $m)
            || preg_match('/^(?:trabajar|trabajemos) con (.+)$/', $t, $m)
            || preg_match('/^empresa (.+)$/', $t, $m)) {
            return trim($m[1]);
        }
        return null;
    }

    /**
     * Busca la empresa pedida en la lista del usuario: por número de la lista, por nombre exacto o
     * por parte del nombre (sin tildes). Devuelve la empresa, o null si no hay una sola que coincida.
     */
    public static function elegirEmpresa(array $empresas, string $pedido): ?array
    {
        $p = self::normalizarTexto($pedido);
        if ($p === '') {
            return null;
        }
        if (preg_match('/^\d{1,2}$/', $p)) {
            return $empresas[(int) $p - 1] ?? null;
        }
        $parciales = [];
        foreach ($empresas as $e) {
            $n = self::normalizarTexto((string) $e['nombre']);
            if ($n === $p) {
                return $e;
            }
            if (mb_strlen($p) >= 3 && str_contains($n, $p)) {
                $parciales[] = $e;
            }
        }
        return count($parciales) === 1 ? $parciales[0] : null;
    }

    /**
     * ¿El usuario pregunta por el saldo de créditos del asistente? («créditos», «¿cuántos créditos
     * me quedan?», «saldo de tokens»…). Se atiende sin IA y sin cobrar. No confunde las notas de
     * crédito ni las ventas a crédito.
     */
    public static function esConsultaCreditos(string $texto): bool
    {
        $t = strtr(mb_strtolower(trim($texto)), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
        $t = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9ñ ]+/u', ' ', $t)));
        if ($t === '' || mb_strlen($t) > 60 || !preg_match('/\b(creditos?|tokens?)\b/', $t)) {
            return false;
        }
        if (preg_match('/\bnotas?\b|\ba credito\b|\bcliente|\bfactura/', $t)) {
            return false;
        }
        if (preg_match('/^(mis |mi |ver |consultar |saldo de |saldo |mi saldo de )*(creditos?|tokens?)( disponibles| del asistente| de whatsapp)?$/', $t)) {
            return true;
        }
        return (bool) preg_match('/cuantos (creditos|tokens)|(creditos|tokens) (me )?(quedan|tengo|hay|disponibles)|saldo de (creditos|tokens)|(creditos|tokens) del asistente/', $t);
    }

    /**
     * «VINCULAR123456» → '123456'; cualquier otro texto → null.
     * Tolera cómo lo escribe la gente: mayúsculas o minúsculas, tildes, espacios, guiones o signos
     * en cualquier parte («Vincular 123 456», «vincular: 123-456.», «*VINCULAR123456*»).
     * La palabra VINCULAR es obligatoria: seis dígitos solos podrían ser otra cosa.
     */
    public static function codigoVinculacion(string $texto): ?string
    {
        if (mb_strlen($texto) > 60) {
            return null;
        }
        $t = strtr(mb_strtolower($texto), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u']);
        $t = preg_replace('/[^a-z0-9]+/', '', $t);
        return preg_match('/^vincular(\d{6})$/', (string) $t, $m) ? $m[1] : null;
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
