<?php
// Stuurt na een bestelling een bevestiging naar de klant en een kopie naar info@taartlab.nl.
// Prijzen worden hier opnieuw berekend, zodat niemand ze in de browser kan aanpassen.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function stop($code, $ok) { http_response_code($code); echo json_encode(['ok' => $ok]); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') stop(405, false);
$host = parse_url($_SERVER['HTTP_ORIGIN'] ?? '', PHP_URL_HOST);
if (!in_array($host, ['taartlab.nl', 'www.taartlab.nl'], true)) stop(403, false);
if (!empty($_POST['_gotcha'])) stop(200, true);

function veld($k, $max) {
  $v = $_POST[$k] ?? ''; if (!is_string($v)) return '';
  $v = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $v));
  return preg_match('/^.{0,' . $max . '}$/u', $v) ? $v : '';
}
$producten = ['Halve taart (5 stuks) — €19,50' => ['Halve taart (5 stuks), bevroren', 1950], 'Hele taart (10 stuks) — €36,50' => ['Hele taart (10 stuks), bevroren', 3650]];
$levering = ['Afhalen bij Le Sorelline in Eindhoven (Vrijstraat 48)' => ['Afhalen aan de Vrijstraat 48 in Eindhoven', 0], 'Bezorgen in Eindhoven (+€3,50, binnen 5 km van het centrum)' => ['Bezorgen in Eindhoven', 350], 'Bezorgen in Oosterhout (+€3,50)' => ['Bezorgen in Oosterhout', 350]];
$p = $producten[veld('product', 80)] ?? null; $l = $levering[veld('delivery', 120)] ?? null;
$n = filter_var($_POST['aantal'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
$email = filter_var(veld('email', 120), FILTER_VALIDATE_EMAIL);
$naam = veld('naam', 60); $tel = veld('telefoon', 25); $adres = veld('bezorgadres', 120); $moment = veld('moment', 40); $code = veld('code', 12); $via = veld('code_via', 40);
$dag = DateTime::createFromFormat('!Y-m-d', veld('leverdatum', 10));
if (!$p || !$l || !$n || !$email || $naam === '' || !$dag || !preg_match('/^(Ochtend|Middag|Avond) \(\d\d:\d\d–\d\d:\d\d\)$/u', $moment)) stop(422, false);
if ($l[1] && $adres === '') stop(422, false);
if (preg_match('~https?:|www\.|//~i', $naam . ' ' . $adres . ' ' . $tel)) stop(422, false); // geen links in mails naar anderen

// Rem tegen misbruik: hooguit 5 bestellingen per uur vanaf hetzelfde adres
$f = sys_get_temp_dir() . '/taartlab_' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m-d'));
$t = array_filter(is_file($f) ? explode("\n", (string) file_get_contents($f)) : [], function ($x) { return (int) $x > time() - 3600; });
if (count($t) >= 5) stop(429, false);
$t[] = time(); @file_put_contents($f, implode("\n", $t), LOCK_EX);

$maanden = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
$datum = 'zaterdag ' . (int) $dag->format('j') . ' ' . $maanden[$dag->format('n') - 1];
$euro = function ($c) { return '€' . number_format($c / 100, 2, ',', '.'); };
$regels = "{$n} x {$p[0]}: " . $euro($n * $p[1]) . "\n" . ($l[1] ? 'Bezorgen: ' . $euro($l[1]) . "\n" : '') . 'Totaal: ' . $euro($n * $p[1] + $l[1]) . " (inclusief btw)\n\n"
  . "{$datum}, " . strtolower($moment) . "\n{$l[0]}" . ($l[1] ? "\n{$adres}" : '') . "\n";
$tekst = "Hoi {$naam},\n\nDank je wel, ik heb je bestelling ontvangen.\n\n{$regels}\n"
  . "Je krijgt van mij een betaalverzoek op {$tel}. Na je betaling is je bestelling definitief.\n\n"
  . "Je taart is bevroren. Leg hem thuis meteen in de vriezer, of ontdooi hem minimaal 12 uur in de koelkast, met de doos open. Daarna blijft hij gekoeld nog 3 dagen goed. Vries hem niet opnieuw in.\n"
  . "Haast? Zet hem bevroren ongeveer 15 minuten in de oven op 180 graden en laat hem daarna 30 minuten rusten.\n"
  . "Allergenen: bevat tarwe (gluten), ei en melk (lactose). Kan soja, amandelen, walnoten en andere noten bevatten. Alle ingrediënten staan op taartlab.nl/bestellen.html\n\n"
  . "Klopt er iets niet? Antwoord dan op deze mail.\n\nGroet,\nRik van Taartlab\n\n"
  . "Taartlab is onderdeel van De Loor Studio\nVrachelsedijk 81, 4904 TA Oosterhout, KvK 89193423\nBtw-nummer NL004706414B16\ninfo@taartlab.nl\n";
function verstuur($aan, $onderwerp, $tekst, $antwoord) {
  $kop = ['From' => 'Taartlab <info@taartlab.nl>', 'Reply-To' => $antwoord, 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => 'base64'];
  return mail($aan, '=?UTF-8?B?' . base64_encode($onderwerp) . '?=', chunk_split(base64_encode($tekst)), $kop, '-finfo@taartlab.nl');
}
$kopie = verstuur('info@taartlab.nl', "Bestelling {$naam}: {$n} x {$p[0]}", "{$naam}\n{$tel}\n{$email}\n\n{$regels}\nCode: " . ($code ?: 'geen') . " ({$via})\n", $email);
$klant = verstuur($email, 'Je bestelling bij Taartlab', $tekst, 'info@taartlab.nl');
stop($kopie ? 200 : 500, $kopie);
