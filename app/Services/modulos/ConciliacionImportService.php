<?php

declare(strict_types=1);

namespace App\Services\modulos;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use App\lib\PdfDescifrado;
use Smalot\PdfParser\Config as PdfConfig;
use Smalot\PdfParser\Parser as PdfParser;

/**
 * Extrae las líneas de movimiento (fecha, descripción, monto, referencia) de un
 * estado de cuenta bancario en Excel/CSV o PDF, según el perfil de mapeo
 * (conciliacion_perfiles.mapeo_columnas). Solo interesan los créditos (dinero
 * que entra a la cuenta) — este módulo concilia cobros de clientes, no todo
 * el movimiento de la cuenta (para eso está Control Bancario).
 *
 * No escribe en base de datos: devuelve un array de filas normalizadas; el
 * llamador (ConciliacionCobrosService) decide cómo persistirlas.
 */
class ConciliacionImportService
{
    /**
     * @return array{filas: array<int, array{fecha:string, descripcion:string, monto:float, referencia:?string}>, total_leidas: int, total_validas: int}
     */
    public function parsear(array $perfil, string $rutaArchivo): array
    {
        $mapeo = $perfil['mapeo_columnas'];
        if (is_string($mapeo)) {
            $mapeo = json_decode($mapeo, true) ?: [];
        }

        $tipoArchivo = strtoupper((string) $perfil['tipo_archivo']);
        $formatoFecha = (string) ($perfil['formato_fecha'] ?? 'd/m/Y');
        $separadorDecimal = (string) ($perfil['separador_decimal'] ?? '.');

        if ($tipoArchivo === 'PDF') {
            $filas = $this->parsearPdf($rutaArchivo, $mapeo, $formatoFecha, $separadorDecimal);
            return ['filas' => $filas, 'total_leidas' => count($filas), 'total_validas' => count($filas)];
        }

        $filasCrudas = $this->extraerFilasExcel($rutaArchivo, (int) ($perfil['fila_inicio'] ?? 0));
        $filas = [];
        foreach ($filasCrudas as $fila) {
            $normalizada = $this->normalizarFilaExcel($fila, $mapeo, $formatoFecha, $separadorDecimal);
            if ($normalizada !== null) {
                $filas[] = $normalizada;
            }
        }

        return ['filas' => $filas, 'total_leidas' => count($filasCrudas), 'total_validas' => count($filas)];
    }

    // ── Entradas Y salidas (Conciliación Bancaria) ───────────────────────────

    /**
     * Cómo distingue el banco las salidas (clave `modo_salidas` del mapeo). Vacío = el perfil
     * solo sirve para leer créditos (Conciliación de Cobros) y no se ofrece en Conciliación
     * Bancaria. Conciliación de Cobros ignora esta clave: parsear() sigue igual.
     *  - signo:          el monto viene negativo en las salidas (-12.50, 12.50- o (12.50)).
     *  - columna_debito: Excel con columnas separadas; `monto` = créditos, `debito` = débitos.
     *  - tipo:           columna (Excel) o grupo (?<tipo>) (PDF) con `tipo_credito` / `tipo_debito`.
     *  - seccion:        PDF por bloques: `seccion_inicio`/`seccion_fin` = créditos y
     *                    `seccion_debito_inicio`/`seccion_debito_fin` = débitos (varios textos con |).
     */
    public const MODOS_SALIDAS = ['signo', 'columna_debito', 'tipo', 'seccion'];

    /** ¿El perfil sabe leer las salidas del extracto? (requisito para Conciliación Bancaria). */
    public static function leeSalidas(array $perfil): bool
    {
        $mapeo = $perfil['mapeo_columnas'] ?? [];
        if (is_string($mapeo)) {
            $mapeo = json_decode($mapeo, true) ?: [];
        }
        return in_array((string) ($mapeo['modo_salidas'] ?? ''), self::MODOS_SALIDAS, true);
    }

    /**
     * Lee TODOS los movimientos del extracto (entradas y salidas) para Conciliación Bancaria.
     * El monto sale con signo: positivo = entra a la cuenta, negativo = sale. `saldo` es el saldo
     * que imprime el banco en esa línea (null si el perfil no lo mapea).
     *
     * @return array{filas: array<int, array{fecha:string, descripcion:string, monto:float, referencia:?string, saldo:?float}>, total_leidas:int, total_validas:int}
     */
    public function parsearMovimientos(array $perfil, string $rutaArchivo): array
    {
        $mapeo = $perfil['mapeo_columnas'];
        if (is_string($mapeo)) {
            $mapeo = json_decode($mapeo, true) ?: [];
        }
        if (!self::leeSalidas(['mapeo_columnas' => $mapeo])) {
            throw new \RuntimeException('Este formato del banco solo lee los créditos. Pida al administrador del sistema que configure cómo se reconocen las salidas.');
        }

        $tipoArchivo = strtoupper((string) $perfil['tipo_archivo']);
        $formatoFecha = (string) ($perfil['formato_fecha'] ?? 'd/m/Y');
        $separadorDecimal = (string) ($perfil['separador_decimal'] ?? '.');

        if ($tipoArchivo === 'PDF') {
            $filas = $this->parsearPdf($rutaArchivo, $mapeo, $formatoFecha, $separadorDecimal, true);
            return ['filas' => $filas, 'total_leidas' => count($filas), 'total_validas' => count($filas)];
        }

        $filasCrudas = $this->extraerFilasExcel($rutaArchivo, (int) ($perfil['fila_inicio'] ?? 0));
        $filas = [];
        foreach ($filasCrudas as $fila) {
            $normalizada = $this->normalizarFilaExcel($fila, $mapeo, $formatoFecha, $separadorDecimal, true);
            if ($normalizada !== null) {
                $filas[] = $normalizada;
            }
        }
        return ['filas' => $filas, 'total_leidas' => count($filasCrudas), 'total_validas' => count($filas)];
    }

