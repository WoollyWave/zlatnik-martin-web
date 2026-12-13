# Poukazy: co chybí ke spuštění online prodeje (13. 12. 2026)

## Stav

Online prodej je hotový ve větvi `obsah/poukazy-2026-11` (worktree `staticky-web-vanoce`), **nenasazený**.
Výběr hodnoty, objednávka, platba převodem s QR kódem, e-maily, PDF poukaz, správa pro Martina, prodej v dílně,
obchodní podmínky, online odstoupení, zásady 2.7. CZ i EN. Plán a kroky: `poukazy-plan-2026-11-20.md`.

**Platba kartou postavená není.** Plán počítal s převodem přes QR jako první verzí a s kartou souběžně.

## Obchodní podmínky

Už napsané: `src/page-templates/TermsPage.astro` → `/obchodni-podminky/` a `/en/terms/`. Čísla (platnost,
lhůty, hodnoty) bere z `server/poukazy/nastaveni.json`. Po Martinově odpovědi upravit:

- `platnost_mesicu` 12 → **24** (Martin 13. 12.: dva roky od zakoupení, to už víme z cedulky, ptát se netřeba),
- `hodnoty` [1000, 2000, 3000, 5000] → **10 000, 20 000, 30 000, 50 000, 60 000, 100 000, 150 000, 300 000**,
  `vlastni` a `celkem_max` podle odpovědi 4,
- bod „na co poukaz platí“ podle odpovědi 3 (teď: hotový šperk, zakázka, oprava; Martinova cedulka mluví jen o šperku na míru),
- bod 5 „uplatňuje se najednou, rozdíl se nevyplácí“ přepsat Martinovými slovy: v plné nebo vyšší hodnotě,
- při platbě kartou doplnit do bodu o platbě kartu a bránu,
- datum účinnosti `VOP_UCINNOST`.

## Brána: doporučuji Comgate, ne Stripe

- **Stripe** má dárkové karty a poukazy se zůstatkovou hodnotou v seznamu omezených činností, tedy jen s jeho
  výslovným předchozím schválením ([Stripe: restricted businesses](https://stripe.com/legal/restricted-businesses),
  [Stripe blog](https://stripe.com/en-ro/blog/why-some-businesses-arent-allowed)). Hrozí zamítnutí nebo zmrazení po spuštění.
- **Comgate** je česká platební instituce s licencí ČNB, smlouva online, napojení vlastního řešení podporuje a backend
  na Hostingeru má pevnou IPv4 (bez relay jako u Workeru).
- Opačně (Stripe) bych šel, jen kdyby Martin už měl Stripe účet schválený pro poukazy.

### Co Comgate chce (zdroj: [help.comgate.cz, How to Get a Payment Gateway](https://help.comgate.cz/docs/en/how-to-get-a-payment-gateway), staženo 13. 12. 2026)

Od Martina, registraci dělá on sám (ověření totožnosti podle AML zákona):

- poptávkový formulář na webu Comgate, pak smlouva online,
- název, IČO, adresa, e-mail, telefon, číslo účtu, předmět podnikání, URL webu, jméno vývojáře (Daniel Vilím),
- sken **dvou dokladů totožnosti** (občanka + jeden další),
- doklad, že mu účet patří, a **ověřovací platba 1 Kč** z toho účtu (vrací se),
- prohlášení o skutečném majiteli a o zemi původu.

Na webu musí být (máme ve větvi, ověřit po nasazení): název, sídlo, IČO, e-mail, telefon, popis a cena,
objednávka, VOP, reklamace a odstoupení, zásady ochrany údajů, dodací a platební podmínky, HTTPS.

Poplatky jsem neověřoval, zjistit u Comgate při poptávce (u poukazu za 300 000 Kč je procento z platby znát).

## Co poslat Martinovi (WhatsApp, Danielovým hlasem)

> Ahoj Martine, online prodej poukazů mám na webu hotový. Zákazník si vybere hodnotu, zaplatí převodem přes QR kód
> a poukaz mu přijde e-mailem v PDF. Abych to mohl pustit, potřebuju od tebe:
> 1. Číslo účtu, kam mají chodit platby, a u jaké banky jsi (s Fio umím platby párovat automaticky).
> 2. Jsi plátce DPH?
> 3. Na co poukaz platí: jen na šperk na míru, nebo i na hotové šperky a opravy?
> 4. Jinou hodnotu si má zákazník na webu zadat sám (třeba od 10 000 Kč), nebo jen po domluvě s tebou?
>
> Platnost dám dva roky a využití v plné nebo vyšší hodnotě, jak máš na cedulce. Obchodní podmínky připravím já.
> Kdybys chtěl i platbu kartou, musíš se sám zaregistrovat u brány Comgate (občanka a druhý doklad, doklad
> o účtu, ověřovací platba 1 Kč). Dej vědět, jestli ji chceš hned, nebo až po Vánocích.

## Na naší straně před spuštěním (bez Martina)

- adresa `poukazy@zlatnik-martin.cz` (schránka nebo přesměrování) a test doručitelnosti (SPF/DKIM/DMARC v hlavičkách),
- sloučit `main` (db5647d, sekce poukazu na úvodu) do větve poukazů; tlačítko sekce přesměrovat na `/poukazy/`,
- nasazení serverové části podle plánu, `zkusebni => true` do prvního ostrého nákupu,
- karta: napojení Comgate v PHP (nepostavené; vzor toku ze Spotartu, ten je ale ve Workeru).
