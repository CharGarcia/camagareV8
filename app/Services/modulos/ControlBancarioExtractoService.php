<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ControlBancarioExtractoRepository;
use App\repositories\modulos\ControlBancarioRepository;
use App\Rules\modulos\ControlBancarioExtractoRules;
use App\Rules\modulos\ControlBancarioRules;
use App\Services\ConciliacionPerfilService;
use App\Services\GuardadoUnicoService;
use App\Services\LogSistemaService;
use App\Services\ReportService;

/**
 * Carga del estado de cuenta en Conciliación Bancaria (fase 1, 14-12-2026).
 *
 * 1. cargar(): lee el extracto (Excel/CSV/PDF) con un formato de banco que distinga entradas y
 *    salidas (ConciliacionImportService::parsearMovimientos), guarda la carga en borrador y propone
 *    el cruce de cada línea con un cobro/pago de la cuenta (proponerCruces()).
 * 2. El usuario revisa: confirma, cruza a mano (uno o varios movimientos que sumen la línea),
 *    quita el cruce o ignora la línea con un motivo.
 * 3. aplicar(): registra la Fecha Banco (= fecha de la línea del banco) de cada movimiento de las
 *    líneas confirmadas, todo en una transacción, por el mismo camino que la ventana Clasificar
 *    Movimiento (ControlBancarioService::fijarFechaBancoEnTransaccion).
 * 4. anular(): devuelve las Fechas Banco a como estaban antes de aplicar.
 *
 * Nunca se cruza solo: todo cruce automático queda «sugerido» hasta que el usuario lo confirma.
 */
class ControlBancarioExtractoService
{
    private const MODULO_GUARDADO = 'control_bancario_extracto';

    private ControlBancarioExtractoRepository $repo;
    private ControlBancarioExtractoRules $rules;
    private ControlBancarioService $cbService;
    private LogSistemaService $log;

    public function __construct(
        ?ControlBancarioExtractoRepository $repo = null,
        ?ControlBancarioService $cbService = null,
        ?LogSistemaService $log = null
    ) {
        $this->repo = $repo ?? new ControlBancarioExtractoRepository();
        $this->rules = new ControlBancarioExtractoRules();
        $this->log = $log ?? new LogSistemaService();
        $this->cbService = $cbService ?? new ControlBancarioService(
            new ControlBancarioRepository(),
            new ControlBancarioRules(),
            $this->log,
            new ReportService()
        );
    }

    public function disponible(): bool
    {
        try {
            return $this->repo->tablasDisponibles();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function exigirDisponible(): void
    {
        if (!$this->disponible()) {
            throw new \RuntimeException('Falta aplicar en la base de datos el script database/2026-12-14_control_bancario_extractos.sql.');
        }
    }

    /**
     * Formatos de banco que sirven para conciliar la cuenta (leen entradas y salidas), los del banco
     * de la cuenta primero. Cada uno lleva `es_del_banco`.
     */
    public function getFormatosParaCuenta(int $idEmpresa, int $idFormaPago): array
    {
        $forma = (new ControlBancarioRepository())->getFormaBancaria($idFormaPago, $idEmpresa);
        $idBanco = (int) ($forma['id_banco'] ?? 0);
        $out = [];
        $perfiles = new ConciliacionPerfilService();
        foreach ($perfiles->getActivos() as $p) {
            // El listado de activos no trae el mapeo: se lee el perfil completo (son pocos).
            $completo = $perfiles->getActivoPorId((int) $p['id']);
            if (!$completo || !ConciliacionImportService::leeSalidas($completo)) {
                continue;
            }
            $p['es_del_banco'] = $idBanco > 0 && (int) ($p['id_banco'] ?? 0) === $idBanco;
            $p['generico'] = empty($p['id_banco']);
            if (!$p['es_del_banco'] && !$p['generico']) {
                continue;
            }
            $out[] = [
                'id' => (int) $p['id'],
                'nombre_perfil' => $p['nombre_perfil'],
                'tipo_archivo' => $p['tipo_archivo'],
                'es_del_banco' => $p['es_del_banco'],
            ];
        }
        usort($out, static fn ($a, $b) => [$b['es_del_banco'], $a['nombre_perfil']] <=> [$a['es_del_banco'], $b['nombre_perfil']]);
        return $out;
    }

    public function listar(int $idEmpresa, int $idFormaPago): array
    {
        if (!$this->disponible()) {
            return [];
        }
        return $this->repo->listarExtractos($idEmpresa, $idFormaPago);
    }

    // ── 1. Carga ─────────────────────────────────────────────────────────────

    /**
     * @return array{id:int, ya_existia:bool}
     */
    public function cargar(int $idEmpresa, int $idUsuario, int $idFormaPago, int $idPerfil, array $file, ?string $saldoFinalManual, ?string $token): array
    {
        $this->exigirDisponible();
        $forma = (new ControlBancarioRepository())->getFormaBancaria($idFormaPago, $idEmpresa);
        if (!$forma) {
            throw new \InvalidArgumentException('La cuenta bancaria seleccionada no es válida.');
        }

        $extension = $this->rules->validarArchivo($file);
        $perfil = (new ConciliacionPerfilService())->getActivoPorId($idPerfil);
        $this->rules->validarPerfil($perfil, $extension);

        $ruta = (string) $file['tmp_name'];
        $hashArchivo = hash_file('sha256', $ruta) ?: hash('sha256', (string) $file['name']);
        $leido = (new ConciliacionImportService())->parsearMovimientos($perfil, $ruta);
        $filas = $leido['filas'];
        $this->rules->validarLineasLeidas($filas);

        [$saldoInicial, $saldoFinal] = $this->saldosDelExtracto($filas);
        if ($saldoFinalManual !== null && trim($saldoFinalManual) !== '' && is_numeric(str_replace(',', '', $saldoFinalManual))) {
            $saldoFinal = round((float) str_replace(',', '', $saldoFinalManual), 2);
            $saldoInicial = round($saldoFinal - array_sum(array_column($filas, 'monto')), 2);
        }

        $fechas = array_column($filas, 'fecha');
        $creditos = 0.0;
        $debitos = 0.0;
        foreach ($filas as $f) {
            if ($f['monto'] > 0) {
                $creditos += $f['monto'];
            } else {
                $debitos += -$f['monto'];
            }
        }

        $this->repo->beginTransaction();
        try {
            $previo = (new GuardadoUnicoService())->previo($token, $idEmpresa, self::MODULO_GUARDADO);
            if ($previo) {
                $this->repo->rollBack();
                return ['id' => $previo['id_registro'], 'ya_existia' => true];
            }
            $this->repo->lockCuenta($idEmpresa, $idFormaPago);
            $mismo = $this->repo->getExtractoPorHash($idEmpresa, $idFormaPago, $hashArchivo);
            if ($mismo) {
                throw new \InvalidArgumentException(sprintf(
                    'Este archivo ya se cargó el %s (carga N.º %d). Ábrala desde «Cargas anteriores» o anúlela antes de volver a subirlo.',
                    date('d-m-Y H:i:s', strtotime((string) $mismo['created_at'])), (int) $mismo['id']
                ));
            }

            $idExtracto = $this->repo->crearExtracto([
                'id_empresa' => $idEmpresa,
                'id_forma_pago' => $idFormaPago,
                'id_perfil' => $idPerfil,
                'nombre_archivo' => (string) $file['name'],
                'hash_archivo' => $hashArchivo,
                'fecha_desde' => min($fechas),
                'fecha_hasta' => max($fechas),
                'saldo_inicial_banco' => $saldoInicial,
                'saldo_final_banco' => $saldoFinal,
                'total_creditos' => round($creditos, 2),
                'total_debitos' => round($debitos, 2),
                'total_lineas' => count($filas),
                'usuario_id' => $idUsuario,
            ]);

            // Huella de cada línea: la misma línea en otra carga vigente (extractos que se solapan)
            // queda como «duplicada» y no se vuelve a cruzar.
            $hashes = [];
            $repeticiones = [];
            foreach ($filas as $i => $f) {
                $base = implode('|', [
                    $idFormaPago, $f['fecha'], number_format((float) $f['monto'], 2, '.', ''),
                    mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $f['descripcion']))),
                    (string) ($f['referencia'] ?? ''),
                ]);
                $repeticiones[$base] = ($repeticiones[$base] ?? 0) + 1;
                $hashes[$i] = hash('sha256', $base . '|' . $repeticiones[$base]);
            }
            $enOtras = $this->repo->hashesEnOtrasCargas($idEmpresa, $idFormaPago, array_values($hashes), $idExtracto);

            foreach ($filas as $i => $f) {
                $this->repo->insertarLinea([
                    'id_empresa' => $idEmpresa,
                    'id_extracto' => $idExtracto,
                    'orden' => $i + 1,
                    'fecha' => $f['fecha'],
                    'descripcion' => $f['descripcion'],
                    'referencia' => $f['referencia'] ?? null,
                    'monto' => $f['monto'],
                    'saldo_banco' => $f['saldo'] ?? null,
                    'hash_linea' => $hashes[$i],
                    'estado' => isset($enOtras[$hashes[$i]]) ? 'duplicada' : 'sin_cruce',
                    'regla' => isset($enOtras[$hashes[$i]]) ? 'carga ' . $enOtras[$hashes[$i]] : null,
                    'usuario_id' => $idUsuario,
                ]);
            }

            $this->proponerCruces($idEmpresa, $idUsuario, $idExtracto);

            (new GuardadoUnicoService())->registrar($token, $idEmpresa, self::MODULO_GUARDADO, $idExtracto, null, $idUsuario);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        $this->log->registrar($idUsuario, $idEmpresa, 'crear', 'control_bancario_extractos', $idExtracto, null,
            $this->repo->getExtracto($idExtracto, $idEmpresa));

        return ['id' => $idExtracto, 'ya_existia' => false];
    }

