#!/usr/bin/env python3
"""Genera una página fija por cada paquete de vivac.mx.

Lee datos/paquetes.json (el que se edita desde Pages CMS) y, usando paquete.html como plantilla
(estilos, encabezado y pie), escribe paquetes/<identificador>.html con TODO el contenido ya incluido:
itinerario, fechas, qué incluye y qué no, fotos y video. Así los buscadores, los lectores automáticos y
las vistas previas de WhatsApp/Facebook ven el paquete completo sin ejecutar JavaScript.

También:
  - elimina las páginas de paquetes que ya no existen o están ocultos (solo las que generó este script);
  - actualiza el bloque de paquetes de sitemap.xml y de llms.txt (entre las marcas <!-- paquetes:inicio --> y <!-- paquetes:fin -->).

Uso (desde la raíz del repositorio):  python3 tools/generar-paquetes.py
Se puede ejecutar las veces que sea necesario: si nada cambió, no modifica ningún archivo.
"""
import datetime
import html
import json
import re
import sys
import unicodedata
from pathlib import Path
from urllib.parse import quote

RAIZ = Path(__file__).resolve().parent.parent
SITIO = "https://www.vivac.mx"
WHATSAPP = "529983394281"
MARCA = "<!-- Generado por tools/generar-paquetes.py a partir de datos/paquetes.json. No lo edites a mano: se sobrescribe. -->"
NOTA_GENERAL = ("Precios en pesos mexicanos (MXN), sujetos a disponibilidad y a cambios de tarifa hasta confirmar el pago. "
                "Esta información es informativa y no garantiza lugares hasta realizar el pago.")
INI, FIN = "<!-- paquetes:inicio -->", "<!-- paquetes:fin -->"


# ---------- utilidades ----------
def esc(t):
    return html.escape(str(t), quote=True)


def slugificar(t):
    t = unicodedata.normalize("NFD", str(t or "").lower())
    t = "".join(c for c in t if not unicodedata.combining(c))
    return re.sub(r"[^a-z0-9]+", "-", t).strip("-")


def id_paquete(p):
    return slugificar(p.get("id")) or slugificar(p.get("nombre"))


def lista(v):
    return [t.strip() for t in v if isinstance(t, str) and t.strip()] if isinstance(v, list) else []


def texto(v):
    return str(v).strip() if isinstance(v, (str, int, float)) and str(v).strip() else ""


def css_url(u):
    return "url('" + quote(str(u), safe="/:._-~%?=&#,") + "')"


def absoluta(u):
    u = str(u or "").strip()
    if not u:
        return ""
    if re.match(r"^https?://", u, re.I):
        return u
    return SITIO + "/" + u.lstrip("/")


def parrafos(t, clase=None):
    """Párrafos separados por línea en blanco; **negritas**; saltos de línea simples como <br>."""
    salida = []
    for bloque in [b for b in re.split(r"\n\s*\n", str(t or "").replace("\r", "").strip()) if b]:
        lineas = [re.sub(r"\*\*(.+?)\*\*", r"<strong>\1</strong>", esc(l)) for l in bloque.split("\n")]
        salida.append("<p%s>%s</p>" % (' class="%s"' % clase if clase else "", "<br>".join(lineas)))
    return "".join(salida)


def info_video(url):
    url = str(url or "").strip()
    m = re.search(r"(?:youtube\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/)|youtu\.be/)([\w-]{6,20})", url, re.I)
    if m:
        return "iframe", "https://www.youtube-nocookie.com/embed/%s?autoplay=1&rel=0" % m.group(1)
    m = re.search(r"vimeo\.com/(?:video/)?(\d{5,12})", url, re.I)
    if m:
        return "iframe", "https://player.vimeo.com/video/%s?autoplay=1" % m.group(1)
    if re.search(r"\.(mp4|webm)(\?.*)?$", url, re.I) and not re.match(r"^\s*javascript:", url, re.I):
        return "archivo", url
    return None


