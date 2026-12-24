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

    /** ¿El usuario ocultó el ícono de video junto al título de los módulos? (igual en todas sus empresas) */
    public function ocultaIconoVideo(int $idUsuario): bool
    {
        return $idUsuario > 0
            && !empty($this->repository->obtenerPreferencias($idUsuario, self::SIN_EMPRESA, self::MODULO_VIDEOS)['ocultar_icono']);
    }

    public function guardarOcultarIconoVideo(int $idUsuario, bool $ocultar): void
    {
        if ($idUsuario <= 0) {
            throw new \Exception('Usuario inválido');
        }
        $this->repository->guardarPreferencia($idUsuario, self::SIN_EMPRESA, self::MODULO_VIDEOS, 'ocultar_icono', $ocultar ? '1' : '');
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
