<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\models\AsientoContableCabecera;
use App\models\AsientoContableDetalle;
use App\repositories\modulos\AsientoContableRepository;
use App\repositories\modulos\PeriodosContablesRepository;
use App\repositories\modulos\RolPagoRepository;
use App\Rules\modulos\AsientoContableRules;
use App\Rules\modulos\PeriodosContablesRules;
use App\Services\LogSistemaService;
use App\Services\modulos\PeriodosContablesService;

class AsientoContableService
{
    /**
     * Orígenes que legítimamente tienen VARIOS asientos vivos para el MISMO documento, así
     * que el candado de guardarAsiento() no debe reconvertir su INSERT en UPDATE: colapsaría
     * en uno solo los asientos que deben ser varios.
     *
     * Hoy solo 'nomina': un rol se contabiliza con un asiento por empleado
     * (ver RolAsientoService y AsientoContableRepository::getIdsAsientosPorOrigen()). El resto
     * de los orígenes —compra, factura_venta, ingreso, egreso, retenciones, notas de crédito
     * y débito, liquidaciones, traspasos, consignaciones, importaciones, activos fijos,
     * declaraciones— tiene exactamente uno, y por eso sí se les aplica.
     *
     * Al agregar un módulo que contabilice varios asientos por documento hay que sumarlo acá
     * (y excluirlo del índice único de database/asientos_unico_por_documento.sql).
     */
    private const ORIGENES_MULTIASIENTO = ['nomina'];

    private AsientoContableCabecera $modelCabecera;
    private AsientoContableDetalle $modelDetalle;
    private PeriodosContablesService $periodosService;

    /**
     * Lo activa SOLO CierreEjercicioService. Con él:
     *  - se pueden crear y anular los asientos de cierre/apertura del ejercicio, que ninguna
     *    otra pantalla puede tocar (ver validarOrigenCierreEjercicio()), salvo cambiar las
     *    cuentas de la apertura (ver validarEdicionApertura());
     *  - no se exige que la fecha esté en un período abierto: cerrar el año es justamente lo
     *    que se hace cuando sus meses ya están cerrados, y el propio módulo bloquea el año.
     */
    public bool $desdeCierreEjercicio = false;

