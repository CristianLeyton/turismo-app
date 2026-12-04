# Precios de los boletos: cómo funciona

Explica cómo se calcula, se guarda y se muestra el precio de un boleto en la rama `precio-por-boleto`, con todos los cambios hasta el 04/12/2026. Cubre la venta, la edición, la reprogramación, la eliminación, los informes y lo que ve el pasajero.

---

## 1. La respuesta corta: ¿qué es "Precio del boleto"?

En **Configuración > Parámetros > Venta > Precio de los boletos**, cada período tiene estos campos:

| Campo | Qué es |
|---|---|
| **Desde** | El día desde el que rige el período. |
| **Precio del boleto** | El precio de **un tramo** (una ida o una vuelta) en un asiento **sin clase**, que el sistema llama clase "Normal". |
| **Precio de cada clase** (Planta alta, Planta baja, …) | El precio de un tramo en un asiento de esa clase. Hay una columna por cada clase del catálogo. |
| **Seguro para menores** | Lo que se suma **por tramo** si el pasajero viaja con un menor. 0 = no se cobra. |

"Precio del boleto" se usa para todos los asientos que no tienen una clase pintada en el diseñador de colectivos. Un colectivo sin clases vende todos sus asientos a ese precio. Un colectivo con clases usa el precio de la clase de cada asiento, y "Precio del boleto" solo para los asientos que quedaron sin clase.

Es "del boleto" y no "del pasaje" porque **cada boleto es un tramo**. Un ida y vuelta son dos boletos, y cada uno vale su propio precio:

> Período con Precio del boleto $70.000 y seguro $5.000.
> - Solo ida, adulto solo: **$70.000**.
> - Ida y vuelta, adulto solo: ida $70.000 + vuelta $70.000 = **$140.000**.
> - Ida y vuelta con un menor: ida $75.000 + vuelta $75.000 = **$150.000**.
> - Con mascota: no suma nada.

---

## 2. Conceptos que usa todo el sistema

### Boleto y pasaje
- **Boleto** = un tramo, una ida o una vuelta. Cada boleto tiene su propio precio guardado.
- **Pasaje** = los boletos vigentes de un mismo pasajero en una misma venta: una ida sola, o una ida y una vuelta.
- Si el pasajero tiene en la venta algo raro (dos idas, tres boletos), cada boleto se trata solo y nunca se reparte nada entre ellos.

### La regla de reparto
Cuando hay que dividir el precio de un pasaje entre la ida y la vuelta, siempre se usa la misma regla: **la vuelta lleva la mitad redondeada hacia abajo y la ida el resto**.

> $140.000 → ida $70.000 y vuelta $70.000
> $130.001 → ida $65.001 y vuelta $65.000

Así la suma de los dos boletos da siempre el pasaje exacto, sin centavos perdidos.

### El modo de precio de cada boleto
Cada boleto guarda **cómo se vendió su precio**:

| Modo | Qué significa | Cómo se llega |
|---|---|---|
| **Fijo** | El precio lo calculó el sistema con la grilla de precios. | Venta con el precio fijo prendido. |
| **Manual** | El precio lo puso una persona. | Venta con el precio fijo apagado, o una edición que cambió el precio, o cambiar el menor con el precio fijo apagado (ver §5.4). |
| **Sin modo** | Boleto vendido antes de que el sistema registrara el modo. | Datos viejos. Una empresa que nunca usó el precio fijo los pasa a "manual" con `tickets:repartir-precios --marcar-manuales` (§11). |

El modo decide qué se puede hacer después con el boleto: si el precio se puede editar, si al agregar un menor se suma el seguro solo, y si el boleto queda atado a su clase de asiento.

### Lo que cada boleto guarda al venderse
- **Precio** del tramo.
- **Modo** (fijo / manual).
- **Seguro registrado**: el seguro del período vigente el día de la venta. Se guarda aunque no viaje un menor, por si se agrega después. Si el seguro de la grilla cambia más adelante, el boleto sigue usando el suyo.
- **Clase registrada** (nombre, y precio de la clase cuando corresponde), si el asiento tenía clase.

---

## 3. Los parámetros

### Quién lo configura
La sección se ve solo con el permiso **"Configurar precio fijo de los boletos"** (`settings.fixed_price`). Sin ese permiso, la sección no aparece y la configuración queda como está.

