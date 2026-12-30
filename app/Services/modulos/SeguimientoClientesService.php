<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\Seguimiento;
use App\models\VideoAyuda;
use App\repositories\modulos\EmpresaRepository;
use App\repositories\modulos\CrmCatalogoRepository;
use App\repositories\modulos\SeguimientoClientesRepository;
use App\repositories\modulos\SuscripcionesRepository;
use App\Rules\modulos\SeguimientoClientesRules;
use App\Services\EnvioDocumentosSRIService;
use App\Services\ErrorLogService;
use App\Services\GuardadoUnicoService;
use App\Services\LogSistemaService;
use App\Services\VideoAyudaService;
use InvalidArgumentException;

/**
 * Seguimiento a clientes: a quién llamar, formulario (con el asesor o por enlace), videos de
 * ayuda, pendientes por resolver y referidos con comisión.
 *
 * Lo usa quien vende el sistema (sus clientes son las empresas de CaMaGaRe) y cualquier otra empresa
 * (sus clientes son los del módulo Clientes, según sus facturas). El modo lo decide usarEmpresa(),
 * que es obligatorio; en el formulario público lo hace porToken().
 *
 * El log de quien vende el sistema va sin empresa (id_empresa NULL): son datos del proveedor sobre sus clientes.
 * Diseño: docs/diseno/seguimiento-clientes.md
 */
class SeguimientoClientesService
{
    private const MODULO_GUARDADO = 'seguimiento_clientes';
    /** Cada cuánto se rearma sola la lista al abrir la pantalla. */
    private const HORAS_GENERACION = 6;
    /** Referidos que puede dejar un cliente desde el formulario por enlace. */
    private const MAX_REFERIDOS_ENLACE = 5;

    /** @var null|callable(array,string,string):bool reemplazo del envío (pruebas) */
    private $enviarCorreo;
    private ?array $config = null;

    public function __construct(
        private SeguimientoClientesRepository $repo,
        private SeguimientoClientesRules $rules,
        private LogSistemaService $log,
        ?callable $enviarCorreo = null
    ) {
        $this->enviarCorreo = $enviarCorreo;
    }

    public static function crear(?callable $enviarCorreo = null): self
    {
        return new self(new SeguimientoClientesRepository(), new SeguimientoClientesRules(), new LogSistemaService(), $enviarCorreo);
    }

    public function disponible(): bool
    {
        return $this->repo->disponible();
    }

    /** Fija la empresa que hace el seguimiento (la activa) y le crea su configuración la primera vez. */
    public function usarEmpresa(int $idEmpresa): void
    {
        $this->config = null;
        $this->repo->usarEmpresa($idEmpresa);
        if ($this->repo->buscarConfig() === null) {
            $this->tx(function (): void {
                $this->repo->lock('config');
                if ($this->repo->buscarConfig() !== null) {
                    return;
                }
                $base = $this->esSistema() ? $this->repo->getConfigPrincipal() : null;
                $preguntas = $base !== null ? $this->repo->getPreguntasDe((int) $base['id_empresa_gestora']) : Seguimiento::PREGUNTAS_EMPRESA;
                // Otra empresa que vende el sistema empieza con los textos de la primera, no con su CRM.
                $this->repo->insertar('seguimiento_config', $base !== null
                    ? ['id_empresa_crm' => null, 'ultima_generacion' => null] + array_diff_key($base, array_flip(['id', 'created_at', 'updated_at', 'updated_by']))
                    : Seguimiento::CONFIG_EMPRESA);
                foreach ($preguntas as $p) {
                    $this->repo->insertar('seguimiento_preguntas', array_intersect_key($p, array_flip(['texto', 'tipo', 'opciones', 'texto_na', 'etapas', 'obligatoria', 'orden', 'estado'])));
                }
            });
        }
    }

    /** ¿La empresa vende el sistema? Si no, sigue a sus propios clientes. */
    public function esSistema(): bool
    {
        return $this->repo->esSistema();
    }

    public function getConfig(): array
    {
        return $this->config ??= $this->repo->getConfig();
    }

    /** Empresa del registro en log_sistema. */
    private function idLog(): ?int
    {
        return $this->esSistema() ? null : $this->repo->gestora();
    }

    /** Nombre con el que se presenta el asesor ante el cliente. */
    public function marca(): string
    {
        return $this->esSistema() ? 'CaMaGaRe' : $this->repo->nombreGestora();
    }

    /** Dirección pública del logo de la empresa, o '' (también para quien vende el sistema, que usa el de CaMaGaRe). */
    public function logo(): string
    {
        foreach ($this->esSistema() ? [] : (new EmpresaRepository())->getEstablecimientos($this->repo->gestora()) as $est) {
            $ruta = preg_replace('#^/?(sistema/)?(public/)?#', '', (string) ($est['logo_ruta'] ?? ''));
            if ($ruta !== '') {
                return is_file(MVC_ROOT . '/public/' . $ruta) ? url_absoluta($ruta) : '';
            }
        }
        return '';
    }

    /** Clave del cliente recibida del navegador, normalizada. */
    private function clave(string $clave): string
    {
        $n = preg_replace('/\D/', '', $clave) ?? '';
        return $this->esSistema() || $n === '' ? $n : 'C' . (int) $n;
    }

    /** Ejecuta en una transacción (o dentro de la ya abierta). */
    private function tx(callable $fn): mixed
    {
        $propia = !$this->repo->enTransaccion();
        if ($propia) {
            $this->repo->beginTransaction();
        }
        try {
            $r = $fn();
            if ($propia) {
                $this->repo->commit();
            }
            return $r;
        } catch (\Throwable $e) {
            if ($propia) {
                $this->repo->rollBack();
            }
            throw $e;
        }
    }

    private function exigir(int $id, bool $bloquear = false): array
    {
        return $this->repo->getPorId($id, $bloquear) ?? throw new InvalidArgumentException('El seguimiento no existe.');
    }

    private function hijo(string $tabla, int $id, bool $bloquear = false): array
    {
        return $this->repo->getHijo($tabla, $id, $bloquear) ?? throw new InvalidArgumentException('El registro no existe.');
    }

    // ─── Lista por llamar ───────────────────────────────────────────────────────

    /**
     * Agrega los clientes a los que ya les toca una llamada y cierra lo vencido.
     * Sin $forzar solo corre si pasaron HORAS_GENERACION. Devuelve cuántos agregó.
     */
    public function generar(int $idUsuario, bool $forzar = false): int
    {
        $ultima = $this->repo->getConfig()['ultima_generacion'];
        if (!$forzar && $ultima !== null && strtotime((string) $ultima) > time() - self::HORAS_GENERACION * 3600) {
            return 0;
        }
        return $this->tx(function () use ($idUsuario): int {
            $this->repo->lock('generar');
            $cfg = $this->getConfig();
            $this->repo->cerrarVencidos();
            $cupo = max(0, (int) $cfg['cupo_diario'] - $this->repo->contarGeneradosHoy());

            $sistema = $this->esSistema();
            $conPermiso = $sistema ? [] : array_map('intval', array_column($this->getAsesores(), 'id'));
            $porEtapa = ['bienvenida' => [], 'mes' => [], 'inactivo' => [], 'semestral' => []];
            foreach ($this->repo->getClientesParaGenerar() as $c) {
                foreach (['dias_sin_uso', 'dias_ultimo'] as $k) {
                    $c[$k] = $c[$k] === null ? null : (int) $c[$k];
                }
                $etapa = $sistema ? $this->rules->etapaQueToca($c, $cfg) : $this->rules->etapaCliente($c, $cfg);
                if ($etapa !== null) {
                    $porEtapa[$etapa][] = (string) $c['ruc'];
                }
            }

            $n = 0;
            foreach ($porEtapa as $etapa => $rucs) {
                $conCupo = !$sistema || in_array($etapa, ['inactivo', 'semestral'], true);
                foreach ($rucs as $ruc) {
                    if ($conCupo && $cupo <= 0) {
                        break;
                    }
                    $contacto = $this->personas($ruc)[0] ?? null;
                    if ($contacto === null) {
                        continue;   // nadie a quien llamar sin molestar
                    }
                    // El cliente con vendedor asignado va primero a ese vendedor, si atiende el módulo.
                    $vendedor = empty($contacto['id_cliente']) ? null : $this->repo->usuarioDelVendedor((int) $contacto['id_cliente']);
                    $this->insertar($contacto, $ruc, $etapa, 'sistema', in_array($vendedor, $conPermiso, true) ? $vendedor : null, null);
                    $n++;
                    $cupo -= $conCupo ? 1 : 0;
                }
            }
            $this->repo->marcarGeneracion();
            if ($n > 0) {
                $this->log->registrar($idUsuario, $this->idLog(), 'SEGUIMIENTO_GENERAR', 'seguimientos', null, null, ['agregados' => $n]);
            }
            return $n;
        });
    }

