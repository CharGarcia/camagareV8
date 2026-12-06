<?php

declare(strict_types=1);

namespace App\Services\modulos;

/**
 * Esquema del libro de Excel para la carga masiva de proveedores.
 *
 * Única fuente de verdad sobre hojas y columnas: la usan el generador de la
 * plantilla, el validador y la vista, de modo que nunca se desincronicen.
 * Mismo diseño que CargaClientesEsquema.
 *
 * REGLA para el usuario: el libro debe conservar EXACTAMENTE estas hojas.
 * No se pueden borrar ni agregar hojas, ni renombrar o reordenar columnas.
 */
class CargaProveedoresEsquema
{
    // ── Hoja de datos (el usuario la edita) ─────────────────────────────────
    public const HOJA_PROVEEDORES = 'Proveedores';

    // ── Hojas de referencia (bloqueadas, solo consulta) ──────────────────────
    public const HOJA_INSTRUCCIONES    = 'Instrucciones';
    public const HOJA_REF_TIPOS        = 'Ref_Tipos';
    public const HOJA_REF_PROVINCIAS   = 'Ref_Provincias';
    public const HOJA_REF_CIUDADES     = 'Ref_Ciudades';
    public const HOJA_REF_TIPOS_EMP    = 'Ref_TiposEmpresa';
    public const HOJA_REF_BANCOS       = 'Ref_Bancos';
    public const HOJA_REF_RET_RENTA    = 'Ref_RetRenta';
    public const HOJA_REF_RET_IVA      = 'Ref_RetIva';
    public const HOJA_REF_SUSTENTOS    = 'Ref_Sustentos';

    // ── Hoja oculta de control ───────────────────────────────────────────────
    public const HOJA_CONFIG = '_Config';

    /** Columnas de la hoja Proveedores, en orden. La primera es la llave. */
    public const COLUMNAS = [
        'IDENTIFICACION',
        'TIPO_IDENTIFICACION',
        'RAZON_SOCIAL',
        'NOMBRE_COMERCIAL',
        'EMAIL',
        'TELEFONO',
        'DIRECCION',
        'PROVINCIA',
        'CIUDAD',
        'TIPO_EMPRESA',
        'PLAZO',
        'PARTE_RELACIONADA',
        'ESTADO',
        'BANCO',
        'TIPO_CUENTA',
        'NUMERO_CUENTA',
        'RETENCION_RENTA',
        'RETENCION_IVA',
        'SUSTENTO_TRIBUTARIO',
    ];

    /** Columnas que viajan como texto (no se deben convertir en número). */
    public const COLUMNAS_TEXTO = [
        'IDENTIFICACION',
        'TELEFONO',
        'NUMERO_CUENTA',
        'RETENCION_RENTA',
        'RETENCION_IVA',
        'SUSTENTO_TRIBUTARIO',
    ];

    /**
     * Tipos de identificación que se ofrecen para un proveedor
     * (identificador_comprador_vendedor, tipo = 1, igual que la ficha):
     * código SRI => rótulo que se escribe en el Excel.
     */
    public const TIPOS = [
        '04' => 'RUC',
        '05' => 'Cedula',
        '06' => 'Pasaporte',
        '08' => 'Exterior',
    ];

    /**
     * Códigos que pueden existir en proveedores antiguos (migrados) y que se
     * aceptan tal cual para no "cambiar" una fila que el usuario no tocó.
     */
    public const TIPOS_HEREDADOS = ['01', '02', '03', '07'];

    /** Tipos de cuenta bancaria (mismo catálogo que la ficha del proveedor). */
    public const TIPOS_CUENTA = [
        1 => 'Ahorros',
        2 => 'Corriente',
        3 => 'Virtual',
        4 => 'Otro',
    ];

    /**
     * Columnas que se pueden elegir en "Actualizar solo algunas columnas", con su
     * rótulo. IDENTIFICACION no figura: es la llave y nunca se modifica.
     */
    public static function columnasElegibles(): array
    {
        return [
            'TIPO_IDENTIFICACION' => 'Tipo de identificación',
            'RAZON_SOCIAL'        => 'Razón social',
            'NOMBRE_COMERCIAL'    => 'Nombre comercial',
            'EMAIL'               => 'Correo electrónico',
            'TELEFONO'            => 'Teléfono',
            'DIRECCION'           => 'Dirección',
            'PROVINCIA'           => 'Provincia',
            'CIUDAD'              => 'Ciudad',
            'TIPO_EMPRESA'        => 'Tipo de empresa',
            'PLAZO'               => 'Plazo de pago (días)',
            'PARTE_RELACIONADA'   => 'Parte relacionada',
            'ESTADO'              => 'Estado (Activo/Inactivo)',
            'BANCO'               => 'Banco',
            'TIPO_CUENTA'         => 'Tipo de cuenta',
            'NUMERO_CUENTA'       => 'Número de cuenta',
            'RETENCION_RENTA'     => 'Retención de renta',
            'RETENCION_IVA'       => 'Retención de IVA',
            'SUSTENTO_TRIBUTARIO' => 'Sustento tributario',
        ];
    }

