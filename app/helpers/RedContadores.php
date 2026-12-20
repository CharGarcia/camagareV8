<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Catálogos de la Red Contable CaMaGaRe (única fuente de verdad para
 * controladores, Rules, vistas y exportaciones).
 *
 * Diseño: docs/diseno/red-contadores-fase1.md
 */
final class RedContadores
{
    /** Ruta MVC de la pantalla de la empresa (activar la Red, solicitar trabajos). */
    public const RUTA_EMPRESA = 'modulos/red-contadores-empresa';

    /**
     * Versión vigente de los términos que acepta la empresa. Se guarda con cada
     * aceptación (empresas_red.terminos_version). Cambiarla cuando el abogado entregue
     * el texto definitivo.
     */
    public const TERMINOS_VERSION = 'v1';

    /**
     * Todos los trabajos que existen o existieron (clave => etiqueta): para etiquetas,
     * filtros y tareas viejas. Lo que la empresa puede activar y pedir hoy está en
     * TRABAJOS_OFRECIDOS.
     */
    public const TRABAJOS = [
        'revision_contable' => 'Revisión contable',
        'cuentas_asientos'  => 'Cuentas para asientos',
        'ingresos'          => 'Ingresos (cobros)',
        'egresos'           => 'Egresos (pagos)',
    ];

    /**
     * Trabajos que la empresa puede activar y pedir. Ingresos y Egresos quedaron para
     * después (decisión del 13-12-2026): el miembro no puede saber cómo se cobró o se pagó
     * cada documento. Sus tareas viejas terminan normalmente.
     * Diseño: docs/diseno/red-contadores-fase2.md
     */
    public const TRABAJOS_OFRECIDOS = ['revision_contable', 'cuentas_asientos'];

    /**
     * Trabajos de solo lectura: se piden con un periodo (desde/hasta), el miembro los hace
     * desde su panel (nunca entra a la empresa) y los puede revisar alguien de su MISMO
     * nivel, desde Contador (fase 2, decisión 4).
     */
    public const TRABAJOS_CON_PERIODO = ['revision_contable', 'cuentas_asientos'];

    /** Máximo de días del periodo de un trabajo de lectura (un año). */
    public const PERIODO_DIAS_MAXIMO = 366;

    /** Breve explicación de cada trabajo ofrecido (pantalla de la empresa). */
    public const TRABAJOS_DESCRIPCION = [
        'revision_contable' => 'Un contador o auditor de la Red revisa tu contabilidad del periodo (balance, mayores, asientos y documentos sin asiento) y te entrega un informe de observaciones. No cambia nada.',
        'cuentas_asientos'  => 'Un contador de la Red propone con qué cuenta de tu plan contabilizar los documentos que no generaron asiento. Nada se aplica hasta que se aprueba.',
    ];

    /** Tabla de cabecera de cada trabajo (seguimiento de ítems y revisión). */
    public const TABLA_TRABAJO = [
        'ingresos' => 'ingresos_cabecera',
        'egresos'  => 'egresos_cabecera',
    ];

    /**
     * Estados de una tarea: etiqueta visible y color Bootstrap del badge.
     * Para la empresa, "asignada" y "en_progreso" se leen igual: ya hay alguien trabajando.
     */
    public const ESTADOS_TAREA = [
        'solicitada'  => ['Solicitada',  'secondary'],
        'asignada'    => ['Asignada',    'info'],
        'en_progreso' => ['En proceso',  'primary'],
        'entregada'   => ['Entregada',   'warning'],
        'en_revision' => ['En revisión', 'warning'],
        'devuelta'    => ['En corrección', 'danger'],
        'aprobada'    => ['Terminada',   'success'],
        'cancelada'   => ['Cancelada',   'dark'],
    ];

    /** La empresa puede cancelar la solicitud solo antes de que alguien empiece a trabajar. */
    public const ESTADOS_CANCELABLES_EMPRESA = ['solicitada', 'asignada'];

    /** Estados en los que la tarea sigue abierta (cuentan como pendientes). */
    public const ESTADOS_ABIERTOS = ['solicitada', 'asignada', 'en_progreso', 'entregada', 'en_revision', 'devuelta'];

    /** El supervisor puede cambiar a quien hace el trabajo solo antes de que empiece. */
    public const ESTADOS_REASIGNABLES = ['solicitada', 'asignada'];

    /** Acceso del miembro a la empresa (modo tarea): por defecto y máximo, en días. */
    public const ACCESO_DIAS_DEFECTO = 7;
    public const ACCESO_DIAS_MAXIMO  = 60;

    // ─── Modo tarea (paso 5) ────────────────────────────────────────────────

