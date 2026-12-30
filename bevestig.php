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
$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$cfg = function_exists('tl_config') ? tl_config() : [];
$hele = $p[1] === 3650; $totaal = $n * $p[1] + $l[1]; $stuks = $n * ($hele ? 10 : 5);
$taart = $n . ' ' . ($hele ? 'hele' : 'halve') . ($n === 1 ? ' taart' : ' taarten');
$dl = (clone $dag)->modify('-3 days');
$deadline = $dagen[(int) $dl->format('w')] . ' ' . (int) $dl->format('j') . ' ' . $maanden[$dl->format('n') - 1];
$voornaam = preg_split('/\s+/', trim($naam))[0] ?? '';
// Dezelfde omschrijving in de mail aan de klant en in het betaalverzoek: zo herkent de klant dat het klopt
$omschrijving = $bestelnr ? 'Taartlab bestelling ' . (int) $dag->format('j') . ' ' . ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'][(int) $dag->format('n') - 1] . ' - ' . $taart . ' (TL-' . substr($bestelnr, -4) . ')' : '';
$tijd = lcfirst($moment);
$waar = $l[1] ? 'Ik bezorg je taart op ' . $datum . ', ' . $tijd . '.' : 'Je haalt je taart op bij Le Sorelline, Vrijstraat 48 in Eindhoven, op ' . $datum . ', ' . $tijd . '.';
$kaart = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($l[1] ? $adres : 'Vrijstraat 48, Eindhoven');
$cadeau = $punten ? ($punten === 1 ? 'Je hebt 1 gratis taartpunt gespaard. Die krijg je bij deze bestelling erbij.' : "Je hebt {$punten} gratis taartpunten gespaard. Die krijg je bij deze bestelling erbij.") : '';
$deelLink = 'https://wa.me/?text=' . rawurlencode('Ik heb appeltaart voor in de vriezer besteld bij Taartlab. Misschien iets voor jou? Bestel je vóór ' . $deadline . ' voor het eerst een hele taart en vul je bij "Getipt door" mijn naam in (' . $voornaam . ')? Dan krijgen we allebei een gratis taartpunt. https://taartlab.nl');

// ---------- Mail aan de klant: eerst wat er nu gebeurt, dan de bestelling ----------
$betaal = 'Je krijgt binnen een dag een betaalverzoek van ' . $euro($totaal) . ' op ' . $tel . '. Na je betaling is je bestelling definitief.';
$tekst = "Hoi {$voornaam},\n\nDank je wel, ik heb je bestelling ontvangen.\n\nZO GAAT HET VERDER\n"
  . "1. {$betaal}" . ($omschrijving ? " Er staat bij: {$omschrijving}." : '') . "\n2. {$waar}" . ($l[1] ? " Op dit adres: {$adres}." : '') . "\n3. Leg de taart thuis meteen in de vriezer. Hij is bevroren.\n\n"
  . "Klopt je nummer, adres of tijd niet? Antwoord dan op deze mail.\n\n"
  . "JE BESTELLING" . ($bestelnr ? " ({$bestelnr})" : '') . "\n{$taart}, {$stuks} punten: " . $euro($n * $p[1]) . "\n" . ($l[1] ? "{$l[0]}: " . $euro($l[1]) : 'Ophalen in Eindhoven: gratis') . "\nTotaal, inclusief btw: " . $euro($totaal) . "\n" . ($cadeau ? "{$cadeau}\n" : '') . "\n"
  . "ZIN IN TAART?\nOntdooi hem minimaal 12 uur in de koelkast, met de doos open. Daarna blijft hij gekoeld nog 3 dagen goed. Vries hem niet opnieuw in.\n"
  . "Haast? Zet hem bevroren ongeveer 15 minuten in de oven op 180 graden en laat hem daarna 30 minuten rusten.\n\n"
  . "Allergenen: bevat tarwe (gluten), ei en melk (lactose). Kan soja, amandelen, walnoten en andere noten bevatten. Alle ingrediënten staan op taartlab.nl/bestellen.html\n\n"
  . "VERDIEN ER EEN TAARTPUNT BIJ\nStuur Taartlab door naar iemand die ook gek is op appeltaart. Bestelt diegene vóór {$deadline}, 23:59 voor het eerst een hele taart en noemt jouw naam? Dan krijgen jullie allebei een gratis punt, al bij deze levering. Doorsturen via WhatsApp: {$deelLink}\n\n"
  . "Groet,\nRik van Taartlab\n\n"
  . "Taartlab is onderdeel van De Loor Studio\nVrachelsedijk 81, 4904 TA Oosterhout, KvK 89193423\nBtw-nummer NL004706414B16\ninfo@taartlab.nl\n";

