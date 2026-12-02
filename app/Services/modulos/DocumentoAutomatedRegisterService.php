<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\FacturaVentaRepository;
use App\repositories\modulos\ComprasRepository;
use App\repositories\modulos\LiquidacionCompraRepository;
use App\repositories\modulos\NotaCreditoRepository;
use App\repositories\modulos\NotaDebitoRepository;
use App\repositories\modulos\ProveedorRepository;
use App\repositories\modulos\RetencionCompraRepository;
use App\repositories\modulos\EmpresaRepository;
use App\repositories\modulos\ClienteRepository;
use App\repositories\modulos\DocumentoIgnoradoRepository;
use App\repositories\modulos\RetencionVentaRepository;
use App\Services\modulos\RetencionCompraService;
use App\Services\modulos\RetencionVentaService;
use App\Rules\modulos\RetencionCompraRules;
use App\Services\LogSistemaService;
use App\Helpers\OtrosRubrosTerceros;
use App\Helpers\RubrosTerceros;
use App\Helpers\SriIvaHelper;
use App\core\Database;
use Exception;
use SimpleXMLElement;
use PDO;

class DocumentoAutomatedRegisterService
{
    private ClienteRepository $clienteRepo;
    private ProveedorRepository $proveedorRepo;
    private FacturaVentaRepository $ventaRepo;
    private ComprasRepository $compraRepo;
    private LiquidacionCompraRepository $liquidacionRepo;
    private NotaCreditoRepository $ncRepo;
    private NotaDebitoRepository $ndRepo;
    private EmpresaRepository $empresaRepo;
    private PeriodosContablesService $periodosService;
    private RetencionCompraService $retencionService;
    private RetencionCompraRepository $retencionCompraRepo;
    private RetencionVentaService $retVentaService;
    private RetencionVentaRepository $retVentaRepo;
    private DocumentoIgnoradoRepository $ignoradoRepo;

    /** XML recibido TAL CUAL (sobre de autorización del SRI); es lo que se guarda en detalle_xml. */
    private ?string $xmlOriginal = null;

    private ?\App\Services\modulos\ComprasService $comprasService = null;

    /**
     * Compras que quedaron pendientes de aprobación en esta corrida.
     *
     * El registro desde el SRI se hace en LOTE (un XML por vuelta del bucle en
     * DescargasSriController), así que notificar dentro de insertarCompra()
     * mandaría un correo por comprobante. Se acumulan aquí y el llamador cierra
     * con notificarComprasPendientes(): un solo correo con todas.
     */
    private array $comprasPendientes = [];

    /**
     * Desactiva la aprobación para esta instancia. Lo usan las importaciones de
     * histórico (ImportarAntiguo), donde los documentos ya ocurrieron: someterlos
     * a aprobación los dejaría sin asiento y sin poder pagarse.
     */
    public bool $omitirAprobacion = false;

    public function __construct()
    {
        $this->clienteRepo = new ClienteRepository();
        $this->proveedorRepo = new ProveedorRepository();
        $this->ventaRepo = new FacturaVentaRepository();
        $this->compraRepo = new ComprasRepository();
        $this->liquidacionRepo = new LiquidacionCompraRepository();
        $this->ncRepo = new NotaCreditoRepository();
        $this->ndRepo = new NotaDebitoRepository();
        $this->empresaRepo = new EmpresaRepository();
        
        // Carga manual de dependencias
        $logService = new LogSistemaService();
        $periodosRepo = new \App\repositories\modulos\PeriodosContablesRepository();
        $periodosRules = new \App\Rules\modulos\PeriodosContablesRules($periodosRepo);
        $this->periodosService = new PeriodosContablesService($periodosRepo, $periodosRules, $logService);

        $this->retencionCompraRepo = new RetencionCompraRepository();
        $retencionRules = new RetencionCompraRules($this->retencionCompraRepo);
        $this->retencionService = new RetencionCompraService($this->retencionCompraRepo, $retencionRules, $logService);
        
        $retVentaRepo = new RetencionVentaRepository();
        $retVentaRules = new \App\Rules\modulos\RetencionVentaRules();
        $this->retVentaRepo = $retVentaRepo;
        $this->retVentaService = new RetencionVentaService($retVentaRepo, $retVentaRules, $logService);

        $this->ignoradoRepo = new DocumentoIgnoradoRepository();
    }

    /**
     * Procesa y registra un comprobante electrónico basado en la lógica del SRI.
     */
    public function procesarYRegistrar(string $xmlString, int $idEmpresa, int $idUsuario): array
    {
        try {
            // El XML recibido (sobre de autorización del SRI) se guarda TAL CUAL en detalle_xml.
            $this->xmlOriginal = $xmlString;

            $xml = new SimpleXMLElement(self::limpiarXml($xmlString));

            $debugMsg = "[" . date('Y-m-d H:i:s') . "] XML Root Detected: " . $xml->getName() . "\n";
            file_put_contents(MVC_ROOT . '/storage/logs/debug_sri.log', $debugMsg, FILE_APPEND);

            // Desenvolver el comprobante para procesarlo. El SRI lo entrega dentro del sobre de
            // autorización (autorizaciones > autorizacion > comprobante); también se admite el
            // comprobante como hijo directo por compatibilidad.
            if (isset($xml->comprobante)) {
                $xml = new SimpleXMLElement(self::limpiarXml((string)$xml->comprobante));
                $debugMsg = "[" . date('Y-m-d H:i:s') . "] XML Root After Unwrapped: " . $xml->getName() . "\n";
                file_put_contents(MVC_ROOT . '/storage/logs/debug_sri.log', $debugMsg, FILE_APPEND);
            } elseif (isset($xml->autorizacion->comprobante)) {
                $xml = new SimpleXMLElement(self::limpiarXml((string)$xml->autorizacion->comprobante));
                $debugMsg = "[" . date('Y-m-d H:i:s') . "] XML Root After Unwrapped (sobre): " . $xml->getName() . "\n";
                file_put_contents(MVC_ROOT . '/storage/logs/debug_sri.log', $debugMsg, FILE_APPEND);
            }

            if (!isset($xml->infoTributaria)) {
                throw new Exception("Formato XML no válido (falta infoTributaria)");
            }

            $it = $xml->infoTributaria;
            $codDoc      = (string) $it->codDoc;
            $claveAcceso = (string) $it->claveAcceso;
            $rucEmisor   = trim((string) $it->ruc);

            // 0. Verificar si el documento está en la lista de ignorados (a nivel de RUC:
            // un establecimiento hermano que ya lo marcó como ignorado para todo el RUC también lo
            // excluye aquí; uno marcado «solo ese establecimiento» excluye solo allá)
            if ($this->ignoradoRepo->existeClaveEnGrupo($claveAcceso, $this->getIdsEmpresaMismoRuc($idEmpresa), $idEmpresa)) {
                return [
                    'ok' => false,
                    'error' => "Documento ignorado por el usuario (Lista Negra).",
                    'estado_registro' => 'IGNORADO',
                    'numero_documento' => (string)$it->estab . '-' . (string)$it->ptoEmi . '-' . (string)$it->secuencial,
                    'clave' => $claveAcceso
                ];
            }

            // Obtener RUC y ambiente activo de la empresa
            // Los XMLs del SRI siempre traen ambiente=2, pero en nuestro sistema
            // usamos el ambiente activo de la empresa para registrar y verificar duplicados.
            // Así, pruebas y producción son entornos separados: un documento registrado
            // en pruebas no bloquea su registro cuando la empresa cambia a producción.
            $empresaActual  = $this->empresaRepo->getEmisorConfig($idEmpresa);
            $ambienteEmpresa = (string)($empresaActual['tipo_ambiente'] ?? (string)$it->ambiente);
            $rucActual = preg_replace('/[^0-9]/', '', (string)$empresaActual['ruc']);
            $rucEmisor = preg_replace('/[^0-9]/', '', (string)$it->ruc);
            
            $debugMsg = "[" . date('Y-m-d H:i:s') . "] RUC Check - Actual: '$rucActual', Emisor: '$rucEmisor', codDoc: '$codDoc'\n";
            file_put_contents(MVC_ROOT . '/storage/logs/debug_sri.log', $debugMsg, FILE_APPEND);

            $esEmitidaPorMi = ($rucEmisor === $rucActual);
            $esRecibidaPorMi = false;
            $esGastoPersonal = false;

            // Identificar si soy el receptor si no soy el emisor
            if (!$esEmitidaPorMi) {
                $rucReceptor = '';
                $tipoIdReceptor = '';
                
                if ($codDoc === '01') {
                    $rucReceptor = trim((string)($xml->infoFactura->identificacionComprador ?? ''));
                    $tipoIdReceptor = trim((string)($xml->infoFactura->tipoIdentificacionComprador ?? ''));
                } elseif ($codDoc === '03') {
                    $rucReceptor = trim((string)($xml->infoLiquidacionCompra->identificacionProveedor ?? ''));
                    $tipoIdReceptor = trim((string)($xml->infoLiquidacionCompra->tipoIdentificacionProveedor ?? ''));
                } elseif ($codDoc === '04') {
                    $rucReceptor = trim((string)($xml->infoNotaCredito->identificacionComprador ?? ''));
                    $tipoIdReceptor = trim((string)($xml->infoNotaCredito->tipoIdentificacionComprador ?? ''));
                } elseif ($codDoc === '05') {
                    $rucReceptor = trim((string)($xml->infoNotaDebito->identificacionComprador ?? ''));
                    $tipoIdReceptor = trim((string)($xml->infoNotaDebito->tipoIdentificacionComprador ?? ''));
                } elseif ($codDoc === '07') {
                    $infoNode = isset($xml->infoRetencion) ? $xml->infoRetencion : $xml->infoCompRetencion;
                    $rucReceptor = trim((string)($infoNode->identificacionSujetoRetenido ?? ''));
                    $tipoIdReceptor = trim((string)($infoNode->tipoIdentificacionSujetoRetenido ?? ''));
                    
                    // Debug structure
                    $tags = [];
                    if (isset($infoNode)) {
                        foreach ($infoNode->children() as $child) {
                            $tags[] = $child->getName();
                        }
                    }
                    $debugMsg = "[" . date('Y-m-d H:i:s') . "] infoNode Tags (" . ($infoNode ? $infoNode->getName() : 'NULL') . "): " . implode(', ', $tags) . "\n";
                    file_put_contents(MVC_ROOT . '/storage/logs/debug_sri.log', $debugMsg, FILE_APPEND);
                }
                
                $rucReceptor = preg_replace('/[^0-9]/', '', $rucReceptor);
                
                if ($rucReceptor === $rucActual) {
                    $esRecibidaPorMi = true;
                } elseif ($tipoIdReceptor === '05' && strlen($rucReceptor) === 10) {
                    // Caso Gasto Personal: Cédula de 10 dígitos coincide con los 10 primeros del RUC
                    if ($rucReceptor === substr($rucActual, 0, 10)) {
                        $esRecibidaPorMi = true;
                        $esGastoPersonal = true;
                    }
                }
                
                $debugMsg = "[" . date('Y-m-d H:i:s') . "] RUC Check - Receptor: '$rucReceptor', esRecibidaPorMi: " . ($esRecibidaPorMi ? 'true' : 'false') . "\n";
                file_put_contents(MVC_ROOT . '/storage/logs/debug_sri.log', $debugMsg, FILE_APPEND);
            }

            if (!$esEmitidaPorMi && !$esRecibidaPorMi) {
                return [
                    'ok' => true, 
                    'mensaje' => "El documento no pertenece al RUC de la empresa ($rucActual).", 
                    'estado_registro' => 'EMITIDO A OTRO CONTRIBUYENTE'
                ];
            }

            // Extraer info común para el reporte
            $numDoc = (string)$it->estab . '-' . (string)$it->ptoEmi . '-' . (string)$it->secuencial;
            $tipos = ['01'=>'Factura','03'=>'Liquidación de Compra','04'=>'Nota de Crédito','05'=>'Nota de Débito','07'=>'Comprobante de Retención'];
            $tipoNombre = $tipos[$codDoc] ?? 'Documento';
            $emisor = (string)$it->razonSocial;
            
            $totalDoc = 0;
            if ($codDoc === '01') $totalDoc = (float)($xml->infoFactura->importeTotal ?? 0);
            elseif ($codDoc === '03') $totalDoc = (float)($xml->infoLiquidacionCompra->importeTotal ?? 0);
            elseif ($codDoc === '04') $totalDoc = (float)($xml->infoNotaCredito->valorModificacion ?? 0);
            elseif ($codDoc === '05') $totalDoc = (float)($xml->infoNotaDebito->valorTotal ?? 0);

            // Extract date for period validation
            $fechaEmisionRaw = '';
            if ($codDoc === '01') $fechaEmisionRaw = (string)($xml->infoFactura->fechaEmision ?? '');
            elseif ($codDoc === '03') $fechaEmisionRaw = (string)($xml->infoLiquidacionCompra->fechaEmision ?? '');
            elseif ($codDoc === '04') $fechaEmisionRaw = (string)($xml->infoNotaCredito->fechaEmision ?? '');
            elseif ($codDoc === '05') $fechaEmisionRaw = (string)($xml->infoNotaDebito->fechaEmision ?? '');
            elseif ($codDoc === '07') $fechaEmisionRaw = (string)($xml->infoRetencion->fechaEmision ?? '');

            if (!empty($fechaEmisionRaw)) {
                $fechaEmision = $this->formatearFecha($fechaEmisionRaw);
                try {
                    $this->periodosService->validarFechaPermitida(
                        $fechaEmision, 
                        $idEmpresa,
                        'No se puede registrar el documento porque el periodo contable está cerrado.'
                    );
                } catch (Exception $e) {
                    return ['ok' => false, 'error' => $e->getMessage(), 'estado_registro' => 'ERROR'];
                }
            }

            // 2. Lógica por tipo de documento
            // Se pasa $ambienteEmpresa (no el del XML) para que el registro y la verificación
            // de duplicados usen el ambiente activo de la empresa.
            $res = match ($codDoc) {
                '01' => $this->handleFactura($xml, $idEmpresa, $idUsuario, $esEmitidaPorMi, $ambienteEmpresa, $esGastoPersonal),
                '03' => $this->handleLiquidacion($xml, $idEmpresa, $idUsuario, $esEmitidaPorMi, $ambienteEmpresa, $esGastoPersonal),
                '04' => $this->handleNotaCredito($xml, $idEmpresa, $idUsuario, $esEmitidaPorMi, $ambienteEmpresa, $esGastoPersonal),
                '05' => $this->handleNotaDebito($xml, $idEmpresa, $idUsuario, $esEmitidaPorMi, $ambienteEmpresa, $esGastoPersonal),
                '07' => $this->handleRetencion($xml, $idEmpresa, $idUsuario, $esEmitidaPorMi, $ambienteEmpresa),
                default => ['ok' => false, 'error' => "Tipo de documento no soportado ($codDoc)", 'estado_registro' => 'ERROR']
            };

            $res['numero_documento'] = $numDoc;
            $res['tipo_nombre']      = $tipoNombre;
            $res['emisor']           = $emisor;
            $res['total']            = $totalDoc;
            $res['es_emitido']       = $esEmitidaPorMi;

            if ($res['ok']) {
                if ($res['existe'] ?? false) {
                    $res['estado_registro'] = 'YA ESTABA REGISTRADO';
                    $res['mensaje'] = 'El documento ya ha sido registrado con anterioridad.';
                } else {
                    $res['estado_registro'] = 'REGISTRADO';
                    if (empty($res['mensaje'])) {
                        $res['mensaje'] = 'El documento fue registrado con éxito.';
                    }
                }
            } else {
                $res['estado_registro'] = 'ERROR';
                $res['mensaje'] = $res['error'] ?? 'Error desconocido.';
            }

            return $res;

        } catch (Exception $e) {
            // Si un índice UNIQUE de la BD frena el segundo registro de la misma clave (dos lotes
            // solapados que pasaron el chequeo de existencia antes de que el otro comiteara),
            // trátalo como ya registrado en lugar de error.
            $msg = $e->getMessage();
            if ($e->getCode() === '23505'
                || stripos($msg, 'duplicate key') !== false
                || stripos($msg, 'unique constraint') !== false
                || stripos($msg, 'llave duplicada') !== false
                // Duplicado detectado por las reglas de negocio (carrera entre lotes).
                || stripos($msg, 'ya existe una retención') !== false
                || stripos($msg, 'ya existe otra retención') !== false) {
                return [
                    'ok' => true,
                    'existe' => true,
                    'estado_registro' => 'YA ESTABA REGISTRADO',
                    'mensaje' => 'El documento ya ha sido registrado con anterioridad.',
                ];
            }
            return ['ok' => false, 'error' => $msg, 'estado_registro' => 'ERROR'];
        }
    }

