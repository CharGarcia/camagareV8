<?php

declare(strict_types=1);

namespace App\repositories\modulos;

use App\repositories\BaseRepository;
use PDO;

class EgresoRepository extends BaseRepository
{
    public function __construct()
    {
        parent::__construct('egresos_cabecera');
        // Auto-Migración transparente para soporte de cheques
        try {
            $st = $this->db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'egresos_pagos' AND column_name = 'tipo_operacion_bancaria'");
            if (!$st->fetch()) {
                $this->db->exec("ALTER TABLE egresos_pagos ADD COLUMN tipo_operacion_bancaria VARCHAR(50) NULL");
                $this->db->exec("ALTER TABLE egresos_pagos ADD COLUMN numero_cheque VARCHAR(50) NULL");
                $this->db->exec("ALTER TABLE egresos_pagos ADD COLUMN fecha_cobro DATE NULL");
            }
        } catch (\Exception $e) {
            // Silenciar en caso de no poseer permisos DDL
        }
    }

    /** Series REALMENTE usadas en egresos guardados (para el filtro "Serie" del buscador). */
    public function getSeriesDistintas(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT establecimiento, punto_emision
                FROM egresos_cabecera
                WHERE id_empresa = :id_empresa AND eliminado = false AND establecimiento IS NOT NULL AND establecimiento != ''
                ORDER BY establecimiento, punto_emision";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll();
    }

    /** Tipos de egreso REALMENTE usados en la empresa (select "Tipo de egreso" del modal de filtros). */
    public function getTiposEgresoDistintos(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT tipo_egreso
                FROM egresos_cabecera
                WHERE id_empresa = :id_empresa AND eliminado = false AND tipo_egreso IS NOT NULL AND tipo_egreso != ''
                ORDER BY tipo_egreso";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_COLUMN);
    }

    /** Usuarios que han registrado algún egreso en la empresa (select "Usuario" del modal de filtros). */
    public function getUsuariosConEgresos(int $idEmpresa): array
    {
        $sql = "SELECT DISTINCT u.id, u.nombre
                FROM egresos_cabecera e
                JOIN usuarios u ON u.id = e.created_by
                WHERE e.id_empresa = :id_empresa AND e.eliminado = false
                ORDER BY u.nombre";
        $st = $this->db->prepare($sql);
        $st->execute([':id_empresa' => $idEmpresa]);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Búsqueda libre DENTRO de los egresos (pestaña "Detalles" del modal de filtros):
     * devuelve cada documento pagado y cada forma de pago que coincide con el texto,
     * junto con el egreso al que pertenece. Mismo alcance que el listado (empresa, no
     * eliminados, ambiente) y registros propios cuando el usuario no tiene acceso total.
     */
    public function buscarEnDetalles(int $idEmpresa, string $q, ?int $idUsuario = null, int $limit = 50): array
    {
        $q = trim($q);
        if ($q === '') {
            return [];
        }
        $params = [':id_empresa' => $idEmpresa];
        $whereBase = "e.id_empresa = :id_empresa AND e.eliminado = false
                      AND e.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";
        if ($idUsuario !== null) {
            $whereBase .= " AND e.created_by = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }

        $condDet = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['d.numero_documento', 'd.descripcion', 'd.tipo_documento', 'd.monto_documento::text', 'd.monto_pagado::text', 'pc.codigo', 'pc.nombre'],
            $q, $params, 'dt'
        );
        // Sin estado_cheque: casi todos son "vigente" y buscarlo solo mete ruido (mismo
        // criterio que el listado: los estados se filtran, no se buscan).
        $condPago = \App\Helpers\FiltrosBusqueda::condicionTexto(
            ['fp.nombre', 'ep.referencia', 'ep.numero_cheque', 'ep.beneficiario_cheque', 'ep.tipo_operacion_bancaria',
             'ep.monto::text', 'ep.fecha_cobro::text'],
            $q, $params, 'pg'
        );
        if ($condDet === '' || $condPago === '') {
            return [];
        }

        $limit = max(1, min(200, $limit));
        $sql = "WITH base AS (
                    SELECT e.id, e.numero_egreso, e.fecha_emision, e.estado,
                           COALESCE(p.razon_social, emp.nombres_apellidos, e.beneficiario_nombre) AS beneficiario
                    FROM egresos_cabecera e
                    LEFT JOIN proveedores p ON p.id = e.id_proveedor
                    LEFT JOIN empleados emp ON emp.id = e.id_empleado
                    WHERE $whereBase
                )
                SELECT * FROM (
                    SELECT 'DOCUMENTO' AS origen,
                           d.tipo_documento AS tipo,
                           d.numero_documento AS referencia,
                           d.descripcion,
                           d.monto_pagado AS monto,
                           b.id AS id_egreso, b.numero_egreso, b.fecha_emision, b.estado, b.beneficiario
                    FROM egresos_detalle d
                    JOIN base b ON b.id = d.id_egreso
                    LEFT JOIN plan_cuentas pc ON pc.id = d.id_cuenta_contable
                    WHERE d.eliminado = FALSE AND $condDet
                    UNION ALL
                    SELECT 'PAGO' AS origen,
                           fp.nombre AS tipo,
                           NULLIF(CONCAT_WS(' ', NULLIF(ep.tipo_operacion_bancaria, ''), NULLIF(ep.referencia, ''), NULLIF(ep.numero_cheque, '')), '') AS referencia,
                           NULLIF(CONCAT_WS(' · ', NULLIF(ep.beneficiario_cheque, ''),
                                  CASE WHEN ep.estado_cheque IS NOT NULL AND ep.estado_cheque <> 'vigente' THEN 'Cheque ' || ep.estado_cheque END), '') AS descripcion,
                           ep.monto,
                           b.id AS id_egreso, b.numero_egreso, b.fecha_emision, b.estado, b.beneficiario
                    FROM egresos_pagos ep
                    JOIN base b ON b.id = ep.id_egreso
                    LEFT JOIN empresa_formas_pago fp ON fp.id = ep.id_forma_pago
                    WHERE ep.eliminado = FALSE AND $condPago
                ) x
                ORDER BY x.fecha_emision DESC, x.id_egreso DESC, x.origen
                LIMIT $limit";

        return $this->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function query(string $sql, array $params = []): \PDOStatement
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st;
    }

    /**
     * Columnas ordenables del listado: clave que manda la vista (`data-sort`) =>
     * expresión SQL con la que se ordena. Es la whitelist del ORDER BY y el mapa que
     * necesita `OrdenListado::clausula()` para encadenar varias columnas.
     */
    public const MAPA_ORDEN = [
        'id'            => 'e.id',
        'fecha_emision' => 'e.fecha_emision',
        'numero_egreso' => 'e.numero_egreso',
        'tipo_egreso'   => 'e.tipo_egreso',
        'monto_total'   => 'e.monto_total',
        'estado'        => 'e.estado',
        'observaciones' => 'e.observaciones',
        // A quién se le paga: puede ser proveedor, empleado o un beneficiario suelto,
        // igual que la columna del listado.
        'sujeto_nombre' => "COALESCE(p.razon_social, emp.nombres_apellidos, e.beneficiario_nombre, 'OTRO')",
        // Solo si existe egresos_cabecera.id_proyecto (ver mapaOrden()).
        'proyecto'      => 'pry.nombre',
    ];

