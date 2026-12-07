"""Prueba la demo pública como la usaría un visitante (o un atacante): por HTTP.

Abre dos cuentas, A y B, por la página de entrada, y comprueba que B no puede
ver ni tocar nada de A por ningún camino (REST, admin-post), que el encierro
del panel funciona y que los límites cortan donde deben.

Necesita el entorno de `entorno/` arriba y la demo recién reiniciada:

    docker exec francolab-cli-1 wp --path=/var/www/html mipos-demo reiniciar
    python pruebas-demo/probar_http.py

Crea 3 cuentas y gasta el cupo de la IP; al terminar las borra con un reinicio.
"""

import html as htmllib
import json
import re
import subprocess
import sys
import time

import requests

BASE = "http://localhost:8898"
fallas = 0


def check(bien, texto):
    global fallas
    if not bien:
        fallas += 1
    print(("ok    " if bien else "FALLA ") + texto)


def wp(*args):
    """WP-CLI dentro del contenedor."""
    r = subprocess.run(
        ["docker", "exec", "francolab-cli-1", "wp", "--path=/var/www/html", *args],
        capture_output=True, text=True, encoding="utf-8",
    )
    return r.stdout.strip()


def entrar(esperar=2.2):
    """Abre una cuenta por la página de entrada. Devuelve (sesión, respuesta)."""
    s = requests.Session()
    html = s.get(BASE + "/?mipos_demo=1").text
    nonce = re.search(r'name="_wpnonce" value="([^"]+)"', html).group(1)
    t = re.search(r'name="t" value="([^"]+)"', html).group(1)
    time.sleep(esperar)
    r = s.post(BASE + "/?mipos_demo=1", data={"_wpnonce": nonce, "t": t, "sitio_web": ""}, allow_redirects=False)
    return s, r


def rest_de(s):
    """Raíz y nonce REST que el POS le da al visitante."""
    html = s.get(BASE + "/wp-admin/admin.php?page=mipos").text
    m = re.search(r'"root":"([^"]+)","nonce":"([^"]+)"', html)
    return m.group(1).replace("\\/", "/"), m.group(2)


