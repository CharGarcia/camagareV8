<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Cache;
use App\models\PermisoSubmodulo;
use App\repositories\ContadoresNavbarRepository;
use App\repositories\TareaRepository;
use App\Services\modulos\ControlBancarioService;

/**
 * Orquesta los contadores del navbar: consulta (una sola), caché en APCu y
 * filtrado por permisos de módulo.
 *
 * Estrategia de caché (para que la BD quede casi en reposo bajo polling):
 *   - Contadores por empresa: clave por empresa, compartida por todos sus usuarios.
 *     Se invalida por evento cuando se escribe en una tabla relevante (ver LogSistemaService).
 *   - Permisos del navbar: clave por empresa+usuario (cambian poco → TTL más largo).
 *   - Tareas: global por usuario.
 * Si APCu no está disponible, todo se calcula en vivo (sin caché) sin romperse.
 */
class ContadoresNavbarService
{
    /** TTL de respaldo de los contadores (segundos). La invalidación por evento da frescura inmediata. */
    private const TTL_CONTADORES = 30;
    /** TTL de los permisos evaluados (cambian rara vez). */
    private const TTL_PERMISOS = 60;

    /**
     * Contador => ruta MVC del módulo (para checar permiso 'ver').
     * 'tareas_alertas' NO está aquí: es global por usuario (solo requiere sesión).
     */
    public const RUTAS_MODULO = [
        'facturas_borrador'            => 'modulos/factura-venta',
        'liquidaciones_borrador'       => 'modulos/liquidacion-compra',
        'retenciones_compras_borrador' => 'modulos/retenciones_compras',
        'notas_credito_borrador'       => 'modulos/notas_credito',
        'guias_remision_borrador'      => 'modulos/guias_remision',
        'ordenes_compra_borrador'      => 'modulos/ordenes-compra',
        'pedidos_pendientes'           => 'modulos/pedidos',
        'factura_express_pendientes'   => 'modulos/factura-express-solicitudes',
        'carwash_borrador'             => 'modulos/car-wash',
        'firmas_por_atender'           => 'modulos/firmas_electronicas',
        'whatsapp_unread'              => self::RUTA_WHATSAPP,
    ];

    /**
     * Tipo de novedad SRI => ruta MVC del módulo (para permiso 'ver').
     * Las claves coinciden con las que devuelve ContadoresNavbarRepository::getNovedadesSri().
     */
    public const NOVEDAD_RUTAS = [
        'facturas'            => 'modulos/factura-venta',
        'liquidaciones'       => 'modulos/liquidacion-compra',
        'retenciones_compras' => 'modulos/retenciones_compras',
        'notas_credito'       => 'modulos/notas_credito',
        'guias_remision'      => 'modulos/guias_remision',
    ];

    /** Ruta MVC del módulo de empresa (aviso de suscripción/vigencia del sistema). */
    public const RUTA_EMPRESA = 'modulos/empresa';

    /** Umbral BASE en días para avisar que la suscripción está por vencer (semestral/anual/manual). */
    private const UMBRAL_VIGENCIA_DIAS = 15;

    /** Umbral en días para avisar que la firma electrónica está por caducar (incluye caducadas). */
    private const UMBRAL_FIRMA_DIAS = 5;
    /** Asistente por WhatsApp: aviso desde el 80 % de los créditos o del tope global. */
    public const RUTA_ASISTENTE = 'modulos/asistente-whatsapp-config';
    private const UMBRAL_ASISTENTE_PCT = 80;

    /** Ruta MVC del módulo de suscripciones (aviso para la empresa ADMINISTRADORA). */
    public const RUTA_SUSCRIPCIONES = 'modulos/suscripciones';

    /**
     * Ruta MVC de la bandeja de soporte (badge solo para el equipo que atiende).
     * NO va en permisosNavbar(): ese permiso se evalúa contra la empresa activa y
     * el de soporte vale desde cualquier empresa del usuario, así que lo resuelve
     * SoporteChatService::esAgente() con su propia caché.
     */
    public const RUTA_SOPORTE = 'modulos/soporte-chat';

    /** Ruta MVC del chat de WhatsApp (ícono siempre visible para quien lo tiene). */
    public const RUTA_WHATSAPP = 'modulos/whatsapp-chat';

