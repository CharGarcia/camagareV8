<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * Red Contable — estado del MODO TAREA en la sesión (paso 5 del diseño, §6).
 *
 * Mientras un miembro trabaja una tarea, su sesión apunta a la empresa de la tarea:
 *
 *   $_SESSION['red_tarea']  = id, id_empresa, tipo, seudonimo, identidad_visible, validado_at
 *   $_SESSION['red_previo'] = lo que había antes (id_empresa, ruc_empresa, nivel) para volver
 *
 * Mientras dure, el nivel en sesión es 1: nada concede permisos de administrador dentro de
 * la empresa del cliente. Lo que puede hacer lo deciden RedTareaGuard (controladores y
 * acciones) y Permisos::porRutaEnEmpresa() (permisos de la ruta), ambos desde aquí.
 */
final class RedTarea
{
    public static function activa(): bool
    {
        return !empty($_SESSION['red_tarea']['id']);
    }

    /** @return array{id:int,id_empresa:int,tipo:string,seudonimo:string,acceso_hasta:string,identidad_visible:bool,validado_at:int}|null */
    public static function datos(): ?array
    {
        return self::activa() ? $_SESSION['red_tarea'] : null;
    }

    /** Configuración del trabajo de la tarea activa (ruta, controlador, acciones). */
    public static function trabajo(): ?array
    {
        $d = self::datos();
        return $d ? (RedContadores::MODO_TAREA[$d['tipo']] ?? null) : null;
    }

    /** Página donde se empieza a trabajar. */
    public static function urlInicio(): string
    {
        $t = self::trabajo();
        return rtrim(BASE_URL, '/') . '/' . ($t['ruta'] ?? 'red-contadores');
    }

    /**
     * Entra a la empresa de la tarea. Guarda la sesión previa solo la primera vez (si ya
     * estaba en otra tarea, se vuelve igual a lo que tenía antes de la primera).
     *
     * @param array $t fila validada por RedModoTareaRepository::getTrabajable()
     */
    public static function iniciar(array $t): void
    {
        if (!isset($_SESSION['red_previo'])) {
            $_SESSION['red_previo'] = [
                'id_empresa'  => $_SESSION['id_empresa'] ?? null,
                'ruc_empresa' => $_SESSION['ruc_empresa'] ?? null,
                'nivel'       => $_SESSION['nivel'] ?? 1,
            ];
        }
        $_SESSION['red_tarea'] = [
            'id'                => (int) $t['id'],
            'id_empresa'        => (int) $t['id_empresa'],
            'tipo'              => (string) $t['tipo'],
            'seudonimo'         => (string) $t['seudonimo'],
            'acceso_hasta'      => (string) $t['acceso_hasta'],
            'identidad_visible' => self::identidadVisible($t),
            'validado_at'       => time(),
        ];
        $_SESSION['id_empresa']  = (int) $t['id_empresa'];
        $_SESSION['ruc_empresa'] = (string) $t['empresa_ruc'];
        $_SESSION['nivel']       = 1;
        // Que las revisiones periódicas de AuthMiddleware miren la empresa nueva desde ya.
        unset($_SESSION['_empresa_last_check'], $_SESSION['_iva_temporal_last_check']);
    }

    /** Sale del modo tarea y deja la sesión como estaba antes de entrar. */
    public static function terminar(): void
    {
        $previo = $_SESSION['red_previo'] ?? null;
        unset($_SESSION['red_tarea'], $_SESSION['red_previo'], $_SESSION['_empresa_last_check'], $_SESSION['_iva_temporal_last_check']);
        if ($previo === null) {
            return;
        }
        foreach (['id_empresa', 'ruc_empresa'] as $k) {
            if ($previo[$k] === null) {
                unset($_SESSION[$k]);
            } else {
                $_SESSION[$k] = $previo[$k];
            }
        }
        $_SESSION['nivel'] = $previo['nivel'];
    }

    public static function marcarValidada(): void
    {
        if (self::activa()) {
            $_SESSION['red_tarea']['validado_at'] = time();
        }
    }

    public static function debeRevalidar(): bool
    {
        $d = self::datos();
        return $d !== null && time() - (int) $d['validado_at'] >= RedContadores::MODO_TAREA_REVALIDAR_SEG;
    }

    /**
     * Permisos de una ruta dentro del modo tarea, o null si no aplica (no hay tarea, u otra
     * empresa u otro usuario). Ruta de la tarea: ver, crear y actualizar; nunca eliminar
     * ni «todo» (así cada miembro solo ve en el listado lo que registró él). Crear y
     * actualizar dependen de MODO_TAREA_PUEDE_GUARDAR (activo desde el paso 6). Otra ruta: nada.
     */
    public static function permisosRuta(string $ruta, int $idEmpresa): ?array
    {
        $d = self::datos();
        if ($d === null || $idEmpresa !== (int) $d['id_empresa']) {
            return null;
        }
        $nada = ['ver' => false, 'crear' => false, 'actualizar' => false, 'eliminar' => false, 'todo' => false, 'id_submodulo' => null];
        $t = self::trabajo();
        if ($t === null || trim($ruta, '/') !== $t['ruta']) {
            return $nada;
        }
        $guardar = RedContadores::MODO_TAREA_PUEDE_GUARDAR;
        return ['ver' => true, 'crear' => $guardar, 'actualizar' => $guardar] + $nada;
    }

    /**
     * ¿Puede pasar esta petición? Controladores comunes (panel, Auth, preferencias) sí;
     * del trabajo, solo las acciones de su lista; todo lo demás, no.
     */
    public static function permitePeticion(string $controlador, string $accion): bool
    {
        $libres = RedContadores::MODO_TAREA_CONTROLADORES_LIBRES;
        if (array_key_exists($controlador, $libres)) {
            return $libres[$controlador] === null || in_array($accion, $libres[$controlador], true);
        }
        $t = self::trabajo();
        if ($t === null || strcasecmp($controlador, $t['controlador']) !== 0) {
            return false;
        }
        $acciones = $t['acciones'];
        if (RedContadores::MODO_TAREA_PUEDE_GUARDAR) {
            $acciones = array_merge($acciones, $t['guardar']);
        }
        return in_array($accion, $acciones, true);
    }

    /**
     * ¿El miembro ya conoce a la empresa? (es su contador registrado o la tiene asignada).
     * Se guarda para los avisos y documentos del paso 6; la barra muestra siempre el seudónimo.
     */
    private static function identidadVisible(array $t): bool
    {
        $rucContador = substr(preg_replace('/\D/', '', (string) ($t['ruc_contador'] ?? '')), 0, 10);
        return !empty($t['empresa_asignada'])
            || ($rucContador !== '' && $rucContador === (string) ($t['miembro_cedula'] ?? ''));
    }
}
