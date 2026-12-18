<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\AuditoriaContableRepository;
use App\Rules\modulos\AuditoriaContableRules;
use App\Services\LogSistemaService;

/**
 * Service del módulo Auditoría Contable.
 *
 * Orquesta:
 *  - La ejecución de la auditoría (corre los chequeos del repository, hace el
 *    upsert de incidencias preservando la revisión del usuario, resuelve las que
 *    ya no aplican y registra la corrida).
 *  - Las acciones de corrección por fila (generar faltante, anular duplicado,
 *    corregir ambiente incoherente).
 *  - La regeneración masiva por origen (anula + desvincula respetando períodos
 *    cerrados y vuelve a generar vía el SincronizadorAsientosService/servicios de origen).
 *
 * Todo cambio de datos va en transacción y se audita en log_sistema.
 */
class AuditoriaContableService
{
    public function __construct(
        private AuditoriaContableRepository $repo,
        private AuditoriaContableRules $rules,
        private LogSistemaService $log
    ) {}

    // ==================================================================
    //  EJECUCIÓN DE LA AUDITORÍA
    // ==================================================================

    /**
     * Corre la auditoría sobre el ambiente activo de la empresa y sincroniza la
     * tabla de incidencias. Devuelve el resumen por tipo + totales de la corrida.
     *
     * @param string|null $soloOrigen Limita a un modulo_origen (opcional).
     * @param string|null $fechaDesde Acota la auditoría por fecha (AAAA-MM-DD).
     * @param string|null $fechaHasta Idem.
     */
    public function ejecutarAuditoria(int $idEmpresa, int $idUsuario, ?string $soloOrigen = null,
        ?string $fechaDesde = null, ?string $fechaHasta = null): array
    {
        $this->rules->validarRango($fechaDesde, $fechaHasta);
        $ambiente = $this->repo->getAmbienteEmpresa($idEmpresa);

        $this->repo->beginTransaction();
        try {
            $abiertas  = $this->repo->getIncidenciasAbiertas($idEmpresa, $ambiente, $fechaDesde, $fechaHasta);
            $hallazgos = $this->repo->detectarTodos($idEmpresa, $soloOrigen, $fechaDesde, $fechaHasta);

            // Devengado de suscripciones (NIIF 15): asiento vs cronograma, meses sin devengar y
            // cronograma vs mayor. Solo si ya se aplicó el SQL que admite el tipo de hallazgo; un
            // fallo aquí no detiene el resto de la auditoría.
            $devengoRevisado = false;
            if ($this->repo->aceptaTipoHallazgo('devengo_suscripcion')) {
                try {
                    $hallazgos = array_merge($hallazgos, SuscripcionDevengoService::crear()
                        ->hallazgosAuditoria($idEmpresa, $ambiente, $soloOrigen, $fechaDesde, $fechaHasta));
                    $devengoRevisado = true;
                } catch (\Throwable $eDev) {
                    \App\Services\ErrorLogService::registrar($eDev, ['ruta' => static::class, 'accion' => 'ejecutarAuditoria#devengo_suscripcion']);
                }
            }

            $clavesVigentes = [];
            foreach ($hallazgos as $h) {
                $this->repo->upsertIncidencia($idEmpresa, $ambiente, $h, $idUsuario);
                $clavesVigentes[$this->repo->claveLogica($h)] = true;
            }

            // Resolver las incidencias abiertas que ya no fueron detectadas.
            // Si la corrida es de un solo origen, solo se tocan las de ese origen.
            $idsResolver = [];
            foreach ($abiertas as $clave => $id) {
                if (isset($clavesVigentes[$clave])) {
                    continue;
                }
                // Si la revisión del devengado no corrió, sus incidencias no se dan por resueltas.
                if (!$devengoRevisado && str_starts_with($clave, 'devengo_suscripcion|')) {
                    continue;
                }
                if ($soloOrigen !== null) {
                    $partes = explode('|', $clave);
                    if (($partes[1] ?? '') !== $soloOrigen) {
                        continue;
                    }
                }
                $idsResolver[] = $id;
            }
            $resueltas = $this->repo->marcarResueltas($idsResolver, $idUsuario);

            // Completa número/entidad en incidencias antiguas (las resueltas ya no se re-detectan).
            $this->repo->backfillDatosDocumento($idEmpresa, $ambiente);

            $corridaId = $this->repo->registrarCorrida([
                'id_empresa'       => $idEmpresa,
                'tipo_ambiente'    => $ambiente,
                'tipo_corrida'     => 'auditoria',
                'modulo_origen'    => $soloOrigen,
                'fecha_desde'      => $fechaDesde,
                'fecha_hasta'      => $fechaHasta,
                'total_detectadas' => count($hallazgos),
                'estado'           => 'ok',
                'mensaje'          => $resueltas > 0 ? "{$resueltas} incidencia(s) resuelta(s)." : null,
            ], $idUsuario);

            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_ejecutada',
            'auditoria_contable_corridas', $corridaId, null,
            ['detectadas' => count($hallazgos), 'resueltas' => $resueltas, 'origen' => $soloOrigen]);

        return [
            'corrida_id'  => $corridaId,
            'detectadas'  => count($hallazgos),
            'resueltas'   => $resueltas,
            'resumen'     => $this->repo->getResumenPorTipo($idEmpresa, $ambiente),
        ];
    }

    // ==================================================================
    //  REVISIÓN MANUAL
    // ==================================================================

