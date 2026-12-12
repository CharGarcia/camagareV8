<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\Helpers\IdentificacionTercero;
use App\repositories\modulos\ReporteCarteraRepository;
use App\repositories\modulos\ClienteRepository;
use App\repositories\modulos\ProveedorRepository;
use App\models\Empresa;

class ReporteCarteraController extends BaseModuloController
{
    private ReporteCarteraRepository $repository;
    private const RUTA_MODULO = 'modulos/reporte_cartera';

    protected function getRutaModulo(): string
    {
        return self::RUTA_MODULO;
    }

    public function __construct()
    {
        parent::__construct();
        $this->repository = new ReporteCarteraRepository();
    }

    public function index(): void
    {
        $this->requireLeer();

        // Filtro Vendedor (las dos pestañas, solo con clientes): todos los asesores de la
        // empresa, también los inactivos, que pueden tener facturas en el período.
        $vendedores = $this->vendedoresEmpresa((int) $_SESSION['id_empresa']);

        $this->viewWithLayout('layouts.main', 'modulos/reporte_cartera/index', [
            'vendedores' => $vendedores,
            'tramosOpciones' => \App\Services\modulos\PuntualidadPagoService::TRAMOS_OPCIONES,
            'titulo'     => 'Reporte de Cartera',
            'perm'       => $this->getPermisos(),
            'rutaModulo' => self::RUTA_MODULO,
            'fullWidth'  => true,
            'base'       => BASE_URL,
        ]);
    }

    /** @var array<int, array<int, array{id:int, nombre:string}>> catálogo de vendedores por empresa */
    private array $vendedoresCache = [];

    /** Vendedores de la empresa (activos e inactivos), para el filtro y los rótulos. */
    private function vendedoresEmpresa(int $idEmpresa): array
    {
        return $this->vendedoresCache[$idEmpresa] ??= array_map(
            static fn (array $v): array => ['id' => (int) $v['id'], 'nombre' => (string) $v['nombre']],
            (new \App\repositories\modulos\VendedorRepository())->getListado($idEmpresa, '', 1, 0, 'nombre', 'ASC')['rows'] ?? []
        );
    }

    /** Nombre del vendedor elegido en los filtros, para el PDF y el Excel ('' sin vendedor). */
    private function nombreVendedor(int $idEmpresa, ?int $idVendedor): string
    {
        foreach ($idVendedor ? $this->vendedoresEmpresa($idEmpresa) : [] as $v) {
            if ($v['id'] === $idVendedor) {
                return $v['nombre'];
            }
        }
        return '';
    }

