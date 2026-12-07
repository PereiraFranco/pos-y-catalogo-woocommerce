# Catálogo y Filtros para WooCommerce (`micatalogo`) — v1.4.0

Plugin **separado** de `mipos`. No comparte código, tablas ni ajustes con él: vive en
`J:\FrancoLab\catalogo\`, usa el prefijo `MICAT_` y su propio menú en el panel.

Corre en dos sitios con el mismo código: la tienda para la que se hizo, y la **demo
pública de portafolio** junto a `mipos-publico` (ver «La demo pública», más abajo).

Lo instalable es **`catalogo/micatalogo.zip`** → Plugins → Añadir nuevo → Subir plugin.

---

## Qué hace

Muestra los productos en una grilla y los filtra **sin recargar la página**, con
contadores en cada opción. Tres formas de usarlo, las tres sobre el mismo código:

| | |
|---|---|
| **Widget de Elementor** | «Catálogo con filtros», en la categoría *Catálogo* del panel de Elementor. 53 controles, incluidos los de estilo. |
| **Shortcode** | `[micatalogo]`, con los mismos atributos que el widget. |
| **Interruptores** | En Ajustes, uno por página: **categorías y tienda**, **búsqueda de productos** y **ficha de producto**. **Vienen apagados**, y apagar uno devuelve esa página a la plantilla que tenía. |

Filtros: buscador por nombre, categoría, precio (tramos + rango a mano),
disponibilidad, ofertas, y seis formas de ordenar.

---

## Quién dibuja cada página

La tienda no usa las plantillas de WooCommerce. Sin esto no se entiende nada de lo que sigue:

| Página | Con el interruptor apagado | Cómo toma la plantilla |
|---|---|---|
| `/categoria/x/` y `/?s=x&post_type=product&dgwt_wcas=1` | Magical Products Display (MPD), plantilla 6459 | `template_include`, prioridad 997 y 998 |
| `/producto/x/` | Royal Addons, plantilla 3983 | `template_include`, prioridad 12 |
| Encabezado y pie | Header Footer Elementor | el gancho `get_header` |
| Buscador del encabezado | FiboSearch | agrega `dgwt_wcas=1` a la dirección |

Con un interruptor encendido, `MICAT_Takeover` devuelve su propia plantilla en la prioridad
**9999** y les gana a todos sin tocar la consulta principal ni sus ganchos. **Mientras esté
encendido, lo que se edite en Elementor para esa página no se ve**, pero tampoco se borra:
al apagarlo vuelve como estaba.

- **Categorías y búsqueda** (`templates/archivo.php`): migas, título y el catálogo. La categoría se fija en `incluir` y la búsqueda en `busqueda`, así que los filtros acotan dentro y «Limpiar» no las borra.
- **Ficha** (`templates/producto.php`): la ficha nativa de WooCommerce con `assets/css/ficha.css`, para conservar variaciones, avisos, galería y datos estructurados. `MICAT_Ficha` le agrega compartir, relacionados y vistos recientemente.

---

## Lo que arregla de la tienda actual

| Antes | Ahora |
|---|---|
| Títulos cortados a mitad de palabra | Dos líneas con puntos suspensivos; el nombre completo en el `title` |
| Título más grande que la foto | Manda la foto; el nombre queda legible pero secundario |
| Tarjetas de alturas distintas | Filas parejas y caja de foto de proporción fija (`object-fit: contain`, que es lo correcto para fotos sobre blanco) |
| Hay que apretar FILTRAR y recarga | Filtra solo, con rebote en el texto |
| No se sabe qué filtros hay puestos | Fichas con su «quitar», más «Limpiar todo» |
| En el teléfono los filtros estorban | Cajón inferior con botón «Filtrar (3)» |

Sin JavaScript sigue funcionando: los filtros son un formulario GET normal.

---

## El categorizador

**El problema que resuelve:** de los 700 productos de la tienda, unos 195 tienen
categoría. Un filtro por categoría llega a 1 de cada 4.

Son **tres pantallas del menú**, y el orden en que están es el orden en que conviene
usarlas:

| Pantalla | Para qué |
|---|---|
| **Categorías que faltan** | Inventar las categorías que la tienda todavía no tiene |
| **Sin categoría** | Ponerle la primera categoría a los que no tienen ninguna |
| **Sumar categorías** | Agregarle otra a los que ya tienen alguna |

Están separadas porque son tres trabajos distintos, y los dos últimos hasta guardan
distinto: el de «Sin categoría» **reemplaza** —así se va el «Sin categorizar» que
traían— y el de «Sumar» **agrega sin tocar** lo que el producto ya tiene.

### Propone, no decide

Aprende de los que ya están clasificados —saca las palabras de sus nombres y compara—
y un puñado de reglas fijas cubre lo que el aprendizaje no alcanza. **Nada viene marcado
y nada se guarda sin que marques.** Cada fila muestra en qué se basó:

> `Soporte Celular Cuna Con Ventoza` → Cargadores 55% — porque `celular soporte cuna`

Esa columna es lo que deja cazar un error que se repite en cuarenta productos sin
revisarlos uno por uno.

### Un producto puede estar en varias categorías

Un cargador USB es Electrónica y también es Hogar, y no hay por qué elegir. Por eso cada
fila muestra **todas las categorías como casillas**, no un desplegable: se marcan las que
correspondan, una, tres o las que sean. Las que propondría el categorizador van primero,
resaltadas y con su porcentaje; **ninguna viene marcada**. El enlace *«marcar las
sugeridas de toda la página»* hace el trabajo en lote cuando la lista viene bien.

Solo se resalta una candidata que se sostenga sola (del 20% para arriba y no muy lejos de
la primera), **la ganadora incluida**. El ranking interno siempre trae tres, pero pintar
una del 1% como sugerida sería ruido —y encima el botón de marcar la página entera se la
llevaría puesta—.

Hasta la 1.2.1 la ganadora entraba sin mirar su confianza: con «Seguridad mínima: todas»
la última página traía cincuenta productos al 7% marcados como sugeridos, y un click y
medio los aplicaba. La barra y el porcentaje de la columna «Seguridad» se siguen
mostrando igual —son informativos— y la casilla se sigue ofreciendo: lo que no
corresponde es que el botón de lote se la lleve. «Sumar categorías» tiene el mismo corte
relativo contra la primera de su fila.

Esto también cambia cómo se lee la medición: **proponer una categoría que el producto
todavía no tenía no es necesariamente un error**, puede ser la segunda que le faltaba.
Por eso esa lista no se llama «en qué se equivocó» sino «dónde propuso otra categoría»,
y muestra **todas** las que el producto ya tiene, no solo la primera.

### Medido, no estimado

El botón «Medir qué tan bien adivina» le esconde las categorías a cada producto ya
clasificado, uno por vez, y lo hace adivinar con lo aprendido de todos los demás.
Cuenta como acierto proponer **cualquiera** de las que ya tenía. Sobre el catálogo de
prueba, en una sola corrida (136 clasificados, 11 categorías con productos, 65 ya en
más de una):

| Seguridad | Casos | Propuso una que ya tenía |
|---|---|---|
| del 70% para arriba | 12 | 100% |
| del 50% para arriba | 30 | 100% |
| del 30% para arriba | 86 | 97,7% |
| del 0% para arriba | 136 | 80,1% |

En total 80,1% sobre 136, con 6 que no dieron ninguna pista. **Lo que importa es el
corte en 30%:** arriba de ahí casi no se equivoca, abajo es una moneda al aire. Por eso
la pantalla muestra desde 30% por omisión.

Los tramos son **acumulativos**: el de 30% incluye a los de 50 y 70, que es lo que dice
el rótulo «del 30% para arriba» y lo que sirve para decidir hasta dónde aprobar en
lote. Hasta la 1.2.1 tenían un `break` que metía a cada producto en un solo tramo, así
que los números eran disjuntos y el rótulo mentía: «del 50% para arriba: 18» en
realidad eran 30, y «del 30%: 56» eran 86. Quien dimensionaba el lote con esa tabla
usaba menos de la mitad del número real.

### Categorías que faltan

El categorizador solo puede elegir entre las categorías que existen, así que un producto
que en realidad pide una categoría nueva cae en la más parecida. Esta pantalla mira el
problema al revés: busca palabras que se repiten en los productos sin categoría y que
ninguna categoría de la tienda cubre, y las ordena por cuántos productos entrarían. Sobre
el catálogo de prueba:

| | | | | |
|---|---|---|---|---|
| Perfume 21 | Vaso 17 | Mouse 15 | Soporte 15 | Linterna 14 |
| Control 13 | Foco 11 | Botella 10 | Mini 10 | Llavero 9 |

El nombre se puede editar antes de crear. Al crear una, **esos productos quedan dentro
al toque** y el categorizador empieza a reconocerla para los demás: creando «Audífonos»,
pasa a proponerla al 65% para el siguiente audífono que entre. Solo toca productos que
hoy no tienen categoría, y los vuelve a buscar en el momento de guardar, así que un
formulario viejo no pisa nada.

El número de la columna «Productos» cuenta **con el mismo criterio con el que la acción
va a buscar**. No era así hasta la 1.2.1: los filtros de admisión descartaban formas de
la palabra una por una y solo las sobrevivientes aportaban productos al conteo, mientras
que crear la categoría matchea por singular sobre todas. La tabla decía «Vaso 15» y el
aviso del guardado decía 17. Los cortes siguen decidiendo si la candidata entra en la
tabla, no cuántos productos se lleva.

La tabla muestra **hasta veinte** candidatas y ahora lo dice, con el total: antes el
recorte era mudo, así que con muchas candidatas bajar el mínimo dejaba la tabla
idéntica y el selector parecía roto.

Dos filtros evitan la basura: se descartan las palabras que **califican en vez de
clasificar** (`led`, `bluetooth`, `recargable`, `colores` — en español el sustantivo va
primero, así que se exige que la palabra encabece al menos el 30% de los nombres donde
aparece), y las que **ya son una categoría**, comparando sin el plural para que `cable`
reconozca a `Cables`. Singular y plural se juntan en un solo candidato.

Igual quedan algunas flojas («Mini», «Porta»): se desmarcan y listo. El selector *«desde
cuántos productos»* baja o sube el corte.

### Sumar categorías a los que ya tienen

Tener una categoría no quiere decir estar completo. Esta pantalla recorre los que **sí**
tienen categoría y busca alguna **otra** que les cabría, y lo que se marca **se agrega**:
ninguna de las que ya tenía se toca.

Para preguntárselo hay que esconderle el producto al categorizador antes de hacerlo
opinar. Si no, el producto se respalda a sí mismo —sus palabras ya cuentan para las
categorías que tiene— y esas tapan a cualquier otra. Es el mismo mecanismo de la
medición, así que esta pantalla tarda un poco más que las demás.

**Los porcentajes de acá no se comparan con los de «Sin categoría».** La seguridad mide
cuánto se despegó la candidata del resto, y acá la que se lleva la mayor parte del
puntaje es justamente una de las que el producto ya tiene, que queda descartada. Un 20%
en esta pantalla vale como bastante más en la otra, y por eso el corte por omisión es
10% y no 30%. En el catálogo de prueba: 11 productos al 10%, 63 si se baja a cero.

## Lo que conviene no deshacer

1. **Una sola plantilla para PHP y AJAX.** `MICAT_Render` dibuja las dos. Una plantilla
   aparte en JavaScript es la forma clásica de que la grilla filtrada termine viéndose
   distinta de la primera carga. Hay una prueba que compara los dos caminos byte a byte.
2. **Los contadores de cada faceta ignoran su propio filtro.** Si no, al marcar
   «Cargadores» todas las demás categorías mostrarían cero y no se podría cambiar de
   opinión sin limpiar antes.
3. **Los assets se encolan solo donde se usa.** El sitio ya carga seis paquetes de addons
   de Elementor en cada página.
4. **Los interruptores vienen apagados.** Se encienden de a uno, en este orden —categorías,
   búsqueda, ficha— y se mira cada página antes de seguir. La plantilla real de la tienda no
   se puede probar acá, por eso el orden y la vuelta atrás con un clic.
5. **El categorizador propone, no decide.** Nada viene marcado. Y un producto puede
   quedar en varias categorías: proponer una que todavía no tenía no es, por sí solo,
   un error.
6. **Todo el CSS lleva `.micat` adelante.** No es manía: Elementor trae un `reset.css`
   con `[type="button"]`, que **empata en especificidad con una clase sola y gana por
   venir después**; y `hello-elementor` subraya con `.page-content a`. Sin el prefijo, el
   botón «Filtrar» del teléfono aparecía en escritorio y los títulos salían subrayados.
7. **Los puntos de corte son los de Elementor** (teléfono hasta 767, tablet hasta 1024),
   para que «columnas en tablet» signifique lo mismo acá que en el resto del sitio.
8. **El panel tiene otro corte: el de WordPress, 782.** Las pantallas del categorizador
   viven dentro del panel y se doblan cuando se dobla el panel, que a los 782 apila su
   propio menú. Mezclar los dos criterios deja la tabla en tarjetas con el menú de
   WordPress todavía en modo escritorio, o al revés. Las tablas se apilan con el rótulo
   de cada campo sacado de `data-colname`; a 375 px la tabla medía 563 y la página se
   iba 198 px para la derecha.

---

## Trampas que ya se pagaron

- **El zip se arma con `catalogo/make_zip.py`, nunca con `Compress-Archive`.** PowerShell
  escribe las rutas con barra invertida; WordPress las extrae como archivos sueltos
  llamados `micatalogo\includes\...`, el plugin no activa, y encima **WordPress no lo
  puede borrar** (hay que entrar por FTP). El script verifica sobre los bytes crudos,
  porque `zipfile` de Python normaliza las barras al leer y esconde justo ese error.
- **`$product->add_to_cart_url()` usa la dirección de la petición.** En un refresco por
  AJAX esa dirección es `admin-ajax.php`, y el botón «Agregar» terminaba apuntando ahí.
  Ahora se arma a partir del estado de los filtros.
- **`is_dynamic_content()` de Elementor es pública y devuelve `bool`.** Declararla
  `protected` sin tipo es un error fatal al cargar el editor.
- **Elementor guarda los controles con `selectors` en un cajón aparte** (`style_controls`,
  es una optimización suya). Al revisar un widget hay que mirar los dos.
- **Hay que probar contra los mismos plugins que usa la tienda.** Hasta la 1.2.2 el
  interruptor dejaba la consulta en cero y dibujaba el catálogo en
  `woocommerce_no_products_found`. Dio verde en un contenedor sin MPD, pero MPD le hace
  `remove_all_actions()` a ese gancho: encendido, el catálogo no aparecía y la categoría
  mostraba **los 501 productos bajo el título «Camaras»**. Por eso existe
  `pruebas/sembrar_plantillas.php`, y por eso las plantillas se cuelgan de `template_include`.
- **FiboSearch borra la cláusula de búsqueda en toda consulta con `?dgwt_wcas=1`.** Su
  `searchFilters`, en la prioridad 501 de `posts_search`, la reescribe y la deja vacía. Con
  `title_search()` en la prioridad 10, la búsqueda del encabezado devolvía la tienda entera,
  y sin ese parámetro daba bien. Por eso va en la 9999.
- **Las plantillas necesitan un tema clásico.** Llaman a `get_header()` y `get_footer()`, que
  un tema de bloques no tiene: con uno puesto, los interruptores no hacen nada y Ajustes lo
  avisa. `hello-elementor`, que es el del sitio, es clásico.
- **Royal Addons le prende flechas al carrusel de WooCommerce en toda la tienda.** Sin sus
  estilos salen como una lista suelta con «Previous / Next», así que `ficha.css` las esconde.
- **Un borde en `.flex-viewport` hace asomar la foto siguiente.** El carrusel calcula el ancho
  de cada foto con el de esa caja. Por eso el contorno de la foto es `outline` y no `border`.
- **`#content div.product` le gana a `ficha.css`.** WooCommerce tiene reglas con ese id, así
  que en la ficha el ancla `#content` va suelta y no en el contenedor.
