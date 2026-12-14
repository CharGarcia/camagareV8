<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\RedContadores;
use App\repositories\modulos\RedContadorRepository;
use App\Rules\modulos\RedContadorRules;
use App\Services\ErrorLogService;
use App\Services\LogSistemaService;
use InvalidArgumentException;
use PDO;

/**
 * Red Contable — quién entra a la Red: postulaciones (formulario web público y
 * «Unirme a la Red» desde el sistema), verificación del correo y decisiones del
 * supervisor de CMG (aprobar con un nivel, rechazar, suspender, reactivar, cambiar el nivel).
 *
 * Reglas clave (docs/diseno/red-contadores-fase1.md §5):
 *  - Una persona por cédula (red_contadores es global).
 *  - Al aprobar a un externo se crea una cuenta usuarios.solo_red, nivel 1, SIN
 *    empresa_asignada (CLAUDE.md §13) y sin app móvil; si su cédula ya era usuario
 *    del sistema se enlaza esa cuenta.
 *  - El formulario público responde siempre igual: no revela si la cédula ya existe.
 *
 * Los correos se envían después del COMMIT; si fallan no deshacen nada (quedan en el log).
 */
class RedContadorService
{
    private const TABLA = 'red_contadores';

    private PDO $db;
    private RedContadorRepository $repo;
    private LogSistemaService $log;

    /** @var callable(string[] $para, string $asunto, string $html): bool */
    private $enviarCorreo;

    /** @var callable(string $ruc): array  respuesta de SriIdentificationService::consultar() */
    private $consultarSri;
    /** @var callable(): string[]  a quién avisar en CMG cuando llega una postulación */
    private $destinatariosCmg;

    public function __construct(?RedContadorRepository $repo = null, ?LogSistemaService $log = null, ?callable $enviarCorreo = null, ?callable $consultarSri = null, ?callable $destinatariosCmg = null)
    {
        $this->destinatariosCmg = $destinatariosCmg ?? [self::class, 'correosCmg'];
        // Sin empresa: no busca en clientes/proveedores de nadie, va directo al SRI.
        $this->consultarSri = $consultarSri ?? static fn (string $ruc): array => (new \App\Services\SriIdentificationService())->consultar($ruc, null);
        $this->db   = Database::getConnection();
        $this->repo = $repo ?? new RedContadorRepository();
        $this->log  = $log ?? new LogSistemaService();
        $this->enviarCorreo = $enviarCorreo ?? static function (array $para, string $asunto, string $html): bool {
            require_once MVC_APP . '/helpers/mail.php';
            return enviar_correo_reporte($para, $asunto, $html);
        };
    }

    public static function crear(): self
    {
        return new self();
    }

    // ─── Postulación desde la web (sin sesión) ─────────────────────────────────

