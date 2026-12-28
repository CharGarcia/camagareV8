<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\CuadreDocumentoAsiento;

class AsientoContableRules
{
    /**
     * Cuadre del asiento contra el documento que lo originó.
     *
     * No basta con que Debe = Haber: el asiento de una factura de venta tiene que seguir
     * reflejando el total de esa factura. Según el origen se compara la cartera del asiento
     * (Cuentas por Cobrar / por Pagar, resueltas desde la configuración contable) o el total
     * Debe — ver App\Helpers\CuadreDocumentoAsiento.
     *
     * Devuelve el diagnóstico para que el Service decida qué hacer con él (avisar y dejar
     * confirmar, o bloquear); esta clase no escribe ni corta el flujo.
     *
     * @param array{slots: string[], lado: string, etiqueta: string} $cfg  Definición del cuadre.
     * @param float      $totalDocumento Importe del documento origen.
     * @param array      $detalles       Líneas del asiento tal como se van a guardar.
     * @param int[]      $cuentasCartera Cuentas de cartera de la empresa (vacío si no configuró esos slots).
     * @return array{cuadra: bool, base: string, monto_asiento: float, total_documento: float,
     *               diferencia: float, sin_linea_cartera: bool, etiqueta: string}
     */
    public function evaluarCuadreDocumento(array $cfg, float $totalDocumento, array $detalles, array $cuentasCartera): array
    {
        $lado = ($cfg['lado'] ?? 'debe') === 'haber' ? 'haber' : 'debe';
        $usaCartera = !empty($cfg['slots']) && $cuentasCartera !== [];

        $totalDebe = 0.00;
        $montoCartera = 0.00;
        $hayLineaCartera = false;

        foreach ($detalles as $det) {
            $totalDebe += round((float) ($det['debe'] ?? 0), 2);

            if ($usaCartera && in_array((int) ($det['id_cuenta_contable'] ?? 0), $cuentasCartera, true)) {
                $hayLineaCartera = true;
                $montoCartera += round((float) ($det[$lado] ?? 0), 2);
            }
        }

        // Sin cuenta de cartera configurada (o sin ninguna línea que la use) se compara contra
        // el total Debe, igual que el chequeo de montos de Auditoría Contable.
        $base = $usaCartera && $hayLineaCartera ? 'cartera' : 'total_debe';
        $montoAsiento = round($base === 'cartera' ? $montoCartera : $totalDebe, 2);
        $diferencia = round($totalDocumento - $montoAsiento, 2);

        return [
            'cuadra' => abs($diferencia) <= CuadreDocumentoAsiento::TOLERANCIA,
            'base' => $base,
            'monto_asiento' => $montoAsiento,
            'total_documento' => round($totalDocumento, 2),
            'diferencia' => $diferencia,
            // El asiento debería tener la línea de cartera y no la tiene: se avisa aparte,
            // porque comparar el total Debe en ese caso puede dar «cuadrado» por casualidad.
            'sin_linea_cartera' => $usaCartera && !$hayLineaCartera,
            'etiqueta' => (string) ($cfg['etiqueta'] ?? 'Documento'),
        ];
    }

    /**
     * Únicos orígenes que se pueden guardar con Debe distinto de Haber (quedan en 'borrador', fuera
     * de los reportes): los asientos hechos directamente desde Estados Financieros, que se van
     * armando cuenta por cuenta. El modal repite esta lista en ORIGENES_SIN_CUADRAR
     * (public/js/modulos/asientos_contables_modal.js).
     */
    public const ORIGENES_SIN_CUADRAR = ['ajuste_eeff'];

    /**
     * Un asiento sin cuadrar no se guarda, tampoco como borrador, salvo los de ORIGENES_SIN_CUADRAR.
     * Un borrador que cuadra sí se admite (carga de balances, propuestas del asistente).
     *
     * @param string $moduloOrigen Origen REAL: el que ya tiene guardado el asiento, si existe.
     */
    public function validarCuadreSegunOrigen(float $debe, float $haber, string $moduloOrigen): void
    {
        $debe = round($debe, 2);
        $haber = round($haber, 2);
        if ($debe === $haber || in_array($moduloOrigen, self::ORIGENES_SIN_CUADRAR, true)) {
            return;
        }
        $n = fn (float $v): string => number_format($v, 2, '.', ',');
        throw new \Exception('El asiento no cuadra: Debe ' . $n($debe) . ', Haber ' . $n($haber)
            . ', diferencia ' . $n(abs($debe - $haber)) . '. Corríjalo para poder guardarlo.');
    }

    /**
     * $data['estado'] === 'borrador' no exige aquí que Debe cuadre con Haber: qué asientos pueden
     * quedar así lo decide validarCuadreSegunOrigen(). Ver AsientoContableService::guardarAsiento().
     */
    public function validarCabecera(array $data): void
    {
        if (empty($data['fecha_asiento'])) {
            throw new \Exception('La fecha del asiento es obligatoria.');
        }

        if (empty($data['tipo_comprobante'])) {
            throw new \Exception('El tipo de comprobante es obligatorio.');
        }

        if (empty($data['concepto'])) {
            throw new \Exception('El concepto del asiento es obligatorio.');
        }

        $debe = round((float)($data['total_debe'] ?? 0), 2);
        $haber = round((float)($data['total_haber'] ?? 0), 2);
        $esBorrador = ($data['estado'] ?? '') === 'borrador';

        if (!$esBorrador && $debe !== $haber) {
            throw new \Exception('El asiento no está cuadrado. Total Debe (' . $debe . ') no coincide con Total Haber (' . $haber . ').');
        }

        if ($debe <= 0 && $haber <= 0) {
            throw new \Exception('El asiento debe tener valores mayores a 0.');
        }
    }