    private function handleFactura(SimpleXMLElement $xml, int $idEmpresa, int $idUsuario, bool $esEmitida, string $ambiente, bool $esGastoPersonal = false): array
    {
        $it = $xml->infoTributaria;
        $info = $xml->infoFactura;
        $claveAcceso = (string) $it->claveAcceso;
        $tipoId = (string) $info->tipoIdentificacionComprador;

        if ($esEmitida) {
            if ($this->existeEnTabla('ventas_cabecera', 'clave_acceso', $claveAcceso, $idEmpresa, false, $ambiente)) {
                return ['ok' => true, 'mensaje' => "Venta ya registrada: $claveAcceso", 'existe' => true];
            }
            $idCliente = $this->getOrCreateCliente($info->identificacionComprador, $info->razonSocialComprador, $info->direccionComprador, $idEmpresa, $idUsuario, $tipoId);

            $idFactura = $this->insertarVenta($xml, $idEmpresa, $idCliente, $idUsuario, $ambiente);
            return ['ok' => true, 'mensaje' => "Venta registrada con éxito.", 'id' => $idFactura, 'existe' => false];
        } else {
            if ($this->existeEnTabla('compras_cabecera', 'numero_autorizacion', $claveAcceso, $idEmpresa, false, $ambiente)) {
                return ['ok' => true, 'mensaje' => "Compra ya registrada: $claveAcceso", 'existe' => true];
            }
            $idProv = $this->getOrCreateProveedor($it->ruc, $it->razonSocial, $it->dirMatriz, $idEmpresa, $idUsuario, null, (string)($it->nombreComercial ?? ''));
            
            // Lógica de Sustento Tributario para Compras (codDoc 01)
            $idSustento = null;
            if ($tipoId === '05') { // Cédula
                $idSustento = $this->getSustentoIdByCodigo('02');
            } elseif ($tipoId === '04') { // RUC
                $idSustento = $this->getSustentoIdByCodigo('01');
            }
            // Factura de Reembolso recibida (codDocReembolso=41): lleva el sustento normal
            // de la compra. El 08 ("Valor pagado para solicitar reembolso de gasto") es del
            // INTERMEDIARIO que pide el reembolso; en el ATS esta factura va como tipo 41,
            // que solo admite sustentos 01 a 07 (Tabla 4 del SRI).

            $idCompra = $this->insertarCompra($xml, $idEmpresa, $idProv, $idUsuario, $ambiente, $esGastoPersonal, $idSustento);

            $msgRet = "";
            $msgEgreso = "";
            if ($idCompra > 0) {
                // Generar retención automática
                $msgRet = " | " . $this->generarRetencionAutomatica($idCompra, $idProv, $idEmpresa, $idUsuario, $xml, $esGastoPersonal);
                
                // Generar egreso automático si aplica (Solo Facturas emitidas a la empresa).
                // Si la compra quedó pendiente de aprobación NO se paga sola: el
                // egreso es justamente lo que el checkpoint retiene hasta autorizar, y lo
                // genera ComprasService::aprobarCompra() (PagoAutomaticoProveedorService::
                // generarAlAprobar) si el proveedor tiene pago automático.
                if ($this->esComprapendiente($idCompra)) {
                    $msgEgreso = ' | Pendiente de aprobación: si el proveedor tiene pago automático, el egreso se generará al aprobarla.';
                } else {
                    // El pago cubre el total real de la planilla: el importe declarado al
                    // SRI más los rubros recaudados para terceros (bomberos, tasa de
                    // basura), que insertarCompra() ya guardó en total_terceros.
                    $totalCompra = (float)($info->importeTotal ?? 0)
                                 + $this->compraRepo->getTotalTerceros($idCompra);
                    $numDoc = (string)$it->estab . '-' . (string)$it->ptoEmi . '-' . (string)$it->secuencial;
                    $fechaEmisionDoc = $this->formatearFecha((string)$info->fechaEmision);
                    $msgEgreso = $this->generarEgresoAutomatico($idCompra, $idProv, $idEmpresa, $idUsuario, $totalCompra, $numDoc, $fechaEmisionDoc);
                }
            }

            $msg = $esGastoPersonal ? "Gasto Personal registrado con éxito." : "Compra registrada con éxito.";
            return ['ok' => true, 'mensaje' => $msg . $msgRet . $msgEgreso, 'id' => $idCompra, 'existe' => false];
        }
    }