    private function insertar(array $contacto, string $ruc, string $etapa, string $origen, ?int $idAsesor, ?int $idUsuario): int
    {
        return $this->repo->insertar('seguimientos', [
            'id_empresa' => (int) $contacto['id_empresa'], 'ruc' => $ruc, 'id_usuario_contacto' => (int) $contacto['id'] ?: null,
            'id_cliente' => isset($contacto['id_cliente']) ? (int) $contacto['id_cliente'] : null,
            'contacto_nombre' => (string) $contacto['nombre'], 'contacto_telefono' => $contacto['telefono'],
            'contacto_correo' => $contacto['correo'], 'etapa' => $etapa, 'origen' => $origen,
            'fecha_programada' => date('Y-m-d'), 'id_asesor' => $idAsesor, 'created_by' => $idUsuario,
        ]);
    }

    /** @param array $alcance AlcanceRegistros::resolver(): qué clientes ve quien no tiene acceso total */
    public function buscarEmpresas(string $q, array $alcance = []): array
    {
        return $this->repo->buscarEmpresas($q, $alcance);
    }

    /** A quién se puede llamar: usuarios del cliente o el propio cliente (id 0), según la configuración. */
    public function contactos(string $clave, array $alcance = []): array
    {
        return $this->personas($this->clave($clave), true, $alcance);
    }

    /** Los usuarios del cliente solo los ve quien vende el sistema: las demás empresas llaman siempre al dato de su ficha. */
    private function personas(string $clave, bool $incluirRecientes = false, array $alcance = []): array
    {
        $cfg = $this->getConfig();
        return $this->esSistema() && $cfg['contacto_tipo'] === 'usuarios'
            ? $this->repo->getContactos($clave, (int) $cfg['dias_minimo'], $incluirRecientes)
            : $this->repo->getContactoCliente($clave, $alcance);
    }

    /** Seguimiento creado a mano. Con $confirmado se salta el mínimo de días, nunca el «no me llamen». */
    public function crearManual(array $d, int $idUsuario, bool $confirmado, array $alcance = []): array
    {
        $ruc = $this->clave((string) ($d['ruc'] ?? ''));
        $idContacto = (int) ($d['id_usuario_contacto'] ?? 0);
        return $this->tx(function () use ($ruc, $idContacto, $idUsuario, $confirmado, $d, $alcance): array {
            $guardado = new GuardadoUnicoService();
            if ($previo = $guardado->previo($d['token_guardado'] ?? '', (int) $this->idLog(), self::MODULO_GUARDADO)) {
                return ['id' => $previo['id_registro'], 'previo' => true];
            }
            $this->repo->lock('ruc:' . $ruc);
            if ($ruc !== '' && $this->repo->clienteExcluido($ruc) !== null) {
                throw new InvalidArgumentException('Este cliente está excluido de los seguimientos. Un administrador puede volver a incluirlo en Configuración → Clientes excluidos.');
            }
            $contacto = null;
            foreach ($ruc !== '' ? $this->contactos($ruc, $alcance) : [] as $c) {
                if ((int) $c['id'] === $idContacto) {
                    $contacto = $c;
                }
            }
            if ($contacto === null) {
                throw new InvalidArgumentException('Elija el cliente y la persona a la que se va a llamar.');
            }
            if ($abierto = $this->repo->hayAbierto($ruc)) {
                throw new InvalidArgumentException('Ese cliente ya tiene el seguimiento #' . $abierto['id'] . ' abierto.');
            }
            $dias = $this->repo->diasUltimo($ruc);
            $min = (int) $this->getConfig()['dias_minimo'];
            if (!$confirmado && $dias !== null && $dias < $min) {
                return ['confirmar' => "A este cliente se le hizo un seguimiento hace {$dias} día(s) y el mínimo es {$min}. ¿Desea crearlo de todos modos?"];
            }
            $id = $this->insertar($contacto, $ruc, 'manual', 'manual', $idUsuario, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'CREAR', 'seguimientos', $id, null, ['ruc' => $ruc, 'contacto' => $contacto['nombre']]);
            $guardado->registrar($d['token_guardado'] ?? '', (int) $this->idLog(), self::MODULO_GUARDADO, $id, null, $idUsuario);
            return ['id' => $id, 'previo' => false];
        });
    }

    public function getAsesores(): array
    {
        return $this->repo->getAsesores();
    }

    /** @param int[] $ids */
    public function asignar(array $ids, int $idAsesor, int $idUsuario): int
    {
        if ($ids === []) {
            throw new InvalidArgumentException('Marque al menos un seguimiento.');
        }
        if (!in_array($idAsesor, array_map('intval', array_column($this->getAsesores(), 'id')), true)) {
            throw new InvalidArgumentException('Elija un asesor con permiso en este módulo.');
        }
        return $this->tx(function () use ($ids, $idAsesor, $idUsuario): int {
            $n = 0;
            foreach (array_slice(array_unique($ids), 0, 200) as $id) {
                $s = $this->repo->getPorId($id, true);
                if ($s === null || (int) $s['id_asesor'] === $idAsesor) {
                    continue;
                }
                $this->repo->actualizar('seguimientos', $id, ['id_asesor' => $idAsesor], $idUsuario);
                $this->log->registrar($idUsuario, $this->idLog(), 'SEGUIMIENTO_ASIGNAR', 'seguimientos', $id, ['id_asesor' => $s['id_asesor']], ['id_asesor' => $idAsesor]);
                $n++;
            }
            return $n;
        });
    }

    // ─── Ficha ──────────────────────────────────────────────────────────────────

    public function getSeguimiento(int $id): ?array
    {
        return $this->repo->getPorId($id);
    }

    public function getFicha(int $id, string $nombreAsesor): array
    {
        $s = $this->exigir($id);
        $cfg = $this->getConfig();
        $idCliente = (int) $s['id_cliente'];
        $datos = [
            'negocio' => $this->marca(),
            'contacto' => $s['contacto_nombre'], 'empresa' => $s['empresa'], 'asesor' => $nombreAsesor,
            'porcentaje' => Seguimiento::numero($cfg['porcentaje_comision']), 'dias' => (string) $cfg['dias_referido'],
        ];
        $guion = [];
        foreach (['presentacion', 'modalidad', 'video', 'referido', 'cierre'] as $k) {
            $guion[$k] = Seguimiento::texto((string) $cfg['guion_' . $k], $datos);
        }
        return [
            'seguimiento' => $s,
            'guion'       => $guion,
            'preguntas'   => $this->repo->getPreguntas($s['etapa']),
            'modulos'     => $this->modulos($s),
            'uso'         => $idCliente > 0 ? null : $this->repo->getUso($s['ruc']),
            'soporte'     => $idCliente > 0 ? null : $this->repo->getSoporte($s['ruc']),
            'compras'     => $idCliente > 0 ? $this->repo->getCompras($idCliente) : null,
            'intentos'    => $this->repo->detalle('seguimiento_intentos', $id),
            'respuestas'  => $this->repo->detalle('seguimiento_respuestas', $id),
            'pendientes'  => $this->repo->detalle('seguimiento_pendientes', $id),
            'videos'      => $this->repo->detalle('seguimiento_videos', $id),
            'referidos'   => $this->repo->detalle('seguimiento_referidos', $id),
            'anteriores'  => $this->repo->getAnteriores($s['ruc'], $id),
            'personas'    => $this->personasDeFicha($s),
            'no_contactar' => $this->repo->noContactar((int) $s['id_usuario_contacto']) !== null,
            'sin_autorizacion' => $this->esSistema() && $this->repo->sinAutorizacion((int) $s['id_usuario_contacto']),
            'excluido'    => $this->repo->clienteExcluido($s['ruc']),
            'puede_ofrecer' => $this->puedeOfrecer($s),
            'umbral'      => Seguimiento::numero($cfg['umbral_referido']),
        ];
    }

