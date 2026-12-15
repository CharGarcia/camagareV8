<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Rules\modulos\DatosSocietariosRules;
use App\Rules\modulos\PresentacionDocumentosRules;

/**
 * Texto base de los documentos de la presentación anual (Presentación Supercias, Fase 3).
 * Es un punto de partida: lo que el sistema no sabe va entre corchetes y en negrita para que
 * el usuario lo complete. Las marcas [[…]] (cada una en su propio párrafo) se cambian por
 * tablas al imprimir, con las cifras de la presentación y los datos societarios:
 *
 *   [[CIFRAS]]              situación y resultados, año y año anterior, con variación
 *   [[INDICADORES]]         endeudamiento, margen neto y rentabilidad del patrimonio
 *   [[DESTINO_UTILIDADES]]  propuesta de destino de las utilidades (informe de gerencia)
 *   [[ASISTENTES]]          socios presentes en la junta, con su capital y quórum
 *   [[ADMINISTRADORES]]     administradores activos
 *   [[SOCIOS]]              socios o accionistas activos
 */
class PresentacionDocumentosPlantillas
{
    public const MARCAS = ['CIFRAS', 'INDICADORES', 'DESTINO_UTILIDADES', 'ASISTENTES', 'ADMINISTRADORES', 'SOCIOS'];

    private const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /**
     * @param array $ctx empresa, ficha, anio, datos, destino (informe de gerencia/acta),
     *                   comisario_aplica (bool), socios (activos)
     */
    public function texto(string $tipo, array $ctx): string
    {
        return match ($tipo) {
            'informe_gerencia'  => $this->gerencia($ctx),
            'informe_comisario' => $this->comisario($ctx),
            'acta_junta'        => $this->acta($ctx),
            'nomina'            => $this->nomina($ctx),
        };
    }

    private function gerencia(array $c): string
    {
        [$razon, $anio, $junta, $falta] = [$this->razon($c), (int) $c['anio'], $this->junta($c), $this->falta(...)];
        $dest = $c['destino'];
        $h = '<h3 style="text-align:center">INFORME DEL GERENTE GENERAL A LA JUNTA GENERAL DE ' . mb_strtoupper($junta) . '</h3>'
            . '<p style="text-align:center"><strong>' . $razon . '</strong><br>Ejercicio económico ' . $anio . '</p>'
            . '<p>Señores ' . $junta . ':</p>'
            . '<p>En cumplimiento de lo dispuesto en la Ley de Compañías, en el estatuto social y en la normativa de la '
            . 'Superintendencia de Compañías, Valores y Seguros, presento a ustedes el informe de la gestión de la '
            . 'administración correspondiente al ejercicio económico terminado el 31 de diciembre de ' . $anio . '.</p>'
            . '<h4>1. Cumplimiento de los objetivos previstos para el ejercicio</h4>'
            . $this->gerenciaObjetivos($c)
            . '<h4>2. Cumplimiento de las disposiciones de la junta general y del directorio</h4>'
            . '<p>' . (empty($c['primer_ejercicio'])
                ? 'Durante el ejercicio, la administración cumplió las resoluciones adoptadas por la junta general, en particular las '
                  . 'relativas a la aprobación de los estados financieros del ejercicio ' . ($anio - 1) . ' y al destino de sus resultados, '
                  . 'así como las disposiciones del estatuto social.'
                : 'Al ser el primer ejercicio económico de la compañía, la administración se ocupó de su puesta en marcha y cumplió las '
                  . 'disposiciones del estatuto social y las resoluciones adoptadas por la junta general.') . '</p>'
            . '<h4>3. Hechos extraordinarios en los ámbitos administrativo, laboral y legal</h4>'
            . '<p>Durante el ejercicio no se produjeron hechos extraordinarios en los ámbitos administrativo, laboral o legal que '
            . 'afecten de manera significativa la situación de la compañía. Se cumplieron oportunamente las obligaciones tributarias, '
            . 'laborales, con el Instituto Ecuatoriano de Seguridad Social y con la Superintendencia de Compañías, Valores y Seguros.</p>'
            . '<h4>4. Situación financiera y resultados del ejercicio</h4>'
            . '<p>Los principales rubros de los estados financieros al 31 de diciembre de ' . $anio
            . (empty($c['primer_ejercicio']) ? ', comparados con el año anterior, son:</p>' : ', primer ejercicio económico de la compañía, son:</p>')
            . '<p>[[CIFRAS]]</p>'
            . '<p>Los indicadores financieros más relevantes son:</p>'
            . '<p>[[INDICADORES]]</p>'
            . $this->gerenciaAnalisis($c)
            . '<h4>5. Propuesta sobre el destino de las utilidades</h4>';
        if ($dest['utilidad'] > 0) {
            $h .= '<p>El ejercicio ' . $anio . ' arroja una utilidad de USD ' . $this->dinero($dest['utilidad'])
                . '. Se propone a la junta general el siguiente destino:</p><p>[[DESTINO_UTILIDADES]]</p>';
        } else {
            $h .= '<p>El ejercicio ' . $anio . ' arroja una pérdida de USD ' . $this->dinero(abs($dest['utilidad']))
                . '. Se propone a la junta general mantenerla en resultados acumulados para compensarla con las utilidades de los '
                . 'ejercicios siguientes, conforme a la ley.</p>';
        }
        $h .= '<h4>6. Recomendaciones para el próximo ejercicio</h4>'
            . $this->gerenciaRecomendaciones($c)
            . '<p>Agradezco a los señores ' . mb_strtolower($junta) . ' por la confianza depositada en la administración.</p>'
            . '<p>' . $this->lugarFecha($c) . '</p>';
        return $h;
    }

