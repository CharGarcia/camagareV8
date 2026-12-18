<?php

declare(strict_types=1);

namespace App\Rules\modulos;

class FacturaVentaRules
{
    /** Identificación del Consumidor Final (SRI). */
    public const CONSUMIDOR_FINAL = '9999999999999';

    /**
     * Reglas de normativa SRI para anular una factura emitida:
     *  - Consumidor Final: no se anula ni admite nota de crédito una vez transmitida.
     *  - Plazo: hasta el día 7 del mes siguiente a la emisión (App\Helpers\PlazoAnulacionSri).
     *
     * Fuera de estas reglas solo el superadministrador puede anular, y siempre con el motivo de
     * la excepción. La pantalla ya lo avisa; aquí se impone para que no dependa de ella. Un
     * borrador nunca se transmitió: no le aplican.
     *
     * @param array       $cabecera     Fila de FacturaVentaRepository::getPorId (estado, fecha_emision, cliente_ruc).
     * @param string|null $hoy          Y-m-d; solo para pruebas.
     * @return string[] Reglas omitidas (texto para la auditoría) cuando el superadmin anula fuera
     *                  de ellas; vacío si la anulación está dentro de las reglas.
     * @throws \Exception Fuera de las reglas sin ser superadmin, o sin motivo.
     */
    public function validarReglasAnulacion(array $cabecera, bool $esSuperAdmin, ?string $motivo, ?string $hoy = null): array
    {
        if (strtolower(trim((string) ($cabecera['estado'] ?? ''))) === 'borrador') {
            return [];
        }

        $infracciones = [];
        if (trim((string) ($cabecera['cliente_ruc'] ?? '')) === self::CONSUMIDOR_FINAL) {
            $infracciones[] = 'Facturada a Consumidor Final: el SRI no permite anularla ni emitir nota de crédito una vez transmitida.';
        }
        $vencio = \App\Helpers\PlazoAnulacionSri::vencido((string) ($cabecera['fecha_emision'] ?? ''), $hoy);
        if ($vencio !== null) {
            $infracciones[] = "El plazo del SRI para anular venció el {$vencio} (día 7 del mes siguiente a la emisión).";
        }

        if ($infracciones === []) {
            return [];
        }
        if (!$esSuperAdmin) {
            throw new \Exception(
                'No se puede anular: está fuera de las reglas de anulación del SRI. ' . implode(' ', $infracciones)
                . ' Solo un superadministrador puede anularla fuera de las reglas.'
            );
        }
        if ($motivo === null || trim($motivo) === '') {
            throw new \Exception(
                'Se está anulando fuera de las reglas del SRI (' . implode(' ', $infracciones) . '): '
                . 'debe indicar el motivo de la excepción.'
            );
        }
        return $infracciones;
    }
    /**
     * Valida la creación/edición de una factura aplicando todas las reglas
     * de cabecera, detalle y configuración del establecimiento.
     */
    public function validar(array $data, array $estConfig): void
    {
        $this->validarCabecera($data);
        $this->validarPagos($data);
        $this->validarReglasEstablecimiento($data, $estConfig);
        $this->validarFichaTecnicaSri($data);
    }

