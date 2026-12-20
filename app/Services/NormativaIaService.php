<?php
/**
 * Biblioteca GLOBAL de normativa del Asistente IA de Estados Financieros (fase 3).
 *
 * - El nivel 3 sube un PDF o pega el texto (/config/normativa-ia). Se trocea en fragmentos de
 *   ~1.200 caracteres por palabras completas y cada fragmento lleva la referencia detectada
 *   (artículo, sección) para que la cita sea verificable.
 * - La IA solo busca aquí con buscar_normativa y solo puede citar fragmentos que existan y rijan a
 *   la fecha del asiento (fragmentosVigentes): nunca normas «de memoria».
 *
 * Diseño: docs/diseno/asistente-ajustes-eeff.md §6.
 */

declare(strict_types=1);

namespace App\Services;

use App\Rules\NormativaIaRules;
use App\repositories\NormativaIaRepository;

class NormativaIaService
{
    private const TAM_FRAGMENTO = 1200;
    private const SOLAPE = 150;
    private const CARPETA = '/storage/ia_normativa';

    /** Marcos que siempre aplican, además del marco contable (NIIF) de la empresa. */
    private const MARCOS_COMUNES = ['TRIBUTARIO', 'SOCIETARIO', 'OTRO'];

    public function __construct(
        private NormativaIaRepository $repo,
        private LogSistemaService $log,
    ) {
    }

    public static function crear(): self
    {
        return new self(new NormativaIaRepository(), new LogSistemaService());
    }

    public function disponible(): bool
    {
        return $this->repo->disponible();
    }

    public function listar(): array
    {
        return $this->repo->listar();
    }

    public function fragmentos(int $id): array
    {
        return $this->repo->fragmentos($id);
    }

    /**
     * Crea un documento desde un PDF subido o desde el texto pegado, con sus fragmentos.
     * @return array{id:int,fragmentos:int,paginas:?int}
     */
    public function guardar(array $in, ?array $archivo, int $idUsuario): array
    {
        $d = NormativaIaRules::documento($in);
        $pdf = NormativaIaRules::pdf($archivo);
        if ($pdf !== null) {
            $paginas = $this->textoPdf($pdf);
        } else {
            $paginas = [null => NormativaIaRules::contenido((string) ($in['texto'] ?? ''))];
        }
        $trozos = self::trocear($paginas);
        if (!$trozos) {
            throw new \InvalidArgumentException('No se pudo extraer texto del documento. Si es un PDF escaneado, pegue el texto.');
        }

        $nombreArchivo = null;
        $destino = null;
        $propia = !$this->repo->enTransaccion();
        if ($propia) {
            $this->repo->beginTransaction();
        }
        try {
            $id = $this->repo->crearDocumento($d, $idUsuario);
            foreach ($trozos as $i => $t) {
                $this->repo->insertarFragmento($id, $i, $t['pagina'], $t['referencia'], $t['contenido']);
            }
            if ($pdf !== null) {
                $nombreArchivo = $id . '_' . substr(bin2hex(random_bytes(6)), 0, 12) . '.pdf';
                $carpeta = MVC_ROOT . self::CARPETA;
                if (!is_dir($carpeta) && !@mkdir($carpeta, 0775, true) && !is_dir($carpeta)) {
                    throw new \RuntimeException('No se pudo crear la carpeta de la biblioteca de normativa.');
                }
                $destino = $carpeta . '/' . $nombreArchivo;
                if (!(is_uploaded_file($pdf) ? move_uploaded_file($pdf, $destino) : copy($pdf, $destino))) {
                    throw new \RuntimeException('No se pudo guardar el PDF.');
                }
            }
            $numPaginas = $pdf !== null ? count($paginas) : null;
            $this->repo->completarDocumento($id, $nombreArchivo, $numPaginas, count($trozos), $idUsuario);
            $this->log->registrar($idUsuario, null, 'crear', 'ia_normativa_documentos', $id, null,
                $d + ['archivo' => $nombreArchivo, 'paginas' => $numPaginas, 'fragmentos' => count($trozos)]);
            if ($propia) {
                $this->repo->commit();
            }
            return ['id' => $id, 'fragmentos' => count($trozos), 'paginas' => $numPaginas];
        } catch (\Throwable $e) {
            if ($propia) {
                $this->repo->rollBack();
            }
            if ($destino !== null && is_file($destino)) {
                @unlink($destino);
            }
            throw $e;
        }
    }

