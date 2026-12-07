# POS y Fiados para WooCommerce

Plugin propio para vender en mostrador con lector de código de barras, controlar el costo
de cada producto y llevar la cuenta de los clientes que compran fiado.

## Qué incluye

| Función | Dónde está |
|---|---|
| Costo del producto | Producto → pestaña **General** (y en cada variación) |
| Código de barras | Producto → pestaña **Inventario** (y en cada variación) |
| Costo y margen a la vista | Columnas nuevas en la lista de productos |
| Crear producto rápido | Botón **+ Producto** en la barra superior (en el computador) |
| Cobrar algo que no está en el catálogo | Botón **+ Cobro libre** en Vender |
| Cotizar sin vender | Botón **Guardar cotización** en Vender |
| Revisar las cotizaciones | Menú **POS → Cotizaciones** |
| Todo en ventana emergente | Menú **POS** de la barra superior: vender, clientes y reportes |
| Gastos del negocio | Menú **POS → Gastos** |
| Sacar y meter plata del cajón | Botones **Retirar efectivo** e **Ingresar efectivo** en Vender y en Gastos |
| Importar desde CSV | Menú **POS → Importar datos** |
| Punto de venta | Menú **POS → Vender** |
| Revisar y corregir ventas ya hechas | Menú **POS → Ventas** |
| Comprarle a un proveedor | Menú **POS → Compras Productos** |
| Corregir precios, costos y códigos | Menú **POS → Catálogo** |
| Ver cuánto deja cada producto | Columna **Margen** del Catálogo, con su filtro |
| Subir precios a varios de una vez | Panel **Subir precios a los marcados**, en el Catálogo |
| Cobrar redondo en efectivo | Se enciende en **Ajustes → General** |
| Respaldo que se guarda solo | Cada semana; se bajan desde **Importar datos** |
| La planilla del mes para el contador | Botón **Planilla de *mes*** en Reportes, y **Descargar estos gastos** en Gastos |
| A quién le compras y cuánto | Panel **A quién le compro**, arriba de los movimientos en Gastos |
| Poner códigos de barras en serie | **POS → Catálogo → Poner códigos**, con el lector o la cámara |
| Clientes y fiados | Menú **POS → Clientes y fiados** |
| Todos los abonos, con filtros | Menú **POS → Abonos**, o tocando el monto de los abonos en Reportes |
| Estado de cuenta del cliente | Botón **Estado de cuenta** en la ficha y en el listado |
| Reportes con gráficos | Menú **POS → Reportes** |
| Qué se vendió, por período | Menú **POS → Productos vendidos**, con la forma de pago de cada uno, en hoja y en CSV |
| Lista de lo que debe cada cliente | Botones **Hoja de fiados** y **Fiados en CSV** en Clientes |
| Histórico de otro sistema | Menú **POS → Histórico** |
| Boleta para impresora térmica | Se imprime al cobrar y se reimprime desde el pedido |
| Ajustes de la boleta | Menú **POS → Ajustes** |

El menú **POS** del panel va **arriba de todo, incluso del Escritorio**, y en la barra
superior va justo después del nombre del sitio — en computador y en teléfono, que es la
misma barra.

## Dependencias

El plugin no usa librerías, con **una excepción**: `assets/js/vendor/html2canvas.min.js`.

| | |
|---|---|
| Qué | html2canvas 1.4.1 |
| Para qué | El botón "Descargar imagen" de los documentos tamaño carta |
| Licencia | MIT, (c) 2022 Niklas von Hertzen |
| Origen | `https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js` |
| sha512 | `BNaRQnYJYiPSqHHDb58B0yaPfCu+Wgds8Gp/gU33kqBtgNS4tSPHuGibyoeqMV/TJlSKda6FXzoEyYGjTe+vXA==` |

Va **copiada dentro del plugin y no cargada desde un CDN**: el POS tiene que funcionar sin
internet, y un CDN convertiría cada documento en una petición a un tercero. El hash de
arriba se comprobó contra el SRI que publica cdnjs en su API.

Los PDF **siguen sin librería**: los hace el navegador con `@media print`. html2canvas solo
existe para la imagen.

Para actualizarla: bajar la versión nueva, comprobar el hash contra el SRI publicado y
reemplazar el archivo entero conservando la cabecera de comentario que lleva arriba.

## Instalación

1. Comprime la carpeta `mipos` en un `.zip` (o usa el zip ya generado).
2. WordPress → Plugins → Añadir nuevo → Subir plugin → Activar.
3. Al activar se crean dos tablas: `wp_mipos_customers` y `wp_mipos_ledger`.

Requisitos: WordPress 6.0+, WooCommerce 7.0+, PHP 7.4+. Compatible con HPOS
(almacenamiento de pedidos en tablas propias de WooCommerce).

Solo pueden entrar los usuarios con la capacidad `manage_woocommerce`
(administradores y gerentes de tienda).

## Cómo se usa

### Cargar códigos de barras y costos

Producto por producto se hace desde la ficha. Para cargar todo de una vez, usa el
importador CSV de WooCommerce (Productos → Todos los productos → Importar) con estas
columnas:

```csv
ID,meta:_mipos_barcode,meta:_mipos_cost
123,7801234567890,1990
124,7809876543210,3500
```

Marca "Actualizar productos existentes" para no duplicar nada.

### Trabajar sin salir de la pantalla en la que estás

En la barra superior de WordPress, **justo después del nombre del sitio**, hay un menú
**POS**. El botón "POS" **no lleva a ninguna parte**: solo despliega la lista. Es a
propósito — en el teléfono, tocarlo abría Vender de una y no había forma de llegar al
resto, porque ahí el menú lateral está plegado detrás de la hamburguesa. Para vender:
POS → Vender. Dentro está lo que se usa a diario: **Vender**, **Clientes y fiados**, **Reportes**,
**Productos vendidos** y **Gastos**, más el botón **+ Producto** que está al lado. Cada uno se
abre en una ventana encima de lo que estabas haciendo. `Esc` la cierra, y cada
ventana tiene un enlace para abrirla en pantalla completa si prefieres trabajar
con más espacio.

**En el teléfono ese botón cambia**: donde en el computador está **+ Producto** (que abre
el alta rápida en una ventana), en el teléfono hay un botón de caja que **lleva a Compras
Productos**, sin ventana emergente. Con el aparato en la mano, frente al proveedor, lo que
se hace es anotar la compra; y esa pantalla guarda un borrador, así que se puede salir y
volver sin perder nada. El alta rápida de producto queda para el computador.

**El "+ Nuevo" de WordPress ya no está.** En esta tienda no se escriben entradas ni
páginas, y para crear un producto están el botón **+ Producto** de esta misma barra y el
de la pantalla Vender; era un botón que no llevaba a ninguna parte útil y en el teléfono
ocupaba uno de los pocos huecos que hay. Si alguna vez hace falta de vuelta:

```php
add_filter( 'mipos_ocultar_nuevo', '__return_false' );
```

Gastos, Histórico, Importar datos y Ajustes se usan de vez en cuando, así que no
llenan la barra superior: están en el menú **POS** del panel de WordPress. Se
pueden volver a poner arriba con el filtro `mipos_admin_bar_items`.

