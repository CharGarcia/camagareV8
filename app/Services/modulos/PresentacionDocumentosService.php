<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\PresentacionAnualRepository;
use App\Rules\modulos\DatosSocietariosRules;
use App\Rules\modulos\PresentacionAnualRules;
use App\Rules\modulos\PresentacionDocumentosRules;
use App\Services\LogSistemaService;
use RuntimeException;

/**
 * Documentos de la presentación anual (Estados Financieros › Presentación anual › Documentos):
 * informe de gerencia, informe del comisario, acta de la junta general y nómina de
 * administradores y socios. Uno por presentación y tipo.
 *
 * «Generar texto base» redacta el documento con los datos pedidos, las cifras de la
 * presentación y los Datos societarios (PresentacionDocumentosPlantillas); después el usuario
 * edita el texto. Solo en borrador; cada escritura va en su transacción y queda en log_sistema.
 */
class PresentacionDocumentosService
{
    public function __construct(
        private PresentacionAnualRepository $repo = new PresentacionAnualRepository(),
        private PresentacionDocumentosRules $rules = new PresentacionDocumentosRules(),
        private PresentacionAnualRules $rulesPresentacion = new PresentacionAnualRules(),
        private PresentacionDocumentosPlantillas $plantillas = new PresentacionDocumentosPlantillas(),
        private LogSistemaService $log = new LogSistemaService(),
        private ?DatosSocietariosService $societarios = null
    ) {
        $this->societarios ??= new DatosSocietariosService();
    }

    public function tablasListas(): bool
    {
        return $this->repo->tablasListas() && $this->repo->documentosListos() && $this->societarios->tablasListas();
    }

    /**
     * Los cuatro documentos de la presentación, con sus datos (o los que se proponen si aún
     * no existe), si aplica (informe del comisario solo si la compañía tiene comisario) y lo
     * que la ventana necesita para pedir los datos (socios activos, destino calculado).
     */
    public function listar(int $idPresentacion, int $idEmpresa): array
    {
        $this->exigirTablas();
        $p = $this->exigirPresentacion($idPresentacion, $idEmpresa);
        $soc = $this->societarios->getDatos($idEmpresa);
        $guardados = [];
        foreach ($this->repo->getDocumentos($idPresentacion, $idEmpresa) as $doc) {
            $doc['datos'] = $this->decodificar($doc['datos']) ?? [];
            $guardados[$doc['tipo']] = $doc;
        }

        $docs = [];
        foreach (PresentacionDocumentosRules::TIPOS as $tipo => $nombre) {
            $g = $guardados[$tipo] ?? null;
            $docs[] = [
                'tipo'        => $tipo,
                'nombre'      => $nombre,
                'aplica'      => $tipo !== 'informe_comisario' || $this->comisarioAplica($soc['ficha']),
                'existe'      => $g !== null,
                'generado_at' => $g['generado_at'] ?? null,
                'updated_at'  => $g['updated_at'] ?? null,
                'datos'       => ($g['datos'] ?? []) + $this->datosDefecto($tipo, (int) $p['anio'], $soc),
                'contenido'   => $g['contenido'] ?? null,
            ];
        }
        return [
            'estado'     => $p['estado'],
            'anio'       => (int) $p['anio'],
            'documentos' => $docs,
            'socios'     => array_values(array_map(static fn (array $s): array => [
                'id' => (int) $s['id'], 'nombre' => $s['nombre'], 'identificacion' => $s['identificacion'],
                'capital' => (float) $s['capital'], 'porcentaje' => $s['porcentaje'],
            ], $this->sociosActivos($soc))),
            'utilidad'   => $this->utilidad($this->cifras($p)),
        ];
    }

