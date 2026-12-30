<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\RetornoCvRepository;
use App\repositories\modulos\ConsignacionVentaRepository;
use App\repositories\modulos\InventarioRepository;
use App\repositories\modulos\ProductoRepository;
use App\Rules\modulos\RetornoCvRules;
use App\Services\LogSistemaService;
use App\core\Database;
use Exception;
use PDO;

/**
 * Lógica de negocio de Retornos de Consignaciones en Ventas.
 *
 * Al crear un retorno, por cada línea se registra una ENTRADA de inventario
 * (espejo de la salida que generó la consignación) devolviendo el stock a la
 * bodega de origen. Al eliminar, se reversa (salida). No genera asiento contable.
 */
class RetornoCvService
{
    use \App\Traits\PeriodoContableTrait;

    /** Tipo de documento en `empresa_secuencial` (SecuencialRepository::DOCUMENT_MAP). */
    private const TIPO_SECUENCIAL = 'Retornos consignaciones ventas';
    /** referencia_tipo con que un retorno mueve el kardex (la entrada y sus reversos). */
    private const TIPOS_KARDEX = ['RETORNO_CV', 'ELIMINACION_RETORNO_CV', 'CAMBIO_ESTADO_RETORNO_CV'];

    private RetornoCvRepository $repository;
    private RetornoCvRules $rules;
    private LogSistemaService $logService;
    private InventarioRepository $inventarioRepo;
    private ProductoRepository $productoRepo;

    /** Número (serie-secuencial) que el servidor asignó en el último crear(); lo muestra el controlador. */
    private ?string $ultimoNumeroGenerado = null;

    public function __construct(
        RetornoCvRepository $repository,
        RetornoCvRules $rules,
        LogSistemaService $logService
    ) {
        $this->repository     = $repository;
        $this->rules          = $rules;
        $this->logService     = $logService;
        $this->inventarioRepo = new InventarioRepository();
        $this->productoRepo   = new ProductoRepository();
    }

    public function getListado(int $idEmpresa, string $buscar, int $page, int $perPage, string $ordenCol, string $ordenDir, ?int $idUsuarioFiltro): array
    {
        return $this->repository->getListado($idEmpresa, $buscar, $page, $perPage, $ordenCol, $ordenDir, $idUsuarioFiltro);
    }

