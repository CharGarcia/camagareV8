<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\ActividadUbicacionRepository;
use App\Rules\modulos\ActividadUbicacionRules;
use App\Services\ErrorLogService;

/**
 * Recorrido de usuarios de la app móvil: guarda la ubicación GPS de cada acción
 * que el usuario registra en la app y arma su recorrido.
 *
 * La ubicación es un dato auxiliar del documento: registrar() nunca lanza. Si
 * falla, el documento ya guardado se queda como está y el error va al log de
 * errores. La única excepción es la opción de empresa «ubicacion_obligatoria»,
 * que el controlador verifica con faltaUbicacionExigida() ANTES de crear el
 * documento.
 *
 * Diseño: docs/diseno/recorrido-usuarios-app-movil.md
 */
class ActividadUbicacionService
{
    /** Clave del módulo en ConfigModulo::CATALOGO y ruta MVC de la pantalla. */
    public const MODULO = 'modulos/recorrido-usuarios';

    /** Filtro «Tipo» de la pantalla: valor => etiqueta. */
    public const TIPOS_FILTRO = [
        ''           => 'Todas las acciones',
        'documentos' => 'Documentos de la app',
        'entrega'    => 'Entregas',
        'asistencia' => 'Asistencia',
        'alertas'    => 'Solo con alertas',
    ];

    /** Nombre de cada acción para mostrar. */
    public const ACCIONES = [
        'crear'      => 'Registro',
        'cobrar'     => 'Cobro',
        'pago'       => 'Pago',
        'cargar'     => 'Carga de compra',
        'entrega'    => 'Entrega',
        'asistencia' => 'Asistencia',
    ];

    /** Texto de cada alerta. */
    public const ALERTAS = [
        'sin_ubicacion' => 'Sin ubicación',
        'lejos'         => 'Lejos del cliente',
        'simulada'      => 'GPS simulado',
        'sospechosa'    => 'Marcación sospechosa',
    ];

    /** Texto de cada motivo de «sin ubicación». */
    public const MOTIVOS = [
        'sin_permiso' => 'Permiso de ubicación negado',
        'gps_apagado' => 'GPS apagado',
        'sin_senal'   => 'Sin señal GPS',
        'app_antigua' => 'App sin actualizar',
        'invalida'    => 'Ubicación no válida',
    ];

    public function __construct(
        private ActividadUbicacionRepository $repository,
        private ConfigModuloService $config
    ) {
    }

    public static function crear(): self
    {
        return new self(new ActividadUbicacionRepository(), ConfigModuloService::crear());
    }

    /** ¿La empresa registra la ubicación de las acciones de la app? */
    public function activa(int $idEmpresa): bool
    {
        return (bool) $this->config->valor($idEmpresa, self::MODULO, 'ubicacion_acciones');
    }

    /** ¿La empresa exige ubicación para guardar? (solo si además está activa) */
    public function obligatoria(int $idEmpresa): bool
    {
        return $this->activa($idEmpresa)
            && (bool) $this->config->valor($idEmpresa, self::MODULO, 'ubicacion_obligatoria');
    }

    /** Distancia (m) a partir de la cual una parada se marca «lejos del cliente». */
    public function distanciaAlerta(int $idEmpresa): int
    {
        return max(50, (int) $this->config->valor($idEmpresa, self::MODULO, 'distancia_alerta_m'));
    }

    /** Lo que la app necesita saber al entrar a la empresa. */
    public function configApp(int $idEmpresa): array
    {
        return [
            'activa'      => $this->activa($idEmpresa),
            'obligatoria' => $this->obligatoria($idEmpresa),
        ];
    }

    /**
     * true si la empresa exige ubicación y la acción llegó sin coordenadas: el
     * controlador debe rechazarla antes de crear el documento.
     *
     * @param mixed $ubicacionRaw objeto `ubicacion` del cuerpo
     */
    public function faltaUbicacionExigida(int $idEmpresa, $ubicacionRaw): bool
    {
        if (!$this->obligatoria($idEmpresa)) {
            return false;
        }
        return !ActividadUbicacionRules::tieneCoordenadas(ActividadUbicacionRules::normalizar($ubicacionRaw));
    }