    /**
     * Usuarios del cliente que se ven en la ficha; `elegible` = se la puede llamar. Vacío cuando se
     * sigue a los clientes propios. Si se llama a los datos de la empresa, solo se ofrecen esos datos.
     */
    private function personasDeFicha(array $s): array
    {
        if (!$this->esSistema()) {
            return [];
        }
        $elegibles = array_column($this->contactos($s['ruc']), null, 'id');
        $filas = $this->getConfig()['contacto_tipo'] === 'usuarios' ? $this->repo->getUsuariosCliente($s['ruc']) : array_values($elegibles);
        return array_map(static fn (array $p): array => $p + ['elegible' => isset($elegibles[$p['id']])], $filas);
    }

    /** Lo que se puede marcar con problemas: módulos del contacto (o del menú, si no hay) o lo que compró el cliente. */
    private function modulos(array $s): array
    {
        if (!empty($s['id_cliente'])) {
            return $this->repo->getProductosDeCliente((int) $s['id_cliente']);
        }
        $m = $this->repo->getModulosDeUsuario((int) $s['id_usuario_contacto'], $s['ruc']);
        if ($m === []) {
            foreach ((new VideoAyuda())->getModulosMenu() as $r) {
                $ruta = VideoAyudaService::normalizarRuta((string) $r['ruta']);
                if (str_starts_with($ruta, 'modulos/')) {
                    $m[$ruta] = (string) $r['nombre_submodulo'];
                }
            }
        }
        return $m;
    }

    private function puedeOfrecer(array $s): bool
    {
        return $this->esSistema() && $s['estado'] === 'completado' && $this->repo->clienteExcluido($s['ruc']) === null && $this->rules->puedeOfrecer(
            $s['calificacion'] === null ? null : (float) $s['calificacion'],
            $this->repo->hayProblemasGraves($s['ruc']),
            $this->repo->diasUltimaOferta($s),
            $this->getConfig()
        );
    }

    public function guardarContacto(int $id, string $telefono, string $correo, int $idUsuario): void
    {
        $telefono = trim($telefono);
        $correo = mb_strtolower(trim($correo));
        $this->rules->validarContacto($telefono, $correo);
        $this->tx(function () use ($id, $telefono, $correo, $idUsuario): void {
            $s = $this->exigir($id, true);
            $d = ['contacto_telefono' => $telefono ?: null, 'contacto_correo' => $correo ?: null];
            $this->repo->actualizar('seguimientos', $id, $d, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'ACTUALIZAR', 'seguimientos', $id,
                ['contacto_telefono' => $s['contacto_telefono'], 'contacto_correo' => $s['contacto_correo']], $d);
        });
    }

    /** Llamar a otra persona del mismo cliente. */
    public function cambiarContacto(int $id, int $idContacto, int $idUsuario): void
    {
        $this->tx(function () use ($id, $idContacto, $idUsuario): void {
            $s = $this->exigir($id, true);
            $this->rules->exigirEstado($s, ['pendiente', 'enviado'], 'cambiar la persona');
            foreach ($this->contactos($s['ruc']) as $c) {
                if ((int) $c['id'] === $idContacto) {
                    $this->repo->actualizar('seguimientos', $id, [
                        'id_usuario_contacto' => $idContacto ?: null, 'id_empresa' => (int) $c['id_empresa'], 'contacto_nombre' => $c['nombre'],
                        'contacto_telefono' => $c['telefono'], 'contacto_correo' => $c['correo'], 'intentos' => 0,
                        // El enlace anterior era personal: deja de servir.
                        'estado' => 'pendiente', 'token' => null, 'token_expira' => null, 'enviado_at' => null, 'recordatorio_at' => null,
                    ], $idUsuario);
                    $this->log->registrar($idUsuario, $this->idLog(), 'ACTUALIZAR', 'seguimientos', $id,
                        ['contacto' => $s['contacto_nombre']], ['contacto' => $c['nombre']]);
                    return;
                }
            }
            throw new InvalidArgumentException('Esa persona no se puede elegir.');
        });
    }

    // ─── Llamadas ───────────────────────────────────────────────────────────────

    /** Resultado de una llamada que no terminó en el formulario. */
    public function registrarLlamada(int $id, array $d, int $idUsuario): string
    {
        $resultado = (string) ($d['resultado'] ?? '');
        $nota = mb_substr(trim((string) ($d['nota'] ?? '')), 0, 500);
        return $this->tx(function () use ($id, $resultado, $nota, $d, $idUsuario): string {
            $s = $this->exigir($id, true);
            $cfg = $this->getConfig();

            // El cliente respondió por enlace y reportó un problema: solo se anota que ya se lo llamó.
            if ($s['estado'] === 'completado' && SeguimientoClientesRules::bool($s['volver_llamar']) && in_array($resultado, ['contesto', 'no_contesto'], true)) {
                if ($resultado === 'contesto') {
                    $this->repo->actualizar('seguimientos', $id, ['volver_llamar' => false], $idUsuario);
                }
                $this->intento($s, $resultado, 'llamada', $nota, null, $idUsuario);
                return $resultado === 'contesto' ? 'Llamada registrada.' : 'Se anotó que no contestó. Sigue en la lista.';
            }

            $this->rules->exigirEstado($s, ['pendiente', 'enviado'], 'registrar la llamada');
            $cambio = [];
            $rellamar = null;
            switch ($resultado) {
                case 'llamar_despues':
                    $rellamar = $this->rules->rellamada((string) ($d['fecha'] ?? ''), (string) ($d['hora'] ?? ''));
                    $cambio = ['estado' => 'pendiente', 'fecha_programada' => substr($rellamar, 0, 10),
                               'hora_programada' => ($d['hora'] ?? '') !== '' ? substr($rellamar, 11) : null];
                    $msg = 'Rellamada programada para el ' . Seguimiento::fecha($rellamar, false) . '.';
                    break;
                case 'no_contesto':
                case 'equivocado':
                    $n = (int) $s['intentos'] + 1;
                    $cambio['intentos'] = $n;
                    if ($resultado === 'equivocado') {
                        $cambio['contacto_telefono'] = null;
                    }
                    if ($n >= (int) $cfg['max_intentos']) {
                        // Con el formulario enviado todavía puede responder por el enlace.
                        if ($s['estado'] === 'pendiente') {
                            $cambio['estado'] = 'sin_respuesta';
                        }
                        $msg = "Se llegó al máximo de {$cfg['max_intentos']} intentos. No se le llamará más en esta ronda.";
                    } else {
                        if ($s['estado'] === 'pendiente') {
                            $cambio['fecha_programada'] = date('Y-m-d', strtotime('+1 day'));
                            $cambio['hora_programada'] = null;
                        }
                        $msg = $resultado === 'equivocado'
                            ? 'Se quitó el número. Escriba el correcto o elija otra persona del cliente.'
                            : "Intento {$n} de {$cfg['max_intentos']}. Vuelve a la lista mañana.";
                    }
                    break;
                case 'no_desea':
                    $cambio = ['estado' => 'no_desea', 'token' => null, 'token_expira' => null];
                    if ($s['id_usuario_contacto'] === null) {   // se llamó al cliente, no a un usuario: vale para el cliente completo
                        if ($this->repo->clienteExcluido($s['ruc']) === null) {
                            $this->repo->insertar('seguimiento_clientes_excluidos', ['id_empresa' => (int) $s['id_empresa'], 'ruc' => $s['ruc'],
                                'motivo' => mb_substr('No desea llamadas. ' . $nota, 0, 300), 'created_by' => $idUsuario]);
                        }
                    } elseif ($this->repo->noContactar((int) $s['id_usuario_contacto']) === null) {
                        $this->repo->insertar('seguimiento_no_contactar', [
                            'id_usuario' => (int) $s['id_usuario_contacto'], 'motivo' => mb_substr($nota, 0, 300) ?: null, 'created_by' => $idUsuario]);
                    }
                    $msg = $s['id_usuario_contacto'] === null ? 'Registrado. A este cliente no se lo volverá a llamar.' : 'Registrado. A esta persona no se la volverá a llamar.';
                    break;
                default:
                    throw new InvalidArgumentException('Elija el resultado de la llamada.');
            }
            $this->repo->actualizar('seguimientos', $id, $cambio + $this->tomar($s, $idUsuario), $idUsuario);
            $this->intento($s, $resultado, 'llamada', $nota, $rellamar, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'SEGUIMIENTO_LLAMADA', 'seguimientos', $id, ['estado' => $s['estado']], ['resultado' => $resultado] + $cambio);
            return $msg;
        });
    }