### El interruptor "Precio fijo activo"
- **Apagado** (el valor de fábrica): el vendedor carga el precio a mano, como siempre.
- **Prendido**: el precio se calcula solo y nadie lo puede cambiar al vender.

### Los períodos
- Cada período rige **desde su fecha hasta el día anterior al siguiente**. El último rige para siempre.
- Lo que decide el precio es **el día de la venta**, no el día del viaje.

  > Un período desde el 20/11 a $70.000 y otro desde el 02/12 a $160.000. Un boleto vendido el 30/11 para viajar el 15/12 vale $70.000.
- Para prender el precio fijo tiene que haber un período que ya rija hoy.
- Si una clase está pintada en algún asiento, su precio es obligatorio en los períodos que rigen desde hoy.
- **Borrar un período** siempre pide confirmación. Además avisa cuántos boletos viejos (sin modo) dependen de él, porque esos boletos toman el seguro de la grilla al editar el menor (ver §5.4).

### Lo que NO hace cambiar la grilla
**Cambiar montos, agregar períodos, o prender y apagar el precio fijo no cambia el precio de ningún boleto ya vendido.** Los boletos emitidos guardan su precio y solo cambian por una acción sobre ese boleto: una edición, un cambio de clase, el ajuste del menor o la eliminación.

---

## 4. La venta

### Con el precio fijo apagado
- El vendedor carga **el precio del pasaje** de cada pasajero: el total, ida y vuelta juntas.
- Al emitir, el sistema lo reparte entre la ida y la vuelta con la regla de reparto.
- Los boletos quedan en modo **manual**, sin seguro registrado.
- El menor no suma nada solo: el vendedor lo incluye en el monto que escribe.

### Con el precio fijo prendido
- El campo de precio se ve calculado y **no se puede editar**, cualquiera sea el permiso del vendedor.
- Cada tramo vale: **precio de la clase de su asiento + seguro si viaja con un menor**.
  - Asiento sin clase → "Precio del boleto".
  - Asiento de una clase → el precio de esa clase.
  - La ida y la vuelta pueden ser de clases distintas y valer distinto.
- En un ida y vuelta, el paso Pasajeros y el resumen muestran el total del pasaje y el desglose:
  > Ida Planta alta $14.000 · Vuelta Planta baja $18.000
- Los boletos quedan en modo **fijo**, con el seguro del período registrado.

### Tramos sin fecha (fecha abierta)
Un tramo vendido sin fecha vale lo mismo que con fecha: el precio de la clase elegida para ese tramo (o "Normal" si el colectivo no tiene clases) más el seguro si corresponde.

### Protecciones al emitir
- **Si la configuración cambió mientras se armaba la venta** (se prendió o apagó el precio fijo, cambió un monto, cambió el precio de una clase que la venta usa, o la venta cruzó a otro período), la emisión se rechaza sin crear ningún boleto con el aviso *"Cambió la configuración de precios. Revisá los precios de la venta y volvé a emitir."* Al revisar, la venta ya muestra los precios nuevos.
  Si cambia el precio de una clase que la venta no usa, la venta sigue normalmente.
- **Clase sin precio**: sus asientos se ven no disponibles con el tooltip *"Sin precio para {clase}"*.
- **Sin período vigente** (solo con datos dañados): *"No hay un precio vigente para hoy…"*.
- El precio **siempre se recalcula en el servidor al emitir**. Un pedido manipulado desde el navegador no puede cambiarlo.

---

## 5. La edición de un boleto

Requiere el permiso **"Editar boletos"** (`tickets.edit`). Todo cambio queda en el **Historial de ediciones** del boleto, con el valor anterior, el nuevo, el motivo y el usuario.

### 5.1 ¿Se puede editar el precio?

| Situación | ¿El precio es editable? |
|---|---|
| Precio fijo **apagado** | Sí, siempre. |
| Precio fijo **prendido** y el pasaje es **manual** (alcanza con que un tramo lo sea) | Sí. |
| Precio fijo **prendido**, pasaje **fijo** o sin modo, usuario **sin** "Editar precio fijo" | No. El campo se ve gris con "Lo calcula el precio fijo". Si alguien fuerza el pedido, el sistema lo ignora. |
| Precio fijo **prendido**, pasaje **fijo** o sin modo, usuario **con** "Editar precio fijo" | Sí, con el aviso *"Precio fijo. Si lo cambiás, el pasaje pasa a precio manual."* |

