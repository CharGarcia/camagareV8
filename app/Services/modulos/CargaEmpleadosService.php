<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\CargaEmpleadosRepository;
use App\Rules\modulos\CargaEmpleadosRules;
use App\Services\LogSistemaService;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Carga de Empleados: lee un archivo, lo compara con los empleados de la empresa
 * y aplica lo que el usuario confirme.
 *
 * Formatos aceptados (se reconocen por los encabezados, no por el nombre):
 *   - «iess»:      la consulta «ConsultaRolEmpleados» del portal del IESS, tal cual
 *                  se descarga (.xls). Columnas: N°, Nombre, Cédula, Actividad,
 *                  Actividad Sectorial, Relación de Trabajo, % Aportación, Sueldo…
 *   - «plantilla»: la plantilla de Excel del módulo Empleados (EmpleadoImportService).
 *
 * Cada fila termina en una acción:
 *   nuevo       la cédula no existe → se crea (EmpleadoService::crear).
 *   actualizar  existe y hay diferencias → se actualizan SOLO esos campos.
 *   igual       existe y no hay nada que cambiar.
 *   error       no se puede procesar (se explica el motivo).
 *
 * Nada se escribe al validar. Al aplicar se revalida el archivo desde cero y solo
 * se procesan las cédulas que el usuario marcó.
 */
class CargaEmpleadosService
{
    public const FORMATO_IESS      = 'iess';
    public const FORMATO_PLANTILLA = 'plantilla';

    /** Rótulos de los campos que se comparan (y se muestran en las diferencias). */
    public const ROTULOS = [
        'nombres_apellidos'       => 'Nombres',
        'email'                   => 'Correo',
        'telefono'                => 'Teléfono',
        'direccion'               => 'Dirección',
        'fecha_nacimiento'        => 'Fecha nacimiento',
        'sexo'                    => 'Sexo',
        'cargo'                   => 'Cargo',
        'departamento'            => 'Departamento',
        'codigo_sectorial_iess'   => 'Cód. sectorial IESS',
        'relacion_trabajo_iess'   => 'Relación de trabajo IESS',
        'sueldo_base'             => 'Sueldo',
        'valor_semanal'           => 'V. semanal',
        'valor_quincena'          => 'V. quincena',
        'region'                  => 'Región',
        'aporta_iess'             => 'Aporta IESS',
        'fondos_reserva'          => 'Fondos de reserva',
        'decimo_tercero'          => 'Décimo tercero',
        'decimo_cuarto'           => 'Décimo cuarto',
        'id_banco_ecuador'        => 'Banco',
        'tipo_cuenta'             => 'Tipo de cuenta',
        'numero_cuenta'           => 'Número de cuenta',
        'cargas_familiares'       => 'Cargas familiares',
        'participa_utilidades'    => 'Participa en utilidades',
        'porcentaje_discapacidad' => '% discapacidad',
    ];

    /** Campos numéricos (se comparan con tolerancia de medio centavo). */
    private const NUMERICOS = ['sueldo_base', 'valor_semanal', 'valor_quincena'];

    /**
     * Plantilla: índice de columna → campo. Solo se comparan las celdas con valor,
     * así una celda vacía nunca borra un dato que ya está en la ficha.
     */
    private const PLANTILLA_CAMPOS = [
        2 => 'nombres_apellidos', 3 => 'email', 4 => 'telefono', 5 => 'direccion',
        6 => 'fecha_nacimiento', 7 => 'sexo', 8 => 'cargo', 9 => 'departamento',
        10 => 'sueldo_base', 11 => 'valor_semanal', 12 => 'valor_quincena', 13 => 'region',
        14 => 'aporta_iess', 15 => 'fondos_reserva', 16 => 'decimo_tercero', 17 => 'decimo_cuarto',
        18 => 'id_banco_ecuador', 19 => 'tipo_cuenta', 20 => 'numero_cuenta',
        22 => 'cargas_familiares', 23 => 'participa_utilidades', 24 => 'porcentaje_discapacidad',
    ];

