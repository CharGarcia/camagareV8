<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\PersonalizacionDocumento as P;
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