Las pantallas siguen existiendo como páginas normales en el menú lateral: es la
misma vista, no hay versiones duplicadas que se puedan desincronizar.

La ventana **no carga el panel de WordPress**: arma su propia página con la vista
del POS y nada más. No corren `admin_head`, `admin_notices` ni `admin_footer`, así
que ningún otro plugin puede escribir dentro (antes se colaban avisos de Elementor
y del propio WordPress). Del panel solo se piden los estilos que las pantallas
necesitan de verdad — `dashicons`, `common`, `forms`, `buttons` y `list-tables` —,
lo que además la deja en unos 10 KB en vez de 250 KB. Si alguna pantalla propia
necesitara otro estilo del núcleo, se agrega con el filtro `mipos_modal_styles`.

Los avisos del plugin (gasto guardado, cliente eliminado…) sí se siguen viendo,
porque los imprime la vista.

### Crear un producto sin salir de lo que estabas haciendo

En la barra superior de WordPress hay un botón **+ Producto**. Se abre una ventana donde
cargas nombre, código de barras, SKU, precio, costo, stock, categoría e imagen. Al guardar
te muestra el margen calculado y deja el formulario limpio para cargar el siguiente, así
puedes ingresar mercadería en serie: escaneas, escribes, guardas, escaneas el siguiente.

Si abres esa ventana desde la pantalla del POS, el producto recién creado entra
directamente al carrito de la venta en curso.

### Vender

1. Entra a **POS → Vender**. El cursor queda en el campo de escaneo.
2. Escanea. Un lector USB se comporta como teclado: escribe el código y manda Enter, así
   que no hay nada que configurar. También puedes escribir el código, el SKU o parte del
   nombre y elegir de la lista.
3. Ajusta cantidades o precios en el carrito si hace falta.
4. Elige forma de pago y pulsa **Cobrar**.
5. `F3` devuelve el foco al campo de escaneo en cualquier momento, y `F2` cobra. Los
   atajos completos están al pie de la pantalla.

Bajo el campo hay cuatro botones en dos filas: **+ Producto**, **+ Cobro libre**,
**Escáner** y **Agregar**.

**Escáner lee el código con la cámara del teléfono.** Apuntas al producto y entra al
carrito; encima del vídeo aparece el nombre de lo que entró. Si sigues apuntando al mismo
más de segundo y medio **suma otra unidad**, y el aviso lo dice — "Fideos · 2 en el
carrito" —, que es la forma de cargar varias sin tocar la pantalla. Un código que no está
en el catálogo se avisa ahí mismo y no agrega nada.

Para cerrar la cámara: **Cerrar**, tocar fuera del recuadro o el botón **Atrás** del
teléfono. Cualquiera de los tres la apaga y te deja en Vender con el carrito como estaba.

El botón solo aparece donde el navegador puede: **Android con Chrome o Edge**. En el
computador y en iPhone, en su lugar queda la línea de ayuda que dice dónde buscarlo.

El carrito se guarda en el navegador, así que si recargas por error no lo pierdes.

### Cobro libre

Para lo que se cobra una vez y no vale la pena tener en el catálogo: impresión y corte de
stickers, un arreglo, un servicio. El botón **+ Cobro libre**, al lado de + Producto, pide
qué se cobra, el precio, la cantidad y el costo, y agrega una línea más al carrito.

- **No crea un producto** ni ensucia el catálogo.
- **No mueve el stock**: no hay nada que descontar.
- **El costo es opcional pero conviene ponerlo.** Si se deja vacío queda en cero y esa
  venta aparece con 100% de margen en Reportes, en Productos vendidos y en el corte.
- Dos cobros libres con el mismo nombre son dos líneas distintas en el carrito; en los
  reportes se suman, porque ahí se agrupa por nombre.
- El precio y la cantidad se editan en la fila como en cualquier otra. El nombre y el
  costo no: para cambiarlos se quita la línea y se vuelve a agregar.

En el pedido de WooCommerce queda como una línea normal sin producto asociado, con el
costo guardado en `_mipos_unit_cost` y la marca `_mipos_libre`.

### Prestar plata

A veces no se llevan mercadería: piden plata. Elige el cliente en Vender y pulsa
**Prestar**, al lado de Abonar.

- Se anota **cuánto** y **cómo se la entregaste**: efectivo, débito, crédito o
  transferencia. Hay botones con los montos de siempre — $5.000, $10.000, $20.000 — para
  no teclear.
- Entra a **la deuda del cliente igual que un fiado**, y se cobra igual: con Abonar.
- En la ficha del cliente sale como **Préstamo**, no como Fiado, para saber cuál fue cada
  cosa.
- Pide lo mismo que fiar: el cliente tiene que tener **fiado habilitado** y le tiene que
  alcanzar el cupo. Si no, el botón no aparece.

**En efectivo, la plata sale del cajón y el corte de caja la descuenta.** Por transferencia
o tarjeta sale del banco y la caja no se mueve; por eso se pregunta el medio. Un préstamo
**no es un gasto**: no baja la ganancia, porque esa plata vuelve.

### Cotizar

El botón **Guardar cotización**, al lado de Cobrar, guarda lo que hay en el carrito sin
venderlo. Pide para quién es, por cuántos días vale y una nota.

- **No mueve stock ni entra en los reportes.** No es una regla que haya que recordar: las
  cotizaciones viven en sus propias tablas y no pasan por el código que crea ventas.
- **Se puede cotizar lo que no hay en bodega.** Es justamente para lo que sirve una
  cotización; el stock se revisa recién al cobrar.
- **El carrito no se vacía**: lo más común es cotizar y acto seguido cobrar lo mismo.
- Se numeran solas: `COT-00001`, `COT-00002`…
- Aceptan cobros libres igual que una venta.
- El precio que se guarda es el del momento de cotizar, aunque después cambie el del
  catálogo.

Cada cotización tiene su documento: **hoja carta apaisada** con el logo, los datos del
negocio, el cliente, el vendedor y una tabla con miniatura, código, cantidad, precio
unitario y valor, con el total en grande abajo. Se imprime, se guarda como PDF, se
descarga como imagen o se comparte, igual que el estado de cuenta.

En **Ajustes → Boleta** se configuran los días de validez por defecto, la nota al pie de
las cotizaciones y el **correo**, que sale en el documento (en la boleta no cabe).

En **POS → Cotizaciones** están todas, con buscador por número, cliente o nota, y filtro
por estado. De cada una se puede **ver** el documento, **anular** o **reabrir**, y
**eliminar**. Las vendidas muestran un enlace a su pedido y no se les cambia el estado
desde ahí: ya tienen una venta detrás.

El detalle de cada cotización **es su propio documento**: no hay una ficha aparte que
repita los mismos datos.

### Editar una cotización y registrarla como venta

**Editar** y **Registrar venta** hacen lo mismo: cargan la cotización en el carrito de
Vender. Desde ahí se cambia lo que sea y se vuelve a guardar (el botón pasa a decir
"Actualizar COT-000…"), o se cobra, y al cobrar la cotización queda marcada como vendida
y apuntando a su pedido.

