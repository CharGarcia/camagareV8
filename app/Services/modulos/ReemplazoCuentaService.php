<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\AjustesEeffRepository;
use App\repositories\modulos\ReemplazoCuentaRepository;
use App\Rules\modulos\ReemplazoCuentaRules;
use App\Services\LogSistemaService;

/**
 * Reemplazar una cuenta por otra en las líneas de asiento del Mayor auxiliar (Estados
 * Financieros). Flujo: vista previa → reemplazar (con motivo) → deshacer si hizo falta.
 *
 * Protecciones (acordadas con el usuario el 20-12-2026):
 *  - Solo las líneas que muestra el Mayor (rango, centro de costo, proyecto, producción,
 *    contabilizados). Se saltan, con su motivo, las de períodos cerrados, años con Cierre del
 *    Ejercicio, el asiento de apertura y las marcadas en Conciliación Bancaria.
 *  - Cuenta destino de nivel 5 y activa; pasar a otra clase de cuenta exige confirmarlo aparte.
 *  - Avisos sin bloquear: cuentas protegidas, no deducibles, impuestos de meses declarados,
 *    renta declarada, cuentas bancarias, asientos de documentos.
 *  - Los asientos de documentos quedan como «editados a mano», para que el documento no los
 *    regenere con la cuenta vieja.
 *  - Todo en una transacción con candado; log_sistema por reemplazo y por asiento; cada línea
 *    cambiada se guarda para poder deshacer exactamente.
 */
class ReemplazoCuentaService
{
    private const CLASES = [1 => 'activo', 2 => 'pasivo', 3 => 'patrimonio', 4 => 'ingresos', 5 => 'costos', 6 => 'gastos'];

    public function __construct(
        private ReemplazoCuentaRepository $repo,
        private AjustesEeffRepository $ajustes,
        private LogSistemaService $log,
    ) {
    }

    public static function crear(): self
    {
        return new self(new ReemplazoCuentaRepository(), new AjustesEeffRepository(), new LogSistemaService());
    }

    public function disponible(): bool
    {
        return $this->repo->disponible();
    }

    /** Cuentas para elegir la nueva (nivel 5, activas, sin la del Mayor). */
    public function buscarCuentas(int $idEmpresa, string $texto, int $excluir): array
    {
        $texto = mb_substr(trim($texto), 0, 60);
        if (mb_strlen($texto) < 1) {
            return [];
        }
        return $this->repo->buscarCuentas($idEmpresa, $texto, $excluir);
    }

    /** Cuenta del Mayor por su código (el modal se abre con el código). */
    public function cuentaPorCodigo(int $idEmpresa, string $codigo): ?array
    {
        return $this->repo->cuentaPorCodigo($idEmpresa, trim($codigo));
    }

    /**
     * Qué cambiaría: líneas y asientos, totales, cuántas vienen de documentos, cuántas se saltan
     * y por qué, y los avisos. No escribe nada.
     */
    public function vistaPrevia(array $in, int $idEmpresa): array
    {
        $this->exigirDisponible();
        $e = ReemplazoCuentaRules::entrada($in);
        [$origen, $destino] = $this->cuentas($e, $idEmpresa);
        $lineas = $this->repo->lineasDelMayor($idEmpresa, $e['id_cuenta_origen'], $e['fecha_desde'], $e['fecha_hasta'],
            $e['id_centro_costo'], $e['id_proyecto']);
        $c = ReemplazoCuentaRules::clasificar($lineas);
        return $this->resumen($origen, $destino, $c, $idEmpresa) + [
            'avisos' => $this->avisos($origen, $destino, $c['aplicables'], $idEmpresa),
            'max_lineas' => ReemplazoCuentaRules::MAX_LINEAS,
        ];
    }

