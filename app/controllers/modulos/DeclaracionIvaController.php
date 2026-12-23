<?php

declare(strict_types=1);

namespace App\controllers\modulos;

use App\repositories\modulos\DeclaracionIvaRepository;
use App\services\modulos\DeclaracionIvaService;

class DeclaracionIvaController extends BaseModuloController
{
    private $service;
    private $repository;

    protected function getRutaModulo(): string
    {
        return 'modulos/declaracion-iva';
    }

    public function __construct()
    {
        parent::__construct();
        $this->repository = new DeclaracionIvaRepository();
        $this->service    = new DeclaracionIvaService($this->repository);
        $this->verificarMigracionCasilleros();
    }

    private function verificarMigracionCasilleros(): void
    {
        $db = \App\core\Database::getConnection();
        try {
            // Con el esquema al día basta esta consulta; las de abajo (una por columna) solo hacen
            // falta en una base atrasada. Se ejecuta en cada petición del módulo.
            $alDia = (int) $db->query("SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = current_schema() AND (
                    (table_name = 'casilleros_declaracion_sri' AND (
                        column_name IN ('id', 'editado_manualmente', 'concepto', 'tipo_ambiente')
                        OR (column_name = 'id_establecimiento' AND is_nullable = 'YES')))
                    OR (table_name = 'sri_casilleros_etiquetas' AND (
                        column_name IN ('eliminado', 'id', 'fuente_valor')
                        OR (column_name = 'casillero_bruto' AND is_nullable = 'YES'))))")->fetchColumn();
            if ($alDia === 9) {
                return;
            }

            $st = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'casilleros_declaracion_sri' AND column_name = 'id'");
            if ($st->rowCount() === 0) {
                $db->exec("ALTER TABLE casilleros_declaracion_sri ADD COLUMN id SERIAL PRIMARY KEY");
                $db->exec("ALTER TABLE casilleros_declaracion_sri ADD COLUMN editado_manualmente BOOLEAN DEFAULT FALSE");
                $db->exec("ALTER TABLE casilleros_declaracion_sri ADD COLUMN concepto TEXT DEFAULT NULL");
            } else {
                $st2 = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'casilleros_declaracion_sri' AND column_name = 'editado_manualmente'");
                if ($st2->rowCount() === 0) {
                    $db->exec("ALTER TABLE casilleros_declaracion_sri ADD COLUMN editado_manualmente BOOLEAN DEFAULT FALSE");
                }
                $st3 = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'casilleros_declaracion_sri' AND column_name = 'concepto'");
                if ($st3->rowCount() === 0) {
                    $db->exec("ALTER TABLE casilleros_declaracion_sri ADD COLUMN concepto TEXT DEFAULT NULL");
                }
            }

            // Validar que la tabla sri_casilleros_etiquetas tenga la columna eliminado
            $st4 = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'sri_casilleros_etiquetas' AND column_name = 'eliminado'");
            if ($st4->rowCount() === 0) {
                $db->exec("ALTER TABLE sri_casilleros_etiquetas ADD COLUMN eliminado BOOLEAN DEFAULT FALSE");
            }
            
            // Validar que la tabla sri_casilleros_etiquetas tenga la columna id
            $st_id_etq = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'sri_casilleros_etiquetas' AND column_name = 'id'");
            if ($st_id_etq->rowCount() === 0) {
                $db->exec("ALTER TABLE sri_casilleros_etiquetas ADD COLUMN id SERIAL PRIMARY KEY");
            }

            // Validar tipo_ambiente en casilleros_declaracion_sri
            $st5 = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'casilleros_declaracion_sri' AND column_name = 'tipo_ambiente'");
            if ($st5->rowCount() === 0) {
                $db->exec("ALTER TABLE casilleros_declaracion_sri ADD COLUMN tipo_ambiente VARCHAR(1) DEFAULT '1'");
            }

            // id_establecimiento debe permitir NULL (el insert del módulo no lo envía)
            $stEst = $db->query("SELECT is_nullable FROM information_schema.columns WHERE table_name = 'casilleros_declaracion_sri' AND column_name = 'id_establecimiento'");
            $rowEst = $stEst->fetch();
            if ($rowEst && $rowEst['is_nullable'] === 'NO') {
                $db->exec("ALTER TABLE casilleros_declaracion_sri ALTER COLUMN id_establecimiento DROP NOT NULL");
            }

            // casillero_bruto debe permitir NULL: una fila puede tener solo neto o impuesto
            $stBruto = $db->query("SELECT is_nullable FROM information_schema.columns WHERE table_name = 'sri_casilleros_etiquetas' AND column_name = 'casillero_bruto'");
            $rowBruto = $stBruto->fetch();
            if ($rowBruto && $rowBruto['is_nullable'] === 'NO') {
                $db->exec("ALTER TABLE sri_casilleros_etiquetas ALTER COLUMN casillero_bruto DROP NOT NULL");
            }

            // fuente_valor: indica cómo se llena el casillero (montos sincronizados o conteo de documentos)
            $stFuente = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'sri_casilleros_etiquetas' AND column_name = 'fuente_valor'");
            if ($stFuente->rowCount() === 0) {
                $db->exec("ALTER TABLE sri_casilleros_etiquetas ADD COLUMN fuente_valor VARCHAR(50) DEFAULT 'documentos'");
            }
            
            // Validar casillero_bruto, casillero_neto y casillero_impuesto en sri_casilleros_etiquetas
            $st6 = $db->query("SELECT column_name FROM information_schema.columns WHERE table_name = 'sri_casilleros_etiquetas' AND column_name = 'casillero_bruto'");
            if ($st6->rowCount() === 0) {
                $db->exec("ALTER TABLE sri_casilleros_etiquetas RENAME COLUMN casillero TO casillero_bruto");
                $db->exec("ALTER TABLE sri_casilleros_etiquetas ADD COLUMN formula_bruto TEXT DEFAULT ''");
                $db->exec("ALTER TABLE sri_casilleros_etiquetas ADD COLUMN casillero_neto VARCHAR(255) DEFAULT ''");
                $db->exec("ALTER TABLE sri_casilleros_etiquetas ADD COLUMN formula_neto TEXT DEFAULT ''");
                $db->exec("ALTER TABLE sri_casilleros_etiquetas ADD COLUMN casillero_impuesto VARCHAR(255) DEFAULT ''");
                $db->exec("ALTER TABLE sri_casilleros_etiquetas ADD COLUMN formula_impuesto TEXT DEFAULT ''");
            }

        } catch (\Throwable $e) {
            // Ignorar errores de migración si ocurren (por locks u otra causa)
            error_log("Error migracion casilleros: " . $e->getMessage());
        }
    }

