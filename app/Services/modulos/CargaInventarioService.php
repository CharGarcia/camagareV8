<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\Booleano;
use App\repositories\modulos\BodegaRepository;
use App\repositories\modulos\CargaInventarioRepository;
use App\repositories\modulos\InventarioRepository;
use App\repositories\modulos\EmpresaRepository;
use App\Rules\modulos\BodegaRules;
use App\Rules\modulos\CargaInventarioRules;
use App\Services\LogSistemaService;
use App\Traits\PeriodoContableTrait;
use App\core\Database;

/**
 * Lógica de negocio de Cargas de Inventario.
 *
 * Flujo:
 *   1. Importación (Excel/CSV) → crea la carga (cabecera + detalle) con validación
 *      por línea. La carga queda "validada" solo si TODAS las líneas están OK.
 *   2. Si el módulo Aprobaciones NO exige aprobación y la carga está validada,
 *      se aplica al kardex de inmediato (estado 'aprobada').
 *   3. Si exige aprobación → queda 'pendiente' y se notifica a los aprobadores.
 *   4. Aprobar → aplica cada línea al kardex (InventarioService::ajusteManual).
 *      Solo puede aprobarse si está comprobada (validada = true). En una carga de
 *      ajuste cada línea es un conteo físico: se registra solo la diferencia con el
 *      saldo del momento, como entrada o salida.
 *   5. Anular (solo aprobadas) → reversa sus movimientos del kardex si sus productos
 *      no se usaron después y la deja 'anulada'. Una carga aprobada no se edita:
 *      se anula y el archivo corregido se importa como carga nueva.
 */
class CargaInventarioService
{
    use PeriodoContableTrait;

    /** Tope de conflictos que se listan al usuario cuando una carga no se puede anular. */
    private const MAX_CONFLICTOS = 100;

    private const MENSAJE_FALTA_SQL_ANULACION = 'Para anular cargas aprobadas falta aplicar en la base de datos el script '
        . 'database/migrations/20260917_cargas_inventario_anulacion.sql.';

    /** Sufijo de los errores que aparecen recién al aprobar (la carga se importó con otras reglas). */
    private const CORREGIR_E_IMPORTAR = ' Elimine la carga y vuelva a importarla corregida.';

    private CargaInventarioRepository $repo;
    private CargaInventarioRules $rules;
    private LogSistemaService $log;
    private ?InventarioService $invService = null;
    private ?EmpresaRepository $empRepo = null;
    private ?AprobacionesService $aprobService = null;
    private ?BodegaService $bodegaService = null;

    public function __construct(
        ?CargaInventarioRepository $repo = null,
        ?CargaInventarioRules $rules = null,
        ?LogSistemaService $log = null
    ) {
        $this->repo  = $repo  ?? new CargaInventarioRepository();
        $this->rules = $rules ?? new CargaInventarioRules();
        $this->log   = $log   ?? new LogSistemaService();
    }

    private function inventarioService(): InventarioService
    {
        if ($this->invService === null) {
            $this->invService = new InventarioService(new InventarioRepository(), $this->log);
        }
        return $this->invService;
    }

    private function empresaRepo(): EmpresaRepository
    {
        if ($this->empRepo === null) {
            $this->empRepo = new EmpresaRepository();
        }
        return $this->empRepo;
    }

    private function bodegaService(): BodegaService
    {
        if ($this->bodegaService === null) {
            $this->bodegaService = new BodegaService(new BodegaRepository(), new BodegaRules(), $this->log);
        }
        return $this->bodegaService;
    }

