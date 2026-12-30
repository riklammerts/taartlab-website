<?php
// Mailt een taartaanvraag van een bedrijf naar info@taartlab.nl en stuurt de aanvrager een bevestiging.
// In de bevestiging staat geen vrije tekst uit het formulier, zodat niemand er berichten aan anderen mee kan sturen.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function stop($code, $ok, $klant = false) { http_response_code($code); echo json_encode(['ok' => $ok, 'klant' => $klant]); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') stop(405, false);
$host = parse_url($_SERVER['HTTP_ORIGIN'] ?? '', PHP_URL_HOST);
if (!in_array($host, ['taartlab.nl', 'www.taartlab.nl', 'test.taartlab.nl'], true)) stop(403, false);
$d = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($d)) stop(422, false);
$w = function ($k, $max) use ($d) {
  $v = $d[$k] ?? ''; if (!is_scalar($v)) return '';
  return trim(mb_substr(preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $v), 0, $max, 'UTF-8'));
};
$email = filter_var($w('email', 120), FILTER_VALIDATE_EMAIL);
$bedrijf = $w('bedrijf', 100); $naam = $w('naam', 80);
if (!$email || $bedrijf === '' || $naam === '' || !preg_match('/^\d{4}-\d\d-\d\d$/', $w('datum', 10)) || !preg_match('/^[1-9]\d{0,3}$/', $w('personen', 4))) stop(422, false);
$dag = DateTime::createFromFormat('!Y-m-d', $w('datum', 10));
if (!$dag || $dag->format('Y-m-d') !== $w('datum', 10)) stop(422, false);

// Rem tegen misbruik: hooguit 5 aanvragen per uur
$f = sys_get_temp_dir() . '/taartlab_kantoor_' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m-d'));
$t = array_filter(is_file($f) ? explode("\n", (string) file_get_contents($f)) : [], function ($x) { return (int) $x > time() - 3600; });
if (count($t) >= 5) stop(429, false);
$t[] = time(); @file_put_contents($f, implode("\n", $t), LOCK_EX);

// Rekenhulp: één punt per persoon, afgerond op halve taarten van 5 punten
$halven = (int) ceil((int) $w('personen', 4) / 5);
$tekst = '';
foreach (['datum' => 10, 'personen' => 4, 'plaats' => 30, 'bedrijf' => 100, 'naam' => 80, 'email' => 120, 'telefoon' => 25, 'wens' => 1000] as $k => $max) {
  if ($w($k, $max) !== '') $tekst .= ucfirst($k) . ': ' . $w($k, $max) . "\n";
}
$tekst .= "\nBij 1 punt per persoon: " . implode(' en ', array_filter([intdiv($halven, 2) ? intdiv($halven, 2) . ' hele' : '', $halven % 2 ? '1 halve' : ''])) . " (" . $halven * 5 . " punten)\n";
$kop = ['From' => 'Taartlab <info@taartlab.nl>', 'Reply-To' => $email, 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => 'base64'];
$ok = mail('info@taartlab.nl', '=?UTF-8?B?' . base64_encode(($host === 'test.taartlab.nl' ? '[TEST] ' : '') . 'Aanvraag kantoor: ' . mb_substr($bedrijf, 0, 25, 'UTF-8')) . '?=', chunk_split(base64_encode($tekst)), $kop, '-finfo@taartlab.nl');
if (!$ok) stop(500, false);

// ---------- Bevestiging aan de aanvrager, in de stijl van de bestelmail (bevestig.php) ----------
$maanden = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
$dagen = ['zondag', 'maandag', 'dinsdag', 'woensdag', 'donderdag', 'vrijdag', 'zaterdag'];
$datum = $dagen[(int) $dag->format('w')] . ' ' . (int) $dag->format('j') . ' ' . $maanden[(int) $dag->format('n') - 1];
$voornaam = preg_split('/\s+/u', $naam)[0] ?? '';
if (!preg_match("/^[\p{L}\p{M}'’-]{1,30}$/u", $voornaam)) $voornaam = '';
$mensen = (int) $w('personen', 4);
$plaats = in_array($w('plaats', 30), ['Eindhoven', 'Oosterhout', 'Breda', 'Ergens anders'], true) ? $w('plaats', 30) : '';
$hele = intdiv($halven, 2); $halve = $halven % 2;
$taart = implode(' en ', array_filter([$hele ? $hele . ($hele > 1 ? ' hele taarten' : ' hele taart') : '', $halve ? '1 halve' . ($hele ? '' : ' taart') : '']));
$prijs = '€' . number_format(($hele * 3650 + $halve * 1950) / 100, 2, ',', '.');
$dank = 'Dank je wel' . ($voornaam !== '' ? ", {$voornaam}" : '');
$allergie = 'bevat tarwe (gluten), ei en melk (lactose). Kan soja, amandelen, walnoten en andere noten bevatten.';

