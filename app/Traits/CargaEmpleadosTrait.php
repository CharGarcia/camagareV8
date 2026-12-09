<?php

declare(strict_types=1);

namespace App\Traits;

use App\repositories\modulos\CargaEmpleadosRepository;
use App\Rules\modulos\CargaEmpleadosRules;
use App\Services\modulos\CargaEmpleadosService;
use App\Services\modulos\EmpleadoImportService;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Carga de empleados desde Excel (rol de empleados del IESS o plantilla).
 *
 * UNA sola carga para todo el sistema: la usan el módulo Carga de Empleados y el
 * botón «Importar» del módulo Empleados. Cada controlador aplica los permisos de
 * SU módulo (getPermisos()); el flujo, las validaciones y la escritura son los
 * mismos (CargaEmpleadosService → EmpleadoService).
 *
 * Flujo en dos pasos, sin tablas de staging (igual que Carga de Clientes):
 *   1. validarAjax()  guarda el archivo en storage/ y devuelve el informe + un token.
 *   2. aplicarAjax()  relee ese archivo por el token, lo revalida y escribe solo
 *                     las cédulas marcadas, con la fecha de ingreso y la región
 *                     escritas por fila.
 *
 * Vista: app/views/modulos/carga_empleados/_panel.php + public/js/modulos/carga_empleados.js.
 * Requiere un controlador que extienda BaseModuloController.
 */
trait CargaEmpleadosTrait
{
    private ?CargaEmpleadosRepository $cargaEmpRepo = null;

    /** Variables que necesita el partial _panel.php. */
    protected function datosPanelCargaEmpleados(): array
    {
        $idEmpresa = (int) ($_SESSION['id_empresa'] ?? 0);
        return [
            'regionDefecto' => $idEmpresa > 0 ? ($this->cargaEmpRepositorio()->regionMasUsada($idEmpresa) ?? 'costa') : 'costa',
            'soloPropios'   => $this->cargaEmpIdUsuarioFiltro() !== null,
        ];
    }

    /** Plantilla de Excel vacía (la misma en todo el sistema). */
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
        $this->cargaEmpRequireEscribir();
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

            $rutaTemporal = $this->cargaEmpRecibirArchivo($idEmpresa);
            $informe = $this->cargaEmpServicio()->validar($rutaTemporal, $idEmpresa, $idUsuario, $opciones, $this->cargaEmpContexto());

            if ($informe['errores_globales']) {
                @unlink($rutaTemporal);
                echo json_encode(['ok' => false, 'informe' => $this->cargaEmpInformeParaVista($informe)]);
                exit;
            }

            $token = bin2hex(random_bytes(16));
            $_SESSION[self::cargaEmpSesion()][$token] = [
                'ruta'       => $rutaTemporal,
                'id_empresa' => $idEmpresa,
                'creado'     => time(),
                // Las opciones se fijan al revisar: al aplicar se usan estas.
                'opciones'   => $opciones,
            ];

