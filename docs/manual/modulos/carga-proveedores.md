---
titulo: Carga de proveedores por Excel
resumen: Descargue todos sus proveedores a Excel, edítelos y súbalos para crear o actualizar muchos a la vez.
categoria: Compras
ruta_modulo: modulos/carga-proveedores
tipo: modulo
visibilidad: todos
etiquetas: carga masiva, importar proveedores, exportar proveedores, excel, plantilla, actualizar proveedores, editar proveedores masivo, subir proveedores, migrar proveedores, base de proveedores, acreedores, cambiar retencion masivo, retencion de renta, retencion de iva, sustento tributario, cuenta bancaria, banco del proveedor, plazo de pago, parte relacionada
version: 1.0
orden: 11
estado: activo
---

Este módulo descarga **todos sus proveedores a un Excel** para que los edite con
calma y luego los vuelva a subir: los que ya existen se **actualizan** y los
nuevos se **crean**. Sirve para arrancar con la base completa de proveedores,
para corregir datos de muchos a la vez (correos, teléfonos, cuentas bancarias) o
para asignar de forma masiva las retenciones y el sustento tributario que se
proponen al registrar cada compra.

Funciona igual que la [Carga de clientes por Excel](modulos/carga-clientes).

## Requisitos

- Permiso **Ver** en el módulo para descargar la plantilla.
- Permiso **Crear** para dar de alta proveedores nuevos y **Modificar** para
  actualizar los existentes. Con uno solo de los dos, las filas del otro tipo se
  marcan con error y se omiten.
- Sin **Acceso total**, la plantilla trae solo los proveedores que usted registró
  y solo puede modificar esos.

## Cómo se usa

1. **Descargue la plantilla.** Viene con sus proveedores y con hojas de consulta
   (tipos de identificación, provincias, ciudades, tipos de empresa, bancos,
   retenciones de renta e IVA y sustentos tributarios) para no adivinar los
   valores válidos.
2. Edite las filas o agregue proveedores nuevos al final de la hoja **Proveedores**.
3. Elija el modo (carga completa o solo algunas columnas) y suba el archivo.
4. Revise el resultado: cuántos se crearán, cuántos se actualizarán, cuántos no
   cambiaron y qué filas tienen errores. No se guarda nada hasta que pulse
   **Aplicar cambios**.

## Crea o actualiza según la identificación

La clave es la columna **IDENTIFICACION** (RUC, cédula, pasaporte):

- Si la identificación **no existe** en la empresa, se crea el proveedor.
- Si **ya existe**, se actualiza con los datos del archivo.
- Si la fila es **igual** a lo que ya está registrado, se ignora: no se reescribe
  ni aparece en la auditoría. Por eso puede subir el archivo completo aunque solo
  haya cambiado tres proveedores.

La identificación no se puede cambiar desde el Excel. Si la empresa tiene **dos
proveedores con la misma identificación**, la fila se marca con error: corríjalos
primero desde el módulo Proveedores.

En la **carga completa** se escriben todas las columnas: una celda que deje vacía
**borra** ese dato del proveedor (por ejemplo, un BANCO vacío deja al proveedor sin
banco). La forma de pago predeterminada, el pago automático, el concepto de
egreso, la serie de la retención automática y la ubicación en el mapa no están en
la plantilla y nunca se tocan.

## Actualizar solo algunas columnas

Si solo quiere cambiar un dato —por ejemplo la retención de renta o el plazo— sin
riesgo de alterar lo demás, antes de revisar el archivo elija **Actualizar solo
algunas columnas** y marque lo que desea cambiar:

- Solo las columnas marcadas se toman del archivo. En las demás se conserva el
  valor que el proveedor ya tiene, aunque en el Excel estén vacías o tengan otro dato.
- En este modo **no se crean proveedores**: una identificación que no existe se
  marca con error y se omite.

Si cambia la elección después de revisar el archivo, tendrá que revisarlo de nuevo.

## Columnas de la plantilla

