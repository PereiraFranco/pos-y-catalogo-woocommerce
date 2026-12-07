"""Categorías, búsqueda y ficha contra los mismos plugins que usa la tienda.

Antes de correr esto, una sola vez por contenedor:

    wp --allow-root eval-file /zip/catalogo/pruebas/sembrar_plantillas.php
    wp --allow-root rewrite flush --hard

Prueba por HTTP y no llamando funciones: lo que importa es quién termina dibujando
la página con Magical Products Display y Royal Addons activos, y eso solo se ve
pidiéndola de verdad. Deja los interruptores como los encontró y borra lo que crea.
"""

import atexit
import html
import http.cookiejar
import json
import re
import subprocess
import sys
import urllib.parse
import urllib.request

BASE = "http://localhost:8899"
fallas = 0
oks = 0


def ok(cond, texto):
    global fallas, oks
    if cond:
        oks += 1
        print("  OK    " + texto)
    else:
        fallas += 1
        print("  FALLA " + texto)


def wp(php):
    r = subprocess.run(
        ["docker", "exec", "scratchpad-cli-1", "wp", "--allow-root", "--path=/var/www/html", "eval", php],
        capture_output=True, text=True, encoding="utf-8",
    )
    return r.stdout.strip()


def wp_archivo(ruta, *args):
    r = subprocess.run(
        ["docker", "exec", "scratchpad-cli-1", "wp", "--allow-root", "--path=/var/www/html", "eval-file", ruta, *args],
        capture_output=True, text=True, encoding="utf-8",
    )
    return r.stdout.strip()


def interruptores(cat=0, busqueda=0, producto=0):
    wp(
        "MICAT_Settings::save( array_merge( MICAT_Settings::all(), array("
        "'takeover' => %d, 'takeover_busqueda' => %d, 'takeover_producto' => %d ) ) );"
        % (cat, busqueda, producto)
    )


def traer(ruta, abridor=None, datos=None):
    url = ruta if ruta.startswith("http") else BASE + ruta
    cuerpo = urllib.parse.urlencode(datos).encode() if datos else None
    req = urllib.request.Request(url, data=cuerpo)
    r = (abridor or urllib.request.build_opener()).open(req)
    return r.read().decode("utf-8", "replace")


def config(pagina):
    m = re.search(r'data-micat="([^"]+)"', pagina)
    return json.loads(html.unescape(m.group(1))) if m else None


def total(pagina):
    m = re.search(r"de ([\d.,]+) productos", pagina)
    return int(re.sub(r"\D", "", m.group(1))) if m else (0 if "Ningún producto coincide" in pagina else None)


def h1s(pagina):
    return [html.unescape(re.sub(r"<[^>]+>", "", x)).strip() for x in re.findall(r"<h1\b.*?</h1>", pagina, re.S)]


def es_catalogo(p):
    return len(re.findall(r'data-micat="', p)) == 1


def es_mpd(p):
    return 'data-elementor-type="mpd-template"' in p


def es_wpr(p):
    return 'data-elementor-type="wpr-theme-builder"' in p


def es_ficha(p):
    return "micat-ficha" in p and "micat-pagina" in p


def marco(p):
    return "CABECERA-DE-PRUEBA" in p and "PIE-DE-PRUEBA" in p


def ajax(cfg, estado, datos_extra=None):
    cuerpo = {"action": "micat_filter", "nonce": cfg["nonce"], "args": json.dumps(cfg["args"]), "url": cfg["url"]}
    for k, v in estado.items():
        cuerpo["estado[%s]" % k] = v
    cuerpo.update(datos_extra or {})
    return json.loads(traer(cfg["ajax"], datos=cuerpo))


# ---------------------------------------------------------------------------
guardados = json.loads(wp("echo wp_json_encode( MICAT_Settings::all() );"))
wp(
    "MICAT_Settings::save( array_merge( MICAT_Settings::all(), array("
    "'color' => '#006837', 'por_pagina' => 15, 'columnas' => 5, 'columnas_tab' => 5, 'columnas_cel' => 3 ) ) );"
)
wp_archivo("/zip/catalogo/pruebas/plantillas_datos.php", "borrar")


