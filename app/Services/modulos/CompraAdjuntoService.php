<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\core\Database;
use App\repositories\modulos\CompraAdjuntoRepository;
use App\Rules\modulos\CompraAdjuntoRules;
use App\Services\LogSistemaService;

/**
 * Foto o PDF del documento físico de una compra registrada a mano (no trae XML
 * ni RIDE del SRI). Los archivos van a storage/compras_adjuntos/{empresa}/{compra}/
 * con un nombre aleatorio, fuera de public/: solo se sirven por
 * ComprasController::verAdjunto(), con permisos y registros propios.
 *
 * Eliminar es lógico: el archivo se queda en disco (§5, no destructivo).
 */
class CompraAdjuntoService
{
    private CompraAdjuntoRepository $repo;
    private LogSistemaService $log;

    public function __construct(?CompraAdjuntoRepository $repo = null, ?LogSistemaService $log = null)
    {
        $this->repo = $repo ?? new CompraAdjuntoRepository();
        $this->log  = $log ?? new LogSistemaService();
    }

    public function getCompra(int $idCompra, int $idEmpresa): ?array
    {
        return $this->repo->getCompra($idCompra, $idEmpresa);
    }

    public function getAdjunto(int $id, int $idEmpresa): ?array
    {
        return $this->repo->getAdjunto($id, $idEmpresa);
    }

    public function listar(int $idCompra, int $idEmpresa): array
    {
        return $this->repo->listar($idCompra, $idEmpresa);
    }

    /**
     * Ruta absoluta del archivo de un adjunto, o null si ya no está en disco.
     */
    public function rutaArchivo(array $adjunto): ?string
    {
        $rel  = ltrim(str_replace('\\', '/', (string) ($adjunto['ruta'] ?? '')), '/');
        if ($rel === '' || str_contains($rel, '..')) {
            return null;
        }
        $ruta = self::directorioBase() . '/' . $rel;
        return is_file($ruta) ? $ruta : null;
    }

    /**
     * Sube uno o varios archivos ($_FILES normalizado: lista de [name,type,tmp_name,error,size]).
     * Todo o nada: si uno falla, no queda ninguno (ni fila ni archivo).
     *
     * @return int[] ids creados
     */
    public function subir(int $idCompra, int $idEmpresa, int $idUsuario, array $archivos): array
    {
        if (!$archivos) {
            throw new \InvalidArgumentException('Seleccione al menos un archivo.');
        }

        $compra = $this->repo->getCompra($idCompra, $idEmpresa);
        CompraAdjuntoRules::validarCompra($compra);

        // Validar todos antes de mover ninguno.
        $validados = [];
        foreach ($archivos as $f) {
            [$ext, $mime] = CompraAdjuntoRules::validarArchivo($f);
            $validados[]  = [$f, $ext, $mime];
        }

        $db = Database::getConnection();
        $escritos = [];
        $ids      = [];
        $db->beginTransaction();
        try {
            // Candado por compra: dos subidas a la vez no pasan juntas el tope de archivos.
            $db->prepare("SELECT pg_advisory_xact_lock(hashtext('compra_adjuntos:' || :e || ':' || :c))")
               ->execute([':e' => $idEmpresa, ':c' => $idCompra]);

            CompraAdjuntoRules::validarCantidad($this->repo->contar($idCompra, $idEmpresa), count($validados));

            $relDir = $idEmpresa . '/' . $idCompra;
            $dir    = self::directorioBase() . '/' . $relDir;
            if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new \RuntimeException('No se pudo crear la carpeta de adjuntos.');
            }

            foreach ($validados as [$f, $ext, $mime]) {
                $archivo = bin2hex(random_bytes(12)) . '.' . $ext;
                $destino = $dir . '/' . $archivo;
                $tmp     = (string) $f['tmp_name'];
                if (!is_uploaded_file($tmp) || !move_uploaded_file($tmp, $destino)) {
                    throw new \RuntimeException('No se pudo guardar el archivo «' . $f['name'] . '».');
                }
                $escritos[] = $destino;

                $nombre = mb_substr(basename(str_replace('\\', '/', (string) $f['name'])), 0, 200);
                $id = $this->repo->insertar($idCompra, $idEmpresa, $relDir . '/' . $archivo, $nombre, $mime, (int) $f['size'], $idUsuario);
                $ids[] = $id;

                $this->log->registrar($idUsuario, $idEmpresa, 'ADJUNTAR_DOCUMENTO', 'compras_cabecera', $idCompra, null, [
                    'id_adjunto' => $id,
                    'archivo'    => $nombre,
                    'tipo'       => $mime,
                    'tamano'     => (int) $f['size'],
                ]);
            }

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            // La fila no quedó: tampoco debe quedar el archivo huérfano.
            foreach ($escritos as $r) {
                if (is_file($r)) {
                    @unlink($r);
                }
            }
            throw $e;
        }

        return $ids;
    }

    /** Eliminación lógica del adjunto; el archivo queda en disco. */
    public function eliminar(int $idAdjunto, int $idEmpresa, int $idUsuario): void
    {
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $adj = $this->repo->getAdjunto($idAdjunto, $idEmpresa);
            if ($adj === null) {
                throw new \InvalidArgumentException('El archivo no existe o ya fue eliminado.');
            }
            $this->repo->eliminar($idAdjunto, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'QUITAR_DOCUMENTO_ADJUNTO', 'compras_cabecera', (int) $adj['id_compra'], [
                'id_adjunto' => $idAdjunto,
                'archivo'    => $adj['nombre_original'],
            ], null);
            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /** storage/compras_adjuntos: fuera de public/, nunca accesible por URL directa. */
    private static function directorioBase(): string
    {
        return MVC_ROOT . '/storage/compras_adjuntos';
    }
}
