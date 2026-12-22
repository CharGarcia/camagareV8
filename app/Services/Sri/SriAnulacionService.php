<?php

declare(strict_types=1);

namespace App\Services\Sri;

use App\Helpers\AccionesModulo;
use App\Helpers\Correos;
use App\models\SriConfigDescarga;
use App\repositories\modulos\SriAnulacionRepository;
use App\Rules\SriAnulacionRules;
use App\Services\GuardadoUnicoService;
use App\Services\LogSistemaService;
use App\Services\modulos\AccionesModuloService;
use App\Services\modulos\SriDescargaAutomaticaService;
use App\Services\Sri\Anulacion\DocumentoAnulableSri;
use App\Services\Sri\Anulacion\FacturaVentaAnulable;
use Exception;

/**
 * Anulación de comprobantes en el SRI desde el botón «Anular» de cada módulo.
 * Diseño: docs/diseno/anulacion-sri-fase1.md
 *
 *   modo()      decide qué hace el botón (rápido, sin abrir el portal):
 *               solo_sistema | sri_y_sistema | completar_sistema | sin_permiso_sri |
 *               sin_credenciales | en_curso | bloqueado
 *   solicitar() envía la solicitud al portal (SriAnulacionPortalService) y, si el SRI la
 *               acepta, anula en el sistema con el anular() del módulo.
 *
 * Se habilita por fases con config/app.php → sri_anulacion.modo:
 *   'off' (nadie), 'superadmin' (solo nivel 3, mientras se confirma con la primera
 *   anulación real) o 'todos' (según §9.1: nivel 2 y 3, nivel 1 con la casilla).
 */
class SriAnulacionService
{
    public const MODULO_GUARDADO = 'anulacion_sri';
    private const MENSAJE_AJENO = 'Este documento lo registró otro usuario. Sin el permiso de Acceso total en el módulo solo puede consultar y anular los que usted registró.';

    public function __construct(
        private SriAnulacionRepository $repo,
        private SriAnulacionRules $rules,
        private LogSistemaService $log,
        private ?SriAnulacionPortalService $portal = null,
        private ?SriConfigDescarga $credenciales = null,
    ) {
        $this->portal ??= new SriAnulacionPortalService();
        $this->credenciales ??= new SriConfigDescarga();
    }

    public static function crear(): self
    {
        return new self(new SriAnulacionRepository(), new SriAnulacionRules(), new LogSistemaService());
    }

    /** Adaptador del módulo. Fase 1: factura de venta. */
    public static function documento(string $modulo): DocumentoAnulableSri
    {
        return match ($modulo) {
            'factura_venta'      => new FacturaVentaAnulable(),
            'liquidacion_compra' => new \App\Services\Sri\Anulacion\LiquidacionCompraAnulable(),
            'nota_credito'       => new \App\Services\Sri\Anulacion\NotaCreditoAnulable(),
            'retencion_compra'   => new \App\Services\Sri\Anulacion\RetencionCompraAnulable(),
            'factura_reembolso'  => new \App\Services\Sri\Anulacion\FacturaReembolsoAnulable(),
            default => throw new Exception('Este documento todavía no se puede anular en el SRI desde el sistema.'),
        };
    }

    /** Solo para tools/test_anulacion_sri.php: fuerza la habilitación sin tocar la configuración. */
    public static ?string $forzarHabilitacion = null;

    /** 'off' | 'superadmin' | 'todos' (config/app.php → sri_anulacion.modo). */
    public static function habilitacion(): string
    {
        if (self::$forzarHabilitacion !== null) {
            return self::$forzarHabilitacion;
        }
        $cfg = is_file(MVC_CONFIG . '/app.php') ? require MVC_CONFIG . '/app.php' : [];
        $modo = (string) ($cfg['sri_anulacion']['modo'] ?? 'superadmin');
        return in_array($modo, ['off', 'superadmin', 'todos'], true) ? $modo : 'superadmin';
    }

