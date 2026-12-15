<?php
/**
 * Jádro prodeje poukazů: nastavení, databáze, podpisy, kódy, QR platba, vstupy, limity.
 * Leží mimo public_html (~/domains/zlatnik-martin.cz/poukazy/), veřejné skripty v
 * public/api/poukazy/ jsou jen tenké vstupy. Vzor průběhu a stavového automatu: Spotart
 * (worker/objednavka.js, vydej.js, podpis.js), přepsáno do PHP pro Hostinger.
 */
declare(strict_types=1);

namespace Poukazy;

require_once __DIR__ . '/pdf.php';

const STAV_CEKA = 'ceka';
const STAV_ZAPLACENA = 'zaplacena';
const STAV_ZRUSENA = 'zrusena';

/** Abeceda kódu bez 0/O/1/I/L (Spotart vydej.js), 31 znaků, 6 míst = 887 mil. kombinací. */
const ABECEDA_KODU = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

/** @return array<string,mixed> */
function nastaveni(): array
{
    static $n = null;
    if ($n === null) {
        $n = json_decode((string) file_get_contents(KOREN . '/nastaveni.json'), true, 8, JSON_THROW_ON_ERROR);
    }
    return $n;
}

/** Tajemství a údaje mimo repo (config.php vedle lib/). Bez něj backend nefunguje (fail closed). */
function config(): array
{
    static $c = null;
    if ($c === null) {
        $soubor = KOREN . '/config.php';
        if (!is_file($soubor)) {
            throw new \RuntimeException('Chybí config.php');
        }
        $c = require $soubor;
        if (!is_array($c) || strlen((string) ($c['tajemstvi'] ?? '')) < 32) {
            throw new \RuntimeException('config.php: tajemstvi musí mít aspoň 32 znaků');
        }
    }
    return $c;
}

function ted(): \DateTimeImmutable
{
    return new \DateTimeImmutable('now', new \DateTimeZone('Europe/Prague'));
}

function data_dir(): string
{
    $d = KOREN . '/data';
    if (!is_dir($d)) {
        @mkdir($d, 0700, true);
    }
    return $d;
}

function db(): \PDO
{
    static $db = null;
    if ($db === null) {
        $db = new \PDO('sqlite:' . data_dir() . '/poukazy.sqlite', null, null, [
            \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
            \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
        ]);
        $db->exec('PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 5000;');
        migrace($db);
    }
    return $db;
}

