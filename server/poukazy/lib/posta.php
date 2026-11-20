<?php
/**
 * Odchozí pošta poukazů přes PHP mail() Hostingeru (jako send.php). Hlavičky i tělo
 * používají stejný oddělovač řádků jako mail() (viz komentář v public/send.php).
 * Každá zpráva daného druhu odejde k objednávce nejvýš jednou (tabulka posta).
 */
declare(strict_types=1);

namespace Poukazy;

function nl(): string
{
    return filter_var(ini_get('mail.mixed_lf_and_crlf'), FILTER_VALIDATE_BOOLEAN) ? "\n" : "\r\n";
}

/** RFC 2047 encoded-word po 45 B (send.php encode_header_utf8). */
function hlavicka_utf8(string $text): string
{
    if (!preg_match('/[^\x20-\x7E]/', $text)) {
        return $text;
    }
    $slova = [];
    $kus = '';
    foreach (mb_str_split($text, 1, 'UTF-8') as $z) {
        if (strlen($kus) + strlen($z) > 45) {
            $slova[] = $kus;
            $kus = '';
        }
        $kus .= $z;
    }
    if ($kus !== '') {
        $slova[] = $kus;
    }
    return implode(' ', array_map(static fn(string $w) => '=?UTF-8?B?' . base64_encode($w) . '?=', $slova));
}

/**
 * @param list<array{nazev:string, typ:string, data:string}> $prilohy
 * @param list<array{cid:string, typ:string, data:string}> $vlozene obrázky pro HTML (cid:)
 */
