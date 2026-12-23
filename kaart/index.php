<?php
// De stempelkaart voor klanten. Inloggen gaat met een link in de mail, zonder wachtwoord.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/loyalty.php';
require __DIR__ . '/../app/klant.php';
tl_headers();
tl_session('tl_kaart_s');

function page(string $body): void {
    echo '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
        . '<meta name="robots" content="noindex"><meta name="theme-color" content="#7A2333"><meta name="apple-mobile-web-app-title" content="Taartlab"><link rel="apple-touch-icon" href="/kaart/icoon.png"><link rel="icon" href="/kaart/icoon.png"><meta name="apple-mobile-web-app-capable" content="yes">'
        . '<title>Mijn stempelkaart · Taartlab</title><style>'
        . ':root{--wine:#7A2333;--wine-dark:#5C1A26;--cream:#FBF2E2;--ink:#2B1B14;--brown:#4A2E22;--gold:#EBCB8C;--gold-soft:#FFF3DA;--line:#E7D6BF}*{box-sizing:border-box}'
        . 'body{margin:0;font:16px/1.55 -apple-system,system-ui,Segoe UI,sans-serif;background:var(--cream);color:var(--ink)}'
        . 'header{background:var(--ink);color:var(--cream);padding:calc(14px + env(safe-area-inset-top)) 22px 14px;font:700 21px Georgia,serif}header .in{max-width:520px;margin:0 auto}header span{color:var(--gold)}'
        . 'main{max-width:520px;margin:0 auto;padding:22px 18px 48px}h1{font:700 30px/1.2 Georgia,serif;margin:0 0 18px;color:var(--ink)}h1 .name{color:var(--wine)}'
        . 'h2{font:700 19px Georgia,serif;color:var(--brown);margin:30px 0 10px}b.hl,strong.hl{color:var(--wine)}'
        . '.card{background:linear-gradient(135deg,var(--wine),var(--wine-dark));color:#fff;border-radius:18px;padding:22px;box-shadow:0 10px 30px #7a233333;margin-bottom:18px}.card small{color:#f3dcc0}.card .t{color:var(--gold);font-weight:700;letter-spacing:.5px;text-transform:uppercase;font-size:13px}'
        . '.stamps{display:flex;gap:10px;margin:14px 0 10px}.stamp{flex:1;aspect-ratio:1;border-radius:50%;border:2px dashed #ffffff80;display:grid;place-items:center;font-size:22px}'
        . '.stamp.on{background:var(--gold);border:2px solid var(--gold);color:var(--wine)}'
        . '.box{background:#fff;border:1px solid var(--line);border-radius:14px;padding:16px 18px;margin:0 0 12px}'
        . '.reward{background:var(--gold-soft);border:1px solid var(--gold);border-left:6px solid var(--wine)}.reward b{color:var(--wine)}label{display:block;font-weight:600;margin:0 0 6px}'
        . 'input{width:100%;padding:12px;font:inherit;border:1px solid #cdb89c;border-radius:10px;background:#fff}'
        . 'button,.btn{display:block;text-align:center;text-decoration:none;margin-top:12px;width:100%;padding:13px;font:inherit;font-weight:700;border:0;border-radius:999px;background:var(--wine);color:#fff}'
        . '.link{background:none;color:var(--wine);text-decoration:underline;padding:0;width:auto;font-weight:400;margin:0;display:inline}'
        . 'table{width:100%;border-collapse:collapse;font-size:15px}td{padding:8px 0;border-bottom:1px solid var(--line)}td:last-child{text-align:right}'
        . '.tag{display:inline-block;padding:2px 10px;border-radius:99px;font-size:13px;font-weight:600}.tag.ok{background:#E3F1E5;color:#25603A}.tag.wait{background:var(--gold-soft);color:#8A5A00;border:1px solid var(--gold)}'
        . '.howto ol{margin:8px 0 0;padding-left:22px}.howto li{margin:0 0 8px}.howto .key{display:inline-block;min-width:26px;text-align:center;padding:0 6px;border:1px solid var(--line);border-radius:7px;background:var(--cream);color:var(--brown);font-weight:700}'
        . 'p.muted,.muted{color:#5A483F;font-size:14px}a{color:var(--wine)}.upd{display:flex;justify-content:space-between;color:#8a776b;font-size:13px;margin-top:26px}'
        . '</style></head><body><header><div class="in"><span>&bull;</span> Taartlab</div></header><main>' . $body . '</main><script src="/kaart/kaart.js" defer></script></body></html>';
    exit;
}