"Editar precio fijo" (`tickets.edit_fixed_price`) no viene asignado a ningún rol: se da a mano a quien corresponda.

### 5.2 El campo edita el precio del PASAJE, no del boleto
- En un ida y vuelta el campo se llama **"Precio del pasaje (ida y vuelta)"** y muestra **la suma de los dos boletos**. Con un solo boleto (solo ida, o el otro tramo eliminado) se llama **"Precio"**.
- Debajo se ve en vivo cuánto queda en cada boleto:
  ```
  Precio fijo. Si lo cambiás, el pasaje pasa a precio manual.   ← solo con el permiso
  Ida N° 39157: $22.000 · Vuelta N° 39158: $22.000
  ```
  - Con el campo bloqueado, o con el mismo monto que ya tenía, muestra **los precios actuales**.
  - Con un monto nuevo, lo muestra **repartido** con la regla de siempre.
  - Vacío o inválido, no muestra nada.
- Se puede editar desde la ida o desde la vuelta: el resultado es el mismo.

> Pasaje fijo de $70.000 + $70.000. Alguien con el permiso escribe 130000 desde la vuelta.
> El reparto muestra "Ida $65.000 · Vuelta $65.000". Al guardar, los dos boletos quedan en $65.000 y en modo **manual**.

Por eso el nombre del campo importa: si alguien escribiera $65.000 creyendo que es el precio de un solo boleto, el pasaje quedaría en $32.500 por tramo. El reparto en vivo lo deja ver antes de guardar.

### 5.3 Cuándo el pasaje pasa a "manual"
- **Guardar un precio distinto** al que tenía → todo el pasaje pasa a manual. Ya no lo calcula el precio fijo, aunque se vuelva a prender.
- **Guardar el mismo precio** (por ejemplo, al cambiar solo el teléfono) → el modo no cambia.
- **Cambiar el menor con el precio fijo apagado** → pasa a manual (ver §5.4).

### 5.4 Agregar o quitar el menor

| Precio fijo | Modo del boleto | Qué pasa con el precio |
|---|---|---|
| Prendido | **Fijo** | Suma (o resta) el **seguro registrado en el boleto**, solo en ese tramo. El otro tramo no cambia. Sigue fijo. |
| Prendido | **Sin modo** (viejo) | Suma o resta el seguro del **período vigente el día de la venta**, no el de hoy. Si la venta es anterior al primer período, usa el más antiguo. |
| Prendido | **Manual** | No cambia solo. Se puede editar a mano. |
| **Apagado** | Cualquiera | No cambia solo. Se puede editar a mano. **Si el boleto era fijo o sin modo, el pasaje pasa a manual.** |

Además:
- Si en la misma edición se cambia el menor **y** se escribe un precio nuevo, gana el precio escrito: no se suma ni se resta el seguro encima.
- En un pasaje viejo que quedó con la ida en $X y la vuelta en $0, si al quitar el menor de la vuelta no alcanza para descontar el seguro, se descuenta de la ida.
- El ajuste del seguro queda en el historial como cambio de "Precio", y el resumen antes de guardar lo muestra (*"Precio: $5.000 → $5.800"*).

**Por qué el menor con el precio fijo apagado pasa el pasaje a manual.** Si no lo hiciera, se desordenaría así:

> Boleto fijo de $70.000 sin menor. La empresa apaga el precio fijo y alguien agrega el menor: el precio no cambia, sigue en $70.000.
> Después se vuelve a prender el precio fijo y alguien quita el menor: el sistema restaría $5.000 de un seguro que nunca se cobró, y el boleto quedaría en $65.000.

Al pasar a manual, el sistema deja de tocar ese precio solo.

### 5.5 Método de pago
- Se cambia **para todo el pasaje** (ida y vuelta). Debajo del campo se ve *"Se aplica a todo el pasaje: también cambia en el boleto de vuelta N° X."*
- En un pasaje viejo con métodos distintos en cada tramo, si se cambia el precio sin tocar el método, todo queda con el método del tramo que tenía el dinero. Así el reparto no pasa plata de un método a otro en Ventas.

