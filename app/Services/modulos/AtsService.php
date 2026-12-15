<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\AtsRepository;
use App\repositories\modulos\EmpresaRepository;
use App\Services\Xml\XmlAtsService;
use App\Services\Xml\AtsValidatorService;
use App\Services\LogSistemaService;

/**
 * Orquesta la generación del Anexo Transaccional Simplificado (ATS).
 *
 * Flujo: Controller → AtsService → AtsRepository (datos) + XmlAtsService (XML).
 * Reúne el informante, las compras y liquidaciones del período y sus
 * retenciones (retencion_compra_cabecera/detalle, atadas al documento),
 * normaliza cada documento al formato exacto del SRI y produce ATmmaaaa.xml
 * (y su .zip para carga en el portal). Registra la acción en log_sistema.
 *
 * El ATS se presenta por RUC completo del contribuyente, no por establecimiento — así que
 * recopilar() SIEMPRE consolida todas las filas de `empresas` que comparten RUC y a las que el
 * usuario tiene acceso (nivel 3 ve todo el RUC; el resto, solo sus establecimientos asignados),
 * no solo la empresa activa de sesión. Ver EmpresaRepository::getIdsGrupoRucAccesible().
 */
class AtsService
{
    /** Mapeo tipo_id_proveedor (BD) → tpIdProv ATS (compra: 01 RUC, 02 Cédula, 03 Pasaporte). */
    private const MAP_TP_ID_PROV = [
        '04' => '01', '05' => '02', '06' => '03', '08' => '03',
        '01' => '01', '02' => '02', '03' => '03',
    ];

    /**
     * Mapeo clientes.tipo_id (BD) → tpIdCliente ATS (venta: 04 RUC, 05 Cédula,
     * 06 Pasaporte, 07 Consumidor final).
     *
     * `clientes.tipo_id` guarda el catálogo del SRI para el COMPRADOR, que además
     * de esos cuatro tiene 08 (identificación del exterior); el ATS no reconoce
     * el 08 y esas ventas se reportan como pasaporte (06). Los códigos 01/02/03
     * aparecen en fichas migradas (son del catálogo del EMISOR) y se traducen a
     * su equivalente. Sin esta traducción el código salía tal cual al XML y el
     * SRI rechazaba con "El TIPO DE IDENTIFICACIÓN DEL CLIENTE en Ventas no es
     * válido, no corresponde a los definidos en las tablas".
     */
    private const MAP_TP_ID_CLIENTE = [
        '04' => '04', '05' => '05', '06' => '06', '07' => '07', '08' => '06',
        '01' => '04', '02' => '05', '03' => '06',
    ];

    private EmpresaRepository $empresaRepo;

    /**
     * Catálogo `código de sustento → tipos de comprobante permitidos`, cargado
     * al recopilar. Evita asumir un sustento que el SRI rechaza para el tipo de
     * comprobante del documento (ver resolverSustento()).
     *
     * @var array<string, string[]>
     */
    private array $sustentoTipos = [];

    /**
     * Documentos del período que no tenían sustento tributario registrado, por
     * tipo de comprobante. Se convierten en advertencias para que el usuario
     * complete el dato en el módulo Compras.
     *
     * @var array<string, array<string, array{serie:string, asumido:string}>>
     */
    private array $sinSustento = [];

    /**
     * Compras del período cuyo detalle no tiene ninguna base de IVA (las cuatro
     * bases del ATS en 0,00). El SRI las rechaza ("al menos una base debe ser
     * mayor a 0.00"); el validador ya lo marca como error, pero aquí se explica
     * la causa y qué hacer. Caso típico: notas de débito (05) que llegaron del
     * SRI antes de que el registro automático guardara su detalle e impuestos.
     *
     * @var array<string, array<string, string>>  tipoComp => serie => serie
     */
    private array $sinBases = [];

    /**
     * Notas de débito (05) sin desglose de IVA en Compras cuyas bases se tomaron del
     * XML guardado ('xml') o se estimaron con los totales de la cabecera ('cabecera').
     *
     * @var array<string, array<string, string>>  fuente => serie => serie
     */
    private array $ndCompletadas = [];

    /**
     * Compras/liquidaciones desde el umbral de formas de pago sin ninguna registrada
     * (ni en la factura que modifican, si son ND): se reportaron con 20.
     *
     * @var array<string, array<string, string>>  tipoComp => serie => serie
     */
    private array $sinFormaPago = [];

    /**
     * Facturas de reembolso recibidas (tipo 41) con una retención registrada: el
     * SRI no admite retenciones en ese tipo, así que no se reportan y se avisa.
     *
     * @var array<string, string>  serie => serie
     */
    private array $reembolsoConRetencion = [];

    /**
     * Facturas de reembolso recibidas (tipo 41) registradas con el sustento 08, que
     * ese tipo no admite: se reportan con el de por defecto y se avisa.
     *
     * @var array<string, string>  serie => "serie (proveedor)"
     */
    private array $reembolsoSustento08 = [];

    /**
     * Compras/liquidaciones cuya retención declara una fecha de documento de
     * sustento distinta de la fecha real del documento.
     *
     * @var array<string, string>  serie => texto del aviso
     */
    private array $retFechaSustentoDistinta = [];

    /**
     * La retención del documento tiene fecha anterior a la del documento
     * (fechaEmiRet1 < fechaEmision). El DIMM rechaza el anexo con este caso.
     */
    private function retencionAnterior(array $d): bool
    {
        $fRet = (string) ($d['retencionDoc']['fecha'] ?? '');
        $fDoc = (string) ($d['fechaEmision'] ?? '');
        $iso  = static function (string $dmY): string {
            $p = explode('/', $dmY);
            return count($p) === 3 ? "{$p[2]}-{$p[1]}-{$p[0]}" : '';
        };
        return $fRet !== '' && $fDoc !== '' && $iso($fRet) !== '' && $iso($fRet) < $iso($fDoc);
    }

    /** "001-002-000014179 (RAZÓN SOCIAL DEL PROVEEDOR)" para los avisos del anexo. */
    private function etiquetaDoc(string $serie, array $doc): string
    {
        $prov = trim((string) ($doc['prov_razon_social'] ?? ''));
        return $prov !== '' ? "{$serie} ({$prov})" : $serie;
    }

    public function __construct(
        private AtsRepository $repo,
        private XmlAtsService $xml,
        private LogSistemaService $log,
        private AtsValidatorService $validator,
        ?EmpresaRepository $empresaRepo = null
    ) {
        $this->empresaRepo = $empresaRepo ?? new EmpresaRepository();
    }

    /**
     * Genera el anexo del período indicado.
     *
     * @param string $mes            '01'..'12' (06/12 actúan como semestre si $semestral)
     * @param string $anio           'YYYY'
     * @param bool   $semestral      Régimen RIMPE semestral
     * @param bool   $incluirVentas  Reportar el módulo de ventas (ver recopilar())
     * @param bool   $soloRevisar    Arma y valida el anexo sin guardar archivos ni
     *                               registrar en log_sistema (revisión previa).
     * @return array{ok:bool, mensaje?:string, registros?:int, nombre_xml?:string,
     *               ruta_xml?:string, nombre_zip?:string, ruta_zip?:string}
     */
    public function generar(int $idEmpresa, int $idUsuario, string $mes, string $anio, bool $semestral, bool $incluirVentas = true, bool $soloRevisar = false, bool $excluirRetAnterior = false): array
    {
        $datos = $this->recopilar($idEmpresa, $mes, $anio, $semestral, $idUsuario, $incluirVentas, $excluirRetAnterior);
        if (!$datos['ok']) {
            return ['ok' => false, 'mensaje' => $datos['mensaje']];
        }
        $mes        = $datos['mes'];
        $anio       = $datos['anio'];
        $infXml     = $datos['informante'];
        $documentos = $datos['documentos'];
        $ambiente   = $datos['tipo_ambiente'];

        $contenido = $this->xml->generar(
            $infXml,
            $documentos,
            $datos['ventas'],
            $datos['ventas_estab'],
            $datos['anulados']
        );

        // Validación previa (reglas de la ficha técnica + XSD opcional). Se le pasa
        // el catálogo de sustentos para que detecte combinaciones sustento/tipo de
        // comprobante que el SRI rechaza.
        $validacion = $this->validator->validar($contenido, $this->sustentoTipos);

        // Revisión antes de generar: solo se informa, no se escribe ni se registra nada.
        if ($soloRevisar) {
            return [
                'ok'             => true,
                'registros'      => count($documentos),
                'ambiente'       => $ambiente,
                'incluye_ventas' => $incluirVentas,
                'ventas'         => count($datos['ventas']),
                'errores'        => $validacion['errores'],
                'advertencias'   => array_merge($datos['advertencias'] ?? [], $validacion['advertencias']),
                'ret_anterior'   => (int) ($datos['ret_anterior'] ?? 0),
                'excluidos'      => count($datos['excluidos'] ?? []),
            ];
        }

        // Persistir XML + ZIP
        $dir = $this->dirSalida($idEmpresa);
        $nombreXml = 'AT' . $mes . $anio . '.xml';
        $nombreZip = 'AT' . $mes . $anio . '.zip';
        $rutaXml = $dir . '/' . $nombreXml;
        $rutaZip = $dir . '/' . $nombreZip;

        if (file_put_contents($rutaXml, $contenido) === false) {
            return ['ok' => false, 'mensaje' => 'No se pudo escribir el archivo XML.'];
        }
        $this->comprimir($rutaXml, $rutaZip, $nombreXml);

        $this->log->registrar(
            $idUsuario,
            $idEmpresa,
            'generar',
            'ats',
            null,
            null,
            ['periodo' => $mes . '/' . $anio, 'semestral' => $semestral, 'ambiente' => $ambiente,
             'registros' => count($documentos), 'ventas' => $incluirVentas,
             'excluidos_ret_anterior' => array_map(
                 fn (array $d) => $d['establecimiento'] . '-' . $d['puntoEmision'] . '-' . $d['secuencial'],
                 $datos['excluidos'] ?? []
             )]
        );

        return [
            'ok'             => true,
            'registros'      => count($documentos),
            'ambiente'       => $ambiente,
            'incluye_ventas' => $incluirVentas,
            'ventas'         => count($datos['ventas']),
            'nombre_xml'     => $nombreXml,
            'ruta_xml'       => $rutaXml,
            'nombre_zip'     => is_file($rutaZip) ? $nombreZip : null,
            'ruta_zip'       => is_file($rutaZip) ? $rutaZip : null,
            'errores'        => $validacion['errores'],
            // Las advertencias del validador (sobre el XML) se suman a las de la
            // recopilación (sobre los datos de origen: p. ej. compras sin sustento).
            'advertencias'   => array_merge($datos['advertencias'] ?? [], $validacion['advertencias']),
            'ret_anterior'   => (int) ($datos['ret_anterior'] ?? 0),
            'excluidos'      => count($datos['excluidos'] ?? []),
        ];
    }