    /**
     * @param array $ordenMulti Criterios de orden [['col'=>…,'dir'=>…], …] cuando el
     *        llamador usa `OrdenListado`. Vacío = se ordena por $ordenCol/$ordenDir.
     */
    /**
     * @param ?int $idUsuario Registros propios (CLAUDE.md §6): si el usuario NO tiene
     *        acceso total, el controller manda su id y solo se listan los egresos que él
     *        creó (`created_by`). null = toda la empresa. Va al final, después de
     *        $ordenMulti, para no mover la posición de los argumentos existentes.
     */
    public function getListado(int $idEmpresa, string $buscar = '', int $page = 1, int $perPage = 20, string $ordenCol = 'fecha_emision', string $ordenDir = 'DESC', array $ordenMulti = [], ?int $idUsuario = null): array
    {
        $offset = ($page - 1) * $perPage;
        $params = [':id_empresa' => $idEmpresa];

        $where = "WHERE e.id_empresa = :id_empresa AND e.eliminado = false AND e.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";

        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            // Texto libre: SOLO lo que se VE en el listado — nº de egreso (con su serie y
            // secuencial), "Sujeto" (proveedor, empleado o beneficiario, que es lo que
            // muestra esa columna), observaciones, fecha y monto.
            //
            // Qué NO entra, por decisión del usuario, y dónde se busca en su lugar (mismo
            // criterio que Ingresos y el resto de módulos, 17-09-2026):
            //   - Tipo y Estado → modal de filtros (decisión anterior).
            //   - Identificación del proveedor o del empleado → filtro `ruc:` /
            //     `identificacion:`.
            //   - Usuario que registró → filtro `usuario:`.
            //   - N° de los documentos pagados → pestaña "Detalles" del modal de filtros
            //     (buscarEnDetalles()), que SÍ dice qué documento o qué pago coincidió; desde
            //     el listado el egreso aparecía sin que se viera el motivo. De paso se va la
            //     subconsulta STRING_AGG, que corría por cada egreso de la empresa.
            $condicion = \App\Helpers\FiltrosBusqueda::condicionTexto(
                [
                    // Rendimiento: monto y fecha solo se comparan si la palabra tiene
                    // dígitos (ver FiltrosBusqueda::condicionTexto).
                    'e.numero_egreso',                                    // Nº Egreso (tal como se guardó)
                    \App\Helpers\SecuencialFormato::sqlNumeroCompleto('e.establecimiento', 'e.punto_emision', 'e.secuencial'), // y en formato canónico
                    'e.secuencial',
                    "CONCAT(e.establecimiento,'-',e.punto_emision)",      // Serie
                    // Columna "Sujeto": muestra el proveedor, el empleado o el beneficiario.
                    'p.razon_social',
                    'emp.nombres_apellidos',
                    'e.beneficiario_nombre',
                    'e.observaciones',                                    // Observaciones
                    ...($this->usaProyecto() ? ['pry.nombre'] : []),     // Proyecto
                    ['sql' => 'e.fecha_emision', 'si' => \App\Helpers\FiltrosBusqueda::SI_DIGITOS], // Fecha
                    ['sql' => 'e.monto_total', 'si' => \App\Helpers\FiltrosBusqueda::SI_DIGITOS],   // Monto
                    // Columna "Cheque": número de los cheques del egreso. EXISTS
                    // correlacionado por id_egreso (con índice) y solo si la palabra tiene
                    // dígitos: un número de cheque nunca es solo letras.
                    [
                        'col' => 'epq.numero_cheque',
                        'sql' => "EXISTS (SELECT 1 FROM egresos_pagos epq
                                          WHERE epq.id_egreso = e.id AND epq.eliminado = FALSE AND {cond})",
                        'si'  => \App\Helpers\FiltrosBusqueda::SI_DIGITOS,
                    ],
                ],
                $parsed['texto_libre'],
                $params,
                'tl'
            );
            if ($condicion !== '') {
                $where .= " AND {$condicion}";
            }
        }
        // Claves del modal de filtros (public/js/components/filtros_modal.js, en la
        // vista). Se conservan las antiguas (proveedor, empleado, concepto…) porque
        // también viajan en los enlaces de PDF/Excel.
        \App\Helpers\FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto' => [
                'proveedor'     => 'p.razon_social',
                'empleado'      => 'emp.nombres_apellidos',
                // Beneficiario = lo que muestra la columna del listado.
                'beneficiario'  => "COALESCE(p.razon_social, emp.nombres_apellidos, e.beneficiario_nombre, '')",
                'ruc'           => "COALESCE(p.identificacion, emp.identificacion, '')",
                'identificacion' => "COALESCE(p.identificacion, emp.identificacion, '')",
                'numero'        => 'e.numero_egreso',
                'nro'           => 'e.numero_egreso',
                'concepto'      => 'e.observaciones',
                'obs'           => 'e.observaciones',
                'observaciones' => 'e.observaciones',
                ...($this->usaProyecto() ? ['proyecto' => 'pry.nombre'] : []),
            ],
            'exacto'   => [
                'estado'       => 'e.estado',
                // Proyecto del egreso (filtro del modal); sin la columna la clave se ignora.
                ...($this->usaProyecto() ? ['id_proyecto' => 'e.id_proyecto'] : []),
                'tipo'         => 'e.tipo_egreso',
                // Serie = establecimiento-puntoEmision (ej. "001-001"), tal como se
                // muestra en el selector "Serie" del buscador.
                'serie'        => "CONCAT(e.establecimiento,'-',e.punto_emision)",
                // sujeto:proveedor / empleado / otro
                'sujeto'       => "CASE WHEN e.id_proveedor IS NOT NULL THEN 'proveedor'
                                        WHEN e.id_empleado IS NOT NULL THEN 'empleado'
                                        ELSE 'otro' END",
                'id_concepto'  => 'e.id_egreso_concepto',
                'usuario'      => 'e.created_by',
                // asiento:si / asiento:no
                'asiento'      => "CASE WHEN e.id_asiento_contable IS NULL THEN 'no' ELSE 'si' END",
            ],
            'fecha'    => [ 'fecha' => 'e.fecha_emision', 'fecha_emision' => 'e.fecha_emision' ],
            'numerico' => [
                'monto' => 'e.monto_total',
                'total' => 'e.monto_total',
                // Comparación numérica: "298" encuentra "000000298" sin que el
                // usuario tenga que escribir los ceros a la izquierda, y sigue
                // siendo coincidencia EXACTA (el bucket numérico convierte ILIKE
                // en '=', nunca hace substring).
                'secuencial' => 'e.secuencial::numeric',
            ],
            'existe'   => [
                // cheque:001234 → egresos con ese cheque (columna "Cheque" del listado).
                'cheque' => ['tipo' => 'texto', 'col' => 'epf.numero_cheque',
                             'sql'  => "EXISTS (SELECT 1 FROM egresos_pagos epf
                                                WHERE epf.id_egreso = e.id AND epf.eliminado = FALSE
                                                  AND NULLIF(TRIM(epf.numero_cheque), '') IS NOT NULL AND {cond})"],
                // banco:pichincha → egresos pagados con un cheque de ese banco.
                'banco'  => ['tipo' => 'texto', 'col' => 'bef.nombre_banco',
                             'sql'  => "EXISTS (SELECT 1 FROM egresos_pagos epb
                                                JOIN empresa_formas_pago efb ON efb.id = epb.id_forma_pago
                                                JOIN bancos_ecuador bef ON bef.id = efb.id_banco
                                                WHERE epb.id_egreso = e.id AND epb.eliminado = FALSE
                                                  AND NULLIF(TRIM(epb.numero_cheque), '') IS NOT NULL AND {cond})"],
            ],
        ]);

        // Registros propios: sin acceso total, solo los egresos que creó el usuario.
        // En egresos_cabecera el creador está en created_by (no hay id_usuario). Se
        // agrega al WHERE compartido, así aplica igual al COUNT y a la consulta.
        if ($idUsuario !== null) {
            $where .= " AND e.created_by = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }

        // Una o varias columnas (Shift+clic en el listado), siempre validadas contra
        // MAPA_ORDEN, con e.id como desempate para que las filas empatadas no bailen
        // entre páginas.
        $ordenMulti = \App\Helpers\OrdenListado::normalizar(
            $ordenMulti !== [] ? $ordenMulti : [['col' => $ordenCol, 'dir' => $ordenDir]]
        );
        $orderBy = \App\Helpers\OrdenListado::clausula(
            $ordenMulti,
            $this->mapaOrden(),
            'e.fecha_emision',
            'e.id DESC'
        );

        // Rendimiento (2026-09-16): conteo + página en UNA consulta, y los tipos del
        // detalle (subconsulta por fila) calculados solo para las filas de la página.
        // Ver App\Helpers\ListadoPaginado.
        return \App\Helpers\ListadoPaginado::consultar(
            fn(string $sql, array $p) => $this->query($sql, $p)->fetchAll(PDO::FETCH_ASSOC),
            [
                'tabla'       => 'egresos_cabecera',
                'alias'       => 'e',
                'joinsFiltro' => $this->listadoJoins(),
                'joinsFinal'  => $this->listadoJoins(),
                'where'       => $where,
                'orderBy'     => $orderBy,
                'perPage'     => $perPage,
                'conBusqueda' => trim($buscar) !== '',   // sin buscar: forma liviana (ids por índice + COUNT aparte)
                'offset'      => $offset,
                // En pantalla (paginado) cada cheque trae además si ya se cobró; la
                // exportación (perPage 0 = todo) no lo muestra y se salta esa subconsulta.
                'select'      => $this->listadoSelect($perPage > 0),
            ],
            $params
        );
    }

    /**
     * Joins y columnas de cada fila del listado. Los comparten getListado() y
     * getFilaListado(): la fila del egreso recién guardado debe salir igual que en el
     * listado, y escribirlas dos veces dejaría una de las dos desfasada.
     */
    private const LISTADO_JOINS = "LEFT JOIN proveedores p ON e.id_proveedor = p.id
                LEFT JOIN empleados emp ON e.id_empleado = emp.id
                LEFT JOIN usuarios u ON e.created_by = u.id
                LEFT JOIN empresa_opciones_ingreso_egreso ec ON e.id_egreso_concepto = ec.id";

    private const LISTADO_SELECT = "e.*,
                       COALESCE(p.razon_social, emp.nombres_apellidos, e.beneficiario_nombre, 'N/A') AS sujeto_nombre,
                       COALESCE(p.identificacion, emp.identificacion, '') AS sujeto_ruc,
                       u.nombre AS usuario_nombre,
                       ec.nombre AS concepto_nombre,
                       (SELECT STRING_AGG(t, ',') FROM (
                           SELECT DISTINCT ed.tipo_documento AS t
                           FROM egresos_detalle ed
                           WHERE ed.id_egreso = e.id AND ed.eliminado = FALSE
                           ORDER BY t
                       ) sub) AS tipos_detalle";

    /** Joins del listado; con la columna id_proyecto suma el proyecto del egreso. */
    private function listadoJoins(): string
    {
        return self::LISTADO_JOINS . ($this->usaProyecto()
            ? "
                LEFT JOIN proyectos pry ON pry.id = e.id_proyecto AND pry.id_empresa = e.id_empresa"
            : '');
    }

    private function listadoSelect(bool $conCobro = true): string
    {
        return self::LISTADO_SELECT
            . ($this->usaProyecto() ? ', pry.nombre AS proyecto_nombre' : '')
            . ', ' . $this->sqlChequesListado($conCobro) . ' AS cheques_json';
    }

    /**
     * Columna "Cheque" del listado: los cheques del egreso como JSON, en el orden en que
     * se registraron — [{n: número, b: banco, e: estado (vigente|anulado), m: motivo de
     * anulación, c: fecha en que el banco lo cobró}]. El banco es el de la forma de pago
     * (la cuenta de la empresa contra la que se giró). NULL si el egreso no tiene cheques.
     * Corre solo para las filas de la página (ListadoPaginado arma el SELECT al final).
     *
     * @param bool $conCobro Incluir la fecha de cobro (Control Bancario). La exportación
     *        no la muestra y, como no pagina, se la salta.
     */
    private function sqlChequesListado(bool $conCobro): string
    {
        $cobro = $conCobro ? $this->sqlChequeFechaBanco('epl', 'efl') : 'NULL';
        return "(SELECT json_agg(json_build_object(
                        'n', TRIM(epl.numero_cheque),
                        'b', TRIM(bel.nombre_banco),
                        'e', COALESCE(epl.estado_cheque, 'vigente'),
                        'm', epl.motivo_anulacion_cheque,
                        'c', {$cobro}
                    ) ORDER BY epl.id)
                 FROM egresos_pagos epl
                 LEFT JOIN empresa_formas_pago efl ON efl.id = epl.id_forma_pago
                 LEFT JOIN bancos_ecuador bel ON bel.id = efl.id_banco
                 WHERE epl.id_egreso = e.id AND epl.eliminado = FALSE
                   AND NULLIF(TRIM(epl.numero_cheque), '') IS NOT NULL)";
    }

    /** MAPA_ORDEN sin `proyecto` mientras la instalación no tenga la columna. */
    private function mapaOrden(): array
    {
        $mapa = self::MAPA_ORDEN;
        if (!$this->usaProyecto()) {
            unset($mapa['proyecto']);
        }
        return $mapa;
    }

    /**
     * Una fila del listado (mismas columnas que getListado()) para el egreso recién
     * guardado: la vista la usa para actualizar ese registro en el listado sin perder la
     * página, el orden ni los filtros. Mismo alcance que el listado (empresa, no eliminado,
     * ambiente y registros propios): null si el egreso no se vería en él.
     */
    public function getFilaListado(int $id, int $idEmpresa, ?int $idUsuario = null): ?array
    {
        $params = [':id' => $id, ':id_empresa' => $idEmpresa];
        $where  = "WHERE e.id = :id AND e.id_empresa = :id_empresa AND e.eliminado = false
                     AND e.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)";
        if ($idUsuario !== null) {
            $where .= " AND e.created_by = :id_usuario";
            $params[':id_usuario'] = $idUsuario;
        }

        $sql = "SELECT " . $this->listadoSelect() . "
                FROM egresos_cabecera e
                " . $this->listadoJoins() . "
                $where";

        $fila = $this->query($sql, $params)->fetch(PDO::FETCH_ASSOC);
        return $fila ?: null;
    }

    /**
     * Egresos del rango de fechas o de números para exportación masiva (Descargas Masivas).
     * Sin paginar; el llamador (DescargaMasivaService) valida el límite de cantidad.
     */
    public function getParaDescargaMasiva(int $idEmpresa, ?string $fechaDesde, ?string $fechaHasta, ?int $numeroDesde, ?int $numeroHasta, ?int $idUsuarioFiltro, ?int $idTercero = null): array
    {
        $params = [':id_empresa' => $idEmpresa];
        $where = "WHERE e.id_empresa = :id_empresa AND e.eliminado = false
                   " . $this->condicionRangoDescargaMasiva('e.', $fechaDesde, $fechaHasta, $numeroDesde, $numeroHasta, $params);
        $where .= $this->condicionTerceroDescargaMasiva('e.id_proveedor', $idTercero, $params);
        if ($idUsuarioFiltro !== null) {
            $where .= ' AND e.created_by = :id_usuario_filtro';
            $params[':id_usuario_filtro'] = $idUsuarioFiltro;
        }
        $sql = "SELECT e.id, e.establecimiento, e.punto_emision, e.secuencial, e.fecha_emision, e.estado
                FROM egresos_cabecera e
                $where
                ORDER BY e.fecha_emision ASC, e.id ASC";
        return $this->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPorId(int $id, int $idEmpresa): ?array
    {
        // Proyecto del documento: la columna llega con database/2026-10-30_ingresos_egresos_proyecto.sql.
        [$selProyecto, $joinProyecto] = $this->usaProyecto()
            ? ['pry.nombre AS proyecto_nombre,', 'LEFT JOIN proyectos pry ON pry.id = e.id_proyecto AND pry.id_empresa = e.id_empresa']
            : ['', ''];
        $sql = "SELECT e.*, {$selProyecto}
                       COALESCE(p.razon_social, emp.nombres_apellidos, e.beneficiario_nombre, 'N/A') AS sujeto_nombre,
                       COALESCE(p.identificacion, emp.identificacion, '') AS sujeto_ruc,
                       COALESCE(p.email, emp.email) AS sujeto_email,
                       u.nombre AS usuario_nombre,
                       ec.nombre AS concepto_nombre
                FROM egresos_cabecera e
                LEFT JOIN proveedores p ON e.id_proveedor = p.id
                LEFT JOIN empleados emp ON e.id_empleado = emp.id
                LEFT JOIN usuarios u ON e.created_by = u.id
                LEFT JOIN empresa_opciones_ingreso_egreso ec ON e.id_egreso_concepto = ec.id
                {$joinProyecto}
                WHERE e.id = :id AND e.id_empresa = :id_empresa AND e.eliminado = FALSE";
        
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getDetalles(int $idEgreso): array
    {
        $sql = "SELECT ed.*, COALESCE(c.fecha_emision, l.fecha_emision, si.fecha_emision) AS fecha_documento,
                       pc.codigo AS cuenta_codigo, pc.nombre AS cuenta_nombre
                FROM egresos_detalle ed
                LEFT JOIN compras_cabecera c ON ed.tipo_documento = 'COMPRA' AND ed.id_referencia_documento = c.id
                LEFT JOIN liquidaciones_cabecera l ON ed.tipo_documento = 'LIQUIDACION' AND ed.id_referencia_documento = l.id
                LEFT JOIN saldos_iniciales_cxp si ON ed.tipo_documento = 'SALDO_INICIAL' AND ed.id_referencia_documento = si.id
                LEFT JOIN plan_cuentas pc ON pc.id = ed.id_cuenta_contable
                WHERE ed.id_egreso = ? AND ed.eliminado = FALSE
                ORDER BY ed.id ASC";
        return $this->query($sql, [$idEgreso])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getPagos(int $idEgreso): array
    {
        $sql = "SELECT ep.id, ep.id_egreso, ep.id_forma_pago, ep.monto, ep.referencia,
                       ep.tipo_operacion_bancaria, ep.numero_cheque, ep.fecha_cobro, ep.beneficiario_cheque,
                       ep.estado_cheque, ep.motivo_anulacion_cheque, ep.anulado_cheque_at,
                       COALESCE(efc.nombre, 'Forma de pago no disponible') AS forma_pago_nombre,
                       efc.tipo AS forma_pago_tipo,
                       be.nombre_banco AS banco_nombre,
                       " . $this->sqlChequeConciliado('ep', 'efc') . " AS cheque_conciliado,
                       " . $this->sqlChequeFechaBanco('ep', 'efc') . " AS cheque_fecha_banco
                FROM egresos_pagos ep
                -- LEFT JOIN: si la forma de pago ya no existe (borrado físico fuera del sistema),
                -- el pago se sigue mostrando; con INNER JOIN desaparecía y el egreso quedaba
                -- «sin formas de pago» aunque sí tuviera el monto registrado.
                LEFT JOIN empresa_formas_pago efc ON ep.id_forma_pago = efc.id
                LEFT JOIN bancos_ecuador be ON be.id = efc.id_banco
                WHERE ep.id_egreso = ? AND ep.eliminado = FALSE
                ORDER BY ep.id ASC";
        return $this->query($sql, [$idEgreso])->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Subconsulta EXISTS: TRUE si el cheque del pago ya fue conciliado en Control
     * Bancario (tiene fecha_banco), es decir "reportado como cobrado".
     *
     * Dos anclajes posibles, según cómo Control Bancario haya podido anotar ese
     * movimiento (ver 20260824_control_bancario_sin_contabilidad.sql):
     *  1. Cuenta CON contabilidad: la anotación cuelga de la línea bancaria del
     *     asiento del egreso (misma cuenta contable).
     *  2. Cuenta SIN cuenta contable (empresa que no lleva contabilidad): no hay
     *     asiento, la anotación cuelga del propio pago (origen_tipo/origen_id).
     * Sin la segunda rama, un cheque ya cobrado de esas empresas se seguía viendo
     * como "en circulación" y el sistema dejaba editarle la fecha o anularlo.
     */
    private function sqlChequeConciliado(string $ep, string $fp): string
    {
        return "(EXISTS (
                    SELECT 1
                    FROM asientos_contables_cabecera acc
                    JOIN asientos_contables_detalle acd ON acd.id_asiento = acc.id AND acd.eliminado = FALSE
                    JOIN control_bancario_movimientos cbm ON cbm.id_asiento_detalle = acd.id AND cbm.eliminado = FALSE
                    WHERE acc.modulo_origen = 'egreso'
                      AND acc.id_referencia_origen = {$ep}.id_egreso
                      AND acd.id_cuenta_contable = {$fp}.id_cuenta_contable
                      AND cbm.fecha_banco IS NOT NULL
                ) OR EXISTS (
                    SELECT 1
                    FROM control_bancario_movimientos cbm2
                    WHERE cbm2.origen_tipo = 'egreso'
                      AND cbm2.origen_id = {$ep}.id
                      AND cbm2.eliminado = FALSE
                      AND cbm2.fecha_banco IS NOT NULL
                ))";
    }

    /**
     * Fecha en que el banco hizo efectivo el cheque (la Fecha Banco de Control Bancario),
     * por cualquiera de los dos anclajes de sqlChequeConciliado(). NULL si aún no se cobró.
     * Solo para mostrarla junto al estado del cheque en la fila del pago.
     */
    private function sqlChequeFechaBanco(string $ep, string $fp): string
    {
        return "(SELECT MIN(m.fecha_banco)
                 FROM control_bancario_movimientos m
                 WHERE m.eliminado = FALSE
                   AND m.fecha_banco IS NOT NULL
                   AND (
                         (m.origen_tipo = 'egreso' AND m.origen_id = {$ep}.id)
                         OR m.id_asiento_detalle IN (
                                SELECT acd2.id
                                FROM asientos_contables_cabecera acc2
                                JOIN asientos_contables_detalle acd2 ON acd2.id_asiento = acc2.id AND acd2.eliminado = FALSE
                                WHERE acc2.modulo_origen = 'egreso'
                                  AND acc2.id_referencia_origen = {$ep}.id_egreso
                                  AND acd2.id_cuenta_contable = {$fp}.id_cuenta_contable
                            )
                       ))";
    }

    /** Un pago-cheque con su estado de conciliación, para validar la edición de fecha. */
    public function getPagoChequeParaEdicion(int $idEmpresa, int $idPago): ?array
    {
        $sql = "SELECT ep.id, ep.id_egreso, ep.tipo_operacion_bancaria, ep.fecha_cobro,
                       ep.numero_cheque, ep.estado_cheque,
                       e.estado AS egreso_estado, e.fecha_emision,
                       " . $this->sqlChequeConciliado('ep', 'efc') . " AS cheque_conciliado
                FROM egresos_pagos ep
                LEFT JOIN empresa_formas_pago efc ON ep.id_forma_pago = efc.id
                INNER JOIN egresos_cabecera e ON ep.id_egreso = e.id
                WHERE ep.id = ? AND e.id_empresa = ? AND ep.eliminado = FALSE
                LIMIT 1";
        $row = $this->query($sql, [$idPago, $idEmpresa])->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Actualiza solo la fecha de cobro de un pago-cheque. */
    public function actualizarFechaCobro(int $idPago, string $fecha): void
    {
        $this->query("UPDATE egresos_pagos SET fecha_cobro = :f WHERE id = :id",
            [':f' => $fecha, ':id' => $idPago]);
    }

    /**
     * Anula un cheque puntual dejando la fila intacta (no se borra ni se marca
     * `eliminado`): queda visible en el historial de pagos del egreso, y su
     * monto deja de contarse en el asiento contable (AsientoBuilderService)
     * y en Control Bancario / Impresión de Cheques.
     */
    public function anularCheque(int $idPago, string $motivo, int $idUsuario): void
    {
        $sql = "UPDATE egresos_pagos
                SET estado_cheque = 'anulado', motivo_anulacion_cheque = :motivo,
                    anulado_cheque_at = CURRENT_TIMESTAMP, anulado_cheque_by = :usr
                WHERE id = :id AND COALESCE(estado_cheque, 'vigente') = 'vigente'";
        $this->query($sql, [':motivo' => $motivo, ':usr' => $idUsuario, ':id' => $idPago]);
    }

    /** Actualiza el nombre a imprimir en el cheque (override; null = usa el beneficiario del egreso). */
    public function actualizarBeneficiarioCheque(int $idPago, ?string $nombre): void
    {
        $nombre = $nombre !== null ? mb_strtoupper(trim($nombre), 'UTF-8') : null;
        $this->query("UPDATE egresos_pagos SET beneficiario_cheque = :b WHERE id = :id",
            [':b' => ($nombre !== null && $nombre !== '') ? $nombre : null, ':id' => $idPago]);
    }

    /**
     * Conceptos de egreso activos, con la cuenta VIGENTE del concepto en Egresos
     * (`cuenta_id` / `cuenta_codigo` / `cuenta_nombre`): manda el asiento programado de la
     * naturaleza ('opcion_egreso') y la columna del módulo queda de respaldo. Es el mismo
     * COALESCE que usan el asiento (AsientoBuilderService::generarAsientoEgreso), Configuración
     * Contable y el módulo de Opciones; antes aquí se leía solo la columna, así que una cuenta
     * configurada únicamente en Configuración Contable no llegaba al modal. `id_cuenta_contable`
     * (de o.*) sigue siendo esa columna tal cual.
     *
     * LATERAL + LIMIT 1: asientos_programados no tiene índice único por referencia, y una regla
     * duplicada no debe duplicar el botón del concepto.
     */
    /**
     * Conceptos ACTIVOS del módulo. Con $soloId devuelve únicamente ese concepto, esté activo o
     * no: es el concepto de un documento ya guardado (p. ej. migrado y luego desactivado), que
     * el modal debe seguir mostrando con su cuenta.
     */
    public function getConceptosEgreso(int $idEmpresa, ?int $soloId = null): array
    {
        $filtro = $soloId === null
            ? "AND o.aplica_egresos = TRUE AND UPPER(o.estado) = 'ACTIVO'"
            : 'AND o.id = :solo_id';
        $params = [':id_empresa' => $idEmpresa];
        if ($soloId !== null) {
            $params[':solo_id'] = $soloId;
        }
        $sql = "SELECT o.*,
                       COALESCE(ap.id_cuenta, o.id_cuenta_contable) AS cuenta_id,
                       pc.codigo AS cuenta_codigo,
                       pc.nombre AS cuenta_nombre
                FROM empresa_opciones_ingreso_egreso o
                LEFT JOIN LATERAL (
                    SELECT ap.id_cuenta
                    FROM asientos_programados ap
                    WHERE ap.id_referencia = o.id
                      AND ap.tipo_referencia = 'opcion_egreso'
                      AND ap.id_empresa = o.id_empresa
                      AND ap.eliminado = false
                    ORDER BY ap.id DESC
                    LIMIT 1
                ) ap ON true
                LEFT JOIN plan_cuentas pc ON pc.id = COALESCE(ap.id_cuenta, o.id_cuenta_contable)
                WHERE o.id_empresa = :id_empresa
                  {$filtro}
                  AND o.eliminado = FALSE
                ORDER BY o.nombre ASC";
        return $this->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Documentos de nómina pendientes de un empleado: líneas de rol + anticipos/préstamos. */
    public function getDocumentosPendientesEmpleado(int $idEmpleado, int $idEmpresa): array
    {
        // Utilidades (participación 15%): una fila por trabajador y ejercicio, calculada en
        // modulos/utilidades. Lo que se paga es el valor tras el tope de 24 SBU (el excedente
        // va al IESS, no al trabajador). El bloque solo entra si ya se ejecutó el SQL del
        // módulo (database/migrations/20261008_create_utilidades.sql): el código se despliega
        // antes que la base y, sin esta guarda, Egresos → Nómina caería con error 500.
        $cteUtilidades = '';
        $unionUtilidades = '';
        if ($this->tablaExiste('utilidades_detalle') && $this->tablaExiste('utilidades_cabecera')) {
            $cteUtilidades = ",
                pagado_ut AS (
                    SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                    FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                    WHERE d.tipo_documento = 'UTILIDADES' AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                    GROUP BY d.id_referencia_documento
                )";
            $unionUtilidades = "UNION ALL
                SELECT 'UTILIDADES' AS tipo_doc_bd, ud.id,
                       'Utilidades ' || uc.anio AS numero_documento,
                       uc.fecha_emision,
                       ud.valor AS monto_total,
                       COALESCE(put.total_pagado, 0) AS monto_pagado_previo,
                       (ud.valor - COALESCE(put.total_pagado, 0)) AS saldo_pendiente,
                       0 AS dias_credito
                FROM utilidades_detalle ud
                INNER JOIN utilidades_cabecera uc ON uc.id = ud.id_cabecera
                LEFT JOIN pagado_ut put ON put.id_referencia_documento = ud.id
                WHERE ud.id_empleado = :id_emp AND ud.id_empresa = :id_empresa
                  AND uc.eliminado = FALSE AND ud.valor > 0
                  AND ROUND(ud.valor - COALESCE(put.total_pagado, 0), 2) > 0";
        }

        // Rol vs. semanas/quincenas, anticipos y préstamos: no ofrecer lo que todavía no se
        // puede pagar (ver sqlLineaRolPagable).
        $filtroRolPagable = $this->sqlLineaRolPagable('rd', 'rc');
        $filtroAntPagable = ' AND NOT ' . $this->sqlRolDelAnticipoPagado('n', '');
        $filtroPrePagable = ' AND NOT EXISTS (SELECT 1 ' . $this->sqlCuotasPrestamoPerdidas('n.id_empresa', 'n.id_empleado', '') . ')';

        $sql = "WITH pagado_rol AS (
                    SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                    FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                    WHERE d.tipo_documento = 'ROL' AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                    GROUP BY d.id_referencia_documento
                ),
                pagado_ant AS (
                    SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                    FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                    WHERE d.tipo_documento = 'ANTICIPO' AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                    GROUP BY d.id_referencia_documento
                ),
                pagado_pre AS (
                    SELECT d.tipo_documento, d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                    FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                    WHERE d.tipo_documento = 'PRESTAMO9'
                      AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                    GROUP BY d.tipo_documento, d.id_referencia_documento
                ),
                pagado_dc AS (
                    SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                    FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                    WHERE d.tipo_documento = 'DECIMO_CUARTO' AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                    GROUP BY d.id_referencia_documento
                ),
                pagado_dt AS (
                    SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                    FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                    WHERE d.tipo_documento = 'DECIMO_TERCERO' AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                    GROUP BY d.id_referencia_documento
                ){$cteUtilidades}
                SELECT 'ROL' AS tipo_doc_bd, rd.id,
                       (CASE rc.tipo_rol WHEN 'MENSUAL' THEN 'Rol Mensual' WHEN 'QUINCENA' THEN 'Quincena' WHEN 'SEMANAL' THEN 'Semanal' ELSE 'Rol' END)
                           || ' ' || rc.periodo_mes || '/' || rc.periodo_anio AS numero_documento,
                       rc.fecha_pago AS fecha_emision,
                       rd.neto AS monto_total,
                       COALESCE(p.total_pagado, 0) AS monto_pagado_previo,
                       (rd.neto - COALESCE(p.total_pagado, 0)) AS saldo_pendiente,
                       0 AS dias_credito
                FROM rol_detalle rd
                INNER JOIN rol_cabecera rc ON rc.id = rd.id_rol
                LEFT JOIN pagado_rol p ON p.id_referencia_documento = rd.id
                WHERE rd.id_empleado = :id_emp AND rd.id_empresa = :id_empresa
                  AND rc.eliminado = FALSE AND rc.estado IN ('generado','pagado','contabilizado')
                  AND ROUND(rd.neto - COALESCE(p.total_pagado, 0), 2) > 0
                  {$filtroRolPagable}
                UNION ALL
                SELECT 'ANTICIPO' AS tipo_doc_bd, n.id,
                       n.tipo_nombre || ' ' || n.periodo_mes || '/' || n.periodo_anio AS numero_documento,
                       n.fecha AS fecha_emision,
                       n.valor AS monto_total,
                       COALESCE(pa.total_pagado, 0) AS monto_pagado_previo,
                       (n.valor - COALESCE(pa.total_pagado, 0)) AS saldo_pendiente,
                       0 AS dias_credito
                FROM novedades n
                LEFT JOIN pagado_ant pa ON pa.id_referencia_documento = n.id
                WHERE n.id_empleado = :id_emp AND n.id_empresa = :id_empresa
                  AND n.eliminado = FALSE AND n.estado = 'activo' AND n.tipo_codigo IN (" . \App\models\CatalogoNovedades::sqlPagoPorEgreso() . ")
                  AND n.desembolsado_migrado = FALSE
                  AND ROUND(n.valor - COALESCE(pa.total_pagado, 0), 2) > 0
                  {$filtroAntPagable}
                UNION ALL
                -- Solo el préstamo tipo 9 (Préstamo Empresa) requiere desembolso por egreso:
                -- el 7 (Quirografario) y el 8 (Hipotecario) los desembolsa el IESS/banco
                -- directo al empleado, no la empresa, así que su cuota descuenta directo en
                -- el rol sin pasar por aquí (ver CatalogoNovedades::CODS_PRESTAMO).
                SELECT ('PRESTAMO' || n.tipo_codigo) AS tipo_doc_bd, n.id_empleado AS id,
                       MAX(n.tipo_nombre) || ' (desembolso)' AS numero_documento,
                       MIN(n.fecha) AS fecha_emision,
                       SUM(n.valor) AS monto_total,
                       COALESCE(pp.total_pagado, 0) AS monto_pagado_previo,
                       (SUM(n.valor) - COALESCE(pp.total_pagado, 0)) AS saldo_pendiente,
                       0 AS dias_credito
                FROM novedades n
                LEFT JOIN pagado_pre pp ON pp.tipo_documento = ('PRESTAMO' || n.tipo_codigo) AND pp.id_referencia_documento = n.id_empleado
                WHERE n.id_empleado = :id_emp AND n.id_empresa = :id_empresa
                  AND n.eliminado = FALSE AND n.estado = 'activo' AND n.tipo_codigo = '9'
                  AND n.desembolsado_migrado = FALSE
                  {$filtroPrePagable}
                GROUP BY n.id_empleado, n.tipo_codigo, pp.total_pagado
                HAVING ROUND(SUM(n.valor) - COALESCE(pp.total_pagado, 0), 2) > 0
                UNION ALL
                SELECT 'DECIMO_CUARTO' AS tipo_doc_bd, dcd.id,
                       'Décimo Cuarto ' || dcc.anio || ' (' ||
                           CASE WHEN dcc.region_grupo = 'sierra_amazonia' THEN 'Sierra/Amazonía' ELSE 'Costa/Insular' END
                       || ')' AS numero_documento,
                       dcc.fecha_emision,
                       dcd.valor AS monto_total,
                       COALESCE(pdc.total_pagado, 0) AS monto_pagado_previo,
                       (dcd.valor - COALESCE(pdc.total_pagado, 0)) AS saldo_pendiente,
                       0 AS dias_credito
                FROM decimo_cuarto_detalle dcd
                INNER JOIN decimo_cuarto_cabecera dcc ON dcc.id = dcd.id_cabecera
                LEFT JOIN pagado_dc pdc ON pdc.id_referencia_documento = dcd.id
                WHERE dcd.id_empleado = :id_emp AND dcd.id_empresa = :id_empresa
                  AND dcc.eliminado = FALSE AND dcd.mensualiza = FALSE AND dcd.valor > 0
                  AND ROUND(dcd.valor - COALESCE(pdc.total_pagado, 0), 2) > 0
                UNION ALL
                SELECT 'DECIMO_TERCERO' AS tipo_doc_bd, dtd.id,
                       'Décimo Tercero ' || dtc.anio AS numero_documento,
                       dtc.fecha_emision,
                       dtd.valor AS monto_total,
                       COALESCE(pdt.total_pagado, 0) AS monto_pagado_previo,
                       (dtd.valor - COALESCE(pdt.total_pagado, 0)) AS saldo_pendiente,
                       0 AS dias_credito
                FROM decimo_tercero_detalle dtd
                INNER JOIN decimo_tercero_cabecera dtc ON dtc.id = dtd.id_cabecera
                LEFT JOIN pagado_dt pdt ON pdt.id_referencia_documento = dtd.id
                WHERE dtd.id_empleado = :id_emp AND dtd.id_empresa = :id_empresa
                  AND dtc.eliminado = FALSE AND dtd.mensualiza = FALSE AND dtd.valor > 0
                  AND ROUND(dtd.valor - COALESCE(pdt.total_pagado, 0), 2) > 0
                {$unionUtilidades}
                ORDER BY numero_documento ASC";
        return $this->query($sql, [':id_emp' => $idEmpleado, ':id_empresa' => $idEmpresa])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getDocumentosPendientesProveedor(int $idProveedor, int $idEmpresa): array
    {
        // Solo compras que se pueden pagar: ni pendientes de aprobación, ni rechazadas, ni anuladas.
        $compraPagable = \App\Helpers\TiposComprobanteCompra::sqlCompraPagable('c.estado');

        // Calcular acumulado pagado previamente en egresos registrados
        $sql = "WITH pagado AS (
                    SELECT d.tipo_documento, d.id_referencia_documento, SUM(d.monto_pagado) as total_pagado
                    FROM egresos_detalle d
                    INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                    WHERE e.estado != 'anulado' 
                      AND e.eliminado = FALSE
                      AND d.eliminado = FALSE
                    GROUP BY d.tipo_documento, d.id_referencia_documento
                ),
                nc_nd AS (
                    -- Notas de crédito ('04') y débito ('05') de compra, enlazadas a la factura por documento_modificado
                    SELECT nc.id_empresa, nc.id_proveedor, nc.documento_modificado,
                           SUM(CASE WHEN nc.tipo_comprobante = '04' THEN nc.importe_total ELSE 0 END) AS total_nc,
                           SUM(CASE WHEN nc.tipo_comprobante = '05' THEN nc.importe_total ELSE 0 END) AS total_nd
                    FROM compras_cabecera nc
                    WHERE nc.tipo_comprobante IN ('04','05')
                      AND nc.eliminado = FALSE
                      AND nc.id_empresa = :id_empresa
                    GROUP BY nc.id_empresa, nc.id_proveedor, nc.documento_modificado
                )
                -- Unimos Compras (compras_cabecera) y Liquidaciones (liquidaciones_cabecera)
                SELECT 'COMPRA' as tipo_doc_bd, c.id,
                       CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov) AS numero_documento,
                       c.fecha_emision,
                       -- + total_terceros: rubros que la planilla de luz/agua recauda para
                       -- terceros (bomberos, tasa de basura). Fuera del importe declarado al
                       -- SRI, pero dentro de lo que se le transfiere al proveedor.
                       (c.importe_total + COALESCE(c.total_terceros, 0)) AS monto_total,
                       COALESCE(p.total_pagado, 0) AS monto_pagado_previo,
                       (c.importe_total + COALESCE(c.total_terceros, 0) - COALESCE(p.total_pagado, 0) - COALESCE(nn.total_nc, 0) + COALESCE(nn.total_nd, 0)) AS saldo_pendiente,
                       0 AS dias_credito
                FROM compras_cabecera c
                LEFT JOIN pagado p ON c.id = p.id_referencia_documento AND p.tipo_documento = 'COMPRA'
                LEFT JOIN nc_nd nn ON nn.id_empresa = c.id_empresa
                                  AND nn.id_proveedor = c.id_proveedor
                                  AND nn.documento_modificado = CONCAT(c.establecimiento_prov,'-',c.punto_emision_prov,'-',c.secuencial_prov)
                WHERE c.id_proveedor = :id_prov
                  AND c.id_empresa = :id_empresa
                  AND c.eliminado = FALSE
                  AND COALESCE(c.tipo_comprobante, '01') NOT IN ('04','05')
                  AND {$compraPagable}
                  AND c.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                  AND ROUND(c.importe_total + COALESCE(c.total_terceros, 0) - COALESCE(p.total_pagado, 0) - COALESCE(nn.total_nc, 0) + COALESCE(nn.total_nd, 0), 2) > 0
                UNION ALL
                SELECT 'LIQUIDACION' as tipo_doc_bd, l.id,
                       CONCAT(l.establecimiento,'-',l.punto_emision,'-',l.secuencial) AS numero_documento,
                       l.fecha_emision,
                       l.importe_total AS monto_total,
                       COALESCE(p.total_pagado, 0) AS monto_pagado_previo,
                       (l.importe_total - COALESCE(p.total_pagado, 0)) AS saldo_pendiente,
                       0 AS dias_credito
                FROM liquidaciones_cabecera l
                LEFT JOIN pagado p ON l.id = p.id_referencia_documento AND p.tipo_documento = 'LIQUIDACION'
                WHERE l.id_proveedor = :id_prov
                  AND l.id_empresa = :id_empresa
                  AND l.eliminado = FALSE
                  AND l.estado = 'autorizado'
                  AND l.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                  AND ROUND(l.importe_total - COALESCE(p.total_pagado, 0), 2) > 0
                  AND NOT " . \App\Helpers\LiquidacionPagoAnterior::flag('l') . " -- pagada en el sistema anterior
                ORDER BY fecha_emision ASC";

        return $this->query($sql, [
            ':id_prov' => $idProveedor,
            ':id_empresa' => $idEmpresa
        ])->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insertCabecera(array $data): int
    {
        $sql = "INSERT INTO egresos_cabecera (
                    id_empresa, id_punto_emision, establecimiento, punto_emision, secuencial, numero_egreso,
                    fecha_emision, tipo_egreso, tipo_sujeto, id_proveedor, id_empleado, id_egreso_concepto,
                    monto_total, observaciones, estado, tipo_ambiente, created_by, updated_by
                ) VALUES (
                    :id_empresa, :id_punto, :est, :pto, :sec, :num,
                    :fecha, :tipo_egreso, :tipo_sujeto, :id_prov, :id_emp, :id_conc,
                    :total, :obs, :estado,
                    (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa),
                    :usr, :usr
                ) RETURNING id";

        $st = $this->db->prepare($sql);
        $st->execute([
            ':id_empresa'   => (int) $data['id_empresa'],
            ':id_punto'     => !empty($data['id_punto_emision']) ? (int)$data['id_punto_emision'] : null,
            ':est'          => $data['establecimiento'] ?? null,
            ':pto'          => $data['punto_emision'] ?? null,
            // Formato canónico (9 dígitos): ver la nota de IngresoRepository::insertCabecera.
            ':sec'          => \App\Helpers\SecuencialFormato::normalizar($data['secuencial'] ?? null),
            ':num'          => $data['numero_egreso'],
            ':fecha'        => $data['fecha_emision'],
            ':tipo_egreso'  => $data['tipo_egreso'],
            ':tipo_sujeto'  => $data['tipo_sujeto'],
            ':id_prov'      => !empty($data['id_proveedor']) ? (int)$data['id_proveedor'] : null,
            ':id_emp'       => !empty($data['id_empleado']) ? (int)$data['id_empleado'] : null,
            ':id_conc'      => !empty($data['id_egreso_concepto']) ? (int)$data['id_egreso_concepto'] : null,
            ':total'        => (float) $data['monto_total'],
            ':obs'          => $data['observaciones'] ?? null,
            ':estado'       => $data['estado'] ?? 'registrado',
            ':usr'          => (int) $data['usuario_id']
        ]);

        return (int) $st->fetchColumn();
    }

    public function insertDetalle(array $data): void
    {
        $sql = "INSERT INTO egresos_detalle (
                    id_egreso, tipo_documento, id_referencia_documento, numero_documento,
                    descripcion, monto_documento, saldo_anterior, monto_pagado, saldo_actual, id_cuenta_contable
                ) VALUES (
                    :id_egreso, :tipo_doc, :id_ref, :num_doc, :desc, :monto_doc, :saldo_ant, :monto_pag, :saldo_act, :id_cuenta
                )";
        $this->query($sql, [
            ':id_egreso'    => (int) $data['id_egreso'],
            ':tipo_doc'     => $data['tipo_documento'],
            ':id_ref'       => !empty($data['id_referencia_documento']) ? (int)$data['id_referencia_documento'] : null,
            ':num_doc'      => $data['numero_documento'] ?? null,
            ':desc'         => $data['descripcion'] ?? null,
            ':monto_doc'    => (float) ($data['monto_documento'] ?? 0),
            ':saldo_ant'    => (float) ($data['saldo_anterior'] ?? 0),
            ':monto_pag'    => (float) ($data['monto_pagado'] ?? 0),
            ':saldo_act'    => (float) ($data['saldo_actual'] ?? 0),
            ':id_cuenta'    => !empty($data['id_cuenta_contable']) ? (int) $data['id_cuenta_contable'] : null,
        ]);
    }

    public function insertPago(array $data): void
    {
        $benef = mb_strtoupper(trim((string) ($data['beneficiario_cheque'] ?? '')), 'UTF-8');
        $sql = "INSERT INTO egresos_pagos (
                    id_egreso, id_forma_pago, monto, referencia,
                    tipo_operacion_bancaria, numero_cheque, fecha_cobro, beneficiario_cheque
                ) VALUES (
                    :id_egreso, :id_forma, :monto, :ref,
                    :tipo_op, :num_chq, :fec_cob, :benef
                )";
        // Mismo capado que IngresoRepository::insertPago(): referencia es varchar(100) y campo
        // libre. Aquí además la llena código nuestro con texto sin tope —ComprasController
        // manda las observaciones del pago cuando no hay nº de operación—, así que el
        // SQLSTATE[22001] no dependía siquiera de lo que escribiera el usuario.
        $this->query($sql, [
            ':id_egreso'  => (int) $data['id_egreso'],
            ':id_forma'   => (int) $data['id_forma_pago'],
            ':monto'      => (float) $data['monto'],
            ':ref'        => $this->caparTexto('referencia', $data['referencia'] ?? null, 'egresos_pagos'),
            ':tipo_op'    => $data['tipo_operacion_bancaria'] ?? null,
            ':num_chq'    => $this->caparTexto('numero_cheque', $data['numero_cheque'] ?? null, 'egresos_pagos'),
            ':fec_cob'    => !empty($data['fecha_cobro']) ? $data['fecha_cobro'] : null,
            ':benef'      => $benef !== '' ? $this->caparTexto('beneficiario_cheque', $benef, 'egresos_pagos') : null
        ]);
    }

    public function anular(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $sql = "UPDATE egresos_cabecera SET estado = 'anulado', updated_by = :usr, updated_at = CURRENT_TIMESTAMP
                WHERE id = :id AND id_empresa = :emp AND eliminado = FALSE";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':emp' => $idEmpresa, ':usr' => $idUsuario]);
        return $st->rowCount() > 0;
    }

    /**
     * Red Contable: el revisor aprobó el documento «en revisión» → «registrado». Solo cambia
     * si sigue en revisión (devuelve false si otro ya lo resolvió).
     */
    public function aprobarRevision(int $id, int $idEmpresa, int $idUsuario): bool
    {
        $st = $this->db->prepare(
            "UPDATE egresos_cabecera SET estado = 'registrado', updated_at = CURRENT_TIMESTAMP, updated_by = :usr
              WHERE id = :id AND id_empresa = :emp AND eliminado = FALSE AND estado = 'en_revision'"
        );
        $st->execute([':usr' => $idUsuario, ':id' => $id, ':emp' => $idEmpresa]);
        return $st->rowCount() > 0;
    }

    /** ¿Ya existe la columna id_proyecto (database/2026-10-30_ingresos_egresos_proyecto.sql)? */
    public function usaProyecto(): bool
    {
        return $this->columnaExiste('egresos_cabecera', 'id_proyecto');
    }

    /** Fija (o quita con null) el proyecto del egreso. Sin la columna no hace nada. */
    public function updateProyecto(int $id, int $idEmpresa, ?int $idProyecto): void
    {
        if (!$this->usaProyecto()) {
            return;
        }
        $this->query(
            "UPDATE egresos_cabecera SET id_proyecto = ? WHERE id = ? AND id_empresa = ?",
            [$idProyecto, $id, $idEmpresa]
        );
    }

    /** Enlaza (o desvincula con null) el asiento contable generado al egreso. */
    public function updateAsientoContable(int $idEgreso, ?int $idAsiento): void
    {
        $this->query(
            "UPDATE egresos_cabecera SET id_asiento_contable = ? WHERE id = ?",
            [$idAsiento !== null && $idAsiento > 0 ? $idAsiento : null, $idEgreso]
        );
    }
    
    public function existeSecuencial(int $idEmpresa, int $idEstablecimiento, int $idPunto, string $secuencial): bool
    {
        $sql = "SELECT COUNT(*) FROM egresos_cabecera
                WHERE id_empresa = ? AND establecimiento = (SELECT codigo FROM empresa_establecimiento WHERE id = ?)
                  AND punto_emision = (SELECT codigo_punto FROM empresa_punto_emision WHERE id = ?)
                  AND secuencial = ? AND eliminado = FALSE
                  AND tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = ?)";
        // Formato canónico, igual que insertCabecera (si no, la comparación de texto falla).
        return (int) $this->query($sql, [$idEmpresa, $idEstablecimiento, $idPunto,
            \App\Helpers\SecuencialFormato::normalizar($secuencial), $idEmpresa])->fetchColumn() > 0;
    }

    public function buscarDocumentosPendientesEgreso(int $idEmpresa, string $q = '', string $tipo = 'COMPRA', ?int $excluirEgresoId = null, ?string $fechaDesde = null, ?string $fechaHasta = null, ?int $soloId = null, ?string $soloTipoDocBd = null): array
    {
        $params     = [':id_empresa' => $idEmpresa];
        $excluirSql = '';

        if ($excluirEgresoId !== null) {
            $excluirSql = " AND e.id <> :excluir";
            $params[':excluir'] = $excluirEgresoId;
        }

        // Filtro de fecha de emisión (opcional): cada rama arma su propio snippet
        // porque la columna de origen tiene alias distinto (cb./l./u.fecha_emision).
        $filtroFecha = function (string $col) use ($fechaDesde, $fechaHasta, &$params): string {
            $sql = '';
            if ($fechaDesde !== null && $fechaDesde !== '') {
                $sql .= " AND {$col} >= :fecha_desde";
                $params[':fecha_desde'] = $fechaDesde;
            }
            if ($fechaHasta !== null && $fechaHasta !== '') {
                $sql .= " AND {$col} <= :fecha_hasta";
                $params[':fecha_hasta'] = $fechaHasta;
            }
            return $sql;
        };

        // Filtro por un único documento (usado para recalcular su saldo real al
        // guardar un egreso — ver getSaldoPendienteDocumento): acota la búsqueda a
        // UN solo id en vez de traer hasta 300 filas para buscar una.
        $filtroSoloId = function (string $col) use ($soloId, &$params): string {
            if ($soloId === null) {
                return '';
            }
            $params[':solo_id'] = $soloId;
            return " AND {$col} = :solo_id";
        };

        // Solo aplica dentro del envoltorio de la rama ROL (única con varios
        // tipo_doc_bd mezclados por UNION); en COMPRA/LIQUIDACION el tipo ya
        // queda fijo por la rama elegida y no hace falta filtrarlo aparte.
        $filtroSoloTipoDocBd = '';
        if ($soloTipoDocBd !== null) {
            $filtroSoloTipoDocBd = " AND u.tipo_doc_bd = :solo_tipo_doc_bd";
            $params[':solo_tipo_doc_bd'] = $soloTipoDocBd;
        }

        if ($tipo === 'COMPRA') {
            // El listado solo ofrece compras que se pueden pagar. Al recalcular el saldo de UN
            // documento (getSaldoPendienteDocumento, $soloId) no se filtra el estado: el guardado
            // lo valida aparte con un mensaje claro (EgresoService::validarSaldoDocumentos) y la
            // edición de un egreso que ya pagaba esa compra debe seguir encontrando su saldo.
            $filtroPagable = $soloId === null
                ? ' AND ' . \App\Helpers\TiposComprobanteCompra::sqlCompraPagable('cb.estado')
                : '';

            $filtroBusq = '';
            if ($q !== '') {
                $filtroBusq = " AND (
                    CONCAT(cb.establecimiento_prov,'-',cb.punto_emision_prov,'-',cb.secuencial_prov) ILIKE :q
                    OR prov.razon_social  ILIKE :q
                    OR prov.identificacion ILIKE :q
                )";
                $params[':q'] = '%' . $q . '%';
            }

            // Saldos iniciales CxP (cuentas por pagar de apertura): se listan junto con las
            // compras, igual que Ingresos lista los saldos iniciales CXC junto a las facturas.
            // El pago se guarda como egresos_detalle tipo 'SALDO_INICIAL' (mismo enlace que usa
            // Saldos Iniciales / Cuentas por Pagar) y el saldo se calcula aquí desde los egresos
            // vigentes, no desde la columna cacheada. Las notas de crédito no se pagan.
            // Al recalcular UN documento ($soloId) no aplica: getSaldoPendienteDocumento()
            // resuelve SALDO_INICIAL por su propio camino.
            $unionSaldosIniciales = '';
            if ($soloId === null) {
                $filtroBusqSi = '';
                if ($q !== '') {
                    $filtroBusqSi = " AND (
                        s.nro_documento ILIKE :q
                        OR COALESCE(prov_si.razon_social, s.nombre_proveedor) ILIKE :q
                        OR COALESCE(prov_si.identificacion, s.ruc_proveedor) ILIKE :q
                    )";
                }
                $unionSaldosIniciales = "
                    UNION ALL
                    SELECT 'SALDO_INICIAL' AS tipo_doc_bd,
                           s.id,
                           s.nro_documento AS numero_documento,
                           s.fecha_emision,
                           GREATEST(COALESCE(s.fecha_vencimiento - s.fecha_emision, 0), 0) AS dias_credito,
                           s.saldo_inicial AS monto_total,
                           COALESCE(psi.total_pagado, 0) AS monto_cobrado,
                           0 AS monto_retenido,
                           (s.saldo_inicial - COALESCE(psi.total_pagado, 0)) AS saldo_pendiente,
                           s.id_proveedor AS proveedor_id,
                           COALESCE(prov_si.razon_social, s.nombre_proveedor) AS proveedor_nombre,
                           COALESCE(prov_si.identificacion, s.ruc_proveedor)  AS proveedor_ruc
                    FROM saldos_iniciales_cxp s
                    LEFT JOIN proveedores prov_si ON prov_si.id = s.id_proveedor
                    LEFT JOIN pagado_si psi ON psi.id_referencia_documento = s.id
                    WHERE s.id_empresa = :id_empresa
                      AND s.eliminado = FALSE
                      AND s.tipo_documento <> 'NOTA_CREDITO'
                      AND ROUND(s.saldo_inicial - COALESCE(psi.total_pagado, 0), 2) > 0
                      $filtroBusqSi
                      {$filtroFecha('s.fecha_emision')}";
            }

            $sql = "WITH pagado_si AS (
                        SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                        FROM egresos_detalle d
                        INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                        WHERE d.tipo_documento = 'SALDO_INICIAL'
                          AND e.id_empresa = :id_empresa
                          AND e.estado != 'anulado'
                          AND e.eliminado = FALSE
                          AND d.eliminado = FALSE
                          $excluirSql
                        GROUP BY d.id_referencia_documento
                    ),
                    pagado AS (
                        SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                        FROM egresos_detalle d
                        INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                        WHERE d.tipo_documento = 'COMPRA'
                          AND e.estado != 'anulado'
                          AND e.eliminado = FALSE
                          AND d.eliminado = FALSE
                          $excluirSql
                        GROUP BY d.id_referencia_documento
                    ),
                    nc_nd AS (
                        SELECT nc.id_empresa, nc.id_proveedor, nc.documento_modificado,
                               SUM(CASE WHEN nc.tipo_comprobante = '04' THEN nc.importe_total ELSE 0 END) AS total_nc,
                               SUM(CASE WHEN nc.tipo_comprobante = '05' THEN nc.importe_total ELSE 0 END) AS total_nd
                        FROM compras_cabecera nc
                        WHERE nc.tipo_comprobante IN ('04','05')
                          AND nc.eliminado = FALSE
                          AND nc.id_empresa = :id_empresa
                        GROUP BY nc.id_empresa, nc.id_proveedor, nc.documento_modificado
                    ),
                    retenido_compra AS (
                        -- Cubre dos vías de enlace: id_compra directo (flujo normal) y
                        -- num_doc_sustento por dígitos (retenciones migradas, sin id_compra).
                        SELECT tmp.id_compra, SUM(tmp.monto) AS total_retenido
                        FROM (
                            SELECT r.id_compra, r.total_retenido AS monto, r.id AS id_ret
                            FROM retencion_compra_cabecera r
                            WHERE r.id_empresa = :id_empresa
                              AND r.eliminado = FALSE
                              AND r.id_compra IS NOT NULL
                              AND UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')

                            UNION

                            SELECT c2.id AS id_compra, r.total_retenido AS monto, r.id AS id_ret
                            FROM retencion_compra_cabecera r
                            JOIN compras_cabecera c2
                                 ON regexp_replace(r.num_doc_sustento, '[^0-9]', '', 'g')
                                    = regexp_replace(CONCAT(c2.establecimiento_prov,'-',c2.punto_emision_prov,'-',c2.secuencial_prov), '[^0-9]', '', 'g')
                                AND c2.id_empresa = r.id_empresa
                                AND c2.id_proveedor = r.id_proveedor -- el número se repite entre proveedores
                                AND c2.eliminado  = FALSE
                            WHERE r.id_empresa = :id_empresa
                              AND r.eliminado = FALSE
                              AND r.id_compra IS NULL
                              AND r.num_doc_sustento IS NOT NULL AND r.num_doc_sustento <> ''
                              AND UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                        ) tmp
                        GROUP BY tmp.id_compra
                    )
                    SELECT * FROM (
                    SELECT 'COMPRA' AS tipo_doc_bd,
                           cb.id,
                           CONCAT(cb.establecimiento_prov,'-',cb.punto_emision_prov,'-',cb.secuencial_prov) AS numero_documento,
                           cb.fecha_emision,
                           0 AS dias_credito,
                           (cb.importe_total + COALESCE(cb.total_terceros, 0)) AS monto_total,
                           COALESCE(p.total_pagado, 0) AS monto_cobrado,
                           COALESCE(rcp.total_retenido, 0) AS monto_retenido,
                           (cb.importe_total + COALESCE(cb.total_terceros, 0) - COALESCE(p.total_pagado, 0) - COALESCE(rcp.total_retenido, 0) - COALESCE(nn.total_nc, 0) + COALESCE(nn.total_nd, 0)) AS saldo_pendiente,
                           prov.id             AS proveedor_id,
                           prov.razon_social   AS proveedor_nombre,
                           prov.identificacion AS proveedor_ruc
                    FROM compras_cabecera cb
                    INNER JOIN proveedores prov ON cb.id_proveedor = prov.id
                    LEFT  JOIN pagado p ON cb.id = p.id_referencia_documento
                    LEFT  JOIN retenido_compra rcp ON cb.id = rcp.id_compra
                    LEFT  JOIN nc_nd nn ON nn.id_empresa = cb.id_empresa
                                       AND nn.id_proveedor = cb.id_proveedor
                                       AND nn.documento_modificado = CONCAT(cb.establecimiento_prov,'-',cb.punto_emision_prov,'-',cb.secuencial_prov)
                    WHERE cb.id_empresa = :id_empresa
                      AND cb.eliminado = FALSE
                      AND COALESCE(cb.tipo_comprobante, '01') NOT IN ('04','05')
                      $filtroPagable
                      AND cb.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                      AND ROUND(cb.importe_total + COALESCE(cb.total_terceros, 0) - COALESCE(p.total_pagado, 0) - COALESCE(rcp.total_retenido, 0) - COALESCE(nn.total_nc, 0) + COALESCE(nn.total_nd, 0), 2) > 0
                      $filtroBusq
                      {$filtroFecha('cb.fecha_emision')}
                      {$filtroSoloId('cb.id')}
                    $unionSaldosIniciales
                    ) u
                    ORDER BY u.proveedor_nombre ASC, u.fecha_emision ASC
                    LIMIT 301";
        } elseif ($tipo === 'ROL') {
            // NÓMINA: líneas de rol pendientes + anticipos/préstamos (novedades) pendientes,
            // por empleado, en una sola lista (cada fila con su tipo_doc_bd).
            $filtroRol = '';
            $filtroAnt = '';
            $filtroPre = '';
            $filtroDc  = '';
            $filtroDt  = '';
            if ($q !== '') {
                $filtroRol = " AND (emp.nombres_apellidos ILIKE :q OR emp.identificacion ILIKE :q OR rc.descripcion ILIKE :q)";
                $filtroAnt = " AND (emp.nombres_apellidos ILIKE :q OR emp.identificacion ILIKE :q OR n.tipo_nombre ILIKE :q)";
                $filtroPre = " AND (emp.nombres_apellidos ILIKE :q OR emp.identificacion ILIKE :q OR n.tipo_nombre ILIKE :q)";
                $filtroDc  = " AND (emp.nombres_apellidos ILIKE :q OR emp.identificacion ILIKE :q)";
                $filtroDt  = " AND (emp.nombres_apellidos ILIKE :q OR emp.identificacion ILIKE :q)";
                $params[':q'] = '%' . $q . '%';
            }
            // Semanas/quincenas contra el mensual (ver sqlLineaRolPagable). Solo en el listado:
            // al recalcular el saldo de UN documento ($soloId) no se filtra; el guardado lo
            // valida aparte con un mensaje claro (EgresoService::validarNominaParcialMensual).
            $filtroRolPagable = $soloId === null ? $this->sqlLineaRolPagable('rd', 'rc', $excluirSql) : '';
            // Anticipo / desembolso cuyo rol ya se pagó sin descontarlo (regla B, mismo criterio).
            $filtroAntPagable = $soloId === null ? ' AND NOT ' . $this->sqlRolDelAnticipoPagado('n', $excluirSql) : '';
            $filtroPrePagable = $soloId === null
                ? ' AND NOT EXISTS (SELECT 1 ' . $this->sqlCuotasPrestamoPerdidas('n.id_empresa', 'n.id_empleado', $excluirSql) . ')'
                : '';
            $sql = "WITH pagado_rol AS (
                        SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                        FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                        WHERE d.tipo_documento = 'ROL' AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                          $excluirSql
                        GROUP BY d.id_referencia_documento
                    ),
                    pagado_ant AS (
                        SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                        FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                        WHERE d.tipo_documento = 'ANTICIPO' AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                          $excluirSql
                        GROUP BY d.id_referencia_documento
                    ),
                    pagado_pre AS (
                        SELECT d.tipo_documento, d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                        FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                        WHERE d.tipo_documento = 'PRESTAMO9'
                          AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                          $excluirSql
                        GROUP BY d.tipo_documento, d.id_referencia_documento
                    ),
                    pagado_dc AS (
                        SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                        FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                        WHERE d.tipo_documento = 'DECIMO_CUARTO' AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                          $excluirSql
                        GROUP BY d.id_referencia_documento
                    ),
                    pagado_dt AS (
                        SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                        FROM egresos_detalle d INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                        WHERE d.tipo_documento = 'DECIMO_TERCERO' AND e.estado != 'anulado' AND e.eliminado = FALSE AND d.eliminado = FALSE
                          $excluirSql
                        GROUP BY d.id_referencia_documento
                    )
                    SELECT * FROM (
                        SELECT 'ROL' AS tipo_doc_bd,
                               rd.id,
                               (CASE rc.tipo_rol WHEN 'MENSUAL' THEN 'Rol Mensual' WHEN 'QUINCENA' THEN 'Quincena' WHEN 'SEMANAL' THEN 'Semanal' ELSE 'Rol' END)
                                   || ' ' || rc.periodo_mes || '/' || rc.periodo_anio AS numero_documento,
                               rc.fecha_pago AS fecha_emision,
                               0 AS dias_credito,
                               rd.neto AS monto_total,
                               COALESCE(p.total_pagado, 0) AS monto_cobrado,
                               (rd.neto - COALESCE(p.total_pagado, 0)) AS saldo_pendiente,
                               emp.id                AS proveedor_id,
                               emp.nombres_apellidos AS proveedor_nombre,
                               emp.identificacion    AS proveedor_ruc
                        FROM rol_detalle rd
                        INNER JOIN rol_cabecera rc ON rc.id = rd.id_rol
                        INNER JOIN empleados emp ON emp.id = rd.id_empleado
                        LEFT  JOIN pagado_rol p ON rd.id = p.id_referencia_documento
                        WHERE rd.id_empresa = :id_empresa
                          AND rc.eliminado = FALSE
                          AND rc.estado IN ('generado','pagado','contabilizado')
                          AND rc.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                          AND ROUND(rd.neto - COALESCE(p.total_pagado, 0), 2) > 0
                          $filtroRol
                          $filtroRolPagable
                        UNION ALL
                        SELECT 'ANTICIPO' AS tipo_doc_bd,
                               n.id,
                               n.tipo_nombre || ' ' || n.periodo_mes || '/' || n.periodo_anio AS numero_documento,
                               n.fecha AS fecha_emision,
                               0 AS dias_credito,
                               n.valor AS monto_total,
                               COALESCE(pa.total_pagado, 0) AS monto_cobrado,
                               (n.valor - COALESCE(pa.total_pagado, 0)) AS saldo_pendiente,
                               emp.id                AS proveedor_id,
                               emp.nombres_apellidos AS proveedor_nombre,
                               emp.identificacion    AS proveedor_ruc
                        FROM novedades n
                        INNER JOIN empleados emp ON emp.id = n.id_empleado
                        LEFT  JOIN pagado_ant pa ON n.id = pa.id_referencia_documento
                        WHERE n.id_empresa = :id_empresa
                          AND n.eliminado = FALSE AND n.estado = 'activo'
                          AND n.tipo_codigo IN (" . \App\models\CatalogoNovedades::sqlPagoPorEgreso() . ")
                          AND n.desembolsado_migrado = FALSE
                          AND n.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                          AND ROUND(n.valor - COALESCE(pa.total_pagado, 0), 2) > 0
                          $filtroAnt
                          $filtroAntPagable
                        UNION ALL
                        -- PRÉSTAMOS AGRUPADOS: una línea por empleado+tipo = desembolso (suma de cuotas).
                        -- Solo tipo 9 (Préstamo Empresa): el 7 (Quirografario) y el 8 (Hipotecario)
                        -- los desembolsa el IESS/banco directo, no la empresa (ver
                        -- CatalogoNovedades::CODS_PRESTAMO).
                        SELECT ('PRESTAMO' || n.tipo_codigo) AS tipo_doc_bd,
                               n.id_empleado AS id,
                               MAX(n.tipo_nombre) || ' (desembolso)' AS numero_documento,
                               MIN(n.fecha) AS fecha_emision,
                               0 AS dias_credito,
                               SUM(n.valor) AS monto_total,
                               COALESCE(pp.total_pagado, 0) AS monto_cobrado,
                               (SUM(n.valor) - COALESCE(pp.total_pagado, 0)) AS saldo_pendiente,
                               emp.id                AS proveedor_id,
                               emp.nombres_apellidos AS proveedor_nombre,
                               emp.identificacion    AS proveedor_ruc
                        FROM novedades n
                        INNER JOIN empleados emp ON emp.id = n.id_empleado
                        LEFT  JOIN pagado_pre pp ON pp.tipo_documento = ('PRESTAMO' || n.tipo_codigo) AND pp.id_referencia_documento = n.id_empleado
                        WHERE n.id_empresa = :id_empresa
                          AND n.eliminado = FALSE AND n.estado = 'activo'
                          AND n.tipo_codigo = '9'
                          AND n.desembolsado_migrado = FALSE
                          AND n.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                          $filtroPre
                          $filtroPrePagable
                        GROUP BY n.id_empleado, n.tipo_codigo, emp.id, emp.nombres_apellidos, emp.identificacion, pp.total_pagado
                        HAVING ROUND(SUM(n.valor) - COALESCE(pp.total_pagado, 0), 2) > 0
                        UNION ALL
                        SELECT 'DECIMO_CUARTO' AS tipo_doc_bd,
                               dcd.id,
                               'Décimo Cuarto ' || dcc.anio || ' (' ||
                                   CASE WHEN dcc.region_grupo = 'sierra_amazonia' THEN 'Sierra/Amazonía' ELSE 'Costa/Insular' END
                               || ')' AS numero_documento,
                               dcc.fecha_emision,
                               0 AS dias_credito,
                               dcd.valor AS monto_total,
                               COALESCE(pdc.total_pagado, 0) AS monto_cobrado,
                               (dcd.valor - COALESCE(pdc.total_pagado, 0)) AS saldo_pendiente,
                               emp.id                AS proveedor_id,
                               emp.nombres_apellidos AS proveedor_nombre,
                               emp.identificacion    AS proveedor_ruc
                        FROM decimo_cuarto_detalle dcd
                        INNER JOIN decimo_cuarto_cabecera dcc ON dcc.id = dcd.id_cabecera
                        INNER JOIN empleados emp ON emp.id = dcd.id_empleado
                        LEFT  JOIN pagado_dc pdc ON pdc.id_referencia_documento = dcd.id
                        WHERE dcc.id_empresa = :id_empresa
                          AND dcc.eliminado = FALSE AND dcd.mensualiza = FALSE AND dcd.valor > 0
                          AND ROUND(dcd.valor - COALESCE(pdc.total_pagado, 0), 2) > 0
                          $filtroDc
                        UNION ALL
                        SELECT 'DECIMO_TERCERO' AS tipo_doc_bd,
                               dtd.id,
                               'Décimo Tercero ' || dtc.anio AS numero_documento,
                               dtc.fecha_emision,
                               0 AS dias_credito,
                               dtd.valor AS monto_total,
                               COALESCE(pdt.total_pagado, 0) AS monto_cobrado,
                               (dtd.valor - COALESCE(pdt.total_pagado, 0)) AS saldo_pendiente,
                               emp.id                AS proveedor_id,
                               emp.nombres_apellidos AS proveedor_nombre,
                               emp.identificacion    AS proveedor_ruc
                        FROM decimo_tercero_detalle dtd
                        INNER JOIN decimo_tercero_cabecera dtc ON dtc.id = dtd.id_cabecera
                        INNER JOIN empleados emp ON emp.id = dtd.id_empleado
                        LEFT  JOIN pagado_dt pdt ON pdt.id_referencia_documento = dtd.id
                        WHERE dtc.id_empresa = :id_empresa
                          AND dtc.eliminado = FALSE AND dtd.mensualiza = FALSE AND dtd.valor > 0
                          AND ROUND(dtd.valor - COALESCE(pdt.total_pagado, 0), 2) > 0
                          $filtroDt
                    ) u
                    WHERE TRUE
                      {$filtroFecha('u.fecha_emision')}
                      {$filtroSoloId('u.id')}
                      $filtroSoloTipoDocBd
                    ORDER BY proveedor_nombre ASC, numero_documento ASC
                    LIMIT 301";
        } else {
            // LIQUIDACION
            $filtroBusq = '';
            if ($q !== '') {
                $filtroBusq = " AND (
                    CONCAT(l.establecimiento,'-',l.punto_emision,'-',l.secuencial) ILIKE :q
                    OR prov.razon_social  ILIKE :q
                    OR prov.identificacion ILIKE :q
                )";
                $params[':q'] = '%' . $q . '%';
            }

            $sql = "WITH pagado AS (
                        SELECT d.id_referencia_documento, SUM(d.monto_pagado) AS total_pagado
                        FROM egresos_detalle d
                        INNER JOIN egresos_cabecera e ON d.id_egreso = e.id
                        WHERE d.tipo_documento = 'LIQUIDACION'
                          AND e.estado != 'anulado'
                          AND e.eliminado = FALSE
                          AND d.eliminado = FALSE
                          $excluirSql
                        GROUP BY d.id_referencia_documento
                    ),
                    retenido_liq AS (
                        -- Cubre dos vías de enlace: id_liquidacion directo (flujo normal) y
                        -- num_doc_sustento por dígitos (retenciones migradas, sin id_liquidacion).
                        SELECT tmp.id_liquidacion, SUM(tmp.monto) AS total_retenido
                        FROM (
                            SELECT r.id_liquidacion, r.total_retenido AS monto, r.id AS id_ret
                            FROM retencion_compra_cabecera r
                            WHERE r.id_empresa = :id_empresa
                              AND r.eliminado = FALSE
                              AND r.id_liquidacion IS NOT NULL
                              AND UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')

                            UNION

                            SELECT l2.id AS id_liquidacion, r.total_retenido AS monto, r.id AS id_ret
                            FROM retencion_compra_cabecera r
                            JOIN liquidaciones_cabecera l2
                                 ON regexp_replace(r.num_doc_sustento, '[^0-9]', '', 'g')
                                    = regexp_replace(CONCAT(l2.establecimiento, '-', l2.punto_emision, '-', l2.secuencial), '[^0-9]', '', 'g')
                                AND l2.id_empresa = r.id_empresa
                                AND l2.id_proveedor = r.id_proveedor -- el número se repite entre proveedores
                                AND l2.eliminado  = FALSE
                            WHERE r.id_empresa = :id_empresa
                              AND r.eliminado = FALSE
                              AND r.id_liquidacion IS NULL
                              AND r.id_compra IS NULL
                              AND r.num_doc_sustento IS NOT NULL AND r.num_doc_sustento <> ''
                              AND UPPER(r.estado) NOT IN ('ANULADO','ANULADA','BORRADOR','PENDIENTE')
                        ) tmp
                        GROUP BY tmp.id_liquidacion
                    )
                    SELECT 'LIQUIDACION' AS tipo_doc_bd,
                           l.id,
                           CONCAT(l.establecimiento,'-',l.punto_emision,'-',l.secuencial) AS numero_documento,
                           l.fecha_emision,
                           0 AS dias_credito,
                           l.importe_total AS monto_total,
                           COALESCE(p.total_pagado, 0) AS monto_cobrado,
                           COALESCE(rl.total_retenido, 0) AS monto_retenido,
                           (l.importe_total - COALESCE(p.total_pagado, 0) - COALESCE(rl.total_retenido, 0)) AS saldo_pendiente,
                           prov.id             AS proveedor_id,
                           prov.razon_social   AS proveedor_nombre,
                           prov.identificacion AS proveedor_ruc
                    FROM liquidaciones_cabecera l
                    INNER JOIN proveedores prov ON l.id_proveedor = prov.id
                    LEFT  JOIN pagado p ON l.id = p.id_referencia_documento
                    LEFT  JOIN retenido_liq rl ON l.id = rl.id_liquidacion
                    WHERE l.id_empresa = :id_empresa
                      AND l.eliminado = FALSE
                      AND l.estado = 'autorizado'
                      AND l.tipo_ambiente = (SELECT CAST(tipo_ambiente AS VARCHAR(1)) FROM empresas WHERE id = :id_empresa)
                      AND ROUND(l.importe_total - COALESCE(p.total_pagado, 0) - COALESCE(rl.total_retenido, 0), 2) > 0
                      AND NOT " . \App\Helpers\LiquidacionPagoAnterior::flag('l') . " -- pagada en el sistema anterior
                      $filtroBusq
                      {$filtroFecha('l.fecha_emision')}
                      {$filtroSoloId('l.id')}
                    ORDER BY prov.razon_social ASC, l.fecha_emision ASC
                    LIMIT 301";
        }

        $rows    = $this->query($sql, $params)->fetchAll(PDO::FETCH_ASSOC);
        $hasMore = count($rows) > 300;
        return ['data' => array_slice($rows, 0, 300), 'has_more' => $hasMore];
    }

    /**
     * Bloqueo de concurrencia (CLAUDE.md §8) para el documento que un egreso está
     * a punto de pagar: se libera solo al COMMIT/ROLLBACK de la transacción en
     * curso. Llamar ANTES de leer el saldo con getSaldoPendienteDocumento(), y
     * mantener la transacción abierta hasta el INSERT del detalle.
     */
    public function lockDocumentoPago(string $tipoDocumento, int $idReferencia, int $idEmpresa): void
    {
        $this->query(
            "SELECT pg_advisory_xact_lock(hashtext('egreso_doc:' || :id_empresa || ':' || :tipo || ':' || :id))",
            [':id_empresa' => $idEmpresa, ':tipo' => $tipoDocumento, ':id' => $idReferencia]
        );
    }

    /**
     * Saldo pendiente REAL de un documento específico, recalculado en el momento
     * (no confiar en el "saldo_anterior" que envía el navegador: pudo haberse
     * pagado desde otro egreso mientras el modal seguía abierto). Reutiliza el
     * mismo query que el buscador de documentos pendientes, acotado a un solo id,
     * para no duplicar las fórmulas de retenciones/NC/ND por tipo de documento.
     * Devuelve 0.0 si el documento ya no tiene saldo pendiente (o no existe).
     */
    public function getSaldoPendienteDocumento(string $tipoDocumento, int $idReferencia, int $idEmpresa, ?int $excluirEgresoId = null): float
    {
        // Documentos que el buscador de pendientes de Egresos no lista (se pagan desde su propio
        // módulo): mismo cálculo que ese módulo — total del documento menos lo pagado por egresos
        // vigentes. Sin esto su saldo salía 0 y validarSaldoDocumentos() rechazaba todo pago.
        if ($tipoDocumento === 'SALDO_INICIAL' || $tipoDocumento === 'IMPORTACION') {
            $total = $tipoDocumento === 'SALDO_INICIAL'
                ? "SELECT s.saldo_inicial FROM saldos_iniciales_cxp s
                    WHERE s.id = :id AND s.id_empresa = :id_empresa AND s.eliminado = FALSE"
                : "SELECT fe.monto_usd FROM importaciones_factura_exterior fe
                    JOIN importaciones_cabecera ic ON ic.id = fe.id_importacion
                    WHERE fe.id = :id AND ic.id_empresa = :id_empresa AND fe.eliminado = FALSE AND ic.eliminado = FALSE";
            $monto = $this->query($total, [':id' => $idReferencia, ':id_empresa' => $idEmpresa])->fetchColumn();
            if ($monto === false) {
                return 0.0;
            }
            return max(0.0, round((float) $monto - $this->getPagadoVigenteDocumento($tipoDocumento, $idReferencia, $idEmpresa, $excluirEgresoId), 2));
        }

        $categoria = match ($tipoDocumento) {
            'COMPRA'      => 'COMPRA',
            'LIQUIDACION' => 'LIQUIDACION',
            default       => 'ROL', // ROL, ANTICIPO, PRESTAMO7/8/9, DECIMO_CUARTO, DECIMO_TERCERO
        };
        $soloTipo = $categoria === 'ROL' ? $tipoDocumento : null;

        $resultado = $this->buscarDocumentosPendientesEgreso(
            $idEmpresa, '', $categoria, $excluirEgresoId, null, null, $idReferencia, $soloTipo
        );
        foreach ($resultado['data'] as $row) {
            if ($row['tipo_doc_bd'] === $tipoDocumento && (int) $row['id'] === $idReferencia) {
                return (float) $row['saldo_pendiente'];
            }
        }
        return 0.0;
    }

    /**
     * Suma de lo pagado a un documento por egresos vigentes (no anulados ni eliminados) de la
     * empresa. $excluirEgresoId excluye el propio egreso al editarlo.
     */
    public function getPagadoVigenteDocumento(string $tipoDocumento, int $idReferencia, int $idEmpresa, ?int $excluirEgresoId = null): float
    {
        $sql = "SELECT COALESCE(SUM(ed.monto_pagado), 0)
                FROM egresos_detalle ed
                INNER JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                WHERE ec.id_empresa = :id_empresa
                  AND ed.tipo_documento = :tipo AND ed.id_referencia_documento = :id
                  AND ec.estado <> 'anulado' AND ec.eliminado = FALSE AND ed.eliminado = FALSE";
        $params = [':id_empresa' => $idEmpresa, ':tipo' => $tipoDocumento, ':id' => $idReferencia];
        if ($excluirEgresoId !== null) {
            $sql .= " AND ec.id <> :excluir";
            $params[':excluir'] = $excluirEgresoId;
        }
        return (float) $this->query($sql, $params)->fetchColumn();
    }

    /**
     * Número del egreso vigente que ya paga un documento, o null. Para los documentos que se
     * pagan una sola vez (declaraciones de IVA y de retenciones).
     */
    public function getEgresoVigenteDocumento(string $tipoDocumento, int $idReferencia, int $idEmpresa, ?int $excluirEgresoId = null): ?string
    {
        $sql = "SELECT ec.numero_egreso
                FROM egresos_detalle ed
                INNER JOIN egresos_cabecera ec ON ec.id = ed.id_egreso
                WHERE ec.id_empresa = :id_empresa
                  AND ed.tipo_documento = :tipo AND ed.id_referencia_documento = :id
                  AND ec.estado <> 'anulado' AND ec.eliminado = FALSE AND ed.eliminado = FALSE";
        $params = [':id_empresa' => $idEmpresa, ':tipo' => $tipoDocumento, ':id' => $idReferencia];
        if ($excluirEgresoId !== null) {
            $sql .= " AND ec.id <> :excluir";
            $params[':excluir'] = $excluirEgresoId;
        }
        $num = $this->query($sql . ' LIMIT 1', $params)->fetchColumn();
        return $num === false ? null : (string) $num;
    }

    // ─── Nómina: lo que el rol descuenta SOLO si ya se pagó ────────────────────────────
    // El rol descuenta tres cosas únicamente cuando ya salieron de caja por egreso:
    //  - en el MENSUAL, lo pagado en las SEMANAL/QUINCENA del mes (neteo);
    //  - el Anticipo (3) del período, por lo pagado;
    //  - la cuota del Préstamo Empresa (9), solo si el préstamo ya se desembolsó.
    // Pagar el rol antes que ellos deja algo sin descontar (doble pago o cuota perdida), así
    // que por empleado y período:
    //  (A) una línea de rol no se paga mientras tenga algo de eso pendiente;
    //  (B) eso pendiente no se paga si la línea de rol donde se descontaría ya tiene pagos.
    // A deja de aplicar en cuanto la línea de rol empieza a pagarse: lo pendiente queda
    // bloqueado por B y el resto del rol se debe poder terminar de pagar.

    /** tipo_rol de la corrida donde descuenta una novedad ($n = alias de novedades). */
    private function sqlTipoRolDeNovedad(string $n): string
    {
        return "(CASE {$n}.aplica_en WHEN 'quincena' THEN 'QUINCENA' WHEN 'semanal' THEN 'SEMANAL' ELSE 'MENSUAL' END)";
    }

    /** aplica_en de las novedades que descuenta una corrida ($c = alias de rol_cabecera). */
    private function sqlAplicaEnDeRol(string $c): string
    {
        return "(CASE {$c}.tipo_rol WHEN 'QUINCENA' THEN 'quincena' WHEN 'SEMANAL' THEN 'semanal' ELSE 'rol' END)";
    }

    /** Saldo pendiente SQL de una línea de rol ($d = alias de rol_detalle). */
    private function sqlSaldoLineaRol(string $d, string $excluirSql): string
    {
        return "ROUND({$d}.neto - COALESCE((SELECT SUM(edx.monto_pagado)
                        FROM egresos_detalle edx JOIN egresos_cabecera e ON e.id = edx.id_egreso
                        WHERE edx.tipo_documento = 'ROL' AND edx.id_referencia_documento = {$d}.id
                          AND e.estado <> 'anulado' AND e.eliminado = FALSE AND edx.eliminado = FALSE
                          {$excluirSql}), 0), 2)";
    }

    /** Condición SQL: la línea de rol ya tiene pagos (egreso vigente o corrida marcada 'pagado'). */
    private function sqlLineaRolConPago(string $d, string $c, string $excluirSql): string
    {
        return "(EXISTS (SELECT 1 FROM egresos_detalle edx JOIN egresos_cabecera e ON e.id = edx.id_egreso
                        WHERE edx.tipo_documento = 'ROL' AND edx.id_referencia_documento = {$d}.id
                          AND e.estado <> 'anulado' AND e.eliminado = FALSE AND edx.eliminado = FALSE
                          {$excluirSql})
                OR {$c}.estado = 'pagado')";
    }

    /** Saldo SQL de un anticipo ($n = alias de novedades): valor − pagado por egreso. */
    private function sqlSaldoAnticipo(string $n, string $excluirSql): string
    {
        return "ROUND({$n}.valor - COALESCE((SELECT SUM(edx.monto_pagado)
                        FROM egresos_detalle edx JOIN egresos_cabecera e ON e.id = edx.id_egreso
                        WHERE edx.tipo_documento = 'ANTICIPO' AND edx.id_referencia_documento = {$n}.id
                          AND e.estado <> 'anulado' AND e.eliminado = FALSE AND edx.eliminado = FALSE
                          {$excluirSql}), 0), 2)";
    }

    /**
     * Falta por desembolsar del Préstamo Empresa del empleado de la cuota $n: total de cuotas
     * − desembolsado por egreso − cuotas ya entregadas (migradas o "ya desembolsado" del Excel).
     * Mismo criterio que RolPagoRepository::getPrestamosNoDesembolsadosMasivo.
     */
    private function sqlFaltaDesembolsoPrestamo(string $n, string $excluirSql): string
    {
        return "ROUND((SELECT COALESCE(SUM(n2.valor), 0) FROM novedades n2
                        WHERE n2.id_empresa = {$n}.id_empresa AND n2.id_empleado = {$n}.id_empleado
                          AND n2.tipo_codigo = '9' AND n2.eliminado = FALSE AND n2.estado = 'activo')
                    - (SELECT COALESCE(SUM(edx.monto_pagado), 0)
                        FROM egresos_detalle edx JOIN egresos_cabecera e ON e.id = edx.id_egreso
                        WHERE edx.tipo_documento = 'PRESTAMO9' AND edx.id_referencia_documento = {$n}.id_empleado
                          AND e.estado <> 'anulado' AND e.eliminado = FALSE AND edx.eliminado = FALSE
                          {$excluirSql})
                    - (SELECT COALESCE(SUM(n3.valor), 0) FROM novedades n3
                        WHERE n3.id_empresa = {$n}.id_empresa AND n3.id_empleado = {$n}.id_empleado
                          AND n3.tipo_codigo = '9' AND n3.desembolsado_migrado = TRUE
                          AND n3.eliminado = FALSE AND n3.estado = 'activo'), 2)";
    }

    /**
     * SELECT de los anticipos sin pagar y cuotas de préstamo sin desembolsar que descuenta la
     * línea de rol $rd/$rc (empleado, período y tipo de corrida). Lo cargado por Excel como
     * "ya entregado / ya desembolsado" lleva desembolsado_migrado y no cuenta.
     */
    private function sqlNovedadesSinDesembolso(string $rd, string $rc, string $excluirSql): string
    {
        $saldoAnt = $this->sqlSaldoAnticipo('nx', $excluirSql);
        $faltaPre = $this->sqlFaltaDesembolsoPrestamo('nx', $excluirSql);
        return "SELECT nx.tipo_codigo, nx.tipo_nombre,
                       CASE WHEN nx.tipo_codigo IN (" . \App\models\CatalogoNovedades::sqlPagoPorEgreso() . ") THEN {$saldoAnt} ELSE nx.valor END AS monto
                FROM novedades nx
                WHERE nx.id_empresa = {$rd}.id_empresa AND nx.id_empleado = {$rd}.id_empleado
                  AND nx.periodo_anio = {$rc}.periodo_anio AND nx.periodo_mes = {$rc}.periodo_mes
                  AND nx.aplica_en = {$this->sqlAplicaEnDeRol($rc)}
                  AND nx.tipo_ambiente = {$rc}.tipo_ambiente
                  AND nx.estado = 'activo' AND nx.eliminado = FALSE AND nx.desembolsado_migrado = FALSE
                  AND ((nx.tipo_codigo IN (" . \App\models\CatalogoNovedades::sqlPagoPorEgreso() . ") AND {$saldoAnt} > 0)
                    OR (nx.tipo_codigo = '9' AND {$faltaPre} > 0))";
    }

    /**
     * Condición SQL que deja fuera del buscador de Egresos → Nómina las líneas de rol que
     * todavía no se pueden pagar (regla A, y B para semanas/quincenas). $rd / $rc = alias de
     * rol_detalle / rol_cabecera de la consulta que la usa.
     */
    private function sqlLineaRolPagable(string $rd, string $rc, string $excluirSql = ''): string
    {
        $saldoParcial = $this->sqlSaldoLineaRol('dpx', $excluirSql);
        $mensualPago  = $this->sqlLineaRolConPago('dmx', 'cmx', $excluirSql);
        $estaPagada   = $this->sqlLineaRolConPago($rd, $rc, $excluirSql);
        $novPend      = $this->sqlNovedadesSinDesembolso($rd, $rc, $excluirSql);
        return " AND ({$estaPagada} OR (
                    NOT ({$rc}.tipo_rol = 'MENSUAL' AND EXISTS (
                        SELECT 1 FROM rol_detalle dpx JOIN rol_cabecera cpx ON cpx.id = dpx.id_rol
                        WHERE dpx.id_empresa = {$rd}.id_empresa AND dpx.id_empleado = {$rd}.id_empleado
                          AND cpx.tipo_rol IN ('SEMANAL','QUINCENA')
                          AND cpx.periodo_anio = {$rc}.periodo_anio AND cpx.periodo_mes = {$rc}.periodo_mes
                          AND cpx.estado IN ('generado','pagado','contabilizado') AND cpx.eliminado = FALSE
                          AND cpx.tipo_ambiente = {$rc}.tipo_ambiente
                          AND {$saldoParcial} > 0))
                    AND NOT EXISTS ({$novPend})))
                 AND NOT ({$rc}.tipo_rol IN ('SEMANAL','QUINCENA') AND EXISTS (
                    SELECT 1 FROM rol_detalle dmx JOIN rol_cabecera cmx ON cmx.id = dmx.id_rol
                    WHERE dmx.id_empresa = {$rd}.id_empresa AND dmx.id_empleado = {$rd}.id_empleado
                      AND cmx.tipo_rol = 'MENSUAL'
                      AND cmx.periodo_anio = {$rc}.periodo_anio AND cmx.periodo_mes = {$rc}.periodo_mes
                      AND cmx.estado <> 'anulado' AND cmx.eliminado = FALSE
                      AND cmx.tipo_ambiente = {$rc}.tipo_ambiente
                      AND {$mensualPago}))";
    }

    /** Condición SQL (B): la corrida donde descuenta el anticipo $n ya tiene pagos para su empleado. */
    private function sqlRolDelAnticipoPagado(string $n, string $excluirSql): string
    {
        return "EXISTS (SELECT 1 FROM rol_detalle dax JOIN rol_cabecera cax ON cax.id = dax.id_rol
                        WHERE dax.id_empresa = {$n}.id_empresa AND dax.id_empleado = {$n}.id_empleado
                          AND cax.tipo_rol = {$this->sqlTipoRolDeNovedad($n)}
                          AND cax.periodo_anio = {$n}.periodo_anio AND cax.periodo_mes = {$n}.periodo_mes
                          AND cax.estado <> 'anulado' AND cax.eliminado = FALSE
                          AND cax.tipo_ambiente = {$n}.tipo_ambiente
                          AND {$this->sqlLineaRolConPago('dax', 'cax', $excluirSql)})";
    }

    /**
     * FROM/WHERE (B) de las cuotas del Préstamo Empresa del empleado $empleadoCol que ya se
     * perdieron: su rol ya tiene pagos y no las descontó (no hay rubro con esa novedad).
     */
    private function sqlCuotasPrestamoPerdidas(string $empresaCol, string $empleadoCol, string $excluirSql): string
    {
        return "FROM novedades nq
                JOIN rol_detalle dq ON dq.id_empresa = nq.id_empresa AND dq.id_empleado = nq.id_empleado
                JOIN rol_cabecera cq ON cq.id = dq.id_rol
                WHERE nq.id_empresa = {$empresaCol} AND nq.id_empleado = {$empleadoCol}
                  AND nq.tipo_codigo = '9' AND nq.estado = 'activo' AND nq.eliminado = FALSE
                  AND nq.desembolsado_migrado = FALSE
                  AND cq.tipo_rol = {$this->sqlTipoRolDeNovedad('nq')}
                  AND cq.periodo_anio = nq.periodo_anio AND cq.periodo_mes = nq.periodo_mes
                  AND cq.estado <> 'anulado' AND cq.eliminado = FALSE AND cq.tipo_ambiente = nq.tipo_ambiente
                  AND {$this->sqlLineaRolConPago('dq', 'cq', $excluirSql)}
                  AND NOT EXISTS (SELECT 1 FROM rol_detalle_rubro rq WHERE rq.id_detalle = dq.id AND rq.id_novedad = nq.id)";
    }

    private function paramsExcluir(array $params, ?int $excluirEgresoId): array
    {
        if ($excluirEgresoId !== null) {
            $params[':excluir'] = $excluirEgresoId;
        }
        return $params;
    }

    /** Empleado, tipo de corrida y período de una línea de rol (reglas A y B). */
    public function getLineaRolNomina(int $idRolDetalle, int $idEmpresa): ?array
    {
        $row = $this->query(
            "SELECT d.id, d.id_empleado, emp.nombres_apellidos AS empleado, c.tipo_rol,
                    c.periodo_anio, c.periodo_mes, c.numero_periodo, c.tipo_ambiente
             FROM rol_detalle d
             JOIN rol_cabecera c ON c.id = d.id_rol
             JOIN empleados emp ON emp.id = d.id_empleado
             WHERE d.id = :id AND d.id_empresa = :id_empresa",
            [':id' => $idRolDetalle, ':id_empresa' => $idEmpresa]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Empleado, período y corrida de un anticipo (regla B). */
    public function getAnticipoNomina(int $idNovedad, int $idEmpresa): ?array
    {
        $row = $this->query(
            "SELECT n.id, n.id_empleado, emp.nombres_apellidos AS empleado, n.tipo_nombre,
                    n.periodo_anio, n.periodo_mes, n.aplica_en, n.tipo_ambiente,
                    {$this->sqlTipoRolDeNovedad('n')} AS tipo_rol
             FROM novedades n JOIN empleados emp ON emp.id = n.id_empleado
             WHERE n.id = :id AND n.id_empresa = :id_empresa",
            [':id' => $idNovedad, ':id_empresa' => $idEmpresa]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /** Períodos de las cuotas vigentes del Préstamo Empresa de un empleado (para los candados). */
    public function getPeriodosCuotasPrestamo(int $idEmpresa, int $idEmpleado): array
    {
        return $this->query(
            "SELECT DISTINCT periodo_anio, periodo_mes FROM novedades
             WHERE id_empresa = :id_empresa AND id_empleado = :emp AND tipo_codigo = '9'
               AND estado = 'activo' AND eliminado = FALSE AND desembolsado_migrado = FALSE",
            [':id_empresa' => $idEmpresa, ':emp' => $idEmpleado]
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Candado (CLAUDE.md §8) de la nómina de un empleado en un mes: serializa el pago de sus
     * roles, semanas/quincenas, anticipos y desembolsos, que son documentos con candados distintos.
     */
    public function lockNominaEmpleadoPeriodo(int $idEmpresa, int $idEmpleado, int $anio, int $mes): void
    {
        $this->query(
            "SELECT pg_advisory_xact_lock(hashtext('nomina_pago:' || :id_empresa || ':' || :emp || ':' || :a || ':' || :m))",
            [':id_empresa' => $idEmpresa, ':emp' => $idEmpleado, ':a' => $anio, ':m' => $mes]
        );
    }

    /** ¿La línea de rol ya tiene pagos? Si sí, la regla A ya no aplica. */
    public function lineaRolTienePago(int $idRolDetalle, int $idEmpresa, ?int $excluirEgresoId = null): bool
    {
        $excluirSql = $excluirEgresoId !== null ? ' AND e.id <> :excluir' : '';
        return (bool) $this->query(
            "SELECT 1 FROM rol_detalle d JOIN rol_cabecera c ON c.id = d.id_rol
             WHERE d.id = :id AND d.id_empresa = :id_empresa AND {$this->sqlLineaRolConPago('d', 'c', $excluirSql)}",
            $this->paramsExcluir([':id' => $idRolDetalle, ':id_empresa' => $idEmpresa], $excluirEgresoId)
        )->fetchColumn();
    }

    /**
     * Semanas/quincenas del empleado en el mes con saldo pendiente (regla A del mensual).
     * @return array<int,array{tipo_rol:string,numero_periodo:int,saldo:float}>
     */
    public function getParcialesPendientesEmpleado(int $idEmpresa, int $idEmpleado, int $anio, int $mes, string $tipoAmbiente, ?int $excluirEgresoId = null): array
    {
        $excluirSql = $excluirEgresoId !== null ? ' AND e.id <> :excluir' : '';
        $saldo = $this->sqlSaldoLineaRol('d', $excluirSql);
        return $this->query(
            "SELECT * FROM (
                SELECT c.tipo_rol, c.numero_periodo, {$saldo} AS saldo
                FROM rol_detalle d JOIN rol_cabecera c ON c.id = d.id_rol
                WHERE d.id_empresa = :id_empresa AND d.id_empleado = :emp
                  AND c.tipo_rol IN ('SEMANAL','QUINCENA') AND c.periodo_anio = :a AND c.periodo_mes = :m
                  AND c.estado IN ('generado','pagado','contabilizado') AND c.eliminado = FALSE
                  AND c.tipo_ambiente = :amb
             ) t WHERE t.saldo > 0
             ORDER BY t.tipo_rol, t.numero_periodo",
            $this->paramsExcluir([':id_empresa' => $idEmpresa, ':emp' => $idEmpleado, ':a' => $anio, ':m' => $mes, ':amb' => $tipoAmbiente], $excluirEgresoId)
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Anticipos sin pagar y cuotas de Préstamo Empresa sin desembolsar que descuenta la línea
     * de rol (regla A). @return array<int,array{tipo_codigo:string,tipo_nombre:string,monto:float}>
     */
    public function getNovedadesSinDesembolsoLinea(int $idRolDetalle, int $idEmpresa, ?int $excluirEgresoId = null): array
    {
        $excluirSql = $excluirEgresoId !== null ? ' AND e.id <> :excluir' : '';
        $novPend = $this->sqlNovedadesSinDesembolso('d', 'c', $excluirSql);
        return $this->query(
            "SELECT p.* FROM rol_detalle d JOIN rol_cabecera c ON c.id = d.id_rol
             CROSS JOIN LATERAL ({$novPend}) p
             WHERE d.id = :id AND d.id_empresa = :id_empresa
             ORDER BY p.tipo_codigo",
            $this->paramsExcluir([':id' => $idRolDetalle, ':id_empresa' => $idEmpresa], $excluirEgresoId)
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /** ¿La corrida $tipoRol del empleado en el mes ya tiene pagos? (regla B) */
    public function rolTienePagoEmpleado(int $idEmpresa, int $idEmpleado, string $tipoRol, int $anio, int $mes, string $tipoAmbiente, ?int $excluirEgresoId = null): bool
    {
        $excluirSql = $excluirEgresoId !== null ? ' AND e.id <> :excluir' : '';
        return (bool) $this->query(
            "SELECT 1 FROM rol_detalle d JOIN rol_cabecera c ON c.id = d.id_rol
             WHERE d.id_empresa = :id_empresa AND d.id_empleado = :emp
               AND c.tipo_rol = :tipo AND c.periodo_anio = :a AND c.periodo_mes = :m
               AND c.estado <> 'anulado' AND c.eliminado = FALSE AND c.tipo_ambiente = :amb
               AND {$this->sqlLineaRolConPago('d', 'c', $excluirSql)}
             LIMIT 1",
            $this->paramsExcluir([':id_empresa' => $idEmpresa, ':emp' => $idEmpleado, ':tipo' => $tipoRol, ':a' => $anio, ':m' => $mes, ':amb' => $tipoAmbiente], $excluirEgresoId)
        )->fetchColumn();
    }

    /**
     * Cuotas del Préstamo Empresa del empleado que su rol ya pagado no descontó (regla B del
     * desembolso). @return array<int,array{empleado:string,periodo_anio:int,periodo_mes:int,tipo_rol:string,valor:float}>
     */
    public function getCuotasPrestamoPerdidas(int $idEmpresa, int $idEmpleado, ?int $excluirEgresoId = null): array
    {
        $excluirSql = $excluirEgresoId !== null ? ' AND e.id <> :excluir' : '';
        return $this->query(
            "SELECT DISTINCT nq.id, nq.periodo_anio, nq.periodo_mes, cq.tipo_rol, nq.valor,
                    (SELECT emp.nombres_apellidos FROM empleados emp WHERE emp.id = nq.id_empleado) AS empleado
             {$this->sqlCuotasPrestamoPerdidas(':id_empresa', ':emp', $excluirSql)}
             ORDER BY nq.periodo_anio, nq.periodo_mes",
            $this->paramsExcluir([':id_empresa' => $idEmpresa, ':emp' => $idEmpleado], $excluirEgresoId)
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Estado de una compra de la empresa, para validar si se puede pagar
     * (EgresoRules::validarCompraPagable). null si no existe o fue eliminada.
     */
    public function getEstadoCompra(int $idCompra, int $idEmpresa): ?string
    {
        $row = $this->query(
            "SELECT COALESCE(estado, '') AS estado FROM compras_cabecera
              WHERE id = :id AND id_empresa = :id_empresa AND eliminado = FALSE",
            [':id' => $idCompra, ':id_empresa' => $idEmpresa]
        )->fetch(PDO::FETCH_ASSOC);
        return $row ? (string) $row['estado'] : null;
    }

    public function getUltimoNumeroCheque(int $idFormaPago): ?string
    {
        $sql = "SELECT numero_cheque FROM egresos_pagos
                WHERE id_forma_pago = :fp AND numero_cheque IS NOT NULL AND numero_cheque <> ''
                ORDER BY id DESC LIMIT 1";
        $res = $this->query($sql, [':fp' => $idFormaPago])->fetchColumn();
        return $res ?: null;
    }
}