    /**
     * Plantilla del Importador general (Configuración → Importador desde Excel,
     * entidad Empleados): columna de ese archivo → columna de la plantilla de
     * Empleados. Se convierte y sigue el mismo camino que la plantilla.
     */
    private const IMPORTADOR_A_PLANTILLA = [
        0 => 0, 1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5, 6 => 8, 7 => 10, 8 => 22,
        9 => 13,  // REGION
        10 => 21, // FECHA_INGRESO
    ];

    /** Fila de ejemplo que trae la plantilla: si quedó, no se crea. */
    private const EJEMPLO_PLANTILLA = '1717136574';
    private const EJEMPLO_NOMBRE    = 'JUAN PEREZ';

    private CargaEmpleadosRepository $repo;
    private CargaEmpleadosRules $rules;
    private EmpleadoService $empleados;
    private EmpleadoImportService $importador;
    private LogSistemaService $log;

    /** Instancia con sus dependencias reales (controladores e Importador general). */
    public static function crear(): self
    {
        $log       = new LogSistemaService();
        $empleados = new EmpleadoService(new \App\repositories\modulos\EmpleadoRepository(), new \App\Rules\modulos\EmpleadoRules(), $log);

        return new self(
            new CargaEmpleadosRepository(),
            new CargaEmpleadosRules(),
            $empleados,
            new EmpleadoImportService($empleados, \App\core\Database::getConnection()),
            $log
        );
    }

    public function __construct(
        CargaEmpleadosRepository $repo,
        CargaEmpleadosRules $rules,
        EmpleadoService $empleados,
        EmpleadoImportService $importador,
        LogSistemaService $log
    ) {
        $this->repo       = $repo;
        $this->rules      = $rules;
        $this->empleados  = $empleados;
        $this->importador = $importador;
        $this->log        = $log;
    }

