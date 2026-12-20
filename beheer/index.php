<?php
// Beheeromgeving: inloggen met wachtwoord en tweede factor. Stap 1: status van de database en migraties.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/beheer.php';
admin_start();

if (!tl_config()) { admin_page('Beheer', '<div class="card err">Nog niet ingesteld.</div>', false); exit; }
$db = tl_db();
if (!in_array('001_basis', tl_applied(), true)) { header('Location: /beheer/setup.php'); exit; }

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string) ($_POST['do'] ?? '');

    if ($do === 'inloggen') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        // Hooguit 5 pogingen per kwartier per IP en per e-mailadres
        if (!tl_rate('login-ip|' . tl_ip(), 5, 900) || !tl_rate('login-mail|' . $email, 5, 900)) {
            $msg = 'Te veel pogingen. Wacht een kwartier en probeer het opnieuw.';
        } else {
            $s = $db->prepare('SELECT id, password_hash, totp_secret FROM admin_users WHERE email = ?');
            $s->execute([$email]);
            $a = $s->fetch();
            // Altijd een hash controleren, zodat de responstijd niet verraadt of het adres bestaat
            $okPw = password_verify((string) ($_POST['wachtwoord'] ?? ''), $a['password_hash'] ?? '$2y$10$Fm6O6o/hH3K091n8dB4PpOCn8ELeVXiIwaA.A1zmiP0xDV4ma7c02');
            if ($a && $okPw && totp_verify($a['totp_secret'], (string) ($_POST['code'] ?? ''))) {
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int) $a['id'];
                $_SESSION['admin_seen'] = time();
                $db->prepare('UPDATE admin_users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$a['id']]);
                tl_audit((int) $a['id'], 'ingelogd', 'admin_users', (int) $a['id']);
                header('Location: /beheer/'); exit;
            }
            $msg = 'E-mailadres, wachtwoord of code klopt niet.';
        }
    } elseif ($do === 'uitloggen') {
        $_SESSION = []; session_regenerate_id(true);
        header('Location: /beheer/'); exit;
    } elseif ($do === 'migreren' && ($id = admin_id())) {
        $done = tl_migrate();
        tl_audit($id, 'migratie', 'schema', null, $done ? implode(', ', $done) : 'niets openstaand');
        $msg = $done ? 'Uitgevoerd: ' . implode(', ', $done) : 'Er stond niets open.';
    }
}

$admin = admin_id();
$err = $msg ? '<div class="card' . ($admin ? '' : ' err') . '">' . e($msg) . '</div>' : '';
$err .= $admin ? admin_flash() : '';

if (!$admin) {
    admin_page('Inloggen', $err . '<div class="card"><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="inloggen">'
        . '<label for="m">E-mailadres</label><input id="m" name="email" type="email" autocomplete="username" required>'
        . '<label for="w">Wachtwoord</label><input id="w" name="wachtwoord" type="password" autocomplete="current-password" required>'
        . '<label for="c">Code uit je authenticator-app</label><input id="c" name="code" inputmode="numeric" autocomplete="one-time-code" required>'
        . '<button>Inloggen</button></form></div><p><small><a href="/beheer/herstel.php">Kom je er niet in? Inloggen herstellen</a></small></p>', false);
    exit;
}

// Status: migraties en aantallen
$applied = tl_applied();
$pending = array_values(array_diff(tl_migrations(), $applied));
$rows = '';
foreach (['customers' => 'Klanten', 'orders' => 'Bestellingen', 'stamps' => 'Stempels', 'rewards' => 'Beloningen', 'referrals' => 'Verwijzingen', 'audit_logs' => 'Logregels'] as $t => $label) {
    $rows .= '<tr><td>' . e($label) . '</td><td>' . (int) $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn() . '</td></tr>';
}
$env = !empty(tl_config()['is_test']) ? '<p class="warn"><b>Testomgeving.</b> Gegevens hier zijn niet echt.</p>' : '';
admin_page('Overzicht', $err . $env
    . '<div class="card"><h2 style="margin-top:0">Database</h2><p>Uitgevoerde migraties: ' . e(implode(', ', $applied) ?: 'geen') . '</p>'
    . ($pending ? '<p class="warn">Nog uit te voeren: ' . e(implode(', ', $pending)) . '</p><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="migreren"><button>Migraties uitvoeren</button></form>'
                : '<p class="ok">Alles is bijgewerkt.</p>')
    . '</div><div class="card"><h2 style="margin-top:0">Inhoud</h2><table>' . $rows . '</table></div>'
    . '<p><a href="/beheer/klanten.php">Naar klanten</a> · <a href="/beheer/bestellingen.php">Naar bestellingen</a> · <a href="/beheer/import.php">Klanten importeren</a></p>');
