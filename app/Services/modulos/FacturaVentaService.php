<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\FacturaVentaRepository;
use App\repositories\modulos\EmpresaRepository;
use App\models\TarifaIva;
use App\Rules\modulos\FacturaVentaRules;
use App\Services\BloqueoEdicionService;
use App\Services\LogSistemaService;
use App\core\Database;

class FacturaVentaService
{
    use \App\Traits\PeriodoContableTrait;

    /** Debe coincidir con FacturaVentaController::TABLA_BLOQUEO. */
    private const TABLA_BLOQUEO = 'ventas_cabecera';

    private FacturaVentaRepository $repository;
    private FacturaVentaRules $rules;
    private LogSistemaService $logService;
    private BloqueoEdicionService $bloqueoService;
    private ?BodegaService $bodegaService = null;
    private ?InventarioService $inventarioService = null;
    private ?EmpresaRepository $empresaRepository = null;
    private ?string $lastAsientoWarning = null;
    private bool $validarAccesoBodega = true;
    private bool $validarStock = true;

    /** true si el último crear() devolvió una factura ya creada con la misma clave de guardado (reintento, §8). */
    public bool $ultimoGuardadoPrevio = false;

    public function getLastAsientoWarning(): ?string
    {
        return $this->lastAsientoWarning;
    }

    /**
     * Desactiva la validación "el usuario tiene acceso a la bodega" en crear()/actualizar().
     *
     * Solo para facturas generadas por otro módulo cuya bodega NO la elige quien factura, sino
     * que viene heredada de un documento previo (p. ej. Facturación de consignaciones: la bodega
     * es la de la consignación de origen, y el reingreso + salida en esa bodega se compensan).
     * Es un método y no una clave de $data a propósito: guardarAjax pasa $_POST directo al
     * Service, así que una clave en $data la podría enviar cualquier cliente.
     */
    public function sinValidarAccesoBodega(): static
    {
        $this->validarAccesoBodega = false;
        return $this;
    }

    /**
     * Desactiva «solo stock positivo» en crear()/actualizar() y permite que la salida de
     * inventario deje el saldo en negativo. Solo para facturas cuyo stock ya lo resolvió otro
     * módulo (p. ej. Facturación de consignaciones, que reingresa la mercadería justo antes).
     * Antes era la clave `omitir_validacion_stock` de $data, que cualquier cliente podía
     * mandar por POST a guardarAjax (mismo motivo que sinValidarAccesoBodega()).
     */
    public function sinValidarStock(): static
    {
        $this->validarStock = false;
        return $this;
    }

    public function __construct(FacturaVentaRepository $repository, FacturaVentaRules $rules, LogSistemaService $logService)
    {
        $this->repository = $repository;
        $this->rules      = $rules;
        $this->logService = $logService;
        $this->bloqueoService = new BloqueoEdicionService();
    }

    /**
     * Defensa en profundidad (no solo UI): rechaza si otro usuario tiene esta
     * factura en uso ahora mismo. Solo se llama para facturas en borrador (única
     * situación donde guardar/eliminar reescribe o borra datos de verdad).
     */
    private function verificarFacturaLibre(int $id, int $idEmpresa, int $idUsuario): void
    {
        $enUso = $this->bloqueoService->verificarLibreOPropio(self::TABLA_BLOQUEO, $id, $idEmpresa, $idUsuario);
        if ($enUso !== null) {
            throw new \Exception("Esta factura la está usando ahora mismo {$enUso['usuario']}. Espera a que termine e intenta de nuevo.");
        }
    }

