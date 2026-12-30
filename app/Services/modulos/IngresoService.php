<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\IngresoRepository;
use App\repositories\modulos\AsientoProgramadoRepository;
use App\Rules\modulos\IngresoRules;
use App\Rules\modulos\ProyectoDocumentoRules;
use App\Rules\modulos\ControlBancarioRules;
use App\repositories\modulos\FormaPagoRepository;
use App\Services\LogSistemaService;
use App\core\Database;
use App\Services\modulos\PeriodosContablesService;
use App\repositories\modulos\PeriodosContablesRepository;
use App\Rules\modulos\PeriodosContablesRules;
use App\repositories\modulos\AsientoContableRepository;
use App\Rules\modulos\AsientoContableRules;

class IngresoService
{
    private IngresoRepository $repository;
    private IngresoRules $rules;
    private LogSistemaService $logService;
    private PeriodosContablesService $periodosService;

    public function __construct(IngresoRepository $repository, IngresoRules $rules, LogSistemaService $logService)
    {
        $this->repository = $repository;
        $this->rules      = $rules;
        $this->logService = $logService;

        // Inicialización manual de dependencias del servicio de periodos
        $periodosRepo = new PeriodosContablesRepository();
        $periodosRules = new PeriodosContablesRules();
        $this->periodosService = new PeriodosContablesService($periodosRepo, $periodosRules, $this->logService);
    }