- **WordPress reescribe `loading` / `decoding` / `fetchpriority` del `<img>` según el
  contexto**, y para él `admin-ajax` es el panel. El plugin los fija a mano para que lo
  que sale sea siempre igual. Después, en la página, el filtro de contenido puede
  repetirlos: es inofensivo (el navegador se queda con el primero, que dice lo mismo) y
  le pasa a cualquier plugin.
- **`grep -c` y `grep -o` se pisan.** El script del takeover contaba los avisos de PHP
  con `grep -oicE ... | wc -l`: `-c` imprime una línea con el número, así que `wc -l`
  daba 1 hubiera avisos o no. Una prueba que siempre dice lo mismo no está probando nada.
  La cuenta que sirve es `debug.log` con `WP_DEBUG` encendido.
- **`wp_nonce_url()` escapa el `&` como `&#038;`.** Cualquier dirección que viaje a
  JavaScript se arma con `add_query_arg()` + `wp_create_nonce()`. (Heredada de `mipos`.)
- **Un `$append = false` sobre ids que llegaron de un formulario borra trabajo hecho a
  mano.** `wp_set_object_terms( $id, $terms, 'product_cat', false )` **reemplaza**: lo que
  no venga en `$terms` se va. La pantalla de «Sin categoría» enlaza al editor del
  producto con `target="_blank"`, así que invita precisamente a esto: el dueño le pone
  *Cables* + *Electrónica* a mano en la otra pestaña, vuelve al listado viejo, marca
  *Cables* y guarda — y *Electrónica* desaparece, sin deshacer. Con dos pantallas del
  propio plugin es peor: crear «Audífonos» asigna 37 productos y el listado viejo de
  «Sin categoría» se los pisa. Validar `absint`, `term_exists` y `get_post_type` no
  alcanza: **hay que volver a comprobar la condición que puso la fila ahí**, en el
  momento de guardar. `create_category()` ya lo hacía (`foreach ( uncategorized_ids() )`);
  a `apply()` le faltaba. Los que ya tenían categoría se cuentan como **salteados**, no
  como errores, y la pantalla lo dice.
