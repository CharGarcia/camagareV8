<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ControlBancarioRepository;
use App\repositories\modulos\EmpresaRepository;
use App\Rules\modulos\ControlBancarioRules;
use App\Services\LogSistemaService;
use App\Services\ReportService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use TCPDF;

class ControlBancarioService
{
    /**
     * Cheques posfechados: ventana "por vencer" (días hacia adelante). Los que ya cumplieron
     * su fecha y siguen sin Fecha Banco se muestran todos, sin importar la antigüedad.
     * Única fuente: la usan el modal de Control Bancario y el aviso del navbar
     * (ContadoresNavbarService), para que los dos cuenten lo mismo.
     */
    public const DIAS_POSFECHADOS_POR_VENCER = 5;

    /**
     * Fuente del detalle de TODAS las cuentas: los cobros y pagos registrados en Ingresos y
     * Egresos (fecha y número del documento), nunca el mayor contable. Decisión del usuario
     * (28-09-2026): el módulo resume lo que se registra en Ingresos/Egresos y no depende de los
     * asientos — que además mezclaban el mayor de varias cuentas bancarias cuando compartían
     * la misma cuenta contable. El repositorio arma esa fuente (baseTesoreria) cuando recibe
     * cuenta contable 0.
     */
    private const FUENTE_INGRESOS_EGRESOS = 0;

    private EmpresaRepository $empresaRepo;

    public function __construct(
        private ControlBancarioRepository $repository,
        private ControlBancarioRules $rules,
        private LogSistemaService $logService,
        private ReportService $reportService,
        ?EmpresaRepository $empresaRepo = null
    ) {
        $this->empresaRepo = $empresaRepo ?? new EmpresaRepository();
    }

    public function getFormasBancarias(int $idEmpresa): array
    {
        return $this->repository->getFormasBancarias($idEmpresa);
    }

    // ── Grupo RUC (conciliación consolidada entre establecimientos) ─────────

    /** IDs de empresas del mismo RUC accesibles al usuario. Ver EmpresaRepository::getIdsGrupoRucAccesible(). */
    private function idsGrupoAccesible(int $idEmpresa, int $idUsuario): array
    {
        return $this->empresaRepo->getIdsGrupoRucAccesible($idEmpresa, $idUsuario);
    }

    /** ¿$idUsuario puede operar (clasificar/quitar) sobre $idEmpresaObjetivo desde su sesión en $idEmpresaActiva? */
    public function empresaAccesibleDelGrupo(int $idEmpresaActiva, int $idEmpresaObjetivo, int $idUsuario): bool
    {
        if ($idEmpresaObjetivo === $idEmpresaActiva) {
            return true;
        }
        return in_array($idEmpresaObjetivo, $this->idsGrupoAccesible($idEmpresaActiva, $idUsuario), true);
    }

    /**
     * Todas las formas bancarias del grupo RUC accesible, agrupadas por cuenta real
     * (banco + número de cuenta). Sirve para que el selector muestre, junto a cada cuenta de
     * la empresa activa, cuántos establecimientos más comparten esa misma cuenta.
     *
     * @return array<int, array{id_banco:int, numero_cuenta:string, formas:array}> indexado por
     *         id_forma_pago de la empresa activa (para casar 1 a 1 con getFormasBancarias()).
     */
    public function getGruposDeCuentas(int $idEmpresa, int $idUsuario): array
    {
        $idsGrupo = $this->idsGrupoAccesible($idEmpresa, $idUsuario);
        if (count($idsGrupo) <= 1) {
            return [];
        }
        $todas = $this->repository->getFormasBancariasDeEmpresas($idsGrupo);

        // Agrupar por (id_banco, numero_cuenta normalizado).
        $porCuenta = [];
        foreach ($todas as $f) {
            if (empty($f['id_banco']) || trim((string) $f['numero_cuenta']) === '') {
                continue;
            }
            $clave = $f['id_banco'] . '|' . trim((string) $f['numero_cuenta']);
            $porCuenta[$clave][] = $f;
        }

        // Solo interesan los grupos con formas de MÁS DE UNA empresa (si no, no hay nada que consolidar).
        $out = [];
        foreach ($porCuenta as $formas) {
            $idsEmpresasDelGrupo = array_unique(array_map(static fn ($f) => (int) $f['id_empresa'], $formas));
            if (count($idsEmpresasDelGrupo) < 2) {
                continue;
            }
            foreach ($formas as $f) {
                if ((int) $f['id_empresa'] === $idEmpresa) {
                    $out[(int) $f['id']] = $formas;
                }
            }
        }
        return $out;
    }

    /**
     * Resuelve el grupo de formas bancarias (empresa+forma+cuenta contable) que representan la
     * MISMA cuenta real que $idFormaPago, dentro del RUC accesible por el usuario. Si no hay
     * ninguna otra empresa con esa cuenta, devuelve solo la propia (comportamiento idéntico al
     * caso no consolidado).
     */
    public function resolverGrupoCuenta(int $idEmpresa, int $idFormaPago, int $idUsuario): array
    {
        $forma = $this->getFormaBancariaOFallar($idFormaPago, $idEmpresa);
        $propia = $forma + ['id_empresa' => $idEmpresa, 'empresa_nombre' => null, 'establecimiento' => null];

        if (empty($forma['id_banco']) || trim((string) ($forma['numero_cuenta'] ?? '')) === '') {
            return [$propia];
        }

        $idsGrupo = $this->idsGrupoAccesible($idEmpresa, $idUsuario);
        if (count($idsGrupo) <= 1) {
            return [$propia];
        }

        $todas = $this->repository->getFormasBancariasDeEmpresas($idsGrupo);
        $numBase = trim((string) $forma['numero_cuenta']);
        $pares = array_values(array_filter($todas, static function ($f) use ($forma, $numBase) {
            return (int) $f['id_banco'] === (int) $forma['id_banco'] && trim((string) $f['numero_cuenta']) === $numBase;
        }));

        return $pares ?: [$propia];
    }

    public function getAniosDisponibles(int $idEmpresa): array
    {
        return $this->repository->getAniosDisponibles($idEmpresa);
    }

    private function getFormaBancariaOFallar(int $idFormaPago, int $idEmpresa): array
    {
        $forma = $this->repository->getFormaBancaria($idFormaPago, $idEmpresa);
        if (!$forma) {
            throw new \Exception('La cuenta bancaria seleccionada no es válida.');
        }
        return $forma;
    }

    /**
     * Resumen para las tarjetas KPI, en base al rango de fechas seleccionado:
     * saldo inicial del período, créditos (depósitos/entradas), débitos (pagos/salidas)
     * y saldo final = saldo inicial + créditos - débitos.
     */
    public function getResumenPeriodo(int $idEmpresa, int $idFormaPago, string $fechaInicio, string $fechaFin): array
    {
        $forma = $this->getFormaBancariaOFallar($idFormaPago, $idEmpresa);
        $saldoInicialCuenta = $this->repository->getSaldoInicial($idEmpresa, $idFormaPago);

        $resumen = $this->repository->getResumenPeriodo($idEmpresa, self::FUENTE_INGRESOS_EGRESOS, $fechaInicio, $fechaFin, $idFormaPago);

        $saldoInicial = $saldoInicialCuenta + $resumen['delta_antes'];
        $saldoFinal = $saldoInicial + $resumen['creditos'] - $resumen['debitos'];

        return [
            'saldo_inicial' => $saldoInicial,
            'creditos' => $resumen['creditos'],
            'debitos' => $resumen['debitos'],
            'saldo_final' => $saldoFinal,
        ];
    }

    public function getMovimientos(
        int $idEmpresa,
        int $idFormaPago,
        array $filtros,
        int $page,
        int $perPage,
        string $ordenCol,
        string $ordenDir
    ): array {
        $forma = $this->getFormaBancariaOFallar($idFormaPago, $idEmpresa);
        $saldoInicial = $this->repository->getSaldoInicial($idEmpresa, $idFormaPago);

        $result = $this->repository->getMovimientos(
            $idEmpresa,
            $idFormaPago,
            self::FUENTE_INGRESOS_EGRESOS,
            $saldoInicial,
            $filtros,
            $page,
            $perPage,
            $ordenCol,
            $ordenDir
        );

        $hoy = date('Y-m-d');
        foreach ($result['rows'] as &$row) {
            $row['es_posfechado'] = ($row['tipo_transaccion'] === 'CHEQUE' && !empty($row['fecha_cheque']) && $row['fecha_cheque'] > $hoy);
        }
        unset($row);

        return $result;
    }

