<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ActivoFijoRepository;
use App\repositories\modulos\CuentasPorCobrarRepository;
use App\repositories\modulos\CuentasPorPagarRepository;
use App\repositories\modulos\EstadosFinancierosRepository;
use App\repositories\modulos\IndicesFinancierosRepository;
use App\repositories\modulos\ReporteComprasRepository;
use App\repositories\modulos\ReporteInventarioRepository;
use App\repositories\modulos\ReporteVentasRepository;
use App\Rules\modulos\IndicesFinancierosRules;
use App\Services\LogSistemaService;
use App\Services\ReportService;
use TCPDF;

/**
 * Calcula índices financieros a partir de una fórmula configurable (árbol JSON),
 * evaluada con un intérprete propio — nunca eval(). No confundir con
 * App\Services\SuperciasEvaluatorService (motor de fórmulas de texto plano +/-
 * para los reportes regulatorios ESF/ERI/ECP de Supercías): son independientes.
 */
class IndicesFinancierosService
{
    private EstadosFinancierosService $estadosFinancierosService;

    public function __construct(
        private IndicesFinancierosRepository $repository,
        private IndicesFinancierosRules $rules,
        private LogSistemaService $logService,
        private EstadosFinancierosRepository $estadosFinancierosRepository,
        private CuentasPorCobrarRepository $cxcRepository,
        private CuentasPorPagarRepository $cxpRepository,
        private ReporteInventarioRepository $inventarioRepository,
        private ReporteVentasRepository $ventasRepository,
        private ReporteComprasRepository $comprasRepository,
        private ActivoFijoRepository $activoFijoRepository
    ) {
        $this->estadosFinancierosService = new EstadosFinancierosService($estadosFinancierosRepository, new ReportService());
    }

    // ════════════════════════════════════════════════════════════════════
    // NIVEL 1 — Clasificación de cuentas
    // ════════════════════════════════════════════════════════════════════

    public function getAniosDisponibles(int $idEmpresa): array
    {
        return $this->estadosFinancierosRepository->getAniosDisponibles($idEmpresa);
    }

    public function getCuentasSinClasificar(int $idEmpresa): array
    {
        $cuentas = $this->repository->getCuentasSinClasificar($idEmpresa);
        foreach ($cuentas as &$c) {
            $c['sugerencia'] = $this->sugerirGrupoPorSupercias((string) ($c['supercias_esf'] ?? ''));
        }
        return $cuentas;
    }

    public function getClasificacion(int $idEmpresa): array
    {
        return $this->repository->getClasificacion($idEmpresa);
    }

    /** Sugerencia inicial (no vinculante) según el prefijo Supercías ESF ya cargado en la cuenta. */
    private function sugerirGrupoPorSupercias(string $supercias): ?string
    {
        if ($supercias === '') {
            return null;
        }
        return match (true) {
            str_starts_with($supercias, '101') => 'ACTIVO_CORRIENTE',
            str_starts_with($supercias, '102') => 'ACTIVO_NO_CORRIENTE',
            str_starts_with($supercias, '201') => 'PASIVO_CORRIENTE',
            str_starts_with($supercias, '202') => 'PASIVO_NO_CORRIENTE',
            default => null,
        };
    }

    public function guardarClasificacion(int $idEmpresa, int $idCuenta, string $grupo, int $idUsuario): void
    {
        $this->rules->validarClasificacion($grupo);
        $this->repository->guardarClasificacion($idEmpresa, $idCuenta, $grupo, $idUsuario);
        $this->logService->registrar($idUsuario, $idEmpresa, 'actualizar', 'indices_financieros_grupo_cuentas', $idCuenta, null, ['grupo' => $grupo]);
    }

    // ════════════════════════════════════════════════════════════════════
    // NIVEL 2 — Grupos personalizados
    // ════════════════════════════════════════════════════════════════════

    public function getGrupos(int $idEmpresa): array
    {
        return $this->repository->getGrupos($idEmpresa);
    }

    public function getCuentasDeGrupo(int $idGrupo, int $idEmpresa): array
    {
        return $this->repository->getCuentasDeGrupo($idGrupo, $idEmpresa);
    }

    public function getCuentasParaSelector(int $idEmpresa, string $buscar = ''): array
    {
        return $this->repository->getCuentasParaSelector($idEmpresa, $buscar);
    }

