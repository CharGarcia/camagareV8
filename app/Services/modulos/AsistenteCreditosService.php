<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\Cache;
use App\repositories\modulos\AsistenteWhatsappRepository;

/**
 * Créditos del asistente por WhatsApp (docs/diseno/asistente-whatsapp.md §8).
 *
 * Contabilidad por bolsas: el plan del mes, cada paquete y cada ajuste son una
 * bolsa con vencimiento; los consumos y devoluciones apuntan a su bolsa. Se
 * consume primero la que vence antes. Todo bajo el candado de créditos de la
 * empresa (§8 de CLAUDE.md), en su propia transacción.
 *
 *  - Plan: se crea la bolsa del mes la primera vez que se usa en ese mes y vence
 *    ese mismo mes (no se acumula). Si cambia el plan (o sus créditos, o el límite propio),
 *    la bolsa del mes toma el valor nuevo y conserva lo ya consumido.
 *  - Paquete: vence al cerrar el mes siguiente a la compra (decisión 8).
 *  - Ajuste: bolsa de cortesía/corrección del superadmin, vence este mes.
 *  - Modo propio: solo controla si la empresa fijó un límite; sin límite no hay saldo.
 *  - Ámbito: Estados Financieros puede llevar su propio saldo ('eeff'), separado del de
 *    WhatsApp ('asistente'); cuál se usa lo decide AjustesEeffIaEmpresaService::fuente().
 */
class AsistenteCreditosService
{
    /** Créditos por acción (punto de partida aprobado, §8). */
    public const CONSULTA = 1;
    public const REPORTE = 2;
    public const DOCUMENTO = 3;
    public const ADJUNTO = 2;

    /** Saldos separados de una empresa: el del Asistente WhatsApp y el propio de Estados Financieros. */
    public const AMBITO_ASISTENTE = 'asistente';
    public const AMBITO_EEFF = 'eeff';

    public function __construct(private AsistenteWhatsappRepository $repo, private string $ambito = self::AMBITO_ASISTENTE) {}

    /** Modo y plan que rigen este saldo, según el ámbito. */
    private function config(int $idEmpresa): ?array
    {
        if ($this->ambito !== self::AMBITO_EEFF) {
            return $this->repo->configEmpresa($idEmpresa);
        }
        $c = $this->repo->configEeffEmpresa($idEmpresa);
        return $c === null ? null : ['modo' => $c['ia_origen'] === 'compartido' ? 'compartido' : 'propio'] + $c;
    }

    public static function crear(): self
    {
        return new self(new AsistenteWhatsappRepository());
    }

    public static function periodo(?\DateTimeInterface $fecha = null): string
    {
        return ($fecha ?? new \DateTimeImmutable())->format('Y-m');
    }

    public static function periodoSiguiente(string $periodo): string
    {
        return (new \DateTimeImmutable($periodo . '-01'))->modify('+1 month')->format('Y-m');
    }

    /** ¿Esta configuración tiene saldo que controlar? */
    public static function controlado(?array $config): bool
    {
        $modo = (string) ($config['modo'] ?? 'apagado');
        return $modo === 'compartido' || ($modo === 'propio' && ($config['limite_creditos_propio'] ?? null) !== null);
    }

    /** Créditos que da el mes según el modo (plan en compartido, límite en propio). */
    public static function creditosDelMes(?array $config): int
    {
        $modo = (string) ($config['modo'] ?? 'apagado');
        if ($modo === 'compartido') {
            return (int) ($config['plan_creditos'] ?? 0);
        }
        if ($modo === 'propio' && ($config['limite_creditos_propio'] ?? null) !== null) {
            return (int) $config['limite_creditos_propio'];
        }
        return 0;
    }

    /**
     * @return array{controlado:bool, saldo:?int, total:?int, usado_pct:?int, bolsas:array}
     */
    public function saldo(int $idEmpresa): array
    {
        $config = $this->config($idEmpresa);
        if (!self::controlado($config)) {
            return ['controlado' => false, 'saldo' => null, 'total' => null, 'usado_pct' => null, 'bolsas' => []];
        }
        $periodo = self::periodo();
        $bolsas = $this->enTransaccion(function () use ($idEmpresa, $config, $periodo) {
            $this->repo->bloquearCreditos($idEmpresa);
            $this->asegurarPlan($idEmpresa, $config, $periodo);
            return $this->repo->bolsasVigentes($idEmpresa, $periodo, $this->ambito);
        });
        $saldo = (int) array_sum(array_map(fn($b) => max(0, (int) $b['saldo']), $bolsas));
        $total = (int) array_sum(array_map(fn($b) => (int) $b['creditos'], $bolsas));
        return [
            'controlado' => true,
            'saldo'      => $saldo,
            'total'      => $total,
            'usado_pct'  => $total > 0 ? (int) round(100 * ($total - $saldo) / $total) : 100,
            'bolsas'     => $bolsas,
        ];
    }

