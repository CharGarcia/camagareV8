<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\ConfigEstablecimiento;
use App\Helpers\ContextoUsuario;
use App\Helpers\IvaSubtotal;
use App\Helpers\Permisos;
use App\repositories\modulos\AsistenteWhatsappRepository;
use App\Rules\modulos\AsistenteWhatsappRules;
use App\Services\LogSistemaService;

/**
 * Asistente por WhatsApp — fase 3: facturas, pedidos y proformas con confirmación «SÍ», y
 * envío del documento al cliente por correo (docs/diseno/asistente-whatsapp.md §6 y §7).
 *
 * La IA solo PROPONE (preparar): arma la propuesta con los precios y el IVA reales y la
 * guarda; nunca escribe un documento. La emisión la hace confirmar() cuando el usuario
 * responde «SÍ», sin pasar por la IA, y siempre con el Service del documento (que vuelve a
 * validar secuencial, stock, período e IVA bajo candado) como el usuario real.
 */
class AsistenteDocumentosService
{
    /** @var callable(string $tipo, array $datos, array $ctx, string $token): array{id:int, numero:string, estado:string, aviso:string} */
    private $emisor;
    /** @var callable(int $idVenta, int $idEmpresa, int $idUsuario): array */
    private $enviarSri;

    public function __construct(
        private AsistenteWhatsappRepository $repo,
        private AsistenteWhatsappRules $rules,
        private AsistenteCreditosService $creditos,
        private LogSistemaService $log,
        private AsistenteReportesService $archivos,
        ?callable $emisor = null,
        ?callable $enviarSri = null
    ) {
        $this->emisor = $emisor ?? [$this, 'emitirReal'];
        $this->enviarSri = $enviarSri ?? fn(int $id, int $e, int $u) => (new \App\Services\Sri\SriEnvioService())->enviarFacturaVenta($id, $e, $u);
    }

    public function disponible(): bool
    {
        return $this->repo->fase3Disponible();
    }

    /** Documentos que el usuario puede emitir por WhatsApp en esa empresa. */
    public function tiposPermitidos(array $config, int $idEmpresa, int $idUsuario, int $nivel): array
    {
        if (!$this->disponible()) {
            return [];
        }
        $out = [];
        foreach (AsistenteWhatsappRules::DOCUMENTOS as $tipo => $ruta) {
            if (!empty($config["permite_{$tipo}"]) && $config["permite_{$tipo}"] !== 'f' && (int) ($config["id_punto_{$tipo}"] ?? 0) > 0
                && !empty(Permisos::porRutaEnEmpresa($ruta, $idEmpresa, $idUsuario, $nivel)['crear'])) {
                $out[] = $tipo;
            }
        }
        return $out;
    }