    /** Índice (0-based) de una columna de la hoja Proveedores. */
    public static function indice(string $columna): int
    {
        $i = array_search($columna, self::COLUMNAS, true);
        if ($i === false) {
            throw new \InvalidArgumentException('Columna desconocida: ' . $columna);
        }
        return $i;
    }

    /** Hojas de referencia con sus encabezados. */
    public static function hojasReferencia(): array
    {
        return [
            self::HOJA_REF_TIPOS      => ['TIPO_IDENTIFICACION', 'CODIGO_SRI'],
            self::HOJA_REF_PROVINCIAS => ['PROVINCIA', 'CODIGO'],
            self::HOJA_REF_CIUDADES   => ['PROVINCIA', 'CIUDAD', 'CODIGO'],
            self::HOJA_REF_TIPOS_EMP  => ['TIPO_EMPRESA'],
            self::HOJA_REF_BANCOS     => ['BANCO'],
            self::HOJA_REF_RET_RENTA  => ['RETENCION_RENTA', 'CODIGO_SRI', 'PORCENTAJE', 'CONCEPTO'],
            self::HOJA_REF_RET_IVA    => ['RETENCION_IVA', 'CODIGO_SRI', 'PORCENTAJE', 'CONCEPTO'],
            self::HOJA_REF_SUSTENTOS  => ['SUSTENTO_TRIBUTARIO', 'NOMBRE'],
        ];
    }

    /** Nombres de TODAS las hojas que debe tener el libro, en orden. */
    public static function todasLasHojas(): array
    {
        return array_merge(
            [self::HOJA_INSTRUCCIONES, self::HOJA_PROVEEDORES],
            array_keys(self::hojasReferencia()),
            [self::HOJA_CONFIG]
        );
    }

    /** Texto de la hoja Instrucciones (una línea por elemento). */
    public static function textoInstrucciones(): array
    {
        return [
            'CARGA Y ACTUALIZACIÓN DE PROVEEDORES',
            '',
            'REGLAS IMPORTANTES',
            '1. NO borre ni agregue hojas a este libro. Debe conservar exactamente las hojas originales.',
            '2. NO renombre, elimine ni cambie el orden de las columnas.',
            '3. Escriba únicamente en la hoja Proveedores. Las hojas que empiezan con "Ref_" son de consulta.',
            '',
            'CÓMO FUNCIONA',
            '- La columna IDENTIFICACION (RUC, cédula o pasaporte) identifica al proveedor.',
            '  Si ya existe, el proveedor se ACTUALIZA; si no existe, se CREA.',
            '- La IDENTIFICACION no se puede cambiar desde este archivo.',
            '- Las filas que no cambió se ignoran: no se reescriben ni quedan en la auditoría.',
            '- En la carga completa, una celda vacía BORRA ese dato del proveedor',
            '  (por ejemplo, un BANCO vacío deja al proveedor sin banco).',
            '- Al subir el archivo puede elegir "Actualizar solo algunas columnas": entonces',
            '  solo cambian las columnas marcadas, el resto se conserva, y no se crean proveedores.',
            '- Desde este archivo NO se elimina. Para dejar de usar un proveedor, ponga',
            '  ESTADO = Inactivo.',
            '- La forma de pago predeterminada, el pago automático, el concepto de egreso, la',
            '  serie de la retención automática y la ubicación en el mapa no están en la',
            '  plantilla y nunca se tocan.',
            '',
            'COLUMNAS',
            '- TIPO_IDENTIFICACION: RUC, Cedula, Pasaporte o Exterior.',
            '  Si la deja vacía, se deduce: 10 dígitos = Cedula, 13 dígitos = RUC.',
            '- RAZON_SOCIAL: obligatoria. Se guarda en MAYÚSCULAS (igual que NOMBRE_COMERCIAL).',
            '- EMAIL: opcional. Varios correos se separan con coma.',
            '- PROVINCIA y CIUDAD: escríbalas como aparecen en Ref_Provincias y Ref_Ciudades.',
            '- TIPO_EMPRESA: como aparece en Ref_TiposEmpresa.',
            '- PLAZO: días de plazo para pagarle (0 = contado).',
            '- PARTE_RELACIONADA: Si o No (se reporta en el ATS).',
            '- ESTADO: Activo o Inactivo.',
            '- BANCO, TIPO_CUENTA (Ahorros, Corriente, Virtual, Otro) y NUMERO_CUENTA: cuenta',
            '  bancaria del proveedor para las transferencias.',
            '- RETENCION_RENTA y RETENCION_IVA: la clave de la primera columna de Ref_RetRenta',
            '  y Ref_RetIva. Cuando un código del SRI se repite con distintos conceptos, la clave',
            '  lleva además un número (por ejemplo 411-250): cópiela tal cual.',
            '- SUSTENTO_TRIBUTARIO: código de la hoja Ref_Sustentos (por ejemplo 01).',
            '',
            'CUIDADO CON EXCEL',
            '- Las columnas de identificación, teléfono, cuenta, retenciones y sustento están en',
            '  formato texto para no perder el cero inicial. Si pega datos de otro archivo, use',
            '  "Pegar solo valores".',
        ];
    }
}