/** Schéma podle Spotartu (migrations/0001_schema.sql) bez sloupců brány a měření. */
function migrace(\PDO $db): void
{
    $verze = (int) $db->query('PRAGMA user_version')->fetchColumn();
    if ($verze < 1) {
        $db->exec(<<<SQL
        CREATE TABLE objednavky (
          cislo INTEGER PRIMARY KEY AUTOINCREMENT,
          vytvoreno TEXT NOT NULL,
          jazyk TEXT NOT NULL CHECK (jazyk IN ('cs','en')),
          jmeno TEXT NOT NULL,
          email TEXT NOT NULL,
          telefon TEXT NOT NULL DEFAULT '',
          pro TEXT NOT NULL DEFAULT '',
          od TEXT NOT NULL DEFAULT '',
          vzkaz TEXT NOT NULL DEFAULT '',
          hodnota_kc INTEGER NOT NULL CHECK (hodnota_kc > 0),
          kusu INTEGER NOT NULL CHECK (kusu BETWEEN 1 AND 10),
          celkem_kc INTEGER NOT NULL,
          stav TEXT NOT NULL DEFAULT 'ceka' CHECK (stav IN ('ceka','zaplacena','zrusena')),
          zdroj TEXT NOT NULL DEFAULT 'web' CHECK (zdroj IN ('web','dilna')),
          doruceni TEXT NOT NULL DEFAULT 'email' CHECK (doruceni IN ('email','vyzvednuti')),
          zaplaceno_kdy TEXT,
          zruseno_kdy TEXT,
          predano_kdy TEXT,
          souhlas_vop_kdy TEXT NOT NULL,
          verze_vop TEXT NOT NULL,
          zkusebni INTEGER NOT NULL DEFAULT 0,
          anonymizovano INTEGER NOT NULL DEFAULT 0
        );
        -- Čísla objednávek od 1001 (zároveň variabilní symbol a číslo dokladu).
        INSERT INTO sqlite_sequence (name, seq) VALUES ('objednavky', 1000);
        CREATE TABLE poukazy (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          cislo_objednavky INTEGER NOT NULL REFERENCES objednavky(cislo),
          kus INTEGER NOT NULL,
          kod TEXT NOT NULL UNIQUE,
          hodnota_kc INTEGER NOT NULL,
          platnost_do TEXT NOT NULL,
          stav TEXT NOT NULL DEFAULT 'platny' CHECK (stav IN ('platny','uplatneny','zruseny')),
          uplatneno_kdy TEXT,
          poznamka TEXT NOT NULL DEFAULT '',
          UNIQUE (cislo_objednavky, kus)
        );
        CREATE TABLE udalosti (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          cislo_objednavky INTEGER,
          kdy TEXT NOT NULL,
          druh TEXT NOT NULL,
          data TEXT NOT NULL DEFAULT '{}'
        );
        -- Jedna zpráva daného druhu na objednávku (proti dvojímu odeslání při opakovaném kliknutí).
        CREATE TABLE posta (
          cislo_objednavky INTEGER NOT NULL,
          druh TEXT NOT NULL,
          kdy TEXT NOT NULL,
          ok INTEGER NOT NULL,
          chyba TEXT NOT NULL DEFAULT '',
          PRIMARY KEY (cislo_objednavky, druh)
        );
        CREATE TABLE odstoupeni (
          id INTEGER PRIMARY KEY AUTOINCREMENT,
          kdy TEXT NOT NULL,
          jazyk TEXT NOT NULL,
          jmeno TEXT NOT NULL,
          email TEXT NOT NULL,
          cislo TEXT NOT NULL,
          duvod TEXT NOT NULL DEFAULT '',
          klic TEXT NOT NULL UNIQUE
        );
        PRAGMA user_version = 1;
        SQL);
    }
}

function udalost(?int $cislo, string $druh, array $data = []): void
{
    try {
        db()->prepare('INSERT INTO udalosti (cislo_objednavky, kdy, druh, data) VALUES (?,?,?,?)')
            ->execute([$cislo, ted()->format(DATE_ATOM), $druh, json_encode($data, JSON_UNESCAPED_UNICODE)]);
    } catch (\Throwable) {
        // Záznam je pomocný, nesmí shodit hlavní cestu.
    }
}

/* --- podpisy odkazů (Spotart podpis.js: HMAC-SHA256 zkrácený na 16 B, base64url) --- */

function podpis(string $ucel, string $hodnota): string
{
    $mac = hash_hmac('sha256', $ucel . '|' . $hodnota, (string) config()['tajemstvi'], true);
    return rtrim(strtr(base64_encode(substr($mac, 0, 16)), '+/', '-_'), '=');
}

function over_podpis(string $ucel, string $hodnota, string $token): bool
{
    return $token !== '' && hash_equals(podpis($ucel, $hodnota), $token);
}

/* --- kódy a platnost --- */

function kod_poukazu(int $cislo): string
{
    $s = '';
    $n = strlen(ABECEDA_KODU);
    for ($i = 0; $i < 6; $i++) {
        $s .= ABECEDA_KODU[random_int(0, $n - 1)];
    }
    return $cislo . '-' . $s;
}

function platnost_do(\DateTimeImmutable $od): \DateTimeImmutable
{
    return $od->setTime(0, 0)->modify('+' . (int) nastaveni()['platnost_mesicu'] . ' months');
}

