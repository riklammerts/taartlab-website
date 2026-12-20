<?php
// Herstel van de beheerlogin: nieuw wachtwoord en nieuwe authenticator-sleutel.
// Werkt alleen met de setup_token uit het configuratiebestand, dat buiten de webmap staat.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/beheer.php';
admin_start();

if (!tl_config()) { admin_page('Herstel', '<div class="card err">Het configuratiebestand ontbreekt.</div>', false); exit; }
try { $db = tl_db(); } catch (Throwable $t) { admin_page('Herstel', '<div class="card err">Geen verbinding met de database. Controleer naam, gebruiker en wachtwoord in config.php.</div>', false); exit; }

$token = (string) (tl_config()['setup_token'] ?? '');
$step = $_SESSION['herstel'] ?? null;
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!tl_rate('herstel|' . tl_ip(), 10, 3600)) { http_response_code(429); admin_page('Herstel', '<div class="card err">Te veel pogingen. Probeer het over een uur opnieuw.</div>', false); exit; }
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'start') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $pw = (string) ($_POST['wachtwoord'] ?? '');
        $s = $db->prepare('SELECT id FROM admin_users WHERE email = ?'); $s->execute([$email]);
        $id = (int) $s->fetchColumn();
        if (strlen($token) < 24 || !hash_equals($token, (string) ($_POST['token'] ?? ''))) $msg = 'De sleutel uit config.php klopt niet.';
        elseif (!$id) $msg = 'Er is geen beheerder met dit e-mailadres.';
        elseif (strlen($pw) < 12) $msg = 'Kies een wachtwoord van minstens 12 tekens.';
        else $_SESSION['herstel'] = $step = ['id' => $id, 'email' => $email, 'hash' => password_hash($pw, PASSWORD_DEFAULT), 'secret' => totp_secret()];
    } elseif ($do === 'bevestig' && $step) {
        if (!totp_verify($step['secret'], (string) ($_POST['code'] ?? ''))) $msg = 'Die code klopt niet. Neem de nieuwste code van het nieuwe account in je app.';
        else {
            $db->prepare('UPDATE admin_users SET password_hash = ?, totp_secret = ? WHERE id = ?')->execute([$step['hash'], $step['secret'], $step['id']]);
            $db->prepare('DELETE FROM rate_limits WHERE bucket IN (?, ?)')->execute([hash('sha256', 'login-ip|' . tl_ip()), hash('sha256', 'login-mail|' . $step['email'])]);
            tl_audit($step['id'], 'login_hersteld', 'admin_users', $step['id']);
            unset($_SESSION['herstel']);
            session_regenerate_id(true);
            admin_page('Hersteld', '<div class="card"><p class="ok"><b>Je nieuwe wachtwoord en code werken nu.</b></p><p>Verwijder het oude Taartlab-account uit je authenticator-app, zodat je ze niet door elkaar haalt.</p><p><a href="/beheer/">Naar inloggen</a></p></div>', false);
            exit;
        }
    }
}
if (isset($_GET['opnieuw'])) { unset($_SESSION['herstel']); header('Location: /beheer/herstel.php'); exit; }

$err = $msg ? '<div class="card err">' . e($msg) . '</div>' : '';
if (!$step) {
    admin_page('Inloggen herstellen', $err . '<div class="card"><p>Stel een nieuw wachtwoord en een nieuwe authenticator-code in. Je hebt de <b>setup_token</b> uit config.php nodig.</p><form method="post">' . csrf_field()
        . '<input type="hidden" name="do" value="start"><label for="t">Sleutel (setup_token uit config.php)</label><input id="t" name="token" type="password" autocomplete="off" required>'
        . '<label for="m">Je e-mailadres als beheerder</label><input id="m" name="email" type="email" autocomplete="username" required>'
        . '<label for="w">Nieuw wachtwoord (minstens 12 tekens)</label><input id="w" name="wachtwoord" type="password" autocomplete="new-password" minlength="12" required>'
        . '<button>Verder</button></form></div>', false);
} else {
    $uri = 'otpauth://totp/Taartlab%20live:' . rawurlencode($step['email']) . '?secret=' . $step['secret'] . '&issuer=Taartlab%20live';
    admin_page('Nieuwe code instellen', $err . '<div class="card"><p>Voeg in je authenticator-app een nieuw account toe met deze sleutel:</p>'
        . '<p class="code">' . e(trim(chunk_split($step['secret'], 4, ' '))) . '</p>'
        . '<p><a href="' . e($uri) . '">Of tik hier om hem direct in je app te zetten</a></p>'
        . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="bevestig"><label for="c">Code van 6 cijfers van het nieuwe account</label>'
        . '<input id="c" name="code" inputmode="numeric" autocomplete="one-time-code" required><button>Bevestigen</button></form>'
        . '<p><a href="/beheer/herstel.php?opnieuw=1">Opnieuw beginnen</a></p></div>', false);
}
