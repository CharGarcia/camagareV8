<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\ColumnasReporte;
use App\repositories\modulos\ReportePersonalizacionRepository;
use App\repositories\UsuarioPreferenciaRepository;
use App\Rules\modulos\ReportePersonalizacionRules;
use App\Services\LogSistemaService;
use App\Services\UsuarioPreferenciaService;
use Exception;

/**
 * Personalización de reportes (botón «Personalizar»): qué columnas se muestran en
 * pantalla, Excel y PDF, la orientación de la hoja y qué filtros del formulario se ven,
 * para los reportes del catálogo App\Helpers\ColumnasReporte. Dos capas:
 *
 *   1. EMPRESA (niveles 2 y 3, «Toda la empresa»): tabla `reportes_personalizacion`, una
 *      fila por empresa, módulo y vista; los filtros, en la vista reservada `__filtros__`.
 *   2. USUARIO (todos, «Solo para mí»): `usuarios_preferencias`, módulo `reporte:{ruta}`,
 *      campo `personalizacion`. El usuario SOLO PUEDE OCULTAR MÁS: lo que la empresa
 *      ocultó queda oculto para él aunque lo haya marcado; su orientación del PDF, si la
 *      eligió, manda sobre la de la empresa.
 *
 * Lo que ve y exporta cada usuario es la suma de las dos (configuracionEfectiva()).
 * Sin nada guardado, cada vista usa sus valores por defecto del catálogo.
 */
class ReportePersonalizacionService
{
    /** Vista reservada de `reportes_personalizacion` donde la empresa guarda sus filtros ocultos. */
    public const VISTA_FILTROS = '__filtros__';

    /** Campo de `usuarios_preferencias` con la personalización del usuario. */
    private const PREF_CAMPO = 'personalizacion';

    /** Configuración de la empresa ya leída en esta petición: "idEmpresa|modulo" => vista => config. */
    private static array $cache = [];
    /** Filtros ocultos por la empresa: "idEmpresa|modulo" => string[]. */
    private static array $cacheFiltros = [];
    /** Personalización del usuario: "idEmpresa|idUsuario|modulo" => ['vistas' => …, 'filtros' => …]. */
    private static array $cacheUsuario = [];

    public function __construct(
        private ReportePersonalizacionRepository $repository,
        private ReportePersonalizacionRules $rules,
        private LogSistemaService $logService,
        private ?UsuarioPreferenciaService $preferencias = null
    ) {
        $this->preferencias ??= new UsuarioPreferenciaService(new UsuarioPreferenciaRepository());
    }

    /** Instancia lista para usar desde un controlador. */
    public static function crear(): self
    {
        return new self(new ReportePersonalizacionRepository(), new ReportePersonalizacionRules(), new LogSistemaService());
    }

    /** Usuario en sesión (0 = sin usuario: solo rige lo de la empresa). */
    private static function usuarioSesion(): int
    {
        return (int) ($_SESSION['id_usuario'] ?? 0);
    }

    // ─── Capa EMPRESA ──────────────────────────────────────────────────────