SVG_PLAY = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="#fff" d="M7 4.5v15l13-7.5z"/></svg>'
SVG_CAL = ('<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3.5" y="5" width="17" height="15.5" rx="3" '
           'fill="none" stroke="currentColor" stroke-width="2"/><path d="M3.5 10h17M8 3v4M16 3v4" fill="none" stroke="currentColor" '
           'stroke-width="2" stroke-linecap="round"/></svg>')


def seccion(clase, eyebrow, titulo, contenido):
    return ('<section class="p-sec%s"><div class="wrap">%s<h2>%s</h2>%s</div></section>'
            % (" " + clase if clase else "", '<p class="sec-eyebrow">%s</p>' % esc(eyebrow) if eyebrow else "", esc(titulo), contenido))


# ---------- una página ----------
def pagina_paquete(p, todos, plantilla):
    pid = id_paquete(p)
    nombre = texto(p.get("nombre"))
    url = "%s/paquetes/%s.html" % (SITIO, pid)
    resumen = texto(p.get("resumen"))
    descr = texto(p.get("descripcion"))
    primera = re.sub(r"\*\*", "", descr.split("\n")[0]) if descr else ""
    desc = (resumen or primera or "Paquete en oferta de vivac.mx")[:300]
    fotos = lista(p.get("galeria"))
    foto = texto(p.get("foto"))
    itin = [d for d in (p.get("itinerario") or []) if isinstance(d, dict) and (texto(d.get("titulo")) or texto(d.get("descripcion")))]

    cot = "index.html?paquete=%s#cotizar" % quote(nombre, safe="")
    wa = "https://wa.me/%s?text=%s" % (WHATSAPP, quote('Hola, me interesa el paquete "%s" que vi en vivac.mx. %s' % (nombre, url), safe=""))

    # --- portada
    chips = "".join('<span class="chip">%s</span>' % esc(t) for t in (texto(p.get("duracion")), texto(p.get("vigencia"))) if t)
    precio = texto(p.get("precio"))
    estilo = ' style="background-image:%s"' % esc(css_url(foto)) if foto else ""
    detalle = '<img class="detalle" src="%s" alt="">' % esc(p["foto_detalle"]) if texto(p.get("foto_detalle")) else ""
    hero = ('<section class="p-hero" id="p-hero"%s><div class="wrap"><span class="etiqueta">Paquete en oferta</span><h1>%s</h1>%s%s%s'
            '<div class="acciones"><a class="btn" href="%s">Cotizar este paquete</a>'
            '<a class="btn claro" href="%s" target="_blank" rel="noopener">Escribir por WhatsApp</a></div></div>%s</section>'
            % (estilo, esc(nombre),
               '<p class="lead">%s</p>' % esc(resumen) if resumen else "",
               '<div class="chips">%s</div>' % chips if chips else "",
               '<div class="p-precio">%s</div>' % esc(precio) if precio else "",
               esc(cot), esc(wa), detalle))

    secciones = []
    if descr:
        secciones.append(seccion("", "Sobre este paquete", "Lo que vas a vivir", '<div class="descr">%s</div>' % parrafos(descr)))

    # --- video y fotos
    video_html = ""
    v = info_video(p.get("video"))
    if v:
        poster = foto or (fotos[0] if fotos else "")
        original = texto(p.get("video"))
        enlace = original if re.match(r"^(https?://|/)", original, re.I) else v[1]
        video_html = ('<div class="video" data-video-tipo="%s" data-video-src="%s" data-video-titulo="%s" data-video-poster="%s">'
                      '<a class="video-enlace" href="%s" target="_blank" rel="noopener" aria-label="Ver video de %s">%s'
                      '<span class="play">%s</span><span class="rotulo">Ver video</span></a></div>'
                      % (v[0], esc(v[1]), esc("Video de " + nombre), esc(poster), esc(enlace), esc(nombre),
                         '<img src="%s" alt="" loading="lazy">' % esc(poster) if poster else "", SVG_PLAY))
    galeria_html = ""
    if fotos:
        items = "".join('<a href="%s" data-visor aria-label="Ampliar foto %d de %d"><img src="%s" alt="%s" loading="%s"></a>'
                        % (esc(f), i + 1, len(fotos), esc(f), esc("%s, foto %d" % (nombre, i + 1)), "lazy" if i > 2 else "eager")
                        for i, f in enumerate(fotos))
        galeria_html = '<div class="galeria" data-nombre="%s">%s</div>' % (esc(nombre), items)
    if video_html or galeria_html:
        secciones.append(seccion("alt", "Conoce el viaje", "Mira y conoce", video_html + galeria_html))

    # --- itinerario
    if itin:
        dias = ""
        for i, d in enumerate(itin):
            dias += ('<details class="dia"%s><summary><span class="num">%s</span><span class="t">%s</span></summary><div class="cont">%s</div></details>'
                     % (" open" if i == 0 else "", esc(texto(d.get("dia")) or "Día %d" % (i + 1)), esc(texto(d.get("titulo"))), parrafos(d.get("descripcion"))))
        barra = ('<div class="barra-dias"><p>%d %s</p><button class="enlace" type="button" data-toggle-dias hidden>Abrir todos los días</button></div>'
                 % (len(itin), "día de viaje" if len(itin) == 1 else "días de viaje"))
        secciones.append(seccion("", "Día por día", "Itinerario", barra + dias))

    # --- fechas
    fechas = lista(p.get("fechas"))
    if fechas:
        tarjetas = "".join('<div class="fecha-card">%s<span>%s</span></div>' % (SVG_CAL, esc(f)) for f in fechas)
        secciones.append(seccion("alt", "Cuándo viajar", "Fechas de salida", '<div class="fechas">%s</div>' % tarjetas))

    # --- incluye / no incluye y notas
    inc, noi = lista(p.get("incluye")), lista(p.get("no_incluye"))
    cols = ""
    for items, titulo, clase in ((inc, "Incluye", ""), (noi, "No incluye", "no")):
        if items:
            cols += '<div class="col %s"><h3>%s</h3><ul>%s</ul></div>' % (clase, titulo, "".join("<li>%s</li>" % esc(t) for t in items))
    bloque = ""
    if cols:
        solo_uno = ' style="grid-template-columns:minmax(0,1fr)"' if (bool(inc) != bool(noi)) else ""
        bloque = '<div class="ie"%s>%s</div>' % (solo_uno, cols)
    bloque += '<div class="notas">%s</div>' % parrafos(texto(p.get("notas")) or NOTA_GENERAL)
    secciones.append(seccion("", "Antes de reservar", "Qué incluye y qué no", bloque))

    # --- cierre
    secciones.append('<section class="cta-final"><div class="wrap"><h2>¿Te interesa este paquete?</h2>'
                     '<p>Cuéntanos tus fechas y cuántas personas viajan; te enviamos una cotización clara de vuelo y hotel.</p>'
                     '<div class="acciones"><a class="btn" href="%s">Cotizar este paquete</a>'
                     '<a class="btn claro" href="%s" target="_blank" rel="noopener">Escribir por WhatsApp</a></div></div></section>' % (esc(cot), esc(wa)))

    # --- otros paquetes
    otros = [x for x in todos if id_paquete(x) != pid][:3]
    if otros:
        cards = ""
        for x in otros:
            f = texto(x.get("foto"))
            cards += ('<article class="paq"><div class="foto"%s></div><div class="cuerpo"><h3>%s</h3><p class="precio">%s</p>'
                      '<a class="btn" href="paquetes/%s.html" aria-label="Saber más del paquete %s">Saber más</a></div></article>'
                      % (' style="background-image:%s"' % esc(css_url(f)) if f else "", esc(texto(x.get("nombre"))), esc(texto(x.get("precio"))),
                         esc(id_paquete(x)), esc(texto(x.get("nombre")))))
        secciones.append(seccion("", "También te puede gustar", "Otros paquetes en oferta", '<div class="grid3">%s</div>' % cards))

    # --- datos estructurados
    imgs = [absoluta(u) for u in ([foto] + fotos) if u]
    ld = {"@context": "https://schema.org", "@type": "TouristTrip", "name": nombre, "description": desc, "url": url,
          "provider": {"@id": SITIO + "/#organization"}}
    if imgs:
        ld["image"] = imgs
    if itin:
        ld["itinerary"] = {"@type": "ItemList", "itemListElement": [
            {"@type": "ListItem", "position": i + 1, "name": texto(d.get("titulo")) or texto(d.get("dia")) or "Día %d" % (i + 1),
             "description": texto(d.get("descripcion"))} for i, d in enumerate(itin)]}
    ld_txt = json.dumps(ld, ensure_ascii=False).replace("</", "<\\/")

    titulo = "%s | Paquete en oferta | vivac.mx" % nombre
    og = ['<meta property="og:type" content="website">', '<meta property="og:site_name" content="vivac.mx">',
          '<meta property="og:locale" content="es_MX">', '<meta property="og:title" content="%s">' % esc(titulo),
          '<meta property="og:description" content="%s">' % esc(desc), '<meta property="og:url" content="%s">' % esc(url),
          '<meta name="twitter:card" content="%s">' % ("summary_large_image" if imgs else "summary")]
    if imgs:
        og.append('<meta property="og:image" content="%s">' % esc(imgs[0]))
    cabeza = ('<!DOCTYPE html>\n<html lang="es-MX">\n<head>\n<meta charset="utf-8">\n<base href="/">\n'
              '<meta name="viewport" content="width=device-width, initial-scale=1">\n<title>%s</title>\n<meta name="description" content="%s">\n'
              '<link rel="canonical" href="%s">\n%s\n%s\n'
              '<script type="application/ld+json">\n%s\n</script>\n<style>\n%s</style>\n</head>\n'
              % (esc(titulo), esc(desc), esc(url), "\n".join(og), plantilla["fuentes"], ld_txt, plantilla["css"]))
    cuerpo = ('<body>\n%s\n<div class="bandera" aria-hidden="true"></div>\n%s\n<main>\n%s\n<div id="p-contenido">%s</div>\n</main>\n%s\n%s\n</body>\n</html>\n'
              % (MARCA, plantilla["header"], hero, "\n".join(secciones), plantilla["footer"], MEJORAS))
    return cabeza + cuerpo


