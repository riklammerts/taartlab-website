<?php
// Openbare lijst met reacties uit het proefpanel die Rik heeft vrijgegeven, plus het gemiddelde van ALLE cijfers.
require __DIR__ . '/../app/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=300');
header('X-Robots-Tag: noindex');
$out = ['aantal' => 0, 'gemiddeld' => null, 'reacties' => []];
try {
    $db = tl_db();
    $a = $db->query('SELECT AVG(score), COUNT(*) FROM panel_reviews')->fetch(PDO::FETCH_NUM);
    $out['aantal'] = (int) $a[1];
    $out['gemiddeld'] = $a[1] ? round((float) $a[0], 1) : null;
    $rows = $db->query("SELECT score, site_name, site_text, created_at FROM panel_reviews WHERE site_shown = 1 AND public_ok = 'ja' AND site_text <> '' ORDER BY created_at DESC LIMIT 12")->fetchAll();
    foreach ($rows as $r) $out['reacties'][] = ['naam' => (string) $r['site_name'], 'cijfer' => (int) $r['score'], 'tekst' => (string) $r['site_text'], 'maand' => substr((string) $r['created_at'], 0, 7)];
} catch (Throwable $e) {
    // Database niet bereikbaar of migratie nog niet gedraaid: toon gewoon niets.
}
echo json_encode($out, JSON_UNESCAPED_UNICODE);
