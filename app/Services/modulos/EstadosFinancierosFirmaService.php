<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\lib\PdfFirmaIncremental;
use App\Rules\modulos\PresentacionFirmasRules;
use App\Services\LogSistemaService;
use App\Services\Sri\FirmadorXmlService;
use App\Services\Sri\SriEnvioService;
use InvalidArgumentException;

/**
 * «PDF firmado» de los reportes de Estados Financieros: firma electrónicamente el PDF en el
 * momento de descargarlo, sin guardarlo. El representante legal firma con la firma electrónica
 * de la empresa (si el certificado es suyo) y el contador con el .p12 que sube en ese momento,
 * que no se conserva. Las reglas del certificado son las de la presentación anual
 * (PresentacionFirmasRules) y cada firma se agrega sin invalidar la anterior.
 */
class EstadosFinancierosFirmaService
{
    public const REPRESENTANTE = 'representante';
    public const CONTADOR = 'contador';

    private const CARGOS = [
        self::REPRESENTANTE => 'Representante legal',
        self::CONTADOR      => 'Contador',
    ];

    public function __construct(
        private PresentacionFirmasRules $rules = new PresentacionFirmasRules(),
        private LogSistemaService $log = new LogSistemaService(),
        private SriEnvioService $sri = new SriEnvioService(),
        private FirmadorXmlService $firmador = new FirmadorXmlService()
    ) {
    }

    /**
     * Quiénes firman y qué falta, para la ventana. $idEmpresaFirma: empresa activa, dueña de la
     * firma electrónica; $empresa: fila de `empresas` del reporte (la que sale en el PDF).
     *
     * @return array<string, array{nombre:string, identificacion:string, problema:?string}>
     */
    public function estado(int $idEmpresaFirma, array $empresa): array
    {
        $out = [];
        foreach (array_keys(self::CARGOS) as $rol) {
            $persona = self::persona($rol, $empresa);
            $problema = null;
            try {
                $this->exigirDatos($rol, $persona);
                if ($rol === self::REPRESENTANTE) {
                    $this->certificadoEmpresa($idEmpresaFirma, $persona);
                }
            } catch (InvalidArgumentException $e) {
                $problema = $e->getMessage();
            }
            $out[$rol] = $persona + ['problema' => $problema];
        }
        return $out;
    }

    /**
     * Abre y valida los certificados antes de generar el reporte, para avisar enseguida.
     *
     * @param array{representante:bool, contador:bool} $firman
     * @param ?array $archivo $_FILES del .p12 del contador
     * @return list<array> firmas listas para firmar()
     */
    public function preparar(int $idEmpresaFirma, array $empresa, array $firman, ?array $archivo, string $clave): array
    {
        $firmas = [];
        foreach (array_keys(self::CARGOS) as $rol) {
            if (empty($firman[$rol])) {
                continue;
            }
            $persona = self::persona($rol, $empresa);
            $this->exigirDatos($rol, $persona);
            $firmas[] = ['rol' => $rol] + $persona + ($rol === self::REPRESENTANTE
                ? $this->certificadoEmpresa($idEmpresaFirma, $persona)
                : $this->certificadoSubido($archivo, $clave, $persona));
        }
        if (!$firmas) {
            throw new InvalidArgumentException('Elija al menos una persona que firme.');
        }
        return $firmas;
    }

    /**
     * Agrega las firmas al PDF, con su sello visible, y deja constancia en la auditoría.
     *
     * @param list<array> $firmas     Salida de preparar()
     * @param array       $posiciones EstadosFinancierosPdfService: rol => {pagina, rect}
     * @param array       $detalle    Datos del reporte para la auditoría
     */
    public function firmar(string $pdf, array $firmas, array $posiciones, string $documento, int $idEmpresa, int $idUsuario, array $detalle): string
    {
        $motor = new PdfFirmaIncremental();
        foreach ($firmas as $f) {
            $pos = $posiciones[$f['rol']] ?? null;
            $pdf = $motor->firmar($pdf, $f['certs']['cert'], $f['certs']['pkey'], $f['certs']['extracerts'] ?? [], [
                'nombre'  => $f['nombre'],
                'razon'   => self::CARGOS[$f['rol']] . ' — ' . $documento,
                'lugar'   => 'Ecuador',
                'campo'   => 'Firma ' . $f['rol'],
                'visible' => $pos ? $pos + ['lineas' => PresentacionFirmasService::lineasSello($f['nombre'], $f['cert'])] : null,
            ]);
        }
        $this->log->registrar($idUsuario, $idEmpresa, 'firmar_pdf', 'estados_financieros', null, null, $detalle + [
            'documento' => $documento,
            'sha256'    => hash('sha256', $pdf),
            'firmas'    => array_map(static fn (array $f): array => [
                'cargo' => self::CARGOS[$f['rol']], 'nombre' => $f['nombre'], 'identificacion' => $f['identificacion'],
                'certificado' => $f['cert']['sujeto'], 'emisor' => $f['cert']['emisor'], 'serie' => $f['cert']['serie'],
            ], $firmas),
        ]);
        return $pdf;
    }

    /** Los mismos datos que imprime el PDF. @return array{nombre:string, identificacion:string} */
    private static function persona(string $rol, array $empresa): array
    {
        [$nombre, $id] = $rol === self::REPRESENTANTE ? ['nom_rep_legal', 'ced_rep_legal'] : ['nombre_contador', 'ruc_contador'];
        return [
            'nombre'         => mb_strtoupper(trim((string) ($empresa[$nombre] ?? ''))),
            'identificacion' => trim((string) ($empresa[$id] ?? '')),
        ];
    }

    private function exigirDatos(string $rol, array $persona): void
    {
        if ($persona['nombre'] === '' || $persona['identificacion'] === '') {
            throw new InvalidArgumentException('Falta el nombre o la identificación del '
                . mb_strtolower(self::CARGOS[$rol]) . '. Complételos en los datos de la empresa.');
        }
    }

    /** @return array{certs:array, cert:array} */
    private function certificadoEmpresa(int $idEmpresa, array $persona): array
    {
        $cfg = $this->sri->getFirmaConfig($idEmpresa);
        if (!$cfg || !is_file((string) $cfg['archivo_path'])) {
            throw new InvalidArgumentException('La empresa no tiene una firma electrónica activa.');
        }
        try {
            $certs = $this->firmador->cargarCertificado((string) $cfg['archivo_path'], (string) $cfg['p12_password']);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('No se pudo abrir la firma electrónica de la empresa. Revísela en los datos de la empresa.');
        }
        return ['certs' => $certs, 'cert' => $this->rules->validarCertificado($certs['cert'], $persona['identificacion'], $persona['nombre'])];
    }

    /** @return array{certs:array, cert:array} */
    private function certificadoSubido(?array $archivo, string $clave, array $persona): array
    {
        $ruta = $this->rules->validarArchivoP12($archivo, $clave);
        try {
            $certs = $this->firmador->cargarCertificado($ruta, $clave);
        } catch (\Throwable $e) {
            throw new InvalidArgumentException('No se pudo abrir la firma del contador: la clave es incorrecta o el archivo no es una firma electrónica.');
        }
        return ['certs' => $certs, 'cert' => $this->rules->validarCertificado($certs['cert'], $persona['identificacion'], $persona['nombre'])];
    }
}
