<?php

declare(strict_types=1);

namespace App\Rules\modulos;

use App\Helpers\DigitoVerificador;
use InvalidArgumentException;

/**
 * Validaciones de los datos societarios (Presentación Supercias): ficha de la compañía,
 * socios o accionistas y administradores. Cada `normalizar…()` limpia lo que llega del
 * formulario, lo valida (lanza InvalidArgumentException con un mensaje para el usuario) y
 * devuelve el arreglo listo para el repositorio.
 */
class DatosSocietariosRules
{
    public const TIPOS_COMPANIA = [
        'SA'       => 'Sociedad Anónima (S.A.)',
        'CIA_LTDA' => 'Compañía Limitada (Cía. Ltda.)',
        'SAS'      => 'Sociedad por Acciones Simplificada (S.A.S.)',
        'OTRA'     => 'Otra',
    ];

    public const MARCOS_CONTABLES = [
        'NIIF_PYMES'     => 'NIIF para PYMES',
        'NIIF_COMPLETAS' => 'NIIF completas',
    ];

    public const TIPOS_IDENTIFICACION = [
        'CEDULA'    => 'Cédula',
        'RUC'       => 'RUC',
        'PASAPORTE' => 'Pasaporte',
    ];

    public const TIPOS_PERSONA = [
        'NATURAL'  => 'Persona natural',
        'JURIDICA' => 'Persona jurídica',
    ];

    public const CARGOS = [
        'GERENTE_GENERAL' => 'Gerente General',
        'PRESIDENTE'      => 'Presidente',
        'COMISARIO'       => 'Comisario',
        'SECRETARIO'      => 'Secretario',
        'OTRO'            => 'Otro',
    ];

    public const ESTADOS = ['activo' => 'Activo', 'inactivo' => 'Inactivo'];

    // ─── Ficha de la compañía ─────────────────────────────────────────────

    public function normalizarFicha(array $in): array
    {
        $d = [
            'tipo_compania'        => $this->opcion($in['tipo_compania'] ?? '', self::TIPOS_COMPANIA, 'El tipo de compañía no es válido.'),
            'expediente_supercias' => $this->texto($in['expediente_supercias'] ?? '', 20),
            'capital_suscrito'     => $this->monto($in['capital_suscrito'] ?? '', 'El capital suscrito'),
            'capital_pagado'       => $this->monto($in['capital_pagado'] ?? '', 'El capital pagado'),
            'valor_nominal'        => $this->monto($in['valor_nominal'] ?? '', 'El valor nominal', 4),
            'fecha_constitucion'   => $this->fecha($in['fecha_constitucion'] ?? '', 'La fecha de constitución'),
            'fecha_inscripcion_rm' => $this->fecha($in['fecha_inscripcion_rm'] ?? '', 'La fecha de inscripción en el Registro Mercantil'),
            'plazo_duracion_anios' => $this->entero($in['plazo_duracion_anios'] ?? '', 'El plazo de duración', 1, 500),
            'objeto_social'        => $this->texto($in['objeto_social'] ?? '', 4000),
            'marco_contable'       => $this->opcion($in['marco_contable'] ?? '', self::MARCOS_CONTABLES, 'El marco contable no es válido.'),
            'requiere_comisario'   => $this->bool($in['requiere_comisario'] ?? false),
            'correo_representante' => $this->correo($in['correo_representante'] ?? '', 'El correo del representante legal'),
            'correo_contador'      => $this->correo($in['correo_contador'] ?? '', 'El correo del contador'),
            'observaciones'        => $this->texto($in['observaciones'] ?? '', 2000),
        ];

        if ($d['expediente_supercias'] !== null && !preg_match('/^\d{1,20}$/', $d['expediente_supercias'])) {
            throw new InvalidArgumentException('El expediente de la Superintendencia solo lleva números.');
        }
        if ($d['capital_suscrito'] !== null && $d['capital_pagado'] !== null
            && (float) $d['capital_pagado'] > (float) $d['capital_suscrito']) {
            throw new InvalidArgumentException('El capital pagado no puede ser mayor que el capital suscrito.');
        }
        if ($d['fecha_constitucion'] !== null && $d['fecha_inscripcion_rm'] !== null
            && $d['fecha_inscripcion_rm'] < $d['fecha_constitucion']) {
            throw new InvalidArgumentException('La inscripción en el Registro Mercantil no puede ser anterior a la constitución.');
        }
        return $d;
    }

    // ─── Socios ───────────────────────────────────────────────────────────