// Mails in de huisstijl. Alles met tabellen en losse stijlen, omdat mailapps weinig anders begrijpen.
$al = 'margin:0 0 14px;font-size:16px;line-height:1.6;color:#2B1B14';
$kopje = 'margin:0 0 10px;font-family:Georgia,serif;font-weight:normal;font-size:22px;line-height:1.3;color:#2B1B14';
$link = 'color:#7A2333;text-decoration:underline';
$knop = 'display:inline-block;padding:14px 22px;border-radius:6px;font-size:16px;font-weight:bold;text-decoration:none;';
$rij = function ($a, $b, $vet = false) {
  $s = 'padding:10px 0;font-size:16px;line-height:1.45;color:#2B1B14;vertical-align:top;border-top:1px solid ' . ($vet ? '#A08A72;font-weight:bold;' : '#E3D5BD;');
  return "<tr><td style=\"{$s}\">{$a}</td><td align=\"right\" style=\"{$s}white-space:nowrap;padding-left:12px\">{$b}</td></tr>";
};
$tabel = function ($in) { return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $in . '</table>'; };
$blok = function ($in) { return '<tr><td style="padding:26px 28px 14px;border-top:1px solid #E3D5BD">' . $in . '</td></tr>'; };
$vast = function ($s) use ($h) { return '<span class="td" style="white-space:nowrap">' . $h($s) . '</span>'; };
$klein = function ($s) { return '<br><span class="tz" style="font-size:14px;color:#6A564A">' . $s . '</span>'; };
// Donkere modus: eigen warme kleuren. Apple Mail leest prefers-color-scheme, Outlook zet data-ogsc en data-ogsb op de pagina.
$donker = ['.tb' => 'background:#1B110C', '.tk' => 'background:#2B1B14', '.tl' => 'background:#3A271D', '.tk td' => 'border-color:#5A4436', '.tk td,.tk p,.tk h1,.tk h2,.tk span,.tk strong' => 'color:#F6EAD4', '.tk .tz,.tk .tz span' => 'color:#CDB9A2', '.tk .tn' => 'color:#E0A468',
  '.tk a' => 'color:#F2B6BD', '.tk .tw' => 'background:#8F2C3F;color:#FFF8EC', '.tk .to' => 'border-color:#F2B6BD', '.tk .td a' => 'color:inherit'];
