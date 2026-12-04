<?php
declare(strict_types=1);

namespace App\Services;

use App\Helpers\IdentificacionTercero;
use App\Helpers\XmlAutorizadoSri;
use App\repositories\PortalComprobantesRepository;
use App\Rules\PortalComprobantesRules;
use App\Services\modulos\DescargaMasivaService;
use Exception;

/**
 * Portal público «Mis comprobantes» (/mis-comprobantes), uno para TODAS las empresas.
 *
 * 1. El tercero escribe su cédula/RUC (se buscan también sus variantes cédula ↔ RUC).
 * 2. Elige uno de los correos registrados en sus fichas de cliente/proveedor (se le
 *    muestran enmascarados) y recibe un código de 6 dígitos en ese correo.
 * 3. Con el código verificado abre una sesión del portal y ve los comprobantes
 *    autorizados de producción SOLO de las empresas cuya ficha tiene ese correo.
 *    Puede verificar otro correo para sumar las empresas que tienen ese otro.
 *
 * Seguridad (CLAUDE.md §6, endpoints públicos): las fichas se resuelven siempre con
 * empresa activa y que publica en el portal; cada descarga vuelve a calcular el
 * alcance y comprueba que el documento esté dentro. La cédula/RUC sola no da acceso.
 */
class PortalComprobantesService
{
    private const MINUTOS_CODIGO      = 10;
    private const MAX_INTENTOS        = 5;   // por código
    private const MAX_CODIGOS_IDENT   = 5;   // por identificación y hora
    private const MAX_CODIGOS_IP      = 15;  // por IP y hora
    private const MAX_CODIGOS_CORREO  = 5;   // por correo y hora
    private const MAX_CONSULTAS_IP    = 30;  // identificaciones consultadas por IP y hora
    private const MAX_CORREOS         = 8;   // correos ofrecidos para elegir
    private const SESION_MINUTOS      = 30;  // inactividad
    private const SESION_MAX_HORAS    = 4;
    public const POR_PAGINA           = 20;

    public const ETIQUETAS = [
        'factura_venta'      => 'Factura',
        'notas_credito'      => 'Nota de crédito',
        'nota_debito'        => 'Nota de débito',
        'guias_remision'     => 'Guía de remisión',
        'retencion_compra'   => 'Comprobante de retención',
        'liquidacion_compra' => 'Liquidación de compra',
    ];
    public const ETIQUETAS_PLURAL = [
        'factura_venta'      => 'Facturas',
        'notas_credito'      => 'Notas de crédito',
        'nota_debito'        => 'Notas de débito',
        'guias_remision'     => 'Guías de remisión',
        'retencion_compra'   => 'Retenciones',
        'liquidacion_compra' => 'Liquidaciones',
    ];
    private const ARCHIVO = [
        'factura_venta'      => 'Factura',
        'notas_credito'      => 'NotaCredito',
        'nota_debito'        => 'NotaDebito',
        'guias_remision'     => 'GuiaRemision',
        'retencion_compra'   => 'Retencion',
        'liquidacion_compra' => 'LiquidacionCompra',
    ];

    public const ERROR_SESION = 'Su sesión terminó. Vuelva a ingresar su identificación para pedir un código nuevo.';
    public const ERROR_DOCUMENTO = 'El comprobante no está disponible.';

    public function __construct(
        private PortalComprobantesRepository $repo = new PortalComprobantesRepository(),
        private PortalComprobantesRules $rules = new PortalComprobantesRules()
    ) {}

    public static function urlPortal(): string
    {
        return url_absoluta('mis-comprobantes');
    }

    public function disponible(): bool
    {
        return $this->repo->existeEsquema();
    }

    private function exigirEsquema(): void
    {
        if (!$this->repo->existeEsquema()) {
            throw new Exception('El portal de comprobantes no está disponible en este momento.');
        }
    }

    // ── Paso 1: identificación → correos para elegir ────────────────────────

