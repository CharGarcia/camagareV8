<?php
declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\RedContadores;
use InvalidArgumentException;

/**
 * Red Contable — reglas del supervisor sobre las solicitudes de trabajo: asignar quién
 * hace el trabajo y quién lo revisa, escribir mensajes y cancelar.
 * Lanzan InvalidArgumentException con un mensaje para el usuario.
 */
final class RedSupervisionRules
{
    public static function validarAbierta(array $tarea): void
    {
        if (!in_array($tarea['estado'], RedContadores::ESTADOS_ABIERTOS, true)) {
            throw new InvalidArgumentException('La solicitud ya está cerrada (' . mb_strtolower(RedContadores::etiquetaEstado((string) $tarea['estado'])) . ').');
        }
    }

    /** El diagnóstico de documentos sin asiento solo existe en los trabajos con periodo. */
    public static function validarDiagnosticable(array $tarea): void
    {
        if (!RedContadores::esTrabajoConPeriodo((string) $tarea['tipo'])) {
            throw new InvalidArgumentException('Este trabajo no tiene diagnóstico de documentos sin asiento.');
        }
        if (empty($tarea['periodo_desde']) || empty($tarea['periodo_hasta'])) {
            throw new InvalidArgumentException('La solicitud no tiene periodo: no se puede diagnosticar.');
        }
    }

    public static function validarConHallazgos(array $tarea): void
    {
        if ((string) $tarea['tipo'] !== 'revision_contable') {
            throw new InvalidArgumentException('Solo la Revisión contable tiene hallazgos de Auditoría Contable.');
        }
        if (empty($tarea['periodo_desde']) || empty($tarea['periodo_hasta'])) {
            throw new InvalidArgumentException('La solicitud no tiene periodo.');
        }
    }

    /**
     * La empresa debe seguir activa y con la Red activa para ese trabajo: si la desactivó,
     * nadie de la Red puede entrar y no tiene sentido asignar.
     */
    public static function validarEmpresaDisponible(array $tarea): void
    {
        if ((string) ($tarea['empresa_estado'] ?? '') !== '1' || !empty($tarea['empresa_eliminado'])) {
            throw new InvalidArgumentException('La empresa de esta solicitud está inactiva.');
        }
        if (empty($tarea['red_activa'])) {
            throw new InvalidArgumentException('La empresa desactivó la Red Contable: la solicitud queda en pausa hasta que la reactive.');
        }
        $trabajos = is_string($tarea['red_trabajos'] ?? null) ? json_decode((string) $tarea['red_trabajos'], true) : ($tarea['red_trabajos'] ?? []);
        if (!in_array($tarea['tipo'], (array) $trabajos, true)) {
            throw new InvalidArgumentException('La empresa ya no delega «' . RedContadores::etiquetaTrabajo((string) $tarea['tipo']) . '» a la Red.');
        }
    }

    /**
     * Valida quién hace el trabajo y quién lo revisa.
     *
     * @param array      $tarea    fila bloqueada de red_tareas
     * @param array|null $miembro  miembro activo que hará el trabajo (null = no existe o no está activo)
     * @param array|null $revisor  miembro activo que revisa (null con $idRevisor > 0 = no existe)
     */
    public static function validarAsignacion(array $tarea, int $idMiembro, ?array $miembro, int $idRevisor, ?array $revisor): void
    {
        if ($idMiembro <= 0) {
            throw new InvalidArgumentException('Elige quién hará el trabajo.');
        }
        if ($miembro === null) {
            throw new InvalidArgumentException('El miembro elegido no está activo en la Red.');
        }
        $actual = $tarea['id_contador'] !== null ? (int) $tarea['id_contador'] : null;
        if ($actual !== null && $actual !== $idMiembro && !in_array($tarea['estado'], RedContadores::ESTADOS_REASIGNABLES, true)) {
            throw new InvalidArgumentException('El trabajo ya empezó: no se puede cambiar a quien lo hace. Solo puedes cambiar al revisor o el acceso.');
        }
        if (!RedContadores::nivelAlcanzaTrabajo((string) $miembro['nivel'], (string) $tarea['tipo'])) {
            throw new InvalidArgumentException(
                $miembro['nombres'] . ' es ' . RedContadores::etiquetaNivel($miembro['nivel']) . ': «'
                . RedContadores::etiquetaTrabajo((string) $tarea['tipo']) . '» pide como mínimo '
                . RedContadores::etiquetaNivel(RedContadores::NIVEL_MINIMO_TRABAJO[$tarea['tipo']] ?? '') . '.'
            );
        }
        if ($idRevisor <= 0) {
            return;   // lo revisa el supervisor de CMG
        }
        if ($idRevisor === $idMiembro) {
            throw new InvalidArgumentException('Nadie revisa su propio trabajo: elige otro revisor.');
        }
        if ($revisor === null) {
            throw new InvalidArgumentException('El revisor elegido no está activo en la Red.');
        }
        $tipo = (string) $tarea['tipo'];
        if (RedContadores::revisaMismoNivel($tipo)) {
            if (!RedContadores::puedeRevisar((string) $revisor['nivel'], (string) $miembro['nivel'], $tipo)) {
                throw new InvalidArgumentException('En «' . RedContadores::etiquetaTrabajo($tipo) . '» el revisor debe ser '
                    . ($miembro['nivel'] === 'auditor' ? 'otro auditor' : 'contador o auditor')
                    . ', o deja el revisor vacío para revisarlo tú.');
            }
            return;
        }
        if (!RedContadores::puedeRevisar((string) $revisor['nivel'], (string) $miembro['nivel'])) {
            throw new InvalidArgumentException($miembro['nivel'] === 'auditor'
                ? 'El trabajo de un auditor lo revisa el supervisor de CMG: deja el revisor vacío.'
                : 'El revisor debe ser de un nivel más alto que quien hace el trabajo (' . RedContadores::etiquetaNivel($miembro['nivel']) . ').');
        }
    }