    /** Quien atiende un seguimiento sin asesor queda a cargo. */
    private function tomar(array $s, int $idUsuario): array
    {
        return empty($s['id_asesor']) ? ['id_asesor' => $idUsuario] : [];
    }

    private function intento(array $s, string $resultado, string $medio, string $nota, ?string $rellamar, int $idUsuario): void
    {
        $this->repo->insertar('seguimiento_intentos', [
            'id_seguimiento' => (int) $s['id'], 'id_empresa' => (int) $s['id_empresa'], 'resultado' => $resultado, 'medio' => $medio,
            'rellamar_at' => $rellamar, 'nota' => $nota !== '' ? $nota : null, 'created_by' => $idUsuario,
        ] + ($this->repo->intentosConPersona() ? ['id_usuario_contacto' => $s['id_usuario_contacto']] : []));
    }

    /** Vuelve a permitir llamadas a la persona. */
    public function permitirLlamadas(int $id, int $idUsuario): void
    {
        $this->tx(function () use ($id, $idUsuario): void {
            $s = $this->exigir($id);
            $n = $this->repo->noContactar((int) $s['id_usuario_contacto']);
            if ($n !== null) {
                $this->repo->eliminar('seguimiento_no_contactar', (int) $n['id'], $idUsuario);
                $this->log->registrar($idUsuario, $this->idLog(), 'ELIMINAR', 'seguimiento_no_contactar', (int) $n['id'], $n, null);
            }
        });
    }

    /** Excluye al cliente completo (todos los establecimientos y personas de su RUC). */
    public function excluirCliente(int $id, string $motivo, int $idUsuario): void
    {
        $this->tx(function () use ($id, $motivo, $idUsuario): void {
            $this->repo->lock('generar');   // que la lista automática no lo agregue a la vez
            $s = $this->exigir($id);
            $this->repo->lock('ruc:' . $s['ruc']);
            if ($this->repo->clienteExcluido($s['ruc']) !== null) {
                return;
            }
            $d = ['id_empresa' => (int) $s['id_empresa'], 'ruc' => $s['ruc'], 'motivo' => mb_substr(trim($motivo), 0, 300) ?: null];
            $idExc = $this->repo->insertar('seguimiento_clientes_excluidos', $d + ['created_by' => $idUsuario]);
            $this->repo->cerrarPorExclusion($s['ruc'], $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'CREAR', 'seguimiento_clientes_excluidos', $idExc, null, $d);
        });
    }

    public function incluirCliente(string $ruc, int $idUsuario): void
    {
        $ruc = $this->clave($ruc);
        $this->tx(function () use ($ruc, $idUsuario): void {
            $this->repo->lock('ruc:' . $ruc);
            $x = $this->repo->clienteExcluido($ruc);
            if ($x !== null) {
                $this->repo->eliminar('seguimiento_clientes_excluidos', (int) $x['id'], $idUsuario);
                $this->log->registrar($idUsuario, $this->idLog(), 'ELIMINAR', 'seguimiento_clientes_excluidos', (int) $x['id'], $x, null);
            }
        });
    }

    public function getClientesExcluidos(): array
    {
        return $this->repo->getClientesExcluidos();
    }

    // ─── Envíos por WhatsApp o correo ───────────────────────────────────────────

