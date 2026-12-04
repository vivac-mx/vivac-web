#!/usr/bin/env python3
"""Genera la versión estática de los términos de renta de auto de vivac.mx.

Lee datos/terminos-renta.json (el que se edita desde Pages CMS) y:
  1. rellena terminos-renta.html entre los marcadores <!--T-->, <!--F-->, <!--I--> y <!--C--> para que
     el texto completo esté en el HTML aunque el visitante o el rastreador no ejecute JavaScript;
  2. escribe terminos-renta.md, la misma información en Markdown para lectores automáticos.

Uso (desde la raíz del repositorio):  python3 tools/generar-terminos.py
El resultado es idéntico al que arma el JavaScript de la página, así que se puede ejecutar las veces que sea necesario.
"""
import json
import re
import sys
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
JSON_RUTA = RAIZ / "datos" / "terminos-renta.json"
HTML_RUTA = RAIZ / "terminos-renta.html"
MD_RUTA = RAIZ / "terminos-renta.md"


def escapar(t):
    # Igual que escapar() de la página: solo & < > "
    return str(t).replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;").replace('"', "&quot;")


def formato(t):
    t = re.sub(r"\*\*(.+?)\*\*", r"<strong>\1</strong>", t)
    t = re.sub(r"\[\[grande\]\](.+?)\[\[/grande\]\]", r'<span class="grande">\1</span>', t)
    t = re.sub(r"\[\[pequeno\]\](.+?)\[\[/pequeno\]\]", r'<span class="pequeno">\1</span>', t)
    return t


def markdown_html(texto):
    """Párrafos separados por línea en blanco; las líneas 'a) ...' o '1. ...' se muestran como lista."""
    bloques = [b for b in re.split(r"\n\s*\n", str(texto or "").replace("\r", "").strip()) if b]
    salida = []
    for bloque in bloques:
        partes, lineas = [], []

        def cerrar():
            nonlocal lineas
            if lineas:
                partes.append("<br>".join(lineas))
                lineas = []

        for linea in bloque.split("\n"):
            m = re.match(r"^\s*([a-z]\)|\d{1,2}\.)\s+(.*)$", linea)
            if m:
                cerrar()
                partes.append('<span class="it"><b>%s</b><span>%s</span></span>' % (escapar(m.group(1)), formato(escapar(m.group(2)))))
            else:
                lineas.append(formato(escapar(linea)))
        cerrar()
        salida.append('<div class="p">' + "".join(partes) + "</div>")
    return "".join(salida)


def reemplazar(html, marca, contenido):
    patron = re.compile(r"<!--%s-->.*?<!--/%s-->" % (marca, marca), re.S)
    if not patron.search(html):
        sys.exit("No se encontró el marcador <!--%s--> en terminos-renta.html" % marca)
    return patron.sub(lambda _: "<!--%s-->%s<!--/%s-->" % (marca, contenido, marca), html, count=1)


def html_pagina(d):
    html = HTML_RUTA.read_text(encoding="utf-8")
    titulo = d.get("titulo") or "Términos y condiciones de renta de auto"
    html = re.sub(r"<title>.*?</title>", lambda _: "<title>%s | vivac.mx</title>" % escapar(titulo), html, count=1, flags=re.S)
    html = reemplazar(html, "T", escapar(titulo))
    fecha = d.get("actualizado")
    html = reemplazar(html, "F", escapar("Última actualización: " + fecha) if fecha else "")

    secciones = d.get("secciones") or []
    indice = "".join('<a href="#c%d">%s</a>' % (i + 1, escapar(s.get("titulo", ""))) for i, s in enumerate(secciones))
    html = reemplazar(html, "I", indice)

    cuerpo = ""
    if d.get("introduccion"):
        cuerpo += '<div class="intro">' + markdown_html(d["introduccion"]) + "</div>"
    for i, s in enumerate(secciones):
        cuerpo += '<section class="clausula" id="c%d"><h2>%s</h2>%s</section>' % (
            i + 1, escapar(s.get("titulo", "")), markdown_html(s.get("texto", "")))
    if d.get("nota_legal"):
        cuerpo += '<div class="nota">' + markdown_html(d["nota_legal"]) + "</div>"
    cuerpo += '<a class="volver" href="index.html#renta">Volver a Renta de Auto</a>'
    return reemplazar(html, "C", cuerpo)


def md_texto(t):
    t = re.sub(r"\[\[/?(grande|pequeno)\]\]", "", str(t or "").replace("\r", "")).strip()
    bloques = [b for b in re.split(r"\n\s*\n", t) if b]
    return "\n\n".join("  \n".join(b.split("\n")) for b in bloques)


def markdown(d):
    partes = ["# " + (d.get("titulo") or "Términos y condiciones de renta de auto")]
    if d.get("actualizado"):
        partes.append("_Última actualización: %s_" % d["actualizado"])
    partes.append("Fuente: https://www.vivac.mx/terminos-renta.html")
    if d.get("introduccion"):
        partes.append(md_texto(d["introduccion"]))
    for s in d.get("secciones") or []:
        partes.append("## " + s.get("titulo", ""))
        partes.append(md_texto(s.get("texto", "")))
    if d.get("nota_legal"):
        partes.append(md_texto(d["nota_legal"]))
    return "\n\n".join(partes) + "\n"


def main():
    d = json.loads(JSON_RUTA.read_text(encoding="utf-8"))
    HTML_RUTA.write_text(html_pagina(d), encoding="utf-8")
    MD_RUTA.write_text(markdown(d), encoding="utf-8")
    print("Listo: terminos-renta.html y terminos-renta.md actualizados (%d secciones)." % len(d.get("secciones") or []))


if __name__ == "__main__":
    main()