No hay un botón de "convertir en venta" de un clic **a propósito**: elegiría la forma de
pago a ciegas y se saltaría la revisión de stock y de cupo que el cajero necesita ver.

Cargar una cotización es lo único del POS que **reemplaza el carrito**, así que:

- Si el carrito tiene algo, pregunta antes.
- Guarda una copia, y el aviso trae un botón **Recuperar el carrito anterior**.
- Se venden **los precios de la cotización**, no los del catálogo de hoy.
- Si mientras tanto se acabó el stock, el cobro se rechaza y la cotización **sigue
  abierta**.

Cuando la cotización se convierte en venta, queda marcada como vendida y apuntando al
pedido. El costo de cada línea se guarda con el valor del día de la **venta**, no el de la
cotización.

### Registrar una venta de otro día

En Vender, debajo de las formas de pago, está **Día de la venta**. Viene puesto en hoy; si se cambia,
la venta queda registrada con esa fecha y aparece un aviso debajo para que no pase
inadvertido.

- **Solo hacia atrás.** Una venta con fecha futura se escondería del corte de hoy sin que
  nadie lo note, así que el campo no deja pasar de hoy y el servidor también lo rechaza.
- Entra en el corte de caja y en los reportes **del día que se eligió**.
- Si es fiada, el movimiento del cliente también queda con esa fecha, para que el "se fió"
  de ese corte cuadre.
- Después de cobrar el campo vuelve solo a hoy: dejarlo puesto mandaría la siguiente venta
  al pasado sin querer.

### Vender fiado

1. Crea el cliente (desde **Clientes y fiados** o con "+ Cliente nuevo" en el POS).
2. Marca "Este cliente puede llevar fiado" y ponle un cupo máximo (0 = sin tope).
3. En la venta, selecciona el cliente y elige la forma de pago **Fiado**.

El sistema rechaza la venta si el fiado supera el cupo disponible.

### Imprimir la boleta

Al cobrar, la boleta se manda a imprimir sola **sin abrir ninguna pestaña**: se carga en
un marco escondido de la propia pantalla del POS y ese marco se imprime. El cajero solo
ve el diálogo de impresión del navegador. Se puede desactivar en Ajustes. El formato está
pensado para impresora térmica de 58 o 80 mm.

Para que ni siquiera aparezca ese diálogo, abre el navegador con impresión automática:
un acceso directo de Edge (o Chrome) con `--kiosk-printing` al final del campo "Destino".
Los pasos están en **POS → Ajustes → Boleta**. Así cobrar imprime la boleta y abre el
cajón sin tocar nada.

La primera vez, en el diálogo de impresión del navegador: elige la impresora térmica,
pon márgenes en "ninguno" y desactiva encabezados y pies de página. Chrome recuerda esa
configuración para las siguientes.

Para reimprimir, entra al pedido y usa el botón **Imprimir boleta** de la caja lateral.

### Diseñar la boleta

**POS → Ajustes → Boleta** tiene todo lo del comprobante, con una **vista previa al lado
que muestra cómo va a salir**, con datos de ejemplo y al ancho real del papel. Se
actualiza cada vez que guardas.

| Ajuste | Qué hace |
|---|---|
| Logo | Se elige de las imágenes que ya tienes en WordPress, o se sube una nueva |
| Tamaño del logo | Porcentaje del ancho del papel que ocupa (20-100%) |
| Nombre del negocio | Se puede imprimir junto al logo o dejar solo el logo |
| RUT, dirección, teléfono | Cabecera del comprobante |
| Mensaje final | Acepta varias líneas (horario, redes sociales…) |
| Ancho del papel | 58 u 80 mm |

Las impresoras térmicas imprimen en blanco y negro, así que el logo se convierte a
escala de grises con algo más de contraste. Un logo de trazo grueso sale mucho mejor
que uno con degradados o colores claros.

### Cajón de dinero

Si el cajón está conectado a la impresora térmica (cable tipo teléfono al puerto `DK` o
`CASH DRAWER`), se abre solo cada vez que la impresora imprime. Como la boleta sale con
cada venta, el cajón se abre con cada venta: **no hay nada que programar**, solo activar
"abrir cajón" una vez en las preferencias del driver de la impresora. Los pasos están en
**POS → Ajustes → Boleta**.

Como el cajón se abre al imprimir, la casilla **"Imprimir también en las ventas fiadas"**
decide de paso si se abre en esas ventas. En un fiado no entra plata a la caja, así que
suele convenir desmarcarla; la boleta se puede imprimir igual con el botón que aparece al
terminar la venta.

Si en cambio el cajón va conectado directo al PC por USB, esto no aplica: haría falta
mandarle el comando de apertura desde el navegador (WebSerial, solo Chrome o Edge).

El botón **Abrir en pestaña nueva** muestra la boleta sola: desde ahí se puede imprimir
de prueba o, en el diálogo de impresión, elegir "Guardar como PDF" si se necesita en
archivo.

> El comprobante es un documento interno de la venta. No reemplaza a la boleta electrónica
> del SII: para eso hace falta integrar un proveedor de facturación electrónica.

### Productos vendidos

**POS → Productos vendidos** responde a "qué se vendió y cuánto dejó". Se elige el
período arriba:

| Período | Cómo se elige |
|---|---|
| Día | Con un calendario: cualquier día, no solo hoy |
| Semana | Se marca un día y toma su semana, de lunes a domingo |
| Mes | Selector de mes |
| Año | Se escribe el año |
| Entre dos fechas | Rango libre |

La tabla trae por producto: unidades, vendido, costo, ganancia, margen y en cuántas
boletas apareció, con una fila de totales al pie. Se puede ordenar por más vendidos,
los que más plata mueven, los que más ganancia dejan, mejor margen o por nombre, y
buscar un producto concreto. El botón **Descargar en CSV** baja exactamente lo que
estás viendo, con el filtro y el orden aplicados.

### Corte de caja

Al cerrar el día, **POS → Reportes → Corte del día** imprime en la misma impresora
térmica el resumen del cierre:

- Boletas, unidades y total vendido (con impuestos desglosados si los usas)
- Reparto por forma de pago
- Costo de lo vendido, ganancia bruta y margen
- Fiados: cuánto se fió y cuánto se cobró
- Salidas de efectivo, una por una
- **Dinero que debería haber en el cajón**, y dos líneas en blanco para anotar lo
  contado y la diferencia

El cálculo es: efectivo inicial + ventas en efectivo + abonos en efectivo − salidas en
efectivo − devoluciones.

El **efectivo inicial** se puede anotar día a día desde **Reportes**, en el campo que
está junto al botón del corte: sirve para cuando un día abres con más o menos plata de
lo normal. Si no anotas nada, se usa el **fondo de caja** fijo de **Ajustes → General**;
el enlace "usar el fijo" borra lo anotado y vuelve a ese valor.

El botón "Corte del período" aparece cuando estás mirando un rango distinto de hoy, por
si quieres el resumen de una semana o un mes.

### Reportes

**POS → Reportes** muestra, para el período que elijas:

