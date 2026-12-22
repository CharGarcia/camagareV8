<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Services\Sri\SriSesionPortalService;
use App\Services\SriService;
use App\Services\modulos\DescargaPdfService;
use App\Services\modulos\DescargaSriVistaPreviaService;
use App\Services\modulos\DocumentoAutomatedRegisterService;
use App\Services\modulos\DocumentoEntreEmpresasService;
use App\Services\modulos\SriDescargaAutomaticaService;
use App\models\Usuario;
use App\models\EmpresaAsignada;
use App\models\SriConfigDescarga;
use App\repositories\modulos\DocumentoIgnoradoRepository;
use App\repositories\modulos\EmpresaRepository;
use App\repositories\modulos\SriConfigDescargaRepository;
use Exception;
use Throwable;

/**
 * Las acciones agente*Ajax NO llevan guard de sesión ni de permisos a propósito:
 * las llama la extensión de Chrome del operador, que se identifica con el token
 * personal del usuario (usuarios.agente_token), no con una sesión del navegador.
 * El resto de acciones sí exigen el permiso del submódulo 'modulos/descargas_sri'.
 */
class DescargasSriController extends BaseModuloController
{
    private const RUTA_MODULO = 'modulos/descargas_sri';

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    public function index(): void
    {
        $this->requireLeer();

        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $this->viewWithLayout('layouts.main', 'modulos.descargas_sri.index', [
            'titulo'      => 'Descargas SRI',
            'fullWidth'   => true,
            'rucEmpresa'  => $_SESSION['ruc_empresa'] ?? '',
            // Token del agente (autogenerado): la vista lo entrega a la extensión sin que el usuario lo configure.
            'agenteToken' => $idUsuario > 0 ? (new Usuario())->asegurarAgenteToken($idUsuario) : '',
            // Versión publicada de la extensión (leída de su manifest.json), para avisar al
            // usuario cuál es la versión vigente junto al botón de instalación.
            'extensionVersion' => $this->obtenerVersionExtension(),
            // La tarjeta de la contraseña del portal SRI solo se pinta para nivel 2 y 3
            // (ver puedeAdministrarCredenciales); el endpoint que la guarda lo revalida.
            'puedeCredenciales' => $this->puedeAdministrarCredenciales(),
            // Pestaña «Desde PDF»: empresas cuya IA puede usar el superadministrador
            // (lista vacía para los demás niveles, así el botón no se pinta).
            'empresasIa' => $this->empresasIaPrestables(),
            // La pestaña solo se pinta si la empresa tiene IA propia o el usuario es nivel 3.
            'mostrarPdf' => $this->puedeUsarPdf(),
            // Pestaña «Ingreso manual» (sin IA, solo emitidos): datos de la empresa como emisor.
            'emisorManual' => $this->emisorManual(),
            // Modo de cálculo del IVA por serie (001-001), para calcular el IVA del ingreso manual.
            'modosIvaSerie' => $this->modosIvaSerie(),
            // 'perm' => $this->getPermisos('descargas_sri')
        ]);
    }

    /**
     * Versión publicada de la extensión de Chrome, leída directamente de su manifest.json
     * (viaja en el mismo repo, carpeta `extension/`), para no tener que duplicar el número
     * a mano en la vista cada vez que se sube una versión nueva.
     */
    private function obtenerVersionExtension(): string
    {
        $manifest = MVC_ROOT . '/extension/manifest.json';
        if (!is_file($manifest)) return '';
        $data = json_decode((string) file_get_contents($manifest), true);
        return is_array($data) ? (string) ($data['version'] ?? '') : '';
    }

