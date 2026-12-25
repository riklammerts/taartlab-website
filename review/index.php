<?php
// Vast adres voor Google-reviews van Taartlab (QR-codes, kaartjes, stempelkaart, proefpanel).
// Zodra Google het profiel in Maps heeft, vul je hieronder de Place ID in (begint met ChIJ).
// Dan opent deze link direct het venster om een review te schrijven.
// Zolang hij leeg is, toont deze pagina een korte uitleg, zodat niemand bij een andere zaak terechtkomt.
const TL_PLACE_ID = '';
// Vaste ID van het Taartlab-profiel in Google (kgmid). Opent het profiel met de knop "Review toevoegen",
// zonder dat Google de naam kan verbeteren naar een andere zaak.
const TL_KGMID = '/g/11_1cr88dq';

header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
if (TL_PLACE_ID !== '') {
    header('Location: https://search.google.com/local/writereview?placeid=' . rawurlencode(TL_PLACE_ID), true, 302);
    exit;
}
if (TL_KGMID !== '') {
    header('Location: https://www.google.com/search?kgmid=' . rawurlencode(TL_KGMID) . '&q=Taartlab', true, 302);
    exit;
}
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Review voor Taartlab</title>
<link rel="icon" href="/favicon.ico" sizes="48x48">
<style>
  body{margin:0;min-height:100vh;display:grid;place-items:center;background:#FBF2E2;color:#2B1B14;font:17px/1.6 system-ui,-apple-system,"Segoe UI",sans-serif;padding:24px;box-sizing:border-box}
  main{max-width:440px;text-align:center}
  h1{font-family:Georgia,serif;font-size:1.8rem;margin:0 0 12px}
  h1 em{color:#7A2333}
  a{display:inline-block;margin-top:18px;background:#7A2333;color:#FBF2E2;text-decoration:none;font-weight:700;padding:14px 22px;border-radius:999px}
</style>
</head>
<body>
<main>
  <h1>Dank je wel, <em>echt</em>.</h1>
  <p>Ons Google-profiel is net nieuw en nog niet overal te vinden. Over een paar dagen kun je via deze link direct een review schrijven.</p>
  <p>Wil je nu al iets kwijt? Mail je reactie of een foto naar info@taartlab.nl. Daar word ik heel blij van.</p>
  <a href="mailto:info@taartlab.nl?subject=Mijn%20Taartlab-ervaring">Mail Rik</a>
</main>
</body>
</html>