    /**
     * Recopila y normaliza todos los datos del período (sin escribir archivos).
     * Reutilizado por la generación del XML y por la exportación a Excel.
     *
     * @param bool $incluirVentas Cuando es false se omite el MÓDULO DE VENTAS del
     *        anexo: el detalle por cliente, el resumen por establecimiento y el
     *        total de ventas del informante (que queda en 0.00). No afecta a los
     *        comprobantes anulados, que en la ficha del SRI son un módulo aparte.
     *        Quién está obligado a reportar ventas depende del contribuyente; la
     *        decisión es del usuario, aquí solo se respeta.
     * @return array{ok:bool, mensaje?:string, mes?:string, anio?:string,
     *               periodo?:string, informante?:array, documentos?:array, retenciones?:array}
     */
    public function recopilar(int $idEmpresa, string $mes, string $anio, bool $semestral, int $idUsuario = 0, bool $incluirVentas = true, bool $excluirRetAnterior = false): array
    {
        $mes  = str_pad((string) ((int) $mes), 2, '0', STR_PAD_LEFT);
        $anio = (string) ((int) $anio);

        $informante = $this->repo->getInformante($idEmpresa);
        if ($informante === null) {
            return ['ok' => false, 'mensaje' => 'No se encontró la empresa activa.'];
        }

        // Catálogo de sustentos (global): se carga una vez por recopilación.
        $this->sustentoTipos = $this->repo->getSustentosPermitidos();
        $this->sinSustento   = [];
        $this->sinBases      = [];
        $this->ndCompletadas = [];
        $this->sinFormaPago  = [];
        $this->reembolsoConRetencion = [];
        $this->reembolsoSustento08   = [];
        $this->retFechaSustentoDistinta = [];

        // El ATS se presenta por RUC completo, no por establecimiento: se consolidan todas las
        // filas de `empresas` con el mismo RUC a las que el usuario tenga acceso. Los queries de
        // AtsRepository siguen siendo por-empresa (id_compra/id_venta son globalmente únicos pero
        // las tablas de retenciones/pagos/reembolso SIEMPRE filtran también por id_empresa), así
        // que se recorre el grupo completo llamando el mismo pipeline una vez por empresa y
        // fusionando resultados. La única consulta que mira el grupo es la búsqueda del
        // comprobante que modifica una NC/ND en getCompras() (puede estar en otro establecimiento).
        $idsGrupo = $this->empresaRepo->getIdsGrupoRucAccesible($idEmpresa, $idUsuario);
        if (!in_array($idEmpresa, $idsGrupo, true)) {
            $idsGrupo[] = $idEmpresa; // ya validada por sesión, siempre incluida
        }
        // Etiqueta "establecimiento - nombre" por empresa del grupo, para que el Excel de
        // revisión muestre de cuál establecimiento propio viene cada documento (el XML del ATS
        // no distingue esto — es solo para que el usuario audite antes de presentar).
        $etiquetasEstab = $this->empresaRepo->getEtiquetasEstablecimiento($idsGrupo);

        [$desde, $hasta] = $this->rangoFechas($mes, $anio, $semestral);

        // Claves (numero_autorizacion/clave_acceso) ya incluidas — evita duplicar un documento
        // que, por carga manual, haya quedado registrado en dos establecimientos del mismo RUC
        // (la descarga automática del SRI ya deduplica sola entre hermanos, ver
        // DocumentoAutomatedRegisterService::existeClaveEnGrupo(); esto es la red de seguridad
        // para lo cargado a mano). Solo aplica a claves electrónicas (49 dígitos): las físicas
        // comparten legítimamente la misma autorización dentro de un mismo talonario.
        $clavesVistas = [];
        $omitidosPorDuplicado = 0;

        $documentos = [];
        $retenciones = [];
        $grupos = [];
        $ventasPorEstab = [];
        $totalVentas = 0.0;
        $anulados = [];
        $codigosEstabGrupo = [];

        foreach ($idsGrupo as $idEmp) {
            foreach ($this->repo->getEstablecimientos($idEmp) as $cod) {
                if (!in_array($cod, $codigosEstabGrupo, true)) {
                    $codigosEstabGrupo[] = $cod;
                }
            }

            // $idsGrupo: el comprobante que modifica una NC/ND se busca en todo el RUC accesible.
            $compras       = $this->filtrarDuplicados($this->repo->getCompras($idEmp, $desde, $hasta, $idsGrupo), 'numero_autorizacion', $clavesVistas, $omitidosPorDuplicado);
            $compras       = $this->completarBasesNotaDebito($compras);
            $liquidaciones = $this->filtrarDuplicados($this->repo->getLiquidaciones($idEmp, $desde, $hasta), 'numero_autorizacion', $clavesVistas, $omitidosPorDuplicado);

            // Retenciones y formas de pago en bloque (evita N+1)
            $idsCompra = array_column($compras, 'id');
            $idsLiq    = array_column($liquidaciones, 'id');

            $retCompras = $this->repo->getRetenciones($idEmp, 'id_compra', $idsCompra);
            $retLiq     = $this->repo->getRetenciones($idEmp, 'id_liquidacion', $idsLiq);
            $retComprasIdx = $this->indexarRetenciones($retCompras);
            $retLiqIdx     = $this->indexarRetenciones($retLiq);
            $pagoComprasIdx = $this->indexarPagos($this->repo->getFormasPago('compras_pagos', 'id_compra', $idsCompra));
            $pagoComprasIdx = $this->pagosDesdeModificado($compras, $pagoComprasIdx);
            $pagoLiqIdx     = $this->indexarPagos($this->repo->getFormasPago('liquidaciones_pagos', 'id_cabecera', $idsLiq));

            // Facturas de Reembolso RECIBIDAS (codDoc=01, codDocReembolso=41): UNA fila
            // de compra con todos sus terceros dentro de <reembolsos><reembolso>…, al
            // final del detalle. Antes se emitía una fila por tercero con los campos
            // *Reemb sueltos, y el SRI rechazaba el archivo como "XML mal formado".
            $reembolsoIdx = $this->indexarReembolsoTerceros($this->repo->getReembolsoTercerosCompras($idEmp, $idsCompra));

            $documentosEmp = [];
            foreach ($compras as $c) {
                $terceros = ((string) ($c['cod_doc_reembolso'] ?? '')) === '41'
                    ? ($reembolsoIdx[(int) $c['id']] ?? [])
                    : [];
                $documentosEmp[] = $this->mapearDocumento($c, $retComprasIdx[$c['id']] ?? null, $pagoComprasIdx[$c['id']] ?? [], $terceros);
            }
            foreach ($liquidaciones as $l) {
                $documentosEmp[] = $this->mapearDocumento($l, $retLiqIdx[$l['id']] ?? null, $pagoLiqIdx[$l['id']] ?? []);
            }
            foreach ($documentosEmp as &$dEmp) {
                $dEmp['_id_empresa'] = $idEmp;
                $dEmp['_establecimiento_propio'] = $etiquetasEstab[$idEmp] ?? '';
            }
            unset($dEmp);
            $documentos = array_merge($documentos, $documentosEmp);

            // Serie de cada documento de ESTA empresa, para referenciarla en la hoja de retenciones
            $serie = [];
            $proveedor = [];
            foreach ($documentosEmp as $d) {
                $key = $d['_origen'] . ':' . $d['_id'];
                $serie[$key]     = $d['establecimiento'] . '-' . $d['puntoEmision'] . '-' . $d['secuencial'];
                $proveedor[$key] = $d['_proveedor'];
            }

            foreach ([['compra', $retCompras], ['liquidacion', $retLiq]] as [$origen, $filas]) {
                foreach ($filas as $f) {
                    $key = $origen . ':' . (int) $f['id_documento'];
                    $cod = strtoupper((string) $f['codigo_impuesto']);
                    $retenciones[] = [
                        'doc_key'       => $key,
                        'origen'        => $origen,
                        'doc_serie'     => $serie[$key] ?? '',
                        'doc_proveedor' => $proveedor[$key] ?? '',
                        'ret_serie'     => str_pad(substr((string) $f['establecimiento'], 0, 3), 3, '0', STR_PAD_LEFT)
                                           . '-' . str_pad(substr((string) $f['punto_emision'], 0, 3), 3, '0', STR_PAD_LEFT)
                                           . '-' . str_pad((string) (int) $f['secuencial'], 9, '0', STR_PAD_LEFT),
                        'ret_aut'       => (string) $f['numero_autorizacion'],
                        'ret_fecha'     => $this->fecha($f['fecha_emision']),
                        'tipo_impuesto' => ($cod === '1' || $cod === 'RENTA') ? 'RENTA' : (($cod === '2' || $cod === 'IVA') ? 'IVA' : $cod),
                        'codigo'        => (string) ($f['codigo_sri'] ?? $f['codigo_retencion']),
                        'concepto'      => (string) ($f['concepto'] ?? ''),
                        'base'          => (float) $f['base_imponible'],
                        'porcentaje'    => (float) $f['porcentaje_retener'],
                        'valor'         => (float) $f['valor_retenido'],
                    ];
                }
            }

            // ── VENTAS (agrupadas por cliente + tipoComprobante + tipoEmisión) ──
            // Se omiten por completo cuando el usuario genera el anexo sin el
            // módulo de ventas: ni se consultan.
            $ventasRaw = $incluirVentas
                ? $this->filtrarDuplicados($this->repo->getVentas($idEmp, $desde, $hasta), 'clave_acceso', $clavesVistas, $omitidosPorDuplicado)
                : [];
            $idsVenta  = array_column($ventasRaw, 'id');
            $retVenta  = $this->indexarRetVenta($this->repo->getRetencionesVenta($idEmp, $idsVenta));
            $pagoVenta = $this->indexarPagos($this->repo->getFormasPago('ventas_pagos', 'id_venta', $idsVenta));

            foreach ($ventasRaw as $v) {
            $tpId = $this->tpIdClienteAts($v['cli_tipo_id'], (string) $v['cli_identificacion']);
            $idCli = $tpId === '07' ? '9999999999999' : (string) $v['cli_identificacion'];
            $tipoEm = !empty($v['clave_acceso']) ? 'E' : 'F';
            $key = $tpId . '|' . $idCli . '|18|' . $tipoEm;

            if (!isset($grupos[$key])) {
                $grupos[$key] = [
                    'tpIdCliente' => $tpId,
                    'idCliente'   => $idCli,
                    'cliente'     => (string) $v['cli_nombre'],
                    'parteRel'    => 'NO',
                    'tipoComprobante' => '18',
                    'tipoEm'      => $tipoEm,
                    'numeroComprobantes' => 0,
                    'baseNoGraIva' => 0.0, 'baseImponible' => 0.0, 'baseImpGrav' => 0.0,
                    'montoIva' => 0.0, 'montoIce' => 0.0,
                    'valorRetIva' => 0.0, 'valorRetRenta' => 0.0,
                    'formasPago' => [],
                ];
            }
            $g = &$grupos[$key];
            $g['numeroComprobantes']++;
            $g['baseNoGraIva'] += (float) $v['base_no_gra_iva'];
            // El nodo de ventas del ATS no tiene campo exento (a diferencia de compras): la base
            // exenta (codigoPorcentaje 7) se acumula en baseImponible (base que no genera IVA) para
            // que no se pierda del anexo.
            $g['baseImponible'] += (float) $v['base_imponible_0'] + (float) $v['base_imponible_exe'];
            $g['baseImpGrav']  += (float) $v['base_imponible_grav'];
            $g['montoIva']     += (float) $v['monto_iva'];
            $g['montoIce']     += (float) $v['monto_ice'];
            $g['valorRetIva']  += $retVenta[$v['id']]['iva'] ?? 0.0;
            $g['valorRetRenta']+= $retVenta[$v['id']]['renta'] ?? 0.0;
            foreach ($pagoVenta[$v['id']] ?? [] as $p) {
                $cod = str_pad((string) (int) $p['forma_pago'], 2, '0', STR_PAD_LEFT);
                if (!in_array($cod, $g['formasPago'], true)) {
                    $g['formasPago'][] = $cod;
                }
            }
            unset($g);

            // Solo la emisión FÍSICA (F) suma al talón resumen (totalVentas / ventasEstab).
            // Las electrónicas se listan en el detalle pero el SRI las cruza con los
            // comprobantes electrónicos; no se suman al talón (ficha técnica, 2.3).
            if ($tipoEm === 'F') {
                $baseVenta = (float) $v['base_no_gra_iva'] + (float) $v['base_imponible_0'] + (float) $v['base_imponible_exe'] + (float) $v['base_imponible_grav'];
                $totalVentas += $baseVenta;
                $estab = str_pad(substr((string) $v['establecimiento'], 0, 3), 3, '0', STR_PAD_LEFT);
                $ventasPorEstab[$estab] = ($ventasPorEstab[$estab] ?? 0.0) + $baseVenta;
            }
        }

            // ── VENTAS: Facturas de Reembolso emitidas (tipoComprobante ATS = 41) ──
            // Se reportan aparte (fila propia por cliente), nunca mezcladas con el 18.
            $reembolsoRaw = $incluirVentas
                ? $this->filtrarDuplicados($this->repo->getVentasReembolso($idEmp, $desde, $hasta), 'clave_acceso', $clavesVistas, $omitidosPorDuplicado)
                : [];
            foreach ($reembolsoRaw as $v) {
            $tpId = $this->tpIdClienteAts($v['cli_tipo_id'], (string) $v['cli_identificacion']);
            $idCli = $tpId === '07' ? '9999999999999' : (string) $v['cli_identificacion'];
            $tipoEm = !empty($v['clave_acceso']) ? 'E' : 'F';
            $key = $tpId . '|' . $idCli . '|41|' . $tipoEm;

            if (!isset($grupos[$key])) {
                $grupos[$key] = [
                    'tpIdCliente' => $tpId,
                    'idCliente'   => $idCli,
                    'cliente'     => (string) $v['cli_nombre'],
                    'parteRel'    => 'NO',
                    'tipoComprobante' => '41',
                    'tipoEm'      => $tipoEm,
                    'numeroComprobantes' => 0,
                    'baseNoGraIva' => 0.0, 'baseImponible' => 0.0, 'baseImpGrav' => 0.0,
                    'montoIva' => 0.0, 'montoIce' => 0.0,
                    'valorRetIva' => 0.0, 'valorRetRenta' => 0.0,
                    'formasPago' => [],
                ];
            }
            $g = &$grupos[$key];
            $g['numeroComprobantes']++;
            $g['baseNoGraIva'] += (float) $v['base_no_gra_iva'];
            $g['baseImponible'] += (float) $v['base_imponible_0'] + (float) $v['base_imponible_exe'];
            $g['baseImpGrav']  += (float) $v['base_imponible_grav'];
            $g['montoIva']     += (float) $v['monto_iva'];
            $g['montoIce']     += (float) $v['monto_ice'];
            unset($g);

            if ($tipoEm === 'F') {
                $baseVenta = (float) $v['base_no_gra_iva'] + (float) $v['base_imponible_0'] + (float) $v['base_imponible_exe'] + (float) $v['base_imponible_grav'];
                $totalVentas += $baseVenta;
                $estab = str_pad(substr((string) $v['establecimiento'], 0, 3), 3, '0', STR_PAD_LEFT);
                $ventasPorEstab[$estab] = ($ventasPorEstab[$estab] ?? 0.0) + $baseVenta;
            }
            }

            // ── ANULADOS de esta empresa ──
            foreach ($this->repo->getAnulados($idEmp, $desde, $hasta) as $a) {
                $anulados[] = [
                    'tipoComprobante' => (string) $a['tipo_comprobante'],
                    'establecimiento' => str_pad(substr((string) $a['establecimiento'], 0, 3), 3, '0', STR_PAD_LEFT),
                    'puntoEmision'    => str_pad(substr((string) $a['punto_emision'], 0, 3), 3, '0', STR_PAD_LEFT),
                    'secuencialInicio'=> str_pad((string) (int) $a['secuencial'], 9, '0', STR_PAD_LEFT),
                    'secuencialFin'   => str_pad((string) (int) $a['secuencial'], 9, '0', STR_PAD_LEFT),
                    'autorizacion'    => (string) ($a['clave_acceso'] ?: '9999999999'),
                ];
            }
        }
        // ── fin del recorrido por empresa del grupo RUC ──

        $ventas = [];
        foreach ($grupos as $g) {
            $ventas[] = [
                'tpIdCliente'        => $g['tpIdCliente'],
                'idCliente'          => $g['idCliente'],
                'cliente'            => $g['cliente'],
                'parteRel'           => $g['parteRel'],
                'tipoCliente'        => $g['tpIdCliente'] === '06' ? '01' : null,
                'denoCli'            => $g['tpIdCliente'] === '06' ? $this->limpiar(mb_strtoupper($g['cliente'], 'UTF-8')) : null,
                'tipoComprobante'    => $g['tipoComprobante'],
                'tipoEm'             => $g['tipoEm'],
                'numeroComprobantes' => (string) $g['numeroComprobantes'],
                'baseNoGraIva'       => $this->money($g['baseNoGraIva']),
                'baseImponible'      => $this->money($g['baseImponible']),
                'baseImpGrav'        => $this->money($g['baseImpGrav']),
                'montoIva'           => $this->money($g['montoIva']),
                'montoIce'           => $this->money($g['montoIce']),
                'valorRetIva'        => $this->money($g['valorRetIva']),
                'valorRetRenta'      => $this->money($g['valorRetRenta']),
                // Forma de cobro obligatoria desde jun-2016; '01' (sin sistema financiero) por defecto
                'formasDePago'       => $g['formasPago'] !== [] ? $g['formasPago'] : ['01'],
            ];
        }

        // ventasEstablecimiento: un registro por establecimiento inscrito en el RUC (de TODAS
        // las empresas del grupo, ya unidos en $codigosEstabGrupo dentro del recorrido).
        // Solo se emite cuando hay ventas reportadas; los importes son de emisión
        // física (0.00 si el período solo tuvo ventas electrónicas).
        $ventasEstab = [];
        if ($ventas !== []) {
            $codigosEstab = $codigosEstabGrupo;
            foreach (array_keys($ventasPorEstab) as $e) {
                if (!in_array($e, $codigosEstab, true)) {
                    $codigosEstab[] = $e; // establecimiento con ventas pero no listado
                }
            }
            sort($codigosEstab);
            foreach ($codigosEstab as $cod) {
                $ventasEstab[] = [
                    'codEstab'   => str_pad((string) $cod, 3, '0', STR_PAD_LEFT),
                    'ventasEstab'=> $this->money($ventasPorEstab[$cod] ?? 0.0),
                    'ivaComp'    => '0.00',
                ];
            }
        }

        // Compras/liquidaciones cuya retención es ANTERIOR al documento: el DIMM
        // rechaza el anexo completo ("La FECHA DE EMISIÓN DEL COMPROBANTE DE
        // RETENCIÓN [...] es anterior a la FECHA DE EMISIÓN DEL COMPROBANTE DE
        // VENTA [...]"). Si la retención ya no se puede anular, la única salida es
        // presentar el anexo sin esos documentos e ingresarlos a mano en el DIMM.
        // Solo se excluyen cuando el usuario lo pide expresamente.
        $retAnterior = array_values(array_filter($documentos, fn (array $d) => $this->retencionAnterior($d)));
        $excluidos   = [];
        if ($excluirRetAnterior && $retAnterior !== []) {
            $claves = [];
            foreach ($retAnterior as $d) {
                $claves[$d['_origen'] . ':' . $d['_id']] = true;
            }
            $documentos  = array_values(array_filter($documentos, fn (array $d) => !isset($claves[$d['_origen'] . ':' . $d['_id']])));
            $retenciones = array_values(array_filter($retenciones, fn (array $r) => !isset($claves[$r['doc_key'] ?? ''])));
            $excluidos   = $retAnterior;
        }

        $advertencias = $this->advertenciasDatos();
        if ($excluidos !== []) {
            $etiquetas = array_map(
                fn (array $d) => ($d['_origen'] === 'liquidacion' ? 'Liquidación ' : 'Compra ')
                    . $d['establecimiento'] . '-' . $d['puntoEmision'] . '-' . $d['secuencial']
                    . ' (' . $d['_proveedor'] . ')',
                $excluidos
            );
            $advertencias[] = 'Se EXCLUYERON del anexo ' . count($excluidos) . ' documento(s) cuya retención es '
                . 'anterior al documento, porque el DIMM los rechaza. Ingréselos a mano en el DIMM con los datos '
                . 'de la hoja «Ingresar en DIMM» del Excel de revisión: ' . implode('; ', $etiquetas);
        }

        $infXml = [
            'id_informante'        => substr((string) $informante['ruc'], 0, 10) . '001',
            'razon_social'         => $this->limpiar(mb_strtoupper((string) $informante['razon_social'], 'UTF-8')),
            'anio'                 => $anio,
            'mes'                  => $mes,
            'num_estab_ruc'        => str_pad((string) max(1, count($codigosEstabGrupo)), 3, '0', STR_PAD_LEFT),
            'total_ventas'         => $this->money($totalVentas),
            'regimen_microempresa' => $semestral,
        ];

        return [
            'ok'                 => true,
            'mes'                => $mes,
            'anio'               => $anio,
            'periodo'            => $mes . '/' . $anio,
            'tipo_ambiente'      => (string) ($informante['tipo_ambiente'] ?? '1'),
            'informante'         => $infXml,
            'documentos'         => $documentos,
            'retenciones'        => $retenciones,
            'ventas'             => $ventas,
            'ventas_estab'       => $ventasEstab,
            'anulados'           => $anulados,
            // Avisos sobre los datos de origen (no sobre el XML): documentos a los
            // que les falta un dato que el ATS tuvo que asumir.
            'advertencias'       => $advertencias,
            'incluye_ventas'     => $incluirVentas,
            // Documentos con retención anterior al documento (detectados) y los que
            // se sacaron del XML porque el usuario pidió excluirlos.
            'ret_anterior'       => count($retAnterior),
            'excluidos'          => $excluidos,
            // Info de la consolidación por RUC (para avisar en el Excel/UI, no forma parte del XML).
            'empresas_grupo'     => count($idsGrupo),
            'duplicados_omitidos'=> $omitidosPorDuplicado,
        ];
    }

