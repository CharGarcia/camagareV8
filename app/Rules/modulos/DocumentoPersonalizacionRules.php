<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\PersonalizacionDocumento as P;
use App\Helpers\SriProveedorHelper;
use Exception;

/** Reglas de la personalización del PDF de los documentos (Plantillas PDF → Personalizar…). */
class DocumentoPersonalizacionRules
{
    /** Valida lo que envió el usuario y lo devuelve completo y normalizado. */
    public function normalizar(string $tipo, array $c): array
    {
        $this->tipo($tipo);
        $color = is_scalar($c['color'] ?? '') ? trim((string) ($c['color'] ?? '')) : '?';
        if ($color !== '' && !preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
            throw new Exception('El color no es válido.');
        }

        foreach (is_array($c['columnas'] ?? null) ? $c['columnas'] : [] as $col) {
            $clave = is_array($col) && is_scalar($col['clave'] ?? null) ? (string) $col['clave'] : '';
            $def   = P::TIPOS[$tipo]['columnas'][$clave] ?? null;
            if ($def === null) {
                throw new Exception('Una de las columnas no existe.');
            }
            if ($def['fija'] && empty($col['visible'])) {
                throw new Exception('La columna "' . $def['titulo'] . '" es obligatoria y no se puede ocultar.');
            }
            $this->largo($col['titulo'] ?? '', P::LARGO_COLUMNA, 'El título de la columna "' . $def['titulo'] . '"');
        }

        if (P::avanzado($tipo)) {
            $this->avanzado($c);
        }

        $textos = is_array($c['textos'] ?? null) ? $c['textos'] : [];
        if (count($textos) > P::MAX_TEXTOS) {
            throw new Exception('Puede agregar hasta ' . P::MAX_TEXTOS . ' textos propios.');
        }
        foreach (array_values($textos) as $i => $t) {
            $t = is_array($t) ? $t : [];
            $n = $i + 1;
            $this->largo($t['titulo'] ?? '', P::LARGO_TITULO, "El título del texto {$n}");
            $this->largo($t['mensaje'] ?? '', P::LARGO_MENSAJE, "El contenido del texto {$n}");
        }
        $this->largo($c['qr']['contenido'] ?? '', P::LARGO_QR, 'El enlace del código QR');
        $this->largo($c['qr']['texto'] ?? '', P::LARGO_QR_TEXTO, 'El texto del código QR');

        return P::normalizar($tipo, $c);
    }

    /** Anchos de columna e información adicional que no se imprime. */
    private function avanzado(array $c): void
    {
        $suma = 0.0;
        foreach (is_array($c['columnas'] ?? null) ? $c['columnas'] : [] as $col) {
            $mm = $col['ancho'] ?? 0;
            if ($mm === '' || $mm === null || (is_numeric($mm) && (float) $mm == 0)) {
                continue;
            }
            if (!is_numeric($mm) || $mm < P::COLUMNA_MIN || $mm > P::COLUMNA_MAX) {
                throw new Exception('El ancho de cada columna va de ' . P::COLUMNA_MIN . ' a ' . P::COLUMNA_MAX . ' mm (vacío = automático).');
            }
            $suma += !empty($col['visible']) && $col['clave'] !== 'desc' ? (float) $mm : 0.0;
        }
        $hoja  = is_scalar($c['hoja'] ?? null) && isset(P::HOJAS[(string) $c['hoja']]) ? (string) $c['hoja'] : 'a4';
        $cabe  = P::anchoUtil($hoja) - P::DESCRIPCION_MIN;
        if ($suma > $cabe) {
            throw new Exception("Los anchos elegidos suman {$suma} mm y en esta hoja caben {$cabe} mm (el resto es para la Descripción).");
        }

        $this->largo($c['ocultar_info'] ?? '', P::LARGO_OCULTAR, 'La lista de datos que no se imprimen');
        if (in_array(P::concepto(SriProveedorHelper::CAMPO_NOMBRE), P::conceptosOcultos((string) ($c['ocultar_info'] ?? '')), true)) {
            throw new Exception('«' . SriProveedorHelper::CAMPO_NOMBRE . '» lo exige el SRI y no se puede ocultar.');
        }
    }

    public function tipo(string $tipo): void
    {
        if (!isset(P::TIPOS[$tipo])) {
            throw new Exception('Ese documento no se puede personalizar.');
        }
    }

    private function largo($valor, int $max, string $que): void
    {
        if (!is_scalar($valor)) {
            throw new Exception($que . ' no es válido.');
        }
        if (mb_strlen(trim(str_replace("\r", '', (string) $valor)), 'UTF-8') > $max) {
            throw new Exception($que . " admite hasta {$max} caracteres.");
        }
    }
}