    /**
     * Entrega un mensaje. Por correo lo envía (y lanza si falla); por WhatsApp devuelve la
     * dirección wa.me que abre el navegador del asesor. Nunca dentro de una transacción.
     */
    private function entregar(array $s, string $medio, string $asunto, array $parrafos, array $enlaces, string $asesor): ?string
    {
        $firma = $asesor . "\n" . $this->marca();
        $saludo = 'Hola, ' . $s['contacto_nombre'] . '.';
        if ($medio === 'whatsapp') {
            $tel = Seguimiento::telefonoWa($s['contacto_telefono']);
            if ($tel === '') {
                throw new InvalidArgumentException('El contacto no tiene un celular válido para WhatsApp. Corríjalo y guárdelo primero.');
            }
            $txt = $saludo . ' ' . implode("\n\n", $parrafos);
            foreach ($enlaces as [$t, $url]) {
                $txt .= "\n\n" . $t . ":\n" . $url;
            }
            return Seguimiento::urlWa($tel, $txt . "\n\n" . $firma);
        }
        if ($medio !== 'correo') {
            throw new InvalidArgumentException('Elija WhatsApp o correo.');
        }
        $correo = trim((string) $s['contacto_correo']);
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('El contacto no tiene un correo válido. Corríjalo y guárdelo primero.');
        }
        $ok = false;
        try {
            $ok = $this->correo($correo, (string) $s['contacto_nombre'], $asunto, Seguimiento::correoHtml($saludo, $parrafos, $enlaces, $firma, $this->marca(), $this->logo()));
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'entregar']);
        }
        if (!$ok) {
            throw new InvalidArgumentException('No se pudo enviar el correo. Revise la dirección o envíelo por WhatsApp.');
        }
        return null;
    }

    /** Quien vende el sistema escribe desde el correo de notificaciones; las demás, desde el correo que tengan configurado. */
    private function correo(string $para, string $nombre, string $asunto, string $html): bool
    {
        if ($this->enviarCorreo !== null) {
            return (bool) ($this->enviarCorreo)([$para], $asunto, $html);
        }
        if ($this->esSistema()) {
            require_once MVC_APP . '/helpers/mail.php';
            return (bool) enviar_correo_reporte([$para], $asunto, $html);
        }
        return (new EnvioDocumentosSRIService())->enviarPdfSimple($this->repo->gestora(), $para, $nombre, $asunto, $html, '', '', $this->marca());
    }

    /** Envía el formulario (o el único recordatorio, si ya se había enviado). Devuelve [mensaje, url de WhatsApp]. */
    public function enviarFormulario(int $id, string $medio, int $idUsuario, string $asesor): array
    {
        $cfg = $this->getConfig();
        [$s, $recordatorio] = $this->tx(function () use ($id, $cfg, $idUsuario): array {
            $s = $this->exigir($id, true);
            $this->rules->exigirEstado($s, ['pendiente', 'enviado'], 'enviar el formulario');
            $recordatorio = $s['estado'] === 'enviado';
            if ($recordatorio && $s['recordatorio_at'] !== null) {
                throw new InvalidArgumentException('Ya se envió el formulario y un recordatorio. Para no molestar al cliente, no se envía otra vez.');
            }
            if (empty($s['token']) || strtotime((string) $s['token_expira']) < time()) {
                $s['token'] = bin2hex(random_bytes(16));
                $this->repo->actualizar('seguimientos', $id, [
                    'token' => $s['token'], 'token_expira' => date('Y-m-d H:i:s', strtotime("+{$cfg['dias_enlace']} days"))], $idUsuario);
            }
            return [$s, $recordatorio];
        });

        $url = url_absoluta('encuesta/' . $s['token']);
        $que = $this->esSistema() ? "saber cómo le va con el sistema en {$s['empresa']}" : 'saber cómo le fue con nosotros';
        $wa = $this->entregar($s, $medio, ($recordatorio ? 'Recordatorio: ¿cómo' : '¿Cómo') . ($this->esSistema() ? ' le va con ' : ' le fue con ') . $this->marca() . '?', [
            $recordatorio
                ? "Le recuerdo el formulario para {$que}. Toma unos 3 minutos y nos ayuda a mejorar."
                : "Como conversamos, aquí tiene el formulario para {$que}. Son pocas preguntas y toma unos 3 minutos.",
        ], [['Responder el formulario', $url]], "Gracias,\n{$asesor}");

        $this->tx(function () use ($id, $medio, $recordatorio, $idUsuario): void {
            $s = $this->exigir($id, true);
            if (!in_array($s['estado'], ['pendiente', 'enviado'], true)) {
                return;   // el cliente respondió mientras se enviaba
            }
            $this->repo->actualizar('seguimientos', $id, ($recordatorio
                ? ['recordatorio_at' => date('Y-m-d H:i:s')]
                : ['estado' => 'enviado', 'enviado_at' => date('Y-m-d H:i:s'), 'enviado_medio' => $medio]) + $this->tomar($s, $idUsuario), $idUsuario);
            $this->intento($s, $recordatorio ? 'recordatorio' : 'enlace', $medio, '', null, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'SEGUIMIENTO_ENVIAR', 'seguimientos', $id, null, ['medio' => $medio, 'recordatorio' => $recordatorio]);
        });
        return [$medio === 'correo' ? 'Formulario enviado por correo.' : 'Se abrió WhatsApp con el mensaje. Pulse enviar allí.', $wa];
    }

    // ─── Formulario ─────────────────────────────────────────────────────────────

    /** Guarda las respuestas. $token !== null = las envió el propio cliente desde el enlace. */
    public function completar(?int $id, ?string $token, array $respuestas, string $notas, ?int $idUsuario): array
    {
        return $this->tx(function () use ($id, $token, $respuestas, $notas, $idUsuario): array {
            $porCliente = $token !== null;
            $s = $porCliente
                ? ($this->porToken($token, true) ?? throw new InvalidArgumentException('Este enlace ya no está disponible.'))
                : $this->exigir((int) $id, true);
            if ($s['estado'] === 'completado') {
                throw new InvalidArgumentException($porCliente ? 'Este formulario ya fue respondido. ¡Gracias!' : 'Este formulario ya estaba registrado; no se guardó otra vez.');
            }
            $this->rules->exigirEstado($s, ['pendiente', 'enviado'], 'guardar el formulario');
            $idUsuario ??= (int) $s['id_usuario_contacto'];

            $r = $this->rules->procesarRespuestas($this->repo->getPreguntas($s['etapa']), $respuestas, $this->modulos($s), $porCliente, Seguimiento::motivos(empty($s['id_cliente'])));
            $base = ['id_seguimiento' => (int) $s['id'], 'id_empresa' => (int) $s['id_empresa'], 'created_by' => $idUsuario];
            foreach ($r['filas'] as $f) {
                $this->repo->insertar('seguimiento_respuestas', $f + $base);
            }
            $hayProblema = false;
            foreach ($r['pendientes'] as $p) {
                $problema = $p['tipo'] === 'problema';
                $hayProblema = $hayProblema || $problema;
                $this->repo->insertar('seguimiento_pendientes', $p + $base + [
                    'fecha_limite' => $problema ? date('Y-m-d', strtotime($p['grave'] ? '+1 day' : '+7 days')) : null]);
            }
            $cambio = [
                'estado' => 'completado', 'completado_at' => date('Y-m-d H:i:s'), 'respondido_por' => $porCliente ? 'cliente' : 'asesor',
                'calificacion' => $r['calificacion'], 'nps' => $r['nps'],
                'volver_llamar' => $porCliente && $hayProblema,
            ];
            if (!$porCliente) {
                $cambio += ['notas' => mb_substr(trim($notas), 0, 3000) ?: null, 'token' => null, 'token_expira' => null] + $this->tomar($s, $idUsuario);
                $this->intento($s, 'contesto', 'llamada', '', null, $idUsuario);
            }
            $s = array_merge($s, $cambio);
            $ofrecer = $this->puedeOfrecer($s);
            if ($porCliente && $ofrecer) {
                $cambio += ['oferta_at' => date('Y-m-d H:i:s'), 'oferta_medio' => 'enlace'];
            }
            $this->repo->actualizar('seguimientos', (int) $s['id'], $cambio, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'SEGUIMIENTO_COMPLETAR', 'seguimientos', (int) $s['id'], null, [
                'respondido_por' => $cambio['respondido_por'], 'calificacion' => $r['calificacion'], 'nps' => $r['nps'], 'pendientes' => count($r['pendientes'])]);
            return ['calificacion' => $r['calificacion'], 'puede_ofrecer' => $ofrecer, 'pendientes' => count($r['pendientes'])];
        });
    }

    public function porToken(string $token, bool $bloquear = false): ?array
    {
        $s = preg_match('/^[a-f0-9]{32}$/', $token) && $this->repo->disponible() ? $this->repo->getPorToken($token, $bloquear) : null;
        if ($s !== null) {
            $this->usarEmpresa((int) $s['id_empresa_gestora']);   // el enlace trabaja con la empresa que lo envió
        }
        return $s;
    }

    /** Todo lo que pinta la página pública. */
    public function getPublico(array $s): array
    {
        $completado = $s['estado'] === 'completado';
        $videos = [];
        if ($completado && $this->esSistema()) {
            foreach ($this->repo->detalle('seguimiento_pendientes', (int) $s['id']) as $p) {
                foreach ($p['ruta_modulo'] !== null ? $this->videosDeModulo((string) $p['ruta_modulo']) : [] as $v) {
                    if ($v['compartible']) {
                        $videos[$v['id']] = $v;
                    }
                }
            }
        }
        $cfg = $this->getConfig();
        $datos = ['porcentaje' => Seguimiento::numero($cfg['porcentaje_comision']), 'dias' => (string) $cfg['dias_referido']];
        return [
            'completado'  => $completado,
            'sistema'     => $this->esSistema(),
            'marca'       => $this->marca(),
            'logo'        => $this->logo(),
            'preguntas'   => $completado ? [] : $this->repo->getPreguntas($s['etapa']),
            'modulos'     => $completado ? [] : $this->modulos($s),
            'videos'      => array_values($videos),
            'oferta'      => $completado && $s['oferta_medio'] === 'enlace',
            'porcentaje'  => $datos['porcentaje'],
            'condiciones' => Seguimiento::texto((string) $cfg['condiciones_referido'], $datos),
            'referidos'   => $completado ? count($this->repo->detalle('seguimiento_referidos', (int) $s['id'])) : 0,
        ];
    }

    // ─── Videos de ayuda ────────────────────────────────────────────────────────

    /** @return array<int,array{id:int,titulo:string,compartible:bool,url:string}> */
    private function videosDeModulo(string $ruta): array
    {
        return array_map([self::class, 'videoJs'], (new VideoAyuda())->getPorModulo($ruta));
    }

    private static function videoJs(array $v): array
    {
        $url = VideoAyudaService::urlPublica($v);
        return ['id' => (int) $v['id'], 'titulo' => (string) $v['titulo'], 'compartible' => $url !== '', 'url' => $url];
    }

    /** Videos de los módulos marcados o, con texto, los que coinciden con la búsqueda. */
    public function buscarVideos(array $rutas, string $q): array
    {
        if (!$this->esSistema()) {
            return [];
        }
        if (trim($q) !== '') {
            return array_slice(array_map([self::class, 'videoJs'], (new VideoAyuda())->getVisibles(trim($q))), 0, 20);
        }
        $out = [];
        foreach (array_slice($rutas, 0, 10) as $ruta) {
            foreach ($this->videosDeModulo(VideoAyudaService::normalizarRuta((string) $ruta)) as $v) {
                $out[$v['id']] = $v;
            }
        }
        return array_values($out);
    }

    /** Videos de ayuda y referidos: solo quien vende el sistema. */
    private function soloSistema(): void
    {
        if (!$this->esSistema()) {
            throw new InvalidArgumentException('Esta opción solo está disponible en la empresa que vende el sistema.');
        }
    }

    /** @param int[] $idsVideo */
    public function enviarVideos(int $id, array $idsVideo, string $medio, int $idUsuario, string $asesor): array
    {
        $this->soloSistema();
        $s = $this->exigir($id);
        if ($s['estado'] === 'no_desea' || $this->repo->noContactar((int) $s['id_usuario_contacto']) !== null) {
            throw new InvalidArgumentException('Esta persona pidió que no se la contacte.');
        }
        if ($this->repo->clienteExcluido($s['ruc']) !== null) {
            throw new InvalidArgumentException('Este cliente está excluido de los seguimientos.');
        }
        $modelo = new VideoAyuda();
        $videos = [];
        foreach (array_slice(array_unique($idsVideo), 0, 5) as $idV) {
            $v = $modelo->find($idV);
            $js = $v ? self::videoJs($v) : null;
            if ($js === null || !$js['compartible']) {
                throw new InvalidArgumentException('Uno de los videos no está disponible para enviar: falta activar «Se puede compartir».');
            }
            $videos[] = $js;
        }
        if ($videos === []) {
            throw new InvalidArgumentException('Elija al menos un video.');
        }
        $varios = count($videos) > 1;
        $wa = $this->entregar($s, $medio, $varios ? 'Videos de ayuda de CaMaGaRe' : 'Video de ayuda: ' . $videos[0]['titulo'], [
            $varios ? 'Como conversamos, aquí tiene los videos de ayuda.' : 'Como conversamos, aquí tiene el video de ayuda.',
            'Si después de verlo le queda alguna duda, respóndame por aquí y lo revisamos.',
        ], array_map(static fn (array $v): array => [$v['titulo'], $v['url']], $videos), $asesor);

        $this->tx(function () use ($s, $videos, $medio, $idUsuario): void {
            $revisar = date('Y-m-d', strtotime('+' . (int) $this->getConfig()['dias_revisar_video'] . ' days'));
            foreach ($videos as $v) {
                $this->repo->insertar('seguimiento_videos', [
                    'id_seguimiento' => (int) $s['id'], 'id_empresa' => (int) $s['id_empresa'], 'id_video' => $v['id'],
                    'titulo' => $v['titulo'], 'medio' => $medio, 'revisar_desde' => $revisar, 'created_by' => $idUsuario]);
            }
            $this->log->registrar($idUsuario, $this->idLog(), 'SEGUIMIENTO_VIDEO', 'seguimientos', (int) $s['id'], null, ['videos' => array_column($videos, 'titulo'), 'medio' => $medio]);
        });
        return [$medio === 'correo' ? 'Video enviado por correo.' : 'Se abrió WhatsApp con el mensaje. Pulse enviar allí.', $wa];
    }

    public function videoAyudo(int $idEnvio, bool $ayudo, int $idUsuario): int
    {
        return $this->tx(function () use ($idEnvio, $ayudo, $idUsuario): int {
            $v = $this->hijo('seguimiento_videos', $idEnvio, true);
            $this->repo->actualizar('seguimiento_videos', $idEnvio, ['ayudo' => $ayudo, 'ayudo_at' => date('Y-m-d H:i:s')], $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'ACTUALIZAR', 'seguimiento_videos', $idEnvio, ['ayudo' => $v['ayudo']], ['ayudo' => $ayudo]);
            return (int) $v['id_seguimiento'];
        });
    }

    // ─── Pendientes ─────────────────────────────────────────────────────────────

    public function getHijo(string $tabla, int $id): ?array
    {
        return $this->repo->getHijo($tabla, $id);
    }

    public function guardarPendiente(int $id, array $d, int $idUsuario): void
    {
        $estado = (string) ($d['estado'] ?? '');
        if (!isset(Seguimiento::ESTADOS_PENDIENTE[$estado])) {
            throw new InvalidArgumentException('Elija el estado del pendiente.');
        }
        $solucion = mb_substr(trim((string) ($d['solucion'] ?? '')), 0, 3000);
        $cerrado = in_array($estado, ['resuelto', 'descartado'], true);
        if ($cerrado && $solucion === '') {
            throw new InvalidArgumentException('Escriba qué se hizo: es lo que se le dirá al cliente.');
        }
        $limite = trim((string) ($d['fecha_limite'] ?? ''));
        if ($limite !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $limite)) {
            throw new InvalidArgumentException('La fecha límite no es válida.');
        }
        $resp = (int) ($d['id_responsable'] ?? 0);
        if ($resp > 0 && !in_array($resp, array_map('intval', array_column($this->getAsesores(), 'id')), true)) {
            throw new InvalidArgumentException('El responsable debe tener permiso en este módulo.');
        }
        $this->tx(function () use ($id, $estado, $solucion, $cerrado, $limite, $resp, $d, $idUsuario): void {
            $p = $this->hijo('seguimiento_pendientes', $id, true);
            $estabaCerrado = in_array($p['estado'], ['resuelto', 'descartado'], true);
            $c = ['estado' => $estado, 'solucion' => $solucion ?: null, 'id_responsable' => $resp ?: null, 'fecha_limite' => $limite ?: null,
                  'grave' => SeguimientoClientesRules::bool($d['grave'] ?? false)];
            if ($cerrado && !$estabaCerrado) {
                $c['resuelto_at'] = date('Y-m-d H:i:s');
            } elseif (!$cerrado && $estabaCerrado) {
                $c += ['resuelto_at' => null, 'avisado_at' => null, 'avisado_medio' => null];   // reabierto
            }
            $this->repo->actualizar('seguimiento_pendientes', $id, $c, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'ACTUALIZAR', 'seguimiento_pendientes', $id, array_intersect_key($p, $c), $c);
        });
    }

    /** Cerrar el círculo: contarle al cliente en qué quedó lo que pidió. $medio llamada = ya se le avisó por teléfono. */
    public function avisarPendiente(int $id, string $medio, int $idUsuario, string $asesor): array
    {
        $p = $this->hijo('seguimiento_pendientes', $id);
        if (!in_array($p['estado'], ['resuelto', 'descartado'], true)) {
            throw new InvalidArgumentException('Primero marque el pendiente como resuelto o descartado y escriba qué se hizo.');
        }
        $wa = null;
        if ($medio !== 'llamada') {
            $wa = $this->entregar($p, $medio, ($p['tipo'] === 'sugerencia' ? 'Sobre su sugerencia para ' : 'Sobre lo que nos reportó en ') . $this->marca(), [
                $p['tipo'] === 'sugerencia' ? "Le escribo por la sugerencia que nos hizo:\n«{$p['detalle']}»" : 'Le escribo por lo que nos comentó' . ($p['modulo'] === 'General' ? '' : " de {$p['modulo']}") . ":\n«{$p['detalle']}»",
                (string) $p['solucion'], 'Gracias por ayudarnos a mejorar.',
            ], [], $asesor);
        }
        $this->tx(function () use ($id, $medio, $idUsuario): void {
            $this->repo->actualizar('seguimiento_pendientes', $id, ['avisado_at' => date('Y-m-d H:i:s'), 'avisado_medio' => $medio], $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'SEGUIMIENTO_AVISAR', 'seguimiento_pendientes', $id, null, ['medio' => $medio]);
        });
        return [match ($medio) { 'correo' => 'Aviso enviado por correo.', 'whatsapp' => 'Se abrió WhatsApp con el mensaje. Pulse enviar allí.', default => 'Aviso registrado.' }, $wa];
    }

    public function modulosSinVideo(): array
    {
        return $this->esSistema() ? $this->repo->modulosSinVideo() : [];
    }

    // ─── Referidos ──────────────────────────────────────────────────────────────

    /** Deja constancia de la oferta y, por WhatsApp o correo, envía las condiciones. */
    public function ofrecer(int $id, string $medio, int $idUsuario, string $asesor): array
    {
        $s = $this->exigir($id);
        if (!$this->puedeOfrecer($s)) {
            throw new InvalidArgumentException('La oferta solo se hace a clientes con la calificación mínima, sin problemas graves abiertos y sin una oferta reciente.');
        }
        $wa = null;
        if ($medio !== 'llamada') {
            $cfg = $this->getConfig();
            $pct = Seguimiento::numero($cfg['porcentaje_comision']);
            $wa = $this->entregar($s, $medio, "Recomiende CaMaGaRe y gane el {$pct}%", [
                "Si recomienda CaMaGaRe a alguien y esa persona contrata, usted recibe el {$pct}% de comisión. Envíeme su nombre y teléfono y yo me encargo.",
                "Condiciones:\n" . Seguimiento::texto((string) $cfg['condiciones_referido'], ['porcentaje' => $pct, 'dias' => $cfg['dias_referido']]),
            ], [], $asesor);
        }
        $this->marcarOferta($id, $medio, $idUsuario);
        return [match ($medio) { 'correo' => 'Condiciones enviadas por correo.', 'whatsapp' => 'Se abrió WhatsApp con las condiciones. Pulse enviar allí.', default => 'Oferta registrada.' }, $wa];
    }

    private function marcarOferta(int $id, string $medio, int $idUsuario): void
    {
        $this->tx(function () use ($id, $medio, $idUsuario): void {
            $this->repo->actualizar('seguimientos', $id, ['oferta_at' => date('Y-m-d H:i:s'), 'oferta_medio' => $medio], $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'SEGUIMIENTO_OFERTA', 'seguimientos', $id, null, ['medio' => $medio]);
        });
    }

    /** Empresa donde se registran los referidos en el CRM. */
    private function empresaCrm(): ?int
    {
        $ids = array_map('intval', array_column($this->repo->getEmpresasVendedoras(), 'id'));
        $cfg = (int) ($this->getConfig()['id_empresa_crm'] ?? 0);
        return in_array($cfg, $ids, true) ? $cfg : ($ids[0] ?? null);
    }

    public function empresasVendedoras(): array
    {
        return $this->repo->getEmpresasVendedoras();
    }

    /**
     * Registra a la persona recomendada y crea su oportunidad en el CRM. Al asesor se le explica
     * por qué un referido no vale; al cliente (enlace) no se le revela si esa persona ya nos conoce.
     */
    public function agregarReferido(?int $id, ?string $token, array $d, ?int $idUsuario): string
    {
        $r = $this->rules->referido($d);
        $porCliente = $token !== null;
        $idReferido = $this->tx(function () use ($id, $token, $d, $r, $porCliente, &$idUsuario): ?int {
            $s = $porCliente
                ? ($this->porToken($token, true) ?? throw new InvalidArgumentException('Este enlace ya no está disponible.'))
                : $this->exigir((int) $id, true);
            $this->soloSistema();
            $idUsuario ??= (int) $s['id_usuario_contacto'];
            if ($porCliente) {
                if ($s['estado'] !== 'completado' || $s['oferta_medio'] !== 'enlace') {
                    throw new InvalidArgumentException('Primero responda el formulario.');
                }
                if (count($this->repo->detalle('seguimiento_referidos', (int) $s['id'])) >= self::MAX_REFERIDOS_ENLACE) {
                    throw new InvalidArgumentException('Ya registró el máximo de personas en este formulario. Nuestro equipo le contactará.');
                }
            } elseif ($s['estado'] !== 'completado' || ($s['oferta_at'] === null && !$this->puedeOfrecer($s))) {
                throw new InvalidArgumentException('Los referidos se registran después del formulario y si al cliente le corresponde la oferta.');
            }
            $guardado = new GuardadoUnicoService();
            if ($previo = $guardado->previo($d['token_guardado'] ?? '', (int) $this->idLog(), self::MODULO_GUARDADO . '_ref')) {
                return null;
            }
            $this->repo->lock('referidos');   // «gana el primero que lo registró»
            $motivo = $this->motivoNoValido($r, $s);
            if ($motivo !== null && !$porCliente) {
                throw new InvalidArgumentException($motivo);
            }
            $cfg = $this->getConfig();
            $idRef = $this->repo->insertar('seguimiento_referidos', [
                'id_seguimiento' => (int) $s['id'], 'id_empresa' => (int) $s['id_empresa'], 'id_usuario_refiere' => $s['id_usuario_contacto'],
                'refiere_nombre' => $s['contacto_nombre'], 'nombre' => $r['nombre'], 'empresa_referida' => $r['empresa_referida'] ?: null,
                'ruc' => $r['ruc'] ?: null, 'telefono' => $r['telefono'] ?: null, 'correo' => $r['correo'] ?: null,
                'acepta_llamada' => $r['acepta_llamada'], 'registrado_por' => $porCliente ? 'cliente' : 'asesor',
                'estado' => $motivo === null ? 'registrado' : 'no_valido', 'motivo' => $motivo,
                'vence_at' => date('Y-m-d', strtotime("+{$cfg['dias_referido']} days")),
                'porcentaje' => (float) $cfg['porcentaje_comision'], 'created_by' => $idUsuario,
            ]);
            if ($s['oferta_at'] === null) {
                $this->marcarOferta((int) $s['id'], 'llamada', $idUsuario);
            }
            $guardado->registrar($d['token_guardado'] ?? '', (int) $this->idLog(), self::MODULO_GUARDADO . '_ref', $idRef, null, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'CREAR', 'seguimiento_referidos', $idRef, null, ['nombre' => $r['nombre'], 'valido' => $motivo === null]);
            return $motivo === null ? $idRef : 0;
        });
        if ($idReferido === null) {
            return 'El referido ya estaba registrado; no se creó otro.';
        }
        if ($porCliente) {
            if ($idReferido > 0) {
                $this->crearEnCrmSeguro($idReferido, $idUsuario);
            }
            return '¡Gracias! Registramos a la persona que recomendó. Si cumple las condiciones y contrata, le avisaremos.';
        }
        return $this->crearEnCrmSeguro($idReferido, $idUsuario)
            ? 'Referido registrado y creado en el CRM.'
            : 'Referido registrado. No se pudo crear en el CRM: use el botón «Crear en CRM» del listado de referidos.';
    }

    private function motivoNoValido(array $r, array $s): ?string
    {
        if ($r['ruc'] !== '' && substr($r['ruc'], 0, 10) === substr((string) $s['ruc'], 0, 10)) {
            return 'No aplica: es la misma empresa de quien recomienda.';
        }
        if (($r['ruc'] !== '' && $this->repo->rucExisteComoCliente($r['ruc'])) || $this->repo->esUsuarioDelSistema($r['telefono'], $r['correo'])) {
            return 'No aplica: esa persona o empresa ya usa CaMaGaRe.';
        }
        if ($previo = $this->repo->referidoRepetido($r['telefono'], $r['correo'], $r['ruc'])) {
            return 'No aplica: ya se había registrado como referido (n.º ' . $previo['id'] . '). Vale el primero.';
        }
        $crm = $this->empresaCrm();
        if ($crm !== null && $this->repo->contactoEnCrm($crm, $r['telefono'], $r['correo'])) {
            return 'No aplica: ya estaba en contacto con nosotros (CRM).';
        }
        return null;
    }

    private function crearEnCrmSeguro(int $idReferido, int $idUsuario): bool
    {
        try {
            $this->crearEnCrm($idReferido, $idUsuario);
            return true;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'crearEnCrm', 'id' => $idReferido]);
            return false;
        }
    }

    /** Contacto y oportunidad con origen «Referido». Va aparte del registro: si el CRM falla, el referido no se pierde. */
    public function crearEnCrm(int $idReferido, int $idUsuario): void
    {
        $idEmpresa = $this->empresaCrm()
            ?? throw new InvalidArgumentException('No hay una empresa que venda el sistema: revise la configuración del módulo.');
        $config = CrmConfiguracionService::crear();
        if (!$config->disponible()) {
            throw new InvalidArgumentException('El CRM no está instalado.');
        }
        $config->asegurarInicial($idEmpresa, $idUsuario);

        $this->tx(function () use ($idReferido, $idUsuario, $idEmpresa): void {
            $r = $this->hijo('seguimiento_referidos', $idReferido, true);
            if ($r['id_oportunidad_crm'] !== null) {
                throw new InvalidArgumentException('Ya tiene una oportunidad en el CRM.');
            }
            if (!in_array($r['estado'], ['registrado', 'contactado', 'contrato'], true)) {
                throw new InvalidArgumentException('El referido ya está cerrado.');
            }
            $catalogo = new CrmCatalogoRepository();
            $origen = $catalogo->origenPorCanal($idEmpresa, 'referido');
            $asesor = (int) $r['id_asesor'];
            $asesor = $asesor > 0 && $catalogo->usuarioPerteneceEmpresa($asesor, $idEmpresa) ? $asesor : null;
            $nota = "Recomendado por {$r['refiere_nombre']} ({$r['empresa']})."
                . (SeguimientoClientesRules::bool($r['acepta_llamada']) ? '' : ' NO llamar todavía: quien recomienda le comentará primero.');
            $contacto = CrmContactoService::crear()->crearContacto([
                'nombre' => $r['nombre'], 'empresa_contacto' => $r['empresa_referida'], 'telefono' => $r['telefono'], 'correo' => $r['correo'],
                'id_origen' => $origen, 'id_responsable' => $asesor, 'notas' => $nota], $idEmpresa, $idUsuario);
            $op = CrmOportunidadService::crear()->crearOportunidad([
                'titulo' => mb_substr('Referido: ' . ($r['empresa_referida'] ?: $r['nombre']), 0, 200), 'id_contacto' => $contacto['id'],
                'id_origen' => $origen, 'id_responsable' => $asesor, 'descripcion' => $nota], $idEmpresa, $idUsuario, null);
            $this->repo->actualizar('seguimiento_referidos', $idReferido, [
                'id_empresa_crm' => $idEmpresa, 'id_contacto_crm' => (int) $contacto['id'], 'id_oportunidad_crm' => (int) $op['id']], $idUsuario);
        });
    }

    /** Avanza el referido. La comisión la calcula siempre el servidor. */
    public function moverReferido(int $id, string $nuevo, array $d, int $idUsuario, bool $esAdmin): string
    {
        return $this->tx(function () use ($id, $nuevo, $d, $idUsuario, $esAdmin): string {
            $r = $this->hijo('seguimiento_referidos', $id, true);
            $this->rules->pasoReferido($r, $nuevo);
            if (in_array($nuevo, ['por_pagar', 'pagada'], true) && !$esAdmin) {
                throw new InvalidArgumentException('Las comisiones las registra un administrador.');
            }
            $c = ['estado' => $nuevo];
            $msg = 'Estado actualizado.';
            switch ($nuevo) {
                case 'contrato':
                    $c['fecha_contrato'] = $this->rules->fecha((string) ($d['fecha'] ?? ''), 'Fecha en que contrató');
                    if ($c['fecha_contrato'] > $r['vence_at'] || $c['fecha_contrato'] < substr((string) $r['created_at'], 0, 10)) {
                        throw new InvalidArgumentException('La fecha debe estar entre el registro del referido y su vencimiento (' . Seguimiento::fecha($r['vence_at'], false) . ').');
                    }
                    $ruc = preg_replace('/\D/', '', (string) ($d['ruc'] ?? '')) ?: (string) $r['ruc'];
                    if (!in_array(strlen($ruc), [10, 13], true)) {
                        throw new InvalidArgumentException('Escriba el RUC o la cédula con que contrató.');
                    }
                    if (substr($ruc, 0, 10) === substr((string) $r['ruc_cliente'], 0, 10)) {
                        throw new InvalidArgumentException('No aplica: es la misma empresa de quien recomienda.');
                    }
                    $c['ruc'] = $ruc;
                    break;
                case 'por_pagar':
                    $c['valor_base'] = $this->rules->monto($d['valor_base'] ?? '');
                    $c['comision'] = round((float) sprintf('%.6F', $c['valor_base'] * (float) $r['porcentaje'] / 100), 2);
                    $msg = 'Comisión calculada: $' . number_format($c['comision'], 2) . '.';
                    break;
                case 'pagada':
                    $forma = (string) ($d['forma_entrega'] ?? '');
                    if (!isset(Seguimiento::FORMAS_ENTREGA[$forma])) {
                        throw new InvalidArgumentException('Elija cómo se entregó la comisión.');
                    }
                    $c += ['forma_entrega' => $forma, 'pagada_at' => $this->rules->fecha((string) ($d['fecha'] ?? ''), 'Fecha de pago'),
                           'pago_referencia' => mb_substr(trim((string) ($d['referencia'] ?? '')), 0, 200) ?: null];
                    $msg = 'Pago de la comisión registrado.';
                    break;
                case 'no_contrato':
                    $c['motivo'] = mb_substr(trim((string) ($d['motivo'] ?? '')), 0, 300) ?: null;
                    break;
            }
            $this->repo->actualizar('seguimiento_referidos', $id, $c, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'ACTUALIZAR', 'seguimiento_referidos', $id, array_intersect_key($r, $c), $c);
            return $msg;
        });
    }

    /** Primera factura pagada del referido en las empresas que venden el sistema, para proponer la base. */
    public function primerPago(int $id): ?array
    {
        $r = $this->hijo('seguimiento_referidos', $id);
        if (empty($r['ruc'])) {
            return null;
        }
        $susc = new SuscripcionesRepository();
        foreach ($this->repo->primerasFacturas((string) $r['ruc'], substr((string) $r['created_at'], 0, 10)) as $f) {
            $estado = $susc->getEstadoFacturas([(int) $f['id']], (int) $f['id_empresa'])[(int) $f['id']] ?? null;
            if (($estado['estado'] ?? '') === 'pagado') {
                return ['numero' => $f['numero'], 'fecha' => Seguimiento::fecha($f['fecha_emision'], false), 'base' => number_format((float) $f['total_sin_impuestos'], 2, '.', '')];
            }
        }
        return null;
    }

    public function avisarComision(int $id, string $medio, int $idUsuario, string $asesor): array
    {
        $r = $this->hijo('seguimiento_referidos', $id);
        if (!in_array($r['estado'], ['por_pagar', 'pagada'], true)) {
            throw new InvalidArgumentException('Todavía no hay una comisión que avisar.');
        }
        $monto = '$' . number_format((float) $r['comision'], 2);
        $wa = $this->entregar($r, $medio, 'Tiene una comisión en CaMaGaRe', [
            "Buenas noticias: {$r['nombre']}, a quien usted recomendó, contrató CaMaGaRe.",
            $r['estado'] === 'pagada' ? "Su comisión de {$monto} ya fue entregada. ¡Gracias por recomendarnos!"
                : "Tiene una comisión de {$monto}. ¿La prefiere por transferencia o como descuento en su suscripción?",
        ], [], $asesor);
        $this->tx(function () use ($id, $medio, $idUsuario): void {
            $this->repo->actualizar('seguimiento_referidos', $id, ['avisado_at' => date('Y-m-d H:i:s')], $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'SEGUIMIENTO_AVISAR', 'seguimiento_referidos', $id, null, ['medio' => $medio]);
        });
        return [$medio === 'correo' ? 'Aviso enviado por correo.' : 'Se abrió WhatsApp con el mensaje. Pulse enviar allí.', $wa];
    }

    // ─── Configuración ──────────────────────────────────────────────────────────

    public function getPreguntas(): array
    {
        return $this->repo->getPreguntas();
    }

    public function guardarConfig(array $d, int $idUsuario): void
    {
        $c = $this->rules->config($d, $this->esSistema());
        if (($c['id_empresa_crm'] ?? null) !== null && !in_array($c['id_empresa_crm'], array_map('intval', array_column($this->repo->getEmpresasVendedoras(), 'id')), true)) {
            throw new InvalidArgumentException('Elija una empresa que venda el sistema para registrar los referidos.');
        }
        $this->tx(function () use ($c, $idUsuario): void {
            $antes = $this->repo->getConfig();
            $this->repo->actualizar('seguimiento_config', (int) $antes['id'], $c, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'ACTUALIZAR', 'seguimiento_config', (int) $antes['id'], array_intersect_key($antes, $c), $c);
        });
        $this->config = null;
    }

    public function guardarPregunta(int $id, array $d, int $idUsuario): void
    {
        $c = $this->rules->pregunta($d, $this->esSistema());
        $this->tx(function () use ($id, $c, $idUsuario): void {
            if ($id > 0) {
                $antes = $this->repo->getPregunta($id) ?? throw new InvalidArgumentException('La pregunta no existe.');
                $this->repo->actualizar('seguimiento_preguntas', $id, $c, $idUsuario);
                $this->log->registrar($idUsuario, $this->idLog(), 'ACTUALIZAR', 'seguimiento_preguntas', $id, array_intersect_key($antes, $c), $c);
            } else {
                $id = $this->repo->insertar('seguimiento_preguntas', $c + ['created_by' => $idUsuario]);
                $this->log->registrar($idUsuario, $this->idLog(), 'CREAR', 'seguimiento_preguntas', $id, null, $c);
            }
        });
    }

    public function eliminarPregunta(int $id, int $idUsuario): void
    {
        $this->tx(function () use ($id, $idUsuario): void {
            $p = $this->repo->getPregunta($id) ?? throw new InvalidArgumentException('La pregunta no existe.');
            $this->repo->eliminar('seguimiento_preguntas', $id, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'ELIMINAR', 'seguimiento_preguntas', $id, $p, null);
        });
    }

    public function eliminar(int $id, int $idUsuario): void
    {
        $this->tx(function () use ($id, $idUsuario): void {
            $s = $this->exigir($id, true);
            foreach ($this->repo->detalle('seguimiento_referidos', $id) as $r) {
                if (!in_array($r['estado'], ['no_valido', 'no_contrato', 'vencido'], true)) {
                    throw new InvalidArgumentException('No se puede eliminar: tiene un referido con derecho a comisión.');
                }
            }
            $this->repo->eliminar('seguimientos', $id, $idUsuario);
            $this->log->registrar($idUsuario, $this->idLog(), 'ELIMINAR', 'seguimientos', $id, $s, null);
        });
    }

    // ─── Listados ───────────────────────────────────────────────────────────────

    /** @return array{rows:array,total:int} */
    public function listar(string $seccion, string $buscar, int $page, int $perPage, array $orden, ?int $idAsesor): array
    {
        return match ($seccion) {
            'pendientes' => $this->repo->listarPendientes($buscar, $page, $perPage, $orden, $idAsesor),
            'referidos'  => $this->repo->listarReferidos($buscar, $page, $perPage, $orden, $idAsesor),
            default      => $this->repo->listarSeguimientos($buscar, $page, $perPage, $orden, $idAsesor, (int) $this->getConfig()['dias_recordatorio']),
        };
    }
}
