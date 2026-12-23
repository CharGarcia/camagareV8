<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\lib\PdfFirmaIncremental;
use App\repositories\modulos\PresentacionAnualRepository;
use App\repositories\modulos\PresentacionFirmasRepository;
use App\Rules\modulos\PresentacionFirmasRules;
use App\Services\LogSistemaService;
use App\Services\Sri\FirmadorXmlService;
use InvalidArgumentException;
use RuntimeException;

/**
 * Firmas electrónicas de la presentación anual (Estados Financieros › Presentación anual ›
 * Firmas; Presentación Supercias, Fase 4).
 *
 * «Iniciar firmas» (con la presentación cerrada) genera el PDF de cada documento y la lista
 * de firmantes: cada persona una vez, con todos los documentos que le toca firmar. El
 * representante legal firma con la firma electrónica de la empresa (si el certificado es
 * suyo); los demás reciben un enlace por correo donde suben su .p12 y su clave, que se usan
 * solo en ese momento y no se guardan. Cada firma se agrega al final del PDF
 * (PdfFirmaIncremental) sin invalidar las anteriores.
 *
 * Reabrir la presentación anula el proceso (los PDF firmados ya no corresponden).
 */
class PresentacionFirmasService
{
    private const DIR = 'presentaciones_firmas';

    public function __construct(
        private PresentacionFirmasRepository $repo = new PresentacionFirmasRepository(),
        private PresentacionAnualRepository $repoPresentacion = new PresentacionAnualRepository(),
        private PresentacionFirmasRules $rules = new PresentacionFirmasRules(),
        private LogSistemaService $log = new LogSistemaService(),
        private ?PresentacionAnualService $presentacion = null,
        private ?PresentacionDocumentosService $documentos = null,
        private ?DatosSocietariosService $societarios = null
    ) {
        $this->presentacion ??= new PresentacionAnualService();
        $this->documentos ??= new PresentacionDocumentosService();
        $this->societarios ??= new DatosSocietariosService();
    }

    public function tablasListas(): bool
    {
        return $this->repoPresentacion->tablasListas() && $this->repo->tablasListas();
    }

    /**
     * Estado de las firmas de una presentación: documentos (firmas hechas / requeridas) y
     * firmantes con los documentos que les faltan. $conEnlaces: incluir el enlace de firma
     * (solo para quien puede administrar las firmas).
     */
    public function estado(int $idPresentacion, int $idEmpresa, bool $conEnlaces): array
    {
        $this->exigirTablas();
        $p = $this->exigirPresentacion($idPresentacion, $idEmpresa);
        $archivos = $this->repo->getArchivos($idPresentacion, $idEmpresa);
        $hechas = $this->repo->firmasHechas($idPresentacion, $idEmpresa);
        $porDoc = array_column($archivos, null, 'documento');

        $firmantes = [];
        foreach ($this->repo->getFirmantes($idPresentacion, $idEmpresa) as $f) {
            $docs = json_decode((string) $f['documentos'], true) ?: [];
            $firmantes[] = [
                'id'               => (int) $f['id'],
                'identificacion'   => $f['identificacion'],
                'nombre'           => $f['nombre'],
                'cargos'           => $f['cargos'],
                'correo'           => $f['correo'],
                'es_representante' => (bool) $f['es_representante'],
                'estado'           => $f['estado'],
                'envios'           => (int) $f['envios'],
                'enviado_at'       => $f['enviado_at'],
                'firmado_at'       => $f['firmado_at'],
                'bloqueado'        => (int) $f['intentos_fallidos'] >= PresentacionFirmasRules::MAX_INTENTOS,
                'documentos'       => array_map(fn (string $d): array => [
                    'documento' => $d,
                    'nombre'    => PresentacionFirmasRules::DOCUMENTOS[$d] ?? $d,
                    'firmado'   => isset($porDoc[$d]) && isset($hechas[$porDoc[$d]['id'] . ':' . $f['id']]),
                ], $docs),
                'enlace'           => $conEnlaces && $f['estado'] === 'pendiente' ? $this->enlace($f['token']) : null,
            ];
        }

        $firmaEmpresa = null;
        $cfg = (new \App\Services\Sri\SriEnvioService())->getFirmaConfig($idEmpresa);
        if ($cfg) {
            $firmaEmpresa = ['hay' => true];
        }

        return [
            'estado_presentacion' => $p['estado'],
            'iniciado'            => (bool) $archivos,
            'archivos'            => array_map(static fn (array $a): array => [
                'documento' => $a['documento'],
                'nombre'    => PresentacionFirmasRules::DOCUMENTOS[$a['documento']] ?? $a['documento'],
                'hechas'    => (int) $a['firmas_hechas'],
                'requeridas'=> (int) $a['firmas_requeridas'],
                'updated_at'=> $a['updated_at'] ?? $a['created_at'],
            ], $archivos),
            'firmantes'           => $firmantes,
            'firma_empresa'       => $firmaEmpresa !== null,
            'firmas'              => $this->repo->getFirmas($idPresentacion, $idEmpresa),
        ];
    }