    /**
     * Procesa una clave de acceso (o varias separadas por coma/salto de línea)
     */
    public function procesarClavesAccesoAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }

        $claves = $_POST['claves'] ?? '';
        $clavesArr = array_filter(array_map('trim', explode("\n", str_replace(',', "\n", $claves))));

        if (empty($clavesArr)) {
            echo json_encode(['ok' => false, 'error' => 'No se proporcionaron claves de acceso válidas.']);
            return;
        }

        $sriService = new SriService();
        $registerService = new DocumentoAutomatedRegisterService();
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $resultados = [];

        // Soltar el candado de la sesión antes de esperar al SRI (una consulta por clave): si
        // no, las demás peticiones del usuario hacen fila hasta que termine todo el lote.
        session_write_close();

        foreach ($clavesArr as $clave) {
            if (strlen($clave) !== 49) {
                $resultados[] = [
                    'clave' => $clave,
                    'estado' => 'ERROR',
                    'mensaje' => 'La longitud de la clave no es 49 dígitos.'
                ];
                continue;
            }

            $respuesta = $sriService->obtenerComprobanteXml($clave);
            
            $xmlFile = null;
            $mensaje = $respuesta['mensaje'] ?? '';
            $infoDetalle = null;
            $estadoRegistro = 'PENDIENTE';

            if ($respuesta['ok'] && !empty($respuesta['xml'])) {
                $xmlFile = base64_encode($respuesta['xml']);
                
                // Registro automático
                $resRegistro = $registerService->procesarYRegistrar($respuesta['xml'], $idEmpresa, $idUsuario);
                
                if ($resRegistro['ok']) {
                    $estadoRegistro = $resRegistro['estado_registro'] ?? 'PROCESADO';
                    $mensaje = $resRegistro['mensaje'] ?? 'Procesado correctamente.';
                    $infoDetalle = $resRegistro;
                } else {
                    $estadoRegistro = 'ERROR';
                    $mensaje = 'XML obtenido pero error en registro: ' . ($resRegistro['error'] ?? 'Error desconocido.');
                }
            } elseif (SriService::claveFueraDePlazoConsulta($clave)) {
                // El SRI no responde por documentos de hace más de un mes: se indica la
                // alternativa (Carga Masiva XML) en vez del error técnico de la consulta.
                $mensaje = SriService::MENSAJE_FUERA_DE_PLAZO;
            } elseif (empty($mensaje)) {
                $mensaje = 'Error al consultar el comprobante en el SRI.';
            }

            $resultados[] = [
                'clave' => $clave,
                'estado' => $respuesta['estado'] ?? 'DESCONOCIDO',
                'estado_registro' => $estadoRegistro,
                'mensaje' => $mensaje,
                'info' => $infoDetalle,
                'ok' => $respuesta['ok'],
                'xml_base64' => $xmlFile
            ];
        }

        // Aprobación de compras: un solo correo con todas las que quedaron
        // pendientes en este lote, en vez de uno por comprobante.
        $registerService->notificarComprasPendientes();

        echo json_encode(['ok' => true, 'resultados' => $resultados]);
        exit;
    }

    /** Clave de sesión donde se guarda el XML consultado para la vista previa. */
    private const SESION_VISTA_PREVIA = 'descargas_sri_vista_previa';

    /**
     * Pestaña «Por Clave de Acceso»: consulta el comprobante en el SRI y devuelve
     * su detalle para mostrarlo en un modal, SIN registrarlo. El XML queda en la
     * sesión (por empresa) para que «Registrar» use exactamente lo que se mostró,
     * sin que el XML viaje desde el navegador.
     */
    public function consultarClaveAccesoAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            exit;
        }

        $clave = preg_replace('/\D/', '', (string) ($_POST['clave'] ?? '')) ?? '';
        if (strlen($clave) !== 49) {
            echo json_encode(['ok' => false, 'error' => 'Ingrese una clave de acceso válida de 49 dígitos.']);
            exit;
        }

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        if ($idEmpresa <= 0) {
            echo json_encode(['ok' => false, 'error' => 'No hay una empresa activa.']);
            exit;
        }

        // Soltar el candado de la sesión mientras se espera al SRI.
        session_write_close();

        try {
            $respuesta = (new SriService())->obtenerComprobanteXml($clave);

            if (empty($respuesta['ok']) || empty($respuesta['xml'])) {
                $mensaje = SriService::claveFueraDePlazoConsulta($clave)
                    ? SriService::MENSAJE_FUERA_DE_PLAZO
                    : (($respuesta['mensaje'] ?? '') !== '' ? $respuesta['mensaje'] : 'El SRI no devolvió el comprobante.');
                echo json_encode(['ok' => false, 'error' => $mensaje, 'estado' => $respuesta['estado'] ?? '']);
                exit;
            }

            $vista = (new DescargaSriVistaPreviaService())->leer($respuesta['xml'], $idEmpresa);

            // Volver a abrir la sesión solo para guardar el XML de la vista previa
            // (se conservan los últimos 5 para no engordar la sesión).
            if (session_status() !== PHP_SESSION_ACTIVE) {
                @session_start();
            }
            $cache = $_SESSION[self::SESION_VISTA_PREVIA] ?? [];
            $cache[$idEmpresa . ':' . $clave] = $respuesta['xml'];
            $_SESSION[self::SESION_VISTA_PREVIA] = array_slice($cache, -5, null, true);
            session_write_close();

            echo json_encode([
                'ok'          => true,
                'clave'       => $clave,
                'vista'       => $vista,
                'xml_base64'  => base64_encode($respuesta['xml']),
                'pdf_disponible' => in_array(
                    \App\Services\modulos\DescargaSriClavePdfService::codDoc($respuesta['xml']),
                    \App\Services\modulos\DescargaSriClavePdfService::TIPOS_CON_PDF,
                    true
                ),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo leer el comprobante: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Pestaña «Por Clave de Acceso»: PDF (RIDE) del comprobante consultado. Usa el mismo XML
     * que quedó en la sesión al consultar (no vuelve al SRI ni registra nada). Lo pide el
     * botón PDF de la vista previa con CMG_pdfDocumento().
     */
    public function pdfClaveAccesoAjax(): void
    {
        $this->requireLeer();

        $clave     = preg_replace('/\D/', '', (string) ($_GET['clave'] ?? '')) ?? '';
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $xml       = $_SESSION[self::SESION_VISTA_PREVIA][$idEmpresa . ':' . $clave] ?? '';
        session_write_close();

        $error = static function (int $codigo, string $mensaje): void {
            http_response_code($codigo);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => $mensaje]);
            exit;
        };

        if (strlen($clave) !== 49 || $idEmpresa <= 0) {
            $error(400, 'Clave de acceso no válida.');
        }
        if (!is_string($xml) || $xml === '') {
            $error(404, 'El comprobante ya no está en la consulta. Vuelva a consultar la clave de acceso.');
        }

        try {
            $pdf = (new \App\Services\modulos\DescargaSriClavePdfService())->generar($xml, $idEmpresa);
        } catch (\RuntimeException $e) {
            $error(422, $e->getMessage());
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $error(500, 'No se pudo generar el PDF: ' . $e->getMessage());
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="' . $pdf['nombre'] . '"');
        header('Content-Length: ' . strlen($pdf['bytes']));
        echo $pdf['bytes'];
        exit;
    }

    public function registrarComprobanteAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $clave = $_POST['clave'] ?? '';
        $xmlBase64 = $_POST['xml_base64'] ?? '';

        if (empty($clave)) {
            echo json_encode(['ok' => false, 'error' => 'No se proporcionó la clave de acceso.']);
            return;
        }

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);

        // Vista previa (pestaña «Por Clave de Acceso»): usar el XML que se mostró en
        // el modal, guardado en la sesión al consultar; no el que mande el navegador.
        $xmlVistaPrevia = '';
        if (!empty($_POST['desde_vista_previa'])) {
            $k = $idEmpresa . ':' . $clave;
            $xmlVistaPrevia = (string) ($_SESSION[self::SESION_VISTA_PREVIA][$k] ?? '');
            unset($_SESSION[self::SESION_VISTA_PREVIA][$k]);
            $xmlBase64 = '';
        }

        // Soltar el candado de la sesión antes de esperar al SRI: si no, las demás peticiones
        // del usuario hacen fila hasta que responda.
        session_write_close();

        try {
            $xmlString = '';
            if ($xmlVistaPrevia !== '') {
                $xmlString = $xmlVistaPrevia;
            } elseif (!empty($xmlBase64)) {
                $xmlString = base64_decode($xmlBase64);
            } else {
                // Si no viene el XML, intentamos consultarlo de nuevo (o buscarlo en cache si hubiera)
                $sriService = new SriService();
                $resp = $sriService->obtenerComprobanteXml($clave);
                if ($resp['ok']) {
                    $xmlString = $resp['xml'];
                } else {
                    throw new Exception("No se pudo obtener el XML del SRI para la clave $clave");
                }
            }

            $registerService = new DocumentoAutomatedRegisterService();

            $res = $registerService->procesarYRegistrar($xmlString, $idEmpresa, $idUsuario);

            // Aprobación de compras: si el comprobante quedó pendiente, avisa a
            // los aprobadores (aquí es uno solo, pero usa el mismo camino que el lote).
            $registerService->notificarComprasPendientes();

            echo json_encode($res);

        } catch (Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Procesa el archivo TXT descargado del SRI
     */
    public function procesarTxtSriAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        if (!isset($_FILES['archivo_txt']) || $_FILES['archivo_txt']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['ok' => false, 'error' => 'No se pudo subir el archivo TXT.']);
            return;
        }

        if (strtolower(pathinfo((string) $_FILES['archivo_txt']['name'], PATHINFO_EXTENSION)) !== 'txt') {
            echo json_encode(['ok' => false, 'error' => 'El archivo debe ser de tipo TXT (.txt), el que descarga desde el portal del SRI.']);
            return;
        }

        $contenido = file_get_contents($_FILES['archivo_txt']['tmp_name']);
        $lineas = explode("\n", str_replace("\r", "", $contenido));
        
        $clavesEncontradas = [];
        $headerIndex = -1;

        if (!empty($lineas)) {
            // Intentar detectar la columna CLAVE_ACCESO en la primera línea o cabecera
            $headers = explode("\t", $lineas[0]);
            foreach ($headers as $idx => $h) {
                if (trim($h) === 'CLAVE_ACCESO') {
                    $headerIndex = $idx;
                    break;
                }
            }

            if ($headerIndex !== -1) {
                // Procesar por columna
                for ($i = 1; $i < count($lineas); $i++) {
                    $cols = explode("\t", $lineas[$i]);
                    if (isset($cols[$headerIndex])) {
                        $c = trim($cols[$headerIndex]);
                        if (strlen($c) === 49 && is_numeric($c)) {
                            $clavesEncontradas[] = $c;
                        }
                    }
                }
            } else {
                // Fallback a regex si no se detecta la estructura de columnas
                preg_match_all('/\b\d{49}\b/', $contenido, $matches);
                $clavesEncontradas = $matches[0] ?? [];
            }
        }

        $clavesEncontradas = array_values(array_unique($clavesEncontradas));

        if (empty($clavesEncontradas)) {
            echo json_encode(['ok' => false, 'error' => 'No se encontraron claves de acceso válidas en el archivo TXT.']);
            return;
        }

        echo json_encode([
            'ok' => true, 
            'claves' => $clavesEncontradas,
            'total' => count($clavesEncontradas),
            'mensaje' => count($clavesEncontradas) . ' claves detectadas. Listas para procesar.'
        ]);
        exit;
    }

    /**
     * Procesa archivos XML subidos masivamente
     */
    public function procesarArchivosXmlAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        if (!isset($_FILES['archivos_xml'])) {
            echo json_encode(['ok' => false, 'error' => 'No se recibieron archivos XML.']);
            return;
        }

        $archivos = $_FILES['archivos_xml'];
        $total = count($archivos['name']);
        $resultados = [];

        $registerService = new DocumentoAutomatedRegisterService();
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);

        // Mismo advisory lock (namespace 815) que usa el registro desde el agente:
        // serializa por RUC (no por empresa/establecimiento — el SRI no distingue
        // establecimiento comprador, así que dos filas de `empresas` con el mismo RUC
        // deben tratarse como un solo flujo). Sin esto, subir el mismo lote dos veces en
        // paralelo (doble clic, dos pestañas, o dos establecimientos del mismo RUC) abre
        // la ventana entre el chequeo de existencia y el INSERT, y se duplican documentos.
        $db     = \App\core\Database::getConnection();
        $lockNs = 815;
        $ruc    = (string) ((new EmpresaRepository())->getRucPorId($idEmpresa) ?? $idEmpresa);
        $stLock = $db->prepare('SELECT pg_try_advisory_lock(?, hashtext(?))');
        $stLock->execute([$lockNs, $ruc]);
        if (!$stLock->fetchColumn()) {
            echo json_encode([
                'ok'       => false,
                'en_curso' => true,
                'error'    => 'Ya hay un registro de comprobantes en curso para esta empresa. Espera a que termine antes de subir más XML.',
            ]);
            exit;
        }

        try {
            for ($i = 0; $i < $total; $i++) {
                $nombre = $archivos['name'][$i];
                $tmp = $archivos['tmp_name'][$i];
                $error = $archivos['error'][$i];

                if ($error !== UPLOAD_ERR_OK) {
                    $resultados[] = ['clave' => $nombre, 'estado' => 'ERROR', 'mensaje' => 'Error al subir archivo.'];
                    continue;
                }

                if (strtolower(pathinfo((string) $nombre, PATHINFO_EXTENSION)) !== 'xml') {
                    $resultados[] = [
                        'clave' => $nombre, 'estado' => 'ERROR', 'estado_registro' => 'ERROR',
                        'mensaje' => 'El archivo no es de tipo XML (.xml); no se procesó.',
                    ];
                    continue;
                }

                $xmlContent = file_get_contents($tmp);

                try {
                    $res = $registerService->procesarYRegistrar($xmlContent, $idEmpresa, $idUsuario);

                    $resultados[] = [
                        'clave' => $res['numero_documento'] ?? $nombre,
                        'estado' => $res['ok'] ? 'AUTORIZADO' : 'ERROR',
                        'estado_registro' => $res['estado_registro'] ?? 'ERROR',
                        'mensaje' => $res['mensaje'] ?? ($res['error'] ?? 'Error desconocido'),
                        'info' => $res,
                        'ok' => $res['ok'],
                        'xml_base64' => base64_encode($xmlContent)
                    ];
                } catch (Throwable $e) {
                    \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
                    $resultados[] = ['clave' => $nombre, 'estado' => 'ERROR', 'mensaje' => $e->getMessage()];
                }
            }
        } finally {
            $db->prepare('SELECT pg_advisory_unlock(?, hashtext(?))')->execute([$lockNs, $ruc]);
        }

        // Aprobación de compras: un solo correo con todas las pendientes, en vez de uno
        // por comprobante. La pantalla envía la carga en varios lotes (peticiones) con
        // `aviso_al_cierre=1`: cada lote guarda sus pendientes en la sesión y el correo
        // sale una sola vez en cerrarCargaXmlAjax(). Sin ese campo, avisa aquí mismo.
        if (($_POST['aviso_al_cierre'] ?? '') === '1') {
            $nuevas = $registerService->tomarComprasPendientes();
            if ($nuevas) {
                $_SESSION[self::SESION_PENDIENTES_XML] = array_merge(
                    (array) ($_SESSION[self::SESION_PENDIENTES_XML] ?? []),
                    $nuevas
                );
            }
        } else {
            $registerService->notificarComprasPendientes();
        }

        echo json_encode(['ok' => true, 'resultados' => $resultados, 'total' => $total]);
        exit;
    }

    /** Compras pendientes de aprobación acumuladas por los lotes de la Carga Masiva XML. */
    private const SESION_PENDIENTES_XML = 'sri_xml_compras_pendientes';

    /**
     * Cierra una Carga Masiva XML: envía UN correo a los aprobadores con todas las
     * compras que quedaron pendientes en sus lotes. Si una carga anterior no llegó a
     * cerrarse (se cerró la pestaña, se cortó la conexión), sus pendientes siguen en
     * la sesión y salen en este mismo aviso.
     */
    public function cerrarCargaXmlAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $pendientes = (array) ($_SESSION[self::SESION_PENDIENTES_XML] ?? []);
        unset($_SESSION[self::SESION_PENDIENTES_XML]);
        // El envío del correo puede tardar: no frenar las demás peticiones del usuario.
        session_write_close();

        $notificadas = 0;
        // El aviso se arma por empresa (el correo va a los aprobadores de cada una):
        // si quedó algo de una carga sin cerrar hecha en otra empresa, sale aparte.
        $porEmpresa = [];
        foreach ($pendientes as $p) {
            if (is_array($p) && !empty($p['id_empresa'])) {
                $porEmpresa[(int) $p['id_empresa']][] = $p;
            }
        }
        foreach ($porEmpresa as $grupo) {
            $registerService = new DocumentoAutomatedRegisterService();
            $registerService->agregarComprasPendientes($grupo);
            $notificadas += $registerService->notificarComprasPendientes();
        }

        echo json_encode(['ok' => true, 'notificadas' => $notificadas]);
        exit;
    }
    // ── Desde PDF (RIDE): leer con IA → revisar → registrar ─────────────────

    /** Nivel 3: el único que puede leer un PDF con la IA de otra empresa. */
    private function esSuperAdmin(): bool
    {
        return (int) ($_SESSION['nivel'] ?? 1) === 3;
    }

    /**
     * La pestaña «Desde PDF» existe solo si la empresa activa tiene su propia IA o
     * si el usuario es superadministrador (que puede usar la de otra empresa).
     * Decide si se pinta la pestaña y lo revalidan sus dos endpoints.
     */
    private function puedeUsarPdf(): bool
    {
        if ($this->esSuperAdmin()) {
            return true;
        }
        try {
            return (new DescargaPdfService())->empresaTieneIa((int) ($_SESSION['id_empresa'] ?? 0));
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            return false;
        }
    }

    /** Modo de cálculo del IVA por serie de la empresa activa (vacío si no se puede leer). */
    private function modosIvaSerie(): array
    {
        try {
            return (new DescargaPdfService())->modosIvaPorSerie((int) ($_SESSION['id_empresa'] ?? 0));
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            return [];
        }
    }

    /** Emisor (la propia empresa) con que se precarga el ingreso manual. */
    private function emisorManual(): array
    {
        try {
            return (new DescargaPdfService())->emisorEmpresa((int) ($_SESSION['id_empresa'] ?? 0));
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            return [];
        }
    }

    /**
     * Empresas que pueden prestar su IA, para el botón «Usar IA de otra empresa».
     * Vacío para todo usuario que no sea superadministrador.
     */
    private function empresasIaPrestables(): array
    {
        if (!$this->esSuperAdmin()) {
            return [];
        }
        try {
            $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
            return array_values(array_filter(
                (new DescargaPdfService())->empresasConIa(),
                static fn(array $e): bool => $e['id_empresa'] !== $idEmpresa
            ));
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            return [];
        }
    }

    /**
     * Paso 1: lee un PDF y devuelve la propuesta de datos para la pantalla de
     * revisión. No registra nada.
     */
    public function leerPdfSriAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        if (!$this->puedeUsarPdf()) {
            echo json_encode(['ok' => false, 'error' => 'La lectura desde PDF no está disponible: la empresa no tiene IA configurada.']);
            return;
        }

        $archivo = $_FILES['archivo_pdf'] ?? null;
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$archivo || ($archivo['error'] ?? 1) !== UPLOAD_ERR_OK) {
            echo json_encode(['ok' => false, 'error' => 'No se pudo subir el PDF (revise que pese menos de 5 MB).']);
            return;
        }

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        // Usar la IA de otra empresa: solo el superadministrador. De cualquier otro
        // usuario el parámetro se ignora y se usa la IA de la empresa activa.
        $idEmpresaIa = $this->esSuperAdmin() ? ((int) ($_POST['id_empresa_ia'] ?? 0) ?: null) : null;
        // La lectura con IA tarda: se suelta el candado de la sesión para no frenar
        // las demás peticiones del usuario.
        session_write_close();
        @set_time_limit(240);

        try {
            $r = (new DescargaPdfService())->leer(
                (string) $archivo['tmp_name'],
                (string) ($archivo['name'] ?? 'comprobante.pdf'),
                (string) ($_POST['tipo'] ?? ''),
                $idEmpresa,
                $idUsuario,
                $idEmpresaIa
            );
            echo json_encode(['ok' => true] + $r);
        } catch (\InvalidArgumentException $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo leer el PDF. Intente de nuevo o cárguelo con su XML.']);
        }
        exit;
    }

    /**
     * Paso 2: registra el comprobante con los datos que el usuario revisó.
     * Con `solo_revisar=1` únicamente revalida (refresca avisos y opciones).
     */
    public function registrarPdfSriAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        // Ingreso manual: no usa IA (solo comprobantes emitidos por la empresa; lo valida
        // DescargaPdfRules). El registro de un PDF leído con IA sí exige la IA.
        $manual = ($_POST['origen'] ?? '') === 'manual';
        if (!$manual && !$this->puedeUsarPdf()) {
            echo json_encode(['ok' => false, 'errores' => ['El registro desde PDF no está disponible: la empresa no tiene IA configurada.']]);
            return;
        }

        // PDF de respaldo opcional del ingreso manual (no se lee; solo se guarda).
        $rutaPdfManual = null;
        if ($manual && isset($_FILES['archivo_pdf']) && ($_FILES['archivo_pdf']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['archivo_pdf']['error'] !== UPLOAD_ERR_OK
                || strtolower(pathinfo((string) $_FILES['archivo_pdf']['name'], PATHINFO_EXTENSION)) !== 'pdf') {
                echo json_encode(['ok' => false, 'errores' => ['El respaldo debe ser un archivo PDF (.pdf) de menos de 5 MB.']]);
                return;
            }
            $rutaPdfManual = (string) $_FILES['archivo_pdf']['tmp_name'];
        }

        $doc = json_decode((string) ($_POST['documento'] ?? ''), true);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_array($doc)) {
            echo json_encode(['ok' => false, 'errores' => ['No se recibieron los datos del comprobante.']]);
            return;
        }

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        session_write_close();

        try {
            $service = new DescargaPdfService();
            if (!empty($_POST['solo_revisar'])) {
                echo json_encode(['ok' => true] + $service->revisar($doc, $idEmpresa, $manual));
            } else {
                echo json_encode($service->registrar(
                    $doc,
                    (string) ($_POST['token_pdf'] ?? ''),
                    !empty($_POST['confirmar_avisos']),
                    $idEmpresa,
                    $idUsuario,
                    $manual,
                    $rutaPdfManual
                ));
            }
        } catch (\InvalidArgumentException $e) {
            echo json_encode(['ok' => false, 'errores' => [$e->getMessage()]]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'errores' => ['No se pudo registrar el comprobante: ' . $e->getMessage()]]);
        }
        exit;
    }

    /** Buscador de productos del detalle (ingreso manual). */
    public function buscarProductosAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');
        try {
            $termino = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
            echo json_encode(['ok' => true, 'productos' => (new DescargaPdfService())->buscarProductos(
                (int) ($_SESSION['id_empresa'] ?? 0),
                $termino,
                ($_GET['tipo'] ?? '') !== 'compra'
            )]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo buscar productos.']);
        }
        exit;
    }

    /** Buscador de clientes de la ventana de registro (tarjeta «Comprador»). */
    public function buscarClientesAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');
        try {
            $termino = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
            echo json_encode(['ok' => true, 'clientes' => (new DescargaPdfService())->buscarClientes(
                (int) ($_SESSION['id_empresa'] ?? 0),
                $termino
            )]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'No se pudo buscar clientes.']);
        }
        exit;
    }

    public function listarDocumentosIgnoradosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        
        $repo = new DocumentoIgnoradoRepository();
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idsGrupo = (new EmpresaRepository())->getIdsEmpresaMismoRuc($idEmpresa);

        $lista = $repo->getListadoGrupo($idsGrupo);
        echo json_encode(['ok' => true, 'data' => $lista]);
        exit;
    }

    public function agregarDocumentoIgnoradoAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');
        
        $clave = $_POST['clave_acceso'] ?? '';
        $np    = $_POST['nombre_proveedor'] ?? '';
        $fd    = $_POST['fecha_documento'] ?? '';
        $obs   = $_POST['observaciones'] ?? '';
        
        if (strlen($clave) !== 49) {
            echo json_encode(['ok' => false, 'error' => 'La clave de acceso debe tener 49 dígitos.']);
            return;
        }

        // Alcance: false = todos los establecimientos del RUC; true = solo este.
        $soloEst = ($_POST['solo_establecimiento'] ?? '0') === '1';

        $repo = new DocumentoIgnoradoRepository();
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $idsGrupo = (new EmpresaRepository())->getIdsEmpresaMismoRuc($idEmpresa);
        $log = new \App\Services\LogSistemaService();

        $propia = $repo->getVigente($clave, $idEmpresa);
        if ($propia) {
            $propiaSolo = in_array($propia['solo_establecimiento'], [true, 't', 'true', 1, '1'], true);
            if (!$soloEst && $propiaSolo && $repo->tieneAlcance()) {
                $repo->ampliarATodoElRuc((int) $propia['id'], 'MANUAL', $obs !== '' ? $obs : null, $idUsuario);
                $log->registrar($idUsuario, $idEmpresa, 'ACTUALIZAR', 'documentos_ignorados_sri', (int) $propia['id'],
                    ['solo_establecimiento' => true], ['solo_establecimiento' => false]);
                echo json_encode(['ok' => true, 'mensaje' => 'La clave ya estaba solo para este establecimiento; ahora aplica a todos.']);
                exit;
            }
            echo json_encode(['ok' => false, 'error' => 'Esta clave ya se encuentra en la lista de ignorados.']);
            return;
        }
        // Otro establecimiento del RUC ya la bloqueó para todos.
        if ($repo->existeClaveEnGrupo($clave, $idsGrupo, $idEmpresa)) {
            echo json_encode(['ok' => false, 'error' => 'Esta clave ya se encuentra en la lista de ignorados (para todos los establecimientos).']);
            return;
        }

        try {
            $idFila = $repo->insertar([
                'id_empresa'           => $idEmpresa,
                'clave_acceso'         => $clave,
                'nombre_proveedor'     => $np,
                'fecha_documento'      => $fd,
                'observaciones'        => $obs,
                'solo_establecimiento' => $soloEst,
                'id_usuario'           => $idUsuario
            ]);
            $log->registrar($idUsuario, $idEmpresa, 'CREAR', 'documentos_ignorados_sri', $idFila, null,
                ['clave_acceso' => $clave, 'solo_establecimiento' => $soloEst, 'observaciones' => $obs]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'Error al guardar.']);
            exit;
        }

        echo json_encode(['ok' => true, 'mensaje' => $soloEst
            ? 'Documento añadido a la lista negra solo para este establecimiento.'
            : 'Documento añadido a la lista negra.']);
        exit;
    }

    public function eliminarDocumentoIgnoradoAjax(): void
    {
        $this->requireEliminar();
        header('Content-Type: application/json');

        $id = (int) ($_POST['id'] ?? 0);
        if (!$id) {
            echo json_encode(['ok' => false, 'error' => 'ID no válido.']);
            return;
        }

        $repo = new DocumentoIgnoradoRepository();
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $idsGrupo = (new EmpresaRepository())->getIdsEmpresaMismoRuc($idEmpresa);

        $res = $repo->eliminarEnGrupo($id, $idsGrupo, $idUsuario);
        echo json_encode(['ok' => $res, 'mensaje' => $res ? 'Registro eliminado.' : 'Error al eliminar.']);
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DESCARGA AUTOMÁTICA — configuración, ejecución manual e historial
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * ¿Puede el usuario administrar las credenciales del portal SRI?
     *
     * La contraseña del SRI da acceso al portal tributario de la empresa entera, muy por
     * encima de lo que abarca este módulo, así que se reserva a administradores (nivel 2) y
     * superadministradores (nivel 3). Un usuario de nivel 1 puede ejecutar la descarga —para
     * eso le basta el permiso del módulo— pero no ve ni toca las credenciales.
     */
    private function puedeAdministrarCredenciales(): bool
    {
        return (int) ($_SESSION['nivel'] ?? 1) >= 2;
    }

    public function obtenerConfigDescargaAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa  = (int)    ($_SESSION['id_empresa']  ?? 0);
        $rucEmpresa = (string) ($_SESSION['ruc_empresa'] ?? '');

        $repo   = new SriConfigDescargaRepository();
        $config = $repo->getConfigEmpresa($idEmpresa);

        $config = $config ?? [
            'estado'                  => 'inactivo',
            'tipos_documento'         => 'todos',
            'sri_clave_guardada'      => false,
            'login_bloqueado'         => false,
            'login_bloqueado_motivo'  => null,
            'ultima_descarga'         => null,
            'ultimo_estado'           => null,
            'ultimo_mensaje'          => null,
        ];

        // Siempre exponer el RUC de la empresa activa como usuario SRI
        $config['sri_usuario'] = $rucEmpresa;

        // Nivel 1 no administra credenciales: se le quitan del payload los campos de la
        // tarjeta de contraseña (la vista tampoco se la muestra). El resto —estado de la
        // descarga automática y resultado de la última— sí lo necesita la pantalla.
        $config['puede_administrar_credenciales'] = $this->puedeAdministrarCredenciales();
        if (!$config['puede_administrar_credenciales']) {
            unset($config['sri_usuario'], $config['sri_clave_guardada']);
        }

        echo json_encode(['ok' => true, 'config' => $config]);
        exit;
    }

    public function guardarConfigDescargaAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        // Ocultar la tarjeta en la vista no basta: el endpoint se puede llamar directo.
        if (!$this->puedeAdministrarCredenciales()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'No tiene permiso para configurar las credenciales del SRI.']);
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
            return;
        }

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);

        $repo = new SriConfigDescargaRepository();
        $res  = $repo->guardarConfig($_POST, $idEmpresa, $idUsuario);

        echo json_encode($res);
        exit;
    }

    /**
     * Recepción automática de comprobantes emitidos por otras empresas del sistema
     * (DocumentoEntreEmpresasService): estado de la opción y resumen de 30 días.
     */
    public function obtenerRecepcionEntreEmpresasAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $config    = (new DocumentoEntreEmpresasService())->getConfig($idEmpresa);
        $config['puede_configurar'] = $this->puedeAdministrarCredenciales();

        echo json_encode(['ok' => true, 'config' => $config]);
        exit;
    }

    public function guardarRecepcionEntreEmpresasAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        // Decide qué compras entran solas a la contabilidad: solo nivel 2 y 3, como las
        // credenciales del portal.
        if (!$this->puedeAdministrarCredenciales()) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'No tiene permiso para cambiar esta configuración.']);
            return;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
            return;
        }

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $recibir   = ($_POST['recibir'] ?? '') === '1';

        try {
            (new DocumentoEntreEmpresasService())->guardarRecibir($idEmpresa, $recibir, $idUsuario);
            echo json_encode(['ok' => true, 'mensaje' => $recibir
                ? 'Se registrarán automáticamente los comprobantes que le emitan empresas del sistema.'
                : 'Ya no se registrarán automáticamente los comprobantes de empresas del sistema.']);
        } catch (\Throwable $e) {
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function ejecutarDescargaManualAjax(): void
    {
        set_time_limit(0);
        $this->requireCrear();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
            return;
        }

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);

        $ano  = isset($_POST['ano'])  ? (int) $_POST['ano']  : null;
        $mes  = isset($_POST['mes'])  ? (int) $_POST['mes']  : null;
        $dia  = isset($_POST['dia'])  ? (int) $_POST['dia']  : null;
        $tipo = isset($_POST['tipo']) ? trim($_POST['tipo']) : null;

        if ($mes  === 0) $mes  = null;
        if ($dia  === 0) $dia  = null;
        if ($tipo === 'todos') $tipo = null;

        // Desactivar buffering para streaming en tiempo real
        @ini_set('output_buffering', 'off');
        @ini_set('zlib.output_compression', 'false');
        @ini_set('implicit_flush', '1');
        @ob_end_clean();
        header('Cache-Control: no-cache, must-revalidate');
        header('X-Accel-Buffering: no');
        
        session_write_close(); // Permitir que el usuario navegue en otras pestañas

        try {
            $svc = new SriDescargaAutomaticaService();
            $svc->ejecutarParaEmpresaStream($idEmpresa, $idUsuario, $ano, $mes, $dia, $tipo);
        } catch (Exception $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['type' => 'error', 'error' => $e->getMessage()]) . "\n";
        }
        exit;
    }

    public function historialDescargasAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $limite    = max(1, min(200, (int) ($_GET['limite'] ?? 5)));

        $repo = new SriConfigDescargaRepository();
        $data = $repo->getHistorial($idEmpresa, $limite);

        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    public function detalleLogAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        $idLog     = (int) ($_GET['id'] ?? 0);

        if (!$idLog) { echo json_encode(['ok' => false, 'error' => 'ID inválido']); exit; }

        $logMod = new \App\models\SriDescargaAutoLog();
        $fila   = $logMod->getPorId($idLog, $idEmpresa);

        if (!$fila) { echo json_encode(['ok' => false, 'error' => 'Log no encontrado']); exit; }

        $detalle = json_decode($fila['detalle_json'] ?? '{}', true) ?: [];

        echo json_encode(['ok' => true, 'log' => $fila, 'detalle' => $detalle]);
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // EXTENSIÓN / DESCARGA SRI — el cliente consulta en su navegador (su IP)
    // Endpoints autenticados por token de usuario o por sesión.
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Genera (o regenera) el token del agente para el USUARIO logueado. Requiere sesión.
     * Un solo token sirve para todas las empresas que el usuario maneja.
     */
    public function generarAgenteTokenAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        if ($idUsuario <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Sesión inválida.']);
            exit;
        }

        $token = bin2hex(random_bytes(32));
        $ok    = (new Usuario())->setAgenteToken($idUsuario, $token);
        echo json_encode($ok
            ? ['ok' => true, 'token' => $token]
            : ['ok' => false, 'error' => 'No se pudo generar el token.']);
        exit;
    }

    /**
     * El usuario pulsó "Generar descarga del SRI": marca la empresa ACTIVA como pendiente de
     * login. La extensión la leerá para entrar al SRI con sus credenciales. Requiere sesión.
     */
    public function marcarLoginPendienteAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        if ($idUsuario <= 0 || $idEmpresa <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Sesión inválida o sin empresa activa.']);
            exit;
        }

        (new Usuario())->setLoginPendiente($idUsuario, $idEmpresa);
        echo json_encode(['ok' => true]);
        exit;
    }

    /**
     * Ingresa al SRI desde el servidor con la empresa activa y deja la sesión lista para que la
     * extensión la recoja (agenteTomarSesionSriAjax). La página solo recibe el avance, nunca la
     * sesión. Responde en líneas JSON: {type:'progress', pct, message} y {type:'finish', ...}.
     */
    public function abrirSesionSriAjax(): void
    {
        $this->requireCrear();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit;
        }
        $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        session_write_close();

        ignore_user_abort(true); // el ingreso debe terminar y soltar sus candados
        @set_time_limit(240);
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no');

        $enviar = static function (array $obj): void {
            echo json_encode($obj, JSON_UNESCAPED_UNICODE) . "\n";
            @flush();
        };
        try {
            $res = SriSesionPortalService::crear()->abrir(
                $idEmpresa,
                $idUsuario,
                static fn(int $pct, string $msg) => $enviar(['type' => 'progress', 'pct' => $pct, 'message' => $msg])
            );
        } catch (Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $res = ['ok' => false, 'respaldo' => true, 'mensaje' => 'No se pudo ingresar al SRI desde el sistema.'];
        }
        $enviar(['type' => 'finish'] + $res);
        exit;
    }

    /**
     * La extensión recoge la sesión del SRI que abrió abrirSesionSriAjax. Autenticado por el
     * token personal del usuario. Se entrega UNA sola vez y dentro de los 2 minutos.
     */
    public function agenteTomarSesionSriAjax(): void
    {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
            exit;
        }
        $usuario = (new Usuario())->getPorAgenteToken(trim((string) ($_POST['agente_token'] ?? '')));
        if (!$usuario) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token inválido.']);
            exit;
        }
        $cookies = SriSesionPortalService::crear()->tomar((int) $usuario['id']);
        echo json_encode($cookies === null
            ? ['ok' => false, 'error' => 'No hay una sesión del SRI lista.']
            : ['ok' => true, 'cookies' => $cookies]);
        exit;
    }

    /**
     * La extensión, al cargar la pantalla de login del SRI, pide las credenciales de la empresa
     * que el usuario marcó (login pendiente). Autenticado por el token personal del usuario.
     * SEGURIDAD: solo entrega credenciales dentro de una ventana MUY corta (5 min) desde que el
     * usuario pulsó "Generar descarga del SRI"; así la extensión no inicia sesión sola cuando el
     * usuario abre el portal del SRI por su cuenta más tarde.
     *
     * NOTA: la ventana de 5 min NO se apaga aquí. El SRI encadena DOS logins de Keycloak seguidos
     * en la misma pestaña (app-tuportal-internet y, segundos después, app-sri-claves-angular), y la
     * extensión pide credenciales una vez por cada pantalla — apagar la ventana en la primera
     * entrega deja sin credenciales a la segunda pantalla y el login se queda ahí colgado. El
     * apagado (desactivarLoginAuto) se hace en agenteRegistrarClavesAjax, tras enviar comprobantes.
     */
    public function agenteLoginPendienteAjax(): void
    {
        header('Content-Type: application/json');

        $token   = trim($_POST['agente_token'] ?? $_GET['agente_token'] ?? '');
        $model   = new Usuario();
        $usuario = $model->getPorAgenteToken($token);
        if (!$usuario) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token inválido.']);
            exit;
        }

        // Ventana de 5 MINUTOS (el parámetro de getLoginPendiente es $ventanaMin): el login
        // automático solo procede poco después de pulsar el botón en el sistema, no en cualquier
        // momento. Es el margen para que el operador llegue a la pantalla de login del portal.
        $idEmpresa = $model->getLoginPendiente((int) $usuario['id'], 5);
        if (!$idEmpresa) {
            echo json_encode(['ok' => false, 'error' => 'No hay una descarga pendiente. Pulsa "Generar descarga del SRI" en el sistema.']);
            exit;
        }

        // getPorEmpresaActiva (no getPorEmpresa): este endpoint es público —se autentica con el
        // token del agente y no pasa por AuthMiddleware—, así que la empresa activa hay que
        // revalidarla aquí (CLAUDE.md §6). Una empresa desactivada se comporta como si no
        // tuviera credenciales, sin revelar el motivo.
        $config = (new SriConfigDescarga())->getPorEmpresaActiva($idEmpresa);
        if (!$config || empty($config['sri_usuario'])) {
            echo json_encode(['ok' => false, 'error' => 'La empresa no tiene credenciales del SRI configuradas.']);
            exit;
        }

        $clave = SriDescargaAutomaticaService::desencriptarClave($config['sri_clave'] ?? '');
        if ($clave === '') {
            echo json_encode(['ok' => false, 'error' => 'No se pudo obtener la clave del SRI de la empresa.']);
            exit;
        }

        echo json_encode(['ok' => true, 'ruc' => $config['sri_usuario'], 'clave' => $clave]);
        exit;
    }

    /**
     * La extensión/agente envía las claves recolectadas en la PC del operador. El servidor
     * identifica la empresa por el RUC del receptor del comprobante (cuál de las empresas del
     * usuario aparece en el XML), baja los XML por el webservice oficial y los registra.
     * Autenticado por el token PERSONAL del usuario.
     */
    public function agenteRegistrarClavesAjax(): void
    {
        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
            exit;
        }

        $token   = trim($_POST['agente_token'] ?? '');
        $usuario = (new Usuario())->getPorAgenteToken($token);
        if (!$usuario) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token inválido. Genera tu token en el sistema y pégalo en la extensión.']);
            exit;
        }
        $idUsuario = (int) $usuario['id'];

        // Las claves pueden llegar como JSON, como array de POST o como texto separado.
        $raw = $_POST['claves'] ?? '';
        if (is_array($raw)) {
            $claves = $raw;
        } else {
            $dec    = json_decode((string) $raw, true);
            $claves = is_array($dec) ? $dec : preg_split('/[\s,]+/', (string) $raw);
        }
        $claves = array_values(array_filter(
            array_map('trim', $claves),
            fn($c) => strlen($c) === 49 && ctype_digit($c)
        ));
        if (empty($claves)) {
            echo json_encode(['ok' => false, 'error' => 'No se recibieron claves de acceso válidas.']);
            exit;
        }

        set_time_limit(0);

        try {
            // La empresa es la ACTIVA cuando el usuario pulsó "Generar descarga del SRI". Ventana
            // amplia (3 h): registrar requiere pulsar "Enviar comprobantes", así que no es un riesgo
            // de seguridad y permite enviar varios períodos de la misma empresa.
            $idEmpresa = (new Usuario())->getLoginPendiente($idUsuario, 180);

            // Respaldo: si no hay empresa marcada (p.ej. entró manual), identificar por el receptor del XML.
            if (!$idEmpresa) {
                $mapa = $this->empresasDelUsuario($idUsuario);
                if (empty($mapa)) {
                    echo json_encode(['ok' => false, 'error' => 'Tu usuario no tiene empresas asignadas.']);
                    exit;
                }
                $idEmpresa = $this->resolverEmpresaPorClaves($claves, $mapa);
                if (!$idEmpresa) {
                    echo json_encode(['ok' => false, 'error' => 'No se pudo identificar la empresa. Pulsa "Generar descarga del SRI" antes de consultar en el SRI.']);
                    exit;
                }
            }

            $res = (new SriDescargaAutomaticaService())->registrarClaves($claves, $idEmpresa, $idUsuario, 'agente');

            // Apagar el INGRESO AUTOMÁTICO: al enviar comprobantes el usuario ya está dentro del SRI,
            // así que si vuelve a abrir el portal por su cuenta NO se le debe iniciar sesión sola.
            // Solo se apaga el login automático (ventana corta); el REGISTRO sigue vigente (ventana
            // amplia), de modo que puede enviar VARIOS períodos de la misma empresa sin volver a
            // pulsar el botón. Para retomar el login automático hay que pulsar "Generar descarga".
            (new Usuario())->desactivarLoginAuto($idUsuario);
            echo json_encode($res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'Error del servidor: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Endpoint del agente: recibe las claves visibles en una página del portal y
     * devuelve solo las que faltan por registrar. Permite que la extensión baje
     * el XML únicamente de esas, en vez de descargar todas y descartarlas aquí.
     *
     * Espera POST: agente_token + claves = JSON ["...49...", ...]
     */
    public function agenteClavesPendientesAjax(): void
    {
        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
            exit;
        }

        $token   = trim($_POST['agente_token'] ?? '');
        $usuario = (new Usuario())->getPorAgenteToken($token);
        if (!$usuario) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token inválido.']);
            exit;
        }
        $idUsuario = (int) $usuario['id'];

        $raw    = $_POST['claves'] ?? '';
        $claves = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($claves)) {
            echo json_encode(['ok' => false, 'error' => 'No se recibieron claves válidas.']);
            exit;
        }
        $claves = array_values(array_filter(
            array_map('trim', $claves),
            fn($c) => strlen($c) === 49 && ctype_digit($c)
        ));
        if (empty($claves)) {
            echo json_encode(['ok' => true, 'pendientes' => []]);
            exit;
        }

        try {
            $idEmpresa = (new Usuario())->getLoginPendiente($idUsuario, 180);
            if (!$idEmpresa) {
                $mapa = $this->empresasDelUsuario($idUsuario);
                if (empty($mapa)) {
                    echo json_encode(['ok' => false, 'error' => 'Tu usuario no tiene empresas asignadas.']);
                    exit;
                }
                $idEmpresa = $this->resolverEmpresaPorClaves($claves, $mapa);
                if (!$idEmpresa) {
                    echo json_encode(['ok' => false, 'error' => 'No se pudo identificar la empresa.']);
                    exit;
                }
            }

            $pendientes = (new SriDescargaAutomaticaService())->filtrarPendientes($claves, $idEmpresa);
            echo json_encode(['ok' => true, 'pendientes' => $pendientes]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'Error del servidor: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Endpoint del agente que recibe los XML YA DESCARGADOS del portal del SRI.
     * Es la vía preferida frente a agenteRegistrarClavesAjax: al traer el XML no
     * depende del webservice de autorización (que solo entrega los comprobantes
     * recientes), así que también registra documentos antiguos.
     *
     * Espera POST: agente_token + xmls = JSON [{"clave": "...49...", "xml": "<?xml ..."}]
     */
    public function agenteRegistrarXmlsAjax(): void
    {
        header('Content-Type: application/json');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido.']);
            exit;
        }

        $token   = trim($_POST['agente_token'] ?? '');
        $usuario = (new Usuario())->getPorAgenteToken($token);
        if (!$usuario) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token inválido. Genera tu token en el sistema y pégalo en la extensión.']);
            exit;
        }
        $idUsuario = (int) $usuario['id'];

        $raw   = $_POST['xmls'] ?? '';
        $items = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($items)) {
            echo json_encode(['ok' => false, 'error' => 'No se recibieron comprobantes válidos.']);
            exit;
        }

        // Normalizar: quedarnos con clave válida; el XML puede venir vacío (se usará el
        // webservice como respaldo para ese comprobante).
        $limpios = [];
        $claves  = [];
        foreach ($items as $it) {
            $clave = trim((string) ($it['clave'] ?? ''));
            if (strlen($clave) !== 49 || !ctype_digit($clave)) continue;
            $limpios[] = ['clave' => $clave, 'xml' => (string) ($it['xml'] ?? '')];
            $claves[]  = $clave;
        }
        if (empty($limpios)) {
            echo json_encode(['ok' => false, 'error' => 'No se recibieron claves de acceso válidas.']);
            exit;
        }

        set_time_limit(0);

        try {
            $idEmpresa = (new Usuario())->getLoginPendiente($idUsuario, 180);

            if (!$idEmpresa) {
                $mapa = $this->empresasDelUsuario($idUsuario);
                if (empty($mapa)) {
                    echo json_encode(['ok' => false, 'error' => 'Tu usuario no tiene empresas asignadas.']);
                    exit;
                }
                $idEmpresa = $this->resolverEmpresaPorClaves($claves, $mapa);
                if (!$idEmpresa) {
                    echo json_encode(['ok' => false, 'error' => 'No se pudo identificar la empresa. Pulsa "Generar descarga del SRI" antes de consultar en el SRI.']);
                    exit;
                }
            }

            $res = (new SriDescargaAutomaticaService())->registrarXmls($limpios, $idEmpresa, $idUsuario, 'agente');

            (new Usuario())->desactivarLoginAuto($idUsuario);
            echo json_encode($res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => 'Error del servidor: ' . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Mapa ruc => id_empresa de las empresas ASIGNADAS al usuario actual.
     * Igual para todos los niveles: el agente registra solo en las empresas del usuario.
     */
    private function empresasDelUsuario(int $idUsuario): array
    {
        $mapa = [];
        foreach ((new EmpresaAsignada())->getEmpresasDeUsuario($idUsuario) as $e) {
            $ruc = trim((string) ($e['ruc'] ?? ''));
            if ($ruc !== '') $mapa[$ruc] = (int) $e['id_empresa'];
        }
        return $mapa;
    }

    /**
     * Descarga el primer XML disponible y devuelve el id_empresa cuyo RUC (receptor) aparece
     * en él. El emisor es externo, así que el RUC de UNA de las empresas del usuario que figure
     * en el comprobante es el receptor. Prueba unas pocas claves por si el webservice falla.
     */
    private function resolverEmpresaPorClaves(array $claves, array $mapaRucEmpresa, array &$debug = []): ?int
    {
        $sri = new SriService();
        $debug['rucs_empresa'] = array_map('strval', array_keys($mapaRucEmpresa));
        $debug['xml_ok'] = 0;
        $intentos = 0;
        foreach ($claves as $c) {
            if ($intentos >= 5) break;
            $intentos++;
            $resp = $sri->obtenerComprobanteXml($c);
            if (empty($resp['ok']) || empty($resp['xml'])) {
                $debug['ultimo_error'] = $resp['mensaje'] ?? $resp['estado'] ?? 'sin xml';
                continue;
            }
            $debug['xml_ok']++;
            $xml = $resp['xml'];

            // Identificación del RECEPTOR (a quién le emitieron): comprador o sujeto retenido.
            $idReceptor = null;
            foreach (['identificacionComprador', 'identificacionSujetoRetenido', 'identificacionReceptor'] as $campo) {
                if (preg_match('#<' . $campo . '>\s*([0-9]+)\s*</' . $campo . '>#i', $xml, $m)) {
                    $idReceptor = $m[1];
                    break;
                }
            }
            if ($idReceptor !== null && empty($debug['receptor'])) $debug['receptor'] = $idReceptor;

            foreach ($mapaRucEmpresa as $ruc => $idEmpresa) {
                $ruc = (string) $ruc; // PHP convierte la clave de array numérica a int
                if ($ruc === '') continue;
                // Coincide por identificación del receptor (RUC completo o cédula de 10 dígitos)...
                if ($idReceptor !== null) {
                    if ($ruc === $idReceptor) return (int) $idEmpresa;
                    if (strlen($idReceptor) >= 10 && substr($ruc, 0, 10) === substr($idReceptor, 0, 10)) return (int) $idEmpresa;
                }
                // ...o como respaldo, si el RUC aparece textualmente en el XML.
                if (strpos($xml, $ruc) !== false) return (int) $idEmpresa;
            }
        }
        return null;
    }
}