/** Hodnota poukazu: pevná z nabídky, nebo vlastní v mezích po krocích (vlastni = null: jen pevné). Cenu počítá jen server. */
function hodnota_ok(int $kc): bool
{
    $n = nastaveni();
    if (in_array($kc, $n['hodnoty'], true)) {
        return true;
    }
    $v = $n['vlastni'] ?? null;
    if (!is_array($v)) {
        return false;
    }
    return $kc >= $v['min'] && $kc <= $v['max'] && $kc % $v['krok'] === 0;
}

/* --- QR platba (SPAYD, standard ČBA „QR Platba“) --- */

function spayd_hodnota(string $s): string
{
    // Hvězdička odděluje pole, procento je escape znak; banky spolehlivěji čtou ASCII.
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: '';
    return str_replace(['%', '*'], ['%25', '%2A'], $ascii);
}

/** @return array{ucet:string, iban:string, castka:int, vs:string, zprava:string, spayd:string}|null */
function platebni_udaje(array $o): ?array
{
    $ucet = config()['ucet'] ?? [];
    $iban = preg_replace('/\s+/', '', (string) ($ucet['iban'] ?? ''));
    if ($iban === '' || !preg_match('/^CZ\d{22}$/', $iban)) {
        return null;
    }
    $vs = (string) $o['cislo'];
    $zprava = 'Darkovy poukaz ' . $vs;
    $casti = [
        'SPD*1.0',
        'ACC:' . $iban,
        'AM:' . number_format((int) $o['celkem_kc'], 2, '.', ''),
        'CC:CZK',
        'X-VS:' . $vs,
        'MSG:' . spayd_hodnota($zprava),
    ];
    if (!empty($ucet['prijemce'])) {
        $casti[] = 'RN:' . spayd_hodnota((string) $ucet['prijemce']);
    }
    return [
        'ucet' => (string) ($ucet['cislo'] ?? ''),
        'iban' => trim(chunk_split($iban, 4, ' ')),
        'castka' => (int) $o['celkem_kc'],
        'vs' => $vs,
        'zprava' => $zprava,
        'spayd' => implode('*', $casti),
    ];
}

/** QR jako data URI (SVG pro web, PNG pro e-mail, kde SVG klienti nezobrazí). php-qrcode 6: outputInterface. */
function qr_data_uri(string $data, string $format = 'svg'): string
{
    $volby = new \chillerlan\QRCode\QROptions([
        'outputInterface' => $format === 'png' ? \chillerlan\QRCode\Output\QRGdImagePNG::class : \chillerlan\QRCode\Output\QRMarkupSVG::class,
        'eccLevel' => \chillerlan\QRCode\Common\EccLevel::M,
        'scale' => 8,
        'quietzoneSize' => 2,
        'outputBase64' => true,
        'drawLightModules' => $format === 'png',
        'bgColor' => [255, 255, 255],
    ]);
    return (new \chillerlan\QRCode\QRCode($volby))->render($data);
}

/* --- vstupy --- */

/** Text z formuláře: bez řídicích znaků, emoji a symbolů, které písmo poukazu nemá. */
function cisty_text(mixed $v, int $max, bool $radky = false): ?string
{
    if (!is_string($v) && !is_int($v)) {
        return $v === null ? '' : null;
    }
    $s = (string) $v;
    if (!mb_check_encoding($s, 'UTF-8')) {
        return null;
    }
    $s = preg_replace($radky ? '/[^\P{C}\n]/u' : '/\p{C}/u', '', $s) ?? '';
    $s = preg_replace('/[\p{So}\p{Sk}\x{FE0F}\x{200D}]/u', '', $s) ?? '';
    $s = $radky ? preg_replace("/[ \t]+/u", ' ', $s) : preg_replace('/\s+/u', ' ', $s);
    $s = trim((string) $s);
    return mb_strlen($s) > $max ? null : $s;
}