    /**
     * @param array $ordenMulti Criterios de orden múltiple (ver App\Helpers\OrdenListado).
     *        Vacío = se ordena por $ordenCol/$ordenDir, como siempre.
     */
    public function getListado(int $idEmpresa, string $buscar = '', int $page = 1, int $perPage = 20, string $ordenCol = 'fecha_emision', string $ordenDir = 'DESC', ?int $idUsuario = null, array $ordenMulti = []): array
    {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuario, $ordenMulti);
    }

    /** Fila del listado del ingreso recién guardado (null si no se vería en el listado). */
    public function getFilaListado(int $id, int $idEmpresa, ?int $idUsuario = null): ?array
    {
        return $this->repository->getFilaListado($id, $idEmpresa, $idUsuario);
    }

    /** Búsqueda libre dentro de los ingresos (líneas cobradas y formas de cobro). */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        return $this->repository->buscarEnDetalles($idEmpresa, $q, $idUsuario, $limit);
    }

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        $ingreso = $this->repository->getPorId($id, $idEmpresa);
        if (!$ingreso) {
            return null;
        }

        $ingreso['detalles'] = $this->repository->getDetalles($id);
        $ingreso['pagos']    = $this->repository->getPagos($id);
        // Enriquecer las líneas manuales con la cuenta contable usada en el asiento (si existe),
        // para que la grilla del modal muestre la cuenta elegida al reabrir.
        $this->enriquecerCuentasDetalle($ingreso, $id, $idEmpresa);
        // Concepto del documento aunque esté INACTIVO (no viene en el combo del modal, que solo
        // lista los activos): el modal lo agrega para mostrarlo y prestar su cuenta a las líneas.
        $idConcepto = (int) ($ingreso['id_ingreso_concepto'] ?? 0);
        $ingreso['concepto_documento'] = $idConcepto > 0 ? ($this->getConceptosIngreso($idEmpresa, $idConcepto)[0] ?? null) : null;

        return $ingreso;
    }

    private function validarSecuencial(array $data, ?int $excluirId = null): void
    {
        if ($this->repository->existeSecuencial(
            (int) $data['id_empresa'],
            (int) ($data['id_establecimiento'] ?? 0),
            (int) ($data['id_punto_emision'] ?? 0),
            (string) $data['secuencial'],
            $excluirId
        )) {
            throw new \Exception(\App\Services\SecuencialService::mensajeRepetido((int) ($data['id_punto_emision'] ?? 0), (int) $data['id_empresa'], 'Ingresos', (string) $data['secuencial'], $data['fecha_emision'] ?? null, $excluirId !== null));
        }
    }

    /**
     * Deja todos los importes del ingreso en 2 decimales ANTES de validar y guardar, de modo
     * que el total de cabecera, la suma de las líneas y la suma de las formas de cobro sean
     * exactamente el mismo valor en BD.
     *
     * Las columnas son NUMERIC(14,2): PostgreSQL redondea cada línea por separado al
     * insertarla. Si llegaban líneas con más de 2 decimales (cobro por ítems, repartos
     * proporcionales de otros flujos), las Rules solo comparaban la SUMA redondeada contra el
     * total, así que pasaba un ingreso de 74,27 cuyas líneas guardadas sumaban 74,28
     * (37,135 + 37,135 → 37,14 + 37,14) y Cuentas por Cobrar —que suma las líneas—
     * mostraba un abono distinto del valor del ingreso.
     *
     * La diferencia de redondeo (centavos) la absorbe la línea de mayor valor; si los
     * importes no cuadraban ya antes de redondear, no se toca nada y las Rules lo rechazan.
     */
    private function normalizarMontos(array $data): array
    {
        if (empty($data['detalles']) || !is_array($data['detalles'])) {
            return $data;
        }
        $total = round((float) ($data['monto_total'] ?? 0), 2);
        $data['monto_total'] = $total;

        // ── Líneas ──
        $sumaCruda = 0.0;
        $suma      = 0.0;
        foreach ($data['detalles'] as $i => $d) {
            if (!is_array($d)) {
                return $data; // payload inesperado: que lo rechacen las Rules
            }
            $sumaCruda += (float) ($d['monto_cobrado'] ?? 0);
            foreach (['monto_documento', 'saldo_anterior', 'monto_cobrado', 'saldo_actual'] as $campo) {
                if (isset($d[$campo]) && is_numeric($d[$campo])) {
                    $data['detalles'][$i][$campo] = round((float) $d[$campo], 2);
                }
            }
            $suma += (float) ($data['detalles'][$i]['monto_cobrado'] ?? 0);
        }
        $dif = round($total - $suma, 2);
        if ($dif != 0.0 && abs($dif) <= 0.05 && abs(round($sumaCruda, 2) - $total) < 0.005) {
            $elegida = null;
            $mayor   = null;
            foreach ($data['detalles'] as $i => $d) {
                $cob = (float) ($d['monto_cobrado'] ?? 0);
                if ($cob + $dif <= 0) {
                    continue;
                }
                if ($mayor === null || $cob > (float) $data['detalles'][$mayor]['monto_cobrado']) {
                    $mayor = $i;
                }
                // Preferir una línea que no quede por encima de su saldo pendiente.
                $saldoAnt = (float) ($d['saldo_anterior'] ?? 0);
                $cabe     = ($d['tipo_documento'] ?? '') === 'OTRO' || $saldoAnt <= 0 || $cob + $dif <= $saldoAnt + 0.001;
                if ($cabe && ($elegida === null || $cob > (float) $data['detalles'][$elegida]['monto_cobrado'])) {
                    $elegida = $i;
                }
            }
            $elegida ??= $mayor;
            if ($elegida !== null) {
                $linea = &$data['detalles'][$elegida];
                $linea['monto_cobrado'] = round((float) $linea['monto_cobrado'] + $dif, 2);
                if (isset($linea['saldo_actual']) && is_numeric($linea['saldo_actual'])) {
                    $linea['saldo_actual'] = max(0.0, round((float) $linea['saldo_actual'] - $dif, 2));
                }
                unset($linea);
            }
        }

        // ── Formas de cobro ──
        if (!empty($data['pagos']) && is_array($data['pagos'])) {
            $sumaCruda = 0.0;
            $suma      = 0.0;
            $mayor     = null;
            foreach ($data['pagos'] as $i => $p) {
                if (!is_array($p)) {
                    return $data;
                }
                $sumaCruda += (float) ($p['monto'] ?? 0);
                $data['pagos'][$i]['monto'] = round((float) ($p['monto'] ?? 0), 2);
                $suma += $data['pagos'][$i]['monto'];
                if ($mayor === null || $data['pagos'][$i]['monto'] > $data['pagos'][$mayor]['monto']) {
                    $mayor = $i;
                }
            }
            $dif = round($total - $suma, 2);
            if ($dif != 0.0 && abs($dif) <= 0.05 && abs(round($sumaCruda, 2) - $total) < 0.005
                && $mayor !== null && $data['pagos'][$mayor]['monto'] + $dif > 0) {
                $data['pagos'][$mayor]['monto'] = round($data['pagos'][$mayor]['monto'] + $dif, 2);
            }
        }

        return $data;
    }

    /**
     * Revalida, contra el saldo REAL del documento (no el "saldo_anterior" que mandó
     * el navegador), que cada documento referenciado en el payload todavía alcanza
     * para el monto cobrado. Se agrupa por documento porque el cobro "por ítems"
     * manda varias líneas para un mismo id_referencia_documento (una por ítem): hay
     * que sumarlas antes de comparar, no validar cada línea por separado.
     * Llamar dentro de la transacción, antes de escribir; $excluirIngresoId excluye
     * el propio ingreso (al editar) para no descontar su cobro anterior del saldo.
     */
    private function validarSaldoDocumentos(array $data, int $idEmpresa, ?int $excluirIngresoId = null): void
    {
        $montoPorDoc  = [];
        $numeroPorDoc = [];
        foreach ($data['detalles'] ?? [] as $det) {
            $tipoDoc = $det['tipo_documento'] ?? '';
            if ($tipoDoc === 'OTRO' || empty($det['id_referencia_documento'])) {
                continue;
            }
            $clave = $tipoDoc . ':' . (int) $det['id_referencia_documento'];
            $montoPorDoc[$clave] = ($montoPorDoc[$clave] ?? 0) + (float) ($det['monto_cobrado'] ?? 0);
            $numeroPorDoc[$clave] ??= $det['numero_documento'] ?? $det['id_referencia_documento'];
        }
        foreach ($montoPorDoc as $clave => $montoTotalDoc) {
            [$tipoDoc, $idRef] = explode(':', $clave, 2);
            $idRef = (int) $idRef;
            $this->repository->lockDocumentoPago($tipoDoc, $idRef, $idEmpresa);
            $saldoReal = $this->repository->getSaldoPendienteDocumento($tipoDoc, $idRef, $idEmpresa, $excluirIngresoId);
            if ($montoTotalDoc > $saldoReal + 0.01) {
                throw new \Exception(
                    "El documento " . $numeroPorDoc[$clave] .
                    " ya no tiene saldo suficiente (disponible: $" . number_format($saldoReal, 2) .
                    "). Es posible que otro ingreso lo haya cobrado mientras tanto; cierre y vuelva a abrir la búsqueda de documentos pendientes."
                );
            }
        }
    }

    /**
     * @param bool $documentoRecienEmitido Cobro automático de un documento que se
     *   acaba de emitir en esta misma operación (POS mostrador y comandas). En ese
     *   caso NO se valida el saldo pendiente: el documento nace en 'borrador' —se
     *   autoriza recién cuando responde el SRI— y la búsqueda de documentos
     *   pendientes solo mira los 'autorizado', así que devolvería saldo 0 y
     *   rechazaría el cobro de una venta que sí se cobró. Tampoco hace falta
     *   validarlo: el documento se acaba de crear, su saldo es su importe total y
     *   nadie más pudo haberlo cobrado en el intervalo.
     *   Es un parámetro y no una clave del payload a propósito: los controladores
     *   pasan $_POST tal cual a este método, y una bandera dentro de $data se
     *   podría inyectar desde el navegador para saltarse la validación.
     */
    public function crear(array $data, bool $documentoRecienEmitido = false): int
    {
        // 1. Validar Secuencial
        $this->validarSecuencial($data);

        // 2. Aplicar Reglas de Validación (con los importes ya en 2 decimales)
        $data = $this->normalizarMontos($data);
        $this->rules->validar($data);
        $idProyecto =$this->repository->usaProyecto()
            ? (new ProyectoDocumentoRules())->resolver($data['id_proyecto'] ?? null, (int) $data['id_empresa'])
            : null;

        // 3. Validar Periodo Contable
        $this->validarPeriodo($data, 'No se puede registrar el ingreso porque el periodo contable está cerrado.');

        // 4. Validar fecha de emisión vs fechas de documentos
        $this->validarFechaVsDocumentos($data);

        // Estado: lo decide el servidor. En modo tarea de la Red Contable nace «en revisión»
        // (reserva el saldo; sin asiento hasta que se apruebe). Ver RedRevisionService.
        $data['estado'] = \App\Services\modulos\RedRevisionService::estadoAlCrear(isset($data['estado']) ? (string) $data['estado'] : null);
        $enRevision = $data['estado'] === \App\Services\modulos\RedRevisionService::ESTADO;

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        try {
            $idEmpresa = (int) $data['id_empresa'];
            $idUsuario = (int) $data['id_usuario'];

            // Revalidar, DENTRO de la transacción y con el documento bloqueado, que cada
            // documento (Factura/Recibo/Factura reembolso/Saldo inicial) todavía tiene
            // saldo suficiente: el "saldo_anterior" que mandó el navegador puede estar
            // desactualizado si, mientras el modal seguía abierto, otro ingreso ya cobró
            // parte (o todo) el mismo documento (CLAUDE.md §8).
            // No aplica al cobro automático del POS: ver $documentoRecienEmitido.
            if (!$documentoRecienEmitido) {
                $this->validarSaldoDocumentos($data, $idEmpresa);
            }

            // Insert Cabecera
            $idIngreso = $this->repository->insertCabecera($data);
            if ($idProyecto !== null) {
                $this->repository->updateProyecto($idIngreso, $idEmpresa, $idProyecto);
            }

            // Insert Detalles
            if (!empty($data['detalles']) && is_array($data['detalles'])) {
                foreach ($data['detalles'] as $d) {
                    $d['id_ingreso'] = $idIngreso;
                    $this->repository->insertDetalle($d);
                }
            }

            // Recibos que este cobro dejó pagados por completo: pasan a 'emitido'. En revisión
            // todavía no: se emiten al aprobarlo.
            if (!$enRevision) {
                $this->emitirRecibosPagados($data, $idEmpresa, $idUsuario);
            }

            // Insert Pagos (Formas de Cobro)
            if (!empty($data['pagos']) && is_array($data['pagos'])) {
                $data['pagos'] = $this->fijarFechaCobroBancaria($data['pagos'], (int) $data['id_empresa'], $data['fecha_emision'] ?? null);
                foreach ($data['pagos'] as $p) {
                    $p['id_ingreso'] = $idIngreso;
                    $this->repository->insertPago($p);
                }
            }

            // Auditoría
            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'CREAR',
                'ingresos_cabecera',
                $idIngreso,
                null,
                ['id_ingreso' => $idIngreso, 'monto_total' => $data['monto_total'], 'id_proyecto' => $idProyecto]
            );

            if ($managedTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Asiento y recálculos van FUERA de la transacción: un fallo aquí no debe revertir el
        // ingreso — y, si la transacción la abrió el llamador, un error SQL en estas tareas
        // dejaría su transacción abortada y su COMMIT fallaría (Postgres, 25P02). Cuando el
        // llamador gestiona la transacción, las ejecuta él con tareasPostCommit().
        if ($managedTransaction) {
            $this->tareasPostCommit($idIngreso, $data);
        }

        return $idIngreso;
    }

    /** IDs de saldos iniciales CXC presentes en los detalles de un payload de ingreso. */
    private function saldoIdsDesdeDetalles(array $data): array
    {
        $ids = [];
        foreach (($data['detalles'] ?? []) as $d) {
            if (($d['tipo_documento'] ?? '') === 'SALDO_INICIAL' && !empty($d['id_referencia_documento'])) {
                $ids[] = (int) $d['id_referencia_documento'];
            }
        }
        return $ids;
    }

    /** Recalcula (cobrado/retenido/saldo/estado) cada saldo inicial CXC afectado. No propaga errores. */
    private function recalcularSaldosInicialesCxc(array $idsSaldo, int $idEmpresa): void
    {
        $idsSaldo = array_unique(array_filter($idsSaldo));
        if (empty($idsSaldo)) {
            return;
        }
        try {
            $repo = new \App\repositories\modulos\SaldosInicialesRepository();
            foreach ($idsSaldo as $idSaldo) {
                $repo->actualizarMontoCobradoCxc((int) $idSaldo, $idEmpresa);
            }
        } catch (\Throwable $e) {
            error_log('[Ingreso] No se pudo recalcular saldos iniciales CXC: ' . $e->getMessage());
        }
    }

    public function actualizar(int $id, array $data): void
    {
        // 0. La identidad del documento (serie y secuencial) NO se edita: se conserva la que ya
        // tiene en BD, venga lo que venga del navegador. El combo de serie del modal solo lista
        // las series con las que se puede emitir hoy; un ingreso guardado con otra (migrados con
        // 001-001, punto desactivado, otro establecimiento) llegaba aquí con id_punto_emision
        // vacío y establecimiento/punto_emision de la primera serie del combo, y updateCabecera()
        // se los reescribía en silencio.
        $original = $this->getPorId($id, (int) $data['id_empresa']);
        if (!$original) {
            throw new \Exception('No se encontró el registro a actualizar.');
        }
        foreach (['id_establecimiento', 'id_punto_emision', 'establecimiento', 'punto_emision', 'secuencial', 'numero_ingreso'] as $campo) {
            $data[$campo] = $original[$campo] ?? null;
        }
        // Red Contable: en modo tarea solo lo propio de la tarea; fuera, nada en revisión.
        (new \App\Services\modulos\RedRevisionService())->validarEdicion($original, 'ingresos_cabecera', $id, (int) $data['id_empresa'], (int) ($data['id_usuario'] ?? 0));
        $enRevision = \App\Services\modulos\RedRevisionService::esEnRevision($original);
        $data['estado'] = $original['estado'];

        // Traslado de saldo a favor de una factura al anticipo del cliente: su monto lo fija el
        // sistema (el saldo a favor, validado bajo candado). Editarlo a mano lo desligaría de
        // la factura; para corregirlo se anula y se vuelve a generar desde la factura.
        foreach ($original['detalles'] ?? [] as $det) {
            if (($det['tipo_documento'] ?? '') === \App\Helpers\AbonosVentaSql::TIPO_TRASLADO_SALDO_FAVOR) {
                throw new \Exception('Este ingreso es el traslado del saldo a favor de una factura al anticipo del cliente y no se puede modificar. Si hay que corregirlo, anúlelo y vuelva a generarlo desde la pestaña Pagos de la factura.');
            }
        }

        // 1. Validar Secuencial (excluyendo el ID actual)
        $this->validarSecuencial($data, $id);

        // 2. Aplicar Reglas de Validación (con los importes ya en 2 decimales)
        $data = $this->normalizarMontos($data);
        $this->rules->validar($data);
        // Proyecto del ingreso: solo cambia si el modal lo mandó; al regenerar el asiento se
        // copia a todas sus líneas.
        $proyectoAnterior = !empty($original['id_proyecto']) ? (int) $original['id_proyecto'] : null;
        $cambiaProyecto   = false;
        if ($this->repository->usaProyecto() && array_key_exists('id_proyecto', $data)) {
            $data['id_proyecto'] = (new ProyectoDocumentoRules())->resolver($data['id_proyecto'], (int) $data['id_empresa'], $proyectoAnterior);
            $cambiaProyecto      = $data['id_proyecto'] !== $proyectoAnterior;
        }

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        try {
            $idEmpresa = (int) $data['id_empresa'];
            $idUsuario = (int) $data['id_usuario'];

            if ($original['estado'] === 'anulado') {
                throw new \Exception('No se puede editar un ingreso anulado.');
            }

            // Validar Periodo Contable Original
            $this->periodosService->validarFechaPermitida(
                $original['fecha_emision'], 
                $idEmpresa, 
                'No se puede modificar el ingreso porque el periodo contable original está cerrado.'
            );
            
            // Validar Periodo Contable Nuevo
            $this->validarPeriodo($data, 'No se puede cambiar la fecha a este periodo porque está cerrado.');

            // Validar fecha de emisión vs fechas de documentos
            $this->validarFechaVsDocumentos($data);

            // Misma revalidación de saldo real que en crear(): al editar, detalles/pagos
            // se borran y se reescriben por completo, así que también puede colarse un
            // documento con saldo desactualizado. Se excluye este mismo ingreso (id) del
            // cálculo del saldo, para no descontar su propio cobro anterior.
            $this->validarSaldoDocumentos($data, $idEmpresa, $id);

            // Update Cabecera
            $this->repository->updateCabecera($id, $data);
            if ($cambiaProyecto) {
                $this->repository->updateProyecto($id, $idEmpresa, $data['id_proyecto']);
            }

            // Un cheque posfechado ya cobrado tiene su asiento de cobro ligado a esta línea de pago,
            // que se borra y se vuelve a crear aquí abajo: se exige quitar antes su Fecha Banco.
            (new ChequePosfechadoService(null, $this->logService))->validarSinCobrosContabilizados($idEmpresa, 'ingreso', $id);

            // Wipe and rewrite Details and Payments to simplify rebalancing
            $this->repository->deleteDetalles($id);
            $this->repository->deletePagos($id);

            // Insert Details
            if (!empty($data['detalles']) && is_array($data['detalles'])) {
                foreach ($data['detalles'] as $d) {
                    $d['id_ingreso'] = $id;
                    $this->repository->insertDetalle($d);
                }
            }

            // Recibos que el cobro modificado dejó pagados por completo: pasan a 'emitido'.
            // Si la edición baja lo cobrado, el recibo ya emitido se queda emitido.
            if (!$enRevision) {
                $this->emitirRecibosPagados($data, $idEmpresa, (int) ($data['id_usuario'] ?? $_SESSION['id_usuario'] ?? 0));
            }

            // Insert Payments
            if (!empty($data['pagos']) && is_array($data['pagos'])) {
                $data['pagos'] = $this->fijarFechaCobroBancaria($data['pagos'], $idEmpresa, $data['fecha_emision'] ?? $original['fecha_emision']);
                foreach ($data['pagos'] as $p) {
                    $p['id_ingreso'] = $id;
                    $this->repository->insertPago($p);
                }
            }

            // Auditar Cambios
            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'ACTUALIZAR',
                'ingresos_cabecera',
                $id,
                $original,
                $data
            );

            if ($managedTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Regenerar el asiento contable fuera de la transacción (en revisión no tiene).
        if ($managedTransaction && !$enRevision) {
            $this->generarAsientoContableSeguro($id, $data);
            $this->generarAsientoRecibosEmitidos($data);
        }

        // Recalcular saldos iniciales CXC afectados, tanto los nuevos como los que se quitaron.
        $idsSaldo = array_merge(
            $this->saldoIdsDesdeDetalles($data),
            $this->saldoIdsDesdeDetalles($original ?? [])
        );
        $this->recalcularSaldosInicialesCxc($idsSaldo, (int) $data['id_empresa']);
    }


    /**
     * Red Contable (paso 7): el revisor aprueba un ingreso «en revisión» → «registrado». Va dentro
     * de la transacción del llamador (RedRevisionService); devuelve el $data para que el
     * llamador corra tareasPostCommit() (asiento) DESPUÉS del commit. Aprobado = contabilizado,
     * así que el período de la fecha del documento debe estar abierto.
     */
    public function aprobarRevision(int $id, int $idEmpresa, int $idUsuario): array
    {
        $ingreso = $this->getPorId($id, $idEmpresa);
        if (!$ingreso || !\App\Services\modulos\RedRevisionService::esEnRevision($ingreso)) {
            throw new \InvalidArgumentException('Este documento ya no está en revisión.');
        }
        try {
            $this->periodosService->validarFechaPermitida((string) $ingreso['fecha_emision'], $idEmpresa,
                'No se puede aprobar ' . $ingreso['numero_ingreso'] . ': el período contable de su fecha está cerrado.');
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
        if (!$this->repository->aprobarRevision($id, $idEmpresa, $idUsuario)) {
            throw new \InvalidArgumentException('Este documento ya no está en revisión.');
        }
        $data = [
            'id_empresa'    => $idEmpresa,
            'id_usuario' => $idUsuario,
            'estado'        => 'registrado',
            'fecha_emision' => $ingreso['fecha_emision'],
            'detalles'      => $ingreso['detalles'] ?? [],
        ];
        // Los recibos que este cobro deja pagados se emiten ahora (al crear se omitió).
        $this->emitirRecibosPagados($data, $idEmpresa, $idUsuario);
        $this->logService->registrar($idUsuario, $idEmpresa, 'APROBAR_REVISION_RED', 'ingresos_cabecera', $id,
            ['estado' => 'en_revision'], ['estado' => 'registrado']);
        return $data;
    }

    /**
     * @param bool $rechazoRed true solo desde RedRevisionService::resolver(): el revisor de la
     *                         Red rechaza un ingreso «en revisión» y se anula por este mismo
     *                         camino (libera el saldo). Sin él, un documento en revisión no se anula.
     */
    public function anular(int $id, int $idEmpresa, int $idUsuario, bool $rechazoRed = false): void
    {
        $ingreso = $this->repository->getPorId($id, $idEmpresa);
        if (!$ingreso) {
            throw new \Exception('Ingreso no encontrado.');
        }
        if ($ingreso['estado'] === 'anulado') {
            throw new \Exception('El ingreso ya se encuentra anulado.');
        }
        if ($rechazoRed) {
            if (!\App\Services\modulos\RedRevisionService::esEnRevision($ingreso)) {
                throw new \InvalidArgumentException('Este documento ya no está en revisión.');
            }
        } else {
            \App\Services\modulos\RedRevisionService::validarNoEnRevision($ingreso, 'anular');
        }

        $idsSaldo = $this->repository->getSaldosInicialesReferenciados($id);

        // Bloqueo: si el ingreso proviene de un pago con tarjeta (Payphone) que aún
        // NO ha sido reversado, no se puede anular directamente. Primero debe reversarse el pago.
        $db = Database::getConnection();
        $stPP = $db->prepare(
            "SELECT COUNT(*) FROM payphone_transacciones
             WHERE id_ingreso = ? AND estado = 'aprobado' AND eliminado = false"
        );
        $stPP->execute([$id]);
        if ((int) $stPP->fetchColumn() > 0) {
            throw new \Exception('Este ingreso corresponde a un pago con tarjeta. Debes reversar el pago con tarjeta primero (desde la factura, pestaña Pagos) y el ingreso se anulará automáticamente.');
        }

        // Mismo bloqueo para pagos con tarjeta vía Nuvei: reembolsar primero.
        $stNV = $db->prepare(
            "SELECT COUNT(*) FROM nuvei_transacciones
             WHERE id_ingreso = ? AND estado = 'aprobado' AND eliminado = false"
        );
        $stNV->execute([$id]);
        if ((int) $stNV->fetchColumn() > 0) {
            throw new \Exception('Este ingreso corresponde a un pago con tarjeta (Nuvei). Debes reembolsar el pago primero (desde la factura, pestaña Pagos) y el ingreso se anulará automáticamente.');
        }

        // Validar Periodo Contable antes de anular
        $this->periodosService->validarFechaPermitida(
            $ingreso['fecha_emision'], 
            $idEmpresa, 
            'No se puede anular el ingreso porque el periodo contable original está cerrado.'
        );

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        try {
            $res = $this->repository->anular($id, $idEmpresa, $idUsuario);
            if (!$res) {
                throw new \Exception('No se pudo anular el ingreso.');
            }

            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'ANULAR',
                'ingresos_cabecera',
                $id,
                $ingreso,
                ['id_ingreso' => $id, 'nuevo_estado' => 'anulado']
            );

            // El asiento se anula en la MISMA transacción: si no se puede, el ingreso tampoco
            // queda anulado (antes quedaba anulado con su asiento vivo y el error solo en el log).
            $this->anularAsientoContable($ingreso, $idEmpresa, $idUsuario);

            if ($managedTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Recalcular saldos iniciales CXC que cobraba este ingreso (ya excluye el anulado).
        $this->recalcularSaldosInicialesCxc($idsSaldo, $idEmpresa);
    }

    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $ingreso = $this->repository->getPorId($id, $idEmpresa);
        if (!$ingreso) {
            throw new \Exception('Ingreso no encontrado.');
        }
        \App\Services\modulos\RedRevisionService::validarNoEnRevision($ingreso, 'eliminar');

        $idsSaldo = $this->repository->getSaldosInicialesReferenciados($id);

        // Validar Periodo Contable antes de eliminar
        $this->periodosService->validarFechaPermitida(
            $ingreso['fecha_emision'], 
            $idEmpresa, 
            'No se puede eliminar el ingreso porque el periodo contable está cerrado.'
        );

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        try {
            $res = $this->repository->eliminarLogico($id, $idEmpresa, $idUsuario);
            if (!$res) {
                throw new \Exception('No se pudo eliminar el ingreso.');
            }

            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'ELIMINAR',
                'ingresos_cabecera',
                $id,
                $ingreso,
                ['id_ingreso' => $id, 'eliminado' => true]
            );

            // Misma transacción que el borrado lógico (ver anular()).
            $this->anularAsientoContable($ingreso, $idEmpresa, $idUsuario);

            if ($managedTransaction) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Recalcular saldos iniciales CXC que cobraba este ingreso (ya excluye el eliminado).
        $this->recalcularSaldosInicialesCxc($idsSaldo, $idEmpresa);
    }

    /**
     * Conceptos de ingreso para el modal. `cuenta_id`/`cuenta_codigo`/`cuenta_nombre` es la
     * cuenta que el concepto presta por defecto a las líneas de "Otros conceptos": la vigente en
     * Configuración Contable (ver IngresoRepository::getConceptosIngreso()).
     *
     * Los conceptos de cartera (Factura y Recibo de venta) no prestan ninguna: su contrapartida es
     * la Cuenta por Cobrar que Configuración Contable resuelve desde el documento, y lo que quede
     * en su columna es una cuenta legada que el asiento ya no usa para el concepto. Si esa cuenta
     * se colara en una línea manual, el asiento la tomaría tal cual, porque la cuenta de la línea
     * manda sobre la del concepto (AsientoBuilderService::contrapartidaPorCuenta()).
     */
    /** Proyectos activos para el selector del modal; vacío si la instalación aún no tiene la columna. */
    public function getProyectosActivos(int $idEmpresa): array
    {
        return $this->repository->usaProyecto() ? (new \App\models\Proyecto())->getActivosPorEmpresa($idEmpresa) : [];
    }

    /** Todos los proyectos de la empresa (activos y cerrados) para el filtro Proyecto del listado. */
    public function getProyectosFiltro(int $idEmpresa): array
    {
        return $this->repository->usaProyecto() ? (new \App\repositories\modulos\ProyectoRepository())->getParaFiltro($idEmpresa) : [];
    }

    public function getConceptosIngreso(int $idEmpresa, ?int $soloId = null): array
    {
        $programadoRepo = new AsientoProgramadoRepository();
        return array_map(static function (array $c) use ($programadoRepo): array {
            if ($programadoRepo->tieneCuentaOficialPorComportamiento((string) ($c['comportamiento'] ?? ''))) {
                $c['cuenta_id']     = null;
                $c['cuenta_codigo'] = null;
                $c['cuenta_nombre'] = null;
            }
            return $c;
        }, $this->repository->getConceptosIngreso($idEmpresa, $soloId));
    }

    public function getFacturasPendientes(int $idCliente, int $idEmpresa, ?int $excluirIngresoId = null): array
    {
        return $this->repository->getFacturasPendientes($idCliente, $idEmpresa, $excluirIngresoId);
    }

    /**
     * Expuesto para verificación rápida desde el controller (AJAX).
     */
    public function verificarPeriodo(string $fecha, int $idEmpresa): void
    {
        $this->periodosService->validarFechaPermitida(
            $fecha,
            $idEmpresa,
            "La fecha $fecha corresponde a un periodo contable cerrado. No se pueden registrar transacciones en ese periodo."
        );
    }

    /**
     * Versión booleana (sin excepción) para que el modal sepa, al ABRIR el registro, si
     * debe mostrarse en solo lectura porque su periodo contable está cerrado — en vez de
     * dejar editar y fallar recién al guardar. Misma regla que aplica actualizar()/anular().
     */
    public function esPeriodoCerrado(?string $fecha, int $idEmpresa): bool
    {
        return $this->periodosService->esFechaEnPeriodoCerrado($fecha, $idEmpresa);
    }

    /**
     * Valida que la fecha de emisión no sea anterior a la fecha de ningún documento en el detalle.
     */
    /**
     * Cobros por cuenta bancaria que no son cheque (transferencia, depósito, débito): la
     * fecha de cobro es la de emisión. Ver ControlBancarioRules::fijarFechaCobroPagos().
     */
    private function fijarFechaCobroBancaria(array $pagos, int $idEmpresa, ?string $fechaEmision): array
    {
        $bancarias = (new FormaPagoRepository())->getTiposFormasBancarias($idEmpresa, array_column($pagos, 'id_forma_cobro'));
        return ControlBancarioRules::fijarFechaCobroPagos($pagos, 'id_forma_cobro', $bancarias, $fechaEmision);
    }

    private function validarFechaVsDocumentos(array $data): void
    {
        $fechaEmision = $data['fecha_emision'] ?? null;
        if (!$fechaEmision || empty($data['detalles'])) return;

        foreach ($data['detalles'] as $detalle) {
            $fechaDoc = $detalle['fecha_documento'] ?? null;
            if ($fechaDoc && $fechaEmision < $fechaDoc) {
                throw new \Exception(
                    "La fecha de emisión ($fechaEmision) no puede ser anterior a la fecha del documento {$detalle['numero_documento']} ($fechaDoc)."
                );
            }
        }
    }

    private function validarPeriodo(array $data, ?string $mensaje = null): void
    {
        $fecha = $data['fecha_emision'] ?? null;
        $idEmpresa = (int) ($data['id_empresa'] ?? 0);

        if ($fecha && $idEmpresa) {
            $this->periodosService->validarFechaPermitida($fecha, $idEmpresa, $mensaje);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ASIENTO CONTABLE
    // ─────────────────────────────────────────────────────────────────────────

    private function asientoContableService(): AsientoContableService
    {
        return new AsientoContableService(
            new AsientoContableRepository(),
            new AsientoContableRules(),
            $this->logService
        );
    }

    /** Devuelve el asiento contable (cabecera + detalles) generado para el ingreso, o null. */
    public function getAsientoContable(int $idIngreso, int $idEmpresa): ?array
    {
        $asientoService = $this->asientoContableService();
        $previo = $asientoService->getAsientoPorOrigen('ingreso', $idIngreso, $idEmpresa);
        // Fallback (documentos migrados): el asiento histórico tiene modulo_origen='migracion', así que
        // getAsientoPorOrigen no lo halla; se resuelve por el enlace id_asiento_contable del documento.
        if (!$previo) {
            $row = $this->repository->getPorId($idIngreso, $idEmpresa);
            $idAsiento = (int) ($row['id_asiento_contable'] ?? 0);
            if ($idAsiento > 0) {
                return $asientoService->getDetalleAsiento($idAsiento, $idEmpresa) ?: null;
            }
            return null;
        }
        $detalle = $asientoService->getDetalleAsiento((int) $previo['id'], $idEmpresa);
        return $detalle ?: null;
    }

    /**
     * Fallback para detalles OTRO sin id_cuenta_contable propio (registros de antes de que
     * ingresos_detalle tuviera esa columna): infiere la cuenta con la que se contabilizó en el
     * asiento (match por descripción ↔ referencia_detalle del lado Haber). No persiste nada, y
     * nunca pisa un id_cuenta_contable ya persistido (getDetalles() lo trae directo vía JOIN).
     */
    private function enriquecerCuentasDetalle(array &$ingreso, int $idIngreso, int $idEmpresa): void
    {
        if (empty($ingreso['detalles'])) {
            return;
        }
        // El asiento del documento: el generado por el módulo o, si viene de la migración, el
        // enlazado en id_asiento_contable (modulo_origen 'migracion', que el primero no encuentra).
        $svc = $this->asientoContableService();
        $asiento = $svc->getAsientoPorOrigen('ingreso', $idIngreso, $idEmpresa)
            ?: $svc->getAsientoMigradoParaMostrar('ingreso', $idIngreso, $idEmpresa);
        if (!$asiento || empty($asiento['detalles'])) {
            return;
        }
        // Contrapartida del ingreso = lado Haber. Las líneas con cuenta guardada no se tocan.
        \App\Helpers\CuentasDetalleDesdeAsiento::aplicar($ingreso['detalles'], $asiento['detalles'], 'haber', 'OTRO', 'monto_cobrado');
    }

    /**
     * Tareas que van DESPUÉS de que el ingreso está confirmado en la base: asiento contable y
     * recálculo de saldos iniciales CXC. Ninguna debe correr dentro de la transacción que
     * insertó el ingreso.
     *
     * crear() las ejecuta solo cuando él mismo gestiona la transacción. Si la abrió el llamador
     * —los flujos que reservan el secuencial antes de insertar (CLAUDE.md §8): el alta normal y
     * el cobro rápido desde factura—, es ese llamador quien debe invocar este método justo
     * después de su COMMIT.
     */
    public function tareasPostCommit(int $idIngreso, array $data): void
    {
        // En revisión (Red Contable): sin asiento ni recibos emitidos hasta que se apruebe.
        if (($data['estado'] ?? null) !== \App\Services\modulos\RedRevisionService::ESTADO) {
            $this->generarAsientoContableSeguro($idIngreso, $data);
            $this->generarAsientoRecibosEmitidos($data);
        }
        $this->recalcularSaldosInicialesCxc($this->saldoIdsDesdeDetalles($data), (int) $data['id_empresa']);
    }

    /** IDs de los recibos de venta presentes en los detalles de un payload de ingreso. */
    private function reciboIdsDesdeDetalles(array $data): array
    {
        $ids = [];
        foreach (($data['detalles'] ?? []) as $d) {
            if (($d['tipo_documento'] ?? '') === 'RECIBO' && !empty($d['id_referencia_documento'])) {
                $ids[] = (int) $d['id_referencia_documento'];
            }
        }
        return array_values(array_unique($ids));
    }

    private function reciboVentaService(): ReciboVentaService
    {
        return new ReciboVentaService(
            new \App\repositories\modulos\ReciboVentaRepository(),
            new \App\Rules\modulos\ReciboVentaRules(),
            $this->logService
        );
    }

    /**
     * Pasa a 'emitido' los recibos que el cobro deja pagados por completo (ver
     * ReciboVentaService::emitirSiPagados). Dentro de la transacción del ingreso: si el
     * cobro se revierte, el cambio de estado también.
     */
    private function emitirRecibosPagados(array $data, int $idEmpresa, int $idUsuario): void
    {
        $ids = $this->reciboIdsDesdeDetalles($data);
        if ($ids) {
            $this->reciboVentaService()->emitirSiPagados($ids, $idEmpresa, $idUsuario);
        }
    }

    /** Asiento de los recibos recién emitidos, después del commit. No propaga errores. */
    private function generarAsientoRecibosEmitidos(array $data): void
    {
        $ids = $this->reciboIdsDesdeDetalles($data);
        if (!$ids) {
            return;
        }
        try {
            $this->reciboVentaService()->generarAsientoEmitidos($ids, (int) $data['id_empresa']);
        } catch (\Throwable $e) {
            error_log('[Ingreso] Asiento de recibos emitidos no generado: ' . $e->getMessage());
        }
    }

    /** Genera el asiento sin propagar errores (lo contable no bloquea lo operativo). */
    private function generarAsientoContableSeguro(int $idIngreso, array $data): void
    {
        try {
            $this->procesarAsientoContable($idIngreso, $data);
        } catch (\Throwable $e) {
            error_log('[Ingreso] Asiento no generado para ingreso #' . $idIngreso . ': ' . $e->getMessage());
        }
    }

    /**
     * Genera (o regenera) y enlaza el asiento contable del ingreso.
     * Contrapartida: cuenta de la opción (concepto directo) o cuenta por cobrar (cartera);
     * pata banco/caja: cuentas de las formas de cobro. No hace nada si el asiento queda vacío.
     */
    public function procesarAsientoContable(int $idIngreso, array $data): void
    {
        $idEmpresa = (int) $data['id_empresa'];
        $idUsuario = (int) ($data['id_usuario'] ?? 0);

        // Interruptor por empresa (Configuración Contable → Módulos que contabilizan): apagado,
        // no se crea asiento a un documento que aún no lo tiene; el que ya lo tiene se mantiene al día.
        if (ContabilidadInterruptorService::crear()->omitirGeneracion($idEmpresa, 'ingresos', 'ingreso', $idIngreso)) {
            return;
        }

        $ingreso = $this->repository->getPorId($idIngreso, $idEmpresa);
        // En revisión de la Red Contable no hay asiento (se genera al aprobar). Esta guardia
        // cubre también la regeneración y la sincronización masiva de asientos.
        if (!$ingreso || \App\Services\modulos\RedRevisionService::esEnRevision($ingreso)) {
            return;
        }

        // Cuentas por línea elegidas en el modal (si vinieron en el payload). En regeneración
        // masiva/sincronización no llegan y el builder las recupera del asiento existente.
        $detallesConCuenta = $data['detalles'] ?? [];
        $builder  = new AsientoBuilderService();
        $detalles = $builder->generarAsientoIngreso($idEmpresa, $idIngreso, $detallesConCuenta);

        // Mismo diagnóstico que en EgresoService::procesarAsientoContable: explicar qué cuenta
        // falta en vez de dejar salir el genérico "El asiento no está cuadrado". Va ANTES del
        // "asiento vacío → nada que hacer": vacío por cuentas faltantes también debe decirlo.
        AsientoBuilderService::verificarCuadre($detalles, $builder->getMotivosFaltantes());
        if (empty($detalles)) {
            return;
        }

        $detalles = $this->decorarLineasAsiento($ingreso, $detalles);

        $asientoService = $this->asientoContableService();
        $previo    = $asientoService->getAsientoPorOrigen('ingreso', $idIngreso, $idEmpresa);
        $idAsiento = $previo ? (int) $previo['id'] : 0;

        $cabecera = $this->cabeceraAsiento($ingreso);
        $cabecera['id'] = $idAsiento > 0 ? $idAsiento : null;

        $idGenerado = $asientoService->guardarAsiento($cabecera, $detalles, $idEmpresa, $idUsuario);
        $this->repository->updateAsientoContable($idIngreso, $idGenerado);
    }

    /** Cabecera del asiento del ingreso (sin id). */
    private function cabeceraAsiento(array $ingreso): array
    {
        $num = $ingreso['numero_ingreso'] ?? (string) $ingreso['id'];
        return [
            'id'                   => null,
            'fecha_asiento'        => $ingreso['fecha_emision'],
            'tipo_comprobante'     => 'ingresos',
            'numero_comprobante'   => '',
            'concepto'             => 'Ingreso ' . $num,
            'estado'               => 'contabilizado',
            'modulo_origen'        => 'ingreso',
            'id_referencia_origen' => (int) $ingreso['id'],
            'observaciones'        => $ingreso['observaciones'] ?? null,
        ];
    }

    /** "Ingreso 8": el ingreso con solo su secuencial (misma regla que Observaciones). */
    private function referenciaAsiento(array $ingreso): string
    {
        $num = $ingreso['numero_ingreso'] ?? (string) $ingreso['id'];
        $numCorto = AsientoBuilderService::secuencialCorto((string) $num);
        return 'Ingreso ' . ($numCorto !== '' ? $numCorto : $num);
    }

    /** Cliente de la cabecera del ingreso para las líneas del asiento (puede no haberlo). */
    private function terceroAsiento(array $ingreso): array
    {
        return !empty($ingreso['id_cliente'])
            ? ['id_entidad' => (int) $ingreso['id_cliente'], 'tipo_entidad' => 'cliente']
            : ['id_entidad' => null, 'tipo_entidad' => null];
    }

    /**
     * Referencia de cada línea = "Ingreso 8 · <detalle de la línea>": lo que esa línea representa
     * —"Cobro facturas de venta 1, 2", "Cobro: BANCO PICHINCHA (transferencia ref. 4455)", la
     * descripción de un otro concepto—. Es lo que muestra la pestaña Asiento y la columna
     * Documento Ref. de Mayores (documento_referencia manda sobre referencia_detalle).
     */
    private function decorarLineasAsiento(array $ingreso, array $detalles): array
    {
        $prefijo = $this->referenciaAsiento($ingreso);
        // El ingreso es de un solo proyecto: va en TODAS las líneas del asiento, sin tener que
        // asignarlo a mano en la pestaña Asiento contable.
        $idProyecto = (int) ($ingreso['id_proyecto'] ?? 0);
        foreach ($detalles as &$d) {
            if ($idProyecto > 0) {
                $d['id_proyecto'] = $idProyecto;
            }
            $refLinea = trim((string) ($d['referencia_detalle'] ?? ''));
            $d['documento_referencia'] = mb_substr($refLinea !== '' ? $prefijo . ' · ' . $refLinea : $prefijo, 0, 100);
            if ($refLinea !== '') {
                $d['referencia_detalle'] = mb_substr($refLinea, 0, 500);
            }
            // Las líneas de cartera ya traen el tercero del documento que cobran (un ingreso
            // puede cobrar documentos de varios clientes: cabecera sin cliente); el resto hereda
            // el cliente de la cabecera, si lo hay.
            if (!empty($ingreso['id_cliente']) && empty($d['id_entidad'])) {
                $d['id_entidad']   = (int) $ingreso['id_cliente'];
                $d['tipo_entidad'] = 'cliente';
            }
        }
        unset($d);
        return $detalles;
    }

    /**
     * Pestaña «Asiento contable» de un ingreso SIN asiento: líneas que proponen las reglas
     * contables y si se puede registrar a mano (ver AsientoManualDocumentoService).
     */
    public function getAsientoSugerido(int $idIngreso, int $idEmpresa, bool $puedeRegistrar): array
    {
        $ingreso = $this->repository->getPorId($idIngreso, $idEmpresa);
        if (!$ingreso) {
            return ['ok' => true, 'detalles' => []];
        }
        $builder = new AsientoBuilderService();
        return (new AsientoManualDocumentoService($this->logService))->vistaPrevia(
            $ingreso,
            fn (): array => $this->decorarLineasAsiento($ingreso, $builder->generarAsientoIngreso($idEmpresa, $idIngreso, [])),
            fn (array $lineas) => AsientoBuilderService::verificarCuadre($lineas, $builder->getMotivosFaltantes()),
            $puedeRegistrar
        );
    }

    /** Registra a mano el asiento de un ingreso sin asiento (pestaña «Asiento contable»). */
    public function registrarAsientoManual(int $idIngreso, int $idEmpresa, int $idUsuario, array $detalles, bool $confirmarDescuadre): array
    {
        $ingreso = $this->repository->getPorId($idIngreso, $idEmpresa);
        if (!$ingreso) {
            throw new \Exception('Ingreso no encontrado.');
        }
        \App\Services\modulos\RedRevisionService::validarNoEnRevision($ingreso, 'contabilizar');
        return (new AsientoManualDocumentoService($this->logService))->registrar(
            $ingreso,
            $this->cabeceraAsiento($ingreso),
            $detalles,
            $this->terceroAsiento($ingreso),
            $this->referenciaAsiento($ingreso),
            fn (int $idAsiento) => $this->repository->updateAsientoContable($idIngreso, $idAsiento),
            $idEmpresa,
            $idUsuario,
            $confirmarDescuadre,
            ['accion' => 'Registrar Asiento Manual de Ingreso', 'tabla' => 'ingresos_cabecera']
        );
    }

    /**
     * Genera el asiento de un ingreso por sincronización masiva (control de asientos en
     * Estados Financieros). Toma empresa/usuario de la propia cabecera y PROPAGA la excepción
     * si no se puede generar (descuadre / cuentas faltantes) para contabilizarlo como pendiente.
     */
    public function procesarAsientoContablePorSincronizacion(int $idIngreso): void
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT id_empresa, id_usuario FROM ingresos_cabecera WHERE id = ? AND eliminado = false");
        $st->execute([$idIngreso]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return;
        }
        $this->procesarAsientoContable($idIngreso, [
            'id_empresa' => (int) $row['id_empresa'],
            'id_usuario' => (int) ($row['id_usuario'] ?? 0),
        ]);
    }

    /** Anula el asiento contable asociado al ingreso, si existe y no está ya anulado. */
    /**
     * Anula el asiento del ingreso. Se llama DENTRO de la transacción de anular()/eliminar() y
     * propaga cualquier error (p. ej. período contable cerrado en la fecha del asiento), para que
     * el documento y su asiento cambien juntos o no cambie ninguno.
     *
     * $ingreso es la fila leída ANTES de anular/eliminar: getPorId() filtra eliminado = false, así
     * que releerla después de eliminarLogico() perdía el enlace de los asientos migrados.
     */
    private function anularAsientoContable(array $ingreso, int $idEmpresa, int $idUsuario): void
    {
        $idIngreso = (int) $ingreso['id'];
        // Los asientos de cobro de sus cheques posfechados (Fecha Banco) se anulan con él.
        (new ChequePosfechadoService(null, $this->logService))->anularCobrosDeDocumento($idEmpresa, 'ingreso', $idIngreso, $idUsuario);
        $asientoService = $this->asientoContableService();
        $previo = $asientoService->getAsientoPorOrigen('ingreso', $idIngreso, $idEmpresa);
        $idAsiento = $previo ? (int) $previo['id'] : 0;

        // Fallback (documentos migrados): el asiento histórico tiene modulo_origen='migracion',
        // así que getAsientoPorOrigen no lo halla; se resuelve por el enlace id_asiento_contable
        // del propio ingreso (mismo criterio que getAsientoContable()).
        if ($idAsiento <= 0) {
            $idAsiento = (int) ($ingreso['id_asiento_contable'] ?? 0);
        }
        if ($idAsiento <= 0) {
            return;
        }

        $asientoService->anularDeDocumento($idAsiento, $idEmpresa, $idUsuario, 'del ingreso');
        $this->repository->updateAsientoContable($idIngreso, null);
    }
}