$css = ''; $cssOutlook = '';
foreach ($donker as $kies => $stijl) {
  $stijl = str_replace(';', '!important;', $stijl) . '!important';
  $css .= "{$kies}{{$stijl}}";
  foreach (explode(',', $kies) as $een) $cssOutlook .= "[data-ogsc] {$een},[data-ogsb] {$een}{{$stijl}}";
}
$css = '.td a,a[x-apple-data-detectors]{color:inherit!important;text-decoration:none!important;font:inherit!important}@media (prefers-color-scheme:dark){' . $css . '}' . $cssOutlook;
// Onzichtbaar teken in datums en tijden, anders maken mailapps er blauwe agendalinks van
$dt = function ($s) use ($h) { return '<span class="td">' . preg_replace('/(\d)(?=[ :])/u', '$1&zwnj;', $h($s)) . '</span>'; };
$mail = function ($titel, $voorproef, $in) use ($h, $css) {
  return '<!DOCTYPE html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark"><meta name="format-detection" content="telephone=no,date=no,address=no,email=no"><title>' . $h($titel) . '</title><style>' . $css . '</style></head>'
    . '<body class="tb" style="margin:0;padding:0;background:#FBF2E2"><div style="display:none;max-height:0;overflow:hidden">' . $h($voorproef) . '</div>'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="tb" style="background:#FBF2E2"><tr><td align="center" style="padding:20px 10px">'
    . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="tk" style="max-width:560px;background:#FFFFFF;font-family:Arial,Helvetica,sans-serif">' . $in . '</table></td></tr></table></body></html>';
};
$stap = function ($nr, $in) {
  return '<tr><td width="30" class="tn" style="padding:11px 0;border-top:1px solid #E3D5BD;vertical-align:top;font-family:Georgia,serif;font-size:20px;line-height:1.25;color:#8F5420">' . $nr . '</td><td style="padding:11px 0;border-top:1px solid #E3D5BD;font-size:16px;line-height:1.55;color:#2B1B14">' . $in . '</td></tr>';
};
$html = $mail('Je bestelling bij Taartlab', 'Je krijgt binnen een dag een betaalverzoek van ' . $euro($totaal) . '.',
  '<tr><td style="padding:22px 28px 0;font-family:Georgia,serif;font-size:22px;font-weight:bold;color:#2B1B14">Taartlab</td></tr>'
  . '<tr><td align="center" style="padding:18px 28px 0"><img src="https://taartlab.nl/assets/mail/' . ($hele ? 'mail-taart.png' : 'mail-halve.png') . '" width="220" height="220" alt="' . ($hele ? 'Hele' : 'Halve') . ' appeltaart van bovenaf" style="display:block;width:220px;height:220px;border:0"></td></tr>'
  . '<tr><td style="padding:18px 28px 26px"><h1 style="margin:0 0 10px;font-family:Georgia,serif;font-weight:normal;font-size:30px;line-height:1.2;color:#2B1B14">Dank je wel, ' . $h($voornaam) . '</h1>'
  . "<p style=\"{$al}\">Ik heb je bestelling ontvangen. Zo gaat het verder:</p>"
  . $tabel($stap(1, '<strong>Je krijgt binnen een dag een betaalverzoek van ' . $euro($totaal) . '</strong> op ' . $vast($tel) . '. Na je betaling is je bestelling definitief.' . ($omschrijving ? $klein('Er staat bij: ' . $dt($omschrijving)) : ''))
    . $stap(2, ($l[1] ? 'Ik bezorg je taart op ' : 'Je haalt je taart op bij Le Sorelline op ') . '<strong>' . $dt($datum) . '</strong>, ' . $h(explode(' (', $tijd)[0]) . ' <span style="white-space:nowrap">' . $dt('(' . explode(' (', $tijd)[1]) . '</span>' . '.' . $klein($l[1] ? '<span class="td">' . $h($adres) . '</span>' : 'Vrijstraat 48, Eindhoven. <a href="' . $h($kaart) . "\" style=\"{$link}\">Bekijk op de kaart</a>"))
    . $stap(3, 'Leg de taart thuis meteen in de vriezer. Hij is bevroren.'))
  . '<p style="margin:12px 0 0;font-size:16px;line-height:1.6;color:#2B1B14">Klopt je nummer, adres of tijd niet? Antwoord dan op deze mail.</p></td></tr>'
  . $blok("<h2 style=\"{$kopje}\">Je bestelling</h2>" . $tabel(
      $rij($h($taart) . $klein($stuks . ' punten, bevroren en voorgesneden'), $euro($n * $p[1])) . $rij($l[1] ? $h($l[0]) : 'Ophalen in Eindhoven', $l[1] ? $euro($l[1]) : 'gratis')
      . ($punten ? $rij($punten . ' gratis ' . ($punten === 1 ? 'taartpunt' : 'taartpunten') . ' van je stempelkaart', '€0,00') : '') . $rij('Totaal, inclusief btw', $euro($totaal), true))
    . ($bestelnr ? '<p class="tz" style="margin:4px 0 12px;font-size:14px;line-height:1.5;color:#6A564A">Bestelnummer ' . $h($bestelnr) . '</p>' : ''))
  . $blok("<h2 style=\"{$kopje}\">Zin in taart?</h2><p style=\"{$al}\">Ontdooi hem minimaal 12 uur in de koelkast, met de doos open. Daarna blijft hij gekoeld nog 3 dagen goed. Vries hem niet opnieuw in.</p>"
    . "<p style=\"{$al}\"><strong>Haast?</strong> Zet hem bevroren ongeveer 15 minuten in de oven op 180 graden en laat hem daarna 30 minuten rusten.</p>"
    . "<p style=\"{$al}\"><strong>Allergenen:</strong> bevat tarwe (gluten), ei en melk (lactose). Kan soja, amandelen, walnoten en andere noten bevatten. <a href=\"https://taartlab.nl/bestellen.html\" style=\"{$link}\">Bekijk alle ingrediënten</a></p>")
  . $blok("<h2 style=\"{$kopje}\">Verdien er een taartpunt bij</h2><p style=\"{$al}\">Stuur Taartlab door naar iemand die ook gek is op appeltaart. Bestelt diegene vóór " . $dt($deadline . ', 23:59') . ' voor het eerst een hele taart en noemt jouw naam? Dan krijgen jullie allebei een gratis punt, al bij deze levering.</p>'
    . '<p style="margin:0 0 14px"><a class="to" href="' . $h($deelLink) . "\" style=\"{$knop}border:1px solid #7A2333;color:#7A2333\">Stuur door via WhatsApp</a></p>")
  . $blok("<p style=\"{$al}\">Groet,<br>Rik van Taartlab</p>")
  . '<tr><td class="tl tz" style="padding:18px 28px;background:#F6EAD4;font-size:13px;line-height:1.6;color:#5A483F">Taartlab is onderdeel van De Loor Studio<br><span class="td">Vrachelsedijk 81, 4904 TA Oosterhout<br>KvK 89193423<br>Btw-nummer NL004706414B16</span><br><a href="mailto:info@taartlab.nl" style="color:#5A483F">info@taartlab.nl</a></td></tr>');

