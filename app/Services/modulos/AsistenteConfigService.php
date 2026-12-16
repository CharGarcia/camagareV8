<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\SecretoGuardado;
use App\repositories\modulos\AsistenteWhatsappRepository;
use App\Rules\modulos\AsistenteWhatsappRules;
use App\Services\LogSistemaService;

/**
 * Configuración del asistente por WhatsApp desde las pantallas
 * (docs/diseno/asistente-whatsapp.md §11):
 *  - Superadmin (/config/asistente-whatsapp): número central, IA de CaMaGaRe,
 *    planes, modo/plan de cada empresa y créditos extra.
 *  - Empresa (modulos/asistente-whatsapp-config): modo propio/apagado, usuarios,
 *    límites, horario y aviso de privacidad.
 *  - Mi perfil: vincular / desvincular el celular.
 * Transacción + auditoría en cada cambio. Los secretos nunca vuelven a la vista.
 */
class AsistenteConfigService
{
    public function __construct(
        private AsistenteWhatsappRepository $repo,
        private AsistenteWhatsappRules $rules,
        private AsistenteCreditosService $creditos,
        private LogSistemaService $log
    ) {}

    public static function crear(): self
    {
        $repo = new AsistenteWhatsappRepository();
        return new self($repo, new AsistenteWhatsappRules(), new AsistenteCreditosService($repo), new LogSistemaService());
    }

    public function disponible(): bool
    {
        return $this->repo->disponible();
    }

    // ── Superadmin ──────────────────────────────────────────────────────────

    /** Configuración global para la vista: sin secretos, con pistas. */
    public function configGlobalVista(): array
    {
        $g = $this->repo->configGlobal() ?? [];
        $periodo = AsistenteCreditosService::periodo();
        return [
            'phone_number_id'     => (string) ($g['phone_number_id'] ?? ''),
            'waba_id'             => (string) ($g['waba_id'] ?? ''),
            'numero_visible'      => (string) ($g['numero_visible'] ?? ''),
            'pista_token'         => SecretoGuardado::pista(SecretoGuardado::leer($g['access_token'] ?? '')),
            'pista_secreto'       => SecretoGuardado::pista(SecretoGuardado::leer($g['app_secret'] ?? '')),
            'pista_api_key'       => SecretoGuardado::pista(SecretoGuardado::leer($g['ia_api_key'] ?? '')),
            'webhook_verify_token' => (string) ($g['webhook_verify_token'] ?? ''),
            'ia_modelo'           => (string) ($g['ia_modelo'] ?? 'claude-haiku-5-5'),
            'tope_usd_mes'        => $g['tope_usd_mes'] ?? null,
            'pausado'             => in_array($g['pausado'] ?? false, [true, 't', 'true', 1, '1'], true),
            'costo_mes'           => $this->repo->costoCompartidoMes($periodo),
        ];
    }

    public function guardarConfigGlobal(array $in, int $idUsuario): void
    {
        $campos = $this->rules->validarConfigGlobal($in);
        foreach (['access_token', 'app_secret', 'ia_api_key'] as $secreto) {
            $v = trim((string) ($in[$secreto] ?? ''));
            if ($v !== '') {
                $campos[$secreto] = SecretoGuardado::cifrar($v);   // vacío = conservar
            }
        }
        $token = trim((string) ($in['webhook_verify_token'] ?? ''));
        if ($token !== '' && !preg_match('/^[A-Za-z0-9_\-]{8,100}$/', $token)) {
            throw new \InvalidArgumentException('El token de verificación debe tener de 8 a 100 letras, números, guiones o guiones bajos.');
        }
        $campos['webhook_verify_token'] = $token !== '' ? $token : null;
        $campos['pausado'] = filter_var($in['pausado'] ?? false, FILTER_VALIDATE_BOOLEAN);

        $this->enTransaccion(function () use ($campos, $idUsuario) {
            $antes = $this->sinSecretos($this->repo->configGlobal() ?? []);
            $this->repo->guardarConfigGlobal($campos, $idUsuario);
            $this->log->registrar($idUsuario, null, 'ACTUALIZAR', 'asistente_config_global', 1, $antes,
                $this->sinSecretos($this->repo->configGlobal() ?? []));
        });
    }

    public function planes(): array
    {
        return $this->repo->planes();
    }