    /**
     * Aplica el reemplazo. `lineas_previa` es el número de líneas de la vista previa: si el Mayor
     * cambió entretanto, se rechaza. `confirmar_clase` = 1 si la cuenta nueva es de otra clase.
     */
    public function reemplazar(array $in, int $idEmpresa, int $idUsuario): array
    {
        $this->exigirDisponible();
        $e = ReemplazoCuentaRules::entrada($in);
        $motivo = ReemplazoCuentaRules::motivo($in['motivo'] ?? '');

        $propia = !$this->repo->enTransaccion();
        if ($propia) {
            $this->repo->beginTransaction();
        }
        try {
            $this->repo->bloquearEmpresa($idEmpresa);
            [$origen, $destino] = $this->cuentas($e, $idEmpresa);
            if (ReemplazoCuentaRules::cambiaDeClase($origen, $destino) && empty($in['confirmar_clase'])) {
                throw new \InvalidArgumentException('La cuenta nueva es de otra clase (' . $this->clase($origen) . ' → ' . $this->clase($destino)
                    . '): confirme que es lo que quiere hacer.');
            }
            $lineas = $this->repo->lineasDelMayor($idEmpresa, $e['id_cuenta_origen'], $e['fecha_desde'], $e['fecha_hasta'],
                $e['id_centro_costo'], $e['id_proyecto'], true);
            $c = ReemplazoCuentaRules::clasificar($lineas);
            $aplicables = $c['aplicables'];
            ReemplazoCuentaRules::coincideConVistaPrevia((int) ($in['lineas_previa'] ?? -1), count($aplicables));
            if (!$aplicables) {
                throw new \InvalidArgumentException('No hay líneas que se puedan cambiar en este Mayor.');
            }
            if (count($aplicables) > ReemplazoCuentaRules::MAX_LINEAS) {
                throw new \InvalidArgumentException('Son ' . count($aplicables) . ' líneas: el máximo por reemplazo es '
                    . ReemplazoCuentaRules::MAX_LINEAS . '. Achique el rango de fechas del reporte y hágalo por partes.');
            }

            $ids = array_column($aplicables, 'id');
            $cambiadas = $this->repo->cambiarCuenta($idEmpresa, $ids, $origen['id'], $destino['id'], $idUsuario);
            if ($cambiadas !== count($ids)) {
                throw new \RuntimeException('Algunas líneas cambiaron mientras se aplicaba el reemplazo; no se cambió nada. Vuelva a intentarlo.');
            }
            $porAsiento = [];
            foreach ($aplicables as $l) {
                $porAsiento[$l['id_asiento']][] = $l;
            }
            $aMarcar = [];
            foreach ($porAsiento as $idAsiento => $ls) {
                if (ReemplazoCuentaRules::esDeDocumento($ls[0]) && !$ls[0]['editado_manual']) {
                    $aMarcar[] = $idAsiento;
                }
            }
            $this->repo->marcarEditadoManual($idEmpresa, $aMarcar, true, $idUsuario);
            $this->repo->tocarAsientos($idEmpresa, array_values(array_diff(array_keys($porAsiento), $aMarcar)), $idUsuario);

            $saltadas = array_sum($c['saltadas']);
            $datos = [
                'id_empresa' => $idEmpresa, 'id_cuenta_origen' => $origen['id'], 'id_cuenta_destino' => $destino['id'],
                'fecha_desde' => $e['fecha_desde'], 'fecha_hasta' => $e['fecha_hasta'],
                'id_centro_costo' => $e['id_centro_costo'], 'id_proyecto' => $e['id_proyecto'],
                'lineas' => count($aplicables), 'asientos' => count($porAsiento),
                'total_debe' => round(array_sum(array_column($aplicables, 'debe')), 2),
                'total_haber' => round(array_sum(array_column($aplicables, 'haber')), 2),
                'lineas_saltadas' => $saltadas, 'motivo' => $motivo,
            ];
            $id = $this->repo->crearReemplazo($datos, $idUsuario);
            $this->repo->guardarLineas($id, $idEmpresa, $aplicables);

            $this->log->registrar($idUsuario, $idEmpresa, 'reemplazar_cuenta', 'asientos_reemplazos_cuenta', $id, null,
                $datos + ['cuenta_origen' => $origen['codigo'] . ' ' . $origen['nombre'], 'cuenta_destino' => $destino['codigo'] . ' ' . $destino['nombre'],
                    'saltadas' => $c['saltadas'], 'marcados_editado_manual' => count($aMarcar)]);
            foreach ($porAsiento as $idAsiento => $ls) {
                $idsL = array_column($ls, 'id');
                $this->log->registrar($idUsuario, $idEmpresa, 'reemplazar_cuenta', 'asientos_contables_cabecera', (int) $idAsiento,
                    ['cuenta' => $origen['codigo'], 'lineas' => $idsL, 'editado_manual' => $ls[0]['editado_manual']],
                    ['cuenta' => $destino['codigo'], 'lineas' => $idsL, 'reemplazo' => $id,
                        'editado_manual' => $ls[0]['editado_manual'] || in_array($idAsiento, $aMarcar, true), 'motivo' => $motivo]);
            }
            if ($propia) {
                $this->repo->commit();
            }
            return ['id' => $id, 'lineas' => count($aplicables), 'asientos' => count($porAsiento), 'saltadas' => $saltadas,
                'marcados_editado_manual' => count($aMarcar)];
        } catch (\Throwable $ex) {
            if ($propia) {
                $this->repo->rollBack();
            }
            throw $ex;
        }
    }

