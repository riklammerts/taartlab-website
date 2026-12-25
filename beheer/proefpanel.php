<?php
// Alle cijfers van het proefpanel, met het gemiddelde.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/beheer.php';
require __DIR__ . '/../app/loyalty.php';
admin_start();
$admin = admin_require();
$db = tl_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['id'] ?? 0);
    $q = $db->prepare("SELECT * FROM panel_reviews WHERE id = ?"); $q->execute([$id]); $rv = $q->fetch();
    if (!$rv) admin_back('Reactie niet gevonden.', '/beheer/proefpanel.php');
    if (($_POST['do'] ?? '') === 'verwijderen') {
        $db->prepare('DELETE FROM panel_reviews WHERE id = ?')->execute([$id]);
        tl_audit($admin, 'reactie_verwijderd', 'panel_reviews', $id, 'cijfer ' . (int) $rv['score'] . ($rv['name'] ? ', ' . mb_substr((string) $rv['name'], 0, 40) : ''));
        admin_back('De reactie is verwijderd en telt niet meer mee in het gemiddelde.'
            . ($rv['customer_id'] ? ' Had deze reactie een gratis taartpunt opgeleverd? Trek die dan in op de klantpagina.' : ''), '/beheer/proefpanel.php');
    }
    if (($_POST['do'] ?? '') === 'tonen') {
        if ($rv['public_ok'] !== 'ja') admin_back('Deze proever heeft geen toestemming gegeven om de reactie te plaatsen.', '/beheer/proefpanel.php');
        $naam = trim((string) ($_POST['naam'] ?? '')); $tekst = trim((string) ($_POST['tekst'] ?? ''));
        if ($naam === '' || $tekst === '') admin_back('Vul een voornaam en de tekst in.', '/beheer/proefpanel.php#r' . $id);
        $db->prepare('UPDATE panel_reviews SET site_shown = 1, site_name = ?, site_text = ? WHERE id = ?')->execute([mb_substr($naam, 0, 40), mb_substr($tekst, 0, 400), $id]);
        tl_audit($admin, 'review_op_site', 'panel_reviews', $id);
        admin_back('De reactie staat op de website.', '/beheer/proefpanel.php#r' . $id);
    }
    if (($_POST['do'] ?? '') === 'verbergen') {
        $db->prepare('UPDATE panel_reviews SET site_shown = 0 WHERE id = ?')->execute([$id]);
        tl_audit($admin, 'review_van_site', 'panel_reviews', $id);
        admin_back('De reactie staat niet meer op de website.', '/beheer/proefpanel.php#r' . $id);
    }
}
$shownCount = (int) $db->query('SELECT COUNT(*) FROM panel_reviews WHERE site_shown = 1')->fetchColumn();

$rows = $db->query('SELECT r.*, c.name AS cname FROM panel_reviews r LEFT JOIN customers c ON c.id = r.customer_id ORDER BY r.created_at DESC LIMIT 500')->fetchAll();
$avg = $db->query('SELECT AVG(score), COUNT(*) FROM panel_reviews')->fetch(PDO::FETCH_NUM);
$panel = $db->query('SELECT COUNT(*), SUM(review_at IS NOT NULL) FROM customers WHERE panel = 1 AND deleted_at IS NULL')->fetch(PDO::FETCH_NUM);

function site_form(array $r): string {
    if ($r['public_ok'] !== 'ja') return '';
    $first = preg_split('/\s+/', trim((string) ($r['site_name'] ?: ($r['name'] ?: ($r['cname'] ?? '')))))[0] ?? '';
    $text = (string) ($r['site_text'] ?: trim((string) $r['taste']));
    if ($r['site_shown']) {
        return '<div class="site-on"><span class="tag ok">Op de website</span> <q>' . e($r['site_text']) . '</q> <small>— ' . e($r['site_name']) . '</small>'
            . '<form method="post" style="margin-top:8px">' . csrf_field() . '<input type="hidden" name="do" value="verbergen"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="alt">Van de website halen</button></form></div>';
    }
    if ($text === '') return '';
    return '<details class="site-form"><summary>Tonen op de website</summary><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="tonen"><input type="hidden" name="id" value="' . (int) $r['id'] . '">'
        . '<label>Voornaam</label><input name="naam" maxlength="40" value="' . e($first) . '" required>'
        . '<label>Tekst (je mag tikfouten verbeteren, niet de inhoud)</label><textarea name="tekst" maxlength="400" rows="3" required>' . e($text) . '</textarea>'
        . '<button>Op de website zetten</button></form></details>';
}

$t = '';
foreach ($rows as $r) {
    $who = $r['customer_id'] ? '<a href="/beheer/klant.php?id=' . (int) $r['customer_id'] . '">' . e($r['cname']) . '</a>' : e($r['name'] ?: 'Onbekend');
    $t .= '<tr id="r' . (int) $r['id'] . '"><td style="font:700 26px Georgia,serif;color:var(--wine);width:52px">' . (int) $r['score'] . '</td><td><b>' . $who . '</b>'
        . ($r['code'] ? ' <small>' . e($r['code']) . '</small>' : '') . ($r['customer_id'] ? '' : ' <span class="tag t-aangemaakt">niet gekoppeld</span>')
        . ($r['taste'] ? '<br>' . nl2br(e($r['taste'])) : '')
        . '<br><small>' . e(tl_local($r['created_at'])) . ($r['public_ok'] === 'ja' ? ' · mag geplaatst worden' : ' · geen toestemming om te plaatsen') . '</small>'
        . site_form($r)
        . '<form method="post" style="margin-top:8px" onsubmit="return confirm(\'Deze reactie definitief verwijderen? Hij telt dan niet meer mee in het gemiddelde.\')">' . csrf_field()
        . '<input type="hidden" name="do" value="verwijderen"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="alt" style="font-size:.85rem;padding:6px 12px">Verwijderen</button></form>'
        . '</td></tr>';
}

admin_page('Proefpanel', '<div class="card"><div class="row"><div><small>Gemiddeld cijfer</small><div style="font:700 34px Georgia,serif;color:var(--wine)">'
    . ($avg[1] ? number_format((float) $avg[0], 1, ',', '') : '–') . '</div></div><div><small>Antwoorden</small><div style="font:700 34px Georgia,serif">' . (int) $avg[1] . '</div></div>'
    . '<div><small>Panelleden met cijfer</small><div style="font:700 34px Georgia,serif">' . (int) $panel[1] . '/' . (int) $panel[0] . '</div></div></div></div>'
    . '<div class="card">' . ($t ? '<table>' . $t . '</table>' : '<p>Nog geen cijfers.</p>') . '</div>'
    . '<p><small>Op de website: ' . $shownCount . ' reactie' . ($shownCount === 1 ? '' : 's') . '. Het blok op de homepage verschijnt vanaf 3 reacties. Kies niet alleen de hoogste cijfers.</small></p>'
    . '<p><small>Niet gekoppeld betekent: zonder geldige kaartcode ingevuld. Open dan de klant en tik op Cijfer ontvangen.</small></p>');