    /** Baja: el documento deja de citarse (se puede reactivar). */
    public function darDeBaja(int $id, int $idUsuario): void
    {
        $this->cambiarEstado($id, 'baja', $idUsuario);
    }

    public function reactivar(int $id, int $idUsuario): void
    {
        $this->cambiarEstado($id, 'listo', $idUsuario);
    }

    public function eliminar(int $id, int $idUsuario): void
    {
        $this->enTransaccion(function () use ($id, $idUsuario): void {
            $doc = $this->repo->getDocumento($id, true);
            if ($doc === null) {
                throw new \InvalidArgumentException('El documento no existe.');
            }
            $this->repo->eliminar($id, $idUsuario);
            $this->log->registrar($idUsuario, null, 'eliminar', 'ia_normativa_documentos', $id, self::resumen($doc), null);
        });
    }

    /**
     * buscar_normativa: fragmentos vigentes a la fecha, del marco contable de la empresa más los
     * comunes (tributario, societario, otro). Sin marco configurado, se busca en todos.
     */
    public function buscar(string $consulta, string $fecha, ?string $marcoEmpresa, int $limite = 6): array
    {
        $consulta = trim(mb_substr($consulta, 0, 300));
        if ($consulta === '' || !$this->repo->disponible()) {
            return [];
        }
        $marcos = isset(NormativaIaRules::MARCOS[(string) $marcoEmpresa])
            ? array_merge([$marcoEmpresa], self::MARCOS_COMUNES) : [];
        return array_map(fn (array $r) => [
            'id_fragmento' => (int) $r['id'],
            'fuente' => $r['fuente'],
            'documento' => $r['titulo'] . ($r['version'] ? ' (' . $r['version'] . ')' : ''),
            'marco' => NormativaIaRules::MARCOS[$r['marco']] ?? $r['marco'],
            'referencia' => $r['referencia'] ?: ('página ' . ($r['pagina'] ?? '—')),
            'vigencia' => self::vigencia($r),
            'texto' => $r['contenido'],
        ], $this->repo->buscar($consulta, $fecha, $marcos, $limite));
    }

    /**
     * Citas de una propuesta que existen y rigen a la fecha, como se guardan en la propuesta.
     * @param int[] $ids
     */
    public function citasVigentes(array $ids, string $fecha): array
    {
        if (!$this->repo->disponible()) {
            return [];
        }
        return array_map(fn (array $r) => [
            'id' => (int) $r['id'],
            'fuente' => $r['fuente'],
            'documento' => $r['titulo'] . ($r['version'] ? ' (' . $r['version'] . ')' : ''),
            'referencia' => $r['referencia'] ?: ('página ' . ($r['pagina'] ?? '—')),
            'vigencia' => self::vigencia($r),
            'extracto' => trim((string) $r['extracto']),
        ], $this->repo->fragmentosVigentes($ids, $fecha));
    }

    public function hayVigentes(string $fecha): bool
    {
        return $this->repo->disponible() && $this->repo->hayVigentes($fecha);
    }

