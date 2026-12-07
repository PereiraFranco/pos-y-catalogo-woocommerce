# POS y Fiados — Demo pública

Copia de `mipos` preparada para estar **abierta a cualquiera**: entrevistadores,
posibles clientes o curiosos entran con un botón, prueban el punto de venta
completo con datos de ejemplo y nadie ve ni toca lo de los demás. Todo se borra
cada día a las 04:00 (hora de Chile).

Lo que hace el POS está en `README.md`. Este documento cubre **solo lo que cambia
en la demo**: cómo se aísla a cada visitante, qué se cerró, cómo se instala y
cómo se prueba.

> **No se instala junto al `mipos` original.** Las dos copias declaran las mismas
> clases; si encuentra el otro cargado, esta avisa y no arranca.

---

## Cómo entra un visitante

1. El portafolio enlaza a `https://demo.tu-dominio/?mipos_demo=1`.
2. Esa dirección muestra una página propia (sin el tema) con un botón **Entrar a la
   demo**.
3. El botón crea una **cuenta temporal** (`demo_xxxxxxxxxx`, rol `mipos_demo`),
   le arma su tienda y lo deja en **POS → Vender** con la sesión abierta.

La cuenta no tiene contraseña conocida (es aleatoria y no se guarda en ninguna
parte) ni correo real (`@demo.invalid`, un dominio reservado). Se entra solo por
el botón; la sesión dura 6 horas o hasta que toca **Modo demo · Salir**, que lo
devuelve al portafolio.

**Su tienda trae:** los 56 productos de ejemplo (con imagen, código de barras,
costo y stock), 4 clientes con fiado, 14 ventas de los últimos 10 días (dos
fiadas y un abono), 4 gastos y una cotización. Así Reportes, el corte de caja y
la ficha del cliente no se ven vacíos la primera vez.

### Contra robots

| | |
|---|---|
| Nonce + campo trampa | Un formulario rellenado por un robot tonto rebota |
| Marca de tiempo firmada (HMAC) | Entre 2 s y 1 h desde que se cargó la página: un POST directo o instantáneo rebota |
| 3 cuentas por hora y 10 por día **por IP** | La IP se guarda solo como huella (`hash_hmac` con la sal del sitio), nunca en claro |
| Tope global de 300 cuentas activas | Llegado al tope: "La demo está llena, vuelve en un rato" |

Detrás de un proxy (Cloudflare, un balanceador) `REMOTE_ADDR` es el del proxy y
todos compartirían el límite. Para eso está el filtro `mipos_demo_ip`, que
decide de qué cabecera fiarse:

```php
add_filter( 'mipos_demo_ip', function ( $ip ) {
	return isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? $_SERVER['HTTP_CF_CONNECTING_IP'] : $ip;
} );
```

Solo con un proxy de verdad delante: sin él, esa cabecera la escribe el visitante.

---

## Cómo se aísla a cada visitante

El plugin original supone una tienda y un dueño. Acá hay cientos de desconocidos
con el mismo rol. El aislamiento vive en `includes/class-mipos-demo.php` y tiene
tres capas, elegidas para tocar el mínimo del código heredado:

| Qué | Cómo | Dónde |
|---|---|---|
| **Tablas propias** (clientes, fiados, gastos, ingresos, cotizaciones, histórico) | Cada visitante tiene sus 8 tablas: `wp_mipos_u{ID}_customers`, etc. | `MIPOS_Install::tabla()`: **el único sitio que nombra tablas**. Ninguna consulta cambió |
| **Productos** | Cada visitante recibe clones **privados** de las plantillas, con `post_author` = él | `MIPOS_Demo::sql_productos()` en las consultas de producto, y `wc_get_product()` de uno ajeno devuelve `false` dentro del POS |
| **Pedidos** | Todo pedido (y reembolso) que crea lleva la meta `_mipos_demo_owner` | `wc_get_orders()` se recorta por esa meta, y `wc_get_order()` de uno ajeno devuelve `false` dentro del POS |
| **Ajustes y caja** | Lo que era una opción global pasa a user meta del visitante | `MIPOS_Demo::opcion_get/set()` en Ajustes y en el corte de caja |

Las capas de productos y pedidos tienen **las dos mitades a propósito**: recortar
la lista y negar la carga por id. El POS acepta ids por la URL y por REST en
decenas de lugares (`/lookup?code=123`, `/returnable/{id}`, `?order_id=` de la
boleta…), y basta con que uno se escape para leer la venta de otro.

Los ids de cliente se repiten entre visitantes (cada uno empieza en 1, en su
tabla): el cliente 3 de A y el cliente 3 de B son personas distintas en tablas
distintas, y por construcción B no puede nombrar al de A.

El **administrador** sigue usando las tablas base, y dentro del POS no ve los
productos ni los pedidos de los visitantes. En el panel de WooCommerce sí los ve,
por si necesita revisar algo.

### Reglas para tocar el código (que no se rompa el aislamiento)