            echo json_encode([
                'ok'      => true,
                'token'   => $token,
                'informe' => $this->cargaEmpInformeParaVista($informe),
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
        $this->cargaEmpRequireEscribir();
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

            $pendiente = $_SESSION[self::cargaEmpSesion()][$token] ?? null;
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
            unset($_SESSION[self::cargaEmpSesion()][$token]);

            if ((int) $pendiente['id_empresa'] !== $idEmpresa) {
                throw new \RuntimeException('Cambió la empresa activa. Vuelva a subir el archivo.');
            }
            if (!is_file($pendiente['ruta'])) {
                throw new \RuntimeException('El archivo temporal ya no está disponible. Vuelva a subirlo.');
            }

            // Se revalida siempre: el informe no viaja por el navegador, así que
            // el cliente no puede alterar lo que se va a escribir.
            $servicio = $this->cargaEmpServicio();
            $informe  = $servicio->validar($pendiente['ruta'], $idEmpresa, $idUsuario, $pendiente['opciones'], $this->cargaEmpContexto());
            if ($informe['errores_globales']) {
                throw new \RuntimeException(implode(' ', $informe['errores_globales']));
            }

            $resultado = $servicio->aplicar(
                $informe,
                $seleccion,
                $this->cargaEmpMapaPorCedula('fechas'),
                $this->cargaEmpMapaPorCedula('regiones'),
                $idEmpresa,
                $idUsuario
            );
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
        $this->cargaEmpRequireEscribir();
        header('Content-Type: application/json');

        $token = trim((string) ($_POST['token'] ?? ''));
        $pendiente = $_SESSION[self::cargaEmpSesion()][$token] ?? null;
        if ($pendiente) {
            @unlink($pendiente['ruta']);
            unset($_SESSION[self::cargaEmpSesion()][$token]);
        }
        echo json_encode(['ok' => true]);
        exit;
    }

    // ─────────────────────────────────────────────────────────────────────────

    /** Una clave por módulo: un token de Empleados no sirve en Carga de Empleados ni al revés. */
    private static function cargaEmpSesion(): string
    {
        return 'carga_empleados_pendientes:' . static::class;
    }

    private function cargaEmpRepositorio(): CargaEmpleadosRepository
    {
        return $this->cargaEmpRepo ??= new CargaEmpleadosRepository();
    }

    /**
     * fechas[cédula] / regiones[cédula] escritas por fila en la revisión. Solo texto:
     * el Service valida cada valor y la fila que no pase sale con su error.
     * @return array<string,string>
     */
    private function cargaEmpMapaPorCedula(string $clave): array
    {
        $out = [];
        foreach ((array) ($_POST[$clave] ?? []) as $ced => $valor) {
            if (is_string($valor) || is_numeric($valor)) {
                $out[trim((string) $ced)] = trim((string) $valor);
            }
        }
        return $out;
    }

    private function cargaEmpServicio(): CargaEmpleadosService
    {
        return CargaEmpleadosService::crear();
    }

    /** Subir un archivo exige poder crear o actualizar (cada fila se revisa aparte). */
    private function cargaEmpRequireEscribir(): void
    {
        $perm = $this->getPermisos();
        if (!empty($perm['crear'])) {
            $this->requireCrear();
        } else {
            $this->requireActualizar();
        }
    }

    /** Registros propios (§6): sin acceso total, solo los empleados que creó el usuario. */
    private function cargaEmpIdUsuarioFiltro(): ?int
    {
        if ((int) ($_SESSION['nivel'] ?? 1) >= 3) {
            return null;
        }
        return empty($this->getPermisos()['todo']) ? (int) ($_SESSION['id_usuario'] ?? 0) : null;
    }

    private function cargaEmpContexto(): array
    {
        $perm = $this->getPermisos();
        return [
            'puede_crear'       => !empty($perm['crear']),
            'puede_actualizar'  => !empty($perm['actualizar']),
            'id_usuario_filtro' => $this->cargaEmpIdUsuarioFiltro(),
        ];
    }

    /** Valida y guarda el archivo subido en storage/. Devuelve su ruta. */
    private function cargaEmpRecibirArchivo(int $idEmpresa): string
    {
        $vidaTemporal = 7200; // segundos que se conserva un archivo sin aplicar
        $archivo = $_FILES['archivo'] ?? null;

        if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException(match ((int) ($archivo['error'] ?? UPLOAD_ERR_NO_FILE)) {
                UPLOAD_ERR_NO_FILE   => 'No se seleccionó ningún archivo.',
                UPLOAD_ERR_INI_SIZE,
                UPLOAD_ERR_FORM_SIZE => 'El archivo es demasiado grande.',
                UPLOAD_ERR_PARTIAL   => 'La subida se interrumpió. Intente de nuevo.',
                default              => 'No se pudo subir el archivo.',
            });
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
            if (is_file($viejo) && (time() - filemtime($viejo)) > $vidaTemporal) {
                @unlink($viejo);
            }
        }

        $destino = $directorio . '/' . bin2hex(random_bytes(12)) . '.' . $extension;
        if (!move_uploaded_file($archivo['tmp_name'], $destino)) {
            throw new \RuntimeException('No se pudo guardar el archivo subido.');
        }
        return $destino;
    }

    /** Lo que la vista necesita: sin los datos completos de cada empleado. */
    private function cargaEmpInformeParaVista(array $informe): array
    {
        $maxFilas = 1000;
        $filas = array_map(static fn(array $f) => [
            'fila'           => $f['fila'],
            'identificacion' => $f['identificacion'],
            'nombre'         => $f['nombre'],
            'accion'         => $f['accion'],
            'cambios'        => array_values($f['cambios']),
            'avisos'         => $f['avisos'],
            'error'          => $f['error'],
            'fecha_ingreso'  => $f['fecha_ingreso'] ?? '',
            'region'         => $f['region'] ?? '',
            'sin_periodo'    => !empty($f['sin_periodo']),
        ], $informe['filas'] ?? []);

        $recortado = count($filas) > $maxFilas;
        if ($recortado) {
            $filas = array_slice($filas, 0, $maxFilas);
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