- **Entrada anónima: sanearla por valor no es acotarla en cantidad.** `estado[cat]` se
  parte por comas y cada slug pasa por `sanitize_title`, pero nada mira **cuántos**
  vienen. Cada slug es una cláusula del `tax_query` y una ficha en `chips()`, que para
  armar cada una copia el arreglo de estado entero. Medido contra `localhost:8899`:
  1 slug → 4,1 KB; 200 → 313 KB; 2.000 → 29.663 KB y 1,64 s; 6.000 → **HTTP 500, memoria
  agotada** en `class-micat-render.php`. `MICAT_Query::MAX_IDS` no protege de esto: acota
  las filas que **salen**, no la cardinalidad de lo que **entra**. Lo mismo valía para
  `incluir` / `excluir` de AJAX y para `q`, que genera una cláusula `LIKE` por palabra.
  Los topes viven en `MICAT_Query` (`MAX_CATS`, `MAX_Q`, `MAX_PALABRAS`) con el porqué de
  cada número al lado. Después del tope, 6.000 slugs dan 50 KB en 0,18 s.
- **En el contenedor `cli`, `www-data` no es el mismo uid que en `wp`.** `cli` es
  Alpine y ahí `www-data` es el **82**; el árbol de WordPress es del **33**. Un
  `chown -R www-data:www-data` corrido desde `cli` deja todo el plugin con dueño 82,
  y la próxima instalación del zip falla con «algunos archivos no se pudieron
  copiar» más un `chmod(): Operation not permitted`. Hay que chownear **por número**:
  `chown -R 33:33`.
