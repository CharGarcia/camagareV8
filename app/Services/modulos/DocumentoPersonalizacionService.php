<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\ConfigEstablecimiento;
use App\Helpers\FiltrosBusqueda;
use App\Helpers\PersonalizacionDocumento;
use App\repositories\modulos\DocumentoPersonalizacionRepository;
use App\Rules\modulos\DocumentoPersonalizacionRules;
use App\Services\LogSistemaService;
use Exception;

/**
 * Diseño del PDF de los documentos de PersonalizacionDocumento::TIPOS por empresa
 * (Plantillas PDF → Personalizar…). Lo aplica el servicio de PDF de cada documento (DisenoDocumentoPdfTrait)
 * en todas las salidas: descarga, correo, WhatsApp, app móvil y descargas masivas.
 */
class DocumentoPersonalizacionService
{
    /** Configuración ya leída en esta petición: "tipo:idEmpresa" => config. */
    private static array $cache = [];

    public function __construct(
        private DocumentoPersonalizacionRepository $repository,
        private DocumentoPersonalizacionRules $rules,
        private LogSistemaService $logService
    ) {
    }

    public static function crear(): self
    {
        return new self(new DocumentoPersonalizacionRepository(), new DocumentoPersonalizacionRules(), new LogSistemaService());
    }

    /**
     * Diseño vigente del documento en la empresa. Nunca lanza: ante cualquier problema el
     * documento se imprime con el diseño estándar.
     */
    public static function vigente(string $tipo, int $idEmpresa): array
    {
        if ($idEmpresa <= 0) {
            return PersonalizacionDocumento::defecto($tipo);
        }
        $k = $tipo . ':' . $idEmpresa;
        if (!isset(self::$cache[$k])) {
            try {
                $fila = (new DocumentoPersonalizacionRepository())->getVigente($idEmpresa, $tipo);
            } catch (\Throwable $e) {
                $fila = null;
            }
            $guardada = $fila ? json_decode((string) $fila['configuracion'], true) : null;
            self::$cache[$k] = PersonalizacionDocumento::normalizar($tipo, is_array($guardada) ? $guardada : []);
        }
        return self::$cache[$k];
    }

    public function disponible(): bool
    {
        return $this->repository->disponible();
    }

    /**
     * Con qué diseño sale hoy cada documento de PersonalizacionDocumento::TIPOS en la empresa
     * (los personalizados primero), para la lista de Plantillas PDF. `$buscar` es el del listado:
     * aquí aplican el texto libre y los filtros tipo, nombre y estado (personalizado | estandar);
     * con cualquier otro filtro (banco, descripción) no hay filas, porque no tienen ese dato.
     *
     * @return list<array{tipo:string, titulo:string, url:string, personalizado:bool, modelo:string, cambiado_at:?string, cambiado_por:string}>
     */
    public function resumen(int $idEmpresa, string $buscar = '', string $tipoUrl = ''): array
    {
        $guardadas = array_column($this->repository->getVigentes($idEmpresa), null, 'tipo_documento');
        $filas = [];
        foreach (PersonalizacionDocumento::TIPOS as $tipo => $doc) {
            // Mismo criterio que al imprimir: lo que vale es el diseño ya normalizado.
            $config = self::vigente($tipo, $idEmpresa);
            $propio = $config !== PersonalizacionDocumento::defecto($tipo);
            $filas[] = [
                'tipo'          => $tipo,
                'titulo'        => $doc['titulo'],
                'url'           => $doc['url'],
                'personalizado' => $propio,
                'modelo'        => PersonalizacionDocumento::MODELOS[$config['modelo']] ?? '',
                'cambiado_at'   => $propio ? ($guardadas[$tipo]['cambiado_at'] ?? null) : null,
                'cambiado_por'  => $propio ? (string) ($guardadas[$tipo]['cambiado_por'] ?? '') : '',
            ];
        }
        $filas = array_values(array_filter($filas, static fn (array $f): bool => self::coincide($f, $buscar, $tipoUrl)));
        usort($filas, static fn (array $a, array $b): int => $b['personalizado'] <=> $a['personalizado']);
        return $filas;
    }

