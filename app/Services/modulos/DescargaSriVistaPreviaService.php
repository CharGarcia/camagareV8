<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\DetalleAdicionalXmlHelper;
use App\Helpers\SriIvaHelper;
use App\repositories\modulos\DocumentoIgnoradoRepository;
use App\repositories\modulos\EmpresaRepository;
use SimpleXMLElement;

/**
 * Vista previa de un comprobante electrónico consultado por clave de acceso
 * (Descargas SRI → pestaña «Por Clave de Acceso»).
 *
 * Solo LEE el XML autorizado del SRI y lo convierte en una estructura para
 * mostrar en el modal: cabecera, emisor, receptor, detalle, impuestos, pagos,
 * retenciones e información adicional. No escribe nada en la base de datos;
 * el registro lo hace después DocumentoAutomatedRegisterService si el usuario
 * pulsa «Registrar».
 */
class DescargaSriVistaPreviaService
{
    private const TIPOS = [
        '01' => 'Factura',
        '03' => 'Liquidación de Compra',
        '04' => 'Nota de Crédito',
        '05' => 'Nota de Débito',
        '06' => 'Guía de Remisión',
        '07' => 'Comprobante de Retención',
    ];

    /** Tipos que el registro automático sabe guardar. */
    private const TIPOS_REGISTRABLES = ['01', '03', '04', '05', '07'];

    private const FORMAS_PAGO = [
        '01' => 'Sin utilización del sistema financiero',
        '15' => 'Compensación de deudas',
        '16' => 'Tarjeta de débito',
        '17' => 'Dinero electrónico',
        '18' => 'Tarjeta prepago',
        '19' => 'Tarjeta de crédito',
        '20' => 'Otros con utilización del sistema financiero',
        '21' => 'Endoso de títulos',
    ];

    private EmpresaRepository $empresaRepo;
    private DocumentoIgnoradoRepository $ignoradoRepo;

    public function __construct()
    {
        $this->empresaRepo  = new EmpresaRepository();
        $this->ignoradoRepo = new DocumentoIgnoradoRepository();
    }

