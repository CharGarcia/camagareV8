<?php
declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\Seguimiento;
use InvalidArgumentException;

/** Seguimiento a clientes: reglas de negocio (sin acceso a la base). */
class SeguimientoClientesRules
{
    /** Cambios de estado que admite un referido. */
    public const PASOS_REFERIDO = [
        'registrado' => ['contactado', 'contrato', 'no_contrato'],
        'contactado' => ['contrato', 'no_contrato'],
        'contrato'   => ['por_pagar', 'no_contrato'],
        'por_pagar'  => ['pagada'],
    ];

    /** Máximo de módulos con dificultad por formulario. */
    private const MAX_DIFICULTADES = 5;

    /**
     * Qué seguimiento le toca hoy a un cliente, o null.
     *
     * @param array $c dias_alta, dias_sin_uso (null = sin datos), dias_ultimo (desde el último
     *                 seguimiento cerrado; null = nunca), ultimo_estado, tuvo_bienvenida, tuvo_mes
     */
    public function etapaQueToca(array $c, array $cfg): ?string
    {
        $alta = (int) $c['dias_alta'];
        if ($alta < (int) $cfg['dias_bienvenida']) {
            return null;
        }
        if ($alta < (int) $cfg['dias_mes']) {
            return empty($c['tuvo_bienvenida']) ? 'bienvenida' : null;
        }
        $ultimo = $c['dias_ultimo'];
        $minimo = (int) $cfg['dias_minimo'];
        if ($alta < (int) $cfg['dias_mes'] + 60) {
            // Única excepción al mínimo entre llamadas: la del primer mes va después de la de bienvenida.
            return empty($c['tuvo_mes']) ? 'mes' : null;
        }
        if ($ultimo !== null && $ultimo < $minimo) {
            return null;
        }
        if ($c['dias_sin_uso'] !== null && $c['dias_sin_uso'] >= (int) $cfg['dias_inactivo']) {
            return 'inactivo';
        }
        $espera = ($c['ultimo_estado'] ?? '') === 'completado' ? max($minimo, (int) $cfg['dias_ciclo']) : $minimo;
        return $ultimo === null || $ultimo >= $espera ? 'semestral' : null;
    }

    /** Días sin comprar después de los que ya no se intenta recuperar a un cliente. */
    private const MAX_SIN_COMPRAR = 730;

    /**
     * Lo mismo para una empresa con sus propios clientes, según sus facturas. $c lleva además
     * ultima_etapa; dias_alta cuenta desde la primera factura y dias_sin_uso desde la última.
     */
    public function etapaCliente(array $c, array $cfg): ?string
    {
        $primera = (int) $c['dias_alta'];
        $sinComprar = (int) $c['dias_sin_uso'];
        $ultimo = $c['dias_ultimo'];
        $minimo = (int) $cfg['dias_minimo'];
        if ($primera < (int) $cfg['dias_bienvenida'] || $sinComprar > self::MAX_SIN_COMPRAR || ($ultimo !== null && $ultimo < $minimo)) {
            return null;
        }
        if ($sinComprar >= (int) $cfg['dias_inactivo']) {
            // Una sola llamada por ausencia: no se insiste si no volvió a comprar desde la anterior.
            return $ultimo !== null && $ultimo <= $sinComprar && ($c['ultima_etapa'] ?? '') === 'inactivo' ? null : 'inactivo';
        }
        if ($ultimo === null && empty($c['tuvo_bienvenida']) && $primera <= (int) $cfg['dias_bienvenida'] + 30) {
            return 'bienvenida';
        }
        $espera = ($c['ultimo_estado'] ?? '') === 'completado' ? max($minimo, (int) $cfg['dias_ciclo']) : $minimo;
        return $ultimo === null || $ultimo >= $espera ? 'semestral' : null;
    }

