<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\DecimoTerceroRepository;
use Exception;

/**
 * PDF borrador de una declaración de Décimo Tercero, para revisar los valores
 * empleado por empleado ANTES de subir el archivo CSV al Sistema de Salarios en
 * Línea del Ministerio del Trabajo. No es el formulario oficial: lo dice en el
 * encabezado y en cada página.
 *
 * Se puede sacar en cualquier estado (también sin calcular), justamente porque
 * es para revisión. A4 horizontal. Html2Pdf: cada <td> lleva su ancho y nada de
 * caracteres fuera de Latin-1 (—, ≥), que la fuente base no dibuja.
 */
class DecimoTerceroBorradorPdfService
{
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

        $pdf = new \Spipu\Html2Pdf\Html2Pdf('L', 'A4', 'es', true, 'UTF-8', [6, 6, 6, 6]);
        $pdf->writeHTML($this->html($cab, $detalle, $empresa, $usuario));
        return [(string) $pdf->output($this->nombreArchivo($cab), 'S'), $this->nombreArchivo($cab)];
    }

    private function html(array $cab, array $detalle, array $empresa, string $usuario): string
    {
        $e = fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
        $m = fn($v) => number_format((float) $v, 2, '.', ',');
        $f = fn($v) => !empty($v) ? date('d/m/Y', strtotime((string) $v)) : '-';
        $si = fn($v) => in_array(strtolower((string) $v), ['1', 't', 'true'], true) || $v === true;

        // #, cédula, apellidos y nombres, género, ocupación, días, ganado roles, fuera sistema,
        // total ganado, valor, mensualiza, tipo pago, discap., retención, neto a pagar
        $w = [3, 8, 19, 4, 7, 4, 8, 7, 8, 7, 5, 4, 4, 6, 6];
        $th = ['#', 'Cédula', 'Apellidos y nombres', 'Gén.', 'Ocupación', 'Días', 'Ganado en roles', 'Fuera del sistema',
            'Total ganado', 'Valor décimo', 'Mensualiza', 'Tipo pago', 'Disc.', 'Retención', 'Neto a pagar'];
        $al = ['c', 'l', 'l', 'c', 'c', 'c', 'r', 'r', 'r', 'r', 'c', 'c', 'c', 'r', 'r'];
        $td = fn(int $i, string $v, string $extra = '') => '<td class="' . $al[$i] . $extra . '" style="width:' . $w[$i] . '%">' . $v . '</td>';

        $tot = ['roles' => 0.0, 'fuera' => 0.0, 'ganado' => 0.0, 'valor' => 0.0, 'ret' => 0.0, 'neto' => 0.0];
        $filas = '';
        $n = 0;
        foreach ($detalle as $d) {
            $n++;
            $fuera = (float) ($d['ingresos_fuera_sistema'] ?? 0);
            $ganado = (float) $d['total_ganado'];
            $roles = $ganado - $fuera;
            $valor = (float) $d['valor'];
            $ret = (float) $d['valor_retencion'];
            $neto = max(0.0, $valor - $ret);
            $tot['roles'] += $roles; $tot['fuera'] += $fuera; $tot['ganado'] += $ganado;
            $tot['valor'] += $valor; $tot['ret'] += $ret; $tot['neto'] += $neto;

            $filas .= '<tr>'
                . $td(0, (string) $n)
                . $td(1, $e($d['identificacion']))
                . $td(2, $e(trim($d['apellidos'] . ' ' . $d['nombres'])))
                . $td(3, $e($d['sexo']))
                . $td(4, $e($d['codigo_ocupacion']))
                . $td(5, (string) (int) $d['dias_laborados'])
                . $td(6, $m($roles))
                . $td(7, $fuera != 0.0 ? $m($fuera) : '')
                . $td(8, $m($ganado))
                . $td(9, $m($valor), ' b')
                . $td(10, $si($d['mensualiza']) ? 'X' : '')
                . $td(11, $e($d['tipo_pago']))
                . $td(12, $si($d['discapacidad']) ? 'X' : '')
                . $td(13, $ret > 0 ? $m($ret) : '')
                . $td(14, $m($neto), ' b')
                . '</tr>';
        }
        if ($n === 0) {
            $filas = '<tr><td class="c" style="width:100%" colspan="15">La declaración no tiene empleados. Calcúlela antes de revisarla.</td></tr>';
        } else {
            $filas .= '<tr class="tot">'
                . '<td class="r" style="width:' . array_sum(array_slice($w, 0, 6)) . '%" colspan="6">TOTALES (' . $n . ($n === 1 ? ' empleado' : ' empleados') . ')</td>'
                . $td(6, $m($tot['roles'])) . $td(7, $m($tot['fuera'])) . $td(8, $m($tot['ganado'])) . $td(9, $m($tot['valor']))
                . '<td style="width:' . ($w[10] + $w[11] + $w[12]) . '%" colspan="3"></td>'
                . $td(13, $m($tot['ret'])) . $td(14, $m($tot['neto']))
                . '</tr>';
        }

        $cabTh = '';
        foreach ($th as $i => $t) $cabTh .= '<th style="width:' . $w[$i] . '%">' . $e($t) . '</th>';

        $base = ($cab['base_calculo'] ?? '') === 'todos' ? 'Todos los ingresos' : 'Solo lo que aporta IESS';
        $estado = ($cab['estado'] ?? '') === 'calculado' ? 'Calculado' : 'Sin calcular';

        return $this->estilos() . '
        <page backtop="4mm" backbottom="10mm">
            <page_footer>
                <table class="pie"><tr>
                    <td style="width:70%">BORRADOR PARA REVISIÓN - No reemplaza el formulario del Ministerio del Trabajo. Generado el ' . date('d/m/Y H:i') . ' por ' . $e($usuario) . '</td>
                    <td style="width:30%; text-align:right">Página [[page_cu]] de [[page_nb]]</td>
                </tr></table>
            </page_footer>
            <table class="sin"><tr>
                <td class="sin" style="width:70%">
                    <span class="emp">' . $e($empresa['nombre'] ?? '') . '</span><br>
                    RUC: ' . $e($empresa['ruc'] ?? '') . '<br>
                    <span class="tit">DÉCIMO TERCERA REMUNERACIÓN ' . (int) $cab['anio'] . '</span>
                </td>
                <td class="sin" style="width:30%; text-align:right"><span class="sello">BORRADOR</span></td>
            </tr></table>
            <table class="datos"><tr>
                <td style="width:25%"><span class="eti">Período</span><br>' . $f($cab['fecha_desde']) . ' al ' . $f($cab['fecha_hasta']) . '</td>
                <td style="width:20%"><span class="eti">Base de cálculo</span><br>' . $e($base) . '</td>
                <td style="width:20%"><span class="eti">Fecha límite de pago</span><br>' . $f($cab['fecha_limite_pago']) . '</td>
                <td style="width:15%"><span class="eti">Estado</span><br>' . $e($estado) . '</td>
                <td style="width:20%"><span class="eti">Total declaración</span><br><b>$ ' . $m($cab['total_valor']) . '</b></td>
            </tr></table>
            <br>
            <table class="det"><thead><tr>' . $cabTh . '</tr></thead><tbody>' . $filas . '</tbody></table>
            <p class="nota">Valor décimo = Total ganado / 12 (cero si el empleado mensualiza, porque ya lo cobró en el rol).
            Neto a pagar = Valor décimo - Retención. Tipo de pago: P pago directo, A acreditación en cuenta, RP / RA con retención.</p>
            ' . $this->firmas() . '
        </page>';
    }

    private function estilos(): string
    {
        return '<style>
            table { border-collapse: collapse; font-family: helvetica; font-size: 7pt; width: 100%; }
            .det th { background: #e9ecef; border: 1px solid #888; padding: 3px 2px; text-align: center; font-size: 6.5pt; }
            .det td { border: 1px solid #aaa; padding: 2px 3px; }
            .datos td { border: 1px solid #aaa; padding: 3px 4px; font-size: 7.5pt; }
            .sin, .sin td { border: none; }
            .c { text-align: center; } .l { text-align: left; } .r { text-align: right; } .b { font-weight: bold; }
            .tot td { background: #f2f2f2; font-weight: bold; }
            .emp { font-size: 11pt; font-weight: bold; }
            .tit { font-size: 10pt; font-weight: bold; color: #333; }
            .eti { font-size: 6pt; color: #666; }
            .sello { font-size: 16pt; font-weight: bold; color: #b02a37; border: 2px solid #b02a37; padding: 4px 10px; }
            .nota { font-family: helvetica; font-size: 6.5pt; color: #444; }
            .pie td { border: none; font-size: 6.5pt; color: #666; }
            .firma td { border: none; text-align: center; font-size: 7pt; padding-top: 30px; }
        </style>';
    }

    private function firmas(): string
    {
        return '<table class="firma"><tr>'
            . '<td style="width:33%">______________________________<br>Elaborado por</td>'
            . '<td style="width:34%">______________________________<br>Revisado por</td>'
            . '<td style="width:33%">______________________________<br>Aprobado por</td>'
            . '</tr></table>';
    }
}
