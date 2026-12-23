<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\AsientoContableRepository;
use App\repositories\modulos\PeriodosContablesRepository;
use App\repositories\modulos\PlanCuentaRepository;
use App\Rules\modulos\AsientoContableRules;
use App\Rules\modulos\CargaBalancesRules;
use App\Rules\modulos\PeriodosContablesRules;
use App\Services\GuardadoUnicoService;
use App\Services\LogSistemaService;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Carga de balances desde Excel (Asientos Contables → Cargar balances), para empresas que
 * llegan de otro sistema con el año empezado. Del saldo inicial y final de cada cuenta crea dos
 * asientos, en borrador o contabilizados según se elija: la apertura al 01-01 y el movimiento hasta la fecha de corte, con los
 * ingresos y gastos acumulados. Sin la apertura sirve para cargar el año mes a mes.
 */
class CargaBalancesService
{
    private const MODULO = 'carga_balances';
    private const HOJA = 'Balances';
    private const ENCABEZADOS = ['CUENTA', 'NOMBRE', 'INICIAL DEBE', 'INICIAL HABER', 'FINAL DEBE', 'FINAL HABER'];
    private const MAX_FILAS = 10000;

    private PeriodosContablesService $periodos;

    public function __construct(
        private AsientoContableRepository $repo = new AsientoContableRepository(),
        private PlanCuentaRepository $plan = new PlanCuentaRepository(),
        private CargaBalancesRules $rules = new CargaBalancesRules(),
        private LogSistemaService $log = new LogSistemaService(),
        private GuardadoUnicoService $unico = new GuardadoUnicoService()
    ) {
        $this->periodos = new PeriodosContablesService(new PeriodosContablesRepository(), new PeriodosContablesRules(), $this->log);
    }

    /** Plantilla con todas las cuentas de movimiento de la empresa: solo se llenan los valores. */
    public function plantilla(int $idEmpresa): Spreadsheet
    {
        $libro = new Spreadsheet();
        $h = $libro->getActiveSheet();
        $h->setTitle(self::HOJA);
        $h->fromArray([self::ENCABEZADOS], null, 'A1');
        $n = 1;
        foreach ($this->plan->getCuentasMovimiento($idEmpresa) as $c) {
            $n++;
            $h->setCellValueExplicit("A{$n}", (string) $c['codigo'], DataType::TYPE_STRING);
            $h->setCellValueExplicit("B{$n}", (string) $c['nombre'], DataType::TYPE_STRING);
        }
        $fin = max($n, 2) + 500; // margen para filas agregadas
        $h->getStyle("A2:A{$fin}")->getNumberFormat()->setFormatCode('@');
        $h->getStyle("C2:F{$fin}")->getNumberFormat()->setFormatCode('#,##0.00');
        // Control para quien llena: ambas diferencias deben quedar en cero. La carga no lo lee.
        $h->fromArray([['DIFERENCIA INICIAL', 'DIFERENCIA FINAL']], null, 'H1');
        $h->setCellValue('H2', "=ROUND(SUM(C2:C{$fin})-SUM(D2:D{$fin}),2)");
        $h->setCellValue('I2', "=ROUND(SUM(E2:E{$fin})-SUM(F2:F{$fin}),2)");
        $h->getStyle('H2:I2')->getNumberFormat()->setFormatCode('#,##0.00');
        $h->getStyle('A1:I1')->getFont()->setBold(true);
        $h->freezePane('C2');
        foreach (['A' => 20, 'B' => 48, 'C' => 16, 'D' => 16, 'E' => 16, 'F' => 16, 'G' => 3, 'H' => 20, 'I' => 20] as $col => $w) {
            $h->getColumnDimension($col)->setWidth($w);
        }

        $i = $libro->createSheet();
        $i->setTitle('Instrucciones');
        $i->fromArray(array_map(static fn (string $t): array => [$t], [
            'CARGA DE BALANCES DE OTRO SISTEMA',
            '- INICIAL: saldos de activo, pasivo y patrimonio al 31 de diciembre del año anterior. La utilidad de ese año va en patrimonio.',
            '- FINAL: balance de comprobación a la fecha de corte, ANTES del cierre: también los ingresos, costos y gastos acumulados.',
            '- Escriba el saldo de cada cuenta en DEBE o en HABER. Las cuentas sin saldo se dejan en blanco o se borran.',
            '- CUENTA es el código de este sistema. Si a una cuenta le corresponden varias del otro sistema, repita la fila: se suman.',
            '- Si falta una cuenta, créela primero en Plan de Cuentas.',
            '- Las diferencias de las columnas H e I deben quedar en cero.',
            '- Para cargar mes a mes: INICIAL es el saldo del corte anterior y se desmarca «Crear el asiento de apertura» desde el segundo mes.',
            '- No cambie los encabezados ni el orden de las columnas.',
        ]), null, 'A1');
        $i->getStyle('A1')->getFont()->setBold(true);
        $i->getColumnDimension('A')->setWidth(130);
        $libro->setActiveSheetIndex(0);
        return $libro;
    }

