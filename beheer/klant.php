<?php
// Eén klant: stempelkaart, beloningen, bestellingen en correcties.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/beheer.php';
require __DIR__ . '/../app/loyalty.php';
require __DIR__ . '/../app/klant.php';
admin_start();
$admin = admin_require();
$db = tl_db();
tl_expire_rewards();

$id = (int) ($_GET['id'] ?? 0);
$s = $db->prepare('SELECT * FROM customers WHERE id = ? AND deleted_at IS NULL'); $s->execute([$id]);
$c = $s->fetch();
if (!$c) { admin_page('Klant', '<div class="card err">Deze klant bestaat niet.</div>'); exit; }
$self = '/beheer/klant.php?id=' . $id;

// Hoort deze bestelling/beloning bij deze klant?
function own(string $table, int $rowId, int $customer): bool {
    $s = tl_db()->prepare("SELECT 1 FROM `$table` WHERE id = ? AND customer_id = ?"); $s->execute([$rowId, $customer]);
    return (bool) $s->fetchColumn();
}
function need(string $v, string $what, string $back): string {
    $v = trim($v);
    if ($v === '') admin_back("Vul een $what in.", $back);
    return $v;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string) ($_POST['do'] ?? '');
    $oid = (int) ($_POST['order'] ?? 0);
    $rid = (int) ($_POST['reward'] ?? 0);

    if ($do === 'bewerken') {
        $name = need((string) ($_POST['naam'] ?? ''), 'naam', $self);
        $email = trim((string) ($_POST['email'] ?? ''));
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) admin_back('Dat e-mailadres klopt niet.', $self);
        $code = strtoupper(trim((string) ($_POST['kaartcode'] ?? '')));
        if ($code !== '' && !preg_match('/^\d{3}-[A-Z0-9]{4}$/', $code)) admin_back('Een kaartcode ziet eruit als 001-ABCD.', $self);
        $panel = !empty($_POST['panel']) ? 1 : 0;
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE customers SET name = ?, email = ?, email_norm = ?, phone = ?, note = ?, customer_code = ?, panel = ? WHERE id = ?')
                ->execute([mb_substr($name, 0, 120), $email ?: null, tl_email_norm($email), trim((string) ($_POST['telefoon'] ?? '')) ?: null, trim((string) ($_POST['notitie'] ?? '')) ?: null, $code ?: null, $panel, $id]);
            $db->commit();
        } catch (PDOException $e) {
            $db->rollBack();
            if ($e->getCode() === '23000') admin_back('Er is al een andere klant met dit e-mailadres of deze kaartcode.', $self);
            throw $e;
        }
        tl_audit($admin, 'klant_gewijzigd', 'customers', $id);
        admin_back('Gegevens opgeslagen.', $self);
    }
    if ($do === 'verwijderen') {
        if (trim((string) ($_POST['bevestig_naam'] ?? '')) !== trim($c['name'])) admin_back('Typ de naam precies zoals hij hier staat om de klant te verwijderen.', $self);
        $n = tl_customer_delete($admin, $id);
        admin_back('Klant ' . $c['name'] . ' is verwijderd' . ($n ? ', samen met ' . $n . ' bestelling' . ($n === 1 ? '' : 'en') : '') . '.', '/beheer/klanten.php');
    }
    if ($do === 'bestelling') {
        $product = (string) ($_POST['product'] ?? '');
        $type = (string) ($_POST['prijs'] ?? '');
        $qty = (int) ($_POST['aantal'] ?? 0);
        $unitRaw = trim((string) ($_POST['prijs_stuk'] ?? ''));
        $unit = $unitRaw === '' ? null : tl_cents($unitRaw);
        $amount = $unit === null ? null : $unit * max(1, $qty);
        $deliv = tl_cents((string) ($_POST['bezorging'] ?? ''));
        $date = (string) ($_POST['leverdatum'] ?? '');
        if (!isset(TL_PRODUCTS[$product]) || !isset(TL_PRICE_TYPES[$type]) || $qty < 1 || $qty > 50) admin_back('Kies product, aantal en prijs.', $self);
        if ($amount === null || $deliv === null) admin_back('Vul de prijs per taart in als 36,50.', $self);
        if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = '';
        $no = tl_order_create($admin, ['customer_id' => $id, 'delivery_date' => $date, 'product' => $product, 'quantity' => $qty, 'amount_cents' => $amount,
            'delivery_cents' => $deliv, 'price_type' => $type, 'customer_name' => $c['name'], 'customer_email' => $c['email']]);
        admin_back('Bestelling toegevoegd. Zet hem op betaald zodra het geld binnen is.', $self);
    }
    if ($do === 'betaald' && own('orders', $oid, $id)) {
        $m = tl_order_paid($admin, $oid, (string) ($_POST['manier'] ?? ''));
        if (str_starts_with($m, 'Op betaald')) $m .= tl_mail_paid($oid) ? ' De klant krijgt een mail met zijn stempelkaart.' : ' Er is geen mail gestuurd: geen e-mailadres bekend, of de mail lukte niet.';
        admin_back($m, $self);
    }
    if ($do === 'annuleren' && own('orders', $oid, $id)) admin_back(tl_order_cancel($admin, $oid, need((string) ($_POST['reden'] ?? ''), 'reden', $self)), $self);
    if ($do === 'beloning') {
        $type = (string) ($_POST['type'] ?? '');
        if (!isset(TL_REWARD_TYPES[$type]) || $type === 'stempelkaart') admin_back('Kies een soort beloning.', $self);
        tl_reward_create($admin, $id, $type, need((string) ($_POST['reden'] ?? ''), 'reden', $self));
        admin_back('Beloning toegevoegd.', $self);
    }
    if ($do === 'verzilveren' && own('rewards', $rid, $id)) {
        $for = (int) ($_POST['bij'] ?? 0);
        admin_back(tl_reward_redeem($admin, $rid, $for && own('orders', $for, $id) ? $for : null), $self);
    }
    if ($do === 'intrekken' && own('rewards', $rid, $id)) admin_back(tl_reward_revoke($admin, $rid, need((string) ($_POST['reden'] ?? ''), 'reden', $self)), $self);
    if ($do === 'cijfer') {
        $db->beginTransaction();
        try { $m = tl_review_received($id, $admin, 'Handmatig in het beheer'); $db->commit(); } catch (Throwable $t) { $db->rollBack(); throw $t; }
        admin_back($m, $self);
    }
    if ($do === 'stempel_erbij') admin_back(tl_stamp_add($admin, $id, need((string) ($_POST['reden'] ?? ''), 'reden', $self)), $self);
    if ($do === 'stempel_eraf') admin_back(tl_stamp_void($admin, $id, need((string) ($_POST['reden'] ?? ''), 'reden', $self)), $self);
    admin_back('Dat lukte niet.', $self);
}

