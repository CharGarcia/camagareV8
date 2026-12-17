<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\Helpers\PalabraClave;
use App\repositories\modulos\AsientoProgramadoRepository;
use App\repositories\modulos\ReglaPalabraClaveRepository;
use App\Rules\modulos\ReglaPalabraClaveRules;
use App\Services\LogSistemaService;
use Exception;
use PDO;

/**
 * Reglas por palabra clave de Configuración Contable (compras y liquidaciones de compra): alta,
 * edición, apagar/encender, eliminar, vista previa y «Probar texto». Las cuentas de cada regla se
 * guardan con AsientoProgramadoService (tipo_referencia = 'palabra_clave'). El asiento las aplica
 * en AsientoBuilderService::repartirComprasPorItem() y en la cascada de IVA de compras.
 * Diseño: docs/diseno/reglas-palabra-clave.md.
 */
class ReglaPalabraClaveService
{
    private const TA = ReglaPalabraClaveRepository::TIPO_ASIENTO;

    /** Conceptos que explica «Probar texto» (los que se reparten por línea). */
    private const CONCEPTOS_PROBAR = ['SUBTOTALFACTURACOMPRA', 'INVENTARIOFACTURACOMPRA', 'PORPAGARFACTURACOMPRA'];

    private PDO $db;
    private ReglaPalabraClaveRepository $repo;
    private ReglaPalabraClaveRules $rules;
    private LogSistemaService $log;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->repo = new ReglaPalabraClaveRepository();
        $this->rules = new ReglaPalabraClaveRules();
        $this->log = new LogSistemaService();
    }

    private function exigirTabla(): void
    {
        if (!$this->repo->disponible()) {
            throw new Exception('Falta aplicar en la base el SQL database/2026-12-10_reglas_palabra_clave.sql.');
        }
    }

    /** Datos validados + patrones armados. */
    private function preparar(array $d, int $idEmpresa): array
    {
        $v = $this->rules->validar($d);
        if ($v['id_proveedor'] !== null) {
            $v['proveedor'] = $this->repo->getNombreProveedor($idEmpresa, $v['id_proveedor']);
            if ($v['proveedor'] === null) {
                throw new Exception('El proveedor elegido no existe en esta empresa.');
            }
        }
        $v['patron'] = PalabraClave::patronSql($v['palabras']);
        $v['patron_excluir'] = PalabraClave::patronSql($v['excluir']);
        return $v;
    }

    /**
     * Crea o edita una regla ($d['id'] > 0). Con $d['id_cuenta'] le pone además esa cuenta como
     * Subtotal (opcional, desde el modal). Devuelve el id.
     */
    public function guardar(array $d, int $idEmpresa, int $idUsuario): array
    {
        $this->exigirTabla();
        $id = (int) ($d['id'] ?? 0);
        $v = $this->preparar($d, $idEmpresa);

        $this->db->beginTransaction();
        try {
            $this->repo->lock($idEmpresa);
            if ($this->repo->existeNombre($idEmpresa, $v['nombre'], $id ?: null)) {
                throw new Exception("Ya existe una regla llamada «{$v['nombre']}».");
            }
            $datos = $v + ['id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario];
            if ($id > 0) {
                $antes = $this->repo->getById($idEmpresa, $id);
                if ($antes === null) {
                    throw new Exception('La regla ya no existe.');
                }
                $this->repo->update($id, $idEmpresa, $datos);
                $this->log->registrar($idUsuario, $idEmpresa, 'EDITAR REGLA PALABRA CLAVE', 'reglas_palabra_clave', $id,
                    $antes, $this->repo->getById($idEmpresa, $id));
            } else {
                $id = $this->repo->create($datos);
                $this->log->registrar($idUsuario, $idEmpresa, 'CREAR REGLA PALABRA CLAVE', 'reglas_palabra_clave', $id,
                    null, $this->repo->getById($idEmpresa, $id));
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        // Cuenta del Subtotal elegida en el mismo modal: misma validación y auditoría que una celda.
        $idCuenta = (int) ($d['id_cuenta'] ?? 0);
        $avisoCuenta = null;
        if ($idCuenta > 0) {
            $concepto = (new AsientoProgramadoRepository())->getConceptosPorCodigo(['SUBTOTALFACTURACOMPRA'])['SUBTOTALFACTURACOMPRA'] ?? null;
            try {
                if ($concepto === null) {
                    throw new Exception('No se encontró el concepto Subtotal de compras.');
                }
                (new AsientoProgramadoService())->guardarReglaDimension([
                    'id_asiento_tipo' => (int) $concepto['id'], 'id_cuenta' => $idCuenta, 'tipo_referencia' => 'palabra_clave',
                    'id_referencia' => $id, 'tipo_asiento' => self::TA,
                ], $idEmpresa, $idUsuario);
            } catch (\Throwable $e) {
                // La regla ya quedó guardada: se avisa y la cuenta se pone en la tabla.
                $avisoCuenta = $e->getMessage();
            }
        }
        return ['id' => $id, 'aviso_cuenta' => $avisoCuenta];
    }

    /** ¿Está aplicado el SQL de la tabla? */
    public function disponible(): bool
    {
        return $this->repo->disponible();
    }

    /**
     * Listado de la tabla «Reglas por Palabra Clave»: filas con la forma de las demás tablas de
     * reglas (clave = id, nombre) más palabras, excluir, proveedor, prioridad, estado y cobertura
     * (líneas/ítems que coinciden y choques con otras reglas). Filtra por $q (nombre o palabra).
     */
    public function listado(int $idEmpresa, string $q, ?int $anio, int $page, int $perPage): array
    {
        $this->exigirTabla();
        $reglas = $this->repo->listar($idEmpresa);
        $qn = PalabraClave::normalizar(trim($q));
        if ($qn !== '') {
            $reglas = array_values(array_filter($reglas, static function (array $r) use ($qn): bool {
                $texto = PalabraClave::normalizar($r['nombre'] . ' ' . implode(' ', $r['palabras']) . ' ' . implode(' ', $r['excluir']) . ' ' . ($r['proveedor'] ?? ''));
                return str_contains($texto, $qn);
            }));
        }
        $total = count($reglas);
        $pages = max(1, (int) ceil($total / max(1, $perPage)));
        $pagina = array_slice($reglas, (max(1, $page) - 1) * $perPage, $perPage);
        $cobertura = $pagina ? $this->repo->getCobertura($idEmpresa, $anio) : [];

        $data = array_map(static function (array $r) use ($cobertura): array {
            $cob = $cobertura[$r['id']] ?? ['lineas' => 0, 'items' => 0, 'proveedores' => 0, 'lineas_perdidas' => 0, 'contra' => []];
            return [
                'clave'        => (string) $r['id'],
                'nombre'       => $r['nombre'],
                'palabras'     => $r['palabras'],
                'excluir'      => $r['excluir'],
                'id_proveedor' => $r['id_proveedor'],
                'proveedor'    => $r['proveedor'],
                'prioridad'    => $r['prioridad'],
                'estado'       => $r['estado'],
                'cobertura'    => $r['estado'] === 'activo' ? $cob : null,
            ];
        }, $pagina);

        return ['data' => $data, 'total' => $total, 'page' => max(1, $page), 'pages' => $pages];
    }

    public function obtener(int $id, int $idEmpresa): array
    {
        $this->exigirTabla();
        $r = $this->repo->getById($idEmpresa, $id);
        if ($r === null) {
            throw new Exception('La regla ya no existe.');
        }
        return $r;
    }

    public function cambiarEstado(int $id, bool $activa, int $idEmpresa, int $idUsuario): void
    {
        $this->exigirTabla();
        $this->db->beginTransaction();
        try {
            $antes = $this->repo->getById($idEmpresa, $id);
            if ($antes === null) {
                throw new Exception('La regla ya no existe.');
            }
            $this->repo->setEstado($id, $idEmpresa, $activa ? 'activo' : 'inactivo', $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, $activa ? 'ENCENDER REGLA PALABRA CLAVE' : 'APAGAR REGLA PALABRA CLAVE',
                'reglas_palabra_clave', $id, ['estado' => $antes['estado']], ['estado' => $activa ? 'activo' : 'inactivo']);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->exigirTabla();
        $this->db->beginTransaction();
        try {
            $antes = $this->repo->getById($idEmpresa, $id);
            if ($antes === null) {
                throw new Exception('La regla ya no existe.');
            }
            $cuentas = $this->repo->eliminar($id, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'ELIMINAR REGLA PALABRA CLAVE', 'reglas_palabra_clave', $id,
                $antes, ['eliminado' => true, 'cuentas_quitadas' => $cuentas]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Vista previa del modal: ítems con los que coincidiría la regla tal como está escrita (aunque
     * no tenga nombre todavía) y por qué algunos no cambiarían.
     */
    public function vistaPrevia(array $d, int $idEmpresa, ?int $anio): array
    {
        $this->exigirTabla();
        $v = $this->preparar(['nombre' => 'vista previa'] + $d, $idEmpresa);
        $items = $this->repo->vistaPrevia($idEmpresa, $v['patron'], $v['patron_excluir'], $v['id_proveedor'],
            $v['prioridad'], (int) ($d['id'] ?? 0), $anio);

        // El ítem exacto gana a cualquier regla por palabra clave, salvo en un proveedor con cuentas
        // propias: ahí no hay reparto por ítem y solo cuentan las reglas de ese proveedor.
        $conProveedor = $v['id_proveedor'] !== null;
        $itemFrena = !$conProveedor || !$this->proveedorTieneCuentas($idEmpresa, (int) $v['id_proveedor']);
        $res = ['aplica' => [], 'no_cambian' => [], 'excluidos' => [], 'lineas' => 0, 'items' => 0];
        foreach ($items as $it) {
            $palabra = PalabraClave::coincide($it['item'], $v['palabras']);
            $it['palabra'] = $palabra;
            if ($it['excluido']) {
                $res['excluidos'][] = $it;
                continue;
            }
            $motivos = [];
            if ($it['item_exacto'] && $itemFrena) {
                $motivos[] = 'tiene regla propia de ítem';
            }
            if ($it['lineas_otra'] > 0) {
                $motivos[] = "lo gana la regla «{$it['otra']}» en {$it['lineas_otra']} línea(s)";
            }
            if ($it['lineas_propio'] > 0) {
                $motivos[] = "su proveedor tiene cuentas propias en {$it['lineas_propio']} línea(s)";
            }
            $it['motivos'] = $motivos;
            if ($it['item_exacto'] && $itemFrena) {
                $res['no_cambian'][] = $it;
                continue;
            }
            $res['aplica'][] = $it;
            $res['lineas'] += $it['lineas'] - max($it['lineas_otra'], $it['lineas_propio']);
            $res['items']++;
        }
        return $res;
    }

    /** Ítems por página en «Ítems sin regla». */
    public const ITEMS_SIN_REGLA_POR_PAGINA = 100;

    /**
     * «Ítems sin regla»: descripciones de compras cuyas líneas hoy no toma ninguna regla (van a la
     * General o quedan sin cuenta), para ver qué falta y armar la regla con sus palabras.
     * $d es la regla que se está escribiendo (palabras, excluir, id_proveedor, id), puede venir vacía
     * (botón del acordeón): con palabras, cada ítem dice cuántas líneas tomaría y $soloPendientes
     * esconde los que ya cubre. Con proveedor, solo sus compras. Las palabras inválidas se ignoran
     * (la ventana todavía no se guardó; las Rules validan al guardar).
     */
    public function itemsSinRegla(array $d, int $idEmpresa, ?int $anio, bool $soloPendientes, string $buscar, int $pagina): array
    {
        $this->exigirTabla();
        $limpiar = static fn(array $l): array => array_values(array_filter(array_map(
            static fn($p): ?string => PalabraClave::limpiar((string) $p), $l)));
        $palabras = $limpiar((array) ($d['palabras'] ?? []));
        $excluir = $limpiar((array) ($d['excluir'] ?? []));
        $idProveedor = (int) ($d['id_proveedor'] ?? 0) ?: null;
        if ($idProveedor !== null && $this->repo->getNombreProveedor($idEmpresa, $idProveedor) === null) {
            throw new Exception('El proveedor elegido no existe en esta empresa.');
        }
        // Igual que la vista previa: en un proveedor con cuentas propias no hay reparto por ítem,
        // así que la regla de ítem exacto no frena a una regla de ese proveedor.
        $itemFrena = $idProveedor === null || !$this->proveedorTieneCuentas($idEmpresa, $idProveedor);
        $pagina = max(1, $pagina);
        $res = $this->repo->itemsSinRegla(
            $idEmpresa, $anio, $idProveedor, $itemFrena,
            PalabraClave::patronSql($palabras), PalabraClave::patronSql($excluir),
            (int) ($d['id'] ?? 0), $soloPendientes, $buscar,
            self::ITEMS_SIN_REGLA_POR_PAGINA, ($pagina - 1) * self::ITEMS_SIN_REGLA_POR_PAGINA
        );
        foreach ($res['items'] as &$it) {
            $it['palabras'] = PalabraClave::tokens($it['item']);
        }
        unset($it);
        $res['pagina'] = $pagina;
        $res['por_pagina'] = self::ITEMS_SIN_REGLA_POR_PAGINA;
        $res['con_regla'] = $palabras !== [];
        return $res;
    }

    /**
     * «¿A qué proveedores se aplica?» de una regla guardada: por proveedor, líneas que coinciden y en
     * cuántas se aplica o por qué no (ver ReglaPalabraClaveRepository::proveedoresDeRegla). Mismas
     * líneas que la cobertura de la tabla, así que la suma de proveedores coincide con lo que muestra.
     */
    public function proveedoresDeRegla(int $id, int $idEmpresa, ?int $anio): array
    {
        $this->exigirTabla();
        $regla = $this->repo->getById($idEmpresa, $id);
        if (!$regla) {
            throw new Exception('La regla no existe.');
        }
        $itemFrena = $regla['id_proveedor'] === null || !$this->proveedorTieneCuentas($idEmpresa, (int) $regla['id_proveedor']);
        $filas = $this->repo->proveedoresDeRegla($idEmpresa, $regla, $itemFrena, $anio);
        $tot = ['proveedores' => count($filas), 'lineas' => 0, 'aplica' => 0, 'con_aplica' => 0, 'sin_aplica' => 0];
        foreach ($filas as $f) {
            $tot['lineas'] += $f['lineas'];
            $tot['aplica'] += $f['aplica'];
            $f['aplica'] > 0 ? $tot['con_aplica']++ : $tot['sin_aplica']++;
        }
        return [
            'regla'       => ['id' => $regla['id'], 'nombre' => $regla['nombre'], 'proveedor' => $regla['proveedor'],
                              'activa' => $regla['estado'] === 'activo'],
            'anio'        => $anio,
            'totales'     => $tot,
            'proveedores' => $filas,
        ];
    }

    /** ¿El proveedor tiene cuentas propias de compras (algún concepto, no solo IVA)? */
    private function proveedorTieneCuentas(int $idEmpresa, int $idProveedor): bool
    {
        foreach ((new AsientoProgramadoRepository())->getReglasDeEntidades($idEmpresa, 'proveedor', [(string) $idProveedor], self::TA, 'compra') as $r) {
            if ((int) $r['id_asiento_tipo'] > 0) {
                return true;
            }
        }
        return false;
    }

    /**
     * «Probar texto»: qué cuenta usaría cada concepto para una línea con esa descripción (y ese
     * proveedor, opcional) y por qué, recorriendo la cascada del asiento. No considera categoría
     * ni marca: un texto suelto no tiene producto.
     */
    public function probarTexto(string $texto, ?int $idProveedor, int $idEmpresa): array
    {
        $this->exigirTabla();
        $texto = trim($texto);
        if ($texto === '') {
            throw new Exception('Escriba la descripción de una línea de compra.');
        }
        $repoAp = new AsientoProgramadoRepository();
        $proveedor = null;
        if ($idProveedor) {
            $proveedor = $this->repo->getNombreProveedor($idEmpresa, $idProveedor);
            if ($proveedor === null) {
                throw new Exception('El proveedor elegido no existe en esta empresa.');
            }
        }

        // Regla ganadora: la del proveedor (si se eligió) y la general, cada una por prioridad.
        $ganadora = static function (array $reglas) use ($texto): ?array {
            usort($reglas, static fn($a, $b) => [$a['prioridad'], $a['id']] <=> [$b['prioridad'], $b['id']]);
            foreach ($reglas as $r) {
                $p = PalabraClave::coincide($texto, $r['palabras'], $r['excluir']);
                if ($p !== null) {
                    return $r + ['palabra' => $p];
                }
            }
            return null;
        };
        $activas = $this->repo->getActivas($idEmpresa);
        $kwp = $idProveedor ? $ganadora(array_filter($activas, fn($r) => $r['id_proveedor'] === $idProveedor)) : null;
        $kwg = $ganadora(array_filter($activas, fn($r) => $r['id_proveedor'] === null));

        $porConcepto = static function (array $filas): array {
            $out = [];
            foreach ($filas as $f) {
                if ((int) $f['id_asiento_tipo'] > 0 && !empty($f['id_cuenta'])) {
                    $out[(int) $f['id_asiento_tipo']] ??= $f['cuenta_codigo'] . ' - ' . $f['cuenta_nombre'];
                }
            }
            return $out;
        };
        $cuentasDe = fn(string $tr, string $clave) => $porConcepto($repoAp->getReglasDeEntidades($idEmpresa, $tr, [$clave], self::TA, 'compra'));
        $propias = $idProveedor ? $cuentasDe('proveedor', (string) $idProveedor) : [];
        $item = $cuentasDe('item_compra', $texto);
        $ctaKwp = $kwp ? $cuentasDe('palabra_clave', (string) $kwp['id']) : [];
        $ctaKwg = $kwg ? $cuentasDe('palabra_clave', (string) $kwg['id']) : [];

        $conceptos = [];
        foreach ($repoAp->getReglasGeneralesPorConcepto($idEmpresa, self::TA) as $g) {
            if (!in_array((string) $g['codigo'], self::CONCEPTOS_PROBAR, true)) {
                continue;
            }
            $at = (int) $g['id_asiento_tipo'];
            $general = !empty($g['id_cuenta']) ? $g['cuenta_codigo'] . ' - ' . $g['cuenta_nombre'] : null;
            // Mismo orden que AsientoBuilderService::repartirComprasPorItem(). La regla ganadora es
            // UNA por línea (la del proveedor antes que la general): si no tiene cuenta para el
            // concepto, se pasa al nivel siguiente, no a otra regla.
            $niveles = [];
            $kwTxt = fn(array $r) => "Regla por palabra clave «{$r['nombre']}»" . ($r['id_proveedor'] ? " de {$proveedor}" : '') . " (palabra «{$r['palabra']}»)";
            if ($propias) {
                if ($kwp) {
                    $niveles[] = [$ctaKwp[$at] ?? null, $kwTxt($kwp)];
                }
                $niveles[] = [$propias[$at] ?? null, "Cuentas propias del proveedor {$proveedor}"];
            } else {
                $niveles[] = [$item[$at] ?? null, 'Regla del ítem exacto'];
                if ($kwp) {
                    $niveles[] = [$ctaKwp[$at] ?? null, $kwTxt($kwp)];
                } elseif ($kwg) {
                    $niveles[] = [$ctaKwg[$at] ?? null, $kwTxt($kwg)];
                }
            }
            $niveles[] = [$general, 'Configuración General'];
            $elegido = ['cuenta' => null, 'origen' => 'Sin cuenta en ningún nivel'];
            foreach ($niveles as [$cta, $origen]) {
                if ($cta !== null) {
                    $elegido = ['cuenta' => $cta, 'origen' => $origen];
                    break;
                }
            }
            $conceptos[] = ['concepto' => (string) $g['concepto'], 'codigo' => (string) $g['codigo']] + $elegido;
        }
        usort($conceptos, fn($a, $b) => array_search($a['codigo'], self::CONCEPTOS_PROBAR, true) <=> array_search($b['codigo'], self::CONCEPTOS_PROBAR, true));

        return [
            'texto'            => $texto,
            'proveedor'        => $proveedor,
            'proveedor_propio' => (bool) $propias,
            'regla_proveedor'  => $kwp ? ['nombre' => $kwp['nombre'], 'palabra' => $kwp['palabra']] : null,
            'regla_general'    => $kwg ? ['nombre' => $kwg['nombre'], 'palabra' => $kwg['palabra']] : null,
            'regla_general_ignorada' => $kwg && ($propias || $kwp),
            'conceptos'        => $conceptos,
        ];
    }

    // ── Fase 2: sugerencias y alta desde el aviso de asientos pendientes ───────────────────────

    /** Preferencia del usuario con las palabras sugeridas que ocultó (por empresa). */
    private const PREF_MODULO = 'configuracion_contable_palabras';
    private const PREF_CAMPO = '__palabras_ocultas__';

    /** Una palabra tiene cuenta probable si ≥ este % de sus líneas con evidencia ya fue a esa cuenta… */
    public const EVIDENCIA_MIN_PCT = 0.8;
    /** …y son al menos estas líneas. */
    public const EVIDENCIA_MIN_LINEAS = 5;
    /** Palabras por propuesta «con cuenta probable». */
    private const MAX_PALABRAS_PROPUESTA = 10;

    /** Palabras ocultas por el usuario en esta empresa. */
    private function ocultas(int $idUsuario, int $idEmpresa): array
    {
        $prefs = (new \App\Services\UsuarioPreferenciaService(new \App\repositories\UsuarioPreferenciaRepository()))->obtenerPreferencias($idUsuario, $idEmpresa, self::PREF_MODULO);
        $v = $prefs[self::PREF_CAMPO] ?? [];
        return is_array($v) ? array_values(array_filter(array_map('strval', $v))) : [];
    }

    /**
     * Sugerencias de reglas con los datos de ESTA empresa (nunca de otras):
     *  - con_cuenta: palabras agrupadas por la cuenta de Subtotal a la que ya van sus líneas
     *    (ítems configurados, cuentas propias de proveedores, asientos de cuenta única), si esa
     *    cuenta no es la General y reúne ≥ 80 % de las líneas con evidencia (mín. 5 líneas);
     *  - frecuentes: el resto de palabras que se repiten en líneas que hoy van a la General.
     */
    public function sugerencias(int $idEmpresa, int $idUsuario, ?int $anio): array
    {
        $this->exigirTabla();
        $frec = $this->repo->palabrasFrecuentes($idEmpresa, $anio);
        $ocultas = $this->ocultas($idUsuario, $idEmpresa);
        foreach ($ocultas as $w) {
            unset($frec[$w]);
        }

        $repoAp = new AsientoProgramadoRepository();
        $sub = $repoAp->getConceptosPorCodigo(['SUBTOTALFACTURACOMPRA'])['SUBTOTALFACTURACOMPRA'] ?? null;
        $grupos = [];
        if ($sub !== null && $frec) {
            $general = $repoAp->getReglaGeneralPorAsientoTipo($idEmpresa, (int) $sub['id']);
            $idGeneral = (int) ($general['id_cuenta'] ?? 0);
            $cuentas = [];
            foreach ($this->repo->evidenciaCuentas($idEmpresa, array_keys($frec), (int) $sub['id'], $anio) as $w => $ev) {
                arsort($ev['cuentas']);
                $cta = (int) array_key_first($ev['cuentas']);
                $n = (int) reset($ev['cuentas']);
                if ($cta === $idGeneral || $n < self::EVIDENCIA_MIN_LINEAS || $n < $ev['total'] * self::EVIDENCIA_MIN_PCT) {
                    continue;
                }
                if (!array_key_exists($cta, $cuentas)) {
                    $c = $repoAp->getCuentaMovimientoEmpresa($idEmpresa, $cta);
                    $cuentas[$cta] = ($c !== null && AsientoProgramadoService::cuentaCompatible($sub['tipo_cuenta'], $c['codigo'])) ? $c : null;
                }
                if ($cuentas[$cta] === null) {
                    continue;
                }
                $grupos[$cta] ??= ['cuenta' => $cuentas[$cta], 'palabras' => [], 'lineas_evidencia' => 0, 'lineas_cuenta' => 0];
                $grupos[$cta]['palabras'][] = ['palabra' => $w] + $frec[$w];
                $grupos[$cta]['lineas_evidencia'] += $ev['total'];
                $grupos[$cta]['lineas_cuenta'] += $n;
            }
        }

        $conCuenta = [];
        $usadas = [];
        foreach ($grupos as $cta => $g) {
            usort($g['palabras'], static fn(array $a, array $b): int => $b['lineas'] <=> $a['lineas']);
            $g['palabras'] = array_slice($g['palabras'], 0, self::MAX_PALABRAS_PROPUESTA);
            foreach ($g['palabras'] as $p) {
                $usadas[$p['palabra']] = true;
            }
            $conCuenta[] = [
                'id_cuenta' => $cta,
                'cuenta'    => $g['cuenta']['codigo'] . ' - ' . $g['cuenta']['nombre'],
                'nombre'    => mb_substr(trim((string) $g['cuenta']['nombre']), 0, 60, 'UTF-8'),
                'palabras'  => $g['palabras'],
                'lineas'    => array_sum(array_column($g['palabras'], 'lineas')),
                'pct'       => (int) round(100 * $g['lineas_cuenta'] / max(1, $g['lineas_evidencia'])),
            ];
        }
        usort($conCuenta, static fn(array $a, array $b): int => $b['lineas'] <=> $a['lineas']);

        $frecuentes = [];
        foreach ($frec as $w => $x) {
            if (!isset($usadas[$w])) {
                $frecuentes[] = ['palabra' => $w] + $x;
            }
        }
        return ['con_cuenta' => $conCuenta, 'frecuentes' => $frecuentes, 'ocultas' => count($ocultas)];
    }

    /** Oculta (o vuelve a mostrar todas, con $palabra = '') una sugerencia para este usuario. */
    public function ocultarSugerencia(string $palabra, int $idUsuario, int $idEmpresa): void
    {
        $prefs = new \App\Services\UsuarioPreferenciaService(new \App\repositories\UsuarioPreferenciaRepository());
        if (trim($palabra) === '') {
            $prefs->guardarPreferencia($idUsuario, $idEmpresa, self::PREF_MODULO, self::PREF_CAMPO, null);
            return;
        }
        $w = PalabraClave::tokens($palabra)[0] ?? null;
        if ($w === null) {
            throw new Exception('La palabra no es válida.');
        }
        $lista = $this->ocultas($idUsuario, $idEmpresa);
        if (!in_array($w, $lista, true)) {
            $lista[] = $w;
            $prefs->guardarPreferencia($idUsuario, $idEmpresa, self::PREF_MODULO, self::PREF_CAMPO, array_slice($lista, -500));
        }
    }

    /**
     * Regla general de UNA palabra, para el aviso de asientos pendientes. Debe llamarse DENTRO de
     * la transacción del llamador (toma el candado de las reglas de la empresa): reutiliza la regla
     * activa que ya tenga exactamente esa palabra (un reintento no crea otra) o crea «Pollo»
     * («Pollo 2» si el nombre ya está tomado). Devuelve la regla y si se creó.
     *
     * @return array{regla: array, creada: bool}
     */
    public function reglaDePalabraEnTransaccion(string $palabra, int $idEmpresa, int $idUsuario): array
    {
        $this->exigirTabla();
        if (!$this->db->inTransaction()) {
            throw new \LogicException('reglaDePalabraEnTransaccion() requiere una transacción abierta.');
        }
        $p = PalabraClave::limpiar($palabra);
        if ($p === null) {
            throw new Exception('La palabra no es válida.');
        }
        $this->repo->lock($idEmpresa);
        $existente = $this->repo->reglaDePalabraUnica($idEmpresa, $p);
        if ($existente !== null) {
            return ['regla' => $existente, 'creada' => false];
        }
        $base = mb_convert_case(PalabraClave::normalizar($p), MB_CASE_TITLE, 'UTF-8');
        $nombre = $base;
        for ($i = 2; $this->repo->existeNombre($idEmpresa, $nombre, null); $i++) {
            $nombre = "{$base} {$i}";
        }
        $v = $this->preparar(['nombre' => $nombre, 'palabras' => [$p], 'excluir' => [], 'prioridad' => 100], $idEmpresa);
        $id = $this->repo->create($v + ['id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario]);
        $regla = $this->repo->getById($idEmpresa, $id);
        $this->log->registrar($idUsuario, $idEmpresa, 'CREAR REGLA PALABRA CLAVE', 'reglas_palabra_clave', $id,
            null, ($regla ?: []) + ['origen' => 'aviso de asientos pendientes']);
        return ['regla' => $regla, 'creada' => true];
    }

    /**
     * Para el aviso: la regla general activa que hoy toma cada ítem (si la hay). Los ítems que
     * quedan pendientes con una regla así es porque a la regla le falta la cuenta de ese concepto.
     */
    public function reglaGeneralDeItems(int $idEmpresa, array $items): array
    {
        return $this->repo->disponible() ? $this->repo->reglaGeneralDeTextos($idEmpresa, $items) : [];
    }
}
