<?php
// Eenmalige installatie: maakt de tabellen aan en de eerste beheerder met tweede factor.
// Werkt alleen met de setup_token uit het configuratiebestand, en alleen zolang er nog geen beheerder is.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/beheer.php';
admin_start();

if (!tl_config()) {
    admin_page('Installatie', '<div class="card err">Het configuratiebestand ontbreekt nog. Zet het ingevulde bestand <b>config-test.php</b> in de map <b>taartlab-private</b> in je thuismap.</div>', false);
    exit;
}
try { $db = tl_db(); tl_applied(); }
catch (Throwable $t) { admin_page('Installatie', '<div class="card err">Geen verbinding met de database. Controleer naam, gebruiker en wachtwoord in het configuratiebestand.</div>', false); exit; }

$hasAdmin = in_array('001_basis', tl_applied(), true) && (int) $db->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() > 0;
if ($hasAdmin) { header('Location: /beheer/'); exit; }

$msg = '';
$token = (string) (tl_config()['setup_token'] ?? '');
if (isset($_GET['opnieuw'])) { unset($_SESSION['setup']); header('Location: /beheer/setup.php'); exit; }
$step = $_SESSION['setup'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!tl_rate('setup|' . tl_ip(), 10, 3600)) { http_response_code(429); admin_page('Installatie', '<div class="card err">Te veel pogingen. Probeer het over een uur opnieuw.</div>', false); exit; }

    if (($_POST['do'] ?? '') === 'start') {
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $pw = (string) ($_POST['wachtwoord'] ?? '');
        if (strlen($token) < 24 || !hash_equals($token, (string) ($_POST['token'] ?? ''))) $msg = 'De installatiesleutel klopt niet.';
        elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $msg = 'Vul een geldig e-mailadres in.';
        elseif (strlen($pw) < 12) $msg = 'Kies een wachtwoord van minstens 12 tekens.';
        else {
            tl_migrate();
            $_SESSION['setup'] = $step = ['email' => $email, 'hash' => password_hash($pw, PASSWORD_DEFAULT), 'secret' => totp_secret()];
        }
    } elseif (($_POST['do'] ?? '') === 'bevestig' && $step) {
        if (!totp_verify($step['secret'], (string) ($_POST['code'] ?? ''))) $msg = 'Die code klopt niet. Kijk of de tijd op je telefoon goed staat en probeer de nieuwste code.';
        else {
            $db->beginTransaction();
            if ((int) $db->query('SELECT COUNT(*) FROM admin_users FOR UPDATE')->fetchColumn() === 0) {
                $db->prepare('INSERT INTO admin_users (email, password_hash, totp_secret) VALUES (?, ?, ?)')->execute([$step['email'], $step['hash'], $step['secret']]);
                $id = (int) $db->lastInsertId();
                tl_audit($id, 'beheerder_aangemaakt', 'admin_users', $id, 'Installatie');
            }
            $db->commit();
            unset($_SESSION['setup']);
            session_regenerate_id(true);
            admin_page('Installatie klaar', '<div class="card"><p class="ok"><b>De database staat klaar en je beheeraccount is aangemaakt.</b></p><p>Deze installatiepagina werkt vanaf nu niet meer.</p><p><a href="/beheer/">Naar inloggen</a></p></div>', false);
            exit;
        }
    }
}

$err = $msg ? '<div class="card err">' . e($msg) . '</div>' : '';
if (!$step) {
    admin_page('Installatie', $err . '<div class="card"><p>Dit maakt de tabellen aan en je beheeraccount. Daarna is deze pagina uitgeschakeld.</p><form method="post">' . csrf_field()
        . '<input type="hidden" name="do" value="start"><label for="t">Installatiesleutel uit het configuratiebestand</label><input id="t" name="token" type="password" autocomplete="off" required>'
        . '<label for="m">Jouw e-mailadres</label><input id="m" name="email" type="email" autocomplete="username" required>'
        . '<label for="w">Nieuw wachtwoord (minstens 12 tekens)</label><input id="w" name="wachtwoord" type="password" autocomplete="new-password" minlength="12" required>'
        . '<button>Database aanmaken</button></form></div>', false);
} else {
    $uri = 'otpauth://totp/Taartlab%20beheer:' . rawurlencode($step['email']) . '?secret=' . $step['secret'] . '&issuer=Taartlab';
    admin_page('Tweede factor instellen', $err . '<div class="card"><p class="ok">De tabellen zijn aangemaakt.</p>'
        . '<p>Open een authenticator-app (bijvoorbeeld Google Authenticator, Microsoft Authenticator of de wachtwoordapp van je iPhone) en voeg een account toe met deze sleutel:</p>'
        . '<p class="code">' . e(trim(chunk_split($step['secret'], 4, ' '))) . '</p>'
        . '<p><a href="' . e($uri) . '">Of tik hier om hem direct in je app te zetten</a> (werkt op de telefoon met de app).</p>'
        . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="bevestig"><label for="c">Code van 6 cijfers uit de app</label>'
        . '<input id="c" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" required><button>Bevestigen</button></form><p><a href="/beheer/setup.php?opnieuw=1">Opnieuw beginnen met een nieuwe sleutel</a></p></div>', false);
}