    /**
     * @param string $xmlSobre Sobre de autorización tal como lo entrega SriService.
     * @throws \RuntimeException si el XML no es un comprobante válido del SRI.
     */
    public function leer(string $xmlSobre, int $idEmpresa): array
    {
        [$comp, $numAut, $fechaAut] = $this->desenvolver($xmlSobre);

        $it     = $comp->infoTributaria;
        $codDoc = (string) $it->codDoc;
        $info   = $this->nodoInfo($comp);

        $cabecera = [
            'cod_doc'             => $codDoc,
            'tipo_nombre'         => self::TIPOS[$codDoc] ?? 'Documento',
            'numero'              => (string) $it->estab . '-' . (string) $it->ptoEmi . '-' . (string) $it->secuencial,
            'clave_acceso'        => (string) $it->claveAcceso,
            'numero_autorizacion' => $numAut !== '' ? $numAut : (string) $it->claveAcceso,
            'fecha_autorizacion'  => $this->formatoFechaHora($fechaAut),
            'fecha_emision'       => (string) ($info->fechaEmision ?? ''),
            'ambiente'            => ((string) $it->ambiente === '1') ? 'Pruebas' : 'Producción',
            'periodo_fiscal'      => (string) ($info->periodoFiscal ?? ''),
            'moneda'              => (string) ($info->moneda ?? 'DOLAR'),
        ];

        $emisor = [
            'razon_social'          => (string) $it->razonSocial,
            'nombre_comercial'      => (string) ($it->nombreComercial ?? ''),
            'ruc'                   => (string) $it->ruc,
            'dir_matriz'            => (string) ($it->dirMatriz ?? ''),
            'dir_establecimiento'   => (string) ($info->dirEstablecimiento ?? ''),
            'obligado_contabilidad' => (string) ($info->obligadoContabilidad ?? ''),
            'contribuyente_especial'=> (string) ($info->contribuyenteEspecial ?? ''),
            'agente_retencion'      => (string) ($it->agenteRetencion ?? ''),
            'regimen'               => (string) ($it->contribuyenteRimpe ?? ''),
        ];

        $receptor = $this->receptor($codDoc, $info, $comp);

        // Documento modificado (NC / ND)
        $docModificado = null;
        if (isset($info->numDocModificado)) {
            $docModificado = [
                'tipo'   => self::TIPOS[(string) ($info->codDocModificado ?? '')] ?? (string) ($info->codDocModificado ?? ''),
                'numero' => (string) $info->numDocModificado,
                'fecha'  => (string) ($info->fechaEmisionDocSustento ?? ''),
                'motivo' => (string) ($info->motivo ?? ''),
            ];
        }

        $detalles    = $this->detalles($codDoc, $comp);
        $retenciones = $codDoc === '07' ? $this->retenciones($comp) : [];
        $impuestos   = $this->impuestosTotales($codDoc, $info);
        $pagos       = $this->pagos($info);

        $infoAdicional = [];
        if (isset($comp->infoAdicional->campoAdicional)) {
            foreach ($comp->infoAdicional->campoAdicional as $campo) {
                $infoAdicional[] = ['nombre' => (string) $campo['nombre'], 'valor' => (string) $campo];
            }
        }

        $totales = [
            'subtotal'  => (float) ($info->totalSinImpuestos ?? 0),
            'descuento' => (float) ($info->totalDescuento ?? 0),
            'propina'   => (float) ($info->propina ?? 0),
            'total'     => $this->total($codDoc, $info, $retenciones),
        ];

        return [
            'cabecera'       => $cabecera,
            'emisor'         => $emisor,
            'receptor'       => $receptor,
            'doc_modificado' => $docModificado,
            'detalles'       => $detalles,
            'retenciones'    => $retenciones,
            'impuestos'      => $impuestos,
            'pagos'          => $pagos,
            'info_adicional' => $infoAdicional,
            'totales'        => $totales,
            'relacion'       => $this->relacionConEmpresa($codDoc, $emisor['ruc'], $receptor, $idEmpresa, (string) $it->claveAcceso),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────

    /** Devuelve [comprobante, numeroAutorizacion, fechaAutorizacion]. */
    private function desenvolver(string $xmlSobre): array
    {
        $xmlSobre = trim($xmlSobre, "\xEF\xBB\xBF \t\n\r\0\x0B");
        $prev = libxml_use_internal_errors(true);
        try {
            $obj = simplexml_load_string($xmlSobre);
            if ($obj === false) {
                throw new \RuntimeException('El XML del comprobante no es válido.');
            }

            $numAut = '';
            $fechaAut = '';
            $na = $obj->xpath('//numeroAutorizacion');
            if ($na) $numAut = trim((string) $na[0]);
            $fa = $obj->xpath('//fechaAutorizacion');
            if ($fa) $fechaAut = trim((string) $fa[0]);

            $comp = $obj;
            if (!isset($obj->infoTributaria)) {
                $nodo = $obj->xpath('//comprobante');
                $inner = $nodo ? trim((string) $nodo[0]) : '';
                if ($inner !== '') {
                    $innerObj = simplexml_load_string(trim($inner, "\xEF\xBB\xBF \t\n\r\0\x0B"));
                    if ($innerObj !== false) {
                        $comp = $innerObj;
                    }
                }
            }
            if (!isset($comp->infoTributaria)) {
                throw new \RuntimeException('El XML no tiene el formato de un comprobante del SRI.');
            }
            return [$comp, $numAut, $fechaAut];
        } finally {
            libxml_use_internal_errors($prev);
        }
    }

    private function nodoInfo(SimpleXMLElement $comp): SimpleXMLElement
    {
        foreach ($comp->children() as $child) {
            $n = $child->getName();
            if (str_starts_with($n, 'info') && $n !== 'infoTributaria' && $n !== 'infoAdicional') {
                return $child;
            }
        }
        return new SimpleXMLElement('<info/>');
    }

    private function receptor(string $codDoc, SimpleXMLElement $info, SimpleXMLElement $comp): array
    {
        return match ($codDoc) {
            '03' => [
                'etiqueta'       => 'Proveedor',
                'razon_social'   => (string) ($info->razonSocialProveedor ?? ''),
                'identificacion' => (string) ($info->identificacionProveedor ?? ''),
                'direccion'      => (string) ($info->direccionProveedor ?? ''),
            ],
            '06' => [
                'etiqueta'       => 'Transportista',
                'razon_social'   => (string) ($info->razonSocialTransportista ?? ''),
                'identificacion' => (string) ($info->rucTransportista ?? ''),
                'direccion'      => (string) ($info->dirPartida ?? ''),
            ],
            '07' => [
                'etiqueta'       => 'Sujeto retenido',
                'razon_social'   => (string) ($info->razonSocialSujetoRetenido ?? ''),
                'identificacion' => (string) ($info->identificacionSujetoRetenido ?? ''),
                'direccion'      => '',
            ],
            default => [
                'etiqueta'       => 'Comprador',
                'razon_social'   => (string) ($info->razonSocialComprador ?? ''),
                'identificacion' => (string) ($info->identificacionComprador ?? ''),
                'direccion'      => (string) ($info->direccionComprador ?? ''),
            ],
        };
    }

    private function detalles(string $codDoc, SimpleXMLElement $comp): array
    {
        $out = [];

        // Nota de débito: <motivos><motivo> en lugar de detalle.
        if ($codDoc === '05') {
            foreach ($comp->motivos->motivo ?? [] as $m) {
                $valor = (float) $m->valor;
                $out[] = [
                    'codigo' => '', 'descripcion' => (string) $m->razon, 'adicional' => '',
                    'cantidad' => '1', 'precio_unitario' => $valor, 'descuento' => 0.0,
                    'subtotal' => $valor, 'iva' => '',
                ];
            }
            return $out;
        }

        // Guía de remisión: destinatarios > destinatario > detalles > detalle.
        if ($codDoc === '06') {
            foreach ($comp->destinatarios->destinatario ?? [] as $dest) {
                foreach ($dest->detalles->detalle ?? [] as $d) {
                    $out[] = [
                        'codigo' => (string) ($d->codigoInterno ?? ''),
                        'descripcion' => (string) $d->descripcion,
                        'adicional' => 'Destino: ' . (string) ($dest->razonSocialDestinatario ?? ''),
                        'cantidad' => trim((string) $d->cantidad), 'precio_unitario' => null,
                        'descuento' => null, 'subtotal' => null, 'iva' => '',
                    ];
                }
            }
            return $out;
        }

        foreach ($comp->detalles->detalle ?? [] as $d) {
            $codigo = trim((string) ($d->codigoPrincipal ?? ''));
            if ($codigo === '') $codigo = trim((string) ($d->codigoInterno ?? ''));

            $iva = [];
            foreach ($d->impuestos->impuesto ?? [] as $imp) {
                $iva[] = $this->etiquetaImpuesto((string) $imp->codigo, (string) $imp->codigoPorcentaje, (string) ($imp->tarifa ?? ''));
            }

            $out[] = [
                'codigo'          => $codigo,
                'descripcion'     => (string) $d->descripcion,
                'adicional'       => DetalleAdicionalXmlHelper::texto($d),
                'cantidad'        => trim((string) $d->cantidad),
                'precio_unitario' => (float) ($d->precioUnitario ?? 0),
                'descuento'       => (float) ($d->descuento ?? 0),
                'subtotal'        => (float) ($d->precioTotalSinImpuesto ?? 0),
                'iva'             => implode(', ', $iva),
            ];
        }
        return $out;
    }

    private function retenciones(SimpleXMLElement $comp): array
    {
        $out = [];
        $linea = function (SimpleXMLElement $imp, string $tipoDoc, string $numDoc, string $fechaDoc): array {
            $cod = (string) $imp->codigo;
            return [
                'impuesto'        => $cod === '1' ? 'Renta' : ($cod === '2' ? 'IVA' : ($cod === '6' ? 'ISD' : $cod)),
                'codigo'          => (string) $imp->codigoRetencion,
                'base_imponible'  => (float) $imp->baseImponible,
                'porcentaje'      => (float) $imp->porcentajeRetener,
                'valor'           => (float) $imp->valorRetenido,
                'doc_sustento'    => trim((self::TIPOS[$tipoDoc] ?? $tipoDoc) . ' ' . $this->formatoNumDoc($numDoc)),
                'fecha_sustento'  => $fechaDoc,
            ];
        };

        // Versión 1.0.0
        foreach ($comp->impuestos->impuesto ?? [] as $imp) {
            $out[] = $linea($imp, (string) ($imp->codDocSustento ?? ''), (string) ($imp->numDocSustento ?? ''), (string) ($imp->fechaEmisionDocSustento ?? ''));
        }
        // Versión 2.0.0
        foreach ($comp->docsSustento->docSustento ?? [] as $doc) {
            foreach ($doc->retenciones->retencion ?? [] as $imp) {
                $out[] = $linea($imp, (string) ($doc->codDocSustento ?? ''), (string) ($doc->numDocSustento ?? ''), (string) ($doc->fechaEmisionDocSustento ?? ''));
            }
        }
        return $out;
    }

    private function impuestosTotales(string $codDoc, SimpleXMLElement $info): array
    {
        $nodos = [];
        if (isset($info->totalConImpuestos->totalImpuesto)) {
            $nodos = $info->totalConImpuestos->totalImpuesto;
        } elseif (isset($info->impuestos->impuesto)) { // nota de débito
            $nodos = $info->impuestos->impuesto;
        }

        $out = [];
        foreach ($nodos as $imp) {
            $out[] = [
                'nombre' => $this->etiquetaImpuesto((string) $imp->codigo, (string) $imp->codigoPorcentaje, (string) ($imp->tarifa ?? '')),
                'base'   => (float) $imp->baseImponible,
                'valor'  => (float) $imp->valor,
            ];
        }
        return $out;
    }

    private function pagos(SimpleXMLElement $info): array
    {
        $out = [];
        foreach ($info->pagos->pago ?? [] as $p) {
            $cod = (string) $p->formaPago;
            $plazo = trim((string) ($p->plazo ?? ''));
            $out[] = [
                'forma_pago' => $cod . ' - ' . (self::FORMAS_PAGO[$cod] ?? 'Otra'),
                'total'      => (float) $p->total,
                'plazo'      => $plazo !== '' ? $plazo . ' ' . (string) ($p->unidadTiempo ?? 'días') : '',
            ];
        }
        return $out;
    }

    private function total(string $codDoc, SimpleXMLElement $info, array $retenciones): float
    {
        return match ($codDoc) {
            '04'    => (float) ($info->valorModificacion ?? 0),
            '05'    => (float) ($info->valorTotal ?? 0),
            '07'    => round(array_sum(array_column($retenciones, 'valor')), 2),
            '06'    => 0.0,
            default => (float) ($info->importeTotal ?? 0),
        };
    }

    private function etiquetaImpuesto(string $codigo, string $codPct, string $tarifa): string
    {
        if ($codigo === '3') return 'ICE';
        if ($codigo === '5') return 'IRBPNR';
        if ($codigo !== '2') return 'Impuesto ' . $codigo;

        if ($codPct === '6') return 'IVA No objeto';
        if ($codPct === '7') return 'IVA Exento';
        $pct = SriIvaHelper::porcentajeDesdeCodigo($codPct);
        if ($pct === null && $tarifa !== '') $pct = (float) $tarifa;
        return 'IVA ' . ($pct === null ? '' : rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.') . '%');
    }

    private function formatoNumDoc(string $num): string
    {
        $num = preg_replace('/\D/', '', $num) ?? '';
        if (strlen($num) === 15) {
            return substr($num, 0, 3) . '-' . substr($num, 3, 3) . '-' . substr($num, 6);
        }
        return $num;
    }

    /** Formato d-m-Y H:i:s (§9) de la fecha de autorización del SRI. */
    private function formatoFechaHora(string $fecha): string
    {
        if ($fecha === '') return '';
        $ts = strtotime($fecha);
        return $ts ? date('d-m-Y H:i:s', $ts) : $fecha;
    }

    /**
     * Qué pasaría al registrar: venta propia, compra recibida, gasto personal o
     * documento de otro contribuyente. Mismo criterio que DocumentoAutomatedRegisterService.
     */
    private function relacionConEmpresa(string $codDoc, string $rucEmisor, array $receptor, int $idEmpresa, string $clave): array
    {
        $registrable = in_array($codDoc, self::TIPOS_REGISTRABLES, true);
        $empresa = $this->empresaRepo->getEmisorConfig($idEmpresa) ?? [];
        $rucEmp  = preg_replace('/\D/', '', (string) ($empresa['ruc'] ?? '')) ?? '';
        $rucEmi  = preg_replace('/\D/', '', $rucEmisor) ?? '';
        $rucRec  = preg_replace('/\D/', '', (string) ($receptor['identificacion'] ?? '')) ?? '';

        $ignorado = false;
        try {
            $ignorado = $this->ignoradoRepo->existeClaveEnGrupo($clave, $this->empresaRepo->getIdsEmpresaMismoRuc($idEmpresa), $idEmpresa);
        } catch (\Throwable $e) {
            $ignorado = false;
        }

        if (!$registrable) {
            return ['tipo' => 'no_soportado', 'puede_registrar' => false,
                'mensaje' => 'Este tipo de comprobante solo se puede consultar; el sistema no lo registra.'];
        }
        if ($ignorado) {
            return ['tipo' => 'ignorado', 'puede_registrar' => false,
                'mensaje' => 'La clave está en la lista «Claves a no registrar». Quítela de esa lista si desea registrarla.'];
        }
        if ($rucEmp !== '' && $rucEmi === $rucEmp) {
            return ['tipo' => 'emitido', 'puede_registrar' => true,
                'mensaje' => 'Documento emitido por la empresa: se registrará en ventas.'];
        }
        if ($rucEmp !== '' && $rucRec === $rucEmp) {
            return ['tipo' => 'recibido', 'puede_registrar' => true,
                'mensaje' => 'Documento recibido por la empresa: se registrará en compras.'];
        }
        if ($rucEmp !== '' && strlen($rucRec) === 10 && $rucRec === substr($rucEmp, 0, 10)) {
            return ['tipo' => 'gasto_personal', 'puede_registrar' => true,
                'mensaje' => 'Emitido a la cédula del titular: se registrará como gasto personal.'];
        }
        return ['tipo' => 'otro', 'puede_registrar' => false,
            'mensaje' => 'El documento no pertenece al RUC de la empresa (' . $rucEmp . '); no se puede registrar aquí.'];
    }
}
