<?php
/**
 * Veřejné API poukazů. Kontrakt (pole, kódy chyb) podle Spotartu worker/API.md:
 * JSON i urlencoded, chyba = { stav: "chyba", duvod, zprava, pole? }.
 */
declare(strict_types=1);

namespace Poukazy;

require_once __DIR__ . '/app.php';
require_once __DIR__ . '/posta.php';

function zprava(string $jazyk, string $cs, string $en): string
{
    return $jazyk === 'en' ? $en : $cs;
}

/** POST /api/poukazy/objednavka.php — založení objednávky s platbou převodem. */
function api_objednavka(): never
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        chyba('metoda', 'Method not allowed.', 405);
    }
    if (!puvod_ok()) {
        chyba('cizi-puvod', 'Neplatný původ požadavku.', 403);
    }
    $d = vstup();
    $j = ($d['jazyk'] ?? 'cs') === 'en' ? 'en' : 'cs';

    // Honeypot: vyplněné skryté pole = bot. Odpověď vypadá jako úspěch, nic se neuloží.
    if (trim((string) ($d['web'] ?? '')) !== '') {
        udalost(null, 'honeypot');
        json_out(['stav' => 'ok', 'cislo' => 0, 'presmerovani' => $j === 'en' ? '/en/gift-vouchers/' : '/poukazy/']);
    }
    if (!limit('obj-' . ip_otisk(), 5, 600)) {
        header('Retry-After: 600');
        chyba('strop-pozadavku', zprava($j, 'Odeslali jste několik objednávek za sebou. Zkuste to prosím za pár minut, nebo zavolejte na +420 774 598 181.',
            'You have sent several orders in a row. Please try again in a few minutes, or call +420 774 598 181.'), 429);
    }

    $n = nastaveni();
    $pole = [];
    $hodnota = filter_var($d['hodnota'] ?? null, FILTER_VALIDATE_INT);
    if ($hodnota === false || !hodnota_ok($hodnota)) {
        $pole[] = 'hodnota';
    }
    $kusu = filter_var($d['kusu'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $n['kusy_max']]]);
    if ($kusu === false) {
        $pole[] = 'kusu';
    }
    if ($hodnota !== false && $kusu !== false && $hodnota * $kusu > $n['celkem_max']) {
        $pole[] = 'kusu';
    }
    $jmeno = cisty_text($d['jmeno'] ?? '', 120);
    if ($jmeno === null || mb_strlen($jmeno) < 2 || !preg_match('/\p{L}.*\p{L}/u', $jmeno)) {
        $pole[] = 'jmeno';
    }
    $email = trim((string) ($d['email'] ?? ''));
    if (strlen($email) > 200 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pole[] = 'email';
    }
    $telefon = cisty_text($d['telefon'] ?? '', 40);
    if ($telefon === null || ($telefon !== '' && !preg_match('/^\+?[\d ]{9,20}$/', $telefon))) {
        $pole[] = 'telefon';
    }
    $pro = cisty_text($d['pro'] ?? '', $n['jmeno_venovani_max']);
    $od = cisty_text($d['od'] ?? '', $n['jmeno_venovani_max']);
    $vzkaz = cisty_text($d['vzkaz'] ?? '', $n['vzkaz_max'], true);
    foreach (['pro' => $pro, 'od' => $od, 'vzkaz' => $vzkaz] as $k => $v) {
        if ($v === null) {
            $pole[] = $k;
        }
    }
    $doruceni = ($d['doruceni'] ?? 'email') === 'vyzvednuti' ? 'vyzvednuti' : 'email';
    if (!in_array((string) ($d['souhlas'] ?? ''), ['1', 'on', 'true'], true) && ($d['souhlas'] ?? null) !== true) {
        $pole[] = 'souhlas';
    }
    if ($pole) {
        chyba('validace', zprava($j, 'Zkontrolujte prosím označená pole.', 'Please check the highlighted fields.'), 422, array_values(array_unique($pole)));
    }

    $ted = ted();
    $zkusebni = !empty(config()['zkusebni']) ? 1 : 0;
    try {
        $db = db();
        $db->prepare('INSERT INTO objednavky (vytvoreno, jazyk, jmeno, email, telefon, pro, od, vzkaz, hodnota_kc, kusu, celkem_kc,
                      doruceni, souhlas_vop_kdy, verze_vop, zkusebni) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$ted->format(DATE_ATOM), $j, $jmeno, $email, (string) $telefon, (string) $pro, (string) $od, (string) $vzkaz,
                $hodnota, $kusu, $hodnota * $kusu, $doruceni, $ted->format(DATE_ATOM), (string) (config()['verze_vop'] ?? '2026-11'), $zkusebni]);
        $cislo = (int) $db->lastInsertId();
        udalost($cislo, 'objednavka', ['ip' => ip_otisk(), 'celkem' => $hodnota * $kusu]);
    } catch (\Throwable $e) {
        header('Retry-After: 60');
        chyba('vypadek', zprava($j, 'Objednávku se nepodařilo uložit. Zkuste to prosím za chvíli, nebo zavolejte na +420 774 598 181.',
            'The order could not be saved. Please try again shortly, or call +420 774 598 181.'), 503);
    }

    $o = objednavka($cislo);
    // Pošta nesmí shodit objednávku: zákazník má platební údaje i na stránce platby.
    try {
        posli_jednou($cislo, 'pokyny', fn() => mail_pokyny_k_platbe($o));
        posli_jednou($cislo, 'majitel-nova', fn() => mail_majiteli_nova($o));
    } catch (\Throwable $e) {
        udalost($cislo, 'posta-vyjimka', ['chyba' => $e->getMessage()]);
    }
    uklid();

    $t = podpis('stav', (string) $cislo);
    $kam = ($j === 'en' ? '/en/gift-vouchers/payment/' : '/poukazy/platba/') . '?c=' . $cislo . '&t=' . $t;
    if (!chce_json()) {
        hlavicky();
        header('Location: ' . $kam, true, 303);
        exit;
    }
    json_out([
        'stav' => 'ok',
        'cislo' => $cislo,
        'token' => $t,
        'presmerovani' => $kam,
    ]);
}

