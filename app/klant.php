<?php
// Klantkant van Taartlab Loyalty: inloggen met een link in de mail en ingelogd blijven op de webkaart.
defined('TAARTLAB') || exit;

const TL_LINK_MINUTES = 15;      // een inloglink werkt een kwartier
const TL_CARD_DAYS = 180;        // daarna opnieuw een link aanvragen
const TL_CARD_COOKIE = 'tl_kaart';

function tl_base_url(): string { return rtrim((string) (tl_config()['base_url'] ?? 'https://taartlab.nl'), '/'); }

// Mail vanaf info@taartlab.nl, net als de bestelbevestiging
function tl_mail(string $to, string $subject, string $text, string $html): bool {
    $part = fn($type, $s) => "Content-Type: {$type}; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($s));
    $b = 'tl_' . bin2hex(random_bytes(12));
    $headers = ['From' => 'Taartlab <info@taartlab.nl>', 'Reply-To' => 'info@taartlab.nl', 'MIME-Version' => '1.0', 'Content-Type' => "multipart/alternative; boundary=\"{$b}\""];
    $body = "--{$b}\r\n" . $part('text/plain', $text) . "--{$b}\r\n" . $part('text/html', $html) . "--{$b}--\r\n";
    return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, $headers, '-finfo@taartlab.nl');
}

// Vraagt een inloglink aan. Zegt nooit of een adres bekend is.
function tl_card_request_link(string $email): void {
    $norm = tl_email_norm($email);
    if (!$norm || !filter_var($norm, FILTER_VALIDATE_EMAIL)) return;
    if (!tl_rate('kaart-ip|' . tl_ip(), 10, 3600) || !tl_rate('kaart-mail|' . $norm, 3, 3600)) return;
    $db = tl_db();
    $s = $db->prepare("SELECT id, name, email FROM customers WHERE email_norm = ? AND deleted_at IS NULL AND status = 'actief'"); $s->execute([$norm]);
    $c = $s->fetch();
    if (!$c) return;
    $token = bin2hex(random_bytes(32));
    $db->prepare('INSERT INTO login_tokens (customer_id, token_hash, expires_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL ' . TL_LINK_MINUTES . ' MINUTE)')
        ->execute([$c['id'], hash('sha256', $token)]);
    $link = tl_base_url() . '/kaart/?t=' . $token;
    $first = explode(' ', trim($c['name']))[0];
    $text = "Hoi {$first},\n\nMet deze link open je je Taartlab-stempelkaart:\n{$link}\n\nDe link werkt " . TL_LINK_MINUTES . " minuten en maar één keer.\nHeb je dit niet zelf aangevraagd? Dan kun je deze mail negeren.\n\nGroet,\nRik van Taartlab\n";
    $h = fn($s) => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $html = '<!DOCTYPE html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head><body style="margin:0;background:#FBF2E2">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FBF2E2"><tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#fff;font-family:Arial,Helvetica,sans-serif;color:#2B1B14">'
        . '<tr><td style="padding:22px 28px;font-family:Georgia,serif;font-size:22px;font-weight:bold"><span style="color:#7A2333">&bull;</span> Taartlab</td></tr>'
        . '<tr><td style="padding:0 28px 28px;font-size:15px;line-height:1.6"><p style="margin:0 0 16px">Hoi ' . $h($first) . ',</p><p style="margin:0 0 20px">Tik op de knop om je stempelkaart te openen.</p>'
        . '<p style="margin:0 0 20px"><a href="' . $h($link) . '" style="display:inline-block;background:#7A2333;color:#fff;text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:8px">Open mijn stempelkaart</a></p>'
        . '<p style="margin:0;font-size:13px;color:#5A483F">De link werkt ' . TL_LINK_MINUTES . ' minuten en maar één keer. Heb je dit niet zelf aangevraagd? Dan kun je deze mail negeren.</p></td></tr>'
        . '</table></td></tr></table></body></html>';
    tl_mail($c['email'], 'Je Taartlab-stempelkaart', $text, $html);
    tl_audit(null, 'inloglink_verstuurd', 'customers', (int) $c['id']);
}

// Wisselt een inloglink in voor een kaartsessie. Geeft false als de link niet (meer) geldig is.
function tl_card_use_link(string $token): bool {
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return false;
    if (!tl_rate('kaart-link|' . tl_ip(), 20, 3600)) return false;
    $db = tl_db(); $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT t.id, t.customer_id FROM login_tokens t JOIN customers c ON c.id = t.customer_id
                           WHERE t.token_hash = ? AND t.used_at IS NULL AND t.expires_at > UTC_TIMESTAMP() AND c.deleted_at IS NULL AND c.status = \'actief\' FOR UPDATE');
        $s->execute([hash('sha256', $token)]);
        $t = $s->fetch();
        if (!$t) { $db->rollBack(); return false; }
        $db->prepare('UPDATE login_tokens SET used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$t['id']]);
        $db->prepare('UPDATE customers SET email_verified_at = COALESCE(email_verified_at, UTC_TIMESTAMP()) WHERE id = ?')->execute([$t['customer_id']]);
        $cookie = bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO customer_sessions (customer_id, token_hash, expires_at) VALUES (?, ?, UTC_TIMESTAMP() + INTERVAL ' . TL_CARD_DAYS . ' DAY)')
            ->execute([$t['customer_id'], hash('sha256', $cookie)]);
        tl_audit(null, 'klant_ingelogd', 'customers', (int) $t['customer_id']);
        $db->commit();
    } catch (Throwable $e) { $db->rollBack(); throw $e; }
    setcookie(TL_CARD_COOKIE, $cookie, ['expires' => time() + 86400 * TL_CARD_DAYS, 'path' => '/', 'secure' => tl_https(), 'httponly' => true, 'samesite' => 'Lax']);
    return true;
}

// De ingelogde klant, of null
function tl_card_customer(): ?array {
    $cookie = (string) ($_COOKIE[TL_CARD_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $cookie)) return null;
    $db = tl_db();
    $s = $db->prepare("SELECT c.*, s.id AS session_id, s.last_seen_at FROM customer_sessions s JOIN customers c ON c.id = s.customer_id
                       WHERE s.token_hash = ? AND s.expires_at > UTC_TIMESTAMP() AND c.deleted_at IS NULL AND c.status = 'actief'");
    $s->execute([hash('sha256', $cookie)]);
    $c = $s->fetch();
    if (!$c) return null;
    if (strtotime($c['last_seen_at'] . ' UTC') < time() - 3600) $db->prepare('UPDATE customer_sessions SET last_seen_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$c['session_id']]);
    return $c;
}

function tl_card_logout(): void {
    $cookie = (string) ($_COOKIE[TL_CARD_COOKIE] ?? '');
    if ($cookie !== '') tl_db()->prepare('DELETE FROM customer_sessions WHERE token_hash = ?')->execute([hash('sha256', $cookie)]);
    setcookie(TL_CARD_COOKIE, '', ['expires' => time() - 3600, 'path' => '/', 'secure' => tl_https(), 'httponly' => true, 'samesite' => 'Lax']);
}
