<?php
declare(strict_types=1);

namespace App\Services\modulos;

use App\Services\modulos\Handlers\BaseHandler;

/**
 * Registro central de módulos, acciones y sus handlers.
 *
 * Los handlers procesan TODOS los documentos pendientes en lotes internos
 * hasta vaciar la cola — no hay límite fijo por ejecución.
 * El parámetro 'lote_interno' solo controla cuántos registros se cargan en
 * memoria por vuelta (protección ante tablas muy grandes), no el total.
 */
class HandlerFactory
{
    // ── Acciones reutilizables para módulos de documentos electrónicos ────────
    private static function accionesDocumento(): array
    {
        return [
            'enviar_sri' => [
                'label'       => 'Enviar al SRI',
                'descripcion' => 'Autoriza y envía al SRI todos los documentos en estado borrador',
                'handler'     => Handlers\DocumentosHandler::class,
                'parametros'  => [],
            ],
            'enviar_correo' => [
                'label'       => 'Enviar correo',
                'descripcion' => 'Envía por email todos los documentos autorizados con correo pendiente',
                'handler'     => Handlers\DocumentosHandler::class,
                'parametros'  => [
                    ['key' => 'reintentar_fallidos', 'label' => 'Reintentar los que fallaron antes', 'tipo' => 'checkbox', 'default' => true,
                     'ayuda' => 'Si está activo, vuelve a intentar enviar los documentos cuyo correo falló en ejecuciones anteriores. Recomendado: activado.'],
                ],
            ],
        ];
    }

    private static array $catalogo = [];

    /** Parámetros comunes de los avisos de próximo mantenimiento (Car-Wash). */
    private static function parametrosAvisoMantenimiento(): array
    {
        return [
            ['key' => 'reavisar_cada_dias', 'label' => 'Si sigue vencido, volver a avisar cada (días)', 'tipo' => 'number', 'default' => 7,
             'ayuda' => 'Después del primer aviso, si el cambio sigue sin hacerse y el km estimado ya lo pasó, se recuerda cada estos días. 0 = solo el primer aviso.'],
            ['key' => 'max_reavisos', 'label' => 'Máximo de recordatorios por vencido', 'tipo' => 'number', 'default' => 3,
             'ayuda' => 'Cuántas veces como máximo se recuerda un mismo cambio vencido (sin contar el primer aviso).'],
            ['key' => 'km_mes_defecto', 'label' => 'Km por mes de un vehículo con una sola lectura', 'tipo' => 'number', 'default' => \App\Services\modulos\MantenimientoAvisoService::KM_MES_DEFECTO,
             'ayuda' => 'Para estimar el km de hoy se usa lo que recorre cada vehículo según sus órdenes. Si solo tiene un km registrado, se supone este recorrido mensual.'],
            ['key' => 'servicios', 'label' => 'Servicios a avisar (vacío = todos)', 'tipo' => 'text', 'default' => '',
             'ayuda' => 'Nombres separados por coma, como en la lista de Servicios (p. ej. «Aceite de motor, Aceite de caja»). Vacío = todos los servicios activos.'],
        ];
    }