- **Tabla nueva** ⇒ su nombre sale de `MIPOS_Install::tabla()`, y va en
  `MIPOS_Demo::tablas_de()` para que el reinicio la borre.
- **Consulta de productos nueva** (SQL o `WP_Query`) ⇒ `MIPOS_Demo::sql_productos()`
  o `MIPOS_Demo::args_productos()`. Para buscar por SKU, `MIPOS_Demo::id_por_sku()`.
- **Consulta de pedidos por SQL directo** ⇒ `MIPOS_Demo::sql_pedidos()`. Las que
  van por `wc_get_orders()` ya están cubiertas.
- **Opción global nueva** ⇒ `MIPOS_Demo::opcion_get/set()`.
- **Acción que crea algo** ⇒ su tipo de cupo en `MIPOS_Demo_Guardia::cupos_por_accion()`
  (admin-post) o en `cupo_de_ruta()` (REST). Lo que no está en la lista no gasta
  cupo, pero sí pasa por el límite de peticiones.

`pruebas-demo/probar_http.py` falla si alguna de estas se olvida en las
pantallas que ya existen.

---

## Lo que se cerró

`includes/class-mipos-demo-guardia.php`:

| | |
|---|---|
| **Panel** | El visitante solo ve las pantallas del POS y de micatalogo. Cualquier otra (Escritorio, Perfil, WooCommerce) lo devuelve a Vender. Sin el pie con la versión de WordPress |
| **Capacidad** | `MIPOS_CAP` es `mipos_usar`, propia. El rol no tiene `manage_woocommerce` (le abriría todo WooCommerce) ni `upload_files` ni `edit_posts` |
| **API REST** | El visitante solo usa `mipos/v1`. Sin sesión no se listan usuarios (`wp/v2/users`) |
| **Subidas** | Ni imagen de producto ni logo de la boleta |
| **Respaldos** | Sin respaldo automático ni descarga de los guardados. El ZIP manual sí: exporta solo sus tablas |
| **Histórico** | No se pueden borrar los pedidos del histórico ni importar ventas históricas (crean pedidos por tandas) |
| **Importador** | Hasta 200 filas y 200 KB. Clientes, productos y gastos escriben (en lo suyo); el resto solo "probar" |
| **Correo** | El sitio **solo le escribe al administrador**. Y el POS ya no pone el correo del cliente en el pedido ni lo enlaza a un usuario de WordPress |
| **Tienda pública** | Se puede llenar el carrito, no comprar (ni por el checkout clásico ni por la API de bloques). Sin registro, sin reseñas, sin comentarios. El visitante no entra a "Mi cuenta" |
| **Sitio** | XML-RPC apagado entero, sin contraseñas de aplicación, `/?author=N` no entrega el usuario, cabeceras `X-Frame-Options`, `nosniff`, `Referrer-Policy` y `Permissions-Policy` (cámara solo para el mismo sitio: la usa el escáner) |

### Cupos diarios por visitante

| Ventas | Clientes | Productos nuevos | Gastos y compras | Cotizaciones | Ingresos | Abonos y préstamos | Importaciones | Devoluciones | Ediciones |
|---|---|---|---|---|---|---|---|---|---|
| 150 | 40 | 25 | 100 | 40 | 60 | 150 | 5 | 50 | 400 |

Más 120 peticiones por minuto al POS. Se cambian con el filtro `mipos_demo_cupos`.

---

## Reinicio diario

`includes/class-mipos-demo-reinicio.php`. Todos los días a las **04:00 hora de
Chile** (evento suelto que se reprograma cada día, para que el cambio de horario
no lo corra a las 3 o a las 5):

1. Por cada visitante, en tandas de 25: sus pedidos y reembolsos, sus productos,
   sus 8 tablas y su usuario.
2. Huérfanos: tablas `mipos_u%`, pedidos y productos con dueño que ya no existe
   (un reinicio cortado a la mitad, un usuario borrado a mano).
3. Las plantillas vuelven a la siembra: precio, costo, stock, código e imagen.
4. Transients del plugin (límites por IP, rankings).

Las imágenes de los productos no se borran: los clones comparten el adjunto de su
plantilla.

**POS → Demo pública** (solo el administrador) muestra cuántas cuentas hay, el
último y el próximo reinicio, y dos botones: **Reiniciar ahora** y **Volver a
sembrar las plantillas**. Lo mismo por consola:

```
wp mipos-demo reiniciar
wp mipos-demo sembrar
wp mipos-demo estado
```

### Cron de verdad

WP-Cron se dispara con las visitas: a las 4 de la mañana, sin tráfico, el
reinicio corre con la primera visita después. Para que sea a la hora, en
`wp-config.php`:

```php
define( 'DISABLE_WP_CRON', true );
```

y en el cron del hosting, cada 5 minutos:

```
*/5 * * * * wget -q -O - https://demo.tu-dominio/wp-cron.php?doing_wp_cron >/dev/null 2>&1
```

