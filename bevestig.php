<?php
// Stuurt na een bestelling een bevestiging naar de klant en een kopie naar info@taartlab.nl.
// Prijzen worden hier opnieuw berekend, zodat niemand ze in de browser kan aanpassen.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-LiteSpeed-Cache-Control: no-cache');
function stop($code, $ok, $klant = false) { http_response_code($code); echo json_encode(['ok' => $ok, 'klant' => $klant]); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') stop(405, false);
$host = parse_url($_SERVER['HTTP_ORIGIN'] ?? '', PHP_URL_HOST);
if (!in_array($host, ['taartlab.nl', 'www.taartlab.nl', 'test.taartlab.nl'], true)) stop(403, false);
if (!empty($_POST['_gotcha'])) stop(200, true);

function veld($k, $max) {
  $v = $_POST[$k] ?? ''; if (!is_string($v)) return '';
  $v = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $v));
  return preg_match('/^.{0,' . $max . '}$/u', $v) ? $v : '';
}
$producten = ['Halve taart (5 stuks) — €19,50' => ['Halve taart (5 stuks), bevroren', 1950], 'Hele taart (10 stuks) — €36,50' => ['Hele taart (10 stuks), bevroren', 3650]];
$levering = ['Afhalen bij Le Sorelline in Eindhoven (Vrijstraat 48)' => ['Afhalen aan de Vrijstraat 48 in Eindhoven', 0], 'Bezorgen in Eindhoven (+€3,50, binnen 5 km van het centrum)' => ['Bezorgen in Eindhoven', 350], 'Bezorgen in Oosterhout (+€3,50)' => ['Bezorgen in Oosterhout', 350], 'Bezorgen in Breda (+€3,50)' => ['Bezorgen in Breda', 350]];
$p = $producten[veld('product', 80)] ?? null; $l = $levering[veld('delivery', 120)] ?? null;
$n = filter_var($_POST['aantal'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
$email = filter_var(veld('email', 120), FILTER_VALIDATE_EMAIL);
$naam = veld('naam', 60); $tel = veld('telefoon', 25); $adres = veld('bezorgadres', 120); $moment = veld('moment', 40); $code = veld('code', 60); $via = veld('code_via', 40);
$dag = DateTime::createFromFormat('!Y-m-d', veld('leverdatum', 10));
if (!$p || !$l || !$n || !$email || $naam === '' || !$dag || !preg_match('/^(Ochtend|Middag|Avond|Overdag) \(\d\d:\d\d–\d\d:\d\d\)$/u', $moment)) stop(422, false);
if ($l[1] && $adres === '') stop(422, false);
if (preg_match('~https?:|www\.|//~i', $naam . ' ' . $adres . ' ' . $tel)) stop(422, false); // geen links in mails naar anderen

// Rem tegen misbruik: hooguit 5 bestellingen per uur vanaf hetzelfde adres
$f = sys_get_temp_dir() . '/taartlab_' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m-d'));
$t = array_filter(is_file($f) ? explode("\n", (string) file_get_contents($f)) : [], function ($x) { return (int) $x > time() - 3600; });
if (count($t) >= 5) stop(429, false);
$t[] = time(); @file_put_contents($f, implode("\n", $t), LOCK_EX);

// Bestelling ook in de database zetten, zodat stempels en beloningen kloppen.
// Lukt dat niet, dan gaan de mails gewoon door: de bestelling mag nooit verloren gaan.
$bestelnr = ''; $dbfout = false; $punten = 0;
if (is_file(__DIR__ . '/app/loyalty.php')) {
  try {
    require_once __DIR__ . '/app/bootstrap.php';
    require_once __DIR__ . '/app/loyalty.php';
    if (tl_config()) ['no' => $bestelnr, 'rewards' => $punten] = tl_order_from_form([
      'naam' => $naam, 'email' => $email, 'telefoon' => $tel, 'product' => $p[1] === 3650 ? 'hele' : 'halve', 'aantal' => $n,
      'bedrag' => $n * $p[1], 'bezorging' => $l[1], 'levering' => $l[0], 'moment' => $moment, 'adres' => $l[1] ? $adres : '',
      'leverdatum' => $dag->format('Y-m-d'), 'code' => preg_match('/^\d{3}-[A-Za-z2-9]{4}$/', $code) ? $code : '', 'eigen' => $via === 'eigen code']);
  } catch (Throwable $e) {
    $dbfout = true;
    error_log('Taartlab: bestelling niet in de database gezet: ' . $e->getMessage());
  }
}

$maanden = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
$dagen = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'];
$datum = $dagen[(int) $dag->format('w')] . ' ' . (int) $dag->format('j') . ' ' . $maanden[$dag->format('n') - 1];
$euro = function ($c) { return '€' . number_format($c / 100, 2, ',', '.'); };
$regels = "{$n} x {$p[0]}: " . $euro($n * $p[1]) . "\n" . ($l[1] ? 'Bezorgen: ' . $euro($l[1]) . "\n" : '') . 'Totaal: ' . $euro($n * $p[1] + $l[1]) . " (inclusief btw)\n\n"
  . "{$datum}, " . strtolower($moment) . "\n{$l[0]}" . ($l[1] ? "\n{$adres}" : '') . "\n";
$cadeau = $punten ? ($punten === 1 ? 'Je hebt 1 gratis taartpunt gespaard. Die krijg je bij deze bestelling erbij.' : "Je hebt {$punten} gratis taartpunten gespaard. Die krijg je bij deze bestelling erbij.") : '';
$dl = (clone $dag)->modify('-3 days');
$deadline = $dagen[(int) $dl->format('w')] . ' ' . (int) $dl->format('j') . ' ' . $maanden[$dl->format('n') - 1];
$voornaam = preg_split('/\s+/', trim($naam))[0] ?? '';
$deelLink = 'https://wa.me/?text=' . rawurlencode('Ik heb appeltaart voor in de vriezer besteld bij Taartlab. Misschien iets voor jou? Bestel je vóór ' . $deadline . ' voor het eerst een hele taart en vul je bij "Getipt door" mijn naam in (' . $voornaam . ')? Dan krijgen we allebei een gratis taartpunt. https://taartlab.nl');
$tekst = "Hoi {$naam},\n\nDank je wel, ik heb je bestelling ontvangen.\n\n{$regels}\n" . ($cadeau ? "{$cadeau}\n\n" : '')
  . "Je krijgt van mij een betaalverzoek op {$tel}. Na je betaling is je bestelling definitief.\n\n"
  . "Je taart is bevroren. Leg hem thuis meteen in de vriezer, of ontdooi hem minimaal 12 uur in de koelkast, met de doos open. Daarna blijft hij gekoeld nog 3 dagen goed. Vries hem niet opnieuw in.\n"
  . "Haast? Zet hem bevroren ongeveer 15 minuten in de oven op 180 graden en laat hem daarna 30 minuten rusten.\n"
  . "Allergenen: bevat tarwe (gluten), ei en melk (lactose). Kan soja, amandelen, walnoten en andere noten bevatten. Alle ingrediënten staan op taartlab.nl/bestellen.html\n\n"
  . "Verdien er meteen een taartpunt bij: stuur Taartlab door naar iemand die ook gek is op appeltaart. Bestelt diegene vóór {$deadline}, 23:59 voor het eerst een hele taart en noemt jouw naam? Dan krijgen jullie allebei een gratis punt, al bij deze levering. Doorsturen via WhatsApp: {$deelLink}\n\n"
  . "Klopt er iets niet? Antwoord dan op deze mail.\n\nGroet,\nRik van Taartlab\n\n"
  . "Taartlab is onderdeel van De Loor Studio\nVrachelsedijk 81, 4904 TA Oosterhout, KvK 89193423\nBtw-nummer NL004706414B16\ninfo@taartlab.nl\n";
// Dezelfde mail in de huisstijl. Alles met tabellen en losse stijlen, omdat mailapps weinig anders begrijpen.
$h = function ($s) { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
$rij = function ($a, $b, $vet = false) {
  $s = 'padding:7px 0;font-size:15px;line-height:1.4;color:#2B1B14;' . ($vet ? 'font-weight:bold;border-top:1px solid #E2D6C2;' : '');
  return "<tr><td style=\"{$s}\">{$a}</td><td align=\"right\" style=\"{$s}white-space:nowrap;padding-left:12px\">{$b}</td></tr>";
};
$al = 'margin:0 0 14px;font-size:15px;line-height:1.6;color:#2B1B14';
$kopje = 'margin:26px 0 8px;font-family:Georgia,serif;font-size:19px;line-height:1.3;color:#7A2333';
$html = '<!DOCTYPE html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="format-detection" content="telephone=no,date=no,address=no,email=no"><title>Je bestelling bij Taartlab</title><style>a[x-apple-data-detectors]{color:inherit!important;text-decoration:none!important;font:inherit!important}</style></head>'
  . '<body style="margin:0;padding:0;background:#FBF2E2"><div style="display:none;max-height:0;overflow:hidden">' . $h("{$n} x {$p[0]}, {$datum}.") . '</div>'
  . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FBF2E2"><tr><td align="center" style="padding:24px 12px">'
  . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;font-family:Arial,Helvetica,sans-serif">'
  . '<tr><td style="padding:22px 28px;font-family:Georgia,serif;font-size:24px;font-weight:bold;color:#2B1B14"><span style="color:#7A2333">&bull;</span> Taartlab</td></tr>'
  . '<tr><td><img src="https://taartlab.nl/assets/deelfoto.jpg" width="560" alt="Appeltaart van Taartlab" style="display:block;width:100%;height:auto;border:0"></td></tr>'
  . '<tr><td style="padding:28px">'
  . '<h1 style="margin:0 0 14px;font-family:Georgia,serif;font-size:27px;line-height:1.25;color:#2B1B14">Dank je wel, ' . $h($naam) . '</h1>'
  . "<p style=\"{$al}\">Ik heb je bestelling ontvangen. Je krijgt van mij een betaalverzoek op " . $h($tel) . '. Na je betaling is je bestelling definitief.</p>'
  . "<h2 style=\"{$kopje}\">Je bestelling</h2><table role=\"presentation\" width=\"100%\" cellpadding=\"0\" cellspacing=\"0\">"
  . $rij($h("{$n} x {$p[0]}"), $euro($n * $p[1])) . ($l[1] ? $rij('Bezorgen', $euro($l[1])) : '') . ($punten ? $rij($punten . ' gratis ' . ($punten === 1 ? 'taartpunt' : 'taartpunten') . ' van je stempelkaart', '€0,00') : '') . $rij('Totaal, inclusief btw', $euro($n * $p[1] + $l[1]), true) . '</table>'
  . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px"><tr><td style="background:#2B1B14;padding:18px 20px;font-size:15px;line-height:1.6;color:#FBF2E2">'
  . '<strong style="color:#EBCB8C">' . ucfirst($datum) . '</strong><br>' . $h($moment) . '<br>' . $h($l[0]) . ($l[1] ? '<br>' . $h($adres) : '') . '</td></tr></table>'
  . "<h2 style=\"{$kopje}\">Bewaren en ontdooien</h2>"
  . "<p style=\"{$al}\">Je taart is bevroren. Leg hem thuis meteen in de vriezer, of ontdooi hem minimaal 12 uur in de koelkast, met de doos open. Daarna blijft hij gekoeld nog 3 dagen goed. Vries hem niet opnieuw in.</p>"
  . "<p style=\"{$al}\"><strong>Haast?</strong> Zet hem bevroren ongeveer 15 minuten in de oven op 180 graden en laat hem daarna 30 minuten rusten.</p>"
  . "<p style=\"{$al}\"><strong>Allergenen:</strong> bevat tarwe (gluten), ei en melk (lactose). Kan soja, amandelen, walnoten en andere noten bevatten. <a href=\"https://taartlab.nl/bestellen.html\" style=\"color:#7A2333\">Bekijk alle ingrediënten</a></p>"
  . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:22px 0 30px"><tr><td style="border:1.5px solid #D9A544;border-radius:10px;padding:18px 20px;font-size:15px;line-height:1.6;color:#2B1B14">'
  . '<span style="display:inline-block;font-size:11px;font-weight:bold;letter-spacing:1px;text-transform:uppercase;color:#7A2333;background:#F6EAD4;border-radius:99px;padding:4px 10px;margin-bottom:8px">Nog tot ' . $h($deadline) . ', 23:59</span><br>'
  . '<strong style="font-family:Georgia,serif;font-size:19px">Verdien er <em style="color:#7A2333">meteen</em> een taartpunt bij</strong><br>Stuur Taartlab door naar iemand die ook gek is op appeltaart. Bestelt diegene vóór de deadline voor het eerst een hele taart en noemt jouw naam? Dan krijgen jullie allebei een gratis punt, al bij <strong style="color:#7A2333">deze levering</strong>.<br>'
  . '<span style="display:inline-block;margin-top:10px;font-size:14px"><strong style="color:#7A2333">+1</strong> voor jou &nbsp;&amp;&nbsp; <strong style="color:#7A2333">+1</strong> voor hen</span><br>'
  . '<a href="' . $h($deelLink) . '" style="display:inline-block;margin-top:10px;background:#25D366;color:#FFFFFF;font-weight:bold;padding:10px 16px;border-radius:999px;text-decoration:none">Stuur door via WhatsApp</a></td></tr></table>'
  . "<p style=\"{$al}\">Klopt er iets niet? Antwoord dan op deze mail.</p><p style=\"margin:0;font-size:15px;line-height:1.6;color:#2B1B14\">Groet,<br>Rik van Taartlab</p></td></tr>"
  . '<tr><td style="padding:18px 28px;background:#F6EAD4;font-size:12px;line-height:1.6;color:#5A483F">Taartlab is onderdeel van De Loor Studio<br>Vrachelsedijk 81, 4904 TA Oosterhout, KvK 89193423<br>Btw-nummer NL004706414B16<br>info@taartlab.nl</td></tr>'
  . '</table></td></tr></table></body></html>';

function verstuur($aan, $onderwerp, $tekst, $antwoord, $html = '') {
  $deel = function ($soort, $s) { return "Content-Type: {$soort}; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($s)); };
  $kop = ['From' => 'Taartlab <info@taartlab.nl>', 'Reply-To' => $antwoord, 'MIME-Version' => '1.0'];
  if ($html) {
    $g = 'tl_' . bin2hex(random_bytes(12));
    $kop['Content-Type'] = "multipart/alternative; boundary=\"{$g}\"";
    $body = "--{$g}\r\n" . $deel('text/plain', $tekst) . "--{$g}\r\n" . $deel('text/html', $html) . "--{$g}--\r\n";
  } else {
    $kop += ['Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => 'base64'];
    $body = chunk_split(base64_encode($tekst));
  }
  return mail($aan, '=?UTF-8?B?' . base64_encode($onderwerp) . '?=', $body, $kop, '-finfo@taartlab.nl');
}
$kopie = verstuur('info@taartlab.nl', 'Bestelling ' . ($bestelnr ? "{$bestelnr} " : '') . "{$naam}: {$n} x {$p[0]}", ($bestelnr ? "Bestelnummer: {$bestelnr} (staat in het beheer)\nBetaalverzoek: " . $euro($n * $p[1] + $l[1]) . ', omschrijving: Taartlab bestelling ' . (int) $dag->format('j') . ' ' . ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'][(int) $dag->format('n') - 1] . ' - ' . $n . ' ' . ($p[1] === 3650 ? ($n === 1 ? 'hele taart' : 'hele taarten') : ($n === 1 ? 'halve taart' : 'halve taarten')) . ' (TL-' . substr($bestelnr, -4) . ")\n" . ($punten ? "GEEF MEE: {$punten} gratis " . ($punten === 1 ? 'taartpunt' : 'taartpunten') . " van de stempelkaart\n" : '') . "\n" : ($dbfout ? "Let op: niet in het beheer gezet, voeg hem daar zelf toe.\n\n" : '')) . "{$naam}\n{$tel}\n{$email}\n\n{$regels}\nGetipt door / code: " . ($code ?: 'niemand ingevuld') . " ({$via})\n" . ($code !== '' && !preg_match('/^\d{3}-[A-Za-z2-9]{4}$/', $code) && $p[1] === 3650 ? "Tip: is dit de eerste hele taart van deze klant? Geef dan allebei een taartpunt via Beloning toevoegen. Staat de bestelling van de tipgever nog open, dan gaat het punt vanzelf mee. Is die al betaald, verzilver het punt dan bij de bestelling van deze levering.\n" : ''), $email);
$klant = verstuur($email, 'Je bestelling bij Taartlab', $tekst, 'info@taartlab.nl', $html);
stop($kopie ? 200 : 500, $kopie, $klant);