    /** Estados en los que quien hace el trabajo puede entrar a la empresa. */
    public const ESTADOS_TRABAJABLES = ['asignada', 'en_progreso', 'devuelta'];

    /** Cada cuántos segundos el guard vuelve a comprobar que la tarea sigue valiendo. */
    public const MODO_TAREA_REVALIDAR_SEG = 60;

    // ─── Expediente de solo lectura (fase 2, paso 3) ────────────────────────

    /**
     * Estados en los que quien hace el trabajo y quien lo revisa pueden consultar el expediente
     * (la contabilidad del periodo). Antes de asignar no hay a quién mostrarlo; cerrada, ya no.
     */
    public const ESTADOS_LECTURA = ['asignada', 'en_progreso', 'entregada', 'en_revision', 'devuelta'];

    /** Pestañas del expediente por trabajo (§7 del diseño de la fase 2). */
    public const PESTANAS_EXPEDIENTE = [
        'revision_contable' => ['resumen', 'observaciones', 'balance', 'mayores', 'asientos', 'hallazgos', 'sin_asiento'],
        'cuentas_asientos'  => ['resumen', 'sin_asiento', 'propuestas', 'mayores'],
    ];

    /** Nombre de cada pestaña del expediente. */
    public const PESTANAS_EXPEDIENTE_TITULO = [
        'resumen'  => 'Resumen',
        'balance'  => 'Balance',
        'mayores'  => 'Mayores',
        'asientos' => 'Asientos',
        'sin_asiento' => 'Sin asiento',
        'propuestas'  => 'Propuestas',
        'hallazgos'   => 'Hallazgos',
        'observaciones' => 'Observaciones',
    ];

    /** Nombre legible del módulo que originó un asiento (modulo_origen). */
    public static function etiquetaOrigenAsiento(?string $modulo): string
    {
        static $mapa = [
            'factura_venta' => 'Factura de venta', 'nota_credito' => 'Nota de crédito',
            'nota_debito' => 'Nota de débito', 'recibo_venta' => 'Recibo de venta',
            'retencion_venta' => 'Retención de venta', 'compra' => 'Compra',
            'liquidacion_compra' => 'Liquidación de compra', 'retencion_compra' => 'Retención de compra',
            'ingreso' => 'Ingreso', 'egreso' => 'Egreso', 'manual' => 'Asiento manual', 'ajuste_ia' => 'Ajuste asistido (IA)', 'ajuste_eeff' => 'Ajuste desde Estados Financieros',
            'migracion' => 'Migración', 'consignacion_venta' => 'Consignación',
            'FACTURACION_CV' => 'Facturación de consignación', 'retorno_cv' => 'Retorno de consignación',
            'activos_fijos_depreciacion' => 'Depreciación de activos', 'rol_pago' => 'Rol de pagos',
            'transferencia' => 'Transferencia', 'ajuste_inventario' => 'Ajuste de inventario',
        ];
        $modulo = trim((string) $modulo);
        if ($modulo === '') {
            return 'Asiento manual';
        }
        return $mapa[$modulo] ?? ucfirst(str_replace('_', ' ', strtolower($modulo)));
    }

    // ─── Revisión (paso 7) ──────────────────────────────────────────────────

    /** Quien hace el trabajo puede entregarlo a revisión desde estos estados. */
    public const ESTADOS_ENTREGABLES = ['en_progreso', 'devuelta'];

    /** El revisor de la Red decide los registros en estos estados de la tarea. */
    public const ESTADOS_REVISABLES = ['entregada', 'en_revision'];

    /**
     * El supervisor además puede resolver una tarea devuelta (p. ej. si quien la hizo no
     * puede corregir): tiene la última palabra. Y una «en proceso» sin entregar, para destrabar
     * una tarea abandonada (con registros por revisar no se puede cancelar); en ese estado la
     * tarea no se cierra sola al decidir.
     */
    public const ESTADOS_REVISABLES_SUPERVISOR = ['en_progreso', 'entregada', 'en_revision', 'devuelta'];

    /** Estado de revisión de cada registro (red_tareas_items): etiqueta y color. */
    public const ESTADOS_ITEM = [
        'pendiente' => ['Por revisar', 'warning'],
        'aprobado'  => ['Aprobado',    'success'],
        'devuelto'  => ['Devuelto',    'danger'],
        'rechazado' => ['Rechazado',   'dark'],
    ];

    /** Decisiones del revisor sobre un registro → estado del registro. */
    public const DECISIONES = [
        'aprobar'  => 'aprobado',
        'devolver' => 'devuelto',
        'rechazar' => 'rechazado',
    ];