    /**
     * @return array{identificacion:string, correos:string[]} correos reales (el
     *         controlador los guarda en la sesión y solo muestra la máscara).
     */
    public function correosParaIdentificacion(string $identificacion, string $ip): array
    {
        $this->exigirEsquema();
        $ident = PortalComprobantesRules::normalizarIdentificacion($identificacion);
        $this->rules->validarIdentificacion($ident);

        if ($this->repo->contarAccesosIp($ip, 'consulta', 60) >= self::MAX_CONSULTAS_IP) {
            throw new Exception('Se hicieron demasiadas consultas desde esta conexión. Espere unos minutos e intente de nuevo.');
        }
        $this->repo->registrarAcceso(null, null, $ident, null, null, 'consulta', $ip);

        $correos = [];
        foreach ($this->fichas($ident) as $f) {
            foreach (self::correosValidos($f['email']) as $c) {
                $correos[$c] = true;
            }
        }
        return ['identificacion' => $ident, 'correos' => array_slice(array_keys($correos), 0, self::MAX_CORREOS)];
    }

    // ── Paso 2: código al correo elegido ────────────────────────────────────

    /** Envía el código; devuelve el id del código para verificarlo. */
    public function enviarCodigo(string $ident, string $correo, string $ip, string $userAgent): int
    {
        $this->exigirEsquema();
        $this->rules->validarIdentificacion($ident);
        $correo = mb_strtolower(trim($correo));

        // El correo debe seguir registrado en alguna ficha de esa identificación.
        $fichas = array_filter($this->fichas($ident), fn($f) => in_array($correo, self::correosValidos($f['email']), true));
        if (!$fichas) {
            throw new Exception('Ese correo ya no está registrado. Vuelva a ingresar su identificación.');
        }

        [$porIdent, $porIp, $porCorreo] = $this->repo->contarCodigosRecientes($this->variantes($ident), $ip, $correo, 60);
        if ($porIdent >= self::MAX_CODIGOS_IDENT || $porIp >= self::MAX_CODIGOS_IP || $porCorreo >= self::MAX_CODIGOS_CORREO) {
            throw new Exception('Se pidieron demasiados códigos. Espere unos minutos e intente de nuevo.');
        }

        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $idCodigo = $this->repo->crearCodigo($ident, $correo, password_hash($codigo, PASSWORD_DEFAULT),
            self::MINUTOS_CODIGO, $ip, mb_substr($userAgent, 0, 300));

        $nombre = (string) (reset($fichas)['nombre'] ?? '');
        if (!$this->enviarCorreoCodigo($correo, $nombre, $codigo, $idCodigo)) {
            throw new Exception('No se pudo enviar el código a su correo. Intente más tarde.');
        }
        return $idCodigo;
    }

    /**
     * Verifica el código. Devuelve el correo verificado.
     */
    public function verificarCodigo(int $idCodigo, string $codigo, string $ident, string $correo): string
    {
        $this->exigirEsquema();
        // Al copiar del correo pueden venir espacios o guiones: se queda solo con los dígitos.
        $codigo = preg_replace("/\D+/", "", $codigo) ?? "";
        $this->rules->validarFormatoCodigo($codigo);
        $falla = 'El código es incorrecto o ya venció. Pida uno nuevo si es necesario.';

        $c = $idCodigo > 0 ? $this->repo->getCodigo($idCodigo) : null;
        if (!$c || $c['verificado_at'] !== null || !in_array($c['vigente'], [true, 't', 1, '1'], true)
            || (int) $c['intentos'] >= self::MAX_INTENTOS
            || $c['identificacion'] !== $ident || $c['correo'] !== mb_strtolower($correo)) {
            throw new Exception($falla);
        }
        if (!password_verify($codigo, (string) $c['codigo_hash'])) {
            $this->repo->sumarIntento($idCodigo);
            throw new Exception($falla);
        }
        if (!$this->repo->marcarVerificado($idCodigo)) {
            throw new Exception($falla);
        }
        return (string) $c['correo'];
    }

    /**
     * Botón «Ver mis comprobantes» del correo: el enlace trae el id del código y el
     * código (en el #fragmento, que no llega al servidor ni a sus registros). La
     * identificación y el correo salen del propio código, así que funciona aunque se
     * abra en otro navegador o celular. Mismas reglas que escribir el código: una
     * sola vez, 10 minutos, 5 intentos. Devuelve [identificacion, correo].
     */
    public function verificarEnlace(int $idCodigo, string $codigo): array
    {
        $this->exigirEsquema();
        $c = $idCodigo > 0 ? $this->repo->getCodigo($idCodigo) : null;
        if (!$c) {
            throw new Exception('El enlace no es válido o ya venció. Pida un código nuevo.');
        }
        $ident = (string) $c['identificacion'];
        try {
            $correo = $this->verificarCodigo($idCodigo, $codigo, $ident, (string) $c['correo']);
        } catch (Exception) {
            throw new Exception('El enlace ya se usó o venció. Pida un código nuevo.');
        }
        return [$ident, $correo];
    }

