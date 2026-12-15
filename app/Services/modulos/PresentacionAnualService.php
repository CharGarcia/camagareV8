<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\repositories\modulos\PresentacionAnualRepository;
use App\Rules\modulos\DatosSocietariosRules;
use App\Rules\modulos\PresentacionAnualRules;
use App\Services\GuardadoUnicoService;
use App\Services\LogSistemaService;
use RuntimeException;

/**
 * Presentación anual de estados financieros (Estados Financieros › Presentación anual):
 * el paquete del año para la Superintendencia de Compañías con una copia fija de las cifras
 * (los 4 estados del año y del anterior) y sus notas explicativas, que se generan con un
 * texto base al crear la presentación y el usuario completa o cambia.
 *
 * Borrador: se pueden actualizar las cifras y editar las notas. Cerrada: no cambia (se
 * reabre con permiso de actualizar). Cada escritura va en su transacción y queda en log_sistema.
 */
class PresentacionAnualService
{
    private const MODULO_GUARDADO = 'ef_presentacion';
    private const MODULO_GUARDADO_NOTA = 'ef_presentacion_nota';

    private const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    public function __construct(
        private PresentacionAnualRepository $repo = new PresentacionAnualRepository(),
        private PresentacionAnualRules $rules = new PresentacionAnualRules(),
        private LogSistemaService $log = new LogSistemaService(),
        private ?PresentacionAnualCifrasService $cifras = null,
        private ?DatosSocietariosService $societarios = null,
        private GuardadoUnicoService $guardado = new GuardadoUnicoService()
    ) {
        $this->cifras ??= new PresentacionAnualCifrasService();
        $this->societarios ??= new DatosSocietariosService();
    }

    public function tablasListas(): bool
    {
        return $this->repo->tablasListas() && $this->societarios->tablasListas();
    }

    public function listar(int $idEmpresa): array
    {
        $this->exigirTablas();
        return $this->repo->listar($idEmpresa);
    }

    /**
     * Lo que muestra la ventana de una presentación: sus datos (sin las cifras completas),
     * el resumen de totales, las notas y las cuentas que se pueden anexar a una nota.
     */
    public function getDetalle(int $id, int $idEmpresa): array
    {
        $this->exigirTablas();
        $p = $this->exigirPresentacion($id, $idEmpresa);
        $cifras = $this->decodificar($p['cifras']);
        unset($p['cifras']);

        return [
            'presentacion' => $p,
            'resumen'      => [
                'esf'       => $cifras['esf']['totales'] ?? [],
                'eri'       => $cifras['eri']['totales'] ?? [],
                'ecp_error' => $cifras['ecp_error'] ?? null,
                'efe_error' => $cifras['efe_error'] ?? null,
                'ecp_ok'    => !empty($cifras['ecp']),
                'efe_ok'    => !empty($cifras['efe']),
            ],
            'notas'   => $this->repo->getNotas($id, $idEmpresa),
            'cuentas' => $this->cuentasAnexables($cifras),
        ];
    }

