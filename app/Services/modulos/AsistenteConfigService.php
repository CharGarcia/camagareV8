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
            'empresa_mismo_numero' => trim((string) ($g['phone_number_id'] ?? '')) !== ''
                ? $this->repo->empresaConNumero(trim((string) $g['phone_number_id'])) : null,
            // Fase 4
            'fase4'               => $this->repo->fase4Disponible(),
            'pista_openai'        => SecretoGuardado::pista(SecretoGuardado::leer($g['openai_api_key'] ?? '')),
            'voz_activa'          => in_array($g['voz_activa'] ?? false, [true, 't', 'true', 1, '1'], true),
            'plantilla_reporte'   => (string) ($g['plantilla_reporte'] ?? ''),
            'plantilla_reporte_idioma' => (string) ($g['plantilla_reporte_idioma'] ?? 'es'),
            'paquetes'            => self::paquetes($g),
            'paquetes_texto'      => implode(', ', array_map(fn($p) => $p['creditos'] . ($p['precio'] !== null ? ':' . number_format((float) $p['precio'], 2, '.', '') : ''), self::paquetes($g))),
        ];
    }

    /** Paquetes que las empresas pueden solicitar. @return list<array{creditos:int, precio:?float}> */
    public static function paquetes(array $g): array
    {
        $l = is_string($g['paquetes'] ?? null) ? json_decode($g['paquetes'], true) : ($g['paquetes'] ?? null);
        if (!is_array($l)) {
            return [];
        }
        $out = [];
        foreach ($l as $p) {
            $c = (int) ($p['creditos'] ?? 0);
            if ($c > 0) {
                $out[] = ['creditos' => $c, 'precio' => isset($p['precio']) && $p['precio'] !== null ? (float) $p['precio'] : null];
            }
        }
        return $out;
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
        // Fase 4: voz (clave de OpenAI), plantilla de los reportes programados y paquetes.
        if ($this->repo->fase4Disponible()) {
            $v = trim((string) ($in['openai_api_key'] ?? ''));
            if ($v !== '') {
                $campos['openai_api_key'] = SecretoGuardado::cifrar($v);
            }
            if (array_key_exists('voz_activa', $in)) {
                $campos['voz_activa'] = filter_var($in['voz_activa'], FILTER_VALIDATE_BOOLEAN);
                $hayClave = $v !== '' || SecretoGuardado::leer(($this->repo->configGlobal() ?? [])['openai_api_key'] ?? '') !== '';
                if ($campos['voz_activa'] && !$hayClave) {
                    throw new \InvalidArgumentException('Para activar las notas de voz, guarde la clave de OpenAI.');
                }
            }
            if (array_key_exists('plantilla_reporte', $in)) {
                $campos += $this->rules->validarPlantilla((string) $in['plantilla_reporte'], (string) ($in['plantilla_reporte_idioma'] ?? 'es'));
            }
        }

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

    public const EMPRESAS_POR_PAGINA = [25, 50, 100];

    /** @return array{filas:array, total:int, pagina:int, paginas:int, por_pagina:int} */
    public function empresas(string $buscar, int $pagina = 1, int $porPagina = 25): array
    {
        $porPagina = in_array($porPagina, self::EMPRESAS_POR_PAGINA, true) ? $porPagina : 25;
        $total = $this->repo->contarEmpresasConConfig($buscar);
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);
        $filas = $this->repo->empresasConConfig($buscar, $porPagina, ($pagina - 1) * $porPagina);
        foreach ($filas as &$f) {
            $s = in_array($f['modo'], ['compartido', 'propio'], true) ? $this->creditos->saldo((int) $f['id_empresa']) : null;
            $f['saldo'] = $s && $s['controlado'] ? $s['saldo'] : null;
            $f['usado_pct'] = $s && $s['controlado'] ? $s['usado_pct'] : null;
        }
        unset($f);
        return ['filas' => $filas, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas, 'por_pagina' => $porPagina];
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
        // El plan nuevo rige desde ya: iguala la bolsa del mes y refresca el aviso del navbar.
        $this->creditos->saldo($idEmpresa);
        AsistenteCreditosService::olvidarAviso($idEmpresa);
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
        $fase4 = $this->repo->fase4Disponible();
        if ($cfg !== null) {
            $cfg['pista_voz'] = SecretoGuardado::pista(SecretoGuardado::leer($cfg['voz_api_key'] ?? ''));
            unset($cfg['voz_api_key']);   // el secreto nunca va a la vista
        }
        return [
            'config'         => $cfg ?? ['modo' => 'apagado'],
            'saldo'          => $this->creditos->saldo($idEmpresa),
            'usuarios'       => $this->repo->usuariosDeEmpresa($idEmpresa),
            'habilitados'    => $this->repo->usuariosHabilitadosCount($idEmpresa),
            'consumo'        => $this->repo->consumoPorUsuario($idEmpresa, AsistenteCreditosService::periodo()),
            'acciones'       => $this->repo->ultimasAcciones($idEmpresa, 50),
            'movimientos'    => $this->repo->movimientosEmpresa($idEmpresa, 50),
            'numero_central' => (string) ($g['numero_visible'] ?? ''),
            // Fase 3: documentos por WhatsApp (series y formas de pago para elegir).
            'fase3'          => $this->repo->fase3Disponible(),
            'cobros'         => $this->repo->cobrosDisponible(),
            'puntos'         => $this->repo->fase3Disponible() ? $this->repo->puntosEmision($idEmpresa) : [],
            'formas_pago'    => $this->repo->fase3Disponible() ? $this->repo->formasPagoSri() : [],
            // Fase 4: notas de voz y paquetes de créditos.
            'fase4'          => $fase4,
            'voz_compartida' => $fase4 && in_array($g['voz_activa'] ?? false, [true, 't', 'true', 1, '1'], true)
                                && SecretoGuardado::leer($g['openai_api_key'] ?? '') !== '',
            'paquetes'       => $fase4 ? self::paquetes($g) : [],
            'solicitudes'    => $fase4 ? $this->repo->solicitudesEmpresa($idEmpresa, 20) : [],
        ];
    }

    public function guardarConfigEmpresa(int $idEmpresa, array $in, int $idUsuario): void
    {
        $this->enTransaccion(function () use ($idEmpresa, $in, $idUsuario) {
            $antes = $this->repo->configEmpresa($idEmpresa);
            $campos = $this->rules->validarConfigEmpresa($in, $antes);
            if ($this->repo->fase3Disponible() && isset($in['forma_pago_factura'])) {
                $campos += $this->rules->validarDocumentosEmpresa($in,
                    array_map('intval', array_column($this->repo->puntosEmision($idEmpresa), 'id')), $this->repo->formasPagoSri(),
                    $this->repo->cobrosDisponible());
            }
            if ($this->repo->fase4Disponible() && $campos['modo'] === 'propio') {
                $clave = trim((string) ($in['voz_api_key'] ?? ''));
                if ($clave !== '') {
                    if (!preg_match('/^sk-[A-Za-z0-9_\-]{20,300}$/', $clave)) {
                        throw new \InvalidArgumentException('La clave de OpenAI empieza con «sk-». Revísela.');
                    }
                    $campos['voz_api_key'] = SecretoGuardado::cifrar($clave);
                } elseif (filter_var($in['voz_quitar'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                    $campos['voz_api_key'] = null;
                }
            }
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
                $antes ? $this->sinSecretos($antes) : null, $this->sinSecretos($this->repo->configEmpresa($idEmpresa) ?? []));
        });
    }

    // ── Paquetes de créditos (fase 4) ───────────────────────────────────────

    /** La empresa (modo compartido) pide un paquete de la lista de CaMaGaRe; una solicitud pendiente a la vez. */
    public function solicitarPaquete(int $idEmpresa, mixed $creditos, string $nota, int $idUsuario): int
    {
        if (!$this->repo->fase4Disponible()) {
            throw new \InvalidArgumentException('Falta instalar la fase 4 del asistente.');
        }
        if (($this->repo->configEmpresa($idEmpresa)['modo'] ?? '') !== 'compartido') {
            throw new \InvalidArgumentException('Los paquetes son para el modo compartido. En modo propio, ajuste su límite en la pestaña General.');
        }
        $n = (int) $creditos;
        $paquete = null;
        foreach (self::paquetes($this->repo->configGlobal() ?? []) as $p) {
            if ($p['creditos'] === $n) {
                $paquete = $p;
            }
        }
        if ($paquete === null) {
            throw new \InvalidArgumentException('Elija un paquete de la lista.');
        }
        $nota = mb_substr(trim($nota), 0, 300);
        return $this->enTransaccion(function () use ($idEmpresa, $paquete, $nota, $idUsuario) {
            $this->repo->bloquearSolicitudes($idEmpresa);
            if ($this->repo->solicitudPendienteEmpresa($idEmpresa)) {
                throw new \InvalidArgumentException('Ya hay una solicitud pendiente. Espere a que CaMaGaRe la atienda o cancélela.');
            }
            $id = $this->repo->crearSolicitudPaquete($idEmpresa, $paquete['creditos'], $paquete['precio'], $nota, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'CREAR', 'asistente_solicitudes_paquete', $id, null,
                ['creditos' => $paquete['creditos'], 'precio' => $paquete['precio'], 'nota' => $nota]);
            return $id;
        });
    }

    public function cancelarSolicitud(int $idEmpresa, int $id, int $idUsuario): void
    {
        $this->enTransaccion(function () use ($idEmpresa, $id, $idUsuario) {
            $s = $this->repo->tomarSolicitud($id, $idEmpresa);
            if (!$s) {
                throw new \InvalidArgumentException('La solicitud ya fue atendida o no existe.');
            }
            $this->repo->cerrarSolicitud($id, 'cancelada', null, null, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'CANCELAR', 'asistente_solicitudes_paquete', $id, ['estado' => 'pendiente'], ['estado' => 'cancelada']);
        });
    }

    public function solicitudesPendientes(): array
    {
        return $this->repo->fase4Disponible() ? $this->repo->solicitudesPendientes() : [];
    }

    /** CaMaGaRe acredita la solicitud: suma el paquete (vence al cerrar el mes siguiente) en la misma transacción. */
    public function acreditarSolicitud(int $id, string $nota, int $idUsuario): void
    {
        $this->enTransaccion(function () use ($id, $nota, $idUsuario) {
            $s = $this->repo->tomarSolicitud($id);
            if (!$s) {
                throw new \InvalidArgumentException('La solicitud ya fue atendida o no existe.');
            }
            $idEmpresa = (int) $s['id_empresa'];
            if (!$this->repo->empresaActiva($idEmpresa)) {
                throw new \InvalidArgumentException('La empresa no está activa.');
            }
            $nota = mb_substr(trim($nota), 0, 200);
            $idMov = $this->creditos->agregarPaquete($idEmpresa, (int) $s['creditos'],
                $nota !== '' ? $nota : 'Paquete de ' . (int) $s['creditos'] . ' créditos (solicitud #' . $id . ')', $idUsuario);
            $this->repo->cerrarSolicitud($id, 'acreditada', $nota, $idMov, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'ACREDITAR', 'asistente_solicitudes_paquete', $id, ['estado' => 'pendiente'],
                ['estado' => 'acreditada', 'creditos' => (int) $s['creditos'], 'id_movimiento' => $idMov, 'nota' => $nota]);
        });
    }

    public function rechazarSolicitud(int $id, string $motivo, int $idUsuario): void
    {
        $motivo = mb_substr(trim($motivo), 0, 300);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Escriba el motivo: la empresa lo verá.');
        }
        $this->enTransaccion(function () use ($id, $motivo, $idUsuario) {
            $s = $this->repo->tomarSolicitud($id);
            if (!$s) {
                throw new \InvalidArgumentException('La solicitud ya fue atendida o no existe.');
            }
            $this->repo->cerrarSolicitud($id, 'rechazada', $motivo, null, $idUsuario);
            $this->log->registrar($idUsuario, (int) $s['id_empresa'], 'RECHAZAR', 'asistente_solicitudes_paquete', $id,
                ['estado' => 'pendiente'], ['estado' => 'rechazada', 'motivo' => $motivo]);
        });
    }

    /** Lista de paquetes que ofrece CaMaGaRe (texto «50:5.00, 100:9.00»). */
    public function guardarPaquetes(string $texto, int $idUsuario): void
    {
        if (!$this->repo->fase4Disponible()) {
            throw new \InvalidArgumentException('Falta aplicar database/2026-12-16_asistente_whatsapp_fase4.sql.');
        }
        $lista = $this->rules->validarPaquetes($texto);
        $this->enTransaccion(function () use ($lista, $idUsuario) {
            $antes = self::paquetes($this->repo->configGlobal() ?? []);
            $this->repo->guardarConfigGlobal(['paquetes' => json_encode($lista)], $idUsuario);
            $this->log->registrar($idUsuario, null, 'ACTUALIZAR', 'asistente_config_global', 1, ['paquetes' => $antes], ['paquetes' => $lista]);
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
            // Asistente activo en la empresa, pero el usuario aún no está habilitado.
            'empresas_pendientes' => $this->repo->empresasSinHabilitar($idUsuario),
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
        foreach (['access_token', 'app_secret', 'ia_api_key', 'openai_api_key', 'voz_api_key'] as $s) {
            if (!array_key_exists($s, $g)) {
                continue;
            }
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
