<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\Booleano;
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

    private const RUTA_CLIENTES = 'modulos/clientes';
    /** Tipos de identificación del módulo Clientes (ClienteRules). */
    private const TIPOS_ID = ['RUC' => '04', 'CEDULA' => '05', 'PASAPORTE' => '06'];
    private const NOMBRES_TIPO_ID = ['04' => 'RUC', '05' => 'Cédula', '06' => 'Pasaporte'];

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
        // Clientes nuevos: no son un documento con serie, solo piden el permiso Crear de Clientes.
        if ($this->repo->clientesDisponible() && !empty(Permisos::porRutaEnEmpresa(self::RUTA_CLIENTES, $idEmpresa, $idUsuario, $nivel)['crear'])) {
            $out[] = 'cliente';
        }
        return $out;
    }

    /** Herramientas de la fase 3 para la IA (solo si hay algún documento permitido). */
    public function herramientas(array $tipos): array
    {
        $out = [];
        if (in_array('cobro', $tipos, true)) {
            $out[] = ['nombre' => 'preparar_cobro',
             'descripcion' => 'Arma una propuesta de COBRO de facturas de venta de un cliente (crea un Ingreso), SIN guardarla. '
                 . 'El sistema se la muestra al usuario y él la confirma respondiendo SÍ (o NO). Necesitas el id del cliente (buscar_cliente). '
                 . 'Llámala sin facturas para ver las facturas pendientes del cliente con su saldo (incluye los saldos iniciales de cartera, que se cobran igual, por su número). Sin monto, se cobra el saldo completo de la factura. '
                 . 'La forma de cobro es la que dijo el usuario (efectivo, transferencia, banco…); si no la dijo o no coincide, el sistema te da la lista para preguntarle. '
                 . 'Si el usuario pide un cambio, vuelve a llamarla con todo actualizado: solo la última propuesta vale.',
             'esquema' => ['type' => 'object', 'properties' => [
                 'id_cliente' => ['type' => 'integer'],
                 'facturas'   => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                     'numero' => ['type' => 'string', 'description' => 'Número de la factura, completo (001-001-000000123) o solo el secuencial.'],
                     'monto'  => ['type' => 'number', 'description' => 'Valor que se cobra. Omítelo para cobrar todo el saldo.'],
                 ], 'required' => ['numero']]],
                 'forma_cobro' => ['type' => 'string', 'description' => 'Nombre de la forma de cobro (p. ej. Efectivo, Banco Pichincha).'],
                 'operacion_bancaria' => ['type' => 'string', 'enum' => ['TRANSFERENCIA', 'DEPOSITO', 'CHEQUE'],
                     'description' => 'Solo si la forma de cobro es bancaria: cómo llegó el dinero. Si el usuario no lo dijo, pregúntaselo (el sistema te avisará).'],
                 'numero_cheque'      => ['type' => 'string', 'description' => 'Solo con CHEQUE: número del cheque.'],
                 'fecha_cobro_cheque' => ['type' => 'string', 'description' => 'Solo con CHEQUE: fecha en que se puede cobrar (AAAA-MM-DD, o «hoy» si es al día).'],
                 'referencia'  => ['type' => 'string', 'description' => 'Opcional: número de comprobante de la transferencia o del depósito, si el usuario lo dio.'],
             ], 'required' => ['id_cliente']]];
        }
        if (in_array('cliente', $tipos, true)) {
            $out[] = ['nombre' => 'preparar_cliente',
             'descripcion' => 'Arma una propuesta de CLIENTE NUEVO, SIN guardarlo; el usuario la confirma respondiendo SÍ. '
                 . 'Úsala solo si buscar_cliente no lo encontró y el usuario quiere crearlo. Pide los datos que falten: nombre o razón social, '
                 . 'cédula, RUC o pasaporte y correo electrónico (obligatorios); teléfono y dirección son opcionales. '
                 . 'Se validan como en el módulo Clientes; si algo no es válido, el sistema te dice qué preguntar.',
             'esquema' => ['type' => 'object', 'properties' => [
                 'nombre'         => ['type' => 'string', 'description' => 'Nombre completo o razón social'],
                 'identificacion' => ['type' => 'string', 'description' => 'Cédula (10 dígitos), RUC (13) o pasaporte'],
                 'tipo_identificacion' => ['type' => 'string', 'enum' => ['CEDULA', 'RUC', 'PASAPORTE'], 'description' => 'Opcional: se deduce por los dígitos; obligatorio solo para pasaporte'],
                 'email'     => ['type' => 'string', 'description' => 'Correo electrónico (varios, separados por coma)'],
                 'telefono'  => ['type' => 'string'],
                 'direccion' => ['type' => 'string'],
             ], 'required' => ['nombre', 'identificacion']]];
        }
        $tipos = array_values(array_diff($tipos, ['cobro', 'cliente']));
        if (!$tipos) {
            return $out;
        }
        $lista = implode(', ', $tipos);
        return array_merge($out, [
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
                     'servicio_nuevo'  => ['type' => 'string', 'description' => 'Solo si buscar_producto no lo encontró, la empresa permite crear servicios y el usuario ACEPTÓ crearlo: nombre del servicio (en vez de id_producto). Requiere precio_unitario. Se crea en el catálogo al confirmar.'],
                     'cantidad'        => ['type' => 'number'],
                     'precio_unitario' => ['type' => 'number', 'description' => 'Sin IVA. Omítelo para usar el precio del catálogo; ponlo solo si el usuario lo dijo.'],
                 ], 'required' => ['cantidad']]],
                 'observaciones' => ['type' => 'string', 'description' => 'Opcional, solo si el usuario la dio.'],
             ], 'required' => ['tipo', 'id_cliente', 'items']]],
            ['nombre' => 'enviar_documento_cliente',
             'descripcion' => 'Propone enviar por correo al cliente (a su correo registrado) un documento que el usuario emitió por WhatsApp. '
                 . 'Sin número, toma el último. El usuario lo confirma con SÍ. Las facturas autorizadas ya se envían solas al cliente.',
             'esquema' => ['type' => 'object', 'properties' => [
                 'tipo'   => ['type' => 'string', 'enum' => $tipos],
                 'numero' => ['type' => 'string', 'description' => 'Ej. 001-001-000000123. Opcional.'],
             ], 'required' => ['tipo']]],
        ]);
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

        // Servicios nuevos (registro libre): solo si la serie lo permite; si ya existe uno con
        // ese nombre se usa el del catálogo (no se duplica).
        $libre = null;
        foreach ($items as $k => $it) {
            if ($it['servicio_nuevo'] === null) {
                continue;
            }
            $idEx = $this->repo->productoIdPorNombre($idEmpresa, $it['servicio_nuevo']);
            if ($idEx !== null) {
                $items[$k]['id_producto'] = $idEx;
                $items[$k]['servicio_nuevo'] = null;
                continue;
            }
            if ($tipo === 'pedido') {
                return ['para_ia' => 'Los pedidos solo admiten productos del catálogo: «' . $it['servicio_nuevo'] . '» no existe. Dile al usuario que lo cree primero en el sistema (Productos) o que lo facture.', 'resumen' => null];
            }
            $libre ??= $this->servicioLibrePunto($ctx['config'], $tipo, $idEmpresa);
            if ($libre === null) {
                return ['para_ia' => 'Esta empresa no permite registrar servicios libremente en la serie de ' . $tipo
                    . ' («Permitir ingreso de registros libremente» está apagado): «' . $it['servicio_nuevo']
                    . '» debe crearse primero en el sistema (Productos).', 'resumen' => null];
            }
        }

        $productos = $this->repo->productosPorIds($idEmpresa, array_column($items, 'id_producto'));
        $lineas = [];
        foreach ($items as $i => $it) {
            if ($it['servicio_nuevo'] !== null) {
                $pct = (float) $libre['porcentaje_iva'];
                $precio = (float) $it['precio_unitario'];
                $lineas[] = [
                    'id_producto' => null, 'servicio_nuevo' => true, 'codigo' => '', 'codigo_auxiliar' => null,
                    'nombre' => $it['servicio_nuevo'], 'id_medida' => null,
                    'cantidad' => $it['cantidad'], 'precio' => round($precio, 6), 'precio_manual' => false,
                    'pct_iva' => $pct, 'id_tarifa_iva' => $libre['id'] !== null ? (int) $libre['id'] : null,
                    'codigo_porcentaje' => $pct > 0 ? \App\Helpers\SriIvaHelper::codigoPorcentaje($pct) : (string) ($libre['codigo'] ?? '0'),
                    'base' => round($it['cantidad'] * $precio, 2),
                ];
                continue;
            }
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
            'resumen' => $resumen . "\n\n" . AsistenteWhatsappRules::opcionesSiNo('emitir', 'cancelar')];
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
            'resumen' => $resumen . "\n\n" . AsistenteWhatsappRules::opcionesSiNo('enviarlo', 'cancelar', false)];
    }

    /**
     * preparar_cobro: propuesta de cobro de facturas de venta de un cliente (crea un Ingreso
     * al confirmar). Las facturas y sus saldos salen del mismo cálculo que el módulo Ingresos.
     * @return array{para_ia:string, resumen:?string}
     */
    public function prepararCobro(array $in, array $ctx): array
    {
        $idEmpresa = (int) $ctx['id_empresa'];
        $u = $ctx['usuario'];
        if (!in_array('cobro', $this->tiposPermitidos($ctx['config'], $idEmpresa, (int) $u['id'], (int) $u['nivel']), true)) {
            return ['para_ia' => 'Los cobros por WhatsApp no están habilitados en esta empresa o el usuario no tiene permiso para crear Ingresos.', 'resumen' => null];
        }
        $permCli = Permisos::porRutaEnEmpresa('modulos/clientes', $idEmpresa, (int) $u['id'], (int) $u['nivel']);
        $filtro = empty($permCli['todo']) && (int) $u['nivel'] < 2 ? (int) $u['id'] : null;
        $cliente = $this->repo->clientePorId($idEmpresa, (int) ($in['id_cliente'] ?? 0), $filtro);
        if (!$cliente) {
            return ['para_ia' => 'No encontré ese cliente (búscalo con buscar_cliente y usa su id).', 'resumen' => null];
        }
        $pendientes = $this->facturasPendientes((int) $cliente['id'], $idEmpresa);
        if (!$pendientes) {
            return ['para_ia' => 'El cliente ' . $cliente['nombre'] . ' no tiene facturas pendientes de cobro.', 'resumen' => null];
        }
        $lista = self::json(array_map(fn($f) => ['numero' => $f['numero_documento'], 'fecha' => $f['fecha_emision'],
            'tipo' => self::nombreTipoCobro((string) $f['tipo_documento']), 'total' => round((float) $f['importe_total'], 2), 'saldo' => round((float) $f['saldo_pendiente'], 2)], array_slice($pendientes, 0, 40)));
        if (empty($in['facturas'])) {
            return ['para_ia' => 'Facturas pendientes de ' . $cliente['nombre'] . ': ' . $lista
                . '. Pregunta al usuario cuáles cobra (y cuánto, si no es todo el saldo) y vuelve a llamar a preparar_cobro con las facturas.', 'resumen' => null];
        }
        try {
            $sel = $this->rules->validarCobros($in['facturas']);
        } catch (\InvalidArgumentException $e) {
            return ['para_ia' => $e->getMessage(), 'resumen' => null];
        }
        $facturas = [];
        foreach ($sel as $s) {
            // El número que dio el usuario puede ser completo o solo el secuencial.
            $hall = array_values(array_filter($pendientes, function ($f) use ($s) {
                $num = preg_replace('/[^0-9]/', '', (string) $f['numero_documento']);
                return $num === $s['numero'] || ltrim(substr($num, -9), '0') === ltrim($s['numero'], '0');
            }));
            if (count($hall) !== 1) {
                return ['para_ia' => ($hall ? 'Hay varias facturas pendientes que terminan en ' . $s['numero'] . '; pide el número completo.'
                    : 'La factura ' . $s['numero'] . ' no está entre las pendientes del cliente.') . ' Pendientes: ' . $lista, 'resumen' => null];
            }
            $f = $hall[0];
            // Clave tipo:id: un saldo inicial y una factura pueden tener el mismo id (tablas distintas).
            $clave = $f['tipo_documento'] . ':' . (int) $f['id'];
            if (isset($facturas[$clave])) {
                return ['para_ia' => 'La factura ' . $f['numero_documento'] . ' está repetida.', 'resumen' => null];
            }
            $saldo = round((float) $f['saldo_pendiente'], 2);
            $monto = $s['monto'] ?? $saldo;
            if ($monto > $saldo + 0.001) {
                return ['para_ia' => 'La factura ' . $f['numero_documento'] . ' tiene saldo $' . self::dinero($saldo) . ': no se puede cobrar $' . self::dinero($monto) . '.', 'resumen' => null];
            }
            $facturas[$clave] = ['id' => (int) $f['id'], 'tipo' => (string) $f['tipo_documento'], 'numero' => (string) $f['numero_documento'],
                'total' => round((float) $f['importe_total'], 2), 'saldo' => $saldo, 'monto' => round((float) $monto, 2)];
        }
        $formas = (new \App\repositories\modulos\FormaPagoRepository())->getFormasFiltradas($idEmpresa, 'INGRESO', true);
        $formas = array_values(array_filter($formas, fn($f) => ($f['tipo'] ?? '') !== 'ANTICIPO'));
        if (!$formas) {
            return ['para_ia' => 'La empresa no tiene formas de cobro configuradas (Formas de Cobros y Pagos). El cobro debe registrarse en el sistema.', 'resumen' => null];
        }
        $forma = self::elegirForma($formas, (string) ($in['forma_cobro'] ?? ''));
        if (!$forma) {
            return ['para_ia' => 'Pregunta al usuario con qué forma de cobro recibió el dinero. Disponibles: '
                . implode(', ', array_column($formas, 'nombre')) . '. Luego vuelve a llamar a preparar_cobro con forma_cobro.', 'resumen' => null];
        }
        // Forma bancaria: como en Ingresos, se indica la operación (y si es cheque, número y fecha de cobro).
        $operacion = null;
        $numCheque = null;
        $fechaCheque = null;
        if (strtoupper((string) ($forma['tipo'] ?? '')) === 'BANCO') {
            $operacion = AsistenteWhatsappRules::operacionBancaria((string) ($in['operacion_bancaria'] ?? ''));
            if ($operacion === null) {
                return ['para_ia' => '«' . $forma['nombre'] . '» es una cuenta bancaria: PREGÚNTALE al usuario si el dinero llegó por '
                    . 'transferencia, depósito o cheque, y vuelve a llamar a preparar_cobro con operacion_bancaria '
                    . '(y, si es cheque, el número del cheque y su fecha de cobro).', 'resumen' => null];
            }
            if ($operacion === 'CHEQUE') {
                $numCheque = mb_substr(trim((string) ($in['numero_cheque'] ?? '')), 0, 50);
                $fechaCheque = AsistenteWhatsappRules::fechaCobroCheque((string) ($in['fecha_cobro_cheque'] ?? ''));
                if ($numCheque === '' || $fechaCheque === null) {
                    return ['para_ia' => 'Para registrar un cobro con cheque, PREGÚNTALE al usuario '
                        . ($numCheque === '' ? 'el número del cheque' : '') . ($numCheque === '' && $fechaCheque === null ? ' y ' : '')
                        . ($fechaCheque === null ? 'la fecha de cobro del cheque (AAAA-MM-DD, «hoy» si es al día; máximo un año adelante)' : '')
                        . ', y vuelve a llamar a preparar_cobro.', 'resumen' => null];
                }
            }
        }
        $punto = $this->repo->puntoEmision((int) ($ctx['config']['id_punto_cobro'] ?? 0), $idEmpresa);
        if (!$punto) {
            return ['para_ia' => 'La serie configurada para los cobros ya no está activa. El administrador debe revisarla en Asistente WhatsApp → General.', 'resumen' => null];
        }
        $total = round(array_sum(array_column($facturas, 'monto')), 2);
        $ref = mb_substr(trim((string) ($in['referencia'] ?? '')), 0, 100);
        $datos = [
            'tipo' => 'cobro', 'id_cliente' => (int) $cliente['id'], 'cliente' => (string) $cliente['nombre'],
            'identificacion' => (string) $cliente['identificacion'], 'id_punto' => (int) $punto['id'],
            'id_establecimiento' => (int) $punto['id_establecimiento'], 'establecimiento' => (string) $punto['establecimiento'],
            'punto' => (string) $punto['punto'], 'facturas' => array_values($facturas), 'total' => $total,
            'id_forma_cobro' => (int) $forma['id'], 'forma_cobro' => (string) $forma['nombre'], 'referencia' => $ref,
            'operacion_bancaria' => $operacion, 'numero_cheque' => $numCheque, 'fecha_cobro' => $fechaCheque,
        ];
        $l = ['*Propuesta de cobro*', 'Cliente: ' . $cliente['nombre'] . ' (' . $cliente['identificacion'] . ')', ''];
        foreach ($datos['facturas'] as $f) {
            $l[] = '• ' . ucfirst(self::nombreTipoCobro($f['tipo'] ?? 'FACTURA')) . ' ' . $f['numero'] . ': $' . self::dinero($f['monto'])
                . ($f['monto'] < $f['saldo'] ? ' (abono; saldo $' . self::dinero($f['saldo']) . ')' : ' (saldo completo)');
        }
        $l[] = '';
        $nombresOp = ['TRANSFERENCIA' => 'Transferencia', 'DEPOSITO' => 'Depósito', 'CHEQUE' => 'Cheque'];
        $l[] = 'Forma de cobro: ' . $forma['nombre'] . ($operacion !== null ? ' — ' . $nombresOp[$operacion] : '')
            . ($ref !== '' ? ' · Ref. ' . $ref : '');
        if ($operacion === 'CHEQUE') {
            $l[] = 'Cheque N.º ' . $numCheque . ' · se cobra el ' . date('d-m-Y', strtotime($fechaCheque));
        }
        $l[] = '*Total cobrado: $' . self::dinero($total) . '*';
        $resumen = implode("\n", $l);

        if (!empty($ctx['prueba'])) {
            return ['para_ia' => self::json(['propuesta' => 'mostrada', 'prueba' => true, 'total' => $total,
                'nota' => 'Es una prueba desde el sistema: la propuesta se muestra pero no se puede confirmar. No repitas el detalle.']),
                'resumen' => $resumen . "\n\n_(Prueba: aquí no se registra. Por WhatsApp se registraría al responder SÍ.)_"];
        }
        $id = $this->repo->crearPropuesta(['id_empresa' => $idEmpresa, 'id_usuario' => (int) $u['id'],
            'id_conversacion' => $ctx['id_conversacion'] ?? null, 'tipo' => 'cobro', 'datos' => $datos,
            'resumen' => $resumen, 'total' => $total, 'minutos' => AsistenteWhatsappRules::MINUTOS_PROPUESTA]);
        $this->repo->reemplazarPropuestas($idEmpresa, (int) $u['id'], $id);
        return ['para_ia' => self::json(['propuesta' => 'creada', 'total' => $total,
            'nota' => 'El sistema le muestra al usuario la propuesta de cobro con la instrucción de responder SÍ o NO, justo después de tu respuesta. No repitas el detalle: di en una frase que la revise. No digas que el cobro ya está registrado.']),
            'resumen' => $resumen . "\n\n" . AsistenteWhatsappRules::opcionesSiNo('registrar el cobro', 'cancelar')];
    }

    /**
     * preparar_cliente: propuesta de cliente nuevo con las mismas reglas del módulo Clientes
     * (ClienteRules). Se crea con ClienteService al confirmar con SÍ.
     * @return array{para_ia:string, resumen:?string}
     */
    public function prepararCliente(array $in, array $ctx): array
    {
        $idEmpresa = (int) $ctx['id_empresa'];
        $u = $ctx['usuario'];
        if (!in_array('cliente', $this->tiposPermitidos($ctx['config'], $idEmpresa, (int) $u['id'], (int) $u['nivel']), true)) {
            return ['para_ia' => 'El usuario no tiene permiso para crear clientes. Dile que lo haga alguien con ese permiso o en el sistema.', 'resumen' => null];
        }
        $limpio = fn(string $k, int $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($in[$k] ?? ''))), 0, $max);
        $nombre = $limpio('nombre', 300);
        $ident = preg_replace('/[\s.\-]/', '', (string) ($in['identificacion'] ?? ''));
        $email = preg_replace('/\s*,\s*/', ',', $limpio('email', 300));
        $telefono = $limpio('telefono', 50);
        $direccion = $limpio('direccion', 300);
        $faltan = array_keys(array_filter(['el nombre o razón social' => $nombre, 'la cédula, RUC o pasaporte' => $ident, 'el correo electrónico' => $email], fn($v) => $v === ''));
        if ($faltan) {
            return ['para_ia' => 'Para crear el cliente falta ' . implode(', ', $faltan) . '. PREGÚNTASELO al usuario (teléfono y dirección son opcionales) y vuelve a llamar a preparar_cliente.', 'resumen' => null];
        }
        $tipoId = self::TIPOS_ID[strtoupper(trim((string) ($in['tipo_identificacion'] ?? '')))]
            ?? (preg_match('/^\d{10}$/', $ident) ? '05' : (preg_match('/^\d{13}$/', $ident) ? '04' : ''));
        if ($tipoId === '') {
            return ['para_ia' => '«' . $ident . '» no es una cédula (10 dígitos) ni un RUC (13). Pregúntale al usuario si es un PASAPORTE '
                . '(y vuelve a llamar con tipo_identificacion PASAPORTE) o cuál es la identificación correcta.', 'resumen' => null];
        }
        $clientes = new \App\repositories\modulos\ClienteRepository();
        if ($existente = $clientes->findByIdentificacion($idEmpresa, $ident)) {
            return ['para_ia' => self::json(['ya_existe' => true, 'id_cliente' => (int) $existente['id'], 'nombre' => $existente['nombre'],
                'identificacion' => $existente['identificacion'],
                'nota' => 'Ese cliente ya está registrado: no se crea otro. Díselo al usuario y usa este id si va a facturarle o cobrarle.']), 'resumen' => null];
        }
        $datos = ['tipo' => 'cliente', 'nombre' => $nombre, 'tipo_id' => $tipoId, 'identificacion' => $ident,
            'email' => $email, 'telefono' => $telefono, 'direccion' => $direccion];
        try {
            (new \App\Rules\modulos\ClienteRules())->validar(self::altaCliente($datos, $idEmpresa, (int) $u['id']));
        } catch (\InvalidArgumentException $e) {
            return ['para_ia' => 'No se puede crear el cliente: ' . $e->getMessage() . ' Pídele al usuario el dato correcto y vuelve a llamar a preparar_cliente.', 'resumen' => null];
        }
        $l = ['*Propuesta de cliente nuevo*', 'Nombre: ' . $nombre, self::NOMBRES_TIPO_ID[$tipoId] . ': ' . $ident, 'Correo: ' . $email];
        if ($telefono !== '') {
            $l[] = 'Teléfono: ' . $telefono;
        }
        if ($direccion !== '') {
            $l[] = 'Dirección: ' . $direccion;
        }
        $resumen = implode("\n", $l);
        if (!empty($ctx['prueba'])) {
            return ['para_ia' => self::json(['propuesta' => 'mostrada', 'prueba' => true,
                'nota' => 'Es una prueba desde el sistema: la propuesta se muestra pero no se puede confirmar. No repitas el detalle.']),
                'resumen' => $resumen . "\n\n_(Prueba: aquí no se crea. Por WhatsApp se crearía al responder SÍ.)_"];
        }
        $id = $this->repo->crearPropuesta(['id_empresa' => $idEmpresa, 'id_usuario' => (int) $u['id'],
            'id_conversacion' => $ctx['id_conversacion'] ?? null, 'tipo' => 'cliente', 'datos' => $datos,
            'resumen' => $resumen, 'total' => 0, 'minutos' => AsistenteWhatsappRules::MINUTOS_PROPUESTA]);
        $this->repo->reemplazarPropuestas($idEmpresa, (int) $u['id'], $id);
        return ['para_ia' => self::json(['propuesta' => 'creada',
            'nota' => 'El sistema le muestra al usuario los datos del cliente con la instrucción de responder SÍ o NO, justo después de tu respuesta. No repitas el detalle: di en una frase que los revise. No digas que el cliente ya está creado.']),
            'resumen' => $resumen . "\n\n" . AsistenteWhatsappRules::opcionesSiNo('crear el cliente', 'cancelar')];
    }

    /** Datos del alta de cliente, como los arma el módulo Clientes (y el QR de registro). */
    private static function altaCliente(array $d, int $idEmpresa, int $idUsuario): array
    {
        return [
            'id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario,
            'nombre' => (string) $d['nombre'], 'tipo_id' => (string) $d['tipo_id'], 'identificacion' => (string) $d['identificacion'],
            'telefono' => ($d['telefono'] ?? '') !== '' ? (string) $d['telefono'] : null,
            'email' => (string) $d['email'],
            'direccion' => ($d['direccion'] ?? '') !== '' ? (string) $d['direccion'] : null,
            'plazo' => 0, 'provincia' => null, 'ciudad' => null, 'status' => 1, 'id_vendedor' => null,
        ];
    }

    /**
     * Documentos pendientes del cliente que se cobran con un Ingreso «Factura de venta»
     * (mismo cálculo de saldo que el módulo Ingresos): facturas y saldos iniciales CxC.
     * Los recibos de venta no entran: en Ingresos se cobran con otro tipo («Recibo de venta»).
     */
    private function facturasPendientes(int $idCliente, int $idEmpresa): array
    {
        $svc = new \App\Services\modulos\IngresoService(new \App\repositories\modulos\IngresoRepository(), new \App\Rules\modulos\IngresoRules(), $this->log);
        return array_values(array_filter($svc->getFacturasPendientes($idCliente, $idEmpresa),
            fn($f) => in_array($f['tipo_documento'] ?? '', self::TIPOS_COBRO, true) && (float) $f['saldo_pendiente'] > 0.004));
    }

    /** Tipos de documento que el cobro por WhatsApp registra en un Ingreso FACTURA_VENTA. */
    private const TIPOS_COBRO = ['FACTURA', 'SALDO_INICIAL'];

    private static function nombreTipoCobro(string $tipo): string
    {
        return $tipo === 'SALDO_INICIAL' ? 'saldo inicial' : 'factura';
    }

    /** Forma de cobro por su nombre (sin tildes ni mayúsculas); con una sola forma, esa. */
    private static function elegirForma(array $formas, string $texto): ?array
    {
        $norm = fn(string $s) => trim(preg_replace('/\s+/u', ' ', strtr(mb_strtolower($s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'])));
        $t = $norm($texto);
        if ($t === '') {
            return count($formas) === 1 ? $formas[0] : null;
        }
        foreach ($formas as $f) {
            if ($norm((string) $f['nombre']) === $t) {
                return $f;
            }
        }
        $parecidas = array_values(array_filter($formas, fn($f) => str_contains($norm((string) $f['nombre']), $t) || str_contains($t, $norm((string) $f['nombre']))));
        return count($parecidas) === 1 ? $parecidas[0] : null;
    }

    // ── Confirmación («SÍ» / «NO», sin IA) ──────────────────────────────────

    /** ¿Hay una propuesta pendiente (aunque vencida) del usuario? */
    /**
     * Documentos (factura, proforma) en los que el usuario puede crear un servicio nuevo al
     * vuelo: el establecimiento de su serie tiene «Permitir ingreso de registros libremente».
     */
    public function tiposConServicioNuevo(array $config, int $idEmpresa, int $idUsuario, int $nivel): array
    {
        $out = [];
        foreach (array_intersect(['factura', 'proforma'], $this->tiposPermitidos($config, $idEmpresa, $idUsuario, $nivel)) as $tipo) {
            if ($this->servicioLibrePunto($config, $tipo, $idEmpresa) !== null) {
                $out[] = $tipo;
            }
        }
        return array_values($out);
    }

    /** null si la serie del documento no admite ítems libres; si los admite, su tarifa de IVA por defecto. */
    private function servicioLibrePunto(array $config, string $tipo, int $idEmpresa): ?array
    {
        $punto = $this->repo->puntoEmision((int) ($config["id_punto_{$tipo}"] ?? 0), $idEmpresa);
        if (!$punto) {
            return null;
        }
        $cfg = ConfigEstablecimiento::empresa($idEmpresa, (int) $punto['id_establecimiento'], (int) $punto['id']);
        if (!Booleano::es($cfg['facturacion_libre'] ?? false)) {
            return null;
        }
        return $this->repo->tarifaIvaLibre(!empty($cfg['id_tarifa_iva_defecto_libre']) ? (int) $cfg['id_tarifa_iva_defecto_libre'] : null)
            ?? ['id' => null, 'porcentaje_iva' => 0, 'codigo' => '0'];
    }

    public function hayPendiente(int $idEmpresa, int $idUsuario): bool
    {
        return $this->disponible() && $this->repo->propuestaPendiente($idEmpresa, $idUsuario) !== null;
    }

    /**
     * ¿La propuesta pendiente acepta «1»/«2»? Solo mientras sea lo último que se le mostró al
     * usuario: si después escribió otra cosa, un número responde a las opciones de Char, no a ella.
     */
    public function pendienteAceptaNumeros(int $idEmpresa, int $idUsuario): bool
    {
        if (!$this->disponible()) {
            return false;
        }
        $p = $this->repo->propuestaPendiente($idEmpresa, $idUsuario);
        $datos = $p ? json_decode((string) $p['datos'], true) : null;
        return is_array($datos) && empty($datos['sin_numeros']);
    }

    /** Llegó otro mensaje con la propuesta pendiente: desde ahora solo se confirma con SÍ/NO escrito. */
    public function propuestaSinNumeros(int $idEmpresa, int $idUsuario): void
    {
        if ($this->disponible()) {
            $this->repo->marcarPropuestaSinNumeros($idEmpresa, $idUsuario);
        }
    }

    public function cancelar(int $idEmpresa, int $idUsuario): string
    {
        $p = $this->repo->propuestaPendiente($idEmpresa, $idUsuario);
        if (!$p) {
            return 'No tienes nada pendiente de confirmar.';
        }
        $this->repo->actualizarPropuesta((int) $p['id'], ['estado' => 'cancelada'], $idUsuario);
        if ($p['tipo'] === 'enviar_sri') {
            return 'Listo, la factura *' . $p['numero'] . '* quedó en *borrador* y no se envió al SRI. Puedes enviarla desde Facturas de Venta.';
        }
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
            if ($p['tipo'] === 'enviar_sri') {
                return $nada('Pasaron más de ' . AsistenteWhatsappRules::MINUTOS_PROPUESTA . ' min: la factura *' . $p['numero'] . '* sigue en *borrador*. Envíala al SRI desde Facturas de Venta.');
            }
            return $nada('Esa propuesta venció (' . AsistenteWhatsappRules::MINUTOS_PROPUESTA . ' min). Pídemela de nuevo y la vuelvo a armar con los precios de ahora.');
        }
        $datos = json_decode((string) $p['datos'], true) ?: [];
        $tipoDoc = match ($p['tipo']) {
            'correo' => (string) ($datos['tipo_doc'] ?? ''),
            'enviar_sri' => 'factura',
            default => (string) $p['tipo'],
        };
        // Se vuelve a comprobar todo: la configuración o los permisos pudieron cambiar.
        if (!in_array($tipoDoc, $this->tiposPermitidos($ctx['config'], $idEmpresa, $idUsuario, (int) $u['nivel']), true)) {
            $this->repo->actualizarPropuesta((int) $p['id'], ['estado' => 'fallida', 'mensaje' => 'Sin permiso o documento deshabilitado'], $idUsuario);
            return $nada('Ya no puedes emitir este documento por WhatsApp (cambió la configuración o tus permisos).');
        }
        if (!in_array($p['tipo'], ['correo', 'enviar_sri', 'cliente'], true) && $this->repo->documentosHoy($idUsuario) >= AsistenteWhatsappRules::MAX_DOCUMENTOS_DIA) {
            return $nada('Llegaste al máximo de ' . AsistenteWhatsappRules::MAX_DOCUMENTOS_DIA . ' documentos por día desde WhatsApp. Puedes seguir en el sistema.');
        }
        $p = $this->repo->tomarPropuesta((int) $p['id'], $idEmpresa, $idUsuario);
        if (!$p) {
            return $nada('Esa propuesta ya se procesó.');
        }
        $idProp = (int) $p['id'];
        // Enviar al SRI no cobra: ya se cobró al crear la factura.
        $costo = match ($p['tipo']) {
            'correo', 'cliente' => AsistenteCreditosService::CONSULTA,
            'enviar_sri' => 0,
            default => AsistenteCreditosService::DOCUMENTO,
        };
        $idAccion = $this->repo->registrarAccion(['id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario,
            'id_conversacion' => $ctx['id_conversacion'] ?? null, 'modo' => (string) $ctx['modo'],
            'herramientas' => match ($p['tipo']) { 'correo' => 'enviar_correo', 'enviar_sri' => 'enviar_sri', default => 'emitir_' . $p['tipo'] },
            'resultado' => 'en_curso']);
        $this->repo->actualizarPropuesta($idProp, ['id_accion' => $idAccion], $idUsuario);
        if (!$this->creditos->reservar($idEmpresa, $costo, $idAccion)) {
            $this->repo->actualizarPropuesta($idProp, ['estado' => 'fallida', 'mensaje' => 'Sin créditos'], $idUsuario);
            $this->repo->actualizarAccion($idAccion, ['resultado' => 'sin_creditos']);
            return ['texto' => 'No hay créditos suficientes: ' . ($p['tipo'] === 'correo' ? 'enviar un documento' : 'emitir un documento')
                . " cuesta {$costo} créditos. No se emitió nada.", 'adjuntos' => [], 'creditos' => 0, 'id_accion' => $idAccion];
        }

        try {
            $res = match ($p['tipo']) {
                'correo' => $this->ejecutarCorreo($datos, $ctx),
                'enviar_sri' => ContextoUsuario::como($idUsuario, $idEmpresa, (int) $u['nivel'],
                    fn() => $this->enviarFacturaSri($datos, $idEmpresa, $idUsuario)),
                default => ContextoUsuario::como($idUsuario, $idEmpresa, (int) $u['nivel'],
                    fn() => ($this->emisor)((string) $p['tipo'], $datos, $ctx, 'wa-prop-' . $idProp)),
            };
        } catch (\Throwable $e) {
            $this->creditos->devolver($idAccion);
            $msg = $this->mensajeUsuario($e);
            $this->repo->actualizarPropuesta($idProp, ['estado' => 'fallida', 'mensaje' => $msg], $idUsuario);
            $this->repo->actualizarAccion($idAccion, ['resultado' => 'error', 'detalle' => mb_substr($msg, 0, 500)]);
            if (!($e instanceof \InvalidArgumentException) && !($e instanceof \RuntimeException && !($e instanceof \PDOException))) {
                \App\Services\ErrorLogService::registrar($e, ['ruta' => static::class, 'accion' => 'confirmar_' . $p['tipo']]);
            }
            if ($p['tipo'] === 'enviar_sri') {
                return ['texto' => "No se pudo enviar la factura *{$p['numero']}* al SRI: {$msg}\n\nSigue en borrador; revísala en Facturas de Venta.",
                    'adjuntos' => [], 'creditos' => 0, 'id_accion' => $idAccion];
            }
            return ['texto' => "No se pudo " . match ($p['tipo']) { 'correo' => 'enviar', 'cliente' => 'crear el cliente', default => 'emitir' } . ": {$msg}\n\nNo se cobró. Puedes corregirlo y pedírmelo de nuevo, o hacerlo en el sistema.",
                'adjuntos' => [], 'creditos' => 0, 'id_accion' => $idAccion];
        }

        $this->repo->actualizarPropuesta($idProp, ['estado' => 'emitida', 'id_documento' => $res['id'], 'numero' => $res['numero']], $idUsuario);
        $this->repo->actualizarAccion($idAccion, ['resultado' => 'respondido', 'creditos' => $costo]);
        $this->log->registrar($idUsuario, $idEmpresa,
            match ($p['tipo']) { 'correo' => 'ENVIAR_CORREO_WHATSAPP', 'enviar_sri' => 'ENVIAR_SRI_WHATSAPP', default => 'EMITIR_DOCUMENTO_WHATSAPP' },
            'asistente_propuestas', $idProp, null,
            ['tipo' => $p['tipo'], 'id_documento' => $res['id'], 'numero' => $res['numero'], 'total' => $p['total'], 'origen' => 'asistente_whatsapp']);

        if ($p['tipo'] === 'cliente') {
            return ['texto' => '✅ Cliente *' . $datos['nombre'] . '* (' . $datos['identificacion'] . ') creado. Ya puedes facturarle o cobrarle.',
                'adjuntos' => [], 'creditos' => $costo, 'id_accion' => $idAccion];
        }
        if ($p['tipo'] === 'correo') {
            return ['texto' => '✅ Envié ' . $datos['tipo_doc'] . ' ' . $datos['numero'] . ' a ' . $datos['correo'] . '.',
                'adjuntos' => [], 'creditos' => $costo, 'id_accion' => $idAccion];
        }

        // Factura recién creada: queda en borrador y se pregunta si se envía al SRI (otro SÍ).
        if ($p['tipo'] === 'factura' && $res['estado'] === 'borrador') {
            $texto = '✅ Factura *' . $res['numero'] . '* guardada en *borrador* para ' . $datos['cliente'] . ' por $' . self::dinero((float) $p['total']) . '.';
            if (!empty($datos['solo_borrador'])) {
                return ['texto' => $texto . ($res['aviso'] !== '' ? "\n\n" . $res['aviso'] : ''), 'adjuntos' => [], 'creditos' => $costo, 'id_accion' => $idAccion];
            }
            $idSri = $this->repo->crearPropuesta(['id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario,
                'id_conversacion' => $ctx['id_conversacion'] ?? null, 'tipo' => 'enviar_sri',
                'datos' => ['id_documento' => (int) $res['id'], 'numero' => $res['numero'], 'cliente' => $datos['cliente'], 'total' => $p['total']],
                'resumen' => 'Enviar al SRI la factura ' . $res['numero'], 'total' => $p['total'], 'minutos' => AsistenteWhatsappRules::MINUTOS_PROPUESTA]);
            $this->repo->actualizarPropuesta($idSri, ['id_documento' => (int) $res['id'], 'numero' => $res['numero']], $idUsuario);
            $this->repo->reemplazarPropuestas($idEmpresa, $idUsuario, $idSri);
            return ['texto' => $texto . "\n\n¿La envío al *SRI* para autorizarla?\n" . AsistenteWhatsappRules::opcionesSiNo('enviarla al SRI', 'dejarla en borrador'),
                'adjuntos' => [], 'creditos' => $costo, 'id_accion' => $idAccion];
        }

        // Enviada al SRI: se avisa el resultado y, si quedó autorizada, va el PDF.
        if ($p['tipo'] === 'enviar_sri') {
            $autorizada = $res['estado'] === 'autorizado';
            $texto = ($autorizada ? '✅ Factura *' . $res['numero'] . '* *autorizada* por el SRI.' : '⚠ Factura *' . $res['numero'] . '*: ')
                . ($res['aviso'] !== '' ? ($autorizada ? ' ' : '') . $res['aviso'] : '');
            $adjuntos = [];
            if ($autorizada) {
                $pdf = $this->pdf('factura', (int) $res['id'], $u, $idEmpresa);
                if ($pdf['ok']) {
                    $adjuntos[] = ['ruta' => $pdf['ruta'], 'nombre' => 'Factura_' . $res['numero'] . '.pdf',
                        'mime' => 'application/pdf', 'titulo' => 'Factura ' . $res['numero'], 'reporte' => false];
                } else {
                    $texto .= "\n\nNo pude generar el PDF; descárgalo desde el sistema.";
                }
            }
            return ['texto' => $texto, 'adjuntos' => $adjuntos, 'creditos' => 0, 'id_accion' => $idAccion];
        }

        // PDF del documento para el usuario (lo puede reenviar a su cliente).
        $adjuntos = [];
        $nombreDoc = $p['tipo'] === 'cobro' ? 'Ingreso' : ucfirst((string) $p['tipo']);
        $pdf = $this->pdf((string) $p['tipo'], (int) $res['id'], $u, $idEmpresa);
        if ($pdf['ok']) {
            $adjuntos[] = ['ruta' => $pdf['ruta'], 'nombre' => $nombreDoc . '_' . $res['numero'] . '.pdf',
                'mime' => 'application/pdf', 'titulo' => $nombreDoc . ' ' . $res['numero'], 'reporte' => false];
        }
        $texto = $p['tipo'] === 'cobro'
            ? '✅ Cobro registrado: Ingreso *' . $res['numero'] . '* de ' . $datos['cliente'] . ' por $' . self::dinero((float) $p['total'])
                . ' (' . implode(', ', array_column($datos['facturas'] ?? [], 'numero')) . ').'
            : '✅ ' . ucfirst((string) $p['tipo']) . ' *' . $res['numero'] . '* ' . ($p['tipo'] === 'factura' ? 'emitida' : 'creada')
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
        if ($tipo === 'cobro') {
            return $this->emitirCobro($datos, $idEmpresa, $idUsuario);
        }
        if ($tipo === 'cliente') {
            // Mismo Service del módulo Clientes: reglas, identificación repetida, transacción y auditoría.
            $svc = new \App\Services\modulos\ClienteService(new \App\repositories\modulos\ClienteRepository(),
                new \App\Rules\modulos\ClienteRules(), new LogSistemaService());
            $id = $svc->crear(self::altaCliente($datos, $idEmpresa, $idUsuario));
            return ['id' => $id, 'numero' => (string) $datos['identificacion'], 'estado' => 'activo', 'aviso' => ''];
        }
        $config = ConfigEstablecimiento::empresa($idEmpresa, (int) $datos['id_establecimiento'], (int) $datos['id_punto']);
        $hoy = date('Y-m-d');
        $obs = trim((string) ($datos['observaciones'] ?? ''));
        $obs = 'Creado por WhatsApp' . ($obs !== '' ? ' — ' . $obs : '');

        if ($tipo === 'pedido') {
            if (array_filter($datos['lineas'], fn($l) => empty($l['id_producto']))) {
                throw new \InvalidArgumentException('Los pedidos solo admiten productos del catálogo.');
            }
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
            'id_producto' => $l['id_producto'], 'es_libre' => empty($l['id_producto']) ? '1' : '0', 'nombre' => $l['nombre'], 'descripcion' => $l['nombre'],
            'codigo_porcentaje' => $l['codigo_porcentaje'],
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

        // Factura: se guarda en BORRADOR. El envío al SRI se hace aparte, con un segundo «SÍ» (enviarFacturaSri).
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
        return ['id' => $id, 'numero' => $numero, 'estado' => 'borrador',
            'aviso' => !empty($datos['solo_borrador'])
                ? 'Supera el monto máximo para WhatsApp: quedó en *borrador* para que la revisen y envíen al SRI desde el sistema.' : ''];
    }

    /**
     * Registra el cobro como un Ingreso (tipo FACTURA_VENTA) con IngresoService, igual que el
     * módulo Ingresos: el secuencial se reserva dentro de la misma transacción que el INSERT y
     * el saldo de cada factura se revalida bajo candado al guardar (CLAUDE.md §8).
     * @return array{id:int, numero:string, estado:string, aviso:string}
     */
    private function emitirCobro(array $datos, int $idEmpresa, int $idUsuario): array
    {
        // Saldos de ahora (la propuesta pudo armarse hace unos minutos).
        $pend = [];
        foreach ($this->facturasPendientes((int) $datos['id_cliente'], $idEmpresa) as $f) {
            $pend[$f['tipo_documento'] . ':' . (int) $f['id']] = round((float) $f['saldo_pendiente'], 2);
        }
        $detalles = [];
        foreach ($datos['facturas'] ?? [] as $f) {
            // Propuestas armadas antes de este cambio no traen 'tipo': eran solo facturas.
            $tipo = in_array($f['tipo'] ?? 'FACTURA', self::TIPOS_COBRO, true) ? ($f['tipo'] ?? 'FACTURA') : 'FACTURA';
            $saldo = $pend[$tipo . ':' . (int) $f['id']] ?? null;
            if ($saldo === null) {
                throw new \InvalidArgumentException('la factura ' . $f['numero'] . ' ya no tiene saldo pendiente.');
            }
            if ((float) $f['monto'] > $saldo + 0.001) {
                throw new \InvalidArgumentException('la factura ' . $f['numero'] . ' ahora tiene saldo $' . self::dinero($saldo) . ', menor que lo que se iba a cobrar.');
            }
            $detalles[] = ['tipo_documento' => $tipo, 'id_referencia_documento' => (int) $f['id'], 'numero_documento' => (string) $f['numero'],
                'descripcion' => 'Cobro ' . self::nombreTipoCobro($tipo) . ' ' . $f['numero'], 'monto_documento' => (float) $f['total'], 'saldo_anterior' => $saldo,
                'monto_cobrado' => (float) $f['monto'], 'saldo_actual' => round($saldo - (float) $f['monto'], 2)];
        }
        if (!$detalles) {
            throw new \InvalidArgumentException('no hay facturas que cobrar.');
        }
        $total = round(array_sum(array_column($detalles, 'monto_cobrado')), 2);
        $hoy = date('Y-m-d');
        $ref = trim((string) ($datos['referencia'] ?? ''));
        $ing = new \App\Services\modulos\IngresoService(new \App\repositories\modulos\IngresoRepository(), new \App\Rules\modulos\IngresoRules(), $this->log);

        $db = \App\core\Database::getConnection();
        $propia = !$db->inTransaction();
        if ($propia) {
            $db->beginTransaction();
        }
        try {
            $sec = (new \App\Services\SecuencialService())->obtenerSiguienteSecuencial((int) $datos['id_punto'], 'Ingresos', $hoy);
            $numero = $datos['establecimiento'] . '-' . $datos['punto'] . '-' . $sec['formateado'];
            $payload = [
                'id_empresa' => $idEmpresa, 'id_usuario' => $idUsuario,
                'id_establecimiento' => (int) $datos['id_establecimiento'], 'id_punto_emision' => (int) $datos['id_punto'],
                'id_cliente' => (int) $datos['id_cliente'], 'fecha_emision' => $hoy,
                'establecimiento' => (string) $datos['establecimiento'], 'punto_emision' => (string) $datos['punto'],
                'secuencial' => $sec['formateado'], 'numero_ingreso' => $numero, 'tipo_ingreso' => 'FACTURA_VENTA',
                'monto_total' => $total, 'observaciones' => 'Cobro registrado por WhatsApp' . ($ref !== '' ? ' — Ref. ' . $ref : ''),
                'recibo_de' => (string) $datos['cliente'], 'id_recibo_cliente' => (int) $datos['id_cliente'],
                'detalles' => $detalles,
                'pagos' => [['id_forma_cobro' => (int) $datos['id_forma_cobro'], 'monto' => $total,
                    'referencia' => $ref !== '' ? $ref : null,
                    'tipo_operacion_bancaria' => ($datos['operacion_bancaria'] ?? null) ?: null,
                    'numero_cheque' => ($datos['numero_cheque'] ?? null) ?: null,
                    'fecha_cobro' => ($datos['fecha_cobro'] ?? null) ?: null]],
            ];
            $id = $ing->crear($payload);
            if ($propia) {
                $db->commit();
            }
        } catch (\Throwable $e) {
            if ($propia && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
        if ($propia) {
            // Asiento y recálculos fuera de la transacción, como en el módulo (IngresosController).
            $ing->tareasPostCommit($id, $payload);
        }
        return ['id' => $id, 'numero' => $numero, 'estado' => 'registrado', 'aviso' => ''];
    }

    /**
     * Envía al SRI una factura que el usuario creó por WhatsApp (segundo «SÍ»), ya dentro de
     * ContextoUsuario. Solo si sigue en borrador: si alguien ya la envió o la anuló desde el
     * sistema, no se vuelve a enviar.
     * @return array{id:int, numero:string, estado:string, aviso:string}
     */
    public function enviarFacturaSri(array $datos, int $idEmpresa, int $idUsuario): array
    {
        $id = (int) ($datos['id_documento'] ?? 0);
        $numero = (string) ($datos['numero'] ?? '');
        $repoF = new \App\repositories\modulos\FacturaVentaRepository();
        $f = $repoF->getPorId($id);
        if (!$f || (int) ($f['id_empresa'] ?? 0) !== $idEmpresa || !empty($f['eliminado']) && $f['eliminado'] !== 'f') {
            throw new \InvalidArgumentException('la factura ya no existe.');
        }
        $estadoActual = strtolower((string) ($f['estado'] ?? ''));
        if ($estadoActual === 'autorizado') {
            return ['id' => $id, 'numero' => $numero, 'estado' => 'autorizado', 'aviso' => 'Ya estaba autorizada (la enviaron desde el sistema).'];
        }
        if ($estadoActual !== 'borrador') {
            throw new \InvalidArgumentException("la factura está en estado «{$estadoActual}» y no se puede enviar desde aquí.");
        }
        try {
            $sri = ($this->enviarSri)($id, $idEmpresa, $idUsuario);
        } catch (\Throwable $e) {
            $sri = ['ok' => false, 'estado' => 'error', 'mensaje' => $e->getMessage()];
        }
        $estado = (string) ($sri['estado'] ?? '');
        if (!empty($sri['ok']) && $estado === 'autorizado') {
            return ['id' => $id, 'numero' => $numero, 'estado' => 'autorizado',
                'aviso' => ($sri['estado_correo'] ?? '') === 'enviado' ? 'El cliente la recibió por correo.' : ''];
        }
        return ['id' => $id, 'numero' => $numero, 'estado' => $estado !== '' ? $estado : 'borrador',
            'aviso' => 'el SRI aún no la autoriza: ' . mb_substr(trim((string) ($sri['mensaje'] ?? 'sin respuesta')), 0, 300)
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
            'cobro'    => [\App\controllers\modulos\IngresosController::class, 'pdf'],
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
                . ($x['pct_iva'] > 0 ? '' : ' (IVA 0%)') . (!empty($x['servicio_nuevo']) ? ' 🆕' : '');
        }
        $nuevos = array_column(array_filter($d['lineas'], fn($x) => !empty($x['servicio_nuevo'])), 'nombre');
        if ($nuevos) {
            $l[] = '';
            $l[] = '🆕 Servicio nuevo: al confirmar se crea en el catálogo *' . implode('*, *', $nuevos) . '* (IVA '
                . self::cantidad((float) array_values(array_filter($d['lineas'], fn($x) => !empty($x['servicio_nuevo'])))[0]['pct_iva']) . '%).';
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
                $l[] = 'Se guardará en borrador; luego te pregunto si la envío al SRI.';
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