    /**
     * Devuelve a la cuenta original las líneas que cambió un reemplazo. No toca las que ya no
     * existen o cambiaron de cuenta después (el asiento se editó o se anuló) ni las que quedaron
     * en un período o un año cerrado; quita la marca «editado a mano» que puso el reemplazo.
     */
    public function deshacer(int $idReemplazo, int $idEmpresa, int $idUsuario): array
    {
        $this->exigirDisponible();
        $propia = !$this->repo->enTransaccion();
        if ($propia) {
            $this->repo->beginTransaction();
        }
        try {
            $this->repo->bloquearEmpresa($idEmpresa);
            $r = $this->repo->getReemplazo($idReemplazo, $idEmpresa, true);
            if ($r === null) {
                throw new \InvalidArgumentException('El reemplazo no existe.');
            }
            if ($r['estado'] !== 'aplicado') {
                throw new \InvalidArgumentException('Este reemplazo ya se deshizo.');
            }
            $origen = (int) $r['id_cuenta_origen'];
            $destino = (int) $r['id_cuenta_destino'];
            $lineas = $this->repo->lineasDeReemplazo($idReemplazo, $idEmpresa, $destino);
            $revertir = [];
            $noRevertidas = ['ya_no_esta' => 0, 'cerrado' => 0];
            foreach ($lineas as $l) {
                if (!$l['vigente']) {
                    $noRevertidas['ya_no_esta']++;
                } elseif ($l['periodo_cerrado'] || $l['anio_cerrado']) {
                    $noRevertidas['cerrado']++;
                } else {
                    $revertir[] = $l;
                }
            }
            $n = $this->repo->cambiarCuenta($idEmpresa, array_column($revertir, 'id'), $destino, $origen, $idUsuario);
            $asientos = array_values(array_unique(array_column($revertir, 'id_asiento')));
            $quitarMarca = array_values(array_diff(
                array_unique(array_column(array_filter($revertir, fn ($l) => !$l['editado_manual_antes']), 'id_asiento')),
                $this->repo->asientosConOtroReemplazo($idEmpresa, $asientos, $idReemplazo)
            ));
            // Solo se quita la marca a los asientos de documentos que la recibieron por el reemplazo.
            $this->repo->marcarEditadoManual($idEmpresa, $quitarMarca, false, $idUsuario);
            $this->repo->tocarAsientos($idEmpresa, array_values(array_diff($asientos, $quitarMarca)), $idUsuario);
            $this->repo->marcarDeshecho($idReemplazo, $n, $idUsuario);

            $this->log->registrar($idUsuario, $idEmpresa, 'deshacer_reemplazo_cuenta', 'asientos_reemplazos_cuenta', $idReemplazo,
                ['estado' => 'aplicado', 'lineas' => (int) $r['lineas']],
                ['estado' => 'deshecho', 'lineas_revertidas' => $n, 'no_revertidas' => $noRevertidas]);
            $porAsiento = [];
            foreach ($revertir as $l) {
                $porAsiento[$l['id_asiento']][] = $l['id'];
            }
            foreach ($porAsiento as $idAsiento => $idsL) {
                $this->log->registrar($idUsuario, $idEmpresa, 'deshacer_reemplazo_cuenta', 'asientos_contables_cabecera', (int) $idAsiento,
                    ['id_cuenta_contable' => $destino, 'lineas' => $idsL], ['id_cuenta_contable' => $origen, 'lineas' => $idsL, 'reemplazo' => $idReemplazo]);
            }
            if ($propia) {
                $this->repo->commit();
            }
            return ['revertidas' => $n, 'asientos' => count($asientos), 'no_revertidas' => $noRevertidas];
        } catch (\Throwable $ex) {
            if ($propia) {
                $this->repo->rollBack();
            }
            throw $ex;
        }
    }