    /** Enlace del botón del correo (vacío si el sistema no tiene una URL absoluta). */
    public static function urlEnlaceCodigo(int $idCodigo, string $codigo): string
    {
        $url = url_absoluta('mis-comprobantes/enlace');
        if ($idCodigo <= 0 || !preg_match('#^https?://#i', $url)) {
            return '';
        }
        return $url . '#' . $idCodigo . '-' . $codigo;
    }

    // ── Sesión del portal ───────────────────────────────────────────────────

    /**
     * Abre la sesión o, si ya hay una de la misma identificación, le suma el correo.
     * Devuelve el token (crudo) que el controlador guarda en la sesión PHP.
     */
    public function abrirSesion(?string $tokenActual, string $ident, string $correo, string $ip, string $userAgent): string
    {
        $actual = $tokenActual ? $this->repo->getSesion(hash('sha256', $tokenActual)) : null;
        if ($actual && $actual['identificacion'] === $ident) {
            $this->repo->agregarCorreoSesion((int) $actual['id'], $correo);
            $this->repo->renovarSesion((int) $actual['id'], self::SESION_MINUTOS, self::SESION_MAX_HORAS);
            return (string) $tokenActual;
        }
        if ($actual) {
            $this->repo->cerrarSesion((int) $actual['id']);
        }
        $token = bin2hex(random_bytes(32));
        $id = $this->repo->crearSesion(hash('sha256', $token), $ident, $correo, $ip, mb_substr($userAgent, 0, 300), self::SESION_MINUTOS);
        $this->repo->registrarAcceso($id, null, $ident, null, null, 'ingreso', $ip);
        return $token;
    }

    /** Sesión vigente (la renueva), o null. */
    public function sesion(?string $token): ?array
    {
        if (!$token || !preg_match('/^[a-f0-9]{64}$/', $token) || !$this->repo->existeEsquema()) {
            return null;
        }
        $s = $this->repo->getSesion(hash('sha256', $token));
        if ($s) {
            $this->repo->renovarSesion((int) $s['id'], self::SESION_MINUTOS, self::SESION_MAX_HORAS);
        }
        return $s;
    }

    public function cerrarSesion(?string $token): void
    {
        $s = $this->sesion($token);
        if ($s) {
            $this->repo->cerrarSesion((int) $s['id']);
        }
    }

    private function sesionOError(?string $token): array
    {
        $s = $this->sesion($token);
        if (!$s) {
            throw new Exception(self::ERROR_SESION);
        }
        return $s;
    }

    /**
     * Qué puede ver la sesión: fichas cuyo correo está verificado, sus empresas y,
     * dentro de esas empresas, TODAS las fichas de la identificación (la misma
     * persona registrada como cliente y como proveedor, o con cédula y con RUC).
     *
     * @return array{clientes:int[],proveedores:int[],empresas:int[],pendientes:string[]}
     */
    private function alcance(array $sesion): array
    {
        $verificados = array_map('mb_strtolower', (array) $sesion['correos']);
        $fichas = $this->fichas((string) $sesion['identificacion']);

        $empresas = [];
        $pendientes = [];
        foreach ($fichas as $f) {
            $correos = self::correosValidos($f['email']);
            if (array_intersect($correos, $verificados)) {
                $empresas[(int) $f['id_empresa']] = true;
            }
            foreach (array_diff($correos, $verificados) as $c) {
                $pendientes[$c] = true;
            }
        }
        $clientes = $proveedores = [];
        foreach ($fichas as $f) {
            if (!isset($empresas[(int) $f['id_empresa']])) {
                continue;
            }
            if ($f['tipo'] === 'cliente') {
                $clientes[] = (int) $f['id'];
            } else {
                $proveedores[] = (int) $f['id'];
            }
        }
        // Correos por verificar: solo los que abrirían alguna empresa nueva.
        $nuevos = [];
        foreach (array_keys($pendientes) as $c) {
            foreach ($fichas as $f) {
                if (!isset($empresas[(int) $f['id_empresa']]) && in_array($c, self::correosValidos($f['email']), true)) {
                    $nuevos[] = $c;
                    break;
                }
            }
        }
        return [
            'clientes'    => array_values(array_unique($clientes)),
            'proveedores' => array_values(array_unique($proveedores)),
            'empresas'    => array_keys($empresas),
            'pendientes'  => array_slice($nuevos, 0, self::MAX_CORREOS),
        ];
    }

