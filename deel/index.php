<?php
// Kort deeladres voor mails (bijvoorbeeld de Brevo-welkomstmail): taartlab.nl/deel/?code=007-ABCD
// Opent WhatsApp met een kant-en-klaar bericht. Op telefoons via de app zelf (whatsapp://),
// omdat de weblink op de iPhone de app soms zonder bericht opent. Met knoppen als reserve.
$code = strtoupper(trim((string) ($_GET['code'] ?? '')));
if (!preg_match('/^\d{3}-[A-Z2-9]{4}$/', $code)) $code = '';
$link = 'https://taartlab.nl/bestellen.html' . ($code !== '' ? '?code=' . rawurlencode($code) : '');
$tekst = 'Deze appeltaart moet je proeven. Bestel je via mij voor het eerst een hele taart, dan krijgen we allebei een gratis taartpunt: ' . $link;
$app = 'whatsapp://send?text=' . rawurlencode($tekst);
$web = 'https://wa.me/?text=' . rawurlencode($tekst);
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?><!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Taartlab doorsturen</title>
<link rel="icon" href="/favicon.ico" sizes="48x48">
<style>
  body{margin:0;min-height:100vh;display:grid;place-items:center;background:#FBF2E2;color:#2B1B14;font:17px/1.55 system-ui,-apple-system,"Segoe UI",sans-serif;padding:24px;box-sizing:border-box}
  main{max-width:420px;width:100%;text-align:center}
  h1{font-family:Georgia,serif;font-size:1.7rem;margin:0 0 10px}
  h1 em{color:#7A2333}
  .bericht{background:#fff;border:1px solid rgba(43,27,20,.14);border-radius:16px;padding:16px 18px;text-align:left;margin:18px 0;font-size:.95rem}
  a.knop,button{display:block;width:100%;box-sizing:border-box;border:0;border-radius:999px;padding:15px 18px;font:700 1.05rem system-ui,sans-serif;text-decoration:none;cursor:pointer;margin:10px 0}
  .wa{background:#25D366;color:#fff}
  .alt{background:#fff;color:#2B1B14;border:1.5px solid #D9A544!important}
  small{display:block;opacity:.7;margin-top:14px}
</style>
</head>
<body>
<main>
  <h1>Stuur Taartlab <em>door</em></h1>
  <p>Kies in WhatsApp naar wie je het stuurt. Dit bericht staat dan al klaar:</p>
  <div class="bericht" id="tekst"><?= $h($tekst) ?></div>
  <a class="knop wa" id="app" href="<?= $h($app) ?>">Open WhatsApp</a>
  <a class="knop alt" href="<?= $h($web) ?>">Lukt het niet? Via WhatsApp Web</a>
  <button type="button" class="alt" id="kopie">Kopieer het bericht</button>
  <small>Bestelt iemand via jou voor het eerst een hele taart? Dan krijgen jullie allebei een gratis taartpunt.</small>
</main>
<script>
  // Op een telefoon meteen de app openen; op een computer de weblink gebruiken.
  if (/iPhone|iPad|iPod|Android/i.test(navigator.userAgent)) {
    setTimeout(function () { location.href = document.getElementById('app').href; }, 250);
  } else {
    document.getElementById('app').href = <?= json_encode($web) ?>;
  }
  document.getElementById('kopie').addEventListener('click', function () {
    var t = document.getElementById('tekst').textContent, k = this;
    var klaar = function () { k.textContent = 'Gekopieerd, plak het in WhatsApp'; };
    if (navigator.clipboard) navigator.clipboard.writeText(t).then(klaar, function () {});
  });
</script>
</body>
</html>
