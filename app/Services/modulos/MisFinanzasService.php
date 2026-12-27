<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\MisFinanzasRepository;
use App\Rules\modulos\MisFinanzasRules;
use App\Services\ContadoresNavbarService;
use App\Services\GuardadoUnicoService;
use App\Services\LogSistemaService;
use App\Services\modulos\MisFinanzasCalculo as Calc;

/**
 * Mis Finanzas: finanzas personales de cada usuario.
 *
 * - Todo se pide por $idUsuario (el de la sesión). Ningún nivel ve los datos de otra persona.
 * - La auditoría registra la acción y el id, nunca montos ni descripciones: log_sistema lo consulta
 *   el superadministrador.
 * - La situación se calcula al pedirla; no se guarda ningún total. Por eso anotar algo con fecha
 *   pasada la corrige sola.
 */
class MisFinanzasService
{
    /** Meses completos que se promedian. */
    private const MESES_BASE = 6;

    public function __construct(
        private MisFinanzasRepository $repo,
        private MisFinanzasRules $rules,
        private LogSistemaService $log,
        private GuardadoUnicoService $unico,
        private MisFinanzasEnlacesService $enlaces,
        private string $hoy
    ) {
    }

    /** @param string|null $hoy 'Y-m-d'; solo lo fijan las pruebas */
    public static function crear(?string $hoy = null): self
    {
        $hoy ??= date('Y-m-d');
        return new self(new MisFinanzasRepository(), new MisFinanzasRules(), new LogSistemaService(), new GuardadoUnicoService(), MisFinanzasEnlacesService::crear($hoy), $hoy);
    }

    public function disponible(): bool
    {
        return $this->repo->disponible();
    }

    private function periodoActual(): string
    {
        return substr($this->hoy, 0, 7);
    }