    /**
     * Configuración de la EMPRESA para cada vista del reporte (guardada o por defecto):
     * vista => ['ocultas' => [], 'ocultas_excel' => [], 'ocultas_pdf' => [], 'orientacion' => 'auto', 'personalizada' => bool].
     * Las claves que ya no existen en el catálogo se ignoran.
     */
    public function configuracion(int $idEmpresa, string $modulo): array
    {
        $modulo = ColumnasReporte::normalizar($modulo);
        $k = $idEmpresa . '|' . $modulo;
        if (isset(self::$cache[$k])) {
            return self::$cache[$k];
        }

        $filas = $this->repository->getPorModulo($idEmpresa, $modulo);
        $out   = [];
        foreach (array_keys(ColumnasReporte::vistas($modulo)) as $vista) {
            $config = $this->porDefecto($modulo, $vista) + ['personalizada' => false];
            if (isset($filas[$vista])) {
                $guardada = json_decode((string) $filas[$vista]['configuracion'], true);
                if (is_array($guardada)) {
                    $orientacion = (string) ($guardada['orientacion'] ?? 'auto');
                    $config = [
                        'ocultas'       => $this->clavesValidas($modulo, $vista, $guardada['ocultas'] ?? [], 'pantalla'),
                        'ocultas_excel' => ColumnasReporte::excelPropio($modulo, $vista)
                            ? $this->clavesValidas($modulo, $vista, $guardada['ocultas_excel'] ?? $config['ocultas_excel'], 'excel')
                            : [],
                        'ocultas_pdf'   => $this->clavesValidas($modulo, $vista, $guardada['ocultas_pdf'] ?? [], 'pdf'),
                        'orientacion'   => in_array($orientacion, ColumnasReporte::ORIENTACIONES, true) ? $orientacion : 'auto',
                        'personalizada' => true,
                    ];
                }
            }
            $out[$vista] = $config;
        }

        // Los filtros de la empresa viven en la misma lectura (vista reservada).
        $filtros = [];
        if (isset($filas[self::VISTA_FILTROS])) {
            $guardada = json_decode((string) $filas[self::VISTA_FILTROS]['configuracion'], true);
            $filtros  = $this->filtrosValidos($modulo, is_array($guardada) ? ($guardada['ocultos'] ?? []) : []);
        }
        self::$cacheFiltros[$k] = $filtros;

        return self::$cache[$k] = $out;
    }

    /** Filtros que la EMPRESA ocultó (claves vigentes del catálogo). */
    public function filtrosEmpresa(int $idEmpresa, string $modulo): array
    {
        $modulo = ColumnasReporte::normalizar($modulo);
        $this->configuracion($idEmpresa, $modulo);
        return self::$cacheFiltros[$idEmpresa . '|' . $modulo] ?? [];
    }

    // ─── Capa USUARIO ──────────────────────────────────────────────────────

    /**
     * Lo que el USUARIO ocultó por su cuenta (sin lo de la empresa):
     * ['vistas' => vista => ['ocultas', 'ocultas_excel', 'ocultas_pdf', 'orientacion' => ?string], 'filtros' => string[]].
     */
    public function configuracionUsuario(int $idEmpresa, int $idUsuario, string $modulo): array
    {
        $modulo = ColumnasReporte::normalizar($modulo);
        $k = $idEmpresa . '|' . $idUsuario . '|' . $modulo;
        if (isset(self::$cacheUsuario[$k])) {
            return self::$cacheUsuario[$k];
        }
        $vacio = ['vistas' => [], 'filtros' => []];
        if ($idUsuario <= 0 || $idEmpresa <= 0) {
            return self::$cacheUsuario[$k] = $vacio;
        }

        $guardada = $this->preferencias->obtenerPreferencias($idUsuario, $idEmpresa, self::moduloPreferencia($modulo))[self::PREF_CAMPO] ?? null;
        if (!is_array($guardada)) {
            return self::$cacheUsuario[$k] = $vacio;
        }

        $out = $vacio;
        foreach (array_keys(ColumnasReporte::vistas($modulo)) as $vista) {
            $g = $guardada['vistas'][$vista] ?? null;
            if (!is_array($g)) {
                continue;
            }
            $orientacion = isset($g['orientacion']) ? (string) $g['orientacion'] : null;
            $out['vistas'][$vista] = [
                'ocultas'       => $this->clavesValidas($modulo, $vista, $g['ocultas'] ?? []),
                'ocultas_excel' => ColumnasReporte::excelPropio($modulo, $vista) ? $this->clavesValidas($modulo, $vista, $g['ocultas_excel'] ?? []) : [],
                'ocultas_pdf'   => $this->clavesValidas($modulo, $vista, $g['ocultas_pdf'] ?? []),
                'orientacion'   => in_array($orientacion, ColumnasReporte::ORIENTACIONES, true) ? $orientacion : null,
            ];
        }
        $out['filtros'] = $this->filtrosValidos($modulo, $guardada['filtros'] ?? []);
        return self::$cacheUsuario[$k] = $out;
    }

    // ─── Lo que rige para un usuario (empresa + usuario) ───────────────────