$n = tl_stamps_per_reward();
$open = tl_open_stamps($id);
$panelInfo = '';
$s = $db->prepare('SELECT score, taste, created_at FROM panel_reviews WHERE customer_id = ? ORDER BY created_at DESC'); $s->execute([$id]);
foreach ($s->fetchAll() as $rv) $panelInfo .= '<p style="margin:8px 0 0"><b style="font:700 22px Georgia,serif;color:var(--wine)">' . (int) $rv['score'] . '</b> <small>' . e(tl_local($rv['created_at'], false)) . '</small>' . ($rv['taste'] ? '<br><small>' . e($rv['taste']) . '</small>' : '') . '</p>';
if ($c['panel']) {
    $panelInfo .= '<p style="margin:8px 0 0">' . ($c['review_at'] ? '<span class="tag t-beschikbaar">Proefpanel: cijfer gegeven ' . e(tl_local($c['review_at'], false)) . '</span>'
        : '<span class="tag t-aangemaakt">Proefpanel: taartpunt wacht op cijfer</span>'
          . '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="cijfer"><button>Cijfer ontvangen</button></form>') . '</p>';
}
$dots = str_repeat('●', min($open, $n)) . str_repeat('○', max(0, $n - $open));

$s = $db->prepare('SELECT * FROM orders WHERE customer_id = ? ORDER BY created_at DESC, id DESC'); $s->execute([$id]);
$orders = $s->fetchAll();
$s = $db->prepare('SELECT r.*, rr.redeemed_at, o.order_no AS red_order, ro.order_no AS res_order FROM rewards r LEFT JOIN reward_redemptions rr ON rr.reward_id = r.id LEFT JOIN orders o ON o.id = rr.order_id LEFT JOIN orders ro ON ro.id = r.reserved_order_id WHERE r.customer_id = ? ORDER BY r.status = \'beschikbaar\' DESC, r.created_at DESC');
$s->execute([$id]);
$rewards = $s->fetchAll();
$s = $db->prepare('SELECT s.*, o.order_no FROM stamps s LEFT JOIN orders o ON o.id = s.order_id WHERE s.customer_id = ? ORDER BY s.created_at DESC, s.id DESC'); $s->execute([$id]);
$stamps = $s->fetchAll();

