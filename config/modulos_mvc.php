<?php
/**
 * Rutas MVC de módulos operativos bajo modulos/{nombre}.
 *
 * ─── CÓMO REGISTRAR UN NUEVO MÓDULO ────────────────────────────────────────
 *
 * Para que el sistema de permisos (modulos_asignados) funcione correctamente
 * con un nuevo controlador bajo app/controllers/modulos/, siga estos pasos:
 *
 * 1. Crear el controlador extendiendo BaseModuloController e implementando getRutaModulo().
 *    Ejemplo: class ProductosController extends BaseModuloController { ... }
 *
 * 2. Registrar la ruta aquí:
 *    'modulos/productos' => [
 *        'legacy_rutas' => ['modulos/productos.php', 'sistema/modulos/productos.php'],
 *    ],
 *
 * 3. Actualizar submodulos_menu.ruta en la BD para el submodulo correspondiente:
 *    UPDATE submodulos_menu SET ruta = 'modulos/productos' WHERE id = <id_submodulo>;
 *
 *    Esto permite que PermisoSubmodulo::getIdSubmoduloPorRutaMvc() resuelva
 *    el id_submodulo y consulte modulos_asignados correctamente.
 *
 * 4. Si el submodulo no tiene id_submodulo aún en la BD, puede forzarlo:
 *    'modulos/productos' => [
 *        'id_submodulo' => 152,   // id del registro en submodulos_menu
 *    ],
 *
 * ─── NIVELES DE USUARIO ──────────────────────────────────────────────────────
 *   Nivel 3 = Super admin → acceso total, sin verificar modulos_asignados.
 *   Nivel 1-2 = Admin/Usuario → acceso según modulos_asignados (r,w,u,d).
 *
 * Administrar permisos: /config/permisos-modulos
 *
 * ─── COLUMNAS modulos_asignados ──────────────────────────────────────────────
 *   r = ver/leer     (usado en index y AJAX de lectura)
 *   w = crear        (usado en store)
 *   u = actualizar   (usado en update)
 *   d = eliminar     (usado en delete)
 */

declare(strict_types=1);