- **Comparar una dirección con `strpos( $url, home_url() )` compara por prefijo.**
  `https://mitienda.cl.loquesea.com/` empieza con `https://mitienda.cl` y pasaba. Se
  compara el host, con `wp_parse_url( $url, PHP_URL_HOST )`.

---

## Seguridad (1.4.0)

La 1.4.0 no agrega funciones: cierra lo que encontró una auditoría pensando en un
sitio **abierto a cualquiera**, donde la mitad del plugin la ejecuta un anónimo o un
robot. Todo está probado en `pruebas/probar_seguridad.php`.

| Qué pasaba | Qué se hizo |
|---|---|
| `?orden[]=x`, `?cat[0][]=x`, `?min[]=1` o `{"orden":[1]}` en el JSON del AJAX daban **error 500 sin sesión**: un arreglo usado como clave o pasado a una función de texto es un TypeError en PHP 8 | `is_scalar()` / `is_string()` antes de usar cada valor del estado, de `args` y de `url` |
| `estado[cat]` de 5 MB (`a,a,a,…`) pasaba millones de veces por `sanitize_title()` **antes** del tope de 50; lo mismo `q` con `sanitize_text_field()` | `MICAT_Query::slugs()` y `clean_search()` cortan la entrada cruda antes de sanear: 5 MB se resuelven en milisegundos |
| `?orden=nombre` hacía **una consulta por producto** (`get_the_title()` sobre ids sin caché) | `_prime_post_caches()` antes de ordenar: 11 consultas con 56 productos |
| `por_pagina="100000"` en el shortcode o en el widget dibujaba el catálogo entero | Tope de 96 (y 6 columnas) también ahí, no solo en el AJAX |
| Con el sitio en una subcarpeta (`/demo`) todos los enlaces salían `/demo/demo/...` | `micat_current_url()` toma esquema y host de `home_url()` y la ruta de `REQUEST_URI`, nunca el host de la cabecera `Host` |
| El AJAX público no tenía freno: el nonce es el mismo para todos y se lee del HTML | 60 peticiones por minuto por huella de IP (`MICAT_Ajax::limite()`); el JS cae a la recarga completa |
| `pending_count()` corría en `admin_menu` para cualquier usuario con sesión | Solo para quien ve el menú |
| `esc_url( get_edit_post_link() )` daba un aviso en cada fila para quien no puede editar | El nombre se enlaza solo si hay enlace |

