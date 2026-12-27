<?php

declare(strict_types=1);

namespace App\Services\modulos;

use App\Helpers\Permisos;
use App\models\Empresa;
use App\repositories\modulos\MisFinanzasEnlacesRepository;
use App\repositories\modulos\MisFinanzasRepository;
use App\Rules\modulos\MisFinanzasRules;
use App\Services\EnvioDocumentosSRIService;
use App\Services\LogSistemaService;
use App\Services\PortalComprobantesService;

/**
 * Mis Finanzas: qué ventas, compras y roles de pago toma cada usuario.
 *
 * - Se enlaza, no se copia: el valor se lee del documento cada vez, con los permisos de ESE momento.
 *   Si el usuario pierde el acceso a la empresa o al módulo, sus documentos dejan de sumar.
 * - Rol de pagos: la cédula solo SUGIERE (cada quien la escribe al registrarse y nadie la comprueba).
 *   Para enlazar hace falta el código enviado al correo de la ficha o la aprobación de la empresa.
 */
class MisFinanzasEnlacesService
{
    private const RUTAS = [
        'ventas'  => ['FACTURA' => 'modulos/factura-venta', 'RECIBO' => 'modulos/recibo-venta'],
        'compras' => ['COMPRA' => 'modulos/compras', 'LIQUIDACION' => 'modulos/liquidacion-compra'],
    ];
    private const MINUTOS_CODIGO = 10;
    private const MAX_INTENTOS   = 5;
    private const MAX_ENVIOS     = 3;

    /** @var array<int, array<int, array>> fuentes por usuario, para no resolver permisos dos veces por petición */
    private array $fuentes = [];

    public function __construct(
        private MisFinanzasEnlacesRepository $repo,
        private MisFinanzasRepository $repoMf,
        private MisFinanzasRules $rules,
        private LogSistemaService $log,
        private string $hoy
    ) {
    }

    public static function crear(?string $hoy = null): self
    {
        return new self(new MisFinanzasEnlacesRepository(), new MisFinanzasRepository(), new MisFinanzasRules(), new LogSistemaService(), $hoy ?? date('Y-m-d'));
    }

    public function disponible(): bool
    {
        return $this->repo->disponible();
    }

    /** $fn devuelve [accion, tabla, id]. La auditoría no lleva datos del documento ni del empleado. */
    private function escribir(int $idUsuario, callable $fn, ?int $idEmpresaLog = null): int
    {
        $this->repo->beginTransaction();
        try {
            $this->repoMf->bloquear($idUsuario);
            [$accion, $tabla, $id] = $fn();
            if ($accion !== null) {
                $this->log->registrar($idUsuario, $idEmpresaLog, $accion, $tabla, $id);
            }
            $this->repo->commit();
            unset($this->fuentes[$idUsuario]);
            \App\Services\ContadoresNavbarService::invalidarMisFinanzas($idUsuario);
            return (int) $id;
        } catch (\Throwable $e) {
            $this->repo->rollBack();
            throw $e;
        }
    }

    // ─── Fuentes ───────────────────────────────────────────────────────────

    /** @return array<int, array> empresas activas del usuario, por id */
    private function empresas(int $idUsuario, int $nivel): array
    {
        $m = new Empresa();
        return array_column($nivel >= 3 ? $m->getTodasActivas() : $m->getEmpresasAsignadas($idUsuario), null, 'id_empresa');
    }

    /** @return array<string,bool> documento => ¿solo los propios? Sin permiso de ver, no aparece. */
    private function documentosPermitidos(string $tipo, int $idEmpresa, int $idUsuario, int $nivel): array
    {
        $out = [];
        foreach (self::RUTAS[$tipo] as $doc => $ruta) {
            $p = Permisos::porRutaEnEmpresa($ruta, $idEmpresa, $idUsuario, $nivel);
            if ($p['ver']) {
                $out[$doc] = empty($p['todo']);
            }
        }
        return $out;
    }