    /**
     * Formato exigido por la Ficha Técnica del SRI (longitudes y decimales).
     *
     * Se valida aquí porque el generador de XML no comprueba nada: escribe lo que
     * recibe. Sin esto, un texto demasiado largo o un precio con ocho decimales
     * pasa sin ruido y el comprobante se rechaza al enviarlo, con la factura ya
     * creada y su secuencial consumido.
     *
     * Se reservan 2 campos de infoAdicional porque FacturaVentaService añade el
     * correo del cliente y el RUC del proveedor (Res. NAC-DGERCGC26-00000027)
     * después de esta validación.
     */
    private function validarFichaTecnicaSri(array $data): void
    {
        $errores = array_merge(
            \App\Helpers\SriFichaTecnica::erroresDetalles($data['detalles'] ?? []),
            \App\Helpers\SriFichaTecnica::erroresInfoAdicional($data['info_adicional'] ?? [], 2)
        );

        // Tamaño del comprobante: el SRI rechaza por encima de 320 Kb, y lo hace
        // en la recepción, con la factura ya creada y su secuencial gastado.
        // Solo se bloquea al superar el máximo; el aviso previo (desde el 90%)
        // lo dan los módulos que tienen dónde mostrarlo, como la carga por Excel.
        $tamano = \App\Helpers\SriFichaTecnica::problemaTamanoXml(
            $data['detalles'] ?? [],
            $data['info_adicional'] ?? []
        );
        if ($tamano !== null && $tamano['nivel'] === 'error') {
            $errores[] = $tamano['mensaje'];
        }

        if ($errores) {
            throw new \Exception(implode(' ', $errores));
        }
    }

    private function validarCabecera(array $data): void
    {
        if (empty($data['fecha_emision']))
            throw new \Exception('La fecha de emisión es obligatoria.');

        if (empty($data['id_cliente']))
            throw new \Exception('Debe seleccionar un cliente.');

        if (empty($data['id_establecimiento']))
            throw new \Exception('Debe seleccionar un establecimiento.');

        if (empty($data['id_punto_emision']))
            throw new \Exception('Debe seleccionar un punto de emisión.');

        if (empty($data['secuencial']))
            throw new \Exception('El secuencial es obligatorio.');

        $diasCred = (int) ($data['dias_credito'] ?? 0);
        if ($diasCred < 0)
            throw new \Exception('Los días de crédito no pueden ser menores a cero.');
        if ($err = \App\Helpers\PlazoCredito::validar($data['dias_credito'] ?? null, 'dias', 'Los días de crédito'))
            throw new \Exception($err);

        if (empty($data['detalles']))
            throw new \Exception('La factura debe tener al menos un producto o servicio.');
    }

    private function validarPagos(array $data): void
    {
        if (empty($data['pagos']))
            throw new \Exception('Debe especificar al menos una forma de pago.');

        $total = round((float) ($data['importe_total'] ?? 0), 2);
        if ($total < 0)
            throw new \Exception('El total de la factura no puede ser negativo.');

        $sumPagos = 0.0;
        foreach ($data['pagos'] as $i => $p) {
            $sumPagos += (float) ($p['total'] ?? 0);
            $err = \App\Helpers\PlazoCredito::validar(
                $p['plazo'] ?? null, $p['unidad_tiempo'] ?? 'dias', 'El plazo de la forma de pago #' . ((int) $i + 1)
            );
            if ($err !== null)
                throw new \Exception($err);
        }
        $sumPagos = round($sumPagos, 2);

        if (abs($sumPagos - $total) > 0.001) {
            throw new \Exception(
                sprintf(
                    'La suma de formas de pago ($%s) no coincide con el total de la factura ($%s).',
                    number_format($sumPagos, 2),
                    number_format($total, 2)
                )
            );
        }
    }