    public static function badgeItem(string $estado): string
    {
        [$txt, $color] = self::ESTADOS_ITEM[$estado] ?? [ucfirst($estado), 'secondary'];
        return '<span class="badge bg-' . $color . ' bg-opacity-10 text-' . $color
            . ' border border-' . $color . ' border-opacity-25">' . htmlspecialchars($txt, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    /**
     * ¿Se puede GUARDAR en modo tarea? Desde el paso 6: lo que la Red registra nace
     * «en revisión» (RedRevisionService), sin asiento ni efecto en bancos o reportes hasta que
     * se apruebe. Poner en false vuelve el modo tarea a solo consulta.
     */
    public const MODO_TAREA_PUEDE_GUARDAR = true;

    /**
     * Lista blanca del modo tarea por trabajo (deny by default, §6.2 del diseño):
     * ruta MVC (permisos), controlador tal como lo resuelve el Router, y acciones.
     * Nada de PDF, Excel, correo, SRI, cheques, anular, eliminar ni asientos manuales.
     * Las acciones de 'guardar' solo pasan con MODO_TAREA_PUEDE_GUARDAR.
     */
    public const MODO_TAREA = [
        'ingresos' => [
            'ruta'        => 'modulos/ingresos',
            'tabla'       => 'ingresos_cabecera',   // lo que se registra y se revisa (red_tareas_items)
            'controlador' => 'modulos\Ingresos',
            'acciones'    => ['index', 'searchAjax', 'getIngresoAjax', 'getSecuencialAjax', 'getClientesAjax',
                              'searchCuentasAjax', 'buscarDetallesAjax', 'conceptosConPendientesAjax',
                              'buscarDocumentosPendientesAjax', 'getDocumentosPendientesAjax',
                              'getSaldoAnticipoAjax', 'verificarPeriodoAjax', 'getAsientoSugeridoAjax',
                              'bloquearAjax', 'renovarBloqueoAjax', 'liberarBloqueoAjax'],
            'guardar'     => ['guardarAjax'],
        ],
        'egresos' => [
            'ruta'        => 'modulos/egresos',
            'tabla'       => 'egresos_cabecera',
            'controlador' => 'modulos\Egresos',
            'acciones'    => ['index', 'searchAjax', 'getEgresoAjax', 'getSecuencialAjax', 'getProveedoresAjax',
                              'getEmpleadosAjax', 'searchCuentasAjax', 'buscarDetallesAjax',
                              'getDocumentosPendientesAjax', 'buscarDocumentosPendientesEgresoAjax',
                              'getSaldoAnticipoAjax', 'verificarPeriodoAjax', 'getAsientoSugeridoAjax',
                              'getUltimoChequeAjax',
                              'bloquearAjax', 'renovarBloqueoAjax', 'liberarBloqueoAjax'],
            'guardar'     => ['guardarAjax', 'actualizarPagosAjax'],
        ],
    ];

    /**
     * Controladores comunes que el modo tarea deja pasar: null = todas sus acciones; si no,
     * solo las de la lista. Fuera de Auth queda el login (otra cuenta heredaría la tarea) y
     * fuera de Preferencias la empresa favorita (fijaría la del cliente para el próximo login).
     */
    public const MODO_TAREA_CONTROLADORES_LIBRES = [
        'RedContadores' => null,
        'Auth'          => ['index', 'verificarSesion', 'logout', 'cambiarClave'],
        'Preferencias'  => ['guardarAjax', 'guardarVistaAjax'],
    ];

    /** Adjuntos de una solicitud. */
    public const ADJUNTOS_EXTENSIONES = ['pdf', 'xml', 'xls', 'xlsx', 'csv', 'jpg', 'jpeg', 'png', 'zip', 'txt', 'doc', 'docx'];
    public const ADJUNTOS_MAX_BYTES   = 10 * 1024 * 1024;   // 10 MB por archivo
    public const ADJUNTOS_MAX_ARCHIVOS = 20;                 // por solicitud

    /**
     * Texto provisional de los términos que acepta la empresa. Lo reemplaza el texto
     * revisado por el abogado (decisión 11 del diseño); al cambiarlo, subir TERMINOS_VERSION.
     */
    public const TERMINOS_EMPRESA = [
        'Autorizo a la Red Contable CaMaGaRe a consultar la contabilidad de esta empresa del periodo de cada solicitud, para hacer los trabajos que solicite (revisión contable y cuentas para asientos).',
        'La Red solo observa y propone: no modifica documentos ni asientos. Una cuenta que proponga se aplica únicamente cuando la aprueba un revisor, el contador de la empresa o el supervisor de CMG, y solo completa cuentas que la empresa no tenía configuradas.',
        'Los miembros de la Red no ven el nombre ni el RUC de la empresa: trabajan con un seudónimo y solo se comunican con el supervisor de CMG, nunca directamente con la empresa.',
        'Los miembros de la Red solo acceden a lo que cada solicitud permite, mientras la solicitud está abierta, y todo lo que hacen queda registrado.',
        'Puedo desactivar la Red en cualquier momento; desde ese momento nadie de la Red puede entrar a esta empresa.',
        'Los miembros de la Red firman un acuerdo de confidencialidad sobre los datos de esta empresa y de sus clientes y proveedores.',
    ];

    // ─── Miembros de la Red (red_contadores) ────────────────────────────────

    /** Ruta MVC de la pantalla del supervisor de CMG. */
    public const RUTA_SUPERVISION = 'modulos/red-contadores-supervision';

    /**
     * Versión vigente del acuerdo de confidencialidad del contador
     * (red_contadores.acuerdo_version). Subirla cuando el abogado entregue el texto.
     */
    public const ACUERDO_VERSION = 'v0';

    /** Texto provisional del acuerdo que acepta el contador al postular (decisión 11). */
    public const ACUERDO_CONTADOR = [
        'Guardaré absoluta reserva sobre los datos de las empresas, de sus clientes y de sus proveedores a los que acceda por la Red, durante mi participación y después de ella.',
        'No intentaré averiguar a qué empresa corresponde un seudónimo ni me comunicaré con ella: toda consulta la hago al supervisor de CMG.',
        'No copiaré, descargaré ni compartiré información fuera de lo que cada tarea me pide.',
        'Acepto que todo lo que hago en el sistema queda registrado y que lo revisa un miembro de la Red de un nivel más alto.',
        'CMG puede suspender mi participación si incumplo este acuerdo o la calidad del trabajo no es la esperada.',
        'Los datos que envío en esta postulación son verdaderos y autorizo a CMG a usarlos para evaluarla y, si soy aceptado, para asignarme trabajos.',
    ];

    /** Áreas de experiencia que el postulante puede marcar (clave => etiqueta). */
    public const ESPECIALIDADES = [
        'contabilidad'  => 'Contabilidad general',
        'tributacion'   => 'Tributación (SRI)',
        'cobranzas'     => 'Cobros y cartera',
        'pagos'         => 'Pagos y proveedores',
        'nomina'        => 'Nómina',
        'inventarios'   => 'Inventarios',
        'conciliacion'  => 'Conciliación bancaria',
        'auditoria'     => 'Auditoría',
    ];

    /** Estados de un miembro: etiqueta y color del badge. */
    public const ESTADOS_MIEMBRO = [
        'postulante' => ['Postulante', 'warning'],
        'aprobado'   => ['Miembro',    'success'],
        'rechazado'  => ['Rechazado',  'secondary'],
        'suspendido' => ['Suspendido', 'danger'],
    ];

    /**
     * Niveles de la Red, de menor a mayor (red_contadores.nivel). Lo fija el supervisor al
     * aprobar; el postulante solo indica al que aspira (nivel_solicitado).
     * Decisión del usuario (06-12-2026): tres niveles.
     */
    public const NIVELES = [
        'auxiliar' => 'Auxiliar contable',
        'contador' => 'Contador',
        'auditor'  => 'Auditor',
    ];

    /** Qué hace cada nivel (formulario de postulación y ficha del supervisor). */
    public const NIVELES_DESCRIPCION = [
        'auxiliar' => 'Registros básicos de poco impacto: cargar facturas, cobros y pagos simples.',
        'contador' => 'Trabajo contable completo: conciliaciones, ajustes y preparación de declaraciones. Revisa al auxiliar.',
        'auditor'  => 'Trabajo especializado: auditoría de la contabilidad. Revisa a contadores y auxiliares.',
    ];

    /**
     * Nivel mínimo para tomar cada trabajo que delega la empresa (asignación, paso 4).
     * Un nivel más alto también puede tomarlo.
     */
    public const NIVEL_MINIMO_TRABAJO = [
        'ingresos'          => 'auxiliar',
        'egresos'           => 'auxiliar',
        'revision_contable' => 'contador',
        'cuentas_asientos'  => 'contador',
    ];

    /** Cómo llegó a la Red. */
    public const ORIGENES = [
        'sistema' => 'Usuario del sistema',
        'web'     => 'Formulario web',
    ];

    /** Horas de validez del enlace para verificar el correo del postulante web. */
    public const VERIFICACION_HORAS = 48;

    /** Postulaciones web por IP y por hora (freno de abuso del formulario público). */
    public const POSTULACIONES_POR_IP_HORA = 5;

    /**
     * Estado de un ingreso/egreso para listados y exportaciones: «En revisión (Red)» para lo
     * que registró la Red y espera revisión; los demás, igual que siempre (ucfirst).
     */
    public static function etiquetaEstadoDocumento(string $estado): string
    {
        return $estado === 'en_revision' ? 'En revisión (Red)' : ucfirst($estado);
    }

    /** Consultas del RUC al SRI desde el formulario público, por IP y por hora. */
    public const CONSULTAS_RUC_POR_IP_HORA = 20;

    public static function badgeMiembro(string $estado): string
    {
        [$txt, $color] = self::ESTADOS_MIEMBRO[$estado] ?? [ucfirst($estado), 'secondary'];
        return '<span class="badge bg-' . $color . ' bg-opacity-10 text-' . $color
            . ' border border-' . $color . ' border-opacity-25">' . htmlspecialchars($txt, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    public static function etiquetaNivel(?string $nivel): string
    {
        return self::NIVELES[(string) $nivel] ?? ucfirst((string) $nivel);
    }

    /** Posición del nivel (1 = auxiliar … 3 = auditor); 0 si no existe. */
    public static function ordenNivel(?string $nivel): int
    {
        $pos = array_search((string) $nivel, array_keys(self::NIVELES), true);
        return $pos === false ? 0 : $pos + 1;
    }

    /** ¿Ese nivel alcanza para tomar el trabajo? */
    public static function nivelAlcanzaTrabajo(string $nivel, string $trabajo): bool
    {
        $minimo = self::NIVEL_MINIMO_TRABAJO[$trabajo] ?? null;
        return $minimo !== null && self::ordenNivel($nivel) >= self::ordenNivel($minimo);
    }

    /**
     * Regla de revisión: revisa siempre alguien de nivel MÁS ALTO que quien hizo el trabajo
     * (auxiliar → contador o auditor; contador → auditor). El trabajo del auditor lo revisa
     * el supervisor de CMG (devuelve false para cualquier miembro). Nadie revisa lo suyo:
     * eso lo controla además red_tareas.ck (revisor <> contador).
     */
    public static function puedeRevisar(string $nivelRevisor, string $nivelPreparador, ?string $trabajo = null): bool
    {
        $r = self::ordenNivel($nivelRevisor);
        $p = self::ordenNivel($nivelPreparador);
        if ($r === 0 || $p === 0) {
            return false;
        }
        if ($trabajo !== null && self::revisaMismoNivel($trabajo)) {
            // Fase 2: un contador revisa a otro contador; un auditor, a otro auditor.
            return $r >= $p && $r >= self::ordenNivel('contador');
        }
        return $r > $p;
    }

    /** ¿En este trabajo puede revisar alguien del mismo nivel? (trabajos de lectura). */
    public static function revisaMismoNivel(string $trabajo): bool
    {
        return in_array($trabajo, self::TRABAJOS_CON_PERIODO, true);
    }

    /** ¿El trabajo se pide con periodo y se hace desde el panel, sin entrar a la empresa? */
    public static function esTrabajoConPeriodo(string $trabajo): bool
    {
        return in_array($trabajo, self::TRABAJOS_CON_PERIODO, true);
    }

    public static function esTrabajoOfrecido(string $trabajo): bool
    {
        return in_array($trabajo, self::TRABAJOS_OFRECIDOS, true);
    }

    /** Trabajos ofrecidos hoy (clave => etiqueta), en el orden del catálogo. */
    public static function trabajosOfrecidos(): array
    {
        return array_intersect_key(self::TRABAJOS, array_flip(self::TRABAJOS_OFRECIDOS));
    }

    /** «01-11-2026 al 30-11-2026», o '' si la tarea no tiene periodo. */
    public static function textoPeriodo(?string $desde, ?string $hasta): string
    {
        if (!$desde || !$hasta) {
            return '';
        }
        $f = static fn (string $d): string => date('d-m-Y', strtotime(substr($d, 0, 10)));
        return $f($desde) . ' al ' . $f($hasta);
    }

    public static function etiquetaMiembro(string $estado): string
    {
        return self::ESTADOS_MIEMBRO[$estado][0] ?? ucfirst($estado);
    }

    /**
     * Especialidades válidas a partir de lo que llega del navegador.
     *
     * @param mixed $valor
     * @return string[]
     */
    public static function normalizarEspecialidades($valor): array
    {
        $lista = is_array($valor) ? array_map('strval', $valor) : [];
        return array_values(array_filter(array_keys(self::ESPECIALIDADES), static fn (string $k): bool => in_array($k, $lista, true)));
    }

    /** Etiquetas de una lista de especialidades guardada (JSON o array). */
    public static function etiquetasEspecialidades($valor): string
    {
        if (is_string($valor)) {
            $valor = json_decode($valor, true);
        }
        $claves = self::normalizarEspecialidades($valor);
        return implode(', ', array_map(static fn (string $k): string => self::ESPECIALIDADES[$k], $claves));
    }

    /** Carpeta de los adjuntos de las solicitudes: fuera de public/, nunca accesible por URL. */
    public static function directorioAdjuntos(): string
    {
        return MVC_ROOT . '/storage/red';
    }

    /** Correo HTML de la Red (misma cabecera en todos los avisos). */
    public static function plantillaCorreo(string $saludo, array $parrafos, string $boton, string $url, string $pie): string
    {
        $e = static fn (string $t): string => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');
        $html = '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:0 auto;color:#1f2937">'
              . '<div style="background:#0f172a;color:#fff;padding:18px 22px;border-radius:10px 10px 0 0;font-size:18px;font-weight:600">Red Contable CaMaGaRe</div>'
              . '<div style="border:1px solid #e5e7eb;border-top:0;padding:22px;border-radius:0 0 10px 10px">'
              . '<p style="margin-top:0">' . $e($saludo) . ':</p>';
        foreach ($parrafos as $p) {
            $html .= '<p>' . $e($p) . '</p>';
        }
        if ($boton !== '' && $url !== '') {
            $html .= '<p style="text-align:center;margin:26px 0"><a href="' . $e($url) . '" style="background:#0d6efd;color:#fff;text-decoration:none;padding:11px 22px;border-radius:8px;display:inline-block;font-weight:600">'
                   . $e($boton) . '</a></p>'
                   . '<p style="font-size:12px;color:#6b7280">Si el botón no funciona, copia este enlace en tu navegador:<br>' . $e($url) . '</p>';
        }
        if ($pie !== '') {
            $html .= '<p style="font-size:12px;color:#6b7280">' . $e($pie) . '</p>';
        }
        return $html . '</div></div>';
    }

    // ─── Tareas ─────────────────────────────────────────────────────────────

    public static function etiquetaEstado(string $estado): string
    {
        return self::ESTADOS_TAREA[$estado][0] ?? ucfirst($estado);
    }

    public static function badgeEstado(string $estado): string
    {
        [$txt, $color] = self::ESTADOS_TAREA[$estado] ?? [ucfirst($estado), 'secondary'];
        return '<span class="badge bg-' . $color . ' bg-opacity-10 text-' . $color
            . ' border border-' . $color . ' border-opacity-25">' . htmlspecialchars($txt, ENT_QUOTES, 'UTF-8') . '</span>';
    }

    public static function etiquetaTrabajo(string $clave): string
    {
        return self::TRABAJOS[$clave] ?? ucfirst($clave);
    }

    /**
     * Lista de trabajos válida a partir de lo que llega del navegador: solo claves del
     * catálogo, sin repetidos, en el orden del catálogo.
     *
     * @param mixed $valor
     * @return string[]
     */
    public static function normalizarTrabajos($valor): array
    {
        $lista = is_array($valor) ? array_map('strval', $valor) : [];
        // Solo los ofrecidos: un trabajo retirado no se puede volver a activar.
        return array_values(array_filter(self::TRABAJOS_OFRECIDOS, static fn (string $k): bool => in_array($k, $lista, true)));
    }

    // ─── Diagnóstico de documentos sin asiento (fase 2, paso 4) ─────────────────

    /** Nombre del nivel en que se puede poner la cuenta que falta (filas «asignables»). */
    public const NIVELES_HUECO = [
        'cliente'      => 'Cliente',
        'proveedor'    => 'Proveedor',
        'empleado'     => 'Empleado',
        'item_compra'  => 'Ítem de compra',
        'producto'     => 'Producto',
        'categoria'    => 'Categoría',
        'marca'        => 'Marca',
        'forma'        => 'Forma de cobro/pago',
        'opcion'       => 'Concepto',
    ];

    /** Tope de filas por grupo de la foto (una empresa sin cuentas General tendría miles). */
    public const FOTO_MAX_FILAS_GRUPO = 25;

    /**
     * Foto del diagnóstico que se guarda en la tarea (red_tareas.diagnostico) a partir del ensayo
     * (SincronizadorAsientosService::ensayarEnRango). Agrupa las filas «asignables» por concepto
     * (qué cuenta falta) y dentro de cada grupo por nivel posible (en qué proveedor, cliente,
     * producto, forma… se puede poner). Los documentos van por número, sin su id interno.
     */
    public static function fotoDiagnostico(array $r, string $desde, string $hasta): array
    {
        $grupos = [];
        foreach ($r['asignables'] ?? [] as $a) {
            $clase = (string) ($a['clase'] ?? '');
            if ($clase === 'forma' || $clase === 'opcion') {
                $claveGrupo = $clase . ':' . ($a['flujo'] ?? $a['naturaleza'] ?? '');
                $titulo = self::mayusculaInicial((string) ($a['concepto'] ?? ''));
                $nivel = $clase;
            } else {
                $claveGrupo = 'c:' . ($a['tipo_asiento'] ?? '') . ':' . ($a['id_asiento_tipo'] ?? '');
                $titulo = trim((string) ($a['seccion'] ?? '') . ' — ' . (string) ($a['concepto'] ?? ''), ' —');
                $nivel = (string) ($a['entidad'] ?? $clase);
            }
            $g = &$grupos[$claveGrupo];
            $g ??= ['clave' => $claveGrupo, 'titulo' => $titulo, 'tipo_cuenta' => (string) ($a['tipo_cuenta'] ?? ''),
                    'documentos' => 0, 'filas' => [], 'mas' => 0];
            $g['documentos'] = max($g['documentos'], (int) ($a['documentos'] ?? 0));
            if (count($g['filas']) >= self::FOTO_MAX_FILAS_GRUPO) {
                $g['mas']++;
            } else {
                $fila = [
                    'nivel'      => $nivel,
                    'nivel_txt'  => self::NIVELES_HUECO[$nivel] ?? self::mayusculaInicial(str_replace('_', ' ', $nivel)),
                    'nombre'     => (string) ($a['nombre'] ?? ''),
                    'documentos' => (int) ($a['documentos'] ?? 0),
                    'inactiva'   => !empty($a['inactiva']),
                    // Lo necesario para proponer la cuenta en ese nivel (paso 5); nunca datos de la empresa.
                    'ref'        => array_intersect_key($a, array_flip(['clave', 'clase', 'entidad', 'id_entidad', 'referencia_texto',
                                                                         'tipo_asiento', 'id_asiento_tipo', 'id_forma', 'flujo',
                                                                         'id_opcion', 'naturaleza'])),
                ];
                if (!empty($a['items'])) {
                    $fila['items'] = array_values(array_map('strval', $a['items']));
                    $fila['items_total'] = (int) ($a['items_total'] ?? count($a['items']));
                }
                $g['filas'][] = $fila;
            }
            unset($g);
        }
        // Filas que el sincronizador ya no listó por su tope por concepto: solo se cuentan.
        foreach ($r['omitidos'] ?? [] as $o) {
            $p = explode('|', (string) ($o['clave_concepto'] ?? '')); // clase|entidad|tipo_asiento|id_asiento_tipo
            $k = 'c:' . ($p[2] ?? '') . ':' . ($p[3] ?? '');
            if (isset($grupos[$k])) {
                $grupos[$k]['mas'] += (int) ($o['filas'] ?? 0);
            }
        }
        $grupos = array_values($grupos);
        usort($grupos, static fn (array $a, array $b): int => [$b['documentos'], $a['titulo']] <=> [$a['documentos'], $b['titulo']]);

        $modulos = [];
        $pend = $ens = $gen = 0;
        foreach ($r['modulos'] ?? [] as $m) {
            $pend += (int) $m['pendientes'];
            $ens  += (int) $m['ensayados'];
            $gen  += (int) $m['generables'];
            $modulos[] = [
                'nombre'     => (string) $m['nombre'],
                'pendientes' => (int) $m['pendientes'],
                'ensayados'  => (int) $m['ensayados'],
                'generables' => (int) $m['generables'],
                'problemas'  => array_map(static fn (array $p): array => [
                    'motivo'     => (string) $p['motivo'],
                    'total'      => (int) $p['total'],
                    'documentos' => array_values(array_filter(array_map(
                        static fn (array $d): string => (string) ($d['numero'] ?? ''), $p['documentos'] ?? []))),
                ], $m['problemas'] ?? []),
            ];
        }

        return [
            'version'  => 1,
            'desde'    => $desde,
            'hasta'    => $hasta,
            'truncado' => !empty($r['truncado']),
            'totales'  => ['pendientes' => $pend, 'ensayados' => $ens, 'generables' => $gen,
                           'huecos' => count($grupos), 'truncado' => !empty($r['truncado'])],
            'modulos'  => $modulos,
            'grupos'   => $grupos,
        ];
    }

    // ─── Revisión contable: hallazgos y observaciones (fase 2, paso 6) ─────────

    /** Tipo de hallazgo de Auditoría Contable => texto para la Red. */
    public const HALLAZGOS_TIPO = [
        'faltante'             => 'Falta asiento',
        'duplicado'            => 'Asiento duplicado',
        'monto_no_coincide'    => 'Monto no coincide con el asiento',
        'monto_informativo'    => 'Monto distinto (informativo)',
        'descuadrado'          => 'Asiento descuadrado',
        'cab_vs_detalle'       => 'Cabecera distinta del detalle',
        'huerfano'             => 'Asiento sin documento',
        'estado_incoherente'   => 'Estado incoherente',
        'ambiente_incoherente' => 'Ambiente incoherente',
        'devengo_suscripcion'  => 'Devengo de suscripción',
    ];

    /** Tope de filas de hallazgos que se guardan en la foto (el total sí se cuenta completo). */
    public const FOTO_MAX_HALLAZGOS = 400;

    /** Tipos, importancias y referencias de una observación de la Red. */
    public const OBS_TIPOS = ['error' => 'Error', 'riesgo' => 'Riesgo', 'mejora' => 'Mejora'];
    public const OBS_IMPORTANCIAS = ['alta' => 'Alta', 'media' => 'Media', 'baja' => 'Baja'];
    public const OBS_REFERENCIAS = ['general' => 'General', 'cuenta' => 'Cuenta', 'asiento' => 'Asiento', 'hallazgo' => 'Hallazgo'];
    public const OBS_ESTADOS = [
        'pendiente'  => ['Por revisar', 'warning'],
        'devuelta'   => ['Devuelta', 'danger'],
        'aprobada'   => ['Aprobada', 'success'],
        'descartada' => ['Descartada', 'secondary'],
    ];
    /** Decisión del revisor sobre una observación => estado. */
    public const OBS_DECISIONES = ['aprobar' => 'aprobada', 'devolver' => 'devuelta', 'descartar' => 'descartada'];

    /**
     * Foto de los hallazgos de Auditoría Contable del periodo, para la Red: sin ids de documentos
     * ni datos de la empresa; con el número del documento, el cliente o proveedor, los montos y el
     * id del asiento (el expediente lo abre solo si es del periodo).
     */
    public static function fotoHallazgos(array $hallazgos, string $desde, string $hasta): array
    {
        $porTipo = [];
        $filas = [];
        usort($hallazgos, static fn (array $a, array $b): int =>
            [(string) ($a['fecha_documento'] ?? ''), (string) $a['tipo_hallazgo']] <=> [(string) ($b['fecha_documento'] ?? ''), (string) $b['tipo_hallazgo']]);
        foreach ($hallazgos as $h) {
            $tipo = (string) $h['tipo_hallazgo'];
            $porTipo[$tipo] = ($porTipo[$tipo] ?? 0) + 1;
            if (count($filas) >= self::FOTO_MAX_HALLAZGOS) {
                continue;
            }
            $filas[] = [
                'n'          => count($filas) + 1,
                'tipo'       => $tipo,
                'tipo_txt'   => self::HALLAZGOS_TIPO[$tipo] ?? self::mayusculaInicial(str_replace('_', ' ', $tipo)),
                'origen_txt' => self::etiquetaOrigenAsiento((string) ($h['modulo_origen'] ?? '')),
                'numero'     => (string) ($h['documento_numero'] ?? ''),
                'entidad'    => (string) ($h['entidad_nombre'] ?? ''),
                'fecha'      => !empty($h['fecha_documento']) ? date('d-m-Y', strtotime((string) $h['fecha_documento'])) : '',
                'monto_documento' => $h['monto_documento'] !== null ? round((float) $h['monto_documento'], 2) : null,
                'monto_asiento'   => $h['monto_asiento'] !== null ? round((float) $h['monto_asiento'], 2) : null,
                'diferencia'      => $h['diferencia'] !== null ? round((float) $h['diferencia'], 2) : null,
                'detalle'    => (string) ($h['detalle'] ?? ''),
                'id_asiento' => !empty($h['id_asiento']) ? (int) $h['id_asiento'] : null,
            ];
        }
        $tipos = [];
        foreach ($porTipo as $t => $c) {
            $tipos[] = ['tipo' => $t, 'tipo_txt' => self::HALLAZGOS_TIPO[$t] ?? $t, 'total' => $c];
        }
        usort($tipos, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);
        return ['version' => 1, 'desde' => $desde, 'hasta' => $hasta,
                'total' => count($hallazgos), 'truncado' => count($hallazgos) > count($filas),
                'tipos' => $tipos, 'filas' => $filas];
    }

    private static function mayusculaInicial(string $t): string
    {
        return $t === '' ? '' : mb_strtoupper(mb_substr($t, 0, 1)) . mb_substr($t, 1);
    }
}