def limpiar():
    """Deja todo como estaba, también si la prueba se corta a la mitad."""
    wp("update_option( 'micat_opciones', json_decode( '%s', true ) );" % json.dumps(guardados).replace("'", ""))
    return json.loads(wp_archivo("/zip/catalogo/pruebas/plantillas_datos.php", "borrar"))


atexit.register(limpiar)
ids = json.loads(wp_archivo("/zip/catalogo/pruebas/plantillas_datos.php", "crear"))
url = {k: wp("echo get_permalink( %d );" % v) for k, v in ids.items()}
wp("delete_transient( 'mpd_templates_archive-product' );")

CAT = "/categoria/camaras/"
BUS = "/?s=camara&post_type=product&dgwt_wcas=1"
FIC = urllib.parse.urlparse(url["sinfoto"]).path
OTRO = "/categoria/cargadores/"
cuenta_cat = int(wp(
    "echo count( get_posts( array( 'post_type' => 'product', 'post_status' => 'publish', 'numberposts' => -1,"
    "'fields' => 'ids', 'tax_query' => array( array( 'taxonomy' => 'product_cat', 'field' => 'slug', 'terms' => 'camaras' ) ) ) ) );"
))

print("== todo apagado: nada cambia ==")
interruptores()
c, b, f = traer(CAT), traer(BUS), traer(FIC)
ok(es_mpd(c) and not es_catalogo(c), "categoría: la dibuja Magical Products Display")
ok(es_mpd(b) and not es_catalogo(b), "búsqueda: la dibuja Magical Products Display")
ok(es_wpr(f) and not es_ficha(f), "ficha: la dibuja Royal Addons")
ok(marco(f), "encabezado y pie en la ficha, como referencia")

print("\n== solo categorías ==")
interruptores(cat=1)
c, b, f = traer(CAT), traer(BUS), traer(FIC)
ok(es_catalogo(c) and not es_mpd(c), "categoría: el catálogo, sin la plantilla anterior")
ok(es_mpd(b) and not es_catalogo(b), "búsqueda: sigue como estaba")
ok(es_wpr(f) and not es_ficha(f), "ficha: sigue como estaba")
ok(marco(c), "encabezado y pie del sitio")
ok(h1s(c) == ["Camaras"], "un solo h1, con el nombre: %s" % h1s(c))
ok(total(c) == cuenta_cat, "cuenta los de la categoría y no toda la tienda: %s contra %s" % (total(c), cuenta_cat))
cfg = config(c)
ok(cfg["args"]["incluir"] == ["camaras"] and cfg["args"]["mostrar_cat"] == 0, "la categoría queda fija")
ok(cfg["url"].endswith(CAT), "la dirección base es la de la categoría")
ok(total(traer(CAT + "?stock=si")) < total(c), "los filtros acotan dentro de la categoría")
t = traer("/?post_type=product")
ok(es_catalogo(t) and not es_mpd(t), "tienda: el catálogo")
ok(h1s(t) and len(h1s(t)) == 1, "tienda: un solo h1: %s" % h1s(t))

viejo = traer(OTRO + "page/2/")
ok(es_catalogo(viejo) and "Mostrando 16–30" in viejo, "enlace viejo /page/2/: cae en la segunda página")
ok("/page/2/" not in config(viejo)["url"], "y la base queda sin /page/2/")
ok("/page/2/" not in " ".join(re.findall(r'href="([^"]*pagina=[^"]*)"', viejo)), "ni los enlaces de paginación")

r = ajax(cfg, {"stock": "si", "orden": "relevancia", "pagina": 1})
ok(r["success"] and r["data"]["total"] == total(traer(CAT + "?stock=si")), "AJAX: mismo total que la página")
ok(CAT in r["data"]["url"], "AJAX: la dirección sigue en la categoría")