    /**
     * Qué hace el botón Anular con este documento.
     *
     * @param int|null $idUsuarioFiltro registros propios (§6): id del usuario sin acceso total, o null
     * @return array{modo:string, mensaje:string, datos?:array, solicitud?:array, puede_usar_sri?:bool}
     */
    public function modo(DocumentoAnulableSri $doc, int $id, int $idEmpresa, int $idUsuario, int $nivel, ?int $idUsuarioFiltro, bool $consultarWs = true): array
    {
        $datos = $doc->datos($id, $idEmpresa);
        if ($datos === null) {
            throw new Exception('Documento no encontrado.');
        }
        if (!self::esRegistroPropio($datos, $idUsuarioFiltro)) {
            return ['modo' => 'bloqueado', 'mensaje' => self::MENSAJE_AJENO];
        }
        $soloSistema = ['modo' => 'solo_sistema', 'mensaje' => ''];

        if (!$this->repo->disponible() || self::habilitacion() === 'off' || !$this->rules->requiereSri($datos)) {
            return $soloSistema;
        }

        $viva = $this->repo->getViva($idEmpresa, $datos['clave_acceso']);
        if ($viva) {
            if ($viva['estado'] === 'anulada_sri') {
                return ['modo' => 'completar_sistema', 'solicitud' => $this->resumen($viva),
                    'mensaje' => 'El SRI ya aceptó la anulación de este comprobante; falta anularlo en el sistema.'];
            }
            if ($viva['estado'] === 'completada') {
                // El SRI ya la anuló por esta vía: nunca se vuelve a pedir.
                return $soloSistema;
            }
            // Solicitud trabada (respuesta no reconocida o proceso cortado): el webservice decide.
            // Ya no vigente = el SRI la anuló → falta anularla en el sistema (cualquier comprobante);
            // AUTORIZADO en uno que se anula EN EL ACTO (factura 01, liquidación 03) = el SRI no la
            // registró → se cierra y se deja pedir otra vez.
            $trabada = $viva['estado'] === 'error_verificar'
                || ($viva['estado'] === 'procesando'
                    && strtotime((string) ($viva['updated_at'] ?? $viva['created_at'])) < time() - 600);
            // Solo quien puede anular en el SRI la destraba; a los demás la resuelve el seguimiento.
            if ($consultarWs && $trabada
                && $this->puedeUsarSri($doc, $datos, $idEmpresa, $idUsuario, $nivel, $idUsuarioFiltro)) {
                // Un comprobante anulado puede volver «sin autorizaciones» en vez de ANULADO: lo
                // distingue vigenciaEnSri(). Si no contesta, sigue «en curso» y lo resuelve el seguimiento.
                $vigencia = $this->vigenciaEnSri($datos['clave_acceso']);
                $enElActo = in_array((string) $viva['tipo_comprobante'], ['01', '03'], true);
                if ($vigencia === 'autorizado' && !$enElActo) {
                    // NC y retención: puede estar esperando al receptor; se libera a las 24 h (seguimiento).
                    return ['modo' => 'en_curso', 'solicitud' => $this->resumen($viva),
                        'mensaje' => 'La solicitud de anulación ya se envió y el SRI todavía reporta el comprobante como AUTORIZADO: '
                            . 'puede estar esperando que el receptor la acepte. El sistema lo revisa solo; si a las 24 horas del envío '
                            . 'sigue autorizado, podrá pulsar Anular otra vez.'];
                }
                if ($vigencia === 'sin_confirmar') {
                    return ['modo' => 'en_curso', 'solicitud' => $this->resumen($viva),
                        'mensaje' => 'Ya se envió una solicitud de anulación y en este momento el SRI no responde si el comprobante quedó anulado. '
                            . 'Vuelva a pulsar Anular en unos minutos: el sistema se lo preguntará otra vez.'];
                }
                if ($vigencia === 'autorizado') {
                    $this->cerrar((int) $viva['id'], $idEmpresa, 'rechazada_sri', ['mensaje_sistema' =>
                        'El SRI no registró esta solicitud (el comprobante seguía AUTORIZADO al volver a pulsar Anular). Se permitió pedirla otra vez.'], $idUsuario);
                    $viva = null;
                } else {
                    $this->cerrar((int) $viva['id'], $idEmpresa, 'anulada_sri', ['confirmado_at' => 'NOW()',
                        'mensaje_sistema' => 'Confirmado por el webservice del SRI: el comprobante ya no está autorizado.'], $idUsuario);
                    $viva = $this->repo->getPorIdEmpresa((int) $viva['id'], $idEmpresa);
                    return ['modo' => 'completar_sistema', 'solicitud' => $this->resumen($viva),
                        'mensaje' => 'El SRI ya anuló este comprobante; falta anularlo en el sistema.'];
                }
            }
        }
        if ($viva) {
            return ['modo' => 'en_curso', 'solicitud' => $this->resumen($viva),
                'mensaje' => $this->textoEstado($viva['estado'])];
        }

        // Lo primero: ¿ya se anuló a mano en el portal? Entonces no hace falta permiso ni clave
        // del SRI, se anula solo en el sistema (hay empresas que no usan la anulación directa).
        $vigencia = $consultarWs ? $this->vigenciaEnSri($datos['clave_acceso']) : 'sin_confirmar';
        if ($vigencia === 'no_vigente') {
            return $soloSistema;
        }

        if (!$this->puedeUsarSri($doc, $datos, $idEmpresa, $idUsuario, $nivel, $idUsuarioFiltro)) {
            return ['modo' => 'sin_permiso_sri', 'mensaje' => self::habilitacion() === 'superadmin'
                ? 'La anulación directa en el SRI está en prueba y por ahora solo la puede hacer un superadministrador. Anúlela en el portal del SRI y luego pulse Anular.'
                : ($nivel >= 2
                    ? 'Un superadministrador le quitó el permiso de anular en el SRI en este módulo. Pídale que lo haga o que se lo devuelva,'
                    : 'La anulación en el SRI la hace un administrador. Pídasela,') . ' o anúlela en el portal del SRI y luego pulse Anular.'];
        }

        $cfgSri = $this->credenciales->getPorEmpresa($idEmpresa);
        if (!$this->rules->credencialesUsables($cfgSri)) {
            $bloqueada = $cfgSri !== null && \App\Helpers\Booleano::es($cfgSri['login_bloqueado'] ?? false);
            $motivo = trim((string) ($cfgSri['login_bloqueado_motivo'] ?? ''));
            $situacion = $vigencia === 'autorizado'
                ? 'El SRI todavía reporta este comprobante como AUTORIZADO, por eso no se puede anular aquí. '
                    . 'Anúlelo en el portal del SRI y vuelva a pulsar Anular (si acaba de anularlo, el SRI puede tardar en reflejarlo). '
                : 'No se pudo confirmar con el SRI si este comprobante ya está anulado. '
                    . 'Si ya lo anuló en el portal del SRI, espere unos minutos y vuelva a pulsar Anular. ';
            return ['modo' => 'sin_credenciales', 'enlace' => 'modulos/descargas_sri', 'clave_bloqueada' => $bloqueada,
                'titulo' => $vigencia === 'autorizado' ? 'Sigue autorizado en el SRI' : 'No se pudo confirmar con el SRI',
                'mensaje' => $situacion . ($bloqueada
                    ? 'La anulación directa no está disponible: el SRI rechazó el RUC o la clave guardados en la empresa, y se bloqueó su uso automático para que el SRI no bloquee el usuario'
                        . ($motivo !== '' ? ' (' . mb_substr($motivo, 0, 200) . ')' : '') . '. '
                        . 'Para volver a usarla, actualice la clave en Descargas SRI → botón «Contraseña SRI».'
                    : 'Opcional: si prefiere que el sistema lo anule en el SRI por usted, registre la clave del SRI '
                        . 'en Descargas SRI → botón «Contraseña SRI».')];
        }

        try {
            $doc->validar($datos, $idEmpresa);
        } catch (\Throwable $e) {
            return ['modo' => 'bloqueado', 'mensaje' => $e->getMessage()];
        }

        return ['modo' => 'sri_y_sistema', 'mensaje' => '', 'datos' => $this->datosVisibles($datos)];
    }