    /**
     * Guarda la parada de una acción. No lanza nunca.
     *
     * @param mixed $ubicacionRaw objeto `ubicacion` del cuerpo (null si la app no lo envió)
     */
    public function registrar(
        int $idEmpresa,
        int $idUsuario,
        $ubicacionRaw,
        string $modulo,
        string $accion,
        string $tabla,
        int $idRegistro
    ): void {
        try {
            if ($idEmpresa <= 0 || $idUsuario <= 0 || $idRegistro <= 0
                || !ActividadUbicacionRepository::tablaPermitida($tabla)
                || !$this->activa($idEmpresa)) {
                return;
            }
            // Reintento de guardado (el documento ya existía): la parada ya está.
            if ($this->repository->existe($idEmpresa, $tabla, $idRegistro, $accion)) {
                return;
            }

            $doc = $this->repository->datosDocumento($tabla, $idRegistro, $idEmpresa);
            if ($doc === null) {
                return;
            }
            $ubic = ActividadUbicacionRules::normalizar($ubicacionRaw);

            $distancia = null;
            if (ActividadUbicacionRules::tieneCoordenadas($ubic)
                && $doc['tercero_lat'] !== null && $doc['tercero_lon'] !== null) {
                $distancia = self::distanciaMetros($ubic['latitud'], $ubic['longitud'], $doc['tercero_lat'], $doc['tercero_lon']);
            }

            $this->repository->insertar([
                'id_empresa'           => $idEmpresa,
                'id_usuario'           => $idUsuario,
                'modulo'               => mb_substr($modulo, 0, 60),
                'accion'               => mb_substr($accion, 0, 30),
                'tabla'                => $tabla,
                'id_registro'          => $idRegistro,
                'referencia'           => $doc['referencia'],
                'tipo_tercero'         => $doc['tipo_tercero'],
                'id_tercero'           => $doc['id_tercero'],
                'tipo_ambiente'        => $doc['tipo_ambiente'],
                'latitud'              => $ubic['latitud'],
                'longitud'             => $ubic['longitud'],
                'precision_m'          => $ubic['precision_m'],
                'simulada'             => $ubic['simulada'],
                'motivo_sin_ubicacion' => $ubic['motivo_sin_ubicacion'],
                'distancia_tercero_m'  => $distancia,
                'capturado_en'         => $ubic['capturado_en'],
                'dispositivo_id'       => $ubic['dispositivo_id'],
            ]);
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
        }
    }

    /**
     * Parada de «cargar compra por número de autorización»: solo si la clave quedó
     * registrada como compra (no si era una venta, retención u otro documento).
     *
     * @param mixed $ubicacionRaw
     */
    public function registrarCompraCargada(int $idEmpresa, int $idUsuario, $ubicacionRaw, string $claveAcceso): void
    {
        try {
            if (!$this->activa($idEmpresa)) {
                return;
            }
            $idCompra = $this->repository->compraPorAutorizacion($idEmpresa, $claveAcceso);
            if ($idCompra !== null) {
                $this->registrar($idEmpresa, $idUsuario, $ubicacionRaw, 'modulos/compras', 'cargar', 'compras_cabecera', $idCompra);
            }
        } catch (\Throwable $e) {
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
        }
    }

