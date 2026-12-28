<?php
/**
 * Modelo Empresa
 *
 * empresa_asignada: relaciona usuarios con empresas (id_usuario, id_empresa)
 * Define qué empresas puede ver/seleccionar cada usuario.
 */

declare(strict_types=1);

namespace App\models;

class Empresa extends BaseModel
{
    public const COLUMNAS_ORDEN = ['nombre', 'nombre_comercial', 'ruc', 'establecimiento', 'direccion', 'telefono', 'mail', 'nombre_provincia', 'nombre_ciudad', 'estado', 'usuarios', 'documentos'];

    /**
     * Verifica que la empresa siga habilitada (estado activo y no eliminada).
     * Usado para revalidar la empresa activa en sesión ante cada request.
     */
    public function estaActiva(int $idEmpresa): bool
    {
        $id = $this->escape((string) $idEmpresa);
        $sql = "SELECT 1 FROM empresas WHERE id = '{$id}' AND estado = '1' AND eliminado = false LIMIT 1";
        return !empty($this->query($sql));
    }

    public function getEmpresasAsignadas(int $idUsuario): array
    {
        $id = $this->escape((string) $idUsuario);
        $sql = "SELECT emp.id AS id_empresa, emp.ruc, emp.nombre, emp.nombre_comercial, emp.establecimiento
                FROM empresa_asignada emp_asi
                INNER JOIN empresas emp ON emp.id = emp_asi.id_empresa
                WHERE emp_asi.id_usuario = '{$id}' AND emp.estado = '1' AND emp.eliminado = false";
        return $this->query($sql);
    }

    /**
     * Todas las empresas activas del sistema, mismo shape que getEmpresasAsignadas()
     * (id_empresa, ruc, nombre, nombre_comercial, establecimiento). Solo para nivel 3
     * (superadmin): no depende de empresa_asignada porque ese nivel tiene acceso total
     * sin necesitar registro ahí.
     */
    public function getTodasActivas(): array
    {
        $sql = "SELECT id AS id_empresa, ruc, nombre, nombre_comercial, establecimiento
                FROM empresas
                WHERE estado = '1' AND eliminado = false
                ORDER BY nombre_comercial, nombre";
        return $this->query($sql);
    }

    /**
     * Cuenta los usuarios reales (nivel 1 o 2, activos, no eliminados) asignados a
     * una empresa — excluye nivel 3 (superadmin), que no es personal de la empresa
     * sino de la plataforma. Usado para distinguir un negocio con equipo de una
     * persona natural trabajando sola (ver AuthController API: restricción iOS
     * por Guideline 3.1.3(c) de Apple).
     */
    public function contarUsuariosRealesAsignados(int $idEmpresa): int
    {
        $id = $this->escape((string) $idEmpresa);
        $sql = "SELECT COUNT(DISTINCT u.id) AS total
                FROM empresa_asignada ea
                INNER JOIN usuarios u ON u.id = ea.id_usuario
                WHERE ea.id_empresa = '{$id}' AND u.nivel IN (1, 2) AND u.eliminado = false AND u.estado = 1";
        $row = $this->query($sql);
        return (int) ($row[0]['total'] ?? 0);
    }

    /**
     * Lista empresas para el módulo empresas del sistema.
     * SuperAdmin: todas. Admin: solo las que tiene asignadas.
     */
    /**
     * Whitelist y mapa del ordenamiento del listado (clave `data-sort` de la vista →
     * expresión SQL). Lo único que puede llegar al ORDER BY sale de aquí
     * (ver OrdenListado::clausula).
     */
    public const MAPA_ORDEN = [
        'nombre'           => 'e.nombre',
        'nombre_comercial' => 'e.nombre_comercial',
        'ruc'              => 'e.ruc',
        'establecimiento'  => 'e.establecimiento',
        'direccion'        => 'e.direccion',
        'telefono'         => 'e.telefono',
        'mail'             => 'e.mail',
        'estado'           => 'e.estado',
        // Columnas que vienen de un JOIN / subconsulta.
        'nombre_provincia' => 'p.nombre',
        'nombre_ciudad'    => 'c.nombre',
        'usuarios'         => 'usuarios_asignados',
        'empleados'        => 'empleados_activos',
        'documentos'       => 'doc_estado',
    ];