    /**
     * Genera los PDF y la lista de firmantes. Solo con la presentación cerrada y una sola vez
     * (para empezar de nuevo hay que reabrir y volver a cerrar la presentación).
     */
    public function iniciar(int $idEmpresa, int $idUsuario, int $idPresentacion): void
    {
        $this->exigirTablas();
        $escritos = [];
        $this->repo->beginTransaction();
        try {
            $this->repoPresentacion->lockPresentacion($idPresentacion);
            $p = $this->exigirPresentacion($idPresentacion, $idEmpresa);
            if ($p['estado'] !== 'cerrada') {
                throw new InvalidArgumentException('Cierre la presentación antes de iniciar las firmas: lo firmado no debe cambiar.');
            }
            if ($this->repo->getArchivos($idPresentacion, $idEmpresa)) {
                throw new InvalidArgumentException('Las firmas de esta presentación ya se iniciaron.');
            }

            // Documentos a firmar: el paquete de estados y cada documento redactado que exista y aplique.
            $docs = [];
            $dPaquete = $this->presentacion->datosPdf($idPresentacion, $idEmpresa);
            $gen = new PresentacionAnualPdfService();
            $docs['estados'] = [
                'pdf'        => $gen->contenido($dPaquete),
                'firmantes'  => PresentacionAnualPdfService::firmantesPaquete($dPaquete),
                'posiciones' => $gen->posicionesFirma(),
            ];
            if ($this->documentos->tablasListas()) {
                foreach ($this->documentos->listar($idPresentacion, $idEmpresa)['documentos'] as $doc) {
                    if (!$doc['aplica'] || !$doc['existe']) {
                        continue;
                    }
                    $d = $this->documentos->datosPdf($idPresentacion, $doc['tipo'], $idEmpresa);
                    $gen = new PresentacionDocumentoPdfService();
                    $docs[$doc['tipo']] = ['pdf' => $gen->contenido($d), 'firmantes' => $d['firmantes'], 'posiciones' => $gen->posicionesFirma()];
                }
            }

            $personas = $this->agruparFirmantes($docs, $idEmpresa, $dPaquete);

            foreach ($docs as $documento => $x) {
                $requeridas = count(array_filter($personas, static fn (array $f): bool => in_array($documento, $f['documentos'], true)));
                $ruta = $this->guardarArchivo($idEmpresa, $idPresentacion, $documento, $x['pdf']);
                $escritos[] = $ruta;
                $this->repo->crearArchivo($idEmpresa, $idPresentacion, $documento, $ruta, hash('sha256', $x['pdf']), $requeridas, $idUsuario, $x['posiciones'] ?? []);
            }
            foreach ($personas as $f) {
                $this->repo->crearFirmante($idEmpresa, $idPresentacion, $f, bin2hex(random_bytes(24)), $idUsuario);
            }
            $this->log->registrar($idUsuario, $idEmpresa, 'iniciar_firmas', 'ef_presentaciones', $idPresentacion, null, [
                'documentos' => array_keys($docs),
                'firmantes'  => array_map(static fn (array $f): array => ['nombre' => $f['nombre'], 'identificacion' => $f['identificacion'], 'documentos' => $f['documentos']], $personas),
            ]);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            $this->borrarArchivos($escritos);
            throw $e;
        }
    }

