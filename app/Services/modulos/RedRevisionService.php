<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\RedTarea;
use App\repositories\modulos\RedRevisionRepository;
use InvalidArgumentException;

/**
 * Red Contable — documentos «en revisión» (diseño §7 y §8). Un solo lugar para las reglas
 * que comparten Ingresos y Egresos:
 *
 *  - Lo que se registra en modo tarea nace en_revision: reserva el saldo de lo que cobra o
 *    paga, pero no tiene asiento ni cuenta en bancos ni en reportes hasta que se aprueba.
 *  - Lo decide el servidor (la sesión), nunca el formulario: nadie más puede crear un
 *    documento en_revision.
 *  - En modo tarea solo se edita lo que el miembro registró en ESA tarea y aún no se aprueba.
 *  - Fuera del modo tarea un documento en_revision no se edita, anula ni elimina: lo
 *    resuelve la revisión de la Red (paso 7).
 */
class RedRevisionService
{
    public const ESTADO = 'en_revision';

    private RedRevisionRepository $repo;

    public function __construct(?RedRevisionRepository $repo = null)
    {
        $this->repo = $repo ?? new RedRevisionRepository();
    }

    public static function crear(): self
    {
        return new self();
    }

    public static function esEnRevision(?array $doc): bool
    {
        return ($doc['estado'] ?? null) === self::ESTADO;
    }

    /**
     * Estado con el que se guarda un documento nuevo: en_revision en modo tarea; si no, el
     * que pidió el llamador, salvo en_revision, que fuera del modo tarea no se acepta.
     */
    public static function estadoAlCrear(?string $pedido): string
    {
        if (RedTarea::activa()) {
            return self::ESTADO;
        }
        return ($pedido === null || $pedido === '' || $pedido === self::ESTADO) ? 'registrado' : $pedido;
    }

    /**
     * ¿Se puede modificar este documento? Llamar con el registro ORIGINAL (antes de editar).
     *
     * @param string $tabla ingresos_cabecera | egresos_cabecera
     */
    public function validarEdicion(array $original, string $tabla, int $idRegistro, int $idEmpresa, int $idUsuario): void
    {
        if (RedTarea::activa()) {
            $d = RedTarea::datos();
            $item = self::esEnRevision($original) ? $this->repo->getItemDeRegistro($tabla, $idRegistro, $idEmpresa) : null;
            if ($item === null
                || (int) $item['id_tarea'] !== (int) $d['id']
                || (int) ($original['created_by'] ?? 0) !== $idUsuario
                || !in_array($item['estado_revision'], ['pendiente', 'devuelto'], true)) {
                throw new InvalidArgumentException('En la tarea solo puedes modificar lo que registraste en ella y aún no se revisa.');
            }
            return;
        }
        if (self::esEnRevision($original)) {
            throw new InvalidArgumentException('Este documento lo registró la Red Contable y espera revisión: no se puede modificar hasta que se apruebe o se rechace.');
        }
    }

    /** Anular o eliminar: nunca a un documento en revisión (fuera del flujo de revisión). */
    public static function validarNoEnRevision(?array $doc, string $accion): void
    {
        if (self::esEnRevision($doc)) {
            throw new InvalidArgumentException('Este documento lo registró la Red Contable y espera revisión: no se puede ' . $accion . ' hasta que se apruebe o se rechace.');
        }
    }

    /**
     * Seguimiento automático (diseño §8): lo llama LogSistemaService::registrar() en la misma
     * conexión y transacción del Service. Anota el documento en la tarea cuando, en modo
     * tarea, se crea o modifica un registro de la tabla del trabajo en la empresa de la tarea.
     */
    public function seguir(int $idUsuario, ?int $idEmpresa, string $accion, string $tabla, ?int $idRegistro): void
    {
        $d = RedTarea::datos();
        $t = RedTarea::trabajo();
        if ($d === null || $t === null || $idRegistro === null || $idRegistro <= 0
            || $tabla !== ($t['tabla'] ?? null) || (int) $idEmpresa !== (int) $d['id_empresa']
            || !self::esAccionDeSeguimiento($accion)) {
            return;
        }
        $this->repo->registrarItem((int) $d['id'], (int) $d['id_empresa'], $tabla, $idRegistro, $idUsuario);
    }

    /** CREAR, ACTUALIZAR y sus variantes (ACTUALIZAR_EGRESO…); nunca anular ni eliminar. */
    private static function esAccionDeSeguimiento(string $accion): bool
    {
        return $accion === 'CREAR' || str_starts_with($accion, 'ACTUALIZAR');
    }
}