    /**
     * Envía la solicitud al SRI y, si la acepta, anula en el sistema.
     *
     * @param callable|null $onProgreso fn(int $pct, string $mensaje)
     * @return array{estado:string, ok:bool, mensaje:string, id_anulacion:int|null, ya_existia?:bool}
     */
    public function solicitar(
        DocumentoAnulableSri $doc,
        int $id,
        int $idEmpresa,
        int $idUsuario,
        int $nivel,
        ?int $idUsuarioFiltro,
        ?string $token,
        ?string $correoManual,
        ?callable $onProgreso = null
    ): array {
        $modo = $this->modo($doc, $id, $idEmpresa, $idUsuario, $nivel, $idUsuarioFiltro, false);

        if ($modo['modo'] === 'completar_sistema') {
            return $this->completarSistema($doc, $this->repo->getPorIdEmpresa((int) $modo['solicitud']['id'], $idEmpresa), $idUsuario);
        }
        if ($modo['modo'] === 'en_curso') {
            return ['estado' => $modo['solicitud']['estado'], 'ok' => false, 'ya_existia' => true,
                'mensaje' => $modo['mensaje'], 'id_anulacion' => (int) $modo['solicitud']['id']];
        }
        if ($modo['modo'] !== 'sri_y_sistema') {
            throw new Exception($modo['mensaje'] ?: 'Este comprobante no se anula en el SRI desde aquí.');
        }

        $datos = $doc->datos($id, $idEmpresa);
        if (empty($datos['correo_receptor'])) {
            $datos['correo_receptor'] = Correos::primero($correoManual);
        }
        $this->rules->validarDatosSolicitud($datos);

        if (!$this->repo->tomarPortal($idEmpresa)) {
            throw new Exception('Hay otra conexión al SRI en curso para esta empresa. Intente en un momento.');
        }
        try {
            // 1. Registrar la solicitud (transacción corta, con candado por clave).
            $creada = $this->registrarSolicitud($doc, $datos, $idEmpresa, $idUsuario, $token);
            if ($creada['ya_existia']) {
                $sol = $this->repo->getPorIdEmpresa($creada['id'], $idEmpresa);
                return ['estado' => $sol['estado'] ?? 'procesando', 'ok' => ($sol['estado'] ?? '') === 'completada',
                    'ya_existia' => true, 'mensaje' => $this->textoEstado($sol['estado'] ?? 'procesando'), 'id_anulacion' => $creada['id']];
            }
            $idSol = $creada['id'];

            // 2. Portal del SRI (fuera de transacción: tarda hasta un par de minutos).
            $cfg = $this->credenciales->getPorEmpresa($idEmpresa);
            $clave = SriDescargaAutomaticaService::desencriptarClave((string) ($cfg['sri_clave'] ?? ''));
            if ($clave === '') {
                $this->cerrar($idSol, $idEmpresa, 'rechazada_sri', ['mensaje_sistema' => 'No se pudo leer la clave del SRI guardada.'], $idUsuario);
                throw new Exception('No se pudo leer la clave del SRI guardada. Vuelva a registrarla en Descargas SRI.');
            }
            try {
                $r = $this->portal->ejecutar((string) $cfg['sri_usuario'], $clave, self::paraPortal($datos), true, $onProgreso);
            } catch (\Throwable $e) {
                $r = ['ok' => false, 'resultado' => 'indeterminado', 'enviado' => true, 'error' => $e->getMessage()];
            }
            unset($clave);

            // 3. Resultado del portal → estado.
            return $this->aplicarResultado($doc, $idSol, $idEmpresa, $idUsuario, $r);
        } finally {
            $this->repo->soltarPortal($idEmpresa);
        }
    }

