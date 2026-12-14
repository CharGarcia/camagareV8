<?php
declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\RedContadores;

/**
 * Validaciones de negocio de la Red Contable, del lado de la empresa:
 * activar la Red, solicitar trabajos, adjuntos y mensajes.
 *
 * Todas lanzan \InvalidArgumentException con un mensaje listo para el usuario.
 */
class RedEmpresaRules
{
    public const TITULO_MAX      = 200;
    public const DESCRIPCION_MAX = 4000;
    public const MENSAJE_MAX     = 2000;
    public const MOTIVO_MAX      = 500;

    /** Solo administradores (nivel 2) y superadministradores (nivel 3) activan o desactivan la Red. */
    public static function validarAdministrador(int $nivel): void
    {
        if ($nivel < 2) {
            throw new \InvalidArgumentException('Solo un administrador de la empresa puede activar o desactivar la Red Contable.');
        }
    }

    /** @param string[] $trabajos ya normalizados con RedContadores::normalizarTrabajos() */
    public static function validarTrabajos(array $trabajos): void
    {
        if ($trabajos === []) {
            throw new \InvalidArgumentException('Elige al menos un trabajo que la Red pueda hacer por la empresa.');
        }
    }

    public static function validarAceptacion(bool $acepta, string $version): void
    {
        if (!$acepta) {
            throw new \InvalidArgumentException('Debes aceptar los términos de la Red para activarla o cambiar sus trabajos.');
        }
        if ($version !== RedContadores::TERMINOS_VERSION) {
            // La pantalla se abrió con otros términos (se actualizaron mientras tanto).
            throw new \InvalidArgumentException('Los términos se actualizaron. Recarga la página y vuelve a leerlos antes de aceptar.');
        }
    }

    /** La Red debe estar activa y permitir ese trabajo. */
    public static function validarRedActiva(?array $red, ?string $tipo = null): void
    {
        if ($red === null || empty($red['activo'])) {
            throw new \InvalidArgumentException('La Red Contable no está activa en esta empresa.');
        }
        if ($tipo !== null && !in_array($tipo, $red['trabajos'] ?? [], true)) {
            throw new \InvalidArgumentException('La empresa no delegó ese trabajo a la Red. Actívalo en «Configurar la Red».');
        }
    }

    /**
     * @param array $d tipo, titulo, descripcion, fecha_limite (crudos)
     * @return array normalizado
     */
    public static function normalizarSolicitud(array $d): array
    {
        $tipo   = trim((string) ($d['tipo'] ?? ''));
        $titulo = trim(preg_replace('/\s+/u', ' ', (string) ($d['titulo'] ?? '')) ?? '');
        $desc   = trim((string) ($d['descripcion'] ?? ''));
        $limite = trim((string) ($d['fecha_limite'] ?? ''));

        if (!isset(RedContadores::TRABAJOS[$tipo])) {
            throw new \InvalidArgumentException('Elige el tipo de trabajo.');
        }
        if ($titulo === '') {
            throw new \InvalidArgumentException('Escribe un título para la solicitud (p. ej. «Cobros de noviembre»).');
        }
        if (mb_strlen($titulo) > self::TITULO_MAX) {
            throw new \InvalidArgumentException('El título admite hasta ' . self::TITULO_MAX . ' caracteres.');
        }
        if (mb_strlen($desc) > self::DESCRIPCION_MAX) {
            throw new \InvalidArgumentException('La descripción admite hasta ' . self::DESCRIPCION_MAX . ' caracteres.');
        }
        if ($limite !== '') {
            $dt = \DateTime::createFromFormat('Y-m-d', $limite);
            if (!$dt || $dt->format('Y-m-d') !== $limite) {
                throw new \InvalidArgumentException('La fecha límite no es válida.');
            }
            if ($limite < date('Y-m-d')) {
                throw new \InvalidArgumentException('La fecha límite no puede ser anterior a hoy.');
            }
        }

        [$pDesde, $pHasta] = RedContadores::esTrabajoConPeriodo($tipo)
            ? self::normalizarPeriodo((string) ($d['periodo_desde'] ?? ''), (string) ($d['periodo_hasta'] ?? ''))
            : [null, null];

        return [
            'tipo'          => $tipo,
            'titulo'        => $titulo,
            'descripcion'   => $desc !== '' ? $desc : null,
            'fecha_limite'  => $limite !== '' ? $limite : null,
            'periodo_desde' => $pDesde,
            'periodo_hasta' => $pHasta,
        ];
    }

