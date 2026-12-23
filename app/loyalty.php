<?php
// Spelregels van Taartlab Loyalty. Alle wijzigingen aan stempels en beloningen lopen via deze functies,
// zodat de regels op één plek staan en elke stap in het auditlog komt.
defined('TAARTLAB') || exit;

const TL_REWARD_TYPES = [
    'stempelkaart'         => 'Volle stempelkaart',
    'proefpanel'           => 'Proefpanel',
    'verwijzing_verwijzer' => 'Verwijzing (aanbrenger)',
    'verwijzing_nieuw'     => 'Verwijzing (nieuwe klant)',
    'bedankje'             => 'Bedankje',
    'handmatig'            => 'Handmatig',
];
const TL_PRICE_TYPES = ['normaal' => 'Normaal', 'familie' => 'Familieprijs', 'promo' => 'Promo / PR'];
const TL_PRODUCTS = ['hele' => 'Hele taart', 'halve' => 'Halve taart'];

function tl_setting(string $name, string $default = ''): string {
    static $cache = [];
    if (!array_key_exists($name, $cache)) {
        $s = tl_db()->prepare('SELECT value FROM settings WHERE name = ?'); $s->execute([$name]);
        $v = $s->fetchColumn();
        $cache[$name] = $v === false ? $default : (string) $v;
    }
    return $cache[$name];
}
function tl_stamps_per_reward(): int { return max(1, (int) tl_setting('stamps_per_reward', '5')); }
function tl_reward_expiry(): string {
    return gmdate('Y-m-d H:i:s', time() + 86400 * max(1, (int) tl_setting('reward_valid_days', '183')));
}

// "36,50" of "36.50" of "36" -> 3650. Geeft null bij onzin.
function tl_cents(string $s): ?int {
    $s = str_replace([' ', '€'], '', trim($s));
    if ($s === '') return 0;
    if (!preg_match('/^\d{1,5}([.,]\d{1,2})?$/', $s)) return null;
    return (int) round((float) str_replace(',', '.', $s) * 100);
}
function tl_euro(int $cents): string { return '€ ' . number_format($cents / 100, 2, ',', '.'); }
// Omschrijving voor het betaalverzoek, bijvoorbeeld: Taartlab bestelling 22 dec - 1 hele taart (TL-0012)
function tl_payment_text(array $o): string {
    $m = ['jan', 'feb', 'mrt', 'apr', 'mei', 'jun', 'jul', 'aug', 'sep', 'okt', 'nov', 'dec'];
    $t = strtotime(substr($o['delivery_date'] ?: $o['created_at'], 0, 10));
    $q = (int) $o['quantity'];
    $what = $q . ' ' . ($o['product'] === 'hele' ? ($q === 1 ? 'hele taart' : 'hele taarten') : ($q === 1 ? 'halve taart' : 'halve taarten'));
    return 'Taartlab bestelling ' . (int) date('j', $t) . ' ' . $m[(int) date('n', $t) - 1] . ' - ' . $what . ' (TL-' . substr($o['order_no'], -4) . ')';
}

// '2027-01-09' -> '9 januari'
function tl_date_nl(?string $d): string {
    if (!$d) return '';
    $m = ['januari', 'februari', 'maart', 'april', 'mei', 'juni', 'juli', 'augustus', 'september', 'oktober', 'november', 'december'];
    $t = strtotime(substr($d, 0, 10));
    return (int) date('j', $t) . ' ' . $m[(int) date('n', $t) - 1] . (date('Y', $t) !== date('Y') ? ' ' . date('Y', $t) : '');
}
function tl_local(?string $utc, bool $time = true): string {
    if (!$utc) return '';
    $d = new DateTime($utc, new DateTimeZone('UTC'));
    $d->setTimezone(new DateTimeZone('Europe/Amsterdam'));
    return $d->format($time ? 'd-m-Y H:i' : 'd-m-Y');
}

// ---------- Klanten ----------
function tl_email_norm(?string $email): ?string {
    $e = strtolower(trim((string) $email));
    return $e === '' ? null : $e;
}

