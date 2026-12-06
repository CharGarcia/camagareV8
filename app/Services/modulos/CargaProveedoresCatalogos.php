<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\CargaProveedoresRepository;

/**
 * Catálogos de la carga de proveedores (provincias, ciudades, tipos de empresa,
 * bancos, retenciones del SRI y sustentos tributarios) precargados una sola vez
 * y traducidos en ambos sentidos:
 *   - id/código  => texto que se escribe en el Excel (plantilla), y
 *   - texto      => id/código (validador).
 *
 * Que la ida y la vuelta vivan en la misma clase garantiza que una fila
 * descargada y subida sin tocar se resuelva exactamente a los mismos valores.
 */
class CargaProveedoresCatalogos
{
    /** codigo => nombre */
    private array $provinciaNombre = [];
    /** nombre normalizado => codigo */
    private array $provinciaPorNombre = [];
    /** cod_prov|codigo => nombre */
    private array $ciudadNombre = [];
    /** cod_prov => [nombre normalizado => codigo] */
    private array $ciudadPorNombre = [];
    /** cod_prov => [codigo => true] */
    private array $ciudadCodigos = [];

    /** id => ['nombre', 'activo'] */
    private array $tiposEmpresa = [];
    /** nombre normalizado => id */
    private array $tipoEmpresaPorNombre = [];

    /** id => ['nombre', 'activo'] */
    private array $bancos = [];
    /** nombre normalizado => id[] */
    private array $bancoPorNombre = [];

    /**
     * Retenciones por impuesto ('RENTA' | 'IVA'):
     *   [impuesto][id] => ['clave', 'codigo', 'porcentaje', 'concepto', 'activo']
     */
    private array $retenciones = ['RENTA' => [], 'IVA' => []];
    /** [impuesto][clave normalizada] => id */
    private array $retencionPorClave = ['RENTA' => [], 'IVA' => []];
    /** [impuesto][codigo] => id[] */
    private array $retencionPorCodigo = ['RENTA' => [], 'IVA' => []];

    /** id => ['codigo', 'nombre', 'activo'] */
    private array $sustentos = [];
    /** codigo => id */
    private array $sustentoPorCodigo = [];

    public function __construct(CargaProveedoresRepository $repository)
    {
        foreach ($repository->getProvincias() as $p) {
            $codigo = trim((string) $p['codigo']);
            $this->provinciaNombre[$codigo] = trim((string) $p['nombre']);
            $this->provinciaPorNombre[self::normalizar($p['nombre'])] = $codigo;
        }

        foreach ($repository->getCiudades() as $c) {
            $prov   = trim((string) $c['cod_prov']);
            $codigo = trim((string) $c['codigo']);
            $this->ciudadNombre[$prov . '|' . $codigo] = trim((string) $c['nombre']);
            $this->ciudadCodigos[$prov][$codigo] = true;
            $this->ciudadPorNombre[$prov][self::normalizar($c['nombre'])] ??= $codigo;
        }

        foreach ($repository->getTiposEmpresa() as $t) {
            $id = (int) $t['id'];
            $this->tiposEmpresa[$id] = ['nombre' => trim((string) $t['nombre']), 'activo' => self::activo($t['status'] ?? 1)];
            $this->tipoEmpresaPorNombre[self::normalizar($t['nombre'])] ??= $id;
        }

        foreach ($repository->getBancos() as $b) {
            $id = (int) $b['id'];
            $this->bancos[$id] = ['nombre' => trim((string) $b['nombre']), 'activo' => self::activo($b['status'] ?? 1)];
            $this->bancoPorNombre[self::normalizar($b['nombre'])][] = $id;
        }

        $filasRet = $repository->getRetenciones();
        foreach ($filasRet as $r) {
            $this->retencionPorCodigo[$r['impuesto']][(string) $r['codigo']][] = (int) $r['id'];
        }
        foreach ($filasRet as $r) {
            $imp    = $r['impuesto'];
            $id     = (int) $r['id'];
            $codigo = (string) $r['codigo'];
            // Código repetido (p. ej. 411 con 26 conceptos): la clave lleva el id
            // para que cada retención tenga un texto inequívoco.
            $clave = count($this->retencionPorCodigo[$imp][$codigo]) > 1 ? $codigo . '-' . $id : $codigo;
            $this->retenciones[$imp][$id] = [
                'clave'      => $clave,
                'codigo'     => $codigo,
                'porcentaje' => (string) $r['porcentaje'],
                'concepto'   => trim((string) $r['concepto']),
                'activo'     => self::activo($r['status'] ?? 1),
            ];
            $this->retencionPorClave[$imp][self::normalizar($clave)] = $id;
        }

        foreach ($repository->getSustentos() as $s) {
            $id     = (int) $s['id'];
            $codigo = (string) $s['codigo'];
            $this->sustentos[$id] = [
                'codigo' => $codigo,
                'nombre' => trim((string) $s['nombre']),
                'activo' => self::activo($s['status'] ?? 1),
            ];
            $this->sustentoPorCodigo[$codigo] ??= $id;
        }
    }

