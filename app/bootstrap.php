<?php
// Gedeelde basis voor alle loyaliteitsscripts. Wordt alleen ingeladen, nooit rechtstreeks geopend (zie app/.htaccess).
declare(strict_types=1);
define('TAARTLAB', true);

// ---------- Configuratie: altijd buiten de webmap ----------
// Webmap = de map boven app/. Thuismap = de map daarboven. Geheimen staan in thuismap/taartlab-private/.
// Welk bestand: test.taartlab.nl leest config-test.php, taartlab.nl leest config.php. Op basis van de map, niet van de Host-header.
function tl_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $webroot = realpath(__DIR__ . '/..');
    $file = getenv('TAARTLAB_CONFIG') ?: dirname($webroot) . '/taartlab-private/'
        . (str_starts_with(basename($webroot), 'test.') ? 'config-test.php' : 'config.php');
    if (!is_file($file)) return $cfg = [];
    $c = require $file;
    return $cfg = is_array($c) ? $c : [];
}

function tl_db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = tl_config();
    if (empty($c['db_name'])) throw new RuntimeException('Geen configuratie gevonden.');
    $pdo = new PDO('mysql:host=' . ($c['db_host'] ?? 'localhost') . ';dbname=' . $c['db_name'] . ';charset=utf8mb4',
        $c['db_user'], $c['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    $pdo->exec("SET time_zone = '+00:00'");
    return $pdo;
}

// ---------- Uitvoer ----------
function e(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

function tl_headers(): void {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store, private');
    header('Pragma: no-cache');
    // LiteSpeed Cache op de server mag deze pagina's nooit bewaren: anders zie je na inloggen een oude pagina
    header('X-LiteSpeed-Cache-Control: no-cache, private');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    if (tl_https()) header('Strict-Transport-Security: max-age=31536000');
    header('X-Robots-Tag: noindex, nofollow');
}

function tl_https(): bool {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

// ---------- Sessie en CSRF ----------
function tl_session(string $name): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_name($name);
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => tl_https(), 'httponly' => true, 'samesite' => 'Strict']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();
}

function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) { http_response_code(400); exit('Formulier verlopen. Laad de pagina opnieuw.'); }
}

// ---------- Remmen ----------
// Telt pogingen per sleutel binnen een tijdvak. Geeft false als de grens bereikt is.
function tl_rate(string $key, int $max, int $seconds): bool {
    $db = tl_db();
    $b = hash('sha256', $key);
    // Tabel kan al nodig zijn voor de installatie zelf; daarom hier ook aanmaken als die nog ontbreekt
    $db->exec('CREATE TABLE IF NOT EXISTS rate_limits (bucket CHAR(64) NOT NULL PRIMARY KEY, window_start DATETIME NOT NULL, hits INT UNSIGNED NOT NULL DEFAULT 0) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $db->prepare('DELETE FROM rate_limits WHERE window_start < (UTC_TIMESTAMP() - INTERVAL ? SECOND)')->execute([$seconds]);
    $db->prepare('INSERT INTO rate_limits (bucket, window_start, hits) VALUES (?, UTC_TIMESTAMP(), 1) ON DUPLICATE KEY UPDATE hits = hits + 1')->execute([$b]);
    $s = $db->prepare('SELECT hits FROM rate_limits WHERE bucket = ?'); $s->execute([$b]);
    return (int) $s->fetchColumn() <= $max;
}
function tl_ip(): string { return (string) ($_SERVER['REMOTE_ADDR'] ?? ''); }

// ---------- Auditlog ----------
function tl_audit(?int $admin, string $action, string $entity, ?int $id = null, ?string $reason = null): void {
    tl_db()->prepare('INSERT INTO audit_logs (admin_id, action, entity, entity_id, reason) VALUES (?, ?, ?, ?, ?)')
        ->execute([$admin, $action, $entity, $id, $reason === null ? null : mb_substr($reason, 0, 255)]);
}

// ---------- TOTP (RFC 6238), voor de tweede factor van beheer ----------
function totp_secret(): string {
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $s = '';
    // 32 tekens = 160 bits: de lengte die authenticator-apps verwachten
    foreach (str_split(random_bytes(32)) as $byte) $s .= $a[ord($byte) & 31];
    return $s;
}
function base32_decode_str(string $b32): string {
    $a = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; $out = '';
    foreach (str_split(strtoupper(rtrim($b32, '='))) as $ch) { $v = strpos($a, $ch); if ($v === false) continue; $bits .= str_pad(decbin($v), 5, '0', STR_PAD_LEFT); }
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}
function totp_code(string $secret, int $step): string {
    $h = hash_hmac('sha1', pack('J', $step), base32_decode_str($secret), true);
    $o = ord($h[19]) & 0xf;
    $n = ((ord($h[$o]) & 0x7f) << 24) | (ord($h[$o + 1]) << 16) | (ord($h[$o + 2]) << 8) | ord($h[$o + 3]);
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}
function totp_verify(string $secret, string $code): bool {
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) return false;
    $t = intdiv(time(), 30);
    foreach ([-1, 0, 1] as $d) if (hash_equals(totp_code($secret, $t + $d), $code)) return true;
    return false;
}

// ---------- Migraties ----------
function tl_migrations(): array {
    $all = [];
    foreach (glob(__DIR__ . '/migrations/[0-9][0-9][0-9]_*.sql') as $f) if (!str_ends_with($f, '.down.sql')) $all[] = basename($f, '.sql');
    sort($all);
    return $all;
}
function tl_applied(): array {
    $db = tl_db();
    $db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (version VARCHAR(64) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    return $db->query('SELECT version FROM schema_migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
}
// true als er nog migraties uitgevoerd moeten worden
function tl_pending(): bool { return (bool) array_diff(tl_migrations(), tl_applied()); }

// Voert openstaande migraties in volgorde uit. Stopt bij de eerste fout. Geeft de uitgevoerde versies terug.
function tl_migrate(): array {
    $db = tl_db(); $done = [];
    $applied = tl_applied();
    foreach (tl_migrations() as $v) {
        if (in_array($v, $applied, true)) continue;
        $sql = file_get_contents(__DIR__ . "/migrations/$v.sql");
        // Statements splitsen op ; aan het eind van een regel. Migraties bevatten geen ; binnen teksten.
        foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $stmt) {
            $stmt = trim(preg_replace('/^\s*--.*$/m', '', $stmt));
            if ($stmt !== '') $db->exec($stmt);
        }
        $db->prepare('INSERT INTO schema_migrations (version) VALUES (?)')->execute([$v]);
        $done[] = $v;
    }
    return $done;
}