    /**
     * Postulación del formulario público. Valida, guarda y envía el enlace de verificación.
     * Si la cédula ya está en la Red no hace nada y responde igual (no revela quién está).
     * Solo el postulante web que aún no verificó su correo puede corregir sus datos: se
     * actualizan y se le reenvía el enlace al correo nuevo.
     *
     * @throws InvalidArgumentException datos inválidos o demasiados envíos desde la IP
     */
    public function postularWeb(array $form, string $ip): void
    {
        $datos = RedContadorRules::normalizarPostulacion($form);
        // Freno antes de consultar al SRI (se repite bajo candado más abajo).
        if ($this->repo->contarPostulacionesPorIp($ip, 60) >= RedContadores::POSTULACIONES_POR_IP_HORA) {
            throw new InvalidArgumentException('Se enviaron demasiadas postulaciones desde tu conexión. Intenta de nuevo en una hora.');
        }
        // Fuera de la transacción: el SRI puede tardar.
        $datos = RedContadorRules::aplicarConsultaSri($datos, ($this->consultarSri)($datos['ruc']));
        $datos['acuerdo_ip'] = $ip;
        $datos['origen']     = 'web';

        $token = bin2hex(random_bytes(32));
        $datos['correo_token_hash']   = hash('sha256', $token);
        $datos['correo_token_expira'] = date('Y-m-d H:i:s', time() + RedContadores::VERIFICACION_HORAS * 3600);
        $datos['correo_verificado_at'] = null;

        $enviar = false;
        $this->db->beginTransaction();
        try {
            if ($this->repo->contarPostulacionesPorIp($ip, 60) >= RedContadores::POSTULACIONES_POR_IP_HORA) {
                throw new InvalidArgumentException('Se enviaron demasiadas postulaciones desde tu conexión. Intenta de nuevo en una hora.');
            }
            $this->repo->lockCedula($datos['cedula']);
            $existente = $this->repo->getPorCedula($datos['cedula']);

            if ($existente === null) {
                $id = $this->repo->insertar($datos, null);
                $this->log->registrar(0, null, 'RED_POSTULACION_WEB', self::TABLA, $id, null, $this->paraLog($datos));
                $enviar = true;
            } elseif ($existente['origen'] === 'web' && $existente['estado'] === 'postulante' && empty($existente['correo_verificado_at'])) {
                $this->repo->repostular((int) $existente['id'], $datos, null);
                $this->log->registrar(0, null, 'RED_POSTULACION_WEB_REENVIO', self::TABLA, (int) $existente['id'],
                    $this->paraLog($existente), $this->paraLog($datos));
                $enviar = true;
            } elseif ($existente['estado'] === 'rechazado' && $existente['id_usuario'] === null) {
                // Rechazado antes: puede volver a postular; vuelve a verificar el correo.
                $this->repo->repostular((int) $existente['id'], $datos, null);
                $this->log->registrar(0, null, 'RED_POSTULACION_WEB_NUEVA', self::TABLA, (int) $existente['id'],
                    $this->paraLog($existente), $this->paraLog($datos));
                $enviar = true;
            }
            // Cualquier otro caso (miembro, suspendido, ya verificado, usuario del sistema):
            // no se toca nada y se responde igual que a una postulación nueva.
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        if ($enviar) {
            $url = url_absoluta('/red-contadores/verificar?t=' . rawurlencode($token));
            $this->correo([$datos['correo']], 'Confirma tu correo — Red Contable CaMaGaRe', $this->plantilla(
                'Hola, ' . $datos['nombres'],
                ['Recibimos tu postulación a la Red Contable CaMaGaRe.',
                 'Para que el equipo de CMG la revise, confirma que este correo es tuyo. El enlace vence en '
                 . RedContadores::VERIFICACION_HORAS . ' horas.'],
                'Confirmar mi correo',
                $url,
                'Si no te postulaste, ignora este mensaje.'
            ));
        }
    }

    /**
     * Consulta pública del RUC para llenar el formulario de postulación. Limitada por IP
     * (RedContadores::CONSULTAS_RUC_POR_IP_HORA) y solo devuelve lo que el formulario usa.
     *
     * @return array{ok:bool, nombres?:string, ciudad?:string, error?:string}
     */
    public function consultarRucPublico(string $ruc, string $ip): array
    {
        try {
            $ruc = RedContadorRules::normalizarRuc($ruc);
        } catch (InvalidArgumentException $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        if (!$this->registrarConsultaRuc($ip)) {
            return ['ok' => false, 'error' => 'Hiciste muchas consultas. Escribe tus datos a mano o intenta en una hora.'];
        }
        $r = ($this->consultarSri)($ruc);
        if (empty($r['ok']) || !is_array($r['data'] ?? null)) {
            return ['ok' => false, 'error' => (($r['error'] ?? '') === 'No encontrado.')
                ? 'Ese RUC no consta en el SRI. Revisa el número.'
                : 'No pudimos consultar el SRI ahora. Escribe tus datos a mano.'];
        }
        $d = $r['data'];
        return [
            'ok'      => true,
            'nombres' => (string) ($d['nombre'] ?? ''),
            'ciudad'  => $this->nombreCiudad((string) ($d['cod_prov'] ?? ''), (string) ($d['cod_ciudad'] ?? '')),
        ];
    }

    /** Cuenta la consulta de esta IP; false si ya pasó el tope de la hora. */
    private function registrarConsultaRuc(string $ip): bool
    {
        $dir = RedContadores::directorioAdjuntos() . '/consultas_ruc';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return true;   // sin dónde contar no se bloquea al visitante
        }
        $fh = @fopen($dir . '/' . hash('sha256', $ip) . '.txt', 'c+');
        if ($fh === false) {
            return true;
        }
        try {
            flock($fh, LOCK_EX);
            $desde = time() - 3600;
            $marcas = array_filter(array_map('intval', explode(',', (string) stream_get_contents($fh))), static fn (int $t) => $t > $desde);
            if (count($marcas) >= RedContadores::CONSULTAS_RUC_POR_IP_HORA) {
                return false;
            }
            $marcas[] = time();
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, implode(',', $marcas));
            return true;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private function nombreCiudad(string $codProv, string $codCiudad): string
    {
        if ($codProv === '' || $codCiudad === '') {
            return '';
        }
        foreach ((new \App\models\Ciudad())->getPorProvincia($codProv) as $c) {
            if ((string) ($c['codigo'] ?? '') === $codCiudad) {
                return mb_convert_case(mb_strtolower((string) ($c['nombre'] ?? '')), MB_CASE_TITLE);
            }
        }
        return '';
    }

    /**
     * Confirma el correo del postulante web. Devuelve sus nombres, o null si el enlace no
     * existe o venció.
     */
    public function verificarCorreo(string $token): ?string
    {
        $token = trim($token);
        if ($token === '' || !ctype_xdigit($token)) {
            return null;
        }
        $this->db->beginTransaction();
        try {
            $m = $this->repo->getPorTokenCorreo(hash('sha256', $token));
            if ($m === null) {
                $this->db->rollBack();
                return null;
            }
            $this->repo->lockMiembro((int) $m['id']);
            $this->repo->marcarCorreoVerificado((int) $m['id']);
            $this->log->registrar(0, null, 'RED_CORREO_VERIFICADO', self::TABLA, (int) $m['id'], null, ['correo' => $m['correo']]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        // El enlace se borra al confirmar: un segundo clic no llega aquí ni repite el aviso.
        $this->avisarEnRevision($m);
        return (string) $m['nombres'];
    }

    /**
     * Aviso al postulante de que su postulación quedó en manos del equipo de CMG: se envía
     * cuando la postulación ya es visible para el supervisor (correo confirmado en la web, o
     * «Unirme a la Red» desde el sistema). Si el correo falla no se deshace nada.
     */
    private function avisarEnRevision(array $m): void
    {
        if (empty($m['correo'])) {
            $this->avisarACmg($m);
            return;
        }
        $this->correo([(string) $m['correo']], 'Recibimos tu postulación — Red Contable CaMaGaRe', $this->plantilla(
            'Hola, ' . $m['nombres'],
            ['Gracias por postular a la Red Contable CaMaGaRe. Tu postulación está completa y el equipo de CMG la está revisando.',
             'Cuando terminemos la revisión te escribiremos a este correo con la respuesta. No necesitas hacer nada más mientras tanto.'],
            '', '', 'Si no enviaste esta postulación, puedes ignorar este mensaje.'
        ));
        $this->avisarACmg($m);
    }

    /**
     * Aviso a CMG de que llegó una postulación completa (mismo momento que avisarEnRevision).
     * Va a `red_contable.correo_avisos` de config/app.php (o config/local.php) y, si está vacío,
     * al correo de la ficha de la empresa administradora de CaMaGaRe. Si falla no deshace nada.
     */
    private function avisarACmg(array $m): void
    {
        try {
            $para = ($this->destinatariosCmg)();
            if ($para === []) {
                error_log('Red Contable: no hay correo de CMG para avisar la postulación ' . ($m['id'] ?? '') . '.');
                return;
            }
            $anios = $m['anios_experiencia'] ?? null;
            $datos = array_filter([
                'Nombre: ' . ($m['nombres'] ?? ''),
                'Cédula: ' . ($m['cedula'] ?? '') . (!empty($m['ruc']) ? ' · RUC: ' . $m['ruc'] : ''),
                'Correo: ' . ($m['correo'] ?? '') . (!empty($m['telefono']) ? ' · Teléfono: ' . $m['telefono'] : ''),
                !empty($m['ciudad']) ? 'Ciudad: ' . $m['ciudad'] : '',
                'Aspira a: ' . RedContadores::etiquetaNivel($m['nivel_solicitado'] ?? null)
                    . ($anios !== null && $anios !== '' ? ' · ' . (int) $anios . ' año(s) de experiencia' : ''),
                !empty($m['especialidades']) ? 'Áreas: ' . RedContadores::etiquetasEspecialidades($m['especialidades']) : '',
                'Llegó por: ' . (RedContadores::ORIGENES[$m['origen'] ?? ''] ?? ($m['origen'] ?? '')),
            ]);
            $this->correo($para, 'Nueva postulación: ' . ($m['nombres'] ?? '') . ' — Red Contable CaMaGaRe', $this->plantilla(
                'Hola, equipo de CMG',
                array_merge(['Llegó una postulación completa a la Red Contable. Está en Supervisión de contadores, pestaña Postulaciones, para aprobarla o rechazarla.'], $datos),
                'Revisar postulaciones', url_absoluta('/' . RedContadores::RUTA_SUPERVISION),
                'Aviso automático: se envía cada vez que una postulación queda completa (correo confirmado o «Unirme a la Red» desde el sistema).'
            ));
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'avisarACmg']);
        }
    }

    /** Correos de CMG para los avisos de la Red: configuración, o el de la empresa administradora. */
    public static function correosCmg(): array
    {
        $cfg = is_file(MVC_CONFIG . '/app.php') ? require MVC_CONFIG . '/app.php' : [];
        $lista = (string) ($cfg['red_contable']['correo_avisos'] ?? '');
        if (trim($lista) === '') {
            $emp = new \App\models\Empresa();
            $id = $emp->getIdAdministradoraSuscripciones();
            $lista = $id !== null ? (string) (($emp->getPorId($id) ?? [])['mail'] ?? '') : '';
        }
        $out = [];
        foreach (preg_split('/[,;\s]+/', strtolower($lista)) ?: [] as $c) {
            if ($c !== '' && filter_var($c, FILTER_VALIDATE_EMAIL)) {
                $out[$c] = $c;
            }
        }
        return array_values($out);
    }

    // ─── Postulación de un usuario del sistema ─────────────────────────────────

    /** Registro de la Red del usuario (null si nunca postuló). */
    public function getPorUsuario(int $idUsuario): ?array
    {
        return $this->repo->getPorUsuario($idUsuario);
    }

    /** Datos de la cuenta del usuario, para precargar el formulario «Unirme a la Red». */
    public function getCuenta(int $idUsuario): ?array
    {
        return $this->repo->getUsuarioPorId($idUsuario);
    }

    /**
     * «Unirme a la Red»: la cédula, el nombre y el correo salen de la cuenta, no del
     * formulario. Si su cédula ya estaba en la Red (p. ej. postuló por la web) se enlaza
     * ese registro en vez de crear otro.
     */
    public function postularDesdeSistema(int $idUsuario, array $form, string $ip): array
    {
        $cuenta = $this->repo->getUsuarioPorId($idUsuario);
        if ($cuenta === null) {
            throw new InvalidArgumentException('No se encontró tu usuario.');
        }
        $cedula = preg_replace('/\D/', '', (string) $cuenta['cedula']);
        if (strlen($cedula) !== 10 && strlen($cedula) !== 13) {
            throw new InvalidArgumentException('Tu usuario no tiene una cédula válida. Pide que la corrijan antes de postular.');
        }
        $cedula = substr($cedula, 0, 10);

        $datos = RedContadorRules::normalizarPostulacion($form, $cedula, (string) $cuenta['nombre'], (string) $cuenta['mail']);
        $datos = RedContadorRules::aplicarConsultaSri($datos, ($this->consultarSri)($datos['ruc']), (string) $cuenta['nombre']);
        $datos['acuerdo_ip']           = $ip;
        $datos['origen']               = 'sistema';
        $datos['id_usuario']           = $idUsuario;
        $datos['correo_verificado_at'] = date('Y-m-d H:i:s');   // la cuenta ya es del sistema

        $this->db->beginTransaction();
        try {
            $this->repo->lockCedula($cedula);
            $existente = $this->repo->getPorUsuario($idUsuario) ?? $this->repo->getPorCedula($cedula);
            if ($existente !== null && $existente['id_usuario'] !== null && (int) $existente['id_usuario'] !== $idUsuario) {
                throw new InvalidArgumentException('Esa cédula ya está registrada en la Red con otra cuenta. Escribe a soporte de CMG.');
            }
            // Un postulante web sin resolver con la misma cédula: se enlaza a esta cuenta.
            if ($existente !== null && !($existente['estado'] === 'postulante' && $existente['id_usuario'] === null)) {
                RedContadorRules::validarPuedePostular($existente);
            }

            if ($existente === null) {
                $id = $this->repo->insertar($datos, $idUsuario);
                $accion = 'RED_POSTULACION_SISTEMA';
            } else {
                $id = (int) $existente['id'];
                $this->repo->repostular($id, $datos, $idUsuario);
                $accion = 'RED_POSTULACION_SISTEMA_ENLAZA';
            }
            $this->log->registrar($idUsuario, null, $accion, self::TABLA, $id,
                $existente !== null ? $this->paraLog($existente) : null, $this->paraLog($datos));
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        $registro = $this->repo->getPorId($id) ?? [];
        $this->avisarEnRevision($registro ?: $datos);
        return $registro;
    }

    // ─── Supervisor de CMG ──────────────────────────────────────────────────────

    /**
     * ¿La empresa es la administradora de CaMaGaRe (CMG)? Solo ahí funciona la supervisión
     * de la Red para quien no es nivel 3.
     */
    public function esEmpresaSupervisora(int $idEmpresa): bool
    {
        return $idEmpresa > 0 && (new \App\models\Empresa())->getIdAdministradoraSuscripciones() === $idEmpresa;
    }

    public function getListado(array $estados, string $buscar, int $page, int $perPage, array $orden): array
    {
        return $this->repo->getListado($estados, $buscar, $page, $perPage, $orden);
    }

    public function contarPorEstado(): array
    {
        return $this->repo->contarPorEstado();
    }

    public function getMiembro(int $id): ?array
    {
        return $this->repo->getPorId($id);
    }

    /**
     * Aprueba la postulación. Enlaza la cuenta del sistema con esa cédula o crea una cuenta
     * solo de la Red y le envía el enlace para crear su contraseña.
     *
     * @return array{cuenta: string, correo_enviado: bool} cuenta: 'existente' | 'nueva'
     */
    public function aprobar(int $id, string $nivel, int $idSupervisor): array
    {
        $nivel = RedContadorRules::normalizarNivel($nivel);
        $tokenClave = null;
        $cuenta = 'existente';

        $this->db->beginTransaction();
        try {
            $this->repo->lockMiembro($id);
            $m = $this->repo->getPorId($id);
            if ($m === null) {
                throw new InvalidArgumentException('La postulación no existe.');
            }
            RedContadorRules::validarAprobable($m);

            $idCuenta = $m['id_usuario'] !== null ? (int) $m['id_usuario'] : null;
            if ($idCuenta === null) {
                $usuario = $this->repo->getUsuarioPorCedula((string) $m['cedula']);
                if ($usuario !== null) {
                    $idCuenta = (int) $usuario['id'];
                } else {
                    if ($this->repo->existeCorreoUsuario((string) $m['correo'])) {
                        throw new InvalidArgumentException('El correo del postulante ya pertenece a otro usuario del sistema. Pídele otro correo o revisa ese usuario.');
                    }
                    $tokenClave = bin2hex(random_bytes(16));
                    $idCuenta = $this->repo->crearUsuarioSoloRed((string) $m['nombres'], (string) $m['cedula'],
                        (string) $m['correo'], (string) ($m['telefono'] ?? ''), $tokenClave, $idSupervisor);
                    $cuenta = 'nueva';
                    $this->log->registrar($idSupervisor, null, 'RED_CUENTA_CREADA', 'usuarios', $idCuenta, null,
                        ['nombre' => $m['nombres'], 'cedula' => $m['cedula'], 'mail' => $m['correo'], 'solo_red' => true]);
                }
                $this->repo->enlazarUsuario($id, $idCuenta, $idSupervisor);
            }

            $this->repo->cambiarNivel($id, $nivel, $idSupervisor);
            $this->repo->resolver($id, 'aprobado', null, $idSupervisor);
            $this->log->registrar($idSupervisor, null, 'RED_APROBAR', self::TABLA, $id,
                ['estado' => $m['estado'], 'nivel' => $m['nivel'], 'id_usuario' => $m['id_usuario']],
                ['estado' => 'aprobado', 'nivel' => $nivel, 'id_usuario' => $idCuenta, 'cuenta' => $cuenta]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }

        if ($tokenClave !== null) {
            $url = url_absoluta('/auth/confirmUser/' . rawurlencode((string) $m['correo']) . '/' . $tokenClave);
            $ok = $this->correo([(string) $m['correo']], 'Bienvenido a la Red Contable CaMaGaRe', $this->plantilla(
                'Hola, ' . $m['nombres'],
                ['Tu postulación a la Red Contable CaMaGaRe fue aprobada. Entras como ' . RedContadores::etiquetaNivel($nivel) . '.',
                 'Crea tu contraseña con el botón de abajo. Luego entra al sistema con tu cédula ('
                 . $m['cedula'] . ') y esa contraseña.'],
                'Crear mi contraseña',
                $url,
                'La Red Contable funciona solo en la web, no en la app móvil.'
            ));
        } else {
            $ok = $this->correo([(string) $m['correo']], 'Ya eres parte de la Red Contable CaMaGaRe', $this->plantilla(
                'Hola, ' . $m['nombres'],
                ['Tu postulación a la Red Contable CaMaGaRe fue aprobada. Entras como ' . RedContadores::etiquetaNivel($nivel) . '.',
                 'Entra al sistema con tu usuario de siempre y abre la Red desde Mi perfil (clic en tu nombre, arriba a la derecha).'],
                'Ir a la Red Contable',
                url_absoluta('/red-contadores'),
                ''
            ));
        }
        return ['cuenta' => $cuenta, 'correo_enviado' => $ok];
    }

    public function rechazar(int $id, string $motivo, int $idSupervisor): bool
    {
        $motivo = RedContadorRules::normalizarMotivo($motivo, 'rechazar la postulación');
        $m = $this->cambiarEstado($id, $idSupervisor, 'rechazado', $motivo, 'RED_RECHAZAR',
            [RedContadorRules::class, 'validarRechazable']);
        // Al postulante no se le envía el motivo (es una nota interna del supervisor).
        return $this->correo([(string) $m['correo']], 'Tu postulación a la Red Contable CaMaGaRe', $this->plantilla(
            'Hola, ' . $m['nombres'],
            ['Gracias por tu interés en la Red Contable CaMaGaRe.',
             'Revisamos tu postulación y por ahora no podemos incorporarte. Puedes volver a postular más adelante.'],
            '', '', ''
        ));
    }

    public function suspender(int $id, string $motivo, int $idSupervisor): void
    {
        $motivo = RedContadorRules::normalizarMotivo($motivo, 'suspender al miembro');
        $m = $this->cambiarEstado($id, $idSupervisor, 'suspendido', $motivo, 'RED_SUSPENDER',
            [RedContadorRules::class, 'validarSuspendible'], false);
        unset($m);
    }

    public function reactivar(int $id, int $idSupervisor): void
    {
        $this->cambiarEstado($id, $idSupervisor, 'aprobado', null, 'RED_REACTIVAR',
            [RedContadorRules::class, 'validarReactivable'], true);
    }

    public function cambiarNivel(int $id, string $nivel, int $idSupervisor): void
    {
        $nivel = RedContadorRules::normalizarNivel($nivel);
        $this->db->beginTransaction();
        try {
            $this->repo->lockMiembro($id);
            $m = $this->repo->getPorId($id);
            if ($m === null) {
                throw new InvalidArgumentException('El miembro no existe.');
            }
            RedContadorRules::validarCambioNivel($m);
            if ($m['nivel'] !== $nivel) {
                $this->repo->cambiarNivel($id, $nivel, $idSupervisor);
                $this->log->registrar($idSupervisor, null, 'RED_NIVEL', self::TABLA, $id, ['nivel' => $m['nivel']], ['nivel' => $nivel]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    // ─── Internos ───────────────────────────────────────────────────────────────

    /**
     * Cambio de estado común (rechazar, suspender, reactivar). Con $loginActivo distinto de
     * null también activa/desactiva el login de una cuenta solo de la Red (una cuenta del
     * sistema conserva su acceso a sus empresas: solo pierde la Red).
     */
    private function cambiarEstado(int $id, int $idSupervisor, string $estado, ?string $motivo, string $accion, callable $validar, ?bool $loginActivo = null): array
    {
        $this->db->beginTransaction();
        try {
            $this->repo->lockMiembro($id);
            $m = $this->repo->getPorId($id);
            if ($m === null) {
                throw new InvalidArgumentException('El registro no existe.');
            }
            $validar($m);
            $this->repo->resolver($id, $estado, $motivo, $idSupervisor);
            if ($loginActivo !== null && $m['id_usuario'] !== null && !empty($m['usuario_solo_red'])) {
                $this->repo->cambiarEstadoUsuarioSoloRed((int) $m['id_usuario'], $loginActivo, $idSupervisor);
            }
            $this->log->registrar($idSupervisor, null, $accion, self::TABLA, $id,
                ['estado' => $m['estado'], 'motivo' => $m['motivo']], ['estado' => $estado, 'motivo' => $motivo]);
            $this->db->commit();
            return $m;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /** Datos de la postulación para el log (sin tokens). */
    private function paraLog(array $d): array
    {
        $out = [];
        foreach (['cedula', 'nombres', 'correo', 'telefono', 'ciudad', 'titulo', 'registro_profesional',
                  'anios_experiencia', 'nivel_solicitado', 'especialidades', 'conoce_camagare', 'origen', 'estado', 'acuerdo_version', 'acuerdo_ip'] as $k) {
            if (array_key_exists($k, $d)) {
                $out[$k] = $d[$k];
            }
        }
        return $out;
    }

    /** Envía un correo sin lanzar: un fallo de SMTP no deshace la decisión ya guardada. */
    private function correo(array $para, string $asunto, string $html): bool
    {
        try {
            $ok = (bool) ($this->enviarCorreo)($para, $asunto, $html);
            if (!$ok) {
                error_log('Red Contable: no se envió el correo «' . $asunto . '»: ' . ($GLOBALS['LAST_EMAIL_ERROR'] ?? ''));
            }
            return $ok;
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'correo', 'asunto' => $asunto]);
            return false;
        }
    }

    /** Cuerpo HTML sencillo y uniforme de los correos de la Red. */
    private function plantilla(string $saludo, array $parrafos, string $boton, string $url, string $pie): string
    {
        return RedContadores::plantillaCorreo($saludo, $parrafos, $boton, $url, $pie);
    }
}