    public function crearGrupo(array $data): int
    {
        $this->rules->validarGrupo($data);

        $db = \App\core\Database::getConnection();
        $db->beginTransaction();
        try {
            $id = $this->repository->crearGrupo($data);
            $idCuentas = array_map('intval', $data['id_cuentas'] ?? []);
            if (!empty($idCuentas)) {
                $this->repository->setCuentasDeGrupo($id, (int) $data['id_empresa'], $idCuentas, (int) $data['id_usuario']);
            }
            $this->logService->registrar((int) $data['id_usuario'], (int) $data['id_empresa'], 'crear', 'indices_financieros_grupos', $id, null, $data);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return $id;
    }

    public function actualizarGrupo(int $id, array $data): int
    {
        $idEmpresa = (int) $data['id_empresa'];
        $actual = $this->repository->getGrupoPorId($id, $idEmpresa);
        if (!$actual) {
            throw new \Exception('Grupo no encontrado.');
        }
        $this->rules->validarGrupo($data, $id);

        $db = \App\core\Database::getConnection();
        $db->beginTransaction();
        try {
            $this->repository->actualizarGrupo($id, $data);
            $idCuentas = array_map('intval', $data['id_cuentas'] ?? []);
            $this->repository->setCuentasDeGrupo($id, $idEmpresa, $idCuentas, (int) $data['id_usuario']);
            $this->logService->registrar((int) $data['id_usuario'], $idEmpresa, 'actualizar', 'indices_financieros_grupos', $id, $actual, $data);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return $id;
    }

    public function eliminarGrupo(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->repository->eliminarGrupo($id, $idEmpresa, $idUsuario);
        $this->logService->registrar($idUsuario, $idEmpresa, 'eliminar', 'indices_financieros_grupos', $id, null, null);
    }

    // ════════════════════════════════════════════════════════════════════
    // ÍNDICES (catálogo + siembra de estándar)
    // ════════════════════════════════════════════════════════════════════

    public function getIndices(int $idEmpresa, ?string $categoria = null): array
    {
        return $this->repository->getIndices($idEmpresa, $categoria);
    }

    public function crearIndice(array $data): int
    {
        $grupos = array_column($this->repository->getGrupos($data['id_empresa']), 'codigo');
        $this->rules->validarIndice($data, null, $grupos);

        $db = \App\core\Database::getConnection();
        $db->beginTransaction();
        try {
            $id = $this->repository->crearIndice($data);
            $this->logService->registrar((int) $data['id_usuario'], (int) $data['id_empresa'], 'crear', 'indices_financieros_indices', $id, null, $data);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return $id;
    }

    public function actualizarIndice(int $id, array $data): int
    {
        $idEmpresa = (int) $data['id_empresa'];
        $actual = $this->repository->getIndicePorId($id, $idEmpresa);
        if (!$actual) {
            throw new \Exception('Índice no encontrado.');
        }
        if (($actual['tipo'] ?? '') === 'estandar') {
            throw new \Exception('Los índices estándar del sistema no se pueden editar; puede desactivarlos o crear uno personalizado equivalente.');
        }
        $grupos = array_column($this->repository->getGrupos($idEmpresa), 'codigo');
        $this->rules->validarIndice($data, $id, $grupos);

        $db = \App\core\Database::getConnection();
        $db->beginTransaction();
        try {
            $this->repository->actualizarIndice($id, $data);
            $this->logService->registrar((int) $data['id_usuario'], $idEmpresa, 'actualizar', 'indices_financieros_indices', $id, $actual, $data);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        return $id;
    }

    public function eliminarIndice(int $id, int $idEmpresa, int $idUsuario): void
    {
        $actual = $this->repository->getIndicePorId($id, $idEmpresa);
        if ($actual && ($actual['tipo'] ?? '') === 'estandar') {
            throw new \Exception('Los índices estándar del sistema no se pueden eliminar; desactívelos en su lugar.');
        }
        $this->repository->eliminarIndice($id, $idEmpresa, $idUsuario);
        $this->logService->registrar($idUsuario, $idEmpresa, 'eliminar', 'indices_financieros_indices', $id, null, null);
    }

    /** Activar/desactivar cualquier índice (estándar o personalizado) sin tocar su fórmula. */
    public function cambiarActivo(int $id, int $idEmpresa, int $idUsuario, bool $activo): void
    {
        $actual = $this->repository->getIndicePorId($id, $idEmpresa);
        if (!$actual) {
            throw new \Exception('Índice no encontrado.');
        }
        $data = $actual;
        $data['activo'] = $activo;
        $data['id_usuario'] = $idUsuario;
        $data['id_empresa'] = $idEmpresa;
        $this->repository->actualizarIndice($id, $data);
        $this->logService->registrar($idUsuario, $idEmpresa, 'actualizar', 'indices_financieros_indices', $id, $actual, $data);
    }

    /** Siembra el catálogo estándar (idempotente: no duplica si ya existen los códigos). */
    public function inicializarIndicesEstandar(int $idEmpresa, int $idUsuario): void
    {
        $existentes = array_column($this->repository->getIndices($idEmpresa), 'codigo');

        foreach ($this->catalogoEstandar() as $def) {
            if (in_array($def['codigo'], $existentes, true)) {
                continue;
            }
            $this->repository->crearIndice([
                'id_empresa' => $idEmpresa,
                'id_usuario' => $idUsuario,
                'codigo' => $def['codigo'],
                'nombre' => $def['nombre'],
                'categoria' => $def['categoria'],
                'tipo' => 'estandar',
                'unidad' => $def['unidad'],
                'formula' => $def['formula'],
                'descripcion' => $def['descripcion'],
                'orden' => $def['orden'],
                'activo' => true,
            ]);
        }
    }

    private function catalogoEstandar(): array
    {
        $g = fn (string $grupo) => ['grupo' => $grupo];
        $f = fn (string $fuente) => ['fuente' => $fuente];
        $op = fn (string $op, $l, $r) => ['op' => $op, 'left' => $l, 'right' => $r];

        return [
            // Liquidez
            ['codigo' => 'RAZON_CORRIENTE', 'nombre' => 'Razón Corriente', 'categoria' => 'liquidez', 'unidad' => 'razon', 'orden' => 1,
                'formula' => $op('/', $g('ACTIVO_CORRIENTE'), $g('PASIVO_CORRIENTE')),
                'descripcion' => 'Activo Corriente / Pasivo Corriente'],
            ['codigo' => 'PRUEBA_ACIDA', 'nombre' => 'Prueba Ácida', 'categoria' => 'liquidez', 'unidad' => 'razon', 'orden' => 2,
                'formula' => $op('/', $op('-', $g('ACTIVO_CORRIENTE'), $f('INVENTARIO_VALOR')), $g('PASIVO_CORRIENTE')),
                'descripcion' => '(Activo Corriente - Inventario) / Pasivo Corriente'],
            ['codigo' => 'CAPITAL_TRABAJO', 'nombre' => 'Capital de Trabajo', 'categoria' => 'liquidez', 'unidad' => 'monto', 'orden' => 3,
                'formula' => $op('-', $g('ACTIVO_CORRIENTE'), $g('PASIVO_CORRIENTE')),
                'descripcion' => 'Activo Corriente - Pasivo Corriente'],
            // Endeudamiento
            ['codigo' => 'ENDEUDAMIENTO_TOTAL', 'nombre' => 'Endeudamiento Total', 'categoria' => 'endeudamiento', 'unidad' => 'porcentaje', 'orden' => 1,
                'formula' => $op('/', $f('PASIVO_TOTAL'), $f('ACTIVO_TOTAL')),
                'descripcion' => 'Pasivo Total / Activo Total'],
            ['codigo' => 'APALANCAMIENTO', 'nombre' => 'Apalancamiento', 'categoria' => 'endeudamiento', 'unidad' => 'razon', 'orden' => 2,
                'formula' => $op('/', $f('PASIVO_TOTAL'), $f('PATRIMONIO')),
                'descripcion' => 'Pasivo Total / Patrimonio'],
            // Rentabilidad
            ['codigo' => 'MARGEN_BRUTO', 'nombre' => 'Margen Bruto', 'categoria' => 'rentabilidad', 'unidad' => 'porcentaje', 'orden' => 1,
                'formula' => $op('/', $op('-', $f('INGRESOS'), $f('COSTOS')), $f('INGRESOS')),
                'descripcion' => '(Ingresos - Costos) / Ingresos'],
            ['codigo' => 'MARGEN_NETO', 'nombre' => 'Margen Neto', 'categoria' => 'rentabilidad', 'unidad' => 'porcentaje', 'orden' => 2,
                'formula' => $op('/', $f('UTILIDAD_NETA'), $f('INGRESOS')),
                'descripcion' => 'Utilidad Neta / Ingresos'],
            ['codigo' => 'ROA', 'nombre' => 'ROA (Retorno sobre Activos)', 'categoria' => 'rentabilidad', 'unidad' => 'porcentaje', 'orden' => 3,
                'formula' => $op('/', $f('UTILIDAD_NETA'), $f('ACTIVO_TOTAL')),
                'descripcion' => 'Utilidad Neta / Activo Total'],
            ['codigo' => 'ROE', 'nombre' => 'ROE (Retorno sobre Patrimonio)', 'categoria' => 'rentabilidad', 'unidad' => 'porcentaje', 'orden' => 4,
                'formula' => $op('/', $f('UTILIDAD_NETA'), $f('PATRIMONIO')),
                'descripcion' => 'Utilidad Neta / Patrimonio'],
            // Actividad
            ['codigo' => 'ROTACION_INVENTARIO', 'nombre' => 'Rotación de Inventario', 'categoria' => 'actividad', 'unidad' => 'razon', 'orden' => 1,
                'formula' => $op('/', $f('COSTOS'), $f('INVENTARIO_VALOR')),
                'descripcion' => 'Costos / Valor de Inventario'],
            ['codigo' => 'DIAS_INVENTARIO', 'nombre' => 'Días de Inventario', 'categoria' => 'actividad', 'unidad' => 'dias', 'orden' => 2,
                'formula' => $op('/', $op('*', $f('INVENTARIO_VALOR'), $f('DIAS_PERIODO')), $f('COSTOS')),
                'descripcion' => '(Valor de Inventario x Días del período) / Costos'],
            ['codigo' => 'ROTACION_CARTERA', 'nombre' => 'Rotación de Cartera', 'categoria' => 'actividad', 'unidad' => 'razon', 'orden' => 3,
                'formula' => $op('/', $f('VENTAS'), $f('CXC_SALDO')),
                'descripcion' => 'Ventas / Saldo por Cobrar'],
            ['codigo' => 'DIAS_COBRO', 'nombre' => 'Días de Cobro (DSO)', 'categoria' => 'actividad', 'unidad' => 'dias', 'orden' => 4,
                'formula' => $op('/', $op('*', $f('CXC_SALDO'), $f('DIAS_PERIODO')), $f('VENTAS')),
                'descripcion' => '(Saldo por Cobrar x Días del período) / Ventas'],
            ['codigo' => 'ROTACION_CXP', 'nombre' => 'Rotación de Cuentas por Pagar', 'categoria' => 'actividad', 'unidad' => 'razon', 'orden' => 5,
                'formula' => $op('/', $f('COMPRAS'), $f('CXP_SALDO')),
                'descripcion' => 'Compras / Saldo por Pagar'],
            ['codigo' => 'DIAS_PAGO', 'nombre' => 'Días de Pago (DPO)', 'categoria' => 'actividad', 'unidad' => 'dias', 'orden' => 6,
                'formula' => $op('/', $op('*', $f('CXP_SALDO'), $f('DIAS_PERIODO')), $f('COMPRAS')),
                'descripcion' => '(Saldo por Pagar x Días del período) / Compras'],
            ['codigo' => 'CICLO_CONVERSION_EFECTIVO', 'nombre' => 'Ciclo de Conversión de Efectivo', 'categoria' => 'actividad', 'unidad' => 'dias', 'orden' => 7,
                'formula' => $op('-',
                    $op('+', $op('/', $op('*', $f('INVENTARIO_VALOR'), $f('DIAS_PERIODO')), $f('COSTOS')), $op('/', $op('*', $f('CXC_SALDO'), $f('DIAS_PERIODO')), $f('VENTAS'))),
                    $op('/', $op('*', $f('CXP_SALDO'), $f('DIAS_PERIODO')), $f('COMPRAS'))
                ),
                'descripcion' => 'Días Inventario + Días Cobro - Días Pago'],
        ];
    }

    // ════════════════════════════════════════════════════════════════════
    // CÁLCULO
    // ════════════════════════════════════════════════════════════════════

    /**
     * Tablero completo: los índices activos del período con su estado, explicación y fórmula, y su
     * comparación con otro período. Lo usan la pantalla, el PDF y el Excel.
     */
    public function calcularTablero(int $idEmpresa, string $fechaInicio, string $fechaFin, string $comparar = 'anio_anterior'): array
    {
        $this->rules->validarPeriodo($fechaInicio, $fechaFin, $comparar);

        // Un período que aún no termina se mide y se compara hasta hoy: con el año entero, los días
        // de cobro saldrían inflados y se compararía un año a medias con uno completo.
        $hoy = date('Y-m-d');
        $finMedido = ($fechaFin > $hoy && $fechaInicio <= $hoy) ? $hoy : $fechaFin;

        $valores = $this->resolverValores($idEmpresa, $fechaInicio, $fechaFin, $this->contarDias($fechaInicio, $finMedido));
        $rango = $this->rangoComparado($fechaInicio, $finMedido, $comparar);
        $anteriores = $rango ? $this->resolverValores($idEmpresa, $rango[0], $rango[1], $this->contarDias($rango[0], $rango[1])) : null;
        $hayAnterior = $anteriores !== null
            && array_filter($anteriores, fn ($v, $k) => !in_array($k, self::VALORES_SIN_PERIODO, true) && round($v, 2) != 0, ARRAY_FILTER_USE_BOTH) !== [];

        $formulasEstandar = array_column($this->catalogoEstandar(), null, 'codigo');
        $nombresGrupo = array_column($this->repository->getGrupos($idEmpresa), 'nombre', 'codigo');
        $sinClasificar = $this->contarSinClasificarConSaldo($idEmpresa, $fechaFin);

        $categorias = array_fill_keys(array_keys(IndicesFinancierosLectura::CATEGORIAS), []);
        $resumen = ['bien' => 0, 'vigilar' => 0, 'alerta' => 0];

        foreach ($this->repository->getIndices($idEmpresa, null, true) as $indice) {
            $codigo = (string) $indice['codigo'];
            $unidad = (string) $indice['unidad'];
            // La fórmula de un índice estándar es la del sistema (no se edita): la copia que se sembró
            // en la empresa puede ser de una versión anterior.
            $def = $indice['tipo'] === 'estandar' ? ($formulasEstandar[$codigo] ?? null) : null;
            $formula = $def['formula'] ?? (json_decode((string) $indice['formula'], true) ?: []);
            $descripcion = $def['descripcion'] ?? $indice['descripcion'];

            $valor = $this->valorIndice($codigo, $formula, $valores);
            $anterior = $hayAnterior ? $this->valorIndice($codigo, $formula, $anteriores) : null;
            $cambio = $valor !== null && $anterior !== null ? $valor - $anterior : null;
            $estado = IndicesFinancierosLectura::estado($codigo, $valor, $valores);
            if ($estado !== null) {
                $resumen[$estado]++;
            }

            $explicacion = IndicesFinancierosLectura::explicacion($codigo, $valor, $valores, $descripcion);
            if ($valor === null && $explicacion === '') {
                $divisor = IndicesFinancierosLectura::divisorEnCero($formula, fn (array $n) => $this->evaluarFormula($n, $valores), $nombresGrupo);
                $explicacion = $divisor !== null ? "No se puede calcular: $divisor es 0." : 'No se puede calcular.';
            }

            $categorias[$indice['categoria']][] = [
                'codigo'          => $codigo,
                'nombre'          => $indice['nombre'],
                'unidad'          => $unidad,
                'descripcion'     => $descripcion,
                'valor'           => $valor,
                'valor_texto'     => IndicesFinancierosLectura::formato($valor, $unidad),
                'anterior'        => $anterior,
                'anterior_texto'  => $hayAnterior ? IndicesFinancierosLectura::formato($anterior, $unidad) : '—',
                'cambio'          => $cambio,
                'cambio_texto'    => IndicesFinancierosLectura::formatoCambio($cambio, $unidad),
                'tendencia'       => IndicesFinancierosLectura::tendencia($codigo, $cambio, $unidad),
                'estado'          => $estado,
                'estado_texto'    => $estado !== null ? IndicesFinancierosLectura::ESTADOS[$estado] : 'Sin referencia',
                'explicacion'     => $explicacion,
                'desarrollo'      => IndicesFinancierosLectura::desarrollo($formula, $valores, $nombresGrupo)
                    . ' = ' . IndicesFinancierosLectura::formato($valor, $unidad),
            ];
        }

        return [
            'periodo'        => ['inicio' => $fechaInicio, 'fin' => $fechaFin, 'dias' => (int) $valores['DIAS_PERIODO']],
            'comparacion'    => $rango ? ['inicio' => $rango[0], 'fin' => $rango[1], 'hay_datos' => $hayAnterior] : null,
            'resumen'        => $resumen,
            'categorias'     => $categorias,
            'sin_clasificar' => $sinClasificar,
        ];
    }

    /** Valores que no prueban que el período comparado tuvo movimiento. */
    private const VALORES_SIN_PERIODO = ['DIAS_PERIODO', 'ACTIVO_FIJO_NETO', 'INVENTARIO_VALOR'];

    private function valorIndice(string $codigo, array $formula, array $valores): ?float
    {
        if (in_array($codigo, ['APALANCAMIENTO', 'ROE'], true) && IndicesFinancierosLectura::sinPatrimonio($valores)) {
            return null;
        }
        return $this->evaluarFormula($formula, $valores);
    }

    private function contarDias(string $inicio, string $fin): int
    {
        return (int) (new \DateTimeImmutable($inicio))->diff(new \DateTimeImmutable($fin))->days + 1;
    }

    /** Fechas del período con el que se compara, o null si no se compara. */
    private function rangoComparado(string $inicio, string $fin, string $comparar): ?array
    {
        if ($comparar === 'ninguna') {
            return null;
        }
        $ini = new \DateTimeImmutable($inicio);
        $ult = new \DateTimeImmutable($fin);
        $esFinDeMes = $ult->format('j') === $ult->format('t');

        if ($comparar === 'periodo_anterior') {
            // Meses completos: los mismos meses hacia atrás. Fechas sueltas: los mismos días hacia atrás.
            if ($ini->format('j') === '1' && $esFinDeMes) {
                $meses = ((int) $ult->format('Y') - (int) $ini->format('Y')) * 12 + (int) $ult->format('n') - (int) $ini->format('n') + 1;
                $desde = $ini->modify("-$meses months");
            } else {
                $desde = $ini->modify('-' . $this->contarDias($inicio, $fin) . ' days');
            }
            return [$desde->format('Y-m-d'), $ini->modify('-1 day')->format('Y-m-d')];
        }

        // Mismo período del año anterior, cuidando el 29 de febrero y los fines de mes.
        $unAnioAntes = function (\DateTimeImmutable $f, bool $finDeMes): string {
            $mes = $f->modify('first day of this month')->modify('-1 year');
            $dia = $finDeMes ? (int) $mes->format('t') : min((int) $f->format('j'), (int) $mes->format('t'));
            return $mes->format('Y-m-') . sprintf('%02d', $dia);
        };
        return [$unAnioAntes($ini, false), $unAnioAntes($ult, $esFinDeMes)];
    }

    /**
     * Desde cuándo se suman las cuentas de balance para tener su saldo a una fecha: el 1 de enero de
     * ese año, porque cada año empieza con su asiento de apertura (misma regla que Estados Financieros).
     */
    private function inicioDeSaldos(string $fechaCorte): string
    {
        return substr($fechaCorte, 0, 4) . '-01-01';
    }

    /**
     * Valor de cada término que puede usar una fórmula (grupos de cuentas y datos del sistema).
     * Balance, cartera e inventario: saldo a la fecha final. Resultados, ventas y compras: lo del período.
     */
    private function resolverValores(int $idEmpresa, string $fechaInicio, string $fechaFin, int $dias): array
    {
        $inicioSaldos = $this->inicioDeSaldos($fechaFin);
        $situacion = $this->estadosFinancierosService->getEstadoSituacionFinanciera($idEmpresa, $inicioSaldos, $fechaFin);
        $resultados = $this->estadosFinancierosService->getEstadoResultados($idEmpresa, $fechaInicio, $fechaFin);

        $filtrosPeriodo = ['fecha_desde' => $fechaInicio, 'fecha_hasta' => $fechaFin];
        $filtrosCorte = ['fecha_hasta' => $fechaFin];

        return $this->resolverValoresGrupo($idEmpresa, $inicioSaldos, $fechaInicio, $fechaFin) + [
            'ACTIVO_TOTAL' => (float) $situacion['totales']['activos'],
            'PASIVO_TOTAL' => (float) $situacion['totales']['pasivos'],
            'PATRIMONIO' => (float) $situacion['totales']['patrimonio'],
            'INGRESOS' => (float) $resultados['totales']['ingresos'],
            'COSTOS' => (float) $resultados['totales']['costos'],
            'GASTOS' => (float) $resultados['totales']['gastos'],
            'UTILIDAD_BRUTA' => (float) $resultados['totales']['utilidad_bruta'],
            'UTILIDAD_NETA' => (float) $resultados['totales']['utilidad_neta'],
            'CXC_SALDO' => (float) ($this->cxcRepository->getEstadisticas($idEmpresa, $filtrosCorte)['total_saldo'] ?? 0),
            'CXP_SALDO' => (float) ($this->cxpRepository->getEstadisticas($idEmpresa, $filtrosCorte)['total_saldo'] ?? 0),
            'INVENTARIO_VALOR' => (float) ($this->inventarioRepository->getExistenciasKpis($idEmpresa, ['fecha_corte' => $fechaFin])['valor_total'] ?? 0),
            'ACTIVO_FIJO_NETO' => $this->activoFijoRepository->getValorNetoAgregado($idEmpresa),
            // TODOS: facturas y recibos menos notas de crédito, lo mismo que suma la cartera por cobrar.
            'VENTAS' => (float) ($this->ventasRepository->getEstadisticas($idEmpresa, $filtrosPeriodo + ['tipo_documento' => 'TODOS'])['gran_total'] ?? 0),
            'COMPRAS' => (float) ($this->comprasRepository->getEstadisticas($idEmpresa, $filtrosPeriodo)['gran_total'] ?? 0),
            'DIAS_PERIODO' => (float) $dias,
        ];
    }

    /** Saldos por cuenta del rango, leídos una sola vez por petición. */
    private function saldos(int $idEmpresa, string $desde, string $hasta): array
    {
        return $this->saldosLeidos["$idEmpresa|$desde|$hasta"] ??= $this->estadosFinancierosRepository->getSaldos($idEmpresa, $desde, $hasta);
    }

    private array $saldosLeidos = [];

    /** Cuentas de activo y pasivo con saldo a la fecha que aún no son Corriente ni No corriente: faltan en la liquidez. */
    private function contarSinClasificarConSaldo(int $idEmpresa, string $fechaFin): int
    {
        $mapa = $this->repository->getMapaGrupoCuentas($idEmpresa);
        $n = 0;
        foreach ($this->saldos($idEmpresa, $this->inicioDeSaldos($fechaFin), $fechaFin) as $s) {
            if (in_array(substr((string) $s['codigo'], 0, 1), ['1', '2'], true) && !isset($mapa[(int) $s['id_cuenta']])
                && round((float) $s['total_debe'] - (float) $s['total_haber'], 2) != 0) {
                $n++;
            }
        }
        return $n;
    }

    private function resolverValoresGrupo(int $idEmpresa, string $inicioSaldos, string $fechaInicio, string $fechaFin): array
    {
        // Cuentas de balance (1, 2, 3): saldo a la fecha final. Las demás: movimiento del período.
        $saldoPorCuenta = [];
        $leer = function (string $desde, bool $deBalance) use ($idEmpresa, $fechaFin, &$saldoPorCuenta): void {
            foreach ($this->saldos($idEmpresa, $desde, $fechaFin) as $s) {
                $codigo = (string) $s['codigo'];
                if (in_array(substr($codigo, 0, 1), ['1', '2', '3'], true) === $deBalance) {
                    $saldoPorCuenta[(int) $s['id_cuenta']] = $this->saldoDirectoConSigno($codigo, (float) $s['total_debe'], (float) $s['total_haber']);
                }
            }
        };
        $leer($inicioSaldos, true);
        $leer($fechaInicio, false);

        $g = IndicesFinancierosLectura::GRUPO;
        $valores = ["{$g}ACTIVO_CORRIENTE" => 0.0, "{$g}ACTIVO_NO_CORRIENTE" => 0.0, "{$g}PASIVO_CORRIENTE" => 0.0, "{$g}PASIVO_NO_CORRIENTE" => 0.0];

        foreach ($this->repository->getMapaGrupoCuentas($idEmpresa) as $idCuenta => $grupo) {
            $valores[$g . $grupo] = ($valores[$g . $grupo] ?? 0.0) + ($saldoPorCuenta[$idCuenta] ?? 0.0);
        }

        foreach ($this->repository->getMapaCuentasGrupoPersonalizado($idEmpresa) as $codigoGrupo => $idCuentas) {
            $suma = 0.0;
            foreach ($idCuentas as $idCuenta) {
                $suma += $saldoPorCuenta[$idCuenta] ?? 0.0;
            }
            $valores[$g . $codigoGrupo] = $suma;
        }

        return $valores;
    }

    private function saldoDirectoConSigno(string $codigo, float $debe, float $haber): float
    {
        $prefijo = $codigo !== '' ? $codigo[0] : '1';
        // 1=Activo, 5=Costo, 6=Gasto → naturaleza deudora. 2=Pasivo, 3=Patrimonio, 4=Ingreso → acreedora.
        return in_array($prefijo, ['1', '5', '6'], true) ? ($debe - $haber) : ($haber - $debe);
    }

    /** Evaluador propio del árbol de fórmula — nunca eval(). Null ante división por cero o término faltante. */
    private function evaluarFormula(array $nodo, array $valores): ?float
    {
        if (array_key_exists('const', $nodo)) {
            return (float) $nodo['const'];
        }
        $clave = IndicesFinancierosLectura::clave($nodo);
        if ($clave !== null) {
            return (float) ($valores[$clave] ?? 0.0);
        }
        if (array_key_exists('op', $nodo)) {
            $izq = $this->evaluarFormula($nodo['left'], $valores);
            $der = $this->evaluarFormula($nodo['right'], $valores);
            if ($izq === null || $der === null) {
                return null;
            }
            return match ($nodo['op']) {
                '+' => $izq + $der,
                '-' => $izq - $der,
                '*' => $izq * $der,
                '/' => $der != 0.0 ? $izq / $der : null,
                default => null,
            };
        }
        return null;
    }

    // ════════════════════════════════════════════════════════════════════
    // PDF — datos de empresa + firmas de responsabilidad
    // ════════════════════════════════════════════════════════════════════

    /**
     * Genera el PDF de Índices Financieros (encabezado con logo/RUC de la empresa,
     * tablas por categoría y 3 firmas de responsabilidad) y lo envía al navegador.
     * Sigue el mismo estilo TCPDF que EstadosFinancierosService::exportarPdf y
     * ComprobanteCajaPdfService::dibujarEncabezado/dibujarFirmas/resolverLogo.
     */
    public function exportarPdf(array $tablero, array $empresa, string $nombreUsuario): void
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Sistema Contable');
        $pdf->SetAuthor((string) ($empresa['nombre'] ?? ''));
        $pdf->SetTitle('Índices Financieros');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(true, 30);
        $mL = 12;
        $pdf->SetMargins($mL, $mL, $mL);
        $pdf->AddPage();
        $contentW = 210 - (2 * $mL);
        $y0 = $mL;

        // Encabezado: logo (si existe) + nombre/RUC/dirección de la empresa
        $logoPath = $this->resolverLogo($empresa);
        $textoX = $mL;
        if ($logoPath !== '') {
            $pdf->Image($logoPath, $mL, $y0, 24, 0, '', '', 'T', false, 300);
            $textoX = $mL + 27;
        }
        $pdf->SetXY($textoX, $y0);
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->MultiCell($contentW - ($textoX - $mL), 5, strtoupper((string) ($empresa['nombre'] ?? '')), 0, 'L', false, 1);
        $pdf->SetFont('helvetica', '', 9);
        foreach (array_filter([
            !empty($empresa['ruc']) ? 'RUC: ' . $empresa['ruc'] : '',
            (string) ($empresa['direccion_matriz'] ?? $empresa['direccion'] ?? ''),
        ]) as $linea) {
            $pdf->SetX($textoX);
            $pdf->MultiCell($contentW - ($textoX - $mL), 4, $linea, 0, 'L', false, 1);
        }

        $pdf->Ln(4);
        $pdf->SetFont('helvetica', 'B', 13);
        $pdf->Cell(0, 7, 'ÍNDICES FINANCIEROS', 0, 1, 'C');
        $pdf->SetFont('helvetica', '', 9);
        $pdf->Cell(0, 5, 'Período: ' . $this->rangoTexto($tablero['periodo']), 0, 1, 'C');
        if ($tablero['comparacion']) {
            $pdf->Cell(0, 5, 'Comparado con: ' . $this->rangoTexto($tablero['comparacion']) . ($tablero['comparacion']['hay_datos'] ? '' : ' (sin datos)'), 0, 1, 'C');
        }
        $pdf->Ln(3);

        // Una tabla por categoría; en la misma celda de la explicación va la fórmula, para que no se separen al cambiar de página.
        $colores = ['bien' => '#146c43', 'vigilar' => '#997404', 'alerta' => '#b02a37'];
        $tendencias = ['mejora' => '#146c43', 'empeora' => '#b02a37'];
        $h = fn ($t) => htmlspecialchars((string) $t);
        $w = $tablero['comparacion'] ? [21, 12, 12, 13, 11, 31] : [26, 14, 0, 0, 12, 48];
        foreach (IndicesFinancierosLectura::CATEGORIAS as $clave => $cat) {
            $items = $tablero['categorias'][$clave] ?? [];
            if (!$items) {
                continue;
            }
            $comparado = fn (string $anterior, string $cambio) => $w[2] ? $anterior . $cambio : '';
            $html = '<table cellpadding="3" border="0.5"><thead><tr style="background-color:#e2e8f2;font-weight:bold;">'
                . '<th width="' . $w[0] . '%">' . $h($cat['titulo']) . '</th><th width="' . $w[1] . '%" align="right">Actual</th>'
                . $comparado('<th width="' . $w[2] . '%" align="right">Anterior</th>', '<th width="' . $w[3] . '%" align="right">Cambio</th>')
                . '<th width="' . $w[4] . '%" align="center">Estado</th><th width="' . $w[5] . '%">Qué significa</th></tr></thead><tbody>';
            foreach ($items as $i) {
                $html .= '<tr nobr="true"><td width="' . $w[0] . '%"><b>' . $h($i['nombre']) . '</b></td><td width="' . $w[1] . '%" align="right"><b>' . $h($i['valor_texto']) . '</b></td>'
                    . $comparado(
                        '<td width="' . $w[2] . '%" align="right">' . $h($i['anterior_texto']) . '</td>',
                        '<td width="' . $w[3] . '%" align="right" style="color:' . ($tendencias[$i['tendencia']] ?? '#444444') . ';">'
                            . str_replace(['▲ ', '▼ '], ['+', '-'], $h($i['cambio_texto'])) . '</td>'
                    )
                    . '<td width="' . $w[4] . '%" align="center" style="color:' . ($colores[$i['estado']] ?? '#777777') . ';">' . $h($i['estado_texto']) . '</td>'
                    . '<td width="' . $w[5] . '%">' . $h($i['explicacion']) . ($i['explicacion'] !== '' ? '<br>' : '')
                    . '<span style="color:#666666;font-size:6.5pt;">' . $h(str_replace('−', '-', $i['desarrollo'])) . '</span></td></tr>';
            }
            $pdf->SetFont('helvetica', '', 8);
            $pdf->writeHTML($html . '</tbody></table>', true, false, true, false, '');
            $pdf->Ln(1);
        }

        if ($tablero['sin_clasificar'] > 0) {
            $pdf->SetFont('helvetica', 'I', 8);
            $pdf->MultiCell(0, 4, $this->avisoSinClasificar($tablero['sin_clasificar']), 0, 'L', false, 1);
        }

        $this->dibujarFirmasResponsabilidad($pdf, $mL, $contentW, $nombreUsuario);

        if (ob_get_length()) {
            ob_end_clean();
        }
        $pdf->Output('indices_financieros_' . date('YmdHis') . '.pdf', 'D');
        exit;
    }

    /** Excel con las mismas columnas del tablero; los valores van como números, con el formato de su unidad. */
    public function exportarExcel(array $tablero, array $empresa): void
    {
        $reportes = new ReportService();
        $reportes->descargarSpreadsheet($this->construirExcel($tablero, $empresa, $reportes), 'indices_financieros');
    }

    public function construirExcel(array $tablero, array $empresa, ReportService $reportes): \PhpOffice\PhpSpreadsheet\Spreadsheet
    {
        $comparado = $tablero['comparacion'] !== null;
        $info = ['Empresa' => (string) ($empresa['nombre'] ?? ''), 'RUC' => (string) ($empresa['ruc'] ?? ''), 'Período' => $this->rangoTexto($tablero['periodo'])];
        if ($comparado) {
            $info['Comparado con'] = $this->rangoTexto($tablero['comparacion']) . ($tablero['comparacion']['hay_datos'] ? '' : ' (sin datos)');
        }
        if ($tablero['sin_clasificar'] > 0) {
            $info['Aviso'] = $this->avisoSinClasificar($tablero['sin_clasificar']);
        }

        $filas = [];
        $unidades = [];
        foreach (IndicesFinancierosLectura::CATEGORIAS as $clave => $cat) {
            foreach ($tablero['categorias'][$clave] ?? [] as $i) {
                $filas[] = array_merge(
                    [$cat['titulo'], $this->textoExcel($i['nombre']), $i['valor'] ?? 'N/D'],
                    $comparado ? [$i['anterior'] ?? $i['anterior_texto'], $i['cambio'] ?? '—'] : [],
                    [$i['estado_texto'], $this->textoExcel($i['explicacion']), $this->textoExcel($i['desarrollo'])]
                );
                $unidades[] = $i['unidad'];
            }
        }
        $titulos = array_merge(['Categoría', 'Índice', 'Actual'], $comparado ? ['Anterior', 'Cambio'] : [], ['Estado', 'Qué significa', 'De dónde sale']);
        $libro = $reportes->construirSpreadsheet($titulos, $filas, 'Índices financieros', 'Índices Financieros', $info);

        $hoja = $libro->getActiveSheet();
        $primera = 2 + count($info) + 2; // título, líneas de información, fila en blanco y encabezados
        $formatos = ['porcentaje' => '#,##0.00%', 'dias' => '#,##0.0" días"', 'monto' => '"$"#,##0.00'];
        foreach ($unidades as $n => $unidad) {
            $rango = 'C' . ($primera + $n) . ':' . ($comparado ? 'E' : 'C') . ($primera + $n);
            $hoja->getStyle($rango)->getNumberFormat()->setFormatCode($formatos[$unidad] ?? '#,##0.00');
            $hoja->getStyle($rango)->getAlignment()->setHorizontal('right');
        }
        return $libro;
    }

    /** Un texto escrito por el usuario que empieza con «=» no debe entrar al Excel como fórmula. */
    private function textoExcel(?string $texto): string
    {
        return preg_match('/^[=+\-@]/', (string) $texto) ? "'" . $texto : (string) $texto;
    }

    private function rangoTexto(array $rango): string
    {
        return date('d-m-Y', strtotime($rango['inicio'])) . ' al ' . date('d-m-Y', strtotime($rango['fin']));
    }

    private function avisoSinClasificar(int $cuentas): string
    {
        return ($cuentas === 1 ? 'Hay 1 cuenta de activo o pasivo con saldo sin clasificar' : "Hay $cuentas cuentas de activo y pasivo con saldo sin clasificar")
            . ' como corriente o no corriente: los índices de liquidez no la' . ($cuentas === 1 ? '' : 's') . ' incluyen.';
    }

    /** 3 firmas: Elaborado por (usuario actual) / Revisado por / Aprobado por. */
    private function dibujarFirmasResponsabilidad(TCPDF $pdf, float $mL, float $contentW, string $nombreUsuario): void
    {
        $yLinea = $pdf->GetY() + 20;
        if ($yLinea > 260) {
            $pdf->AddPage();
            $yLinea = 40;
        }

        $colW = $contentW / 3;
        $firmas = [
            ['Elaborado por', $nombreUsuario],
            ['Revisado por', ''],
            ['Aprobado por', ''],
        ];

        foreach ($firmas as $i => $f) {
            $x = $mL + $i * $colW;
            $pdf->Line($x + 6, $yLinea, $x + $colW - 6, $yLinea);
        }
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetXY($mL, $yLinea + 1);
        foreach ($firmas as $f) {
            $pdf->Cell($colW, 4, $f[0], 0, 0, 'C');
        }
        $pdf->SetFont('helvetica', '', 7.5);
        foreach ($firmas as $i => $f) {
            $x = $mL + $i * $colW;
            $pdf->SetXY($x + 3, $yLinea + 5);
            $pdf->MultiCell($colW - 6, 3.4, $f[1] !== '' ? $f[1] : ' ', 0, 'C', false, 0, '', '', true, 0, false, true, 0, 'T');
        }
    }

    /** Ruta en disco del logo de la empresa (maneja el prefijo web /sistema/public), igual que ComprobanteCajaPdfService::resolverLogo. */
    private function resolverLogo(array $empresa): string
    {
        $rutas = array_filter([$empresa['logo_ruta'] ?? '', $empresa['logo'] ?? '']);
        foreach ($rutas as $ruta) {
            $clean = ltrim((string) $ruta, '/');
            if (strpos($clean, 'sistema/public/') === 0) {
                $clean = substr($clean, strlen('sistema/public/'));
            } elseif (strpos($clean, 'sistema/') === 0) {
                $clean = substr($clean, strlen('sistema/'));
            }
            if (strpos($clean, 'public/') === 0) {
                $clean = substr($clean, strlen('public/'));
            }
            foreach ([\MVC_ROOT . '/public/' . $clean, \MVC_ROOT . '/' . $clean] as $cand) {
                if (is_file($cand)) {
                    return $cand;
                }
            }
        }
        return '';
    }
}
