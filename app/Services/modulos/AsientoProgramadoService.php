<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\repositories\modulos\AsientoProgramadoRepository;
use App\Rules\modulos\AsientoProgramadoRules;
use App\Services\LogSistemaService;
use Exception;
use PDO;

class AsientoProgramadoService
{
    private PDO $db;
    private AsientoProgramadoRepository $repo;
    private AsientoProgramadoRules $rules;
    private LogSistemaService $logService;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->repo = new AsientoProgramadoRepository();
        $this->rules = new AsientoProgramadoRules();
        $this->logService = new LogSistemaService();
    }

    /**
     * Registra un asiento programado dentro de una transacción.
     */
    public function registrar(array $data, int $idEmpresa, int $idUsuario): int
    {
        $this->rules->validar($data);
        $this->validarNaturalezaCuenta($data, $idEmpresa);

        $idAsientoTipo = (int) $data['id_asiento_tipo'];
        $idReferencia = !empty($data['id_referencia']) ? (int) $data['id_referencia'] : null;
        $tipoReferencia = !empty($data['tipo_referencia']) ? trim($data['tipo_referencia']) : null;
        $referenciaTexto = !empty($data['referencia_texto']) ? trim((string) $data['referencia_texto']) : null;

        // Resolving legacy or general 'asientos tipo' to actual concept name dynamically
        if ($tipoReferencia === 'asientos tipo' && $idAsientoTipo > 0) {
            $tipoNombre = $this->repo->getTipoAsientoNombre($idAsientoTipo);
            if ($tipoNombre) {
                $tipoReferencia = $tipoNombre;
                $data['tipo_referencia'] = $tipoNombre;
            }
        }

        // Validar si ya existe una regla idéntica para evitar redundancia
        $codigoTarifaIva = !empty($data['codigo_tarifa_iva']) ? trim((string) $data['codigo_tarifa_iva']) : null;
        if ($this->repo->existeRegla($idEmpresa, $idAsientoTipo, $idReferencia, $tipoReferencia, null, $referenciaTexto, $codigoTarifaIva)) {
            throw new Exception('Ya existe un asiento programado con la misma configuración para el tipo de asiento y entidad seleccionados.');
        }

        $data['id_empresa'] = $idEmpresa;
        $data['id_usuario'] = $idUsuario;
        $data['created_by'] = $idUsuario;

        $this->db->beginTransaction();
        try {
            $id = $this->repo->create($data);

            // Obtener datos insertados para la auditoría
            $nuevo = $this->repo->findByIdAndEmpresa($id, $idEmpresa);

            // Registrar log de auditoría
            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'CREAR ASIENTO PROGRAMADO',
                'asientos_programados',
                $id,
                null,
                $nuevo
            );

            $this->db->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Actualiza un asiento programado dentro de una transacción.
     */
    public function actualizar(int $id, array $data, int $idEmpresa, int $idUsuario): bool
    {
        $this->rules->validar($data);
        $this->validarNaturalezaCuenta($data, $idEmpresa);

        $idAsientoTipo = (int) $data['id_asiento_tipo'];
        $idReferencia = !empty($data['id_referencia']) ? (int) $data['id_referencia'] : null;
        $tipoReferencia = !empty($data['tipo_referencia']) ? trim($data['tipo_referencia']) : null;
        $referenciaTexto = !empty($data['referencia_texto']) ? trim((string) $data['referencia_texto']) : null;

        // Resolving legacy or general 'asientos tipo' to actual concept name dynamically
        if ($tipoReferencia === 'asientos tipo' && $idAsientoTipo > 0) {
            $tipoNombre = $this->repo->getTipoAsientoNombre($idAsientoTipo);
            if ($tipoNombre) {
                $tipoReferencia = $tipoNombre;
                $data['tipo_referencia'] = $tipoNombre;
            }
        }

        // Validar si ya existe otra regla idéntica que no sea la actual
        $codigoTarifaIva = !empty($data['codigo_tarifa_iva']) ? trim((string) $data['codigo_tarifa_iva']) : null;
        if ($this->repo->existeRegla($idEmpresa, $idAsientoTipo, $idReferencia, $tipoReferencia, $id, $referenciaTexto, $codigoTarifaIva)) {
            throw new Exception('Ya existe otro asiento programado configurado con el mismo tipo de asiento y entidad seleccionados.');
        }

        $data['updated_by'] = $idUsuario;

        $this->db->beginTransaction();
        try {
            $anterior = $this->repo->findByIdAndEmpresa($id, $idEmpresa);
            if (!$anterior) {
                throw new Exception('El asiento programado solicitado no existe o no pertenece a su empresa.');
            }

            $ok = $this->repo->update($id, $idEmpresa, $data);

            $nuevo = $this->repo->findByIdAndEmpresa($id, $idEmpresa);

            // Registrar log de auditoría
            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'ACTUALIZAR ASIENTO PROGRAMADO',
                'asientos_programados',
                $id,
                $anterior,
                $nuevo
            );

            $this->db->commit();
            return $ok;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Clase del plan de cuentas (primer dígito del código) que admite cada valor de
     * asientos_tipo.tipo_cuenta. Costo y gasto conviven en 5 o en 5/6 según el plan de cada
     * empresa (mismo criterio que PlanCuentaRepository::searchCuentas, que es quien filtra el
     * buscador de cuentas de la pantalla).
     */
    private const CLASES_POR_TIPO_CUENTA = [
        'activo'      => ['1'],
        'pasivo'      => ['2'],
        'patrimonio'  => ['3'],
        'ingreso'     => ['4'],
        'costo'       => ['5', '6'],
        'gasto'       => ['5', '6'],
        'costo_gasto' => ['5', '6'],
    ];

    /**
     * ¿Una cuenta del plan encaja en la naturaleza que declara un concepto?
     *
     * Punto único de la comprobación: lo usan el guardado de reglas (validarNaturalezaCuenta),
     * la importación de configuración del sistema viejo (MigracionConfigContableService) y el
     * aviso previo de la sincronización de asientos (SincronizadorAsientosService).
     *
     * Devuelve true —permisivo— cuando no hay con qué comparar: concepto sin `tipo_cuenta`
     * declarado, valor no reconocido por este código, o código de cuenta vacío. Solo devuelve
     * false ante una incompatibilidad segura.
     *
     * @param string|null $tipoCuenta   CSV de asientos_tipo.tipo_cuenta (activo,pasivo,…)
     * @param string|null $codigoCuenta código de plan_cuentas (su primer dígito es la clase)
     */
    public static function cuentaCompatible(?string $tipoCuenta, ?string $codigoCuenta): bool
    {
        $tipoCuenta   = trim((string) $tipoCuenta);
        $codigoCuenta = trim((string) $codigoCuenta);
        if ($tipoCuenta === '' || $codigoCuenta === '') {
            return true;
        }

        $clasesPermitidas = [];
        foreach (explode(',', strtolower($tipoCuenta)) as $tipo) {
            $tipo = trim($tipo);
            if ($tipo === '') {
                continue;
            }
            if (!isset(self::CLASES_POR_TIPO_CUENTA[$tipo])) {
                return true; // valor no reconocido: no bloquear por algo que este código no sabe interpretar
            }
            $clasesPermitidas = array_merge($clasesPermitidas, self::CLASES_POR_TIPO_CUENTA[$tipo]);
        }
        if (empty($clasesPermitidas)) {
            return true;
        }

        return in_array(substr($codigoCuenta, 0, 1), $clasesPermitidas, true);
    }

    /**
     * Impide guardar una cuenta cuya naturaleza contradice al concepto (p. ej. una cuenta de
     * Ingresos 4.x en el concepto "Cuenta por cobrar"). El buscador de cuentas de la pantalla ya
     * acota las opciones por asientos_tipo.tipo_cuenta, pero es solo del lado del cliente: sin
     * esta comprobación, cualquier desajuste del catálogo (o una petición hecha a mano) deja la
     * cuenta mal grabada y TODAS las facturas de esa empresa se contabilizan mal sin ningún aviso
     * —fue exactamente lo ocurrido con reglas por Cliente/Producto del slot PORCOBRARFACTURAVENTA;
     * ver database/diagnosticos/20260819_cxc_ventas_cuenta_incorrecta.sql.
     *
     * Solo valida cuando el concepto declara `tipo_cuenta` y todas sus entradas son conocidas: un
     * concepto sin restricción declarada (o con un valor nuevo) se deja pasar como hasta ahora.
     */
    private function validarNaturalezaCuenta(array $data, int $idEmpresa): void
    {
        $idAsientoTipo = (int) ($data['id_asiento_tipo'] ?? 0);
        $idCuenta      = (int) ($data['id_cuenta'] ?? 0);
        // Las reglas sin concepto base (IVA por tarifa, retenciones, formas y opciones) usan
        // id_asiento_tipo = 0: no hay naturaleza declarada contra la cual comparar.
        if ($idAsientoTipo <= 0 || $idCuenta <= 0) {
            return;
        }

        $info = $this->repo->getConceptoYCuentaParaValidar($idAsientoTipo, $idCuenta, $idEmpresa);
        if ($info === null) {
            return;
        }
        if (self::cuentaCompatible($info['tipo_cuenta'], $info['cuenta_codigo'])) {
            return;
        }

        throw new Exception(sprintf(
            'La cuenta %s - %s no corresponde al concepto «%s», que admite cuentas de tipo: %s. '
            . 'Elija una cuenta de esa naturaleza (o corrija el tipo de cuenta del concepto en Asientos Tipo).',
            $info['cuenta_codigo'],
            $info['cuenta_nombre'],
            $info['concepto'],
            str_replace(',', ', ', (string) $info['tipo_cuenta'])
        ));
    }

    /**
     * Elimina lógicamente un asiento programado dentro de una transacción.
     */
    public function eliminar(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $this->db->beginTransaction();
        try {
            $anterior = $this->repo->findByIdAndEmpresa($id, $idEmpresa);
            if (!$anterior) {
                throw new Exception('El asiento programado solicitado no existe o no pertenece a su empresa.');
            }

            $ok = $this->repo->delete($id, $idEmpresa, $idUsuario);

            // Registrar log de auditoría
            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'ELIMINAR ASIENTO PROGRAMADO',
                'asientos_programados',
                $id,
                $anterior,
                null
            );

            $this->db->commit();
            return $ok;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Sugerencia de «Reglas por Proveedores»: copia al proveedor destino todas las cuentas propias
     * que el proveedor origen tiene en el asiento de compras (conceptos + IVA por tarifa).
     *
     * Solo aplica si el destino aún no tiene cuentas propias en ese asiento (no pisa una
     * configuración existente). Todo en una transacción, bajo candado del destino.
     *
     * @return int cuentas copiadas
     */
    public function copiarReglasCompraProveedor(int $idOrigen, int $idDestino, int $idEmpresa, int $idUsuario): int
    {
        if ($idOrigen <= 0 || $idDestino <= 0 || $idOrigen === $idDestino) {
            throw new Exception('Proveedores no válidos.');
        }
        $origen  = $this->repo->getNombreProveedorEmpresa($idEmpresa, $idOrigen);
        $destino = $this->repo->getNombreProveedorEmpresa($idEmpresa, $idDestino);
        if ($origen === null || $destino === null) {
            throw new Exception('El proveedor no existe o no pertenece a su empresa.');
        }

        $this->db->beginTransaction();
        try {
            $this->repo->lockReglasProveedor($idEmpresa, $idDestino);

            if ($this->repo->getReglasCompraProveedor($idEmpresa, $idDestino)) {
                throw new Exception("{$destino} ya tiene cuentas propias: revíselas en su tarjeta.");
            }
            $reglas = $this->repo->getReglasCompraProveedor($idEmpresa, $idOrigen);
            if (!$reglas) {
                throw new Exception("{$origen} ya no tiene cuentas propias que copiar.");
            }

            $creadas = [];
            foreach ($reglas as $r) {
                $creadas[] = $this->repo->create([
                    'id_empresa'        => $idEmpresa,
                    'id_usuario'        => $idUsuario,
                    'id_asiento_tipo'   => (int) $r['id_asiento_tipo'],
                    'id_cuenta'         => (int) $r['id_cuenta'],
                    'id_referencia'     => $idDestino,
                    'tipo_referencia'   => 'proveedor',
                    'referencia_texto'  => null,
                    'codigo_tarifa_iva' => $r['codigo_tarifa_iva'],
                    'direccion_iva'     => $r['direccion_iva'],
                    'created_by'        => $idUsuario,
                ]);
            }

            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'COPIAR REGLAS PROVEEDOR',
                'asientos_programados',
                $idDestino,
                null,
                [
                    'id_proveedor_origen'  => $idOrigen,
                    'proveedor_origen'     => $origen,
                    'id_proveedor_destino' => $idDestino,
                    'proveedor_destino'    => $destino,
                    'reglas_origen'        => array_column($reglas, 'id'),
                    'reglas_creadas'       => $creadas,
                ]
            );

            $this->db->commit();
            return count($creadas);
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }


    // ── Reglas por entidad: guardar una celda y asignar en bloque ───────────────────────────────

    /** Tope de filas de una asignación en bloque (docs/diseno/asignacion-cuentas-en-bloque.md). */
    public const MAX_BLOQUE = 2000;

    /** Dirección del IVA por dimensión según el tipo de asiento (direccion_iva). */
    private static function direccionIva(string $tipoAsiento): string
    {
        return match ($tipoAsiento) {
            'adquisiciones_compras' => 'compra',
            'recibos_venta'         => 'recibo',
            default                 => 'venta',
        };
    }

    /**
     * Guarda la cuenta de UN concepto de una entidad (celda de la tabla de reglas o «Copiar de
     * General» de una fila): la crea o, si ya tenía una, la cambia. Antes vivía en
     * ConfiguracionContableController::guardarReglaDimensionAjax con SQL propio.
     *
     * $d: id_asiento_tipo, id_cuenta, tipo_referencia, id_referencia | referencia_texto,
     *     codigo_tarifa_iva (IVA por tarifa), tipo_asiento.
     */
    public function guardarReglaDimension(array $d, int $idEmpresa, int $idUsuario): void
    {
        $idAsientoTipo   = (int) ($d['id_asiento_tipo'] ?? 0);
        $idCuenta        = (int) ($d['id_cuenta'] ?? 0);
        $idReferencia    = (int) ($d['id_referencia'] ?? 0);
        $tipoReferencia  = trim((string) ($d['tipo_referencia'] ?? ''));
        $referenciaTexto = trim((string) ($d['referencia_texto'] ?? ''));
        $codigoTarifaIva = trim((string) ($d['codigo_tarifa_iva'] ?? ''));
        $esItem = $tipoReferencia === 'item_compra';
        $esOverrideIva = $codigoTarifaIva !== ''
            && ($esItem || in_array($tipoReferencia, ['cliente', 'proveedor', 'producto', 'categoria', 'marca', 'palabra_clave'], true));

        if (($idAsientoTipo <= 0 && !$esOverrideIva) || $idCuenta <= 0 || $tipoReferencia === ''
            || ($esItem ? $referenciaTexto === '' : $idReferencia <= 0)) {
            throw new Exception('Parámetros incompletos. Debe seleccionar una entidad/ítem y una cuenta válida.');
        }
        // Regla por palabra clave: debe ser de esta empresa (el id llega del navegador).
        if ($tipoReferencia === 'palabra_clave'
            && (new \App\repositories\modulos\ReglaPalabraClaveRepository())->getById($idEmpresa, $idReferencia) === null) {
            throw new Exception('La regla por palabra clave ya no existe.');
        }

        $data = [
            'id_asiento_tipo'   => $esOverrideIva ? 0 : $idAsientoTipo,
            'id_cuenta'         => $idCuenta,
            'id_referencia'     => $esItem ? null : $idReferencia,
            'tipo_referencia'   => $tipoReferencia,
            'referencia_texto'  => $esItem ? $referenciaTexto : null,
            'codigo_tarifa_iva' => $esOverrideIva ? $codigoTarifaIva : null,
            'direccion_iva'     => $esOverrideIva ? self::direccionIva(trim((string) ($d['tipo_asiento'] ?? ''))) : null,
        ];

        $idExistente = $this->repo->findReglaDimension(
            $idEmpresa, $idAsientoTipo, $tipoReferencia,
            $esItem ? null : $idReferencia, $esItem ? $referenciaTexto : null,
            $esOverrideIva ? $codigoTarifaIva : null
        );
        if ($idExistente) {
            $this->actualizar($idExistente, $data, $idEmpresa, $idUsuario);
        } else {
            $this->registrar($data, $idEmpresa, $idUsuario);
        }
    }

    /**
     * Resuelve qué entidades abarca una asignación en bloque.
     *
     * $sel: dim, tipo_asiento, principales (string[]), y
     *   - claves (string[]): las marcadas a mano (se validan contra la empresa), o
     *   - todas = true + q, anio, solo_sin_cuenta: todas las que cumplen los filtros de pantalla
     *     (se recalculan aquí, así se aplica exactamente lo que el usuario filtró).
     *
     * @return array{dim:string, tipo_asiento:string, tipo_referencia:string, es_item:bool, entidades:array<string,string>}
     */
    private function resolverSeleccionBloque(array $sel, int $idEmpresa): array
    {
        $dim         = trim((string) ($sel['dim'] ?? ''));
        $tipoAsiento = trim((string) ($sel['tipo_asiento'] ?? ''));
        $principales = array_values(array_filter(array_map('trim', (array) ($sel['principales'] ?? []))));
        $esItem = $dim === 'producto' && $tipoAsiento === 'adquisiciones_compras';

        // Proveedores: «todos los que coinciden con el filtro» solo con algo escrito en el buscador
        // (sin él, la selección no responde a ningún criterio: el nombre no dice qué vende).
        if ($dim === 'proveedor' && !empty($sel['todas']) && trim((string) ($sel['q'] ?? '')) === '') {
            throw new Exception('Para seleccionar todos los proveedores del filtro, primero escriba en el buscador qué proveedores busca (p. ej. gasolinera).');
        }

        try {
            if (!empty($sel['todas'])) {
                $anio = trim((string) ($sel['anio'] ?? ''));
                $entidades = $this->repo->clavesEntidadesRegla(
                    $idEmpresa, $dim, $tipoAsiento, $principales,
                    trim((string) ($sel['q'] ?? '')), ctype_digit($anio) ? (int) $anio : null,
                    !empty($sel['solo_sin_cuenta']), self::MAX_BLOQUE
                );
            } else {
                $claves = (array) ($sel['claves'] ?? []);
                $entidades = count($claves) > self::MAX_BLOQUE
                    ? $claves    // se rechaza abajo por el tope, sin consultar
                    : $this->repo->filtrarClavesEntidadesRegla($idEmpresa, $dim, $tipoAsiento, $claves);
            }
        } catch (\InvalidArgumentException $e) {
            throw new Exception($e->getMessage());
        }

        if (!$entidades) {
            throw new Exception('No hay nada seleccionado (o lo seleccionado ya no existe).');
        }
        if (count($entidades) > self::MAX_BLOQUE) {
            throw new Exception('Son más de ' . number_format(self::MAX_BLOQUE, 0, ',', '.')
                . ' filas. Acote la selección con el buscador o el año y vuelva a intentarlo.');
        }
        // Filas que el usuario quitó en la confirmación (p. ej. un proveedor que no compra lo mismo);
        // después del tope, cuando $entidades ya está validada (clave => nombre).
        foreach ((array) ($sel['excluir'] ?? []) as $x) {
            unset($entidades[(string) $x]);
        }
        if (!$entidades) {
            throw new Exception('Quitó todas las filas seleccionadas: no queda nada que asignar.');
        }
        return [
            'dim'             => $dim,
            'tipo_asiento'    => $tipoAsiento,
            'tipo_referencia' => $esItem ? 'item_compra' : $dim,
            'es_item'         => $esItem,
            'entidades'       => $entidades,
        ];
    }

    /** Concepto (de ese tipo de asiento) y cuenta válidos para asignar en bloque; si no, excepción. */
    private function validarConceptoYCuentaBloque(int $idAsientoTipo, int $idCuenta, string $tipoAsiento, int $idEmpresa): array
    {
        $concepto = $idAsientoTipo > 0 ? $this->repo->getAsientoTipoVivo($idAsientoTipo) : null;
        if ($concepto === null || (string) $concepto['tipo_asiento'] !== $tipoAsiento) {
            throw new Exception('Elija el concepto al que se asignará la cuenta.');
        }
        $cuenta = $idCuenta > 0 ? $this->repo->getCuentaMovimientoEmpresa($idEmpresa, $idCuenta) : null;
        if ($cuenta === null) {
            throw new Exception('Elija una cuenta de movimiento del plan de cuentas de la empresa.');
        }
        if (!self::cuentaCompatible($concepto['tipo_cuenta'], $cuenta['codigo'])) {
            throw new Exception(sprintf(
                'La cuenta %s - %s no corresponde al concepto «%s», que admite cuentas de tipo: %s.',
                $cuenta['codigo'], $cuenta['nombre'], $concepto['concepto'],
                str_replace(',', ', ', (string) $concepto['tipo_cuenta'])
            ));
        }
        return [$concepto, $cuenta];
    }

    /**
     * Reparte la selección según la regla que cada entidad ya tiene en ese concepto:
     * nuevas (sin cuenta propia), iguales (ya tienen esa cuenta) y distintas (otra cuenta).
     */
    private function planAsignacionBloque(array $res, int $idAsientoTipo, int $idCuenta, int $idEmpresa): array
    {
        $existentes = [];
        foreach ($this->repo->getReglasDeEntidades(
            $idEmpresa, $res['tipo_referencia'], array_map('strval', array_keys($res['entidades'])),
            $res['tipo_asiento'], self::direccionIva($res['tipo_asiento'])
        ) as $r) {
            if ((int) $r['id_asiento_tipo'] === $idAsientoTipo && !isset($existentes[(string) $r['clave']])) {
                $existentes[(string) $r['clave']] = $r;
            }
        }
        $plan = ['nuevas' => [], 'iguales' => [], 'distintas' => []];
        foreach ($res['entidades'] as $clave => $nombre) {
            $clave = (string) $clave;
            $r = $existentes[$clave] ?? null;
            if ($r === null || empty($r['id_cuenta'])) {
                $plan['nuevas'][$clave] = ['nombre' => $nombre, 'regla' => $r];
            } elseif ((int) $r['id_cuenta'] === $idCuenta) {
                $plan['iguales'][$clave] = ['nombre' => $nombre, 'regla' => $r];
            } else {
                $plan['distintas'][$clave] = ['nombre' => $nombre, 'regla' => $r];
            }
        }
        return $plan;
    }

    /**
     * Lo que haría una asignación en bloque, sin escribir nada (para la confirmación de pantalla).
     *
     * @return array{total:int, nuevas:int, iguales:int, distintas:int, lista_distintas:array, concepto:string, cuenta:string}
     */
    public function previsualizarAsignacionBloque(array $sel, int $idAsientoTipo, int $idCuenta, int $idEmpresa): array
    {
        $res = $this->resolverSeleccionBloque($sel, $idEmpresa);
        [$concepto, $cuenta] = $this->validarConceptoYCuentaBloque($idAsientoTipo, $idCuenta, $res['tipo_asiento'], $idEmpresa);
        $plan = $this->planAsignacionBloque($res, $idAsientoTipo, $idCuenta, $idEmpresa);

        $lista = [];
        foreach (array_slice($plan['distintas'], 0, 100, true) as $x) {
            $lista[] = [
                'nombre' => $x['nombre'],
                'cuenta' => trim(($x['regla']['cuenta_codigo'] ?? '') . ' - ' . ($x['regla']['cuenta_nombre'] ?? ''), ' -'),
            ];
        }
        return [
            'total'           => count($res['entidades']),
            'nuevas'          => count($plan['nuevas']),
            'iguales'         => count($plan['iguales']),
            'distintas'       => count($plan['distintas']),
            'lista_distintas' => $lista,
            'concepto'        => (string) $concepto['concepto'],
            'cuenta'          => $cuenta['codigo'] . ' - ' . $cuenta['nombre'],
            // Proveedores: qué se le compra a cada uno y cuáles no compran lo mismo que la mayoría.
            'compras'         => $res['tipo_referencia'] === 'proveedor'
                ? self::analizarComprasProveedores($res['entidades'],
                    $this->repo->getItemsCompradosPorProveedor($idEmpresa, array_map('intval', array_keys($res['entidades']))))
                : null,
        ];
    }

    /** Proveedores que se listan en la confirmación de la asignación en bloque. */
    public const MAX_PROVEEDORES_CONFIRMACION = 200;

    /**
     * Qué compran los proveedores de una asignación en bloque y si compran lo mismo (solo datos de
     * la empresa). Las «palabras comunes» son las palabras de sus ítems (PalabraClave::tokens) que
     * están en MÁS DE LA MITAD de los proveedores con compras; un proveedor «no encaja» si no tiene
     * ninguna. Sin palabra común (y con 2 o más proveedores con compras), ninguno encaja.
     *
     * @param array<string,string> $entidades  clave (id) => nombre
     * @param array<int,array{items:array<int,array{item:string,lineas:int}>, total:int}> $compras
     * @return array{comunes:string[], sin_comun:bool, no_encajan:int, sin_compras:int, con_compras:int,
     *               proveedores:array<int,array{clave:string,nombre:string,items:string[],total_items:int,encaja:?bool}>}
     */
    public static function analizarComprasProveedores(array $entidades, array $compras): array
    {
        $tokens = [];
        foreach ($entidades as $clave => $nombre) {
            $c = $compras[(int) $clave] ?? null;
            if (!$c || !$c['items']) {
                continue;
            }
            $set = [];
            foreach ($c['items'] as $it) {
                foreach (\App\Helpers\PalabraClave::tokens($it['item']) as $w) {
                    $set[$w] = true;
                }
            }
            $tokens[(string) $clave] = $set;
        }
        $conCompras = count($tokens);
        $comunes = [];
        if ($conCompras >= 2) {
            $umbral = intdiv($conCompras, 2) + 1;
            $freq = [];
            foreach ($tokens as $set) {
                foreach (array_keys($set) as $w) {
                    $freq[$w] = ($freq[$w] ?? 0) + 1;
                }
            }
            $freq = array_filter($freq, static fn(int $n): bool => $n >= $umbral);
            arsort($freq);
            $comunes = array_map('strval', array_keys($freq));
        }

        $lista = [];
        $noEncajan = 0;
        foreach ($entidades as $clave => $nombre) {
            $clave = (string) $clave;
            $c = $compras[(int) $clave] ?? null;
            $encaja = null; // sin compras: no se puede saber
            if (isset($tokens[$clave]) && $conCompras >= 2) {
                $encaja = false;
                foreach ($comunes as $w) {
                    if (isset($tokens[$clave][$w])) {
                        $encaja = true;
                        break;
                    }
                }
                if (!$encaja) {
                    $noEncajan++;
                }
            }
            $lista[] = [
                'clave'       => $clave,
                'nombre'      => (string) $nombre,
                'items'       => array_slice(array_column($c['items'] ?? [], 'item'), 0, 5),
                'total_items' => (int) ($c['total'] ?? 0),
                'encaja'      => $encaja,
            ];
        }
        // Primero los que no encajan, luego los que sí y al final los que no tienen compras.
        $orden = static fn(?bool $e): int => $e === false ? 0 : ($e === true ? 1 : 2);
        usort($lista, static fn(array $a, array $b): int => [$orden($a['encaja']), $a['nombre']] <=> [$orden($b['encaja']), $b['nombre']]);

        return [
            'comunes'     => array_slice($comunes, 0, 6),
            'sin_comun'   => $conCompras >= 2 && !$comunes,
            'no_encajan'  => $noEncajan,
            'sin_compras' => count($entidades) - $conCompras,
            'con_compras' => $conCompras,
            'proveedores' => array_slice($lista, 0, self::MAX_PROVEEDORES_CONFIRMACION),
        ];
    }

    /**
     * Pone la misma cuenta, en un concepto, a todas las entidades seleccionadas. Las que ya tienen
     * otra cuenta en ese concepto se dejan como están salvo $reemplazar. Una transacción, bajo
     * candado de la dimensión, con un solo registro de auditoría (antes/después).
     * Idempotente: repetirla no duplica reglas.
     *
     * @return array{asignadas:int, reemplazadas:int, omitidas:int, iguales:int}
     */
    public function asignarCuentaEnBloque(array $sel, int $idAsientoTipo, int $idCuenta, bool $reemplazar, int $idEmpresa, int $idUsuario): array
    {
        $res = $this->resolverSeleccionBloque($sel, $idEmpresa);
        [$concepto, $cuenta] = $this->validarConceptoYCuentaBloque($idAsientoTipo, $idCuenta, $res['tipo_asiento'], $idEmpresa);

        $this->db->beginTransaction();
        try {
            $this->repo->lockReglasDimension($idEmpresa, $res['tipo_referencia']);
            // Se relee bajo el candado: lo que vio la confirmación pudo cambiar.
            $plan = $this->planAsignacionBloque($res, $idAsientoTipo, $idCuenta, $idEmpresa);

            $creadas = [];
            foreach ($plan['nuevas'] as $clave => $x) {
                if (!empty($x['regla']['id'])) {
                    // Regla sin cuenta (dato viejo): se completa en lugar de crear otra.
                    $this->repo->actualizarCuentaRegla((int) $x['regla']['id'], $idEmpresa, $idCuenta, $idUsuario);
                    $creadas[] = (int) $x['regla']['id'];
                    continue;
                }
                $creadas[] = $this->repo->create([
                    'id_empresa'        => $idEmpresa,
                    'id_usuario'        => $idUsuario,
                    'id_asiento_tipo'   => $idAsientoTipo,
                    'id_cuenta'         => $idCuenta,
                    'id_referencia'     => $res['es_item'] ? null : (int) $clave,
                    'tipo_referencia'   => $res['tipo_referencia'],
                    'referencia_texto'  => $res['es_item'] ? (string) $clave : null,
                    'codigo_tarifa_iva' => null,
                    'direccion_iva'     => null,
                    'created_by'        => $idUsuario,
                ]);
            }

            $antes = [];
            if ($reemplazar) {
                foreach ($plan['distintas'] as $x) {
                    $id = (int) $x['regla']['id'];
                    $antes[$id] = ['entidad' => $x['nombre'], 'id_cuenta' => (int) $x['regla']['id_cuenta'],
                                   'cuenta' => ($x['regla']['cuenta_codigo'] ?? '') . ' - ' . ($x['regla']['cuenta_nombre'] ?? '')];
                    $this->repo->actualizarCuentaRegla($id, $idEmpresa, $idCuenta, $idUsuario);
                }
            }

            $resultado = [
                'asignadas'    => count($creadas),
                'reemplazadas' => count($antes),
                'omitidas'     => $reemplazar ? 0 : count($plan['distintas']),
                'iguales'      => count($plan['iguales']),
            ];
            if ($creadas || $antes) {
                $this->logService->registrar(
                    $idUsuario,
                    $idEmpresa,
                    'ASIGNAR CUENTA EN BLOQUE',
                    'asientos_programados',
                    null,
                    $antes ? ['reglas_reemplazadas' => $antes] : null,
                    [
                        'tipo_asiento'     => $res['tipo_asiento'],
                        'dimension'        => $res['tipo_referencia'],
                        'concepto'         => $concepto['concepto'],
                        'id_asiento_tipo'  => $idAsientoTipo,
                        'id_cuenta'        => $idCuenta,
                        'cuenta'           => $cuenta['codigo'] . ' - ' . $cuenta['nombre'],
                        'reglas_asignadas' => $creadas,
                        'reglas_reemplazadas' => array_keys($antes),
                    ] + $resultado
                );
            }

            $this->db->commit();
            return $resultado;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * «Copiar de General» para todas las entidades seleccionadas: a cada una le pone, como cuentas
     * propias, las de la configuración General que todavía no tenga (no pisa ninguna). En Tipo de
     * Producción no se copia el IVA por tarifa (esa dimensión no lo admite). Una transacción, bajo
     * candado, con un registro de auditoría.
     *
     * @return array{cuentas:int, entidades:int, seleccionadas:int}
     */
    public function copiarGeneralEnBloque(array $sel, int $idEmpresa, int $idUsuario): array
    {
        $res = $this->resolverSeleccionBloque($sel, $idEmpresa);
        $tipoRefIva = $res['dim'] === 'tipo_produccion' ? null : match ($res['tipo_asiento']) {
            'adquisiciones_compras' => 'iva_compras_factura',
            'recibos_venta'         => 'iva_recibos_venta',
            default                 => 'iva_ventas_factura',
        };
        $generales = $this->repo->getCuentasGeneralesParaCopiar($idEmpresa, $res['tipo_asiento'], $tipoRefIva);
        if (!$generales) {
            throw new Exception('La configuración General todavía no tiene cuentas que copiar.');
        }
        $direccion = self::direccionIva($res['tipo_asiento']);
        $normTarifa = fn($t) => ltrim((string) $t, '0');

        $this->db->beginTransaction();
        try {
            $this->repo->lockReglasDimension($idEmpresa, $res['tipo_referencia']);

            $tiene = [];   // clave => ['t:12' => true, 'iva:4' => true]
            foreach ($this->repo->getReglasDeEntidades(
                $idEmpresa, $res['tipo_referencia'], array_map('strval', array_keys($res['entidades'])),
                $res['tipo_asiento'], $direccion
            ) as $r) {
                $k = (int) $r['id_asiento_tipo'] > 0 ? 't:' . (int) $r['id_asiento_tipo'] : 'iva:' . $normTarifa($r['codigo_tarifa_iva']);
                $tiene[(string) $r['clave']][$k] = true;
            }

            $creadas = [];
            $entidadesTocadas = 0;
            foreach ($res['entidades'] as $clave => $nombre) {
                $clave = (string) $clave;
                $antes = count($creadas);
                foreach ($generales as $g) {
                    $k = $g['tarifa'] === null ? 't:' . $g['id_asiento_tipo'] : 'iva:' . $normTarifa($g['tarifa']);
                    if (isset($tiene[$clave][$k])) {
                        continue;
                    }
                    $creadas[] = $this->repo->create([
                        'id_empresa'        => $idEmpresa,
                        'id_usuario'        => $idUsuario,
                        'id_asiento_tipo'   => $g['id_asiento_tipo'],
                        'id_cuenta'         => $g['id_cuenta'],
                        'id_referencia'     => $res['es_item'] ? null : (int) $clave,
                        'tipo_referencia'   => $res['tipo_referencia'],
                        'referencia_texto'  => $res['es_item'] ? $clave : null,
                        'codigo_tarifa_iva' => $g['tarifa'],
                        'direccion_iva'     => $g['tarifa'] !== null ? $direccion : null,
                        'created_by'        => $idUsuario,
                    ]);
                }
                if (count($creadas) > $antes) {
                    $entidadesTocadas++;
                }
            }

            if ($creadas) {
                $this->logService->registrar(
                    $idUsuario,
                    $idEmpresa,
                    'COPIAR GENERAL EN BLOQUE',
                    'asientos_programados',
                    null,
                    null,
                    [
                        'tipo_asiento'   => $res['tipo_asiento'],
                        'dimension'      => $res['tipo_referencia'],
                        'entidades'      => $entidadesTocadas,
                        'reglas_creadas' => $creadas,
                    ]
                );
            }

            $this->db->commit();
            return ['cuentas' => count($creadas), 'entidades' => $entidadesTocadas, 'seleccionadas' => count($res['entidades'])];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Tipos de asiento cuyas cuentas se pueden asignar desde el aviso de asientos pendientes, con
     * el tercero que puede tener cuentas propias en cada uno (cascada "la entidad manda").
     */
    public const ENTIDAD_ASIGNABLE_AVISO = [
        'adquisiciones_compras' => 'proveedor',
        'ventas_factura'        => 'cliente',
        'recibos_venta'         => 'cliente',
    ];

    /** Dimensiones por línea que admite cada tipo de asiento (compras usa el ítem por nombre, no el producto). */
    public const DIMENSIONES_ASIGNABLES_AVISO = [
        'adquisiciones_compras' => ['categoria', 'marca'],
        'ventas_factura'        => ['producto', 'categoria', 'marca'],
        'recibos_venta'         => ['producto', 'categoria', 'marca'],
    ];

    /**
     * Asigna, desde el aviso de asientos pendientes (asientos_pendientes.js), la cuenta que le falta
     * a un asiento. Según $d['clase']:
     *  - 'entidad': un concepto del asiento, en la General ($d['destino'] = 'general') o como cuenta
     *               propia del proveedor/cliente ('entidad', con $d['id_entidad']).
     *  - 'item':    un concepto de compras, en la General o solo para un ítem de compra por su nombre
     *               ('entidad', con $d['referencia_texto']).
     *  - 'dimension': un concepto en la General o solo para un producto/categoría/marca
     *               ($d['dimension'], $d['id_entidad']); ver DIMENSIONES_ASIGNABLES_AVISO.
     *  - 'forma':   una forma de cobro/pago ($d['id_forma'], $d['flujo'] = cobro|pago).
     *  - 'opcion':  un concepto de Ingresos/Egresos ($d['id_opcion'], $d['naturaleza'] = ingreso|egreso).
     *  - 'palabra': un concepto de compras en una regla por palabra clave ($d['id_regla']) o en la
     *               regla nueva de $d['palabra']; ver asignarPalabraDesdeAviso().
     * SOLO completa lo que falta: si ese lugar ya tiene cuenta no la cambia (eso se hace a conciencia
     * en Configuración Contable). Una transacción, bajo candado del destino, con auditoría.
     *
     * Si el llamador ya tiene una transacción abierta (aprobación de una propuesta de la Red
     * Contable), corre dentro de ella. $origen va al log de la regla.
     *
     * @return array{mensaje:string, cuenta:string, id_asiento_programado?:int}
     */
    public function asignarCuentaDesdeAviso(array $d, int $idEmpresa, int $idUsuario, ?string $origen = null): array
    {
        if ($origen !== null && trim($origen) !== '') {
            $this->origenAviso = trim($origen);
        }
        $cuenta = $this->repo->getCuentaMovimientoEmpresa($idEmpresa, (int) ($d['id_cuenta'] ?? 0));
        if ($cuenta === null) {
            throw new Exception('Elija una cuenta de movimiento del plan de cuentas de la empresa.');
        }
        $clase = (string) ($d['clase'] ?? '');
        return match ($clase) {
            'entidad', 'item', 'dimension' => $this->asignarConceptoDesdeAviso($clase, $d, $cuenta, $idEmpresa, $idUsuario),
            'palabra'         => $this->asignarPalabraDesdeAviso($d, $cuenta, $idEmpresa, $idUsuario),
            'forma', 'opcion' => $this->asignarFormaOpcionDesdeAviso($clase, $d, $cuenta, $idEmpresa, $idUsuario),
            default           => throw new Exception('No se reconoce qué cuenta asignar.'),
        };
    }

    /**
     * Fila «Por palabra clave» del aviso (solo Adquisiciones de Compras): con $d['id_regla'] completa
     * la cuenta del concepto en esa regla; si no, crea (o reutiliza) la regla general de
     * $d['palabra'] y le pone la cuenta. Regla y cuenta en UNA transacción: si la cuenta no se puede
     * guardar, la regla tampoco queda.
     */
    private function asignarPalabraDesdeAviso(array $d, array $cuenta, int $idEmpresa, int $idUsuario): array
    {
        $idAsientoTipo = (int) ($d['id_asiento_tipo'] ?? 0);
        $concepto = $this->repo->getAsientoTipoVivo($idAsientoTipo);
        if ($concepto === null || $concepto['tipo_asiento'] !== \App\repositories\modulos\ReglaPalabraClaveRepository::TIPO_ASIENTO) {
            throw new Exception('El concepto contable no es válido.');
        }
        $idRegla = (int) ($d['id_regla'] ?? 0);
        $palabra = trim((string) ($d['palabra'] ?? ''));
        if ($idRegla <= 0 && $palabra === '') {
            throw new Exception('Indique la palabra clave.');
        }
        // Validación de la cuenta ANTES de crear nada (la regla se valida igual al guardarla).
        $this->validarNaturalezaCuenta(['id_asiento_tipo' => $idAsientoTipo, 'id_cuenta' => (int) $cuenta['id']], $idEmpresa);

        $servicioReglas = new ReglaPalabraClaveService();
        $propia = $this->abrirTransaccionAviso();
        try {
            if ($idRegla > 0) {
                $regla = (new \App\repositories\modulos\ReglaPalabraClaveRepository())->getById($idEmpresa, $idRegla);
                if ($regla === null || ($regla['estado'] ?? '') !== 'activo') {
                    throw new Exception('La regla por palabra clave ya no existe o está apagada.');
                }
                $creada = false;
            } else {
                ['regla' => $regla, 'creada' => $creada] = $servicioReglas->reglaDePalabraEnTransaccion($palabra, $idEmpresa, $idUsuario);
            }
            $idRegla = (int) $regla['id'];
            $data = [
                'id_asiento_tipo' => $idAsientoTipo,
                'id_cuenta'       => (int) $cuenta['id'],
                'id_referencia'   => $idRegla,
                'tipo_referencia' => 'palabra_clave',
            ];
            $this->rules->validar($data);
            $this->repo->lockAsignacionConcepto($idEmpresa, 'palabra_clave', (string) $idRegla, $idAsientoTipo);
            $existente = $this->repo->getReglaEntidadPorAsientoTipo($idEmpresa, 'palabra_clave', $idRegla, $idAsientoTipo);
            $res = $this->guardarReglaDesdeAviso($existente, $data, $cuenta, "«{$concepto['concepto']}»",
                "la regla por palabra clave «{$regla['nombre']}»", $idEmpresa, $idUsuario);
            $this->cerrarTransaccionAviso($propia);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->deshacerTransaccionAviso($propia);
            }
            throw $e;
        }
        if ($creada) {
            $res['mensaje'] = "Se creó la regla «{$regla['nombre']}» (palabra «{$palabra}»). " . $res['mensaje'];
        }
        return $res + ['id_regla' => $idRegla, 'regla' => (string) $regla['nombre']];
    }

    /** Concepto de asientos_tipo en la General, en un proveedor/cliente o en un ítem de compra. */
    private function asignarConceptoDesdeAviso(string $clase, array $d, array $cuenta, int $idEmpresa, int $idUsuario): array
    {
        $destino = (string) ($d['destino'] ?? '');
        if (!in_array($destino, ['general', 'entidad'], true)) {
            throw new Exception('Indique dónde guardar la cuenta.');
        }
        $idAsientoTipo = (int) ($d['id_asiento_tipo'] ?? 0);
        $concepto = $this->repo->getAsientoTipoVivo($idAsientoTipo);
        if ($concepto === null || !isset(self::ENTIDAD_ASIGNABLE_AVISO[$concepto['tipo_asiento']])) {
            throw new Exception('El concepto contable no es válido.');
        }

        $idReferencia = $idAsientoTipo;
        $tipoReferencia = $concepto['tipo_asiento'];
        $referenciaTexto = null;
        $donde = 'la configuración General';
        if ($destino === 'entidad') {
            if ($clase === 'item') {
                $referenciaTexto = trim((string) ($d['referencia_texto'] ?? ''));
                if ($concepto['tipo_asiento'] !== 'adquisiciones_compras' || $referenciaTexto === ''
                    || !$this->repo->existeItemCompraEmpresa($idEmpresa, $referenciaTexto)) {
                    throw new Exception('El ítem de compra no existe en los documentos de la empresa.');
                }
                $idReferencia = null;
                $tipoReferencia = 'item_compra';
                $donde = "el ítem «{$referenciaTexto}»";
            } elseif ($clase === 'dimension') {
                $tipoReferencia = (string) ($d['dimension'] ?? '');
                if (!in_array($tipoReferencia, self::DIMENSIONES_ASIGNABLES_AVISO[$concepto['tipo_asiento']] ?? [], true)) {
                    throw new Exception('Esta cuenta no se puede configurar por esa dimensión.');
                }
                $idReferencia = (int) ($d['id_entidad'] ?? 0);
                $nombre = $this->repo->getNombreDimensionEmpresa($tipoReferencia, $idEmpresa, $idReferencia);
                $etiqueta = ['producto' => 'el producto', 'categoria' => 'la categoría', 'marca' => 'la marca'][$tipoReferencia];
                if ($nombre === null) {
                    throw new Exception(ucfirst($etiqueta) . ' no existe o no pertenece a su empresa.');
                }
                $donde = "{$etiqueta} «{$nombre}»";
            } else {
                $tipoReferencia = self::ENTIDAD_ASIGNABLE_AVISO[$concepto['tipo_asiento']];
                $idReferencia = (int) ($d['id_entidad'] ?? 0);
                $nombre = $tipoReferencia === 'proveedor'
                    ? $this->repo->getNombreProveedorEmpresa($idEmpresa, $idReferencia)
                    : $this->repo->getNombreClienteEmpresa($idEmpresa, $idReferencia);
                if ($nombre === null) {
                    throw new Exception("El {$tipoReferencia} no existe o no pertenece a su empresa.");
                }
                $donde = "el {$tipoReferencia} {$nombre}";
            }
        }

        $data = [
            'id_asiento_tipo'  => $idAsientoTipo,
            'id_cuenta'        => (int) $cuenta['id'],
            'id_referencia'    => $idReferencia,
            'tipo_referencia'  => $tipoReferencia,
            'referencia_texto' => $referenciaTexto,
        ];
        $this->rules->validar($data);
        $this->validarNaturalezaCuenta($data, $idEmpresa);

        $propia = $this->abrirTransaccionAviso();
        try {
            $this->repo->lockAsignacionConcepto($idEmpresa, $tipoReferencia, (string) ($referenciaTexto ?? $idReferencia), $idAsientoTipo);

            $existente = match (true) {
                $destino === 'general'       => $this->repo->getReglaGeneralPorAsientoTipo($idEmpresa, $idAsientoTipo),
                $referenciaTexto !== null    => $this->repo->getReglaItemCompraPorAsientoTipo($idEmpresa, $referenciaTexto, $idAsientoTipo),
                default                      => $this->repo->getReglaEntidadPorAsientoTipo($idEmpresa, $tipoReferencia, (int) $idReferencia, $idAsientoTipo),
            };
            $res = $this->guardarReglaDesdeAviso($existente, $data, $cuenta, "«{$concepto['concepto']}»", $donde, $idEmpresa, $idUsuario);
            $this->cerrarTransaccionAviso($propia);
            return $res;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->deshacerTransaccionAviso($propia);
            }
            throw $e;
        }
    }

    /**
     * Forma de cobro/pago o concepto de Ingresos/Egresos. Su cuenta vive en dos sitios (la propia del
     * registro y la regla del flujo/naturaleza en asientos_programados), igual que cuando se asigna en
     * Configuración Contable: se escriben los dos, en la misma transacción.
     */
    private function asignarFormaOpcionDesdeAviso(string $clase, array $d, array $cuenta, int $idEmpresa, int $idUsuario): array
    {
        if ($clase === 'forma') {
            $flujo = (string) ($d['flujo'] ?? '');
            if (!in_array($flujo, ['cobro', 'pago'], true)) {
                throw new Exception('Flujo de la forma no válido.');
            }
            $id = (int) ($d['id_forma'] ?? 0);
            $tabla = 'empresa_formas_pago';
            $tipoReferencia = 'forma_' . $flujo;
            $que = "la forma de {$flujo}";
            $repoModulo = new \App\repositories\modulos\FormaPagoRepository();
        } else {
            $naturaleza = (string) ($d['naturaleza'] ?? '');
            if (!in_array($naturaleza, ['ingreso', 'egreso'], true)) {
                throw new Exception('Naturaleza del concepto no válida.');
            }
            $id = (int) ($d['id_opcion'] ?? 0);
            $tabla = 'empresa_opciones_ingreso_egreso';
            $tipoReferencia = 'opcion_' . $naturaleza;
            $que = "el concepto de {$naturaleza}s";
            $repoModulo = new \App\repositories\modulos\OpcionIngresoEgresoRepository();
        }

        $registro = $this->repo->getRegistroConCuentaFlujo($tabla, $idEmpresa, $id, $tipoReferencia);
        if ($registro === null) {
            throw new Exception(ucfirst($que) . ' no existe o no pertenece a su empresa.');
        }
        // Conceptos atados a un módulo (COMPRA, FACTURA_VENTA, ROL…): su cuenta es la del módulo
        // (mismo bloqueo que ConfiguracionContableController::guardarReglaOpcionAjax()).
        if ($clase === 'opcion' && $this->repo->tieneCuentaOficialPorComportamiento((string) $registro['comportamiento'])) {
            throw new Exception('Este concepto toma su cuenta de la configuración de su módulo (Adquisiciones/Ventas/Recibos/Nómina).');
        }

        $data = [
            'id_asiento_tipo' => 0,
            'id_cuenta'       => (int) $cuenta['id'],
            'id_referencia'   => $id,
            'tipo_referencia' => $tipoReferencia,
        ];
        $this->rules->validar($data);
        $nombre = trim((string) $registro['nombre']);

        $propia = $this->abrirTransaccionAviso();
        try {
            $this->repo->lockAsignacionConcepto($idEmpresa, $tipoReferencia, (string) $id, 0);
            $registro = $this->repo->getRegistroConCuentaFlujo($tabla, $idEmpresa, $id, $tipoReferencia);
            $actual = (int) ($registro['id_cuenta_regla'] ?? 0) ?: (int) ($registro['id_cuenta_contable'] ?? 0);
            if ($actual > 0 && $actual !== (int) $cuenta['id']) {
                $c = $this->repo->getCuentaMovimientoEmpresa($idEmpresa, $actual);
                throw new Exception(ucfirst($que) . " «{$nombre}» ya tiene la cuenta "
                    . ($c ? $c['codigo'] . ' - ' . $c['nombre'] : 'configurada')
                    . '. Si quiere cambiarla, hágalo en Configuración Contable.');
            }
            if (empty($registro['id_cuenta_contable'])) {
                $repoModulo->updateCuentaContable($id, $idEmpresa, (int) $cuenta['id'], $idUsuario);
            }
            $existente = !empty($registro['id_regla']) ? $this->repo->findByIdAndEmpresa((int) $registro['id_regla'], $idEmpresa) : null;
            $res = $this->guardarReglaDesdeAviso($existente, $data, $cuenta, "{$que} «{$nombre}»", '', $idEmpresa, $idUsuario);
            $this->cerrarTransaccionAviso($propia);
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->deshacerTransaccionAviso($propia);
            }
            throw $e;
        }

        // Concepto de anticipo: la misma cuenta pasa a la forma de anticipo si aún no tiene (lo
        // mismo que hace Configuración Contable). Es un complemento: si falla, lo asignado queda.
        if ($clase === 'opcion' && trim((string) $registro['comportamiento']) !== '') {
            // Dentro de la transacción de otro (Red Contable) va en su SAVEPOINT: un fallo del
            // complemento no debe abortar la transacción de afuera.
            $sp = !$propia;
            try {
                if ($sp) { $this->db->exec('SAVEPOINT aviso_anticipo'); }
                (new OpcionIngresoEgresoService())->propagarCuentaAnticipoAFormas($idEmpresa, $idUsuario, (string) $registro['comportamiento'], (int) $cuenta['id']);
                if ($sp) { $this->db->exec('RELEASE SAVEPOINT aviso_anticipo'); }
            } catch (\Throwable $e) {
                if ($sp) { $this->db->exec('ROLLBACK TO SAVEPOINT aviso_anticipo'); }
                \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            }
        }
        return $res;
    }

    /**
     * Crea (o completa, si existe sin cuenta) la regla y deja la auditoría. Va DENTRO de la
     * transacción del llamador. Si el lugar ya tiene esa misma cuenta no hace nada; si tiene otra, no
     * la pisa.
     *
     * @return array{mensaje:string, cuenta:string}
     */
    private function guardarReglaDesdeAviso(?array $existente, array $data, array $cuenta, string $que, string $donde, int $idEmpresa, int $idUsuario): array
    {
        $etiqueta = $cuenta['codigo'] . ' - ' . $cuenta['nombre'];
        $en = $donde !== '' ? " en {$donde}" : '';
        if ($existente && !empty($existente['id_cuenta'])) {
            if ((int) $existente['id_cuenta'] === (int) $cuenta['id']) {
                return ['mensaje' => ucfirst($que) . " ya tenía esa cuenta{$en}.", 'cuenta' => $etiqueta];
            }
            $actual = $this->repo->getCuentaMovimientoEmpresa($idEmpresa, (int) $existente['id_cuenta']);
            throw new Exception(ucfirst($que) . " ya tiene la cuenta "
                . ($actual ? $actual['codigo'] . ' - ' . $actual['nombre'] : 'configurada')
                . "{$en}. Si quiere cambiarla, hágalo en Configuración Contable.");
        }

        if ($existente) {
            // Fila viva sin cuenta: se completa en vez de crear otra.
            $id = (int) $existente['id'];
            $this->repo->update($id, $idEmpresa, $data + ['updated_by' => $idUsuario]);
            $accion = 'ACTUALIZAR ASIENTO PROGRAMADO';
        } else {
            $id = $this->repo->create($data + [
                'id_empresa' => $idEmpresa,
                'id_usuario' => $idUsuario,
                'created_by' => $idUsuario,
            ]);
            $accion = 'CREAR ASIENTO PROGRAMADO';
        }

        $nuevo = $this->repo->findByIdAndEmpresa($id, $idEmpresa);
        $this->logService->registrar(
            $idUsuario,
            $idEmpresa,
            $accion,
            'asientos_programados',
            $id,
            $existente ?: null,
            ($nuevo ?: []) + ['origen' => $this->origenAviso]
        );
        $aQue = str_starts_with($que, 'el ') ? 'al ' . substr($que, 3) : 'a ' . $que; // «a el concepto» → «al concepto»
        return ['mensaje' => "Cuenta {$etiqueta} asignada {$aQue}{$en}.", 'cuenta' => $etiqueta, 'id_asiento_programado' => $id];
    }

    /** Quién originó la asignación desde el aviso (va al log de la regla). */
    private string $origenAviso = 'aviso de asientos pendientes';

    /**
     * Las asignaciones desde el aviso abren su transacción; si el llamador ya tiene una (aprobación
     * de una propuesta de la Red Contable, que guarda la regla y la propuesta juntas) corren dentro
     * de ella y es el llamador quien confirma o deshace.
     */
    private function abrirTransaccionAviso(): bool
    {
        if ($this->db->inTransaction()) {
            return false;
        }
        $this->db->beginTransaction();
        return true;
    }

    private function cerrarTransaccionAviso(bool $propia): void
    {
        if ($propia) {
            $this->db->commit();
        }
    }

    private function deshacerTransaccionAviso(bool $propia): void
    {
        if ($propia && $this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }

    /**
     * Concepto de Facturas de Venta => su equivalente de Recibos de Venta. Recibos tiene catálogo
     * propio (database/migrations/20260715_create_recibos_venta_asientos_tipo.sql), espejo del de
     * facturas; un concepto de facturas sin entrada aquí no se copia (se informa como omitido).
     */
    private const MAPA_CONCEPTOS_FACTURA_A_RECIBO = [
        'PORCOBRARFACTURAVENTA'  => 'PORCOBRARRECIBOVENTA',
        'SUBTOTALFACTURAVENTA'   => 'SUBTOTALRECIBOVENTA',
        'PROPINAFACTURAVENTA'    => 'PROPINARECIBOVENTA',
        'ICEFACTURAVENTA'        => 'ICERECIBOVENTA',
        'DESCUENTOFACTURAVENTA'  => 'DESCUENTORECIBOVENTA',
        'COSTOFACTURAVENTA'      => 'COSTORECIBOVENTA',
        'INVENTARIOFACTURAVENTA' => 'INVENTARIORECIBOVENTA',
        'AJUSTEREDONDEOVENTA'    => 'AJUSTEREDONDEORECIBOVENTA',
    ];

    /** Dimensiones de reglas de ventas que se copian (las mismas de la cascada de AsientoBuilderService). */
    private const DIMENSIONES_VENTA = ['cliente', 'producto', 'categoria', 'marca', 'tipo_produccion'];
    /** El IVA por dimensión no usa Tipo de Producción. */
    private const DIMENSIONES_IVA_VENTA = ['cliente', 'producto', 'categoria', 'marca'];

    private const ETIQUETA_DIMENSION = [
        'cliente' => 'Cliente', 'producto' => 'Producto', 'categoria' => 'Categoría',
        'marca' => 'Marca', 'tipo_produccion' => 'Tipo de producción',
    ];

    /**
     * Vista previa de «Copiar configuración de Facturas de Venta» en Recibos de Venta: qué se
     * crearía, qué cuentas cambiarían y qué reglas de Recibos sobran (no existen en Facturas).
     * No escribe nada.
     */
    public function previsualizarCopiaFacturaARecibo(int $idEmpresa): array
    {
        $plan = $this->planCopiaFacturaARecibo($idEmpresa);
        $this->describirPlan($idEmpresa, $plan);

        $lista = fn(array $items) => array_slice(array_column($items, 'texto'), 0, 60);
        return [
            'crear'      => count($plan['crear']),
            'actualizar' => count($plan['actualizar']),
            'sobrantes'  => count($plan['sobrantes']),
            'iguales'    => $plan['iguales'],
            'omitidas'   => array_slice($plan['omitidas'], 0, 30),
            'detalle'    => [
                'crear'      => $lista($plan['crear']),
                'actualizar' => $lista($plan['actualizar']),
                'sobrantes'  => $lista($plan['sobrantes']),
            ],
        ];
    }

    /**
     * Copia a Recibos de Venta la configuración contable de Facturas de Venta: General, IVA por
     * tarifa y reglas por Cliente/Producto/Categoría/Marca/Tipo de producción (y el IVA de esas
     * dimensiones).
     *
     *  - 'completar': solo crea lo que a Recibos le falta; no toca ninguna cuenta ya puesta.
     *  - 'igualar':   además reemplaza las cuentas distintas y elimina (lógicamente) las reglas de
     *                 Recibos que no existen en Facturas: Recibos queda idéntico a Facturas.
     *
     * Todo en una transacción, bajo candado de la configuración de recibos de la empresa.
     *
     * @return array{creadas:int, actualizadas:int, eliminadas:int, omitidas:array}
     */
    public function copiarConfiguracionFacturaARecibo(int $idEmpresa, int $idUsuario, string $modo): array
    {
        if (!in_array($modo, ['completar', 'igualar'], true)) {
            throw new Exception('Modo de copia no válido.');
        }

        $this->db->beginTransaction();
        try {
            $this->repo->lockConfiguracionTipoAsiento($idEmpresa, 'recibos_venta');
            // El plan se arma dentro del candado: lo que se lee es lo que se escribe.
            $plan = $this->planCopiaFacturaARecibo($idEmpresa);

            $creadas = [];
            foreach ($plan['crear'] as $c) {
                $creadas[] = $this->repo->create([
                    'id_empresa'        => $idEmpresa,
                    'id_usuario'        => $idUsuario,
                    'id_asiento_tipo'   => $c['destino']['id_asiento_tipo'],
                    'id_cuenta'         => $c['id_cuenta'],
                    'id_referencia'     => $c['destino']['id_referencia'],
                    'tipo_referencia'   => $c['destino']['tipo_referencia'],
                    'referencia_texto'  => null,
                    'codigo_tarifa_iva' => $c['destino']['codigo_tarifa_iva'],
                    'direccion_iva'     => $c['destino']['direccion_iva'],
                    'created_by'        => $idUsuario,
                ]);
            }

            $actualizadas = [];
            $eliminadas   = [];
            if ($modo === 'igualar') {
                foreach ($plan['actualizar'] as $a) {
                    $this->repo->actualizarCuentaRegla($a['id_destino'], $idEmpresa, $a['id_cuenta'], $idUsuario);
                    $actualizadas[] = ['id' => $a['id_destino'], 'id_cuenta_anterior' => $a['id_cuenta_anterior'], 'id_cuenta' => $a['id_cuenta']];
                }
                foreach ($plan['sobrantes'] as $s) {
                    $this->repo->delete($s['id_destino'], $idEmpresa, $idUsuario);
                    $eliminadas[] = ['id' => $s['id_destino'], 'id_cuenta' => $s['id_cuenta_anterior']];
                }
            }

            if ($creadas || $actualizadas || $eliminadas) {
                $this->logService->registrar(
                    $idUsuario,
                    $idEmpresa,
                    'COPIAR CONFIGURACION FACTURA A RECIBO',
                    'asientos_programados',
                    null,
                    ['actualizadas' => $actualizadas, 'eliminadas' => $eliminadas],
                    [
                        'modo'                => $modo,
                        'reglas_creadas'      => $creadas,
                        'reglas_actualizadas' => array_column($actualizadas, 'id'),
                        'reglas_eliminadas'   => array_column($eliminadas, 'id'),
                    ]
                );
            }

            $this->db->commit();
            return [
                'creadas'      => count($creadas),
                'actualizadas' => count($actualizadas),
                'eliminadas'   => count($eliminadas),
                'omitidas'     => $plan['omitidas'],
            ];
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Compara las reglas de Facturas de Venta con las de Recibos de Venta por una clave común
     * (concepto equivalente + dimensión + entidad, o tarifa de IVA) y arma qué crear, qué cuenta
     * cambiar y qué sobra en Recibos.
     */
    private function planCopiaFacturaARecibo(int $idEmpresa): array
    {
        $conceptosRecibo = $this->repo->getConceptosPorCodigo(array_values(self::MAPA_CONCEPTOS_FACTURA_A_RECIBO));

        $origen = [];
        $omitidas = [];
        foreach ($this->repo->getReglasParaCopiar($idEmpresa, 'ventas_factura', 'iva_ventas_factura', 'venta') as $r) {
            $destino = $this->destinoReglaRecibo($r, $conceptosRecibo, true);
            if ($destino === null) {
                continue; // forma que el asiento no lee (p. ej. reglas 'general' antiguas sin referencia)
            }
            if (isset($destino['error'])) {
                $omitidas[] = $destino['error'];
                continue;
            }
            if ($r['cuenta_codigo'] === null) {
                $omitidas[] = "{$destino['concepto']}: la cuenta configurada en Facturas ya no existe en el plan de cuentas.";
                continue;
            }
            if ($destino['id_asiento_tipo'] > 0 && !self::cuentaCompatible($destino['tipo_cuenta'], $r['cuenta_codigo'])) {
                $omitidas[] = "{$destino['concepto']}: la cuenta {$r['cuenta_codigo']} - {$r['cuenta_nombre']} no corresponde a la naturaleza del concepto en Recibos.";
                continue;
            }
            $origen[$destino['clave']] ??= ['regla' => $r, 'destino' => $destino];
        }

        $actual = [];
        $duplicadas = [];
        foreach ($this->repo->getReglasParaCopiar($idEmpresa, 'recibos_venta', 'iva_recibos_venta', 'recibo') as $r) {
            $destino = $this->destinoReglaRecibo($r, $conceptosRecibo, false);
            if ($destino === null || isset($destino['error'])) {
                continue;
            }
            if (isset($actual[$destino['clave']])) {
                $duplicadas[] = ['regla' => $r, 'destino' => $destino];
                continue;
            }
            $actual[$destino['clave']] = ['regla' => $r, 'destino' => $destino];
        }

        $plan = ['crear' => [], 'actualizar' => [], 'sobrantes' => [], 'iguales' => 0, 'omitidas' => $omitidas];
        foreach ($origen as $clave => $o) {
            $a = $actual[$clave] ?? null;
            $item = [
                'destino'    => $o['destino'],
                'id_cuenta'  => (int) $o['regla']['id_cuenta'],
                'cuenta'     => $o['regla']['cuenta_codigo'] . ' - ' . $o['regla']['cuenta_nombre'],
            ];
            if ($a === null) {
                $plan['crear'][] = $item;
            } elseif ((int) $a['regla']['id_cuenta'] !== $item['id_cuenta']) {
                $plan['actualizar'][] = $item + [
                    'id_destino'         => (int) $a['regla']['id'],
                    'id_cuenta_anterior' => (int) $a['regla']['id_cuenta'],
                    'cuenta_anterior'    => trim(($a['regla']['cuenta_codigo'] ?? '?') . ' - ' . ($a['regla']['cuenta_nombre'] ?? 'cuenta eliminada')),
                ];
            } else {
                $plan['iguales']++;
            }
        }
        // Sobran: reglas de Recibos sin equivalente en Facturas, y duplicados de una misma clave.
        foreach (array_merge(array_values(array_diff_key($actual, $origen)), $duplicadas) as $a) {
            $plan['sobrantes'][] = [
                'destino'            => $a['destino'],
                'id_destino'         => (int) $a['regla']['id'],
                'id_cuenta_anterior' => (int) $a['regla']['id_cuenta'],
                'cuenta_anterior'    => trim(($a['regla']['cuenta_codigo'] ?? '?') . ' - ' . ($a['regla']['cuenta_nombre'] ?? 'cuenta eliminada')),
            ];
        }
        return $plan;
    }

    /**
     * Traduce una regla (de Facturas si $esOrigen, de Recibos si no) a cómo se guarda en Recibos y
     * a su clave de comparación. null = forma de regla que el asiento no lee; ['error'=>…] = no se
     * puede copiar.
     */
    private function destinoReglaRecibo(array $r, array $conceptosRecibo, bool $esOrigen): ?array
    {
        $idAsientoTipo = (int) $r['id_asiento_tipo'];
        $tipoRef       = (string) $r['tipo_referencia'];
        $idRef         = (int) $r['id_referencia'];
        $tarifa        = $r['tarifa_iva'] !== null ? (string) $r['tarifa_iva'] : null;

        // Conceptos de asientos_tipo: General o por dimensión.
        if ($idAsientoTipo > 0) {
            $codigoRecibo = $esOrigen
                ? (self::MAPA_CONCEPTOS_FACTURA_A_RECIBO[$r['concepto_codigo']] ?? null)
                : (string) $r['concepto_codigo'];
            $concepto = $codigoRecibo !== null ? ($conceptosRecibo[$codigoRecibo] ?? null) : null;
            if ($concepto === null) {
                return $esOrigen
                    ? ['error' => "{$r['concepto']}: no tiene concepto equivalente en Recibos de Venta."]
                    : null;
            }
            $tipoAsientoRegla = $esOrigen ? 'ventas_factura' : 'recibos_venta';
            $esGeneral = in_array($tipoRef, ['asientos tipo', $tipoAsientoRegla], true) && $idRef === $idAsientoTipo;
            if (!$esGeneral && !(in_array($tipoRef, self::DIMENSIONES_VENTA, true) && $idRef > 0)) {
                return null;
            }
            $idConcepto = (int) $concepto['id'];
            return [
                'clave'             => $esGeneral ? "c|{$codigoRecibo}|general" : "c|{$codigoRecibo}|{$tipoRef}|{$idRef}",
                'concepto'          => (string) $concepto['referencia'],
                'tipo_cuenta'       => (string) $concepto['tipo_cuenta'],
                'dimension'         => $esGeneral ? null : $tipoRef,
                'id_entidad'        => $esGeneral ? null : $idRef,
                'id_asiento_tipo'   => $idConcepto,
                'id_referencia'     => $esGeneral ? $idConcepto : $idRef,
                'tipo_referencia'   => $esGeneral ? 'recibos_venta' : $tipoRef,
                'codigo_tarifa_iva' => null,
                'direccion_iva'     => null,
            ];
        }

        // IVA General por tarifa.
        if (in_array($tipoRef, ['iva_ventas_factura', 'iva_recibos_venta'], true)) {
            if ($idRef <= 0) {
                return null;
            }
            return [
                'clave'             => "ivag|{$idRef}",
                'concepto'          => 'IVA ' . ($tarifa ?? "tarifa {$idRef}"),
                'tipo_cuenta'       => '',
                'dimension'         => null,
                'id_entidad'        => null,
                'id_asiento_tipo'   => 0,
                'id_referencia'     => $idRef,
                'tipo_referencia'   => 'iva_recibos_venta',
                'codigo_tarifa_iva' => null,
                'direccion_iva'     => null,
            ];
        }

        // IVA por dimensión.
        $codigoTarifa = trim((string) $r['codigo_tarifa_iva']);
        if ($codigoTarifa === '' || !in_array($tipoRef, self::DIMENSIONES_IVA_VENTA, true) || $idRef <= 0) {
            return null;
        }
        return [
            'clave'             => "ivad|{$tipoRef}|{$idRef}|{$codigoTarifa}",
            'concepto'          => 'IVA ' . ($tarifa ?? "tarifa {$codigoTarifa}"),
            'tipo_cuenta'       => '',
            'dimension'         => $tipoRef,
            'id_entidad'        => $idRef,
            'id_asiento_tipo'   => 0,
            'id_referencia'     => $idRef,
            'tipo_referencia'   => $tipoRef,
            'codigo_tarifa_iva' => $codigoTarifa,
            'direccion_iva'     => 'recibo',
        ];
    }

    /** Agrega a cada ítem del plan un 'texto' legible: concepto · dimensión entidad: cuenta(s). */
    private function describirPlan(int $idEmpresa, array &$plan): void
    {
        $ids = [];
        foreach (['crear', 'actualizar', 'sobrantes'] as $grupo) {
            foreach ($plan[$grupo] as $it) {
                if ($it['destino']['dimension'] !== null) {
                    $ids[$it['destino']['dimension']][] = $it['destino']['id_entidad'];
                }
            }
        }
        $nombres = [];
        foreach ($ids as $dim => $lista) {
            $nombres[$dim] = $this->repo->getNombresDimension($idEmpresa, $dim, $lista);
        }

        foreach (['crear', 'actualizar', 'sobrantes'] as $grupo) {
            foreach ($plan[$grupo] as &$it) {
                $d = $it['destino'];
                $donde = $d['dimension'] === null
                    ? 'General'
                    : self::ETIQUETA_DIMENSION[$d['dimension']] . ' ' . ($nombres[$d['dimension']][$d['id_entidad']] ?? "#{$d['id_entidad']}");
                $cuentas = match ($grupo) {
                    'crear'      => $it['cuenta'],
                    'actualizar' => "{$it['cuenta_anterior']} → {$it['cuenta']}",
                    'sobrantes'  => $it['cuenta_anterior'],
                };
                $it['texto'] = "{$d['concepto']} · {$donde}: {$cuentas}";
            }
            unset($it);
        }
    }

    /**
     * Obtiene la preferencia de método de contabilización de la empresa para un tipo de asiento.
     */
    /**
     * Tablas cuyos registros «usan» cada tipo de asiento del selector de Configuración Contable.
     * Un tipo sin entrada aquí (p. ej. Cierre del Ejercicio) se muestra siempre.
     */
    public const TABLAS_POR_TIPO_ASIENTO = [
        'ventas_factura'             => ['ventas_cabecera', 'notas_credito_cabecera', 'nota_debito_cabecera'],
        'factura_reembolso'          => ['factura_reembolso_cabecera'],
        'recibos_venta'              => ['recibos_venta_cabecera'],
        'consignacion_venta'         => ['consignaciones_ventas'],
        'ajuste_inventario'          => ['inventario_kardex'],
        'adquisiciones_compras'      => ['compras_cabecera', 'liquidaciones_cabecera'],
        'adquisiciones_importacion'  => ['importaciones_cabecera'],
        'retenciones_venta'          => ['retencion_venta_cabecera'],
        'retenciones_compra'         => ['retencion_compra_cabecera'],
        'ingresos_egresos'           => ['ingresos_cabecera', 'egresos_cabecera'],
        'cobros_pagos'               => ['ingresos_cabecera', 'egresos_cabecera', 'traspasos_cabecera'],
        'nomina'                     => ['rol_cabecera'],
        'activos_fijos_alta'         => ['activos_fijos'],
        'activos_fijos_depreciacion' => ['activos_fijos'],
        'suscripciones_devengo'      => ['suscripciones'],
        // Solo aparece en las empresas que guardaron la Configuración de Producción.
        'produccion'                 => ['produccion_configuracion', 'produccion_ordenes'],
    ];

    /**
     * Tipos cuyos conceptos los siembra una migración propia (asientos_tipo). No incluye
     * Retenciones ni Ingresos/Egresos, que se configuran por código / opción y no tienen filas
     * en asientos_tipo.
     */
    private const TIPOS_CON_CATALOGO_PROPIO = ['ajuste_inventario', 'produccion'];

    /**
     * Tipos de asiento que la empresa todavía no usa: su módulo no tiene ningún registro y no
     * tienen ninguna cuenta configurada. El selector de Configuración Contable no los lista
     * (pedido del usuario: «Suscripciones - Devengo» solo si hay alguna suscripción, y lo mismo
     * para los demás). Con una cuenta configurada se siguen mostrando, para poder corregirla.
     *
     * @return string[]
     */
    public function tiposAsientoSinUso(int $idEmpresa): array
    {
        $conDatos    = $this->repo->tablasConRegistros($idEmpresa, array_merge(...array_values(self::TABLAS_POR_TIPO_ASIENTO)));
        $conCuentas  = $this->repo->tiposAsientoConCuentas($idEmpresa);
        $conCatalogo = $this->repo->tiposAsientoConCatalogo();
        $sinUso = [];
        foreach (self::TABLAS_POR_TIPO_ASIENTO as $tipo => $tablas) {
            // Sin sus conceptos en el catálogo (SQL de la migración aún sin aplicar) la sección
            // saldría vacía: no hay nada que configurar.
            if (in_array($tipo, self::TIPOS_CON_CATALOGO_PROPIO, true) && !in_array($tipo, $conCatalogo, true)) {
                $sinUso[] = $tipo;
                continue;
            }
            if (!array_intersect($tablas, $conDatos) && !in_array($tipo, $conCuentas, true)) {
                $sinUso[] = $tipo;
            }
        }

        // «Ajustes de Inventario» también se usa en cuanto la empresa tiene productos
        // inventariables, aunque todavía no haya movido inventario: así puede dejar las cuentas
        // listas antes del primer ajuste.
        if (in_array('ajuste_inventario', $sinUso, true)
            && in_array('ajuste_inventario', $conCatalogo, true)
            && $this->repo->tieneProductosInventariables($idEmpresa)) {
            $sinUso = array_values(array_diff($sinUso, ['ajuste_inventario']));
        }

        // «Producción» además exige que la empresa tenga el módulo. Lo tiene si ya lo usa (guardó la
        // Configuración de Producción o tiene órdenes: eso solo lo hace quien tiene acceso) o si
        // algún usuario lo tiene asignado. Sin lo primero, una empresa trabajada solo por el
        // superadministrador (nivel 3, que no necesita modulos_asignados) nunca veía la sección.
        $usaProduccion = (bool) array_intersect(self::TABLAS_POR_TIPO_ASIENTO['produccion'], $conDatos);
        if (!in_array('produccion', $sinUso, true) && !$usaProduccion
            && !$this->repo->empresaTieneRutas($idEmpresa, ProduccionConfiguracionService::RUTAS)) {
            $sinUso[] = 'produccion';
        }
        return $sinUso;
    }

    public function getMetodoPreferencia(int $idEmpresa, string $tipoAsiento): string
    {
        return $this->repo->getMetodoPreferencia($idEmpresa, $tipoAsiento);
    }

    /**
     * Guarda la preferencia de método de contabilización de la empresa.
     */
    public function guardarMetodoPreferencia(int $idEmpresa, string $tipoAsiento, string $metodo, int $idUsuario): void
    {
        $this->rules->validarMetodoPreferencia($tipoAsiento, $metodo);

        $this->db->beginTransaction();
        try {
            $antes = $this->repo->getMetodoPreferencia($idEmpresa, $tipoAsiento);
            $this->repo->guardarMetodoPreferencia($idEmpresa, $tipoAsiento, $metodo, $idUsuario);

            // Registrar log de auditoría
            $this->logService->registrar(
                $idUsuario,
                $idEmpresa,
                'CAMBIAR PREFERENCIA CONTABILIZACION',
                'asientos_preferencia_empresa',
                0,
                ['tipo_asiento' => $tipoAsiento, 'metodo' => $antes],
                ['tipo_asiento' => $tipoAsiento, 'metodo' => $metodo]
            );

            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
