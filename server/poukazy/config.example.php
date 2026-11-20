<?php
// Vzor. Skutečný config.php leží jen na serveru v ~/domains/zlatnik-martin.cz/poukazy/ (0600), nikdy v repu.
return [
    // 64 náhodných znaků: php -r 'echo bin2hex(random_bytes(32)), "\n";'
    'tajemstvi' => 'ZMENIT-na-nahodny-retezec-aspon-32-znaku',
    'web' => 'https://www.zlatnik-martin.cz',
    'puvody' => ['https://www.zlatnik-martin.cz', 'https://web.vilim.sbs'],
    // Účet pro QR platbu. IBAN bez mezer, CZ + 22 číslic.
    'ucet' => ['cislo' => '', 'iban' => '', 'prijemce' => 'Martin Sevr'],
    'posta' => [
        'od' => 'poukazy@zlatnik-martin.cz',
        'od_jmeno' => 'Martin Ševr, Zlatnická dílna',
        'odpoved' => 'zlatnikmartin@email.cz',
        'obalka' => '',              // ENVELOPE_FROM, viz send.php; prázdné = výchozí Hostingeru
        'majitel' => 'zlatnikmartin@email.cz',
    ],
    // Heslo do správy: php -r 'echo password_hash("…", PASSWORD_DEFAULT), "\n";'
    'sprava_heslo' => '',
    'verze_vop' => '2026-11',
    // true = poukazy s vodoznakem VZOR (zkušební provoz)
    'zkusebni' => false,
];