    /** Cupo de empleados activos de la empresa (null = sin límite). */
    public function getCupo(int $idEmpresa): ?array
    {
        return $this->empleados->getCupo($idEmpresa);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Validación (no escribe)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * La fecha de ingreso y la región salen del archivo: columnas FECHA_INGRESO y
     * REGION de la plantilla, o FECHA INGRESO y REGION agregadas al archivo del IESS.
     *
     * @param array $contexto puede_crear, puede_actualizar, id_usuario_filtro
     */
    public function validar(string $ruta, int $idEmpresa, int $idUsuario, array $contexto): array
    {
        $informe = [
            'formato'          => null,
            'errores_globales' => [],
            'filas'            => [],
            'no_en_archivo'    => [],
            'resumen'          => ['nuevo' => 0, 'actualizar' => 0, 'igual' => 0, 'error' => 0],
        ];

        try {
            $hoja = $this->leerHoja($ruta);
        } catch (\Throwable $e) {
            $informe['errores_globales'][] = 'No se pudo leer el archivo: ' . $e->getMessage();
            return $informe;
        }

        $deteccion = $this->detectarFormato($hoja);
        if ($deteccion === null) {
            $informe['errores_globales'][] = 'No se reconoce el archivo. Suba la consulta «Rol de empleados» '
                . 'descargada del portal del IESS (sin modificarla) o la plantilla de Excel del módulo Empleados.';
            return $informe;
        }
        [$formato, $filaEncabezado, $columnas] = $deteccion;
        $informe['formato'] = $formato;
        if (!empty($columnas['__importador'])) {
            $hoja = self::importadorAPlantilla($hoja, $filaEncabezado);
        } elseif ($formato === self::FORMATO_PLANTILLA) {
            $hoja = self::plantillaPorTitulo($hoja, $filaEncabezado, $columnas);
        }

        $existentes   = $this->repo->getEmpleadosPorIdentificacion($idEmpresa, $contexto['id_usuario_filtro'] ?? null);
        $conRelacion  = $this->repo->tieneRelacionTrabajo();
        $iess         = $this->empleados->getIessDefaults();
        $vistas       = [];

        $filas = $formato === self::FORMATO_IESS
            ? $this->filasIess($hoja, $filaEncabezado, $columnas, $idEmpresa, $idUsuario, $iess, $conRelacion)
            : $this->filasPlantilla($hoja, $filaEncabezado, $idEmpresa, $idUsuario);

        foreach ($filas as $f) {
            $ced = $f['identificacion'];
            $esEjemplo = $formato === self::FORMATO_PLANTILLA
                && $ced === self::EJEMPLO_PLANTILLA && $f['nombre'] === self::EJEMPLO_NOMBRE;

            if ($esEjemplo) {
                // Si quedó la fila de ejemplo, no se crea ni se aplica sobre quien tenga esa
                // cédula, ni cuenta como repetida frente a una fila real.
                $f['error'] = 'Es la fila de ejemplo de la plantilla: bórrela o reemplácela por un empleado real.';
            } else {
                if ($f['error'] === '' && isset($vistas[$ced])) {
                    $f['error'] = "La identificación está repetida en el archivo (fila {$vistas[$ced]}).";
                }
                if ($ced !== '') {
                    $vistas[$ced] = $vistas[$ced] ?? $f['fila'];
                }
            }

            if ($f['error'] === '') {
                $actual = $existentes[$ced] ?? null;
                if ($actual === null) {
                    $this->resolverNuevo($f, $ced, $idEmpresa, $contexto);
                } else {
                    $this->resolverExistente($f, $actual, $contexto, $conRelacion);
                }
            }

            if ($f['error'] !== '') {
                $f['accion'] = 'error';
            }
            $informe['resumen'][$f['accion']]++;
            $informe['filas'][] = $f;
        }

        // Activos en el sistema que el IESS no reporta (posible salida sin registrar).
        if ($formato === self::FORMATO_IESS) {
            foreach ($existentes as $ced => $e) {
                if (!isset($vistas[$ced]) && ($e['estado'] ?? '') === 'activo') {
                    $informe['no_en_archivo'][] = [
                        'identificacion' => $ced,
                        'nombre'         => $e['nombres_apellidos'],
                        'cargo'          => $e['cargo'] ?? '',
                    ];
                }
            }
        }

        return $informe;
    }

    /** Fila sin empleado en el sistema: se creará. */
    private function resolverNuevo(array &$f, string $ced, int $idEmpresa, array $contexto): void
    {
        if ($this->repo->existeIdentificacion($ced, $idEmpresa)) {
            // Existe pero el usuario no lo ve (registros propios, §6).
            $f['error'] = 'Ya existe en la empresa un empleado con esta identificación registrado por otro usuario.';
            return;
        }
        if (empty($contexto['puede_crear'])) {
            $f['error'] = 'No tiene permiso para crear empleados.';
            return;
        }
        try {
            $this->rules->validarNuevo($f['nuevo']);
        } catch (\Throwable $e) {
            $f['error'] = $e->getMessage();
            return;
        }
        $f['accion'] = 'nuevo';
        $f['fecha_ingreso'] = (string) ($f['nuevo']['periodos'][0]['fecha_ingreso'] ?? '');
        $f['region'] = (string) ($f['nuevo']['region'] ?? 'costa');
    }

    /** Fila con empleado en el sistema: se comparan solo los campos que trae el archivo. */
    private function resolverExistente(array &$f, array $actual, array $contexto, bool $conRelacion): void
    {
        $f['id_empleado'] = (int) $actual['id'];
        $antes = $this->datosActuales($actual, $conRelacion);

        foreach ($f['valores'] as $campo => $nuevo) {
            if ($campo === 'relacion_trabajo_iess' && !$conRelacion) {
                continue;
            }
            $viejo = $antes[$campo] ?? null;
            if ($this->iguales($campo, $viejo, $nuevo)) {
                continue;
            }
            $f['cambios'][$campo] = [
                'campo'   => self::ROTULOS[$campo] ?? $campo,
                'antes'   => $this->mostrar($campo, $viejo),
                'despues' => $this->mostrar($campo, $nuevo),
            ];
        }

        if (($actual['estado'] ?? '') !== 'activo') {
            $salida = $actual['ultima_salida'] ? ' (salida ' . date('d-m-Y', strtotime($actual['ultima_salida'])) . ')' : '';
            $f['avisos'][] = "En el sistema está INACTIVO{$salida}. Si volvió a trabajar, regístrele un periodo nuevo en la ficha.";
        }

        if (empty($actual['ultimo_ingreso']) && ($actual['estado'] ?? '') === 'activo' && !empty($contexto['puede_actualizar'])) {
            $f['sin_periodo'] = true;
            // Si el archivo trae la fecha (columna FECHA_INGRESO / FECHA INGRESO), se propone.
            $f['fecha_ingreso'] = (string) ($f['nuevo']['periodos'][0]['fecha_ingreso'] ?? '');
            $f['avisos'][] = 'No tiene fecha de ingreso en el sistema: escríbala para registrar su periodo laboral.';
        }

        if (!$f['cambios']) {
            $f['accion'] = 'igual';
            return;
        }
        if (empty($contexto['puede_actualizar'])) {
            $f['error'] = 'Tiene diferencias, pero no tiene permiso para modificar empleados.';
            return;
        }
        $f['accion'] = 'actualizar';
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Aplicación
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Crea/actualiza las cédulas marcadas. Cada empleado va en su propia transacción
     * (la de EmpleadoService): un error en uno no revierte a los demás y se informa.
     *
     * @param string[] $seleccion identificaciones marcadas por el usuario
     * @param array<string,string> $fechas fecha de ingreso (Y-m-d o '') por identificación, escrita en la revisión
     * @param array<string,string> $regiones región de cada empleado NUEVO por identificación, elegida en la revisión
     */
    public function aplicar(array $informe, array $seleccion, array $fechas, array $regiones, int $idEmpresa, int $idUsuario): array
    {
        $marcadas = array_flip(array_map('strval', $seleccion));
        $res = ['creados' => 0, 'actualizados' => 0, 'omitidos' => 0, 'sin_fecha' => 0, 'errores' => [], 'roles_regenerados' => []];
        $conRelacion = $this->repo->tieneRelacionTrabajo();
        // Una sola lectura: cada fila toca un empleado distinto (la cédula no se repite).
        $existentes  = $this->repo->getEmpleadosPorIdentificacion($idEmpresa);

        foreach ($informe['filas'] as $f) {
            $ced = $f['identificacion'];
            // «Sin cambios» solo se procesa si le falta el periodo y se le escribió la fecha.
            $soloFecha = $f['accion'] === 'igual' && $f['sin_periodo'];
            if (!in_array($f['accion'], ['nuevo', 'actualizar'], true) && !$soloFecha) {
                continue;
            }
            if (!isset($marcadas[$ced])) {
                $res['omitidos']++;
                continue;
            }

            try {
                // La fecha de la pantalla manda sobre la del archivo o la elegida para todos.
                $fecha = array_key_exists($ced, $fechas)
                    ? $this->rules->fecha((string) $fechas[$ced])
                    : $f['fecha_ingreso'];
                $periodos = $fecha !== ''
                    ? [['fecha_ingreso' => $fecha, 'fecha_salida' => null, 'motivo_salida' => null]]
                    : [];

                if ($f['accion'] === 'nuevo') {
                    $nuevo = $f['nuevo'];
                    $nuevo['periodos'] = $periodos;
                    if (array_key_exists($ced, $regiones)) {
                        $nuevo['region'] = $this->rules->regionEstricta((string) $regiones[$ced]);
                    }
                    $this->empleados->crear($nuevo);
                    $res['creados']++;
                    if (!$periodos) {
                        $res['sin_fecha']++;
                    }
                } else {
                    if ($soloFecha && !$periodos) {
                        $res['omitidos']++;
                        continue;
                    }
                    $actual = $existentes[$f['identificacion']] ?? null;
                    if (!$actual) {
                        throw new \RuntimeException('El empleado ya no existe.');
                    }
                    $data = $this->datosActuales($actual, $conRelacion);
                    foreach (array_keys($f['cambios']) as $campo) {
                        $data[$campo] = $f['valores'][$campo];
                    }
                    if (array_key_exists('porcentaje_discapacidad', $f['cambios'])) {
                        $data['discapacidad'] = ((int) $data['porcentaje_discapacidad']) > 0 ? 'si' : 'no';
                    }
                    if ($f['sin_periodo'] && $periodos) {
                        $data['periodos'] = $periodos;
                    }
                    $data['id_usuario'] = $idUsuario;
                    // El usuario ya confirmó la diferencia: si hay roles abiertos, se regeneran.
                    $data['confirmar_roles'] = true;

                    $info = $this->empleados->actualizar((int) $actual['id'], $idEmpresa, $data);
                    foreach ($info['regenerados'] ?? [] as $r) {
                        $res['roles_regenerados'][] = $f['nombre'] . ': ' . $r;
                    }
                    $res['actualizados']++;
                }
            } catch (\Throwable $e) {
                $res['errores'][] = [
                    'fila'           => $f['fila'],
                    'identificacion' => $f['identificacion'],
                    'nombre'         => $f['nombre'],
                    'error'          => $e->getMessage(),
                ];
            }
        }

        $this->log->registrar($idUsuario, $idEmpresa, 'CARGA_EMPLEADOS', 'empleados', null, null, [
            'formato'      => $informe['formato'],
            'creados'      => $res['creados'],
            'actualizados' => $res['actualizados'],
            'omitidos'     => $res['omitidos'],
            'errores'      => count($res['errores']),
        ]);

        return $res;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Lectura del archivo
    // ─────────────────────────────────────────────────────────────────────────

    /** Primera hoja como matriz de valores crudos (sin formato: los códigos largos no salen en notación científica). */
    private function leerHoja(string $ruta): array
    {
        $libro = IOFactory::load($ruta);
        $hoja  = $libro->getSheet(0)->toArray(null, true, false, false);
        $libro->disconnectWorksheets();
        return $hoja;
    }

    /**
     * Busca la fila de encabezados en las primeras 15.
     * @return array{0:string,1:int,2:array<string,int>}|null [formato, índice de fila, columnas]
     */
    private function detectarFormato(array $hoja): ?array
    {
        $limite = min(15, count($hoja));
        for ($i = 0; $i < $limite; $i++) {
            $cols = [];
            foreach ((array) $hoja[$i] as $j => $v) {
                $k = self::claveEncabezado($v);
                if ($k !== '' && !isset($cols[$k])) {
                    $cols[$k] = $j;
                }
            }
            if (isset($cols['cedula'], $cols['nombre'], $cols['sueldo'])) {
                return [self::FORMATO_IESS, $i, $cols];
            }
            if (isset($cols['identificacion'], $cols['nombresapellidos'], $cols['tipoid'])) {
                return [self::FORMATO_PLANTILLA, $i, $cols];
            }
            // Plantilla del Importador general: se pasa a la de Empleados en validar().
            if (isset($cols['identificacion'], $cols['nombresapellidos'], $cols['tipoidentificacion'])) {
                return [self::FORMATO_PLANTILLA, $i, $cols + ['__importador' => true]];
            }
        }
        return null;
    }

    /** «% Aportación» → «aportacion»; «Relación de Trabajo» → «relaciondetrabajo». */
    public static function claveEncabezado($v): string
    {
        $s = mb_strtolower(trim((string) $v));
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return preg_replace('/[^a-z0-9]/', '', $s) ?? '';
    }

    private function filasIess(array $hoja, int $enc, array $c, int $idEmpresa, int $idUsuario, array $iess, bool $conRelacion): array
    {
        $celda = static fn(array $r, string $k) => isset($c[$k]) ? ($r[$c[$k]] ?? null) : null;
        $aporteDefecto = round((float) ($iess['aporte_personal'] ?? 9.45) + (float) ($iess['aporte_patronal'] ?? 11.15), 2);
        // Columnas que el usuario agrega al archivo del IESS (el IESS no las trae).
        $colFecha  = $c['fechaingreso'] ?? $c['fechadeingreso'] ?? null;
        $colRegion = $c['region'] ?? null;
        // Sin región en la fila: la que más usan los empleados de la empresa (editable en la revisión).
        $regionEmpresa = $this->rules->region((string) ($this->repo->regionMasUsada($idEmpresa) ?? ''));

        $out = [];
        for ($i = $enc + 1, $n = count($hoja); $i < $n; $i++) {
            $r = (array) $hoja[$i];
            $textoFila = self::claveEncabezado(implode(' ', array_map('strval', $r)));
            if ($textoFila === '') {
                continue;
            }
            if (str_contains($textoFila, 'totalrol')) {
                break;
            }

            $ced    = self::identificacion($celda($r, 'cedula'));
            $nombre = self::texto($celda($r, 'nombre'), 255, true);
            $f      = $this->filaBase($i + 1, $ced, $nombre, self::FORMATO_IESS);

            if ($ced === '') {
                $f['error'] = 'La fila no tiene cédula.';
                $out[] = $f;
                continue;
            }

            $sueldo = $celda($r, 'sueldo');
            $valores = [
                'nombres_apellidos'     => $nombre,
                'cargo'                 => self::texto($celda($r, 'actividad'), 100, true),
                'codigo_sectorial_iess' => self::codigo($celda($r, 'actividadsectorial')),
                'sueldo_base'           => is_numeric($sueldo) ? round((float) $sueldo, 2) : null,
            ];
            if ($conRelacion) {
                $valores['relacion_trabajo_iess'] = self::texto($celda($r, 'relaciondetrabajo'), 100, true);
            }
            // Una celda vacía del IESS no borra lo que ya está en la ficha.
            $f['valores'] = array_filter($valores, static fn($v) => $v !== null && $v !== '');

            if ($valores['sueldo_base'] === null) {
                $f['error'] = 'El sueldo no es un número.';
            }

            $fechaIngreso = '';
            $fechaRaw = $colFecha !== null ? trim((string) ($r[$colFecha] ?? '')) : '';
            if ($fechaRaw !== '') {
                try {
                    $fechaIngreso = $this->rules->fecha(EmpleadoImportService::normalizarFecha($r[$colFecha]));
                    if ($fechaIngreso === '') {
                        throw new \RuntimeException('La fecha de ingreso no es válida.');
                    }
                } catch (\Throwable $e) {
                    $f['error'] = trim($f['error'] . ' ' . $e->getMessage() . " ({$fechaRaw})");
                }
            }
            $region = $regionEmpresa;
            $regionRaw = $colRegion !== null ? trim((string) ($r[$colRegion] ?? '')) : '';
            if ($regionRaw !== '') {
                try {
                    $region = $this->rules->regionEstricta($regionRaw);
                    $f['valores']['region'] = $region; // también se compara en los existentes
                } catch (\Throwable $e) {
                    $f['error'] = trim($f['error'] . ' ' . $e->getMessage() . " ({$regionRaw})");
                }
            }

            $pct = $celda($r, 'aportacion');
            if (is_numeric($pct) && abs((float) $pct - $aporteDefecto) > 0.005) {
                $f['avisos'][] = "El IESS reporta {$pct}% de aportación (lo normal es {$aporteDefecto}%): revise los porcentajes en la ficha.";
            }

            $f['nuevo'] = [
                'id_empresa'        => $idEmpresa,
                'id_usuario'        => $idUsuario,
                'tipo_id'           => preg_match('/^\d{10}$/', $ced) ? 'cedula' : 'pasaporte',
                'identificacion'    => $ced,
                'nombres_apellidos' => $nombre,
                'fecha_nacimiento'  => '',
                'id_banco_ecuador'  => 0,
                'sexo'              => '',
                'estado'            => 'activo',
                'region'            => $region,
                'aporta_iess'       => 'si',
                'fondos_reserva'    => 'no_se_paga',
                'decimo_tercero'    => 'acumula',
                'decimo_cuarto'     => 'acumula',
                'aporte_personal'   => (float) ($iess['aporte_personal'] ?? 9.45),
                'aporte_patronal'   => (float) ($iess['aporte_patronal'] ?? 11.15),
                'periodos'          => $fechaIngreso !== ''
                    ? [['fecha_ingreso' => $fechaIngreso, 'fecha_salida' => null, 'motivo_salida' => null]]
                    : [],
            ] + $f['valores'];

            $out[] = $f;
        }
        return $out;
    }

    private function filasPlantilla(array $hoja, int $enc, int $idEmpresa, int $idUsuario): array
    {
        $out = [];
        for ($i = $enc + 1, $n = count($hoja); $i < $n; $i++) {
            $r = array_values((array) $hoja[$i]);
            if (!array_filter($r, static fn($v) => trim((string) $v) !== '')) {
                continue;
            }
            $r[1] = self::identificacion($r[1] ?? '');
            $f = $this->filaBase($i + 1, $r[1], self::texto($r[2] ?? '', 255, true), self::FORMATO_PLANTILLA);

            if ($r[1] === '') {
                $f['error'] = 'La fila no tiene identificación.';
                $out[] = $f;
                continue;
            }

            try {
                // Mismo mapeo (y mismas normalizaciones) que el importador del módulo Empleados.
                $datos = $this->importador->mapearFila($r, $idEmpresa, $idUsuario);
            } catch (\Throwable $e) {
                $f['error'] = $e->getMessage();
                $out[] = $f;
                continue;
            }
            $datos['nombres_apellidos'] = $f['nombre'];
            $f['nuevo'] = $datos;

            foreach (self::PLANTILLA_CAMPOS as $col => $campo) {
                if (trim((string) ($r[$col] ?? '')) !== '' && array_key_exists($campo, $datos)) {
                    $f['valores'][$campo] = $datos[$campo];
                }
            }
            $out[] = $f;
        }
        return $out;
    }

    /**
     * Filas de la plantilla del Importador general → columnas de la plantilla de
     * Empleados. Conserva los índices (los números de fila del informe no cambian)
     * y vacía la fila de instrucciones que trae esa plantilla.
     */
    private static function importadorAPlantilla(array $hoja, int $enc): array
    {
        for ($i = $enc + 1, $n = count($hoja); $i < $n; $i++) {
            $r = array_values((array) $hoja[$i]);
            $nueva = array_fill(0, 25, null);
            foreach (self::IMPORTADOR_A_PLANTILLA as $desde => $hasta) {
                $nueva[$hasta] = $r[$desde] ?? null;
            }
            if (str_starts_with(trim((string) ($r[0] ?? '')), 'Llenar datos desde esta fila')) {
                $nueva = array_fill(0, 25, null);
            }
            $hoja[$i] = $nueva;
        }
        return $hoja;
    }

    /**
     * Plantilla de Empleados → orden interno (EmpleadoImportService::COLUMNAS), buscando
     * cada columna por su título. Sirve igual para la plantilla nueva (fecha y región
     * junto al nombre) y para las descargadas antes (fecha y región al final).
     */
    private static function plantillaPorTitulo(array $hoja, int $enc, array $cols): array
    {
        $posicion = [];
        foreach (EmpleadoImportService::COLUMNAS as $k => $titulo) {
            $posicion[$k] = $cols[self::claveEncabezado($titulo)] ?? null;
        }
        for ($i = $enc + 1, $n = count($hoja); $i < $n; $i++) {
            $r = (array) $hoja[$i];
            $nueva = [];
            foreach ($posicion as $k => $j) {
                $nueva[$k] = $j === null ? null : ($r[$j] ?? null);
            }
            $hoja[$i] = $nueva;
        }
        return $hoja;
    }

    private function filaBase(int $fila, string $ced, string $nombre, string $formato): array
    {
        return [
            'fila'           => $fila,
            'identificacion' => $ced,
            'nombre'         => $nombre,
            'formato'        => $formato,
            'accion'         => 'igual',
            'id_empleado'    => null,
            'valores'        => [],
            'cambios'        => [],
            'avisos'         => [],
            'error'          => '',
            'nuevo'          => [],
            // Fecha de ingreso propuesta (editable por fila en la revisión).
            'fecha_ingreso'  => '',
            // Región (décimo cuarto) propuesta para un empleado nuevo, editable por fila.
            'region'         => '',
            // Existe en el sistema pero no tiene ningún periodo laboral.
            'sin_periodo'    => false,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Normalización y comparación
    // ─────────────────────────────────────────────────────────────────────────

    /** Cédula como texto: Excel puede haberla guardado como número y perdido el 0 inicial. */
    public static function identificacion($v): string
    {
        if (is_int($v) || is_float($v)) {
            $v = sprintf('%.0f', $v);
            if (strlen($v) === 9 || strlen($v) === 12) {
                $v = '0' . $v;
            }
        }
        return preg_replace('/\s+/', '', trim((string) $v)) ?? '';
    }

    /** Código numérico largo (Actividad Sectorial) sin notación científica ni «.0». */
    public static function codigo($v): string
    {
        if (is_int($v) || is_float($v)) {
            return sprintf('%.0f', $v);
        }
        return trim((string) $v);
    }

    public static function texto($v, int $max, bool $mayusculas = false): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
        if ($mayusculas) {
            $s = mb_strtoupper($s);
        }
        return mb_substr($s, 0, $max);
    }

    /** Ficha del empleado en el formato que espera EmpleadoService::actualizar. */
    private function datosActuales(array $e, bool $conRelacion): array
    {
        $b = static fn($v, bool $def) => $v === null ? $def : in_array($v, [true, 't', 'true', 1, '1'], true);
        $d = [
            'tipo_id'               => $e['tipo_id'],
            'identificacion'        => $e['identificacion'],
            'nombres_apellidos'     => $e['nombres_apellidos'],
            'direccion'             => $e['direccion'],
            'email'                 => $e['email'],
            'telefono'              => $e['telefono'],
            'contacto_emergencia'   => $e['contacto_emergencia'],
            'cargas_familiares'     => (int) ($e['cargas_familiares'] ?? 0),
            'fecha_nacimiento'      => $e['fecha_nacimiento'] ?? '',
            'sexo'                  => trim((string) ($e['sexo'] ?? '')),
            'estado'                => $e['estado'] ?? 'activo',
            'id_banco_ecuador'      => (int) ($e['id_banco_ecuador'] ?? 0),
            'tipo_cuenta'           => $e['tipo_cuenta'] ?? '',
            'numero_cuenta'         => $e['numero_cuenta'] ?? '',
            'fondos_reserva'        => $e['fondos_reserva'] ?? 'no_se_paga',
            'aporta_iess'           => $b($e['aporta_iess'] ?? null, true) ? 'si' : 'no',
            'decimo_tercero'        => $e['decimo_tercero'] ?? 'acumula',
            'decimo_cuarto'         => $e['decimo_cuarto'] ?? 'acumula',
            'aporte_personal'       => (float) ($e['aporte_personal'] ?? 0),
            'aporte_patronal'       => (float) ($e['aporte_patronal'] ?? 0),
            'sueldo_base'           => (float) ($e['sueldo_base'] ?? 0),
            'valor_semanal'         => (float) ($e['valor_semanal'] ?? 0),
            'valor_quincena'        => (float) ($e['valor_quincena'] ?? 0),
            'region'                => $e['region'] ?? 'costa',
            'cargo'                 => $e['cargo'] ?? '',
            'lugar_trabajo'         => $e['lugar_trabajo'] ?? '',
            'horario_trabajo'       => $e['horario_trabajo'] ?? '',
            'departamento'          => $e['departamento'] ?? '',
            'codigo_sectorial_iess' => $e['codigo_sectorial_iess'] ?? '',
            'atraso_modo'           => $e['atraso_modo'] ?? '',
            'excluir_calculo_ir'    => $b($e['excluir_calculo_ir'] ?? null, false) ? 'si' : 'no',
        ];
        if (array_key_exists('participa_utilidades', $e)) {
            $d['participa_utilidades'] = $b($e['participa_utilidades'], true) ? 'si' : 'no';
        }
        if (array_key_exists('discapacidad', $e)) {
            $d['discapacidad'] = $b($e['discapacidad'], false) ? 'si' : 'no';
            $d['porcentaje_discapacidad'] = (int) ($e['porcentaje_discapacidad'] ?? 0);
        }
        if ($conRelacion) {
            $d['relacion_trabajo_iess'] = $e['relacion_trabajo_iess'] ?? '';
        }
        return $d;
    }

    private function iguales(string $campo, $a, $b): bool
    {
        if (in_array($campo, self::NUMERICOS, true)) {
            return abs((float) $a - (float) $b) < 0.005;
        }
        if (in_array($campo, ['id_banco_ecuador', 'cargas_familiares', 'porcentaje_discapacidad'], true)) {
            return (int) $a === (int) $b;
        }
        $norm = static fn($v) => mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string) $v) ?? ''));
        return $norm($a) === $norm($b);
    }

    private function mostrar(string $campo, $v): string
    {
        if ($v === null || $v === '') {
            return '—';
        }
        if (in_array($campo, self::NUMERICOS, true)) {
            return number_format((float) $v, 2, '.', '');
        }
        if ($campo === 'id_banco_ecuador') {
            return (int) $v > 0 ? $this->repo->nombreBanco((int) $v) : '—';
        }
        if ($campo === 'fecha_nacimiento') {
            $t = strtotime((string) $v);
            return $t ? date('d-m-Y', $t) : (string) $v;
        }
        return (string) $v;
    }
}
