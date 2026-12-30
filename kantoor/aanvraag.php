<?php
// Mailt een taartaanvraag van een bedrijf naar info@taartlab.nl. Stuurt nooit iets naar een ander adres.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function stop($code, $ok) { http_response_code($code); echo json_encode(['ok' => $ok]); exit; }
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
stop($ok ? 200 : 500, $ok);
