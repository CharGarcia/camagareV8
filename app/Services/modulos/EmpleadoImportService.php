<?php

declare(strict_types=1);

namespace App\Services\modulos;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PDO;
use Exception;

/**
 * Plantilla de Excel de empleados y lectura de sus filas. La carga en sí (revisar,
 * comparar y guardar) es CargaEmpleadosService, la misma desde el módulo Carga de
 * Empleados y desde «Importar» en Empleados; cada fila se guarda con EmpleadoService.
 *
 * Columnas (orden): TIPO_ID, IDENTIFICACION, NOMBRES_APELLIDOS, EMAIL, TELEFONO,
 * DIRECCION, FECHA_NACIMIENTO, SEXO, CARGO, DEPARTAMENTO, SUELDO_BASE,
 * VALOR_SEMANAL, VALOR_QUINCENA, REGION, APORTA_IESS, FONDOS_RESERVA,
 * DECIMO_TERCERO, DECIMO_CUARTO, BANCO, TIPO_CUENTA, NUMERO_CUENTA, FECHA_INGRESO,
 * CARGAS_FAMILIARES, PARTICIPA_UTILIDADES y PORCENTAJE_DISCAPACIDAD (las tres opcionales;
 * las plantillas antiguas sin estas columnas siguen valiendo).
 */
class EmpleadoImportService
{
    private EmpleadoService $svc;
    private PDO $db;
    private array $iess;

    public function __construct(EmpleadoService $svc, PDO $db)
    {
        $this->svc = $svc;
        $this->db = $db;
        $this->iess = $svc->getIessDefaults();
    }

    /**
     * Orden INTERNO de las columnas: el que entiende mapearFila() (índice => título).
     * No cambiarlo: el archivo se lee por el título de cada columna y se pasa a este
     * orden (CargaEmpleadosService::plantillaPorTitulo), así sirven las plantillas
     * descargadas con cualquier orden.
     */
    public const COLUMNAS = [
        'TIPO_ID', 'IDENTIFICACION', 'NOMBRES_APELLIDOS', 'EMAIL', 'TELEFONO', 'DIRECCION',
        'FECHA_NACIMIENTO', 'SEXO', 'CARGO', 'DEPARTAMENTO', 'SUELDO_BASE', 'VALOR_SEMANAL',
        'VALOR_QUINCENA', 'REGION', 'APORTA_IESS', 'FONDOS_RESERVA', 'DECIMO_TERCERO',
        'DECIMO_CUARTO', 'BANCO', 'TIPO_CUENTA', 'NUMERO_CUENTA', 'FECHA_INGRESO',
        'CARGAS_FAMILIARES', 'PARTICIPA_UTILIDADES', 'PORCENTAJE_DISCAPACIDAD',
    ];

    /** Orden en que se DESCARGA la plantilla: fecha de ingreso y región junto al nombre. */
    private const ORDEN_PLANTILLA = [
        'TIPO_ID', 'IDENTIFICACION', 'NOMBRES_APELLIDOS', 'FECHA_INGRESO', 'REGION',
        'EMAIL', 'TELEFONO', 'DIRECCION', 'FECHA_NACIMIENTO', 'SEXO', 'CARGO', 'DEPARTAMENTO',
        'SUELDO_BASE', 'VALOR_SEMANAL', 'VALOR_QUINCENA', 'APORTA_IESS', 'FONDOS_RESERVA',
        'DECIMO_TERCERO', 'DECIMO_CUARTO', 'BANCO', 'TIPO_CUENTA', 'NUMERO_CUENTA',
        'CARGAS_FAMILIARES', 'PARTICIPA_UTILIDADES', 'PORCENTAJE_DISCAPACIDAD',
    ];