if (!tl_config()) page('<h1>Stempelkaart</h1><p>De stempelkaart is nog niet beschikbaar.</p>');
try { $pending = tl_pending(); } catch (Throwable $e) { $pending = true; error_log('Taartlab kaart: ' . $e->getMessage()); }
if ($pending) page('<h1>Even geduld</h1><div class="box">De stempelkaart wordt bijgewerkt. Probeer het over een paar minuten opnieuw.</div>');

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
        . '<p>Bij elke betaalde bestelling krijg je een <strong class="hl">stempel</strong>. Bij <strong class="hl">' . tl_stamps_per_reward() . ' stempels</strong> krijg je een gratis taartpunt.</p>'
        . '<div class="box"><form method="post">' . csrf_field() . '<input type="hidden" name="do" value="aanvragen"><label for="m">Het e-mailadres waarmee je bestelde</label>'
        . '<input id="m" name="email" type="email" autocomplete="email" required><button>Stuur me een link</button></form></div>'
        . '<p class="muted">Geen wachtwoord nodig: je krijgt een link in je mail.</p>');
}

tl_expire_rewards();
$db = tl_db();
$n = tl_stamps_per_reward();
$open = min(tl_open_stamps((int) $c['id']), $n);
$s = $db->prepare("SELECT r.description, r.reason, r.expires_at, o.delivery_date, o.created_at AS ordered_at FROM rewards r LEFT JOIN orders o ON o.id = r.reserved_order_id WHERE r.customer_id = ? AND r.status = 'beschikbaar' ORDER BY r.expires_at IS NULL, r.expires_at");
$s->execute([$c['id']]); $rewards = $s->fetchAll();
$s = $db->prepare("SELECT order_no, product, quantity, status, delivery_date, created_at FROM orders WHERE customer_id = ? AND status <> 'geannuleerd' ORDER BY created_at DESC LIMIT 8");
$s->execute([$c['id']]); $orders = $s->fetchAll();

$first = explode(' ', trim($c['name']))[0];
$stamps = '';
for ($i = 1; $i <= $n; $i++) $stamps .= $i <= $open ? '<div class="stamp on">●</div>' : '<div class="stamp"></div>';
$wait = '';
if ($c['panel'] && !$c['review_at']) {
    $proef = '/proef/' . ($c['customer_code'] ? '?p=' . rawurlencode($c['customer_code']) : '');
    $wait = '<div class="box reward"><b>Er wacht een gratis taartpunt op je</b><br>'
        . 'Jij zit in het <strong class="hl">proefpanel</strong>. Geef je <strong class="hl">cijfer</strong> voor de appeltaart, dan krijg je de taartpunt bij je volgende bestelling.'
        . '<a class="btn" href="' . e($proef) . '">Geef je cijfer</a></div>';
}
$left = $n - $open;

$rw = '';
foreach ($rewards as $r) {
    $when = $r['ordered_at'] ? 'Gaat mee met je bestelling' . ($r['delivery_date'] ? ' van ' . e(tl_date_nl($r['delivery_date'])) : '') . '.'
        : 'Krijg je automatisch bij je volgende bestelling.';
    $rw .= '<div class="box reward"><b>' . e($r['description']) . '</b><br>' . $when . '<br><span class="muted">' . e($r['reason'])
        . ($r['expires_at'] && !$r['ordered_at'] ? ' · geldig tot ' . e(tl_date_nl($r['expires_at'])) : '') . '</span></div>';
}
$or = '';
$paidAny = false;
foreach ($orders as $o) {
    if ($o['status'] === 'betaald') $paidAny = true;
    $or .= '<tr><td>' . e($o['quantity'] . '× ' . strtolower(TL_PRODUCTS[$o['product']] ?? $o['product'])) . '<br><span class="muted">' . e(tl_date_nl($o['delivery_date'] ?: $o['created_at'])) . '</span></td>'
        . '<td>' . ($o['status'] === 'betaald' ? '<span class="tag ok">Betaald</span>' : '<span class="tag wait">Wacht op betaling</span>') . '</td></tr>';
}