    /**
     * Prueba SIN enviar: entra al portal, llena el formulario con los datos del documento y
     * saca una captura, sin pulsar «Solicitar» ni guardar nada. Para comprobar el llenado
     * antes de la primera anulación real (tools/sri_anulacion_prueba.php).
     */
    public function probarSinEnviar(DocumentoAnulableSri $doc, int $id, int $idEmpresa, ?string $correoManual = null, ?callable $onProgreso = null): array
    {
        $datos = $doc->datos($id, $idEmpresa);
        if ($datos === null) {
            throw new Exception('Documento no encontrado.');
        }
        if (empty($datos['correo_receptor'])) {
            $datos['correo_receptor'] = Correos::primero($correoManual);
        }
        $this->rules->validarDatosSolicitud($datos);
        $cfg = $this->credenciales->getPorEmpresa($idEmpresa);
        if (!$this->rules->credencialesUsables($cfg)) {
            throw new Exception('La empresa no tiene la clave del SRI registrada (o está bloqueada).');
        }
        if (!$this->repo->tomarPortal($idEmpresa)) {
            throw new Exception('Hay otra conexión al SRI en curso para esta empresa.');
        }
        try {
            $clave = SriDescargaAutomaticaService::desencriptarClave((string) $cfg['sri_clave']);
            if ($clave === '') {
                throw new Exception('No se pudo leer la clave del SRI guardada. Vuelva a registrarla en Descargas SRI.');
            }
            $r = $this->portal->ejecutar((string) $cfg['sri_usuario'], $clave, self::paraPortal($datos), false, $onProgreso);
            unset($clave);
            if (!empty($r['credenciales_incorrectas'])) {
                (new SriConfigDescarga())->bloquearLogin($idEmpresa, (string) ($r['error'] ?? 'Clave SRI incorrecta (prueba de anulación).'));
            }
            $r['datos_enviados'] = $this->datosVisibles($datos);
            return $r;
        } finally {
            $this->repo->soltarPortal($idEmpresa);
        }
    }