    public function index(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        // Por defecto se declara el mes anterior al actual (el año se resuelve más abajo)
        $mes  = $_GET['mes']  ?? date('m', strtotime('first day of last month'));

        // El F104 se presenta por RUC completo y solo se puede generar (asiento/egreso) desde el
        // establecimiento matriz — ver DeclaracionIvaService::generarAsientoDeclaracion(). Si no
        // lo es, la vista solo muestra el aviso, para no dejar entrar a un módulo que igual va a
        // fallar al presionar generar asiento/egreso.
        $empresaRepo = new \App\repositories\modulos\EmpresaRepository();
        $esMatriz    = $empresaRepo->getEsMatriz($idEmpresa);
        $matrizGrupo = $esMatriz ? null : $empresaRepo->getOtraMatrizDelGrupo($idEmpresa);
        $empresaActual = $empresaRepo->getEmisorConfig($idEmpresa);

        $estructura = $this->repository->getEstructuraFormulario();
        // Años de todas las fuentes de la declaración (ventas, compras, retenciones, etc.), de
        // mayor a menor. Por defecto se selecciona el más reciente; si la empresa no tiene
        // movimientos, el del mes anterior. El año pedido por URL se agrega si no está, para que
        // el selector nunca quede vacío ni sin el período elegido.
        $anios = $this->repository->getAniosDeclaracion($idEmpresa);
        $anio  = (int) ($_GET['anio'] ?? ($anios[0] ?? date('Y', strtotime('first day of last month'))));
        if (!in_array($anio, $anios, true)) {
            $anios[] = (int) $anio;
            rsort($anios);
        }

        $this->viewWithLayout('layouts.main', 'modulos/declaracion_iva/index', [
            'titulo' => 'Declaración de IVA (form 104 SRI)',
            'fullWidth' => true,
            'perm' => $this->getPermisos(),
            'anio' => (int) $anio,
            'mes' => $mes,
            'anios' => $anios,
            'estructura' => $estructura,
            'base' => BASE_URL,
            'rutaModulo' => $this->getRutaModulo(),
            'esMatriz' => $esMatriz,
            'matrizGrupo' => $matrizGrupo,
            'empresaActual' => $empresaActual,
        ]);
    }

    public function generarAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $anio = $_GET['anio'] ?? date('Y');
        $periodo = $_GET['periodo'] ?? date('m');
        $tipo = $_GET['tipo_periodo'] ?? 'mensual';

        // Lo que sigue puede tardar y ya no toca la sesión: se suelta para que el usuario pueda
        // seguir trabajando en otras pestañas mientras se genera.
        session_write_close();

