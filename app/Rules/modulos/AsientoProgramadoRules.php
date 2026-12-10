<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use Exception;

class AsientoProgramadoRules
{
    /**
     * Métodos de contabilización que acepta cada tipo de asiento en asientos_preferencia_empresa
     * (el primero es el valor por defecto). Nómina: 'general' = un solo asiento por rol,
     * 'por_empleado' = un asiento por cada empleado (RolAsientoService).
     */
    public const METODOS_PREFERENCIA = [
        'nomina' => ['general', 'por_empleado'],
    ];

    /** Rechaza un tipo de asiento sin preferencia o un método que no le corresponde. */
    public function validarMetodoPreferencia(string $tipoAsiento, string $metodo): void
    {
        $validos = self::METODOS_PREFERENCIA[$tipoAsiento] ?? null;
        if ($validos === null) {
            throw new Exception('Este tipo de asiento no tiene métodos de contabilización para elegir.');
        }
        if (!in_array($metodo, $validos, true)) {
            throw new Exception('Método de contabilización no válido.');
        }
    }

    /**
     * Valida los datos requeridos para crear/actualizar un asiento programado.
     */
    public function validar(array $data): void
    {
        $errores = [];

        $idAsientoTipo = (int) ($data['id_asiento_tipo'] ?? 0);
        $tipoRef = trim($data['tipo_referencia'] ?? '');

        // Tipos de referencia que no dependen de un asiento tipo base (id_asiento_tipo = 0)
        $tiposSinAsientoBase = ['iva_ventas_factura', 'iva_compras_factura', 'iva_recibos_venta', 'retenciones_venta_debe', 'retenciones_venta_haber', 'retenciones_compra_debe', 'retenciones_compra_haber', 'opcion_ingreso', 'opcion_egreso', 'forma_cobro', 'forma_pago'];
        // Override de cuenta de IVA por dimensión (cliente/proveedor/producto/categoria/marca, o
        // 'item_compra' cuando la dimensión Producto de Compras usa clave de texto): tampoco depende
        // de un concepto de asientos_tipo, se identifica por codigo_tarifa_iva en su lugar.
        $esOverrideIvaDimension = !empty($data['codigo_tarifa_iva']) && in_array($tipoRef, ['cliente', 'proveedor', 'producto', 'categoria', 'marca', 'item_compra', 'palabra_clave'], true);
        if ($idAsientoTipo <= 0 && !in_array($tipoRef, $tiposSinAsientoBase, true) && !$esOverrideIvaDimension) {
            $errores[] = 'El tipo de asiento base es obligatorio.';
        }

        $idCuenta = (int) ($data['id_cuenta'] ?? 0);
        if ($idCuenta <= 0) {
            $errores[] = 'La cuenta contable del plan de cuentas es obligatoria.';
        }

        $tipoRef = trim($data['tipo_referencia'] ?? '');
        $idRef = (int) ($data['id_referencia'] ?? 0);

        if ($tipoRef !== '') {
            $allowedTypes = [
                'cliente', 'proveedor', 'empleado', 'asientos tipo', 'producto', 'categoria', 'marca', 'tipo_produccion', 'iva', 'iva_ventas_factura', 'iva_compras_factura', 'iva_recibos_venta',
                'item_compra', 'palabra_clave',
                'ventas_factura', 'ventas_recibo', 'recibos_venta', 'adquisiciones_compras', 'retenciones_venta', 'retenciones_compra',
                'ingresos_egresos', 'cobros_pagos', 'nomina', 'retenciones_venta_debe', 'retenciones_venta_haber',
                'retenciones_compra_debe', 'retenciones_compra_haber',
                'opcion_ingreso', 'opcion_egreso', 'forma_cobro', 'forma_pago'
            ];
            if (!in_array($tipoRef, $allowedTypes, true)) {
                $errores[] = 'El tipo de referencia de entidad no es válido.';
            }
            // 'item_compra' se identifica por TEXTO (nombre del ítem), no por id_referencia.
            if ($tipoRef === 'item_compra') {
                if (trim((string) ($data['referencia_texto'] ?? '')) === '') {
                    $errores[] = 'Debe seleccionar un ítem de compra (nombre) para esta regla.';
                }
            } elseif ($idRef <= 0) {
                $errores[] = 'Debe seleccionar una entidad (Cliente/Proveedor) específica para este tipo de referencia.';
            }
        } else {
            if ($idRef > 0) {
                $errores[] = 'Si selecciona una entidad, debe especificar su tipo de referencia correspondientemente.';
            }
        }

        if (!empty($errores)) {
            throw new Exception(implode(' ', $errores));
        }
    }
}
