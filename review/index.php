<?php
// Vast adres voor Google-reviews van Taartlab (QR-codes, kaartjes, stempelkaart, proefpanel, berichten).
// Iedereen krijgt dezelfde keuze: een review op Google, of eerst persoonlijk iets kwijt bij Rik.
// Er wordt niet vooraf naar een cijfer gevraagd en niemand wordt omgeleid op basis van een score
// (Google verbiedt "review gating").
//
// Zodra Google het profiel in Maps heeft, vul je hieronder de Place ID in (begint met ChIJ).
// Dan opent de knop direct het venster om een review te schrijven.
const TL_PLACE_ID = '';
// Of: de korte reviewlink uit het Bedrijfsprofiel ("Reviews vragen", begint met https://g.page/r/).
// Die opent ook direct het reviewvenster en gaat voor op de andere twee.
const TL_REVIEW_URL = 'https://g.page/r/Cci9ldIyjbQtECE/review';
// Vaste ID van het Taartlab-profiel in Google (kgmid). Opent het profiel met de knop "Review toevoegen".
const TL_KGMID = '/g/11_1cr88dq';

if (TL_REVIEW_URL !== '') {
    $google = TL_REVIEW_URL;
    $uitleg = 'Je komt direct in het venster om een review te schrijven.';
} elseif (TL_PLACE_ID !== '') {
    $google = 'https://search.google.com/local/writereview?placeid=' . rawurlencode(TL_PLACE_ID);
    $uitleg = 'Je komt direct in het venster om een review te schrijven.';
} else {
    $google = 'https://www.google.com/search?kgmid=' . TL_KGMID . '&q=Taartlab';
    $uitleg = 'Je komt bij Google uit. Tik daar op <strong>Review schrijven</strong>.';
}

header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
header('Content-Type: text/html; charset=utf-8');
?><!DOCTYPE html>
<html lang="nl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex">
<title>Review voor Taartlab</title>
<link rel="icon" href="/favicon.ico" sizes="48x48">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Fraunces:ital,opsz,wght@0,9..144,600;1,9..144,600&family=Inter:wght@400;600&display=swap" rel="stylesheet">
<style>
  *{box-sizing:border-box}
  body{margin:0;min-height:100vh;min-height:100dvh;display:grid;place-items:center;background:#FBF2E2;color:#2B1B14;font:17px/1.6 Inter,system-ui,-apple-system,"Segoe UI",sans-serif;padding:28px 22px}
  main{width:100%;max-width:430px;text-align:center}
  .logo{font-family:Fraunces,Georgia,serif;font-weight:600;letter-spacing:.02em;color:#7A2333;font-size:1rem;text-decoration:none}
  h1{font-family:Fraunces,Georgia,serif;font-weight:600;font-size:2rem;line-height:1.15;margin:22px 0 12px}
  h1 em{color:#7A2333}
  p{margin:0 0 14px}
  .knop{display:block;width:100%;margin:26px 0 10px;background:#7A2333;color:#FBF2E2;text-decoration:none;font-weight:600;font-size:1.05rem;padding:17px 22px;border-radius:999px;box-shadow:0 6px 18px rgba(122,35,51,.22)}
  .knop:active{transform:translateY(1px)}
  .klein{font-size:.9rem;opacity:.78}
  .los{margin-top:34px;padding-top:26px;border-top:1px solid rgba(43,27,20,.14)}
  .los h2{font-family:Fraunces,Georgia,serif;font-weight:600;font-size:1.2rem;margin:0 0 6px}
  .tweede{display:inline-block;margin-top:8px;color:#7A2333;font-weight:600;text-decoration:none;border:1.5px solid #7A2333;padding:12px 20px;border-radius:999px}
</style>
</head>
<body>
<main>
  <a class="logo" href="/">Taartlab</a>
  <h1>Wat vond je <em>ervan</em>?</h1>
  <p>Je review helpt andere mensen kiezen, en mij om gevonden te worden.</p>

  <a class="knop" href="<?= htmlspecialchars($google, ENT_QUOTES) ?>" rel="noopener">Schrijf een review op Google</a>
  <p class="klein"><?= $uitleg ?></p>

  <div class="los">
    <h2>Liever eerst iets persoonlijk kwijt?</h2>
    <p>Een vraag, een tip of een foto van je laatste punt. Ik lees alles zelf.</p>
    <a class="tweede" href="https://wa.me/31641730319?text=<?= rawurlencode('Hoi Rik, over de appeltaart: ') ?>" rel="noopener">App Rik</a>
    <p class="klein" style="margin-top:12px">Of mail naar <a href="mailto:info@taartlab.nl?subject=Mijn%20Taartlab-ervaring" style="color:inherit">info@taartlab.nl</a></p>
  </div>
</main>
</body>
</html>
