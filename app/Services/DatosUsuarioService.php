<?php
declare(strict_types=1);

namespace App\Services;

use App\models\Usuario;
use App\repositories\DatosUsuarioRepository;
use App\Rules\DatosUsuarioRules;
use InvalidArgumentException;

/**
 * Actualización de los datos del propio usuario: ventana al ingresar (partials/datos_usuario_modal.php)
 * y «Mi perfil». Lo que ya se resolvió en la sesión no se vuelve a consultar en cada página.
 */
class DatosUsuarioService
{
    private const SESION = 'datos_usuario';   // id del usuario al que ya no se le pide nada en esta sesión

    public function __construct(
        private DatosUsuarioRepository $repo,
        private DatosUsuarioRules $rules,
        private Usuario $usuarios,
        private LogSistemaService $log
    ) {
    }

    public static function crear(): self
    {
        return new self(new DatosUsuarioRepository(), new DatosUsuarioRules(), new Usuario(), new LogSistemaService());
    }

    /** Al iniciar sesión se vuelve a revisar (AuthController). */
    public static function reiniciarSesion(): void
    {
        unset($_SESSION[self::SESION]);
    }

    public function disponible(): bool
    {
        return $this->repo->disponible();
    }

    public function get(int $id): ?array
    {
        return $this->repo->get($id);
    }

    /**
     * Lo que la ventana debe pedir ahora, o null. `posponer` = veces que aún puede pulsar «Más tarde».
     *
     * @return null|array{usuario:array,motivo:string,posponer:int}
     */
    public function pedir(int $id): ?array
    {
        if ($id <= 0 || ($_SESSION[self::SESION] ?? 0) === $id || !$this->repo->disponible()) {
            return null;
        }
        $u = $this->repo->get($id);
        $motivo = $u === null ? '' : DatosUsuarioRules::motivo($u);
        if ($motivo === '') {
            $_SESSION[self::SESION] = $id;
            return null;
        }
        return ['usuario' => $u, 'motivo' => $motivo, 'posponer' => max(0, DatosUsuarioRules::MAX_POSPONER - (int) $u['datos_pospuestos'])];
    }

    public function posponer(int $id): void
    {
        $this->tx(function () use ($id): void {
            $u = $this->exigir($id);
            if (DatosUsuarioRules::motivo($u) !== '') {
                if ((int) $u['datos_pospuestos'] >= DatosUsuarioRules::MAX_POSPONER) {
                    throw new InvalidArgumentException('Ya no se puede dejar para después. Complete sus datos para continuar.');
                }
                $this->repo->posponer($id);
            }
        });
        $_SESSION[self::SESION] = $id;
    }

    /** @param ?string $cedula solo desde «Mi perfil»; null = no cambia (es la credencial de ingreso) */
    public function guardar(int $id, array $datos, ?string $cedula = null): void
    {
        $this->tx(function () use ($id, $datos, $cedula): void {
            $antes = $this->exigir($id);
            $d = $this->rules->validar($datos, DatosUsuarioRules::seLePide($antes));
            // Solo si cambia: un correo repetido de antes no debe impedir completar lo demás.
            if ($d['mail'] !== '' && strcasecmp($d['mail'], trim((string) $antes['mail'])) !== 0 && $this->usuarios->existePorCorreo($d['mail'], $id)) {
                throw new InvalidArgumentException('Ya existe un usuario con ese correo.');
            }
            if ($cedula !== null) {
                $cedula = trim($cedula);
                if ($cedula === '') {
                    throw new InvalidArgumentException('La cédula es obligatoria.');
                }
                if ($cedula === trim((string) $antes['cedula'])) {
                    $cedula = null;
                } elseif (mb_strlen($cedula) > 15) {
                    throw new InvalidArgumentException('La cédula no puede superar los 15 caracteres.');
                } elseif ($this->usuarios->existePorCedula($cedula, $id)) {
                    throw new InvalidArgumentException('Ya existe un usuario con esa cédula.');
                }
            }
            $this->repo->guardar($id, $d, $cedula);
            $this->repo->actualizarSeguimientosAbiertos($id, $d);
            $campos = array_flip(['nombre', 'cedula', 'mail', 'telefono', 'cargo', 'acepta_contacto']);
            $this->log->registrar($id, null, 'ACTUALIZAR_DATOS_PROPIOS', 'usuarios', $id,
                array_intersect_key($antes, $campos), $d + ($cedula !== null ? ['cedula' => $cedula] : []));
            $_SESSION['nombre'] = $d['nombre'];
        });
        $_SESSION[self::SESION] = $id;
    }

    private function exigir(int $id): array
    {
        if (!$this->repo->disponible()) {
            throw new InvalidArgumentException('Falta aplicar la actualización de la base de datos.');
        }
        return $this->repo->get($id, true) ?? throw new InvalidArgumentException('El usuario no existe o está inactivo.');
    }

    private function tx(callable $fn): void
    {
        $propia = !$this->repo->enTransaccion();
        if ($propia) {
            $this->repo->beginTransaction();
        }
        try {
            $fn();
            if ($propia) {
                $this->repo->commit();
            }
        } catch (\Throwable $e) {
            if ($propia) {
                $this->repo->rollBack();
            }
            throw $e;
        }
    }
}