    /** Mayúsculas, sin tildes y con espacios simples: para comparar nombres. */
    public static function normalizar($texto): string
    {
        return CargaClientesCatalogos::normalizar($texto);
    }

    /** status puede venir como 1/0, true/false o 't'/'f' según la tabla. */
    private static function activo($status): bool
    {
        if (is_bool($status)) {
            return $status;
        }
        $s = strtolower(trim((string) $status));
        return !in_array($s, ['0', 'f', 'false', ''], true);
    }

    // ── Hacia el Excel ───────────────────────────────────────────────────────

    public function nombreProvincia(?string $codigo): string
    {
        $codigo = trim((string) $codigo);
        return $codigo === '' ? '' : ($this->provinciaNombre[$codigo] ?? $codigo);
    }

    public function nombreCiudad(?string $codProv, ?string $codigo): string
    {
        $codigo = trim((string) $codigo);
        if ($codigo === '') {
            return '';
        }
        return $this->ciudadNombre[trim((string) $codProv) . '|' . $codigo] ?? $codigo;
    }

    public function nombreTipoEmpresa(?int $id): string
    {
        return $id ? ($this->tiposEmpresa[$id]['nombre'] ?? '') : '';
    }

    /** Nombre del banco; si hay otro con el mismo nombre, "nombre #id". */
    public function textoBanco(?int $id): string
    {
        if (!$id || !isset($this->bancos[$id])) {
            return '';
        }
        $nombre = $this->bancos[$id]['nombre'];
        $repetido = count($this->bancoPorNombre[self::normalizar($nombre)] ?? []) > 1;
        return $repetido ? $nombre . ' #' . $id : $nombre;
    }

    public function claveRetencion(string $impuesto, ?int $id): string
    {
        return $id ? ($this->retenciones[$impuesto][$id]['clave'] ?? '') : '';
    }

    public function codigoSustento(?int $id): string
    {
        return $id ? ($this->sustentos[$id]['codigo'] ?? '') : '';
    }

    // ── Desde el Excel ───────────────────────────────────────────────────────

    /** @return array{0:?string,1:?string} [codigo, error] */
    public function resolverProvincia(string $texto): array
    {
        if ($texto === '') {
            return [null, null];
        }
        if (isset($this->provinciaNombre[$texto])) {
            return [$texto, null];
        }
        $codigo = $this->provinciaPorNombre[self::normalizar($texto)] ?? null;
        return $codigo !== null
            ? [$codigo, null]
            : [null, 'La PROVINCIA "' . $texto . '" no existe (vea la hoja ' . CargaProveedoresEsquema::HOJA_REF_PROVINCIAS . ').'];
    }

    /** @return array{0:?string,1:?string} [codigo, error] */
    public function resolverCiudad(?string $codProv, string $texto): array
    {
        if ($texto === '') {
            return [null, null];
        }
        if ($codProv === null) {
            return [null, 'Para indicar la CIUDAD también debe indicar la PROVINCIA.'];
        }
        if (isset($this->ciudadCodigos[$codProv][$texto])) {
            return [$texto, null];
        }
        $codigo = $this->ciudadPorNombre[$codProv][self::normalizar($texto)] ?? null;
        return $codigo !== null
            ? [$codigo, null]
            : [null, 'La CIUDAD "' . $texto . '" no pertenece a la provincia '
                . $this->nombreProvincia($codProv) . ' (vea la hoja ' . CargaProveedoresEsquema::HOJA_REF_CIUDADES . ').'];
    }

    /** @return array{0:?int,1:?string} [id, error] */
    public function resolverTipoEmpresa(string $texto): array
    {
        if ($texto === '') {
            return [null, null];
        }
        $id = $this->tipoEmpresaPorNombre[self::normalizar($texto)] ?? null;
        if ($id === null && ctype_digit($texto) && isset($this->tiposEmpresa[(int) $texto])) {
            $id = (int) $texto;
        }
        return $id !== null
            ? [$id, null]
            : [null, 'El TIPO_EMPRESA "' . $texto . '" no existe (vea la hoja ' . CargaProveedoresEsquema::HOJA_REF_TIPOS_EMP . ').'];
    }

    /** @return array{0:?int,1:?string} [id, error] */
    public function resolverBanco(string $texto): array
    {
        if ($texto === '') {
            return [null, null];
        }
        if (preg_match('/#\s*(\d+)\s*$/', $texto, $m) && isset($this->bancos[(int) $m[1]])) {
            return [(int) $m[1], null];
        }
        $ids = $this->bancoPorNombre[self::normalizar($texto)] ?? [];
        if (count($ids) > 1) {
            return [null, 'Hay varios bancos llamados "' . $texto . '". Escríbalo como aparece en la hoja '
                . CargaProveedoresEsquema::HOJA_REF_BANCOS . '.'];
        }
        return $ids
            ? [$ids[0], null]
            : [null, 'El BANCO "' . $texto . '" no existe (vea la hoja ' . CargaProveedoresEsquema::HOJA_REF_BANCOS . ').'];
    }