    /**
     * Saldo inicial y final según el banco, a partir de la columna de saldo (si el formato la lee).
     * El extracto puede venir en orden ascendente o descendente de fecha: el saldo final es el de
     * la línea más reciente. Sin columna de saldo: [null, null].
     *
     * @return array{0:?float, 1:?float}
     */
    private function saldosDelExtracto(array $filas): array
    {
        $conSaldo = array_values(array_filter($filas, static fn ($f) => ($f['saldo'] ?? null) !== null));
        if (!$conSaldo) {
            return [null, null];
        }
        $primera = $filas[0]['fecha'];
        $ultima = $filas[count($filas) - 1]['fecha'];
        $descendente = $primera > $ultima;
        $final = $descendente ? $conSaldo[0]['saldo'] : $conSaldo[count($conSaldo) - 1]['saldo'];
        $inicial = round((float) $final - array_sum(array_column($filas, 'monto')), 2);
        return [$inicial, round((float) $final, 2)];
    }

    // ── Cruce automático ─────────────────────────────────────────────────────

    /** Monto con signo del movimiento del sistema: + entra (debe), - sale (haber). */
    private static function montoMovimiento(array $m): float
    {
        return round((float) $m['debe'] - (float) $m['haber'], 2);
    }

    private static function clave(array $m): string
    {
        return $m['origen_tipo'] . ':' . $m['origen_id'];
    }

    private static function dias(string $a, string $b): int
    {
        return (int) round((strtotime(substr($a, 0, 10)) - strtotime(substr($b, 0, 10))) / 86400);
    }