- Ventas, costo de lo vendido, ganancia y margen.
- Gráfico de barras por día, donde cada barra se parte en costo y ganancia.
- Reparto por forma de pago.
- Fiado por cobrar, cuánto se fió y cuánta deuda se rebajó en el período.
- Los productos que más ganancia dejaron, **quién abonó** y **a quién se le fió**.

Los dos últimos son la misma lista al revés: uno la plata que entró y otro la mercadería
que salió fiada, los dos **del período elegido**. Para ver quién debe hoy — que es otra
pregunta, sin fechas — está Clientes y fiados, con su filtro "debe" y su hoja para
imprimir.

**"Deuda rebajada" y "Quién abonó" no dan el mismo número, y es correcto.** La tarjeta suma
todo lo que bajó el saldo: los abonos **y los ajustes a mano**. El panel lista solo abonos
de verdad, o sea plata que alguien pasó. Un ajuste también rebaja la deuda pero nadie
pagó, así que no tiene sentido decir que ese cliente "abonó". El pie de la tarjeta muestra
el reparto (`$X en abonos · $Y por ajustes`) y el panel repite abajo cuánto se fue en
ajustes.

Con "Fiado en el período" y "A quién se le fió" pasa lo mismo al revés: un ajuste a mano
que **sube** la deuda entra en la tarjeta y no en el panel, porque nadie se llevó
mercadería. El panel lo dice abajo.

Los gráficos son SVG generados por el propio plugin: no cargan ninguna librería externa ni
hacen llamadas a servicios de terceros.

La ganancia es venta menos costo de la mercadería. No descuenta gastos fijos como arriendo,
sueldos o servicios.

### La planilla del mes, para quien lleve las cuentas

En Reportes, al lado del **Resumen de *mes***, está **Planilla de *mes* (CSV)**. El
resumen es de totales y es para mirarlo; la planilla es el detalle: **una fila por
venta**, con boleta, fecha, hora, cliente, RUT, cuántos productos, unidades, bruto,
descuento, redondeo, total, forma de pago, estado y lo devuelto. Al final va la fila
de totales.

Las cuatro columnas de plata cuadran entre ellas: **bruto − descuento + redondeo =
total**. Y el total de la columna, menos lo devuelto, es exactamente la cifra de
Ventas que Reportes muestra para ese mes.

La otra cara está en **Gastos**: el enlace **Descargar estos gastos (CSV)**, que baja
el período que estés mirando con su categoría, su detalle, su proveedor y cómo se
pagó. Van en dos archivos y no en uno porque ventas y gastos mezclados en la misma
hoja no se pueden sumar por columna.

Los dos se abren derecho en Excel, en columnas y con los montos sumables.

### Efectivo que debería haber en caja

En Reportes, la última tarjeta de arriba dice **Efectivo en caja**: lo que debería haber en
el cajón **hoy**, no en el período elegido. Es el mismo número que el corte del día:
efectivo inicial + ventas en efectivo + abonos en efectivo + ingresos de caja − gastos
pagados en efectivo − devoluciones. Si el período que estás mirando es un solo día, la
tarjeta usa ese día.

### Gastos

**POS → Gastos** registra lo que sale de la caja, por categoría. Arriba tiene los
mismos rangos que Reportes (hoy, últimos 7 días, este mes, este año…) más un
**Desde / Hasta** para elegir cualquier período.

Hay una distinción que conviene tener clara: la **mercadería** que le compras al
proveedor no se resta a la utilidad del período, porque su costo ya entra al
reporte cuando ese producto se vende. Si se restara dos veces, un mes con mucha
compra de stock aparecería en pérdida aunque el negocio vaya bien. Por eso los
reportes separan:

- **Ganancia bruta** = ventas − costo de la mercadería vendida.
- **Gastos operativos** = arriendo, luz, agua, sueldos, ferias, equipamiento.
- **Utilidad final** = ganancia bruta − gastos operativos.

La compra de mercadería se guarda igual, para tener el historial de compras a
cada proveedor.

### A quién le compro

Arriba de los movimientos, en **Gastos**, está la tabla de proveedores del período:
cuántas compras, cuánto en total, cuándo fue la última y cuánto de eso fue
mercadería. Toca un proveedor y la tabla de abajo se queda solo con los suyos.

Son los gastos que tienen el campo **Proveedor** lleno: el arriendo y la luz
también cuentan si les pusiste a quién se le paga.

**Escribe el nombre una sola vez.** Al anotar un gasto o una compra, el campo
Proveedor ofrece los que ya usaste: conviene elegir de ahí. Si escribes
"Distrib. Sur" donde siempre pusiste "Distribuidora Sur", quedan como dos
proveedores distintos y los totales se parten en dos.

Las mayúsculas y las tildes no importan —"panadería elena" y "Panadería Elena"
son el mismo— y los espacios de más se limpian solos. Lo que sí parte a un
proveedor en dos es escribirlo de otra manera, y para eso está **"¿El mismo
proveedor aparece dos veces?"**: eliges el nombre que sobra, escribes el bueno y
los dos quedan como uno. Cambia en todos sus gastos, también en los de otras
fechas.

Y el botón **Descargar estos gastos (CSV)** respeta el filtro: si estás viendo
solo un proveedor, el archivo trae solo lo suyo.

### Ingresar efectivo

El espejo del retiro. Para cuando entra plata al cajón que no viene de una venta: pones
cambio para dar vuelto, devuelves lo que habías sacado, o traes plata de tu bolsillo. El
botón **Ingresar efectivo** está en Vender y en Gastos, y abre una ventana con el monto,
de dónde salió y la fecha.

- Por defecto **solo sube el efectivo en caja**: el corte del día cuadra, pero la ganancia
  no se mueve. Es lo correcto para la plata que uno mismo pone.
- La casilla **"Además es un ingreso del negocio"** lo suma también a lo que ganó el
  negocio, para la plata que sí entró por algo que no fue una venta del POS.
- En el corte de caja aparecen como **Entradas de efectivo**, con su detalle, y como una
  fila más en Dinero en caja.
- Se listan y se borran en Gastos, en su propia sección.

Los ingresos viven en su tabla `wp_mipos_cash_in`, **no** entre los gastos: en la tabla de
gastos un monto siempre significa que salió plata, y varios lugares del código cuentan
con eso.

### Ventas: revisar y corregir lo ya vendido

Menú **POS → Ventas**. El listado de todo lo vendido, con filtros de fechas, forma de
pago y estado. Cada venta muestra qué se llevó el cliente.

El botón **Corregir** abre cuatro campos: **forma de pago**, **cliente**, **día** y
**nota**. Sirve para el caso de siempre: se cobró como pagada y en realidad era fiada.

- **Pasarla a fiado** le suma la deuda al cliente **con la fecha de la venta**, no con la
  de hoy, revisando antes que le alcance el cupo.
- **Devolverla a pagada** borra ese movimiento de la cuenta del cliente.
- **Cambiar la forma de pago cambia el corte de caja de ese día.** Sale dicho en pantalla.
- **Anular la venta** devuelve el stock a bodega y la saca de Reportes, del corte y de
  Productos vendidos. No se borra: queda como anulada y se puede encontrar filtrando.

