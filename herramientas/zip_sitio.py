"""Empaqueta la página del portafolio (`sitio/`) para subirla al hosting.

Lleva solo lo que se publica, con los archivos en la raíz del zip: se sube a la
carpeta pública (public_html) y se extrae ahí mismo. Lo interno (LEEME.md,
README.md, .git, .gitignore) no entra, y si algo se sube por error igual lo
esconde el .htaccess.

Igual que los otros make_zip: barra normal en las rutas, entradas de directorio
y una revisión final de los bytes crudos.

Uso:  python herramientas/zip_sitio.py      (desde J:\\FrancoLab)
"""

import os
import sys
import zipfile

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
ORIGEN = os.path.join(RAIZ, "sitio")
DESTINO = os.path.join(RAIZ, "sitio.zip")

ARCHIVOS = ["index.html", "estilos.css", "app.js", "tema.js", "Franco-Pereira-CV.pdf", ".htaccess"]
CARPETAS = ["img"]


def juntar():
    salida = [(os.path.join(ORIGEN, n), n) for n in ARCHIVOS]

    for carpeta in CARPETAS:
        for nombre in sorted(os.listdir(os.path.join(ORIGEN, carpeta))):
            completo = os.path.join(ORIGEN, carpeta, nombre)
            if os.path.isfile(completo) and nombre.lower().endswith((".png", ".jpg", ".webp", ".svg")):
                salida.append((completo, carpeta + "/" + nombre))

    faltan = [r for c, r in salida if not os.path.isfile(c)]
    if faltan:
        sys.exit("faltan: " + ", ".join(faltan))

    return salida


def main():
    archivos = juntar()
    temporal = DESTINO + ".tmp"

    with zipfile.ZipFile(temporal, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for carpeta in CARPETAS:
            z.writestr(zipfile.ZipInfo(carpeta + "/"), b"")
        for completo, relativo in archivos:
            z.write(completo, relativo)

    os.replace(temporal, DESTINO)

    # zipfile normaliza las barras al leer: la revisión mira los bytes.
    with open(DESTINO, "rb") as f:
        crudo = f.read()
    for _, relativo in archivos:
        if relativo.replace("/", "\\").encode() in crudo and "/" in relativo:
            sys.exit("ruta con barra invertida en el zip: " + relativo)

    with zipfile.ZipFile(DESTINO) as z:
        nombres = z.namelist()
    prohibidos = [n for n in nombres if n.endswith((".md", ".py")) or n.startswith(".git")]
    if prohibidos:
        sys.exit("no deberían ir: " + ", ".join(prohibidos))

    print("listo:", DESTINO, f"({os.path.getsize(DESTINO) // 1024} KB)")
    for n in nombres:
        print("  ", n)


if __name__ == "__main__":
    main()
