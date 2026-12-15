<?php
// Vydání objednávky po připsání platby z příkazové řádky (totéž jako „Platba připsána, vydat poukaz“ ve správě).
// php nastroje/vydat.php <číslo objednávky>
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../lib/api.php';

$cislo = (int) ($argv[1] ?? 0);
if ($cislo <= 0) {
    fwrite(STDERR, "Použití: php nastroje/vydat.php <číslo objednávky>\n");
    exit(1);
}
$r = Poukazy\vydat_objednavku($cislo);
Poukazy\udalost($cislo, 'cli-vydat');
if (!$r['ok']) {
    fwrite(STDERR, "Objednávku $cislo nešlo vydat (není ve stavu „čeká na platbu“).\n");
    exit(1);
}
echo 'Vydáno: ' . implode(', ', array_map(static fn ($p) => $p['kod'], $r['poukazy'])) . ($r['posta'] ? ', e-mail odešel.' : ', e-mail se NEPODAŘILO odeslat.') . "\n";
