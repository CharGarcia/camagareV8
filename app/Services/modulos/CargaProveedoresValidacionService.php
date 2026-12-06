<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\CargaProveedoresRepository;
use App\Rules\modulos\CargaProveedoresRules;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Valida un libro de Excel de carga de proveedores SIN escribir nada en la base.
 *
 * Devuelve un informe con el resumen, los errores/avisos por fila y el payload ya
 * normalizado de cada proveedor, listo para ProveedorService::crear()/actualizar().
 *
 * Cada fila termina en una de cuatro acciones:
 *   crear | actualizar | sin_cambios (idéntica a lo guardado: no se escribe) | con errores (se omite).
 */
class CargaProveedoresValidacionService
{
    private CargaProveedoresRepository $repository;
    private CargaProveedoresRules $rules;

    private ?CargaProveedoresCatalogos $catalogos = null;

    /** Proveedores vigentes de la empresa: identificación => fila[] (puede haber más de uno). */
    private array $proveedores = [];

    private bool $tieneSerieRetencion = true;

    /** Modo "Actualizar solo algunas columnas": [índice => true]. null = carga completa. */
    private ?array $parcial = null;

    /** Permisos y alcance del usuario (§6). */
    private bool $puedeCrear = true;
    private bool $puedeActualizar = true;
    private ?int $idUsuarioFiltro = null;

    public function __construct(CargaProveedoresRepository $repository, CargaProveedoresRules $rules)
    {
        $this->repository = $repository;
        $this->rules      = $rules;
    }

    /**
     * @param array|null $parcial  string[] con nombres de columnas a actualizar; null = carga completa.
     * @param array      $contexto ['puede_crear' => bool, 'puede_actualizar' => bool, 'id_usuario_filtro' => ?int]
     */
    public function validar(string $rutaArchivo, int $idEmpresa, ?array $parcial = null, array $contexto = []): array
    {
        $this->parcial         = $parcial !== null ? self::normalizarParcial($parcial) : null;
        $this->puedeCrear      = (bool) ($contexto['puede_crear'] ?? true);
        $this->puedeActualizar = (bool) ($contexto['puede_actualizar'] ?? true);
        $this->idUsuarioFiltro = $contexto['id_usuario_filtro'] ?? null;

        $informe = [
            'modo'             => $this->parcial !== null ? 'parcial' : 'completa',
            'parcial'          => $parcial,
            'ok'               => false,
            'errores_globales' => [],
            'resumen'          => [
                'total'       => 0,
                'crear'       => 0,
                'actualizar'  => 0,
                'sin_cambios' => 0,
                'bloqueados'  => 0,
                'con_aviso'   => 0,
            ],
            'filas'       => [],
            'proveedores' => [],
        ];

        if (!is_file($rutaArchivo)) {
            $informe['errores_globales'][] = 'No se encontró el archivo subido.';
            return $informe;
        }

        try {
            $libro = IOFactory::load($rutaArchivo);
        } catch (\Throwable $e) {
            $informe['errores_globales'][] = 'El archivo no es un Excel válido o está dañado.';
            return $informe;
        }

        $errores = $this->validarHojas($libro);
        if (!$errores) {
            $error = $this->validarEmpresa($libro, $idEmpresa);
            $errores = $error !== null ? [$error] : $this->validarEncabezados($libro);
        }
        if ($errores) {
            $informe['errores_globales'] = $errores;
            return $informe;
        }

        $this->precargar($idEmpresa);

        $proveedores = $this->procesarHoja($libro, $informe);
        if (!$proveedores) {
            $informe['errores_globales'][] = 'La hoja "' . CargaProveedoresEsquema::HOJA_PROVEEDORES
                . '" no tiene ninguna fila con datos.';
            return $informe;
        }

        foreach ($proveedores as $p) {
            $informe['resumen']['total']++;
            if ($p['errores']) {
                $informe['resumen']['bloqueados']++;
            } else {
                $informe['resumen'][$p['accion']]++;
            }
            if ($p['avisos']) {
                $informe['resumen']['con_aviso']++;
            }
        }

        $informe['proveedores'] = $proveedores;
        $informe['ok'] = $informe['resumen']['bloqueados'] === 0;

        return $informe;
    }