/** GET /api/poukazy/stav.php?c=&t= — stav objednávky a platební údaje pro stránku platby. */
function api_stav(): never
{
    $cislo = filter_var($_GET['c'] ?? null, FILTER_VALIDATE_INT);
    $t = (string) ($_GET['t'] ?? '');
    if (!limit('stav-' . ip_otisk(), 60, 600)) {
        header('Retry-After: 600');
        chyba('strop-pozadavku', 'Příliš mnoho požadavků.', 429);
    }
    if ($cislo === false || !over_podpis('stav', (string) $cislo, $t)) {
        chyba('neexistuje', 'Objednávku tu nevidím.', 404);
    }
    $o = objednavka($cislo);
    if (!$o || $o['anonymizovano']) {
        chyba('neexistuje', 'Objednávku tu nevidím.', 404);
    }
    $stav = $o['stav'] === STAV_CEKA && po_lhute($o) ? 'po-lhute' : $o['stav'];
    $vystup = [
        'stav' => $stav,
        'cislo' => (int) $o['cislo'],
        'jazyk' => $o['jazyk'],
        'celkem_kc' => (int) $o['celkem_kc'],
        'hodnota_kc' => (int) $o['hodnota_kc'],
        'kusu' => (int) $o['kusu'],
        'doruceni' => $o['doruceni'],
        'email' => maska_emailu($o['email']),
        'lhuta_do' => (new \DateTimeImmutable($o['vytvoreno']))->modify('+' . (int) nastaveni()['prevod_lhuta_dnu'] . ' days')->format('Y-m-d'),
    ];
    if ($o['stav'] === STAV_CEKA) {
        $pu = platebni_udaje($o);
        if ($pu) {
            $vystup['platba'] = [
                'ucet' => $pu['ucet'], 'iban' => $pu['iban'], 'castka' => $pu['castka'], 'vs' => $pu['vs'],
                'zprava' => $pu['zprava'], 'qr' => qr_data_uri($pu['spayd'], 'svg'),
            ];
        }
    }
    if ($o['stav'] === STAV_ZAPLACENA) {
        $vystup['poukazy'] = array_map(static fn($p) => ['kod' => $p['kod'], 'odkaz' => odkaz_stazeni($p['kod'])],
            array_values(array_filter(poukazy_objednavky($cislo), static fn($p) => $p['stav'] !== 'zruseny')));
    }
    json_out($vystup);
}

function maska_emailu(string $email): string
{
    [$jmeno, $domena] = array_pad(explode('@', $email, 2), 2, '');
    if ($domena === '') {
        return '';
    }
    return mb_substr($jmeno, 0, 2) . str_repeat('•', max(1, min(6, mb_strlen($jmeno) - 2))) . '@' . $domena;
}