    public function getChequesPosfechados(int $idEmpresa, ?int $idFormaPago, string $direccion, bool $incluirNoCobrados = false): array
    {
        return $this->repository->getChequesPosfechados($idEmpresa, $idFormaPago, $direccion, $incluirNoCobrados);
    }

    /** Impide reclasificar/quitar un movimiento cuya fecha cae dentro de un período ya conciliado (bloqueado). */
    private function verificarNoConciliado(int $idFormaPago, int $idCuentaContable, int $idAsientoDetalle, int $idEmpresa): void
    {
        $fechaAsiento = $this->repository->getFechaAsientoDeDetalle($idAsientoDetalle, $idEmpresa, $idCuentaContable);
        if ($fechaAsiento === null) {
            return;
        }
        $this->verificarNoConciliadoPorFecha($idFormaPago, $fechaAsiento);
    }

    /**
     * Mismo bloqueo, pero partiendo de la fecha del movimiento — el camino de las cuentas sin
     * contabilidad, donde la fecha viene del cobro/pago y no de un asiento.
     */
    private function verificarNoConciliadoPorFecha(int $idFormaPago, string $fecha): void
    {
        $conciliacion = $this->repository->getConciliacionVigentePorFecha($idFormaPago, $fecha);
        if ($conciliacion) {
            $desde = date('d-m-Y', strtotime($conciliacion['fecha_inicio']));
            $hasta = date('d-m-Y', strtotime($conciliacion['fecha_fin']));
            throw new \Exception("Este movimiento pertenece a un período ya conciliado ({$desde} al {$hasta}). Debes reabrir esa conciliación para poder editarlo.");
        }
    }

    /**
     * Movimiento tal como lo muestra el listado (con su clasificación ya aplicada), buscado por
     * su anclaje: la línea del asiento o el cobro/pago. null si no se encuentra.
     */
    private function getMovimientoPorAnclaje(int $idEmpresa, int $idFormaPago, array $data): ?array
    {
        $forma = $this->repository->getFormaBancaria($idFormaPago, $idEmpresa);
        if (!$forma) {
            return null;
        }
        [$origenTipo, $origenId] = $this->resolverOrigen($data);
        $idAsientoDetalle = (int) ($data['id_asiento_detalle'] ?? 0);

        $filtros = $idAsientoDetalle > 0
            ? ['id_asiento_detalle' => $idAsientoDetalle]
            : ['origen_tipo' => $origenTipo, 'origen_id' => $origenId];
        if ($idAsientoDetalle <= 0 && $origenTipo === null) {
            return null;
        }

        $res = $this->repository->getMovimientos(
            $idEmpresa,
            $idFormaPago,
            self::FUENTE_INGRESOS_EGRESOS,
            0.0,
            $filtros,
            1,
            1,
            'fecha_asiento',
            'ASC'
        );
        return $res['rows'][0] ?? null;
    }

    /**
     * Cuando el movimiento está enlazado a un ingreso/egreso, deja en $data los valores reales
     * del documento (tipo, dirección y datos del cheque) y conserva la observación ya guardada:
     * desde Control Bancario solo se registra la Fecha Banco. Si no hay documento detrás
     * (asiento manual), $data queda como vino y todo sigue siendo editable.
     */
    private function fijarDatosDeDocumento(int $idEmpresa, array $data): array
    {
        $idFormaPago = (int) ($data['id_forma_pago'] ?? 0);
        if ($idFormaPago <= 0) {
            return $data;
        }

        $mov = $this->getMovimientoPorAnclaje($idEmpresa, $idFormaPago, $data);
        if (!$mov || !in_array($mov['tiene_documento'], [true, 't', '1', 1], true)) {
            return $data;
        }

        $data['tipo_transaccion'] = $mov['tipo_transaccion'];
        $data['cheque_direccion'] = $mov['cheque_direccion'];
        $data['numero_cheque'] = $mov['numero_cheque'];
        $data['fecha_cheque'] = $mov['fecha_cheque'];
        $data['observacion'] = $mov['observacion'];

        return $data;
    }

    /**
     * Normaliza el anclaje al cobro/pago que envía la vista para las cuentas sin contabilidad.
     * Devuelve [null, 0] si el payload no trae un origen válido.
     */
    private function resolverOrigen(array $data): array
    {
        $tipo = strtolower(trim((string) ($data['origen_tipo'] ?? '')));
        $id = (int) ($data['origen_id'] ?? 0);
        // trasp_in / trasp_out: entrada o salida de un traspaso de fondos (id del traspaso).
        if (!in_array($tipo, ['ingreso', 'egreso', 'trasp_in', 'trasp_out', 'liq_tarj', 'liq_tarj_l'], true) || $id <= 0) {
            return [null, 0];
        }
        return [$tipo, $id];
    }

    /**
     * Marca el período [fechaInicio, fechaFin] de una cuenta como conciliado con el banco,
     * bloqueando la reclasificación de sus movimientos. Guarda el saldo final calculado por
     * el sistema en ese momento (y, si se indica, el saldo del estado de cuenta del banco).
     */
    public function conciliarPeriodo(int $idEmpresa, int $idUsuario, array $data): array
    {
        $this->rules->validarConciliacion($data);
        $idFormaPago = (int) $data['id_forma_pago'];
        $fechaInicio = (string) $data['fecha_inicio'];
        $fechaFin = (string) $data['fecha_fin'];

        $this->getFormaBancariaOFallar($idFormaPago, $idEmpresa);

        if ($this->repository->existeSolapamientoConciliacion($idFormaPago, $fechaInicio, $fechaFin)) {
            throw new \Exception('Ya existe una conciliación vigente que se superpone con ese rango de fechas.');
        }

        $resumen = $this->getResumenPeriodo($idEmpresa, $idFormaPago, $fechaInicio, $fechaFin);

        $this->repository->beginTransaction();
        try {
            $id = $this->repository->crearConciliacion([
                'id_empresa' => $idEmpresa,
                'id_forma_pago' => $idFormaPago,
                'fecha_inicio' => $fechaInicio,
                'fecha_fin' => $fechaFin,
                'saldo_inicial' => $resumen['saldo_inicial'],
                'saldo_final' => $resumen['saldo_final'],
                'saldo_banco' => ($data['saldo_banco'] ?? '') !== '' ? (float) $data['saldo_banco'] : null,
                'observaciones' => $data['observaciones'] ?? null,
                'usuario_id' => $idUsuario,
            ]);
            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }

        $conciliacion = $this->repository->getConciliacionPorId($id, $idEmpresa);
        $this->logService->registrar($idUsuario, $idEmpresa, 'crear', 'control_bancario_conciliaciones', $id, null, $conciliacion);

        return $conciliacion ?? [];
    }