    public function normalizarSocio(array $in): array
    {
        $d = [
            'tipo_identificacion' => $this->opcion($in['tipo_identificacion'] ?? 'CEDULA', self::TIPOS_IDENTIFICACION, 'El tipo de identificación no es válido.', true),
            'identificacion'      => $this->texto($in['identificacion'] ?? '', 20),
            'nombre'              => $this->texto($in['nombre'] ?? '', 250),
            'tipo_persona'        => $this->opcion($in['tipo_persona'] ?? 'NATURAL', self::TIPOS_PERSONA, 'El tipo de persona no es válido.', true),
            'nacionalidad'        => $this->texto($in['nacionalidad'] ?? '', 60),
            'correo'              => $this->correo($in['correo'] ?? '', 'El correo'),
            'telefono'            => $this->texto($in['telefono'] ?? '', 30),
            'capital'             => $this->monto($in['capital'] ?? '', 'El capital') ?? '0.00',
            'numero_acciones'     => $this->monto($in['numero_acciones'] ?? '', 'El número de acciones o participaciones'),
            'fecha_ingreso'       => $this->fecha($in['fecha_ingreso'] ?? '', 'La fecha de ingreso'),
            'estado'              => $this->opcion($in['estado'] ?? 'activo', self::ESTADOS, 'El estado no es válido.', true),
        ];
        $this->validarPersona($d);
        if ($d['tipo_persona'] === 'JURIDICA' && $d['tipo_identificacion'] === 'CEDULA') {
            throw new InvalidArgumentException('Una persona jurídica se identifica con RUC o con su identificación del exterior (pasaporte).');
        }
        return $d;
    }

    // ─── Administradores ──────────────────────────────────────────────────

    public function normalizarAdministrador(array $in): array
    {
        $d = [
            'cargo'                  => $this->opcion($in['cargo'] ?? '', self::CARGOS, 'Elija el cargo.', true),
            'cargo_detalle'          => $this->texto($in['cargo_detalle'] ?? '', 100),
            'tipo_identificacion'    => $this->opcion($in['tipo_identificacion'] ?? 'CEDULA', self::TIPOS_IDENTIFICACION, 'El tipo de identificación no es válido.', true),
            'identificacion'         => $this->texto($in['identificacion'] ?? '', 20),
            'nombre'                 => $this->texto($in['nombre'] ?? '', 250),
            'nacionalidad'           => $this->texto($in['nacionalidad'] ?? '', 60),
            'correo'                 => $this->correo($in['correo'] ?? '', 'El correo'),
            'es_representante_legal' => $this->bool($in['es_representante_legal'] ?? false),
            'fecha_nombramiento'     => $this->fecha($in['fecha_nombramiento'] ?? '', 'La fecha de nombramiento'),
            'periodo_anios'          => $this->entero($in['periodo_anios'] ?? '', 'El período del nombramiento', 1, 50),
            'fecha_inscripcion_rm'   => $this->fecha($in['fecha_inscripcion_rm'] ?? '', 'La fecha de inscripción del nombramiento'),
            'estado'                 => $this->opcion($in['estado'] ?? 'activo', self::ESTADOS, 'El estado no es válido.', true),
        ];
        $this->validarPersona($d);
        if ($d['cargo'] === 'OTRO' && $d['cargo_detalle'] === null) {
            throw new InvalidArgumentException('Escriba el nombre del cargo.');
        }
        if ($d['cargo'] !== 'OTRO') {
            $d['cargo_detalle'] = null;
        }
        if ($d['estado'] !== 'activo') {
            $d['es_representante_legal'] = false; // un nombramiento terminado no representa a la compañía
        }
        if ($d['fecha_nombramiento'] !== null && $d['fecha_inscripcion_rm'] !== null
            && $d['fecha_inscripcion_rm'] < $d['fecha_nombramiento']) {
            throw new InvalidArgumentException('La inscripción del nombramiento no puede ser anterior a la fecha de nombramiento.');
        }
        return $d;
    }