    /**
     * Reserva $creditos para una acción. Sin control de saldo devuelve true sin escribir.
     * Devuelve false si no alcanza (no reserva nada).
     */
    public function reservar(int $idEmpresa, int $creditos, int $idAccion): bool
    {
        $config = $this->config($idEmpresa);
        if ($creditos <= 0 || !self::controlado($config)) {
            return true;
        }
        $periodo = self::periodo();
        return $this->enTransaccion(function () use ($idEmpresa, $config, $periodo, $creditos, $idAccion) {
            $this->repo->bloquearCreditos($idEmpresa);
            $this->asegurarPlan($idEmpresa, $config, $periodo);
            $bolsas = array_values(array_filter($this->repo->bolsasVigentes($idEmpresa, $periodo, $this->ambito), fn($b) => (int) $b['saldo'] > 0));
            if (array_sum(array_map(fn($b) => (int) $b['saldo'], $bolsas)) < $creditos) {
                return false;
            }
            $falta = $creditos;
            foreach ($bolsas as $b) {
                $toma = min($falta, (int) $b['saldo']);
                $this->repo->movimiento($idEmpresa, 'consumo', -$toma, $periodo, null, (int) $b['id'], $idAccion, null, null, $this->ambito);
                $falta -= $toma;
                if ($falta === 0) {
                    break;
                }
            }
            return true;
        });
    }

    /** Devuelve todo lo reservado por una acción (falló o no se usó). */
    public function devolver(int $idAccion, ?int $soloCreditos = null): int
    {
        $consumos = $this->repo->consumosDeAccion($idAccion);
        if (!$consumos) {
            return 0;
        }
        $idEmpresa = (int) $consumos[0]['id_empresa'];
        $periodo = self::periodo();
        return $this->enTransaccion(function () use ($idEmpresa, $idAccion, $periodo, $soloCreditos) {
            $this->repo->bloquearCreditos($idEmpresa);
            $devuelto = 0;
            foreach ($this->repo->consumosDeAccion($idAccion) as $c) {
                $monto = -(int) $c['neto'];
                if ($soloCreditos !== null) {
                    $monto = min($monto, $soloCreditos - $devuelto);
                }
                if ($monto <= 0) {
                    break;
                }
                $this->repo->movimiento($idEmpresa, 'devolucion', $monto, $periodo, null, (int) $c['id_bolsa'], $idAccion, null, null, $this->ambito);
                $devuelto += $monto;
            }
            return $devuelto;
        });
    }

    /** Paquete extra: vence al cerrar el mes siguiente a la compra. */
    public function agregarPaquete(int $idEmpresa, int $creditos, string $nota, int $idUsuario): int
    {
        self::olvidarAviso($idEmpresa);
        $periodo = self::periodo();
        return $this->enTransaccion(function () use ($idEmpresa, $creditos, $nota, $idUsuario, $periodo) {
            $this->repo->bloquearCreditos($idEmpresa);
            return $this->repo->movimiento($idEmpresa, 'paquete', $creditos, $periodo, self::periodoSiguiente($periodo), null, null, $nota, $idUsuario, $this->ambito);
        });
    }

    /** Ajuste del superadmin (cortesía o corrección): vence este mes. */
    public function agregarAjuste(int $idEmpresa, int $creditos, string $nota, int $idUsuario): int
    {
        self::olvidarAviso($idEmpresa);
        $periodo = self::periodo();
        return $this->enTransaccion(function () use ($idEmpresa, $creditos, $nota, $idUsuario, $periodo) {
            $this->repo->bloquearCreditos($idEmpresa);
            return $this->repo->movimiento($idEmpresa, 'ajuste', $creditos, $periodo, $periodo, null, null, $nota, $idUsuario, $this->ambito);
        });
    }

    /** Crea la bolsa del plan del mes o la iguala al plan vigente. Llamar con el candado tomado. */
    private function asegurarPlan(int $idEmpresa, ?array $config, string $periodo): void
    {
        if (!self::controlado($config)) {
            return;
        }
        $bolsa = $this->repo->bolsaPlan($idEmpresa, $periodo, $this->ambito);
        if ($bolsa && (int) $bolsa['creditos'] === self::creditosDelMes($config)) {
            return;
        }
        if ($bolsa) {
            // Se relee ya con el candado: la configuración recibida pudo leerse antes del cambio.
            $config = $this->config($idEmpresa);
            $sinPlan = ($config['modo'] ?? '') === 'compartido' && ($config['plan_creditos'] ?? null) === null;
            if (!self::controlado($config) || $sinPlan || (int) $bolsa['creditos'] === self::creditosDelMes($config)) {
                return;
            }
        }
        $creditos = self::creditosDelMes($config);
        $nota = ($config['modo'] ?? '') === 'compartido' ? 'Plan ' . ($config['plan_nombre'] ?? '') : 'Límite propio';
        if ($bolsa) {
            $this->repo->actualizarBolsaPlan((int) $bolsa['id'], $idEmpresa, $creditos, $nota . ' (antes ' . (int) $bolsa['creditos'] . ' créditos)');
        } else {
            $this->repo->movimiento($idEmpresa, 'plan', $creditos, $periodo, $periodo, null, null, $nota, null, $this->ambito);
        }
        self::olvidarAviso($idEmpresa);
    }

    /** El aviso del navbar guarda el saldo 60 s: se descarta cuando cambian los créditos asignados. */
    public static function olvidarAviso(int $idEmpresa): void
    {
        Cache::delete('cmg_asistente_saldo_' . $idEmpresa);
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