    /**
     * Listado de Empresas del sistema (config/empresas-sistema): buscador de texto
     * libre + filtros `clave:valor` (FiltrosBusqueda) y orden de una o varias
     * columnas (OrdenListado), igual que los listados de módulo (ref.: Proveedores).
     *
     * Nivel 3 ve todas las empresas; nivel 2 solo las que tiene asignadas.
     * `$perPage = 0` devuelve todas las filas (exportación PDF/Excel).
     */
    public function getTodosParaListado(int $idActual, int $nivel, string $buscar = '', int $page = 1, int $perPage = 20, string $ordenCol = 'nombre_comercial', string $ordenDir = 'ASC', array $ordenMulti = []): array
    {
        $idActual = (int) $idActual;

        $ordenMulti = \App\Helpers\OrdenListado::normalizar(
            $ordenMulti !== [] ? $ordenMulti : [['col' => $ordenCol, 'dir' => $ordenDir]]
        );
        // Desempate por id: sin él, dos filas empatadas bailan entre páginas.
        $orderBy = \App\Helpers\OrdenListado::clausula($ordenMulti, self::MAPA_ORDEN, 'e.nombre_comercial', 'e.id DESC');

        $params = [];
        $where = 'WHERE e.eliminado = false';
        if ($nivel < 3) {
            // IN en vez de JOIN: no duplica filas y deja ordenar por expresiones
            // que no están en el SELECT (DISTINCT no lo permitiría).
            $where .= ' AND e.id IN (SELECT ea.id_empresa FROM empresa_asignada ea WHERE ea.id_usuario = :id_usuario)';
            $params[':id_usuario'] = $idActual;
        }

        // JOINs que participan del WHERE y del ORDER BY: iguales en el COUNT y en
        // el SELECT de filas para que ambos filtren exactamente lo mismo.
        //  - doc: último envío de documentos legales (mismo criterio que
        //    DocumentosLegalesRepository::getEstadoPorEmpresa, para la columna Documentos).
        //  - ua: usuarios asignados (columna Usuarios, "n/máx").
        $joins = "LEFT JOIN provincia p ON p.codigo = e.cod_prov
                LEFT JOIN ciudad c ON c.codigo = e.cod_ciudad
                LEFT JOIN LATERAL (
                    SELECT d.estado FROM empresas_documentos_envios d
                     WHERE d.id_empresa = e.id AND d.eliminado = false
                     ORDER BY d.enviado_at DESC LIMIT 1
                ) doc ON true
                LEFT JOIN LATERAL (
                    SELECT COUNT(*) AS n
                      FROM empresa_asignada ea2
                      JOIN usuarios u2 ON u2.id = ea2.id_usuario
                     WHERE ea2.id_empresa = e.id AND COALESCE(u2.nivel, 1) < 3
                ) ua ON true
                LEFT JOIN LATERAL (
                    SELECT COUNT(*) AS n FROM empleados em
                     WHERE em.id_empresa = e.id AND em.eliminado = false AND em.estado = 'activo'
                ) emp ON true";
        $exprDocEstado = "(CASE WHEN doc.estado = 'aceptado' THEN 'aceptado' WHEN doc.estado IS NULL THEN 'sin_enviar' ELSE 'pendiente' END)";
        $exprUsuarios  = 'COALESCE(ua.n, 0)';
        // Cupo de empleados activos: columna opcional hasta aplicar
        // database/2026-12-28_empresas_max_empleados.sql (NULL = sin límite).
        $exprEmpleados    = 'COALESCE(emp.n, 0)';
        $exprMaxEmpleados = $this->tieneColumnaMaxEmpleados() ? 'e.max_empleados' : 'NULL::integer';
        // Regalía (sin cobro de suscripción): columnas opcionales hasta aplicar
        // database/20261009_empresas_regalia_suscripcion.sql.
        $conRegalia  = $this->tieneColumnasRegalia();
        $exprRegalia = $conRegalia
            ? "CASE WHEN COALESCE(e.sin_cobro_suscripcion, false)
                     AND (e.sin_cobro_hasta IS NULL OR e.sin_cobro_hasta >= CURRENT_DATE) THEN 'si' ELSE 'no' END"
            : "'no'";
        $selRegalia = $conRegalia
            ? "COALESCE(e.sin_cobro_suscripcion, false) AS sin_cobro_suscripcion, e.sin_cobro_motivo, e.sin_cobro_hasta, {$exprRegalia} AS regalia_vigente,"
            : "false AS sin_cobro_suscripcion, NULL AS sin_cobro_motivo, NULL AS sin_cobro_hasta, 'no' AS regalia_vigente,";
        // Prestador de servicios turísticos (IVA 8% en feriados): columna opcional hasta aplicar
        // database/2026-10-31_iva_cambios_temporales.sql.
        $conPrestador = $this->tieneColumnaPrestadorTuristico();
        $selPrestador = $conPrestador
            ? "COALESCE(e.es_prestador_turistico, 'false') AS es_prestador_turistico,"
            : "'false' AS es_prestador_turistico,";
        // Las claves de MAPA_ORDEN que apuntan a estos alias se resuelven aquí.
        $orderBy = strtr($orderBy, ['usuarios_asignados' => $exprUsuarios, 'empleados_activos' => $exprEmpleados, 'doc_estado' => $exprDocEstado]);

        $parsed = \App\Helpers\FiltrosBusqueda::parsear($buscar);
        if ($parsed['texto_libre'] !== '') {
            // Texto libre sobre las columnas visibles del listado (por palabras, sin
            // distinguir mayúsculas ni tildes). Estado, estado de pago y documentos
            // NO entran: se filtran desde el modal (regla general de los listados).
            $cond = \App\Helpers\FiltrosBusqueda::condicionTexto([
                'e.nombre',           // Razón social
                'e.nombre_comercial', // Nombre comercial
                'e.ruc',              // RUC
                'e.establecimiento',  // Est.
                'e.direccion',        // Dirección
                'e.telefono',         // Teléfono
                'e.mail',             // Correo
                'p.nombre',           // Provincia
                'c.nombre',           // Ciudad
            ], $parsed['texto_libre'], $params, 'emp_b');
            if ($cond !== '') {
                $where .= ' AND ' . $cond;
            }
        }

        \App\Helpers\FiltrosBusqueda::aplicarFiltros($where, $params, $parsed['filtros'], [
            'texto' => [
                'nombre'          => 'e.nombre',
                'razon'           => 'e.nombre',
                'comercial'       => 'e.nombre_comercial',
                'ruc'             => 'e.ruc',
                'establecimiento' => 'e.establecimiento',
                'direccion'       => 'e.direccion',
                'telefono'        => 'e.telefono',
                'email'           => 'e.mail',
                'correo'          => 'e.mail',
                'provincia'       => 'p.nombre',
                'ciudad'          => 'c.nombre',
            ],
            'exacto' => [
                'estado'        => 'e.estado',                           // 1 / 0
                'estado_pago'   => "COALESCE(e.estado_pago, 'pendiente')", // pendiente / pagado / vencido
                'obligado'      => "UPPER(COALESCE(e.obligado_contabilidad, 'NO'))", // SI / NO
                'documentos'    => $exprDocEstado,                       // sin_enviar / pendiente / aceptado
                'cod_provincia' => 'e.cod_prov',
                'cod_ciudad'    => 'e.cod_ciudad',
                'administradora' => "CASE WHEN COALESCE(e.es_administradora_suscripciones, false) THEN 'si' ELSE 'no' END",
                'regalia'       => $exprRegalia,                         // si / no (regalía vigente)
                'suscripcion'   => $this->exprSituacionSuscripcion(),    // con / sin / por_asignar / regalia / vendedora
                // Controladora de suscripciones: propia (campo con empresa válida), hereda (campo
                // vacío pero otra fila con el mismo RUC la tiene) o sin (ninguna). Misma regla que
                // EmpresaRepository::resolverEmpresaControladoraSuscripciones().
                'controladora'  => $this->exprSituacionControladora(),
                'id_administradora' => 'e.id_empresa_suscripciones',
                'operadora'     => "CASE WHEN COALESCE(e.factura_operadora_transporte, 'false') = 'true' THEN 'si' ELSE 'no' END",
                'prestador_turistico' => $conPrestador ? "CASE WHEN COALESCE(e.es_prestador_turistico, 'false') = 'true' THEN 'si' ELSE 'no' END" : "'no'",
                'cupo_lleno'    => "CASE WHEN {$exprUsuarios} >= COALESCE(e.max_usuarios, 3) THEN 'si' ELSE 'no' END",
                // excedido / lleno / disponible
                'cupo_empleados' => "CASE WHEN {$exprEmpleados} > {$exprMaxEmpleados} THEN 'excedido'
                                          WHEN {$exprEmpleados} = {$exprMaxEmpleados} THEN 'lleno' ELSE 'disponible' END",
            ],
            'fecha' => [
                'vigencia_desde' => 'e.periodo_vigencia_desde',
                'vigencia_hasta' => 'e.periodo_vigencia_hasta',
                'registro'       => 'e.created_at',
            ],
            'numerico' => [
                'valor_cobro'  => 'e.valor_cobro',
                'max_usuarios' => 'COALESCE(e.max_usuarios, 3)',
                'usuarios'     => $exprUsuarios,
                'empleados'     => $exprEmpleados,
                'max_empleados' => $exprMaxEmpleados,
            ],
        ]);

        $stCount = $this->db->prepare("SELECT COUNT(*) FROM empresas e {$joins} {$where}");
        $stCount->execute($params);
        $total = (int) $stCount->fetchColumn();

        $sql = "SELECT e.id, e.nombre, e.nombre_comercial, e.ruc, e.establecimiento, e.direccion, e.telefono, e.mail,
                e.cod_prov, e.cod_ciudad, e.estado, e.valor_cobro, e.periodo_vigencia_desde, e.periodo_vigencia_hasta, e.estado_pago,
                e.obligado_contabilidad, COALESCE(e.max_usuarios, 3) AS max_usuarios,
                {$exprMaxEmpleados} AS max_empleados, {$exprEmpleados} AS empleados_activos,
                e.id_empresa_suscripciones, COALESCE(e.es_administradora_suscripciones, false) AS es_administradora_suscripciones,
                e.id_cliente_facturado,
                e.id_suscripcion,
                {$selRegalia}
                {$selPrestador}
                COALESCE(e.factura_operadora_transporte, 'false') AS factura_operadora_transporte,
                COALESCE(NULLIF(ctrl.nombre_comercial,''), ctrl.nombre) AS ctrl_nombre, ctrl.ruc AS ctrl_ruc, ctrl.establecimiento AS ctrl_estab,
                cli.nombre AS cli_nombre, cli.identificacion AS cli_identificacion,
                p.nombre AS nombre_provincia, c.nombre AS nombre_ciudad,
                {$exprDocEstado} AS doc_estado
            FROM empresas e {$joins}
                LEFT JOIN empresas ctrl ON ctrl.id = e.id_empresa_suscripciones AND ctrl.eliminado = false
                LEFT JOIN clientes cli  ON cli.id = e.id_cliente_facturado
            {$where}
            {$orderBy}";
        if ($perPage > 0) {
            $sql .= ' LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage);
        }
        $st = $this->db->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);