    public function __construct(
        private AsientoContableRepository $repository,
        private AsientoContableRules $rules,
        private LogSistemaService $logService
    ) {
        $this->modelCabecera = new AsientoContableCabecera();
        $this->modelDetalle = new AsientoContableDetalle();

        // Servicio de períodos: ningún asiento (manual ni automático) puede tocar un
        // período contable cerrado. Mismo patrón de instanciación que EgresoService.
        $this->periodosService = new PeriodosContablesService(
            new PeriodosContablesRepository(),
            new PeriodosContablesRules(),
            $this->logService
        );
    }

    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir): array
    {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir);
    }

    /**
     * Selects del modal de filtros: tipos y usuarios usados por la empresa, y TODOS los orígenes
     * (el catálogo completo más cualquier otro valor que la empresa tenga guardado), aunque la
     * empresa todavía no tenga asientos de alguno.
     */
    public function getOpcionesFiltroListado(int $idEmpresa): array
    {
        $opciones = $this->repository->getOpcionesFiltroListado($idEmpresa);
        $opciones['modulos'] = \App\Helpers\OrigenAsiento::todosConUsados($opciones['modulos'] ?? []);
        return $opciones;
    }

    /** Búsqueda libre dentro de las líneas de los asientos (pestaña Detalles del buscador). */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        return $this->repository->buscarEnDetalles($idEmpresa, $q, $idUsuario, $limit);
    }

    public function getDetalleAsiento(int $id, int $idEmpresa): array
    {
        return $this->repository->getDetalleAsiento($id, $idEmpresa);
    }

    public function getAsientoPorOrigen(string $modulo, int $idRef, int $idEmpresa): ?array
    {
        return $this->repository->getAsientoPorOrigen($modulo, $idRef, $idEmpresa);
    }

    /**
     * Asiento MIGRADO del sistema anterior enlazado a un documento, con su detalle, para mostrarlo
     * en la pestaña "Asiento contable" del documento. getAsientoPorOrigen() no lo encuentra porque
     * su modulo_origen es 'migracion'; el enlace es el del documento (id_asiento_contable).
     */
    public function getAsientoMigradoParaMostrar(string $modulo, int $idRef, int $idEmpresa): ?array
    {
        // enlaceAsiento(): también los documentos sin tercero (traspasos), que paraModulo() no lista.
        $doc = \App\Helpers\DocumentoOrigenAsiento::enlaceAsiento($modulo);
        if ($doc === null || $idRef <= 0) {
            return null;
        }
        // Cualquier asiento vivo enlazado por el documento, no solo modulo_origen 'migracion': un
        // documento migrado o vinculado puede apuntar a un asiento cuyo origen no coincide con él
        // (otro módulo u otro id de referencia). Sin esto la pestaña caía en la vista previa, que
        // muestra ese mismo asiento pero sin dejar corregirlo.
        $id = $this->repository->getAsientoEnlazadoDeDocumento($doc['tabla'], $doc['col_asiento'], $idRef, $idEmpresa);
        return $id !== null ? ($this->repository->getDetalleAsiento($id, $idEmpresa) ?: null) : null;
    }

    /** @return int[] Todos los ids de asientos activos de un origen (puede haber varios). */
    public function getIdsAsientosPorOrigen(string $modulo, int $idRef, int $idEmpresa): array
    {
        return $this->repository->getIdsAsientosPorOrigen($modulo, $idRef, $idEmpresa);
    }

    /** Asientos de nómina migrados del sistema anterior vivos en un mes (ver el repositorio). */
    public function getAsientosMigradosNominaPeriodo(int $idEmpresa, int $anio, int $mes): array
    {
        return $this->repository->getAsientosMigradosNominaPeriodo($idEmpresa, $anio, $mes);
    }

    /** @return int[] id_entidad distintos que cubre un asiento ya guardado. */
    public function getEntidadesDeAsiento(int $idAsiento, string $tipoEntidad): array
    {
        return $this->repository->getEntidadesDeAsiento($idAsiento, $tipoEntidad);
    }

    /** updated_at más reciente entre varias cabeceras (ver AsientoContableRepository::getMaxUpdatedAt). */
    public function getMaxUpdatedAt(array $ids): ?string
    {
        return $this->repository->getMaxUpdatedAt($ids);
    }

    /**
     * ¿El asiento sigue cuadrando con el documento que lo originó?
     *
     * Un asiento de factura de venta tiene que reflejar el total de esa factura, uno de compra
     * el total de la compra, etc. Se comprueba al editar el asiento a mano desde el módulo de
     * Asientos Contables (store/update); los asientos que generan los propios módulos no pasan
     * por acá — su cuadre lo vigila Auditoría Contable.
     *
     * No aplica (devuelve null) cuando: el asiento es de Diario/manual o de un origen cuyo total
     * no es comparable (nómina, consignaciones, retornos, cambios, migrados), cuando se guarda
     * como borrador —igual que el cuadre Debe/Haber, se exige recién al registrarlo— o cuando el
     * documento origen ya no existe.
     *
     * @return array{cuadra: bool, base: string, monto_asiento: float, total_documento: float,
     *               diferencia: float, sin_linea_cartera: bool, etiqueta: string,
     *               numero_documento: ?string, mensaje: string}|null
     */
    public function evaluarCuadreDocumento(array $cabeceraData, array $detallesData, int $idEmpresa): ?array
    {
        if (strtolower(trim((string) ($cabeceraData['estado'] ?? ''))) === 'borrador') {
            return null;
        }

        $moduloOrigen = (string) ($cabeceraData['modulo_origen'] ?? 'manual');
        $idRefOrigen  = (int) ($cabeceraData['id_referencia_origen'] ?? 0);

        $cfg = $this->cfgCuadreDocumento($moduloOrigen, $idRefOrigen, $idEmpresa);
        if ($cfg === null) {
            return null;
        }

        // Documento sin importe (o en 0): no hay nada con qué comparar. Mismo criterio que el
        // chequeo de montos de Auditoría Contable, que solo mira documentos con total > 0.
        $totalDocumento = $this->repository->getTotalDocumentoOrigen($moduloOrigen, $idRefOrigen, $idEmpresa);
        if ($totalDocumento === null || $totalDocumento <= 0) {
            return null;
        }

        $cuentasCartera = $this->repository->getCuentasSlotCartera($idEmpresa, (array) ($cfg['slots'] ?? []));

        $res = $this->rules->evaluarCuadreDocumento($cfg, $totalDocumento, $detallesData, $cuentasCartera);
        $res['numero_documento'] = $this->numeroDocumentoOrigen($moduloOrigen, $idRefOrigen, $idEmpresa);
        $res['mensaje'] = $this->mensajeCuadreDocumento($res);

        return $res;
    }

    /**
     * Datos para que el modal muestre en vivo el cuadre contra el documento mientras se edita:
     * el importe del documento y con qué parte del asiento se compara. Devuelve null cuando ese
     * origen no se compara con su documento (ver evaluarCuadreDocumento).
     *
     * @return array{etiqueta: string, numero_documento: ?string, total_documento: float,
     *               lado: string, cuentas_cartera: int[], tolerancia: float}|null
     */
    public function getContextoCuadreDocumento(?string $moduloOrigen, int $idRefOrigen, int $idEmpresa): ?array
    {
        $cfg = $this->cfgCuadreDocumento((string) $moduloOrigen, $idRefOrigen, $idEmpresa);
        if ($cfg === null) {
            return null;
        }

        $totalDocumento = $this->repository->getTotalDocumentoOrigen($moduloOrigen, $idRefOrigen, $idEmpresa);
        if ($totalDocumento === null || $totalDocumento <= 0) {
            return null;
        }

        return [
            'etiqueta' => (string) $cfg['etiqueta'],
            'numero_documento' => $this->numeroDocumentoOrigen($moduloOrigen, $idRefOrigen, $idEmpresa),
            'total_documento' => $totalDocumento,
            'lado' => ($cfg['lado'] ?? 'debe') === 'haber' ? 'haber' : 'debe',
            'cuentas_cartera' => $this->repository->getCuentasSlotCartera($idEmpresa, (array) ($cfg['slots'] ?? [])),
            'tolerancia' => \App\Helpers\CuadreDocumentoAsiento::TOLERANCIA,
        ];
    }

    /**
     * Definición del cuadre para ESTE documento: la del mapa CuadreDocumentoAsiento, con el lado de
     * la cartera invertido cuando el documento es una nota de crédito de compra (su asiento lleva
     * la Cuenta por Pagar al Debe). Sin esto, la cartera de una NC de compra se medía en el Haber
     * y daba 0.00 con el asiento bien armado.
     */
    private function cfgCuadreDocumento(string $moduloOrigen, int $idRefOrigen, int $idEmpresa): ?array
    {
        $cfg = \App\Helpers\CuadreDocumentoAsiento::paraModulo($moduloOrigen);
        if ($cfg === null || $idRefOrigen <= 0) {
            return null;
        }

        if (!empty($cfg['reversa'])
            && $this->repository->esDocumentoOrigenReversa($moduloOrigen, $idRefOrigen, $idEmpresa)) {
            $cfg['lado'] = ($cfg['lado'] ?? 'debe') === 'haber' ? 'debe' : 'haber';
            $cfg['etiqueta'] = (string) ($cfg['reversa']['etiqueta'] ?? $cfg['etiqueta']);
        }

        return $cfg;
    }

    /**
     * Número del documento origen para nombrarlo en los mensajes de cuadre. Sale del mapa general
     * (DocumentoOrigenAsiento) y, para los módulos que no están ahí, de la expresión propia del
     * mapa de cuadre — hoy, la factura de reembolso.
     */
    private function numeroDocumentoOrigen(string $moduloOrigen, int $idRefOrigen, int $idEmpresa): ?string
    {
        $datosDoc = $this->repository->getDatosDocumentoOrigen($moduloOrigen, $idRefOrigen, $idEmpresa);
        return $datosDoc['numero_documento']
            ?? $this->repository->getNumeroDocumentoCuadre($moduloOrigen, $idRefOrigen, $idEmpresa);
    }

    /** Texto que ve el usuario cuando el asiento no cuadra con su documento. */
    private function mensajeCuadreDocumento(array $res): string
    {
        $doc = $res['etiqueta'] . (!empty($res['numero_documento']) ? ' ' . $res['numero_documento'] : '');

        if ($res['cuadra'] && !$res['sin_linea_cartera']) {
            return 'El asiento coincide con el total de ' . $doc . '.';
        }

        if ($res['sin_linea_cartera']) {
            return 'El asiento no tiene ninguna línea con la cuenta de cartera configurada para '
                 . $res['etiqueta'] . ', así que no se puede comprobar que refleje el total del documento ('
                 . number_format($res['total_documento'], 2) . ').';
        }

        $base = $res['base'] === 'cartera'
            ? 'La cartera del asiento (cuenta por cobrar/pagar)'
            : 'El total Debe del asiento';

        return $base . ' es ' . number_format($res['monto_asiento'], 2)
             . ' y el total de ' . $doc . ' es ' . number_format($res['total_documento'], 2)
             . ' · diferencia: ' . number_format(abs($res['diferencia']), 2) . '.';
    }

    /**
     * Deja constancia de que el usuario guardó a sabiendas un asiento que no cuadra con su
     * documento (el sistema avisa, pero no lo impide).
     */
    /**
     * Quita la marca de edición manual: el asiento vuelve a estar bajo el control de las reglas
     * contables y el módulo lo regenerará. Queda en la auditoría porque revierte una corrección
     * que alguien hizo a propósito.
     */
    public function restaurarAsientoAutomatico(int $idAsiento, int $idEmpresa, int $idUsuario): void
    {
        $this->repository->setEditadoManual($idAsiento, $idEmpresa, $idUsuario, false);
        $this->logService->registrar(
            idUsuario: $idUsuario,
            idEmpresa: $idEmpresa,
            accion: 'Restaurar Asiento Automático',
            tabla: 'asientos_contables_cabecera',
            idRegistro: $idAsiento,
            antes: ['editado_manual' => true],
            despues: ['editado_manual' => false]
        );
    }

    /**
     * ¿El asiento vivo de este documento está editado a mano? Lo consultan los services de los
     * módulos operativos antes de regenerarlo (ver ComprasService::procesarAsientoContable).
     */
    public function esAsientoEditadoManual(string $moduloOrigen, int $idReferenciaOrigen, int $idEmpresa): bool
    {
        $previo = $this->repository->getAsientoPorOrigen($moduloOrigen, $idReferenciaOrigen, $idEmpresa);
        if (!$previo) {
            return false;
        }
        return $this->repository->esEditadoManual((int) $previo['id']);
    }

    public function registrarDescuadreConfirmado(int $idAsiento, array $cuadre, int $idEmpresa, int $idUsuario): void
    {
        $this->logService->registrar(
            idUsuario: $idUsuario,
            idEmpresa: $idEmpresa,
            accion: 'Guardar Asiento Descuadrado vs Documento',
            tabla: 'asientos_contables_cabecera',
            idRegistro: $idAsiento,
            antes: null,
            despues: [
                'documento' => trim($cuadre['etiqueta'] . ' ' . ($cuadre['numero_documento'] ?? '')),
                'total_documento' => $cuadre['total_documento'],
                'monto_asiento' => $cuadre['monto_asiento'],
                'base_comparacion' => $cuadre['base'],
                'diferencia' => $cuadre['diferencia'],
                'confirmado_por_usuario' => true,
            ]
        );
    }

    /**
     * @param bool $edicionManual true cuando el asiento lo está guardando una PERSONA desde una
     *   pantalla (modal del Libro Diario o pestaña «Asiento contable» de un documento). Dos
     *   efectos, y por eso el flag existe:
     *   - el asiento queda marcado como editado a mano (`editado_manual`);
     *   - las regeneraciones automáticas posteriores (los services de los módulos, que llaman
     *     con `false`) respetan esa marca y no lo vuelven a armar desde el builder.
     *   Sin esto, reguardar el documento pisaría en silencio la corrección del usuario.
     */
    /**
     * Ninguna línea puede ir a una cuenta eliminada, de otra empresa o inexistente: los
     * Estados Financieros solo suman cuentas activas de la empresa, así que esa línea
     * quedaría fuera y el balance dejaría de cuadrar sin ningún aviso. Pasó con cuentas
     * borradas que seguían configuradas en Configuración Contable (asientos_programados):
     * cada documento nuevo seguía cayendo en ellas.
     *
     * Se valida aquí porque es el único punto que graba líneas de asiento (manuales,
     * builders, sincronizador, regeneración). Los módulos generan el asiento fuera de la
     * transacción del documento, así que el documento se guarda igual y su asiento queda
     * pendiente, con este mensaje en el aviso de asientos pendientes.
     */
    private function validarCuentasUtilizables(array $detallesData, int $idEmpresa): void
    {
        $ids   = array_map(fn($d) => (int) ($d['id_cuenta_contable'] ?? 0), $detallesData);
        $malas = $this->repository->getCuentasNoUtilizables($ids, $idEmpresa);
        if ($malas === []) {
            return;
        }

        $partes = [];
        foreach ($malas as $c) {
            $nombre = trim(($c['codigo'] ?? '') . ' - ' . ($c['nombre'] ?? ''), ' -');
            $partes[] = match ($c['motivo']) {
                'eliminada'    => "la cuenta {$nombre} está eliminada del plan de cuentas",
                'otra_empresa' => "la cuenta {$nombre} pertenece a otra empresa",
                default        => "la cuenta #{$c['id']} no existe en el plan de cuentas",
            };
        }

        throw new \Exception('No se puede registrar el asiento: ' . implode('; ', $partes)
            . '. Reactive la cuenta o cambie la cuenta configurada en Configuración Contable.');
    }

    public function guardarAsiento(array $cabeceraData, array $detallesData, int $idEmpresa, int $idUsuario, bool $edicionManual = false): int
    {
        // Ordenar detalles: cuentas con 'debe' > 0 primero
        usort($detallesData, function($a, $b) {
            $debeA = (float)($a['debe'] ?? 0);
            $debeB = (float)($b['debe'] ?? 0);
            if ($debeA > 0 && $debeB <= 0) return -1;
            if ($debeB > 0 && $debeA <= 0) return 1;
            return 0;
        });

        // 1. Recalcular totales desde los detalles para seguridad
        $totalDebe = 0.00;
        $totalHaber = 0.00;
        foreach ($detallesData as $det) {
            $totalDebe += round((float)($det['debe'] ?? 0), 2);
            $totalHaber += round((float)($det['haber'] ?? 0), 2);
        }
        
        $cabeceraData['total_debe'] = round($totalDebe, 2);
        $cabeceraData['total_haber'] = round($totalHaber, 2);

        // 2. Validaciones
        $this->rules->validarCabecera($cabeceraData);
        $this->rules->validarDetalles($detallesData, ($cabeceraData['estado'] ?? '') === 'borrador');
        $this->validarCuentasUtilizables($detallesData, $idEmpresa);
        // Centro de costo / proyecto elegidos por una persona (modal o pestaña del documento):
        // deben ser de esta empresa. Los que arman los módulos ya salen de la empresa.
        if ($edicionManual) {
            PlanCuentaDimensionService::crear()->validarDeEmpresa($detallesData, $idEmpresa);
        }

        // 2b. Período contable: ni se crea ni se modifica un asiento dentro de un período
        // cerrado. En una edición se validan AMBAS fechas —la nueva y la que tiene hoy el
        // asiento— para que no se pueda sacar un asiento de un período cerrado cambiándole
        // la fecha, ni meterlo a uno cerrado.
        $idAsientoPrevio = (int) ($cabeceraData['id'] ?? 0);
        $previo = $idAsientoPrevio > 0 ? $this->repository->getDetalleAsiento($idAsientoPrevio, $idEmpresa) : null;
        // En una edición manda el origen guardado, no el que llega del formulario.
        $this->rules->validarCuadreSegunOrigen(
            $totalDebe,
            $totalHaber,
            (string) (($idAsientoPrevio > 0 ? ($previo['modulo_origen'] ?? null) : ($cabeceraData['modulo_origen'] ?? null)) ?: 'manual')
        );
        // Reclasificar cuentas del asiento de apertura del ejercicio sí se permite desde Asientos
        // (ver validarEdicionApertura()); todo lo demás de cierre/apertura sigue siendo del módulo.
        $edicionApertura = $previo !== null && $this->validarEdicionApertura($previo, $cabeceraData);
        if (!$edicionApertura) {
            $this->validarOrigenCierreEjercicio((string) ($cabeceraData['modulo_origen'] ?? ''));
        }
        if (!empty($cabeceraData['fecha_asiento']) && !$this->desdeCierreEjercicio) {
            $this->periodosService->validarFechaPermitida(
                (string) $cabeceraData['fecha_asiento'],
                $idEmpresa,
                'No se puede registrar el asiento: la fecha ' . $cabeceraData['fecha_asiento']
                    . ' corresponde a un período contable cerrado.'
            );
        }
        if ($idAsientoPrevio > 0) {
            if (!$edicionApertura) {
                $this->validarOrigenCierreEjercicio((string) ($previo['modulo_origen'] ?? ''));
            }
            if (!empty($previo['fecha_asiento']) && !$this->desdeCierreEjercicio) {
                $this->periodosService->validarFechaPermitida(
                    (string) $previo['fecha_asiento'],
                    $idEmpresa,
                    'No se puede modificar el asiento: su fecha actual (' . $previo['fecha_asiento']
                        . ') está en un período contable cerrado.'
                );
            }
        }

        // 3. Iniciar Transacción (solo si no hay una activa — puede ser llamado desde otro servicio)
        $pdo = \App\core\Database::getConnection();
        $managedTransaction = !$pdo->inTransaction();
        if ($managedTransaction) $pdo->beginTransaction();

        try {
            $idAsiento = (int)($cabeceraData['id'] ?? 0);

            // ── Concurrencia (§8): el id que llega es solo una PISTA ──────────────────
            // Los módulos resuelven "¿ya existe asiento?" con getAsientoPorOrigen() antes
            // de llamar acá, y varios lo hacen FUERA de toda transacción (p. ej.
            // ComprasService genera el asiento después de commitear la compra). Dos
            // procesos simultáneos sobre el mismo documento —dos corridas del
            // sincronizador desde Libro Diario y Mayores, o el sincronizador mientras
            // alguien guarda— leen ambos "no tiene" y ambos insertan.
            //
            // Acá, ya dentro de la transacción, se toma el candado del documento y se
            // vuelve a resolver: el segundo en entrar espera, ve el asiento que dejó el
            // primero y lo ACTUALIZA en vez de duplicarlo. La decisión autoritativa de
            // insertar-vs-actualizar es esta, no la del llamador.
            $moduloOrigen = (string) ($cabeceraData['modulo_origen'] ?? 'manual');
            $idRefOrigen  = !empty($cabeceraData['id_referencia_origen'])
                ? (int) $cabeceraData['id_referencia_origen']
                : null;

            if ($idAsiento === 0
                && $idRefOrigen !== null
                && $moduloOrigen !== 'manual'
                && !in_array($moduloOrigen, self::ORIGENES_MULTIASIENTO, true)
            ) {
                $this->repository->lockAsientoOrigen($idEmpresa, $moduloOrigen, $idRefOrigen);

                $previo = $this->repository->getAsientoPorOrigen($moduloOrigen, $idRefOrigen, $idEmpresa);
                if ($previo !== null) {
                    $idAsiento = (int) $previo['id'];
                }
            }

            // ── Documento cuya contabilidad ya vino de la migración ───────────────────
            // Si el documento apunta (por su columna de enlace) a un asiento MIGRADO vivo,
            // su contabilidad es el diario histórico del sistema anterior y no debe recibir
            // un asiento automático: lo duplicaría. Se comprueba acá, sobre el propio
            // documento y no sobre `migracion_mysql_map`, para cubrir de una vez todos los
            // caminos que insertan (sincronizador, generación al abrir un módulo, guardado del
            // documento, regenerar desde Asientos o desde Auditoría) y también a los
            // documentos que el mapa no protege: los NATIVOS que la migración solo enlazó
            // (vinculado = true) y los que perdieron su fila del mapa.
            if ($idAsiento === 0 && $idRefOrigen !== null && $moduloOrigen !== 'manual') {
                // enlaceAsiento(): incluye los documentos sin tercero (traspasos migrados).
                $doc = \App\Helpers\DocumentoOrigenAsiento::enlaceAsiento($moduloOrigen);
                $idMigrado = $doc !== null
                    ? $this->repository->getAsientoMigradoDeDocumento($doc['tabla'], $doc['col_asiento'], $idRefOrigen, $idEmpresa)
                    : null;
                if ($idMigrado !== null) {
                    if ($edicionManual) {
                        throw new \Exception('Este documento ya tiene su asiento migrado del sistema anterior (asiento #'
                            . $idMigrado . '); corríjalo desde ese asiento en lugar de registrar uno nuevo.');
                    }
                    error_log("[AsientoContable] {$moduloOrigen} #{$idRefOrigen} (empresa {$idEmpresa}): "
                        . "no se genera asiento automático, el documento ya está enlazado al asiento migrado #{$idMigrado}.");
                    if ($managedTransaction) $pdo->commit();
                    return $idMigrado;
                }
            }

            // ── Asiento corregido a mano: la corrección manda sobre el builder ────────
            // Regeneración automática (un module service reguardando el documento, o el
            // sincronizador) sobre un asiento que alguien editó desde una pantalla: se deja
            // como está y se devuelve su id. Se comprueba acá —dentro del candado y con el id
            // ya resuelto— para que valga en TODOS los módulos sin repetir el chequeo en cada
            // service. Se vuelve al automático con «Restaurar asiento automático», que limpia
            // la marca antes de pedir la regeneración.
            if (!$edicionManual && $idAsiento > 0 && $this->repository->esEditadoManual($idAsiento)) {
                if ($managedTransaction) $pdo->commit();
                return $idAsiento;
            }

            $isUpdate = $idAsiento > 0;

            // Generar número de comprobante si es nuevo. El candado es aparte del de arriba:
            // el contador es de la empresa+tipo, no del documento, así que dos documentos
            // distintos contabilizados a la vez se pisaban el número (MAX+1 sin bloquear).
            if (!$isUpdate && empty($cabeceraData['numero_comprobante'])) {
                $this->repository->lockNumeroComprobante($idEmpresa, (string) ($cabeceraData['tipo_comprobante'] ?? 'diario'));
                $cabeceraData['numero_comprobante'] = $this->repository->generarNumeroComprobante($idEmpresa, $cabeceraData['tipo_comprobante']);
            }

            // Preparar data de cabecera (normalizar tipo y estado a minúsculas para consistencia)
            $saveData = [
                'id_empresa' => $idEmpresa,
                'fecha_asiento' => $cabeceraData['fecha_asiento'],
                'tipo_comprobante' => strtolower(trim($cabeceraData['tipo_comprobante'] ?? 'diario')),
                'numero_comprobante' => $cabeceraData['numero_comprobante'],
                'concepto' => $cabeceraData['concepto'],
                'estado' => strtolower(trim($cabeceraData['estado'] ?? 'contabilizado')),
                'modulo_origen' => $cabeceraData['modulo_origen'] ?? 'manual',
                'id_referencia_origen' => !empty($cabeceraData['id_referencia_origen']) ? (int)$cabeceraData['id_referencia_origen'] : null,
                'total_debe' => $cabeceraData['total_debe'],
                'total_haber' => $cabeceraData['total_haber'],
                'observaciones' => $cabeceraData['observaciones'] ?? null,
            ];

            if ($isUpdate) {
                $saveData['updated_by'] = $idUsuario;
                $saveData['updated_at'] = date('Y-m-d H:i:s');
                $this->repository->updateCabecera($idAsiento, $saveData);
                
                // Auditar
                $this->logService->registrar(
                    idUsuario: $idUsuario,
                    idEmpresa: $idEmpresa,
                    accion: 'Actualizar Asiento',
                    tabla: 'asientos_contables_cabecera',
                    idRegistro: $idAsiento,
                    antes: null,
                    despues: $saveData
                );
            } else {
                $saveData['created_by'] = $idUsuario;
                $idAsiento = $this->repository->insertCabecera($saveData);
                
                // Auditar
                $this->logService->registrar(
                    idUsuario: $idUsuario,
                    idEmpresa: $idEmpresa,
                    accion: 'Crear Asiento',
                    tabla: 'asientos_contables_cabecera',
                    idRegistro: $idAsiento,
                    antes: null,
                    despues: $saveData
                );
            }

            // 4. Manejar Detalles
            if ($isUpdate) {
                $this->repository->deleteDetalles($idAsiento);
            }

            // Tercero y número de documento del origen: los módulos que arman sus líneas a mano
            // ya los mandan, pero las que vienen del builder/sincronizador llegan sin ellos y
            // los reportes (Mayores, Libro Diario) quedan con las columnas Tercero y Documento
            // en blanco. Se resuelven una sola vez por asiento y solo rellenan lo que falte.
            $docOrigen = $this->repository->getDatosDocumentoOrigen(
                $saveData['modulo_origen'],
                (int) ($saveData['id_referencia_origen'] ?? 0),
                $idEmpresa
            );

            // Centro de costo / proyecto de las cuentas (Plan de Cuentas → periodos): en los
            // asientos que generan los documentos se completan con los vigentes a la fecha del
            // asiento, solo donde la línea los trae vacíos. Los que guarda una persona (modal,
            // pestaña del documento) quedan como los dejó: ahí la sugerencia ya se aplicó en
            // pantalla y una línea vacía puede ser a propósito. Tampoco el cierre / la apertura
            // del ejercicio: saldan el total del año de cada cuenta, y ponerle el centro vigente
            // al cierre le cargaría a ese centro el saldo de todo el año.
            $esCierreApertura = in_array($saveData['modulo_origen'],
                [\App\Helpers\CierreEjercicioSql::ORIGEN_CIERRE, \App\Helpers\CierreEjercicioSql::ORIGEN_APERTURA], true);
            if (!$edicionManual && !$esCierreApertura && !empty($saveData['fecha_asiento'])) {
                $detallesData = PlanCuentaDimensionService::crear()
                    ->completarLineas($detallesData, $idEmpresa, (string) $saveData['fecha_asiento']);
            }

            foreach ($detallesData as $det) {
                $detData = [
                    'id_empresa' => $idEmpresa,
                    'id_asiento' => $idAsiento,
                    'id_cuenta_contable' => (int)$det['id_cuenta_contable'],
                    'id_centro_costo' => !empty($det['id_centro_costo']) ? (int)$det['id_centro_costo'] : null,
                    'id_proyecto' => !empty($det['id_proyecto']) ? (int)$det['id_proyecto'] : null,
                    'debe' => round((float)($det['debe'] ?? 0), 2),
                    'haber' => round((float)($det['haber'] ?? 0), 2),
                    // varchar(500): el modal manda lo que escribió el usuario; se capa por si acaso.
                    'referencia_detalle' => isset($det['referencia_detalle']) && trim((string) $det['referencia_detalle']) !== ''
                        ? mb_substr(trim((string) $det['referencia_detalle']), 0, 500) : null,
                    'documento_referencia' => $det['documento_referencia'] ?? null,
                    'id_entidad' => !empty($det['id_entidad']) ? (int)$det['id_entidad'] : null,
                    'tipo_entidad' => $det['tipo_entidad'] ?? null,
                    'created_by' => $idUsuario,
                ];

                if ($docOrigen !== null) {
                    if (empty($detData['id_entidad']) && !empty($docOrigen['id_entidad'])) {
                        $detData['id_entidad'] = $docOrigen['id_entidad'];
                        $detData['tipo_entidad'] = $docOrigen['tipo_entidad'];
                    }
                    if (trim((string) $detData['documento_referencia']) === '' && !empty($docOrigen['numero_documento'])) {
                        $detData['documento_referencia'] = $docOrigen['numero_documento'];
                    }
                }

                $this->repository->insertDetalle($detData);
            }

            // Lo guardó una persona: queda marcado para que las regeneraciones automáticas
            // posteriores (ver el corte de arriba) lo respeten.
            if ($edicionManual) {
                $this->repository->setEditadoManual($idAsiento, $idEmpresa, $idUsuario, true);
            }

            if ($managedTransaction) $pdo->commit();
            return $idAsiento;

        } catch (\Throwable $e) {
            if ($managedTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Registra la copia de un asiento de Diario. La copia es siempre un asiento manual nuevo
     * (sin documento origen ni número: se le asigna el siguiente) y debe diferir del original
     * al menos en la fecha o el concepto — ver AsientoContableRules::validarDuplicado().
     */
    public function guardarDuplicado(int $idOrigen, array $cabeceraData, array $detallesData, int $idEmpresa, int $idUsuario): int
    {
        $origen = $this->repository->getDetalleAsiento($idOrigen, $idEmpresa);
        $this->rules->validarDuplicado($origen, $cabeceraData);

        $cabeceraData['id'] = 0;
        $cabeceraData['numero_comprobante'] = '';
        $cabeceraData['tipo_comprobante'] = 'diario';
        $cabeceraData['modulo_origen'] = 'manual';
        $cabeceraData['id_referencia_origen'] = null;

        $pdo = \App\core\Database::getConnection();
        $managedTransaction = !$pdo->inTransaction();
        if ($managedTransaction) $pdo->beginTransaction();

        try {
            $idNuevo = $this->guardarAsiento($cabeceraData, $detallesData, $idEmpresa, $idUsuario, true);

            $this->logService->registrar(
                idUsuario: $idUsuario,
                idEmpresa: $idEmpresa,
                accion: 'Duplicar Asiento',
                tabla: 'asientos_contables_cabecera',
                idRegistro: $idNuevo,
                antes: [
                    'id' => $idOrigen,
                    'numero_comprobante' => $origen['numero_comprobante'] ?? null,
                    'fecha_asiento' => $origen['fecha_asiento'] ?? null,
                    'concepto' => $origen['concepto'] ?? null,
                ],
                despues: [
                    'id' => $idNuevo,
                    'fecha_asiento' => $cabeceraData['fecha_asiento'] ?? null,
                    'concepto' => $cabeceraData['concepto'] ?? null,
                ]
            );

            if ($managedTransaction) $pdo->commit();
            return $idNuevo;
        } catch (\Throwable $e) {
            if ($managedTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Anula el asiento de un documento que se está anulando o eliminando. Se llama DENTRO de la
     * transacción del documento y propaga cualquier error (p. ej. período contable cerrado en la
     * fecha del asiento): así el documento y su asiento cambian juntos o no cambia ninguno.
     * Antes cada módulo lo hacía tras el commit y con el error solo en error_log, y quedaban
     * documentos anulados con su asiento contabilizado ("Asiento de documento anulado" en
     * Control Bancario).
     *
     * No hace nada si no hay asiento (id 0, eliminado o de otro ambiente) o si ya está anulado.
     * $documento completa el mensaje de error: "del ingreso", "del retorno", etc.
     */
    public function anularDeDocumento(int $idAsiento, int $idEmpresa, int $idUsuario, string $documento): void
    {
        if ($idAsiento <= 0) {
            return;
        }
        $asiento = $this->repository->getDetalleAsiento($idAsiento, $idEmpresa);
        if (!$asiento || ($asiento['estado'] ?? '') === 'anulado') {
            return;
        }
        try {
            $this->anular($idAsiento, $idEmpresa, $idUsuario);
        } catch (\Throwable $e) {
            // Solo se tolera que otro proceso lo haya anulado entre la lectura y este punto.
            if (stripos($e->getMessage(), 'ya se encuentra anulado') === false) {
                throw new \Exception("No se pudo anular el asiento contable {$documento}: " . $e->getMessage(), 0, $e);
            }
        }
    }

    /**
     * Los asientos de cierre y apertura del ejercicio solo los crea y revierte el módulo
     * Cierre del Ejercicio: editarlos o anularlos desde Asientos dejaría el registro del cierre
     * apuntando a otra cosa y el año siguiente arrancando con saldos que nadie generó.
     */
    private function validarOrigenCierreEjercicio(string $moduloOrigen): void
    {
        if ($this->desdeCierreEjercicio) {
            return;
        }
        if (in_array($moduloOrigen, [\App\Helpers\CierreEjercicioSql::ORIGEN_CIERRE, \App\Helpers\CierreEjercicioSql::ORIGEN_APERTURA], true)) {
            throw new \Exception('Este asiento lo generó el Cierre del Ejercicio. Para cambiarlo, revierta el cierre desde ese módulo y vuelva a generarlo.');
        }
    }

    /**
     * Edición del asiento de APERTURA del ejercicio desde Asientos: se permite cambiar sus
     * cuentas (reclasificar un saldo, partir una línea) sin revertir el cierre, siempre que
     * el asiento siga siendo la misma apertura: vivo, mismo cierre, misma fecha, contabilizado
     * y con los mismos totales. Así el año cerrado no se toca y el cierre lo sigue
     * encontrando para revertirlo. El asiento de CIERRE (31-12, año bloqueado) y anular la
     * apertura siguen siendo exclusivos del módulo Cierre del Ejercicio.
     *
     * @return bool true si es una edición de apertura válida; false si no es una apertura.
     * @throws \Exception si es una apertura pero el cambio sale de esos límites.
     */
    private function validarEdicionApertura(array $previo, array $cabeceraData): bool
    {
        if ($this->desdeCierreEjercicio
            || ($previo['modulo_origen'] ?? '') !== \App\Helpers\CierreEjercicioSql::ORIGEN_APERTURA) {
            return false;
        }
        $msg = 'En el asiento de apertura del ejercicio solo se pueden cambiar las cuentas y las líneas; ';
        if (($previo['estado'] ?? '') === 'anulado') {
            throw new \Exception('Este asiento de apertura está anulado (se revirtió su cierre): no se puede modificar.');
        }
        if (($cabeceraData['modulo_origen'] ?? '') !== \App\Helpers\CierreEjercicioSql::ORIGEN_APERTURA
            || (int) ($cabeceraData['id_referencia_origen'] ?? 0) !== (int) ($previo['id_referencia_origen'] ?? 0)
            || strtolower(trim((string) ($cabeceraData['tipo_comprobante'] ?? ''))) !== strtolower(trim((string) ($previo['tipo_comprobante'] ?? '')))) {
            throw new \Exception($msg . 'el tipo y el origen deben quedar igual.');
        }
        if (substr((string) ($cabeceraData['fecha_asiento'] ?? ''), 0, 10) !== substr((string) ($previo['fecha_asiento'] ?? ''), 0, 10)) {
            throw new \Exception($msg . 'la fecha debe seguir siendo ' . date('d-m-Y', strtotime((string) $previo['fecha_asiento'])) . '.');
        }
        if (strtolower(trim((string) ($cabeceraData['estado'] ?? ''))) !== 'contabilizado') {
            throw new \Exception($msg . 'debe quedar contabilizado.');
        }
        if (abs((float) $cabeceraData['total_debe'] - (float) ($previo['total_debe'] ?? 0)) >= 0.005
            || abs((float) $cabeceraData['total_haber'] - (float) ($previo['total_haber'] ?? 0)) >= 0.005) {
            throw new \Exception($msg . 'los totales deben seguir siendo '
                . number_format((float) ($previo['total_debe'] ?? 0), 2, ',', '.')
                . '. Para cambiar los saldos, revierta el cierre desde Cierre del Ejercicio y vuelva a generarlo.');
        }
        return true;
    }

    /**
     * Tipo Diario / Apertura de un asiento que guarda una persona desde el modal. Lanza una
     * excepción si el tipo no corresponde. Devuelve un aviso para confirmar cuando el año ya tiene
     * otra apertura (se permiten varias: bancos en una, cartera en otra), o null si no hay nada
     * que confirmar. La que generó el Cierre del Ejercicio ya trae todos los saldos: se rechaza.
     */
    public function validarTipoManual(array $cabecera, array $detalles, int $idEmpresa): ?string
    {
        $id = (int) ($cabecera['id'] ?? 0);
        $previo = $id > 0 ? $this->repository->getDetalleAsiento($id, $idEmpresa) : null;
        if ($previo === []) {
            throw new \Exception('Asiento no encontrado.'); // no existe o es de otra empresa
        }
        $origen = (string) (($previo ?? $cabecera)['modulo_origen'] ?? '') ?: 'manual';
        $tipo = strtolower(trim((string) ($cabecera['tipo_comprobante'] ?? '')));
        $esApertura = $origen === 'manual' && $tipo === 'apertura';

        $this->rules->validarTipoManual($previo, $origen, $tipo, $esApertura
            ? $this->repository->getCodigosFueraDeBalance(array_column($detalles, 'id_cuenta_contable'), $idEmpresa)
            : []);

        $anio = (int) substr((string) ($cabecera['fecha_asiento'] ?? ''), 0, 4);
        $yaEra = $previo !== null
            && strtolower(trim((string) ($previo['tipo_comprobante'] ?? ''))) === 'apertura'
            && (int) substr((string) ($previo['fecha_asiento'] ?? ''), 0, 4) === $anio;
        if (!$esApertura || $yaEra || $anio === 0) {
            return null;
        }
        $otras = $this->repository->getAperturasDelAnio($idEmpresa, $anio, $id);
        if (!$otras) {
            return null;
        }
        $lista = implode(', ', array_map(static fn (array $a): string => $a['numero_comprobante'] . ' del '
            . date('d-m-Y', (int) strtotime((string) $a['fecha_asiento'])), array_slice($otras, 0, 5)));
        if (in_array(\App\Helpers\CierreEjercicioSql::ORIGEN_APERTURA, array_column($otras, 'modulo_origen'), true)) {
            throw new \Exception("El Cierre del Ejercicio ya generó la apertura de {$anio} ({$lista}): otra duplicaría los saldos.");
        }
        return "Ya hay un asiento de apertura en {$anio}: {$lista}. Si registra los mismos saldos, se sumarán dos veces.";
    }

    public function anular(int $idAsiento, int $idEmpresa, int $idUsuario): void
    {
        $asiento = $this->repository->getDetalleAsiento($idAsiento, $idEmpresa);
        if (!$asiento) {
            throw new \Exception('Asiento no encontrado.');
        }
        if ($asiento['estado'] === 'anulado') {
            throw new \Exception('El asiento ya se encuentra anulado.');
        }
        $this->validarOrigenCierreEjercicio((string) ($asiento['modulo_origen'] ?? ''));
        if (!empty($asiento['fecha_asiento']) && !$this->desdeCierreEjercicio) {
            $this->periodosService->validarFechaPermitida(
                (string) $asiento['fecha_asiento'],
                $idEmpresa,
                'No se puede anular el asiento: su fecha (' . $asiento['fecha_asiento']
                    . ') está en un período contable cerrado.'
            );
        }

        $pdo = \App\core\Database::getConnection();
        $managedTransaction = !$pdo->inTransaction();
        if ($managedTransaction) $pdo->beginTransaction();
        try {
            $update = [
                'estado' => 'anulado',
                'updated_by' => $idUsuario,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            $this->repository->updateEstado($idAsiento, 'anulado', $idUsuario);

            // Si el asiento pertenece a una factura de venta, desvincular el campo id_asiento_contable
            if (
                ($asiento['tipo_comprobante'] ?? '') === 'ventas' &&
                ($asiento['modulo_origen'] ?? '') === 'factura_venta' &&
                !empty($asiento['id_referencia_origen'])
            ) {
                $this->repository->desvincularAsientoVenta((int)$asiento['id_referencia_origen']);

                $this->logService->registrar(
                    idUsuario: $idUsuario,
                    idEmpresa: $idEmpresa,
                    accion: 'Desvincular Asiento de Factura Venta',
                    tabla: 'ventas_cabecera',
                    idRegistro: (int)$asiento['id_referencia_origen'],
                    antes: ['id_asiento_contable' => $idAsiento],
                    despues: ['id_asiento_contable' => null]
                );
            }

            // Si el asiento pertenece a una retención en ventas, desvincular su id_asiento_contable
            if (
                ($asiento['modulo_origen'] ?? '') === 'retencion_venta' &&
                !empty($asiento['id_referencia_origen'])
            ) {
                $this->repository->desvincularAsientoRetencionVenta((int)$asiento['id_referencia_origen']);

                $this->logService->registrar(
                    idUsuario: $idUsuario,
                    idEmpresa: $idEmpresa,
                    accion: 'Desvincular Asiento de Retención Venta',
                    tabla: 'retencion_venta_cabecera',
                    idRegistro: (int)$asiento['id_referencia_origen'],
                    antes: ['id_asiento_contable' => $idAsiento],
                    despues: ['id_asiento_contable' => null]
                );
            }

            // Si el asiento pertenece a una retención en compras, desvincular su id_asiento_contable
            if (
                ($asiento['modulo_origen'] ?? '') === 'retencion_compra' &&
                !empty($asiento['id_referencia_origen'])
            ) {
                $this->repository->desvincularAsientoRetencionCompra((int)$asiento['id_referencia_origen']);

                $this->logService->registrar(
                    idUsuario: $idUsuario,
                    idEmpresa: $idEmpresa,
                    accion: 'Desvincular Asiento de Retención Compra',
                    tabla: 'retencion_compra_cabecera',
                    idRegistro: (int)$asiento['id_referencia_origen'],
                    antes: ['id_asiento_contable' => $idAsiento],
                    despues: ['id_asiento_contable' => null]
                );
            }

            // Si el asiento pertenece a un ingreso, egreso o traspaso, desvincular su id_asiento_contable.
            // Así, si el documento sigue activo, el control de Estados Financieros lo regenerará.
            $origenDoc = $asiento['modulo_origen'] ?? '';
            if (in_array($origenDoc, ['ingreso', 'egreso', 'traspaso'], true) && !empty($asiento['id_referencia_origen'])) {
                $tablaOrigen = match ($origenDoc) {
                    'ingreso'  => 'ingresos_cabecera',
                    'egreso'   => 'egresos_cabecera',
                    'traspaso' => 'traspasos_cabecera',
                };
                match ($origenDoc) {
                    'ingreso'  => $this->repository->desvincularAsientoIngreso((int)$asiento['id_referencia_origen']),
                    'egreso'   => $this->repository->desvincularAsientoEgreso((int)$asiento['id_referencia_origen']),
                    'traspaso' => $this->repository->desvincularAsientoTraspaso((int)$asiento['id_referencia_origen']),
                };

                $this->logService->registrar(
                    idUsuario: $idUsuario,
                    idEmpresa: $idEmpresa,
                    accion: 'Desvincular Asiento de ' . ucfirst($origenDoc),
                    tabla: $tablaOrigen,
                    idRegistro: (int)$asiento['id_referencia_origen'],
                    antes: ['id_asiento_contable' => $idAsiento],
                    despues: ['id_asiento_contable' => null]
                );
            }

            // Compras, Recibos de Venta, Notas de Crédito/Débito, Liquidaciones de Compra,
            // Importaciones, Consignaciones y sus derivados (Retorno, Cambio de Producto):
            // desvincular su columna de asiento (mismo hueco que tenía nómina — ver el bloque de
            // abajo y egresos-compras-cxp-contrapartida-faltante). Se reutiliza el mapa fijo
            // DocumentoOrigenAsiento (tabla + columna) en vez de repetir un método por módulo.
            $origenesConMapaGenerico = [
                'compra', 'recibo_venta', 'nota_credito', 'nota_debito',
                'liquidacion_compra', 'importacion', 'consignacion_venta', 'retorno_cv', 'cambio_producto_cv',
                'FACTURACION_CV',
            ];
            if (in_array($origenDoc, $origenesConMapaGenerico, true) && !empty($asiento['id_referencia_origen'])) {
                $doc = \App\Helpers\DocumentoOrigenAsiento::paraModulo($origenDoc);
                if ($doc !== null) {
                    $this->repository->desvincularAsientoGenerico($doc['tabla'], $doc['col_asiento'], (int) $asiento['id_referencia_origen']);

                    $this->logService->registrar(
                        idUsuario: $idUsuario,
                        idEmpresa: $idEmpresa,
                        accion: 'Desvincular Asiento de ' . ($doc['etiqueta'] ?? ucfirst($origenDoc)),
                        tabla: $doc['tabla'],
                        idRegistro: (int) $asiento['id_referencia_origen'],
                        antes: [$doc['col_asiento'] => $idAsiento],
                        despues: [$doc['col_asiento'] => null]
                    );
                }
            }

            // Ajuste de inventario: el "documento" es la fila del kardex. Se desvincula para que,
            // si el ajuste sigue vigente, la sincronización lo vuelva a contabilizar.
            if ($origenDoc === 'ajuste_inventario' && !empty($asiento['id_referencia_origen'])) {
                $this->repository->desvincularAsientoGenerico('inventario_kardex', 'id_asiento_contable', (int) $asiento['id_referencia_origen']);
                $this->logService->registrar(
                    idUsuario: $idUsuario,
                    idEmpresa: $idEmpresa,
                    accion: 'Desvincular Asiento de Ajuste de inventario',
                    tabla: 'inventario_kardex',
                    idRegistro: (int) $asiento['id_referencia_origen'],
                    antes: ['id_asiento_contable' => $idAsiento],
                    despues: ['id_asiento_contable' => null]
                );
            }

            // Si el asiento pertenece a un rol de nómina, desvincular rol_cabecera.id_asiento.
            // Un rol MENSUAL puede tener VARIOS asientos activos a la vez (modo por empleado —
            // ver RolAsientoService::contabilizar), así que se desvincula sin condicionar a que
            // este id sea justo el que tenía guardado: cualquier anulación de un asiento de este
            // rol debe dejarlo marcado como pendiente en SincronizadorAsientosService (que solo
            // mira si id_asiento es NULL o quedó desactualizado); al recontabilizar, el rol
            // reconcilia solo qué otros asientos siguen vigentes (no los duplica).
            if (($asiento['modulo_origen'] ?? '') === 'nomina' && !empty($asiento['id_referencia_origen'])) {
                (new RolPagoRepository())->setIdAsiento((int) $asiento['id_referencia_origen'], null);

                $this->logService->registrar(
                    idUsuario: $idUsuario,
                    idEmpresa: $idEmpresa,
                    accion: 'Desvincular Asiento de Rol de Pagos',
                    tabla: 'rol_cabecera',
                    idRegistro: (int) $asiento['id_referencia_origen'],
                    antes: ['id_asiento' => $idAsiento],
                    despues: ['id_asiento' => null]
                );
            }

            $this->logService->registrar(
                idUsuario: $idUsuario,
                idEmpresa: $idEmpresa,
                accion: 'Anular Asiento',
                tabla: 'asientos_contables_cabecera',
                idRegistro: $idAsiento,
                antes: ['estado' => $asiento['estado']],
                despues: $update
            );

            if ($managedTransaction) $pdo->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Restablece un asiento anulado a 'contabilizado'. Solo permitido para asientos de
     * tipo Diario (los demás se regeneran desde su documento de origen, no se reactivan a mano).
     */
    public function restablecer(int $idAsiento, int $idEmpresa, int $idUsuario): void
    {
        $asiento = $this->repository->getDetalleAsiento($idAsiento, $idEmpresa);
        if (!$asiento) {
            throw new \Exception('Asiento no encontrado.');
        }
        if (($asiento['estado'] ?? '') !== 'anulado') {
            throw new \Exception('Solo se puede restablecer un asiento que esté anulado.');
        }
        if (strtolower(trim($asiento['tipo_comprobante'] ?? '')) !== 'diario') {
            throw new \Exception('Solo los asientos de tipo Diario se pueden restablecer a contabilizado.');
        }
        if (!empty($asiento['fecha_asiento'])) {
            $this->periodosService->validarFechaPermitida(
                (string) $asiento['fecha_asiento'],
                $idEmpresa,
                'No se puede restablecer el asiento: su fecha (' . $asiento['fecha_asiento']
                    . ') está en un período contable cerrado.'
            );
        }

        $pdo = \App\core\Database::getConnection();
        $managedTransaction = !$pdo->inTransaction();
        if ($managedTransaction) $pdo->beginTransaction();
        try {
            $this->repository->updateEstado($idAsiento, 'contabilizado', $idUsuario);

            $this->logService->registrar(
                idUsuario: $idUsuario,
                idEmpresa: $idEmpresa,
                accion: 'Restablecer Asiento',
                tabla: 'asientos_contables_cabecera',
                idRegistro: $idAsiento,
                antes: ['estado' => 'anulado'],
                despues: ['estado' => 'contabilizado']
            );

            if ($managedTransaction) $pdo->commit();
        } catch (\Throwable $e) {
            if ($managedTransaction && $pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }
}
