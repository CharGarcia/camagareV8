<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\EgresoRepository;
use App\repositories\modulos\AsientoProgramadoRepository;
use App\Rules\modulos\EgresoRules;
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
use App\Services\modulos\RolPagoService;
use App\repositories\modulos\RolPagoRepository;
use App\Rules\modulos\RolPagoRules;

class EgresoService
{
    private EgresoRepository $repository;
    private EgresoRules $rules;
    private LogSistemaService $logService;
    private PeriodosContablesService $periodosService;

    public function __construct(EgresoRepository $repository, EgresoRules $rules, LogSistemaService $logService)
    {
        $this->repository = $repository;
        $this->rules      = $rules;
        $this->logService = $logService;

        // Inicializar manualmente el servicio de periodos
        $periodosRepo = new PeriodosContablesRepository();
        $periodosRules = new PeriodosContablesRules();
        $this->periodosService = new PeriodosContablesService($periodosRepo, $periodosRules, $this->logService);
    }

    /**
     * @param array $ordenMulti Criterios de orden múltiple (ver App\Helpers\OrdenListado).
     *        Vacío = se ordena por $ordenCol/$ordenDir, como siempre.
     */
    /** @param ?int $idUsuario Registros propios: null = toda la empresa (acceso total). */
    public function getListado(int $idEmpresa, string $buscar = '', int $page = 1, int $perPage = 20, string $ordenCol = 'fecha_emision', string $ordenDir = 'DESC', array $ordenMulti = [], ?int $idUsuario = null): array
    {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $ordenMulti, $idUsuario);
    }

    /** Fila del listado del egreso recién guardado (null si no se vería en el listado). */
    public function getFilaListado(int $id, int $idEmpresa, ?int $idUsuario = null): ?array
    {
        return $this->repository->getFilaListado($id, $idEmpresa, $idUsuario);
    }

    /** Búsqueda libre dentro de los egresos (documentos pagados y formas de pago). */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        return $this->repository->buscarEnDetalles($idEmpresa, $q, $idUsuario, $limit);
    }

    /**
     * Pagos por cuenta bancaria que no son cheque (transferencia, depósito, débito): la
     * fecha de cobro es la de emisión. Ver ControlBancarioRules::fijarFechaCobroPagos().
     */
    private function fijarFechaCobroBancaria(array $pagos, int $idEmpresa, ?string $fechaEmision): array
    {
        $bancarias = (new FormaPagoRepository())->getTiposFormasBancarias($idEmpresa, array_column($pagos, 'id_forma_pago'));
        return ControlBancarioRules::fijarFechaCobroPagos($pagos, 'id_forma_pago', $bancarias, $fechaEmision);
    }

    /**
     * Actualiza la fecha de cobro de un cheque emitido, solo si aún NO fue
     * reportado como cobrado (conciliado en Control Bancario con fecha_banco).
     */
    public function actualizarFechaCobroCheque(int $idEmpresa, int $idPago, string $fecha, int $idUsuario): void
    {
        $pago = $this->repository->getPagoChequeParaEdicion($idEmpresa, $idPago);
        if (!$pago) {
            throw new \RuntimeException('Pago no encontrado.');
        }
        if (strtoupper((string) $pago['tipo_operacion_bancaria']) !== 'CHEQUE') {
            throw new \RuntimeException('El pago no es un cheque.');
        }
        if (strtoupper((string) $pago['egreso_estado']) === 'ANULADO') {
            throw new \RuntimeException('El egreso está anulado.');
        }
        // PDO/pgsql devuelve el boolean como 't'/'f'.
        $conciliado = in_array($pago['cheque_conciliado'], [true, 't', '1', 1], true);
        if ($conciliado) {
            throw new \RuntimeException('El cheque ya fue reportado como cobrado (con Fecha Banco en Conciliación Bancaria); no se puede modificar la fecha de cobro.');
        }

        $d = \DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha) {
            throw new \InvalidArgumentException('Fecha de cobro inválida.');
        }

        $antes = ['fecha_cobro' => $pago['fecha_cobro']];
        $this->repository->actualizarFechaCobro($idPago, $fecha);
        $this->logService->registrar(
            $idUsuario, $idEmpresa, 'ACTUALIZAR_FECHA_COBRO_CHEQUE', 'egresos_pagos', $idPago,
            $antes, ['fecha_cobro' => $fecha]
        );
        // La fecha del cheque decide si es posfechado (cuenta puente o Bancos): se rehace el asiento.
        $this->generarAsientoContableSeguro((int) $pago['id_egreso'], ['id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario]);
    }

    /**
     * Cambia el nombre a imprimir en el cheque SIN alterar el beneficiario del
     * egreso. Cadena vacía = vuelve a usar el beneficiario del egreso.
     */
    public function actualizarBeneficiarioCheque(int $idEmpresa, int $idPago, string $nombre, int $idUsuario): void
    {
        $pago = $this->repository->getPagoChequeParaEdicion($idEmpresa, $idPago);
        if (!$pago) {
            throw new \RuntimeException('Pago no encontrado.');
        }
        if (strtoupper((string) $pago['tipo_operacion_bancaria']) !== 'CHEQUE') {
            throw new \RuntimeException('El pago no es un cheque.');
        }
        if (strtoupper((string) $pago['egreso_estado']) === 'ANULADO') {
            throw new \RuntimeException('El egreso está anulado.');
        }

        $nombre = trim($nombre);
        $this->repository->actualizarBeneficiarioCheque($idPago, $nombre);
        $this->logService->registrar(
            $idUsuario, $idEmpresa, 'ACTUALIZAR_NOMBRE_CHEQUE', 'egresos_pagos', $idPago,
            null, ['beneficiario_cheque' => ($nombre !== '' ? $nombre : null)]
        );
    }

    /**
     * Anula cheques puntuales del egreso (error de impresión, cheque dañado…) DENTRO del guardado
     * de actualizarPagos(): la fila queda como historial (estado_cheque = 'anulado', no se borra
     * ni se marca `eliminado`) y deja de contarse en el asiento, Control Bancario e Impresión de
     * Cheques.
     *
     * Antes se anulaba sola, al instante, y el egreso podía quedar DESCUBIERTO (pagos vigentes
     * menores que lo pagado a cada documento): la compra seguía figurando pagada aunque el dinero
     * no salió. Ahora va en la misma transacción que las formas de pago nuevas, y actualizarPagos()
     * exige que cubran el total del egreso: o se reemplaza el cheque por otro pago, o se baja lo
     * pagado de cada documento (la compra vuelve a quedar con saldo).
     *
     * @param array<int, array{id_pago?:mixed, motivo?:mixed}> $anulaciones
     */
    private function anularChequesDelEgreso(int $idEgreso, int $idEmpresa, int $idUsuario, array $anulaciones): void
    {
        foreach ($anulaciones as $a) {
            $idPago = (int) ($a['id_pago'] ?? 0);
            $motivo = trim((string) ($a['motivo'] ?? ''));
            $pago = $idPago > 0 ? $this->repository->getPagoChequeParaEdicion($idEmpresa, $idPago) : null;
            if (!$pago || (int) $pago['id_egreso'] !== $idEgreso) {
                throw new \RuntimeException('El cheque a anular no pertenece a este egreso.');
            }
            $num = $pago['numero_cheque'] ?? '?';
            if (strtoupper((string) $pago['tipo_operacion_bancaria']) !== 'CHEQUE') {
                throw new \RuntimeException("El pago #{$idPago} no es un cheque.");
            }
            if (($pago['estado_cheque'] ?? 'vigente') === 'anulado') {
                throw new \RuntimeException("El cheque #{$num} ya está anulado.");
            }
            // PDO/pgsql devuelve el boolean como 't'/'f'.
            if (in_array($pago['cheque_conciliado'], [true, 't', '1', 1], true)) {
                throw new \RuntimeException("El cheque #{$num} ya fue reportado como cobrado (con Fecha Banco en Conciliación Bancaria); no se puede anular.");
            }
            if ($motivo === '') {
                throw new \InvalidArgumentException("Indique el motivo de anulación del cheque #{$num}.");
            }

            $this->repository->anularCheque($idPago, $motivo, $idUsuario);
            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'ANULAR_CHEQUE',
                'egresos_pagos',
                $idPago,
                ['estado_cheque' => 'vigente'],
                ['estado_cheque' => 'anulado', 'motivo' => $motivo, 'numero_cheque' => $pago['numero_cheque'] ?? null]
            );
        }
    }

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        $egreso = $this->repository->getPorId($id, $idEmpresa);
        if (!$egreso) {
            return null;
        }
        $egreso['detalles'] = $this->repository->getDetalles($id);
        $egreso['pagos']    = $this->repository->getPagos($id);
        // Enriquecer las líneas manuales con la cuenta contable usada en el asiento (si existe),
        // para que la grilla del modal muestre la cuenta elegida al reabrir.
        $this->enriquecerCuentasDetalle($egreso, $id, $idEmpresa);
        // Concepto del documento aunque esté INACTIVO (no viene en el combo del modal, que solo
        // lista los activos): el modal lo agrega para mostrarlo y prestar su cuenta a las líneas.
        $idConcepto = (int) ($egreso['id_egreso_concepto'] ?? 0);
        $egreso['concepto_documento'] = $idConcepto > 0 ? ($this->getConceptosEgreso($idEmpresa, $idConcepto)[0] ?? null) : null;
        return $egreso;
    }

    private function validarSecuencial(array $data): void
    {
        if (!empty($data['secuencial']) && !empty($data['id_establecimiento']) && !empty($data['id_punto_emision'])) {
            if ($this->repository->existeSecuencial(
                (int) $data['id_empresa'],
                (int) $data['id_establecimiento'],
                (int) $data['id_punto_emision'],
                (string) $data['secuencial']
            )) {
                throw new \Exception(\App\Services\SecuencialService::mensajeRepetido((int) $data['id_punto_emision'], (int) $data['id_empresa'], 'Egresos', (string) $data['secuencial'], $data['fecha_emision'] ?? null));
            }
        }
    }

    public function registrar(array $data): int
    {
        // 1. Validar reglas negocio
        $this->rules->validar($data);
        $idProyecto = $this->repository->usaProyecto()
            ? (new ProyectoDocumentoRules())->resolver($data['id_proyecto'] ?? null, (int) $data['id_empresa'])
            : null;

        // 2. Validar secuencial duplicado
        $this->validarSecuencial($data);

        // 3. Validar Periodo Contable
        $this->validarPeriodo($data, 'No se puede registrar el egreso porque el periodo contable está cerrado.');

        // 4. Validar fecha de emisión vs fechas de los documentos que paga
        $this->validarFechaVsDocumentos($data);

        // Estado: lo decide el servidor. En modo tarea de la Red Contable nace «en revisión»
        // (reserva el saldo; sin asiento hasta que se apruebe). Ver RedRevisionService.
        $data['estado'] = \App\Services\modulos\RedRevisionService::estadoAlCrear(isset($data['estado']) ? (string) $data['estado'] : null);

        $db = Database::getConnection();
        $inTrans = $db->inTransaction();
        if (!$inTrans) $db->beginTransaction();

        try {
            // Revalidar, DENTRO de la transacción y con el documento bloqueado, que cada
            // documento todavía tiene saldo suficiente (ver validarSaldoDocumentos).
            $this->validarSaldoDocumentos($data['detalles'] ?? [], (int) $data['id_empresa']);

            // Insertar Cabecera
            $idEgreso = $this->repository->insertCabecera($data);
            if ($idProyecto !== null) {
                $this->repository->updateProyecto($idEgreso, (int) $data['id_empresa'], $idProyecto);
            }

            // Insertar Detalles
            if (!empty($data['detalles'])) {
                foreach ($data['detalles'] as $det) {
                    $det['id_egreso'] = $idEgreso;
                    $this->repository->insertDetalle($det);
                }
            }

            // Insertar Pagos
            if (!empty($data['pagos'])) {
                $data['pagos'] = $this->fijarFechaCobroBancaria($data['pagos'], (int) $data['id_empresa'], $data['fecha_emision'] ?? null);
                foreach ($data['pagos'] as $pago) {
                    $pago['id_egreso'] = $idEgreso;
                    $this->repository->insertPago($pago);
                }
            }

            // Log de Auditoría
            $this->logService->registrar(
                (int) $data['usuario_id'],
                (int) $data['id_empresa'],
                'CREAR',
                'egresos_cabecera',
                $idEgreso,
                null,
                ['monto' => $data['monto_total'], 'tipo' => $data['tipo_egreso'], 'id_proyecto' => $idProyecto]
            );

            $this->sincronizarSaldosInicialesCxp($this->idsSaldoInicialCxp($data['detalles'] ?? []), (int) $data['id_empresa']);

            if (!$inTrans) $db->commit();

        } catch (\Throwable $e) {
            if (!$inTrans && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Asiento y sincronización de nómina van FUERA de la transacción: un fallo aquí no debe
        // revertir el egreso — y, si la transacción la abrió el llamador, un error SQL en estas
        // tareas dejaría su transacción abortada y su COMMIT fallaría (Postgres, 25P02). Cuando el
        // llamador gestiona la transacción, las ejecuta él con tareasPostCommit().
        if (!$inTrans) {
            $this->tareasPostCommit($idEgreso, $data);
        }

        return $idEgreso;
    }


    /**
     * Red Contable (paso 7): el revisor aprueba un egreso «en revisión» → «registrado». Va dentro
     * de la transacción del llamador (RedRevisionService); devuelve el $data para que el
     * llamador corra tareasPostCommit() (asiento) DESPUÉS del commit. Aprobado = contabilizado,
     * así que el período de la fecha del documento debe estar abierto.
     */
    public function aprobarRevision(int $id, int $idEmpresa, int $idUsuario): array
    {
        $egreso = $this->getPorId($id, $idEmpresa);
        if (!$egreso || !\App\Services\modulos\RedRevisionService::esEnRevision($egreso)) {
            throw new \InvalidArgumentException('Este documento ya no está en revisión.');
        }
        try {
            $this->periodosService->validarFechaPermitida((string) $egreso['fecha_emision'], $idEmpresa,
                'No se puede aprobar ' . $egreso['numero_egreso'] . ': el período contable de su fecha está cerrado.');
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
            'usuario_id' => $idUsuario,
            'estado'        => 'registrado',
            'fecha_emision' => $egreso['fecha_emision'],
            'detalles'      => $egreso['detalles'] ?? [],
        ];
        $this->logService->registrar($idUsuario, $idEmpresa, 'APROBAR_REVISION_RED', 'egresos_cabecera', $id,
            ['estado' => 'en_revision'], ['estado' => 'registrado']);
        return $data;
    }

    /**
     * @param bool $rechazoRed true solo desde RedRevisionService::resolver(): el revisor de la
     *                         Red rechaza un egreso «en revisión» y se anula por este mismo
     *                         camino (libera el saldo). Sin él, un documento en revisión no se anula.
     */
    public function anular(int $id, int $idEmpresa, int $idUsuario, bool $rechazoRed = false): bool
    {
        $egreso = $this->repository->getPorId($id, $idEmpresa);
        if (!$egreso) throw new \Exception("Documento no encontrado.");
        if ($egreso['estado'] === 'anulado') throw new \Exception("El egreso ya está anulado.");
        if ($rechazoRed) {
            if (!\App\Services\modulos\RedRevisionService::esEnRevision($egreso)) {
                throw new \InvalidArgumentException('Este documento ya no está en revisión.');
            }
        } else {
            \App\Services\modulos\RedRevisionService::validarNoEnRevision($egreso, 'anular');
        }

        // Validar Periodo Contable antes de anular
        $this->periodosService->validarFechaPermitida(
            $egreso['fecha_emision'], 
            $idEmpresa, 
            'No se puede anular el egreso porque el periodo contable original está cerrado.'
        );

        $db = Database::getConnection();
        $inTrans = $db->inTransaction();
        if (!$inTrans) $db->beginTransaction();

        try {
            $res = $this->repository->anular($id, $idEmpresa, $idUsuario);
            
            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'ANULAR',
                'egresos_cabecera',
                $id,
                ['estado' => $egreso['estado']],
                ['estado' => 'anulado']
            );

            // El asiento se anula en la MISMA transacción: si no se puede, el egreso tampoco
            // queda anulado (antes quedaba anulado con su asiento vivo y el error solo en el log).
            $this->anularAsientoContable($egreso, $idEmpresa, $idUsuario);

            // El pago anulado deja de descontar del saldo inicial CxP que pagaba.
            $this->sincronizarSaldosInicialesCxp($this->idsSaldoInicialCxp($this->repository->getDetalles($id)), $idEmpresa);

            if (!$inTrans) $db->commit();
        } catch (\Throwable $e) {
            if (!$inTrans && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Al anular un egreso que pagaba semanas/quincenas, el mensual debe des-netear:
        // se regenera con lo que queda realmente pagado.
        $this->sincronizarNominaMensual($id, $idEmpresa, $idUsuario);

        return $res;
    }

    /**
     * Re-sincroniza la nómina tras registrar/anular un egreso:
     *  (a) Pago de líneas SEMANAL/QUINCENA → regenera el MENSUAL (neteo por lo pagado).
     *  (b) Pago de anticipos/préstamos (novedades) → regenera el rol de su aplica_en+período
     *      para aplicar el descuento por lo realmente pagado.
     * Nunca debe romper el flujo del egreso: cualquier fallo se ignora.
     */
    private function sincronizarNominaMensual(int $idEgreso, int $idEmpresa, int $idUsuario): void
    {
        try {
            $db = Database::getConnection();
            $rolSvc = new RolPagoService(new RolPagoRepository(), new RolPagoRules(), $this->logService);

            // (a) SEMANAL/QUINCENA pagadas → regenerar el MENSUAL del período.
            $st = $db->prepare("SELECT DISTINCT c.periodo_anio, c.periodo_mes
                                FROM egresos_detalle ed
                                JOIN rol_detalle d ON d.id = ed.id_referencia_documento
                                JOIN rol_cabecera c ON c.id = d.id_rol
                                WHERE ed.id_egreso = :eg AND ed.tipo_documento = 'ROL'
                                  AND c.tipo_rol IN ('SEMANAL','QUINCENA')");
            $st->execute([':eg' => $idEgreso]);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $p) {
                $rolSvc->regenerarAfectados($idEmpresa, 'rol', (int) $p['periodo_anio'], (int) $p['periodo_mes'], $idUsuario);
            }

            // (b) Anticipos pagados → regenerar el rol de su aplica_en+período (descuenta lo pagado).
            $st2 = $db->prepare("SELECT DISTINCT n.aplica_en, n.periodo_anio, n.periodo_mes
                                 FROM egresos_detalle ed
                                 JOIN novedades n ON n.id = ed.id_referencia_documento
                                 WHERE ed.id_egreso = :eg AND ed.tipo_documento = 'ANTICIPO'");
            $st2->execute([':eg' => $idEgreso]);
            foreach ($st2->fetchAll(\PDO::FETCH_ASSOC) as $p) {
                $rolSvc->regenerarAfectados($idEmpresa, (string) ($p['aplica_en'] ?: 'rol'), (int) $p['periodo_anio'], (int) $p['periodo_mes'], $idUsuario);
            }

            // (c) Desembolso de préstamo pagado/anulado → regenerar los roles de TODAS las cuotas
            //     de ese empleado+tipo (el desembolso habilita el descuento de las cuotas). Solo
            //     el tipo 9 (Préstamo Empresa) pasa por desembolso de egreso (ver
            //     CatalogoNovedades::CODS_PRESTAMO); el filtro queda igual por si hay egresos
            //     históricos de 7/8 de antes de este cambio.
            $st3 = $db->prepare("SELECT DISTINCT n.aplica_en, n.periodo_anio, n.periodo_mes
                                 FROM egresos_detalle ed
                                 JOIN novedades n ON n.id_empleado = ed.id_referencia_documento
                                      AND ('PRESTAMO' || n.tipo_codigo) = ed.tipo_documento
                                 WHERE ed.id_egreso = :eg AND ed.tipo_documento LIKE 'PRESTAMO%'
                                   AND n.eliminado = false AND n.estado = 'activo'
                                   AND n.tipo_codigo IN ('7','8','9')");
            $st3->execute([':eg' => $idEgreso]);
            foreach ($st3->fetchAll(\PDO::FETCH_ASSOC) as $p) {
                $rolSvc->regenerarAfectados($idEmpresa, (string) ($p['aplica_en'] ?: 'rol'), (int) $p['periodo_anio'], (int) $p['periodo_mes'], $idUsuario);
            }
        } catch (\Throwable $e) {
            // El módulo de nómina puede no estar disponible en todas las instalaciones.
        }
    }

    /**
     * Edita un egreso ya guardado. Nació reescribiendo solo las formas de pago (de ahí el
     * nombre, que se conserva porque lo invoca EgresosController::actualizarPagosAjax); hoy,
     * cuando el navegador manda `detalles` en $extraData, reescribe también documentos /
     * otros conceptos, beneficiario, observaciones y total — para CUALQUIER tipo de egreso,
     * no solo GENERAL/ANTICIPO. Serie, secuencial y concepto de cabecera no cambian al editar.
     *
     * Única puerta: el periodo contable (el de la fecha original y, si cambia, el de destino).
     * Un egreso anulado tampoco se edita.
     */
    public function actualizarPagos(int $id, array $pagos, int $idEmpresa, int $idUsuario, ?string $fechaEmision = null, array $extraData = []): void
    {
        $egreso = $this->repository->getPorId($id, $idEmpresa);
        if (!$egreso) throw new \Exception("Egreso no encontrado.");
        if ($egreso['estado'] === 'anulado') throw new \Exception("No se puede editar un egreso anulado.");
        // Red Contable: en modo tarea solo lo propio de la tarea; fuera, nada en revisión.
        (new \App\Services\modulos\RedRevisionService())->validarEdicion($egreso, 'egresos_cabecera', $id, $idEmpresa, $idUsuario);
        // Las líneas de pago se reemplazan: un cheque posfechado ya cobrado (asiento de cobro) quedaría huérfano.
        (new ChequePosfechadoService(null, $this->logService))->validarSinCobrosContabilizados($idEmpresa, 'egreso', $id);

        if ($fechaEmision && strtotime($fechaEmision) > strtotime(date('Y-m-d'))) {
            throw new \Exception("La fecha de emisión no puede ser posterior a la fecha actual.");
        }
        $fechaFinal = $fechaEmision ?: $egreso['fecha_emision'];

        foreach ($pagos as $idx => $p) {
            if (!empty($p['fecha_cobro']) && strtotime($p['fecha_cobro']) > strtotime('+1 year')) {
                throw new \Exception("La fecha de cobro del cheque en la línea #" . ($idx + 1) . " no puede ser mayor a 1 año desde hoy.");
            }
        }

        // 1. Validar Periodo Contable de la fecha original
        $this->periodosService->validarFechaPermitida(
            $egreso['fecha_emision'],
            $idEmpresa,
            'No se puede modificar el egreso porque el periodo contable original está cerrado.'
        );

        // 2. Si la fecha cambia, validar periodo contable de destino
        if ($fechaEmision && $fechaEmision !== $egreso['fecha_emision']) {
            $this->periodosService->validarFechaPermitida(
                $fechaEmision,
                $idEmpresa,
                'No se puede cambiar a la nueva fecha porque el periodo contable de destino está cerrado.'
            );
        }

        // 3. Edición completa (detalle + beneficiario + observaciones + total). `es_general`
        //    es la bandera histórica de la UI vieja; hoy basta con que lleguen los detalles.
        $editaDetalle   = !empty($extraData['es_general']) || (isset($extraData['detalles']) && is_array($extraData['detalles']));
        $detallesNuevos = $editaDetalle ? array_values($extraData['detalles'] ?? []) : [];
        $payload        = null;

        if ($editaDetalle) {
            // Total desde el detalle (no del navegador) y mismas reglas de negocio que al
            // registrar, armadas sobre la cabecera guardada: serie, secuencial, concepto y
            // tipo no cambian al editar, así que se toman tal cual están en BD.
            $montoTotal = round(array_reduce($detallesNuevos, fn($c, $d) => $c + (float) ($d['monto_pagado'] ?? 0), 0.0), 2);
            $payload = array_merge($egreso, [
                'fecha_emision' => $fechaFinal,
                'tipo_sujeto'   => $extraData['tipo_sujeto'] ?? $egreso['tipo_sujeto'],
                'id_proveedor'  => !empty($extraData['id_proveedor']) ? (int) $extraData['id_proveedor'] : null,
                'id_empleado'   => !empty($extraData['id_empleado']) ? (int) $extraData['id_empleado'] : null,
                'observaciones' => $extraData['observaciones'] ?? null,
                'detalles'      => $detallesNuevos,
                'pagos'         => $pagos,
                'monto_total'   => $montoTotal,
            ]);
            $this->rules->validar($payload);
            $this->validarFechaVsDocumentos($payload);
        } else {
            // Solo formas de pago (y fecha): el total del egreso no cambia.
            $montoTotal      = (float) $egreso['monto_total'];
            $sumaNuevosPagos = array_reduce($pagos, fn($carry, $p) => $carry + (float) ($p['monto'] ?? 0), 0.0);
            if (abs($sumaNuevosPagos - $montoTotal) > 0.01) {
                throw new \Exception("Inconsistencia: la suma de las formas de pago ($" . number_format($sumaNuevosPagos, 2) . ") no coincide con el total del egreso ($" . number_format($montoTotal, 2) . ").");
            }
            if (empty($pagos)) {
                throw new \Exception("Debe registrar al menos una forma de pago (salida de dinero).");
            }
        }

        // Proyecto del egreso: solo cambia si el modal lo mandó. Al regenerar el asiento (abajo)
        // se copia a todas sus líneas.
        $proyectoAnterior = !empty($egreso['id_proyecto']) ? (int) $egreso['id_proyecto'] : null;
        $cambiaProyecto   = false;
        if ($this->repository->usaProyecto() && array_key_exists('id_proyecto', $extraData)) {
            $idProyecto     = (new ProyectoDocumentoRules())->resolver($extraData['id_proyecto'], $idEmpresa, $proyectoAnterior);
            $cambiaProyecto = $idProyecto !== $proyectoAnterior;
        }

        $db = Database::getConnection();
        $inTrans = $db->inTransaction();
        if (!$inTrans) $db->beginTransaction();

        try {
            // Registrar pagos viejos para la auditoría
            $pagosViejos = $this->repository->getPagos($id);

            // Cheques anulados en el modal: se anulan aquí, junto con las formas de pago que los
            // reemplazan (la suma ya se validó contra el total del egreso).
            $anulaciones = array_values(array_filter((array) ($extraData['cheques_anular'] ?? []), 'is_array'));
            if ($anulaciones) {
                $this->anularChequesDelEgreso($id, $idEmpresa, $idUsuario, $anulaciones);
            }

            // 1. Eliminar lógicamente los pagos vigentes (los cheques ya anulados se
            //    preservan tal cual: son historial, no se vuelven a tocar aquí).
            $this->repository->query(
                "UPDATE egresos_pagos SET eliminado = TRUE
                 WHERE id_egreso = ? AND eliminado = FALSE AND COALESCE(estado_cheque, 'vigente') <> 'anulado'",
                [$id]
            );

            // 2. Insertar nuevos pagos
            $pagos = $this->fijarFechaCobroBancaria($pagos, $idEmpresa, $fechaFinal);
            foreach ($pagos as $pago) {
                $pago['id_egreso'] = $id;
                $this->repository->insertPago($pago);
            }

            // Preparación datos auditoría
            $datosAnteriores = ['pagos' => $pagosViejos];
            $datosNuevos     = ['pagos' => $pagos];

            // 3. EDICIÓN COMPLETA: reescribir detalle, beneficiario, observaciones y total
            if ($editaDetalle) {
                // Saldo REAL de cada documento, con candado y excluyendo este mismo egreso
                // (su pago anterior no debe descontarse del saldo disponible: se está
                // reemplazando). Igual que al registrar, dentro de la transacción.
                $this->validarSaldoDocumentos($detallesNuevos, $idEmpresa, $id);

                $datosAnteriores['detalles']      = $this->repository->getDetalles($id);
                $datosAnteriores['tipo_sujeto']   = $egreso['tipo_sujeto'];
                $datosAnteriores['id_proveedor']  = $egreso['id_proveedor'];
                $datosAnteriores['id_empleado']   = $egreso['id_empleado'];
                $datosAnteriores['observaciones'] = $egreso['observaciones'];
                $datosAnteriores['monto_total']   = $egreso['monto_total'];

                // 3.1. Eliminar detalles viejos lógicamente
                $this->repository->query("UPDATE egresos_detalle SET eliminado = TRUE WHERE id_egreso = ? AND eliminado = FALSE", [$id]);

                // 3.2. Registrar nuevos detalles
                foreach ($detallesNuevos as $det) {
                    $det['id_egreso'] = $id;
                    $this->repository->insertDetalle($det);
                }

                // 3.3. Actualizar datos expandidos en cabecera
                $this->repository->query(
                    "UPDATE egresos_cabecera
                     SET tipo_sujeto = ?,
                         id_proveedor = ?,
                         id_empleado = ?,
                         observaciones = ?,
                         monto_total = ?,
                         updated_at = CURRENT_TIMESTAMP,
                         updated_by = ?
                     WHERE id = ? AND id_empresa = ?",
                    [
                        $payload['tipo_sujeto'],
                        $payload['id_proveedor'],
                        $payload['id_empleado'],
                        $payload['observaciones'],
                        $montoTotal,
                        $idUsuario,
                        $id,
                        $idEmpresa
                    ]
                );

                $datosNuevos['detalles']      = $detallesNuevos;
                $datosNuevos['tipo_sujeto']   = $payload['tipo_sujeto'];
                $datosNuevos['id_proveedor']  = $payload['id_proveedor'];
                $datosNuevos['id_empleado']   = $payload['id_empleado'];
                $datosNuevos['observaciones'] = $payload['observaciones'];
                $datosNuevos['monto_total']   = $montoTotal;

                // Saldos iniciales CxP que el egreso pagaba antes o paga ahora.
                $this->sincronizarSaldosInicialesCxp(array_merge(
                    $this->idsSaldoInicialCxp($datosAnteriores['detalles']),
                    $this->idsSaldoInicialCxp($detallesNuevos)
                ), $idEmpresa);
            }

            // 4. Si la fecha cambió, actualizarla en la cabecera
            if ($fechaEmision && $fechaEmision !== $egreso['fecha_emision']) {
                $this->repository->query(
                    "UPDATE egresos_cabecera SET fecha_emision = ?, updated_at = CURRENT_TIMESTAMP, updated_by = ? WHERE id = ? AND id_empresa = ?",
                    [$fechaEmision, $idUsuario, $id, $idEmpresa]
                );
                $datosAnteriores['fecha_emision'] = $egreso['fecha_emision'];
                $datosNuevos['fecha_emision']     = $fechaEmision;
            }

            if ($cambiaProyecto) {
                $this->repository->updateProyecto($id, $idEmpresa, $idProyecto);
                $datosAnteriores['id_proyecto'] = $proyectoAnterior;
                $datosNuevos['id_proyecto']     = $idProyecto;
            }

            // 5. Registrar en Auditoría
            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'ACTUALIZAR_EGRESO',
                'egresos_cabecera',
                $id,
                $datosAnteriores,
                $datosNuevos
            );

            if (!$inTrans) $db->commit();
        } catch (\Throwable $e) {
            if (!$inTrans && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        // Fuera de la transacción (igual que en registrar()/anular(): un fallo aquí no debe
        // revertir la edición ya confirmada):
        //  - regenerar el asiento contable con las cuentas por línea del detalle nuevo;
        //  - resincronizar nómina: si el egreso pagaba (o pasa a pagar) roles semanales/
        //    quincenas, anticipos o préstamos, el rol afectado se regenera con lo realmente
        //    pagado. Las consultas de sincronizarNominaMensual() no filtran `eliminado`, así
        //    que cubren tanto los documentos que se quitaron como los que se agregaron.
        // En revisión (Red Contable): sin asiento ni nómina hasta que se apruebe.
        if (!$inTrans && !\App\Services\modulos\RedRevisionService::esEnRevision($egreso)) {
            $this->generarAsientoContableSeguro($id, [
                'id_empresa' => $idEmpresa,
                'usuario_id' => $idUsuario,
                'detalles'   => $detallesNuevos,
            ]);
            if ($editaDetalle) {
                $this->sincronizarNominaMensual($id, $idEmpresa, $idUsuario);
            }
        }
    }

    /**
     * Revalida, contra el saldo REAL del documento (no el "saldo_anterior" que mandó el
     * navegador), que cada documento (Compra/Liquidación/Rol/Anticipo/Préstamo/Décimo)
     * todavía alcanza para el monto pagado: mientras el modal seguía abierto, otro egreso
     * pudo haber pagado parte (o todo) del mismo documento (CLAUDE.md §8). Se agrupa por
     * documento porque el pago "por ítems" manda varias líneas para un mismo
     * id_referencia_documento (una por ítem): hay que sumarlas antes de comparar.
     * Llamar DENTRO de la transacción, antes de escribir. $excluirEgresoId excluye el
     * propio egreso (al editar) para no descontar su pago anterior del saldo disponible.
     *
     * Antes del saldo valida que cada compra se pueda pagar (ni pendiente de aprobación,
     * ni rechazada, ni anulada): cubre todos los caminos que registran egresos (Egresos,
     * Cuentas por Pagar, modal de Compras, API, pago automático). Al editar no se revalidan
     * las compras que el egreso ya pagaba: el pago existía y editarlo no debe trabarse.
     */
    private function validarSaldoDocumentos(array $detalles, int $idEmpresa, ?int $excluirEgresoId = null): void
    {
        $comprasYaPagadas = [];
        $nominaYaPagada   = []; // 'TIPO:id' de rol/anticipo/desembolso que el egreso ya pagaba
        if ($excluirEgresoId !== null) {
            foreach ($this->repository->getDetalles($excluirEgresoId) as $previo) {
                if (($previo['tipo_documento'] ?? '') === 'COMPRA') {
                    $comprasYaPagadas[(int) $previo['id_referencia_documento']] = true;
                }
                $nominaYaPagada[($previo['tipo_documento'] ?? '') . ':' . (int) $previo['id_referencia_documento']] = true;
            }
        }

        // Nómina nueva en este egreso (lo que ya pagaba, al editarlo, no se revalida).
        $nominaNueva = [];
        foreach ($detalles as $det) {
            $tipo = (string) ($det['tipo_documento'] ?? '');
            $id   = (int) ($det['id_referencia_documento'] ?? 0);
            if (in_array($tipo, ['ROL', 'ANTICIPO', 'PRESTAMO9'], true) && $id > 0 && !isset($nominaYaPagada["$tipo:$id"])) {
                $nominaNueva["$tipo:$id"] = [$tipo, $id];
            }
        }
        if ($nominaNueva) {
            $this->validarNominaCruzada(array_values($nominaNueva), $idEmpresa, $excluirEgresoId);
        }

        $montoPorDoc  = [];
        $numeroPorDoc = [];
        foreach ($detalles as $det) {
            $tipoDoc = $det['tipo_documento'] ?? '';
            if ($tipoDoc === 'MANUAL' || empty($det['id_referencia_documento'])) {
                continue;
            }
            $clave = $tipoDoc . ':' . (int) $det['id_referencia_documento'];
            $montoPorDoc[$clave] = ($montoPorDoc[$clave] ?? 0) + (float) ($det['monto_pagado'] ?? 0);
            $numeroPorDoc[$clave] ??= $det['numero_documento'] ?? $det['id_referencia_documento'];
        }
        foreach ($montoPorDoc as $clave => $montoTotalDoc) {
            [$tipoDoc, $idRef] = explode(':', $clave, 2);
            $idRef = (int) $idRef;
            $this->repository->lockDocumentoPago($tipoDoc, $idRef, $idEmpresa);

            // Las declaraciones se pagan una sola vez y su monto lo decide el usuario (casillero
            // 902 editable): no hay "saldo" que comparar, pero sí un segundo pago que impedir.
            if ($tipoDoc === 'DECLARACION_IVA' || $tipoDoc === 'DECLARACION_RETENCIONES') {
                $numEgreso = $this->repository->getEgresoVigenteDocumento($tipoDoc, $idRef, $idEmpresa, $excluirEgresoId);
                if ($numEgreso !== null) {
                    throw new \Exception('La declaración ' . $numeroPorDoc[$clave] . ' ya tiene su pago registrado en el egreso ' . $numEgreso . '. Anúlelo primero si necesita registrarlo de nuevo.');
                }
                continue;
            }

            if ($tipoDoc === 'COMPRA' && !isset($comprasYaPagadas[$idRef])) {
                $this->rules->validarCompraPagable(
                    $this->repository->getEstadoCompra($idRef, $idEmpresa),
                    (string) $numeroPorDoc[$clave]
                );
            }
            $saldoReal = $this->repository->getSaldoPendienteDocumento($tipoDoc, $idRef, $idEmpresa, $excluirEgresoId);
            if ($montoTotalDoc > $saldoReal + 0.01) {
                throw new \Exception(
                    "El documento " . $numeroPorDoc[$clave] .
                    " ya no tiene saldo suficiente (disponible: $" . number_format($saldoReal, 2) .
                    "). Es posible que otro egreso lo haya pagado mientras tanto; cierre y vuelva a abrir la búsqueda de documentos pendientes."
                );
            }
        }
    }

    /**
     * Lo que el rol descuenta solo si ya se pagó (semanas/quincenas en el mensual, anticipos,
     * cuotas de Préstamo Empresa) contra el rol donde se descuenta (ver EgresoRepository,
     * sección "Nómina"): (A) el rol no se paga con eso pendiente; (B) eso no se paga si el rol
     * ya tiene pagos. Todo bajo el candado de la nómina de cada empleado y mes; los candados se
     * toman primero y en orden, así dos egresos con los mismos documentos no se traban.
     *
     * @param array<int,array{0:string,1:int}> $docs [tipo_documento, id_referencia] que el egreso empieza a pagar
     */
    private function validarNominaCruzada(array $docs, int $idEmpresa, ?int $excluirEgresoId): void
    {
        $lineas = []; $anticipos = []; $prestamos = []; $claves = [];
        $clave = function (int $idEmpleado, $anio, $mes) use (&$claves): void {
            $claves[sprintf('%d:%04d:%02d', $idEmpleado, $anio, $mes)] = [$idEmpleado, (int) $anio, (int) $mes];
        };
        foreach ($docs as [$tipo, $id]) {
            if ($tipo === 'ROL' && ($l = $this->repository->getLineaRolNomina($id, $idEmpresa))) {
                $lineas[] = $l;
                $clave((int) $l['id_empleado'], $l['periodo_anio'], $l['periodo_mes']);
            } elseif ($tipo === 'ANTICIPO' && ($n = $this->repository->getAnticipoNomina($id, $idEmpresa))) {
                $anticipos[] = $n;
                $clave((int) $n['id_empleado'], $n['periodo_anio'], $n['periodo_mes']);
            } elseif ($tipo === 'PRESTAMO9') { // id_referencia = id del empleado
                $prestamos[] = $id;
                foreach ($this->repository->getPeriodosCuotasPrestamo($idEmpresa, $id) as $p) {
                    $clave($id, $p['periodo_anio'], $p['periodo_mes']);
                }
            }
        }
        ksort($claves);
        foreach ($claves as [$idEmpleado, $anio, $mes]) {
            $this->repository->lockNominaEmpleadoPeriodo($idEmpresa, $idEmpleado, $anio, $mes);
        }

        foreach ($lineas as $l) {
            $args = [$idEmpresa, (int) $l['id_empleado'], (int) $l['periodo_anio'], (int) $l['periodo_mes'], (string) $l['tipo_ambiente'], $excluirEgresoId];
            // A solo mientras la línea no tenga pagos: si ya empezó a pagarse, lo pendiente queda
            // bloqueado por B y el resto del rol se debe poder terminar de pagar.
            $lineaPagada = $this->repository->lineaRolTienePago((int) $l['id'], $idEmpresa, $excluirEgresoId);
            $esMensual   = $l['tipo_rol'] === 'MENSUAL';
            $this->rules->validarNominaParcialMensual(
                $l,
                ($esMensual && !$lineaPagada) ? $this->repository->getParcialesPendientesEmpleado(...$args) : [],
                $esMensual ? $lineaPagada : $this->repository->rolTienePagoEmpleado($idEmpresa, (int) $l['id_empleado'], 'MENSUAL', (int) $l['periodo_anio'], (int) $l['periodo_mes'], (string) $l['tipo_ambiente'], $excluirEgresoId)
            );
            if (!$lineaPagada) {
                $this->rules->validarRolSinNovedadesPendientes($l, $this->repository->getNovedadesSinDesembolsoLinea((int) $l['id'], $idEmpresa, $excluirEgresoId));
            }
        }
        foreach ($anticipos as $n) {
            $this->rules->validarAnticipoSinRolPagado($n, $this->repository->rolTienePagoEmpleado(
                $idEmpresa, (int) $n['id_empleado'], (string) $n['tipo_rol'], (int) $n['periodo_anio'], (int) $n['periodo_mes'], (string) $n['tipo_ambiente'], $excluirEgresoId
            ));
        }
        foreach ($prestamos as $idEmpleado) {
            $this->rules->validarPrestamoSinCuotasPerdidas($this->repository->getCuotasPrestamoPerdidas($idEmpresa, $idEmpleado, $excluirEgresoId));
        }
    }

    /**
     * Fallback para detalles MANUAL sin id_cuenta_contable propio (registros de antes de que
     * egresos_detalle tuviera esa columna): infiere la cuenta con la que se contabilizó en el
     * asiento (match por descripción ↔ referencia_detalle del lado Debe). No persiste nada, y
     * nunca pisa un id_cuenta_contable ya persistido (getDetalles() lo trae directo vía JOIN).
     */
    private function enriquecerCuentasDetalle(array &$egreso, int $idEgreso, int $idEmpresa): void
    {
        if (empty($egreso['detalles'])) {
            return;
        }
        // El asiento del documento: el generado por el módulo o, si viene de la migración, el
        // enlazado en id_asiento_contable (modulo_origen 'migracion', que el primero no encuentra).
        $svc = $this->asientoContableService();
        $asiento = $svc->getAsientoPorOrigen('egreso', $idEgreso, $idEmpresa)
            ?: $svc->getAsientoMigradoParaMostrar('egreso', $idEgreso, $idEmpresa);
        if (!$asiento || empty($asiento['detalles'])) {
            return;
        }
        // Contrapartida del egreso = lado Debe. Las líneas con cuenta guardada no se tocan.
        \App\Helpers\CuentasDetalleDesdeAsiento::aplicar($egreso['detalles'], $asiento['detalles'], 'debe', 'MANUAL', 'monto_pagado');
    }

    /**
     * Conceptos de egreso para el modal. `cuenta_id`/`cuenta_codigo`/`cuenta_nombre` es la
     * cuenta que el concepto presta por defecto a las líneas de "Otros conceptos": la vigente en
     * Configuración Contable (ver EgresoRepository::getConceptosEgreso()).
     *
     * Los conceptos de cartera (Compra, Liquidación, Rol) no prestan ninguna: su contrapartida es
     * la Cuenta por Pagar / Sueldos por Pagar que Configuración Contable resuelve desde el
     * documento, y lo que quede en su columna es una cuenta legada que el asiento ya no usa para
     * el concepto. Si esa cuenta se colara en una línea manual, el asiento la tomaría tal cual,
     * porque la cuenta de la línea manda sobre la del concepto
     * (AsientoBuilderService::contrapartidaPorCuenta()).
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

    public function getConceptosEgreso(int $idEmpresa, ?int $soloId = null): array
    {
        $programadoRepo = new AsientoProgramadoRepository();
        return array_map(static function (array $c) use ($programadoRepo): array {
            if ($programadoRepo->tieneCuentaOficialPorComportamiento((string) ($c['comportamiento'] ?? ''))) {
                $c['cuenta_id']     = null;
                $c['cuenta_codigo'] = null;
                $c['cuenta_nombre'] = null;
            }
            return $c;
        }, $this->repository->getConceptosEgreso($idEmpresa, $soloId));
    }

    public function getDocumentosPendientesProveedor(int $idProveedor, int $idEmpresa): array
    {
        return $this->repository->getDocumentosPendientesProveedor($idProveedor, $idEmpresa);
    }
    
    public function getDocumentosPendientesEmpleado(int $idEmpleado, int $idEmpresa): array
    {
        // Líneas de rol pendientes de pago del empleado (rol_detalle con saldo).
        return $this->repository->getDocumentosPendientesEmpleado($idEmpleado, $idEmpresa);
    }

    public function getUltimoNumeroCheque(int $idFormaPago): ?string
    {
        return $this->repository->getUltimoNumeroCheque($idFormaPago);
    }

    private function validarPeriodo(array $data, ?string $mensaje = null): void
    {
        $fecha = $data['fecha_emision'] ?? null;
        $idEmpresa = (int) ($data['id_empresa'] ?? 0);

        if ($fecha && $idEmpresa) {
            $this->periodosService->validarFechaPermitida($fecha, $idEmpresa, $mensaje);
        }
    }

    /** Misma regla que IngresoService: la fecha del egreso no puede ser anterior a la del documento que paga. */
    /** IDs de saldos iniciales CxP (tipo_documento 'SALDO_INICIAL') presentes en unos detalles de egreso. */
    private function idsSaldoInicialCxp(array $detalles): array
    {
        $ids = [];
        foreach ($detalles as $d) {
            if (($d['tipo_documento'] ?? '') === 'SALDO_INICIAL' && !empty($d['id_referencia_documento'])) {
                $ids[] = (int) $d['id_referencia_documento'];
            }
        }
        return array_values(array_unique($ids));
    }

    /**
     * Recalcula monto_pagado / saldo_pendiente / estado guardados de cada saldo inicial CxP
     * afectado, desde los egresos vigentes. Cuentas por Pagar y Saldos Iniciales leen esas
     * columnas; va dentro de la transacción del egreso para que nunca queden desfasadas.
     */
    private function sincronizarSaldosInicialesCxp(array $idsSaldo, int $idEmpresa): void
    {
        if (empty($idsSaldo)) {
            return;
        }
        $repo = new \App\repositories\modulos\SaldosInicialesRepository();
        foreach (array_unique($idsSaldo) as $idSaldo) {
            $repo->actualizarMontoPagadoCxp((int) $idSaldo, $idEmpresa);
        }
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
     * dejar editar y fallar recién al guardar. Misma regla que aplica actualizarPagos()/anular().
     */
    public function esPeriodoCerrado(?string $fecha, int $idEmpresa): bool
    {
        return $this->periodosService->esFechaEnPeriodoCerrado($fecha, $idEmpresa);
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

    /** Devuelve el asiento contable (cabecera + detalles) generado para el egreso, o null. */
    public function getAsientoContable(int $idEgreso, int $idEmpresa): ?array
    {
        $asientoService = $this->asientoContableService();
        $previo = $asientoService->getAsientoPorOrigen('egreso', $idEgreso, $idEmpresa);
        // Fallback (documentos migrados): el asiento histórico tiene modulo_origen='migracion', así que
        // getAsientoPorOrigen no lo halla; se resuelve por el enlace id_asiento_contable del documento.
        if (!$previo) {
            $row = $this->repository->getPorId($idEgreso, $idEmpresa);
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
     * Tareas que van DESPUÉS de que el egreso está confirmado en la base: asiento contable y
     * sincronización del rol mensual (si el egreso paga semanas/quincenas). Ninguna debe correr
     * dentro de la transacción que insertó el egreso.
     *
     * registrar() las ejecuta solo cuando él mismo gestiona la transacción. Si la abrió el
     * llamador —el alta que reserva el secuencial antes de insertar (CLAUDE.md §8)—, es ese
     * llamador quien debe invocar este método justo después de su COMMIT.
     */
    public function tareasPostCommit(int $idEgreso, array $data): void
    {
        // En revisión (Red Contable): sin asiento ni resincronización de nómina hasta que se apruebe.
        if (($data['estado'] ?? null) === \App\Services\modulos\RedRevisionService::ESTADO) {
            return;
        }
        $this->generarAsientoContableSeguro($idEgreso, $data);
        $this->sincronizarNominaMensual($idEgreso, (int) $data['id_empresa'], (int) $data['usuario_id']);
    }

    /** Genera el asiento sin propagar errores (lo contable no bloquea lo operativo). */
    private function generarAsientoContableSeguro(int $idEgreso, array $data): void
    {
        try {
            $this->procesarAsientoContable($idEgreso, $data);
        } catch (\Throwable $e) {
            error_log('[Egreso] Asiento no generado para egreso #' . $idEgreso . ': ' . $e->getMessage());
        }
    }

    /**
     * Genera (o regenera) y enlaza el asiento contable del egreso.
     * Contrapartida: cuenta de la opción (concepto directo) o cuenta por pagar (cartera);
     * pata banco/caja: cuentas de las formas de pago. No hace nada si el asiento queda vacío.
     */
    public function procesarAsientoContable(int $idEgreso, array $data): void
    {
        $idEmpresa = (int) $data['id_empresa'];
        $idUsuario = (int) ($data['usuario_id'] ?? $data['id_usuario'] ?? 0);

        // Interruptor por empresa (Configuración Contable → Módulos que contabilizan): apagado,
        // no se crea asiento a un documento que aún no lo tiene; el que ya lo tiene se mantiene al día.
        if (ContabilidadInterruptorService::crear()->omitirGeneracion($idEmpresa, 'egresos', 'egreso', $idEgreso)) {
            return;
        }

        $egreso = $this->repository->getPorId($idEgreso, $idEmpresa);
        // En revisión de la Red Contable no hay asiento (se genera al aprobar). Esta guardia
        // cubre también la regeneración y la sincronización masiva de asientos.
        if (!$egreso || \App\Services\modulos\RedRevisionService::esEnRevision($egreso)) {
            return;
        }

        // Cuentas por línea elegidas en el modal (si vinieron en el payload). En regeneración
        // masiva/sincronización no llegan y el builder las recupera del asiento existente.
        $detallesConCuenta = $data['detalles'] ?? [];
        $builder  = new AsientoBuilderService();
        $detalles = $builder->generarAsientoEgreso($idEmpresa, $idEgreso, $detallesConCuenta);

        // Si el asiento quedó descuadrado —o directamente vacío— por cuentas sin configurar, fallar
        // aquí con el motivo concreto (qué cuenta falta y dónde se configura). Sin esto el error que
        // ve el usuario es el de AsientoContableRules —"Total Debe (0) no coincide con Total Haber
        // (…)"—, o nada en absoluto cuando faltaban las cuentas de los dos lados. Si no se pudo
        // determinar la causa no lanza nada y sigue el camino de siempre.
        AsientoBuilderService::verificarCuadre($detalles, $builder->getMotivosFaltantes());
        if (empty($detalles)) {
            return;
        }

        $detalles = $this->decorarLineasAsiento($egreso, $detalles);

        $asientoService = $this->asientoContableService();
        $previo    = $asientoService->getAsientoPorOrigen('egreso', $idEgreso, $idEmpresa);
        $idAsiento = $previo ? (int) $previo['id'] : 0;

        $cabecera = $this->cabeceraAsiento($egreso);
        $cabecera['id'] = $idAsiento > 0 ? $idAsiento : null;

        $idGenerado = $asientoService->guardarAsiento($cabecera, $detalles, $idEmpresa, $idUsuario);
        $this->repository->updateAsientoContable($idEgreso, $idGenerado);
    }

    /** Cabecera del asiento del egreso (sin id). */
    private function cabeceraAsiento(array $egreso): array
    {
        $num = $egreso['numero_egreso'] ?? (string) $egreso['id'];
        return [
            'id'                   => null,
            'fecha_asiento'        => $egreso['fecha_emision'],
            'tipo_comprobante'     => 'egresos',
            'numero_comprobante'   => '',
            'concepto'             => 'Egreso ' . $num,
            'estado'               => 'contabilizado',
            'modulo_origen'        => 'egreso',
            'id_referencia_origen' => (int) $egreso['id'],
            'observaciones'        => $egreso['observaciones'] ?? null,
        ];
    }

    /** "Egreso 18": el egreso con solo su secuencial (misma regla que Observaciones). */
    private function referenciaAsiento(array $egreso): string
    {
        $num = $egreso['numero_egreso'] ?? (string) $egreso['id'];
        $numCorto = AsientoBuilderService::secuencialCorto((string) $num);
        return 'Egreso ' . ($numCorto !== '' ? $numCorto : $num);
    }

    /** Tercero de la cabecera del egreso para las líneas del asiento. */
    private function terceroAsiento(array $egreso): array
    {
        $tipoSujeto = strtolower((string) ($egreso['tipo_sujeto'] ?? ''));
        if ($tipoSujeto === 'proveedor' && !empty($egreso['id_proveedor'])) {
            return ['id_entidad' => (int) $egreso['id_proveedor'], 'tipo_entidad' => 'proveedor'];
        }
        if ($tipoSujeto === 'empleado' && !empty($egreso['id_empleado'])) {
            return ['id_entidad' => (int) $egreso['id_empleado'], 'tipo_entidad' => 'empleado'];
        }
        return ['id_entidad' => null, 'tipo_entidad' => null];
    }

    /**
     * Referencia de cada línea = "Egreso 18 · <detalle de la línea>": lo que esa línea representa
     * —"Pago factura de compra 42869", "Pago: BANCO PICHINCHA (cheque #45)", la descripción de
     * un otro concepto—. Es lo que muestra la pestaña Asiento y la columna Documento Ref. de
     * Mayores (documento_referencia manda sobre referencia_detalle). Espejo de IngresoService.
     */
    private function decorarLineasAsiento(array $egreso, array $detalles): array
    {
        $prefijo = $this->referenciaAsiento($egreso);
        $tercero = $this->terceroAsiento($egreso);
        // El egreso es de un solo proyecto: va en TODAS las líneas del asiento, sin tener que
        // asignarlo a mano en la pestaña Asiento contable.
        $idProyecto = (int) ($egreso['id_proyecto'] ?? 0);
        foreach ($detalles as &$d) {
            if ($idProyecto > 0) {
                $d['id_proyecto'] = $idProyecto;
            }
            $refLinea = trim((string) ($d['referencia_detalle'] ?? ''));
            $d['documento_referencia'] = mb_substr($refLinea !== '' ? $prefijo . ' · ' . $refLinea : $prefijo, 0, 100);
            if ($refLinea !== '') {
                $d['referencia_detalle'] = mb_substr($refLinea, 0, 500);
            }
            if ($tercero['id_entidad'] !== null) {
                $d['id_entidad']   = $tercero['id_entidad'];
                $d['tipo_entidad'] = $tercero['tipo_entidad'];
            }
        }
        unset($d);
        return $detalles;
    }

    /**
     * Pestaña «Asiento contable» de un egreso SIN asiento: líneas que proponen las reglas
     * contables y si se puede registrar a mano (ver AsientoManualDocumentoService).
     */
    public function getAsientoSugerido(int $idEgreso, int $idEmpresa, bool $puedeRegistrar): array
    {
        $egreso = $this->repository->getPorId($idEgreso, $idEmpresa);
        if (!$egreso) {
            return ['ok' => true, 'detalles' => []];
        }
        $builder = new AsientoBuilderService();
        return (new AsientoManualDocumentoService($this->logService))->vistaPrevia(
            $egreso,
            fn (): array => $this->decorarLineasAsiento($egreso, $builder->generarAsientoEgreso($idEmpresa, $idEgreso, [])),
            fn (array $lineas) => AsientoBuilderService::verificarCuadre($lineas, $builder->getMotivosFaltantes()),
            $puedeRegistrar
        );
    }

    /** Registra a mano el asiento de un egreso sin asiento (pestaña «Asiento contable»). */
    public function registrarAsientoManual(int $idEgreso, int $idEmpresa, int $idUsuario, array $detalles, bool $confirmarDescuadre): array
    {
        $egreso = $this->repository->getPorId($idEgreso, $idEmpresa);
        if (!$egreso) {
            throw new \Exception('Egreso no encontrado.');
        }
        \App\Services\modulos\RedRevisionService::validarNoEnRevision($egreso, 'contabilizar');
        return (new AsientoManualDocumentoService($this->logService))->registrar(
            $egreso,
            $this->cabeceraAsiento($egreso),
            $detalles,
            $this->terceroAsiento($egreso),
            $this->referenciaAsiento($egreso),
            fn (int $idAsiento) => $this->repository->updateAsientoContable($idEgreso, $idAsiento),
            $idEmpresa,
            $idUsuario,
            $confirmarDescuadre,
            ['accion' => 'Registrar Asiento Manual de Egreso', 'tabla' => 'egresos_cabecera']
        );
    }

    /**
     * Genera el asiento de un egreso por sincronización masiva (control de asientos en
     * Estados Financieros). Toma empresa/usuario de la propia cabecera y PROPAGA la excepción
     * si no se puede generar (descuadre / cuentas faltantes) para contabilizarlo como pendiente.
     */
    public function procesarAsientoContablePorSincronizacion(int $idEgreso): void
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT id_empresa, COALESCE(created_by, updated_by) AS usr FROM egresos_cabecera WHERE id = ? AND eliminado = false");
        $st->execute([$idEgreso]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            return;
        }
        $this->procesarAsientoContable($idEgreso, [
            'id_empresa' => (int) $row['id_empresa'],
            'usuario_id' => (int) ($row['usr'] ?? 0),
        ]);
    }

    /**
     * Anula el asiento del egreso. Se llama DENTRO de la transacción de anular() y propaga
     * cualquier error (p. ej. período contable cerrado en la fecha del asiento), para que el
     * documento y su asiento cambien juntos o no cambie ninguno.
     *
     * $egreso es la fila leída ANTES de anular (getPorId() filtra eliminado = false).
     */
    private function anularAsientoContable(array $egreso, int $idEmpresa, int $idUsuario): void
    {
        $idEgreso = (int) $egreso['id'];
        // Los asientos de cobro de sus cheques posfechados (Fecha Banco) se anulan con él.
        (new ChequePosfechadoService(null, $this->logService))->anularCobrosDeDocumento($idEmpresa, 'egreso', $idEgreso, $idUsuario);
        $asientoService = $this->asientoContableService();
        $previo = $asientoService->getAsientoPorOrigen('egreso', $idEgreso, $idEmpresa);
        $idAsiento = $previo ? (int) $previo['id'] : 0;

        // Fallback (documentos migrados): el asiento histórico tiene modulo_origen='migracion',
        // así que getAsientoPorOrigen no lo halla; se resuelve por el enlace id_asiento_contable
        // del propio egreso (mismo criterio que getAsientoContable()).
        if ($idAsiento <= 0) {
            $idAsiento = (int) ($egreso['id_asiento_contable'] ?? 0);
        }
        if ($idAsiento <= 0) {
            return;
        }

        $asientoService->anularDeDocumento($idAsiento, $idEmpresa, $idUsuario, 'del egreso');
        $this->repository->updateAsientoContable($idEgreso, null);
    }
}