function tl_customer_create(?int $admin, string $name, ?string $email, ?string $phone, ?string $code, ?string $note): int {
    $db = tl_db();
    $db->prepare('INSERT INTO customers (public_id, customer_code, email, email_norm, name, phone, note) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([bin2hex(random_bytes(16)), $code ?: null, $email ?: null, tl_email_norm($email), $name, $phone ?: null, $note ?: null]);
    $id = (int) $db->lastInsertId();
    tl_audit($admin, 'klant_aangemaakt', 'customers', $id);
    return $id;
}

// Telt open stempels (nog niet in een beloning omgezet en niet ongeldig gemaakt)
function tl_open_stamps(int $customer): int {
    $s = tl_db()->prepare('SELECT COUNT(*) FROM stamps WHERE customer_id = ? AND reward_id IS NULL AND voided_at IS NULL');
    $s->execute([$customer]);
    return (int) $s->fetchColumn();
}

// Zet beschikbare beloningen waarvan de geldigheid voorbij is op vervallen
function tl_expire_rewards(): void {
    $db = tl_db();
    $ids = $db->query("SELECT id FROM rewards WHERE status = 'beschikbaar' AND reserved_order_id IS NULL AND expires_at IS NOT NULL AND expires_at < UTC_TIMESTAMP()")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        $db->prepare("UPDATE rewards SET status = 'vervallen' WHERE id = ? AND status = 'beschikbaar'")->execute([$id]);
        tl_audit(null, 'beloning_vervallen', 'rewards', (int) $id);
    }
}

