<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\RetencionCompraRepository;
use App\Rules\modulos\RetencionCompraAdvertenciasException;
use App\Rules\modulos\RetencionCompraRules;
use App\Services\LogSistemaService;
use App\Services\ClaveAccesoService;
use App\Services\Xml\XmlRetencionCompraService;
use App\core\Database;

class RetencionCompraService
{
    use \App\Traits\PeriodoContableTrait;

    private RetencionCompraRepository $repository;
    private RetencionCompraRules      $rules;
    private LogSistemaService         $logService;

    public function __construct(
        RetencionCompraRepository $repository,
        RetencionCompraRules      $rules,
        LogSistemaService         $logService
    ) {
        $this->repository = $repository;
        $this->rules      = $rules;
        $this->logService = $logService;
    }

    /**
     * Validación previa a escribir: los errores cortan con excepción desde las
     * Rules y las advertencias cortan aquí mientras el usuario no las confirme
     * (`confirmar_advertencias`). Una advertencia confirmada queda registrada en
     * la auditoría junto al documento, para que se sepa qué se aceptó y cuándo.
     *
     * @return string[] Advertencias aceptadas por el usuario (vacío si no hubo).
     */
    private function validarConNiveles(array $data): array
    {
        $advertencias = $this->rules->validar($data);

        if (($data['origen'] ?? '') !== 'electronico') {
            $this->validarPeriodoContable(
                $data['fecha_emision'] ?? '',
                (int) ($data['id_empresa'] ?? 0),
                'No se puede registrar la retención porque el período contable de esa fecha está cerrado.'
            );
        }

        if (!empty($advertencias) && empty($data['confirmar_advertencias'])) {
            throw new RetencionCompraAdvertenciasException($advertencias);
        }

        return $advertencias;
    }


    /** Deja constancia en la auditoría de las advertencias que el usuario aceptó. */
    private function registrarAdvertenciasAceptadas(
        int $idUsuario,
        int $idEmpresa,
        int $idRetencion,
        array $advertencias
    ): void {
        if (empty($advertencias)) {
            return;
        }
        $this->logService->registrar(
            $idUsuario, $idEmpresa,
            'CONFIRMAR_ADVERTENCIAS', 'retencion_compra_cabecera', $idRetencion,
            null, ['advertencias' => $advertencias]
        );
    }

    // ─────────────────────────────────────────────────────────────────────────
    // LISTADO
    // ─────────────────────────────────────────────────────────────────────────

    public function getListado(
        int $idEmpresa,
        string $buscar = '',
        int $page = 1,
        int $perPage = 20,
        string $ordenCol = 'fecha_emision',
        string $ordenDir = 'DESC',
        ?int $idUsuario = null
    ): array {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuario);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // OBTENER
    // ─────────────────────────────────────────────────────────────────────────

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        $cabecera = $this->repository->getPorId($id, $idEmpresa);
        if (!$cabecera || (int)($cabecera['id_empresa'] ?? 0) !== $idEmpresa) {
            return null;
        }
        $cabecera['lineas'] = $this->repository->getDetalle($id);
        return $cabecera;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // CREAR
    // ─────────────────────────────────────────────────────────────────────────

