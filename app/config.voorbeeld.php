<?php
// VOORBEELD. Kopieer dit bestand naar de map taartlab-private in je thuismap (naast taartlab.nl),
// met de naam config-test.php (voor test.taartlab.nl) of config.php (voor taartlab.nl).
// Vul daar de echte waarden in. Zet dit ingevulde bestand NOOIT in GitHub of in de webmap.
defined('TAARTLAB') || exit;

return [
    // Database uit Plesk > MySQL-databases
    'db_host' => 'localhost',
    'db_name' => 'taartlab_test',
    'db_user' => 'VUL_IN',
    'db_pass' => 'VUL_IN',

    // Eenmalige sleutel voor de installatiepagina /beheer/setup.php.
    // Kies een lange willekeurige tekst (minstens 24 tekens). Na het aanmaken van de eerste beheerder werkt deze niet meer.
    'setup_token' => 'VUL_IN_MINSTENS_24_TEKENS',

    // Adres van deze omgeving, zonder slash aan het eind
    'base_url' => 'https://test.taartlab.nl',

    // true op test, false op live
    'is_test' => true,
];
