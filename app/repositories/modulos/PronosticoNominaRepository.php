<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\Helpers\AmbienteReporte;
use App\repositories\BaseRepository;
use PDO;

/**
 * Lecturas de la pestaña Nómina de Pronósticos: lo que costó cada rol y los décimos ya
 * calculados. Solo lectura. Las fichas y los rubros fijos salen de RolPagoRepository.
 */
class PronosticoNominaRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('rol_cabecera');
    }

    /**
     * Una fila por empleado y mes con rol MENSUAL de producción. Las quincenas y semanas no se
     * suman: el mensual ya lleva el mes completo y descuenta lo adelantado.
     *
     * `gravada` = ingresos que aportan al IESS; `variable` = lo que no sale de la ficha (horas,
     * comisiones, vacaciones, días no laborados y lo ganado en quincenas); `migrado` = ingresos
     * que el sistema anterior traía en un solo total (fijos y variables juntos).
     *
     * @param string $desde 'AAAA-MM'
     * @param string $hasta 'AAAA-MM'
     */
    public function getLineasRol(int $idEmpresa, string $desde, string $hasta): array
    {
        $modo = fn (string $c): string => $this->columnaExiste('rol_detalle', $c . '_modo') ? "COALESCE(d.{$c}_modo, e.{$c})" : "e.{$c}";
        $variable = "(rr.origen IN ('novedad', 'vacaciones') OR rr.concepto LIKE '% — Quincena%' OR rr.concepto LIKE '% — Semana%')";
        $migrado  = "(rr.origen = 'rubro_fijo' AND rr.concepto IN ('Ingresos gravados', 'Ingresos exentos'))";
        $sql = "SELECT to_char(make_date(c.periodo_anio, c.periodo_mes, 1), 'YYYY-MM') AS mes,
                       d.id_empleado, d.dias_trabajados AS dias, d.total_ingresos AS ingresos, d.aporte_patronal AS patronal,
                       {$modo('decimo_tercero')} AS decimo_tercero, {$modo('decimo_cuarto')} AS decimo_cuarto, {$modo('fondos_reserva')} AS fondos_reserva,
                       COALESCE(r.gravada, 0) AS gravada, COALESCE(r.variable, 0) AS variable, COALESCE(r.variable_gravada, 0) AS variable_gravada,
                       COALESCE(r.migrado, 0) AS migrado, COALESCE(r.migrado_gravado, 0) AS migrado_gravado
                  FROM rol_cabecera c
                  JOIN rol_detalle d ON d.id_rol = c.id
                  LEFT JOIN empleados e ON e.id = d.id_empleado
                  LEFT JOIN (
                        SELECT rr.id_detalle,
                               SUM(rr.valor) FILTER (WHERE rr.aporta_iess) AS gravada,
                               SUM(rr.valor) FILTER (WHERE {$variable}) AS variable,
                               SUM(rr.valor) FILTER (WHERE {$variable} AND rr.aporta_iess) AS variable_gravada,
                               SUM(rr.valor) FILTER (WHERE {$migrado}) AS migrado,
                               SUM(rr.valor) FILTER (WHERE {$migrado} AND rr.aporta_iess) AS migrado_gravado
                          FROM rol_detalle_rubro rr
                          JOIN rol_detalle d2 ON d2.id = rr.id_detalle
                          JOIN rol_cabecera c2 ON c2.id = d2.id_rol
                         WHERE c2.id_empresa = :e2 AND c2.tipo_rol = 'MENSUAL' AND rr.tipo = 'ingreso'
                           AND c2.periodo_anio * 100 + c2.periodo_mes BETWEEN :d2 AND :h2
                         GROUP BY rr.id_detalle
                       ) r ON r.id_detalle = d.id
                 WHERE c.id_empresa = :e AND c.eliminado = false AND c.tipo_rol = 'MENSUAL'
                   AND c.estado NOT IN ('anulado', 'borrador') AND " . AmbienteReporte::condicion('c') . "
                   AND c.periodo_anio * 100 + c.periodo_mes BETWEEN :d AND :h";
        [$d, $h] = [(int) str_replace('-', '', $desde), (int) str_replace('-', '', $hasta)];
        $st = $this->db->prepare($sql);
        $st->execute([':e' => $idEmpresa, ':e2' => $idEmpresa, ':d' => $d, ':d2' => $d, ':h' => $h, ':h2' => $h]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Décimos ya calculados en sus módulos: «13:2026» o «14:2026:costa_insular» => valor y personas.
     *
     * @return array<string, array{valor:float, personas:int}>
     */
    public function getDecimosCalculados(int $idEmpresa, int $desdeAnio): array
    {
        $out = [];
        foreach (['13' => ['decimo_tercero_cabecera', 'NULL'], '14' => ['decimo_cuarto_cabecera', 'region_grupo']] as $cual => [$tabla, $region]) {
            if (!$this->tablaExiste($tabla)) {
                continue;
            }
            $st = $this->db->prepare(
                "SELECT anio, {$region} AS region, SUM(total_valor) AS valor, MAX(total_empleados) AS personas
                   FROM {$tabla}
                  WHERE id_empresa = :e AND eliminado = false AND estado <> 'anulado' AND anio >= :a AND total_valor > 0
                  GROUP BY 1, 2"
            );
            $st->execute([':e' => $idEmpresa, ':a' => $desdeAnio]);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $out[$cual . ':' . $r['anio'] . ($r['region'] !== null ? ':' . $r['region'] : '')] = ['valor' => (float) $r['valor'], 'personas' => (int) $r['personas']];
            }
        }
        return $out;
    }

    /** @return array<int,string> id de empleado => región (define cuándo cobra el décimo cuarto) */
    public function getRegiones(int $idEmpresa): array
    {
        $st = $this->db->prepare("SELECT id, region FROM empleados WHERE id_empresa = :e AND eliminado = false");
        $st->execute([':e' => $idEmpresa]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