    public function crear(array $data): int
    {
        $advertenciasAceptadas = $this->validarConNiveles($data);

        $idEmpresa = (int) $data['id_empresa'];
        $idUsuario = (int) ($data['id_usuario'] ?? 0);

        // Validar unicidad: solo una retención por documento de sustento
        if (!empty($data['num_doc_sustento']) && !empty($data['tipo_doc_sustento'])) {
            $this->validarUnicidadDocSustento($idEmpresa, $data);
        }

        // Calcular totales
        $data = $this->calcularTotales($data);
        error_log("RetencionCompraService::crear - Total calculado: " . ($data['total_retenido'] ?? 'N/A') . " - Lineas: " . count($data['lineas'] ?? []));

        // Generar secuencial y clave de acceso. Se abre la transacción ANTES de calcular el
        // secuencial y se mantiene hasta el INSERT final: el lock de obtenerSiguienteSecuencial()
        // se libera solo al COMMIT/ROLLBACK (CLAUDE.md §8).
        $db = Database::getConnection();
        $managed = !$db->inTransaction();
        if ($managed) $db->beginTransaction();

        try {
        $data = $this->prepararSecuencialYClaveAcceso($data);

        // Validar que el secuencial no esté duplicado (igual que factura de venta)
        $this->validarSecuencial($data);

        // RUC Proveedor (Res. NAC-DGERCGC26-00000027): se congela aquí, al crear —
        // igual que en factura/NC/liquidación/guía, así solo los documentos nuevos
        // lo llevan y los ya emitidos no se alteran (ver XmlRetencionCompraService).
        $data['ruc_proveedor_sistema'] = \App\Helpers\SriProveedorHelper::rucProveedor() ?: null;

            $idRetencion = $this->repository->insertCabecera($data);

            $this->guardarLineas($idRetencion, $data['lineas'] ?? [], $idEmpresa, $data);

            $this->logService->registrar(
                $idUsuario, $idEmpresa,
                'CREAR', 'retencion_compra_cabecera', $idRetencion,
                null, ['total_retenido' => $data['total_retenido'] ?? 0]
            );
            $this->registrarAdvertenciasAceptadas($idUsuario, $idEmpresa, $idRetencion, $advertenciasAceptadas);

            $this->sincronizarCasilleros($idRetencion, $data);

            if ($managed) $db->commit();
            // Una retención importada del SRI ya trae su XML firmado/autorizado en
            // detalle_xml: regenerarlo lo reemplazaría por uno sin firma ni autorización,
            // que es el que luego se descargaría y enviaría por correo.
            if (($data['origen'] ?? '') !== 'electronico' || empty($data['detalle_xml'])) {
                $this->generarYGuardarXml($idRetencion, $data);
            }
            return $idRetencion;
        } catch (\Throwable $e) {
            if ($managed && $db->inTransaction()) $db->rollBack();
            error_log("RetencionCompraService::crear ERROR: " . $e->getMessage());
            throw $this->traducirChoqueDocSustento($e, $idEmpresa, $data);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ACTUALIZAR
    // ─────────────────────────────────────────────────────────────────────────

    public function actualizar(int $id, array $data): int
    {
        $idEmpresa = (int) $data['id_empresa'];
        $cabecera = $this->repository->getPorId($id, $idEmpresa);
        if (!$cabecera || (int)($cabecera['id_empresa'] ?? 0) !== (int)$data['id_empresa']) {
            throw new \Exception('Retención no encontrada.');
        }
        if (($cabecera['estado'] ?? '') !== 'borrador') {
            throw new \Exception('Solo se pueden modificar retenciones en estado borrador.');
        }

        // La fecha que YA tenía la retención, además de la nueva: sacarla de un
        // período cerrado también lo altera. validarConNiveles() comprueba la nueva.
        $this->validarPeriodoContable(
            $cabecera['fecha_emision'] ?? '',
            $idEmpresa,
            'No se puede modificar la retención porque el período contable en el que está registrada ya está cerrado.'
        );

        $advertenciasAceptadas = $this->validarConNiveles($data);

        $idEmpresa = (int) $data['id_empresa'];
        $idUsuario = (int) ($data['id_usuario'] ?? 0);

        // Misma unicidad que al crear, excluyendo la propia retención: si no, editando
        // un borrador se podía dejar dos retenciones sobre el mismo documento.
        if (!empty($data['num_doc_sustento']) && !empty($data['tipo_doc_sustento'])) {
            $this->validarUnicidadDocSustento($idEmpresa, $data, $id);
        }

        // Calcular totales
        $data = $this->calcularTotales($data);

        // Regenerar clave de acceso conservando el código numérico original. Se abre la
        // transacción ANTES de calcular el secuencial y se mantiene hasta el UPDATE final: el
        // lock de obtenerSiguienteSecuencial() se libera solo al COMMIT/ROLLBACK (CLAUDE.md §8).
        $codigoNumerico = ClaveAccesoService::extraerCodigoNumerico($cabecera['clave_acceso'] ?? '');

        $db = Database::getConnection();
        $managed = !$db->inTransaction();
        if ($managed) $db->beginTransaction();

        try {
            $data = $this->prepararSecuencialYClaveAcceso($data, $codigoNumerico);

            // Validar que el secuencial no esté duplicado, excluyendo la propia retención
            $this->validarSecuencial($data, $id);

            $this->repository->updateCabecera($id, $idEmpresa, $data);

            // Reemplazar líneas
            $this->repository->deleteDetalle($id);
            $this->guardarLineas($id, $data['lineas'] ?? [], $idEmpresa, $data);

            $this->logService->registrar(
                $idUsuario, $idEmpresa,
                'MODIFICAR', 'retencion_compra_cabecera', $id,
                $cabecera, ['total_retenido' => $data['total_retenido'] ?? 0]
            );
            $this->registrarAdvertenciasAceptadas($idUsuario, $idEmpresa, $id, $advertenciasAceptadas);

            $this->sincronizarCasilleros($id, $data);

            if ($managed) $db->commit();
            $this->generarYGuardarXml($id, $data);
            return $id;
        } catch (\Throwable $e) {
            if ($managed && $db->inTransaction()) $db->rollBack();
            throw $this->traducirChoqueDocSustento($e, $idEmpresa, $data, $id);
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ANULAR
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param string|null $observacionExcepcion Motivo de la excepción cuando se anula fuera del
     *        plazo del SRI. La retención no tiene columna de observaciones: el motivo queda en
     *        log_sistema (acción ANULAR).
     * @param bool $esSuperAdmin Nivel 3: el único que puede anular fuera del plazo del SRI
     *        (RetencionCompraRules::validarPlazoAnulacion). Lo decide el servidor, no la vista.
     * @return string|null Fecha límite vencida (d-m-Y) si se anuló fuera de plazo; null si no.
     */
    /**
     * Reglas antes de pedir la anulación en el SRI (adaptador RetencionCompraAnulable):
     * no anulada, dentro del plazo del SRI (el portal no acepta fuera de él, ni siquiera
     * para el superadmin) y con el período contable abierto.
     */
    public function validarAnulableEnSri(array $cabecera, int $idEmpresa): void
    {
        \App\Services\Sri\Anulacion\GuardiaAnulacionSri::validarPlazo($cabecera, $idEmpresa, 'la retención', 'La retención');
        $this->validarPeriodoContable($cabecera['fecha_emision'] ?? '', $idEmpresa,
            'No se puede anular la retención porque su período contable está cerrado.');
    }

    public function anular(int $id, int $idEmpresa, int $idUsuario, ?string $observacionExcepcion = null, bool $esSuperAdmin = false,
                           ?int $idAnulacionSri = null): ?string
    {
        $cabecera = $this->repository->getPorId($id, $idEmpresa);
        if (!$cabecera || (int)($cabecera['id_empresa'] ?? 0) !== $idEmpresa) {
            throw new \Exception('Retención no encontrada.');
        }
        if (($cabecera['estado'] ?? '') === 'anulada') {
            throw new \Exception('La retención ya está anulada.');
        }

        // Plazo del SRI (día 7 del mes siguiente): fuera de él solo el superadmin, con motivo.
        $limiteVencido = $this->rules->validarPlazoAnulacion(
            (string) ($cabecera['fecha_emision'] ?? ''),
            $esSuperAdmin,
            $observacionExcepcion
        );
        // Dentro del plazo no hay excepción que registrar aunque llegue texto.
        if ($limiteVencido === null) {
            $observacionExcepcion = null;
        }

        // Anular revierte el asiento contable de la retención: si su período ya está
        // cerrado, ese movimiento no puede tocarse.
        $this->validarPeriodoContable(
            $cabecera['fecha_emision'] ?? '',
            $idEmpresa,
            'No se puede anular la retención porque su período contable está cerrado.'
        );

        // Verificación SRI (igual que factura de venta): si la retención está autorizada,
        // solo se puede anular internamente cuando el SRI ya NO la reporta como AUTORIZADO,
        // es decir, cuando ya se anuló en el portal del SRI, o cuando la anulación la pidió
        // el sistema y el SRI la aceptó ($idAnulacionSri, SriAnulacionService).
        \App\Services\Sri\Anulacion\GuardiaAnulacionSri::exigirNoAutorizada(
            $cabecera, 'retencion_compra', $id, $idEmpresa, $idAnulacionSri, 'la retención');

        $db = Database::getConnection();
        $managed = !$db->inTransaction();
        if ($managed) $db->beginTransaction();

        try {
            // Anular el asiento contable de la retención (si existe)
            $idAsiento = (int)($cabecera['id_asiento_contable'] ?? 0);
            if ($idAsiento > 0) {
                try {
                    $this->asientoContableService()->anular($idAsiento, $idEmpresa, $idUsuario);
                } catch (\Throwable $eA) {
                    // Si el asiento ya estaba anulado, continuar; otros errores se propagan.
                    if (stripos($eA->getMessage(), 'ya se encuentra anulado') === false) {
                        throw $eA;
                    }
                }
            }

            $db->prepare(
                "UPDATE retencion_compra_cabecera SET estado = 'anulada', updated_by = ?, updated_at = NOW() WHERE id = ?"
            )->execute([$idUsuario, $id]);

            $this->logService->registrar(
                $idUsuario, $idEmpresa,
                'ANULAR', 'retencion_compra_cabecera', $id,
                $cabecera, array_filter([
                    'nuevo_estado' => 'anulada',
                    'observacion_excepcion' => $observacionExcepcion !== null && trim($observacionExcepcion) !== ''
                        ? "[Anulación fuera de plazo (venció el {$limiteVencido}) - excepción superadmin] " . trim($observacionExcepcion)
                        : null,
                ], fn($v) => $v !== null)
            );

            $decIvaRepo = new \App\repositories\modulos\DeclaracionIvaRepository();
            $decIvaRepo->limpiarCasillerosDocumento($idEmpresa, 'retenciones_compras', $id);

            if ($managed) $db->commit();
        } catch (\Throwable $e) {
            if ($managed && $db->inTransaction()) $db->rollBack();
            throw $e;
        }

        return $limiteVencido;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ELIMINAR (lógico)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * @param bool $esSuperAdmin Nivel 3: puede eliminar la retención en cualquier estado
     *                           (p. ej. una retención cargada con errores desde el SRI que
     *                           se quiere volver a cargar). Lo decide este Service, no la vista.
     */
    public function eliminar(int $id, int $idEmpresa, int $idUsuario, bool $esSuperAdmin = false): void
    {
        $cabecera = $this->repository->getPorId($id, $idEmpresa);
        if (!$cabecera || (int)($cabecera['id_empresa'] ?? 0) !== $idEmpresa) {
            throw new \Exception('Retención no encontrada.');
        }
        $estadoActual = (string)($cabecera['estado'] ?? '');
        if ($estadoActual === 'autorizada' && !$esSuperAdmin) {
            throw new \Exception('No se puede eliminar una retención autorizada por el SRI.');
        }
        // Un borrador que el SRI ya recibió/autorizó no se borra: su secuencial ya está
        // ocupado allá con esa clave (ver SriDocumentoRules).
        if ($estadoActual === 'borrador' && !$esSuperAdmin) {
            \App\Rules\SriDocumentoRules::validarEliminable('retencion_compra', $id, 'la retención');
        }

        // A propósito, sin verificación contra el SRI (igual que Factura de Venta, NC y ND):
        // el caso de uso es borrar del sistema un documento cargado por error/duplicado sin
        // intención de anularlo realmente — el registro en el SRI no se ve afectado por
        // eliminar la copia local.

        // Igual que al anular: eliminar revierte el asiento y libera el documento de
        // sustento, y eso no puede hacerse dentro de un período ya cerrado (también
        // para el superadministrador).
        $this->validarPeriodoContable(
            $cabecera['fecha_emision'] ?? '',
            $idEmpresa,
            'No se puede eliminar la retención porque su período contable está cerrado.'
        );

        $db = Database::getConnection();
        $managed = !$db->inTransaction();
        if ($managed) $db->beginTransaction();

        try {
            // Anular el asiento contable de la retención si existe (mismo patrón que
            // anular(), líneas 206-217): un borrador/pendiente no debería tener asiento
            // activo, pero esto cierra el hueco si lo llegó a tener.
            $idAsiento = (int)($cabecera['id_asiento_contable'] ?? 0);
            if ($idAsiento > 0) {
                try {
                    $this->asientoContableService()->anular($idAsiento, $idEmpresa, $idUsuario);
                } catch (\Throwable $eA) {
                    if (stripos($eA->getMessage(), 'ya se encuentra anulado') === false) {
                        throw $eA;
                    }
                }
            }

            $this->repository->eliminarLogico($id, $idEmpresa, $idUsuario);

            $forzado = $esSuperAdmin && !in_array($estadoActual, ['borrador', 'no_autorizada'], true);
            $this->logService->registrar(
                $idUsuario, $idEmpresa,
                $forzado ? 'ELIMINAR_FORZADO_SUPERADMIN' : 'ELIMINAR', 'retencion_compra_cabecera', $id,
                $cabecera, ['eliminado' => true, 'estado_previo' => $estadoActual]
            );

            $decIvaRepo = new \App\repositories\modulos\DeclaracionIvaRepository();
            $decIvaRepo->limpiarCasillerosDocumento($idEmpresa, 'retenciones_compras', $id);

            if ($managed) $db->commit();
        } catch (\Throwable $e) {
            if ($managed && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Restaura (des-elimina) una retención eliminada en borrador o NO AUTORIZADA, con su
     * mismo número, para corregirla y reenviarla al SRI. La regla común (estado, período,
     * número ocupado, candado del secuencial y auditoría 'RESTAURAR') vive en
     * App\Services\DocumentoSriRestauracionService; aquí se suma lo propio de la retención:
     * no se restaura si la compra/liquidación que retenía se eliminó o ya tiene otra
     * retención vigente, ni si otra retención del mismo proveedor ya retiene el mismo
     * documento de sustento (RetencionCompraRepository::motivoNoRestaurable).
     *
     * eliminar() limpió sus casilleros de la Declaración de IVA: se vuelven a generar en la
     * misma transacción. El asiento que se anuló al eliminarla (si lo tenía) no vuelve; se
     * genera de nuevo cuando la retención se autorice.
     *
     * @return array{id:int, numero:string}
     */
    public function restaurar(int $id, int $idEmpresa, int $idUsuario): array
    {
        $db = Database::getConnection();
        $managed = !$db->inTransaction();
        if ($managed) $db->beginTransaction();

        try {
            $res = (new \App\Services\DocumentoSriRestauracionService(null, $this->logService))->restaurar(
                'retencion_compra',
                $id,
                $idEmpresa,
                $idUsuario,
                fn(int $id, int $idEmpresa, array $cab): ?string => $this->repository->motivoNoRestaurable($id, $idEmpresa)
            );

            $this->sincronizarCasilleros($id);

            if ($managed) $db->commit();
            return $res;
        } catch (\Throwable $e) {
            if ($managed && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // CATÁLOGOS / AUXILIARES
    // ─────────────────────────────────────────────────────────────────────────

    public function getRetencionesSri(?string $impuesto = null, ?string $buscar = null): array
    {
        return $this->repository->getRetencionesSri($impuesto, $buscar);
    }

    public function buscarComprasDisponibles(int $idEmpresa, string $buscar = ''): array
    {
        return $this->repository->buscarComprasDisponibles($idEmpresa, $buscar);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPERS PRIVADOS
    // ─────────────────────────────────────────────────────────────────────────

    private function calcularTotales(array $data): array
    {
        $totalGeneral = 0;
        $totalRenta = 0;
        $totalIva = 0;
        $totalIsd = 0;

        if (isset($data['lineas']) && is_array($data['lineas'])) {
            foreach ($data['lineas'] as $i => $linea) {
                $base = (float)($linea['base_imponible'] ?? 0);
                $porc = (float)($linea['porcentaje_retener'] ?? 0);
                $val  = round(($base * $porc) / 100, 2);

                $data['lineas'][$i]['valor_retenido'] = $val;
                $totalGeneral += $val;

                // Agrupar por tipo de impuesto. El ISD llega como 6 (tabla 16 del
                // SRI) y como 3 en importaciones antiguas; ambos son el mismo.
                $codImp = strtoupper((string)($linea['codigo_impuesto'] ?? ''));
                if ($codImp === '1' || $codImp === 'RENTA') {
                    $totalRenta += $val;
                } elseif ($codImp === '2' || $codImp === 'IVA') {
                    $totalIva += $val;
                } elseif ($codImp === '6' || $codImp === '3' || $codImp === 'ISD') {
                    $totalIsd += $val;
                }
            }
        }

        $data['total_retenido_renta'] = round($totalRenta, 2);
        $data['total_retenido_iva']   = round($totalIva, 2);
        $data['total_retenido_isd']   = round($totalIsd, 2);
        $data['total_retenido']       = round($totalGeneral, 2);
        return $data;
    }

    private function prepararSecuencialYClaveAcceso(array $data, ?string $codigoNumerico = null): array
    {
        // Si ya viene la clave de acceso (ej: desde SRI), no regeneramos nada
        if (!empty($data['clave_acceso']) && !empty($data['secuencial'])) {
            return $data;
        }

        $empresaModel = new \App\models\Empresa();
        $empresa = $empresaModel->getPorId((int)$data['id_empresa']) ?? [];

        $ruc          = $empresa['ruc'] ?? '';
        $tipoAmbiente = (string)($empresa['tipo_ambiente'] ?? $data['tipo_ambiente'] ?? '1');
        $tipoEmision  = (string)($data['tipo_emision'] ?? '1');

        // Obtener secuencial si no viene
        $establecimiento = str_pad((string)($data['establecimiento'] ?? '001'), 3, '0', STR_PAD_LEFT);
        $puntoEmision    = str_pad((string)($data['punto_emision'] ?? '001'), 3, '0', STR_PAD_LEFT);

        if (empty($data['secuencial']) && !empty($data['id_punto_emision'])) {
            $secService = new \App\Services\SecuencialService();
            $secResult  = $secService->obtenerSiguienteSecuencial((int)$data['id_punto_emision'], 'Retenciones de compras');
            $data['secuencial'] = $secResult['formateado'];
        }

        $secuencial = str_pad((string)($data['secuencial'] ?? '000000001'), 9, '0', STR_PAD_LEFT);

        $data['tipo_ambiente'] = $tipoAmbiente;
        $data['tipo_emision']  = $tipoEmision;
        $data['establecimiento'] = $establecimiento;
        $data['punto_emision']   = $puntoEmision;
        $data['secuencial']      = $secuencial;

        $data['clave_acceso'] = ClaveAccesoService::generar(
            (string)($data['fecha_emision'] ?? date('Y-m-d')),
            ClaveAccesoService::RETENCION,
            $ruc,
            $tipoAmbiente,
            $establecimiento,
            $puntoEmision,
            $secuencial,
            $tipoEmision,
            $codigoNumerico
        );

        return $data;
    }

    private function guardarLineas(int $idRetencion, array $lineas, int $idEmpresa, array $cabData): void
    {
        foreach ($lineas as $linea) {
            $linea['id_retencion'] = $idRetencion;
            $linea['id_empresa']   = $idEmpresa;

            // Heredar datos de sustento de cabecera si no vienen en la línea
            if (empty($linea['cod_doc_sustento']))           $linea['cod_doc_sustento']           = $cabData['tipo_doc_sustento'] ?? '01';
            if (empty($linea['num_doc_sustento']))           $linea['num_doc_sustento']           = $cabData['num_doc_sustento'] ?? '';
            if (empty($linea['fecha_emision_doc_sustento'])) $linea['fecha_emision_doc_sustento'] = $cabData['fecha_emision_doc_sustento'] ?? null;

            error_log("RetencionCompraService::guardarLineas - Insertando linea: Base=" . ($linea['base_imponible'] ?? 0) . " Porc=" . ($linea['porcentaje_retener'] ?? 0) . " Val=" . ($linea['valor_retenido'] ?? 0));
            $this->repository->insertDetalle($linea);
        }
    }

    /**
     * Valida que el secuencial no esté duplicado para el punto de emisión
     * (mismo criterio que FacturaVentaService::validarSecuencial).
     */
    private function validarSecuencial(array $data, ?int $excluirId = null): void
    {
        if (empty($data['secuencial']) || empty($data['id_punto_emision'])) {
            return;
        }
        if ($this->repository->existeSecuencial(
            (int) $data['id_empresa'],
            (int) ($data['id_establecimiento'] ?? 0),
            (int) $data['id_punto_emision'],
            (string) $data['secuencial'],
            (string) ($data['tipo_ambiente'] ?? '1'),
            $excluirId
        )) {
            throw new \Exception('El número de secuencial ya existe para este punto de emisión. Recargue e intente nuevamente.');
        }
    }

    /**
     * Nombre del índice único que respalda la unicidad en la base
     * (database/migrations/20260831_unique_retencion_compra_doc_sustento.sql).
     */
    private const INDICE_UNICO_DOC_SUSTENTO = 'uq_retencion_compra_doc_sustento_activo';

    /**
     * Traduce el choque del índice único a un mensaje de negocio.
     *
     * La validación en PHP se hace antes de escribir, así que dos peticiones
     * simultáneas la pasan las dos y una revienta contra el índice al insertar. Sin
     * esto el usuario vería un SQLSTATE 23505 en crudo; con esto ve el mismo mensaje
     * que si hubiera llegado un segundo más tarde.
     */
    private function traducirChoqueDocSustento(
        \Throwable $e,
        int $idEmpresa,
        array $data,
        ?int $excluirId = null
    ): \Throwable {
        if (strpos($e->getMessage(), self::INDICE_UNICO_DOC_SUSTENTO) === false) {
            return $e;
        }

        try {
            // Ahora la otra retención ya está confirmada: esto arma el mensaje con su número.
            $this->validarUnicidadDocSustento($idEmpresa, $data, $excluirId);
        } catch (\Throwable $mensaje) {
            return $mensaje;
        }

        return new \Exception(
            'Otra operación acaba de registrar la retención del documento ' .
            ($data['num_doc_sustento'] ?? '') . ' para este proveedor. Recargue el listado.'
        );
    }

    /**
     * Solo una retención viva por documento de sustento **de un mismo proveedor**:
     * la identidad de una factura de compra es proveedor + tipo + número, porque cada
     * proveedor numera por su cuenta y el mismo "001-001-000000123" se repite entre
     * proveedores distintos sin ser un duplicado.
     */
    private function validarUnicidadDocSustento(int $idEmpresa, array $data, ?int $excluirId = null): void
    {
        $idProveedor = (int) ($data['id_proveedor'] ?? 0);
        if ($idProveedor <= 0) {
            return; // sin proveedor no hay identidad que comparar; ya lo exigen las Rules
        }

        $existente = $this->repository->buscarRetencionParaDocSustento(
            $idEmpresa,
            $idProveedor,
            (string) $data['tipo_doc_sustento'],
            (string) $data['num_doc_sustento'],
            $excluirId
        );

        if ($existente === null) {
            return;
        }

        // Decir CUÁL es la retención que bloquea: sin esto el usuario no tiene cómo
        // encontrarla (puede ser un borrador, o de otro usuario).
        $numero = trim(implode('-', array_filter([
            $existente['establecimiento'] ?? '',
            $existente['punto_emision'] ?? '',
            $existente['secuencial'] ?? '',
        ])), '-');
        $fecha  = !empty($existente['fecha_emision'])
            ? date('d-m-Y', strtotime((string) $existente['fecha_emision']))
            : '';

        $detalle = $numero !== '' ? "la retención {$numero}" : 'otra retención';
        if ($fecha !== '') {
            $detalle .= " del {$fecha}";
        }
        if (!empty($existente['estado'])) {
            $detalle .= " (estado: {$existente['estado']})";
        }

        throw new \Exception(
            'El documento de sustento ' . $data['num_doc_sustento'] .
            ' del proveedor ' . ($existente['proveedor'] ?? '') .
            ' ya está retenido en ' . $detalle .
            '. Solo se permite una retención por documento y proveedor.'
        );
    }

    // ── XML en base de datos ──────────────────────────────────────────────────

    private function generarYGuardarXml(int $idRetencion, array $data): void
    {
        try {
            $idEmpresa = (int) ($data['id_empresa'] ?? 0);
            $cabecera  = $this->repository->getPorIdSri($idRetencion, $idEmpresa);
            if (!$cabecera) return;

            $lineas = $this->repository->getDetalle($idRetencion);

            $empresaModel = new \App\models\Empresa();
            $empresa      = $empresaModel->getPorId($idEmpresa) ?? [];

            $dirEstablecimiento = null;
            if (!empty($cabecera['id_establecimiento'])) {
                try {
                    $estRepo = new \App\repositories\modulos\EmpresaRepository();
                    foreach ($estRepo->getEstablecimientos($idEmpresa) as $est) {
                        if ((int)$est['id'] === (int)$cabecera['id_establecimiento']) {
                            $dirEstablecimiento = $est['direccion'] ?? null;
                            break;
                        }
                    }
                } catch (\Throwable) {}
            }

            $docSustento = $this->repository->getDatosDocSustento($cabecera);

            $xml = (new XmlRetencionCompraService())->generar($cabecera, $lineas, $empresa, $dirEstablecimiento, $docSustento);
            $this->repository->updateDetalleXml($idRetencion, $xml);
        } catch (\Throwable $e) {
            error_log('[Retencion] Error generando XML para retención #' . $idRetencion . ': ' . $e->getMessage());
        }
    }

    public function sincronizarCasilleros(int $idRetencion, array $data = null): void
    {
        $idEmpresa = $data ? (int)$data['id_empresa'] : 0;
        
        if (!$data) {
            $cabecera = $this->repository->getPorId($idRetencion, $idEmpresa);
            if (!$cabecera) return;
            $idEmpresa = (int)$cabecera['id_empresa'];
            $data = $cabecera;
            $data['lineas'] = $this->repository->getDetalle($idRetencion);
        }

        $fechaEmision = $data['fecha_emision'] ?? date('Y-m-d');
        
        $decIvaRepo = new \App\repositories\modulos\DeclaracionIvaRepository();
        $decIvaRepo->limpiarCasillerosDocumento($idEmpresa, 'retenciones_compras', $idRetencion);

        // Obtener configuración de casilleros de la empresa
        $empresaConfigRepo = new \App\repositories\modulos\EmpresaRepository();
        $configDec = $empresaConfigRepo->getIvaCasilleros($idEmpresa);
        if (!$configDec || !isset($configDec['retencion_iva'])) return;

        $confRet = $configDec['retencion_iva'];

        // Mapa de codigo_ret a ID interno de la base
        $db = \App\core\Database::getConnection();
        $st = $db->query("SELECT id, codigo_ret FROM retenciones_sri WHERE impuesto_ret = 'IVA'");
        $sriMap = [];
        foreach ($st->fetchAll() as $r) {
            $sriMap[$r['codigo_ret']] = $r['id'];
        }

        // Agrupar bases e impuestos por codigo_retencion (solo IVA)
        $agrupacion = [];
        $lineas = $data['lineas'] ?? [];
        foreach ($lineas as $linea) {
            $codImp = strtoupper((string)($linea['codigo_impuesto'] ?? ''));
            // 1=Renta, 2=IVA, 6=ISD
            if ($codImp !== '2' && $codImp !== 'IVA') continue;
            
            $codRet = (string)($linea['codigo_retencion'] ?? '');
            $sriId = $sriMap[$codRet] ?? null;
            if (!$sriId) continue;

            if (!isset($agrupacion[$sriId])) {
                $agrupacion[$sriId] = ['valor' => 0.0, 'codRet' => $codRet];
            }
            $agrupacion[$sriId]['valor'] += (float)($linea['valor_retenido'] ?? 0);
        }

        // Mapear y guardar
        foreach ($agrupacion as $sriId => $datos) {
            $valor = $datos['valor'];
            $codRet = $datos['codRet'];

            if ($valor <= 0) continue;
            if (!isset($confRet[$sriId])) continue;

            $c = $confRet[$sriId];
            $casilleroCompras = $c['bruto'] ?? '';

            if ($casilleroCompras !== '') {
                $decIvaRepo->insertarCasilleroDeclaracion([
                    'id_empresa' => $idEmpresa, 'origen' => 'retenciones_compras', 'id_origen' => $idRetencion,
                    'fecha' => $fechaEmision, 'casillero' => $casilleroCompras, 'valor' => $valor, 'concepto' => 'Retención IVA (Cód: ' . $codRet . ')'
                ]);
            }
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ASIENTO CONTABLE (mismo modelo que retención de venta / factura)
    // ─────────────────────────────────────────────────────────────────────────

    /** Asiento contable sugerido para una retención (líneas debe/haber). */
    public function obtenerAsientoSugerido(int $idEmpresa, int $idRetencion): array
    {
        return (new \App\Services\modulos\AsientoBuilderService())->generarAsientoRetencionCompra($idEmpresa, $idRetencion);
    }

    /** Devuelve el asiento contable ya REGISTRADO (cabecera + detalles) por su id. */
    public function getAsientoRegistrado(int $idAsiento, int $idEmpresa): array
    {
        return $this->asientoContableService()->getDetalleAsiento($idAsiento, $idEmpresa);
    }

    private function asientoContableService(): \App\Services\modulos\AsientoContableService
    {
        return new \App\Services\modulos\AsientoContableService(
            new \App\repositories\modulos\AsientoContableRepository(),
            new \App\Rules\modulos\AsientoContableRules(),
            $this->logService
        );
    }

    /**
     * Genera (o regenera) y guarda el asiento contable de la retención y enlaza
     * id_asiento_contable en la cabecera. No hace nada si el asiento queda vacío.
     */
    public function procesarAsientoContable(int $idRetencion, array $data): void
    {
        $idEmpresa = (int) $data['id_empresa'];
        $idUsuario = (int) ($data['id_usuario'] ?? 0);

        // Interruptor por empresa (Configuración Contable → Módulos que contabilizan): apagado,
        // no se crea asiento a un documento que aún no lo tiene; el que ya lo tiene se mantiene al día.
        if (ContabilidadInterruptorService::crear()->omitirGeneracion($idEmpresa, 'retenciones_compra', 'retencion_compra', $idRetencion)) {
            return;
        }
        $fecha     = $data['fecha_emision'] ?? date('Y-m-d');

        $builder = new \App\Services\modulos\AsientoBuilderService();
        $detallesSugeridos = $builder->generarAsientoRetencionCompra($idEmpresa, $idRetencion);
        // Descuadre (o asiento vacío) por un código de retención o la cuenta por pagar sin cuenta:
        // fallar con ese motivo, no con el genérico "Total Debe (…) no coincide con Total Haber (…)".
        \App\Services\modulos\AsientoBuilderService::verificarCuadre($detallesSugeridos, $builder->getMotivosFaltantes());
        if (empty($detallesSugeridos)) {
            return;
        }

        $num = ($data['establecimiento'] ?? '') . '-' . ($data['punto_emision'] ?? '') . '-' . ($data['secuencial'] ?? '');

        $detalles = [];
        foreach ($detallesSugeridos as $det) {
            $detalles[] = [
                'id_cuenta_contable'   => $det['id_cuenta_contable'],
                'debe'                 => $det['debe'],
                'haber'                => $det['haber'],
                'referencia_detalle'   => $det['referencia_detalle'] ?: "Retención # $num",
                'documento_referencia' => "Retención # $num",
                'id_entidad'           => (int) ($data['id_proveedor'] ?? 0),
                'tipo_entidad'         => 'proveedor',
            ];
        }

        $asientoService = $this->asientoContableService();
        $asientoPrevio  = $asientoService->getAsientoPorOrigen('retencion_compra', $idRetencion, $idEmpresa);
        $idAsiento      = $asientoPrevio ? (int) $asientoPrevio['id'] : 0;

        $cabeceraData = [
            'id'                   => $idAsiento > 0 ? $idAsiento : null,
            'fecha_asiento'        => $fecha,
            'tipo_comprobante'     => 'compras',
            'numero_comprobante'   => '',
            'concepto'             => "Retención # $num",
            'estado'               => 'contabilizado',
            'modulo_origen'        => 'retencion_compra',
            'id_referencia_origen' => $idRetencion,
            'observaciones'        => null,
        ];

        $idAsientoGenerado = $asientoService->guardarAsiento($cabeceraData, $detalles, $idEmpresa, $idUsuario);
        $this->repository->updateAsientoContable($idRetencion, $idAsientoGenerado);
    }

    /**
     * Genera el asiento de una retención de compra por sincronización masiva (estados financieros).
     * Toma los datos desde la cabecera guardada. Propaga la excepción si no se puede generar
     * (descuadre / cuentas faltantes) para que el sincronizador lo contabilice como pendiente.
     */
    public function procesarAsientoContablePorSincronizacion(int $idRetencion): void
    {
        $cabecera = $this->repository->getPorId($idRetencion);
        if (!$cabecera) {
            return;
        }
        $cabecera['id_usuario'] = (int) ($cabecera['updated_by'] ?? $cabecera['created_by'] ?? 0);
        $this->procesarAsientoContable($idRetencion, $cabecera);
    }
}
