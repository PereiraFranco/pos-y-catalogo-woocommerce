"""Empaqueta la demo pública (`mipos-publico`) en un zip que WordPress pueda instalar.

Copia de `catalogo/make_zip.py`, con otro origen y sin la carpeta `Agentes`
(son instrucciones para Claude, no parte del plugin).

NO usar `Compress-Archive` de PowerShell: escribe las rutas con barra invertida
(`mipos-publico\\includes\\...`). WordPress las extrae como archivos sueltos con la
barra en el nombre, el plugin no activa y encima WordPress no lo puede borrar
despues (hay que entrar por FTP). Esto escribe siempre barra normal, agrega las
entradas de directorio, y al final revisa los bytes crudos del zip para
confirmarlo.

Ojo: zipfile de Python normaliza las barras al leer, asi que revisar el zip con
zipfile no muestra ese error. Por eso la verificacion mira los bytes.

Uso:  python make_zip.py            (desde esta carpeta)
"""

import os
import sys
import zipfile

AQUI = os.path.dirname(os.path.abspath(__file__))
ORIGEN = os.path.join(AQUI, "mipos-publico")
DESTINO = os.path.join(AQUI, "mipos-publico.zip")

# Nada de esto tiene por que viajar dentro del plugin.
IGNORAR_DIR = {".git", "__pycache__", "node_modules", ".idea", ".vscode", "Agentes"}
IGNORAR_EXT = {".tmp", ".pyc", ".orig", ".rej", ".bak"}
IGNORAR_NOMBRE = {".DS_Store", "Thumbs.db", "desktop.ini"}


def juntar_archivos(raiz):
    """Todo lo que va al zip, con su ruta relativa en barra normal."""
    salida = []

    for carpeta, dirs, archivos in os.walk(raiz):
        dirs[:] = sorted(d for d in dirs if d not in IGNORAR_DIR)

        for nombre in sorted(archivos):
            if nombre in IGNORAR_NOMBRE:
                continue
            if os.path.splitext(nombre)[1].lower() in IGNORAR_EXT:
                continue

            completo = os.path.join(carpeta, nombre)
            relativo = os.path.relpath(completo, os.path.dirname(raiz))
            salida.append((completo, relativo.replace(os.sep, "/")))

    return salida


def juntar_carpetas(archivos):
    """Las entradas de directorio, para que el zip quede bien formado."""
    carpetas = set()

    for _, relativo in archivos:
        partes = relativo.split("/")[:-1]
        for i in range(1, len(partes) + 1):
            carpetas.add("/".join(partes[:i]) + "/")

    return sorted(carpetas)


def main():
    if not os.path.isdir(ORIGEN):
        sys.exit("no encuentro " + ORIGEN)

    archivos = juntar_archivos(ORIGEN)

    if not archivos:
        sys.exit("no hay nada que empaquetar")

    # A un archivo temporal y despues os.replace: si esto falla a la mitad, el
    # zip anterior sigue entero en vez de quedar en cero bytes.
    temporal = DESTINO + ".tmp"

    with zipfile.ZipFile(temporal, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for carpeta in juntar_carpetas(archivos):
            z.writestr(zipfile.ZipInfo(carpeta), b"")

        for completo, relativo in archivos:
            z.write(completo, relativo)

    # La verificacion que importa, sobre los bytes y no sobre lo que lee zipfile.
    with open(temporal, "rb") as f:
        crudo = f.read()

    if b"\\" in crudo[:4] or b"mipos-publico\\" in crudo:
        os.remove(temporal)
        sys.exit("ERROR: el zip tiene rutas con barra invertida")

    with zipfile.ZipFile(temporal) as z:
        nombres = z.namelist()
        roto = z.testzip()

        if roto:
            os.remove(temporal)
            sys.exit("ERROR: entrada corrupta: " + roto)

        if "mipos-publico/mipos.php" not in nombres:
            os.remove(temporal)
            sys.exit("ERROR: falta mipos-publico/mipos.php en la raiz del zip")

        malas = [n for n in nombres if "\\" in n or n.startswith("/") or ".." in n]

        if malas:
            os.remove(temporal)
            sys.exit("ERROR: rutas raras: " + ", ".join(malas[:5]))

    os.replace(temporal, DESTINO)

    print("listo: %s" % DESTINO)
    print("  %d archivos, %.1f KB" % (len(archivos), os.path.getsize(DESTINO) / 1024.0))

    for _, relativo in archivos:
        print("    " + relativo)


if __name__ == "__main__":
    main()