    /**
     * Advertencias sobre los datos de origen del período. Hoy solo cubre los
     * documentos sin código de sustento tributario: se agrupan por tipo de
     * comprobante para no llenar la pantalla con una línea por documento.
     *
     * @return string[]
     */
    private function advertenciasDatos(): array
    {
        $out = [];
        ksort($this->sinSustento);
        foreach ($this->sinSustento as $tipoComp => $filas) {
            $filas   = array_values($filas);
            $series  = array_column($filas, 'serie');
            sort($series);
            $muestra = array_slice($series, 0, 5);
            $out[] = sprintf(
                'Compras: %d comprobante(s) tipo %s sin código de sustento tributario registrado; '
                . 'se reportaron con el código %s. Complételo en el módulo Compras. Ejemplo(s): %s%s',
                count($filas),
                $tipoComp,
                $filas[0]['asumido'],
                implode(', ', $muestra),
                count($series) > count($muestra) ? ', …' : ''
            );
        }

        if ($this->reembolsoSustento08 !== []) {
            $series = array_values($this->reembolsoSustento08);
            sort($series);
            $out[] = 'Compras: ' . count($series) . ' factura(s) de reembolso recibida(s) (tipo 41) tienen el '
                   . 'sustento 08, que el SRI no admite en ese tipo (el 08 es del intermediario que pide el '
                   . 'reembolso). Se reportaron con el código ' . $this->sustentoPorDefecto('41') . '. Abra cada '
                   . 'compra en el módulo Compras y elija el sustento que corresponda: ' . implode(', ', $series);
        }

        if ($this->reembolsoConRetencion !== []) {
            $series = array_values($this->reembolsoConRetencion);
            sort($series);
            $out[] = 'Compras: ' . count($series) . ' factura(s) de reembolso recibida(s) (tipo 41) tienen una '
                   . 'retención registrada. El SRI no admite retenciones en ese tipo de comprobante, así que '
                   . 'no se reportaron en el anexo; las retenciones de un reembolso se hacen sobre los '
                   . 'comprobantes de los terceros. Revise con su contador: ' . implode(', ', $series);
        }

        if ($this->retFechaSustentoDistinta !== []) {
            ksort($this->retFechaSustentoDistinta);
            $out[] = 'Retenciones: ' . count($this->retFechaSustentoDistinta) . ' comprobante(s) de retención '
                   . 'declaran una fecha del documento de sustento distinta de la fecha real de la compra o '
                   . 'liquidación. El anexo reporta la fecha real del documento, así que no hay que corregir nada '
                   . 'para presentarlo. Si la retención aún está en plazo de anulación (hasta el día 7 del mes '
                   . 'siguiente a su emisión) puede anularla y emitirla de nuevo; si no, deje constancia de la '
                   . 'diferencia con su contador: '
                   . implode('; ', $this->retFechaSustentoDistinta);
        }

        ksort($this->sinBases);
        foreach ($this->sinBases as $tipoComp => $series) {
            $series  = array_values($series);
            sort($series);
            $muestra = array_slice($series, 0, 5);
            $out[] = sprintf(
                'Compras: %d comprobante(s) tipo %s sin ninguna base de IVA en su detalle (las cuatro '
                . 'bases salen en 0,00 y el SRI los rechaza). Abra cada compra en el módulo Compras y '
                . 'registre sus líneas con la tarifa de IVA que indica el comprobante.%s Ejemplo(s): %s%s',
                count($series),
                $tipoComp,
                $tipoComp === '05'
                    ? ' La nota de débito tampoco tiene valores en su XML ni total en la cabecera.'
                    : '',
                implode(', ', $muestra),
                count($series) > count($muestra) ? ', …' : ''
            );
        }

        $textosNd = [
            'xml'      => 'Compras: %d nota(s) de débito sin desglose de IVA registrado en Compras; las bases e IVA '
                        . 'se tomaron del XML autorizado de cada nota. Ejemplo(s): %s%s',
            'cabecera' => 'Compras: %d nota(s) de débito sin desglose de IVA ni XML del SRI; las bases se ESTIMARON '
                        . 'con el total sin impuestos y el importe total de la cabecera (diferencia = IVA). Revise '
                        . 'cada una en el módulo Compras y registre sus líneas con la tarifa correcta. Ejemplo(s): %s%s',
        ];
        foreach ($textosNd as $fuente => $texto) {
            if (empty($this->ndCompletadas[$fuente])) {
                continue;
            }
            $series = array_values($this->ndCompletadas[$fuente]);
            sort($series);
            $muestra = array_slice($series, 0, 5);
            $out[] = sprintf($texto, count($series), implode(', ', $muestra), count($series) > count($muestra) ? ', …' : '');
        }

        ksort($this->sinFormaPago);
        foreach ($this->sinFormaPago as $tipoComp => $series) {
            $series  = array_values($series);
            sort($series);
            $muestra = array_slice($series, 0, 5);
            $out[] = sprintf(
                'Compras: %d comprobante(s) tipo %s desde el monto que exige forma de pago (USD 500; USD 1000 '
                . 'antes de 2024) sin ninguna registrada; se reportaron con 20 (otros con utilización del '
                . 'sistema financiero). Complete la forma de pago real en el módulo Compras. Ejemplo(s): %s%s',
                count($series),
                $tipoComp,
                implode(', ', $muestra),
                count($series) > count($muestra) ? ', …' : ''
            );
        }
        return $out;
    }