/** @return array<string,mixed> */
function vstup(): array
{
    $typ = $_SERVER['CONTENT_TYPE'] ?? '';
    $delka = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($delka > 16384) {
        chyba('velikost', 'Požadavek je příliš velký.', 413);
    }
    if (str_starts_with($typ, 'application/json')) {
        $d = json_decode((string) file_get_contents('php://input'), true, 4);
        if (!is_array($d)) {
            chyba('nerozumime', 'Požadavku nerozumím.', 400);
        }
        return $d;
    }
    if (str_starts_with($typ, 'application/x-www-form-urlencoded') || $typ === '') {
        return $_POST;
    }
    chyba('format', 'Nepodporovaný formát požadavku.', 415);
}

/* --- odpovědi --- */

function hlavicky(): void
{
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: same-origin');
}

function json_out(array $data, int $kod = 200): never
{
    hlavicky();
    http_response_code($kod);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** JSON chce fetch ze stránky; formulář bez JavaScriptu čeká stránku nebo přesměrování (send.php). */
function chce_json(): bool
{
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'application/json');
}

/** Tvar chyby jako Spotart API.md: { stav, duvod, zprava, pole? }. Bez JS jednoduchá stránka s odkazem zpět. */
function chyba(string $duvod, string $zprava, int $kod, array $pole = []): never
{
    if (!chce_json() && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        hlavicky();
        http_response_code($kod);
        header('Content-Type: text/html; charset=utf-8');
        $zpet = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $web = rtrim((string) (config()['web'] ?? ''), '/');
        if ($zpet === '' || !str_starts_with($zpet, $web . '/')) {
            $zpet = '/poukazy/';
        }
        echo '<!doctype html><html lang="cs"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex"><title>' . e($zprava) . '</title></head>'
            . '<body style="font:16px/1.5 system-ui,sans-serif;max-width:40rem;margin:2rem auto;padding:0 1rem;background:#F1EEE5;color:#1E1B18">'
            . '<p role="alert"><strong>' . e($zprava) . '</strong></p>'
            . '<p><a href="' . e($zpet) . '">Zpět na formulář</a> · <a href="tel:+420774598181">+420 774 598 181</a></p></body></html>';
        exit;
    }
    $d = ['stav' => 'chyba', 'duvod' => $duvod, 'zprava' => $zprava];
    if ($pole) {
        $d['pole'] = $pole;
    }
    json_out($d, $kod);
}

/** Původ požadavku: Origin přesně, jinak Sec-Fetch-Site same-origin (send.php, Spotart). */
function puvod_ok(): bool
{
    $povolene = config()['puvody'] ?? [];
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '') {
        return in_array($origin, $povolene, true);
    }
    return in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '', ['same-origin', 'none'], true);
}

/** Otisk IP pro limity a záznam: IPv6 po /64, solené tajemstvím, bez uložení adresy. */
function ip_otisk(): string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    if (str_contains($ip, ':')) {
        $bin = @inet_pton($ip);
        $ip = $bin !== false ? bin2hex(substr($bin, 0, 8)) : $ip;
    }
    return substr(hash_hmac('sha256', $ip, 'ip|' . config()['tajemstvi']), 0, 24);
}

/** Klouzavý limit pod flock (send.php): nejvýš $max událostí za $okno sekund. */
function limit(string $klic, int $max, int $okno): bool
{
    $dir = data_dir() . '/limity';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }
    $f = @fopen($dir . '/' . preg_replace('/[^a-z0-9_-]/i', '', $klic), 'c+');
    if ($f === false) {
        return true;
    }
    flock($f, LOCK_EX);
    $casy = array_filter(array_map('intval', explode(',', (string) stream_get_contents($f))));
    $ted = time();
    $casy = array_values(array_filter($casy, static fn(int $t) => $t > $ted - $okno));
    $ok = count($casy) < $max;
    if ($ok) {
        $casy[] = $ted;
    }
    ftruncate($f, 0);
    rewind($f);
    fwrite($f, implode(',', $casy));
    flock($f, LOCK_UN);
    fclose($f);
    if (random_int(1, 100) === 1) {
        foreach (glob($dir . '/*') ?: [] as $g) {
            if (filemtime($g) < $ted - 86400) {
                @unlink($g);
            }
        }
    }
    return $ok;
}