    /** Correos que aún se pueden verificar para sumar empresas (reales; el controlador enmascara). */
    public function correosPendientes(?string $token): array
    {
        return $this->alcance($this->sesionOError($token))['pendientes'];
    }

    // ── Paso 3: listado ─────────────────────────────────────────────────────

    public function listado(?string $token, array $get): array
    {
        $sesion = $this->sesionOError($token);
        $alcance = $this->alcance($sesion);
        $f = $this->rules->filtros($get);
        if ($f['id_empresa'] && !in_array($f['id_empresa'], $alcance['empresas'], true)) {
            $f['id_empresa'] = 0;
        }

        $empresas = $this->repo->empresas($alcance['empresas']);
        $conteo = $this->repo->contarDocumentos($alcance, $f);
        $porTipo = array_fill_keys(array_keys(PortalComprobantesRepository::TIPOS), 0);
        $porEmpresa = array_fill_keys(array_keys($empresas), 0);
        $total = 0;
        foreach ($conteo as $r) {
            $t = (string) $r['tipo'];
            $e = (int) $r['id_empresa'];
            $n = (int) $r['cantidad'];
            if (!$f['id_empresa'] || $f['id_empresa'] === $e) {
                $porTipo[$t] += $n;
            }
            if (!$f['tipo'] || $f['tipo'] === $t) {
                $porEmpresa[$e] = ($porEmpresa[$e] ?? 0) + $n;
                if (!$f['id_empresa'] || $f['id_empresa'] === $e) {
                    $total += $n;
                }
            }
        }

        $paginas = max(1, (int) ceil($total / self::POR_PAGINA));
        $f['pagina'] = min($f['pagina'], $paginas);
        $rows = $this->repo->listarDocumentos($alcance, $f, self::POR_PAGINA, ($f['pagina'] - 1) * self::POR_PAGINA);

        $docs = array_map(function (array $r) use ($empresas) {
            $emp = $empresas[(int) $r['id_empresa']] ?? [];
            return [
                'tipo'     => (string) $r['tipo'],
                'id'       => (int) $r['id'],
                'clave'    => $r['tipo'] . ':' . $r['id'],
                'etiqueta' => self::ETIQUETAS[$r['tipo']] ?? '',
                'numero'   => self::numero($r),
                'fecha'    => $r['fecha_emision'] ? date('d-m-Y', strtotime((string) $r['fecha_emision'])) : '',
                'total'    => $r['total'] !== null ? number_format((float) $r['total'], 2, ',', '.') : '',
                'anulado'  => in_array($r['estado'], ['anulado', 'anulada'], true),
                'empresa'  => (string) ($emp['nombre_mostrar'] ?? ''),
                'ruc'      => (string) ($emp['ruc'] ?? ''),
            ];
        }, $rows);

        return [
            'identificacion' => (string) $sesion['identificacion'],
            'correos'        => array_map([self::class, 'enmascararCorreo'], (array) $sesion['correos']),
            'hay_pendientes' => $alcance['pendientes'] !== [],
            'empresas'       => $empresas,
            'por_tipo'       => $porTipo,
            'por_empresa'    => $porEmpresa,
            'total'          => $total,
            'paginas'        => $paginas,
            'filtros'        => $f,
            'docs'           => $docs,
        ];
    }

    // ── Descargas ───────────────────────────────────────────────────────────

    /** Documento dentro del alcance de la sesión y no anulado; si no, excepción. */
    private function documento(array $sesion, string $tipo, int $id): array
    {
        $doc = $this->repo->getDocumento($this->alcance($sesion), $tipo, $id);
        if (!$doc || in_array($doc['estado'], ['anulado', 'anulada'], true)) {
            throw new Exception(self::ERROR_DOCUMENTO);
        }
        return $doc;
    }