    /**
     * Sentido de un movimiento según la columna/grupo de tipo: +1 crédito, -1 débito, 0 = no se
     * reconoce (se descarta). Con solo `tipo_credito` configurado, todo lo demás es débito.
     */
    private function sentidoPorTipo(?string $tipo, array $mapeo): int
    {
        $tipo = mb_strtoupper(trim((string) $tipo));
        $credito = mb_strtoupper(trim((string) ($mapeo['tipo_credito'] ?? '')));
        $debito = mb_strtoupper(trim((string) ($mapeo['tipo_debito'] ?? '')));
        if ($credito !== '' && $tipo === $credito) {
            return 1;
        }
        if ($debito !== '' && $tipo === $debito) {
            return -1;
        }
        if ($debito === '' && $credito !== '' && $tipo !== '') {
            return -1;
        }
        if ($credito === '' && $debito !== '' && $tipo !== '') {
            return 1;
        }
        return 0;
    }

    /** Monto con signo: acepta -12.50, 12.50-, (12.50) y 12.50 CR / DB. */
    private function normalizarMontoConSigno($valor, string $separadorDecimal): ?float
    {
        if ($valor === null) {
            return null;
        }
        if (is_int($valor) || is_float($valor)) {
            return (float) $valor;
        }
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        $negativo = str_starts_with($texto, '-') || str_ends_with($texto, '-')
            || (str_starts_with($texto, '(') && str_ends_with($texto, ')'))
            || preg_match('/\b(DB|DR|D)$/i', $texto) === 1;
        $monto = $this->normalizarMonto(str_replace('-', '', $texto), $separadorDecimal);
        if ($monto === null) {
            return null;
        }
        return $negativo ? -abs($monto) : abs($monto);
    }