// ---------- Stempels ----------
// Zet volle kaarten om in beloningen. Moet binnen een transactie draaien.
function tl_convert_stamps(int $customer, ?int $admin): int {
    $db = tl_db(); $n = tl_stamps_per_reward(); $made = 0;
    while (true) {
        $s = $db->prepare('SELECT id FROM stamps WHERE customer_id = ? AND reward_id IS NULL AND voided_at IS NULL ORDER BY created_at, id LIMIT ' . $n . ' FOR UPDATE');
        $s->execute([$customer]);
        $ids = $s->fetchAll(PDO::FETCH_COLUMN);
        if (count($ids) < $n) break;
        $db->prepare('INSERT INTO rewards (customer_id, type, description, reason, expires_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$customer, 'stempelkaart', tl_setting('reward_description', '1 gratis taartpunt'), "Stempelkaart vol ($n stempels)", tl_reward_expiry()]);
        $rid = (int) $db->lastInsertId();
        $db->prepare('UPDATE stamps SET reward_id = ? WHERE id IN (' . implode(',', array_map('intval', $ids)) . ')')->execute([$rid]);
        tl_audit($admin, 'beloning_aangemaakt', 'rewards', $rid, 'Stempelkaart vol');
        $made++;
    }
    return $made;
}

// Het cijfer van een panellid is binnen: de gratis taartpunt van het proefpanel staat klaar.
// Veilig om vaker aan te roepen. Moet binnen een transactie draaien.
function tl_review_received(int $customer, ?int $admin, string $how): string {
    $db = tl_db();
    $s = $db->prepare('SELECT panel, review_at FROM customers WHERE id = ? FOR UPDATE'); $s->execute([$customer]);
    $c = $s->fetch();
    if (!$c || !$c['panel']) return 'Deze klant zit niet in het proefpanel.';
    if ($c['review_at']) return 'Het cijfer was al verwerkt.';
    $db->prepare('UPDATE customers SET review_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$customer]);
    tl_audit($admin, 'cijfer_ontvangen', 'customers', $customer, $how);
    $db->prepare('INSERT INTO rewards (customer_id, type, description, reason, expires_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$customer, 'proefpanel', tl_setting('reward_description', '1 gratis taartpunt'), 'Bedankt voor je cijfer in het proefpanel', tl_reward_expiry()]);
    tl_audit($admin, 'beloning_aangemaakt', 'rewards', (int) $db->lastInsertId(), 'Proefpanel');
    tl_reserve_for_open_order($customer);
    return 'Cijfer verwerkt: de gratis taartpunt van het proefpanel staat klaar.';
}

// Geeft de stempel voor een betaalde bestelling, als die er recht op heeft. Veilig om vaker aan te roepen.
// Geeft een korte uitleg terug voor in het scherm.
function tl_stamp_for_order(int $order, ?int $admin): string {
    $db = tl_db();
    $s = $db->prepare('SELECT id, customer_id, status, price_type FROM orders WHERE id = ? FOR UPDATE'); $s->execute([$order]);
    $o = $s->fetch();
    if (!$o) return 'Bestelling niet gevonden.';
    if ($o['status'] !== 'betaald') return 'Nog niet betaald, dus nog geen stempel.';
    if (!$o['customer_id']) return 'Nog niet aan een klant gekoppeld, dus nog geen stempel.';
    if ($o['price_type'] === 'promo') return 'Promo-bestelling: geen stempel.';
    $s = $db->prepare('SELECT id FROM stamps WHERE order_id = ?'); $s->execute([$order]);
    if ($s->fetchColumn()) return 'Stempel was al gegeven.';
    $db->prepare("INSERT INTO stamps (customer_id, order_id, source) VALUES (?, ?, 'bestelling')")->execute([$o['customer_id'], $order]);
    tl_audit($admin, 'stempel_gegeven', 'stamps', (int) $db->lastInsertId(), 'Bestelling ' . $order);
    $made = tl_convert_stamps((int) $o['customer_id'], $admin);
    return 'Stempel gegeven.' . ($made ? ' De kaart is vol: er staat een gratis taartpunt klaar.' : '');
}

function tl_stamp_add(int $admin, int $customer, string $note): string {
    $db = tl_db(); $db->beginTransaction();
    try {
        $db->prepare("INSERT INTO stamps (customer_id, source, note) VALUES (?, 'correctie', ?)")->execute([$customer, mb_substr($note, 0, 255)]);
        tl_audit($admin, 'stempel_handmatig', 'stamps', (int) $db->lastInsertId(), $note);
        $made = tl_convert_stamps($customer, $admin);
        $db->commit();
    } catch (Throwable $t) { $db->rollBack(); throw $t; }
    return 'Stempel toegevoegd.' . ($made ? ' De kaart is vol: er staat een gratis taartpunt klaar.' : '');
}

// Maakt de nieuwste open stempel ongeldig. Stempels die al in een beloning zitten blijven staan.
function tl_stamp_void(int $admin, int $customer, string $reason): string {
    $db = tl_db(); $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT id FROM stamps WHERE customer_id = ? AND reward_id IS NULL AND voided_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 1 FOR UPDATE');
        $s->execute([$customer]);
        $id = $s->fetchColumn();
        if (!$id) { $db->rollBack(); return 'Er is geen open stempel om in te trekken.'; }
        $db->prepare('UPDATE stamps SET voided_at = UTC_TIMESTAMP(), void_reason = ? WHERE id = ?')->execute([mb_substr($reason, 0, 255), $id]);
        tl_audit($admin, 'stempel_ingetrokken', 'stamps', (int) $id, $reason);
        $db->commit();
    } catch (Throwable $t) { $db->rollBack(); throw $t; }
    return 'Stempel ingetrokken.';
}

// ---------- Bestellingen ----------
function tl_next_order_no(): string {
    $y = gmdate('Y');
    $s = tl_db()->prepare('SELECT order_no FROM orders WHERE order_no LIKE ? ORDER BY order_no DESC LIMIT 1');
    $s->execute(["TL-$y-%"]);
    $last = (string) $s->fetchColumn();
    return sprintf('TL-%s-%04d', $y, $last ? (int) substr($last, -4) + 1 : 1);
}

function tl_order_create(?int $admin, array $o): int {
    $db = tl_db();
    for ($try = 0; $try < 3; $try++) {
        try {
            $db->prepare("INSERT INTO orders (order_no, customer_id, delivery_date, product, quantity, amount_cents, delivery_cents, delivery_method, delivery_moment, delivery_address,
                            price_type, referral_code, own_code, source, customer_name, customer_email, customer_phone)
                          VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([tl_next_order_no(), $o['customer_id'], $o['delivery_date'] ?: null, $o['product'], $o['quantity'], $o['amount_cents'], $o['delivery_cents'],
                    $o['delivery_method'] ?? null, $o['delivery_moment'] ?? null, $o['delivery_address'] ?? null, $o['price_type'],
                    $o['referral_code'] ?? null, (int) ($o['own_code'] ?? 0), $o['source'] ?? 'beheer', $o['customer_name'], $o['customer_email'], $o['customer_phone'] ?? null]);
            $id = (int) $db->lastInsertId();
            tl_audit($admin, 'bestelling_aangemaakt', 'orders', $id, ($o['source'] ?? 'beheer') === 'formulier' ? 'Via de website' : null);
            if ($o['customer_id'] && ($o['source'] ?? 'beheer') !== 'import') tl_reserve_rewards((int) $o['customer_id'], $id);
            return $id;
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000' || $try === 2) throw $e; // nummer net door iemand anders gepakt: opnieuw
        }
    }
    throw new RuntimeException('Geen bestelnummer.');
}

// Alle beschikbare beloningen van de klant gaan mee met deze bestelling. Geeft het aantal terug.
function tl_reserve_rewards(int $customer, int $order): int {
    $s = tl_db()->prepare("UPDATE rewards SET reserved_order_id = ? WHERE customer_id = ? AND status = 'beschikbaar' AND reserved_order_id IS NULL
                           AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())");
    $s->execute([$order, $customer]);
    if ($n = $s->rowCount()) tl_audit(null, 'beloning_gereserveerd', 'orders', $order, "$n beloning(en) gaan mee");
    return $n;
}
// Een nieuwe beloning gaat mee met een bestelling die al openstaat, als die er is
function tl_reserve_for_open_order(int $customer): void {
    $s = tl_db()->prepare("SELECT id FROM orders WHERE customer_id = ? AND status = 'aangemaakt' ORDER BY created_at, id LIMIT 1"); $s->execute([$customer]);
    if ($o = (int) $s->fetchColumn()) tl_reserve_rewards($customer, $o);
}
function tl_reserved_count(int $order): int {
    $s = tl_db()->prepare("SELECT COUNT(*) FROM rewards WHERE reserved_order_id = ? AND status = 'beschikbaar'"); $s->execute([$order]);
    return (int) $s->fetchColumn();
}

// Een bestelling van het formulier op de website. Koppelt aan de klant met hetzelfde e-mailadres,
// of maakt een nieuwe klant aan. Status blijft 'aangemaakt' tot de eigenaar de betaling afvinkt.
function tl_order_from_form(array $f): array {
    $db = tl_db();
    $db->beginTransaction();
    try {
        $norm = tl_email_norm($f['email']);
        $s = $db->prepare('SELECT id FROM customers WHERE email_norm = ? AND deleted_at IS NULL FOR UPDATE'); $s->execute([$norm]);
        $cid = (int) $s->fetchColumn();
        if (!$cid) $cid = tl_customer_create(null, $f['naam'], $f['email'], $f['telefoon'], null, null);
        $id = tl_order_create(null, [
            'customer_id' => $cid, 'delivery_date' => $f['leverdatum'], 'product' => $f['product'], 'quantity' => $f['aantal'],
            'amount_cents' => $f['bedrag'], 'delivery_cents' => $f['bezorging'], 'delivery_method' => mb_substr($f['levering'], 0, 80),
            'delivery_moment' => $f['moment'], 'delivery_address' => $f['adres'] ?: null, 'price_type' => 'normaal',
            'referral_code' => $f['code'] ? strtoupper($f['code']) : null, 'own_code' => $f['eigen'] ? 1 : 0, 'source' => 'formulier',
            'customer_name' => $f['naam'], 'customer_email' => $f['email'], 'customer_phone' => $f['telefoon'] ?: null]);
        $s = $db->prepare('SELECT order_no FROM orders WHERE id = ?'); $s->execute([$id]);
        $no = (string) $s->fetchColumn();
        $db->commit();
        return ['no' => $no, 'rewards' => tl_reserved_count($id)];
    } catch (Throwable $t) { if ($db->inTransaction()) $db->rollBack(); throw $t; }
}

// Alleen de eigenaar zet een bestelling op betaald, met de manier waarop. Nooit automatisch.
function tl_order_paid(int $admin, int $order, string $method): string {
    if (!in_array($method, ['betaalverzoek', 'contant', 'overig'], true)) return 'Kies hoe er betaald is.';
    $db = tl_db(); $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT status FROM orders WHERE id = ? FOR UPDATE'); $s->execute([$order]);
        $st = $s->fetchColumn();
        if ($st !== 'aangemaakt') { $db->rollBack(); return $st === 'betaald' ? 'Deze bestelling was al betaald.' : 'Een geannuleerde bestelling kan niet op betaald.'; }
        $db->prepare("UPDATE orders SET status = 'betaald', payment_method = ?, paid_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$method, $order]);
        tl_audit($admin, 'bestelling_betaald', 'orders', $order, $method);
        $msg = tl_stamp_for_order($order, $admin);
        $s = $db->prepare("SELECT id FROM rewards WHERE reserved_order_id = ? AND status = 'beschikbaar' FOR UPDATE"); $s->execute([$order]);
        $red = 0;
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $rid) {
            $db->prepare('INSERT INTO reward_redemptions (reward_id, order_id, admin_id) VALUES (?, ?, ?)')->execute([$rid, $order, $admin]);
            $db->prepare("UPDATE rewards SET status = 'verzilverd' WHERE id = ?")->execute([$rid]);
            tl_audit($admin, 'beloning_verzilverd', 'rewards', (int) $rid, 'Automatisch bij bestelling ' . $order);
            $red++;
        }
        $db->commit();
    } catch (Throwable $t) { $db->rollBack(); throw $t; }
    return 'Op betaald gezet. ' . $msg . ($red ? ' ' . $red . ' gratis ' . ($red === 1 ? 'taartpunt gaat' : 'taartpunten gaan') . ' mee met deze bestelling: geef ' . ($red === 1 ? 'hem' : 'ze') . ' mee.' : '');
}

function tl_order_cancel(int $admin, int $order, string $reason): string {
    $db = tl_db(); $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT status FROM orders WHERE id = ? FOR UPDATE'); $s->execute([$order]);
        $st = $s->fetchColumn();
        if (!$st || $st === 'geannuleerd') { $db->rollBack(); return 'Deze bestelling was al geannuleerd.'; }
        $db->prepare("UPDATE orders SET status = 'geannuleerd', cancelled_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$order]);
        tl_audit($admin, 'bestelling_geannuleerd', 'orders', $order, $reason);
        $db->prepare("UPDATE rewards SET reserved_order_id = NULL WHERE reserved_order_id = ? AND status = 'beschikbaar'")->execute([$order]);
        $msg = 'Geannuleerd.';
        $s = $db->prepare('SELECT id, reward_id FROM stamps WHERE order_id = ? AND voided_at IS NULL FOR UPDATE'); $s->execute([$order]);
        if ($stamp = $s->fetch()) {
            if ($stamp['reward_id']) {
                // De stempel zit al in een beloning; niet stilletjes terugdraaien, de eigenaar beslist
                $msg .= ' Let op: de stempel van deze bestelling zit al in een beloning. Kijk bij de klant of je die beloning wilt intrekken.';
                tl_audit($admin, 'controle_nodig', 'rewards', (int) $stamp['reward_id'], 'Bestelling ' . $order . ' geannuleerd na volle kaart');
            } else {
                $db->prepare('UPDATE stamps SET voided_at = UTC_TIMESTAMP(), void_reason = ? WHERE id = ?')->execute(['Bestelling geannuleerd', $stamp['id']]);
                tl_audit($admin, 'stempel_ingetrokken', 'stamps', (int) $stamp['id'], 'Bestelling geannuleerd');
                $msg .= ' De stempel is ingetrokken.';
            }
        }
        $db->commit();
    } catch (Throwable $t) { $db->rollBack(); throw $t; }
    return $msg;
}

function tl_order_link(int $admin, int $order, int $customer): string {
    $db = tl_db(); $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT customer_id FROM orders WHERE id = ? FOR UPDATE'); $s->execute([$order]);
        $cur = $s->fetchColumn();
        if ($cur) { $db->rollBack(); return 'Deze bestelling hoort al bij een klant.'; }
        $db->prepare('UPDATE orders SET customer_id = ? WHERE id = ?')->execute([$customer, $order]);
        tl_audit($admin, 'bestelling_gekoppeld', 'orders', $order, 'Klant ' . $customer);
        $st = $db->prepare('SELECT status FROM orders WHERE id = ?'); $st->execute([$order]);
        if ($st->fetchColumn() === 'aangemaakt') tl_reserve_rewards($customer, $order);
        $msg = tl_stamp_for_order($order, $admin);
        $db->commit();
    } catch (Throwable $t) { $db->rollBack(); throw $t; }
    return 'Gekoppeld. ' . $msg;
}

