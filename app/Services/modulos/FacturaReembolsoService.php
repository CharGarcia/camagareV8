<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\FacturaReembolsoRepository;
use App\Rules\modulos\FacturaReembolsoRules;
use App\Services\LogSistemaService;
use App\Services\ClaveAccesoService;
use App\core\Database;
use Exception;

class FacturaReembolsoService
{
    use \App\Traits\PeriodoContableTrait;

    private FacturaReembolsoRepository $repository;
    private FacturaReembolsoRules $rules;
    private LogSistemaService $logService;

    public function __construct(FacturaReembolsoRepository $repository, FacturaReembolsoRules $rules, LogSistemaService $logService)
    {
        $this->repository = $repository;
        $this->rules      = $rules;
        $this->logService = $logService;
    }

    /**
     * Suma la base imponible y el impuesto de todos los terceros: son los 3
     * campos agregados obligatorios en infoFactura cuando codDocReembolso=41
     * (Ficha Técnica SRI): totalComprobantesReembolso = base + impuesto.
     */
    private function calcularTotalesReembolso(array $terceros): array
    {
        $base = 0.0;
        $impuesto = 0.0;
        foreach ($terceros as $t) {
            foreach ($t['impuestos'] ?? [] as $imp) {
                $base     += (float) ($imp['base_imponible'] ?? 0);
                $impuesto += (float) ($imp['valor'] ?? 0);
            }
        }
        $base     = round($base, 2);
        $impuesto = round($impuesto, 2);

        return [
            'total_base_imponible_reembolso' => $base,
            'total_impuesto_reembolso'       => $impuesto,
            'total_comprobantes_reembolso'   => round($base + $impuesto, 2),
        ];
    }

    private function validarSecuencial(array $data, ?int $excluirId = null): void
    {
        if ($this->repository->existeSecuencial(
            (int) $data['id_empresa'],
            (int) $data['id_establecimiento'],
            (int) $data['id_punto_emision'],
            (string) $data['secuencial'],
            $excluirId
        )) {
            throw new Exception(\App\Services\SecuencialService::mensajeRepetido((int) $data['id_punto_emision'], (int) $data['id_empresa'], 'Facturas de reembolso', (string) $data['secuencial'], $data['fecha_emision'] ?? null, $excluirId !== null));
        }
    }

    public function crear(array $data): int
    {
        $this->rules->validar($data);
        $this->validarSecuencial($data);

        $this->validarPeriodoContable(
            $data["fecha_emision"] ?? null,
            (int) ($data["id_empresa"] ?? 0),
            "No se puede emitir la factura de reembolso porque el período contable de esa fecha está cerrado."
        );

        $totales = $this->calcularTotalesReembolso($data['terceros']);
        $data    = array_merge($data, $totales);

        $empresaConfig = $data['empresa_config'] ?? [];
        $data['tipo_ambiente'] = (string) ($empresaConfig['tipo_ambiente'] ?? '1');
        $data['tipo_emision']  = (string) ($empresaConfig['tipo_emision']  ?? '1');

        // codDoc SRI sigue siendo Factura ('01'): el 41 es solo la clasificación
        // ATS de codDocReembolso, no un tipo de comprobante distinto.
        $data['clave_acceso'] = ClaveAccesoService::generar(
            (string) ($data['fecha_emision']   ?? ''),
            ClaveAccesoService::FACTURA_VENTA,
            (string) ($empresaConfig['ruc']    ?? ''),
            $data['tipo_ambiente'],
            (string) ($data['establecimiento'] ?? ''),
            (string) ($data['punto_emision']   ?? ''),
            (string) ($data['secuencial']      ?? ''),
            $data['tipo_emision']
        );

        $db = Database::getConnection();
        $db->beginTransaction();

        try {
            $idEmpresa = (int) $data['id_empresa'];
            $idUsuario = (int) $data['id_usuario'];

            $idFR = $this->repository->insertCabecera($data);

            $this->guardarDetalles($idFR, $data['detalles']);
            $this->guardarTerceros($idFR, $data['terceros']);

            foreach ($data['pagos'] ?? [] as $p) {
                $this->repository->insertPago([
                    'id_factura_reembolso' => $idFR,
                    'forma_pago'           => $p['forma_pago'],
                    'total'                => $p['total'],
                    'plazo'                => $p['plazo'] ?? 0,
                    'unidad_tiempo'        => $p['unidad_tiempo'] ?? 'dias',
                ]);
            }

            $infoAdicional = is_array($data['info_adicional'] ?? null) ? $data['info_adicional'] : [];
            $infoAdicional = \App\Helpers\SriProveedorHelper::conRucProveedor($infoAdicional);
            foreach ($infoAdicional as $ia) {
                $this->repository->insertInfoAdicional([
                    'id_factura_reembolso' => $idFR,
                    'nombre'               => $ia['nombre'] ?? '',
                    'valor'                => $ia['valor']  ?? '',
                ]);
            }

            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'CREAR',
                'factura_reembolso_cabecera',
                $idFR,
                null,
                ['id_factura_reembolso' => $idFR, 'total' => $data['importe_total'] ?? 0]
            );

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        $this->generarYGuardarXml($idFR, $data['empresa_config'] ?? []);

        return $idFR;
    }