    /** Búsqueda libre dentro de los retornos (líneas retornadas): pestaña Detalles del buscador. */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuarioFiltro = null, int $limit = 50): array
    {
        return $this->repository->buscarEnDetalles($idEmpresa, $q, $idUsuarioFiltro, $limit);
    }

    /** Listas de los selects del modal de filtros: solo los valores que la empresa ya usó. */
    public function getOpcionesFiltros(int $idEmpresa): array
    {
        return [
            'responsables' => $this->repository->getResponsablesUsados($idEmpresa),
            'usuarios'     => $this->repository->getUsuariosUsados($idEmpresa),
        ];
    }

    public function getLineasPendientesPorCliente(int $idEmpresa, int $idCliente): array
    {
        return $this->repository->getLineasPendientesPorCliente($idEmpresa, $idCliente);
    }

    /** Ítems con saldo pendiente de UNA consignación (la que el usuario agregó por su número). */
    public function getLineasPendientesPorConsignacion(int $idEmpresa, int $idConsignacion, ?int $excluirRetorno = null): array
    {
        return $this->repository->getLineasPendientesPorConsignacion($idEmpresa, $idConsignacion, $excluirRetorno);
    }

    public function buscarConsignacionesPendientes(int $idEmpresa, string $q): array
    {
        return $this->repository->buscarConsignacionesPendientes($idEmpresa, $q);
    }

    public function getDetalleCompleto(int $id, int $idEmpresa): ?array
    {
        $cabecera = $this->repository->find($id, $idEmpresa);
        if (!$cabecera) return null;
        $cabecera['detalles'] = $this->repository->getDetalles($id, $idEmpresa);
        return $cabecera;
    }

    public function crear(array $data): int
    {
        $this->rules->validarCreacion($data);
        $this->validarSerieActiva((int) ($data['id_empresa'] ?? 0), $data['id_punto_emision'] ?? null);

        $this->validarPeriodoContable(
            $data["fecha_retorno"] ?? null,
            (int) ($data["id_empresa"] ?? 0),
            "No se puede registrar el retorno porque el período contable de esa fecha está cerrado."
        );

        $idEmpresa = (int) $data['id_empresa'];
        $idUsuario = (int) $data['id_usuario'];
        $empresaConfig = $data['empresa_config'] ?? [];

        $db = Database::getConnection();
        try {
            $db->beginTransaction();

            // Número del documento: lo decide el SERVIDOR, dentro de esta transacción.
            // Lo que manda el navegador es solo la vista previa que se cargó al abrir el modal.
            $numero = $this->reservarNumero($idEmpresa, $data);

            // Cabecera
            $cabecera = [
                'id_empresa'              => $idEmpresa,
                'fecha_retorno'           => $data['fecha_retorno'],
                'serie'                   => $numero['serie'],
                'secuencial'              => $numero['secuencial'],
                'id_punto_emision'        => $numero['id_punto_emision'],
                'establecimiento'         => $numero['establecimiento'],
                'punto_emision'           => $numero['punto_emision'],
                'tipo_ambiente'           => $numero['tipo_ambiente'],
                'id_cliente'              => (int) $data['id_cliente'],
                'id_responsable_traslado' => empty($data['id_responsable_traslado']) ? null : (int) $data['id_responsable_traslado'],
                'punto_partida'           => $data['punto_partida'] ?? null,
                'punto_llegada'           => $data['punto_llegada'] ?? null,
                'motivo'                  => $data['motivo'] ?? null,
                'observaciones'           => $data['observaciones'] ?? null,
                'estado'                  => 'Emitida',
                'subtotal'                => 0,
                'impuesto'                => 0,
                'total'                   => 0,
                'created_by'              => $idUsuario,
                'updated_by'              => $idUsuario,
            ];
            try {
                $idRetorno = $this->repository->create($cabecera);
            } catch (\PDOException $e) {
                // Última línea de defensa: el índice único de la base (uq_retornos_cv_secuencial_activo).
                if (($e->errorInfo[0] ?? '') === '23505') {
                    throw new Exception(\App\Services\SecuencialService::mensajeRepetido((int) $numero['id_punto_emision'], (int) $idEmpresa, self::TIPO_SECUENCIAL, $numero['serie'] . '-' . $numero['secuencial'], $data['fecha_retorno'] ?? null));
                }
                throw $e;
            }

            $this->ultimoNumeroGenerado = $numero['serie'] . '-' . $numero['secuencial'];

            $totSubtotal = 0.0;
            $totImpuesto = 0.0;
            $totTotal    = 0.0;

            // 1ª pasada: validar cada línea contra su consignación de origen (autoritativo,
            // no del cliente) y calcular su IVA con la configuración de facturación del
            // establecimiento de la serie, para todo el documento a la vez (el modo "al
            // subtotal" necesita conocer todas las líneas).
            $items = [];
            $this->bloquearSaldoLineas(array_column($data['detalles'], 'id_consignacion_detalle'), $idEmpresa);
            foreach ($data['detalles'] as $det) {
                $cant = (float) ($det['cantidad'] ?? 0);
                if ($cant <= 0) continue;

                $idConsDet = (int) ($det['id_consignacion_detalle'] ?? 0);
                $consLinea = $this->getConsignacionDetalle($db, $idConsDet, $idEmpresa);
                if (!$consLinea) {
                    throw new Exception("La línea de consignación #{$idConsDet} no existe o no pertenece a la empresa.");
                }

                // Validar saldo pendiente de retornar.
                $saldo = $this->repository->getSaldoLineaConsignacion($idConsDet, $idEmpresa);
                if ($cant > $saldo + 1e-9) {
                    $nombre = $consLinea['producto_nombre'] ?? 'Producto';
                    throw new Exception("No puede retornar {$cant} de \"{$nombre}\": el saldo pendiente es {$saldo}.");
                }
                $items[] = ['cant' => $cant, 'id_cons_det' => $idConsDet, 'cons' => $consLinea];
            }
            $ivaItems = $this->calcularIvaItems($items, (int) $numero['id_punto_emision'], $idEmpresa, $empresaConfig);

            // 2ª pasada: guardar líneas y mover inventario.
            foreach ($items as $k => $it) {
                $cant      = $it['cant'];
                $idConsDet = $it['id_cons_det'];
                $consLinea = $it['cons'];

                // Valores proporcionales a la cantidad retornada, con el precio/impuesto de la consignación.
                $precio     = (float) $consLinea['precio_unitario'];
                $porcImp    = (float) ($consLinea['porcentaje_impuesto'] ?? 0);
                $subtotal   = $ivaItems[$k]['subtotal'];
                $valorImp   = $ivaItems[$k]['iva'];
                $totalLinea = $ivaItems[$k]['total'];

                $idBodega = (int) ($consLinea['id_bodega'] ?? 0);

                $this->repository->insertDetalle([
                    'id_retorno'              => $idRetorno,
                    'id_empresa'              => $idEmpresa,
                    'id_consignacion'         => (int) $consLinea['id_consignacion'],
                    'id_consignacion_detalle' => $idConsDet,
                    'id_producto'             => (int) $consLinea['id_producto'],
                    'cantidad'                => $cant,
                    'precio_unitario'         => $precio,
                    'subtotal'                => $subtotal,
                    'id_impuesto'             => $consLinea['id_impuesto'] ?? null,
                    'porcentaje_impuesto'     => $porcImp,
                    'valor_impuesto'          => $valorImp,
                    'total'                   => $totalLinea,
                    'id_bodega'               => $idBodega,
                    'lote'                    => $consLinea['lote'] ?? null,
                    'nup'                     => $consLinea['nup'] ?? null,
                    'fecha_caducidad'         => $consLinea['fecha_caducidad'] ?? null,
                ]);

                // Entrada de inventario (espejo de la salida de la consignación).
                if ($idBodega > 0 && $this->consignacionSacoStock((int) $consLinea['id_consignacion'], (int) $consLinea['id_producto'], $idBodega, $idEmpresa)) {
                    $this->inventarioRepo->lockStock((int) $consLinea['id_producto'], $idBodega, $idEmpresa);
                    // En la unidad del producto, como salió con la consignación (4 CAJA X100 = 400).
                    $kx          = $this->cantidadKardex($cant, $consLinea, $idEmpresa);
                    $cantKardex  = $kx['cantidad'];
                    $stockActual = $this->inventarioRepo->getStockActual((int) $consLinea['id_producto'], $idBodega, $idEmpresa);
                    $nuevoStock  = $stockActual + $cantKardex;
                    $costoUnit   = $this->costoUnitarioRetorno((int) $consLinea['id_consignacion'], (int) $consLinea['id_producto'], $idBodega, $idEmpresa);

                    $this->inventarioRepo->registrarMovimiento([
                        'id_empresa'      => $idEmpresa,
                        'id_producto'     => (int) $consLinea['id_producto'],
                        'id_bodega'       => $idBodega,
                        'tipo_movimiento' => 'entrada',
                        'referencia_tipo' => 'RETORNO_CV',
                        'referencia_id'   => $idRetorno,
                        'cantidad'        => $cantKardex,
                        'costo_unitario'  => $costoUnit,
                        'costo_total'     => round($costoUnit * $cantKardex, 2),
                        'stock_anterior'  => $stockActual,
                        'stock_posterior' => $nuevoStock,
                        'numero_lote'     => (isset($consLinea['lote']) && $consLinea['lote'] !== '') ? $consLinea['lote'] : null,
                        'fecha_caducidad' => (isset($consLinea['fecha_caducidad']) && $consLinea['fecha_caducidad'] !== '') ? $consLinea['fecha_caducidad'] : null,
                        'nup'             => (isset($consLinea['nup']) && $consLinea['nup'] !== '') ? $consLinea['nup'] : null,
                        'observaciones'   => 'Entrada por Retorno de Consignación ' . ($cabecera['serie'] ?? '') . '-' . ($cabecera['secuencial'] ?? '') . ' (Consig. ' . ($consLinea['serie'] ?? '') . '-' . ($consLinea['secuencial'] ?? '') . ')' . $kx['nota'],
                        'id_usuario'      => $idUsuario,
                    ]);

                    $this->inventarioRepo->actualizarStock((int) $consLinea['id_producto'], $idBodega, $idEmpresa, $nuevoStock, $idUsuario);
                }

                $totSubtotal += $subtotal;
                $totImpuesto += $valorImp;
                $totTotal    += $totalLinea;
            }

            // Actualizar totales de la cabecera.
            $this->repository->getDb()->prepare(
                "UPDATE retornos_cv SET subtotal = :s, impuesto = :i, total = :t WHERE id = :id AND id_empresa = :e"
            )->execute([
                ':s' => round($totSubtotal, 2),
                ':i' => round($totImpuesto, 2),
                ':t' => round($totTotal, 2),
                ':id' => $idRetorno,
                ':e' => $idEmpresa,
            ]);
            $cabecera['subtotal'] = round($totSubtotal, 2);
            $cabecera['impuesto'] = round($totImpuesto, 2);
            $cabecera['total']    = round($totTotal, 2);

            $this->logService->registrar($idUsuario, $idEmpresa, 'CREAR_RETORNO_CV', 'retornos_cv', $idRetorno, null, $cabecera);

            $db->commit();

            // Asiento contable (inverso) fuera de la transacción del retorno.
            $this->procesarAsientoSeguro($idRetorno, ['id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario]);

            return $idRetorno;
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * La serie (punto de emisión) de un retorno NUEVO debe estar activa y tener el
     * secuencial de retornos configurado. El selector del modal ya solo ofrece esas,
     * pero el POST puede traer cualquier id: si la serie se inactivó mientras el modal
     * estaba abierto, o si alguien manda el id a mano, se rechaza aquí.
     */
    /**
     * Subtotal, IVA y total de cada línea del retorno, a centavos, según la configuración
     * de facturación (`calculo_iva_facturacion`) del establecimiento de la serie:
     *   - 'linea_linea': IVA de cada línea round(base × %).
     *   - 'subtotal'   : IVA de cada tarifa round(Σ bases × %), repartido entre sus líneas.
     *
     * @param array<int, array{cant: float, cons: array}> $items
     * @return array<int, array{subtotal: float, iva: float, total: float}>
     */
    private function calcularIvaItems(array $items, int $idPunto, int $idEmpresa, array $empresaConfig): array
    {
        $lineas = [];
        foreach ($items as $k => $it) {
            $pct = (float) ($it['cons']['porcentaje_impuesto'] ?? 0);
            $lineas[$k] = [
                'grupo' => !empty($it['cons']['id_impuesto']) ? 'id:' . (int) $it['cons']['id_impuesto'] : 'pct:' . $pct,
                'base'  => round((float) $it['cons']['precio_unitario'] * $it['cant'], 2),
                'pct'   => $pct,
            ];
        }
        $ivas = \App\Helpers\IvaSubtotal::repartir($lineas, \App\Helpers\IvaSubtotal::modoPunto($idPunto, $idEmpresa, $empresaConfig));

        $out = [];
        foreach ($lineas as $k => $l) {
            $iva = (float) ($ivas[$k] ?? 0);
            $out[$k] = ['subtotal' => $l['base'], 'iva' => $iva, 'total' => round($l['base'] + $iva, 2)];
        }
        return $out;
    }

    private function validarSerieActiva(int $idEmpresa, $idPuntoEmision): void
    {
        $idPunto = (int) ($idPuntoEmision ?? 0);
        if ($idPunto <= 0) {
            return; // Sin punto de emisión no hay serie que validar (lo cubre el secuencial).
        }

        $repoSec = new \App\repositories\SecuencialRepository();
        if (!$repoSec->getPuntoEmisionSerie($idPunto, $idEmpresa, true)) {
            throw new Exception('La serie seleccionada está inactiva o no pertenece a esta empresa. Elija una serie activa.');
        }
        if (empty($repoSec->getConfigSecuencial($idPunto, self::TIPO_SECUENCIAL)['id'])) {
            throw new Exception('La serie seleccionada no tiene configurado el secuencial de "' . self::TIPO_SECUENCIAL . '". Configúrelo en Empresa / Secuenciales.');
        }
    }

    /** Número (serie-secuencial) que el servidor asignó en el último crear(). */
    public function getUltimoNumeroGenerado(): ?string
    {
        return $this->ultimoNumeroGenerado;
    }

    /**
     * Reserva el número del retorno: serie y secuencial los decide el SERVIDOR.
     *
     * DEBE llamarse con la transacción del llamador YA ABIERTA y mantenerla hasta el INSERT de
     * la cabecera (CLAUDE.md §8): `obtenerSiguienteSecuencial()` toma por dentro un
     * `pg_advisory_xact_lock` por (punto, tipo de documento) que solo se libera en el
     * COMMIT/ROLLBACK — es ese candado el que pone en fila a dos usuarios guardando a la vez.
     *
     * Antes se insertaba el secuencial TAL CUAL llegaba del POST: ese número lo calcula
     * `getSecuencialAjax()` al abrir el modal, sin transacción ni candado, así que dos modales
     * abiertos a la vez guardaban el mismo. La serie se deriva del punto ya validado por
     * `validarSerieActiva()`, no del texto que manda el navegador.
     */
    private function reservarNumero(int $idEmpresa, array $data): array
    {
        $idPunto = (int) ($data['id_punto_emision'] ?? 0);
        if ($idPunto <= 0) {
            throw new Exception('Debe seleccionar la serie (punto de emisión) del retorno.');
        }

        $secRepo = new \App\repositories\SecuencialRepository();
        $punto   = $secRepo->getPuntoEmisionSerie($idPunto, $idEmpresa);
        if (!$punto) {
            throw new Exception('La serie seleccionada no pertenece a esta empresa.');
        }

        $res        = (new \App\Services\SecuencialService())->obtenerSiguienteSecuencial($idPunto, self::TIPO_SECUENCIAL, $data['fecha_retorno'] ?? null);
        $secuencial = (string) ($res['formateado'] ?? str_pad((string) ($res['secuencial'] ?? 1), 9, '0', STR_PAD_LEFT));

        $tipoAmbiente = (string) ($data['empresa_config']['tipo_ambiente'] ?? '1');

        // Pre-check para dar un mensaje entendible en vez del error crudo del índice único.
        if ($this->repository->existeSecuencial($idEmpresa, $idPunto, $secuencial, $tipoAmbiente)) {
            throw new Exception(\App\Services\SecuencialService::mensajeRepetido($idPunto, $idEmpresa, self::TIPO_SECUENCIAL, $secuencial, $data['fecha_retorno'] ?? null));
        }

        return [
            'id_punto_emision' => $idPunto,
            'establecimiento'  => (string) $punto['establecimiento'],
            'punto_emision'    => (string) $punto['punto'],
            'serie'            => $punto['establecimiento'] . '-' . $punto['punto'],
            'secuencial'       => $secuencial,
            'tipo_ambiente'    => $tipoAmbiente,
        ];
    }

    /**
     * Edita un retorno en estado Borrador (inactivo): reemplaza sus detalles y cabecera y lo
     * deja EMITIDO en la misma transacción. Un Borrador no tiene entrada aplicada, así que
     * con las líneas ya reemplazadas se registra la entrada de inventario (igual que al
     * crear) y, tras el commit, se regenera su asiento. Si algo falla, el retorno sigue en
     * Borrador tal como estaba.
     */
    public function actualizar(int $id, int $idEmpresa, array $data): void
    {
        $this->rules->validarCreacion($data);

        $cab = $this->repository->find($id, $idEmpresa);
        if (!$cab) {
            throw new Exception("Retorno no encontrado.");
        }
        $this->validarPeriodoContableAlModificar(
            $cab['fecha_retorno'] ?? null,
            $data['fecha_retorno'] ?? null,
            $idEmpresa,
            'el retorno'
        );

        if (($cab['estado'] ?? '') !== 'Borrador') {
            throw new Exception("Solo se pueden editar retornos en estado Borrador.");
        }

        $idUsuario     = (int) $data['id_usuario'];
        $empresaConfig = $data['empresa_config'] ?? [];
        $numero        = ($cab['serie'] ?? '') . '-' . ($cab['secuencial'] ?? '');
        $db = Database::getConnection();
        try {
            $db->beginTransaction();

            $this->repository->deleteDetalles($id, $idEmpresa);

            $totSub = 0.0; $totImp = 0.0; $totTot = 0.0;
            $items = [];
            $this->bloquearSaldoLineas(array_column($data['detalles'], 'id_consignacion_detalle'), $idEmpresa);
            foreach ($data['detalles'] as $det) {
                $cant = (float) ($det['cantidad'] ?? 0);
                if ($cant <= 0) continue;

                $idConsDet = (int) ($det['id_consignacion_detalle'] ?? 0);
                $consLinea = $this->getConsignacionDetalle($db, $idConsDet, $idEmpresa);
                if (!$consLinea) {
                    throw new Exception("La línea de consignación #{$idConsDet} no existe o no pertenece a la empresa.");
                }
                // Aunque un Borrador no consume saldo, se valida contra el disponible (excluyéndose a sí mismo).
                $saldo = $this->repository->getSaldoLineaConsignacion($idConsDet, $idEmpresa, $id);
                if ($cant > $saldo + 1e-9) {
                    $nombre = $consLinea['producto_nombre'] ?? 'Producto';
                    throw new Exception("No puede retornar {$cant} de \"{$nombre}\": el saldo pendiente es {$saldo}.");
                }
                $items[] = ['cant' => $cant, 'id_cons_det' => $idConsDet, 'cons' => $consLinea];
            }
            // IVA con la configuración de facturación del establecimiento de la serie del retorno.
            $ivaItems = $this->calcularIvaItems($items, (int) ($cab['id_punto_emision'] ?? 0), $idEmpresa, $data['empresa_config'] ?? []);

            foreach ($items as $k => $it) {
                $cant      = $it['cant'];
                $idConsDet = $it['id_cons_det'];
                $consLinea = $it['cons'];

                $precio     = (float) $consLinea['precio_unitario'];
                $porcImp    = (float) ($consLinea['porcentaje_impuesto'] ?? 0);
                $subtotal   = $ivaItems[$k]['subtotal'];
                $valorImp   = $ivaItems[$k]['iva'];
                $totalLinea = $ivaItems[$k]['total'];

                $this->repository->insertDetalle([
                    'id_retorno'              => $id,
                    'id_empresa'              => $idEmpresa,
                    'id_consignacion'         => (int) $consLinea['id_consignacion'],
                    'id_consignacion_detalle' => $idConsDet,
                    'id_producto'             => (int) $consLinea['id_producto'],
                    'cantidad'                => $cant,
                    'precio_unitario'         => $precio,
                    'subtotal'                => $subtotal,
                    'id_impuesto'             => $consLinea['id_impuesto'] ?? null,
                    'porcentaje_impuesto'     => $porcImp,
                    'valor_impuesto'          => $valorImp,
                    'total'                   => $totalLinea,
                    'id_bodega'               => (int) ($consLinea['id_bodega'] ?? 0),
                    'lote'                    => $consLinea['lote'] ?? null,
                    'nup'                     => $consLinea['nup'] ?? null,
                    'fecha_caducidad'         => $consLinea['fecha_caducidad'] ?? null,
                ]);

                $totSub += $subtotal; $totImp += $valorImp; $totTot += $totalLinea;
            }

            $this->repository->updateCabecera($id, $idEmpresa, [
                'fecha_retorno' => $data['fecha_retorno'],
                'id_cliente'    => (int) $data['id_cliente'],
                'motivo'        => $data['motivo'] ?? null,
                'observaciones' => $data['observaciones'] ?? null,
                'subtotal'      => round($totSub, 2),
                'impuesto'      => round($totImp, 2),
                'total'         => round($totTot, 2),
                'updated_by'    => $idUsuario,
                'updated_at'    => date('Y-m-d H:i:s'),
            ]);

            // Aplicar los cambios = emitir: la mercadería de las líneas recién guardadas entra
            // al inventario (el Borrador no tenía entrada) y el retorno vuelve a consumir saldo.
            // Se usan los detalles leídos de la BD (traen inventariable/tipo_produccion).
            foreach ($this->repository->getDetalles($id, $idEmpresa) as $det) {
                $this->moverInventarioLinea($det, $idEmpresa, $idUsuario, $empresaConfig, 'entrada',
                    'RETORNO_CV', $id, 'Entrada por Retorno de Consignación ' . $numero
                    . ' (Consig. ' . ($det['consignacion_serie'] ?? '') . '-' . ($det['consignacion_secuencial'] ?? '') . ')');
            }
            $this->repository->updateEstado($id, $idEmpresa, 'Emitida', $idUsuario);

            $despues = $data;
            $despues['estado'] = 'Emitida';
            $this->logService->registrar($idUsuario, $idEmpresa, 'ACTUALIZAR_RETORNO_CV', 'retornos_cv', $id, $cab, $despues);

            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }

        // Ya Emitida: su asiento se (re)genera fuera de la transacción, como al crear.
        $this->procesarAsientoSeguro($id, $data);
    }

    public function eliminar(int $id, int $idEmpresa, int $idUsuario, array $empresaConfig = []): void
    {
        $cabecera = $this->repository->find($id, $idEmpresa);
        if (!$cabecera) {
            throw new Exception("Retorno no encontrado.");
        }

        // Eliminar revierte inventario y anula el asiento del documento.
        $this->validarPeriodoContable(
            $cabecera["fecha_retorno"] ?? null,
            $idEmpresa,
            "No se puede eliminar el retorno porque su período contable está cerrado."
        );

        $db = Database::getConnection();
        try {
            $db->beginTransaction();

            // Solo reversar inventario si el retorno estaba ACTIVO (Emitida); si estaba
            // Borrador/Anulada, su entrada ya fue reversada y no debe reversarse de nuevo.
            if (($cabecera['estado'] ?? '') === 'Emitida') {
                $detalles = $this->repository->getDetalles($id, $idEmpresa);
                $numero = ($cabecera['serie'] ?? '') . '-' . ($cabecera['secuencial'] ?? '');
                foreach ($detalles as $det) {
                    $this->moverInventarioLinea($det, $idEmpresa, $idUsuario, $empresaConfig, 'salida',
                        'ELIMINACION_RETORNO_CV', $id, 'Reverso por Eliminación de Retorno ' . $numero);
                }
            }

            $this->repository->eliminar($id, $idEmpresa, $idUsuario);
            $this->logService->registrar($idUsuario, $idEmpresa, 'ELIMINAR_RETORNO_CV', 'retornos_cv', $id, $cabecera, null);

            // Si tenía asiento (estaba Emitida), se anula en la MISMA transacción: si no se
            // puede, el retorno no se elimina.
            $this->anularAsientoSiExiste($cabecera, $idEmpresa, $idUsuario);

            $db->commit();
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Cambia el estado de un retorno (Borrador | Emitida | Anulada).
     * El inventario está ligado al estado Emitida:
     *  - Emitida → Borrador/Anulada: reversa la entrada (salida) y libera el saldo.
     *  - Borrador/Anulada → Emitida: revalida saldo y re-aplica la entrada.
     */
    public function cambiarEstado(int $id, int $idEmpresa, int $idUsuario, string $nuevoEstado, array $empresaConfig = []): void
    {
        $permitidos = ['Borrador', 'Emitida', 'Anulada'];
        if (!in_array($nuevoEstado, $permitidos, true)) {
            throw new Exception("Estado no válido.");
        }

        $cab = $this->repository->find($id, $idEmpresa);
        if (!$cab) {
            throw new Exception("Retorno no encontrado.");
        }
        $actual = (string) ($cab['estado'] ?? '');
        if ($actual === $nuevoEstado) {
            return;
        }

        $wasActive  = ($actual === 'Emitida');
        $willActive = ($nuevoEstado === 'Emitida');
        $numero = ($cab['serie'] ?? '') . '-' . ($cab['secuencial'] ?? '');

        $db = Database::getConnection();
        try {
            $db->beginTransaction();
            $detalles = $this->repository->getDetalles($id, $idEmpresa);

            if ($wasActive && !$willActive) {
                // Se desactiva: reversar la entrada (salida) y liberar saldo.
                foreach ($detalles as $det) {
                    $this->moverInventarioLinea($det, $idEmpresa, $idUsuario, $empresaConfig, 'salida',
                        'CAMBIO_ESTADO_RETORNO_CV', $id, "Reverso por cambio a {$nuevoEstado} del Retorno {$numero}");
                }
            } elseif (!$wasActive && $willActive) {
                // Se reactiva: validar saldo (excluyendo este retorno) y volver a aplicar la entrada.
                $this->bloquearSaldoLineas(array_column($detalles, 'id_consignacion_detalle'), $idEmpresa);
                foreach ($detalles as $det) {
                    $cant = (float) $det['cantidad'];
                    if ($cant <= 0) continue;
                    $saldo = $this->repository->getSaldoLineaConsignacion((int) $det['id_consignacion_detalle'], $idEmpresa, $id);
                    if ($cant > $saldo + 1e-9) {
                        $nombre = $det['producto_nombre'] ?? 'Producto';
                        throw new Exception("No se puede volver a Emitir: \"{$nombre}\" supera el saldo disponible ({$saldo}).");
                    }
                }
                foreach ($detalles as $det) {
                    $this->moverInventarioLinea($det, $idEmpresa, $idUsuario, $empresaConfig, 'entrada',
                        'CAMBIO_ESTADO_RETORNO_CV', $id, "Entrada por reactivación (Emitida) del Retorno {$numero}");
                }
            }
            // Borrador ↔ Anulada (ambos inactivos): sin movimiento de inventario.

            $this->repository->updateEstado($id, $idEmpresa, $nuevoEstado, $idUsuario);
            $this->logService->registrar($idUsuario, $idEmpresa, 'CAMBIAR_ESTADO_RETORNO_CV', 'retornos_cv', $id,
                ['estado' => $actual], ['estado' => $nuevoEstado]);

            // Al desactivarlo, su asiento se anula en la MISMA transacción.
            if ($wasActive && !$willActive) {
                $this->anularAsientoSiExiste($cab, $idEmpresa, $idUsuario);
            }

            $db->commit();

            // Al reactivarlo, el asiento se regenera tras el commit (si falla, lo retoma la
            // sincronización de asientos).
            if ($willActive) {
                $this->procesarAsientoSeguro($id, ['id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario]);
            }
        } catch (Exception $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    // ─── Asiento contable (inverso a la consignación) ─────────────────────────

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        return $this->repository->find($id, $idEmpresa);
    }

    /** Asiento sugerido: reclasificación inversa (Debe Inventario / Haber Mercadería en consignación). */
    public function obtenerAsientoSugerido(int $idEmpresa, int $idRetorno): array
    {
        return (new \App\Services\modulos\AsientoBuilderService())->generarAsientoRetornoCv($idEmpresa, $idRetorno);
    }

    /** Genera el asiento sin propagar errores (no debe tumbar el guardado). */
    private function procesarAsientoSeguro(int $idRetorno, array $data): void
    {
        try {
            $this->procesarAsientoContable($idRetorno, $data);
        } catch (\Throwable $e) {
            error_log("[RetornoCV] Asiento no generado para $idRetorno: " . $e->getMessage());
        }
    }

    /**
     * Genera el asiento del retorno por sincronización masiva (control de asientos de Estados
     * Financieros / Auditoría Contable). Toma empresa y usuario de la propia cabecera y PROPAGA
     * la excepción si no se puede generar —al revés que procesarAsientoSeguro()—, para que la
     * corrida lo reporte como pendiente con su motivo.
     * Solo los retornos 'Emitida' tienen impacto contable; procesarAsientoContable() ya lo valida.
     */
    public function procesarAsientoContablePorSincronizacion(int $idRetorno): void
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT id_empresa, created_by FROM retornos_cv WHERE id = ? AND eliminado = false");
        $st->execute([$idRetorno]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return;
        }
        $this->procesarAsientoContable($idRetorno, [
            'id_empresa' => (int) $row['id_empresa'],
            'id_usuario' => (int) ($row['created_by'] ?? 0),
        ]);
    }

    /**
     * Persiste el asiento del retorno (solo si está en Emitida y queda completo y cuadrado).
     * Prioriza el asiento editado en la pestaña; si no viene completo, usa la sugerencia.
     */
    public function procesarAsientoContable(int $idRetorno, array $data): void
    {
        $idEmpresa = (int) $data['id_empresa'];
        $idUsuario = (int) $data['id_usuario'];

        $cab = $this->repository->find($idRetorno, $idEmpresa);
        if (!$cab) return;

        // Solo los retornos ACTIVOS (Emitida) tienen impacto contable.
        if (($cab['estado'] ?? '') !== 'Emitida') {
            return;
        }

        $numDoc = ($cab['serie'] ?? '') . '-' . ($cab['secuencial'] ?? '');
        $fecha  = $data['fecha_retorno'] ?? ($cab['fecha_retorno'] ?? date('Y-m-d'));

        $fuente = (!empty($data['asiento_detalles']) && is_array($data['asiento_detalles'])) ? $data['asiento_detalles'] : [];
        $manualCompleto = !empty($fuente);
        foreach ($fuente as $f) {
            if ((int) ($f['id_cuenta_contable'] ?? 0) <= 0) { $manualCompleto = false; break; }
        }
        if (!$manualCompleto) {
            $fuente = $this->obtenerAsientoSugerido($idEmpresa, $idRetorno);
        }

        $detalles = [];
        $totDebe = 0.0; $totHaber = 0.0;
        foreach ($fuente as $d) {
            $idCuenta = (int) ($d['id_cuenta_contable'] ?? 0);
            if ($idCuenta <= 0) { $detalles = []; break; }
            $debe  = round((float) ($d['debe'] ?? 0), 2);
            $haber = round((float) ($d['haber'] ?? 0), 2);
            $totDebe += $debe; $totHaber += $haber;
            $detalles[] = [
                'id_cuenta_contable'   => $idCuenta,
                'debe'                 => $debe,
                'haber'                => $haber,
                'referencia_detalle'   => ($d['referencia_detalle'] ?? '') ?: ('Retorno CV # ' . $numDoc),
                'documento_referencia' => 'Retorno CV # ' . $numDoc,
                'id_entidad'           => (int) ($cab['id_cliente'] ?? 0),
                'tipo_entidad'         => 'cliente',
            ];
        }

        if (empty($detalles) || abs($totDebe - $totHaber) >= 0.005 || ($totDebe <= 0 && $totHaber <= 0)) {
            return;
        }

        $asientoService = new \App\Services\modulos\AsientoContableService(
            new \App\repositories\modulos\AsientoContableRepository(),
            new \App\Rules\modulos\AsientoContableRules(),
            $this->logService
        );

        $previo = $asientoService->getAsientoPorOrigen('retorno_cv', $idRetorno, $idEmpresa);
        $idAsiento = $previo ? (int) $previo['id'] : 0;

        $clienteNombre = $cab['cliente_nombre'] ?? 'Cliente';
        $cabeceraData = [
            'id'                   => $idAsiento > 0 ? $idAsiento : null,
            'fecha_asiento'        => $fecha,
            'tipo_comprobante'     => 'retorno_consignacion',
            'numero_comprobante'   => '',
            'concepto'             => 'Retorno de consignación # ' . $numDoc . ' - Cliente: ' . $clienteNombre,
            'estado'               => 'contabilizado',
            'modulo_origen'        => 'retorno_cv',
            'id_referencia_origen' => $idRetorno,
            'observaciones'        => $data['observaciones'] ?? ($cab['observaciones'] ?? null),
        ];

        $idGenerado = $asientoService->guardarAsiento($cabeceraData, $detalles, $idEmpresa, $idUsuario);
        $this->repository->updateAsientoContable($idRetorno, $idEmpresa, $idGenerado);
    }

    /**
     * Anula (y desvincula) el asiento del retorno al eliminarlo o pasarlo a Borrador/Anulada.
     * Se llama DENTRO de la transacción del cambio y propaga cualquier error, para que el
     * documento y su asiento cambien juntos o no cambie ninguno.
     *
     * $cab es la cabecera leída ANTES del cambio: find() filtra eliminado = false, así que
     * releerla después de eliminar() perdía el asiento y nunca se anulaba.
     */
    private function anularAsientoSiExiste(array $cab, int $idEmpresa, int $idUsuario): void
    {
        $idRetorno = (int) $cab['id'];
        $asientoService = new \App\Services\modulos\AsientoContableService(
            new \App\repositories\modulos\AsientoContableRepository(),
            new \App\Rules\modulos\AsientoContableRules(),
            $this->logService
        );
        $idAsiento = (int) ($cab['id_asiento_contable'] ?? 0);
        if ($idAsiento <= 0) {
            // Respaldo por origen, por si la columna del documento no quedó registrada.
            $prev = $asientoService->getAsientoPorOrigen('retorno_cv', $idRetorno, $idEmpresa);
            $idAsiento = $prev ? (int) $prev['id'] : 0;
        }
        if ($idAsiento <= 0) {
            return;
        }
        $asientoService->anularDeDocumento($idAsiento, $idEmpresa, $idUsuario, 'del retorno');
        $this->repository->updateAsientoContable($idRetorno, $idEmpresa, null);
    }

    // ─── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Aplica un movimiento de inventario para una línea de retorno (entrada o salida). La entrada
     * es espejo de la salida de su consignación; el reverso (salida) se limita a lo que el retorno
     * tiene vigente en el kardex. Antes ambos lados recalculaban "¿afecta inventario?" con la
     * config del PRIMER establecimiento, distinta de la regla de la consignación: el stock de esas
     * líneas salía con la consignación y nunca volvía.
     */
    private function moverInventarioLinea(array $det, int $idEmpresa, int $idUsuario, array $empresaConfig, string $tipo, string $refTipo, int $refId, string $obs): void
    {
        // En la unidad del producto: la línea está en la de su consignación (4 CAJA X100 = 400).
        $kx = $this->cantidadKardex((float) $det['cantidad'], $det, $idEmpresa);
        $cant = $kx['cantidad'];
        $obs .= $kx['nota'];
        $idBodega = (int) ($det['id_bodega'] ?? 0);
        if ($cant <= 0 || $idBodega <= 0) return;

        $idProducto  = (int) $det['id_producto'];
        // Candado ANTES de leer el kardex (CLAUDE.md §8): el neto de abajo decide cuánto se mueve.
        $this->inventarioRepo->lockStock($idProducto, $idBodega, $idEmpresa);
        if ($tipo === 'entrada') {
            // Espejo de la consignación: entra solo lo que su consignación sacó de esta bodega.
            if (!$this->consignacionSacoStock((int) ($det['id_consignacion'] ?? 0), $idProducto, $idBodega, $idEmpresa)) return;
        } else {
            // Reverso: se quita a lo sumo lo que ESTE retorno tiene hoy dentro del kardex, no lo
            // que diga la regla ahora (si cambió desde que entró, el reverso no cuadraba).
            $loteDet = (isset($det['lote']) && $det['lote'] !== '') ? (string) $det['lote'] : '';
            $neto = $this->inventarioRepo->getNetoMovimientos(self::TIPOS_KARDEX, $refId, $idProducto, $idBodega, $idEmpresa, $loteDet);
            $cant = min($cant, $neto);
            if ($cant <= 1e-9) return;
            $det['cantidad'] = $cant;
        }
        if ($tipo === 'salida') {
            $this->validarStockParaReverso($det, $idProducto, $idBodega, $idEmpresa, $cant);
        }
        $stockActual = $this->inventarioRepo->getStockActual($idProducto, $idBodega, $idEmpresa);
        $delta       = ($tipo === 'entrada') ? $cant : -$cant;
        $nuevoStock  = $stockActual + $delta;
        $costoUnit   = $this->costoUnitarioRetorno((int) ($det['id_consignacion'] ?? 0), $idProducto, $idBodega, $idEmpresa);

        $this->inventarioRepo->registrarMovimiento([
            'id_empresa'      => $idEmpresa,
            'id_producto'     => $idProducto,
            'id_bodega'       => $idBodega,
            'tipo_movimiento' => $tipo,
            'referencia_tipo' => $refTipo,
            'referencia_id'   => $refId,
            'cantidad'        => $delta,
            'costo_unitario'  => $costoUnit,
            'costo_total'     => round($costoUnit * $cant, 2),
            'stock_anterior'  => $stockActual,
            'stock_posterior' => $nuevoStock,
            'numero_lote'     => (isset($det['lote']) && $det['lote'] !== '') ? $det['lote'] : null,
            'fecha_caducidad' => (isset($det['fecha_caducidad']) && $det['fecha_caducidad'] !== '') ? $det['fecha_caducidad'] : null,
            'nup'             => (isset($det['nup']) && $det['nup'] !== '') ? $det['nup'] : null,
            'observaciones'   => $obs,
            'id_usuario'      => $idUsuario,
        ]);

        $this->inventarioRepo->actualizarStock($idProducto, $idBodega, $idEmpresa, $nuevoStock, $idUsuario);
    }

    /** Candado del saldo de las líneas de consignación (ver ConsignacionVentaRepository::lockSaldoLineas). */
    private function bloquearSaldoLineas(array $idsLinea, int $idEmpresa): void
    {
        (new ConsignacionVentaRepository())->lockSaldoLineas($idsLinea, $idEmpresa);
    }

    /**
     * Pasar a Borrador/Anulada o eliminar un retorno Emitida saca de bodega lo que entró. Si esas
     * unidades ya no están (se volvieron a consignar o se vendieron), la salida dejaría el lote en
     * negativo y la unidad figurando a la vez en poder del cliente y fuera de la bodega: se rechaza.
     * Va por lote (si la línea tiene), que es como el resto del sistema controla el stock.
     */
    private function validarStockParaReverso(array $det, int $idProducto, int $idBodega, int $idEmpresa, float $cant): void
    {
        $lote  = (isset($det['lote']) && $det['lote'] !== '' && $det['lote'] !== 'sin_lote') ? (string) $det['lote'] : null;
        $saldo = $this->inventarioRepo->getStockActual($idProducto, $idBodega, $idEmpresa, null, null, $lote);
        if ($cant > $saldo + 1e-9) {
            $nombre  = $det['producto_nombre'] ?? 'Producto';
            $detalle = ($lote !== null ? " lote {$lote}" : '') . (!empty($det['nup']) ? " NUP {$det['nup']}" : '');
            throw new Exception("No se puede quitar la entrada del retorno: \"{$nombre}\"{$detalle} ya no está en bodega (saldo {$saldo}, se necesitan {$cant}). Esa unidad ya se volvió a consignar o se vendió después del retorno.");
        }
    }

    /**
     * Costo unitario con que entra (o vuelve a salir) una unidad retornada: el de la salida de su
     * consignación de origen, como el reingreso de Facturación de consignaciones. Si esa salida
     * quedó sin costo (consignaciones registradas antes de que se guardara), el costo promedio
     * actual. Antes el retorno entraba a costo 0 y bajaba el costo promedio del producto.
     */
    private function costoUnitarioRetorno(int $idConsignacion, int $idProducto, int $idBodega, int $idEmpresa): float
    {
        $costo = $idConsignacion > 0
            ? $this->inventarioRepo->getCostoUnitarioSalidas('CONSIGNACION_VENTA', $idConsignacion, $idProducto, $idEmpresa)
            : 0.0;
        return $costo > 0 ? $costo : (float) $this->inventarioRepo->getCostoPromedio($idProducto, $idBodega, $idEmpresa);
    }

    /**
     * Trae la línea de consignación de origen con los datos autoritativos a copiar "tal cual".
     */
    private function getConsignacionDetalle(PDO $db, int $idConsDet, int $idEmpresa): ?array
    {
        $sql = "SELECT cvd.*, cv.serie, cv.secuencial, cv.id_cliente,
                       p.nombre as producto_nombre, p.inventariable, p.tipo_produccion, p.id_medida
                FROM consignaciones_ventas_detalles cvd
                INNER JOIN consignaciones_ventas cv ON cv.id = cvd.id_consignacion
                INNER JOIN productos p ON p.id = cvd.id_producto
                WHERE cvd.id = :id AND cvd.id_empresa = :e
                  AND cvd.eliminado = false AND cv.eliminado = false
                  AND cv.estado = 'Entregada'";
        $st = $db->prepare($sql);
        $st->execute([':id' => $idConsDet, ':e' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * ¿La consignación sacó de esta bodega el producto? (salida vigente en su kardex). Es lo que
     * decide si el retorno lo devuelve: así entra exactamente lo que salió, sea cual sea la regla
     * con que se registró la consignación (antes descontaba siempre; hoy, con la de la factura).
     */
    private function consignacionSacoStock(int $idConsignacion, int $idProducto, int $idBodega, int $idEmpresa): bool
    {
        return (new InventarioService($this->inventarioRepo, $this->logService))
            ->consignacionSacoStock($idConsignacion, $idProducto, $idBodega, $idEmpresa);
    }

    /**
     * Cantidad que mueve el kardex: la de la línea en la unidad de su consignación (CAJA X100…)
     * llevada a la del producto, como salió con la consignación. $linea trae id_unidad_medida
     * (de la línea de consignación) e id_medida (del producto).
     *
     * @return array{cantidad:float,nota:string}
     */
    private function cantidadKardex(float $cantidad, array $linea, int $idEmpresa): array
    {
        return (new InventarioService($this->inventarioRepo, $this->logService))->cantidadKardexLinea(
            $cantidad,
            !empty($linea['id_unidad_medida']) ? (int) $linea['id_unidad_medida'] : null,
            !empty($linea['id_medida']) ? (int) $linea['id_medida'] : null,
            $idEmpresa
        );
    }
}
