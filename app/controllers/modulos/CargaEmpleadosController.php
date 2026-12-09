<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\CargaEmpleadosRepository;
use App\repositories\modulos\EmpleadoRepository;
use App\Rules\modulos\CargaEmpleadosRules;
use App\Rules\modulos\EmpleadoRules;
use App\Services\LogSistemaService;
use App\Services\modulos\CargaEmpleadosService;
use App\Services\modulos\EmpleadoImportService;
use App\Services\modulos\EmpleadoService;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Carga de Empleados: crea y actualiza empleados desde el archivo «Rol de
 * empleados» del portal del IESS (tal cual se descarga) o desde la plantilla
 * de Excel del módulo Empleados.
 *
 * Flujo en dos pasos, sin tablas de staging (igual que Carga de Clientes):
 *   1. validarAjax()  guarda el archivo en storage/ y devuelve el informe + un token.
 *   2. aplicarAjax()  relee ese archivo por el token, lo revalida y escribe solo
 *                     las cédulas que el usuario marcó.
 *
 * Permisos: ver = entrar y descargar la plantilla; crear = dar de alta empleados
 * nuevos; actualizar = modificar existentes. Sin acceso total solo se comparan y
 * modifican los empleados que el usuario registró (§6).
 */
class CargaEmpleadosController extends BaseModuloController
{
    private const RUTA_MODULO = 'modulos/carga-empleados';

    private const SESSION_KEY = 'carga_empleados_pendientes';

    /** Vida máxima de un archivo temporal, en segundos. */
    private const VIDA_TEMPORAL = 7200;

    /** Filas que viajan a la vista (el resto se informa como recortado). */
    private const MAX_FILAS_VISTA = 1000;

    private CargaEmpleadosRepository $repository;

    public function __construct()
    {
        parent::__construct();
        $this->repository = new CargaEmpleadosRepository();
    }

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    // ─────────────────────────────────────────────────────────────────────────

    public function index(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);