### 5.6 Total de la venta
Cada vez que una edición cambia algún precio, el total de la venta se recalcula como la suma de sus boletos.

---

## 6. La reprogramación

### Cambiar fecha, horario o asiento dentro de la misma clase
**El precio no cambia**, aunque el viaje nuevo caiga en un período más caro. El precio lo fijó el día de la venta.

> Vendido el 25/11 a $70.000 para el 28/11. Reprogramado al 20/12, cuando rige un período de $160.000: sigue valiendo $70.000.

### Boletos "fijo" con clase: quedan atados a su clase
Para un boleto **fijo con clase registrada**, el selector de asientos ofrece solo los asientos de su clase. Los demás se ven no disponibles con el tooltip "Otra clase". El panel del cliente nunca deja cambiar de clase.

### "Cambiar de clase" (solo el personal que puede reprogramar)
- Antes de confirmar se ve la diferencia, por ejemplo *"Planta alta $14.000 → Planta baja $18.000 (+$4.000)"*, y se puede cambiar el método de pago.
- **El método de pago nuevo se aplica a todo el pasaje**, igual que en la edición (§5.5): cambia en la ida y en la vuelta vigentes, aunque solo una cambie de clase. Debajo del campo se ve *"Se aplica a todo el pasaje: también cambia en el boleto de ida N° X."*. Si no se toca el campo, ningún método cambia, aunque la ida y la vuelta tengan métodos distintos. En el tramo que no cambia de clase queda en el historial solo el cambio de "Método de pago".
- **El precio nuevo** es el de la clase nueva **en el período vigente el día de la venta original**, no el de hoy (si ese período ya no tiene el precio, se usa el de hoy), más el seguro registrado si viaja con un menor. Así el pasajero paga solo la diferencia entre clases, no el aumento de la grilla desde su compra.
- Si la clase no tiene precio: *"Falta el precio de {clase}. Pedile a un administrador que lo cargue."*
- Queda en el historial como cambio de "Precio" y de "Clase". El total de la venta se actualiza.

### Boletos sin restricción de clase
Los boletos **manual**, los **sin clase registrada** (viejos o de un colectivo sin clases) y los vendidos con el precio fijo apagado se pueden mover a **cualquier asiento sin cambiar de precio**.

### Dejar con fecha abierta / asignar la fecha después
Pasar un boleto a fecha abierta, o asignarle la fecha más tarde (desde boletería o el cliente desde su panel), **no cambia el precio**.

---

## 7. Eliminar y restaurar un boleto

- Antes de pedir el motivo, el modal avisa: *"Este boleto vale $X. Al eliminarlo se descuenta de las ventas de {vendedor}."*
- Si quien elimina puede reprogramar y vender sin fecha, también se le sugiere: *"Si el pasajero no viaja pero no se le devuelve el dinero, usá Reprogramar boleto > Dejar con fecha abierta."*, con un botón para hacerlo.
- **Eliminar** descuenta solo el precio de ese boleto. El otro tramo conserva el suyo.
- **Restaurar** lo vuelve a sumar.

---

## 8. Informes y pantallas internas

### Ventas (por vendedor)
- **Ventas** = la suma del precio de los boletos vigentes (no eliminados) de las ventas no eliminadas de cada vendedor.
- El filtro de fechas usa **la fecha de la venta**, no la del viaje ni la de la edición.
- **Pagos** = lo que el vendedor rindió, por la fecha del pago. **Saldo** = Ventas − Pagos.
- El filtro por método de pago usa el método de cada boleto.

**Importante: las ediciones impactan en el día de la venta original.** Si un boleto vendido el 10/11 por Juan se edita el 26/11 y baja $5.000, las ventas de Juan **del 10/11** bajan $5.000 y el 26/11 no suma nada. Pasa lo mismo con el ajuste del menor, el cambio de clase y la eliminación. Si se cerró la caja del 10/11 con un número, después de una edición ese día puede mostrar otro. El historial de cada boleto muestra quién lo cambió, cuándo y por qué.