    /**
     * Genera automÃ¡ticamente un Ingreso (cobro) a partir de una transacciÃ³n
     * Payphone APROBADA para una factura de venta. Idempotente: no crea el ingreso
     * si la transacciÃ³n ya tiene uno vinculado.
     *
     * @param array $trans Fila de payphone_transacciones (debe tener id_empresa, id_referencia, monto, etc.)
     * @return int|null  ID del ingreso creado, o null si no aplica / ya existÃ­a.
     */
    public function generarIngresoDesdePayphone(array $trans): ?int
    {
        // Ya tiene ingreso vinculado â idempotente
        if (!empty($trans['id_ingreso'])) {
            return (int) $trans['id_ingreso'];
        }
        if (($trans['modulo'] ?? '') !== 'factura_venta' || empty($trans['id_referencia'])) {
            return null;
        }

        $db        = Database::getConnection();
        $idEmpresa = (int) $trans['id_empresa'];
        $idFactura = (int) $trans['id_referencia'];
        $monto     = round(((int) $trans['monto']) / 100, 2);
        $idUsuario = !empty($trans['created_by']) ? (int) $trans['created_by'] : null;

        // Forma de cobro: la guardada en la transacción, o cualquier tipo PAYPHONE
        $ppRepo = new \App\repositories\PayphoneRepository();
        $idFormaCobro = !empty($trans['id_forma_cobro']) ? (int) $trans['id_forma_cobro'] : 0;
        if ($idFormaCobro > 0) {
            $formaTarjeta = ['id' => $idFormaCobro];
        } else {
            $formaTarjeta = $ppRepo->getFormaCobroPayphone($idEmpresa);
        }
        if (!$formaTarjeta) {
            return null; // sin forma de cobro Payphone no se puede registrar
        }

        // Factura
        $factura = $this->repository->getPorId($idFactura);
        if (!$factura || (int) $factura['id_empresa'] !== $idEmpresa) {
            return null;
        }

        // Serie del punto de emisión de la factura (fuente única: SecuencialRepository).
        $punto = (new \App\repositories\SecuencialRepository())
            ->getPuntoEmisionSerie((int) $factura['id_punto_emision'], $idEmpresa);
        if (!$punto) {
            return null;
        }

        // Secuencial de ingreso. Se abre la transacción ANTES de calcularlo y se mantiene hasta
        // el INSERT final (IngresoService::crear()): el lock de obtenerSiguienteSecuencial() se
        // libera solo al COMMIT/ROLLBACK (CLAUDE.md §8).
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        try {
        $secuencialService = new \App\Services\SecuencialService();
        $secRes = $secuencialService->obtenerSiguienteSecuencial((int) $punto['id'], 'Ingresos', date('Y-m-d'));

        // Saldo anterior (cobros previos)
        $stSaldo = $db->prepare(
            "SELECT COALESCE(SUM(id2.monto_cobrado), 0)
             FROM ingresos_detalle id2
             INNER JOIN ingresos_cabecera ic2 ON id2.id_ingreso = ic2.id
             WHERE id2.tipo_documento = 'FACTURA'
               AND id2.id_referencia_documento = ?
               AND ic2.estado != 'anulado'
               AND ic2.eliminado = false"
        );
        $stSaldo->execute([$idFactura]);
        $totalCobrado  = (float) $stSaldo->fetchColumn();
        $saldoAnterior = round((float) $factura['importe_total'] - $totalCobrado, 2);

        $numDoc = $factura['establecimiento'] . '-' . $factura['punto_emision'] . '-' . $factura['secuencial'];
        $obs    = 'Cobro con tarjeta (Payphone) — autorización ' . ($trans['authorization_code'] ?? '');

        // NÃºmero de ingreso con formato 000-000-000000000
        $numeroIngreso = str_pad((string) $punto['establecimiento'], 3, '0', STR_PAD_LEFT) . '-'
                       . str_pad((string) $punto['punto'], 3, '0', STR_PAD_LEFT) . '-'
                       . str_pad((string) $secRes['secuencial'], 9, '0', STR_PAD_LEFT);

        $payload = [
            'id_empresa'          => $idEmpresa,
            'id_establecimiento'  => (int) ($punto['id_establecimiento'] ?? 0),
            'id_punto_emision'    => (int) $punto['id'],
            'id_cliente'          => (int) $factura['id_cliente'],
            'id_usuario'          => $idUsuario,
            'fecha_emision'       => date('Y-m-d'),
            'establecimiento'     => $punto['establecimiento'],
            'punto_emision'       => $punto['punto'],
            'secuencial'          => $secRes['formateado'],
            'numero_ingreso'      => $numeroIngreso,
            'tipo_ingreso'        => 'FACTURA_VENTA',
            'id_ingreso_concepto' => null,
            'monto_total'         => $monto,
            'observaciones'       => $obs,
            'recibo_de'           => $factura['cliente_nombre'] ?? '',
            'id_recibo_cliente'   => (int) $factura['id_cliente'],
            'detalles'            => [[
                'tipo_documento'          => 'FACTURA',
                'id_referencia_documento' => $idFactura,
                'numero_documento'        => $numDoc,
                'descripcion'             => 'Cobro de factura ' . $numDoc,
                'monto_documento'         => (float) $factura['importe_total'],
                'saldo_anterior'          => $saldoAnterior,
                'monto_cobrado'           => $monto,
                'saldo_actual'            => max(0.0, $saldoAnterior - $monto),
            ]],
            'pagos' => [[
                'id_forma_cobro'          => (int) $formaTarjeta['id'],
                'monto'                   => $monto,
                'referencia'              => $trans['authorization_code'] ?? null,
                'tipo_operacion_bancaria' => null,
                'numero_cheque'           => null,
            ]],
        ];

        $ingresoService = new IngresoService(
            new \App\repositories\modulos\IngresoRepository(),
            new \App\Rules\modulos\IngresoRules(),
            $this->logService
        );

        $idIngreso = $ingresoService->crear($payload);

        // Vincular para idempotencia
        $ppRepo->vincularIngreso((string) $trans['client_transaction_id'], (int) $idIngreso);

        if ($managedTransaction) {
            $db->commit();
            // La transacción es nuestra: el asiento se genera después del COMMIT (ver IngresoService::crear).
            $ingresoService->tareasPostCommit((int) $idIngreso, $payload);
        }

        return (int) $idIngreso;
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Genera automáticamente un Ingreso (cobro) a partir de una transacción
     * Nuvei APROBADA para una factura de venta. Idempotente: no crea el ingreso
     * si la transacción ya tiene uno vinculado. Clon de generarIngresoDesdePayphone()
     * adaptado a nuvei_transacciones (monto ya en dólares decimales, sin /100).
     *
     * @param array $trans Fila de nuvei_transacciones (debe tener id_empresa, id_referencia, monto, etc.)
     * @return int|null  ID del ingreso creado, o null si no aplica / ya existía.
     */
    public function generarIngresoDesdeNuvei(array $trans): ?int
    {
        // Ya tiene ingreso vinculado — idempotente
        if (!empty($trans['id_ingreso'])) {
            return (int) $trans['id_ingreso'];
        }
        if (($trans['modulo'] ?? '') !== 'factura_venta' || empty($trans['id_referencia'])) {
            return null;
        }

        $db        = Database::getConnection();
        $idEmpresa = (int) $trans['id_empresa'];
        $idFactura = (int) $trans['id_referencia'];
        $monto     = round((float) $trans['monto'], 2);
        $idUsuario = !empty($trans['created_by']) ? (int) $trans['created_by'] : null;

        // Forma de cobro: la guardada en la transacción, o cualquier tipo NUVEI
        $nvRepo = new \App\repositories\NuveiRepository();
        $idFormaCobro = !empty($trans['id_forma_cobro']) ? (int) $trans['id_forma_cobro'] : 0;
        if ($idFormaCobro > 0) {
            $formaTarjeta = ['id' => $idFormaCobro];
        } else {
            $formaTarjeta = $nvRepo->getFormaCobroNuvei($idEmpresa);
        }
        if (!$formaTarjeta) {
            return null; // sin forma de cobro Nuvei no se puede registrar
        }

        // Factura
        $factura = $this->repository->getPorId($idFactura);
        if (!$factura || (int) $factura['id_empresa'] !== $idEmpresa) {
            return null;
        }

        // Serie del punto de emisión de la factura (fuente única: SecuencialRepository).
        $punto = (new \App\repositories\SecuencialRepository())
            ->getPuntoEmisionSerie((int) $factura['id_punto_emision'], $idEmpresa);
        if (!$punto) {
            return null;
        }

        // Secuencial de ingreso. Se abre la transacción ANTES de calcularlo y se mantiene hasta
        // el INSERT final (IngresoService::crear()): el lock de obtenerSiguienteSecuencial() se
        // libera solo al COMMIT/ROLLBACK (CLAUDE.md §8).
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) {
            $db->beginTransaction();
        }

        try {
        $secuencialService = new \App\Services\SecuencialService();
        $secRes = $secuencialService->obtenerSiguienteSecuencial((int) $punto['id'], 'Ingresos', date('Y-m-d'));

        // Saldo anterior (cobros previos)
        $stSaldo = $db->prepare(
            "SELECT COALESCE(SUM(id2.monto_cobrado), 0)
             FROM ingresos_detalle id2
             INNER JOIN ingresos_cabecera ic2 ON id2.id_ingreso = ic2.id
             WHERE id2.tipo_documento = 'FACTURA'
               AND id2.id_referencia_documento = ?
               AND ic2.estado != 'anulado'
               AND ic2.eliminado = false"
        );
        $stSaldo->execute([$idFactura]);
        $totalCobrado  = (float) $stSaldo->fetchColumn();
        $saldoAnterior = round((float) $factura['importe_total'] - $totalCobrado, 2);

        $numDoc = $factura['establecimiento'] . '-' . $factura['punto_emision'] . '-' . $factura['secuencial'];
        $obs    = 'Cobro con tarjeta (Nuvei) — autorización ' . ($trans['authorization_code'] ?? '');

        // Número de ingreso con formato 000-000-000000000
        $numeroIngreso = str_pad((string) $punto['establecimiento'], 3, '0', STR_PAD_LEFT) . '-'
                       . str_pad((string) $punto['punto'], 3, '0', STR_PAD_LEFT) . '-'
                       . str_pad((string) $secRes['secuencial'], 9, '0', STR_PAD_LEFT);

        $payload = [
            'id_empresa'          => $idEmpresa,
            'id_establecimiento'  => (int) ($punto['id_establecimiento'] ?? 0),
            'id_punto_emision'    => (int) $punto['id'],
            'id_cliente'          => (int) $factura['id_cliente'],
            'id_usuario'          => $idUsuario,
            'fecha_emision'       => date('Y-m-d'),
            'establecimiento'     => $punto['establecimiento'],
            'punto_emision'       => $punto['punto'],
            'secuencial'          => $secRes['formateado'],
            'numero_ingreso'      => $numeroIngreso,
            'tipo_ingreso'        => 'FACTURA_VENTA',
            'id_ingreso_concepto' => null,
            'monto_total'         => $monto,
            'observaciones'       => $obs,
            'recibo_de'           => $factura['cliente_nombre'] ?? '',
            'id_recibo_cliente'   => (int) $factura['id_cliente'],
            'detalles'            => [[
                'tipo_documento'          => 'FACTURA',
                'id_referencia_documento' => $idFactura,
                'numero_documento'        => $numDoc,
                'descripcion'             => 'Cobro de factura ' . $numDoc,
                'monto_documento'         => (float) $factura['importe_total'],
                'saldo_anterior'          => $saldoAnterior,
                'monto_cobrado'           => $monto,
                'saldo_actual'            => max(0.0, $saldoAnterior - $monto),
            ]],
            'pagos' => [[
                'id_forma_cobro'          => (int) $formaTarjeta['id'],
                'monto'                   => $monto,
                'referencia'              => $trans['authorization_code'] ?? null,
                'tipo_operacion_bancaria' => null,
                'numero_cheque'           => null,
            ]],
        ];

        $ingresoService = new IngresoService(
            new \App\repositories\modulos\IngresoRepository(),
            new \App\Rules\modulos\IngresoRules(),
            $this->logService
        );

        $idIngreso = $ingresoService->crear($payload);

        // Vincular para idempotencia
        $nvRepo->vincularIngreso((string) $trans['dev_reference'], (int) $idIngreso);

        if ($managedTransaction) {
            $db->commit();
            // La transacción es nuestra: el asiento se genera después del COMMIT (ver IngresoService::crear).
            $ingresoService->tareasPostCommit((int) $idIngreso, $payload);
        }

        return (int) $idIngreso;
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    private function getInventarioService(): InventarioService
    {
        if ($this->inventarioService === null) {
            $this->inventarioService = new InventarioService(
                new \App\repositories\modulos\InventarioRepository(),
                $this->logService
            );
        }
        return $this->inventarioService;
    }

    private function getBodegaService(): BodegaService
    {
        if ($this->bodegaService === null) {
            $this->bodegaService = new BodegaService(
                new \App\repositories\modulos\BodegaRepository(),
                new \App\Rules\modulos\BodegaRules(),
                $this->logService
            );
        }
        return $this->bodegaService;
    }

    private function getEmpresaRepository(): EmpresaRepository
    {
        if ($this->empresaRepository === null) {
            $this->empresaRepository = new EmpresaRepository();
        }
        return $this->empresaRepository;
    }

    /**
     * Genera el XML de la factura a partir de los datos persistidos en BD
     * y lo guarda en ventas_cabecera.detalle_xml.
     * Los errores se silencian para no revertir la factura ya guardada.
     *
     * @param int   $idVenta      ID de la factura reciÃ©n guardada
     * @param array $empresaConfig Fila de la tabla empresas (ya cargada en el servicio)
     */
    /**
     * Genera el XML y lo persiste en detalle_xml. Pública porque un llamador que
     * anida crear()/actualizar() dentro de su PROPIA transacción (p. ej.
     * SuscripcionFacturacionService) debe invocarla él mismo DESPUÉS de su propio
     * commit — ver el guard `$managedTransaction` en crear()/actualizar() más abajo:
     * si esta instancia no fue quien controló la transacción, no la llama por su cuenta
     * (la llamaría todavía dentro de la transacción abierta del llamador, y cualquier
     * fallo aquí dejaría la transacción abortada, haciendo que el COMMIT posterior del
     * llamador no persista nada sin lanzar error).
     */
    public function generarYGuardarXml(int $idVenta, array $empresaConfig): void
    {
        try {
            // Cargar datos actualizados desde BD
            $cabecera = $this->repository->getPorId($idVenta);
            if (!$cabecera) {
                return;
            }

            $detalles = $this->repository->getDetalles($idVenta);
            foreach ($detalles as &$d) {
                $d['impuestos'] = $this->repository->getImpuestosDetalle((int)$d['id']);
            }
            unset($d);

            $pagos         = $this->repository->getPagos($idVenta);
            $infoAdicional = $this->repository->getInfoAdicional($idVenta);

            // Empresa: usar la config ya disponible; si estÃ¡ vacÃ­a cargar del modelo
            $empresa = $empresaConfig;
            if (empty($empresa)) {
                $empresaModel = new \App\models\Empresa();
                $empresa = $empresaModel->getPorId((int)$cabecera['id_empresa']) ?? [];
            }

            // DirecciÃ³n del establecimiento
            $dirEstablecimiento = null;
            if (!empty($cabecera['id_establecimiento'])) {
                try {
                    $estRepo = $this->getEmpresaRepository();
                    foreach ($estRepo->getEstablecimientos((int)$cabecera['id_empresa']) as $est) {
                        if ((int)$est['id'] === (int)$cabecera['id_establecimiento']) {
                            $dirEstablecimiento = $est['direccion'] ?? null;
                            break;
                        }
                    }
                } catch (\Throwable) {}
            }

            $xmlService = new \App\Services\Xml\XmlFacturaVentaService();
            $xmlString  = $xmlService->generar(
                $cabecera,
                $detalles,
                $pagos,
                $infoAdicional,
                $empresa,
                $dirEstablecimiento
            );

            $this->repository->updateDetalleXml($idVenta, $xmlString);
        } catch (\Throwable $e) {
            error_log("[FacturaVenta] XML no generado para factura $idVenta: " . $e->getMessage());
        }
    }

    /**
     * @param array $ordenMulti Criterios de orden múltiple (ver App\Helpers\OrdenListado).
     *        Vacío = se ordena por $ordenCol/$ordenDir, como siempre.
     */
    public function getListado(int $idEmpresa, string $buscar = '', int $page = 1, int $perPage = 20, string $ordenCol = 'fecha_emision', string $ordenDir = 'DESC', ?int $idUsuario = null, array $ordenMulti = []): array
    {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuario, $ordenMulti);
    }

    /**
     * Número que mostraba la pantalla y número con el que realmente se guardó, cuando el
     * primero ya lo había tomado otra persona (ver reservarSecuencial). Null si no cambió.
     * @var array{anterior:string, nuevo:string}|null
     */
    private ?array $secuencialReasignado = null;

    public function getSecuencialReasignado(): ?array
    {
        return $this->secuencialReasignado;
    }

    /**
     * Reserva el secuencial de una factura NUEVA bajo el candado del punto de emisión
     * (CLAUDE.md §8). El modal propone el número al abrirse; si mientras tanto otra persona
     * guardó una factura con ese mismo número, en vez de rechazar el guardado («Recargue e
     * intente nuevamente») se toma el siguiente libre y se avisa. Si el número propuesto
     * sigue libre, se respeta tal cual.
     *
     * Requiere la transacción del llamador ABIERTA: el candado (pg_advisory_xact_lock) se
     * libera recién en su COMMIT, después del INSERT de la cabecera.
     * Solo se usa con `secuencial_automatico` (el modal, cuyo campo es de solo lectura): las
     * cargas que traen un número propio (Excel, migración) no se renumeran nunca.
     */
    private function reservarSecuencial(array &$data): void
    {
        $idPunto = (int) ($data['id_punto_emision'] ?? 0);
        if ($idPunto <= 0) {
            return;   // sin serie: lo rechaza la validación normal
        }
        $secuencialService = new \App\Services\SecuencialService();
        $secuencialRepo    = new \App\repositories\SecuencialRepository();
        $secuencialRepo->lockSecuencial($idPunto, 'Facturas de venta');

        $propuesto = trim((string) ($data['secuencial'] ?? ''));
        $libre = $propuesto !== '' && !$this->repository->existeSecuencial(
            (int) $data['id_empresa'],
            (int) $data['id_establecimiento'],
            $idPunto,
            $propuesto,
            null
        );
        if ($libre) {
            return;
        }

        $res   = $secuencialService->obtenerSiguienteSecuencial($idPunto, 'Facturas de venta', $data['fecha_emision'] ?? null);
        $nuevo = (string) ($res['formateado'] ?? '');
        if ($nuevo === '') {
            return;
        }
        if ($propuesto !== '') {
            $this->secuencialReasignado = ['anterior' => $propuesto, 'nuevo' => $nuevo];
        }
        $data['secuencial'] = $nuevo;
    }

    /**
     * Valida que el secuencial no estÃ© duplicado
     */
    private function validarSecuencial(array $data, ?int $excluirId = null): void
    {
        if ($this->repository->existeSecuencial(
            (int) $data['id_empresa'],
            (int) $data['id_establecimiento'],
            (int) $data['id_punto_emision'],
            (string) $data['secuencial'],
            $excluirId
        )) {
            throw new \Exception(\App\Services\SecuencialService::mensajeRepetido((int) $data['id_punto_emision'], (int) $data['id_empresa'], 'Facturas de venta', (string) $data['secuencial'], $data['fecha_emision'] ?? null, $excluirId !== null));
        }
    }

    /**
     * ventas_pagos.forma_pago es VARCHAR(5) (código SRI, p. ej. "20"). Si llega
     * algo más largo (select sin seleccionar bien, o un valor "histórico"
     * inyectado por el frontend para mostrar una forma de pago desactivada al
     * reabrir un documento), Postgres lo rechaza con un error críptico de
     * truncado. Se valida antes, con un mensaje que dice qué valor era.
     */
    private function validarFormaPago(array $p): void
    {
        $codigo = (string) ($p['forma_pago'] ?? '');
        if (mb_strlen($codigo) > 5) {
            throw new \Exception(
                "La forma de pago '{$codigo}' no es un código SRI válido (máximo 5 caracteres). "
                . "Vuelve a seleccionarla desde la lista en la pestaña Formas de pago."
            );
        }
    }

    /**
     * ventas_detalle_impuestos.codigo_impuesto y codigo_porcentaje son
     * VARCHAR(5). El código ICE de un producto (productos.codigo_ice) permite
     * hasta 20 caracteres — si un producto tiene un código ICE de más de 5,
     * la línea con ICE > 0 revienta al guardar con un error críptico de
     * truncado en Postgres. Se valida antes, señalando cuál código era.
     */
    private function validarCodigoImpuesto(array $imp): void
    {
        foreach (['codigo_impuesto', 'codigo_porcentaje'] as $campo) {
            $valor = (string) ($imp[$campo] ?? '');
            if (mb_strlen($valor) > 5) {
                throw new \Exception(
                    "El código de impuesto '{$valor}' no es válido (máximo 5 caracteres). "
                    . "Si es un código ICE, revisa el código ICE configurado en el producto."
                );
            }
        }
    }

    public function actualizarVendedor(int $id, ?int $idVendedor, int $idEmpresa, int $idUsuario): void
    {
        $cabecera = $this->repository->getPorId($id);
        if (!$cabecera || (int)($cabecera['id_empresa'] ?? 0) !== $idEmpresa) {
            throw new \Exception('Factura no encontrada.');
        }

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            $this->repository->actualizarVendedor($id, $idVendedor, $idUsuario);

            // Espejo de lo que hace el modal en pantalla: el JS agrega/quita una fila
            // "Vendedor" en información adicional al cambiar el combo, pero esta ruta
            // (factura ya autorizada) solo toca id_vendedor en la cabecera — nunca pasa
            // por el reemplazo completo de info_adicional de actualizar()/crear(). Sin
            // este sync, esa fila se veía en el modal pero nunca quedaba guardada, así
            // que el PDF/XML no la mostraban aunque "Mostrar vendedor en factura" esté
            // activo. Solo se sincroniza si esa configuración está encendida — igual
            // que el JS, que solo agrega la fila cuando EMPRESA_CONFIG.mostrar_vendedor_factura.
            $idEstablecimiento = (int) ($cabecera['id_establecimiento'] ?? 0);
            $mostrarVendedor = false;
            if ($idEstablecimiento > 0) {
                $estConfig = $this->getEmpresaRepository()->getEstablecimientoConfig($idEstablecimiento);
                $mostrarVendedor = (($estConfig['mostrar_vendedor_factura'] ?? 'false') === 'true')
                    || ($estConfig['mostrar_vendedor_factura'] ?? false) === true;
            }
            if ($mostrarVendedor) {
                $nombreVendedor = null;
                if ($idVendedor) {
                    $vendedor = (new \App\repositories\modulos\VendedorRepository())->getDetalleCompleto($idVendedor, $idEmpresa);
                    $nombreVendedor = $vendedor['nombre'] ?? null;
                }
                $this->repository->syncVendedorInfoAdicional($id, $nombreVendedor);
            }

            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'ACTUALIZAR_VENDEDOR',
                'ventas_cabecera',
                $id,
                ['id_vendedor' => $cabecera['id_vendedor']], // old
                ['id_vendedor' => $idVendedor] // new
            );

            if ($managedTransaction) $db->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Operadoras de transporte comercial (Ficha SRI v2.34, Anexo 25/Tabla 33): la
     * placa del vehículo es requisito obligatorio, con formato 3 letras + 4 dígitos
     * (motos con 3 dígitos se rellenan con un cero a la izquierda). Solo aplica
     * cuando la EMPRESA está marcada como operadora (empresas.factura_operadora_transporte,
     * definido por el superadmin en config/empresas-sistema). Normaliza $data['placa']
     * en el sitio para que quede lista para persistir/emitir en el XML.
     */
    private function validarPlacaTransporte(array &$data, array $empresaConfig): void
    {
        $esOperadora = ($empresaConfig['factura_operadora_transporte'] ?? 'false') === 'true'
            || ($empresaConfig['factura_operadora_transporte'] ?? false) === true;
        if (!$esOperadora) {
            return;
        }

        $placa = \App\Helpers\PlacaTransporteHelper::normalizar((string)($data['placa'] ?? ''));
        if ($placa === '') {
            throw new \Exception('Debe ingresar la placa del vehículo con el que se prestó el servicio de transporte (requisito del SRI para operadoras de transporte).');
        }
        if (!\App\Helpers\PlacaTransporteHelper::esValida($placa)) {
            throw new \Exception('La placa "' . $placa . '" no tiene un formato válido (debe ser 3 letras seguidas de números, ej. ABC1234).');
        }
        $data['placa'] = $placa;
    }

    public function actualizar(int $id, array $data): int
    {
        // Solo se pueden actualizar facturas en estado borrador
        $cabecera = $this->repository->getPorId($id);
        if (!$cabecera || (int)($cabecera['id_empresa'] ?? 0) !== (int)$data['id_empresa']) {
            throw new \Exception('Factura no encontrada.');
        }
        if (($cabecera['estado'] ?? '') !== 'borrador') {
            throw new \Exception('Solo se pueden modificar facturas en estado borrador.');
        }

        $this->validarPeriodoContableAlModificar(
            $cabecera['fecha_emision'] ?? null,
            $data['fecha_emision'] ?? null,
            (int) $data['id_empresa'],
            'la factura'
        );

        $this->verificarFacturaLibre($id, (int) $data['id_empresa'], (int) $data['id_usuario']);

        $this->verificarLineasFacturacionCv($id, (int) $data['id_empresa'], $data['detalles'] ?? []);

        $this->validarSecuencial($data, $id);

        $empresaConfig = $data['empresa_config'] ?? [];
        $this->validarPlacaTransporte($data, $empresaConfig);
        $data['tipo_ambiente'] = (string) ($empresaConfig['tipo_ambiente'] ?? '1');
        $data['tipo_emision']  = (string) ($empresaConfig['tipo_emision']  ?? '1');

        // Regenerar clave de acceso reutilizando el cÃ³digo numÃ©rico original
        $codigoNumerico = \App\Services\ClaveAccesoService::extraerCodigoNumerico($cabecera['clave_acceso'] ?? '');
        $data['clave_acceso'] = \App\Services\ClaveAccesoService::generar(
            (string) ($data['fecha_emision']  ?? ''),
            \App\Services\ClaveAccesoService::FACTURA_VENTA,
            (string) ($empresaConfig['ruc']   ?? ''),
            $data['tipo_ambiente'],
            (string) ($data['establecimiento'] ?? ''),
            (string) ($data['punto_emision']   ?? ''),
            (string) ($data['secuencial']      ?? ''),
            $data['tipo_emision'],
            $codigoNumerico
        );

        // 1. Validar reglas de negocio centralizadas
        $estConfig = $this->getEmpresaRepository()->getEstablecimientoConfig((int)$data['id_establecimiento']);
        $clienteInfo = $this->repository->getTipoIdCliente((int)$data['id_cliente'], (int)$data['id_empresa']);
        $data['tipo_id_cliente'] = $clienteInfo['tipo_identificacion'] ?? '';

        if (($clienteInfo['es_consumidor_final'] ?? false) || $data['tipo_id_cliente'] === '07') {
            $data['tipo_id_cliente'] = '07';
        }

        // 1. Enriquecer detalles con info de inventario antes de validar reglas
        if (!empty($data['detalles']) && is_array($data['detalles'])) {
            foreach ($data['detalles'] as &$det) {
                // Normalizar espacios en texto libre (concepto/descripción escrita a mano):
                // colapsa espacios dobles y saltos de línea a un solo espacio, y recorta
                // los extremos. Sin esto, un concepto libre queda con el texto tal cual lo
                // tipeó el usuario en el <textarea> (incluye Enter real).
                $normalizarTexto = fn($s) => trim(preg_replace('/\s+/u', ' ', (string) $s));
                if (!empty($det['descripcion'])) {
                    $det['descripcion'] = $normalizarTexto($det['descripcion']);
                }
                if (!empty($det['nombre'])) {
                    $det['nombre'] = $normalizarTexto($det['nombre']);
                }

                // Normalizar nombre
                if (empty($det['nombre']) && !empty($det['descripcion'])) {
                    $det['nombre'] = $det['descripcion'];
                }

                // Ítem libre con el código de un producto existente: si la configuración
                // permite editar la descripción, se usa ese producto con la descripción escrita.
                \App\Helpers\DescripcionItemDocumento::enlazarCodigoExistente($det, (int) $data['id_empresa'], $estConfig ?: null, $this->getInventarioService()->getProductoRepository());

                // Obtener info de control si es producto de catÃ¡logo
                if (!empty($det['id_producto'])) {
                    $infoInv = $this->getInventarioService()->getProductoRepository()->getInfoControlInventario((int)$det['id_producto'], (int)$data['id_empresa']);
                    $det['inventariable']   = $infoInv['inventariable'] ?? false;
                    $det['tipo_produccion'] = $infoInv['tipo_produccion'] ?? '';
                }
            }
        }

        // IVA recalculado en el servidor con la configuración de facturación de la serie
        // (al subtotal / línea por línea): no se guarda lo que mande quien llama.
        $data = \App\Helpers\CalculoIvaDocumento::normalizar($data, 'la factura');

        $this->rules->validar($data, $estConfig ?? []);

        // 2. LÃ³gica de selecciÃ³n automÃ¡tica de lotes/stock si aplica (CON AGREGACIÃN PARA VALIDACIÃN)
        if ($estConfig && !empty($data['detalles']) && is_array($data['detalles'])) {
            $cantidadesAgregadas = []; // [id_producto_bodega_lote] => total_cantidad
            
            // Primero, normalizar y asignar lotes 'sin_lote' si no son obligatorios
            foreach ($data['detalles'] as &$det) {
                if (!empty($det['id_producto'])) {
                    $toBool = fn($v) => ($v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1');
                    $afectaInv = $toBool($estConfig['facturacion_inventario'] ?? false);
                    $obliLotes = $toBool($estConfig['obligatorio_lotes'] ?? false);

                    if ($det['inventariable'] && $afectaInv && $det['tipo_produccion'] !== '02' && empty($det['es_libre'])) {
                        if (!$obliLotes && empty($det['lote'])) {
                            $det['lote'] = 'sin_lote';
                            // La caducidad ya NO se rellena con la fecha de hoy. Esa fecha
                            // "centinela" se leía después como un vencimiento real (selector
                            // de lotes, reporte por caducidad, ítem del RIDE) y, al quedar en
                            // el pasado, hacía que el grupo sin lote pareciera el próximo a
                            // vencer y se lo eligiera antes que a un lote real. Si el usuario
                            // no eligió caducidad, la línea se queda sin ella; su
                            // obligatoriedad (obligatorio_caducidad) ya la comprobó
                            // $this->rules->validar(), que corre antes de este bloque.
                            // El NUP NO se toca aquí: es un dato independiente del lote (no
                            // forma parte de la clave de agregación de stock de abajo) y tiene
                            // su propia obligatoriedad (obligatorio_nup). Ponerlo en null a la
                            // fuerza borraba un NUP realmente escrito por el usuario cuando la
                            // empresa no exige lotes pero sí exige NUP.
                        }
                        
                        // Agregar cantidad para validaciÃ³n posterior
                        $key = (int)$det['id_producto'] . '_' . (int)($det['id_bodega'] ?? ($data['id_bodega'] ?? 0)) . '_' . ($det['lote'] ?? 'sin_lote');
                        $cantidadesAgregadas[$key] = ($cantidadesAgregadas[$key] ?? 0) + (float)($det['cantidad'] ?? 0);
                    }
                }
            }
            unset($det);

            // Segundo, validar stock acumulado si se requiere saldo positivo.
            // Se puede OMITIR con sinValidarStock() (p. ej. facturas generadas desde una consignación, donde el
            // stock ya fue reingresado a la bodega y la validación estándar es redundante).
            $toBool = fn($v) => ($v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1');
            $soloStockPos = $toBool($estConfig['factura_solo_stock_positivo'] ?? false) && $this->validarStock;

            if ($soloStockPos) {
                $validados = [];
                foreach ($data['detalles'] as $det) {
                    if (!empty($det['id_producto']) && $det['inventariable'] && empty($det['es_libre']) && $det['tipo_produccion'] !== '02') {
                        $key = (int)$det['id_producto'] . '_' . (int)($det['id_bodega'] ?? ($data['id_bodega'] ?? 0)) . '_' . ($det['lote'] ?? 'sin_lote');
                        
                        if (!in_array($key, $validados)) {
                            $idActual = isset($id) ? (int)$id : (isset($idVenta) ? (int)$idVenta : null);
                            $stockTotal = $this->getInventarioService()->getRepository()->getStockActual(
                                (int)$det['id_producto'],
                                (int)($det['id_bodega'] ?? ($data['id_bodega'] ?? 0)),
                                (int)$data['id_empresa'],
                                $idActual,
                                ($idActual ? 'factura_venta' : null),
                                (!empty($det['lote']) && $det['lote'] !== 'sin_lote') ? (string)$det['lote'] : null
                            );
                            
                            $cantidadAcumulada = $cantidadesAgregadas[$key];
                            if ($stockTotal < $cantidadAcumulada) {
                                throw new \Exception("Stock insuficiente para el producto: " . ($det['nombre'] ?? 'Producto') . " (Lote: ".($det['lote'] ?? 'sin_lote')."). Saldo actual: {$stockTotal}, Requerido en factura: {$cantidadAcumulada}. Es posible que otro usuario haya facturado este producto justo ahora. Actualiza la pantalla y vuelve a intentar.");
                            }
                            $validados[] = $key;
                        }
                    }
                }
            }
        }

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            $idEmpresa = (int) $data['id_empresa'];
            $idUsuario = (int) $data['id_usuario'];
            $nivel     = (int) ($_SESSION['nivel'] ?? 1);

            // Validar acceso a bodega
            $idBodega = (int) ($data['id_bodega'] ?? 0);
            if ($this->validarAccesoBodega && $idBodega > 0 && !$this->getBodegaService()->validarAccesoUsuario($idUsuario, $idBodega, $idEmpresa, $nivel)) {
                throw new \Exception('Acceso denegado a la bodega seleccionada.');
            }

            // Actualizar cabecera
            $this->repository->updateCabecera($id, $data);

            // Reemplazar detalles: eliminar y reinsertar
            $this->repository->deleteDetalles($id);
            if (!empty($data['detalles']) && is_array($data['detalles'])) {
                foreach ($data['detalles'] as &$d) {
                    if (!empty($d['es_libre']) && $d['es_libre'] == '1' && empty($d['id_producto'])) {
                        $servicioLibre = $this->repository->crearServicioLibre(
                            $idEmpresa,
                            $idUsuario,
                            $d['nombre'] ?? ($d['descripcion'] ?? ''),
                            (float) ($d['precio_unitario'] ?? 0),
                            isset($d['porcentaje_iva']) ? (float) $d['porcentaje_iva'] : null,
                            isset($d['codigo_porcentaje']) ? (string) $d['codigo_porcentaje'] : null,
                            isset($d['codigo_principal']) ? (string) $d['codigo_principal'] : null
                        );
                        $d['id_producto']     = $servicioLibre['id'];
                        // El frontend manda "__LIBRE__" como bandera en codigo_principal;
                        // reemplazarlo por el código real del catálogo recién creado, si no
                        // el PDF/listados muestran el literal en vez del código (p. ej. S001).
                        $d['codigo_principal'] = $servicioLibre['codigo'];
                    }
                    $d['id_venta'] = $id;
                    $idDetalle     = $this->repository->insertDetalle($d);
                    $d['id']       = $idDetalle; // Guardar ID para registrarCasillerosFv

                    if (!empty($d['lote']) || !empty($d['caducidad']) || !empty($d['nup'])) {
                        $this->repository->updateDetalleLoteNup($idDetalle, [
                            'numero_lote'    => !empty($d['lote'])      ? $d['lote']      : null,
                            'fecha_caducidad' => !empty($d['caducidad']) ? $d['caducidad'] : null,
                            'nup'            => !empty($d['nup'])       ? $d['nup']       : null,
                        ]);
                    }

                    if (!empty($d['impuestos'])) {
                        foreach ($d['impuestos'] as $imp) {
                            $this->validarCodigoImpuesto($imp);
                            $imp['id_venta_detalle'] = $idDetalle;
                            $this->repository->insertImpuesto($imp);
                        }
                    }
                }
            }
            unset($d);



            // Reemplazar pagos
            $this->repository->deletePagos($id);
            if (!empty($data['pagos']) && is_array($data['pagos'])) {
                foreach ($data['pagos'] as $p) {
                    $this->validarFormaPago($p);
                    $p['id_venta'] = $id;
                    $this->repository->insertPago($p);
                }
            }

            // Descripción editada por el usuario en el modal: el mismo código queda con la
            // descripción nueva también en el catálogo (si Empresa → Facturación lo permite).
            \App\Services\modulos\DescripcionProductoDocumentoService::actualizarCatalogo(
                $data['detalles'] ?? [], $idEmpresa, $idUsuario, $estConfig ?: null,
                $this->getInventarioService()->getProductoRepository(), $this->logService, 'factura_venta'
            );

            // Reemplazar info adicional
            $this->repository->deleteInfoAdicional($id);
            if (!empty($data['info_adicional']) && is_array($data['info_adicional'])) {
                foreach ($data['info_adicional'] as $ia) {
                    $ia['id_venta'] = $id;
                    $this->repository->insertInfoAdicional($ia);
                }
            }

            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'MODIFICAR',
                'ventas_cabecera',
                $id,
                $cabecera,
                ['id_venta' => $id, 'total' => $data['importe_total'] ?? 0]
            );

            // 5. Procesar Inventario: Primero revertir previos, luego registrar nuevos.
            // El revert solo debe bloquearse por stock negativo si la empresa exige stock
            // positivo (factura_solo_stock_positivo); si esa opción está desmarcada, el
            // negativo es un estado válido para ella y no debe frenar la edición.
            $numFactura = $data['establecimiento'] . '-' . $data['punto_emision'] . '-' . str_pad((string)$data['secuencial'], 9, '0', STR_PAD_LEFT);
            $toBoolRevert = fn($v) => ($v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1');
            $soloStockPositivo = $toBoolRevert($estConfig['factura_solo_stock_positivo'] ?? false);
            $this->getInventarioService()->revertirMovimientosPorReferencia('factura_venta', $id, $idEmpresa, $idUsuario, !$soloStockPositivo);
            $this->getInventarioService()->procesarSalidaPorVenta(
                $id,
                $data['detalles'] ?? [],
                (int)$data['id_establecimiento'],
                $idEmpresa,
                $idUsuario,
                "Factura # $numFactura",
                true // esEdicion
            );

            // Devengado de suscripciones (NIIF 15): las líneas se reemplazaron, el cronograma
            // de la factura (si la generó una suscripción) se rehace con las líneas nuevas.
            \App\Services\modulos\SuscripcionDevengoService::crear()->rehacerCronogramaDocumento($idEmpresa, $idUsuario, 'factura', $id);

            if ($managedTransaction) $db->commit();

            // Generar XML y persistir en detalle_xml FUERA de la transacción principal. Solo
            // si esta llamada controló la transacción (ver comentario en la firma del método).
            if ($managedTransaction) {
                $this->generarYGuardarXml($id, $data['empresa_config'] ?? []);
            }

            // El asiento contable YA NO se genera al guardar/actualizar. Se genera cuando se
            // corre la sincronización de contabilidad (SincronizadorAsientosService), que toma
            // las facturas autorizadas sin asiento (id_asiento_contable IS NULL). Así, guardar
            // la factura nunca falla ni se retrasa por cuentas contables sin configurar.
            $this->lastAsientoWarning = null;

            // Sincronizar SRI 104
            $this->sincronizarCasilleros($id, $data);

            return $id;
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public function crear(array $data): int
    {
        $this->ultimoGuardadoPrevio = false;

        // Guardado único (CLAUDE.md §8): la transacción se abre ANTES de validar secuencial y
        // stock, y lo primero es buscar la clave del formulario. Así, un reintento tras perderse
        // la respuesta devuelve la factura ya creada en vez de chocar con "secuencial en uso".
        // Sin clave (web actual, conversiones desde otros documentos) no cambia nada: la
        // transacción se abre más abajo, como siempre.
        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        $guardado = new \App\Services\GuardadoUnicoService();
        $tokenGuardado = $data['token_guardado'] ?? '';
        // Secuencial automático (modal de Facturas, campo de solo lectura): el número se reserva
        // bajo candado DENTRO de esta transacción, así que también hay que abrirla temprano.
        $secuencialAuto = !empty($data['secuencial_automatico']);
        $this->secuencialReasignado = null;
        $abiertaTemprano = $managedTransaction
            && (\App\Services\GuardadoUnicoService::normalizar($tokenGuardado) !== '' || $secuencialAuto);
        if ($abiertaTemprano) $db->beginTransaction();

        try {
        if ($previo = $guardado->previo($tokenGuardado, (int) ($data['id_empresa'] ?? 0), 'factura_venta')) {
            if ($abiertaTemprano) $db->rollBack();
            $this->ultimoGuardadoPrevio = true;
            return (int) $previo['id_registro'];
        }

        $this->validarPeriodoContable(
            $data['fecha_emision'] ?? null,
            (int) ($data['id_empresa'] ?? 0),
            'No se puede emitir la factura porque el período contable de esa fecha está cerrado.'
        );

        if ($secuencialAuto && $db->inTransaction()) {
            $this->reservarSecuencial($data);
        }
        $this->validarSecuencial($data);

        // Tomar tipo_ambiente y tipo_emision desde la configuraciÃ³n de empresa
        $empresaConfig = $data['empresa_config'] ?? [];
        $this->validarPlacaTransporte($data, $empresaConfig);
        $data['tipo_ambiente'] = (string) ($empresaConfig['tipo_ambiente'] ?? '1');
        $data['tipo_emision']  = (string) ($empresaConfig['tipo_emision']  ?? '1');
        $data['estado_correo'] = 'pendiente';

        // Generar clave de acceso con cÃ³digo numÃ©rico nuevo
        $data['clave_acceso'] = \App\Services\ClaveAccesoService::generar(
            (string) ($data['fecha_emision']   ?? ''),
            \App\Services\ClaveAccesoService::FACTURA_VENTA,
            (string) ($empresaConfig['ruc']    ?? ''),
            $data['tipo_ambiente'],
            (string) ($data['establecimiento'] ?? ''),
            (string) ($data['punto_emision']   ?? ''),
            (string) ($data['secuencial']      ?? ''),
            $data['tipo_emision']
        );

        // 1. Validar reglas de negocio centralizadas
        $estConfig = $this->getEmpresaRepository()->getEstablecimientoConfig((int)$data['id_establecimiento']);
        $clienteInfo = $this->repository->getTipoIdCliente((int)$data['id_cliente'], (int)$data['id_empresa']);
        $data['tipo_id_cliente'] = $clienteInfo['tipo_identificacion'] ?? '';

        if (($clienteInfo['es_consumidor_final'] ?? false) || $data['tipo_id_cliente'] === '07') {
            $data['tipo_id_cliente'] = '07';
        }

        // 1. Enriquecer detalles con info de inventario antes de validar reglas
        if (!empty($data['detalles']) && is_array($data['detalles'])) {
            foreach ($data['detalles'] as &$det) {
                // Normalizar espacios en texto libre (concepto/descripción escrita a mano):
                // colapsa espacios dobles y saltos de línea a un solo espacio, y recorta
                // los extremos. Sin esto, un concepto libre queda con el texto tal cual lo
                // tipeó el usuario en el <textarea> (incluye Enter real).
                $normalizarTexto = fn($s) => trim(preg_replace('/\s+/u', ' ', (string) $s));
                if (!empty($det['descripcion'])) {
                    $det['descripcion'] = $normalizarTexto($det['descripcion']);
                }
                if (!empty($det['nombre'])) {
                    $det['nombre'] = $normalizarTexto($det['nombre']);
                }

                // Normalizar nombre
                if (empty($det['nombre']) && !empty($det['descripcion'])) {
                    $det['nombre'] = $det['descripcion'];
                }

                // Ítem libre con el código de un producto existente: si la configuración
                // permite editar la descripción, se usa ese producto con la descripción escrita.
                \App\Helpers\DescripcionItemDocumento::enlazarCodigoExistente($det, (int) $data['id_empresa'], $estConfig ?: null, $this->getInventarioService()->getProductoRepository());

                // Obtener info de control si es producto de catÃ¡logo
                if (!empty($det['id_producto'])) {
                    $infoInv = $this->getInventarioService()->getProductoRepository()->getInfoControlInventario((int)$det['id_producto'], (int)$data['id_empresa']);
                    $det['inventariable']   = $infoInv['inventariable'] ?? false;
                    $det['tipo_produccion'] = $infoInv['tipo_produccion'] ?? '';
                }
            }
        }

        // IVA recalculado en el servidor con la configuración de facturación de la serie
        // (al subtotal / línea por línea): no se guarda lo que mande quien llama.
        $data = \App\Helpers\CalculoIvaDocumento::normalizar($data, 'la factura');

        $this->rules->validar($data, $estConfig ?? []);

        // 2. LÃ³gica de selecciÃ³n automÃ¡tica de lotes/stock si aplica (CON AGREGACIÃN PARA VALIDACIÃN)
        if ($estConfig && !empty($data['detalles']) && is_array($data['detalles'])) {
            $cantidadesAgregadas = []; // [id_producto_bodega_lote] => total_cantidad
            
            // Primero, normalizar y asignar lotes 'sin_lote' si no son obligatorios
            foreach ($data['detalles'] as &$det) {
                if (!empty($det['id_producto'])) {
                    $toBool = fn($v) => ($v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1');
                    $afectaInv = $toBool($estConfig['facturacion_inventario'] ?? false);
                    $obliLotes = $toBool($estConfig['obligatorio_lotes'] ?? false);

                    if ($det['inventariable'] && $afectaInv && $det['tipo_produccion'] !== '02' && empty($det['es_libre'])) {
                        if (!$obliLotes && empty($det['lote'])) {
                            $det['lote'] = 'sin_lote';
                            // La caducidad ya NO se rellena con la fecha de hoy. Esa fecha
                            // "centinela" se leía después como un vencimiento real (selector
                            // de lotes, reporte por caducidad, ítem del RIDE) y, al quedar en
                            // el pasado, hacía que el grupo sin lote pareciera el próximo a
                            // vencer y se lo eligiera antes que a un lote real. Si el usuario
                            // no eligió caducidad, la línea se queda sin ella; su
                            // obligatoriedad (obligatorio_caducidad) ya la comprobó
                            // $this->rules->validar(), que corre antes de este bloque.
                            // El NUP NO se toca aquí: es un dato independiente del lote (no
                            // forma parte de la clave de agregación de stock de abajo) y tiene
                            // su propia obligatoriedad (obligatorio_nup). Ponerlo en null a la
                            // fuerza borraba un NUP realmente escrito por el usuario cuando la
                            // empresa no exige lotes pero sí exige NUP.
                        }
                        
                        // Agregar cantidad para validaciÃ³n posterior
                        $key = (int)$det['id_producto'] . '_' . (int)($det['id_bodega'] ?? ($data['id_bodega'] ?? 0)) . '_' . ($det['lote'] ?? 'sin_lote');
                        $cantidadesAgregadas[$key] = ($cantidadesAgregadas[$key] ?? 0) + (float)($det['cantidad'] ?? 0);
                    }
                }
            }
            unset($det);

            // Segundo, validar stock acumulado si se requiere saldo positivo.
            // Se puede OMITIR con sinValidarStock() (p. ej. facturas generadas desde una consignación, donde el
            // stock ya fue reingresado a la bodega y la validación estándar es redundante).
            $toBool = fn($v) => ($v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1');
            $soloStockPos = $toBool($estConfig['factura_solo_stock_positivo'] ?? false) && $this->validarStock;

            if ($soloStockPos) {
                $validados = [];
                foreach ($data['detalles'] as $det) {
                    if (!empty($det['id_producto']) && $det['inventariable'] && empty($det['es_libre']) && $det['tipo_produccion'] !== '02') {
                        $key = (int)$det['id_producto'] . '_' . (int)($det['id_bodega'] ?? ($data['id_bodega'] ?? 0)) . '_' . ($det['lote'] ?? 'sin_lote');
                        
                        if (!in_array($key, $validados)) {
                            $idActual = isset($id) ? (int)$id : (isset($idVenta) ? (int)$idVenta : null);
                            $stockTotal = $this->getInventarioService()->getRepository()->getStockActual(
                                (int)$det['id_producto'],
                                (int)($det['id_bodega'] ?? ($data['id_bodega'] ?? 0)),
                                (int)$data['id_empresa'],
                                $idActual,
                                ($idActual ? 'factura_venta' : null),
                                (!empty($det['lote']) && $det['lote'] !== 'sin_lote') ? (string)$det['lote'] : null
                            );
                            
                            $cantidadAcumulada = $cantidadesAgregadas[$key];
                            if ($stockTotal < $cantidadAcumulada) {
                                throw new \Exception("Stock insuficiente para el producto: " . ($det['nombre'] ?? 'Producto') . " (Lote: ".($det['lote'] ?? 'sin_lote')."). Saldo actual: {$stockTotal}, Requerido en factura: {$cantidadAcumulada}. Es posible que otro usuario haya facturado este producto justo ahora. Actualiza la pantalla y vuelve a intentar.");
                            }
                            $validados[] = $key;
                        }
                    }
                }
            }
        }
        } catch (\Throwable $e) {
            // Falló una validación previa: se cierra la transacción abierta al inicio.
            if ($abiertaTemprano && $db->inTransaction()) $db->rollBack();
            throw $e;
        }

        if ($managedTransaction && !$abiertaTemprano) $db->beginTransaction();

        try {
            $idEmpresa = (int) $data['id_empresa'];
            $idUsuario = (int) $data['id_usuario'];
            $nivel     = (int) ($_SESSION['nivel'] ?? 1);

            // Validar acceso a bodega
            $idBodega = (int) ($data['id_bodega'] ?? 0);
            if ($this->validarAccesoBodega && $idBodega > 0 && !$this->getBodegaService()->validarAccesoUsuario($idUsuario, $idBodega, $idEmpresa, $nivel)) {
                throw new \Exception('Acceso denegado a la bodega seleccionada.');
            }

            $idVenta   = $this->repository->insertCabecera($data);

            if (!empty($data['detalles']) && is_array($data['detalles'])) {
                foreach ($data['detalles'] as &$d) {
                    if (!empty($d['es_libre']) && $d['es_libre'] == '1' && empty($d['id_producto'])) {
                        $servicioLibre = $this->repository->crearServicioLibre(
                            $idEmpresa,
                            $idUsuario,
                            $d['nombre'] ?? ($d['descripcion'] ?? ''),
                            (float) ($d['precio_unitario'] ?? 0),
                            isset($d['porcentaje_iva']) ? (float) $d['porcentaje_iva'] : null,
                            isset($d['codigo_porcentaje']) ? (string) $d['codigo_porcentaje'] : null,
                            isset($d['codigo_principal']) ? (string) $d['codigo_principal'] : null
                        );
                        $d['id_producto']     = $servicioLibre['id'];
                        // El frontend manda "__LIBRE__" como bandera en codigo_principal;
                        // reemplazarlo por el código real del catálogo recién creado, si no
                        // el PDF/listados muestran el literal en vez del código (p. ej. S001).
                        $d['codigo_principal'] = $servicioLibre['codigo'];
                    }
                    $d['id_venta'] = $idVenta;
                    $idDetalle     = $this->repository->insertDetalle($d);
                    $d['id']       = $idDetalle; // Guardar ID para registrarCasillerosFv

                    if (!empty($d['lote']) || !empty($d['caducidad']) || !empty($d['nup'])) {
                        $this->repository->updateDetalleLoteNup($idDetalle, [
                            'numero_lote'    => !empty($d['lote'])      ? $d['lote']      : null,
                            'fecha_caducidad' => !empty($d['caducidad']) ? $d['caducidad'] : null,
                            'nup'            => !empty($d['nup'])       ? $d['nup']       : null,
                        ]);
                    }

                    if (!empty($d['impuestos'])) {
                        foreach ($d['impuestos'] as $imp) {
                            $this->validarCodigoImpuesto($imp);
                            $imp['id_venta_detalle'] = $idDetalle;
                            $this->repository->insertImpuesto($imp);
                        }
                    }
                }
            }
            unset($d);



            if (!empty($data['pagos']) && is_array($data['pagos'])) {
                foreach ($data['pagos'] as $p) {
                    $this->validarFormaPago($p);
                    $p['id_venta'] = $idVenta;
                    $this->repository->insertPago($p);
                }
            }

            // Campos de sistema en info adicional: se agregan aquí (una sola vez, al
            // crear) para que queden guardados con el documento y viajen igual en el
            // XML y el RIDE sin importar el origen (Factura de Venta o POS). Así también
            // solo los documentos nuevos los llevan; los ya emitidos no se alteran.
            // Descripción editada por el usuario en el modal: el mismo código queda con la
            // descripción nueva también en el catálogo (si Empresa → Facturación lo permite).
            \App\Services\modulos\DescripcionProductoDocumentoService::actualizarCatalogo(
                $data['detalles'] ?? [], $idEmpresa, $idUsuario, $estConfig ?: null,
                $this->getInventarioService()->getProductoRepository(), $this->logService, 'factura_venta'
            );

            $infoAdicional = is_array($data['info_adicional'] ?? null) ? $data['info_adicional'] : [];
            $infoAdicional = \App\Helpers\SriProveedorHelper::conRucProveedor($infoAdicional);
            $infoAdicional = $this->conCorreoClienteInfoAdicional($infoAdicional, (int) $data['id_cliente'], $idEmpresa);

            foreach ($infoAdicional as $ia) {
                $ia['id_venta'] = $idVenta;
                $this->repository->insertInfoAdicional($ia);
            }

            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'CREAR',
                'ventas_cabecera',
                $idVenta,
                null,
                ['id_venta' => $idVenta, 'total' => $data['importe_total'] ?? 0]
            );

            // Procesar Inventario
            $numFactura = $data['establecimiento'] . '-' . $data['punto_emision'] . '-' . str_pad((string)$data['secuencial'], 9, '0', STR_PAD_LEFT);
            $this->getInventarioService()->procesarSalidaPorVenta(
                $idVenta,
                $data['detalles'] ?? [],
                (int)$data['id_establecimiento'],
                $idEmpresa,
                $idUsuario,
                "Factura # $numFactura",
                false,
                'factura_venta',
                !$this->validarStock
            );

            $guardado->registrar($tokenGuardado, $idEmpresa, 'factura_venta', (int) $idVenta, $numFactura, $idUsuario);

            if ($managedTransaction) $db->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }

        // Generar XML y persistir en detalle_xml FUERA de la transacción principal. Solo si
        // ESTA llamada controló la transacción (managedTransaction): si está anidada dentro de
        // la transacción de otro Service, ese Service debe llamar generarYGuardarXml() él mismo
        // después de SU commit (ver comentario en la firma del método).
        if ($managedTransaction) {
            $this->generarYGuardarXml($idVenta, $data['empresa_config'] ?? []);
        }

        // El asiento contable YA NO se genera al crear la factura. Se genera cuando se corre
        // la sincronización de contabilidad (SincronizadorAsientosService), que toma las
        // facturas autorizadas sin asiento (id_asiento_contable IS NULL). Así, crear la
        // factura nunca falla ni se retrasa por cuentas contables sin configurar.
        $this->lastAsientoWarning = null;

        return $idVenta;
    }

    /**
     * Agrega (o actualiza) la fila fija "Correo del cliente" en info adicional —
     * mismo nombre de campo que ya usa el modal de Factura de Venta (JS,
     * actualizarInfoCorreoCliente) para que ambos orígenes (formulario manual y
     * POS) queden consistentes. No duplica si ya vino en el payload; se omite si
     * el cliente no tiene correo registrado.
     */
    private function conCorreoClienteInfoAdicional(array $infoAdicional, int $idCliente, int $idEmpresa): array
    {
        $cliente = (new \App\repositories\modulos\ClienteRepository())->findById($idCliente, $idEmpresa);
        $email = trim((string) ($cliente['email'] ?? ''));
        if ($email === '') {
            return $infoAdicional;
        }

        foreach ($infoAdicional as $i => $ia) {
            if (strcasecmp(trim((string) ($ia['nombre'] ?? '')), 'Correo del cliente') === 0) {
                $infoAdicional[$i]['nombre'] = 'Correo del cliente';
                $infoAdicional[$i]['valor']  = $email;
                return $infoAdicional;
            }
        }

        $infoAdicional[] = ['nombre' => 'Correo del cliente', 'valor' => $email];
        return $infoAdicional;
    }

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        $res = $this->repository->getPorId($id);
        if (!$res || (int)$res['id_empresa'] !== $idEmpresa) return null;

        $res['detalles']       = $this->repository->getDetalles($id);
        foreach ($res['detalles'] as &$d) {
            $d['impuestos'] = $this->repository->getImpuestosDetalle((int)$d['id']);
        }
        unset($d);

        $res['pagos']          = $this->repository->getPagos($id);
        $res['info_adicional'] = $this->repository->getInfoAdicional($id);


        return $res;
    }

    /**
     * @param bool|null $esSuperAdmin Quién anula, para las reglas de normativa SRI (Consumidor
     *        Final y plazo del día 7, FacturaVentaRules::validarReglasAnulacion): fuera de ellas
     *        solo el nivel 3 y con motivo. null = flujo interno (migración, facturación de
     *        consignaciones) que no pasa por esas reglas, como hasta ahora.
     * @param int|null $idAnulacionSri Solicitud de sri_anulaciones que el SRI ya aceptó (botón Anular
     *        con anulación en el SRI, docs/diseno/anulacion-sri-fase1.md). Con ella, el paso 1 acepta
     *        la respuesta del portal aunque el webservice todavía diga AUTORIZADO; todo lo demás
     *        (NC vigentes, período, reversiones) corre igual.
     * @return string[] Reglas omitidas por el superadmin (vacío si se anuló dentro de las reglas).
     */
    public function anular(int $id, int $idEmpresa, int $idUsuario, bool $verificarSri = true, ?string $observacionExcepcion = null, ?bool $esSuperAdmin = null, ?int $idAnulacionSri = null): array
    {
        $cabecera = $this->repository->getPorId($id);
        if (!$cabecera || (int)$cabecera['id_empresa'] !== $idEmpresa) {
            throw new \Exception('Factura no encontrada.');
        }

        if (($cabecera['estado'] ?? '') === 'anulado') {
            throw new \Exception('La factura ya está anulada.');
        }

        // Reglas de normativa SRI: fuera de ellas solo el superadmin, con motivo.
        $reglasOmitidas = $esSuperAdmin !== null
            ? $this->rules->validarReglasAnulacion($cabecera, $esSuperAdmin, $observacionExcepcion)
            : [];
        // Dentro de las reglas no hay excepción que dejar escrita aunque llegue texto.
        if ($esSuperAdmin !== null && $reglasOmitidas === []) {
            $observacionExcepcion = null;
        }

        // Anular revierte el asiento, el inventario y los cobros de la factura: si su
        // período está cerrado, ese movimiento no puede tocarse.
        $this->validarPeriodoContable(
            $cabecera['fecha_emision'] ?? null,
            $idEmpresa,
            'No se puede anular la factura porque su período contable está cerrado.'
        );

        // Una NC vigente ya devolvió (parte de) la mercadería: anular la factura devolvería
        // todo otra vez y el stock quedaría por encima de lo real. Se anulan primero las NC.
        // La anulación en lote de migración ($verificarSri=false) no pasa por aquí: sus
        // documentos traen el kardex histórico ('migracion'), que este flujo no revierte.
        if ($verificarSri) {
            $this->verificarSinNotasCredito($id, $idEmpresa, 'anular');
        }

        // 1. VERIFICACIÓN SRI: si la factura fue autorizada, solo se puede anular internamente
        //    cuando el SRI YA NO la reporta como AUTORIZADO (es decir, ya se anuló en el SRI).
        //    $verificarSri=false lo usa la anulación en lote de migración (el WS del SRI reporta
        //    AUTORIZADO aunque el documento esté dado de baja; la fuente de verdad es el Excel).
        $claveAcceso  = trim((string)($cabecera['clave_acceso'] ?? ''));
        $estadoActual = $cabecera['estado'] ?? '';
        if ($verificarSri && $estadoActual === 'autorizado' && $claveAcceso !== '') {
            $tipoAmbiente = (string)($cabecera['tipo_ambiente'] ?? '1');
            $envioSri = new \App\Services\Sri\SriEnvioService();
            $consulta = $envioSri->verificarAutorizacion($claveAcceso, $tipoAmbiente);
            $estadoSri = strtoupper($consulta['estado'] ?? '');
            if ($estadoSri === 'AUTORIZADO' && !$this->anulacionSriAceptada($idAnulacionSri, $idEmpresa, $id, $claveAcceso)) {
                throw new \Exception(
                    'No se puede anular: el documento sigue AUTORIZADO en el SRI. ' .
                    'Primero debe anularlo en el portal del SRI; cuando deje de estar autorizado podrá anularlo aquí.'
                );
            }
        }

        // 2. INGRESOS asociados: se anularán por completo, aunque el cobro incluya otras facturas.
        $ingresoRepo = new \App\repositories\modulos\IngresoRepository();
        $ingresosAsociados = $ingresoRepo->getIngresosActivosPorFactura($id, $idEmpresa);

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            // 3. Anular por completo los ingresos asociados (ingreso total + sus pagos),
            //    aunque el cobro incluya otras facturas.
            if (!empty($ingresosAsociados)) {
                $ingresoService = new \App\Services\modulos\IngresoService(
                    $ingresoRepo,
                    new \App\Rules\modulos\IngresoRules(),
                    $this->logService
                );
                foreach ($ingresosAsociados as $ing) {
                    $ingresoService->anular((int)$ing['id_ingreso'], $idEmpresa, $idUsuario);
                }
            }

            // 4. Anular el asiento contable de la factura (si existe)
            $idAsiento = (int)($cabecera['id_asiento_contable'] ?? 0);
            if ($idAsiento > 0) {
                $asientoService = new \App\Services\modulos\AsientoContableService(
                    new \App\repositories\modulos\AsientoContableRepository(),
                    new \App\Rules\modulos\AsientoContableRules(),
                    $this->logService
                );
                try {
                    $asientoService->anular($idAsiento, $idEmpresa, $idUsuario);
                } catch (\Throwable $eA) {
                    // Si el asiento ya estaba anulado, continuar; otros errores se propagan.
                    if (stripos($eA->getMessage(), 'ya se encuentra anulado') === false) {
                        throw $eA;
                    }
                }
            }

            // 4.1 El seguimiento de costeo de esta factura ya no aplica (el asiento se anuló):
            // se marca eliminado para que no siga reportándose como pendiente en ningún reporte.
            (new \App\repositories\modulos\CosteoVentaSeguimientoRepository())
                ->eliminar($idEmpresa, 'factura_venta', $id, $idUsuario);

            // 4.2 Devengado de suscripciones (NIIF 15): anular su cronograma, revertir lo ya
            // devengado y devolver a «por facturar» las provisiones de mes caído que cancelaba.
            \App\Services\modulos\SuscripcionDevengoService::crear()->anularDocumento($idEmpresa, $idUsuario, 'factura', $id);

            // 5. Anular la factura
            $this->repository->actualizarEstado($id, 'anulado', $idUsuario);

            // 5.1 Motivo de excepción (superadmin anulando fuera de una regla de
            // normativa SRI, p. ej. plazo del día 7): se deja constancia en
            // Observaciones, sin borrar lo que ya hubiera escrito el usuario.
            if ($observacionExcepcion !== null && trim($observacionExcepcion) !== '') {
                $observacionesPrevias = trim((string) ($cabecera['observaciones'] ?? ''));
                $nota = ($reglasOmitidas !== []
                        ? '[Anulación fuera de las reglas del SRI - excepción superadmin: ' . implode(' ', $reglasOmitidas) . '] '
                        : '[Anulación - excepción superadmin] ')
                    . trim($observacionExcepcion);
                $nuevasObservaciones = $observacionesPrevias !== ''
                    ? $observacionesPrevias . "\n" . $nota
                    : $nota;
                $this->repository->actualizarObservaciones($id, $nuevasObservaciones, $idUsuario);
            }

            // 6. Revertir inventario. permitirNegativo=true: anular siempre devuelve el saldo
            // vendido al inventario, así que este revert nunca debe bloquearse por stock
            // negativo preexistente en otro movimiento del mismo producto/bodega.
            $this->getInventarioService()->revertirMovimientosPorReferencia('factura_venta', $id, $idEmpresa, $idUsuario, true);

            // 6.1 Si la factura provino de una consignación, deshacer el reingreso y
            //     liberar el saldo facturable (reversión automática).
            $this->reversarConsignacionSiAplica($id, $idEmpresa, $idUsuario);
            // Si la factura se emitió desde una orden Car-Wash, la orden vuelve a descontar su inventario.
            OrdenCarWashService::reponerPorDocumentoAnulado('FACTURA', $id, $idEmpresa, $idUsuario);

            // 6.5 Limpiar casilleros de declaracion 104
            $decIvaRepo = new \App\repositories\modulos\DeclaracionIvaRepository();
            $decIvaRepo->limpiarCasillerosDocumento($idEmpresa, 'facturas de venta', $id);

            // 7. Auditoría
            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'ANULAR',
                'ventas_cabecera',
                $id,
                $cabecera,
                array_filter([
                    'id_venta'    => $id,
                    'nuevo_estado' => 'anulado',
                    'observacion_excepcion' => $observacionExcepcion,
                    'reglas_omitidas' => $reglasOmitidas !== [] ? $reglasOmitidas : null,
                    'id_anulacion_sri' => $idAnulacionSri,
                ], fn($v) => $v !== null)
            );

            if ($managedTransaction) $db->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }

        // 8. Correo de aviso de anulación al cliente (fuera de la transacción; un fallo aquí no revierte la anulación)
        try {
            (new \App\Services\EnvioDocumentosSRIService())
                ->enviarAvisoAnulacion($idEmpresa, 'factura_venta', $cabecera);
        } catch (\Throwable $eMail) {
            error_log('[Anulación] No se pudo enviar el correo de aviso de anulación (factura #' . $id . '): ' . $eMail->getMessage());
        }

        return $reglasOmitidas;
    }

    /**
     * $esSuperAdmin (nivel 3) permite eliminar una factura que NO está en borrador
     * (autorizada o anulada) — excepción explícita a la regla general, para el caso
     * de una factura cargada por error (p. ej. al traer saldos iniciales) que el
     * usuario no quiere conservar. Reutiliza toda la reversión de anular() (ingresos,
     * asiento, inventario, consignación, casilleros IVA) antes de la eliminación
     * lógica; para nivel 1-2 el comportamiento es exactamente el de antes.
     */
    public function eliminar(int $id, int $idEmpresa, int $idUsuario, bool $esSuperAdmin = false): void
    {
        $cabecera = $this->repository->getPorId($id);
        if (!$cabecera || (int)$cabecera['id_empresa'] !== $idEmpresa) {
            throw new \Exception('Factura no encontrada.');
        }

        $estadoActual = $cabecera['estado'] ?? '';
        if ($estadoActual !== 'borrador' && !$esSuperAdmin) {
            throw new \Exception('Solo se pueden eliminar facturas en estado borrador.');
        }
        // Un borrador que el SRI ya recibió/autorizó no se borra: su secuencial ya está
        // ocupado allá con esa clave (ver SriDocumentoRules). El superadministrador
        // conserva el borrado forzado descrito más abajo.
        if ($estadoActual === 'borrador' && !$esSuperAdmin) {
            \App\Rules\SriDocumentoRules::validarEliminable('factura_venta', $id, 'la factura');
        }

        // Vale también para el superadministrador: eliminar revierte asiento,
        // inventario y cobros, y un período cerrado no admite ese movimiento.
        $this->validarPeriodoContable(
            $cabecera['fecha_emision'] ?? null,
            $idEmpresa,
            'No se puede eliminar la factura porque su período contable está cerrado.'
        );

        // También para el superadministrador: con una NC vigente, eliminar la factura
        // devolvería la mercadería otra vez (la NC ya devolvió su parte).
        $this->verificarSinNotasCredito($id, $idEmpresa, 'eliminar');

        // A propósito, sin verificación contra el SRI aquí (a diferencia de anular()):
        // el caso de uso es borrar del sistema un documento cargado por error/duplicado
        // (p. ej. ya gestionado en otro sistema, o saldos iniciales) sin intención de
        // anularlo realmente — el registro en el SRI, si existe, no se toca ni se ve
        // afectado por eliminar la copia local.
        $this->verificarFacturaLibre($id, $idEmpresa, $idUsuario);

        // Ingresos asociados: un borrador normal no tiene, pero el POS genera el Ingreso
        // (cobro de tesorería) en el acto aunque la factura quede en borrador. Al eliminarla
        // hay que revertirlo, igual que hace anular(); si no hay ninguno, no se hace nada.
        $ingresoRepo = new \App\repositories\modulos\IngresoRepository();
        $ingresosAsociados = $ingresoRepo->getIngresosActivosPorFactura($id, $idEmpresa);

        $db = Database::getConnection();
        $managedTransaction = !$db->inTransaction();
        if ($managedTransaction) $db->beginTransaction();

        try {
            // Anular por completo los ingresos asociados (ingreso + sus pagos + asiento),
            // aunque el cobro incluya otras facturas.
            if (!empty($ingresosAsociados)) {
                $ingresoService = new \App\Services\modulos\IngresoService(
                    $ingresoRepo,
                    new \App\Rules\modulos\IngresoRules(),
                    $this->logService
                );
                foreach ($ingresosAsociados as $ing) {
                    $ingresoService->anular((int)$ing['id_ingreso'], $idEmpresa, $idUsuario);
                }
            }

            // Anular el asiento contable de la factura si existe (mismo patrón que anular(),
            // línea ~870): un borrador no debería tener asiento activo tras el fix en crear(),
            // pero esto cierra el hueco para cualquier borrador que ya lo tenga (datos previos
            // al fix, o generado por otro flujo como la sincronización).
            $idAsiento = (int)($cabecera['id_asiento_contable'] ?? 0);
            if ($idAsiento > 0) {
                $asientoService = new \App\Services\modulos\AsientoContableService(
                    new \App\repositories\modulos\AsientoContableRepository(),
                    new \App\Rules\modulos\AsientoContableRules(),
                    $this->logService
                );
                try {
                    $asientoService->anular($idAsiento, $idEmpresa, $idUsuario);
                } catch (\Throwable $eA) {
                    if (stripos($eA->getMessage(), 'ya se encuentra anulado') === false) {
                        throw $eA;
                    }
                }
            }

            (new \App\repositories\modulos\CosteoVentaSeguimientoRepository())
                ->eliminar($idEmpresa, 'factura_venta', $id, $idUsuario);

            // Devengado de suscripciones (NIIF 15): igual que anular().
            \App\Services\modulos\SuscripcionDevengoService::crear()->anularDocumento($idEmpresa, $idUsuario, 'factura', $id);

            $this->repository->eliminarLogico($id, $idUsuario);

            // Revertir inventario si existiera algo (aunque en borrador no debería haber kardex, pero por
            // seguridad). permitirNegativo=true: el saldo realmente vuelve al inventario al eliminar, así
            // que no debe bloquearse por stock negativo preexistente en otro movimiento del mismo producto.
            $this->getInventarioService()->revertirMovimientosPorReferencia('factura_venta', $id, $idEmpresa, $idUsuario, true);

            // Si la factura provino de una consignación, deshacer el reingreso y liberar el saldo.
            $this->reversarConsignacionSiAplica($id, $idEmpresa, $idUsuario);
            // Si la factura se emitió desde una orden Car-Wash, la orden vuelve a descontar su inventario.
            OrdenCarWashService::reponerPorDocumentoAnulado('FACTURA', $id, $idEmpresa, $idUsuario);

            // Limpiar casilleros de declaración 104 (igual que anular()) — solo aplica si la
            // factura llegó a estar autorizada y a marcar algún casillero.
            $decIvaRepo = new \App\repositories\modulos\DeclaracionIvaRepository();
            $decIvaRepo->limpiarCasillerosDocumento($idEmpresa, 'facturas de venta', $id);

            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                $estadoActual !== 'borrador' ? 'ELIMINAR_FORZADO_SUPERADMIN' : 'ELIMINAR',
                'ventas_cabecera',
                $id,
                $cabecera,
                ['id_venta' => $id, 'eliminado' => true, 'estado_previo' => $estadoActual]
            );

            if ($managedTransaction) $db->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Restaura (des-elimina) una factura que se eliminó en BORRADOR, con su mismo número
     * (p. ej. NO AUTORIZADA por el SRI, o eliminada sin haberse enviado). La regla común a
     * todos los comprobantes electrónicos vive en App\Services\DocumentoSriRestauracionService
     * (estado, período, inventario, número ocupado, candado y auditoría); aquí solo se suma lo
     * propio de la factura: no se restaura si salió de Consignaciones o de Car-Wash (vínculos
     * que el borrado deshizo). Los cobros (Ingresos) que se anularon al eliminarla no vuelven.
     *
     * @param int|null $idUsuarioFiltro Sin acceso total (CLAUDE.md §6): solo las que creó él.
     * @return array{id:int, numero:string}
     */
    public function restaurar(int $id, int $idEmpresa, int $idUsuario, ?int $idUsuarioFiltro = null): array
    {
        return (new \App\Services\DocumentoSriRestauracionService(null, $this->logService))->restaurar(
            'factura_venta',
            $id,
            $idEmpresa,
            $idUsuario,
            function (int $id, int $idEmpresa, array $cab) use ($idUsuarioFiltro): ?string {
                if ($idUsuarioFiltro !== null && (int) $cab['created_by'] !== $idUsuarioFiltro) {
                    return 'solo puede restaurar las facturas que usted creó.';
                }
                return $this->repository->motivoNoRestaurable($id, $idEmpresa);
            }
        );
    }

    /**
     * ¿La solicitud $idAnulacionSri es de ESTA factura y el SRI ya la aceptó?
     * (estado enviada / anulada_sri en sri_anulaciones). Solo así se acepta anular en el
     * sistema mientras el webservice todavía la reporta AUTORIZADO.
     */
    private function anulacionSriAceptada(?int $idAnulacionSri, int $idEmpresa, int $idFactura, string $claveAcceso): bool
    {
        if (!$idAnulacionSri) {
            return false;
        }
        $sol = (new \App\repositories\modulos\SriAnulacionRepository())->getPorIdEmpresa($idAnulacionSri, $idEmpresa);
        return $sol !== null
            && $sol['modulo'] === 'factura_venta'
            && (int) $sol['id_documento'] === $idFactura
            && $sol['clave_acceso'] === $claveAcceso
            && in_array($sol['estado'], ['enviada', 'anulada_sri'], true);
    }

    /**
     * Reglas para anular la factura EN EL SRI desde el botón Anular, antes de abrir el portal:
     * las mismas de anular() que el SRI también exige (Consumidor Final y plazo del día 7, sin
     * excepción de superadministrador porque el SRI la rechazaría igual), sin notas de crédito
     * vigentes y con el período contable abierto (si no, el SRI la anularía y el sistema no
     * podría reflejarlo). Lanza \Exception con el motivo.
     */
    public function validarAnulableEnSri(array $cabecera, int $idEmpresa): void
    {
        $this->rules->validarReglasAnulacion($cabecera, false, null);
        $this->verificarSinNotasCredito((int) $cabecera['id'], $idEmpresa, 'anular');
        $this->validarPeriodoContable(
            $cabecera['fecha_emision'] ?? null,
            $idEmpresa,
            'No se puede anular la factura porque su período contable está cerrado.'
        );
    }

    /**
     * Rechaza anular/eliminar una factura con notas de crédito vigentes: la NC ya devolvió
     * su mercadería y revertir la factura la devolvería otra vez (stock inflado).
     */
    private function verificarSinNotasCredito(int $idFactura, int $idEmpresa, string $accion): void
    {
        $notas = $this->repository->getNotasCreditoVigentes($idFactura, $idEmpresa);
        if (empty($notas)) {
            return;
        }
        throw new \Exception("No se puede {$accion} la factura porque tiene notas de crédito vigentes: "
            . implode(', ', $notas) . ". Anule o elimine primero esas notas de crédito.");
    }

    /**
     * Reversión automática cuando la factura provino de una consignación:
     * deshace el reingreso de inventario y libera el saldo facturable. No hace
     * nada si la factura es normal (sin vínculo de consignación). Participa en la
     * transacción activa de anular/eliminar.
     */
    /**
     * Una factura generada desde Facturación de consignaciones nace con un reingreso de inventario
     * y un saldo consumido de la consignación iguales a sus líneas. Editar productos o cantidades
     * solo cambiaría la salida de la factura: el reingreso y el saldo quedaban como antes
     * (p. ej. 10 reingresadas y 6 vendidas → 4 de más en bodega). Por eso esas líneas deben
     * seguir TODAS, con el mismo producto y cantidad; sí se pueden AGREGAR líneas nuevas (un
     * servicio de envío, otro producto), que son venta normal de la factura y no tocan el
     * reingreso ni el saldo de la consignación. El resto (cliente, pagos, info adicional,
     * precios) también se puede editar.
     */
    private function verificarLineasFacturacionCv(int $idFactura, int $idEmpresa, array $detallesNuevos): void
    {
        $repoCv = new \App\repositories\modulos\ConsignacionFacturaRepository();
        $doc = $repoCv->getDocPorFactura($idFactura, $idEmpresa);
        if (!$doc) {
            return;
        }
        // Producto | cantidad de cada línea (la bodega de estas líneas la fija la consignación de
        // origen y ventas_cabecera no guarda bodega con qué completar las que quedaron sin ella).
        $firma = static function (array $lineas): array {
            $out = [];
            foreach ($lineas as $l) {
                if (empty($l['id_producto'])) continue;
                $out[] = (int) $l['id_producto'] . '|' . round((float) ($l['cantidad'] ?? 0), 6);
            }
            sort($out);
            return $out;
        };
        // ¿Están todas las líneas de $base en $lineas? Multiconjunto: dos líneas iguales en la base
        // exigen dos en $lineas; lo que sobre en $lineas son líneas agregadas.
        $contiene = static function (array $lineas, array $base): bool {
            $disp = array_count_values($lineas);
            foreach ($base as $f) {
                if (empty($disp[$f])) return false;
                $disp[$f]--;
            }
            return true;
        };
        // Base = las líneas del documento de consignación, así un ítem agregado se puede volver a
        // quitar. Si la factura guardada no las contiene (datos migrados del sistema anterior, donde
        // documento y factura no siempre cuadran), la base es la factura tal como está guardada.
        $actuales = $firma($this->repository->getDetalles($idFactura));
        $base = $firma($repoCv->getDetalles((int) $doc['id'], $idEmpresa));
        if (!$contiene($actuales, $base)) {
            $base = $actuales;
        }
        if (!$contiene($firma($detallesNuevos), $base)) {
            $num = trim((string) ($doc['establecimiento'] ?? '') . '-' . ($doc['punto_emision'] ?? '') . '-' . ($doc['secuencial'] ?? ''), '-');
            throw new \Exception("Esta factura se generó desde Facturación de consignaciones ({$num}): sus productos y cantidades de consignación no se pueden quitar ni cambiar (sí puede agregar ítems nuevos). Para corregirlos, elimine esta factura y vuelva a generarla desde ese documento.");
        }
    }

    private function reversarConsignacionSiAplica(int $idFactura, int $idEmpresa, int $idUsuario): void
    {
        $consFacturaService = new \App\Services\modulos\ConsignacionFacturaService(
            new \App\repositories\modulos\ConsignacionFacturaRepository(),
            new \App\Rules\modulos\ConsignacionFacturaRules(),
            $this->logService
        );
        $consFacturaService->reversarPorFactura($idFactura, $idEmpresa, $idUsuario);
    }

    public function obtenerAsientoSugerido(int $idEmpresa, array $invoiceData): array
    {
        $builder = new \App\Services\modulos\AsientoBuilderService();
        return $builder->generarAsientoSugerido($idEmpresa, 'ventas_factura', $invoiceData);
    }

    /**
     * «¿De dónde sale este valor?» de la pestaña Asiento contable: el asiento que el sistema
     * arma para la factura, con las líneas de la factura que forman cada valor. Solo lectura
     * (no guarda ni regenera nada). null si la factura no es de la empresa, o —sin acceso
     * total— si no la creó el usuario (§6, registros propios).
     *
     * @return array<int,array>|null líneas: id_cuenta_contable, cuenta_codigo, cuenta_nombre,
     *                               debe, haber, referencia_detalle, desglose[]
     */
    public function desgloseAsiento(int $idVenta, int $idEmpresa, ?int $idUsuarioFiltro = null): ?array
    {
        $venta = $this->repository->getPorId($idVenta);
        if (!$venta || (int) $venta['id_empresa'] !== $idEmpresa) {
            return null;
        }
        if ($idUsuarioFiltro !== null && (int) ($venta['created_by'] ?? 0) !== $idUsuarioFiltro) {
            return null;
        }
        $builder = new \App\Services\modulos\AsientoBuilderService();
        return AsientoBuilderService::lineasDesglosePublicas(
            $builder->desgloseVentaFactura($idEmpresa, $idVenta, (int) ($venta['id_cliente'] ?? 0))
        );
    }

    /**
     * ¿Se puede registrar A MANO el asiento de esta factura? Solo una factura AUTORIZADA (un
     * borrador todavía cambia y su asiento se regenera al guardarlo). El caso típico es un
     * comprobante emitido por otro sistema y registrado desde su XML que no cuadra consigo mismo
     * (p. ej. descuento global solo en la cabecera): el XML no se corrige, el asiento se arma aquí.
     * Anulada o con asiento ya enlazado los corta AsientoManualDocumentoService::motivoNoManual().
     */
    public function admiteAsientoManual(array $venta): bool
    {
        return strtolower(trim((string) ($venta['estado'] ?? ''))) === 'autorizado';
    }

    /**
     * Pestaña «Asiento contable» de una factura AUTORIZADA sin asiento: las líneas que arman las
     * reglas contables (las que sí pudo armar, si el asiento no cuadra) y si se puede registrar a
     * mano (ver AsientoManualDocumentoService). null si la factura no es de la empresa.
     */
    public function getAsientoSugeridoManual(int $idVenta, int $idEmpresa, bool $puedeRegistrar): ?array
    {
        $venta = $this->repository->getPorId($idVenta);
        if (!$venta || (int) $venta['id_empresa'] !== $idEmpresa) {
            return null;
        }
        $builder = new AsientoBuilderService();
        return (new AsientoManualDocumentoService($this->logService))->vistaPrevia(
            $venta,
            fn (): array => $builder->generarAsientoSugerido($idEmpresa, 'ventas_factura', [
                'id_venta'         => $idVenta,
                'id_empresa'       => $idEmpresa,
                'id_cliente'       => (int) ($venta['id_cliente'] ?? 0),
                '__vista_previa__' => true,
            ]),
            // El builder de ventas ya lanza el motivo (cuenta faltante o descuadre) al armarlo.
            static function (array $lineas): void {},
            $puedeRegistrar && $this->admiteAsientoManual($venta)
        );
    }

    /** Registra a mano el asiento de una factura autorizada sin asiento (pestaña «Asiento contable»). */
    public function registrarAsientoManual(int $idVenta, int $idEmpresa, int $idUsuario, array $detalles, bool $confirmarDescuadre): array
    {
        $venta = $this->repository->getPorId($idVenta);
        if (!$venta || (int) $venta['id_empresa'] !== $idEmpresa) {
            throw new \Exception('Factura no encontrada.');
        }
        if ((int) ($venta['id_asiento_contable'] ?? 0) <= 0 && !$this->admiteAsientoManual($venta)) {
            throw new \Exception('Solo se puede registrar a mano el asiento de una factura autorizada. '
                . 'Un borrador genera su asiento al guardarse.');
        }

        $numFactura = ($venta['establecimiento'] ?? '') . '-' . ($venta['punto_emision'] ?? '') . '-' . ($venta['secuencial'] ?? '');
        $idCliente  = (int) ($venta['id_cliente'] ?? 0);
        $cliente    = $idCliente > 0 ? (new \App\repositories\modulos\ClienteRepository())->findById($idCliente, $idEmpresa) : null;

        return (new AsientoManualDocumentoService($this->logService))->registrar(
            $venta,
            [
                'id'                   => null,
                'fecha_asiento'        => $venta['fecha_emision'] ?? date('Y-m-d'),
                'tipo_comprobante'     => 'ventas',
                'numero_comprobante'   => '',
                'concepto'             => 'Factura # ' . $numFactura . ' - Cliente: ' . ($cliente['nombre'] ?? 'Consumidor Final'),
                'estado'               => 'contabilizado',
                'modulo_origen'        => 'factura_venta',
                'id_referencia_origen' => $idVenta,
                'observaciones'        => $venta['observaciones'] ?? null,
            ],
            $detalles,
            $idCliente > 0 ? ['id_entidad' => $idCliente, 'tipo_entidad' => 'cliente'] : ['id_entidad' => null, 'tipo_entidad' => null],
            'Factura # ' . $numFactura,
            fn (int $idAsiento) => $this->repository->updateAsientoContable($idVenta, $idAsiento),
            $idEmpresa,
            $idUsuario,
            $confirmarDescuadre,
            ['accion' => 'Registrar Asiento Manual de Factura de Venta', 'tabla' => 'ventas_cabecera']
        );
    }

    public function procesarAsientoContablePorSincronizacion(int $idVenta): void
    {
        $cabecera = $this->repository->getPorId($idVenta);
        if (!$cabecera) return;
        $numFactura = ($cabecera['establecimiento'] ?? '') . '-' . ($cabecera['punto_emision'] ?? '') . '-' . ($cabecera['secuencial'] ?? '');
        $this->procesarAsientoContable($idVenta, $cabecera, $numFactura);
    }

    public function procesarAsientoContable(int $idVenta, array $data, string $numFactura): void
    {
        $idEmpresa = (int)$data['id_empresa'];
        $idUsuario = (int)$data['id_usuario'];

        // Interruptor por empresa (Configuración Contable → Módulos que contabilizan): apagado,
        // no se crea asiento a un documento que aún no lo tiene; el que ya lo tiene se mantiene al día.
        if (ContabilidadInterruptorService::crear()->omitirGeneracion($idEmpresa, 'facturas_venta', 'factura_venta', $idVenta)) {
            return;
        }
        // Asiento corregido o registrado a mano (pestaña «Asiento contable»): manda sobre el builder.
        // guardarAsiento() ya lo respeta, pero se corta ANTES de armar el sugerido: en una factura
        // registrada desde un XML que no cuadra consigo mismo (registrarAsientoManual) el builder
        // lanzaría el descuadre otra vez y la sincronización / Auditoría Contable la contarían como
        // pendiente aunque ya tiene su asiento. Mismo criterio que ComprasService.
        $asientoRepoVivo = new \App\repositories\modulos\AsientoContableRepository();
        $asientoVivo = (new \App\Services\modulos\AsientoContableService($asientoRepoVivo, new \App\Rules\modulos\AsientoContableRules(), $this->logService))
            ->getAsientoPorOrigen('factura_venta', $idVenta, $idEmpresa);
        if ($asientoVivo && $asientoRepoVivo->esEditadoManual((int) $asientoVivo['id'])) {
            $this->repository->updateAsientoContable($idVenta, (int) $asientoVivo['id']);
            return;
        }

        $fechaEmision = $data['fecha_emision'] ?? date('Y-m-d');

        $clienteRepo = new \App\repositories\modulos\ClienteRepository();
        $cliente = $clienteRepo->findById((int)$data['id_cliente'], $idEmpresa);
        $clienteNombre = $cliente['nombre'] ?? 'Consumidor Final';

        // Siempre regenerar el asiento desde el builder usando los valores actuales de la factura.
        // El asiento manual del frontend se ignora: para borradores siempre se recalcula,
        // y para autorizados este mÃ©todo nunca se llama (ver guardarAjax).
        $data['id_venta'] = $idVenta;
        $detallesSugeridos = $this->obtenerAsientoSugerido($idEmpresa, $data);

        $detalles = [];
        foreach ($detallesSugeridos as $det) {
            $detalles[] = [
                'id_cuenta_contable'   => $det['id_cuenta_contable'],
                'debe'                 => $det['debe'],
                'haber'                => $det['haber'],
                'referencia_detalle'   => $det['referencia_detalle'] ?: "Factura # $numFactura",
                'documento_referencia' => "Factura # $numFactura",
                'id_entidad'           => (int)$data['id_cliente'],
                'tipo_entidad'         => 'cliente',
            ];
        }

        if (empty($detalles)) {
            return;
        }

        $asientoRepo = new \App\repositories\modulos\AsientoContableRepository();
        $asientoRules = new \App\Rules\modulos\AsientoContableRules();
        $asientoService = new \App\Services\modulos\AsientoContableService($asientoRepo, $asientoRules, $this->logService);

        $asientoPrevio = $asientoService->getAsientoPorOrigen('factura_venta', $idVenta, $idEmpresa);
        $idAsiento = $asientoPrevio ? (int)$asientoPrevio['id'] : 0;

        $cabeceraData = [
            'id'               => $idAsiento > 0 ? $idAsiento : null,
            'fecha_asiento'    => $fechaEmision,
            'tipo_comprobante' => 'ventas',
            // Para UPDATE el numero_comprobante no se modifica (no estÃ¡ en updateCabecera).
            // Para INSERT nuevo (idAsiento == 0) se deja vacÃ­o para que guardarAsiento
            // auto-genere un nÃºmero Ãºnico con el prefijo VE-, evitando duplicados cuando
            // el asiento anterior fue anulado y tenÃ­a el mismo "VF-<factura>".
            'numero_comprobante' => '',
            'concepto'         => "Factura # " . $numFactura . " - Cliente: " . $clienteNombre,
            'estado'           => 'contabilizado',
            'modulo_origen'    => 'factura_venta',
            'id_referencia_origen' => $idVenta,
            'observaciones'    => $data['observaciones'] ?? null,
        ];

        $idAsientoGenerado = $asientoService->guardarAsiento($cabeceraData, $detalles, $idEmpresa, $idUsuario);
        $this->repository->updateAsientoContable($idVenta, $idAsientoGenerado);
    }

    public function sincronizarCasilleros(int $idVenta, array $data = null): void
    {
        $idEmpresa = $data ? (int)$data['id_empresa'] : 0;
        
        if (!$data) {
            $cabecera = $this->repository->getPorId($idVenta);
            if (!$cabecera) return;
            $idEmpresa = (int)$cabecera['id_empresa'];
            $data = $cabecera;
            
            // Get details and taxes if we fetched from DB
            $data['detalles'] = $this->repository->getDetalles($idVenta);
            foreach ($data['detalles'] as &$d) {
                $d['impuestos'] = $this->repository->getImpuestosDetalle((int)$d['id']);
            }
            unset($d);
        }

        $fechaEmision = $data['fecha_emision'] ?? date('Y-m-d');
        
        $decIvaRepo = new \App\repositories\modulos\DeclaracionIvaRepository();
        $decIvaRepo->limpiarCasillerosDocumento($idEmpresa, 'facturas de venta', $idVenta);

        // Obtener configuración de casilleros de la empresa
        $configDec = $decIvaRepo->getConfigCasilleros($idEmpresa);
        if (!$configDec || !isset($configDec['factura_venta'])) return;
        $confFV = $configDec['factura_venta'];

        $tarifaMap = $decIvaRepo->getMapaTarifasIva();
        $detalles = $data['detalles'] ?? [];

        foreach ($detalles as $det) {
            $desc = !empty($det['producto_nombre']) ? $det['producto_nombre'] : (!empty($det['descripcion']) ? $det['descripcion'] : 'Sin concepto');
            // 240 y no 255: al concepto se le concatena " (Base)" / " (IVA)" justo abajo,
            // así que cortar en el largo de la columna dejaba 262 caracteres y el INSERT
            // moría con SQLSTATE[22001] donde `concepto` es varchar(255). mb_substr, además,
            // para no partir una tilde a la mitad (substr corta bytes, no caracteres).
            $concepto = mb_substr(trim($desc), 0, 240);
            $impuestos = $det['impuestos'] ?? [];
            foreach ($impuestos as $imp) {
                // Solo IVA (codigo_impuesto = 2)
                if ((int)$imp['codigo_impuesto'] !== 2) continue;

                $codigoPorcentaje = (string)($imp['codigo_porcentaje'] ?? '');
                $tarifaKey = $tarifaMap[$codigoPorcentaje] ?? '';
                if (!$tarifaKey || !isset($confFV[$tarifaKey])) continue;

                $c = $confFV[$tarifaKey];
                $bruto = $c['bruto'] ?? '';
                $neto = $c['neto'] ?? '';
                $impC = $c['impuesto'] ?? '';

                $base = (float)($imp['base_imponible'] ?? 0);
                $valorImp = (float)($imp['valor'] ?? 0);

                if ($bruto !== '' && $base > 0) {
                    $decIvaRepo->insertarCasilleroDeclaracion([
                        'id_empresa' => $idEmpresa, 'origen' => 'facturas de venta', 'id_origen' => $idVenta,
                        'fecha' => $fechaEmision, 'casillero' => $bruto, 'valor' => $base, 'concepto' => $concepto . ' (Base)'
                    ]);
                }
                if ($neto !== '' && $base > 0) {
                    $decIvaRepo->insertarCasilleroDeclaracion([
                        'id_empresa' => $idEmpresa, 'origen' => 'facturas de venta', 'id_origen' => $idVenta,
                        'fecha' => $fechaEmision, 'casillero' => $neto, 'valor' => $base, 'concepto' => $concepto . ' (Base)'
                    ]);
                }
                if ($impC !== '' && $valorImp > 0) {
                    $decIvaRepo->insertarCasilleroDeclaracion([
                        'id_empresa' => $idEmpresa, 'origen' => 'facturas de venta', 'id_origen' => $idVenta,
                        'fecha' => $fechaEmision, 'casillero' => $impC, 'valor' => $valorImp, 'concepto' => $concepto . ' (IVA)'
                    ]);
                }
            }
        }
    }
}