    /**
     * Duplicar un asiento: solo los de tipo Diario (los demás son el reflejo contable de un
     * documento y se duplicarían sin su documento) y la copia no puede ser idéntica al
     * original — tiene que cambiar al menos la fecha o el concepto, para que no queden dos
     * asientos indistinguibles en el Libro Diario.
     *
     * @param array $origen Cabecera del asiento original (getDetalleAsiento()).
     * @param array $nueva  Cabecera del asiento que se va a registrar.
     */
    public function validarDuplicado(array $origen, array $nueva): void
    {
        if ($origen === []) {
            throw new \Exception('El asiento que intenta duplicar no existe.');
        }

        if (strtolower(trim((string) ($origen['tipo_comprobante'] ?? ''))) !== 'diario') {
            throw new \Exception('Solo se pueden duplicar asientos de tipo Diario.');
        }

        $mismaFecha = substr((string) ($origen['fecha_asiento'] ?? ''), 0, 10)
                   === substr((string) ($nueva['fecha_asiento'] ?? ''), 0, 10);
        $mismoConcepto = $this->normalizarConcepto((string) ($origen['concepto'] ?? ''))
                      === $this->normalizarConcepto((string) ($nueva['concepto'] ?? ''));

        if ($mismaFecha && $mismoConcepto) {
            throw new \Exception('El asiento duplicado no puede ser idéntico al original: cambie la fecha o el concepto.');
        }
    }

    /**
     * Tipo de un asiento que guarda una persona: en los manuales se elige Diario o Apertura; en
     * los que vienen de un documento, del cierre o de la migración no se puede cambiar.
     *
     * @param array|null $previo         Cabecera guardada (null = asiento nuevo).
     * @param string[]   $fueraDeBalance Códigos usados que no son de activo, pasivo ni patrimonio.
     */
    public function validarTipoManual(?array $previo, string $origen, string $tipo, array $fueraDeBalance): void
    {
        $tipoPrevio = $previo === null ? null : strtolower(trim((string) ($previo['tipo_comprobante'] ?? '')));
        if ($origen !== 'manual') {
            if ($tipoPrevio === null ? $tipo === 'apertura' : $tipo !== $tipoPrevio) {
                throw new \Exception('El tipo de comprobante solo se puede elegir en los asientos manuales.');
            }
            return;
        }
        if ($tipo !== $tipoPrevio) {
            if (!in_array($tipo, ['diario', 'apertura'], true)
                || ($tipoPrevio !== null && !in_array($tipoPrevio, ['diario', 'apertura'], true))) {
                throw new \Exception('Un asiento manual solo puede ser de tipo Diario o Apertura.');
            }
            if (($previo['estado'] ?? '') === 'anulado') {
                throw new \Exception('No se puede cambiar el tipo de un asiento anulado.');
            }
        }
        if ($tipo === 'apertura' && $fueraDeBalance) {
            throw new \Exception('Un asiento de apertura solo lleva cuentas de activo, pasivo y patrimonio. Quite: '
                . implode(', ', array_slice($fueraDeBalance, 0, 8)) . (count($fueraDeBalance) > 8 ? '…' : '')
                . '. Los ingresos, costos y gastos van en un asiento de tipo Diario.');
        }
    }

    /** Mayúsculas y espacios no cuentan como cambio: «Pago  luz» y «pago luz» son el mismo concepto. */
    private function normalizarConcepto(string $concepto): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($concepto)));
    }

    public function validarDetalles(array $detalles, bool $esBorrador = false): void
    {
        if (empty($detalles) || !is_array($detalles)) {
            throw new \Exception('El asiento debe contener al menos un detalle de cuenta.');
        }

        $sumaDebe = 0.00;
        $sumaHaber = 0.00;

        foreach ($detalles as $i => $det) {
            $fila = $i + 1;
            if (empty($det['id_cuenta_contable'])) {
                // En los asientos automáticos la referencia es el concepto de Configuración
                // Contable: se nombra para que el aviso de pendientes diga qué cuenta falta.
                $ref = trim((string) ($det['referencia_detalle'] ?? ''));
                throw new \Exception($ref !== ''
                    ? "Falta la cuenta contable de «{$ref}» (fila {$fila} del asiento)."
                    : "La fila {$fila} no tiene una cuenta contable asignada.");
            }

            $debe = round((float)($det['debe'] ?? 0), 2);
            $haber = round((float)($det['haber'] ?? 0), 2);

            if ($debe < 0 || $haber < 0) {
                throw new \Exception("La fila {$fila} tiene valores negativos, lo cual no es permitido en contabilidad.");
            }

            if ($debe == 0 && $haber == 0) {
                throw new \Exception("La fila {$fila} debe tener un valor en el Debe o en el Haber.");
            }

            if ($debe > 0 && $haber > 0) {
                throw new \Exception("La fila {$fila} no puede tener valor en Debe y Haber simultáneamente.");
            }

            $sumaDebe += $debe;
            $sumaHaber += $haber;
        }

        // Validación final de cuadre de detalles sumados (se salta en borrador).
        $sumaDebe = round($sumaDebe, 2);
        $sumaHaber = round($sumaHaber, 2);

        if (!$esBorrador && $sumaDebe !== $sumaHaber) {
            throw new \Exception('La sumatoria de los detalles no cuadra. Total Debe (' . $sumaDebe . ') vs Total Haber (' . $sumaHaber . ').');
        }
    }
}
