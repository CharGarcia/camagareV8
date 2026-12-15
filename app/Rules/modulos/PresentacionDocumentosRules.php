<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use InvalidArgumentException;

/**
 * Validaciones de los documentos de la presentación anual (Presentación Supercias, Fase 3):
 * informe de gerencia, informe del comisario, acta de la junta general y nómina de
 * administradores y socios. Cada tipo pide sus datos; el texto es HTML depurado.
 */
class PresentacionDocumentosRules
{
    public const TIPOS = [
        'informe_gerencia'  => 'Informe de gerencia',
        'informe_comisario' => 'Informe del comisario',
        'acta_junta'        => 'Acta de la junta general',
        'nomina'            => 'Nómina de administradores y socios',
    ];

    public const TIPOS_JUNTA = ['universal' => 'Universal', 'ordinaria' => 'Ordinaria'];
    public const CONVOCATORIAS = ['primera' => 'Primera convocatoria', 'segunda' => 'Segunda convocatoria'];

    /** Reserva legal por defecto: S.A. 10 % (hasta el 50 % del capital); Cía. Ltda. 5 % (hasta el 20 %). */
    public const RESERVA_DEFECTO = ['SA' => 10.0, 'SAS' => 10.0, 'CIA_LTDA' => 5.0];

    public function normalizarTipo(string $tipo): string
    {
        if (!isset(self::TIPOS[$tipo])) {
            throw new InvalidArgumentException('El tipo de documento no es válido.');
        }
        return $tipo;
    }

    /**
     * Datos del documento según su tipo. La fecha debe ser posterior al cierre del año: los
     * documentos se refieren a estados financieros ya terminados.
     *
     * @param array $sociosActivos id => socio (para validar asistentes del acta)
     */
    public function normalizarDatos(string $tipo, array $in, int $anio, array $sociosActivos): array
    {
        $d = ['fecha' => $this->fecha($in['fecha'] ?? '', $anio), 'ciudad' => $this->texto($in['ciudad'] ?? '', 100)];

        switch ($tipo) {
            case 'informe_gerencia':
                $d['participacion'] = $this->monto($in['participacion'] ?? 0, 'La participación de trabajadores');
                $d['impuesto'] = $this->monto($in['impuesto'] ?? 0, 'El impuesto a la renta');
                $d['reserva_pct'] = $this->monto($in['reserva_pct'] ?? 0, 'El porcentaje de reserva legal');
                if ($d['reserva_pct'] > 100) {
                    throw new InvalidArgumentException('El porcentaje de reserva legal no puede pasar de 100.');
                }
                $d['dividendos'] = $this->monto($in['dividendos'] ?? 0, 'Los dividendos');
                break;

            case 'informe_comisario':
                $d['nombre'] = $this->texto($in['nombre'] ?? '', 200);
                $d['identificacion'] = $this->texto($in['identificacion'] ?? '', 20);
                if ($d['nombre'] === '') {
                    throw new InvalidArgumentException('Escriba el nombre del comisario.');
                }
                break;

            case 'acta_junta':
                $d['tipo_junta'] = $this->opcion($in['tipo_junta'] ?? '', self::TIPOS_JUNTA, 'El tipo de junta no es válido.');
                $d['convocatoria'] = $d['tipo_junta'] === 'ordinaria'
                    ? $this->opcion($in['convocatoria'] ?? '', self::CONVOCATORIAS, 'Elija la convocatoria.')
                    : null;
                $d['hora'] = $this->hora($in['hora'] ?? '');
                $d['lugar'] = $this->texto($in['lugar'] ?? '', 300);
                $d['presidente'] = $this->texto($in['presidente'] ?? '', 200);
                $d['secretario'] = $this->texto($in['secretario'] ?? '', 200);
                $d['presidente_id'] = $this->texto($in['presidente_id'] ?? '', 20);
                $d['secretario_id'] = $this->texto($in['secretario_id'] ?? '', 20);
                if ($d['presidente'] === '' || $d['secretario'] === '') {
                    throw new InvalidArgumentException('Escriba quién preside la junta y quién actúa como secretario.');
                }
                $d['asistentes'] = $this->asistentes($in['asistentes'] ?? [], $sociosActivos);
                $this->validarQuorum($d, $sociosActivos);
                break;
        }
        return $d;
    }