    /** Enlaces vigentes que el usuario todavía puede leer. */
    public function fuentes(int $idUsuario): array
    {
        if (isset($this->fuentes[$idUsuario])) {
            return $this->fuentes[$idUsuario];
        }
        $out = [];
        $enlaces = $this->disponible() ? $this->repo->enlaces($idUsuario) : [];
        if ($enlaces) {
            $nivel = $this->repo->nivel($idUsuario);
            $empresas = $this->empresas($idUsuario, $nivel);
            $conIva = (bool) $this->repo->conIva($idUsuario);
            foreach ($enlaces as $e) {
                $e['con_iva'] = $conIva;
                if ($e['tipo'] === 'rol') {
                    $out[] = $e + ['docs' => []];
                } elseif (isset($empresas[$e['id_empresa']]) && ($docs = $this->documentosPermitidos($e['tipo'], (int) $e['id_empresa'], $idUsuario, $nivel))) {
                    $out[] = $e + ['docs' => $docs];
                }
            }
        }
        return $this->fuentes[$idUsuario] = $out;
    }

    /** @return array<string,int> código => id de las categorías generales */
    private function categorias(int $idUsuario): array
    {
        return array_column(array_filter($this->repoMf->categorias($idUsuario), static fn (array $c): bool => (string) $c['codigo'] !== ''), 'id', 'codigo');
    }

    public function sqlMovimientos(int $idUsuario): string
    {
        $f = $this->fuentes($idUsuario);
        return $f ? $this->repo->sqlMovimientos($f, $idUsuario, $this->categorias($idUsuario)) : '';
    }

    /** @return array{ventas:list<array>, compras:list<array>} con saldo */
    public function pendientes(int $idUsuario): array
    {
        $out = ['ventas' => [], 'compras' => []];
        foreach ($this->fuentes($idUsuario) as $f) {
            if ($f['tipo'] !== 'rol') {
                array_push($out[$f['tipo']], ...$this->repo->pendientes($f, $idUsuario, $this->categorias($idUsuario)));
            }
        }
        return $out;
    }

    /** Días de compra de cada cliente en las ventas enlazadas. */
    public function clientes(int $idUsuario): array
    {
        $out = [];
        foreach ($this->fuentes($idUsuario) as $f) {
            if ($f['tipo'] === 'ventas' && isset($f['docs']['FACTURA'])) {
                foreach ($this->repo->comprasPorCliente($f, $idUsuario, $this->hoy) as $r) {
                    $k = $f['id_empresa'] . '|' . $r['ident'];
                    $out[$k]['nombre'] = $r['nombre'];
                    $out[$k]['fechas'][] = $r['fecha'];
                    $out[$k]['ventas'][] = (float) $r['venta'];
                }
            }
        }
        return array_values($out);
    }

    /** ¿Ve sus ventas y compras con IVA? null = todavía no se puede elegir. */
    public function conIva(int $idUsuario): ?bool
    {
        return $this->repo->conIva($idUsuario);
    }

    /** Solo cambia cómo se calculan los valores: los documentos no se tocan. */
    public function guardarConIva(int $idUsuario, bool $conIva): void
    {
        if (!$this->repo->conOpcionIva()) {
            throw new \InvalidArgumentException('Esta opción todavía no está disponible.');
        }
        $this->escribir($idUsuario, fn (): array => ['ACTUALIZAR', 'mf_perfil', $this->repoMf->guardarConIva($idUsuario, $conIva)]);
    }

    // ─── Pantalla «Enlaces» ────────────────────────────────────────────────

