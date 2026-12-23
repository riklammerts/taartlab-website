<?php
// Vast adres voor de Google-reviewlink van Taartlab (QR-codes, kaartjes, stempelkaart).
// Verandert de link ooit, dan pas je hem alleen hier aan.
const TL_GOOGLE_REVIEW = 'https://share.google/D3MI277qMKfZojHG6';
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
header('Location: ' . TL_GOOGLE_REVIEW, true, 302);
exit;
