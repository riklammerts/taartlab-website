<?php
// Eenmalige import van bestaande klanten met hun bestelling. Eerst controleren, dan pas bevestigen.
// De klantgegevens staan niet in de code: de eigenaar plakt ze hier zelf in.
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/../app/beheer.php';
require __DIR__ . '/../app/loyalty.php';
admin_start();
$admin = admin_require();
$db = tl_db();
$self = '/beheer/import.php';

// Eén regel: naam; hele/halve; aantal; normaal/familie/promo; bedrag taart; bezorging; betaald/open
function parse_rows(string $text, PDO $db): array {
    $rows = []; $seen = [];
    foreach (preg_split('/\r?\n/', trim($text)) as $i => $line) {
        if (trim($line) === '' || str_starts_with(trim($line), '#')) continue;
        $f = array_map('trim', preg_split('/[;\t]/', $line));
        $r = ['regel' => $i + 1, 'naam' => $f[0] ?? '', 'fout' => '', 'let_op' => ''];
        $r['product'] = strtolower($f[1] ?? '');
        $r['aantal'] = (int) ($f[2] ?? 0);
        $r['prijs'] = strtolower($f[3] ?? '');
        $r['bedrag'] = tl_cents($f[4] ?? '');
        $r['bezorging'] = tl_cents($f[5] ?? '0');
        $r['status'] = strtolower($f[6] ?? '');
        $r['panel'] = in_array(strtolower($f[7] ?? ''), ['panel', 'ja', 'proefpanel'], true);
        if ($r['naam'] === '' || mb_strlen($r['naam']) > 120) $r['fout'] = 'Naam ontbreekt';
        elseif (!isset(TL_PRODUCTS[$r['product']])) $r['fout'] = 'Product moet hele of halve zijn';
        elseif ($r['aantal'] < 1 || $r['aantal'] > 50) $r['fout'] = 'Aantal klopt niet';
        elseif (!isset(TL_PRICE_TYPES[$r['prijs']])) $r['fout'] = 'Prijs moet normaal, familie of promo zijn';
        elseif ($r['bedrag'] === null || $r['bezorging'] === null) $r['fout'] = 'Bedrag klopt niet';
        elseif (!in_array($r['status'], ['betaald', 'open'], true)) $r['fout'] = 'Status moet betaald of open zijn';
        $key = mb_strtolower($r['naam']);
        if (!$r['fout'] && isset($seen[$key])) $r['fout'] = 'Staat dubbel in de lijst';
        $seen[$key] = true;
        if (!$r['fout']) {
            $s = $db->prepare('SELECT COUNT(*) FROM customers WHERE LOWER(name) = ? AND deleted_at IS NULL'); $s->execute([$key]);
            if ($s->fetchColumn()) $r['fout'] = 'Bestaat al, wordt overgeslagen';
        }
        if (!$r['fout']) {
            if ($r['prijs'] === 'promo') $r['let_op'] = 'Promo: geen stempel';
            elseif ($r['panel']) $r['let_op'] = 'Proefpanel: stempel telt na het cijfer';
            elseif ($r['status'] === 'betaald') $r['let_op'] = 'Krijgt meteen 1 stempel';
            else $r['let_op'] = 'Stempel volgt als jij op Betaald tikt';
        }
        $rows[] = $r;
    }
    return $rows;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'controleren') {
        $_SESSION['import'] = ['text' => mb_substr((string) ($_POST['lijst'] ?? ''), 0, 20000)];
        header('Location: ' . $self . '?stap=controle'); exit;
    }
    if ($do === 'importeren' && !empty($_SESSION['import']['text'])) {
        if (!hash_equals(hash('sha256', $_SESSION['import']['text']), (string) ($_POST['controle'] ?? ''))) admin_back('De lijst is veranderd. Controleer hem opnieuw.', $self);
        $done = 0; $skipped = 0;
        foreach (parse_rows($_SESSION['import']['text'], $db) as $r) {
            if ($r['fout']) { $skipped++; continue; }
            $db->beginTransaction();
            try {
                $cid = tl_customer_create($admin, $r['naam'], null, null, null, 'Pilot december 2026');
                if ($r['panel']) $db->prepare('UPDATE customers SET panel = 1 WHERE id = ?')->execute([$cid]);
                $oid = tl_order_create($admin, ['customer_id' => $cid, 'delivery_date' => '', 'product' => $r['product'], 'quantity' => $r['aantal'],
                    'amount_cents' => $r['bedrag'], 'delivery_cents' => $r['bezorging'], 'price_type' => $r['prijs'], 'source' => 'import',
                    'customer_name' => $r['naam'], 'customer_email' => null]);
                $db->commit();
            } catch (Throwable $t) { $db->rollBack(); throw $t; }
            // Betaald volgens de eigen administratie van de eigenaar; de manier is onbekend
            if ($r['status'] === 'betaald') tl_order_paid($admin, $oid, 'overig');
            $done++;
        }
        tl_audit($admin, 'import', 'customers', null, "$done klanten, $skipped overgeslagen");
        unset($_SESSION['import']);
        admin_back("Klaar: $done klanten met hun bestelling toegevoegd" . ($skipped ? ", $skipped regel(s) overgeslagen" : '') . '.', '/beheer/klanten.php');
    }
    admin_back('Dat lukte niet.', $self);
}