    /**
     * Comprobación del período contra la contabilidad (solo lectura). Compara el saldo en libros
     * según Ingresos/Egresos (saldo inicial + todos los cobros y pagos, cheques incluidos desde
     * que se emiten, igual que los registra la contabilidad) con el saldo de la cuenta contable,
     * al inicio y al fin del período, y lista las partidas del período que explican la diferencia.
     *
     * La cuenta contable es la que de verdad mueven los asientos: la regla de la forma en
     * Configuración Contable (cobros / pagos) o, si no hay, su cuenta base (ver
     * ControlBancarioRepository::getCuentasEfectivasForma). Si cobros y pagos van a cuentas
     * distintas, se comparan las dos juntas.
     *
     * Si la cuenta contable la comparten varias cuentas bancarias, se comparan todas juntas: la
     * contabilidad no las distingue. De cada una entra solo el flujo (cobros o pagos) que va a
     * esas cuentas.
     *
     * @param bool $conPartidas false = solo los saldos de cada lado, sin el detalle por
     *             documento (cuadro "Cuadre con módulos" de Estados Financieros).
     */
    public function getComprobacionContable(int $idEmpresa, int $idFormaPago, string $fechaInicio, string $fechaFin, bool $conPartidas = true): array
    {
        $this->rules->validarConciliacion([
            'id_forma_pago' => $idFormaPago, 'fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin,
        ]);
        $forma = $this->getFormaBancariaOFallar($idFormaPago, $idEmpresa);
        $efectivas = $this->repository->getCuentasEfectivasForma($idEmpresa, $idFormaPago);
        $idsCuentas = array_values(array_unique(array_filter([$efectivas['cobro'], $efectivas['pago']])));
        if (!$idsCuentas) {
            return ['sin_cuenta_contable' => true, 'forma' => $forma['nombre']];
        }

        $formas = $this->repository->getFormasBancariasPorCuentas($idEmpresa, $idsCuentas);
        $idsFormasCobro = [];
        $idsFormasPago = [];
        $saldoInicial = 0.0;
        foreach ($formas as $f) {
            if (in_array((int) $f['id_cuenta_cobro'], $idsCuentas, true)) {
                $idsFormasCobro[] = (int) $f['id'];
            }
            if (in_array((int) $f['id_cuenta_pago'], $idsCuentas, true)) {
                $idsFormasPago[] = (int) $f['id'];
            }
            $saldoInicial += $this->repository->getSaldoInicial($idEmpresa, (int) $f['id']);
        }

        $t = $this->repository->getTotalesCruceContable($idEmpresa, $idsCuentas, $idsFormasCobro, $idsFormasPago, $fechaInicio, $fechaFin);
        $limite = 3000;
        $partidas = $conPartidas
            ? $this->repository->getPartidasCruceContable($idEmpresa, $idsCuentas, $idsFormasCobro, $idsFormasPago, $fechaInicio, $fechaFin, $limite + 1)
            : [];
        $truncado = count($partidas) > $limite;
        $partidas = array_slice($partidas, 0, $limite);

        $librosIni = round($saldoInicial + $t['doc_ini'], 2);
        $librosFin = round($saldoInicial + $t['doc_fin'], 2);
        $contIni = round($t['cont_ini'], 2);
        $contFin = round($t['cont_fin'], 2);

        // Mayor comparado: arranca en el saldo al inicio de cada lado y arrastra fila por fila,
        // así la primera fila donde cambia la diferencia acumulada es donde se descuadra.
        $saldoLibros = $librosIni;
        $saldoCont = $contIni;
        $resumenClases = [];
        $conDiferencia = 0;
        foreach ($partidas as &$p) {
            $saldoLibros = round($saldoLibros + (float) $p['efecto_doc'], 2);
            $saldoCont = round($saldoCont + (float) $p['efecto_contable'], 2);
            $p['saldo_libros'] = $saldoLibros;
            $p['saldo_contable'] = $saldoCont;
            $p['diferencia_acumulada'] = round($saldoLibros - $saldoCont, 2);

            $c = $p['clase'];
            if ($c === 'cuadra') {
                continue;
            }
            $conDiferencia++;
            $resumenClases[$c]['cantidad'] = ($resumenClases[$c]['cantidad'] ?? 0) + 1;
            $resumenClases[$c]['diferencia'] = round(($resumenClases[$c]['diferencia'] ?? 0) + (float) $p['diferencia'], 2);
        }
        unset($p);

        return [
            'sin_cuenta_contable' => false,
            'cuentas' => $this->repository->getCuentasContables($idEmpresa, $idsCuentas),
            // Si cobros y pagos van a cuentas distintas, cuál es cuál (para explicarlo en pantalla).
            'cuenta_cobro' => $efectivas['cobro'],
            'cuenta_pago' => $efectivas['pago'],
            'formas' => $formas,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'saldo_inicial_bancos' => round($saldoInicial, 2),
            'inicio' => ['libros' => $librosIni, 'contable' => $contIni, 'diferencia' => round($librosIni - $contIni, 2)],
            'fin' => ['libros' => $librosFin, 'contable' => $contFin, 'diferencia' => round($librosFin - $contFin, 2)],
            'diferencia_periodo' => round(($librosFin - $librosIni) - ($contFin - $contIni), 2),
            'resumen_clases' => $resumenClases,
            'partidas' => $partidas,
            'partidas_con_diferencia' => $conDiferencia,
            'truncado' => $truncado,
            'limite' => $limite,
        ];
    }

    public function reabrirConciliacion(int $idEmpresa, int $idUsuario, int $idConciliacion): void
    {
        $antes = $this->repository->getConciliacionPorId($idConciliacion, $idEmpresa);
        if (!$antes || !empty($antes['eliminado'])) {
            throw new \Exception('La conciliación indicada no existe o ya fue reabierta.');
        }

        $this->repository->beginTransaction();
        try {
            $this->repository->reabrirConciliacion($idConciliacion, $idEmpresa, $idUsuario);
            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }

        $this->logService->registrar($idUsuario, $idEmpresa, 'eliminar', 'control_bancario_conciliaciones', $idConciliacion, $antes, null);
    }

    /**
     * Historial de conciliaciones de la cuenta. Marca 'desactualizada' cuando el saldo final
     * recalculado hoy ya no coincide con el que se guardó al momento de conciliar (indicio de
     * que algo se registró/editó después con fecha dentro de ese período).
     */
    public function getConciliaciones(int $idEmpresa, int $idFormaPago): array
    {
        $conciliaciones = $this->repository->listarConciliaciones($idEmpresa, $idFormaPago);
        foreach ($conciliaciones as &$c) {
            if (!empty($c['eliminado'])) {
                $c['desactualizada'] = false;
                continue;
            }
            $resumenActual = $this->getResumenPeriodo($idEmpresa, $idFormaPago, $c['fecha_inicio'], $c['fecha_fin']);
            $c['desactualizada'] = abs($resumenActual['saldo_final'] - (float) $c['saldo_final']) > 0.005;
            $c['saldo_final_actual'] = $resumenActual['saldo_final'];
        }
        unset($c);
        return $conciliaciones;
    }

    /** Conciliación vigente que cubre por completo el rango indicado (para el badge del período mostrado). */
    public function getConciliacionDelRango(int $idFormaPago, string $fechaInicio, string $fechaFin): ?array
    {
        $ini = $this->repository->getConciliacionVigentePorFecha($idFormaPago, $fechaInicio);
        $fin = $this->repository->getConciliacionVigentePorFecha($idFormaPago, $fechaFin);
        if ($ini && $fin && $ini['id'] === $fin['id']) {
            return $ini;
        }
        return null;
    }