    /**
     * Recorrido de un usuario entre dos fechas (Y-m-d), con alertas y la
     * distancia recorrida aproximada (suma en línea recta entre paradas).
     * `num` es la posición de la parada en la lista completa; con $elegidas salen solo
     * esos números y el resumen se calcula sobre ellos.
     *
     * @param int[] $elegidas vacío = todas
     * @throws \InvalidArgumentException fechas inválidas
     */
    public function recorrido(int $idEmpresa, int $idUsuario, string $desde, string $hasta, string $tipo = '', array $elegidas = []): array
    {
        [$ini, $fin] = ActividadUbicacionRules::rangoRecorrido($desde, $hasta);
        $alerta = $this->distanciaAlerta($idEmpresa);
        $filas  = $this->leerFilas($idEmpresa, $idUsuario, $ini, $fin);

        $paradas = [];
        $num = 0;
        $total = 0.0;
        $anterior = null;
        $sinUbicacion = 0;
        $lejos = 0;
        foreach ($filas as $f) {
            [$lat, $lon, $dist, $alertas] = self::evaluar($f, $alerta);
            if (!self::incluye($tipo, (string) $f['origen'], $alertas)) {
                continue;
            }
            $num++;
            if ($elegidas !== [] && !in_array($num, $elegidas, true)) {
                continue;
            }
            if ($lat === null) {
                $sinUbicacion++;
            }
            if (in_array('lejos', $alertas, true)) {
                $lejos++;
            }

            if ($lat !== null) {
                if ($anterior !== null) {
                    $total += self::distanciaMetros($anterior[0], $anterior[1], $lat, $lon);
                }
                $anterior = [$lat, $lon];
            }

            $paradas[] = [
                'num'         => $num,
                'origen'      => $f['origen'],
                'accion'      => $f['accion'],
                'modulo'      => $f['modulo'],
                'id_registro' => (int) $f['id_registro'],
                'referencia'  => (string) $f['referencia'],
                'tercero'     => $f['tercero'],
                'hora'        => $f['hora'],
                'latitud'     => $lat,
                'longitud'    => $lon,
                'precision_m' => $f['precision_m'] !== null ? (float) $f['precision_m'] : null,
                'motivo'      => $f['motivo_sin_ubicacion'],
                'distancia_m' => $dist,
                'alertas'     => $alertas,
            ];
        }

        return [
            'paradas' => $paradas,
            'resumen' => [
                'paradas'       => count($paradas),
                'sin_ubicacion' => $sinUbicacion,
                'lejos'         => $lejos,
                'distancia_km'  => round($total / 1000, 1),
                'alerta_m'      => $alerta,
            ],
        ];
    }

    /**
     * Usuarios con al menos una parada en el periodo, con los mismos filtros y
     * alertas que recorrido(). Primero el que más paradas tiene.
     *
     * @return list<array{id:int, nombre:string, paradas:int, sin_ubicacion:int, ultima:string}>
     * @throws \InvalidArgumentException fechas inválidas
     */
    public function usuariosConMovimientos(int $idEmpresa, string $desde, string $hasta, string $tipo = ''): array
    {
        [$ini, $fin] = ActividadUbicacionRules::rangoRecorrido($desde, $hasta);
        $alerta = $this->distanciaAlerta($idEmpresa);

        $porUsuario = [];
        foreach ($this->leerFilas($idEmpresa, null, $ini, $fin) as $f) {
            [$lat, , , $alertas] = self::evaluar($f, $alerta);
            if (!self::incluye($tipo, (string) $f['origen'], $alertas)) {
                continue;
            }
            $id = (int) $f['id_usuario'];
            $porUsuario[$id] ??= ['id' => $id, 'nombre' => '', 'paradas' => 0, 'sin_ubicacion' => 0, 'ultima' => ''];
            $porUsuario[$id]['paradas']++;
            $porUsuario[$id]['sin_ubicacion'] += $lat === null ? 1 : 0;
            $porUsuario[$id]['ultima'] = (string) $f['hora']; // las filas vienen en orden de hora
        }

        $nombres = $this->repository->nombresUsuarios(array_keys($porUsuario));
        foreach ($porUsuario as $id => $u) {
            $porUsuario[$id]['nombre'] = (string) ($nombres[$id] ?? ('Usuario ' . $id));
        }
        usort($porUsuario, static fn ($a, $b) => [$b['paradas'], $a['nombre']] <=> [$a['paradas'], $b['nombre']]);
        return $porUsuario;
    }

