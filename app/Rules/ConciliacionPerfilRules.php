<?php

declare(strict_types=1);

namespace App\Rules;

/**
 * Validaciones del catálogo global de Perfiles de Mapeo de extractos bancarios
 * (config/conciliacion-perfiles), que usa Conciliación de Cobros al subir un extracto.
 */
class ConciliacionPerfilRules
{
    private const CAMPOS_MAPEO_EXCEL_OBLIGATORIOS = ['fecha', 'descripcion', 'monto'];

    public function validarPerfil(array $data): void
    {
        if (empty(trim((string) ($data['nombre_perfil'] ?? '')))) {
            throw new \Exception('Debe indicar un nombre para el perfil.');
        }

        $tipo = strtoupper((string) ($data['tipo_archivo'] ?? ''));
        if (!in_array($tipo, ['EXCEL', 'PDF'], true)) {
            throw new \Exception('El tipo de archivo del perfil debe ser EXCEL o PDF.');
        }

        $mapeo = $data['mapeo_columnas'] ?? null;
        if (!is_array($mapeo) || empty($mapeo)) {
            throw new \Exception('Debe configurar el mapeo de columnas del perfil.');
        }

        if ($tipo === 'EXCEL') {
            foreach (self::CAMPOS_MAPEO_EXCEL_OBLIGATORIOS as $campo) {
                if (!isset($mapeo[$campo]['col']) || !is_numeric($mapeo[$campo]['col'])) {
                    throw new \Exception("Falta indicar en qué columna está el campo \"{$campo}\" del extracto.");
                }
            }
            foreach (['referencia', 'descripcion_extra', 'tipo'] as $campo) {
                if (isset($mapeo[$campo]['col']) && (!is_numeric($mapeo[$campo]['col']) || (int) $mapeo[$campo]['col'] < 0)) {
                    throw new \Exception("La columna del campo \"{$campo}\" no es válida.");
                }
            }
            // Columna de tipo sin valor de crédito (o al revés) no filtraría nada: se exige el par completo.
            $tieneTipo = isset($mapeo['tipo']['col']);
            $tieneCredito = trim((string) ($mapeo['tipo_credito'] ?? '')) !== '';
            if ($tieneTipo !== $tieneCredito) {
                throw new \Exception('Para filtrar solo los créditos indique la columna de tipo y el valor que identifica un crédito (p. ej. "+" o "C").');
            }
            $this->validarSalidas($tipo, $mapeo);
            return;
        }

        // PDF: no hay columnas fijas — un único patrón (regex) reconoce la línea de datos
        // que cierra cada movimiento (ver ConciliacionImportService::parsearPdf).
        $regex = trim((string) ($mapeo['regex_linea'] ?? ''));
        if ($regex === '') {
            throw new \Exception('Debe indicar el patrón (regex) de línea de datos del PDF.');
        }
        if (@preg_match($regex, '') === false) {
            throw new \Exception('El patrón (regex) de línea de datos no es válido.');
        }
        if (!str_contains($regex, '?<fecha>') && !str_contains($regex, "?P<fecha>")) {
            throw new \Exception('El patrón debe incluir el grupo nombrado (?<fecha>...).');
        }
        if (!str_contains($regex, '?<monto>') && !str_contains($regex, "?P<monto>")) {
            throw new \Exception('El patrón debe incluir el grupo nombrado (?<monto>...).');
        }
        // Sección del extracto (opcional): el fin sin inicio no delimitaría nada.
        $seccionInicio = trim((string) ($mapeo['seccion_inicio'] ?? ''));
        $seccionFin = trim((string) ($mapeo['seccion_fin'] ?? ''));
        if ($seccionFin !== '' && $seccionInicio === '') {
            throw new \Exception('Para usar "Sección: termina en" indique también "Sección: empieza en".');
        }
        if (mb_strlen($seccionInicio) > 120 || mb_strlen($seccionFin) > 120) {
            throw new \Exception('El texto de la sección no puede superar 120 caracteres.');
        }
        $this->validarSalidas($tipo, $mapeo);
    }

    /**
     * «Cómo se reconocen las salidas» (opcional; solo lo usa Conciliación Bancaria, ver
     * ConciliacionImportService::MODOS_SALIDAS). Vacío = el formato solo lee créditos.
     */
    private function validarSalidas(string $tipo, array $mapeo): void
    {
        $modo = (string) ($mapeo['modo_salidas'] ?? '');
        if ($modo === '') {
            return;
        }
        if (!in_array($modo, \App\Services\modulos\ConciliacionImportService::MODOS_SALIDAS, true)) {
            throw new \Exception('La forma de reconocer las salidas no es válida.');
        }
        foreach (['debito', 'saldo'] as $campo) {
            if (isset($mapeo[$campo]['col']) && (!is_numeric($mapeo[$campo]['col']) || (int) $mapeo[$campo]['col'] < 0)) {
                throw new \Exception("La columna del campo \"{$campo}\" no es válida.");
            }
        }
        if ($modo === 'columna_debito') {
            if ($tipo !== 'EXCEL') {
                throw new \Exception('"Columnas separadas de débito y crédito" solo aplica a Excel / CSV.');
            }
            if (!isset($mapeo['debito']['col'])) {
                throw new \Exception('Indique en qué columna vienen los débitos (salidas).');
            }
        }
        if ($modo === 'tipo') {
            $regex = (string) ($mapeo['regex_linea'] ?? '');
            $tieneTipo = $tipo === 'EXCEL'
                ? isset($mapeo['tipo']['col'])
                : (str_contains($regex, '?<tipo>') || str_contains($regex, '?P<tipo>'));
            if (!$tieneTipo) {
                throw new \Exception($tipo === 'EXCEL'
                    ? 'Para reconocer las salidas por el tipo indique la columna de tipo.'
                    : 'Para reconocer las salidas por el tipo el patrón debe incluir el grupo (?<tipo>...).');
            }
            if (trim((string) ($mapeo['tipo_credito'] ?? '')) === '' && trim((string) ($mapeo['tipo_debito'] ?? '')) === '') {
                throw new \Exception('Indique el valor del tipo que identifica un crédito o un débito.');
            }
        }
        if ($modo === 'seccion') {
            if ($tipo !== 'PDF') {
                throw new \Exception('"Por secciones del PDF" solo aplica a PDF.');
            }
            if (trim((string) ($mapeo['seccion_inicio'] ?? '')) === '' || trim((string) ($mapeo['seccion_debito_inicio'] ?? '')) === '') {
                throw new \Exception('Indique dónde empieza la sección de créditos y dónde la de débitos.');
            }
            if (mb_strlen((string) ($mapeo['seccion_debito_inicio'] ?? '')) > 250 || mb_strlen((string) ($mapeo['seccion_debito_fin'] ?? '')) > 250) {
                throw new \Exception('El texto de la sección de débitos no puede superar 250 caracteres.');
            }
        }
    }
}
