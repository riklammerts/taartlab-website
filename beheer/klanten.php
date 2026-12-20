<?php
// Klantenlijst: zoeken en een klant toevoegen.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/beheer.php';
require __DIR__ . '/../app/loyalty.php';
admin_start();
$admin = admin_require();
$db = tl_db();
tl_expire_rewards();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $name = trim((string) ($_POST['naam'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $code = strtoupper(trim((string) ($_POST['kaartcode'] ?? '')));
    if ($name === '' || mb_strlen($name) > 120) admin_back('Vul een naam in.', '/beheer/klanten.php');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) admin_back('Dat e-mailadres klopt niet.', '/beheer/klanten.php');
    if ($code !== '' && !preg_match('/^\d{3}-[A-Z0-9]{4}$/', $code)) admin_back('Een kaartcode ziet eruit als 001-ABCD.', '/beheer/klanten.php');
    try {
        $id = tl_customer_create($admin, $name, $email, trim((string) ($_POST['telefoon'] ?? '')), $code, trim((string) ($_POST['notitie'] ?? '')));
        if (!empty($_POST['panel'])) $db->prepare('UPDATE customers SET panel = 1 WHERE id = ?')->execute([$id]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') admin_back('Er is al een klant met dit e-mailadres of deze kaartcode.', '/beheer/klanten.php');
        throw $e;
    }
    admin_back('Klant toegevoegd.', '/beheer/klant.php?id=' . $id);
}

$q = trim((string) ($_GET['q'] ?? ''));
$sql = "SELECT c.id, c.name, c.customer_code, c.email,
          (SELECT COUNT(*) FROM stamps s WHERE s.customer_id = c.id AND s.reward_id IS NULL AND s.voided_at IS NULL AND s.held = 0) AS open_stamps,
          (SELECT COUNT(*) FROM stamps s WHERE s.customer_id = c.id AND s.reward_id IS NULL AND s.voided_at IS NULL AND s.held = 1) AS held_stamps, c.panel, c.review_at,
          (SELECT COUNT(*) FROM rewards r WHERE r.customer_id = c.id AND r.status = 'beschikbaar') AS rewards,
          (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status = 'aangemaakt') AS unpaid
        FROM customers c WHERE c.deleted_at IS NULL";
$args = [];
if ($q !== '') { $sql .= ' AND (c.name LIKE ? OR c.email_norm LIKE ? OR c.customer_code LIKE ?)'; $like = '%' . $q . '%'; $args = [$like, strtolower($like), strtoupper($like)]; }
$s = $db->prepare($sql . ' ORDER BY c.name LIMIT 300'); $s->execute($args);
$n = tl_stamps_per_reward();

$rows = '';
foreach ($s->fetchAll() as $c) {
    $rows .= '<tr><td><a href="/beheer/klant.php?id=' . (int) $c['id'] . '"><b>' . e($c['name']) . '</b></a>'
        . ($c['customer_code'] ? '<br><small>' . e($c['customer_code']) . '</small>' : '') . '</td>'
        . '<td>' . (int) $c['open_stamps'] . '/' . $n . ($c['held_stamps'] ? '<br><small>+' . (int) $c['held_stamps'] . ' wacht</small>' : '') . ($c['panel'] && !$c['review_at'] ? '<br><span class="tag t-aangemaakt">wacht op cijfer</span>' : '') . '</td>'
        . '<td>' . ($c['rewards'] ? '<span class="tag t-beschikbaar">' . (int) $c['rewards'] . ' klaar</span>' : '') . '</td>'
        . '<td>' . ($c['unpaid'] ? '<span class="tag t-aangemaakt">' . (int) $c['unpaid'] . ' open</span>' : '') . '</td></tr>';
}

admin_page('Klanten', admin_flash()
    . '<div class="card"><form method="get" class="row"><div><label for="q">Zoek op naam, e-mail of kaartcode</label><input id="q" name="q" value="' . e($q) . '"></div><div style="flex:0 0 auto"><button>Zoeken</button></div></form></div>'
    . '<div class="card">' . ($rows ? '<table><tr><th>Klant</th><th>Stempels</th><th>Beloning</th><th>Betaling</th></tr>' . $rows . '</table>' : '<p>Nog geen klanten' . ($q !== '' ? ' gevonden' : '') . '.</p>') . '</div>'
    . '<div class="card"><details' . ($rows ? '' : ' open') . '><summary>Klant toevoegen</summary><form method="post">' . csrf_field()
    . '<label for="n">Naam</label><input id="n" name="naam" maxlength="120" required>'
    . '<label for="m">E-mailadres <small>(mag leeg)</small></label><input id="m" name="email" type="email" maxlength="190">'
    . '<label for="t">Telefoon <small>(mag leeg)</small></label><input id="t" name="telefoon" maxlength="30">'
    . '<label for="k">Kaartcode proefpanel <small>(bijvoorbeeld 001-ABCD, mag leeg)</small></label><input id="k" name="kaartcode" maxlength="8" autocapitalize="characters">'
    . '<label for="o">Notitie <small>(mag leeg)</small></label><input id="o" name="notitie" maxlength="255">'
    . '<label style="font-weight:400"><input type="checkbox" name="panel" value="1" style="width:auto"> Lid van het proefpanel: stempels tellen pas na het cijfer</label>'
    . '<button>Toevoegen</button></form></details></div>');