    /**
     * Acepta la clave de la hoja de referencia ("312", "411-250") o el código
     * del SRI cuando no se repite.
     *
     * @return array{0:?int,1:?string} [id, error]
     */
    public function resolverRetencion(string $impuesto, string $texto): array
    {
        if ($texto === '') {
            return [null, null];
        }
        $columna = $impuesto === 'IVA' ? 'RETENCION_IVA' : 'RETENCION_RENTA';
        $hoja    = $impuesto === 'IVA' ? CargaProveedoresEsquema::HOJA_REF_RET_IVA : CargaProveedoresEsquema::HOJA_REF_RET_RENTA;

        // "312 - Transferencia de bienes…" => "312"
        $limpio = trim((string) preg_replace('/\s+-\s+.*$/u', '', $texto));

        $id = $this->retencionPorClave[$impuesto][self::normalizar($limpio)] ?? null;
        if ($id !== null) {
            return [$id, null];
        }
        $ids = $this->retencionPorCodigo[$impuesto][$limpio] ?? [];
        if (count($ids) > 1) {
            return [null, 'Hay varias ' . $columna . ' con el código ' . $limpio
                . '. Escriba la clave exacta de la hoja ' . $hoja . ' (por ejemplo ' . $limpio . '-' . $ids[0] . ').'];
        }
        return [null, 'La ' . $columna . ' "' . $texto . '" no existe (vea la hoja ' . $hoja . ').'];
    }

    /** @return array{0:?int,1:?string} [id, error] */
    public function resolverSustento(string $texto): array
    {
        if ($texto === '') {
            return [null, null];
        }
        $codigo = null;
        if (preg_match('/^\s*(\d{1,2})\b/', $texto, $m)) {
            $codigo = str_pad($m[1], 2, '0', STR_PAD_LEFT);
        }
        if ($codigo !== null && isset($this->sustentoPorCodigo[$codigo])) {
            return [$this->sustentoPorCodigo[$codigo], null];
        }
        return [null, 'El SUSTENTO_TRIBUTARIO "' . $texto . '" no existe (vea la hoja '
            . CargaProveedoresEsquema::HOJA_REF_SUSTENTOS . ').'];
    }

    // ── Avisos de catálogos inactivos ────────────────────────────────────────

    /** Avisos por elegir un elemento inactivo del catálogo. */
    public function avisosInactivos(array $d): array
    {
        $avisos = [];
        if (!empty($d['id_banco']) && isset($this->bancos[$d['id_banco']]) && !$this->bancos[$d['id_banco']]['activo']) {
            $avisos[] = 'El banco "' . $this->bancos[$d['id_banco']]['nombre'] . '" está inactivo.';
        }
        foreach (['RENTA' => 'id_retencion_renta', 'IVA' => 'id_retencion_iva'] as $imp => $campo) {
            $id = $d[$campo] ?? null;
            if ($id && isset($this->retenciones[$imp][$id]) && !$this->retenciones[$imp][$id]['activo']) {
                $avisos[] = 'La retención de ' . strtolower($imp) . ' ' . $this->retenciones[$imp][$id]['clave'] . ' está inactiva.';
            }
        }
        $id = $d['id_sustento_tributario'] ?? null;
        if ($id && isset($this->sustentos[$id]) && !$this->sustentos[$id]['activo']) {
            $avisos[] = 'El sustento tributario ' . $this->sustentos[$id]['codigo'] . ' está inactivo.';
        }
        return $avisos;
    }

    // ── Para las hojas de referencia ─────────────────────────────────────────

    public function filasProvincias(): array
    {
        $filas = [];
        foreach ($this->provinciaNombre as $codigo => $nombre) {
            $filas[] = [$nombre, (string) $codigo];
        }
        usort($filas, static fn($a, $b) => strcmp($a[0], $b[0]));
        return $filas;
    }

    public function filasCiudades(): array
    {
        $filas = [];
        foreach ($this->ciudadNombre as $clave => $nombre) {
            [$prov, $codigo] = explode('|', $clave, 2);
            $filas[] = [$this->provinciaNombre[$prov] ?? $prov, $nombre, $codigo];
        }
        return $filas;
    }

    public function filasTiposEmpresa(): array
    {
        $filas = [];
        foreach ($this->tiposEmpresa as $t) {
            if ($t['activo']) {
                $filas[] = [$t['nombre']];
            }
        }
        return $filas;
    }

    public function filasBancos(): array
    {
        $filas = [];
        foreach ($this->bancos as $id => $b) {
            if ($b['activo']) {
                $filas[] = [$this->textoBanco($id)];
            }
        }
        return $filas;
    }

    public function filasRetenciones(string $impuesto): array
    {
        $filas = [];
        foreach ($this->retenciones[$impuesto] as $r) {
            if ($r['activo']) {
                $filas[] = [$r['clave'], $r['codigo'], $r['porcentaje'], $r['concepto']];
            }
        }
        usort($filas, static fn($a, $b) => strnatcmp($a[0], $b[0]));
        return $filas;
    }

    public function filasSustentos(): array
    {
        $filas = [];
        foreach ($this->sustentos as $s) {
            if ($s['activo']) {
                $filas[] = [$s['codigo'], $s['nombre']];
            }
        }
        return $filas;
    }
}