    private static function coincide(array $fila, string $buscar, string $tipoUrl): bool
    {
        if ($tipoUrl !== '' && $fila['tipo'] !== $tipoUrl) {
            return false;
        }
        $plano  = static fn (string $t): string => strtr(mb_strtolower($t, 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
        $titulo = $plano($fila['titulo']);
        $estado = $fila['personalizado'] ? 'personalizado' : 'estandar';
        $tiene  = static function (string $donde, string $texto) use ($plano): bool {
            foreach (preg_split('/\s+/u', $plano($texto), -1, PREG_SPLIT_NO_EMPTY) as $palabra) {
                if (!str_contains($donde, $palabra)) {
                    return false;
                }
            }
            return true;
        };

        $parsed = FiltrosBusqueda::parsear($buscar);
        if (!$tiene("{$titulo} {$fila['tipo']} {$estado}", $parsed['texto_libre'])) {
            return false;
        }
        foreach ($parsed['filtros'] as $clave => $f) {
            $valores = array_map(static fn ($v): string => $plano(trim((string) $v)), array_values((array) $f['valor']));
            $ok = match ($clave) {
                'tipo'   => in_array($fila['tipo'], $valores, true),
                'estado' => in_array($estado, $valores, true),
                'nombre' => $tiene($titulo, implode(' ', $valores)),
                default  => null,
            };
            if ($ok === null || $ok === (bool) $f['neg']) {
                return false;
            }
        }
        return true;
    }

    public function guardar(string $tipo, int $idEmpresa, int $idUsuario, array $config): array
    {
        $this->validarEmpresa($idEmpresa);
        $config = $this->rules->normalizar($tipo, $config);
        // Igual al estándar = sin personalización: no ocupa fila.
        if ($config === PersonalizacionDocumento::defecto($tipo)) {
            $this->restablecer($tipo, $idEmpresa, $idUsuario);
            return $config;
        }
        $this->escribir($tipo, $idEmpresa, $idUsuario, $config);
        return $config;
    }

    /** Vuelve al diseño estándar. */
    public function restablecer(string $tipo, int $idEmpresa, int $idUsuario): void
    {
        $this->rules->tipo($tipo);
        $this->validarEmpresa($idEmpresa);
        $this->escribir($tipo, $idEmpresa, $idUsuario, null);
    }

    private function validarEmpresa(int $idEmpresa): void
    {
        if ($idEmpresa <= 0) {
            throw new Exception('No hay una empresa activa.');
        }
        if (!$this->disponible()) {
            throw new Exception('Falta ejecutar el SQL 2026-12-22_documentos_personalizacion.sql en la base de datos.');
        }
    }

    private function escribir(string $tipo, int $idEmpresa, int $idUsuario, ?array $config): void
    {
        $tabla = 'documentos_personalizacion';
        $this->repository->beginTransaction();
        try {
            $this->repository->lock($idEmpresa, $tipo);
            $fila  = $this->repository->getVigente($idEmpresa, $tipo);
            $antes = $fila ? (json_decode((string) $fila['configuracion'], true) ?: null) : null;

            if ($config === null) {
                if ($fila) {
                    $this->repository->eliminar((int) $fila['id'], $idEmpresa, $idUsuario);
                    $this->logService->registrar($idUsuario, $idEmpresa, 'ELIMINAR', $tabla, (int) $fila['id'], $antes, null);
                }
            } else {
                $json = json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                if ($fila) {
                    $id = (int) $fila['id'];
                    $this->repository->actualizar($id, $idEmpresa, $json, $idUsuario);
                } else {
                    $id = $this->repository->crear($idEmpresa, $tipo, $json, $idUsuario);
                }
                $this->logService->registrar($idUsuario, $idEmpresa, $fila ? 'ACTUALIZAR' : 'CREAR', $tabla, $id, $antes, $config);
            }
            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }
        unset(self::$cache[$tipo . ':' . $idEmpresa]);
    }

    /**
     * PDF de ejemplo con el diseño recibido (sin guardarlo) y los datos reales de la empresa
     * (logo, direcciones, leyenda). El documento es inventado y sale marcado «VISTA PREVIA».
     */
    public function vistaPrevia(string $tipo, int $idEmpresa, array $config, bool $larga, bool $contado = false): string
    {
        $config  = $this->rules->normalizar($tipo, $config);
        $empresa = ConfigEstablecimiento::empresa($idEmpresa, null);

        $linea = static function (string $codigo, string $nombre, float $cant, float $precio, float $dcto, float $tarifa, string $extra = '', string $aux = ''): array {
            $base = round($cant * $precio - $dcto, 2);
            return [
                'codigo_principal' => $codigo, 'codigo_auxiliar' => $aux, 'descripcion' => $nombre, 'info_adicional' => $extra,
                'cantidad' => $cant, 'precio_unitario' => $precio, 'descuento' => $dcto, 'precio_total_sin_impuesto' => $base,
                'impuestos' => [[
                    'codigo_impuesto' => '2', 'codigo_porcentaje' => $tarifa > 0 ? '4' : '0', 'tarifa' => $tarifa,
                    'base_imponible' => $base, 'valor' => round($base * $tarifa / 100, 2),
                ]],
            ];
        };
        $detalles = [
            $linea('PROD-001', 'Producto de ejemplo con una descripción larga para ver cómo se acomoda en varias líneas', 2, 25, $contado ? 0 : 5, 15, 'Color azul', 'AUX-01'),
            $linea('PROD-002', 'Segundo producto de ejemplo', 10, 3.5, 0, 15),
            $linea('SERV-001', 'Servicio de ejemplo con tarifa 0%', 1, 40, 0, 0),
        ];
        for ($i = 4; $larga && $i <= 45; $i++) {
            $detalles[] = $linea(sprintf('PROD-%03d', $i), "Producto de ejemplo número {$i}", 1, 10, 0, 15);
        }

        $base  = array_sum(array_column($detalles, 'precio_total_sin_impuesto'));
        $iva   = array_sum(array_map(static fn (array $d): float => (float) $d['impuestos'][0]['valor'], $detalles));
        $total = round($base + $iva, 2);
        $cabecera = [
            'id_empresa' => $idEmpresa, 'establecimiento' => '001', 'punto_emision' => '001', 'secuencial' => '000000000',
            'fecha_emision' => date('Y-m-d'), 'fecha_autorizacion' => date('d/m/Y H:i:s'), 'clave_acceso' => str_repeat('0', 49),
            'cliente_nombre' => 'CLIENTE DE EJEMPLO', 'cliente_ruc' => '9999999999999', 'cliente_direccion' => 'Dirección del cliente',
            'cliente_telefono' => '0990000000', 'cliente_email' => 'cliente@ejemplo.com',
            'vendedor_nombre' => 'Vendedor de ejemplo', 'usuario_nombre' => 'Cajero de ejemplo', 'observaciones' => 'Observación de ejemplo.',
            'total_sin_impuestos' => $base, 'total_descuento' => array_sum(array_column($detalles, 'descuento')), 'importe_total' => $total,
        ];
        $pagos = [['nombre_forma_pago' => 'OTROS CON UTILIZACION DEL SISTEMA FINANCIERO', 'total' => $total, 'plazo' => $contado ? 0 : 30, 'unidad_tiempo' => 'dias']];
        $info  = [['nombre' => 'Dato adicional', 'valor' => 'Valor de ejemplo']];

        switch ($tipo) {
            case 'proforma':
                return (new ProformaPdfService())->paraVistaPrevia($config)
                    ->generar($cabecera + ['dias_vigencia' => 15], $detalles, $info, $empresa, 'S');
            case 'nota_credito':
                $cabecera += [
                    'num_doc_modificado' => '001-001-000000000', 'motivo' => 'DEVOLUCIÓN DE PRODUCTOS',
                    'fecha_emision_docs_sustento' => date('Y-m-d'),
                ];
                return (new NotaCreditoPdfService())->paraVistaPrevia($config)->generarBytes($cabecera, $detalles, $empresa, $info);
            case 'recibo_venta':
                return (new ReciboVentaPdfService())->paraVistaPrevia($config)
                    ->generarBytes($cabecera + ['con_impuestos' => true], $detalles, $pagos, $info, $empresa);
            case 'liquidacion_compra':
                $cabecera = [
                    'proveedor_nombre' => 'PROVEEDOR DE EJEMPLO', 'proveedor_ruc' => '9999999999', 'proveedor_direccion' => 'Dirección del proveedor',
                    'fecha_autorizacion' => date('Y-m-d H:i:s'),
                ] + $cabecera;
                return (new LiquidacionCompraPdfService())->paraVistaPrevia($config)
                    ->generarBytes($cabecera, $detalles, [['forma_pago' => '20'] + $pagos[0]], $info, $empresa);
            case 'retencion_compra':
                $retener = static fn (string $imp, string $cod, string $concepto, float $base, float $porc): array => [
                    'codigo_impuesto' => $imp, 'codigo_sri' => $cod, 'concepto' => $concepto,
                    'base_imponible' => $base, 'porcentaje_retener' => $porc, 'valor_retenido' => round($base * $porc / 100, 2),
                ];
                $lineas = [
                    $retener('1', '000', 'Retención de renta de ejemplo con un concepto largo para ver cómo se acomoda en varias líneas', 100, 2),
                    $retener('2', '0', 'Retención de IVA de ejemplo', 15, 30),
                ];
                for ($i = 3; $larga && $i <= 45; $i++) {
                    $lineas[] = $retener('1', '000', "Retención de ejemplo número {$i}", 10, 1);
                }
                $cabecera = [
                    'proveedor_razon_social' => 'PROVEEDOR DE EJEMPLO', 'proveedor_identificacion' => '9999999999999',
                    'periodo_fiscal' => date('m/Y'), 'tipo_doc_sustento' => '01', 'num_doc_sustento' => '001-001-000000000',
                    'fecha_emision_doc_sustento' => date('Y-m-d'), 'fecha_autorizacion' => date('Y-m-d H:i:s'),
                ] + $cabecera;
                return (new RetencionCompraPdfService())->paraVistaPrevia($config)->generarBytes($cabecera, $lineas, $empresa);
            case 'guia_remision':
                $cabecera = [
                    'transportista_nombre' => 'TRANSPORTISTA DE EJEMPLO', 'transportista_ruc' => '9999999999999', 'transportista_email' => 'transporte@ejemplo.com',
                    'placa' => 'AAA0000', 'fecha_inicio_transporte' => date('Y-m-d'), 'fecha_fin_transporte' => date('Y-m-d'),
                    'direccion_partida' => 'Dirección de partida', 'direccion_destino' => 'Dirección de destino', 'motivo_traslado' => 'VENTA',
                    'cod_doc_sustento' => '01', 'num_doc_sustento' => '001-001-000000000', 'fecha_emision_doc_sustento' => date('Y-m-d'),
                    'fecha_autorizacion' => date('Y-m-d H:i:s'),
                ] + $cabecera;
                return (new GuiaRemisionPdfService())->paraVistaPrevia($config)->generarBytes($cabecera, $detalles, $info, $empresa);
            default:
                return (new FacturaVentaPdfService())->paraVistaPrevia($config)->generarBytes($cabecera, $detalles, $pagos, $info, $empresa);
        }
    }
}