    /** ¿La línea contiene alguno de los textos (separados por |)? */
    private function contieneAlguno(string $linea, string $textos): bool
    {
        foreach (explode('|', $textos) as $t) {
            $t = trim($t);
            if ($t !== '' && mb_stripos($linea, $t) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Para el asistente de creación de perfil: primeras filas/líneas crudas del archivo,
     * sin aplicar mapeo (Excel), o TODAS las líneas de texto extraídas (PDF) para que el
     * usuario arme el regex de línea de datos viendo la estructura real del archivo. Si se
     * pasa un regex/tipo de crédito de prueba, también se incluye el resultado de aplicar
     * el parseo completo, para calibrar antes de guardar el perfil.
     *
     * En PDF, $mapeoExcelPrueba puede traer seccion_inicio / seccion_fin para probarlos.
     *
     * @return array{lineas: array, filas_probadas: ?array}
     */
    public function previsualizar(string $rutaArchivo, string $tipoArchivo, int $filaInicio = 0, int $limite = 60, ?string $regexPrueba = null, ?string $tipoCreditoPrueba = null, ?array $mapeoExcelPrueba = null, string $formatoFecha = 'd/m/Y', string $separadorDecimal = '.'): array
    {
        if (strtoupper($tipoArchivo) === 'PDF') {
            // En PDF se muestran todas las líneas (hasta 400): el usuario necesita ver los
            // títulos de sección y la estructura completa para armar el patrón.
            $lineas = array_slice($this->extraerLineasPdf($rutaArchivo), 0, max($limite, 400));

            $filasProbadas = null;
            if ($regexPrueba !== null && trim($regexPrueba) !== '') {
                try {
                    // Con «cómo se reconocen las salidas» configurado, la prueba muestra entradas
                    // y salidas (monto con signo), igual que las leerá Conciliación Bancaria.
                    $mapeoPdf = array_merge($mapeoExcelPrueba ?? [], [
                        'regex_linea' => $regexPrueba,
                        'tipo_credito' => $tipoCreditoPrueba,
                    ]);
                    $filasProbadas = $this->parsearPdf(
                        $rutaArchivo, $mapeoPdf, $formatoFecha, $separadorDecimal,
                        self::leeSalidas(['mapeo_columnas' => $mapeoPdf])
                    );
                } catch (\Throwable $e) {
                    $filasProbadas = ['error' => $e->getMessage()];
                }
            }

            return ['lineas' => $lineas, 'filas_probadas' => $filasProbadas];
        }

        $filas = $this->extraerFilasExcel($rutaArchivo, $filaInicio);

        // Con las columnas obligatorias indicadas, se aplica el mapeo completo (mismo algoritmo
        // que parsear()) para que el usuario vea qué movimientos se importarían.
        $filasProbadas = null;
        if ($mapeoExcelPrueba !== null && isset($mapeoExcelPrueba['fecha']['col'], $mapeoExcelPrueba['descripcion']['col'], $mapeoExcelPrueba['monto']['col'])) {
            $filasProbadas = [];
            $todos = self::leeSalidas(['mapeo_columnas' => $mapeoExcelPrueba]);
            foreach ($filas as $fila) {
                $normalizada = $this->normalizarFilaExcel($fila, $mapeoExcelPrueba, $formatoFecha, $separadorDecimal, $todos);
                if ($normalizada !== null) {
                    $filasProbadas[] = $normalizada;
                }
            }
        }

        return ['lineas' => array_slice($filas, 0, $limite), 'filas_probadas' => $filasProbadas];
    }

    /**
     * Analiza un PDF de muestra y propone un patrón (regex) de línea de datos, sin que el
     * usuario tenga que escribirlo a mano. Es "mejor esfuerzo": busca qué formato de fecha
     * aparece de forma consistente, clasifica los tokens que vienen después de la fecha en
     * cada línea (número → posible documento, una letra → posible tipo, formato de dinero →
     * monto/saldo, el resto → texto libre a saltar), encuentra la estructura que más se repite
     * y arma el regex con eso. Al final valida el patrón candidato contra el archivo real
     * (mismo algoritmo de producción) para reportar cuántas líneas reconoció.
     *
     * @return array{regex_linea: ?string, formato_fecha: ?string, separador_decimal: ?string, confianza: int, total_lineas_leidas: int, mensaje: string}
     */
    public function sugerirRegexPdf(string $rutaArchivo): array
    {
        $lineas = $this->extraerLineasPdf($rutaArchivo);
        if (empty($lineas)) {
            return $this->sugerenciaVacia(0, 'El PDF no tiene texto extraíble (¿es un escaneo/imagen? en ese caso no se puede detectar nada automáticamente).');
        }

        $meses = '(?:ene|feb|mar|abr|may|jun|jul|ago|sep|set|oct|nov|dic|jan|apr|aug|dec)[a-z]*\.?';
        $patronesFecha = [
            'd/m/Y' => '/\d{2}\/\d{2}\/\d{4}/',
            'Y-m-d' => '/\d{4}-\d{2}-\d{2}/',
            'd-m-Y' => '/\d{2}-\d{2}-\d{4}/',
            // "Nov 5" sin año (Produbanco): el año se toma de la fecha de corte del extracto.
            'M j' => '/(?<![A-Za-z])' . $meses . '\s+\d{1,2}(?!\d)(?!\s*[\/\-]\d|\s+\d{4}(?!\d))/i',
        ];
        // Pieza del patrón final para cada formato (sin delimitadores ni banderas).
        $piezasFecha = [
            'd/m/Y' => '\d{2}\/\d{2}\/\d{4}',
            'Y-m-d' => '\d{4}-\d{2}-\d{2}',
            'd-m-Y' => '\d{2}-\d{2}-\d{4}',
            'M j' => '[A-Za-z]{3,10}\.?\s+\d{1,2}',
        ];

        $mejorFormato = null;
        $mejorConteo = 0;
        $mejorRegexFecha = null;
        foreach ($patronesFecha as $formato => $regexFecha) {
            $conteo = 0;
            foreach ($lineas as $linea) {
                if (preg_match($regexFecha, $linea) === 1) {
                    $conteo++;
                }
            }
            if ($conteo > $mejorConteo) {
                $mejorConteo = $conteo;
                $mejorFormato = $formato;
                $mejorRegexFecha = $regexFecha;
            }
        }

        if ($mejorConteo < 3 || $mejorRegexFecha === null) {
            return $this->sugerenciaVacia(count($lineas), 'No se detectó un patrón de fecha consistente en el PDF; arma el patrón manualmente.');
        }

        // Clasifica, en cada línea con fecha, los tokens que vienen DESPUÉS de la fecha.
        $lineasClasificadas = [];
        foreach ($lineas as $linea) {
            if (preg_match($mejorRegexFecha, $linea, $m, PREG_OFFSET_CAPTURE) !== 1) {
                continue;
            }
            $finFecha = $m[0][1] + strlen($m[0][0]);
            $cola = trim(substr($linea, $finFecha));
            if ($cola === '') {
                continue;
            }
            [$firma, $clases] = $this->clasificarTokens(preg_split('/\s+/', $cola));
            $lineasClasificadas[] = ['clases' => $clases, 'firma' => $firma, 'palabras_texto' => $this->palabrasPrimerTexto($clases)];
        }

        if (empty($lineasClasificadas)) {
            return $this->sugerenciaVacia(count($lineas), 'No se pudo analizar la estructura de las líneas con fecha.');
        }

        // Estructura (firma) que más se repite entre las líneas de datos.
        $conteoFirmas = array_count_values(array_column($lineasClasificadas, 'firma'));
        arsort($conteoFirmas);
        $firmaGanadora = array_key_first($conteoFirmas);
        $soporteFirma = $conteoFirmas[$firmaGanadora];

        $ejemplo = null;
        $sumaPalabras = 0;
        foreach ($lineasClasificadas as $lc) {
            if ($lc['firma'] === $firmaGanadora) {
                $ejemplo ??= $lc;
                $sumaPalabras += $lc['palabras_texto'];
            }
        }
        // Si después de la fecha viene un texto de varias palabras, esa es la descripción del
        // movimiento (Produbanco: "Quito Nov 5 124532113 TRANSFERENCIA CTAS TERCEROS +4000.00"); se
        // captura con el grupo (?<descripcion>...). Si es corto (una agencia), la descripción sigue
        // siendo lo que va antes de la fecha, como en los bancos que la parten en varias líneas.
        $capturarDescripcion = $sumaPalabras / max(1, $soporteFirma) >= 2.5;

        // Separador decimal dominante, contando los tokens de dinero de TODAS las líneas clasificadas.
        $conteoDot = 0;
        $conteoComma = 0;
        foreach ($lineasClasificadas as $lc) {
            foreach ($lc['clases'] as $clase) {
                if ($clase === 'MONEY_DOT') {
                    $conteoDot++;
                } elseif ($clase === 'MONEY_COMMA') {
                    $conteoComma++;
                }
            }
        }
        $separadorDecimal = $conteoComma > $conteoDot ? ',' : '.';
        // Signo opcional: hay bancos que escriben el crédito como "+500.00" y el débito como "-100.00";
        // los negativos se descartan solos al importar.
        $patronMoney = $separadorDecimal === ',' ? '[+-]?[\d.]+,\d{2}' : '[+-]?[\d,]+\.\d{2}';

        // Arma el regex a partir de la estructura ganadora.
        $piezas = ['(?<fecha>' . $piezasFecha[$mejorFormato] . ')'];
        $usoDocumento = false;
        $usoTipo = false;
        $usoMonto = false;
        $usoDescripcion = false;
        $enTexto = false;

        foreach ($ejemplo['clases'] as $clase) {
            if ($clase === 'TEXTO') {
                if (!$enTexto) {
                    if ($capturarDescripcion && !$usoDescripcion) {
                        $piezas[] = '(?<descripcion>.+?)';
                        $usoDescripcion = true;
                    } else {
                        $piezas[] = '.+?';
                    }
                    $enTexto = true;
                }
                continue;
            }
            $enTexto = false;

            if ($clase === 'NUM') {
                $piezas[] = $usoDocumento ? '[A-Za-z0-9\-]+' : '(?<documento>[A-Za-z0-9\-]+)';
                $usoDocumento = true;
            } elseif ($clase === 'LETRA') {
                $piezas[] = $usoTipo ? '[A-Z]' : '(?<tipo>[A-Z])';
                $usoTipo = true;
            } elseif ($clase === 'MONEY_DOT' || $clase === 'MONEY_COMMA') {
                $piezas[] = $usoMonto ? $patronMoney : '(?<monto>' . $patronMoney . ')';
                $usoMonto = true;
            }
        }

        if (!$usoMonto) {
            return $this->sugerenciaVacia(count($lineas), 'Se detectaron fechas, pero ningún valor con formato de monto junto a ellas; arma el patrón manualmente.');
        }

        $regexSugerido = '/' . implode('\s+', $piezas) . '\s*$/';

        try {
            $resultado = $this->parsearPdf($rutaArchivo, ['regex_linea' => $regexSugerido], $mejorFormato, $separadorDecimal);
        } catch (\Throwable $e) {
            return $this->sugerenciaVacia(count($lineas), 'El patrón candidato no resultó válido: ' . $e->getMessage());
        }

        return [
            'regex_linea' => $regexSugerido,
            'formato_fecha' => $mejorFormato,
            'separador_decimal' => $separadorDecimal,
            'confianza' => count($resultado),
            'total_lineas_leidas' => count($lineas),
            'mensaje' => sprintf(
                '%d línea(s) con fecha detectadas, %d con la misma estructura de datos. El patrón propuesto reconoció %d fila(s) — revísalo con "Probar" y ajusta si falta algo (por ejemplo, el campo "Valor es crédito" no se puede adivinar: revisa qué letra corresponde a los depósitos y complétalo tú). Si el monto trae signo, los negativos (débitos) se descartan solos. Si el extracto lista créditos y débitos en bloques separados, indique el título de la sección de créditos en "Sección: empieza en".',
                $mejorConteo,
                $soporteFirma,
                count($resultado)
            ),
        ];
    }

    /** @return array{0: string, 1: array<int, string>} [firma colapsada para comparar estructuras, clases por token en orden] */
    private function clasificarTokens(array $tokens): array
    {
        $clases = [];
        foreach ($tokens as $token) {
            if (preg_match('/^[+-]?[\d,]+\.\d{2}$/', $token) === 1) {
                $clases[] = 'MONEY_DOT';
            } elseif (preg_match('/^[+-]?[\d.]+,\d{2}$/', $token) === 1) {
                $clases[] = 'MONEY_COMMA';
            } elseif (preg_match('/^\d{4,}$/', $token) === 1
                || preg_match('/^(?=[A-Za-z\-]*\d)[A-Za-z0-9][A-Za-z0-9\-]{5,}$/', $token) === 1) {
                // Número de documento: solo dígitos, o con letras/guion como "CTA10101504378" o
                // "22940817-19708" (mínimo 6 caracteres para no confundir "SPI2" con un documento).
                $clases[] = 'NUM';
            } elseif (preg_match('/^[A-Z]$/', $token) === 1) {
                $clases[] = 'LETRA';
            } else {
                $clases[] = 'TEXTO';
            }
        }

        // Para comparar estructuras entre líneas, varias palabras de texto seguidas
        // (p. ej. "AG." "NORTE") cuentan como un solo bloque de texto.
        $firmaColapsada = [];
        foreach ($clases as $clase) {
            if ($clase === 'TEXTO' && !empty($firmaColapsada) && end($firmaColapsada) === 'TEXTO') {
                continue;
            }
            $firmaColapsada[] = $clase;
        }

        return [implode(',', $firmaColapsada), $clases];
    }

    /** Cantidad de palabras del primer bloque de texto (tokens TEXTO seguidos) después de la fecha. */
    private function palabrasPrimerTexto(array $clases): int
    {
        $n = 0;
        foreach ($clases as $clase) {
            if ($clase === 'TEXTO') {
                $n++;
            } elseif ($n > 0) {
                break;
            }
        }
        return $n;
    }

    private function sugerenciaVacia(int $totalLineasLeidas, string $mensaje): array
    {
        return [
            'regex_linea' => null,
            'formato_fecha' => null,
            'separador_decimal' => null,
            'confianza' => 0,
            'total_lineas_leidas' => $totalLineasLeidas,
            'mensaje' => $mensaje,
        ];
    }

    // ── Excel / CSV ──────────────────────────────────────────────────────────

    /** Cada fila cruda de Excel es un array indexado por posición de columna (0-based). */
    private function extraerFilasExcel(string $ruta, int $filaInicio): array
    {
        $reader = IOFactory::createReaderForFile($ruta);
        if ($reader instanceof \PhpOffice\PhpSpreadsheet\Reader\Csv) {
            // PhpSpreadsheet adivina mal el separador si el archivo termina en una línea en blanco
            // (frecuente en los CSV de los bancos): toma el espacio y no se lee ninguna fila.
            $separador = $this->separadorCsv($ruta);
            if ($separador !== null) {
                $reader->setDelimiter($separador);
            }
        }
        $spreadsheet = $reader->load($ruta);
        $hoja = $spreadsheet->getActiveSheet();
        $filas = $hoja->toArray(null, true, true, false);

        if ($filaInicio > 0) {
            $filas = array_slice($filas, $filaInicio);
        }

        return $filas;
    }

    /**
     * Separador de un CSV: entre coma, punto y coma, tabulador y barra, el que aparece la misma
     * cantidad de veces (y más de cero) en la mayoría de las primeras líneas no vacías.
     */
    private function separadorCsv(string $ruta): ?string
    {
        $fh = @fopen($ruta, 'r');
        if (!$fh) {
            return null;
        }
        $lineas = [];
        while (count($lineas) < 30 && ($linea = fgets($fh)) !== false) {
            if (trim($linea) !== '') {
                $lineas[] = $linea;
            }
        }
        fclose($fh);
        if (!$lineas) {
            return null;
        }
        $mejor = null;
        $mejorPuntaje = 0;
        foreach ([',', ';', "\t", '|'] as $sep) {
            $conteos = array_filter(array_map(static fn ($l) => substr_count($l, $sep), $lineas));
            if (!$conteos) {
                continue;
            }
            $frecuencias = array_count_values($conteos);
            $puntaje = max($frecuencias); // líneas con el mismo número de separadores
            if ($puntaje > $mejorPuntaje) {
                $mejor = $sep;
                $mejorPuntaje = $puntaje;
            }
        }

        return $mejor;
    }

    /**
     * Opcionales del mapeo Excel (además de fecha/descripcion/monto/referencia):
     * - descripcion_extra.col: segunda columna que se concatena a la descripción. Hay bancos
     *   (p. ej. Produbanco) donde el nombre de quien paga viene en una columna y el tipo de
     *   transacción en otra; el matching de cliente necesita el nombre, y hay movimientos
     *   (depósitos) que solo traen el tipo.
     * - tipo.col + tipo_credito: igual que en PDF, bancos que muestran el monto siempre en
     *   positivo e indican ingreso/egreso en otra columna ('+'/'-', 'C'/'D'). Si ambos están
     *   definidos, se descartan las filas cuyo tipo no coincide con tipo_credito.
     */
    private function normalizarFilaExcel(array $filaCruda, array $mapeo, string $formatoFecha, string $separadorDecimal, bool $todos = false): ?array
    {
        $col = fn (string $campo) => isset($mapeo[$campo]['col']) && $mapeo[$campo]['col'] !== ''
            ? ($filaCruda[(int) $mapeo[$campo]['col']] ?? null)
            : null;

        if ($todos) {
            return $this->normalizarFilaExcelTodos($col, $mapeo, $formatoFecha, $separadorDecimal);
        }

        $tipoCredito = trim((string) ($mapeo['tipo_credito'] ?? ''));
        if ($tipoCredito !== '' && isset($mapeo['tipo']['col'])
            && strcasecmp(trim((string) $col('tipo')), $tipoCredito) !== 0) {
            return null;
        }

        $fecha = $this->normalizarFecha((string) $col('fecha'), $formatoFecha);
        $monto = $this->normalizarMonto($col('monto'), $separadorDecimal);
        $partesDescripcion = array_filter(
            [trim((string) $col('descripcion')), trim((string) $col('descripcion_extra'))],
            fn ($t) => $t !== ''
        );
        $descripcion = implode(' - ', $partesDescripcion);
        $referencia = $col('referencia');

        if ($fecha === null || $monto === null || $monto <= 0 || $descripcion === '') {
            return null;
        }

        return [
            'fecha' => $fecha,
            'descripcion' => $descripcion,
            'monto' => $monto,
            'referencia' => $referencia !== null ? trim((string) $referencia) : null,
        ];
    }

    /** Fila de Excel en modo entradas y salidas (ver MODOS_SALIDAS). */
    private function normalizarFilaExcelTodos(callable $col, array $mapeo, string $formatoFecha, string $separadorDecimal): ?array
    {
        $fecha = $this->normalizarFecha((string) $col('fecha'), $formatoFecha);
        if ($fecha === null) {
            return null;
        }

        $modo = (string) ($mapeo['modo_salidas'] ?? '');
        $monto = null;
        if ($modo === 'columna_debito') {
            $credito = abs((float) ($this->normalizarMontoConSigno($col('monto'), $separadorDecimal) ?? 0));
            $debito = abs((float) ($this->normalizarMontoConSigno($col('debito'), $separadorDecimal) ?? 0));
            $monto = $credito > 0 ? $credito : ($debito > 0 ? -$debito : null);
        } elseif ($modo === 'tipo') {
            $valor = $this->normalizarMontoConSigno($col('monto'), $separadorDecimal);
            $sentido = $this->sentidoPorTipo((string) $col('tipo'), $mapeo);
            $monto = ($valor !== null && $sentido !== 0) ? $sentido * abs($valor) : null;
        } else {
            $monto = $this->normalizarMontoConSigno($col('monto'), $separadorDecimal);
        }
        if ($monto === null || abs($monto) < 0.005) {
            return null;
        }

        $descripcion = implode(' - ', array_filter(
            [trim((string) $col('descripcion')), trim((string) $col('descripcion_extra'))],
            fn ($t) => $t !== ''
        ));
        $referencia = $col('referencia');
        $saldo = $this->normalizarMontoConSigno($col('saldo'), $separadorDecimal);

        return [
            'fecha' => $fecha,
            'descripcion' => $descripcion !== '' ? $descripcion : '(sin descripción)',
            'monto' => round($monto, 2),
            'referencia' => $referencia !== null && trim((string) $referencia) !== '' ? trim((string) $referencia) : null,
            'saldo' => $saldo !== null ? round($saldo, 2) : null,
        ];
    }

    // ── PDF ──────────────────────────────────────────────────────────────────

    /**
     * Un PDF de banco no tiene columnas reales: al extraer el texto, la descripción de
     * cada movimiento suele venir partida en varias líneas (ajuste de texto de la celda),
     * y la línea con los datos (fecha, documento, monto...) puede aparecer sola o con un
     * poco de descripción pegada al inicio (sin espacio, si la descripción es corta).
     *
     * Por eso el perfil de PDF no usa posiciones de columna fijas: usa un ÚNICO patrón
     * (regex_linea, con grupos nombrados (?<fecha>...) y (?<monto>...), y opcionalmente
     * (?<tipo>...) y (?<documento>...)/(?<referencia>...)) que reconoce la línea de datos
     * que CIERRA un movimiento. Se recorre el texto línea por línea acumulando todo lo que
     * no calza con el patrón (fragmentos de la descripción); al encontrar una línea que sí
     * calza, la descripción del movimiento es: lo acumulado + lo que hubiera ANTES del
     * punto donde empieza la fecha en esa misma línea.
     *
     * Si el perfil define tipo_credito (p. ej. 'C') y el regex captura un grupo (?<tipo>...),
     * se descartan las líneas cuyo tipo capturado no coincida (p. ej. los pagos/débitos 'D'):
     * varios bancos muestran el monto siempre en positivo y solo indican si es un ingreso o
     * un egreso mediante esa columna de tipo, no por el signo del monto.
     *
     * Opcionales (2026-12): grupo (?<descripcion>...) cuando la descripción va en la misma línea
     * DESPUÉS de la fecha (Produbanco: lo de antes es la ciudad); seccion_inicio / seccion_fin para
     * leer solo el bloque de créditos (Banco del Pacífico: créditos, cheques y débitos tienen el
     * mismo formato de línea); fechas sin año completadas con la fecha de corte del extracto.
     */
    private function parsearPdf(string $ruta, array $mapeo, string $formatoFecha, string $separadorDecimal, bool $todos = false): array
    {
        $regex = trim((string) ($mapeo['regex_linea'] ?? ''));
        if ($regex === '') {
            throw new \RuntimeException('El perfil no tiene configurado el patrón (regex) de línea de datos para PDF.');
        }
        $tipoCredito = !empty($mapeo['tipo_credito']) ? mb_strtoupper(trim((string) $mapeo['tipo_credito'])) : null;
        $seccionInicio = trim((string) ($mapeo['seccion_inicio'] ?? ''));
        $seccionFin = trim((string) ($mapeo['seccion_fin'] ?? ''));
        $modoSalidas = $todos ? (string) ($mapeo['modo_salidas'] ?? 'signo') : '';
        $seccionDebInicio = trim((string) ($mapeo['seccion_debito_inicio'] ?? ''));
        $seccionDebFin = trim((string) ($mapeo['seccion_debito_fin'] ?? ''));

        $lineas = $this->extraerLineasPdf($ruta);
        // Fecha de corte del extracto: completa el año cuando la fecha de cada movimiento no lo trae ("Nov 5").
        $fechaCorte = $this->formatoSinAnio($formatoFecha) ? $this->fechaReferenciaPdf($lineas) : null;

        $filas = [];
        $buffer = [];
        $enSeccion = $seccionInicio === '';
        // Modo «seccion» (entradas y salidas): +1 dentro del bloque de créditos, -1 dentro de uno
        // de débitos, 0 fuera de todo bloque (esas líneas no se leen).
        $sentidoSeccion = 0;

        foreach ($lineas as $linea) {
            if ($modoSalidas === 'seccion') {
                if (($seccionFin !== '' && $this->contieneAlguno($linea, $seccionFin))
                    || ($seccionDebFin !== '' && $this->contieneAlguno($linea, $seccionDebFin))) {
                    $sentidoSeccion = 0;
                    $buffer = [];
                    continue;
                }
                if ($seccionInicio !== '' && $this->contieneAlguno($linea, $seccionInicio)) {
                    $sentidoSeccion = 1;
                    $buffer = [];
                    continue;
                }
                if ($seccionDebInicio !== '' && $this->contieneAlguno($linea, $seccionDebInicio)) {
                    $sentidoSeccion = -1;
                    $buffer = [];
                    continue;
                }
                if ($sentidoSeccion === 0) {
                    continue;
                }
            } elseif ($modoSalidas !== '') {
                // signo / tipo: se lee todo el extracto; las secciones de créditos no aplican.
            } elseif ($seccionInicio !== '') {
            // Secciones: bancos como el Pacífico listan créditos, cheques y débitos en bloques
            // separados con el mismo formato de línea; solo el título del bloque los distingue.
                if ($seccionFin !== '' && mb_stripos($linea, $seccionFin) !== false) {
                    $enSeccion = false;
                    $buffer = [];
                    continue;
                }
                if (mb_stripos($linea, $seccionInicio) !== false) {
                    $enSeccion = true;
                    $buffer = [];
                    continue;
                }
                if (!$enSeccion) {
                    continue;
                }
            }

            if (@preg_match($regex, $linea, $m, PREG_OFFSET_CAPTURE) !== 1) {
                $buffer[] = $linea;
                continue;
            }

            if (!isset($m['fecha']) || !isset($m['monto'])) {
                // El regex calzó pero no trae los grupos obligatorios: se trata como texto normal.
                $buffer[] = $linea;
                continue;
            }

            $tipoCapturado = isset($m['tipo']) ? mb_strtoupper(trim((string) $m['tipo'][0])) : null;
            if ($modoSalidas === '' && $tipoCredito !== null && $tipoCapturado !== null && $tipoCapturado !== $tipoCredito) {
                $buffer = []; // línea de datos válida pero es un débito/salida: no interesa, se descarta con su descripción
                continue;
            }

            $descripcionGrupo = isset($m['descripcion']) && $m['descripcion'][1] >= 0 ? trim((string) $m['descripcion'][0]) : '';
            if ($descripcionGrupo !== '') {
                // El patrón dice dónde está la descripción (p. ej. Produbanco: después del número,
                // en la misma línea; lo que va antes de la fecha es la ciudad).
                $descripcion = $descripcionGrupo;
            } else {
                // offset en bytes (PREG_OFFSET_CAPTURE): se corta con substr, no mb_substr.
                $prefijo = trim(substr($linea, 0, $m['fecha'][1]));
                if ($prefijo !== '') {
                    $buffer[] = $prefijo;
                }
                $descripcion = implode(' ', $buffer);
            }
            $descripcion = trim((string) preg_replace('/\s+/u', ' ', $descripcion));
            $buffer = [];

            $fecha = $this->normalizarFecha((string) $m['fecha'][0], $formatoFecha, $fechaCorte);
            $referencia = $m['documento'][0] ?? ($m['referencia'][0] ?? null);

            if ($modoSalidas !== '') {
                // Entradas y salidas (Conciliación Bancaria): monto con signo.
                $valor = $this->normalizarMontoConSigno((string) $m['monto'][0], $separadorDecimal);
                $monto = match ($modoSalidas) {
                    'seccion' => $valor !== null ? $sentidoSeccion * abs($valor) : null,
                    'tipo' => ($valor !== null && ($s = $this->sentidoPorTipo($tipoCapturado, $mapeo)) !== 0) ? $s * abs($valor) : null,
                    default => $valor,
                };
                if ($fecha === null || $monto === null || abs($monto) < 0.005) {
                    continue;
                }
                $saldo = isset($m['saldo']) && $m['saldo'][1] >= 0
                    ? $this->normalizarMontoConSigno((string) $m['saldo'][0], $separadorDecimal)
                    : null;
                $filas[] = [
                    'fecha' => $fecha,
                    'descripcion' => $descripcion !== '' ? $descripcion : '(sin descripción)',
                    'monto' => round($monto, 2),
                    'referencia' => $referencia !== null && trim((string) $referencia) !== '' ? trim((string) $referencia) : null,
                    'saldo' => $saldo !== null ? round($saldo, 2) : null,
                ];
                continue;
            }

            $monto = $this->normalizarMonto((string) $m['monto'][0], $separadorDecimal);
            if ($fecha === null || $monto === null || $monto <= 0 || $descripcion === '') {
                continue;
            }

            $filas[] = [
                'fecha' => $fecha,
                'descripcion' => $descripcion,
                'monto' => $monto,
                'referencia' => $referencia !== null ? trim((string) $referencia) : null,
            ];
        }

        return $filas;
    }

    /** Todas las líneas de texto no vacías, en orden, de todas las páginas del PDF. */
    private function extraerLineasPdf(string $ruta): array
    {
        $bytes = (string) @file_get_contents($ruta);
        if ($bytes === '') {
            throw new \RuntimeException('No se pudo leer el archivo PDF.');
        }

        // PDF protegido por el banco (se abre sin contraseña pero viene cifrado, p. ej. Banco
        // del Pacífico): se descifra en memoria y se lee ignorando la marca de cifrado.
        $config = null;
        if (PdfDescifrado::estaCifrado($bytes)) {
            $bytes = PdfDescifrado::descifrar($bytes);
            $config = new PdfConfig();
            $config->setIgnoreEncryption(true);
        }

        try {
            $pdf = (new PdfParser([], $config))->parseContent($bytes);
        } catch (\Throwable $e) {
            throw new \RuntimeException('No se pudo leer el texto del PDF (' . $e->getMessage() . '). '
                . 'Si el banco permite descargar el extracto en Excel, use ese formato.');
        }

        $lineas = [];
        foreach ($pdf->getPages() as $pagina) {
            foreach (preg_split('/\r\n|\r|\n/', $pagina->getText()) as $linea) {
                $linea = rtrim($linea);
                if ($linea !== '') {
                    $lineas[] = $linea;
                }
            }
        }

        return $lineas;
    }

    // ── Normalización común ──────────────────────────────────────────────────

    private const MESES_ES = [
        'enero' => 'Jan', 'ene' => 'Jan', 'febrero' => 'Feb', 'feb' => 'Feb', 'marzo' => 'Mar', 'mar' => 'Mar',
        'abril' => 'Apr', 'abr' => 'Apr', 'mayo' => 'May', 'may' => 'May', 'junio' => 'Jun', 'jun' => 'Jun',
        'julio' => 'Jul', 'jul' => 'Jul', 'agosto' => 'Aug', 'ago' => 'Aug', 'septiembre' => 'Sep',
        'setiembre' => 'Sep', 'sept' => 'Sep', 'sep' => 'Sep', 'set' => 'Sep', 'octubre' => 'Oct', 'oct' => 'Oct',
        'noviembre' => 'Nov', 'nov' => 'Nov', 'diciembre' => 'Dec', 'dic' => 'Dec',
        'january' => 'Jan', 'jan' => 'Jan', 'february' => 'Feb', 'march' => 'Mar', 'april' => 'Apr', 'apr' => 'Apr',
        'june' => 'Jun', 'july' => 'Jul', 'august' => 'Aug', 'aug' => 'Aug', 'september' => 'Sep',
        'october' => 'Oct', 'november' => 'Nov', 'december' => 'Dec', 'dec' => 'Dec',
    ];

    /** ¿El formato de fecha no trae año? (p. ej. "M j" para "Nov 5" de Produbanco). */
    private function formatoSinAnio(string $formato): bool
    {
        return preg_match('/[YyoXxU]/', $formato) !== 1;
    }

    /** Nombres de mes en español (o inglés, completos o abreviados) → abreviatura inglesa que entiende PHP. */
    private function mesesAIngles(string $valor): string
    {
        return (string) preg_replace_callback(
            '/\p{L}+\.?/u',
            function (array $m): string {
                $palabra = rtrim(mb_strtolower($m[0]), '.');
                return self::MESES_ES[$palabra] ?? $m[0];
            },
            $valor
        );
    }

    /**
     * Fecha de corte del extracto para completar el año de las fechas que no lo traen: la mayor
     * fecha con año que aparezca en el texto (p. ej. "Del 01 Nov 2026 Al 30 Nov 2026"), sin pasar
     * de hoy + 45 días. Sin ninguna, hoy.
     */
    private function fechaReferenciaPdf(array $lineas): \DateTimeImmutable
    {
        $hoy = new \DateTimeImmutable('today');
        $tope = $hoy->modify('+45 days');
        $mejor = null;

        $texto = implode("\n", $lineas);
        $candidatas = [];
        if (preg_match_all('/(?<!\d)(\d{4})-(\d{2})-(\d{2})(?!\d)/', $texto, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $x) {
                $candidatas[] = [(int) $x[1], (int) $x[2], (int) $x[3]];
            }
        }
        if (preg_match_all('/(?<!\d)(\d{1,2})[\s\-\/]+(\p{L}{3,10})\.?[\s\-\/]+(?:de\s+)?(\d{4})(?!\d)/iu', $texto, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $x) {
                $mes = self::MESES_ES[mb_strtolower($x[2])] ?? null;
                if ($mes !== null) {
                    $candidatas[] = [(int) $x[3], (int) date('n', (int) strtotime("1 {$mes} 2000")), (int) $x[1]];
                }
            }
        }

        foreach ($candidatas as [$a, $mes, $d]) {
            if (!checkdate($mes, $d, $a)) {
                continue;
            }
            $f = new \DateTimeImmutable(sprintf('%04d-%02d-%02d', $a, $mes, $d));
            if ($f <= $tope && ($mejor === null || $f > $mejor)) {
                $mejor = $f;
            }
        }

        return $mejor ?? $hoy;
    }

    private function normalizarFecha(string $valor, string $formato, ?\DateTimeImmutable $referencia = null): ?string
    {
        $valor = trim((string) preg_replace('/\s+/u', ' ', $valor));
        if ($valor === '') {
            return null;
        }

        if (str_contains($formato, 'M') || str_contains($formato, 'F')) {
            $valor = $this->mesesAIngles($valor);
        }

        // Fecha sin año ("Nov 5"): se le pone el año de la fecha de corte del extracto; si con ese
        // año quedaría después del corte, es del año anterior (extracto de dic. leído en enero).
        if ($this->formatoSinAnio($formato)) {
            $ref = $referencia ?? new \DateTimeImmutable('today');
            $formatoSinEspacios = trim((string) preg_replace('/\s+/', ' ', $formato));
            $anio = (int) $ref->format('Y');
            $dt = \DateTime::createFromFormat('!' . $formatoSinEspacios . ' Y', $valor . ' ' . $anio);
            if ($dt !== false) {
                if ($dt->format('Y-m-d') > $ref->format('Y-m-d')) {
                    $dt = \DateTime::createFromFormat('!' . $formatoSinEspacios . ' Y', $valor . ' ' . ($anio - 1));
                }
                if ($dt !== false) {
                    return $dt->format('Y-m-d');
                }
            }
        }

        foreach ([$formato, 'd/m/Y', 'd-m-Y', 'Y-m-d'] as $intento) {
            $dt = \DateTime::createFromFormat($intento, $valor);
            if ($dt !== false) {
                return $dt->format('Y-m-d');
            }
        }

        // Fecha serial de Excel (numérica) cuando la celda no traía formato de fecha reconocido.
        if (is_numeric($valor)) {
            try {
                return ExcelDate::excelToDateTimeObject((float) $valor)->format('Y-m-d');
            } catch (\Throwable $e) {
                return null;
            }
        }

        return null;
    }

    private function normalizarMonto($valor, string $separadorDecimal): ?float
    {
        if ($valor === null) {
            return null;
        }
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }

        $texto = preg_replace('/[^0-9\-,.]/', '', $texto) ?? '';
        if ($texto === '') {
            return null;
        }

        if ($separadorDecimal === ',') {
            $texto = str_replace('.', '', $texto);
            $texto = str_replace(',', '.', $texto);
        } else {
            $texto = str_replace(',', '', $texto);
        }

        return is_numeric($texto) ? (float) $texto : null;
    }
}
