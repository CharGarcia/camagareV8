<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\RolPagoRepository;
use App\repositories\modulos\VacacionRepository;
use App\Rules\modulos\RolPagoRules;
use App\Services\LogSistemaService;
use App\models\CatalogoRol;
use Exception;

class RolPagoService
{
    use \App\Traits\PeriodoContableTrait;

    private RolPagoRepository $repo;
    private RolPagoRules $rules;
    private LogSistemaService $log;
    private RolCalculoService $calc;
    private ImpuestoRentaEmpleadoService $ir;

    public function __construct(RolPagoRepository $repo, RolPagoRules $rules, LogSistemaService $log)
    {
        $this->repo = $repo;
        $this->rules = $rules;
        $this->log = $log;
        $this->calc = new RolCalculoService();
        $this->ir = new ImpuestoRentaEmpleadoService();
    }

    /**
     * $idUsuarioActual (distinto de $idUsuarioFiltro, que es el filtro de "solo mis
     * registros"): si se pasa, refresca las filas 'generado' SIN pagos de la página
     * actual antes de devolverlas, para que la columna Neto no se vea desactualizada.
     * Acotado a la página (perPage filas, ~20): el costo real (regenerar) solo se paga
     * en las pocas corridas todavía abiertas; el resto es un SELECT de existencia c/u.
     */
    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro = null, ?int $idUsuarioActual = null, array $ordenMulti = []): array
    {
        $result = $this->repo->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $ordenMulti);

        if ($idUsuarioActual !== null) {
            $refrescados = [];
            foreach ($result['rows'] as &$r) {
                if (($r['estado'] ?? '') !== 'generado') continue;
                if ($this->refrescarSiCorresponde((int) $r['id'], $idEmpresa, $idUsuarioActual)) {
                    $fresca = $this->repo->findCabecera((int) $r['id'], $idEmpresa);
                    $refrescados[] = (int) $r['id'];
                    if ($fresca) {
                        $r['total_ingresos']   = $fresca['total_ingresos'];
                        $r['total_egresos']    = $fresca['total_egresos'];
                        $r['total_neto']       = $fresca['total_neto'];
                        $r['aporte_patronal']  = $fresca['aporte_patronal'] ?? ($r['aporte_patronal'] ?? null);
                    }
                }
            }
            unset($r);

            // Al recalcular pudo cambiar algún neto: la situación de pago se vuelve a leer.
            $situacion = $this->repo->getSituacion($refrescados, $idEmpresa);
            foreach ($result['rows'] as &$r) {
                $r = array_merge($r, $situacion[(int) $r['id']] ?? []);
            }
            unset($r);
        }

        return $result;
    }

    /** Años de período usados por la empresa (modal de filtros del listado). */
    public function getAniosUsados(int $idEmpresa): array
    {
        return $this->repo->getAniosUsados($idEmpresa);
    }

    /** Usuarios que crearon corridas de rol en la empresa (modal de filtros del listado). */
    public function getUsuariosConRoles(int $idEmpresa): array
    {
        return $this->repo->getUsuariosConRoles($idEmpresa);
    }

    /** Búsqueda libre dentro de las corridas: líneas de empleado y rubros (pestaña Detalles). */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        $filas = $this->repo->buscarEnDetalles($idEmpresa, $q, $idUsuario, $limit);
        $situacion = $this->repo->getSituacion(array_column($filas, 'id_rol'), $idEmpresa);
        foreach ($filas as &$f) {
            $f = array_merge($f, $situacion[(int) $f['id_rol']] ?? []);
        }
        unset($f);
        return $filas;
    }

    public function getDetalle(int $id, int $idEmpresa, ?int $idUsuario = null): ?array
    {
        $cab = $this->repo->findCabecera($id, $idEmpresa);
        if (!$cab) return null;
        if ($idUsuario !== null && $this->refrescarSiCorresponde($id, $idEmpresa, $idUsuario)) {
            $cab = $this->repo->findCabecera($id, $idEmpresa);
        }
        // Texto del período tal como lo muestra el listado (el modal lo pinta tal cual).
        $cab['periodo_texto'] = CatalogoRol::nombrePeriodo((string) $cab['tipo_rol'], (int) $cab['periodo_anio'], (int) $cab['periodo_mes'], (int) ($cab['numero_periodo'] ?? 0));
        $cab['detalle'] = $this->repo->getDetalleCompleto($id, $idEmpresa);
        // Distintivos de pago y contabilidad de la cabecera, los mismos del listado.
        $cab = array_merge($cab, $this->repo->getSituacion([$id], $idEmpresa)[$id] ?? []);
        $cab['info_pago']     = CatalogoRol::infoPago($cab);
        $cab['info_contable'] = CatalogoRol::infoContable($cab);
        // Avisos: anticipos/préstamos del período aún sin desembolsar (no se descuentan en el rol).
        $cab['avisos'] = $this->repo->getAvisosPendientes(
            $idEmpresa,
            (int) $cab['periodo_anio'],
            (int) $cab['periodo_mes'],
            CatalogoRol::aplicaEn((string) $cab['tipo_rol'])
        );
        // Aviso: empleados activos que quedaron FUERA del cálculo por no tener un
        // período que cubra este rango (getEmpleadosActivos los excluye en silencio;
        // aquí se avisa para que se sepa por qué "faltan" en la lista).
        $inicioMes = sprintf('%04d-%02d-01', (int) $cab['periodo_anio'], (int) $cab['periodo_mes']);
        $finMes    = date('Y-m-t', mktime(0, 0, 0, (int) $cab['periodo_mes'], 1, (int) $cab['periodo_anio']));
        $cab['empleados_sin_periodo'] = $this->repo->getEmpleadosActivosSinPeriodo($idEmpresa, $inicioMes, $finMes);
        // Aviso (solo MENSUAL): semanas/quincenas del mes sin pagar. No se descuentan y, hasta
        // pagarlas o anularlas, Egresos no deja pagar el rol mensual de ese empleado.
        $cab['parciales_pendientes'] = $cab['tipo_rol'] === 'MENSUAL'
            ? $this->repo->getParcialesPendientesPeriodo($idEmpresa, (int) $cab['periodo_anio'], (int) $cab['periodo_mes'])
            : [];
        // Aviso (solo QUINCENA): empleados omitidos porque su quincena del mes ya está en Novedades.
        $cab['quincena_en_novedades'] = $cab['tipo_rol'] === 'QUINCENA'
            ? array_values($this->repo->getEmpleadosConQuincenaNovedad($idEmpresa, (int) $cab['periodo_anio'], (int) $cab['periodo_mes']))
            : [];
        // Aviso: empleados con valor a pagar EN CONTRA (neto negativo).
        // Cada uno con el descuento automático que se le registró para el mes siguiente
        // (RolSaldoContraService): null si no se registró (SQL sin aplicar, o el rol de ese mes
        // ya está pagado), o con otro valor si quedó congelado en un rol ya pagado.
        $cab['en_contra'] = self::empleadosEnContra($cab['detalle']);
        $cab['saldo_contra_disponible'] = false;
        if ($cab['en_contra'] && $cab['tipo_rol'] === 'MENSUAL') {
            $sc = new RolSaldoContraService($this->repo, $this->log);
            $cab['saldo_contra_disponible'] = $sc->disponible();
            $desc = $sc->descuentosDelRol($id, $idEmpresa);
            foreach ($cab['en_contra'] as &$ec) {
                $ec['descuento'] = $desc[$ec['id_empleado']] ?? null;
            }
            unset($ec);
        }
        return $cab;
    }

    /**
     * Empleados del rol cuyo neto quedó negativo (los egresos superan a los ingresos), con
     * los descuentos y cuotas de préstamo de Novedades que llevan en este rol: son los que el
     * usuario puede pasar a otro mes (Novedades) para que el empleado no salga en contra.
     *
     * @return array<int,array{id:int,empleado:string,identificacion:string,neto:float,movibles:array}>
     */
    public static function empleadosEnContra(array $detalle): array
    {
        $codsMovibles = ['2', '7', '8', '9']; // Descuento y cuotas de préstamo (quirografario, hipotecario, empresa)
        $out = [];
        foreach ($detalle as $d) {
            $neto = round((float) ($d['neto'] ?? 0), 2);
            if ($neto >= 0) continue;
            $movibles = [];
            foreach ($d['rubros'] ?? [] as $r) {
                if (($r['tipo'] ?? '') !== 'egreso' || ($r['origen'] ?? '') !== 'novedad') continue;
                if (!in_array((string) ($r['codigo'] ?? ''), $codsMovibles, true)) continue;
                $movibles[] = ['concepto' => (string) $r['concepto'], 'valor' => round((float) $r['valor'], 2)];
            }
            $out[] = [
                'id'             => (int) $d['id'],
                'id_empleado'    => (int) ($d['id_empleado'] ?? 0),
                'empleado'       => (string) ($d['nombres_apellidos'] ?? ''),
                'identificacion' => (string) ($d['identificacion'] ?? ''),
                'neto'           => $neto,
                'movibles'       => $movibles,
            ];
        }
        return $out;
    }

    /**
     * Regenera la corrida SI Y SOLO SI no está anulada: así lo que se muestra (ver,
     * PDF, Excel) o se usa para pagar (generar egresos en lote) siempre refleja las
     * novedades, préstamos desembolsados, reglas de cálculo, etc. más recientes,
     * aunque hayan cambiado después de generar la corrida por última vez — INCLUSO
     * si ya está 'pagado' o 'contabilizado'. Antes esto se limitaba a 'generado'
     * ("no tocar lo ya cerrado"), pero eso dejaba errores de cálculo ya corregidos en
     * el código (p. ej. un bug de fondos de reserva) congelados PARA SIEMPRE en
     * corridas viejas, porque nada en la base de datos cambiaba para que
     * SincronizadorAsientosService detectara la corrida como desactualizada: sin
     * volver a correr generar(), el rol nunca recupera su updated_at y el asiento
     * contable nunca se vuelve a sincronizar. Se prefiere pagar el costo de
     * recalcular en cada apertura (la UI muestra un loader en corridas grandes)
     * antes que dejar corridas "ciegas" a las correcciones del sistema.
     *
     * generar() ya sabe, internamente, respetar a los empleados que dentro de esta
     * misma corrida ya tienen un egreso pagado (regeneración parcial: solo se
     * actualizan las líneas de quien todavía no cobra). Por eso aquí ya NO se
     * excluye una corrida solo porque tenga pagos parciales — antes eso dejaba
     * "congelados" para siempre a los empleados que aún no habían cobrado, con
     * valores viejos (p. ej. un IR que ya no debería aplicar).
     *
     * Devuelve true si efectivamente regeneró.
     */
    public function refrescarSiCorresponde(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $cab = $this->repo->findCabecera($id, $idEmpresa);
        if (!$cab || ($cab['estado'] ?? '') === 'anulado') {
            return false;
        }
        try {
            $this->generar($id, $idEmpresa, $idUsuario);
            return true;
        } catch (\Throwable $e) {
            return false; // Si falla, se usan los últimos datos guardados.
        }
    }

    /**
     * Línea (empleado) del rol con su cabecera, para PDF/correo individual. Si se pasa
     * $idUsuario y la corrida se refresca, el id_detalle original queda obsoleto
     * (regenerar reinserta rol_detalle con IDs nuevos): se vuelve a ubicar la línea de
     * este mismo empleado en la corrida ya refrescada.
     */
    public function getLineaEmpleado(int $idDetalle, int $idEmpresa, ?int $idUsuario = null): ?array
    {
        $lin = $this->repo->getLinea($idDetalle, $idEmpresa);
        if (!$lin) return null;

        if ($idUsuario !== null && $this->refrescarSiCorresponde((int) $lin['id_rol'], $idEmpresa, $idUsuario)) {
            $nueva = $this->repo->getLineaPorEmpleado((int) $lin['id_rol'], (int) $lin['id_empleado'], $idEmpresa);
            if ($nueva) $lin = $nueva;
        }

        $lin['cabecera'] = $this->repo->findCabecera((int) $lin['id_rol'], $idEmpresa);
        $desc = ((float) $lin['neto'] < 0 && $lin['cabecera'])
            ? (new RolSaldoContraService($this->repo, $this->log))->descuentosDelRol((int) $lin['id_rol'], $idEmpresa)
            : [];
        $lin = self::prepararRecibo($lin, $desc);
        return $lin;
    }

    /**
     * Recibos para firmar de TODOS los empleados del rol (un PDF, una página por empleado),
     * incluidos los que no tienen valor a recibir o salen en contra. Cada línea lleva su
     * cabecera y la nota del neto, igual que el recibo individual.
     */
    public function getRecibos(int $id, int $idEmpresa, int $idUsuario): ?array
    {
        $rol = $this->getDetalle($id, $idEmpresa, $idUsuario);
        if (!$rol) return null;
        $cab = $rol;
        unset($cab['detalle']);
        $desc = (new RolSaldoContraService($this->repo, $this->log))->descuentosDelRol($id, $idEmpresa);
        $lineas = [];
        foreach ($rol['detalle'] as $lin) {
            $lin['cabecera'] = $cab;
            $lin = self::prepararRecibo($lin, $desc);
            $lineas[] = $lin;
        }
        return ['cabecera' => $cab, 'lineas' => $lineas];
    }

    /**
     * Texto bajo «Neto a recibir» del recibo cuando no hay dinero que entregar: con neto 0 el
     * empleado firma que recibió su rol sin valor a cobrar; en contra, firma reconociendo el
     * saldo y el mes en que se le descontará (descuento automático, RolSaldoContraService).
     *
     * @param array $descuentos id_empleado => ['valor','periodo_anio','periodo_mes']
     */
    public static function notaNetoRecibo(array $lin, array $descuentos): string
    {
        $neto = round((float) ($lin['neto'] ?? 0), 2);
        if ($neto == 0.0) {
            return 'Sin valor a recibir en este rol.';
        }
        if ($neto > 0) {
            return '';
        }
        $texto = 'Saldo en contra del empleado: $ ' . number_format(-$neto, 2);
        $en = self::mesDescuento($lin, $descuentos);
        if ($en !== '') {
            $texto .= ', que se descontará en el rol de ' . $en;
        }
        return $texto . '.';
    }

    /** "Agosto 2026": mes del descuento automático por saldo en contra del empleado, o ''. */
    private static function mesDescuento(array $lin, array $descuentos): string
    {
        $d = $descuentos[(int) ($lin['id_empleado'] ?? 0)] ?? null;
        if (!$d) return '';
        $mes = \App\models\CatalogoNovedades::MESES[(int) $d['periodo_mes']] ?? $d['periodo_mes'];
        return $mes . ' ' . $d['periodo_anio'];
    }

    /** Nota del PDF del rol + mes del descuento para el recibo (RolPagoPdfService::paginaRecibo). */
    private static function prepararRecibo(array $lin, array $descuentos): array
    {
        $lin['nota_neto'] = self::notaNetoRecibo($lin, $descuentos);
        $lin['descuento_en'] = round((float) ($lin['neto'] ?? 0), 2) < 0 ? self::mesDescuento($lin, $descuentos) : '';
        return $lin;
    }

    /** Detalle completo de un empleado del rol: general (rubros) + provisiones + asiento. */
    public function getEmpleadoCompleto(int $idDetalle, int $idEmpresa, ?int $idUsuario = null): ?array
    {
        $lin = $this->getLineaEmpleado($idDetalle, $idEmpresa, $idUsuario);
        if (!$lin) return null;
        $esMensual = (($lin['cabecera']['tipo_rol'] ?? '') === 'MENSUAL');
        $salario = $this->repo->getSalario((int) ($lin['cabecera']['periodo_anio'] ?? 0));
        $prov = new RolProvisionService();
        // Provisiones y asiento solo tienen sentido en el rol mensual.
        $lin['provisiones'] = $esMensual ? $prov->calcularProvisiones($lin, $salario) : [];
        // Asiento con las cuentas reales resueltas (override por empleado > general).
        $lin['asiento'] = $esMensual
            ? (new RolAsientoService($this->repo, $this->log))->asientoEmpleado($lin, $idEmpresa, $salario)
            : null;
        // Detalle de asistencia del mes del rol (contexto de faltas/atrasos/extras).
        $lin['asistencia'] = $this->getAsistenciaEmpleado(
            $idEmpresa,
            (int) $lin['id_empleado'],
            (int) ($lin['cabecera']['periodo_anio'] ?? 0),
            (int) ($lin['cabecera']['periodo_mes'] ?? 0)
        );
        // Pestaña «Pago»: egresos que pagan esta línea + estado de pago con el mismo
        // criterio del listado del rol (getPagadoPorDetalle: rol migrado = pagado por su neto).
        $pagosRol = $this->repo->getPagadoPorDetalle((int) $lin['id_rol']);
        $pagado   = round((float) ($pagosRol[(int) $lin['id']] ?? 0), 2);
        $neto     = round((float) $lin['neto'], 2);
        $lin['pagado']      = $pagado;
        $lin['saldo']       = round($neto - $pagado, 2);
        $lin['estado_pago'] = RolPagoRepository::estadoPago($neto, $pagado);
        $lin['pagos']       = $this->repo->getEgresosPorDetalle((int) $lin['id'], $idEmpresa);
        return $lin;
    }

    /** Asistencia (jornadas) del empleado en el mes del rol: resumen + detalle diario. Silencioso si no está el módulo. */
    private function getAsistenciaEmpleado(int $idEmpresa, int $idEmpleado, int $anio, int $mes): array
    {
        if ($anio < 2000 || $mes < 1 || $mes > 12) {
            return ['dias' => [], 'resumen' => null];
        }
        try {
            $desde = sprintf('%04d-%02d-01', $anio, $mes);
            $hasta = date('Y-m-t', strtotime($desde));
            $jornRepo = new \App\repositories\modulos\AsistenciaJornadaRepository();
            $resumen  = $jornRepo->getResumenPeriodo($idEmpresa, $desde, $hasta, $idEmpleado);
            return [
                'dias'    => $jornRepo->getDiasEmpleado($idEmpresa, $idEmpleado, $desde, $hasta),
                'resumen' => $resumen[0] ?? null,
            ];
        } catch (\Throwable $e) {
            return ['dias' => [], 'resumen' => null];
        }
    }

    public function crear(array $data): int
    {
        $this->rules->validateCabecera($data);
        $idEmpresa = (int) $data['id_empresa'];
        $token = $data['token_guardado'] ?? '';
        unset($data['token_guardado']); // no es columna de rol_cabecera
        $guardado = new \App\Services\GuardadoUnicoService();

        $this->repo->beginTransaction();
        try {
            // Guardado único (CLAUDE.md §8): un reintento del mismo formulario devuelve la corrida
            // ya creada (y el navegador sigue con "generar" sobre ella) en vez de chocar con
            // "Ya existe una corrida". Va antes de esa validación.
            if ($previo = $guardado->previo($token, $idEmpresa, 'roles_pago')) {
                $this->repo->rollBack();
                return $previo['id_registro'];
            }
            if ($this->repo->existsCorrida($idEmpresa, $data['tipo_rol'], (int) $data['periodo_anio'], (int) $data['periodo_mes'], (int) ($data['numero_periodo'] ?? 0))) {
                throw new Exception('Ya existe una corrida para ese tipo y período.');
            }

            $id = $this->repo->createCabecera($data);
            $this->log->registrar((int) $data['id_usuario'], $idEmpresa, 'CREAR', 'rol_cabecera', $id, null, $data);
            $guardado->registrar($token, $idEmpresa, 'roles_pago', (int) $id, null, (int) $data['id_usuario']);
            $this->repo->commit();
            return $id;
        } catch (Exception $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    public function actualizar(int $id, int $idEmpresa, array $data): void
    {
        $this->rules->validateCabecera($data);
        $cab = $this->repo->findCabecera($id, $idEmpresa);
        if (!$cab) throw new Exception('Corrida no encontrada.');
        if ($cab['estado'] !== 'borrador') {
            throw new Exception('Solo se puede editar una corrida en borrador. Vuelva a generarla si necesita recalcular.');
        }
        if ($this->repo->existsCorrida($idEmpresa, $data['tipo_rol'], (int) $data['periodo_anio'], (int) $data['periodo_mes'], (int) ($data['numero_periodo'] ?? 0), $id)) {
            throw new Exception('Ya existe otra corrida para ese tipo y período.');
        }

        $this->repo->beginTransaction();
        try {
            $this->repo->updateCabecera($id, $idEmpresa, $data);
            $this->log->registrar((int) $data['id_usuario'], $idEmpresa, 'ACTUALIZAR', 'rol_cabecera', $id, $cab, $data);
            $this->repo->commit();
        } catch (Exception $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /**
     * Calcula (o recalcula) el detalle de la corrida para todos los empleados activos.
     */
    public function generar(int $id, int $idEmpresa, int $idUsuario): array
    {
        $cab = $this->repo->findCabecera($id, $idEmpresa);
        if (!$cab) throw new Exception('Corrida no encontrada.');
        if ($cab['estado'] === 'anulado') {
            throw new Exception('No se puede regenerar una corrida anulada.');
        }
        // Rol/quincena traído del sistema anterior: conserva los valores de ese sistema. Recalcularlo
        // con las reglas de aquí borraba las líneas de los empleados que hoy están inactivos (solo
        // se calculan los activos) y cambiaba los demás. refrescarSiCorresponde() atrapa esto y
        // muestra lo guardado.
        if ($this->repo->esRolMigrado($id, $idEmpresa)) {
            throw new Exception('Este rol se migró del sistema anterior: conserva los valores de ese sistema y no se vuelve a calcular.');
        }
        $this->validarPeriodoAsientosRol($id, $idEmpresa);
        // 'pagado' y 'contabilizado' YA NO bloquean la regeneración: el rol mensual se
        // contabiliza en base devengado (al calcularse, no al pagarse), y debe poder
        // seguir corrigiéndose después — el asiento se vuelve a sincronizar solo (ver
        // SincronizadorAsientosService). La protección real sigue siendo por EMPLEADO:
        // Si el rol ya tiene pagos (egresos) para ALGÚN empleado, esas líneas NO se
        // tocan: recrearlas cambiaría sus IDs y rompería el vínculo con el pago ya
        // hecho. Pero los empleados que TODAVÍA no cobraron sí deben poder seguir
        // recalculándose (regeneración parcial más abajo), para que no se queden
        // con valores viejos solo porque un compañero suyo ya cobró.
        $empleadosPagados = $this->repo->tienePagos($id) ? $this->repo->getEmpleadosPagadosDelRol($id) : [];

        $tipo    = (string) $cab['tipo_rol'];
        $anio    = (int) $cab['periodo_anio'];
        $mes     = (int) $cab['periodo_mes'];
        $aplica  = CatalogoRol::aplicaEn($tipo);

        // Rango del período para filtrar empleados por su fecha de ingreso vigente.
        $inicioMes = sprintf('%04d-%02d-01', $anio, $mes);
        $finMes    = date('Y-m-t', mktime(0, 0, 0, $mes, 1, $anio));

        $empleados = $this->repo->getEmpleadosActivos($idEmpresa, $inicioMes, $finMes);
        $salario   = $this->repo->getSalario($anio);
        $vacRepo   = new VacacionRepository();

        // Impuesto a la Renta (solo aplica al rol MENSUAL): tramos y tope de gasto
        // personal del año. Si el catálogo aún no está cargado, quedan vacíos y
        // la retención calculada es 0 (ver ImpuestoRentaEmpleadoService).
        $tramosIr = $tipo === 'MENSUAL' ? $this->ir->getTramosAnio($anio) : [];

        $ids = array_map(fn($e) => (int) $e['id'], $empleados);

        // Rebaja por gastos personales POR EMPLEADO: % sobre la proyección que cada
        // trabajador presentó (form. SRI-GP), topada según sus cargas familiares.
        // Rebaja el impuesto causado, no la base. Una consulta para toda la nómina.
        $rebajaGastoMap = $tipo === 'MENSUAL'
            ? $this->ir->getRebajaGastoPersonalMasivo($idEmpresa, $ids, $anio)
            : [];
        $esMensual = ($tipo === 'MENSUAL');
        // En SEMANAL/QUINCENA se omiten los empleados cuyo rol de fin de mes (MENSUAL) ya
        // está pagado: ese mes ya se cerró para ellos. Solo se generan los pendientes.
        $esParcial = ($tipo === 'SEMANAL' || $tipo === 'QUINCENA');

        // Pre-carga masiva: una consulta por dato para TODOS los empleados (evita N+1).
        $rubrosMap        = $this->repo->getRubrosFijosMasivo($idEmpresa, $ids);
        $novedMap         = $this->repo->getNovedadesMasivo($idEmpresa, $ids, $anio, $mes, $aplica);
        // Anticipos: montos pagados por egreso (descuenta solo lo pagado).
        // Préstamos: cuota descuenta solo si el préstamo ya fue desembolsado (pagado).
        $idsNovAnticipo = [];
        $idsNovPrestamo = [];
        foreach ($novedMap as $lista) {
            foreach ($lista as $n) {
                $cod = (string) $n['tipo_codigo'];
                if (\App\models\CatalogoNovedades::esPagoPorEgreso($cod)) {
                    $idsNovAnticipo[] = (int) $n['id'];
                } elseif (\App\models\CatalogoNovedades::esPrestamo($cod)) {
                    $idsNovPrestamo[] = (int) $n['id'];
                }
            }
        }
        $anticiposMap     = $this->repo->getAnticiposPagadosMasivo($idEmpresa, $idsNovAnticipo);
        $prestamosNoDesemb = $this->repo->getPrestamosNoDesembolsadosMasivo($idEmpresa, $idsNovPrestamo);
        $neteoMap         = $esMensual ? $this->repo->getPagadoNeteoMasivo($idEmpresa, $ids, $anio, $mes) : [];
        $ingNeteoMap      = $esMensual ? $this->repo->getIngresosNeteoMasivo($idEmpresa, $ids, $anio, $mes) : [];
        $vacMap           = $esMensual ? $vacRepo->getValorParaRolMasivo($idEmpresa, $ids, $anio, $mes) : [];
        $mensualPagadoSet = $esParcial ? $this->repo->getMensualPagadoMasivo($idEmpresa, $ids, $anio, $mes) : [];
        // QUINCENA: quien ya tiene su quincena del mes como novedad (tipo Quincena, cargada a mano
        // o por plantilla) no entra: el rol mensual ya la descuenta desde Novedades.
        $quincenaNovSet   = $tipo === 'QUINCENA' ? $this->repo->getEmpleadosConQuincenaNovedad($idEmpresa, $anio, $mes) : [];

        $totalCandidatos = count($empleados);
        $excluidosMensualPagado = 0;

        // Filas YA existentes del rol (id_empleado => id_detalle), excluyendo a los
        // ya pagados (esas nunca se tocan). Se usan para actualizar EN EL SITIO en
        // vez de borrar y reinsertar: el id_detalle debe mantenerse estable entre
        // regeneraciones, porque el usuario puede tener abierto el PDF/Excel/correo
        // de un empleado (o la tabla del modal "Ver") con ese id ya cargado — si
        // cambiara en cada refresco, esas pantallas dejarían de encontrar la línea.
        $existentes = $this->repo->getIdsEmpleadoExistentesDelRol($id);
        foreach (array_keys($empleadosPagados) as $idEmpPagado) {
            unset($existentes[$idEmpPagado]);
        }

        $this->repo->beginTransaction();
        try {
            // Loop en memoria: solo cálculo, sin consultas.
            $filasDetalle = []; // [ ['id_empleado'=>int, 'calc'=>[...]], ... ]
            foreach ($empleados as $emp) {
                $idEmp = (int) $emp['id'];

                if (isset($empleadosPagados[$idEmp])) {
                    continue; // ya cobró: su línea no se toca
                }
                if ($esParcial && isset($mensualPagadoSet[$idEmp])) {
                    $excluidosMensualPagado++;
                    continue;
                }
                if (isset($quincenaNovSet[$idEmp])) {
                    continue; // su quincena ya está en Novedades (ver getDetalle: aviso quincena_en_novedades)
                }

                $rubrosF  = $rubrosMap[$idEmp] ?? [];
                $noveds   = $novedMap[$idEmp] ?? [];
                $neteo           = $neteoMap[$idEmp]['neteo'] ?? 0.0;
                $descuentosNeteo = $neteoMap[$idEmp]['descuentos'] ?? 0.0;
                $vacacion = $vacMap[$idEmp] ?? 0.0;
                $dias = 30;
                if ($esMensual) {
                    $periodos = json_decode((string) ($emp['periodos_json'] ?? ''), true) ?: [];
                    $dias = self::diasTrabajadosMes($anio, $mes, $periodos);

                    // Fondos de reserva "a partir del año": el motor de cálculo no conoce
                    // el período del rol, así que aquí se resuelve si ya corresponde.
                    if ((string) ($emp['fondos_reserva'] ?? '') === 'desde_anio') {
                        $emp['fondos_reserva_aplica'] = self::cumplioAnioServicio($anio, $mes, $periodos);
                    }
                }

                $calc = $this->calc->calcular($emp, $tipo, $salario, $rubrosF, $noveds, $neteo, $vacacion, $dias, $anticiposMap, $prestamosNoDesemb, $tramosIr, (float) ($rebajaGastoMap[$idEmp] ?? 0.0), $descuentosNeteo, $ingNeteoMap[$idEmp] ?? []);

                // Omite empleados sin ningún concepto (p. ej. base 0 y sin novedades).
                if ($calc['total_ingresos'] == 0 && $calc['total_egresos'] == 0) {
                    continue;
                }

                // Cómo se pagaba cada beneficio al generar: queda en la línea del rol para que un
                // cambio posterior en la pestaña Laboral no altere este mes (provisiones y asiento).
                $calc['decimo_tercero_modo'] = (string) ($emp['decimo_tercero'] ?? '');
                $calc['decimo_cuarto_modo']  = (string) ($emp['decimo_cuarto'] ?? '');
                $calc['fondos_reserva_modo'] = (string) ($emp['fondos_reserva'] ?? '');
                $calc['vacaciones_modo']     = (string) ($emp['vacaciones'] ?? '');
                $calc['desahucio_modo']      = (string) ($emp['desahucio'] ?? '');

                $filasDetalle[] = ['id_empleado' => $idEmp, 'calc' => $calc];
            }

            // Si es semanal/quincena y TODOS los empleados del período quedaron excluidos
            // porque su rol de fin de mes ya está pagado, no tiene sentido la corrida.
            if ($esParcial && $totalCandidatos > 0 && $excluidosMensualPagado === $totalCandidatos) {
                throw new Exception('No se puede generar esta corrida: el rol de fin de mes de ' . str_pad((string) $mes, 2, '0', STR_PAD_LEFT) . '/' . $anio . ' ya está pagado para todos los empleados del período.');
            }

            // A quien ya tenía fila y sigue calificando: actualizar EN EL SITIO (mismo
            // id_detalle). A quien es nuevo en esta corrida: insertar en lote (rápido
            // para la primera generación, cuando "existentes" está vacío). A quien
            // tenía fila pero ya NO calificó en este cálculo (y no está pagado): borrar
            // su fila huérfana.
            $filasNuevas = [];
            foreach ($filasDetalle as $f) {
                $idDet = $existentes[$f['id_empleado']] ?? null;
                if ($idDet !== null) {
                    $this->repo->updateDetalle($idDet, $f['calc']);
                    $this->repo->reemplazarRubrosDetalle($idDet, $idEmpresa, $f['calc']['rubros']);
                    unset($existentes[$f['id_empleado']]);
                } else {
                    $filasNuevas[] = $f;
                }
            }
            if (!empty($filasNuevas)) {
                $idsDetalle = $this->repo->insertDetalleMasivo($id, $idEmpresa, $filasNuevas);
                $filasRubro = [];
                foreach ($filasNuevas as $f) {
                    $idDet = $idsDetalle[$f['id_empleado']] ?? null;
                    if ($idDet === null) continue;
                    foreach ($f['calc']['rubros'] as $r) {
                        $filasRubro[] = ['id_detalle' => $idDet, 'rubro' => $r];
                    }
                }
                $this->repo->insertRubrosMasivo($idEmpresa, $filasRubro);
            }
            // Lo que queda en $existentes ya no calificó en este cálculo (p. ej. quedó
            // sin ningún concepto, o su período dejó de cubrir el mes) y no está pagado.
            foreach ($existentes as $idDetHuerfano) {
                $this->repo->borrarDetalleUno($idDetHuerfano);
            }

            // Los totales de la cabecera suman TODO el rol: líneas pagadas (congeladas)
            // + las recién actualizadas/insertadas.
            $totales = $this->repo->sumarTotalesDelRol($id);
            foreach ($totales as $k => $v) $totales[$k] = round($v, 2);

            $this->repo->updateTotalesEstado($id, $totales, 'generado');
            $this->log->registrar($idUsuario, $idEmpresa, 'GENERAR', 'rol_cabecera', $id, $cab, $totales);
            $this->repo->commit();
        } catch (Exception $e) {
            $this->repo->rollBack();
            throw $e;
        }

        // Empleados en contra: descuento automático en el mes siguiente (crea, actualiza o
        // elimina según el neto recién calculado).
        if ($esMensual) {
            $this->sincronizarSaldoContra($id, $idEmpresa, $idUsuario, false);
        }

        return $this->getDetalle($id, $idEmpresa);
    }

    /**
     * Días efectivamente laborados en el mes (convención de 30 días de Ecuador),
     * SUMANDO todos los tramos de empleo que solapan el mes (un empleado puede tener
     * varios períodos, p. ej. salida y reingreso en el mismo mes). Cada tramo cuenta
     * inclusivo el día de ingreso y el de salida. Sin tramos → mes completo (30).
     * El total se limita a 30 (los tramos de un mismo empleado no se solapan).
     *
     * @param array<int,array{i?:?string,s?:?string}> $periodos
     */
    /**
     * ¿El empleado ya completó su año de servicio a efectos de fondos de reserva
     * en el rol de {anio}/{mes}?
     *
     * Los fondos de reserva se pagan a partir del decimotercer mes de trabajo. Para
     * no pagar meses partidos, la regla aquí es: se paga desde el mes SIGUIENTE al
     * aniversario, salvo que el aniversario caiga el día 1 (entonces ya en ese mes).
     *
     * La antigüedad se cuenta desde el último período de ingreso: si hubo salida y
     * reingreso, el conteo empieza de nuevo.
     *
     * @param array $periodos [['i' => fecha_ingreso, 's' => fecha_salida], ...]
     */
    public static function cumplioAnioServicio(int $anio, int $mes, array $periodos): bool
    {
        // Ingreso vigente = el más reciente que no sea posterior al fin del mes.
        $finMes = date('Y-m-t', mktime(0, 0, 0, $mes, 1, $anio));
        $ingreso = null;
        foreach ($periodos as $p) {
            $i = substr((string) ($p['i'] ?? $p['fecha_ingreso'] ?? ''), 0, 10);
            if ($i === '' || $i > $finMes) continue;
            if ($ingreso === null || $i > $ingreso) {
                $ingreso = $i;
            }
        }
        if ($ingreso === null) {
            return false; // sin fecha de ingreso no se puede afirmar la antigüedad
        }

        $aniversario = date('Y-m-d', strtotime($ingreso . ' +1 year'));

        // Aniversario el día 1 → ese mismo mes ya cuenta completo.
        if ((int) substr($aniversario, 8, 2) === 1) {
            return $aniversario <= $finMes;
        }

        // En cualquier otro caso, desde el mes siguiente al aniversario.
        $inicioMesRol = sprintf('%04d-%02d-01', $anio, $mes);
        $inicioMesSiguienteAlAniversario = date('Y-m-01', strtotime(substr($aniversario, 0, 7) . '-01 +1 month'));

        return $inicioMesRol >= $inicioMesSiguienteAlAniversario;
    }

    public static function diasTrabajadosMes(int $anio, int $mes, array $periodos): int
    {
        if (empty($periodos)) return 30; // sin registros de períodos → mes completo

        $diaEnEsteMes = function (?string $fecha) use ($anio, $mes): ?int {
            if (empty($fecha)) return null;
            $ts = strtotime($fecha);
            if ($ts === false) return null;
            if ((int) date('Y', $ts) !== $anio || (int) date('n', $ts) !== $mes) return null;
            return min(30, max(1, (int) date('j', $ts)));
        };

        $total = 0;
        foreach ($periodos as $p) {
            $inicioDia = $diaEnEsteMes($p['i'] ?? null) ?? 1;   // ingresó este mes → desde ese día
            $finDia    = $diaEnEsteMes($p['s'] ?? null) ?? 30;   // salió este mes → hasta ese día
            $total    += max(0, $finDia - $inicioDia + 1);
        }
        return max(0, min(30, $total));
    }

    /**
     * Impide editar las fechas de ingreso/salida de un empleado cuando el cambio
     * alteraría un rol YA PAGADO: si cambia la elegibilidad (empleado dentro/fuera de
     * un mes pagado) o los días laborados de un mes con rol MENSUAL pagado, lanza excepción.
     * Los cambios que no tocan meses pagados (registrar una salida/reingreso a futuro) sí se permiten.
     * Silencioso (no bloquea) si el módulo de roles/egresos no está disponible.
     *
     * @param array<int,array> $periodosNuevos  Períodos entrantes (fecha_ingreso/fecha_salida)
     * @param array<int,array> $periodosViejos  Períodos actuales en BD
     */
    public function validarPeriodosContraRolesPagados(int $idEmpresa, int $idEmpleado, array $periodosNuevos, array $periodosViejos): void
    {
        try {
            $meses = $this->repo->getMesesRolPagado($idEmpresa, $idEmpleado);
        } catch (\Throwable $e) {
            return; // roles/egresos no desplegado → sin restricción
        }
        if (empty($meses)) return;

        $norm = fn(array $ps) => array_values(array_map(
            fn($p) => ['i' => $p['fecha_ingreso'] ?? null, 's' => $p['fecha_salida'] ?? null],
            array_filter($ps, fn($p) => !empty($p['fecha_ingreso']))
        ));
        $viejos = $norm($periodosViejos);
        $nuevos = $norm($periodosNuevos);

        foreach ($meses as $m) {
            $anio = (int) $m['anio'];
            $mes  = (int) $m['mes'];
            $tipo = (string) ($m['tipo_rol'] ?? 'MENSUAL');

            // (a) Elegibilidad: el empleado no puede quedar dentro/fuera de un mes ya pagado.
            if ($this->elegibleMes($viejos, $anio, $mes) !== $this->elegibleMes($nuevos, $anio, $mes)) {
                throw new Exception($this->msgRolPagado($mes, $anio));
            }
            // (b) Prorrateo: en un MENSUAL pagado, no pueden cambiar los días laborados.
            if ($tipo === 'MENSUAL'
                && $this->diasEfectivosMes($viejos, $anio, $mes) !== $this->diasEfectivosMes($nuevos, $anio, $mes)) {
                throw new Exception($this->msgRolPagado($mes, $anio));
            }
        }
    }

    /** Roles abiertos ('generado' sin pagar) del empleado (para avisar/regenerar al editarlo). */
    public function getRolesAbiertosEmpleado(int $idEmpresa, int $idEmpleado): array
    {
        return $this->repo->getRolesAbiertosEmpleado($idEmpresa, $idEmpleado);
    }

    private function msgRolPagado(int $mes, int $anio): string
    {
        return 'No se puede modificar la fecha de ingreso/salida: el empleado tiene un rol pagado en '
            . str_pad((string) $mes, 2, '0', STR_PAD_LEFT) . '/' . $anio
            . ' y el cambio afectaría ese rol. Anule el pago/rol de ese período si necesita corregir la fecha.';
    }

    /** ¿El empleado es elegible para el mes? (sin períodos = sí; con períodos = al menos uno solapa). */
    private function elegibleMes(array $periodos, int $anio, int $mes): bool
    {
        if (empty($periodos)) return true;
        return !empty($this->periodosQueSolapan($periodos, $anio, $mes));
    }

    /** Días efectivos del mes considerando solo los tramos que lo solapan (0 si tiene períodos pero ninguno cubre el mes). */
    private function diasEfectivosMes(array $periodos, int $anio, int $mes): int
    {
        if (empty($periodos)) return 30;
        $solapan = $this->periodosQueSolapan($periodos, $anio, $mes);
        if (empty($solapan)) return 0;
        return self::diasTrabajadosMes($anio, $mes, $solapan);
    }

    /** @return array<int,array{i?:?string,s?:?string}> tramos que solapan el mes */
    private function periodosQueSolapan(array $periodos, int $anio, int $mes): array
    {
        $inicioMes = sprintf('%04d-%02d-01', $anio, $mes);
        $finMes    = date('Y-m-t', mktime(0, 0, 0, $mes, 1, $anio));
        return array_values(array_filter($periodos, function ($p) use ($inicioMes, $finMes) {
            $i = $p['i'] ?? null;
            $s = $p['s'] ?? null;
            if (empty($i)) return false;
            $i = substr((string) $i, 0, 10);
            $s = $s ? substr((string) $s, 0, 10) : null;
            return $i <= $finMes && ($s === null || $s === '' || $s >= $inicioMes);
        }));
    }

    /**
     * Auto-regenera los roles en estado 'generado' afectados por un cambio de
     * novedad/vacación (mismo período + tipo). No toca borrador/pagado/contabilizado/anulado.
     * Cada regeneración va en su propia transacción; los errores no rompen la operación origen.
     */
    public function regenerarAfectados(int $idEmpresa, string $aplicaEn, int $anio, int $mes, int $idUsuario): void
    {
        $tipo = match ($aplicaEn) {
            'quincena' => 'QUINCENA',
            'semanal'  => 'SEMANAL',
            default    => 'MENSUAL',
        };
        foreach ($this->repo->getRolesAfectados($idEmpresa, $tipo, $anio, $mes) as $idRol) {
            try {
                $this->generar($idRol, $idEmpresa, $idUsuario);
            } catch (\Throwable $e) {
                // No interrumpir el guardado de la novedad/vacación por un fallo de regeneración.
            }
        }
    }

    public function cambiarEstado(int $id, int $idEmpresa, string $nuevo, int $idUsuario): void
    {
        $cab = $this->repo->findCabecera($id, $idEmpresa);
        if (!$cab) throw new Exception('Corrida no encontrada.');
        if (!array_key_exists($nuevo, CatalogoRol::ESTADOS)) throw new Exception('Estado no válido.');
        if ($nuevo === 'contabilizado') throw new Exception('Use la opción Contabilizar para generar el asiento.');
        if ($cab['estado'] === 'borrador' && $nuevo === 'pagado') {
            throw new Exception('Genere la corrida antes de marcarla como pagada.');
        }

        $this->repo->beginTransaction();
        try {
            // Al anular, sus asientos se anulan en la MISMA transacción. Se buscan todos los del
            // rol (un mensual puede tener uno por empleado), no solo el de id_asiento: tras
            // regenerar un rol, ese marcador puede no reflejar todos los asientos vivos.
            if ($nuevo === 'anulado') {
                (new RolAsientoService($this->repo, $this->log))->anularAsiento($cab, $idEmpresa, $idUsuario);
            }

            $this->repo->setEstado($id, $idEmpresa, $nuevo, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'ESTADO_' . strtoupper($nuevo), 'rol_cabecera', $id, $cab, ['estado' => $nuevo]);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }

        // Rol mensual anulado: sus descuentos automáticos por saldo en contra ya no corresponden.
        if ($nuevo === 'anulado' && $cab['tipo_rol'] === 'MENSUAL') {
            $this->sincronizarSaldoContra($id, $idEmpresa, $idUsuario, true);
        }

        // Pagar/despagar una semana o quincena cambia el neteo del rol mensual del mismo período.
        if (in_array($cab['tipo_rol'], ['SEMANAL', 'QUINCENA'], true)) {
            $this->regenerarAfectados($idEmpresa, 'rol', (int) $cab['periodo_anio'], (int) $cab['periodo_mes'], $idUsuario);
        }
    }

    /**
     * Un rol ya contabilizado no se recalcula si alguno de sus asientos está en un período
     * cerrado: generar cambia los totales y lo devuelve a 'generado', pero el asiento no se puede
     * actualizar (el período lo impide) y la nómina quedaba distinta de la contabilidad sin aviso.
     * Un rol sin asiento sí se puede recalcular: todavía no tocó la contabilidad.
     */
    private function validarPeriodoAsientosRol(int $idRol, int $idEmpresa): void
    {
        $asientoRepo = new \App\repositories\modulos\AsientoContableRepository();
        foreach ($asientoRepo->getIdsAsientosPorOrigen('nomina', $idRol, $idEmpresa) as $idAsiento) {
            $asiento = $asientoRepo->getDetalleAsiento($idAsiento, $idEmpresa);
            $this->validarPeriodoContable(
                (string) ($asiento['fecha_asiento'] ?? ''),
                $idEmpresa,
                'No se puede regenerar el rol: ya está contabilizado y su asiento ' . ($asiento['numero_comprobante'] ?? '')
                    . ' es de un período contable cerrado. Reabra el período para recalcularlo.'
            );
        }
    }

    /** Genera y registra el asiento contable del rol mensual. */
    public function contabilizar(int $id, int $idEmpresa, int $idUsuario): array
    {
        return (new RolAsientoService($this->repo, $this->log))->contabilizar($id, $idEmpresa, $idUsuario);
    }

    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $cab = $this->repo->findCabecera($id, $idEmpresa);
        if (!$cab) throw new Exception('Corrida no encontrada.');
        if (in_array($cab['estado'], ['contabilizado'], true)) {
            throw new Exception('No se puede eliminar una corrida contabilizada.');
        }
        $this->repo->beginTransaction();
        try {
            // Sus asientos se anulan en la MISMA transacción. El bloqueo de arriba no alcanza:
            // regenerar un rol ya contabilizado lo devuelve a 'generado' con su asiento vivo, y
            // así se eliminaban roles dejando la nómina contabilizada dos o más veces.
            (new RolAsientoService($this->repo, $this->log))->anularAsiento($cab, $idEmpresa, $idUsuario);

            $this->repo->deleteLogic($id, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'ELIMINAR', 'rol_cabecera', $id, $cab, null);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
        if ($cab['tipo_rol'] === 'MENSUAL') {
            $this->sincronizarSaldoContra($id, $idEmpresa, $idUsuario, true);
        }
    }

    /**
     * Descuentos automáticos por saldo en contra del rol (RolSaldoContraService). Corre después
     * del commit del rol; si falla, el rol ya quedó guardado y se registra el error (el aviso del
     * rol muestra al empleado sin descuento registrado).
     */
    private function sincronizarSaldoContra(int $idRol, int $idEmpresa, int $idUsuario, bool $anulado): void
    {
        try {
            (new RolSaldoContraService($this->repo, $this->log))->sincronizar($idRol, $idEmpresa, $idUsuario, $anulado);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'sincronizarSaldoContra', 'id_rol' => $idRol]);
        }
    }
}
