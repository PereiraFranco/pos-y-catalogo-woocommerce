"""Barrido de pantallas de la demo como visitante.

Abre una cuenta, recorre todas las pantallas del POS (y su versión en ventana
emergente), sigue cada enlace a un documento (`admin-post.php?action=mipos_...`
por GET) y busca errores de PHP en el HTML y en `debug.log`, y etiquetas
`<div>` descuadradas.

    python pruebas-demo/probar_barrido.py
"""

import html as htmllib
import re
import subprocess
import sys

sys.path.insert(0, __file__.rsplit("\\", 1)[0].rsplit("/", 1)[0])
from probar_http import BASE, check, entrar  # noqa: E402
import probar_http  # noqa: E402

PANTALLAS = [
    "mipos", "mipos-ventas", "mipos-clientes", "mipos-clientes&action=new", "mipos-clientes&action=view&id=1",
    "mipos-clientes&action=edit&id=1", "mipos-abonos", "mipos-reportes", "mipos-reportes&range=month",
    "mipos-productos", "mipos-catalogo", "mipos-catalogo&tab=codigos", "mipos-gastos", "mipos-gastos&retirar=1",
    "mipos-gastos&ingresar=1", "mipos-gastos&merma=1", "mipos-compras", "mipos-compras&vista=precios",
    "mipos-cotizaciones", "mipos-historico", "mipos-importar", "mipos-ajustes", "mipos-ajustes&tab=general",
    "micatalogo", "micatalogo-categorias", "micatalogo-clasificar", "micatalogo-extras",
]

ERRORES = re.compile(r"(Fatal error|Warning:|Notice:|Deprecated:|Parse error|Uncaught)", re.I)


def log_lineas():
    r = subprocess.run(
        ["docker", "exec", "francolab-cli-1", "sh", "-c", "wc -l < /var/www/html/wp-content/debug.log 2>/dev/null || echo 0"],
        capture_output=True, text=True,
    )
    return int((r.stdout.strip() or "0"))


def log_desde(n):
    r = subprocess.run(
        ["docker", "exec", "francolab-cli-1", "sh", "-c", "tail -n +%d /var/www/html/wp-content/debug.log 2>/dev/null" % (n + 1)],
        capture_output=True, text=True, encoding="utf-8", errors="replace",
    )
    return [x for x in r.stdout.splitlines() if "HTTP_HOST" not in x and x.strip()]


def main():
    antes = log_lineas()
    s, r = entrar()
    check(r.status_code == 302, "cuenta abierta")

    documentos = set()

    for p in PANTALLAS:
        for modal in ("", "&mipos_modal=1"):
            if p.startswith("micatalogo") and modal:
                continue
            url = BASE + "/wp-admin/admin.php?page=" + p + modal
            r = s.get(url, allow_redirects=False)
            texto = r.text
            malos = ERRORES.findall(texto)
            # Sin los <script>: las traducciones de WordPress viajan como JSON
            # dentro de uno y traen "<div" en sus textos.
            html_sin_js = re.sub(r"<script[\s>].*?</script>", "", texto, flags=re.S | re.I)
            abre, cierra = len(re.findall(r"<div[\s>]", html_sin_js)), len(re.findall(r"</div>", html_sin_js))
            # micatalogo sin su filtro de capacidad (versiones viejas) manda de
            # vuelta al POS: no es un error de la demo.
            if p.startswith("micatalogo") and r.status_code == 302:
                check("page=mipos" in r.headers.get("Location", ""), "%-45s 302 al POS (micatalogo sin filtro micat_capacidad)" % p)
                continue
            bien = r.status_code == 200 and not malos and abre == cierra
            check(bien, "%-45s %d %s divs %d/%d" % (p + modal, r.status_code, ",".join(set(malos)), abre, cierra))

            for enlace in re.findall(r"""href=["']([^"']*admin-post\.php\?action=mipos_[^"']*)["']""", texto):
                documentos.add(htmllib.unescape(enlace))

    for url in sorted(documentos):
        # Fuera lo que no es un documento: borrar o cambiar de estado
        # también va por GET (con nonce) y dejaría la cuenta sin datos.
        if "logout" in url or re.search(r"action=mipos_(delete|quote_status|quote_unlink|void)", url):
            continue
        r = s.get(url, allow_redirects=False)
        malos = ERRORES.findall(r.text)
        accion = re.search(r"action=([a-z_]+)", url).group(1)
        check(r.status_code in (200, 302) and not malos, "doc %-40s %d %s" % (accion, r.status_code, ",".join(set(malos))))

    nuevas = log_desde(antes)
    check(not nuevas, "debug.log sin avisos nuevos (%d)" % len(nuevas))
    for linea in nuevas[:15]:
        print("      " + linea[:220])

    print()
    print("TODO BIEN" if not probar_http.fallas else "%d FALLAS" % probar_http.fallas)
    return 1 if probar_http.fallas else 0


if __name__ == "__main__":
    sys.exit(main())
