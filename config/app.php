<?php
/**
 * Configuración general del sistema.
 * PHP 8+ | Bootstrap 5+ | PostgreSQL
 *
 * SEGURIDAD: este archivo ESTÁ VERSIONADO EN GIT.
 *   - Nunca escribir aquí secretos (API keys, contraseñas, tokens).
 *   - Los valores por defecto son los SEGUROS de producción (sin depuración).
 *
 * Cada entorno ajusta lo suyo en config/local.php (no versionado, ver
 * local.php.example) o en variables de entorno. Se mezclan sobre estos valores
 * con esta prioridad:
 *
 *      variable de entorno  >  config/local.php  >  este archivo
 *
 * Así el servidor deja de tener config/app.php modificado a mano y el
 * `git pull` del despliegue ya no choca con cambios locales.
 */

declare(strict_types=1);

$defaults = [
    'name' => 'CaMaGaRe',

    // Valores por defecto = producción. En desarrollo se activan desde local.php.
    'env'   => 'production',
    'debug' => false,
    // Muestra notices/warnings en pantalla durante el login. Solo para depurar
    // en un entorno que NO sea de clientes: expone rutas, SQL y versiones.
    'show_login_errors' => false,

    'url'      => '/sistema/public',
    'timezone' => 'America/Guayaquil',

    // Consulta RUC/cédula (servicio externo). Si el VPS no alcanza la URL, ponga false y cargue datos a mano.
    'sri_identification_enabled' => true,
    'sri_identification_url'     => 'http://137.184.159.242:4000/api/sri-identification',

    'session' => [
        'name'     => 'CMG_SESSION',
        'lifetime' => 7200,
    ],

    // ── Cabeceras de seguridad (app/helpers/CabecerasSeguridad.php) ─────────
    'security' => [
        // Content-Security-Policy: 'report-only' | 'enforce' | 'off'.
        // Se arranca en 'report-only': el navegador no bloquea nada y anota las
        // violaciones en su consola (F12). Cuando se navegue el sistema completo
        // sin violaciones propias, pasar a 'enforce' desde config/local.php.
        'csp' => 'report-only',

        // Vigencia de HSTS en segundos; solo se envía bajo HTTPS. 0 lo desactiva.
        // Subir a 31536000 (1 año) cuando el certificado esté consolidado.
        'hsts_max_age' => 15552000,

        // Freno de fuerza bruta en el login (app/Services/LoginRateLimitService.php).
        // El sistema admite contraseñas de 4 caracteres, así que este bloqueo es
        // la defensa principal contra el adivinado de credenciales: sin él, probar
        // todas las combinaciones cortas es cuestión de minutos.
        'login' => [
            'activo'               => true,
            // Por cuenta: 5 fallos en 15 minutos ⇒ 15 minutos de espera.
            'max_intentos_usuario' => 5,
            'ventana_minutos'      => 15,
            'bloqueo_minutos'      => 15,
            // Por IP: frena al que va probando cédulas distintas desde el mismo sitio.
            // Holgado a propósito, para no castigar a una oficina con IP compartida.
            'max_intentos_ip'      => 20,
            'bloqueo_ip_minutos'   => 30,
            // Cuánto se conserva el historial de intentos (auditoría).
            'dias_retencion'       => 90,
        ],

        // Protección CSRF: 'log' | 'enforce' | 'off'.
        // Arranca en 'log': no rechaza nada y anota en storage/logs/csrf.log las
        // peticiones que se habrían rechazado. Si tras usar el sistema con
        // normalidad ese archivo sigue vacío, pasar a 'enforce'.
        'csrf' => 'log',

        // Firma del webhook de WhatsApp (X-Hub-Signature-256): 'si_hay_clave' | 'obligatoria'.
        // 'si_hay_clave': se valida la firma de cada empresa que registró la «Clave secreta
        // de la app» en Configuración → Whatsapp; las que aún no la registran siguen
        // recibiendo mensajes (transición). Cuando todas la tengan, pasar a 'obligatoria'
        // desde config/local.php: entonces un número sin clave no recibe nada.
        'whatsapp_firma' => 'si_hay_clave',
    ],

    // Opciones SSL del SMTP.
    // El correo se conecta por IPv4 resuelto a IP (ver _mail_resolve_ipv4_host: evita
    // que PHPMailer intente IPv6 y cuelgue hasta el timeout en droplets sin ruta IPv6).
    // Pero al conectar por IP, la verificación del NOMBRE del certificado no puede
    // coincidir (la IP no está en el CN/SAN del cert) y el TLS falla con
    // "Peer certificate CN did not match expected CN". Por eso se desactiva
    // verify_peer_name; se MANTIENE verify_peer: el certificado sigue teniendo que ser
    // válido y emitido por una CA de confianza (no acepta certificados auto-firmados).
    'mail_smtp_options' => [
        'ssl' => [
            'verify_peer'       => true,
            'verify_peer_name'  => false,
            'allow_self_signed' => false,
        ],
    ],

    // RUC del PROVEEDOR del sistema de facturación (CaMaGaRe). Resolución SRI
    // NAC-DGERCGC26-00000027, Art. 5: todo comprobante electrónico debe incluir en
    // su información adicional el RUC del proveedor del sistema. Es un valor global
    // (el proveedor es el mismo para todas las empresas); vacío = no se agrega.
    'sri_ruc_proveedor_sistema' => '1792708389001',

    // SECRETO: definir en config/local.php ('2captcha_api_key') o en la
    // variable de entorno CMG_2CAPTCHA_KEY. Nunca en este archivo.
    '2captcha_api_key' => '',

    // Suspende el modo AUTOMÁTICO de descargas SRI (cron directo y automatizaciones).
    // Se reemplaza por la "descarga asistida" (visor remoto + humano en el loop) para
    // no resolver el captcha de forma automática y evitar bloqueos del usuario en el SRI.
    // Palanca reversible: poner en false para reactivar el modo automático.
    'sri_descarga_auto_suspendida' => true,

    // Anulación en el SRI desde el botón «Anular» (docs/diseno/anulacion-sri-fase1.md).
    //   'off'        el botón anula solo en el sistema, como antes;
    //   'superadmin' solo el nivel 3 anula en el SRI (puesta en marcha: hasta confirmar
    //                con la primera anulación real qué responde el portal);
    //   'todos'      nivel 2 y 3 con permiso Modificar; nivel 1 con la casilla
    //                «Anular en el SRI» de /config/permisos-modulos.
    'sri_anulacion' => [
        'modo' => 'superadmin',
    ],

    // Binario de PHP CLI para lanzar el worker de envío en lote al SRI en segundo
    // plano (scripts/procesar_lote_sri.php). Vacío = autodetección
    // (Windows: C:\xampp\php\php.exe si existe; en otro caso 'php' del PATH).
    // Si el worker no arranca solo, indique aquí la ruta absoluta al ejecutable.
    'sri_lote_php_bin' => '',

    // CRM ↔ Instagram (API de Instagram con Instagram Login). Solo lo TÉCNICO,
    // común a todos: cada empresa registra SU app de Meta (App ID, App Secret,
    // token del webhook) en modulos/crm_configuracion → tabla crm_meta_apps.
    // Diseño: docs/diseno/crm-redes-fase1.md.
    'meta_instagram' => [
        'graph_version'        => 'v27.0',
        // Permisos que se piden al conectar una cuenta.
        'scopes' => [
            'instagram_business_basic',
            'instagram_business_manage_messages',
            'instagram_business_manage_comments',
            // Fase 3 (publicaciones y métricas): la app de Meta de la empresa debe tenerlos.
            'instagram_business_content_publish',
            'instagram_business_manage_insights',
        ],
        // Unified login (apps de Meta creadas desde nov. 2026, con ID de configuración):
        // los permisos los define la configuración en Meta; esta lista solo sirve para
        // avisar cuáles faltan. Diseño: docs/diseno/crm-redes-unified-login.md.
        'scopes_unificado' => [
            'instagram_basic',
            'instagram_manage_messages',
            'instagram_manage_comments',
            'instagram_content_publish',
            'instagram_manage_insights',
        ],
        // Campos de webhook a los que se suscribe cada cuenta conectada.
        'webhook_fields' => ['messages', 'messaging_seen', 'comments'],
    ],

    // CRM ↔ LinkedIn (publicaciones, fase 3). Solo lo técnico: cada empresa
    // registra SU app de LinkedIn (Client ID/Secret) → tabla crm_linkedin_apps.
    // 'api_version' (cabecera LinkedIn-Version, AAAAMM) debe estar dentro del año
    // de soporte de LinkedIn: revisarla al menos una vez al año.
    // Diseño: docs/diseno/crm-redes-fase3.md.
    'linkedin' => [
        'api_version'   => '202610',
        // Perfil personal: productos «Sign In with LinkedIn using OpenID Connect» + «Share on LinkedIn» (autoservicio).
        'scopes_perfil' => ['openid', 'profile', 'w_member_social'],
        // Página de empresa: «Community Management API» (requiere aprobación de LinkedIn).
        'scopes_pagina' => ['w_organization_social', 'r_organization_social', 'rw_organization_admin'],
    ],

    // Descargas Masivas (modulos/descargas-masivas): límite de documentos por
    // descarga. No hay límite de rango de fechas; se acota por CANTIDAD de
    // documentos encontrados (un año con pocos documentos es tan válido como un
    // día con muchos). 'xml' tiene un tope más alto porque solo lee detalle_xml
    // ya persistido (barato); 'pdf' y 'ambos' generan el PDF con TCPDF (más lento).
    'descargas_masivas' => [
        'max_documentos_pdf'  => 500,
        'max_documentos_xml'  => 2000,
        // Si el formato es PDF y la cantidad de documentos es <= a este umbral,
        // se entrega un solo PDF fusionado en vez de un ZIP.
        'umbral_pdf_unico'    => 20,
    ],

    // Red Contable: a quién avisa por correo cuando llega una postulación completa.
    // Uno o varios correos separados por coma. Vacío = el correo de la ficha de la empresa
    // administradora de CaMaGaRe (empresas.mail de la que tiene es_administradora_suscripciones).
    'red_contable' => [
        'correo_avisos' => '',
    ],
];