Dos cosas que **no** se pueden hacer, a propósito:

- **Cambiar productos, cantidades o precios.** Eso recalcularía costos y stock; para eso
  está el editor de pedidos de WooCommerce.
- **Deshacer un fiado al que ya se le abonaron cosas.** Ese abono se repartió entre las
  ventas fiadas del cliente, y desarmarlo descuadraría su cuenta sin avisar. La pantalla
  se niega y dice qué hacer: ajustar la deuda a mano desde la ficha del cliente. Sí se
  puede cambiar la nota, que no toca la deuda.

Las ventas de la tienda online se listan igual, pero **no se corrigen desde acá**: traen
pasarela de pago y envío que este plugin no conoce. Se ofrece el enlace a WooCommerce.

### Compras Productos

Menú **POS → Compras Productos**. Es lo mismo que anotar un gasto de categoría
"mercadería" — misma tabla, misma cuenta en Reportes y en el corte — pero pensado para
usarlo mientras se desembala el pedido: sin elegir categoría, con el buscador de productos
siempre a la vista y, sobre todo, **guardando solo lo que llevas anotado**.

Si cierras la página a media compra, al volver está todo: proveedor, productos, cantidades
y costos. Aparece un aviso *"Tienes una compra a medio anotar"* con un botón para
descartarla. Al guardar la compra, el borrador se limpia.

**El borrador vive en ese navegador y ese aparato.** Si empiezas en el teléfono no aparece
en el computador, y una ventana de incógnito lo pierde al cerrarse. Se guarda en el
almacenamiento del navegador, no en cookies: una cookie viajaría al servidor en cada
petición y topa en 4 KB.

**Desde el teléfono puedes escanear los productos con la cámara.** Sale un botón
"Escanear con la cámara" junto al buscador: apuntas al código y el producto entra como
línea de la compra, uno tras otro, sin teclear. Volver a escanear el mismo **suma una
unidad**, que es una forma cómoda de ir contando lo que sale de la caja. Si el código no
está en el catálogo, lo dice encima del vídeo y no agrega nada — para eso está
"+ Producto nuevo".

El botón solo aparece donde el navegador puede: **Android con Chrome o Edge**. En el
computador y en iPhone, en su lugar hay una línea que lo explica. No usa ninguna
librería: el lector de códigos viene en el propio navegador.

#### El descuento del proveedor

Sobre la tabla hay un **Descuento del proveedor** en porcentaje. Se le pone a todo lo que
vayas agregando — el 10 % de siempre — y cada producto trae además **su propia casilla
Dto %** en la fila.

- Si a un producto **no** se lo hacen, le pones 0 en su fila. Ese queda **marcado** y ya no
  sigue al general: si después subes el general de 10 a 12, él se queda como estaba.
- Si a otro le hacen un 25 %, lo mismo pero con 25.
- **Aplicar a todos** vuelve a enganchar a todos al general, para cuando te equivocaste o
  al final el descuento resultó parejo.
- Bajo cada descuento dice a cómo queda la unidad, y la suma de abajo muestra el total con
  descuento, el de antes y cuánto te descontaron — ese es el número para comparar contra
  el papel del proveedor.

**Lo que se guarda como costo del producto es el precio ya con el descuento**, que es lo
que pagaste de verdad y lo que tiene que mandar en los márgenes.

#### Los dos costos

Como no siempre te hacen el descuento, se guardan **dos** costos por producto:

| | Qué es | Dónde manda |
|---|---|---|
| Costo | Lo que pagaste, ya con descuento | Los márgenes: Reportes, Productos vendidos, el corte |
| Costo normal | El precio de lista del proveedor, sin descuento | Es con el que arranca la fila al agregar el producto a una compra |

Sin esa separación, la compra siguiente arrancaba del precio ya rebajado y el 10 % se
aplicaba **sobre el 10 % anterior**, bajando el costo un poco más en cada compra.

En la fila, bajo el costo, aparece "última compra: $57.150" cuando lo que pagaste la vez
pasada no es el precio de lista. El costo normal se anota solo cada vez que guardas una
compra; el que se ve y se edita en el Catálogo sigue siendo el otro, el que pagaste.

**Cada compra guarda qué productos trajo.** En la lista de abajo, y también en
Gastos → Movimientos del período, cada compra tiene un **Ver los N productos** que se
despliega con el detalle: cuántas unidades de cada uno, a qué costo y cuánto sumó.

Igual que desde Gastos, al guardar la cantidad entra al stock y el costo del producto queda
en lo que pagaste esta vez. El bloque de mercadería **sigue estando en Gastos**: esta
pantalla es un camino más cómodo, no un reemplazo.

### Cotizaciones: cuándo se dan por vendidas

Cuando cargas una cotización en Vender —o cuando acabas de guardarla—, el carrito
queda **enganchado** a ella: al cobrar, esa cotización pasa a **Vendida** y queda
apuntando a esa venta. Mientras está enganchada lo dice en el panel del cobro:
**"Al cobrar se cierra COT-00006"**, con un **Soltar** al lado.

Qué la mantiene y qué la suelta:

| En el carrito | ¿Sigue enganchada? |
|---|---|
| Cambias cantidades o precios | sí |
| Quitas una línea: le vendes solo una parte | sí |
| **Agregas un producto que no estaba en la cotización** | **no**: se suelta y te avisa |
| Vacías el carrito | no |

O sea que si cotizas un trabajo y después, con ese mismo carrito, armas una venta
distinta, la cotización se suelta sola en cuanto aparece el primer producto que
no era de ella.

**Si alguna quedó mal marcada**, en el listado de Cotizaciones tienes **"No era
esta venta"**: la cotización vuelve a Abierta y la venta **no se toca** — esa
venta existió y se cobró, solo no era de esa cotización.

### Catálogo: precios, costos, stock y códigos

Menú **POS → Catálogo**. La lista de productos con **cuatro campos que se editan ahí
mismo**: precio, costo, stock y código de barras. Cada uno se guarda solo al salir de él y
deja un visto verde; si algo falla, lo dice en la misma fila.

Lo demás — nombre, categoría, imagen, descripción — sigue en WooCommerce, y el nombre de
cada producto es el enlace para llegar ahí.

#### Cobrar redondo en efectivo

Se enciende en **Ajustes → General**, en "Redondear lo que se cobra en efectivo",
eligiendo **al $100 de arriba** (el que hace algo con tus precios; los de $10 y $50
casi nunca cambian nada porque tus totales ya son múltiplos de $10).

Con eso puesto, una venta de $4.990 **se cobra $5.000**: en Vender aparece una
línea "Se cobra" con el monto y cuánto es el redondeo, y la boleta lleva una línea
"Redondeo $10". El vuelto se calcula contra lo que se cobra, así que si te pasan
$5.000 dice "Vuelto: $0" y no "$10".

Eso hace que el cajón cuadre con el corte al peso, en vez de terminar el día con
plata de más que no aparece en ninguna parte.

Tres cosas que conviene saber:

