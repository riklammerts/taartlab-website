<?php
// Gedeelde onderdelen van de beheeromgeving: sessie, login-check en opmaak.
defined('TAARTLAB') || exit;

const TL_ADMIN_IDLE = 1800; // na 30 minuten zonder activiteit opnieuw inloggen

function admin_start(): void {
    tl_headers();
    tl_session('tl_beheer');
}

function admin_id(): ?int {
    $id = $_SESSION['admin_id'] ?? null;
    if (!$id) return null;
    if (time() - ($_SESSION['admin_seen'] ?? 0) > TL_ADMIN_IDLE) { $_SESSION = []; session_regenerate_id(true); return null; }
    $_SESSION['admin_seen'] = time();
    return (int) $id;
}

// Geeft de ingelogde beheerder, of stuurt naar de inlogpagina
function admin_require(): int {
    $id = admin_id();
    if (!$id) { header('Location: /beheer/'); exit; }
    // Nieuwe code maar de database nog niet bijgewerkt: eerst naar het overzicht om de migraties uit te voeren
    if (tl_pending()) { admin_flash('De database moet eerst bijgewerkt worden. Tik op Migraties uitvoeren.'); header('Location: /beheer/'); exit; }
    return $id;
}

function admin_flash(?string $msg = null): string {
    if ($msg !== null) { $_SESSION['flash'] = $msg; return ''; }
    $m = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
    return $m === '' ? '' : '<div class="card note">' . e($m) . '</div>';
}

// Na een POST altijd doorsturen, zodat verversen niets dubbel doet
function admin_back(string $msg, string $to): void { admin_flash($msg); header('Location: ' . $to); exit; }

function admin_page(string $title, string $body, bool $nav = true): void {
    echo '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . e($title) . ' · Taartlab beheer</title><style>'
        . ':root{--wine:#7a2333;--cream:#fcf1e0;--ink:#2a1a14;--line:#e7d6bf}'
        . '*{box-sizing:border-box}body{margin:0;font:16px/1.5 system-ui,-apple-system,Segoe UI,sans-serif;background:var(--cream);color:var(--ink)}'
        . 'header{background:var(--wine);color:#fff;padding:14px 20px;display:flex;justify-content:space-between;align-items:center;gap:12px}'
        . 'header b{font-size:18px}header form{margin:0}main{max-width:760px;margin:0 auto;padding:24px 20px 60px}'
        . 'h1{font-size:24px;margin:0 0 16px}h2{font-size:18px;margin:28px 0 8px}'
        . '.card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:18px;margin:0 0 16px}'
        . 'label{display:block;font-weight:600;margin:12px 0 4px}input,select,textarea{width:100%;padding:10px 12px;font:inherit;border:1px solid #cdb89c;border-radius:8px;background:#fff}'
        . 'button{margin-top:16px;padding:10px 18px;font:inherit;font-weight:600;border:0;border-radius:8px;background:var(--wine);color:#fff;cursor:pointer}'
        . 'header button{margin:0;background:transparent;border:1px solid #fff6;padding:6px 12px}'
        . '.ok{color:#256b3a}.warn{color:#9a5b00}.err{background:#fde8e8;border-color:#f3b4b4}.code{font:600 20px ui-monospace,monospace;letter-spacing:2px;word-break:break-all}'
        . 'nav{background:#5e1a27;padding:0 14px;display:flex;gap:4px;overflow-x:auto}nav a{color:#fff;text-decoration:none;padding:10px 10px;white-space:nowrap}nav a.on{border-bottom:3px solid #f3c98b}'
        . '.note{background:#eef6ee;border-color:#b9dcbf}.row{display:flex;gap:10px;flex-wrap:wrap;align-items:end}.row>*{flex:1 1 140px}.inline{display:inline}.inline button{margin:4px 4px 0 0;padding:6px 12px;font-size:14px}'
        . '.alt{background:#fff;color:var(--wine);border:1px solid var(--wine)}.gevaar{background:#9b1c1c}.totaal{font-weight:600;margin:6px 0 0}.tag{display:inline-block;padding:1px 8px;border-radius:99px;font-size:13px;background:#eee}.t-betaald,.t-beschikbaar{background:#dff0e2}.t-aangemaakt{background:#fff1d6}.t-geannuleerd,.t-vervallen,.t-ingetrokken{background:#f1e1e1}.t-verzilverd{background:#e3e7f5}'
        . '.dots{font-size:26px;letter-spacing:4px;color:var(--wine)}details summary{cursor:pointer;font-weight:600;color:var(--wine)}a{color:var(--wine)}'
        . '@media (max-width:640px){table.stack td{display:block;border:0;padding:3px 0}table.stack tr{display:block;border-bottom:1px solid var(--line);padding:10px 0}table.stack td:last-child{padding-bottom:6px}}.pay{background:#fff7e6;border:1px solid #ebcb8c;border-radius:8px;padding:6px 8px;margin:6px 0}.pay code{font-size:13px;word-break:break-word}.pay .copy{margin:4px 0 0;padding:4px 10px;font-size:13px;background:#2a1a14}'
        . 'table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:6px 4px;border-bottom:1px solid var(--line)}small{color:#6b5a4c}'
        . '</style></head><body><header><b>Taartlab beheer</b>';
    if ($nav && admin_id()) echo '<form method="post" action="/beheer/">' . csrf_field() . '<input type="hidden" name="do" value="uitloggen"><button>Uitloggen</button></form>';
    echo '</header>';
    if ($nav && admin_id()) {
        $here = basename($_SERVER['SCRIPT_NAME'] ?? '');
        echo '<nav>';
        foreach (['index.php' => 'Overzicht', 'klanten.php' => 'Klanten', 'bestellingen.php' => 'Bestellingen', 'proefpanel.php' => 'Proefpanel'] as $f => $l)
            echo '<a href="/beheer/' . ($f === 'index.php' ? '' : $f) . '"' . ($here === $f || ($here === 'klant.php' && $f === 'klanten.php') ? ' class="on"' : '') . '>' . $l . '</a>';
        echo '</nav>';
    }
    echo '<main><h1>' . e($title) . '</h1>' . $body . '</main><script src="/beheer/beheer.js" defer></script></body></html>';
}
