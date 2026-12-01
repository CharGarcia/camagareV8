<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\Booleano;
use App\Helpers\ConfigEstablecimiento;
use App\repositories\modulos\FacturaVentaRepository;
use App\Rules\modulos\ProformaRules;
use App\Services\LogSistemaService;

/**
 * Ítems libres (líneas sin producto del catálogo) de Proformas y de sus Plantillas,
 * con el mismo criterio que Facturas de Venta:
 *  - Con «Permitir ingreso de registros libremente» (facturacion_libre) activo, cada
 *    línea libre se crea en el catálogo como SERVICIO (código automático S001…, o el que
 *    el usuario escribió en la columna Código) con FacturaVentaRepository::
 *    crearServicioLibre(), y la línea queda apuntando a ese producto.
 *  - Sin el permiso, las líneas libres nuevas se rechazan (ProformaRules::
 *    validarItemsLibres). Las que el documento ya tenía guardadas ($libresPrevios) se
 *    conservan tal cual.
 *
 * Debe llamarse DENTRO de la transacción del guardado del llamador: si algo falla, los
 * servicios creados se revierten junto con el documento.
 */
class ItemsLibresProformaService
{
    private ProformaRules $rules;
    private LogSistemaService $log;
    private ?array $tarifasIva = null;

    public function __construct(?ProformaRules $rules = null, ?LogSistemaService $log = null)
    {
        $this->rules = $rules ?? new ProformaRules();
        $this->log   = $log ?? new LogSistemaService();
    }

    /** Colapsa espacios y saltos de línea a un solo espacio y recorta los extremos. */
    public static function normalizarTexto(string $texto): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $texto));
    }

    /**
     * Descripciones normalizadas de las líneas sin producto (para $libresPrevios).
     * @return string[]
     */
    public static function descripcionesLibres(array $detalles): array
    {
        $out = [];
        foreach ($detalles as $d) {
            if (is_array($d) && empty($d['id_producto'])) {
                $out[] = self::normalizarTexto((string) ($d['descripcion'] ?? ''));
            }
        }
        return $out;
    }

    /**
     * ¿El establecimiento admite ítems libres? $config es la configuración que ya resolvió
     * el llamador; si no trae la clave, se resuelve con $doc (id_establecimiento /
     * id_punto_emision) o, sin ellos, con el primer establecimiento de la empresa.
     */
    public static function facturacionLibre(array $config, int $idEmpresa, array $doc = []): bool
    {
        if (!array_key_exists('facturacion_libre', $config)) {
            $config = ConfigEstablecimiento::paraDocumento($idEmpresa, $doc);
        }
        return Booleano::es($config['facturacion_libre'] ?? false);
    }

    /**
     * @param string[] $libresPrevios descripciones normalizadas de líneas libres ya guardadas
     * @param string   $origen        módulo que crea el servicio (para la auditoría)
     * @return array detalles con las líneas libres resueltas
     */
    public function resolver(array $detalles, bool $libre, int $idEmpresa, int $idUsuario, array $libresPrevios, string $origen): array
    {
        // El concepto libre termina en el nombre del producto del catálogo: sin espacios
        // dobles, extremos ni saltos de línea (mismo criterio que la factura).
        $hayLibres = false;
        foreach ($detalles as &$d) {
            if (!is_array($d) || !empty($d['id_producto'])) continue;
            $d['id_producto'] = null;
            $d['descripcion'] = self::normalizarTexto((string) ($d['descripcion'] ?? ''));
            if ($d['descripcion'] !== '') $hayLibres = true;
        }
        unset($d);
        if (!$hayLibres) {
            return $detalles;
        }

        $errores = $this->rules->validarItemsLibres($detalles, $libre, $libresPrevios);
        if ($errores) {
            throw new \RuntimeException(implode(' | ', $errores));
        }
        if (!$libre) {
            return $detalles; // solo quedan líneas libres heredadas: se guardan tal cual
        }

        $factRepo = new FacturaVentaRepository();
        foreach ($detalles as &$d) {
            if (!is_array($d) || !empty($d['id_producto']) || $d['descripcion'] === '') continue;
            [$pct, $codPct] = $this->tarifaLinea($d);
            $servicio = $factRepo->crearServicioLibre(
                $idEmpresa,
                $idUsuario,
                $d['descripcion'],
                (float) ($d['precio_unitario'] ?? 0),
                $pct,
                $codPct,
                (string) ($d['codigo_principal'] ?? '')
            );
            $d['id_producto']      = $servicio['id'];
            $d['codigo_principal'] = $servicio['codigo'];

            try {
                $this->log->registrar($idUsuario, $idEmpresa, 'crear_servicio_libre', 'productos', $servicio['id'], null, [
                    'codigo' => $servicio['codigo'], 'nombre' => $d['descripcion'], 'origen' => $origen,
                ]);
            } catch (\Throwable $e) { /* log falla silenciosamente */ }
        }
        unset($d);

        return $detalles;
    }

    /**
     * Tarifa de IVA de la línea para el servicio nuevo: la del impuesto calculado
     * (proforma) o, si no viene (plantilla), la de su id_tarifa_iva.
     * @return array{0: ?float, 1: ?string} [porcentaje, codigo_porcentaje SRI]
     */
    private function tarifaLinea(array $d): array
    {
        $imp = is_array($d['impuestos'] ?? null) ? ($d['impuestos'][0] ?? []) : [];
        if ($imp) {
            return [
                isset($imp['tarifa']) ? (float) $imp['tarifa'] : null,
                isset($imp['codigo_porcentaje']) && $imp['codigo_porcentaje'] !== '' ? (string) $imp['codigo_porcentaje'] : null,
            ];
        }
        $idTar = (int) ($d['id_tarifa_iva'] ?? 0);
        if ($idTar > 0) {
            $this->tarifasIva ??= (new \App\models\TarifaIva())->getActivos();
            foreach ($this->tarifasIva as $t) {
                if ((int) $t['id'] === $idTar) {
                    return [(float) ($t['porcentaje_iva'] ?? 0), (string) ($t['codigo'] ?? '') ?: null];
                }
            }
        }
        return [null, null];
    }
}