- **Siempre hacia arriba, nunca hacia abajo.** Si redondeara al más cercano, un
  carro que suma $28.940 bajaría a $28.900 y estarías regalando $40.
- **No siempre redondea.** Solo si la diferencia no pasa de $50 ni del 5 % de la
  venta. Por eso ese carro de $28.940 se cobra exacto —llegar a $29.000 costaría
  $60— y un producto de $250 no se cobra $300. Vender pasa a decir el monto
  exacto en esos casos, sin la línea "Se cobra".
- **Solo el efectivo.** La transferencia, el débito y el fiado se cobran al peso,
  y el pago repartido tampoco se toca.

Si corriges una venta y la pasas a transferencia, el redondeo se quita solo y la
venta vuelve a valer lo que valía.

#### El margen: cuánto deja cada producto

Entre **Costo** y **Stock** hay una columna **Margen**, que es lo que queda del precio
después del costo. Va en verde cuando llega al porcentaje que pusiste en **Ajustes**
(15 % de fábrica) y en **rojo cuando no llega**. Si no hay costo anotado, o no hay precio,
sale un guion: no es cero, es que no se puede saber.

**El margen se mide sobre el precio que se cobra hoy.** Si el producto está en oferta, la
cuenta se hace con la oferta —que es lo que entra al cajón— y la celda lo dice: "sobre la
oferta $1.990". Por eso un producto puede tener 5.990 de precio, 3.000 de costo y margen
en rojo: lo que se está cobrando son 1.990.

Arriba de la lista, el desplegable **Margen** deja quedarte solo con los que importan:

- **Se venden bajo el costo** — cada venta deja menos plata de la que cuesta reponerlo.
- **Margen bajo** — dejan algo, pero menos de lo que pediste en Ajustes.
- **Sin costo anotado** — no se puede saber si dejan ganancia. El costo lo pone la compra
  al proveedor, o se escribe aquí mismo.

Los dos primeros también aparecen en **Reportes**, en "Qué tengo en bodega", con el enlace
para venir directo a arreglarlos. Ese aviso **solo sale si hay algo que arreglar**.

#### Subir precios a los marcados

Marcas los productos con su casilla y usas el panel de arriba. **No se guarda nada**: los
precios nuevos se escriben en la tabla para que los veas, y el que guarda es el
**Guardar cambios** de siempre. Debajo de cada precio cambiado queda un "antes $4.990", y
si te arrepientes está **Deshacer** (mientras no recargues la página).

Cuatro maneras de calcularlo:

| Cómo | Qué hace |
|---|---|
| **Un paso de la escalera** | Sube al siguiente precio de los que tú usas: 1.490 → 1.990 → 2.490 → 2.990. Bajo los $1.000, al siguiente $100 |
| **Un porcentaje** | Sube ese % y redondea |
| **Un monto fijo** | Suma esos pesos y redondea |
| **Dejarlos en el margen que quiero** | Calcula el precio que deja ese margen sobre el costo, redondeando **hacia arriba** para que no quede por debajo |

Y el redondeo, que por omisión es **al peldaño** — los precios que terminan en 490 o 990,
que son el 91 % de los tuyos — o si prefieres: que termine en 90, múltiplo de $100, o sin
redondear. Bajo los $1.000 el peldaño es el $10, para que un producto de 300 no salte a
490.

Dos cosas que el panel te va a decir y conviene entender:

- **"3 se quedan igual"**: un 10 % sobre 1.990 no llega al siguiente peldaño, así que esa
  fila no se mueve. Si quieres moverla igual, usa **un paso**.
- **"2 bajan de precio"**: pasa con "dejarlos en el margen que quiero". Un producto que ya
  daba 60 % de margen, al pedirle 30 %, **baja**. Por eso se cuenta aparte.

Se trabaja **por página**: los marcados de las 50 que estás viendo.

#### Poner códigos de barras en serie

La pestaña **Poner códigos** trae **solo los productos que aún no tienen ninguno**, y dice
cuántos faltan.

1. El cursor ya está puesto en el primero.
2. Escaneas con el lector.
3. Se guarda solo y **el cursor salta al siguiente**.

No hay que tocar el teclado ni el ratón: agarras el producto, pitas, agarras el siguiente.

- Los que vas marcando **se quedan en la lista** con su visto. No desaparecen a propósito:
  si la lista se recolocara sola, el de abajo subiría justo cuando vas a escanearlo.
- Si el código ya lo tiene otro producto, lo dice con el nombre de ese producto y **el
  cursor no se mueve**, para poder corregir sin perder el sitio.
- Al terminar la página avisa, y se pasa a la siguiente con el paginador.

El buscador también está en esta pestaña, y es lo que sirve cuando tienes **un**
producto en la mano y no quieres pasar páginas: buscas por nombre o SKU, queda esa fila,
le pones el código y listo. Ahí no se busca por código de barras, porque los de esta
pestaña son justamente los que no tienen.

#### Guardar el progreso

Cada campo se guarda solo al salir de él, pero eso deja dos huecos: el que quedaste
escribiendo con el cursor todavía dentro, y el que no sabes si llegó. Para eso está
**Guardar cambios**, arriba y al pie de la lista.

- El botón dice **cuántos cambios hay sin guardar** — "Guardar cambios (3)" — y está
  apagado cuando no hay ninguno.
- Mientras escribes, el campo se pone **ámbar** y la fila muestra un punto: eso es lo que
  falta por guardar. Al guardarse pasa a ✓.
- Si alguno no se puede guardar — un código repetido, por ejemplo — queda marcado con
  ✕ y con el motivo debajo, y el botón vuelve a contarlo.
- Si intentas salir de la página con algo sin guardar, el navegador pregunta.
- Y si le das a **Imprimir códigos** con un código a medio corregir, se guarda primero:
  la etiqueta tiene que salir con el código nuevo, no con el viejo.

#### Imprimir los códigos de barras

Para el producto que **no trae código impreso de fábrica**: el que se envasa en la
tienda, el que llegó suelto, el que se codificó a mano. Se imprime la etiqueta, se pega,
y ese producto se vende pasando el lector como cualquier otro.

1. Marca los productos en la lista. La casilla está al lado del nombre, y **apagada en
   los que todavía no tienen código** — no hay nada que imprimir. Si le pones el código
   ahí mismo, la casilla se enciende sola.
2. **Imprimir códigos** abre la hoja en otra pestaña.
3. Ahí eliges el tamaño, cuántas copias de cada uno, si va el precio y si van las líneas
   para recortar. **Rehacer la hoja** la vuelve a armar con lo elegido.
4. **Guardar como PDF o imprimir**, igual que los demás documentos.

| Tamaño | Etiqueta | Por hoja |
|---|---|---|
| Chica | 38 × 21 mm | 65 |
| Mediana | 48 × 26 mm | 40 |
| Grande | 64 × 34 mm | 24 |

Cada etiqueta lleva el nombre, el código dibujado, el código en números y, si lo pides,
el precio — el que cobra el POS, o sea el de oferta cuando la hay.