    /** Transacción + candado por persona + auditoría sin datos privados. $fn devuelve [accion, tabla, id]. */
    private function escribir(int $idUsuario, callable $fn): int
    {
        $this->repo->beginTransaction();
        try {
            $this->repo->bloquear($idUsuario);
            [$accion, $tabla, $id] = $fn();
            if ($accion !== null) {
                $this->log->registrar($idUsuario, null, $accion, $tabla, $id);
            }
            $this->repo->commit();
            ContadoresNavbarService::invalidarMisFinanzas($idUsuario);
            return $id;
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Igual que escribir(), pero un reintento con la misma clave devuelve lo ya creado (CLAUDE.md §8). */
    private function crearUnaVez(int $idUsuario, int $idEmpresa, string $token, string $que, callable $fn): int
    {
        return $this->escribir($idUsuario, function () use ($idUsuario, $idEmpresa, $token, $que, $fn): array {
            $modulo = 'mis_finanzas_' . $que;
            if ($previo = $this->unico->previo($token, $idEmpresa, $modulo)) {
                return [null, '', $previo['id_registro']];
            }
            $r = $fn();
            $this->unico->registrar($token, $idEmpresa, $modulo, $r[2], null, $idUsuario);
            return $r;
        });
    }

    private static function noExiste(): never
    {
        throw new \InvalidArgumentException('No se encontró el registro. Actualice la página.');
    }

    // ─── Catálogos ─────────────────────────────────────────────────────────

    public function categorias(int $idUsuario): array
    {
        return $this->repo->categorias($idUsuario);
    }

    public function crearCategoria(int $idUsuario, array $d): int
    {
        $tipo   = $this->rules->opcion($d['tipo'] ?? '', ['ingreso' => 1, 'gasto' => 1], 'Indique si es de ingreso o de gasto.');
        $nombre = $this->rules->nombre($d['nombre'] ?? '', 60);
        $clase  = $tipo === 'gasto' ? $this->rules->opcion($d['clase'] ?? '', MisFinanzasRules::CLASES, 'Indique si es un gasto que se puede bajar.') : null;
        return $this->escribir($idUsuario, function () use ($idUsuario, $tipo, $nombre, $clase): array {
            // Ya existe con ese nombre (general o propia): se usa esa.
            if ($c = $this->repo->categoriaPorNombre($tipo, $nombre, $idUsuario)) {
                if ($c['oculta']) {
                    $this->repo->guardarCategoria($idUsuario, $c, $c['nombre'], $c['clase'], false);
                    return ['ACTUALIZAR', 'mf_categorias', (int) $c['id']];
                }
                return [null, '', (int) $c['id']];
            }
            return ['CREAR', 'mf_categorias', $this->repo->crearCategoria($idUsuario, ['tipo' => $tipo, 'clase' => $clase, 'nombre' => $nombre, 'icono' => 'bi-tag'])];
        });
    }

    public function conCategorias(): bool
    {
        return $this->repo->conCategorias();
    }

    /** Personaliza varias opciones a la vez: nombre (vacío = el original), clase y si se ofrece al registrar. */
    public function personalizarCategorias(int $idUsuario, mixed $cambios): void
    {
        $cambios = is_array($cambios) ? $cambios : json_decode((string) $cambios, true);
        if (!is_array($cambios) || !$cambios) {
            throw new \InvalidArgumentException('No hay cambios que guardar.');
        }
        $this->escribir($idUsuario, function () use ($idUsuario, $cambios): array {
            $cats = array_column($this->repo->categorias($idUsuario), null, 'id');
            $tocadas = [];
            foreach ($cambios as $x) {
                $id = (int) ($x['id'] ?? 0);
                $c = $cats[$id] ?? self::noExiste();
                $n = trim((string) ($x['nombre'] ?? ''));
                $cats[$id]['nombre'] = $n === '' && !$c['propia'] ? $c['original'] : $this->rules->nombre($n, 60);
                $cats[$id]['clase']  = $c['tipo'] === 'gasto' ? $this->rules->opcion($x['clase'] ?? '', MisFinanzasRules::CLASES, 'Indique si es un gasto que se puede bajar.') : null;
                $cats[$id]['oculta'] = !empty($x['oculta']);
                $tocadas[$id] = true;
            }
            $nombres = $visibles = [];
            foreach ($cats as $c) {
                $k = $c['tipo'] . '|' . mb_strtolower($c['nombre']);
                if (isset($nombres[$k])) {
                    throw new \InvalidArgumentException('Hay dos opciones con el nombre «' . $c['nombre'] . '»' . ($c['oculta'] || $nombres[$k] ? ' (una está escondida)' : '') . '. Cambie una.');
                }
                $nombres[$k] = (bool) $c['oculta'];
                $visibles[$c['tipo']] = ($visibles[$c['tipo']] ?? 0) + ($c['oculta'] ? 0 : 1);
            }
            if (in_array(0, $visibles, true)) {
                throw new \InvalidArgumentException('Deje al menos una opción de gastos y una de ingresos.');
            }
            foreach (array_keys($tocadas) as $id) {
                $this->repo->guardarCategoria($idUsuario, $cats[$id], $cats[$id]['nombre'], $cats[$id]['clase'], $cats[$id]['oculta']);
            }
            return ['ACTUALIZAR', 'mf_categorias', (int) array_key_first($tocadas)];
        });
    }

    public function conCuentas(): bool
    {
        return $this->repo->conCuentas();
    }

    /**
     * Guarda todas sus cuentas con el saldo de hoy; la que no viene se quita. Todas quedan al mismo día para saber
     * qué movimientos ya están en esos saldos.
     *
     * @return float|null cuánto más (o menos) tiene de lo que se esperaba según lo anotado; null si no se puede comparar
     */
    public function guardarCuentas(int $idUsuario, int $idEmpresa, array $d, bool $puedeQuitar): ?float
    {
        $lista = json_decode((string) ($d['cuentas'] ?? ''), true);
        if (!is_array($lista) || count($lista) > 20) {
            throw new \InvalidArgumentException('Revise sus cuentas: puede tener hasta 20.');
        }
        $nuevas = [];
        foreach ($lista as $c) {
            $c = is_array($c) ? $c : [];
            $nuevas[] = ['id' => (int) ($c['id'] ?? 0), 'nombre' => $this->rules->nombre($c['nombre'] ?? '', 60),
                'uso' => $this->rules->opcion($c['uso'] ?? '', MisFinanzasRules::USOS_CUENTA, 'Indique para qué usa cada cuenta.'),
                'saldo' => $this->rules->monto($c['saldo'] ?? null, 'cuánto tiene', true)];
        }
        $this->repo->usarEnlazados($this->enlaces->sqlMovimientos($idUsuario));
        $diferencia = null;
        $this->crearUnaVez($idUsuario, $idEmpresa, (string) ($d['token_guardado'] ?? ''), 'cuentas', function () use ($idUsuario, $nuevas, $puedeQuitar, &$diferencia): array {
            $antes = array_column($this->repo->cuentas($idUsuario), null, 'id');
            if (!$antes && !$nuevas) {
                throw new \InvalidArgumentException('Agregue al menos una cuenta.');
            }
            $diarias = static fn (array $l): array => array_values(array_filter($l, static fn (array $c): bool => $c['uso'] === 'diario'));
            $a = $diarias($antes);
            $n = $diarias($nuevas);
            $ids = static function (array $l): array { $i = array_map('intval', array_column($l, 'id')); sort($i); return $i; };
            if ($a && $ids($a) === $ids($n)) {
                $diferencia = round(array_sum(array_column($n, 'saldo')) - array_sum(array_column($a, 'saldo')) - $this->repo->movidoDesde($idUsuario, $a[0]['fecha'], (int) $a[0]['ultimo_mov']), 2);
            }
            $hoy = ['fecha' => $this->hoy, 'ultimo_mov' => $this->repo->ultimoMovimiento($idUsuario)];
            $id = 0;
            foreach ($nuevas as $c) {
                $datos = ['nombre' => $c['nombre'], 'uso' => $c['uso'], 'saldo' => $c['saldo']] + $hoy;
                if ($c['id'] <= 0) {
                    $id = $this->repo->crearCuenta($idUsuario, $datos);
                    continue;
                }
                isset($antes[$c['id']]) || self::noExiste();
                unset($antes[$c['id']]);
                $this->repo->actualizarCuenta($id = $c['id'], $idUsuario, $datos);
            }
            if ($antes && !$puedeQuitar) {
                throw new \InvalidArgumentException('No tiene permiso para eliminar cuentas.');
            }
            foreach (array_keys($antes) as $quitar) {
                $this->repo->eliminarCuenta($id = (int) $quitar, $idUsuario);
                $this->log->registrar($idUsuario, null, 'ELIMINAR', 'mf_cuentas', $id);
            }
            return ['ACTUALIZAR', 'mf_cuentas', $id];
        });
        return $diferencia;
    }

    /** Lo que se acaba de anotar ya estaba en los saldos: no se descuenta otra vez. */
    private function yaEstaEnSaldos(int $idUsuario): void
    {
        foreach ($this->repo->cuentas($idUsuario) as $c) {
            if ($c['fecha'] === $this->hoy) {
                $this->repo->actualizarCuenta((int) $c['id'], $idUsuario, ['ultimo_mov' => $this->repo->ultimoMovimiento($idUsuario)]);
            }
        }
    }

    /** Sus cuentas y con cuánto cuenta hoy: el saldo que dijo, más lo que anotó después. null = no ha dicho ninguna. */
    private function dinero(int $idUsuario, array $cuentas): ?array
    {
        $diarias = array_values(array_filter($cuentas, static fn (array $c): bool => $c['uso'] === 'diario'));
        if (!$cuentas) {
            return null;
        }
        $fecha = min(array_column($cuentas, 'fecha'));
        $r = ['lista' => array_map(static fn (array $c): array => ['id' => (int) $c['id'], 'nombre' => $c['nombre'], 'uso' => $c['uso'], 'saldo' => (float) $c['saldo']], $cuentas),
            'fecha' => $fecha, 'dias' => (int) round((strtotime($this->hoy) - strtotime($fecha)) / 86400), 'disponible' => null, 'movido' => 0.0];
        if ($diarias) {
            $r['movido'] = round($this->repo->movidoDesde($idUsuario, $diarias[0]['fecha'], (int) $diarias[0]['ultimo_mov']), 2);
            $r['disponible'] = round(array_sum(array_column($diarias, 'saldo')) + $r['movido'], 2);
        }
        return $r;
    }

    /** Lo que falta recibir y pagar este mes, en dinero: lo que se paga con tarjeta no sale de sus cuentas. */
    private function porMover(array $pend, array $recordar): array
    {
        $P = $this->periodoActual();
        $fin = Calc::fechaEn($P, 31);
        $e = [];
        foreach ($pend as $x) {
            if ($x['periodo'] === $P && empty($x['tarjeta'])) {
                // Un ingreso que ya debía llegar no es seguro: se espera para fin de mes. Lo vencido por pagar sale hoy.
                $e[] = $x['tipo'] === 'ingreso' ? ['fecha' => $x['vencido'] ? $fin : $x['fecha'], 'monto' => $x['monto']] : ['fecha' => max($this->hoy, $x['fecha']), 'monto' => -$x['monto']];
            }
        }
        foreach ($recordar as $x) {
            if ($x['tipo'] === 'pagar' && $x['monto'] !== null && substr($x['fecha'], 0, 7) <= $P) {
                $e[] = ['fecha' => max($this->hoy, $x['fecha']), 'monto' => -$x['monto']];
            }
        }
        return $e;
    }

    /** Día a día por 30 días: cuándo se quedaría corto y cuánto puede gastar sin problema. */
    private function cajaDias(float $disponible, array $eventos, array $mes, array $filasSiguiente): array
    {
        $P = $this->periodoActual();
        $S = Calc::sumarMeses($P, 1);
        $hasta = date('Y-m-d', strtotime($this->hoy . ' +30 days'));
        $quedan = (int) date('t', strtotime($this->hoy)) - (int) substr($this->hoy, 8, 2) + 1;
        $dias = (int) date('t', strtotime($S . '-01'));
        $diario = [$P => ['desde' => $this->hoy, 'ingreso' => $mes['ingresos_estimado'] / $quedan, 'gasto' => $mes['salidas_estimado'] / $quedan], $S => ['desde' => $S . '-01', 'ingreso' => 0.0, 'gasto' => 0.0]];
        foreach ($filasSiguiente as $x) {
            $entra = $x['tipo'] === 'ingreso';
            if ($x['que'] === 'aprox') {
                $diario[$S][$entra ? 'ingreso' : 'gasto'] += $x['monto'] / $dias;
            } else {
                $eventos[] = ['fecha' => $x['fecha'], 'monto' => $entra ? $x['monto'] : -$x['monto']];
            }
        }
        return Calc::caja($disponible, $this->hoy, $hasta, $eventos, $diario) + ['hasta' => $hasta];
    }

    public function guardarReserva(int $idUsuario, mixed $valor): void
    {
        $v = trim((string) $valor) === '' ? null : $this->rules->monto($valor, 'sus ahorros', true);
        $this->escribir($idUsuario, fn (): array => ['ACTUALIZAR', 'mf_perfil', $this->repo->guardarReserva($idUsuario, $v)]);
    }

    // ─── Movimientos ───────────────────────────────────────────────────────

    public function listado(int $idUsuario, string $buscar, string $mes, string $tipo, array $orden, int $pagina, int $porPagina): array
    {
        $mes  = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes) ? $mes : '';
        $tipo = in_array($tipo, ['ingreso', 'gasto', 'pago'], true) ? $tipo : '';
        $this->repo->usarEnlazados($this->enlaces->sqlMovimientos($idUsuario));
        return $this->repo->listado($idUsuario, $buscar, $mes, $tipo, $orden, $pagina, $porPagina);
    }

    /** Un mes futuro de «Mi mes», línea por línea. */
    public function mesFuturo(int $idUsuario, mixed $periodo): array
    {
        return $this->situacion($idUsuario, $this->periodoFuturo($periodo))['detalle'];
    }

    private function periodoFuturo(mixed $v): string
    {
        $p = $this->rules->periodo($v, Calc::sumarMeses($this->periodoActual(), self::MESES_PROXIMOS));
        return $p > $this->periodoActual() ? $p : throw new \InvalidArgumentException('Revise el mes.');
    }

    /** Todo lo registrado en el mes actual, también lo enlazado y los «este mes no», por fecha. */
    public function registradoDelMes(int $idUsuario): array
    {
        return $this->listado($idUsuario, '', $this->periodoActual(), '', [['col' => 'fecha', 'dir' => 'ASC']], 1, 0)['rows'];
    }

    public function meses(int $idUsuario): array
    {
        $this->repo->usarEnlazados($this->enlaces->sqlMovimientos($idUsuario));
        return $this->repo->meses($idUsuario);
    }

    private function tarjetaPropia(mixed $id, int $idUsuario): ?int
    {
        $id = (int) $id;
        if ($id <= 0) {
            return null;
        }
        $t = $this->repo->deuda($id, $idUsuario);
        if (!$t || $t['tipo'] !== 'tarjeta') {
            throw new \InvalidArgumentException('Elija una de sus tarjetas.');
        }
        return $id;
    }

    /**
     * Crea o modifica un ingreso o un gasto. Con «repetir» queda además como fijo de cada mes («quincena»: dos fijos, uno por pago). Con
     * «id_recordatorio» (y su fecha) registra lo que recordaba y lo deja hecho, todo junto.
     */
    public function guardarMovimiento(int $idUsuario, int $idEmpresa, array $d): int
    {
        $id    = (int) ($d['id'] ?? 0);
        $tipo  = $this->rules->opcion($d['tipo'] ?? '', ['ingreso' => 1, 'gasto' => 1], 'Indique si es un ingreso o un gasto.');
        $monto = $this->rules->monto($d['monto'] ?? null);
        $repetir = !empty($d['repetir']);
        // Solo algo nuevo que se repite puede empezar en el futuro: se programa y no se registra como ocurrido.
        $fecha = $repetir && $id === 0 && (int) ($d['id_recordatorio'] ?? 0) === 0
            ? $this->rules->fechaPrimera($d['fecha'] ?? '', $this->hoy)
            : $this->rules->fechaOcurrida($d['fecha'] ?? '', $this->hoy);
        $desc  = $this->rules->texto($d['descripcion'] ?? null, 200);

        $guardar = function () use ($id, $idUsuario, $tipo, $monto, $fecha, $desc, $repetir, $d): array {
            $cat = $this->repo->categoria((int) ($d['id_categoria'] ?? 0), $idUsuario);
            if (!$cat || $cat['tipo'] !== $tipo) {
                throw new \InvalidArgumentException($tipo === 'ingreso' ? 'Elija de dónde viene el ingreso.' : 'Elija en qué lo gastó.');
            }
            $antes = null;
            if ($id > 0) {
                $antes = $this->repo->movimiento($id, $idUsuario) ?? self::noExiste();
                if ($antes['tipo'] !== $tipo) {
                    throw new \InvalidArgumentException('El pago de una deuda no se modifica: elimínelo y regístrelo de nuevo.');
                }
            }
            // En la edición se respeta la tarjeta anterior aunque ya la haya eliminado de sus deudas.
            $tarjeta = $tipo !== 'gasto' ? null
                : ($antes && (int) $antes['id_deuda'] > 0 && (int) $antes['id_deuda'] === (int) ($d['id_tarjeta'] ?? 0)
                    ? (int) $antes['id_deuda'] : $this->tarjetaPropia($d['id_tarjeta'] ?? 0, $idUsuario));
            $datos = ['id_categoria' => (int) $cat['id'], 'id_deuda' => $tarjeta, 'fecha' => $fecha, 'monto' => $monto, 'descripcion' => $desc];
            // El de un fijo conserva el mes que confirmó, aunque se haya pagado en otro.
            if (!$antes || !$antes['id_fijo']) {
                $datos['periodo'] = substr($fecha, 0, 7) . '-01';
                if ($repetir) {
                    $fijo = ['tipo' => $tipo, 'id_categoria' => (int) $cat['id'], 'id_deuda' => $tarjeta, 'descripcion' => $desc,
                        'monto' => $monto, 'dia' => (int) substr($fecha, 8, 2), 'desde' => $datos['periodo']];
                    if ($d['repetir'] === 'quincena') {
                        [$fijo['dia'], $otroDia, $otroMes] = Calc::quincena($fecha);
                        // La otra quincena de este mes también cuenta, aunque su día ya pasó: sale por confirmar.
                        $otroMes = substr($fecha, 0, 7) === $this->periodoActual() ? $this->periodoActual() : $otroMes;
                        $otro = $this->repo->crearFijo($idUsuario, ['dia' => $otroDia, 'desde' => $otroMes . '-01'] + $fijo);
                        $this->log->registrar($idUsuario, null, 'CREAR', 'mf_fijos', $otro);
                    }
                    $datos['id_fijo'] = $this->repo->crearFijo($idUsuario, $fijo);
                    if ($fecha > $this->hoy) {
                        return ['CREAR', 'mf_fijos', $datos['id_fijo']];
                    }
                }
            }
            if (!$antes && (int) ($d['id_recordatorio'] ?? 0) > 0) {
                $rec = $this->completar($idUsuario, $d['id_recordatorio'], $d['fecha_recordatorio'] ?? '', (int) $cat['id'], $tipo);
                $this->log->registrar($idUsuario, null, 'ACTUALIZAR', 'mf_recordatorios', $rec);
            }
            if ($antes) {
                $this->repo->actualizarMovimiento($id, $idUsuario, $datos);
                return ['ACTUALIZAR', 'mf_movimientos', $id];
            }
            $nuevo = $this->repo->crearMovimiento($idUsuario, $datos + ['tipo' => $tipo]);
            if (!empty($d['ya_en_saldo'])) {
                $this->yaEstaEnSaldos($idUsuario);
            }
            return ['CREAR', 'mf_movimientos', $nuevo];
        };
        return $id > 0
            ? $this->escribir($idUsuario, $guardar)
            : $this->crearUnaVez($idUsuario, $idEmpresa, (string) ($d['token_guardado'] ?? ''), 'mov', $guardar);
    }

    public function eliminarMovimiento(int $idUsuario, int $id): void
    {
        $this->escribir($idUsuario, function () use ($idUsuario, $id): array {
            $this->repo->eliminarMovimiento($id, $idUsuario) || self::noExiste();
            return ['ELIMINAR', 'mf_movimientos', $id];
        });
    }

    // ─── Fijos ─────────────────────────────────────────────────────────────

    public function fijos(int $idUsuario): array
    {
        $p = $this->periodoActual();
        $mes = $this->repo->fijosDelMes($idUsuario, $p);
        $r = array_filter($this->repo->fijos($idUsuario), static fn (array $f): bool => $f['hasta'] === null || $f['hasta'] >= $p);
        // este_mes: null = falta confirmarlo; 0 = «este mes no»; otro = lo registrado.
        return array_values(array_map(static fn (array $f): array => $f + ['este_mes' => $mes[(int) $f['id']] ?? null], $r));
    }

    /** Confirma el fijo de un mes. $d['omitir'] = «este mes no». */
    public function confirmarFijo(int $idUsuario, array $d): int
    {
        $omitir  = !empty($d['omitir']);
        // Un mes futuro solo se puede quitar; confirmarlo, cuando llegue.
        $periodo = $this->rules->periodo($d['periodo'] ?? '', $omitir ? Calc::sumarMeses($this->periodoActual(), self::MESES_PROXIMOS) : $this->periodoActual());
        return $this->escribir($idUsuario, function () use ($idUsuario, $d, $periodo, $omitir): array {
            $f = $this->repo->fijo((int) ($d['id'] ?? 0), $idUsuario) ?? self::noExiste();
            if ($periodo < $f['desde'] || ($f['hasta'] !== null && $periodo > $f['hasta'])) {
                throw new \InvalidArgumentException('Ese registro no corresponde a este mes.');
            }
            if ($this->repo->fijoRegistrado((int) $f['id'], $idUsuario, $periodo)) {
                throw new \InvalidArgumentException('Ya estaba registrado en este mes; no se creó otro.');
            }
            $id = $this->repo->crearMovimiento($idUsuario, [
                'tipo' => $f['tipo'], 'id_categoria' => (int) $f['id_categoria'], 'id_fijo' => (int) $f['id'],
                'id_deuda' => $f['id_deuda'] !== null ? (int) $f['id_deuda'] : null,
                'fecha' => $omitir ? $this->hoy : $this->rules->fechaOcurrida($d['fecha'] ?? $this->hoy, $this->hoy),
                'periodo' => $periodo . '-01', 'monto' => $omitir ? 0 : $this->rules->monto($d['monto'] ?? null),
                'descripcion' => $f['descripcion'],
            ]);
            return ['CREAR', 'mf_movimientos', $id];
        });
    }

    public function guardarFijo(int $idUsuario, array $d): void
    {
        $monto = $this->rules->monto($d['monto'] ?? null);
        $dia = (int) ($d['dia'] ?? 0);
        if ($dia < 1 || $dia > 31) {
            throw new \InvalidArgumentException('El día debe estar entre 1 y 31.');
        }
        $id = (int) ($d['id'] ?? 0);
        $this->escribir($idUsuario, function () use ($idUsuario, $id, $monto, $dia, $d): array {
            $this->repo->actualizarFijo($id, $idUsuario, ['monto' => $monto, 'dia' => $dia, 'descripcion' => $this->rules->texto($d['descripcion'] ?? null, 200)]) || self::noExiste();
            return ['ACTUALIZAR', 'mf_fijos', $id];
        });
    }

    /** Un fijo que empezaba el mes que viene pasa a contar también en este mes. */
    public function incluirFijo(int $idUsuario, int $id): void
    {
        $this->escribir($idUsuario, function () use ($idUsuario, $id): array {
            $f = $this->repo->fijo($id, $idUsuario) ?? self::noExiste();
            $p = $this->periodoActual();
            if ($f['desde'] !== Calc::sumarMeses($p, 1)) {
                throw new \InvalidArgumentException('Solo se puede incluir lo que empieza el próximo mes.');
            }
            $this->repo->actualizarFijo($id, $idUsuario, ['desde' => $p . '-01']);
            return ['ACTUALIZAR', 'mf_fijos', $id];
        });
    }

    /** Lo anotó por error: desaparece de los fijos, con o sin lo que ya registró. */
    public function eliminarFijo(int $idUsuario, int $id, bool $conRegistros): void
    {
        $this->escribir($idUsuario, function () use ($idUsuario, $id, $conRegistros): array {
            $this->repo->eliminarFijo($id, $idUsuario) || self::noExiste();
            $this->repo->soltarMovimientosDeFijo($id, $idUsuario, $conRegistros);
            return ['ELIMINAR', 'mf_fijos', $id];
        });
    }

    /** Deja de repetirse desde este mes, o desde el mes futuro que se indique; lo ya registrado se conserva. */
    public function terminarFijo(int $idUsuario, int $id, mixed $desde = ''): void
    {
        $p = (string) $desde === '' ? $this->periodoActual() : $this->periodoFuturo($desde);
        $this->escribir($idUsuario, function () use ($idUsuario, $id, $p): array {
            $f = $this->repo->fijo($id, $idUsuario) ?? self::noExiste();
            if ($f['hasta'] !== null && $f['hasta'] < $p) {
                throw new \InvalidArgumentException('Ese registro no corresponde a este mes.');
            }
            $hasta = $p === $this->periodoActual() && $this->repo->fijoRegistrado($id, $idUsuario, $p) ? $p : Calc::sumarMeses($p, -1);
            if ($hasta < $f['desde']) {
                $this->repo->eliminarFijo($id, $idUsuario);
                return ['ELIMINAR', 'mf_fijos', $id];
            }
            $this->repo->actualizarFijo($id, $idUsuario, ['hasta' => $hasta . '-01']);
            return ['ACTUALIZAR', 'mf_fijos', $id];
        });
    }

    /** Uno que dejaba de repetirse más adelante vuelve a repetirse sin fecha de fin. */
    public function reanudarFijo(int $idUsuario, int $id): void
    {
        $this->escribir($idUsuario, function () use ($idUsuario, $id): array {
            $f = $this->repo->fijo($id, $idUsuario) ?? self::noExiste();
            if ($f['hasta'] !== null && $f['hasta'] < $this->periodoActual()) {
                throw new \InvalidArgumentException('Ese registro ya terminó. Anótelo de nuevo.');
            }
            $this->repo->actualizarFijo($id, $idUsuario, ['hasta' => null]);
            return ['ACTUALIZAR', 'mf_fijos', $id];
        });
    }

    // ─── Recordatorios ─────────────────────────────────────────────────────

    public function conRecordatorios(): bool
    {
        return $this->repo->conRecordatorios();
    }

    public function guardarRecordatorio(int $idUsuario, int $idEmpresa, array $d): int
    {
        $id    = (int) ($d['id'] ?? 0);
        $fecha = $this->rules->fecha($d['fecha'] ?? '');
        $datos = [
            'tipo'         => $this->rules->opcion($d['tipo'] ?? '', MisFinanzasRules::TIPOS_RECORDATORIO, 'Elija qué quiere recordar.'),
            'titulo'       => $this->rules->texto($d['titulo'] ?? null, 120) ?? throw new \InvalidArgumentException('Escriba qué hay que recordar.'),
            'a_quien'      => $this->rules->texto($d['a_quien'] ?? null, 120),
            'monto'        => trim((string) ($d['monto'] ?? '')) === '' ? null : $this->rules->monto($d['monto']),
            'repite'       => $this->rules->opcion($d['repite'] ?? 'no', MisFinanzasRules::REPITE, 'Indique si se repite.'),
            'anticipacion' => (int) $this->rules->opcion($d['anticipacion'] ?? '0', MisFinanzasRules::ANTICIPACION, 'Elija cuándo avisarle.'),
        ];
        $nueva = function () use ($fecha): array {
            if ($fecha < Calc::fechaEn(Calc::sumarMeses($this->periodoActual(), -12), 1) || $fecha > Calc::fechaEn(Calc::sumarMeses($this->periodoActual(), 60), 31)) {
                throw new \InvalidArgumentException('La fecha debe estar entre hace un año y dentro de cinco.');
            }
            return ['fecha' => $fecha, 'dia' => (int) substr($fecha, 8, 2), 'recordar_desde' => null];
        };
        if ($id <= 0) {
            return $this->crearUnaVez($idUsuario, $idEmpresa, (string) ($d['token_guardado'] ?? ''), 'recordar',
                fn (): array => ['CREAR', 'mf_recordatorios', $this->repo->crearRecordatorio($idUsuario, $datos + $nueva())]);
        }
        return $this->escribir($idUsuario, function () use ($idUsuario, $id, $datos, $fecha, $nueva): array {
            $a = $this->repo->recordatorio($id, $idUsuario) ?? self::noExiste();
            // Si no cambió la fecha conserva su día (el 31 que hoy cae 28) y lo pospuesto.
            $this->repo->actualizarRecordatorio($id, $idUsuario, $datos + ($a['fecha'] === $fecha ? [] : $nueva())
                + ($a['tipo'] === $datos['tipo'] ? [] : ['id_categoria' => null]));
            return ['ACTUALIZAR', 'mf_recordatorios', $id];
        });
    }

    /** Deja hecho el de esa fecha; si se repite, pasa a la siguiente. Exige la transacción abierta. */
    private function completar(int $idUsuario, mixed $id, mixed $fecha, ?int $idCategoria = null, ?string $tipoMov = null): int
    {
        $r = $this->repo->recordatorio((int) $id, $idUsuario);
        // La fecha evita completar dos veces: tras el primer clic ya es la del mes siguiente.
        if (!$r || $r['fecha'] !== (string) $fecha) {
            throw new \InvalidArgumentException('Este recordatorio ya estaba hecho o cambió. Actualice la página.');
        }
        if ($tipoMov !== null && $tipoMov !== (['cobrar' => 'ingreso', 'pagar' => 'gasto'][$r['tipo']] ?? null)) {
            throw new \InvalidArgumentException('Este recordatorio no corresponde a ese registro.');
        }
        $datos = $idCategoria ? ['id_categoria' => $idCategoria] : [];
        $datos += $r['repite'] === 'no' ? ['estado' => 'hecho'] : [
            'fecha' => Calc::fechaEn(Calc::sumarMeses(substr($r['fecha'], 0, 7), $r['repite'] === 'mes' ? 1 : 12), (int) $r['dia']),
            'recordar_desde' => null,
        ];
        $this->repo->actualizarRecordatorio((int) $r['id'], $idUsuario, $datos);
        return (int) $r['id'];
    }

    public function recordatorioHecho(int $idUsuario, array $d): void
    {
        $this->escribir($idUsuario, fn (): array => ['ACTUALIZAR', 'mf_recordatorios', $this->completar($idUsuario, $d['id'] ?? 0, $d['fecha'] ?? '')]);
    }

    /** «Recordar después»: deja de avisar unos días; la fecha en que vence no cambia. */
    public function posponerRecordatorio(int $idUsuario, array $d): void
    {
        $dias = (int) $this->rules->opcion($d['dias'] ?? '', MisFinanzasRules::POSPONER, 'Elija cuándo recordárselo.');
        $this->escribir($idUsuario, function () use ($idUsuario, $d, $dias): array {
            $id = (int) ($d['id'] ?? 0);
            $this->repo->recordatorio($id, $idUsuario) ?? self::noExiste();
            $this->repo->actualizarRecordatorio($id, $idUsuario, ['recordar_desde' => date('Y-m-d', strtotime("{$this->hoy} +{$dias} days"))]);
            return ['ACTUALIZAR', 'mf_recordatorios', $id];
        });
    }

    public function eliminarRecordatorio(int $idUsuario, int $id): void
    {
        $this->escribir($idUsuario, function () use ($idUsuario, $id): array {
            $this->repo->eliminarRecordatorio($id, $idUsuario) || self::noExiste();
            return ['ELIMINAR', 'mf_recordatorios', $id];
        });
    }

    public function guardarAvisoCorreo(int $idUsuario, bool $activo): void
    {
        if ($activo && !filter_var($this->repo->avisoCorreo($idUsuario)['correo'], FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Su usuario no tiene un correo válido. Corríjalo primero en su perfil.');
        }
        $this->escribir($idUsuario, fn (): array => ['ACTUALIZAR', 'mf_perfil', $this->repo->guardarAvisoCorreo($idUsuario, $activo, $this->hoy)]);
    }

    /** Cuántas cosas pide atender hoy; la barra superior y el correo usan este mismo número. */
    public function avisosHoy(int $idUsuario): int
    {
        return count($this->listaAvisos($idUsuario));
    }

    /** Los mismos avisos que cuenta el ícono de la barra. */
    public function listaAvisos(int $idUsuario): array
    {
        return $this->disponible() && $this->repo->usaAvisos($idUsuario) ? $this->situacion($idUsuario)['atender'] : [];
    }

    /**
     * Lo que toca hoy o ya venció. El número de la barra es el tamaño de esta lista: así nunca dice una cantidad que no se pueda ver.
     *
     * @return list<array{que:string, nombre:string, texto:string, icono:string, monto:?float, entra:bool, fecha:string, vencido:bool}>
     */
    private function paraAtender(array $recordar, array $pend, array $ventas): array
    {
        $l = [];
        foreach ($pend as $x) {
            if ($x['fecha'] <= $this->hoy) {
                $l[] = ['que' => 'pendiente', 'nombre' => $x['nombre'], 'texto' => $x['tipo'] === 'ingreso' ? 'Confirme si ya lo recibió' : 'Confirme si ya lo pagó',
                    'icono' => $x['icono'], 'monto' => $x['monto'], 'entra' => $x['tipo'] === 'ingreso', 'fecha' => $x['fecha'], 'vencido' => $x['vencido']];
            }
        }
        foreach ($recordar as $x) {
            if ($x['avisa']) {
                $l[] = ['que' => 'recordatorio', 'nombre' => $x['titulo'], 'texto' => 'Recordatorio: ' . mb_strtolower(MisFinanzasRules::TIPOS_RECORDATORIO[$x['tipo']] ?? $x['tipo']),
                    'icono' => 'bi-alarm', 'monto' => $x['monto'], 'entra' => $x['tipo'] === 'cobrar', 'fecha' => $x['fecha'], 'vencido' => $x['vencido']];
            }
        }
        usort($l, static fn (array $a, array $b): int => $a['fecha'] <=> $b['fecha']);
        // Todas las ventas vencidas, un solo aviso.
        $v = array_filter($ventas, fn (array $v): bool => $v['vence'] < $this->hoy);
        if ($v) {
            $l[] = ['que' => 'ventas', 'nombre' => count($v) === 1 ? '1 venta vencida por cobrar' : count($v) . ' ventas vencidas por cobrar', 'texto' => 'De sus ventas enlazadas',
                'icono' => 'bi-hourglass-split', 'monto' => round(array_sum(array_column($v, 'neto')), 2), 'entra' => true, 'fecha' => min(array_column($v, 'vence')), 'vencido' => true];
        }
        return $l;
    }

    // ─── Deudas ────────────────────────────────────────────────────────────

    public function conSeguros(): bool
    {
        return $this->repo->conSeguros();
    }

    public function guardarDeuda(int $idUsuario, int $idEmpresa, array $d): int
    {
        $id     = (int) ($d['id'] ?? 0);
        $tipo   = $this->rules->opcion($d['tipo'] ?? '', MisFinanzasRules::TIPOS_DEUDA, 'Elija qué tipo de deuda es.');
        $nombre = $this->rules->nombre($d['nombre'] ?? '', 80);
        $saldo  = $this->rules->monto($d['saldo'] ?? null, 'lo que debe', $tipo === 'tarjeta' || $id > 0);
        $tasa   = $this->rules->tasa($d['tasa'] ?? null);
        $pago   = $this->rules->fecha($d['proximo_pago'] ?? '');
        $p      = $this->periodoActual();
        if ($pago < $p . '-01' || substr($pago, 0, 7) > Calc::sumarMeses($p, 12)) {
            throw new \InvalidArgumentException('El próximo pago debe ser de este mes en adelante, hasta un año.');
        }
        // Parte de la cuota que no baja la deuda. Las tarjetas no la piden.
        $seguros = $tipo !== 'tarjeta' && $this->repo->conSeguros() && trim((string) ($d['seguros'] ?? '')) !== ''
            ? $this->rules->monto($d['seguros'], 'los seguros y otros cargos', true) : 0.0;
        if (trim((string) ($d['cuota'] ?? '')) !== '') {
            $cuota = $this->rules->monto($d['cuota'], 'lo que paga al mes');
        } elseif ($tipo !== 'tarjeta' && trim((string) ($d['plazo'] ?? '')) !== '') {
            $cuota = max(0.01, Calc::cuotaFija($saldo, $tasa, $this->rules->plazo($d['plazo']))) + $seguros;
        } else {
            throw new \InvalidArgumentException($tipo === 'tarjeta' ? 'Escriba cuánto paga al mes por la tarjeta.' : 'Escriba la cuota mensual o cuántas cuotas faltan.');
        }
        if ($seguros >= $cuota) {
            throw new \InvalidArgumentException('Los seguros y otros cargos deben ser menores que la cuota: son solo una parte de ella.');
        }
        $datos = ['tipo' => $tipo, 'nombre' => $nombre, 'saldo_inicial' => $saldo, 'tasa_anual' => $tasa, 'cuota' => round($cuota, 2), 'primer_pago' => $pago]
            + ($this->repo->conSeguros() ? ['seguros' => $seguros] : []);
        // «Ya pagué la cuota de este mes»: se registra el pago y se conserva lo que dijo que debe hoy.
        $pagado = null;
        if (!empty($d['ya_pago'])) {
            $monto = trim((string) ($d['pago_monto'] ?? '')) !== '' ? $this->rules->monto($d['pago_monto'], 'lo que pagó') : $cuota;
            $fecha = $this->rules->fechaOcurrida($d['pago_fecha'] ?? '', $this->hoy);
            if (substr($fecha, 0, 7) !== $p) {
                throw new \InvalidArgumentException('La fecha en que pagó la cuota debe ser de este mes.');
            }
            // En una tarjeta, lo comprado este mes y el anterior todavía no paga interés (ver interesDeuda).
            $interes = Calc::interesPagado($saldo - $this->comprasRecientes($idUsuario, ['id' => $id, 'tipo' => $tipo], $p), $tasa, $monto, $seguros);
            $pagado = ['tipo' => 'pago', 'fecha' => $fecha, 'periodo' => $p . '-01', 'monto' => $monto, 'interes' => $interes, 'capital' => round($monto - $interes, 2)];
            $datos['saldo_inicial'] = round($saldo + $pagado['capital'], 2);
        }
        $registrarPago = function (int $idDeuda) use ($idUsuario, $pagado): void {
            if ($pagado) {
                $this->log->registrar($idUsuario, null, 'CREAR', 'mf_movimientos', $this->repo->crearMovimiento($idUsuario, $pagado + ['id_deuda' => $idDeuda]));
            }
        };
        if ($id <= 0) {
            return $this->crearUnaVez($idUsuario, $idEmpresa, (string) ($d['token_guardado'] ?? ''), 'deuda', function () use ($idUsuario, $datos, $registrarPago): array {
                $nueva = $this->repo->crearDeuda($idUsuario, $datos);
                $registrarPago($nueva);
                return ['CREAR', 'mf_deudas', $nueva];
            });
        }
        return $this->escribir($idUsuario, function () use ($idUsuario, $id, $tipo, $datos, $p, $pagado, $registrarPago): array {
            $a = $this->repo->deuda($id, $idUsuario) ?? self::noExiste();
            // Lo comprado con una tarjeta depende de que lo siga siendo: sin ella, la compra y su pago contarían dos veces.
            if ($a['tipo'] === 'tarjeta' && $tipo !== 'tarjeta' && (array_sum($this->tarjetas($idUsuario)[$id]['gasto'] ?? []) > 0 || $this->repo->tarjetaEnFijos($id, $idUsuario, $p))) {
                throw new \InvalidArgumentException('Hay gastos pagados con esta tarjeta. Para cambiar el tipo, primero quíteles la tarjeta en «Movimientos» y elimine los que se repiten con ella.');
            }
            // La persona corrige lo que debe HOY; se ajusta el inicial para que sus pagos sigan cuadrando.
            $datos['saldo_inicial'] = round((float) $a['saldo_inicial'] + $datos['saldo_inicial'] - (float) $a['saldo'], 2);
            if ($pagado && isset($this->repo->mesesPagados($idUsuario)[$id][$p])) {
                throw new \InvalidArgumentException('Ya hay un pago de esta deuda registrado este mes. Si hizo otro, use «Abonar».');
            }
            $registrarPago($id);
            $this->repo->actualizarDeuda($id, $idUsuario, $datos);
            return ['ACTUALIZAR', 'mf_deudas', $id];
        });
    }

    public function eliminarDeuda(int $idUsuario, int $id): void
    {
        $this->escribir($idUsuario, function () use ($idUsuario, $id): array {
            if ($this->repo->tarjetaEnFijos($id, $idUsuario, $this->periodoActual())) {
                throw new \InvalidArgumentException('Hay gastos que se repiten cada mes con esta tarjeta. Primero quítelos en «Se repiten cada mes».');
            }
            $this->repo->eliminarDeuda($id, $idUsuario) || self::noExiste();
            return ['ELIMINAR', 'mf_deudas', $id];
        });
    }

    /**
     * Interés estimado del mes, más los seguros de la cuota: lo que no baja la deuda. En una tarjeta, lo comprado este mes y el anterior todavía no paga
     * interés: quien cancela el total cada mes no debe quedar con un saldo por intereses.
     */
    private function interesDeuda(array $d, float $saldo, string $periodo, array $compras): float
    {
        if ($d['tipo'] === 'tarjeta') {
            foreach ($compras as $mes => $v) {
                $saldo -= $mes >= Calc::sumarMeses($periodo, -1) ? $v : 0;
            }
        }
        return round(Calc::interesMes($saldo, $d['tasa_anual'] !== null ? (float) $d['tasa_anual'] : null) + (float) $d['seguros'], 2);
    }

    /** Lo comprado con la tarjeta en ese mes y el anterior, que todavía no paga interés. */
    private function comprasRecientes(int $idUsuario, array $deuda, string $periodo): float
    {
        $r = 0.0;
        foreach ($deuda['tipo'] === 'tarjeta' && $deuda['id'] > 0 ? $this->tarjetas($idUsuario)[(int) $deuda['id']]['gasto'] ?? [] : [] as $m => $v) {
            $r += $m >= Calc::sumarMeses($periodo, -1) ? $v : 0;
        }
        return $r;
    }

    public function pagarDeuda(int $idUsuario, int $idEmpresa, array $d): int
    {
        $periodo = $this->rules->periodo($d['periodo'] ?? '', $this->periodoActual());
        $monto   = $this->rules->monto($d['monto'] ?? null, 'el pago');
        $fecha   = $this->rules->fechaOcurrida($d['fecha'] ?? '', $this->hoy);
        return $this->crearUnaVez($idUsuario, $idEmpresa, (string) ($d['token_guardado'] ?? ''), 'pago', function () use ($idUsuario, $d, $periodo, $monto, $fecha): array {
            $x = $this->repo->deuda((int) ($d['id'] ?? 0), $idUsuario) ?? self::noExiste();
            $saldo = (float) $x['saldo'];
            // «El saldo ya tiene descontado este pago»: se registra el pago y lo que debe queda igual.
            $descontado = !empty($d['ya_descontado']);
            if ($saldo <= 0) {
                throw new \InvalidArgumentException('Esta deuda ya está pagada.');
            }
            // Un segundo pago en el mismo mes es un abono: va completo al capital.
            $saldo += $descontado ? $monto : 0.0;
            $interes = isset($this->repo->mesesPagados($idUsuario)[(int) $x['id']][$periodo]) ? 0.0
                : $this->interesDeuda($x, $saldo, $periodo, $this->tarjetas($idUsuario)[(int) $x['id']]['gasto'] ?? []);
            $total = round($saldo + $interes, 2);
            if ($monto > $total) {
                throw new \InvalidArgumentException('Con $' . number_format($total, 2) . ' queda pagada. Si debe más, corrija primero lo que debe.');
            }
            if ($descontado) {
                $interes = $interes > 0 ? Calc::interesPagado($saldo - $monto - $this->comprasRecientes($idUsuario, $x, $periodo), $x['tasa_anual'] !== null ? (float) $x['tasa_anual'] : null, $monto, (float) $x['seguros']) : 0.0;
                $this->repo->actualizarDeuda((int) $x['id'], $idUsuario, ['saldo_inicial' => round((float) $x['saldo_inicial'] + $monto - $interes, 2)]);
            }
            return ['CREAR', 'mf_movimientos', $this->repo->crearMovimiento($idUsuario, [
                'tipo' => 'pago', 'id_deuda' => (int) $x['id'], 'fecha' => $fecha, 'periodo' => $periodo . '-01',
                'monto' => $monto, 'interes' => $interes, 'capital' => round($monto - $interes, 2), 'descripcion' => $this->rules->texto($d['descripcion'] ?? null, 200),
            ])];
        });
    }

    /** @return array<int, array{gasto?:array<string,float>, pago?:array<string,float>}> por tarjeta y mes */
    private function tarjetas(int $idUsuario): array
    {
        $t = [];
        foreach ($this->repo->movimientosTarjetas($idUsuario) as $r) {
            $t[(int) $r['id_deuda']][$r['tipo']][$r['periodo']] = (float) $r['monto'];
        }
        return $t;
    }

    // ─── Situación ─────────────────────────────────────────────────────────

    /**
     * Todo lo que muestra «Mi situación» y «Deudas». Con $detalleDe agrega, línea por línea, ese mes futuro.
     * $consulta(deudas, mes típico, proyectar): cálculo adicional con los mismos datos; su respuesta va en «consulta».
     */
    public function situacion(int $idUsuario, ?string $detalleDe = null, ?\Closure $consulta = null): array
    {
        $P       = $this->periodoActual();
        $fuentes = $this->enlaces->fuentes($idUsuario);
        $porCobrarPagar = $this->enlaces->pendientes($idUsuario);
        $this->repo->usarEnlazados($this->enlaces->sqlMovimientos($idUsuario));
        $desde   = Calc::sumarMeses($P, -self::MESES_BASE);
        $cats    = array_column($this->repo->categorias($idUsuario), null, 'id');
        $fijos   = $this->repo->fijos($idUsuario);
        $deudas  = $this->repo->deudas($idUsuario);
        $movs    = $this->repo->movimientosDesde($idUsuario, $desde);
        $tarj    = $this->tarjetas($idUsuario);
        $pagados = $this->repo->mesesPagados($idUsuario);
        $reserva = $this->repo->reserva($idUsuario);
        // Lo anotado a mano manda: un mes solo con ventas enlazadas, sin sus gastos, engañaría.
        $inicio  = $this->repo->inicio($idUsuario) ?? $this->repo->inicioEnlazado();

        // ── 1. Lo registrado, por mes ──
        $vacio = ['ingresos' => 0.0, 'gastos' => [], 'pagos' => 0.0, 'n' => 0];
        $mes = [];
        for ($i = 0; $i <= self::MESES_BASE; $i++) {
            $mes[Calc::sumarMeses($desde, $i)] = $vacio;
        }
        $fijoHecho = [];
        foreach ($movs as $m) {
            if (!isset($mes[$m['periodo']])) {
                continue;
            }
            $r = &$mes[$m['periodo']];
            $r['n']++;
            $v = (float) $m['monto'];
            if ($m['id_fijo']) {
                $fijoHecho[(int) $m['id_fijo']][$m['periodo']] = true;
            }
            if ($m['tipo'] === 'ingreso') {
                $r['ingresos'] += $v;
            } elseif ($m['tipo'] === 'gasto') {
                $r['gastos'][(int) $m['id_categoria']] = ($r['gastos'][(int) $m['id_categoria']] ?? 0) + $v;
            } elseif ($m['deuda_tipo'] !== 'tarjeta') {
                $r['pagos'] += $v;   // los de tarjeta se cuentan abajo, sin duplicar lo comprado
            }
            unset($r);
        }
        $registrado = $mes[$P];
        $pagosHechos = $registrado['pagos'];
        foreach ($tarj as $t) {
            $pagosHechos += Calc::pagosTarjeta($t['gasto'] ?? [], $t['pago'] ?? [])[$P] ?? 0.0;
        }

        // ── 2. Lo que falta confirmar: fijos y cuotas ──
        $pend = [];
        $porRecibir = 0.0;
        foreach ($fijos as $f) {
            foreach (array_keys($mes) as $p) {
                if ($p < $f['desde'] || ($f['hasta'] !== null && $p > $f['hasta']) || isset($fijoHecho[(int) $f['id']][$p])) {
                    continue;
                }
                $v = (float) $f['monto'];
                $pend[] = ['que' => 'fijo', 'id' => (int) $f['id'], 'tipo' => $f['tipo'], 'nombre' => $f['descripcion'] ?? $f['categoria'],
                    'icono' => $f['icono'], 'monto' => $v, 'periodo' => $p, 'fecha' => Calc::fechaEn($p, (int) $f['dia']), 'tarjeta' => $f['id_deuda'] !== null];
                if ($f['tipo'] === 'ingreso') {
                    $mes[$p]['ingresos'] += $v;
                    $porRecibir += $p === $P ? $v : 0;
                } else {
                    $mes[$p]['gastos'][(int) $f['id_categoria']] = ($mes[$p]['gastos'][(int) $f['id_categoria']] ?? 0) + $v;
                    if ($f['id_deuda'] !== null) {
                        $tarj[(int) $f['id_deuda']]['gasto'][$p] = ($tarj[(int) $f['id_deuda']]['gasto'][$p] ?? 0) + $v;
                    }
                }
            }
        }
        // Compras enlazadas por pagar: las vencidas y las de este mes salen del dinero de este mes.
        foreach ($porCobrarPagar['compras'] as $c) {
            if (substr($c['vence'], 0, 7) <= $P) {
                $mes[$P]['gastos'][$c['id_categoria']] = ($mes[$P]['gastos'][$c['id_categoria']] ?? 0) + $c['neto'];
                $pend[] = ['que' => 'compra', 'id' => $c['id'], 'tipo' => 'gasto', 'nombre' => $c['nombre'], 'icono' => 'bi-link-45deg', 'monto' => $c['neto'], 'periodo' => $P, 'fecha' => $c['vence'],
                    'documento' => $c['documento'], 'id_empresa' => $c['id_empresa']];
            }
        }
        // Recordatorios de pago: suman en lo que sale. Lo que falta cobrar se muestra, pero no es dinero disponible.
        $recordar = $this->conRecordatorios() ? $this->repo->recordatorios($idUsuario, $this->hoy) : [];
        $recPagar = $recCobrar = 0.0;
        $otros = (int) (array_column($cats, 'id', 'codigo')['otro_gasto'] ?? 0);
        foreach ($recordar as &$x) {
            $x = ['id' => (int) $x['id'], 'monto' => $x['monto'] !== null ? (float) $x['monto'] : null, 'anticipacion' => (int) $x['anticipacion'],
                'avisa' => (bool) $x['avisa'], 'vencido' => $x['fecha'] < $this->hoy] + $x;
            if (substr($x['fecha'], 0, 7) > $P || $x['monto'] === null) {
                continue;
            }
            if ($x['tipo'] === 'pagar') {
                $c = (int) ($x['id_categoria'] ?? $otros);
                $mes[$P]['gastos'][$c] = ($mes[$P]['gastos'][$c] ?? 0) + $x['monto'];
                $recPagar += $x['monto'];
            } elseif ($x['tipo'] === 'cobrar') {
                $recCobrar += $x['monto'];
            }
        }
        unset($x);
        $lista = [];
        foreach ($deudas as $d) {
            $id = (int) $d['id'];
            $saldo = round((float) $d['saldo'], 2);
            $cuota = (float) $d['cuota'];
            $primero = substr($d['primer_pago'], 0, 7);
            $resta = $saldo;
            foreach (array_keys($mes) as $p) {
                if ($resta <= 0 || $p < $primero || isset($pagados[$id][$p])) {
                    continue;
                }
                $i = $this->interesDeuda($d, $resta, $p, $tarj[$id]['gasto'] ?? []);
                $v = Calc::pagoMes($cuota, round($resta + $i, 2));
                $resta = round($resta + $i - $v, 2);
                $pend[] = ['que' => 'deuda', 'id' => $id, 'tipo' => 'pago', 'nombre' => $d['nombre'], 'icono' => 'bi-credit-card',
                    'monto' => $v, 'periodo' => $p, 'fecha' => Calc::fechaEn($p, (int) substr($d['primer_pago'], 8, 2))];
                if ($d['tipo'] === 'tarjeta') {
                    $tarj[$id]['pago'][$p] = ($tarj[$id]['pago'][$p] ?? 0) + $v;
                } else {
                    $mes[$p]['pagos'] += $v;
                }
            }
            $prox = max($P, $primero);
            while (isset($pagados[$id][$prox])) {
                $prox = Calc::sumarMeses($prox, 1);
            }
            $am = $saldo > 0 ? Calc::amortizar($saldo, (float) $d['tasa_anual'], $cuota, (float) $d['seguros']) : ['meses' => 0, 'interes' => 0.0];
            $lista[] = [
                'id' => $id, 'tipo' => $d['tipo'], 'nombre' => $d['nombre'], 'saldo' => $saldo, 'cuota' => $cuota, 'seguros' => (float) $d['seguros'],
                'tasa' => $d['tasa_anual'] !== null ? (float) $d['tasa_anual'] : null,
                'proximo_pago' => Calc::fechaEn($prox, (int) substr($d['primer_pago'], 8, 2)),
                'meses' => $am['meses'], 'interes' => $am['interes'], 'pagado_mes' => isset($pagados[$id][$P]),
                'termina' => $am['meses'] ? Calc::sumarMeses($prox, $am['meses'] - 1) : null,
            ];
        }
        foreach ($tarj as $t) {
            foreach (Calc::pagosTarjeta($t['gasto'] ?? [], $t['pago'] ?? []) as $p => $v) {
                if (isset($mes[$p])) {
                    $mes[$p]['pagos'] += $v;
                }
            }
        }
        usort($pend, static fn (array $a, array $b): int => [$a['fecha'], $a['que'], $a['id']] <=> [$b['fecha'], $b['que'], $b['id']]);
        foreach ($pend as &$x) {
            $x['vencido'] = $x['fecha'] < $this->hoy;
        }
        unset($x);

        // ── 3. Mes típico y semáforo ──
        $base = $this->mesTipico($movs, $fijos, $lista, $inicio);
        $sem  = Calc::semaforo($base['ingreso'], $base['salidas'], $base['cuotas'], $reserva);

        $hist = [];
        foreach ($mes as $p => $r) {
            if ($p === $P || ($inicio !== null && $p >= substr($inicio, 0, 7))) {
                $s = array_sum($r['gastos']) + $r['pagos'];
                $hist[] = ['periodo' => $p, 'ingresos' => round($r['ingresos'], 2), 'salidas' => round($s, 2), 'resultado' => round($r['ingresos'] - $s, 2)];
            }
        }
        $act = $mes[$P];
        $estimado = $this->faltaVariable($movs, $fijos, $fijoHecho, $base, $act);
        $gastos = [];
        foreach ($act['gastos'] + $estimado['gastos'] as $idCat => $_) {
            $v = $act['gastos'][$idCat] ?? 0.0;
            $e = $estimado['gastos'][$idCat] ?? 0.0;
            if ($v > 0 || $e > 0) {
                $gastos[] = ['nombre' => $cats[$idCat]['nombre'] ?? 'Otros', 'icono' => $cats[$idCat]['icono'] ?? 'bi-tag', 'monto' => round($v, 2),
                    'hecho' => round($registrado['gastos'][$idCat] ?? 0, 2), 'estimado' => $e];
            }
        }
        if ($act['pagos'] > 0) {
            $gastos[] = ['nombre' => 'Cuotas y tarjetas', 'icono' => 'bi-credit-card', 'monto' => round($act['pagos'], 2), 'hecho' => round(min($pagosHechos, $act['pagos']), 2), 'estimado' => 0.0];
        }
        usort($gastos, static fn (array $a, array $b): int => $b['monto'] + $b['estimado'] <=> $a['monto'] + $a['estimado']);
        $salidas = array_sum(array_column($gastos, 'monto'));

        // ── 4. Sugerencias ──
        $lineas = [];
        foreach ($base['gastos'] as $idCat => $v) {
            $lineas[] = ['clave' => 'c' . $idCat, 'clase' => $cats[$idCat]['clase'] ?? 'fija', 'monto' => round($v, 2), 'nombre' => $cats[$idCat]['nombre'] ?? 'Otros'];
        }
        foreach ($base['deudas'] as $idD => $x) {
            $lineas[] = ['clave' => 'd' . $idD, 'clase' => 'fija', 'monto' => round($x['monto'], 2), 'nombre' => $x['nombre']];
        }
        usort($lineas, static fn (array $a, array $b): int => $b['monto'] <=> $a['monto']);
        $sug = Calc::sugerir($base['ingreso'], $lineas);
        $falta = $sug['meta'] === 'equilibrio' ? $sug['falta'] : 0.0;

        $estIng = $estimado['ingresos'];
        // Lo recibido este mes que no es fijo ni estable: cuenta solo en su mes.
        $otrosHecho = 0.0;
        foreach ($movs as $m) {
            $otrosHecho += $m['tipo'] === 'ingreso' && $m['periodo'] === $P && !$m['id_fijo'] && !$m['estable'] ? (float) $m['monto'] : 0;
        }
        $cobrarFijo = round(array_sum(array_map(static fn (array $v): float => $v['fijo'] && substr($v['vence'], 0, 7) <= $P ? $v['neto'] : 0.0, $porCobrarPagar['ventas'])), 2);
        $estSal = round(array_sum(array_column($gastos, 'estimado')), 2);
        // Con cuánto cuenta: los próximos meses parten de lo que tendría al cerrar este.
        $cuentas = $this->dinero($idUsuario, $this->repo->cuentas($idUsuario));
        $tiene = $reserva;
        if (isset($cuentas['disponible'])) {
            $mover = $this->porMover($pend, $recordar);
            $cuentas['por_recibir'] = round(array_sum(array_filter(array_column($mover, 'monto'), static fn (float $v): bool => $v > 0)), 2);
            $cuentas['por_pagar'] = round(-array_sum(array_filter(array_column($mover, 'monto'), static fn (float $v): bool => $v < 0)), 2);
            $cuentas['cierre'] = round($cuentas['disponible'] + $cuentas['por_recibir'] - $cuentas['por_pagar'] + $estIng - $estSal, 2);
            $tiene = $cuentas['cierre'] + (float) $reserva;
        }
        $proximos = $this->proximos($base, $this->etapasFijos($movs, $fijos, $lista, $inicio), $lista, $tiene, $recordar, $otros);
        if (isset($cuentas['disponible'])) {
            $sig = $this->detalleMes(Calc::sumarMeses($P, 1), $movs, $fijos, $lista, $inicio, $recordar, $otros, $cats, $proximos);
            $cuentas += $this->cajaDias($cuentas['disponible'], $mover, ['ingresos_estimado' => $estIng, 'salidas_estimado' => $estSal], $sig['filas']);
        }
        $s = [
            'vacio'      => $inicio === null && !$deudas && !$fijos && !$fuentes && !$recordar && !$cuentas,
            'preliminar' => $base['meses'] === 0,
            'dias'       => $inicio !== null ? (int) ((strtotime($this->hoy) - strtotime($inicio)) / 86400) + 1 : 0,
            'meses_base' => $base['meses'],
            'semaforo'   => $sem,
            'mes'        => [
                'periodo' => $P, 'ingresos' => round($act['ingresos'], 2), 'por_recibir' => round($porRecibir, 2), 'salidas' => round($salidas, 2),
                'por_pagar' => round(array_sum(array_map(static fn (array $x): float => $x['tipo'] !== 'ingreso' && $x['periodo'] === $P ? $x['monto'] : 0.0, $pend)) + $recPagar, 2),
                'resultado' => round($act['ingresos'] - $salidas, 2),
                // Cómo cerraría el mes: lo registrado, lo que falta confirmar y lo variable que suele tener.
                'ingresos_hecho' => round($registrado['ingresos'], 2), 'salidas_hecho' => round(array_sum(array_column($gastos, 'hecho')), 2),
                'ingresos_estimado' => $estIng, 'salidas_estimado' => $estSal,
                'otros_hecho' => round($otrosHecho, 2), 'suele_posible' => $estimado['posible'],
                // Por cobrar a clientes fijos, y cuánto de eso ya está en ingresos_estimado.
                'cobrar_fijo' => $cobrarFijo, 'cobrar_ya_contado' => round(min($cobrarFijo, $estimado['clientes']), 2),
            ],
            'tipico'     => ['ingreso' => $base['ingreso'], 'salidas' => $base['salidas'], 'cuotas' => $base['cuotas'], 'resultado' => $sem['resultado'],
                // seguro: el ingreso es solo el fijo; otros: lo que además suele recibir, si ya hay un mes completo.
                'seguro' => $base['seguro'], 'otros' => $base['seguro'] && $base['meses'] > 0 ? round($base['ingreso_variable'], 2) : 0.0],
            'gastos'     => $gastos,
            'pendientes' => $pend,
            'recordatorios' => $recordar,
            'recordado'  => (object) $this->recordadoPorMes($recordar),
            'por_cobrar_recordado' => round($recCobrar, 2),
            'atender'    => $atender = $this->paraAtender($recordar, $pend, $porCobrarPagar['ventas']),
            'avisos_hoy' => count($atender),
            'aviso_correo' => $this->conRecordatorios() ? $this->repo->avisoCorreo($idUsuario) : null,
            'con_iva'    => $this->enlaces->conIva($idUsuario),
            'reserva'    => $reserva,
            'cuentas'    => $cuentas,
            'tiene'      => $tiene,
            'historia'   => $hist,
            'sugerencia' => ['meta' => $sug['meta'], 'falta' => $sug['falta'], 'total' => $sug['total'],
                'lineas' => array_map(static fn (array $l): array => ['nombre' => $l['nombre'], 'hoy' => $l['monto'], 'sugerido' => $sug['sugerido'][$l['clave']]], $lineas)],
            'avisos'     => array_merge($this->avisos($registrado, $base, $cats, $lista), $this->avisosEnlaces($movs, $fijos, $fuentes, $cats)),
            'por_cobrar' => $this->porMes($porCobrarPagar['ventas']),
            'por_pagar_enlazado' => $this->porMes($porCobrarPagar['compras']),
            'proximos'   => $proximos,
            'deudas'     => $lista,
            'plan'       => $this->plan($lista, max(0.0, floor($sem['resultado']))),
            'etapa'      => array_filter($lista, static fn (array $d): bool => $d['saldo'] > 0) && $sem['estado'] !== null
                ? Calc::etapaDeudas($sem['resultado'], $falta, $reserva, $base['salidas']) : null,
        ];
        if ($detalleDe !== null) {
            $s['detalle'] = $this->detalleMes($detalleDe, $movs, $fijos, $lista, $inicio, $recordar, $otros, $cats, $proximos);
        }
        if ($consulta) {
            $etapas = $this->etapasFijos($movs, $fijos, $lista, $inicio);
            $s['consulta'] = $consulta($lista, $base, fn (array $l): ?array => $this->proximos($base, $etapas, $l, $tiene, $recordar, $otros));
        }
        return $s + ['recomendado' => Calc::recomendar($s)];
    }

    /**
     * Lo variable que suele tener en un mes y todavía no llega en este. Sin un mes completo no se estima nada.
     *
     * @return array{ingresos:float, posible:float, clientes:float, gastos:array<int,float>} posible = otros ingresos que suele tener, aparte porque no son seguros;
     *         clientes = parte de «ingresos» que se espera de clientes fijos
     */
    private function faltaVariable(array $movs, array $fijos, array $fijoHecho, array $base, array $act): array
    {
        if ($base['meses'] === 0) {
            return ['ingresos' => 0.0, 'posible' => 0.0, 'clientes' => 0.0, 'gastos' => []];
        }
        $P = $this->periodoActual();
        // De lo que ya cuenta en el mes se quita lo fijo: queda lo variable, registrado o por pagar.
        $ingresos = $act['ingresos'];
        $estable = $clientes = 0.0;
        $gastos = $act['gastos'];
        $quitar = static function (array $x) use (&$ingresos, &$gastos): void {
            if ($x['tipo'] === 'ingreso') {
                $ingresos -= (float) $x['monto'];
            } elseif ($x['tipo'] === 'gasto') {
                $gastos[(int) $x['id_categoria']] = ($gastos[(int) $x['id_categoria']] ?? 0) - (float) $x['monto'];
            }
        };
        foreach ($movs as $m) {
            $m['periodo'] === $P && $m['id_fijo'] && $quitar($m);
            if ($m['periodo'] === $P && $m['estable'] && $m['tipo'] === 'ingreso') {
                $estable += (float) $m['monto'];
                $clientes += $m['origen'] === 'ventas' ? (float) $m['monto'] : 0;
            }
        }
        foreach ($fijos as $f) {
            $P >= $f['desde'] && ($f['hasta'] === null || $P <= $f['hasta']) && !isset($fijoHecho[(int) $f['id']][$P]) && $quitar($f);
        }
        $r = [];
        foreach ($base['promedio'] as $idCat => $v) {
            $falta = round($v - max(0.0, $gastos[$idCat] ?? 0), 2);
            if ($falta > 0) {
                $r[$idCat] = $falta;
            }
        }
        $faltaEstable = round(max(0.0, $base['ingreso_estable'] - $estable), 2);
        $falta = round(max(0.0, $base['ingreso_variable'] - max(0.0, $ingresos - $estable)), 2);
        return ['ingresos' => $base['seguro'] ? $faltaEstable : $falta, 'posible' => $base['seguro'] ? $falta : 0.0,
            'clientes' => $base['seguro'] ? round(min($faltaEstable, max(0.0, $base['ingreso_clientes'] - $clientes)), 2) : 0.0, 'gastos' => $r];
    }

    /**
     * Un mes normal de la persona: los fijos y cuotas vigentes, más el promedio de lo variable en los
     * meses completos. El ingreso es solo el seguro (fijos, sueldo del rol y clientes fijos); si no tiene
     * ninguno, la mediana de los otros, para que un mes excepcional no engañe. Sin
     * meses completos usa lo que va del mes, y el resultado se muestra como preliminar.
     *
     * @return array{ingreso:float, salidas:float, cuotas:float, gastos:array<int,float>, deudas:array<int,array>, promedio:array<int,float>, ingreso_variable:float, ingreso_estable:float, ingreso_clientes:float, cuotas_de:array<int,float>, seguro:bool, meses:int}
     */
    private function mesTipico(array $movs, array $fijos, array $deudas, ?string $inicio, ?string $vigencia = null): array
    {
        $P = $this->periodoActual();
        $vigencia ??= $P;   // mes cuyos fijos se cuentan
        $vigentes = $this->fijosVigentes($fijos, $movs, $vigencia);
        // También los que terminan antes: lo suelto que ya era uno de ellos no pasa a ser gasto variable.
        $conocidos = array_filter($fijos, static fn (array $f): bool => $f['desde'] <= $vigencia && ($f['hasta'] === null || $f['hasta'] >= $P));

        // Un mes cuenta como completo si se empezó a registrar en su primera semana y tiene algo anotado.
        $primero = $inicio === null ? null : ((int) substr($inicio, 8, 2) <= 7 ? substr($inicio, 0, 7) : Calc::sumarMeses(substr($inicio, 0, 7), 1));
        $completos = [];
        foreach ($movs as $m) {
            if ($primero !== null && $m['periodo'] >= $primero && $m['periodo'] < $P) {
                $completos[$m['periodo']] = true;
            }
        }
        $usar = $completos ?: [$P => true];

        $clave = static fn (?string $t): string => mb_strtolower(trim((string) $t));
        // Lo mismo que hoy es fijo, anotado suelto antes de marcarlo: ya está en el fijo.
        $es = static fn (array $f, array $m, float $margen): bool => $f['tipo'] === $m['tipo'] && (int) $f['id_categoria'] === (int) $m['id_categoria'] && $f['desde'] > $m['periodo']
            && abs((float) $m['monto'] - (float) $f['monto']) <= (float) $f['monto'] * $margen;
        $mismos = $tomado = [];
        foreach ([true, false] as $igual) {
            foreach ($movs as $i => $m) {
                if ($m['id_fijo'] || $m['tipo'] === 'pago' || isset($mismos[$i])) {
                    continue;
                }
                foreach ($conocidos as $f) {
                    $llave = $m['periodo'] . '-' . $f['id'];
                    // «Honorarios noviembre» y «Honorarios» son el mismo ingreso: basta un valor casi igual, uno por mes y solo si lo anotó a mano.
                    if ($igual ? $es($f, $m, 0.2) && $clave($f['descripcion']) === $clave($m['descripcion'])
                        : $m['tipo'] === 'ingreso' && !$m['origen'] && !isset($tomado[$llave]) && $es($f, $m, 0.05)) {
                        $mismos[$i] = $tomado[$llave] = true;
                        continue 2;
                    }
                }
            }
        }
        $ingresos = $estables = $clientes = array_fill_keys(array_keys($usar), 0.0);
        $gastos = $compras = [];
        foreach ($movs as $i => $m) {
            if (!isset($usar[$m['periodo']]) || $m['id_fijo'] || $m['tipo'] === 'pago') {
                continue;
            }
            $v = (float) $m['monto'];
            if (isset($mismos[$i])) {
                continue;
            }
            if ($m['tipo'] === 'ingreso') {
                $m['estable'] ? $estables[$m['periodo']] += $v : $ingresos[$m['periodo']] += $v;
                $clientes[$m['periodo']] += $m['estable'] && $m['origen'] === 'ventas' ? $v : 0;
                continue;
            }
            $gastos[(int) $m['id_categoria']] = ($gastos[(int) $m['id_categoria']] ?? 0) + $v / count($usar);
            if ($m['id_deuda']) {
                $compras[(int) $m['id_deuda']] = ($compras[(int) $m['id_deuda']] ?? 0) + $v / count($usar);
            }
        }
        $promedio = $gastos;
        $variable = Calc::mediana(array_values($ingresos));
        $ingreso = $estable = Calc::mediana(array_values($estables));
        foreach ($vigentes as $f) {
            $v = (float) $f['monto'];
            if ($f['tipo'] === 'ingreso') {
                $ingreso += $v;
                continue;
            }
            $gastos[(int) $f['id_categoria']] = ($gastos[(int) $f['id_categoria']] ?? 0) + $v;
            if ($f['id_deuda'] !== null) {
                $compras[(int) $f['id_deuda']] = ($compras[(int) $f['id_deuda']] ?? 0) + $v;
            }
        }
        // Con algo seguro, lo que puede darse o no queda aparte; sin nada seguro, se usa lo que suele recibir.
        $seguro = $ingreso >= 0.005;
        $ingreso = $seguro ? $ingreso : $variable;
        $cuotas = 0.0;
        $porDeuda = $cuotasDe = [];
        foreach ($deudas as $d) {
            if ($d['saldo'] <= 0 || substr($d['proximo_pago'], 0, 7) > Calc::sumarMeses($P, 1)) {
                continue;
            }
            $c = Calc::pagoMes($d['cuota'], round($d['saldo'] + Calc::interesMes($d['saldo'], $d['tasa']) + $d['seguros'], 2));
            $cuotas += $cuotasDe[$d['id']] = $c;
            // Tarjeta: lo que se compra con ella ya está en los gastos.
            $extra = $d['tipo'] === 'tarjeta' ? max(0.0, $c - ($compras[$d['id']] ?? 0)) : $c;
            if ($extra > 0) {
                $porDeuda[$d['id']] = ['nombre' => $d['nombre'], 'monto' => $extra];
            }
        }
        $gastos = array_filter($gastos, static fn (float $v): bool => $v >= 0.005);
        return [
            'ingreso'  => round($ingreso, 2),
            'salidas'  => round(array_sum($gastos) + array_sum(array_column($porDeuda, 'monto')), 2),
            'cuotas'   => round($cuotas, 2),
            'gastos'   => $gastos,
            'deudas'   => $porDeuda,
            'promedio' => $promedio,
            'ingreso_variable' => $variable,
            'ingreso_estable'  => $estable,
            'ingreso_clientes' => Calc::mediana(array_values($clientes)),
            'cuotas_de' => $cuotasDe,
            'seguro'   => $seguro,
            'compras'  => $compras,
            'meses'    => count($completos),
        ];
    }

    /** Los fijos que cuentan en un mes; en uno futuro, sin los que marcó «ese mes no». */
    private function fijosVigentes(array $fijos, array $movs, string $p): array
    {
        $no = $p > $this->periodoActual() ? $this->omitidos($movs)[$p] ?? [] : [];
        return array_filter($fijos, static fn (array $f): bool => $f['desde'] <= $p && ($f['hasta'] === null || $f['hasta'] >= $p) && !isset($no[(int) $f['id']]));
    }

    /** @return array<string, array<int,int>> mes futuro => fijo => registro de «ese mes no» */
    private function omitidos(array $movs): array
    {
        $r = [];
        foreach ($movs as $m) {
            if ($m['id_fijo'] && $m['periodo'] > $this->periodoActual()) {
                $r[$m['periodo']][(int) $m['id_fijo']] = (int) $m['id'];
            }
        }
        return $r;
    }

    /** Solo lo que merece atención; sin nada importante, lista vacía. */
    private function avisos(array $registrado, array $base, array $cats, array $deudas): array
    {
        $out = [];
        foreach ($deudas as $d) {
            if ($d['saldo'] > 0 && $d['meses'] === null) {
                $out[] = ['tipo' => 'cuota_corta', 'nombre' => $d['nombre'], 'cuota' => $d['cuota']];
            }
        }
        if ($base['meses'] > 0) {
            foreach ($registrado['gastos'] as $idCat => $v) {
                $normal = $base['gastos'][$idCat] ?? 0;
                if (isset($base['promedio'][$idCat]) && $normal > 0 && $v > $normal * 1.3 && $v - $normal >= 20) {
                    $out[] = ['tipo' => 'gasto_alto', 'nombre' => $cats[$idCat]['nombre'] ?? 'Otros', 'monto' => round($v, 2), 'normal' => round($normal, 2),
                        'pct' => (int) round(($v / $normal - 1) * 100)];
                }
            }
        }
        return $out;
    }

    /** Meses que se proyectan; la pantalla muestra 3, 6, 12 o 24. */
    private const MESES_PROXIMOS = 24;

    /**
     * Cómo cambia el mes típico cuando empieza, termina o se salta un mes cada fijo.
     *
     * @return array<string, array{ingreso:float, gastos:float, compras:array<int,float>, promedio:array<int,float>}> por mes en que cambia
     */
    private function etapasFijos(array $movs, array $fijos, array $deudas, ?string $inicio): array
    {
        $P = $this->periodoActual();
        $r = $cambios = [];
        foreach ($fijos as $f) {
            $cambios[] = $f['desde'];
            $cambios[] = $f['hasta'] !== null ? Calc::sumarMeses($f['hasta'], 1) : $P;
        }
        foreach (array_keys($this->omitidos($movs)) as $p) {
            array_push($cambios, $p, Calc::sumarMeses($p, 1));
        }
        foreach (array_unique($cambios) as $p) {
            if ($p > $P) {
                $b = $this->mesTipico($movs, $fijos, $deudas, $inicio, $p);
                $r[$p] = ['ingreso' => $b['ingreso'], 'gastos' => array_sum($b['gastos']), 'compras' => $b['compras'], 'promedio' => $b['promedio']];
            }
        }
        ksort($r);
        return $r;
    }

    /** El mes típico repetido, con los fijos que empiezan y las deudas que terminan a su tiempo. null si falta el ingreso o los gastos. */
    private function proximos(array $base, array $etapas, array $deudas, ?float $reserva, array $recordar, int $otros): ?array
    {
        if (max($base['ingreso'], 0, ...array_column($etapas, 'ingreso')) <= 0 || max($base['salidas'], 0, ...array_column($etapas, 'gastos')) <= 0) {
            return null;
        }
        $P = $this->periodoActual();
        $l = [];
        foreach ($deudas as $d) {
            $compras = round((float) ($base['compras'][$d['id']] ?? 0), 2);
            $saldo = $d['saldo'];
            // La cuota de este mes que aún no se paga ya no estará el próximo.
            if ($saldo > 0 && substr($d['proximo_pago'], 0, 7) <= $P) {
                $debe = round($saldo + Calc::interesMes($saldo, $d['tasa']) + $d['seguros'], 2);
                $saldo = round($debe - Calc::pagoMes($d['cuota'], $debe), 2);
            }
            $l[] = ['id' => $d['id'], 'nombre' => $d['nombre'], 'saldo' => $saldo, 'tasa' => $d['tasa'], 'cuota' => $d['cuota'], 'seguros' => $d['seguros'], 'compras' => $compras, 'desde' => substr($d['proximo_pago'], 0, 7)];
        }
        $extra = [];
        $promedio = $base['promedio'];
        for ($i = 1; $i <= self::MESES_PROXIMOS; $i++) {
            $p = Calc::sumarMeses($P, $i);
            $promedio = $etapas[$p]['promedio'] ?? $promedio;
            $extra[$p] = $this->pagosRecordados($recordar, $p, $promedio, $otros)['suma'];
        }
        return Calc::proyectar($base['ingreso'], array_sum($base['gastos']), $l, (float) $reserva, Calc::sumarMeses($P, 1), self::MESES_PROXIMOS, $etapas, $extra);
    }

    /** La fecha que le toca a un recordatorio en un mes, o null si no le toca. */
    private static function recuerdaEn(array $x, string $p): ?string
    {
        $f = substr($x['fecha'], 0, 7);
        $toca = $p === $f || ($p > $f && ($x['repite'] === 'mes' || ($x['repite'] === 'anio' && substr($p, 5) === substr($f, 5))));
        return $toca ? Calc::fechaEn($p, (int) substr($x['fecha'], 8, 2)) : null;
    }

    /**
     * Lo que recuerda pagar en un mes futuro. Lo que paga todos los meses ya está en su promedio: solo suma lo que pasa de él.
     *
     * @return array{suma:float, cubierto:array<int,float>, lista:list<array>} cubierto = parte del promedio que ya se ve como recordatorio
     */
    private function pagosRecordados(array $recordar, string $p, array $promedio, int $otros): array
    {
        $suma = 0.0;
        $mensual = $lista = [];
        foreach ($recordar as $x) {
            if ($x['tipo'] !== 'pagar' || $x['monto'] === null || ($fecha = self::recuerdaEn($x, $p)) === null) {
                continue;
            }
            $lista[] = ['fecha' => $fecha] + $x;
            if ($x['repite'] === 'mes') {
                $c = (int) ($x['id_categoria'] ?? $otros);
                $mensual[$c] = ($mensual[$c] ?? 0) + $x['monto'];
            } else {
                $suma += $x['monto'];
            }
        }
        $cubierto = [];
        foreach ($mensual as $c => $v) {
            $cubierto[$c] = min($v, max(0.0, $promedio[$c] ?? 0.0));
            $suma += $v - $cubierto[$c];
        }
        return ['suma' => round($suma, 2), 'cubierto' => $cubierto, 'lista' => $lista];
    }

    /**
     * Todo lo que entra y sale en un mes futuro, línea por línea: suma lo mismo que ese mes en «Próximos meses».
     *
     * @return array{periodo:string, total:?array, filas:list<array>, quitados:list<array>, cobrar:list<array>, suele:float}
     */
    private function detalleMes(string $p, array $movs, array $fijos, array $deudas, ?string $inicio, array $recordar, int $otros, array $cats, ?array $proximos): array
    {
        $b = $this->mesTipico($movs, $fijos, $deudas, $inicio, $p);
        $rec = $this->pagosRecordados($recordar, $p, $b['promedio'], $otros);
        $total = array_column($proximos['meses'] ?? [], null, 'periodo')[$p] ?? null;
        $filas = $quitados = [];
        $vigentes = array_column($this->fijosVigentes($fijos, $movs, $p), null, 'id');
        foreach ($fijos as $f) {
            $x = ['que' => 'fijo', 'id' => (int) $f['id'], 'tipo' => $f['tipo'], 'nombre' => $f['descripcion'] ?? $f['categoria'], 'icono' => $f['icono'], 'monto' => (float) $f['monto'],
                'fecha' => Calc::fechaEn($p, (int) $f['dia']), 'dia' => (int) $f['dia'], 'descripcion' => $f['descripcion'], 'categoria' => $f['categoria']];
            if (isset($vigentes[$f['id']])) {
                $filas[] = $x;
            } elseif ($f['hasta'] !== null && $f['hasta'] < $p && $f['hasta'] >= $this->periodoActual()) {
                $quitados[] = $x + ['hasta' => $f['hasta']];
            } elseif ($omitido = $this->omitidos($movs)[$p][(int) $f['id']] ?? 0) {
                $quitados[] = $x + ['id_mov' => $omitido];
            }
        }
        foreach ($rec['lista'] as $x) {
            $filas[] = ['que' => 'recordatorio', 'id' => $x['id'], 'tipo' => 'gasto', 'nombre' => $x['titulo'] . ($x['a_quien'] ? ' - ' . $x['a_quien'] : ''), 'icono' => null, 'monto' => $x['monto'], 'fecha' => $x['fecha']];
        }
        $de = array_column($deudas, null, 'id');
        foreach ($total['cuotas_de'] ?? [] as $id => $v) {
            if ($v > 0) {
                $filas[] = ['que' => 'deuda', 'id' => $id, 'tipo' => 'pago', 'nombre' => $de[$id]['nombre'], 'icono' => 'bi-credit-card', 'monto' => $v,
                    'fecha' => Calc::fechaEn($p, (int) substr($de[$id]['proximo_pago'], 8, 2)), 'tarjeta' => $de[$id]['tipo'] === 'tarjeta'];
            }
        }
        usort($filas, static fn (array $x, array $y): int => [$x['fecha'], $x['que'], $x['id']] <=> [$y['fecha'], $y['que'], $y['id']]);
        if ($b['ingreso_estable'] >= 0.005) {
            $filas[] = ['que' => 'aprox', 'tipo' => 'ingreso', 'nombre' => 'Rol de pagos y clientes fijos', 'icono' => 'bi-link-45deg', 'monto' => round($b['ingreso_estable'], 2)];
        }
        if (!$b['seguro'] && $b['ingreso_variable'] >= 0.005) {
            $filas[] = ['que' => 'aprox', 'tipo' => 'ingreso', 'nombre' => 'Otros ingresos que suele tener', 'icono' => 'bi-graph-up', 'monto' => round($b['ingreso_variable'], 2)];
        }
        arsort($b['promedio']);
        foreach ($b['promedio'] as $c => $v) {
            $v = round($v - ($rec['cubierto'][$c] ?? 0), 2);
            if ($v > 0) {
                $filas[] = ['que' => 'aprox', 'tipo' => 'gasto', 'nombre' => ($cats[$c]['nombre'] ?? 'Otros') . ': lo que suele gastar', 'icono' => $cats[$c]['icono'] ?? 'bi-tag', 'monto' => $v];
            }
        }
        $cobrar = [];
        foreach ($recordar as $x) {
            if ($x['tipo'] === 'cobrar' && $x['monto'] !== null && ($fecha = self::recuerdaEn($x, $p)) !== null) {
                $cobrar[] = ['fecha' => $fecha] + $x;
            }
        }
        return ['periodo' => $p, 'total' => $total, 'filas' => $filas, 'quitados' => $quitados, 'cobrar' => $cobrar,
            'suele' => $b['seguro'] && $b['meses'] > 0 ? round($b['ingreso_variable'], 2) : 0.0];
    }

    /**
     * Lo que recuerda pagar o cobrar en cada mes futuro, repitiendo lo que se repite.
     *
     * @return array<string, array{pagar?:float, cobrar?:float}>
     */
    private function recordadoPorMes(array $recordatorios): array
    {
        $r = [];
        foreach ($recordatorios as $x) {
            if ($x['monto'] === null || !in_array($x['tipo'], ['pagar', 'cobrar'], true)) {
                continue;
            }
            for ($i = 1; $i <= self::MESES_PROXIMOS; $i++) {
                $p = Calc::sumarMeses($this->periodoActual(), $i);
                if (self::recuerdaEn($x, $p) !== null) {
                    $r[$p][$x['tipo']] = round(($r[$p][$x['tipo']] ?? 0) + $x['monto'], 2);
                }
            }
        }
        return $r;
    }

    /**
     * Quiénes le deben, según sus ventas enlazadas: primero quien más debe vencido. «saldo» es lo que hay que cobrar
     * (con IVA) y «neto» la parte que cuenta en Mis Finanzas.
     *
     * @return list<array{nombre:string, saldo:float, neto:float, vencido:float, docs:list<array>}>
     */
    public function quienesDeben(int $idUsuario): array
    {
        $r = [];
        foreach ($this->enlaces->pendientes($idUsuario)['ventas'] as $d) {
            $k = mb_strtolower(trim($d['nombre']));
            $r[$k] ??= ['nombre' => trim($d['nombre']) ?: 'Sin nombre', 'saldo' => 0.0, 'neto' => 0.0, 'vencido' => 0.0, 'docs' => []];
            $dias = (int) round((strtotime($this->hoy . ' UTC') - strtotime($d['vence'] . ' UTC')) / 86400);
            $r[$k]['saldo'] = round($r[$k]['saldo'] + $d['saldo'], 2);
            $r[$k]['neto'] = round($r[$k]['neto'] + $d['neto'], 2);
            $r[$k]['vencido'] = round($r[$k]['vencido'] + ($dias > 0 ? $d['saldo'] : 0), 2);
            $r[$k]['docs'][] = ['documento' => $d['documento'] === 'FACTURA' ? 'Factura' : 'Recibo', 'numero' => $d['numero'], 'empresa' => $d['empresa'], 'vence' => $d['vence'], 'dias' => $dias, 'saldo' => $d['saldo']];
        }
        foreach ($r as &$c) {
            usort($c['docs'], static fn (array $a, array $b): int => $a['vence'] <=> $b['vence']);
        }
        unset($c);
        usort($r, static fn (array $a, array $b): int => [$b['vencido'], $b['saldo']] <=> [$a['vencido'], $a['saldo']]);
        return $r;
    }

    /** Saldos enlazados: lo vencido y lo que vence en cada mes. */
    private function porMes(array $docs): array
    {
        $r = ['total' => 0.0, 'vencido' => 0.0, 'n_vencidos' => 0, 'meses' => []];
        foreach ($docs as $d) {
            $r['total'] += $d['neto'];
            if ($d['vence'] < $this->hoy) {
                $r['vencido'] += $d['neto'];
                $r['n_vencidos']++;
            } else {
                $p = substr($d['vence'], 0, 7);
                $r['meses'][$p] = round(($r['meses'][$p] ?? 0) + $d['neto'], 2);
            }
        }
        ksort($r['meses']);
        return ['total' => round($r['total'], 2), 'vencido' => round($r['vencido'], 2)] + $r;
    }

    /** Lo mismo contado dos veces (a mano y enlazado) y lo que se repite sin estar marcado como fijo. */
    private function avisosEnlaces(array $movs, array $fijos, array $fuentes, array $cats): array
    {
        $out = [];
        $P = $this->periodoActual();
        $antes = Calc::sumarMeses($P, -1);
        $propio = ['rol' => 'sueldo', 'ventas' => 'ventas'];
        $tipos = array_column($fuentes, 'tipo', 'tipo');
        foreach ($fijos as $f) {
            $codigo = $cats[$f['id_categoria']]['codigo'] ?? '';
            $tipo = array_search($codigo, $propio, true);
            if ($tipo && isset($tipos[$tipo]) && ($f['hasta'] === null || $f['hasta'] >= $P)) {
                $out[] = ['tipo' => 'fijo_doble', 'nombre' => $f['descripcion'] ?? $f['categoria'], 'origen' => $tipo];
            }
        }
        $manual = $enlazado = $grupos = [];
        foreach ($movs as $m) {
            if ($m['periodo'] < $antes || $m['tipo'] === 'pago' || (float) $m['monto'] <= 0) {
                continue;
            }
            if ($m['origen'] !== null) {
                $enlazado[] = $m;
                continue;
            }
            $manual[] = $m;
            if (!$m['id_fijo']) {
                $grupos[$m['tipo'] . '|' . $m['id_categoria'] . '|' . mb_strtolower(trim((string) $m['descripcion']))][$m['periodo']][] = $m;
            }
        }
        foreach ($manual as $m) {
            foreach ($enlazado as $k => $e) {
                if ($e['tipo'] === $m['tipo'] && abs((float) $e['monto'] - (float) $m['monto']) <= (float) $m['monto'] * 0.01 + 0.005 && abs(strtotime($e['fecha']) - strtotime($m['fecha'])) <= 5 * 86400) {
                    $out[] = ['tipo' => 'doble', 'nombre' => $m['descripcion'] ?? $cats[$m['id_categoria']]['nombre'] ?? '', 'monto' => (float) $m['monto'], 'fecha' => $m['fecha'], 'enlazado' => $e['descripcion']];
                    unset($enlazado[$k]);
                    break;
                }
            }
        }
        foreach ($grupos as $g) {
            // Una sola vez en cada uno de los dos meses y por casi lo mismo. Solo ingresos y gastos fijos.
            if (count($g[$antes] ?? []) === 1 && count($g[$P] ?? []) === 1) {
                [$a, $b] = [$g[$antes][0], $g[$P][0]];
                if (($b['tipo'] === 'ingreso' || ($cats[$b['id_categoria']]['clase'] ?? '') === 'fija') && abs((float) $a['monto'] - (float) $b['monto']) <= (float) $b['monto'] * 0.1) {
                    $out[] = ['tipo' => 'parece_fijo', 'id' => (int) $b['id'], 'nombre' => $b['descripcion'] ?? $cats[$b['id_categoria']]['nombre'] ?? '', 'monto' => (float) $b['monto']];
                    break;
                }
            }
        }
        return $out;
    }

    /** Un movimiento suelto pasa a repetirse cada mes. */
    public function hacerFijo(int $idUsuario, int $id): void
    {
        $this->escribir($idUsuario, function () use ($idUsuario, $id): array {
            $m = $this->repo->movimiento($id, $idUsuario) ?? self::noExiste();
            if ($m['id_fijo'] || $m['tipo'] === 'pago') {
                return [null, '', $id];
            }
            $fijo = $this->repo->crearFijo($idUsuario, ['tipo' => $m['tipo'], 'id_categoria' => (int) $m['id_categoria'], 'id_deuda' => $m['id_deuda'] !== null ? (int) $m['id_deuda'] : null,
                'descripcion' => $m['descripcion'], 'monto' => (float) $m['monto'], 'dia' => (int) substr($m['fecha'], 8, 2), 'desde' => $m['periodo']]);
            $this->repo->actualizarMovimiento($id, $idUsuario, ['id_fijo' => $fijo]);
            return ['CREAR', 'mf_fijos', $fijo];
        });
    }

    // ─── Ideas para mejorar los ingresos ───────────────────────────────────

    /** Cuánto falta y de dónde podría salir. Nunca promete un ingreso. */
    public function ideas(int $idUsuario): array
    {
        $s = $this->situacion($idUsuario);
        $t = $s['tipico'];
        $sabe = $t['ingreso'] > 0 && $t['salidas'] > 0;
        $falta = !$sabe ? 0.0 : ($t['resultado'] < 0 ? -$t['resultado'] : max(0.0, $t['ingreso'] * Calc::AHORRO_VERDE / 100 - $t['resultado']));
        $venc = array_values(array_filter($this->enlaces->pendientes($idUsuario)['ventas'], fn (array $d): bool => $d['vence'] < $this->hoy));
        usort($venc, static fn (array $a, array $b): int => $b['saldo'] <=> $a['saldo']);

        $dia = static fn (string $f): int => intdiv((int) strtotime($f . ' 12:00:00 UTC'), 86400);
        $clientes = [];
        foreach ($this->enlaces->clientes($idUsuario) as $c) {
            $r = PronosticoCalculo::ritmoCliente(array_map($dia, $c['fechas']), $dia($this->hoy));
            if (in_array($r['lectura'], ['dejando', 'dejo'], true)) {
                $clientes[] = ['nombre' => $c['nombre'], 'cada' => $r['cada'], 'sin_comprar' => $r['sin_comprar'], 'compra' => round(array_sum($c['ventas']) / count($c['ventas']), 2)];
            }
        }
        usort($clientes, static fn (array $a, array $b): int => $b['compra'] <=> $a['compra']);
        return [
            'sabe' => $sabe, 'meta' => $t['resultado'] < 0 ? 'equilibrio' : 'ahorro', 'falta' => round($falta, 2), 'semana' => (float) ceil($falta * 12 / 52),
            'vencidas' => ['n' => count($venc), 'saldo' => round(array_sum(array_column($venc, 'saldo')), 2), 'neto' => round(array_sum(array_column($venc, 'neto')), 2), 'lista' => array_slice($venc, 0, 5)],
            'clientes' => array_slice($clientes, 0, 5), 'n_clientes' => count($clientes),
            'ventas' => (bool) array_filter($this->enlaces->fuentes($idUsuario), static fn (array $f): bool => $f['tipo'] === 'ventas'),
        ];
    }

    // ─── Plan de deudas ────────────────────────────────────────────────────

    private function plan(array $lista, float $extra): array
    {
        $activas = array_values(array_filter($lista, static fn (array $d): bool => $d['saldo'] > 0));
        $sinTasa = array_values(array_map(static fn (array $d): string => $d['nombre'], array_filter($activas, static fn (array $d): bool => $d['tasa'] === null)));
        $plan = ['extra' => $extra, 'sin_tasa' => $sinTasa, 'total' => round(array_sum(array_column($activas, 'saldo')), 2), 'opciones' => []];
        if (!$activas) {
            return $plan;
        }
        // Sin interés anotado, lo que debe ya lo incluye: se paga tal cual, sin sumar más.
        $nombres = array_column($activas, 'nombre', 'id');
        foreach (['actual' => null, 'interes' => 'interes', 'saldo' => 'saldo'] as $k => $metodo) {
            $r = Calc::planDeudas($activas, $metodo === null ? 0.0 : $extra, $metodo);
            asort($r['fin']);
            $plan['opciones'][$k] = [
                'meses' => $r['meses'], 'interes' => $r['interes'],
                'primera' => $r['fin'] ? ['nombre' => $nombres[array_key_first($r['fin'])], 'mes' => reset($r['fin'])] : null,
                'orden' => array_map(static fn (int $id): string => $nombres[$id], $r['orden']),
            ];
        }
        return $plan;
    }

    public function planConExtra(int $idUsuario, mixed $extra): array
    {
        return $this->plan($this->situacion($idUsuario)['deudas'], $this->rules->monto($extra, 'el valor extra', true));
    }

    // ─── ¿Qué pasa si…? ────────────────────────────────────────────────────

    /** No guarda nada. Si falta el ingreso, se puede enviar uno solo para la consulta. */
    public function simular(int $idUsuario, array $d): array
    {
        $tipo   = $this->rules->opcion($d['tipo'] ?? '', MisFinanzasRules::TIPOS_SIMULACION, 'Elija qué quiere consultar.');
        if ($tipo === 'unir') {
            return $this->unirDeudas($idUsuario, $d);
        }
        if ($tipo === 'cuanto') {
            return $this->cuantoPedir($idUsuario, $d);
        }
        if ($tipo === 'cobro') {
            $s = $this->situacion($idUsuario);
            $deben = $s['por_cobrar']['total'];
            foreach ($s['recordatorios'] as $x) {
                $deben += $x['tipo'] === 'cobrar' ? (float) $x['monto'] : 0;
            }
            $deben = round($deben, 2);
            if (trim((string) ($d['monto'] ?? '')) !== '') {
                $monto = $this->rules->monto($d['monto'], 'cuánto cobraría');
            } elseif (($monto = $deben) < 0.01) {
                throw new \InvalidArgumentException('No tiene nada anotado por cobrar. Escriba cuánto cobraría.');
            }
            return Calc::cobro($s, $monto) + ['falta' => null, 'deben' => $deben, 'preliminar' => $s['preliminar'], 'sin_gastos' => $s['tipico']['salidas'] <= 0];
        }
        $cambio = ['tipo' => $tipo, 'monto' => $this->rules->monto($d['monto'] ?? null)];
        if (in_array($tipo, ['compra', 'prestamo'], true)) {
            $cambio['cuotas'] = $this->rules->plazo($d['plazo'] ?? 1);
            $cambio['tasa']   = $this->rules->tasa($d['tasa'] ?? null) ?? 0.0;
        }
        $s = $this->situacion($idUsuario);
        $ingreso = $s['tipico']['ingreso'];
        if ($ingreso <= 0) {
            if (trim((string) ($d['ingreso'] ?? '')) === '') {
                return ['falta' => 'ingreso'];
            }
            $ingreso = $this->rules->monto($d['ingreso'], 'su ingreso');
        }
        return Calc::simular(['ingreso' => $ingreso, 'salidas' => $s['tipico']['salidas'], 'cuotas' => $s['tipico']['cuotas'], 'reserva' => $s['reserva']], $cambio)
            + ['falta' => null, 'preliminar' => $s['preliminar'], 'ingreso' => $ingreso, 'sin_gastos' => $s['tipico']['salidas'] <= 0,
                'seguro' => $s['tipico']['seguro'], 'otros' => $s['tipico']['otros']];
    }

    /** Cuotas que faltan de las deudas sin interés anotado: con ellas se sabe cuánto interés hay en la cuota. Solo para la consulta. */
    private function cuotasQueFaltan(array $d): array
    {
        return array_map(fn (mixed $v): int => $this->rules->plazo($v), array_filter((array) ($d['faltan'] ?? []), static fn (mixed $v): bool => is_scalar($v) && trim((string) $v) !== ''));
    }

    /** @return array{0:array, 1:list<array>, 2:list<array>, 3:list<string>} todas, las que se cancelan, intereses hallados y las que ya lo incluyen */
    private function deudasElegidas(array $lista, array $ids, array $faltan): array
    {
        $halladas = [];
        foreach ($lista as &$x) {
            if ($x['tasa'] === null && isset($faltan[$x['id']]) && $x['saldo'] > 0 && in_array($x['id'], $ids, true)) {
                $x['tasa'] = Calc::tasaDe($x['saldo'], $x['cuota'] - $x['seguros'], $faltan[$x['id']])
                    ?? throw new \InvalidArgumentException('Revise las cuotas que faltan de ' . $x['nombre'] . ': para lo que debe, sumarían demasiado interés.');
                if ($x['tasa'] > 0) {
                    $halladas[] = ['nombre' => $x['nombre'], 'tasa' => $x['tasa']];
                }
                $m = Calc::amortizar($x['saldo'], $x['tasa'], $x['cuota'], $x['seguros'])['meses'];
                $x['termina'] = $m ? Calc::sumarMeses(substr($x['proximo_pago'], 0, 7), $m - 1) : null;
            }
        }
        unset($x);
        $unir = array_values(array_filter($lista, static fn (array $x): bool => $x['saldo'] > 0 && in_array($x['id'], $ids, true)));
        if (!$unir) {
            throw new \InvalidArgumentException('Elija al menos una deuda para cancelar con el préstamo.');
        }
        // Sin interés, lo que debe es la suma de las cuotas que faltan: ya lo incluye.
        $incluidas = array_column(array_filter($unir, static fn (array $x): bool => (float) $x['tasa'] <= 0), 'nombre');
        return [$lista, $unir, $halladas, $incluidas];
    }

    /** Cuánto préstamo se necesita para dejar una sola deuda. El interés del préstamo es opcional. */
    private function cuantoPedir(int $idUsuario, array $d): array
    {
        $ids = array_map('intval', (array) ($d['deudas'] ?? []));
        $costo = fn (string $k, string $campo): float => trim((string) ($d[$k] ?? '')) === '' ? 0.0 : $this->rules->monto($d[$k], $campo, true);
        $gastos = $costo('gastos', 'los costos del préstamo');
        $cancelar = $costo('cancelar', 'el costo por cancelar antes');
        $tasa = $this->rules->tasa($d['tasa'] ?? null);
        $faltan = $this->cuotasQueFaltan($d);
        $s = $this->situacion($idUsuario, null, function (array $lista, array $base) use ($ids, $tasa, $gastos, $cancelar, $faltan): array {
            [, $unir, $halladas, $incluidas] = $this->deudasElegidas($lista, $ids, $faltan);
            $sinEsas = $base['salidas'];
            foreach ($unir as $x) {
                $sinEsas -= $base['deudas'][$x['id']]['monto'] ?? 0;
            }
            return Calc::cuanto($unir, $tasa, $gastos, $cancelar) + ['deudas' => array_map(static fn (array $x): array => ['nombre' => $x['nombre'], 'saldo' => $x['saldo'], 'cuota' => $x['cuota']], $unir),
                'halladas' => $halladas, 'incluidas' => $incluidas, 'sin_esas' => round($sinEsas, 2)];
        });
        $r = $s['consulta'];
        $t = $s['tipico'];
        // Lo que queda en un mes normal sin esas cuotas: hasta ahí alcanza para la nueva.
        $hay = Calc::semaforo($t['ingreso'], $t['salidas'], $t['cuotas'], $s['reserva'])['estado'] !== null;
        $r['alcanza'] = $hay ? round($t['ingreso'] - $r['sin_esas'], 2) : null;
        unset($r['sin_esas']);
        return $r + ['falta' => null, 'preliminar' => $s['preliminar'], 'seguro' => $t['seguro']];
    }

    /** ¿Conviene cancelar varias deudas con un solo préstamo? No guarda nada. */
    private function unirDeudas(int $idUsuario, array $d): array
    {
        $ids = array_map('intval', (array) ($d['deudas'] ?? []));
        $opcional = fn (string $k, string $campo, bool $cero = true): ?float => trim((string) ($d[$k] ?? '')) === '' ? null : $this->rules->monto($d[$k], $campo, $cero);
        $n = ['monto' => $opcional('monto', 'cuánto le prestan', false), 'tasa' => $this->rules->tasa($d['tasa'] ?? null), 'plazo' => $this->rules->plazo($d['plazo'] ?? ''),
            'cuota' => $opcional('cuota_banco', 'la cuota que le ofrecen', false), 'gastos' => $opcional('gastos', 'los costos del préstamo') ?? 0.0, 'cancelar' => $opcional('cancelar', 'el costo por cancelar antes') ?? 0.0];
        if ($n['tasa'] === null) {
            throw new \InvalidArgumentException('Escriba el interés anual del préstamo nuevo.');
        }
        $P = $this->periodoActual();
        $faltan = $this->cuotasQueFaltan($d);
        $s = $this->situacion($idUsuario, null, function (array $lista, array $base, callable $proyectar) use ($ids, $n, $P, $faltan): array {
            [$lista, $unir, $halladas, $incluidas] = $this->deudasElegidas($lista, $ids, $faltan);
            $r = Calc::unir($unir, $n);
            // El mes normal con el préstamo en lugar de esas deudas. Lo que compra con una tarjeta sigue en sus gastos.
            $salidas = $base['salidas'] + $r['cuota'];
            $cuotas = $base['cuotas'] + $r['cuota'];
            foreach ($unir as $x) {
                $salidas -= $base['deudas'][$x['id']]['monto'] ?? 0;
                $cuotas -= $base['cuotas_de'][$x['id']] ?? 0;
            }
            $nuevas = array_map(static fn (array $x): array => in_array($x['id'], array_column($unir, 'id'), true) ? ['saldo' => 0.0] + $x : $x, $lista);
            $nuevas[] = ['id' => 0, 'nombre' => 'Préstamo nuevo', 'saldo' => $r['monto'], 'tasa' => $n['tasa'], 'cuota' => $r['cuota'], 'seguros' => $r['seguros'], 'proximo_pago' => Calc::sumarMeses($P, 1) . '-01'];
            $cortos = static fn (?array $p): ?int => $p === null ? null : count(array_filter($p['meses'], static fn (array $m): bool => $m['resultado'] < 0));
            return $r + ['incluidas' => $incluidas, 'halladas' => $halladas, 'salidas' => round($salidas, 2), 'cuotas' => round(max(0.0, $cuotas), 2), 'cortos' => [$cortos($proyectar($lista)), $cortos($proyectar($nuevas))],
                'tarjetas' => array_column(array_filter($unir, static fn (array $x): bool => $x['tipo'] === 'tarjeta'), 'nombre'),
                'termina' => [$r['hoy']['meses'] === null ? null : max(array_column($unir, 'termina')), Calc::sumarMeses($P, $r['plazo'])]];
        });
        $r = $s['consulta'] + ['falta' => null];
        $t = $s['tipico'];
        $reserva = $s['reserva'] !== null ? max(0.0, $s['reserva'] - $r['poner']) : null;
        $antes = Calc::semaforo($t['ingreso'], $t['salidas'], $t['cuotas'], $s['reserva']);
        $despues = Calc::semaforo($t['ingreso'], $r['salidas'], $r['cuotas'], $reserva);
        // Más rápido y barato, pero solo sirve si puede pagar esa cuota.
        if ($r['veredicto'] === 'rapido' && $despues['estado'] !== null && ($despues['resultado'] < 0 || $despues['indicadores']['cuotas']['estado'] === 'rojo')) {
            $r['veredicto'] = 'no_alcanza';
        }
        return $r + ['antes' => $antes, 'despues' => $despues, 'preliminar' => $s['preliminar'], 'seguro' => $t['seguro'], 'otros' => $t['otros']];
    }
}
