# Punto de venta y catálogo para WooCommerce

Dos plugins de WordPress y WooCommerce escritos en PHP, JavaScript y CSS, sin frameworks,
más el entorno y las pruebas de su demo pública.

| Carpeta | Qué es |
|---|---|
| [`mipos-publico/`](mipos-publico/) | Punto de venta: venta en mostrador con lector de código de barras, ventas a crédito por cliente, compras a proveedores, corte de caja y reportes de utilidad. Esta es su versión de demo pública: cada visitante entra con una cuenta temporal, ve solo sus datos y todo se borra cada día. Detalle en [`DEMO.md`](mipos-publico/DEMO.md). |
| [`catalogo/micatalogo/`](catalogo/micatalogo/) | Catálogo público con filtros que no recargan la página y un categorizador que propone la categoría de cada producto a partir de su nombre. Detalle en [`catalogo/LEEME.md`](catalogo/LEEME.md). |
| [`entorno/`](entorno/) | WordPress, MariaDB y WP-CLI en Docker, con los dos plugins montados desde el disco. |
| [`pruebas-demo/`](pruebas-demo/) | Pruebas de la demo: de punta a punta por HTTP, barrido de pantallas y reinicio. |
| [`herramientas/`](herramientas/) | Genera las imágenes de los productos de ejemplo. |

## Por dónde mirar

- **El aislamiento entre visitantes.** Las tablas propias de cada visitante salen de una
  sola función, `MIPOS_Install::tabla()` en
  [`class-mipos-install.php`](mipos-publico/includes/class-mipos-install.php). Los
  productos y pedidos, que viven en tablas compartidas de WooCommerce, se recortan y se
  niegan por dueño en [`class-mipos-demo.php`](mipos-publico/includes/class-mipos-demo.php).
- **Lo que se cierra a un visitante** (panel, API, correo, compras, límites y cupos):
  [`class-mipos-demo-guardia.php`](mipos-publico/includes/class-mipos-demo-guardia.php).
- **La creación de cuentas** sin captcha, con firma HMAC, campo trampa y límite por IP:
  [`class-mipos-demo-acceso.php`](mipos-publico/includes/class-mipos-demo-acceso.php).
- **El reinicio diario** por tandas, con barrido de huérfanos:
  [`class-mipos-demo-reinicio.php`](mipos-publico/includes/class-mipos-demo-reinicio.php).
- **La prueba como atacante**, que abre dos cuentas y comprueba que la segunda no ve nada
  de la primera: [`probar_http.py`](pruebas-demo/probar_http.py).
- **El categorizador** y su medición, que le esconde la categoría a cada producto ya
  clasificado y lo hace adivinar (`holdout()`):
  [`class-micat-classifier.php`](catalogo/micatalogo/includes/class-micat-classifier.php).

## Levantar el entorno local

Hace falta Docker.

```sh
cd entorno
docker compose -p francolab up -d
docker compose -p francolab exec cli sh /lab/entorno/montar.sh
```

Queda en <http://localhost:8898>, con el administrador `admin` / `admin` (solo para el
entorno local). La demo se abre en <http://localhost:8898/?mipos_demo=1> y el catálogo en
<http://localhost:8898/catalogo/>.

En Git Bash para Windows, antepón `MSYS_NO_PATHCONV=1` a los `docker exec` y
`docker compose exec`, o convierte `/lab/...` en una ruta de Windows.

## Pruebas

Con el entorno arriba:

```sh
python pruebas-demo/probar_http.py
python pruebas-demo/probar_barrido.py
docker compose -p francolab exec cli wp --path=/var/www/html eval-file /lab/pruebas-demo/probar_reinicio.php
```

`probar_http.py` hace 50 verificaciones y `probar_barrido.py` recorre 27 pantallas. El
detalle está en [`DEMO.md`](mipos-publico/DEMO.md#pruebas).

Las pruebas del catálogo, en [`catalogo/pruebas/`](catalogo/pruebas/), corren contra una
copia de una tienda real sembrada con su catálogo, que no está en el repositorio.
`probar_seguridad.php` sí corre en el entorno de la demo.

## Cómo se trabajó

Con Claude Code y tres agentes con instrucciones propias: un revisor de código, un
auditor de seguridad y un desarrollador que escribe la prueba antes del código. Sus
instrucciones están en [`mipos-publico/Agentes/`](mipos-publico/Agentes/) y
[`catalogo/Agentes/`](catalogo/Agentes/).

## Licencia

Los dos plugins se declaran GPL-2.0-or-later en su cabecera, como pide WordPress. El
texto de la licencia está en [`LICENSE`](LICENSE).
