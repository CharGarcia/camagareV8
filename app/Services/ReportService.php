<?php
declare(strict_types=1);

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ReportService
{
    /**
     * Genera y descarga un archivo Excel (.xlsx) a partir de un arreglo de datos.
     * 
     * @param string $filename Nombre del archivo (sin extensión)
     * @param array $headers Encabezados de la tabla ['Columna A', 'Columna B', ...]
     * @param array $data Filas de datos [['val1', 'val2'], ['val1', 'val2'], ...]
     * @param string $sheetTitle Título de la hoja
     * @param string|null $mainTitle Título principal (ej: Nombre de Empresa) para mostrar arriba
     */
    /**
     * @param array $infoLineas        Opcional: etiqueta => valor que se escribe bajo el título
     *                                 (p. ej. los filtros aplicados) antes de los encabezados.
     * @param array $formatosColumnas  Opcional: índice de columna (1-based) => formato numérico
     *                                 de Excel (p. ej. '0.00') aplicado a las filas de datos.
     */
    public function exportToExcel(string $filename, array $headers, array $data, string $sheetTitle = 'Reporte', ?string $mainTitle = null, array $infoLineas = [], array $formatosColumnas = []): void
    {
        try {
            $spreadsheet = $this->construirSpreadsheet($headers, $data, $sheetTitle, $mainTitle, $infoLineas, $formatosColumnas);
            $this->descargarSpreadsheet($spreadsheet, $filename);
        } catch (\Throwable $e) {
            throw new \Exception("Error al generar el reporte Excel: " . $e->getMessage());
        }
    }

    /**
     * Igual que exportToExcel(), con una fila de totales al final ($filaTotal, mismo número
     * de columnas que $headers; null = sin fila). Va en negrita, con fondo gris y borde
     * superior, y toma el mismo formato numérico que las filas de datos.
     * La etiqueta se pone con etiquetaTotal(). Ref.: Cuentas por Cobrar / por Pagar.
     */
    public function exportToExcelConTotal(string $filename, array $headers, array $data, ?array $filaTotal, string $sheetTitle = 'Reporte', ?string $mainTitle = null, array $infoLineas = [], array $formatosColumnas = []): void
    {
        try {
            if ($filaTotal !== null) {
                $data[] = $filaTotal;
            }
            $spreadsheet = $this->construirSpreadsheet($headers, $data, $sheetTitle, $mainTitle, $infoLineas, $formatosColumnas);
            if ($filaTotal !== null) {
                $sheet  = $spreadsheet->getActiveSheet();
                $fila   = $sheet->getHighestRow();
                $ultima = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
                $sheet->getStyle("A{$fila}:{$ultima}{$fila}")->applyFromArray([
                    'font'      => ['bold' => true],
                    'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E9ECEF']],
                    'borders'   => ['top' => ['borderStyle' => Border::BORDER_MEDIUM]],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT],
                ]);
            }
            $this->descargarSpreadsheet($spreadsheet, $filename);
        } catch (\Throwable $e) {
            throw new \Exception("Error al generar el reporte Excel: " . $e->getMessage());
        }
    }

    /**
     * Pone $etiqueta en la celda vacía justo antes de la primera columna de importe
     * ($formatosColumnas: índices 1-based de las columnas numéricas, como en exportToExcel).
     * Si la primera columna ya es un importe, no hay dónde ponerla y se omite.
     */
    public static function etiquetaTotal(array &$filaTotal, array $formatosColumnas, string $etiqueta): void
    {
        $primera = $formatosColumnas ? min(array_keys($formatosColumnas)) : count($filaTotal) + 1;
        $idx     = $primera - 2;
        if ($idx >= 0 && ($filaTotal[$idx] ?? '') === '') {
            $filaTotal[$idx] = $etiqueta;
        }
    }

    /**
     * Igual que exportToExcel(), pero guarda el archivo en disco en vez de
     * descargarlo (para adjuntarlo a un correo, por ejemplo).
     */
    public function guardarExcelEnArchivo(array $headers, array $data, string $sheetTitle, ?string $mainTitle, string $path): void
    {
        $spreadsheet = $this->construirSpreadsheet($headers, $data, $sheetTitle, $mainTitle);
        (new Xlsx($spreadsheet))->save($path);
    }

    /**
     * Envía al navegador un Spreadsheet ya armado (por ejemplo, uno con varias
     * hojas agregadas vía agregarHoja()). Deja la primera hoja activa.
     */
    public function descargarSpreadsheet(Spreadsheet $spreadsheet, string $filename): void
    {
        if (ob_get_length()) ob_end_clean();

        $spreadsheet->setActiveSheetIndex(0);

        $fullFilename = $filename . '_' . date('Ymd_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment;filename="' . $fullFilename . '"');
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /**
     * Agrega una hoja adicional simple (encabezados + filas, sin título
     * principal) a un Spreadsheet ya existente. Útil para reportes que
     * necesitan una segunda hoja de detalle junto al resumen principal.
     * $formatosColumnas: igual que en construirSpreadsheet() (índice 1-based => formato).
     */
    public function agregarHoja(Spreadsheet $spreadsheet, array $headers, array $data, string $sheetTitle, array $formatosColumnas = []): void
    {
        $sheet = $spreadsheet->createSheet();
        $sheet->setTitle(substr($sheetTitle, 0, 31));

        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '4472C4']
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN]
            ]
        ];

        $col = 1;
        foreach ($headers as $headerText) {
            $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
            $sheet->setCellValueExplicit($colLetter . '1', $headerText, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $col++;
        }
        $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastColLetter}1")->applyFromArray($headerStyle);

        $rowNum = 2;
        foreach ($data as $rowData) {
            $col = 1;
            foreach ($rowData as $value) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                if (is_string($value) && ctype_digit($value) && strlen($value) > 10) {
                    $sheet->setCellValueExplicit($colLetter . $rowNum, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($colLetter . $rowNum, $value);
                }
                $col++;
            }
            $rowNum++;
        }

        // Formato numérico por columna sobre las filas de datos (mismo contrato que construirSpreadsheet)
        if ($formatosColumnas && $rowNum > 2) {
            foreach ($formatosColumnas as $idxCol => $formato) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex((int)$idxCol);
                $sheet->getStyle("{$colLetter}2:{$colLetter}" . ($rowNum - 1))
                      ->getNumberFormat()->setFormatCode($formato);
            }
        }

        for ($i = 1; $i <= count($headers); $i++) {
            $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
    }

    public function construirSpreadsheet(array $headers, array $data, string $sheetTitle, ?string $mainTitle, array $infoLineas = [], array $formatosColumnas = []): Spreadsheet
    {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(substr($sheetTitle, 0, 31));

            $dataRowStart  = 1;
            $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));

            // Si hay un título principal, lo ponemos en la fila 1 y movemos la tabla abajo
            if ($mainTitle) {
                $sheet->setCellValue('A1', mb_strtoupper($mainTitle));
                $sheet->mergeCells("A1:{$lastColLetter}1");
                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle('A1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $dataRowStart = 3; // Empezar encabezados en la fila 3
            }

            // Líneas de información (p. ej. filtros aplicados) entre el título y los encabezados:
            // etiqueta en negrita en la columna A, valor en B combinado hasta la última columna.
            if ($infoLineas) {
                $rowInfo = $mainTitle ? 2 : 1;
                foreach ($infoLineas as $lbl => $val) {
                    $sheet->setCellValueExplicit("A{$rowInfo}", (string)$lbl . ':', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet->getStyle("A{$rowInfo}")->getFont()->setBold(true);
                    $sheet->setCellValueExplicit("B{$rowInfo}", (string)$val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    if (count($headers) > 2) {
                        $sheet->mergeCells("B{$rowInfo}:{$lastColLetter}{$rowInfo}");
                    }
                    $rowInfo++;
                }
                $dataRowStart = $rowInfo + 1; // fila en blanco antes de los encabezados
            }

            // Estilo para encabezados
            $headerStyle = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4472C4']
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN]
                ]
            ];

            // Escribir encabezados
            $col = 1;
            foreach ($headers as $headerText) {
                $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                $sheet->setCellValueExplicit($colLetter . $dataRowStart, $headerText, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $col++;
            }
            
            // Aplicar estilo a la fila de encabezados
            $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(count($headers));
            $sheet->getStyle("A{$dataRowStart}:{$lastColLetter}{$dataRowStart}")->applyFromArray($headerStyle);

            // Escribir datos
            $rowNum = $dataRowStart + 1;
            foreach ($data as $rowData) {
                $col = 1;
                foreach ($rowData as $value) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                    // Si el valor es numérico pero largo (como identificación), forzar string
                    if (is_string($value) && ctype_digit($value) && strlen($value) > 10) {
                        $sheet->setCellValueExplicit($colLetter . $rowNum, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    } else {
                        $sheet->setCellValue($colLetter . $rowNum, $value);
                    }
                    $col++;
                }
                $rowNum++;
            }

            // Formato numérico por columna sobre las filas de datos
            if ($formatosColumnas && $rowNum > $dataRowStart + 1) {
                $primera = $dataRowStart + 1;
                $ultima  = $rowNum - 1;
                foreach ($formatosColumnas as $idxCol => $formato) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex((int)$idxCol);
                    $sheet->getStyle("{$colLetter}{$primera}:{$colLetter}{$ultima}")
                          ->getNumberFormat()->setFormatCode($formato);
                }
            }

            // Auto-ajustar columnas
            for ($i = 1; $i <= count($headers); $i++) {
                $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
            }

            return $spreadsheet;
    }

    /**
     * Genera un Excel con varias secciones (ej: una por cuenta contable), cada una con su
     * propio subtítulo y su propia fila de encabezados repetida justo encima de sus datos —
     * a diferencia de exportToExcel(), que tiene un único encabezado fijo para toda la hoja.
     *
     * @param array $secciones Cada elemento: ['titulo' => string, 'filas' => array de filas,
     *                          'resumen' => array opcional, fila de subtotal con el mismo
     *                          número de columnas que $headers]
     * @param array|null $filaFinal Fila suelta en negrita al final de todo (ej: total general)
     * @param array $infoLineas Líneas "etiqueta => valor" (p. ej. filtros aplicados) entre el
     *                          título y la primera sección, igual que en exportToExcel()
     */
    public function exportToExcelSeccionado(string $filename, array $headers, array $secciones, string $sheetTitle = 'Reporte', ?string $mainTitle = null, ?array $filaFinal = null, array $infoLineas = []): void
    {
        try {
            if (ob_get_length()) ob_end_clean();

            $spreadsheet = $this->construirSpreadsheetSeccionado($headers, $secciones, $sheetTitle, $mainTitle, $filaFinal, $infoLineas);

            $fullFilename = $filename . '_' . date('Ymd_His') . '.xlsx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="' . $fullFilename . '"');
            header('Cache-Control: max-age=0');

            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            exit;

        } catch (\Throwable $e) {
            throw new \Exception("Error al generar el reporte Excel: " . $e->getMessage());
        }
    }

    /**
     * Igual que exportToExcelSeccionado(), pero guarda el archivo en disco en
     * vez de descargarlo (para adjuntarlo a un correo, por ejemplo).
     */
    public function guardarExcelSeccionadoEnArchivo(array $headers, array $secciones, string $sheetTitle, ?string $mainTitle, string $path, ?array $filaFinal = null, array $infoLineas = []): void
    {
        $spreadsheet = $this->construirSpreadsheetSeccionado($headers, $secciones, $sheetTitle, $mainTitle, $filaFinal, $infoLineas);
        (new Xlsx($spreadsheet))->save($path);
    }

    private function construirSpreadsheetSeccionado(array $headers, array $secciones, string $sheetTitle, ?string $mainTitle, ?array $filaFinal, array $infoLineas = []): Spreadsheet
    {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle(substr($sheetTitle, 0, 31));

            $numCols = count($headers);
            $lastColLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($numCols);

            $rowNum = 1;

            if ($mainTitle) {
                $sheet->setCellValue("A{$rowNum}", mb_strtoupper($mainTitle));
                $sheet->mergeCells("A{$rowNum}:{$lastColLetter}{$rowNum}");
                $sheet->getStyle("A{$rowNum}")->getFont()->setBold(true)->setSize(14);
                $sheet->getStyle("A{$rowNum}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                $rowNum += 2; // deja una fila en blanco antes de lo que siga
            }

            // Líneas de información (p. ej. filtros aplicados), igual que en construirSpreadsheet():
            // etiqueta en negrita en la columna A y valor en B combinado hasta la última columna.
            if ($infoLineas) {
                foreach ($infoLineas as $lbl => $val) {
                    $sheet->setCellValueExplicit("A{$rowNum}", (string)$lbl . ':', \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet->getStyle("A{$rowNum}")->getFont()->setBold(true);
                    $sheet->setCellValueExplicit("B{$rowNum}", (string)$val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    if ($numCols > 2) {
                        $sheet->mergeCells("B{$rowNum}:{$lastColLetter}{$rowNum}");
                    }
                    $rowNum++;
                }
                $rowNum++; // fila en blanco antes de la primera sección
            }

            $headerStyle = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => '4472C4']
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN]
                ]
            ];
            $subtituloStyle = [
                'font' => ['bold' => true, 'size' => 11],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'D9E2F3']
                ],
            ];

            foreach ($secciones as $seccion) {
                // Subtítulo de la sección (ej: "código - nombre de cuenta"), arriba de los encabezados
                $sheet->setCellValueExplicit("A{$rowNum}", $seccion['titulo'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet->mergeCells("A{$rowNum}:{$lastColLetter}{$rowNum}");
                $sheet->getStyle("A{$rowNum}")->applyFromArray($subtituloStyle);
                $rowNum++;

                // Encabezados de columna, repetidos para esta sección
                $col = 1;
                foreach ($headers as $headerText) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                    $sheet->setCellValueExplicit($colLetter . $rowNum, $headerText, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $col++;
                }
                $sheet->getStyle("A{$rowNum}:{$lastColLetter}{$rowNum}")->applyFromArray($headerStyle);
                $rowNum++;

                // Filas de datos de la sección
                foreach ($seccion['filas'] as $rowData) {
                    $col = 1;
                    foreach ($rowData as $value) {
                        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                        if (is_string($value) && ctype_digit($value) && strlen($value) > 10) {
                            $sheet->setCellValueExplicit($colLetter . $rowNum, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                        } else {
                            $sheet->setCellValue($colLetter . $rowNum, $value);
                        }
                        $col++;
                    }
                    $rowNum++;
                }

                // Fila de resumen/subtotal opcional
                if (!empty($seccion['resumen'])) {
                    $col = 1;
                    foreach ($seccion['resumen'] as $value) {
                        $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                        $sheet->setCellValue($colLetter . $rowNum, $value);
                        $col++;
                    }
                    $sheet->getStyle("A{$rowNum}:{$lastColLetter}{$rowNum}")->getFont()->setBold(true);
                    $rowNum++;
                }

                $rowNum++; // fila en blanco entre secciones
            }

            if ($filaFinal) {
                $col = 1;
                foreach ($filaFinal as $value) {
                    $colLetter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
                    $sheet->setCellValue($colLetter . $rowNum, $value);
                    $col++;
                }
                $sheet->getStyle("A{$rowNum}:{$lastColLetter}{$rowNum}")->getFont()->setBold(true);
                $rowNum++;
            }

            for ($i = 1; $i <= $numCols; $i++) {
                $sheet->getColumnDimensionByColumn($i)->setAutoSize(true);
            }

            return $spreadsheet;
    }
}