    /**
     * Plantilla de Excel de empleados (hoja Empleados + hoja Referencia). La descargan
     * el módulo Empleados y Carga de Empleados.
     */
    public static function plantilla(): Spreadsheet
    {
        $ss = new Spreadsheet();
        $hoja = $ss->getActiveSheet();
        $hoja->setTitle('Empleados');
        $ejemplo = [
            'TIPO_ID' => 'cedula', 'IDENTIFICACION' => '1717136574', 'NOMBRES_APELLIDOS' => 'JUAN PEREZ',
            'FECHA_INGRESO' => '2020-03-01', 'REGION' => 'costa', 'EMAIL' => 'juan@correo.com',
            'TELEFONO' => '0999999999', 'DIRECCION' => 'Av. Siempre Viva', 'FECHA_NACIMIENTO' => '1990-05-20',
            'SEXO' => 'M', 'CARGO' => 'VENDEDOR', 'DEPARTAMENTO' => 'VENTAS', 'SUELDO_BASE' => 460,
            'VALOR_SEMANAL' => 0, 'VALOR_QUINCENA' => 0, 'APORTA_IESS' => 'si', 'FONDOS_RESERVA' => 'no_se_paga',
            'DECIMO_TERCERO' => 'acumula', 'DECIMO_CUARTO' => 'acumula', 'BANCO' => 'PICHINCHA',
            'TIPO_CUENTA' => 'ahorros', 'NUMERO_CUENTA' => '2200123456', 'CARGAS_FAMILIARES' => 0,
            'PARTICIPA_UTILIDADES' => 'si', 'PORCENTAJE_DISCAPACIDAD' => 0,
        ];
        $hoja->fromArray(self::ORDEN_PLANTILLA, null, 'A1');
        $hoja->getStyle('A1:Y1')->getFont()->setBold(true);
        $hoja->fromArray([array_map(static fn($t) => $ejemplo[$t], self::ORDEN_PLANTILLA)], null, 'A2');
        foreach (range('A', 'Y') as $col) $hoja->getColumnDimension($col)->setAutoSize(true);

        // Hoja de referencia con valores válidos
        $ref = $ss->createSheet();
        $ref->setTitle('Referencia');
        $ref->fromArray([
            ['CAMPO', 'VALORES VÁLIDOS'],
            ['TIPO_ID', 'cedula, pasaporte'],
            ['SEXO', 'M, F, O'],
            ['REGION', 'costa, sierra, oriente, insular'],
            ['APORTA_IESS', 'si, no'],
            ['FONDOS_RESERVA', 'rol, planilla, no_se_paga'],
            ['DECIMO_TERCERO', 'mensualiza, acumula, no_recibe'],
            ['DECIMO_CUARTO', 'mensualiza, acumula, no_recibe'],
            ['TIPO_CUENTA', 'ahorros, corriente, virtual'],
            ['BANCO', 'Nombre exacto del banco (ver módulo Bancos)'],
            ['FECHA_NACIMIENTO', 'Formato AAAA-MM-DD'],
            ['FECHA_INGRESO', 'Formato AAAA-MM-DD (crea el periodo laboral)'],
            ['CARGAS_FAMILIARES', 'Número entero (0 si no tiene). Opcional'],
            ['PARTICIPA_UTILIDADES', 'si, no (vacío = si). No = fuera del reparto del 15% (p. ej. el dueño). Opcional'],
            ['PORCENTAJE_DISCAPACIDAD', 'Número de 0 a 100 según el carné (0 = sin discapacidad). Opcional'],
        ], null, 'A1');
        $ref->getStyle('A1:B1')->getFont()->setBold(true);
        $ref->getColumnDimension('A')->setAutoSize(true);
        $ref->getColumnDimension('B')->setAutoSize(true);

        // REGION y FECHA_INGRESO van una por empleado: se resaltan para que
        // no pasen desapercibidas entre las demás columnas.
        $celdaDe = static fn(string $t) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(array_search($t, self::ORDEN_PLANTILLA, true) + 1) . '1';
        foreach ([$celdaDe('REGION') => 'Región del empleado: costa, sierra, oriente o insular. Define las fechas del décimo cuarto.',
                  $celdaDe('FECHA_INGRESO') => 'Fecha de ingreso del empleado (AAAA-MM-DD o DD/MM/AAAA). Crea su periodo laboral; vacía = sin periodo, no entra en roles ni décimos.'] as $celda => $nota) {
            $hoja->getStyle($celda)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFFFE699');
            $hoja->getComment($celda)->getText()->createText($nota);
        }
        // El archivo se abre en la hoja de datos, no en la de referencia.
        $ss->setActiveSheetIndex(0);


        return $ss;
    }