    /**
     * Configuración que rige para el usuario (por defecto, el de la sesión): lo oculto por
     * la empresa MÁS lo que él ocultó; la orientación del usuario, si eligió una, manda.
     * Mismo formato que configuracion().
     */
    public function configuracionEfectiva(int $idEmpresa, string $modulo, ?int $idUsuario = null): array
    {
        $idUsuario ??= self::usuarioSesion();
        $empresa = $this->configuracion($idEmpresa, $modulo);
        $usuario = $this->configuracionUsuario($idEmpresa, $idUsuario, $modulo)['vistas'];
        foreach ($empresa as $vista => $c) {
            $u = $usuario[$vista] ?? null;
            if ($u === null) {
                continue;
            }
            $columnas = array_keys(ColumnasReporte::columnas($modulo, $vista));
            foreach (array_keys(ColumnasReporte::MEDIOS) as $lista) {
                $suma = array_merge($c[$lista], $u[$lista]);
                // En el orden del catálogo, sin repetidos.
                $empresa[$vista][$lista] = array_values(array_filter($columnas, static fn (string $k): bool => in_array($k, $suma, true)));
            }
            if ($u['orientacion'] !== null) {
                $empresa[$vista]['orientacion'] = $u['orientacion'];
            }
        }
        return $empresa;
    }

    /** Filtros ocultos para el usuario (por defecto, el de la sesión): los de la empresa más los suyos. */
    public function filtrosOcultos(int $idEmpresa, string $modulo, ?int $idUsuario = null): array
    {
        $idUsuario ??= self::usuarioSesion();
        $suma = array_merge(
            $this->filtrosEmpresa($idEmpresa, $modulo),
            $this->configuracionUsuario($idEmpresa, $idUsuario, $modulo)['filtros']
        );
        return array_values(array_filter(
            array_keys(ColumnasReporte::filtros($modulo)),
            static fn (string $k): bool => in_array($k, $suma, true)
        ));
    }

    /**
     * Un filtro oculto NO filtra: pone en $filtros el valor por defecto (catálogo, `param`)
     * de cada filtro oculto para el usuario, aunque el navegador haya mandado otro (p. ej.
     * un favorito guardado antes de ocultarlo). Llamar en el controlador del reporte justo
     * después de leer los filtros de la petición, antes de usarlos en pantalla o exportaciones.
     */
    public function aplicarFiltrosOcultos(int $idEmpresa, string $modulo, array $filtros, ?int $idUsuario = null): array
    {
        $catalogo = ColumnasReporte::filtros($modulo);
        foreach ($this->filtrosOcultos($idEmpresa, $modulo, $idUsuario) as $clave) {
            foreach ($catalogo[$clave]['param'] ?? [] as $param => $valor) {
                $filtros[$param] = $valor;
            }
        }
        return $filtros;
    }

    /**
     * Lo que el controlador del reporte necesita para pintar una vista (para el usuario de
     * la sesión: empresa + usuario):
     *   'pantalla'    columnas visibles en pantalla (clave => definición),
     *   'excel'       columnas del Excel: las de pantalla, salvo que la vista lo elija aparte,
     *   'pdf'         columnas del PDF (clave => definición),
     *   'orientacion' 'auto' | 'P' | 'L' tal como quedó elegida,
     *   'horizontal'  la orientación ya resuelta con el automático del catálogo. Un
     *                 reporte cuyo automático depende de los datos usa 'orientacion'.
     * Vista desconocida: columnas vacías.
     */
    public function resolver(int $idEmpresa, string $modulo, string $vista, ?int $idUsuario = null): array
    {
        $columnas = ColumnasReporte::columnas($modulo, $vista);
        $config   = $this->configuracionEfectiva($idEmpresa, $modulo, $idUsuario)[$vista]
            ?? ['ocultas' => [], 'ocultas_excel' => [], 'ocultas_pdf' => [], 'orientacion' => 'auto'];
        $sin      = static fn (array $ocultas, string $medio): array => ColumnasReporte::ordenar($modulo, $vista, $medio, array_filter(
            $columnas,
            static fn (string $clave): bool => !in_array($clave, $ocultas, true),
            ARRAY_FILTER_USE_KEY
        ));
        $auto     = (string) (ColumnasReporte::vistas($modulo)[$vista]['auto'] ?? 'L');
        $pantalla = $sin($config['ocultas'], 'pantalla');

        return [
            'pantalla'    => $pantalla,
            'excel'       => ColumnasReporte::excelPropio($modulo, $vista) ? $sin($config['ocultas_excel'], 'excel') : $pantalla,
            'pdf'         => $sin($config['ocultas_pdf'], 'pdf'),
            'orientacion' => $config['orientacion'],
            'horizontal'  => ($config['orientacion'] === 'auto' ? $auto : $config['orientacion']) === 'L',
        ];
    }