### Filtros nuevos

```php
// Quién ve el panel (de fábrica, manage_woocommerce).
add_filter( 'micat_capacidad', fn() => 'mi_capacidad' );

// Mirar sin escribir: los botones de guardar se apagan, el servidor rechaza
// todo menos «Medir» (una vez por minuto). Recibe el id del usuario.
add_filter( 'micat_solo_lectura', fn( $solo, $user_id ) => ..., 10, 2 );

// Qué estados cuentan como producto en el panel (de fábrica, publicados,
// borradores y privados). Formato SQL: "'publish', 'draft'".
add_filter( 'micat_estados_panel', fn() => "'publish'" );

// Tope del AJAX público por minuto (0 = sin tope), y de qué cabecera sacar la IP
// detrás de un proxy (solo con un proxy de verdad delante).
add_filter( 'micat_limite_ajax', fn() => 120 );
add_filter( 'micat_ip', fn( $ip ) => $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $ip );
```

---

## La demo pública

En la demo de portafolio, `mipos-publico` engancha tres de esos filtros para los
visitantes (rol `mipos_demo`): les da el panel del catálogo **en solo lectura**
—ven lo que propone el categorizador y pueden medir, pero no crear categorías ni
reasignar productos, porque eso cambiaría la tienda pública de todos y no tiene
deshacer— y saca del categorizador los clones privados que cada visitante tiene
de los productos.