| Columna | Qué escribir |
|---------|--------------|
| IDENTIFICACION | RUC (13 dígitos), cédula (10 dígitos) o pasaporte. Obligatoria |
| TIPO_IDENTIFICACION | RUC, Cedula, Pasaporte o Exterior. Si la deja vacía se deduce por el largo |
| RAZON_SOCIAL | Hasta 200 caracteres. Obligatoria. Se guarda en mayúsculas |
| NOMBRE_COMERCIAL | Hasta 200 caracteres. Se guarda en mayúsculas |
| EMAIL | Opcional. Varios correos separados por coma |
| TELEFONO | Hasta 50 caracteres |
| DIRECCION | Hasta 150 caracteres |
| PROVINCIA / CIUDAD | Como aparecen en las hojas Ref_Provincias y Ref_Ciudades |
| TIPO_EMPRESA | Como aparece en Ref_TiposEmpresa (Persona Natural, Sociedad…) |
| PLAZO | Días de plazo para pagarle (0 = contado) |
| PARTE_RELACIONADA | Si o No. Se reporta en el ATS |
| ESTADO | Activo o Inactivo |
| BANCO | Como aparece en Ref_Bancos |
| TIPO_CUENTA | Ahorros, Corriente, Virtual u Otro |
| NUMERO_CUENTA | Hasta 50 caracteres |
| RETENCION_RENTA | Clave de la hoja Ref_RetRenta (por ejemplo 312) |
| RETENCION_IVA | Clave de la hoja Ref_RetIva (por ejemplo 2 para el 70%) |
| SUSTENTO_TRIBUTARIO | Código de la hoja Ref_Sustentos (por ejemplo 01) |

Cuando un código de retención del SRI se repite con distintos conceptos (el 411
de pagos al exterior, por ejemplo), la clave lleva además un número separado por
guion, como **411-250**. Cópiela tal cual desde la hoja de referencia.

Las validaciones son las mismas que al guardar un proveedor desde su ficha.

## Dar de baja

Desde el Excel no se elimina. Para dejar de usar un proveedor ponga
**ESTADO = Inactivo**: conserva su historial y sus documentos.

## Permisos

| Permiso | Qué permite |
|---------|-------------|
| Ver | Entrar al módulo y descargar la plantilla |
| Crear | Dar de alta proveedores nuevos desde el archivo |
| Modificar | Actualizar proveedores existentes desde el archivo |
| Acceso total | Descargar y modificar los proveedores de toda la empresa (sin él, solo los propios) |

## Reglas de negocio

- La plantilla está atada a la empresa en la que se descargó: no se puede subir
  en otra empresa.
- No se pueden borrar ni agregar hojas ni cambiar los encabezados.
- Cada proveedor se guarda por separado: si uno falla, los demás se guardan igual
  y el fallo se informa al final.
- No se puede cambiar el tipo de identificación de un proveedor que ya tiene
  compras o liquidaciones (igual que en su ficha).
- Cada alta y cada modificación queda en la auditoría del proveedor (antes y
  después), igual que si se hiciera desde la ficha. La descarga de la plantilla
  también queda registrada.
- Una misma revisión solo se puede aplicar una vez.

## Errores frecuentes

- **"El RUC debe tener exactamente 13 dígitos"** con un RUC de 12: Excel le quitó
  el cero inicial. Escriba la identificación como texto (la plantilla ya trae esa
  columna en formato texto; al pegar use "Pegar solo valores").
- **"Hay varias RETENCION_RENTA con el código…"**: escriba la clave completa de
  la hoja Ref_RetRenta (por ejemplo 411-250).
- **"Hay N proveedores registrados con esta identificación"**: la empresa tiene
  fichas duplicadas; unifíquelas desde el módulo Proveedores.
- **"Esta plantilla se generó para otra empresa"**: descargue la plantilla desde
  la empresa en la que va a cargar.

## Historial de cambios

- **1.0** — Versión inicial.
