<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\PresentacionAdjuntosRepository;
use App\repositories\modulos\PresentacionAnualRepository;
use App\Rules\modulos\PresentacionAdjuntosRules;
use App\Rules\modulos\PresentacionFirmasRules;
use App\Services\LogSistemaService;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/**
 * Entrega de la presentación anual (Estados Financieros › Presentación anual › Entrega;
 * Presentación Supercias, Fase 5): lista de lo que se presenta a la Superintendencia con su
 * estado (generado, firmado, firmas pendientes, falta), adjuntos externos (informe de
 * auditoría externa y otros anexos en PDF) y el ZIP con todo, numerado y con un índice.
 *
 * El ZIP usa la versión firmada de cada documento si se iniciaron las firmas; si no, el PDF
 * se genera en el momento. Solo con la presentación cerrada.
 */
class PresentacionEntregaService
{
    private const DIR = 'presentaciones_adjuntos';
    private const ORDEN = ['estados', 'informe_gerencia', 'informe_comisario', 'acta_junta', 'nomina'];

    public function __construct(
        private PresentacionAdjuntosRepository $repo = new PresentacionAdjuntosRepository(),
        private PresentacionAnualRepository $repoPresentacion = new PresentacionAnualRepository(),
        private PresentacionAdjuntosRules $rules = new PresentacionAdjuntosRules(),
        private LogSistemaService $log = new LogSistemaService(),
        private ?PresentacionAnualService $presentacion = null,
        private ?PresentacionDocumentosService $documentos = null,
        private ?PresentacionFirmasService $firmas = null
    ) {
        $this->presentacion ??= new PresentacionAnualService();
        $this->documentos ??= new PresentacionDocumentosService();
        $this->firmas ??= new PresentacionFirmasService();
    }

    public function tablasListas(): bool
    {
        return $this->repoPresentacion->tablasListas() && $this->repo->tablasListas();
    }

    /**
     * Lista de entrega: cada documento con su estado y los adjuntos.
     * Estados: firmado | firmas_pendientes | sin_firmas (generado, firmas no iniciadas) |
     * falta (aplica y no se ha redactado) | no_aplica | adjunto | opcional.
     */
    public function estado(int $idPresentacion, int $idEmpresa): array
    {
        $this->exigirTablas();
        $p = $this->exigirPresentacion($idPresentacion, $idEmpresa);
        $items = [];
        foreach ($this->documentosEntrega($idPresentacion, $idEmpresa) as $doc => $x) {
            $items[] = ['clave' => $doc, 'nombre' => PresentacionFirmasRules::DOCUMENTOS[$doc]] + $x;
        }
        $adjuntos = array_map(static fn (array $a): array => [
            'id' => (int) $a['id'], 'tipo' => $a['tipo'], 'nombre' => PresentacionAdjuntosRules::TIPOS[$a['tipo']] ?? $a['tipo'],
            'descripcion' => $a['descripcion'], 'archivo' => $a['nombre_original'], 'tamano' => (int) $a['tamano'], 'created_at' => $a['created_at'],
        ], $this->repo->listar($idPresentacion, $idEmpresa));
        $auditoria = array_values(array_filter($adjuntos, static fn (array $a): bool => $a['tipo'] === 'auditoria_externa'))[0] ?? null;
        $items[] = [
            'clave' => 'auditoria_externa', 'nombre' => PresentacionAdjuntosRules::TIPOS['auditoria_externa'],
            'estado' => $auditoria ? 'adjunto' : 'opcional',
            'detalle' => $auditoria ? $auditoria['archivo'] : 'Súbalo si la compañía está obligada a auditoría externa.',
        ];
        return ['estado_presentacion' => $p['estado'], 'anio' => (int) $p['anio'], 'items' => $items, 'adjuntos' => $adjuntos];
    }