// ---------- Beloningen ----------
function tl_reward_create(int $admin, int $customer, string $type, string $reason, ?int $order = null, bool $expires = true): int {
    if (!isset(TL_REWARD_TYPES[$type])) throw new InvalidArgumentException('Onbekend type');
    $db = tl_db();
    $db->prepare('INSERT INTO rewards (customer_id, type, description, reason, source_order_id, expires_at) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$customer, $type, tl_setting('reward_description', '1 gratis taartpunt'), mb_substr($reason, 0, 255), $order, $expires ? tl_reward_expiry() : null]);
    $id = (int) $db->lastInsertId();
    tl_audit($admin, 'beloning_aangemaakt', 'rewards', $id, $reason);
    tl_reserve_for_open_order($customer);
    return $id;
}

function tl_reward_redeem(int $admin, int $reward, ?int $order): string {
    $db = tl_db(); $db->beginTransaction();
    try {
        $s = $db->prepare('SELECT status, expires_at FROM rewards WHERE id = ? FOR UPDATE'); $s->execute([$reward]);
        $r = $s->fetch();
        if (!$r || $r['status'] !== 'beschikbaar') { $db->rollBack(); return 'Deze beloning is niet (meer) beschikbaar.'; }
        if ($r['expires_at'] && strtotime($r['expires_at'] . ' UTC') < time()) { $db->rollBack(); return 'Deze beloning is verlopen.'; }
        $db->prepare('INSERT INTO reward_redemptions (reward_id, order_id, admin_id) VALUES (?, ?, ?)')->execute([$reward, $order, $admin]);
        $db->prepare("UPDATE rewards SET status = 'verzilverd' WHERE id = ?")->execute([$reward]);
        tl_audit($admin, 'beloning_verzilverd', 'rewards', $reward, $order ? 'Bij bestelling ' . $order : null);
        $db->commit();
    } catch (PDOException $e) {
        $db->rollBack();
        if ($e->getCode() === '23000') return 'Deze beloning was al verzilverd.';
        throw $e;
    }
    return 'Verzilverd.';
}

function tl_reward_revoke(int $admin, int $reward, string $reason): string {
    $db = tl_db();
    $s = $db->prepare("UPDATE rewards SET status = 'ingetrokken' WHERE id = ? AND status = 'beschikbaar'");
    $s->execute([$reward]);
    if (!$s->rowCount()) return 'Alleen een beschikbare beloning kan worden ingetrokken.';
    tl_audit($admin, 'beloning_ingetrokken', 'rewards', $reward, $reason);
    return 'Beloning ingetrokken.';
}

// Verwijdert een klant definitief, met al zijn bestellingen, stempels, beloningen en inloglinks.
// Een cijfer uit het proefpanel blijft staan, maar zonder naam en e-mailadres. Geeft het aantal bestellingen terug.
function tl_customer_delete(?int $admin, int $customer): int {
    $db = tl_db();
    $db->beginTransaction();
    try {
        $ids = static function (string $sql) use ($db, $customer): array {
            $q = $db->prepare($sql); $q->execute([$customer]); return array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
        };
        $orders = $ids('SELECT id FROM orders WHERE customer_id = ?');
        $rewards = $ids('SELECT id FROM rewards WHERE customer_id = ?');
        $refs = $ids('SELECT id FROM referrals WHERE referrer_id = ? OR referred_id = ' . $customer);
        $in = static fn (array $a): string => $a ? implode(',', $a) : '0';
        $o = $in($orders); $r = $in($rewards); $f = $in($refs);
        $db->exec("DELETE FROM reward_redemptions WHERE reward_id IN ($r) OR order_id IN ($o)");
        $db->exec("UPDATE stamps SET reward_id = NULL WHERE reward_id IN ($r)");
        $db->exec("DELETE FROM stamps WHERE customer_id = $customer OR order_id IN ($o)");
        $db->exec("UPDATE rewards SET reserved_order_id = NULL WHERE reserved_order_id IN ($o)");
        $db->exec("UPDATE rewards SET source_order_id = NULL WHERE source_order_id IN ($o)");
        $db->exec("UPDATE rewards SET source_referral_id = NULL WHERE source_referral_id IN ($f) AND customer_id <> $customer");
        $db->exec("DELETE FROM rewards WHERE customer_id = $customer");
        $db->exec("DELETE FROM referrals WHERE id IN ($f)");
        $db->exec("DELETE FROM orders WHERE customer_id = $customer");
        foreach (['marketing_consents', 'login_tokens', 'wallet_passes', 'customer_sessions'] as $t) $db->exec("DELETE FROM $t WHERE customer_id = $customer");
        $db->exec("UPDATE panel_reviews SET customer_id = NULL, name = NULL, email = NULL WHERE customer_id = $customer");
        $db->exec("DELETE FROM customers WHERE id = $customer");
        tl_audit($admin, 'klant_verwijderd', 'customers', $customer, count($orders) . ' bestelling(en) mee verwijderd');
        $db->commit();
        return count($orders);
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
}
