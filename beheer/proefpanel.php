<?php
// Alle cijfers van het proefpanel, met het gemiddelde.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/beheer.php';
require __DIR__ . '/../app/loyalty.php';
admin_start();
$admin = admin_require();
$db = tl_db();

$rows = $db->query('SELECT r.*, c.name AS cname FROM panel_reviews r LEFT JOIN customers c ON c.id = r.customer_id ORDER BY r.created_at DESC LIMIT 500')->fetchAll();
$avg = $db->query('SELECT AVG(score), COUNT(*) FROM panel_reviews')->fetch(PDO::FETCH_NUM);
$panel = $db->query('SELECT COUNT(*), SUM(review_at IS NOT NULL) FROM customers WHERE panel = 1 AND deleted_at IS NULL')->fetch(PDO::FETCH_NUM);

$t = '';
foreach ($rows as $r) {
    $who = $r['customer_id'] ? '<a href="/beheer/klant.php?id=' . (int) $r['customer_id'] . '">' . e($r['cname']) . '</a>' : e($r['name'] ?: 'Onbekend');
    $t .= '<tr><td style="font:700 26px Georgia,serif;color:var(--wine);width:52px">' . (int) $r['score'] . '</td><td><b>' . $who . '</b>'
        . ($r['code'] ? ' <small>' . e($r['code']) . '</small>' : '') . ($r['customer_id'] ? '' : ' <span class="tag t-aangemaakt">niet gekoppeld</span>')
        . ($r['taste'] ? '<br>' . nl2br(e($r['taste'])) : '')
        . '<br><small>' . e(tl_local($r['created_at'])) . ($r['public_ok'] ? ' · mag geplaatst worden' : '') . '</small></td></tr>';
}

admin_page('Proefpanel', '<div class="card"><div class="row"><div><small>Gemiddeld cijfer</small><div style="font:700 34px Georgia,serif;color:var(--wine)">'
    . ($avg[1] ? number_format((float) $avg[0], 1, ',', '') : '–') . '</div></div><div><small>Antwoorden</small><div style="font:700 34px Georgia,serif">' . (int) $avg[1] . '</div></div>'
    . '<div><small>Panelleden met cijfer</small><div style="font:700 34px Georgia,serif">' . (int) $panel[1] . '/' . (int) $panel[0] . '</div></div></div></div>'
    . '<div class="card">' . ($t ? '<table>' . $t . '</table>' : '<p>Nog geen cijfers.</p>') . '</div>'
    . '<p><small>Niet gekoppeld betekent: zonder geldige kaartcode ingevuld. Open dan de klant en tik op Cijfer ontvangen.</small></p>');