print("\n== solo búsqueda ==")
interruptores(busqueda=1)
c, b, f = traer(CAT), traer(BUS), traer(FIC)
ok(es_catalogo(b) and not es_mpd(b), "búsqueda: el catálogo, sin la plantilla anterior")
ok(es_mpd(c) and not es_catalogo(c), "categoría: sigue como estaba")
ok(es_wpr(f) and not es_ficha(f), "ficha: sigue como estaba")
ok(marco(b), "encabezado y pie del sitio")
ok(h1s(b) == ["Resultados de búsqueda: “camara”"], "título con lo buscado: %s" % h1s(b))
cfg = config(b)
ok(cfg["args"]["busqueda"] == "camara" and cfg["args"]["mostrar_buscar"] == 0, "la búsqueda queda fija y sin segundo buscador")
ok("data-micat-q" not in b, "el buscador del catálogo no se dibuja")
cuenta_q = int(wp(
    "echo MICAT_Query::run( array_merge( MICAT_Query::defaults(), array( 'q' => 'camara' ) ), MICAT_Render::args() )['total'];"
))
ok(total(b) == cuenta_q and total(b) > 0, "encuentra lo mismo que el buscador del catálogo: %s" % total(b))
ok(total(traer(BUS + "&stock=si")) <= total(b), "los filtros acotan dentro de la búsqueda")
enlace_limpiar = re.search(r'href="([^"]+)"[^>]*data-micat-limpiar', traer(BUS + "&stock=si"))
ok(enlace_limpiar and "s=camara" in html.unescape(enlace_limpiar.group(1)), "«Limpiar todo» no borra la búsqueda")
r = ajax(cfg, {"stock": "si", "orden": "relevancia", "pagina": 1})
ok(r["success"] and r["data"]["total"] == total(traer(BUS + "&stock=si")), "AJAX: mismo total que la página")
ok("s=camara" in r["data"]["url"] and "dgwt_wcas=1" in r["data"]["url"], "AJAX: la dirección conserva la búsqueda")

general = traer("/?s=camara")
ok(not es_catalogo(general), "una búsqueda general del sitio no se toca")
# Sin dgwt_wcas: con ese parámetro FiboSearch responde 400 antes de llegar a la plantilla.
xss = traer("/?s=%22%3E%3Cscript%3Ealert(1)%3C%2Fscript%3Ezzz&post_type=product")
ok("<script>alert(1)" not in xss, "lo buscado sale escapado")
nada = traer("/?s=zzznoexisteesto&post_type=product&dgwt_wcas=1")
ok(es_catalogo(nada) and total(nada) == 0, "sin resultados: la página se dibuja igual")
ok("Prueba a quitar algún filtro" in nada, "y dice qué hacer, sin voseo")
sin_param = traer("/?s=camara&post_type=product")
ok(total(sin_param) == total(b), "con y sin dgwt_wcas da lo mismo: FiboSearch no borra la búsqueda")
# Más largo no llega: Apache corta la dirección con un 414 antes de pasar a PHP.
largo = traer("/?s=" + "palabra+" * 80 + "&post_type=product")
ok(len(config(largo)["args"]["busqueda"]) <= 100, "lo buscado respeta el tope de largo")

print("\n== solo ficha ==")
interruptores(producto=1)
c, b, f = traer(CAT), traer(BUS), traer(FIC)
ok(es_ficha(f) and not es_wpr(f), "ficha: la nativa con estilo, sin la plantilla anterior")
ok(es_mpd(c) and es_mpd(b), "categoría y búsqueda: siguen como estaban")
ok(marco(f), "encabezado y pie del sitio")
ok(h1s(f) == ["ZZ Sin foto"], "un solo h1, con el nombre: %s" % h1s(f))
ok(len(re.findall(r'<p class="stock', f)) == 1, "el stock sale una sola vez")
ok("3 disponibles" in f or "3 in stock" in f, "con la cantidad real")
ok('name="add-to-cart"' in f, "con el formulario de compra")
ok('type="application/ld+json"' in f and '"@type":"Product"' in f, "conserva los datos estructurados de producto")
ok("Descripción corta de prueba" in f and "Descripción larga de prueba" in f, "con las dos descripciones")
ok("micatalogo/assets/css/ficha.css" in f, "carga su hoja de estilos")
ok("micatalogo/assets/js/catalogo.js" not in f, "y no el JavaScript de los filtros")
ok("woocommerce-product-gallery__image--placeholder" in f, "sin foto: la imagen de reemplazo de WooCommerce")
for nombre in ("wa.me", "facebook.com/sharer", "mailto:"):
    ok(nombre in f, "compartir: " + nombre)

