<?php
declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\DigitoVerificador;
use App\Helpers\RedContadores;
use InvalidArgumentException;

/**
 * Red Contable — reglas de la postulación y de las decisiones del supervisor.
 * Lanzan InvalidArgumentException con un mensaje para el usuario.
 */
final class RedContadorRules
{
    /**
     * Normaliza y valida el formulario de postulación (web o desde el sistema).
     * Con $cedulaFija / $nombreFijo / $correoFijo (usuario del sistema) esos datos salen de su
     * cuenta, no del formulario.
     *
     * @return array<string,mixed>
     */
    public static function normalizarPostulacion(array $f, ?string $cedulaFija = null, ?string $nombreFijo = null, ?string $correoFijo = null): array
    {
        $txt = static fn (string $k, int $max): string => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($f[$k] ?? ''))), 0, $max);

        // Solo con RUC de persona natural: es la identidad en la Red (la cédula son sus 10
        // primeros dígitos) y con él se le registra como proveedor para pagarle.
        $ruc = self::normalizarRuc((string) ($f['ruc'] ?? ''));
        $cedula = substr($ruc, 0, 10);
        if ($cedulaFija !== null && $cedula !== $cedulaFija) {
            throw new InvalidArgumentException('El RUC debe ser el de tu cédula (' . $cedulaFija . '001).');
        }

        $nombres = $nombreFijo ?? $txt('nombres', 150);
        if (mb_strlen($nombres) < 5) {
            throw new InvalidArgumentException('Escribe tus nombres y apellidos completos.');
        }

        $correo = mb_strtolower($correoFijo ?? $txt('correo', 150));
        if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException($correoFijo !== null
                ? 'Tu usuario no tiene un correo válido. Actualízalo en tu perfil antes de postular.'
                : 'El correo no es válido.');
        }

        $telefono = preg_replace('/[^\d+ ]/', '', $txt('telefono', 20));
        if (strlen(preg_replace('/\D/', '', $telefono)) < 7) {
            throw new InvalidArgumentException('Escribe un teléfono de contacto.');
        }

        $ciudad = $txt('ciudad', 80);
        if ($ciudad === '') {
            throw new InvalidArgumentException('Escribe la ciudad donde vives.');
        }

        $anios = filter_var($f['anios_experiencia'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 60]]);
        if ($anios === false) {
            throw new InvalidArgumentException('Indica tus años de experiencia (de 0 a 60).');
        }

        $nivelSolicitado = (string) ($f['nivel_solicitado'] ?? '');
        if (!isset(RedContadores::NIVELES[$nivelSolicitado])) {
            throw new InvalidArgumentException('Elige el nivel al que postulas.');
        }

        $especialidades = RedContadores::normalizarEspecialidades($f['especialidades'] ?? []);
        if ($especialidades === []) {
            throw new InvalidArgumentException('Marca al menos un área en la que tienes experiencia.');
        }

        $experiencia = mb_substr(trim((string) ($f['experiencia'] ?? '')), 0, 4000);
        if (mb_strlen($experiencia) < 30) {
            throw new InvalidArgumentException('Cuéntanos tu experiencia con un poco más de detalle (mínimo 30 caracteres).');
        }

        self::validarAcuerdo(!empty($f['acepta_acuerdo']), (string) ($f['acuerdo_version'] ?? ''));

        return [
            'cedula'               => $cedula,
            'ruc'                  => $ruc,
            'nombres'              => $nombres,
            'correo'               => $correo,
            'telefono'             => $telefono,
            'ciudad'               => $ciudad,
            'titulo'               => $txt('titulo', 150) ?: null,
            'registro_profesional' => $txt('registro_profesional', 50) ?: null,
            'anios_experiencia'    => $anios,
            'nivel_solicitado'     => $nivelSolicitado,
            'especialidades'       => $especialidades,
            'experiencia'          => $experiencia,
            'conoce_camagare'      => !empty($f['conoce_camagare']),
            'acuerdo_version'      => RedContadores::ACUERDO_VERSION,
        ];
    }

    /**
     * RUC de persona natural: 13 dígitos, tercer dígito de 0 a 5 y terminado en 001. El dígito
     * verificador no se exige aquí (hay RUC reales que no lo superan): lo resuelve
     * aplicarConsultaSri() con la respuesta del SRI.
     */
    public static function normalizarRuc(string $valor): string
    {
        $ruc = preg_replace('/\D/', '', $valor);
        if ($ruc === '') {
            throw new InvalidArgumentException('Escribe tu RUC: la Red solo acepta postulaciones con RUC.');
        }
        if (strlen($ruc) !== 13 || !str_ends_with($ruc, '001')) {
            throw new InvalidArgumentException('El RUC debe tener 13 dígitos y terminar en 001.');
        }
        if ((int) $ruc[2] > 5) {
            throw new InvalidArgumentException('Usa tu RUC de persona natural (tu cédula seguida de 001), no el de una sociedad o entidad.');
        }
        return $ruc;
    }

    /**
     * Completa la postulación con la consulta al SRI (SriIdentificationService::consultar):
     * - Encontrado: nombres = razón social del SRI y se guardan sus datos (proveedor).
     * - No consta: se rechaza.
     * - El servicio no respondió: se acepta sin verificar (el supervisor lo revisa) solo si
     *   el número supera el dígito verificador.
     *
     * @param array<string,mixed> $datos salida de normalizarPostulacion()
     * @param array<string,mixed> $sri   respuesta de la consulta
     * @param string|null $nombreFijo usuario del sistema: su nombre de cuenta se conserva
     */
    public static function aplicarConsultaSri(array $datos, array $sri, ?string $nombreFijo = null): array
    {
        if (!empty($sri['ok']) && is_array($sri['data'] ?? null)) {
            $d = $sri['data'];
            $razon = mb_substr(trim((string) ($d['nombre'] ?? '')), 0, 200);
            if ($razon !== '' && $nombreFijo === null) {
                $datos['nombres'] = mb_substr($razon, 0, 150);
            }
            $obligado = strtoupper((string) ($d['obligado_contabilidad'] ?? ''));
            return array_merge($datos, [
                'razon_social'          => $razon !== '' ? $razon : null,
                'direccion'             => mb_substr(trim((string) ($d['direccion'] ?? '')), 0, 150) ?: null,
                'cod_provincia'         => mb_substr((string) ($d['cod_prov'] ?? ''), 0, 5) ?: null,
                'cod_ciudad'            => mb_substr((string) ($d['cod_ciudad'] ?? ''), 0, 10) ?: null,
                'obligado_contabilidad' => in_array($obligado, ['SI', 'NO'], true) ? $obligado : null,
                'ruc_verificado_at'     => date('Y-m-d H:i:s'),
            ]);
        }
        if (($sri['error'] ?? '') === 'No encontrado.') {
            throw new InvalidArgumentException('Ese RUC no consta en el SRI. Revisa el número.');
        }
        if (!DigitoVerificador::rucValido($datos['ruc'])) {
            throw new InvalidArgumentException('El RUC no es válido. Revisa el número.');
        }
        return array_merge($datos, [
            'razon_social' => null, 'direccion' => null, 'cod_provincia' => null, 'cod_ciudad' => null,
            'obligado_contabilidad' => null, 'ruc_verificado_at' => null,
        ]);
    }

    public static function validarAcuerdo(bool $acepta, string $version): void
    {
        if (!$acepta) {
            throw new InvalidArgumentException('Debes leer y aceptar el acuerdo de confidencialidad.');
        }
        if ($version !== RedContadores::ACUERDO_VERSION) {
            throw new InvalidArgumentException('El acuerdo se actualizó. Recarga la página, léelo otra vez y acéptalo.');
        }
    }

    /** ¿Puede volver a postular quien ya tiene un registro en ese estado? */
    public static function validarPuedePostular(?array $existente): void
    {
        if ($existente === null) {
            return;
        }
        switch ($existente['estado']) {
            case 'aprobado':
                throw new InvalidArgumentException('Ya eres miembro de la Red Contable.');
            case 'suspendido':
                throw new InvalidArgumentException('Tu participación en la Red está suspendida. Escribe a soporte de CMG.');
            case 'postulante':
                throw new InvalidArgumentException('Ya tienes una postulación en revisión. Te avisaremos por correo.');
        }
        // rechazado: puede volver a postular.
    }

    public static function validarAprobable(array $m): void
    {
        if ($m['estado'] !== 'postulante') {
            throw new InvalidArgumentException('Solo se puede aprobar una postulación pendiente.');
        }
        if ($m['origen'] === 'web' && empty($m['correo_verificado_at'])) {
            throw new InvalidArgumentException('El postulante todavía no verificó su correo.');
        }
    }

    public static function validarRechazable(array $m): void
    {
        if ($m['estado'] !== 'postulante') {
            throw new InvalidArgumentException('Solo se puede rechazar una postulación pendiente.');
        }
    }

    public static function validarSuspendible(array $m): void
    {
        if ($m['estado'] !== 'aprobado') {
            throw new InvalidArgumentException('Solo se puede suspender a un miembro activo.');
        }
    }

    public static function validarReactivable(array $m): void
    {
        if ($m['estado'] !== 'suspendido') {
            throw new InvalidArgumentException('Solo se puede reactivar a un miembro suspendido.');
        }
    }

    public static function normalizarNivel(string $nivel): string
    {
        if (!isset(RedContadores::NIVELES[$nivel])) {
            throw new InvalidArgumentException('Elige un nivel válido.');
        }
        return $nivel;
    }

    public static function validarCambioNivel(array $m): void
    {
        if ($m['estado'] !== 'aprobado') {
            throw new InvalidArgumentException('Solo se cambia el nivel de un miembro activo.');
        }
    }

    public static function normalizarMotivo(string $motivo, string $que): string
    {
        $motivo = mb_substr(trim($motivo), 0, 1000);
        if (mb_strlen($motivo) < 5) {
            throw new InvalidArgumentException("Escribe el motivo para {$que}.");
        }
        return $motivo;
    }
}