    public function exigirEstado(array $s, array $permitidos, string $accion): void
    {
        if (!in_array($s['estado'], $permitidos, true)) {
            $etq = Seguimiento::ESTADOS[$s['estado']][0] ?? $s['estado'];
            throw new InvalidArgumentException("No se puede {$accion}: el seguimiento está en «{$etq}».");
        }
    }

    public function validarContacto(string $telefono, string $correo): void
    {
        if ($telefono !== '' && !preg_match('/^[0-9+()\-\s]{6,30}$/', $telefono)) {
            throw new InvalidArgumentException('El teléfono solo puede tener números, espacios y los signos + ( ) -.');
        }
        if ($correo !== '' && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('El correo no tiene un formato válido.');
        }
    }

    /** Fecha y hora de una rellamada (hoy o futura). */
    public function rellamada(string $fecha, string $hora): string
    {
        $f = \DateTime::createFromFormat('!Y-m-d', $fecha);
        if (!$f || $f->format('Y-m-d') !== $fecha) {
            throw new InvalidArgumentException('Indique la fecha en que se debe volver a llamar.');
        }
        if ($fecha < date('Y-m-d')) {
            throw new InvalidArgumentException('La fecha para volver a llamar no puede ser anterior a hoy.');
        }
        if ($hora !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $hora)) {
            throw new InvalidArgumentException('La hora no es válida.');
        }
        return $fecha . ' ' . ($hora !== '' ? $hora : '00:00') . ':00';
    }

    /**
     * Valida las respuestas y las convierte en filas, pendientes y calificación.
     *
     * @param array $preguntas preguntas vigentes de la etapa
     * @param array $entrada   id_pregunta => valor
     * @param array $modulos   clave => nombre de lo que se puede marcar con problemas (módulos, o productos y servicios)
     * @param array $motivos   clave => etiqueta de los motivos que se admiten
     * @return array{filas:array,pendientes:array,calificacion:?float,nps:?int}
     */
    public function procesarRespuestas(array $preguntas, array $entrada, array $modulos, bool $porCliente, array $motivos = Seguimiento::MOTIVOS): array
    {
        $filas = $pendientes = $notas = [];
        $nps = null;
        foreach ($preguntas as $p) {
            $id  = (int) $p['id'];
            $v   = $entrada[$id] ?? $entrada[(string) $id] ?? null;
            $fila = ['id_pregunta' => $id, 'pregunta' => $p['texto'], 'tipo' => $p['tipo'],
                     'valor_num' => null, 'valor_texto' => null, 'no_aplica' => false];
            $vacia = false;

            switch ($p['tipo']) {
                case 'escala5':
                case 'escala10':
                    if ($v === 'na' && trim((string) $p['texto_na']) !== '') {
                        $fila['no_aplica'] = true;
                        break;
                    }
                    [$min, $max] = $p['tipo'] === 'escala5' ? [1, 5] : [0, 10];
                    if ($v === null || $v === '') {
                        $vacia = true;
                        break;
                    }
                    if (!is_scalar($v) || !preg_match('/^\d{1,2}$/', (string) $v) || (int) $v < $min || (int) $v > $max) {
                        throw new InvalidArgumentException("«{$p['texto']}»: elija un valor del {$min} al {$max}.");
                    }
                    $fila['valor_num'] = (int) $v;
                    if ($p['tipo'] === 'escala5') {
                        $notas[] = (int) $v;
                    } else {
                        $nps = (int) $v;
                    }
                    break;

                case 'opciones':
                    $txt = is_scalar($v) ? trim((string) $v) : '';
                    if ($txt === '') {
                        $vacia = true;
                        break;
                    }
                    if (!in_array($txt, array_map('trim', explode('|', (string) $p['opciones'])), true)) {
                        throw new InvalidArgumentException("«{$p['texto']}»: elija una de las opciones.");
                    }
                    $fila['valor_texto'] = $txt;
                    break;

                case 'texto':
                case 'sugerencia':
                    $txt = is_scalar($v) ? mb_substr(trim((string) $v), 0, 2000) : '';
                    if ($txt === '') {
                        $vacia = true;
                        break;
                    }
                    $fila['valor_texto'] = $txt;
                    if ($p['tipo'] === 'sugerencia') {
                        $pendientes[] = ['tipo' => 'sugerencia', 'motivo' => null, 'ruta_modulo' => null, 'modulo' => null,
                                         'detalle' => $txt, 'grave' => false];
                    }
                    break;

                case 'dificultad':
                    $items = is_array($v) ? array_values($v) : [];
                    if ($items === []) {
                        $vacia = true;
                        break;
                    }
                    $partes = [];
                    foreach (array_slice($items, 0, self::MAX_DIFICULTADES) as $it) {
                        $d = $this->dificultad(is_array($it) ? $it : [], $modulos, $porCliente, $motivos);
                        $pendientes[] = $d;
                        $partes[] = $d['modulo'] . ' — ' . $motivos[$d['motivo']] . ': ' . $d['detalle'];
                    }
                    $fila['valor_texto'] = implode("\n", $partes);
                    break;
            }

            if ($vacia) {
                if (self::bool($p['obligatoria'])) {
                    throw new InvalidArgumentException("Falta responder: «{$p['texto']}».");
                }
                continue;
            }
            $filas[] = $fila;
        }
        if ($filas === []) {
            throw new InvalidArgumentException('Responda al menos una pregunta.');
        }
        return [
            'filas'        => $filas,
            'pendientes'   => $pendientes,
            'calificacion' => $notas === [] ? null : round(array_sum($notas) / count($notas) / 5 * 100, 2),
            'nps'          => $nps,
        ];
    }

    private function dificultad(array $it, array $modulos, bool $porCliente, array $motivos): array
    {
        $ruta = is_scalar($it['ruta'] ?? null) ? (string) $it['ruta'] : '';
        if ($ruta !== '' && !isset($modulos[$ruta])) {
            throw new InvalidArgumentException('Elija de la lista en qué tuvo el problema.');
        }
        $motivo = is_scalar($it['motivo'] ?? null) ? (string) $it['motivo'] : '';
        if (!isset($motivos[$motivo])) {
            throw new InvalidArgumentException('Indique cuál es el problema: ' . mb_strtolower(implode(', ', $motivos)) . '.');
        }
        $detalle = is_scalar($it['detalle'] ?? null) ? mb_substr(trim((string) $it['detalle']), 0, 2000) : '';
        if ($detalle === '') {
            if (!$porCliente) {
                throw new InvalidArgumentException('Escriba el detalle de la dificultad que tiene el cliente.');
            }
            $detalle = 'El cliente no escribió el detalle.';
        }
        return [
            'tipo'        => 'problema',
            'motivo'      => $motivo,
            'ruta_modulo' => $ruta !== '' ? $ruta : null,
            'modulo'      => $ruta !== '' ? $modulos[$ruta] : 'General',
            'detalle'     => $detalle,
            // El cliente no decide la gravedad: un error que él reporta se trata como grave.
            'grave'       => $porCliente ? $motivo === 'error' : self::bool($it['grave'] ?? false),
        ];
    }

    /** ¿Se le puede ofrecer la comisión por referido? */
    public function puedeOfrecer(?float $calificacion, bool $hayGraves, ?int $diasUltimaOferta, array $cfg): bool
    {
        return $calificacion !== null
            && $calificacion >= (float) $cfg['umbral_referido']
            && !$hayGraves
            && ($diasUltimaOferta === null || $diasUltimaOferta >= (int) $cfg['dias_entre_ofertas']);
    }

    /** Datos del referido, normalizados. */
    public function referido(array $d): array
    {
        $r = [];
        foreach (['nombre' => 200, 'empresa_referida' => 200, 'telefono' => 30, 'correo' => 150] as $c => $max) {
            $r[$c] = is_scalar($d[$c] ?? null) ? mb_substr(trim((string) $d[$c]), 0, $max) : '';
        }
        $r['ruc'] = preg_replace('/\D/', '', is_scalar($d['ruc'] ?? null) ? (string) $d['ruc'] : '');
        $r['correo'] = mb_strtolower($r['correo']);
        $r['acepta_llamada'] = self::bool($d['acepta_llamada'] ?? false);
        if ($r['nombre'] === '') {
            throw new InvalidArgumentException('Escriba el nombre de la persona recomendada.');
        }
        if ($r['telefono'] === '' && $r['correo'] === '') {
            throw new InvalidArgumentException('Escriba el teléfono o el correo de la persona recomendada.');
        }
        $this->validarContacto($r['telefono'], $r['correo']);
        if ($r['ruc'] !== '' && !in_array(strlen($r['ruc']), [10, 13], true)) {
            throw new InvalidArgumentException('El RUC debe tener 13 dígitos (o 10 si es cédula).');
        }
        return $r;
    }

    public function pasoReferido(array $r, string $nuevo): void
    {
        if (!in_array($nuevo, self::PASOS_REFERIDO[$r['estado']] ?? [], true)) {
            $de = Seguimiento::ESTADOS_REFERIDO[$r['estado']][0] ?? $r['estado'];
            $a  = Seguimiento::ESTADOS_REFERIDO[$nuevo][0] ?? $nuevo;
            throw new InvalidArgumentException("El referido está en «{$de}» y no puede pasar a «{$a}».");
        }
    }

    public function fecha(string $f, string $etiqueta): string
    {
        $d = \DateTime::createFromFormat('!Y-m-d', $f);
        if (!$d || $d->format('Y-m-d') !== $f) {
            throw new InvalidArgumentException("{$etiqueta}: indique una fecha válida.");
        }
        if ($f > date('Y-m-d')) {
            throw new InvalidArgumentException("{$etiqueta}: la fecha no puede ser futura.");
        }
        return $f;
    }

    public function monto($v): float
    {
        $s = str_replace(',', '.', trim((string) $v));
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $s) || (float) $s <= 0) {
            throw new InvalidArgumentException('Escriba el valor del primer pago sin IVA, por ejemplo 150.00.');
        }
        return (float) $s;
    }

    /** Configuración: números dentro de rango y textos obligatorios. */
    public function config(array $d, bool $sistema = true): array
    {
        $rangos = [
            'dias_bienvenida' => [1, 60, 'Primera llamada'], 'dias_mes' => [2, 120, 'Segunda llamada'],
            'dias_ciclo' => [30, 730, 'Seguimiento periódico'], 'dias_inactivo' => [3, 365, 'Días sin usar el sistema'],
            'dias_minimo' => [1, 365, 'Mínimo entre seguimientos'], 'max_intentos' => [1, 10, 'Máximo de intentos'],
            'cupo_diario' => [0, 500, 'Llamadas nuevas por día'], 'dias_enlace' => [1, 90, 'Vigencia del formulario'],
            'dias_recordatorio' => [1, 30, 'Recordatorio'], 'dias_revisar_video' => [1, 30, 'Preguntar por el video'],
            'umbral_referido' => [1, 100, 'Calificación mínima'], 'porcentaje_comision' => [0, 100, 'Comisión'],
            'dias_referido' => [1, 730, 'Plazo para contratar'], 'dias_entre_ofertas' => [1, 730, 'Días entre ofertas'],
        ];
        $textos = ['guion_presentacion', 'guion_modalidad', 'guion_video', 'guion_referido', 'guion_cierre', 'condiciones_referido'];
        if (!$sistema) {   // sin primer mes, videos ni referidos: esos valores no se tocan
            $rangos['dias_inactivo'][2] = 'Días sin comprar';
            unset($rangos['dias_mes'], $rangos['dias_revisar_video'], $rangos['umbral_referido'], $rangos['porcentaje_comision'], $rangos['dias_referido'], $rangos['dias_entre_ofertas']);
            $textos = ['guion_presentacion', 'guion_modalidad', 'guion_cierre'];
        }
        $out = [];
        foreach ($rangos as $k => [$min, $max, $etq]) {
            $v = str_replace(',', '.', trim((string) ($d[$k] ?? '')));
            $decimal = in_array($k, ['umbral_referido', 'porcentaje_comision'], true);
            if (!preg_match($decimal ? '/^\d{1,3}(\.\d{1,2})?$/' : '/^\d{1,3}$/', $v) || (float) $v < $min || (float) $v > $max) {
                throw new InvalidArgumentException("{$etq}: escriba un valor entre {$min} y {$max}.");
            }
            $out[$k] = $decimal ? (float) $v : (int) $v;
        }
        if ($sistema && $out['dias_mes'] <= $out['dias_bienvenida']) {
            throw new InvalidArgumentException('La segunda llamada debe ser después de la primera.');
        }
        foreach ($textos as $k) {
            $t = trim((string) ($d[$k] ?? ''));
            if ($t === '' || mb_strlen($t) > 3000) {
                throw new InvalidArgumentException('Los textos del guion y las condiciones son obligatorios (máximo 3000 caracteres cada uno).');
            }
            $out[$k] = $t;
        }
        if (!$sistema) {
            return $out;
        }
        $out['contacto_tipo'] = (string) ($d['contacto_tipo'] ?? '');
        if (!in_array($out['contacto_tipo'], ['usuarios', 'cliente'], true)) {
            throw new InvalidArgumentException('Elija a quién se llama.');
        }
        $out['id_empresa_crm'] = (int) ($d['id_empresa_crm'] ?? 0) ?: null;
        return $out;
    }

    public function pregunta(array $d, bool $sistema = true): array
    {
        $txt = trim((string) ($d['texto'] ?? ''));
        if ($txt === '' || mb_strlen($txt) > 300) {
            throw new InvalidArgumentException('Escriba la pregunta (máximo 300 caracteres).');
        }
        $tipo = (string) ($d['tipo'] ?? '');
        if (!isset(Seguimiento::TIPOS_PREGUNTA[$tipo])) {
            throw new InvalidArgumentException('Elija el tipo de respuesta.');
        }
        $etapas = array_values(array_intersect(array_keys(Seguimiento::etapas($sistema)), (array) ($d['etapas'] ?? [])));
        if ($etapas === []) {
            throw new InvalidArgumentException('Elija al menos un momento en el que se hace la pregunta.');
        }
        $ops = implode('|', array_values(array_filter(array_map('trim', explode('|', (string) ($d['opciones'] ?? ''))), 'strlen')));
        if ($tipo === 'opciones' && substr_count($ops, '|') < 1) {
            throw new InvalidArgumentException('Escriba al menos dos opciones separadas por |.');
        }
        if (mb_strlen($ops) > 500) {
            throw new InvalidArgumentException('Las opciones son demasiado largas.');
        }
        return [
            'texto' => $txt, 'tipo' => $tipo, 'etapas' => implode(',', $etapas),
            'opciones' => $tipo === 'opciones' ? $ops : null,
            'texto_na' => str_starts_with($tipo, 'escala') ? (mb_substr(trim((string) ($d['texto_na'] ?? '')), 0, 80) ?: null) : null,
            'obligatoria' => self::bool($d['obligatoria'] ?? false),
            'orden' => max(0, min(9999, (int) ($d['orden'] ?? 0))),
            'estado' => ($d['estado'] ?? 'activo') === 'inactivo' ? 'inactivo' : 'activo',
        ];
    }

    public static function bool($v): bool
    {
        return in_array($v, [true, 1, '1', 't', 'true', 'on'], true);
    }
}
