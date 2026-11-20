<?php
// Tenký vstup: logika, data a knihovny leží mimo public_html v ~/domains/zlatnik-martin.cz/poukazy/
// (o úroveň nad webem, vedle form-log). Lokálně ji určuje proměnná prostředí POUKAZY_ROOT.
declare(strict_types=1);

$koren = getenv('POUKAZY_ROOT') ?: dirname(__DIR__, 3) . '/poukazy';
if (!is_file($koren . '/vendor/autoload.php')) {
    http_response_code(503);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    exit('{"stav":"chyba","duvod":"vypadek","zprava":"Prodej poukazů se právě připravuje. Zavolejte prosím na +420 774 598 181."}');
}
require $koren . '/vendor/autoload.php';
require $koren . '/lib/sprava.php';
