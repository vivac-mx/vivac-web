<?php
/**
 * Slider de banners "Más destinos" para vivac.mx.
 *
 * Lee dinámicamente el XML externo de Mega Travel desde el lado del servidor
 * con DOMDocument y getElementsByTagName('megapromo'), extrae nombre, slide y
 * clv de cada promoción y arma un carrusel responsive (referencia 790x270) que
 * enlaza cada banner a catalogo-viajes.php?viaje={clv}.
 *
 * Si el XML no carga o no contiene promociones, se muestra un mensaje seguro
 * en lugar del carrusel, sin romper la página.
 */

declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: public, max-age=1800');

const XML_URL  = 'https://cafe-mt.b-cdn.net/mtmediacafe/mega-slider/xml/promos.xml';
const LINK     = 'catalogo-viajes.php?viaje=';

/**
 * Descarga el XML probando cURL y luego file_get_contents como respaldo.
 */
function descargarXml(string $url): string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT      => 'vivac.mx slider-mega',
        ]);
        $res = curl_exec($ch);
        $cod = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($res !== false && $cod >= 200 && $cod < 300 && $res !== '') {
            return $res;
        }
    }
    // Respaldo: allow_url_fopen
    $ctx = stream_context_create(['http' => ['timeout' => 8, 'user_agent' => 'vivac.mx slider-mega']]);
    $res = @file_get_contents($url, false, $ctx);
    return $res === false ? '' : $res;
}

/**
 * Parsea el XML y devuelve la lista de promociones [{nombre,slide,clv}, ...].
 * Usa DOMDocument y getElementsByTagName('megapromo') según la lógica del cliente.
 */