    // ────────────────────────────────────────────────────────────────
    // FILTROS
    // ────────────────────────────────────────────────────────────────
    private function getFiltrosDesdeRequest(): array
    {
        $tipo = strtoupper(trim((string) ($_REQUEST['tipo'] ?? 'CLIENTE')));

        $idsRaw = $_REQUEST['id_entidad'] ?? [];
        if (!is_array($idsRaw)) {
            $idsRaw = $idsRaw !== '' ? [$idsRaw] : [];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $idsRaw))));

        // Número de documento (factura, recibo, compra, saldo inicial...) elegido
        // en el buscador "Documento": limita el estado de cuenta a ese documento
        // y a los abonos que lo cancelan.
        $documento = mb_substr(trim((string) ($_REQUEST['documento'] ?? '')), 0, 60);
        // Pestaña: estado de cuenta (por defecto) o comportamiento de pago (clientes y proveedores).
        $vista = strtoupper(trim((string) ($_REQUEST['vista'] ?? ''))) === self::VISTA_PUNTUALIDAD ? self::VISTA_PUNTUALIDAD : self::VISTA;

        $filtros = [
            'vista'       => $vista,
            'vencimiento' => \App\Services\modulos\PuntualidadPagoService::modo((string) ($_REQUEST['vencimiento'] ?? '')),
            'tipo'        => $tipo === 'PROVEEDOR' ? 'PROVEEDOR' : 'CLIENTE',
            'ids'         => $ids,
            // Sin cliente/proveedor elegido el reporte es de TODOS (los que tienen saldo en el
            // estado de cuenta; los que tienen documentos en el período en comportamiento de
            // pago). Ya no hay casilla «Todos»: elegir a alguien es lo que acota.
            'todos'       => $ids === [],
            'fecha_desde' => trim((string) ($_REQUEST['fecha_desde'] ?? '')),
            'fecha_hasta' => trim((string) ($_REQUEST['fecha_hasta'] ?? '')),
            'documento'   => $documento,
            // Vendedor de la factura o recibo: solo existe del lado cliente.
            'id_vendedor' => $tipo !== 'PROVEEDOR' && (int) ($_REQUEST['id_vendedor'] ?? 0) > 0 ? (int) $_REQUEST['id_vendedor'] : null,
            // Tramos de días del «Cobrado por tramo» (Comportamiento de pago).
            'tramos'      => \App\Services\modulos\PuntualidadPagoService::tramos((string) ($_REQUEST['tramos'] ?? '')),
            // Orden de los clientes/proveedores: por nombre o por saldo (mayor o menor primero).
            // Por días de atraso solo en Comportamiento de pago (el estado de cuenta no los tiene).
            'orden'       => in_array($_REQUEST['orden'] ?? '', self::ORDENES, true)
                && ($vista === self::VISTA_PUNTUALIDAD || !str_starts_with((string) $_REQUEST['orden'], 'ATRASO'))
                ? (string) $_REQUEST['orden'] : 'NOMBRE',
        ];

        // Un filtro oculto con «Personalizar» (empresa o usuario) no filtra: vuelve a su valor
        // por defecto aunque el navegador mande otro (p. ej. un favorito guardado antes).
        $filtros = \App\Services\modulos\ReportePersonalizacionService::crear()
            ->aplicarFiltrosOcultos((int) $_SESSION['id_empresa'], $this->getRutaModulo(), $filtros);

        // PDF / Excel / correo de UNA tarjeta del reporte (botones de su encabezado): no es el
        // filtro del usuario sino la entidad de esa tarjeta, así que rige aunque el filtro
        // «entidad» esté oculto. Sin ocultos coincide con id_entidad[] (lo manda igual).
        $idAccion = (int) ($_REQUEST['id_entidad_accion'] ?? 0);
        if ($idAccion > 0) {
            $filtros['ids']   = [$idAccion];
            $filtros['todos'] = false;
        }

        // Con un documento elegido se muestra su HISTORIAL COMPLETO —el documento y todos
        // sus cobros/pagos, retenciones y notas de crédito/débito, sean de la fecha que
        // sean—, así que el rango de fechas no aplica. Aquí, y no solo en la pantalla,
        // para que valga igual en el PDF, el Excel y el correo. Después de los filtros
        // ocultos: si «Documento» está oculto, el rango de fechas vuelve a regir.
        if ($filtros['documento'] !== '') {
            $filtros['fecha_desde'] = '';
            $filtros['fecha_hasta'] = '';
        }

        return $filtros;
    }

    private const ORDENES = ['NOMBRE', 'SALDO_DESC', 'SALDO_ASC', 'ATRASO_DESC', 'ATRASO_ASC'];

    /**
     * Orden por días de atraso de los documentos de Comportamiento de pago: mayor (o menor)
     * atraso primero; los que no tienen atraso (pendientes al día) siempre al final. A igual
     * atraso, por tercero y fecha de emisión.
     */
    private static function ordenarPorAtraso(array $docs, string $orden): array
    {
        $desc = $orden === 'ATRASO_DESC';
        usort($docs, static function (array $a, array $b) use ($desc): int {
            $x = $a['dias_atraso']; $y = $b['dias_atraso'];
            if ($x === null || $y === null) {
                $c = ($x === null) <=> ($y === null);
            } else {
                $c = $desc ? $y <=> $x : $x <=> $y;
            }
            return $c ?: [(string) ($a['tercero'] ?? ''), $a['fecha_emision']] <=> [(string) ($b['tercero'] ?? ''), $b['fecha_emision']];
        });
        return $docs;
    }

    /** Atraso que representa a un tercero al ordenar: el mayor (o el menor) de sus documentos. */
    private static function atrasoTercero(array $bloque, string $orden): ?int
    {
        $xs = array_values(array_filter(array_column($bloque['documentos'], 'dias_atraso'), static fn ($x): bool => $x !== null));
        return $xs ? ($orden === 'ATRASO_DESC' ? max($xs) : min($xs)) : null;
    }

    /**
     * Ordena clientes/proveedores por nombre o por saldo; a igual saldo, por nombre.
     * $saldo y $nombre sacan cada valor del elemento (ledger o bloque).
     */
    private static function ordenarTerceros(array $items, string $orden, callable $saldo, callable $nombre): array
    {
        usort($items, static function (array $a, array $b) use ($orden, $saldo, $nombre): int {
            $c = match ($orden) {
                'SALDO_DESC' => round($saldo($b), 2) <=> round($saldo($a), 2),
                'SALDO_ASC'  => round($saldo($a), 2) <=> round($saldo($b), 2),
                default      => 0,
            };
            return $c !== 0 ? $c : strcasecmp((string) $nombre($a), (string) $nombre($b));
        });
        return $items;
    }

    /**
     * IDs de entidad a incluir: la selección manual, o —si "todos" está
     * activo— todos los clientes/proveedores con saldo pendiente a la fecha
     * de corte (una sola consulta agregada, no una por entidad).
     */
    private function resolverIds(int $idEmpresa, array $filtros): array
    {
        if (!$filtros['todos']) {
            // Si el usuario eligió a mano las dos fichas del mismo tercero (cédula y RUC),
            // se deja una sola: construirLedger() ya abarca las dos y de lo contrario
            // saldría el mismo estado de cuenta repetido.
            $ids = $this->unaEntidadPorTercero($idEmpresa, $filtros['tipo'], $filtros['ids']);
            return $this->soloEntidadesPropias($idEmpresa, $filtros['tipo'], $ids);
        }

        $fechaHasta = $filtros['fecha_hasta'] !== '' ? $filtros['fecha_hasta'] : null;
        $rows = $filtros['tipo'] === 'PROVEEDOR'
            ? $this->repository->getProveedoresConSaldoPendiente($idEmpresa, $fechaHasta)
            : $this->repository->getClientesConSaldoPendiente($idEmpresa, $fechaHasta);

        return $this->soloEntidadesPropias($idEmpresa, $filtros['tipo'], array_map(fn($r) => (int) $r['id'], $rows));
    }

    /**
     * Registros propios (§6) en este reporte: quien NO tiene acceso total ('t')
     * solo consulta el estado de cuenta de los clientes/proveedores con los que
     * él trabajó (los que tienen al menos un documento suyo).
     *
     * El estado de cuenta en sí sale COMPLETO, con todos los movimientos del
     * tercero: es su saldo real, tiene que cuadrar con Cuentas por Cobrar/Pagar y
     * es lo que se le envía por correo. Recortarlo a "lo que yo registré" daría un
     * saldo que no existe. Como punto único, esto cubre la pantalla, el PDF, el
     * Excel y el envío por correo, que parten todos de construirLedgers().
     *
     * @param  int[] $ids
     * @return int[]
     */
    /**
     * Lo mismo, aplicado a las filas de un buscador (clientes/proveedores): deja
     * solo las fichas con las que el usuario trabajó, conservando el orden.
     *
     * @param  array<int, array<string, mixed>> $filas
     * @return array<int, array<string, mixed>>
     */
    private function soloFichasPropias(int $idEmpresa, string $tipo, array $filas): array
    {
        if (!$filas) {
            return $filas;
        }
        $permitidos = array_flip($this->soloEntidadesPropias(
            $idEmpresa,
            $tipo,
            array_map(static fn ($f) => (int) ($f['id'] ?? 0), $filas)
        ));
        return array_values(array_filter($filas, static fn ($f) => isset($permitidos[(int) ($f['id'] ?? 0)])));
    }

    private function soloEntidadesPropias(int $idEmpresa, string $tipo, array $ids): array
    {
        $perm = $this->getPermisos();
        if (!empty($perm['todo']) || !$ids) {
            return $ids; // ve toda la empresa (incluye nivel 3)
        }
        return $this->repository->filtrarEntidadesConDocumentosDe(
            $idEmpresa,
            $tipo,
            $ids,
            (int) ($_SESSION['id_usuario'] ?? 0)
        );
    }

    /**
     * Deja una sola ficha por tercero real dentro de una selección manual, quedándose con
     * la primera de cada grupo. Evita que el mismo estado de cuenta se pinte dos veces
     * cuando el usuario elige la ficha de la cédula y la del RUC.
     *
     * @param  int[] $ids
     * @return int[]
     */
    private function unaEntidadPorTercero(int $idEmpresa, string $tipo, array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (count($ids) < 2) {
            return $ids;
        }
        $out = [];
        $vistos = [];
        $entidades = $this->repository->getEntidadesPorIds($idEmpresa, $tipo, $ids); // una consulta para todas
        foreach ($ids as $id) {
            $ent = $entidades[$id] ?? null;
            $clave = IdentificacionTercero::claveGrupo($ent['identificacion'] ?? null, 'id:' . $id);
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $out[] = $id;
        }
        return $out;
    }

    /**
     * Una fila por tercero real en el resultado de un buscador, recortada a $limite.
     * Entre la cédula y el RUC gana la primera que llegue en el orden del listado.
     *
     * @param  array<int, array<string, mixed>> $filas
     * @return array<int, array<string, mixed>>
     */
    private function unaFichaPorTercero(array $filas, int $limite): array
    {
        $out = [];
        $vistos = [];
        foreach ($filas as $fila) {
            $clave = IdentificacionTercero::claveGrupo(
                isset($fila['identificacion']) ? (string) $fila['identificacion'] : null,
                'id:' . (int) ($fila['id'] ?? 0)
            );
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $out[] = $fila;
            if (count($out) >= $limite) {
                break;
            }
        }
        return $out;
    }

    private function etiquetaEntidad(string $tipo): string
    {
        return $tipo === 'PROVEEDOR' ? 'Proveedor' : 'Cliente';
    }

    // ────────────────────────────────────────────────────────────────
    // PERSONALIZACIÓN POR EMPRESA (botón «Personalizar»)
    // Catálogo: App\Helpers\ColumnasReporte ('modulos/reporte_cartera', vista ESTADO).
    // Pantalla, Excel y PDF se pintan recorriendo las columnas visibles de cada medio.
    // ────────────────────────────────────────────────────────────────
    private const VISTA = 'ESTADO';
    private const VISTA_PUNTUALIDAD = 'PUNTUALIDAD';

    /**
     * Columnas visibles en cada medio ('pantalla', 'excel', 'pdf': clave => definición) y
     * orientación del PDF ('horizontal'), según la personalización de la empresa.
     */
    private function columnasReporte(int $idEmpresa, string $vista = self::VISTA): array
    {
        return \App\Services\modulos\ReportePersonalizacionService::crear()
            ->resolver($idEmpresa, self::RUTA_MODULO, $vista);
    }

    /** Valor de cada columna de un movimiento, por clave del catálogo (importes: float o null). */
    private function valoresMovimiento(array $m): array
    {
        if (!empty($m['es_saldo_anterior'])) {
            return [
                'tercero' => (string) ($m['tercero'] ?? ''), 'fecha' => '', 'tipo' => '', 'documento' => '',
                'detalle' => 'Saldo anterior', 'deuda' => null, 'abono' => null, 'saldo' => (float) $m['saldo'],
            ];
        }
        $monto = (float) $m['monto'];
        return [
            'tercero'   => (string) ($m['tercero'] ?? ''),
            'fecha'     => date('d-m-Y', strtotime((string) $m['fecha'])),
            'tipo'      => ucfirst(strtolower(str_replace('_', ' ', (string) $m['origen']))),
            'documento' => (string) ($m['numero_documento'] ?? ''),
            'detalle'   => (string) ($m['detalle'] ?? ''),
            'deuda'     => $m['tipo_movimiento'] === 'CARGO' ? $monto : null,
            'abono'     => $m['tipo_movimiento'] === 'ABONO' ? $monto : null,
            'saldo'     => (float) $m['saldo'],
        ];
    }

    /** Claves de las columnas descriptivas (las que no son importes), en su orden. */
    private static function clavesDescriptivas(array $columnas): array
    {
        return array_keys(array_filter($columnas, static fn (array $c): bool => $c['suma'] === null));
    }

    // ────────────────────────────────────────────────────────────────
    // CONSTRUCCIÓN DE LOS ESTADOS DE CUENTA (uno por entidad seleccionada)
    // ────────────────────────────────────────────────────────────────
    /**
     * Un estado de cuenta por cada tercero seleccionado, todos resueltos POR LOTE: una
     * consulta trae los movimientos y el saldo anterior de todos (antes eran dos consultas
     * pesadas por cada cliente/proveedor, y con "Todos" el reporte tardaba minutos).
     *
     * El movimiento de cada tercero se arma sobre todas sus fichas —el mismo contribuyente
     * puede estar registrado dos veces, una con la cédula y otra con el RUC (esa cédula +
     * '001')—, así que el kardex sale completo en una sola sección en vez de partido en dos
     * con saldos que no cuadran. La cabecera es la de la ficha elegida, que es la que el
     * buscador mostró.
     */
    private function construirLedgers(int $idEmpresa, array $filtros): array
    {
        $ids = $this->resolverIds($idEmpresa, $filtros);
        if (!$ids) {
            return [];
        }
        $tipo      = $filtros['tipo'];
        $entidades = $this->repository->getEntidadesPorIds($idEmpresa, $tipo, $ids);
        $ids       = array_values(array_filter($ids, static fn (int $id): bool => isset($entidades[$id])));
        if (!$ids) {
            return [];
        }
        $grupos = $this->repository->gruposDeEntidades($idEmpresa, $tipo, $ids);
        $fichas = $grupos ? array_merge(...array_values($grupos)) : [];

        $estados = $this->repository->getEstadosCuenta(
            $idEmpresa,
            $tipo,
            $fichas,
            $filtros['fecha_desde'] !== '' ? $filtros['fecha_desde'] : null,
            $filtros['fecha_hasta'] !== '' ? $filtros['fecha_hasta'] : null,
            ($filtros['documento'] ?? '') !== '' ? $filtros['documento'] : null,
            $filtros['id_vendedor'] ?? null
        );

        $ledgers = [];
        foreach ($ids as $id) {
            $saldoAnterior = 0.0;
            $movimientos   = [];
            $conDatos      = 0;
            foreach ($grupos[$id] ?? [$id] as $ficha) {
                if (!isset($estados[$ficha])) {
                    continue;
                }
                $saldoAnterior += $estados[$ficha]['saldo_anterior'];
                if ($estados[$ficha]['movimientos']) {
                    $movimientos = $movimientos ? array_merge($movimientos, $estados[$ficha]['movimientos']) : $estados[$ficha]['movimientos'];
                    $conDatos++;
                }
            }
            // Dos fichas con movimientos: se intercalan con el orden del kardex
            // (fecha, cargos antes que abonos, id del documento).
            if ($conDatos > 1) {
                usort($movimientos, static fn (array $a, array $b): int
                    => [$a['fecha'], -(int) $a['signo'], (int) $a['id_orden']] <=> [$b['fecha'], -(int) $b['signo'], (int) $b['id_orden']]);
            }
            // Con «Todos» y un vendedor, fuera los clientes sin nada de ese vendedor.
            if ($filtros['todos'] && !empty($filtros['id_vendedor']) && !$movimientos && abs($saldoAnterior) < 0.005) {
                continue;
            }
            $ledgers[] = $this->armarLedger($entidades[$id], $saldoAnterior, $movimientos);
        }
        // Con la selección manual y orden por nombre se respeta el orden en que se eligieron.
        if ($filtros['todos'] || ($filtros['orden'] ?? 'NOMBRE') !== 'NOMBRE') {
            $ledgers = self::ordenarTerceros($ledgers, $filtros['orden'] ?? 'NOMBRE',
                static fn (array $l): float => (float) $l['saldo_final'],
                static fn (array $l): string => (string) ($l['entidad']['nombre'] ?? ''));
        }
        return $ledgers;
    }

    /** Saldo corriente y totales del estado de cuenta de un tercero. */
    private function armarLedger(array $entidad, float $saldoAnterior, array $movimientos): array
    {
        $saldo = $saldoAnterior;
        $totalCargos = 0.0;
        $totalAbonos = 0.0;
        foreach ($movimientos as &$m) {
            $monto = (float) $m['monto'];
            if ($m['tipo_movimiento'] === 'CARGO') {
                $saldo += $monto;
                $totalCargos += $monto;
            } else {
                $saldo -= $monto;
                $totalAbonos += $monto;
            }
            $m['saldo'] = $saldo;
        }
        unset($m);

        return [
            'entidad'        => $entidad,
            'saldo_anterior' => $saldoAnterior,
            'movimientos'    => $movimientos,
            'total_cargos'   => $totalCargos,
            'total_abonos'   => $totalAbonos,
            'saldo_final'    => $saldo,
        ];
    }

    /**
     * Sin tercero elegido («todos»), el estado de cuenta sale en UNA sola lista: los
     * movimientos de todos, ordenados por nombre o saldo, con la columna del cliente/proveedor. Cada
     * uno abre con su fila «Saldo anterior» (si tiene) y su saldo corre solo sobre sus
     * propios movimientos; los totales son la suma de todos.
     */
    private function unirLedgers(array $ledgers): array
    {
        // Ya vienen ordenados por construirLedgers() (nombre o saldo, según el filtro Orden).
        $movs = [];
        $tot  = ['saldo_anterior' => 0.0, 'total_cargos' => 0.0, 'total_abonos' => 0.0, 'saldo_final' => 0.0];
        foreach ($ledgers as $l) {
            $nombre = (string) ($l['entidad']['nombre'] ?? '');
            if (abs($l['saldo_anterior']) >= 0.005) {
                $movs[] = ['es_saldo_anterior' => true, 'tercero' => $nombre, 'saldo' => $l['saldo_anterior']];
            }
            foreach ($l['movimientos'] as $m) {
                $movs[] = ['tercero' => $nombre] + $m;
            }
            foreach ($tot as $k => $v) {
                $tot[$k] = $v + $l[$k];
            }
        }
        return ['entidad' => ['id' => 0, 'nombre' => '', 'identificacion' => '', 'email' => '', 'terceros' => count($ledgers), 'unido' => true], 'movimientos' => $movs] + $tot;
    }

    /** Columnas del estado de cuenta en un medio; en la lista única, primero el tercero. */
    private function columnasEstado(int $idEmpresa, string $medio, string $tipo, bool $conTercero): array
    {
        $cols = $this->columnasReporte($idEmpresa)[$medio];
        if ($conTercero) {
            $t = $tipo === 'PROVEEDOR' ? 'Proveedor' : 'Cliente';
            $cols = ['tercero' => ['titulo' => $t, 'corto' => $t, 'excel' => [$t], 'alinear' => 'izq', 'ancho' => 20, 'suma' => null]] + $cols;
        }
        return $cols;
    }

    private function calcularEstadisticas(array $ledgers): array
    {
        $totalCargos = 0.0;
        $totalAbonos = 0.0;
        $totalSaldo  = 0.0;
        foreach ($ledgers as $l) {
            $totalCargos += $l['total_cargos'];
            $totalAbonos += $l['total_abonos'];
            $totalSaldo  += $l['saldo_final'];
        }

        return [
            'entidades'    => count($ledgers),
            'total_cargos' => $totalCargos,
            'total_abonos' => $totalAbonos,
            'saldo_total'  => $totalSaldo,
        ];
    }

    private function formatearRango(array $filtros): string
    {
        if (($filtros['documento'] ?? '') !== '') {
            return 'Historial completo del documento';
        }
        $d = $filtros['fecha_desde'];
        $h = $filtros['fecha_hasta'];
        if ($d !== '' && $h !== '') return date('d-m-Y', strtotime($d)) . ' al ' . date('d-m-Y', strtotime($h));
        if ($d !== '') return 'Desde ' . date('d-m-Y', strtotime($d));
        if ($h !== '') return 'Hasta ' . date('d-m-Y', strtotime($h));
        return 'Todas las fechas';
    }

    /**
     * Documentos (cargos) de las entidades seleccionadas, para el buscador
     * del filtro "Documento". Sin entidad seleccionada y sin "Todos" no hay
     * nada que listar: el documento se busca en base al cliente/proveedor.
     */
    public function getDocumentosAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $filtros   = $this->getFiltrosDesdeRequest();
            $q         = mb_substr(trim((string) ($_REQUEST['q'] ?? '')), 0, 60);

            // Sin cliente/proveedor elegido (o con "Todos") se busca entre los documentos de
            // TODA la empresa: al elegir uno, la pantalla fija a su dueño. Ahí se pide
            // escribir parte del número, para no listar y ordenar todos los documentos de la
            // empresa en cada foco del campo.
            $sinEntidad = empty($filtros['ids']) || $filtros['todos'];
            if ($sinEntidad && mb_strlen(preg_replace('/[\s-]/', '', $q) ?? '') < 3) {
                echo json_encode(['ok' => true, 'data' => [], 'mensaje' => 'Escriba al menos 3 caracteres del número del documento.']);
                exit;
            }

            // Sobre todas las fichas del tercero: el documento buscado puede estar
            // registrado bajo la cédula aunque el usuario haya elegido el RUC.
            $idsDoc = $sinEntidad
                ? []
                : $this->repository->expandirEntidades($idEmpresa, $filtros['tipo'], $filtros['ids']);
            // Registros propios (§6): quien no tiene acceso total solo encuentra documentos de
            // los clientes/proveedores con los que trabajó. Se pide holgado y se recorta.
            $propios = $sinEntidad && empty($this->getPermisos()['todo']);
            $rows = $this->repository->getDocumentosEntidad($idEmpresa, $filtros['tipo'], $idsDoc, $q, $propios ? 100 : 20);
            if ($propios && $rows) {
                $permitidos = array_flip($this->soloEntidadesPropias(
                    $idEmpresa,
                    $filtros['tipo'],
                    array_values(array_unique(array_map(static fn ($r) => (int) $r['id_entidad'], $rows)))
                ));
                $rows = array_slice(array_values(array_filter($rows, static fn ($r) => isset($permitidos[(int) $r['id_entidad']]))), 0, 20);
            }
            $data = array_map(fn($r) => [
                'numero'     => (string) $r['numero'],
                'origen'     => ucfirst(strtolower(str_replace('_', ' ', (string) $r['origen']))),
                'fecha'      => !empty($r['fecha']) ? date('d-m-Y', strtotime((string) $r['fecha'])) : '',
                'total'      => number_format((float) $r['total'], 2),
                'entidad'    => (string) ($r['nombre_entidad'] ?? ''),
                'id_entidad' => (int) ($r['id_entidad'] ?? 0),
            ], $rows);

            echo json_encode(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'data' => [], 'error' => $e->getMessage()]);
        }
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // GENERAR (AJAX)
    // ────────────────────────────────────────────────────────────────
    public function generarAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        // Suelta el candado de la sesión: si el usuario cancela la generación y vuelve a
        // presionar Mostrar, la nueva consulta no espera a que termine la anterior.
        session_write_close();

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $filtros = $this->getFiltrosDesdeRequest();

            if ($filtros['vista'] === self::VISTA_PUNTUALIDAD) {
                echo json_encode($this->respuestaPuntualidad($idEmpresa, $filtros));
                exit;
            }

            if (empty($filtros['ids']) && !$filtros['todos']) {
                echo json_encode([
                    'ok'    => true,
                    'html'  => '<div class="text-center text-muted py-5"><i class="bi bi-funnel fs-3 d-block mb-2"></i>Seleccione al menos un ' . $this->etiquetaEntidad($filtros['tipo']) . ' para generar el estado de cuenta.</div>',
                    'stats' => ['entidades' => 0, 'total_cargos' => 0, 'total_abonos' => 0, 'saldo_total' => 0],
                ]);
                exit;
            }

            $ledgers = $this->construirLedgers($idEmpresa, $filtros);
            $stats   = $this->calcularEstadisticas($ledgers);

            ob_start();
            if (empty($ledgers)) {
                $mensaje = $filtros['todos']
                    ? 'No hay ' . strtolower($this->etiquetaEntidad($filtros['tipo'])) . 's con saldo pendiente a la fecha de corte seleccionada.'
                    : 'No se encontraron datos para la selección actual.';
                echo '<div class="text-center text-muted py-5"><i class="bi bi-inbox fs-3 d-block mb-2"></i>' . htmlspecialchars($mensaje) . '</div>';
            } else {
                $columnas = $this->columnasEstado($idEmpresa, 'pantalla', $filtros['tipo'], $filtros['todos']);
                foreach ($filtros['todos'] ? [$this->unirLedgers($ledgers)] : $ledgers as $ledger) {
                    echo $this->renderSeccionScreen($ledger, $filtros['tipo'], $filtros['documento'] ?? '', $columnas, $filtros);
                }
            }
            $html = (string) ob_get_clean();

            echo json_encode(['ok' => true, 'html' => $html, 'stats' => $stats]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Tarjeta del estado de cuenta de una entidad. `$columnas` son las visibles en pantalla
     * (clave => definición del catálogo): se pinta una celda por clave.
     */
    private function renderSeccionScreen(array $ledger, string $tipo, string $documento, array $columnas, array $filtros = []): string
    {
        $e = $ledger['entidad'];
        $etiqueta = $this->etiquetaEntidad($tipo);
        $deudor = $ledger['saldo_final'] > 0.005;
        $idEntidad = (int) ($e['id'] ?? 0);
        $emailEntidad = (string) ($e['email'] ?? '');
        $unido = !empty($e['unido']);

        $nCols    = count($columnas);
        $conSaldo = isset($columnas['saldo']);
        // La etiqueta TOTALES ocupa las columnas descriptivas; los importes van al final.
        $nLider   = count(self::clavesDescriptivas($columnas));
        // Clases de las celdas de cada columna (las mismas de siempre).
        $clases = [
            'tercero' => 'small text-nowrap', 'fecha' => 'small text-nowrap', 'tipo' => 'small', 'documento' => 'small', 'detalle' => 'small',
            'deuda' => 'text-end small text-danger', 'abono' => 'text-end small text-success', 'saldo' => 'text-end small fw-bold',
        ];

        ob_start();
        ?>
        <div class="card border-0 shadow-sm rounded-3 mb-3">
            <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <?php if ($unido): ?>
                    <span class="fw-bold"><?= htmlspecialchars($this->rotuloTodos($e, $tipo)) ?></span>
                    <small class="text-muted d-block">
                        Una sola lista, ordenada <?= htmlspecialchars($this->textoOrden($filtros)) ?>; el saldo corre por cada uno
                    <?php else: ?>
                    <span class="fw-bold"><?= htmlspecialchars($e['nombre'] ?? '') ?></span>
                    <small class="text-muted d-block">
                        <?= htmlspecialchars($etiqueta) ?> · <?= htmlspecialchars($e['identificacion'] ?? '') ?>
                        <?= $emailEntidad !== '' ? ' · ' . htmlspecialchars($emailEntidad) : '' ?>
                    <?php endif; ?>
                        <?= $documento !== '' ? ' · <span class="badge bg-info bg-opacity-10 text-info border border-info">Historial completo del documento ' . htmlspecialchars($documento) . '</span>' : '' ?>
                    </small>
                </div>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge <?= $deudor ? 'bg-danger' : 'bg-success' ?> bg-opacity-10 <?= $deudor ? 'text-danger' : 'text-success' ?> border <?= $deudor ? 'border-danger' : 'border-success' ?>">
                        Saldo: $<?= number_format($ledger['saldo_final'], 2) ?>
                    </span>
                    <!-- Acciones del estado de cuenta de ESTA entidad, con el diseño de los demás reportes -->
                    <div class="btn-group btn-group-sm" role="group" aria-label="Acciones">
                        <button type="button" class="btn btn-outline-danger" onclick="window.RC_exportarPDF(<?= $idEntidad ?>)" title="Descargar PDF">
                            <i class="bi bi-file-earmark-pdf"></i> PDF
                        </button>
                        <button type="button" class="btn btn-outline-success" onclick="window.RC_exportarExcel(<?= $idEntidad ?>)" title="Descargar Excel">
                            <i class="bi bi-file-earmark-spreadsheet"></i> Excel
                        </button>
                        <button type="button" class="btn btn-outline-primary" onclick="window.RC_abrirModalCorreo(<?= $idEntidad ?>, <?= htmlspecialchars(json_encode($emailEntidad), ENT_QUOTES) ?>)" title="Enviar por correo">
                            <i class="bi bi-envelope"></i> Correo
                        </button>
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0 align-middle rc-tabla">
                        <thead class="table-light">
                            <tr class="text-secondary small">
                                <?php foreach ($columnas as $col): ?>
                                    <th<?= $col['alinear'] === 'der' ? ' class="text-end"' : '' ?>><?= htmlspecialchars($col['titulo']) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$unido): ?>
                            <tr class="table-light">
                                <?php if ($conSaldo): ?>
                                    <td colspan="<?= $nCols - 1 ?>" class="fw-bold small">Saldo Anterior</td>
                                    <td class="text-end fw-bold small"><?= number_format($ledger['saldo_anterior'], 2) ?></td>
                                <?php else: // sin la columna Saldo, el saldo anterior va junto a su etiqueta ?>
                                    <td colspan="<?= $nCols ?>" class="fw-bold small">Saldo Anterior: <?= number_format($ledger['saldo_anterior'], 2) ?></td>
                                <?php endif; ?>
                            </tr>
                            <?php endif; ?>
                            <?php if (empty($ledger['movimientos'])): ?>
                                <tr><td colspan="<?= $nCols ?>" class="text-center text-muted py-3">Sin movimientos en el período seleccionado.</td></tr>
                            <?php else: foreach ($ledger['movimientos'] as $m): $v = $this->valoresMovimiento($m); ?>
                                <tr<?= !empty($m['es_saldo_anterior']) ? ' class="table-light fw-bold"' : '' ?>>
                                    <?php foreach ($columnas as $clave => $col): ?>
                                        <td class="<?= $clases[$clave] ?? 'small' ?>"><?= $col['suma'] !== null
                                            ? ($v[$clave] !== null ? number_format($v[$clave], 2) : '')
                                            : htmlspecialchars((string) $v[$clave]) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                        <?php if ($nLider < $nCols): // sin importes visibles no hay fila de totales ?>
                        <tfoot>
                            <tr class="table-secondary">
                                <th colspan="<?= $nLider ?>" class="text-end small">TOTALES:</th>
                                <?php foreach ($columnas as $clave => $col): if ($col['suma'] === null) continue; ?>
                                    <th class="<?= $clave === 'saldo' ? 'text-end small' : $clases[$clave] ?>"><?= $clave === 'saldo' ? '$' : '' ?><?= number_format((float) $ledger[$col['suma']], 2) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    // ────────────────────────────────────────────────────────────────
    // COMPORTAMIENTO DE PAGO (pestaña: puntualidad de clientes y proveedores)
    // Cálculo: App\Services\modulos\PuntualidadPagoService. Columnas: vista PUNTUALIDAD del
    // catálogo ColumnasReporte. Siempre CLIENTE.
    // ────────────────────────────────────────────────────────────────

    /**
     * Un bloque por cliente o proveedor con sus documentos analizados y su resumen. Con
     * proveedores mide qué tan puntual es la empresa al pagarles.
     *
     * Selección manual: los elegidos (una ficha por tercero, registros propios).
     * "Todos": todo tercero con documentos emitidos en el período (no solo los que deben).
     * Como en el estado de cuenta, las dos fichas del mismo contribuyente (cédula y RUC)
     * salen juntas, bajo la ficha elegida (o la primera que aparezca con "Todos").
     */
    private function construirPuntualidad(int $idEmpresa, array $filtros): array
    {
        $fd  = $filtros['fecha_desde'] !== '' ? $filtros['fecha_desde'] : null;
        $fh  = $filtros['fecha_hasta'] !== '' ? $filtros['fecha_hasta'] : null;
        $doc = ($filtros['documento'] ?? '') !== '' ? $filtros['documento'] : null;
        $tipo = $filtros['tipo'];

        if ($filtros['todos']) {
            $docs = $this->documentosPuntualidad($idEmpresa, $tipo, null, $fd, $fh, $doc, $filtros['id_vendedor'] ?? null);
            $candidatos = array_values(array_unique(array_map(static fn (array $d): int => (int) $d['id_entidad'], $docs)));
            $candidatos = $this->soloEntidadesPropias($idEmpresa, $tipo, $candidatos);
            $grupos = $this->repository->gruposDeEntidades($idEmpresa, $tipo, $candidatos);
        } else {
            $candidatos = $this->resolverIds($idEmpresa, $filtros);
            if (!$candidatos) {
                return [];
            }
            $grupos = $this->repository->gruposDeEntidades($idEmpresa, $tipo, $candidatos);
            $fichas = $grupos ? array_merge(...array_values($grupos)) : $candidatos;
            $docs   = $this->documentosPuntualidad($idEmpresa, $tipo, $fichas, $fd, $fh, $doc, $filtros['id_vendedor'] ?? null);
        }

        // Ficha → tercero bajo el que se muestra.
        $ids = [];
        $rep = [];
        foreach ($candidatos as $id) {
            if (isset($rep[$id])) {
                continue;
            }
            $ids[] = $id;
            foreach ($grupos[$id] ?? [$id] as $ficha) {
                $rep[(int) $ficha] ??= $id;
            }
        }
        if (!$ids) {
            return [];
        }

        $porCliente = [];
        foreach ($docs as $d) {
            $id = $rep[(int) $d['id_entidad']] ?? null;
            if ($id !== null) {
                $porCliente[$id][] = $d;
            }
        }

        $entidades = $this->repository->getEntidadesPorIds($idEmpresa, $tipo, $ids);
        $servicio  = new \App\Services\modulos\PuntualidadPagoService();
        $bloques   = [];
        foreach ($ids as $id) {
            if (!isset($entidades[$id]) || ($filtros['todos'] && empty($porCliente[$id]))) {
                continue;
            }
            $bloques[] = ['entidad' => $entidades[$id]] + $servicio->analizar($porCliente[$id] ?? [], $filtros['vencimiento'], null, $filtros['tramos']);
        }
        $orden = $filtros['orden'] ?? 'NOMBRE';
        if (str_starts_with($orden, 'ATRASO')) {
            // Documentos de cada tercero por atraso, y los terceros por su atraso mayor/menor.
            foreach ($bloques as &$b) {
                $b['documentos'] = self::ordenarPorAtraso($b['documentos'], $orden);
            }
            unset($b);
            usort($bloques, static function (array $a, array $b) use ($orden): int {
                $x = self::atrasoTercero($a, $orden); $y = self::atrasoTercero($b, $orden);
                $c = ($x === null || $y === null) ? (($x === null) <=> ($y === null))
                    : ($orden === 'ATRASO_DESC' ? $y <=> $x : $x <=> $y);
                return $c ?: strcasecmp((string) ($a['entidad']['nombre'] ?? ''), (string) ($b['entidad']['nombre'] ?? ''));
            });
        } elseif ($filtros['todos'] || $orden !== 'NOMBRE') {
            $bloques = self::ordenarTerceros($bloques, $orden,
                static fn (array $b): float => (float) $b['resumen']['total_saldo'],
                static fn (array $b): string => (string) ($b['entidad']['nombre'] ?? ''));
        }
        return $bloques;
    }

    /**
     * Sin tercero elegido («todos»), una sola lista: los documentos de todos los clientes (o
     * proveedores) en una tabla, con la columna del tercero, ordenados por nombre y luego como
     * los entrega el repositorio (fecha de emisión). Resumen y totales sobre toda la lista.
     */
    private function unirPuntualidad(array $bloques, string $orden = 'NOMBRE'): array
    {
        $docs = [];
        foreach ($bloques as $b) {
            $nombre = (string) ($b['entidad']['nombre'] ?? '');
            foreach ($b['documentos'] as $d) {
                $docs[] = ['tercero' => $nombre] + $d;
            }
        }
        return [
            'entidad'    => ['id' => 0, 'nombre' => '', 'identificacion' => '', 'terceros' => count($bloques)],
            // Por atraso, la lista única se ordena documento por documento (no por tercero).
            'documentos' => str_starts_with($orden, 'ATRASO') ? self::ordenarPorAtraso($docs, $orden) : $docs,
            'resumen'    => (new \App\Services\modulos\PuntualidadPagoService())->resumen($docs),
        ];
    }

    /** «por cliente», «por mayor saldo», «por menor saldo». */
    private function textoOrden(array $filtros): string
    {
        return match ($filtros['orden'] ?? 'NOMBRE') {
            'SALDO_DESC' => 'por mayor saldo',
            'SALDO_ASC'  => 'por menor saldo',
            'ATRASO_DESC' => 'por mayor atraso',
            'ATRASO_ASC'  => 'por menor atraso',
            default      => 'por ' . ($filtros['tipo'] === 'PROVEEDOR' ? 'proveedor' : 'cliente'),
        };
    }

    /** Rótulo de la lista única: «Todos los clientes (25)». */
    private function rotuloTodos(array $entidad, string $tipo): string
    {
        return 'Todos los ' . ($tipo === 'PROVEEDOR' ? 'proveedores' : 'clientes') . ' (' . (int) ($entidad['terceros'] ?? 0) . ')';
    }

    /** Respuesta de generarAjax para la pestaña Comportamiento de pago. */
    private function respuestaPuntualidad(int $idEmpresa, array $filtros): array
    {
        $servicio = new \App\Services\modulos\PuntualidadPagoService();
        if (empty($filtros['ids']) && !$filtros['todos']) {
            return [
                'ok'    => true,
                'html'  => '<div class="text-center text-muted py-5"><i class="bi bi-funnel fs-3 d-block mb-2"></i>Seleccione al menos un ' . $this->etiquetaEntidad($filtros['tipo']) . ' para ver el comportamiento de pago.</div>',
                'stats' => $servicio->resumenGeneral([]),
            ];
        }

        $bloques = $this->construirPuntualidad($idEmpresa, $filtros);
        $stats   = $servicio->resumenGeneral(array_column($bloques, 'resumen'));

        if (!$bloques) {
            $html = '<div class="text-center text-muted py-5"><i class="bi bi-inbox fs-3 d-block mb-2"></i>'
                  . ($filtros['todos'] ? 'No hay ' . ($filtros['tipo'] === 'PROVEEDOR' ? 'proveedores' : 'clientes') . ' con documentos en el período seleccionado.' : 'No se encontraron datos para la selección actual.')
                  . '</div>';
        } else {
            $columnas = $this->columnasPuntualidad($idEmpresa, $filtros['tipo'], 'pantalla', $filtros['tramos'], $filtros['todos']);
            $html = '';
            foreach ($filtros['todos'] ? [$this->unirPuntualidad($bloques, $filtros['orden'])] : $bloques as $b) {
                $html .= $this->renderPuntualidadScreen($b, $filtros, $columnas);
            }
        }
        return ['ok' => true, 'html' => $html, 'stats' => $stats];
    }

    private const TIPOS_DOC_PUNTUALIDAD = [
        'FACTURA' => 'Factura', 'RECIBO' => 'Recibo', 'SALDO_INICIAL' => 'Saldo inicial',
        'COMPRA' => 'Compra', 'LIQUIDACION' => 'Liquidación', 'IMPORTACION' => 'Factura exterior',
    ];

    /** Documentos con sus abonos, del lado cliente o proveedor. */
    private function documentosPuntualidad(int $idEmpresa, string $tipo, ?array $fichas, ?string $fd, ?string $fh, ?string $doc, ?int $idVendedor = null): array
    {
        return $tipo === 'PROVEEDOR'
            ? $this->repository->getDocumentosPuntualidadProveedor($idEmpresa, $fichas, $fd, $fh, $doc)
            : $this->repository->getDocumentosPuntualidad($idEmpresa, $fichas, $fd, $fh, $doc, $idVendedor);
    }

    /**
     * Columnas visibles de la pestaña en un medio, con los rótulos del tercero: con
     * proveedores, «Días crédito compra» y «Plazo proveedor» (las claves no cambian, así la
     * personalización de la empresa vale para los dos tipos).
     */
    private function columnasPuntualidad(int $idEmpresa, string $tipo, string $medio, array $tramos = \App\Services\modulos\PuntualidadPagoService::TRAMOS_DEF, bool $conTercero = false): array
    {
        $cols = $this->columnasReporte($idEmpresa, self::VISTA_PUNTUALIDAD)[$medio];
        // Lista única de todos: primero el cliente/proveedor de cada documento. No va en el
        // catálogo (solo existe en esta modalidad) y siempre se muestra.
        if ($conTercero) {
            $t = $tipo === 'PROVEEDOR' ? 'Proveedor' : 'Cliente';
            $cols = ['tercero' => ['titulo' => $t, 'corto' => $t, 'excel' => [$t], 'alinear' => 'izq', 'ancho' => 20, 'suma' => null]] + $cols;
        }
        // «Cobrado por tramo» es una sola columna en Personalizar y aquí se abre en una por
        // tramo (0–30, 31–60…), cada una con su total al pie.
        if (isset($cols['tramos'])) {
            $base = $cols['tramos'];
            $verbo = $tipo === 'PROVEEDOR' ? 'Pagado' : 'Cobrado';
            $nuevas = [];
            foreach ($cols as $clave => $col) {
                if ($clave !== 'tramos') {
                    $nuevas[$clave] = $col;
                    continue;
                }
                foreach (\App\Services\modulos\PuntualidadPagoService::rotulosTramos($tramos) as $i => $rotulo) {
                    $titulo = $verbo . ' ' . preg_replace('/^Más/u', 'más', $rotulo);
                    $nuevas['tramo_' . $i] = ['titulo' => $titulo, 'corto' => str_replace(' días', ' d', $rotulo), 'excel' => [$titulo], 'suma' => 'tramo_' . $i] + $base;
                }
            }
            $cols = $nuevas;
        }
        if ($tipo === 'PROVEEDOR') {
            $cambios = [
                'dias_documento' => ['Días crédito compra', 'Créd. doc.'],
                'plazo_cliente'  => ['Plazo proveedor', 'Plazo prov.'],
            ];
            foreach ($cambios as $clave => [$titulo, $corto]) {
                if (isset($cols[$clave])) {
                    $cols[$clave]['titulo'] = $titulo;
                    $cols[$clave]['corto']  = $corto;
                    $cols[$clave]['excel']  = [$titulo];
                }
            }
        }
        return $cols;
    }

    /** Valor de cada columna de un documento analizado, por clave del catálogo. */
    private function valoresPuntualidad(array $d): array
    {
        $f = static fn (?string $x): string => $x ? date('d-m-Y', strtotime($x)) : '';
        return [
            'tercero'        => $d['tercero'] ?? '',
            'documento'      => $d['numero'],
            'tipo'           => self::TIPOS_DOC_PUNTUALIDAD[$d['tipo']] ?? $d['tipo'],
            'emision'        => $f($d['fecha_emision']),
            'dias_documento' => $d['dias_documento'],
            'plazo_cliente'  => $d['plazo_entidad'],
            'vence'          => $f($d['vence']),
            'valor'          => $d['monto'],
            'saldo'          => $d['saldo'],
            'cancelacion'    => $f($d['fecha_cancelacion']),
            'dias_pago'      => $d['dias_pago'] ?? '',
            'dias_promedio'  => $d['dias_promedio'] ?? '',
            'dias_atraso'    => $d['dias_atraso'] ?? '',
            'estado'         => \App\Services\modulos\PuntualidadPagoService::ESTADOS[$d['estado']] ?? $d['estado'],
        ] + array_combine(
            array_map(static fn (int $i): string => 'tramo_' . $i, array_keys($d['tramos'] ?? [])),
            array_values($d['tramos'] ?? [])
        );
    }

    /**
     * Porcentaje acumulado cobrado (o pagado) hasta el final de cada tramo, sin el último
     * («más de 90»): «30 d: 60% · 60 d: 90% · 90 d: 95%». Sin documentos, ''.
     */
    private static function textoTramos(array $r, array $tramos): string
    {
        $partes = [];
        foreach ($tramos as $i => $t) {
            if (($r['pct_tramos'][$i] ?? null) === null) {
                return '';
            }
            $partes[] = $t . ' d: ' . self::numeroResumen((float) $r['pct_tramos'][$i], '%');
        }
        return implode(' · ', $partes);
    }

    /** Número del resumen (encabezado de la tarjeta, PDF, Excel); null = «—». */
    private static function numeroResumen(?float $v, string $sufijo = ''): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.') . $sufijo;
    }

    private function renderPuntualidadScreen(array $b, array $filtros, array $columnas): string
    {
        $e  = $b['entidad'];
        $r  = $b['resumen'];
        $id = (int) ($e['id'] ?? 0);
        $h  = static fn ($v): string => htmlspecialchars((string) $v);
        $nCols  = count($columnas);
        $nLider = count(self::clavesDescriptivas($columnas));
        $colorEstado = ['A_TIEMPO' => 'success', 'CON_ATRASO' => 'danger', 'AL_DIA' => 'secondary', 'VENCIDA' => 'warning'];

        $chip = static fn (string $txt, string $color): string
            => "<span class=\"badge bg-{$color} bg-opacity-10 text-{$color} border border-{$color} fw-normal\">{$txt}</span>";

        ob_start();
        ?>
        <div class="card border-0 shadow-sm rounded-3 mb-3">
            <div class="card-header bg-white py-2 px-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <?php if ($filtros['todos']): ?>
                    <span class="fw-bold"><?= $h($this->rotuloTodos($e, $filtros['tipo'])) ?></span>
                    <small class="text-muted d-block">
                        Una sola lista, ordenada <?= $h($this->textoOrden($filtros)) ?>
                    <?php else: ?>
                    <span class="fw-bold"><?= $h($e['nombre'] ?? '') ?></span>
                    <small class="text-muted d-block">
                        <?= $h($this->etiquetaEntidad($filtros['tipo'])) ?> · <?= $h($e['identificacion'] ?? '') ?>
                    <?php endif; ?>
                        · Vencimiento según: <?= $h(\App\Services\modulos\PuntualidadPagoService::etiquetaModo($filtros['vencimiento'], $filtros['tipo'])) ?>
                    </small>
                </div>
                <div class="d-flex align-items-center gap-1 flex-wrap">
                    <?= $chip('Documentos: <b>' . (int) $r['documentos'] . '</b>', 'primary') ?>
                    <?= $chip('A tiempo: <b>' . self::numeroResumen($r['pct_a_tiempo'], '%') . '</b> (' . (int) $r['a_tiempo'] . '/' . (int) $r['canceladas'] . ')', 'success') ?>
                    <?= $chip('Prom. días en pagar: <b>' . self::numeroResumen($r['prom_dias_pago']) . '</b>', 'info') ?>
                    <?= $chip('Prom. atraso: <b>' . self::numeroResumen($r['prom_atraso']) . '</b>', ($r['prom_atraso'] ?? 0) > 0 ? 'danger' : 'success') ?>
                    <?= $chip('Atraso máx.: <b>' . self::numeroResumen($r['max_atraso'] === null ? null : (float) $r['max_atraso']) . '</b>', 'danger') ?>
                    <?php if (($tt = self::textoTramos($r, $filtros['tramos'])) !== ''): ?>
                        <?= $chip(($filtros['tipo'] === 'PROVEEDOR' ? 'Pagado' : 'Cobrado') . ' acumulado: <b>' . $h($tt) . '</b>', 'success') ?>
                    <?php endif; ?>
                    <?php if ($r['vencidas'] > 0): ?>
                        <?= $chip('Vencido pendiente: <b>$' . number_format($r['saldo_vencido'], 2) . '</b> (' . (int) $r['vencidas'] . ')', 'warning') ?>
                    <?php endif; ?>
                    <div class="btn-group btn-group-sm ms-1" role="group" aria-label="Acciones">
                        <button type="button" class="btn btn-outline-danger" onclick="window.RC_exportarPDF(<?= $id ?>)" title="Descargar PDF">
                            <i class="bi bi-file-earmark-pdf"></i> PDF
                        </button>
                        <button type="button" class="btn btn-outline-success" onclick="window.RC_exportarExcel(<?= $id ?>)" title="Descargar Excel">
                            <i class="bi bi-file-earmark-spreadsheet"></i> Excel
                        </button>
                    </div>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0 align-middle rc-tabla" data-sin-marca-anulado>
                        <thead class="table-light">
                            <tr class="text-secondary small">
                                <?php foreach ($columnas as $col): ?>
                                    <th class="text-nowrap <?= \App\Helpers\ColumnasReporte::claseAlinear($col['alinear']) ?>"><?= $h($col['titulo']) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($b['documentos'])): ?>
                                <tr><td colspan="<?= $nCols ?>" class="text-center text-muted py-3">Sin documentos emitidos en el período seleccionado.</td></tr>
                            <?php else: foreach ($b['documentos'] as $d): $v = $this->valoresPuntualidad($d); ?>
                                <tr>
                                    <?php foreach ($columnas as $clave => $col):
                                        $cls = 'small ' . \App\Helpers\ColumnasReporte::claseAlinear($col['alinear']);
                                        if ($clave === 'estado') {
                                            $c = $colorEstado[$d['estado']] ?? 'secondary';
                                            echo '<td class="' . $cls . '"><span class="badge bg-' . $c . ' bg-opacity-10 text-' . $c . ' border border-' . $c . '">' . $h($v['estado']) . '</span></td>';
                                            continue;
                                        }
                                        if ($clave === 'dias_atraso' && $d['dias_atraso'] !== null) {
                                            $cls .= $d['dias_atraso'] > 0 ? ' text-danger fw-bold' : ' text-success';
                                        }
                                        $txt = $col['suma'] !== null ? number_format((float) $v[$clave], 2) : $h($v[$clave]);
                                    ?>
                                        <td class="<?= $cls ?> text-nowrap"><?= $txt ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                        <?php if ($nLider < $nCols && !empty($b['documentos'])): ?>
                        <tfoot>
                            <tr class="table-secondary">
                                <?php $lider = false; foreach ($columnas as $clave => $col):
                                    if ($col['suma'] !== null): ?>
                                        <th class="text-end small"><?= number_format((float) ($r[$col['suma']] ?? 0), 2) ?></th>
                                    <?php elseif (!$lider): $lider = true;
                                        // TOTALES ocupa las descriptivas que preceden al primer importe
                                        $antes = 0; foreach ($columnas as $c2) { if ($c2['suma'] !== null) break; $antes++; } ?>
                                        <th colspan="<?= max(1, $antes) ?>" class="text-end small">TOTALES:</th>
                                    <?php elseif ($this->despuesDePrimerImporte($columnas, $clave)): ?>
                                        <th></th>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tr>
                        </tfoot>
                        <?php endif; ?>
                    </table>
                </div>
            </div>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /** ¿La columna $clave va después del primer importe? (celdas vacías de la fila de totales) */
    private function despuesDePrimerImporte(array $columnas, string $clave): bool
    {
        $visto = false;
        foreach ($columnas as $k => $c) {
            if ($c['suma'] !== null) {
                $visto = true;
            }
            if ($k === $clave) {
                return $visto;
            }
        }
        return false;
    }

    /** Datos comunes a PDF y Excel; termina con error si no hay nada que exportar. */
    private function bloquesPuntualidadExport(int $idEmpresa, array $filtros, string $medio): array
    {
        if (empty($filtros['ids']) && !$filtros['todos']) {
            $this->errorExport('Seleccione al menos un ' . $this->etiquetaEntidad($filtros['tipo']) . ' para exportar.');
        }
        try {
            $bloques = $this->construirPuntualidad($idEmpresa, $filtros);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->errorExport('Error al generar ' . $medio . ': ' . $e->getMessage());
        }
        if (!$bloques) {
            $this->errorExport('No hay documentos para exportar con los filtros actuales.');
        }
        return $filtros['todos'] ? [$this->unirPuntualidad($bloques, $filtros['orden'])] : $bloques;
    }

    private function exportarPuntualidadExcel(int $idEmpresa, array $filtros): never
    {
        $bloques = $this->bloquesPuntualidadExport($idEmpresa, $filtros, 'Excel');
        try {
            $columnas = $this->columnasPuntualidad($idEmpresa, $filtros['tipo'], 'excel', $filtros['tramos'], $filtros['todos']);
            $vendedor = $this->nombreVendedor($idEmpresa, $filtros['id_vendedor'] ?? null);
            $headers  = [];
            foreach ($columnas as $col) {
                foreach ($col['excel'] as $rotulo) {
                    $headers[] = $rotulo;
                }
            }
            // "TOTALES" va en la última columna descriptiva antes del primer importe.
            $descriptivas = self::clavesDescriptivas($columnas);
            $conImportes  = count($descriptivas) < count($columnas);
            $colTotales   = null;
            foreach ($columnas as $clave => $col) {
                if ($col['suma'] !== null) {
                    break;
                }
                $colTotales = $clave;
            }
            $modo         = \App\Services\modulos\PuntualidadPagoService::etiquetaModo($filtros['vencimiento'], $filtros['tipo']);

            $secciones = [];
            foreach ($bloques as $b) {
                $e = $b['entidad'];
                $r = $b['resumen'];
                $filas = [];
                foreach ($b['documentos'] as $d) {
                    $v = $this->valoresPuntualidad($d);
                    $fila = [];
                    foreach ($columnas as $clave => $col) {
                        $fila[] = $col['suma'] !== null ? round((float) ($v[$clave] ?? 0), 2) : $v[$clave];
                    }
                    $filas[] = $fila;
                }
                $seccion = [
                    'titulo' => ($filtros['todos'] ? $this->rotuloTodos($e, $filtros['tipo']) : trim(($e['nombre'] ?? '') . ' - ' . ($e['identificacion'] ?? '')))
                        . ' | Vencimiento según: ' . $modo
                        . ' | A tiempo: ' . self::numeroResumen($r['pct_a_tiempo'], '%')
                        . ' | Prom. días en pagar: ' . self::numeroResumen($r['prom_dias_pago'])
                        . ' | Prom. atraso: ' . self::numeroResumen($r['prom_atraso'])
                        . ' | Atraso máx.: ' . self::numeroResumen($r['max_atraso'] === null ? null : (float) $r['max_atraso'])
                        . (($tt = self::textoTramos($r, $filtros['tramos'])) !== '' ? ' | ' . ($filtros['tipo'] === 'PROVEEDOR' ? 'Pagado' : 'Cobrado') . ' acumulado: ' . $tt : '')
                        . ($vendedor !== '' ? ' | Vendedor: ' . $vendedor : '')
                        . (($filtros['orden'] ?? 'NOMBRE') !== 'NOMBRE' ? ' | Orden: ' . $this->textoOrden($filtros) : ''),
                    'filas'  => $filas,
                ];
                if ($conImportes) {
                    $resumen = [];
                    foreach ($columnas as $clave => $col) {
                        $resumen[] = match (true) {
                            $col['suma'] !== null  => round((float) ($r[$col['suma']] ?? 0), 2),
                            $clave === $colTotales => 'TOTALES',
                            default                => '',
                        };
                    }
                    $seccion['resumen'] = $resumen;
                }
                $secciones[] = $seccion;
            }

            $empresa = (new Empresa())->getPorId($idEmpresa) ?? [];
            (new \App\Services\ReportService())->exportToExcelSeccionado('Comportamiento de pago', $headers, $secciones, 'Comportamiento de pago de ' . ($filtros['tipo'] === 'PROVEEDOR' ? 'proveedores' : 'clientes'), $empresa['nombre'] ?? '');
            exit;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->errorExport('Error al generar Excel: ' . $e->getMessage());
        }
    }

    private function exportarPuntualidadPdf(int $idEmpresa, array $filtros): never
    {
        $bloques = $this->bloquesPuntualidadExport($idEmpresa, $filtros, 'PDF');
        try {
            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) require_once $autoload;

            $empresa  = (new Empresa())->getPorId($idEmpresa) ?? [];
            $cfg      = $this->columnasReporte($idEmpresa, self::VISTA_PUNTUALIDAD);
            $columnas = $this->columnasPuntualidad($idEmpresa, $filtros['tipo'], 'pdf', $filtros['tramos'], $filtros['todos']);
            $vendedor = $this->nombreVendedor($idEmpresa, $filtros['id_vendedor'] ?? null);
            $horizontal = (bool) $cfg['horizontal'];
            $html2pdf = new \Spipu\Html2Pdf\Html2Pdf($horizontal ? 'L' : 'P', 'A4', 'es');
            $h  = static fn ($v): string => htmlspecialchars((string) $v);
            $w  = \App\Helpers\ColumnasReporte::anchosPdf(array_map(static fn (array $c): float => (float) $c['ancho'], $columnas));
            $pt = \App\Helpers\ColumnasReporte::fuentePdf(count($columnas), $horizontal);
            $txt = static fn (string $t, string $clave): string
                => \App\Helpers\ReportePdf::texto($t, \App\Helpers\ReportePdf::anchoPt($w[$clave], $horizontal), $pt);

            $thead = '<tr>';
            foreach ($columnas as $clave => $col) {
                $thead .= "<th style='width:{$w[$clave]}%;'>" . $h($col['corto']) . '</th>';
            }
            $thead .= '</tr>';

            $marca      = '@@TERCERO@@';
            $encabezado = \App\Helpers\ReportePdf::encabezado($idEmpresa, $empresa['nombre'] ?? '', 'Comportamiento de pago - ' . $this->etiquetaEntidad($filtros['tipo']), $marca);
            $modo       = \App\Services\modulos\PuntualidadPagoService::etiquetaModo($filtros['vencimiento'], $filtros['tipo']);

            foreach (array_values($bloques) as $i => $b) {
                $e = $b['entidad'];
                $r = $b['resumen'];
                $datos = ($filtros['todos']
                    ? [($filtros['tipo'] === 'PROVEEDOR' ? 'Proveedores' : 'Clientes') => (string) (int) ($e['terceros'] ?? 0)]
                    : ['Identificación' => (string) ($e['identificacion'] ?? '')]) + [
                    'Período'           => $this->formatearRango($filtros),
                    'Vencimiento según' => $modo,
                ];
                if (($filtros['documento'] ?? '') !== '') {
                    $datos['Documento'] = (string) $filtros['documento'];
                }
                if ($vendedor !== '') {
                    $datos['Vendedor'] = $vendedor;
                }
                if (($filtros['orden'] ?? 'NOMBRE') !== 'NOMBRE') {
                    $datos['Orden'] = ucfirst($this->textoOrden($filtros));
                }
                if (($tt = self::textoTramos($r, $filtros['tramos'])) !== '') {
                    $datos[($filtros['tipo'] === 'PROVEEDOR' ? 'Pagado' : 'Cobrado') . ' acumulado'] = $tt;
                }
                $cabecera = str_replace($marca, $h($filtros['todos'] ? $this->rotuloTodos($e, $filtros['tipo']) : ($e['nombre'] ?? '')), $encabezado)
                    . \App\Helpers\ReportePdf::filtros($datos)
                    . \App\Helpers\ReportePdf::indicadores([
                        ['Documentos', (string) (int) $r['documentos']],
                        ['Pagadas a tiempo', self::numeroResumen($r['pct_a_tiempo'], '%') . ' (' . (int) $r['a_tiempo'] . '/' . (int) $r['canceladas'] . ')'],
                        ['Prom. días en pagar', self::numeroResumen($r['prom_dias_pago'])],
                        ['Prom. atraso', self::numeroResumen($r['prom_atraso']), false, ($r['prom_atraso'] ?? 0) > 0 ? '#b02a37' : '#146c43'],
                        ['Atraso máx.', self::numeroResumen($r['max_atraso'] === null ? null : (float) $r['max_atraso'])],
                        ['Vencido pendiente', '$' . number_format($r['saldo_vencido'], 2)],
                    ]);
                $inicio = \App\Helpers\ReportePdf::inicio($pt, $cabecera);
                if ($i > 0) {
                    $inicio = substr($inicio, (int) strpos($inicio, '<page'));
                }

                $filas = [];
                $n = 0;
                foreach ($b['documentos'] as $d) {
                    $v     = $this->valoresPuntualidad($d);
                    $zebra = (++$n % 2 === 0) ? 'background:#f6f8fa;' : '';
                    $tds   = '';
                    foreach ($columnas as $clave => $col) {
                        $valor = match (true) {
                            $col['suma'] !== null  => number_format((float) ($v[$clave] ?? 0), 2),
                            $clave === 'documento', $clave === 'tercero' => $txt((string) $v[$clave], $clave),
                            default                => $h($v[$clave]),
                        };
                        $color = ($clave === 'dias_atraso' && $d['dias_atraso'] !== null && $d['dias_atraso'] > 0) ? 'color:#b02a37;font-weight:bold;' : '';
                        $cls   = \App\Helpers\ColumnasReporte::claseAlinear($col['alinear']);
                        $tds  .= '<td' . ($cls !== '' ? " class='{$cls}'" : '') . " style='width:{$w[$clave]}%;{$zebra}{$color}'>{$valor}</td>";
                    }
                    $filas[] = "<tr>{$tds}</tr>";
                }
                if (!$filas) {
                    $filas[] = "<tr><td style='width:100%;'>Sin documentos emitidos en el período seleccionado.</td></tr>";
                }

                $celdas = '';
                $wLider = 0.0;
                $vistoImporte = false;
                foreach ($columnas as $clave => $col) {
                    if ($col['suma'] !== null) {
                        $vistoImporte = true;
                        $celdas .= "<td class='text-end' style='width:{$w[$clave]}%;'>" . number_format((float) ($r[$col['suma']] ?? 0), 2) . '</td>';
                    } elseif ($vistoImporte) {
                        $celdas .= "<td style='width:{$w[$clave]}%;'></td>";
                    } else {
                        $wLider += $w[$clave];
                    }
                }
                $final = $vistoImporte
                    ? "<table class='tot'><tr><td class='text-end' style='width:" . round($wLider, 2) . "%;'>TOTALES:</td>{$celdas}</tr></table>"
                    : '';

                \App\Helpers\PdfPorBloques::escribir($html2pdf, $inicio, $thead, $filas, $final);
            }

            $html2pdf->output('ComportamientoPago_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->errorExport('Error al generar PDF: ' . $e->getMessage());
        }
    }

    // ────────────────────────────────────────────────────────────────
    // AUTOCOMPLETAR
    // ────────────────────────────────────────────────────────────────
    public function getClientesAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = trim($_GET['q'] ?? '');

        // Se pide holgado y se colapsa después: las dos fichas del mismo contribuyente
        // (cédula y RUC) deben ocupar una sola entrada del dropdown.
        $repo = new ClienteRepository();
        $result = $repo->getListado($idEmpresa, $buscar, 1, 30, 'nombre', 'ASC');

        // Registros propios (§6): sin acceso total solo se ofrecen los clientes
        // con los que el usuario trabajó (ver soloEntidadesPropias()).
        $filas = $this->soloFichasPropias($idEmpresa, 'CLIENTE', $result['rows'] ?? []);

        $data = array_map(fn($row) => [
            'id'             => $row['id'],
            'nombre'         => $row['nombre'] ?? '',
            'identificacion' => $row['identificacion'] ?? '',
        ], $this->unaFichaPorTercero($filas, 15));

        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    public function getProveedoresAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $buscar = trim($_GET['q'] ?? '');

        // Se pide holgado y se colapsa después: las dos fichas del mismo contribuyente
        // (cédula y RUC) deben ocupar una sola entrada del dropdown.
        $repo = new ProveedorRepository();
        $result = $repo->getListado($idEmpresa, $buscar, 1, 30, 'razon_social', 'ASC');

        // Registros propios (§6): sin acceso total solo se ofrecen los proveedores
        // con los que el usuario trabajó (ver soloEntidadesPropias()).
        $filas = $this->soloFichasPropias($idEmpresa, 'PROVEEDOR', $result['rows'] ?? []);

        $data = array_map(fn($row) => [
            'id'             => $row['id'],
            'nombre'         => $row['razon_social'] ?? '',
            'identificacion' => $row['identificacion'] ?? '',
        ], $this->unaFichaPorTercero($filas, 15));

        echo json_encode(['ok' => true, 'data' => $data]);
        exit;
    }

    // ────────────────────────────────────────────────────────────────
    // PDF / EXCEL / CORREO
    // ────────────────────────────────────────────────────────────────
    /**
     * Arma el PDF (descarga y correo) con el formato común de los reportes
     * (App\Helpers\ReportePdf: encabezado con el logo, caja de datos, banda de indicadores,
     * listado y totales): un estado de cuenta por cliente/proveedor, cada uno en hoja nueva,
     * escrito por bloques (App\Helpers\PdfPorBloques): una fila por writeHTML, con la
     * cabecera de columnas repetida en cada hoja. En un solo writeHTML el tiempo crece al
     * cuadrado de los movimientos, y "Todos" con muchos clientes tardaba minutos.
     *
     * Columnas y orientación: las que la empresa dejó para el PDF (botón «Personalizar»).
     */
    private function generarPdf(int $idEmpresa, array $ledgers, string $nombreEmpresa, array $filtros): \Spipu\Html2Pdf\Html2Pdf
    {
        $autoload = MVC_ROOT . '/vendor/autoload.php';
        if (file_exists($autoload)) require_once $autoload;

        $cfg        = $this->columnasReporte($idEmpresa);
        $columnas   = $this->columnasEstado($idEmpresa, 'pdf', $filtros['tipo'], $filtros['todos']);
        $horizontal = (bool) $cfg['horizontal'];
        if ($filtros['todos']) {
            $ledgers = [$this->unirLedgers($ledgers)];
        }
        $html2pdf   = new \Spipu\Html2Pdf\Html2Pdf($horizontal ? 'L' : 'P', 'A4', 'es');

        $etiqueta = $this->etiquetaEntidad($filtros['tipo']);
        $rango    = $this->formatearRango($filtros);
        $vendedor = $this->nombreVendedor($idEmpresa, $filtros['id_vendedor'] ?? null);
        $h        = static fn ($v): string => htmlspecialchars((string) $v);

        // Anchos por columna (suman 100%), repetidos en el <th> y en cada <td>: sin ellos
        // Html2Pdf ensancha la columna hasta que su texto quepa en una línea y la tabla se
        // sale de la hoja. El ancho de las columnas ocultas se reparte entre las visibles.
        $w  = \App\Helpers\ColumnasReporte::anchosPdf(array_map(static fn (array $c): float => (float) $c['ancho'], $columnas));
        $pt = \App\Helpers\ColumnasReporte::fuentePdf(count($columnas), $horizontal);
        // Html2Pdf no parte una palabra sin espacios más ancha que su columna (un número de
        // documento largo): esa se corta a mano por su ancho real.
        $txt = static fn (string $t, string $clave): string
            => \App\Helpers\ReportePdf::texto($t, \App\Helpers\ReportePdf::anchoPt($w[$clave], $horizontal), $pt);

        $thead = '<tr>';
        foreach ($columnas as $clave => $col) {
            $thead .= "<th style='width:{$w[$clave]}%;'>" . $h($col['corto']) . '</th>';
        }
        $thead .= '</tr>';

        $conSaldo = isset($columnas['saldo']);
        $wLider   = 0.0;
        foreach (self::clavesDescriptivas($columnas) as $clave) {
            $wLider += $w[$clave];
        }
        $wLider = round($wLider, 2);

        // El encabezado (logo incluido) es el mismo en todas las hojas: se arma una vez y
        // solo cambia el nombre del cliente/proveedor.
        $marca      = '@@TERCERO@@';
        $encabezado = \App\Helpers\ReportePdf::encabezado($idEmpresa, $nombreEmpresa, 'Estado de Cuenta - ' . $etiqueta, $marca);
        $css        = ' .saldo-row td { background: #f4f7fa; font-weight: bold; }';

        // Una <page> por cliente/proveedor: cada estado de cuenta empieza en hoja nueva. Los
        // estilos van solo en el primero; siguen vigentes en los writeHTML siguientes.
        foreach (array_values($ledgers) as $i => $ledger) {
            $e      = $ledger['entidad'];
            $deudor = $ledger['saldo_final'] > 0.005;

            $unido = !empty($e['unido']);
            $datos = ($unido
                ? [($filtros['tipo'] === 'PROVEEDOR' ? 'Proveedores' : 'Clientes') => (string) (int) $e['terceros']]
                : ['Identificación' => (string) ($e['identificacion'] ?? '')]) + ['Período' => $rango];
            if (($filtros['documento'] ?? '') !== '') {
                $datos['Documento'] = (string) $filtros['documento'];
            }
            if ($vendedor !== '') {
                $datos['Vendedor'] = $vendedor;
            }
            if (($filtros['orden'] ?? 'NOMBRE') !== 'NOMBRE') {
                $datos['Orden'] = ucfirst($this->textoOrden($filtros));
            }
            $cabecera = str_replace($marca, $h($unido ? $this->rotuloTodos($e, $filtros['tipo']) : ($e['nombre'] ?? '')), $encabezado)
                . \App\Helpers\ReportePdf::filtros($datos)
                . \App\Helpers\ReportePdf::indicadores([
                    ['Saldo Anterior', '$' . number_format($ledger['saldo_anterior'], 2)],
                    ['Deuda Generada', '$' . number_format($ledger['total_cargos'], 2)],
                    ['Abonos', '$' . number_format($ledger['total_abonos'], 2)],
                    ['Saldo', '$' . number_format($ledger['saldo_final'], 2), false, $deudor ? '#b02a37' : '#146c43'],
                ]);
            $inicio = \App\Helpers\ReportePdf::inicio($pt, $cabecera, $css);
            if ($i > 0) {
                $inicio = substr($inicio, (int) strpos($inicio, '<page'));
            }

            // Saldo anterior: en la columna Saldo; si la empresa la ocultó, junto a su etiqueta.
            $saldoAnt = number_format($ledger['saldo_anterior'], 2);
            $filas = $unido ? [] : [$conSaldo
                ? "<tr class='saldo-row'><td class='text-end' style='width:" . round(100 - $w['saldo'], 2) . "%;'>Saldo Anterior</td>"
                    . "<td class='text-end' style='width:{$w['saldo']}%;'>{$saldoAnt}</td></tr>"
                : "<tr class='saldo-row'><td class='text-end' style='width:100%;'>Saldo Anterior: {$saldoAnt}</td></tr>"];

            $n = 0;
            foreach ($ledger['movimientos'] as $m) {
                $v     = $this->valoresMovimiento($m);
                $zebra = (++$n % 2 === 0) ? 'background:#f6f8fa;' : '';
                $tds   = '';
                foreach ($columnas as $clave => $col) {
                    if ($col['suma'] !== null) {
                        $valor = $v[$clave] !== null ? number_format($v[$clave], 2) : '';
                    } elseif ($clave === 'documento' || $clave === 'detalle' || $clave === 'tercero') {
                        $valor = $txt((string) $v[$clave], $clave);
                    } else {
                        $valor = $h($v[$clave]);
                    }
                    $cls  = \App\Helpers\ColumnasReporte::claseAlinear($col['alinear']);
                    $tds .= '<td' . ($cls !== '' ? " class='{$cls}'" : '') . " style='width:{$w[$clave]}%;{$zebra}'>{$valor}</td>";
                }
                $filas[] = !empty($m['es_saldo_anterior']) ? "<tr class='saldo-row'>{$tds}</tr>" : "<tr>{$tds}</tr>";
            }

            // Totales en tabla aparte, al final; sin importes visibles no hay fila de totales.
            $celdas = '';
            foreach ($columnas as $clave => $col) {
                if ($col['suma'] !== null) {
                    $celdas .= "<td class='text-end' style='width:{$w[$clave]}%;'>" . ($clave === 'saldo' ? '$' : '')
                             . number_format((float) $ledger[$col['suma']], 2) . '</td>';
                }
            }
            $final = $celdas !== ''
                ? "<table class='tot'><tr><td class='text-end' style='width:{$wLider}%;'>TOTALES:</td>{$celdas}</tr></table>"
                : '';

            \App\Helpers\PdfPorBloques::escribir($html2pdf, $inicio, $thead, $filas, $final);
        }

        return $html2pdf;
    }

    /**
     * Columnas del Excel según la personalización de la empresa.
     *
     * @return array{0: array, 1: array} [headers, secciones] para ReportService::exportToExcelSeccionado()
     */
    private function datosExportExcel(int $idEmpresa, array $ledgers, ?int $idVendedor = null, bool $todos = false, string $tipo = 'CLIENTE', string $orden = 'NOMBRE'): array
    {
        $vendedor = $this->nombreVendedor($idEmpresa, $idVendedor);
        $columnas = $this->columnasEstado($idEmpresa, 'excel', $tipo, $todos);
        if ($todos) {
            $ledgers = [$this->unirLedgers($ledgers)];
        }
        $headers  = [];
        foreach ($columnas as $col) {
            foreach ($col['excel'] as $rotulo) {
                $headers[] = $rotulo;
            }
        }

        // "Saldo Anterior" va en la columna Tipo (o en la primera descriptiva si se ocultó) y
        // "TOTALES" en la última descriptiva, justo antes de los importes.
        $descriptivas = self::clavesDescriptivas($columnas);
        $colSaldoAnt  = isset($columnas['tipo']) ? 'tipo' : $descriptivas[0];
        $colTotales   = $descriptivas[count($descriptivas) - 1];
        $conSaldo     = isset($columnas['saldo']);
        $conImportes  = count($descriptivas) < count($columnas);

        $secciones = [];
        foreach ($ledgers as $ledger) {
            $e = $ledger['entidad'];

            $saldoAnt = round($ledger['saldo_anterior'], 2);
            $fila = [];
            foreach ($columnas as $clave => $col) {
                $fila[] = match (true) {
                    $clave === $colSaldoAnt => $conSaldo ? 'Saldo Anterior' : 'Saldo Anterior: ' . number_format($saldoAnt, 2),
                    $clave === 'saldo'      => $saldoAnt,
                    default                 => '',
                };
            }
            $unido = !empty($e['unido']);
            $filas = $unido ? [] : [$fila];

            foreach ($ledger['movimientos'] as $m) {
                $v    = $this->valoresMovimiento($m);
                $fila = [];
                foreach ($columnas as $clave => $col) {
                    $fila[] = $col['suma'] !== null
                        ? ($v[$clave] !== null ? round($v[$clave], 2) : '')
                        : $v[$clave];
                }
                $filas[] = $fila;
            }

            $seccion = [
                'titulo' => ($unido ? $this->rotuloTodos($e, $tipo) : trim(($e['nombre'] ?? '') . ' - ' . ($e['identificacion'] ?? '')))
                    . ($vendedor !== '' ? ' | Vendedor: ' . $vendedor : '')
                    . ($orden !== 'NOMBRE' ? ' | Orden: ' . $this->textoOrden(['orden' => $orden, 'tipo' => $tipo]) : ''),
                'filas'  => $filas,
            ];
            if ($conImportes) {
                $resumen = [];
                foreach ($columnas as $clave => $col) {
                    $resumen[] = match (true) {
                        $col['suma'] !== null  => round((float) $ledger[$col['suma']], 2),
                        $clave === $colTotales => 'TOTALES',
                        default                => '',
                    };
                }
                $seccion['resumen'] = $resumen;
            }
            $secciones[] = $seccion;
        }

        return [$headers, $secciones];
    }

    public function exportExcel(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $filtros = $this->getFiltrosDesdeRequest();

        if ($filtros['vista'] === self::VISTA_PUNTUALIDAD) {
            $this->exportarPuntualidadExcel($idEmpresa, $filtros);
        }

        if (empty($filtros['ids']) && !$filtros['todos']) {
            $this->errorExport('Seleccione al menos un ' . $this->etiquetaEntidad($filtros['tipo']) . ' para exportar.');
        }

        try {
            $ledgers = $this->construirLedgers($idEmpresa, $filtros);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->errorExport('Error al generar Excel: ' . $e->getMessage());
        }

        if (empty($ledgers)) {
            $this->errorExport($filtros['todos']
                ? 'No hay ' . strtolower($this->etiquetaEntidad($filtros['tipo'])) . 's con saldo pendiente a la fecha de corte seleccionada.'
                : 'Seleccione al menos un ' . $this->etiquetaEntidad($filtros['tipo']) . ' para exportar.');
        }

        try {
            $empresa = (new Empresa())->getPorId($idEmpresa);
            $nombreEmpresa = $empresa['nombre'] ?? '';

            [$headers, $secciones] = $this->datosExportExcel($idEmpresa, $ledgers, $filtros['id_vendedor'] ?? null, $filtros['todos'], $filtros['tipo'], $filtros['orden']);

            $reportService = new \App\Services\ReportService();
            $reportService->exportToExcelSeccionado('Cartera', $headers, $secciones, 'Reporte de Cartera', $nombreEmpresa);
            exit;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->errorExport('Error al generar Excel: ' . $e->getMessage());
        }
    }

    /**
     * Termina una exportación con un error. A una petición AJAX (CMG_pdfDocumento /
     * CMG_descargar envían X-Requested-With) le responde JSON {ok, error}, que es lo que
     * esas funciones muestran al usuario; abierta directo en el navegador, texto plano.
     */
    private function errorExport(string $mensaje): never
    {
        if (ob_get_length()) {
            ob_clean();
        }
        if ($this->esAjaxRequest()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $mensaje], JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/plain; charset=utf-8');
            echo $mensaje;
        }
        exit;
    }

    public function exportPdf(): void
    {
        $this->requireLeer();
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $filtros = $this->getFiltrosDesdeRequest();

        if ($filtros['vista'] === self::VISTA_PUNTUALIDAD) {
            $this->exportarPuntualidadPdf($idEmpresa, $filtros);
        }

        if (empty($filtros['ids']) && !$filtros['todos']) {
            $this->errorExport('Seleccione al menos un ' . $this->etiquetaEntidad($filtros['tipo']) . ' para exportar.');
        }

        try {
            $ledgers = $this->construirLedgers($idEmpresa, $filtros);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->errorExport('Error al generar PDF: ' . $e->getMessage());
        }

        if (empty($ledgers)) {
            $this->errorExport($filtros['todos']
                ? 'No hay ' . strtolower($this->etiquetaEntidad($filtros['tipo'])) . 's con saldo pendiente a la fecha de corte seleccionada.'
                : 'Seleccione al menos un ' . $this->etiquetaEntidad($filtros['tipo']) . ' para exportar.');
        }

        try {
            $empresa = (new Empresa())->getPorId($idEmpresa) ?? [];
            $nombreEmpresa = $empresa['nombre'] ?? 'REPORTE DE CARTERA';

            $html2pdf = $this->generarPdf($idEmpresa, $ledgers, $nombreEmpresa, $filtros);
            $html2pdf->output('ReporteCartera_' . date('Ymd_His') . '.pdf', 'D');
            exit;
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $this->errorExport('Error al generar PDF: ' . $e->getMessage());
        }
    }

    /** Envía el estado de cuenta (con los filtros actuales) por correo, adjuntando PDF y/o Excel. */
    public function enviarCorreoAjax(): void
    {
        $this->requireLeer();
        // Soltar el candado de la sesión antes de armar el reporte y enviarlo por correo: si no, las demás
        // peticiones del usuario hacen fila hasta que termine.
        session_write_close();
        header('Content-Type: application/json');

        try {
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $filtros = $this->getFiltrosDesdeRequest();

            $correosRaw = trim($_POST['correos'] ?? '');
            $destinatarios = array_values(array_filter(
                array_map('trim', explode(',', $correosRaw)),
                fn($c) => filter_var($c, FILTER_VALIDATE_EMAIL) !== false
            ));

            if (empty($destinatarios)) {
                echo json_encode(['ok' => false, 'mensaje' => 'Ingrese al menos un correo válido.']);
                exit;
            }

            if (empty($filtros['ids']) && !$filtros['todos']) {
                echo json_encode(['ok' => false, 'mensaje' => 'Seleccione al menos un ' . $this->etiquetaEntidad($filtros['tipo']) . ' antes de enviar.']);
                exit;
            }

            $ledgers = $this->construirLedgers($idEmpresa, $filtros);
            if (empty($ledgers)) {
                $mensaje = $filtros['todos']
                    ? 'No hay ' . strtolower($this->etiquetaEntidad($filtros['tipo'])) . 's con saldo pendiente a la fecha de corte seleccionada.'
                    : 'Seleccione al menos un ' . $this->etiquetaEntidad($filtros['tipo']) . ' antes de enviar.';
                echo json_encode(['ok' => false, 'mensaje' => $mensaje]);
                exit;
            }

            $adjuntar = $_POST['adjuntar'] ?? 'pdf'; // pdf | excel | ambos

            $empresa = (new Empresa())->getPorId($idEmpresa) ?? [];
            $nombreEmpresa = $empresa['nombre'] ?? 'Reporte de Cartera';

            $autoload = MVC_ROOT . '/vendor/autoload.php';
            if (file_exists($autoload)) require_once $autoload;

            $adjuntosPaths = [];
            $tmpBase = sys_get_temp_dir() . '/rc_' . $idEmpresa . '_' . time();

            if ($adjuntar === 'pdf' || $adjuntar === 'ambos') {
                $pdfPath = $tmpBase . '.pdf';
                $html2pdf = $this->generarPdf($idEmpresa, $ledgers, $nombreEmpresa, $filtros);
                $html2pdf->output($pdfPath, 'F');
                $adjuntosPaths[$pdfPath] = 'ReporteCartera_' . date('Ymd') . '.pdf';
            }

            if ($adjuntar === 'excel' || $adjuntar === 'ambos') {
                [$headers, $secciones] = $this->datosExportExcel($idEmpresa, $ledgers, $filtros['id_vendedor'] ?? null, $filtros['todos'], $filtros['tipo'], $filtros['orden']);
                $excelPath = $tmpBase . '.xlsx';
                (new \App\Services\ReportService())->guardarExcelSeccionadoEnArchivo($headers, $secciones, 'Reporte de Cartera', $nombreEmpresa, $excelPath);
                $adjuntosPaths[$excelPath] = 'ReporteCartera_' . date('Ymd') . '.xlsx';
            }

            $stats = $this->calcularEstadisticas($ledgers);
            $etiqueta = $this->etiquetaEntidad($filtros['tipo']);

            $asunto = 'Estado de Cuenta - ' . $nombreEmpresa;
            $cuerpo = '
                <div style="font-family:Arial,sans-serif;color:#333;max-width:600px;margin:auto;">
                    <h2 style="color:#2563eb;">Reporte de Cartera</h2>
                    <p>Adjunto el estado de cuenta de <strong>' . htmlspecialchars($nombreEmpresa) . '</strong>.</p>'
                    . (($filtros['documento'] ?? '') !== '' ? '<p>Documento: <strong>' . htmlspecialchars($filtros['documento']) . '</strong></p>' : '') . '
                    <table style="border-collapse:collapse;font-size:14px;">
                        <tr><td style="padding:4px 12px;color:#666;">' . htmlspecialchars($etiqueta) . 's incluidos</td><td style="padding:4px 12px;"><strong>' . (int) $stats['entidades'] . '</strong></td></tr>
                        <tr><td style="padding:4px 12px;color:#666;">Total deuda generada</td><td style="padding:4px 12px;">$ ' . number_format($stats['total_cargos'], 2) . '</td></tr>
                        <tr><td style="padding:4px 12px;color:#666;">Total abonos</td><td style="padding:4px 12px;">$ ' . number_format($stats['total_abonos'], 2) . '</td></tr>
                        <tr><td style="padding:4px 12px;color:#666;">Saldo final</td><td style="padding:4px 12px;"><strong>$ ' . number_format($stats['saldo_total'], 2) . '</strong></td></tr>
                    </table>
                    <p style="color:#888;font-size:12px;margin-top:24px;">Reporte generado el ' . date('d-m-Y H:i:s') . '.</p>
                </div>';

            $ok = enviar_correo_reporte($destinatarios, $asunto, $cuerpo, $adjuntosPaths);

            foreach (array_keys($adjuntosPaths) as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }

            echo json_encode($ok
                ? ['ok' => true, 'mensaje' => 'Reporte enviado a ' . implode(', ', $destinatarios)]
                : ['ok' => false, 'mensaje' => $GLOBALS['LAST_EMAIL_ERROR'] ?? 'No se pudo enviar el correo. Verifica la configuración de correo.']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => 'Error al enviar correo: ' . $e->getMessage()]);
        }
        exit;
    }
}