    /**
     * Avisos (no bloquean) sobre el conjunto: suma del capital de los socios frente al
     * capital suscrito y si falta el representante legal.
     *
     * @return string[]
     */
    public function avisos(?array $ficha, array $socios, array $administradores): array
    {
        $avisos = [];
        $activos = array_filter($socios, static fn (array $s): bool => ($s['estado'] ?? '') === 'activo');
        $suma = round(array_sum(array_map(static fn (array $s): float => (float) $s['capital'], $activos)), 2);
        $suscrito = $ficha !== null && $ficha['capital_suscrito'] !== null ? round((float) $ficha['capital_suscrito'], 2) : null;

        if ($suscrito !== null && !empty($activos) && abs($suma - $suscrito) >= 0.01) {
            $avisos[] = sprintf(
                'El capital de los socios activos suma %s y el capital suscrito de la compañía es %s.',
                number_format($suma, 2, ',', '.'),
                number_format($suscrito, 2, ',', '.')
            );
        }
        $hayRep = false;
        foreach ($administradores as $a) {
            if (($a['estado'] ?? '') === 'activo' && !empty($a['es_representante_legal'])) {
                $hayRep = true;
                break;
            }
        }
        if (!empty($administradores) && !$hayRep) {
            $avisos[] = 'Ningún administrador activo está marcado como representante legal.';
        }
        if ($ficha !== null && !empty($ficha['requiere_comisario'])) {
            $hayComisario = false;
            foreach ($administradores as $a) {
                if (($a['estado'] ?? '') === 'activo' && ($a['cargo'] ?? '') === 'COMISARIO') {
                    $hayComisario = true;
                    break;
                }
            }
            if (!$hayComisario) {
                $avisos[] = 'La compañía requiere comisario y no hay ninguno activo en Administradores.';
            }
        }
        return $avisos;
    }

    // ─── Utilitarios ──────────────────────────────────────────────────────

    private function validarPersona(array &$d): void
    {
        if ($d['nombre'] === null) {
            throw new InvalidArgumentException('Escriba el nombre o razón social.');
        }
        $d['nombre'] = mb_strtoupper($d['nombre']);
        if ($d['identificacion'] === null) {
            throw new InvalidArgumentException('Escriba la identificación.');
        }
        $d['identificacion'] = strtoupper(preg_replace('/\s+/', '', $d['identificacion']));
        if ($d['tipo_identificacion'] === 'CEDULA' && !DigitoVerificador::cedulaValida($d['identificacion'])) {
            throw new InvalidArgumentException('Cédula incorrecta, revisar.');
        }
        if ($d['tipo_identificacion'] === 'RUC' && !DigitoVerificador::rucValido($d['identificacion'])) {
            throw new InvalidArgumentException('RUC incorrecto, revisar.');
        }
        if ($d['tipo_identificacion'] === 'PASAPORTE' && !preg_match('/^[A-Z0-9-]{3,20}$/', $d['identificacion'])) {
            throw new InvalidArgumentException('El pasaporte solo lleva letras, números y guiones.');
        }
    }

    private function texto(mixed $v, int $max): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v) ?? '');
        if ($v === '') {
            return null;
        }
        return mb_substr($v, 0, $max);
    }

    private function opcion(mixed $v, array $opciones, string $error, bool $obligatoria = false): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            if ($obligatoria) {
                throw new InvalidArgumentException($error);
            }
            return null;
        }
        if (!isset($opciones[$v])) {
            throw new InvalidArgumentException($error);
        }
        return $v;
    }

    private function monto(mixed $v, string $campo, int $decimales = 2): ?string
    {
        $v = str_replace([' ', ','], ['', '.'], trim((string) $v));
        if ($v === '') {
            return null;
        }
        if (!is_numeric($v)) {
            throw new InvalidArgumentException("{$campo} debe ser un número.");
        }
        if ((float) $v < 0) {
            throw new InvalidArgumentException("{$campo} no puede ser negativo.");
        }
        if ((float) $v >= 1e14) {
            throw new InvalidArgumentException("{$campo} es demasiado grande.");
        }
        return number_format(round((float) $v, $decimales), $decimales, '.', '');
    }

    private function entero(mixed $v, string $campo, int $min, int $max): ?int
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (!preg_match('/^\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
            throw new InvalidArgumentException("{$campo} debe ser un número entero entre {$min} y {$max}.");
        }
        return (int) $v;
    }

    private function fecha(mixed $v, string $campo): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        $f = \DateTime::createFromFormat('!Y-m-d', $v);
        if ($f === false || $f->format('Y-m-d') !== $v) {
            throw new InvalidArgumentException("{$campo} no es una fecha válida.");
        }
        if ($v > date('Y-m-d')) {
            throw new InvalidArgumentException("{$campo} no puede ser futura.");
        }
        return $v;
    }

    private function correo(mixed $v, string $campo): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (!filter_var($v, FILTER_VALIDATE_EMAIL) || mb_strlen($v) > 150) {
            throw new InvalidArgumentException("{$campo} no es válido.");
        }
        return mb_strtolower($v);
    }

    private function bool(mixed $v): bool
    {
        return in_array($v, [true, 1, '1', 'true', 'on', 'si', 'sí'], true);
    }
}