secciones = re.findall(r'<section class="micat-ficha-seccion"><h2>([^<]+)</h2>(.*?)</section>', f, re.S)
ok(secciones and secciones[0][0] == "Productos relacionados", "trae relacionados")
tarjetas = secciones[0][1] if secciones else ""
ok("ZZ Sin foto" not in tarjetas, "relacionados no incluye el producto actual")
ok("micat-insignia-agotado" not in tarjetas, "relacionados no ofrece agotados")
ok(0 < len(re.findall(r"<article\b", tarjetas)) <= 5, "entre una y cinco tarjetas")
ok("Productos vistos recientemente" not in f, "primera visita: sin sección de vistos")

a = traer(url["etiqueta_a"])
ok("ZZ Etiqueta B" not in a, "no relaciona por etiquetas internas")

o = traer(url["oferta"])
ok('class="onsale"' in o, "oferta: lleva su insignia")
ok(o.count("woocommerce-product-gallery__image") >= 3, "oferta: la galería con sus tres fotos")
ag = traer(url["agotado"])
ok("out-of-stock" in ag and 'name="add-to-cart"' not in ag, "agotado: lo dice y no ofrece comprar")
v = traer(url["variable"])
ok("variations_form" in v and "Rojo" in v and "Azul" in v, "variable: con el selector de color")

print("\n== carrito y vistos, con cookies de verdad ==")
jar = http.cookiejar.CookieJar()
nav = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
pag = traer(url["oferta"], nav, {"add-to-cart": ids["oferta"], "quantity": 2})
ok("woocommerce-message" in pag, "al agregar sale el aviso")
carrito = json.loads(traer("/wp-json/wc/store/v1/cart", nav))
ok(carrito.get("items_count") == 2, "quedaron 2 en el carrito: %s" % carrito.get("items_count"))
variacion = wp("$p = wc_get_product( %d ); echo $p->get_children()[0];" % ids["variable"])
pag = traer(url["variable"], nav, {
    "add-to-cart": ids["variable"], "variation_id": variacion, "quantity": 1,
    "product_id": ids["variable"], "attribute_color": "Rojo",
})
ok("woocommerce-message" in pag, "variable: también se agrega")
ok(json.loads(traer("/wp-json/wc/store/v1/cart", nav)).get("items_count") == 3, "ya son 3 en el carrito")

segunda = traer(url["sinfoto"], nav)
vistos = re.search(r"Productos vistos recientemente</h2>(.*?)</section>", segunda, re.S)
ok(bool(vistos) and "ZZ Oferta" in vistos.group(1), "los vistos aparecen en la visita siguiente")
ok(bool(vistos) and "ZZ Sin foto" not in vistos.group(1), "sin el producto que se está mirando")
galleta = next((x.value for x in jar if x.name == "micat_vistos"), "")
ok(urllib.parse.unquote(galleta).split("|")[0] == str(ids["sinfoto"]), "la cookie deja primero al último visto")

for basura in ("a|b|<script>", "1|" * 500, "'; DROP TABLE x;--"):
    req = urllib.request.Request(BASE + FIC, headers={"Cookie": "micat_vistos=" + urllib.parse.quote(basura)})
    try:
        p = urllib.request.urlopen(req).read().decode("utf-8", "replace")
        ok(es_ficha(p), "cookie con basura: la ficha se dibuja igual (%s...)" % basura[:12])
    except Exception as e:  # noqa
        ok(False, "cookie con basura: %s" % e)

print("\n== el editor de Elementor sigue usando su plantilla ==")
ok(not es_ficha(traer(FIC + "?elementor-preview=1")), "con elementor-preview no se toma la ficha")

print("\n== todos encendidos ==")
interruptores(1, 1, 1)
ok(es_catalogo(traer(CAT)) and es_catalogo(traer(BUS)) and es_ficha(traer(FIC)), "los tres a la vez")

print("\n== los interruptores se guardan ==")
wp("MICAT_Settings::save( array( 'takeover_busqueda' => 1, 'takeover_producto' => 1 ) );")
s = json.loads(wp("echo wp_json_encode( get_option( 'micat_opciones' ) );"))
ok(s.get("takeover_busqueda") == 1 and s.get("takeover_producto") == 1 and s.get("takeover") == 0, "save() no los descarta")

# ---------------------------------------------------------------------------
ok(limpiar()["quedan"] == 0, "limpiado: no quedan productos de prueba")

print("\nOK: %d  FALLAS: %d" % (oks, fallas))
sys.exit(1 if fallas else 0)
