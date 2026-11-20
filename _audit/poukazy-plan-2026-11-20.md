# Dárkové poukazy: plán (20. 11. 2026)

Daniel 20. 11. 2026: prodej poukazů jako na Spotartu a Talismanu, spustit co nejdřív. První verze
bez platební brány (převod s QR platbou), karta (Stripe nebo Comgate, Daniel: „je to jedno“) souběžně.

## Architektura

- **Stránky:** Astro, CZ `/poukazy/` a EN `/en/gift-vouchers/` (pár v `PATH_MAP`), průběh převzatý ze
  Spotartu a přestavěný do Martinova design systému (béžová, Playfair + General Sans, pilulky).
- **Backend: PHP na Hostingeru**, ne Cloudflare Worker. Hosting má PHP 8.5, `pdo_sqlite`, `gd`, `intl`,
  `mbstring` a composer (ověřeno 20. 11. 2026 přes SSH). Pevná IPv4 Hostingeru = Comgate bez relay,
  na rozdíl od Spotartu a Talismanu (Worker je pro Comgate IPv6, viz paměť Spotartu).
  - Veřejné skripty `public/api/poukazy/*.php`, logika, data a knihovny mimo `public_html`:
    `~/domains/zlatnik-martin.cz/poukazy/` (SQLite, `vendor/`, vygenerovaná PDF, log).
  - Vzor bezpečnosti ze `send.php`: Origin, honeypot, rate limit pod `flock`, záznam mimo web.
- **Databáze:** SQLite na Hostingeru (jedna dílna, jednotky objednávek denně; záloha = kopie souboru). Daniel 21. 11. 2026
  zvažoval Cloudflare D1, rozhodl „nech to na Hostingeru“: backend tam běží, D1 by chtěla nový účet Martina a každá
  objednávka by závisela na cizím API. D1 má smysl jen při přesunu celého prodeje na Worker (jako Spotart).
- **PDF:** `dompdf/dompdf` 3.1.6 (2026-07-20; GHSA z 22. 7. 2026 všechny `< 3.1.6`), HTML šablona
  s vlastními písmy, `isRemoteEnabled=false`, chroot na složku šablony. Faktura stejnou cestou.
- **QR platba:** `chillerlan/php-qrcode` 6.0.1 (2026-03-18, bez GHSA), řetězec SPAYD
  (`SPD*1.0*ACC:<IBAN>*AM:<částka>*CC:CZK*X-VS:<VS>*MSG:<text>`).
- **Potvrzení platby:** Fio API (pokud má Martin účet u Fio, automaticky podle VS), jinak podepsaný
  odkaz „Zaplaceno“ v e-mailu Martinovi → vydání poukazu jedním klikem.
- **E-maily:** zákazníkovi pokyny k platbě + QR, po zaplacení poukaz (odkaz ke stažení, příloha PDF);
  Martinovi kopie objednávky. Doručitelnost řešit před spuštěním (ENVELOPE_FROM, viz
  `zlatnik-otevrene-na-martinovi` v paměti; případně SMTP schránky na doméně).

## Čeká na Martina

1. Číslo účtu a banka (Fio = automatické párování).
2. Hodnoty poukazů (pevné částky, nebo libovolná od–do) a na co platí (zakázka, hotový šperk, opravy).
3. Platnost poukazu (Spotart: viz průzkum).
4. Plátce DPH ano/ne (náležitosti dokladu).
5. Doručení: jen elektronicky, nebo i tištěný poukaz k vyzvednutí v dílně.

## Pořadí

1. Průzkum Spotartu (průběh, texty, PDF, právo) → 2. návrh PDF ke schválení → 3. stránky →
4. backend a e-maily → 5. vydání po zaplacení → 6. podmínky, test nákupu, nasazení.

## Stav 21. 11. 2026 (větev `obsah/poukazy-2026-11`)

Hotové a ověřené lokálně (`php -S` nad `dist/`, pošta do souborů): výběr hodnoty s živým náhledem, objednávka
(věnování, doručení e-mailem nebo vyzvednutí v dílně, údaje, souhlas), platba s QR (SPAYD ověřen čtečkou), e-mail
s platebními údaji a QR, e-mail Martinovi, správa (heslo, přehled, „Platba připsána, vydat poukaz“, tisk k zalaminování,
předání, uplatnění, zrušení, prodej v dílně, ověření čísla), e-mail s PDF poukazy, stažení podle kódu, online odstoupení,
obchodní podmínky, zásady 2.7, CZ i EN. Dvojí vydání ani dvojí uplatnění neprojde.

Daniel 21. 11. 2026: tištěné poukazy k zalaminování a vyzvednutí v dílně → tisková varianta PDF (bílý podklad, značky
přehybu, A4 → A5 do laminovací kapsy A5), volba doručení „vyzvednutí v dílně“ a prodej v dílně ve správě (jedinečné
číslo v téže databázi).

## Před spuštěním

1. Martin: číslo účtu a banka (IBAN do `config.php`), hodnoty, platnost, plátce DPH, zda se nevyčerpaný zůstatek
   vrací (VOP bod 5 teď: „rozdíl se nevyplácí“). Hodnoty do `server/poukazy/nastaveni.json`.
2. Server: `~/domains/zlatnik-martin.cz/poukazy/` = obsah `server/poukazy/` bez `data/`, `composer install --no-dev`
   (composer na serveru je), `config.php` 0600 podle `config.example.php` (tajemství, heslo správy, e-maily).
3. Doručitelnost: zkušební objednávka na skutečnou schránku, v hlavičkách ověřit SPF/DKIM/DMARC. Bez DKIM a
   zarovnání From přepnout na SMTP schránky na doméně (PHPMailer) nebo nastavit `obalka`. Adresa `poukazy@` musí
   existovat (schránka nebo přesměrování).
4. ~~Logo~~ hotové 21. 11. 2026: nápis „Martin Ševr“ (směr B) v hlavičce PDF (`obrazky/logo-napis.svg`, barvy
   napevno #7B6529, Dompdf `currentColor` kreslí černě) i v náhledu (`src/assets/logo/web-logo-navigace.svg`, stejný
   soubor jako ve větvi `obsah/logo-2026-11`, při sloučení bez konfliktu).
5. `zkusebni => true` (vodoznak VZOR) do prvního ostrého testu, pak `false`. Datum účinnosti VOP v `TermsPage.astro`.
6. Záloha `data/poukazy.sqlite` (kopie souboru, např. denně cronem do `~/zalohy/`).