    /**
     * Trocea el texto (por página) en fragmentos por palabras completas con solape. Cada
     * fragmento lleva la referencia del artículo o sección donde empieza (o la última vista).
     * @param array<int|string,string> $paginas  número de página (o null) → texto
     * @return list<array{pagina:?int,referencia:?string,contenido:string}>
     */
    public static function trocear(array $paginas): array
    {
        $out = [];
        $actual = null;
        foreach ($paginas as $pagina => $texto) {
            $palabras = preg_split('/\s+/u', trim((string) $texto), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $buffer = [];
            $largo = 0;
            $emitir = function (array $b) use (&$out, &$actual, $pagina): void {
                $contenido = implode(' ', $b);
                $refs = self::referencias($contenido);
                // Si el fragmento abre (en su primer tercio) con un artículo/sección, esa es su referencia.
                $ref = $actual;
                if ($refs && $refs[0]['pos'] <= mb_strlen($contenido) / 3) {
                    $ref = $refs[0]['ref'];
                }
                if ($refs) {
                    $actual = end($refs)['ref'];
                }
                $out[] = ['pagina' => $pagina === '' || $pagina === null ? null : (int) $pagina, 'referencia' => $ref ?? $actual, 'contenido' => $contenido];
            };
            foreach ($palabras as $p) {
                $l = mb_strlen($p) + 1;
                if ($largo + $l > self::TAM_FRAGMENTO && $buffer) {
                    $emitir($buffer);
                    $solape = [];
                    $ls = 0;
                    for ($i = count($buffer) - 1; $i >= 0; $i--) {
                        $ls += mb_strlen($buffer[$i]) + 1;
                        if ($ls > self::SOLAPE) {
                            break;
                        }
                        array_unshift($solape, $buffer[$i]);
                    }
                    $buffer = $solape;
                    $largo = $buffer ? mb_strlen(implode(' ', $buffer)) + 1 : 0;
                }
                $buffer[] = $p;
                $largo += $l;
            }
            if ($buffer) {
                $emitir($buffer);
            }
        }
        return $out;
    }

    /**
     * Artículos, secciones, NIC/NIIF y párrafos que aparecen en el texto, en orden.
     * @return list<array{pos:int,ref:string}>
     */
    public static function referencias(string $texto): array
    {
        $patrones = [
            '/\bArt(?:[íi]culo|\.)\s*(\d+(?:\.\d+)?(?:\s*(?:bis|ter|quater))?(?:\s*\.\d+)?)/iu' => 'Art. %s',
            '/\bSecci[óo]n\s+(\d+)/iu' => 'Sección %s',
            '/\b(NIC|NIIF)\s+(\d+)/u' => '%s %s',
            '/\bP[áa]rrafo\s+(\d+(?:\.\d+)*[A-Z]?)/iu' => 'Párrafo %s',
        ];
        $out = [];
        foreach ($patrones as $re => $fmt) {
            if (preg_match_all($re, $texto, $m, PREG_OFFSET_CAPTURE | PREG_SET_ORDER)) {
                foreach ($m as $x) {
                    $vals = array_map(fn ($g) => trim(preg_replace('/\s+/u', ' ', $g[0]) ?? ''), array_slice($x, 1));
                    $out[] = ['pos' => mb_strlen(substr($texto, 0, $x[0][1])), 'ref' => vsprintf($fmt, $vals)];
                }
            }
        }
        usort($out, fn ($a, $b) => $a['pos'] <=> $b['pos']);
        return $out;
    }

    /** @return array<int,string> número de página (desde 1) → texto */
    private function textoPdf(string $ruta): array
    {
        $autoload = MVC_ROOT . '/vendor/autoload.php';
        if (is_file($autoload)) {
            require_once $autoload;
        }
        try {
            $pdf = (new \Smalot\PdfParser\Parser())->parseFile($ruta);
        } catch (\Throwable $e) {
            throw new \InvalidArgumentException('No se pudo leer el PDF: ' . mb_substr($e->getMessage(), 0, 200));
        }
        $paginas = [];
        $total = 0;
        foreach ($pdf->getPages() as $i => $pag) {
            $t = trim((string) $pag->getText());
            if ($t !== '') {
                $paginas[$i + 1] = $t;
                $total += mb_strlen($t);
            }
        }
        if ($total < NormativaIaRules::MIN_TEXTO) {
            throw new \InvalidArgumentException('El PDF no tiene texto que extraer (¿es una imagen escaneada?). Pegue el texto en su lugar.');
        }
        return $paginas;
    }

    private function cambiarEstado(int $id, string $estado, int $idUsuario): void
    {
        $this->enTransaccion(function () use ($id, $estado, $idUsuario): void {
            $doc = $this->repo->getDocumento($id, true);
            if ($doc === null) {
                throw new \InvalidArgumentException('El documento no existe.');
            }
            if ($doc['estado'] === 'error') {
                throw new \InvalidArgumentException('El documento tiene un error de carga: elimínelo y vuelva a subirlo.');
            }
            $this->repo->cambiarEstado($id, $estado, $idUsuario);
            $this->log->registrar($idUsuario, null, $estado === 'baja' ? 'dar_de_baja' : 'reactivar', 'ia_normativa_documentos', $id,
                ['estado' => $doc['estado']], ['estado' => $estado]);
        });
    }

    private function enTransaccion(callable $fn): mixed
    {
        if ($this->repo->enTransaccion()) {
            return $fn();
        }
        $this->repo->beginTransaction();
        try {
            $r = $fn();
            $this->repo->commit();
            return $r;
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    private static function vigencia(array $r): string
    {
        $f = fn ($d) => $d ? date('d-m-Y', strtotime((string) $d)) : null;
        return 'desde ' . $f($r['vigente_desde']) . ($r['vigente_hasta'] ? ' hasta ' . $f($r['vigente_hasta']) : '');
    }

    private static function resumen(array $d): array
    {
        return array_intersect_key($d, array_flip(['titulo', 'fuente', 'marco', 'version', 'vigente_desde', 'vigente_hasta', 'estado', 'fragmentos']));
    }
}