    /** Lee el archivo y muestra lo que se crearía, sin grabar. */
    public function revisar(?array $archivo, string $fechaCorte, bool $conApertura, int $idEmpresa): array
    {
        $corte = $this->rules->validarFechaCorte($fechaCorte);
        $leido = $this->leer($this->rules->validarArchivo($archivo), $idEmpresa);
        return $this->analizar($leido, $corte, $conApertura, $idEmpresa);
    }

    /**
     * Crea los asientos, contabilizados o en borrador. Vuelve a leer y validar el archivo: no confía
     * en la revisión. Si la carga ya se hizo, devuelve los asientos con el estado con que se crearon.
     *
     * @return array{asientos:list<array{id:int, numero:string, tipo:string, fecha:string, estado:string}>, repetido:bool}
     */
    public function crear(?array $archivo, string $fechaCorte, bool $conApertura, int $idEmpresa, int $idUsuario, string $token, bool $contabilizar = false): array
    {
        $estado = $contabilizar ? 'contabilizado' : 'borrador';
        $corte = $this->rules->validarFechaCorte($fechaCorte);
        $ruta = $this->rules->validarArchivo($archivo);
        $leido = $this->leer($ruta, $idEmpresa);

        $this->plan->beginTransaction();
        try {
            if ($previo = $this->unico->previo($token, $idEmpresa, self::MODULO)) {
                $this->plan->rollBack();
                return ['asientos' => $previo['respuesta'] ?? [], 'repetido' => true];
            }
            // Dos cargas a la vez no deben ver ambas «no hay apertura».
            $this->repo->lockNumeroComprobante($idEmpresa, 'apertura');
            $r = $this->analizar($leido, $corte, $conApertura, $idEmpresa);
            if ($r['errores']) {
                throw new InvalidArgumentException(implode("\n", $r['errores']));
            }

            $svc = new AsientoContableService($this->repo, new AsientoContableRules(), $this->log);
            $nombre = mb_substr(basename((string) $archivo['name']), 0, 150);
            $asientos = [];
            foreach ($r['asientos'] as $a) {
                $campo = $a['tipo'] === 'apertura' ? 'inicial' : 'movimiento';
                $lineas = [];
                foreach ($leido['cuentas'] as $c) {
                    $v = $campo === 'inicial' ? $c['inicial'] : $c['final'] - $c['inicial'];
                    if ($v !== 0) {
                        $lineas[] = ['id_cuenta_contable' => $c['id'], 'debe' => max($v, 0) / 100, 'haber' => max(-$v, 0) / 100];
                    }
                }
                $id = $svc->guardarAsiento([
                    'fecha_asiento' => $a['fecha'], 'tipo_comprobante' => $a['tipo'], 'concepto' => $a['concepto'],
                    'estado' => $estado, 'modulo_origen' => 'manual', 'observaciones' => 'Cargado desde Excel: ' . $nombre,
                ], $lineas, $idEmpresa, $idUsuario, true);
                $asientos[] = ['id' => $id, 'numero' => (string) ($svc->getDetalleAsiento($id, $idEmpresa)['numero_comprobante'] ?? ''),
                    'tipo' => $a['tipo'], 'fecha' => $a['fecha'], 'estado' => $estado];
            }
            $this->log->registrar($idUsuario, $idEmpresa, 'cargar_balances', 'asientos_contables_cabecera', $asientos[0]['id'], null, [
                'archivo' => $nombre, 'sha256' => hash_file('sha256', $ruta), 'fecha_corte' => $corte, 'asientos' => $asientos,
            ]);
            $this->unico->registrar($token, $idEmpresa, self::MODULO, $asientos[0]['id'], $asientos[0]['numero'], $idUsuario, $asientos);
            $this->plan->commit();
            return ['asientos' => $asientos, 'repetido' => false];
        } catch (\Throwable $e) {
            $this->plan->rollBack();
            throw $e;
        }
    }