    /** Historial de solicitudes del documento (pestaña SRI). */
    public function historial(string $modulo, int $idDocumento, int $idEmpresa): array
    {
        return array_map(function (array $h): array {
            $h['estado_texto'] = $this->etiquetaEstado($h['estado']);
            return $h;
        }, $this->repo->getHistorial($idEmpresa, $modulo, $idDocumento));
    }

    // ── Internos (también los usa SriAnulacionSeguimientoService) ─────────────

    public function puedeUsarSri(DocumentoAnulableSri $doc, array $datos, int $idEmpresa, int $idUsuario, int $nivel, ?int $idUsuarioFiltro): bool
    {
        $hab = self::habilitacion();
        if ($hab === 'off' || ($hab === 'superadmin' && $nivel < 3)) {
            return false;
        }
        if (!self::esRegistroPropio($datos, $idUsuarioFiltro)) {
            return false;
        }
        return AccionesModuloService::crear()->puede($idUsuario, $nivel, $idEmpresa, $doc->rutaModulo(), AccionesModulo::ANULAR_SRI);
    }

    /**
     * Registros propios (§6): sin acceso total, solo los documentos que él registró. Vale
     * created_by o id_usuario (la columna con que filtran los listados de estos módulos).
     *
     * @param int|null $idUsuarioFiltro id del usuario sin acceso total, o null (sin restricción)
     */
    public static function esRegistroPropio(array $datos, ?int $idUsuarioFiltro): bool
    {
        return $idUsuarioFiltro === null
            || in_array($idUsuarioFiltro, [(int) ($datos['created_by'] ?? 0), (int) ($datos['id_usuario'] ?? 0)], true);
    }

    /** Lanza Exception si el documento no es de la empresa o, sin acceso total, lo registró otro. */
    public function exigirRegistroPropio(DocumentoAnulableSri $doc, int $id, int $idEmpresa, ?int $idUsuarioFiltro): array
    {
        $datos = $doc->datos($id, $idEmpresa);
        if ($datos === null) {
            throw new Exception('Documento no encontrado.');
        }
        if (!self::esRegistroPropio($datos, $idUsuarioFiltro)) {
            throw new Exception(self::MENSAJE_AJENO);
        }
        return $datos;
    }

    /** Anula en el sistema una solicitud que el SRI ya aceptó. */
    public function completarSistema(DocumentoAnulableSri $doc, ?array $sol, int $idUsuario): array
    {
        if (!$sol) {
            throw new Exception('No se encontró la solicitud de anulación.');
        }
        $idSol = (int) $sol['id'];
        $idEmpresa = (int) $sol['id_empresa'];
        try {
            $doc->anularEnSistema((int) $sol['id_documento'], $idEmpresa, $idUsuario, $idSol);
            $this->cerrar($idSol, $idEmpresa, 'completada', ['confirmado_at' => 'NOW()', 'mensaje_sistema' => null], $idUsuario);
            return ['estado' => 'completada', 'ok' => true, 'id_anulacion' => $idSol,
                'mensaje' => 'Anulada en el SRI y en el sistema.'];
        } catch (\Throwable $e) {
            // «ya está anulada» = alguien la anuló en el sistema entre tanto: se da por completa.
            if (preg_match('/ya (está|se encuentra) anulad/iu', $e->getMessage()) === 1) { // «ya está anulada», «ya se encuentra anulada»
                $this->cerrar($idSol, $idEmpresa, 'completada', ['confirmado_at' => 'NOW()'], $idUsuario);
                return ['estado' => 'completada', 'ok' => true, 'id_anulacion' => $idSol, 'mensaje' => 'Anulada en el SRI y en el sistema.'];
            }
            $this->cerrar($idSol, $idEmpresa, 'anulada_sri', ['mensaje_sistema' => mb_substr($e->getMessage(), 0, 1000)], $idUsuario);
            return ['estado' => 'anulada_sri', 'ok' => false, 'id_anulacion' => $idSol,
                'mensaje' => 'El SRI aceptó la anulación, pero no se pudo anular en el sistema: ' . $e->getMessage()
                    . ' Corrija eso y pulse Anular otra vez (ya no se volverá a pedir al SRI).'];
        }
    }

