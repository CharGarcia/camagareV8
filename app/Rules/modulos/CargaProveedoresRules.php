<?php

declare(strict_types=1);

namespace App\Rules\modulos;

/**
 * Validaciones de negocio de una fila de la carga masiva de proveedores.
 *
 * No repite las reglas de la ficha: las delega en ProveedorRules (la misma que
 * aplica ProveedorService al guardar), y solo agrega lo propio del Excel: valores
 * que no se pudieron interpretar, el formato de cédula/RUC con los códigos que
 * usa la ficha (04/05) y los largos máximos reales de cada columna de la tabla
 * (el UPDATE de proveedores no capa el texto, así que un texto largo reventaría).
 *
 * Devuelve la lista de errores en vez de lanzar, para informarlos todos por fila.
 */
class CargaProveedoresRules
{
    /** Largo máximo por columna del Excel (= columna de la tabla proveedores). */
    private const LARGOS = [
        'RAZON_SOCIAL'     => ['razon_social', 200],
        'NOMBRE_COMERCIAL' => ['nombre_comercial', 200],
        'IDENTIFICACION'   => ['identificacion', 25],
        'EMAIL'            => ['email', 100],
        'TELEFONO'         => ['telefono', 50],
        'DIRECCION'        => ['direccion', 150],
        'NUMERO_CUENTA'    => ['numero_cta', 50],
    ];

    private ProveedorRules $proveedorRules;

    public function __construct(?ProveedorRules $proveedorRules = null)
    {
        $this->proveedorRules = $proveedorRules ?? new ProveedorRules();
    }

    /**
     * @param array $f         Datos ya normalizados (claves de ProveedorService).
     * @param array $invalidos Columnas cuyo texto no se pudo interpretar: columna => mensaje.
     * @return string[]
     */
    public function validarProveedor(array $f, array $invalidos = []): array
    {
        $errores = array_values($invalidos);

        foreach (self::LARGOS as $columna => [$campo, $max]) {
            $valor = (string) ($f[$campo] ?? '');
            if (mb_strlen($valor) > $max) {
                $errores[] = $columna . ' no puede exceder ' . $max . ' caracteres (tiene ' . mb_strlen($valor) . ').';
            }
        }

        // Si ya hay un valor ilegible, la regla de la ficha diría algo confuso
        // sobre el mismo campo: se informa solo lo nuestro.
        if ($invalidos) {
            return $errores;
        }

        $ident = (string) ($f['identificacion'] ?? '');
        $tipo  = (string) ($f['tipo_id_proveedor'] ?? '');
        $formato = null;
        if ($tipo === '04' && !preg_match('/^\d{13}$/', $ident)) {
            $formato = 'El RUC debe tener exactamente 13 dígitos numéricos.';
        } elseif ($tipo === '05' && !preg_match('/^\d{10}$/', $ident)) {
            $formato = 'La cédula debe tener exactamente 10 dígitos numéricos.';
        }
        if ($formato !== null) {
            // Excel suele comerse el cero inicial de cédulas y RUC escritos como número.
            if (preg_match('/^\d{9}$|^\d{12}$/', $ident)) {
                $formato .= ' ¿Excel le quitó el cero inicial? Escriba la identificación como texto.';
            }
            $errores[] = $formato;
        }

        try {
            // ProveedorRules exige empresa y usuario: aquí ya están garantizados
            // por el controlador, solo interesa el resto de validaciones.
            $this->proveedorRules->validar($f + ['id_empresa' => 1, 'id_usuario' => 1]);
        } catch (\Exception $e) {
            $errores[] = $e->getMessage();
        }

        return $errores;
    }
}
