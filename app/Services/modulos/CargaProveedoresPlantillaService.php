<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\CargaProveedoresRepository;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Genera la plantilla Excel de carga de proveedores, ya poblada con los
 * proveedores de la empresa activa (o solo los del usuario, si no tiene acceso
 * total).
 *
 * La estructura la define CargaProveedoresEsquema, la misma que usa el validador.
 */
class CargaProveedoresPlantillaService
{
    private const COLOR_DATOS      = 'FF1F4E79'; // azul: hoja editable
    private const COLOR_REFERENCIA = 'FF7F7F7F'; // gris: hojas de consulta
    private const COLOR_LLAVE      = 'FF2E75B6'; // azul claro: columna llave

    /** Filas extra (con listas y formato texto) para proveedores nuevos. */
    private const FILAS_EXTRA = 500;

    private CargaProveedoresRepository $repository;

    public function __construct(CargaProveedoresRepository $repository)
    {
        $this->repository = $repository;
    }

    public function generar(int $idEmpresa, ?int $idUsuarioFiltro = null): Spreadsheet
    {
        $libro = new Spreadsheet();
        $libro->removeSheetByIndex(0);

        $empresa = $this->repository->getEmpresa($idEmpresa);
        $rotulo  = $empresa
            ? ($empresa['nombre'] . ' - RUC ' . $empresa['ruc'])
            : ('ID Empresa ' . $idEmpresa);

        $catalogos   = new CargaProveedoresCatalogos($this->repository);
        $proveedores = $this->repository->getProveedores($idEmpresa, $idUsuarioFiltro);

        $this->crearHojaInstrucciones($libro, $rotulo);
        $this->crearHojaProveedores($libro, $proveedores, $catalogos);
        $this->crearHojasReferencia($libro, $catalogos);
        $this->crearHojaConfig($libro, $idEmpresa, $rotulo);

        $libro->setActiveSheetIndexByName(CargaProveedoresEsquema::HOJA_PROVEEDORES);

        return $libro;
    }

    public function nombreArchivo(int $idEmpresa): string
    {
        return 'carga_proveedores_empresa' . $idEmpresa . '_' . date('Ymd_His') . '.xlsx';
    }

    /** ¿La columna boolean de Postgres viene en verdadero? (PDO puede dar bool, 't' o 1). */
    public static function esVerdadero($v): bool
    {
        if (is_bool($v)) {
            return $v;
        }
        return in_array(strtolower(trim((string) $v)), ['1', 't', 'true', 'si', 'sí'], true);
    }