    /**
     * Valida reglas específicas configuradas en el establecimiento
     */
    private function validarReglasEstablecimiento(array $data, array $estConfig): void
    {
        $toBool = fn($v) => ($v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1');
        
        $facturacionLibre = $toBool($estConfig['facturacion_libre'] ?? true);
        $limiteCF         = (float) ($estConfig['valor_limite_consumidor_final'] ?? 50);
        $total            = (float) ($data['importe_total'] ?? 0);

        // 1. Validar Límite Consumidor Final
        // Se asume que el tipo_id_cliente viene en la data (puesto por el service/controller)
        $tipoIdCliente = (string) ($data['tipo_id_cliente'] ?? '');
        if ($tipoIdCliente === '07' && $total >= $limiteCF) { // 07 = Consumidor Final en Ecuador
            throw new \Exception("Para ventas mayores o iguales a $" . number_format($limiteCF, 2) . " no se permite el uso de Consumidor Final.");
        }

        // 2. Validar Facturación Libre vs Catálogo
        foreach ($data['detalles'] as $i => $d) {
            $num = $i + 1;
            $esLibre = $toBool($d['es_libre'] ?? false);
            
            if (!$facturacionLibre && $esLibre) {
                throw new \Exception("Línea #{$num}: No se permite el ingreso de ítems libres. Debe seleccionar productos del catálogo.");
            }

            if (empty($d['nombre']) && empty($d['descripcion'])) {
                throw new \Exception("Línea #{$num}: El nombre o descripción del producto/servicio es obligatorio.");
            }

            // Un ítem libre se crea en el catálogo de Productos al guardar: su nombre
            // tiene el mismo tope que el del catálogo (300, Ficha Técnica del SRI).
            // La pantalla ya avisa al crearlo; esto cubre cualquier otro camino.
            if ($esLibre && empty($d['id_producto'])) {
                $largo = mb_strlen(trim((string) ($d['nombre'] ?? ($d['descripcion'] ?? ''))));
                if ($largo > ProductoRules::MAX_NOMBRE) {
                    throw new \Exception(
                        "Línea #{$num}: el concepto libre tiene {$largo} caracteres y el máximo es "
                        . ProductoRules::MAX_NOMBRE . '. Acórtelo antes de guardar.'
                    );
                }
            }

            $this->validarDescuentoLinea($d, $num);

            // 3. Reglas de Inventario (Lotes, Caducidad, NUP)
            $this->validarItemInventario($d, $num, $estConfig);
        }
    }

    /**
     * El descuento de una línea va de 0 a su subtotal (cantidad × precio). Uno mayor
     * deja la línea en negativo: el total de la factura puede seguir positivo si otras
     * líneas lo compensan, pero el SRI rechaza el comprobante.
     */
    private function validarDescuentoLinea(array $d, int $num): void
    {
        $descuento = round((float) ($d['descuento'] ?? 0), 2);
        $nombreItem = $d['nombre'] ?? ($d['descripcion'] ?? "Línea #{$num}");

        if ($descuento < 0) {
            throw new \Exception("{$nombreItem}: el descuento no puede ser negativo.");
        }

        $bruto = round((float) ($d['cantidad'] ?? 0) * (float) ($d['precio_unitario'] ?? 0), 2);
        if ($descuento - $bruto > 0.001) {
            throw new \Exception(sprintf(
                '%s: el descuento ($%s) no puede ser mayor que el subtotal de la línea ($%s).',
                $nombreItem,
                number_format($descuento, 2),
                number_format($bruto, 2)
            ));
        }
    }

    private function validarItemInventario(array $d, int $num, array $estConfig): void
    {
        $toBool = fn($v) => ($v === true || $v === 't' || $v === 'true' || $v === 1 || $v === '1');
        
        $esInventariable = $toBool($d['inventariable'] ?? false);
        $tipoProduccion  = trim((string)($d['tipo_produccion'] ?? ''));
        $esLibre         = $toBool($d['es_libre'] ?? false);
        $nombreItem      = $d['nombre'] ?? ($d['descripcion'] ?? "Línea #{$num}");

        // REGLA CRÍTICA: Los servicios (02), ítems libres o no inventariables NO requieren lote/caducidad/nup
        if ($tipoProduccion === '02' || $esLibre || !$esInventariable) {
            return;
        }

        if ($toBool($estConfig['obligatorio_lotes'] ?? false) && empty($d['lote'])) {
            throw new \Exception("{$nombreItem}: El número de lote es obligatorio para productos inventariables.");
        }

        if ($toBool($estConfig['obligatorio_caducidad'] ?? false) && empty($d['caducidad'])) {
            throw new \Exception("{$nombreItem}: La fecha de caducidad es obligatoria para productos inventariables.");
        }

        if ($toBool($estConfig['obligatorio_nup'] ?? false) && empty($d['nup'])) {
            throw new \Exception("{$nombreItem}: El número de serie (NUP) es obligatorio para productos inventariables.");
        }
    }
}
