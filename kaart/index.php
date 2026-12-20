<?php
// De stempelkaart voor klanten. Inloggen gaat met een link in de mail, zonder wachtwoord.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/loyalty.php';
require __DIR__ . '/../app/klant.php';
tl_headers();
tl_session('tl_kaart_s');

function page(string $body): void {
    echo '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<meta name="robots" content="noindex"><meta name="theme-color" content="#7A2333"><meta name="apple-mobile-web-app-title" content="Taartlab"><meta name="apple-mobile-web-app-capable" content="yes">'
        . '<title>Mijn stempelkaart · Taartlab</title><style>'
        . ':root{--wine:#7A2333;--cream:#FBF2E2;--ink:#2B1B14;--gold:#EBCB8C;--line:#E2D6C2}*{box-sizing:border-box}'
        . 'body{margin:0;font:16px/1.55 -apple-system,system-ui,Segoe UI,sans-serif;background:var(--cream);color:var(--ink)}'
        . 'header{padding:20px 22px 0;max-width:520px;margin:0 auto;font:700 22px Georgia,serif}header span{color:var(--wine)}'
        . 'main{max-width:520px;margin:0 auto;padding:16px 18px 48px}h1{font:700 28px/1.2 Georgia,serif;margin:8px 0 16px}h2{font:700 19px Georgia,serif;color:var(--wine);margin:28px 0 8px}'
        . '.card{background:var(--wine);color:#fff;border-radius:18px;padding:22px;box-shadow:0 10px 30px #7a233333;margin-bottom:18px}.card small{color:#f3dcc0}'
        . '.stamps{display:flex;gap:10px;margin:16px 0 10px}.stamp{flex:1;aspect-ratio:1;border-radius:50%;border:2px dashed #ffffff80;display:grid;place-items:center;font-size:22px}'
        . '.stamp.on{background:var(--gold);border:2px solid var(--gold);color:var(--wine)}.stamp.wait{border:2px solid var(--gold);color:var(--gold);font-size:15px}'
        . '.box{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px 18px;margin:0 0 12px}'
        . '.reward{border-left:5px solid var(--gold)}label{display:block;font-weight:600;margin:0 0 6px}'
        . 'input{width:100%;padding:12px;font:inherit;border:1px solid #cdb89c;border-radius:10px;background:#fff}'
        . 'button{margin-top:12px;width:100%;padding:13px;font:inherit;font-weight:700;border:0;border-radius:10px;background:var(--wine);color:#fff}'
        . '.link{background:none;color:var(--wine);text-decoration:underline;padding:0;width:auto;font-weight:400;margin:0}'
        . 'table{width:100%;border-collapse:collapse;font-size:15px}td{padding:7px 0;border-bottom:1px solid var(--line)}td:last-child{text-align:right;color:#5A483F}'
        . 'p.muted,.muted{color:#5A483F;font-size:14px}a{color:var(--wine)}'
        . '</style></head><body><header><span>&bull;</span> Taartlab</header><main>' . $body . '</main></body></html>';
    exit;
}

if (!tl_config()) page('<h1>Stempelkaart</h1><p>De stempelkaart is nog niet beschikbaar.</p>');

$msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'aanvragen') {
        tl_card_request_link((string) ($_POST['email'] ?? ''));
        page('<h1>Kijk in je mail</h1><div class="box"><p style="margin:0">Als dit adres bij Taartlab bekend is, krijg je binnen een paar minuten een mail met een link naar je stempelkaart. De link werkt ' . TL_LINK_MINUTES . ' minuten.</p></div>'
            . '<p class="muted">Niets ontvangen? Kijk ook bij ongewenste mail, of gebruik het adres waarmee je bestelde. Lukt het niet, mail dan naar <a href="mailto:info@taartlab.nl">info@taartlab.nl</a>.</p>');
    }
    if ($do === 'openen') {
        if (tl_card_use_link((string) ($_POST['t'] ?? ''))) { session_regenerate_id(true); header('Location: /kaart/'); exit; }
        $msg = 'Deze link is verlopen of al gebruikt. Vraag hieronder een nieuwe aan.';
    }
    if ($do === 'uitloggen') { tl_card_logout(); header('Location: /kaart/'); exit; }
}

// Uit de mail: eerst een knop, zodat een virusscanner die de link opent hem niet opgebruikt
$t = (string) ($_GET['t'] ?? '');
if ($t !== '' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    page('<h1>Je stempelkaart</h1><div class="box"><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="openen"><input type="hidden" name="t" value="' . e($t) . '">'
        . '<p style="margin:0">Tik op de knop om je kaart op dit apparaat te openen.</p><button>Open mijn stempelkaart</button></form></div>');
}

