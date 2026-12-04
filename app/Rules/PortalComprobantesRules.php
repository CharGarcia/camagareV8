<?php
declare(strict_types=1);

namespace App\Rules;

use App\repositories\PortalComprobantesRepository;
use Exception;

/**
 * Validaciones del portal público «Mis comprobantes».
 */
class PortalComprobantesRules
{
    public const MAX_ZIP = 50;

    public static function normalizarIdentificacion(string $v): string
    {
        return strtoupper((string) preg_replace('/[\s.\-]+/', '', trim($v)));
    }

    /** Cédula (10), RUC (13) o pasaporte; nunca consumidor final ni números de relleno. */
    public function validarIdentificacion(string $ident): void
    {
        $msg = 'Escriba su número de cédula (10 dígitos), RUC (13 dígitos) o pasaporte.';
        if ($ident === '' || !preg_match('/^(\d{10}|\d{13}|[A-Z0-9]{5,20})$/', $ident)) {
            throw new Exception($msg);
        }
        // Consumidor final (9999999999999) y números de relleno (todos los dígitos iguales):
        // agrupan documentos de muchas personas distintas.
        if (preg_match('/^(\d)\1+$/', $ident) || str_starts_with($ident, '9999999999')) {
            throw new Exception('Esa identificación no corresponde a una persona o empresa. ' . $msg);
        }
    }

    public function validarFormatoCodigo(string $codigo): void
    {
        if (!preg_match('/^\d{6}$/', $codigo)) {
            throw new Exception('El código tiene 6 dígitos.');
        }
    }

    /**
     * Filtros del listado, saneados: tipo de la lista blanca, fechas Y-m-d, número
     * solo con dígitos, empresa entera. Lo inválido se descarta en silencio.
     *
     * @return array{tipo:string,id_empresa:int,desde:string,hasta:string,q:string,pagina:int}
     */
    public function filtros(array $g): array
    {
        $tipo = (string) ($g['tipo'] ?? '');
        $fecha = static function ($v): string {
            $v = trim((string) $v);
            $d = \DateTime::createFromFormat('Y-m-d', $v);
            return ($d && $d->format('Y-m-d') === $v) ? $v : '';
        };
        $q = (string) preg_replace('/\D+/', '', (string) ($g['q'] ?? ''));
        return [
            'tipo'       => isset(PortalComprobantesRepository::TIPOS[$tipo]) ? $tipo : '',
            'id_empresa' => max(0, (int) ($g['empresa'] ?? 0)),
            'desde'      => $fecha($g['desde'] ?? ''),
            'hasta'      => $fecha($g['hasta'] ?? ''),
            'q'          => substr($q, 0, 49),
            'pagina'     => max(1, min(10000, (int) ($g['pagina'] ?? 1))),
        ];
    }

    /**
     * Selección para el ZIP: lista de "tipo:id" válidos, sin repetidos.
     *
     * @return array<int, array{0:string,1:int}>
     */
    public function seleccionZip(array $docs): array
    {
        $out = [];
        foreach ($docs as $d) {
            if (!is_string($d) || !preg_match('/^([a-z_]+):(\d{1,10})$/', $d, $m)) {
                continue;
            }
            if (isset(PortalComprobantesRepository::TIPOS[$m[1]])) {
                $out[$m[1] . ':' . $m[2]] = [$m[1], (int) $m[2]];
            }
        }
        if (!$out) {
            throw new Exception('Marque al menos un comprobante para descargar.');
        }
        if (count($out) > self::MAX_ZIP) {
            throw new Exception('Puede descargar hasta ' . self::MAX_ZIP . ' comprobantes a la vez.');
        }
        return array_values($out);
    }
}
