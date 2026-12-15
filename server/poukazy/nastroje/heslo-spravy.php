<?php
// Heslo do správy poukazů: php nastroje/heslo-spravy.php
// Zeptá se na heslo (nezobrazuje ho), zapíše do config.php jen jeho hash. Přes SSH spouštět s `ssh -t`.
declare(strict_types=1);

$config = dirname(__DIR__) . '/config.php';
if (!is_file($config) || !is_writable($config)) {
    fwrite(STDERR, "Chybí config.php, nebo do něj nejde zapisovat.\n");
    exit(1);
}

function skryte(string $vyzva): string
{
    fwrite(STDOUT, $vyzva);
    system('stty -echo 2>/dev/null');
    $radek = fgets(STDIN);
    system('stty echo 2>/dev/null');
    fwrite(STDOUT, "\n");
    return rtrim((string) $radek, "\r\n");
}

$heslo = skryte('Nové heslo do správy (aspoň 12 znaků): ');
if (mb_strlen($heslo) < 12) {
    fwrite(STDERR, "Heslo je kratší než 12 znaků, nic jsem nezměnil.\n");
    exit(1);
}
if (skryte('Heslo znovu: ') !== $heslo) {
    fwrite(STDERR, "Hesla se neshodují, nic jsem nezměnil.\n");
    exit(1);
}

$obsah = (string) file_get_contents($config);
$hash = password_hash($heslo, PASSWORD_DEFAULT);
$novy = preg_replace_callback(
    "/'sprava_heslo'\\s*=>\\s*'[^']*'/",
    static fn () => "'sprava_heslo' => " . var_export($hash, true),
    $obsah,
    1,
    $pocet
);
if ($novy === null || $pocet !== 1) {
    fwrite(STDERR, "V config.php jsem nenašel řádek 'sprava_heslo', nic jsem nezměnil.\n");
    exit(1);
}
file_put_contents($config, $novy, LOCK_EX);
chmod($config, 0600);
echo "Heslo do správy je nastavené.\n";