    public function cerrar(int $idSol, int $idEmpresa, string $estado, array $extra, ?int $idUsuario): void
    {
        $this->repo->actualizarEstado($idSol, $idEmpresa, $estado, $extra, $idUsuario);
        $this->log->registrar((int) ($idUsuario ?? 0), $idEmpresa, 'ESTADO_ANULACION_SRI', 'sri_anulaciones', $idSol, null,
            array_merge(['estado' => $estado], array_filter($extra, fn($v) => $v !== null && $v !== 'NOW()')));
    }

    public function etiquetaEstado(string $estado): string
    {
        return [
            'procesando'         => 'Enviando al SRI',
            'enviada'            => 'Aceptada por el SRI',
            'pendiente_receptor' => 'Esperando al receptor',
            'anulada_sri'        => 'Anulada en el SRI, falta el sistema',
            'completada'         => 'Anulada en el SRI y en el sistema',
            'rechazada_sri'      => 'No anulada',
            'error_verificar'    => 'Por verificar',
            'sin_efecto'         => 'Sin efecto',
        ][$estado] ?? $estado;
    }

    /**
     * ¿El comprobante sigue vigente en el SRI? Solo consulta el webservice (sin clave).
     *
     *   'autorizado'    el SRI lo reporta AUTORIZADO
     *   'no_vigente'    ANULADO / NO AUTORIZADO / RECHAZADO, o el SRI responde bien pero ya no
     *                   tiene ninguna autorización para la clave (se pregunta dos veces, por si
     *                   la primera respuesta vacía fue un fallo pasajero)
     *   'sin_confirmar' no respondió, respondió un error, o RECHAZADA con error 80 (clave con
     *                   fecha fuera del rango que consulta el SRI): no prueba que esté anulado
     */
    public function vigenciaEnSri(string $claveAcceso): string
    {
        try {
            for ($intento = 1; $intento <= 2; $intento++) {
                $ws = $this->consultarWs($claveAcceso);
                $estado = strtoupper(trim((string) ($ws['estado'] ?? '')));
                if ($estado === 'AUTORIZADO') {
                    return 'autorizado';
                }
                if (in_array($estado, ['ANULADO', 'NO AUTORIZADO', 'RECHAZADO'], true)) {
                    return 'no_vigente';
                }
                if (($ws['errores'][0]['mensaje'] ?? '') !== SriWebserviceService::SIN_AUTORIZACIONES) {
                    return 'sin_confirmar';
                }
            }
            return 'no_vigente';
        } catch (\Throwable $e) {
            return 'sin_confirmar';
        }
    }

    /** Aparte para poder probar vigenciaEnSri() sin salir al SRI. */
    protected function consultarWs(string $claveAcceso): array
    {
        return (new SriEnvioService())->verificarAutorizacion($claveAcceso, '2');
    }

    // ── Privados ──────────────────────────────────────────────────────────────