    public function actualizar(int $id, array $data): int
    {
        $original = $this->repository->getPorId($id);
        if (!$original || (int) ($original['id_empresa'] ?? 0) !== (int) $data['id_empresa']) {
            throw new Exception('Factura de reembolso no encontrada.');
        }
        if (($original['estado'] ?? '') !== 'borrador') {
            throw new Exception('Solo se pueden modificar facturas de reembolso en estado borrador.');
        }

        $this->validarPeriodoContableAlModificar(
            $original["fecha_emision"] ?? null,
            $data["fecha_emision"] ?? null,
            (int) $data["id_empresa"],
            "la factura de reembolso"
        );

        $this->rules->validar($data);
        $this->validarSecuencial($data, $id);

        $totales = $this->calcularTotalesReembolso($data['terceros']);
        $data    = array_merge($data, $totales);

        $empresaConfig = $data['empresa_config'] ?? [];
        $data['tipo_ambiente'] = (string) ($empresaConfig['tipo_ambiente'] ?? '1');

        $codigoNumerico = ClaveAccesoService::extraerCodigoNumerico($original['clave_acceso'] ?? '');
        $data['clave_acceso'] = ClaveAccesoService::generar(
            (string) ($data['fecha_emision']  ?? ''),
            ClaveAccesoService::FACTURA_VENTA,
            (string) ($empresaConfig['ruc']   ?? ''),
            $data['tipo_ambiente'],
            (string) ($data['establecimiento'] ?? ''),
            (string) ($data['punto_emision']   ?? ''),
            (string) ($data['secuencial']      ?? ''),
            (string) ($empresaConfig['tipo_emision'] ?? '1'),
            $codigoNumerico
        );

        $db = Database::getConnection();
        $db->beginTransaction();

        try {
            $idEmpresa = (int) $data['id_empresa'];
            $idUsuario = (int) $data['id_usuario'];

            $this->repository->updateCabecera($id, $data);

            $this->repository->deleteDetalles($id);
            $this->guardarDetalles($id, $data['detalles']);

            $this->repository->deleteTerceros($id);
            $this->guardarTerceros($id, $data['terceros']);

            $this->repository->deletePagos($id);
            foreach ($data['pagos'] ?? [] as $p) {
                $this->repository->insertPago([
                    'id_factura_reembolso' => $id,
                    'forma_pago'           => $p['forma_pago'],
                    'total'                => $p['total'],
                    'plazo'                => $p['plazo'] ?? 0,
                    'unidad_tiempo'        => $p['unidad_tiempo'] ?? 'dias',
                ]);
            }

            $this->repository->deleteInfoAdicional($id);
            $infoAdicional = is_array($data['info_adicional'] ?? null) ? $data['info_adicional'] : [];
            $infoAdicional = \App\Helpers\SriProveedorHelper::conRucProveedor($infoAdicional);
            foreach ($infoAdicional as $ia) {
                $this->repository->insertInfoAdicional([
                    'id_factura_reembolso' => $id,
                    'nombre'               => $ia['nombre'] ?? '',
                    'valor'                => $ia['valor']  ?? '',
                ]);
            }

            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'MODIFICAR',
                'factura_reembolso_cabecera',
                $id,
                $original,
                ['id_factura_reembolso' => $id, 'total' => $data['importe_total'] ?? 0]
            );

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        $this->generarYGuardarXml($id, $data['empresa_config'] ?? []);

        return $id;
    }