    /**
     * Ruta MVC de Control Bancario: el aviso de cheques posfechados se muestra a quien puede
     * verlo, porque el clic abre ahí el modal "Cheques Posfechados".
     */
    public const RUTA_CONTROL_BANCARIO = 'modulos/control-bancario';

    /** CRM: la Bandeja social (mensajes de Instagram) y el embudo (actividades vencidas). */
    public const RUTA_BANDEJA_SOCIAL = 'modulos/bandeja_social';
    public const RUTA_CRM = 'modulos/crm';

    /** Ventana en días para "suscripciones por vencer" (cobros próximos de los clientes). */
    private const DIAS_SUSCRIPCIONES_POR_VENCER = 7;

    /** Tope de tareas por grupo (vencidas / por vencer) en la lista de la campana; el resto se ve en el módulo. */
    private const LIMITE_LISTA_TAREAS = 15;

    /**
     * Umbral de aviso ESCALADO según la periodicidad de la suscripción.
     * Evita que una suscripción mensual mantenga el badge encendido todo el mes
     * (su próximo cobro siempre está a ≤ ~30 días).
     */
    private function umbralVigencia(?int $meses): int
    {
        if ($meses === null) {
            return self::UMBRAL_VIGENCIA_DIAS; // manual / sin periodicidad
        }
        if ($meses <= 1) {
            return 5;   // mensual → avisar solo en los últimos 5 días (o vencida)
        }
        if ($meses <= 3) {
            return 10;  // trimestral
        }
        return self::UMBRAL_VIGENCIA_DIAS; // semestral / anual → 15
    }

    /** Tablas que, al cambiar, invalidan la caché de contadores de una empresa. */
    private const TABLAS_INVALIDAN = [
        'suscripciones_reportes_pago',
        'ventas_cabecera',
        'liquidaciones_cabecera',
        'retencion_compra_cabecera',
        'notas_credito_cabecera',
        'guias_remision_cabecera',
        'ordenes_compra',
        'pedidos_cabecera',
        'factura_express_solicitudes',
        'firmas_electronicas',
        'whatsapp_chats',
        'carwash_ordenes',
        'sri_envio_log', // cualquier acción SRI (devuelta/autorizado/…) cambia las novedades
        // Cheques posfechados: cobros/pagos (alta, edición, anulación de cheque) y la Fecha Banco
        // que se registra en Control Bancario.
        'ingresos_cabecera',
        'egresos_cabecera',
        'egresos_pagos',
        'control_bancario_movimientos',
    ];

    private ContadoresNavbarRepository $repo;

    public function __construct()
    {
        $this->repo = new ContadoresNavbarRepository();
    }

    private static function claveEmpresa(int $idEmpresa): string
    {
        return 'cmg_conteos_emp_' . $idEmpresa;
    }

    private static function claveTareas(int $idUsuario): string
    {
        return 'cmg_conteos_tareas_' . $idUsuario;
    }

    private static function clavePermisos(int $idEmpresa, int $idUsuario): string
    {
        return 'cmg_conteos_perm_' . $idEmpresa . '_' . $idUsuario;
    }

    private static function claveSubmodulosNuevos(int $idEmpresa, int $idUsuario): string
    {
        return 'cmg_submod_nuevos_' . $idEmpresa . '_' . $idUsuario;
    }


    /** Invalida el aviso "submódulo nuevo" de un usuario+empresa puntual. */
    public static function invalidarSubmodulosNuevos(int $idUsuario, int $idEmpresa): void
    {
        if ($idUsuario <= 0 || $idEmpresa <= 0) {
            return;
        }
        Cache::delete(self::claveSubmodulosNuevos($idEmpresa, $idUsuario));
    }


    /**
     * Invalida la caché de contadores de una empresa si la tabla afectada es relevante.
     * Se llama desde LogSistemaService::registrar() en cada acción auditada.
     */
    public static function invalidarPorTabla(?string $tabla, ?int $idEmpresa): void
    {
        if ($idEmpresa === null || $idEmpresa <= 0 || $tabla === null) {
            return;
        }
        if (in_array($tabla, self::TABLAS_INVALIDAN, true)) {
            Cache::delete(self::claveEmpresa($idEmpresa));
        }
    }