$tekst = 'Hoi' . ($voornaam !== '' ? " {$voornaam}" : '') . ",\n\nDank je wel, ik heb je aanvraag ontvangen.\n\nZO GAAT HET VERDER\n1. Ik kijk wat er kan op {$datum}.\n2. Je krijgt een voorstel van mij per mail. Je zit nog nergens aan vast.\n\n"
  . "Klopt er iets niet of wil je nog iets toevoegen? Antwoord dan op deze mail.\n\n"
  . "JE AANVRAAG\nDatum: {$datum}\nMensen: {$mensen}\n" . ($plaats !== '' ? "Plaats: {$plaats}\n" : '') . "Taart: {$taart}, " . $halven * 5 . " punten\nRichtprijs, inclusief btw: {$prijs}\nBezorgen in Eindhoven, Oosterhout of Breda kost €3,50.\n\n"
  . "Allergenen: {$allergie} Alle ingrediënten staan op taartlab.nl/bestellen.html\n\nGroet,\nRik van Taartlab\n\n"
  . "Taartlab is onderdeel van De Loor Studio\nVrachelsedijk 81, 4904 TA Oosterhout, KvK 89193423\nBtw-nummer NL004706414B16\ninfo@taartlab.nl\n";

$h = function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); };
$al = 'margin:0 0 14px;font-size:16px;line-height:1.6;color:#2B1B14';
$kopje = 'margin:0 0 10px;font-family:Georgia,serif;font-weight:normal;font-size:22px;line-height:1.3;color:#2B1B14';
// Onzichtbaar teken in de datum, anders maken mailapps er een blauwe agendalink van
$dt = '<span class="td">' . preg_replace('/(\d)(?= )/u', '$1&zwnj;', $h($datum)) . '</span>';
$rij = function ($a, $b, $vet = false) {
  $s = 'padding:10px 0;font-size:16px;line-height:1.45;color:#2B1B14;vertical-align:top;border-top:1px solid ' . ($vet ? '#A08A72;font-weight:bold;' : '#E3D5BD;');
  return "<tr><td style=\"{$s}\">{$a}</td><td align=\"right\" style=\"{$s}padding-left:12px\">{$b}</td></tr>";
};
$stap = function ($nr, $in) {
  return '<tr><td width="30" class="tn" style="padding:11px 0;border-top:1px solid #E3D5BD;vertical-align:top;font-family:Georgia,serif;font-size:20px;line-height:1.25;color:#8F5420">' . $nr . '</td><td style="padding:11px 0;border-top:1px solid #E3D5BD;font-size:16px;line-height:1.55;color:#2B1B14">' . $in . '</td></tr>';
};
$tabel = function ($in) { return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $in . '</table>'; };
$blok = function ($in) { return '<tr><td style="padding:26px 28px 14px;border-top:1px solid #E3D5BD">' . $in . '</td></tr>'; };
// Donkere modus: dezelfde eigen kleuren als de bestelmail
$css = ''; $cssOutlook = '';
foreach (['.tb' => 'background:#1B110C', '.tk' => 'background:#2B1B14', '.tl' => 'background:#3A271D', '.tk td' => 'border-color:#5A4436', '.tk td,.tk p,.tk h1,.tk h2,.tk span,.tk strong' => 'color:#F6EAD4', '.tk .tz,.tk .tz span' => 'color:#CDB9A2', '.tk .tn' => 'color:#E0A468', '.tk a' => 'color:#F2B6BD', '.tk .td a' => 'color:inherit'] as $kies => $stijl) {
  $stijl = str_replace(';', '!important;', $stijl) . '!important';
  $css .= "{$kies}{{$stijl}}";
  foreach (explode(',', $kies) as $een) $cssOutlook .= "[data-ogsc] {$een},[data-ogsb] {$een}{{$stijl}}";
}
$css = '.td a,a[x-apple-data-detectors]{color:inherit!important;text-decoration:none!important;font:inherit!important}@media (prefers-color-scheme:dark){' . $css . '}' . $cssOutlook;