    /** Texto en minúsculas, sin tildes ni signos, para comparar nombres. */
    private static function normalizarTexto(string $t): string
    {
        $t = mb_strtolower($t);
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $t));
    }

    /** Números de 4+ dígitos (sin ceros a la izquierda) de la referencia y la descripción del banco. */
    private static function numerosDeLinea(array $l): array
    {
        preg_match_all('/\d{3,}/', ($l['referencia'] ?? '') . ' ' . ($l['descripcion'] ?? ''), $m);
        return array_values(array_unique(array_filter(array_map(static fn ($n) => ltrim($n, '0'), $m[0]))));
    }

    /** ¿El nombre del tercero del movimiento aparece en la descripción del banco? */
    private static function terceroEnDescripcion(array $l, array $m): bool
    {
        $desc = ' ' . self::normalizarTexto((string) $l['descripcion']) . ' ';
        foreach ([$m['nombre_entidad'] ?? '', $m['beneficiario_cheque'] ?? ''] as $nombre) {
            $palabras = array_filter(explode(' ', self::normalizarTexto((string) $nombre)), static fn ($p) => strlen($p) >= 4);
            if (!$palabras) {
                continue;
            }
            $encontradas = 0;
            foreach ($palabras as $p) {
                if (str_contains($desc, ' ' . $p . ' ')) {
                    $encontradas++;
                }
            }
            if ($encontradas >= min(2, count($palabras))) {
                return true;
            }
        }
        return false;
    }

    /**
     * Puntaje del cruce línea ↔ movimiento (0 = no es candidato) y la regla que lo explica.
     * Siempre exige el mismo monto con el mismo signo.
     *
     * @return array{0:int, 1:string}
     */
    private function puntaje(array $l, array $m): array
    {
        if (abs(round((float) $l['monto'] - self::montoMovimiento($m), 2)) >= 0.005) {
            return [0, ''];
        }
        $fechaLinea = (string) $l['fecha'];
        $fechaDoc = substr((string) $m['fecha_asiento'], 0, 10);
        $esCheque = ($m['tipo_transaccion'] ?? '') === 'CHEQUE';
        $tol = ControlBancarioExtractoRules::DIAS_TOLERANCIA;

        $puntos = 0;
        $regla = '';
        if ($esCheque) {
            // Un cheque se cobra el día que se giró o después (posfechado: desde su fecha).
            if (self::dias($fechaLinea, $fechaDoc) < -$tol) {
                return [0, ''];
            }
            $numCheque = ltrim((string) preg_replace('/\D/', '', (string) ($m['numero_cheque'] ?? '')), '0');
            if ($numCheque !== '' && in_array($numCheque, self::numerosDeLinea($l), true)) {
                $puntos = 100;
                $regla = 'cheque';
            } else {
                $puntos = 40;
                $regla = 'monto_cheque';
            }
        } else {
            $d = abs(self::dias($fechaLinea, $fechaDoc));
            if ($d > $tol) {
                return [0, ''];
            }
            $puntos = $d === 0 ? 80 : 60 - $d;
            $regla = $d === 0 ? 'monto_fecha' : 'monto_fecha_cercana';
            // Número de documento/referencia del cobro en la descripción del banco.
            $ref = ltrim((string) preg_replace('/\D/', '', (string) ($m['documento_referencia'] ?? '')), '0');
            if (strlen($ref) >= 4 && in_array($ref, self::numerosDeLinea($l), true)) {
                $puntos += 20;
                $regla .= '+ref';
            }
        }
        if (self::terceroEnDescripcion($l, $m)) {
            $puntos += 15;
            $regla .= '+tercero';
        }
        if (!empty($m['fecha_banco_manual']) && substr((string) $m['fecha_banco_manual'], 0, 10) === $fechaLinea) {
            $puntos += 5;
        }
        return [$puntos, $regla];
    }

    /**
     * Movimientos de la cuenta que se pueden cruzar con esta carga: los del período del extracto
     * (± tolerancia) y los cheques sin cobrar de los meses anteriores, menos los que ya están
     * cruzados en otra carga vigente. Indexados por "tipo:id".
     */
    private function movimientosDisponibles(int $idEmpresa, array $extracto): array
    {
        $tol = ControlBancarioExtractoRules::DIAS_TOLERANCIA;
        $desde = date('Y-m-d', strtotime($extracto['fecha_desde'] . " -{$tol} days"));
        $hasta = date('Y-m-d', strtotime($extracto['fecha_hasta'] . " +{$tol} days"));
        $desdeCheques = date('Y-m-d', strtotime($extracto['fecha_desde'] . ' -' . ControlBancarioExtractoRules::DIAS_CHEQUES . ' days'));

        $movs = $this->cbService->getMovimientosParaCruce($idEmpresa, (int) $extracto['id_forma_pago'], $desde, $hasta, $desdeCheques);
        $usados = $this->repo->origenesCruzadosEnOtrasCargas($idEmpresa, (int) $extracto['id_forma_pago'], (int) $extracto['id']);

        $out = [];
        foreach ($movs as $m) {
            $k = self::clave($m);
            if (!isset($usados[$k])) {
                $out[$k] = $m;
            }
        }
        return $out;
    }

    /**
     * Propone el cruce de las líneas sin cruce de la carga. Uno a uno, el de mayor puntaje primero.
     * Si dos movimientos empatan, la línea queda «ambigua» (elige el usuario), salvo que el empate
     * sea entre líneas idénticas del banco: ahí da igual cuál con cuál y se reparten en orden.
     */
    private function proponerCruces(int $idEmpresa, int $idUsuario, int $idExtracto): void
    {
        $extracto = $this->repo->getExtracto($idExtracto, $idEmpresa);
        $lineas = array_values(array_filter(
            $this->repo->getLineas($idExtracto, $idEmpresa),
            static fn ($l) => $l['estado'] === 'sin_cruce'
        ));
        if (!$lineas) {
            return;
        }
        $movs = $this->movimientosDisponibles($idEmpresa, $extracto);
        $tomados = [];
        foreach ($this->repo->getCruces($idExtracto, $idEmpresa) as $c) {
            $tomados[$c['origen_tipo'] . ':' . $c['origen_id']] = true;
        }

        // Candidatos de cada línea, del mejor al peor.
        $cands = [];
        foreach ($lineas as $l) {
            $lista = [];
            foreach ($movs as $k => $m) {
                [$p, $regla] = $this->puntaje($l, $m);
                if ($p > 0) {
                    $lista[] = ['k' => $k, 'p' => $p, 'regla' => $regla, 'fecha' => (string) $m['fecha_asiento']];
                }
            }
            usort($lista, static fn ($a, $b) => [$b['p'], $a['fecha'], $a['k']] <=> [$a['p'], $b['fecha'], $b['k']]);
            $cands[(int) $l['id']] = $lista;
        }

        // Líneas idénticas del banco (misma fecha y monto): un empate entre ellas no es ambiguo.
        $gemelas = [];
        foreach ($lineas as $l) {
            $gemelas[$l['fecha'] . '|' . $l['monto']] = ($gemelas[$l['fecha'] . '|' . $l['monto']] ?? 0) + 1;
        }

        usort($lineas, static function ($a, $b) use ($cands) {
            $pa = $cands[(int) $a['id']][0]['p'] ?? 0;
            $pb = $cands[(int) $b['id']][0]['p'] ?? 0;
            return [$pb, (int) $a['orden']] <=> [$pa, (int) $b['orden']];
        });

        foreach ($lineas as $l) {
            $libres = array_values(array_filter($cands[(int) $l['id']], static fn ($c) => !isset($tomados[$c['k']])));
            if (!$libres) {
                continue;
            }
            $mejor = $libres[0];
            $empatados = count(array_filter($libres, static fn ($c) => $c['p'] === $mejor['p']));
            $esGemela = ($gemelas[$l['fecha'] . '|' . $l['monto']] ?? 1) > 1;
            if ($empatados > 1 && !$esGemela) {
                $this->repo->actualizarLinea((int) $l['id'], $idEmpresa, 'ambiguo', $mejor['regla'], null, $idUsuario);
                continue;
            }
            $m = $movs[$mejor['k']];
            $this->repo->insertarCruce($idEmpresa, $idExtracto, (int) $l['id'], $m['origen_tipo'], (int) $m['origen_id'], self::montoMovimiento($m), $idUsuario);
            $this->repo->actualizarLinea((int) $l['id'], $idEmpresa, 'sugerido', $mejor['regla'], null, $idUsuario);
            $tomados[$mejor['k']] = true;
        }
    }

    // ── Detalle para la ventana de cruce ─────────────────────────────────────

    /**
     * Todo lo que muestra la ventana: la carga, sus líneas (con los movimientos cruzados), los
     * movimientos del sistema del período sin línea del banco y la comparación de saldos.
     */
    public function getDetalle(int $idEmpresa, int $idExtracto): array
    {
        $this->exigirDisponible();
        $x = $this->repo->getExtracto($idExtracto, $idEmpresa);
        if (!$x) {
            throw new \InvalidArgumentException('La carga indicada no existe.');
        }
        $lineas = $this->repo->getLineas($idExtracto, $idEmpresa);
        $cruces = $this->repo->getCruces($idExtracto, $idEmpresa);

        // Datos de los movimientos: los disponibles más los ya cruzados en esta carga (que
        // pueden haber quedado fuera de la ventana de fechas, p. ej. tras aplicar).
        $movs = $this->movimientosDisponibles($idEmpresa, $x);
        $faltan = [];
        foreach ($cruces as $c) {
            if (!isset($movs[$c['origen_tipo'] . ':' . $c['origen_id']])) {
                $faltan[] = $c;
            }
        }
        if ($faltan) {
            $tol = ControlBancarioExtractoRules::DIAS_TOLERANCIA;
            $amplio = $this->cbService->getMovimientosParaCruce(
                $idEmpresa, (int) $x['id_forma_pago'],
                date('Y-m-d', strtotime($x['fecha_desde'] . ' -' . ControlBancarioExtractoRules::DIAS_CHEQUES . ' days')),
                date('Y-m-d', strtotime($x['fecha_hasta'] . " +{$tol} days")),
                date('Y-m-d', strtotime($x['fecha_desde'] . ' -' . ControlBancarioExtractoRules::DIAS_CHEQUES . ' days'))
            );
            foreach ($amplio as $m) {
                $movs[self::clave($m)] ??= $m;
            }
        }

        $crucesPorLinea = [];
        $cruzados = [];
        foreach ($cruces as $c) {
            $k = $c['origen_tipo'] . ':' . $c['origen_id'];
            $cruzados[$k] = true;
            $crucesPorLinea[(int) $c['id_linea']][] = [
                'id' => (int) $c['id'],
                'origen_tipo' => $c['origen_tipo'],
                'origen_id' => (int) $c['origen_id'],
                'monto' => (float) $c['monto'],
                'aplicado' => in_array($c['aplicado'], [true, 't', '1', 1], true),
                'documento_creado' => in_array($c['documento_creado'] ?? false, [true, 't', '1', 1], true),
                'mov' => isset($movs[$k]) ? $this->resumenMovimiento($movs[$k]) : null,
            ];
        }

        $outLineas = [];
        $conteo = ['cruzadas' => 0, 'solo_banco' => 0, 'ignoradas' => 0, 'duplicadas' => 0, 'sugeridas' => 0];
        foreach ($lineas as $l) {
            $estado = $l['estado'];
            if (in_array($estado, ['sugerido', 'confirmado'], true)) {
                $conteo['cruzadas']++;
                if ($estado === 'sugerido') {
                    $conteo['sugeridas']++;
                }
            } elseif ($estado === 'ignorado') {
                $conteo['ignoradas']++;
            } elseif ($estado === 'duplicada') {
                $conteo['duplicadas']++;
            } else {
                $conteo['solo_banco']++;
            }
            $outLineas[] = [
                'id' => (int) $l['id'],
                'orden' => (int) $l['orden'],
                'fecha' => $l['fecha'],
                'descripcion' => $l['descripcion'],
                'referencia' => $l['referencia'],
                'monto' => (float) $l['monto'],
                'saldo_banco' => $l['saldo_banco'] !== null ? (float) $l['saldo_banco'] : null,
                'estado' => $estado,
                'regla' => $l['regla'],
                'motivo_ignorado' => $l['motivo_ignorado'],
                'cruces' => $crucesPorLinea[(int) $l['id']] ?? [],
            ];
        }

        // Solo en el sistema: lo del período del extracto que ninguna línea cruzó. Los cheques
        // todavía sin cobrar girados hasta el fin del extracto son «en circulación».
        $soloSistema = [];
        foreach ($movs as $k => $m) {
            if (isset($cruzados[$k])) {
                continue;
            }
            $fechaDoc = substr((string) $m['fecha_asiento'], 0, 10);
            $esChequePendiente = ($m['tipo_transaccion'] ?? '') === 'CHEQUE' && empty($m['fecha_banco_manual']);
            $enPeriodo = $fechaDoc >= $x['fecha_desde'] && $fechaDoc <= $x['fecha_hasta'];
            if ($esChequePendiente ? $fechaDoc > $x['fecha_hasta'] : !$enPeriodo) {
                continue;
            }
            $r = $this->resumenMovimiento($m);
            $r['en_circulacion'] = $esChequePendiente;
            $soloSistema[] = $r;
        }
        usort($soloSistema, static fn ($a, $b) => [$a['fecha'], $a['clave']] <=> [$b['fecha'], $b['clave']]);

        // Saldo del sistema al fin del extracto (mismo criterio del listado: cheques por Fecha Banco).
        $saldoSistema = null;
        try {
            $res = $this->cbService->getResumenPeriodo($idEmpresa, (int) $x['id_forma_pago'], (string) $x['fecha_desde'], (string) $x['fecha_hasta']);
            $saldoSistema = round((float) $res['saldo_final'], 2);
        } catch (\Throwable $e) {
            $saldoSistema = null;
        }

        return [
            'extracto' => [
                'id' => (int) $x['id'],
                'nombre_archivo' => $x['nombre_archivo'],
                'nombre_perfil' => $x['nombre_perfil'],
                'cuenta_nombre' => $x['cuenta_nombre'],
                'id_forma_pago' => (int) $x['id_forma_pago'],
                'fecha_desde' => $x['fecha_desde'],
                'fecha_hasta' => $x['fecha_hasta'],
                'saldo_inicial_banco' => $x['saldo_inicial_banco'] !== null ? (float) $x['saldo_inicial_banco'] : null,
                'saldo_final_banco' => $x['saldo_final_banco'] !== null ? (float) $x['saldo_final_banco'] : null,
                'total_creditos' => (float) $x['total_creditos'],
                'total_debitos' => (float) $x['total_debitos'],
                'total_lineas' => (int) $x['total_lineas'],
                'estado' => $x['estado'],
                'created_at' => $x['created_at'],
                'creado_por' => $x['creado_por'],
                'aplicado_at' => $x['aplicado_at'],
                'aplicado_por' => $x['aplicado_por'],
            ],
            'lineas' => $outLineas,
            'solo_sistema' => $soloSistema,
            'conteo' => $conteo + ['solo_sistema' => count($soloSistema)],
            'saldo_sistema' => $saldoSistema,
            'registro_disponible' => $this->registroDisponible(),
        ];
    }

    /** Lo que la ventana necesita de un movimiento del sistema. */
    private function resumenMovimiento(array $m): array
    {
        return [
            'clave' => self::clave($m),
            'origen_tipo' => $m['origen_tipo'],
            'origen_id' => (int) $m['origen_id'],
            'fecha' => substr((string) $m['fecha_asiento'], 0, 10),
            'comprobante' => (string) ($m['numero_comprobante'] ?: 'S/N'),
            'tipo' => (string) ($m['tipo_transaccion'] ?? ''),
            'numero_cheque' => (string) ($m['numero_cheque'] ?? ''),
            'tercero' => (string) (($m['nombre_entidad'] ?? '') ?: ($m['beneficiario_cheque'] ?? '')),
            'glosa' => (string) (($m['referencia_detalle'] ?? '') ?: ($m['concepto'] ?? '')),
            'monto' => self::montoMovimiento($m),
            'fecha_banco' => !empty($m['fecha_banco_manual']) ? substr((string) $m['fecha_banco_manual'], 0, 10) : null,
        ];
    }

    // ── 2. Acciones sobre las líneas (solo en borrador) ──────────────────────

    /** Carga editable + línea de esa carga, bajo el candado de la cuenta. */
    private function lineaEditable(int $idEmpresa, int $idLinea): array
    {
        $l = $this->repo->getLinea($idLinea, $idEmpresa);
        if (!$l) {
            throw new \InvalidArgumentException('La línea indicada no existe.');
        }
        $x = $this->repo->getExtracto((int) $l['id_extracto'], $idEmpresa);
        if (!$x) {
            throw new \InvalidArgumentException('La carga indicada no existe.');
        }
        $this->repo->lockCuenta($idEmpresa, (int) $x['id_forma_pago']);
        $x = $this->repo->getExtracto((int) $l['id_extracto'], $idEmpresa);
        $this->rules->validarEditable($x);
        if ($l['estado'] === 'duplicada') {
            throw new \InvalidArgumentException('Esta línea ya está en otra carga de la cuenta: se concilia allí.');
        }
        return [$x, $l];
    }

    /** Ejecuta $fn en una transacción y registra la línea antes/después en log_sistema. */
    private function enTransaccionLinea(int $idEmpresa, int $idUsuario, int $idLinea, callable $fn): void
    {
        $antes = $this->repo->getLinea($idLinea, $idEmpresa);
        $this->repo->beginTransaction();
        try {
            [$x, $l] = $this->lineaEditable($idEmpresa, $idLinea);
            $fn($x, $l);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
        $this->log->registrar($idUsuario, $idEmpresa, 'actualizar', 'control_bancario_extracto_lineas', $idLinea,
            $antes, $this->repo->getLinea($idLinea, $idEmpresa));
    }

    public function confirmar(int $idEmpresa, int $idUsuario, int $idLinea): void
    {
        $this->enTransaccionLinea($idEmpresa, $idUsuario, $idLinea, function (array $x, array $l) use ($idEmpresa, $idUsuario) {
            if ($l['estado'] !== 'sugerido') {
                throw new \InvalidArgumentException('Solo se confirma una línea con cruce sugerido.');
            }
            $this->repo->actualizarLinea((int) $l['id'], $idEmpresa, 'confirmado', $l['regla'], null, $idUsuario);
        });
    }

    /** Confirma todos los cruces sugeridos de la carga. Devuelve cuántos. */
    public function confirmarTodos(int $idEmpresa, int $idUsuario, int $idExtracto): int
    {
        $this->exigirDisponible();
        $n = 0;
        $this->repo->beginTransaction();
        try {
            $x = $this->repo->getExtracto($idExtracto, $idEmpresa);
            if (!$x) {
                throw new \InvalidArgumentException('La carga indicada no existe.');
            }
            $this->repo->lockCuenta($idEmpresa, (int) $x['id_forma_pago']);
            $this->rules->validarEditable($this->repo->getExtracto($idExtracto, $idEmpresa));
            foreach ($this->repo->getLineas($idExtracto, $idEmpresa) as $l) {
                if ($l['estado'] === 'sugerido') {
                    $this->repo->actualizarLinea((int) $l['id'], $idEmpresa, 'confirmado', $l['regla'], null, $idUsuario);
                    $n++;
                }
            }
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
        if ($n > 0) {
            $this->log->registrar($idUsuario, $idEmpresa, 'actualizar', 'control_bancario_extractos', $idExtracto,
                null, ['accion' => 'confirmar_sugeridos', 'lineas' => $n]);
        }
        return $n;
    }

    /** Quita el cruce de la línea (sugerido o confirmado): vuelve a «solo en el banco». */
    public function quitarCruce(int $idEmpresa, int $idUsuario, int $idLinea): void
    {
        $this->enTransaccionLinea($idEmpresa, $idUsuario, $idLinea, function (array $x, array $l) use ($idEmpresa, $idUsuario) {
            $this->repo->quitarCrucesLinea((int) $l['id'], $idEmpresa, $idUsuario);
            $this->repo->actualizarLinea((int) $l['id'], $idEmpresa, 'sin_cruce', null, null, $idUsuario);
        });
    }

    public function ignorar(int $idEmpresa, int $idUsuario, int $idLinea, string $motivo): void
    {
        $this->rules->validarMotivoIgnorar($motivo);
        $this->enTransaccionLinea($idEmpresa, $idUsuario, $idLinea, function (array $x, array $l) use ($idEmpresa, $idUsuario, $motivo) {
            $this->repo->quitarCrucesLinea((int) $l['id'], $idEmpresa, $idUsuario);
            $this->repo->actualizarLinea((int) $l['id'], $idEmpresa, 'ignorado', null, trim($motivo), $idUsuario);
        });
    }

    /** Devuelve una línea ignorada a «solo en el banco». */
    public function reactivar(int $idEmpresa, int $idUsuario, int $idLinea): void
    {
        $this->enTransaccionLinea($idEmpresa, $idUsuario, $idLinea, function (array $x, array $l) use ($idEmpresa, $idUsuario) {
            $this->repo->actualizarLinea((int) $l['id'], $idEmpresa, 'sin_cruce', null, null, $idUsuario);
        });
    }

    /**
     * Movimientos que se pueden elegir a mano para una línea: los de la cuenta en el mismo sentido
     * que no estén cruzados con otra línea (de esta u otra carga). Primero los del mismo monto,
     * luego por cercanía de fecha. $buscar filtra por comprobante, tercero, glosa, cheque o monto.
     */
    public function candidatos(int $idEmpresa, int $idLinea, string $buscar = ''): array
    {
        $this->exigirDisponible();
        $l = $this->repo->getLinea($idLinea, $idEmpresa);
        if (!$l) {
            throw new \InvalidArgumentException('La línea indicada no existe.');
        }
        $x = $this->repo->getExtracto((int) $l['id_extracto'], $idEmpresa);
        $movs = $this->movimientosDisponibles($idEmpresa, $x);
        $tomados = [];
        foreach ($this->repo->getCruces((int) $x['id'], $idEmpresa) as $c) {
            if ((int) $c['id_linea'] !== $idLinea) {
                $tomados[$c['origen_tipo'] . ':' . $c['origen_id']] = true;
            }
        }
        $montoLinea = (float) $l['monto'];
        $busq = self::normalizarTexto($buscar);
        $out = [];
        foreach ($movs as $k => $m) {
            $monto = self::montoMovimiento($m);
            if (isset($tomados[$k]) || ($monto > 0) !== ($montoLinea > 0)) {
                continue;
            }
            $r = $this->resumenMovimiento($m);
            if ($busq !== '') {
                $texto = self::normalizarTexto(implode(' ', [$r['comprobante'], $r['tercero'], $r['glosa'], $r['numero_cheque'], number_format(abs($monto), 2, '.', '')]));
                $ok = true;
                foreach (explode(' ', $busq) as $p) {
                    if ($p !== '' && !str_contains($texto, $p)) {
                        $ok = false;
                        break;
                    }
                }
                if (!$ok) {
                    continue;
                }
            }
            [$p] = $this->puntaje($l, $m);
            $r['mismo_monto'] = abs(round($monto - $montoLinea, 2)) < 0.005;
            $r['puntaje'] = $p;
            $r['dias'] = abs(self::dias((string) $l['fecha'], $r['fecha']));
            $out[] = $r;
        }
        usort($out, static fn ($a, $b) => [$b['puntaje'], $b['mismo_monto'], $a['dias'], $a['clave']] <=> [$a['puntaje'], $a['mismo_monto'], $b['dias'], $b['clave']]);
        return array_slice($out, 0, 200);
    }

    /**
     * Cruza la línea a mano con uno o varios movimientos (p. ej. un depósito que reúne varios
     * cobros del día). Deben sumar exactamente el monto de la línea. Queda confirmada.
     *
     * @param array<int, array{origen_tipo:string, origen_id:int}> $origenes
     */
    public function cruzarManual(int $idEmpresa, int $idUsuario, int $idLinea, array $origenes): void
    {
        if (!$origenes) {
            throw new \InvalidArgumentException('Elija al menos un movimiento.');
        }
        $this->enTransaccionLinea($idEmpresa, $idUsuario, $idLinea, function (array $x, array $l) use ($idEmpresa, $idUsuario, $origenes) {
            $permitidos = [];
            foreach ($this->candidatos($idEmpresa, (int) $l['id']) as $c) {
                $permitidos[$c['clave']] = $c;
            }
            $suma = 0.0;
            $elegidos = [];
            foreach ($origenes as $o) {
                $k = strtolower((string) ($o['origen_tipo'] ?? '')) . ':' . (int) ($o['origen_id'] ?? 0);
                if (isset($elegidos[$k])) {
                    continue;
                }
                if (!isset($permitidos[$k])) {
                    // Puede no estar entre los 200 primeros candidatos: se busca sin tope.
                    $todos = $this->candidatosSinTope($idEmpresa, $x, $l);
                    if (!isset($todos[$k])) {
                        throw new \InvalidArgumentException('Uno de los movimientos elegidos ya no está disponible (fue cruzado con otra línea, anulado o no es de esta cuenta).');
                    }
                    $permitidos[$k] = $todos[$k];
                }
                $elegidos[$k] = $permitidos[$k];
                $suma += (float) $permitidos[$k]['monto'];
            }
            $this->rules->validarSumaCruce((float) $l['monto'], round($suma, 2));

            $this->repo->quitarCrucesLinea((int) $l['id'], $idEmpresa, $idUsuario);
            foreach ($elegidos as $c) {
                $this->repo->insertarCruce($idEmpresa, (int) $x['id'], (int) $l['id'], $c['origen_tipo'], (int) $c['origen_id'], (float) $c['monto'], $idUsuario);
            }
            $this->repo->actualizarLinea((int) $l['id'], $idEmpresa, 'confirmado', count($elegidos) > 1 ? 'manual_varios' : 'manual', null, $idUsuario);
        });
    }

    /** Candidatos de la línea sin el tope de 200, indexados por clave. */
    private function candidatosSinTope(int $idEmpresa, array $x, array $l): array
    {
        $movs = $this->movimientosDisponibles($idEmpresa, $x);
        $tomados = [];
        foreach ($this->repo->getCruces((int) $x['id'], $idEmpresa) as $c) {
            if ((int) $c['id_linea'] !== (int) $l['id']) {
                $tomados[$c['origen_tipo'] . ':' . $c['origen_id']] = true;
            }
        }
        $out = [];
        foreach ($movs as $k => $m) {
            $monto = self::montoMovimiento($m);
            if (!isset($tomados[$k]) && ($monto > 0) === ((float) $l['monto'] > 0)) {
                $out[$k] = $this->resumenMovimiento($m);
            }
        }
        return $out;
    }

    /** Vuelve a proponer cruces para las líneas que siguen sin cruce (p. ej. tras registrar un cobro que faltaba). */
    public function reproponer(int $idEmpresa, int $idUsuario, int $idExtracto): void
    {
        $this->exigirDisponible();
        $this->repo->beginTransaction();
        try {
            $x = $this->repo->getExtracto($idExtracto, $idEmpresa);
            if (!$x) {
                throw new \InvalidArgumentException('La carga indicada no existe.');
            }
            $this->repo->lockCuenta($idEmpresa, (int) $x['id_forma_pago']);
            $this->rules->validarEditable($this->repo->getExtracto($idExtracto, $idEmpresa));
            // Las ambiguas se vuelven a evaluar: el usuario pudo haber resuelto el empate a mano.
            foreach ($this->repo->getLineas($idExtracto, $idEmpresa) as $l) {
                if ($l['estado'] === 'ambiguo') {
                    $this->repo->actualizarLinea((int) $l['id'], $idEmpresa, 'sin_cruce', null, null, $idUsuario);
                }
            }
            $this->proponerCruces($idEmpresa, $idUsuario, $idExtracto);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    // ── 3. Aplicar / 4. Anular / descartar ───────────────────────────────────

    /**
     * Registra la Fecha Banco (= fecha de la línea del banco) de cada movimiento de las líneas
     * CONFIRMADAS. Las sugeridas sin confirmar no se aplican. Todo o nada: si un movimiento no se
     * puede actualizar (período conciliado, mes cerrado, anulado…), no se aplica ninguno.
     *
     * @return array{movimientos:int, ya_estaba:bool}
     */
    public function aplicar(int $idEmpresa, int $idUsuario, int $idExtracto): array
    {
        $this->exigirDisponible();
        $logs = [];
        $n = 0;
        $this->repo->beginTransaction();
        try {
            $x = $this->repo->getExtracto($idExtracto, $idEmpresa);
            if (!$x) {
                throw new \InvalidArgumentException('La carga indicada no existe.');
            }
            $idForma = (int) $x['id_forma_pago'];
            $this->repo->lockCuenta($idEmpresa, $idForma);
            $x = $this->repo->getExtracto($idExtracto, $idEmpresa);
            if ($x['estado'] === 'aplicado') {
                // Doble clic o reintento: ya se aplicó, no se repite.
                $this->repo->rollBack();
                return ['movimientos' => 0, 'ya_estaba' => true];
            }
            $this->rules->validarEditable($x);

            $usadosFuera = $this->repo->origenesCruzadosEnOtrasCargas($idEmpresa, $idForma, $idExtracto);
            foreach ($this->repo->getCruces($idExtracto, $idEmpresa) as $c) {
                if ($c['estado_linea'] !== 'confirmado') {
                    continue;
                }
                $k = $c['origen_tipo'] . ':' . $c['origen_id'];
                if (isset($usadosFuera[$k])) {
                    throw new \InvalidArgumentException("La línea {$c['orden']} usa un movimiento que ya está cruzado en la carga N.º {$usadosFuera[$k]}. Quite ese cruce y vuelva a aplicar.");
                }
                try {
                    $r = $this->cbService->fijarFechaBancoEnTransaccion(
                        $idEmpresa, $idUsuario, $idForma, $c['origen_tipo'], (int) $c['origen_id'], (string) $c['fecha_linea']
                    );
                } catch (\Throwable $e) {
                    throw new \InvalidArgumentException("Línea {$c['orden']} del banco (" . date('d-m-Y', strtotime((string) $c['fecha_linea'])) . '): ' . $e->getMessage(), 0, $e);
                }
                $this->repo->marcarCruceAplicado(
                    (int) $c['id'], $idEmpresa,
                    $r['antes']['fecha_banco'] ?? null,
                    $r['antes'] !== null,
                    $idUsuario
                );
                $logs[] = $r;
                $n++;
            }
            if ($n === 0) {
                throw new \InvalidArgumentException('No hay líneas confirmadas que aplicar. Confirme los cruces sugeridos o cruce las líneas a mano.');
            }
            $this->repo->cambiarEstadoExtracto($idExtracto, $idEmpresa, 'aplicado', $idUsuario);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        foreach ($logs as $r) {
            $this->log->registrar($idUsuario, $idEmpresa, $r['antes'] ? 'actualizar' : 'crear',
                'control_bancario_movimientos', $r['id'], $r['antes'], $r['despues']);
        }
        $this->log->registrar($idUsuario, $idEmpresa, 'actualizar', 'control_bancario_extractos', $idExtracto,
            ['estado' => 'borrador'], ['estado' => 'aplicado', 'movimientos' => $n]);

        return ['movimientos' => $n, 'ya_estaba' => false];
    }

    /**
     * Deshace una carga aplicada: cada movimiento vuelve a la Fecha Banco que tenía antes (o pierde
     * la clasificación si no tenía). La carga queda anulada y sus líneas ya no cuentan como cargadas.
     */
    public function anular(int $idEmpresa, int $idUsuario, int $idExtracto): int
    {
        $this->exigirDisponible();
        $logs = [];
        $this->repo->beginTransaction();
        try {
            $x = $this->repo->getExtracto($idExtracto, $idEmpresa);
            if (!$x) {
                throw new \InvalidArgumentException('La carga indicada no existe.');
            }
            $idForma = (int) $x['id_forma_pago'];
            $this->repo->lockCuenta($idEmpresa, $idForma);
            $x = $this->repo->getExtracto($idExtracto, $idEmpresa);
            if ($x['estado'] !== 'aplicado') {
                throw new \InvalidArgumentException('Solo se anula una carga aplicada. Una en borrador se descarta.');
            }
            $posteriores = $this->repo->cargasPosterioresSobreOrigenes($idEmpresa, $idExtracto);
            if ($posteriores) {
                throw new \InvalidArgumentException('Algunos movimientos de esta carga se conciliaron después en la carga N.º '
                    . implode(', ', $posteriores) . '. Anule primero esa carga.');
            }
            foreach ($this->repo->getCruces($idExtracto, $idEmpresa) as $c) {
                if (!in_array($c['aplicado'], [true, 't', '1', 1], true)) {
                    continue;
                }
                $tenia = in_array($c['tenia_clasificacion'], [true, 't', '1', 1], true);
                try {
                    $r = $this->cbService->fijarFechaBancoEnTransaccion(
                        $idEmpresa, $idUsuario, $idForma, $c['origen_tipo'], (int) $c['origen_id'],
                        $c['fecha_banco_anterior'] ?: null,
                        !$tenia
                    );
                } catch (\Throwable $e) {
                    throw new \InvalidArgumentException("Línea {$c['orden']} del banco: " . $e->getMessage(), 0, $e);
                }
                $this->repo->marcarCruceDeshecho((int) $c['id'], $idEmpresa, $idUsuario);
                if ($r['id'] > 0) {
                    $logs[] = $r;
                }
            }
            $this->repo->cambiarEstadoExtracto($idExtracto, $idEmpresa, 'anulado', $idUsuario);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        foreach ($logs as $r) {
            $this->log->registrar($idUsuario, $idEmpresa, $r['despues'] ? 'actualizar' : 'eliminar',
                'control_bancario_movimientos', $r['id'], $r['antes'], $r['despues']);
        }
        $this->log->registrar($idUsuario, $idEmpresa, 'anular', 'control_bancario_extractos', $idExtracto,
            ['estado' => 'aplicado'], ['estado' => 'anulado']);
        return count($logs);
    }

    /** Descarta (elimina lógicamente) una carga en borrador: no había cambiado nada en la cuenta. */
    public function descartar(int $idEmpresa, int $idUsuario, int $idExtracto): void
    {
        $this->exigirDisponible();
        $antes = $this->repo->getExtracto($idExtracto, $idEmpresa);
        $this->repo->beginTransaction();
        try {
            if (!$antes) {
                throw new \InvalidArgumentException('La carga indicada no existe.');
            }
            $this->repo->lockCuenta($idEmpresa, (int) $antes['id_forma_pago']);
            $x = $this->repo->getExtracto($idExtracto, $idEmpresa);
            if ($x['estado'] === 'aplicado') {
                throw new \InvalidArgumentException('Esta carga ya se aplicó: anúlela en lugar de descartarla.');
            }
            $this->repo->eliminarExtracto($idExtracto, $idEmpresa, $idUsuario);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
        $this->log->registrar($idUsuario, $idEmpresa, 'eliminar', 'control_bancario_extractos', $idExtracto, $antes, null);
    }

    // ── 5. Fase 2: registrar lo que solo está en el banco ────────────────────
    //
    // Cada línea elegida (comisión, débito, interés, depósito no registrado) se registra como su
    // propio egreso (salida) o ingreso (entrada) por el MISMO Service que usa la pantalla de
    // Egresos/Ingresos —secuencial, período contable, asiento—, con la fecha de la línea, la
    // cuenta bancaria como forma de pago y un concepto general. La línea queda cruzada y
    // confirmada con ese documento. Cada línea va en su propia transacción: si una falla (período
    // cerrado, por ejemplo), las anteriores quedan registradas y se informa cuál falló.

    private const PREF_MODULO_REGISTRO = 'control_bancario_extracto';

    public function registroDisponible(): bool
    {
        try {
            return $this->disponible() && $this->repo->registroDisponible();
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function egresoService(): EgresoService
    {
        return new EgresoService(new \App\repositories\modulos\EgresoRepository(), new \App\Rules\modulos\EgresoRules(), $this->log);
    }

    private function ingresoService(): IngresoService
    {
        return new IngresoService(new \App\repositories\modulos\IngresoRepository(), new \App\Rules\modulos\IngresoRules(), $this->log);
    }

    /** Conceptos generales activos del sentido (los atados a compras/ventas/roles necesitan documento). */
    private function conceptosRegistro(int $idEmpresa, string $sentido, ?int $soloId = null): array
    {
        $todos = $sentido === 'egreso'
            ? $this->egresoService()->getConceptosEgreso($idEmpresa, $soloId)
            : $this->ingresoService()->getConceptosIngreso($idEmpresa, $soloId);
        $out = [];
        foreach ($todos as $c) {
            if (in_array(strtoupper((string) ($c['comportamiento'] ?? '')), ['GENERAL', 'OTRO'], true)) {
                $out[] = [
                    'id' => (int) $c['id'],
                    'nombre' => (string) ($c['nombre'] ?? ''),
                    'comportamiento' => strtoupper((string) $c['comportamiento']),
                    'cuenta_id' => !empty($c['cuenta_id']) ? (int) $c['cuenta_id'] : null,
                    'cuenta' => trim(($c['cuenta_codigo'] ?? '') . ' ' . ($c['cuenta_nombre'] ?? '')),
                ];
            }
        }
        return $out;
    }

    private static function clavePreferencia(int $idFormaPago, string $sentido): string
    {
        return 'registro_' . $idFormaPago . '_' . $sentido;
    }

    private function preferencias(): \App\Services\UsuarioPreferenciaService
    {
        return new \App\Services\UsuarioPreferenciaService(new \App\repositories\UsuarioPreferenciaRepository());
    }

    /**
     * Lo que necesita la ventana «Registrar»: series con secuencial, conceptos generales y lo que
     * el usuario eligió la última vez para esta cuenta y este sentido (se precarga).
     */
    public function datosRegistro(int $idEmpresa, int $idUsuario, int $idExtracto, string $sentido): array
    {
        if (!$this->registroDisponible()) {
            throw new \RuntimeException('Falta aplicar en la base de datos la parte final del script database/2026-12-14_control_bancario_extractos.sql (columna documento_creado).');
        }
        $sentido = $sentido === 'ingreso' ? 'ingreso' : 'egreso';
        $x = $this->repo->getExtracto($idExtracto, $idEmpresa);
        if (!$x) {
            throw new \InvalidArgumentException('La carga indicada no existe.');
        }
        $pref = [];
        try {
            $prefs = $this->preferencias()->obtenerPreferencias($idUsuario, $idEmpresa, self::PREF_MODULO_REGISTRO);
            $valor = $prefs[self::clavePreferencia((int) $x['id_forma_pago'], $sentido)] ?? null;
            $pref = is_array($valor) ? $valor : (is_string($valor) ? (json_decode($valor, true) ?: []) : []);
        } catch (\Throwable $e) {
            $pref = [];
        }
        if (!empty($pref['id_proveedor'])) {
            $prov = $this->repo->getProveedor((int) $pref['id_proveedor'], $idEmpresa);
            $pref['proveedor'] = $prov['razon_social'] ?? null;
            if (!$prov) {
                unset($pref['id_proveedor']);
            }
        }
        return [
            'sentido' => $sentido,
            'puntos' => array_map(static fn ($p) => [
                'id' => (int) $p['id'],
                'texto' => $p['establecimiento'] . '-' . $p['punto'] . ($p['nombre'] !== '' ? ' · ' . $p['nombre'] : ''),
            ], $this->repo->puntosConSecuencial($idEmpresa, $sentido === 'egreso' ? 'Egresos' : 'Ingresos')),
            'conceptos' => $this->conceptosRegistro($idEmpresa, $sentido),
            'preferido' => $pref,
            'cuenta_nombre' => (string) ($x['cuenta_nombre'] ?? ''),
        ];
    }

    public function buscarProveedores(int $idEmpresa, string $q): array
    {
        return array_map(static fn ($p) => [
            'id' => (int) $p['id'],
            'nombre' => (string) $p['razon_social'],
            'identificacion' => (string) ($p['identificacion'] ?? ''),
        ], $this->repo->buscarProveedores($idEmpresa, mb_substr(trim($q), 0, 100)));
    }

    /**
     * Registra cada línea elegida como egreso o ingreso y la deja cruzada y confirmada.
     *
     * @param int[] $idsLineas
     * @return array{registradas: list<array>, errores: list<array>}
     */
    public function registrarLineas(int $idEmpresa, int $idUsuario, int $idExtracto, array $idsLineas, array $datos, ?string $sentidoEsperado = null): array
    {
        if (!$this->registroDisponible()) {
            throw new \RuntimeException('Falta aplicar en la base de datos la parte final del script database/2026-12-14_control_bancario_extractos.sql (columna documento_creado).');
        }
        $x = $this->repo->getExtracto($idExtracto, $idEmpresa);
        if (!$x) {
            throw new \InvalidArgumentException('La carga indicada no existe.');
        }
        $this->rules->validarEditable($x);

        $lineas = [];
        foreach (array_unique(array_map('intval', $idsLineas)) as $id) {
            $l = $this->repo->getLinea($id, $idEmpresa);
            if (!$l || (int) $l['id_extracto'] !== $idExtracto) {
                throw new \InvalidArgumentException('Una de las líneas elegidas no pertenece a esta carga.');
            }
            $lineas[] = $l;
        }
        $sentido = $this->rules->validarLineasRegistro($lineas);
        if ($sentidoEsperado !== null && $sentidoEsperado !== $sentido) {
            throw new \InvalidArgumentException('Las líneas elegidas no corresponden: las salidas se registran como egresos y las entradas como ingresos.');
        }
        $d = $this->rules->validarDatosRegistro($sentido, $datos);

        $concepto = $this->conceptosRegistro($idEmpresa, $sentido, $d['id_concepto'])[0] ?? null;
        $this->rules->validarConceptoRegistro($concepto);
        $punto = (new \App\repositories\SecuencialRepository())->getPuntoEmisionSerie($d['id_punto'], $idEmpresa, true);
        if (!$punto) {
            throw new \InvalidArgumentException('La serie elegida no existe o está inactiva.');
        }
        $proveedor = null;
        if ($sentido === 'egreso') {
            $proveedor = $this->repo->getProveedor($d['id_proveedor'], $idEmpresa);
            if (!$proveedor) {
                throw new \InvalidArgumentException('El proveedor elegido no existe.');
            }
        }

        $registradas = [];
        $errores = [];
        foreach ($lineas as $l) {
            try {
                $registradas[] = $this->registrarLinea($idEmpresa, $idUsuario, (int) $l['id'], $sentido, $d, $concepto, $punto, $proveedor, $x);
            } catch (\Throwable $e) {
                if (!$e instanceof \InvalidArgumentException) {
                    \App\Services\ErrorLogService::registrar($e, ['ruta' => self::class, 'accion' => 'registrarLinea', 'id_linea' => (int) $l['id']]);
                }
                $errores[] = [
                    'id_linea' => (int) $l['id'],
                    'fecha' => (string) $l['fecha'],
                    'monto' => (float) $l['monto'],
                    'error' => $e->getMessage(),
                ];
            }
        }

        if ($registradas) {
            try {
                $this->preferencias()->guardarPreferencia($idUsuario, $idEmpresa, self::PREF_MODULO_REGISTRO,
                    self::clavePreferencia((int) $x['id_forma_pago'], $sentido), [
                        'id_punto' => $d['id_punto'],
                        'id_concepto' => $d['id_concepto'],
                        'id_proveedor' => $d['id_proveedor'] ?: null,
                        'recibo_de' => $d['recibo_de'],
                    ]);
            } catch (\Throwable $e) {
                // no crítico: solo es la precarga de la próxima vez
            }
        }

        return ['registradas' => $registradas, 'errores' => $errores, 'sentido' => $sentido];
    }

    /** Un documento por línea, en su propia transacción (el secuencial se reserva dentro, CLAUDE.md §8). */
    private function registrarLinea(int $idEmpresa, int $idUsuario, int $idLinea, string $sentido, array $d,
                                    array $concepto, array $punto, ?array $proveedor, array $extracto): array
    {
        $esEgreso = $sentido === 'egreso';
        $svcEgreso = $esEgreso ? $this->egresoService() : null;
        $svcIngreso = $esEgreso ? null : $this->ingresoService();
        $idForma = (int) $extracto['id_forma_pago'];

        $this->repo->beginTransaction();
        try {
            [$x, $l] = $this->lineaEditable($idEmpresa, $idLinea);
            // Releída bajo el candado de la cuenta: otra sesión pudo cruzarla o registrarla.
            $this->rules->validarLineasRegistro([$l]);
            if (((float) $l['monto'] < 0) !== $esEgreso) {
                throw new \InvalidArgumentException('La línea cambió de sentido.');
            }
            $monto = round(abs((float) $l['monto']), 2);
            $fecha = substr((string) $l['fecha'], 0, 10);
            $descripcion = trim((string) $l['descripcion']);
            $glosa = $d['observacion'] !== '' ? $d['observacion'] : $descripcion;
            $observaciones = mb_substr($glosa . ' (estado de cuenta del ' . date('d-m-Y', strtotime($fecha))
                . (trim((string) ($l['referencia'] ?? '')) !== '' ? ', ref. ' . trim((string) $l['referencia']) : '') . ')', 0, 500);

            $sec = (new \App\Services\SecuencialService())
                ->obtenerSiguienteSecuencial((int) $punto['id'], $esEgreso ? 'Egresos' : 'Ingresos', $fecha);
            $numero = $punto['establecimiento'] . '-' . $punto['punto'] . '-' . $sec['formateado'];
            $base = [
                'id_empresa' => $idEmpresa,
                'id_establecimiento' => (int) $punto['id_establecimiento'] ?: null,
                'id_punto_emision' => (int) $punto['id'],
                'establecimiento' => $punto['establecimiento'],
                'punto_emision' => $punto['punto'],
                'secuencial' => $sec['formateado'],
                'fecha_emision' => $fecha,
                'monto_total' => $monto,
                'observaciones' => $observaciones,
            ];

            if ($esEgreso) {
                $payload = $base + [
                    'usuario_id' => $idUsuario,
                    'numero_egreso' => $numero,
                    'tipo_egreso' => $concepto['comportamiento'],
                    'tipo_sujeto' => 'PROVEEDOR',
                    'id_proveedor' => (int) $proveedor['id'],
                    'id_egreso_concepto' => (int) $concepto['id'],
                    'detalles' => [[
                        'tipo_documento' => 'MANUAL',
                        'descripcion' => mb_substr($glosa, 0, 300),
                        'monto_documento' => $monto,
                        'saldo_anterior' => $monto,
                        'monto_pagado' => $monto,
                        'saldo_actual' => 0,
                        'id_cuenta_contable' => $concepto['cuenta_id'],
                    ]],
                    'pagos' => [[
                        'id_forma_pago' => $idForma,
                        'monto' => $monto,
                        'tipo_operacion_bancaria' => 'DEBITO',
                        'referencia' => mb_substr(trim((string) ($l['referencia'] ?? '')), 0, 100) ?: null,
                    ]],
                ];
                $idDocumento = $svcEgreso->registrar($payload);
            } else {
                $payload = $base + [
                    'id_usuario' => $idUsuario,
                    'numero_ingreso' => $numero,
                    'tipo_ingreso' => $concepto['comportamiento'],
                    'id_ingreso_concepto' => (int) $concepto['id'],
                    'id_cliente' => null,
                    'recibo_de' => mb_substr($d['recibo_de'], 0, 300),
                    'detalles' => [[
                        'tipo_documento' => 'OTRO',
                        'descripcion' => mb_substr($glosa, 0, 300),
                        'monto_documento' => $monto,
                        'saldo_anterior' => $monto,
                        'monto_cobrado' => $monto,
                        'saldo_actual' => 0,
                        'id_cuenta_contable' => $concepto['cuenta_id'],
                    ]],
                    'pagos' => [[
                        'id_forma_cobro' => $idForma,
                        'monto' => $monto,
                        'referencia' => mb_substr(trim((string) ($l['referencia'] ?? '')), 0, 100) ?: null,
                        'tipo_operacion_bancaria' => 'DEPOSITO',
                        'numero_cheque' => null,
                        'fecha_cobro' => null,
                    ]],
                ];
                $idDocumento = $svcIngreso->crear($payload);
            }

            $idPago = $this->repo->idPagoDelDocumento($sentido, $idDocumento, $idForma);
            if ($idPago === null) {
                throw new \RuntimeException('No se encontró el pago del documento recién registrado.');
            }
            $this->repo->quitarCrucesLinea((int) $l['id'], $idEmpresa, $idUsuario);
            $idCruce = $this->repo->insertarCruce($idEmpresa, (int) $x['id'], (int) $l['id'], $sentido, $idPago, (float) $l['monto'], $idUsuario);
            $this->repo->marcarDocumentoCreado($idCruce, $idEmpresa);
            $this->repo->actualizarLinea((int) $l['id'], $idEmpresa, 'confirmado', 'registrado', null, $idUsuario);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        // Asiento y demás tareas del documento, DESPUÉS del COMMIT (la transacción fue nuestra).
        if ($esEgreso) {
            $svcEgreso->tareasPostCommit($idDocumento, $payload);
        } else {
            $svcIngreso->tareasPostCommit($idDocumento, $payload);
        }
        $this->log->registrar($idUsuario, $idEmpresa, 'registrar_documento', 'control_bancario_extracto_lineas', $idLinea,
            null, ['documento' => $sentido, 'id_documento' => $idDocumento, 'numero' => $numero, 'monto' => $monto]);

        return [
            'id_linea' => $idLinea,
            'documento' => $sentido,
            'id_documento' => $idDocumento,
            'numero' => $numero,
            'monto' => $monto,
        ];
    }
}