    /** Contadores por empresa (con caché compartida por empresa). @return array<string,mixed> */
    private function contadoresEmpresa(int $idEmpresa): array
    {
        $cache = Cache::get(self::claveEmpresa($idEmpresa));
        if (is_array($cache)) {
            return $cache;
        }
        $datos = $this->repo->getConteosEmpresa($idEmpresa);
        // Órdenes Car-Wash en borrador: consulta aparte, la tabla puede no existir sin la migración.
        try {
            $datos['carwash_borrador'] = $this->repo->getCarwashBorrador($idEmpresa);
        } catch (\Throwable $e) {
            $datos['carwash_borrador'] = 0;
        }
        // Firmas electrónicas por atender: consulta aparte, columnas nuevas pueden faltar sin la migración.
        try {
            $datos['firmas_por_atender'] = $this->repo->getFirmasPorAtender($idEmpresa);
        } catch (\Throwable $e) {
            $datos['firmas_por_atender'] = 0;
        }
        // Novedades SRI: si la tabla/columna no existe en algún ambiente, no debe romper el resto.
        try {
            $datos['__novedad_sri'] = $this->repo->getNovedadesSri($idEmpresa);
        } catch (\Throwable $e) {
            $datos['__novedad_sri'] = [];
        }
        // Vigencia de la suscripción del sistema (null si no aplica / columnas sin migrar).
        // Misma regla que la ficha de empresa y el modal de ingreso; con su propia caché.
        try {
            $datos['__vigencia'] = (new VigenciaSuscripcionService())->estado($idEmpresa);
        } catch (\Throwable $e) {
            $datos['__vigencia'] = null;
        }
        // Suscripciones que gestiona la empresa activa como ADMINISTRADORA (0/0 si no gestiona).
        try {
            $datos['__suscripciones'] = $this->repo->getAlertaSuscripciones($idEmpresa, self::DIAS_SUSCRIPCIONES_POR_VENCER);
        } catch (\Throwable $e) {
            $datos['__suscripciones'] = null;
        }
        // Pagos de suscripción reportados por clientes, en revisión (tabla puede no existir).
        try {
            $srvRep = new SuscripcionReportePagoService();
            $datos['__recibe_reportes'] = $srvRep->recibeReportes($idEmpresa);
            // Antes de contar cierra solos los que ya tienen el cobro registrado.
            $datos['__pagos_reportados'] = $datos['__recibe_reportes']
                ? $srvRep->contarEnRevision($idEmpresa, (int) ($_SESSION['id_usuario'] ?? 0))
                : 0;
        } catch (\Throwable $e) {
            $datos['__recibe_reportes']  = false;
            $datos['__pagos_reportados'] = 0;
        }
        // Estado de la firma electrónica (['sin_firma'=>true] | ['dias'=>int] | null).
        try {
            $datos['__firma'] = $this->repo->getEstadoFirma($idEmpresa);
        } catch (\Throwable $e) {
            $datos['__firma'] = null;
        }
        // Cheques posfechados por cobrar (recibidos y emitidos). Mismas ventanas que el modal
        // "Cheques Posfechados" de Control Bancario, para que el aviso y el modal cuadren.
        try {
            $datos['__cheques'] = $this->repo->getChequesPosfechados(
                $idEmpresa,
                ControlBancarioService::DIAS_POSFECHADOS_POR_VENCER
            );
        } catch (\Throwable $e) {
            $datos['__cheques'] = null;
        }
        Cache::set(self::claveEmpresa($idEmpresa), $datos, self::TTL_CONTADORES);
        return $datos;
    }

    /**
     * Alertas de tareas (global por usuario, con caché): desglose vencidas / por vencer
     * y total. @return array{vencidas:int,por_vencer:int,total:int}
     */
    private function contadorTareas(int $idUsuario): array
    {
        $cache = Cache::get(self::claveTareas($idUsuario));
        if (is_array($cache) && isset($cache['total'])) {
            return $cache;
        }
        $d = (new TareaRepository())->getAlertaTareasDetalle($idUsuario);
        $det = [
            'vencidas'   => (int) ($d['vencidas'] ?? 0),
            'por_vencer' => (int) ($d['por_vencer'] ?? 0),
        ];
        $det['total'] = $det['vencidas'] + $det['por_vencer'];
        Cache::set(self::claveTareas($idUsuario), $det, self::TTL_CONTADORES);
        return $det;
    }

    /**
     * Pendientes del CRM del usuario (caché por empresa+usuario, TTL corto: los
     * mensajes llegan por el webhook, que no pasa por log_sistema para invalidar).
     * @return array{bandeja:int, actividades:int}
     */
    /** El usuario leyó una conversación o completó una actividad: su aviso se recalcula ya. */
    public static function invalidarCrm(int $idEmpresa, int $idUsuario): void
    {
        Cache::delete('cmg_conteos_crm_' . $idEmpresa . '_' . $idUsuario);
    }