    /** @return array{0:string,1:string} [bytes, nombre de archivo] */
    public function pdf(?string $token, string $tipo, int $id, string $ip): array
    {
        $sesion = $this->sesionOError($token);
        $doc = $this->documento($sesion, $tipo, $id);
        $bytes = (new DescargaMasivaService())->pdfDocumento($tipo, (int) $doc['id_empresa'], $id);
        if (!$bytes) {
            throw new Exception('No se pudo generar el PDF de este comprobante. Intente más tarde.');
        }
        $this->repo->registrarAcceso((int) $sesion['id'], (int) $doc['id_empresa'], (string) $sesion['identificacion'], $tipo, $id, 'pdf', $ip);
        return [$bytes, self::nombreArchivo($doc) . '.pdf'];
    }

    /** @return array{0:string,1:string} [xml en formato del SRI, nombre de archivo] */
    public function xml(?string $token, string $tipo, int $id, string $ip): array
    {
        $sesion = $this->sesionOError($token);
        $doc = $this->documento($sesion, $tipo, $id);
        $xml = $this->repo->getXml($tipo, $id, (int) $doc['id_empresa']);
        if (trim($xml) === '') {
            throw new Exception('El XML de este comprobante no está disponible. Solicítelo a la empresa emisora.');
        }
        $this->repo->registrarAcceso((int) $sesion['id'], (int) $doc['id_empresa'], (string) $sesion['identificacion'], $tipo, $id, 'xml', $ip);
        return [XmlAutorizadoSri::formatoSri($xml), self::nombreArchivo($doc) . '.xml'];
    }

    /**
     * ZIP con el PDF y el XML de los comprobantes marcados. Devuelve la ruta del
     * archivo temporal (el controlador lo envía y lo borra) y su nombre.
     *
     * @return array{0:string,1:string}
     */
    public function zip(?string $token, array $seleccion, string $ip): array
    {
        $sesion = $this->sesionOError($token);
        $docs = $this->rules->seleccionZip($seleccion);
        if (!class_exists(\ZipArchive::class)) {
            throw new Exception('La descarga en ZIP no está disponible. Descargue los comprobantes uno por uno.');
        }
        $alcance = $this->alcance($sesion);
        $dir = MVC_ROOT . '/storage/tmp';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $ruta = $dir . '/portal_' . bin2hex(random_bytes(8)) . '.zip';
        $zip = new \ZipArchive();
        if ($zip->open($ruta, \ZipArchive::CREATE) !== true) {
            throw new Exception('No se pudo preparar la descarga. Intente más tarde.');
        }
        $pdfSvc = new DescargaMasivaService();
        $agregados = 0;
        $usados = [];
        foreach ($docs as [$tipo, $id]) {
            $doc = $this->repo->getDocumento($alcance, $tipo, $id);
            if (!$doc || in_array($doc['estado'], ['anulado', 'anulada'], true)) {
                continue;
            }
            $base = self::nombreArchivo($doc);
            $sufijo = isset($usados[$base]) ? '_' . $id : '';
            $usados[$base] = true;
            try {
                $pdf = $pdfSvc->pdfDocumento($tipo, (int) $doc['id_empresa'], $id);
                if ($pdf) {
                    $zip->addFromString($base . $sufijo . '.pdf', $pdf);
                }
            } catch (\Throwable $e) {
                ErrorLogService::registrar($e, ['ruta' => 'mis-comprobantes', 'accion' => 'zip_pdf']);
            }
            $xml = $this->repo->getXml($tipo, $id, (int) $doc['id_empresa']);
            if (trim($xml) !== '') {
                $zip->addFromString($base . $sufijo . '.xml', XmlAutorizadoSri::formatoSri($xml));
            }
            $this->repo->registrarAcceso((int) $sesion['id'], (int) $doc['id_empresa'], (string) $sesion['identificacion'], $tipo, $id, 'zip', $ip);
            $agregados++;
        }
        $zip->close();
        if ($agregados === 0 || !is_file($ruta)) {
            @unlink($ruta);
            throw new Exception('Ninguno de los comprobantes marcados está disponible para descargar.');
        }
        return [$ruta, 'Comprobantes_' . date('Ymd_His') . '.zip'];
    }