    /**
     * Arma todos los datos del reporte de Conciliación Bancaria para el período:
     * resumen (saldo inicial/créditos/débitos/saldo final), el detalle completo de
     * movimientos (cobros y pagos de Ingresos/Egresos de la cuenta), separado en créditos y débitos, y
     * los cheques emitidos en circulación / cobrados en el período.
     */
    public function getReporteConciliacion(int $idEmpresa, int $idFormaPago, string $fechaInicio, string $fechaFin): array
    {
        $forma = $this->getFormaBancariaOFallar($idFormaPago, $idEmpresa);
        $idCuenta = self::FUENTE_INGRESOS_EGRESOS;

        foreach ($this->repository->getFormasBancarias($idEmpresa) as $f) {
            if ((int) $f['id'] === $idFormaPago) {
                $forma = $f;
                break;
            }
        }

        $resumen = $this->getResumenPeriodo($idEmpresa, $idFormaPago, $fechaInicio, $fechaFin);

        $saldoInicialCuenta = $this->repository->getSaldoInicial($idEmpresa, $idFormaPago);
        $mov = $this->repository->getMovimientos(
            $idEmpresa,
            $idFormaPago,
            $idCuenta,
            $saldoInicialCuenta,
            ['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin, 'buscar' => ''],
            1,
            1000000,
            'fecha_asiento',
            'ASC'
        );
        $movimientos = $mov['rows'];

        $creditos = array_values(array_filter($movimientos, fn ($r) => (float) $r['debe'] > 0));
        $debitos = array_values(array_filter($movimientos, fn ($r) => (float) $r['haber'] > 0));

        return [
            'forma' => $forma,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'resumen' => $resumen,
            'movimientos' => $movimientos,
            'creditos' => $creditos,
            'debitos' => $debitos,
            // El detalle siempre sale de Ingresos/Egresos (ver FUENTE_INGRESOS_EGRESOS).
            'sin_contabilidad' => true,
            'cheques_no_cobrados' => $this->repository->getChequesEmitidosNoCobrados($idEmpresa, $idFormaPago, $idCuenta, $fechaInicio, $fechaFin),
            'cheques_cobrados' => $this->repository->getChequesEmitidosCobradosEnPeriodo($idEmpresa, $idFormaPago, $idCuenta, $fechaInicio, $fechaFin),
        ];
    }

    // ── Variantes consolidadas (mismo dato, sumado/unido sobre $pares de resolverGrupoCuenta()) ──
    //
    // Cada $pares es la salida de resolverGrupoCuenta(): una fila por cada empresa_formas_pago
    // que representa la MISMA cuenta real (banco + número de cuenta) en el RUC accesible. Se
    // reutilizan los métodos de una sola cuenta (sin tocarlos) y se suman/unen los resultados en
    // PHP — el plan de cuentas es propio de cada empresa, así que nunca hay un solo
    // id_cuenta_contable que abarque el grupo.

    /** Resumen del período, sumado sobre todas las cuentas del grupo. */
    public function getResumenPeriodoGrupo(array $pares, string $fechaInicio, string $fechaFin): array
    {
        $saldoInicial = 0.0;
        $creditos = 0.0;
        $debitos = 0.0;
        foreach ($pares as $p) {
            $idEmpresa = (int) $p['id_empresa'];
            $idCuenta = self::FUENTE_INGRESOS_EGRESOS;
            $saldoCuenta = $this->repository->getSaldoInicial($idEmpresa, (int) $p['id']);
            $r = $this->repository->getResumenPeriodo($idEmpresa, $idCuenta, $fechaInicio, $fechaFin, (int) $p['id']);
            $saldoInicial += $saldoCuenta + $r['delta_antes'];
            $creditos += $r['creditos'];
            $debitos += $r['debitos'];
        }
        return [
            'saldo_inicial' => $saldoInicial,
            'creditos' => $creditos,
            'debitos' => $debitos,
            'saldo_final' => $saldoInicial + $creditos - $debitos,
        ];
    }

    /**
     * Movimientos consolidados: une el mayor de cada cuenta del grupo, recalcula el saldo
     * acumulado en orden cronológico real (no el de cada cuenta por separado, que perdería
     * sentido al mezclarlos) y pagina en PHP sobre el conjunto ya unido.
     */
    public function getMovimientosGrupo(array $pares, array $filtros, int $page, int $perPage, string $ordenCol, string $ordenDir): array
    {
        $fechaInicio = $filtros['fecha_inicio'] ?? null;
        $fechaFin = $filtros['fecha_fin'] ?? ($fechaInicio ?: null);

        $todas = [];
        $saldoInicioRango = 0.0;
        foreach ($pares as $p) {
            $idEmpresa = (int) $p['id_empresa'];
            $idForma = (int) $p['id'];
            $idCuenta = self::FUENTE_INGRESOS_EGRESOS;
            $saldoCuenta = $this->repository->getSaldoInicial($idEmpresa, $idForma);

            if ($fechaInicio) {
                $r = $this->repository->getResumenPeriodo($idEmpresa, $idCuenta, $fechaInicio, $fechaFin, $idForma);
                $saldoInicioRango += $saldoCuenta + $r['delta_antes'];
            } else {
                $saldoInicioRango += $saldoCuenta;
            }

            // Sin paginar (perPage alto, mismo patrón que getReporteConciliacion): se necesita
            // TODO el rango filtrado para poder unir y recalcular el saldo acumulado consolidado.
            $res = $this->repository->getMovimientos($idEmpresa, $idForma, $idCuenta, $saldoCuenta, $filtros, 1, 1000000, 'fecha_asiento', 'ASC');
            foreach ($res['rows'] as $row) {
                $row['id_empresa'] = $idEmpresa;
                $row['id_forma_pago'] = $idForma;
                $row['empresa_nombre'] = $p['empresa_nombre'] ?? null;
                $row['establecimiento'] = $p['establecimiento'] ?? null;
                $todas[] = $row;
            }
        }

        // Se ordena por la fecha con la que cada movimiento pesa en el banco (fecha_efectiva:
        // en un cheque, la Fecha Banco), igual que hace el repositorio para una sola cuenta.
        // Cuando la cuenta no tiene contabilidad, id_asiento/id_asiento_detalle vienen NULL y el
        // desempate lo da la fila de pago (origen_id).
        usort($todas, static function ($a, $b) {
            return [$a['fecha_efectiva'] ?? $a['fecha_asiento'], (int) $a['id_asiento'], (int) $a['id_asiento_detalle'], (int) ($a['origen_id'] ?? 0)]
                <=> [$b['fecha_efectiva'] ?? $b['fecha_asiento'], (int) $b['id_asiento'], (int) $b['id_asiento_detalle'], (int) ($b['origen_id'] ?? 0)];
        });
        // Un cheque todavía no cobrado (afecta_saldo = 0) no mueve el saldo del banco.
        $acum = $saldoInicioRango;
        foreach ($todas as &$row) {
            if ((int) ($row['afecta_saldo'] ?? 1) === 1) {
                $acum += (float) $row['debe'] - (float) $row['haber'];
            }
            $row['saldo_acumulado'] = $acum;
        }
        unset($row);

        if (!in_array($ordenCol, self::COLUMNAS_ORDEN_GRUPO, true)) {
            $ordenCol = 'fecha_asiento';
        }
        $dir = strtoupper($ordenDir) === 'DESC' ? -1 : 1;
        usort($todas, static function ($a, $b) use ($ordenCol, $dir) {
            $va = $a[$ordenCol] ?? null;
            $vb = $b[$ordenCol] ?? null;
            if ($va == $vb) { return 0; }
            return ($va <=> $vb) * $dir;
        });

        $total = count($todas);
        $rows = array_slice($todas, max(0, ($page - 1) * $perPage), $perPage);

        $hoy = date('Y-m-d');
        foreach ($rows as &$row) {
            $row['es_posfechado'] = ($row['tipo_transaccion'] === 'CHEQUE' && !empty($row['fecha_cheque']) && $row['fecha_cheque'] > $hoy);
        }
        unset($row);

        return ['total' => $total, 'rows' => $rows];
    }

    private const COLUMNAS_ORDEN_GRUPO = [
        'fecha_asiento', 'fecha_banco', 'fecha_cheque', 'tipo_transaccion',
        'nombre_entidad', 'numero_comprobante', 'debe', 'haber',
        'numero_cheque', 'beneficiario_cheque', 'documento_referencia',
        'referencia_detalle', 'saldo_acumulado', 'empresa_nombre',
    ];

    /** Cheques posfechados de todas las cuentas del grupo, unidos y ordenados por fecha. */
    public function getChequesPosfechadosGrupo(array $pares, string $direccion, bool $incluirNoCobrados = false): array
    {
        $todas = [];
        foreach ($pares as $p) {
            $rows = $this->repository->getChequesPosfechados((int) $p['id_empresa'], (int) $p['id'], $direccion, $incluirNoCobrados);
            foreach ($rows as $r) {
                $r['empresa_nombre'] = $p['empresa_nombre'] ?? null;
                $r['id_empresa'] = (int) $p['id_empresa']; // el protesto opera sobre la empresa del cheque
                $todas[] = $r;
            }
        }
        usort($todas, static fn ($a, $b) => ($a['fecha_cheque'] ?? '') <=> ($b['fecha_cheque'] ?? ''));
        return $todas;
    }

    /**
     * Marca conciliado el período en TODAS las cuentas del grupo (una fila de conciliación por
     * cada empresa_formas_pago), en una sola transacción: o se concilian todas, o ninguna.
     */
    public function conciliarPeriodoGrupo(array $pares, int $idUsuario, array $data): array
    {
        $this->rules->validarConciliacion($data);
        $fechaInicio = (string) $data['fecha_inicio'];
        $fechaFin = (string) $data['fecha_fin'];

        foreach ($pares as $p) {
            if ($this->repository->existeSolapamientoConciliacion((int) $p['id'], $fechaInicio, $fechaFin)) {
                $nombre = $p['empresa_nombre'] ?? ('establecimiento ' . ($p['establecimiento'] ?? $p['id_empresa']));
                throw new \Exception("Ya existe una conciliación vigente para {$nombre} que se superpone con ese rango de fechas.");
            }
        }

        $creadas = [];
        $this->repository->beginTransaction();
        try {
            foreach ($pares as $p) {
                $idEmpresa = (int) $p['id_empresa'];
                $idForma = (int) $p['id'];
                $resumen = $this->getResumenPeriodo($idEmpresa, $idForma, $fechaInicio, $fechaFin);
                $id = $this->repository->crearConciliacion([
                    'id_empresa' => $idEmpresa,
                    'id_forma_pago' => $idForma,
                    'fecha_inicio' => $fechaInicio,
                    'fecha_fin' => $fechaFin,
                    'saldo_inicial' => $resumen['saldo_inicial'],
                    'saldo_final' => $resumen['saldo_final'],
                    'saldo_banco' => ($data['saldo_banco'] ?? '') !== '' ? (float) $data['saldo_banco'] : null,
                    'observaciones' => $data['observaciones'] ?? null,
                    'usuario_id' => $idUsuario,
                ]);
                $creadas[] = ['id_empresa' => $idEmpresa, 'id' => $id];
            }
            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }

        foreach ($creadas as $c) {
            $conc = $this->repository->getConciliacionPorId($c['id'], $c['id_empresa']);
            $this->logService->registrar($idUsuario, $c['id_empresa'], 'crear', 'control_bancario_conciliaciones', $c['id'], null, $conc);
        }

        return ['ok' => true, 'creadas' => count($creadas)];
    }

    /** Historial de conciliaciones de todas las cuentas del grupo, unido y marcado por establecimiento. */
    public function getConciliacionesGrupo(array $pares): array
    {
        $todas = [];
        foreach ($pares as $p) {
            $idEmpresa = (int) $p['id_empresa'];
            $idForma = (int) $p['id'];
            foreach ($this->getConciliaciones($idEmpresa, $idForma) as $c) {
                $c['empresa_nombre'] = $p['empresa_nombre'] ?? null;
                $c['establecimiento'] = $p['establecimiento'] ?? null;
                $todas[] = $c;
            }
        }
        usort($todas, static fn ($a, $b) => $b['fecha_inicio'] <=> $a['fecha_inicio']);
        return $todas;
    }

    /** Vigente solo si TODAS las cuentas del grupo tienen una conciliación que cubre exactamente el mismo rango. */
    public function getConciliacionDelRangoGrupo(array $pares, string $fechaInicio, string $fechaFin): ?array
    {
        foreach ($pares as $p) {
            $c = $this->getConciliacionDelRango((int) $p['id'], $fechaInicio, $fechaFin);
            if (!$c) {
                return null;
            }
        }
        return ['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin, 'grupo' => true];
    }

    /** Igual que getReporteConciliacion() pero uniendo todas las cuentas del grupo. */
    public function getReporteConciliacionGrupo(array $pares, string $fechaInicio, string $fechaFin): array
    {
        $resumen = $this->getResumenPeriodoGrupo($pares, $fechaInicio, $fechaFin);
        $mov = $this->getMovimientosGrupo($pares, ['fecha_inicio' => $fechaInicio, 'fecha_fin' => $fechaFin, 'buscar' => ''], 1, 1000000, 'fecha_asiento', 'ASC');
        $movimientos = $mov['rows'];

        $chequesNoCobrados = [];
        $chequesCobrados = [];
        foreach ($pares as $p) {
            $idEmpresa = (int) $p['id_empresa'];
            $idForma = (int) $p['id'];
            $idCuenta = self::FUENTE_INGRESOS_EGRESOS;
            foreach ($this->repository->getChequesEmitidosNoCobrados($idEmpresa, $idForma, $idCuenta, $fechaInicio, $fechaFin) as $r) {
                $r['empresa_nombre'] = $p['empresa_nombre'] ?? null;
                $chequesNoCobrados[] = $r;
            }
            foreach ($this->repository->getChequesEmitidosCobradosEnPeriodo($idEmpresa, $idForma, $idCuenta, $fechaInicio, $fechaFin) as $r) {
                $r['empresa_nombre'] = $p['empresa_nombre'] ?? null;
                $chequesCobrados[] = $r;
            }
        }

        $nombres = array_unique(array_filter(array_map(static fn ($p) => $p['empresa_nombre'] ?? null, $pares)));
        $formaConsolidada = [
            'id' => null,
            'nombre' => 'Consolidado (' . count($pares) . ' establecimiento' . (count($pares) === 1 ? '' : 's') . ')',
            'tipo' => null,
            'tipo_cuenta' => $pares[0]['tipo_cuenta'] ?? null,
            'numero_cuenta' => $pares[0]['numero_cuenta'] ?? '',
            'id_cuenta_contable' => null,
            'cuenta_codigo' => null,
            'cuenta_nombre' => implode(' / ', $nombres),
            'nombre_banco' => $pares[0]['nombre_banco'] ?? null,
        ];

        return [
            'forma' => $formaConsolidada,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'resumen' => $resumen,
            'movimientos' => $movimientos,
            'creditos' => array_values(array_filter($movimientos, fn ($r) => (float) $r['debe'] > 0)),
            'debitos' => array_values(array_filter($movimientos, fn ($r) => (float) $r['haber'] > 0)),
            // El detalle siempre sale de Ingresos/Egresos (ver FUENTE_INGRESOS_EGRESOS).
            'sin_contabilidad' => true,
            'cheques_no_cobrados' => $chequesNoCobrados,
            'cheques_cobrados' => $chequesCobrados,
        ];
    }

    /**
     * Crea o actualiza la clasificación manual de un movimiento (tipo, cheque, fechas).
     * No toca el asiento contable: solo la anotación propia de este módulo.
     */
    public function guardarClasificacion(int $idEmpresa, int $idUsuario, array $data): array
    {
        // Si el movimiento viene de un cobro/pago real, sus datos (tipo, cheque, glosa) los
        // manda ese documento: aquí solo se concilia. Se releen del origen y se ignora lo que
        // haya mandado el cliente, para que el bloqueo no dependa solo de la interfaz.
        $data = $this->fijarDatosDeDocumento($idEmpresa, $data);

        $data['tipo_transaccion'] = strtoupper((string) ($data['tipo_transaccion'] ?? ''));
        $data['cheque_direccion'] = !empty($data['cheque_direccion']) ? strtoupper((string) $data['cheque_direccion']) : null;
        $this->rules->validarClasificacion($data);

        $idFormaPago = (int) $data['id_forma_pago'];
        $idAsientoDetalle = (int) ($data['id_asiento_detalle'] ?? 0);
        $forma = $this->getFormaBancariaOFallar($idFormaPago, $idEmpresa);

        // Cuenta sin contabilidad: la anotación se ancla al cobro/pago, no a una línea de asiento.
        [$origenTipo, $origenId] = $this->resolverOrigen($data);
        $porOrigen = ($idAsientoDetalle <= 0);

        if ($porOrigen) {
            if ($origenTipo === null) {
                throw new \Exception('No se pudo identificar el movimiento a clasificar.');
            }
            $fecha = $this->repository->getFechaMovimientoTesoreria($origenTipo, $origenId, $idEmpresa, $idFormaPago);
            if ($fecha === null) {
                throw new \Exception('El movimiento indicado no pertenece a esta cuenta bancaria.');
            }
            $this->verificarNoConciliadoPorFecha($idFormaPago, $fecha);
            $antes = $this->repository->getClasificacionPorOrigen($origenTipo, $origenId, $idEmpresa);
        } else {
            if (!$this->repository->validarAsientoDetalle($idAsientoDetalle, $idEmpresa, (int) $forma['id_cuenta_contable'])) {
                throw new \Exception('El movimiento indicado no pertenece a esta cuenta bancaria.');
            }

            $this->verificarNoConciliado($idFormaPago, (int) $forma['id_cuenta_contable'], $idAsientoDetalle, $idEmpresa);
            $antes = $this->repository->getClasificacionPorAsientoDetalle($idAsientoDetalle, $idEmpresa);
        }

        $this->repository->beginTransaction();
        try {
            $id = $this->repository->upsertClasificacion([
                'id_empresa' => $idEmpresa,
                'id_asiento_detalle' => $porOrigen ? null : $idAsientoDetalle,
                'origen_tipo' => $porOrigen ? $origenTipo : null,
                'origen_id' => $porOrigen ? $origenId : null,
                'id_forma_pago' => $idFormaPago,
                'tipo_transaccion' => $data['tipo_transaccion'],
                'cheque_direccion' => $data['cheque_direccion'],
                'numero_cheque' => $data['numero_cheque'] ?? null,
                'fecha_cheque' => $data['fecha_cheque'] ?? null,
                'fecha_banco' => $data['fecha_banco'] ?? null,
                'observacion' => $data['observacion'] ?? null,
                'usuario_id' => $idUsuario,
            ]);
            // Cheque posfechado con cuenta puente: la Fecha Banco genera (o mueve) su asiento de
            // cobro en la misma transacción; si no se puede contabilizar, no se guarda la fecha.
            if ($porOrigen && in_array($origenTipo, ['ingreso', 'egreso'], true)) {
                (new ChequePosfechadoService(null, $this->logService))->sincronizarCobro($idEmpresa, $id, $idUsuario);
            }
            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }

        $despues = $porOrigen
            ? $this->repository->getClasificacionPorOrigen($origenTipo, $origenId, $idEmpresa)
            : $this->repository->getClasificacionPorAsientoDetalle($idAsientoDetalle, $idEmpresa);
        $this->logService->registrar(
            $idUsuario,
            $idEmpresa,
            $antes ? 'actualizar' : 'crear',
            'control_bancario_movimientos',
            $id,
            $antes,
            $despues
        );

        return $despues ?? [];
    }

    /**
     * Registra la Fecha Banco de un movimiento (cobro/pago de la cuenta) DENTRO de la transacción
     * del llamador: no la abre ni la cierra. La usa la carga del estado de cuenta
     * (ControlBancarioExtractoService) para aplicar o deshacer muchas líneas en una sola
     * transacción. Mismas reglas que guardarClasificacion(): el movimiento debe ser de la cuenta,
     * no puede caer en un período conciliado, y el cheque posfechado con cuenta puente mueve su
     * asiento de cobro (si no se puede contabilizar, lanza y el llamador revierte todo).
     *
     * $fechaBanco null + $quitar = true elimina la clasificación (vuelve a como estaba antes de
     * que existiera); con $quitar = false deja la clasificación con Fecha Banco vacía.
     *
     * @return array{id:int, antes:?array, despues:?array}
     */
    public function fijarFechaBancoEnTransaccion(
        int $idEmpresa,
        int $idUsuario,
        int $idFormaPago,
        string $origenTipo,
        int $origenId,
        ?string $fechaBanco,
        bool $quitar = false
    ): array {
        [$origenTipo, $origenId] = $this->resolverOrigen(['origen_tipo' => $origenTipo, 'origen_id' => $origenId]);
        if ($origenTipo === null) {
            throw new \Exception('No se pudo identificar el movimiento.');
        }
        $fecha = $this->repository->getFechaMovimientoTesoreria($origenTipo, $origenId, $idEmpresa, $idFormaPago);
        if ($fecha === null) {
            throw new \Exception('El movimiento ya no pertenece a esta cuenta bancaria (fue anulado, eliminado o cambió de forma de pago).');
        }
        $this->verificarNoConciliadoPorFecha($idFormaPago, $fecha);
        $antes = $this->repository->getClasificacionPorOrigen($origenTipo, $origenId, $idEmpresa);

        if ($quitar && $fechaBanco === null) {
            if (!$antes) {
                return ['id' => 0, 'antes' => null, 'despues' => null];
            }
            $this->repository->quitarClasificacionPorOrigen($origenTipo, $origenId, $idEmpresa, $idUsuario);
            if (in_array($origenTipo, ['ingreso', 'egreso'], true)) {
                (new ChequePosfechadoService(null, $this->logService))->sincronizarCobro($idEmpresa, (int) $antes['id'], $idUsuario);
            }
            return ['id' => (int) $antes['id'], 'antes' => $antes, 'despues' => null];
        }

        // Datos del movimiento tal como los muestra el listado: el tipo y el cheque los manda el
        // documento; aquí solo cambia la Fecha Banco.
        $mov = $this->getMovimientoPorAnclaje($idEmpresa, $idFormaPago, [
            'origen_tipo' => $origenTipo, 'origen_id' => $origenId,
        ]);
        if (!$mov) {
            throw new \Exception('No se encontró el movimiento en la cuenta bancaria.');
        }
        $tipo = strtoupper((string) $mov['tipo_transaccion']);
        if (!in_array($tipo, ['DEPOSITO', 'CHEQUE', 'TRANSFERENCIA', 'DEBITO', 'NOTA_DEBITO', 'NOTA_CREDITO', 'OTRO'], true)) {
            // Tipos del cobro que la clasificación no admite (tarjeta, Payphone…).
            $tipo = (float) $mov['debe'] > 0 ? 'DEPOSITO' : 'DEBITO';
        }
        $data = [
            'origen_tipo' => $origenTipo,
            'origen_id' => $origenId,
            'id_forma_pago' => $idFormaPago,
            'tipo_transaccion' => $tipo,
            'cheque_direccion' => $tipo === 'CHEQUE' ? (strtoupper((string) ($mov['cheque_direccion'] ?? '')) ?: null) : null,
            'numero_cheque' => $mov['numero_cheque'] ?? null,
            'fecha_cheque' => $mov['fecha_cheque'] ?? null,
            'fecha_banco' => $fechaBanco,
            'observacion' => $mov['observacion'] ?? null,
        ];
        $this->rules->validarClasificacion($data);

        $id = $this->repository->upsertClasificacion([
            'id_empresa' => $idEmpresa,
            'id_asiento_detalle' => null,
            'origen_tipo' => $origenTipo,
            'origen_id' => $origenId,
            'id_forma_pago' => $idFormaPago,
            'tipo_transaccion' => $data['tipo_transaccion'],
            'cheque_direccion' => $data['cheque_direccion'],
            'numero_cheque' => $data['numero_cheque'],
            'fecha_cheque' => $data['fecha_cheque'],
            'fecha_banco' => $fechaBanco,
            'observacion' => $data['observacion'],
            'usuario_id' => $idUsuario,
        ]);
        if (in_array($origenTipo, ['ingreso', 'egreso'], true)) {
            (new ChequePosfechadoService(null, $this->logService))->sincronizarCobro($idEmpresa, $id, $idUsuario);
        }

        return [
            'id' => $id,
            'antes' => $antes,
            'despues' => $this->repository->getClasificacionPorOrigen($origenTipo, $origenId, $idEmpresa),
        ];
    }

    /**
     * Movimientos de la cuenta para cruzar con el estado de cuenta (carga del extracto): los del
     * rango [desde, hasta] por la fecha con que pesan en el banco, más los cheques todavía sin
     * cobrar girados entre $desdeCheques y $hasta (un cheque se cobra semanas después de girarse).
     */
    public function getMovimientosParaCruce(int $idEmpresa, int $idFormaPago, string $desde, string $hasta, string $desdeCheques): array
    {
        $this->getFormaBancariaOFallar($idFormaPago, $idEmpresa);
        $grande = 1000000;
        $porClave = [];
        $consultas = [
            ['fecha_inicio' => $desde, 'fecha_fin' => $hasta],
            ['fecha_inicio' => $desdeCheques, 'fecha_fin' => $hasta, 'cheque' => 'NO_COBRADOS'],
        ];
        foreach ($consultas as $filtros) {
            $res = $this->repository->getMovimientos(
                $idEmpresa, $idFormaPago, self::FUENTE_INGRESOS_EGRESOS, 0.0, $filtros, 1, $grande, 'fecha_asiento', 'ASC'
            );
            foreach ($res['rows'] as $r) {
                if (empty($r['origen_tipo']) || empty($r['origen_id'])) {
                    continue;
                }
                $porClave[$r['origen_tipo'] . ':' . $r['origen_id']] = $r;
            }
        }
        return array_values($porClave);
    }

    public function quitarClasificacion(int $idEmpresa, int $idUsuario, int $idAsientoDetalle, array $data = []): void
    {
        [$origenTipo, $origenId] = $this->resolverOrigen($data);
        $porOrigen = ($idAsientoDetalle <= 0);

        $antes = $porOrigen && $origenTipo !== null
            ? $this->repository->getClasificacionPorOrigen($origenTipo, $origenId, $idEmpresa)
            : $this->repository->getClasificacionPorAsientoDetalle($idAsientoDetalle, $idEmpresa);
        if (!$antes) {
            throw new \Exception('Este movimiento no tiene una clasificación manual que quitar.');
        }

        $idFormaPago = (int) $antes['id_forma_pago'];
        $forma = $this->getFormaBancariaOFallar($idFormaPago, $idEmpresa);

        if ($porOrigen) {
            $fecha = $this->repository->getFechaMovimientoTesoreria($origenTipo, $origenId, $idEmpresa, $idFormaPago);
            if ($fecha !== null) {
                $this->verificarNoConciliadoPorFecha($idFormaPago, $fecha);
            }
        } else {
            $this->verificarNoConciliado($idFormaPago, (int) $forma['id_cuenta_contable'], $idAsientoDetalle, $idEmpresa);
        }

        $this->repository->beginTransaction();
        try {
            if ($porOrigen) {
                $this->repository->quitarClasificacionPorOrigen($origenTipo, $origenId, $idEmpresa, $idUsuario);
                // Sin Fecha Banco el cheque posfechado vuelve a la cuenta puente: se anula su asiento de cobro.
                if (in_array($origenTipo, ['ingreso', 'egreso'], true)) {
                    (new ChequePosfechadoService(null, $this->logService))->sincronizarCobro($idEmpresa, (int) $antes['id'], $idUsuario);
                }
            } else {
                $this->repository->quitarClasificacion($idAsientoDetalle, $idEmpresa, $idUsuario);
            }
            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }

        $this->logService->registrar($idUsuario, $idEmpresa, 'eliminar', 'control_bancario_movimientos', (int) $antes['id'], $antes, null);
    }

    /**
     * Valor de una columna del listado (catálogo «Personalizar», ColumnasReporte) para el
     * Excel y el PDF: texto, o número en los importes.
     */
    private function valorColumna(array $r, string $clave): string|float
    {
        $fecha = static fn ($v): string => !empty($v) ? date('d-m-Y', strtotime((string) $v)) : '';
        $esCheque = ($r['tipo_transaccion'] ?? '') === 'CHEQUE';
        return match ($clave) {
            'fecha_asiento'       => $fecha($r['fecha_asiento'] ?? null),
            'fecha_banco'         => $fecha($r['fecha_banco'] ?? null),
            'comprobante'         => (string) (($r['numero_comprobante'] ?? '') ?: 'S/N'),
            'tipo'                => (string) ($r['tipo_transaccion'] ?? ''),
            'cheque'              => (string) (($r['numero_cheque'] ?? '') ?: ''),
            'fecha_cheque'        => $esCheque ? $fecha($r['fecha_cheque'] ?? null) : '',
            'beneficiario_cheque' => (string) ($r['beneficiario_cheque'] ?? ''),
            'documento'           => (string) (($r['documento_referencia'] ?? '') ?: ''),
            'tercero'             => (string) (($r['nombre_entidad'] ?? '') ?: ''),
            'glosa'               => (string) (($r['referencia_detalle'] ?? '') ?: (($r['concepto'] ?? '') ?: '')),
            'debe'                => (float) ($r['debe'] ?? 0),
            'haber'               => (float) ($r['haber'] ?? 0),
            'saldo'               => (float) ($r['saldo_acumulado'] ?? 0),
            default               => '',
        };
    }

    /**
     * Excel del listado. $columnas: las visibles del Excel según «Personalizar»
     * (clave => definición de ColumnasReporte).
     */
    public function exportarExcel(array $rows, string $empresaNombre, string $cuentaNombre, array $columnas): void
    {
        $headers = [];
        foreach ($columnas as $col) {
            foreach ((array) $col['excel'] as $h) {
                $headers[] = $h;
            }
        }
        $dataExport = [];
        foreach ($rows as $r) {
            $fila = [];
            foreach (array_keys($columnas) as $clave) {
                $fila[] = $this->valorColumna($r, $clave);
            }
            $dataExport[] = $fila;
        }

        $this->reportService->exportToExcel('ConciliacionBancaria', $headers, $dataExport, 'Conciliación Bancaria', "{$empresaNombre} - {$cuentaNombre}");
    }

    /**
     * Excel de Conciliación Bancaria: hoja "Conciliación" (resumen + detalle de créditos/débitos
     * + cheques emitidos no cobrados/cobrados en el período) y hoja "Mayor Contable" (todos los
     * movimientos de la cuenta contable asignada, para el mismo período).
     */
    public function exportarConciliacionExcel(array $reporte, string $empresaNombre): void
    {
        if (ob_get_length()) {
            ob_end_clean();
        }

        $forma = $reporte['forma'];
        $cuentaNombre = $forma['nombre'] . (!empty($forma['numero_cuenta']) ? ' (' . $forma['numero_cuenta'] . ')' : '');
        $periodo = date('d-m-Y', strtotime($reporte['fecha_inicio'])) . ' al ' . date('d-m-Y', strtotime($reporte['fecha_fin']));

        $spreadsheet = new Spreadsheet();

        // ── Hoja 1: Conciliación ────────────────────────────────────────────
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Conciliación');
        $row = $this->xlsTitulo($sheet, 1, "{$empresaNombre} — CONCILIACIÓN BANCARIA", "{$cuentaNombre}  |  Período: {$periodo}");

        $row = $this->xlsSeccion($sheet, $row + 1, 'RESUMEN DEL PERÍODO');
        $sheet->fromArray(['Saldo Inicial', 'Créditos', 'Débitos', 'Saldo Final'], null, "A{$row}");
        $this->xlsEstiloEncabezado($sheet, "A{$row}:D{$row}");
        $row++;
        $sheet->fromArray([
            (float) $reporte['resumen']['saldo_inicial'],
            (float) $reporte['resumen']['creditos'],
            (float) $reporte['resumen']['debitos'],
            (float) $reporte['resumen']['saldo_final'],
        ], null, "A{$row}");
        $sheet->getStyle("A{$row}:D{$row}")->getNumberFormat()->setFormatCode('#,##0.00');
        $row += 2;

        $row = $this->xlsTablaMovimientos($sheet, $row, 'DETALLE DE CRÉDITOS (entradas)', $reporte['creditos'], 'debe');
        $row = $this->xlsTablaMovimientos($sheet, $row + 1, 'DETALLE DE DÉBITOS (salidas)', $reporte['debitos'], 'haber');
        $row = $this->xlsTablaCheques($sheet, $row + 1, 'CHEQUES GIRADOS PENDIENTES DE COBRO (no descontados del saldo)', $reporte['cheques_no_cobrados'], false);
        $row = $this->xlsTablaCheques($sheet, $row + 1, 'CHEQUES COBRADOS POR EL BANCO EN EL PERÍODO', $reporte['cheques_cobrados'], true);

        foreach (range('A', 'H') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        // ── Hoja 2: Mayor Contable (o Movimientos, si la cuenta no lleva contabilidad) ──
        $sheetMayor = $spreadsheet->createSheet();
        $cuentaCodigo = $forma['cuenta_codigo'] ?? '';
        $cuentaCtbNombre = $forma['cuenta_nombre'] ?? '';
        $sinContabilidad = !empty($reporte['sin_contabilidad']);
        $sheetMayor->setTitle($sinContabilidad ? 'Movimientos' : 'Mayor Contable');
        $tituloHoja = $sinContabilidad ? 'MOVIMIENTOS DE LA CUENTA' : 'MAYOR CONTABLE';
        $subtituloHoja = $sinContabilidad
            ? "{$cuentaNombre}  |  Período: {$periodo}"
            : "Cuenta: {$cuentaCodigo} - {$cuentaCtbNombre}  |  Período: {$periodo}";
        $rowM = $this->xlsTitulo($sheetMayor, 1, "{$empresaNombre} — {$tituloHoja}", $subtituloHoja);
        $rowM++;
        $headersMayor = ['Fecha', 'Fecha Banco', 'Comprobante', 'Tipo', 'Documento Ref.', 'Tercero', 'Glosa', 'Debe', 'Haber', 'Saldo'];
        $sheetMayor->fromArray($headersMayor, null, "A{$rowM}");
        $this->xlsEstiloEncabezado($sheetMayor, 'A' . $rowM . ':J' . $rowM);
        $rowM++;
        foreach ($reporte['movimientos'] as $m) {
            $sheetMayor->fromArray([
                !empty($m['fecha_asiento']) ? date('d-m-Y', strtotime($m['fecha_asiento'])) : '',
                !empty($m['fecha_banco']) ? date('d-m-Y', strtotime($m['fecha_banco'])) : '',
                $m['numero_comprobante'] ?: 'S/N',
                $m['tipo_transaccion'],
                $m['documento_referencia'] ?: '',
                $m['nombre_entidad'] ?: '',
                $m['referencia_detalle'] ?: $m['concepto'] ?: '',
                (float) $m['debe'],
                (float) $m['haber'],
                (float) $m['saldo_acumulado'],
            ], null, "A{$rowM}");
            $rowM++;
        }
        foreach (range('A', 'J') as $col) {
            $sheetMayor->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'ConciliacionBancaria_' . date('Ymd_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $filename . '"');
        header('Cache-Control: max-age=0');
        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    private function xlsTitulo($sheet, int $row, string $titulo, string $subtitulo): int
    {
        $sheet->setCellValue("A{$row}", mb_strtoupper($titulo));
        $sheet->mergeCells("A{$row}:J{$row}");
        $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(13);
        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $row++;
        $sheet->setCellValue("A{$row}", $subtitulo);
        $sheet->mergeCells("A{$row}:J{$row}");
        $sheet->getStyle("A{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        return $row;
    }

    private function xlsSeccion($sheet, int $row, string $titulo): int
    {
        $sheet->setCellValue("A{$row}", $titulo);
        $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(11);
        return $row + 1;
    }

    private function xlsEstiloEncabezado($sheet, string $rango): void
    {
        $sheet->getStyle($rango)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '4472C4']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }

    /** Escribe una sección de créditos o débitos (fecha, comprobante, tercero, glosa, monto) con subtotal. */
    private function xlsTablaMovimientos($sheet, int $row, string $titulo, array $rows, string $campoMonto): int
    {
        $row = $this->xlsSeccion($sheet, $row, $titulo);
        $sheet->fromArray(['Fecha', 'Comprobante', 'Tercero', 'Glosa', 'Monto'], null, "A{$row}");
        $this->xlsEstiloEncabezado($sheet, "A{$row}:E{$row}");
        $row++;
        $subtotal = 0.0;
        if (empty($rows)) {
            $sheet->setCellValue("A{$row}", 'Sin movimientos.');
            return $row + 1;
        }
        foreach ($rows as $r) {
            $monto = (float) $r[$campoMonto];
            $subtotal += $monto;
            $sheet->fromArray([
                !empty($r['fecha_asiento']) ? date('d-m-Y', strtotime($r['fecha_asiento'])) : '',
                $r['numero_comprobante'] ?: 'S/N',
                $r['nombre_entidad'] ?: '',
                $r['referencia_detalle'] ?: $r['concepto'] ?: '',
                $monto,
            ], null, "A{$row}");
            $row++;
        }
        $sheet->setCellValue("D{$row}", 'SUBTOTAL');
        $sheet->getStyle("D{$row}")->getFont()->setBold(true);
        $sheet->setCellValue("E{$row}", $subtotal);
        $sheet->getStyle("E{$row}")->getFont()->setBold(true);
        return $row + 1;
    }

    /** Escribe una sección de cheques (no cobrados o cobrados en el período). */
    private function xlsTablaCheques($sheet, int $row, string $titulo, array $rows, bool $conFechaBanco): int
    {
        $row = $this->xlsSeccion($sheet, $row, $titulo);
        $headers = $conFechaBanco
            ? ['Fecha Emisión', 'Fecha Cobro (Banco)', 'Nº Cheque', 'Beneficiario', 'Monto']
            : ['Fecha Emisión', 'Nº Cheque', 'Beneficiario', 'Monto'];
        $sheet->fromArray($headers, null, "A{$row}");
        $this->xlsEstiloEncabezado($sheet, 'A' . $row . ':' . ($conFechaBanco ? 'E' : 'D') . $row);
        $row++;
        if (empty($rows)) {
            $sheet->setCellValue("A{$row}", 'Sin cheques.');
            return $row + 1;
        }
        foreach ($rows as $r) {
            $monto = (float) $r['haber'];
            $vals = $conFechaBanco
                ? [
                    !empty($r['fecha_asiento']) ? date('d-m-Y', strtotime($r['fecha_asiento'])) : '',
                    !empty($r['fecha_banco']) ? date('d-m-Y', strtotime($r['fecha_banco'])) : '',
                    $r['numero_cheque'] ?: '',
                    $r['nombre_entidad'] ?: '',
                    $monto,
                ]
                : [
                    !empty($r['fecha_asiento']) ? date('d-m-Y', strtotime($r['fecha_asiento'])) : '',
                    $r['numero_cheque'] ?: '',
                    $r['nombre_entidad'] ?: '',
                    $monto,
                ];
            $sheet->fromArray($vals, null, "A{$row}");
            $row++;
        }
        return $row + 1;
    }

    /**
     * PDF del listado. $columnas: las visibles del PDF según «Personalizar» (clave => definición
     * de ColumnasReporte); el ancho (%) se reparte entre ellas. $horizontal: orientación elegida.
     */
    public function exportarPdf(array $rows, string $empresaNombre, string $cuentaNombre, array $columnas, bool $horizontal = true): void
    {
        $pdf = new TCPDF($horizontal ? 'L' : 'P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Sistema Contable');
        $pdf->SetAuthor($empresaNombre);
        $pdf->SetTitle('Conciliación Bancaria');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetAutoPageBreak(true, 15);
        $pdf->AddPage();

        $pdf->SetFont('helvetica', 'B', 14);
        $pdf->Cell(0, 8, strtoupper($empresaNombre), 0, 1, 'C');
        $pdf->SetFont('helvetica', 'B', 12);
        $pdf->Cell(0, 8, 'CONCILIACIÓN BANCARIA - ' . mb_strtoupper($cuentaNombre), 0, 1, 'C');
        $pdf->Ln(2);

        $money = fn ($v) => number_format((float) $v, 2, '.', ',');

        // Columnas visibles con su ancho (%) repartido entre ellas; el width va en cada celda.
        $anchos = \App\Helpers\ColumnasReporte::anchosPdf(array_map(static fn (array $c): float => (float) $c['ancho'], $columnas));
        $alinear = static fn (array $c): string => match ($c['alinear']) {
            'der' => ' align="right"', 'centro' => ' align="center"', default => '',
        };

        $html = '<table border="1" cellpadding="3">
            <thead><tr style="background-color:#f8f9fa; font-weight:bold; font-size:8px;">';
        foreach ($columnas as $clave => $c) {
            $html .= '<th width="' . $anchos[$clave] . '%"' . $alinear($c) . '>' . htmlspecialchars($c['corto']) . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($rows as $r) {
            $html .= '<tr style="font-size:8px;">';
            foreach ($columnas as $clave => $c) {
                $v = $this->valorColumna($r, $clave);
                $html .= '<td width="' . $anchos[$clave] . '%"' . $alinear($c) . '>'
                    . (is_float($v) ? $money($v) : htmlspecialchars($v)) . '</td>';
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table>';

        $pdf->writeHTML($html, true, false, true, false, '');

        $filename = 'ConciliacionBancaria_' . date('YmdHis') . '.pdf';
        if (ob_get_length()) {
            ob_end_clean();
        }
        $pdf->Output($filename, 'D');
        exit;
    }
}