    public function configuracion(int $idUsuario): array
    {
        $nivel = $this->repo->nivel($idUsuario);
        $act = [];
        foreach ($this->fuentes($idUsuario) as $f) {
            $act[$f['tipo'] . $f['id_empresa'] . ($f['tipo'] === 'rol' ? '-' . $f['id_empleado'] : '')] = $f;
        }
        $empresas = [];
        foreach ($this->empresas($idUsuario, $nivel) as $id => $e) {
            $fila = ['id_empresa' => (int) $id, 'empresa' => $e['nombre_comercial'] ?: $e['nombre'], 'ruc' => $e['ruc'],
                // Tercer dígito del RUC: 9 = sociedad privada, 6 = pública. Sus ventas no son del usuario.
                'sociedad' => in_array(substr((string) $e['ruc'], 2, 1), ['6', '9'], true)];
            foreach (['ventas', 'compras'] as $t) {
                $a = $act[$t . $id] ?? null;
                // Con nivel 3 hay cientos de empresas: los permisos se resuelven solo si hacen falta.
                $fila[$t] = $nivel >= 3 || $a || $this->documentosPermitidos($t, (int) $id, $idUsuario, $nivel)
                    ? ['modo' => $a['modo'] ?? 'no', 'desde' => $a['desde'] ?? substr($this->hoy, 0, 7) . '-01', 'alcance' => $a['alcance'] ?? 'personal'] : null;
            }
            if ($fila['ventas'] || $fila['compras']) {
                $empresas[] = $fila;
            }
        }
        usort($empresas, static fn (array $a, array $b): int => [($b['ventas']['modo'] ?? 'no') . ($b['compras']['modo'] ?? 'no') !== 'nono', $a['empresa']] <=> [($a['ventas']['modo'] ?? 'no') . ($a['compras']['modo'] ?? 'no') !== 'nono', $b['empresa']]);

        $rol = [];
        foreach ($this->repo->empleadosDelUsuario($idUsuario) as $t) {
            $correo = $this->correoDeFicha($t);
            $f = $act['rol' . $t['id_empresa'] . '-' . $t['id_empleado']] ?? null;
            $rol[(int) $t['id_empleado']] = ['id_empleado' => (int) $t['id_empleado'], 'empresa' => $t['empresa'], 'estado' => $f ? 'aprobado' : ($t['estado'] === 'codigo' ? null : $t['estado']),
                'correo' => $correo !== null ? PortalComprobantesService::enmascararCorreo($correo) : null, 'desde' => $f['desde'] ?? null];
        }
        // Enlazado y ya no activo en la empresa: se sigue mostrando para poder quitarlo.
        foreach ($act as $f) {
            if ($f['tipo'] === 'rol') {
                $id = (int) $f['id_empleado'];
                $rol[$id] ??= ['id_empleado' => $id, 'empresa' => $f['empresa'], 'estado' => 'aprobado', 'correo' => null, 'desde' => $f['desde']];
                $rol[$id]['prestamo'] = $this->repo->prestamosEmpresa((int) $f['id_empresa'], $id, substr($this->hoy, 0, 7));
            }
        }
        return ['empresas' => $empresas, 'rol' => array_values($rol)];
    }

    private function desde(mixed $v): string
    {
        $f = $this->rules->fecha($v);
        if ($f > $this->hoy || $f < date('Y-m-d', strtotime($this->hoy . ' -12 months'))) {
            throw new \InvalidArgumentException('Elija una fecha de los últimos 12 meses.');
        }
        return $f;
    }

    public function guardarEnlace(int $idUsuario, array $d): void
    {
        $tipo = $this->rules->opcion($d['tipo'] ?? '', self::RUTAS, 'Indique si son ventas o compras.');
        $modo = $this->rules->opcion($d['modo'] ?? '', ['no' => 1, 'auto' => 1, 'elegir' => 1], 'Elija cómo enlazar.');
        $emp  = (int) ($d['id_empresa'] ?? 0);
        $datos = null;
        if ($modo !== 'no') {
            $nivel = $this->repo->nivel($idUsuario);
            if (!isset($this->empresas($idUsuario, $nivel)[$emp]) || !$this->documentosPermitidos($tipo, $emp, $idUsuario, $nivel)) {
                throw new \InvalidArgumentException('No tiene acceso a esos documentos.');
            }
            $datos = ['modo' => $modo, 'desde' => $this->desde($d['desde'] ?? ''),
                'alcance' => $tipo === 'compras' && ($d['alcance'] ?? '') !== 'todas' ? 'personal' : 'todas'];
        }
        $this->escribir($idUsuario, function () use ($idUsuario, $emp, $tipo, $datos): array {
            $id = $this->repo->guardarEnlace($idUsuario, $emp, $tipo, null, $datos);
            return [$id === null ? null : ($datos === null ? 'ELIMINAR' : 'ACTUALIZAR'), 'mf_enlaces', (int) $id];
        });
    }

