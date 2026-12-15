<?php
/**
 * Správa poukazů pro Martina: přihlášení heslem (hash v config.php), přehled objednávek,
 * „Platba připsána → vydat poukaz“, tisk poukazu k zalaminování, předání, uplatnění,
 * prodej přímo v dílně a ověření čísla poukazu. Každá změna je POST s CSRF tokenem;
 * odkazy z e-mailu jen otevírají stránku (skenery pošty klikají na GET).
 */
declare(strict_types=1);

namespace Poukazy;

require_once __DIR__ . '/api.php';

function sprava(): never
{
    hlavicky();
    header('Content-Security-Policy: default-src \'self\'; img-src \'self\' data:; style-src \'unsafe-inline\'; form-action \'self\'; frame-ancestors \'none\'');
    session_name('zm_sprava');
    session_set_cookie_params(['lifetime' => 30 * 86400, 'path' => '/api/poukazy/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Strict']);
    ini_set('session.gc_maxlifetime', (string) (30 * 86400));
    ini_set('session.save_path', data_dir());
    session_start();

    $akce = (string) ($_POST['akce'] ?? '');
    if ($akce === 'prihlasit') {
        if (!limit('login-' . ip_otisk(), 8, 900)) {
            stranka('Správa poukazů', '<p class="chyba">Příliš mnoho pokusů. Zkuste to za 15 minut.</p>' . formular_prihlaseni());
        }
        $hash = (string) (config()['sprava_heslo'] ?? '');
        if ($hash !== '' && password_verify((string) ($_POST['heslo'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION['ok'] = true;
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            udalost(null, 'sprava-prihlaseni', ['ip' => ip_otisk()]);
            presmeruj($_POST['zpet'] ?? '');
        }
        stranka('Správa poukazů', '<p class="chyba">Heslo nesedí.</p>' . formular_prihlaseni());
    }
    if (empty($_SESSION['ok'])) {
        stranka('Správa poukazů', formular_prihlaseni());
    }
    if ($akce === 'odhlasit') {
        $_SESSION = [];
        session_destroy();
        presmeruj('');
    }
    if ($akce !== '') {
        if (!hash_equals((string) ($_SESSION['csrf'] ?? ''), (string) ($_POST['csrf'] ?? ''))) {
            stranka('Správa poukazů', '<p class="chyba">Formulář vypršel, načtěte stránku znovu.</p>');
        }
        proved_akci($akce);
    }

    if (isset($_GET['tisk'])) {
        tisk((string) $_GET['tisk']);
    }
    if (isset($_GET['c'])) {
        detail((int) $_GET['c']);
    }
    if (isset($_GET['kod'])) {
        overit((string) $_GET['kod']);
    }
    if (isset($_GET['dilna'])) {
        stranka('Prodej v dílně', formular_dilna());
    }
    prehled();
}

function proved_akci(string $akce): never
{
    $cislo = (int) ($_POST['c'] ?? 0);
    $kod = strtoupper(trim((string) ($_POST['kod'] ?? '')));
    switch ($akce) {
        case 'vydat':
            $r = vydat_objednavku($cislo);
            $_SESSION['zprava'] = $r['ok'] ? ($r['posta'] ? 'Poukaz vydán a odeslán zákazníkovi.' : 'Poukaz vydán, e-mail se ale nepodařilo odeslat. Pošlete ho prosím ručně (tlačítko Tisk / PDF).')
                : 'Objednávku nešlo vydat (není ve stavu „čeká na platbu“).';
            udalost($cislo, 'sprava-vydat');
            presmeruj('?c=' . $cislo);
        case 'zrusit':
            db()->prepare("UPDATE objednavky SET stav = 'zrusena', zruseno_kdy = ? WHERE cislo = ? AND stav = 'ceka'")->execute([ted()->format(DATE_ATOM), $cislo]);
            udalost($cislo, 'sprava-zrusit');
            presmeruj('?c=' . $cislo);
        case 'predano':
            db()->prepare('UPDATE objednavky SET predano_kdy = ? WHERE cislo = ? AND predano_kdy IS NULL')->execute([ted()->format(DATE_ATOM), $cislo]);
            udalost($cislo, 'sprava-predano');
            presmeruj('?c=' . $cislo);
        case 'uplatnit':
            $poznamka = cisty_text($_POST['poznamka'] ?? '', 300) ?? '';
            $q = db()->prepare("UPDATE poukazy SET stav = 'uplatneny', uplatneno_kdy = ?, poznamka = ? WHERE kod = ? AND stav = 'platny'");
            $q->execute([ted()->format(DATE_ATOM), $poznamka, $kod]);
            $_SESSION['zprava'] = $q->rowCount() === 1 ? "Poukaz $kod je označený jako uplatněný." : "Poukaz $kod nešlo uplatnit.";
            udalost(null, 'sprava-uplatnit', ['kod' => $kod]);
            presmeruj('?kod=' . rawurlencode($kod));
        case 'zrusit-poukaz':
            db()->prepare("UPDATE poukazy SET stav = 'zruseny', poznamka = ? WHERE kod = ? AND stav = 'platny'")
                ->execute([cisty_text($_POST['poznamka'] ?? '', 300) ?? '', $kod]);
            udalost(null, 'sprava-zrusit-poukaz', ['kod' => $kod]);
            presmeruj('?kod=' . rawurlencode($kod));
        case 'dilna':
            $hodnota = filter_var($_POST['hodnota'] ?? null, FILTER_VALIDATE_INT);
            $kusu = filter_var($_POST['kusu'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
            if ($hodnota === false || $hodnota < 100 || $hodnota > 1000000 || $kusu === false) {
                stranka('Prodej v dílně', '<p class="chyba">Zkontrolujte hodnotu (100 až 1 000 000 Kč) a počet kusů.</p>' . formular_dilna());
            }
            $j = ($_POST['jazyk'] ?? 'cs') === 'en' ? 'en' : 'cs';
            $n = nastaveni();
            $c = vystavit_v_dilne($hodnota, $kusu, $j,
                cisty_text($_POST['pro'] ?? '', $n['jmeno_venovani_max']) ?? '',
                cisty_text($_POST['od'] ?? '', $n['jmeno_venovani_max']) ?? '',
                cisty_text($_POST['vzkaz'] ?? '', $n['vzkaz_max'], true) ?? '');
            $_SESSION['zprava'] = 'Poukaz vystaven. Vytiskněte ho tlačítkem Tisk.';
            presmeruj('?c=' . $c);
    }
    presmeruj('');
}

function prehled(): never
{
    $rows = db()->query('SELECT * FROM objednavky ORDER BY cislo DESC LIMIT 200')->fetchAll();
    $h = '<form method="get" class="radek"><input name="kod" placeholder="Číslo poukazu, např. 1001-K4T8P2" aria-label="Ověřit číslo poukazu" required> <button>Ověřit poukaz</button></form>'
        . '<p><a class="tlacitko" href="?dilna=1">Prodej v dílně: vystavit poukaz</a></p>'
        . '<table><thead><tr><th>Č.</th><th>Vytvořeno</th><th>Zákazník</th><th>Poukaz</th><th>Celkem</th><th>Doručení</th><th>Stav</th></tr></thead><tbody>';
    foreach ($rows as $o) {
        $h .= '<tr><td><a href="?c=' . $o['cislo'] . '">' . $o['cislo'] . '</a></td><td>' . e(datum_cas($o['vytvoreno'])) . '</td><td>'
            . e($o['zdroj'] === 'dilna' ? 'Prodej v dílně' : $o['jmeno']) . '</td><td>' . e($o['kusu'] . '× ' . castka((int) $o['hodnota_kc'], 'cs'))
            . '</td><td>' . e(castka((int) $o['celkem_kc'], 'cs')) . '</td><td>' . e(doruceni_text($o)) . '</td><td>' . stav_stitek($o) . '</td></tr>';
    }
    if (!$rows) {
        $h .= '<tr><td colspan="7">Zatím žádné objednávky.</td></tr>';
    }
    stranka('Správa poukazů', zprava_relace() . $h . '</tbody></table>');
}

function detail(int $cislo): never
{
    $o = objednavka($cislo);
    if (!$o) {
        stranka('Objednávka', '<p class="chyba">Objednávka ' . $cislo . ' neexistuje.</p>');
    }
    $h = zprava_relace();
    $h .= '<table class="udaje">'
        . radek('Stav', stav_stitek($o), true)
        . radek('Vytvořeno', datum_cas($o['vytvoreno']))
        . radek('Poukaz', $o['kusu'] . '× ' . castka((int) $o['hodnota_kc'], 'cs'))
        . radek('Celkem / variabilní symbol', castka((int) $o['celkem_kc'], 'cs') . ' / ' . $o['cislo'])
        . radek('Doručení', doruceni_text($o) . ($o['predano_kdy'] ? ' · předáno ' . datum_cas($o['predano_kdy']) : ''))
        . ($o['zdroj'] === 'web' ? radek('Zákazník', $o['jmeno'] . ' · ' . $o['email'] . ($o['telefon'] ? ' · ' . $o['telefon'] : '')) : '')
        . radek('Pro / od', trim($o['pro'] . ' / ' . $o['od'], ' /') ?: '–')
        . radek('Vzkaz', $o['vzkaz'] ?: '–')
        . '</table>';
    if ($o['stav'] === STAV_CEKA) {
        $h .= '<form method="post">' . csrf() . '<input type="hidden" name="c" value="' . $cislo . '">'
            . '<p>Až uvidíte na účtu platbu ' . e(castka((int) $o['celkem_kc'], 'cs')) . ' s variabilním symbolem <b>' . $cislo . '</b>:</p>'
            . '<button name="akce" value="vydat" class="hlavni">Platba připsána, vydat poukaz</button></form>'
            . '<form method="post" class="radek">' . csrf() . '<input type="hidden" name="c" value="' . $cislo . '">'
            . '<label class="pozn"><input type="checkbox" required style="width:auto"> Opravdu zrušit</label>'
            . '<button name="akce" value="zrusit" class="vedlejsi">Zrušit objednávku</button></form>';
    }
    $poukazy = poukazy_objednavky($cislo);
    if ($poukazy) {
        $h .= '<h2>Poukazy</h2><table><thead><tr><th>Číslo</th><th>Hodnota</th><th>Platí do</th><th>Stav</th><th></th></tr></thead><tbody>';
        foreach ($poukazy as $p) {
            $h .= '<tr><td><a href="?kod=' . e($p['kod']) . '">' . e($p['kod']) . '</a></td><td>' . e(castka((int) $p['hodnota_kc'], 'cs')) . '</td><td>'
                . e(datum(new \DateTimeImmutable($p['platnost_do']), 'cs')) . '</td><td>' . e(stav_poukazu($p)) . '</td><td>'
                . '<a href="?tisk=' . e($p['kod']) . '" target="_blank" rel="noopener">Tisk k zalaminování</a> · '
                . '<a href="' . e(odkaz_stazeni($p['kod'])) . '" target="_blank" rel="noopener">PDF</a></td></tr>';
        }
        $h .= '</tbody></table>';
        if ($o['doruceni'] === 'vyzvednuti' && !$o['predano_kdy'] && $o['stav'] === STAV_ZAPLACENA) {
            $h .= '<form method="post">' . csrf() . '<input type="hidden" name="c" value="' . $cislo . '"><button name="akce" value="predano">Tištěný poukaz předán</button></form>';
        }
    }
    stranka('Objednávka ' . $cislo, $h);
}

function overit(string $kod): never
{
    $kod = strtoupper(trim($kod));
    $q = db()->prepare('SELECT * FROM poukazy WHERE kod = ?');
    $q->execute([$kod]);
    $p = $q->fetch();
    $h = zprava_relace();
    if (!$p) {
        stranka('Ověření poukazu', $h . '<p class="chyba">Poukaz ' . e($kod) . ' v databázi není.</p><p><a href="?">Zpět</a></p>');
    }
    $prosly = $p['stav'] === 'platny' && $p['platnost_do'] < ted()->format('Y-m-d');
    $h .= '<table class="udaje">'
        . radek('Číslo', $p['kod'])
        . radek('Hodnota', castka((int) $p['hodnota_kc'], 'cs'))
        . radek('Platí do', datum(new \DateTimeImmutable($p['platnost_do']), 'cs') . ($prosly ? ' (platnost vypršela)' : ''))
        . radek('Stav', stav_poukazu($p) . ($p['uplatneno_kdy'] ? ' ' . datum_cas($p['uplatneno_kdy']) : ''))
        . ($p['poznamka'] ? radek('Poznámka', $p['poznamka']) : '')
        . radek('Objednávka', '<a href="?c=' . $p['cislo_objednavky'] . '">' . $p['cislo_objednavky'] . '</a>', true)
        . '</table>';
    if ($p['stav'] === 'platny') {
        $h .= '<form method="post">' . csrf() . '<input type="hidden" name="kod" value="' . e($p['kod']) . '">'
            . '<label>Poznámka (nepovinná, např. na co byl uplatněn)<br><input name="poznamka" maxlength="300"></label><br>'
            . '<button name="akce" value="uplatnit" class="hlavni">Uplatnit poukaz</button></form>'
            . '<form method="post" class="radek">' . csrf() . '<input type="hidden" name="kod" value="' . e($p['kod']) . '">'
            . '<input name="poznamka" maxlength="300" placeholder="Důvod zrušení (např. odstoupení)">'
            . '<label class="pozn"><input type="checkbox" required style="width:auto"> Opravdu zrušit</label>'
            . '<button name="akce" value="zrusit-poukaz" class="vedlejsi">Zrušit poukaz</button></form>';
    }
    stranka('Poukaz ' . $p['kod'], $h);
}

function tisk(string $kod): never
{
    $q = db()->prepare('SELECT * FROM poukazy WHERE kod = ?');
    $q->execute([strtoupper($kod)]);
    $p = $q->fetch();
    if (!$p) {
        http_response_code(404);
        exit('Poukaz neexistuje.');
    }
    $o = objednavka((int) $p['cislo_objednavky']);
    $pdf = poukaz_pdf(data_pdf($p, $o) + ['tisk' => true, 'dilna' => $o['zdroj'] === 'dilna'], pdf_cache());
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="poukaz-tisk-' . $p['kod'] . '.pdf"');
    echo $pdf;
    exit;
}

function formular_dilna(): string
{
    $n = nastaveni();
    return '<form method="post" class="sloupec">' . csrf()
        . '<label>Hodnota poukazu (Kč)<br><input name="hodnota" type="number" min="100" max="1000000" step="100" required value="' . (int) $n['vychozi'] . '"></label>'
        . '<label>Počet kusů<br><input name="kusu" type="number" min="1" max="10" value="1" required></label>'
        . '<label>Jazyk poukazu<br><select name="jazyk"><option value="cs">čeština</option><option value="en">angličtina</option></select></label>'
        . '<label>Pro koho (nepovinné)<br><input name="pro" maxlength="' . (int) $n['jmeno_venovani_max'] . '"></label>'
        . '<label>Od koho (nepovinné)<br><input name="od" maxlength="' . (int) $n['jmeno_venovani_max'] . '"></label>'
        . '<label>Vzkaz (nepovinné)<br><textarea name="vzkaz" maxlength="' . (int) $n['vzkaz_max'] . '" rows="3"></textarea></label>'
        . '<p class="pozn">Poukaz se uloží jako zaplacený (platba v dílně) a dostane jedinečné číslo. Pak ho vytisknete a zalaminujete.</p>'
        . '<button name="akce" value="dilna" class="hlavni">Vystavit poukaz</button></form>';
}

function formular_prihlaseni(): string
{
    return '<form method="post" class="sloupec"><input type="hidden" name="akce" value="prihlasit">'
        . '<input type="hidden" name="zpet" value="' . e((string) ($_SERVER['QUERY_STRING'] ?? '')) . '">'
        . '<label>Heslo<br><input type="password" name="heslo" autocomplete="current-password" required autofocus></label>'
        . '<button class="hlavni">Přihlásit</button></form>';
}

function csrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e((string) ($_SESSION['csrf'] ?? '')) . '">';
}

function presmeruj(string $dotaz): never
{
    $dotaz = ltrim($dotaz, '?');
    header('Location: sprava.php' . ($dotaz !== '' && preg_match('/^[a-z]+=[\w.%-]+(&[a-z]+=[\w.%-]+)*$/i', $dotaz) ? '?' . $dotaz : ''), true, 303);
    exit;
}

function zprava_relace(): string
{
    $z = (string) ($_SESSION['zprava'] ?? '');
    unset($_SESSION['zprava']);
    return $z !== '' ? '<p class="ok" role="status">' . e($z) . '</p>' : '';
}

function radek(string $k, string $v, bool $html = false): string
{
    return '<tr><th>' . e($k) . '</th><td>' . ($html ? $v : e($v)) . '</td></tr>';
}

function datum_cas(string $iso): string
{
    return (new \DateTimeImmutable($iso))->setTimezone(new \DateTimeZone('Europe/Prague'))->format('j. n. Y H:i');
}

function doruceni_text(array $o): string
{
    if ($o['zdroj'] === 'dilna') {
        return 'Prodej v dílně';
    }
    return $o['doruceni'] === 'vyzvednuti' ? 'Vyzvednutí v dílně + PDF' : 'PDF e-mailem';
}

function stav_stitek(array $o): string
{
    $stav = $o['stav'] === STAV_CEKA && po_lhute($o) ? 'po-lhute' : $o['stav'];
    [$text, $trida] = match ($stav) {
        'ceka' => ['Čeká na platbu', 'info'],
        'po-lhute' => ['Čeká na platbu, po lhůtě', 'varovani'],
        'zaplacena' => ['Zaplaceno, vydáno', 'ok'],
        'zrusena' => ['Zrušeno', 'chyba'],
        default => [$stav, 'info'],
    };
    return '<span class="stitek ' . $trida . '">' . e($text) . '</span>';
}

function stav_poukazu(array $p): string
{
    return match ($p['stav']) {
        'platny' => $p['platnost_do'] < ted()->format('Y-m-d') ? 'Prošlý' : 'Platný',
        'uplatneny' => 'Uplatněný',
        'zruseny' => 'Zrušený',
        default => $p['stav'],
    };
}

function stranka(string $nadpis, string $obsah): never
{
    $odhlasit = !empty($_SESSION['ok'])
        ? '<form method="post" class="odhlasit">' . csrf() . '<button name="akce" value="odhlasit" class="vedlejsi">Odhlásit</button></form>' : '';
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<meta name="robots" content="noindex,nofollow"><title>' . e($nadpis) . ' · Poukazy</title><style>'
        . 'body{margin:0;background:#F1EEE5;color:#1E1B18;font:16px/1.55 -apple-system,Segoe UI,Helvetica,Arial,sans-serif}'
        . 'main{max-width:960px;margin:0 auto;padding:24px 16px 64px}h1{font:400 28px/1.2 Georgia,serif;margin:8px 0 20px}h2{font:400 22px Georgia,serif;margin:28px 0 10px}'
        . 'a{color:#7B6529}table{width:100%;border-collapse:collapse;margin:12px 0;background:#fff}th,td{text-align:left;padding:10px 12px;border-bottom:1px solid #E5DFD6;font-size:15px;vertical-align:top}'
        . 'thead th{font-size:12px;letter-spacing:.1em;text-transform:uppercase;color:#6B665E}.udaje th{width:34%;color:#6B665E;font-weight:500}'
        . 'input,select,textarea{font:inherit;padding:10px 12px;border:1px solid #CFC6B8;border-radius:2px;background:#fff;width:100%;max-width:420px;box-sizing:border-box}'
        . 'button,.tlacitko{font:inherit;font-size:14px;letter-spacing:.06em;padding:11px 20px;border-radius:999px;border:1px solid #1E1B18;background:#fff;color:#1E1B18;cursor:pointer;text-decoration:none;display:inline-block;margin:6px 6px 6px 0}'
        . '.hlavni{background:#1E1B18;color:#FAFBF8}.vedlejsi{border-color:#CFC6B8}.sloupec{display:grid;gap:14px;max-width:440px}.radek{display:flex;gap:8px;flex-wrap:wrap}.radek input{flex:1}'
        . '.stitek{font-size:13px;padding:3px 10px;border-radius:999px;background:#E7E1D6}.stitek.ok{background:#DCE8DF;color:#2F4D3C}.stitek.chyba{background:#F3DCD7;color:#8A2F22}.stitek.varovani{background:#F3E7C9;color:#6B5418}'
        . '.chyba{color:#B64536}.ok{background:#DCE8DF;padding:10px 14px}.pozn{color:#5F5A54;font-size:14px}.odhlasit{float:right}header{display:flex;justify-content:space-between;align-items:center}'
        . '@media(max-width:640px){table,thead,tbody,tr,th,td{display:block}thead{display:none}td{border:0;padding:4px 12px}tr{border-bottom:1px solid #E5DFD6;padding:8px 0}}'
        . '</style></head><body><main><header><a href="sprava.php">Poukazy · Martin Ševr</a>' . $odhlasit . '</header><h1>' . e($nadpis) . '</h1>'
        . $obsah . '</main></body></html>';
    exit;
}