    /**
     * Notas de débito de compra (05) sin desglose de IVA en compras_detalle_impuestos:
     * salían con las cuatro bases y el IVA en 0,00 aunque la cabecera tuviera su total
     * (ND llegadas del SRI antes del 11-09-2026, migradas sin cuerpo o cargadas a mano
     * sin tarifa). Se completan, en este orden:
     *  1. con los impuestos de <infoNotaDebito><impuestos> del XML guardado en
     *     detalle_xml (NotaDebitoXmlHelper, el mismo criterio del registro automático);
     *  2. si no hay XML del SRI: base = total sin impuestos (o el importe total si viene
     *     en 0) e IVA = importe total − base; con IVA va a la base gravada, sin IVA a la
     *     base 0%. Es una estimación y se advierte para que se corrija en Compras.
     * Una ND que ya tiene alguna base o IVA en su detalle no se toca.
     */
    private function completarBasesNotaDebito(array $compras): array
    {
        foreach ($compras as &$c) {
            $xmlNd = $c['nd_detalle_xml'] ?? null;
            unset($c['nd_detalle_xml']);
            if ((string) $c['tipo_comprobante'] !== '05') {
                continue;
            }
            $tieneDesglose = (float) $c['base_no_gra_iva'] > 0 || (float) $c['base_imponible_0'] > 0
                || (float) $c['base_imponible_grav'] > 0 || (float) $c['base_imponible_exe'] > 0
                || (float) $c['monto_iva'] > 0;
            if ($tieneDesglose) {
                continue;
            }

            $serie = str_pad(substr((string) $c['establecimiento_prov'], 0, 3), 3, '0', STR_PAD_LEFT)
                . '-' . str_pad(substr((string) $c['punto_emision_prov'], 0, 3), 3, '0', STR_PAD_LEFT)
                . '-' . str_pad((string) (int) $c['secuencial_prov'], 9, '0', STR_PAD_LEFT);

            $impuestos = $this->impuestosNotaDebitoXml((string) $xmlNd);
            if ($impuestos !== null) {
                $b = ['base_no_gra_iva' => 0.0, 'base_imponible_0' => 0.0, 'base_imponible_grav' => 0.0,
                      'base_imponible_exe' => 0.0, 'monto_iva' => 0.0, 'monto_ice' => 0.0];
                foreach ($impuestos as $imp) {
                    if ($imp['codigo_impuesto'] === '3') {
                        $b['monto_ice'] += $imp['valor'];
                        continue;
                    }
                    if ($imp['codigo_impuesto'] !== '2') {
                        continue;
                    }
                    // Mismo reparto que el LATERAL de AtsRepository::getCompras().
                    switch ($imp['codigo_porcentaje']) {
                        case '6': $b['base_no_gra_iva']    += $imp['base_imponible']; break;
                        case '0': $b['base_imponible_0']   += $imp['base_imponible']; break;
                        case '7': $b['base_imponible_exe'] += $imp['base_imponible']; break;
                        default:
                            $b['base_imponible_grav'] += $imp['base_imponible'];
                            $b['monto_iva']           += $imp['valor'];
                    }
                }
                if ($b['base_no_gra_iva'] + $b['base_imponible_0'] + $b['base_imponible_grav'] + $b['base_imponible_exe'] > 0) {
                    $c = array_merge($c, array_map(fn ($v) => round($v, 2), $b));
                    $this->ndCompletadas['xml'][$serie] = $this->etiquetaDoc($serie, $c);
                    continue;
                }
            }

            $total = round((float) $c['importe_total'], 2);
            $base  = round((float) ($c['total_sin_impuestos'] ?? 0), 2);
            if ($base <= 0 || $base > $total) {
                $base = $total;
            }
            if ($base <= 0) {
                continue; // sin valores: queda en sinBases (mapearDocumento)
            }
            $iva = round($total - $base, 2);
            if ($iva > 0) {
                $c['base_imponible_grav'] = $base;
                $c['monto_iva']           = $iva;
            } else {
                $c['base_imponible_0'] = $base;
            }
            $this->ndCompletadas['cabecera'][$serie] = $this->etiquetaDoc($serie, $c);
        }
        unset($c);
        return $compras;
    }