$c = tl_card_customer();
if (!$c) {
    page('<h1>Je stempelkaart</h1>' . ($msg ? '<div class="box" style="border-color:#f3b4b4;background:#fde8e8">' . e($msg) . '</div>' : '')
        . '<p>Bij elke betaalde bestelling krijg je een stempel. Bij ' . tl_stamps_per_reward() . ' stempels krijg je een gratis taartpunt.</p>'
        . '<div class="box"><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="aanvragen"><label for="m">Het e-mailadres waarmee je bestelde</label>'
        . '<input id="m" name="email" type="email" autocomplete="email" required><button>Stuur me een link</button></form></div>'
        . '<p class="muted">Geen wachtwoord nodig: je krijgt een link in je mail.</p>');
}

tl_expire_rewards();
$db = tl_db();
$n = tl_stamps_per_reward();
$open = min(tl_open_stamps((int) $c['id']), $n);
$held = min(tl_held_stamps((int) $c['id']), $n - $open);
$s = $db->prepare("SELECT description, reason, expires_at FROM rewards WHERE customer_id = ? AND status = 'beschikbaar' ORDER BY expires_at IS NULL, expires_at");
$s->execute([$c['id']]); $rewards = $s->fetchAll();
$s = $db->prepare("SELECT order_no, product, quantity, status, delivery_date, created_at FROM orders WHERE customer_id = ? AND status <> 'geannuleerd' ORDER BY created_at DESC LIMIT 8");
$s->execute([$c['id']]); $orders = $s->fetchAll();

$first = explode(' ', trim($c['name']))[0];
$stamps = '';
for ($i = 1; $i <= $n; $i++) $stamps .= $i <= $open ? '<div class="stamp on">●</div>' : ($i <= $open + $held ? '<div class="stamp wait">…</div>' : '<div class="stamp"></div>');
$wait = '';
if ($c['panel'] && !$c['review_at']) {
    $proef = '/proef/' . ($c['customer_code'] ? '?p=' . rawurlencode($c['customer_code']) : '');
    $wait = '<div class="box reward"><b>' . ($held ? ($held === 1 ? 'Je stempel wacht' : "Je {$held} stempels wachten") . ' op je cijfer' : 'Geef je cijfer') . '</b><br>'
        . '<span class="muted">Jij zit in het proefpanel. Geef eerst je cijfer voor de appeltaart, dan ' . ($held ? 'telt je stempel mee en ' : '') . 'krijg je een gratis taartpunt als bedankje.</span>'
        . '<p style="margin:10px 0 0"><a href="' . e($proef) . '">Geef je cijfer</a></p></div>';
}
$left = $n - $open;

$rw = '';
foreach ($rewards as $r) {
    $rw .= '<div class="box reward"><b>' . e($r['description']) . '</b><br><span class="muted">' . e($r['reason'])
        . ($r['expires_at'] ? ' · geldig tot ' . e(tl_local($r['expires_at'], false)) : '') . '</span></div>';
}
$or = '';
foreach ($orders as $o) {
    $or .= '<tr><td>' . e($o['quantity'] . '× ' . strtolower(TL_PRODUCTS[$o['product']] ?? $o['product'])) . '<br><span class="muted">' . e(tl_local($o['delivery_date'] ?: $o['created_at'], false)) . '</span></td>'
        . '<td>' . ($o['status'] === 'betaald' ? 'Betaald' : 'Wacht op betaling') . '</td></tr>';
}

page('<h1>Hoi ' . e($first) . '</h1>'
    . '<div class="card"><b>Stempelkaart</b><div class="stamps" aria-label="' . $open . ' van ' . $n . ' stempels">' . $stamps . '</div>'
    . '<small>' . ($held && !$open ? 'Je stempel telt mee zodra je je cijfer hebt gegeven.' : '') . ($held && !$open ? '' : ($left === $n ? 'Bij je eerste betaalde bestelling krijg je je eerste stempel.' : ($left === 0 ? 'Vol!' : "Nog {$left} " . ($left === 1 ? 'bestelling' : 'bestellingen') . ' tot een gratis taartpunt.'))) . '</small></div>'
    . $wait
    . ($rw ? '<h2>Klaar voor jou</h2>' . $rw . '<p class="muted">Zeg het bij je volgende bestelling, dan krijg je hem erbij.</p>' : '')
    . '<h2>Je bestellingen</h2>' . ($or ? '<div class="box"><table>' . $or . '</table></div>' : '<p class="muted">Nog geen bestellingen.</p>')
    . '<p><a href="/bestellen.html">Bestel een taart</a></p>'
    . '<h2>Altijd bij de hand</h2><p class="muted">Zet deze pagina op je beginscherm. Op een iPhone: tik op de deelknop en kies <i>Zet op beginscherm</i>. Op Android: menu en dan <i>Toevoegen aan startscherm</i>.</p>'
    . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="uitloggen"><button class="link">Uitloggen op dit apparaat</button></form>');