    /** Herramientas de la fase 3 para la IA (solo si hay algún documento permitido). */
    public function herramientas(array $tipos): array
    {
        if (!$tipos) {
            return [];
        }
        $lista = implode(', ', $tipos);
        return [
            ['nombre' => 'preparar_documento',
             'descripcion' => "Arma una propuesta de {$lista} con los precios y el IVA reales del sistema, SIN guardarla. "
                 . 'El sistema se la muestra al usuario completa y él la confirma respondiendo SÍ (o NO). '
                 . 'Necesitas el id del cliente (buscar_cliente) y el id de cada producto (buscar_producto). '
                 . 'Si el usuario pide un cambio, vuelve a llamarla con todo actualizado: solo la última propuesta vale.',
             'esquema' => ['type' => 'object', 'properties' => [
                 'tipo'       => ['type' => 'string', 'enum' => $tipos],
                 'id_cliente' => ['type' => 'integer'],
                 'items'      => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                     'id_producto'     => ['type' => 'integer'],
                     'cantidad'        => ['type' => 'number'],
                     'precio_unitario' => ['type' => 'number', 'description' => 'Sin IVA. Omítelo para usar el precio del catálogo; ponlo solo si el usuario lo dijo.'],
                 ], 'required' => ['id_producto', 'cantidad']]],
                 'observaciones' => ['type' => 'string', 'description' => 'Opcional, solo si el usuario la dio.'],
             ], 'required' => ['tipo', 'id_cliente', 'items']]],
            ['nombre' => 'enviar_documento_cliente',
             'descripcion' => 'Propone enviar por correo al cliente (a su correo registrado) un documento que el usuario emitió por WhatsApp. '
                 . 'Sin número, toma el último. El usuario lo confirma con SÍ. Las facturas autorizadas ya se envían solas al cliente.',
             'esquema' => ['type' => 'object', 'properties' => [
                 'tipo'   => ['type' => 'string', 'enum' => $tipos],
                 'numero' => ['type' => 'string', 'description' => 'Ej. 001-001-000000123. Opcional.'],
             ], 'required' => ['tipo']]],
        ];
    }

    // ── Propuestas ──────────────────────────────────────────────────────────

    /**
     * preparar_documento. $ctx: usuario{id,nivel,nombre}, id_empresa, config, id_conversacion, prueba.
     * @return array{para_ia:string, resumen:?string}
     */
    public function preparar(array $in, array $ctx): array
    {
        $idEmpresa = (int) $ctx['id_empresa'];
        $u = $ctx['usuario'];
        $tipo = (string) ($in['tipo'] ?? '');
        if (!in_array($tipo, $this->tiposPermitidos($ctx['config'], $idEmpresa, (int) $u['id'], (int) $u['nivel']), true)) {
            return ['para_ia' => 'Ese documento no está habilitado para WhatsApp en esta empresa o el usuario no tiene permiso para crearlo.', 'resumen' => null];
        }
        try {
            $items = $this->rules->validarItems($in['items'] ?? null);
        } catch (\InvalidArgumentException $e) {
            return ['para_ia' => $e->getMessage(), 'resumen' => null];
        }
        $permCli = Permisos::porRutaEnEmpresa('modulos/clientes', $idEmpresa, (int) $u['id'], (int) $u['nivel']);
        $filtro = empty($permCli['todo']) && (int) $u['nivel'] < 2 ? (int) $u['id'] : null;
        $cliente = $this->repo->clientePorId($idEmpresa, (int) ($in['id_cliente'] ?? 0), $filtro);
        if (!$cliente) {
            return ['para_ia' => 'No encontré ese cliente (búscalo con buscar_cliente y usa su id).', 'resumen' => null];
        }
        $punto = $this->repo->puntoEmision((int) $ctx['config']["id_punto_{$tipo}"], $idEmpresa);
        if (!$punto) {
            return ['para_ia' => 'La serie configurada para este documento ya no está activa. El administrador debe revisarla en Asistente WhatsApp → General.', 'resumen' => null];
        }

        $productos = $this->repo->productosPorIds($idEmpresa, array_column($items, 'id_producto'));
        $lineas = [];
        foreach ($items as $i => $it) {
            $p = $productos[$it['id_producto']] ?? null;
            if (!$p) {
                return ['para_ia' => 'Línea ' . ($i + 1) . ': el producto ' . $it['id_producto'] . ' no existe o está inactivo.', 'resumen' => null];
            }
            $precio = $it['precio_unitario'] ?? (float) $p['precio_base'];
            $pct = (float) $p['porcentaje_iva'];
            $lineas[] = [
                'id_producto' => (int) $p['id'], 'codigo' => (string) $p['codigo'], 'codigo_auxiliar' => $p['codigo_auxiliar'],
                'nombre' => (string) $p['nombre'], 'id_medida' => $p['id_medida'] !== null ? (int) $p['id_medida'] : null,
                'cantidad' => $it['cantidad'], 'precio' => round((float) $precio, 6), 'precio_manual' => $it['precio_unitario'] !== null,
                'pct_iva' => $pct, 'id_tarifa_iva' => $p['id_tarifa_iva'] !== null ? (int) $p['id_tarifa_iva'] : null,
                'codigo_porcentaje' => $pct > 0 ? \App\Helpers\SriIvaHelper::codigoPorcentaje($pct) : (string) ($p['codigo_porcentaje'] ?? '0'),
                'base' => round($it['cantidad'] * (float) $precio, 2),
            ];
        }
        // IVA con la configuración de facturación del establecimiento de la serie (CLAUDE.md §9).
        $modo = IvaSubtotal::modoPunto((int) $punto['id'], $idEmpresa);
        $grupos = [];
        foreach ($lineas as $k => $l) {
            $grupos[$k] = ['grupo' => $l['id_tarifa_iva'] ?: 'pct:' . $l['pct_iva'], 'base' => $l['base'], 'pct' => $l['pct_iva']];
        }
        foreach (IvaSubtotal::repartir($grupos, $modo) as $k => $iva) {
            $lineas[$k]['iva'] = (float) $iva;
        }
        $subtotal = round(array_sum(array_column($lineas, 'base')), 2);
        $ivaTotal = round(array_sum(array_column($lineas, 'iva')), 2);
        $total = round($subtotal + $ivaTotal, 2);

        $formas = $this->repo->formasPagoSri();
        $fp = (string) ($ctx['config']['forma_pago_factura'] ?? '01');
        $max = $ctx['config']['monto_maximo_documento'] ?? null;
        $borrador = $tipo === 'factura' && $max !== null && $max !== '' && $total > (float) $max;
        $datos = [
            'tipo' => $tipo, 'id_cliente' => (int) $cliente['id'], 'cliente' => (string) $cliente['nombre'],
            'identificacion' => (string) $cliente['identificacion'], 'id_punto' => (int) $punto['id'],
            'id_establecimiento' => (int) $punto['id_establecimiento'], 'establecimiento' => (string) $punto['establecimiento'],
            'punto' => (string) $punto['punto'], 'lineas' => $lineas, 'subtotal' => $subtotal, 'iva' => $ivaTotal,
            'total' => $total, 'forma_pago' => $fp, 'solo_borrador' => $borrador,
            'observaciones' => mb_substr(trim((string) ($in['observaciones'] ?? '')), 0, 300),
        ];
        $resumen = $this->resumen($datos, $formas[$fp] ?? $fp, $max !== null && $max !== '' ? (float) $max : null);

        if (!empty($ctx['prueba'])) {
            return ['para_ia' => self::json(['propuesta' => 'mostrada', 'prueba' => true, 'total' => $total,
                'nota' => 'Es una prueba desde el sistema: la propuesta se muestra pero no se puede confirmar. No repitas el detalle.']),
                'resumen' => $resumen . "\n\n_(Prueba: aquí no se emite. Por WhatsApp se emitiría al responder SÍ.)_"];
        }
        $id = $this->repo->crearPropuesta(['id_empresa' => $idEmpresa, 'id_usuario' => (int) $u['id'],
            'id_conversacion' => $ctx['id_conversacion'] ?? null, 'tipo' => $tipo, 'datos' => $datos,
            'resumen' => $resumen, 'total' => $total, 'minutos' => AsistenteWhatsappRules::MINUTOS_PROPUESTA]);
        $this->repo->reemplazarPropuestas($idEmpresa, (int) $u['id'], $id);
        return ['para_ia' => self::json(['propuesta' => 'creada', 'total' => $total,
            'nota' => 'El sistema le muestra al usuario la propuesta completa con la instrucción de responder SÍ o NO, justo después de tu respuesta. No repitas el detalle ni los totales: di en una frase que la revise.']),
            'resumen' => $resumen . "\n\nResponde *SÍ* para emitir o *NO* para cancelar (vence en " . AsistenteWhatsappRules::MINUTOS_PROPUESTA . ' min).'];
    }

    /** enviar_documento_cliente: propuesta de correo al cliente (a su correo registrado). */
    public function prepararCorreo(array $in, array $ctx): array
    {
        $idEmpresa = (int) $ctx['id_empresa'];
        $u = $ctx['usuario'];
        $tipo = (string) ($in['tipo'] ?? '');
        if (!in_array($tipo, $this->tiposPermitidos($ctx['config'], $idEmpresa, (int) $u['id'], (int) $u['nivel']), true)) {
            return ['para_ia' => 'Ese documento no está habilitado para WhatsApp en esta empresa.', 'resumen' => null];
        }
        $numero = trim((string) ($in['numero'] ?? ''));
        $doc = null;
        foreach ($this->repo->documentosEmitidos($idEmpresa, (int) $u['id'], 20) as $d) {
            if ($d['tipo'] === $tipo && ($numero === '' || str_ends_with((string) $d['numero'], ltrim($numero, '0')) || $d['numero'] === $numero)) {
                $doc = $d;
                break;
            }
        }
        if (!$doc) {
            return ['para_ia' => 'No encontré ' . ($numero !== '' ? "la {$tipo} {$numero}" : "ninguna {$tipo}") . ' emitida por el usuario desde WhatsApp. Solo se pueden enviar los documentos emitidos por aquí.', 'resumen' => null];
        }
        $cliente = $this->repo->clientePorId($idEmpresa, (int) $doc['id_cliente'], null);
        $correo = trim((string) ($cliente['email'] ?? ''));
        if ($correo === '') {
            return ['para_ia' => 'El cliente no tiene correo registrado. Debe registrarlo en el sistema (Clientes) para enviarle el documento.', 'resumen' => null];
        }
        $datos = ['tipo_doc' => $tipo, 'id_documento' => (int) $doc['id_documento'], 'numero' => (string) $doc['numero'],
            'id_cliente' => (int) $doc['id_cliente'], 'cliente' => (string) $doc['cliente'], 'correo' => $correo];
        $resumen = "*Enviar por correo*\n" . ucfirst($tipo) . ' ' . $doc['numero'] . "\nA: " . $doc['cliente'] . ' <' . $correo . '>';
        if (!empty($ctx['prueba'])) {
            return ['para_ia' => self::json(['propuesta' => 'mostrada', 'prueba' => true]),
                'resumen' => $resumen . "\n\n_(Prueba: aquí no se envía.)_"];
        }
        $id = $this->repo->crearPropuesta(['id_empresa' => $idEmpresa, 'id_usuario' => (int) $u['id'],
            'id_conversacion' => $ctx['id_conversacion'] ?? null, 'tipo' => 'correo', 'datos' => $datos,
            'resumen' => $resumen, 'total' => null, 'minutos' => AsistenteWhatsappRules::MINUTOS_PROPUESTA]);
        $this->repo->reemplazarPropuestas($idEmpresa, (int) $u['id'], $id);
        return ['para_ia' => self::json(['propuesta' => 'creada', 'nota' => 'El sistema muestra la propuesta y pide SÍ o NO. No la repitas.']),
            'resumen' => $resumen . "\n\nResponde *SÍ* para enviarlo o *NO* para cancelar."];
    }

    // ── Confirmación («SÍ» / «NO», sin IA) ──────────────────────────────────

    /** ¿Hay una propuesta pendiente (aunque vencida) del usuario? */
    public function hayPendiente(int $idEmpresa, int $idUsuario): bool
    {
        return $this->disponible() && $this->repo->propuestaPendiente($idEmpresa, $idUsuario) !== null;
    }

    public function cancelar(int $idEmpresa, int $idUsuario): string
    {
        $p = $this->repo->propuestaPendiente($idEmpresa, $idUsuario);
        if (!$p) {
            return 'No tienes nada pendiente de confirmar.';
        }
        $this->repo->actualizarPropuesta((int) $p['id'], ['estado' => 'cancelada'], $idUsuario);
        return 'Listo, cancelé la propuesta. No se emitió nada.';
    }

    /**
     * Ejecuta la última propuesta pendiente. $ctx: usuario, id_empresa, config, modo, id_conversacion.
     * @return array{texto:string, adjuntos:array, creditos:int, id_accion:?int}
     */
    public function confirmar(array $ctx): array
    {
        $idEmpresa = (int) $ctx['id_empresa'];
        $u = $ctx['usuario'];
        $idUsuario = (int) $u['id'];
        $nada = fn(string $t) => ['texto' => $t, 'adjuntos' => [], 'creditos' => 0, 'id_accion' => null];

        $p = $this->repo->propuestaPendiente($idEmpresa, $idUsuario);
        if (!$p) {
            return $nada('No tienes nada pendiente de confirmar.');
        }
        if (in_array($p['vencida'], [true, 't', 1, '1'], true)) {
            $this->repo->actualizarPropuesta((int) $p['id'], ['estado' => 'vencida'], $idUsuario);
            return $nada('Esa propuesta venció (' . AsistenteWhatsappRules::MINUTOS_PROPUESTA . ' min). Pídemela de nuevo y la vuelvo a armar con los precios de ahora.');
        }
        $datos = json_decode((string) $p['datos'], true) ?: [];
        $tipoDoc = $p['tipo'] === 'correo' ? (string) ($datos['tipo_doc'] ?? '') : (string) $p['tipo'];
        // Se vuelve a comprobar todo: la configuración o los permisos pudieron cambiar.
        if (!in_array($tipoDoc, $this->tiposPermitidos($ctx['config'], $idEmpresa, $idUsuario, (int) $u['nivel']), true)) {
            $this->repo->actualizarPropuesta((int) $p['id'], ['estado' => 'fallida', 'mensaje' => 'Sin permiso o documento deshabilitado'], $idUsuario);
            return $nada('Ya no puedes emitir este documento por WhatsApp (cambió la configuración o tus permisos).');
        }
        if ($p['tipo'] !== 'correo' && $this->repo->documentosHoy($idUsuario) >= AsistenteWhatsappRules::MAX_DOCUMENTOS_DIA) {
            return $nada('Llegaste al máximo de ' . AsistenteWhatsappRules::MAX_DOCUMENTOS_DIA . ' documentos por día desde WhatsApp. Puedes seguir en el sistema.');
        }
        $p = $this->repo->tomarPropuesta((int) $p['id'], $idEmpresa, $idUsuario);
        if (!$p) {
            return $nada('Esa propuesta ya se procesó.');
        }
        $idProp = (int) $p['id'];
        $costo = $p['tipo'] === 'correo' ? AsistenteCreditosService::CONSULTA : AsistenteCreditosService::DOCUMENTO;
        $idAccion = $this->repo->registrarAccion(['id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario,
            'id_conversacion' => $ctx['id_conversacion'] ?? null, 'modo' => (string) $ctx['modo'],
            'herramientas' => $p['tipo'] === 'correo' ? 'enviar_correo' : 'emitir_' . $p['tipo'], 'resultado' => 'en_curso']);
        $this->repo->actualizarPropuesta($idProp, ['id_accion' => $idAccion], $idUsuario);
        if (!$this->creditos->reservar($idEmpresa, $costo, $idAccion)) {
            $this->repo->actualizarPropuesta($idProp, ['estado' => 'fallida', 'mensaje' => 'Sin créditos'], $idUsuario);
            $this->repo->actualizarAccion($idAccion, ['resultado' => 'sin_creditos']);
            return ['texto' => 'No hay créditos suficientes: ' . ($p['tipo'] === 'correo' ? 'enviar un documento' : 'emitir un documento')
                . " cuesta {$costo} créditos. No se emitió nada.", 'adjuntos' => [], 'creditos' => 0, 'id_accion' => $idAccion];
        }

        try {
            $res = $p['tipo'] === 'correo'
                ? $this->ejecutarCorreo($datos, $ctx)
                : ContextoUsuario::como($idUsuario, $idEmpresa, (int) $u['nivel'],
                    fn() => ($this->emisor)((string) $p['tipo'], $datos, $ctx, 'wa-prop-' . $idProp));
        } catch (\Throwable $e) {
            $this->creditos->devolver($idAccion);
            $msg = $this->mensajeUsuario($e);
            $this->repo->actualizarPropuesta($idProp, ['estado' => 'fallida', 'mensaje' => $msg], $idUsuario);
            $this->repo->actualizarAccion($idAccion, ['resultado' => 'error', 'detalle' => mb_substr($msg, 0, 500)]);
            if (!($e instanceof \InvalidArgumentException) && !($e instanceof \RuntimeException && !($e instanceof \PDOException))) {
                \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'confirmar_' . $p['tipo']]);
            }
            return ['texto' => "No se pudo " . ($p['tipo'] === 'correo' ? 'enviar' : 'emitir') . ": {$msg}\n\nNo se cobró. Puedes corregirlo y pedírmelo de nuevo, o hacerlo en el sistema.",
                'adjuntos' => [], 'creditos' => 0, 'id_accion' => $idAccion];
        }

        $this->repo->actualizarPropuesta($idProp, ['estado' => 'emitida', 'id_documento' => $res['id'], 'numero' => $res['numero']], $idUsuario);
        $this->repo->actualizarAccion($idAccion, ['resultado' => 'respondido', 'creditos' => $costo]);
        $this->log->registrar($idUsuario, $idEmpresa, $p['tipo'] === 'correo' ? 'ENVIAR_CORREO_WHATSAPP' : 'EMITIR_DOCUMENTO_WHATSAPP',
            'asistente_propuestas', $idProp, null,
            ['tipo' => $p['tipo'], 'id_documento' => $res['id'], 'numero' => $res['numero'], 'total' => $p['total'], 'origen' => 'asistente_whatsapp']);

        if ($p['tipo'] === 'correo') {
            return ['texto' => '✅ Envié ' . $datos['tipo_doc'] . ' ' . $datos['numero'] . ' a ' . $datos['correo'] . '.',
                'adjuntos' => [], 'creditos' => $costo, 'id_accion' => $idAccion];
        }

        // PDF del documento para el usuario (lo puede reenviar a su cliente).
        $adjuntos = [];
        $pdf = $this->pdf((string) $p['tipo'], (int) $res['id'], $u, $idEmpresa);
        if ($pdf['ok']) {
            $adjuntos[] = ['ruta' => $pdf['ruta'], 'nombre' => ucfirst((string) $p['tipo']) . '_' . $res['numero'] . '.pdf',
                'mime' => 'application/pdf', 'titulo' => ucfirst((string) $p['tipo']) . ' ' . $res['numero'], 'reporte' => false];
        }
        $texto = '✅ ' . ucfirst((string) $p['tipo']) . ' *' . $res['numero'] . '* ' . ($p['tipo'] === 'factura' ? 'emitida' : 'creada')
            . ' para ' . $datos['cliente'] . ' por $' . self::dinero((float) $p['total']) . '.';
        if ($res['aviso'] !== '') {
            $texto .= "\n\n" . $res['aviso'];
        }
        if (!$pdf['ok']) {
            $texto .= "\n\nNo pude generar el PDF; descárgalo desde el sistema.";
        }
        return ['texto' => $texto, 'adjuntos' => $adjuntos, 'creditos' => $costo, 'id_accion' => $idAccion];
    }

    // ── Emisión real (Services de cada documento) ───────────────────────────

    /**
     * Crea el documento con su Service, ya dentro de ContextoUsuario. Lanza la excepción del
     * Service si algo no pasa (stock, período, secuencial…).
     * @return array{id:int, numero:string, estado:string, aviso:string}
     */
    public function emitirReal(string $tipo, array $datos, array $ctx, string $token): array
    {
        $idEmpresa = (int) $ctx['id_empresa'];
        $idUsuario = (int) $ctx['usuario']['id'];
        if (!$this->repo->empresaActiva($idEmpresa)) {
            throw new \InvalidArgumentException('La empresa no está activa.');
        }
        $config = ConfigEstablecimiento::empresa($idEmpresa, (int) $datos['id_establecimiento'], (int) $datos['id_punto']);
        $hoy = date('Y-m-d');
        $obs = trim((string) ($datos['observaciones'] ?? ''));
        $obs = 'Creado por WhatsApp' . ($obs !== '' ? ' — ' . $obs : '');

        if ($tipo === 'pedido') {
            $cab = ['id_cliente' => $datos['id_cliente'], 'fecha_pedido' => $hoy, 'observaciones' => $obs,
                'id_establecimiento' => $datos['id_establecimiento'], 'id_punto_emision' => $datos['id_punto'],
                'establecimiento' => $datos['establecimiento'], 'punto_emision' => $datos['punto'], 'token_guardado' => $token];
            $det = array_map(fn($l) => ['id_producto' => $l['id_producto'], 'cantidad' => $l['cantidad'], 'precio_unitario' => $l['precio'],
                'subtotal' => $l['base'], 'iva' => $l['iva'], 'total' => round($l['base'] + $l['iva'], 2), 'id_unidad_medida' => null], $datos['lineas']);
            \App\Rules\modulos\PedidoRules::validar($cab, $det);
            $id = (int) (new PedidoService())->guardarPedido($cab, $det, $idEmpresa, $idUsuario);
            $row = (new \App\repositories\modulos\PedidoRepository())->obtenerPorId($id, $idEmpresa) ?? [];
            return ['id' => $id, 'numero' => (string) ($row['numero_pedido'] ?? $id), 'estado' => 'Pendiente', 'aviso' => ''];
        }

        $detalles = array_map(fn($l) => [
            'id_producto' => $l['id_producto'], 'es_libre' => '0', 'nombre' => $l['nombre'], 'descripcion' => $l['nombre'],
            'codigo_principal' => $l['codigo'], 'codigo_auxiliar' => $l['codigo_auxiliar'], 'id_unidad_medida' => $l['id_medida'],
            'cantidad' => $l['cantidad'], 'precio_unitario' => $l['precio'], 'descuento' => 0,
            'precio_total_sin_impuesto' => $l['base'], 'porcentaje_iva' => $l['pct_iva'], 'id_tarifa_iva' => $l['id_tarifa_iva'],
            'impuestos' => [['codigo_impuesto' => '2', 'codigo_porcentaje' => $l['codigo_porcentaje'], 'tarifa' => $l['pct_iva'],
                'base_imponible' => $l['base'], 'valor' => $l['iva']]],
        ], $datos['lineas']);

        if ($tipo === 'proforma') {
            $svc = new ProformaService(new \App\repositories\modulos\ProformaRepository(), new \App\Rules\modulos\ProformaRules(), new LogSistemaService());
            $prev = (new \App\Services\SecuencialService())->obtenerSiguienteSecuencial((int) $datos['id_punto'], 'Proformas', $hoy);
            $id = $svc->crear([
                'id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario, 'id_cliente' => $datos['id_cliente'],
                'id_establecimiento' => $datos['id_establecimiento'], 'id_punto_emision' => $datos['id_punto'],
                'establecimiento' => $datos['establecimiento'], 'punto_emision' => $datos['punto'],
                'secuencial' => (string) ($prev['formateado'] ?? '000000001'), 'fecha_emision' => $hoy,
                'tipo_ambiente' => (string) ($config['tipo_ambiente'] ?? '1'), 'dias_vigencia' => 15, 'moneda' => 'DOLAR',
                'estado' => 'borrador', 'observaciones' => $obs, 'detalles' => $detalles, 'info_adicional' => [],
                'total_sin_impuestos' => $datos['subtotal'], 'total_descuento' => 0, 'total_ice' => 0,
                'importe_total' => $datos['total'], 'token_guardado' => $token,
            ], $config);
            $row = (new \App\repositories\modulos\ProformaRepository())->getPorId($id) ?? [];
            return ['id' => $id, 'numero' => self::numero($row), 'estado' => 'borrador', 'aviso' => ''];
        }

        // Factura: se guarda (estado borrador) y, salvo que supere el monto máximo, se envía al SRI.
        $fsvc = new FacturaVentaService(new \App\repositories\modulos\FacturaVentaRepository(), new \App\Rules\modulos\FacturaVentaRules(), new LogSistemaService());
        $id = $fsvc->crear([
            'id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario, 'id_cliente' => $datos['id_cliente'],
            'id_establecimiento' => $datos['id_establecimiento'], 'id_punto_emision' => $datos['id_punto'], 'id_bodega' => null,
            'fecha_emision' => $hoy, 'establecimiento' => $datos['establecimiento'], 'punto_emision' => $datos['punto'],
            'secuencial' => '', 'secuencial_automatico' => true, 'empresa_config' => $config, 'detalles' => $detalles,
            'pagos' => [['forma_pago' => $datos['forma_pago'], 'total' => $datos['total'], 'plazo' => 0]],
            'info_adicional' => [], 'total_sin_impuestos' => $datos['subtotal'], 'total_descuento' => 0,
            'importe_total' => $datos['total'], 'propina' => 0, 'observaciones' => $obs, 'token_guardado' => $token,
        ]);
        $repoF = new \App\repositories\modulos\FacturaVentaRepository();
        $numero = self::numero($repoF->getPorId($id) ?? []);
        if (!empty($datos['solo_borrador'])) {
            return ['id' => $id, 'numero' => $numero, 'estado' => 'borrador',
                'aviso' => 'Supera el monto máximo para WhatsApp: quedó en *borrador* para que la revisen y envíen al SRI desde el sistema.'];
        }
        try {
            $sri = ($this->enviarSri)($id, $idEmpresa, $idUsuario);
        } catch (\Throwable $e) {
            $sri = ['ok' => false, 'estado' => 'error', 'mensaje' => $e->getMessage()];
        }
        $estado = (string) ($sri['estado'] ?? '');
        if (!empty($sri['ok']) && $estado === 'autorizado') {
            return ['id' => $id, 'numero' => $numero, 'estado' => 'autorizado',
                'aviso' => 'Autorizada por el SRI.' . (($sri['estado_correo'] ?? '') === 'enviado' ? ' El cliente la recibió por correo.' : '')];
        }
        return ['id' => $id, 'numero' => $numero, 'estado' => $estado !== '' ? $estado : 'borrador',
            'aviso' => '⚠ Quedó guardada, pero el SRI aún no la autoriza: ' . mb_substr(trim((string) ($sri['mensaje'] ?? 'sin respuesta')), 0, 300)
                . ' Revísala en Facturas de Venta.'];
    }

    /** Correo al cliente con la acción del propio módulo (mismo PDF y plantilla que desde la pantalla). */
    private function ejecutarCorreo(array $datos, array $ctx): array
    {
        $acciones = [
            'factura'  => [\App\controllers\modulos\FacturaVentaController::class, 'reenviarCorreoAjax'],
            'pedido'   => [\App\controllers\modulos\PedidosController::class, 'enviarCorreoAjax'],
            'proforma' => [\App\controllers\modulos\ProformasController::class, 'enviarCorreoAjax'],
        ];
        [$clase, $accion] = $acciones[$datos['tipo_doc']];
        $r = $this->archivos->accionDocumento($clase, $accion, ['id' => (string) $datos['id_documento'], 'correos' => $datos['correo']],
            'POST', 'json', $ctx['usuario'], ['id' => (int) $ctx['id_empresa'], 'ruc' => $this->repo->rucEmpresa((int) $ctx['id_empresa'])]);
        if (!$r['ok'] || empty($r['json']['ok'])) {
            throw new \RuntimeException((string) ($r['json']['mensaje'] ?? $r['json']['error'] ?? 'el correo no salió.'));
        }
        return ['id' => (int) $datos['id_documento'], 'numero' => (string) $datos['numero'], 'estado' => 'enviado', 'aviso' => ''];
    }

    /** PDF del documento, con la acción PDF de su módulo. */
    private function pdf(string $tipo, int $id, array $usuario, int $idEmpresa): array
    {
        $acciones = [
            'factura'  => [\App\controllers\modulos\FacturaVentaController::class, 'exportarPdfAjax'],
            'pedido'   => [\App\controllers\modulos\PedidosController::class, 'pdf'],
            'proforma' => [\App\controllers\modulos\ProformasController::class, 'exportarPdfAjax'],
        ];
        [$clase, $accion] = $acciones[$tipo];
        return $this->archivos->accionDocumento($clase, $accion, ['id' => (string) $id], 'GET', 'pdf', $usuario,
            ['id' => $idEmpresa, 'ruc' => $this->repo->rucEmpresa($idEmpresa)]);
    }

    // ── Utilidades ──────────────────────────────────────────────────────────

    private function resumen(array $d, string $formaPago, ?float $max): string
    {
        $l = ['*Propuesta de ' . $d['tipo'] . '*', 'Cliente: ' . $d['cliente'] . ' (' . $d['identificacion'] . ')',
            'Serie: ' . $d['establecimiento'] . '-' . $d['punto'], ''];
        foreach ($d['lineas'] as $x) {
            $l[] = '• ' . self::cantidad((float) $x['cantidad']) . ' × ' . $x['nombre'] . ' — $' . self::dinero((float) $x['precio'])
                . ($x['precio_manual'] ? ' (precio indicado)' : '') . ' = $' . self::dinero((float) $x['base'])
                . ($x['pct_iva'] > 0 ? '' : ' (IVA 0%)');
        }
        $l[] = '';
        $l[] = 'Subtotal: $' . self::dinero($d['subtotal']);
        $l[] = 'IVA: $' . self::dinero($d['iva']);
        $l[] = '*Total: $' . self::dinero($d['total']) . '*';
        if ($d['tipo'] === 'factura') {
            $l[] = 'Forma de pago: ' . $formaPago;
            if ($d['solo_borrador']) {
                $l[] = '⚠ Supera el monto máximo para WhatsApp ($' . self::dinero((float) $max) . '): quedará en borrador para revisarla en el sistema.';
            } else {
                $l[] = 'Se enviará al SRI al confirmar.';
            }
        }
        if ($d['observaciones'] !== '') {
            $l[] = 'Observación: ' . $d['observaciones'];
        }
        return implode("\n", $l);
    }

    private function mensajeUsuario(\Throwable $e): string
    {
        // Los Services lanzan mensajes para el usuario; un error de base de datos no se muestra.
        if ($e instanceof \PDOException) {
            return 'error interno al guardar.';
        }
        return mb_substr(trim($e->getMessage()), 0, 400) ?: 'error desconocido.';
    }

    private static function numero(array $r): string
    {
        $sec = (string) ($r['secuencial'] ?? '');
        return ($r['establecimiento'] ?? '') !== '' ? $r['establecimiento'] . '-' . $r['punto_emision'] . '-' . str_pad($sec, 9, '0', STR_PAD_LEFT) : $sec;
    }

    public static function dinero(float $v): string
    {
        return number_format($v, 2, ',', '.');
    }

    private static function cantidad(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, ',', '.'), '0'), ',');
    }

    private static function json(array $d): string
    {
        return json_encode($d, JSON_UNESCAPED_UNICODE);
    }
}
