---
titulo: Mis Finanzas
resumen: Anote lo que gana, gasta y debe. El sistema le dice cómo está, qué valores ajustar y qué pasaría si hace un gasto nuevo. Solo usted ve su información.
categoria: Finanzas personales
ruta_modulo: modulos/mis-finanzas
tipo: modulo
visibilidad: todos
etiquetas: finanzas personales, mis finanzas, planificador financiero, presupuesto personal, presupuesto familiar, gastos personales, mis gastos, mis ingresos, sueldo, deudas, prestamos personales, tarjeta de credito, compra a cuotas, diferido, puedo comprar, me alcanza, no me alcanza la plata, ahorro, fondo de emergencia, semaforo financiero, salir de deudas, que deuda pagar primero, refinanciar, simulador de compra, privacidad
version: 1.0
orden: 1
estado: activo
---

**Mis Finanzas** es para su dinero, no para el de la empresa. Usted anota lo que recibe, gasta y debe, y el
sistema le dice cómo está, qué puede mejorar y qué pasaría si hace un gasto nuevo.

## Quién puede ver mi información

**Solo usted.** Ni el administrador de la empresa ni el superadministrador ven sus finanzas en el sistema. El
historial de acciones guarda que hubo un registro, pero no los valores ni las descripciones.

Sus datos son los mismos aunque cambie de empresa. Para abrir el módulo necesita tener el permiso en la
empresa que está usando.

## Cómo se empieza

No hay que configurar nada ni llenar meses anteriores: anote **de hoy en adelante**.

1. Presione **+ Ingreso** o **- Gasto**.
2. Escriba el valor y elija de dónde viene o en qué lo gastó.
3. Si ocurre todos los meses (sueldo, arriendo), marque **Se repite cada mes**.

Todo se recalcula con cada registro, también si corrige, elimina o anota algo con fecha pasada.

## Qué muestra Mi situación

| Lo que ha registrado | Qué muestra |
|---|---|
| Solo gastos | Cuánto lleva gastado. Sin semáforo, hasta que anote un ingreso |
| Primer mes con ingresos y gastos | Semáforo y valores sugeridos **preliminares** |
| Un mes completo o más | Semáforo y valores sugeridos con el promedio de sus meses |

- **Su mes**: lo que entra, lo que sale y cuánto puede gastar hasta fin de mes. Incluye lo que falta por
  recibir y por pagar.
- **Por confirmar**: sueldos, gastos fijos y cuotas que tocan. Presione **Ya lo pagué** o **Ya lo recibí** y
  corrija el valor si fue distinto. Si ese mes no ocurrió, use **Este mes no**. Mientras no lo confirme, el
  sistema supone que sí ocurre.

## Cómo se calcula el semáforo

| | Verde | Amarillo | Rojo |
|---|---|---|---|
| Lo que le queda de lo que gana | 10 % o más | De 0 a 10 % | Gasta más de lo que gana |
| Lo que se va en cuotas y tarjetas | Hasta 30 % | De 30 a 40 % | Más de 40 % |
| Ahorros para emergencias | 3 meses de gastos o más | De 1 a 3 meses | Menos de 1 mes |

Manda el peor de los tres. Los ahorros solo cuentan si los anota.

Usa un **mes normal**: sus ingresos y gastos fijos, sus cuotas y el promedio de lo variable en los últimos
6 meses completos. Si sus ingresos cambian, toma el valor del medio, para que un mes muy bueno no engañe.

## Cómo se sugieren los valores

Primero busca que no gaste más de lo que gana y, si ya lo logra, que ahorre el 10 %. Baja antes lo que se
puede dejar (comidas fuera, ropa, diversión), después lo que se puede reducir un poco (mercado, transporte,
servicios) y nunca lo fijo (arriendo, salud, educación, cuotas). Si ni así alcanza, se lo dice.

## Cómo registro mis deudas

En **Deudas**, presione **Agregar** y escriba cuánto debe hoy, el interés anual y la cuota o cuántas cuotas
faltan. Verá cuándo termina, cuánto pagará de interés y su siguiente paso.

- **Pagos**: el interés del mes se calcula solo y el resto baja la deuda. Un segundo pago en el mismo mes es
  un abono y baja la deuda completo.
- **Tarjetas**: al anotar un gasto elija con qué tarjeta lo pagó. La compra sube la deuda, y al pagar la
  tarjeta no se cuenta otra vez.
- **Si el saldo no coincide con el del banco**, abra la deuda y corrija lo que debe hoy.

## Qué deuda pagar primero

**Cómo terminar antes** compara pagar como hoy con poner un valor adicional cada mes:

- **Primero la de más interés**: la que menos le cuesta.
- **Primero la más pequeña**: termina antes la primera deuda, aunque puede costar un poco más.

Necesita el interés de todas sus deudas; si falta alguno, se lo pide.

## Cómo consulto antes de comprar

1. Abra **¿Qué pasa si…?** y elija la consulta: comprar algo, pedir un préstamo, gastar o ganar más o menos.
2. Escriba el valor y, si es a plazos, las cuotas y el interés.
3. Presione **Ver qué pasaría**.

**Nada se guarda.** Si decide hacerlo, presione **Sí, la compré** y guarde la deuda con sus cuotas. Si no,
**Solo era una consulta**.

## Permisos

| Permiso | Qué permite |
|---|---|
| Ver | Abrir el módulo y consultar |
| Crear | Anotar ingresos, gastos, deudas, pagos y ahorros |
| Modificar | Corregir registros y dejar de repetir un fijo |
| Eliminar | Eliminar registros y deudas |

**Acceso total** no cambia nada aquí: nadie ve los datos de otra persona.

## Integraciones con otros módulos

Por ahora no se conecta con otros módulos: no crea facturas, ingresos, egresos ni asientos de la empresa.

## Errores frecuentes

- **«Falta aplicar en la base de datos el archivo…»**: el administrador del sistema debe ejecutar ese archivo.
- **«La fecha no puede ser posterior a hoy»**: se anota lo que ya ocurrió. Para lo futuro use **Se repite cada mes**.
- **«Con $… queda pagada»**: el pago es mayor que la deuda. Si debe más, corrija primero lo que debe.
- **«Hay gastos que se repiten cada mes con esta tarjeta»**: en **Movimientos**, abra ese gasto en *Se repiten
  cada mes* y presione **Ya no se repite**; después elimine la tarjeta.
- **«Nunca, con esa cuota»**: la cuota no cubre ni el interés. Hay que pagar más o renegociar.

Los resultados son una guía con los datos que usted anota; no reemplazan la asesoría de un profesional.

## Historial de cambios

- **1.0** — Versión inicial: registro, deudas, situación, valores sugeridos y consultas antes de comprar.