    public function subir(int $idEmpresa, int $idUsuario, int $idPresentacion, array $in, ?array $file): array
    {
        $this->exigirTablas();
        $d = $this->rules->normalizar($in, $file);
        $p = $this->exigirPresentacion($idPresentacion, $idEmpresa);
        $rel = self::DIR . '/' . $idEmpresa . '/' . $idPresentacion . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(8)) . '.pdf';
        $abs = MVC_ROOT . '/storage/' . $rel;
        if (!is_dir(dirname($abs)) && !mkdir(dirname($abs), 0775, true) && !is_dir(dirname($abs))) {
            throw new RuntimeException('No se pudo crear la carpeta de los adjuntos.');
        }
        if (!move_uploaded_file($d['tmp'], $abs)) {
            throw new RuntimeException('No se pudo guardar el archivo.');
        }
        $this->repo->beginTransaction();
        try {
            $this->repoPresentacion->lockPresentacion($idPresentacion);
            $reemplazados = $d['tipo'] === 'auditoria_externa'
                ? $this->repo->eliminar($idEmpresa, $idUsuario, null, $idPresentacion, 'auditoria_externa') : 0;
            $id = $this->repo->crear($idEmpresa, $idPresentacion, $d['tipo'], $d['descripcion'], $d['nombre'], $rel,
                hash_file('sha256', $abs), $d['tamano'], $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'subir_adjunto', 'ef_presentacion_adjuntos', $id, null, [
                'id_presentacion' => $idPresentacion, 'anio' => (int) $p['anio'], 'tipo' => $d['tipo'],
                'descripcion' => $d['descripcion'], 'archivo' => $d['nombre'], 'tamano' => $d['tamano'], 'reemplaza' => $reemplazados,
            ]);
            $this->repo->commit();
            return ['id' => $id, 'reemplazados' => $reemplazados];
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            @unlink($abs);
            throw $e;
        }
    }

    public function eliminarAdjunto(int $idEmpresa, int $idUsuario, int $id): int
    {
        $this->exigirTablas();
        $a = $this->exigirAdjunto($id, $idEmpresa);
        $this->repo->beginTransaction();
        try {
            $this->repo->eliminar($idEmpresa, $idUsuario, $id);
            $this->log->registrar($idUsuario, $idEmpresa, 'eliminar', 'ef_presentacion_adjuntos', $id,
                ['tipo' => $a['tipo'], 'descripcion' => $a['descripcion'], 'archivo' => $a['nombre_original']], null);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
        return (int) $a['id_presentacion'];
    }

    /** @return array{contenido:string, nombre:string} */
    public function adjunto(int $id, int $idEmpresa): array
    {
        $this->exigirTablas();
        $a = $this->exigirAdjunto($id, $idEmpresa);
        return ['contenido' => $this->leer($a), 'nombre' => $a['nombre_original']];
    }

    /**
     * Arma el ZIP de entrega en un archivo temporal (quien lo envía lo borra).
     *
     * @return array{ruta:string, nombre:string}
     */
    public function zip(int $idPresentacion, int $idEmpresa, int $idUsuario): array
    {
        $this->exigirTablas();
        $p = $this->exigirPresentacion($idPresentacion, $idEmpresa);
        if ($p['estado'] !== 'cerrada') {
            throw new InvalidArgumentException('Cierre la presentación para descargar el paquete de entrega.');
        }
        $anio = (int) $p['anio'];
        $empresa = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
        $docs = $this->documentosEntrega($idPresentacion, $idEmpresa);

        $tmp = tempnam(sys_get_temp_dir(), 'cmgzip_');
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo ZIP.');
        }
        $indice = [];
        $n = 0;
        try {
            foreach ($docs as $doc => $x) {
                if (!in_array($x['estado'], ['firmado', 'firmas_pendientes', 'sin_firmas'], true)) {
                    continue;
                }
                $pdf = $x['estado'] === 'sin_firmas' ? $this->generarPdf($doc, $idPresentacion, $idEmpresa) : $this->firmas->archivo($idPresentacion, $doc, $idEmpresa)['contenido'];
                $nombre = sprintf('%02d_', ++$n) . $this->slug(PresentacionFirmasRules::DOCUMENTOS[$doc]) . '_' . $anio . ($x['estado'] === 'firmado' ? '_firmado' : '') . '.pdf';
                $zip->addFromString($nombre, $pdf);
                $indice[] = [$nombre, PresentacionFirmasRules::DOCUMENTOS[$doc], $x['detalle']];
            }
            foreach ($this->repo->listar($idPresentacion, $idEmpresa) as $a) {
                $base = $a['tipo'] === 'auditoria_externa' ? 'Informe_de_auditoria_externa' : 'Anexo_' . $this->slug((string) $a['descripcion']);
                $nombre = sprintf('%02d_', ++$n) . $base . '_' . $anio . '.pdf';
                $zip->addFromString($nombre, $this->leer($a));
                $indice[] = [$nombre, PresentacionAdjuntosRules::TIPOS[$a['tipo']] . ($a['descripcion'] ? ': ' . $a['descripcion'] : ''), 'Archivo subido: ' . $a['nombre_original']];
            }
            $zip->addFromString('00_Indice.txt', $this->textoIndice($empresa, $anio, $indice, $docs));
            $zip->close();
        } catch (\Throwable $e) {
            @$zip->close();
            @unlink($tmp);
            throw $e;
        }
        $this->log->registrar($idUsuario, $idEmpresa, 'descargar_zip_entrega', 'ef_presentaciones', $idPresentacion, null,
            ['archivos' => array_column($indice, 0)]);
        return ['ruta' => $tmp, 'nombre' => 'Presentacion_Supercias_' . $anio . '_' . preg_replace('/\D+/', '', (string) ($empresa['ruc'] ?? '')) . '.zip'];
    }

    // ─── Apoyo ────────────────────────────────────────────────────────────

    /**
     * Estado de cada documento que genera el sistema.
     *
     * @return array<string, array{estado:string, detalle:string}>
     */
    private function documentosEntrega(int $idPresentacion, int $idEmpresa): array
    {
        $firmas = null;
        if ($this->firmas->tablasListas()) {
            $firmas = $this->firmas->estado($idPresentacion, $idEmpresa, false);
            if (!$firmas['iniciado']) $firmas = null;
        }
        $redactados = [];
        if ($this->documentos->tablasListas()) {
            foreach ($this->documentos->listar($idPresentacion, $idEmpresa)['documentos'] as $d) {
                $redactados[$d['tipo']] = $d;
            }
        }
        $archivos = $firmas ? array_column($firmas['archivos'], null, 'documento') : [];
        $out = [];
        foreach (self::ORDEN as $doc) {
            if ($doc !== 'estados') {
                $r = $redactados[$doc] ?? null;
                if ($r === null || !$r['aplica']) {
                    $out[$doc] = ['estado' => 'no_aplica', 'detalle' => $r === null ? 'Falta aplicar el SQL de documentos.' : 'La compañía no tiene comisario.'];
                    continue;
                }
                if (!$r['existe']) {
                    $out[$doc] = ['estado' => 'falta', 'detalle' => 'No se ha generado (pestaña Documentos).'];
                    continue;
                }
            }
            if ($firmas === null) {
                $out[$doc] = ['estado' => 'sin_firmas', 'detalle' => 'Generado; firmas no iniciadas.'];
            } elseif (!isset($archivos[$doc])) {
                // Se redactó después de iniciar las firmas: no está en el proceso.
                $out[$doc] = ['estado' => 'sin_firmas', 'detalle' => 'Se generó después de iniciar las firmas: no está firmado.'];
            } else {
                $a = $archivos[$doc];
                if ($a['hechas'] >= $a['requeridas']) {
                    $out[$doc] = ['estado' => 'firmado', 'detalle' => 'Firmado (' . $a['hechas'] . ' de ' . $a['requeridas'] . ').'];
                } else {
                    $pend = [];
                    foreach ($firmas['firmantes'] as $f) {
                        foreach ($f['documentos'] as $fd) {
                            if ($fd['documento'] === $doc && !$fd['firmado']) $pend[] = $f['nombre'];
                        }
                    }
                    $out[$doc] = ['estado' => 'firmas_pendientes', 'detalle' => $a['hechas'] . ' de ' . $a['requeridas'] . ' firmas; falta: ' . implode(', ', $pend) . '.'];
                }
            }
        }
        return $out;
    }

    private function generarPdf(string $doc, int $idPresentacion, int $idEmpresa): string
    {
        if ($doc === 'estados') {
            return (new PresentacionAnualPdfService())->contenido($this->presentacion->datosPdf($idPresentacion, $idEmpresa));
        }
        return (new PresentacionDocumentoPdfService())->contenido($this->documentos->datosPdf($idPresentacion, $doc, $idEmpresa));
    }

    private function textoIndice(array $empresa, int $anio, array $indice, array $docs): string
    {
        $l = [];
        $l[] = 'PRESENTACIÓN DE ESTADOS FINANCIEROS ' . $anio . ' — SUPERINTENDENCIA DE COMPAÑÍAS';
        $l[] = ($empresa['nombre'] ?? '') . ' · RUC ' . ($empresa['ruc'] ?? '');
        $l[] = 'Generado el ' . date('d-m-Y H:i:s');
        $l[] = '';
        $l[] = 'CONTENIDO';
        foreach ($indice as [$archivo, $nombre, $detalle]) {
            $l[] = '- ' . $archivo;
            $l[] = '    ' . $nombre . ' — ' . $detalle;
        }
        $pend = [];
        foreach ($docs as $doc => $x) {
            if (in_array($x['estado'], ['falta', 'firmas_pendientes', 'sin_firmas'], true)) {
                $pend[] = '- ' . PresentacionFirmasRules::DOCUMENTOS[$doc] . ': ' . $x['detalle'];
            }
        }
        if ($pend) {
            $l[] = '';
            $l[] = 'PENDIENTES';
            array_push($l, ...$pend);
        }
        $l[] = '';
        $l[] = 'Los PDF firmados llevan firma electrónica: verifíquelas en Adobe Reader o en el validador de FirmaEC.';
        return implode("\r\n", $l) . "\r\n";
    }

    private function leer(array $a): string
    {
        $abs = MVC_ROOT . '/storage/' . $a['archivo_ruta'];
        $c = is_file($abs) ? file_get_contents($abs) : false;
        if ($c === false) {
            throw new RuntimeException('No se encontró el archivo «' . $a['nombre_original'] . '» en el servidor.');
        }
        if (!hash_equals((string) $a['hash_sha256'], hash('sha256', $c))) {
            throw new RuntimeException('El archivo «' . $a['nombre_original'] . '» no coincide con el que se subió (pudo ser alterado).');
        }
        return $c;
    }

    private function slug(string $t): string
    {
        $t = strtr($t, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N']);
        return mb_substr(trim(preg_replace('/[^A-Za-z0-9]+/', '_', $t) ?? '', '_'), 0, 60) ?: 'documento';
    }

    private function exigirAdjunto(int $id, int $idEmpresa): array
    {
        $a = $id > 0 ? $this->repo->get($id, $idEmpresa) : null;
        if ($a === null) {
            throw new RuntimeException('El adjunto no existe o fue eliminado.');
        }
        return $a;
    }

    private function exigirPresentacion(int $id, int $idEmpresa): array
    {
        $p = $id > 0 ? $this->repoPresentacion->get($id, $idEmpresa) : null;
        if ($p === null) {
            throw new RuntimeException('La presentación no existe o fue eliminada.');
        }
        return $p;
    }

    private function exigirTablas(): void
    {
        if (!$this->tablasListas()) {
            throw new RuntimeException('Falta aplicar en la base de datos el script database/2026-12-15_presentacion_adjuntos.sql.');
        }
    }
}
