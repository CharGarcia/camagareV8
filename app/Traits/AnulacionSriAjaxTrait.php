<?php

declare(strict_types=1);

namespace App\Traits;

/**
 * Anulación en el SRI desde el botón Anular (docs/diseno/anulacion-sri-fase1.md): los tres
 * endpoints que usa el JS común public/js/anulacion-sri.js. Lo usan los controladores de
 * módulo (extienden BaseModuloController) cuyo documento tiene un adaptador en
 * SriAnulacionService::documento(). El controlador solo implementa moduloAnulacionSri().
 *
 *   prepararAnulacionAjax      POST id                  → modo del botón (rápido, sin portal)
 *   anularEnSriAjax            POST id, token_guardado, correo_receptor → NDJSON de avance
 *   historialAnulacionSriAjax  GET id                   → solicitudes (pestaña SRI)
 */
trait AnulacionSriAjaxTrait
{
    /** Clave del documento en SriAnulacionService::documento() (p. ej. factura_venta). */
    abstract protected function moduloAnulacionSri(): string;

    // ── Anulación en el SRI desde el botón Anular (docs/diseno/anulacion-sri-fase1.md) ──

    /**
     * Qué hace el botón Anular con esta factura: solo_sistema (como antes) | sri_y_sistema |
     * completar_sistema | sin_permiso_sri | sin_credenciales | en_curso | bloqueado.
     * Rápido: no abre el portal (solo consulta el webservice de autorización).
     */
    public function prepararAnulacionAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');
        $id = (int) ($_POST['id'] ?? 0);
        if (!$id) {
            echo json_encode(['ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }
        session_write_close();
        try {
            $svc = \App\Services\Sri\SriAnulacionService::crear();
            $res = $svc->modo(
                \App\Services\Sri\SriAnulacionService::documento($this->moduloAnulacionSri()),
                $id,
                (int) $_SESSION['id_empresa'],
                (int) $_SESSION['id_usuario'],
                (int) ($_SESSION['nivel'] ?? 1),
                $this->idUsuarioFiltroAnulacion()
            );
            echo json_encode(['ok' => true] + $res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Anula la factura en el SRI y luego en el sistema. Responde en líneas JSON:
     * {type:'progress', pct, message} mientras trabaja y al final {type:'finish', ...}.
     * Sigue aunque el usuario cierre la pestaña: la solicitud tiene que terminar.
     */
    public function anularEnSriAjax(): void
    {
        $this->requireActualizar();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Content-Type: application/json');
            echo json_encode(['type' => 'finish', 'ok' => false, 'mensaje' => 'Método no permitido.']);
            exit;
        }
        $id        = (int) ($_POST['id'] ?? 0);
        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $nivel     = (int) ($_SESSION['nivel'] ?? 1);
        $filtro    = $this->idUsuarioFiltroAnulacion();
        $token     = (string) ($_POST['token_guardado'] ?? '');
        $correo    = trim((string) ($_POST['correo_receptor'] ?? '')) ?: null;
        session_write_close();

        ignore_user_abort(true);
        @set_time_limit(300);
        @ini_set('zlib.output_compression', '0');
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }
        header('Content-Type: application/x-ndjson; charset=utf-8');
        header('Cache-Control: no-cache');
        header('X-Accel-Buffering: no');

        $enviar = function (array $obj): void {
            echo json_encode($obj, JSON_UNESCAPED_UNICODE) . "\n";
            @flush();
        };

        if (!$id) {
            $enviar(['type' => 'finish', 'ok' => false, 'mensaje' => 'ID requerido.']);
            exit;
        }
        try {
            $res = \App\Services\Sri\SriAnulacionService::crear()->solicitar(
                \App\Services\Sri\SriAnulacionService::documento($this->moduloAnulacionSri()),
                $id, $idEmpresa, $idUsuario, $nivel, $filtro, $token, $correo,
                fn(int $pct, string $msg) => $enviar(['type' => 'progress', 'pct' => $pct, 'message' => $msg])
            );
            $enviar(['type' => 'finish'] + $res);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            $enviar(['type' => 'finish', 'ok' => false, 'estado' => 'error', 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Historial de solicitudes de anulación en el SRI de la factura (pestaña SRI). */
    public function historialAnulacionSriAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');
        $id = (int) ($_GET['id'] ?? 0);
        try {
            $svc = \App\Services\Sri\SriAnulacionService::crear();
            $doc = \App\Services\Sri\SriAnulacionService::documento($this->moduloAnulacionSri());
            $idEmpresa = (int) $_SESSION['id_empresa'];
            $filtro = $this->idUsuarioFiltroAnulacion();
            $datos = $svc->exigirRegistroPropio($doc, $id, $idEmpresa, $filtro);
            $rows = $svc->historial($this->moduloAnulacionSri(), $id, $idEmpresa);
            foreach ($rows as &$r) {
                foreach (['created_at', 'enviado_at', 'confirmado_at'] as $c) {
                    $r[$c] = !empty($r[$c]) ? date('d-m-Y H:i:s', strtotime((string) $r[$c])) : '';
                }
            }
            unset($r);
            echo json_encode([
                'ok'          => true,
                'historial'   => $rows,
                'habilitada'  => \App\Services\Sri\SriAnulacionService::habilitacion() !== 'off',
                // ¿El aviso «anulación directa» le sirve a este usuario?
                'puede'       => !empty($this->getPermisos()['actualizar']) && $svc->puedeUsarSri(
                    $doc, $datos, $idEmpresa, (int) $_SESSION['id_usuario'], (int) ($_SESSION['nivel'] ?? 1), $filtro
                ),
                'credenciales'=> (new \App\Rules\SriAnulacionRules())->credencialesUsables(
                    (new \App\models\SriConfigDescarga())->getPorEmpresa((int) $_SESSION['id_empresa'])
                ),
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'historial' => []]);
        }
        exit;
    }

    /** Para anularAjax: lanza Exception si, sin acceso total, el documento lo registró otro usuario. */
    protected function exigirRegistroPropioAnulacion(int $id): void
    {
        \App\Services\Sri\SriAnulacionService::crear()->exigirRegistroPropio(
            \App\Services\Sri\SriAnulacionService::documento($this->moduloAnulacionSri()),
            $id,
            (int) $_SESSION['id_empresa'],
            $this->idUsuarioFiltroAnulacion()
        );
    }

    /** Registros propios (§6): sin acceso total, el id del usuario; con acceso total, null. */
    private function idUsuarioFiltroAnulacion(): ?int
    {
        return empty($this->getPermisos()['todo']) ? (int) $_SESSION['id_usuario'] : null;
    }

}
