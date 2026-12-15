<?php
// Zkušební objednávka na libovolnou částku (např. 1 Kč na ověření účtu a celé cesty platby).
// php nastroje/zkusebni-objednavka.php <e-mail> [částka=1] [jméno=Zkušební objednávka]
// Projde stejnou cestou jako objednávka z webu: uloží se, odejdou pokyny k platbě a oznámení majiteli.
declare(strict_types=1);
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../lib/api.php';

$email = (string) ($argv[1] ?? '');
$castka = (int) ($argv[2] ?? 1);
$jmeno = (string) ($argv[3] ?? 'Zkušební objednávka');
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $castka < 1) {
    fwrite(STDERR, "Použití: php nastroje/zkusebni-objednavka.php <e-mail> [částka] [jméno]\n");
    exit(1);
}
$ted = Poukazy\ted();
$db = Poukazy\db();
$db->prepare('INSERT INTO objednavky (vytvoreno, jazyk, jmeno, email, telefon, pro, od, vzkaz, hodnota_kc, kusu, celkem_kc,
              doruceni, souhlas_vop_kdy, verze_vop, zkusebni) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
    ->execute([$ted->format(DATE_ATOM), 'cs', $jmeno, $email, '', 'Test', '', 'Zkušební objednávka', $castka, 1, $castka, 'email',
        $ted->format(DATE_ATOM), (string) (Poukazy\config()['verze_vop'] ?? '2026-12'), !empty(Poukazy\config()['zkusebni']) ? 1 : 0]);
$cislo = (int) $db->lastInsertId();
Poukazy\udalost($cislo, 'objednavka', ['zdroj' => 'cli-zkusebni', 'celkem' => $castka]);
$o = Poukazy\objednavka($cislo);
$pokyny = Poukazy\posli_jednou($cislo, 'pokyny', fn() => Poukazy\mail_pokyny_k_platbe($o));
$majitel = Poukazy\posli_jednou($cislo, 'majitel-nova', fn() => Poukazy\mail_majiteli_nova($o));
echo "Objednávka $cislo na $castka Kč, VS $cislo.\n";
echo 'Pokyny k platbě: ' . ($pokyny ? 'odešly' : 'NEODEŠLY') . ', oznámení majiteli: ' . ($majitel ? 'odešlo' : 'NEODEŠLO') . "\n";
echo 'Stránka platby: ' . rtrim((string) Poukazy\config()['web'], '/') . '/poukazy/platba/?c=' . $cislo . '&t=' . Poukazy\podpis('stav', (string) $cislo) . "\n";