    /**
     * Guarda los datos y el texto del documento. $regenerar: el texto se vuelve a redactar con
     * los datos (lo escrito antes se reemplaza); si no, se guarda el texto recibido.
     */
    public function guardar(int $idEmpresa, int $idUsuario, int $idPresentacion, string $tipo, array $in, bool $regenerar): void
    {
        $this->exigirTablas();
        $tipo = $this->rules->normalizarTipo($tipo);

        $this->repo->beginTransaction();
        try {
            $this->repo->lockPresentacion($idPresentacion);
            $p = $this->exigirPresentacion($idPresentacion, $idEmpresa);
            $this->rulesPresentacion->exigirBorrador($p);
            $soc = $this->societarios->getDatos($idEmpresa);
            if ($tipo === 'informe_comisario' && !$this->comisarioAplica($soc['ficha'])) {
                throw new \InvalidArgumentException('La compañía no tiene comisario (Datos societarios). Este informe no aplica.');
            }

            $datosIn = $in['datos'] ?? [];
            if (is_string($datosIn)) {
                $datosIn = json_decode($datosIn, true) ?: [];
            }
            $d = $this->rules->normalizarDatos($tipo, $datosIn, (int) $p['anio'], $this->sociosActivos($soc));
            $cifras = $this->cifras($p);
            // El destino de utilidades se valida siempre: lo usan el informe y el acta.
            $destino = $tipo === 'informe_gerencia' ? $this->rules->destinoUtilidades($this->utilidad($cifras), $d) : null;

            if ($regenerar) {
                $contenido = $this->rulesPresentacion->sanearHtml($this->plantillas->texto($tipo, [
                    'empresa' => (new \App\models\Empresa())->getPorId($idEmpresa) ?? [],
                    'ficha'   => $soc['ficha'] ?? [],
                    'anio'    => (int) $p['anio'],
                    'primer_ejercicio' => PresentacionAnualService::esPrimerEjercicio($p),
                    'cifras'  => $cifras,
                    'datos'   => $d,
                    'destino' => $destino ?? $this->destinoParaActa($idPresentacion, $idEmpresa, $cifras, $soc),
                    'comisario_aplica' => $this->comisarioAplica($soc['ficha']),
                ]));
            } else {
                $contenido = $this->rulesPresentacion->sanearHtml((string) ($in['contenido'] ?? ''));
                if ($contenido === '') {
                    throw new \InvalidArgumentException('El documento no tiene texto. Use «Generar texto base» o escríbalo.');
                }
            }

            $json = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
            $antes = $this->repo->getDocumento($idPresentacion, $tipo, $idEmpresa);
            if ($antes === null) {
                $id = $this->repo->crearDocumento($idEmpresa, $idPresentacion, $tipo, $json, $contenido, $regenerar, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, 'crear', 'ef_presentacion_documentos', $id, null,
                    ['id_presentacion' => $idPresentacion, 'tipo' => $tipo, 'datos' => $d, 'largo_texto' => mb_strlen(strip_tags($contenido))]);
            } else {
                $id = (int) $antes['id'];
                $this->repo->actualizarDocumento($id, $idEmpresa, $json, $contenido, $regenerar, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, $regenerar ? 'generar_texto' : 'actualizar', 'ef_presentacion_documentos', $id,
                    ['datos' => $this->decodificar($antes['datos']), 'largo_texto' => mb_strlen(strip_tags((string) $antes['contenido']))],
                    ['datos' => $d, 'largo_texto' => mb_strlen(strip_tags($contenido))]);
            }
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Todo lo que necesita el PDF de un documento. */
    public function datosPdf(int $idPresentacion, string $tipo, int $idEmpresa): array
    {
        $this->exigirTablas();
        $tipo = $this->rules->normalizarTipo($tipo);
        $p = $this->exigirPresentacion($idPresentacion, $idEmpresa);
        $doc = $this->repo->getDocumento($idPresentacion, $tipo, $idEmpresa);
        if ($doc === null || trim((string) $doc['contenido']) === '') {
            throw new \InvalidArgumentException('Primero genere y guarde el documento.');
        }
        $d = $this->decodificar($doc['datos']) ?? [];
        $soc = $this->societarios->getDatos($idEmpresa);
        $cifras = $this->cifras($p);
        $socios = $this->sociosActivos($soc);
        $empresa = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];

        return [
            'tipo'            => $tipo,
            'titulo'          => PresentacionDocumentosRules::TIPOS[$tipo],
            'presentacion'    => $p,
            'cifras'          => $cifras,
            'contenido'       => (string) $doc['contenido'],
            'datos'           => $d,
            'empresa'         => $empresa,
            'ficha'           => $soc['ficha'] ?? [],
            'socios'          => array_values($socios),
            'administradores' => array_values(array_filter($soc['administradores'], static fn (array $a): bool => $a['estado'] === 'activo')),
            'destino'         => $tipo === 'informe_gerencia'
                ? $this->rules->destinoUtilidades($this->utilidad($cifras), $d)
                : $this->destinoParaActa($idPresentacion, $idEmpresa, $cifras, $soc),
            'firmantes'       => $this->firmantes($tipo, $d, $soc, $empresa, $socios),
        ];
    }

    public function exportarPdf(int $idPresentacion, string $tipo, int $idEmpresa): void
    {
        (new PresentacionDocumentoPdfService())->exportar($this->datosPdf($idPresentacion, $tipo, $idEmpresa));
    }

    // ─── Apoyo ────────────────────────────────────────────────────────────

    /** Datos que se proponen para un documento nuevo. */
    private function datosDefecto(string $tipo, int $anio, array $soc): array
    {
        // Fecha posterior al cierre: hoy si ya pasó; si no, fin de marzo del año siguiente.
        $fecha = date('Y-m-d') > "{$anio}-12-31" ? date('Y-m-d') : ($anio + 1) . '-03-31';
        $d = ['fecha' => $fecha, 'ciudad' => ''];
        $adm = array_values(array_filter($soc['administradores'], static fn (array $a): bool => $a['estado'] === 'activo'));
        $porCargo = static function (string $cargo) use ($adm): ?array {
            foreach ($adm as $a) {
                if ($a['cargo'] === $cargo) return $a;
            }
            return null;
        };
        $rep = $this->representante($soc);

        switch ($tipo) {
            case 'informe_gerencia':
                $d += ['participacion' => 0.0, 'impuesto' => 0.0, 'dividendos' => 0.0,
                       'reserva_pct' => PresentacionDocumentosPlantillas::reservaDefecto($soc['ficha']['tipo_compania'] ?? null)];
                break;
            case 'informe_comisario':
                $c = $porCargo('COMISARIO');
                $d += ['nombre' => $c['nombre'] ?? '', 'identificacion' => $c['identificacion'] ?? ''];
                break;
            case 'acta_junta':
                $d += [
                    'tipo_junta' => 'universal', 'convocatoria' => 'primera', 'hora' => '10:00', 'lugar' => '',
                    'presidente' => ($porCargo('PRESIDENTE') ?? $rep)['nombre'] ?? '',
                    'presidente_id' => ($porCargo('PRESIDENTE') ?? $rep)['identificacion'] ?? '',
                    'secretario' => ($porCargo('SECRETARIO') ?? $porCargo('GERENTE_GENERAL') ?? $rep)['nombre'] ?? '',
                    'secretario_id' => ($porCargo('SECRETARIO') ?? $porCargo('GERENTE_GENERAL') ?? $rep)['identificacion'] ?? '',
                    'asistentes' => array_values(array_map(static fn (array $s): array => ['id_socio' => (int) $s['id'], 'representado_por' => ''], $this->sociosActivos($soc))),
                ];
                break;
        }
        return $d;
    }

    /** El acta usa el destino propuesto en el informe de gerencia (o el de por defecto si aún no existe). */
    private function destinoParaActa(int $idPresentacion, int $idEmpresa, ?array $cifras, array $soc): array
    {
        $g = $this->repo->getDocumento($idPresentacion, 'informe_gerencia', $idEmpresa);
        $d = $g ? ($this->decodificar($g['datos']) ?? []) : [];
        $d += ['reserva_pct' => PresentacionDocumentosPlantillas::reservaDefecto($soc['ficha']['tipo_compania'] ?? null)];
        try {
            return $this->rules->destinoUtilidades($this->utilidad($cifras), $d);
        } catch (\InvalidArgumentException $e) {
            return $this->rules->destinoUtilidades($this->utilidad($cifras), ['reserva_pct' => $d['reserva_pct']]);
        }
    }

    /** @return list<array{cargo:string, nombre:string, id:string, etiqueta:string}> */
    private function firmantes(string $tipo, array $d, array $soc, array $empresa, array $socios): array
    {
        $rep = $this->representante($soc);
        $firmaRep = [
            'cargo'    => $rep ? mb_strtoupper(DatosSocietariosRules::CARGOS[$rep['cargo']] ?? 'Representante legal') : 'REPRESENTANTE LEGAL',
            'nombre'   => $rep['nombre'] ?? (string) ($empresa['nom_rep_legal'] ?? ''),
            'id'       => $rep['identificacion'] ?? (string) ($empresa['ced_rep_legal'] ?? ''),
            'etiqueta' => 'C.I.',
        ];
        switch ($tipo) {
            case 'informe_comisario':
                return [['cargo' => 'COMISARIO', 'nombre' => (string) ($d['nombre'] ?? ''), 'id' => (string) ($d['identificacion'] ?? ''), 'etiqueta' => 'C.I.']];
            case 'acta_junta':
                $f = [
                    ['cargo' => 'PRESIDENTE DE LA JUNTA', 'nombre' => (string) ($d['presidente'] ?? ''), 'id' => (string) ($d['presidente_id'] ?? ''), 'etiqueta' => 'C.I.'],
                    ['cargo' => 'SECRETARIO DE LA JUNTA', 'nombre' => (string) ($d['secretario'] ?? ''), 'id' => (string) ($d['secretario_id'] ?? ''), 'etiqueta' => 'C.I.'],
                ];
                if (($d['tipo_junta'] ?? '') === 'universal') {
                    $rol = ($soc['ficha']['tipo_compania'] ?? '') === 'CIA_LTDA' ? 'SOCIO' : 'ACCIONISTA';
                    foreach ($d['asistentes'] ?? [] as $a) {
                        $s = $socios[(int) $a['id_socio']] ?? null;
                        if ($s === null) continue;
                        $repr = trim((string) ($a['representado_por'] ?? ''));
                        $f[] = ['cargo' => $rol . ($repr !== '' ? ' (p. ' . $repr . ')' : ''), 'nombre' => (string) $s['nombre'],
                                'id' => (string) $s['identificacion'], 'etiqueta' => 'Id.'];
                    }
                }
                return $f;
            default:
                return [$firmaRep];
        }
    }

    private function representante(array $soc): ?array
    {
        foreach ($soc['administradores'] as $a) {
            if ($a['estado'] === 'activo' && !empty($a['es_representante_legal'])) {
                return $a;
            }
        }
        return null;
    }

    /** @return array<int, array> id => socio activo */
    private function sociosActivos(array $soc): array
    {
        $out = [];
        foreach ($soc['socios'] as $s) {
            if ($s['estado'] === 'activo') {
                $out[(int) $s['id']] = $s;
            }
        }
        return $out;
    }

    /** El informe del comisario aplica a las S.A. y a quien marcó «tiene comisario». */
    private function comisarioAplica(?array $ficha): bool
    {
        return !empty($ficha['requiere_comisario']) || ($ficha['tipo_compania'] ?? '') === 'SA';
    }

    private function utilidad(?array $cifras): float
    {
        return (float) ($cifras['eri']['totales']['utilidad_neta'][0] ?? 0);
    }

    private function cifras(array $p): ?array
    {
        return $this->decodificar($p['cifras']);
    }

    private function exigirPresentacion(int $id, int $idEmpresa): array
    {
        $p = $id > 0 ? $this->repo->get($id, $idEmpresa) : null;
        if ($p === null) {
            throw new RuntimeException('La presentación no existe o fue eliminada.');
        }
        return $p;
    }

    private function decodificar(mixed $json): ?array
    {
        if (is_array($json)) {
            return $json;
        }
        $d = $json ? json_decode((string) $json, true) : null;
        return is_array($d) ? $d : null;
    }

    private function exigirTablas(): void
    {
        if (!$this->tablasListas()) {
            throw new RuntimeException('Falta aplicar en la base de datos el script database/2026-12-15_presentacion_documentos.sql.');
        }
    }
}