---

## Instalar en un WordPress dedicado

La demo va en **un WordPress solo para ella** (un subdominio, por ejemplo
`demo.tu-dominio`), no en el sitio del portafolio ni en una tienda real.

1. Probado con WordPress 7.1, WooCommerce 11 y PHP 8, en español de Chile.
2. Un **tema clásico** (Hello Elementor, o cualquiera con `get_header()`): las
   plantillas de micatalogo lo necesitan.
3. WooCommerce: moneda CLP, 0 decimales, separador de miles `.` y decimal `,`.
4. Subir `mipos-publico.zip` (se arma con `python make_zip_mipos_publico.py` desde
   `J:\FrancoLab`) y `catalogo/micatalogo.zip`. Activar los dos.
5. `wp mipos-demo sembrar`, o **POS → Demo pública → Volver a sembrar**.
6. Una página `/catalogo/` con el shortcode `[micatalogo]`.
7. En `wp-config.php`:

   ```php
   define( 'MIPOS_DEMO_PORTAFOLIO', 'https://tu-portafolio/' ); // a dónde vuelve al salir
   define( 'DISALLOW_FILE_EDIT', true );
   define( 'DISABLE_WP_CRON', true ); // con el cron del hosting de arriba
   ```

8. HTTPS obligatorio: el escáner por cámara no funciona sin él.
9. Sin caché de páginas (si el hosting instala LiteSpeed Cache u otro, desactivarlo):
   `/catalogo/` lleva un nonce para los filtros, y una copia en caché de más de un día
   los deja sin funcionar. La página de entrada de la demo ya manda `nocache_headers()`.

### Entorno local

`J:\FrancoLab\entorno\` levanta todo con Docker en `http://localhost:8898`
(administrador `admin` / `admin`), separado del entorno de la tienda:

```
cd J:\FrancoLab\entorno
docker compose -p francolab up -d
docker exec francolab-cli-1 sh /lab/entorno/montar.sh
```

En Git Bash, anteponer `MSYS_NO_PATHCONV=1` al `docker exec` (si no, convierte
`/lab/...` a una ruta de Windows).

---

## Pruebas

En `J:\FrancoLab\pruebas-demo\`, con el entorno arriba y la demo reiniciada
(`wp mipos-demo reiniciar` y `wp transient delete --all`, que limpia los
límites por IP):

| Script | Qué prueba |
|---|---|
| `probar_http.py` | Como un visitante, por HTTP: entrada (robots, trampa, límite por IP), que **B no vea ni toque nada de A** por REST ni por pantallas, el encierro del panel, la API cerrada, los bloqueos, el sitio sin sesión, la tienda sin compras y el correo |
| `probar_barrido.py` | Las 23 pantallas del POS, normales y en ventana, más cada documento enlazado desde ellas: sin avisos de PHP, con los `<div>` cuadrados y sin líneas nuevas en `debug.log` |
| `probar_reinicio.php` | Dos visitantes completos, una venta del administrador y una tabla huérfana; después del reinicio no queda nada de los visitantes y lo del administrador sigue. También los cupos y los ajustes por visitante |
| `estado.php` | Solo lee: qué tiene cada visitante ahora |

```
python pruebas-demo/probar_http.py
python pruebas-demo/probar_barrido.py
docker exec francolab-cli-1 wp --path=/var/www/html eval-file /lab/pruebas-demo/probar_reinicio.php
```

---

## Productos de ejemplo

`includes/class-mipos-demo-datos.php`: 56 productos inventados de un almacén
genérico (abarrotes, bebidas, limpieza, librería, tecnología, hogar, snacks), con
códigos EAN-13 válidos del prefijo `200` (reservado para uso interno, nunca choca
con uno de fábrica).

**16 van sin categoría a propósito**, con nombres hermanos de los que sí tienen
("Cable Lightning 2 m" al lado de "Cable USB-C 1 m"). Es lo que el categorizador
de micatalogo tiene que proponer, y muestra cómo aprende de los nombres.

Las imágenes (`demo/imagenes/`) las dibuja `herramientas/generar_imagenes.py` con
Pillow, leyendo la lista de productos de ese mismo archivo. Producto nuevo ⇒
agregarlo a la lista, correr el script y `wp mipos-demo sembrar`.

---

## Lo que queda fuera

- **Rendimiento de la preparación.** Crear la cuenta clona 56 productos y 14 ventas
  reales de WooCommerce: en el Docker local tarda unos 10 segundos (el botón dice
  "Preparando tu tienda…"). En un hosting normal debería ser bastante menos.
  Si molesta, lo primero es bajar el número de ventas de ejemplo.
- **Los visitantes comparten la biblioteca de medios** (solo lectura: no pueden
  subir nada) y las categorías de productos.
- **El administrador ve a los visitantes en el panel de WooCommerce** (pedidos y
  productos privados). A propósito: es quien mantiene la demo.