    // ─── Listado / detalle ────────────────────────────────────────────────────

    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro = null, array $ordenMulti = []): array
    {
        return $this->repo->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro, $ordenMulti);
    }

    /** Opciones de los selects del modal de filtros del listado (valores usados por la empresa). */
    public function getOpcionesFiltroListado(int $idEmpresa): array
    {
        return $this->repo->getOpcionesFiltroListado($idEmpresa);
    }

    /** Pestaña "Detalles" del modal de filtros: búsqueda libre dentro de las líneas de las cargas. */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        return $this->repo->buscarEnDetalles($idEmpresa, $q, $idUsuario, $limit);
    }

    public function getDetalleCompleto(int $idCarga, int $idEmpresa): ?array
    {
        $cab = $this->repo->getById($idCarga, $idEmpresa);
        if (!$cab) return null;
        $cab['detalle'] = $this->agregarEstimacionAjuste($cab, $this->repo->getDetalle($idCarga, $idEmpresa));
        $cab['detalle'] = $this->agregarLineasSinStock($cab, $cab['detalle'], $idEmpresa);

        // Nombre de quien anuló: se resuelve aparte y no en el JOIN de getById(), que así
        // sigue funcionando en una base donde aún no existe la columna anulada_por.
        $cab['anulado_por_nombre'] = null;
        if (!empty($cab['anulada_por'])) {
            $cab['anulado_por_nombre'] = $this->repo->getNombresUsuarios([(int) $cab['anulada_por']])[0]['nombre'] ?? null;
        }
        return $cab;
    }

    /**
     * Ajuste pendiente: a cada línea le agrega `saldo_actual` y `diferencia_estimada`, para
     * que quien aprueba vea cuánto se movería HOY. Es una estimación: al aprobar se recalcula
     * con el saldo de ese momento. Otras cargas: las líneas tal cual.
     */
    private function agregarEstimacionAjuste(array $cabecera, array $detalle): array
    {
        if (($cabecera['tipo_movimiento'] ?? '') !== 'ajuste' || ($cabecera['estado'] ?? '') !== 'pendiente') {
            return $detalle;
        }
        $saldos = $this->repo->getSaldosActualesAjuste((int) $cabecera['id'], (int) $cabecera['id_empresa']);
        foreach ($detalle as &$d) {
            if (array_key_exists((int) $d['id'], $saldos)) {
                $d['saldo_actual']        = $saldos[(int) $d['id']];
                $d['diferencia_estimada'] = round((float) $d['cantidad'] - $saldos[(int) $d['id']], 6);
            }
        }
        unset($d);
        return $detalle;
    }

    /**
     * Salida pendiente: a cada línea que hoy no tiene stock suficiente le agrega `sin_stock`
     * con el motivo, para que quien aprueba lo vea al abrir la carga. Es una estimación (sin
     * bloquear el stock): al aprobar se vuelve a revisar. Best-effort: nunca impide abrir la carga.
     */
    private function agregarLineasSinStock(array $cabecera, array $detalle, int $idEmpresa): array
    {
        if (($cabecera['tipo_movimiento'] ?? '') !== 'salida' || ($cabecera['estado'] ?? '') !== 'pendiente') {
            return $detalle;
        }
        $detalle = array_values($detalle);
        try {
            foreach ($this->lineasSinStock($detalle, $idEmpresa, false) as $i => $motivo) {
                $detalle[$i]['sin_stock'] = $motivo;
            }
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
        }
        return $detalle;
    }

    /** Cabecera sin líneas (para validar a quién pertenece antes de actuar sobre la carga). */
    public function getCabecera(int $idCarga, int $idEmpresa): ?array
    {
        return $this->repo->getById($idCarga, $idEmpresa);
    }

    /**
     * Datos de referencia (productos y bodegas) para las hojas de la plantilla. Cada bodega
     * indica si su configuración de facturación exige lote, caducidad y NUP (SÍ/NO).
     */
    public function getReferenciasPlantilla(int $idEmpresa): array
    {
        return [
            'productos' => $this->repo->getProductosParaPlantilla($idEmpresa),
            'bodegas'   => $this->bodegasConObligatorios($idEmpresa),
        ];
    }

    /** @return list<array{nombre:string, lote:string, caducidad:string, nup:string}> */
    private function bodegasConObligatorios(int $idEmpresa): array
    {
        $bodegas = [];
        foreach ($this->repo->getBodegasParaPlantilla($idEmpresa) as $b) {
            $o = $this->obligatoriosBodega((int) $b['id'], $idEmpresa);
            $bodegas[] = [
                'nombre'    => (string) $b['nombre'],
                'lote'      => $o['lote'] ? 'SÍ' : 'NO',
                'caducidad' => $o['caducidad'] ? 'SÍ' : 'NO',
                'nup'       => $o['nup'] ? 'SÍ' : 'NO',
            ];
        }
        return $bodegas;
    }

    /**
     * Bodegas cuya configuración de facturación exige lote, caducidad o NUP (para avisarlo
     * en la ventana de importación).
     *
     * @return array{lote:list<string>, caducidad:list<string>, nup:list<string>}
     */
    public function getBodegasObligatorios(int $idEmpresa): array
    {
        $r = ['lote' => [], 'caducidad' => [], 'nup' => []];
        foreach ($this->bodegasConObligatorios($idEmpresa) as $b) {
            foreach (array_keys($r) as $k) {
                if ($b[$k] === 'SÍ') {
                    $r[$k][] = $b['nombre'];
                }
            }
        }
        return $r;
    }

    // ─── Configuración de aprobación (módulo Aprobaciones) ─────────────────────
    // Antes vivía en empresa_establecimiento.inv_*; ahora la resuelve el motor
    // de Aprobaciones por empresa (checkpoint 'carga_inventario').

    private function aprobacionesService(): AprobacionesService
    {
        if ($this->aprobService === null) {
            $this->aprobService = new AprobacionesService();
        }
        return $this->aprobService;
    }

    /**
     * @param float|null $monto Costo total de la carga. Si el checkpoint tiene
     *                          monto mínimo configurado, las cargas por debajo
     *                          de ese monto no piden aprobación.
     */
    public function getConfigAprobacion(int $idEmpresa, ?float $monto = null): array
    {
        return $this->aprobacionesService()->getConfigResuelta(
            AprobacionesService::CARGA_INVENTARIO,
            $idEmpresa,
            $monto
        );
    }

    /** ¿La empresa no tiene aprobadores configurados para las cargas de inventario? */
    public function sinAprobadores(int $idEmpresa): bool
    {
        return empty($this->getConfigAprobacion($idEmpresa)['aprobadores']);
    }

    /**
     * ¿El usuario puede aprobar cargas? Aprobador configurado o super admin. Si la empresa no
     * configuró aprobadores, cualquier usuario del módulo (con permiso de actualizar, que lo
     * exige el controlador): de lo contrario una carga que no se aplicó sola —p. ej. una
     * salida sin stock en ese momento— solo la podría aprobar el super admin.
     */
    public function esAprobador(int $idUsuario, int $idEmpresa, int $nivel = 1): bool
    {
        if ($this->sinAprobadores($idEmpresa)) {
            return true;
        }
        return $this->aprobacionesService()->esAprobador(
            AprobacionesService::CARGA_INVENTARIO,
            $idEmpresa,
            $idUsuario,
            $nivel
        );
    }

    /** Nombres de los usuarios aprobadores configurados (para mostrar quién debe aprobar). */
    public function getAprobadoresNombres(int $idEmpresa): array
    {
        $cfg = $this->getConfigAprobacion($idEmpresa);
        if (empty($cfg['aprobadores'])) return [];
        return array_column($this->repo->getNombresUsuarios($cfg['aprobadores']), 'nombre');
    }

    // ─── Importación ──────────────────────────────────────────────────────────

    /**
     * Revisión previa del archivo, SIN grabar nada: con esto la pantalla avisa antes de
     * generar la carga qué bodegas del archivo no existen (para ofrecer crearlas), qué filas
     * no se cargarán (servicios y, en entradas/salidas, cantidad 0) y qué líneas quedarán con
     * error. Usa exactamente la misma clasificación que crearDesdeImportacion().
     *
     * @return array{total_filas:int, a_cargar:int, errores:string[], omitidas:array<int,array>,
     *               bodegas_faltantes:array<int,array{nombre:string, filas:int[]}>, filas_bodega_faltante:int}
     */
    public function analizarImportacion(int $idEmpresa, string $tipoMovimiento, array $filas): array
    {
        $this->rules->validarCabecera(['tipo_movimiento' => $tipoMovimiento, 'filas' => $filas]);
        $r = $this->clasificarFilas($idEmpresa, $tipoMovimiento, $filas);

        $faltantes = [];
        $conFaltante = 0;
        foreach ($r['bodegas_faltantes'] as $b) {
            $faltantes[]  = ['nombre' => $b['nombre'], 'filas' => array_column($b['filas'], 'fila')];
            $conFaltante += count($b['filas']);
        }

        return [
            'total_filas'           => count($filas),
            'a_cargar'              => count($r['lineas']),
            'errores'               => $r['errores'],
            'advertencias'          => $r['advertencias'],
            'omitidas'              => $r['omitidas'],
            'bodegas_faltantes'     => $faltantes,
            'filas_bodega_faltante' => $conFaltante,
        ];
    }

    /**
     * Clasifica las filas del archivo (sin escribir nada):
     *  - omitidas: no se cargan — el código es de un servicio (no lleva inventario) o, en
     *    entradas y salidas, la cantidad está en 0 o vacía. En un AJUSTE el 0 es un conteo
     *    válido (deja el saldo en cero), así que ahí no se omite.
     *  - bodegas_faltantes: filas cuya bodega no existe en la empresa, agrupadas por bodega
     *    (quien llama decide si se crean o si esas filas se omiten).
     *  - lineas: las que van a la carga, cada una con su comprobación (linea_valida / error_linea).
     *
     * El número de fila es el del Excel (`__fila`, que pone el controlador); el motivo de
     * cada línea con error lo lleva al inicio ("Fila 7: …") para que siga coincidiendo con el
     * archivo aunque se hayan omitido filas.
     */
    private function clasificarFilas(int $idEmpresa, string $tipoMovimiento, array $filas): array
    {
        $esAjuste  = $tipoMovimiento === 'ajuste';
        $lineas    = [];
        $omitidas  = [];
        $faltantes = [];
        $cacheBod  = [];
        $advertencias = [];

        foreach (array_values($filas) as $i => $f) {
            $fila      = (int) ($f['__fila'] ?? $i + 2); // fila 1 = encabezados
            $codProd   = trim((string) ($f['codigo_producto'] ?? ''));
            $nomBod    = trim((string) ($f['bodega'] ?? ''));
            $celdaCant = trim((string) ($f['cantidad'] ?? ''));
            $cant      = (float) $celdaCant;
            $nup       = ($f['nup'] ?? '') !== '' ? trim((string) $f['nup']) : null;
            $lote      = $esAjuste
                ? CargaInventarioRules::normalizarLote($f['numero_lote'] ?? null)
                : (($f['numero_lote'] ?? '') !== '' ? trim((string) $f['numero_lote']) : null);
            // La celda puede venir como 28-03-2026, 28/03/2026 o número de Excel: se guarda aaaa-mm-dd.
            $caducidadCelda = trim((string) ($f['fecha_caducidad'] ?? ''));
            $caducidad      = CargaInventarioRules::normalizarFecha($caducidadCelda);
            $errFecha       = $caducidad === false
                ? "La fecha de caducidad \"{$caducidadCelda}\" no es válida: use día-mes-año (28-03-2026) o año-mes-día (2026-03-28)."
                : null;
            if ($caducidad === false) {
                $caducidad = null; // no llega a la base; la línea queda con error
            }

            $idProd = $codProd !== '' ? $this->repo->getProductoIdPorCodigo($codProd, $idEmpresa) : 0;

            // Servicio: no lleva inventario, la fila no se carga.
            if ($codProd !== '' && $idProd === 0 && $this->repo->codigoEsServicio($codProd, $idEmpresa)) {
                $omitidas[] = self::filaOmitida($fila, $codProd, $nomBod, 'servicio',
                    "El código \"{$codProd}\" es un servicio: los servicios no llevan inventario.");
                continue;
            }
            // Entrada/salida con cantidad 0 (o vacía): no mueve nada, la fila no se carga.
            if (!$esAjuste && ($celdaCant === '' || (is_numeric($celdaCant) && $cant == 0.0))) {
                $omitidas[] = self::filaOmitida($fila, $codProd, $nomBod, 'cantidad_cero', 'La cantidad está en 0.');
                continue;
            }

            $claveBod = mb_strtoupper($nomBod, 'UTF-8');
            $idBod = 0;
            if ($nomBod !== '') {
                $cacheBod[$claveBod] ??= $this->repo->getBodegaIdPorNombre($nomBod, $idEmpresa);
                $idBod = $cacheBod[$claveBod];
            }
            // Bodega inexistente: se decide aparte (crearla u omitir sus filas).
            if ($nomBod !== '' && $idBod === 0) {
                $faltantes[$claveBod] ??= ['nombre' => $nomBod, 'filas' => []];
                $faltantes[$claveBod]['filas'][] = ['fila' => $fila, 'codigo' => $codProd];
                continue;
            }

            $err = null;
            if ($codProd === '') {
                $err = 'Falta el código del producto.';
            } elseif ($idProd === 0) {
                $err = "El producto con código \"{$codProd}\" no existe en la empresa.";
            } elseif ($nomBod === '') {
                $err = 'Falta la bodega.';
            } elseif ($errFecha !== null) {
                $err = $errFecha;
            } elseif ($esAjuste) {
                $err = $this->rules->validarLineaAjuste($f['cantidad'] ?? null, $nup)
                    ?? $this->errorObligatorios($tipoMovimiento, $idProd, $idBod, $idEmpresa, $lote, $caducidad, $nup);
            } elseif ($cant <= 0) {
                $err = 'La cantidad debe ser mayor a cero.';
            } else {
                $err = $this->errorObligatorios($tipoMovimiento, $idProd, $idBod, $idEmpresa, $lote, $caducidad, $nup)
                    ?? $this->rules->validarCantidadSeries($cant, CargaInventarioRules::seriesDeNup($nup));
                // Salida sin NUP en bodega que lo pide: no bloquea, solo se advierte.
                $adv = $err === null
                    ? $this->rules->advertenciaNupSalida($this->obligatoriosBodega($idBod, $idEmpresa), $tipoMovimiento, $nup)
                    : null;
                if ($adv !== null) {
                    $advertencias[] = "Fila {$fila} · {$codProd} · {$nomBod}: {$adv}";
                }
            }

            $lineas[] = [
                'fila'             => $fila,
                'id_producto'      => $idProd,
                'id_bodega'        => $idBod,
                'cantidad'         => $cant,
                'costo_unitario'   => (float) ($f['costo_unitario'] ?? 0),
                'numero_lote'      => $lote,
                'fecha_caducidad'  => $caducidad,
                'nup'              => $nup,
                'observacion'      => ($f['observacion'] ?? '') !== '' ? trim((string) $f['observacion']) : null,
                'cod_producto_raw' => $codProd,
                'cod_bodega_raw'   => $nomBod,
                'linea_valida'     => $err === null,
                'error_linea'      => $err === null ? null : "Fila {$fila}: {$err}",
            ];
        }

        // Ajuste: un mismo saldo no se cuenta dos veces en el archivo.
        if ($esAjuste) {
            foreach ($this->rules->erroresDuplicadosAjuste($lineas) as $i => $err) {
                if ($lineas[$i]['linea_valida']) {
                    $lineas[$i]['linea_valida'] = false;
                    $lineas[$i]['error_linea']  = "Fila {$lineas[$i]['fila']}: {$err}";
                }
            }
        }

        $errores = [];
        foreach ($lineas as $ln) {
            if (!$ln['linea_valida']) {
                $errores[] = $ln['error_linea'];
            }
        }

        return [
            'lineas'            => $lineas,
            'errores'           => $errores,
            'advertencias'      => $advertencias,
            'omitidas'          => $omitidas,
            'bodegas_faltantes' => array_values($faltantes),
        ];
    }

    /** @var array<int,array{lote:bool, caducidad:bool, nup:bool, stock_positivo:bool}> id_bodega => switches (una consulta por bodega y petición) */
    private array $cacheObligatorios = [];

    /**
     * ¿Qué exige la configuración de facturación en esta bodega (lote, caducidad, NUP, y si se trabaja
     * con stock positivo)? Manda
     * el establecimiento al que pertenece la bodega (empresa_establecimiento.obligatorio_*).
     * Una bodega sin establecimiento exige cada dato si algún establecimiento de la empresa lo
     * exige: si no, sería la puerta para mover stock sin ese dato en una empresa que lo pide.
     * Los valores se leen con Booleano::es(): en la base llegan como texto 'true'/'false'.
     *
     * @return array{lote:bool, caducidad:bool, nup:bool, stock_positivo:bool}
     */
    public function obligatoriosBodega(int $idBodega, int $idEmpresa): array
    {
        $exige = ['lote' => false, 'caducidad' => false, 'nup' => false, 'stock_positivo' => false];
        if ($idBodega <= 0) {
            return $exige;
        }
        if (!array_key_exists($idBodega, $this->cacheObligatorios)) {
            $mapa = ['lote' => 'obligatorio_lotes', 'caducidad' => 'obligatorio_caducidad', 'nup' => 'obligatorio_nup',
                     'stock_positivo' => 'factura_solo_stock_positivo'];
            foreach ($this->repo->getObligatoriosBodega($idBodega, $idEmpresa)['filas'] as $fila) {
                foreach ($mapa as $k => $col) {
                    $exige[$k] = $exige[$k] || Booleano::es($fila[$col] ?? false);
                }
            }
            $this->cacheObligatorios[$idBodega] = $exige;
        }
        return $this->cacheObligatorios[$idBodega];
    }

    /**
     * Lote, caducidad y NUP que exige la configuración de facturación para una línea (ver
     * CargaInventarioRules::validarObligatorios). En un ajuste sin caducidad se acepta la del
     * lote si ya existe en la bodega (es la que se conserva al aplicar).
     */
    private function errorObligatorios(string $tipoMovimiento, int $idProducto, int $idBodega, int $idEmpresa,
                                       ?string $lote, ?string $caducidad, ?string $nup): ?string
    {
        $oblig = $this->obligatoriosBodega($idBodega, $idEmpresa);
        if (!$oblig['lote'] && !$oblig['caducidad'] && !$oblig['nup']) {
            return null;
        }
        $caducidadLote = null;
        $loteNorm = CargaInventarioRules::normalizarLote($lote);
        if ($oblig['caducidad'] && $tipoMovimiento === 'ajuste' && trim((string) $caducidad) === '' && $loteNorm !== null) {
            $caducidadLote = $this->inventarioService()->getRepository()
                ->getLoteMasAntiguo($idProducto, $idBodega, $idEmpresa, $loteNorm, false)['fecha_caducidad'] ?? null;
        }
        return $this->rules->validarObligatorios($oblig, $tipoMovimiento, $lote, $caducidad, $nup,
            $caducidadLote !== null ? (string) $caducidadLote : null);
    }

    /** Fila del archivo que no se carga, con su motivo (para el resumen al usuario). */
    private static function filaOmitida(int $fila, string $codigo, string $bodega, string $tipo, string $motivo): array
    {
        return ['fila' => $fila, 'codigo' => $codigo, 'bodega' => $bodega, 'tipo' => $tipo, 'motivo' => $motivo];
    }

    /**
     * Crea las bodegas que el usuario eligió crear al importar. Solo las que vienen en el
     * archivo y no existen todavía (con candado por nombre: dos importaciones a la vez no
     * crean la misma bodega dos veces). Debe llamarse dentro de la transacción de la carga:
     * si la carga no se genera, tampoco quedan las bodegas.
     *
     * @param string[] $nombres
     * @return string[] Nombres de las bodegas creadas.
     */
    private function crearBodegasDelArchivo(array $nombres, array $filas, int $idEmpresa, int $idUsuario): array
    {
        if ($nombres === []) {
            return [];
        }
        $delArchivo = [];
        foreach ($filas as $f) {
            $n = trim((string) ($f['bodega'] ?? ''));
            if ($n !== '') {
                $delArchivo[mb_strtoupper($n, 'UTF-8')] ??= $n;
            }
        }

        $creadas = [];
        foreach ($nombres as $nombre) {
            $clave = mb_strtoupper(trim((string) $nombre), 'UTF-8');
            if ($clave === '' || !isset($delArchivo[$clave]) || isset($creadas[$clave])) {
                continue;
            }
            $this->repo->lockNombreBodega($clave, $idEmpresa);
            if ($this->repo->getBodegaIdPorNombre($delArchivo[$clave], $idEmpresa) > 0) {
                continue; // ya existe (la creó otro usuario mientras tanto)
            }
            $this->bodegaService()->crear([
                'id_empresa' => $idEmpresa,
                'id_usuario' => $idUsuario,
                'nombre'     => $delArchivo[$clave],
            ]);
            $creadas[$clave] = $clave;
        }
        return array_values($creadas);
    }

    /**
     * Crea una carga desde filas importadas. Cada fila: codigo_producto, bodega, cantidad,
     * costo_unitario?, numero_lote?, fecha_caducidad?, nup?, observacion?.
     *
     * No se cargan (y se devuelven en `omitidas`): los servicios, las filas de entrada/salida
     * con cantidad 0 y las de una bodega inexistente que no está en $crearBodegas. Las bodegas
     * de $crearBodegas se crean en la misma transacción.
     *
     * En una carga de AJUSTE la cantidad es lo contado (conteo físico): admite 0, no admite
     * NUP y cada producto va una vez por bodega y lote. Sin lote (si la configuración no lo
     * exige) se cuenta el total del producto en la bodega. La diferencia se calcula al aprobar.
     *
     * @param string[] $crearBodegas Nombres de bodegas del archivo que el usuario aceptó crear.
     */
    public function crearDesdeImportacion(int $idEmpresa, int $idUsuario, string $tipoMovimiento, ?string $observacion, array $filas, ?string $tokenGuardado = null, array $crearBodegas = []): array
    {
        $this->rules->validarCabecera(['tipo_movimiento' => $tipoMovimiento, 'filas' => $filas]);
        $esAjuste = $tipoMovimiento === 'ajuste';

        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            // Guardado único (CLAUDE.md §8): un reintento tras "Error de conexión" (el servidor sí
            // registró, se perdió la respuesta) trae la misma clave y no crea otra carga. Antes se
            // creaba una segunda y, sin aprobación exigida, se aplicaba sola: stock duplicado.
            $guardado = new \App\Services\GuardadoUnicoService();
            $previo   = $guardado->previo($tokenGuardado, $idEmpresa, 'cargas_inventario');
            if ($previo) {
                $db->rollBack();
                $existente = $this->repo->getById((int) $previo['id_registro'], $idEmpresa) ?? [];
                return [
                    'id'       => (int) $previo['id_registro'],
                    'numero'   => $previo['numero'] ?? ($existente['numero'] ?? ''),
                    'estado'   => $existente['estado'] ?? 'pendiente',
                    'validada' => (bool) ($existente['validada'] ?? true),
                    'lineas'   => (int) ($existente['total_lineas'] ?? 0),
                    'errores'  => [],
                    'omitidas' => [],
                    'bodegas_creadas'     => [],
                    'requiere_aprobacion' => false,
                    'error_aplicacion'    => null,
                    'ya_registrada'       => true,
                ];
            }

            // Primero las bodegas que el usuario aceptó crear: así sus filas se resuelven.
            $bodegasCreadas = $this->crearBodegasDelArchivo($crearBodegas, $filas, $idEmpresa, $idUsuario);

            $r = $this->clasificarFilas($idEmpresa, $tipoMovimiento, $filas);
            $lineas   = $r['lineas'];
            $errores  = $r['errores'];
            $omitidas = $r['omitidas'];
            foreach ($r['bodegas_faltantes'] as $b) {
                foreach ($b['filas'] as $x) {
                    $omitidas[] = self::filaOmitida($x['fila'], $x['codigo'], $b['nombre'], 'bodega',
                        "La bodega \"{$b['nombre']}\" no existe y no se creó.");
                }
            }
            usort($omitidas, static fn(array $a, array $b): int => $a['fila'] <=> $b['fila']);
            $todasOk = $errores === [];

            if ($lineas === []) {
                throw new \InvalidArgumentException('Ninguna fila del archivo se puede cargar: '
                    . count($omitidas) . ' ' . (count($omitidas) === 1 ? 'fila omitida' : 'filas omitidas')
                    . ' (servicios, cantidades en 0 o bodegas inexistentes). No se generó la carga.');
            }

            // La config se resuelve con el valor de la carga: si el checkpoint tiene
            // monto mínimo, las cargas por debajo no piden aprobación.
            $cfg = $this->getConfigAprobacion($idEmpresa, $this->montoParaAprobacion($tipoMovimiento, $lineas, $idEmpresa));

            $numero =$this->repo->siguienteNumero($idEmpresa);
            $idCarga = $this->repo->crearCabecera([
                'id_empresa'         => $idEmpresa,
                'numero'             => $numero,
                'fecha'              => date('Y-m-d'),
                'tipo_movimiento'    => $tipoMovimiento,
                'observacion'        => $observacion,
                'estado'             => 'pendiente',
                'validada'           => $todasOk,
                'errores_validacion' => $errores ? implode("\n", $errores) : null,
                'total_lineas'       => count($lineas),
                'created_by'         => $idUsuario,
            ]);

            foreach ($lineas as $ln) {
                $ln['id_carga']   = $idCarga;
                $ln['id_empresa'] = $idEmpresa;
                $ln['created_by'] = $idUsuario;
                $this->repo->crearDetalle($ln);
            }

            $this->log->registrar($idUsuario, $idEmpresa, 'crear', 'inventario_cargas', $idCarga, null, [
                'numero' => $numero, 'tipo' => $tipoMovimiento, 'lineas' => count($lineas), 'validada' => $todasOk,
                'filas_omitidas' => count($omitidas), 'bodegas_creadas' => $bodegasCreadas,
            ]);

            $guardado->registrar($tokenGuardado, $idEmpresa, 'cargas_inventario', $idCarga, (string) $numero, $idUsuario);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        // Auto-aprobación si no se exige aprobación y la carga está validada.
        $estadoFinal = 'pendiente';
        $errorAuto   = null;
        if (!$cfg['requiere'] && $todasOk) {
            try {
                $this->aprobar($idCarga, $idEmpresa, $idUsuario, true);
                $estadoFinal = 'aprobada';
            } catch (\Throwable $e) {
                // La carga ya quedó guardada: si no se pudo aplicar (p. ej. una salida sin
                // stock suficiente), sigue pendiente con su enlace y el aviso a los aprobadores,
                // en vez de quedar trabada sin que nadie se entere. aprobar() ya revirtió lo suyo.
                \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'aprobar_auto', 'id_carga' => $idCarga]);
                $errorAuto = $e->getMessage();
            }
        }

        if ($estadoFinal === 'pendiente') {
            // Queda pendiente: token para aprobar/rechazar desde el enlace del correo.
            $token = bin2hex(random_bytes(24));
            $this->repo->setToken($idCarga, $token);
            if (($cfg['requiere'] || $errorAuto !== null) && $cfg['notificar']) {
                try { $this->notificarAprobadores($idEmpresa, $idCarga, $cfg['aprobadores'], $token, $idUsuario); } catch (\Throwable $e) {}
            }
        }

        return [
            'id'       => $idCarga,
            'numero'   => $numero,
            'estado'   => $estadoFinal,
            'validada' => $todasOk,
            'lineas'   => count($lineas),
            'errores'  => $errores,
            // Filas del archivo que no se cargaron (servicios, cantidad 0, bodega no creada).
            'omitidas' => $omitidas,
            'bodegas_creadas'     => $bodegasCreadas,
            'requiere_aprobacion' => $cfg['requiere'],
            // Motivo por el que no se aplicó sola, aunque la empresa no exige aprobación.
            'error_aplicacion'    => $errorAuto,
        ];
    }

    /**
     * Valor de la carga con el que se compara el monto mínimo del módulo Aprobaciones.
     *
     * Entrada: cantidad × costo del archivo. Salida: al costo promedio de la bodega, que es
     * como sale (el archivo casi nunca trae costo; contarla en 0 la dejaba siempre bajo el
     * mínimo y se aprobaba sola). Ajuste: la diferencia estimada con el saldo de hoy, al costo
     * del archivo o al promedio. Las líneas con error no suman: la carga no se aplica igual.
     */
    private function montoParaAprobacion(string $tipoMovimiento, array $lineas, int $idEmpresa): float
    {
        $invRepo = $this->inventarioService()->getRepository();
        $total = 0.0;
        foreach ($lineas as $ln) {
            if (!$ln['linea_valida']) continue;
            $idProducto = (int) $ln['id_producto'];
            $idBodega   = (int) $ln['id_bodega'];
            $costo      = (float) $ln['costo_unitario'];
            $cantidad   = (float) $ln['cantidad'];

            if ($tipoMovimiento === 'ajuste') {
                $saldo = $ln['numero_lote'] === null
                    ? $invRepo->getStockActual($idProducto, $idBodega, $idEmpresa)
                    : $invRepo->getStockLote($idProducto, $idBodega, $idEmpresa, $ln['numero_lote']);
                $cantidad = abs($cantidad - (float) $saldo);
            }
            if ($tipoMovimiento === 'salida' || $costo <= 0) {
                $costo = $invRepo->getCostoPromedio($idProducto, $idBodega, $idEmpresa);
            }
            $total += $cantidad * $costo;
        }
        return round($total, 2);
    }

    /**
     * Rescata las cargas trabadas: pendientes y comprobadas sin enlace de aprobación, que
     * quedaron así cuando la aprobación automática falló al importar (p. ej. una salida sin
     * stock) antes de que ese caso dejara la carga lista para aprobar. A cada una le pone su
     * enlace y avisa a los aprobadores, igual que hoy al importar. El UPDATE condicionado hace
     * que se avise una sola vez aunque dos usuarios abran el módulo a la vez.
     * Best-effort: nunca impide abrir el listado. Devuelve cuántas rescató.
     */
    public function rescatarPendientesSinEnlace(int $idEmpresa): int
    {
        try {
            $trabadas = $this->repo->getPendientesSinEnlace($idEmpresa);
            if ($trabadas === []) return 0;

            $aprobadores = $this->getConfigAprobacion($idEmpresa)['aprobadores'];
            $rescatadas = 0;
            foreach ($trabadas as $c) {
                $idCarga = (int) $c['id'];
                $token   = bin2hex(random_bytes(24));
                if (!$this->repo->setTokenSiFalta($idCarga, $idEmpresa, $token)) continue;
                $rescatadas++;

                $this->log->registrar(0, $idEmpresa, 'rescatar_pendiente', 'inventario_cargas', $idCarga,
                    ['token_aprobacion' => null], ['token_aprobacion' => 'generado', 'aviso' => $aprobadores !== []]);
                if ($aprobadores !== []) {
                    try { $this->notificarAprobadores($idEmpresa, $idCarga, $aprobadores, $token, (int) $c['created_by']); } catch (\Throwable $e) {}
                }
            }
            return $rescatadas;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            return 0;
        }
    }

    // ─── Aprobación / rechazo ───────────────────────────────────────────────────

    /**
     * Aprueba la carga y aplica cada línea al kardex. Solo si está comprobada.
     *
     * Entrada / salida: cada línea mueve su cantidad; si su celda NUP trae varias series, una
     * unidad por serie (la cantidad debe coincidir). Ajuste: cada línea fija el saldo contado
     * y solo se registra la diferencia (ver aplicarLineaAjuste()).
     *
     * @param bool $auto true cuando la aprobación es automática (no exige ser aprobador).
     * @param bool $soloConStock Carga de salida: en vez de rechazar toda la carga cuando hay
     *        líneas sin stock, aplica las que sí tienen y deja las demás en la carga marcadas
     *        como no aplicadas (X roja y motivo). Lo decide quien aprueba desde la pantalla.
     */
    public function aprobar(int $idCarga, int $idEmpresa, int $idUsuario, bool $auto = false, int $nivel = 3, bool $soloConStock = false): array
    {
        $noAplicadas = 0;
        $totalLineas = 0;
        $db = Database::getConnection();
        $manejaTransaccion = !$db->inTransaction();
        if ($manejaTransaccion) {
            $db->beginTransaction();
        }
        try {
            // La cabecera se bloquea: dos aprobaciones simultáneas de la misma carga no la
            // aplican dos veces al kardex (la segunda espera y la encuentra ya aprobada).
            $carga = $this->repo->getByIdParaActualizar($idCarga, $idEmpresa);
            if (!$carga) {
                throw new \InvalidArgumentException('Carga no encontrada.');
            }
            if ($carga['estado'] !== 'pendiente') {
                throw new \InvalidArgumentException('Solo se pueden aprobar cargas en estado pendiente.');
            }
            // Segregación de funciones: quien crea la carga no puede aprobarla (salvo super admin).
            // Sin aprobadores configurados no hay a quién más pedírselo: la aprueba quien la subió.
            if (!$auto && $nivel < 3 && (int) ($carga['created_by'] ?? 0) === $idUsuario && !$this->sinAprobadores($idEmpresa)) {
                throw new \InvalidArgumentException('No puede aprobar una carga que usted mismo registró. Debe aprobarla otro usuario autorizado.');
            }
            $validada = !empty($carga['validada']) && $carga['validada'] !== 'f';
            if (!$validada) {
                throw new \InvalidArgumentException('La carga no está comprobada: corrija las líneas con error antes de aprobar.');
            }

            $detalle = array_values($this->repo->getDetalle($idCarga, $idEmpresa));
            if (empty($detalle)) {
                throw new \InvalidArgumentException('La carga no tiene líneas.');
            }

            $esAjuste = $carga['tipo_movimiento'] === 'ajuste';
            if ($esAjuste) {
                if (!$this->repo->soportaAjusteConteo()) {
                    throw new \RuntimeException('Para aprobar cargas de ajuste falta aplicar en la base de datos el script '
                        . 'database/migrations/20260917_cargas_inventario_ajuste_conteo.sql.');
                }
                // Las cargas importadas antes de estas reglas no pasaron por ellas.
                $this->validarAjusteAntesDeAplicar($detalle);
            }

            foreach ($detalle as $i => $d) {
                if (empty($d['linea_valida']) || $d['linea_valida'] === 'f') {
                    throw new \InvalidArgumentException('Hay líneas con error; no se puede aprobar.');
                }
                // Se revisa otra vez al aprobar: la carga pudo importarse antes de activar
                // lote / caducidad / NUP obligatorio en la configuración de facturación.
                $errOblig = $this->errorObligatorios(
                    (string) $carga['tipo_movimiento'],
                    (int) $d['id_producto'],
                    (int) $d['id_bodega'],
                    $idEmpresa,
                    ($d['numero_lote'] ?? null) !== null ? (string) $d['numero_lote'] : null,
                    ($d['fecha_caducidad'] ?? null) !== null ? (string) $d['fecha_caducidad'] : null,
                    ($d['nup'] ?? null) !== null ? (string) $d['nup'] : null
                );
                if ($errOblig !== null) {
                    throw new \InvalidArgumentException('Fila ' . ($i + 2) . ": {$errOblig}" . self::CORREGIR_E_IMPORTAR);
                }
            }
            $totalLineas = count($detalle);
            $sinStock    = [];
            if ($carga['tipo_movimiento'] === 'salida') {
                // Todas las líneas sin stock de una vez, no solo la primera que falla.
                $sinStock = $this->lineasSinStock($detalle, $idEmpresa, true);
                if ($sinStock !== [] && !$soloConStock) {
                    throw new \RuntimeException($this->mensajeSinStock($carga, $detalle, $sinStock));
                }
                if ($sinStock !== [] && count($sinStock) === $totalLineas) {
                    throw new \InvalidArgumentException('Ninguna línea de la carga se puede aplicar (sin stock suficiente o sin lote): no hay nada que aprobar.');
                }
                // Aprobación parcial: la línea queda en la carga, con X roja y su motivo.
                foreach ($sinStock as $i => $motivo) {
                    $this->repo->marcarLineaNoAplicada((int) $detalle[$i]['id'], $idEmpresa, 'Fila ' . ($i + 2) . ': No se aplicó. ' . $motivo);
                }
                $noAplicadas = count($sinStock);
            }

            foreach ($detalle as $i => $d) {
                if (isset($sinStock[$i])) {
                    continue;
                }
                try {
                    if ($esAjuste) {
                        $this->aplicarLineaAjuste($carga, $d, $i + 2, $idEmpresa, $idUsuario);
                    } else {
                        $this->aplicarLineaMovimiento($carga, $d, $i + 2, $idEmpresa, $idUsuario);
                    }
                } catch (\PDOException $e) {
                    throw $e;
                } catch (\Exception $e) {
                    // El inventario rechaza la línea sin decir cuál es («Stock insuficiente en el
                    // lote X»): se antepone la fila, el producto, la bodega y la cantidad.
                    $mensaje = $this->contextoLinea($carga, $d, $i + 2) . ' ' . preg_replace('/^Fila \d+:\s*/u', '', $e->getMessage());
                    throw $e instanceof \InvalidArgumentException
                        ? new \InvalidArgumentException($mensaje, 0, $e)
                        : new \RuntimeException($mensaje, 0, $e);
                }
            }

            $this->repo->actualizarEstado($idCarga, $idEmpresa, 'aprobada', $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, $auto ? 'aprobar_auto' : 'aprobar', 'inventario_cargas', $idCarga, ['estado' => 'pendiente'],
                ['estado' => 'aprobada'] + ($noAplicadas > 0 ? ['lineas_aplicadas' => $totalLineas - $noAplicadas, 'lineas_no_aplicadas' => $noAplicadas] : []));

            if ($manejaTransaccion) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($manejaTransaccion && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return ['ok' => true, 'estado' => 'aprobada', 'lineas' => $totalLineas, 'no_aplicadas' => $noAplicadas];
    }

    /**
     * Identifica una línea de la carga en un mensaje de error: fila del archivo, código y nombre
     * del producto, bodega y cantidad (en un ajuste, la cantidad contada).
     */
    private function contextoLinea(array $carga, array $d, int $fila): string
    {
        $codigo   = trim((string) ($d['producto_codigo'] ?? ''));
        $nombre   = trim((string) ($d['producto_nombre'] ?? ''));
        $producto = trim($codigo . ($codigo !== '' && $nombre !== '' ? ' - ' : '') . mb_substr($nombre, 0, 80));
        if ($producto === '') {
            $producto = 'producto #' . (int) ($d['id_producto'] ?? 0);
        }
        $bodega   = trim((string) ($d['bodega_nombre'] ?? ''));
        $etiqueta = ['entrada' => 'entrada de', 'salida' => 'salida de', 'ajuste' => 'contado'][$carga['tipo_movimiento'] ?? ''] ?? 'cantidad';

        return "Fila {$fila}: {$producto}"
             . ($bodega !== '' ? ", bodega {$bodega}" : '')
             . ", {$etiqueta} " . CargaInventarioRules::numero((float) ($d['cantidad'] ?? 0)) . '.';
    }

    /** Tope de líneas sin stock que se detallan en el mensaje. */
    private const MAX_LINEAS_SIN_STOCK = 50;

    /**
     * Carga de salida: líneas que no tienen stock suficiente en la bodega o en su lote, como
     * [índice de la línea => motivo]. Lo que sacan las líneas anteriores de la misma carga se
     * descuenta. Es un adelanto para informar todas de una vez: la regla sigue en
     * InventarioService::ajusteManual(), que vuelve a validar cada línea al aplicarla.
     *
     * @param bool $bloquear true al aprobar (candado de stock antes de leer, §8); false para
     *        solo mostrar una estimación al abrir la carga.
     */
    private function lineasSinStock(array $detalle, int $idEmpresa, bool $bloquear): array
    {
        $invRepo     = $this->inventarioService()->getRepository();
        $bodega      = []; // "producto:bodega"      => disponible
        $lotes       = []; // "producto:bodega:lote" => disponible
        $usado       = []; // claves de las que ya sacó una línea anterior
        $reparto     = []; // "producto:bodega"      => lotes con stock y unidades sin lote
        $sinStock    = [];
        $descontadas = ' (descontadas las filas anteriores de esta carga)';

        foreach ($detalle as $i => $d) {
            if (empty($d['linea_valida']) || $d['linea_valida'] === 'f') {
                continue;
            }
            $idProducto = (int) $d['id_producto'];
            $idBodega   = (int) $d['id_bodega'];
            $cantidad   = abs((float) $d['cantidad']);
            $lote       = $d['numero_lote'] ?: null;
            $kb         = $idProducto . ':' . $idBodega;
            $kl         = $lote !== null ? $kb . ':' . $lote : null;

            if (!array_key_exists($kb, $bodega)) {
                if ($bloquear) {
                    $invRepo->lockStock($idProducto, $idBodega, $idEmpresa);
                }
                $bodega[$kb]  = (float) $invRepo->getStockActual($idProducto, $idBodega, $idEmpresa);
                // Se lee junto con la bodega, antes de que ninguna línea descuente: así la
                // simulación de saldos por lote parte del mismo momento para todas las filas.
                $reparto[$kb] = $this->saldosParaReparto($idProducto, $idBodega, $idEmpresa);
            }
            if ($kl !== null && !array_key_exists($kl, $lotes)) {
                $lotes[$kl] = (float) $invRepo->getStockLote($idProducto, $idBodega, $idEmpresa, $lote);
            }

            // «¿Trabajar con stock positivo?» del establecimiento de la bodega: apagado, la salida
            // se aplica aunque el saldo quede negativo (como en la facturación).
            $config        = $this->obligatoriosBodega($idBodega, $idEmpresa);
            $loteLibre     = !$config['lote'];
            $stockPositivo = $config['stock_positivo'];
            if ($stockPositivo && $cantidad > $bodega[$kb] + 0.000001) {
                $sinStock[$i] = 'Stock insuficiente en la bodega. Disponible: ' . CargaInventarioRules::numero(max(0.0, $bodega[$kb]))
                              . (isset($usado[$kb]) ? $descontadas : '') . '.';
                continue; // la línea no sale: no descuenta
            }
            // Con lote obligatorio la línea sale solo del lote indicado.
            if ($kl !== null && !$loteLibre && $stockPositivo && $cantidad > $lotes[$kl] + 0.000001) {
                $sinStock[$i] = "Stock insuficiente en el lote '" . mb_substr((string) $lote, 0, 60) . "'. Disponible: "
                              . CargaInventarioRules::numero(max(0.0, $lotes[$kl]))
                              . (isset($usado[$kl]) ? $descontadas : '') . '.';
                continue;
            }

            // Primero lo que alcance del lote indicado; lo que falte (o todo, si la línea no trae
            // lote) se reparte entre las unidades sin lote y los lotes por caducidad más próxima,
            // igual que al aplicarla (partesSalida). Se simula para que las filas siguientes de
            // la misma carga vean los saldos por lote ya descontados.
            $deLote = 0.0;
            if ($kl !== null) {
                $deLote = $loteLibre ? min($cantidad, max(0.0, $lotes[$kl])) : $cantidad;
                $lotes[$kl] -= $deLote;
                $usado[$kl]  = true;
                $loteNorm = CargaInventarioRules::normalizarLote($lote);
                if ($loteNorm !== null && isset($reparto[$kb][$loteNorm])) {
                    $reparto[$kb][$loteNorm] -= $deLote;
                }
            }
            $resto = $cantidad - $deLote;
            if ($resto > 0.000001) {
                foreach (self::repartirSalidaSinLote($reparto[$kb], $resto) as [$loteParte, $cantParte]) {
                    if ($loteParte === null) {
                        continue;
                    }
                    $kp = $kb . ':' . $loteParte;
                    if (!array_key_exists($kp, $lotes)) {
                        $lotes[$kp] = (float) $invRepo->getStockLote($idProducto, $idBodega, $idEmpresa, $loteParte);
                    }
                    $lotes[$kp] -= $cantParte;
                    $usado[$kp]  = true;
                }
            }
            $bodega[$kb] -= $cantidad;
            $usado[$kb]   = true;
        }
        return $sinStock;
    }

    /** Mensaje con todas las líneas sin stock: una sola, en un renglón; varias, una por renglón. */
    private function mensajeSinStock(array $carga, array $detalle, array $sinStock): string
    {
        $renglones = [];
        foreach ($sinStock as $i => $motivo) {
            $renglones[] = $this->contextoLinea($carga, $detalle[$i], $i + 2) . ' ' . $motivo;
        }
        $total = count($renglones);
        if ($total === 1) {
            return $renglones[0];
        }
        $mensaje = "{$total} de " . count($detalle) . " líneas no se pueden aplicar:\n"
                 . implode("\n", array_slice($renglones, 0, self::MAX_LINEAS_SIN_STOCK));
        if ($total > self::MAX_LINEAS_SIN_STOCK) {
            $mensaje .= "\n… y " . ($total - self::MAX_LINEAS_SIN_STOCK) . ' más.';
        }
        return $mensaje;
    }

    /** Línea de entrada o salida: su cantidad, con una unidad por serie si trae varias. */
    private function aplicarLineaMovimiento(array $carga, array $d, int $fila, int $idEmpresa, int $idUsuario): void
    {
        $series = CargaInventarioRules::seriesDeNup($d['nup'] ?? null);
        $error  = $this->rules->validarCantidadSeries((float) $d['cantidad'], $series);
        if ($error !== null) {
            throw new \InvalidArgumentException("Fila {$fila}: {$error}" . self::CORREGIR_E_IMPORTAR);
        }

        $idProducto = (int) $d['id_producto'];
        $idBodega   = (int) $d['id_bodega'];
        $cantidad   = (float) $d['cantidad'];
        $lote       = $d['numero_lote'] ?: null;

        // Salida sin lote, o con un lote que no alcanza cuando la configuración no exige lote:
        // lo que falta se reparte entre las unidades sin lote y los lotes por caducidad más
        // próxima, un movimiento por lote, para que bajen los saldos de cada lote.
        $partes = [[$lote, $cantidad]];
        if ($carga['tipo_movimiento'] === 'salida'
            && ($lote === null || !$this->obligatoriosBodega($idBodega, $idEmpresa)['lote'])) {
            $invRepo = $this->inventarioService()->getRepository();
            $invRepo->lockStock($idProducto, $idBodega, $idEmpresa);
            $partes = [];
            $deLote = 0.0;
            if ($lote !== null) {
                $deLote = min($cantidad, max(0.0, (float) $invRepo->getStockLote($idProducto, $idBodega, $idEmpresa, $lote)));
                if ($deLote > 0.000001) {
                    $partes[] = [$lote, $deLote];
                }
            }
            if ($cantidad - $deLote > 0.000001) {
                $saldos = $this->saldosParaReparto($idProducto, $idBodega, $idEmpresa);
                $loteNorm = CargaInventarioRules::normalizarLote($lote);
                if ($loteNorm !== null && isset($saldos[$loteNorm])) {
                    $saldos[$loteNorm] -= $deLote;
                }
                array_push($partes, ...self::repartirSalidaSinLote($saldos, $cantidad - $deLote));
            }
        }

        $serieDesde = 0;
        foreach ($partes as $n => [$loteParte, $cantParte]) {
            // Con varias series, cada parte se lleva tantas series como unidades (la última, el resto).
            $seriesParte = $series;
            if (count($series) > 1 && count($partes) > 1) {
                $toma        = $n === count($partes) - 1 ? count($series) - $serieDesde : (int) round($cantParte);
                $seriesParte = array_slice($series, $serieDesde, $toma);
                $serieDesde += $toma;
                if ($seriesParte === []) {
                    continue;
                }
                $cantParte = (float) count($seriesParte);
            }

            $this->inventarioService()->ajusteManual([
                'id_producto'     => $idProducto,
                'id_bodega'       => $idBodega,
                'tipo_movimiento' => $carga['tipo_movimiento'],
                'cantidad'        => $cantParte,
                'costo_unitario'  => (float) $d['costo_unitario'],
                'numero_lote'     => $loteParte,
                'fecha_caducidad' => $loteParte === $lote ? ($d['fecha_caducidad'] ?: null) : null,
                'nup'             => $seriesParte !== [] ? implode("\n", $seriesParte) : null,
                // Con una sola serie, un movimiento por la cantidad completa (como ventas y compras);
                // con varias, ajusteManual registra un movimiento de 1 por serie.
                'is_individual'   => count($seriesParte) > 1 ? '1' : '0',
                'observaciones'   => !empty($d['observacion']) ? $d['observacion'] : ('Carga de inventario #' . $carga['numero']),
                'referencia_tipo' => 'carga_inventario',
                'referencia_id'   => (int) $carga['id'],
                // Establecimiento sin «¿Trabajar con stock positivo?»: la salida puede dejar saldo negativo.
                'permitir_negativo' => !$this->obligatoriosBodega($idBodega, $idEmpresa)['stock_positivo'],
            ], $idEmpresa, $idUsuario);
        }
    }

    /**
     * Reglas del ajuste que no dependen del stock (cantidad contada, NUP, duplicados), para las
     * cargas pendientes importadas antes de que existieran. Corta en el primer error.
     */
    private function validarAjusteAntesDeAplicar(array $detalle): void
    {
        $lineas = [];
        foreach ($detalle as $i => $d) {
            $error = $this->rules->validarLineaAjuste($d['cantidad'] ?? null, $d['nup'] ?? null);
            if ($error !== null) {
                throw new \InvalidArgumentException('Fila ' . ($i + 2) . ": {$error}" . self::CORREGIR_E_IMPORTAR);
            }
            $lineas[] = [
                'id_producto' => (int) $d['id_producto'],
                'id_bodega'   => (int) $d['id_bodega'],
                'numero_lote' => CargaInventarioRules::normalizarLote($d['numero_lote'] ?? null),
            ];
        }
        foreach ($this->rules->erroresDuplicadosAjuste($lineas) as $i => $error) {
            throw new \InvalidArgumentException('Fila ' . ($i + 2) . ": {$error}" . self::CORREGIR_E_IMPORTAR);
        }
    }

    /**
     * Línea de un ajuste por conteo físico: la cantidad es lo contado. Con el stock bloqueado
     * se lee el saldo de ese momento —del lote si la línea trae lote, o el total del producto
     * en la bodega— y solo se registra la diferencia: entrada si sobra (al costo de la línea o,
     * si no trae, al costo promedio) o salida si falta (al costo promedio). Sin diferencia no
     * hay movimiento. Saldo y diferencia quedan en la línea.
     */
    private function aplicarLineaAjuste(array $carga, array $d, int $fila, int $idEmpresa, int $idUsuario): void
    {
        $idProducto = (int) $d['id_producto'];
        $idBodega   = (int) $d['id_bodega'];
        $lote       = CargaInventarioRules::normalizarLote($d['numero_lote'] ?? null);
        $contado    = (float) $d['cantidad'];
        $invRepo    = $this->inventarioService()->getRepository();

        $invRepo->lockStock($idProducto, $idBodega, $idEmpresa);

        $saldo     = $lote === null
            ? $invRepo->getStockActual($idProducto, $idBodega, $idEmpresa)
            : $invRepo->getStockLote($idProducto, $idBodega, $idEmpresa, $lote);
        $diferencia = round($contado - $saldo, 6);
        if (abs($diferencia) < 0.000001) {
            $diferencia = 0.0;
        }

        if ($diferencia !== 0.0) {
            $entra = $diferencia > 0;
            $costo = ($entra && (float) $d['costo_unitario'] > 0)
                ? (float) $d['costo_unitario']
                : $invRepo->getCostoPromedio($idProducto, $idBodega, $idEmpresa);

            // Al entrar a un lote que ya existe sin indicar caducidad, se conserva la del lote.
            $caducidad = null;
            if ($entra) {
                $caducidad = $d['fecha_caducidad'] ?: null;
                if ($caducidad === null && $lote !== null) {
                    $caducidad = $invRepo->getLoteMasAntiguo($idProducto, $idBodega, $idEmpresa, $lote, false)['fecha_caducidad'] ?? null;
                }
            }

            $obs = 'Ajuste por conteo físico, carga #' . (int) $carga['numero'] . ': saldo '
                 . CargaInventarioRules::numero($saldo) . ', contado ' . CargaInventarioRules::numero($contado);
            if (!empty($d['observacion'])) {
                $obs .= ' · ' . $d['observacion'];
            }

            // Conteo total (sin lote) que da faltante: sale de las unidades sin lote y luego de los
            // lotes por caducidad más próxima, como una salida sin lote. El sobrante entra sin lote.
            $partes = [[$lote, abs($diferencia)]];
            if (!$entra && $lote === null) {
                $saldos = $this->saldosParaReparto($idProducto, $idBodega, $idEmpresa);
                $partes = self::repartirSalidaSinLote($saldos, abs($diferencia));
            }

            foreach ($partes as [$loteParte, $cantParte]) {
                $this->inventarioService()->ajusteManual([
                    'id_producto'     => $idProducto,
                    'id_bodega'       => $idBodega,
                    // Entrada o salida (no 'ajuste'): así el costo cuenta en el costo promedio.
                    'tipo_movimiento' => $entra ? 'entrada' : 'salida',
                    'cantidad'        => $cantParte,
                    'costo_unitario'  => $costo,
                    'numero_lote'     => $loteParte,
                    'fecha_caducidad' => $caducidad,
                    'observaciones'   => $obs,
                    'referencia_tipo' => 'carga_inventario',
                    'referencia_id'   => (int) $carga['id'],
                ], $idEmpresa, $idUsuario);
            }
        }

        $this->repo->registrarResultadoAjuste((int) $d['id'], $idEmpresa, $saldo, $diferencia);
    }

    /**
     * Saldo positivo de un producto en una bodega por lote ('' = unidades sin lote), en el orden
     * en que se consume una salida que no indica lote: primero las unidades sin lote y luego los
     * lotes por caducidad más próxima (orden de getLotesDisponibles).
     *
     * @return array<string, float>
     */
    private function saldosParaReparto(int $idProducto, int $idBodega, int $idEmpresa): array
    {
        $sinLote = 0.0;
        $lotes   = [];
        foreach ($this->inventarioService()->getRepository()->getLotesDisponibles($idProducto, $idBodega, $idEmpresa) as $l) {
            $nombre = CargaInventarioRules::normalizarLote($l['numero_lote'] ?? null);
            $stock  = (float) ($l['stock_lote'] ?? 0);
            if ($nombre === null || $nombre === 'sin_lote') {
                $sinLote += $stock;
            } else {
                $lotes[$nombre] = ($lotes[$nombre] ?? 0.0) + $stock;
            }
        }
        return ['' => $sinLote] + $lotes;
    }

    /**
     * Reparte una salida sin lote sobre los saldos de saldosParaReparto() (que descuenta, para
     * las líneas siguientes). Lo que no cubren los saldos positivos —no debería pasar si alcanza
     * el stock de la bodega— sale sin lote.
     *
     * @param array<string, float> $saldos
     * @return list<array{0:?string, 1:float}> [lote o null, cantidad]
     */
    private static function repartirSalidaSinLote(array &$saldos, float $cantidad): array
    {
        $partes = [];
        $resta  = $cantidad;
        foreach ($saldos as $lote => $disponible) {
            if ($resta <= 0.000001) {
                break;
            }
            if ($disponible <= 0.000001) {
                continue;
            }
            $toma = min($disponible, $resta);
            $partes[] = [$lote === '' ? null : (string) $lote, round($toma, 6)];
            $saldos[$lote] -= $toma;
            $resta -= $toma;
        }
        if ($resta > 0.000001 || $partes === []) {
            $partes[] = [null, round(max($resta, 0.0), 6)];
            $saldos[''] = ($saldos[''] ?? 0.0) - $resta;
        }
        return $partes;
    }

    /**
     * Ejecuta $accion con la carga bloqueada (FOR UPDATE) dentro de una transacción. Rechazar y
     * eliminar leían el estado sin bloquear: si en ese momento otro usuario la aprobaba, la carga
     * quedaba "rechazada" o eliminada con su stock ya aplicado en el kardex y sin forma de anularlo.
     * Con el bloqueo, quien llega segundo espera y ve el estado real.
     */
    private function conCargaBloqueada(int $idCarga, int $idEmpresa, callable $accion)
    {
        $db = Database::getConnection();
        $managed = !$db->inTransaction();
        if ($managed) $db->beginTransaction();
        try {
            $carga = $this->repo->getByIdParaActualizar($idCarga, $idEmpresa);
            if (!$carga) {
                throw new \InvalidArgumentException('Carga no encontrada.');
            }
            $res = $accion($carga);
            if ($managed) $db->commit();
            return $res;
        } catch (\Throwable $e) {
            if ($managed && $db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public function rechazar(int $idCarga, int $idEmpresa, int $idUsuario, string $motivo, int $nivel = 3): array
    {
        return $this->conCargaBloqueada($idCarga, $idEmpresa, function (array $carga) use ($idCarga, $idEmpresa, $idUsuario, $motivo, $nivel) {
            if ($carga['estado'] !== 'pendiente') {
                throw new \InvalidArgumentException('Solo se pueden rechazar cargas pendientes.');
            }
            if ($nivel < 3 && (int) ($carga['created_by'] ?? 0) === $idUsuario && !$this->sinAprobadores($idEmpresa)) {
                throw new \InvalidArgumentException('No puede rechazar una carga que usted mismo registró. Si desea, puede eliminarla.');
            }
            $this->repo->actualizarEstado($idCarga, $idEmpresa, 'rechazada', null, $motivo);
            $this->log->registrar($idUsuario, $idEmpresa, 'rechazar', 'inventario_cargas', $idCarga, ['estado' => 'pendiente'], ['estado' => 'rechazada', 'motivo' => $motivo]);
            return ['ok' => true, 'estado' => 'rechazada'];
        });
    }

    /** Cambia la observación general de la carga (vacía = sin observación). */
    public function actualizarObservacion(int $idCarga, int $idEmpresa, int $idUsuario, string $observacion): array
    {
        $observacion = trim($observacion);
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $carga = $this->repo->getByIdParaActualizar($idCarga, $idEmpresa);
            $this->rules->validarObservacionEditable($carga, $observacion);

            $antes = $carga['observacion'] ?? null;
            $nueva = $observacion !== '' ? $observacion : null;
            if ($antes !== $nueva) {
                $this->repo->actualizarObservacion($idCarga, $idEmpresa, $nueva, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, 'actualizar_observacion', 'inventario_cargas', $idCarga,
                    ['observacion' => $antes], ['observacion' => $nueva]);
            }
            $db->commit();
            return ['ok' => true, 'observacion' => $nueva];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    // ─── Aprobación desde el enlace del correo (por token, sin sesión) ──────────

    /** Carga + detalle a partir del token (para la página pública). Null si el token no es válido. */
    public function getCargaPorToken(string $token): ?array
    {
        $carga = $this->repo->getByToken($token);
        if (!$carga) return null;
        $carga['detalle'] = $this->agregarEstimacionAjuste($carga, $this->repo->getDetalle((int) $carga['id'], (int) $carga['id_empresa']));
        $emp = $this->empresaRepo()->getEmisorConfig((int) $carga['id_empresa']) ?? [];
        $carga['empresa_nombre'] = $emp['nombre_comercial'] ?? ($emp['nombre'] ?? '');
        return $carga;
    }

    public function aprobarPorToken(string $token): array
    {
        $carga = $this->repo->getByToken($token);
        if (!$carga) {
            throw new \InvalidArgumentException('Enlace inválido o ya utilizado.');
        }
        if ($carga['estado'] !== 'pendiente') {
            throw new \InvalidArgumentException('Esta carga ya no está pendiente (estado: ' . $carga['estado'] . ').');
        }
        $idEmpresa = (int) $carga['id_empresa'];
        $idCarga   = (int) $carga['id'];

        // Contexto de sistema para aplicar al kardex (ruta pública sin sesión de usuario).
        $_SESSION['id_empresa'] = $idEmpresa;
        $_SESSION['nivel']      = 3;
        if (!isset($_SESSION['id_usuario'])) $_SESSION['id_usuario'] = 0;

        $cfg = $this->getConfigAprobacion($idEmpresa);
        $aprobadaPor = $cfg['aprobadores'][0] ?? 0;

        $res = $this->aprobar($idCarga, $idEmpresa, $aprobadaPor, true); // auto=true: canal confiable (token)
        $this->repo->clearToken($idCarga);
        return $res + ['numero' => $carga['numero']];
    }

    public function rechazarPorToken(string $token, string $motivo): array
    {
        $carga = $this->repo->getByToken($token);
        if (!$carga) {
            throw new \InvalidArgumentException('Enlace inválido o ya utilizado.');
        }
        if ($carga['estado'] !== 'pendiente') {
            throw new \InvalidArgumentException('Esta carga ya no está pendiente (estado: ' . $carga['estado'] . ').');
        }
        $idEmpresa = (int) $carga['id_empresa'];
        $idCarga   = (int) $carga['id'];
        $cfg = $this->getConfigAprobacion($idEmpresa);
        $aprobadaPor = $cfg['aprobadores'][0] ?? 0;

        return $this->conCargaBloqueada($idCarga, $idEmpresa, function (array $bloqueada) use ($idCarga, $idEmpresa, $aprobadaPor, $motivo, $carga) {
            if ($bloqueada['estado'] !== 'pendiente') {
                throw new \InvalidArgumentException('Esta carga ya no está pendiente (estado: ' . $bloqueada['estado'] . ').');
            }
            $this->repo->actualizarEstado($idCarga, $idEmpresa, 'rechazada', null, $motivo);
            $this->repo->clearToken($idCarga);
            $this->log->registrar($aprobadaPor, $idEmpresa, 'rechazar_correo', 'inventario_cargas', $idCarga, ['estado' => 'pendiente'], ['estado' => 'rechazada', 'motivo' => $motivo]);
            return ['ok' => true, 'estado' => 'rechazada', 'numero' => $carga['numero']];
        });
    }

    public function eliminar(int $idCarga, int $idEmpresa, int $idUsuario): bool
    {
        return $this->conCargaBloqueada($idCarga, $idEmpresa, function (array $carga) use ($idCarga, $idEmpresa, $idUsuario) {
            if ($carga['estado'] === 'aprobada') {
                throw new \InvalidArgumentException('No se puede eliminar una carga ya aprobada (afectó el kardex). Si hay que deshacerla, anúlela.');
            }
            if ($carga['estado'] === 'anulada') {
                throw new \InvalidArgumentException('Una carga anulada no se elimina: queda en el listado como constancia de que su stock se reversó.');
            }
            $ok = $this->repo->eliminar($idCarga, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'eliminar', 'inventario_cargas', $idCarga, $carga, ['eliminado' => true]);
            return $ok;
        });
    }

    // ─── Anulación de una carga aprobada ────────────────────────────────────────

    /**
     * Comprueba, sin escribir nada, si la carga aprobada se puede anular. El modal lo
     * consulta antes de pedir el motivo; anular() repite todo con el stock bloqueado.
     *
     * @return array{puede: bool, mensaje: string, conflictos: list<string>, movimientos: int}
     */
    public function comprobarAnulacion(int $idCarga, int $idEmpresa, int $idUsuario, int $nivel): array
    {
        if (!$this->repo->soportaAnulacion()) {
            return ['puede' => false, 'mensaje' => self::MENSAJE_FALTA_SQL_ANULACION, 'conflictos' => [], 'movimientos' => 0];
        }

        $carga = $this->repo->getById($idCarga, $idEmpresa);
        try {
            $movimientos = $this->validarAnulable($carga, $idEmpresa, $idUsuario, $nivel);
        } catch (\InvalidArgumentException $e) {
            return ['puede' => false, 'mensaje' => $e->getMessage(), 'conflictos' => [], 'movimientos' => 0];
        }

        $conflictos = $this->conflictosDeUso($idCarga, $idEmpresa);
        return [
            'puede'       => $conflictos === [],
            'mensaje'     => $conflictos === [] ? '' : $this->mensajeEnUso($carga),
            'conflictos'  => $conflictos,
            'movimientos' => count($movimientos),
        ];
    }

    /**
     * Anula una carga aprobada: reversa sus movimientos del kardex (quedan marcados
     * "ANULADO", mismo criterio que el resto del sistema: no se crean movimientos de
     * reverso) y la deja 'anulada' con el motivo.
     *
     * No se anula si sus productos ya se usaron: si, sin la carga, el saldo de algún
     * producto/bodega, lote o NUP habría quedado negativo en algún momento desde que se
     * aplicó (InventarioRepository::getConsumoPosteriorPorReferencia).
     */
    public function anular(int $idCarga, int $idEmpresa, int $idUsuario, string $motivo, int $nivel): array
    {
        $this->rules->validarMotivoAnulacion($motivo);
        $motivo = trim($motivo);
        if (!$this->repo->soportaAnulacion()) {
            throw new \RuntimeException(self::MENSAJE_FALTA_SQL_ANULACION);
        }

        $inventario = $this->inventarioService();
        $db = Database::getConnection();
        $manejaTransaccion = !$db->inTransaction();
        if ($manejaTransaccion) {
            $db->beginTransaction();
        }

        try {
            // 1. La carga primero: dos anulaciones simultáneas no reversan el stock dos veces.
            $carga       = $this->repo->getByIdParaActualizar($idCarga, $idEmpresa);
            $movimientos = $this->validarAnulable($carga, $idEmpresa, $idUsuario, $nivel);

            // 2. El stock de cada producto/bodega, en orden fijo para no interbloquearse con
            //    otro proceso que tome los mismos. Desde aquí nadie más mueve esos productos,
            //    así que el historial que se revisa abajo no cambia hasta el COMMIT.
            $pares = [];
            foreach ($movimientos as $m) {
                $pares[(int) $m['id_producto'] . ':' . (int) $m['id_bodega']] = [(int) $m['id_producto'], (int) $m['id_bodega']];
            }
            usort($pares, static fn(array $a, array $b): int => $a <=> $b);
            foreach ($pares as [$idProducto, $idBodega]) {
                $inventario->getRepository()->lockStock($idProducto, $idBodega, $idEmpresa);
            }

            // 3. ¿Ya se usaron sus productos?
            $conflictos = $this->conflictosDeUso($idCarga, $idEmpresa);
            if ($conflictos !== []) {
                $primeros = array_slice($conflictos, 0, 5);
                $resto    = count($conflictos) - count($primeros);
                throw new \InvalidArgumentException(
                    $this->mensajeEnUso($carga) . ' ' . implode(' ', $primeros) . ($resto > 0 ? " (y {$resto} más)." : '')
                );
            }

            // 4. Reversa: cada movimiento sale del stock y queda "ANULADO" en el kardex.
            foreach ($movimientos as $m) {
                $inventario->eliminarMovimiento((int) $m['id'], $idEmpresa, $idUsuario, true);
            }

            if (!$this->repo->anular($idCarga, $idEmpresa, $idUsuario, $motivo)) {
                throw new \RuntimeException('No se pudo anular la carga: cambió de estado mientras se procesaba. Actualice e intente de nuevo.');
            }

            $this->log->registrar($idUsuario, $idEmpresa, 'anular', 'inventario_cargas', $idCarga,
                ['estado' => 'aprobada'],
                [
                    'estado'                 => 'anulada',
                    'motivo'                 => $motivo,
                    'movimientos_reversados' => array_map('intval', array_column($movimientos, 'id')),
                ]
            );

            if ($manejaTransaccion) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($manejaTransaccion && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }

        return [
            'ok'          => true,
            'estado'      => 'anulada',
            'numero'      => (int) $carga['numero'],
            'movimientos' => count($movimientos),
        ];
    }

    /**
     * Todo lo que impide anular la carga, salvo el uso posterior de sus productos: estado,
     * quién anula, movimientos enlazados, ambiente, período contable y acceso a sus bodegas.
     *
     * @return array<int, array<string, mixed>> Movimientos de kardex que la anulación reversa.
     */
    private function validarAnulable(?array $carga, int $idEmpresa, int $idUsuario, int $nivel): array
    {
        $this->rules->validarAnulable($carga, $idUsuario, $nivel, $this->sinAprobadores($idEmpresa));

        if (!$this->esAprobador($idUsuario, $idEmpresa, $nivel)) {
            throw new \InvalidArgumentException('Solo los aprobadores de cargas de inventario pueden anular una carga aprobada.');
        }

        $movimientos = $this->repo->getMovimientosKardex((int) $carga['id'], $idEmpresa);
        // Un ajuste cuyo conteo coincidió en todo con el sistema se aplicó sin movimientos:
        // se puede anular (no hay stock que reversar). Sin movimientos por otra razón, no.
        if ($movimientos === [] && !$this->repo->tieneAjusteAplicado((int) $carga['id'], $idEmpresa)) {
            throw new \InvalidArgumentException(
                'Esta carga no tiene movimientos de inventario enlazados (por ejemplo, porque viene de la migración '
                . 'del sistema anterior): no hay stock que reversar desde aquí.'
            );
        }
        foreach ($movimientos as $m) {
            if (!Booleano::es($m['ambiente_vigente'] ?? false)) {
                throw new \InvalidArgumentException(
                    'La carga se aplicó en un ambiente (pruebas o producción) distinto del que la empresa usa hoy: no se puede anular desde aquí.'
                );
            }
        }

        // Período contable: la fecha de la carga y la del movimiento de stock (su aprobación).
        $fechas = [(string) $carga['fecha']];
        foreach ($movimientos as $m) {
            $fechas[] = substr((string) $m['fecha_movimiento'], 0, 10);
        }
        foreach (array_unique($fechas) as $fecha) {
            try {
                $this->validarPeriodoContable($fecha, $idEmpresa, 'No se puede anular la carga porque su período contable está cerrado.');
            } catch (\PDOException $e) {
                throw $e;
            } catch (\Exception $e) {
                throw new \InvalidArgumentException($e->getMessage(), 0, $e);
            }
        }

        $bodegas = [];
        foreach ($movimientos as $m) {
            $bodegas[(int) $m['id_bodega']] = (string) ($m['bodega_nombre'] ?? '');
        }
        foreach ($bodegas as $idBodega => $nombre) {
            if (!$this->bodegaService()->validarAccesoUsuario($idUsuario, $idBodega, $idEmpresa, $nivel)) {
                throw new \InvalidArgumentException("No tiene acceso a la bodega \"{$nombre}\" de esta carga.");
            }
        }

        return $movimientos;
    }

    private function mensajeEnUso(array $carga): string
    {
        return 'No se puede anular la carga #' . (int) $carga['numero'] . ': sus productos ya se usaron después de aplicarla.';
    }

    /**
     * Uso posterior de los productos de la carga, un texto por producto/bodega, lote o NUP.
     *
     * @return list<string>
     */
    private function conflictosDeUso(int $idCarga, int $idEmpresa): array
    {
        $filas = $this->inventarioService()->getRepository()
            ->getConsumoPosteriorPorReferencia('carga_inventario', $idCarga, $idEmpresa);

        $textos = array_map(fn(array $f): string => $this->textoConflicto($f, $idCarga), $filas);
        if (count($textos) > self::MAX_CONFLICTOS) {
            $resto  = count($textos) - self::MAX_CONFLICTOS;
            $textos = array_slice($textos, 0, self::MAX_CONFLICTOS);
            $textos[] = "… y {$resto} más.";
        }
        return $textos;
    }

    /** Una fila de getConsumoPosteriorPorReferencia() en palabras del usuario. */
    private function textoConflicto(array $f, int $idCarga): string
    {
        $producto = trim(($f['producto_codigo'] ?? '') . ' - ' . ($f['producto_nombre'] ?? ''), ' -');
        $donde    = ($producto !== '' ? $producto : 'Producto #' . (int) $f['id_producto'])
                  . ' en ' . (trim((string) ($f['bodega_nombre'] ?? '')) ?: 'bodega #' . (int) $f['id_bodega']);
        $clave    = (string) ($f['clave'] ?? '');
        $saldo    = rtrim(rtrim(number_format((float) $f['saldo_sin'], 4, '.', ''), '0'), '.');
        $fecha    = !empty($f['fecha_movimiento']) ? date('d-m-Y H:i:s', strtotime((string) $f['fecha_movimiento'])) : '';

        // El movimiento que provoca el conflicto es de la propia carga cuando el saldo ya era
        // negativo al aplicarla: la carga cubrió salidas anteriores a ella.
        $esLaCarga = ($f['referencia_tipo'] ?? '') === 'carga_inventario' && (int) ($f['referencia_id'] ?? 0) === $idCarga;
        $documento = trim((string) ($f['observaciones'] ?? ''));
        if ($documento === '') {
            $documento = ucfirst(str_replace('_', ' ', strtolower((string) ($f['referencia_tipo'] ?? 'movimiento'))))
                       . (!empty($f['referencia_id']) ? ' #' . (int) $f['referencia_id'] : '');
        }

        switch ($f['nivel']) {
            case 'nup':
                if ((float) $f['cantidad_doc'] < 0) {
                    return "{$donde}, NUP {$clave}: la serie volvió a entrar el {$fecha} ({$documento}); si se anula la carga quedaría dos veces en stock.";
                }
                return $esLaCarga
                    ? "{$donde}, NUP {$clave}: la serie ya tenía salidas registradas antes de esta carga."
                    : "{$donde}, NUP {$clave}: la serie ya salió el {$fecha} ({$documento}).";
            case 'lote':
                return $esLaCarga
                    ? "{$donde}, lote {$clave}: antes de esta carga el saldo del lote ya era {$saldo}; la carga cubrió salidas anteriores."
                    : "{$donde}, lote {$clave}: sin esta carga el saldo del lote habría quedado en {$saldo} el {$fecha} ({$documento}).";
            default:
                return $esLaCarga
                    ? "{$donde}: antes de esta carga el saldo ya era {$saldo}; la carga cubrió salidas anteriores."
                    : "{$donde}: sin esta carga el saldo habría quedado en {$saldo} el {$fecha} ({$documento}).";
        }
    }

    // ─── Notificación (correo a aprobadores) ────────────────────────────────────

    /**
     * Notifica por correo a los aprobadores que hay una carga pendiente.
     * Best-effort: cualquier fallo de correo no interrumpe el flujo.
     */
    private function notificarAprobadores(int $idEmpresa, int $idCarga, array $idsAprobadores, ?string $token = null, int $creadorId = 0): void
    {
        // Segregación: no se notifica (para aprobar) al usuario que registró la carga.
        $idsAprobadores = array_values(array_filter($idsAprobadores, static fn($id) => (int) $id !== $creadorId));
        if (empty($idsAprobadores)) return;

        $usuarios = $this->repo->getNombresUsuarios($idsAprobadores);
        $correos  = array_values(array_filter(array_map(static fn($u) => trim((string) ($u['mail'] ?? '')), $usuarios)));
        if (empty($correos)) {
            $this->log->registrar(0, $idEmpresa, 'notificar_pendiente_sin_correo', 'inventario_cargas', $idCarga, null, ['aprobadores' => $idsAprobadores]);
            return;
        }

        $carga = $this->repo->getById($idCarga, $idEmpresa);
        if (!$carga) return;

        $emp = $this->empresaRepo()->getEmisorConfig($idEmpresa) ?? [];
        $empNombre = $emp['nombre_comercial'] ?? ($emp['nombre'] ?? '');

        // El correo necesita una URL absoluta (con dominio); BASE_URL es solo la
        // ruta relativa del subdirectorio, no sirve fuera del navegador.
        $publicUrl = (defined('APP_URL') && APP_URL !== '') ? APP_URL : (defined('BASE_URL') ? BASE_URL : '');
        $publicUrl = rtrim($publicUrl, '/');
        $url = $token ? ($publicUrl . '/aprobar-carga-inventario/' . $token) : ($publicUrl . '/modulos/cargas-inventario');

        $data = [
            'numero'       => $carga['numero'],
            'tipo'         => $carga['tipo_movimiento'],
            'fecha'        => !empty($carga['fecha']) ? date('d-m-Y', strtotime($carga['fecha'])) : '',
            'total_lineas' => $carga['total_lineas'],
            'empresa'      => $empNombre,
            'creador'      => $carga['creado_por_nombre'] ?? '',
            'url'          => $url,
        ];

        require_once MVC_APP . '/helpers/mail.php';
        $ok = notificar_carga_inventario_pendiente($correos, $data);

        $this->log->registrar(0, $idEmpresa, $ok ? 'notificar_pendiente_ok' : 'notificar_pendiente_error', 'inventario_cargas', $idCarga, null, [
            'correos' => $correos, 'error' => $ok ? null : ($GLOBALS['LAST_EMAIL_ERROR'] ?? null),
        ]);
    }
}
