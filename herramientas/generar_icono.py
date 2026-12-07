"""Genera el ícono del sitio en PNG, el mismo del favicon de la página.

El favicon de `sitio/index.html` es un SVG dentro del HTML: un cuadrado azul con
tres renglones blancos, en una grilla de 32. WordPress pide el "Icono del
sitio" como imagen de al menos 512 px, así que esto lo dibuja en ese tamaño,
con suavizado (se dibuja al cuádruple y se reduce).

Uso:  python herramientas/generar_icono.py      (desde J:\\FrancoLab)
Deja  sitio/img/icono.png
"""

import os

from PIL import Image, ImageDraw

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DESTINO = os.path.join(RAIZ, "sitio", "img", "icono.png")

LADO = 512
ESCALA = 4
AZUL = (0x23, 0x46, 0xA0, 255)
BLANCO = (255, 255, 255, 255)


def main():
    grande = LADO * ESCALA
    u = grande / 32  # una unidad de la grilla del SVG

    img = Image.new("RGBA", (grande, grande), (0, 0, 0, 0))
    d = ImageDraw.Draw(img)
    d.rounded_rectangle([0, 0, grande - 1, grande - 1], radius=round(6 * u), fill=AZUL)

    # Los tres renglones: M8 9h16, M8 15h16, M8 21h10, trazo 2,4 con puntas redondas.
    grosor = 2.4 * u
    for y, largo in ((9, 16), (15, 16), (21, 10)):
        x0, x1, cy = 8 * u, (8 + largo) * u, y * u
        d.rectangle([x0, cy - grosor / 2, x1, cy + grosor / 2], fill=BLANCO)
        for cx in (x0, x1):
            d.ellipse([cx - grosor / 2, cy - grosor / 2, cx + grosor / 2, cy + grosor / 2], fill=BLANCO)

    img.resize((LADO, LADO), Image.LANCZOS).save(DESTINO, optimize=True)
    print("listo:", DESTINO, f"({os.path.getsize(DESTINO) // 1024} KB)")


if __name__ == "__main__":
    main()