### "Mis ventas", "Ver boleto", Auditoría, detalle del vendedor
- Cada boleto muestra **su propio precio**, así la suma de lo listado coincide con los totales.
- En "Ver boleto" de un ida y vuelta con los dos tramos vigentes, debajo del precio también aparece *"Ida y vuelta: $X"*.

---

## 9. Lo que ve el pasajero

- **PDF y link público del boleto**: el precio del tramo y, en un ida y vuelta, el total en el mismo renglón: *"Precio boleto: $70.000 (Ida y vuelta: $140.000)"*.
- **Panel de clientes**: el precio de cada tramo y *"Pasaje ida y vuelta: $X"*.
- Si el otro tramo está eliminado, se muestra solo el precio del tramo.

---

## 10. Prender y apagar el precio fijo

| Acción | Qué pasa |
|---|---|
| Prender o apagar | Ningún boleto vendido cambia de precio. Las ventas que se estaban armando se rechazan al emitir y piden revisar los precios. |
| Vender con el precio fijo apagado | Los boletos quedan en **manual**. Si después se prende, no se recalculan. |
| Cambiar el menor con el precio fijo apagado | El precio no cambia solo y el pasaje pasa a **manual** (§5.4). |
| Volver a prenderlo | Solo los boletos que siguen **fijo** ajustan el seguro al cambiar el menor, y lo hacen con **su seguro registrado**, no con el de la grilla actual. |

Por eso apagar y prender el precio fijo varias veces no desordena los precios ni los totales: cada boleto guarda con qué precio y con qué seguro se vendió, y cualquier intervención humana lo deja en "manual" para que el sistema no vuelva a tocarlo solo.

---

## 11. Boletos viejos (anteriores a estos cambios)

- **Sin modo de precio**: se tratan como "fijo" para bloquear el precio con el precio fijo prendido, pero el seguro del menor sale de la grilla del día de la venta (§5.4).
  - Una empresa que **nunca usó el precio fijo** (Sofía Turismo) corre el reparto con `--marcar-manuales`: todos sus boletos sin modo, también los eliminados, pasan a "manual". No cambia ningún precio ni deja historial, y va en la misma transacción y con la misma verificación de totales que el reparto. Con `--simular --marcar-manuales` se ve antes cuántos boletos se marcarían.
  - Una empresa que **alternó** entre manual y fijo (Don Esteban) **no** usa la opción: no hay forma de saber cuáles se vendieron a mano, y sus boletos sin modo siguen tratándose como "fijo". Si el menor ajusta un seguro que no correspondía, se ve en el resumen antes de guardar y lo corrige quien tiene "Editar precio fijo".
- **Sin clase registrada**: se mueven a cualquier asiento sin diferencia de precio.
- **Pasajes que tenían todo el precio en la ida y $0 en la vuelta**: el comando `tickets:repartir-precios` los reparte con la regla de siempre y copia a la vuelta el modo y el seguro de la ida.
  - No toca los pares con un tramo eliminado, con métodos de pago distintos, con la vuelta distinta de $0 ni los de ventas eliminadas.
  - Verifica que **ningún total cambie**.
  - Se puede simular antes con `--simular`.
  - Queda en el historial de cada boleto.
  - Se puede correr dos veces sin efecto.

---

## 12. Resumen en una tabla

| Momento | ¿Cambia el precio? | ¿Cambia el modo? | ¿Dónde impacta en Ventas? |
|---|---|---|---|
| Cambiar la grilla o el interruptor | No | No | — |
| Editar el precio (precio distinto) | Sí, repartido en el pasaje | → manual | Día de la venta original |
| Editar otro dato (mismo precio) | No | No | — |
| Menor, precio fijo prendido, boleto fijo | ± seguro registrado | No | Día de la venta original |
| Menor, precio fijo prendido, boleto manual | No | No | — |
| Menor, precio fijo apagado | No | → manual (si no lo era) | — |
| Reprogramar en la misma clase | No | No | — |
| Cambiar de clase | Sí, a la clase nueva (período de la venta); el método elegido, en todo el pasaje | No | Día de la venta original |
| Fecha abierta / asignar fecha | No | No | — |
| Eliminar | Se descuenta | — | Día de la venta original |
| Restaurar | Se vuelve a sumar | — | Día de la venta original |
