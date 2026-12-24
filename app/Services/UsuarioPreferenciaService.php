<?php

declare(strict_types=1);

namespace App\Services;

use App\repositories\UsuarioPreferenciaRepository;

class UsuarioPreferenciaService
{
    private UsuarioPreferenciaRepository $repository;

    public function __construct(UsuarioPreferenciaRepository $repository)
    {
        $this->repository = $repository;
    }

    public function guardarPreferencia(int $idUsuario, int $idEmpresa, string $modulo, string $campo, $valor): void
    {
        if (trim($modulo) === '' || trim($campo) === '') {
            throw new \Exception("Módulo o campo inválido");
        }
        
        $this->repository->guardarPreferencia($idUsuario, $idEmpresa, $modulo, $campo, $valor);
    }

    public function obtenerPreferencias(int $idUsuario, int $idEmpresa, string $modulo): array
    {
        return $this->repository->obtenerPreferencias($idUsuario, $idEmpresa, $modulo);
    }

    /*
     * ── Menú de módulos: personalización POR USUARIO (igual en todas sus empresas) ──
     * Se guarda en la misma tabla usuarios_preferencias con id_empresa = 0, que
     * significa "del usuario, no de una empresa" (la tabla no tiene FK a empresas).
     * Claves (todas opcionales):
     *   tipo      'horizontal' (por defecto, una fila con flechas) |
     *             'horizontal_filas' (barra horizontal que pasa a una segunda fila
     *             cuando los módulos no caben) | 'vertical'
     *   orden     ids de módulo en el orden elegido; [] = orden original
     *   colapsado sidebar contraído (solo íconos)
     *   inicio    pantalla al ingresar: 'accesos' (por defecto, Inicio con los
     *             accesos frecuentes y el dashboard primero si lo tiene) | 'dashboard'
     */
    public const SIN_EMPRESA = 0;
    public const MODULO_VIDEOS = 'videos_ayuda';
    public const MODULO_MENU = 'menu_usuario';
    public const TIPOS_MENU = ['horizontal', 'horizontal_filas', 'vertical'];

    public function obtenerMenuUsuario(int $idUsuario): array
    {
        if ($idUsuario <= 0) {
            return [];
        }
        $menu = $this->repository->obtenerPreferencias($idUsuario, self::SIN_EMPRESA, self::MODULO_MENU)['menu'] ?? [];
        return is_array($menu) ? $menu : [];
    }

    /**
     * Íconos de video de los módulos que el usuario desactivó (igual en todas sus empresas).
     *
     * @return array{todos:bool,modulos:array<int,string>,aviso_visto:bool} modulos = rutas normalizadas
     */
    public function iconosVideoOcultos(int $idUsuario): array
    {
        $prefs = $idUsuario > 0
            ? $this->repository->obtenerPreferencias($idUsuario, self::SIN_EMPRESA, self::MODULO_VIDEOS)
            : [];
        return [
            'todos'   => !empty($prefs['ocultar_icono']),
            'modulos' => array_values(array_filter((array) ($prefs['modulos_ocultos'] ?? []), 'is_string')),
            'aviso_visto' => !empty($prefs['aviso_visto']),
        ];
    }

    /** El usuario ya vio el globito que presenta el ícono de ayuda: no se repite. */
    public function marcarAvisoVideoVisto(int $idUsuario): void
    {
        if ($idUsuario > 0) {
            $this->repository->guardarPreferencia($idUsuario, self::SIN_EMPRESA, self::MODULO_VIDEOS, 'aviso_visto', '1');
        }
    }

    /** Activa o desactiva el ícono en un módulo (ruta normalizada) o, con '', en todos. */
    public function guardarIconoVideo(int $idUsuario, bool $mostrar, string $ruta = ''): void
    {
        if ($idUsuario <= 0) {
            throw new \Exception('Usuario inválido');
        }
        if ($ruta === '') {
            $campo = 'ocultar_icono';
            $valor = $mostrar ? '' : '1';
        } else {
            $campo = 'modulos_ocultos';
            $valor = array_diff($this->iconosVideoOcultos($idUsuario)['modulos'], [$ruta]);
            if (!$mostrar) {
                $valor[] = $ruta;
            }
            $valor = array_values($valor);
        }
        $this->repository->guardarPreferencia($idUsuario, self::SIN_EMPRESA, self::MODULO_VIDEOS, $campo, $valor);
    }

    /** Mezcla los cambios con lo guardado; ignora claves y valores no válidos. */
    public function guardarMenuUsuario(int $idUsuario, array $cambios): void
    {
        if ($idUsuario <= 0) {
            throw new \Exception('Usuario inválido');
        }
        $menu = $this->obtenerMenuUsuario($idUsuario);

        if (array_key_exists('tipo', $cambios)) {
            $menu['tipo'] = in_array($cambios['tipo'], self::TIPOS_MENU, true) ? $cambios['tipo'] : 'horizontal';
        }
        if (array_key_exists('orden', $cambios) && is_array($cambios['orden'])) {
            $menu['orden'] = array_values(array_unique(array_filter(
                array_map('intval', $cambios['orden']),
                static fn(int $id) => $id > 0
            )));
        }
        if (array_key_exists('inicio', $cambios)) {
            $menu['inicio'] = $cambios['inicio'] === 'dashboard' ? 'dashboard' : 'accesos';
        }
        if (array_key_exists('colapsado', $cambios)) {
            $menu['colapsado'] = filter_var($cambios['colapsado'], FILTER_VALIDATE_BOOLEAN);
        }

        $this->repository->guardarPreferencia($idUsuario, self::SIN_EMPRESA, self::MODULO_MENU, 'menu', $menu);
    }
}