/** GET /api/poukazy/poukaz.php?kod= — PDF poukazu. Neplatný i zrušený kód = stejná 404 (Spotart stazeni.js). */
function api_stazeni(): never
{
    $kod = strtoupper(trim((string) ($_GET['kod'] ?? '')));
    if (!limit('pdf-' . ip_otisk(), 20, 600)) {
        header('Retry-After: 600');
        hlavicky();
        http_response_code(429);
        exit('Příliš mnoho požadavků. Zkuste to prosím za chvíli.');
    }
    $p = null;
    if (preg_match('/^\d{4,7}-[' . ABECEDA_KODU . ']{6}$/', $kod)) {
        $q = db()->prepare("SELECT p.*, o.jazyk FROM poukazy p JOIN objednavky o ON o.cislo = p.cislo_objednavky WHERE p.kod = ? AND p.stav != 'zruseny'");
        $q->execute([$kod]);
        $p = $q->fetch() ?: null;
    }
    if (!$p) {
        hlavicky();
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Poukaz s tímto číslem tu nevidím.');
    }
    $o = objednavka((int) $p['cislo_objednavky']);
    $pdf = poukaz_pdf(data_pdf($p, $o) + ['dilna' => $o['zdroj'] === 'dilna'], pdf_cache());
    hlavicky();
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="poukaz-' . $p['kod'] . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}

/**
 * Vydání poukazů po zaplacení: jediná cesta (správa). Přepnutí ceka → zaplacena je
 * podmíněné (`WHERE stav = 'ceka'`), poukazy vznikne jen běh, který stav opravdu změnil
 * (Spotart vydej.js). Opakované kliknutí nic nezdvojí, e-mail odejde nejvýš jednou.
 *
 * @return array{ok:bool, poukazy:list<array<string,mixed>>, posta:bool}
 */
function vydat_objednavku(int $cislo): array
{
    $db = db();
    $db->beginTransaction();
    $ted = ted();
    $zmena = $db->prepare("UPDATE objednavky SET stav = 'zaplacena', zaplaceno_kdy = ? WHERE cislo = ? AND stav = 'ceka'");
    $zmena->execute([$ted->format(DATE_ATOM), $cislo]);
    if ($zmena->rowCount() === 1) {
        $o = objednavka($cislo);
        $do = platnost_do($ted)->format('Y-m-d');
        $vloz = $db->prepare('INSERT INTO poukazy (cislo_objednavky, kus, kod, hodnota_kc, platnost_do) VALUES (?,?,?,?,?)');
        for ($kus = 1; $kus <= (int) $o['kusu']; $kus++) {
            for ($pokus = 0; ; $pokus++) {
                try {
                    $vloz->execute([$cislo, $kus, kod_poukazu($cislo), (int) $o['hodnota_kc'], $do]);
                    break;
                } catch (\PDOException $e) {
                    if ($pokus > 5) {
                        throw $e;
                    }
                }
            }
        }
        udalost($cislo, 'vydano');
    }
    $db->commit();
    $o = objednavka($cislo);
    $poukazy = poukazy_objednavky($cislo);
    if (!$o || $o['stav'] !== STAV_ZAPLACENA) {
        return ['ok' => false, 'poukazy' => [], 'posta' => false];
    }
    $posta = true;
    if ($o['email'] !== '') {
        try {
            $posta = posli_jednou($cislo, 'poukaz', fn() => mail_poukaz($o, $poukazy));
        } catch (\Throwable $e) {
            udalost($cislo, 'posta-vyjimka', ['chyba' => $e->getMessage()]);
            $posta = false;
        }
    }
    return ['ok' => true, 'poukazy' => $poukazy, 'posta' => $posta];
}

/** Poukaz vystavený přímo v dílně (prodej na místě): objednávka zdroje „dilna“, rovnou zaplacená. */
function vystavit_v_dilne(int $hodnota, int $kusu, string $jazyk, string $pro, string $od, string $vzkaz): int
{
    $ted = ted();
    $db = db();
    $db->prepare("INSERT INTO objednavky (vytvoreno, jazyk, jmeno, email, pro, od, vzkaz, hodnota_kc, kusu, celkem_kc, zdroj, doruceni,
                  souhlas_vop_kdy, verze_vop, zkusebni) VALUES (?,?,?,?,?,?,?,?,?,?, 'dilna', 'vyzvednuti', ?, ?, ?)")
        ->execute([$ted->format(DATE_ATOM), $jazyk, 'Prodej v dílně', '', $pro, $od, $vzkaz, $hodnota, $kusu, $hodnota * $kusu,
            $ted->format(DATE_ATOM), 'dilna', !empty(config()['zkusebni']) ? 1 : 0]);
    $cislo = (int) $db->lastInsertId();
    vydat_objednavku($cislo);
    return $cislo;
}

/** POST /api/poukazy/odstoupeni.php — online odstoupení od smlouvy (§ 1830a OZ, od 1. 1. 2027). */
function api_odstoupeni(): never
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        header('Allow: POST');
        chyba('metoda', 'Method not allowed.', 405);
    }
    if (!puvod_ok()) {
        chyba('cizi-puvod', 'Neplatný původ požadavku.', 403);
    }
    $d = vstup();
    $j = ($d['jazyk'] ?? 'cs') === 'en' ? 'en' : 'cs';
    if (trim((string) ($d['web'] ?? '')) !== '') {
        json_out(['stav' => 'ok']);
    }
    if (!limit('ods-' . ip_otisk(), 5, 3600)) {
        chyba('strop-pozadavku', zprava($j, 'Příliš mnoho pokusů. Zkuste to prosím později.', 'Too many attempts. Please try again later.'), 429);
    }
    $pole = [];
    $jmeno = cisty_text($d['jmeno'] ?? '', 150);
    if ($jmeno === null || mb_strlen($jmeno) < 2) $pole[] = 'jmeno';
    $email = trim((string) ($d['email'] ?? ''));
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) $pole[] = 'email';
    $cislo = cisty_text($d['cislo'] ?? '', 200);
    if ($cislo === null || $cislo === '') $pole[] = 'cislo';
    $duvod = cisty_text($d['duvod'] ?? '', 2000, true);
    if ($duvod === null) $pole[] = 'duvod';
    $klic = (string) ($d['klic'] ?? '');
    if (!preg_match('/^[0-9a-f-]{36}$/', $klic)) $klic = bin2hex(random_bytes(18));
    if ($pole) {
        chyba('validace', zprava($j, 'Zkontrolujte prosím označená pole.', 'Please check the highlighted fields.'), 422, $pole);
    }
    $kdy = ted();
    $q = db()->prepare('INSERT OR IGNORE INTO odstoupeni (kdy, jazyk, jmeno, email, cislo, duvod, klic) VALUES (?,?,?,?,?,?,?)');
    $q->execute([$kdy->format(DATE_ATOM), $j, $jmeno, $email, $cislo, (string) $duvod, $klic]);
    $nove = $q->rowCount() === 1;
    if ($nove) {
        $cas = $kdy->format('j. n. Y H:i');
        $textZak = zprava($j,
            "Dobrý den,\n\npotvrzuji, že jsem $cas přijal vaše odstoupení od smlouvy (objednávka nebo poukaz: $cislo). Peníze vrátím do 14 dnů stejnou cestou, jakou jste platili, a ozvu se vám.\n\nMartin Ševr\n+420 774 598 181",
            "Hello,\n\nI confirm that on $cas I received your withdrawal from the contract (order or voucher: $cislo). I will refund the payment within 14 days by the same method you used and will be in touch.\n\nMartin Ševr\n+420 774 598 181");
        $nadpis = zprava($j, 'Odstoupení od smlouvy přijato', 'Withdrawal received');
        @posli($email, $nadpis, $textZak, e_html($nadpis, e_odstavec(nl2br(e($textZak))), $j));
        $majitel = (string) (config()['posta']['majitel'] ?? '');
        if ($majitel !== '') {
            $t = "Zákazník odstoupil od smlouvy ($cas).\n\nJméno: $jmeno\nE-mail: $email\nObjednávka / poukaz: $cislo\nDůvod: " . ($duvod ?: '–')
                . "\n\nVraťte prosím peníze do 14 dnů a poukaz zrušte ve správě.";
            @posli($majitel, 'Odstoupení od smlouvy: ' . $cislo, $t, e_html('Odstoupení od smlouvy', e_odstavec(nl2br(e($t))), 'cs'), [], [], $email);
        }
    }
    json_out(['stav' => 'ok', 'prijato' => $kdy->format(DATE_ATOM)]);
}