    /**
     * Notas de débito (05) sin formas de pago registradas: el XML de muchas no trae
     * <pagos>, así que se reportan las de la factura que modifican (mod_id_compra,
     * resuelta en AtsRepository::getCompras(), puede estar en otro establecimiento
     * del mismo RUC). Una ND que ya tiene las suyas no se toca.
     */
    private function pagosDesdeModificado(array $compras, array $pagoIdx): array
    {
        $porNd = [];
        foreach ($compras as $c) {
            $idMod = (int) ($c['mod_id_compra'] ?? 0);
            if ((string) $c['tipo_comprobante'] === '05' && $idMod > 0 && empty($pagoIdx[(int) $c['id']])) {
                $porNd[(int) $c['id']] = $idMod;
            }
        }
        if ($porNd === []) {
            return $pagoIdx;
        }
        $pagosMod = $this->indexarPagos($this->repo->getFormasPago('compras_pagos', 'id_compra', array_values($porNd)));
        foreach ($porNd as $idNd => $idMod) {
            if (!empty($pagosMod[$idMod])) {
                $pagoIdx[$idNd] = $pagosMod[$idMod];
            }
        }
        return $pagoIdx;
    }

    /**
     * Impuestos de cabecera de una nota de débito a partir de su detalle_xml (sobre de
     * autorización del SRI o comprobante suelto). null si no es el XML de una ND con
     * impuestos (p. ej. el XML reconstruido de una compra migrada, que no los trae).
     */
    private function impuestosNotaDebitoXml(string $xmlString): ?array
    {
        if (strpos($xmlString, '<notaDebito') === false && strpos($xmlString, '&lt;notaDebito') === false) {
            return null;
        }
        if (preg_match('/<comprobante>\s*<!\[CDATA\[(.*?)\]\]>\s*<\/comprobante>/s', $xmlString, $m)) {
            $xmlString = trim($m[1]);
        } elseif (preg_match('/<comprobante>(.*?)<\/comprobante>/s', $xmlString, $m)) {
            $xmlString = trim(htmlspecialchars_decode($m[1]));
        }
        $prev = libxml_use_internal_errors(true);
        $xml  = simplexml_load_string($xmlString);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($xml === false || !isset($xml->infoNotaDebito->impuestos->impuesto)) {
            return null;
        }
        return \App\Helpers\NotaDebitoXmlHelper::impuestosCabecera($xml->infoNotaDebito)['impuestos'];
    }

    /**
     * Descarta filas cuya clave (numero_autorizacion/clave_acceso) ya se vio en una empresa
     * anterior del mismo grupo RUC — evita duplicar un documento cargado a mano en dos
     * establecimientos. Solo aplica a claves ELECTRÓNICAS (49 dígitos): las físicas comparten
     * legítimamente la misma autorización dentro de un mismo talonario, no se deben deduplicar.
     * Filas sin esa columna, o con clave no electrónica, se dejan pasar tal cual.
     */
    private function filtrarDuplicados(array $filas, string $campoClave, array &$clavesVistas, int &$omitidos): array
    {
        $out = [];
        foreach ($filas as $f) {
            $clave = trim((string) ($f[$campoClave] ?? ''));
            $esElectronica = $clave !== '' && strlen(preg_replace('/\D/', '', $clave)) === 49;
            if (!$esElectronica) {
                $out[] = $f;
                continue;
            }
            if (isset($clavesVistas[$clave])) {
                $omitidos++;
                continue;
            }
            $clavesVistas[$clave] = true;
            $out[] = $f;
        }
        return $out;
    }

    /** Suma retenciones IVA/Renta que el cliente nos practicó, por id_venta. */
    private function indexarRetVenta(array $filas): array
    {
        $idx = [];
        foreach ($filas as $f) {
            $id = (int) $f['id_venta'];
            if (!isset($idx[$id])) {
                $idx[$id] = ['iva' => 0.0, 'renta' => 0.0];
            }
            $cod = strtoupper((string) $f['codigo_impuesto']);
            if ($cod === '2' || $cod === 'IVA') {
                $idx[$id]['iva'] += (float) $f['valor_retenido'];
            } elseif ($cod === '1' || $cod === 'RENTA') {
                $idx[$id]['renta'] += (float) $f['valor_retenido'];
            }
        }
        return $idx;
    }

    /** Devuelve la ruta absoluta de un archivo de salida ya generado (para descarga). */
    // ── Historial del periodo y marca de «presentado en el SRI» ──────────────

    /**
     * Qué se hizo ya con el ATS de un periodo, en todo el RUC: generaciones y
     * descargas (auditoría) y presentaciones marcadas en el SRI. La pantalla lo
     * muestra como aviso para que nadie cargue dos veces el mismo anexo.
     */
    public function estadoPeriodo(int $idEmpresa, int $idUsuario, string $mes, string $anio): array
    {
        $mes  = str_pad((string) ((int) $mes), 2, '0', STR_PAD_LEFT);
        $anio = (string) ((int) $anio);
        $ids  = $this->idsGrupo($idEmpresa, $idUsuario);

        $generaciones = [];
        $descargas    = [];
        foreach ($this->repo->getHistorialPeriodo($ids, "{$mes}/{$anio}") as $h) {
            $datos = json_decode((string) ($h['datos_nuevos'] ?? ''), true) ?: [];
            $fila  = [
                'fecha'   => date('d-m-Y H:i:s', strtotime((string) $h['created_at'])),
                'usuario' => (string) ($h['usuario'] ?? ''),
            ];
            if ($h['accion'] === 'generar') {
                $fila['registros'] = (int) ($datos['registros'] ?? 0);
                $fila['ambiente']  = ($datos['ambiente'] ?? '') === '2' ? 'Producción' : 'Pruebas';
                $generaciones[] = $fila;
            } else {
                $fila['archivo'] = (string) ($datos['archivo'] ?? '');
                $descargas[] = $fila;
            }
        }

        $presentaciones = array_map(fn (array $p) => [
            'id'                 => (int) $p['id'],
            'tipo'               => (string) $p['tipo'],
            'fecha_presentacion' => date('d-m-Y', strtotime((string) $p['fecha_presentacion'])),
            'numero_comprobante' => (string) ($p['numero_comprobante'] ?? ''),
            'observacion'        => (string) ($p['observacion'] ?? ''),
            'semestral'          => in_array($p['semestral'], [true, 't', '1', 1], true),
            'usuario'            => (string) ($p['usuario'] ?? ''),
            'marcado_el'         => date('d-m-Y H:i:s', strtotime((string) $p['created_at'])),
        ], $this->repo->getPresentaciones($ids, $anio, $mes));

        return [
            'ok'                 => true,
            'periodo'            => "{$mes}/{$anio}",
            'generaciones'       => $generaciones,
            'descargas'          => $descargas,
            'presentaciones'     => $presentaciones,
            'puede_marcar'       => $this->repo->hayTablaPresentaciones(),
        ];
    }