    /**
     * Columnas de una vista para los módulos que arman la tabla en el navegador: TODAS las
     * del catálogo, en el orden de la pantalla, con `visible` (según empresa y usuario) y
     * `defecto` (visible sin personalizar), más lo que la tabla necesita de cada una.
     */
    public function pantallaJs(int $idEmpresa, string $modulo, string $vista, ?int $idUsuario = null): array
    {
        $visibles = $this->resolver($idEmpresa, $modulo, $vista, $idUsuario)['pantalla'];
        $out      = [];
        foreach (ColumnasReporte::ordenar($modulo, $vista, 'pantalla', ColumnasReporte::columnas($modulo, $vista)) as $clave => $col) {
            $out[] = [
                'clave'   => $clave,
                'titulo'  => $col['titulo'],
                'clase'   => ColumnasReporte::claseAlinear($col['alinear']),
                'px'      => $col['px'],
                'sort'    => $col['sort'],
                'tip'     => $col['tip'],
                'visible' => isset($visibles[$clave]),
                'defecto' => $col['pantalla'],
            ];
        }
        return $out;
    }

    // ─── Ventana «Personalizar» ────────────────────────────────────────────

    /**
     * Vistas para la ventana de personalización: por cada vista, los medios que se eligen
     * (pantalla, Excel, PDF), sus columnas con la marca de cada medio y la orientación.
     *
     * - Ámbito `empresa`: lo que decidió la empresa (como siempre).
     * - Ámbito `usuario`: lo que rige para el usuario; `bloqueo` lista los medios donde la
     *   EMPRESA ocultó la columna (la ventana los muestra con candado: el usuario no los
     *   puede volver a mostrar).
     *
     * Este mismo arreglo viaja en el evento `reportePersonalizado` (ámbito usuario): los
     * módulos leen `vista`, `columnas[].clave` y `columnas[].pantalla`.
     */
    public function paraModal(int $idEmpresa, string $modulo, string $ambito = ColumnasReporte::AMBITO_EMPRESA, ?int $idUsuario = null): array
    {
        $esUsuario = $ambito === ColumnasReporte::AMBITO_USUARIO;
        $idUsuario ??= self::usuarioSesion();
        $empresa   = $this->configuracion($idEmpresa, $modulo);
        $config    = $esUsuario ? $this->configuracionEfectiva($idEmpresa, $modulo, $idUsuario) : $empresa;
        $propias   = $esUsuario ? $this->configuracionUsuario($idEmpresa, $idUsuario, $modulo)['vistas'] : [];
        $out       = [];
        foreach (ColumnasReporte::vistas($modulo) as $vista => $def) {
            $c           = $config[$vista];
            $e           = $empresa[$vista];
            $excelPropio = ColumnasReporte::excelPropio($modulo, $vista);
            $cols        = [];
            foreach (ColumnasReporte::ordenar($modulo, $vista, 'pantalla', ColumnasReporte::columnas($modulo, $vista)) as $clave => $col) {
                $bloqueo = [];
                if ($esUsuario) {
                    foreach (ColumnasReporte::MEDIO_DE as $lista => $medio) {
                        if (in_array($clave, $e[$lista], true) && !in_array($medio, $col['no'], true)) {
                            $bloqueo[] = $medio;
                        }
                    }
                }
                $cols[] = [
                    'clave'       => $clave,
                    'titulo'      => $col['nombre'],
                    'fija'        => $col['fija'],
                    'pantalla'    => !in_array($clave, $c['ocultas'], true),
                    'excel'       => !in_array($clave, $c['ocultas_excel'], true),
                    'pdf'         => !in_array($clave, $c['ocultas_pdf'], true),
                    'pdf_defecto' => $col['pdf'],
                    // Medios donde la columna no existe: la ventana muestra una raya.
                    'no'          => $col['no'],
                    // Medios donde la empresa la ocultó (solo en el ámbito usuario): candado.
                    'bloqueo'     => $bloqueo,
                ];
            }
            $medios = $excelPropio
                ? [['clave' => 'pantalla', 'titulo' => 'Pantalla'], ['clave' => 'excel', 'titulo' => 'Excel'], ['clave' => 'pdf', 'titulo' => 'PDF']]
                : [['clave' => 'pantalla', 'titulo' => (string) ($def['pantalla_txt'] ?? 'Pantalla y Excel')], ['clave' => 'pdf', 'titulo' => 'PDF']];
            // Vista que existe solo en algunos medios (p. ej. el Excel de la Declaración de IVA).
            if (!empty($def['medios'])) {
                $medios = array_values(array_filter($medios, static fn (array $m): bool => in_array($m['clave'], (array) $def['medios'], true)));
            }
            $out[] = [
                'vista'         => $vista,
                'titulo'        => $def['titulo'],
                'medios'        => $medios,
                'auto'          => $def['auto'] ?? 'L',
                'auto_txt'      => $def['auto_txt'] ?? null,
                'orientacion'   => $c['orientacion'],
                // Orientación de la empresa: en el ámbito usuario, «la de la empresa» es su valor de partida.
                'orientacion_empresa' => $e['orientacion'],
                'personalizada' => $esUsuario ? isset($propias[$vista]) : $c['personalizada'],
                'columnas'      => $cols,
            ];
        }
        return $out;
    }