    /**
     * Convierte la elección del usuario (nombres de columna) en índices y descarta
     * lo que no esté en la lista blanca del esquema.
     *
     * @return array<int,true>
     */
    public static function normalizarParcial(array $columnas): array
    {
        $elegibles = CargaProveedoresEsquema::columnasElegibles();
        $indices = [];
        foreach ($columnas as $col) {
            $col = strtoupper(trim((string) $col));
            if (isset($elegibles[$col])) {
                $indices[CargaProveedoresEsquema::indice($col)] = true;
            }
        }
        return $indices;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Estructura del libro
    // ─────────────────────────────────────────────────────────────────────────

    /** @return string[] */
    private function validarHojas(Spreadsheet $libro): array
    {
        $esperadas = CargaProveedoresEsquema::todasLasHojas();
        $presentes = $libro->getSheetNames();

        $errores = [];
        if ($faltantes = array_diff($esperadas, $presentes)) {
            $errores[] = 'Al archivo le faltan hojas que no se deben borrar: '
                . implode(', ', $faltantes) . '. Descargue la plantilla nuevamente.';
        }
        if ($sobrantes = array_diff($presentes, $esperadas)) {
            $errores[] = 'El archivo tiene hojas que no pertenecen a la plantilla: '
                . implode(', ', $sobrantes) . '. Elimínelas o descargue la plantilla nuevamente.';
        }
        return $errores;
    }

    private function validarEmpresa(Spreadsheet $libro, int $idEmpresa): ?string
    {
        $hoja = $libro->getSheetByName(CargaProveedoresEsquema::HOJA_CONFIG);
        $idArchivo = $hoja ? trim((string) $hoja->getCell([2, 1])->getValue()) : '';
        if ($idArchivo === '') {
            return 'El archivo no indica a qué empresa pertenece. Descargue la plantilla nuevamente.';
        }
        if ((int) $idArchivo !== $idEmpresa) {
            $nombre = trim((string) $hoja->getCell([2, 2])->getValue());
            return 'Esta plantilla se generó para otra empresa'
                . ($nombre !== '' ? ' (' . $nombre . ')' : '')
                . '. Descargue la plantilla desde la empresa en la que desea cargar.';
        }
        return null;
    }

    /** @return string[] */
    private function validarEncabezados(Spreadsheet $libro): array
    {
        $hoja = $libro->getSheetByName(CargaProveedoresEsquema::HOJA_PROVEEDORES);
        $reales = [];
        foreach (array_keys(CargaProveedoresEsquema::COLUMNAS) as $i) {
            $reales[] = strtoupper(trim((string) $hoja->getCell([$i + 1, 1])->getValue()));
        }
        return $reales === CargaProveedoresEsquema::COLUMNAS
            ? []
            : ['Los encabezados de la hoja "' . CargaProveedoresEsquema::HOJA_PROVEEDORES
                . '" fueron modificados. Se esperaba: ' . implode(' | ', CargaProveedoresEsquema::COLUMNAS) . '.'];
    }

    private function precargar(int $idEmpresa): void
    {
        $this->catalogos           = new CargaProveedoresCatalogos($this->repository);
        $this->tieneSerieRetencion = $this->repository->tieneSerieRetencion();

        // Todos los proveedores vigentes (sin el filtro de registros propios): hay
        // que reconocer como "existente" también al de otro usuario, para
        // bloquearlo en vez de intentar crearlo de nuevo.
        $this->proveedores = [];
        foreach ($this->repository->getProveedores($idEmpresa) as $p) {
            $this->proveedores[trim((string) $p['identificacion'])][] = $p;
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Hoja Proveedores
    // ─────────────────────────────────────────────────────────────────────────

    private function procesarHoja(Spreadsheet $libro, array &$informe): array
    {
        $resultado = [];
        $vistos    = [];

        foreach ($this->leerFilas($libro) as $nFila => $celdas) {
            $ident       = $celdas[0];
            $coincidencias = $this->proveedores[$ident] ?? [];
            $existente   = $coincidencias[0] ?? null;
            $errores     = [];

            // Modo parcial: las columnas NO elegidas toman el valor actual del
            // proveedor; lo que traiga el archivo en ellas no se escribe.
            if ($this->parcial !== null && $existente !== null) {
                foreach (CargaProveedoresPlantillaService::valoresFila($existente, $this->catalogos) as $i => $valor) {
                    if ($i > 0 && !isset($this->parcial[$i])) {
                        $celdas[$i] = $this->texto($valor);
                    }
                }
            }

            [$datos, $invalidos, $avisos] = $this->interpretar($celdas);

            $errores = $this->rules->validarProveedor($datos, $invalidos);

            // Duplicado dentro del propio archivo.
            if ($ident !== '') {
                if (isset($vistos[$ident])) {
                    $errores[] = 'IDENTIFICACION repetida en el archivo (ya aparece en la fila ' . $vistos[$ident] . ').';
                } else {
                    $vistos[$ident] = $nFila;
                }
            }

            $accion = $existente ? 'actualizar' : 'crear';

            if ($existente === null) {
                if ($this->parcial !== null && $ident !== '') {
                    $errores[] = 'La identificación no existe. En "Actualizar solo algunas columnas" no se'
                        . ' crean proveedores; use la carga completa para darlo de alta.';
                } elseif (!$this->puedeCrear && $ident !== '') {
                    $errores[] = 'No tiene permiso para crear proveedores en este módulo.';
                }
            } else {
                if (!$invalidos && $this->firma($datos) === $this->firma($this->datosDesdeExistente($existente))) {
                    // Idéntica a lo guardado: no se escribe, así que tampoco se
                    // reclama lo que ya estaba mal registrado.
                    $accion  = 'sin_cambios';
                    $avisos  = [];
                    $errores = array_values(array_filter(
                        $errores,
                        static fn($e) => str_starts_with($e, 'IDENTIFICACION repetida')
                    ));
                } elseif (count($coincidencias) > 1) {
                    $errores[] = 'Hay ' . count($coincidencias) . ' proveedores registrados con esta identificación;'
                        . ' corríjalos desde el módulo Proveedores antes de cargarlos por Excel.';
                } elseif ($this->idUsuarioFiltro !== null && (int) $existente['created_by'] !== $this->idUsuarioFiltro) {
                    $errores[] = 'Este proveedor lo registró otro usuario y usted no tiene acceso total para modificarlo.';
                } elseif (!$this->puedeActualizar) {
                    $errores[] = 'No tiene permiso para actualizar proveedores en este módulo.';
                }
            }

            // Lo que la plantilla no trae y ProveedorRepository::update() sí
            // sobrescribe: se reenvía el valor actual para no borrarlo.
            $conservar = $existente ? [
                'unidad_tiempo'                          => $existente['unidad_tiempo'] ?: 'DIAS',
                'id_forma_pago_predeterminada'           => $existente['id_forma_pago_predeterminada'],
                'tipo_operacion_bancaria_predeterminada' => $existente['tipo_operacion_bancaria_predeterminada'],
                'monto_minimo_auto_pago'                 => $existente['monto_minimo_auto_pago'],
                'monto_maximo_auto_pago'                 => $existente['monto_maximo_auto_pago'],
                'id_egreso_concepto_predeterminado'      => $existente['id_egreso_concepto_predeterminado'],
                'latitud'                                => $existente['latitud'],
                'longitud'                               => $existente['longitud'],
                'id_punto_emision_retencion'             => $this->tieneSerieRetencion ? $existente['id_punto_emision_retencion'] : null,
            ] : [];

            $resultado[] = [
                'fila'           => $nFila,
                'identificacion' => $ident,
                'nombre'         => $datos['razon_social'],
                'accion'         => $accion,
                'id_proveedor'   => $existente ? (int) $existente['id'] : null,
                'datos'          => $datos,
                'conservar'      => $conservar,
                'errores'        => $errores,
                'avisos'         => $avisos,
            ];

            if ($errores || $avisos) {
                $informe['filas'][] = [
                    'hoja'    => CargaProveedoresEsquema::HOJA_PROVEEDORES,
                    'fila'    => $nFila,
                    'codigo'  => $ident,
                    'nombre'  => $datos['razon_social'],
                    'accion'  => $accion,
                    'errores' => $errores,
                    'avisos'  => $avisos,
                ];
            }
        }

        return $resultado;
    }

    /**
     * Traduce las celdas de una fila a los datos que espera ProveedorService.
     *
     * @return array{0:array,1:array<string,string>,2:string[]} [datos, inválidos por columna, avisos]
     */
    private function interpretar(array $c): array
    {
        $v = static fn(string $col) => $c[CargaProveedoresEsquema::indice($col)] ?? '';

        $invalidos = [];

        $ident  = $v('IDENTIFICACION');
        $tipoId = $this->aTipo($v('TIPO_IDENTIFICACION'), $ident);
        if ($ident === '') {
            $invalidos['IDENTIFICACION'] = 'IDENTIFICACION está vacía: es obligatoria.';
        }
        if ($tipoId === false) {
            $invalidos['TIPO_IDENTIFICACION'] = $v('TIPO_IDENTIFICACION') === ''
                ? 'Indique TIPO_IDENTIFICACION: no se pudo deducir de la identificación.'
                : 'TIPO_IDENTIFICACION "' . $v('TIPO_IDENTIFICACION') . '" no es válido. Use: '
                    . implode(', ', CargaProveedoresEsquema::TIPOS) . '.';
            $tipoId = '';
        }

        [$provincia, $err] = $this->catalogos->resolverProvincia($v('PROVINCIA'));
        if ($err) {
            $invalidos['PROVINCIA'] = $err;
        }
        $ciudad = null;
        if (!$err) {
            [$ciudad, $err] = $this->catalogos->resolverCiudad($provincia, $v('CIUDAD'));
            if ($err) {
                $invalidos['CIUDAD'] = $err;
            }
        }

        [$tipoEmpresa, $err] = $this->catalogos->resolverTipoEmpresa($v('TIPO_EMPRESA'));
        if ($err) {
            $invalidos['TIPO_EMPRESA'] = $err;
        }

        $plazo = $this->aEntero($v('PLAZO'), 0);
        if ($plazo === false) {
            $invalidos['PLAZO'] = 'PLAZO debe ser un número entero de días.';
            $plazo = 0;
        }

        $relacionado = $this->aSiNo($v('PARTE_RELACIONADA'));
        if ($relacionado === null) {
            $invalidos['PARTE_RELACIONADA'] = 'PARTE_RELACIONADA debe ser Si o No.';
            $relacionado = false;
        }

        $status = $this->aEstado($v('ESTADO'));
        if ($status === null) {
            $invalidos['ESTADO'] = 'ESTADO debe ser Activo o Inactivo.';
            $status = true;
        }

        [$idBanco, $err] = $this->catalogos->resolverBanco($v('BANCO'));
        if ($err) {
            $invalidos['BANCO'] = $err;
        }

        $tipoCta = $this->aTipoCuenta($v('TIPO_CUENTA'));
        if ($tipoCta === false) {
            $invalidos['TIPO_CUENTA'] = 'TIPO_CUENTA debe ser ' . implode(', ', CargaProveedoresEsquema::TIPOS_CUENTA) . '.';
            $tipoCta = null;
        }

        [$idRetRenta, $err] = $this->catalogos->resolverRetencion('RENTA', $v('RETENCION_RENTA'));
        if ($err) {
            $invalidos['RETENCION_RENTA'] = $err;
        }
        [$idRetIva, $err] = $this->catalogos->resolverRetencion('IVA', $v('RETENCION_IVA'));
        if ($err) {
            $invalidos['RETENCION_IVA'] = $err;
        }
        [$idSustento, $err] = $this->catalogos->resolverSustento($v('SUSTENTO_TRIBUTARIO'));
        if ($err) {
            $invalidos['SUSTENTO_TRIBUTARIO'] = $err;
        }

        $nulo = static fn(string $t) => $t !== '' ? $t : null;

        $datos = [
            // ProveedorService guarda razón social y nombre comercial en mayúsculas:
            // se normaliza aquí para que la comparación con lo guardado sea fiel.
            'razon_social'           => mb_strtoupper($v('RAZON_SOCIAL'), 'UTF-8'),
            'nombre_comercial'       => $nulo(mb_strtoupper($v('NOMBRE_COMERCIAL'), 'UTF-8')),
            'tipo_id_proveedor'      => $tipoId,
            'identificacion'         => $ident,
            'email'                  => $nulo($v('EMAIL')),
            'telefono'               => $nulo($v('TELEFONO')),
            'direccion'              => $nulo($v('DIRECCION')),
            'provincia'              => $provincia,
            'ciudad'                 => $ciudad,
            'tipo_empresa'           => $tipoEmpresa,
            'plazo'                  => $plazo,
            'relacionado'            => $relacionado,
            'status'                 => $status,
            'id_banco'               => $idBanco,
            'tipo_cta'               => $tipoCta,
            'numero_cta'             => $nulo($v('NUMERO_CUENTA')),
            'id_retencion_renta'     => $idRetRenta,
            'id_retencion_iva'       => $idRetIva,
            'id_sustento_tributario' => $idSustento,
        ];

        $avisos = $this->catalogos->avisosInactivos($datos);
        if (($datos['tipo_cta'] || $datos['numero_cta']) && !$datos['id_banco']) {
            $avisos[] = 'Tiene TIPO_CUENTA o NUMERO_CUENTA pero no BANCO.';
        }

        return [$datos, $invalidos, $avisos];
    }

    /** Lo guardado en la BD, en la misma forma que interpretar() (para comparar). */
    private function datosDesdeExistente(array $p): array
    {
        $entero = static fn($x) => ($x !== null && $x !== '' && (int) $x > 0) ? (int) $x : null;
        $nulo   = static fn($x) => trim((string) $x) !== '' ? (string) $x : null;

        return [
            'razon_social'           => (string) $p['razon_social'],
            'nombre_comercial'       => $nulo($p['nombre_comercial'] ?? null),
            'tipo_id_proveedor'      => trim((string) $p['tipo_id_proveedor']),
            'identificacion'         => trim((string) $p['identificacion']),
            'email'                  => $nulo($p['email'] ?? null),
            'telefono'               => $nulo($p['telefono'] ?? null),
            'direccion'              => $nulo($p['direccion'] ?? null),
            'provincia'              => $nulo($p['provincia'] ?? null),
            'ciudad'                 => $nulo($p['ciudad'] ?? null),
            'tipo_empresa'           => $entero($p['tipo_empresa'] ?? null),
            'plazo'                  => (int) ($p['plazo'] ?? 0),
            'relacionado'            => CargaProveedoresPlantillaService::esVerdadero($p['relacionado'] ?? false),
            'status'                 => CargaProveedoresPlantillaService::esVerdadero($p['status'] ?? true),
            'id_banco'               => $entero($p['id_banco'] ?? null),
            'tipo_cta'               => $entero($p['tipo_cta'] ?? null),
            'numero_cta'             => $nulo($p['numero_cta'] ?? null),
            'id_retencion_renta'     => $entero($p['id_retencion_renta'] ?? null),
            'id_retencion_iva'       => $entero($p['id_retencion_iva'] ?? null),
            'id_sustento_tributario' => $entero($p['id_sustento_tributario'] ?? null),
        ];
    }

    /** Huella comparable de un proveedor: si coincide, la fila no cambió nada. */
    private function firma(array $d): string
    {
        $campos = ['razon_social', 'nombre_comercial', 'tipo_id_proveedor', 'email', 'telefono', 'direccion',
            'provincia', 'ciudad', 'tipo_empresa', 'plazo', 'relacionado', 'status', 'id_banco', 'tipo_cta',
            'numero_cta', 'id_retencion_renta', 'id_retencion_iva', 'id_sustento_tributario'];

        $huella = [];
        foreach ($campos as $k) {
            $x = $d[$k] ?? null;
            if (is_bool($x)) {
                $huella[$k] = $x ? '1' : '0';
            } elseif (is_int($x)) {
                $huella[$k] = (string) $x;
            } else {
                // Espacios dobles o un salto de línea de más no cuentan como cambio.
                $huella[$k] = trim((string) preg_replace('/\s+/u', ' ', (string) $x));
            }
        }
        // Proveedores antiguos pueden tener la razón social en minúsculas: el
        // archivo la trae en mayúsculas y eso no debe contar como cambio.
        foreach (['razon_social', 'nombre_comercial'] as $k) {
            $huella[$k] = mb_strtoupper($huella[$k], 'UTF-8');
        }
        return json_encode($huella, JSON_UNESCAPED_UNICODE);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // Lectura y conversión de celdas
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Filas con datos de la hoja Proveedores (sin el encabezado), ya como texto
     * limpio e indexadas por su número de fila real en Excel.
     */
    private function leerFilas(Spreadsheet $libro): array
    {
        $hoja = $libro->getSheetByName(CargaProveedoresEsquema::HOJA_PROVEEDORES);
        $nColumnas = count(CargaProveedoresEsquema::COLUMNAS);
        $filas = [];

        foreach ($hoja->toArray(null, true, false, false) as $i => $celdas) {
            if ($i === 0) {
                continue;
            }
            $celdas = array_slice(array_pad($celdas, $nColumnas, ''), 0, $nColumnas);
            foreach ($celdas as $k => $x) {
                $celdas[$k] = $this->texto($x);
            }

            if (implode('', $celdas) !== '') {
                $filas[$i + 1] = $celdas;
            }
        }
        return $filas;
    }

    /** Texto limpio de una línea. Un número entero no sale en notación científica (RUC de 13 dígitos). */
    private function texto($valor): string
    {
        if (is_float($valor) && floor($valor) === $valor && abs($valor) < 1e15) {
            $valor = sprintf('%.0f', $valor);
        }
        $v = str_replace(["\r\n", "\r", "\n"], ' ', (string) $valor);
        $v = preg_replace('/[\x00-\x1F\x7F]/u', '', $v) ?? '';
        $v = preg_replace('/[ \t\x{00A0}]+/u', ' ', $v) ?? $v;
        return trim($v);
    }

    /**
     * Código de tipo de identificación. Vacío = se deduce de la identificación.
     * @return string|false
     */
    private function aTipo(string $texto, string $ident)
    {
        if ($texto === '') {
            if (preg_match('/^\d{13}$/', $ident)) {
                return '04';
            }
            if (preg_match('/^\d{10}$/', $ident)) {
                return '05';
            }
            return false;
        }

        if (isset(CargaProveedoresEsquema::TIPOS[$texto]) || in_array($texto, CargaProveedoresEsquema::TIPOS_HEREDADOS, true)) {
            return $texto;
        }
        $norm = CargaProveedoresCatalogos::normalizar($texto);
        foreach (CargaProveedoresEsquema::TIPOS as $codigo => $rotulo) {
            if (CargaProveedoresCatalogos::normalizar($rotulo) === $norm) {
                return (string) $codigo;
            }
        }
        $sinonimos = [
            'R.U.C.' => '04', 'CI' => '05', 'C.I.' => '05', 'CEDULA DE IDENTIDAD' => '05',
            'IDENTIFICACION DEL EXTERIOR' => '08', 'DEL EXTERIOR' => '08',
        ];
        return $sinonimos[$norm] ?? false;
    }

    /** "Activo"/"Inactivo" => true/false; vacío = Activo; null si no se reconoce. */
    private function aEstado(string $texto): ?bool
    {
        $v = CargaProveedoresCatalogos::normalizar($texto);
        if ($v === '' || in_array($v, ['ACTIVO', 'ACTIVA', 'A', '1', 'SI'], true)) {
            return true;
        }
        if (in_array($v, ['INACTIVO', 'INACTIVA', 'I', '0', 'NO'], true)) {
            return false;
        }
        return null;
    }

    /** "Si"/"No" => true/false; vacío = No; null si no se reconoce. */
    private function aSiNo(string $texto): ?bool
    {
        $v = CargaProveedoresCatalogos::normalizar($texto);
        if ($v === '' || in_array($v, ['NO', 'N', '0', 'FALSO', 'FALSE'], true)) {
            return false;
        }
        if (in_array($v, ['SI', 'S', '1', 'VERDADERO', 'TRUE', 'X'], true)) {
            return true;
        }
        return null;
    }

    /**
     * Tipo de cuenta: rótulo o número (1-4). Vacío = null; false si no se reconoce.
     * @return int|null|false
     */
    private function aTipoCuenta(string $texto)
    {
        if ($texto === '') {
            return null;
        }
        if (ctype_digit($texto) && isset(CargaProveedoresEsquema::TIPOS_CUENTA[(int) $texto])) {
            return (int) $texto;
        }
        $norm = CargaProveedoresCatalogos::normalizar($texto);
        foreach (CargaProveedoresEsquema::TIPOS_CUENTA as $codigo => $rotulo) {
            if (CargaProveedoresCatalogos::normalizar($rotulo) === $norm) {
                return $codigo;
            }
        }
        return false;
    }

    /**
     * Entero; vacío = $vacio; false si no es un entero.
     * @return int|null|false
     */
    private function aEntero(string $texto, ?int $vacio)
    {
        if ($texto === '') {
            return $vacio;
        }
        $t = str_replace(',', '.', $texto);
        if (!is_numeric($t) || floor((float) $t) !== (float) $t) {
            return false;
        }
        return (int) $t;
    }
}