    /**
     * Marca el ATS de un periodo como presentado en el SRI. La primera marca del
     * periodo es la «original»; las siguientes, «sustitutiva».
     *
     * @return int id de la presentación
     */
    public function marcarPresentado(int $idEmpresa, int $idUsuario, array $data): int
    {
        if (!$this->repo->hayTablaPresentaciones()) {
            throw new \Exception('Falta ejecutar el SQL 2026-12-15_ats_presentaciones.sql para poder marcar el ATS como presentado.');
        }

        $mes  = str_pad((string) ((int) ($data['mes'] ?? 0)), 2, '0', STR_PAD_LEFT);
        $anio = (string) ((int) ($data['anio'] ?? 0));
        $reg  = [
            'mes'                => $mes,
            'anio'               => $anio,
            'fecha_presentacion' => trim((string) ($data['fecha_presentacion'] ?? '')),
            'numero_comprobante' => trim((string) ($data['numero_comprobante'] ?? '')) ?: null,
            'observacion'        => trim((string) ($data['observacion'] ?? '')) ?: null,
        ];
        (new \App\Rules\modulos\AtsPresentacionRules())->validar($reg);

        $ids = $this->idsGrupo($idEmpresa, $idUsuario);

        $this->repo->beginTransaction();
        try {
            // Dos marcas al mismo tiempo sobre el mismo periodo: ambas serían
            // «original». El candado ordena leer → decidir el tipo → insertar.
            $this->repo->getDb()->prepare("SELECT pg_advisory_xact_lock(hashtext(:k))")
                ->execute([':k' => 'ats_presentacion:' . min($ids) . ':' . $anio . ':' . $mes]);

            $previas = $this->repo->getPresentaciones($ids, $anio, $mes);
            $reg += [
                'id_empresa' => $idEmpresa,
                'semestral'  => !empty($data['semestral']),
                'tipo'       => $previas === [] ? 'original' : 'sustitutiva',
                'created_by' => $idUsuario,
            ];
            $id = $this->repo->insertPresentacion($reg);

            $this->log->registrar($idUsuario, $idEmpresa, 'marcar_presentado', 'ats_presentaciones', $id, null,
                $reg + ['periodo' => "{$mes}/{$anio}"]);

            $this->repo->commit();
            return $id;
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Quita la marca de presentado (eliminación lógica). */
    public function quitarPresentado(int $idEmpresa, int $idUsuario, int $id): void
    {
        $ids  = $this->idsGrupo($idEmpresa, $idUsuario);
        $this->repo->beginTransaction();
        try {
            $fila = $this->repo->getPresentacion($id, $ids);
            if ($fila === null) {
                throw new \Exception('La marca de presentado no existe o ya fue quitada.');
            }
            $this->repo->eliminarPresentacion($id, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'quitar_presentado', 'ats_presentaciones', $id, $fila, null);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Deja en la auditoría la descarga del XML o ZIP (para el aviso del periodo). */
    public function registrarDescarga(int $idEmpresa, int $idUsuario, string $nombre): void
    {
        if (!preg_match('/^AT(\d{2})(\d{4})\.(xml|zip)$/', $nombre, $m)) {
            return; // el Excel de revisión no cuenta como descarga del anexo
        }
        $this->log->registrar($idUsuario, $idEmpresa, 'descargar', 'ats', null, null,
            ['periodo' => "{$m[1]}/{$m[2]}", 'archivo' => $nombre]);
    }

    /** Empresas del mismo RUC accesibles al usuario (siempre incluye la activa). */
    private function idsGrupo(int $idEmpresa, int $idUsuario): array
    {
        $ids = $this->empresaRepo->getIdsGrupoRucAccesible($idEmpresa, $idUsuario);
        if (!in_array($idEmpresa, $ids, true)) {
            $ids[] = $idEmpresa;
        }
        return $ids;
    }

    public function rutaArchivo(int $idEmpresa, string $nombre): ?string
    {
        // Solo nombres con el patrón ATmmaaaa(_detalle).(xml|zip|xlsx)
        if (!preg_match('/^AT\d{6}(_detalle)?\.(xml|zip|xlsx)$/', $nombre)) {
            return null;
        }
        $ruta = $this->dirSalida($idEmpresa) . '/' . $nombre;
        return is_file($ruta) ? $ruta : null;
    }

    /** Directorio absoluto de salida del anexo (creándolo si no existe). */
    public function dirArchivos(int $idEmpresa): string
    {
        return $this->dirSalida($idEmpresa);
    }

    // ── normalización de un documento al formato SRI ─────────────────────────

    /**
     * @param array[] $terceros Filas de getReembolsoTercerosCompras() cuando la compra es
     *                          codDocReembolso=41: cada una es un <reembolso>.
     */
    private function mapearDocumento(array $doc, ?array $ret, array $pagos, array $terceros = []): array
    {
        $tipoComp = (string) $doc['tipo_comprobante'];
        // Factura de reembolso RECIBIDA (con terceros): el SRI la exige como tipo 41
        // «Comprobante de venta emitido por reembolso»; con tipo 01 rechaza el bloque
        // <reembolsos> ("debe ser de TIPO 41, 47 o 48").
        if ($terceros !== [] && $tipoComp === '01') {
            $tipoComp = '41';
            // El tipo 41 solo admite sustentos 01 a 07 (Tabla 4). El 08 es del
            // INTERMEDIARIO que pide el reembolso, no de quien lo recibe; el sistema
            // lo asignaba por error a estas compras. Se reporta el de por defecto y
            // se avisa para corregirlo en Compras.
            if (trim((string) ($doc['cod_sustento'] ?? '')) === '08') {
                $doc['cod_sustento'] = '';
                $doc['_sustento_08_reembolso'] = true;
            }
        }
        $tpIdProv = self::MAP_TP_ID_PROV[(string) $doc['tipo_id_proveedor']] ?? (string) $doc['tipo_id_proveedor'];

        $estab = str_pad(substr((string) $doc['establecimiento_prov'], 0, 3), 3, '0', STR_PAD_LEFT);
        $pto   = str_pad(substr((string) $doc['punto_emision_prov'], 0, 3), 3, '0', STR_PAD_LEFT);
        $sec   = str_pad((string) (int) $doc['secuencial_prov'], 9, '0', STR_PAD_LEFT);

        $baseGrav = (float) $doc['base_imponible_grav'];
        $base0    = (float) $doc['base_imponible_0'];
        $baseNoG  = (float) $doc['base_no_gra_iva'];
        $baseExe  = (float) $doc['base_imponible_exe'];
        $montoIceDoc = (float) $doc['monto_ice'];
        $montoIvaDoc = (float) $doc['monto_iva'];

        // Compra sin ninguna base de IVA en su detalle: el SRI la rechaza. Se deja
        // constancia para explicar la causa en las advertencias.
        if ($baseGrav <= 0 && $base0 <= 0 && $baseNoG <= 0 && $baseExe <= 0) {
            $serieDoc = "{$estab}-{$pto}-{$sec}";
            $this->sinBases[$tipoComp][$serieDoc] = $this->etiquetaDoc($serieDoc, $doc);
        }

        // Retenciones IVA por porcentaje + líneas AIR (Renta)
        $iva = ['10' => 0.0, '20' => 0.0, '30' => 0.0, '50' => 0.0, '70' => 0.0, '100' => 0.0];
        $air = [];
        $retDoc = null;
        // Tipo 41 (factura de reembolso recibida): el SRI no admite retenciones
        // ("No se debe reportar RETENCIONES para el TIPO DE COMPROBANTE [41]"); las
        // retenciones se hacen sobre los comprobantes de los terceros. Sin <air> ni
        // retención de IVA; si la compra tiene una registrada, se avisa.
        if ($tipoComp === '41') {
            if ($ret !== null) {
                $this->reembolsoConRetencion["{$estab}-{$pto}-{$sec}"] = $this->etiquetaDoc("{$estab}-{$pto}-{$sec}", $doc);
            }
            $ret = null;
        }
        if ($ret !== null) {
            foreach ($ret['lineas'] as $l) {
                $cod = strtoupper((string) $l['codigo_impuesto']);
                if ($cod === '2' || $cod === 'IVA') {
                    $p = (string) (int) round((float) $l['porcentaje_retener']);
                    if (isset($iva[$p])) {
                        $iva[$p] += (float) $l['valor_retenido'];
                    }
                } elseif ($cod === '1' || $cod === 'RENTA') {
                    $air[] = [
                        // Ficha técnica ATS: codRetAir = código de las Tablas 3.x del Catálogo ATS.
                        'codRetAir'     => (string) ($l['codigo_sri'] ?? $l['codigo_retencion']),
                        'baseImpAir'    => $this->money($l['base_imponible']),
                        'porcentajeAir' => $this->money($l['porcentaje_retener']),
                        'valRetAir'     => $this->money($l['valor_retenido']),
                    ];
                }
            }
            $retDoc = [
                'estab' => str_pad(substr((string) $ret['cab']['establecimiento'], 0, 3), 3, '0', STR_PAD_LEFT),
                'pto'   => str_pad(substr((string) $ret['cab']['punto_emision'], 0, 3), 3, '0', STR_PAD_LEFT),
                'sec'   => str_pad((string) (int) $ret['cab']['secuencial'], 9, '0', STR_PAD_LEFT),
                'aut'   => (string) ($ret['cab']['numero_autorizacion'] ?: '9999999999'),
                'fecha' => $this->fecha($ret['cab']['fecha_emision']),
            ];

            // La retención declara en su XML la fecha del documento que sustenta
            // (fechaEmisionDocSustento). Si no es la fecha real de la compra o
            // liquidación, el comprobante de retención no cuadra con su sustento
            // (Reglamento de Comprobantes de Venta y Retención). El ATS reporta la
            // fecha real, así que solo se avisa para corregirlo en el origen.
            $fechaSustRet = substr((string) ($ret['cab']['fecha_emision_doc_sustento'] ?? ''), 0, 10);
            $fechaDocReal = substr((string) $doc['fecha_emision'], 0, 10);
            if ($fechaSustRet !== '' && $fechaDocReal !== '' && $fechaSustRet !== $fechaDocReal) {
                $this->retFechaSustentoDistinta["{$estab}-{$pto}-{$sec}"] = sprintf(
                    '%s: la retención %s-%s-%s dice %s y el documento es del %s',
                    $this->etiquetaDoc("{$estab}-{$pto}-{$sec}", $doc),
                    $retDoc['estab'], $retDoc['pto'], $retDoc['sec'],
                    $this->fecha($fechaSustRet),
                    $this->fecha($fechaDocReal)
                );
            }
        }

        // Si no hubo retención de Renta, reportar la base como "no sujeta" (332),
        // salvo en notas de crédito (04) y en pagos al exterior: el 332 es un
        // concepto de "pago a residente" y el SRI lo rechaza con pagoLocExt = 02
        // ("no es válido para tipo de pago"). Para no residentes no existe un
        // concepto equivalente; la compra necesita su retención con un código 5xx
        // (aunque sea al 0%) y el validador lo avisa.
        $esPagoExterior = (string) ($doc['pago_loc_ext'] ?? '01') === '02';
        $conceptoExt    = \App\Helpers\ConceptosRentaExterior::normalizar($doc['cod_ret_air_exterior'] ?? null);
        if ($air === [] && !in_array($tipoComp, ['04', '41'], true) && $esPagoExterior && $conceptoExt !== null) {
            // Pago al exterior sin retención: el usuario eligió en el documento el
            // concepto de pago a no residentes (p. ej. 501 con convenio de doble
            // tributación). Se reporta como el 332: base del documento, 0 % y 0,00.
            $baseNoRet = $baseGrav + $base0 + $baseNoG + $baseExe;
            if ($baseNoRet > 0) {
                $air[] = [
                    'codRetAir'     => $conceptoExt,
                    'baseImpAir'    => $this->money($baseNoRet),
                    'porcentajeAir' => '0',
                    'valRetAir'     => '0.00',
                ];
            }
        } elseif ($air === [] && !in_array($tipoComp, ['04', '41'], true) && !$esPagoExterior) {
            $baseNoRet = $baseGrav + $base0 + $baseNoG + $baseExe;
            if ($baseNoRet > 0) {
                $air[] = [
                    'codRetAir'     => '332',
                    'baseImpAir'    => $this->money($baseNoRet),
                    'porcentajeAir' => '0',
                    'valRetAir'     => '0.00',
                ];
            }
        }

        // Proveedor identificado con pasaporte / identificación del exterior
        // (tpIdProv = 03): el SRI exige SIEMPRE el tipo de proveedor y su razón o
        // denominación social, sea cual sea el tipo de comprobante. Antes solo se
        // emitían en liquidaciones de compra (03), y una factura del exterior
        // (tipo 15) se rechazaba con "No se ha especificado el TIPO DE PROVEEDOR
        // de la compra, cuando el proveedor es un sujeto con PASAPORTE" y "debe
        // indicar la razón o denominación social del proveedor".
        $tipoProv = null;
        $denoProv = null;
        if ($tpIdProv === '03') {
            $tipoProv = $this->tipoProvAts($doc['prov_tipo_empresa'] ?? null);
            $denoProv = $this->limpiar(mb_strtoupper((string) $doc['prov_razon_social'], 'UTF-8'));
        }

        $fechaReg = $this->fecha($doc['fecha_registro']);

        return [
            // Campos de apoyo (ignorados por el XML; usados por el Excel/resumen)
            '_id'              => (int) $doc['id'],
            '_origen'          => (string) $doc['origen'],
            '_proveedor'       => (string) $doc['prov_razon_social'],
            '_importeTotal'    => (float) $doc['importe_total'],

            'codSustento'      => $this->resolverSustento($doc, $tipoComp, "{$estab}-{$pto}-{$sec}"),
            'tpIdProv'         => $tpIdProv,
            'idProv'           => (string) $doc['prov_identificacion'],
            'tipoComprobante'  => $tipoComp,
            'tipoProv'         => $tipoProv,
            'denoProv'         => $denoProv,
            'parteRel'         => $this->parteRel($doc),
            'fechaRegistro'    => $fechaReg,
            'establecimiento'  => $estab,
            'puntoEmision'     => $pto,
            'secuencial'       => $sec,
            'fechaEmision'     => $this->fecha($doc['fecha_emision']),
            'autorizacion'     => (string) ($doc['numero_autorizacion'] ?: '9999999999'),
            'baseNoGraIva'     => $this->money($baseNoG),
            'baseImponible'    => $this->money($base0),
            'baseImpGrav'      => $this->money($baseGrav),
            'baseImpExe'       => $this->money($baseExe),
            'montoIce'         => $this->money($montoIceDoc),
            'montoIva'         => $this->money($montoIvaDoc),
            'valRetBien10'     => $this->money($iva['10']),
            'valRetServ20'     => $this->money($iva['20']),
            'valorRetBienes'   => $this->money($iva['30']),
            'valRetServ50'     => $this->money($iva['50']),
            'valorRetServicios'=> $this->money($iva['70']),
            'valRetServ100'    => $this->money($iva['100']),
            'pagoExterior'     => $this->pagoExterior($doc),
            'formasDePago'     => $this->formasDePago($doc, $pagos, $tipoComp, "{$estab}-{$pto}-{$sec}"),
            'air'              => $air,
            'retencionDoc'     => $retDoc,
            'docModificado'    => $this->docModificado($doc, $tipoComp),
            'reembolsos'       => array_map(fn (array $t) => $this->mapearReembolso($t), $terceros),
            // Suma de las bases de todos los terceros reembolsados (0.00 si no hay).
            'totbasesImpReemb' => $this->money(array_sum(array_map(
                fn (array $t) => (float) $t['base_imponible_reemb'] + (float) $t['base_imp_grav_reemb']
                               + (float) $t['base_no_gra_iva_reemb'] + (float) $t['base_imp_exe_reemb'],
                $terceros
            ))),
        ];
    }

    /**
     * Sub-bloque *Reemb del ATS-Compras (sustento 08, codDocReembolso=41).
     * SIN VALIDAR contra el XSD real del ATS (no está disponible en este proyecto):
     * revisar con el contador antes de presentar el anexo.
     */
    private function mapearReembolso(array $t): array
    {
        return [
            'tipoComprobanteReemb' => str_pad((string) ($t['cod_doc_reembolso'] ?? '01'), 2, '0', STR_PAD_LEFT),
            'tpIdProvReemb'        => self::MAP_TP_ID_PROV[(string) $t['tipo_identificacion_proveedor_reembolso']] ?? (string) $t['tipo_identificacion_proveedor_reembolso'],
            'idProvReemb'          => (string) $t['identificacion_proveedor_reembolso'],
            'establecimientoReemb' => str_pad(substr((string) $t['estab_doc_reembolso'], 0, 3), 3, '0', STR_PAD_LEFT),
            'puntoEmisionReemb'    => str_pad(substr((string) $t['pto_emi_doc_reembolso'], 0, 3), 3, '0', STR_PAD_LEFT),
            'secuencialReemb'      => str_pad((string) (int) $t['secuencial_doc_reembolso'], 9, '0', STR_PAD_LEFT),
            'fechaEmisionReemb'    => $this->fecha($t['fecha_emision_doc_reembolso']),
            'autorizacionReemb'    => (string) ($t['numero_autorizacion_doc_reemb'] ?: '9999999999'),
            'baseImponibleReemb'   => $this->money($t['base_imponible_reemb']),
            'baseImpGravReemb'     => $this->money($t['base_imp_grav_reemb']),
            'baseNoGraIvaReemb'    => $this->money($t['base_no_gra_iva_reemb']),
            'baseImpExeReemb'      => $this->money($t['base_imp_exe_reemb']),
            'totbasesImpReemb'     => $this->money(
                (float) $t['base_imponible_reemb'] + (float) $t['base_imp_grav_reemb']
                + (float) $t['base_no_gra_iva_reemb'] + (float) $t['base_imp_exe_reemb']
            ),
            'montoIceReemb'        => '0.00',
            'montoIvaRemb'         => $this->money($t['monto_iva_reemb']),
        ];
    }

    /** Agrupa las filas de getReembolsoTercerosCompras() por id_compra. */
    private function indexarReembolsoTerceros(array $filas): array
    {
        $idx = [];
        foreach ($filas as $f) {
            $idx[(int) $f['id_compra']][] = $f;
        }
        return $idx;
    }

    /**
     * tpIdCliente del ATS a partir de `clientes.tipo_id` (ver MAP_TP_ID_CLIENTE).
     * Si el código no está en el catálogo — fichas antiguas o importadas con un
     * valor fuera de tabla — se deduce de la identificación en lugar de copiarlo
     * tal cual al XML: 13 dígitos = RUC (04), 10 dígitos = cédula (05) y
     * cualquier otro formato = pasaporte / identificación del exterior (06).
     */
    private function tpIdClienteAts($tipoId, string $identificacion): string
    {
        $tp = str_pad(trim((string) $tipoId), 2, '0', STR_PAD_LEFT);
        if (isset(self::MAP_TP_ID_CLIENTE[$tp])) {
            return self::MAP_TP_ID_CLIENTE[$tp];
        }

        $id = trim($identificacion);
        if ($id === '9999999999999') {
            return '07';
        }
        if (ctype_digit($id)) {
            if (strlen($id) === 13) {
                return '04';
            }
            if (strlen($id) === 10) {
                return '05';
            }
        }
        return '06';
    }

    /**
     * tipoProv del ATS: 01 persona natural, 02 sociedad. Se deriva de
     * `proveedores.tipo_empresa` (1 PN, 2 PN obligada a llevar contabilidad,
     * 3 sociedad, 4 contribuyente especial, 5 sector público). Antes se emitía
     * el id de esa tabla con relleno de ceros, así que una sociedad salía como
     * '03' — un código que no existe en la tabla del SRI.
     */
    private function tipoProvAts($tipoEmpresa): string
    {
        return in_array((int) $tipoEmpresa, [3, 4, 5], true) ? '02' : '01';
    }

    /**
     * codSustento del documento. El sustento tributario es una decisión contable:
     * se reporta el que tenga registrado la compra. Cuando el documento no lo
     * tiene (compras cargadas desde el XML del SRI o migradas), se asume uno que
     * el SRI ADMITA para ese tipo de comprobante y se deja constancia en las
     * advertencias. Antes se asumía siempre '01', que el SRI rechaza en los tipos
     * donde no aplica: "El CÓDIGO DE SUSTENTO TRIBUTARIO reportado [01] no es
     * permitido para COMPRAS con comprobantes de TIPO [15]".
     */
    private function resolverSustento(array $doc, string $tipoComp, string $serie): string
    {
        $cod = trim((string) ($doc['cod_sustento'] ?? ''));
        if ($cod !== '') {
            return str_pad($cod, 2, '0', STR_PAD_LEFT);
        }

        $asumido = $this->sustentoPorDefecto($tipoComp);
        // Factura de reembolso recibida que tenía el 08 (no admitido en el tipo 41):
        // aviso propio, porque sí tenía sustento, solo que no el correcto.
        if (!empty($doc['_sustento_08_reembolso'])) {
            $this->reembolsoSustento08[$serie] = $this->etiquetaDoc($serie, $doc);
            return $asumido;
        }
        // Indexado por serie: una compra con varios terceros reembolsados se mapea
        // una vez por tercero y no debe contarse varias veces en el aviso.
        $this->sinSustento[$tipoComp][$serie] = ['serie' => $this->etiquetaDoc($serie, $doc), 'asumido' => $asumido];
        return $asumido;
    }

    /**
     * Primer código de sustento que el catálogo admite para ese tipo de
     * comprobante, prefiriendo '01' (crédito tributario de IVA) cuando aplica.
     * Si el catálogo no se pudo cargar, mantiene el '01' histórico.
     */
    private function sustentoPorDefecto(string $tipoComp): string
    {
        $candidatos = [];
        foreach ($this->sustentoTipos as $cod => $tipos) {
            if (in_array($tipoComp, $tipos, true)) {
                $candidatos[] = $cod;
            }
        }
        if ($candidatos === [] || in_array('01', $candidatos, true)) {
            return '01';
        }
        sort($candidatos);
        return $candidatos[0];
    }

    /**
     * Bloque <pagoExterior>: pago local (01) o al exterior (02) con el país, el
     * convenio de doble tributación y la sujeción a retención. Los tres últimos
     * se reportan como "NA" cuando el pago es local, que es como el SRI espera
     * un bloque de pago nacional.
     *
     * Los datos se capturan en la pestaña "Pago al exterior" del módulo Compras y
     * en la subpestaña del mismo nombre de Liquidaciones de Compra. Un documento
     * anterior a esos campos llega sin ellos y se reporta como pago local.
     *
     * @return array{pagoLocExt:string, tipoRegi?:string, paisEfecPagoGen?:string,
     *               paisEfecPago:string, aplicConvDobTrib:string, pagExtSujRetNorLeg:string}
     */
    private function pagoExterior(array $doc): array
    {
        $esExterior = (string) ($doc['pago_loc_ext'] ?? '01') === '02';
        if (!$esExterior) {
            return [
                'pagoLocExt'         => '01',
                'paisEfecPago'       => 'NA',
                'aplicConvDobTrib'   => 'NA',
                'pagExtSujRetNorLeg' => 'NA',
            ];
        }

        // Ficha ATS: con pago a no residente el tipo de régimen fiscal del exterior
        // (Tabla 19) es obligatorio, y el país va además en el campo de ese régimen.
        // El sistema no captura régimen: se reporta 01 (régimen general), que es el
        // caso común; paraíso fiscal (02) y régimen preferente (03) piden otro
        // catálogo de países (Tabla 17) o la denominación del régimen.
        $pais = trim((string) ($doc['cod_pais_pago'] ?? '')) ?: 'NA';
        return [
            'pagoLocExt'         => '02',
            'tipoRegi'           => '01',
            'paisEfecPagoGen'    => $pais,
            'paisEfecPago'       => $pais,
            'aplicConvDobTrib'   => trim((string) ($doc['aplic_conv_dob_trib'] ?? '')) ?: 'NA',
            // Ficha ATS: solo se reporta cuando NO aplica convenio; con convenio va "NA".
            'pagExtSujRetNorLeg' => trim((string) ($doc['aplic_conv_dob_trib'] ?? '')) === 'SI'
                ? 'NA'
                : (trim((string) ($doc['pag_ext_suj_ret_nor_leg'] ?? '')) ?: 'NA'),
        ];
    }

    private function parteRel(array $doc): string
    {
        $rel = $doc['prov_relacionado'] ?? $doc['parte_relacionada'] ?? false;
        $rel = in_array($rel, [true, 't', 'true', '1', 1], true);
        return $rel ? 'SI' : 'NO';
    }

    /**
     * Formas de pago: obligatorias desde el umbral del período (USD 500 desde 2024;
     * USD 1000 antes), salvo en notas de crédito (04). Antes, una compra sin formas de
     * pago registradas salía sin el bloque aunque superara el umbral y el SRI la
     * rechazaba (caso típico: notas de débito, cuyo XML muchas veces no trae <pagos>;
     * para ellas pagosDesdeModificado() ya tomó las de la factura que modifican). Si
     * aun así no hay ninguna, se reporta 20 (otros con utilización del sistema
     * financiero) y se advierte para completarla en Compras.
     */
    private function formasDePago(array $doc, array $pagos, string $tipoComp, string $serie): array
    {
        if ($tipoComp === '04') {
            return [];
        }
        $anio = (int) date('Y', strtotime((string) $doc['fecha_emision']));
        $umbral = $anio >= 2024 ? 500.0 : 1000.0;
        if ((float) $doc['importe_total'] < $umbral) {
            return [];
        }
        if ($pagos === []) {
            $this->sinFormaPago[$tipoComp][$serie] = $this->etiquetaDoc($serie, $doc);
            return ['20'];
        }
        $codigos = [];
        foreach ($pagos as $p) {
            $cod = str_pad((string) (int) $p['forma_pago'], 2, '0', STR_PAD_LEFT);
            if (!in_array($cod, $codigos, true)) {
                $codigos[] = $cod;
            }
        }
        return $codigos;
    }

    /**
     * Documento modificado (solo notas de crédito/débito 04/05).
     * Best-effort: parsea el número "EEE-PPP-SSSSSSSSS" de documento_modificado.
     *
     * autModificado es la autorización del comprobante MODIFICADO (ficha del ATS), que
     * AtsRepository::getCompras() busca registrado en Compras. Antes se reportaba la
     * autorización de la propia nota. Si no está registrado (o no tiene autorización) va
     * AtsValidatorService::AUT_MODIFICADO_SIN_REGISTRO y el validador lo advierte.
     *
     * docModificado es el tipo de ese comprobante: el del registrado, si no el
     * codDocModificado del XML del SRI y, en último caso, '01' (factura).
     */
    private function docModificado(array $doc, string $tipoComp): ?array
    {
        if (!in_array($tipoComp, ['04', '05'], true) || empty($doc['documento_modificado'])) {
            return null;
        }
        $num = preg_replace('/\s+/', '', (string) $doc['documento_modificado']);
        $partes = explode('-', $num);
        if (count($partes) < 3) {
            return null;
        }
        $autMod  = trim((string) ($doc['mod_numero_autorizacion'] ?? ''));
        $tipoMod = trim((string) ($doc['mod_tipo_comprobante'] ?? ''))
            ?: trim((string) ($doc['cod_doc_modificado_xml'] ?? ''))
            ?: '01';
        return [
            'docModificado'    => str_pad($tipoMod, 2, '0', STR_PAD_LEFT),
            'estabModificado'  => str_pad(substr($partes[0], 0, 3), 3, '0', STR_PAD_LEFT),
            'ptoEmiModificado' => str_pad(substr($partes[1], 0, 3), 3, '0', STR_PAD_LEFT),
            'secModificado'    => str_pad((string) (int) $partes[2], 9, '0', STR_PAD_LEFT),
            'autModificado'    => $autMod !== '' ? $autMod : AtsValidatorService::AUT_MODIFICADO_SIN_REGISTRO,
        ];
    }

    // ── índices auxiliares ───────────────────────────────────────────────────

    /** Agrupa las filas planas cabecera+detalle por id de documento. */
    private function indexarRetenciones(array $filas): array
    {
        $idx = [];
        foreach ($filas as $f) {
            $idDoc = (int) $f['id_documento'];
            if (!isset($idx[$idDoc])) {
                $idx[$idDoc] = [
                    'cab'    => [
                        'establecimiento'     => $f['establecimiento'],
                        'punto_emision'       => $f['punto_emision'],
                        'secuencial'          => $f['secuencial'],
                        'numero_autorizacion' => $f['numero_autorizacion'],
                        'fecha_emision'       => $f['fecha_emision'],
                        'fecha_emision_doc_sustento' => $f['fecha_emision_doc_sustento'] ?? null,
                    ],
                    'lineas' => [],
                ];
            }
            $idx[$idDoc]['lineas'][] = $f;
        }
        return $idx;
    }

    private function indexarPagos(array $filas): array
    {
        $idx = [];
        foreach ($filas as $f) {
            $idx[(int) $f['id_documento']][] = $f;
        }
        return $idx;
    }

    // ── utilidades ───────────────────────────────────────────────────────────

    private function rangoFechas(string $mes, string $anio, bool $semestral): array
    {
        if ($semestral && $mes === '06') {
            return ["$anio-01-01", "$anio-06-30"];
        }
        if ($semestral && $mes === '12') {
            return ["$anio-07-01", "$anio-12-31"];
        }
        $ini = "$anio-$mes-01";
        $fin = date('Y-m-t', strtotime($ini));
        return [$ini, $fin];
    }

    private function money($v): string
    {
        return number_format((float) $v, 2, '.', '');
    }

    private function fecha($v): string
    {
        if (empty($v)) {
            return '';
        }
        $ts = strtotime((string) $v);
        return $ts ? date('d/m/Y', $ts) : '';
    }

    /**
     * Normaliza razón social / denominación para el SRI: solo letras, números y
     * espacios (la ficha pide "letras y números, sin caracteres ni símbolos
     * extraños"). Se quitan acentos, puntos, comas, guiones, &, etc.
     * Ej.: "CMG BUSINESS ADMINISTRATION S.A.S." → "CMG BUSINESS ADMINISTRATION SAS".
     */
    private function limpiar(string $s): string
    {
        $s = strtr($s, [
            'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'Ü' => 'U',
        ]);
        $s = preg_replace('/[^A-Z0-9 ]/', ' ', $s) ?? $s;
        return trim(preg_replace('/\s+/', ' ', $s) ?? $s);
    }

    private function dirSalida(int $idEmpresa): string
    {
        $base = dirname(MVC_APP) . '/storage/ats/' . $idEmpresa;
        if (!is_dir($base)) {
            @mkdir($base, 0775, true);
        }
        return $base;
    }

    private function comprimir(string $rutaXml, string $rutaZip, string $nombreInterno): void
    {
        if (!class_exists('ZipArchive')) {
            return;
        }
        $zip = new \ZipArchive();
        if ($zip->open($rutaZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
            $zip->addFile($rutaXml, $nombreInterno);
            $zip->close();
        }
    }
}
