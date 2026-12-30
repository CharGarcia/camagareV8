<?php
declare(strict_types=1);

namespace App\Rules;

use InvalidArgumentException;

/** Datos de contacto que cada usuario mantiene al día (ventana al ingresar y «Mi perfil»). */
final class DatosUsuarioRules
{
    public const CARGOS = [
        'gerente'       => 'Dueño o gerente',
        'administrador' => 'Administrador',
        'contador'      => 'Contador',
        'ventas'        => 'Ventas o caja',
        'otro'          => 'Otro',
    ];

    /** Veces que se puede pulsar «Más tarde» (una por ingreso) y cada cuántos meses se vuelven a confirmar. */
    public const MAX_POSPONER = 3;
    public const MESES_VIGENCIA = 6;

    /** Celular normalizado (09XXXXXXXX, o +código y número si es de otro país), o '' si no sirve. */
    public static function celular(string $tel): string
    {
        $t = preg_replace('/[\s().-]/', '', $tel) ?? '';
        $t = preg_replace('/^(\+|00)?593(0?)(9\d{8})$/', '0$3', $t) ?? '';
        if (preg_match('/^09\d{8}$/', $t)) {
            return preg_match('/^09(\d)\1{7}$/', $t) ? '' : $t;
        }
        return preg_match('/^\+(?!593)[1-9]\d{7,14}$/', $t) ? $t : '';
    }

    private static function nombreCompleto(string $n): bool
    {
        return (bool) preg_match('/^\S*\pL{2,}\S*(\s+\S*\pL+\S*)+$/u', trim($n));
    }

    /** ¿Se le deben pedir los datos? Ni al superadministrador ni a las cuentas que solo son de la Red Contable. */
    public static function seLePide(array $u): bool
    {
        return (int) $u['nivel'] < 3 && !$u['solo_red'];
    }

    /**
     * '' = nada que pedir; 'faltan' = hay datos incompletos; 'confirmar' = completos pero antiguos.
     * $u['meses'] son los meses desde la última confirmación, o null si nunca confirmó.
     */
    public static function motivo(array $u): string
    {
        if (!self::seLePide($u)) {
            return '';
        }
        if ($u['meses'] === null || $u['acepta_contacto'] === null || !isset(self::CARGOS[$u['cargo'] ?? ''])
            || self::celular((string) $u['telefono']) === '' || !filter_var(trim((string) $u['mail']), FILTER_VALIDATE_EMAIL) || !self::nombreCompleto((string) $u['nombre'])) {
            return 'faltan';
        }
        return $u['meses'] >= self::MESES_VIGENCIA ? 'confirmar' : '';
    }

    /**
     * Valida lo escrito. $exigir = false (superadministrador en «Mi perfil»): celular y cargo pueden quedar vacíos.
     *
     * @return array{nombre:string,mail:string,telefono:string,cargo:?string,acepta_contacto:bool}
     */
    public function validar(array $d, bool $exigir = true): array
    {
        $nombre = trim(preg_replace('/\s+/u', ' ', (string) ($d['nombre'] ?? '')) ?? '');
        $mail = trim((string) ($d['mail'] ?? ''));
        $telefono = trim((string) ($d['telefono'] ?? ''));
        $cargo = (string) ($d['cargo'] ?? '');
        if ($nombre === '' || ($exigir && !self::nombreCompleto($nombre))) {
            throw new InvalidArgumentException('Escriba su nombre y su apellido.');
        }
        if (mb_strlen($nombre) > 100) {
            throw new InvalidArgumentException('El nombre no puede superar los 100 caracteres.');
        }
        if (($mail === '' && $exigir) || ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) || mb_strlen($mail) > 100) {
            throw new InvalidArgumentException('Escriba un correo válido.');
        }
        $celular = self::celular($telefono);
        if ($celular === '' && ($exigir || $telefono !== '')) {
            throw new InvalidArgumentException('Escriba un celular válido: 10 dígitos que empiecen con 09, o + y el código del país si es de otro país.');
        }
        if (!isset(self::CARGOS[$cargo]) && ($exigir || $cargo !== '')) {
            throw new InvalidArgumentException('Elija su cargo.');
        }
        return ['nombre' => $nombre, 'mail' => $mail, 'telefono' => $celular, 'cargo' => $cargo ?: null,
                'acepta_contacto' => in_array($d['acepta_contacto'] ?? '', ['1', 1, true], true)];
    }
}