def main():
    # --- Entrada --------------------------------------------------------
    inicio = time.time()
    a, r = entrar()
    dur = time.time() - inicio - 2.2
    check(r.status_code == 302 and "page=mipos" in r.headers.get("Location", ""), "A entra y va al POS (%.1f s de preparación)" % dur)
    check(dur < 20, "preparar la cuenta tarda menos de 20 s")

    b, r = entrar()
    check(r.status_code == 302, "B entra")

    _, r = entrar(esperar=0)
    check(r.status_code == 400, "un envío instantáneo (robot) se rechaza")

    s = requests.Session()
    html = s.get(BASE + "/?mipos_demo=1").text
    nonce = re.search(r'name="_wpnonce" value="([^"]+)"', html).group(1)
    t = re.search(r'name="t" value="([^"]+)"', html).group(1)
    time.sleep(2.2)
    r = s.post(BASE + "/?mipos_demo=1", data={"_wpnonce": nonce, "t": t, "sitio_web": "http://spam"}, allow_redirects=False)
    check(r.status_code == 400, "el campo trampa lleno se rechaza")

    c, r = entrar()
    check(r.status_code == 302, "tercera cuenta desde la misma IP: entra")
    _, r = entrar()
    check(r.status_code == 429, "cuarta cuenta en la misma hora: 429")

    raiz_a, nonce_a = rest_de(a)
    raiz_b, nonce_b = rest_de(b)
    ha = {"X-WP-Nonce": nonce_a}
    hb = {"X-WP-Nonce": nonce_b}

    # --- Lo de A ----------------------------------------------------------
    prods_a = a.get(raiz_a + "/search", params={"term": "Arroz"}, headers=ha).json()
    check(len(prods_a) >= 1, "A encuentra sus productos (%d)" % len(prods_a))
    pid_a = prods_a[0]["id"]

    r = a.post(raiz_a + "/customers", headers=ha, json={"name": "ZZ Secreto de A", "email": "victima@example.com", "phone": "999"})
    check(r.status_code == 200, "A crea un cliente con correo")
    cli_a = r.json().get("id")

    r = a.post(raiz_a + "/checkout", headers=ha, json={"items": [{"product_id": pid_a, "qty": 1}], "payment_method": "cash", "customer_id": cli_a, "cash_received": 5000})
    check(r.status_code == 200, "A vende")
    venta_a = r.json().get("order_id") or r.json().get("id")
    check(bool(venta_a), "la venta de A tiene número (%s)" % venta_a)

    # --- B intenta llegar a lo de A --------------------------------------
    prods_b = b.get(raiz_b + "/search", params={"term": "Arroz"}, headers=hb).json()
    ids_b = {p["id"] for p in prods_b}
    check(pid_a not in ids_b and len(ids_b) >= 1, "B busca 'Arroz' y ve solo sus clones")

    clientes_b = b.get(raiz_b + "/customers", params={"search": "ZZ"}, headers=hb).json()
    texto = json.dumps(clientes_b)
    check("Secreto" not in texto, "B no ve el cliente de A en /customers")

    r = b.get(raiz_b + "/lookup", params={"code": str(pid_a)}, headers=hb)
    check(r.status_code != 200 or not r.json(), "B no carga el producto de A por id (/lookup)")

    r = b.post(raiz_b + "/products/%d" % pid_a, headers=hb, json={"precio": 1})
    check(r.status_code >= 400, "B no cambia el precio del producto de A (%d)" % r.status_code)

    r = b.post(raiz_b + "/checkout", headers=hb, json={"items": [{"product_id": pid_a, "qty": 1}], "payment_method": "cash"})
    check(r.status_code >= 400, "B no vende el producto de A (%d)" % r.status_code)

    r = b.get(raiz_b + "/returnable/%s" % venta_a, headers=hb)
    check(r.status_code >= 400, "B no abre la venta de A para devolverla (%d)" % r.status_code)

    ventas_b = b.get(BASE + "/wp-admin/admin.php", params={"page": "mipos-ventas", "s": "Arroz"}).text
    check(("#%s" % venta_a) not in ventas_b and "Secreto" not in ventas_b, "la pantalla Ventas de B no muestra la venta de A")

    clientes_html = b.get(BASE + "/wp-admin/admin.php", params={"page": "mipos-clientes"}).text
    check("Secreto" not in clientes_html, "la pantalla Clientes de B no muestra al cliente de A")

    # --- Encierro del panel ------------------------------------------------
    r = b.get(BASE + "/wp-admin/profile.php", allow_redirects=False)
    check(r.status_code == 302 and "page=mipos" in r.headers.get("Location", ""), "profile.php redirige al POS")
    r = b.get(BASE + "/wp-admin/", allow_redirects=False)
    check(r.status_code == 302 and "page=mipos" in r.headers.get("Location", ""), "el escritorio redirige al POS")
    r = b.get(BASE + "/wp-admin/edit.php?post_type=product", allow_redirects=False)
    check(r.status_code == 302 and "page=mipos" in r.headers.get("Location", ""), "la lista de productos de WooCommerce redirige al POS")
    r = b.get(BASE + "/wp-json/wp/v2/users/me", headers=hb)
    check(r.status_code == 403, "REST de WordPress cerrada para el visitante (%d)" % r.status_code)
    r = b.get(BASE + "/wp-json/wc/v3/orders", headers=hb)
    check(r.status_code == 403, "REST de WooCommerce cerrada para el visitante (%d)" % r.status_code)
    r = b.get(BASE + "/wp-admin/admin-post.php", params={"action": "mipos_backup_file", "archivo": "x"})
    check(r.status_code == 403, "respaldo guardado: bloqueado (%d)" % r.status_code)
    r = b.post(BASE + "/wp-admin/admin-post.php", data={"action": "mipos_clear_hist_orders"})
    check(r.status_code == 403, "borrar pedidos del histórico: bloqueado (%d)" % r.status_code)
    r = b.post(raiz_b + "/products/%d/image" % list(ids_b)[0], headers=hb, files={"file": ("x.png", b"\x89PNG", "image/png")})
    check(r.status_code == 403, "subir imagen: bloqueado (%d)" % r.status_code)

    # --- Sin sesión ----------------------------------------------------------
    anon = requests.Session()
    r = anon.get(BASE + "/wp-json/wp/v2/users")
    check(r.status_code == 401, "sin sesión no se listan usuarios (%d)" % r.status_code)
    r = anon.get(BASE + "/?author=1", allow_redirects=False)
    check(r.status_code == 301 and "author" not in r.headers.get("Location", ""), "?author=1 no entrega el usuario")
    r = anon.post(BASE + "/xmlrpc.php", data="<?xml version='1.0'?><methodCall><methodName>system.listMethods</methodName></methodCall>")
    check(r.status_code == 403 and "methodResponse" not in r.text, "XML-RPC apagado (%d)" % r.status_code)
    r = anon.get(BASE + "/wp-json/mipos/v1/customers")
    check(r.status_code in (401, 403), "sin sesión la API del POS no responde (%d)" % r.status_code)
    r = anon.get(BASE + "/catalogo/")
    check(r.status_code == 200 and "ZZ" not in r.text, "el catálogo público carga y no trae nada de los visitantes")
    check(r.headers.get("X-Frame-Options") == "SAMEORIGIN", "cabeceras de seguridad en la tienda")

    r = anon.post(BASE + "/wp-json/wc/store/v1/checkout", json={"billing_address": {"email": "victima@example.com"}})
    check(r.status_code == 403, "sin sesión no se compra por la API de la tienda (%d)" % r.status_code)
    # Las páginas de WooCommerce se crean con el slug en inglés al instalarlo.
    r = anon.get(BASE + "/checkout/", allow_redirects=False)
    check(r.status_code == 302 and "cart" in r.headers.get("Location", ""), "la caja de la tienda manda al carrito (%d)" % r.status_code)
    r = b.get(BASE + "/my-account/", allow_redirects=False)
    check(r.status_code == 302 and "page=mipos" in r.headers.get("Location", ""), "el visitante no entra a 'Mi cuenta' de WooCommerce")
    correo_anon = wp("eval", "var_export( wp_mail( 'victima@example.com', 'x', 'y' ) );")
    check(correo_anon == "false", "el sitio no le escribe a nadie que no sea el administrador (%s)" % correo_anon)

    # --- micatalogo ----------------------------------------------------------------
    pagina = anon.get(BASE + "/catalogo/").text
    m = re.search(r'data-micat="([^"]+)"', pagina)
    datos = json.loads(htmllib.unescape(m.group(1))) if m else {}
    nonce_cat = datos.get("nonce", "")
    check(bool(nonce_cat), "el catálogo público trae su configuración")
    ajax = BASE + "/wp-admin/admin-ajax.php"
    for nombre, cuerpo in (
        ("estado[orden][]", {"action": "micat_filter", "nonce": nonce_cat, "estado[orden][]": "x"}),
        ("estado[cat][0][]", {"action": "micat_filter", "nonce": nonce_cat, "estado[cat][0][]": "x"}),
        ("args con arreglos", {"action": "micat_filter", "nonce": nonce_cat, "args": json.dumps({"orden": [1], "color": [1], "incluir": [[1]]})}),
        ("url[]", {"action": "micat_filter", "nonce": nonce_cat, "url[]": "x"}),
    ):
        r = anon.post(ajax, data=cuerpo)
        check(r.status_code == 200, "AJAX público con %s no da 500 (%d)" % (nombre, r.status_code))
    r = anon.get(BASE + "/catalogo/", params={"orden[]": "x", "cat[0][]": "x", "min[]": "1"})
    check(r.status_code == 200, "el catálogo con ?orden[]=x&cat[0][]=x no da 500 (%d)" % r.status_code)
    check("ZZ" not in r.text, "la tienda pública no muestra nada de los visitantes")

    pag = b.get(BASE + "/wp-admin/admin.php", params={"page": "micatalogo-clasificar", "min": 0}).text
    check("solo lectura" in pag, "el visitante ve el categorizador, en solo lectura")
    filas = len(re.findall(r'name="cats\[\d+\]', pag))
    sin_cat = int(wp("eval", "echo count( MICAT_Classifier::uncategorized() );") or -1)
    esperado = int(wp("eval", "echo count( wp_list_filter( MIPOS_Demo_Datos::productos(), array( 'categoria' => '' ) ) );") or -2)
    check(sin_cat == esperado, "el categorizador cuenta solo las plantillas sin categoría (%d de %d), no los clones" % (sin_cat, esperado))
    ajustes = b.get(BASE + "/wp-admin/admin.php?page=micatalogo").text
    m = re.search(r'name="_wpnonce" value="([^"]+)"', ajustes)
    if m:
        antes = wp("option", "get", "micat_opciones", "--format=json")
        b.post(BASE + "/wp-admin/admin.php?page=micatalogo", data={"micat_accion": "ajustes", "_wpnonce": m.group(1), "_wp_http_referer": "/wp-admin/admin.php?page=micatalogo", "color": "#ff0000"}, allow_redirects=False)
        check(wp("option", "get", "micat_opciones", "--format=json") == antes, "el visitante no puede guardar los ajustes del catálogo")
    else:
        check(False, "no encontré el formulario de ajustes del catálogo")

    # --- Correo -----------------------------------------------------------------
    correo = wp("eval", "echo (string) wc_get_order( %s )->get_billing_email();" % venta_a)
    check(correo == "", "la venta de A no lleva el correo del cliente (%r)" % correo)

    # --- Salir ------------------------------------------------------------------
    r = c.get(BASE + "/wp-admin/admin.php?page=mipos")
    logout = re.search(r"href=[\"']([^\"']*wp-login\.php\?action=logout[^\"']*)[\"']", r.text)
    check(bool(logout), "la barra tiene 'Modo demo · Salir'")

    print()
    print("TODO BIEN" if not fallas else "%d FALLAS" % fallas)
    return 1 if fallas else 0


if __name__ == "__main__":
    sys.exit(main())