    private static function getCatalogo(): array
    {
        if (!empty(self::$catalogo)) {
            return self::$catalogo;
        }

        $accionesDoc = self::accionesDocumento();

        // DocumentosHandler solo procesa facturas de venta. Los módulos con 'oculto' no se ofrecen al
        // crear, pero siguen en el catálogo para abrir, pausar o eliminar las tareas ya guardadas.
        // Al implementar un módulo en el handler: quitarle 'oculto' y devolverle $accionesDoc.
        $accionesNoDisponibles = array_map(
            static fn(array $a): array => ['descripcion' => 'Todavía no está disponible para este módulo: la tarea se ejecuta, pero no envía ningún documento.'] + $a,
            $accionesDoc
        );

        self::$catalogo = [

            'facturas_venta' => [
                'label'   => 'Facturas de venta',
                'icono'   => 'fa-file-invoice',
                'acciones' => $accionesDoc,
            ],

            'retenciones_compras' => [
                'label'   => 'Retenciones en compras',
                'icono'   => 'fa-file-contract',
                'oculto'  => true,
                'acciones' => $accionesNoDisponibles,
            ],

            'notas_credito' => [
                'label'   => 'Notas de crédito',
                'icono'   => 'fa-file-minus',
                'oculto'  => true,
                'acciones' => $accionesNoDisponibles,
            ],

            'liquidaciones_compras' => [
                'label'   => 'Liquidaciones en compras',
                'icono'   => 'fa-file-alt',
                'oculto'  => true,
                'acciones' => $accionesNoDisponibles,
            ],

            'guias_remision' => [
                'label'   => 'Guías de remisión',
                'icono'   => 'fa-truck',
                'oculto'  => true,
                'acciones' => $accionesNoDisponibles,
            ],

            'whatsapp' => [
                'label'   => 'Avisos de WhatsApp',
                'icono'   => 'fa-whatsapp',
                'acciones' => [
                    'aviso_mensajes_no_leidos' => [
                        'label'       => 'Avisar mensajes no leídos',
                        'descripcion' => 'Envía un aviso (por WhatsApp) a los números configurados cuando hay chats con mensajes sin leer durante más del umbral definido en la configuración de WhatsApp.',
                        'handler'     => Handlers\WhatsappHandler::class,
                        'parametros'  => [],
                    ],
                ],
            ],

            'asistente_whatsapp' => [
                'label'   => 'Asistente WhatsApp',
                'icono'   => 'fa-robot',
                'acciones' => [
                    'enviar_reporte' => [
                        'label'       => 'Enviar reporte por WhatsApp',
                        'descripcion' => 'Genera un reporte (ventas, compras, cuentas por cobrar o por pagar) en Excel o PDF y se lo envía por WhatsApp a quien creó esta automatización, con sus permisos. Requiere el asistente activo en la empresa, el usuario habilitado y su celular vinculado. Cuesta 2 créditos (4 si hay que usar plantilla porque no escribió al asistente en las últimas 24 h).',
                        'handler'     => Handlers\AsistenteWhatsappHandler::class,
                        'parametros'  => [
                            ['key' => 'reporte', 'label' => 'Reporte', 'tipo' => 'select', 'default' => 'ventas:NINGUNO',
                             'opciones' => \App\Services\modulos\AsistenteProgramadosService::opcionesReporte(),
                             'ayuda' => 'Sale igual que al exportarlo desde la pantalla del reporte, con su personalización y solo documentos de producción.'],
                            ['key' => 'periodo', 'label' => 'Período', 'tipo' => 'select', 'default' => 'ayer',
                             'opciones' => \App\Rules\modulos\AsistenteWhatsappRules::PERIODOS_PROGRAMADOS,
                             'ayuda' => 'Solo para ventas y compras. Cuentas por cobrar y por pagar salen con el saldo pendiente al día del envío.'],
                            ['key' => 'formato', 'label' => 'Formato', 'tipo' => 'select', 'default' => 'excel',
                             'opciones' => ['excel' => 'Excel', 'pdf' => 'PDF']],
                            ['key' => 'plantilla_whatsapp', 'label' => 'Plantilla de WhatsApp (solo modo propio)', 'tipo' => 'select_dinamico', 'fuente' => 'whatsapp_plantillas', 'default' => '',
                             'ayuda' => 'Meta solo permite enviar el archivo libremente si el usuario escribió al asistente en las últimas 24 h. Si no, se usa esta plantilla aprobada: encabezado DOCUMENTO y en el cuerpo {{1}} reporte, {{2}} período, {{3}} empresa. En modo compartido la pone CaMaGaRe.'],
                        ],
                    ],
                ],
            ],

/*
            'descargas_sri' => [
                'label'   => 'Descargas del SRI',
                'icono'   => 'fa-cloud-download-alt',
                'acciones' => [
                    'ejecutar_descarga' => [
                        'label'       => 'Sincronizar documentos recibidos',
                        'descripcion' => 'Ejecuta el robot en segundo plano respetando la configuración del módulo Descargas SRI.',
                        'handler'     => Handlers\DescargasSriHandler::class,
                        'parametros'  => [],
                    ],
                ],
            ],
            */

            'declaracion_iva' => [
                'label'   => 'Declaración de IVA',
                'icono'   => 'fa-file-invoice-dollar',
                'acciones' => [
                    'avisar_iva_a_pagar' => [
                        'label'       => 'Avisar IVA a pagar (Correo)',
                        'descripcion' => 'Calcula el IVA a pagar del período (por defecto el mes en curso, acumulado hasta la fecha) y envía un correo con el desglose: IVA en ventas, crédito tributario, retenciones y total a pagar. Útil para decidir a tiempo si conviene registrar más compras (crédito) antes del cierre del mes.',
                        'handler'     => Handlers\DeclaracionIvaHandler::class,
                        'parametros'  => [
                            ['key' => 'periodo', 'label' => 'Período a calcular', 'tipo' => 'select', 'default' => 'mes_en_curso',
                             'opciones' => [
                                 'mes_en_curso' => 'Mes en curso (aún abierto, hasta hoy)',
                                 'mes_anterior' => 'Mes anterior (ya cerrado, a declarar)',
                             ],
                             'ayuda' => 'Mes en curso: permite actuar antes del cierre para bajar el valor a pagar. Mes anterior: recordatorio del IVA ya causado que toca declarar.'],
                            ['key' => 'destinatarios', 'label' => 'Correos de destino (opcional)', 'tipo' => 'text', 'default' => '',
                             'ayuda' => 'Uno o varios correos separados por coma. Si se deja vacío, se usa el correo registrado en la empresa.'],
                            ['key' => 'asunto', 'label' => 'Asunto del correo', 'tipo' => 'text', 'default' => 'IVA a pagar {periodo}: {iva_a_pagar}',
                             'ayuda' => 'Etiquetas: {empresa} {periodo} {iva_ventas} {credito_tributario} {credito_anterior} {retenciones} {retenciones_efectuadas} {iva_a_pagar} {saldo_favor} {fecha_limite}.'],
                            ['key' => 'cuerpo', 'label' => 'Mensaje (antes del desglose)', 'tipo' => 'textarea',
                             'default' => "Estimado/a:\n\nHasta hoy, el IVA a pagar de {periodo} es {iva_a_pagar}, con fecha límite {fecha_limite}.\nSi aún está dentro del mes, puede registrar más compras con crédito tributario para reducir este valor.\n\n{empresa}",
                             'ayuda' => 'Texto antes de la tabla de desglose. Mismas etiquetas: {empresa} {periodo} {iva_ventas} {credito_tributario} {credito_anterior} {retenciones} {retenciones_efectuadas} {iva_a_pagar} {saldo_favor} {fecha_limite}. El desglose se agrega automáticamente debajo.'],
                        ],
                    ],
                ],
            ],

            'car_wash' => [
                'label'   => 'Car-Wash',
                'icono'   => 'fa-car',
                'acciones' => [
                    'recordatorio_cita_correo' => [
                        'label'       => 'Recordatorio de próxima cita (Correo)',
                        'descripcion' => 'Envía un correo a los clientes cuyo vehículo tiene la próxima cita (fijada en la orden de Car-Wash) dentro de los días indicados. Cada cita se avisa una sola vez, así que puede programarse a diario. Destinatario: el correo del vehículo o, si no tiene, el del cliente de la orden.',
                        'handler'     => Handlers\CarWashRecordatorioHandler::class,
                        'parametros'  => [
                            ['key' => 'dias_anticipacion', 'label' => 'Avisar con cuántos días de anticipación', 'tipo' => 'number', 'default' => 1,
                             'ayuda' => 'Se avisan las citas que caen entre hoy y hoy + estos días. 0 = solo las citas de hoy.'],
                            ['key' => 'asunto', 'label' => 'Asunto del correo', 'tipo' => 'text', 'default' => \App\Services\modulos\CarWashRecordatorioService::ASUNTO_DEFECTO,
                             'ayuda' => 'Etiquetas: ' . \App\Services\modulos\CarWashRecordatorioService::ETIQUETAS . '.'],
                            ['key' => 'cuerpo', 'label' => 'Mensaje', 'tipo' => 'textarea', 'default' => \App\Services\modulos\CarWashRecordatorioService::MENSAJE_DEFECTO,
                             'ayuda' => 'Etiquetas: ' . \App\Services\modulos\CarWashRecordatorioService::ETIQUETAS . '.'],
                        ],
                    ],
                    'recordatorio_cita_whatsapp' => [
                        'label'       => 'Recordatorio de próxima cita (WhatsApp)',
                        'descripcion' => 'Envía por WhatsApp, con una plantilla aprobada por Meta, el recordatorio de la próxima cita de Car-Wash a los clientes con cita dentro de los días indicados. Cada cita se avisa una sola vez. Teléfono: el del vehículo o, si no tiene, el del cliente.',
                        'handler'     => Handlers\CarWashRecordatorioHandler::class,
                        'parametros'  => [
                            ['key' => 'dias_anticipacion', 'label' => 'Avisar con cuántos días de anticipación', 'tipo' => 'number', 'default' => 1,
                             'ayuda' => 'Se avisan las citas que caen entre hoy y hoy + estos días. 0 = solo las citas de hoy.'],
                            ['key' => 'plantilla_whatsapp', 'label' => 'Plantilla de WhatsApp', 'tipo' => 'select_dinamico', 'fuente' => 'whatsapp_plantillas', 'default' => '',
                             'ayuda' => 'Plantilla aprobada por Meta. Variables del cuerpo, en orden: {{1}} cliente, {{2}} placa, {{3}} fecha de la cita, {{4}} empresa, {{5}} N.° de orden.'],
                        ],
                    ],
                    'recordatorio_cita_correo_whatsapp' => [
                        'label'       => 'Recordatorio de próxima cita (Correo y WhatsApp)',
                        'descripcion' => 'Envía el recordatorio de la próxima cita de Car-Wash por los DOS canales en la misma ejecución: correo (si hay correo) y WhatsApp con plantilla aprobada por Meta (si hay teléfono). Cada cita se avisa una sola vez por canal. Destinatarios: los del vehículo o, si no tiene, los del cliente de la orden.',
                        'handler'     => Handlers\CarWashRecordatorioHandler::class,
                        'parametros'  => [
                            ['key' => 'dias_anticipacion', 'label' => 'Avisar con cuántos días de anticipación', 'tipo' => 'number', 'default' => 1,
                             'ayuda' => 'Se avisan las citas que caen entre hoy y hoy + estos días. 0 = solo las citas de hoy.'],
                            ['key' => 'asunto', 'label' => 'Asunto del correo', 'tipo' => 'text', 'default' => \App\Services\modulos\CarWashRecordatorioService::ASUNTO_DEFECTO,
                             'ayuda' => 'Etiquetas: ' . \App\Services\modulos\CarWashRecordatorioService::ETIQUETAS . '.'],
                            ['key' => 'cuerpo', 'label' => 'Mensaje del correo', 'tipo' => 'textarea', 'default' => \App\Services\modulos\CarWashRecordatorioService::MENSAJE_DEFECTO,
                             'ayuda' => 'Etiquetas: ' . \App\Services\modulos\CarWashRecordatorioService::ETIQUETAS . '.'],
                            ['key' => 'plantilla_whatsapp', 'label' => 'Plantilla de WhatsApp', 'tipo' => 'select_dinamico', 'fuente' => 'whatsapp_plantillas', 'default' => '',
                             'ayuda' => 'Plantilla aprobada por Meta. Variables del cuerpo, en orden: {{1}} cliente, {{2}} placa, {{3}} fecha de la cita, {{4}} empresa, {{5}} N.° de orden.'],
                        ],
                    ],
                    'aviso_mantenimiento_correo' => [
                        'label'       => 'Aviso de próximo mantenimiento (Correo)',
                        'descripcion' => 'Avisa por correo a los clientes cuyo vehículo está por llegar (o ya pasó) al km del próximo cambio de aceite de motor, de caja u otro servicio de mantenimiento. El km de hoy se estima con los km registrados en las órdenes. Un mensaje por vehículo con todos sus servicios por avisar; cada cambio se avisa una vez y, si sigue vencido, se recuerda según lo configurado. Puede programarse a diario. Destinatario: el correo del vehículo o, si no tiene, el del cliente de su última orden.',
                        'handler'     => Handlers\MantenimientoAvisoHandler::class,
                        'parametros'  => array_merge(self::parametrosAvisoMantenimiento(), [
                            ['key' => 'asunto', 'label' => 'Asunto del correo', 'tipo' => 'text', 'default' => \App\Services\modulos\MantenimientoAvisoService::ASUNTO_DEFECTO,
                             'ayuda' => 'Etiquetas: ' . \App\Services\modulos\MantenimientoAvisoService::ETIQUETAS . '.'],
                            ['key' => 'cuerpo', 'label' => 'Mensaje', 'tipo' => 'textarea', 'default' => \App\Services\modulos\MantenimientoAvisoService::MENSAJE_DEFECTO,
                             'ayuda' => 'Etiquetas: ' . \App\Services\modulos\MantenimientoAvisoService::ETIQUETAS . '. {servicios} es la lista de servicios por avisar con su km.'],
                        ]),
                    ],
                    'aviso_mantenimiento_whatsapp' => [
                        'label'       => 'Aviso de próximo mantenimiento (WhatsApp)',
                        'descripcion' => 'Avisa por WhatsApp, con una plantilla aprobada por Meta, a los clientes cuyo vehículo está por llegar (o ya pasó) al km del próximo cambio de aceite u otro servicio de mantenimiento. Un mensaje por vehículo; cada cambio se avisa una vez y, si sigue vencido, se recuerda según lo configurado. Teléfono: el del vehículo o, si no tiene, el del cliente de su última orden.',
                        'handler'     => Handlers\MantenimientoAvisoHandler::class,
                        'parametros'  => array_merge(self::parametrosAvisoMantenimiento(), [
                            ['key' => 'plantilla_whatsapp', 'label' => 'Plantilla de WhatsApp', 'tipo' => 'select_dinamico', 'fuente' => 'whatsapp_plantillas', 'default' => '',
                             'ayuda' => 'Plantilla aprobada por Meta. Variables del cuerpo, en orden: {{1}} cliente, {{2}} placa, {{3}} servicios con su km (p. ej. «Aceite de motor a los 85.000 km»), {{4}} empresa, {{5}} km estimado de hoy. El cuerpo no puede terminar en una variable.'],
                        ]),
                    ],
                    'aviso_mantenimiento_correo_whatsapp' => [
                        'label'       => 'Aviso de próximo mantenimiento (Correo y WhatsApp)',
                        'descripcion' => 'Envía el aviso de próximo mantenimiento por los DOS canales en la misma ejecución: correo (si hay correo) y WhatsApp con plantilla aprobada por Meta (si hay teléfono). Cada canal lleva su propio control de lo ya avisado.',
                        'handler'     => Handlers\MantenimientoAvisoHandler::class,
                        'parametros'  => array_merge(self::parametrosAvisoMantenimiento(), [
                            ['key' => 'asunto', 'label' => 'Asunto del correo', 'tipo' => 'text', 'default' => \App\Services\modulos\MantenimientoAvisoService::ASUNTO_DEFECTO,
                             'ayuda' => 'Etiquetas: ' . \App\Services\modulos\MantenimientoAvisoService::ETIQUETAS . '.'],
                            ['key' => 'cuerpo', 'label' => 'Mensaje del correo', 'tipo' => 'textarea', 'default' => \App\Services\modulos\MantenimientoAvisoService::MENSAJE_DEFECTO,
                             'ayuda' => 'Etiquetas: ' . \App\Services\modulos\MantenimientoAvisoService::ETIQUETAS . '.'],
                            ['key' => 'plantilla_whatsapp', 'label' => 'Plantilla de WhatsApp', 'tipo' => 'select_dinamico', 'fuente' => 'whatsapp_plantillas', 'default' => '',
                             'ayuda' => 'Variables del cuerpo, en orden: {{1}} cliente, {{2}} placa, {{3}} servicios con su km, {{4}} empresa, {{5}} km estimado de hoy.'],
                        ]),
                    ],
                ],
            ],

            'cuentas_por_cobrar' => [
                'label'   => 'Cuentas por cobrar',
                'icono'   => 'fa-hand-holding-usd',
                'acciones' => [
                    'enviar_estado_correo' => [
                        'label'       => 'Enviar estado de cuenta (Correo)',
                        'descripcion' => 'Envía por correo a cada cliente con saldo pendiente su estado de cuenta, en el nivel de detalle elegido (total, por factura o por línea).',
                        'handler'     => Handlers\CuentasPorCobrarHandler::class,
                        'parametros'  => [
                            ['key' => 'nivel_detalle', 'label' => 'Nivel de detalle', 'tipo' => 'select', 'default' => 'por_factura',
                             'opciones' => [
                                 'total_vencido' => 'Total por cobrar vencido',
                                 'total_general' => 'Total por cobrar general',
                                 'por_factura'   => 'Detallado por cada factura',
                                 'por_linea'     => 'Detallado por cada línea de factura',
                             ],
                             'ayuda' => 'Define qué se incluye en el correo: solo el total, o el detalle por factura / por línea.'],
                            ['key' => 'solo_vencidas', 'label' => 'Considerar solo facturas vencidas', 'tipo' => 'checkbox', 'default' => true,
                             'ayuda' => 'Si está activo, solo se toman en cuenta las facturas ya vencidas (no se avisa por facturas dentro del plazo de crédito).'],
                            ['key' => 'dias_min_vencido', 'label' => 'Mínimo de días vencido', 'tipo' => 'number', 'default' => 0,
                             'ayuda' => 'Incluir solo facturas con al menos estos días de vencidas. 0 = sin mínimo.'],
                            ['key' => 'asunto', 'label' => 'Asunto del correo', 'tipo' => 'text', 'default' => 'Estado de cuenta - {empresa}',
                             'ayuda' => 'Etiquetas: {cliente} {empresa} {total_general} {total_vencido} {num_facturas}.'],
                            ['key' => 'cuerpo', 'label' => 'Mensaje (antes del detalle)', 'tipo' => 'textarea',
                             'default' => "Estimado/a {cliente}:\n\nLe compartimos el detalle de su estado de cuenta.\nTotal pendiente: {total_general}\nTotal vencido: {total_vencido}\n\nAgradecemos su pronto pago.\n{empresa}",
                             'ayuda' => 'Texto que va antes de la tabla de detalle. Etiquetas: {cliente} {empresa} {total_general} {total_vencido} {num_facturas}. El detalle se agrega automáticamente debajo según el nivel elegido.'],
                        ],
                    ],
                    'enviar_estado_whatsapp' => [
                        'label'       => 'Enviar estado de cuenta (WhatsApp)',
                        'descripcion' => 'Envía por WhatsApp a cada cliente con saldo pendiente, usando una plantilla aprobada por Meta.',
                        'handler'     => Handlers\CuentasPorCobrarHandler::class,
                        'parametros'  => [
                            ['key' => 'plantilla_whatsapp', 'label' => 'Plantilla de WhatsApp', 'tipo' => 'select_dinamico', 'fuente' => 'whatsapp_plantillas', 'default' => '',
                             'ayuda' => 'Plantilla aprobada por Meta.'],
                            ['key' => 'solo_vencidas', 'label' => 'Considerar solo facturas vencidas', 'tipo' => 'checkbox', 'default' => true,
                             'ayuda' => 'Si está activo, solo se toman en cuenta las facturas ya vencidas.'],
                            ['key' => 'dias_min_vencido', 'label' => 'Mínimo de días vencido', 'tipo' => 'number', 'default' => 0,
                             'ayuda' => 'Incluir solo facturas con al menos estos días de vencidas. 0 = sin mínimo.'],
                            ['key' => 'nivel_detalle_pdf', 'label' => 'Detalle del PDF adjunto', 'tipo' => 'select', 'default' => 'por_factura',
                             'opciones' => [
                                 'por_factura' => 'Detallado por cada factura',
                                 'por_linea'   => 'Detallado por cada línea de factura',
                             ],
                             'ayuda' => 'Solo aplica si la plantilla seleccionada lleva un documento (PDF) adjunto. Define el detalle del PDF generado.'],
                        ],
                    ],
                ],
            ],

            'roles_pago' => [
                'label'   => 'Roles de pago',
                'icono'   => 'fa-money-check-alt',
                'acciones' => [
                    'generar_mensual' => [
                        'label'       => 'Generar rol mensual',
                        'descripcion' => 'Seleccione el día que desea generar el rol de pagos.',
                        'handler'     => Handlers\RolesPagoHandler::class,
                        'parametros'  => [
                            ['key' => 'periodo', 'label' => 'Período a generar', 'tipo' => 'select', 'default' => 'mes_anterior',
                             'opciones' => [
                                 'mes_anterior' => 'Mes anterior (recomendado: ya cerrado)',
                                 'mes_en_curso' => 'Mes en curso',
                             ],
                             'ayuda' => 'Mes anterior: ejecútela a inicios de mes para generar la nómina del mes que acaba de cerrar. Mes en curso: para generarla antes de que termine el mes.'],
                        ],
                    ],
                    'generar_quincena' => [
                        'label'       => 'Generar quincena',
                        'descripcion' => 'Seleccione qué día quiere generar la quincena en la parte de abajo.',
                        'handler'     => Handlers\RolesPagoHandler::class,
                        'parametros'  => [],
                    ],
                    'generar_semanal' => [
                        'label'       => 'Generar semana',
                        'descripcion' => 'Seleccione cuando quiere que se genere más abajo. (solo se puede generar hasta 3 veces por mes)',
                        'handler'     => Handlers\RolesPagoHandler::class,
                        'parametros'  => [],
                    ],
                ],
            ],

            'suscripciones' => [
                'label'   => 'Suscripciones',
                'icono'   => 'fa-repeat',
                'acciones' => [
                    'generar_facturacion' => [
                        'label'       => 'Generar facturación',
                        'descripcion' => 'Genera las facturas (en borrador) de las suscripciones con períodos vencidos. El envío al SRI y por correo lo realizan las automatizaciones de Facturas de venta.',
                        'handler'     => Handlers\SuscripcionesHandler::class,
                        'parametros'  => [
                            ['key' => 'id_punto_emision', 'label' => 'Serie (punto de emisión)', 'tipo' => 'select_dinamico', 'fuente' => 'series', 'default' => '',
                             'ayuda' => 'Serie con la que se emitirán las facturas de las suscripciones.'],
                            ['key' => 'texto_item', 'label' => 'Texto adicional en cada ítem (opcional)', 'tipo' => 'text', 'default' => '',
                             'ayuda' => 'Se agrega en cada producto. Etiquetas: {mes} {MES} {mes_num} {anio} {mes_anio} {fecha} {anio_mes} {anio_mes_fin} {fecha_fin}. Período anterior: {mes_ant} {mes_anio_ant} {anio_mes_ant}. Ej: "Servicio {mes_anio}".'],
                            ['key' => 'info_concepto', 'label' => 'Concepto de info. adicional (opcional)', 'tipo' => 'text', 'default' => '',
                             'ayuda' => 'Nombre del campo en información adicional. Acepta las mismas etiquetas. Ej: "Período".'],
                            ['key' => 'info_detalle', 'label' => 'Detalle de info. adicional (opcional)', 'tipo' => 'text', 'default' => '',
                             'ayuda' => 'Valor de la info. adicional. Para rango de fechas: "{anio_mes} a {anio_mes_fin}" → "2026-06 a 2027-05". Para mensual: "{mes_anio}" → "junio 2026". Requiere también el concepto.'],
                            ['key' => 'por_periodicidad', 'label' => 'Personalización por periodicidad (opcional)', 'tipo' => 'grupo_periodicidad', 'default' => [],
                             'ayuda' => 'Sobrescribe texto ítem, concepto y detalle para una periodicidad específica. Lo que deje vacío usará el valor general de arriba.'],
                        ],
                    ],
                    'devengar_ingresos' => [
                        'label'       => 'Devengar ingresos del mes',
                        'descripcion' => 'NO hace falta programarla: el sistema ya devenga solo, todos los días, en todas las empresas (asiento NIIF 15 que pasa al ingreso lo diferido de los meses cumplidos y provisiona el mes caído). Esta acción solo sirve para forzar una corrida en un horario propio; correrla de más no duplica nada.',
                        'handler'     => Handlers\SuscripcionesHandler::class,
                        'parametros'  => [],
                    ],
                    'cobrar_suscripciones_nuvei' => [
                        'label'       => 'Cobrar suscripciones (Nuvei)',
                        'descripcion' => 'Cobra con la tarjeta guardada (Nuvei) los períodos ya generados que quedaron pendientes de cobro. Si el cobro es aprobado, registra el Ingreso (con su asiento contable) y avisa al cliente. Si es rechazado, avisa al cliente y a la empresa, y reintenta en las próximas corridas hasta el tope de intentos.',
                        'handler'     => Handlers\SuscripcionesHandler::class,
                        'parametros'  => [
                            ['key' => 'max_intentos', 'label' => 'Máximo de intentos', 'tipo' => 'number', 'default' => 3,
                             'ayuda' => 'Número de días/corridas que se reintenta un cobro rechazado antes de marcarlo como fallido definitivo. Ejecute esta automatización todos los días para que los reintentos ocurran automáticamente.'],
                        ],
                    ],
                    'enviar_aviso_vencimiento' => [
                        'label'       => 'Enviar aviso de vencimiento (Correo)',
                        'descripcion' => 'Envía un correo a los clientes cuya suscripción vence en exactamente N días. Usa el correo configurado en la empresa.',
                        'handler'     => Handlers\SuscripcionesHandler::class,
                        'parametros'  => [
                            ['key' => 'dias_antes', 'label' => 'Avisar con anticipación (días)', 'tipo' => 'number', 'default' => 5,
                             'ayuda' => 'Se avisa cuando falten EXACTAMENTE estos días para el vencimiento (próximo cobro). Ej: 5 = se envía el correo el día en que falten 5 días. Para que no se pierdan avisos, ejecute esta automatización todos los días.'],
                            ['key' => 'asunto', 'label' => 'Asunto del correo', 'tipo' => 'text', 'default' => 'Su suscripción vence el {fecha_vencimiento}',
                             'ayuda' => 'Etiquetas disponibles: {cliente} {empresa} {fecha_vencimiento} {dias} {periodicidad}.'],
                            ['key' => 'cuerpo', 'label' => 'Cuerpo del correo', 'tipo' => 'textarea', 'default' => "Estimado/a {cliente}:\n\nLe recordamos que su suscripción {periodicidad} vence el {fecha_vencimiento} (faltan {dias} día(s)).\n\nGracias por su preferencia.\n{empresa}",
                             'ayuda' => 'Texto del mensaje. Mismas etiquetas: {cliente} {empresa} {fecha_vencimiento} {dias} {periodicidad}. Los saltos de línea se respetan en el correo.'],
                        ],
                    ],
                    'enviar_aviso_vencimiento_whatsapp' => [
                        'label'       => 'Enviar aviso de vencimiento (WhatsApp)',
                        'descripcion' => 'Envía un WhatsApp a los clientes cuya suscripción vence en exactamente N días, usando una plantilla aprobada por Meta. El mensaje lo define la plantilla; sus variables se rellenan automáticamente EN ESTE ORDEN: {{1}}=cliente, {{2}}=fecha de vencimiento, {{3}}=días, {{4}}=periodicidad, {{5}}=empresa.',
                        'handler'     => Handlers\SuscripcionesHandler::class,
                        'parametros'  => [
                            ['key' => 'dias_antes', 'label' => 'Avisar con anticipación (días)', 'tipo' => 'number', 'default' => 5,
                             'ayuda' => 'Se avisa cuando falten EXACTAMENTE estos días para el vencimiento. Ejecute la automatización todos los días para no perder avisos.'],
                            ['key' => 'plantilla_whatsapp', 'label' => 'Plantilla de WhatsApp', 'tipo' => 'select_dinamico', 'fuente' => 'whatsapp_plantillas', 'default' => '',
                             'ayuda' => 'Plantilla aprobada por Meta. El mensaje se define en la plantilla (módulo Plantillas WhatsApp). Las variables {{1}}..{{5}} se rellenan solas en el orden: cliente, fecha de vencimiento, días, periodicidad, empresa.'],
                        ],
                    ],
                ],
            ],

        ];

        return self::$catalogo;
    }

