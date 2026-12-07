import html, json, re, subprocess, sys, urllib.parse, urllib.request

HOST = "http://localhost:8899"
BASE = HOST + "/?page_id=2925"

# Las tres páginas que dibujan el catálogo. Categoría y búsqueda solo existen con
# su interruptor encendido, así que se encienden acá y se apagan al terminar.
PAGINAS = [
    ("widget", BASE),
    ("categoria", HOST + "/categoria/cargadores/"),
    ("busqueda", HOST + "/?s=cable&post_type=product&dgwt_wcas=1"),
]


def interruptores(valor):
    subprocess.run(
        ["docker", "exec", "scratchpad-cli-1", "wp", "--allow-root", "--path=/var/www/html", "eval",
         "MICAT_Settings::save( array_merge( MICAT_Settings::all(), array( 'takeover' => %d, 'takeover_busqueda' => %d ) ) );" % (valor, valor)],
        capture_output=True,
    )


def get(url):
    with urllib.request.urlopen(url) as r:
        return r.read().decode("utf-8", "replace")

def config(pagina):
    m = re.search(r'data-micat="([^"]+)"', pagina)
    if not m:
        sys.exit("no encontre data-micat")
    return json.loads(html.unescape(m.group(1)))

HINTS = re.compile(r'\s(?:loading|decoding|fetchpriority)="[^"]*"')

def sin_hints(html):
    """Saca loading/decoding/fetchpriority.

    El plugin las emite canonicas y iguales por los dos caminos, pero el filtro
    de contenido de WordPress las reescribe despues, ya fuera del plugin, y solo
    en el camino de la pagina. Lo que se compara es el HTML del catalogo.
    """
    html = HINTS.sub("", html)
    # WordPress tambien le antepone "auto," al sizes de las imagenes del
    # contenido (wp_img_tag_add_auto_sizes). Misma tuberia, mismo motivo.
    return html.replace('sizes="auto, ', 'sizes="')


def trozo(pagina, marca):
    """El innerHTML de un contenedor data-micat-panel / data-micat-main."""
    i = pagina.index(marca)
    i = pagina.index(">", i) + 1
    prof = 1
    j = i
    while prof:
        m = re.compile(r"</?div\b").search(pagina, j)
        if not m:
            sys.exit("no cerro " + marca)
        prof += -1 if m.group(0) == "</div" else 1
        j = m.end()
    return pagina[i:pagina.rindex("<", i, j)]

casos = [
    {},
    {"cat": "cargadores"},
    {"cat": "cargadores,cables"},
    {"q": "cable"},
    {"min": "2000", "max": "5000"},
    {"stock": "si"},
    {"oferta": "1"},
    {"cat": "electronica", "min": "5000", "stock": "si"},
    {"orden": "precio_asc"},
    {"orden": "precio_desc", "pagina": "3"},
    {"q": "no existe nada asi"},
]

fallas = 0
interruptores(1)

for nombre_pagina, BASE in PAGINAS:
  print("== " + nombre_pagina)
  primera = get(BASE)
  cfg = config(primera)

  for caso in casos:
    estado = {"q": "", "cat": "", "min": "", "max": "", "stock": "", "oferta": 0,
              "orden": "relevancia", "pagina": 1}
    estado.update(caso)

    # --- camino PHP: la pagina pedida con los filtros en la direccion
    qs = urllib.parse.urlencode({k: v for k, v in caso.items()})
    php = get(BASE + (("&" if "?" in BASE else "?") + qs if qs else ""))
    php_panel = trozo(php, "data-micat-panel")
    php_main = trozo(php, "data-micat-main")

    # --- camino AJAX
    cuerpo = {"action": "micat_filter", "nonce": cfg["nonce"],
              "args": json.dumps(cfg["args"]), "url": cfg["url"]}
    for k, v in estado.items():
        cuerpo["estado[%s]" % k] = v

    req = urllib.request.Request(
        cfg["ajax"], data=urllib.parse.urlencode(cuerpo).encode(),
        headers={"Content-Type": "application/x-www-form-urlencoded; charset=UTF-8"})
    with urllib.request.urlopen(req) as r:
        resp = json.loads(r.read().decode("utf-8"))

    if not resp.get("success"):
        print("  FALLA %-40s el AJAX respondio: %s" % (qs or "(sin filtros)", resp))
        fallas += 1
        continue

    d = resp["data"]
    igual_panel = sin_hints(d["panel"].strip()) == sin_hints(php_panel.strip())
    igual_main = sin_hints(d["main"].strip()) == sin_hints(php_main.strip())

    estado_txt = qs or "(sin filtros)"

    if igual_panel and igual_main:
        print("  OK    %-40s identico (%s productos)" % (estado_txt, d["total"]))
    else:
        fallas += 1
        print("  FALLA %-40s panel=%s main=%s" % (estado_txt, igual_panel, igual_main))
        for nombre, a, b in (("panel", d["panel"], php_panel), ("main", d["main"], php_main)):
            a, b = sin_hints(a.strip()), sin_hints(b.strip())
            if a == b:
                continue
            k = next((i for i in range(min(len(a), len(b))) if a[i] != b[i]), min(len(a), len(b)))
            print("        %s difiere en el caracter %d de %d/%d" % (nombre, k, len(a), len(b)))
            print("          ajax: ..." + a[max(0, k-60):k+90].replace("\n", " "))
            print("          php : ..." + b[max(0, k-60):k+90].replace("\n", " "))

interruptores(0)
print()
print("fallas:", fallas)
sys.exit(1 if fallas else 0)
