<?php

declare(strict_types=1);

namespace App\Helpers;

/**
 * Ayuda «Cómo funciona» de la tarjeta «Configuración para: …» de Configuración Contable,
 * una por tipo de asiento (el valor del selector tipoAsientoSelector).
 *
 * La vista dibuja todos los paneles ocultos (paneles()) y el JS deja visible el del tipo
 * elegido (ASIENTOPROG_mostrarAyuda en configuracion_contable_modal.js); un tipo sin entrada
 * aquí muestra la ayuda '_general'.
 *
 * Los textos son HTML escrito aquí (no entrada de usuario): <b>, <i> y nada más. Cada entrada:
 *  - 'intro'  párrafo inicial.
 *  - 'titulo' (opcional) encabezado de la lista.
 *  - 'puntos' (opcional) lista de viñetas.
 *  - 'nota'   (opcional) párrafo final.
 * Al cambiar cómo contabiliza un tipo, actualizar su texto y el manual
 * docs/manual/modulos/configuracion-contable.md.
 */
final class AyudaConfiguracionContable
{
    public const CATALOGO = [
        '_general' => [
            'intro' => 'La pestaña <b>General</b> es la base: una cuenta por cada concepto del asiento. Sin esas cuentas, los documentos de este tipo no generan asiento.',
            'nota'  => 'Las columnas <b>Debe / Haber</b> indican la naturaleza de cada cuenta, y el buscador de cada campo solo ofrece cuentas de esa naturaleza.',
        ],

        'ventas_factura' => [
            'intro'  => 'Cuentas del asiento de cada <b>factura de venta</b> y de sus <b>notas de crédito</b> (usan la misma configuración). La pestaña <b>General</b> es la base obligatoria; sobre ella se crean reglas por Cliente, Producto, Categoría, Marca o Tipo de Producción.',
            'titulo' => 'Cómo decide el sistema la cuenta (cascada):',
            'puntos' => [
                '<b>1. Cliente</b>: si el cliente tiene reglas, <b>todo el documento</b> usa sus cuentas; lo que no le configuraste pasa directo a General.',
                '<b>2. Producto → Categoría → Marca</b>: si el cliente no tiene reglas, cada línea usa la cuenta de su producto; si no, la de su categoría; si no, la de su marca. Cuenta por cobrar, Subtotal, Costo, Inventario e ICE pueden quedar repartidos en varias líneas del asiento.',
                '<b>3. Tipo de Producción (Bien / Servicio)</b>: para las líneas que no resolvieron en el paso 2.',
                '<b>4. General</b>: todo lo que no resolvió un nivel anterior.',
            ],
            'nota'   => '<b>Costo de Ventas e Inventario</b> se resuelven siempre por línea, aunque el cliente tenga reglas (salvo que el propio cliente los tenga configurados); si no hay cuenta de costo, el asiento sale sin costo. <b>Propina</b> sale siempre del Cliente o de la General. El <b>IVA por tarifa</b> tiene su propia cascada: cliente → producto → categoría → marca → general.',
        ],

        'recibos_venta' => [
            'intro'  => 'Cuentas del asiento de cada <b>recibo de venta</b>. Es una configuración <b>propia</b>, separada de Facturas de Venta: si se deja vacía, los recibos <b>no generan asiento</b>. Para usar las mismas cuentas de Facturas, pulse <b>Copiar configuración de Facturas de Venta</b>.',
            'titulo' => 'Cómo decide el sistema la cuenta (cascada):',
            'puntos' => [
                '<b>1. Cliente</b>: si el cliente tiene reglas en Recibos, <b>todo el recibo</b> usa sus cuentas; lo que no le configuraste pasa a General.',
                '<b>2. Producto → Categoría → Marca</b>: si el cliente no tiene reglas, cada línea usa la cuenta de su producto, categoría o marca.',
                '<b>3. Tipo de Producción (Bien / Servicio)</b>: para las líneas que no resolvieron en el paso 2.',
                '<b>4. General</b>: todo lo que no resolvió un nivel anterior.',
            ],
            'nota'   => 'Las reglas que un cliente o producto tenga en <i>Ventas con Factura</i> no se usan aquí. <b>Costo de Ventas e Inventario</b> se resuelven siempre por línea; el <b>IVA por tarifa</b> tiene su propia cascada.',
        ],

        'adquisiciones_compras' => [
            'intro'  => 'Cuentas del asiento de cada <b>compra</b> y <b>liquidación de compra</b>. La pestaña <b>General</b> es la base obligatoria; sobre ella se crean reglas por Proveedor, Ítem de compra, Categoría o Marca.',
            'titulo' => 'Cómo decide el sistema la cuenta (cascada):',
            'puntos' => [
                '<b>1. Proveedor</b>: si el proveedor tiene reglas, <b>toda la compra</b> usa sus cuentas; lo que no le configuraste pasa a General. Use <b>Sugerencias</b> para copiar cuentas de un proveedor al que se le compra lo mismo.',
                '<b>2. Ítem de compra → Categoría → Marca</b>: si el proveedor no tiene reglas, cada línea usa la cuenta de su ítem (por la descripción), su categoría o su marca.',
                '<b>3. General</b>: todo lo que no resolvió un nivel anterior.',
            ],
            'nota'   => 'El <b>IVA por tarifa</b> admite cuentas de activo (crédito tributario) o de <b>gasto</b>, si ese IVA no se recupera; eso solo cambia el asiento, no la Declaración de IVA ni el ATS. El ICE no se reparte por línea.',
        ],

        'nomina' => [
            'intro'  => 'Cuentas del asiento del <b>rol de pagos mensual</b> (las quincenas y semanas se netean en el mensual). La pestaña <b>General</b> define la cuenta de cada concepto del rol: sueldos, horas extra, aporte patronal, IESS por pagar, provisiones, préstamos, sueldos por pagar…',
            'titulo' => 'Cómo se arma el asiento:',
            'puntos' => [
                '<b>Reglas por Empleado</b>: un empleado con cuentas personalizadas usa las suyas y, en los conceptos que no personalizó, la General. <b>Siempre genera su propio asiento</b>. También se editan en la pestaña <b>Contable</b> de su ficha.',
                '<b>Empleados con la General</b>: salen en <b>un solo asiento para todos</b> o en <b>uno por cada empleado</b>, según la opción de arriba de las cuentas.',
                '<b>Conceptos opcionales</b>: los préstamos (quirografario, hipotecario, empresa) caen en <i>Descuentos</i> si no tienen cuenta; los fondos de reserva pagados en rol y los décimos mensualizados, en el gasto de su beneficio.',
            ],
            'nota'   => 'El asiento debe cuadrar con el rol (ingresos + aporte patronal + provisiones = Debe; líquido a recibir = Sueldos por Pagar); si no cuadra, no se guarda.',
        ],

        'retenciones_venta' => [
            'intro'  => 'Cuenta de cada <b>código de retención</b> (renta e IVA) de las retenciones que <b>le hicieron</b> a la empresa sus clientes. La lista muestra los códigos que la empresa ya usó, más los que ya tienen cuenta.',
            'puntos' => [
                'Los de <b>renta</b> se identifican por su código ATS (312, 323…); los de <b>IVA</b>, por el código del comprobante (1, 2, 3, 9, 10…).',
                'Una fila en rojo <i>No existe en el catálogo de retenciones SRI</i> no admite cuenta: corrija el código en el documento (los números son enlaces) o agréguelo al catálogo. Mientras tanto, esa línea no entra al asiento.',
            ],
        ],

        'retenciones_compra' => [
            'intro'  => 'Cuenta de cada <b>código de retención</b> (renta e IVA) de las retenciones que la empresa <b>hace</b> a sus proveedores. La lista muestra los códigos que la empresa ya usó, más los que ya tienen cuenta.',
            'puntos' => [
                'Los de <b>renta</b> se identifican por su código ATS (312, 3440…); los de <b>IVA</b>, por el código del comprobante (1, 2, 3, 9, 10…).',
                'Una fila en rojo <i>No existe en el catálogo de retenciones SRI</i> no admite cuenta: corrija el código en el documento (los números son enlaces) o agréguelo al catálogo. Mientras tanto, esa línea no entra al asiento.',
            ],
        ],

        'factura_reembolso' => [
            'intro'  => 'Cuentas del asiento de cada <b>factura de reembolso</b>, que se contabiliza cuando el SRI la autoriza. Se configuran solo en <b>General</b>.',
            'puntos' => [
                '<b>Cuenta por cobrar al cliente</b> (Debe): el total de la factura.',
                '<b>Reembolso a terceros</b> (Haber, cuenta puente): la base y el IVA de los gastos que se reembolsan.',
                '<b>Ingresos por honorarios</b> e <b>IVA en ventas</b> (Haber): las líneas propias de la empresa (no reembolsables).',
            ],
            'nota'   => 'Sin cuenta por cobrar o de ingresos, se usan las de <i>Ventas con Factura</i>. La cuenta <b>Reembolso a terceros</b> no tiene respaldo: sin ella el asiento no se genera. El IVA usa la cuenta del cliente si la tiene.',
        ],

        'consignacion_venta' => [
            'intro'  => 'Cuentas del asiento de cada <b>consignación de venta</b>: no es una venta, solo traslada la mercadería a costo (del kardex). Se configuran solo en <b>General</b>.',
            'puntos' => [
                '<b>Mercadería en consignación</b> (Debe) e <b>Inventario</b> (Haber).',
                'Las mismas cuentas, al revés, sirven para la <b>facturación</b> de la consignación, los <b>retornos</b> y los <b>cambios de producto</b>.',
            ],
            'nota'   => 'Sin cuenta de Inventario se usa la de <i>Ventas con Factura</i>. <b>Mercadería en consignación</b> no tiene respaldo: sin ella el asiento queda pendiente y se genera al configurarla. Sin costo no hay asiento.',
        ],

        'adquisiciones_importacion' => [
            'intro'  => 'Cuentas del asiento de la <b>nacionalización de cada importación</b>. Se configuran solo en <b>General</b>: no se usan las reglas por proveedor ni por producto de Compras.',
            'puntos' => [
                '<b>Debe</b>: Inventario (o Materia Prima y Producto Terminado), IVA de importación, ISD y otros gastos.',
                '<b>Haber</b>: Cuenta por pagar al proveedor del exterior, Tributos aduaneros por pagar y la reclasificación de gastos ya facturados.',
                'El reparto entre <b>Materia Prima</b> y <b>Producto Terminado</b> solo se hace si las dos tienen cuenta; si falta una, todo va a Inventario.',
            ],
            'nota'   => 'Si falta una cuenta con valor, la importación se nacionaliza igual pero sin asiento; se genera al configurarla.',
        ],

        'ingresos_egresos' => [
            'intro'  => 'Cuenta de cada <b>opción de ingreso y de egreso</b> (los conceptos del módulo <i>Opciones de Ingreso/Egreso</i>): es la contrapartida del movimiento, al Haber en un ingreso y al Debe en un egreso.',
            'puntos' => [
                'La cuenta configurada aquí manda sobre la que tenga la opción en su propio módulo. Si una línea del documento trae su propia cuenta, esa manda para esa línea.',
                'Las opciones que cobran o pagan un documento (factura, recibo, reembolso, compra, liquidación) usan la <b>cuenta por cobrar o por pagar</b> de ese documento (la del cliente o proveedor, o la General).',
                'Una opción marcada para Ingresos y Egresos sale en los dos bloques: al asignarle cuenta en uno, el sistema ofrece aplicar la misma en el otro.',
            ],
            'nota'   => 'Si una opción usada no tiene cuenta, el asiento no se genera y aparece como pendiente con el nombre del concepto.',
        ],

        'cobros_pagos' => [
            'intro'  => 'Cuenta de cada <b>forma de cobro y de pago</b> (banco, caja, tarjeta…): es la parte de dinero del asiento, al Debe en un ingreso y al Haber en un egreso. Es la misma configuración que se ve en <i>Formas de Cobros y Pagos</i>.',
            'puntos' => [
                'La cuenta configurada aquí manda sobre la que tenga la forma en su propio módulo.',
                'Una forma que aplica en <b>Ambas</b> sale en los dos bloques: al asignarle cuenta en uno, el sistema ofrece aplicar la misma en el otro.',
                '<b>Cheques posfechados</b> (opcional): con estas cuentas, un cheque con fecha futura va a la cuenta puente hasta registrar su Fecha Banco en Conciliación Bancaria; sin ellas, va a la cuenta de la forma.',
            ],
            'nota'   => 'Si una forma usada no tiene cuenta, el asiento no cuadra y no se genera; el aviso nombra la forma.',
        ],

        'activos_fijos_alta' => [
            'intro'  => 'Asiento del <b>alta manual</b> de un activo fijo (el que viene de una compra se contabiliza con la compra).',
            'puntos' => [
                '<b>Debe</b>: la cuenta de activo configurada en el propio activo.',
                '<b>Haber</b>: la contrapartida del propio activo y, si no la tiene, la <b>Contrapartida del alta</b> de esta configuración General.',
            ],
            'nota'   => 'Sin contrapartida en ninguno de los dos, el alta queda sin asiento hasta completar la configuración.',
        ],

        'activos_fijos_depreciacion' => [
            'intro'  => 'Asiento de la <b>depreciación mensual</b> (uno por lote). Las cuentas salen de <b>cada activo</b> (gasto por depreciación al Debe y depreciación acumulada al Haber), no de esta pantalla: la categoría solo las propone y el activo manda.',
            'nota'   => 'Aquí solo se configura la cuenta de <b>Ajuste por redondeo</b>.',
        ],

        'ajuste_inventario' => [
            'intro'  => 'Cuentas del asiento de cada <b>ajuste de inventario</b> (entrada o salida del módulo Inventario), a costo. Se configuran solo en <b>General</b>.',
            'puntos' => [
                '<b>Inventario</b>: sube con una entrada y baja con una salida. Vacía, usa la de Inventario de <i>Ventas con Factura</i>.',
                '<b>Sobrante de inventario</b>: contrapartida de las entradas (normalmente otros ingresos).',
                '<b>Faltante / merma de inventario</b>: contrapartida de las salidas (normalmente gasto).',
            ],
            'nota'   => 'Mientras falte una cuenta, los ajustes se guardan sin asiento y aparecen en el aviso de asientos pendientes; al configurarla se contabilizan solos.',
        ],

        'cierre_ejercicio' => [
            'intro'  => 'Cuentas de patrimonio que usa el módulo <b>Cierre del Ejercicio</b>. Se configuran solo en <b>General</b>.',
            'puntos' => [
                '<b>Utilidad / Pérdida del Ejercicio</b>: el asiento de cierre (31-12) manda ahí el resultado del año, según su signo. El balance también muestra ahí el resultado del año en curso.',
                '<b>Utilidades / Pérdidas Acumuladas</b>: el asiento de apertura (01-01) traslada ahí el resultado del año cerrado. Deben ser distintas de las del ejercicio.',
            ],
            'nota'   => 'Si configura una sola cuenta de cada par, se usa para los dos signos.',
        ],

        'suscripciones_devengo' => [
            'intro'  => 'Cuentas para las suscripciones que reconocen el ingreso <b>durante el período</b>. Se configuran solo en <b>General</b>.',
            'puntos' => [
                '<b>Ingresos diferidos por suscripciones</b> (pasivo): la parte cobrada por adelantado de meses que aún no se prestan; el devengo mensual la pasa a la cuenta de ingreso de cada servicio.',
                '<b>Ingresos devengados por facturar</b> (activo): el servicio ya prestado que aún no se factura; la factura del período lo cancela.',
            ],
            'nota'   => 'Si una factura tiene ingreso diferido y falta la cuenta, su asiento no se genera y aparece en el aviso de asientos pendientes.',
        ],

        'produccion' => [
            'intro'  => 'Cuentas de los asientos de las <b>órdenes de producción</b> (prefijo <b>PR-</b>). Se configuran solo en <b>General</b>.',
            'puntos' => [
                '<b>Obligatorias</b>: Inventario de materia prima (sale con cada consumo), Productos en proceso (recibe los consumos y se salda al cerrar) e Inventario de producto terminado (entra al cerrar, al costo real).',
                '<b>Según el caso</b>: Mano de obra aplicada, Costos indirectos aplicados y Merma anormal.',
                'Si un insumo o un producto fabricado tiene su propia <b>cuenta de inventario</b> en Productos, se usa esa en lugar de la de materia prima o producto terminado.',
            ],
            'nota'   => 'Mientras falte una cuenta obligatoria, las órdenes cerradas quedan pendientes y se contabilizan solas al configurarla.',
        ],
    ];