    /**
     * Crea la presentación del año con sus cifras y las notas base. Devuelve
     * ['id' => …, 'existente' => bool] (existente: el mismo formulario ya la había creado).
     */
    public function crear(int $idEmpresa, int $idUsuario, array $in, ?string $token): array
    {
        $this->exigirTablas();
        $d = $this->rules->normalizarCreacion($in);

        // Las cifras se calculan antes de abrir la transacción: es solo lectura y puede tardar.
        $cifras = $this->cifras->calcular($idEmpresa, $d['anio']);

        $this->repo->beginTransaction();
        try {
            if ($previo = $this->guardado->previo($token, $idEmpresa, self::MODULO_GUARDADO)) {
                $this->repo->rollBack();
                return ['id' => $previo['id_registro'], 'existente' => true];
            }
            $this->repo->lockAnio($idEmpresa, $d['anio']);
            if ($this->repo->existeAnio($idEmpresa, $d['anio'])) {
                throw new \InvalidArgumentException('Ya existe la presentación de ' . $d['anio'] . '. Ábrala de la lista.');
            }
            if ($d['primer_ejercicio'] && !$this->repo->primerEjercicioListo()) {
                throw new \InvalidArgumentException('Falta aplicar en la base de datos el script database/2026-12-15_presentacion_primer_ejercicio.sql.');
            }
            $id = $this->repo->crear($idEmpresa, $d['anio'], $d['nivel'], $this->json($cifras), $idUsuario, $d['primer_ejercicio']);

            $orden = 0;
            foreach ($this->notasBase($idEmpresa, $cifras, $d['primer_ejercicio']) as $nota) {
                $this->repo->crearNota($idEmpresa, $id, $orden += 10, $nota, $idUsuario);
            }

            $this->log->registrar($idUsuario, $idEmpresa, 'crear', 'ef_presentaciones', $id, null,
                $d + ['notas_base' => $orden / 10, 'totales' => PresentacionAnualCifrasService::resumen($cifras)]);
            $this->guardado->registrar($token, $idEmpresa, self::MODULO_GUARDADO, $id, (string) $d['anio'], $idUsuario);
            $this->repo->commit();
            return ['id' => $id, 'existente' => false];
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Vuelve a tomar las cifras de la contabilidad (solo en borrador). Las notas no cambian. */
    public function actualizarCifras(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->exigirTablas();
        $p = $this->exigirPresentacion($id, $idEmpresa);
        $this->rules->exigirBorrador($p);
        $cifras = $this->cifras->calcular($idEmpresa, (int) $p['anio']);

        $this->repo->beginTransaction();
        try {
            $this->repo->lockPresentacion($id);
            $p = $this->exigirPresentacion($id, $idEmpresa); // pudo cerrarse mientras se calculaba
            $this->rules->exigirBorrador($p);
            $this->repo->actualizarCifras($id, $idEmpresa, $this->json($cifras), $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'actualizar_cifras', 'ef_presentaciones', $id,
                ['cifras_at' => $p['cifras_at'], 'totales' => PresentacionAnualCifrasService::resumen($this->decodificar($p['cifras']))],
                ['totales' => PresentacionAnualCifrasService::resumen($cifras)]);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Nivel de cuentas que muestran los estados y observaciones internas. */
    /**
     * Guarda nivel, observaciones y «primer ejercicio». Si «primer ejercicio» cambió, ajusta las
     * frases base de las notas y devuelve ['cambio' => true, 'notas' => ajustadas].
     *
     * @return array{cambio:bool, notas:int}
     */
    public function guardarDatos(int $id, int $idEmpresa, int $idUsuario, array $in): array
    {
        $this->exigirTablas();
        $d = $this->rules->normalizarDatos($in);
        $this->repo->beginTransaction();
        try {
            $this->repo->lockPresentacion($id);
            $p = $this->exigirPresentacion($id, $idEmpresa);
            $this->rules->exigirBorrador($p);
            $antes = self::esPrimerEjercicio($p);
            if ($d['primer_ejercicio'] !== $antes && !$this->repo->primerEjercicioListo()) {
                throw new \InvalidArgumentException('Falta aplicar en la base de datos el script database/2026-12-15_presentacion_primer_ejercicio.sql.');
            }
            $this->repo->actualizarDatos($id, $idEmpresa, $d['nivel'], $d['observaciones'], $idUsuario, $d['primer_ejercicio']);
            $cambio = $d['primer_ejercicio'] !== $antes;
            $notas = $cambio ? $this->ajustarNotasPeriodo($id, $idEmpresa, $idUsuario, (int) $p['anio'], $d['primer_ejercicio']) : 0;
            $this->log->registrar($idUsuario, $idEmpresa, 'actualizar', 'ef_presentaciones', $id,
                ['nivel' => (int) $p['nivel'], 'observaciones' => $p['observaciones'], 'primer_ejercicio' => $antes],
                $d + ($cambio ? ['notas_ajustadas' => $notas] : []));
            $this->repo->commit();
            return ['cambio' => $cambio, 'notas' => $notas];
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Cierra (ya no cambia) o reabre la presentación. */
    public function cambiarEstado(int $id, int $idEmpresa, int $idUsuario, string $estado): void
    {
        $this->exigirTablas();
        $estado = $this->rules->normalizarEstado($estado);
        $this->repo->beginTransaction();
        try {
            $this->repo->lockPresentacion($id);
            $p = $this->exigirPresentacion($id, $idEmpresa);
            if ($p['estado'] === $estado) {
                throw new \InvalidArgumentException($estado === 'cerrada' ? 'La presentación ya está cerrada.' : 'La presentación ya está en borrador.');
            }
            if ($estado === 'cerrada' && empty($this->decodificar($p['cifras']))) {
                throw new \InvalidArgumentException('La presentación no tiene cifras. Use «Actualizar cifras» antes de cerrarla.');
            }
            $this->repo->cambiarEstado($id, $idEmpresa, $estado, $idUsuario);
            if ($estado === 'borrador') {
                // Lo firmado ya no corresponde a lo que se va a cambiar: el proceso de firmas se anula.
                (new PresentacionFirmasService())->anularProceso($id, $idEmpresa, $idUsuario);
            }
            $this->log->registrar($idUsuario, $idEmpresa, $estado === 'cerrada' ? 'cerrar' : 'reabrir', 'ef_presentaciones', $id,
                ['estado' => $p['estado']], ['estado' => $estado]);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Eliminación lógica (solo en borrador), con sus notas. */
    public function eliminar(int $id, int $idEmpresa, int $idUsuario): void
    {
        $this->exigirTablas();
        $this->repo->beginTransaction();
        try {
            $this->repo->lockPresentacion($id);
            $p = $this->exigirPresentacion($id, $idEmpresa);
            $this->rules->exigirBorrador($p);
            $this->repo->eliminar($id, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'eliminar', 'ef_presentaciones', $id,
                ['anio' => (int) $p['anio'], 'estado' => $p['estado']], null);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    // ─── Notas ────────────────────────────────────────────────────────────

    /**
     * Crea ($idNota = 0, al final) o actualiza una nota. Devuelve
     * ['id' => …, 'existente' => bool] (existente: el mismo formulario ya la había creado).
     */
    public function guardarNota(int $idEmpresa, int $idUsuario, int $idPresentacion, int $idNota, array $in, ?string $token): array
    {
        $this->exigirTablas();
        $this->repo->beginTransaction();
        try {
            if ($idNota === 0 && ($previo = $this->guardado->previo($token, $idEmpresa, self::MODULO_GUARDADO_NOTA))) {
                $this->repo->rollBack();
                return ['id' => $previo['id_registro'], 'existente' => true];
            }
            $this->repo->lockPresentacion($idPresentacion);
            $p = $this->exigirPresentacion($idPresentacion, $idEmpresa);
            $this->rules->exigirBorrador($p);
            $d = $this->rules->normalizarNota($in, array_column($this->cuentasAnexables($this->decodificar($p['cifras'])), 'codigo'));

            if ($idNota > 0) {
                $antes = $this->exigirNota($idNota, $idPresentacion, $idEmpresa);
                $this->repo->actualizarNota($idNota, $idEmpresa, $d, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, 'actualizar', 'ef_presentacion_notas', $idNota, $this->notaLog($antes), $this->notaLog($d));
            } else {
                $idNota = $this->repo->crearNota($idEmpresa, $idPresentacion, $this->repo->maxOrden($idPresentacion, $idEmpresa) + 10, $d, $idUsuario);
                $this->log->registrar($idUsuario, $idEmpresa, 'crear', 'ef_presentacion_notas', $idNota, null, $this->notaLog($d) + ['id_presentacion' => $idPresentacion]);
                $this->guardado->registrar($token, $idEmpresa, self::MODULO_GUARDADO_NOTA, $idNota, null, $idUsuario);
            }
            $this->repo->commit();
            return ['id' => $idNota, 'existente' => false];
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    public function eliminarNota(int $idEmpresa, int $idUsuario, int $idPresentacion, int $idNota): void
    {
        $this->exigirTablas();
        $this->repo->beginTransaction();
        try {
            $this->repo->lockPresentacion($idPresentacion);
            $this->rules->exigirBorrador($this->exigirPresentacion($idPresentacion, $idEmpresa));
            $antes = $this->exigirNota($idNota, $idPresentacion, $idEmpresa);
            $this->repo->eliminarNota($idNota, $idEmpresa, $idUsuario);
            $this->log->registrar($idUsuario, $idEmpresa, 'eliminar', 'ef_presentacion_notas', $idNota, $this->notaLog($antes), null);
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    /** Sube (-1) o baja (+1) una nota un lugar; renumera el orden de todas (10, 20, 30…). */
    public function moverNota(int $idEmpresa, int $idUsuario, int $idPresentacion, int $idNota, int $direccion): void
    {
        $this->exigirTablas();
        $this->repo->beginTransaction();
        try {
            $this->repo->lockPresentacion($idPresentacion);
            $this->rules->exigirBorrador($this->exigirPresentacion($idPresentacion, $idEmpresa));
            $ids = array_map('intval', array_column($this->repo->getNotas($idPresentacion, $idEmpresa), 'id'));
            $pos = array_search($idNota, $ids, true);
            if ($pos === false) {
                throw new RuntimeException('La nota no existe o fue eliminada.');
            }
            $dest = $pos + ($direccion < 0 ? -1 : 1);
            if ($dest >= 0 && $dest < count($ids)) {
                [$ids[$pos], $ids[$dest]] = [$ids[$dest], $ids[$pos]];
                foreach ($ids as $i => $idN) {
                    $this->repo->setOrdenNota($idN, $idEmpresa, ($i + 1) * 10, $idUsuario);
                }
                $this->log->registrar($idUsuario, $idEmpresa, 'ordenar', 'ef_presentacion_notas', $idNota,
                    ['posicion' => $pos + 1], ['posicion' => $dest + 1]);
            }
            $this->repo->commit();
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    // ─── PDF ──────────────────────────────────────────────────────────────

    /** Todo lo que necesita el PDF del paquete. */
    public function datosPdf(int $id, int $idEmpresa): array
    {
        $this->exigirTablas();
        $p = $this->exigirPresentacion($id, $idEmpresa);
        $cifras = $this->decodificar($p['cifras']);
        if (!$cifras) {
            throw new \InvalidArgumentException('La presentación no tiene cifras. Use «Actualizar cifras».');
        }
        $soc = $this->societarios->getDatos($idEmpresa);
        return [
            'presentacion' => $p,
            'cifras'       => $cifras,
            'notas'        => $this->repo->getNotas($id, $idEmpresa),
            'empresa'      => (new \App\models\Empresa())->getPorId($idEmpresa) ?? [],
            'ficha'        => $soc['ficha'],
            'socios'       => array_values(array_filter($soc['socios'], static fn (array $s): bool => $s['estado'] === 'activo')),
            // Firma del representante legal: el administrador activo marcado como tal (si hay).
            'representante' => array_values(array_filter($soc['administradores'],
                static fn (array $a): bool => $a['estado'] === 'activo' && !empty($a['es_representante_legal'])))[0] ?? null,
        ];
    }

    public function exportarPdf(int $id, int $idEmpresa): void
    {
        (new PresentacionAnualPdfService())->exportar($this->datosPdf($id, $idEmpresa));
    }

    // ─── Notas base ───────────────────────────────────────────────────────

    /**
     * Notas con las que nace la presentación: información general y bases de preparación
     * (con los datos societarios), políticas contables (texto base a revisar), una nota por
     * cada cuenta de nivel 3 del Estado de Situación y de nivel 2 del de Resultados que tenga
     * saldo y detalle, capital social (con los socios), hechos posteriores y aprobación.
     *
     * @return list<array{titulo:string, contenido:?string, anexo:?string, cuenta_codigo:?string}>
     */
    /** Párrafo «Período cubierto» de la nota de bases de preparación. */
    private static function periodoCubierto(int $anio, bool $primer): string
    {
        $corte = '31 de diciembre de ' . $anio;
        return $primer
            ? '<p><strong>Período cubierto.</strong> Comprenden el estado de situación financiera al ' . $corte . ' y los '
              . 'estados de resultados integrales, de cambios en el patrimonio y de flujos de efectivo por el período terminado en '
              . 'esa fecha. Es el primer ejercicio económico de la compañía, por lo que no se presentan cifras comparativas.</p>'
            : '<p><strong>Período cubierto.</strong> Comprenden los estados de situación financiera al ' . $corte . ' y '
              . ($anio - 1) . ', y los estados de resultados integrales, de cambios en el patrimonio y de flujos de efectivo por '
              . 'los años terminados en esas fechas.</p>';
    }

    /** Primera línea de las notas por cuenta. */
    private static function saldoTexto(int $anio, bool $primer): string
    {
        return '<p>Al 31 de diciembre de ' . $anio . ($primer ? '' : ' y ' . ($anio - 1)) . ', el saldo se compone de la siguiente manera:</p>';
    }

    /**
     * Al marcar o desmarcar «primer ejercicio», cambia en las notas las dos frases base que nombran
     * el período, solo donde siguen tal como las escribió el sistema (no toca texto del usuario).
     *
     * @return int notas ajustadas
     */
    private function ajustarNotasPeriodo(int $id, int $idEmpresa, int $idUsuario, int $anio, bool $primer): int
    {
        $cambios = [
            self::periodoCubierto($anio, !$primer) => self::periodoCubierto($anio, $primer),
            self::saldoTexto($anio, !$primer)      => self::saldoTexto($anio, $primer),
        ];
        $n = 0;
        foreach ($this->repo->getNotas($id, $idEmpresa) as $nota) {
            $nuevo = strtr((string) $nota['contenido'], $cambios);
            if ($nuevo !== (string) $nota['contenido']) {
                $this->repo->actualizarNota((int) $nota['id'], $idEmpresa, ['contenido' => $nuevo] + $nota, $idUsuario);
                $n++;
            }
        }
        return $n;
    }

    /** Primer ejercicio de la compañía: los estados se presentan sin el año anterior. */
    public static function esPrimerEjercicio(array $presentacion): bool
    {
        return PresentacionAnualRules::siNo($presentacion['primer_ejercicio'] ?? false);
    }

    private function notasBase(int $idEmpresa, array $cifras, bool $primerEjercicio = false): array
    {
        $soc = $this->societarios->getDatos($idEmpresa);
        $f = $soc['ficha'] ?? [];
        $emp = (new \App\models\Empresa())->getPorId($idEmpresa) ?? [];
        $anio = (int) $cifras['anio'];
        $corte = '31 de diciembre de ' . $anio;
        $e = static fn (?string $v): string => htmlspecialchars(trim((string) $v), ENT_QUOTES, 'UTF-8');
        $falta = static fn (string $que): string => '<strong>[' . $que . ']</strong>';
        $razon = $e($emp['nombre'] ?? '') ?: $falta('razón social');
        $tipo = DatosSocietariosRules::TIPOS_COMPANIA[$f['tipo_compania'] ?? ''] ?? null;
        $marco = DatosSocietariosRules::MARCOS_CONTABLES[$f['marco_contable'] ?? ''] ?? 'NIIF para PYMES';
        $junta = ($f['tipo_compania'] ?? '') === 'CIA_LTDA' ? 'Socios' : 'Accionistas';

        $notas = [];

        // 1. Información general
        $p1 = $razon . ($tipo ? ' es una ' . $e(mb_strtolower($tipo)) : ' es una compañía')
            . ' constituida en la República del Ecuador'
            . (!empty($f['fecha_constitucion']) ? ' el ' . $this->fechaLarga($f['fecha_constitucion']) : '')
            . (!empty($f['fecha_inscripcion_rm']) ? ' e inscrita en el Registro Mercantil el ' . $this->fechaLarga($f['fecha_inscripcion_rm']) : '')
            . (!empty($f['plazo_duracion_anios']) ? ', con un plazo de duración de ' . (int) $f['plazo_duracion_anios'] . ' años' : '') . '.';
        $p2 = 'Su Registro Único de Contribuyentes es ' . ($e($emp['ruc'] ?? '') ?: $falta('RUC'))
            . (!empty($f['expediente_supercias']) ? ' y su expediente en la Superintendencia de Compañías, Valores y Seguros es el N.º ' . $e($f['expediente_supercias']) : '')
            . '. Su domicilio principal es ' . ($e($emp['direccion'] ?? '') ?: $falta('dirección')) . '.';
        $p3 = 'Su objeto social es: ' . (!empty($f['objeto_social']) ? $e($f['objeto_social']) : $falta('describa el objeto social')) . '.';
        $notas[] = $this->nota('Información general', "<p>{$p1}</p><p>{$p2}</p><p>{$p3}</p>");

        // 2. Bases de preparación
        $notas[] = $this->nota('Bases de preparación de los estados financieros',
            '<p><strong>Declaración de cumplimiento.</strong> Los estados financieros se han preparado de acuerdo con las '
            . $e($marco) . ' emitidas por el Consejo de Normas Internacionales de Contabilidad (IASB), adoptadas en el Ecuador '
            . 'por la Superintendencia de Compañías, Valores y Seguros.</p>'
            . '<p><strong>Moneda funcional y de presentación.</strong> Las cifras se presentan en dólares de los Estados Unidos de '
            . 'América, moneda de curso legal en el Ecuador.</p>'
            . '<p><strong>Base de medición.</strong> Los estados financieros se han preparado sobre la base del costo histórico, '
            . 'excepto por las partidas que las normas exigen medir a otro valor.</p>'
            . self::periodoCubierto($anio, $primerEjercicio));

        // 3. Políticas contables (texto base a revisar)
        $notas[] = $this->nota('Resumen de las principales políticas contables',
            '<p>' . $falta('Revise y ajuste estas políticas a las que aplica la compañía') . '</p>'
            . '<p><strong>Efectivo y equivalentes de efectivo.</strong> Incluyen el efectivo en caja, los depósitos a la vista en '
            . 'bancos y las inversiones de alta liquidez con vencimiento de hasta tres meses.</p>'
            . '<p><strong>Cuentas por cobrar comerciales.</strong> Se reconocen al valor de la factura y se reducen por la '
            . 'estimación de las cuentas de dudosa recuperación.</p>'
            . '<p><strong>Inventarios.</strong> Se miden al menor entre el costo y el precio de venta estimado menos los costos de '
            . 'terminación y venta. El costo se determina por el método del costo promedio ponderado.</p>'
            . '<p><strong>Propiedades, planta y equipo.</strong> Se miden al costo menos la depreciación acumulada. La depreciación '
            . 'se calcula por el método de línea recta según la vida útil estimada de cada activo.</p>'
            . '<p><strong>Cuentas por pagar.</strong> Se reconocen al valor de la obligación con los proveedores.</p>'
            . '<p><strong>Reconocimiento de ingresos.</strong> Los ingresos se reconocen cuando se transfieren al cliente los '
            . 'riesgos y beneficios de los bienes o cuando se presta el servicio, y se miden al valor de la contraprestación.</p>'
            . '<p><strong>Participación de trabajadores e impuesto a la renta.</strong> Se calculan con las tasas vigentes sobre la '
            . 'utilidad del ejercicio, conforme al Código del Trabajo y a la Ley de Régimen Tributario Interno.</p>');

        // 4. Una nota por cuenta con saldo y detalle
        $saldoTexto = self::saldoTexto($anio, $primerEjercicio);
        foreach ($this->cuentasAnexables($cifras) as $c) {
            if ($c['para_nota']) {
                $notas[] = $this->nota($this->tituloCuenta($c['nombre']), $saldoTexto, 'cuenta', $c['codigo']);
            }
        }

        // 5. Capital social
        if (!empty($f['capital_suscrito']) || !empty($soc['socios'])) {
            $unidad = ($f['tipo_compania'] ?? '') === 'CIA_LTDA' ? 'participaciones' : 'acciones';
            $txt = '<p>Al ' . $corte . ', el capital suscrito de la compañía es de USD '
                . (!empty($f['capital_suscrito']) ? number_format((float) $f['capital_suscrito'], 2, '.', ',') : $falta('capital suscrito'))
                . (!empty($f['valor_nominal']) && !empty($f['capital_suscrito']) && (float) $f['valor_nominal'] > 0
                    ? ', dividido en ' . number_format((float) $f['capital_suscrito'] / (float) $f['valor_nominal'], 0, '.', ',') . ' ' . $unidad
                      . ' de USD ' . number_format((float) $f['valor_nominal'], 2, '.', ',') . ' cada una'
                    : '')
                . (!empty($f['capital_pagado']) ? '; el capital pagado asciende a USD ' . number_format((float) $f['capital_pagado'], 2, '.', ',') : '')
                . '.</p>' . (!empty($soc['socios']) ? '<p>Su composición es la siguiente:</p>' : '');
            $notas[] = $this->nota('Capital social', $txt, !empty($soc['socios']) ? 'socios' : null);
        }

        // 6. Hechos posteriores y aprobación
        $notas[] = $this->nota('Hechos posteriores',
            '<p>Entre el ' . $corte . ' y la fecha de emisión de estos estados financieros no se produjeron eventos que, en '
            . 'opinión de la Administración, pudieran tener un efecto significativo sobre ellos.</p>');
        $notas[] = $this->nota('Aprobación de los estados financieros',
            '<p>Los estados financieros por el año terminado el ' . $corte . ' han sido aprobados por la Administración y '
            . 'serán presentados a la Junta General de ' . $junta . ' para su aprobación definitiva.</p>');

        return $notas;
    }

    private function nota(string $titulo, string $html, ?string $anexo = null, ?string $cuenta = null): array
    {
        return [
            'titulo'        => $titulo,
            'contenido'     => $this->rules->sanearHtml($html) ?: null,
            'anexo'         => $anexo,
            'cuenta_codigo' => $cuenta,
        ];
    }

    /**
     * Cuentas cuyo detalle se puede anexar a una nota: las de nivel 2 a 4 del Estado de
     * Situación y del de Resultados que tienen alguna subcuenta en las cifras. para_nota:
     * las que reciben una nota al crear la presentación (nivel 3 del ESF, nivel 2 del ERI,
     * con saldo en alguno de los dos años).
     *
     * @return list<array{codigo:string, nombre:string, nivel:int, estado:string, para_nota:bool}>
     */
    private function cuentasAnexables(?array $cifras): array
    {
        if (!$cifras) {
            return [];
        }
        $out = [];
        foreach (['esf' => 3, 'eri' => 2] as $estado => $nivelNota) {
            foreach ($cifras[$estado]['filas'] ?? [] as $filas) {
                foreach ($filas as $i => $r) {
                    if (!empty($r['resultado']) || $r['nivel'] < 2 || $r['nivel'] > 4) {
                        continue;
                    }
                    $sig = $filas[$i + 1] ?? null;
                    $tieneHijas = $sig !== null && empty($sig['resultado']) && str_starts_with((string) $sig['codigo'], $r['codigo'] . '.');
                    if (!$tieneHijas) {
                        continue;
                    }
                    $out[] = [
                        'codigo'    => $r['codigo'],
                        'nombre'    => $r['nombre'],
                        'nivel'     => (int) $r['nivel'],
                        'estado'    => $estado,
                        'para_nota' => $r['nivel'] === $nivelNota && (abs($r['actual']) >= 0.005 || abs($r['anterior']) >= 0.005),
                    ];
                }
            }
        }
        return $out;
    }

    /** "EFECTIVO Y EQUIVALENTES" → "Efectivo y equivalentes". */
    private function tituloCuenta(string $nombre): string
    {
        $n = mb_strtolower(trim($nombre));
        return mb_strtoupper(mb_substr($n, 0, 1)) . mb_substr($n, 1);
    }

    private function fechaLarga(string $ymd): string
    {
        $t = strtotime($ymd);
        return $t ? (int) date('j', $t) . ' de ' . self::MESES[(int) date('n', $t)] . ' de ' . date('Y', $t) : $ymd;
    }

    // ─── Utilitarios ──────────────────────────────────────────────────────

    private function exigirPresentacion(int $id, int $idEmpresa): array
    {
        $p = $id > 0 ? $this->repo->get($id, $idEmpresa) : null;
        if ($p === null) {
            throw new RuntimeException('La presentación no existe o fue eliminada.');
        }
        return $p;
    }

    private function exigirNota(int $id, int $idPresentacion, int $idEmpresa): array
    {
        $n = $id > 0 ? $this->repo->getNota($id, $idEmpresa) : null;
        if ($n === null || (int) $n['id_presentacion'] !== $idPresentacion) {
            throw new RuntimeException('La nota no existe o fue eliminada.');
        }
        return $n;
    }

    /** Para el log: sin el HTML completo (solo su largo). */
    private function notaLog(array $n): array
    {
        return [
            'titulo'        => $n['titulo'] ?? null,
            'anexo'         => $n['anexo'] ?? null,
            'cuenta_codigo' => $n['cuenta_codigo'] ?? null,
            'largo_texto'   => mb_strlen(strip_tags((string) ($n['contenido'] ?? ''))),
        ];
    }

    private function decodificar(mixed $json): ?array
    {
        if (is_array($json)) {
            return $json;
        }
        $d = $json ? json_decode((string) $json, true) : null;
        return is_array($d) ? $d : null;
    }

    private function json(array $cifras): string
    {
        return json_encode($cifras, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    private function exigirTablas(): void
    {
        if (!$this->tablasListas()) {
            throw new RuntimeException('Falta aplicar en la base de datos los scripts database/2026-12-15_datos_societarios.sql y database/2026-12-15_presentacion_anual_eeff.sql.');
        }
    }
}