    public function guardarPlan(?int $id, array $in, int $idUsuario): int
    {
        $d = $this->rules->validarPlan($in);
        return $this->enTransaccion(function () use ($id, $d, $idUsuario) {
            $antes = $id ? $this->repo->planPorId($id) : null;
            if ($id && !$antes) {
                throw new \InvalidArgumentException('El plan no existe.');
            }
            $nuevoId = $this->repo->guardarPlan($id, $d['nombre'], $d['creditos'], $d['activo'], $d['orden'], $idUsuario);
            $this->log->registrar($idUsuario, null, $id ? 'ACTUALIZAR' : 'CREAR', 'asistente_planes', $nuevoId, $antes,
                $this->repo->planPorId($nuevoId));
            return $nuevoId;
        });
    }

    public function eliminarPlan(int $id, int $idUsuario): void
    {
        $this->enTransaccion(function () use ($id, $idUsuario) {
            $antes = $this->repo->planPorId($id);
            if (!$antes) {
                throw new \InvalidArgumentException('El plan no existe.');
            }
            if ($this->repo->empresasConPlan($id) > 0) {
                throw new \InvalidArgumentException('Hay empresas con este plan: cámbielas de plan o desactívelo en lugar de eliminarlo.');
            }
            $this->repo->eliminarPlan($id, $idUsuario);
            $this->log->registrar($idUsuario, null, 'ELIMINAR', 'asistente_planes', $id, $antes, null);
        });
    }

    public function empresas(string $buscar): array
    {
        $filas = $this->repo->empresasConConfig($buscar);
        foreach ($filas as &$f) {
            $s = in_array($f['modo'], ['compartido', 'propio'], true) ? $this->creditos->saldo((int) $f['id_empresa']) : null;
            $f['saldo'] = $s && $s['controlado'] ? $s['saldo'] : null;
            $f['usado_pct'] = $s && $s['controlado'] ? $s['usado_pct'] : null;
        }
        return $filas;
    }

    /** El superadmin asigna modo y plan (decisión 7: plan manual). */
    public function asignarEmpresa(int $idEmpresa, string $modo, ?int $idPlan, int $idUsuario): void
    {
        if (!$this->repo->empresaActiva($idEmpresa)) {
            throw new \InvalidArgumentException('La empresa no está activa.');
        }
        $plan = $idPlan ? $this->repo->planPorId($idPlan) : null;
        $campos = $this->rules->validarAsignacion($modo, $idPlan, $plan);
        $this->enTransaccion(function () use ($idEmpresa, $campos, $idUsuario) {
            $antes = $this->repo->configEmpresa($idEmpresa);
            if ($campos['modo'] !== 'compartido' && ($antes['modo'] ?? '') !== 'compartido') {
                unset($campos['id_plan']);   // no toca el plan de quien no está en compartido
            }
            $this->repo->guardarConfigEmpresa($idEmpresa, $campos, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'ACTUALIZAR', 'asistente_config_empresa', null, $antes,
                $this->repo->configEmpresa($idEmpresa));
        });
    }

    public function agregarCreditos(int $idEmpresa, string $tipo, mixed $creditos, string $nota, int $idUsuario): void
    {
        $n = $this->rules->validarCreditos($creditos);
        $nota = mb_substr(trim($nota), 0, 200);
        if (!$this->repo->empresaActiva($idEmpresa)) {
            throw new \InvalidArgumentException('La empresa no está activa.');
        }
        $id = $tipo === 'paquete'
            ? $this->creditos->agregarPaquete($idEmpresa, $n, $nota !== '' ? $nota : "Paquete de {$n} créditos", $idUsuario)
            : $this->creditos->agregarAjuste($idEmpresa, $n, $nota !== '' ? $nota : "Ajuste de {$n} créditos", $idUsuario);
        $this->log->registrar($idUsuario, $idEmpresa, 'CREAR', 'asistente_creditos_movimientos', $id, null,
            ['tipo' => $tipo === 'paquete' ? 'paquete' : 'ajuste', 'creditos' => $n, 'nota' => $nota]);
    }

    public function consumoGlobal(): array
    {
        return $this->repo->resumenMesPorEmpresa(AsistenteCreditosService::periodo());
    }

    // ── Empresa ─────────────────────────────────────────────────────────────

    public function datosEmpresa(int $idEmpresa): array
    {
        $cfg = $this->repo->configEmpresa($idEmpresa);
        $g = $this->repo->configGlobal() ?? [];
        return [
            'config'         => $cfg ?? ['modo' => 'apagado'],
            'saldo'          => $this->creditos->saldo($idEmpresa),
            'usuarios'       => $this->repo->usuariosDeEmpresa($idEmpresa),
            'consumo'        => $this->repo->consumoPorUsuario($idEmpresa, AsistenteCreditosService::periodo()),
            'acciones'       => $this->repo->ultimasAcciones($idEmpresa, 50),
            'movimientos'    => $this->repo->movimientosEmpresa($idEmpresa, 50),
            'numero_central' => (string) ($g['numero_visible'] ?? ''),
        ];
    }

