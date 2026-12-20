<?php
// Alle bestellingen: openstaande betalingen afvinken, annuleren en losse bestellingen aan een klant koppelen.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/beheer.php';
require __DIR__ . '/../app/loyalty.php';
require __DIR__ . '/../app/klant.php';
admin_start();
$admin = admin_require();
$db = tl_db();

$filter = in_array($_GET['f'] ?? '', ['open', 'betaald', 'geannuleerd', 'alle'], true) ? $_GET['f'] : 'open';
$self = '/beheer/bestellingen.php?f=' . $filter;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string) ($_POST['do'] ?? '');
    $oid = (int) ($_POST['order'] ?? 0);
    if ($do === 'betaald') {
        $m = tl_order_paid($admin, $oid, (string) ($_POST['manier'] ?? ''));
        if (str_starts_with($m, 'Op betaald')) $m .= tl_mail_paid($oid) ? ' De klant krijgt een mail met zijn stempelkaart.' : ' Er is geen mail gestuurd: geen e-mailadres bekend, of de mail lukte niet.';
        admin_back($m, $self);
    }
    if ($do === 'annuleren') {
        $r = trim((string) ($_POST['reden'] ?? ''));
        if ($r === '') admin_back('Vul een reden in.', $self);
        admin_back(tl_order_cancel($admin, $oid, $r), $self);
    }
    if ($do === 'koppelen') {
        $cid = (int) ($_POST['klant'] ?? 0);
        $s = $db->prepare('SELECT 1 FROM customers WHERE id = ? AND deleted_at IS NULL'); $s->execute([$cid]);
        if (!$s->fetchColumn()) admin_back('Kies een klant.', $self);
        admin_back(tl_order_link($admin, $oid, $cid), $self);
    }
    admin_back('Dat lukte niet.', $self);
}

$where = ['open' => "o.status = 'aangemaakt'", 'betaald' => "o.status = 'betaald'", 'geannuleerd' => "o.status = 'geannuleerd'", 'alle' => '1=1'][$filter];
$orders = $db->query("SELECT o.*, c.name AS cname FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE $where ORDER BY o.delivery_date IS NULL, o.delivery_date DESC, o.id DESC LIMIT 300")->fetchAll();
$customers = $db->query('SELECT id, name FROM customers WHERE deleted_at IS NULL ORDER BY name')->fetchAll();
$copts = ''; foreach ($customers as $c) $copts .= '<option value="' . (int) $c['id'] . '">' . e($c['name']) . '</option>';

$sum = 0; $rows = '';
foreach ($orders as $o) {
    $total = (int) $o['amount_cents'] + (int) $o['delivery_cents']; $sum += $total;
    $mee = $o['status'] === 'aangemaakt' ? tl_reserved_count((int) $o['id']) : 0;
    $rows .= '<tr><td><b>' . e($o['order_no']) . '</b>' . ($mee ? ' <span class="tag t-beschikbaar">+' . $mee . ' taartpunt mee</span>' : '') . '<br>'
        . ($o['customer_id'] ? '<a href="/beheer/klant.php?id=' . (int) $o['customer_id'] . '">' . e($o['cname']) . '</a>' : e($o['customer_name'] ?: 'Onbekend') . ' <span class="tag t-aangemaakt">niet gekoppeld</span>')
        . '<br><small>' . e($o['quantity'] . '× ' . (TL_PRODUCTS[$o['product']] ?? $o['product'])) . ($o['delivery_date'] ? ' · ' . e(tl_local($o['delivery_date'], false)) : '') . '</small>' . ($o['delivery_method'] ? '<br><small>' . e($o['delivery_method'] . ($o['delivery_moment'] ? ', ' . $o['delivery_moment'] : '')) . ($o['delivery_address'] ? '<br>' . e($o['delivery_address']) : '') . ($o['customer_phone'] ? ' · ' . e($o['customer_phone']) : '') . '</small>' : '')
        . ($o['referral_code'] ? '<br><small>Code ' . e($o['referral_code']) . ($o['own_code'] ? ' (eigen)' : '') . '</small>' : '')
        . ($o['source'] === 'formulier' ? ' <span class="tag">website</span>' : '') . '</td>'
        . '<td>' . tl_euro($total) . '<br><small>' . e(TL_PRICE_TYPES[$o['price_type']] ?? $o['price_type']) . '</small></td>'
        . '<td><span class="tag t-' . e($o['status']) . '">' . e($o['status']) . '</span>' . ($o['payment_method'] ? '<br><small>' . e($o['payment_method']) . '</small>' : '') . '<br>';
    if ($o['status'] === 'aangemaakt') {
        $rows .= '<div class="pay"><small>Betaalverzoek ' . tl_euro((int) $o['amount_cents'] + (int) $o['delivery_cents']) . '</small><br><code>' . e(tl_payment_text($o)) . '</code> <button type="button" class="copy" data-copy="' . e(tl_payment_text($o)) . '">Kopieer</button></div>';
        $rows .= '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="betaald"><input type="hidden" name="order" value="' . (int) $o['id'] . '">'
            . '<button name="manier" value="betaalverzoek">Betaald via verzoek</button><button name="manier" value="contant">Contant</button></form>';
    }
    if (!$o['customer_id'] && $copts) {
        $rows .= '<details><summary><small>Aan klant koppelen</small></summary><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="koppelen"><input type="hidden" name="order" value="' . (int) $o['id'] . '">'
            . '<select name="klant">' . $copts . '</select><button>Koppelen</button></form></details>';
    }
    if ($o['status'] !== 'geannuleerd') {
        $rows .= '<details><summary><small>Annuleren</small></summary><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="annuleren"><input type="hidden" name="order" value="' . (int) $o['id'] . '">'
            . '<input name="reden" placeholder="Reden" required maxlength="255"><button class="alt">Annuleren</button></form></details>';
    }
    $rows .= '</td></tr>';
}

$tabs = '';
foreach (['open' => 'Nog te betalen', 'betaald' => 'Betaald', 'geannuleerd' => 'Geannuleerd', 'alle' => 'Alle'] as $k => $l)
    $tabs .= '<a href="/beheer/bestellingen.php?f=' . $k . '" class="tag' . ($k === $filter ? ' t-beschikbaar' : '') . '" style="text-decoration:none;margin:0 6px 6px 0">' . $l . '</a>';

admin_page('Bestellingen', admin_flash() . '<p>' . $tabs . '</p>'
    . '<div class="card">' . ($rows ? '<table class="stack">' . $rows . '</table><p><small>' . count($orders) . ' bestellingen · samen ' . tl_euro($sum) . '</small></p>' : '<p>Geen bestellingen in deze lijst.</p>') . '</div>'
    . '<p><small>Een bestelling voeg je toe bij de klant zelf, via Klanten.</small></p>');