    public function guardarCorreo(int $idEmpresa, int $idUsuario, int $idFirmante, ?string $correo): void
    {
        $this->exigirTablas();
        $f = $this->exigirFirmante($idFirmante, $idEmpresa);
        $correo = $this->rules->normalizarCorreo($correo);
        $this->repo->beginTransaction();
        try {
            $this->repo->actualizarCorreo($idFirmante, $idEmpresa, $correo, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'actualizar_correo', 'ef_presentacion_firmantes', $idFirmante,
                ['correo' => $f['correo']], ['correo' => $correo]);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Envía al firmante el enlace de firma, con los PDF que debe firmar adjuntos. */
    public function enviarEnlace(int $idEmpresa, int $idUsuario, int $idFirmante): string
    {
        $this->exigirTablas();
        $f = $this->exigirFirmante($idFirmante, $idEmpresa);
        if ($f['estado'] === 'firmado') {
            throw new InvalidArgumentException($f['nombre'] . ' ya firmó todos sus documentos.');
        }
        if (empty($f['correo'])) {
            throw new InvalidArgumentException('Escriba el correo de ' . $f['nombre'] . ' antes de enviar el enlace.');
        }
        $p = $this->exigirPresentacion((int) $f['id_presentacion'], $idEmpresa);
        if ($p['estado'] !== 'cerrada') {
            throw new InvalidArgumentException('La presentación no está cerrada.');
        }
        $empresa = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
        $docs = json_decode((string) $f['documentos'], true) ?: [];
        $adjuntos = [];
        foreach ($docs as $d) {
            $a = $this->repo->getArchivo((int) $f['id_presentacion'], $d, $idEmpresa);
            if ($a) {
                $adjuntos[] = ['contenido' => $this->leerArchivo($a), 'nombre' => $this->nombreArchivo($d, (int) $p['anio'])];
            }
        }
        $e = static fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $lista = implode('', array_map(static fn (string $d): string => '<li>' . $e(PresentacionFirmasRules::DOCUMENTOS[$d] ?? $d) . '</li>', $docs));
        $enlace = $this->enlace($f['token']);
        $html = '<p>Estimado(a) ' . $e($f['nombre']) . ':</p>'
            . '<p><strong>' . $e($empresa['nombre'] ?? '') . '</strong> le solicita firmar electrónicamente, como '
            . $e($f['cargos']) . ', los siguientes documentos de la presentación de estados financieros del año ' . (int) $p['anio'] . ':</p>'
            . '<ul>' . $lista . '</ul>'
            . '<p>Los documentos van adjuntos para su revisión. Para firmarlos, abra el siguiente enlace, seleccione el archivo de su '
            . 'firma electrónica (.p12) y escriba su clave:</p>'
            . '<p style="margin:18px 0"><a href="' . $e($enlace) . '" style="background:#1f3864;color:#fff;padding:10px 18px;border-radius:4px;text-decoration:none">Firmar documentos</a></p>'
            . '<p style="color:#666;font-size:12px">Su firma electrónica y su clave se usan solo para firmar en ese momento: no se guardan. '
            . 'Si no reconoce esta solicitud, ignore este correo.<br>Enlace: ' . $e($enlace) . '</p>';

        $primero = array_shift($adjuntos);
        $ok = (new \App\Services\EnvioDocumentosSRIService())->enviarPdfSimple(
            $idEmpresa, (string) $f['correo'], (string) $f['nombre'],
            'Firma de estados financieros ' . (int) $p['anio'] . ' — ' . ($empresa['nombre'] ?? ''),
            $html, $primero['contenido'] ?? '', pathinfo($primero['nombre'] ?? 'documento.pdf', PATHINFO_FILENAME),
            (string) ($empresa['nombre'] ?? ''), $adjuntos
        );
        if (!$ok) {
            throw new RuntimeException('No se pudo enviar el correo. Revise la configuración de correo de la empresa.');
        }
        $this->repo->beginTransaction();
        try {
            $this->repo->registrarEnvio($idFirmante, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'enviar_enlace_firma', 'ef_presentacion_firmantes', $idFirmante, null,
                ['correo' => $f['correo'], 'documentos' => $docs]);
            $this->repo->commit();
        } catch (\Throwable $ex) {
            $this->repo->rollBack();
            throw $ex;
        }
        return (string) $f['correo'];
    }

    /** El representante legal firma con la firma electrónica de la empresa. */
    public function firmarConEmpresa(int $idEmpresa, int $idUsuario, int $idFirmante, string $ip): void
    {
        $this->exigirTablas();
        $f = $this->exigirFirmante($idFirmante, $idEmpresa);
        if (empty($f['es_representante'])) {
            throw new InvalidArgumentException('La firma de la empresa solo se usa para el representante legal.');
        }
        $cfg = (new \App\Services\Sri\SriEnvioService())->getFirmaConfig($idEmpresa);
        if (!$cfg || !is_file((string) $cfg['archivo_path'])) {
            throw new InvalidArgumentException('La empresa no tiene firma electrónica activa (Configuración › Empresas). Envíe el enlace al representante.');
        }
        try {
            $certs = (new FirmadorXmlService())->cargarCertificado((string) $cfg['archivo_path'], (string) $cfg['p12_password']);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('No se pudo abrir la firma electrónica de la empresa. Revísela en Configuración › Empresas.');
        }
        $this->firmar($f, $idEmpresa, $certs, 'empresa', $ip, $idUsuario);
    }

    /** Firmante por el enlace (página pública). Null si el enlace no vale. */
    public function firmantePorToken(string $token): ?array
    {
        if (!$this->tablasListas() || !preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;
        }
        $f = $this->repo->getFirmantePorToken($token);
        if ($f === null) {
            return null;
        }
        $docs = json_decode((string) $f['documentos'], true) ?: [];
        $hechas = $this->repo->firmasHechas((int) $f['id_presentacion'], (int) $f['id_empresa']);
        $f['lista'] = [];
        foreach ($docs as $d) {
            $a = $this->repo->getArchivo((int) $f['id_presentacion'], $d, (int) $f['id_empresa']);
            $f['lista'][] = [
                'documento' => $d,
                'nombre'    => PresentacionFirmasRules::DOCUMENTOS[$d] ?? $d,
                'firmado'   => $a && isset($hechas[$a['id'] . ':' . $f['id']]),
            ];
        }
        $f['bloqueado'] = (int) $f['intentos_fallidos'] >= PresentacionFirmasRules::MAX_INTENTOS;
        return $f;
    }

    /**
     * Firma desde el enlace con el .p12 que sube la persona. El archivo y la clave solo se
     * usan aquí; el controlador borra el temporal al terminar.
     */
    public function firmarPorToken(string $token, ?array $archivo, string $clave, string $ip): array
    {
        $f = $this->firmantePorToken($token);
        if ($f === null) {
            throw new InvalidArgumentException('El enlace no es válido o ya no está disponible.');
        }
        if ($f['estado'] === 'firmado') {
            throw new InvalidArgumentException('Usted ya firmó estos documentos. ¡Gracias!');
        }
        if ($f['bloqueado']) {
            throw new InvalidArgumentException('Este enlace se bloqueó por demasiados intentos fallidos. Pida a la empresa un nuevo envío.');
        }
        $ruta = $this->rules->validarArchivoP12($archivo, $clave);
        try {
            $certs = (new FirmadorXmlService())->cargarCertificado($ruta, $clave);
        } catch (\Throwable $e) {
            $this->repo->sumarIntentoFallido((int) $f['id']);
            throw new InvalidArgumentException('No se pudo abrir la firma: la clave es incorrecta o el archivo no es una firma electrónica.');
        }
        try {
            $this->rules->validarCertificado($certs['cert'], (string) $f['identificacion'], $f['nombre']);
        } catch (InvalidArgumentException $e) {
            $this->repo->sumarIntentoFallido((int) $f['id']);
            throw $e;
        }
        $this->firmar($f, (int) $f['id_empresa'], $certs, 'enlace', $ip, null);
        return $this->firmantePorToken($token) ?? $f;
    }

    /** PDF vigente de un documento (con las firmas que lleve) para descargar. */
    public function archivo(int $idPresentacion, string $documento, int $idEmpresa): array
    {
        $this->exigirTablas();
        $documento = $this->rules->normalizarDocumento($documento);
        $p = $this->exigirPresentacion($idPresentacion, $idEmpresa);
        $a = $this->repo->getArchivo($idPresentacion, $documento, $idEmpresa);
        if (!$a) {
            throw new InvalidArgumentException('Ese documento no está en el proceso de firmas.');
        }
        return ['contenido' => $this->leerArchivo($a), 'nombre' => $this->nombreArchivo($documento, (int) $p['anio'], (int) $a['firmas_hechas'] >= (int) $a['firmas_requeridas'])];
    }

    /** PDF de un documento desde el enlace: solo los que le toca firmar a esa persona. */
    public function archivoPorToken(string $token, string $documento): array
    {
        $f = $this->firmantePorToken($token);
        if ($f === null || !in_array($documento, array_column($f['lista'], 'documento'), true)) {
            throw new InvalidArgumentException('El enlace no es válido o el documento no está disponible.');
        }
        return $this->archivo((int) $f['id_presentacion'], $documento, (int) $f['id_empresa']);
    }

    /** Al reabrir la presentación (dentro de su transacción): las firmas ya no corresponden. */
    public function anularProceso(int $idPresentacion, int $idEmpresa, int $idUsuario): int
    {
        if (!$this->repo->tablasListas()) {
            return 0;
        }
        $n = $this->repo->anularProceso($idPresentacion, $idEmpresa, $idUsuario);
        if ($n > 0) {
            $this->log->registrar($idUsuario, $idEmpresa, 'anular_firmas', 'ef_presentaciones', $idPresentacion, null,
                ['motivo' => 'reabrir la presentación', 'registros' => $n]);
        }
        return $n;
    }

    // ─── Firma ────────────────────────────────────────────────────────────

    /** Agrega la firma de la persona a cada documento que le falta; todo o nada. */
    /**
     * Sello visible de la firma: en el primer espacio de firma de esa persona en el documento
     * (si se guardaron las posiciones al iniciar). Sin posiciones, la firma queda invisible.
     *
     * @return array{pagina:int, rect:array, lineas:list<array{0:string,1:bool}>}|null
     */
    private function sello(array $archivo, array $firmante, array $cert): ?array
    {
        $pos = json_decode((string) ($archivo['posiciones_firma'] ?? ''), true);
        if (!is_array($pos)) {
            return null;
        }
        $id = $this->rules->normalizarIdentificacion((string) $firmante['identificacion']);
        foreach ($pos as $p) {
            if (isset($p['pagina'], $p['rect']) && count($p['rect']) === 4
                && $this->rules->normalizarIdentificacion((string) ($p['id'] ?? '')) === $id) {
                return ['pagina' => (int) $p['pagina'], 'rect' => array_map('floatval', $p['rect']),
                    'lineas' => self::lineasSello((string) $firmante['nombre'], $cert)];
            }
        }
        return null;
    }

    /**
     * Texto del sello visible (también lo usa el «PDF firmado» de los reportes).
     *
     * @return list<array{0:string,1:bool}> [texto, negrita]
     */
    public static function lineasSello(string $nombre, array $cert): array
    {
        preg_match('/CN=([^,]+)/', (string) $cert['emisor'], $cn);
        return array_values(array_filter([
            ['Firmado electrónicamente por:', false],
            [mb_strtoupper($nombre), true],
            ['Fecha: ' . date('d-m-Y H:i:s'), false],
            isset($cn[1]) ? ['Emisor: ' . trim($cn[1]), false] : null,
        ]));
    }

    private function firmar(array $f, int $idEmpresa, array $certs, string $metodo, string $ip, ?int $idUsuario): void
    {
        $cert = $this->rules->validarCertificado($certs['cert'], (string) $f['identificacion'], $f['nombre']);
        $firmador = new PdfFirmaIncremental();
        $escritos = [];
        $this->repo->beginTransaction();
        try {
            $idP = (int) $f['id_presentacion'];
            $this->repoPresentacion->lockPresentacion($idP);
            $f = $this->exigirFirmante((int) $f['id'], $idEmpresa);
            if ($f['estado'] === 'firmado') {
                throw new InvalidArgumentException($f['nombre'] . ' ya firmó todos sus documentos.');
            }
            $p = $this->exigirPresentacion($idP, $idEmpresa);
            if ($p['estado'] !== 'cerrada') {
                throw new InvalidArgumentException('La presentación se reabrió: las firmas se anularon.');
            }
            $hechas = $this->repo->firmasHechas($idP, $idEmpresa);
            $docs = json_decode((string) $f['documentos'], true) ?: [];
            $firmados = [];
            foreach ($docs as $d) {
                $a = $this->repo->getArchivo($idP, $d, $idEmpresa);
                if (!$a || isset($hechas[$a['id'] . ':' . $f['id']])) {
                    continue;
                }
                $this->repo->lockArchivo((int) $a['id']);
                $a = $this->repo->getArchivo($idP, $d, $idEmpresa);
                $pdf = $this->leerArchivo($a);
                $firmado = $firmador->firmar($pdf, $certs['cert'], $certs['pkey'], $certs['extracerts'] ?? [], [
                    'nombre' => $f['nombre'],
                    'razon'  => $f['cargos'] . ' — ' . (PresentacionFirmasRules::DOCUMENTOS[$d] ?? $d) . ' ' . $p['anio'],
                    'lugar'  => 'Ecuador',
                    'campo'  => 'Firma ' . $f['identificacion'],
                    'visible' => $this->sello($a, $f, $cert),
                ]);
                $hash = hash('sha256', $firmado);
                $ruta = $this->guardarArchivo($idEmpresa, $idP, $d, $firmado);
                $escritos[] = $ruta;
                if (!$this->repo->actualizarArchivoFirmado((int) $a['id'], $idEmpresa, (string) $a['hash_sha256'], $ruta, $hash, $idUsuario)) {
                    throw new RuntimeException('El documento cambió mientras se firmaba. Intente de nuevo.');
                }
                $this->repo->crearFirma($idEmpresa, $idP, (int) $a['id'], (int) $f['id'], $metodo, $cert, $ip, (string) $a['hash_sha256'], $hash, $idUsuario);
                $firmados[] = $d;
            }
            $this->repo->marcarFirmado((int) $f['id'], $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario ?? 0, $idEmpresa, $metodo === 'empresa' ? 'firmar_con_empresa' : 'firmar_por_enlace',
                'ef_presentacion_firmantes', (int) $f['id'], ['estado' => 'pendiente'],
                ['estado' => 'firmado', 'documentos' => $firmados, 'certificado' => $cert['sujeto'], 'serie' => $cert['serie'], 'ip' => $ip]);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            $this->borrarArchivos($escritos);
            throw $e;
        }
    }

    /**
     * Una persona por identificación, con sus cargos y los documentos que firma. Todas deben
     * tener identificación (su certificado la debe traer).
     *
     * @param array<string, array{firmantes: list<array{cargo:string, nombre:string, id:string}>}> $docs
     */
    private function agruparFirmantes(array $docs, int $idEmpresa, array $dPaquete): array
    {
        $soc = $this->societarios->getDatos($idEmpresa);
        $ficha = $soc['ficha'] ?? [];
        $correos = [];
        foreach (array_merge($soc['administradores'] ?? [], $soc['socios'] ?? []) as $x) {
            $id = $this->rules->normalizarIdentificacion($x['identificacion'] ?? '');
            if ($id !== '' && !empty($x['correo']) && !isset($correos[$id])) {
                $correos[$id] = (string) $x['correo'];
            }
        }
        $rep = PresentacionAnualPdfService::firmantesPaquete($dPaquete)[0];
        $idRep = $this->rules->normalizarIdentificacion($rep['id']);
        $idCont = $this->rules->normalizarIdentificacion((string) ($dPaquete['empresa']['ruc_contador'] ?? ''));
        if ($idRep !== '' && !empty($ficha['correo_representante'])) $correos[$idRep] = (string) $ficha['correo_representante'];
        if ($idCont !== '' && !empty($ficha['correo_contador'])) $correos[$idCont] = (string) $ficha['correo_contador'];

        $personas = [];
        $faltan = [];
        foreach ($docs as $documento => $x) {
            foreach ($x['firmantes'] as $fi) {
                $id = $this->rules->normalizarIdentificacion($fi['id'] ?? '');
                $nombre = trim((string) ($fi['nombre'] ?? ''));
                $cargo = mb_strtolower(trim((string) $fi['cargo']));
                $cargo = mb_strtoupper(mb_substr($cargo, 0, 1)) . mb_substr($cargo, 1);
                if ($id === '' || $nombre === '') {
                    $faltan[] = $cargo . ($nombre !== '' ? ' (' . $nombre . ')' : '') . ' — ' . PresentacionFirmasRules::DOCUMENTOS[$documento];
                    continue;
                }
                $personas[$id] ??= ['identificacion' => $id, 'nombre' => mb_strtoupper($nombre), 'cargos' => [], 'documentos' => [],
                    'correo' => $correos[$id] ?? '', 'es_representante' => $id === $idRep];
                if (!in_array($cargo, $personas[$id]['cargos'], true)) $personas[$id]['cargos'][] = $cargo;
                if (!in_array($documento, $personas[$id]['documentos'], true)) $personas[$id]['documentos'][] = $documento;
            }
        }
        if ($faltan) {
            throw new InvalidArgumentException("Para firmar, cada firmante necesita nombre e identificación. Faltan en:\n- " . implode("\n- ", array_unique($faltan))
                . "\nComplételos en Datos societarios, en Configuración › Empresas (contador) o en los datos del documento.");
        }
        foreach ($personas as &$pp) {
            $pp['cargos'] = mb_substr(implode(' · ', $pp['cargos']), 0, 1000);
        }
        unset($pp);
        // Representante primero
        uasort($personas, static fn (array $a, array $b): int => (int) $b['es_representante'] <=> (int) $a['es_representante']);
        return array_values($personas);
    }

    // ─── Archivos ─────────────────────────────────────────────────────────

    private function guardarArchivo(int $idEmpresa, int $idPresentacion, string $documento, string $pdf): string
    {
        $rel = self::DIR . '/' . $idEmpresa . '/' . $idPresentacion . '/' . $documento . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.pdf';
        $abs = MVC_ROOT . '/storage/' . $rel;
        if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0775, true) && !is_dir(dirname($abs))) {
            throw new RuntimeException('No se pudo crear la carpeta de los documentos firmados.');
        }
        if (file_put_contents($abs, $pdf, LOCK_EX) !== strlen($pdf)) {
            throw new RuntimeException('No se pudo guardar el documento.');
        }
        return $rel;
    }