$text = (string) ($_SESSION['import']['text'] ?? '');
if (($_GET['stap'] ?? '') === 'controle' && $text !== '') {
    $rows = parse_rows($text, $db);
    $ok = 0; $t = '';
    foreach ($rows as $r) {
        if (!$r['fout']) $ok++;
        $t .= '<tr><td><b>' . e($r['naam']) . '</b><br><small>' . e($r['aantal'] . '× ' . (TL_PRODUCTS[$r['product']] ?? $r['product']) . ' · ' . (TL_PRICE_TYPES[$r['prijs']] ?? $r['prijs'])) . '</small></td>'
            . '<td>' . ($r['bedrag'] !== null && $r['bezorging'] !== null ? tl_euro($r['bedrag'] + $r['bezorging']) : '') . '<br><small>' . e($r['status']) . '</small></td>'
            . '<td>' . ($r['fout'] ? '<span class="tag t-geannuleerd">' . e($r['fout']) . '</span>' : '<small>' . e($r['let_op']) . '</small>') . '</td></tr>';
    }
    admin_page('Import controleren', admin_flash() . '<div class="card"><table>' . $t . '</table></div>'
        . '<p>' . $ok . ' klanten worden toegevoegd, elk met hun bestelling.</p>'
        . ($ok ? '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="importeren"><input type="hidden" name="controle" value="' . hash('sha256', $text) . '"><button>Importeren</button></form>' : '')
        . '<p><a href="' . $self . '">Lijst aanpassen</a></p>');
    exit;
}

admin_page('Klanten importeren', admin_flash()
    . '<div class="card"><p>Plak één klant per regel, met puntkomma\'s ertussen:</p>'
    . '<p class="code" style="font-size:14px;letter-spacing:0">naam; hele/halve; aantal; normaal/familie/promo; bedrag taart; bezorging; betaald/open; panel</p>'
    . '<p><small>Voorbeeld: <code>Jan Jansen; hele; 1; normaal; 36,50; 3,50; open; panel</code><br>Zet <i>panel</i> aan het eind bij proefpanelleden: hun stempel telt pas als ze hun cijfer hebben gegeven. Anders laat je het weg.<br>Bedragen inclusief btw. Je ziet eerst een controle, er wordt nog niets opgeslagen.</small></p>'
    . '<form method="post">' . csrf_field() . '<input type="hidden" name="do" value="controleren"><textarea name="lijst" rows="12" style="font:14px ui-monospace,monospace" required>' . e($text) . '</textarea><button>Controleren</button></form></div>');