        $empAsignada = new EmpresaAsignada();
        foreach ($rows as &$r) {
            $r['usuarios'] = $empAsignada->getUsuariosDeEmpresa((int) $r['id'], true);
        }
        unset($r);

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Opciones de los selects del modal de filtros del listado: solo los valores
     * que usan las empresas visibles para quien consulta.
     */
    public function getOpcionesFiltroListado(int $idActual, int $nivel): array
    {
        $params = [];
        $where = 'WHERE e.eliminado = false';
        if ($nivel < 3) {
            $where .= ' AND e.id IN (SELECT ea.id_empresa FROM empresa_asignada ea WHERE ea.id_usuario = :id_usuario)';
            $params[':id_usuario'] = (int) $idActual;
        }
        $leer = function (string $select, string $join, string $orden) use ($params, $where): array {
            $st = $this->db->prepare("SELECT DISTINCT {$select} FROM empresas e {$join} {$where} ORDER BY {$orden}");
            $st->execute($params);
            return $st->fetchAll(\PDO::FETCH_ASSOC);
        };

        return [
            'provincias' => $leer('p.codigo, p.nombre', 'JOIN provincia p ON p.codigo = e.cod_prov', 'p.nombre'),
            'ciudades'   => $leer('c.codigo, c.nombre, p.nombre AS provincia',
                                  'JOIN ciudad c ON c.codigo = e.cod_ciudad LEFT JOIN provincia p ON p.codigo = e.cod_prov',
                                  'c.nombre, provincia'),
            'administradoras' => $leer("a.id, COALESCE(NULLIF(a.nombre_comercial, ''), a.nombre) AS nombre",
                                       'JOIN empresas a ON a.id = e.id_empresa_suscripciones', 'nombre'),
        ];
    }

    public function getPorId(int $id): ?array
    {
        $id = (int) $id;
        if ($id <= 0) return null;
        $r = $this->query("SELECT * FROM empresas WHERE id = {$id}");
        return $r[0] ?? null;
    }

    /**
     * Lista simple de empresas activas para poblar selectores
     * (p. ej. "empresa que controla las suscripciones").
     */
    public function getListaParaSelect(): array
    {
        return $this->query(
            "SELECT id, nombre, nombre_comercial, ruc, establecimiento,
                    COALESCE(es_administradora_suscripciones, false) AS es_administradora_suscripciones
             FROM empresas
             WHERE eliminado = false
             ORDER BY nombre_comercial, nombre"
        );
    }

    /**
     * Controladora de suscripciones de la ÚLTIMA empresa creada (la que tenga una
     * controladora válida). Es el valor con que viene el campo al crear una empresa
     * nueva: así se repite la última que se puso sin tener que buscarla otra vez.
     */
    public function getIdControladoraUltimaEmpresa(): ?int
    {
        $r = $this->query(
            "SELECT e.id_empresa_suscripciones
               FROM empresas e
               JOIN empresas c ON c.id = e.id_empresa_suscripciones AND c.eliminado = false
              WHERE e.eliminado = false
              ORDER BY e.id DESC
              LIMIT 1"
        );
        return isset($r[0]['id_empresa_suscripciones']) ? (int) $r[0]['id_empresa_suscripciones'] : null;
    }

    /**
     * Id de la empresa administradora de suscripciones por defecto (o null).
     */
    public function getIdAdministradoraSuscripciones(): ?int
    {
        $r = $this->query(
            "SELECT id FROM empresas
             WHERE es_administradora_suscripciones = true AND eliminado = false
             ORDER BY id LIMIT 1"
        );
        return isset($r[0]['id']) ? (int) $r[0]['id'] : null;
    }

    /**
     * Extrae establecimiento de RUC: últimos 3 dígitos (000-999).
     */
    private function extraerEstablecimientoDeRuc(string $ruc): string
    {
        $digitos = preg_replace('/\D/', '', trim($ruc));
        $ultimos3 = substr($digitos, -3);
        return str_pad($ultimos3 ?: '0', 3, '0', STR_PAD_LEFT);
    }

    /**
     * Obtiene un establecimiento disponible para el RUC: empieza con los 3 últimos dígitos,
     * si (ruc, 001) existe prueba 002, 003, etc. hasta encontrar uno libre.
     */
    private function obtenerEstablecimientoDisponible(string $ruc, ?int $excluirId = null): string
    {
        $base = (int) $this->extraerEstablecimientoDeRuc($ruc);
        for ($i = 0; $i < 1000; $i++) {
            $est = sprintf('%03d', ($base + $i) % 1000);
            if (!$this->existePorRucYEstablecimiento($ruc, $est, $excluirId)) {
                return $est;
            }
        }
        throw new \InvalidArgumentException('No hay establecimientos disponibles para este RUC (000-999 ocupados).');
    }

    /**
     * Normaliza establecimiento a 3 dígitos (000-999). Retorna null si no es válido.
     */
    private function normalizarEstablecimiento(string $valor): ?string
    {
        $valor = trim($valor);
        if ($valor === '') return null;
        if (preg_match('/^\d{1,3}$/', $valor)) {
            $n = (int) $valor;
            if ($n >= 0 && $n <= 999) {
                return sprintf('%03d', $n);
            }
        }
        return null;
    }