    // ─── Lectura y análisis ───────────────────────────────────────────────

    /** @return array{cuentas:array<int,array>, errores:list<string>, avisos:list<string>} */
    private function leer(string $ruta, int $idEmpresa): array
    {
        try {
            $lector = IOFactory::createReaderForFile($ruta, [IOFactory::READER_XLSX, IOFactory::READER_XLS]);
            $lector->setReadDataOnly(true);
            $libro = $lector->load($ruta);
            $h = $libro->getSheetByName(self::HOJA) ?? $libro->getSheet(0);
            $ultima = $h->getHighestDataRow();
            $datos = $h->rangeToArray('A1:F' . min($ultima, self::MAX_FILAS + 1), null, true, false, false);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('El archivo no es un Excel válido o está dañado.');
        }
        $cab = array_map(static fn ($v): string => mb_strtoupper(trim((string) $v)), array_shift($datos) ?? []);
        if ($cab !== self::ENCABEZADOS) {
            throw new InvalidArgumentException('Los encabezados no coinciden con la plantilla. Se espera: ' . implode(' | ', self::ENCABEZADOS) . '.');
        }
        if ($ultima > self::MAX_FILAS + 1) {
            throw new InvalidArgumentException('El archivo tiene demasiadas filas (máximo ' . self::MAX_FILAS . ').');
        }

        // Cuentas de la empresa por código exacto y, de respaldo, solo por sus dígitos («1.1.01» = «1101»).
        $porCodigo = $porDigitos = [];
        foreach ($this->plan->getCuentasMovimiento($idEmpresa) as $c) {
            $porCodigo[trim((string) $c['codigo'])] = $c;
            $porDigitos[self::digitos((string) $c['codigo'])][] = $c;
        }

        $cuentas = $errores = $avisos = $grupos = $sumadas = [];
        foreach ($datos as $i => $fila) {
            $n = $i + 2;
            $codigo = rtrim(trim((string) $fila[0]), '.');
            $valores = [];
            foreach ([2, 3, 4, 5] as $k) {
                $v = CargaBalancesRules::centavos($fila[$k]);
                if ($v === null) {
                    $errores[] = "Fila {$n}: «{$fila[$k]}» en " . self::ENCABEZADOS[$k] . ' no es un número.';
                    $v = 0;
                }
                $valores[$k] = $v;
            }
            if (!array_filter($valores)) {
                continue; // cuenta sin saldos
            }
            if ($codigo === '') {
                $errores[] = "Fila {$n}: tiene valores pero no tiene el código de la cuenta.";
                continue;
            }
            $c = $porCodigo[$codigo] ?? null;
            $dig = self::digitos($codigo);
            if ($c === null && $dig !== '' && count($porDigitos[$dig] ?? []) === 1) {
                $c = $porDigitos[$dig][0];
            }
            if ($c === null) {
                if ($this->plan->findByCodigo($codigo, $idEmpresa)) {
                    $grupos[] = $codigo;
                } else {
                    $errores[] = "Fila {$n}: la cuenta «{$codigo}» no existe en el Plan de Cuentas.";
                }
                continue;
            }
            $id = (int) $c['id'];
            if (isset($cuentas[$id])) {
                $sumadas[$c['codigo']] = true;
            }
            $cuentas[$id] ??= ['id' => $id, 'codigo' => (string) $c['codigo'], 'nombre' => (string) $c['nombre'], 'inicial' => 0, 'final' => 0];
            $cuentas[$id]['inicial'] += $valores[2] - $valores[3];
            $cuentas[$id]['final'] += $valores[4] - $valores[5];
        }
        if ($grupos) {
            $avisos[] = 'No se toman las cuentas de grupo (solo las de último nivel): ' . self::lista($grupos) . '.';
        }
        if ($sumadas) {
            $avisos[] = 'Cuentas repetidas en el archivo, se sumaron sus filas: ' . self::lista(array_map('strval', array_keys($sumadas))) . '.';
        }
        if (!$cuentas && !$errores) {
            $errores[] = 'El archivo no tiene ninguna cuenta con saldo.';
        }
        uasort($cuentas, static fn (array $a, array $b): int => strcmp($a['codigo'], $b['codigo']));
        return ['cuentas' => $cuentas, 'errores' => $errores, 'avisos' => $avisos];
    }