    /** Fila en el orden de COLUMNAS → datos para EmpleadoService::crear (lo usa Carga de Empleados). */
    public function mapearFila(array $f, int $idEmpresa, int $idUsuario): array
    {
        $tipoId = strtolower(trim((string) ($f[0] ?? '')));
        $tipoId = in_array($tipoId, ['pasaporte', 'pasapote'], true) ? 'pasaporte' : 'cedula';

        $sexo = strtoupper(trim((string) ($f[7] ?? '')));
        if (!in_array($sexo, ['M', 'F', 'O'], true)) $sexo = 'M';

        $region = strtolower(trim((string) ($f[13] ?? '')));
        if (!in_array($region, ['costa', 'sierra', 'oriente', 'insular'], true)) $region = 'costa';

        $aportaIess = strtolower(trim((string) ($f[14] ?? 'si')));
        $aportaIess = in_array($aportaIess, ['no', 'n', 'false', '0'], true) ? 'no' : 'si';

        $fondos = strtolower(trim((string) ($f[15] ?? '')));
        if (!in_array($fondos, ['rol', 'planilla', 'no_se_paga'], true)) $fondos = 'no_se_paga';

        $dt = strtolower(trim((string) ($f[16] ?? '')));
        $dt = in_array($dt, ['mensualiza', 'no_recibe'], true) ? $dt : 'acumula';
        $dc = strtolower(trim((string) ($f[17] ?? '')));
        $dc = in_array($dc, ['mensualiza', 'no_recibe'], true) ? $dc : 'acumula';

        $tipoCuenta = strtolower(trim((string) ($f[19] ?? '')));
        if (!in_array($tipoCuenta, ['ahorros', 'corriente', 'virtual'], true)) $tipoCuenta = '';

        // Fecha de ingreso → crea el periodo laboral (tabla empleado_periodos).
        $fechaIngreso = $this->normalizarFecha($f[21] ?? '');
        $periodos = $fechaIngreso !== '' ? [['fecha_ingreso' => $fechaIngreso, 'fecha_salida' => null, 'motivo_salida' => null]] : [];

        return [
            'id_empresa'            => $idEmpresa,
            'id_usuario'            => $idUsuario,
            'tipo_id'               => $tipoId,
            'identificacion'        => trim((string) ($f[1] ?? '')),
            'nombres_apellidos'     => trim((string) ($f[2] ?? '')),
            'email'                 => trim((string) ($f[3] ?? '')),
            'telefono'              => trim((string) ($f[4] ?? '')),
            'direccion'             => trim((string) ($f[5] ?? '')),
            'fecha_nacimiento'      => $this->normalizarFecha($f[6] ?? ''),
            'sexo'                  => $sexo,
            'cargo'                 => trim((string) ($f[8] ?? '')),
            'departamento'          => trim((string) ($f[9] ?? '')),
            'sueldo_base'           => (float) ($f[10] ?? 0),
            'valor_semanal'         => (float) ($f[11] ?? 0),
            'valor_quincena'        => (float) ($f[12] ?? 0),
            'region'                => $region,
            'aporta_iess'           => $aportaIess,
            'fondos_reserva'        => $fondos,
            'decimo_tercero'        => $dt,
            'decimo_cuarto'         => $dc,
            'aporte_personal'       => (float) ($this->iess['aporte_personal'] ?? 9.45),
            'aporte_patronal'       => (float) ($this->iess['aporte_patronal'] ?? 11.15),
            'id_banco_ecuador'      => $this->resolverBanco($f[18] ?? ''),
            'tipo_cuenta'           => $tipoCuenta,
            'numero_cuenta'         => trim((string) ($f[20] ?? '')),
            'cargas_familiares'     => max(0, (int) trim((string) ($f[22] ?? 0))),
            'estado'                => 'activo',
            'periodos'              => $periodos,
        ] + $this->opcionalesUtilidadesDiscapacidad($f);
    }

    /**
     * Columnas opcionales del final de la plantilla: PARTICIPA_UTILIDADES (si/no, vacío = si)
     * y PORCENTAJE_DISCAPACIDAD (0-100; mayor a 0 marca la discapacidad). Solo se envían
     * si la columna trae algo, para no alterar a quien usa la plantilla antigua.
     */
    private function opcionalesUtilidadesDiscapacidad(array $f): array
    {
        $out = [];
        $part = strtolower(trim((string) ($f[23] ?? '')));
        if ($part !== '') {
            $out['participa_utilidades'] = in_array($part, ['no', 'n', 'false', '0'], true) ? 'no' : 'si';
        }
        $pct = trim((string) ($f[24] ?? ''));
        if ($pct !== '') {
            $p = max(0, min(100, (int) $pct));
            $out['discapacidad'] = $p > 0 ? 'si' : 'no';
            $out['porcentaje_discapacidad'] = $p;
        }
        return $out;
    }

    private function resolverBanco($nombre): ?int
    {
        $nombre = trim((string) $nombre);
        if ($nombre === '') return null;
        $st = $this->db->prepare("SELECT id FROM bancos_ecuador WHERE UPPER(TRIM(nombre_banco)) = UPPER(TRIM(?)) LIMIT 1");
        $st->execute([$nombre]);
        $id = $st->fetchColumn();
        if (!$id) {
            $st2 = $this->db->prepare("SELECT id FROM bancos_ecuador WHERE UPPER(nombre_banco) LIKE UPPER(?) ORDER BY id LIMIT 1");
            $st2->execute(['%' . $nombre . '%']);
            $id = $st2->fetchColumn();
        }
        if (!$id) throw new Exception("Banco no reconocido: '{$nombre}'.");
        return (int) $id;
    }

    public static function normalizarFecha($valor): string
    {
        if (is_numeric($valor) && $valor > 30000) {
            try { return ExcelDate::excelToDateTimeObject((float) $valor)->format('Y-m-d'); } catch (\Throwable $e) {}
        }
        $s = trim((string) $valor);
        if ($s === '') return '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $s)) return substr($s, 0, 10);
        // dd/mm/aaaa o dd-mm-aaaa: una fecha imposible (31/02) queda vacía, no se corre al mes siguiente.
        if (preg_match('/^(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})$/', $s, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : '';
        }
        $ts = strtotime(str_replace('/', '-', $s));
        return $ts ? date('Y-m-d', $ts) : '';
    }
}