    private function guardarDetalles(int $idFR, array $detalles): void
    {
        foreach ($detalles as $d) {
            $idDetalle = $this->repository->insertDetalle([
                'id_factura_reembolso'      => $idFR,
                'descripcion'                => $d['descripcion'],
                'cantidad'                   => $d['cantidad'],
                'precio_unitario'            => $d['precio_unitario'],
                'descuento'                  => $d['descuento'] ?? 0,
                'precio_total_sin_impuesto'  => $d['precio_total_sin_impuesto'],
                'es_reembolso'               => $d['es_reembolso'] ?? true,
            ]);
            foreach ($d['impuestos'] ?? [] as $imp) {
                $this->repository->insertImpuestoDetalle([
                    'id_factura_reembolso_detalle' => $idDetalle,
                    'codigo_impuesto'               => $imp['codigo_impuesto'],
                    'codigo_porcentaje'              => $imp['codigo_porcentaje'],
                    'tarifa'                         => $imp['tarifa'],
                    'base_imponible'                 => $imp['base_imponible'],
                    'valor'                          => $imp['valor'],
                ]);
            }
        }
    }

    private function guardarTerceros(int $idFR, array $terceros): void
    {
        foreach ($terceros as $orden => $t) {
            $baseTotal = 0.0;
            $impuestoTotal = 0.0;
            foreach ($t['impuestos'] ?? [] as $imp) {
                $baseTotal     += (float) ($imp['base_imponible'] ?? 0);
                $impuestoTotal += (float) ($imp['valor'] ?? 0);
            }

            $idTercero = $this->repository->insertTercero([
                'id_factura_reembolso'                     => $idFR,
                'id_compra'                                 => $t['id_compra'] ?? null,
                'orden'                                      => $orden,
                'tipo_identificacion_proveedor_reembolso'    => $t['tipo_identificacion_proveedor_reembolso'],
                'identificacion_proveedor_reembolso'         => $t['identificacion_proveedor_reembolso'],
                'razon_social_proveedor_reembolso'           => $t['razon_social_proveedor_reembolso'] ?? null,
                'cod_pais_pago_proveedor_reembolso'          => $t['cod_pais_pago_proveedor_reembolso'] ?? null,
                'tipo_proveedor_reembolso'                   => $t['tipo_proveedor_reembolso'],
                'cod_doc_reembolso'                          => $t['cod_doc_reembolso'] ?? '01',
                'estab_doc_reembolso'                        => $t['estab_doc_reembolso'],
                'pto_emi_doc_reembolso'                      => $t['pto_emi_doc_reembolso'],
                'secuencial_doc_reembolso'                   => $t['secuencial_doc_reembolso'],
                'fecha_emision_doc_reembolso'                => $t['fecha_emision_doc_reembolso'],
                'numero_autorizacion_doc_reemb'              => $t['numero_autorizacion_doc_reemb'],
                'base_imponible_total'                       => round($baseTotal, 2),
                'impuesto_total'                              => round($impuestoTotal, 2),
            ]);

            foreach ($t['impuestos'] ?? [] as $imp) {
                $this->repository->insertImpuestoTercero([
                    'id_factura_reembolso_tercero' => $idTercero,
                    'codigo_impuesto'                => $imp['codigo_impuesto'],
                    'codigo_porcentaje'               => $imp['codigo_porcentaje'],
                    'tarifa'                          => $imp['tarifa'],
                    'base_imponible'                  => $imp['base_imponible'],
                    'valor'                           => $imp['valor'],
                ]);
            }
        }
    }

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        $res = $this->repository->getPorId($id);
        if (!$res || (int) $res['id_empresa'] !== $idEmpresa) return null;

        $res['detalles'] = $this->repository->getDetalles($id);
        foreach ($res['detalles'] as &$d) {
            $d['impuestos'] = $this->repository->getImpuestosDetalle((int) $d['id']);
        }
        unset($d);

        $res['terceros'] = $this->repository->getTerceros($id);
        foreach ($res['terceros'] as &$t) {
            $t['impuestos'] = $this->repository->getImpuestosTercero((int) $t['id']);
        }
        unset($t);

        $res['pagos']          = $this->repository->getPagos($id);
        $res['info_adicional'] = $this->repository->getInfoAdicional($id);

        // Cobros registrados en Ingresos y saldo pendiente (total − cobros).
        $res['cobros']         = $this->repository->getCobros($id, $idEmpresa);
        $res['total_cobrado']  = round(array_sum(array_map(static fn($c) => (float) $c['monto_cobrado'], $res['cobros'])), 2);
        $res['saldo_pendiente'] = round((float) ($res['importe_total'] ?? 0) - $res['total_cobrado'], 2);

