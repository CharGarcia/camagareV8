<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\Permisos;
use App\Helpers\ProcesoSegundoPlano;

/**
 * Reportes que el asistente por WhatsApp puede generar en Excel o PDF (fase 2,
 * docs/diseno/asistente-whatsapp.md §6, herramienta generar_reporte).
 *
 * Lista cerrada: para cada reporte, qué parámetros acepta y qué valores. La IA solo
 * elige entre ellos; el archivo lo arma la exportación EXISTENTE del reporte
 * (scripts/asistente_exportar_reporte.php), así que sale igual que desde la pantalla,
 * con los permisos, registros propios, vendedores visibles y personalización del
 * usuario, y solo con documentos de producción (lo hace cada reporte).
 */
class AsistenteReportesService
{
    public const MAX_SEGUNDOS = 240;
    public const MAX_BYTES = 90 * 1024 * 1024;   // WhatsApp admite documentos de hasta 100 MB

    public const CATALOGO = [
        'ventas' => [
            'titulo' => 'Reporte de Ventas',
            'ruta'   => 'modulos/reporte_ventas',
            'clase'  => \App\controllers\modulos\ReporteVentasController::class,
            'fechas' => true,
            'vistas' => [
                'NINGUNO'  => 'detallado (una fila por documento)',
                'CLIENTE'  => 'por cliente',
                'PRODUCTO' => 'por producto',
                'FECHA'    => 'por día',
                'MES'      => 'por mes',
                'CAJERO'   => 'por cajero',
            ],
            'param_vista' => 'agrupar_por',
            'fijos'  => ['tipo_documento' => 'FACTURA', 'estado' => 'TODOS'],
            'archivo' => 'Reporte_Ventas',
        ],
        'compras' => [
            'titulo' => 'Reporte de Compras',
            'ruta'   => 'modulos/reporte_compras',
            'clase'  => \App\controllers\modulos\ReporteComprasController::class,
            'fechas' => true,
            'vistas' => [
                'NINGUNO'   => 'detallado (una fila por documento)',
                'PROVEEDOR' => 'por proveedor',
                'PRODUCTO'  => 'por producto',
                'FECHA'     => 'por día',
                'MES'       => 'por mes',
            ],
            'param_vista' => 'agrupar_por',
            'fijos'  => ['tipo_documento' => 'TODOS'],
            'archivo' => 'Reporte_Compras',
        ],
        'cuentas_por_cobrar' => [
            'titulo' => 'Cuentas por Cobrar',
            'ruta'   => 'modulos/cuentas_por_cobrar',
            'clase'  => \App\controllers\modulos\CuentasPorCobrarController::class,
            'fechas' => false,
            'vistas' => [
                'DOCUMENTO'  => 'por documento',
                'CLIENTE'    => 'por cliente (secciones con subtotal)',
                'ANTIGUEDAD' => 'por antigüedad de la deuda (días de mora)',
            ],
            'param_vista' => 'vista',
            'fijos'  => ['estado' => 'PENDIENTES', 'tipo_doc' => 'TODOS'],
            'archivo' => 'Cuentas_por_Cobrar',
        ],
        'cuentas_por_pagar' => [
            'titulo' => 'Cuentas por Pagar',
            'ruta'   => 'modulos/cuentas_por_pagar',
            'clase'  => \App\controllers\modulos\CuentasPorPagarController::class,
            'fechas' => false,
            'vistas' => [
                'DOCUMENTO'  => 'por documento',
                'PROVEEDOR'  => 'por proveedor (secciones con subtotal)',
                'ANTIGUEDAD' => 'por antigüedad de la deuda (días de mora)',
            ],
            'param_vista' => 'vista',
            'fijos'  => ['estado' => 'PENDIENTES'],
            'archivo' => 'Cuentas_por_Pagar',
        ],
    ];

    /** @var callable(array $job): array{codigo:int, error:string} */
    private $ejecutor;

    public function __construct(?callable $ejecutor = null)
    {
        $this->ejecutor = $ejecutor ?? [$this, 'ejecutarProceso'];
    }