    public function guardarConfigEmpresa(int $idEmpresa, array $in, int $idUsuario): void
    {
        $this->enTransaccion(function () use ($idEmpresa, $in, $idUsuario) {
            $antes = $this->repo->configEmpresa($idEmpresa);
            $campos = $this->rules->validarConfigEmpresa($in, $antes);
            $activo = $campos['modo'] !== 'apagado';
            $acepta = filter_var($in['acepta_privacidad'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($activo && empty($antes['privacidad_aceptada_at']) && !$acepta) {
                throw new \InvalidArgumentException('Para activar el asistente, lea y acepte el aviso de privacidad.');
            }
            if ($acepta && empty($antes['privacidad_aceptada_at'])) {
                $campos['privacidad_aceptada_at'] = date('Y-m-d H:i:s');
                $campos['privacidad_aceptada_by'] = $idUsuario;
            }
            $this->repo->guardarConfigEmpresa($idEmpresa, $campos, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, $antes ? 'ACTUALIZAR' : 'CREAR', 'asistente_config_empresa', null,
                $antes, $this->repo->configEmpresa($idEmpresa));
        });
    }

    public function habilitarUsuario(int $idEmpresa, int $idUsuarioObjetivo, bool $habilitar, int $idUsuario): void
    {
        if (!$this->repo->usuarioAsignado($idEmpresa, $idUsuarioObjetivo)) {
            throw new \InvalidArgumentException('El usuario no está asignado a esta empresa.');
        }
        $this->enTransaccion(function () use ($idEmpresa, $idUsuarioObjetivo, $habilitar, $idUsuario) {
            $antes = $this->repo->usuarioHabilitado($idEmpresa, $idUsuarioObjetivo);
            if ($antes === $habilitar) {
                return;
            }
            $habilitar
                ? $this->repo->habilitarUsuario($idEmpresa, $idUsuarioObjetivo, $idUsuario)
                : $this->repo->deshabilitarUsuario($idEmpresa, $idUsuarioObjetivo, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, $habilitar ? 'HABILITAR' : 'DESHABILITAR', 'asistente_usuarios_empresa',
                $idUsuarioObjetivo, ['habilitado' => $antes], ['habilitado' => $habilitar]);
        });
    }

    // ── Mi perfil ───────────────────────────────────────────────────────────

    public function datosPerfil(int $idUsuario): array
    {
        $g = $this->repo->configGlobal() ?? [];
        $num = $this->repo->numeroDeUsuario($idUsuario);
        // Modo propio: el usuario escribe al WhatsApp de su empresa (Meta no guarda aquí el número visible).
        $propios = $this->repo->numerosPropiosDelUsuario($idUsuario);
        return [
            'telefono'          => $num && $num['verificado_at'] ? (string) $num['telefono'] : '',
            'verificado_at'     => $num['verificado_at'] ?? null,
            'numero_central'    => (string) ($g['numero_visible'] ?? ''),
            'empresas_central'  => $this->repo->empresasDelUsuario($idUsuario, 'compartido'),
            'empresas_propio'   => $propios,
        ];
    }

    /** @return array{codigo:string, minutos:int} */
    public function generarCodigo(int $idUsuario): array
    {
        $codigo = AsistenteWhatsappService::crear()->generarCodigo($idUsuario);
        return ['codigo' => $codigo, 'minutos' => AsistenteWhatsappRules::MINUTOS_CODIGO];
    }

    public function desvincular(int $idUsuario): void
    {
        $this->enTransaccion(function () use ($idUsuario) {
            $antes = $this->repo->numeroDeUsuario($idUsuario);
            if ($this->repo->desvincular($idUsuario, $idUsuario)) {
                $this->log->registrar($idUsuario, null, 'DESVINCULAR_WHATSAPP', 'asistente_numeros_usuario',
                    (int) ($antes['id'] ?? 0) ?: null, ['telefono' => $antes['telefono'] ?? null], null);
            }
        });
    }

    // ── Utilidades ──────────────────────────────────────────────────────────

    private function sinSecretos(array $g): array
    {
        foreach (['access_token', 'app_secret', 'ia_api_key'] as $s) {
            $g[$s] = !empty($g[$s]) ? '(guardado)' : null;
        }
        return $g;
    }

    private function enTransaccion(callable $fn): mixed
    {
        $db = Database::getConnection();
        $propia = !$db->inTransaction();
        if ($propia) {
            $db->beginTransaction();
        }
        try {
            $r = $fn();
            if ($propia) {
                $db->commit();
            }
            return $r;
        } catch (\Throwable $e) {
            if ($propia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