return [
    // Entregas de Consignaciones: resumen de solo lectura (evidencia GPS+firma,
    // app móvil canal='movil' + registro manual web canal='web'). id_submodulo = 0 →
    // el usuario registra el submódulo en submodulos_menu por su cuenta (no vía SQL
    // automático) y aquí queda pendiente de asignar el id real.
    'modulos/entregas-consignaciones' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Reasignar establecimiento: cambia la sucursal propia (id_establecimiento) de documentos
    // ya registrados (compras / retenciones de venta) en lote. id_submodulo = 0 → el usuario
    // registra el submódulo en submodulos_menu por su cuenta y asigna el id real aquí.
    'modulos/reasignar-establecimiento' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // ─── VENTAS (id_modulo = 308) ────────────────────────────────────────────
    'modulos/clientes' => [
        'id_submodulo' => 150, // submodulos_menu.id donde ruta='modulos/clientes'
        'legacy_rutas' => [
            'modulos/clientes.php',
            'modulos/cliente.php',
            'sistema/modulos/clientes.php',
            'sistema/modulos/cliente.php',
        ],
    ],

    // IA Soporte (asistente legal/tributario/contable con IA, BYOK).
    // id_submodulo = 0 → se resuelve por la ruta desde submodulos_menu en cada
    // entorno (200 en local, otro id en producción). No hardcodear el id.
    'modulos/ia-soporte' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Cargar Transferencias: arma lotes de pagos (proveedores/nómina) ya
    // registrados en Egresos con tipo_operacion_bancaria='TRANSFERENCIA',
    // los aprueba y genera el archivo bancario. id_submodulo = 0 → pendiente
    // de asignar tras insertar el submódulo en submodulos_menu (migración manual).
    'modulos/transferencias' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    'modulos/factura-venta' => [
        'id_submodulo' => 149,
        'legacy_rutas' => [
            'modulos/facturacion.php',
            'modulos/facturacion_lista.php',
            'sistema/modulos/facturacion.php'
        ],
    ],

    // Recibos de venta (comprobante interno, NO electrónico / NO SRI).
    // id_submodulo = 0 → el sistema resuelve el id real por la ruta desde
    // submodulos_menu en CADA entorno (50 en local, otro en producción).
    // No hardcodear el id: así permisos y asignaciones siempre coinciden.
    'modulos/recibo-venta' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    'modulos/proformas' => [
        'id_submodulo' => 0, // Actualizar con el id real tras ejecutar la migración 20260619_create_proformas.sql
        'legacy_rutas' => [],
    ],

    // Cotizador de Planes: el vendedor arma el precio del sistema por RUC, establecimientos,
    // módulos y usuarios, y genera una Proforma enlazada al CRM.
    // SQL: database/2026-11-13_cotizador_planes.sql. Registrar el submódulo en submodulos_menu
    // (ruta = 'modulos/cotizador-planes') y actualizar este id_submodulo con el id real.
    'modulos/cotizador-planes' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Cotización de Publicidad (agencia): servicios publicitarios con comisión de
    // agencia, costos por proveedor y conversión a Factura de Venta.
    // Registrar el submódulo manualmente (submodulos_menu/modulos_asignados) tras
    // ejecutar 20260722_create_cotizacion_publicidad.sql y actualizar el id_submodulo.
    'modulos/cotizacion-publicidad' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Servicio Car-Wash (órdenes de lavado de vehículos).
    // Actualizar id_submodulo con el id real que retorne 20260705_menu_carwash.sql
    // (SELECT id FROM submodulos_menu WHERE ruta = 'modulos/car-wash';).
    'modulos/car-wash' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Servicio Externo (mantenimiento de equipos en el sitio del cliente).
    // Actualizar id_submodulo con el id real que retorne 20260808_menu_servicio_externo.sql
    // (SELECT id FROM submodulos_menu WHERE ruta = 'modulos/servicio-externo';).
    'modulos/servicio-externo' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Taller Mecánico — órdenes de trabajo que recorren los departamentos del
    // taller (diagnóstico, mecánica, enderezada, pintura, armado…). Incluye el
    // tablero y la pantalla de estación para las tablets de cada departamento.
    // Ver database/migrations/20260727_create_taller.sql. Actualizar
    // id_submodulo con el id real tras registrar el submodulo en submodulos_menu
    // (SELECT id FROM submodulos_menu WHERE ruta = 'modulos/taller';).
    'modulos/taller' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [
            'modulos/orden_mecanica.php',
            'sistema/modulos/orden_mecanica.php',
        ],
    ],

    // Tablero del taller: columnas por departamento con los vehículos que están
    // dentro. Solo lectura, para el jefe de taller o gerencia — módulo aparte
    // para poder darles la vista sin abrirles la edición de las órdenes.
    'modulos/taller-tablero' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Estación del taller: pantalla standalone para la tablet fija de cada
    // departamento. Expone solo lo que el operario necesita (tomar el trabajo,
    // registrar consumos, cerrar la etapa); no factura ni elimina órdenes.
    'modulos/taller-estacion' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Catálogo de departamentos del taller: define el flujo por el que pasa un
    // vehículo y, con él, las columnas del tablero y las pantallas de tablet.
    'modulos/taller-departamentos' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Checklist de recepción: qué se revisa al recibir cada vehículo. Va aparte
    // de los departamentos porque es otra cosa — uno define el flujo de trabajo
    // y este, la revisión de entrada que queda como evidencia en la orden.
    'modulos/taller-checklist' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Punto de Venta — Fase 1: apertura/cierre de caja (ventana standalone).
    // Actualizar id_submodulo con el id real tras registrar el submodulo en
    // submodulos_menu (ruta = 'modulos/caja-pos').
    'modulos/caja-pos' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // POS Restaurantes: mesas + comandas + cocina/barra. Modo alterno del
    // Punto de Venta (empresa_establecimiento.modo_pos = 'restaurante'),
    // convive con modulos/caja-pos (mostrador). Ver
    // database/migrations/20260723_create_pos_restaurante.sql.
    // El menú "Restaurante" (modulos_menu.id=4) y sus 3 submódulos ya estaban
    // registrados en submodulos_menu de antes; Mesas ya tenía controlador
    // (MesasController) sin registrar aquí. Comandas y kds se agregan en las
    // fases siguientes del módulo (sus controladores aún no existen).
    'modulos/mesas' => [
        'id_submodulo' => 6, // submodulos_menu.id = 6 (Mesas, menú "Restaurante")
        'legacy_rutas' => [],
    ],
    'modulos/comandas' => [
        'id_submodulo' => 19, // submodulos_menu.id = 19 (Comandas, menú "Restaurante")
        'legacy_rutas' => [],
    ],
    'modulos/kds' => [
        'id_submodulo' => 219, // submodulos_menu.id = 219 (Configuración kds, menú "Restaurante")
        'legacy_rutas' => [],
    ],

    // Configuración Restaurante: estaciones de preparación (antes en una pestaña
    // del modal de Menú), su impresora, la estación predeterminada y el ancho de
    // papel de la tirilla.
    'modulos/configuracion-restaurante' => [
        'id_submodulo' => 246, // submodulos_menu.id = 246 (menú "Restaurante")
        'legacy_rutas' => [],
    ],

    // Menú (carta del restaurante): catálogo con fotos, opcionalmente vinculado
    // a productos/combos del sistema. Se usa en modulos/comandas/ver y en el
    // portal público QR (fase siguiente). Registrar el submódulo manualmente
    // en submodulos_menu (ideal: dentro del menú "Restaurante") y actualizar
    // este id_submodulo con el id real.
    'modulos/menu' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    'modulos/notas_credito' => [
        'id_submodulo' => 165,
        'legacy_rutas' => [
            'modulos/nota_credito.php',
            'sistema/modulos/nota_credito.php'
        ],
    ],

    // Pendiente: registrar el submódulo en submodulos_menu (ruta = 'modulos/nota_debito')
    // y asignar permisos en modulos_asignados (ver database/menu_nota_debito.sql),
    // luego actualizar este id_submodulo con el id real generado.
    'modulos/nota_debito' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    'modulos/factura-reembolso' => [
        'id_submodulo' => 232,
        'legacy_rutas' => [],
    ],

    'modulos/guias_remision' => [
        'id_submodulo' => 166,
        'legacy_rutas' => [],
    ],

    // Envío en lote de comprobantes electrónicos al SRI.
    // Submódulo en submodulos_menu.ruta = 'modulos/envio-lote-sri' (módulo 11, Documentos).
    // id_submodulo = 0: se resuelve por esa ruta (el id varía según instalación).
    'modulos/envio-lote-sri' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Descargas Masivas: PDF y/o XML de varios documentos de un mismo tipo
    // (rango de fechas) comprimidos en un ZIP. Genera en el momento, no guarda
    // nada. Registrar el submódulo en submodulos_menu (id_modulo = 11,
    // Documentos) con ruta = 'modulos/descargas-masivas', y actualizar este
    // id_submodulo con el id real. Asignar permisos en /config/permisos-modulos.
    'modulos/descargas-masivas' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    'modulos/transportistas' => [
        'id_submodulo' => 177,
        'legacy_rutas' => [],
    ],

    // Responsables de Traslado: catálogo de quien lleva físicamente la mercadería
    // (chofer / repartidor / asesor). Lo consumen Pedidos, Consignaciones de Venta,
    // Retornos, Cambios de Producto y el vínculo con usuarios de la app móvil.
    // La ruta va en PLURAL ('…-traslados') porque el submódulo 9 ya estaba
    // registrado así en submodulos_menu (Ventas) desde antes de existir el módulo;
    // cambiarla aquí dejaría ese ítem del menú apuntando a la nada.
    // Falta solo asignar permisos en /config/permisos-modulos.
    'modulos/responsables-traslados' => [
        'id_submodulo' => 9,
        'legacy_rutas' => [],
    ],

    // Cargas de Inventario (Documentos, id_modulo 11). Actualizar id_submodulo con el
    // id real que retorne la migración de menú (create_menu_cargas_inventario.sql).
    'modulos/cargas-inventario' => [
        'id_submodulo' => 0,
        'legacy_rutas' => ['modulos/cargas_inventario'],
    ],

    // Carga masiva de productos/servicios por Excel. Actualizar id_submodulo con
    // el id real del submódulo al registrarlo en submodulos_menu.
    'modulos/carga-productos' => [
        'id_submodulo' => 0,
        'legacy_rutas' => ['modulos/carga_productos'],
    ],

    // Carga masiva de suscripciones por Excel. Actualizar id_submodulo con el id
    // real del submódulo al registrarlo en submodulos_menu.
    'modulos/carga-suscripciones' => [
        'id_submodulo' => 0,
        'legacy_rutas' => ['modulos/carga_suscripciones'],
    ],

    // Carga masiva de facturas de venta por Excel (se crean en borrador).
    // Actualizar id_submodulo con el id real del submódulo al registrarlo en
    // submodulos_menu.
    'modulos/carga-facturas' => [
        'id_submodulo' => 0,
        'legacy_rutas' => ['modulos/carga_facturas'],
    ],

    // ─── APROBACIONES (config) ────────────────────────────────────────────────
    // Configuración: qué checkpoints exigen aprobación y quién aprueba, por
    // empresa (la bandeja de solicitudes se retiró; solo queda la config).
    'modulos/aprobaciones-config' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    'modulos/ingresos' => [
        'legacy_rutas' => [],
    ],

    'modulos/egresos' => [
        'legacy_rutas' => [],
    ],

    'modulos/opciones_ingreso_egreso' => [
        'id_submodulo' => 44,
        'legacy_rutas' => ['modulos/opciones-ingreso-egreso'],
    ],

    // Traspasos de Fondos (Tesorería): mueve saldo entre dos formas de pago en un solo paso.
    // Actualizar id_submodulo con el id real tras registrar el submódulo en submodulos_menu.
    'modulos/traspasos' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Videollamadas: salas de reunión integradas al ERP. El motor de video es
    // intercambiable (interno WebRTC / proveedor externo) sin tocar el módulo.
    // Actualizar id_submodulo con el id real tras registrar el submódulo en submodulos_menu.
    'modulos/videollamadas' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    'modulos/activos-fijos' => [
        'id_submodulo' => 0, // Actualizar con el id real tras insertar el submódulo en submodulos_menu
        'legacy_rutas' => [],
    ],
    'modulos/activos-fijos-categorias' => [
        'id_submodulo' => 0, // Actualizar con el id real tras insertar el submódulo en submodulos_menu
        'legacy_rutas' => [],
    ],

    'modulos/indices-financieros' => [
        'id_submodulo' => 0, // Actualizar con el id real tras insertar el submódulo en submodulos_menu
        'legacy_rutas' => [],
    ],

    'modulos/balances-consolidados' => [
        'id_submodulo' => 0, // Actualizar con el id real tras insertar el submódulo en submodulos_menu
        'legacy_rutas' => [],
    ],

    // Pendientes de implementación (agregar cuando se cree el controlador):
    'modulos/vendedores' => ['id_submodulo' => 151, 'legacy_rutas' => []],
    'modulos/productos'  => ['id_submodulo' => 152, 'legacy_rutas' => []],
    'modulos/categorias' => ['id_submodulo' => 153, 'legacy_rutas' => []],
    'modulos/marcas'          => ['id_submodulo' => 154, 'legacy_rutas' => []],

    // ─── CONFIGURACIÓN DE EMPRESA ─────────────────────────────────────────
    // Registrar el id_submodulo que retorne la migración:
    // database/migration_submodulo_unidades_medida.sql
    'modulos/unidades-medida' => ['id_submodulo' => 0, 'legacy_rutas' => []],

    // ─── INVENTARIOS (id_modulo = 1) ─────────────────────────────────────────
    'modulos/inventario' => [
        'id_submodulo' => 52, // submodulos_menu.id = 52 (Kardex / Stock)
        'legacy_rutas' => [],
    ],
    'modulos/bodegas' => [
        'id_submodulo' => 1,  // submodulos_menu.id = 1 (Bodegas)
        'legacy_rutas' => [],
    ],
    // Transferencias de Inventario: mueve stock entre bodegas (y entre
    // establecimientos del mismo RUC) en un solo paso. id_submodulo = 0 → el
    // usuario registra el submódulo en submodulos_menu por su cuenta y asigna
    // aquí el id real. SQL del módulo:
    // database/migrations/20260818_create_transferencias_inventario.sql
    'modulos/transferencias-inventario' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // ─── ADQUISICIONES (id_modulo = 309) ─────────────────────────────────────
    // 'modulos/compras'     => ['id_submodulo' => 155, 'legacy_rutas' => [...]],
    // 'modulos/proveedores' => ['id_submodulo' => 156, 'legacy_rutas' => [...]],
    'modulos/ordenes-compra' => [
        'id_submodulo' => 0, // Actualizar con el id real después de insertar en submodulos_menu
        'legacy_rutas' => [],
    ],

    'modulos/retenciones_compras' => [
        'id_submodulo' => 0, // Actualizar con el id real después de ejecutar create_retenciones_compras.sql
        'legacy_rutas' => [],
    ],
    // Importaciones (nacionalización y costeo). Registrar el submódulo en
    // submodulos_menu (ruta = 'modulos/importaciones') y actualizar este
    // id_submodulo con el id real. Asignar permisos en /config/permisos-modulos.
    'modulos/importaciones' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/retenciones_ventas' => [
        'id_submodulo' => 0, // Actualizar con el id real después de ejecutar create_retenciones_ventas.sql
        'legacy_rutas' => [],
    ],
    // ─── ANEXO DE DIVIDENDOS (ADI) ───────────────────────────────────────────
    // El submódulo lo crea database/2026-09-08_anexo_dividendos_adi.sql bajo el
    // módulo SRI. Se deja en 0 a propósito: así se resuelve por
    // submodulos_menu.ruta y el id no tiene que coincidir entre desarrollo y
    // producción, donde el script lo insertará con otro número.
    'modulos/anexo-dividendos' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    // ─── ANEXO RDEP (retenciones en relación de dependencia) ──────────────
    // El submódulo lo crea database/migrations/20261008_create_anexo_rdep.sql
    // bajo el módulo SRI. id 0: se resuelve por submodulos_menu.ruta.
    'modulos/anexo-rdep' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/anexo-ats' => [
        'id_submodulo' => 27, // submodulos_menu.id donde ruta='modulos/anexo-ats' (Anexo ATS)
        'legacy_rutas' => [
            'modulos/anexo_ats.php',
            'sistema/modulos/anexo_ats.php',
        ],
    ],

    // ─── NÓMINA (id_modulo = 313) ────────────────────────────────────────────
    'modulos/empleados' => [
        'id_submodulo' => 169, // submodulos_menu.id (Empleados)
        'legacy_rutas' => [],
    ],
    // Utilidades (participación de los trabajadores, 15%). El submódulo lo crea
    // database/migrations/20261008_create_utilidades.sql bajo Nómina; se deja en 0
    // para que se resuelva por submodulos_menu.ruta (el id difiere por instalación).
    'modulos/utilidades' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/novedades' => [
        'id_submodulo' => 170, // submodulos_menu.id (Novedades)
        'legacy_rutas' => [],
    ],
    'modulos/roles-pago' => [
        'id_submodulo' => 172, // submodulos_menu.id (Roles de pagos)
        'legacy_rutas' => [],
    ],
    'modulos/vacaciones' => [
        'id_submodulo' => 47, // submodulos_menu.id (Vacaciones)
        'legacy_rutas' => [],
    ],
    // Puntos de servicio (antes "Control asistencia"): puntos QR + horarios/turnos + config.
    'modulos/puntos-servicio' => [
        'id_submodulo' => 194,
        'legacy_rutas' => [],
    ],

    // Marcaciones (bitácora de marcaciones, separada de Control de Asistencia).
    'modulos/marcaciones' => [
        'id_submodulo' => 195,
        'legacy_rutas' => [],
    ],

    // Jornadas (consolidado diario + puente al rol, separado de Control de Asistencia).
    'modulos/jornadas' => [
        'id_submodulo' => 196,
        'legacy_rutas' => [],
    ],

    // Horarios y turnos (separado de Puntos de servicio).
    'modulos/horarios' => [
        'id_submodulo' => 197,
        'legacy_rutas' => [],
    ],

    // ─── CONTABILIDAD (id_modulo = 314) ──────────────────────────────────────
    'modulos/centro-costos' => [
        'id_submodulo' => 16,
    ],
    'modulos/proyectos' => [
        'id_submodulo' => 17,
    ],
    'modulos/plan-cuentas' => [
        'id_submodulo' => 175,
    ],
    'modulos/periodos_contables' => [
        'id_submodulo' => 0, // Ajustar con el ID de la base de datos después de la migración
        'legacy_rutas' => [],
    ],
    'modulos/configuracion-contable' => [
        'id_submodulo' => 0,
        'legacy_rutas' => ['modulos/configuracion_contable', 'modulos/plantillas_contables', 'modulos/plantillas-contables'],
    ],
    'modulos/auditoria_contable' => [
        'id_submodulo' => 188,
        'legacy_rutas' => [],
    ],
    'modulos/mayores' => [
        'id_submodulo' => 0, // Ajustar con el ID de la base de datos después de la migración
        'legacy_rutas' => [],
    ],
    'modulos/balance-comprobacion' => [
        'id_submodulo' => 0, // Ajustar con el ID real tras insertar el submódulo en submodulos_menu (id_modulo=314, Contabilidad)
        'legacy_rutas' => [],
    ],
    'modulos/control-bancario' => [
        'id_submodulo' => 0, // Ajustar con el ID real tras ejecutar database/migrations/20260716_menu_control_bancario.sql
        'legacy_rutas' => [],
    ],
    // Flujo de Caja: histórico real (consolidado de Control Bancario) + proyección
    // con CXC/CXP por vencer, roles de pago programados y cheques posfechados.
    // Registrar el submódulo en submodulos_menu (ruta = 'modulos/flujo-caja') y
    // actualizar este id_submodulo con el id real. Asignar permisos en /config/permisos-modulos.
    'modulos/flujo-caja' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    // Conciliación de Cobros Bancarios: importa el extracto del banco (Excel/PDF),
    // sugiere factura/cliente por línea y genera Ingresos en lote.
    'modulos/conciliacion-cobros' => [
        'id_submodulo' => 0, // Ajustar con el ID real tras registrar el submódulo en submodulos_menu
        'legacy_rutas' => [],
    ],
    // Conciliación de Tarjetas: cruza el estado de cuenta de la procesadora
    // (Payphone, Nuvei, datáfono) contra los cobros con tarjeta ya registrados.
    // No confundir con el módulo anterior: aquí los ingresos YA existen y lo que
    // se determina es cuáles se depositaron de verdad, con qué comisión y cuáles
    // siguen pendientes.
    'modulos/conciliacion-tarjetas' => [
        'id_submodulo' => 0, // Ajustar con el ID real tras registrar el submódulo en submodulos_menu
        'legacy_rutas' => [],
    ],
    // Recorrido de usuarios de la app móvil (docs/diseno/recorrido-usuarios-app-movil.md).
    'modulos/recorrido-usuarios' => [
        'id_submodulo' => 0, // Ajustar con el ID real tras registrar el submódulo en submodulos_menu
        'legacy_rutas' => [],
    ],
    'modulos/empresa' => [
        'legacy_rutas' => ['modulos/empresa.php'],
    ],

    // ─── PLANTILLAS DE DOCUMENTOS PDF ────────────────────────────────────────
    'modulos/plantillas-pdf' => [
        'id_submodulo' => 0, // Registrar id luego de ejecutar migración/insertar submodulo
        'legacy_rutas' => [],
    ],

    'modulos/formas_cobros_pagos' => [
        'id_submodulo' => 0,
        'legacy_rutas' => ['modulos/formas_cobro', 'modulos/formas_pago'],
    ],

    // ─── SUSCRIPCIONES ───────────────────────────────────────────────────────
    // Registrar id_submodulo después de insertar en submodulos_menu con:
    //   INSERT INTO submodulos_menu (nombre, ruta, ...) VALUES ('Suscripciones', 'modulos/suscripciones', ...)
    'modulos/suscripciones' => [
        'id_submodulo' => 0, // Actualizar con el id real tras insertar en submodulos_menu
        'legacy_rutas' => [],
    ],

    // ─── CONDOMINIOS ─────────────────────────────────────────────────────────
    // Un solo submódulo (bajo el menú Configuración). El id se resuelve por la ruta
    // (submodulos_menu.ruta); no hace falta fijarlo aquí. Pestañas: condominio, condóminos (todos
    // los clientes y sus inmuebles: propietario, pagador, alícuota, historial, restricción de
    // áreas comunes, carga Excel), alícuota y fondo, mora y multas, reajuste de cuotas, descuentos.
    // Guardar la configuración activa el módulo para la empresa.
    'modulos/condominios-config' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // ─── FACTURA EXPRESS QR ──────────────────────────────────────────────────
    // Dos submódulos independientes con permisos separados.
    // Registrar cada id_submodulo tras insertar en submodulos_menu.
    'modulos/factura-express-config' => [
        'id_submodulo' => 0, // Actualizar con el id real tras insertar en submodulos_menu
        'legacy_rutas' => [],
    ],
    'modulos/factura-express-solicitudes' => [
        'id_submodulo' => 0, // Actualizar con el id real tras insertar en submodulos_menu
        'legacy_rutas' => [],
    ],
    
    // ─── CITAS (id_modulo = 14) ──────────────────────────────────────────────
    'modulos/citas-configuracion' => ['id_submodulo' => 178, 'legacy_rutas' => []],
    'modulos/citas-agenda'        => ['id_submodulo' => 179, 'legacy_rutas' => []],
    'modulos/citas-portal'        => ['id_submodulo' => 180, 'legacy_rutas' => []],
    'modulos/citas-pagos'         => ['id_submodulo' => 181, 'legacy_rutas' => []],

    // ─── WHATSAPP ────────────────────────────────────────────────────────────
    'modulos/configuracion-whatsapp' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    // Asistente por WhatsApp (docs/diseno/asistente-whatsapp.md): submodulos_menu 307, módulo Configuración (310).
    'modulos/asistente-whatsapp-config' => [
        'id_submodulo' => 307,
        'legacy_rutas' => [],
    ],
    'modulos/plantillas-whatsapp' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/whatsapp-chat' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    // Seguimiento a clientes (postventa): solo el equipo de la empresa que vende el sistema.
    // id_submodulo = 0 → se resuelve por submodulos_menu.ruta; el usuario registra el submódulo.
    'modulos/seguimiento-clientes' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // Bandeja del equipo de soporte. La burbuja del usuario NO pasa por este
    // permiso: sus endpoints solo exigen sesión (ver SoporteChatController).
    'modulos/soporte-chat' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
	'modulos/whatsapp-campanas' => [
		'id_submodulo' => 66,
		'legacy_rutas' => [],
	],

    // ─── AUTOMATIZACIONES (Cron dinámico) ─────────────────────────────────────
    'modulos/automatizaciones' => [
        'id_submodulo' => 184,
        'legacy_rutas' => [],
    ],

    // ─── REPORTES ─────────────────────────────────────────────────────────────
    'modulos/dashboard' => [
        // Registrar el submódulo en submodulos_menu (id_modulo = 9, Reportes) con
        // ruta = 'modulos/dashboard', y actualizar este id_submodulo con el id real.
        // Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/reporte_ventas' => [
        'id_submodulo' => 38,
        'legacy_rutas' => [],
    ],
    'modulos/reporte_ventas_vendedor' => [
        // Ventas netas (facturas − NC) filtrables por vendedor/producto/marca/
        // categoría. Registrar el submódulo en submodulos_menu (id_modulo = 9,
        // Reportes) con ruta = 'modulos/reporte_ventas_vendedor', y actualizar
        // este id_submodulo con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/reporte_ingresos_egresos' => [
        // Registrar el submódulo en submodulos_menu (id_modulo = 9, Reportes) con
        // ruta = 'modulos/reporte_ingresos_egresos', y actualizar este id_submodulo
        // con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/reporte_pedidos' => [
        // Reporte de Pedidos (mismo diseño que Reporte de Ventas: filtros, agrupaciones,
        // KPIs, gráfico, PDF/Excel). Registrar el submódulo en submodulos_menu
        // (id_modulo = 9, Reportes) con ruta = 'modulos/reporte_pedidos', y actualizar
        // este id_submodulo con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/reporte-pos' => [
        // Registrar el submódulo en submodulos_menu (id_modulo = 9, Reportes) con
        // ruta = 'modulos/reporte-pos', y actualizar este id_submodulo con el id
        // real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/reporte-restaurante' => [
        // Registrar el submódulo en submodulos_menu (id_modulo = 9, Reportes) con
        // ruta = 'modulos/reporte-restaurante', y actualizar este id_submodulo con
        // el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/reporte_compras' => [
        'id_submodulo' => 39,
        'legacy_rutas' => [],
    ],
    'modulos/reporte_retenciones' => [
        // Combina retencion_compra_* y retencion_venta_* en un solo reporte con
        // export a PDF/Excel. Registrar el submódulo en submodulos_menu (id_modulo
        // = 9, Reportes) con ruta = 'modulos/reporte_retenciones', y actualizar
        // este id_submodulo con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/reporte_consolidado' => [
        // Consolida Compras, Retenciones de Compra, Facturas de Venta, Recibos de
        // Venta, Retenciones de Venta, Notas de Crédito, Notas de Débito y
        // Liquidaciones de Compra en un solo listado/PDF, con export a Excel en 8
        // hojas (una por documento, detallado línea por línea). Registrar el
        // submódulo en submodulos_menu (id_modulo = 9, Reportes) con
        // ruta = 'modulos/reporte_consolidado', y actualizar este id_submodulo
        // con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/producto_mas_vendido' => [
        // Ranking de productos más vendidos (cantidad) con filtros de cliente,
        // producto, tipo de documento (Facturas/Recibos), Top N y período; export
        // a PDF/Excel y envío por correo. Registrar el submódulo en
        // submodulos_menu (id_modulo = 9, Reportes) con
        // ruta = 'modulos/producto_mas_vendido', y actualizar este id_submodulo
        // con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/declaracion_retenciones' => [
        // Formulario 103 SRI (Declaración de Retenciones en la Fuente del Impuesto
        // a la Renta). Registrar el submódulo en submodulos_menu (id_modulo = 9,
        // Reportes, o el módulo contable/tributario que corresponda) con
        // ruta = 'modulos/declaracion_retenciones', y actualizar este id_submodulo
        // con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/reporte_trazabilidad_productos' => [
        // Registrar el submódulo en submodulos_menu (id_modulo = 9, Reportes) con
        // ruta = 'modulos/reporte_trazabilidad_productos', y actualizar este
        // id_submodulo con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/reporte_inventarios' => [
        // Registrar el submódulo en submodulos_menu (id_modulo = 9, Reportes) con
        // ruta = 'modulos/reporte_inventarios' (ver database/migrations/
        // 20260712_create_reporte_inventarios_submodulo.sql), y actualizar este
        // id_submodulo con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/mejor_cliente' => [
        // Ranking de clientes por monto neto o cantidad de documentos (Facturas +
        // Recibos − NC de venta). Registrar el submódulo en submodulos_menu
        // (id_modulo = 9, Reportes) con ruta = 'modulos/mejor_cliente', y
        // actualizar este id_submodulo con el id real. Asignar permisos en
        // /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/pronosticos' => [
        // Pronóstico de ventas y mapa de temporadas (solo lectura; sin tablas propias, usa
        // las consultas del Reporte de Ventas). Registrar el submódulo en submodulos_menu
        // (id_modulo = 9, Reportes) con ruta = 'modulos/pronosticos', y actualizar este
        // id_submodulo con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/reporte_cartera' => [
        // Estado de cuenta cronológico (kardex) de un cliente o proveedor:
        // facturación/compras, cobros/pagos, retenciones y NC/ND, con saldo
        // corriendo; filtros por entidad (multi-selección) y fecha/mes/año;
        // export a PDF/Excel y envío por correo. Registrar el submódulo en
        // submodulos_menu (id_modulo = 9, Reportes) con
        // ruta = 'modulos/reporte_cartera', y actualizar este id_submodulo
        // con el id real. Asignar permisos en /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // ─── CUENTAS POR COBRAR ───────────────────────────────────────────────────
    'modulos/cuentas_por_cobrar' => [
        'id_submodulo' => 36,
        'legacy_rutas' => [],
    ],

    // ─── CUENTAS POR PAGAR ────────────────────────────────────────────────────
    'modulos/cuentas_por_pagar' => [
        'id_submodulo' => 37,
        'legacy_rutas' => [],
    ],

    // ─── SALDOS INICIALES ─────────────────────────────────────────────────────
    // id_submodulo = 0: se resuelve por submodulos_menu.ruta. El 38 que estaba
    // aquí pertenece a 'modulos/reporte-ventas', no a saldos iniciales.
    'modulos/saldos_iniciales' => [
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],

    // ─── ALUMNOS (centro infantil / escuela / colegio) ─────────────────────
    'modulos/alumnos' => [
        // Registrar el submódulo en submodulos_menu con ruta = 'modulos/alumnos'
        // y actualizar este id_submodulo con el id real. Asignar permisos en
        // /config/permisos-modulos.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/alumnos-campus' => [
        // Catálogo de campus/sedes, con alta rápida desde el modal de Alumno.
        // Registrar el submódulo en submodulos_menu con
        // ruta = 'modulos/alumnos-campus' y actualizar este id_submodulo.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
    'modulos/alumnos-niveles' => [
        // Catálogo de niveles/cursos, con alta rápida desde el modal de Alumno.
        // Registrar el submódulo en submodulos_menu con
        // ruta = 'modulos/alumnos-niveles' y actualizar este id_submodulo.
        'id_submodulo' => 0,
        'legacy_rutas' => [],
    ],
];