Los productos de la demo son 56 inventados, 16 de ellos **sin categoría a
propósito** y con nombres hermanos de los que sí tienen: lo que el categorizador
tiene que proponer. Los define `mipos-publico/includes/class-mipos-demo-datos.php`.

El entorno local de la demo es `J:\FrancoLab\entorno` (`localhost:8898`), y sus
pruebas (`J:\FrancoLab\pruebas-demo\probar_http.py` y `probar_barrido.py`) cubren
también micatalogo visto por un anónimo y por un visitante con sesión.

### Lo que queda como deuda

- **`etiqueta` en el takeover**: en una página de etiqueta de producto, el primer
  filtro por AJAX devuelve la tienda entera (`etiqueta` no viaja en `public_args`
  ni en `clean_args`).
- **El color del widget**: el `--micat-color` en línea que sale de Ajustes le gana
  al control de color del widget de Elementor, que no hace nada.
- **El nonce del AJAX con caché de página**: con una caché de más de 12–24 h el
  nonce caduca y cada filtro termina en recarga completa (funciona, pero sin AJAX).
  En una ruta de solo lectura no protege nada; se podría sacar de la rama `nopriv`.

---

## Cómo se probó

Contenedor `scratchpad-wp-1` en `localhost:8899`, con WooCommerce, Elementor y el tema
`hello-elementor` —el del sitio—, sembrado con **los 501 productos reales del CSV**: sus
nombres, precios, stock y las 100 categorías que traen. Con veinte productos de juguete
cualquier filtro parece correcto.

