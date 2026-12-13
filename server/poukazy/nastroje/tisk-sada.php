<?php
// Předtištěná sada poukazů k prodeji v dílně (Martin 13. 12. 2026): jedna A4 na hodnotu, poslední s prázdnou hodnotou.
// php nastroje/tisk-sada.php <složka> [cs|en]   → <složka>/poukaz-<hodnota>.pdf; sloučení zvlášť (pdfunite).
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../lib/pdf.php';

$slozka = rtrim($argv[1] ?? '.', '/');
$jazyk = ($argv[2] ?? 'cs') === 'en' ? 'en' : 'cs';
$cache = sys_get_temp_dir() . '/poukazy-cache';
@mkdir($cache, 0700, true);
@mkdir($slozka, 0755, true);

foreach ([10000, 20000, 30000, 50000, 60000, 100000, 150000, 300000, 0] as $i => $kc) {
    $vystup = sprintf('%s/%02d-poukaz-%s.pdf', $slozka, $i + 1, $kc > 0 ? $kc : 'jina-hodnota');
    file_put_contents($vystup, Poukazy\poukaz_pdf([
        'jazyk' => $jazyk,
        'hodnota_kc' => $kc,
        'kod' => 'RUCNE',
        'platnost_do' => new DateTimeImmutable('today'),
        'objednavka' => 0,
        'tisk' => true,
        'rucne' => true,
    ], $cache));
    echo $vystup, ' ', filesize($vystup), " B\n";
}
