<?php
// Hesla do config.php bez zobrazení: php nastroje/heslo.php sprava|smtp
// Hostinger má v PHP zakázané system(), skrytí psaní proto zajistí shell:
//   ssh -t … 'cd ~/domains/zlatnik-martin.cz/poukazy && stty -echo; php nastroje/heslo.php smtp; stty echo'
//   sprava = heslo Martina do /api/poukazy/sprava.php, ukládá se jen hash
//   smtp   = heslo schránky poukazy@zlatnik-martin.cz pro odesílání s podpisem DKIM; po uložení ověří přihlášení
declare(strict_types=1);

$druh = $argv[1] ?? '';
if (!in_array($druh, ['sprava', 'smtp'], true)) {
    fwrite(STDERR, "Použití: php nastroje/heslo.php sprava|smtp\n");
    exit(1);
}
$config = dirname(__DIR__) . '/config.php';
if (!is_file($config) || !is_writable($config)) {
    fwrite(STDERR, "Chybí config.php, nebo do něj nejde zapisovat.\n");
    exit(1);
}

function skryte(string $vyzva): string
{
    fwrite(STDOUT, $vyzva);
    $stty = function_exists('system');
    if ($stty) {
        system('stty -echo 2>/dev/null');
    }
    $radek = fgets(STDIN);
    if ($stty) {
        system('stty echo 2>/dev/null');
    }
    fwrite(STDOUT, "\n");
    return rtrim((string) $radek, "\r\n");
}

$klic = $druh === 'sprava' ? 'sprava_heslo' : 'smtp_heslo';
$heslo = skryte($druh === 'sprava' ? 'Nové heslo do správy poukazů (aspoň 12 znaků): ' : 'Heslo schránky poukazy@zlatnik-martin.cz: ');
if ($druh === 'sprava' && mb_strlen($heslo) < 12) {
    fwrite(STDERR, "Heslo je kratší než 12 znaků, nic jsem nezměnil.\n");
    exit(1);
}
if ($heslo === '' || skryte('Heslo znovu: ') !== $heslo) {
    fwrite(STDERR, "Hesla se neshodují nebo jsou prázdná, nic jsem nezměnil.\n");
    exit(1);
}

$obsah = (string) file_get_contents($config);
$hodnota = $druh === 'sprava' ? password_hash($heslo, PASSWORD_DEFAULT) : $heslo;
$novy = preg_replace_callback(
    "/'" . $klic . "'\\s*=>\\s*'(?:[^'\\\\]|\\\\.)*'/",
    static fn () => "'" . $klic . "' => " . var_export($hodnota, true),
    $obsah,
    1,
    $pocet
);
if ($novy === null || $pocet !== 1) {
    fwrite(STDERR, "V config.php chybí řádek '$klic' => '', nic jsem nezměnil.\n");
    exit(1);
}
file_put_contents($config, $novy, LOCK_EX);
chmod($config, 0600);

if ($druh === 'sprava') {
    echo "Heslo do správy je nastavené.\n";
    exit(0);
}
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../lib/api.php';
$smtp = Poukazy\config()['smtp'] ?? null;
if (!is_array($smtp)) {
    echo "Heslo je uložené, ale v config.php chybí 'smtp' => [host, port, uzivatel].\n";
    exit(1);
}
echo Poukazy\smtp($smtp, $heslo) ? "Heslo uložené, přihlášení k SMTP funguje.\n" : "Heslo uložené, ale SMTP přihlášení selhalo. Zkontrolujte heslo schránky.\n";