    public function marcarRevision(int $idIncidencia, int $idEmpresa, int $idUsuario, string $estadoRevision, ?string $nota): void
    {
        $this->rules->validarEstadoRevision($estadoRevision);

        $inc = $this->repo->getIncidenciaPorId($idIncidencia, $idEmpresa);
        if ($inc === null) {
            throw new \Exception('Incidencia no encontrada.');
        }

        $this->repo->actualizarRevision($idIncidencia, $idEmpresa, $estadoRevision, $nota, $idUsuario);

        $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_marcar_revision',
            'auditoria_contable_incidencias', $idIncidencia,
            ['estado_revision' => $inc['estado_revision']],
            ['estado_revision' => $estadoRevision, 'nota' => $nota]);
    }

    // ==================================================================
    //  ACCIONES DE CORRECCIÓN POR FILA
    // ==================================================================

    /** Genera el asiento faltante de una incidencia y re-audita el origen. */
    public function generarFaltante(int $idIncidencia, int $idEmpresa, int $idUsuario): void
    {
        $inc = $this->repo->getIncidenciaPorId($idIncidencia, $idEmpresa);
        if ($inc === null) {
            throw new \Exception('Incidencia no encontrada.');
        }
        if ($inc['tipo_hallazgo'] !== 'faltante') {
            throw new \Exception('La incidencia no es de tipo «faltante».');
        }
        if (empty($inc['id_documento'])) {
            throw new \Exception('La incidencia no tiene documento asociado.');
        }

        $origen = (string) $inc['modulo_origen'];
        $this->rules->validarOrigen($origen, $this->repo->getOrigenes());

        $svc = $this->serviceParaOrigen($origen);
        $svc->procesarAsientoContablePorSincronizacion((int) $inc['id_documento']);

        $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_generar_faltante',
            $origen, (int) $inc['id_documento'], null, ['incidencia' => $idIncidencia]);

        // Refrescar incidencias del origen tras generar.
        $this->ejecutarAuditoria($idEmpresa, $idUsuario, $origen);
    }

    /** Anula lógicamente un asiento duplicado (el usuario elige cuál) y re-audita. */
    public function anularDuplicado(int $idAsiento, int $idEmpresa, int $idUsuario): void
    {
        // Se lee ANTES de anular (anularAsiento lo marca eliminado=true) para poder limpiar
        // después su fila de ventas_costeo_seguimiento si es un origen con costeo de ventas.
        $info = (new \App\repositories\modulos\AsientoContableRepository())
            ->getDetalleAsiento($idAsiento, $idEmpresa);

        $this->repo->beginTransaction();
        try {
            $this->repo->anularAsiento($idAsiento, $idEmpresa, $idUsuario);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        if ($info) {
            $this->limpiarSeguimientoCosteo(
                (string) ($info['modulo_origen'] ?? ''),
                (int) ($info['id_referencia_origen'] ?? 0),
                $idEmpresa,
                $idUsuario
            );
        }

        $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_anular_duplicado',
            'asientos_contables_cabecera', $idAsiento, null, null);

        $this->ejecutarAuditoria($idEmpresa, $idUsuario);
    }

    /**
     * Elimina (anula) el asiento de UNA incidencia de tipo «huérfano»: su documento de origen
     * ya no existe o fue eliminado, así que el asiento no debe seguir sumando en los reportes.
     */
    public function eliminarHuerfano(int $idIncidencia, int $idEmpresa, int $idUsuario): void
    {
        $inc = $this->repo->getIncidenciaPorId($idIncidencia, $idEmpresa);
        if (!$inc) {
            throw new \Exception('Incidencia no encontrada.');
        }
        // Mismo remedio para dos hallazgos distintos: el asiento sobra porque su documento
        // ya no existe (huérfano) o porque el documento fue anulado (estado incoherente).
        if (!in_array($inc['tipo_hallazgo'] ?? '', ['huerfano', 'estado_incoherente'], true)) {
            throw new \Exception('Esta acción solo aplica a incidencias de tipo «huérfano» o «estado incoherente».');
        }
        $idAsiento = (int) ($inc['id_asiento'] ?? 0);
        if ($idAsiento <= 0) {
            throw new \Exception('La incidencia no tiene un asiento asociado.');
        }

        $this->repo->beginTransaction();
        try {
            $this->repo->anularAsiento($idAsiento, $idEmpresa, $idUsuario);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        $this->limpiarSeguimientoCosteo(
            (string) ($inc['modulo_origen'] ?? ''),
            (int) ($inc['id_documento'] ?? 0),
            $idEmpresa,
            $idUsuario
        );

        $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_eliminar_huerfano',
            'asientos_contables_cabecera', $idAsiento, null, null);

        $this->ejecutarAuditoria($idEmpresa, $idUsuario);
    }

    /**
     * Elimina (anula) TODOS los asientos huérfanos detectados, opcionalmente acotados por
     * origen y rango de fechas. Devuelve cuántos se eliminaron y cuántos fallaron.
     */
    public function eliminarHuerfanosMasivo(int $idEmpresa, int $idUsuario, ?string $origen = null,
        ?string $fechaDesde = null, ?string $fechaHasta = null): array
    {
        $this->rules->validarRango($fechaDesde, $fechaHasta);

        $huerfanos = $this->repo->getHuerfanosParaEliminar($idEmpresa, $origen, $fechaDesde, $fechaHasta);
        if (empty($huerfanos)) {
            return ['eliminados' => 0, 'errores' => 0, 'mensajes' => []];
        }

        $ok = 0;
        $fallos = [];          // motivo => [id_asiento, ...]
        $infoPorAsiento = [];  // id_asiento => ['id_documento'=>int, 'modulo_origen'=>string]
        foreach ($huerfanos as $h) {
            $idAsiento = (int) $h['id_asiento'];
            $infoPorAsiento[$idAsiento] = [
                'id_documento'  => (int) ($h['id_documento'] ?? 0),
                'modulo_origen' => (string) ($h['modulo_origen'] ?? ''),
            ];
            try {
                $this->repo->beginTransaction();
                $this->repo->anularAsiento($idAsiento, $idEmpresa, $idUsuario);
                $this->repo->commit();
                $this->limpiarSeguimientoCosteo(
                    $infoPorAsiento[$idAsiento]['modulo_origen'],
                    $infoPorAsiento[$idAsiento]['id_documento'],
                    $idEmpresa,
                    $idUsuario
                );
                $ok++;
            } catch (\Throwable $e) {
                $this->repo->rollBack();
                $motivo = trim($e->getMessage()) ?: 'Error no especificado';
                $fallos[$motivo][] = $idAsiento;
            }
        }

        // El documento de origen de un huérfano ya no existe o fue eliminado (por eso el asiento
        // quedó huérfano), pero puede seguir teniendo su número (soft-delete) — se resuelve por
        // origen para mostrar "001-001-000000123" en vez del id interno del asiento en el aviso.
        $idsDocPorOrigen = [];
        foreach ($infoPorAsiento as $info) {
            if ($info['id_documento'] > 0 && $info['modulo_origen'] !== '') {
                $idsDocPorOrigen[$info['modulo_origen']][] = $info['id_documento'];
            }
        }
        $numerosPorOrigen = [];
        foreach ($idsDocPorOrigen as $origenH => $idsDoc) {
            $numerosPorOrigen[$origenH] = $this->repo->getDatosDocumentos($origenH, array_unique($idsDoc));
        }

        $mensajes = [];
        $errores = 0;
        foreach ($fallos as $motivo => $ids) {
            $errores += count($ids);
            $muestra = array_slice($ids, 0, 5);
            $etiquetas = array_map(function ($idAsiento) use ($infoPorAsiento, $numerosPorOrigen) {
                $info = $infoPorAsiento[$idAsiento] ?? null;
                $num  = $info !== null
                    ? trim((string) ($numerosPorOrigen[$info['modulo_origen']][$info['id_documento']]['numero'] ?? ''))
                    : '';
                return $num !== '' ? $num : ('asiento #' . $idAsiento);
            }, $muestra);
            $resto = count($ids) - count($muestra);
            $lista = implode(', ', $etiquetas) . ($resto > 0 ? ' y ' . $resto . ' más' : '');
            $mensajes[] = count($ids) . " asiento(s) — «{$motivo}» — {$lista}";
        }

        $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_eliminar_huerfanos_masivo',
            'asientos_contables_cabecera', null, null, ['eliminados' => $ok, 'errores' => $errores]);

        $this->ejecutarAuditoria($idEmpresa, $idUsuario, $origen, $fechaDesde, $fechaHasta);

        return ['eliminados' => $ok, 'errores' => $errores, 'mensajes' => $mensajes];
    }

    /** Corrige el ambiente de un asiento heredándolo del documento y re-audita. */
    public function corregirAmbiente(int $idIncidencia, int $idEmpresa, int $idUsuario): void
    {
        $inc = $this->repo->getIncidenciaPorId($idIncidencia, $idEmpresa);
        if ($inc === null) {
            throw new \Exception('Incidencia no encontrada.');
        }
        if ($inc['tipo_hallazgo'] !== 'ambiente_incoherente') {
            throw new \Exception('La incidencia no es de tipo «ambiente incoherente».');
        }
        if (empty($inc['id_asiento'])) {
            throw new \Exception('La incidencia no tiene asiento asociado.');
        }

        $origen = (string) $inc['modulo_origen'];
        $n = $this->repo->corregirAmbienteAsiento((int) $inc['id_asiento'], $origen, $idEmpresa, $idUsuario);

        $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_corregir_ambiente',
            'asientos_contables_cabecera', (int) $inc['id_asiento'], null, ['filas' => $n]);

        $this->ejecutarAuditoria($idEmpresa, $idUsuario, $origen);
    }

    // ==================================================================
    //  REGENERACIÓN MASIVA
    // ==================================================================

    /** Documentos que procesa cada lote de regeneración (una petición del navegador). */
    public const LOTE_REGENERACION = 25;

    /** Tope de vueltas del bucle de regenerarMasivo(); salvaguarda contra un lote que no avance. */
    private const MAX_LOTES = 2000;

    /**
     * Dimensiona una corrida de regeneración: por cada origen a procesar informa cuántos
     * asientos se van a rehacer y cuántos quedan fuera por caer en período cerrado.
     * Devuelve además el `id_maximo`, la «foto» del último asiento existente: los lotes
     * solo tocan asientos anteriores a ese id, así lo que la corrida genera no se reprocesa.
     *
     * @param string|null $origen Un origen concreto, o null/'' para TODOS los regenerables.
     */
    public function planRegeneracion(int $idEmpresa, ?string $origen = null, ?string $fechaDesde = null, ?string $fechaHasta = null): array
    {
        $this->rules->validarRango($fechaDesde, $fechaHasta);

        $regenerables = $this->repo->getOrigenesRegenerables();
        $origenes = ($origen !== null && $origen !== '') ? [$origen] : $regenerables;

        $plan = [];
        $total = 0;
        $cerrados = 0;
        foreach ($origenes as $o) {
            $this->rules->validarRegeneracion($o, $regenerables, $fechaDesde, $fechaHasta);
            $c = $this->repo->contarAsientosDeOrigen($idEmpresa, $o, $fechaDesde, $fechaHasta);
            $plan[]    = ['origen' => $o, 'pendientes' => $c['pendientes'], 'cerrados' => $c['cerrados']];
            $total    += $c['pendientes'];
            $cerrados += $c['cerrados'];
        }

        return [
            'origenes'  => $plan,
            'total'     => $total,
            'cerrados'  => $cerrados,
            'lote'      => self::LOTE_REGENERACION,
            'id_maximo' => $this->repo->getMaxIdAsiento($idEmpresa),
        ];
    }

    /**
     * Procesa UN lote de la regeneración de un origen: anula + desvincula hasta `$limite`
     * asientos y los vuelve a generar. Está pensado para llamarse en cadena desde la UI,
     * de modo que una corrida grande no dependa del max_execution_time.
     *
     * Fase 1 (transacción atómica): anula los asientos del lote y desvincula sus documentos.
     * Fase 2 (idempotente): regenera vía el Service del origen, cada documento en su
     *   propia transacción. Un documento que falla no aborta el lote.
     *
     * Los asientos en período cerrado se excluyen en la consulta (no se anulan nunca) y
     * los cuenta `planRegeneracion()` como omitidos.
     */
    public function regenerarLote(int $idEmpresa, int $idUsuario, string $origen, ?string $fechaDesde = null,
        ?string $fechaHasta = null, int $limite = self::LOTE_REGENERACION, ?int $idMaximo = null): array
    {
        $this->rules->validarRegeneracion($origen, $this->repo->getOrigenesRegenerables(), $fechaDesde, $fechaHasta);
        $limite = max(1, min(200, $limite));

        $asientos = $this->repo->getAsientosDeOrigen($idEmpresa, $origen, $fechaDesde, $fechaHasta, $limite, $idMaximo);
        if (empty($asientos)) {
            return ['procesados' => 0, 'anulados' => 0, 'regenerados' => 0, 'errores' => 0,
                    'restantes' => 0, 'mensajes' => []];
        }

        // Fase 1: anular + desvincular el lote (atómica).
        $docs     = [];
        $anulados = 0;
        $this->repo->beginTransaction();
        try {
            foreach ($asientos as $a) {
                $this->repo->anularAsiento((int) $a['id'], $idEmpresa, $idUsuario);
                if (!empty($a['id_referencia_origen'])) {
                    // Clave del array: un documento con varios asientos se regenera una sola vez.
                    $docs[(int) $a['id_referencia_origen']] = true;
                    $this->repo->desvincularDocumento($origen, (int) $a['id_referencia_origen'], $idEmpresa);
                }
                $anulados++;
            }
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        // Fase 2: regenerar. Los fallos se agrupan por motivo real, como en el Sincronizador.
        $regenerados = 0;
        $fallos      = [];
        if (!empty($docs)) {
            $svc = $this->serviceParaOrigen($origen);
            foreach (array_keys($docs) as $idDoc) {
                try {
                    $svc->procesarAsientoContablePorSincronizacion($idDoc);
                    $regenerados++;
                } catch (\Throwable $e) {
                    $motivo = trim($e->getMessage()) ?: 'Error no especificado (' . get_class($e) . ')';
                    $fallos[$motivo][] = $idDoc;
                }
            }
        }

        // Número de documento (serie-secuencial) de los que fallaron, para el aviso — mismo
        // origen para todo el lote, así que basta una sola resolución en bloque.
        $idsFallidos = [];
        foreach ($fallos as $ids) {
            $idsFallidos = array_merge($idsFallidos, $ids);
        }
        $numeros = !empty($idsFallidos)
            ? $this->repo->getDatosDocumentos($origen, array_unique($idsFallidos))
            : [];

        $mensajes = [];
        $errores  = 0;
        foreach ($fallos as $motivo => $ids) {
            $errores += count($ids);
            $muestra = array_slice($ids, 0, 5);
            $etiquetas = array_map(function ($idDoc) use ($numeros) {
                $num = trim((string) ($numeros[$idDoc]['numero'] ?? ''));
                return $num !== '' ? $num : ('#' . $idDoc);
            }, $muestra);
            $resto = count($ids) - count($muestra);
            $lista = implode(', ', $etiquetas) . ($resto > 0 ? ' y ' . $resto . ' más' : '');
            $mensajes[] = count($ids) . " documento(s) con error — «{$motivo}» — {$lista}";
        }

        return [
            'procesados'  => count($docs),
            'anulados'    => $anulados,
            'regenerados' => $regenerados,
            'errores'     => $errores,
            'restantes'   => $this->repo->contarAsientosDeOrigen($idEmpresa, $origen, $fechaDesde, $fechaHasta, $idMaximo)['pendientes'],
            'mensajes'    => $mensajes,
        ];
    }

    // ==================================================================
    //  ANULACIÓN MASIVA (sin regenerar)
    // ==================================================================

    /**
     * Dimensiona una corrida de ANULACIÓN: igual que planRegeneracion(), pero admite
     * cualquier origen (no solo los regenerables), porque anular no necesita que el
     * Service del módulo sepa rehacer el asiento.
     *
     * A diferencia de la regeneración, aquí los documentos quedan SIN contabilidad:
     * es un paso previo deliberado a re-generar o re-migrar.
     */
    public function planAnulacion(int $idEmpresa, ?string $origen = null, ?string $fechaDesde = null, ?string $fechaHasta = null): array
    {
        $this->rules->validarRango($fechaDesde, $fechaHasta);

        $todos    = $this->repo->getOrigenes();
        $origenes = ($origen !== null && $origen !== '') ? [$origen] : $todos;

        $plan = [];
        $total = 0;
        $cerrados = 0;
        foreach ($origenes as $o) {
            if (!$this->repo->esOrigenValido($o)) {
                throw new \Exception("Origen no válido: «{$o}».");
            }
            $c = $this->repo->contarAsientosDeOrigen($idEmpresa, $o, $fechaDesde, $fechaHasta);
            $plan[]    = ['origen' => $o, 'pendientes' => $c['pendientes'], 'cerrados' => $c['cerrados']];
            $total    += $c['pendientes'];
            $cerrados += $c['cerrados'];
        }

        return [
            'origenes'  => $plan,
            'total'     => $total,
            'cerrados'  => $cerrados,
            'lote'      => self::LOTE_REGENERACION,
            'id_maximo' => $this->repo->getMaxIdAsiento($idEmpresa),
        ];
    }

    /**
     * Procesa UN lote de anulación: anula (soft-delete reversible) hasta `$limite` asientos
     * del origen y desvincula sus documentos. NO regenera nada — es la fase 1 de
     * regenerarLote() por separado.
     *
     * Los asientos de tipo Diario y los de período cerrado quedan excluidos por la propia
     * consulta del repositorio (nunca se tocan).
     */
    public function anularLote(int $idEmpresa, int $idUsuario, string $origen, ?string $fechaDesde = null,
        ?string $fechaHasta = null, int $limite = self::LOTE_REGENERACION, ?int $idMaximo = null): array
    {
        if (!$this->repo->esOrigenValido($origen)) {
            throw new \Exception("Origen no válido: «{$origen}».");
        }
        $this->rules->validarRango($fechaDesde, $fechaHasta);
        $limite = max(1, min(200, $limite));

        $asientos = $this->repo->getAsientosDeOrigen($idEmpresa, $origen, $fechaDesde, $fechaHasta, $limite, $idMaximo);
        if (empty($asientos)) {
            return ['anulados' => 0, 'documentos' => 0, 'restantes' => 0];
        }

        $docs     = [];
        $anulados = 0;
        $this->repo->beginTransaction();
        try {
            foreach ($asientos as $a) {
                $this->repo->anularAsiento((int) $a['id'], $idEmpresa, $idUsuario);
                if (!empty($a['id_referencia_origen'])) {
                    $docs[(int) $a['id_referencia_origen']] = true;
                    $this->repo->desvincularDocumento($origen, (int) $a['id_referencia_origen'], $idEmpresa);
                }
                $anulados++;
            }
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        return [
            'anulados'   => $anulados,
            'documentos' => count($docs),
            'restantes'  => $this->repo->contarAsientosDeOrigen($idEmpresa, $origen, $fechaDesde, $fechaHasta, $idMaximo)['pendientes'],
        ];
    }

    /**
     * Anula y vuelve a generar todos los asientos de un origen (opcionalmente
     * acotado por rango de fechas), respetando los períodos contables cerrados.
     * Corre los lotes en cadena dentro de la misma petición: sirve para volúmenes
     * chicos o para invocarlo por CLI; desde la UI se prefiere lote a lote.
     */
    public function regenerarMasivo(int $idEmpresa, int $idUsuario, string $origen, ?string $fechaDesde = null, ?string $fechaHasta = null): array
    {
        // Solo se ofrecen (y aceptan) orígenes cuyo Service sabe regenerar el asiento.
        $this->rules->validarRegeneracion($origen, $this->repo->getOrigenesRegenerables(), $fechaDesde, $fechaHasta);

        $ambiente = $this->repo->getAmbienteEmpresa($idEmpresa);
        $conteo   = $this->repo->contarAsientosDeOrigen($idEmpresa, $origen, $fechaDesde, $fechaHasta);
        $idMaximo = $this->repo->getMaxIdAsiento($idEmpresa);

        $anulados = 0;
        $regenerados = 0;
        $errores = 0;
        $mensajes = [];
        $vueltas = 0;

        while ($vueltas++ < self::MAX_LOTES) {
            $r = $this->regenerarLote($idEmpresa, $idUsuario, $origen, $fechaDesde, $fechaHasta,
                self::LOTE_REGENERACION, $idMaximo);
            if ($r['procesados'] === 0 && $r['anulados'] === 0) {
                break;
            }
            $anulados    += $r['anulados'];
            $regenerados += $r['regenerados'];
            $errores     += $r['errores'];
            $mensajes     = array_merge($mensajes, $r['mensajes']);
            if ($r['restantes'] === 0) {
                break;
            }
        }

        $omitidos = $conteo['cerrados'];
        $estado   = $errores > 0 ? 'parcial' : 'ok';
        $mensaje  = "Anulados: {$anulados}, Regenerados: {$regenerados}, Omitidos (período cerrado): {$omitidos}";
        if ($errores > 0) {
            $mensaje .= ", Errores al regenerar: {$errores} (revise la configuración de cuentas).";
        }

        $corridaId = $this->repo->registrarCorrida([
            'id_empresa'        => $idEmpresa,
            'tipo_ambiente'     => $ambiente,
            'tipo_corrida'      => 'regeneracion',
            'modulo_origen'     => $origen,
            'fecha_desde'       => $fechaDesde,
            'fecha_hasta'       => $fechaHasta,
            'total_documentos'  => $conteo['pendientes'] + $omitidos,
            'total_anulados'    => $anulados,
            'total_regenerados' => $regenerados,
            'total_omitidos'    => $omitidos,
            'estado'            => $estado,
            'mensaje'           => $mensaje,
        ], $idUsuario);

        $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_regeneracion_masiva',
            $origen, $corridaId, null,
            ['anulados' => $anulados, 'regenerados' => $regenerados, 'omitidos' => $omitidos, 'errores' => $errores]);

        // Re-auditar el origen para reflejar el nuevo estado.
        $this->ejecutarAuditoria($idEmpresa, $idUsuario, $origen);

        return [
            'corrida_id'  => $corridaId,
            'anulados'    => $anulados,
            'regenerados' => $regenerados,
            'omitidos'    => $omitidos,
            'errores'     => $errores,
            'estado'      => $estado,
            'mensaje'     => $mensaje,
            'mensajes'    => $mensajes,
        ];
    }

    /**
     * Genera los asientos de los documentos vigentes que NUNCA tuvieron uno (no se
     * regeneran los existentes). Es el mismo motor que corre al abrir Estados Financieros.
     * Se usa como paso final de la regeneración total, para que no queden documentos sin
     * contabilizar. Nunca toca asientos de tipo Diario: solo crea los que faltan.
     */
    public function generarFaltantes(int $idEmpresa, int $idUsuario): array
    {
        $svc = new SincronizadorAsientosService();
        $svc->sincronizar($idEmpresa, $idUsuario);

        return [
            'generados' => $svc->getGenerados(),
            'avisos'    => $svc->getWarnings(),
        ];
    }

    /**
     * Deja constancia de una corrida de regeneración ejecutada por lotes desde la UI
     * (los totales los acumula el controlador a lo largo de la cadena de lotes) y la
     * registra en log_sistema.
     */
    public function registrarCorridaRegeneracion(int $idEmpresa, int $idUsuario, array $totales,
        ?string $origen = null, ?string $fechaDesde = null, ?string $fechaHasta = null): int
    {
        $errores  = (int) ($totales['errores'] ?? 0);
        $estado   = $errores > 0 ? 'parcial' : 'ok';
        $mensaje  = "Anulados: " . (int) ($totales['anulados'] ?? 0)
                  . ", Regenerados: " . (int) ($totales['regenerados'] ?? 0)
                  . ", Omitidos (período cerrado): " . (int) ($totales['omitidos'] ?? 0);
        if (isset($totales['faltantes'])) {
            $mensaje .= ", Faltantes generados: " . (int) $totales['faltantes'];
        }
        if ($errores > 0) {
            $mensaje .= ", Errores: {$errores} (revise la configuración de cuentas).";
        }
        if (!empty($totales['mensaje_extra'])) {
            $mensaje .= ' ' . $totales['mensaje_extra'];
        }

        $corridaId = $this->repo->registrarCorrida([
            'id_empresa'        => $idEmpresa,
            'tipo_ambiente'     => $this->repo->getAmbienteEmpresa($idEmpresa),
            'tipo_corrida'      => 'regeneracion',
            'modulo_origen'     => $origen,   // NULL = todos los orígenes
            'fecha_desde'       => $fechaDesde,
            'fecha_hasta'       => $fechaHasta,
            'total_documentos'  => (int) ($totales['total'] ?? 0),
            'total_anulados'    => (int) ($totales['anulados'] ?? 0),
            'total_regenerados' => (int) ($totales['regenerados'] ?? 0),
            'total_omitidos'    => (int) ($totales['omitidos'] ?? 0),
            'estado'            => $estado,
            'mensaje'           => $mensaje,
        ], $idUsuario);

        $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_regeneracion_total',
            $origen ?? 'todos_los_origenes', $corridaId, null, $totales);

        return $corridaId;
    }

    /**
     * Regenera el asiento de UN solo documento (corrección de un clic para
     * monto_no_coincide, descuadrado y cab_vs_detalle): anula los asientos vivos
     * de ese documento y lo vuelve a generar con la configuración actual.
     * Aborta si algún asiento del documento cae en un período cerrado.
     */
    public function regenerarDocumento(int $idIncidencia, int $idEmpresa, int $idUsuario): array
    {
        $inc = $this->repo->getIncidenciaPorId($idIncidencia, $idEmpresa);
        if ($inc === null) {
            throw new \Exception('Incidencia no encontrada.');
        }
        $origen = (string) $inc['modulo_origen'];
        $this->rules->validarOrigen($origen, $this->repo->getOrigenes());

        if (!$this->repo->esOrigenRegenerable($origen)) {
            throw new \Exception('Este tipo de documento no admite regenerar su asiento desde '
                . 'Auditoría Contable; corríjalo desde su propio módulo.');
        }

        $idDoc = (int) ($inc['id_documento'] ?? 0);
        if ($idDoc <= 0) {
            throw new \Exception('La incidencia no tiene documento asociado para regenerar.');
        }

        $res = $this->regenerarOrigenDocumento($origen, $idDoc, $idEmpresa, $idUsuario);
        $this->ejecutarAuditoria($idEmpresa, $idUsuario, $origen);
        return $res;
    }

    /**
     * Botones «Regenerar asiento» / «Regenerar todos» de las filas «Monto distinto» del cuadre
     * con los módulos (Revisar): regenera el documento dueño del asiento de la fila con la
     * configuración actual. No toca asientos migrados, de diario ni editados a mano (se corrigen
     * desde el documento) ni los de un período cerrado. Lanza una excepción con el motivo.
     *
     * @return array{anulados:int, regenerado:bool, documento:string}
     */
    public function regenerarDesdeAsiento(int $idAsiento, int $idEmpresa, int $idUsuario): array
    {
        $a = $this->repo->getOrigenAsiento($idAsiento, $idEmpresa);
        if ($a === null || !empty($a['eliminado']) || ($a['estado'] ?? '') === 'anulado') {
            throw new \Exception('El asiento ya no existe o está anulado: vuelva a comprobar.');
        }
        $origen = (string) ($a['modulo_origen'] ?? '');
        $idDoc  = (int) ($a['id_referencia_origen'] ?? 0);
        if ($origen === 'migracion') {
            throw new \Exception('Asiento migrado del sistema anterior: no se regenera. Corríjalo desde la pestaña Asiento contable del documento.');
        }
        if ($origen === '' || $origen === 'manual' || $idDoc <= 0) {
            throw new \Exception('Asiento de diario, sin documento detrás: corríjalo a mano en Asientos Contables.');
        }
        if (!$this->repo->esOrigenValido($origen) || !$this->repo->esOrigenRegenerable($origen)) {
            throw new \Exception('Este tipo de documento no permite regenerar su asiento desde aquí: corríjalo desde su propio módulo.');
        }
        foreach ($this->repo->getAsientosDeDocumento($idEmpresa, $origen, $idDoc) as $x) {
            if (!empty($x['editado_manual']) && $x['editado_manual'] !== 'f') {
                throw new \Exception('El asiento se editó a mano: no se regenera solo. Corríjalo desde la pestaña Asiento contable del documento.');
            }
        }

        $res = $this->regenerarOrigenDocumento($origen, $idDoc, $idEmpresa, $idUsuario);
        $num = $this->repo->getDatosDocumentos($origen, [$idDoc]);
        $res['documento'] = trim((string) ($num[$idDoc]['numero'] ?? '')) ?: ('#' . $idDoc);
        return $res;
    }

    /**
     * Núcleo de la regeneración de UN documento: valida que no sea migrado ni de un período
     * cerrado, anula y desvincula sus asientos vivos y lo vuelve a generar con su Service.
     */
    private function regenerarOrigenDocumento(string $origen, int $idDoc, int $idEmpresa, int $idUsuario): array
    {
        // Los documentos traídos por la migración desde la BD vieja NO se regeneran:
        // su contabilidad viene del histórico migrado, no del generador de asientos.
        if ($this->repo->esDocumentoMigrado($origen, $idDoc)) {
            throw new \Exception('Este documento proviene de la migración de la base anterior: '
                . 'su contabilidad es la del histórico migrado y no puede regenerarse.');
        }

        $asientos = $this->repo->getAsientosDeDocumento($idEmpresa, $origen, $idDoc);

        // Salvaguarda: no tocar nada si algún asiento del documento está en período cerrado.
        foreach ($asientos as $a) {
            $fecha = substr((string) $a['fecha_asiento'], 0, 10);
            if ($fecha !== '' && $this->repo->fechaEnPeriodoCerrado($idEmpresa, $fecha)) {
                throw new \Exception('El asiento pertenece a un período contable cerrado; no se puede regenerar.');
            }
        }

        // Respaldo para deshacer: estado y líneas vivas de cada asiento antes de anularlo.
        $respaldo = [];
        foreach ($asientos as $a) {
            $respaldo[(int) $a['id']] = [(string) $a['estado'], $this->repo->getIdsDetalleVivos((int) $a['id'])];
        }

        // Fase 1: anular + desvincular (atómica)
        $anulados = 0;
        $this->repo->beginTransaction();
        try {
            foreach ($asientos as $a) {
                $this->repo->anularAsiento((int) $a['id'], $idEmpresa, $idUsuario);
                $anulados++;
            }
            $this->repo->desvincularDocumento($origen, $idDoc, $idEmpresa);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        // Fase 2: regenerar el documento. Algunos Services no lanzan error cuando no logran
        // armar el asiento (falta una cuenta): se comprueba que el asiento nuevo exista. Si no,
        // se devuelve el anterior tal como estaba, para no dejar el documento sin contabilidad.
        $error = null;
        try {
            $this->serviceParaOrigen($origen)->procesarAsientoContablePorSincronizacion($idDoc);
            if (!$this->repo->getAsientosDeDocumento($idEmpresa, $origen, $idDoc)) {
                $error = 'con la configuración contable actual el documento no genera asiento (falta alguna cuenta: '
                    . 'vea el aviso de asientos pendientes).';
            }
        } catch (\Throwable $e) {
            $error = trim($e->getMessage()) ?: get_class($e);
        }
        if ($error !== null) {
            if ($respaldo && !$this->repo->getAsientosDeDocumento($idEmpresa, $origen, $idDoc)) {
                $this->repo->beginTransaction();
                try {
                    foreach ($respaldo as $idA => [$estado, $lineas]) {
                        $this->repo->restaurarAsiento($idA, $estado, $lineas, $idEmpresa);
                    }
                    $this->repo->vincularDocumento($origen, $idDoc, $idEmpresa, (int) array_key_first($respaldo));
                    $this->repo->commit();
                } catch (\Throwable $e2) {
                    $this->repo->rollBack();
                    \App\Services\ErrorLogService::registrar($e2, ['ruta' => static::class, 'accion' => 'restaurarAsiento', 'origen' => $origen, 'id' => $idDoc]);
                }
            }
            $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_regenerar_documento_error',
                $origen, $idDoc, null, ['anulados' => $anulados, 'restaurado' => (bool) $respaldo, 'error' => $error]);
            throw new \Exception('No se pudo regenerar: ' . $error . ($respaldo ? ' Se dejó el asiento anterior.' : ''));
        }

        $this->log->registrar($idUsuario, $idEmpresa, 'auditoria_regenerar_documento',
            $origen, $idDoc, null, ['anulados' => $anulados]);

        return ['anulados' => $anulados, 'regenerado' => true];
    }

    // ==================================================================
    //  LECTURA PARA LA VISTA (delegación)
    // ==================================================================

    public function getResumen(int $idEmpresa): array
    {
        $ambiente = $this->repo->getAmbienteEmpresa($idEmpresa);
        return $this->repo->getResumenPorTipo($idEmpresa, $ambiente);
    }

    public function getListado(int $idEmpresa, string $buscar = '', int $page = 1, int $perPage = 20,
        string $ordenCol = 'detectado_at', string $ordenDir = 'DESC', ?int $idUsuarioFiltro = null,
        ?string $fechaDesde = null, ?string $fechaHasta = null, string $vista = 'pendientes'): array
    {
        $this->rules->validarRango($fechaDesde, $fechaHasta);
        $ambiente = $this->repo->getAmbienteEmpresa($idEmpresa);
        return $this->repo->getListado($idEmpresa, $ambiente, $buscar, $page, $perPage,
            $ordenCol, $ordenDir, $idUsuarioFiltro, $fechaDesde, $fechaHasta, $vista);
    }

    /** Contadores para las pestañas «Por corregir» / «Corregidas». */
    public function getContadores(int $idEmpresa, ?string $fechaDesde = null, ?string $fechaHasta = null): array
    {
        $ambiente = $this->repo->getAmbienteEmpresa($idEmpresa);
        return [
            'pendientes' => $this->repo->contarPorVista($idEmpresa, $ambiente, 'pendientes', $fechaDesde, $fechaHasta),
            'corregidas' => $this->repo->contarPorVista($idEmpresa, $ambiente, 'corregidas', $fechaDesde, $fechaHasta),
        ];
    }

    public function getCorridas(int $idEmpresa, int $limit = 50): array
    {
        $ambiente = $this->repo->getAmbienteEmpresa($idEmpresa);
        return $this->repo->getCorridas($idEmpresa, $ambiente, $limit);
    }

    public function getOrigenes(): array
    {
        return $this->repo->getOrigenes();
    }

    /** Orígenes que admiten regeneración (los demás se corrigen en su propio módulo). */
    public function getOrigenesRegenerables(): array
    {
        return $this->repo->getOrigenesRegenerables();
    }

    /** ¿Este origen admite regenerar su asiento desde el módulo? */
    public function esOrigenRegenerable(string $origen): bool
    {
        return $this->repo->esOrigenRegenerable($origen);
    }

    /** Asientos vivos de un documento (para el modal de resolución de duplicados). */
    public function getAsientosDeDocumento(int $idEmpresa, string $origen, int $idDocumento): array
    {
        return $this->repo->getAsientosDeDocumento($idEmpresa, $origen, $idDocumento);
    }

    // ==================================================================
    //  SEGUIMIENTO DE COSTEO DE VENTAS (ventas_costeo_seguimiento)
    // ==================================================================

    /**
     * modulo_origen (asientos_contables_cabecera) => tipo_documento (ventas_costeo_seguimiento).
     * Solo cubre los 3 orígenes que participan del costeo de ventas; el resto de módulos
     * (Compras, Ingresos, Nómina, etc.) no tienen fila en esa tabla y se ignoran aquí.
     */
    private const TIPO_DOCUMENTO_COSTEO = [
        'factura_venta' => 'factura_venta',
        'recibo_venta'  => 'recibo_venta',
        'nota_credito'  => 'nota_credito_venta',
    ];

    /**
     * anularDuplicado()/eliminarHuerfano(Masivo)() anulan el asiento vía
     * AuditoriaContableRepository::anularAsiento() (no vía AsientoContableService::anular()),
     * así que no pasan por la desvinculación ni por AsientoBuilderService — sin este método,
     * ventas_costeo_seguimiento quedaría con datos obsoletos del asiento ya anulado.
     */
    private function limpiarSeguimientoCosteo(string $moduloOrigen, int $idDocumento, int $idEmpresa, int $idUsuario): void
    {
        $tipoDocumento = self::TIPO_DOCUMENTO_COSTEO[$moduloOrigen] ?? null;
        if ($tipoDocumento === null || $idDocumento <= 0) {
            return;
        }
        (new \App\repositories\modulos\CosteoVentaSeguimientoRepository())
            ->eliminar($idEmpresa, $tipoDocumento, $idDocumento, $idUsuario);
    }

    // ==================================================================
    //  FÁBRICA DE SERVICIOS DE ORIGEN (replica SincronizadorAsientosService)
    // ==================================================================

    /** Devuelve el Service que sabe generar el asiento de un origen dado. */
    private function serviceParaOrigen(string $origen): object
    {
        $log = new LogSistemaService();

        switch ($origen) {
            case 'factura_venta':
                return new FacturaVentaService(
                    new \App\repositories\modulos\FacturaVentaRepository(),
                    new \App\Rules\modulos\FacturaVentaRules(),
                    $log
                );
            case 'liquidacion_compra':
                return new LiquidacionCompraService(
                    new \App\repositories\modulos\LiquidacionCompraRepository(),
                    new \App\Rules\modulos\LiquidacionCompraRules(),
                    $log
                );
            case 'compra':
                return new ComprasService();
            case 'nota_credito':
                return new NotaCreditoService(
                    new \App\repositories\modulos\NotaCreditoRepository(),
                    new \App\Rules\modulos\NotaCreditoRules(),
                    $log
                );
            case 'retencion_venta':
                return new RetencionVentaService(
                    new \App\repositories\modulos\RetencionVentaRepository(),
                    new \App\Rules\modulos\RetencionVentaRules(),
                    $log
                );
            case 'ingreso':
                return new IngresoService(
                    new \App\repositories\modulos\IngresoRepository(),
                    new \App\Rules\modulos\IngresoRules(),
                    $log
                );
            case 'egreso':
                return new EgresoService(
                    new \App\repositories\modulos\EgresoRepository(),
                    new \App\Rules\modulos\EgresoRules(),
                    $log
                );
            case 'retencion_compra':
                return new RetencionCompraService(
                    new \App\repositories\modulos\RetencionCompraRepository(),
                    new \App\Rules\modulos\RetencionCompraRules(),
                    $log
                );
            case 'consignacion_venta':
                return new ConsignacionVentaService(
                    new \App\repositories\modulos\ConsignacionVentaRepository(),
                    new \App\Rules\modulos\ConsignacionVentaRules(),
                    $log
                );
            case 'recibo_venta':
                return new ReciboVentaService(
                    new \App\repositories\modulos\ReciboVentaRepository(),
                    new \App\Rules\modulos\ReciboVentaRules(),
                    $log
                );
            case 'retorno_cv':
                return new \App\Services\modulos\RetornoCvService(
                    new \App\repositories\modulos\RetornoCvRepository(),
                    new \App\Rules\modulos\RetornoCvRules(),
                    $log
                );
            case 'cambio_producto_cv':
                return new \App\Services\modulos\CambioProductoCvService(
                    new \App\repositories\modulos\CambioProductoCvRepository(),
                    new \App\Rules\modulos\CambioProductoCvRules(),
                    $log
                );
            case 'FACTURACION_CV':
                return new \App\Services\modulos\ConsignacionFacturaService(
                    new \App\repositories\modulos\ConsignacionFacturaRepository(),
                    new \App\Rules\modulos\ConsignacionFacturaRules(),
                    $log
                );
            default:
                throw new \Exception("El origen «{$origen}» no admite regenerar su asiento desde "
                    . "Auditoría Contable; corríjalo desde su propio módulo.");
        }
    }
}