    // ── Opción por empresa (pestaña Correo de Empresa) ──────────────────────

    /** ¿La empresa publica sus comprobantes en el portal? Sin configurar = sí. */
    public function publicaEmpresa(int $idEmpresa): bool
    {
        return $this->repo->getPublicar($idEmpresa) ?? true;
    }

    /** Guarda la opción. Sin el SQL aplicado no hace nada (degrada). */
    public function guardarPublicacionEmpresa(int $idEmpresa, bool $publicar, int $idUsuario): void
    {
        if (!$this->repo->existeEsquema()) {
            return;
        }
        $antes = $this->repo->getPublicar($idEmpresa);
        if ($antes === $publicar || ($antes === null && $publicar)) {
            return;
        }
        $this->repo->beginTransaction();
        try {
            $id = $this->repo->guardarPublicar($idEmpresa, $publicar, $idUsuario);
            (new LogSistemaService())->registrar($idUsuario, $idEmpresa, 'actualizar', 'portal_comprobantes_empresas', $id,
                ['publicar' => $antes ?? true], ['publicar' => $publicar]);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    // ── Utilidades ──────────────────────────────────────────────────────────

    private function variantes(string $ident): array
    {
        return array_values(array_unique(array_merge([$ident], IdentificacionTercero::variantes($ident))));
    }

    private function fichas(string $ident): array
    {
        return $this->repo->fichasPorIdentificacion($this->variantes($ident));
    }

    /** @return string[] correos válidos, en minúsculas. */
    public static function correosValidos(string $campo): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $campo) ?: [] as $c) {
            $c = mb_strtolower(trim($c));
            if ($c !== '' && filter_var($c, FILTER_VALIDATE_EMAIL)) {
                $out[$c] = true;
            }
        }
        return array_keys($out);
    }

    /** ju*****@gm***.com — deja ver lo justo para reconocer el correo propio. */
    public static function enmascararCorreo(string $correo): string
    {
        [$u, $d] = array_pad(explode('@', $correo, 2), 2, '');
        $usuario = mb_substr($u, 0, min(2, max(1, mb_strlen($u) - 1))) . str_repeat('*', max(3, mb_strlen($u) - 2));
        $punto = mb_strrpos($d, '.');
        $nombreDom = $punto !== false ? mb_substr($d, 0, $punto) : $d;
        $tld = $punto !== false ? mb_substr($d, $punto) : '';
        $dominio = mb_substr($nombreDom, 0, 2) . str_repeat('*', max(3, mb_strlen($nombreDom) - 2)) . $tld;
        return $usuario . '@' . $dominio;
    }

    private static function numero(array $r): string
    {
        $sec = (string) ($r['secuencial'] ?? '');
        if ($sec === '') {
            return '';
        }
        return ($r['establecimiento'] ?? '') . '-' . ($r['punto_emision'] ?? '') . '-' . str_pad(ltrim($sec, '0') ?: '0', 9, '0', STR_PAD_LEFT);
    }

    private static function nombreArchivo(array $doc): string
    {
        return (self::ARCHIVO[$doc['tipo']] ?? 'Comprobante') . '_' . self::numero($doc);
    }

    protected function enviarCorreoCodigo(string $correo, string $nombre, string $codigo, int $idCodigo = 0): bool
    {
        try {
            $data = ['codigo' => $codigo, 'minutos' => self::MINUTOS_CODIGO, 'nombre' => $nombre,
                'enlace' => self::urlEnlaceCodigo($idCodigo, $codigo)];
            ob_start();
            require MVC_APP . '/views/emails/portal_comprobantes_codigo.php';
            $cuerpo = (string) ob_get_clean();
            return (new EnvioDocumentosSRIService())->enviarCorreoSistema(
                $correo, $nombre, $codigo . ' es su código para ver sus comprobantes', $cuerpo, 'Comprobantes electrónicos'
            );
        } catch (\Throwable $e) {
            if (ob_get_level() > 0) {
                @ob_end_clean();
            }
            ErrorLogService::registrar($e, ['ruta' => 'mis-comprobantes', 'accion' => 'correo_codigo']);
            return false;
        }
    }
}