function posli(string $komu, string $predmet, string $text, string $html, array $prilohy = [], array $vlozene = [], string $odpovedNa = ''): bool
{
    $nl = nl();
    $p = config()['posta'] ?? [];
    $od = (string) ($p['od'] ?? 'poukazy@zlatnik-martin.cz');
    $odJmeno = (string) ($p['od_jmeno'] ?? 'Martin Ševr, Zlatnická dílna');
    $odpoved = $odpovedNa !== '' ? $odpovedNa : (string) ($p['odpoved'] ?? 'zlatnikmartin@email.cz');
    if (preg_match('/[\r\n]/', $komu . $odpoved) || !filter_var($komu, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $b = fn(string $s) => 'b' . bin2hex(random_bytes(12)) . $s;
    $alt = $b('alt');
    $tel = qp($text, $nl);
    $htm = qp($html, $nl);

    $altCast = "--$alt{$nl}Content-Type: text/plain; charset=UTF-8{$nl}Content-Transfer-Encoding: quoted-printable{$nl}{$nl}$tel{$nl}"
        . "--$alt{$nl}Content-Type: text/html; charset=UTF-8{$nl}Content-Transfer-Encoding: quoted-printable{$nl}{$nl}$htm{$nl}"
        . "--$alt--";

    $obsah = "Content-Type: multipart/alternative; boundary=\"$alt\"{$nl}{$nl}$altCast";
    if ($vlozene) {
        $rel = $b('rel');
        $c = "--$rel{$nl}$obsah{$nl}";
        foreach ($vlozene as $v) {
            $c .= "--$rel{$nl}Content-Type: {$v['typ']}{$nl}Content-Transfer-Encoding: base64{$nl}"
                . "Content-ID: <{$v['cid']}>{$nl}Content-Disposition: inline{$nl}{$nl}"
                . chunk_split(base64_encode($v['data']), 76, $nl);
        }
        $obsah = "Content-Type: multipart/related; boundary=\"$rel\"{$nl}{$nl}$c--$rel--";
    }
    if ($prilohy) {
        $mix = $b('mix');
        $c = "--$mix{$nl}$obsah{$nl}";
        foreach ($prilohy as $a) {
            $nazev = preg_replace('/[^A-Za-z0-9._-]/', '_', $a['nazev']);
            $c .= "--$mix{$nl}Content-Type: {$a['typ']}; name=\"$nazev\"{$nl}Content-Transfer-Encoding: base64{$nl}"
                . "Content-Disposition: attachment; filename=\"$nazev\"{$nl}{$nl}"
                . chunk_split(base64_encode($a['data']), 76, $nl);
        }
        $obsah = "Content-Type: multipart/mixed; boundary=\"$mix\"{$nl}{$nl}$c--$mix--";
    }

    // mail() bere hlavičky a tělo zvlášť: první Content-Type patří do hlaviček.
    [$prvniHlavicka, $telo] = explode("{$nl}{$nl}", $obsah, 2);
    $hlavicky = implode($nl, [
        'From: ' . hlavicka_utf8($odJmeno) . " <$od>",
        "Reply-To: $odpoved",
        'MIME-Version: 1.0',
        $prvniHlavicka,
        'X-Mailer: zlatnik-martin.cz',
    ]);
    $obalka = (string) ($p['obalka'] ?? '');
    $ok = $obalka !== ''
        ? @mail($komu, hlavicka_utf8($predmet), $telo, $hlavicky, '-f' . $obalka)
        : @mail($komu, hlavicka_utf8($predmet), $telo, $hlavicky);
    return $ok;
}

function qp(string $s, string $nl): string
{
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    return str_replace("\r\n", $nl, quoted_printable_encode(str_replace("\n", "\r\n", $s)));
}

/** Odešle zprávu nejvýš jednou na objednávku a druh; vrátí true i u dříve odeslané. */
function posli_jednou(int $cislo, string $druh, callable $odeslat): bool
{
    $q = db()->prepare('SELECT ok FROM posta WHERE cislo_objednavky = ? AND druh = ?');
    $q->execute([$cislo, $druh]);
    if ((int) $q->fetchColumn() === 1) {
        return true;
    }
    $ok = (bool) $odeslat();
    db()->prepare('INSERT INTO posta (cislo_objednavky, druh, kdy, ok, chyba) VALUES (?,?,?,?,?)
                   ON CONFLICT (cislo_objednavky, druh) DO UPDATE SET kdy = excluded.kdy, ok = excluded.ok, chyba = excluded.chyba')
        ->execute([$cislo, $druh, ted()->format(DATE_ATOM), $ok ? 1 : 0, $ok ? '' : (error_get_last()['message'] ?? 'mail() vrátilo false')]);
    udalost($cislo, 'posta:' . $druh, ['ok' => $ok]);
    return $ok;
}

/* --- šablona e-mailu: světlá, písmo systému, barvy webu --- */

function e_html(string $nadpis, string $obsah, string $jazyk): string
{
    $paticka = $jazyk === 'en'
        ? 'Martin Ševr, goldsmith workshop · Pod Kesnerkou 46, Prague 5 · +420 774 598 181 · zlatnik-martin.cz'
        : 'Martin Ševr, Zlatnická dílna · Pod Kesnerkou 46, Praha 5 · +420 774 598 181 · zlatnik-martin.cz';
    return '<!doctype html><html lang="' . $jazyk . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width">'
        . '<title>' . e($nadpis) . '</title></head>'
        . '<body style="margin:0;background:#F1EEE5;color:#1E1B18;font:16px/1.6 -apple-system,Segoe UI,Helvetica,Arial,sans-serif">'
        . '<div style="max-width:560px;margin:0 auto;padding:32px 20px">'
        . '<p style="margin:0 0 24px;font:italic 18px Georgia,serif">Martin Ševr</p>'
        . '<h1 style="margin:0 0 16px;font:400 26px/1.25 Georgia,serif">' . e($nadpis) . '</h1>'
        . $obsah
        . '<p style="margin:32px 0 0;padding-top:16px;border-top:1px solid #E5DFD6;font-size:12px;color:#6B665E">' . e($paticka) . '</p>'
        . '</div></body></html>';
}

function e_odstavec(string $html): string
{
    return '<p style="margin:0 0 14px;color:#5F5A54">' . $html . '</p>';
}

function e_tabulka(array $radky): string
{
    $h = '<table role="presentation" style="width:100%;border-collapse:collapse;margin:8px 0 20px">';
    foreach ($radky as [$k, $v]) {
        $h .= '<tr><td style="padding:8px 0;border-top:1px solid #E5DFD6;color:#6B665E;font-size:14px">' . e($k)
            . '</td><td style="padding:8px 0;border-top:1px solid #E5DFD6;text-align:right;font-weight:600">' . e($v) . '</td></tr>';
    }
    return $h . '</table>';
}

function e_tlacitko(string $href, string $text): string
{
    return '<p style="margin:20px 0"><a href="' . e($href) . '" style="display:inline-block;background:#1E1B18;color:#FAFBF8;'
        . 'text-decoration:none;padding:12px 24px;border-radius:999px;font-size:13px;letter-spacing:.12em;text-transform:uppercase">'
        . e($text) . '</a></p>';
}

/** Kč pro e-mail podle jazyka objednávky. */
function kc(int $kc, string $jazyk): string
{
    return castka($kc, $jazyk);
}

/* --- jednotlivé zprávy --- */

function mail_pokyny_k_platbe(array $o): bool
{
    $en = $o['jazyk'] === 'en';
    $pu = platebni_udaje($o);
    $nadpis = $en ? "Thank you for your order {$o['cislo']}" : "Děkuji za objednávku {$o['cislo']}";
    $predmet = $en ? "Gift voucher {$o['cislo']}: payment details" : "Dárkový poukaz {$o['cislo']}: platební údaje";
    $lhuta = (int) nastaveni()['prevod_lhuta_dnu'];
    $poukaz = kusy_text($o);
    $doruceni = $o['doruceni'] === 'vyzvednuti'
        ? ($en ? 'Once the payment arrives, I will email you the voucher as a PDF and prepare a printed one for collection at the workshop (by phone appointment).'
               : 'Jakmile platba dorazí, pošlu vám poukaz v PDF e-mailem a tištěný připravím k vyzvednutí v dílně (po telefonické dohodě).')
        : ($en ? 'Once the payment arrives, I will email you the voucher as a PDF.'
               : 'Jakmile platba dorazí, pošlu vám poukaz v PDF e-mailem.');
    $vlozene = [];
    $obsah = e_odstavec(e($en ? "Your order: $poukaz." : "Vaše objednávka: $poukaz.") . ' ' . e($doruceni));
    $textUdaje = '';
    if ($pu) {
        $radky = [
            [$en ? 'Amount' : 'Částka', kc($pu['castka'], $o['jazyk'])],
            [$en ? 'Account' : 'Účet', $pu['ucet']],
            ['IBAN', $pu['iban']],
            [$en ? 'Variable symbol' : 'Variabilní symbol', $pu['vs']],
            [$en ? 'Message' : 'Zpráva pro příjemce', $pu['zprava']],
        ];
        $obsah .= e_tabulka($radky);
        $png = qr_data_uri($pu['spayd'], 'png');
        $vlozene[] = ['cid' => 'qr-platba', 'typ' => 'image/png', 'data' => base64_decode(substr($png, strpos($png, ',') + 1))];
        $obsah .= '<p style="margin:0 0 6px;color:#6B665E;font-size:14px">' . e($en ? 'Or scan the QR code in your banking app:' : 'Nebo naskenujte QR kód v bankovní aplikaci:') . '</p>'
            . '<p style="margin:0 0 20px"><img src="cid:qr-platba" width="200" height="200" alt="QR Platba" style="display:block;background:#fff"></p>';
        foreach ($radky as [$k, $v]) {
            $textUdaje .= "$k: $v\n";
        }
    }
    $obsah .= e_odstavec(e($en
        ? "Please pay within $lhuta days. You can check the status of the order here:"
        : "Zaplaťte prosím do $lhuta dnů. Stav objednávky uvidíte tady:"));
    $obsah .= e_tlacitko(odkaz_platba($o), $en ? 'Order status' : 'Stav objednávky');
    $obsah .= e_odstavec(e($en
        ? 'If you have any questions, just reply to this email or call +420 774 598 181.'
        : 'Kdybyste cokoli potřebovali, odpovězte na tento e-mail nebo zavolejte na +420 774 598 181.'));

    $text = "$nadpis\n\n" . ($en ? "Your order: $poukaz.\n$doruceni\n\n" : "Vaše objednávka: $poukaz.\n$doruceni\n\n")
        . $textUdaje . "\n" . ($en ? "Please pay within $lhuta days.\n" : "Zaplaťte prosím do $lhuta dnů.\n") . ($en ? 'Order status: ' : 'Stav objednávky: ') . odkaz_platba($o) . "\n\nMartin Ševr\n+420 774 598 181";
    return posli($o['email'], $predmet, $text, e_html($nadpis, $obsah, $o['jazyk']), [], $vlozene);
}

function mail_majiteli_nova(array $o): bool
{
    $kam = (string) (config()['posta']['majitel'] ?? '');
    if ($kam === '') {
        return false;
    }
    $predmet = "Nová objednávka poukazu {$o['cislo']} (" . kc((int) $o['celkem_kc'], 'cs') . ')';
    $radky = [
        ['Poukaz', kusy_text(['jazyk' => 'cs'] + $o)],
        ['Celkem', kc((int) $o['celkem_kc'], 'cs')],
        ['Variabilní symbol', (string) $o['cislo']],
        ['Doručení', $o['doruceni'] === 'vyzvednuti' ? 'Vyzvedne v dílně (+ PDF e-mailem)' : 'PDF e-mailem'],
        ['Zákazník', $o['jmeno']],
        ['E-mail', $o['email']],
        ['Telefon', $o['telefon'] ?: '–'],
        ['Pro / od', trim($o['pro'] . ' / ' . $o['od'], ' /') ?: '–'],
    ];
    $obsah = e_odstavec('Až uvidíte platbu na účtu (variabilní symbol ' . e((string) $o['cislo']) . '), označte ji ve správě poukazů. Poukaz pak zákazníkovi odejde sám.')
        . e_tabulka($radky)
        . ($o['vzkaz'] !== '' ? e_odstavec('Vzkaz: <em>' . e($o['vzkaz']) . '</em>') : '')
        . e_tlacitko(odkaz('/api/poukazy/sprava.php', ['c' => $o['cislo']]), 'Otevřít ve správě');
    $text = "$predmet\n\n" . implode("\n", array_map(static fn($r) => "{$r[0]}: {$r[1]}", $radky))
        . "\n\nSpráva: " . odkaz('/api/poukazy/sprava.php', ['c' => $o['cislo']]);
    return posli($kam, $predmet, $text, e_html($predmet, $obsah, 'cs'), [], [], $o['email']);
}

/** @param list<array<string,mixed>> $poukazy */
function mail_poukaz(array $o, array $poukazy): bool
{
    $en = $o['jazyk'] === 'en';
    $nadpis = $en ? 'Your gift voucher is ready' : 'Dárkový poukaz je připravený';
    $predmet = $en ? "Gift voucher {$o['cislo']}" : "Dárkový poukaz {$o['cislo']}";
    $prilohy = [];
    $radky = [];
    $odkazy = '';
    $textOdkazy = '';
    foreach ($poukazy as $p) {
        $prilohy[] = ['nazev' => 'poukaz-' . $p['kod'] . '.pdf', 'typ' => 'application/pdf', 'data' => poukaz_pdf(data_pdf($p, $o), pdf_cache())];
        $radky[] = [$en ? 'Voucher number' : 'Číslo poukazu', $p['kod']];
        $odkazy .= e_odstavec('<a href="' . e(odkaz_stazeni($p['kod'])) . '" style="color:#7B6529">' . e(($en ? 'Download voucher ' : 'Stáhnout poukaz ') . $p['kod']) . '</a>');
        $textOdkazy .= odkaz_stazeni($p['kod']) . "\n";
    }
    $platnost = datum(new \DateTimeImmutable($poukazy[0]['platnost_do']), $o['jazyk']);
    $radky[] = [$en ? 'Valid until' : 'Platí do', $platnost];
    $vyzvednuti = $o['doruceni'] === 'vyzvednuti'
        ? e_odstavec(e($en
            ? 'The printed voucher will be ready for collection at the workshop. Please call +420 774 598 181 first so that I am there.'
            : 'Tištěný poukaz bude připravený k vyzvednutí v dílně. Zavolejte prosím předem na +420 774 598 181, ať jsem na místě.'))
        : '';
    $obsah = e_odstavec(e($en
        ? 'Thank you, your payment has arrived. The voucher is attached as a PDF, ready to print or to send on.'
        : 'Děkuji, platba dorazila. Poukaz máte v příloze jako PDF, můžete ho vytisknout nebo poslat dál.'))
        . e_tabulka($radky) . $vyzvednuti . $odkazy
        . e_odstavec(e($en
            ? 'To redeem it, the recipient calls me and we arrange a visit to the workshop. I deduct the value of the voucher from the price.'
            : 'Obdarovaný mi zavolá a domluvíme návštěvu dílny. Hodnotu poukazu odečtu z ceny.'));
    $text = "$nadpis\n\n" . implode("\n", array_map(static fn($r) => "{$r[0]}: {$r[1]}", $radky)) . "\n\n" . $textOdkazy . "\nMartin Ševr\n+420 774 598 181";
    return posli($o['email'], $predmet, $text, e_html($nadpis, $obsah, $o['jazyk']), $prilohy);
}

function kusy_text(array $o): string
{
    $hodnota = kc((int) $o['hodnota_kc'], $o['jazyk']);
    $kusu = (int) $o['kusu'];
    if ($o['jazyk'] === 'en') {
        return $kusu > 1 ? "$kusu gift vouchers of $hodnota" : "gift voucher of $hodnota";
    }
    return $kusu > 1 ? "{$kusu}× dárkový poukaz na $hodnota" : "dárkový poukaz na $hodnota";
}