$openOrders = '';
foreach ($orders as $o) if ($o['status'] !== 'geannuleerd') $openOrders .= '<option value="' . (int) $o['id'] . '">' . e($o['order_no']) . '</option>';

// Beloningen
$rw = '';
foreach ($rewards as $r) {
    $rw .= '<tr><td><span class="tag t-' . e($r['status']) . '">' . e($r['status']) . '</span><br><small>' . e(TL_REWARD_TYPES[$r['type']] ?? $r['type']) . '</small></td>'
        . '<td>' . e($r['description']) . '<br><small>' . e($r['reason']) . '</small>'
        . ($r['status'] === 'beschikbaar' && $r['expires_at'] ? '<br><small>Geldig tot ' . e(tl_local($r['expires_at'], false)) . '</small>' : '')
        . ($r['status'] === 'beschikbaar' && $r['res_order'] ? '<br><span class="tag t-aangemaakt">gaat mee met ' . e($r['res_order']) . '</span>' : '')
        . ($r['redeemed_at'] ? '<br><small>Verzilverd ' . e(tl_local($r['redeemed_at'])) . ($r['red_order'] ? ' bij ' . e($r['red_order']) : '') . '</small>' : '') . '</td><td>';
    if ($r['status'] === 'beschikbaar') {
        $rw .= '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="verzilveren"><input type="hidden" name="reward" value="' . (int) $r['id'] . '">'
            . ($openOrders ? '<select name="bij" style="width:auto;padding:5px"><option value="">bij bestelling…</option>' . $openOrders . '</select>' : '')
            . '<button>Verzilveren</button></form>'
            . '<details><summary><small>Intrekken</small></summary><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="intrekken"><input type="hidden" name="reward" value="' . (int) $r['id'] . '">'
            . '<input name="reden" placeholder="Reden" required maxlength="255"><button class="alt">Intrekken</button></form></details>';
    }
    $rw .= '</td></tr>';
}

// Bestellingen
$or = '';
foreach ($orders as $o) {
    $mee = $o['status'] === 'aangemaakt' ? tl_reserved_count((int) $o['id']) : 0;
    $or .= '<tr><td><b>' . e($o['order_no']) . '</b>' . ($mee ? ' <span class="tag t-beschikbaar">+' . $mee . ' taartpunt mee</span>' : '') . '<br><small>' . e($o['quantity'] . '× ' . (TL_PRODUCTS[$o['product']] ?? $o['product'])) . ($o['delivery_date'] ? ' · ' . e(tl_local($o['delivery_date'], false)) : '') . '</small>' . ($o['delivery_method'] ? '<br><small>' . e($o['delivery_method'] . ($o['delivery_moment'] ? ', ' . $o['delivery_moment'] : '')) . ($o['delivery_address'] ? '<br>' . e($o['delivery_address']) : '') . ($o['customer_phone'] ? ' · ' . e($o['customer_phone']) : '') . '</small>' : '')
        . ($o['referral_code'] ? '<br><small>Code ' . e($o['referral_code']) . ($o['own_code'] ? ' (eigen)' : '') . '</small>' : '')
        . ($o['source'] === 'formulier' ? ' <span class="tag">website</span>' : '') . '</td>'
        . '<td>' . tl_euro((int) $o['amount_cents'] + (int) $o['delivery_cents']) . '<br><small>' . e(TL_PRICE_TYPES[$o['price_type']] ?? $o['price_type']) . '</small></td>'
        . '<td><span class="tag t-' . e($o['status']) . '">' . e($o['status']) . '</span>' . ($o['payment_method'] ? '<br><small>' . e($o['payment_method']) . '</small>' : '') . '<br>';
    if ($o['status'] === 'aangemaakt') {
        $or .= '<div class="pay"><small>Betaalverzoek ' . tl_euro((int) $o['amount_cents'] + (int) $o['delivery_cents']) . '</small><br><code>' . e(tl_payment_text($o)) . '</code> <button type="button" class="copy" data-copy="' . e(tl_payment_text($o)) . '">Kopieer</button></div>';
        $or .= '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="do" value="betaald"><input type="hidden" name="order" value="' . (int) $o['id'] . '">'
            . '<button name="manier" value="betaalverzoek">Betaald via verzoek</button><button name="manier" value="contant">Contant</button></form>';
    }
    if ($o['status'] !== 'geannuleerd') {
        $or .= '<details><summary><small>Annuleren</small></summary><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="annuleren"><input type="hidden" name="order" value="' . (int) $o['id'] . '">'
            . '<input name="reden" placeholder="Reden" required maxlength="255"><button class="alt">Annuleren</button></form></details>';
    }
    $or .= '</td></tr>';
}

