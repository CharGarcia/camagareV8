<?php
declare(strict_types=1);

namespace App\repositories;

use App\core\Database;
use PDO;

abstract class BaseRepository
{
    protected PDO $db;
    protected string $table;

    public function __construct(string $table)
    {
        $this->db = Database::getConnection();
        $this->table = $table;
    }

    /**
     * Inicia una transacción.
     */
    /** Hay una transacción abierta en la conexión (propia o de quien llamó al Service). */
    public function enTransaccion(): bool
    {
        return $this->db->inTransaction();
    }

    public function beginTransaction(): bool
    {
        if (!$this->db->inTransaction()) {
            return $this->db->beginTransaction();
        }
        return true;
    }

    /**
     * Confirma una transacción.
     */
    public function commit(): bool
    {
        if ($this->db->inTransaction()) {
            return $this->db->commit();
        }
        return true;
    }

    /**
     * Revierte una transacción.
     */
    public function rollBack(): bool
    {
        if ($this->db->inTransaction()) {
            return $this->db->rollBack();
        }
        return true;
    }

    /**
     * Obtiene el último ID insertado.
     */
    public function lastInsertId(?string $sequence = null): int
    {
        return (int) $this->db->lastInsertId($sequence);
    }

    /** Tope (en días) de un plazo de crédito al calcular un vencimiento: 100 años. */
    public const MAX_DIAS_PLAZO = 36500;

    /**
     * Días de un plazo, acotados a ±MAX_DIAS_PLAZO, para usar en
     * `fecha + INTERVAL '1 day' * (…)`. Un plazo absurdo guardado en un documento
     * (p. ej. un XML de proveedor con la fecha 20261231 en <plazo>) desbordaba el
     * timestamp («SQLSTATE[22008] timestamp out of range») y tumbaba el listado o
     * consulta entera (Dashboard, Cuentas por Cobrar/Pagar). Se calcula en bigint
     * para que `plazo * 365` tampoco desborde el integer.
     */
    protected function sqlDiasAcotados(string $exprDias): string
    {
        $max = self::MAX_DIAS_PLAZO;
        return "LEAST(GREATEST(COALESCE(({$exprDias})::bigint, 0), -{$max}), {$max})";
    }

    /**
     * Aplica filtro de id_empresa y eliminado = false por defecto.
     */
    protected function getBaseWhere(int $idEmpresa, string $alias = '', ?int $idUsuarioFiltro = null, string $userColumn = 'created_by'): string
    {
        $prefix = $alias !== '' ? "{$alias}." : '';
        $where = "WHERE {$prefix}id_empresa = :id_empresa AND {$prefix}eliminado = false";
        if ($idUsuarioFiltro !== null) {
            $where .= " AND {$prefix}{$userColumn} = :id_usuario_filtro";
        }
        return $where;
    }

    /**
     * Condición de rango para Descargas Masivas: por fecha (BETWEEN sobre
     * $colFecha) o por número (BETWEEN sobre $colSecuencial, casteado a
     * entero) — modos EXCLUYENTES, nunca ambos a la vez. El llamador decide
     * el modo pasando uno u otro par de valores; agrega los parámetros
     * necesarios a $params por referencia.
     */
    protected function condicionRangoDescargaMasiva(
        string $prefijo,
        ?string $fechaDesde,
        ?string $fechaHasta,
        ?int $numeroDesde,
        ?int $numeroHasta,
        array &$params,
        string $colFecha = 'fecha_emision',
        string $colSecuencial = 'secuencial'
    ): string {
        if ($numeroDesde !== null && $numeroHasta !== null) {
            $params[':numero_desde'] = $numeroDesde;
            $params[':numero_hasta'] = $numeroHasta;
            return "AND {$prefijo}{$colSecuencial} ~ '^[0-9]+$'
                     AND CAST({$prefijo}{$colSecuencial} AS INTEGER) BETWEEN :numero_desde AND :numero_hasta";
        }
        $params[':desde'] = $fechaDesde;
        $params[':hasta'] = $fechaHasta;
        return "AND {$prefijo}{$colFecha} BETWEEN :desde AND :hasta";
    }

    /**
     * Filtro opcional por cliente/proveedor de Descargas Masivas: $columna es la
     * FK del tercero en la cabecera (p. ej. 'v.id_cliente', 'c.id_proveedor').
     * Sin tercero devuelve '' y no toca $params.
     */
    protected function condicionTerceroDescargaMasiva(string $columna, ?int $idTercero, array &$params): string
    {
        if ($idTercero === null || $idTercero <= 0) {
            return '';
        }
        $params[':id_tercero'] = $idTercero;
        return " AND {$columna} = :id_tercero";
    }