    /** Últimos reemplazos de la cuenta (como origen o destino), para el Mayor. */
    public function historial(int $idEmpresa, int $idCuenta): array
    {
        if (!$this->repo->disponible()) {
            return [];
        }
        $f = fn ($d) => $d ? date('d-m-Y', strtotime((string) $d)) : null;
        $fh = fn ($d) => $d ? date('d-m-Y H:i:s', strtotime((string) $d)) : null;
        return array_map(fn (array $r) => [
            'id' => (int) $r['id'], 'estado' => $r['estado'],
            'origen' => trim($r['origen_codigo'] . ' ' . $r['origen_nombre']), 'destino' => trim($r['destino_codigo'] . ' ' . $r['destino_nombre']),
            'sale' => (int) $r['id_cuenta_origen'] === $idCuenta,
            'rango' => $f($r['fecha_desde']) . ' al ' . $f($r['fecha_hasta']),
            'lineas' => (int) $r['lineas'], 'asientos' => (int) $r['asientos'], 'saltadas' => (int) $r['lineas_saltadas'],
            'total_debe' => (float) $r['total_debe'], 'total_haber' => (float) $r['total_haber'],
            'motivo' => $r['motivo'], 'usuario' => $r['usuario'], 'fecha' => $fh($r['created_at']),
            'deshecho' => $fh($r['deshecho_at']), 'lineas_revertidas' => $r['lineas_revertidas'] !== null ? (int) $r['lineas_revertidas'] : null,
        ], $this->repo->historialDeCuenta($idEmpresa, $idCuenta));
    }

    // ── Internos ────────────────────────────────────────────────────────────

    private function exigirDisponible(): void
    {
        if (!$this->repo->disponible()) {
            throw new \InvalidArgumentException('Falta aplicar el SQL del reemplazo de cuentas (database/2026-12-20_reemplazo_cuenta_mayor.sql).');
        }
    }

    /** @return array{0:array,1:array} cuenta origen y destino validadas */
    private function cuentas(array $e, int $idEmpresa): array
    {
        $origen = $this->repo->cuenta($idEmpresa, $e['id_cuenta_origen']);
        $destino = $this->repo->cuenta($idEmpresa, $e['id_cuenta_destino']);
        ReemplazoCuentaRules::cuentas($origen, $destino);
        $origen['id'] = (int) $origen['id'];
        $destino['id'] = (int) $destino['id'];
        return [$origen, $destino];
    }

    private function clase(array $cuenta): string
    {
        return self::CLASES[ReemplazoCuentaRules::clase((string) $cuenta['codigo'])] ?? 'otra';
    }

    private function resumen(array $origen, array $destino, array $c, int $idEmpresa): array
    {
        $ap = $c['aplicables'];
        $asientos = array_unique(array_column($ap, 'id_asiento'));
        $deDocumento = array_unique(array_column(array_filter($ap, fn ($l) => ReemplazoCuentaRules::esDeDocumento($l)), 'id_asiento'));
        $saltadas = [];
        foreach ($c['saltadas'] as $k => $n) {
            $saltadas[] = ['motivo' => $k, 'texto' => ReemplazoCuentaRules::MOTIVOS_SALTO[$k] ?? $k, 'lineas' => $n];
        }
        return [
            'origen' => ['id' => $origen['id'], 'codigo' => $origen['codigo'], 'nombre' => $origen['nombre'], 'clase' => $this->clase($origen)],
            'destino' => ['id' => $destino['id'], 'codigo' => $destino['codigo'], 'nombre' => $destino['nombre'], 'clase' => $this->clase($destino)],
            'lineas' => count($ap), 'asientos' => count($asientos), 'asientos_documento' => count($deDocumento),
            'total_debe' => round(array_sum(array_column($ap, 'debe')), 2),
            'total_haber' => round(array_sum(array_column($ap, 'haber')), 2),
            'saltadas' => $saltadas, 'lineas_saltadas' => array_sum($c['saltadas']),
            'cambia_clase' => ReemplazoCuentaRules::cambiaDeClase($origen, $destino),
        ];
    }