    private function contadoresCrm(int $idEmpresa, int $idUsuario): array
    {
        $clave = 'cmg_conteos_crm_' . $idEmpresa . '_' . $idUsuario;
        $cache = Cache::get($clave);
        if (is_array($cache) && isset($cache['bandeja'])) {
            return $cache;
        }
        try {
            $r = $this->repo->getCrmPendientes($idEmpresa, $idUsuario);
        } catch (\Throwable $e) {
            $r = ['bandeja' => 0, 'actividades' => 0];   // CRM sin instalar
        }
        Cache::set($clave, $r, self::TTL_CONTADORES);
        return $r;
    }

    /**
     * Lista de la campana de tareas (se pide al abrirla, no en cada sondeo): las
     * vencidas y las por vencer del usuario, cada grupo con su total real — la lista
     * se corta en LIMITE_LISTA_TAREAS por grupo.
     *
     * De paso deja en caché el desglose recién contado, para que el badge del
     * siguiente sondeo muestre el mismo número que la lista.
     *
     * @return array{vencidas:array{total:int,items:array<int,array<string,mixed>>},por_vencer:array{total:int,items:array<int,array<string,mixed>>}}
     */
    public function getTareasAlertas(int $idUsuario): array
    {
        $out = [
            'vencidas'   => ['total' => 0, 'items' => []],
            'por_vencer' => ['total' => 0, 'items' => []],
        ];

        $filas = (new TareaRepository())->getAlertaTareasLista($idUsuario, self::LIMITE_LISTA_TAREAS);
        foreach ($filas as $f) {
            $grupo = ($f['grupo'] ?? '') === 'vencida' ? 'vencidas' : 'por_vencer';
            $out[$grupo]['total']   = (int) $f['total_grupo'];
            $out[$grupo]['items'][] = [
                'id'         => (int) $f['id'],
                'obligacion' => (string) ($f['obligacion'] ?? ''),
                'cliente'    => (string) ($f['cliente_nombre'] ?? ''),
                'fecha'      => (string) ($f['fecha_tarea'] ?? ''),
                'dias'       => (int) $f['dias'],
            ];
        }

        $vencidas  = $out['vencidas']['total'];
        $porVencer = $out['por_vencer']['total'];
        Cache::set(self::claveTareas($idUsuario), [
            'vencidas'   => $vencidas,
            'por_vencer' => $porVencer,
            'total'      => $vencidas + $porVencer,
        ], self::TTL_CONTADORES);

        return $out;
    }

    /**
     * Submódulos con permiso asignado que el usuario aún no ha visitado (caché por
     * empresa+usuario, TTL corto). Alimenta el aviso "submódulo nuevo" del navbar.
     * @return array<int, array{id_submodulo:int,nombre_submodulo:string,ruta:string,nombre_modulo:string}>
     */
    private function submodulosNuevos(int $idEmpresa, int $idUsuario): array
    {
        $cache = Cache::get(self::claveSubmodulosNuevos($idEmpresa, $idUsuario));
        if (is_array($cache)) {
            return $cache;
        }
        try {
            $datos = (new PermisoSubmodulo())->getSubmodulosNuevosDeUsuario($idUsuario, $idEmpresa);
        } catch (\Throwable $e) {
            $datos = [];
        }
        Cache::set(self::claveSubmodulosNuevos($idEmpresa, $idUsuario), $datos, self::TTL_CONTADORES);
        return $datos;
    }

    /**
     * Permiso 'ver' por RUTA MVC (con caché por empresa+usuario). Evalúa la unión de
     * rutas de contadores + novedades (rara vez cambian → TTL más largo).
     * @param callable(string):bool $puedeVer  Recibe la ruta MVC y responde si tiene permiso 'ver'.
     * @return array<string,bool>  ruta => bool
     */
    private function permisosNavbar(int $idEmpresa, int $idUsuario, callable $puedeVer): array
    {
        $cache = Cache::get(self::clavePermisos($idEmpresa, $idUsuario));
        if (is_array($cache)) {
            return $cache;
        }
        $rutas = array_unique(array_merge(
            array_values(self::RUTAS_MODULO),
            array_values(self::NOVEDAD_RUTAS),
            [self::RUTA_EMPRESA, self::RUTA_SUSCRIPCIONES, self::RUTA_CONTROL_BANCARIO, self::RUTA_BANDEJA_SOCIAL, self::RUTA_CRM, self::RUTA_MIS_FINANZAS]
        ));
        $perms = [];
        foreach ($rutas as $ruta) {
            $perms[$ruta] = $puedeVer($ruta) === true;
        }
        Cache::set(self::clavePermisos($idEmpresa, $idUsuario), $perms, self::TTL_PERMISOS);
        return $perms;
    }