# Mejoras con JavaScript (la página ya es completa sin él): abrir/cerrar días, video en la misma página y visor de fotos.
MEJORAS = r'''<script>
(function () {
  var wa = document.getElementById("wa-flotante");
  if (wa) { wa.href = "https://wa.me/__WA__"; }
  var tog = document.querySelector("[data-toggle-dias]");
  if (tog) {
    var dets = Array.prototype.slice.call(document.querySelectorAll("details.dia"));
    tog.hidden = false;
    tog.addEventListener("click", function () {
      var abrir = dets.some(function (x) { return !x.open; });
      dets.forEach(function (x) { x.open = abrir; });
      tog.textContent = abrir ? "Cerrar todos los días" : "Abrir todos los días";
    });
  }
  Array.prototype.forEach.call(document.querySelectorAll("[data-video-src]"), function (caja) {
    var enlace = caja.querySelector(".video-enlace");
    if (!enlace) { return; }
    enlace.addEventListener("click", function (e) {
      e.preventDefault();
      var nodo, src = caja.getAttribute("data-video-src"), poster = caja.getAttribute("data-video-poster");
      if (caja.getAttribute("data-video-tipo") === "iframe") {
        nodo = document.createElement("iframe"); nodo.src = src; nodo.title = caja.getAttribute("data-video-titulo") || "Video";
        nodo.allow = "autoplay; encrypted-media; picture-in-picture; fullscreen"; nodo.setAttribute("allowfullscreen", "");
      } else {
        nodo = document.createElement("video"); nodo.src = src; nodo.controls = true; nodo.autoplay = true; nodo.playsInline = true;
        if (poster) { nodo.poster = poster; }
      }
      caja.textContent = ""; caja.appendChild(nodo);
    });
  });
  var items = Array.prototype.slice.call(document.querySelectorAll("[data-visor]"));
  if (items.length && window.HTMLDialogElement) {
    var nombre = (document.querySelector(".galeria") || {}).getAttribute ? document.querySelector(".galeria").getAttribute("data-nombre") : "";
    var dlg = document.createElement("dialog"); dlg.className = "visor"; dlg.setAttribute("aria-label", "Galería de fotos de " + nombre);
    var img = document.createElement("img"), pie = document.createElement("p"); pie.className = "v-pie";
    function boton(clase, txt, etiqueta) { var b = document.createElement("button"); b.type = "button"; b.className = clase; b.textContent = txt; b.setAttribute("aria-label", etiqueta); return b; }
    var cer = boton("v-cerrar", "×", "Cerrar"), ant = boton("v-nav v-prev", "‹", "Foto anterior"), sig = boton("v-nav v-next", "›", "Foto siguiente");
    var i = 0;
    function mostrar(k) { i = (k + items.length) % items.length; img.src = items[i].getAttribute("href"); img.alt = nombre + ", foto " + (i + 1); pie.textContent = (i + 1) + " de " + items.length; }
    cer.onclick = function () { dlg.close(); }; ant.onclick = function () { mostrar(i - 1); }; sig.onclick = function () { mostrar(i + 1); };
    dlg.addEventListener("click", function (e) { if (e.target === dlg) { dlg.close(); } });
    dlg.addEventListener("keydown", function (e) { if (e.key === "ArrowLeft") { mostrar(i - 1); } else if (e.key === "ArrowRight") { mostrar(i + 1); } });
    dlg.appendChild(cer); dlg.appendChild(img); dlg.appendChild(pie);
    if (items.length > 1) { dlg.appendChild(ant); dlg.appendChild(sig); }
    document.body.appendChild(dlg);
    items.forEach(function (a, k) { a.addEventListener("click", function (e) { e.preventDefault(); mostrar(k); dlg.showModal(); }); });
  }
})();
</script>'''.replace("__WA__", WHATSAPP)


