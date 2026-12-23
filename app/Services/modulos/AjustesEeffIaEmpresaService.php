<?php
/**
 * Qué IA usa cada empresa en el Asistente IA de Estados Financieros y con qué saldo.
 * La asigna el nivel 3 en /config/asistente-ajustes-eeff → Empresas
 * (tabla eeff_asistente_config_empresa; sin fila = 'asistente', igual que su Asistente WhatsApp).
 */

declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\repositories\modulos\AsistenteWhatsappRepository;
use App\Rules\modulos\AjustesEeffRules;
use App\Rules\modulos\AsistenteWhatsappRules;
use App\Services\LogSistemaService;

class AjustesEeffIaEmpresaService
{
    public function __construct(
        private AsistenteWhatsappRepository $repo,
        private LogSistemaService $log,
    ) {
    }

    public static function crear(): self
    {
        return new self(new AsistenteWhatsappRepository(), new LogSistemaService());
    }

    public function disponible(): bool
    {
        return $this->repo->eeffEmpresasDisponible();
    }

    /** @return array{modo:string, ambito:string} modo compartido|propio y saldo del que se descuenta */
    public function fuente(int $idEmpresa): array
    {
        return self::resolver(
            (string) ($this->repo->configEeffEmpresa($idEmpresa)['ia_origen'] ?? 'asistente'),
            (string) ($this->repo->configEmpresa($idEmpresa)['modo'] ?? 'apagado')
        );
    }

    /**
     * Regla única. Solo hay un saldo aparte ('eeff') cuando lo asignado difiere del modo de
     * WhatsApp; si coinciden se usa el del Asistente WhatsApp (mismo plan, o el límite propio).
     */
    public static function resolver(string $origen, string $modoWhatsapp): array
    {
        $whatsapp = $modoWhatsapp === 'compartido' ? 'compartido' : 'propio';
        $modo = $origen === 'asistente' ? $whatsapp : $origen;
        return ['modo' => $modo,
            'ambito' => $modo === $whatsapp ? AsistenteCreditosService::AMBITO_ASISTENTE : AsistenteCreditosService::AMBITO_EEFF];
    }

    /** @return array{empresas:array, total:int, pagina:int, paginas:int, por_pagina:int} */
    public function empresas(string $buscar, int $pagina = 1, int $porPagina = 25): array
    {
        $porPagina = in_array($porPagina, AsistenteConfigService::EMPRESAS_POR_PAGINA, true) ? $porPagina : 25;
        $total = $this->repo->contarEmpresasConConfig($buscar);
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);
        $filas = $this->repo->empresasEeff($buscar, $porPagina, ($pagina - 1) * $porPagina);
        foreach ($filas as &$f) {
            $fuente = self::resolver((string) $f['ia_origen'], (string) $f['modo_whatsapp']);
            $f += $fuente;
            $s = $fuente['modo'] === 'compartido' ? $this->creditos($fuente['ambito'])->saldo((int) $f['id_empresa']) : null;
            $f['saldo'] = $s['saldo'] ?? null;
            $f['usado_pct'] = $s['usado_pct'] ?? null;
        }
        unset($f);
        return ['empresas' => $filas, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas, 'por_pagina' => $porPagina];
    }

    public function asignar(int $idEmpresa, string $origen, ?int $idPlan, int $idUsuario): void
    {
        $this->validarEmpresa($idEmpresa);
        $d = AjustesEeffRules::asignacionIa($origen, $idPlan ? $this->repo->planPorId($idPlan) : null,
            ($this->repo->configEmpresa($idEmpresa)['modo'] ?? '') === 'compartido');
        $this->enTransaccion(function () use ($idEmpresa, $d, $idUsuario): void {
            // Mismo candado que los créditos: el plan no cambia en medio de una reserva.
            $this->repo->bloquearCreditos($idEmpresa);
            $antes = $this->repo->configEeffEmpresa($idEmpresa);
            $this->repo->guardarConfigEeffEmpresa($idEmpresa, $d['ia_origen'], $d['id_plan'], $idUsuario);
            $despues = $this->repo->configEeffEmpresa($idEmpresa);
            $this->log->registrar($idUsuario, $idEmpresa, $antes ? 'ACTUALIZAR' : 'CREAR', 'eeff_asistente_config_empresa',
                (int) $despues['id'], $antes, $despues);
        });
    }

    /** Paquete o cortesía, al saldo que la empresa usa en Estados Financieros. */
    public function agregarCreditos(int $idEmpresa, string $tipo, mixed $creditos, string $nota, int $idUsuario): void
    {
        $this->validarEmpresa($idEmpresa);
        $n = (new AsistenteWhatsappRules())->validarCreditos($creditos);
        if (!in_array($tipo, ['paquete', 'ajuste'], true)) {
            throw new \InvalidArgumentException('Elija si es un paquete o una cortesía.');
        }
        $fuente = $this->fuente($idEmpresa);
        if ($fuente['modo'] !== 'compartido') {
            throw new \InvalidArgumentException('Esta empresa usa su propia IA: primero asígnele los créditos de CaMaGaRe.');
        }
        $nota = mb_substr(trim($nota), 0, 200);
        $this->enTransaccion(function () use ($idEmpresa, $tipo, $n, $nota, $idUsuario, $fuente): void {
            $cr = $this->creditos($fuente['ambito']);
            $id = $tipo === 'paquete'
                ? $cr->agregarPaquete($idEmpresa, $n, $nota !== '' ? $nota : "Paquete de {$n} créditos", $idUsuario)
                : $cr->agregarAjuste($idEmpresa, $n, $nota !== '' ? $nota : "Ajuste de {$n} créditos", $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'CREAR', 'asistente_creditos_movimientos', $id, null,
                ['tipo' => $tipo, 'creditos' => $n, 'nota' => $nota, 'ambito' => $fuente['ambito']]);
        });
    }

    public function planesActivos(): array
    {
        return $this->repo->planes(true);
    }

    /** Gasto del mes en USD con la IA de CaMaGaRe en Estados Financieros. */
    public function costoMes(): float
    {
        return $this->repo->costoEeffMes(AsistenteCreditosService::periodo());
    }

    private function creditos(string $ambito): AsistenteCreditosService
    {
        return new AsistenteCreditosService($this->repo, $ambito);
    }

    private function validarEmpresa(int $idEmpresa): void
    {
        if (!$this->repo->empresaActiva($idEmpresa)) {
            throw new \InvalidArgumentException('La empresa no está activa.');
        }
    }

    private function enTransaccion(callable $fn): void
    {
        $db = Database::getConnection();
        $propia = !$db->inTransaction();
        if ($propia) {
            $db->beginTransaction();
        }
        try {
            $fn();
            if ($propia) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($propia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