    private const RUTA_MIS_FINANZAS = 'modulos/mis-finanzas';
    /** Los avisos de Mis Finanzas cambian al guardar (se invalida) o al cambiar el día. */
    private const TTL_MIS_FINANZAS = 300;

    private static function claveMisFinanzas(int $idUsuario): string
    {
        return 'cmg_conteos_mf_' . date('Ymd') . '_' . $idUsuario;
    }

    public static function invalidarMisFinanzas(int $idUsuario): void
    {
        Cache::delete(self::claveMisFinanzas($idUsuario));
    }

    /** Avisos personales de hoy en Mis Finanzas: solo la cantidad, y solo la del propio usuario. */
    private function contadorMisFinanzas(int $idUsuario): int
    {
        $n = Cache::get(self::claveMisFinanzas($idUsuario));
        if (is_int($n)) {
            return $n;
        }
        try {
            $n = \App\Services\modulos\MisFinanzasService::crear()->avisosHoy($idUsuario);
        } catch (\Throwable $e) {
            $n = 0;
        }
        Cache::set(self::claveMisFinanzas($idUsuario), $n, self::TTL_MIS_FINANZAS);
        return $n;
    }

    /** TTL del aviso «empresas sin controladora / sin suscripción» (consulta sobre todas las empresas). */
    private const TTL_EMPRESAS_SUSCRIPCION = 300;