    /**
     * Verifica si ya existe la combinación (RUC, establecimiento).
     */
    public function existePorRucYEstablecimiento(string $ruc, string $establecimiento, ?int $excluirId = null): bool
    {
        $rucEsc = $this->escape(trim($ruc));
        $est = $this->escape(trim($establecimiento));
        if ($rucEsc === '' || $est === '') return false;
        $sql = "SELECT 1 FROM empresas WHERE ruc = '{$rucEsc}' AND establecimiento = '{$est}' AND eliminado = false";
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id != ' . (int) $excluirId;
        }
        return !empty($this->query($sql));
    }

    /** ¿Ya existe alguna otra empresa activa con este RUC? Usado para decidir si la nueva "nace" matriz del grupo. */
    public function existeOtraEmpresaConRuc(string $ruc): bool
    {
        $rucEsc = $this->escape(trim($ruc));
        if ($rucEsc === '') return false;
        $sql = "SELECT 1 FROM empresas WHERE ruc = '{$rucEsc}' AND eliminado = false LIMIT 1";
        return !empty($this->query($sql));
    }

    /**
     * Crear empresa. Retorna id o lanza excepción.
     */
    public function crear(array $data): int
    {
        $nombre = $this->escape(trim($data['nombre'] ?? ''));
        $nombreComercial = $this->escape(trim($data['nombre_comercial'] ?? ''));
        $ruc = $this->escape(trim($data['ruc'] ?? ''));
        $direccion = $this->escape(trim($data['direccion'] ?? ''));
        $telefono = $this->escape(trim($data['telefono'] ?? ''));
        $tipo = $this->escape(trim($data['tipo'] ?? '1'));
        $nomRepLegal = $this->escape(trim($data['nom_rep_legal'] ?? ''));
        $cedRepLegal = $this->escape(trim($data['ced_rep_legal'] ?? ''));
        $mail = $this->escape(trim($data['mail'] ?? ''));
        $codProv = $this->escape(trim($data['cod_prov'] ?? ''));
        $codCiudad = $this->escape(trim($data['cod_ciudad'] ?? ''));
        $nombreContador = $this->escape(trim($data['nombre_contador'] ?? ''));
        $rucContador = $this->escape(trim($data['ruc_contador'] ?? ''));
        $idUsuario = $this->escape(trim($data['id_usuario'] ?? '0'));

        if ($nombre === '' || $ruc === '') {
            throw new \InvalidArgumentException('Razón social y RUC son obligatorios.');
        }
        $establecimiento = trim($data['establecimiento'] ?? '');
        if ($establecimiento !== '') {
            $estNorm = $this->normalizarEstablecimiento($establecimiento);
            if ($estNorm === null) {
                throw new \InvalidArgumentException('Establecimiento debe ser de 3 dígitos (000 a 999).');
            }
            if ($this->existePorRucYEstablecimiento($ruc, $estNorm)) {
                throw new \InvalidArgumentException('Ya existe una empresa con el mismo RUC y establecimiento.');
            }
            $establecimiento = $estNorm;
        } else {
            $establecimiento = $this->obtenerEstablecimientoDisponible($ruc);
        }

        $valorCobro = isset($data['valor_cobro']) && $data['valor_cobro'] !== '' ? (float) $data['valor_cobro'] : null;
        $vigenciaDesde = !empty($data['periodo_vigencia_desde']) ? "'" . $this->escape($data['periodo_vigencia_desde']) . "'" : 'NULL';
        $vigenciaHasta = !empty($data['periodo_vigencia_hasta']) ? "'" . $this->escape($data['periodo_vigencia_hasta']) . "'" : 'NULL';
        $estadoPago = !empty($data['estado_pago']) ? "'" . $this->escape($data['estado_pago']) . "'" : "'pendiente'";
        $valCobroSql = $valorCobro !== null ? (string) $valorCobro : 'NULL';
        $estado = (trim($data['estado'] ?? '1') === '0') ? '0' : '1';
        $maxUsuarios = isset($data['max_usuarios']) && (int) $data['max_usuarios'] > 0 ? (int) $data['max_usuarios'] : 3;

        $estEsc = $this->escape($establecimiento);
        $obligadoCont = strtoupper(trim($data['obligado_contabilidad'] ?? 'NO')) === 'SI' ? 'SI' : 'NO';

        // "Nace" matriz del grupo RUC solo si es la primera empresa activa con este RUC en el
        // sistema; si ya hay otra (matriz o no), la nueva no reclama el flag automáticamente
        // — cambiar la matriz de un grupo existente es una acción explícita del usuario
        // (EmpresaService::marcarEstablecimientoMatriz()), no un efecto secundario de alta.
        $esMatrizSql = $this->existeOtraEmpresaConRuc($ruc) ? 'false' : 'true';

        // Empresa que controla la suscripción (FK lógica a empresas.id) y flag de administradora.
        $idEmpSusc = isset($data['id_empresa_suscripciones']) && $data['id_empresa_suscripciones'] !== '' && (int) $data['id_empresa_suscripciones'] > 0
            ? (int) $data['id_empresa_suscripciones'] : null;
        $esAdminSusc = $this->esValorVerdadero($data['es_administradora_suscripciones'] ?? null);
        // Sin controladora elegida (el formulario la exige; esto cubre otros llamadores):
        // la de la última empresa creada, igual que la sugerencia del modal.
        if ($idEmpSusc === null) {
            $idEmpSusc = $this->getIdControladoraUltimaEmpresa();
        }
        $idEmpSuscSql = $idEmpSusc !== null ? (string) $idEmpSusc : 'NULL';

        // Solo una empresa puede ser administradora por defecto.
        if ($esAdminSusc) {
            $this->execute("UPDATE empresas SET es_administradora_suscripciones = false WHERE es_administradora_suscripciones = true");
        }
        $esAdminSql = $esAdminSusc ? 'true' : 'false';

        // Empresa a la que facturamos la suscripción (reventa): relaciona por esa empresa, no por RUC propio.
        $idEmpFact = isset($data['id_cliente_facturado']) && $data['id_cliente_facturado'] !== '' && (int) $data['id_cliente_facturado'] > 0
            ? (int) $data['id_cliente_facturado'] : null;
        $idEmpFactSql = $idEmpFact !== null ? (string) $idEmpFact : 'NULL';

        // Suscripción específica que cubre a esta empresa (reventa con varias suscripciones).
        $idSusc = isset($data['id_suscripcion']) && $data['id_suscripcion'] !== '' && (int) $data['id_suscripcion'] > 0
            ? (int) $data['id_suscripcion'] : null;
        $idSuscSql = $idSusc !== null ? (string) $idSusc : 'NULL';

        // Operadora de transporte comercial, excepto taxis (Ficha SRI v2.34, Anexo 25):
        // su factura exige la placa del vehículo en XML y PDF.
        $operadoraTransporte = $this->esValorVerdadero($data['factura_operadora_transporte'] ?? null) ? 'true' : 'false';

        // Régimen SRI por defecto = General (si no se especifica uno). No se deja NULL
        // ni se depende del default de la columna (varía entre esquemas).
        $idRegimen = isset($data['id_tipo_regimen']) && (int) $data['id_tipo_regimen'] > 0
            ? (int) $data['id_tipo_regimen']
            : $this->idRegimenGeneral();
        $idRegimenSql = $idRegimen > 0 ? (string) $idRegimen : 'NULL';

        // Agente de retención: número de resolución del SRI (solo dígitos, máx. 8) o
        // '' si no aplica. Vacío por defecto (NO se hereda ningún "No" de la columna).
        $agenteRet    = substr(preg_replace('/\D+/', '', (string) ($data['agente_retencion'] ?? '')), 0, 8);
        $agenteRetEsc = $this->escape($agenteRet);

        $sql = "INSERT INTO empresas (nombre, nombre_comercial, ruc, establecimiento, direccion, telefono, tipo, nom_rep_legal, ced_rep_legal, mail, cod_prov, cod_ciudad, estado, fecha_agregado, id_usuario, nombre_contador, ruc_contador, valor_cobro, periodo_vigencia_desde, periodo_vigencia_hasta, estado_pago, obligado_contabilidad, max_usuarios, id_empresa_suscripciones, es_administradora_suscripciones, id_cliente_facturado, id_suscripcion, factura_operadora_transporte, es_matriz, id_tipo_regimen, agente_retencion)
            VALUES ('{$nombre}', '{$nombreComercial}', '{$ruc}', '{$estEsc}', '{$direccion}', '{$telefono}', '{$tipo}', '{$nomRepLegal}', '{$cedRepLegal}', '{$mail}', '{$codProv}', '{$codCiudad}', '{$estado}', NOW(), '{$idUsuario}', '{$nombreContador}', '{$rucContador}', {$valCobroSql}, {$vigenciaDesde}, {$vigenciaHasta}, {$estadoPago}, '{$obligadoCont}', {$maxUsuarios}, {$idEmpSuscSql}, {$esAdminSql}, {$idEmpFactSql}, {$idSuscSql}, '{$operadoraTransporte}', {$esMatrizSql}, {$idRegimenSql}, '{$agenteRetEsc}')";
        $this->execute($sql);
        $id = $this->lastInsertId('empresas_id_seq');

        // Prestador de servicios turísticos: aparte del INSERT porque la columna es opcional hasta
        // aplicar database/2026-10-31_iva_cambios_temporales.sql.
        if ($this->tieneColumnaPrestadorTuristico() && $this->esValorVerdadero($data['es_prestador_turistico'] ?? null)) {
            $this->execute("UPDATE empresas SET es_prestador_turistico = 'true' WHERE id = " . (int) $id);
        }

        // Cupo de empleados activos: aparte del INSERT porque la columna es opcional hasta aplicar su SQL.
        if ($this->tieneColumnaMaxEmpleados() && isset($data['max_empleados'])) {
            $this->execute('UPDATE empresas SET max_empleados = ' . self::normalizarMaxEmpleados($data['max_empleados']) . ' WHERE id = ' . (int) $id);
        }

        // Insertar establecimiento por defecto en la nueva tabla
        $estCod = $this->escape($establecimiento);
        $estNom = ($nombreComercial !== '') ? $nombreComercial : $nombre;
        $estTipo = ($establecimiento === '001') ? 'Matriz' : 'Sucursal';
        $sqlEst = "INSERT INTO empresa_establecimiento (id_empresa, codigo, nombre, direccion, tipo, estado, created_by, created_at, eliminado)
                   VALUES ({$id}, '{$estCod}', '{$estNom}', '{$direccion}', '{$estTipo}', 'activo', {$idUsuario}, NOW(), false)";
        $this->execute($sqlEst);

        // Crear bodega Central por defecto
        $sqlBod = "INSERT INTO bodegas (id_empresa, id_usuario, nombre, status, created_by, updated_by, created_at, updated_at, eliminado)
                   VALUES ({$id}, {$idUsuario}, 'Central', true, {$idUsuario}, {$idUsuario}, NOW(), NOW(), false)";
        $this->execute($sqlBod);

        return $id;
    }

    /**
     * Id del régimen "General" del catálogo tipo_regimen (código '1' o nombre «General»).
     * La PK del catálogo (id_tipo_regimen o id) se resuelve por information_schema: probar
     * un SELECT y que falle abortaría la transacción del alta de la empresa (25P02).
     * Fallback 1 (General suele ser el primero).
     */
    private function idRegimenGeneral(): int
    {
        try {
            $pk = \App\Helpers\TipoRegimenCatalogo::columnaId($this->db);
            $r  = $this->query("SELECT {$pk} AS id FROM tipo_regimen WHERE codigo = '1' OR LOWER(nombre) = 'general' ORDER BY {$pk} LIMIT 1");
            if (!empty($r[0]['id'])) {
                return (int) $r[0]['id'];
            }
        } catch (\Throwable $e) {
            // Sin catálogo: se usa el fallback.
        }
        return 1;
    }

    /**
     * Actualizar empresa.
     */
    public function actualizar(int $id, array $data): bool
    {
        $id = (int) $id;
        if ($id <= 0) return false;

        $establecimiento = trim($data['establecimiento'] ?? '');
        $ruc = trim($data['ruc'] ?? '');

        // Obtener datos actuales para verificar establecimiento
        $actual = $this->getPorId($id);
        $estActual = $actual['establecimiento'] ?? '';

        if ($establecimiento !== '' && $ruc !== '') {
            $estNorm = $this->normalizarEstablecimiento($establecimiento);
            if ($estNorm === null) {
                throw new \InvalidArgumentException('Establecimiento debe ser de 3 dígitos (000 a 999).');
            }
            
            // El establecimiento (incluido el 001/matriz) sí es editable; solo se valida
            // el formato y que no se repita la combinación RUC + establecimiento.
            if ($this->existePorRucYEstablecimiento($ruc, $estNorm, $id)) {
                throw new \InvalidArgumentException('Ya existe una empresa con el mismo RUC y establecimiento.');
            }
            $data['establecimiento'] = $estNorm;
        } elseif ($ruc !== '') {
            $data['establecimiento'] = ($estActual !== '') ? $estActual : $this->obtenerEstablecimientoDisponible($ruc, $id);
        }

        // Este mismo código también vive, por separado, en
        // empresa_establecimiento.codigo (fila Activa) — ver pestaña
        // Establecimiento tanto aquí como en el módulo Empresa (autoservicio).
        // Si cambia desde esta pestaña General, hay que resincronizar esa fila
        // para no dejar las dos pestañas mostrando códigos distintos (mismo
        // desfase que actualizarEstablecimiento() ya corrige en el sentido
        // inverso). Se valida ANTES del UPDATE para no dejar guardado un
        // establecimiento a medias si el código choca con otro ya existente.
        $idEstActivo = null;
        if (array_key_exists('establecimiento', $data) && $data['establecimiento'] !== '' && $data['establecimiento'] !== $estActual) {
            $activo = $this->query(
                "SELECT id FROM empresa_establecimiento
                  WHERE id_empresa = {$id} AND eliminado = false AND LOWER(estado) = 'activo'
                  ORDER BY id ASC LIMIT 1"
            );
            if (!empty($activo)) {
                $idEstActivo = (int) $activo[0]['id'];
                if ($this->existeCodigoEstablecimiento($id, $data['establecimiento'], $idEstActivo)) {
                    throw new \InvalidArgumentException("Ya existe otro establecimiento con el código {$data['establecimiento']} en esta empresa.");
                }
            }
        }

        // Si se marca como administradora por defecto, desmarcar a las demás.
        if (array_key_exists('es_administradora_suscripciones', $data) && $this->esValorVerdadero($data['es_administradora_suscripciones'])) {
            $this->execute("UPDATE empresas SET es_administradora_suscripciones = false WHERE es_administradora_suscripciones = true AND id != {$id}");
        }

        $sets = [];
        $campos = ['nombre', 'nombre_comercial', 'ruc', 'establecimiento', 'direccion', 'telefono', 'mail', 'nom_rep_legal', 'ced_rep_legal', 'cod_prov', 'cod_ciudad', 'nombre_contador', 'ruc_contador', 'estado', 'valor_cobro', 'periodo_vigencia_desde', 'periodo_vigencia_hasta', 'estado_pago', 'obligado_contabilidad', 'max_usuarios', 'id_empresa_suscripciones', 'es_administradora_suscripciones', 'id_cliente_facturado', 'id_suscripcion', 'factura_operadora_transporte'];
        if ($this->tieneColumnasRegalia()) {
            $campos = array_merge($campos, ['sin_cobro_suscripcion', 'sin_cobro_motivo', 'sin_cobro_hasta']);
        }
        if ($this->tieneColumnaPrestadorTuristico()) {
            $campos[] = 'es_prestador_turistico';
            if (array_key_exists('es_prestador_turistico', $data)) {
                $data['es_prestador_turistico'] = $this->esValorVerdadero($data['es_prestador_turistico']) ? 'true' : 'false';
            }
        }
        if ($this->tieneColumnaMaxEmpleados()) {
            $campos[] = 'max_empleados';
        }
        foreach ($campos as $c) {
            if (array_key_exists($c, $data)) {
                if ($c === 'max_empleados') {
                    $sets[] = "{$c} = " . self::normalizarMaxEmpleados($data[$c]);
                } elseif ($c === 'sin_cobro_suscripcion') {
                    $sets[] = "{$c} = " . ($this->esValorVerdadero($data[$c]) ? 'true' : 'false');
                } elseif ($c === 'sin_cobro_motivo') {
                    $v = mb_substr(trim((string) $data[$c]), 0, 200);
                    $sets[] = "{$c} = " . ($v === '' ? 'NULL' : "'" . $this->escape($v) . "'");
                } elseif ($c === 'sin_cobro_hasta') {
                    $v = trim((string) $data[$c]);
                    $sets[] = "{$c} = " . (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? "'" . $v . "'" : 'NULL');
                } elseif (in_array($c, ['valor_cobro'], true)) {
                    $v = $data[$c];
                    $sets[] = "{$c} = " . ($v === '' || $v === null ? 'NULL' : (float) $v);
                } elseif ($c === 'max_usuarios') {
                    $v = (int) ($data[$c] ?? 3);
                    $sets[] = "{$c} = " . ($v > 0 ? $v : 3);
                } elseif (in_array($c, ['id_empresa_suscripciones', 'id_cliente_facturado', 'id_suscripcion'], true)) {
                    $v = $data[$c];
                    $sets[] = "{$c} = " . ($v === '' || $v === null || (int) $v <= 0 ? 'NULL' : (int) $v);
                } elseif ($c === 'es_administradora_suscripciones') {
                    $sets[] = "{$c} = " . ($this->esValorVerdadero($data[$c]) ? 'true' : 'false');
                } elseif (in_array($c, ['periodo_vigencia_desde', 'periodo_vigencia_hasta'], true)) {
                    $v = trim($data[$c] ?? '');
                    $sets[] = "{$c} = " . ($v === '' ? 'NULL' : "'" . $this->escape($v) . "'");
                } elseif ($c === 'obligado_contabilidad') {
                    $v = strtoupper(trim((string) ($data[$c] ?? 'NO'))) === 'SI' ? 'SI' : 'NO';
                    $sets[] = "{$c} = '" . $v . "'";
                } else {
                    $sets[] = "{$c} = '" . $this->escape(trim((string) $data[$c])) . "'";
                }
            }
        }
        if (empty($sets)) return true;
        $sql = 'UPDATE empresas SET ' . implode(', ', $sets) . ' WHERE id = ' . $id;
        $ok = $this->execute($sql);

        if ($ok && $idEstActivo !== null) {
            $this->execute(
                "UPDATE empresa_establecimiento SET codigo = '" . $this->escape($data['establecimiento']) . "', updated_at = NOW()
                  WHERE id = {$idEstActivo}"
            );
        }

        return $ok;
    }

    /**
     * Situación de la suscripción del sistema de cada empresa, como expresión SQL sobre el
     * alias `e` de `empresas`. Misma regla que VigenciaSuscripcionService::resolver():
     *   - controladora = la de la propia fila si existe y no está eliminada; si no, la de
     *     una hermana con el mismo RUC;
     *   - la suscripción se busca en TODOS los establecimientos de la controladora (mismo RUC);
     *   - modo: suscripción asignada (id_suscripcion) → reventa (id_cliente_facturado) →
     *     cliente con el RUC propio; solo suscripciones no eliminadas ni canceladas.
     * Valores: 'regalia' (regalía vigente), 'vendedora' (su RUC es el de una controladora:
     * vende el sistema), 'por_asignar' (reventa: el cliente facturado tiene varias
     * suscripciones vigentes y no se eligió cuál cubre a esta empresa — la ficha avisa
     * «falta asignar», VigenciaSuscripcionService::resolver() → `varias`), 'con', 'sin'.
     * Alimenta el filtro `suscripcion:` (Suscripción del
     * sistema) de Empresas del sistema.
     */
    public function exprSituacionSuscripcion(): string
    {
        $ruc = "regexp_replace(e.ruc, '[^0-9]', '', 'g')";
        $regalia = $this->tieneColumnasRegalia()
            ? "COALESCE(e.sin_cobro_suscripcion, false) AND (e.sin_cobro_hasta IS NULL OR e.sin_cobro_hasta >= CURRENT_DATE)"
            : 'false';
        $rucCtrl = "(SELECT regexp_replace(cx.ruc, '[^0-9]', '', 'g')
                       FROM empresas h
                       JOIN empresas cx ON cx.id = h.id_empresa_suscripciones AND cx.eliminado = false
                      WHERE h.eliminado = false
                        AND (h.id = e.id OR regexp_replace(h.ruc, '[^0-9]', '', 'g') = {$ruc})
                      ORDER BY (h.id = e.id) DESC, h.id
                      LIMIT 1)";
        // Reventa sin suscripción elegida y con VARIAS vigentes del cliente facturado en la
        // controladora: no se sabe cuál es la de esta empresa. Con una sola, la toma → 'con'.
        $porAsignar = "e.id_suscripcion IS NULL AND e.id_cliente_facturado IS NOT NULL
              AND (SELECT COUNT(*)
                     FROM suscripciones s
                     JOIN clientes c  ON c.id = s.id_cliente AND c.eliminado = false
                     JOIN empresas se ON se.id = s.id_empresa AND se.eliminado = false
                    WHERE s.eliminado = false AND s.estado <> 'cancelado'
                      AND s.id_cliente = e.id_cliente_facturado
                      AND regexp_replace(se.ruc, '[^0-9]', '', 'g') = {$rucCtrl}) > 1";

        return "(CASE
            WHEN {$regalia} THEN 'regalia'
            WHEN EXISTS (SELECT 1 FROM empresas x
                           JOIN empresas cv ON cv.id = x.id_empresa_suscripciones AND cv.eliminado = false
                          WHERE x.eliminado = false
                            AND regexp_replace(cv.ruc, '[^0-9]', '', 'g') = {$ruc}) THEN 'vendedora'
            WHEN {$porAsignar} THEN 'por_asignar'
            WHEN EXISTS (
                SELECT 1
                  FROM suscripciones s
                  JOIN clientes c  ON c.id = s.id_cliente AND c.eliminado = false
                  JOIN empresas se ON se.id = s.id_empresa AND se.eliminado = false
                 WHERE s.eliminado = false AND s.estado <> 'cancelado'
                   AND regexp_replace(se.ruc, '[^0-9]', '', 'g') = {$rucCtrl}
                   AND CASE
                         WHEN e.id_suscripcion IS NOT NULL       THEN s.id = e.id_suscripcion
                         WHEN e.id_cliente_facturado IS NOT NULL THEN s.id_cliente = e.id_cliente_facturado
                         ELSE regexp_replace(c.identificacion, '[^0-9]', '', 'g') = {$ruc}
                       END
            ) THEN 'con'
            ELSE 'sin'
        END)";
    }

    /**
     * Controladora de suscripciones de cada empresa (alias `e`): 'propia' (su campo apunta
     * a una empresa válida), 'hereda' (campo vacío, pero otra fila con el mismo RUC la tiene)
     * o 'sin'. Misma regla que EmpresaRepository::resolverEmpresaControladoraSuscripciones().
     * Alimenta el filtro `controladora:` y el aviso del navbar.
     */
    public function exprSituacionControladora(): string
    {
        return "(CASE
            WHEN EXISTS (SELECT 1 FROM empresas cp WHERE cp.id = e.id_empresa_suscripciones AND cp.eliminado = false) THEN 'propia'
            WHEN EXISTS (SELECT 1 FROM empresas h
                           JOIN empresas ch ON ch.id = h.id_empresa_suscripciones AND ch.eliminado = false
                          WHERE h.eliminado = false
                            AND regexp_replace(h.ruc, '[^0-9]', '', 'g') = regexp_replace(e.ruc, '[^0-9]', '', 'g')) THEN 'hereda'
            ELSE 'sin' END)";
    }

    /**
     * ¿Esta empresa (este id exacto) es la controladora de suscripciones de alguna empresa
     * vigente? Es el mismo id con el que se guardan los pagos reportados
     * (suscripciones_reportes_pago.id_empresa_controladora), así que decide si la pantalla
     * Suscripciones muestra el botón «Pagos reportados».
     */
    public function esControladoraSuscripciones(int $idEmpresa): bool
    {
        $st = $this->db->prepare(
            "SELECT 1 FROM empresas x
              WHERE x.id_empresa_suscripciones = :id AND x.eliminado = false
              LIMIT 1"
        );
        $st->execute([':id' => $idEmpresa]);
        return (bool) $st->fetchColumn();
    }

    /**
     * ¿La empresa VENDE el sistema? = su RUC es el de alguna controladora de suscripciones
     * (cualquiera de sus establecimientos). Decide si se le muestra el aviso del navbar.
     */
    public function esVendedoraSuscripciones(int $idEmpresa): bool
    {
        $r = $this->query(
            "SELECT 1
               FROM empresas yo
               JOIN empresas cv ON regexp_replace(cv.ruc, '[^0-9]', '', 'g') = regexp_replace(yo.ruc, '[^0-9]', '', 'g')
                               AND cv.eliminado = false
              WHERE yo.id = " . (int) $idEmpresa . "
                AND regexp_replace(COALESCE(yo.ruc, ''), '[^0-9]', '', 'g') <> ''
                AND EXISTS (SELECT 1 FROM empresas x WHERE x.id_empresa_suscripciones = cv.id AND x.eliminado = false)
              LIMIT 1"
        );
        return !empty($r);
    }

    /**
     * Aviso del navbar para la empresa que vende el sistema: empresas ACTIVAS sin
     * controladora y sin suscripción (mismas reglas que los filtros `controladora:sin` y
     * `suscripcion:sin` de Empresas del sistema, para que el número cuadre con el listado
     * filtrado). No cuentan las que venden el sistema; tampoco las de regalía vigente en
     * «sin suscripción». `susc_por_asignar`: reventa con varias suscripciones del cliente
     * facturado y ninguna elegida (filtro `suscripcion:por_asignar`).
     *
     * @return array{sin_controladora:int, sin_suscripcion:int, susc_por_asignar:int}
     */
    public function getAvisoEmpresasSuscripcion(): array
    {
        $r = $this->query(
            "SELECT COUNT(*) FILTER (WHERE x.ctrl = 'sin' AND x.susc <> 'vendedora') AS sin_controladora,
                    COUNT(*) FILTER (WHERE x.susc = 'sin')                         AS sin_suscripcion,
                    COUNT(*) FILTER (WHERE x.susc = 'por_asignar')                 AS susc_por_asignar
               FROM (SELECT " . $this->exprSituacionControladora() . " AS ctrl,
                            " . $this->exprSituacionSuscripcion() . " AS susc
                       FROM empresas e
                      WHERE e.eliminado = false AND e.estado = '1') x"
        );
        return [
            'sin_controladora' => (int) ($r[0]['sin_controladora'] ?? 0),
            'sin_suscripcion'  => (int) ($r[0]['sin_suscripcion'] ?? 0),
            'susc_por_asignar' => (int) ($r[0]['susc_por_asignar'] ?? 0),
        ];
    }
    /** Cache por request: ¿ya se aplicó la migración de regalía? */
    private static ?bool $colsRegalia = null;

    /**
     * ¿Existen las columnas de regalía (sin_cobro_*)? Mientras no se aplique
     * database/20261009_empresas_regalia_suscripcion.sql, el listado y el guardado
     * funcionan igual que antes, sin esos campos.
     */
    public function tieneColumnasRegalia(): bool
    {
        if (self::$colsRegalia === null) {
            try {
                $r = $this->query(
                    "SELECT 1 FROM information_schema.columns
                      WHERE table_name = 'empresas' AND column_name = 'sin_cobro_suscripcion' LIMIT 1"
                );
                self::$colsRegalia = !empty($r);
            } catch (\Throwable $e) {
                self::$colsRegalia = false;
            }
        }
        return self::$colsRegalia;
    }

    /** Datos de regalía de una empresa (para auditar el cambio). Vacío si no hay columnas. */
    /** Cache por request: ¿ya se aplicó la migración de prestador de servicios turísticos? */
    private static ?bool $colPrestadorTuristico = null;

    /**
     * ¿Existe la columna es_prestador_turistico? Mientras no se aplique
     * database/2026-10-31_iva_cambios_temporales.sql, la empresa se trata como
     * no prestadora de servicios turísticos y el guardado ignora el switch.
     */
    public function tieneColumnaPrestadorTuristico(): bool
    {
        if (self::$colPrestadorTuristico === null) {
            try {
                $r = $this->query(
                    "SELECT 1 FROM information_schema.columns
                      WHERE table_name = 'empresas' AND column_name = 'es_prestador_turistico' LIMIT 1"
                );
                self::$colPrestadorTuristico = !empty($r);
            } catch (\Throwable $e) {
                self::$colPrestadorTuristico = false;
            }
        }
        return self::$colPrestadorTuristico;
    }

    /** Empleados activos permitidos cuando no se indica otro valor (igual que el DEFAULT de la columna). */
    public const MAX_EMPLEADOS_DEFECTO = 5;

    private static ?bool $colMaxEmpleados = null;

    /** ¿Ya se aplicó database/2026-12-28_empresas_max_empleados.sql? Sin ella no hay cupo de empleados. */
    public function tieneColumnaMaxEmpleados(): bool
    {
        return self::$colMaxEmpleados ??= !empty($this->query(
            "SELECT 1 FROM information_schema.columns
              WHERE table_schema = 'public' AND table_name = 'empresas' AND column_name = 'max_empleados' LIMIT 1"
        ));
    }

    /** Vacío o no numérico = valor por defecto; 0 es válido (ningún empleado activo). */
    private static function normalizarMaxEmpleados(mixed $v): int
    {
        $v = trim((string) $v);
        return ctype_digit($v) ? min(9999, (int) $v) : self::MAX_EMPLEADOS_DEFECTO;
    }

    /** Cupo de empleados activos de la empresa; null si aún no existe la columna. */
    public function getMaxEmpleados(int $id): ?int
    {
        if ($id <= 0 || !$this->tieneColumnaMaxEmpleados()) {
            return null;
        }
        $r = $this->query('SELECT max_empleados FROM empresas WHERE id = ' . $id);
        return isset($r[0]) ? (int) $r[0]['max_empleados'] : null;
    }

    /**
     * ¿La empresa está marcada como prestador de servicios turísticos? Solo así puede programar el
     * cambio temporal de IVA (8% en feriados) en Productos.
     */
    public function esPrestadorTuristico(int $id): bool
    {
        if ($id <= 0 || !$this->tieneColumnaPrestadorTuristico()) {
            return false;
        }
        $r = $this->query("SELECT COALESCE(es_prestador_turistico, 'false') AS v FROM empresas WHERE id = " . (int) $id);
        return $this->esValorVerdadero($r[0]['v'] ?? 'false');
    }

    public function getRegalia(int $id): array
    {
        if (!$this->tieneColumnasRegalia()) {
            return [];
        }
        $r = $this->query(
            "SELECT COALESCE(sin_cobro_suscripcion, false) AS sin_cobro_suscripcion, sin_cobro_motivo, sin_cobro_hasta
               FROM empresas WHERE id = " . (int) $id
        );
        return $r[0] ?? [];
    }

    /**
     * Normaliza distintas representaciones de "verdadero" (checkbox, texto, número).
     */
    private function esValorVerdadero($v): bool
    {
        if (is_bool($v)) return $v;
        $s = strtolower(trim((string) $v));
        return in_array($s, ['1', 'true', 'si', 'sí', 'on', 't', 'yes'], true);
    }

    /**
     * Decenas de controladores (Factura de Venta, Ingresos, Egresos, Pedidos,
     * etc.) usan $establecimientos[0] como "el establecimiento con el que
     * opera esta empresa" — p. ej. para armar el combo de Serie/punto de
     * emisión. Prioriza el que está `estado = 'activo'` (solo puede haber uno
     * por empresa, ver EmpresaRepository::updateEstablecimiento()): un
     * establecimiento inactivo que ordene antes por código (p. ej. un "001"
     * viejo/huérfano) no debe ganarle al que la empresa realmente usa — eso
     * dejaba el combo de Serie vacío (el establecimiento activo real, con sus
     * puntos y secuenciales, quedaba ignorado). Si ninguno está activo, cae a
     * codigo ASC como antes.
     */
    public function getEstablecimientos(int $idEmpresa): array
    {
        $id = (int) $idEmpresa;
        return $this->query(
            "SELECT * FROM empresa_establecimiento
              WHERE id_empresa = {$id} AND eliminado = false
              ORDER BY CASE WHEN LOWER(estado) = 'activo' THEN 0 ELSE 1 END, codigo ASC"
        );
    }

    /** Un establecimiento por su id (incluye id_empresa, para validar acceso antes de actuar sobre él). */
    public function getEstablecimientoById(int $id): ?array
    {
        $id = (int) $id;
        $res = $this->query("SELECT * FROM empresa_establecimiento WHERE id = {$id} AND eliminado = false");
        return $res[0] ?? null;
    }

    public function getBodegas(int $idEmpresa): array
    {
        $id = (int) $idEmpresa;
        return $this->query("SELECT * FROM bodegas WHERE id_empresa = {$id} AND eliminado = false ORDER BY nombre ASC");
    }

    /**
     * Puntos de emisión de un establecimiento.
     * Por defecto SOLO los activos: es lo que se usa al emitir documentos (elegir el
     * punto para numerar). Un punto inactivo no debe ofrecerse para nuevos documentos.
     * Pasar $soloActivos=false para obtener también los inactivos (gestión).
     */
    public function getPuntosEmision(int $idEstablecimiento, bool $soloActivos = true): array
    {
        $id = (int) $idEstablecimiento;
        $filtroEstado = $soloActivos ? " AND LOWER(p.estado) = 'activo'" : '';
        $sql = "SELECT p.*, e.codigo as cod_establecimiento, e.direccion as direccion_establecimiento
                FROM empresa_punto_emision p
                JOIN empresa_establecimiento e ON e.id = p.id_establecimiento
                WHERE p.id_establecimiento = {$id}
                  AND p.eliminado = false
                  AND e.eliminado = false
                  {$filtroEstado}
                ORDER BY p.codigo_punto ASC";
        return $this->query($sql);
    }

    /**
     * ¿Ya existe otro establecimiento con ese código en la misma empresa?
     * $excluirId permite ignorar el propio registro al actualizar.
     */
    public function existeCodigoEstablecimiento(int $idEmpresa, string $codigo, ?int $excluirId = null): bool
    {
        $idEmp = (int) $idEmpresa;
        $cod   = $this->escape(trim($codigo));
        if ($idEmp <= 0 || $cod === '') return false;
        $sql = "SELECT 1 FROM empresa_establecimiento
                WHERE id_empresa = {$idEmp} AND TRIM(codigo) = '{$cod}' AND eliminado = false";
        if ($excluirId !== null && $excluirId > 0) {
            $sql .= ' AND id != ' . (int) $excluirId;
        }
        return !empty($this->query($sql));
    }

    public function actualizarEstablecimiento(int $id, array $data): bool
    {
        $id = (int) $id;

        $cur = $this->query("SELECT id_empresa FROM empresa_establecimiento WHERE id = {$id}");
        $idEmp = (int) ($cur[0]['id_empresa'] ?? 0);

        // El establecimiento matriz también es editable (código, tipo y estado).
        // Se valida formato del código y que no se repita dentro de la misma empresa.
        if (isset($data['codigo'])) {
            $cod = $this->normalizarEstablecimiento((string) $data['codigo']);
            if ($cod === null) {
                throw new \InvalidArgumentException('El código del establecimiento debe ser de 3 dígitos (000 a 999).');
            }
            $data['codigo'] = $cod;

            if ($idEmp > 0 && $this->existeCodigoEstablecimiento($idEmp, $cod, $id)) {
                throw new \InvalidArgumentException("Ya existe otro establecimiento con el código {$cod} en esta empresa.");
            }
        }

        $sets = [];
        $campos = ['nombre', 'codigo', 'direccion', 'tipo', 'estado'];
        foreach ($campos as $c) {
            if (isset($data[$c])) {
                $sets[] = "{$c} = '" . $this->escape(trim((string) $data[$c])) . "'";
            }
        }
        if (empty($sets)) return true;
        $sql = 'UPDATE empresa_establecimiento SET ' . implode(', ', $sets) . ', updated_at = NOW() WHERE id = ' . $id;
        $ok = $this->execute($sql);

        // Un solo establecimiento activo por empresa: en la práctica cada empresa
        // opera con uno solo a la vez (nunca dos sucursales activas al mismo
        // tiempo), así que activar este desactiva automáticamente los demás. Es
        // justamente el que se muestra en el módulo Empresa (autoservicio),
        // pestaña Establecimientos — ver EmpresaRepository::getEstablecimientos().
        if ($ok && $idEmp > 0 && isset($data['estado']) && strtolower(trim((string) $data['estado'])) === 'activo') {
            $this->execute(
                "UPDATE empresa_establecimiento SET estado = 'inactivo', updated_at = NOW()
                 WHERE id_empresa = {$idEmp} AND id != {$id} AND eliminado = false"
            );
        }

        // La tabla `empresas` guarda su propio campo `establecimiento` (código de
        // 3 dígitos usado en XML, clave de acceso, PDF y navbar) separado de
        // `empresa_establecimiento.codigo`. Debe reflejar siempre el código del
        // establecimiento Activo, así que se resincroniza tras cualquier cambio
        // (edición de código, o activar/desactivar) para no dejarlo desfasado.
        if ($ok && $idEmp > 0) {
            $activo = $this->query(
                "SELECT codigo FROM empresa_establecimiento
                  WHERE id_empresa = {$idEmp} AND eliminado = false AND LOWER(estado) = 'activo'
                  ORDER BY id ASC LIMIT 1"
            );
            if (!empty($activo)) {
                $this->execute(
                    "UPDATE empresas SET establecimiento = '" . $this->escape($activo[0]['codigo']) . "', updated_at = NOW()
                      WHERE id = {$idEmp}"
                );
            }
        }

        return $ok;
    }

    /**
     * Elimina (lógicamente) un establecimiento de la empresa. Bloquea si:
     * - es el matriz (código 001 o tipo Matriz) — nunca se elimina;
     * - es el único establecimiento activo de la empresa — siempre debe quedar
     *   al menos uno disponible;
     * - alguno de sus puntos de emisión ya tiene documentos emitidos.
     * Si pasa las validaciones, también da de baja sus puntos de emisión y los
     * secuenciales configurados en ellos, para no dejar huérfanos (mismo
     * criterio que EmpresaRepository::deletePuntoEmision(), ver docs/manual).
     */
    public function deleteEstablecimiento(int $id, int $idEmpresa): bool
    {
        $id = (int) $id;
        $idEmp = (int) $idEmpresa;
        $user = (int) ($_SESSION['id_usuario'] ?? 0);

        $actual = $this->query("SELECT codigo, tipo FROM empresa_establecimiento WHERE id = {$id} AND id_empresa = {$idEmp} AND eliminado = false");
        if (empty($actual)) {
            throw new \InvalidArgumentException('El establecimiento no existe o no pertenece a esta empresa.');
        }
        $est = $actual[0];
        if (trim((string) $est['codigo']) === '001' || strtolower((string) $est['tipo']) === 'matriz') {
            throw new \InvalidArgumentException('El establecimiento matriz no puede ser eliminado.');
        }

        $totalActivos = $this->query("SELECT COUNT(*) AS n FROM empresa_establecimiento WHERE id_empresa = {$idEmp} AND eliminado = false");
        if ((int) ($totalActivos[0]['n'] ?? 0) <= 1) {
            throw new \InvalidArgumentException('No se puede eliminar: la empresa debe tener siempre al menos un establecimiento disponible.');
        }

        $puntos = $this->query("SELECT id, codigo_punto FROM empresa_punto_emision WHERE id_establecimiento = {$id} AND eliminado = false");
        $secRepo = new \App\repositories\modulos\EmpresaRepository();
        $usos = [];
        foreach ($puntos as $p) {
            foreach ($secRepo->puntoEmisionEnUso((int) $p['id'], $idEmp) as $u) {
                $usos[] = 'punto ' . $p['codigo_punto'] . ': ' . $u;
            }
        }
        if (!empty($usos)) {
            throw new \InvalidArgumentException(
                'No se puede eliminar este establecimiento: ya tiene documentos emitidos (' . implode(', ', $usos) . ').'
            );
        }

        $this->db->beginTransaction();
        try {
            foreach ($puntos as $p) {
                $idPunto = (int) $p['id'];
                $this->execute(
                    "UPDATE empresa_secuencial SET eliminado = true, deleted_at = NOW(), deleted_by = {$user}
                     WHERE id_punto_emision = {$idPunto} AND eliminado = false"
                );
                $this->execute(
                    "UPDATE empresa_punto_emision SET eliminado = true, deleted_at = NOW(), deleted_by = {$user}
                     WHERE id = {$idPunto}"
                );
            }
            $ok = $this->execute(
                "UPDATE empresa_establecimiento SET eliminado = true, deleted_at = NOW(), deleted_by = {$user}
                 WHERE id = {$id} AND id_empresa = {$idEmp}"
            );
            $this->db->commit();
            return $ok;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function eliminar(int $id, int $idUsuario): bool
    {
        $id = (int) $id;
        if ($this->esUsada($id)) {
            throw new \Exception('No se puede eliminar la empresa porque ya tiene registros asociados (clientes, facturas, etc).');
        }
        
        // 1. Eliminar puntos de emisión relacionados
        $sqlPuntos = "UPDATE empresa_punto_emision SET eliminado = true, deleted_at = NOW(), deleted_by = {$idUsuario} WHERE id_empresa = {$id}";
        $this->execute($sqlPuntos);

        // 2. Eliminar establecimientos relacionados
        $sqlEst = "UPDATE empresa_establecimiento SET eliminado = true, deleted_at = NOW(), deleted_by = {$idUsuario} WHERE id_empresa = {$id}";
        $this->execute($sqlEst);

        // 3. Eliminar empresa asignada (accesos)
        $sqlAsig = "DELETE FROM empresa_asignada WHERE id_empresa = {$id}"; // Esta tabla sí se puede limpiar físicamente ya que es solo de permisos
        $this->execute($sqlAsig);

        // 4. Eliminar empresa
        $sql = "UPDATE empresas SET eliminado = true, deleted_at = NOW(), deleted_by = {$idUsuario} WHERE id = {$id}";
        return $this->execute($sql);
    }

    public function esUsada(int $id): bool
    {
        $id = (int) $id;
        
        // Tablas críticas a revisar
        $tablas = ['clientes', 'proveedores', 'productos', 'compras', 'ventas', 'facturas_emisores'];
        
        foreach ($tablas as $t) {
            // Verificar si la tabla existe antes de consultar
            $checkTable = $this->query("SELECT 1 FROM information_schema.tables WHERE table_name = '{$t}'");
            if (empty($checkTable)) continue;

            $res = $this->query("SELECT 1 FROM {$t} WHERE id_empresa = {$id} AND eliminado = false LIMIT 1");
            if (!empty($res)) return true;
        }
        
        return false;
    }
}