    private function leerArchivo(array $a): string
    {
        $abs = MVC_ROOT . '/storage/' . $a['archivo_ruta'];
        $pdf = is_file($abs) ? file_get_contents($abs) : false;
        if ($pdf === false) {
            throw new RuntimeException('No se encontró el archivo del documento en el servidor.');
        }
        if (!hash_equals((string) $a['hash_sha256'], hash('sha256', $pdf))) {
            throw new RuntimeException('El archivo del documento no coincide con el registrado (pudo ser alterado). No se usa.');
        }
        return $pdf;
    }

    private function borrarArchivos(array $rutas): void
    {
        foreach ($rutas as $r) {
            $abs = MVC_ROOT . '/storage/' . $r;
            if (is_file($abs)) @unlink($abs);
        }
    }

    private function nombreArchivo(string $documento, int $anio, bool $completo = false): string
    {
        $n = strtr(PresentacionFirmasRules::DOCUMENTOS[$documento] ?? $documento, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
        return preg_replace('/[^A-Za-z0-9]+/', '_', $n) . '_' . $anio . ($completo ? '_firmado' : '') . '.pdf';
    }

    private function enlace(string $token): string
    {
        return url_absoluta('firmar-presentacion/' . $token);
    }

    private function exigirPresentacion(int $id, int $idEmpresa): array
    {
        $p = $id > 0 ? $this->repoPresentacion->get($id, $idEmpresa) : null;
        if ($p === null) {
            throw new RuntimeException('La presentación no existe o fue eliminada.');
        }
        return $p;
    }

    private function exigirFirmante(int $id, int $idEmpresa): array
    {
        $f = $id > 0 ? $this->repo->getFirmante($id, $idEmpresa) : null;
        if ($f === null) {
            throw new RuntimeException('El firmante no existe o el proceso de firmas se anuló.');
        }
        return $f;
    }

    private function exigirTablas(): void
    {
        if (!$this->tablasListas()) {
            throw new RuntimeException('Falta aplicar en la base de datos el script database/2026-12-15_presentacion_firmas.sql.');
        }
    }
}