    /**
     * Aviso para la empresa que VENDE el sistema: empresas activas sin controladora y sin
     * suscripción. null si la empresa activa no vende el sistema. Los conteos son globales
     * (todas las empresas del sistema, como el listado de Empresas del sistema), con caché
     * compartida de 5 min; si se corrige una empresa, el número baja en el siguiente refresco.
     *
     * @return array{sin_controladora:int, sin_suscripcion:int, susc_por_asignar:int}|null
     */
    private function avisoEmpresasSuscripcion(int $idEmpresa): ?array
    {
        $claveVende = 'cmg_vende_susc_' . $idEmpresa;
        $vende = Cache::get($claveVende);
        try {
            $modelo = new \App\models\Empresa();
            if (!is_bool($vende)) {
                $vende = $modelo->esVendedoraSuscripciones($idEmpresa);
                Cache::set($claveVende, $vende, self::TTL_EMPRESAS_SUSCRIPCION);
            }
            if (!$vende) {
                return null;
            }
            $conteo = Cache::get('cmg_aviso_empresas_susc');
            if (!is_array($conteo)) {
                $conteo = $modelo->getAvisoEmpresasSuscripcion();
                Cache::set('cmg_aviso_empresas_susc', $conteo, self::TTL_EMPRESAS_SUSCRIPCION);
            }
            return $conteo;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Avisos del asistente por WhatsApp (docs/diseno/asistente-whatsapp.md §11).
     * empresa: créditos usados ≥ 80 % del mes; global: gasto del modo compartido ≥ 80 % del
     * tope en USD. Caché de 60 s; sin el SQL del asistente no devuelve nada.
     *
     * @return array{empresa: ?array, global: ?array}
     */
    private function avisoAsistente(int $idEmpresa, bool $verGlobal): array
    {
        $out = ['empresa' => null, 'global' => null];
        try {
            $repo = new \App\repositories\modulos\AsistenteWhatsappRepository();
            $hay = Cache::get('cmg_asistente_disponible');
            if (!is_bool($hay)) {
                $hay = $repo->disponible();
                Cache::set('cmg_asistente_disponible', $hay, 300);
            }
            if (!$hay) {
                return $out;
            }
            $emp = Cache::get('cmg_asistente_saldo_' . $idEmpresa);
            if (!is_array($emp)) {
                $s = (new \App\Services\modulos\AsistenteCreditosService($repo))->saldo($idEmpresa);
                $emp = ['ok' => !empty($s['controlado']) && (int) $s['total'] > 0,
                    'usado_pct' => (int) round((float) ($s['usado_pct'] ?? 0)),
                    'saldo' => (int) ($s['saldo'] ?? 0), 'total' => (int) ($s['total'] ?? 0)];
                Cache::set('cmg_asistente_saldo_' . $idEmpresa, $emp, 60);
            }
            if ($emp['ok'] && $emp['usado_pct'] >= self::UMBRAL_ASISTENTE_PCT) {
                $out['empresa'] = ['usado_pct' => $emp['usado_pct'], 'saldo' => $emp['saldo'], 'total' => $emp['total']];
            }
            if ($verGlobal) {
                $glo = Cache::get('cmg_asistente_tope');
                if (!is_array($glo)) {
                    $cfg = $repo->configGlobal() ?? [];
                    $tope = (float) ($cfg['tope_usd_mes'] ?? 0);
                    $costo = $tope > 0 ? $repo->costoCompartidoMes(date('Y-m')) : 0.0;
                    $glo = ['tope' => $tope, 'costo' => round($costo, 2),
                        'usado_pct' => $tope > 0 ? (int) floor($costo * 100 / $tope) : 0,
                        // Fase 4: solicitudes de paquetes de créditos por atender.
                        'solicitudes' => $repo->fase4Disponible() ? $repo->contarSolicitudesPendientes() : 0];
                    Cache::set('cmg_asistente_tope', $glo, 60);
                }
                $glo['alerta_tope'] = $glo['tope'] > 0 && $glo['usado_pct'] >= self::UMBRAL_ASISTENTE_PCT;
                if ($glo['alerta_tope'] || (int) ($glo['solicitudes'] ?? 0) > 0) {
                    $out['global'] = $glo;
                }
            }
        } catch (\Throwable $e) {
            // Nunca rompe el navbar.
        }
        return $out;
    }

    /**
     * Contadores que el usuario puede ver, listos para el navbar.
     *
     * @param callable(string):bool $puedeVer  Evalúa permiso 'ver' por ruta MVC.
     * @param int $nivel Nivel del usuario; solo lo usa el chat de soporte para
     *                   saber si además de usuario es agente (bandeja global).
     * @return array<string,mixed>
     */
    public function getContadores(int $idEmpresa, int $idUsuario, callable $puedeVer, int $nivel = 1): array
    {
        $out = [];
        $permRuta = [];

        if ($idEmpresa > 0) {
            $empresa = $this->contadoresEmpresa($idEmpresa);
            $permRuta = $this->permisosNavbar($idEmpresa, $idUsuario, $puedeVer);

            // Contadores de borrador/pendiente/whatsapp
            foreach (self::RUTAS_MODULO as $clave => $ruta) {
                if (empty($permRuta[$ruta])) {
                    continue;
                }
                $out[$clave] = (int) ($empresa[$clave] ?? 0);
            }

            // Chat de WhatsApp: a diferencia de los demás contadores, su ícono no
            // depende de que haya mensajes sin leer. Es una bandeja de conversación
            // —se entra a escribir, no solo a atender lo pendiente—, así que el
            // acceso queda a la vista mientras el usuario tenga el módulo asignado
            // EN ESTA EMPRESA (los chats sí son por empresa, §4: aquí no aplica la
            // excepción del chat de soporte).
            if (!empty($permRuta[self::RUTA_WHATSAPP])) {
                $out['whatsapp_acceso'] = true;
            }

            // Mis Finanzas: el número es de la persona y no cambia con la empresa; se muestra donde puede abrir el módulo.
            if (!empty($permRuta[self::RUTA_MIS_FINANZAS])) {
                $out['mis_finanzas'] = $this->contadorMisFinanzas($idUsuario);
            }

            // Novedades SRI por tipo (solo módulos permitidos)
            $novData = is_array($empresa['__novedad_sri'] ?? null) ? $empresa['__novedad_sri'] : [];
            $novedad = [];
            foreach (self::NOVEDAD_RUTAS as $tipo => $ruta) {
                if (empty($permRuta[$ruta])) {
                    continue;
                }
                $novedad[$tipo] = (int) ($novData[$tipo] ?? 0);
            }
            if (!empty($novedad)) {
                $out['novedad_sri'] = $novedad;
            }

            // Suscripción del sistema: avisar si está vencida (incluye documento del período
            // con saldo) o por vencer (≤ umbral escalado por periodicidad, para que una mensual
            // no quede siempre encendida). Va a TODOS los usuarios de la empresa, no solo a
            // quien ve el módulo Empresa (decisión del usuario, 09-10-2026): el clic abre el
            // mismo modal del ingreso, que no exige ese permiso.
            $vig = $empresa['__vigencia'] ?? null;
            if (is_array($vig) && isset($vig['dias'])) {
                $dias = (int) $vig['dias'];
                if ($vig['estado'] !== 'por_vencer' || $dias <= $this->umbralVigencia($vig['meses'] ?? null)) {
                    $out['suscripcion'] = [
                        'dias'        => $dias,
                        'estado'      => $vig['estado'],
                        'motivo'      => $vig['motivo'],
                        // Pago reportado por el cliente y aún en revisión: el ícono sigue
                        // (para ver el estado) pero sin la alarma roja.
                        'en_revision' => !empty($vig['en_revision']),
                    ];
                }
            }

            if (!empty($permRuta[self::RUTA_EMPRESA])) {
                // Firma electrónica: avisar si no hay firma vigente, o si está por caducar/caducada.
                $firma = $empresa['__firma'] ?? null;
                if (is_array($firma)) {
                    if (!empty($firma['sin_firma'])) {
                        $out['firma'] = ['dias' => null, 'estado' => 'sin_firma'];
                    } elseif (isset($firma['dias']) && (int) $firma['dias'] <= self::UMBRAL_FIRMA_DIAS) {
                        $dias = (int) $firma['dias'];
                        $out['firma'] = [
                            'dias'   => $dias,
                            'estado' => $dias < 0 ? 'caducada' : 'por_caducar',
                        ];
                    }
                }
            }

            // Asistente por WhatsApp: créditos del mes al 80 % o agotados (niveles 2 y 3 con el
            // módulo de configuración) y, solo nivel 3, el gasto del modo compartido contra su tope.
            if ($nivel >= 2) {
                $av = $this->avisoAsistente($idEmpresa, $nivel >= 3);
                if ($av['empresa'] !== null && $puedeVer(self::RUTA_ASISTENTE)) {
                    $out['asistente_creditos'] = $av['empresa'];
                }
                if ($av['global'] !== null) {
                    $out['asistente_tope'] = $av['global'];
                }
            }

            // Empresas del sistema sin controladora o sin suscripción: solo nivel 3 (es la
            // pantalla Empresas del sistema) y solo si la empresa activa VENDE el sistema.
            if ($nivel >= 3) {
                $avEmp = $this->avisoEmpresasSuscripcion($idEmpresa);
                if ($avEmp !== null && ($avEmp['sin_controladora'] + $avEmp['sin_suscripcion'] + ($avEmp['susc_por_asignar'] ?? 0)) > 0) {
                    $out['empresas_suscripcion'] = $avEmp;
                }
            }

            // Suscripciones que la empresa activa gestiona como ADMINISTRADORA: avisar si hay
            // de sus clientes vencidas o por vencer. Depende SOLO del módulo Suscripciones
            // (antes estaba anidado bajo el permiso de Empresa y quien tenía Suscripciones
            // asignado sin Empresa no veía el aviso).
            if (!empty($permRuta[self::RUTA_SUSCRIPCIONES])) {
                $sus  = $empresa['__suscripciones'] ?? null;
                // Empresa que revisa pagos reportados: el ícono sale siempre (aunque no haya
                // nada pendiente) para poder abrir «Pagos reportados» y ver el historial.
                $ctrl = !empty($empresa['__recibe_reportes']);
                if (is_array($sus) || $ctrl) {
                    $sVenc = (int) ($sus['vencidas'] ?? 0);
                    $sProx = (int) ($sus['por_vencer'] ?? 0);
                    $sRep  = (int) ($empresa['__pagos_reportados'] ?? 0);
                    if ($sVenc > 0 || $sProx > 0 || $sRep > 0 || $ctrl) {
                        $out['suscripciones_gestion'] = [
                            'vencidas'     => $sVenc,
                            'por_vencer'   => $sProx,
                            // Pagos que los clientes reportaron y siguen en revisión.
                            'reportados'   => $sRep,
                            'total'        => $sVenc + $sProx,
                            'controladora' => $ctrl,
                        ];
                    }
                }
            }
        }

        // Cheques posfechados por cobrar: solo para quien ve Control Bancario (el clic abre
        // ahí el modal). Se omite si no hay ninguno en las ventanas de aviso.
        if ($idEmpresa > 0 && !empty($permRuta[self::RUTA_CONTROL_BANCARIO])) {
            $ch = $empresa['__cheques'] ?? null;
            if (is_array($ch)) {
                $rec = $ch['recibidos'] ?? [];
                $emi = $ch['emitidos'] ?? [];
                $total = (int) ($rec['listos'] ?? 0) + (int) ($rec['por_vencer'] ?? 0)
                       + (int) ($emi['listos'] ?? 0) + (int) ($emi['por_vencer'] ?? 0);
                if ($total > 0) {
                    $out['cheques_posfechados'] = [
                        'recibidos'       => $rec,
                        'emitidos'        => $emi,
                        'total'           => $total,
                        'dias_por_vencer' => ControlBancarioService::DIAS_POSFECHADOS_POR_VENCER,
                    ];
                }
            }
        }

        // CRM: lo que le toca a ESTE usuario — conversaciones de la Bandeja social con
        // mensajes sin leer (asignadas a él o sin asignar) y sus actividades vencidas.
        // Cada uno solo con permiso 'ver' en su módulo. Sin el SQL del CRM se omiten.
        if ($idEmpresa > 0 && $idUsuario > 0
            && (!empty($permRuta[self::RUTA_BANDEJA_SOCIAL]) || !empty($permRuta[self::RUTA_CRM]))) {
            $crm = $this->contadoresCrm($idEmpresa, $idUsuario);
            if (!empty($permRuta[self::RUTA_BANDEJA_SOCIAL])) {
                $out['crm_bandeja_sin_leer'] = $crm['bandeja'];
            }
            if (!empty($permRuta[self::RUTA_CRM])) {
                $out['crm_actividades_vencidas'] = $crm['actividades'];
            }
        }

        // Submódulos nuevos (sin visitar): global por usuario+empresa, no depende de permiso 'ver'
        // sobre otro módulo (el permiso YA es sobre el submódulo mismo).
        if ($idEmpresa > 0 && $idUsuario > 0) {
            $out['submodulos_nuevos'] = $this->submodulosNuevos($idEmpresa, $idUsuario);
        }

        // Chat de soporte: global por usuario, como tareas. No depende del permiso
        // sobre el submódulo — la burbuja está disponible para cualquier usuario.
        // Si la migración del chat aún no se desplegó, se omite sin romper nada.
        if ($idUsuario > 0) {
            try {
                $soporte = new \App\Services\modulos\SoporteChatService(
                    new \App\repositories\modulos\SoporteChatRepository(),
                    new \App\Rules\modulos\SoporteChatRules(),
                    new \App\Services\LogSistemaService(),
                );

                $out['soporte_sin_leer'] = $soporte->contarSinLeerUsuario($idUsuario);

                // La bandeja es para el equipo de soporte. El permiso se mira en
                // CUALQUIER empresa del usuario, no solo en la activa (la bandeja
                // recibe consultas de todas: ver SoporteChatService::esAgente()),
                // así que aquí ya no se consulta $permRuta —que es de la empresa
                // en sesión— sino directamente al Service, cacheado por usuario.
                if ($soporte->esAgente($idUsuario, $idEmpresa, $nivel)) {
                    // El acceso a la bandeja se avisa siempre, aunque no haya nada
                    // por atender: el ícono del navbar debe estar visible mientras
                    // el usuario tenga el módulo, y el badge aparece solo si hay
                    // consultas pendientes.
                    $out['soporte_agente'] = true;

                    $bandeja = $soporte->contarBandeja();
                    $out['soporte_bandeja'] = $bandeja['espera'] + $bandeja['sin_leer'];
                }
            } catch (\Throwable $e) {
                // Sin chat de soporte disponible: el navbar sigue igual.
            }
        }

        // Tareas: global por usuario, siempre incluido (solo requiere sesión).
        $tareas = $this->contadorTareas($idUsuario);
        $out['tareas_alertas'] = $tareas['total']; // total: el badge lo muestra
        $out['tareas_detalle'] = [                  // desglose para el tooltip de la campana
            'vencidas'   => $tareas['vencidas'],
            'por_vencer' => $tareas['por_vencer'],
        ];

        return $out;
    }
}