    /**
     * Celdas de la hoja Proveedores para un proveedor existente (una fila de
     * CargaProveedoresRepository::getProveedores()), en el orden del esquema.
     *
     * Público porque el validador lo usa en "Actualizar solo algunas columnas"
     * para rellenar las columnas no elegidas con el valor actual.
     */
    public static function valoresFila(array $p, CargaProveedoresCatalogos $catalogos): array
    {
        $tipo     = trim((string) $p['tipo_id_proveedor']);
        $tipoCta  = (int) ($p['tipo_cta'] ?? 0);
        $entero   = static fn($v) => ($v !== null && $v !== '') ? (int) $v : null;

        return [
            trim((string) $p['identificacion']),
            CargaProveedoresEsquema::TIPOS[$tipo] ?? $tipo,
            (string) $p['razon_social'],
            (string) ($p['nombre_comercial'] ?? ''),
            (string) ($p['email'] ?? ''),
            (string) ($p['telefono'] ?? ''),
            (string) ($p['direccion'] ?? ''),
            $catalogos->nombreProvincia($p['provincia'] ?? null),
            $catalogos->nombreCiudad($p['provincia'] ?? null, $p['ciudad'] ?? null),
            $catalogos->nombreTipoEmpresa($entero($p['tipo_empresa'] ?? null)),
            (int) ($p['plazo'] ?? 0),
            self::esVerdadero($p['relacionado'] ?? false) ? 'Si' : 'No',
            self::esVerdadero($p['status'] ?? true) ? 'Activo' : 'Inactivo',
            $catalogos->textoBanco($entero($p['id_banco'] ?? null)),
            CargaProveedoresEsquema::TIPOS_CUENTA[$tipoCta] ?? '',
            (string) ($p['numero_cta'] ?? ''),
            $catalogos->claveRetencion('RENTA', $entero($p['id_retencion_renta'] ?? null)),
            $catalogos->claveRetencion('IVA', $entero($p['id_retencion_iva'] ?? null)),
            $catalogos->codigoSustento($entero($p['id_sustento_tributario'] ?? null)),
        ];
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function crearHojaInstrucciones(Spreadsheet $libro, string $rotulo): void
    {
        $h = $libro->createSheet();
        $h->setTitle(CargaProveedoresEsquema::HOJA_INSTRUCCIONES);

        $h->setCellValueExplicit([1, 1], $rotulo, DataType::TYPE_STRING);
        $h->getStyle([1, 1])->getFont()->setBold(true)->setSize(12);

        $fila = 3;
        foreach (CargaProveedoresEsquema::textoInstrucciones() as $linea) {
            $h->setCellValueExplicit([1, $fila], $linea, DataType::TYPE_STRING);
            if ($linea !== '' && $linea === mb_strtoupper($linea) && !str_starts_with($linea, ' ')) {
                $h->getStyle([1, $fila])->getFont()->setBold(true);
            }
            $fila++;
        }

        $h->getColumnDimension('A')->setWidth(100);
        $h->getProtection()->setSheet(true);
    }

    private function crearHojaProveedores(Spreadsheet $libro, array $proveedores, CargaProveedoresCatalogos $catalogos): void
    {
        $h = $libro->createSheet();
        $h->setTitle(CargaProveedoresEsquema::HOJA_PROVEEDORES);

        $columnas = CargaProveedoresEsquema::COLUMNAS;
        foreach ($columnas as $i => $titulo) {
            $h->setCellValueExplicit([$i + 1, 1], $titulo, DataType::TYPE_STRING);
        }
        $this->estilarEncabezado($h, count($columnas), self::COLOR_DATOS);
        $h->getStyle([1, 1])->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::COLOR_LLAVE);

        $comoTexto = array_map(
            static fn($col) => CargaProveedoresEsquema::indice($col) + 1,
            CargaProveedoresEsquema::COLUMNAS_TEXTO
        );

        $fila = 2;
        foreach ($proveedores as $p) {
            foreach (self::valoresFila($p, $catalogos) as $i => $v) {
                $col = $i + 1;
                if (in_array($col, $comoTexto, true) || is_string($v)) {
                    $h->setCellValueExplicit([$col, $fila], (string) $v, DataType::TYPE_STRING);
                } else {
                    $h->setCellValue([$col, $fila], $v);
                }
            }
            $fila++;
        }

        $ultima = max($fila - 1, 2);
        $margen = $ultima + self::FILAS_EXTRA;

        // Formato texto también en las filas vacías: así un RUC nuevo no pierde
        // el cero inicial ni un código de retención se convierte en número.
        foreach ($comoTexto as $col) {
            $letra = $h->getCell([$col, 1])->getColumn();
            $h->getStyle($letra . '2:' . $letra . $margen)
                ->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }

        $col = static fn(string $nombre) => CargaProveedoresEsquema::indice($nombre) + 1;

        $this->listaDesplegable($h, $col('TIPO_IDENTIFICACION'), 2, $margen,
            '"' . implode(',', CargaProveedoresEsquema::TIPOS) . '"');

        $listas = [
            'PROVINCIA'           => [CargaProveedoresEsquema::HOJA_REF_PROVINCIAS, count($catalogos->filasProvincias()), true],
            'TIPO_EMPRESA'        => [CargaProveedoresEsquema::HOJA_REF_TIPOS_EMP, count($catalogos->filasTiposEmpresa()), true],
            'BANCO'               => [CargaProveedoresEsquema::HOJA_REF_BANCOS, count($catalogos->filasBancos()), true],
            // Retenciones y sustento solo sugieren: un proveedor existente puede
            // tener una retención ya inactiva que no figura en la lista.
            'RETENCION_RENTA'     => [CargaProveedoresEsquema::HOJA_REF_RET_RENTA, count($catalogos->filasRetenciones('RENTA')), false],
            'RETENCION_IVA'       => [CargaProveedoresEsquema::HOJA_REF_RET_IVA, count($catalogos->filasRetenciones('IVA')), false],
            'SUSTENTO_TRIBUTARIO' => [CargaProveedoresEsquema::HOJA_REF_SUSTENTOS, count($catalogos->filasSustentos()), false],
        ];
        foreach ($listas as $columna => [$hoja, $n, $estricta]) {
            if ($n > 0) {
                $this->listaDesplegable($h, $col($columna), 2, $margen, '=' . $hoja . '!$A$2:$A$' . ($n + 1), $estricta);
            }
        }
        $this->listaDesplegable($h, $col('PARTE_RELACIONADA'), 2, $margen, '"Si,No"');
        $this->listaDesplegable($h, $col('ESTADO'), 2, $margen, '"Activo,Inactivo"');
        $this->listaDesplegable($h, $col('TIPO_CUENTA'), 2, $margen,
            '"' . implode(',', CargaProveedoresEsquema::TIPOS_CUENTA) . '"');

        $nCols = count($columnas);
        for ($c = 1; $c <= $nCols; $c++) {
            $h->getColumnDimension($h->getCell([$c, 1])->getColumn())->setAutoSize(true);
        }
        // Las columnas de texto largo no deben quedar de 200 caracteres de ancho.
        foreach (['RAZON_SOCIAL' => 45, 'NOMBRE_COMERCIAL' => 35, 'DIRECCION' => 45, 'EMAIL' => 35] as $nombre => $ancho) {
            $letra = $h->getCell([$col($nombre), 1])->getColumn();
            $h->getColumnDimension($letra)->setAutoSize(false)->setWidth($ancho);
        }

        $h->freezePane('B2');
        $h->setAutoFilter('A1:' . $h->getCell([$nCols, 1])->getColumn() . $ultima);
    }

