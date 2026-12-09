<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Traits\CargaEmpleadosTrait;

/**
 * Carga de Empleados: crea y actualiza empleados desde el archivo «Rol de
 * empleados» del portal del IESS (tal cual se descarga) o desde la plantilla
 * de Excel de empleados.
 *
 * Toda la carga (validar, aplicar, cancelar, plantilla) vive en
 * CargaEmpleadosTrait: es la MISMA que usa el botón «Importar» del módulo
 * Empleados. Aquí solo está la página propia del módulo.
 *
 * Permisos: ver = entrar y descargar la plantilla; crear = dar de alta empleados
 * nuevos; actualizar = modificar existentes. Sin acceso total solo se comparan y
 * modifican los empleados que el usuario registró (§6).
 */
class CargaEmpleadosController extends BaseModuloController
{
    use CargaEmpleadosTrait;

    private const RUTA_MODULO = 'modulos/carga-empleados';

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    public function index(): void
    {
        $this->requireLeer();

        $this->viewWithLayout('layouts.main', 'modulos.carga_empleados.index', [
            'titulo'     => 'Carga de Empleados',
            'perm'       => $this->getPermisos(),
            'rutaModulo' => self::RUTA_MODULO,
        ] + $this->datosPanelCargaEmpleados());
    }
}
