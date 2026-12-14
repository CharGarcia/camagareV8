<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use App\Services\modulos\ConciliacionImportService;

/**
 * Validaciones de la carga del estado de cuenta en Conciliación Bancaria
 * (ControlBancarioExtractoService).
 */
class ControlBancarioExtractoRules
{
    /** Tope de líneas por archivo: un extracto mensual normal tiene cientos, no decenas de miles. */
    public const MAX_LINEAS = 5000;

    /** Tolerancia de días entre la fecha del banco y la del documento (transferencias, depósitos). */
    public const DIAS_TOLERANCIA = 3;

    /** Hasta cuántos días antes del extracto se buscan cheques girados todavía sin cobrar. */
    public const DIAS_CHEQUES = 180;

    public function validarArchivo(array $file): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE || empty($file['name'])) {
            throw new \InvalidArgumentException('Seleccione el archivo del estado de cuenta.');
        }
        if ($error !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('No se pudo recibir el archivo (código ' . $error . ').');
        }
        if ((int) ($file['size'] ?? 0) > 15 * 1024 * 1024) {
            throw new \InvalidArgumentException('El archivo supera 15 MB.');
        }
        return strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    }

    public function validarPerfil(?array $perfil, string $extension): void
    {
        if (!$perfil) {
            throw new \InvalidArgumentException('El formato del banco seleccionado no existe o está inactivo.');
        }
        if (!ConciliacionImportService::leeSalidas($perfil)) {
            throw new \InvalidArgumentException('Este formato del banco solo lee los créditos: no sirve para conciliar la cuenta. Pida al administrador del sistema que configure cómo se reconocen las salidas.');
        }
        $esPdf = strtoupper((string) $perfil['tipo_archivo']) === 'PDF';
        $validas = $esPdf ? ['pdf'] : ['xlsx', 'xls', 'csv'];
        if (!in_array($extension, $validas, true)) {
            throw new \InvalidArgumentException('El formato elegido es para archivos ' . implode(', ', $validas) . '.');
        }
    }

    public function validarLineasLeidas(array $filas): void
    {
        if (!$filas) {
            throw new \InvalidArgumentException('No se encontró ningún movimiento en el archivo con el formato elegido. Revise que sea el estado de cuenta de esta cuenta y el formato correcto.');
        }
        if (count($filas) > self::MAX_LINEAS) {
            throw new \InvalidArgumentException('El archivo tiene más de ' . self::MAX_LINEAS . ' movimientos. Cargue el estado de cuenta por mes.');
        }
    }

    public function validarEditable(array $extracto): void
    {
        if (($extracto['estado'] ?? '') !== 'borrador') {
            throw new \InvalidArgumentException($extracto['estado'] === 'aplicado'
                ? 'Esta carga ya se aplicó: para cambiarla, anúlela primero.'
                : 'Esta carga fue anulada.');
        }
    }

    public function validarMotivoIgnorar(string $motivo): void
    {
        if (trim($motivo) === '') {
            throw new \InvalidArgumentException('Indique por qué se ignora la línea (p. ej. «comisión: se registra después»).');
        }
        if (mb_strlen($motivo) > 300) {
            throw new \InvalidArgumentException('El motivo no puede superar 300 caracteres.');
        }
    }

    /** El cruce manual debe sumar exactamente el monto de la línea del banco (con su signo). */
    public function validarSumaCruce(float $montoLinea, float $sumaMovimientos): void
    {
        if (abs(round($montoLinea - $sumaMovimientos, 2)) >= 0.005) {
            throw new \InvalidArgumentException(sprintf(
                'Los movimientos elegidos suman %s y la línea del banco es %s: deben coincidir exactamente.',
                number_format($sumaMovimientos, 2), number_format($montoLinea, 2)
            ));
        }
    }

    // ── Fase 2: registrar en el sistema lo que solo está en el banco ─────────

    public const MAX_LINEAS_REGISTRO = 100;

    /**
     * Datos de la ventana «Registrar»: serie, concepto y, para un egreso, el proveedor; para un
     * ingreso, de quién se recibe. Devuelve los datos normalizados.
     *
     * @return array{id_punto:int, id_concepto:int, id_proveedor:int, recibo_de:string, observacion:string}
     */
    public function validarDatosRegistro(string $sentido, array $d): array
    {
        $out = [
            'id_punto' => (int) ($d['id_punto'] ?? 0),
            'id_concepto' => (int) ($d['id_concepto'] ?? 0),
            'id_proveedor' => (int) ($d['id_proveedor'] ?? 0),
            'recibo_de' => trim((string) ($d['recibo_de'] ?? '')),
            'observacion' => trim((string) ($d['observacion'] ?? '')),
        ];
        $doc = $sentido === 'egreso' ? 'Egresos' : 'Ingresos';
        if ($out['id_punto'] <= 0) {
            throw new \InvalidArgumentException("Elija la serie (punto de emisión) de {$doc}.");
        }
        if ($out['id_concepto'] <= 0) {
            throw new \InvalidArgumentException('Elija el concepto.');
        }
        if ($sentido === 'egreso' && $out['id_proveedor'] <= 0) {
            throw new \InvalidArgumentException('Elija el proveedor (normalmente, el propio banco).');
        }
        if ($sentido === 'ingreso' && $out['recibo_de'] === '') {
            throw new \InvalidArgumentException('Indique de quién se recibe (normalmente, el propio banco).');
        }
        if (mb_strlen($out['recibo_de']) > 300) {
            throw new \InvalidArgumentException('«Recibido de» no puede superar 300 caracteres.');
        }
        if (mb_strlen($out['observacion']) > 300) {
            throw new \InvalidArgumentException('La observación no puede superar 300 caracteres.');
        }
        return $out;
    }

    /** Solo un concepto general (no atado a compras, facturas, roles…) sirve para una comisión o un interés. */
    public function validarConceptoRegistro(?array $concepto): void
    {
        if (!$concepto) {
            throw new \InvalidArgumentException('El concepto elegido no existe o está inactivo.');
        }
        if (!in_array(strtoupper((string) ($concepto['comportamiento'] ?? '')), ['GENERAL', 'OTRO'], true)) {
            throw new \InvalidArgumentException('Elija un concepto general (comisiones, gastos bancarios, intereses…): los conceptos de compras, ventas, anticipos o roles necesitan un documento.');
        }
    }

    /** Las líneas a registrar: pendientes, todas en el mismo sentido. Devuelve 'egreso' o 'ingreso'. */
    public function validarLineasRegistro(array $lineas): string
    {
        if (!$lineas) {
            throw new \InvalidArgumentException('Elija al menos una línea del banco.');
        }
        if (count($lineas) > self::MAX_LINEAS_REGISTRO) {
            throw new \InvalidArgumentException('Registre como máximo ' . self::MAX_LINEAS_REGISTRO . ' líneas a la vez.');
        }
        $sentidos = [];
        foreach ($lineas as $l) {
            if (!in_array($l['estado'], ['sin_cruce', 'ambiguo'], true)) {
                throw new \InvalidArgumentException(sprintf('La línea del %s por %s ya no está pendiente (cruzada, ignorada o repetida).',
                    date('d-m-Y', strtotime((string) $l['fecha'])), number_format((float) $l['monto'], 2)));
            }
            $sentidos[(float) $l['monto'] < 0 ? 'egreso' : 'ingreso'] = true;
        }
        if (count($sentidos) > 1) {
            throw new \InvalidArgumentException('Elija solo salidas (se registran como egresos) o solo entradas (como ingresos), no ambas a la vez.');
        }
        return array_key_first($sentidos);
    }
}