    /** @return list<array{nivel:string,texto:string}> 'alto' o 'medio'; ninguno bloquea */
    private function avisos(array $origen, array $destino, array $aplicables, int $idEmpresa): array
    {
        $out = [];
        $add = function (string $nivel, string $texto) use (&$out): void {
            $out[$nivel . '|' . $texto] = ['nivel' => $nivel, 'texto' => $texto];
        };
        $etq = fn (array $c) => $c['codigo'] . ' ' . $c['nombre'];
        $claseO = ReemplazoCuentaRules::clase((string) $origen['codigo']);
        $claseD = ReemplazoCuentaRules::clase((string) $destino['codigo']);

        if ($claseO !== $claseD) {
            $add('alto', 'La cuenta nueva es de ' . $this->clase($destino) . ' y la del Mayor de ' . $this->clase($origen) . '. '
                . (($claseO >= 4) !== ($claseD >= 4) || $claseO === 3 || $claseD === 3
                    ? 'Mover saldos entre el balance y el estado de resultados cambia la utilidad, el impuesto a la renta y el 15 % de participación de trabajadores.'
                    : 'Cambia la clasificación de los estados financieros.')
                . ' Revise que no sea un error al elegir la cuenta.');
        }
        if (!$aplicables) {
            return array_values($out);
        }
        $protegidas = $this->ajustes->protegidas($idEmpresa);
        $noDeducibles = $this->ajustes->noDeducibles($idEmpresa);
        $impuestos = $this->ajustes->cuentasImpuestos($idEmpresa);
        foreach (['de la cuenta del Mayor' => $origen, 'de la cuenta nueva' => $destino] as $cual => $c) {
            if (isset($protegidas[$c['id']])) {
                $p = $protegidas[$c['id']];
                $add($p['nivel'] === 'rojo' ? 'alto' : 'medio', $etq($c) . ": cuenta protegida por la empresa ({$p['motivo']}).");
            }
            if (isset($noDeducibles[$c['id']])) {
                $add('medio', $etq($c) . ": gasto no deducible ({$noDeducibles[$c['id']]}). Mover saldos de o hacia ella cambia la conciliación tributaria y el impuesto a la renta.");
            }
            if ($fp = $this->ajustes->formaPagoDeCuenta($idEmpresa, $c['id'])) {
                $add('medio', $etq($c) . " es la cuenta de la forma de pago «{$fp['nombre']}»: Conciliación Bancaria sigue mostrando sus documentos, "
                    . 'así que su saldo contable dejará de coincidir con el de la conciliación.');
            }
        }

        $fechas = array_column($aplicables, 'fecha');
        $declaraciones = $this->ajustes->declaracionesPresentadas($idEmpresa, min($fechas), max($fechas));
        $tocadas = array_values(array_filter($declaraciones, function (array $d) use ($fechas): bool {
            foreach ($fechas as $f) {
                if ($f >= (string) $d['fecha_desde'] && $f <= (string) $d['fecha_hasta']) {
                    return true;
                }
            }
            return false;
        }));
        $texto = fn (array $d) => $d['tipo'] . ' ' . ($d['tipo_periodo'] === 'anual'
            ? $d['periodo_anio'] : date('m-Y', strtotime((string) $d['fecha_desde'])));
        $renta = array_values(array_filter($tocadas, fn ($d) => str_starts_with((string) $d['tipo'], 'Impuesto a la renta')));
        $mes = array_values(array_filter($tocadas, fn ($d) => !str_starts_with((string) $d['tipo'], 'Impuesto a la renta')));
        $tocaImpuestos = isset($impuestos[$origen['id']]) || isset($impuestos[$destino['id']]);
        if ($tocaImpuestos && $mes) {
            $add('alto', 'Hay cuentas de impuestos y líneas de meses ya declarados (' . implode(', ', array_map($texto, $mes))
                . '): lo declarado al SRI no cambia; normalmente se corrige con una declaración sustitutiva.');
        } elseif ($mes && ($claseO === 4 || $claseD === 4)) {
            $add('medio', 'Hay líneas de ingresos en meses con IVA declarado (' . implode(', ', array_map($texto, $mes)) . '): revise si corresponde sustitutiva.');
        } elseif ($tocaImpuestos) {
            $add('medio', 'Hay cuentas de impuestos: confirme que los meses del rango no estén declarados.');
        }
        if ($renta) {
            $resultado = $claseO !== $claseD && ($claseO >= 3 || $claseD >= 3);
            $add($resultado ? 'alto' : 'medio', 'Hay líneas de ejercicios con impuesto a la renta declarado (' . implode(', ', array_map($texto, $renta)) . '). '
                . ($resultado ? 'Cambiar su resultado o su patrimonio exige declaración sustitutiva.'
                    : 'Aunque no cambie el resultado, modifica estados financieros que ya se presentaron.'));
        }

        $deDocumento = array_unique(array_column(array_filter($aplicables, fn ($l) => ReemplazoCuentaRules::esDeDocumento($l)), 'id_asiento'));
        if ($deDocumento) {
            $add('medio', count($deDocumento) . ' asiento(s) vienen de documentos (facturas, compras, cobros…). Quedan como «editados a mano» para que '
                . 'el documento no los vuelva a generar con la cuenta vieja, y ya no se actualizan solos si cambia el documento. '
                . 'Los documentos nuevos seguirán usando la cuenta vieja hasta que la cambie en Configuración Contable.');
        }
        $lista = array_values($out);
        usort($lista, fn ($a, $b) => ($a['nivel'] === 'alto' ? 0 : 1) <=> ($b['nivel'] === 'alto' ? 0 : 1));
        return $lista;
    }
}