    private function comisario(array $c): string
    {
        [$razon, $anio, $junta, $falta] = [$this->razon($c), (int) $c['anio'], $this->junta($c), $this->falta(...)];
        return '<h3 style="text-align:center">INFORME DEL COMISARIO</h3>'
            . '<p style="text-align:center"><strong>' . $razon . '</strong><br>Ejercicio económico ' . $anio . '</p>'
            . '<p>Señores ' . $junta . ':</p>'
            . '<p>En cumplimiento de las atribuciones y obligaciones que la Ley de Compañías confiere a los comisarios, y de la '
            . 'normativa de la Superintendencia de Compañías, Valores y Seguros, he revisado el estado de situación financiera de '
            . $razon . ' al 31 de diciembre de ' . $anio . ' y los correspondientes estados de resultados integrales, de cambios en el '
            . 'patrimonio y de flujos de efectivo por el año terminado en esa fecha. Estos estados financieros son responsabilidad de '
            . 'la administración de la compañía.</p>'
            . '<h4>1. Cumplimiento de normas por parte de los administradores</h4>'
            . '<p>Los administradores han cumplido las normas legales, estatutarias y reglamentarias, así como las resoluciones de la '
            . 'junta general ' . $falta('confirme o detalle las excepciones') . '.</p>'
            . '<h4>2. Libros sociales y documentación</h4>'
            . '<p>Los libros de actas de junta general, el libro de ' . (($c['ficha']['tipo_compania'] ?? '') === 'CIA_LTDA' ? 'participaciones y socios' : 'acciones y accionistas')
            . ' y los comprobantes de contabilidad se llevan y conservan conforme a las disposiciones legales '
            . $falta('confirme o detalle las excepciones') . '.</p>'
            . '<h4>3. Custodia de bienes y control interno</h4>'
            . '<p>' . $falta('Opine sobre los procedimientos de control interno y la custodia y conservación de los bienes de la compañía') . '</p>'
            . '<h4>4. Opinión sobre los estados financieros</h4>'
            . '<p>En mi opinión, los estados financieros mencionados presentan razonablemente, en todos los aspectos importantes, la '
            . 'situación financiera de ' . $razon . ' al 31 de diciembre de ' . $anio . ', así como sus resultados y flujos de efectivo por '
            . 'el año terminado en esa fecha, de acuerdo con las ' . $this->marco($c) . '. ' . $falta('Ajuste la opinión si tiene salvedades') . '</p>'
            . '<p>[[CIFRAS]]</p>'
            . '<p>Por lo expuesto, recomiendo a la junta general la aprobación de los estados financieros del ejercicio ' . $anio . '.</p>'
            . '<p>' . $this->lugarFecha($c) . '</p>';
    }

