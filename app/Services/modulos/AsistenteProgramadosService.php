<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\ContextoUsuario;
use App\repositories\modulos\AsistenteWhatsappRepository;
use App\Rules\modulos\AsistenteWhatsappRules;
use App\Services\LogSistemaService;

/**
 * Asistente por WhatsApp — fase 4: reportes programados. Una automatización (módulo
 * Automatizaciones → «Asistente WhatsApp» → «Enviar reporte por WhatsApp») genera uno de
 * los reportes del asistente y se lo envía por WhatsApp a QUIEN LA CREÓ, con SUS permisos
 * (ver, pestañas, vendedores, personalización y registros propios, igual que la
 * herramienta generar_reporte). Nunca se envía a otra persona.
 *
 * Meta solo deja mandar mensajes libres dentro de las 24 h desde que el usuario escribió;
 * fuera de esa ventana se usa una plantilla aprobada (la de CaMaGaRe en modo compartido,
 * la que elija la automatización en modo propio), y cuesta créditos extra.
 */
class AsistenteProgramadosService
{
    /** Créditos extra cuando hay que usar plantilla (Meta la cobra). */
    public const PLANTILLA = 2;
    /** Margen sobre las 24 h de Meta. */
    private const HORAS_VENTANA = 23.5;

    /** @var callable(int $idEmpresa): array lista de plantillas aprobadas de la empresa (nombre, idioma) */
    private $plantillasEmpresa;

    public function __construct(
        private AsistenteWhatsappRepository $repo,
        private AsistenteCreditosService $creditos,
        private AsistenteEnvioService $envio,
        private AsistenteReportesService $reportes,
        private LogSistemaService $log,
        ?callable $plantillasEmpresa = null,
        private ?\DateTimeImmutable $ahora = null
    ) {
        $this->plantillasEmpresa = $plantillasEmpresa ?? static fn(int $e): array => (new \App\models\WhatsappPlantilla())->getPlantillasAprobadas($e);
    }

    public static function crear(): self
    {
        $repo = new AsistenteWhatsappRepository();
        return new self($repo, new AsistenteCreditosService($repo), new AsistenteEnvioService($repo), new AsistenteReportesService(), new LogSistemaService());
    }

    /** Opciones del parámetro «Reporte» de la automatización: 'clave:VISTA' => título. */
    public static function opcionesReporte(): array
    {
        $out = [];
        foreach (AsistenteReportesService::CATALOGO as $clave => $r) {
            foreach ($r['vistas'] as $vista => $txt) {
                $out["{$clave}:{$vista}"] = $r['titulo'] . ' — ' . $txt;
            }
        }
        return $out;
    }