$html = '<!DOCTYPE html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><meta name="supported-color-schemes" content="light dark"><meta name="format-detection" content="telephone=no,date=no,address=no,email=no"><title>Je aanvraag bij Taartlab</title><style>' . $css . '</style></head>'
  . '<body class="tb" style="margin:0;padding:0;background:#FBF2E2"><div style="display:none;max-height:0;overflow:hidden">Je krijgt een voorstel van mij per mail.</div>'
  . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="tb" style="background:#FBF2E2"><tr><td align="center" style="padding:20px 10px">'
  . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" class="tk" style="max-width:560px;background:#FFFFFF;font-family:Arial,Helvetica,sans-serif">'
  . '<tr><td style="padding:22px 28px 0;font-family:Georgia,serif;font-size:22px;font-weight:bold;color:#2B1B14">Taartlab</td></tr>'
  . '<tr><td align="center" style="padding:18px 28px 0"><img src="https://taartlab.nl/assets/mail/' . ($hele ? 'mail-taart.png' : 'mail-halve.png') . '" width="220" height="220" alt="' . ($hele ? 'Hele' : 'Halve') . ' appeltaart van bovenaf" style="display:block;width:220px;height:220px;border:0"></td></tr>'
  . '<tr><td style="padding:18px 28px 26px"><h1 style="margin:0 0 10px;font-family:Georgia,serif;font-weight:normal;font-size:30px;line-height:1.2;color:#2B1B14">' . $h($dank) . '</h1>'
  . "<p style=\"{$al}\">Ik heb je aanvraag ontvangen. Zo gaat het verder:</p>"
  . $tabel($stap(1, "Ik kijk wat er kan op <strong>{$dt}</strong>.") . $stap(2, '<strong>Je krijgt een voorstel van mij per mail.</strong> Je zit nog nergens aan vast.'))
  . '<p style="margin:12px 0 0;font-size:16px;line-height:1.6;color:#2B1B14">Klopt er iets niet of wil je nog iets toevoegen? Antwoord dan op deze mail.</p></td></tr>'
  . $blok("<h2 style=\"{$kopje}\">Je aanvraag</h2>" . $tabel($rij('Datum', $dt) . $rij('Mensen', $mensen) . ($plaats !== '' ? $rij('Plaats', $h($plaats)) : '')
      . $rij('Taart', str_replace('1 halve', '1&nbsp;halve', $h($taart)) . '<br><span class="tz" style="font-size:14px;color:#6A564A">' . $halven * 5 . ' punten, bevroren en voorgesneden</span>') . $rij('Richtprijs, inclusief btw', $prijs, true))
    . '<p class="tz" style="margin:4px 0 12px;font-size:14px;line-height:1.5;color:#6A564A">Bezorgen in Eindhoven, Oosterhout of Breda kost €3,50.</p>')
  . $blok("<p style=\"{$al}\"><strong>Allergenen:</strong> {$allergie} <a href=\"https://taartlab.nl/bestellen.html\" style=\"color:#7A2333;text-decoration:underline\">Bekijk alle ingrediënten</a></p><p style=\"{$al}\">Groet,<br>Rik van Taartlab</p>")
  . '<tr><td class="tl tz" style="padding:18px 28px;background:#F6EAD4;font-size:13px;line-height:1.6;color:#5A483F">Taartlab is onderdeel van De Loor Studio<br><span class="td">Vrachelsedijk 81, 4904 TA Oosterhout<br>KvK 89193423<br>Btw-nummer NL004706414B16</span><br><a href="mailto:info@taartlab.nl" style="color:#5A483F">info@taartlab.nl</a></td></tr>'
  . '</table></td></tr></table></body></html>';

$g = 'tl_' . bin2hex(random_bytes(12));
$deel = function ($soort, $s) { return "Content-Type: {$soort}; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($s)); };
$klant = mail($email, '=?UTF-8?B?' . base64_encode(($host === 'test.taartlab.nl' ? '[TEST] ' : '') . 'Je taartaanvraag voor ' . $datum) . '?=',
  "--{$g}\r\n" . $deel('text/plain', $tekst) . "--{$g}\r\n" . $deel('text/html', $html) . "--{$g}--\r\n",
  ['From' => 'Taartlab <info@taartlab.nl>', 'Reply-To' => 'info@taartlab.nl', 'MIME-Version' => '1.0', 'Content-Type' => "multipart/alternative; boundary=\"{$g}\""], '-finfo@taartlab.nl');
stop(200, true, $klant);
