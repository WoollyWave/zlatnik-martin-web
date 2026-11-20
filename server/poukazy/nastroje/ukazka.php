<?php
// Vzorový poukaz k návrhu: php nastroje/ukazka.php <výstup.pdf> [cs|en] [dlouhe|kratke] [tisk]
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../lib/pdf.php';

$vystup = $argv[1] ?? 'ukazka.pdf';
$jazyk = ($argv[2] ?? 'cs') === 'en' ? 'en' : 'cs';
$dlouhe = ($argv[3] ?? '') === 'dlouhe';
$tisk = ($argv[4] ?? '') === 'tisk';
$cache = sys_get_temp_dir() . '/poukazy-cache';
@mkdir($cache, 0700, true);

$data = [
    'jazyk' => $jazyk,
    'hodnota_kc' => 2000,
    'kod' => '1001-K4T8P2',
    'platnost_do' => new DateTimeImmutable('2027-11-20'),
    'pro' => $jazyk === 'en' ? 'Jana' : 'Janu',
    'od' => 'Petra',
    // Nejhorší případy: 110 znaků na líci (ostře na hraně), 200 znaků na rubu (strop formuláře).
    'vzkaz' => $dlouhe
        ? mb_substr(str_repeat($jazyk === 'en' ? 'May it shine as brightly as you do every single day. ' : 'Ať ti září tak jako ty mně každý den, šťastné Vánoce. ', 5), 0, Poukazy\VZKAZ_MAX)
        : mb_substr(str_repeat($jazyk === 'en' ? 'May it shine as brightly as you do. Merry Christmas and a happy New Year! ' : 'Ať ti září tak jako ty mně. Krásné Vánoce a šťastný nový rok, Jani. ', 3), 0, Poukazy\VZKAZ_NA_LIC),
    'objednavka' => 1001,
    'tisk' => $tisk,
];
file_put_contents($vystup, Poukazy\poukaz_pdf($data, $cache));
echo $vystup, ' ', filesize($vystup), " B\n";