/* --- objednávky --- */

/** @return array<string,mixed>|null */
function objednavka(int $cislo): ?array
{
    $q = db()->prepare('SELECT * FROM objednavky WHERE cislo = ?');
    $q->execute([$cislo]);
    $o = $q->fetch();
    return $o ?: null;
}

/** @return list<array<string,mixed>> */
function poukazy_objednavky(int $cislo): array
{
    $q = db()->prepare('SELECT * FROM poukazy WHERE cislo_objednavky = ? ORDER BY kus');
    $q->execute([$cislo]);
    return $q->fetchAll();
}

/** Objednávka čekající na převod je po lhůtě „po splatnosti“; vydat ji jde i tak (pozdní platba). */
function po_lhute(array $o): bool
{
    if ($o['stav'] !== STAV_CEKA) {
        return false;
    }
    $lhuta = new \DateTimeImmutable($o['vytvoreno']);
    return $lhuta->modify('+' . (int) nastaveni()['prevod_lhuta_dnu'] . ' days') < ted();
}

function odkaz(string $cesta, array $parametry = []): string
{
    $web = rtrim((string) (config()['web'] ?? 'https://www.zlatnik-martin.cz'), '/');
    return $web . $cesta . ($parametry ? '?' . http_build_query($parametry) : '');
}

function odkaz_platba(array $o): string
{
    $cesta = $o['jazyk'] === 'en' ? '/en/gift-vouchers/payment/' : '/poukazy/platba/';
    return odkaz($cesta, ['c' => $o['cislo'], 't' => podpis('stav', (string) $o['cislo'])]);
}

function odkaz_vydat(array $o): string
{
    return odkaz('/api/poukazy/vydat.php', ['c' => $o['cislo'], 't' => podpis('vydat', (string) $o['cislo'])]);
}

function odkaz_stazeni(string $kod): string
{
    return odkaz('/api/poukazy/poukaz.php', ['kod' => $kod]);
}

function odkaz_uplatnit(string $kod): string
{
    return odkaz('/api/poukazy/uplatnit.php', ['kod' => $kod, 't' => podpis('uplatnit', $kod)]);
}

/** Úklid po zásadách: nezaplacené objednávky po 365 dnech bez osobních údajů. Běží příležitostně. */
function uklid(): void
{
    if (random_int(1, 20) !== 1) {
        return;
    }
    $hranice = ted()->modify('-365 days')->format(DATE_ATOM);
    db()->prepare("UPDATE objednavky SET jmeno = '', email = '', telefon = '', pro = '', od = '', vzkaz = '', anonymizovano = 1
                   WHERE stav != 'zaplacena' AND anonymizovano = 0 AND vytvoreno < ?")->execute([$hranice]);
    db()->prepare("UPDATE udalosti SET data = '{}' WHERE kdy < ? AND druh LIKE 'limit%'")->execute([ted()->modify('-183 days')->format(DATE_ATOM)]);
}

/** Data pro PDF poukazu z řádku poukazu a objednávky. */
function data_pdf(array $p, array $o): array
{
    return [
        'jazyk' => $o['jazyk'],
        'hodnota_kc' => (int) $p['hodnota_kc'],
        'kod' => $p['kod'],
        'platnost_do' => new \DateTimeImmutable($p['platnost_do']),
        'pro' => $o['pro'],
        'od' => $o['od'],
        'vzkaz' => $o['vzkaz'],
        'objednavka' => (int) $o['cislo'],
        'zkusebni' => (bool) $o['zkusebni'],
    ];
}

function pdf_cache(): string
{
    $d = data_dir() . '/pdf-cache';
    if (!is_dir($d)) {
        @mkdir($d, 0700, true);
    }
    return $d;
}
