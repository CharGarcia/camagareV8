<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\EstadosFinancierosRepository;
use App\repositories\modulos\PatenteMunicipalRepository;
use App\Rules\modulos\PatenteMunicipalRules as R;
use App\Services\LogSistemaService;
use App\Services\ReportService;

/**
 * Estados Financieros → «Patente municipal y 1,5 por mil»: valor APROXIMADO de los dos
 * impuestos municipales a partir del Estado de Situación Financiera del período elegido
 * (normalmente el año anterior al de la declaración).
 *
 *  - 1,5 por mil (COOTAD art. 553): (activos totales - pasivo corriente - pasivos
 *    contingentes) × 0,0015. Solo obligados a llevar contabilidad.
 *  - Patente (COOTAD art. 548): tabla de tramos de patrimonio que fija la ordenanza del
 *    cantón (la carga cada empresa), dentro del mínimo de USD 10 y máximo de USD 25.000.
 *
 * Los saldos son los mismos del Estado de Situación en pantalla (mismo cálculo y filtros:
 * contabilizados, producción, sin el asiento de cierre). Solo lectura, salvo guardarTramos().
 */
class PatenteMunicipalService
{
    private PatenteMunicipalRepository $repo;

    public function __construct(?PatenteMunicipalRepository $repo = null)
    {
        $this->repo = $repo ?? new PatenteMunicipalRepository();
    }

    public function getTramos(int $idEmpresa): array
    {
        return $this->repo->getTramos($idEmpresa);
    }