**Se imprime el código que el producto ya tiene**, no uno nuevo. Al escanear la etiqueta
tiene que salir exactamente lo que está guardado, o el POS no encontraría el producto.
Según cómo sea el código, se dibuja como EAN-13 (los 13 dígitos de la mercadería), EAN-8
o Code 128 (cualquier otra cosa: códigos cortos, con letras o con guiones).

La hoja avisa de dos cosas: de los productos **sin código**, que no salen, y de los
códigos que **quedan muy finos** para el tamaño elegido, donde el lector puede fallar. En
ese caso, una etiqueta más grande; y si sigue avisando, el código es demasiado largo para
el papel y conviene cambiárselo por uno más corto.

#### Escanear con la cámara del teléfono

En el mismo modo, si el navegador lo permite, aparece **Escanear con la cámara**. Sirve
igual que el lector: cada código leído rellena la fila, la guarda y pasa a la siguiente.

- **En Android con Chrome o Edge funciona; en iPhone no.** Cuando el navegador no lo trae,
  el botón directamente no aparece.
- Necesita que la página vaya por **HTTPS**, que es el caso del sitio.
- No usa ninguna librería: es el lector de códigos que trae el propio navegador.
- **Después de cada código, aparta el producto de la cámara.** Acá la cámara espera a
  no ver nada medio segundo antes de leer el siguiente: así el número de serie de una
  caja, que va en el mismo cuadro que el código de barras, no se guarda en el producto
  de abajo. El aviso sobre el vídeo te lo recuerda.
- El primer código va a la fila que hayas tocado antes de abrir la cámara; si no tocaste
  ninguna, a la primera que falte.
- Se cierra con **Cerrar**, tocando fuera del recuadro o con el botón **Atrás** del
  teléfono, igual que en Vender y en Compras Productos. La cámara se apaga en cualquiera
  de los tres casos, y también si te vas a otra app.

### Importar datos

**POS → Importar datos** acepta estos tipos de CSV:

| Archivo | Columnas | Qué hace |
|---|---|---|
| Clientes | `nombre,telefono,documento,email,direccion,fiado,cupo,saldo_inicial,notas` | Crea o actualiza clientes. `saldo_inicial` carga la deuda que ya traían. |
| Productos | `id,sku,codigo_barras,nombre,costo` | Actualiza productos existentes. Los busca por id → sku → código de barras → nombre exacto. |
| Gastos | `fecha,categoria,descripcion,proveedor,monto,medio_pago` | Carga el historial de gastos. |
| Gastos del sistema anterior | `fecha,categoria,descripcion,proveedor,monto,medio_pago` | Iguales que arriba, pero quedan marcados como históricos: se ven en **Gastos** y **Reportes no los resta**. |
| Histórico de otro sistema | `fecha,tipo,descripcion,contraparte,medio_pago,monto,anio,linea` | Carga ventas y gastos de antes de este plugin, para verlos en **POS → Histórico**. `tipo` es `venta`, `abono_venta`, `gasto` o `abono_gasto`. `anio` y `linea` identifican cada fila para que reimportar el mismo archivo no la duplique. |
| Ventas del sistema anterior | `anio,linea,fecha,producto,producto_id,cantidad,total_linea,costo_unitario,medio_pago,cliente` | Crea un **pedido de WooCommerce** por cada venta antigua, con el costo de cada línea, para que **Reportes** calcule ganancia y margen de esos años. Las filas con el mismo `anio`+`linea` forman un pedido. |

Acepta separador coma o punto y coma, y montos escritos como `12.500` o `12500`.
Las columnas que no reconoce las ignora, así que puedes subir el archivo tal como
lo exporta tu otro sistema.

**Siempre prueba primero.** La casilla "solo probar" viene marcada: lee el
archivo, te dice cuántas filas entrarían y qué filas tienen problemas, y no
guarda nada. Desmárcala recién cuando el resultado se vea bien.

El saldo inicial de un cliente solo se carga si su cuenta está en cero, así que
volver a subir el mismo archivo no duplica la deuda.

### El respaldo que se guarda solo

Además del botón **Descargar respaldo completo (ZIP)**, el plugin guarda **uno cada
semana** en el servidor y conserva los ocho últimos. Se ven y se bajan en
**Importar datos**, en la lista "Los que se guardaron solos".

Llevan lo que solo vive en el POS: clientes, libro de fiados, gastos, ingresos de
efectivo, cotizaciones e histórico. Las ventas no van — esas son pedidos de
WooCommerce y las trae cualquier respaldo del sitio.

- Se apaga en **Ajustes → General**.
- El archivo **no se puede bajar desde su dirección**: está en una carpeta tapada
  y solo sale desde el panel, porque lleva los teléfonos y las deudas de tus
  clientes.
- El reloj de WordPress se dispara con las visitas al sitio. Si pasan más de 15
  días sin que se guarde uno, **Reportes lo avisa** — y el aviso se apaga solo en
  cuanto se hace.

Esto **no reemplaza** bajar el ZIP de vez en cuando y guardarlo fuera del hosting:
si se cae el servidor, se caen también los respaldos que viven en él.

### Reemplazar saldos al importar

Al importar clientes, **a quien ya debe algo no se le toca el saldo**. Es lo que evita que
volver a subir el mismo archivo duplique la deuda.

Cuando el archivo trae los saldos buenos —por ejemplo un reporte de deudas recién
exportado del sistema anterior— se marca **"Reemplazar el saldo de los clientes que ya
deben algo"**. Entonces manda el archivo: se anota la **diferencia** como un ajuste, así
que la cuenta queda en el saldo del archivo **sin borrar el historial** de movimientos.

Conviene subirlo primero con "Solo probar" y la casilla marcada: el resumen lista cliente
por cliente qué saldo tiene hoy y a cuál pasaría, sin escribir nada.

**Ojo con dos cosas**: el saldo del archivo pisa lo que hayas fiado por el POS después de
exportarlo, y el importador reescribe teléfono, documento, correo, dirección y notas con
lo que venga en el CSV.

### Cobrar un fiado

Entra a la ficha del cliente y registra el abono. El abono se aplica a las ventas fiadas
más antiguas primero; cuando una queda cubierta, su pedido pasa a "Completado"
automáticamente.

### Abonos: toda la plata que entró a pagar fiados

**POS → Abonos**, justo debajo de Clientes y fiados. La ficha del cliente muestra los
abonos de uno; acá están los de todos, uno por fila: fecha y hora, cliente (con su
teléfono, y el nombre lleva a su ficha), monto, medio de pago, la nota, **cuánto
quedó debiendo** y quién lo anotó. Cada fila trae su **Comprobante**, el mismo que se
le entregó al cliente.

Arriba, el total del período con cuántos abonos y de cuántos clientes, y **cómo
pagaron**: efectivo, transferencia, débito y crédito por separado. El de efectivo es
el que tiene que estar en el cajón.

Se filtra por:

| Filtro | Para qué sirve |
|---|---|
| Período | Hoy, 7 días, 30 días, este mes (el de entrada), mes pasado, este año, o desde/hasta |
| Buscar | Nombre, teléfono o RUT del cliente, o la nota del abono ("pagó la hija") |
| Medio de pago | Solo los de efectivo, o solo las transferencias, para cuadrar el banco |
| Monto desde / hasta | Por ejemplo, los abonos de más de $20.000 |
| Registró | Quién lo anotó. Sale solo si anotan dos o más personas |

