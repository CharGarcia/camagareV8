<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\ReportePdf;
use App\repositories\modulos\DecimoTerceroRepository;
use Exception;

/**
 * PDF borrador de una declaración de Décimo Tercero, para revisar los valores
 * empleado por empleado ANTES de subir el archivo CSV al Sistema de Salarios en
 * Línea del Ministerio del Trabajo. No es el formulario oficial: lo dice una
 * banda roja bajo el encabezado.
 *
 * Formato común de reportes (App\Helpers\ReportePdf): logo de la empresa,
 * encabezado, banda de indicadores, listado con totales y pie "Página x/y".
 * Se puede sacar en cualquier estado (también sin calcular): es de revisión.
 */
class DecimoTerceroBorradorPdfService
{
    private const PT = 7.0;

    private DecimoTerceroRepository $repo;

    public function __construct(DecimoTerceroRepository $repo)
    {
        $this->repo = $repo;
    }

    public function nombreArchivo(array $cabecera): string
    {
        return 'DecimoTercero_' . (int) $cabecera['anio'] . '_borrador.pdf';
    }

    /** @return array{0:string,1:string} [binario del PDF, nombre de archivo] */
    public function generar(int $idCabecera, int $idEmpresa, array $empresa, string $usuario): array
    {
        $cab = $this->repo->findById($idCabecera, $idEmpresa);
        if (!$cab) throw new Exception('Declaración no encontrada.');
        $detalle = $this->repo->getDetalle($idCabecera, $idEmpresa);

        $autoload = \MVC_ROOT . '/vendor/autoload.php';
        if (file_exists($autoload)) require_once $autoload;

        $f = fn($v) => !empty($v) ? date('d-m-Y', strtotime((string) $v)) : '-';
        $cabecera = ReportePdf::encabezado(
                $idEmpresa,
                (string) ($empresa['nombre'] ?? ''),
                'DÉCIMO TERCERA REMUNERACIÓN ' . (int) $cab['anio'],
                'RUC: ' . ($empresa['ruc'] ?? '')
            )
            . DecimosBorradorPdf::bandaBorrador()
            . ReportePdf::indicadores([
                ['Período', $f($cab['fecha_desde']) . ' al ' . $f($cab['fecha_hasta'])],
                ['Base de cálculo', ($cab['base_calculo'] ?? '') === 'todos' ? 'Todos los ingresos' : 'Solo lo que aporta IESS'],
                ['Fecha límite de pago', $f($cab['fecha_limite_pago'])],
                ['Estado', ($cab['estado'] ?? '') === 'calculado' ? 'Calculado' : 'Sin calcular'],
                ['Empleados', (string) count($detalle)],
                ['Total declaración', '$ ' . number_format((float) $cab['total_valor'], 2), true],
            ]);

        $n = count($detalle);
        $html2pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es');
        ReportePdf::escribirListado(
            $html2pdf,
            self::PT,
            ReportePdf::inicio(self::PT, $cabecera, DecimosBorradorPdf::css()),
            $this->columnas(),
            $detalle,
            'TOTALES (' . $n . ($n === 1 ? ' empleado' : ' empleados') . ')',
            'La declaración no tiene empleados. Calcúlela antes de revisarla.',
            DecimosBorradorPdf::nota('Valor décimo = Total ganado / 12 (cero si el empleado mensualiza, porque ya lo cobró en el rol).')
                . DecimosBorradorPdf::firmas($usuario)
        );
        return [(string) $html2pdf->output($this->nombreArchivo($cab), 'S'), $this->nombreArchivo($cab)];
    }

    /** Columnas del listado (anchos en %, suman 100). */
    private function columnas(): array
    {
        $e = fn($v): string => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $si = fn($v): bool => DecimosBorradorPdf::si($v);
        $num = fn(callable $g, float $w, bool $negrita = false): array => DecimosBorradorPdf::columnaMonto($g, $w, $negrita);
        $fuera = fn(array $d): float => (float) ($d['ingresos_fuera_sistema'] ?? 0);

        return [
            ['lbl' => 'Cédula', 'w' => 8, 'cls' => 'text-center', 'val' => fn(array $d): string => $e($d['identificacion'])],
            ['lbl' => 'Apellidos y nombres', 'w' => 19, 'val' => fn(array $d): string => $e(trim($d['apellidos'] . ' ' . $d['nombres']))],
            ['lbl' => 'Gén.', 'w' => 4, 'cls' => 'text-center', 'val' => fn(array $d): string => $e($d['sexo'])],
            ['lbl' => 'Ocupación', 'w' => 7, 'cls' => 'text-center', 'val' => fn(array $d): string => $e($d['codigo_ocupacion'])],
            ['lbl' => 'Días', 'w' => 4, 'cls' => 'text-center', 'val' => fn(array $d): string => (string) (int) $d['dias_laborados']],
            ['lbl' => 'Ganado en roles'] + $num(fn(array $d): float => (float) $d['total_ganado'] - $fuera($d), 8),
            ['lbl' => 'Fuera del sistema'] + $num($fuera, 7),
            ['lbl' => 'Total ganado'] + $num(fn(array $d): float => (float) $d['total_ganado'], 8),
            ['lbl' => 'Valor décimo'] + $num(fn(array $d): float => (float) $d['valor'], 7, true),
            ['lbl' => 'Mensualiza', 'w' => 6, 'cls' => 'text-center', 'val' => fn(array $d): string => $si($d['mensualiza']) ? 'X' : ''],
            ['lbl' => 'Tipo pago', 'w' => 5, 'cls' => 'text-center', 'val' => fn(array $d): string => $e($d['tipo_pago'])],
            ['lbl' => 'Disc.', 'w' => 4, 'cls' => 'text-center', 'val' => fn(array $d): string => $si($d['discapacidad']) ? 'X' : ''],
            ['lbl' => 'Retención'] + $num(fn(array $d): float => (float) $d['valor_retencion'], 6),
            ['lbl' => 'Neto a pagar'] + $num(fn(array $d): float => DecimosBorradorPdf::neto($d), 7, true),
        ];
    }
}
