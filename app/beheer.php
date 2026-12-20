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

function admin_page(string $title, string $body, bool $nav = true): void {
    echo '<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . e($title) . ' · Taartlab beheer</title><style>'
        . ':root{--wine:#7a2333;--cream:#fcf1e0;--ink:#2a1a14;--line:#e7d6bf}'
        . '*{box-sizing:border-box}body{margin:0;font:16px/1.5 system-ui,-apple-system,Segoe UI,sans-serif;background:var(--cream);color:var(--ink)}'
        . 'header{background:var(--wine);color:#fff;padding:14px 20px;display:flex;justify-content:space-between;align-items:center;gap:12px}'
        . 'header b{font-size:18px}header form{margin:0}main{max-width:760px;margin:0 auto;padding:24px 20px 60px}'
        . 'h1{font-size:24px;margin:0 0 16px}h2{font-size:18px;margin:28px 0 8px}'
        . '.card{background:#fff;border:1px solid var(--line);border-radius:12px;padding:18px;margin:0 0 16px}'
        . 'label{display:block;font-weight:600;margin:12px 0 4px}input{width:100%;padding:10px 12px;font:inherit;border:1px solid #cdb89c;border-radius:8px;background:#fff}'
        . 'button{margin-top:16px;padding:10px 18px;font:inherit;font-weight:600;border:0;border-radius:8px;background:var(--wine);color:#fff;cursor:pointer}'
        . 'header button{margin:0;background:transparent;border:1px solid #fff6;padding:6px 12px}'
        . '.ok{color:#256b3a}.warn{color:#9a5b00}.err{background:#fde8e8;border-color:#f3b4b4}.code{font:600 20px ui-monospace,monospace;letter-spacing:2px;word-break:break-all}'
        . 'table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:6px 4px;border-bottom:1px solid var(--line)}small{color:#6b5a4c}'
        . '</style></head><body><header><b>Taartlab beheer</b>';
    if ($nav && admin_id()) echo '<form method="post" action="/beheer/">' . csrf_field() . '<input type="hidden" name="do" value="uitloggen"><button>Uitloggen</button></form>';
    echo '</header><main><h1>' . e($title) . '</h1>' . $body . '</main></body></html>';
}