    /** @return array{id:int, ya_existia:bool} */
    private function registrarSolicitud(DocumentoAnulableSri $doc, array $datos, int $idEmpresa, int $idUsuario, ?string $token): array
    {
        $guardado = new GuardadoUnicoService();
        $this->repo->beginTransaction();
        try {
            $previo = $guardado->previo($token, $idEmpresa, self::MODULO_GUARDADO);
            if ($previo) {
                $this->repo->rollBack();
                return ['id' => $previo['id_registro'], 'ya_existia' => true];
            }
            $this->repo->lockClave($idEmpresa, $datos['clave_acceso']);
            $viva = $this->repo->getViva($idEmpresa, $datos['clave_acceso']);
            if ($viva) {
                $this->repo->rollBack();
                return ['id' => (int) $viva['id'], 'ya_existia' => true];
            }
            $fila = [
                'id_empresa'              => $idEmpresa,
                'modulo'                  => $doc->modulo(),
                'id_documento'            => (int) $datos['id'],
                'tipo_comprobante'        => $datos['tipo_comprobante'],
                'clave_acceso'            => $datos['clave_acceso'],
                'fecha_autorizacion'      => substr((string) $datos['fecha_autorizacion'], 0, 10),
                'identificacion_receptor' => $datos['identificacion_receptor'],
                'correo_receptor'         => $datos['correo_receptor'],
            ];
            $idSol = $this->repo->crear($fila, $idUsuario);
            $guardado->registrar($token, $idEmpresa, self::MODULO_GUARDADO, $idSol, $datos['numero'] ?? null, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'SOLICITAR_ANULACION_SRI', 'sri_anulaciones', $idSol, null,
                array_merge($fila, ['numero' => $datos['numero'] ?? null]));
            $this->repo->commit();
            return ['id' => $idSol, 'ya_existia' => false];
        } catch (\Throwable $e) {
            if ($this->repo->enTransaccion()) {
                $this->repo->rollBack();
            }
            throw $e;
        }
    }

    private function aplicarResultado(DocumentoAnulableSri $doc, int $idSol, int $idEmpresa, int $idUsuario, array $r): array
    {
        $mensajeSri = trim((string) ($r['mensaje'] ?? ''));
        $error = trim((string) ($r['error'] ?? ''));

        if (!empty($r['credenciales_incorrectas'])) {
            $this->credenciales->bloquearLogin($idEmpresa, $error !== '' ? $error : 'Clave SRI incorrecta (anulación).');
            $this->cerrar($idSol, $idEmpresa, 'rechazada_sri', ['mensaje_sistema' => 'El SRI rechazó el RUC o la clave guardados.'], $idUsuario);
            return ['estado' => 'rechazada_sri', 'ok' => false, 'id_anulacion' => $idSol, 'mensaje' =>
                'El SRI rechazó el RUC o la clave guardados en Descargas SRI. Se bloqueó su uso automático para que el SRI no bloquee el usuario: '
                . 'actualice la clave en Descargas SRI → Contraseña SRI. No se envió la solicitud de anulación.'];
        }

        switch ($r['resultado'] ?? '') {
            case 'aceptada':
                $this->cerrar($idSol, $idEmpresa, 'enviada', ['mensaje_sri' => $mensajeSri, 'enviado_at' => 'NOW()'], $idUsuario);
                $res = $this->completarSistema($doc, $this->repo->getPorIdEmpresa($idSol, $idEmpresa), $idUsuario);
                $res['mensaje_sri'] = $mensajeSri;
                return $res;

            case 'pendiente_receptor':
                // NC, ND y retenciones: el SRI recibió la solicitud y espera que el receptor la
                // acepte. El seguimiento (cron) anula en el sistema cuando el SRI la dé por ANULADA.
                $this->cerrar($idSol, $idEmpresa, 'pendiente_receptor', ['mensaje_sri' => $mensajeSri, 'enviado_at' => 'NOW()'], $idUsuario);
                return ['estado' => 'pendiente_receptor', 'ok' => false, 'id_anulacion' => $idSol, 'mensaje_sri' => $mensajeSri,
                    'mensaje' => 'El SRI recibió la solicitud de anulación y espera que el receptor la acepte'
                        . ($mensajeSri !== '' ? ' (' . $mensajeSri . ')' : '') . '. '
                        . 'Cuando el SRI la marque como ANULADA, el sistema anulará el documento automáticamente. '
                        . 'No envíe la anulación otra vez.'];

            case 'rechazada':
                $this->cerrar($idSol, $idEmpresa, 'rechazada_sri', ['mensaje_sri' => $mensajeSri, 'enviado_at' => 'NOW()'], $idUsuario);
                return ['estado' => 'rechazada_sri', 'ok' => false, 'id_anulacion' => $idSol, 'mensaje_sri' => $mensajeSri,
                    'mensaje' => 'El SRI no aceptó la anulación: ' . ($mensajeSri !== '' ? $mensajeSri : 'sin detalle') . '. No se cambió nada.'];

            case 'no_enviada':
                $this->cerrar($idSol, $idEmpresa, 'rechazada_sri', ['mensaje_sistema' => mb_substr($error, 0, 1000)], $idUsuario);
                return ['estado' => 'rechazada_sri', 'ok' => false, 'id_anulacion' => $idSol,
                    'mensaje' => 'No se envió la solicitud al SRI: ' . ($error !== '' ? $error : 'error en el portal') . ' No se cambió nada.'];

            default: // indeterminado: se pulsó «Solicitar» (o pudo pulsarse) y no hay respuesta clara
                $this->cerrar($idSol, $idEmpresa, 'error_verificar', [
                    'mensaje_sri' => $mensajeSri !== '' ? $mensajeSri : null,
                    'mensaje_sistema' => mb_substr($error !== '' ? $error : 'Respuesta del SRI no reconocida.', 0, 1000),
                    'enviado_at' => 'NOW()',
                ], $idUsuario);
                return ['estado' => 'error_verificar', 'ok' => false, 'id_anulacion' => $idSol,
                    'mensaje' => 'No se pudo confirmar la respuesta del SRI. El sistema lo volverá a verificar automáticamente; '
                        . 'no envíe la anulación otra vez. Puede revisar el estado en el portal del SRI.'];
        }
    }