    private function fuente(int $idUsuario, string $tipo, int $idEmpresa): array
    {
        foreach ($this->fuentes($idUsuario) as $f) {
            if ($f['tipo'] === $tipo && $f['tipo'] !== 'rol' && (int) $f['id_empresa'] === $idEmpresa) {
                return $f;
            }
        }
        throw new \InvalidArgumentException('Primero enlace esos documentos.');
    }

    private static function mes(string $v): string
    {
        if (!preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $v)) {
            throw new \InvalidArgumentException('Elija un mes de la lista.');
        }
        return $v;
    }

    /** @param string $mes AAAA-MM o '' = todos */
    public function documentos(int $idUsuario, string $tipo, int $idEmpresa, string $buscar, string $mes = ''): array
    {
        return $this->repo->documentos($this->fuente($idUsuario, $tipo, $idEmpresa), $idUsuario, $this->categorias($idUsuario), $buscar, null, null, $mes === '' ? '' : self::mes($mes));
    }

    /** Cuántos documentos hay en cada mes y cuántos se cuentan. */
    public function mesesDocumentos(int $idUsuario, string $tipo, int $idEmpresa): array
    {
        return $this->repo->mesesDocumentos($this->fuente($idUsuario, $tipo, $idEmpresa), $idUsuario, $this->categorias($idUsuario));
    }

    /** Clientes o proveedores que se cuentan siempre. null = falta aplicar su SQL. */
    public function fijos(int $idUsuario, string $tipo, int $idEmpresa): ?array
    {
        $this->fuente($idUsuario, $tipo, $idEmpresa);
        return $this->repo->conFijos() ? $this->repo->fijos($idUsuario, $idEmpresa, $tipo) : null;
    }

    /** Deja fijo al cliente o proveedor de un documento que el usuario puede ver, con la categoría que tiene ese documento. */
    public function fijar(int $idUsuario, array $d): void
    {
        $doc = $this->rules->opcion($d['documento'] ?? '', self::RUTAS['ventas'] + self::RUTAS['compras'], 'Documento no válido.');
        $f = $this->fuente($idUsuario, isset(self::RUTAS['ventas'][$doc]) ? 'ventas' : 'compras', (int) ($d['id_empresa'] ?? 0));
        $cat = $this->categorias($idUsuario);
        $id = (int) ($d['id_documento'] ?? 0);
        $fila = $id > 0 && $this->repo->conFijos() ? ($this->repo->documentos($f, $idUsuario, $cat, '', $doc, $id)[0] ?? null) : null;
        if (!$fila || $fila['id_tercero'] <= 0) {
            throw new \InvalidArgumentException('No se encontró el documento.');
        }
        $this->escribir($idUsuario, fn (): array => ['ACTUALIZAR', 'mf_enlaces_fijos', $this->repo->fijar($f, $idUsuario, $cat, $fila['id_tercero'], $fila['id_categoria'])]);
    }

    /** Se indica por su id o por uno de sus documentos (documento + id_documento). */
    public function quitarFijo(int $idUsuario, array $d): void
    {
        $doc = (string) ($d['documento'] ?? '');
        if ($doc !== '') {
            $this->rules->opcion($doc, self::RUTAS['ventas'] + self::RUTAS['compras'], 'Documento no válido.');
            $d['tipo'] = isset(self::RUTAS['ventas'][$doc]) ? 'ventas' : 'compras';
        }
        $f = $this->fuente($idUsuario, (string) ($d['tipo'] ?? ''), (int) ($d['id_empresa'] ?? 0));
        $cat = $this->categorias($idUsuario);
        $id = (int) ($d['id'] ?? 0);
        if ($doc !== '' && $this->repo->conFijos()) {
            $fila = (int) ($d['id_documento'] ?? 0) > 0 ? ($this->repo->documentos($f, $idUsuario, $cat, '', $doc, (int) $d['id_documento'])[0] ?? null) : null;
            $id = $fila ? $this->repo->idFijo($idUsuario, (int) $f['id_empresa'], $f['tipo'], $fila['id_tercero']) : 0;
        }
        $this->escribir($idUsuario, function () use ($f, $idUsuario, $cat, $id): array {
            if (!$this->repo->conFijos() || !$this->repo->quitarFijo($f, $idUsuario, $cat, $id)) {
                throw new \InvalidArgumentException('Ya no estaba fijo.');
            }
            return ['ELIMINAR', 'mf_enlaces_fijos', $id];
        });
    }

    /** Incluye o excluye todos los documentos de un mes. Nunca los modifica en su módulo. */
    public function marcarMes(int $idUsuario, array $d): void
    {
        $mes = self::mes((string) ($d['mes'] ?? ''));
        $f = $this->fuente($idUsuario, (string) ($d['tipo'] ?? ''), (int) ($d['id_empresa'] ?? 0));
        $cat = $this->categorias($idUsuario);
        $this->escribir($idUsuario, fn (): array => [$this->repo->marcarMes($f, $idUsuario, $cat, $mes, !empty($d['incluido'])) ? 'ACTUALIZAR' : null, 'mf_enlaces', (int) $f['id']]);
    }

    /** Incluye, excluye o cambia la categoría de un documento. Nunca lo modifica en su módulo. */
    public function marcarDocumento(int $idUsuario, array $d): void
    {
        $doc = $this->rules->opcion($d['documento'] ?? '', self::RUTAS['ventas'] + self::RUTAS['compras'], 'Documento no válido.');
        $tipo = isset(self::RUTAS['ventas'][$doc]) ? 'ventas' : 'compras';
        $emp = (int) ($d['id_empresa'] ?? 0);
        $id = (int) ($d['id_documento'] ?? 0);
        if ($id <= 0 || !$this->repo->documentos($this->fuente($idUsuario, $tipo, $emp), $idUsuario, $this->categorias($idUsuario), '', $doc, $id)) {
            throw new \InvalidArgumentException('No se encontró el documento.');
        }
        $incluido = isset($d['incluido']) && $d['incluido'] !== '' ? !empty($d['incluido']) : null;
        $cat = null;
        if ((int) ($d['id_categoria'] ?? 0) > 0) {
            $c = $this->repoMf->categoria((int) $d['id_categoria'], $idUsuario);
            if (!$c || $c['tipo'] !== ($tipo === 'ventas' ? 'ingreso' : 'gasto')) {
                throw new \InvalidArgumentException('Elija una categoría de la lista.');
            }
            $cat = (int) $c['id'];
        }
        $this->escribir($idUsuario, fn (): array => ['ACTUALIZAR', 'mf_enlaces_documentos', $this->repo->marcarDocumento($idUsuario, $emp, $doc, $id, $incluido, $cat)]);
    }

    // ─── Rol de pagos ──────────────────────────────────────────────────────

    /** El correo de la ficha, si sirve para comprobar que es la persona: uno válido y de nadie más. */
    private function correoDeFicha(array $empleado): ?string
    {
        $c = PortalComprobantesService::correosValidos((string) $empleado['email'])[0] ?? null;
        return $c !== null && !$this->repo->correoCompartido($c, (int) $empleado['id_empleado']) ? $c : null;
    }

    private function empleado(int $idUsuario, mixed $idEmpleado): array
    {
        foreach ($this->repo->empleadosDelUsuario($idUsuario) as $t) {
            if ((int) $t['id_empleado'] === (int) $idEmpleado) {
                return $t;
            }
        }
        throw new \InvalidArgumentException('No se encontró un empleado activo con su cédula.');
    }

    /** Envía el código al correo de la FICHA, nunca a uno que escriba el usuario. */
    public function enviarCodigo(int $idUsuario, mixed $idEmpleado): void
    {
        $t = $this->empleado($idUsuario, $idEmpleado);
        $correo = $this->correoDeFicha($t) ?? throw new \InvalidArgumentException('El correo de su ficha no se puede usar. Pida la aprobación de la empresa.');
        if ($t['estado'] === 'aprobado') {
            throw new \InvalidArgumentException('Su rol ya está enlazado.');
        }
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->escribir($idUsuario, function () use ($idUsuario, $t, $codigo): array {
            $emp = (int) $t['id_empleado'];
            $this->repo->bloquearVinculo($emp);
            if ($this->repo->enviosRecientes($emp) >= self::MAX_ENVIOS) {
                throw new \InvalidArgumentException('Ya se enviaron varios códigos. Espere una hora e intente de nuevo.');
            }
            // Una solicitud en curso o rechazada conserva su estado hasta que el código se confirme.
            $v = $this->repo->vinculo($idUsuario, $emp);
            $id = $v ? (int) $v['id'] : $this->repo->crearVinculo($idUsuario, (int) $t['id_empresa'], $emp, 'codigo');
            $this->repo->guardarCodigo($id, password_hash($codigo, PASSWORD_DEFAULT), self::MINUTOS_CODIGO);
            return ['CREAR', 'mf_vinculos_rol', $id];
        });
        // El envío puede tardar: se suelta la sesión para no detener las demás pestañas del usuario.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (!$this->enviarCorreo($correo, (string) $t['nombres_apellidos'], $codigo)) {
            throw new \InvalidArgumentException('No se pudo enviar el código. Intente más tarde o pida la aprobación de la empresa.');
        }
    }

    protected function enviarCorreo(string $correo, string $nombre, string $codigo): bool
    {
        $n = htmlspecialchars($nombre, ENT_QUOTES);
        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;color:#333;max-width:560px;">'
            . "<p>Hola <b>{$n}</b>:</p><p>Alguien, posiblemente usted, pidió ver sus roles de pago en <b>Mis Finanzas</b> de CaMaGaRe. Si fue usted, escriba este código:</p>"
            . "<p style=\"text-align:center;font-size:30px;letter-spacing:8px;font-weight:bold;\">{$codigo}</p>"
            . '<p>Sirve una sola vez y vence en ' . self::MINUTOS_CODIGO . ' minutos.</p>'
            . '<p style="color:#888;font-size:12px;">Si no fue usted, no comparta el código con nadie: sin él no pueden ver sus pagos.</p></div>';
        return (new EnvioDocumentosSRIService())->enviarCorreoSistema($correo, $nombre, 'Su código para enlazar su rol de pagos', $html, 'CaMaGaRe');
    }

    public function verificarCodigo(int $idUsuario, mixed $idEmpleado, mixed $codigo): void
    {
        $t = $this->empleado($idUsuario, $idEmpleado);
        $codigo = preg_replace('/\D+/', '', (string) $codigo);
        $bien = false;
        // El intento fallido debe quedar guardado: por eso el error se lanza después de confirmar.
        $this->escribir($idUsuario, function () use ($idUsuario, $t, $codigo, &$bien): array {
            $emp = (int) $t['id_empleado'];
            $this->repo->bloquearVinculo($emp);
            $v = $this->repo->vinculo($idUsuario, $emp);
            if (!$v || !$v['codigo_hash'] || !in_array($v['vigente'], [true, 't', 1, '1'], true) || (int) $v['intentos'] >= self::MAX_INTENTOS) {
                return [null, '', 0];
            }
            if (!password_verify($codigo, $v['codigo_hash'])) {
                $this->repo->sumarIntento((int) $v['id']);
                return [null, '', 0];
            }
            $bien = true;
            $this->aprobar((int) $v['id'], $idUsuario, (int) $t['id_empresa'], $emp, $idUsuario);
            return ['ACTUALIZAR', 'mf_vinculos_rol', (int) $v['id']];
        });
        if (!$bien) {
            throw new \InvalidArgumentException('El código es incorrecto o ya venció. Pida uno nuevo si es necesario.');
        }
    }

    private function aprobar(int $idVinculo, int $idUsuario, int $idEmpresa, int $idEmpleado, int $por): void
    {
        $this->repo->estadoVinculo($idVinculo, 'aprobado', $por);
        $this->repo->guardarEnlace($idUsuario, $idEmpresa, 'rol', $idEmpleado, ['modo' => 'auto', 'alcance' => 'todas', 'desde' => substr($this->hoy, 0, 7) . '-01']);
    }

    /** Pide a la empresa que confirme que el usuario es ese empleado. */
    public function solicitarEmpresa(int $idUsuario, mixed $idEmpleado): void
    {
        $t = $this->empleado($idUsuario, $idEmpleado);
        $this->escribir($idUsuario, function () use ($idUsuario, $t): array {
            $emp = (int) $t['id_empleado'];
            $this->repo->bloquearVinculo($emp);
            $v = $this->repo->vinculo($idUsuario, $emp);
            if ($v && in_array($v['estado'], ['aprobado', 'solicitado'], true)) {
                return [null, '', (int) $v['id']];
            }
            if ($v && $v['estado'] === 'rechazado') {
                throw new \InvalidArgumentException('La empresa no aprobó su solicitud. Hable con quien administra los empleados.');
            }
            if ($v) {
                $this->repo->estadoVinculo((int) $v['id'], 'solicitado', null);
                return ['ACTUALIZAR', 'mf_vinculos_rol', (int) $v['id']];
            }
            return ['CREAR', 'mf_vinculos_rol', $this->repo->crearVinculo($idUsuario, (int) $t['id_empresa'], $emp, 'solicitado')];
        });
    }

    /** Cambia desde cuándo se toma el rol. */
    public function guardarRol(int $idUsuario, mixed $idEmpleado, mixed $desde): void
    {
        $f = $this->fuenteRol($idUsuario, (int) $idEmpleado);
        $desde = $this->desde($desde);
        $this->escribir($idUsuario, fn (): array => ['ACTUALIZAR', 'mf_enlaces',
            (int) $this->repo->guardarEnlace($idUsuario, (int) $f['id_empresa'], 'rol', (int) $idEmpleado, ['modo' => 'auto', 'alcance' => 'todas', 'desde' => $desde])]);
    }

    private function fuenteRol(int $idUsuario, int $idEmpleado): array
    {
        foreach ($this->fuentes($idUsuario) as $f) {
            if ($f['tipo'] === 'rol' && (int) $f['id_empleado'] === $idEmpleado) {
                return $f;
            }
        }
        throw new \InvalidArgumentException('Ese rol no está enlazado.');
    }

    public function quitarRol(int $idUsuario, mixed $idEmpleado): void
    {
        $emp = (int) $idEmpleado;
        $f = $this->fuenteRol($idUsuario, $emp);
        $this->escribir($idUsuario, function () use ($idUsuario, $emp, $f): array {
            $id = (int) $this->repo->guardarEnlace($idUsuario, (int) $f['id_empresa'], 'rol', $emp, null);
            if ($v = $this->repo->vinculo($idUsuario, $emp)) {
                $this->repo->eliminarVinculo((int) $v['id'], $idUsuario);
            }
            return ['ELIMINAR', 'mf_enlaces', $id];
        });
    }

    // ─── Lado de la empresa (módulo Empleados) ─────────────────────────────

    public function solicitudes(int $idEmpresa): array
    {
        return $this->disponible() ? $this->repo->solicitudes($idEmpresa) : [];
    }

    public function resolverSolicitud(int $idEmpresa, int $idAprobador, int $id, bool $aprobar): void
    {
        $s = $this->repo->solicitudes($idEmpresa, $id)[0] ?? throw new \InvalidArgumentException('La solicitud ya fue atendida. Actualice la página.');
        if ((int) $s['id_usuario'] === $idAprobador) {
            throw new \InvalidArgumentException('Otra persona debe aprobar su propia solicitud. También puede usar el código al correo de su ficha.');
        }
        $this->escribir((int) $idAprobador, function () use ($s, $idEmpresa, $idAprobador, $id, $aprobar): array {
            $this->repo->bloquearVinculo((int) $s['id_empleado']);
            if (!$this->repo->solicitudes($idEmpresa, $id)) {
                throw new \InvalidArgumentException('La solicitud ya fue atendida. Actualice la página.');
            }
            $aprobar ? $this->aprobar($id, (int) $s['id_usuario'], $idEmpresa, (int) $s['id_empleado'], $idAprobador)
                : $this->repo->estadoVinculo($id, 'rechazado', $idAprobador);
            return [$aprobar ? 'APROBAR' : 'RECHAZAR', 'mf_vinculos_rol', $id];
        }, $idEmpresa);
    }
}