    private function analizar(array $leido, string $corte, bool $conApertura, int $idEmpresa): array
    {
        $anio = substr($corte, 0, 4);
        $inicio = $anio . '-01-01';
        $f = static fn (string $ymd): string => date('d-m-Y', (int) strtotime($ymd));
        $ev = $leido['cuentas']
            ? $this->rules->evaluar($leido['cuentas'], $conApertura)
            : ['errores' => [], 'avisos' => [], 'totales' => null, 'utilidad' => 0];
        $errores = array_merge($leido['errores'], $ev['errores']);
        $avisos = array_merge($leido['avisos'], $ev['avisos']);

        $asientos = [];
        if ($conApertura) {
            $asientos[] = ['tipo' => 'apertura', 'fecha' => $inicio, 'concepto' => 'Saldos iniciales al ' . $f($inicio)];
        }
        $asientos[] = ['tipo' => 'diario', 'fecha' => $corte, 'concepto' => 'Movimiento acumulado del sistema anterior hasta el ' . $f($corte)];

        foreach ($asientos as $a) {
            try {
                $this->periodos->validarFechaPermitida($a['fecha'], $idEmpresa, 'La fecha ' . $f($a['fecha']) . ' está en un período contable cerrado.');
            } catch (\PDOException $e) {
                throw $e;
            } catch (\Exception $e) {
                $errores[] = $e->getMessage();
            }
        }

        // Lo que ya hay en el año y podría duplicarse.
        $ref = static fn (array $x): string => $x['numero_comprobante'] . ' del ' . $f(substr((string) $x['fecha_asiento'], 0, 10));
        $previos = $this->repo->getPreviosCargaBalances($idEmpresa, $inicio, $anio . '-12-31');
        $aperturas = array_filter($previos, static fn (array $x): bool => (bool) $x['es_apertura']);
        $saldos = array_filter($previos, static fn (array $x): bool => !$x['es_apertura']);
        if ($aperturas && $conApertura) {
            $errores[] = 'Ya hay un asiento de apertura en ' . $anio . ': ' . self::lista(array_map($ref, $aperturas))
                . '. Anúlelo o, si es correcto, desmarque «Crear el asiento de apertura».';
        }
        if ($saldos) {
            $avisos[] = 'Estos asientos de ' . $anio . ' solo tienen cuentas de balance y parecen saldos iniciales: '
                . self::lista(array_map($ref, $saldos)) . '. Si lo son, anúlelos: duplicarían lo que va a cargar.';
        }
        $n = $this->repo->contarAsientosRango($idEmpresa, $inicio, $corte);
        if ($n > 0) {
            $avisos[] = "Ya hay {$n} asiento(s) entre el " . $f($inicio) . ' y el ' . $f($corte)
                . '. Si registran operaciones que también están en el saldo final, se contarán dos veces.';
        }
        if ((string) ((new \App\models\Empresa())->getPorId($idEmpresa)['tipo_ambiente'] ?? '') !== '2') {
            $avisos[] = 'La empresa está en ambiente de pruebas: estos asientos no saldrán en los estados financieros.';
        }

        return [
            'errores'  => $errores,
            'avisos'   => $avisos,
            'asientos' => $asientos,
            'totales'  => $ev['totales'],
            'utilidad' => $ev['utilidad'],
            'cuentas'  => array_values(array_map(static fn (array $c): array => [
                'codigo' => $c['codigo'], 'nombre' => $c['nombre'], 'inicial' => $c['inicial'], 'final' => $c['final'],
                'movimiento' => $c['final'] - $c['inicial'],
            ], $leido['cuentas'])),
        ];
    }

    private static function digitos(string $codigo): string
    {
        return preg_replace('/\D+/', '', $codigo) ?? '';
    }

    /** Hasta 8 elementos separados por coma. */
    private static function lista(array $x): string
    {
        $x = array_values($x);
        return implode(', ', array_slice($x, 0, 8)) . (count($x) > 8 ? ' y ' . (count($x) - 8) . ' más' : '');
    }
}
