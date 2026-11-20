<?php
/**
 * PDF dárkového poukazu (Dompdf). Formát jako Spotart a Talisman: A4 se přehne
 * napůl na A5 na šířku. Horní polovina je líc, dolní jak poukaz uplatnit.
 * Přehyb (148,5 mm) se nekreslí, karty drží 12 mm od hran své poloviny.
 *
 * Písma jsou webová WOFF2 převedená na TTF (`pisma/`): Playfair Display (OFL),
 * General Sans (ITF Free Font License, vkládání do dokumentů povoleno).
 * Datum nákupu na poukazu ani v metadatech není.
 */
declare(strict_types=1);

namespace Poukazy;

use Dompdf\Dompdf;
use Dompdf\Options;

const KOREN = __DIR__ . '/..';
/** Strop vzkazu ve formuláři i na serveru. */
const VZKAZ_MAX = 200;
/** Do kolika znaků se vzkaz vejde na líc (2 řádky Playfair 10,5 pt na 82 mm, ověřeno vzorkem). */
const VZKAZ_NA_LIC = 90;

function e(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** Česká sazba: jednopísmenné předložky a číslo s jednotkou drží pohromadě. */
function typo(string $s): string
{
    $s = preg_replace('/(?<=^|[\s(„])([KkSsVvZzOoUuAaIi])\s+(?=\S)/u', "$1\u{00A0}", $s) ?? $s;
    $s = preg_replace('/(\d)\s(?=\d{3}(?!\d))/u', "$1\u{00A0}", $s) ?? $s;
    $s = preg_replace('/(\d)\s+(?=Kč)/u', "$1\u{00A0}", $s) ?? $s;
    return preg_replace('/(\d{1,2}\.)\s(\d{1,2}\.)/u', "$1\u{00A0}$2", $s) ?? $s;
}

function castka(int $kc, string $jazyk): string
{
    $n = number_format($kc, 0, ',', "\u{00A0}");
    return $jazyk === 'en' ? "CZK\u{00A0}" . number_format($kc, 0, '.', ',') : "$n\u{00A0}Kč";
}

function datum(\DateTimeInterface $d, string $jazyk): string
{
    if ($jazyk === 'en') {
        return $d->format('j F Y');
    }
    return $d->format('j. n. Y');
}

/**
 * @param array{
 *   jazyk: 'cs'|'en', hodnota_kc: int, kod: string, platnost_do: \DateTimeInterface,
 *   pro?: string, od?: string, vzkaz?: string, objednavka: int, zkusebni?: bool,
 *   tisk?: bool, dilna?: bool
 * } $p
 * tisk = varianta k vytištění a zalaminování v dílně: bílý podklad (málo inkoustu,
 * čistě pod laminací), značky přehybu na okraji listu; přehnutá A4 = A5 do kapsy A5.
 */
function poukaz_html(array $p): string
{
    $t = texty($p['jazyk']);
    $pro = trim($p['pro'] ?? '');
    $od = trim($p['od'] ?? '');
    $vzkaz = trim($p['vzkaz'] ?? '');

    $venovani = '';
    if ($pro !== '' || $od !== '') {
        $casti = [];
        if ($pro !== '') $casti[] = $t['pro'] . ' ' . e($pro);
        if ($od !== '') $casti[] = $t['od'] . ' ' . e($od);
        $venovani .= '<p class="venovani">' . implode(' <span class="tecka">·</span> ', $casti) . '</p>';
    }
    // Vzkaz do VZKAZ_NA_LIC znaků se vejde na líc pod věnování, delší (strop VZKAZ_MAX)
    // jde celý na rub vpravo vedle nadpisu. Ověřeno vzorky v nastroje/ukazka.php.
    $vzkazRub = '';
    if ($vzkaz !== '') {
        if (mb_strlen($vzkaz) <= VZKAZ_NA_LIC) {
            $venovani .= '<p class="vzkaz">' . e(typo($vzkaz)) . '</p>';
        } else {
            $vzkazRub = '<div class="rub-vzkaz"><p class="pole-stitek">' . e($t['vzkaz']) . '</p>'
                . '<p class="vzkaz">' . e(typo($vzkaz)) . '</p></div>';
        }
    }

    $rubTrida = $vzkazRub !== '' ? ' s-vzkazem' : '';

    // Dlouhá jména hodnotu sevřou, ať zůstane na jednom řádku s rezervou.
    $hodnotaPt = mb_strlen($pro . $od) > 60 ? 30 : 34;

    $vodoznak = !empty($p['zkusebni']) ? '<div class="vodoznak">' . e($t['vzor']) . '</div>' : '';

    $kroky = '';
    foreach ($t['kroky'] as $i => $krok) {
        $kroky .= '<td class="krok"><p class="krok-cislo">0' . ($i + 1) . '</p>'
            . '<p class="krok-nadpis">' . e(typo($krok[0])) . '</p>'
            . '<p class="krok-text">' . e(typo($krok[1])) . '</p></td>';
    }

    $css = file_get_contents(KOREN . '/sablony/poukaz.css');
    $hodnota = e(castka($p['hodnota_kc'], $p['jazyk']));
    $kod = e($p['kod']);
    $platnost = e(datum($p['platnost_do'], $p['jazyk']));
    $obj = (int) $p['objednavka'];
    $tisk = !empty($p['tisk']);
    $telo = $tisk ? ' class="tisk"' : '';
    $foto = $tisk ? 'obrazky/prsten-tisk.jpg' : 'obrazky/prsten.jpg';
    $znacky = $tisk ? '<div class="znacka-prehybu vlevo"></div><div class="znacka-prehybu vpravo"></div>' : '';
    $puvod = !empty($p['dilna']) ? $t['vystaveno_v_dilne'] : $t['objednavka'] . ' ' . $obj;

    return <<<HTML
<!doctype html>
<html lang="{$p['jazyk']}"><head><meta charset="utf-8"><title>{$t['titulek']}</title>
<style>{$css}
.hodnota { font-size: {$hodnotaPt}pt; }
</style></head>
<body{$telo}>
{$znacky}
<div class="karta lic">
  <div class="lic-text">
    <div class="znacka">
      <span class="monogram">MŠ</span>
      <span class="znacka-text"><span class="znacka-radek">{$t['dilna']}</span><span class="znacka-jmeno">Martin Ševr</span></span>
    </div>
    <p class="stitek"><span class="bod"></span>{$t['stitek']}</p>
    <p class="hodnota">{$hodnota}</p>
    <p class="na-co">{$t['na_co']}</p>
    {$venovani}
    <table class="spodek"><tr>
      <td><p class="pole-stitek">{$t['cislo']}</p><p class="pole-hodnota kod">{$kod}</p></td>
      <td><p class="pole-stitek">{$t['plati_do']}</p><p class="pole-hodnota">{$platnost}</p></td>
    </tr></table>
  </div>
  <div class="lic-foto"><img src="{$foto}" alt=""></div>
  <div class="ramecek"></div>
  {$vodoznak}
</div>

<div class="karta rub{$rubTrida}">
  <p class="stitek"><span class="bod"></span>{$t['rub_stitek']}</p>
  <h2 class="rub-nadpis">{$t['rub_nadpis_pre']} <em>{$t['rub_nadpis_em']}</em></h2>
  {$vzkazRub}
  <table class="kroky"><tr>{$kroky}</tr></table>
  <table class="kontakt"><tr>
    <td><p class="pole-stitek">{$t['telefon']}</p><p class="kontakt-hodnota">+420&nbsp;774&nbsp;598&nbsp;181</p></td>
    <td><p class="pole-stitek">E-mail</p><p class="kontakt-hodnota">zlatnikmartin@email.cz</p></td>
    <td><p class="pole-stitek">{$t['dilna_adresa']}</p><p class="kontakt-hodnota">Pod Kesnerkou&nbsp;46, Praha&nbsp;5</p></td>
  </tr></table>
  <p class="paticka">Martin Ševr · {$t['ico']} 87639114 · zlatnik-martin.cz · {$puvod}</p>
  {$vodoznak}
</div>
</body></html>
HTML;
}

/** @param array<string,mixed> $p viz poukaz_html() */
function poukaz_pdf(array $p, string $cache): string
{
    $o = new Options();
    $o->setChroot([realpath(KOREN)]);
    $o->setIsRemoteEnabled(false);
    $o->setIsPhpEnabled(false);
    $o->setIsJavascriptEnabled(false);
    $o->setFontDir($cache);
    $o->setFontCache($cache);
    $o->setTempDir($cache);
    $o->setDefaultPaperSize('a4');
    $o->setDpi(150);

    $pdf = new Dompdf($o);
    $pdf->setBasePath(realpath(KOREN) . '/');
    $pdf->loadHtml(poukaz_html($p), 'UTF-8');
    $pdf->setPaper('a4', 'portrait');
    $pdf->render();
    $t = texty($p['jazyk']);
    $pdf->addInfo('Title', $t['titulek'] . ' ' . $p['kod']);
    $pdf->addInfo('Author', 'Martin Ševr, Zlatnická dílna');
    $pdf->addInfo('Creator', 'zlatnik-martin.cz');
    $pdf->addInfo('Producer', 'zlatnik-martin.cz');
    return (string) $pdf->output();
}

/** @return array<string,mixed> */
function texty(string $jazyk): array
{
    if ($jazyk === 'en') {
        return [
            'titulek' => 'Gift voucher',
            'dilna' => 'Goldsmith workshop',
            'stitek' => 'Gift voucher',
            'na_co' => 'for jewellery, a commission or a repair',
            'pro' => 'For', 'od' => 'from',
            'cislo' => 'Voucher number', 'plati_do' => 'Valid until', 'vzkaz' => 'Message',
            'vzor' => 'Sample',
            'rub_stitek' => 'Gift voucher',
            'rub_nadpis_pre' => 'How to', 'rub_nadpis_em' => 'redeem it',
            'kroky' => [
                ['Call me', 'The workshop opens by phone appointment, so we agree on a time that suits you.'],
                ['Choose', 'A piece in stock, a commission made to your idea, or a repair.'],
                ['Show the voucher', 'Printed or on your phone. I deduct its value from the price.'],
            ],
            'telefon' => 'Phone', 'dilna_adresa' => 'Workshop',
            'ico' => 'Company ID', 'objednavka' => 'Order', 'vystaveno_v_dilne' => 'Issued at the workshop',
        ];
    }
    return [
        'titulek' => 'Dárkový poukaz',
        'dilna' => 'Zlatnická dílna',
        'stitek' => 'Dárkový poukaz',
        'na_co' => typo('na šperk, zakázku nebo opravu z dílny Pod Kesnerkou'),
        'pro' => 'Pro', 'od' => 'od',
        'cislo' => 'Číslo poukazu', 'plati_do' => 'Platí do', 'vzkaz' => 'Vzkaz',
        'vzor' => 'Vzor',
        'rub_stitek' => 'Dárkový poukaz',
        'rub_nadpis_pre' => 'Jak poukaz', 'rub_nadpis_em' => 'uplatnit',
        'kroky' => [
            ['Zavolejte mi', 'Dílnu otevírám po telefonické dohodě, domluvíme termín, který vám vyhovuje.'],
            ['Vyberte si', 'Hotový šperk, zakázku podle vaší představy nebo opravu.'],
            ['Ukažte poukaz', 'Vytištěný nebo v telefonu. Jeho hodnotu odečtu z ceny.'],
        ],
        'telefon' => 'Telefon', 'dilna_adresa' => 'Dílna',
        'ico' => 'IČO', 'objednavka' => 'Objednávka', 'vystaveno_v_dilne' => 'Vystaveno v dílně',
    ];
}