    /** Reemplaza la tabla de la empresa (eliminación lógica de la anterior), con auditoría. */
    public function guardarTramos(int $idEmpresa, int $idUsuario, $tramos): array
    {
        $nuevos = R::normalizarTramos($tramos);
        $this->repo->beginTransaction();
        try {
            $antes = $this->repo->getTramos($idEmpresa);
            $this->repo->eliminarTramos($idEmpresa, $idUsuario);
            foreach ($nuevos as $i => $t) {
                $this->repo->insertarTramo($idEmpresa, $i + 1, $t, $idUsuario);
            }
            (new LogSistemaService())->registrar($idUsuario, $idEmpresa, 'patente_tramos_guardar',
                'patente_municipal_tramos', null, ['tramos' => $antes], ['tramos' => $nuevos]);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
        return $nuevos;
    }

    /**
     * @param float $contingentes pasivos contingentes que escribe el usuario (el sistema no los lleva)
     */
    public function calcular(int $idEmpresa, string $fechaInicio, string $fechaFin, float $contingentes = 0.0): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaInicio) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaFin) || $fechaInicio > $fechaFin) {
            throw new \InvalidArgumentException('Elija un rango de fechas válido.');
        }
        $contingentes = max(0.0, round($contingentes, 2));

        // Mismo Estado de Situación que en pantalla (todos los niveles, sin centro de costo ni proyecto).
        $efRepo = new EstadosFinancierosRepository();
        $esf = (new EstadosFinancierosService($efRepo, new ReportService()))
            ->getEstadoSituacionFinanciera($idEmpresa, $fechaInicio, $fechaFin, null, null, 99);
        $activos = round((float) $esf['totales']['activos'], 2);
        $pasivos = round((float) $esf['totales']['pasivos'], 2);
        $patrimonio = round((float) $esf['totales']['patrimonio'], 2);

        $clases = $this->pasivosPorClase($efRepo->getSaldos($idEmpresa, $fechaInicio, $fechaFin));

        $emp = $this->repo->getDatosEmpresa($idEmpresa);
        $oblTexto = strtoupper(trim((string) ($emp['obligado_contabilidad'] ?? '')));
        $ruc = preg_replace('/\D/', '', (string) ($emp['ruc'] ?? ''));
        $sociedad = strlen($ruc) === 13 && \App\Services\FirmaCaducidadAvisoService::esSociedad($ruc, null);
        $obligado = $sociedad || str_starts_with($oblTexto, 'S');

        $avisos = [];
        $secciones = [];

        // ── 1,5 por mil ──
        // Un pasivo corriente con saldo deudor (negativo) es un error de registro: no se resta.
        $deducible = max(0.0, $clases['corriente']);
        $base = max(0.0, round($activos - $deducible - $contingentes, 2));
        $valorMil = $obligado ? round($base * R::TARIFA_MIL, 2) : 0.0;
        $filas = [
            ['Activos totales', $activos, 'normal'],
            ['(-) Pasivo corriente (obligaciones de hasta un año plazo)', $deducible, 'resta'],
            ['(-) Pasivos contingentes', $contingentes, 'resta'],
            ['Base imponible', $base, 'subtotal'],
        ];
        if ($obligado) {
            $filas[] = ['Impuesto del 1,5 por mil (base × 0,0015)', $valorMil, 'total'];
        } else {
            $filas[] = ['No aplica: la empresa no está obligada a llevar contabilidad (COOTAD art. 552).', null, 'nota'];
            $filas[] = ['Impuesto del 1,5 por mil', 0.0, 'total'];
        }
        $secciones[] = ['titulo' => 'IMPUESTO DEL 1,5 POR MIL SOBRE LOS ACTIVOS TOTALES', 'filas' => $filas];

        // ── Patente ──
        $tramos = $this->repo->getTramos($idEmpresa);
        $tramo = R::tramoPara($tramos, $patrimonio);
        $patente = null;
        $filas = [['Patrimonio', $patrimonio, 'normal']];
        if ($tramo === null) {
            $filas[] = ['Falta la tabla de la patente de su cantón: cárguela con el botón «Tabla de la patente» (está en la ordenanza municipal).', null, 'nota'];
            $avisos[] = 'La patente no se calculó porque la empresa no tiene cargada la tabla de su cantón.';
        } else {
            $patente = R::calcularPatente($tramo, $patrimonio);
            $rango = 'Tramo: desde ' . $this->num($tramo['desde'])
                . ($tramo['hasta'] !== null ? ' hasta ' . $this->num($tramo['hasta']) : ' en adelante');
            $filas[] = [$rango, null, 'nota'];
            $filas[] = ['Fracción básica', $tramo['fraccion_basica'], 'normal'];
            $filas[] = ['(+) Excedente ' . $this->num($patente['excedente']) . ' × '
                . rtrim(rtrim(number_format($tramo['porcentaje_excedente'], 4, '.', ''), '0'), '.') . ' %',
                round($patente['calculado'] - $tramo['fraccion_basica'], 2), 'normal'];
            if ($patente['ajuste'] !== null) {
                $filas[] = ['Valor según la tabla', $patente['calculado'], 'subtotal'];
                $filas[] = [$patente['ajuste'] === 'minimo'
                    ? 'Se ajusta al mínimo legal de USD ' . $this->num(R::PATENTE_MINIMA) . ' (COOTAD art. 548)'
                    : 'Se ajusta al máximo legal de USD ' . $this->num(R::PATENTE_MAXIMA) . ' (COOTAD art. 548)', null, 'nota'];
            }
            $filas[] = ['Impuesto de patente municipal', $patente['valor'], 'total'];
        }
        $secciones[] = ['titulo' => 'IMPUESTO DE PATENTE MUNICIPAL', 'filas' => $filas];

        $total = round($valorMil + ($patente['valor'] ?? 0.0), 2);

        // ── Avisos sobre los datos ──
        if ($clases['sin_clasificar'] != 0.0) {
            $avisos[] = 'Hay pasivos por ' . $this->num($clases['sin_clasificar']) . ' que no se sabe si son corrientes y no se restaron '
                . '(el valor sale más alto, no más bajo). Clasifíquelos en el Plan de Cuentas con la casilla Supercías 201 (corriente) o 202 (no corriente): '
                . implode(', ', array_slice($clases['lista_sin_clasificar'], 0, 8))
                . (count($clases['lista_sin_clasificar']) > 8 ? '…' : '') . '.';
        }
        if ($clases['corriente'] < 0) {
            $avisos[] = 'El pasivo corriente tiene saldo deudor (' . $this->num($clases['corriente']) . '): no se restó. Revise esas cuentas en el Estado de Situación.';
        }
        $dif = round($activos - $pasivos - $patrimonio, 2);
        if ($dif != 0.0) {
            $avisos[] = 'El balance no cuadra (Activo - Pasivo - Patrimonio = ' . $this->num($dif) . '): revise el Estado de Situación antes de usar estos valores.';
        }
        if ($patrimonio < 0) {
            $avisos[] = 'El patrimonio es negativo: la patente se calcula con el mínimo del primer tramo.';
        }
        if ($oblTexto === '' && !$sociedad) {
            $avisos[] = 'La empresa no tiene marcado si está obligada a llevar contabilidad (Configuración de Empresa); se tomó como no obligada.';
        }

        return [
            'fecha_inicio'      => $fechaInicio,
            'fecha_fin'         => $fechaFin,
            'anio_declaracion'  => (int) substr($fechaFin, 0, 4) + 1,
            'canton'            => $emp['canton'] ?? null,
            'obligado'          => $obligado,
            'activos'           => $activos,
            'pasivos'           => $pasivos,
            'patrimonio'        => $patrimonio,
            'pasivo_corriente'  => $clases['corriente'],
            'pasivo_no_corriente' => $clases['no_corriente'],
            'pasivo_sin_clasificar' => $clases['sin_clasificar'],
            'contingentes'      => $contingentes,
            'mil'               => ['aplica' => $obligado, 'base' => $base, 'valor' => $valorMil],
            'patente'           => $patente,
            'tramos'            => $tramos,
            'secciones'         => $secciones,
            'total'             => $total,
            'avisos'            => $avisos,
        ];
    }

    /**
     * Pasivo del período por clase (corriente / no corriente / sin clasificar) con el saldo
     * directo de cada cuenta (haber - debe), que sumado da el total de pasivos del balance.
     * La clase sale de la casilla Supercías de la cuenta o de la cuenta padre más cercana que la
     * tenga; si ninguna, del código (2.1 / 2.2).
     */
    private function pasivosPorClase(array $saldos): array
    {
        $sup = [];
        foreach ($saldos as $s) {
            $sup[(string) $s['codigo']] = trim((string) ($s['supercias_esf'] ?? ''));
        }
        $out = ['corriente' => 0.0, 'no_corriente' => 0.0, 'sin_clasificar' => 0.0, 'lista_sin_clasificar' => []];
        foreach ($saldos as $s) {
            $codigo = (string) $s['codigo'];
            if (!str_starts_with($codigo, '2')) {
                continue;
            }
            $saldo = (float) $s['total_haber'] - (float) $s['total_debe'];
            if (round($saldo, 2) == 0.0) {
                continue;
            }
            $casilla = null;
            $c = $codigo;
            while ($c !== '') {
                if (($sup[$c] ?? '') !== '') {
                    $casilla = $sup[$c];
                    break;
                }
                $pos = strrpos($c, '.');
                $c = $pos === false ? '' : substr($c, 0, $pos);
            }
            $clase = R::clasePasivo($casilla, $codigo);
            if ($clase === null) {
                $out['sin_clasificar'] += $saldo;
                $out['lista_sin_clasificar'][] = $codigo . ' ' . $s['nombre'];
            } else {
                $out[$clase] += $saldo;
            }
        }
        foreach (['corriente', 'no_corriente', 'sin_clasificar'] as $k) {
            $out[$k] = round($out[$k], 2);
        }
        return $out;
    }

    private function num(float $v): string
    {
        return number_format($v, 2, '.', ',');
    }
}