    /**
     * Fecha y hora hasta la que el miembro puede entrar a la empresa: vacío = la fecha
     * límite de la solicitud (fin del día) o, si no tiene o ya pasó, ACCESO_DIAS_DEFECTO.
     *
     * @return string 'Y-m-d H:i:s'
     */
    public static function normalizarAccesoHasta(string $valor, ?string $fechaLimite, ?\DateTimeImmutable $ahora = null): string
    {
        $ahora ??= new \DateTimeImmutable();
        $valor = trim($valor);
        if ($valor === '') {
            $limite = $fechaLimite ? \DateTimeImmutable::createFromFormat('!Y-m-d', substr($fechaLimite, 0, 10)) : false;
            $h = ($limite && $limite->setTime(23, 59, 59) > $ahora)
                ? $limite->setTime(23, 59, 59)
                : $ahora->modify('+' . RedContadores::ACCESO_DIAS_DEFECTO . ' days')->setTime(23, 59, 59);
            return $h->format('Y-m-d H:i:s');
        }
        $h = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $valor)
            ?: \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $valor)
            ?: \DateTimeImmutable::createFromFormat('!Y-m-d', $valor);
        if (!$h) {
            throw new InvalidArgumentException('La fecha de acceso no es válida.');
        }
        if (strlen($valor) === 10) {
            $h = $h->setTime(23, 59, 59);
        }
        if ($h <= $ahora) {
            throw new InvalidArgumentException('El acceso debe vencer en el futuro.');
        }
        if ($h > $ahora->modify('+' . RedContadores::ACCESO_DIAS_MAXIMO . ' days')) {
            throw new InvalidArgumentException('El acceso puede durar como máximo ' . RedContadores::ACCESO_DIAS_MAXIMO . ' días.');
        }
        return $h->format('Y-m-d H:i:s');
    }

    /**
     * Valor que CMG pagará al miembro por la tarea: opcional, en dólares, con hasta dos
     * decimales (acepta coma decimal).
     */
    public static function normalizarValorAcordado(string $valor): ?string
    {
        $valor = str_replace(',', '.', trim($valor));
        if ($valor === '') {
            return null;
        }
        if (!preg_match('/^\d{1,9}(\.\d{1,2})?$/', $valor)) {
            throw new InvalidArgumentException('El valor acordado debe ser un número positivo con hasta dos decimales.');
        }
        return number_format((float) $valor, 2, '.', '');
    }

    public static function normalizarCanal(string $canal): string
    {
        if (!in_array($canal, ['empresa', 'red'], true)) {
            throw new InvalidArgumentException('Elige a quién va el mensaje.');
        }
        return $canal;
    }

    /** Un mensaje para la Red necesita a alguien asignado que lo lea. */
    public static function validarCanalDisponible(array $tarea, string $canal): void
    {
        if ($canal === 'red' && $tarea['id_contador'] === null) {
            throw new InvalidArgumentException('Asigna primero la solicitud para escribirle a la Red.');
        }
    }

    /** No se cancela si hay registros esperando revisión: primero se resuelven. */
    public static function validarCancelable(array $tarea): void
    {
        self::validarAbierta($tarea);
        if ((int) ($tarea['items_por_revisar'] ?? 0) > 0) {
            throw new InvalidArgumentException('Hay registros de esta solicitud esperando revisión: resuélvelos antes de cancelar.');
        }
    }
}