// ── config/local.php (no versionado) ─────────────────────────────────────────
$localPath = __DIR__ . '/local.php';
if (is_file($localPath)) {
    $local = require $localPath;
    if (is_array($local)) {
        // 'database' pertenece a config/database.php; no se mezcla aquí.
        unset($local['database']);
        $defaults = array_replace_recursive($defaults, $local);
    }
}

// ── Variables de entorno (última palabra) ────────────────────────────────────
$envBool = static function (string $name, ?bool $actual): ?bool {
    $raw = getenv($name);
    if ($raw === false || $raw === '') {
        return $actual;
    }
    return filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $actual;
};

$envStr = static function (string $name, string $actual): string {
    $raw = getenv($name);
    return ($raw === false || $raw === '') ? $actual : (string) $raw;
};

$defaults['env']               = $envStr('CMG_ENV', (string) $defaults['env']);
$defaults['debug']             = (bool) $envBool('CMG_DEBUG', (bool) $defaults['debug']);
$defaults['show_login_errors'] = (bool) $envBool('CMG_SHOW_LOGIN_ERRORS', (bool) $defaults['show_login_errors']);
$defaults['2captcha_api_key']  = $envStr('CMG_2CAPTCHA_KEY', (string) $defaults['2captcha_api_key']);
return $defaults;