    private function crearHojasReferencia(Spreadsheet $libro, CargaProveedoresCatalogos $catalogos): void
    {
        $tipos = [];
        foreach (CargaProveedoresEsquema::TIPOS as $codigo => $rotulo) {
            $tipos[] = [$rotulo, (string) $codigo];
        }

        $datos = [
            CargaProveedoresEsquema::HOJA_REF_TIPOS      => $tipos,
            CargaProveedoresEsquema::HOJA_REF_PROVINCIAS => $catalogos->filasProvincias(),
            CargaProveedoresEsquema::HOJA_REF_CIUDADES   => $catalogos->filasCiudades(),
            CargaProveedoresEsquema::HOJA_REF_TIPOS_EMP  => $catalogos->filasTiposEmpresa(),
            CargaProveedoresEsquema::HOJA_REF_BANCOS     => $catalogos->filasBancos(),
            CargaProveedoresEsquema::HOJA_REF_RET_RENTA  => $catalogos->filasRetenciones('RENTA'),
            CargaProveedoresEsquema::HOJA_REF_RET_IVA    => $catalogos->filasRetenciones('IVA'),
            CargaProveedoresEsquema::HOJA_REF_SUSTENTOS  => $catalogos->filasSustentos(),
        ];

        foreach (CargaProveedoresEsquema::hojasReferencia() as $nombreHoja => $encabezados) {
            $h = $libro->createSheet();
            $h->setTitle($nombreHoja);

            foreach ($encabezados as $i => $titulo) {
                $h->setCellValueExplicit([$i + 1, 1], $titulo, DataType::TYPE_STRING);
            }
            $this->estilarEncabezado($h, count($encabezados), self::COLOR_REFERENCIA);

            $fila = 2;
            foreach ($datos[$nombreHoja] ?? [] as $registro) {
                foreach (array_values($registro) as $i => $valor) {
                    $h->setCellValueExplicit([$i + 1, $fila], (string) $valor, DataType::TYPE_STRING);
                }
                $fila++;
            }

            for ($c = 1; $c <= count($encabezados); $c++) {
                $h->getColumnDimension($h->getCell([$c, 1])->getColumn())->setAutoSize(true);
            }
            // El concepto de las retenciones es muy largo: ancho fijo.
            if (in_array('CONCEPTO', $encabezados, true)) {
                $letra = $h->getCell([array_search('CONCEPTO', $encabezados, true) + 1, 1])->getColumn();
                $h->getColumnDimension($letra)->setAutoSize(false)->setWidth(90);
            }
            $h->freezePane('A2');
            $h->getProtection()->setSheet(true);
        }
    }

    private function crearHojaConfig(Spreadsheet $libro, int $idEmpresa, string $rotulo): void
    {
        $h = $libro->createSheet();
        $h->setTitle(CargaProveedoresEsquema::HOJA_CONFIG);

        $h->setCellValueExplicit([1, 1], 'id_empresa', DataType::TYPE_STRING);
        $h->setCellValueExplicit([2, 1], (string) $idEmpresa, DataType::TYPE_STRING);
        $h->setCellValueExplicit([1, 2], 'empresa', DataType::TYPE_STRING);
        $h->setCellValueExplicit([2, 2], $rotulo, DataType::TYPE_STRING);
        $h->setCellValueExplicit([1, 3], 'generado', DataType::TYPE_STRING);
        $h->setCellValueExplicit([2, 3], date('Y-m-d H:i:s'), DataType::TYPE_STRING);

        $h->getProtection()->setSheet(true);
        $h->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
    }

    // ─────────────────────────────────────────────────────────────────────────

    private function estilarEncabezado(Worksheet $h, int $nCols, string $colorArgb): void
    {
        if ($nCols < 1) {
            return;
        }
        $rango = 'A1:' . $h->getCell([$nCols, 1])->getColumn() . '1';

        $estilo = $h->getStyle($rango);
        $estilo->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $estilo->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($colorArgb);
        $estilo->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);
        $estilo->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $h->getRowDimension(1)->setRowHeight(22);
    }

    /**
     * Lista desplegable sobre un rango de una columna.
     *
     * @param bool $estricta false = solo sugiere (acepta otro texto).
     */
    private function listaDesplegable(
        Worksheet $h,
        int $columna,
        int $filaInicio,
        int $filaFin,
        string $formula,
        bool $estricta = true
    ): void {
        if ($filaFin < $filaInicio) {
            return;
        }

        $dv = new DataValidation();
        $dv->setType(DataValidation::TYPE_LIST);
        $dv->setErrorStyle($estricta ? DataValidation::STYLE_STOP : DataValidation::STYLE_INFORMATION);
        $dv->setAllowBlank(true);
        $dv->setShowInputMessage(true);
        $dv->setShowErrorMessage(true);
        $dv->setShowDropDown(true);
        $dv->setErrorTitle('Valor no permitido');
        $dv->setError('Elija uno de los valores de la lista.');
        $dv->setFormula1($formula);

        $letra = $h->getCell([$columna, 1])->getColumn();
        $h->setDataValidation($letra . $filaInicio . ':' . $letra . $filaFin, $dv);
    }
}