    /** Reportes que el usuario puede ver en esa empresa. */
    public function disponibles(int $idEmpresa, int $idUsuario, int $nivel): array
    {
        $out = [];
        foreach (self::CATALOGO as $clave => $r) {
            if (!empty(Permisos::porRutaEnEmpresa($r['ruta'], $idEmpresa, $idUsuario, $nivel)['ver'])) {
                $out[$clave] = $r;
            }
        }
        return $out;
    }

    /** Definición de la herramienta para la IA, solo con los reportes permitidos. null = ninguno. */
    public function herramienta(int $idEmpresa, int $idUsuario, int $nivel): ?array
    {
        $disp = $this->disponibles($idEmpresa, $idUsuario, $nivel);
        if (!$disp) {
            return null;
        }
        $vistas = [];
        $desc = [];
        foreach ($disp as $clave => $r) {
            $vistas = array_merge($vistas, array_keys($r['vistas']));
            $v = [];
            foreach ($r['vistas'] as $k => $t) {
                $v[] = "{$k} = {$t}";
            }
            $desc[] = "• {$clave} ({$r['titulo']}" . ($r['fechas'] ? ', entre dos fechas' : ', saldos pendientes a hoy') . '): ' . implode('; ', $v);
        }
        return [
            'nombre' => 'generar_reporte',
            'descripcion' => "Genera un reporte del sistema en Excel o PDF y se lo envía al usuario como archivo por WhatsApp. "
                . "Cuesta 2 créditos. Úsalo solo si el usuario pide el reporte o el archivo; para un dato puntual usa las otras herramientas. "
                . "Reportes y vistas disponibles:\n" . implode("\n", $desc),
            'esquema' => [
                'type' => 'object',
                'properties' => [
                    'reporte' => ['type' => 'string', 'enum' => array_keys($disp)],
                    'vista'   => ['type' => 'string', 'enum' => array_values(array_unique($vistas)), 'description' => 'Una vista válida para ese reporte'],
                    'formato' => ['type' => 'string', 'enum' => ['excel', 'pdf'], 'description' => 'excel por defecto'],
                    'desde'   => ['type' => 'string', 'description' => 'AAAA-MM-DD. Obligatoria en ventas y compras'],
                    'hasta'   => ['type' => 'string', 'description' => 'AAAA-MM-DD. Obligatoria en ventas y compras'],
                ],
                'required' => ['reporte', 'vista'],
            ],
        ];
    }