| | |
|---|---|
| **83 verificaciones** del motor | Cada contador de faceta contra una cuenta hecha por otro camino (`WP_Query` + `meta_query`, sin la tabla de consulta de WooCommerce), en 10 combinaciones de filtros; que cada candidata a categoría faltante cuente lo que la acción va a tocar; y los topes de la entrada anónima (2.000 slugs, 24.000 caracteres de búsqueda, el host de la dirección que vuelve al HTML) |
| **13 del categorizador** | Varias categorías por producto, crear una categoría que falta y que sus productos queden dentro, y que después el categorizador la reconozca |
| **64 de las pantallas del panel** | Que el menú tenga las cuatro en orden; que cada fila ofrezca **todas** las categorías, sin repetidas y ninguna marcada; que guardar tres categorías de una deje las tres; que «sumar» agregue sin perder ninguna de las que el producto tenía; que los filtros sobrevivan al guardado; que ninguna sugerida quede por debajo del 20% **con el mínimo en «todas» y en la última página** —con el mínimo por omisión esa comprobación no podía fallar nunca—; y que un formulario viejo no pise las categorías que el producto recibió mientras tanto |
| **33 comparaciones** AJAX contra PHP | El mismo filtro por los dos caminos, en el widget, en una categoría y en una búsqueda: HTML idéntico |
| **13 verificaciones** del widget | Registro, los 53 controles, y que dibuje respetando los ajustes |
| **Las tres plantillas** (`probar_plantillas.py`) | Con MPD, Royal Addons, Header Footer Elementor, Woolentor y FiboSearch activos: cada interruptor por separado, apagado vuelve la plantilla anterior, un solo `h1`, encabezado y pie, los filtros dentro de la categoría y de la búsqueda, enlaces viejos `/page/2/`, carrito de verdad con cookies, producto variable, agotado, en oferta y sin foto, cookie con basura, y que `?elementor-preview` no se toque |
| **Sin JavaScript** | Siete combinaciones con los filtros en la dirección |
| **Visual** | Escritorio, tablet (768) y teléfono (375), con fotos de proporciones a propósito dispares |
| **El panel angosto** | Las cuatro pantallas a 1440, 783, 782, 375 y 320: `scrollWidth` contra `clientWidth`, que el corte caiga exacto en 782, y que el botón de marcar la página siga marcando las 50 y desmarcando |
| **Avisos de PHP** | `WP_DEBUG` encendido, cero avisos (incluso pidiendo `?cat=inventada&min=abc&orden=X`) |

Los scripts viven en **`catalogo/pruebas/`**, que es parte del proyecto y no una carpeta
temporal: `probar.php`, `probar_multi.php`, `probar_menu.php`, `probar_widget.php`,
`probar_plantillas.py`, `ajax_vs_php.py`, `sembrar.php` (los 501 productos del CSV, desde
`productos.json`), `sembrar_plantillas.php` (las plantillas de la tienda y sus direcciones) y
`plantillas_datos.php` (productos con los casos raros). Dentro del contenedor se ven en
`/zip/catalogo/pruebas/`.

Para un contenedor nuevo hacen falta los plugins de la tienda (`magical-products-display`,
`royal-elementor-addons`, `header-footer-elementor`, `woolentor-addons`,
`ajax-search-for-woocommerce`) y correr `sembrar_plantillas.php` más
`wp rewrite flush --hard`. Header Footer Elementor redirige la primera petición después de
activarlo, y eso rompe la primera prueba de AJAX: es del entorno, no del plugin.

---

## Por dónde empezar

1. Instalar `micatalogo.zip`.
2. Crear una página `/catalogo/` y poner el widget de Elementor (o `[micatalogo]`).
3. Mirarla con calma en el teléfono y en el escritorio.
4. Las tres pantallas del categorizador, **en el orden en que están en el menú**:
   1. **Categorías que faltan** — crear las que correspondan es lo que más mueve la
      aguja, porque cada una se lleva sus productos y además le enseña al categorizador.
   2. **Sin categoría** — primero «Medir qué tan bien adivina», para ver los números con
      tus productos reales (van a dar mejor que los de la prueba, que aprendió de 100), y
      recién ahí marcar y aplicar en bloque.
   3. **Sumar categorías** — al final, cuando el resto ya está puesto, porque aprende de
      todo lo que se hizo antes.
5. **Ajustes:** revisar color y columnas. Los valores de fábrica ya son los del widget de
   `/productos/`, pero si Ajustes se guardó alguna vez, mandan los guardados, y el color de
   fábrica anterior era azul.
6. Encender los interruptores **de a uno**: categorías, búsqueda y ficha, mirando cada página
   antes de seguir.

---

## Lo que quedó afuera

- **Marcas y atributos.** La tienda no tiene marcas, 4 productos tienen Color y el 7%
  tiene etiquetas: no hay con qué filtrar. Si algún día se cargan, se agregan como una
  faceta más.
- **Caché de los contadores.** Con 700 productos se calculan en cada carga sin problema.
  Si el catálogo crece mucho, `MICAT_Query::MAX_IDS` (5.000) avisa en pantalla antes de
  devolver resultados incompletos en silencio.
- **Las plantillas en temas de bloques.** Explicado arriba.
- **Subcategorías como filtro dentro de una categoría padre.** Por ahora las ofrece el menú desplegable.
