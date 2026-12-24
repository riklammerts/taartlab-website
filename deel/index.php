<?php
// Kort deeladres voor mails (bijvoorbeeld de Brevo-welkomstmail): taartlab.nl/deel/?code=007-ABCD
// Stuurt door naar WhatsApp met een kant-en-klaar bericht. Zo kan geen tussenlink van een mailprogramma de tekst kapotmaken.
$code = strtoupper(trim((string) ($_GET['code'] ?? '')));
if (!preg_match('/^\d{3}-[A-Z2-9]{4}$/', $code)) $code = '';
$link = 'https://taartlab.nl/bestellen.html' . ($code !== '' ? '?code=' . rawurlencode($code) : '');
$tekst = 'Deze appeltaart moet je proeven. Bestel je via mij voor het eerst een hele taart, dan krijgen we allebei een gratis taartpunt: ' . $link;
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
header('Location: https://wa.me/?text=' . rawurlencode($tekst), true, 302);
exit;
