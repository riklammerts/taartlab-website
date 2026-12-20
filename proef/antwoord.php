<?php
// Mailt een antwoord van het proefpanel naar info@taartlab.nl. Stuurt nooit iets naar een ander adres.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-LiteSpeed-Cache-Control: no-cache');
function stop($code, $ok) { http_response_code($code); echo json_encode(['ok' => $ok]); exit; }
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') stop(405, false);
$host = parse_url($_SERVER['HTTP_ORIGIN'] ?? '', PHP_URL_HOST);
if (!in_array($host, ['taartlab.nl', 'www.taartlab.nl', 'test.taartlab.nl'], true)) stop(403, false);
$d = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
if (!is_array($d)) stop(422, false);
$cijfer = filter_var($d['cijfer'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
if (!$cijfer) stop(422, false);

// Ruime rem, want proevers zitten soms samen op dezelfde wifi: hooguit 40 antwoorden per uur
$f = sys_get_temp_dir() . '/taartlab_proef_' . hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m-d'));
$t = array_filter(is_file($f) ? explode("\n", (string) file_get_contents($f)) : [], function ($x) { return (int) $x > time() - 3600; });
if (count($t) >= 40) stop(429, false);
$t[] = time(); @file_put_contents($f, implode("\n", $t), LOCK_EX);

// Het cijfer ook in de database bewaren. Hoort de kaartcode bij een panellid, dan staat zijn gratis taartpunt klaar.
// Lukt dat niet, dan gaat de mail gewoon door.
$verwerkt = '';
if (is_file(__DIR__ . '/../app/loyalty.php')) {
  try {
    require_once __DIR__ . '/../app/bootstrap.php';
    require_once __DIR__ . '/../app/loyalty.php';
    if (tl_config()) {
      $str = function ($k, $max) use ($d) { $v = $d[$k] ?? ''; return is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, $max, 'UTF-8') : null; };
      $kc = strtoupper((string) ($str('code', 12) ?? ''));
      $kc = preg_match('/^\d{3}-[A-Z0-9]{4}$/', $kc) ? $kc : null;
      $db = tl_db(); $db->beginTransaction();
      $cid = null;
      if ($kc) { $q = $db->prepare('SELECT id FROM customers WHERE customer_code = ? AND deleted_at IS NULL'); $q->execute([$kc]); $cid = (int) $q->fetchColumn() ?: null; }
      $db->prepare('INSERT INTO panel_reviews (customer_id, code, score, taste, name, email, public_ok) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$cid, $kc, $cijfer, $str('smaak', 2000), $str('naam', 120), filter_var($d['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: null, $str('reactie_plaatsen', 10)]);
      if ($cid) $verwerkt = tl_review_received($cid, null, 'Via het proefpanelformulier');
      $db->commit();
    }
  } catch (Throwable $e) {
    if (isset($db) && $db->inTransaction()) $db->rollBack();
    $verwerkt = 'Niet in het beheer gezet, kijk het daar zelf na.';
    error_log('Taartlab: proefpanelantwoord niet in de database gezet: ' . $e->getMessage());
  }
}

$tekst = '';
foreach (['panelnummer', 'code', 'cijfer', 'smaak', 'naam', 'reactie_plaatsen', 'nieuws_mailen', 'verjaardag_herinnering', 'verjaardag', 'email'] as $k) {
  $v = $d[$k] ?? ''; if (!is_scalar($v) || trim((string) $v) === '') continue;
  $v = mb_substr(preg_replace('/[\x00-\x09\x0B-\x1F\x7F]+/', ' ', (string) $v), 0, 2000, 'UTF-8');
  $tekst .= ucfirst(str_replace('_', ' ', $k)) . ': ' . trim($v) . "\n";
}
$nr = preg_match('/^[\w#-]{1,12}$/', (string) (is_scalar($d['panelnummer'] ?? '') ? $d['panelnummer'] : '')) ? $d['panelnummer'] : 'onbekend';
$email = filter_var($d['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: 'info@taartlab.nl';
$kop = ['From' => 'Taartlab <info@taartlab.nl>', 'Reply-To' => $email, 'MIME-Version' => '1.0', 'Content-Type' => 'text/plain; charset=UTF-8', 'Content-Transfer-Encoding' => 'base64'];
if ($verwerkt !== '') $tekst .= "\nBeheer: {$verwerkt}\n";
$ok = mail('info@taartlab.nl', "Proefpanel {$nr}: een {$cijfer}", chunk_split(base64_encode($tekst)), $kop, '-finfo@taartlab.nl');
stop($ok ? 200 : 500, $ok);