    private function insertarVenta(SimpleXMLElement $xml, int $idEmpresa, int $idCliente, int $idUsuario, string $ambiente): int
    {
        $it      = $xml->infoTributaria;
        $info    = $xml->infoFactura;
        $xmlStr  = ($this->xmlOriginal ?? $xml->asXML());
        
        $db = Database::getConnection();
        $db->beginTransaction();

        try {
            $claveAcceso = (string)$it->claveAcceso;
            // 1. Cabecera
            $idVenta = $this->ventaRepo->insertCabecera([
                'id_empresa' => $idEmpresa,
                'id_establecimiento' => $this->getEstablecimientoId($idEmpresa, (string)$it->estab, $idUsuario),
                'id_punto_emision' => $this->getPuntoEmisionId($idEmpresa, (string)$it->estab, (string)$it->ptoEmi, $idUsuario),
                'id_cliente' => $idCliente,
                'id_usuario' => $idUsuario,
                'fecha_emision' => $this->formatearFecha((string)$info->fechaEmision),
                'establecimiento' => (string)$it->estab,
                'punto_emision' => (string)$it->ptoEmi,
                'secuencial' => (string)$it->secuencial,
                'clave_acceso' => $claveAcceso,
                'total_sin_impuestos' => (float)$info->totalSinImpuestos,
                'total_descuento' => (float)$info->totalDescuento,
                'importe_total' => (float)$info->importeTotal,
                'propina' => (float)($info->propina ?? 0),
                'estado' => 'autorizado',
                'moneda' => (string)($info->moneda ?? 'DOLAR'),
                'tipo_registro' => 'electronico',
                'dias_credito' => \App\Helpers\PlazoCredito::acotar((string)($info->pagos->pago[0]->plazo ?? 0), 'dias'),
                'plazo' => (string)($info->pagos->pago[0]->plazo ?? ''),
                'tipo_ambiente' => $ambiente
            ]);

            // 1.5 Información Adicional
            if (isset($xml->infoAdicional->campoAdicional)) {
                foreach ($xml->infoAdicional->campoAdicional as $ad) {
                    $this->ventaRepo->insertInfoAdicional([
                        'id_venta' => $idVenta,
                        'nombre' => (string)$ad['nombre'],
                        'valor' => (string)$ad
                    ]);
                }
            }

            // 2. Detalles
            if (isset($xml->detalles->detalle)) {
                foreach ($xml->detalles->detalle as $d) {
                    $idDetalle = $this->ventaRepo->insertDetalle([
                        'id_venta' => $idVenta,
                        'id_producto' => $this->getOrCreateProductoId($idEmpresa, $idUsuario, (string)$d->codigoPrincipal, (string)$d->descripcion, (float)$d->precioUnitario, isset($d->impuestos->impuesto) ? (string)$d->impuestos->impuesto[0]->codigoPorcentaje : '0'),
                        'descripcion' => (string)$d->descripcion,
                        'cantidad' => (float)$d->cantidad,
                        'precio_unitario' => (float)$d->precioUnitario,
                        'descuento' => (float)$d->descuento,
                        'precio_total_sin_impuesto' => (float)$d->precioTotalSinImpuesto,
                        'codigo_principal' => (string)$d->codigoPrincipal,
                        'codigo_auxiliar' => (string)$d->codigoAuxiliar,
                        // Adicional del ítem (<detallesAdicionales>), igual que en las compras.
                        'info_adicional' => \App\Helpers\DetalleAdicionalXmlHelper::texto($d)
                    ]);

                    // 3. Impuestos por detalle
                    if (isset($d->impuestos->impuesto)) {
                        foreach ($d->impuestos->impuesto as $imp) {
                            $this->ventaRepo->insertImpuesto([
                                'id_venta_detalle' => $idDetalle,
                                'codigo_impuesto' => (string)$imp->codigo,
                                'codigo_porcentaje' => (string)$imp->codigoPorcentaje,
                                'tarifa' => (float)$imp->tarifa,
                                'base_imponible' => (float)$imp->baseImponible,
                                'valor' => (float)$imp->valor
                            ]);
                        }
                    }
                }
            }

            // 4. Pagos
            if (isset($info->pagos->pago)) {
                foreach ($info->pagos->pago as $p) {
                    $this->ventaRepo->insertPago([
                        'id_venta'      => $idVenta,
                        'forma_pago'    => (string)$p->formaPago,
                        'total'         => (float)$p->total,
                        'plazo'         => \App\Helpers\PlazoCredito::acotar((string)($p->plazo ?? 0), (string)($p->unidadTiempo ?? 'dias')),
                        'unidad_tiempo' => $this->normalizarUnidadTiempo($p->unidadTiempo ?? 'Días')
                    ]);
                }
            }

            // 5. Persistir XML original
            $db->prepare("UPDATE ventas_cabecera SET detalle_xml = ? WHERE id = ?")
               ->execute([$xmlStr, $idVenta]);
            $this->guardarAutorizacionEmitido($this->ventaRepo, $idVenta, $idEmpresa, $claveAcceso);

            $this->registrarCarga($idUsuario, $idEmpresa, 'ventas_cabecera', $idVenta,
                ['id_venta' => $idVenta], (string) $xml->infoTributaria->claveAcceso);

            $db->commit();
            return $idVenta;
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
    }

    // ─── Aprobación de compras (checkpoint 'aprobacion_compras') ──────────────

    private function comprasService(): \App\Services\modulos\ComprasService
    {
        if ($this->comprasService === null) {
            $this->comprasService = new \App\Services\modulos\ComprasService();
        }
        return $this->comprasService;
    }

    /** ¿Esta compra recién insertada quedó esperando aprobación? */
    private function esComprapendiente(int $idCompra): bool
    {
        foreach ($this->comprasPendientes as $c) {
            if ((int) $c['id'] === $idCompra) return true;
        }
        return false;
    }

    /**
     * Envía UN correo con todas las compras que quedaron pendientes en esta
     * corrida y vacía la lista. El llamador la invoca al terminar de procesar el
     * lote; si no quedó ninguna pendiente no hace nada.
     *
     * @return int Cuántas compras se reportaron.
     */
    public function notificarComprasPendientes(): int
    {
        if (empty($this->comprasPendientes)) return 0;

        $pendientes = $this->comprasPendientes;
        $this->comprasPendientes = [];

        try {
            $this->comprasService()->notificarLotePendiente($pendientes);
        } catch (\Throwable $e) {
            // El correo no puede tumbar un registro que ya se guardó: las compras
            // quedan igualmente pendientes y visibles en el listado.
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
        }

        return count($pendientes);
    }

    /**
     * Entrega las compras pendientes acumuladas SIN enviar el correo y vacía la
     * lista (así el destructor tampoco lo envía). Lo usa la Carga Masiva XML, que
     * llega en varias peticiones (lotes): cada una guarda sus pendientes y el
     * aviso sale una sola vez al cerrar la carga, con agregarComprasPendientes()
     * + notificarComprasPendientes().
     *
     * @return array<int, array{id:int, id_empresa:int, token:string}>
     */
    public function tomarComprasPendientes(): array
    {
        $pendientes = $this->comprasPendientes;
        $this->comprasPendientes = [];
        return $pendientes;
    }

    /** Suma compras pendientes tomadas antes con tomarComprasPendientes(). */
    public function agregarComprasPendientes(array $pendientes): void
    {
        foreach ($pendientes as $c) {
            if (!is_array($c) || empty($c['id']) || empty($c['id_empresa']) || empty($c['token'])) continue;
            if ($this->esComprapendiente((int) $c['id'])) continue;
            $this->comprasPendientes[] = [
                'id'         => (int) $c['id'],
                'id_empresa' => (int) $c['id_empresa'],
                'token'      => (string) $c['token'],
            ];
        }
    }

    /**
     * Red de seguridad: hay ocho sitios que registran comprobantes en lote (la
     * pantalla de Descargas SRI, el agente automático, la API v1…). En vez de
     * exigirle a cada uno que recuerde cerrar, el aviso sale también al liberar
     * el servicio. Es idempotente: notificarComprasPendientes() vacía la lista,
     * así que llamarlo antes a mano —cuando conviene enviarlo dentro de la
     * petición— no duplica el correo.
     */
    public function __destruct()
    {
        try {
            $this->notificarComprasPendientes();
        } catch (\Throwable $e) {
            // Un destructor nunca debe propagar: el registro ya está guardado.
        }
    }

    private function insertarCompra(SimpleXMLElement $xml, int $idEmpresa, int $idProv, int $idUsuario, string $ambiente, bool $esGastoPersonal = false, ?int $idSustento = null): int
    {
        $it          = $xml->infoTributaria;
        $codDoc      = (string)$it->codDoc;
        $claveAcceso = (string)$it->claveAcceso;
        $secuencial  = (string)$it->secuencial;
        $xmlStr      = ($this->xmlOriginal ?? $xml->asXML());
        
        $info = null;
        $total = 0;
        $subtotal = 0;
        $descuento = 0;
        
        if ($codDoc === '01') {
            $info = $xml->infoFactura;
            $total = (float)$info->importeTotal;
            $subtotal = (float)$info->totalSinImpuestos;
            $descuento = (float)$info->totalDescuento;
        } elseif ($codDoc === '03') {
            $info = $xml->infoLiquidacionCompra;
            $total = (float)$info->importeTotal;
            $subtotal = (float)$info->totalSinImpuestos;
            $descuento = (float)$info->totalDescuento;
        } elseif ($codDoc === '04') {
            $info = $xml->infoNotaCredito;
            $total = (float)$info->valorModificacion;
            $subtotal = (float)$info->totalSinImpuestos;
            $descuento = (float)($info->totalDescuento ?? 0);
            // La nota de crédito no tiene totalDescuento en la cabecera: el descuento
            // solo viene por línea. Se suma como calcularTotales() de ComprasService al
            // guardar desde el modal; sin esto la NC quedaba con descuento 0.
            if (!isset($info->totalDescuento) && isset($xml->detalles->detalle)) {
                foreach ($xml->detalles->detalle as $d) {
                    $descuento += (float)$d->descuento;
                }
                $descuento = round($descuento, 2);
            }
        } elseif ($codDoc === '05') {
            $info = $xml->infoNotaDebito;
            $total = (float)$info->valorTotal;
            $subtotal = (float)$info->totalSinImpuestos;
            $descuento = 0;
        }

        $db = Database::getConnection();

        // Factura de Reembolso recibida (codDoc=01 con codDocReembolso=41): mismo sustento
        // que cualquier compra. Antes se forzaba el 08, que es del INTERMEDIARIO; el ATS la
        // reporta como tipo 41 y el SRI solo admite ahí los sustentos 01 a 07.
        $codDocReembolso = $codDoc === '01' ? (string) ($info->codDocReembolso ?? '') : '';
        $esReembolso = $codDocReembolso === '41'; // se usa abajo para guardar los terceros

        // Determinar sustento tributario preferido del proveedor
        $stProv = $db->prepare("SELECT id_sustento_tributario FROM proveedores WHERE id = ? LIMIT 1");
        $stProv->execute([$idProv]);
        $rowProv = $stProv->fetch(PDO::FETCH_ASSOC);
        if (!empty($rowProv['id_sustento_tributario'])) {
            $idSustento = (int)$rowProv['id_sustento_tributario'];
        }
        // Si no tiene el proveedor Y no fue pasado por parámetro (null), fallback a defecto total 1 (01)
        if (!$idSustento) {
            $idSustento = 1;
        }

        $db->beginTransaction();

        try {
            $fechaEmision = $this->formatearFecha((string)$info->fechaEmision);

            // Para NC (04) y ND (05): documento (factura) que modifican, para que
            // el saldo de la factura de compra se ajuste (restar NC / sumar ND) en CxP.
            $docModificado = null;
            $motivoDoc     = null;
            if (in_array($codDoc, ['04', '05'], true)) {
                $docModificado = trim((string)($info->numDocModificado ?? '')) ?: null;
                $motivoDoc     = trim((string)($info->motivo ?? '')) ?: null;
            }

            // Aprobación de compras (checkpoint 'aprobacion_compras'): si la
            // empresa lo exige, la compra nace pendiente también cuando entra
            // por el SRI. El correo NO se manda aquí (esto corre en lote): se
            // acumula y lo envía notificarComprasPendientes() al cerrar.
            // Solo se someten a aprobación los documentos que crean obligación de
            // pago: factura (01) y liquidación de compra (03). Las notas de
            // crédito (04) y débito (05) viven en esta misma tabla pero son
            // ajustes del saldo, y dejarlas pendientes descuadraría la cartera
            // (los cálculos de saldo restan las NC sin mirar su estado).
            $aprobableAprob = in_array($codDoc, ['01', '03'], true);

            // Se usa $total (resuelto arriba según el tipo de documento) y no
            // $info->importeTotal: en una nota de crédito el monto vive en
            // valorModificacion y en una de débito en valorTotal, así que
            // importeTotal daría 0 y ninguna alcanzaría el monto mínimo.
            $requiereAprob = $aprobableAprob
                && !$this->omitirAprobacion
                && $this->comprasService()->getConfigAprobacion($idEmpresa, (float) $total)['requiere'];

            // Rubros de terceros DENTRO del importe total (solo factura, codDoc 01).
            $otrosRubros = $codDoc === '01'
                ? OtrosRubrosTerceros::leer($xml)
                : ['items' => [], 'total' => 0.0];

            // 1. Cabecera
            $idCompra = $this->compraRepo->insertCabecera([
                'id_empresa' => $idEmpresa,
                'id_proveedor' => $idProv,
                'id_usuario' => $idUsuario,
                'estado' => $requiereAprob
                    ? \App\Services\modulos\ComprasService::ESTADO_PENDIENTE
                    : \App\Services\modulos\ComprasService::ESTADO_REGISTRADO,
                'id_sustento_tributario' => $idSustento,
                'tipo_comprobante' => $codDoc,
                'documento_modificado' => $docModificado,
                'motivo' => $motivoDoc,
                'establecimiento_prov' => (string)$it->estab,
                'punto_emision_prov' => (string)$it->ptoEmi,
                'secuencial_prov' => $secuencial,
                'numero_autorizacion' => $claveAcceso,
                'fecha_emision' => $fechaEmision,
                'total_sin_impuestos' => $subtotal,
                'total_descuento' => $descuento,
                'importe_total' => $total,
                'propina' => (float)($info->propina ?? 0),
                // <otrosRubrosTerceros> (tasa de pernoctación, etc.): DENTRO del importe
                // total. Sin esto el IVA del listado salía inflado y el asiento no cuadraba.
                'otros_rubros_terceros' => $otrosRubros['total'],
                'deducible' => $esGastoPersonal ? 'gasto_personal' : 'declaracion_iva',
                'tipo_registro' => 'electronico',
                'autorizacion_desde' => $secuencial,
                'autorizacion_hasta' => $secuencial,
                'fecha_caducidad' => $fechaEmision,
                'tipo_ambiente' => $ambiente,
                // El XML no trae "nuestro" establecimiento (estab/ptoEmi son del PROVEEDOR
                // que emitió el documento); se atribuye al establecimiento activo desde donde
                // se está cargando el documento (mismo criterio que insertarRetencionVenta()).
                'id_establecimiento' => $this->empresaRepo->getPrimerEstablecimientoId($idEmpresa),
            ]);

            // 1.5 Información Adicional
            $camposAdicionales = [];
            if (isset($xml->infoAdicional->campoAdicional)) {
                foreach ($xml->infoAdicional->campoAdicional as $ad) {
                    $nombreAd = (string)$ad['nombre'];
                    $valorAd  = (string)$ad;
                    $camposAdicionales[] = ['nombre' => $nombreAd, 'valor' => $valorAd];
                    $this->compraRepo->insertInfoAdicional([
                        'id_compra' => $idCompra,
                        'nombre' => $nombreAd,
                        'valor' => $valorAd
                    ]);
                }
            }

            // 1.6 Valores recaudados por cuenta de terceros (planillas de luz/agua:
            // contribución bomberos, tasa de basura…). Van en <infoAdicional> porque el
            // SRI no tiene nodo para ellos y NO están dentro del importeTotal, pero sí se
            // pagan junto con la factura. Se guardan aparte para que el saldo por pagar
            // refleje lo que se transfiere de verdad, sin alterar importe_total (que es
            // el valor declarado al SRI y la base del ATS y de la declaración de IVA).
            if ($camposAdicionales !== []) {
                $terceros = RubrosTerceros::total($camposAdicionales);
                if ($terceros > 0) {
                    $this->compraRepo->updateTotalTerceros($idCompra, $terceros);
                }
            }

            // 1.6b Desglose de <otrosRubrosTerceros> (concepto + valor), tal como vino en el
            // XML. La suma ya quedó en la cabecera (otros_rubros_terceros).
            foreach ($otrosRubros['items'] as $rubro) {
                $this->compraRepo->insertOtroRubro($idCompra, $rubro['concepto'], $rubro['total']);
            }

            // 1.7 IVA de cabecera vs. detalle. Hay emisores (BANECUADOR, p. ej.) cuyo
            // XML declara en <totalConImpuestos> un IVA (código 4 = 15%, valor > 0) y en
            // la única línea del detalle pone codigoPorcentaje 0 / tarifa 0 / valor 0.
            // El SRI lo autoriza igual (cuadra importeTotal contra la cabecera), pero el
            // sistema guarda el detalle tal cual y ese IVA desaparece de la Declaración
            // de IVA y del Reporte de Compras, que suman compras_detalle_impuestos.
            // Ver resolverAjusteIvaDetalle(): cuando el caso es inequívoco (una línea,
            // una sola tarifa en cabecera) el detalle se registra con el IVA de la
            // cabecera; si no, se deja una observación en la compra para revisarla.
            $ajusteIva = isset($xml->detalles->detalle)
                ? $this->resolverAjusteIvaDetalle($xml, $info)
                : null;

            // 1.8 Base imponible de IVA de cabecera vs. detalle. Otros emisores
            // (SERVIENTREGA, p. ej.) ponen como base de cada línea el precio ANTES del
            // descuento, aunque el IVA sí lo calculan sobre el subtotal neto: el valor
            // del IVA cuadra con la cabecera, pero la base inflada llegaba a la
            // Declaración de IVA, al ATS y al Reporte de Compras. Ver
            // resolverAjusteBasesIva(). Solo se evalúa si el IVA ya cuadra: si no,
            // manda el ajuste 1.7 (que en modo 'corregir' ya toma la base de cabecera).
            $ajusteBases = ($ajusteIva === null && isset($xml->detalles->detalle))
                ? $this->resolverAjusteBasesIva($xml, $info)
                : null;

            // 2. Detalles
            if (isset($xml->detalles->detalle)) {
                foreach ($xml->detalles->detalle as $d) {
                    $idDetalle = $this->compraRepo->insertDetalle([
                        'id_compra' => $idCompra,
                        'codigo_principal' => self::codigoDetalle($d),
                        'codigo_auxiliar' => self::codigoAuxiliarDetalle($d),
                        'descripcion' => (string)$d->descripcion,
                        'cantidad' => (float)$d->cantidad,
                        'precio_unitario' => (float)$d->precioUnitario,
                        'descuento' => (float)$d->descuento,
                        'precio_total_sin_impuesto' => (float)$d->precioTotalSinImpuesto,
                        'info_adicional' => \App\Helpers\DetalleAdicionalXmlHelper::texto($d)
                    ]);

                    // 3. Impuestos por detalle
                    if (isset($d->impuestos->impuesto)) {
                        $ivaCorregido = false;
                        foreach ($d->impuestos->impuesto as $imp) {
                            $fila = [
                                'id_compra_detalle' => $idDetalle,
                                'codigo_impuesto' => (string)$imp->codigo,
                                'codigo_porcentaje' => (string)$imp->codigoPorcentaje,
                                'tarifa' => (float)$imp->tarifa,
                                'base_imponible' => (float)$imp->baseImponible,
                                'valor' => (float)$imp->valor
                            ];
                            // Caso inequívoco: la única línea de IVA del único detalle
                            // se reemplaza por lo que declara la cabecera.
                            if ($ajusteIva !== null && $ajusteIva['modo'] === 'corregir'
                                && $fila['codigo_impuesto'] === '2' && !$ivaCorregido) {
                                $fila = array_merge($fila, $ajusteIva['impuesto']);
                                $ivaCorregido = true;
                            }
                            // Base inflada (1.8): la línea toma su subtotal neto como base.
                            if ($ajusteBases !== null && $fila['codigo_impuesto'] === '2'
                                && isset($ajusteBases['codigos'][trim($fila['codigo_porcentaje'])])) {
                                $fila['base_imponible'] = self::baseIvaLinea($d);
                            }
                            $this->compraRepo->insertImpuesto($fila);
                        }
                        // El detalle no traía ninguna fila de IVA pero la cabecera sí.
                        if ($ajusteIva !== null && $ajusteIva['modo'] === 'corregir' && !$ivaCorregido) {
                            $this->compraRepo->insertImpuesto(array_merge(
                                ['id_compra_detalle' => $idDetalle, 'codigo_impuesto' => '2'],
                                $ajusteIva['impuesto']
                            ));
                        }
                    } elseif ($ajusteIva !== null && $ajusteIva['modo'] === 'corregir') {
                        $this->compraRepo->insertImpuesto(array_merge(
                            ['id_compra_detalle' => $idDetalle, 'codigo_impuesto' => '2'],
                            $ajusteIva['impuesto']
                        ));
                    }
                }

                if ($ajusteIva !== null) {
                    $this->compraRepo->updateObservaciones($idCompra, $ajusteIva['observacion']);
                } elseif ($ajusteBases !== null) {
                    $this->compraRepo->updateObservaciones($idCompra, $ajusteBases['observacion']);
                }
            } elseif ($codDoc === '05' && isset($xml->motivos->motivo)) {
                // Nota de Débito de compra: a diferencia de una factura, el XML no trae
                // <detalles><detalle> — trae <motivos><motivo> (una línea por razón + valor,
                // sin desglose de impuestos propio) como HERMANO de <infoNotaDebito> a nivel
                // de raíz (NO anidado dentro de infoNotaDebito), y los impuestos van a nivel
                // de CABECERA en <infoNotaDebito><impuestos><impuesto>. Sin este caso,
                // insertarCompra() nunca escribía compras_detalle ni
                // compras_detalle_impuestos para ninguna ND — el total de la cabecera salía
                // bien (viene directo del XML), pero el desglose de IVA/ICE quedaba vacío en
                // el modal y en el Reporte de Compras. Mismo criterio que
                // insertarNotaDebito() del lado de ventas (nota_debito_motivos), adaptado a
                // que aquí no existe una tabla de motivos propia: se crea una línea de
                // compras_detalle por motivo y los impuestos de cabecera (no vienen
                // desglosados por motivo en el XML) se adjuntan a la primera línea, para que
                // el reporte sí pueda sumar el IVA/ICE de este documento.
                $primerDetalle = null;
                foreach ($xml->motivos->motivo as $m) {
                    $valorMotivo = (float)$m->valor;
                    $idDetalle = $this->compraRepo->insertDetalle([
                        'id_compra' => $idCompra,
                        'descripcion' => (string)$m->razon,
                        'cantidad' => 1,
                        'precio_unitario' => $valorMotivo,
                        'descuento' => 0,
                        'precio_total_sin_impuesto' => $valorMotivo
                    ]);
                    if ($primerDetalle === null) {
                        $primerDetalle = $idDetalle;
                    }
                }
                if ($primerDetalle !== null) {
                    // Impuestos de cabecera. NotaDebitoXmlHelper corrige el caso de emisores
                    // que declaran el impuesto con base 0.00 aunque totalSinImpuestos > 0
                    // (la ND salía con las cuatro bases en 0,00 en el ATS y el SRI la
                    // rechazaba) y deja constancia en las observaciones de la compra.
                    $impND = \App\Helpers\NotaDebitoXmlHelper::impuestosCabecera($info);
                    foreach ($impND['impuestos'] as $imp) {
                        $this->compraRepo->insertImpuesto(array_merge(
                            ['id_compra_detalle' => $primerDetalle],
                            $imp
                        ));
                    }
                    if ($impND['observacion'] !== null) {
                        $this->compraRepo->updateObservaciones($idCompra, $impND['observacion']);
                    }
                }
            }

            // 3.5 Total ICE del documento: se recalcula sumando lo que realmente quedó
            // insertado en compras_detalle_impuestos (código 3), en vez de reparsear el
            // XML de nuevo — así queda consistente sin importar el tipo de documento
            // (factura, liquidación, NC o ND) ni cómo se haya armado el detalle arriba.
            $stTotalIce = $db->prepare(
                "SELECT COALESCE(SUM(cdi.valor), 0)
                 FROM compras_detalle_impuestos cdi
                 JOIN compras_detalle cd ON cd.id = cdi.id_compra_detalle
                 WHERE cd.id_compra = ? AND cdi.codigo_impuesto = '3'"
            );
            $stTotalIce->execute([$idCompra]);
            $totalIceDoc = (float) $stTotalIce->fetchColumn();
            if ($totalIceDoc > 0) {
                $db->prepare("UPDATE compras_cabecera SET total_ice = ? WHERE id = ?")
                   ->execute([$totalIceDoc, $idCompra]);
            }

            // 4. Pagos
            if (isset($info->pagos->pago)) {
                foreach ($info->pagos->pago as $p) {
                    $this->compraRepo->insertPago([
                        'id_compra'     => $idCompra,
                        'forma_pago'    => (string)$p->formaPago,
                        'total'         => (float)$p->total,
                        'plazo'         => \App\Helpers\PlazoCredito::acotar((string)($p->plazo ?? 0), (string)($p->unidadTiempo ?? 'dias')),
                        'unidad_tiempo' => $this->normalizarUnidadTiempo($p->unidadTiempo ?? 'Días')
                    ]);
                }
            }

            // 4.5 Factura de Reembolso recibida: guardar el bloque <reembolsos>
            // (proveedores terceros que el emisor pagó a nombre nuestro), sustento ATS 08.
            if ($esReembolso) {
                $this->compraRepo->updateReembolsoTotales($idCompra, [
                    'cod_doc_reembolso'              => '41',
                    'total_comprobantes_reembolso'   => (float) ($info->totalComprobantesReembolso ?? 0),
                    'total_base_imponible_reembolso' => (float) ($info->totalBaseImponibleReembolso ?? 0),
                    'total_impuesto_reembolso'       => (float) ($info->totalImpuestoReembolso ?? 0),
                ]);

                if (isset($xml->reembolsos->reembolsoDetalle)) {
                    foreach ($xml->reembolsos->reembolsoDetalle as $rd) {
                        $baseTotal = 0.0;
                        $impuestoTotal = 0.0;
                        foreach (($rd->detalleImpuestos->detalleImpuesto ?? []) as $di) {
                            $baseTotal     += (float) $di->baseImponibleReembolso;
                            $impuestoTotal += (float) $di->impuestoReembolso;
                        }

                        $idTercero = $this->compraRepo->insertReembolsoTercero([
                            'id_compra'                               => $idCompra,
                            'tipo_identificacion_proveedor_reembolso' => (string) $rd->tipoIdentificacionProveedorReembolso,
                            'identificacion_proveedor_reembolso'      => (string) $rd->identificacionProveedorReembolso,
                            'cod_pais_pago_proveedor_reembolso'       => (string) ($rd->codPaisPagoProveedorReembolso ?? ''),
                            'tipo_proveedor_reembolso'                => (string) $rd->tipoProveedorReembolso,
                            'cod_doc_reembolso'                       => (string) $rd->codDocReembolso,
                            'estab_doc_reembolso'                     => (string) $rd->estabDocReembolso,
                            'pto_emi_doc_reembolso'                   => (string) $rd->ptoEmiDocReembolso,
                            'secuencial_doc_reembolso'                => (string) $rd->secuencialDocReembolso,
                            'fecha_emision_doc_reembolso'             => $this->formatearFecha((string) $rd->fechaEmisionDocReembolso),
                            'numero_autorizacion_doc_reemb'           => (string) $rd->numeroautorizacionDocReemb,
                            'base_imponible_total'                    => $baseTotal,
                            'impuesto_total'                          => $impuestoTotal,
                        ]);

                        foreach (($rd->detalleImpuestos->detalleImpuesto ?? []) as $di) {
                            $this->compraRepo->insertImpuestoReembolsoTercero([
                                'id_compra_tercero' => $idTercero,
                                'codigo_impuesto'   => (string) $di->codigo,
                                'codigo_porcentaje' => (string) $di->codigoPorcentaje,
                                'tarifa'            => (float) $di->tarifa,
                                'base_imponible'    => (float) $di->baseImponibleReembolso,
                                'valor'             => (float) $di->impuestoReembolso,
                            ]);
                        }
                    }
                }
            }

            // 5. Persistir XML original
            $db->prepare("UPDATE compras_cabecera SET detalle_xml = ? WHERE id = ?")
               ->execute([$xmlStr, $idCompra]);

            // 6. Aprobación pendiente: token para el enlace del correo. La
            //    notificación se acumula y sale una sola al cerrar el lote.
            if ($requiereAprob) {
                $token = bin2hex(random_bytes(24));
                $db->prepare("UPDATE compras_cabecera SET token_aprobacion = ? WHERE id = ?")
                   ->execute([$token, $idCompra]);
                $this->comprasPendientes[] = ['id' => $idCompra, 'id_empresa' => $idEmpresa, 'token' => $token];
            }

            // 7. Retención emitida antes de que llegara esta factura: se enlaza ahora.
            $ret = $this->retencionCompraRepo->enlazarRetencionPendienteACompra($idCompra, $idEmpresa, $idUsuario);
            if ($ret !== null) {
                (new LogSistemaService())->registrar(
                    $idUsuario, $idEmpresa,
                    'ENLAZAR_COMPRA', 'retencion_compra_cabecera', (int) $ret['id'],
                    ['id_compra' => null],
                    ['id_compra' => $idCompra, 'num_doc_sustento' => $ret['num_doc_sustento']]
                );
            }

            $this->registrarCarga($idUsuario, $idEmpresa, 'compras_cabecera', $idCompra, [
                'id_compra' => $idCompra,
                'total'     => $total,
            ], $claveAcceso);

            $db->commit();
            return $idCompra;
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
    }

    /**
     * Deja en log_sistema el evento CREAR de un documento que entró por XML (carga
     * manual de XML o descarga automática del SRI). Estos documentos se insertan
     * directo por el repository, sin pasar por el Service de su módulo, así que sin
     * esto no aparecían en /config/log-sistema (no se podía saber cuándo se cargaron).
     * Se llama dentro de la transacción del documento, justo antes del commit.
     */
    private function registrarCarga(int $idUsuario, int $idEmpresa, string $tabla, int $idRegistro, array $datos, string $claveAcceso = ''): void
    {
        $datos['origen'] = 'Documento electrónico (XML / descarga SRI)';
        if ($claveAcceso !== '') {
            $datos['clave_acceso'] = $claveAcceso;
        }
        (new LogSistemaService())->registrar($idUsuario, $idEmpresa, 'CREAR', $tabla, $idRegistro, null, $datos);
    }

    private function getEstablecimientoId(int $idEmpresa, string $cod, ?int $idUsuario = null): ?int
    {
        $db = Database::getConnection();
        $st = $db->prepare("SELECT id FROM empresa_establecimiento WHERE id_empresa = ? AND codigo = ? LIMIT 1");
        $st->execute([$idEmpresa, $cod]);
        $res = $st->fetch();
        if ($res) {
            return (int)$res['id'];
        }

        if ($idUsuario) {
            $stIns = $db->prepare("INSERT INTO empresa_establecimiento (id_empresa, nombre, codigo, direccion, tipo, logo_ruta, leyenda_pdf_titulo, leyenda_pdf_mensaje, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) RETURNING id");
            $stIns->execute([$idEmpresa, "Establecimiento $cod", $cod, '', 'otro', '', '', '', $idUsuario, $idUsuario]);
            return (int)$stIns->fetchColumn();
        }

        return null;
    }

    private function getPuntoEmisionId(int $idEmpresa, string $estab, string $pto, ?int $idUsuario = null): ?int
    {
        $idEst = $this->getEstablecimientoId($idEmpresa, $estab, $idUsuario);
        if (!$idEst) return null;
        
        $db = Database::getConnection();
        $st = $db->prepare("SELECT id FROM empresa_punto_emision WHERE id_establecimiento = ? AND codigo_punto = ? LIMIT 1");
        $st->execute([$idEst, $pto]);
        $res = $st->fetch();
        if ($res) {
            return (int)$res['id'];
        }

        if ($idUsuario) {
            $stIns = $db->prepare("INSERT INTO empresa_punto_emision (id_empresa, id_establecimiento, nombre, codigo_punto, logo_ruta, estado, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?) RETURNING id");
            $stIns->execute([$idEmpresa, $idEst, "Punto $pto", $pto, '', 'activo', $idUsuario, $idUsuario]);
            return (int)$stIns->fetchColumn();
        }

        return null;
    }

    private function getOrCreateProductoId(int $idEmpresa, int $idUsuario, string $codigoPrincipal, string $descripcion, float $precio, string $codigoPorcentaje): int
    {
        $db = Database::getConnection();
        
        // Buscar producto por código principal
        if (!empty($codigoPrincipal)) {
            $st = $db->prepare("SELECT id FROM productos WHERE id_empresa = ? AND (codigo = ? OR codigo_auxiliar = ?) AND eliminado = false LIMIT 1");
            $st->execute([$idEmpresa, $codigoPrincipal, $codigoPrincipal]);
            $res = $st->fetch();
            if ($res) return (int)$res['id'];
        }
        
        // Crear producto básico para que la venta pueda registrarse
        $codigo = !empty($codigoPrincipal) ? $codigoPrincipal : 'SRI-' . substr(md5(uniqid()), 0, 8);
        $nombre = !empty($descripcion) ? $descripcion : 'Producto SRI no mapeado';

        // El SRI admite hasta 300 caracteres en <descripcion>: se capan al largo real
        // de la columna porque PostgreSQL no trunca solo y un valor largo abortaría el
        // registro entero del comprobante (SQLSTATE[22001]).
        $productoRepo = new \App\repositories\modulos\ProductoRepository();
        $nombre = $productoRepo->caparTexto('nombre', $nombre);
        $codigo = $productoRepo->caparTexto('codigo', $codigo);
        
        // La tarifa de IVA del producto se resuelve por el codigoPorcentaje del SRI (0/4/5/6/7/8…),
        // NO por la tarifa numérica: así 0% (0), No objeto (6) y Exento (7) —que comparten tarifa 0—
        // no se colapsan, y nunca se guarda un id inválido en productos.tarifa_iva (FK a tarifa_iva.id).
        $stTar = $db->prepare("SELECT id FROM tarifa_iva WHERE codigo = ? LIMIT 1");
        $stTar->execute([$codigoPorcentaje]);
        $tarifa_iva = (int)($stTar->fetchColumn() ?: 0);
        if ($tarifa_iva === 0) {
            // Fallback a un id válido (código '0' = 0% gravado) si el código no está en el catálogo.
            $stFb = $db->query("SELECT id FROM tarifa_iva WHERE codigo = '0' LIMIT 1");
            $tarifa_iva = (int)($stFb->fetchColumn() ?: 1);
        }

        // Se inserta como servicio para no afectar kardex estrictamente si no se desea, o como bien genérico.
        // Se establecen opciones mínimas
        $sql = "INSERT INTO productos (
                    id_empresa, id_usuario, created_by, codigo, nombre,
                    codigo_auxiliar, codigo_barras,
                    precio_base, tipo_produccion, tarifa_iva, status, inventariable, eliminado, created_at, opciones
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, false, CURRENT_TIMESTAMP, ?) RETURNING id";
        
        $stIns = $db->prepare($sql);
        $stIns->execute([
            $idEmpresa, $idUsuario, $idUsuario, $codigo, $nombre,
            '', '', // codigo_auxiliar, codigo_barras
            $precio, '02', $tarifa_iva, 1, 'false', '{"compra":true,"venta":true}'
        ]);
        
        return (int)$stIns->fetchColumn();
    }

    private function formatearFecha(string $fecha): string
    {
        // SRI usa d/m/Y
        $parts = explode('/', $fecha);
        if (count($parts) === 3) {
            return "{$parts[2]}-{$parts[1]}-{$parts[0]}";
        }
        return $fecha;
    }

    /**
     * Deja una cadena XML lista para SimpleXMLElement: quita el BOM y cualquier
     * espacio o salto de línea anterior a la declaración `<?xml ... ?>`.
     *
     * Hay emisores que escriben el sobre del SRI como
     * `<comprobante>\n<![CDATA[<?xml …`, con un salto de línea entre la etiqueta y
     * el CDATA. Ese salto forma parte del contenido del nodo, así que al desenvolver
     * el comprobante la cadena ya no empieza por `<?xml` y libxml la rechaza con
     * "XML declaration allowed only at the start of the document": el archivo entero
     * se reportaba como ERROR y no se registraba ningún documento.
     */
    private static function limpiarXml(string $xml): string
    {
        // El charlist incluye los tres bytes del BOM UTF-8 (EF BB BF); un XML válido
        // nunca empieza con esos bytes salvo que sean justamente el BOM.
        return trim($xml, "\xEF\xBB\xBF \t\n\r\0\x0B");
    }

    /**
     * Código del ítem de una línea de detalle.
     *
     * El SRI no usa la misma etiqueta en todos los comprobantes: factura y
     * liquidación de compra llevan `codigoPrincipal`/`codigoAuxiliar`, mientras que
     * nota de crédito y guía de remisión llevan `codigoInterno`/`codigoAdicional`.
     * Sin este alias, el código del producto de una NC se perdía al registrarla.
     */
    private static function codigoDetalle(SimpleXMLElement $d): string
    {
        $cod = trim((string) ($d->codigoPrincipal ?? ''));
        return $cod !== '' ? $cod : trim((string) ($d->codigoInterno ?? ''));
    }

    private static function codigoAuxiliarDetalle(SimpleXMLElement $d): string
    {
        $cod = trim((string) ($d->codigoAuxiliar ?? ''));
        return $cod !== '' ? $cod : trim((string) ($d->codigoAdicional ?? ''));
    }

    /**
     * Compara el IVA (código 2) que declara la cabecera del comprobante en
     * <totalConImpuestos> con el que suman las líneas de <detalles>.
     *
     * Devuelve null cuando coinciden (diferencia de hasta un centavo, que es el
     * redondeo normal línea a línea) o cuando la cabecera no trae IVA. Si no
     * coinciden devuelve un ajuste con:
     *  - modo 'corregir' + 'impuesto' (codigo_porcentaje, tarifa, base_imponible,
     *    valor) cuando hay UNA sola línea de detalle y UNA sola fila de IVA en la
     *    cabecera: no hay ambigüedad sobre a qué línea pertenece ese IVA, así que
     *    la línea se registra con lo que declara la cabecera (que es lo que cuadra
     *    con importeTotal y lo que el proveedor cobró).
     *  - modo 'observar' en el resto (varias líneas o varias tarifas): no se puede
     *    repartir el IVA con certeza, el detalle se guarda tal como vino y queda
     *    una observación en la compra para revisarla a mano.
     * En ambos casos trae 'observacion' con el texto que se deja en la cabecera.
     *
     * Caso real que lo motivó: facturas de recaudo de BANECUADOR con cabecera
     * codigoPorcentaje 4 (15%) / IVA 0.08 y detalle codigoPorcentaje 0 / IVA 0.00.
     */
    private function resolverAjusteIvaDetalle(SimpleXMLElement $xml, ?SimpleXMLElement $info): ?array
    {
        if ($info === null || !isset($info->totalConImpuestos->totalImpuesto)) {
            return null;
        }

        $cabecera = [];
        foreach ($info->totalConImpuestos->totalImpuesto as $t) {
            if ((string) $t->codigo !== '2') {
                continue;
            }
            $cabecera[] = [
                'codigo_porcentaje' => trim((string) $t->codigoPorcentaje),
                'base'              => (float) $t->baseImponible,
                'valor'             => (float) $t->valor,
            ];
        }
        if ($cabecera === []) {
            return null;
        }
        $ivaCab = round(array_sum(array_column($cabecera, 'valor')), 2);

        $ivaDet = 0.0;
        $nDet   = 0;
        foreach ($xml->detalles->detalle as $d) {
            $nDet++;
            if (!isset($d->impuestos->impuesto)) {
                continue;
            }
            foreach ($d->impuestos->impuesto as $imp) {
                if ((string) $imp->codigo === '2') {
                    $ivaDet += (float) $imp->valor;
                }
            }
        }
        $ivaDet = round($ivaDet, 2);

        if (abs($ivaCab - $ivaDet) <= 0.01) {
            return null;
        }

        $obs = sprintf(
            'XML del SRI inconsistente: la cabecera declara IVA %s y el detalle suma IVA %s.',
            number_format($ivaCab, 2, '.', ''),
            number_format($ivaDet, 2, '.', '')
        );

        if ($nDet === 1 && count($cabecera) === 1) {
            $c      = $cabecera[0];
            $tarifa = SriIvaHelper::porcentajeDesdeCodigo($c['codigo_porcentaje']);
            if ($tarifa === null) {
                $tarifa = $c['base'] > 0 ? round($c['valor'] / $c['base'] * 100, 2) : 0.0;
            }
            return [
                'modo'     => 'corregir',
                'impuesto' => [
                    'codigo_porcentaje' => $c['codigo_porcentaje'],
                    'tarifa'            => $tarifa,
                    'base_imponible'    => $c['base'],
                    'valor'             => $c['valor'],
                ],
                'observacion' => $obs . sprintf(
                    ' La línea se registró con el IVA de la cabecera (%s%%, base %s, IVA %s), que es el que cuadra con el total del comprobante.',
                    number_format($tarifa, 2, '.', ''),
                    number_format($c['base'], 2, '.', ''),
                    number_format($c['valor'], 2, '.', '')
                ),
            ];
        }

        return [
            'modo'        => 'observar',
            'observacion' => $obs . ' El detalle se registró tal como vino en el XML; revise la tarifa de IVA de cada línea antes de declarar.',
        ];
    }

    /**
     * Base imponible de IVA de una línea de detalle: su subtotal sin impuestos más el
     * ICE de la propia línea (el ICE forma parte de la base del IVA). Es el mismo
     * cálculo que hace el modal de Compras al guardar (neto + ICE).
     */
    private static function baseIvaLinea(SimpleXMLElement $d): float
    {
        $base = (float) $d->precioTotalSinImpuesto;
        if (isset($d->impuestos->impuesto)) {
            foreach ($d->impuestos->impuesto as $imp) {
                if ((string) $imp->codigo === '3') {
                    $base += (float) $imp->valor;
                }
            }
        }
        return round($base, 2);
    }

    /**
     * Compara, por tarifa (codigoPorcentaje), la base imponible de IVA que declara la
     * cabecera en <totalConImpuestos> con la que suman las líneas de <detalles>.
     *
     * Devuelve null cuando no hay nada que corregir. Si en una tarifa la base de las
     * líneas no cuadra con la cabecera (más de un centavo) pero la suma de sus
     * subtotales netos (baseIvaLinea) sí cuadra, esa tarifa va en 'codigos' para que
     * cada línea se registre con su subtotal neto como base, junto con la
     * 'observacion' que se deja en la compra. Si tampoco cuadra el subtotal, la tarifa
     * no se toca: no hay una base cierta con qué reemplazarla.
     *
     * Caso real que lo motivó: nota de crédito de SERVIENTREGA con una línea de precio
     * 5.20, descuento 0.26 y subtotal 4.94 cuyo impuesto declara base 5.20 (el precio
     * antes del descuento) e IVA 0.74 (15% de 4.94); la cabecera declara base 4.94.
     */
    private function resolverAjusteBasesIva(SimpleXMLElement $xml, ?SimpleXMLElement $info): ?array
    {
        if ($info === null || !isset($info->totalConImpuestos->totalImpuesto)) {
            return null;
        }

        $cabecera = [];
        foreach ($info->totalConImpuestos->totalImpuesto as $t) {
            if ((string) $t->codigo === '2') {
                $cp = trim((string) $t->codigoPorcentaje);
                $cabecera[$cp] = ($cabecera[$cp] ?? 0.0) + (float) $t->baseImponible;
            }
        }
        if ($cabecera === []) {
            return null;
        }

        $bases = [];
        $netos = [];
        foreach ($xml->detalles->detalle as $d) {
            if (!isset($d->impuestos->impuesto)) {
                continue;
            }
            foreach ($d->impuestos->impuesto as $imp) {
                if ((string) $imp->codigo !== '2') {
                    continue;
                }
                $cp = trim((string) $imp->codigoPorcentaje);
                $bases[$cp] = ($bases[$cp] ?? 0.0) + (float) $imp->baseImponible;
                $netos[$cp] = ($netos[$cp] ?? 0.0) + self::baseIvaLinea($d);
            }
        }

        $codigos = [];
        $baseDet = 0.0;
        $baseCab = 0.0;
        foreach ($bases as $cp => $base) {
            if (!isset($cabecera[$cp])) {
                continue;
            }
            $cab = round($cabecera[$cp], 2);
            if (abs(round($base, 2) - $cab) <= 0.01 || abs(round($netos[$cp], 2) - $cab) > 0.01) {
                continue;
            }
            $codigos[$cp] = true;
            $baseDet += $base;
            $baseCab += $cab;
        }
        if ($codigos === []) {
            return null;
        }

        return [
            'codigos'     => $codigos,
            'observacion' => sprintf(
                'XML del SRI inconsistente: la base imponible de IVA del detalle suma %s y la cabecera declara %s. Cada línea se registró con su subtotal sin impuestos como base, que es el que cuadra con la cabecera.',
                number_format($baseDet, 2, '.', ''),
                number_format($baseCab, 2, '.', '')
            ),
        ];
    }

    private function handleLiquidacion(SimpleXMLElement $xml, int $idEmpresa, int $idUsuario, bool $esEmitida, string $ambiente, bool $esGastoPersonal = false): array
    {
        $it = $xml->infoTributaria;
        $info = $xml->infoLiquidacionCompra;
        $claveAcceso = (string) $it->claveAcceso;

        if ($esEmitida) {
            if ($this->existeEnTabla('liquidaciones_cabecera', 'clave_acceso', $claveAcceso, $idEmpresa, false, $ambiente)) {
                return ['ok' => true, 'mensaje' => "Liquidación ya registrada", 'existe' => true];
            }
            $idProv = $this->getOrCreateProveedor($info->identificacionProveedor, $info->razonSocialProveedor, $info->direccionProveedor, $idEmpresa, $idUsuario, $info->tipoIdentificacionProveedor, (string)($it->nombreComercial ?? ''));

            $idLiq = $this->insertarLiquidacion($xml, $idEmpresa, $idProv, $idUsuario, $ambiente);
            return ['ok' => true, 'mensaje' => "Liquidación registrada (ID: $idLiq)", 'id' => $idLiq, 'existe' => false];
        } else {
            if ($this->existeEnTabla('compras_cabecera', 'numero_autorizacion', $claveAcceso, $idEmpresa, false, $ambiente)) {
                return ['ok' => true, 'mensaje' => "Compra ya registrada", 'existe' => true];
            }
            $idProv = $this->getOrCreateProveedor($it->ruc, $it->razonSocial, $it->dirMatriz, $idEmpresa, $idUsuario, null, (string)($it->nombreComercial ?? ''));
            $idCompra = $this->insertarCompra($xml, $idEmpresa, $idProv, $idUsuario, $ambiente, $esGastoPersonal);
            
            $msgRet = "";
            if ($idCompra > 0) {
                $msgRet = " | " . $this->generarRetencionAutomatica($idCompra, $idProv, $idEmpresa, $idUsuario, $xml, $esGastoPersonal);
            }

            $msg = $esGastoPersonal ? "Gasto Personal (Liquidación) registrado con éxito." : "Compra (Liquidación recibida) registrada con éxito.";
            return ['ok' => true, 'mensaje' => $msg . $msgRet, 'id' => $idCompra, 'existe' => false];
        }
    }

    private function insertarLiquidacion(SimpleXMLElement $xml, int $idEmpresa, int $idProv, int $idUsuario, string $ambiente): int
    {
        $it     = $xml->infoTributaria;
        $info   = $xml->infoLiquidacionCompra;
        $xmlStr = ($this->xmlOriginal ?? $xml->asXML());
        
        $db = Database::getConnection();
        $db->beginTransaction();

        try {
            $idLiq = $this->liquidacionRepo->insertCabecera([
                'id_empresa' => $idEmpresa,
                'id_establecimiento' => $this->getEstablecimientoId($idEmpresa, (string)$it->estab, $idUsuario),
                'id_punto_emision' => $this->getPuntoEmisionId($idEmpresa, (string)$it->estab, (string)$it->ptoEmi, $idUsuario),
                'id_proveedor' => $idProv,
                'id_usuario' => $idUsuario,
                'fecha_emision' => $this->formatearFecha((string)$info->fechaEmision),
                'establecimiento' => (string)$it->estab,
                'punto_emision' => (string)$it->ptoEmi,
                'secuencial' => (string)$it->secuencial,
                'total_sin_impuestos' => (float)$info->totalSinImpuestos,
                'total_descuento' => (float)$info->totalDescuento,
                'importe_total' => (float)$info->importeTotal,
                'estado' => 'autorizado',
                'tipo_registro' => 'electronico',
                'clave_acceso' => (string)$it->claveAcceso,
                'tipo_ambiente' => $ambiente
            ]);

            // 1.5 Información Adicional
            if (isset($xml->infoAdicional->campoAdicional)) {
                foreach ($xml->infoAdicional->campoAdicional as $ad) {
                    $this->liquidacionRepo->insertInfoAdicional([
                        'id_cabecera' => $idLiq,
                        'nombre' => (string)$ad['nombre'],
                        'valor' => (string)$ad
                    ]);
                }
            }

            if (isset($xml->detalles->detalle)) {
                foreach ($xml->detalles->detalle as $d) {
                    $idDetalle = $this->liquidacionRepo->insertDetalle([
                        'id_cabecera' => $idLiq,
                        'codigo_principal' => (string)$d->codigoPrincipal,
                        'codigo_auxiliar' => (string)$d->codigoAuxiliar,
                        'descripcion' => (string)$d->descripcion,
                        'cantidad' => (float)$d->cantidad,
                        'precio_unitario' => (float)$d->precioUnitario,
                        'descuento' => (float)$d->descuento,
                        'precio_total_sin_impuesto' => (float)$d->precioTotalSinImpuesto,
                        // Adicional del ítem (<detallesAdicionales>), igual que la venta y la compra.
                        'info_adicional' => \App\Helpers\DetalleAdicionalXmlHelper::texto($d)
                    ]);

                    if (isset($d->impuestos->impuesto)) {
                        foreach ($d->impuestos->impuesto as $imp) {
                            $this->liquidacionRepo->insertImpuesto([
                                'id_detalle' => $idDetalle,
                                'codigo_impuesto' => (string)$imp->codigo,
                                'codigo_porcentaje' => (string)$imp->codigoPorcentaje,
                                'tarifa' => (float)$imp->tarifa,
                                'base_imponible' => (float)$imp->baseImponible,
                                'valor' => (float)$imp->valor
                            ]);
                        }
                    }
                }
            }

            if (isset($info->pagos->pago)) {
                foreach ($info->pagos->pago as $p) {
                    $this->liquidacionRepo->insertPago([
                        'id_cabecera' => $idLiq,
                        'forma_pago' => (string)$p->formaPago,
                        'total' => (float)$p->total,
                        'plazo' => (int)($p->plazo ?? 0),
                        'unidad_tiempo' => $this->normalizarUnidadTiempo($p->unidadTiempo ?? 'Días')
                    ]);
                }
            }

            // Clave de acceso + XML en liquidaciones_cabecera
            $db->prepare("UPDATE liquidaciones_cabecera SET clave_acceso = ?, detalle_xml = ? WHERE id = ?")
               ->execute([(string)$it->claveAcceso, $xmlStr, $idLiq]);
            $this->guardarAutorizacionEmitido($this->liquidacionRepo, $idLiq, $idEmpresa, (string)$it->claveAcceso);

            $this->registrarCarga($idUsuario, $idEmpresa, 'liquidaciones_cabecera', $idLiq,
                ['id_liquidacion' => $idLiq], (string) $xml->infoTributaria->claveAcceso);

            $db->commit();
            return $idLiq;
        } catch (Exception $e) {
            $db->rollBack();
            throw $e;
        }
    }

    private function handleNotaCredito(SimpleXMLElement $xml, int $idEmpresa, int $idUsuario, bool $esEmitida, string $ambiente, bool $esGastoPersonal = false): array
    {
        $it = $xml->infoTributaria;
        $info = $xml->infoNotaCredito;
        $claveAcceso = (string) $it->claveAcceso;

        if ($esEmitida) {
            if ($this->existeEnTabla('notas_credito_cabecera', 'clave_acceso', $claveAcceso, $idEmpresa, false, $ambiente)) {
                return ['ok' => true, 'mensaje' => "Nota de Crédito ya registrada", 'existe' => true];
            }
            $idCliente = $this->getOrCreateCliente($info->identificacionComprador, $info->razonSocialComprador, $info->direccionComprador, $idEmpresa, $idUsuario, $info->tipoIdentificacionComprador);

            $idNC = $this->insertarNotaCredito($xml, $idEmpresa, $idCliente, $idUsuario, $ambiente);
            return ['ok' => true, 'mensaje' => "Nota de Crédito (Venta) registrada (ID: $idNC)", 'id' => $idNC, 'existe' => false];
        } else {
            if ($this->existeEnTabla('compras_cabecera', 'numero_autorizacion', $claveAcceso, $idEmpresa, false, $ambiente)) {
                return ['ok' => true, 'mensaje' => "NC Compra ya registrada", 'existe' => true];
            }
            $idProv = $this->getOrCreateProveedor($it->ruc, $it->razonSocial, $it->dirMatriz, $idEmpresa, $idUsuario, null, (string)($it->nombreComercial ?? ''));
            $idCompra = $this->insertarCompraNC($xml, $idEmpresa, $idProv, $idUsuario, $ambiente, $esGastoPersonal);
            $msg = $esGastoPersonal ? "Gasto Personal (NC) registrado (ID: $idCompra)" : "NC Compra registrada como Compra (ID: $idCompra)";
            return ['ok' => true, 'mensaje' => $msg, 'id' => $idCompra, 'existe' => false];
        }
    }

    private function handleNotaDebito(SimpleXMLElement $xml, int $idEmpresa, int $idUsuario, bool $esEmitida, string $ambiente, bool $esGastoPersonal = false): array
    {
        $it = $xml->infoTributaria;
        $info = $xml->infoNotaDebito;
        $claveAcceso = (string) $it->claveAcceso;

        if ($esEmitida) {
            if ($this->existeEnTabla('nota_debito_cabecera', 'clave_acceso', $claveAcceso, $idEmpresa, false, $ambiente)) {
                return ['ok' => true, 'mensaje' => "Nota de Débito ya registrada", 'existe' => true];
            }
            $idCliente = $this->getOrCreateCliente($info->identificacionComprador, $info->razonSocialComprador, $info->direccionComprador, $idEmpresa, $idUsuario, $info->tipoIdentificacionComprador);
            $idND = $this->insertarNotaDebito($xml, $idEmpresa, $idCliente, $idUsuario, $ambiente);
            return ['ok' => true, 'mensaje' => "Nota de Débito (Venta) registrada (ID: $idND)", 'id' => $idND, 'existe' => false];
        } else {
            if ($this->existeEnTabla('compras_cabecera', 'numero_autorizacion', $claveAcceso, $idEmpresa, false, $ambiente)) {
                return ['ok' => true, 'mensaje' => "ND Compra ya registrada", 'existe' => true];
            }
            $idProv = $this->getOrCreateProveedor($it->ruc, $it->razonSocial, $it->dirMatriz, $idEmpresa, $idUsuario, null, (string)($it->nombreComercial ?? ''));
            $idCompra = $this->insertarCompraND($xml, $idEmpresa, $idProv, $idUsuario, $ambiente, $esGastoPersonal);
            $msg = $esGastoPersonal ? "Gasto Personal (ND) registrado (ID: $idCompra)" : "ND Compra registrada como Compra (ID: $idCompra)";
            return ['ok' => true, 'mensaje' => $msg, 'id' => $idCompra, 'existe' => false];
        }
    }

    private function handleRetencion(SimpleXMLElement $xml, int $idEmpresa, int $idUsuario, bool $esEmitida, string $ambiente): array
    {
        $it = $xml->infoTributaria;
        // El comprobante de retención del SRI (v1.0.0 y v2.0.0) usa <infoCompRetencion>;
        // <infoRetencion> se deja por compatibilidad. Leyendo solo infoRetencion, el sujeto
        // retenido llegaba vacío: proveedor sin nombre ni identificación y sin enlace a la compra.
        $info = isset($xml->infoRetencion) ? $xml->infoRetencion : $xml->infoCompRetencion;
        $claveAcceso = (string) $it->claveAcceso;

        if ($esEmitida) {
            // RETENCIÓN EMITIDA POR NOSOTROS (Retención en Compras)
            if ($this->existeEnTabla('retencion_compra_cabecera', 'clave_acceso', $claveAcceso, $idEmpresa, false, $ambiente)) {
                return ['ok' => true, 'mensaje' => "Retención de Compra ya registrada", 'existe' => true];
            }
            
            // Buscar proveedor (sujeto retenido). dirEstablecimiento y nombreComercial del XML
            // son los de la propia empresa (emisora), no del proveedor: no se usan aquí.
            if (trim((string)$info->identificacionSujetoRetenido) === '') {
                throw new Exception('El XML de la retención no trae la identificación del sujeto retenido.');
            }
            $idProv = $this->getOrCreateProveedor(
                $info->identificacionSujetoRetenido,
                $info->razonSocialSujetoRetenido,
                '',
                $idEmpresa,
                $idUsuario,
                $info->tipoIdentificacionSujetoRetenido,
                ''
            );
            
            $idRet = $this->insertarRetencionCompra($xml, $idEmpresa, $idProv, $idUsuario, $ambiente);
            return ['ok' => true, 'mensaje' => "Retención de Compra (emitida) registrada con éxito.", 'id' => $idRet, 'existe' => false];
        } else {
            // RETENCIÓN EMITIDA A NOSOTROS (Retención en Ventas)
            if ($this->existeEnTabla('retencion_venta_cabecera', 'clave_acceso', $claveAcceso, $idEmpresa, false, $ambiente)) {
                return ['ok' => true, 'mensaje' => "Retención de Venta ya registrada", 'existe' => true];
            }
            
            // Buscar cliente
            $idCliente = $this->getOrCreateCliente($it->ruc, $it->razonSocial, $it->dirMatriz, $idEmpresa, $idUsuario);
            
            $idRet = $this->insertarRetencionVenta($xml, $idEmpresa, $idCliente, $idUsuario, $ambiente);
            return ['ok' => true, 'mensaje' => "Retención de Venta (recibida) registrada con éxito.", 'id' => $idRet, 'existe' => false];
        }
    }

    private function insertarNotaCredito(SimpleXMLElement $xml, int $idEmpresa, int $idCliente, int $idUsuario, string $ambiente): int
    {
        $it     = $xml->infoTributaria;
        $info   = $xml->infoNotaCredito;
        $db     = Database::getConnection();
        $xmlStr = ($this->xmlOriginal ?? $xml->asXML());
        $db->beginTransaction();
        try {
            $idNC = $this->ncRepo->insertCabecera([
                'id_empresa' => $idEmpresa,
                'id_establecimiento' => $this->getEstablecimientoId($idEmpresa, (string)$it->estab, $idUsuario),
                'id_punto_emision' => $this->getPuntoEmisionId($idEmpresa, (string)$it->estab, (string)$it->ptoEmi, $idUsuario),
                'id_cliente' => $idCliente,
                'id_usuario' => $idUsuario,
                'fecha_emision' => $this->formatearFecha((string)$info->fechaEmision),
                'establecimiento' => (string)$it->estab,
                'punto_emision' => (string)$it->ptoEmi,
                'secuencial' => (string)$it->secuencial,
                'clave_acceso' => (string)$it->claveAcceso,
                'total_sin_impuestos' => (float)$info->totalSinImpuestos,
                'total_descuento' => (float)($info->totalDescuento ?? 0),
                'importe_total' => (float)$info->valorModificacion,
                'cod_doc_modificado' => trim((string)$info->codDocModificado) ?: '01',
                'num_doc_modificado' => (string)$info->numDocModificado,
                'fecha_emision_docs_sustento' => $this->formatearFecha((string)$info->fechaEmisionDocSustento),
                'motivo' => (string)$info->motivo,
                'estado' => 'autorizado',
                'tipo_registro' => 'electronico',
                'tipo_ambiente' => $ambiente
            ]);

            // Información adicional de la nota (igual que la venta).
            if (isset($xml->infoAdicional->campoAdicional)) {
                foreach ($xml->infoAdicional->campoAdicional as $ad) {
                    $this->ncRepo->insertInfoAdicional([
                        'id_nota_credito' => $idNC,
                        'nombre' => (string)$ad['nombre'],
                        'valor' => (string)$ad
                    ]);
                }
            }

            // Líneas de la factura que modifica (si está en el sistema), para ligar cada ítem de
            // la nota a su línea, como hace el módulo de Notas de Crédito (id_venta_detalle).
            $lineasFactura = $this->lineasFacturaModificada($idEmpresa, (string)$info->codDocModificado, (string)$info->numDocModificado);

            if (isset($xml->detalles->detalle)) {
                foreach ($xml->detalles->detalle as $d) {
                    $codigo = self::codigoDetalle($d);
                    $idProducto = $this->getOrCreateProductoId($idEmpresa, $idUsuario, $codigo, (string)$d->descripcion, (float)$d->precioUnitario,
                        isset($d->impuestos->impuesto) ? (string)$d->impuestos->impuesto[0]->codigoPorcentaje : '0');
                    $idDet = $this->ncRepo->insertDetalle([
                        'id_nota_credito' => $idNC,
                        'id_producto' => $idProducto,
                        'id_venta_detalle' => $this->tomarLineaFactura($lineasFactura, $idProducto),
                        'descripcion' => (string)$d->descripcion,
                        'cantidad' => (float)$d->cantidad,
                        'precio_unitario' => (float)$d->precioUnitario,
                        'descuento' => (float)$d->descuento,
                        'precio_total_sin_impuesto' => (float)$d->precioTotalSinImpuesto,
                        'codigo_principal' => $codigo,
                        'codigo_auxiliar' => self::codigoAuxiliarDetalle($d)
                    ]);
                    if (isset($d->impuestos->impuesto)) {
                        foreach ($d->impuestos->impuesto as $imp) {
                            $this->ncRepo->insertImpuesto([
                                'id_nota_credito_detalle' => $idDet,
                                'codigo_impuesto' => (string)$imp->codigo,
                                'codigo_porcentaje' => (string)$imp->codigoPorcentaje,
                                'tarifa' => (float)$imp->tarifa,
                                'base_imponible' => (float)$imp->baseImponible,
                                'valor' => (float)$imp->valor
                            ]);
                        }
                    }
                }
            }

            // Persistir XML original
            $db->prepare("UPDATE notas_credito_cabecera SET detalle_xml = ? WHERE id = ?")
               ->execute([$xmlStr, $idNC]);
            $this->guardarAutorizacionEmitido($this->ncRepo, $idNC, $idEmpresa, (string)$it->claveAcceso);

            $this->registrarCarga($idUsuario, $idEmpresa, 'notas_credito_cabecera', $idNC,
                ['id_nota_credito' => $idNC], (string) $xml->infoTributaria->claveAcceso);

            $db->commit();
            return $idNC;
        } catch (Exception $e) { $db->rollBack(); throw $e; }
    }

    private function insertarNotaDebito(SimpleXMLElement $xml, int $idEmpresa, int $idCliente, int $idUsuario, string $ambiente): int
    {
        $it     = $xml->infoTributaria;
        $info   = $xml->infoNotaDebito;
        $db     = Database::getConnection();
        $xmlStr = ($this->xmlOriginal ?? $xml->asXML());
        $db->beginTransaction();
        try {
            $idND = $this->ndRepo->insertCabecera([
                'id_empresa' => $idEmpresa,
                'id_establecimiento' => $this->getEstablecimientoId($idEmpresa, (string)$it->estab, $idUsuario),
                'id_punto_emision' => $this->getPuntoEmisionId($idEmpresa, (string)$it->estab, (string)$it->ptoEmi, $idUsuario),
                'id_cliente' => $idCliente,
                'id_usuario' => $idUsuario,
                'fecha_emision' => $this->formatearFecha((string)$info->fechaEmision),
                'establecimiento' => (string)$it->estab,
                'punto_emision' => (string)$it->ptoEmi,
                'secuencial' => (string)$it->secuencial,
                'clave_acceso' => (string)$it->claveAcceso,
                'total_sin_impuestos' => (float)$info->totalSinImpuestos,
                'importe_total' => (float)$info->valorTotal,
                'num_doc_modificado' => (string)$info->numDocModificado,
                'fecha_emision_docs_sustento' => $this->formatearFecha((string)$info->fechaEmisionDocSustento),
                'estado' => 'autorizado',
                'tipo_registro' => 'electronico',
                'tipo_ambiente' => $ambiente
            ]);

            if (isset($xml->motivos->motivo)) {
                foreach ($xml->motivos->motivo as $m) {
                    $this->ndRepo->insertMotivo(['id_nota_debito' => $idND, 'razon' => (string)$m->razon, 'valor' => (float)$m->valor]);
                }
            }
            if (isset($info->impuestos->impuesto)) {
                foreach ($info->impuestos->impuesto as $imp) {
                    $this->ndRepo->insertImpuesto([
                        'id_nota_debito' => $idND, 'codigo_impuesto' => (string)$imp->codigo, 'codigo_porcentaje' => (string)$imp->codigoPorcentaje,
                        'tarifa' => (float)$imp->tarifa, 'base_imponible' => (float)$imp->baseImponible, 'valor' => (float)$imp->valor
                    ]);
                }
            }
            if (isset($info->pagos->pago)) {
                foreach ($info->pagos->pago as $p) {
                    $this->ndRepo->insertPago([
                        'id_nota_debito' => $idND, 'forma_pago' => (string)$p->formaPago, 'total' => (float)$p->total,
                        'plazo' => (int)($p->plazo ?? 0), 'unidad_tiempo' => $this->normalizarUnidadTiempo($p->unidadTiempo ?? 'Días')
                    ]);
                }
            }

            // Persistir XML original (nota_debito_cabecera no estaba en la lista del usuario
            // pero se guarda igual para consistencia)
            $db->prepare("UPDATE nota_debito_cabecera SET detalle_xml = ? WHERE id = ?")
               ->execute([$xmlStr, $idND]);
            $this->guardarAutorizacionEmitido($this->ndRepo, $idND, $idEmpresa, (string)$it->claveAcceso);

            $this->registrarCarga($idUsuario, $idEmpresa, 'nota_debito_cabecera', $idND,
                ['id_nota_debito' => $idND], (string) $xml->infoTributaria->claveAcceso);

            $db->commit();
            return $idND;
        } catch (Exception $e) { $db->rollBack(); throw $e; }
    }

    /**
     * Normaliza un número de documento de sustento al formato canónico NNN-NNN-NNNNNNNNN.
     * Acepta tanto el formato con guiones (retención v1.0) como los 15 dígitos sin separadores
     * (v2.0), de modo que la auto-retención (que se guarda con guiones) y la retención electrónica
     * descargada del SRI coincidan en la verificación de unicidad y NO se dupliquen.
     */
    private function formatearNumDocSustento(string $raw): string
    {
        $raw = trim($raw);
        $partes = explode('-', $raw);
        if (count($partes) === 3) {
            return str_pad($partes[0], 3, '0', STR_PAD_LEFT)
                 . '-' . str_pad($partes[1], 3, '0', STR_PAD_LEFT)
                 . '-' . str_pad($partes[2], 9, '0', STR_PAD_LEFT);
        }
        $soloDigitos = preg_replace('/\D/', '', $raw);
        if (strlen($soloDigitos) === 15) {
            return substr($soloDigitos, 0, 3) . '-' . substr($soloDigitos, 3, 3) . '-' . substr($soloDigitos, 6, 9);
        }
        return $raw;
    }

    private function insertarRetencionCompra(SimpleXMLElement $xml, int $idEmpresa, int $idProv, int $idUsuario, string $ambiente): int
    {
        $it = $xml->infoTributaria;
        $info = isset($xml->infoRetencion) ? $xml->infoRetencion : $xml->infoCompRetencion;

        $fechaEmision = $this->formatearFecha((string)$info->fechaEmision);

        // Intentar vincular con una compra existente por número de documento de sustento
        $idCompra = null;
        $idLiquidacion = null;
        $tipoDocSustento = null;
        $numDocSustento = null;
        $fechaSustento = null;

        // Documento de sustento: soporta v1.0 (impuestos/impuesto) y v2.0 (docsSustento/docSustento).
        // Se normaliza a NNN-NNN-NNNNNNNNN para que coincida con la auto-retención (que ya usa ese
        // formato) en la verificación de unicidad y no se genere una retención duplicada.
        $rawNumSustento = null;
        if (isset($xml->impuestos->impuesto)) {
            foreach ($xml->impuestos->impuesto as $imp) {
                if (isset($imp->numDocSustento)) {
                    $rawNumSustento  = (string)$imp->numDocSustento;
                    $tipoDocSustento = (string)$imp->codDocSustento;
                    $fechaSustento   = $this->formatearFecha((string)$imp->fechaEmisionDocSustento);
                    break;
                }
            }
        }
        if ($rawNumSustento === null && isset($xml->docsSustento->docSustento)) {
            foreach ($xml->docsSustento->docSustento as $doc) {
                if (isset($doc->numDocSustento)) {
                    $rawNumSustento  = (string)$doc->numDocSustento;
                    $tipoDocSustento = (string)$doc->codDocSustento;
                    $fechaSustento   = $this->formatearFecha((string)$doc->fechaEmisionDocSustento);
                    break;
                }
            }
        }
        $numDocSustento = $rawNumSustento !== null ? $this->formatearNumDocSustento($rawNumSustento) : null;

        // Vincular con la compra/liquidación por el número de sustento ya normalizado (con guiones).
        if ($numDocSustento !== null) {
            $db = Database::getConnection();
            if ($tipoDocSustento === '01') {
                $st = $db->prepare("SELECT id FROM compras_cabecera WHERE id_empresa = ? AND id_proveedor = ? AND (establecimiento_prov || '-' || punto_emision_prov || '-' || secuencial_prov) = ? AND eliminado = false LIMIT 1");
                $st->execute([$idEmpresa, $idProv, $numDocSustento]);
                $idCompra = $st->fetchColumn() ?: null;
            } elseif ($tipoDocSustento === '03') {
                $st = $db->prepare("SELECT id FROM liquidaciones_cabecera WHERE id_empresa = ? AND id_proveedor = ? AND (establecimiento || '-' || punto_emision || '-' || secuencial) = ? AND eliminado = false LIMIT 1");
                $st->execute([$idEmpresa, $idProv, $numDocSustento]);
                $idLiquidacion = $st->fetchColumn() ?: null;
            }
        }

        // 1. Extraer líneas de retención (Soporta v1.0 y v2.0)
        $lineas = [];

        // Versión 1.0.0 (impuestos/impuesto)
        if (isset($xml->impuestos->impuesto)) {
            foreach ($xml->impuestos->impuesto as $imp) {
                $codigoRet = trim((string)$imp->codigoRetencion);
                $impuesto  = self::impuestoRetencion((string)$imp->codigo);
                $sri = $this->resolverConceptoRetencion($codigoRet, $impuesto, (float)$imp->porcentajeRetener, $fechaEmision);

                $lineas[] = [
                    'codigo_impuesto' => $impuesto,
                    'id_retencion_sri' => $sri['id'],
                    'concepto' => $sri['concepto'],
                    'codigo_retencion' => $codigoRet,
                    'base_imponible' => (float)$imp->baseImponible,
                    'porcentaje_retener' => (float)$imp->porcentajeRetener,
                    'valor_retenido' => (float)$imp->valorRetenido,
                    // <codDocSustento> es opcional en el esquema 1.0.0: la linea se guarda tal
                    // como viene; si no lo trae se usa el de la cabecera (que tambien sale del
                    // XML) y, si tampoco, queda vacio.
                    'cod_doc_sustento' => trim((string)$imp->codDocSustento) !== ''
                        ? trim((string)$imp->codDocSustento)
                        : $tipoDocSustento,
                    // `??` sobre SimpleXML no sirve de respaldo: un hijo ausente es un
                    // elemento vacio, no null. Se compara el texto. Los datos se guardan
                    // tal como vienen en el XML: si la linea no los trae, se usa el de la
                    // cabecera (que tambien sale del XML) y, si tampoco, quedan vacios.
                    'num_doc_sustento' => trim((string)$imp->numDocSustento) !== ''
                        ? $this->formatearNumDocSustento((string)$imp->numDocSustento)
                        : $numDocSustento,
                    'fecha_emision_doc_sustento' => trim((string)$imp->fechaEmisionDocSustento) !== ''
                        ? $this->formatearFecha(trim((string)$imp->fechaEmisionDocSustento))
                        : $fechaSustento
                ];
            }
        }

        // Versión 2.0.0 (docsSustento/docSustento/retenciones/retencion)
        if (isset($xml->docsSustento->docSustento)) {
            foreach ($xml->docsSustento->docSustento as $doc) {
                $codSustento = trim((string)$doc->codDocSustento) !== ''
                    ? trim((string)$doc->codDocSustento)
                    : $tipoDocSustento;
                $numSustento = $this->formatearNumDocSustento((string)$doc->numDocSustento);
                $fecSustento = trim((string)$doc->fechaEmisionDocSustento) !== ''
                    ? $this->formatearFecha(trim((string)$doc->fechaEmisionDocSustento))
                    : $fechaSustento;

                if (isset($doc->retenciones->retencion)) {
                    foreach ($doc->retenciones->retencion as $ret) {
                        $codigoRet = trim((string)$ret->codigoRetencion);
                        $impuesto  = self::impuestoRetencion((string)$ret->codigo);
                        $sri = $this->resolverConceptoRetencion($codigoRet, $impuesto, (float)$ret->porcentajeRetener, $fechaEmision);

                        $lineas[] = [
                            'codigo_impuesto' => $impuesto,
                            'id_retencion_sri' => $sri['id'],
                            'concepto' => $sri['concepto'],
                            'codigo_retencion' => $codigoRet,
                            'base_imponible' => (float)$ret->baseImponible,
                            'porcentaje_retener' => (float)$ret->porcentajeRetener,
                            'valor_retenido' => (float)$ret->valorRetenido,
                            'cod_doc_sustento' => $codSustento,
                            'num_doc_sustento' => $numSustento,
                            'fecha_emision_doc_sustento' => $fecSustento
                        ];
                    }
                }
            }
        }

        $data = [
            'id_empresa'                 => $idEmpresa,
            'id_proveedor'               => $idProv,
            'id_usuario'                 => $idUsuario,
            'fecha_emision'              => $fechaEmision,
            'establecimiento'            => (string)$it->estab,
            'punto_emision'              => (string)$it->ptoEmi,
            'secuencial'                 => (string)$it->secuencial,
            'clave_acceso'               => (string)$it->claveAcceso,
            'periodo_fiscal'             => (string)$info->periodoFiscal,
            'tipo_doc_sustento'          => $tipoDocSustento ?: '01',
            'num_doc_sustento'           => $numDocSustento,
            'fecha_emision_doc_sustento' => $fechaSustento,
            'id_compra'                  => $idCompra,
            'id_liquidacion'             => $idLiquidacion,
            // retencion_compra_cabecera.estado tiene CHECK en femenino
            // ('borrador','pendiente','autorizada','no_autorizada','anulada').
            'estado'                     => 'autorizada',
            'lineas'                     => $lineas,
            'origen'                     => 'electronico',
            // El XML recibido (sobre de autorización del SRI) se guarda TAL CUAL,
            // igual que en el resto de comprobantes importados.
            'detalle_xml'                => $this->xmlOriginal ?? $xml->asXML(),
            'tipo_ambiente'              => $ambiente
        ];

        $idRetencion = $this->retencionService->crear($data);

        // Si el sobre del SRI ya trae <estado>AUTORIZADO</estado>, se completan los datos de
        // autorización igual que cuando la autoriza SriEnvioService. La retención ya quedó
        // registrada (crear() confirmó su transacción): si esto falla, solo se deja constancia.
        $aut = $this->datosAutorizacionSobre();
        if ($aut !== null && $aut['estado'] === 'AUTORIZADO') {
            try {
                $this->retencionCompraRepo->actualizarEstadoSri($idRetencion, [
                    'estado'              => 'autorizada',
                    'numero_autorizacion' => $aut['numero_autorizacion'] ?: (string)$it->claveAcceso,
                    'fecha_autorizacion'  => $aut['fecha_autorizacion'],
                    'xml_autorizado'      => $this->xmlOriginal,
                ]);
            } catch (\Throwable $e) {
                error_log('[DocumentoAutomatedRegister] Retención #' . $idRetencion
                    . ' registrada, pero no se pudieron guardar los datos de autorización: ' . $e->getMessage());
            }
        }

        return $idRetencion;
    }

    /** Código de impuesto del XML de retención (1 renta, 2 IVA, 6 ISD) → nombre interno. */
    private static function impuestoRetencion(string $codigo): string
    {
        return match (trim($codigo)) {
            '1'     => 'RENTA',
            '6'     => 'ISD',
            default => 'IVA',
        };
    }

    /**
     * Concepto del catálogo `retenciones_sri` para una línea de retención importada.
     *
     * El código solo no basta: un mismo código existe en renta y en IVA (p. ej. "1") y se
     * repite con tarifas distintas según la vigencia. Entre las filas del código se elige,
     * en orden: la del mismo impuesto; la de igual porcentaje; la vigente a la fecha de
     * emisión; la activa; la más reciente. Devuelve id y texto del concepto (el modal
     * muestra `concepto` de la línea; sin él la línea se veía sin concepto).
     *
     * @return array{id: ?int, concepto: ?string}
     */
    private function resolverConceptoRetencion(string $codigo, string $impuesto, float $porcentaje, string $fecha): array
    {
        $filas = $codigo !== '' ? $this->retencionCompraRepo->getRetencionesSriPorCodigo($codigo) : [];

        $mismoImpuesto = array_values(array_filter(
            $filas,
            static fn(array $f): bool => strtoupper(trim((string)($f['impuesto_ret'] ?? ''))) === $impuesto
        ));
        if ($mismoImpuesto) {
            $filas = $mismoImpuesto;
        }
        if (!$filas) {
            return ['id' => null, 'concepto' => null];
        }

        $fechaTs = strtotime($fecha) ?: time();
        $puntaje = static function (array $f) use ($porcentaje, $fechaTs): array {
            $mismoPct = abs((float)($f['porcentaje_ret'] ?? -1) - $porcentaje) < 0.001;
            $desde    = !empty($f['desde']) ? strtotime((string)$f['desde']) : null;
            $hasta    = !empty($f['hasta']) ? strtotime((string)$f['hasta']) : null;
            $vigente  = ($desde === null || $desde === false || $desde <= $fechaTs)
                     && ($hasta === null || $hasta === false || $hasta >= $fechaTs);
            $activa   = in_array(strtolower(trim((string)($f['status'] ?? '1'))), ['1', 't', 'true', 'activo'], true);
            return [(int)$mismoPct, (int)$vigente, (int)$activa, (int)$f['id']];
        };
        usort($filas, static fn(array $a, array $b): int => $puntaje($b) <=> $puntaje($a));

        $elegida = $filas[0];
        $concepto = trim((string)($elegida['concepto_ret'] ?? ''));
        return [
            'id'       => (int)$elegida['id'],
            'concepto' => $concepto !== '' ? mb_substr($concepto, 0, 300) : null,
        ];
    }

    /**
     * Lee estado, número y fecha de autorización del sobre del SRI guardado en
     * $this->xmlOriginal (autorizacion, autorizaciones > autorizacion o
     * RespuestaAutorizacionComprobante > autorizaciones > autorizacion).
     * Devuelve null si el XML no viene dentro de un sobre de autorización.
     */
    /**
     * Líneas (id_venta_detalle => id_producto) de la factura que modifica una nota de crédito
     * emitida, si esa factura está registrada en la empresa. Vacío si no es una factura o no existe.
     *
     * @return array<int, int>
     */
    private function lineasFacturaModificada(int $idEmpresa, string $codDoc, string $numDoc): array
    {
        if ((trim($codDoc) ?: '01') !== '01' || trim($numDoc) === '') {
            return [];
        }
        $idVenta = (new \App\repositories\modulos\InventarioRepository())->getIdVentaPorNumero($idEmpresa, $numDoc);
        if (!$idVenta) {
            return [];
        }
        $lineas = [];
        foreach ($this->ventaRepo->getDetalles($idVenta) as $l) {
            if (!empty($l['id_producto'])) {
                $lineas[(int) $l['id']] = (int) $l['id_producto'];
            }
        }
        return $lineas;
    }

    /**
     * Primera línea de la factura con el mismo producto que aún no se ligó a otro ítem de la
     * nota (la saca de la lista para no repetirla). null si no hay ninguna.
     *
     * @param array<int, int> $lineas
     */
    private function tomarLineaFactura(array &$lineas, int $idProducto): ?int
    {
        foreach ($lineas as $idLinea => $prod) {
            if ($prod === $idProducto && $idProducto > 0) {
                unset($lineas[$idLinea]);
                return $idLinea;
            }
        }
        return null;
    }

    /**
     * Comprobante EMITIDO (venta, liquidación, nota de crédito o débito): guarda el número y
     * la fecha de autorización que trae el sobre del SRI. Antes solo la retención los tomaba
     * y los demás quedaban sin fecha de autorización (RIDE, listados). Se llama dentro de la
     * transacción del registro; sin sobre o sin estado AUTORIZADO no hace nada.
     *
     * @param object $repo Repositorio con actualizarAutorizacionImportada().
     */
    private function guardarAutorizacionEmitido(object $repo, int $id, int $idEmpresa, string $claveAcceso): void
    {
        $aut = $this->datosAutorizacionSobre();
        if ($aut === null || $aut['estado'] !== 'AUTORIZADO') {
            return;
        }
        $repo->actualizarAutorizacionImportada($id, $idEmpresa, $aut['numero_autorizacion'] ?: $claveAcceso, $aut['fecha_autorizacion']);
    }

    private function datosAutorizacionSobre(): ?array
    {
        if (empty($this->xmlOriginal)) {
            return null;
        }
        try {
            $sobre = new SimpleXMLElement(self::limpiarXml($this->xmlOriginal));
        } catch (\Throwable) {
            return null;
        }

        if ($sobre->getName() === 'autorizacion') {
            $aut = $sobre;
        } elseif (isset($sobre->autorizacion)) {
            $aut = $sobre->autorizacion;
        } elseif (isset($sobre->autorizaciones->autorizacion)) {
            $aut = $sobre->autorizaciones->autorizacion;
        } else {
            return null;
        }

        $estado = strtoupper(trim((string)$aut->estado));
        if ($estado === '') {
            return null;
        }

        // fechaAutorizacion llega como ISO 8601 (2026-09-03T10:15:22-05:00)
        // o como d/m/Y H:i:s según el canal de descarga.
        $fechaRaw = trim((string)$aut->fechaAutorizacion);
        $fecha = null;
        if ($fechaRaw !== '') {
            $dt = \DateTime::createFromFormat('d/m/Y H:i:s', $fechaRaw)
                ?: \DateTime::createFromFormat('d/m/Y', $fechaRaw);
            if (!$dt) {
                try { $dt = new \DateTime($fechaRaw); } catch (\Throwable) { $dt = null; }
            }
            $fecha = $dt ? $dt->format('Y-m-d H:i:s') : null;
        }

        return [
            'estado'              => $estado,
            'numero_autorizacion' => trim((string)$aut->numeroAutorizacion),
            'fecha_autorizacion'  => $fecha,
        ];
    }

    private function insertarRetencionVenta(SimpleXMLElement $xml, int $idEmpresa, int $idCliente, int $idUsuario, string $ambiente): int
    {
        $it   = $xml->infoTributaria;
        $info = isset($xml->infoRetencion) ? $xml->infoRetencion : $xml->infoCompRetencion;

        $fechaEmision = $this->formatearFecha((string)$info->fechaEmision);

        // XML completo para auditoria
        $xmlString = ($this->xmlOriginal ?? $xml->asXML());

        // Helper: codigo de impuesto SRI -> nombre interno
        // Codigos del XML de retencion del SRI: 1 renta, 2 IVA, 6 ISD. El '3' se conserva
        // por compatibilidad con registros antiguos.
        $mapImpuesto = static function (string $cod): string {
            return match (trim($cod)) {
                '1'     => 'RENTA',
                '2'     => 'IVA',
                '6', '3' => 'ISD',
                default => strtoupper(trim($cod)),
            };
        };

        // Helper: formatear numDocSustento a 000-000-000000000
        $fmtDoc = static function (string $raw): string {
            $raw = trim($raw);
            $partes = explode('-', $raw);
            if (count($partes) === 3) {
                return str_pad($partes[0], 3, '0', STR_PAD_LEFT)
                     . '-' . str_pad($partes[1], 3, '0', STR_PAD_LEFT)
                     . '-' . str_pad($partes[2], 9, '0', STR_PAD_LEFT);
            }
            if (strlen($raw) === 15) {
                return substr($raw, 0, 3) . '-' . substr($raw, 3, 3) . '-' . substr($raw, 6, 9);
            }
            return $raw;
        };

        // Intentar vincular con una venta existente
        $idVenta        = null;
        $numDocSustento = null;
        $fechaSustento  = null;

        if (isset($xml->impuestos->impuesto)) {
            foreach ($xml->impuestos->impuesto as $imp) {
                if (!empty((string)$imp->numDocSustento)) {
                    $numDocSustento = $fmtDoc((string)$imp->numDocSustento);
                    $fechaSustento  = $this->formatearFecha((string)$imp->fechaEmisionDocSustento);
                    $db = Database::getConnection();
                    $st = $db->prepare(
                        "SELECT id FROM ventas_cabecera WHERE id_empresa = ? AND id_cliente = ?
                         AND (establecimiento || '-' || punto_emision || '-' || secuencial) = ?
                         AND eliminado = false LIMIT 1"
                    );
                    $st->execute([$idEmpresa, $idCliente, $numDocSustento]);
                    $idVenta = $st->fetchColumn() ?: null;
                    if ($idVenta) break;
                }
            }
        }

        // Codigo, numero y fecha del documento de sustento: en la version 1.0.0 del SRI los
        // tres son OPCIONALES y los bancos los omiten (retenciones sobre intereses con
        // sustento 12 y numero en ceros; ISD por transferencias al exterior con sustento 00
        // y sin numero ni fecha; emisores que mandan la linea sin codDocSustento). Se guardan
        // TAL COMO VIENEN en cada linea del XML: si no vienen quedan en NULL
        // (RetencionVentaRules los exige solo en captura manual; las columnas admiten NULL
        // desde database/20261005_retencion_venta_detalle_sustento_opcional.sql). No se
        // rellenan con '01', con la fecha de la retencion ni con un numero en ceros.

        // 1. Extraer lineas de retencion (Soporta v1.0 y v2.0)
        $lineas = [];

        // Version 1.0.0 (impuestos/impuesto)
        if (isset($xml->impuestos->impuesto)) {
            foreach ($xml->impuestos->impuesto as $imp) {
                $numDoc = !empty((string)$imp->numDocSustento) ? $fmtDoc((string)$imp->numDocSustento) : '';
                $codDoc = trim((string)$imp->codDocSustento);
                $lineas[] = [
                    'codigo_impuesto'            => $mapImpuesto((string)$imp->codigo),
                    'codigo_retencion'           => (string)$imp->codigoRetencion,
                    'base_imponible'             => (float)$imp->baseImponible,
                    'porcentaje_retencion'       => (float)$imp->porcentajeRetener,
                    'valor_retenido'             => (float)$imp->valorRetenido,
                    'cod_doc_sustento'           => $codDoc !== '' ? $codDoc : null,
                    'num_doc_sustento'           => $numDoc !== '' ? $numDoc : null,
                    'fecha_emision_doc_sustento' => trim((string)$imp->fechaEmisionDocSustento) !== ''
                        ? $this->formatearFecha(trim((string)$imp->fechaEmisionDocSustento))
                        : null,
                ];
            }
        }

        // Version 2.0.0 (docsSustento/docSustento/retenciones/retencion)
        if (isset($xml->docsSustento->docSustento)) {
            foreach ($xml->docsSustento->docSustento as $doc) {
                $codSustento = trim((string)$doc->codDocSustento) !== '' ? trim((string)$doc->codDocSustento) : null;
                $numSustento = trim((string)$doc->numDocSustento) !== '' ? $fmtDoc((string)$doc->numDocSustento) : null;
                $fecSustento = trim((string)$doc->fechaEmisionDocSustento) !== ''
                    ? $this->formatearFecha(trim((string)$doc->fechaEmisionDocSustento))
                    : null;

                if (isset($doc->retenciones->retencion)) {
                    foreach ($doc->retenciones->retencion as $ret) {
                        $lineas[] = [
                            'codigo_impuesto'            => $mapImpuesto((string)$ret->codigo),
                            'codigo_retencion'           => (string)$ret->codigoRetencion,
                            'base_imponible'             => (float)$ret->baseImponible,
                            'porcentaje_retencion'       => (float)$ret->porcentajeRetener,
                            'valor_retenido'             => (float)$ret->valorRetenido,
                            'cod_doc_sustento'           => $codSustento,
                            'num_doc_sustento'           => $numSustento,
                            'fecha_emision_doc_sustento' => $fecSustento,
                        ];
                    }
                }
            }
        }

        $data = [
            'id_empresa'     => $idEmpresa,
            'id_cliente'     => $idCliente,
            'id_usuario'     => $idUsuario,
            'id_venta'       => $idVenta,
            'fecha_emision'  => $fechaEmision,
            'establecimiento'=> (string)$it->estab,
            'punto_emision'  => (string)$it->ptoEmi,
            'secuencial'     => (string)$it->secuencial,
            'clave_acceso'   => (string)$it->claveAcceso,
            'periodo_fiscal' => (string)$info->periodoFiscal,
            'estado'         => 'registrado',
            'lineas'         => $lineas,
            'origen'         => 'electronico',
            'detalle_xml'    => $xmlString,
            'tipo_ambiente'  => $ambiente,
            // El XML no trae "nuestro" establecimiento (estab/ptoEmi son del CLIENTE que
            // emitió la retención); se atribuye al establecimiento activo desde donde se
            // está cargando el documento (mismo criterio que generarRetencionAutomatica()).
            'id_establecimiento' => $this->empresaRepo->getPrimerEstablecimientoId($idEmpresa),
        ];

        // Insertar siempre como nuevo registro.
        // Los registros con eliminado=true no bloquean esta insercion
        // gracias al indice parcial uq_ret_vta_cab_clave_active (WHERE eliminado = false).
        return $this->retVentaService->crearDesdeXml($data);
    }


    // Métodos stub para compras de NC/ND (se registran en compras_cabecera por ahora como pidió el usuario)
    private function insertarCompraNC($xml, $idEmpresa, $idProv, $idUsuario, string $ambiente = '1', bool $esGastoPersonal = false): int { return $this->insertarCompra($xml, $idEmpresa, $idProv, $idUsuario, $ambiente, $esGastoPersonal); }
    private function insertarCompraND($xml, $idEmpresa, $idProv, $idUsuario, string $ambiente = '1', bool $esGastoPersonal = false): int { return $this->insertarCompra($xml, $idEmpresa, $idProv, $idUsuario, $ambiente, $esGastoPersonal); }



    private function getOrCreateCliente($identificacion, $razonSocial, $direccion, int $idEmpresa, int $idUsuario, $tipoIdXml = null): int
    {
        $identificacion = trim((string)$identificacion);
        $tipoId = $this->mapearTipoId($tipoIdXml, $identificacion);
        
        $db = Database::getConnection();
        $st = $db->prepare("SELECT id FROM clientes WHERE identificacion = ? AND id_empresa = ? AND eliminado = false");
        $st->execute([$identificacion, $idEmpresa]);
        $res = $st->fetch();
        
        if ($res) return (int) $res['id'];

        return $this->clienteRepo->create([
            'id_empresa' => $idEmpresa,
            'id_usuario' => $idUsuario,
            'nombre' => (string) $razonSocial,
            'tipo_id' => $tipoId,
            'identificacion' => $identificacion,
            'telefono' => null,
            'email' => null,
            'direccion' => (string) $direccion,
            'provincia' => null,
            'ciudad' => null,
            'id_vendedor' => null,
            'id_cuenta_cobrar' => null,
            'id_cuenta_ingreso' => null
        ]);
    }

    private function getOrCreateProveedor($identificacion, $razonSocial, $direccion, int $idEmpresa, int $idUsuario, $tipoIdXml = null, string $nombreComercial = ''): int
    {
        $identificacion = trim((string)$identificacion);
        $tipoId = $this->mapearTipoId($tipoIdXml, $identificacion);

        $db = Database::getConnection();
        $st = $db->prepare("SELECT id FROM proveedores WHERE identificacion = ? AND id_empresa = ? AND eliminado = false");
        $st->execute([$identificacion, $idEmpresa]);
        $res = $st->fetch();

        if ($res) return (int) $res['id'];

        $tipoEmpresa = 1; // Por defecto: Persona Natural
        if ($tipoId === '04' && strlen($identificacion) >= 3) {
            $tercerDigito = (int)$identificacion[2];
            if ($tercerDigito === 9) {
                $tipoEmpresa = 3; // Privada
            } elseif ($tercerDigito === 6) {
                $tipoEmpresa = 5; // Pública
            }
        }

        return $this->proveedorRepo->create([
            'id_empresa' => $idEmpresa,
            'id_usuario' => $idUsuario,
            'created_by' => $idUsuario,
            'razon_social' => (string) $razonSocial,
            'nombre_comercial' => $nombreComercial,
            'tipo_id_proveedor' => $tipoId,
            'identificacion' => $identificacion,
            'direccion' => (string) $direccion,
            'tipo_empresa' => $tipoEmpresa,
            'status' => 1,
            'id_sustento_tributario' => 1, // Por defecto '01'
            'eliminado' => false
        ]);
    }

    private function mapearTipoId($tipoXml, $identificacion): string
    {
        if ($tipoXml) {
             $t = (string) $tipoXml;
             if ($t === '04') return '04'; // RUC
             if ($t === '05') return '05'; // Cedula
             if ($t === '06') return '06'; // Pasaporte
        }
        
        $len = strlen($identificacion);
        if ($len === 13) return '04';
        if ($len === 10) return '05';
        return '06';
    }

    /**
     * @param ?string $tipoAmbiente '1'=pruebas | '2'=producción. Si se pasa, solo cuenta registros del mismo ambiente.
     *                               Garantiza que un documento de pruebas no bloquee el registro del mismo en producción.
     */
    /** Cache por request de los ids de empresas que comparten RUC (evita repetir el query por cada documento del lote). */
    private array $idsEmpresaMismoRucCache = [];

    /**
     * IDs de todas las empresas (activas) que comparten el mismo RUC que $idEmpresa, incluida
     * ella misma. Un mismo RUC puede tener varias filas en `empresas` (una por establecimiento)
     * y el SRI no distingue establecimiento al listar comprobantes, así que la deduplicación
     * debe alcanzar a todo el grupo, no solo a la fila activa.
     */
    private function getIdsEmpresaMismoRuc(int $idEmpresa): array
    {
        if (!isset($this->idsEmpresaMismoRucCache[$idEmpresa])) {
            $this->idsEmpresaMismoRucCache[$idEmpresa] = $this->empresaRepo->getIdsEmpresaMismoRuc($idEmpresa);
        }
        return $this->idsEmpresaMismoRucCache[$idEmpresa];
    }

    private function existeEnTabla(string $tabla, string $campo, string $valor, int $idEmpresa, bool $incluirEliminados = false, ?string $tipoAmbiente = null): bool
    {
        try {
            $db = Database::getConnection();
            $whereEliminado = $incluirEliminados ? "" : " AND eliminado = false";
            $whereAmbiente  = '';
            $idsGrupo       = $this->getIdsEmpresaMismoRuc($idEmpresa);
            $placeholders   = implode(',', array_fill(0, count($idsGrupo), '?'));
            $params         = array_merge([$valor], $idsGrupo);

            if ($tipoAmbiente !== null) {
                // Verificar que la tabla tiene columna tipo_ambiente antes de filtrar
                $cols = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = '$tabla' AND column_name = 'tipo_ambiente' AND table_schema = 'public'")->fetchColumn();
                if ($cols) {
                    $whereAmbiente = " AND tipo_ambiente = ?";
                    $params[]      = $tipoAmbiente;
                }
            }

            $sql = "SELECT id FROM $tabla WHERE $campo = ? AND id_empresa IN ($placeholders) $whereEliminado $whereAmbiente LIMIT 1";
            $st  = $db->prepare($sql);
            $st->execute($params);
            return (bool) $st->fetch();
        } catch (\PDOException $e) {
            return false;
        }
    }

    private function reactivarSiEstaEliminado(string $tabla, string $campo, string $valor, int $idEmpresa, int $idUsuario): bool
    {
        // Este método ya no se usa activamente (la lógica de recarga está dentro de cada insertarXxx).
        // Se mantiene para no romper referencias.
        return false;
    }

    private function getSustentoIdByCodigo(string $codigo): ?int
    {
        try {
            $db = Database::getConnection();
            $st = $db->prepare("SELECT id FROM sustento_tributario WHERE codigo = ? AND status = 1 LIMIT 1");
            $st->execute([$codigo]);
            $res = $st->fetch();
            return $res ? (int)$res['id'] : null;
        } catch (Exception $e) {
            return null;
        }
    }
    private function normalizarUnidadTiempo($unidad): string
    {
        if (empty($unidad)) return 'Días';
        $u = mb_strtolower(trim((string)$unidad), 'UTF-8');
        
        if (in_array($u, ['dias', 'días', 'diario'])) return 'Días';
        if (in_array($u, ['mes', 'meses', 'mensual'])) return 'Meses';
        if (in_array($u, ['año', 'años', 'anual', 'anios'])) return 'Años';
        
        return mb_convert_case($u, MB_CASE_TITLE, "UTF-8");
    }

    private function calcularDiasHabiles(\DateTime $desde, \DateTime $hasta): int
    {
        // Si la fecha desde es mayor a hasta (ej: factura del futuro), son 0 días
        if ($desde > $hasta) return 0;

        $dias = 0;
        $temp = clone $desde;
        
        // Iterar día por día hasta llegar a la fecha actual
        while ($temp->format('Y-m-d') < $hasta->format('Y-m-d')) {
            $temp->modify('+1 day');
            $w = (int)$temp->format('N'); // 1=Lunes, 7=Domingo
            if ($w < 6) { // Lunes a Viernes
                $dias++;
            }
        }
        return $dias;
    }

    private function generarRetencionAutomatica(int $idCompra, int $idProv, int $idEmpresa, int $idUsuario, SimpleXMLElement $xml, bool $esGastoPersonal = false): string
    {
        try {
            // 1. Obtener configuración del proveedor
            $prov = $this->proveedorRepo->getDetalleCompleto($idProv, $idEmpresa);
            if (!$prov) {
                return "No se pudo generar retención: No se encontró el proveedor.";
            }

            $idRetRenta = !empty($prov['id_retencion_renta']) ? (int)$prov['id_retencion_renta'] : null;
            $idRetIva   = !empty($prov['id_retencion_iva'])   ? (int)$prov['id_retencion_iva']   : null;

            if ($esGastoPersonal) {
                if ($idRetRenta || $idRetIva) {
                    return "No se puede generar una retención a un gasto personal.";
                }
                return ""; // No mostrar nada si es gasto personal y no tiene config
            }

            $db = Database::getConnection();
            $countSri = $db->query("SELECT COUNT(*) FROM retenciones_sri")->fetchColumn();

            if (!$idRetRenta && !$idRetIva) {
                return "No se generó retención: El proveedor no tiene conceptos de retención predefinidos para generar retenciones automáticas.";
            }

            $detallesConfig = "Configurado: " . ($idRetRenta ? "Renta (ID:$idRetRenta)" : "Sin Renta") . " y " . ($idRetIva ? "IVA (ID:$idRetIva)" : "Sin IVA");

            // 2. Extraer datos de la factura
            $it = $xml->infoTributaria;
            $info = $xml->infoFactura;
            
            $estab = str_pad((string)$it->estab, 3, '0', STR_PAD_LEFT);
            $pto   = str_pad((string)$it->ptoEmi, 3, '0', STR_PAD_LEFT);
            $sec   = str_pad((string)$it->secuencial, 9, '0', STR_PAD_LEFT);
            $numDocSustento = $estab . '-' . $pto . '-' . $sec;
            
            $fechaEmisionDoc = $this->formatearFecha((string)$info->fechaEmision);
            $fDoc = new \DateTime($fechaEmisionDoc);
            $hoy = new \DateTime();
            
            // Validar plazo de 5 días hábiles
            $diasHabiles = $this->calcularDiasHabiles($fDoc, $hoy);
            if ($diasHabiles > 5) {
                return "No se ha realizado la retención porque han transcurrido más de los 5 días permitidos por la ley desde la emisión del documento (" . $fDoc->format('d/m/Y') . ").";
            }

            $periodoFiscal = $fDoc->format('m/Y');

            // 3. Obtener bases imponibles
            $subtotal = (float)$info->totalSinImpuestos;
            $ivaTotal = 0;
            if (isset($info->totalConImpuestos->totalImpuesto)) {
                foreach ($info->totalConImpuestos->totalImpuesto as $imp) {
                    if ((string)$imp->codigo === '2') { // IVA
                        $ivaTotal += (float)$imp->valor;
                    }
                }
            }

            $lineas = [];

            // 4. Agregar línea de Renta
            if ($idRetRenta) {
                $retSri = $this->retencionCompraRepo->getRetencionSriPorId($idRetRenta);
                if ($retSri) {
                    $lineas[] = [
                        'codigo_impuesto'   => 'RENTA', 
                        'id_retencion_sri'  => $retSri['id'],
                        'codigo_retencion'  => $retSri['codigo_sri'] ?? $retSri['codigo_ret'],
                        'concepto'          => "RENTA: " . $retSri['concepto_ret'],
                        'base_imponible'    => $subtotal,
                        'porcentaje_retener'=> $retSri['porcentaje_ret'],
                        'cod_doc_sustento'  => '01',
                        'num_doc_sustento'  => $numDocSustento,
                        'fecha_emision_doc_sustento' => $fechaEmisionDoc
                    ];
                }
            }

            // 5. Agregar línea de IVA
            if ($idRetIva && $ivaTotal > 0) {
                $retSri = $this->retencionCompraRepo->getRetencionSriPorId($idRetIva);
                if ($retSri) {
                    $lineas[] = [
                        'codigo_impuesto'   => 'IVA',
                        'id_retencion_sri'  => $retSri['id'],
                        'codigo_retencion'  => $retSri['codigo_sri'] ?? $retSri['codigo_ret'],
                        'concepto'          => "IVA: " . $retSri['concepto_ret'],
                        'base_imponible'    => $ivaTotal,
                        'porcentaje_retener'=> $retSri['porcentaje_ret'],
                        'cod_doc_sustento'  => '01',
                        'num_doc_sustento'  => $numDocSustento,
                        'fecha_emision_doc_sustento' => $fechaEmisionDoc
                    ];
                }
            }

            if (empty($lineas)) {
                if ($idRetIva && $ivaTotal <= 0) {
                    return "No se generó retención de IVA: La factura no tiene base imponible de IVA.";
                }
                return "No se generó retención: No se pudieron calcular las líneas.";
            }

            // 6. Serie (establecimiento + punto de emisión) de la retención.
            //    Antes se tomaba el primer establecimiento y su primer punto, aunque esa
            //    serie no emitiera retenciones: el consecutivo salía de otra serie. Ahora:
            //    la serie elegida en la ficha del proveedor (pestaña Retenciones) y, si no
            //    hay o ya no es válida, la primera serie de la empresa con el secuencial
            //    "Retenciones de compras" configurado (mismo filtro que el módulo).
            $seriesRet = $this->proveedorRepo->getSeriesRetencionCompras($idEmpresa);
            if (!$seriesRet) {
                return "No se generó retención: No hay ninguna serie con el secuencial de \"Retenciones de compras\" configurado.";
            }
            $serieRet = null;
            $idSerieProv = !empty($prov['id_punto_emision_retencion']) ? (int)$prov['id_punto_emision_retencion'] : 0;
            if ($idSerieProv) {
                foreach ($seriesRet as $s) {
                    if ((int)$s['id'] === $idSerieProv) { $serieRet = $s; break; }
                }
            }
            $serieRet = $serieRet ?? $seriesRet[0];

            $idEst       = (int)$serieRet['id_establecimiento'];
            $estabCodigo = (string)$serieRet['cod_establecimiento'];
            $punto       = ['id' => (int)$serieRet['id'], 'codigo_punto' => (string)$serieRet['codigo_punto']];

            // 7. Preparar datos finales
            $hoy = new \DateTime();
            $diff = $hoy->diff($fDoc);
            
            // Si han pasado más de 5 días, usamos la fecha del documento para cumplir la regla del SRI
            $fechaRetencion = ($diff->days > 5) ? $fechaEmisionDoc : $hoy->format('Y-m-d');

            $retData = [
                'id_empresa'         => $idEmpresa,
                'id_proveedor'       => $idProv,
                'id_usuario'         => $idUsuario,
                'id_compra'          => $idCompra,
                'id_establecimiento' => $idEst,
                'establecimiento'    => $estabCodigo,
                'id_punto_emision'   => (int)$punto['id'],
                'punto_emision'      => (string)$punto['codigo_punto'],
                'fecha_emision'      => $fechaRetencion,
                'tipo_doc_sustento'  => '01',
                'num_doc_sustento'   => $numDocSustento,
                'fecha_emision_doc_sustento' => $fechaEmisionDoc,
                'periodo_fiscal'     => $periodoFiscal,
                'lineas'             => $lineas,
                'estado'             => 'borrador'
            ];

            $this->retencionService->crear($retData);
            
            $logMsg = "Retención automática generada con éxito para Compra $idCompra.";
            file_put_contents(dirname(__DIR__, 3) . '/storage/logs/retenciones_auto.log', "[" . date('Y-m-d H:i:s') . "] SUCCESS: $logMsg\n", FILE_APPEND);
            
            return "Retención automática generada con éxito.";

        } catch (Exception $e) {
            $errorMsg = $e->getMessage();
            file_put_contents(dirname(__DIR__, 3) . '/storage/logs/retenciones_auto.log', "[" . date('Y-m-d H:i:s') . "] ERROR (Compra $idCompra): $errorMsg\n", FILE_APPEND);
            
            // Limpiar mensaje de error para el usuario si contiene palabras técnicas
            $userMsg = str_replace(['Duplicate entry', 'violates unique constraint'], 'Ya existe un registro similar', $errorMsg);
            return "No se generó retención: " . $userMsg;
        }
    }

    /**
     * Intenta auto-generar un egreso para liquidar una compra registrada desde el SRI,
     * si el proveedor posee configurada forma de pago y cumple los límites establecidos.
     *
     * La lógica vive en PagoAutomaticoProveedorService, compartida con el botón
     * "Generar pagos pendientes" del modal de proveedores. Aquí solo se traduce
     * el resultado al texto que se muestra en el historial de descargas del SRI.
     */
    private function generarEgresoAutomatico(int $idCompra, int $idProv, int $idEmpresa, int $idUsuario, float $totalCompra, string $numDocCompleto, string $fechaEmisionDoc): string
    {
        try {
            $svc = new \App\Services\modulos\PagoAutomaticoProveedorService();

            // En este flujo la retención aún no existe, así que se paga el total del
            // documento y se omite si el proveedor tiene retenciones configuradas.
            $cfg = $svc->getConfiguracion($idProv, $idEmpresa, true);
            if (!$cfg['ok']) {
                return $cfg['motivo'] === null
                    ? "" // Sin forma de pago predeterminada: se omite en silencio
                    : " | Pago automático omitido: " . $cfg['motivo'];
            }

            $motivoRango = $svc->validarRango($cfg['config'], $totalCompra);
            if ($motivoRango !== null) {
                return " | Pago omitido (" . $motivoRango . ").";
            }

            $res = $svc->generarParaCompra(
                $cfg['config'],
                $idCompra,
                $idProv,
                $idEmpresa,
                $idUsuario,
                $totalCompra,
                $totalCompra,
                $numDocCompleto,
                $fechaEmisionDoc,
                "Pago generado automáticamente por la descarga de Compra #" . $numDocCompleto . "."
            );

            $sufijoCheque = $res['numero_cheque'] !== null
                ? " (cheque #{$res['numero_cheque']}, cobro {$res['fecha_cobro']})"
                : "";

            return " | Pago automático generado: " . $res['numero_egreso'] . $sufijoCheque . ".";

        } catch (\Throwable $e) {
            // Interceptamos la excepción para NO detener el registro de la compra si falla el egreso.
            // El error quedará documentado visualmente en el historial del log SRI.
            return " | Fallo al generar Pago automático: " . $e->getMessage();
        }
    }
}