# ---------- plantilla (estilos, encabezado y pie salen de paquete.html) ----------
def leer_plantilla():
    ruta = RAIZ / "paquete.html"
    if not ruta.exists():
        sys.exit("No se encontró paquete.html (se usa como plantilla).")
    t = ruta.read_text(encoding="utf-8")
    try:
        css = t[t.index("<style>") + len("<style>"): t.index("</style>")]
        header = t[t.index("<header>"): t.index("</header>") + len("</header>")]
        footer = t[t.index("<footer>"): t.index('<script>', t.index("<footer>"))].rstrip()
    except ValueError:
        sys.exit("paquete.html no tiene la estructura esperada (style, header o footer).")
    fuentes = "\n".join(re.findall(r'<link rel="(?:preconnect|stylesheet)"[^>]*>|<link href="https://fonts[^>]*>', t))
    return {"css": css.strip("\n") + "\n", "header": header, "footer": footer, "fuentes": fuentes}


# ---------- sitemap.xml y llms.txt ----------
def poner_bloque(ruta, contenido, antes_de):
    s = ruta.read_text(encoding="utf-8")
    bloque = "%s\n%s%s" % (INI, contenido, FIN)
    patron = re.compile(re.escape(INI) + r".*?" + re.escape(FIN), re.S)
    if patron.search(s):
        nuevo = patron.sub(lambda _: bloque, s, count=1)
    elif antes_de and antes_de in s:
        nuevo = s.replace(antes_de, bloque + "\n" + antes_de, 1)
    else:
        nuevo = s.rstrip("\n") + "\n" + bloque + "\n"
    if nuevo != s:
        ruta.write_text(nuevo, encoding="utf-8")
        return True
    return False