function leerPromociones(string $url): array {
    $xml = descargarXml($url);
    if ($xml === '') {
        return [];
    }
    $dom = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $ok = $dom->loadXML($xml, LIBXML_NOCDATA | LIBXML_NOBLANKS);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$ok) {
        return [];
    }
    $lista = [];
    $nodos = $dom->getElementsByTagName('megapromo');
    foreach ($nodos as $nodo) {
        $nombre = '';
        $slide  = '';
        $clv    = '';
        foreach ($nodo->getElementsByTagName('nombre') as $n) { $nombre = trim($n->textContent); break; }
        foreach ($nodo->getElementsByTagName('slide') as $s)  { $slide  = trim($s->textContent); break; }
        foreach ($nodo->getElementsByTagName('clv') as $c)    { $clv    = trim($c->textContent); break; }
        if ($nombre === '' || $clv === '') {
            continue;
        }
        $lista[] = ['nombre' => $nombre, 'slide' => $slide, 'clv' => $clv];
    }
    return $lista;
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$promos = leerPromociones(XML_URL);
?>
<!DOCTYPE html>
<html lang="es-MX">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Más destinos · vivac.mx</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
  :root{--granate:#880808;--verde:#1E7A02;--verde-claro:#EAF3E6;--negro:#000;--gris:#4a4a4a;--linea:#d9d9d9;--blanco:#fff}
  *{box-sizing:border-box}
  html,body{margin:0;padding:0;background:var(--blanco)}
  body{font-family:"Outfit",system-ui,sans-serif;color:var(--negro);line-height:1.45;-webkit-text-size-adjust:100%}
  .mega-slider{position:relative;width:100%;max-width:790px;margin:0 auto;overflow:hidden;border-radius:16px;
    background:var(--verde-claro);border-top:5px solid var(--verde);
    /* Tamaño de referencia 790x270, responsive sin desbordamiento */
    aspect-ratio:790/270}
  .mega-track{display:flex;width:100%;height:100%;transition:transform .5s ease}
  .mega-slide{position:relative;flex:0 0 100%;width:100%;height:100%}
  .mega-slide a{display:block;width:100%;height:100%;text-decoration:none;color:inherit}
  .mega-slide img{display:block;width:100%;height:100%;object-fit:cover;object-position:center}
  /* Reserva de color si la imagen no carga: mosaico con el nombre del destino */
  .mega-slide .mega-fondo{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;
    padding:18px;text-align:center;background:linear-gradient(135deg,var(--verde) 0%,#0b3d22 100%);color:var(--blanco);
    font-weight:700;font-size:clamp(16px,3.2vw,26px);line-height:1.2;z-index:0}
  .mega-slide img{position:relative;z-index:1}
  .mega-slide img.mega-rota{visibility:hidden}

  /* Controles superpuestos */
  .mega-btn{position:absolute;top:50%;transform:translateY(-50%);z-index:4;width:38px;height:38px;border-radius:50%;
    border:0;background:rgba(255,255,255,.92);color:var(--negro);font:600 22px/1 "Outfit",sans-serif;cursor:pointer;
    box-shadow:0 2px 10px rgba(0,0,0,.3);display:grid;place-items:center}
  .mega-btn:hover{background:var(--blanco)}
  .mega-prev{left:10px}.mega-next{right:10px}
  .mega-dots{position:absolute;left:50%;bottom:10px;transform:translateX(-50%);z-index:4;display:flex;align-items:center;
    gap:8px;background:rgba(0,0,0,.4);padding:8px 12px;border-radius:999px}
  .mega-dot{width:11px;height:11px;border-radius:999px;border:0;padding:0;background:rgba(255,255,255,.55);cursor:pointer;transition:width .25s,background .25s}
  .mega-dot[aria-current="true"]{width:26px;background:var(--blanco)}
  .mega-pausa{position:absolute;right:10px;top:10px;z-index:4;width:34px;height:34px;border-radius:50%;border:0;
    background:rgba(0,0,0,.5);color:var(--blanco);font-size:13px;cursor:pointer}
  .mega-pausa:hover{background:rgba(0,0,0,.7)}

  .mega-vacio{display:flex;align-items:center;justify-content:center;width:100%;height:100%;min-height:120px;
    padding:22px;text-align:center;color:var(--gris);font-size:16px}
  @media (max-width:600px){
    .mega-slider{border-radius:12px}
    .mega-btn{width:32px;height:32px;font-size:18px}
    .mega-dots{padding:6px 9px;gap:6px}
  }
</style>
</head>
<body>
<?php if (empty($promos)): ?>
  <div class="mega-slider" role="status" aria-live="polite">
    <div class="mega-vacio">Pronto mostraremos aquí más destinos. Mientras tanto, <a href="catalogo-viajes.php" style="color:var(--granate);font-weight:600">explora nuestro catálogo</a>.</div>
  </div>
<?php else: $n = count($promos); ?>
  <div class="mega-slider" id="megaSlider" aria-roledescription="carrusel" aria-label="Más destinos">
    <div class="mega-track" id="megaTrack">
      <?php foreach ($promos as $i => $p):
        $img   = $p['slide'];
        $nom   = h($p['nombre']);
        $clv   = h($p['clv']);
        $href  = h(LINK . $p['clv']);
      ?>
      <div class="mega-slide" role="group" aria-roledescription="diapositiva" aria-label="<?= ($i + 1) ?> de <?= $n ?>">
        <a href="<?= $href ?>" target="_top" title="<?= $nom ?>">
          <span class="mega-fondo"><?= $nom ?></span>
          <?php if ($img !== ''): ?>
          <img src="<?= h($img) ?>" alt="<?= $nom ?>" title="<?= $nom ?>" loading="<?= $i === 0 ? 'eager' : 'lazy' ?>" decoding="async" width="790" height="270"
               onerror="this.classList.add('mega-rota')">
          <?php endif; ?>
        </a>
      </div>
      <?php endforeach; ?>
    </div>
    <?php if ($n > 1): ?>
      <button class="mega-btn mega-prev" type="button" aria-label="Destino anterior">‹</button>
      <button class="mega-btn mega-next" type="button" aria-label="Destino siguiente">›</button>
      <div class="mega-dots" id="megaDots">
        <?php foreach ($promos as $i => $p): ?>
          <button class="mega-dot" type="button" data-i="<?= $i ?>" aria-label="Ir al destino <?= ($i + 1) ?>"></button>
        <?php endforeach; ?>
      </div>
      <button class="mega-pausa" type="button" id="megaPausa" aria-label="Pausar el cambio automático">❚❚</button>
    <?php endif; ?>
  </div>
  <script>
  (function () {
    var slider = document.getElementById('megaSlider');
    if (!slider) { return; }
    var track = document.getElementById('megaTrack');
    var slides = track ? track.children : [];
    var n = slides.length;
    if (n < 2) { return; }
    var dots = slider.querySelectorAll('.mega-dot');
    var pausa = document.getElementById('megaPausa');
    var actual = 0, timer = null, pausado = false, hover = false, movido = false;
    var reducido = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    pausado = reducido;

    function ir(k) {
      actual = (k + n) % n;
      track.style.transform = 'translateX(' + (-actual * 100) + '%)';
      for (var i = 0; i < n; i++) {
        slides[i].setAttribute('aria-hidden', i === actual ? 'false' : 'true');
      }
      dots.forEach(function (d, i) {
        if (i === actual) { d.setAttribute('aria-current', 'true'); }
        else { d.removeAttribute('aria-current'); }
      });
      programar();
    }
    function programar() {
      clearTimeout(timer);
      if (!pausado && !hover && !document.hidden) {
        timer = setTimeout(function () { ir(actual + 1); }, 5000);
      }
    }
    slider.querySelector('.mega-prev').onclick = function () { ir(actual - 1); };
    slider.querySelector('.mega-next').onclick = function () { ir(actual + 1); };
    dots.forEach(function (d) {
      d.onclick = function () { ir(parseInt(d.getAttribute('data-i'), 10)); };
    });
    if (pausa) {
      pausa.onclick = function () {
        pausado = !pausado;
        pausa.textContent = pausado ? '▶' : '❚❚';
        pausa.setAttribute('aria-label', pausado ? 'Reanudar el cambio automático' : 'Pausar el cambio automático');
        programar();
      };
    }
    slider.addEventListener('mouseenter', function () { hover = true; programar(); });
    slider.addEventListener('mouseleave', function () { hover = false; programar(); });
    slider.addEventListener('focusin', function () { hover = true; programar(); });
    slider.addEventListener('focusout', function () { hover = false; programar(); });
    var x0 = null;
    slider.addEventListener('pointerdown', function (e) { x0 = e.clientX; movido = false; });
    slider.addEventListener('pointerup', function (e) {
      if (x0 === null) { return; }
      var dx = e.clientX - x0; x0 = null;
      if (Math.abs(dx) > 50) { movido = true; ir(dx < 0 ? actual + 1 : actual - 1); }
    });
    slider.addEventListener('pointercancel', function () { x0 = null; });
    slider.addEventListener('click', function (e) { if (movido) { e.preventDefault(); movido = false; } }, true);
    document.addEventListener('visibilitychange', programar);
    ir(0);
  })();
  </script>
<?php endif; ?>
</body>
</html>
