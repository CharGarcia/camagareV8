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
            . '<p>' . $falta('Describa los objetivos del año y su grado de cumplimiento') . '</p>'
            . '<h4>2. Cumplimiento de las disposiciones de la junta general y del directorio</h4>'
            . '<p>' . $falta('Indique cómo se cumplieron las resoluciones de la junta general y, si existe, del directorio') . '</p>'
            . '<h4>3. Hechos extraordinarios en los ámbitos administrativo, laboral y legal</h4>'
            . '<p>' . $falta('Describa los hechos relevantes del año o indique que no se produjeron') . '</p>'
            . '<h4>4. Situación financiera y resultados del ejercicio</h4>'
            . '<p>Los principales rubros de los estados financieros al 31 de diciembre de ' . $anio . ', comparados con el año anterior, son:</p>'
            . '<p>[[CIFRAS]]</p>'
            . '<p>Los indicadores financieros más relevantes son:</p>'
            . '<p>[[INDICADORES]]</p>'
            . '<p>' . $falta('Comente las variaciones más importantes') . '</p>'
            . '<h4>5. Propuesta sobre el destino de las utilidades</h4>';
        if ($dest['utilidad'] > 0) {
            $h .= '<p>El ejercicio ' . $anio . ' arroja una utilidad de USD ' . $this->dinero($dest['utilidad'])
                . '. Se propone a la junta general el siguiente destino:</p><p>[[DESTINO_UTILIDADES]]</p>';
        } else {
            $h .= '<p>El ejercicio ' . $anio . ' arroja una pérdida de USD ' . $this->dinero(abs($dest['utilidad']))
                . '. Se propone a la junta general ' . $falta('compensarla con utilidades de ejercicios futuros o con reservas, según corresponda') . '.</p>';
        }
        $h .= '<h4>6. Recomendaciones para el próximo ejercicio</h4>'
            . '<p>' . $falta('Escriba las recomendaciones y estrategias propuestas') . '</p>'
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
            $h .= '<p>La junta fue convocada en ' . ($d['convocatoria'] === 'primera' ? 'primera' : 'segunda') . ' convocatoria mediante '
                . $falta('medio y fecha de la convocatoria') . '. El secretario constata el quórum y el presidente declara instalada la '
                . 'junta para tratar el siguiente orden del día:</p>';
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
                      . $falta('cómo se compensa la pérdida') . '.</p>';
            } else {
                $h .= 'Se da lectura al documento. Luego de las deliberaciones, la junta, por unanimidad, resuelve aprobarlo. '
                    . $falta('Registre observaciones o votos en contra, si los hubo') . '</p>';
            }
        }
        $h .= '<p>Agotado el orden del día, se concede un receso para la redacción de la presente acta, la que es leída y aprobada por '
            . 'unanimidad. El presidente levanta la sesión a las ' . $falta('hora') . '.'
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