def actualizar_sitemap(generados, fechas_prev, cambiados):
    hoy = datetime.date.today().isoformat()
    bloque = ""
    for pid in generados:
        fecha = hoy if pid in cambiados else fechas_prev.get(pid, hoy)
        bloque += "  <url>\n    <loc>%s/paquetes/%s.html</loc>\n    <lastmod>%s</lastmod>\n  </url>\n" % (SITIO, pid, fecha)
    ruta = RAIZ / "sitemap.xml"
    if ruta.exists():
        poner_bloque(ruta, bloque, "</urlset>")


def actualizar_llms(paquetes):
    ruta = RAIZ / "llms.txt"
    if not ruta.exists():
        return
    bloque = ""
    if paquetes:
        bloque = "\n## Paquetes en oferta\n\n"
        for p in paquetes:
            extra = texto(p.get("resumen")) or texto(p.get("precio"))
            bloque += "- [%s](%s/paquetes/%s.html)%s\n" % (texto(p.get("nombre")).replace("[", "(").replace("]", ")"), SITIO, id_paquete(p), ": " + extra if extra else "")
    poner_bloque(ruta, bloque, None)


# ---------- principal ----------
def main():
    ruta_json = RAIZ / "datos" / "paquetes.json"
    try:
        d = json.loads(ruta_json.read_text(encoding="utf-8"))
    except Exception as e:  # noqa: BLE001
        sys.exit("No se pudo leer datos/paquetes.json: %s" % e)
    visibles, vistos = [], set()
    for p in d.get("paquetes") or []:
        if not isinstance(p, dict) or not texto(p.get("nombre")) or p.get("ocultar") is True:
            continue
        pid = id_paquete(p)
        if not pid:
            print("AVISO: se omitió un paquete sin nombre/identificador válido.")
            continue
        if pid in vistos:
            print("AVISO: identificador repetido '%s' (paquete '%s'); se omite. Cambia su campo 'Identificador'." % (pid, texto(p.get("nombre"))))
            continue
        vistos.add(pid)
        visibles.append(p)

    plantilla = leer_plantilla()
    carpeta = RAIZ / "paquetes"
    carpeta.mkdir(exist_ok=True)
    sitemap_prev = (RAIZ / "sitemap.xml").read_text(encoding="utf-8") if (RAIZ / "sitemap.xml").exists() else ""
    fechas_prev = dict(re.findall(r"<loc>%s/paquetes/([a-z0-9-]+)\.html</loc>\s*<lastmod>([^<]+)</lastmod>" % re.escape(SITIO), sitemap_prev))

    cambiados, generados = set(), []
    for p in visibles:
        pid = id_paquete(p)
        destino = carpeta / ("%s.html" % pid)
        nuevo = pagina_paquete(p, visibles, plantilla)
        if not destino.exists() or destino.read_text(encoding="utf-8") != nuevo:
            destino.write_text(nuevo, encoding="utf-8")
            cambiados.add(pid)
        generados.append(pid)

    eliminados = []
    for f in carpeta.glob("*.html"):
        if f.stem not in generados and MARCA in f.read_text(encoding="utf-8", errors="ignore"):
            f.unlink()
            eliminados.append(f.stem)

    actualizar_sitemap(generados, fechas_prev, cambiados)
    actualizar_llms(visibles)
    print("Listo: %d página(s) de paquete (%d nueva(s) o actualizada(s), %d eliminada(s))." % (len(generados), len(cambiados), len(eliminados)))


if __name__ == "__main__":
    main()