    /** Todos los paneles de ayuda, ocultos (el JS muestra el del tipo elegido). */
    public static function paneles(): string
    {
        $html = '';
        foreach (self::CATALOGO as $tipo => $a) {
            $html .= self::panel((string) $tipo, $a);
        }
        return $html;
    }

    private static function panel(string $tipo, array $a): string
    {
        $h = '<div class="cc-ayuda-tipo text-muted mt-2 pt-2 border-top" data-tipo="' . htmlspecialchars($tipo, ENT_QUOTES) . '"'
           . ' style="display:none; font-size:0.72rem; line-height:1.55;">'
           . '<span class="fw-bold text-dark"><i class="bi bi-info-circle me-1"></i>Cómo funciona:</span> '
           . $a['intro'];
        if (!empty($a['titulo'])) {
            $h .= '<div class="fw-bold text-dark mt-1">' . $a['titulo'] . '</div>';
        }
        if (!empty($a['puntos'])) {
            $h .= '<ul class="mb-1 mt-1 ps-3">';
            foreach ($a['puntos'] as $p) {
                $h .= '<li>' . $p . '</li>';
            }
            $h .= '</ul>';
        }
        if (!empty($a['nota'])) {
            $h .= '<div class="mt-1">' . $a['nota'] . '</div>';
        }
        return $h . '</div>';
    }
}
