"""Dibuja las imágenes de los productos plantilla de la demo.

Lee la lista de `mipos-publico/includes/class-mipos-demo-datos.php` (la única
fuente de verdad de los productos) y deja un PNG de 400x400 por SKU en
`mipos-publico/demo/imagenes/`. Ilustraciones planas, una figura por tipo de
producto y el nombre abajo: sin fotos de marcas reales.

El tipo sale del prefijo del SKU y no de la categoría, porque un tercio de los
productos va sin categoría a propósito (para el categorizador de micatalogo) y
su foto igual tiene que parecer lo que es.

Uso:  python herramientas/generar_imagenes.py
"""

import os
import re
import sys

from PIL import Image, ImageDraw, ImageFont

AQUI = os.path.dirname(os.path.abspath(__file__))
RAIZ = os.path.dirname(AQUI)
DATOS = os.path.join(RAIZ, "mipos-publico", "includes", "class-mipos-demo-datos.php")
SALIDA = os.path.join(RAIZ, "mipos-publico", "demo", "imagenes")

LADO = 400
X = 2  # se dibuja al doble y se reduce: bordes suaves sin depender del antialias de Pillow

TIPOS = {
    "ABA": ("#b5651d", "#fbefe3"),
    "BEB": ("#1f77b4", "#e6f1fa"),
    "LIM": ("#2a9d8f", "#e3f5f2"),
    "LIB": ("#c0392b", "#fbe9e7"),
    "TEC": ("#4b4f9e", "#ebecf8"),
    "HOG": ("#d4a017", "#fcf5dd"),
    "SNK": ("#d35400", "#fdeee2"),
}


def fuente(tam, negrita=False):
    candidatas = [
        "C:/Windows/Fonts/seguisb.ttf" if negrita else "C:/Windows/Fonts/segoeui.ttf",
        "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf" if negrita else "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf",
    ]
    for ruta in candidatas:
        if os.path.exists(ruta):
            return ImageFont.truetype(ruta, tam)
    return ImageFont.load_default()


def s(*v):
    return [int(n * X) for n in v]


def bolsa(d, c):
    d.rounded_rectangle(s(130, 95, 270, 265), radius=18 * X, fill=c)
    d.polygon(s(150, 95, 250, 95, 235, 70, 165, 70), fill=c)
    d.rectangle(s(160, 88, 240, 98), fill="white")
    d.rounded_rectangle(s(155, 150, 245, 210), radius=10 * X, fill="white")


def botella(d, c):
    d.rounded_rectangle(s(178, 55, 222, 80), radius=6 * X, fill=c)
    d.rounded_rectangle(s(185, 78, 215, 110), radius=4 * X, fill=c)
    d.rounded_rectangle(s(150, 105, 250, 275), radius=34 * X, fill=c)
    d.rounded_rectangle(s(160, 160, 240, 215), radius=6 * X, fill="white")


def spray(d, c):
    d.rounded_rectangle(s(160, 120, 245, 275), radius=20 * X, fill=c)
    d.rectangle(s(185, 90, 220, 122), fill=c)
    d.polygon(s(185, 90, 245, 90, 255, 75, 175, 75), fill=c)
    d.rectangle(s(140, 78, 178, 88), fill=c)
    d.rounded_rectangle(s(172, 170, 233, 220), radius=6 * X, fill="white")


def cuaderno(d, c):
    d.rounded_rectangle(s(135, 70, 265, 270), radius=10 * X, fill=c)
    for y in range(90, 260, 24):
        d.ellipse(s(127, y, 143, y + 10), fill="white")
    d.rounded_rectangle(s(165, 110, 245, 140), radius=5 * X, fill="white")
    d.line(s(250, 230, 300, 120), fill="#333333", width=10 * X)
    d.polygon(s(250, 230, 244, 250, 260, 236), fill="#333333")


def enchufe(d, c):
    d.rounded_rectangle(s(150, 90, 250, 200), radius=22 * X, fill=c)
    d.rectangle(s(172, 55, 186, 92), fill=c)
    d.rectangle(s(214, 55, 228, 92), fill=c)
    d.rectangle(s(192, 198, 208, 230), fill=c)
    d.arc(s(120, 210, 280, 300), start=0, end=180, fill=c, width=12 * X)
    d.ellipse(s(185, 130, 215, 160), fill="white")


def ampolleta(d, c):
    d.ellipse(s(140, 60, 260, 180), fill=c)
    d.polygon(s(160, 160, 240, 160, 225, 215, 175, 215), fill=c)
    d.rounded_rectangle(s(172, 215, 228, 255), radius=6 * X, fill="#555555")
    for y in (225, 238):
        d.line(s(172, y, 228, y), fill="white", width=3 * X)
    d.arc(s(170, 85, 230, 145), start=200, end=290, fill="white", width=8 * X)


def papas(d, c):
    d.polygon(s(140, 75, 260, 75, 250, 270, 150, 270), fill=c)
    d.polygon(s(140, 75, 260, 75, 252, 95, 148, 95), fill="#ffffff")
    d.polygon(s(150, 252, 250, 252, 250, 270, 150, 270), fill="#ffffff")
    d.ellipse(s(170, 140, 230, 200), fill="#ffe08a")


FIGURAS = {"ABA": bolsa, "BEB": botella, "LIM": spray, "LIB": cuaderno, "TEC": enchufe, "HOG": ampolleta, "SNK": papas}


def partir(texto, f, ancho, d):
    palabras, lineas, actual = texto.split(), [], ""
    for p in palabras:
        prueba = (actual + " " + p).strip()
        if d.textlength(prueba, font=f) <= ancho:
            actual = prueba
        else:
            lineas.append(actual)
            actual = p
    if actual:
        lineas.append(actual)
    return lineas[:2]


def dibujar(sku, nombre):
    tipo = sku.split("-")[0]
    color, fondo = TIPOS[tipo]
    img = Image.new("RGB", (LADO * X, LADO * X), fondo)
    d = ImageDraw.Draw(img)

    FIGURAS[tipo](d, color)

    f = fuente(26 * X, negrita=True)
    lineas = partir(nombre, f, (LADO - 50) * X, d)
    y = (325 if len(lineas) == 1 else 305) * X
    for linea in lineas:
        w = d.textlength(linea, font=f)
        d.text(((LADO * X - w) / 2, y), linea, font=f, fill="#1d1b18")
        y += 34 * X

    return img.resize((LADO, LADO), Image.LANCZOS)


def main():
    with open(DATOS, encoding="utf-8") as f:
        php = f.read()

    filas = re.findall(r"array\( '([A-Z]{3}-\d{2})', '([^']+)'", php)
    if not filas:
        sys.exit("no encontré productos en " + DATOS)

    os.makedirs(SALIDA, exist_ok=True)
    for sku, nombre in filas:
        ruta = os.path.join(SALIDA, sku.lower() + ".png")
        dibujar(sku, nombre).save(ruta, optimize=True)

    print("listo: %d imágenes en %s" % (len(filas), SALIDA))


if __name__ == "__main__":
    main()