    private function acta(array $c): string
    {
        [$razon, $anio, $junta, $falta] = [$this->razon($c), (int) $c['anio'], $this->junta($c), $this->falta(...)];
        $d = $c['datos'];
        $universal = $d['tipo_junta'] === 'universal';
        $e = fn (?string $v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $titulo = 'ACTA DE LA JUNTA GENERAL ' . ($universal ? 'UNIVERSAL' : 'ORDINARIA') . ' DE ' . mb_strtoupper($junta) . ' DE ' . $razon;

        $h = '<h3 style="text-align:center">' . $titulo . '</h3>'
            . '<p>En la ciudad de ' . ($d['ciudad'] !== '' ? $e($d['ciudad']) : $falta('ciudad')) . ', el ' . $this->fechaLarga($d['fecha'])
            . ', a las ' . $e($d['hora']) . ', en ' . ($d['lugar'] !== '' ? $e($d['lugar']) : $falta('lugar de la reunión'))
            . ', se reúne la Junta General ' . ($universal ? 'Universal' : 'Ordinaria') . ' de ' . $junta . ' de ' . $razon
            . ', con la asistencia de los siguientes ' . mb_strtolower($junta) . ':</p>'
            . '<p>[[ASISTENTES]]</p>'
            . '<p>Preside la junta ' . $e($d['presidente']) . ' y actúa como secretario ' . $e($d['secretario']) . '.</p>';
        if ($universal) {
            $h .= '<p>Encontrándose presente la totalidad del capital social, los asistentes aceptan por unanimidad constituirse en junta '
                . 'general universal, conforme a la Ley de Compañías, y tratar el siguiente orden del día:</p>';
        } else {
            $h .= '<p>La junta fue convocada en ' . ($d['convocatoria'] === 'primera' ? 'primera' : 'segunda') . ' convocatoria por el '
                . 'representante legal, en la forma y con la anticipación que señalan la Ley de Compañías y el estatuto social. El secretario '
                . 'constata el quórum y el presidente declara instalada la junta para tratar el siguiente orden del día:</p>';
        }

        $puntos = ['Conocer y resolver sobre el informe del Gerente General correspondiente al ejercicio ' . $anio . '.'];
        if (!empty($c['comisario_aplica'])) {
            $puntos[] = 'Conocer y resolver sobre el informe del Comisario correspondiente al ejercicio ' . $anio . '.';
        }
        $puntos[] = 'Conocer y resolver sobre los estados financieros al 31 de diciembre de ' . $anio . '.';
        $puntos[] = 'Resolver sobre el destino de los resultados del ejercicio ' . $anio . '.';
        $h .= '<ol>' . implode('', array_map(static fn (string $p): string => '<li>' . $p . '</li>', $puntos)) . '</ol>';

        foreach ($puntos as $i => $p) {
            $h .= '<p><strong>Punto ' . ($i + 1) . '.</strong> ';
            if ($i === count($puntos) - 1) {
                $dest = $c['destino'];
                $h .= $dest['utilidad'] > 0
                    ? 'Se da lectura a la propuesta de la administración. La junta, por unanimidad, resuelve aprobar el siguiente destino de las utilidades:</p><p>[[DESTINO_UTILIDADES]]</p>'
                    : 'El ejercicio arroja una pérdida de USD ' . $this->dinero(abs($dest['utilidad'])) . '. La junta, por unanimidad, resuelve '
                      . 'mantenerla en resultados acumulados para compensarla con las utilidades de los ejercicios siguientes.</p>';
            } else {
                $h .= $this->actaResolucion($i, $anio, !empty($c['comisario_aplica'])) . '</p>';
            }
        }
        $h .= '<p>Agotado el orden del día, se concede un receso para la redacción de la presente acta, la que es leída y aprobada por '
            . 'unanimidad. El presidente levanta la sesión a las ' . $this->horaCierre((string) $d['hora']) . '.'
            . ($universal ? ' Firman todos los asistentes, junto con el presidente y el secretario.' : ' Firman el presidente y el secretario, que certifica.')
            . '</p>';
        return $h;
    }

    private function nomina(array $c): string
    {
        return '<h3 style="text-align:center">NÓMINA DE ADMINISTRADORES Y ' . mb_strtoupper($this->junta($c)) . '</h3>'
            . '<p style="text-align:center"><strong>' . $this->razon($c) . '</strong><br>Al 31 de diciembre de ' . (int) $c['anio'] . '</p>'
            . '<h4>Administradores</h4><p>[[ADMINISTRADORES]]</p>'
            . '<h4>' . $this->junta($c) . '</h4><p>[[SOCIOS]]</p>'
            . '<p>' . $this->lugarFecha($c) . '</p>';
    }

    // ─── Textos propuestos a partir de las cifras ─────────────────────────

    /** Totales [año, año anterior] de la presentación, o null si no hay cifras. */
    private function totales(array $c): ?array
    {
        $esf = $c['cifras']['esf']['totales'] ?? null;
        $eri = $c['cifras']['eri']['totales'] ?? null;
        return $esf && $eri ? ['esf' => $esf, 'eri' => $eri] : null;
    }

    /** « (12.4 % más que en 2025)», « (similar a 2025)» o '' si no hay con qué comparar. */
    private function variacion(array $v, int $anio): string
    {
        [$a, $b] = [(float) ($v[0] ?? 0), (float) ($v[1] ?? 0)];
        if (abs($b) < 0.005) {
            return '';
        }
        $p = ($a - $b) * 100 / abs($b);
        return abs($p) < 0.5
            ? ' (similar a ' . ($anio - 1) . ')'
            : ' (' . number_format(abs($p), 1, '.', ',') . ' % ' . ($p > 0 ? 'más' : 'menos') . ' que en ' . ($anio - 1) . ')';
    }

    private function gerenciaObjetivos(array $c): string
    {
        $anio = (int) $c['anio'];
        $h = '<p>Durante el ejercicio ' . $anio . ', la administración orientó su gestión a ' . (empty($c['primer_ejercicio'])
                ? 'sostener y fortalecer las operaciones de la compañía'
                : 'poner en marcha las operaciones de la compañía y consolidar su presencia en el mercado')
            . ', atender oportunamente a clientes y proveedores, y cumplir sus obligaciones tributarias, laborales y societarias.</p>';
        $t = $this->totales($c);
        if ($t !== null && abs((float) $t['eri']['ingresos'][0]) >= 0.005) {
            $h .= '<p>Los ingresos del año alcanzaron USD ' . $this->dinero((float) $t['eri']['ingresos'][0])
                . (empty($c['primer_ejercicio']) ? $this->variacion($t['eri']['ingresos'], $anio) : '') . '.</p>';
        }
        return $h;
    }

    private function gerenciaAnalisis(array $c): string
    {
        $t = $this->totales($c);
        if ($t === null) {
            return '';
        }
        $anio = (int) $c['anio'];
        $var = fn (array $v): string => empty($c['primer_ejercicio']) ? $this->variacion($v, $anio) : '';
        [$esf, $eri] = [$t['esf'], $t['eri']];
        $costos = [(float) $eri['costos'][0] + (float) $eri['gastos'][0], (float) $eri['costos'][1] + (float) $eri['gastos'][1]];
        $res = (float) $eri['utilidad_neta'][0];
        $ing = (float) $eri['ingresos'][0];
        $act = (float) $esf['activos'][0];

        $p = [];
        $p[] = 'Los ingresos sumaron USD ' . $this->dinero($ing) . $var($eri['ingresos'])
            . ' y los costos y gastos, USD ' . $this->dinero($costos[0]) . $var($costos) . '.';
        $p[] = 'El ejercicio cierra con ' . ($res >= 0 ? 'una utilidad' : 'una pérdida') . ' de USD ' . $this->dinero(abs($res))
            . (abs($ing) >= 0.005 ? ', equivalente al ' . number_format(abs($res) * 100 / abs($ing), 2, '.', ',') . ' % de los ingresos' : '') . '.';
        $p[] = 'Al cierre, los activos totales suman USD ' . $this->dinero($act) . $var($esf['activos'])
            . '; los pasivos, USD ' . $this->dinero((float) $esf['pasivos'][0]) . ', y el patrimonio, USD ' . $this->dinero((float) $esf['patrimonio'][0]) . '.';
        // Solo con cifras coherentes (activo positivo, pasivo no negativo): si no, el comentario confundiría.
        if ($act >= 0.005 && (float) $esf['pasivos'][0] >= 0) {
            $end = (float) $esf['pasivos'][0] * 100 / $act;
            $p[] = 'El endeudamiento es del ' . number_format($end, 2, '.', ',') . ' % de los activos, '
                . ($end > 70 ? 'un nivel alto que conviene reducir.' : ($end > 50 ? 'un nivel moderado.' : 'un nivel adecuado que refleja una estructura financiera sólida.'));
        }
        return '<p>' . implode(' ', $p) . '</p>';
    }

    private function gerenciaRecomendaciones(array $c): string
    {
        $t = $this->totales($c);
        $rec = [];
        if ($t !== null) {
            $res = (float) $t['eri']['utilidad_neta'][0];
            $act = (float) $t['esf']['activos'][0];
            $end = $act >= 0.005 && (float) $t['esf']['pasivos'][0] >= 0 ? (float) $t['esf']['pasivos'][0] * 100 / $act : 0.0;
            $ingCae = empty($c['primer_ejercicio']) && (float) $t['eri']['ingresos'][1] > 0.005
                && (float) $t['eri']['ingresos'][0] < (float) $t['eri']['ingresos'][1];
            if ($res < 0) {
                $rec[] = 'Revisar la estructura de costos y gastos y tomar medidas para revertir la pérdida del ejercicio.';
            }
            if ($ingCae) {
                $rec[] = 'Impulsar las ventas con nuevas estrategias comerciales para recuperar el nivel de ingresos.';
            }
            if ($end > 70) {
                $rec[] = 'Reducir el nivel de endeudamiento y mejorar la liquidez de la compañía.';
            }
        }
        $rec[] = 'Mantener el control de los costos y gastos operativos y la gestión oportuna de la cartera.';
        $rec[] = 'Continuar cumpliendo puntualmente las obligaciones tributarias, laborales y societarias.';
        $rec[] = 'Fortalecer el control interno y la planificación financiera para el próximo ejercicio.';
        return '<p>Para el próximo ejercicio, la administración recomienda:</p><ul>'
            . implode('', array_map(static fn (string $r): string => '<li>' . $r . '</li>', $rec)) . '</ul>';
    }

    /** Resolución propuesta de un punto del orden del día (todos menos el destino de resultados). */
    private function actaResolucion(int $i, int $anio, bool $comisario): string
    {
        $doc = match (true) {
            $i === 0              => 'al informe del Gerente General sobre la gestión del ejercicio ' . $anio,
            $i === 1 && $comisario => 'al informe del Comisario sobre el ejercicio ' . $anio,
            default               => 'a los estados financieros al 31 de diciembre de ' . $anio . ': estado de situación financiera, '
                                     . 'estado de resultados integrales, estado de cambios en el patrimonio, estado de flujos de efectivo y notas explicativas',
        };
        return 'Se da lectura ' . $doc . '. Luego de las deliberaciones y aclaraciones del caso, la junta, por unanimidad de los '
            . 'presentes, resuelve aprobarlo' . (str_starts_with($doc, 'a los') ? 's' : '') . ' sin observaciones.';
    }

    /** Hora de cierre propuesta: una hora después de la de inicio. */
    private function horaCierre(string $inicio): string
    {
        return preg_match('/^(\d{1,2}):(\d{2})$/', trim($inicio), $m)
            ? sprintf('%02d:%s', ((int) $m[1] + 1) % 24, $m[2])
            : $this->falta('hora');
    }

    // ─── Utilitarios ──────────────────────────────────────────────────────

    private function razon(array $c): string
    {
        $r = htmlspecialchars(mb_strtoupper(trim((string) ($c['empresa']['nombre'] ?? ''))), ENT_QUOTES, 'UTF-8');
        return $r !== '' ? $r : $this->falta('razón social');
    }

    /** "Accionistas" (S.A., S.A.S.) o "Socios" (Cía. Ltda.). */
    private function junta(array $c): string
    {
        return ($c['ficha']['tipo_compania'] ?? '') === 'CIA_LTDA' ? 'Socios' : 'Accionistas';
    }

    private function marco(array $c): string
    {
        return DatosSocietariosRules::MARCOS_CONTABLES[$c['ficha']['marco_contable'] ?? ''] ?? 'NIIF para PYMES';
    }

    private function lugarFecha(array $c): string
    {
        $ciudad = trim((string) ($c['datos']['ciudad'] ?? ''));
        return ($ciudad !== '' ? htmlspecialchars($ciudad, ENT_QUOTES, 'UTF-8') : $this->falta('Ciudad')) . ', ' . $this->fechaLarga((string) $c['datos']['fecha']) . '.';
    }

    private function falta(string $que): string
    {
        return '<strong>[' . $que . ']</strong>';
    }

    private function fechaLarga(string $ymd): string
    {
        $t = strtotime($ymd);
        return $t ? (int) date('j', $t) . ' de ' . self::MESES[(int) date('n', $t)] . ' de ' . date('Y', $t) : $ymd;
    }

    private function dinero(float $v): string
    {
        return number_format($v, 2, '.', ',');
    }

    /** Porcentaje de reserva legal por defecto según el tipo de compañía. */
    public static function reservaDefecto(?string $tipoCompania): float
    {
        return PresentacionDocumentosRules::RESERVA_DEFECTO[$tipoCompania ?? ''] ?? 10.0;
    }
}
