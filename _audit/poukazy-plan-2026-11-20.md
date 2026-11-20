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
- **Databáze:** SQLite (jedna dílna, jednotky objednávek denně; záloha = kopie souboru).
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