    /**
     * Filtros para la ventana: [{clave, titulo, fija, visible, bloqueado}]. En el ámbito
     * usuario, `bloqueado` = la empresa lo ocultó (candado). Vacío si el reporte no declara filtros.
     */
    public function filtrosParaModal(int $idEmpresa, string $modulo, string $ambito = ColumnasReporte::AMBITO_EMPRESA, ?int $idUsuario = null): array
    {
        $esUsuario = $ambito === ColumnasReporte::AMBITO_USUARIO;
        $deEmpresa = $this->filtrosEmpresa($idEmpresa, $modulo);
        $ocultos   = $esUsuario ? $this->filtrosOcultos($idEmpresa, $modulo, $idUsuario) : $deEmpresa;
        $out       = [];
        foreach (ColumnasReporte::filtros($modulo) as $clave => $f) {
            $out[] = [
                'clave'     => $clave,
                'titulo'    => $f['nombre'],
                'fija'      => $f['fija'],
                'visible'   => !in_array($clave, $ocultos, true),
                'bloqueado' => $esUsuario && in_array($clave, $deEmpresa, true),
            ];
        }
        return $out;
    }

    // ─── Guardar / restablecer ─────────────────────────────────────────────

    /**
     * Guarda la personalización recibida.
     *
     * @param array<string,array> $vistas  vista => ['ocultas', 'ocultas_excel', 'ocultas_pdf', 'orientacion']
     * @param string[]|null       $filtros claves de filtros ocultos (null = no se tocan)
     * @param string              $ambito  'usuario' (para $idActor) | 'empresa' (niveles 2 y 3)
     */
    public function guardar(int $idActor, int $nivelActor, int $idEmpresa, string $modulo, array $vistas, ?array $filtros = null, string $ambito = ColumnasReporte::AMBITO_EMPRESA): void
    {
        $modulo = ColumnasReporte::normalizar($modulo);
        $this->rules->validarModulo($modulo);
        $this->rules->validarAmbito($ambito, $nivelActor);
        if (!$vistas && $filtros === null) {
            throw new Exception('No se recibió nada para guardar.');
        }

        $nuevas = [];
        foreach ($vistas as $vista => $config) {
            $nuevas[(string) $vista] = $this->rules->normalizarVista($modulo, (string) $vista, is_array($config) ? $config : []);
        }
        $filtros = $filtros === null ? null : $this->rules->normalizarFiltros($modulo, $filtros);

        if ($ambito === ColumnasReporte::AMBITO_USUARIO) {
            $this->guardarUsuario($idActor, $idEmpresa, $modulo, $nuevas, $filtros);
            return;
        }
        $this->guardarEmpresa($idActor, $idEmpresa, $modulo, $nuevas, $filtros);
    }