Se ordena por fecha, cliente o monto tocando el título de la columna (en el teléfono,
con los botones de "Ordenar por"). **Bajar en CSV** baja exactamente lo que se está
mirando, con el total al final.

Tres cosas que conviene saber:

- **El monto es lo que bajó la deuda**, no lo que pasó por el mostrador. Si debía
  $7.500 y pagó con $10.000, el abono es de $7.500 y la nota dice "Pagó $10.000,
  vuelto $2.500". Es lo que se quedó en el cajón.
- **"Quedó debiendo"** es cómo quedó su cuenta en el momento de anotar ese abono, lo
  mismo que dice su comprobante. Si después volvió a fiar, la ficha dice lo de hoy.
- **Los números calzan con Reportes al peso.** En Reportes, el monto de los abonos es
  un enlace —en "Plata que entró", en "Deuda rebajada" y en "Quién abonó", donde además
  el monto de cada cliente lleva a *sus* abonos del período—, y la lista a la que
  llega suma exactamente ese número. Si un día no calzaran, algo está mal.

Los abonos se registran donde siempre: en Vender (**Abonar**) o en la ficha del
cliente. Esta pantalla es para mirarlos.

### Estado de cuenta

Para el cliente que pregunta cuánto debe. El botón **Estado de cuenta** aparece en su ficha
y en el listado, y solo para los que deben algo. Abre una hoja tamaño carta con:

- El logo y los datos del negocio.
- Nombre, RUT y teléfono del cliente.
- **Debe: $X** en grande.
- Las compras fiadas pendientes, con lo abonado y lo que queda de cada una.
- Los movimientos: fiados, abonos y ajustes, con su fecha. En cada fiado sale **qué se
  llevó**, sacado del pedido, no un número de boleta a secas.
- Una línea para firmar "Recibí conforme".

Arriba hay tres botones, que **no salen en el papel**:

- **Guardar como PDF o imprimir** — lo hace el navegador, sin librerías.
- **Descargar imagen** — un PNG del documento.
- **Compartir** — solo aparece si el navegador sabe compartir archivos (Android suele;
  Firefox de Android y Safari de escritorio no). Manda la imagen directo a WhatsApp.

La imagen se dibuja **al ancho de la hoja, no al de la pantalla**: sacada desde el
teléfono sale igual que el PDF, no con el texto reacomodado.

La hoja usa el molde compartido `MIPOS_Doc`, el mismo que va a usar la cotización.

### Buscar a quién cobrar

La lista de **Clientes y fiados** tiene una barra de filtros pensada para eso:

| Filtro | Para qué sirve |
|---|---|
| Estado | Con deuda, al día, con fiado habilitado, sin fiado, o pasados de cupo |
| Debe desde / hasta | Acotar por monto: por ejemplo solo los que deben más de $20.000 |
| Sin abonar hace | Los que llevan más de una semana, un mes, tres meses… sin pagar |
| Ordenar por | Nombre, deuda más alta, deuda más antigua o movimiento más reciente |

Se combinan entre sí, y las tarjetas de arriba muestran el total de lo filtrado, así
que "con deuda + sin abonar hace más de 2 meses + ordenado por deuda" te da la lista
de cobranza del día. Cada fila muestra además cuándo fue el último abono y el último
fiado, y marca a los que se pasaron del cupo.

## Cómo se guardan los datos

- **Cada venta es un pedido real de WooCommerce**, no una tabla aparte. Así el stock, los
  informes y los impuestos de WooCommerce siguen funcionando igual.
  - Venta pagada → pedido **Completado**, con fecha de pago.
  - Venta fiada → pedido **En espera** hasta que se paga. El stock se descuenta igual,
    porque el producto ya salió de la tienda.
- Cada línea del pedido guarda el costo del producto **en el momento de la venta**
  (`_mipos_unit_cost`), para que un cambio de costo futuro no distorsione la utilidad
  histórica.
- Metadatos útiles en el pedido: `_mipos_customer_id`, `_mipos_credit`, `_mipos_paid`,
  `_mipos_cash_received`, `_mipos_change`, `_mipos_seller_id`.
- La cuenta corriente vive en `wp_mipos_ledger`. Signo positivo = aumenta la deuda,
  negativo = la reduce. El saldo es la suma de la columna `amount`.

## Puntos de extensión

```php
// Permitir vender sin stock.
add_filter( 'mipos_allow_oversell', '__return_true' );

// Cambiar las formas de pago del POS.
add_filter( 'mipos_payment_methods', function ( $methods ) {
    $methods['app'] = 'Transferencia por app';
    return $methods;
} );

// Hacer algo después de cada venta (imprimir, avisar por WhatsApp, etc.).
add_action( 'mipos_sale_created', function ( $order, $args ) {
    // ...
}, 10, 2 );
```

## Notas y límites

- Un producto con nombre **no se queda con una dirección `auto-draft-N`**: si llega a
  guardarse así, el slug se vuelve a sacar del nombre y la dirección vieja responde con un
  301 (`MIPOS_Product_Slug`). Cambiar el precio desde el Catálogo no la toca.
- Los productos **variables** no se escanean como tales: el código de barras va en cada
  variación, que es lo que realmente se vende.
- El plugin **no borra sus tablas al desinstalarse**. Si quieres eliminar los datos,
  bórralas a mano desde la base de datos.
- La ventana de alta rápida crea productos simples. Para productos con variaciones se usa
  la ficha normal de WooCommerce.
- Los reportes recorren hasta 5.000 pedidos por período. Para volúmenes mayores conviene
  agregar caché.
- El histórico importado (**POS → Histórico**) no crea pedidos de WooCommerce ni entra a
  los Reportes normales: es solo el resumen del sistema anterior (ingresos, abonos y
  gastos por año), porque ese historial no trae costo por producto y no se puede calcular
  margen. Se importa desde **POS → Importar datos**, tipo "Histórico de otro sistema".
- Las ventas antiguas **sí** pueden entrar a Reportes: el tipo "Ventas del sistema
  anterior" crea un pedido real por cada una, con el costo de cada línea en
  `_mipos_unit_cost`. Esos pedidos llevan `created_via = mipos-historico`, **no descuentan
  stock** (se marcan como ya descontado, porque esa mercadería salió hace tiempo) y **no
  envían correos**. Se borran de una vez desde **POS → Histórico**. Como son miles, la
  importación se procesa por tandas con una pantalla de avance que se recarga sola.
  El costo usado es el actual del producto, no el de la fecha de venta, así que el margen
  histórico es una aproximación.
- Los gastos que vengan del sistema anterior se cargan con el tipo "Gastos del sistema
  anterior" y quedan marcados con `source = historico`. Aparecen en la pantalla de Gastos
  (con la etiqueta "histórico") pero **Reportes no los resta**: sus ventas no son pedidos
  de WooCommerce, así que restarlos daría pérdidas falsas. Reportes avisa cuando el
  período tiene gastos de este tipo escondidos.
