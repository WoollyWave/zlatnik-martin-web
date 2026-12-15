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
        'obalka' => '',              // jen pro zálohu přes mail(); Hostinger ji stejně přepíše (15. 12. 2026)
        'majitel' => 'zlatnikmartin@email.cz',
    ],
    // Odesílání přes SMTP schránky poukazy@ (podpis DKIM domény, projde DMARC). Bez hesla jde pošta přes mail().
    'smtp' => ['host' => 'smtp.hostinger.com', 'port' => 465, 'uzivatel' => 'poukazy@zlatnik-martin.cz'],
    // Hesla zadává člověk na serveru: php nastroje/heslo.php smtp | php nastroje/heslo.php sprava
    'smtp_heslo' => '',
    'sprava_heslo' => '',
    'verze_vop' => '2026-12',
    // true = poukazy s vodoznakem VZOR (zkušební provoz)
    'zkusebni' => false,
];