    /**
     * Archivo KML (Google My Maps / Google Earth): un punto por parada con ubicación y
     * una línea recta por día uniendo las paradas.
     *
     * @param list<array{nombre:string, dia:string, lat:float, lon:float, datos:array<string,string>}> $puntos
     */
    public static function kml(string $titulo, array $puntos): string
    {
        // Un carácter de control en un nombre dejaría el XML inválido.
        $x = static fn (string $t): string => htmlspecialchars(
            (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $t),
            ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
        // KML va en orden longitud,latitud.
        $coord = static fn (array $p): string => sprintf('%.7F,%.7F,0', $p['lon'], $p['lat']);

        $out = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>' . $x($titulo) . "</name>\n";
        $porDia = [];
        foreach ($puntos as $p) {
            $porDia[$p['dia']][] = $coord($p);
            $lineas = [];
            foreach ($p['datos'] as $etiqueta => $valor) {
                if ($valor !== '') {
                    $lineas[] = $etiqueta . ': ' . $valor;
                }
            }
            $out .= '<Placemark><name>' . $x($p['nombre']) . '</name><description>' . $x(implode("\n", $lineas))
                . '</description><Point><coordinates>' . $coord($p) . "</coordinates></Point></Placemark>\n";
        }
        foreach ($porDia as $dia => $coords) {
            if (count($coords) > 1) {
                $out .= '<Placemark><name>' . $x('Recorrido ' . $dia) . '</name><LineString><tessellate>1</tessellate><coordinates>'
                    . implode(' ', $coords) . "</coordinates></LineString></Placemark>\n";
            }
        }
        return $out . '</Document></kml>';
    }

    public function nombreUsuario(int $idUsuario): string
    {
        return (string) ($this->repository->nombresUsuarios([$idUsuario])[$idUsuario] ?? '');
    }

    /**
     * Filas del repositorio. Si falta la tabla (SQL sin aplicar) lo dice, en vez de
     * mostrar un recorrido vacío que parece «nadie hizo nada».
     */
    private function leerFilas(int $idEmpresa, ?int $idUsuario, string $ini, string $fin): array
    {
        try {
            return $this->repository->recorrido($idEmpresa, $idUsuario, $ini, $fin);
        } catch (\PDOException $e) {
            if ((string) $e->getCode() !== '42P01') {
                throw $e;
            }
            ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            throw new \InvalidArgumentException('El recorrido aún no está habilitado en la base de datos. Avisa al administrador del sistema.');
        }
    }

    /**
     * Coordenadas, distancia al tercero y alertas de una fila.
     *
     * @return array{0:?float, 1:?float, 2:?int, 3:list<string>}
     */
    private static function evaluar(array $f, int $alerta): array
    {
        $lat = $f['latitud'] !== null ? (float) $f['latitud'] : null;
        $lon = $f['longitud'] !== null ? (float) $f['longitud'] : null;
        $dist = $f['distancia_tercero_m'] !== null ? (int) $f['distancia_tercero_m'] : null;
        if ($dist === null && $lat !== null && $f['tercero_lat'] !== null && $f['tercero_lon'] !== null) {
            $dist = self::distanciaMetros($lat, $lon, (float) $f['tercero_lat'], (float) $f['tercero_lon']);
        }

        $alertas = [];
        if ($lat === null) {
            $alertas[] = 'sin_ubicacion';
        }
        if ($dist !== null && $dist > $alerta) {
            $alertas[] = 'lejos';
        }
        if (!empty($f['simulada']) && $f['simulada'] !== 'f') {
            $alertas[] = 'simulada';
        }
        if (($f['estado'] ?? '') === 'sospechosa') {
            $alertas[] = 'sospechosa';
        }
        return [$lat, $lon, $dist, $alertas];
    }

    /** ¿La parada entra en el filtro «Tipo»? Un tipo desconocido no filtra. */
    private static function incluye(string $tipo, string $origen, array $alertas): bool
    {
        return match ($tipo) {
            'documentos' => $origen === 'app',
            'entrega'    => $origen === 'entrega',
            'asistencia' => $origen === 'asistencia',
            'alertas'    => $alertas !== [],
            default      => true,
        };
    }

    public function usuariosEmpresa(int $idEmpresa): array
    {
        return $this->repository->usuariosEmpresa($idEmpresa);
    }

    /** Distancia en línea recta (haversine), en metros. */
    public static function distanciaMetros(float $lat1, float $lon1, float $lat2, float $lon2): int
    {
        $r = 6371000.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;
        return (int) round($r * 2 * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