    /**
     * Genera y envía el reporte. Lanza \RuntimeException con un motivo claro si no se pudo
     * (queda en el historial de la automatización); los créditos solo se cobran si llega.
     * @return array{registros:int, mensaje:string}
     */
    public function enviarReporte(int $idEmpresa, int $idUsuario, array $p): array
    {
        if (!$this->repo->disponible()) {
            throw new \RuntimeException('Falta aplicar el SQL del asistente por WhatsApp.');
        }
        [$clave, $vista] = array_pad(explode(':', (string) ($p['reporte'] ?? ''), 2), 2, '');
        $def = AsistenteReportesService::CATALOGO[$clave] ?? null;
        if ($def === null || !isset($def['vistas'][$vista])) {
            throw new \RuntimeException('Elija un reporte de la lista en la automatización.');
        }
        $periodo = (string) ($p['periodo'] ?? 'ayer');
        if (!isset(AsistenteWhatsappRules::PERIODOS_PROGRAMADOS[$periodo])) {
            throw new \RuntimeException('Período no válido.');
        }
        $formato = ($p['formato'] ?? 'excel') === 'pdf' ? 'pdf' : 'excel';

        if (!$this->repo->empresaActiva($idEmpresa)) {
            throw new \RuntimeException('La empresa no está activa.');
        }
        $config = $this->repo->configEmpresa($idEmpresa);
        $modo = (string) ($config['modo'] ?? 'apagado');
        if ($modo === 'apagado') {
            throw new \RuntimeException('El asistente por WhatsApp está apagado en esta empresa.');
        }
        $usuario = $this->repo->usuarioVinculado($idUsuario);
        if (!$usuario) {
            throw new \RuntimeException('Quien creó la automatización no tiene su celular vinculado (Mi perfil → WhatsApp).');
        }
        if (!$this->repo->usuarioAsignado($idEmpresa, $idUsuario) || !$this->repo->usuarioHabilitado($idEmpresa, $idUsuario)) {
            throw new \RuntimeException('Quien creó la automatización no está habilitado en el asistente de esta empresa (pestaña Usuarios).');
        }
        if ($modo === 'compartido' && in_array(($this->repo->configGlobal() ?? [])['pausado'] ?? false, [true, 't', 'true', 1, '1'], true)) {
            return ['registros' => 0, 'mensaje' => 'El asistente de CaMaGaRe está en pausa; no se envió el reporte.'];
        }
        $nivel = (int) $usuario['nivel'];
        $tel = (string) $usuario['telefono'];
        $canal = $modo === 'compartido' ? 'central' : 'empresa:' . $idEmpresa;

        // Mismos permisos que si lo pidiera por chat.
        $hoy = ($this->ahora ?? new \DateTimeImmutable())->setTime(0, 0);
        [$desde, $hasta, $textoPeriodo] = AsistenteWhatsappRules::rangoPeriodo($periodo, $hoy);
        if (!$def['fechas']) {
            $textoPeriodo = 'al ' . $hoy->format('d-m-Y');
        }
        try {
            $prep = ContextoUsuario::como($idUsuario, $idEmpresa, $nivel, fn() => $this->reportes->preparar(
                ['reporte' => $clave, 'vista' => $vista, 'formato' => $formato, 'desde' => $desde, 'hasta' => $hasta],
                $this->reportes->disponibles($idEmpresa, $idUsuario, $nivel)
            ));
        } catch (\InvalidArgumentException $e) {
            throw new \RuntimeException('Quien creó la automatización no tiene permiso para ver ese reporte.');
        }

        // ¿Ventana de 24 h abierta o plantilla?
        $idConv = $this->repo->conversacionId($canal, $tel);
        $ultimo = $this->repo->ultimoEntranteAt($idConv);
        $ahora = $this->ahora ?? new \DateTimeImmutable();
        $libre = $ultimo !== null && ($ahora->getTimestamp() - strtotime($ultimo)) < self::HORAS_VENTANA * 3600;
        $plantilla = null;
        if (!$libre) {
            $plantilla = $this->plantilla($modo, $idEmpresa, (string) ($p['plantilla_whatsapp'] ?? ''));
            if ($plantilla === null) {
                throw new \RuntimeException($modo === 'compartido'
                    ? 'El usuario no escribió al asistente en las últimas 24 h y CaMaGaRe aún no configuró la plantilla de reportes.'
                    : 'El usuario no escribió al asistente en las últimas 24 h: elija en la automatización una plantilla aprobada con encabezado de documento.');
            }
        }
        $costo = AsistenteCreditosService::REPORTE + ($plantilla ? self::PLANTILLA : 0);

        $idAccion = $this->repo->registrarAccion(['id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario, 'id_conversacion' => $idConv,
            'modo' => $modo, 'herramientas' => 'reporte_programado', 'resultado' => 'en_curso', 'detalle' => 'Reporte programado: ' . $prep['titulo']]);
        if (!$this->creditos->reservar($idEmpresa, $costo, $idAccion)) {
            $this->repo->actualizarAccion($idAccion, ['resultado' => 'sin_creditos']);
            throw new \RuntimeException("No hay créditos suficientes ({$costo}) para enviar el reporte.");
        }

        $r = $this->reportes->generar($prep, $usuario, ['id' => $idEmpresa, 'ruc' => $this->repo->rucEmpresa($idEmpresa)]);
        if (!$r['ok']) {
            $this->creditos->devolver($idAccion);
            $this->repo->actualizarAccion($idAccion, ['resultado' => 'error', 'creditos' => 0, 'detalle' => $r['error']]);
            throw new \RuntimeException($r['error'] . ' No se cobró.');
        }
        $empresa = $this->repo->nombreEmpresa($idEmpresa);
        $env = $plantilla
            ? $this->envio->enviarPlantillaDocumento($canal, $tel, $plantilla['nombre'], $plantilla['idioma'], $r['ruta'], $prep['nombre'], $prep['mime'],
                [$prep['titulo'], $textoPeriodo, $empresa])
            : $this->envio->enviarDocumento($canal, $tel, $r['ruta'], $prep['nombre'], $prep['mime'],
                '🤖 *' . \App\Rules\modulos\AsistenteWhatsappRules::NOMBRE . "*\n📊 {$prep['titulo']}\nPeríodo: {$textoPeriodo}\n{$empresa} · reporte programado");
        @unlink($r['ruta']);
        if (!$env['ok']) {
            $this->creditos->devolver($idAccion);
            $this->repo->actualizarAccion($idAccion, ['resultado' => 'error', 'creditos' => 0, 'detalle' => 'No se pudo enviar: ' . $env['error']]);
            throw new \RuntimeException('WhatsApp no aceptó el envío: ' . $env['error'] . ' No se cobró.');
        }
        $this->repo->guardarSaliente($idConv, $idEmpresa, '📎 ' . $prep['nombre'] . ' (reporte programado)', $env['wamid']);
        $this->repo->actualizarAccion($idAccion, ['resultado' => 'respondido', 'creditos' => $costo]);
        $this->log->registrar($idUsuario, $idEmpresa, 'REPORTE_PROGRAMADO_WHATSAPP', 'asistente_acciones', $idAccion, null,
            ['reporte' => $prep['clave'], 'archivo' => $prep['nombre'], 'filtros' => $prep['params'], 'plantilla' => $plantilla['nombre'] ?? null]);
        return ['registros' => 1, 'mensaje' => 'Se envió ' . $prep['nombre'] . ' a ' . $usuario['nombre']
            . ($plantilla ? ' (con plantilla)' : '') . ". Créditos: {$costo}."];
    }

    /** Plantilla para enviar fuera de la ventana de 24 h, o null si no hay. @return array{nombre:string, idioma:string}|null */
    private function plantilla(string $modo, int $idEmpresa, string $elegida): ?array
    {
        if ($modo === 'compartido') {
            $g = $this->repo->configGlobal() ?? [];
            $n = trim((string) ($g['plantilla_reporte'] ?? ''));
            return $n !== '' ? ['nombre' => $n, 'idioma' => (string) ($g['plantilla_reporte_idioma'] ?? 'es') ?: 'es'] : null;
        }
        if ($elegida === '') {
            return null;
        }
        foreach (($this->plantillasEmpresa)($idEmpresa) as $pl) {
            if ((string) $pl['nombre'] === $elegida) {
                return ['nombre' => $elegida, 'idioma' => (string) ($pl['idioma'] ?? 'es') ?: 'es'];
            }
        }
        return null;
    }
}
