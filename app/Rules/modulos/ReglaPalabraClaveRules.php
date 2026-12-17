<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\PalabraClave;
use Exception;

/**
 * Validaciones de las reglas por palabra clave (Configuración Contable → compras).
 * Diseño: docs/diseno/reglas-palabra-clave.md.
 */
class ReglaPalabraClaveRules
{
    public const MAX_PALABRAS = 100;

    /**
     * Valida y limpia los datos de una regla. Devuelve
     * {nombre, palabras, excluir, id_proveedor, prioridad} listos para guardar.
     */
    public function validar(array $d): array
    {
        $nombre = trim(preg_replace('/\s+/u', ' ', (string) ($d['nombre'] ?? '')) ?? '');
        if ($nombre === '') {
            throw new Exception('Escriba un nombre para la regla (por ejemplo «Combustibles»).');
        }
        if (mb_strlen($nombre, 'UTF-8') > 120) {
            throw new Exception('El nombre admite hasta 120 caracteres.');
        }

        $palabras = $this->lista((array) ($d['palabras'] ?? []), 'Palabras');
        $excluir  = $this->lista((array) ($d['excluir'] ?? []), 'Excluir');
        if (!$palabras) {
            throw new Exception('Agregue al menos una palabra.');
        }
        $norm = static fn(array $l): array => array_map([PalabraClave::class, 'normalizar'], $l);
        $repetidas = array_intersect($norm($palabras), $norm($excluir));
        if ($repetidas) {
            throw new Exception('«' . reset($repetidas) . '» está a la vez en Palabras y en Excluir.');
        }

        $prioridad = (int) ($d['prioridad'] ?? 100);
        if ($prioridad < 1 || $prioridad > 999) {
            throw new Exception('La prioridad va de 1 a 999 (1 se aplica antes que 2).');
        }
        $idProveedor = (int) ($d['id_proveedor'] ?? 0);

        return [
            'nombre'       => $nombre,
            'palabras'     => $palabras,
            'excluir'      => $excluir,
            'id_proveedor' => $idProveedor > 0 ? $idProveedor : null,
            'prioridad'    => $prioridad,
        ];
    }

    /** Lista de palabras limpia y sin repetidas (sin importar mayúsculas ni tildes). */
    private function lista(array $entrada, string $campo): array
    {
        $out = [];
        $vistas = [];
        foreach ($entrada as $p) {
            $p = trim((string) $p);
            if ($p === '') {
                continue;
            }
            $limpia = PalabraClave::limpiar($p);
            if ($limpia === null) {
                throw new Exception("«{$p}» ({$campo}) no es válida: de 2 a 60 caracteres, letras, números, espacios y . - / &, "
                    . 'y debe empezar y terminar en letra o número.');
            }
            $k = PalabraClave::normalizar($limpia);
            if (isset($vistas[$k])) {
                continue;
            }
            $vistas[$k] = true;
            $out[] = $limpia;
        }
        if (count($out) > self::MAX_PALABRAS) {
            throw new Exception("{$campo} admite hasta " . self::MAX_PALABRAS . ' palabras.');
        }
        return $out;
    }
}