page('<h1>Hoi <span class="name">' . e($first) . '</span></h1>'
    . '<div class="card"><span class="t">Stempelkaart</span><div class="stamps" aria-label="' . $open . ' van ' . $n . ' stempels">' . $stamps . '</div>'
    . '<small>' . ($left === $n ? 'Bij je eerste betaalde bestelling krijg je je eerste stempel.' : ($left === 0 ? 'Vol!' : "Nog {$left} " . ($left === 1 ? 'bestelling' : 'bestellingen') . ' tot een gratis taartpunt.')) . '</small></div>'
    . $wait
    . ($rw ? '<h2>Klaar voor jou</h2>' . $rw : '')
    . '<h2>Je bestellingen</h2>' . ($or ? '<div class="box"><table>' . $or . '</table></div>' : '<p class="muted">Nog geen bestellingen.</p>')
    . '<a class="btn" href="/bestellen.html">Bestel een taart</a>'
    . ($paidAny ? '<h2>Lekker geweest?</h2><div class="box"><p style="margin:0 0 12px">Laat het anderen weten met een review op Google. Dat helpt Taartlab enorm om gevonden te worden.</p>'
        . '<a class="btn" href="/review/" target="_blank" rel="noopener" style="margin:0">Schrijf een Google-review</a></div>' : '')
    . '<h2>Zet je kaart op je beginscherm</h2>'
    . '<div class="box howto" data-os="ios"><b>iPhone</b><ol>'
    . '<li>Open deze pagina in <strong class="hl">Safari</strong>. Zit je in je mailapp, tik dan eerst op het kompas of op <i>Open in Safari</i>.</li>'
    . '<li>Tik onderin op de <strong class="hl">drie puntjes</strong> <span class="key">•••</span> naast het adres. Zie je meteen het deelicoon <span class="key"><svg width="15" height="17" viewBox="0 0 15 17" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px"><path d="M7.5 1v10M4 4.5 7.5 1 11 4.5"/><path d="M5 7H2.5v9h10V7H10"/></svg></span>, dan sla je deze stap over.</li>'
    . '<li>Tik op <strong class="hl">Deel</strong> <span class="key"><svg width="15" height="17" viewBox="0 0 15 17" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-2px"><path d="M7.5 1v10M4 4.5 7.5 1 11 4.5"/><path d="M5 7H2.5v9h10V7H10"/></svg></span>.</li>'
    . '<li>Scrol een stukje omlaag en tik op <strong class="hl">Zet op beginscherm</strong> <span class="key">&#xFF0B;</span>. Staat het er niet? Tik dan eerst op <i>Meer</i>.</li>'
    . '<li>Tik rechtsboven op <strong class="hl">Voeg toe</strong>. Je kaart staat nu als icoon tussen je apps.</li></ol></div>'
    . '<div class="box howto" data-os="android"><b>Android</b><ol>'
    . '<li>Open deze pagina in <strong class="hl">Chrome</strong>.</li>'
    . '<li>Tik rechtsboven op de <strong class="hl">drie puntjes</strong> <span class="key">&#x22EE;</span>.</li>'
    . '<li>Tik op <strong class="hl">Toevoegen aan startscherm</strong> of <strong class="hl">App installeren</strong>.</li>'
    . '<li>Tik op <strong class="hl">Toevoegen</strong>. Je kaart staat nu tussen je apps.</li></ol></div>'
    . '<p class="muted" id="howto-other" hidden><a href="#" id="howto-all">Andere telefoon? Toon beide uitleggen</a></p>'
    . '<div class="upd"><span>Bijgewerkt om ' . e((new DateTime('now', new DateTimeZone('Europe/Amsterdam')))->format('H:i')) . ' · <a href="/kaart/">Vernieuwen</a></span>'
    . '<form method="post" style="margin:0">' . csrf_field() . '<input type="hidden" name="do" value="uitloggen"><button class="link">Uitloggen</button></form></div>');