    /**
     * Quórum de la junta sobre el capital de los socios activos: la universal exige que esté
     * presente todo el capital; la ordinaria en primera convocatoria, más de la mitad. En
     * segunda convocatoria se instala con los que asistan.
     */
    public function validarQuorum(array $d, array $sociosActivos): void
    {
        $total = array_sum(array_map(static fn (array $s): float => (float) $s['capital'], $sociosActivos));
        $presente = 0.0;
        foreach ($d['asistentes'] as $a) {
            $presente += (float) $sociosActivos[$a['id_socio']]['capital'];
        }
        if ($total <= 0) {
            throw new InvalidArgumentException('Registre el capital de los socios en Datos societarios para calcular el quórum.');
        }
        $pct = $presente * 100 / $total;
        if ($d['tipo_junta'] === 'universal' && round($pct, 4) < 100) {
            throw new InvalidArgumentException('Una junta universal requiere que esté presente todo el capital (hoy asiste el '
                . number_format($pct, 2, '.', ',') . ' %). Marque a todos los socios o elija junta ordinaria.');
        }
        if ($d['tipo_junta'] === 'ordinaria' && $d['convocatoria'] === 'primera' && $pct <= 50) {
            throw new InvalidArgumentException('En primera convocatoria la junta necesita más de la mitad del capital (hoy asiste el '
                . number_format($pct, 2, '.', ',') . ' %).');
        }
    }

    /**
     * Destino de utilidades propuesto: de la utilidad del ejercicio se restan participación de
     * trabajadores e impuesto a la renta (si aún no están registrados como gasto); de lo que
     * queda, la reserva legal y los dividendos; el resto pasa a utilidades acumuladas.
     *
     * @return array{utilidad:float, participacion:float, impuesto:float, distribuible:float, reserva_pct:float, reserva:float, dividendos:float, acumuladas:float}
     */
    public function destinoUtilidades(float $utilidad, array $d): array
    {
        $part = round((float) ($d['participacion'] ?? 0), 2);
        $imp = round((float) ($d['impuesto'] ?? 0), 2);
        $distribuible = round($utilidad - $part - $imp, 2);
        $pct = (float) ($d['reserva_pct'] ?? 0);
        $reserva = $distribuible > 0 ? round($distribuible * $pct / 100, 2) : 0.0;
        $div = round((float) ($d['dividendos'] ?? 0), 2);
        if ($div > 0 && $div > round($distribuible - $reserva, 2)) {
            throw new InvalidArgumentException('Los dividendos (' . number_format($div, 2, '.', ',') . ') no pueden pasar de lo que queda después de la reserva legal ('
                . number_format(max(0, $distribuible - $reserva), 2, '.', ',') . ').');
        }
        return [
            'utilidad' => round($utilidad, 2), 'participacion' => $part, 'impuesto' => $imp, 'distribuible' => $distribuible,
            'reserva_pct' => $pct, 'reserva' => $reserva, 'dividendos' => $div, 'acumuladas' => round($distribuible - $reserva - $div, 2),
        ];
    }

    /** @return list<array{id_socio:int, representado_por:string}> */
    private function asistentes(mixed $lista, array $sociosActivos): array
    {
        if (is_string($lista)) {
            $lista = json_decode($lista, true);
        }
        $out = [];
        foreach (is_array($lista) ? $lista : [] as $a) {
            $id = (int) ($a['id_socio'] ?? 0);
            if (!isset($sociosActivos[$id])) {
                throw new InvalidArgumentException('Uno de los asistentes no es un socio activo. Vuelva a abrir el documento.');
            }
            $out[$id] = ['id_socio' => $id, 'representado_por' => $this->texto($a['representado_por'] ?? '', 200)];
        }
        if (!$out) {
            throw new InvalidArgumentException('Marque a los socios que asisten a la junta.');
        }
        return array_values($out);
    }

    private function fecha(mixed $v, int $anio): string
    {
        $v = trim((string) $v);
        $dt = \DateTime::createFromFormat('!Y-m-d', $v);
        if (!$dt || $dt->format('Y-m-d') !== $v) {
            throw new InvalidArgumentException('Escriba la fecha del documento.');
        }
        if ($v <= $anio . '-12-31') {
            throw new InvalidArgumentException('La fecha del documento debe ser posterior al 31-12-' . $anio . ', cierre de los estados financieros.');
        }
        return $v;
    }

    private function hora(mixed $v): string
    {
        $v = trim((string) $v);
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) {
            throw new InvalidArgumentException('Escriba la hora de la junta.');
        }
        return $v;
    }

    private function monto(mixed $v, string $que): float
    {
        $v = trim(str_replace(',', '.', (string) $v));
        if ($v === '') {
            return 0.0;
        }
        if (!is_numeric($v) || (float) $v < 0) {
            throw new InvalidArgumentException($que . ' debe ser un número mayor o igual a cero.');
        }
        return round((float) $v, 2);
    }

    private function texto(mixed $v, int $max): string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
        return mb_substr($v, 0, $max);
    }

    private function opcion(mixed $v, array $opciones, string $error): string
    {
        $v = (string) $v;
        if (!isset($opciones[$v])) {
            throw new InvalidArgumentException($error);
        }
        return $v;
    }
}