// ---------- Mail aan Rik: eerst wat hij moet doen ----------
$wa = preg_replace('/\D/', '', str_replace('(0)', '', $tel));
$wa = strncmp($wa, '00', 2) === 0 ? substr($wa, 2) : (strncmp($wa, '0', 1) === 0 ? '31' . substr($wa, 1) : $wa);
$waLink = 'https://wa.me/' . $wa . '?text=' . rawurlencode("Hoi {$voornaam}, dank je wel voor je bestelling bij Taartlab: {$taart}, {$datum}. Hierbij het betaalverzoek van " . $euro($totaal) . ":\n\n\n\nMaak alvast een plekje vrij in je vriezer.\n\nSmakelijke groet,\nRik van Taartlab 🥧");
$beheer = $bestelnr && !empty($cfg['base_url']) ? rtrim($cfg['base_url'], '/') . '/beheer/bestellingen.php' : '';
$letop = [];
if ($dbfout) $letop[] = 'Niet in het beheer gezet. Voeg deze bestelling daar zelf toe.';
if ($punten) $letop[] = "Geef mee: {$punten} gratis " . ($punten === 1 ? 'taartpunt' : 'taartpunten') . ' van de stempelkaart.';
if ($code !== '' && !preg_match('/^\d{3}-[A-Za-z2-9]{4}$/', $code) && $hele) $letop[] = 'Getipt door ' . $code . '. Is dit de eerste hele taart van deze klant? Geef dan allebei een taartpunt via Beloning toevoegen. Staat de bestelling van de tipgever nog open, dan gaat het punt vanzelf mee. Is die al betaald, verzilver het punt dan bij de bestelling van deze levering.';
$tip = $code !== '' ? $code . ' (' . ($via === 'zelf ingevuld of geen' ? 'zelf ingevuld' : $via) . ')' : 'niemand ingevuld';
$rikTekst = 'Betaalverzoek: ' . $euro($totaal) . ($omschrijving ? "\nOmschrijving: {$omschrijving}" : '') . "\nWhatsApp: {$waLink}\n\n" . ($letop ? 'LET OP: ' . implode("\nLET OP: ", $letop) . "\n\n" : '')
  . "{$naam}\n{$tel}\n{$email}\n\n{$taart}: " . $euro($n * $p[1]) . "\n" . ($l[1] ? 'Bezorgen: ' . $euro($l[1]) . "\n" : '') . 'Totaal: ' . $euro($totaal) . "\n\n{$datum}, {$tijd}\n{$l[0]}" . ($l[1] ? "\n{$adres}\nRoute: {$kaart}" : '') . "\n\nGetipt door / code: {$tip}\n" . ($bestelnr ? "Bestelnummer: {$bestelnr}\n" : '') . ($beheer ? "Beheer: {$beheer}\n" : '');