    /**
     * Capa usuario: guarda solo lo que ÉL ocultó de más (lo que la empresa ya oculta o lo
     * que no existe en un medio no se guarda) y su orientación si difiere de la de la
     * empresa. Si no queda nada propio, se borra su preferencia.
     */
    private function guardarUsuario(int $idUsuario, int $idEmpresa, string $modulo, array $nuevas, ?array $filtros): void
    {
        $empresa = $this->configuracion($idEmpresa, $modulo);
        $actual  = $this->configuracionUsuario($idEmpresa, $idUsuario, $modulo);
        $vistas  = $actual['vistas'];

        foreach ($nuevas as $vista => $config) {
            $e     = $empresa[$vista];
            $propia = [];
            $algo   = false;
            foreach (array_keys(ColumnasReporte::MEDIOS) as $lista) {
                $propia[$lista] = array_values(array_diff($config[$lista], $e[$lista]));
                $algo = $algo || $propia[$lista];
            }
            $propia['orientacion'] = $config['orientacion'] !== $e['orientacion'] ? $config['orientacion'] : null;
            $algo = $algo || $propia['orientacion'] !== null;
            if ($algo) {
                $vistas[$vista] = $propia;
            } else {
                unset($vistas[$vista]);
            }
        }
        $propiosFiltros = $filtros === null
            ? $actual['filtros']
            : array_values(array_diff($filtros, $this->filtrosEmpresa($idEmpresa, $modulo)));

        $valor = ($vistas || $propiosFiltros) ? ['vistas' => $vistas, 'filtros' => $propiosFiltros] : null;
        $this->preferencias->guardarPreferencia($idUsuario, $idEmpresa, self::moduloPreferencia($modulo), self::PREF_CAMPO, $valor);
        unset(self::$cacheUsuario[$idEmpresa . '|' . $idUsuario . '|' . $modulo]);
    }

    /**
     * Capa empresa. Una vista que queda igual a sus valores por defecto no ocupa fila: si
     * tenía una, se elimina (lógicamente). Las vistas no enviadas no se tocan. Los filtros
     * van en la vista reservada VISTA_FILTROS (sin filtros ocultos = sin fila).
     */
    private function guardarEmpresa(int $idActor, int $idEmpresa, string $modulo, array $nuevas, ?array $filtros): void
    {
        if (!$this->repository->disponible()) {
            throw new Exception('Falta ejecutar database/2026-11-10_reportes_personalizacion.sql en la base de datos.');
        }
        $filas = [];
        foreach ($nuevas as $vista => $config) {
            $filas[$vista] = ['config' => $config, 'defecto' => $this->porDefecto($modulo, $vista)];
        }
        if ($filtros !== null) {
            $filas[self::VISTA_FILTROS] = ['config' => ['ocultos' => $filtros], 'defecto' => ['ocultos' => []]];
        }

        $this->repository->beginTransaction();
        try {
            $this->repository->lock($idEmpresa, $modulo);
            $guardadas = $this->repository->getPorModulo($idEmpresa, $modulo);

            foreach ($filas as $vista => $f) {
                $config    = $f['config'];
                $actual    = $guardadas[$vista] ?? null;
                $esDefecto = $config == $f['defecto'];
                $json      = json_encode($config, JSON_UNESCAPED_UNICODE);
                $datos     = ['modulo' => $modulo, 'vista' => $vista, 'configuracion' => $config];

                if ($actual === null) {
                    if (!$esDefecto) {
                        $id = $this->repository->crear($idEmpresa, $modulo, $vista, $json, $idActor);
                        $this->logService->registrar($idActor, $idEmpresa, 'crear', 'reportes_personalizacion', $id, null, $datos);
                    }
                    continue;
                }

                $antes = ['modulo' => $modulo, 'vista' => $vista, 'configuracion' => json_decode((string) $actual['configuracion'], true)];
                // Lo guardado antes de que existiera `ocultas_excel` equivale a tenerla vacía.
                if (is_array($antes['configuracion']) && $vista !== self::VISTA_FILTROS) {
                    $antes['configuracion'] += ['ocultas_excel' => []];
                }
                if ($esDefecto) {
                    $this->repository->eliminar((int) $actual['id'], $idEmpresa, $idActor);
                    $this->logService->registrar($idActor, $idEmpresa, 'eliminar', 'reportes_personalizacion', (int) $actual['id'], $antes, null);
                } elseif ($antes['configuracion'] != $config) {
                    $this->repository->actualizar((int) $actual['id'], $idEmpresa, $json, $idActor);
                    $this->logService->registrar($idActor, $idEmpresa, 'actualizar', 'reportes_personalizacion', (int) $actual['id'], $antes, $datos);
                }
            }

            $this->repository->commit();
        } catch (\Throwable $e) {
            $this->repository->rollBack();
            throw $e;
        }
        $k = $idEmpresa . '|' . $modulo;
        unset(self::$cache[$k], self::$cacheFiltros[$k]);
    }