    /**
     * Periodo de un trabajo de lectura: obligatorio, ya transcurrido o en curso (no en el
     * futuro) y de un año como máximo.
     *
     * @return array{0:string,1:string}
     */
    public static function normalizarPeriodo(string $desde, string $hasta, ?string $hoy = null): array
    {
        $hoy ??= date('Y-m-d');
        $desde = trim($desde);
        $hasta = trim($hasta);
        if ($desde === '' || $hasta === '') {
            throw new \InvalidArgumentException('Indica el periodo a trabajar (desde y hasta).');
        }
        foreach ([$desde, $hasta] as $f) {
            $dt = \DateTime::createFromFormat('Y-m-d', $f);
            if (!$dt || $dt->format('Y-m-d') !== $f) {
                throw new \InvalidArgumentException('Las fechas del periodo no son válidas.');
            }
        }
        if ($desde > $hasta) {
            throw new \InvalidArgumentException('En el periodo, «desde» no puede ser posterior a «hasta».');
        }
        if ($desde > $hoy) {
            throw new \InvalidArgumentException('El periodo no puede empezar en el futuro.');
        }
        $dias = (int) (new \DateTime($desde))->diff(new \DateTime($hasta))->days + 1;
        if ($dias > RedContadores::PERIODO_DIAS_MAXIMO) {
            throw new \InvalidArgumentException('El periodo puede ser de un año como máximo.');
        }
        return [$desde, $hasta];
    }

    /** Solo se piden los trabajos que la Red ofrece hoy (Ingresos y Egresos quedaron para después). */
    public static function validarTrabajoOfrecido(string $tipo): void
    {
        if (!RedContadores::esTrabajoOfrecido($tipo)) {
            throw new \InvalidArgumentException('«' . RedContadores::etiquetaTrabajo($tipo) . '» ya no se ofrece en la Red Contable.');
        }
    }

    /** La empresa edita o cancela solo mientras nadie empezó a trabajar. */
    public static function validarEditable(array $tarea): void
    {
        if (!in_array($tarea['estado'], RedContadores::ESTADOS_CANCELABLES_EMPRESA, true)) {
            throw new \InvalidArgumentException('La solicitud ya está en proceso: para cambiarla, escríbele al supervisor en «Mensajes».');
        }
    }

    public static function normalizarMotivo(string $motivo): string
    {
        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new \InvalidArgumentException('Escribe el motivo de la cancelación.');
        }
        return mb_substr($motivo, 0, self::MOTIVO_MAX);
    }

    /** Mensajes y adjuntos: solo en solicitudes abiertas. */
    public static function validarAbierta(array $tarea): void
    {
        if (!in_array($tarea['estado'], RedContadores::ESTADOS_ABIERTOS, true)) {
            throw new \InvalidArgumentException('La solicitud ya está cerrada.');
        }
    }

    public static function normalizarMensaje(string $mensaje): string
    {
        $mensaje = trim($mensaje);
        if ($mensaje === '') {
            throw new \InvalidArgumentException('Escribe el mensaje.');
        }
        if (mb_strlen($mensaje) > self::MENSAJE_MAX) {
            throw new \InvalidArgumentException('El mensaje admite hasta ' . self::MENSAJE_MAX . ' caracteres.');
        }
        return $mensaje;
    }

    /**
     * Un archivo subido ($_FILES normalizado a un solo archivo).
     *
     * @param array{name:string,tmp_name:string,size:int,error:int} $f
     * @return string extensión en minúsculas
     */
    public static function validarAdjunto(array $f): string
    {
        $nombre = (string) ($f['name'] ?? '');
        if ((int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('No se pudo subir «' . $nombre . '».');
        }
        if ((int) $f['size'] <= 0) {
            throw new \InvalidArgumentException('El archivo «' . $nombre . '» está vacío.');
        }
        if ((int) $f['size'] > RedContadores::ADJUNTOS_MAX_BYTES) {
            throw new \InvalidArgumentException('«' . $nombre . '» supera el máximo de ' . (RedContadores::ADJUNTOS_MAX_BYTES / 1048576) . ' MB.');
        }
        $ext = strtolower(pathinfo($nombre, PATHINFO_EXTENSION));
        if (!in_array($ext, RedContadores::ADJUNTOS_EXTENSIONES, true)) {
            throw new \InvalidArgumentException('«' . $nombre . '»: tipo de archivo no permitido. Se aceptan: '
                . implode(', ', RedContadores::ADJUNTOS_EXTENSIONES) . '.');
        }
        return $ext;
    }

    public static function validarCantidadAdjuntos(int $existentes, int $nuevos): void
    {
        if ($existentes + $nuevos > RedContadores::ADJUNTOS_MAX_ARCHIVOS) {
            throw new \InvalidArgumentException('Una solicitud admite hasta ' . RedContadores::ADJUNTOS_MAX_ARCHIVOS . ' archivos.');
        }
    }
}