    // ── Mapa tabla por módulo ─────────────────────────────────────────────────
    public static array $tablasPorModulo = [
        'facturas_venta'        => ['tabla' => 'ventas_cabecera',           'tipo_doc' => '01'],
        'retenciones_compras'   => ['tabla' => 'retencion_compra_cabecera', 'tipo_doc' => '07'],
        'notas_credito'         => ['tabla' => 'notas_credito_cabecera',    'tipo_doc' => '04'],
        'liquidaciones_compras' => ['tabla' => 'liquidaciones_cabecera',    'tipo_doc' => '03'],
        'guias_remision'        => ['tabla' => 'guias_remision_cabecera',   'tipo_doc' => '06'],
    ];

    // ── API pública ───────────────────────────────────────────────────────────

    public static function crear(string $modulo, string $accion): BaseHandler
    {
        $config = self::getCatalogo()[$modulo]['acciones'][$accion] ?? null;
        if ($config === null) {
            throw new \RuntimeException("Acción '{$accion}' del módulo '{$modulo}' no está registrada.");
        }
        return new ($config['handler'])($modulo, $accion);
    }

    public static function getModulosDisponibles(): array
    {
        return array_map(
            fn($key, $m) => ['key' => $key, 'label' => $m['label'], 'icono' => $m['icono'], 'oculto' => !empty($m['oculto'])],
            array_keys(self::getCatalogo()),
            self::getCatalogo()
        );
    }

    /** true si el módulo no se ofrece para tareas nuevas (su handler todavía no lo procesa). */
    public static function estaOculto(string $modulo): bool
    {
        return !empty(self::getCatalogo()[$modulo]['oculto']);
    }

    public static function getAccionesPorModulo(string $modulo): array
    {
        $acciones = self::getCatalogo()[$modulo]['acciones'] ?? [];
        return array_map(
            fn($key, $a) => ['key' => $key, 'label' => $a['label'], 'descripcion' => $a['descripcion']],
            array_keys($acciones),
            $acciones
        );
    }

    public static function getParametrosPorAccion(string $modulo, string $accion): array
    {
        return self::getCatalogo()[$modulo]['acciones'][$accion]['parametros'] ?? [];
    }

    public static function getConfigTabla(string $modulo): ?array
    {
        return self::$tablasPorModulo[$modulo] ?? null;
    }
}