    /**
     * Restablecer: en el ámbito usuario borra lo suyo (vuelve a lo de la empresa); en el
     * ámbito empresa devuelve todas las vistas y los filtros a sus valores por defecto.
     */
    public function restablecer(int $idActor, int $nivelActor, int $idEmpresa, string $modulo, string $ambito = ColumnasReporte::AMBITO_EMPRESA): void
    {
        $modulo = ColumnasReporte::normalizar($modulo);
        $this->rules->validarModulo($modulo);
        $this->rules->validarAmbito($ambito, $nivelActor);

        if ($ambito === ColumnasReporte::AMBITO_USUARIO) {
            $this->preferencias->guardarPreferencia($idActor, $idEmpresa, self::moduloPreferencia($modulo), self::PREF_CAMPO, null);
            unset(self::$cacheUsuario[$idEmpresa . '|' . $idActor . '|' . $modulo]);
            return;
        }
        $vistas = [];
        foreach (array_keys(ColumnasReporte::vistas($modulo)) as $vista) {
            $vistas[$vista] = $this->porDefecto($modulo, $vista);
        }
        $this->guardar($idActor, $nivelActor, $idEmpresa, $modulo, $vistas, [], ColumnasReporte::AMBITO_EMPRESA);
    }

    // ─── Apoyo ─────────────────────────────────────────────────────────────

    /** Módulo de `usuarios_preferencias` donde se guarda lo del usuario para este reporte. */
    private static function moduloPreferencia(string $modulo): string
    {
        return 'reporte:' . ColumnasReporte::normalizar($modulo);
    }

    /** Configuración por defecto de una vista. */
    private function porDefecto(string $modulo, string $vista): array
    {
        return ColumnasReporte::configPorDefecto($modulo, $vista);
    }

    /**
     * Claves vigentes (no fijas) del catálogo dentro de una lista guardada; con $medio,
     * suma además las que no existen en ese medio (siempre ocultas ahí).
     */
    private function clavesValidas(string $modulo, string $vista, mixed $lista, string $medio = ''): array
    {
        $columnas = ColumnasReporte::columnas($modulo, $vista);
        return array_values(array_unique(array_merge(
            array_filter(
                array_map('strval', is_array($lista) ? $lista : []),
                static fn (string $c): bool => isset($columnas[$c]) && !$columnas[$c]['fija']
            ),
            $medio !== '' ? ColumnasReporte::noDisponibles($modulo, $vista, $medio) : []
        )));
    }

    /** Claves de filtros vigentes (no fijos) del catálogo, en su orden. */
    private function filtrosValidos(string $modulo, mixed $lista): array
    {
        $pedidas = array_map('strval', is_array($lista) ? $lista : []);
        return array_values(array_filter(
            array_keys(array_filter(ColumnasReporte::filtros($modulo), static fn (array $f): bool => !$f['fija'])),
            static fn (string $k): bool => in_array($k, $pedidas, true)
        ));
    }
}