        try {
            if ($tipo === 'semestral') {
                if ($periodo == '1') {
                    $fechaDesde = "{$anio}-01-01";
                    $fechaHasta = "{$anio}-06-30";
                } else {
                    $fechaDesde = "{$anio}-07-01";
                    $fechaHasta = "{$anio}-12-31";
                }
            } else {
                $fechaDesde = "{$anio}-{$periodo}-01";
                $fechaHasta = date("Y-m-t", strtotime($fechaDesde));
            }

            $sincronizar = (int)($_GET['sincronizar'] ?? 0) === 1;
            if ($sincronizar) {
                if ($tipo === 'semestral') {
                    for ($m = ($periodo == '1' ? 1 : 7); $m <= ($periodo == '1' ? 6 : 12); $m++) {
                        $mesStr = str_pad((string)$m, 2, '0', STR_PAD_LEFT);
                        $this->service->sincronizarPeriodoGrupo($idEmpresa, (string)$anio, $mesStr, $idUsuario);
                    }
                } else {
                    $this->service->sincronizarPeriodoGrupo($idEmpresa, (string)$anio, (string)$periodo, $idUsuario);
                }
            }

            // "GENERAR" con sincronizar=1 es una reconstrucción explícita desde documentos: no
            // debe pisarse con los valores que ya estén guardados (respetarGuardado=false), o el
            // botón "Recalcular desde documentos" quedaría mostrando lo mismo de siempre.
            $resumenCompleto = $this->service->getResumenCompleto($idEmpresa, $fechaDesde, $fechaHasta, (string) $tipo, (int) $anio, (int) $periodo, $idUsuario, !$sincronizar);
            $detalleDocumentos = $this->service->detalleDocumentosGrupo($idEmpresa, $fechaDesde, $fechaHasta, $idUsuario);

            echo json_encode([
                'ok' => true,
                'resumen_completo' => $resumenCompleto,
                'detalle_documentos' => $detalleDocumentos
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function actualizarCasilleroAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $id = (int)($_POST['id'] ?? 0);
        $nuevoCasillero = trim((string)($_POST['casillero'] ?? ''));

        if ($id <= 0 || !preg_match('/^\d{3}$/', $nuevoCasillero)) {
            echo json_encode(['ok' => false, 'mensaje' => 'Datos inválidos']);
            exit;
        }

        try {
            $this->service->actualizarCasillero($id, $nuevoCasillero, (int) $_SESSION['id_empresa'], (int) $_SESSION['id_usuario']);
            echo json_encode(['ok' => true, 'mensaje' => 'Casillero actualizado exitosamente']);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /**
     * Extrae de $_GET/$_POST los valores de los casilleros editables ("ajuste_615" => "12.34").
     *
     * Acepta CUALQUIER casillero marcado como editable en /config/sri-casilleros-etiquetas, no
     * solo los seis que tienen columna propia en declaracion_iva_cabecera: los ajustes del
     * resumen impositivo (610-614, 622, 623) y la imputación al pago (898) también son campos
     * que solo el contribuyente puede llenar.
     *
     * @return array<string,string> código de casillero => valor tal como llegó
     */
    private function ajustesRecibidos(array $fuente): array
    {
        $ajustes = [];
        foreach ($fuente as $clave => $valor) {
            if (!is_string($clave) || !preg_match('/^ajuste_(\d{3})$/', $clave, $m)) {
                continue;
            }
            if (is_array($valor) || $valor === '' || $valor === null) {
                continue;
            }
            $ajustes[$m[1]] = (string) $valor;
        }
        return $ajustes;
    }

    public function exportarExcel(): void
    {
        $this->requireLeer();

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $anio = $_GET['anio'] ?? date('Y');
        $periodo = $_GET['periodo'] ?? date('m');
        $tipo = $_GET['tipo_periodo'] ?? 'mensual';

        if ($tipo === 'semestral') {
            if ($periodo == '1') {
                $fechaDesde = "{$anio}-01-01";
                $fechaHasta = "{$anio}-06-30";
                $nombreArchivo = "Declaracion_IVA_{$anio}_Semestre1.xlsx";
            } else {
                $fechaDesde = "{$anio}-07-01";
                $fechaHasta = "{$anio}-12-31";
                $nombreArchivo = "Declaracion_IVA_{$anio}_Semestre2.xlsx";
            }
        } else {
            $fechaDesde = "{$anio}-{$periodo}-01";
            $fechaHasta = date("Y-m-t", strtotime($fechaDesde));
            $nombreArchivo = "Declaracion_IVA_{$anio}_{$periodo}.xlsx";
        }

        // Casilleros editables tal como están en el formulario abierto (los envía la vista en la
        // URL). Sin esto el Excel exportaba el valor por defecto del servidor y no lo que el
        // usuario tiene en pantalla cuando ajustó un casillero sin guardar todavía.
        $ajustes = $this->ajustesRecibidos($_GET);

        try {
            $resumenCompleto = $this->service->getResumenCompleto($idEmpresa, $fechaDesde, $fechaHasta, (string) $tipo, (int) $anio, (int) $periodo, $idUsuario, true, $ajustes);
            $detalleDocumentos = $this->service->detalleDocumentosGrupo($idEmpresa, $fechaDesde, $fechaHasta, $idUsuario);

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();

            // ==========================================
            // HOJA 1: RESUMEN 104
            // ==========================================
            $sheet1 = $spreadsheet->getActiveSheet();
            $sheet1->setTitle('Resumen 104');

            // Consultar empresa
            $db = \App\core\Database::getConnection();
            $st = $db->prepare("SELECT nombre FROM empresas WHERE id = ?");
            $st->execute([$idEmpresa]);
            $empresaRow = $st->fetch();
            $nombreEmpresa = $empresaRow['nombre'] ?? 'Empresa ' . $idEmpresa;

            // Fila 1: Nombre de la empresa
            $sheet1->setCellValue('A1', mb_strtoupper($nombreEmpresa, 'UTF-8'));
            $sheet1->mergeCells('A1:G1');
            $sheet1->getStyle('A1')->applyFromArray([
                'font' => ['bold' => true, 'size' => 14],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER]
            ]);

            // Fila 2: Formulario 104 periodo...
            $textoPeriodo = $tipo === 'semestral' ? 'Semestral' : 'Mensual';
            $meses = ['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio',
                      '07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'];
            $textoFecha = $tipo === 'semestral' 
                ? ($periodo == '1' ? "Primer Semestre - {$anio}" : "Segundo Semestre - {$anio}")
                : ($meses[$periodo] ?? $periodo) . " - {$anio}";
            
            $sheet1->setCellValue('A2', "Formulario 104 periodo {$textoPeriodo}, {$textoFecha}");
            $sheet1->mergeCells('A2:G2');
            $sheet1->getStyle('A2')->applyFromArray([
                'font' => ['bold' => true, 'size' => 12],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER]
            ]);

            // Encabezados Hoja 1
            $sheet1->setCellValue('A4', 'Concepto');
            $sheet1->setCellValue('B4', 'Cas. Bruto');
            $sheet1->setCellValue('C4', 'Valor Bruto');
            $sheet1->setCellValue('D4', 'Cas. Neto');
            $sheet1->setCellValue('E4', 'Valor Neto');
            $sheet1->setCellValue('F4', 'Cas. Impuesto');
            $sheet1->setCellValue('G4', 'Impuesto Gen.');

            // Estilos de encabezado Hoja 1
            $headerStyle1 = [
                'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '0D6EFD']],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER]
            ];
            $sheet1->getStyle('A4:G4')->applyFromArray($headerStyle1);
            
            $sheet1->getColumnDimension('A')->setWidth(60);
            $sheet1->getColumnDimension('C')->setWidth(15);
            $sheet1->getColumnDimension('E')->setWidth(15);
            $sheet1->getColumnDimension('G')->setWidth(15);

            $rowIdx = 5;
            $currentSeccion = '';

            $layout = $resumenCompleto['layout'] ?? [];
            $valores = $resumenCompleto['valores'] ?? [];

            // Casilleros que aparecen en el formulario y descripción de cada uno: sirve para
            // detectar los que tienen valor pero NO tienen fila en la estructura (se imprimen al
            // final de la hoja) y para rotular las hojas 2 y 3.
            $descripcionCasillero = [];
            $casillerosEnLayout   = [];
            foreach ($layout as $r) {
                foreach (['casillero_bruto', 'casillero_neto', 'casillero_impuesto'] as $k) {
                    if (!empty($r[$k])) {
                        $casillerosEnLayout[$r[$k]] = true;
                        if (!isset($descripcionCasillero[$r[$k]])) {
                            $descripcionCasillero[$r[$k]] = trim((string)($r['descripcion'] ?? ''));
                        }
                    }
                }
            }

            foreach ($layout as $r) {
                if ($r['seccion'] !== $currentSeccion) {
                    $sheet1->setCellValue('A' . $rowIdx, 'SECCIÓN: ' . $r['seccion']);
                    $sheet1->mergeCells("A{$rowIdx}:G{$rowIdx}");
                    $sheet1->getStyle("A{$rowIdx}")->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E9ECEF']]
                    ]);
                    $rowIdx++;
                    $currentSeccion = $r['seccion'];
                }

                $indentStr = str_repeat('    ', (int)($r['indent'] ?? 0));
                $descFormateada = $indentStr . ($r['descripcion'] ?? '');
                
                $sheet1->setCellValue('A' . $rowIdx, $descFormateada);

                if (($r['tipo'] ?? 'valor') === 'titulo') {
                    $sheet1->mergeCells("A{$rowIdx}:G{$rowIdx}");
                } else {
                    $cBruto = $r['casillero_bruto'] ?? '';
                    $cNeto = $r['casillero_neto'] ?? '';
                    $cImp = $r['casillero_impuesto'] ?? '';

                    $vBruto = $cBruto ? (float)($valores[$cBruto] ?? 0) : null;
                    $vNeto = $cNeto ? (float)($valores[$cNeto] ?? 0) : null;
                    $vImp = $cImp ? (float)($valores[$cImp] ?? 0) : null;

                    if ($cBruto) $sheet1->setCellValueExplicit('B' . $rowIdx, $cBruto, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    if ($vBruto !== null) $sheet1->setCellValue('C' . $rowIdx, $vBruto);
                    
                    if ($cNeto) $sheet1->setCellValueExplicit('D' . $rowIdx, $cNeto, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    if ($vNeto !== null) $sheet1->setCellValue('E' . $rowIdx, $vNeto);
                    
                    if ($cImp) $sheet1->setCellValueExplicit('F' . $rowIdx, $cImp, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    if ($vImp !== null) $sheet1->setCellValue('G' . $rowIdx, $vImp);
                    
                    // Formato de moneda/número
                    $formato = (($r['fuente_valor'] ?? '') !== 'documentos') ? '#,##0' : '#,##0.00';
                    $sheet1->getStyle("C{$rowIdx}")->getNumberFormat()->setFormatCode($formato);
                    $sheet1->getStyle("E{$rowIdx}")->getNumberFormat()->setFormatCode($formato);
                    $sheet1->getStyle("G{$rowIdx}")->getNumberFormat()->setFormatCode($formato);
                }

                if (!empty($r['bold'])) {
                    $sheet1->getStyle("A{$rowIdx}:G{$rowIdx}")->getFont()->setBold(true);
                }

                $rowIdx++;
            }

            // Casilleros con valor que NO tienen fila en la estructura del formulario
            // (/config/sri-casilleros-etiquetas). Antes desaparecían del Excel sin aviso: es la
            // causa típica de "faltan casilleros" (p. ej. el 609 de retenciones de IVA si nadie
            // creó su fila). Se listan aparte para que la exportación nunca pierda información.
            $huerfanos = [];
            foreach ($valores as $codigo => $valor) {
                if (!isset($casillerosEnLayout[$codigo]) && round((float) $valor, 2) != 0.0) {
                    $huerfanos[$codigo] = (float) $valor;
                }
            }
            if ($huerfanos) {
                ksort($huerfanos, SORT_NATURAL);
                $rowIdx++;
                $sheet1->setCellValue('A' . $rowIdx, 'CASILLEROS CON VALOR SIN FILA EN LA ESTRUCTURA DEL FORMULARIO');
                $sheet1->mergeCells("A{$rowIdx}:G{$rowIdx}");
                $sheet1->getStyle("A{$rowIdx}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '842029']],
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8D7DA']]
                ]);
                $rowIdx++;
                $sheet1->setCellValue('A' . $rowIdx, 'Estos valores están sincronizados pero no se muestran en el formulario. Agregue la fila en Configuración → Casilleros SRI.');
                $sheet1->mergeCells("A{$rowIdx}:G{$rowIdx}");
                $sheet1->getStyle("A{$rowIdx}")->getFont()->setItalic(true)->setSize(9);
                $rowIdx++;
                foreach ($huerfanos as $codigo => $valor) {
                    $sheet1->setCellValue('A' . $rowIdx, 'Casillero ' . $codigo . ' (sin descripción configurada)');
                    $sheet1->setCellValueExplicit('B' . $rowIdx, (string) $codigo, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet1->setCellValue('C' . $rowIdx, $valor);
                    $sheet1->getStyle("C{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0.00');
                    $rowIdx++;
                }
            }

            // Fórmulas configuradas que no se están aplicando (misma información que el aviso
            // de la pantalla): un casillero puede estar configurado para sumar otros y salir en
            // blanco porque la fórmula quedó en una columna sin casillero, la fila es de tipo
            // "título" o referencia casilleros que no existen.
            $avisosFormulas = $resumenCompleto['avisos_formulas'] ?? [];
            if ($avisosFormulas) {
                $rowIdx++;
                $sheet1->setCellValue('A' . $rowIdx, 'FÓRMULAS CONFIGURADAS QUE NO SE ESTÁN APLICANDO');
                $sheet1->mergeCells("A{$rowIdx}:G{$rowIdx}");
                $sheet1->getStyle("A{$rowIdx}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '664D03']],
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF3CD']]
                ]);
                $rowIdx++;
                $sheet1->setCellValue('A' . $rowIdx, 'Casillero');
                $sheet1->setCellValue('B' . $rowIdx, 'Fórmula');
                $sheet1->setCellValue('C' . $rowIdx, 'Motivo');
                $sheet1->mergeCells("C{$rowIdx}:G{$rowIdx}");
                $sheet1->getStyle("A{$rowIdx}:G{$rowIdx}")->getFont()->setBold(true);
                $rowIdx++;
                foreach ($avisosFormulas as $a) {
                    $etiqueta = ($a['casillero'] ?? '') !== '' ? 'Casillero ' . $a['casillero'] : 'Fila sin casillero';
                    if (!empty($a['descripcion'])) {
                        $etiqueta .= ' — ' . $a['descripcion'];
                    }
                    $sheet1->setCellValue('A' . $rowIdx, $etiqueta);
                    $sheet1->setCellValueExplicit('B' . $rowIdx, (string) ($a['formula'] ?? ''), \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    $sheet1->setCellValue('C' . $rowIdx, (string) ($a['motivo'] ?? ''));
                    $sheet1->mergeCells("C{$rowIdx}:G{$rowIdx}");
                    $rowIdx++;
                }
            }

            // Notas de crédito que no restan en el casillero que corresponde (mismo aviso que la
            // pantalla): tarifa distinta a la de la factura, o casillero negativo mostrado en 0.
            $avisosNc = $resumenCompleto['avisos_notas_credito'] ?? [];
            if ($avisosNc) {
                $rowIdx++;
                $sheet1->setCellValue('A' . $rowIdx, 'NOTAS DE CRÉDITO QUE NO RESTAN EN EL CASILLERO QUE CORRESPONDE');
                $sheet1->mergeCells("A{$rowIdx}:G{$rowIdx}");
                $sheet1->getStyle("A{$rowIdx}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '664D03']],
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF3CD']]
                ]);
                $rowIdx++;
                $sheet1->setCellValue('A' . $rowIdx, 'Documento / Casillero');
                $sheet1->setCellValue('B' . $rowIdx, 'Valor');
                $sheet1->setCellValue('C' . $rowIdx, 'Motivo');
                $sheet1->mergeCells("C{$rowIdx}:G{$rowIdx}");
                $sheet1->getStyle("A{$rowIdx}:G{$rowIdx}")->getFont()->setBold(true);
                $rowIdx++;
                foreach ($avisosNc as $a) {
                    if (($a['tipo'] ?? '') === 'casillero_negativo') {
                        $etiqueta = 'Casillero ' . $a['casillero'] . (!empty($a['descripcion']) ? ' — ' . $a['descripcion'] : '');
                        $valor = (float) $a['valor'];
                    } else {
                        $etiqueta = 'NC ' . $a['nota_credito'] . ' → factura ' . $a['factura'];
                        $valor = (float) $a['base'];
                    }
                    $sheet1->setCellValue('A' . $rowIdx, $etiqueta);
                    $sheet1->setCellValue('B' . $rowIdx, $valor);
                    $sheet1->getStyle("B{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0.00');
                    $sheet1->setCellValue('C' . $rowIdx, (string) ($a['motivo'] ?? ''));
                    $sheet1->mergeCells("C{$rowIdx}:G{$rowIdx}");
                    $rowIdx++;
                }
            }

            // Notas de crédito que superan a las ventas/compras: lo que se compensó del mes
            // anterior y lo que pasa al casillero "por compensar el próximo mes" (442, 443/453, 543, 544/554).
            $ncPorCompensar = $resumenCompleto['notas_credito_por_compensar'] ?? [];
            if ($ncPorCompensar) {
                $rowIdx++;
                $sheet1->setCellValue('A' . $rowIdx, 'NOTAS DE CRÉDITO POR COMPENSAR');
                $sheet1->mergeCells("A{$rowIdx}:G{$rowIdx}");
                $sheet1->getStyle("A{$rowIdx}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => '055160']],
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'CFF4FC']]
                ]);
                $rowIdx++;
                foreach (['A' => 'Casillero', 'B' => 'Del período', 'C' => 'Pendiente mes anterior', 'D' => 'Compensado', 'E' => 'Queda en', 'F' => 'Pasa al próximo mes', 'G' => 'Casillero destino'] as $col => $txt) {
                    $sheet1->setCellValue($col . $rowIdx, $txt);
                }
                $sheet1->getStyle("A{$rowIdx}:G{$rowIdx}")->getFont()->setBold(true);
                $rowIdx++;
                foreach ($ncPorCompensar as $f) {
                    $sheet1->setCellValue('A' . $rowIdx, $f['casillero'] . (!empty($f['descripcion']) ? ' — ' . $f['descripcion'] : ''));
                    $sheet1->setCellValue('B' . $rowIdx, (float) $f['del_periodo']);
                    $sheet1->setCellValue('C' . $rowIdx, (float) $f['anterior']);
                    $sheet1->setCellValue('D' . $rowIdx, (float) $f['compensado']);
                    $sheet1->setCellValue('E' . $rowIdx, (float) $f['resultado']);
                    $sheet1->setCellValue('F' . $rowIdx, (float) $f['pasa']);
                    $sheet1->setCellValue('G' . $rowIdx, (string) $f['destino']);
                    $sheet1->getStyle("B{$rowIdx}:F{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0.00');
                    $rowIdx++;
                }
            }

            // ==========================================
            // HOJA 2: DETALLE DE CASILLEROS (una fila por casillero)
            // ==========================================
            // Antes cada documento ocupaba UNA fila y sus casilleros se abrían en pares de
            // columnas "Casillero 1 / Valor 1", "Casillero 2 / Valor 2"... Con ese formato el
            // mismo casillero caía en columnas distintas según el documento, así que no se podía
            // filtrar ni sumar por casillero y parecía que faltaba información. Ahora es una
            // tabla plana con autofiltro: una fila por (documento, concepto, casillero).
            $sheet2 = $spreadsheet->createSheet();
            $sheet2->setTitle('Detalle Casilleros');

            // Columnas según «Personalizar» (empresa + usuario): catálogo ColumnasReporte,
            // vista DETALLE. Sin personalizar salen las 11 de siempre, en el mismo orden.
            $colsDetalle = \App\Services\modulos\ReportePersonalizacionService::crear()
                ->resolver($idEmpresa, $this->getRutaModulo(), 'DETALLE')['excel'];
            $anchosDetalle = [
                'origen' => 22, 'documento' => 20, 'fecha' => 12, 'identificacion' => 16,
                'entidad' => 40, 'concepto' => 34, 'casillero' => 11, 'descripcion' => 45,
                'valor' => 15, 'editado' => 12, 'establecimiento' => 26,
            ];
            $letraDe = [];
            $n = 0;
            foreach ($colsDetalle as $clave => $colDef) {
                $letra = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(++$n);
                $letraDe[$clave] = $letra;
                $sheet2->setCellValue($letra . '1', (string) (is_array($colDef['excel'] ?? null) ? $colDef['excel'][0] : ($colDef['excel'] ?? $colDef['titulo'])));
                $sheet2->getColumnDimension($letra)->setWidth($anchosDetalle[$clave] ?? 16);
            }
            $ultimaLetra = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(max(1, $n));
            $sheet2->getStyle("A1:{$ultimaLetra}1")->applyFromArray($headerStyle1);
            $sheet2->getStyle("A1:{$ultimaLetra}1")->getAlignment()->setWrapText(true);

            $texto = \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING;
            $rowIdx = 2;
            foreach ($detalleDocumentos as $d) {
                $docNum = !empty($d['establecimiento'])
                    ? "{$d['establecimiento']}-{$d['punto_emision']}-{$d['secuencial']}"
                    : "ID: {$d['id_origen']}";
                // El concepto llega como "... (Base)" / "... (IVA)": el sufijo ya lo dice el
                // casillero, así que se limpia igual que en la pantalla de Detalle.
                $concepto = preg_replace('/\s*\((Base|IVA)\)$/i', '', (string) ($d['concepto'] ?? ''));
                if (trim((string) $concepto) === '') {
                    $concepto = 'Sin concepto';
                }
                $casillero = (string) ($d['casillero'] ?? '');

                foreach ($letraDe as $clave => $letra) {
                    $celda = $letra . $rowIdx;
                    switch ($clave) {
                        case 'origen':          $sheet2->setCellValue($celda, str_replace('_', ' ', (string) ($d['origen'] ?? ''))); break;
                        case 'documento':       $sheet2->setCellValueExplicit($celda, $docNum, $texto); break;
                        case 'fecha':           $sheet2->setCellValue($celda, !empty($d['fecha']) ? date('d-m-Y', strtotime((string) $d['fecha'])) : ''); break;
                        case 'identificacion':  $sheet2->setCellValueExplicit($celda, (string) ($d['identificacion'] ?? ''), $texto); break;
                        case 'entidad':         $sheet2->setCellValue($celda, (string) ($d['entidad'] ?? '')); break;
                        case 'concepto':        $sheet2->setCellValue($celda, $concepto); break;
                        case 'casillero':       $sheet2->setCellValueExplicit($celda, $casillero, $texto); break;
                        case 'descripcion':     $sheet2->setCellValue($celda, $descripcionCasillero[$casillero] ?? ''); break;
                        case 'valor':
                            $sheet2->setCellValue($celda, (float) ($d['valor'] ?? 0));
                            $sheet2->getStyle($celda)->getNumberFormat()->setFormatCode('#,##0.00');
                            break;
                        case 'editado':         $sheet2->setCellValue($celda, !empty($d['editado_manualmente']) ? 'SI' : ''); break;
                        case 'establecimiento': $sheet2->setCellValue($celda, (string) ($d['_establecimiento_propio'] ?? '')); break;
                    }
                }
                $rowIdx++;
            }

            $ultimaFilaDetalle = $rowIdx - 1;
            if ($ultimaFilaDetalle >= 2) {
                $sheet2->setAutoFilter("A1:{$ultimaLetra}{$ultimaFilaDetalle}");
                // SUBTOTAL(109;...) suma solo las filas visibles: al usar el autofiltro por
                // casillero, entidad o documento, el total se recalcula solo. Valor y
                // Documento son columnas fijas (siempre están).
                $filaTotal = $ultimaFilaDetalle + 2;
                $lv = $letraDe['valor'];
                $ld = $letraDe['documento'];
                $sheet2->setCellValue('A' . $filaTotal, 'TOTAL FILTRADO:');
                $sheet2->setCellValue($lv . $filaTotal, "=SUBTOTAL(109,{$lv}2:{$lv}{$ultimaFilaDetalle})");
                $sheet2->setCellValue('A' . ($filaTotal + 1), 'Filas visibles:');
                $sheet2->setCellValue($lv . ($filaTotal + 1), "=SUBTOTAL(103,{$ld}2:{$ld}{$ultimaFilaDetalle})");
                $sheet2->getStyle("A{$filaTotal}:{$ultimaLetra}" . ($filaTotal + 1))->getFont()->setBold(true);
                $sheet2->getStyle($lv . $filaTotal)->getNumberFormat()->setFormatCode('#,##0.00');
            }
            $sheet2->freezePane('A2');

            // ==========================================
            // HOJA 3: RESUMEN POR CASILLERO (cuadre detalle vs. formulario)
            // ==========================================
            $sheet3 = $spreadsheet->createSheet();
            $sheet3->setTitle('Por Casillero');

            // Suma del detalle por casillero.
            $sumaDetalle   = [];
            $conteoDetalle = [];
            foreach ($detalleDocumentos as $d) {
                $c = (string) ($d['casillero'] ?? '');
                if ($c === '') {
                    continue;
                }
                $sumaDetalle[$c]   = ($sumaDetalle[$c] ?? 0.0) + (float) ($d['valor'] ?? 0);
                $conteoDetalle[$c] = ($conteoDetalle[$c] ?? 0) + 1;
            }

            // Universo de casilleros: todo lo que tenga valor en el formulario MÁS todo lo que
            // aparezca en el detalle, aunque no exista en la estructura del 104.
            $todosCasilleros = [];
            foreach ($valores as $c => $v) {
                if (round((float) $v, 2) != 0.0) {
                    $todosCasilleros[(string) $c] = true;
                }
            }
            foreach ($sumaDetalle as $c => $v) {
                $todosCasilleros[(string) $c] = true;
            }
            uksort($todosCasilleros, function ($a, $b) {
                return strnatcmp((string) $a, (string) $b);
            });

            $colsCas = [
                'A' => ['Casillero', 12],
                'B' => ['Descripción', 55],
                'C' => ['Documentos', 12],
                'D' => ['Suma del detalle', 18],
                'E' => ['Valor en el formulario', 20],
                'F' => ['Diferencia', 14],
                'G' => ['Observación', 45],
            ];
            foreach ($colsCas as $col => $cfgCol) {
                $sheet3->setCellValue($col . '1', $cfgCol[0]);
                $sheet3->getColumnDimension($col)->setWidth($cfgCol[1]);
            }
            $sheet3->getStyle('A1:G1')->applyFromArray($headerStyle1);
            $sheet3->getStyle('A1:G1')->getAlignment()->setWrapText(true);

            $rowIdx = 2;
            foreach (array_keys($todosCasilleros) as $codigo) {
                $sumDet       = round((float) ($sumaDetalle[$codigo] ?? 0), 2);
                $valForm      = round((float) ($valores[$codigo] ?? 0), 2);
                $enLayout     = isset($casillerosEnLayout[$codigo]);
                $tieneDetalle = isset($sumaDetalle[$codigo]);

                $observacion = '';
                if (!$enLayout) {
                    $observacion = 'Sin fila en la estructura: no se ve en el formulario';
                } elseif (!$tieneDetalle) {
                    $observacion = 'Calculado (fórmula, conteo o arrastre): no viene de documentos';
                } elseif (abs($sumDet - $valForm) > 0.01) {
                    $observacion = 'El formulario no coincide con la suma de los documentos';
                }

                $sheet3->setCellValueExplicit('A' . $rowIdx, (string) $codigo, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                $sheet3->setCellValue('B' . $rowIdx, $descripcionCasillero[$codigo] ?? '');
                $sheet3->setCellValue('C' . $rowIdx, (int) ($conteoDetalle[$codigo] ?? 0));
                if ($tieneDetalle) {
                    $sheet3->setCellValue('D' . $rowIdx, $sumDet);
                    $sheet3->setCellValue('F' . $rowIdx, round($valForm - $sumDet, 2));
                }
                $sheet3->setCellValue('E' . $rowIdx, $valForm);
                $sheet3->setCellValue('G' . $rowIdx, $observacion);
                $sheet3->getStyle("D{$rowIdx}:F{$rowIdx}")->getNumberFormat()->setFormatCode('#,##0.00');
                if (!$enLayout) {
                    $sheet3->getStyle("A{$rowIdx}:G{$rowIdx}")->applyFromArray([
                        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F8D7DA']]
                    ]);
                }
                $rowIdx++;
            }
            if ($rowIdx > 2) {
                $sheet3->setAutoFilter('A1:G' . ($rowIdx - 1));
            }
            $sheet3->freezePane('A2');

            // Descarga
            $spreadsheet->setActiveSheetIndex(0);
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="' . $nombreArchivo . '"');
            header('Cache-Control: max-age=0');
            $writer->save('php://output');

        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo "Error al generar Excel: " . $e->getMessage();
        }
        exit;
    }

    // ==========================================================================
    // Declaración guardada: verificar duplicado, guardar, asiento y egreso
    // ==========================================================================

    public function verificarDeclaradoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $anio = (int) ($_GET['anio'] ?? 0);
        $periodo = (int) ($_GET['periodo'] ?? 0);
        $tipo = $_GET['tipo_periodo'] ?? 'mensual';

        try {
            $declaracion = $this->service->verificarDeclarado($idEmpresa, $tipo, $anio, $periodo);
            // Layout (estructura del F104) no depende del período: se envía junto con la
            // declaración para que el navegador pueda pintar el Resumen 104 directo desde
            // el snapshot guardado (valores_casilleros), sin recalcular desde los documentos.
            // El motor le dice al navegador cómo recalcular si el usuario edita un casillero
            // (484 fijado por el sistema, 615/617 calculados, fórmulas por defecto).
            $layout = null;
            $motor = null;
            $total480481 = 0.0;
            if ($declaracion) {
                $declaracion['valores_casilleros'] = json_decode((string) ($declaracion['valores_casilleros'] ?? ''), true) ?: [];
                // Dato interno del arrastre de notas de crédito, no es un casillero.
                unset($declaracion['valores_casilleros'][\App\services\modulos\DeclaracionIvaService::CLAVE_NC_PENDIENTE]);
                $formulario = $this->service->formularioDeclaracionGuardada($idEmpresa);
                $layout = $formulario['layout'];
                $motor = $formulario['motor'];
                $total480481 = round((float) ($declaracion['transferencias_contado'] ?? 0) + (float) ($declaracion['transferencias_credito'] ?? 0), 2);
            }
            echo json_encode([
                'ok' => true, 'declarado' => $declaracion !== null, 'declaracion' => $declaracion,
                'layout' => $layout, 'motor' => $motor, 'total_480_481' => $total480481,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function guardarAjax(): void
    {
        $this->requireCrear();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            $declaracion = $this->service->guardarDeclaracion([
                'id_empresa'    => $idEmpresa,
                'usuario_id'    => $idUsuario,
                'tipo_periodo'  => $_POST['tipo_periodo'] ?? 'mensual',
                'periodo_anio'  => (int) ($_POST['anio'] ?? 0),
                'periodo_valor' => (int) ($_POST['periodo'] ?? 0),
                'observaciones' => trim((string) ($_POST['observaciones'] ?? '')) ?: null,
                'ajuste_615'    => $_POST['ajuste_615'] ?? '',
                'ajuste_617'    => $_POST['ajuste_617'] ?? '',
                'ajuste_481'    => $_POST['ajuste_481'] ?? '',
                'ajuste_484'    => $_POST['ajuste_484'] ?? '',
                'ajuste_486'    => $_POST['ajuste_486'] ?? '',
                'ajuste_902'    => $_POST['ajuste_902'] ?? '',
                // Resto de casilleros editables (610-614, 622, 623, 898…): no tienen columna
                // propia, se guardan dentro del snapshot valores_casilleros.
                'ajustes'       => $this->ajustesRecibidos($_POST),
            ]);
            echo json_encode(['ok' => true, 'declaracion' => $declaracion]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Vincula a la declaración el asiento que el usuario acaba de guardar en el modal estándar. */
    public function vincularAsientoAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idDeclaracion = (int) ($_POST['id_declaracion'] ?? 0);

        try {
            $resultado = $this->service->vincularAsiento($idDeclaracion, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true] + $resultado);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Guarda la cuenta elegida por casillero como sugerencia para el próximo período. */
    public function guardarPlantillaAsientoAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $lineas = json_decode((string) ($_POST['lineas_json'] ?? ''), true) ?: [];

        try {
            $this->service->guardarPlantillaAsiento($idEmpresa, $lineas, $idUsuario);
            echo json_encode(['ok' => true]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function reabrirAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idDeclaracion = (int) ($_POST['id_declaracion'] ?? 0);

        try {
            $declaracion = $this->service->reabrirDeclaracion($idDeclaracion, $idEmpresa, $idUsuario);
            echo json_encode(['ok' => true, 'declaracion' => $declaracion]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function generarEgresoAjax(): void
    {
        $this->requireActualizar();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];
        $idDeclaracion = (int) ($_POST['id_declaracion'] ?? 0);

        try {
            $idEgreso = $this->service->generarEgreso($idDeclaracion, $idEmpresa, $idUsuario, [
                'id_proveedor'             => (int) ($_POST['id_proveedor'] ?? 0),
                'id_egreso_concepto'       => (int) ($_POST['id_egreso_concepto'] ?? 0),
                'id_forma_pago'            => (int) ($_POST['id_forma_pago'] ?? 0),
                'id_punto_emision'         => (int) ($_POST['id_punto_emision'] ?? 0),
                'fecha'                    => $_POST['fecha'] ?? date('Y-m-d'),
                'monto'                    => $_POST['monto'] ?? '',
                'tipo_operacion_bancaria'  => $_POST['tipo_operacion_bancaria'] ?? '',
                'numero_cheque'            => $_POST['numero_cheque'] ?? '',
                'fecha_cobro'              => $_POST['fecha_cobro'] ?? '',
            ]);
            echo json_encode(['ok' => true, 'id_egreso' => $idEgreso]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Datos auxiliares para el modal de "Generar egreso": conceptos, formas de pago y puntos de emisión. */
    public function datosEgresoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $idUsuario = (int) $_SESSION['id_usuario'];

        try {
            $empresaModel = new \App\models\Empresa();
            $establecimientos = $empresaModel->getEstablecimientos($idEmpresa);
            $puntos = [];
            if (!empty($establecimientos)) {
                $puntos = $empresaModel->getPuntosEmision((int) $establecimientos[0]['id']);
            }

            $fpRepo = new \App\repositories\modulos\FormaPagoRepository();
            $formasPago = $fpRepo->getFormasFiltradas($idEmpresa, 'EGRESO');

            $egRepo = new \App\repositories\modulos\EgresoRepository();
            // Solo conceptos libres (comportamiento GENERAL): los que tienen comportamiento
            // ligado a un módulo (COMPRA, ROL, ANTICIPO_*, etc.) los asigna ese módulo, no el
            // usuario a mano — igual criterio que $conceptosSelect en Egresos/Ingresos.
            $conceptos = array_values(array_filter(
                $egRepo->getConceptosEgreso($idEmpresa),
                fn ($c) => ($c['comportamiento'] ?? 'GENERAL') === 'GENERAL'
            ));

            $prefSvc = new \App\Services\UsuarioPreferenciaService(new \App\repositories\UsuarioPreferenciaRepository());
            $prefs = $prefSvc->obtenerPreferencias($idUsuario, $idEmpresa, 'declaracion_iva');
            $idProveedorSugerido = (int) ($prefs['id_proveedor_egreso_default'] ?? 0);
            $proveedorSugerido = null;
            if ($idProveedorSugerido > 0) {
                $proveedorSugerido = (new \App\repositories\modulos\ProveedorRepository())->getDetalleCompleto($idProveedorSugerido, $idEmpresa);
            }

            echo json_encode([
                'ok' => true, 'puntos_emision' => $puntos, 'formas_pago' => $formasPago, 'conceptos' => $conceptos,
                'proveedor_sugerido' => $proveedorSugerido,
            ]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    public function getProveedoresAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idEmpresa = (int) $_SESSION['id_empresa'];
        $q = trim($_GET['q'] ?? '');

        try {
            $repo = new \App\repositories\modulos\ProveedorRepository();
            $result = $repo->getListado($idEmpresa, $q, 1, 15, 'razon_social', 'ASC');
            echo json_encode(['ok' => true, 'data' => $result['rows']]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Vista previa del siguiente secuencial de Egresos para el punto de emisión elegido en el modal. */
    public function getSecuencialEgresoAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idPunto = (int) ($_GET['id_punto_emision'] ?? 0);
        // Fecha del documento: solo pesa si este tipo numera por fecha de emisión
        // (Empresa → Secuenciales); en modo consecutivo el servidor la ignora.
        $fecha   = trim($_GET['fecha'] ?? '') ?: null;

        try {
            $secService = new \App\Services\SecuencialService();
            $res = $secService->obtenerSiguienteSecuencial($idPunto, 'Egresos', $fecha);
            echo json_encode(array_merge(['ok' => true], $res));
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }

    /** Sugiere el siguiente número de cheque para la forma de pago elegida en el modal de egreso. */
    public function getUltimoChequeAjax(): void
    {
        $this->requireLeer();
        header('Content-Type: application/json');

        $idForma = (int) ($_GET['id_forma_pago'] ?? 0);
        if ($idForma <= 0) {
            echo json_encode(['ok' => false, 'mensaje' => 'Forma de pago inválida']);
            exit;
        }

        try {
            $egSvc = new \App\Services\modulos\EgresoService(
                new \App\repositories\modulos\EgresoRepository(),
                new \App\Rules\modulos\EgresoRules(),
                new \App\Services\LogSistemaService()
            );
            $ultimo = $egSvc->getUltimoNumeroCheque($idForma);

            $siguiente = '';
            if ($ultimo && preg_match('/^(\d+)$/', $ultimo, $matches)) {
                $siguiente = str_pad((string) ((int) $matches[1] + 1), strlen($ultimo), '0', STR_PAD_LEFT);
            }

            echo json_encode(['ok' => true, 'ultimo' => $ultimo, 'siguiente' => $siguiente]);
        } catch (\Throwable $e) {
            \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => __FUNCTION__]);
            echo json_encode(['ok' => false, 'mensaje' => $e->getMessage()]);
        }
        exit;
    }
}