        $this->viewWithLayout('layouts.main', 'modulos.carga_empleados.index', [
            'titulo'          => 'Carga de Empleados',
            'perm'            => $this->getPermisos(),
            'rutaModulo'      => self::RUTA_MODULO,
            'regionDefecto'   => $idEmpresa > 0 ? ($this->repository->regionMasUsada($idEmpresa) ?? 'costa') : 'costa',
            'soloPropios'     => $this->idUsuarioFiltro() !== null,
        ]);
    }

    /** Plantilla de Excel vacía (la misma del módulo Empleados). */
    public function descargarPlantilla(): void
    {
        $this->requireLeer();

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="plantilla_empleados.xlsx"');
        header('Cache-Control: max-age=0');
        (new Xlsx(EmpleadoImportService::plantilla()))->save('php://output');
        exit;
    }

    /** Sube el archivo y lo compara. No escribe nada en empleados. */
    public function validarAjax(): void
    {
        $this->requireEscribir();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
            $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
            if ($idEmpresa <= 0) {
                throw new \RuntimeException('No hay una empresa activa.');
            }

            $rules = new CargaEmpleadosRules();
            $opciones = [
                'fecha_ingreso' => $rules->fecha((string) ($_POST['fecha_ingreso'] ?? '')),
                'region'        => $rules->region((string) ($_POST['region'] ?? '')),
            ];

            $rutaTemporal = $this->recibirArchivo($idEmpresa);
            $informe = $this->servicio()->validar($rutaTemporal, $idEmpresa, $idUsuario, $opciones, $this->contexto());

            if ($informe['errores_globales']) {
                @unlink($rutaTemporal);
                echo json_encode(['ok' => false, 'informe' => $this->informeParaVista($informe)]);
                exit;
            }

            $token = bin2hex(random_bytes(16));
            $_SESSION[self::SESSION_KEY][$token] = [
                'ruta'       => $rutaTemporal,
                'id_empresa' => $idEmpresa,
                'creado'     => time(),
                // Las opciones se fijan al revisar: al aplicar se usan estas, no las
                // que pudiera mandar el navegador.
                'opciones'   => $opciones,
            ];

            echo json_encode([
                'ok'      => true,
                'token'   => $token,
                'informe' => $this->informeParaVista($informe),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /** Aplica una carga revisada: solo las cédulas marcadas. */
    public function aplicarAjax(): void
    {
        $this->requireEscribir();
        header('Content-Type: application/json');

        $pendiente = null;
        try {
            $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
            $idUsuario = (int) ($_SESSION['id_usuario'] ?? 0);
            $token     = trim((string) ($_POST['token'] ?? ''));
            $seleccion = array_values(array_filter(
                array_map(static fn($v) => trim((string) $v), (array) ($_POST['seleccion'] ?? [])),
                static fn($v) => $v !== ''
            ));

            $pendiente = $_SESSION[self::SESSION_KEY][$token] ?? null;
            if (!$token || !$pendiente) {
                throw new \RuntimeException('La carga ya se aplicó, expiró o no existe. Vuelva a subir el archivo.');
            }
            if (!$seleccion) {
                // No se consume el token: el usuario puede marcar y volver a intentar.
                $pendiente = null;
                throw new \RuntimeException('Marque al menos un empleado para crear o actualizar.');
            }
            // Se reclama el token ANTES de escribir: un segundo clic o un reintento
            // ya no lo encuentra y no puede aplicar la misma carga dos veces.
            unset($_SESSION[self::SESSION_KEY][$token]);

            if ((int) $pendiente['id_empresa'] !== $idEmpresa) {
                throw new \RuntimeException('Cambió la empresa activa. Vuelva a subir el archivo.');
            }
            if (!is_file($pendiente['ruta'])) {
                throw new \RuntimeException('El archivo temporal ya no está disponible. Vuelva a subirlo.');
            }

            // Se revalida siempre: el informe no viaja por el navegador, así que
            // el cliente no puede alterar lo que se va a escribir.
            $servicio = $this->servicio();
            $informe  = $servicio->validar($pendiente['ruta'], $idEmpresa, $idUsuario, $pendiente['opciones'], $this->contexto());
            if ($informe['errores_globales']) {
                throw new \RuntimeException(implode(' ', $informe['errores_globales']));
            }

            $resultado = $servicio->aplicar($informe, $seleccion, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'resultado' => $resultado]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        } finally {
            if ($pendiente) {
                @unlink($pendiente['ruta']);
            }
        }
        exit;
    }

    /** Cancela una carga pendiente y borra su archivo. */
    public function cancelarAjax(): void
    {
        $this->requireEscribir();
        header('Content-Type: application/json');

        $token = trim((string) ($_POST['token'] ?? ''));
        $pendiente = $_SESSION[self::SESSION_KEY][$token] ?? null;
        if ($pendiente) {
            @unlink($pendiente['ruta']);
            unset($_SESSION[self::SESSION_KEY][$token]);
        }
        echo json_encode(['ok' => true]);
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function servicio(): CargaEmpleadosService
    {
        $log       = new LogSistemaService();
        $empleados = new EmpleadoService(new EmpleadoRepository(), new EmpleadoRules(), $log);

        return new CargaEmpleadosService(
            $this->repository,
            new CargaEmpleadosRules(),
            $empleados,
            new EmpleadoImportService($empleados, \App\core\Database::getConnection()),
            $log
        );
    }

    /** Subir un archivo exige poder crear o actualizar (cada fila se revisa aparte). */
    private function requireEscribir(): void
    {
        $perm = $this->getPermisos();
        if (!empty($perm['crear'])) {
            $this->requireCrear();
        } else {
            $this->requireActualizar();
        }
    }

    /** Registros propios (§6): sin acceso total, solo los empleados que creó el usuario. */
    private function idUsuarioFiltro(): ?int
    {
        if ((int) ($_SESSION['nivel'] ?? 1) >= 3) {
            return null;
        }
        return empty($this->getPermisos()['todo']) ? (int) ($_SESSION['id_usuario'] ?? 0) : null;
    }

    private function contexto(): array
    {
        $perm = $this->getPermisos();
        return [
            'puede_crear'       => !empty($perm['crear']),
            'puede_actualizar'  => !empty($perm['actualizar']),
            'id_usuario_filtro' => $this->idUsuarioFiltro(),
        ];
    }

    /** Valida y guarda el archivo subido en storage/. Devuelve su ruta. */
    private function recibirArchivo(int $idEmpresa): string
    {
        $archivo = $_FILES['archivo'] ?? null;

        if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException($this->mensajeErrorSubida((int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE)));
        }

        $extension = strtolower(pathinfo((string) $archivo['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, ['xls', 'xlsx'], true)) {
            throw new \RuntimeException('El archivo debe ser un Excel (.xls o .xlsx).');
        }
        if ($archivo['size'] > 10 * 1024 * 1024) {
            throw new \RuntimeException('El archivo excede los 10 MB.');
        }

        $directorio = MVC_ROOT . '/storage/cargas_empleados/' . $idEmpresa;
        if (!is_dir($directorio) && !mkdir($directorio, 0775, true) && !is_dir($directorio)) {
            throw new \RuntimeException('No se pudo preparar la carpeta temporal.');
        }

        foreach (glob($directorio . '/*') ?: [] as $viejo) {
            if (is_file($viejo) && (time() - filemtime($viejo)) > self::VIDA_TEMPORAL) {
                @unlink($viejo);
            }
        }

        $destino = $directorio . '/' . bin2hex(random_bytes(12)) . '.' . $extension;
        if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
            throw new \RuntimeException('No se pudo guardar el archivo subido.');
        }
        return $destino;
    }

    private function mensajeErrorSubida(int $codigo): string
    {
        return match ($codigo) {
            UPLOAD_ERR_NO_FILE   => 'No se seleccionó ningún archivo.',
            UPLOAD_ERR_INI_SIZE,
            UPLOAD_ERR_FORM_SIZE => 'El archivo es demasiado grande.',
            UPLOAD_ERR_PARTIAL   => 'La subida se interrumpió. Intente de nuevo.',
            default              => 'No se pudo subir el archivo.',
        };
    }

    /** Lo que la vista necesita: sin los datos completos de cada empleado. */
    private function informeParaVista(array $informe): array
    {
        $filas = array_map(static fn(array $f) => [
            'fila'           => $f['fila'],
            'identificacion' => $f['identificacion'],
            'nombre'         => $f['nombre'],
            'accion'         => $f['accion'],
            'cambios'        => array_values($f['cambios']),
            'avisos'         => $f['avisos'],
            'error'          => $f['error'],
        ], $informe['filas'] ?? []);

        $recortado = count($filas) > self::MAX_FILAS_VISTA;
        if ($recortado) {
            $filas = array_slice($filas, 0, self::MAX_FILAS_VISTA);
        }

        return [
            'formato'          => $informe['formato'] ?? null,
            'errores_globales' => $informe['errores_globales'] ?? [],
            'resumen'          => $informe['resumen'] ?? [],
            'filas'            => $filas,
            'no_en_archivo'    => $informe['no_en_archivo'] ?? [],
            'recortado'        => $recortado,
        ];
    }
}