    /** Lo que va al script Node. */
    private static function paraPortal(array $d): array
    {
        return [
            'tipoComprobante'        => $d['tipo_texto'],
            'tipoCodigo'             => $d['tipo_comprobante'] ?? '', // por si la opción del portal lleva el código
            'fechaAutorizacion'      => date('d/m/Y', strtotime((string) $d['fecha_autorizacion'])),
            'claveAcceso'            => $d['clave_acceso'],
            'numeroAutorizacion'     => $d['clave_acceso'], // en comprobantes electrónicos, el número es la clave
            'identificacionReceptor' => $d['identificacion_receptor'],
            'correoReceptor'         => $d['correo_receptor'],
            'ambiente'               => (string) ($d['tipo_ambiente'] ?? ''), // 1 pruebas · 2 producción: qué «Anulación» del menú
        ];
    }

    /** Los 6 datos que se muestran en la confirmación (sin la cabecera interna). */
    private function datosVisibles(array $d): array
    {
        return [
            'numero'                  => $d['numero'] ?? '',
            'tipo_comprobante'        => $d['tipo_texto'],
            'fecha_autorizacion'      => $d['fecha_autorizacion'] ? date('d/m/Y', strtotime((string) $d['fecha_autorizacion'])) : '',
            'clave_acceso'            => $d['clave_acceso'],
            'numero_autorizacion'     => $d['clave_acceso'],
            'identificacion_receptor' => $d['identificacion_receptor'],
            'correo_receptor'         => $d['correo_receptor'] ?? '',
        ];
    }

    private function resumen(array $sol): array
    {
        return ['id' => (int) $sol['id'], 'estado' => $sol['estado'], 'estado_texto' => $this->etiquetaEstado($sol['estado']),
            'mensaje_sri' => $sol['mensaje_sri'], 'mensaje_sistema' => $sol['mensaje_sistema'], 'created_at' => $sol['created_at']];
    }

    private function textoEstado(string $estado): string
    {
        return match ($estado) {
            'procesando'      => 'Ya se está enviando la anulación de este comprobante al SRI. Espere un momento.',
            'enviada'         => 'El SRI ya aceptó la anulación de este comprobante; se está anulando en el sistema.',
            'error_verificar' => 'Ya se envió una solicitud de anulación de este comprobante y su respuesta se está verificando. No la envíe otra vez.',
            'pendiente_receptor' => 'La anulación está esperando que el receptor la acepte en el portal del SRI.',
            default           => 'Este comprobante ya tiene una solicitud de anulación: ' . $this->etiquetaEstado($estado) . '.',
        };
    }
}