        return $res;
    }

    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $db = Database::getConnection();
        $db->beginTransaction();

        try {
            $fr = $this->repository->getPorId($id);
            if (!$fr || (int) $fr['id_empresa'] !== $idEmpresa) {
                throw new Exception('Factura de reembolso no encontrada.');
            }
            if (($fr['estado'] ?? '') !== 'borrador') {
                throw new Exception('Solo se pueden eliminar facturas de reembolso en estado borrador.');
            }
            // Un borrador que el SRI ya recibió/autorizó no se borra: su secuencial ya
            // está ocupado allá con esa clave (ver SriDocumentoRules).
            \App\Rules\SriDocumentoRules::validarEliminable('factura_reembolso', $id, 'la factura de reembolso');

            $this->validarPeriodoContable(
                $fr['fecha_emision'] ?? null,
                $idEmpresa,
                'No se puede eliminar la factura de reembolso porque su período contable está cerrado.'
            );

            $this->repository->eliminarLogico($id, $idUsuario);

            $this->logService->registrar($idUsuario, $idEmpresa, 'ELIMINAR', 'factura_reembolso_cabecera', $id, $fr, null);

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Restaura (des-elimina) una factura de reembolso que se eliminó en BORRADOR, con su mismo
     * número (p. ej. NO AUTORIZADA por el SRI, o eliminada sin haberse enviado). La regla común
     * vive en App\Services\DocumentoSriRestauracionService (estado, período, número ocupado,
     * candado y auditoría). eliminar() solo marca la cabecera (no anula cobros, asiento ni
     * inventario), así que no hay vínculo propio que impida restaurarla.
     *
     * @return array{id:int, numero:string}
     */
    public function restaurar(int $id, int $idEmpresa, int $idUsuario): array
    {
        return (new \App\Services\DocumentoSriRestauracionService(null, $this->logService))
            ->restaurar('factura_reembolso', $id, $idEmpresa, $idUsuario);
    }

    /**
     * Reglas antes de pedir la anulación en el SRI (adaptador FacturaReembolsoAnulable):
     * no anulada, dentro del plazo del SRI, sin cobros vigentes y con el período abierto.
     * Son las mismas que luego exige anular(): si fallaran después, el SRI ya la habría anulado.
     */
    public function validarAnulableEnSri(array $fr, int $idEmpresa): void
    {
        \App\Services\Sri\Anulacion\GuardiaAnulacionSri::validarPlazo($fr, $idEmpresa, 'la factura de reembolso', 'La factura de reembolso');
        $this->validarSinCobros((int) $fr['id'], $idEmpresa);
        $this->validarPeriodoContable($fr['fecha_emision'] ?? null, $idEmpresa,
            'No se puede anular la factura de reembolso porque su período contable está cerrado.');
    }

    /** Con cobros vigentes, anularla dejaría esos ingresos cobrando un documento anulado. */
    private function validarSinCobros(int $id, int $idEmpresa): void
    {
        $cobros = $this->repository->getCobros($id, $idEmpresa);
        if (!empty($cobros)) {
            $numeros = implode(', ', array_map(static fn($c) => (string) ($c['numero_ingreso'] ?: ('#' . $c['id_ingreso'])), $cobros));
            throw new Exception(
                "No se puede anular la factura de reembolso porque tiene cobros registrados en Ingresos ({$numeros}). "
                . 'Anule primero esos ingresos.'
            );
        }
    }

    /**
     * @param int|null $idAnulacionSri solicitud de anulación que el SRI aceptó (SriAnulacionService):
     *        permite anular aunque el webservice todavía la reporte autorizada.
     */
    public function anular(int $id, int $idEmpresa, int $idUsuario, ?int $idAnulacionSri = null): void
    {
        // Mientras el SRI la reporte AUTORIZADA no se anula aquí (consulta externa, fuera de la transacción).
        $previa = $this->repository->getPorId($id);
        if ($previa && (int) $previa['id_empresa'] === $idEmpresa) {
            \App\Services\Sri\Anulacion\GuardiaAnulacionSri::exigirNoAutorizada(
                $previa, 'factura_reembolso', $id, $idEmpresa, $idAnulacionSri, 'la factura de reembolso');
        }

        $db = Database::getConnection();
        $db->beginTransaction();

        try {
            $fr = $this->repository->getPorId($id);
            if (!$fr || (int) $fr['id_empresa'] !== $idEmpresa) {
                throw new Exception('Factura de reembolso no encontrada.');
            }
            if (($fr['estado'] ?? '') === 'anulado') {
                throw new Exception('La factura de reembolso ya está anulada.');
            }

            // Con cobros vigentes, anularla dejaría esos ingresos cobrando un documento anulado
            // (y su asiento acreditando una cuenta por cobrar que ya no existe).
            $this->validarSinCobros($id, $idEmpresa);

            // Anular revierte su asiento: no puede tocar un período ya cerrado.
            $this->validarPeriodoContable(
                $fr['fecha_emision'] ?? null,
                $idEmpresa,
                'No se puede anular la factura de reembolso porque su período contable está cerrado.'
            );

            $idAsiento = (int) ($fr['id_asiento_contable'] ?? 0);
            if ($idAsiento > 0) {
                $asientoService = new AsientoContableService(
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

            $this->repository->updateEstado($id, 'anulado');

            $this->logService->registrar($idUsuario, $idEmpresa, 'ANULAR', 'factura_reembolso_cabecera', $id, $fr, ['estado' => 'anulado']);

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Arma y persiste el asiento contable de "cuenta puente" tras la
     * autorización SRI (se llama desde SriEnvioService::enviarFacturaReembolso,
     * no al guardar el borrador).
     */
    /**
     * Generación por sincronización (automática al abrir el módulo o manual desde Asientos
     * Contables): el documento ya está autorizado y le falta el asiento.
     */
    public function procesarAsientoContablePorSincronizacion(int $idFacturaReembolso): void
    {
        $fr = $this->repository->getPorId($idFacturaReembolso);
        if (!$fr || ($fr['estado'] ?? '') !== 'autorizado') {
            return;
        }
        $fr['id_usuario'] = (int) ($_SESSION['id_usuario'] ?? $fr['created_by'] ?? 0);
        $this->procesarAsientoContable($idFacturaReembolso, $fr);
    }

    public function procesarAsientoContable(int $idFacturaReembolso, array $data): void
    {
        $idEmpresa = (int) ($data['id_empresa'] ?? 0);

        // Interruptor por empresa (Configuración Contable → Módulos que contabilizan).
        if (ContabilidadInterruptorService::crear()->omitirGeneracion($idEmpresa, 'factura_reembolso', 'factura_reembolso', $idFacturaReembolso)) {
            return;
        }
        $idUsuario = (int) ($data['id_usuario'] ?? $_SESSION['id_usuario'] ?? 0);
        $fecha = $data['fecha_emision'] ?? date('Y-m-d');
        $numero = ($data['establecimiento'] ?? '') . '-' . ($data['punto_emision'] ?? '') . '-' . ($data['secuencial'] ?? '');
        $clienteNombre = $data['cliente_nombre'] ?? 'Cliente';

        $builder = new AsientoBuilderService();
        $detallesSugeridos = $builder->generarAsientoFacturaReembolso($idEmpresa, $idFacturaReembolso);
        if (empty($detallesSugeridos)) {
            return;
        }

        $detalles = [];
        foreach ($detallesSugeridos as $det) {
            $detalles[] = [
                'id_cuenta_contable'   => $det['id_cuenta_contable'],
                'debe'                 => $det['debe'],
                'haber'                => $det['haber'],
                'referencia_detalle'   => $det['referencia_detalle'] ?: "Factura de reembolso # $numero",
                'documento_referencia' => "Factura de reembolso # $numero",
                'id_entidad'           => (int) ($data['id_cliente'] ?? 0),
                'tipo_entidad'         => 'cliente',
            ];
        }

        $asientoRepo    = new \App\repositories\modulos\AsientoContableRepository();
        $asientoRules   = new \App\Rules\modulos\AsientoContableRules();
        $asientoService = new AsientoContableService($asientoRepo, $asientoRules, $this->logService);

        $asientoPrevio = $asientoService->getAsientoPorOrigen('factura_reembolso', $idFacturaReembolso, $idEmpresa);
        $idAsiento = $asientoPrevio ? (int) $asientoPrevio['id'] : 0;

        $cabeceraData = [
            'id'                   => $idAsiento > 0 ? $idAsiento : null,
            'fecha_asiento'        => $fecha,
            'tipo_comprobante'     => 'ventas',
            'numero_comprobante'   => '',
            'concepto'             => 'Factura de reembolso # ' . $numero . ' - Cliente: ' . $clienteNombre,
            'estado'               => 'contabilizado',
            'modulo_origen'        => 'factura_reembolso',
            'id_referencia_origen' => $idFacturaReembolso,
            'observaciones'        => $data['observaciones'] ?? null,
        ];

        $idAsientoGenerado = $asientoService->guardarAsiento($cabeceraData, $detalles, $idEmpresa, $idUsuario);
        $this->repository->updateAsientoContable($idFacturaReembolso, $idAsientoGenerado);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ASIENTO MANUAL DE UNA FACTURA AUTORIZADA QUE NO SE PUDO CONTABILIZAR
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * ¿Se puede registrar a mano el asiento de esta factura de reembolso? El asiento automático
     * se genera al autorizar en el SRI; si falló (cuenta puente sin configurar, descuadre, etc.)
     * el documento autorizado ya no se puede corregir, así que la pestaña deja armarlo a mano
     * (mismo criterio que ComprasService::evaluarAsientoManual):
     *  - está autorizada (un borrador todavía no lleva asiento; una anulada, ninguno);
     *  - todavía no tiene asiento;
     *  - el módulo contabiliza en la empresa (Configuración Contable → Módulos que contabilizan).
     *
     * Devuelve también las líneas que el sistema sí pudo armar (las que no resolvieron cuenta
     * llegan con id_cuenta_contable = 0 para que el usuario la elija) y el motivo.
     *
     * @return array{permitido: bool, motivo: string, detalles?: array, diferencia?: float}
     */
    public function evaluarAsientoManual(array $fr, int $idEmpresa): array
    {
        $idFR = (int) ($fr['id'] ?? 0);
        $no = fn(string $motivo) => ['permitido' => false, 'motivo' => $motivo];

        if (($fr['estado'] ?? '') !== 'autorizado') {
            return $no('El asiento contable se genera cuando el SRI autoriza la factura de reembolso.');
        }
        if ((int) ($fr['id_asiento_contable'] ?? 0) > 0) {
            return $no('La factura de reembolso ya tiene asiento contable: corríjalo desde la pestaña Asiento contable.');
        }
        if (!ContabilidadInterruptorService::crear()->contabiliza($idEmpresa, 'factura_reembolso')) {
            return $no('Las facturas de reembolso no se contabilizan en esta empresa (Configuración Contable → Módulos que contabilizan).');
        }

        $detalles = [];
        $motivo = 'El asiento no se generó al autorizar la factura.';
        try {
            $detalles = (new AsientoBuilderService())->generarAsientoFacturaReembolso($idEmpresa, $idFR);
        } catch (AsientoDescuadreDocumentoException $e) {
            $detalles = $e->getDetalles();
            $motivo = $e->getMessage();
        } catch (\Throwable $e) {
            $motivo = $e->getMessage();
        }
        // Una línea sin cuenta es la causa más común (la cuenta puente no tiene respaldo): se
        // nombra primero, que es lo que el usuario tiene que completar.
        $sinCuenta = array_filter($detalles, fn($d) => (int) ($d['id_cuenta_contable'] ?? 0) <= 0);
        if ($sinCuenta) {
            $faltan = implode(', ', array_unique(array_map(fn($d) => (string) ($d['referencia_detalle'] ?? ''), $sinCuenta)));
            $motivo = "Falta la cuenta contable de: {$faltan}. Elíjala aquí o configúrela en Configuración contable, concepto «Factura de Reembolso».";
        }

        $diferencia = round(
            array_sum(array_map(fn($d) => (float) ($d['debe'] ?? 0), $detalles))
            - array_sum(array_map(fn($d) => (float) ($d['haber'] ?? 0), $detalles)),
            2
        );

        return ['permitido' => true, 'motivo' => $motivo, 'detalles' => $detalles, 'diferencia' => $diferencia];
    }

    /**
     * Registra a mano el asiento de una factura de reembolso autorizada que no se pudo
     * contabilizar (ver evaluarAsientoManual). Queda con modulo_origen 'factura_reembolso',
     * enlazado al documento (id_asiento_contable) y marcado como editado a mano (las
     * regeneraciones automáticas lo respetan).
     *
     * Un guardado = un registro (§8): bajo el candado del documento se vuelve a mirar si ya tiene
     * asiento; un doble clic o un reintento tras perderse la respuesta devuelve el existente.
     *
     * @param array $detalles líneas {id_cuenta_contable, debe, haber, referencia_detalle}
     * @return array{ok: bool, id?: int, ya_existia?: bool, requiere_confirmacion?: bool, mensaje?: string}
     */
    public function registrarAsientoManual(int $idFR, int $idEmpresa, int $idUsuario, array $detalles, bool $confirmarDescuadre): array
    {
        $fr = $this->repository->getPorId($idFR);
        if (!$fr || (int) ($fr['id_empresa'] ?? 0) !== $idEmpresa) {
            throw new Exception('Factura de reembolso no encontrada.');
        }

        // Reintento de un guardado que sí llegó: devuelve el asiento que ya tiene, sin error.
        $idAsientoActual = (int) ($fr['id_asiento_contable'] ?? 0);
        if ($idAsientoActual > 0) {
            return ['ok' => true, 'id' => $idAsientoActual, 'ya_existia' => true];
        }

        $evaluacion = $this->evaluarAsientoManual($fr, $idEmpresa);
        if (!$evaluacion['permitido']) {
            throw new Exception($evaluacion['motivo']);
        }

        $this->validarPeriodoContable(
            $fr['fecha_emision'] ?? null,
            $idEmpresa,
            'No se puede registrar el asiento porque el período contable de la factura de reembolso está cerrado.'
        );

        $numero = ($fr['establecimiento'] ?? '') . '-' . ($fr['punto_emision'] ?? '') . '-' . ($fr['secuencial'] ?? '');
        $lineas = $this->normalizarLineasAsientoManual($detalles, $numero, (int) ($fr['id_cliente'] ?? 0));

        $cabeceraData = [
            'id'                   => null,
            'fecha_asiento'        => $fr['fecha_emision'] ?? date('Y-m-d'),
            'tipo_comprobante'     => 'ventas',
            'numero_comprobante'   => '',
            'concepto'             => 'Factura de reembolso # ' . $numero . ' - Cliente: ' . ($fr['cliente_nombre'] ?? 'Cliente'),
            'estado'               => 'contabilizado',
            'modulo_origen'        => 'factura_reembolso',
            'id_referencia_origen' => $idFR,
            'observaciones'        => $fr['observaciones'] ?? null,
        ];

        $asientoRepo    = new \App\repositories\modulos\AsientoContableRepository();
        $asientoService = new AsientoContableService($asientoRepo, new \App\Rules\modulos\AsientoContableRules(), $this->logService);

        // La cuenta por cobrar del asiento debe reflejar el importe total de la factura. Sin línea
        // de cartera no se guarda; con diferencia se avisa y se deja confirmar (queda en auditoría).
        $cuadre = $asientoService->evaluarCuadreDocumento($cabeceraData, $lineas, $idEmpresa);
        if ($cuadre !== null && !empty($cuadre['sin_linea_cartera'])) {
            throw new Exception($cuadre['mensaje']);
        }
        $hayDescuadre = $cuadre !== null && empty($cuadre['cuadra']);
        if ($hayDescuadre && !$confirmarDescuadre) {
            return ['ok' => false, 'requiere_confirmacion' => true, 'mensaje' => $cuadre['mensaje']];
        }

        $db = Database::getConnection();
        $propia = !$db->inTransaction();
        if ($propia) {
            $db->beginTransaction();
        }
        try {
            $asientoRepo->lockAsientoOrigen($idEmpresa, 'factura_reembolso', $idFR);
            $previo = $asientoService->getAsientoPorOrigen('factura_reembolso', $idFR, $idEmpresa);
            if ($previo) {
                if ($propia) {
                    $db->rollBack();
                }
                return ['ok' => true, 'id' => (int) $previo['id'], 'ya_existia' => true];
            }

            $idAsiento = $asientoService->guardarAsiento($cabeceraData, $lineas, $idEmpresa, $idUsuario, true);
            $this->repository->updateAsientoContable($idFR, $idAsiento);

            $this->logService->registrar(
                $idUsuario, $idEmpresa,
                'Registrar Asiento Manual de Factura de Reembolso', 'factura_reembolso_cabecera', $idFR,
                ['id_asiento_contable' => null],
                [
                    'id_asiento_contable' => $idAsiento,
                    'motivo'              => $evaluacion['motivo'],
                    'importe_total'       => (float) ($fr['importe_total'] ?? 0),
                    'lineas'              => $lineas,
                ]
            );
            if ($hayDescuadre) {
                $asientoService->registrarDescuadreConfirmado($idAsiento, $cuadre, $idEmpresa, $idUsuario);
            }

            if ($propia) {
                $db->commit();
            }
            return ['ok' => true, 'id' => $idAsiento, 'ya_existia' => false];
        } catch (\Throwable $e) {
            if ($propia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** Valida y normaliza las líneas que llegan de la pestaña: cuenta, un solo lado, Debe = Haber. */
    private function normalizarLineasAsientoManual(array $detalles, string $numero, int $idCliente): array
    {
        $lineas = [];
        $totalDebe = 0.0;
        $totalHaber = 0.0;
        foreach ($detalles as $i => $d) {
            $idCuenta = (int) ($d['id_cuenta_contable'] ?? 0);
            $debe  = round((float) ($d['debe'] ?? 0), 2);
            $haber = round((float) ($d['haber'] ?? 0), 2);
            if ($debe == 0.0 && $haber == 0.0) {
                continue;
            }
            if ($idCuenta <= 0) {
                throw new Exception('La línea ' . ($i + 1) . ' del asiento no tiene cuenta contable.');
            }
            if ($debe < 0 || $haber < 0 || ($debe > 0 && $haber > 0)) {
                throw new Exception('La línea ' . ($i + 1) . ' del asiento debe tener valor solo en el Debe o solo en el Haber.');
            }
            $ref = trim((string) ($d['referencia_detalle'] ?? ''));
            $lineas[] = [
                'id_cuenta_contable'   => $idCuenta,
                'debe'                 => $debe,
                'haber'                => $haber,
                'referencia_detalle'   => $ref !== '' ? $ref : "Factura de reembolso # $numero",
                'documento_referencia' => "Factura de reembolso # $numero",
                'id_entidad'           => $idCliente ?: null,
                'tipo_entidad'         => 'cliente',
            ];
            $totalDebe  += $debe;
            $totalHaber += $haber;
        }

        if (!$lineas) {
            throw new Exception('Agregue al menos una línea con valor al asiento.');
        }
        if (abs(round($totalDebe - $totalHaber, 2)) >= 0.005) {
            throw new Exception('El asiento no cuadra: Debe ' . number_format($totalDebe, 2) . ' y Haber ' . number_format($totalHaber, 2) . ' deben ser iguales.');
        }

        return $lineas;
    }

    /**
     * Genera el XML (sin firmar) y lo persiste en detalle_xml. Se llama fuera
     * de la transacción principal; los errores se silencian para no revertir
     * la factura ya guardada (se puede regenerar más adelante).
     */
    private function generarYGuardarXml(int $idFR, array $empresaConfig): void
    {
        try {
            $cabecera = $this->repository->getPorId($idFR);
            if (!$cabecera) return;

            $detalles = $this->repository->getDetalles($idFR);
            foreach ($detalles as &$d) {
                $d['impuestos'] = $this->repository->getImpuestosDetalle((int) $d['id']);
            }
            unset($d);

            $terceros = $this->repository->getTerceros($idFR);
            foreach ($terceros as &$t) {
                $t['impuestos'] = $this->repository->getImpuestosTercero((int) $t['id']);
            }
            unset($t);

            $pagos         = $this->repository->getPagos($idFR);
            $infoAdicional = $this->repository->getInfoAdicional($idFR);

            $empresa = $empresaConfig;
            if (empty($empresa)) {
                $empresaModel = new \App\models\Empresa();
                $empresa = $empresaModel->getPorId((int) $cabecera['id_empresa']) ?? [];
            }

            $dirEstablecimiento = null;
            if (!empty($cabecera['id_establecimiento'])) {
                try {
                    $estRepo = new \App\repositories\modulos\EmpresaRepository();
                    foreach ($estRepo->getEstablecimientos((int) $cabecera['id_empresa']) as $est) {
                        if ((int) $est['id'] === (int) $cabecera['id_establecimiento']) {
                            $dirEstablecimiento = $est['direccion'] ?? null;
                            break;
                        }
                    }
                } catch (\Throwable) {}
            }

            $xmlService = new \App\Services\Xml\XmlFacturaReembolsoService();
            $xmlString  = $xmlService->generar($cabecera, $detalles, $terceros, $pagos, $infoAdicional, $empresa, $dirEstablecimiento);

            $this->repository->updateDetalleXml($idFR, $xmlString);
        } catch (\Throwable $e) {
            error_log('[FacturaReembolso] XML no generado para factura ' . $idFR . ': ' . $e->getMessage());
        }
    }

    public function getListado(int $idEmpresa, string $buscar = '', int $page = 1, int $perPage = 20, string $ordenCol = 'fecha_emision', string $ordenDir = 'DESC', ?int $idUsuario = null): array
    {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuario);
    }
}