    /**
     * Valida lo que pidió la IA y lo convierte en los parámetros de la petición.
     * @return array{clave:string, accion:string, params:array, nombre:string, mime:string, ext:string}
     */
    public function preparar(array $in, array $disponibles, array $extra = []): array
    {
        $clave = (string) ($in['reporte'] ?? '');
        if (!isset($disponibles[$clave])) {
            throw new \InvalidArgumentException('Ese reporte no existe o el usuario no tiene permiso para verlo.');
        }
        $r = $disponibles[$clave];
        $vista = strtoupper(trim((string) ($in['vista'] ?? '')));
        if (!isset($r['vistas'][$vista])) {
            throw new \InvalidArgumentException('Vista no válida para ' . $r['titulo'] . '. Opciones: ' . implode(', ', array_keys($r['vistas'])) . '.');
        }
        $formato = strtolower(trim((string) ($in['formato'] ?? 'excel'))) === 'pdf' ? 'pdf' : 'excel';

        $params = $r['fijos'];
        $params[$r['param_vista']] = in_array($vista, ['DOCUMENTO'], true) ? '' : $vista;
        $sufijo = '';
        if ($r['fechas']) {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($in['desde'] ?? ''));
            $h = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($in['hasta'] ?? ''));
            if (!$d || !$h || $d > $h) {
                throw new \InvalidArgumentException('Indica las fechas desde y hasta (AAAA-MM-DD), la inicial no mayor que la final.');
            }
            // El detallado (una fila por documento) hasta un año; los agrupados, hasta cinco.
            $maxDias = $vista === 'NINGUNO' ? 366 : 1827;
            if ($d->diff($h)->days > $maxDias) {
                throw new \InvalidArgumentException($vista === 'NINGUNO'
                    ? 'El detallado por WhatsApp abarca como máximo un año; para más, pídelo agrupado (por mes o por cliente) o usa el sistema.'
                    : 'El rango máximo por WhatsApp es de cinco años. Para más, usa el sistema.');
            }
            $params['fecha_desde'] = $d->format('Y-m-d');
            $params['fecha_hasta'] = $h->format('Y-m-d');
            $sufijo = '_' . $d->format('Ymd') . '_' . $h->format('Ymd');
        } else {
            $sufijo = '_' . date('Ymd');
        }
        // Filtros que arma el propio asistente (nunca la IA): clientes/proveedores ya
        // resueltos y, en ventas, el neto de notas de crédito.
        foreach (['id_cliente', 'id_proveedor'] as $k) {
            if (isset($extra[$k]) && preg_match('/^\d+(,\d+)*$/', (string) $extra[$k])) {
                $params[$k] = (string) $extra[$k];
            }
        }
        if ($clave === 'ventas' && in_array($extra['tipo_documento'] ?? '', ['FACTURA', 'FACTURA_MENOS_NC'], true)) {
            $params['tipo_documento'] = $extra['tipo_documento'];
        }
        return [
            'clave'  => $clave,
            'titulo' => $r['titulo'] . ' — ' . $r['vistas'][$vista],
            'accion' => $formato === 'pdf' ? 'exportPdf' : 'exportExcel',
            'params' => $params,
            'nombre' => $r['archivo'] . ($vista !== 'NINGUNO' && $vista !== 'DOCUMENTO' ? '_' . ucfirst(strtolower($vista)) : '') . $sufijo . ($formato === 'pdf' ? '.pdf' : '.xlsx'),
            'mime'   => $formato === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ext'    => $formato === 'pdf' ? 'pdf' : 'xlsx',
        ];
    }

    /**
     * Genera el archivo. Devuelve la ruta en storage/tmp (el llamador la borra al enviarla).
     * @return array{ok:bool, ruta:string, error:string}
     */
    public function generar(array $prep, array $usuario, array $empresa): array
    {
        $dir = MVC_ROOT . '/storage/tmp/asistente';
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            return ['ok' => false, 'ruta' => '', 'error' => 'No se pudo preparar la carpeta temporal.'];
        }
        $id = bin2hex(random_bytes(8));
        $salida = $dir . '/' . $id . '.' . $prep['ext'];
        $job = [
            'id_usuario' => (int) $usuario['id'], 'nivel' => (int) $usuario['nivel'], 'nombre' => (string) ($usuario['nombre'] ?? ''),
            'id_empresa' => (int) $empresa['id'], 'ruc_empresa' => (string) ($empresa['ruc'] ?? ''),
            'clase' => self::CATALOGO[$prep['clave']]['clase'], 'accion' => $prep['accion'],
            'params' => $prep['params'], 'salida' => $salida,
        ];
        $r = ($this->ejecutor)($job);

        $bytes = is_file($salida) ? (int) filesize($salida) : 0;
        $cabeza = $bytes > 0 ? (string) file_get_contents($salida, false, null, 0, 5) : '';
        $valido = $prep['ext'] === 'pdf' ? str_starts_with($cabeza, '%PDF') : str_starts_with($cabeza, 'PK');
        if ($r['codigo'] !== 0 || !$valido) {
            $detalle = $bytes > 0 && !$valido ? mb_substr(trim(strip_tags((string) file_get_contents($salida, false, null, 0, 400))), 0, 200) : '';
            @unlink($salida);
            \App\Services\ErrorLogService::registrarManual('Asistente WhatsApp: no se generó el reporte ' . $prep['clave'] . ' (' . $prep['accion']
                . ', código ' . $r['codigo'] . '): ' . ($r['error'] ?: $detalle ?: 'archivo vacío'), ['ruta' => static::class, 'accion' => 'generar']);
            return ['ok' => false, 'ruta' => '', 'error' => 'No se pudo generar el reporte.'];
        }
        if ($bytes > self::MAX_BYTES) {
            @unlink($salida);
            return ['ok' => false, 'ruta' => '', 'error' => 'El archivo es demasiado grande para WhatsApp. Acota el período o descárgalo desde el sistema.'];
        }
        return ['ok' => true, 'ruta' => $salida, 'error' => ''];
    }

    /**
     * Fase 3: ejecuta una acción de un controlador de documento (PDF o correo) como el
     * usuario, en el mismo proceso aparte. $ext: 'pdf' (devuelve la ruta del archivo) o
     * 'json' (devuelve la respuesta decodificada en 'json').
     * @return array{ok:bool, ruta:string, json:?array, error:string}
     */
    public function accionDocumento(string $clase, string $accion, array $params, string $metodo, string $ext, array $usuario, array $empresa): array
    {
        $dir = MVC_ROOT . '/storage/tmp/asistente';
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            return ['ok' => false, 'ruta' => '', 'json' => null, 'error' => 'No se pudo preparar la carpeta temporal.'];
        }
        $salida = $dir . '/' . bin2hex(random_bytes(8)) . '.' . ($ext === 'pdf' ? 'pdf' : 'json');
        $r = ($this->ejecutor)([
            'id_usuario' => (int) $usuario['id'], 'nivel' => (int) $usuario['nivel'], 'nombre' => (string) ($usuario['nombre'] ?? ''),
            'id_empresa' => (int) $empresa['id'], 'ruc_empresa' => (string) ($empresa['ruc'] ?? ''),
            'clase' => $clase, 'accion' => $accion, 'params' => $params, 'metodo' => $metodo, 'salida' => $salida,
        ]);
        $contenido = is_file($salida) ? (string) file_get_contents($salida) : '';
        if ($ext === 'pdf') {
            if ($r['codigo'] !== 0 || !str_starts_with($contenido, '%PDF')) {
                @unlink($salida);
                \App\Services\ErrorLogService::registrarManual('Asistente WhatsApp: no se generó el PDF (' . $accion . ', código ' . $r['codigo'] . '): '
                    . ($r['error'] ?: mb_substr(trim(strip_tags($contenido)), 0, 200) ?: 'archivo vacío'), ['ruta' => static::class, 'accion' => 'pdf_documento']);
                return ['ok' => false, 'ruta' => '', 'json' => null, 'error' => 'No se pudo generar el PDF.'];
            }
            return ['ok' => true, 'ruta' => $salida, 'json' => null, 'error' => ''];
        }
        @unlink($salida);
        // La acción imprime JSON; si antes salió otra cosa (avisos), se toma el último objeto.
        $json = json_decode(trim($contenido), true);
        if (!is_array($json) && ($i = strrpos($contenido, '{"')) !== false) {
            $json = json_decode(substr($contenido, $i), true);
        }
        if ($r['codigo'] !== 0 || !is_array($json)) {
            return ['ok' => false, 'ruta' => '', 'json' => null, 'error' => $r['error'] ?: 'Respuesta no válida.'];
        }
        return ['ok' => true, 'ruta' => '', 'json' => $json, 'error' => ''];
    }

    /** Lanza scripts/asistente_exportar_reporte.php y espera, con tiempo máximo. */
    public function ejecutarProceso(array $job): array
    {
        $dir = MVC_ROOT . '/storage/tmp/asistente';
        $archivoJob = $dir . '/' . bin2hex(random_bytes(8)) . '.json';
        file_put_contents($archivoJob, json_encode($job, JSON_UNESCAPED_UNICODE));
        $php = PHP_SAPI === 'cli' && PHP_BINARY !== '' ? PHP_BINARY : ProcesoSegundoPlano::phpBin();
        $cmd = [$php, MVC_ROOT . '/scripts/asistente_exportar_reporte.php', $archivoJob];
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, MVC_ROOT);
        if (!is_resource($proc)) {
            @unlink($archivoJob);
            return ['codigo' => -1, 'error' => 'No se pudo iniciar el proceso.'];
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $err = '';
        $inicio = microtime(true);
        $codigo = -1;
        while (true) {
            $err .= (string) stream_get_contents($pipes[2]);
            stream_get_contents($pipes[1]);
            $st = proc_get_status($proc);
            if (!$st['running']) {
                $codigo = (int) $st['exitcode'];
                break;
            }
            if (microtime(true) - $inicio > self::MAX_SEGUNDOS) {
                proc_terminate($proc);
                $err .= ' Tiempo máximo superado.';
                $codigo = -2;
                break;
            }
            usleep(150_000);
        }
        $err .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($proc);
        @unlink($archivoJob);
        return ['codigo' => $codigo, 'error' => trim(mb_substr($err, 0, 300))];
    }
}