    /**
     * Expone la conexión PDO para uso directo en Services cuando sea necesario.
     */
    /**
     * ¿Existe esta tabla en la base? Sirve para que una función nueva no rompa
     * el módulo cuando el código ya se desplegó pero su SQL todavía no (en este
     * proyecto el SQL se aplica a mano, así que esa ventana existe de verdad).
     *
     * Se resuelve con to_regclass —no lanza si la tabla falta, devuelve NULL—,
     * así que es seguro llamarlo DENTRO de una transacción: una consulta que
     * fallara la abortaría entera (25P02) y arrastraría al resto del flujo.
     * El resultado se cachea por proceso: no tiene sentido preguntarlo en cada
     * poll.
     */
    protected function tablaExiste(string $tabla): bool
    {
        static $cache = [];
        if (isset($cache[$tabla])) {
            return $cache[$tabla];
        }

        try {
            $st = $this->db->prepare("SELECT to_regclass(:t) IS NOT NULL");
            $st->execute([':t' => 'public.' . $tabla]);
            $cache[$tabla] = (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            $cache[$tabla] = false;
        }
        return $cache[$tabla];
    }

    /**
     * ¿Existe esta columna? Mismo propósito y mismas garantías que
     * tablaExiste(): sirve cuando el código nuevo se despliega antes que su SQL,
     * consulta el catálogo (no lanza si falta) y cachea por proceso.
     */
    protected function columnaExiste(string $tabla, string $columna): bool
    {
        static $cache = [];
        $clave = $tabla . '.' . $columna;
        if (isset($cache[$clave])) {
            return $cache[$clave];
        }

        try {
            $st = $this->db->prepare(
                "SELECT 1 FROM information_schema.columns
                 WHERE table_schema = 'public' AND table_name = :t AND column_name = :c"
            );
            $st->execute([':t' => $tabla, ':c' => $columna]);
            $cache[$clave] = (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            $cache[$clave] = false;
        }
        return $cache[$clave];
    }

    /**
     * ¿Existe este índice y el planificador puede usarlo? Mismo propósito que
     * tablaExiste(), para consultas que solo convienen con un índice concreto:
     * un "loose index scan" es instantáneo con su índice y, sin él, relee la
     * tabla entera en cada salto (peor que el DISTINCT al que reemplaza).
     *
     * Exige indisvalid: un CREATE INDEX CONCURRENTLY que falló a mitad deja el
     * índice creado pero inválido, y el planificador lo ignora. Cachea por proceso.
     */
    protected function indiceExiste(string $indice): bool
    {
        static $cache = [];
        if (isset($cache[$indice])) {
            return $cache[$indice];
        }

        try {
            $st = $this->db->prepare(
                "SELECT EXISTS (SELECT 1 FROM pg_index WHERE indexrelid = to_regclass(:i) AND indisvalid)"
            );
            $st->execute([':i' => 'public.' . $indice]);
            $cache[$indice] = (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            $cache[$indice] = false;
        }
        return $cache[$indice];
    }

    /**
     * Capa un valor de texto al largo real de la columna VARCHAR donde se va a
     * guardar.
     *
     * PostgreSQL NO trunca solo (MySQL en modo laxo sí): un string más largo que
     * la columna aborta el INSERT entero con SQLSTATE[22001] "value too long for
     * type character varying(N)". Cuando el dato viene de un tercero —el XML del
     * SRI, una migración, un archivo importado— no hay forma de garantizar su
     * largo, así que el repository lo capa antes de escribir.
     *
     * El largo se lee del catálogo (cacheado por proceso, igual que
     * columnaExiste()) en vez de fijarlo en el código: así el capado sigue al
     * esquema y no queda desfasado cuando el ALTER que ensancha la columna se
     * despliega después que este código. Devuelve el valor intacto si la columna
     * no existe o no tiene límite (text).
     *
     * También descarta los bytes que no forman UTF-8 válido, aunque la columna
     * no tenga límite: PostgreSQL rechaza el INSERT con SQLSTATE[22021] "invalid
     * byte sequence for encoding UTF8" y tumba la operación igual que el
     * truncado. Pasa cuando alguien cortó el texto con substr() —que corta
     * bytes, no caracteres, y parte una tilde a la mitad— o cuando el dato llega
     * de una migración con otra codificación. Vale la pena aquí: el valor nunca
     * debería escribirse con bytes rotos, tenga o no tope la columna.
     */
    public function caparTexto(string $columna, $valor, ?string $tabla = null): ?string
    {
        if ($valor === null) {
            return null;
        }

        $valor = (string) $valor;
        if ($valor === '') {
            return '';
        }

        if (!mb_check_encoding($valor, 'UTF-8')) {
            $limpio = @iconv('UTF-8', 'UTF-8//IGNORE', $valor);   // //IGNORE descarta lo inválido
            if ($limpio !== false) {
                $valor = $limpio;
            }
        }

        $max = $this->longitudMaxima($tabla ?? $this->table, $columna);
        if ($max === null || mb_strlen($valor) <= $max) {
            return $valor;
        }
        return mb_substr($valor, 0, $max);
    }

    /**
     * character_maximum_length de una columna, o null si no aplica (columna de
     * tipo text, numérica o inexistente). Cacheado por proceso; si el catálogo
     * no responde devuelve null, con lo que no se capa nada —el comportamiento
     * de siempre— en vez de recortar por error.
     */
    protected function longitudMaxima(string $tabla, string $columna): ?int
    {
        static $cache = [];
        $clave = $tabla . '.' . $columna;
        if (array_key_exists($clave, $cache)) {
            return $cache[$clave];
        }

        try {
            $st = $this->db->prepare(
                "SELECT character_maximum_length FROM information_schema.columns
                 WHERE table_schema = 'public' AND table_name = :t AND column_name = :c"
            );
            $st->execute([':t' => $tabla, ':c' => $columna]);
            $len = $st->fetchColumn();
            $cache[$clave] = ($len === false || $len === null) ? null : (int) $len;
        } catch (\Throwable $e) {
            $cache[$clave] = null;
        }
        return $cache[$clave];
    }

    public function getDb(): \PDO
    {
        return $this->db;
    }

    /**
     * Método genérico para obtener un registro por ID y empresa.
     */
    public function findById(int $id, int $idEmpresa): ?array
    {
        $sql = "SELECT * FROM {$this->table} WHERE id = :id AND id_empresa = :id_empresa AND eliminado = false";
        $st = $this->db->prepare($sql);
        $st->execute([':id' => $id, ':id_empresa' => $idEmpresa]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