$rikHtml = $mail('Nieuwe bestelling', $euro($totaal) . ', ' . $datum . ', ' . $tijd,
  '<tr><td style="padding:26px 28px 22px"><h1 style="margin:0 0 12px;font-size:23px;line-height:1.3;color:#2B1B14">Stuur ' . $h($voornaam) . ' een betaalverzoek van ' . $euro($totaal) . '</h1>'
  . ($omschrijving ? "<p style=\"{$al}\">Omschrijving om te kopiëren:<br><strong class=\"td\">" . $h($omschrijving) . '</strong></p>' : '')
  . '<p style="margin:0"><a class="tw" href="' . $h($waLink) . "\" style=\"{$knop}background:#7A2333;color:#FFF8EC\">WhatsApp " . $h($voornaam) . '</a></p><p class="tz" style="margin:10px 0 0;font-size:14px;line-height:1.5;color:#6A564A">Plak je betaallink op de lege regel in het midden.</p></td></tr>'
  . ($letop ? '<tr><td class="tl" style="padding:16px 28px;background:#F6EAD4;font-size:16px;line-height:1.55;color:#2B1B14"><strong>Let op</strong><br>' . implode('<br><br>', array_map($h, $letop)) . '</td></tr>' : '')
  . $blok("<h2 style=\"{$kopje}\">" . ($l[1] ? 'Bezorgen' : 'Ophalen') . '</h2>' . "<p style=\"{$al}\"><strong>" . $dt(ucfirst($datum)) . '</strong><br>' . $dt($moment) . '<br>' . ($l[1] ? '<span class="td">' . $h($adres) . '</span><br><a href="' . $h($kaart) . "\" style=\"{$link}\">Open in Google Maps</a>" : 'Vrijstraat 48, Eindhoven') . '</p>')
  . $blok("<h2 style=\"{$kopje}\">Bestelling</h2>" . $tabel($rij($h($taart), $euro($n * $p[1])) . ($l[1] ? $rij($h($l[0]), $euro($l[1])) : '') . $rij('Totaal', $euro($totaal), true)))
  . $blok("<h2 style=\"{$kopje}\">Klant</h2><p style=\"{$al}\">" . $h($naam) . '<br><a href="tel:+' . $h($wa) . "\" style=\"{$link}\">" . $h($tel) . '</a><br><a href="mailto:' . $h($email) . "\" style=\"{$link}\">" . $h($email) . '</a><br>Getipt door: ' . $h($tip) . '</p>'
    . ($bestelnr ? "<p style=\"{$al}\">Bestelnummer " . $h($bestelnr) . ($beheer ? '<br><a href="' . $h($beheer) . "\" style=\"{$link}\">Open het beheer</a>" : '') . '</p>' : '')));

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
$test = !empty($cfg['is_test']) ? '[TEST] ' : '';
$kopie = verstuur('info@taartlab.nl', $test . 'Bestelling ' . ($bestelnr ? "{$bestelnr} " : '') . "{$naam}: {$taart}, " . ($l[1] ? lcfirst($l[0]) : 'ophalen') . ', ' . $euro($totaal), $rikTekst, $email, $rikHtml);
$klant = verstuur($email, $test . 'Je appeltaart voor ' . $datum, $tekst, 'info@taartlab.nl', $html);
stop($kopie ? 200 : 500, $kopie, $klant);