// Stempels
$st = '';
foreach ($stamps as $x) {
    $st .= '<tr><td>' . e(tl_local($x['created_at'], false)) . '</td><td>' . e($x['order_no'] ?: ($x['source'] === 'import' ? 'Startstempel' : 'Handmatig')) . ($x['note'] ? '<br><small>' . e($x['note']) . '</small>' : '') . '</td><td>'
        . ($x['voided_at'] ? '<span class="tag t-ingetrokken">ingetrokken</span><br><small>' . e($x['void_reason']) . '</small>' : ($x['reward_id'] ? '<span class="tag t-verzilverd">in beloning</span>' : '<span class="tag t-beschikbaar">open</span>')) . '</td></tr>';
}

$typeOpts = '';
foreach (TL_REWARD_TYPES as $k => $l) if ($k !== 'stempelkaart') $typeOpts .= '<option value="' . $k . '">' . e($l) . '</option>';
$priceOpts = ''; foreach (TL_PRICE_TYPES as $k => $l) $priceOpts .= '<option value="' . $k . '">' . e($l) . '</option>';
$prodOpts = ''; foreach (TL_PRODUCTS as $k => $l) $prodOpts .= '<option value="' . $k . '">' . e($l) . '</option>';

$cnt = static function (string $sql) use ($db, $id): int { $q = $db->prepare($sql); $q->execute([$id]); return (int) $q->fetchColumn(); };
$delOrders = $cnt("SELECT COUNT(*) FROM orders WHERE customer_id = ?");
$delPaid = $cnt("SELECT COUNT(*) FROM orders WHERE customer_id = ? AND status = 'betaald'");
$delStamps = $cnt("SELECT COUNT(*) FROM stamps WHERE customer_id = ? AND voided_at IS NULL");
$delRewards = $cnt("SELECT COUNT(*) FROM rewards WHERE customer_id = ?");
$delInfo = $delOrders . ' bestelling' . ($delOrders === 1 ? '' : 'en') . ($delPaid ? ' (waarvan ' . $delPaid . ' betaald)' : '') . ', ' . $delStamps . ' stempel' . ($delStamps === 1 ? '' : 's') . ' en ' . $delRewards . ' beloning' . ($delRewards === 1 ? '' : 'en');
admin_page($c['name'], admin_flash()
    . '<div class="card"><div class="dots" aria-label="' . $open . ' van ' . $n . ' stempels">' . $dots . '</div><p style="margin:4px 0 0">' . $open . ' van ' . $n . ' stempels'
    . ($c['customer_code'] ? ' · kaart ' . e($c['customer_code']) : '') . '</p>'
    . $panelInfo
    . ($c['email'] ? '<p style="margin:4px 0 0"><small>' . e($c['email']) . '</small></p>' : '') . ($c['note'] ? '<p style="margin:4px 0 0"><small>' . e($c['note']) . '</small></p>' : '') . '</div>'

    . '<h2>Beloningen</h2><div class="card">' . ($rw ? '<table>' . $rw . '</table>' : '<p>Nog geen beloningen.</p>')
    . '<details><summary>Beloning toevoegen</summary><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="beloning">'
    . '<label for="bt">Soort</label><select id="bt" name="type">' . $typeOpts . '</select>'
    . '<label for="br">Reden</label><input id="br" name="reden" required maxlength="255" placeholder="Bijvoorbeeld: eerste klant, bedankt">'
    . '<p><small>Geldig voor ' . (int) tl_setting('reward_valid_days', '183') . ' dagen.</small></p><button>Toevoegen</button></form></details></div>'

    . '<h2>Bestellingen</h2><div class="card">' . ($or ? '<table class="stack">' . $or . '</table>' : '<p>Nog geen bestellingen.</p>')
    . '<details><summary>Bestelling toevoegen</summary><form method="post" id="nieuwe-bestelling">' . csrf_field() . '<input type="hidden" name="do" value="bestelling">'
    . '<div class="row"><div><label for="p">Product</label><select id="p" name="product">' . $prodOpts . '</select></div><div><label for="a">Aantal</label><input id="a" name="aantal" type="number" min="1" max="50" value="1" required></div></div>'
    . '<div class="row"><div><label for="pt">Prijs</label><select id="pt" name="prijs">' . $priceOpts . '</select></div><div><label for="ld">Leverdatum</label><input id="ld" name="leverdatum" type="date"></div></div>'
    . '<div class="row"><div><label for="bd">Prijs per taart</label><input id="bd" name="prijs_stuk" inputmode="decimal" value="36,50" required></div><div><label for="bz">Bezorging</label><input id="bz" name="bezorging" inputmode="decimal" value="0"></div></div>'
    . '<p class="totaal" id="tot"></p>'
    . '<p><small>Een nieuwe bestelling staat op <i>aangemaakt</i>. De stempel komt pas als jij hem op betaald zet. Promo geeft geen stempel.</small></p><button>Toevoegen</button></form></details></div>'

    . '<h2>Stempels</h2><div class="card">' . ($st ? '<table>' . $st . '</table>' : '<p>Nog geen stempels.</p>')
    . '<details><summary>Stempel corrigeren</summary><form method="post">' . csrf_field()
    . '<label for="sr">Reden</label><input id="sr" name="reden" required maxlength="255" placeholder="Bijvoorbeeld: startstempel pilot">'
    . '<button name="do" value="stempel_erbij">Stempel erbij</button> <button name="do" value="stempel_eraf" class="alt">Laatste open stempel intrekken</button></form></details></div>'

    . '<h2>Gegevens</h2><div class="card"><details><summary>Wijzigen</summary><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="bewerken">'
    . '<label for="n">Naam</label><input id="n" name="naam" value="' . e($c['name']) . '" maxlength="120" required>'
    . '<label for="m">E-mailadres</label><input id="m" name="email" type="email" value="' . e($c['email']) . '" maxlength="190">'
    . '<label for="t">Telefoon</label><input id="t" name="telefoon" value="' . e($c['phone']) . '" maxlength="30">'
    . '<label for="o">Notitie</label><input id="o" name="notitie" value="' . e($c['note']) . '" maxlength="255">'
    . '<label for="k">Kaartcode proefpanel</label><input id="k" name="kaartcode" value="' . e($c['customer_code']) . '" maxlength="8" autocapitalize="characters" placeholder="001-ABCD">'
    . '<label style="font-weight:400"><input type="checkbox" name="panel" value="1" style="width:auto"' . ($c['panel'] ? ' checked' : '') . '> Lid van het proefpanel: krijgt een gratis taartpunt na het cijfer</label>'
    . '<button>Opslaan</button></form></details></div>'

    . '<h2>Klant verwijderen</h2><div class="card"><details><summary>Verwijderen</summary><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="verwijderen">'
    . '<p>Hiermee verdwijnt ' . e($c['name']) . ' helemaal, met ' . e($delInfo) . '. Een cijfer uit het proefpanel blijft staan, zonder naam. <b>Dit kun je niet terugdraaien.</b></p>'
    . '<label for="vn">Typ ter bevestiging de naam: <b>' . e($c['name']) . '</b></label><input id="vn" name="bevestig_naam" autocomplete="off" required>'
    . '<button class="gevaar">Klant definitief verwijderen</button></form></details></div>');
