# Audit changelog — refactor/audit-2026

Průběžný záznam změn. Každý krok = samostatný commit. Formát: co / kde / proč.

---

## Krok 0 — Verze a závislosti

- **Astro 6.3.1 → 6.4.6** (`package.json`) — nejnovější stabilní patch řady 6.4.x. Žádné breaking changes mezi 6.3 a 6.4 pro tento projekt (build prošel beze změn kódu).
- **npm → pnpm** — smazán `package-lock.json`, vygenerován `pnpm-lock.yaml`, přidáno pole `packageManager: pnpm@9.15.0`.
- **Pinned exact verze** — odstraněny všechny `^` rozsahy. Aktualizováno: `@tailwindcss/vite` + `tailwindcss` 4.2.2 → 4.3.0, `web-vitals` 5.2.0 → 5.3.0, `sharp` 0.34.5 → 0.35.1, `@astrojs/check` 0.9.8 → 0.9.9.
- **TypeScript ponechán na 5.9.3** — TS 6.0.3 je čerstvý major; `@astrojs/check`/Astro language server proti němu nejsou ověřené. Záměrné rozhodnutí, ne opomenutí.
- **Odstraněn `@astrojs/sitemap`** — nepoužívá se (sitemap řeší vlastní endpoint `src/pages/sitemap.xml.ts`, v configu integrace nebyla). Mrtvá závislost.
- **`pnpm.overrides`** — zamknuty tranzitivní deps: `vite 7.3.5`, `zod 4.4.3` (verze, které Astro 6.4.6 reálně resolvuje).
- **`.nvmrc`** — přidán (`22.12.0`), `engines.node >=22.12.0` už v package.json bylo.
- **Ověření:** `pnpm build` ✓ — 57 stránek bez chyb.

Tailwind v4 přes `@tailwindcss/vite` + CSS-first `@theme {}` už projekt měl (žádný `tailwind.config.js`, žádný `@astrojs/tailwind`) — migrace nebyla potřeba.

---

## Krok 1 — Syntaxe a sémantika

- **Migrace na Astro 6 Fonts API** (`astro.config.mjs`, `src/layouts/Layout.astro`, `src/styles/global.css`):
  - Fonty přesunuty `public/fonts/` → `src/assets/fonts/` (Astro je teď hashuje a self-hostuje do `_astro/fonts/`).
  - 4 ruční `@font-face` bloky v global.css smazány; 4 ruční `<link rel="preload">` v Layoutu nahrazeny `<Font cssVariable preload />`.
  - Astro generuje metric-compatible fallback fonty automaticky (méně CLS při swapu než ruční `Georgia`/`system-ui` fallback).
  - Tailwind tokeny `--font-serif`/`--font-sans` v `@theme` teď mapují na proměnné z Fonts API.
  - `.htaccess` cache pravidla fungují dál (matchují příponu `.woff2`, ne cestu).
- **Smazán `<meta name="generator">`** (Layout.astro) — prozrazoval verzi Astra (security through obscurity, ale zbytečný signál pro automatizované skenery).
- **Přidán `@types/node`** (dev) — `astro check` padal na `process.env` v astro.config.mjs. Typecheck teď 0 errors / 0 warnings.
- **Raw `<img>` → Astro `<Image>` NEPROVEDENO — záměrně.** Všechny obrázky žijí v `public/` a prochází vlastní Sharp pipeline (`scripts/process-images.mjs`: 1x/@2x + mobile varianty WebP). Astro `<Image>` optimalizuje jen importy ze `src/` — u `public/` cest by nepřinesl nic a migrace ~300 souborů by jen riskovala regrese. Všechny `<img>` mají width/height/loading/decoding/srcset. Detail v reportu.
- **Lightbox `alt=""`** (tvorba/[slug], en/work/[slug]) — prověřeno, NENÍ chyba: JS nastavuje `alt` z `data-alt` při každém renderu, prázdná hodnota je jen initial state zavřeného dialogu.
- **Ověření:** `pnpm build` ✓ 57 stránek, `pnpm typecheck` ✓ 0/0/0.

---

## Krok 2 — Bezpečnost

- **`pnpm audit`:** 1 moderate CVE — `yaml` <2.8.3 (stack overflow, GHSA-48c2-rrv3-qjmp), tranzitivní přes `@astrojs/check` (dev-only). Opraveno overridem `yaml: 2.9.0`. Po opravě: **0 zranitelností**.
- **Native Astro 6 CSP** (`astro.config.mjs` → `security.csp`):
  - Všechny inline `<script>`/`<style>` dostávají SHA-256 hash → **odstraněn `'unsafe-inline'`** ze script-src i style-src (předtím v .htaccess CSP). Reálné zpřísnění: injektovaný skript bez známého hashe se nespustí.
  - `script-src` resources: self + googletagmanager (gtag.js se injektuje dynamicky).
  - Direktivy (img/connect/frame/form-action/object/base-uri/upgrade-insecure-requests) přeneseny z .htaccess; vypuštěny `*.g.doubleclick.net` (web nemá reklamy, jen GA4 analytics).
  - **`.htaccess`**: CSP header zredukován na `frame-ancestors 'none'` — jediná direktiva, kterou `<meta>` CSP přenést neumí. Zbytek (X-Frame-Options, HSTS, Permissions-Policy…) beze změny.
  - `style="border:0"` na Maps iframe (kontakt cs+en) → třída `border-0` — poslední inline style atribut, který by striktní style-src blokoval.
  - **Ověřeno v prohlížeči proti built outputu**: 0 CSP violations, fonty/styly/GSAP/JSON-LD fungují.
- **Meta generator tag** — smazán už v kroku 1.
- **Secrets sken:** žádné FTP credentials, API klíče ani tokeny v repu (prohledáno vč. scripts/, .claude/, send.php). GA Measurement ID a GSC verification token jsou z podstaty veřejné. `send.php` prověřen: origin check, honeypot, rate-limit, header-injection guard, GDPR checkbox vyžadován — bez nálezu.
- **`.env`:** projekt žádné env proměnné nepoužívá (jen dev-time `$PORT`), `.env*` už je v .gitignore. `.env.example` záměrně nepřidán — není co exemplifikovat; přidat až s první reálnou proměnnou.

---

## Krok 3 — Kvalita kódu

- **`src/scripts/animations.ts` — refactor** (144řádkový `init()` → 6 pojmenovaných funkcí):
  - `animateNav / animateHero / animateParallax / animateScrollReveals / animateRingReveal / animateFloats` — každá jedna zodpovědnost.
  - Magická čísla → konstanty `EASE`, `DUR`, `SCROLL_START`, `DESKTOP_MQ`.
  - Varianty up/fade/scale sjednoceny do mapy — odstraněna trojí duplicita téhož bloku.
  - **Oprava console šumu:** hero timeline se stavěla na všech stránkách a GSAP logoval "target not found" pro chybějící prvky (~60 warningů na load). Selektory se teď filtrují podle přítomnosti v DOM (`ifExists`). Ověřeno v prohlížeči: 0 nových warningů, hero animace funguje.
- **`nav.ts`, `filter-pills.ts`, `web-vitals.ts`** — prověřeny, čisté (focus trap, INP-friendly filter přes CSS třídu, vitals s consent guardem). Bez zásahu.
- **CS/EN duplicita stránek** — strukturální nález do reportu (řešení = sloučení do `[locale]` dynamických rout, větší zásah vyžadující schválení).
- **Ověření:** `pnpm typecheck` ✓ 0/0/0, `pnpm build` ✓, vizuální kontrola v prohlížeči ✓.

---

## Krok 4 — Přístupnost (WCAG 2.2 AA)

- **Nav dropdown nedostupný z klávesnice — KRITICKÉ, opraveno** (`Nav.astro`):
  - Podpoložky „Snubní prsteny na míru" a „Opravy šperků" měly `tabindex="-1"` + wrapper trvalé `aria-hidden="true"` → uživatel klávesnice ani odečítačky se k nim z desktop navigace vůbec nedostal (selhání WCAG 2.1.1).
  - Oprava: `invisible` + `group-focus-within:visible` pattern (visibility řídí viditelnost pro AT i tab order zároveň), odstraněn tabindex i aria-hidden. Odstraněn `aria-haspopup` — sliboval ARIA menu widget chování, které disclosure pattern nemá.
  - **Ověřeno v prohlížeči**: focus na rodičovský odkaz → dropdown visible; Tab → podpoložka fokusovatelná; dropdown zůstává otevřený.
- **`scroll-behavior: smooth` podmíněn `prefers-reduced-motion: no-preference`** (global.css) — smooth scroll je animace, vestibulárně citliví uživatelé dostanou okamžitý skok.
- **FAQ accordion** — dekorativní plus ikona dostala `aria-hidden="true"`; native `<details>/<summary>` keyboard ovládání prověřeno (funguje out-of-box).
- **LangSwitcher** — `aria-label` lokalizován („Přepínač jazyka" na CS stránkách, anglicky byl natvrdo).
- **Prověřeno bez nálezu:** heading hierarchie (unikátní h1, logické h2→h3), alt texty (dekorativní `alt=""` + `aria-hidden` správně), focus indikátory (gold-deep 4.9:1, na tmavé gold-soft), touch targets ≥44px, focus trap mobilního menu (inert pozadí), kontrast palety (řešeno předchozím auditem, tokeny dodržené), formulářové labely (for/id), lightbox (native `<dialog>` = focus trap + Esc zdarma).
- **Navíc:** vypnut Shiki highlighter (`markdown.syntaxHighlight: false`) — web nemá markdown obsah a Shiki inline styly kolidovaly s hash-based CSP (build warning).
- **Ověření:** `pnpm build` ✓ bez warningů.

---

## Krok 5 — Výkon a stabilita layoutu (CWV)

- **`min-h-screen` → `min-h-dvh`** — 8 výskytů v 6 souborech (hero sekce: index, zakazkova-tvorba, snubni-prsteny, opravy, en/index, en/custom-jewelry). `100vh` na mobilech ignoruje dynamický browser chrome → přetečení/CLS; `dvh` sleduje reálnou výšku viewportu.
- **Odstraněn globální body fade-in** (global.css `.js body{opacity:0}` + 2 skripty v Layout.astro):
  - Stránka se vykreslovala s `opacity: 0` až do DOMContentLoaded + 0.8s transition — **přímá penalizace LCP** (browser nemůže zaznamenat paint neviditelného obsahu) a závislost viditelnosti obsahu na JS.
  - FOUC, proti kterému to mělo chránit, nehrozí — CSS je inlinované (`inlineStylesheets: 'always'`), render-blocking stylesheet neexistuje.
  - Vstupní dojem nadále obstarávají GSAP entrance animace per-element (zachovány beze změny).
- **Smazán `hero-martin3.webp` (403 kB)** — nikde nereferencovaný mrtvý asset.
- **Hero váhy prověřeny:** všechny 1x heroes 45–92 kB ✓ (limit 200 kB). `@2x` retina varianty 110–276 kB ponechány — rekomprese q70 ušetřila jen ~4 % za cenu dvojité ztrátové komprese (nevyplatí se); efektivní LCP payload pro běžné displeje je 1x.
- **Layout stabilizéry doplněny** (global.css): `.flex-child{min-width:0}`, `.card img{object-fit:cover}`. Už existovalo: box-sizing, img max-width/height auto, overflow-wrap na body.
- **Prověřeno bez nálezu:** width/height na všech obrázcích, `loading="eager" fetchpriority="high"` na hero / `lazy` mimo viewport, LCP preload s imagesrcset, font-weight všude číslem, žádné scroll-driven CSS animace (GSAP za matchMedia), GSAP+web-vitals lazy po idle, GA preconnect.
- **Ověření:** `pnpm build` ✓, vizuální kontrola homepage v prohlížeči ✓.

---

## Krok 6 — Design konzistence

- **`from-[rgba(30,27,24,0.25)]` → `from-text-primary/25`** (index, zakazkova-tvorba, en/index) — gradient overlay na fotkách teď referencuje token místo literálu (stejná barva, stejná alfa).
- **Prověřeno bez zásahu:** spacing tokeny (`section-sm/md/lg`, hero) konzistentně použité; typografická škála fluid clamp z global.css; radius systém dodržen (pill UI / `rounded-[2px]` formuláře a fotorámy / `rounded-2xl` plovoucí panely); hover/focus stavy na všech interaktivních prvcích; CTA styly jednotné přes `Button.astro`.
- **Ponecháno (odvozené od tokenů, do reportu):** rgba s alfou v radial-gradientech (Footer dekor) a scoped CSS lightboxu — hodnoty derivují z gold-primary/text-primary/button-text; převod na `color-mix(...)` by byl jen kosmetický.
- `<meta name="theme-color" content="#F1EEE5">` — literál nutný (meta tag neumí var()), odpovídá `--color-bg-primary`.

---

## Krok 7 — Cookie lišta a Consent Mode v2

- **GA se načítala i bez souhlasu — opraveno** (Layout.astro): gtag.js se dřív injektoval při první interakci/idle bez ohledu na consent (advanced mode = cookieless pingy na Google). Teď **basic mode**: skript se načítá VÝHRADNĚ (a) po kliknutí na „Souhlasím" (banner volá `window.__loadGA()`), nebo (b) deferred pro vracející se návštěvníky s dříve uloženým souhlasem. **Bez souhlasu / při odmítnutí neodejde na Google jediný request** — ověřeno v prohlížeči (interakce, reload, žádný gtag.js v DOM).
- **Consent Mode v2** — `gtag('consent', 'default', { …všechno denied, wait_for_update: 500 })` zachováno + update na granted po souhlasu/z localStorage.
- **CSP past odhalena testem**: Astro CSP hashuje jen *zpracované* skripty — `is:inline` consent/GA skripty striktní CSP tiše blokovala (consent přežíval jen díky pozici před `<meta>` CSP). Oba převedeny na zpracované module skripty (Astro je hashuje automaticky). Deferred provedení je v basic módu bezpečné — gtag.js před souhlasem neexistuje, `gtag()` jen plní dataLayer frontu. Pozor zachováno: dataLayer dostává `arguments` objekty (rest parametr by gtag commandy rozbil).
- **Banner lokalizován** (CookieBanner.astro) — texty byly natvrdo česky i na EN stránkách; teď `locale` prop (heading, body, tlačítka, odkaz na /en/privacy/).
- **Tlačítka Odmítnout/Souhlasím** — už byla rovnocenná (h-12, shodný padding, plná šířka na mobilu) ✓. Keyboard: nativní `<button>` ✓. Volba se ukládá do localStorage ✓.
- **E2E ověřeno v prohlížeči (built output, striktní CSP):** ① bez rozhodnutí: banner viditelný, GA nikde ani po scrollu/kliku, consent default denied v dataLayer; ② souhlas: localStorage granted, gtag.js injektován, banner mizí; ③ odmítnutí + reload: banner se nevrací, GA se nenačte ani po interakcích; ④ mobilní viewport screenshot ✓.
- **Ověření:** `pnpm typecheck` ✓ 0/0/0, `pnpm build` ✓, všechny vykonatelné inline skripty mají SHA-256 hash v CSP ✓.

---

## Krok 8 — Fotky a média

- **Vlastní OG obrázky 1200×630** — nový generátor `scripts/generate-og.mjs` (Sharp, attention/center crop, mozjpeg q82, 38–142 kB). Vygenerováno 7 obrázků do `public/images/og/` z existujících fotek projektu a napojeno přes `ogImage` prop na 12 stránek (CS+EN): kontakt (Martin u ponku), zakázková tvorba (přívěsek quartz), skladem (vltavínový prsten), portfolio (vltavín wide), o dílně (dílna), snubní prsteny (snubáky), opravy (Martin portrét). Vizuálně zkontrolovány všechny výřezy.
- **`og:image:width/height`** doplněno do Layout head (rychlejší první share — scraper nemusí obrázek stahovat kvůli rozměrům). Homepage zůstává na og-default.jpg (1200×630 ✓).
- **Oprava srcset** (kontakt cs+en) — `srcset` odkazoval stejný soubor pro 1x i 2x (@2x verze neexistuje) → odstraněn.
- **Alt texty, rozměry, lazy loading, formáty** — prověřeno v krocích 4–5, bez dalších nálezů. Relevance fotek k sekcím: bez problémů; případné výměny viz report.
- **Ověření:** `pnpm build` ✓, og:image meta zkontrolována v dist na 8 stránkách.

---

## Krok 9 — SEO / AEO / GEO / AIO

- **Product schema opravy** (`src/lib/seo.ts`, `src/data/products.ts`):
  - Odstraněn neplatný `productionDate: 'on-demand'` (schema.org očekává Date — validátor by hlásil chybu).
  - **`availability` přepínač InStock/SoldOut**: nové pole `sold?: boolean` na Product — `sold: true` přepne offer na `schema.org/SoldOut` (stránka se nemaže, drží SERP historii). Všechny kusy aktuálně skladem = beze změny dat.
- **NAP konzistence (GEO)**: footer zobrazoval adresu bez PSČ („Pod Kesnerkou 46, Praha 5") — sjednoceno na `SITE.address.full` → **„Pod Kesnerkou 46, Praha 5, 150 00" znak po znaku identicky** ve footeru, na kontaktu, v JSON-LD i llms.txt. Telefon/e-mail/IČO už konzistentní byly (jediný zdroj `site.ts`).
- **Prověřeno bez zásahu (už implementováno správně):**
  - Unikátní title + description všude, canonical, **obousměrný hreflang cs/en/x-default** (ověřeno v dist na statických i detailových stránkách vč. přeložených slugů).
  - JSON-LD @graph: JewelryStore+LocalBusiness (adresa, telefon, geo 50.058644/14.403715, otevírací doba Po–Pá 9–17), Person (Martin Ševr, E-E-A-T), WebSite+speakable, Product s Merchant Listing poli (vratky, doprava), BreadcrumbList, Service (zakázková/opravy/snubní), CollectionPage+ItemList, FAQPage na zakázkové tvorbě. Všech 57 stránek parsuje validně.
  - Vlastní sitemap.xml endpoint s lastmod + image: + hreflang alternates; robots.txt explicitně povoluje GPTBot, ChatGPT-User, OAI-SearchBot, ClaudeBot, Claude-Web, anthropic-ai, PerplexityBot, Google-Extended a další; llms.txt s NAP, službami a popisem stránek.
  - Klíčové info (kontakt, adresa, služby) v plain HTML bez JS závislosti (statický Astro výstup).
  - Interní prolinkování: opravy-sperku-praha a snubni-prsteny-na-miru linkované z Nav dropdownu (nyní i přístupného) a footeru — žádné orphan stránky.
- **AEO návrhy textů FAQ** (cena zakázky, doba výroby, opravy) → report ke schválení; struktura (FAQ.astro + faqPageSchema) připravena.
- **Ověření:** `pnpm typecheck` ✓, `pnpm build` ✓, JSON-LD parse test na všech stránkách ✓.

---

## Krok 10 — Sloučení CS/EN do sdílených šablon + EN snubní prsteny (schváleno Danielem)

- **8 párů stránek sloučeno do `src/page-templates/`** (Home, CustomJewelry, InStock, Portfolio, About, Contact, ProductDetail, CaseStudy + WeddingRings) — route soubory jsou 5řádkové wrappery, texty v per-locale slovnících, `getStaticPaths` zůstává ve wrapperech. Privacy pár záměrně nesloučen (celostránková právní próza). Netto −864 řádků.
- **Verifikace:** vlastní nástroj `scripts/diff-dist.py` — HTML výstup PŘED a PO refactoru porovnán na všech 57 stránkách (normalizace: whitespace na hranicích tagů, HTML entity, komentáře, pořadí CSP hashů). Výsledek: ✓ IDENTICKÉ. Mezery u inline `<em>` (normalizací maskované) zkontrolovány vizuálně v prohlížeči.
- **Odhalený drift CS/EN (nyní už nemožný):** CS „Tři pravidla" vs 4 karty (EN „Four principles" správně) — ke schválení v reportu; gradient overlay class nekonzistence; CS odkazy bez trailing slash vs EN s; EN chybělo testimonial-zakomentování.
- **Nová stránka `/en/wedding-rings/`** — překlad schválené CS copy (voice & tone: 1. osoba, bez vykřičníků). Zapojeno: `PATH_MAP.weddingRings`, hreflang pár, sitemap alternates, EN nav dropdown („Wedding rings"), `weddingRingsServiceSchema(locale)`, OG obrázek sdílený. Build: 58 stránek.
- **Oprava pre-existující hreflang chyby:** CS-only stránky (opravy) deklarovaly `hreflang="en"` na homepage — mismatched hreflang. Nově `getAlternatePathStrict()`: hreflang se emituje jen při reálném ekvivalentu; opravy teď hreflang nemají vůbec (správně).
- **FAQ opravy (R2)**: zjištěno, že stránka už kompletní FAQ s cenami + FAQPage schema má (návrh v reportu vycházel z nepřesného průzkumu). Ceny (400–900 Kč zmenšení atd.) jdou na web prvním deployem — potvrdit s Martinem.

---

## Krok 11 — Responzivní oprava hero „Zakázková tvorba" (CS i EN)

- **Problém:** scattered fotky byly pozicované procenty viewportu nezávisle na textu → ve středních šířkách (~900–1300 px) a na nižších oknech kolidovaly s nadpisem, podtitulem i tlačítky.
- **Řešení — bezpečné koridory od středu:** text má `max-w-3xl` (768 px) centrovaný; boční fotky se nově pozicují `calc(50% ± ≥390px)` → matematicky nemohou kolidovat na žádné šířce. Šířky fotek přes `clamp()` (plynulé škálování místo skoků).
- **Breakpoint scattered vrstvy md→lg** — pod 1024 px koridory nemají prostor; tablet (768–1023) nově dostává mobilní layout s hero fotkou (vizuálně čistší než ořezané proužky).
- **Adaptivní hustota:** lg = 2 rohové fotky; xl = +4 boční; středové akcenty (nad/pod textem) jen při `min-width:1280px AND min-height:780px` (arbitrary media variant) — na nízkých oknech by narazily do obsahu vertikálně.
- **Ověřeno měřením kolizí v DOM + screenshoty:** 375×812, 768×1024, 1024×768, 1280×700, 1440×900, 1920×1080 — 0 kolizí, 0 horizontal overflow. Sdílená šablona = oprava platí i pro /en/custom-jewelry/.
- **Iterace po feedbacku z produkce (2 kola):** ① kotvení ke středu stahovalo fotky na širokých monitorech k textu; ② kotvení k okrajům viewportu zase kompozici roztrhalo (fotky daleko a malé). **Finální řešení: centrované plátno `max-w-[1600px]`** — kompozice se nad 1600 px přestane roztahovat a drží pohromadě jako původní návrh; pod 1600 px je plátno rovno viewportu a kolizím brání strop šířky `min(%, maxPx, calc(Nvw − 400px))`. Ověřeno 2D kolizním měřením (1280×800: 0 kolizí, šířky fotek 150–266 px) a vizuálně na 1920×1080.

---

## Krok 12 — Červencová vlna zacommitována + otevírací doba (20. 8. 2026)

**Výchozí stav:** poslední commit byl z 11. 7., ale práce z 27.–29. 7. (stránky
Čištění šperků CZ+EN, EN mutace Oprav, přepis `src/lib/seo.ts`, lastmod z gitu,
produkt #20) byla tři týdny nasazená na produkci **bez commitu**. Ověřeno
porovnáním všech 70 stránek: produkce byla byte-identická s necommitnutým
`src/`, lišila se jen v build-date polích.

### Co to způsobovalo
- **Sitemapa lhala.** `gitLastmod()` bere datum posledního commitu dotýkajícího
  se zdrojů stránky. Bez commitu hlásilo 64 z 68 URL datum 10.–11. 7., přestože
  obsah vznikl 27.–29. 7. Google se o změnách nikdy nedozvěděl.
- Tři týdny práce existovaly na jednom disku, `origin` měl jen `main` z 25. 3.

### Opravené chyby
- **`Stříbro · undefined` na CZ i EN homepage.** `HomePage.astro` skládal cenový
  tag natvrdo jako `Stříbro · ${priceSilver}`; produkt #20 je jen ve zlatě a po
  `products.reverse()` spadl do `slice(0, 3)`. Bylo živé na produkci.
- **`send.php`** razítkoval rate-limit před validací — zákazník s překlepem
  v e-mailu dostal 422 a jeho oprava do 30 s narazila na 429. Ztracená poptávka.
  Nově se razítkuje až za úspěšným `mail()`.
- **`.htaccess`** hostová podmínka nepočítala s portem v hlavičce `Host`; stejná
  třída chyby, jaká v 7/2026 poslala `X-Robots-Tag: noindex` na produkci.

### Otevírací doba → po telefonické dohodě
Na přání Martina: zákazníci chodili bez objednání ve chvílích, kdy nebyl
v dílně. Web navíc uváděl Po–Pá 9:00–17:00, zatímco Google Business Profile
Po–Pá 10:00–18:00 — dva zdroje si odporovaly.

- `SITE.hours` je nově `{ cs, en }`, jediný zdroj pravdy
- `openingHoursSpecification` **vypuštěno** z `LocalBusiness`. Schema.org pro
  „jen po domluvě" nemá hodnotu a vymyšlené hodiny Google ukazuje jako závazné.
  Nevracet zpět.
- GBP přepnut na „Otevřeno (bez hlavní otevírací doby)", důvod v popisu firmy

### Adversariální kontrola vlastních změn
32 nálezů → 26 nezávisle ověřeno → 9 potvrzeno. Opraveno:
- `prsten-s-vltavinem-original` neměl `priceSilverEn` → na EN stránkách svítilo
  „13 000 Kč" mezi devatenácti kartami ve formátu „CZK 13,200"
- `goldNote` se u gold-only kusu zahazovalo → karta #20 ukazovala 50 000 Kč bez
  zmínky, že jde o akci; detail ji přitom zobrazoval
- homepage nefiltrovala `sold` → po `reverse()` bere nejnovější kusy, tedy tu
  část katalogu, kde se „prodáno" objeví nejdřív, a karta badge nemá
- hmotnosti se vypisovaly česky i anglicky („Weight: 2,50 g" pod „CZK 19,200")
- FAQ na `/skladem/` říkalo „ideálně po předchozí domluvě" — po zrušení pevné
  doby je to podmínka, ne doporučení
- `/skladem/` se popisovalo jako stříbrný katalog, přestože nejdražší kus je zlatý

### Drobnosti
- `send.php` označuje zprávy ze stagingu v předmětu i těle; do patičky přibyl host
- `ContactForm` nastavuje `novalidate` až z JS — bez JS platí nativní validace
  prohlížeče, takže se neodešle nekompletní formulář a vyplněná data se neztratí
- akční cena #20 prodloužena z 23. 8. na **30. 9. 2026** (`goldNote`, `goldNoteEn`
  i `priceValidUntil` musí zůstat v souladu)
- `git gc` — repo z 105 na 97 MB, 2 960 loose objektů zabaleno
- dokumentace srovnána se skutečností: README (byl defaultní Astro šablona),
  IA v CLAUDE.md (13 CZ/EN párů místo 8 osiřelých CZ cest), sitemap sekce
  v ASTRO-PATTERNS (odkazovala na nepoužívaný `@astrojs/sitemap`)

### Ověření po nasazení
70/70 stránek byte-identických s buildem, 345/345 assetů 200, sitemapy a
`llms.txt` shodné, legacy 301 (`/retizky`, `/puncovni-znacky`) funkční.

### Zůstává otevřené
- ceny zlata `pricesAsOf: '2026-05-12'` — přes tři měsíce staré na 18 produktech
- GSC za 29. 7. – 20. 8. nikdo neviděl; dnešní změny chtějí kontrolu za ~14 dní
- `aggregateRating` čeká na recenze, 12 stříbrných vzorků snubáků na datový soubor
- staging `web.vilim.sbs` běží na buildu z 10. 7. se starým `.htaccess`

---

## Krok 8. 9. 2026 — měření poptávek, ceny do schématu, telefon na mobilu

Vyvoláno rozborem GA4 + GSC (podklad `_audit/analyza-2026-09-07.md`, data `_audit/data-2026-09-07.md`).
**Zjištění, které mění zadání: návštěvnost z Googlu neklesá.** Prokliky/den 5,5 → 11,8 (+114 %),
zobrazení/den 179 → 529 (+195 %) proti baseline 13. 5. – 25. 7. Domnělý propad je artefakt GA4,
které kvůli basic consent mode měří jen souhlasící podmnožinu.

- **Konverzní eventy** (`src/layouts/Layout.astro`, `src/components/ContactForm.astro`) — `tel_click`,
  `whatsapp_click`, `email_click` delegovaným listenerem na `document`; `form_submit` až po `ok:true`
  od `send.php`. Do 8. 9. hlásilo GA4 za 28 dní 488 návštěv a **0,00 klíčových událostí**.
  `/ochrana-osobnich-udaju/` a `/en/privacy/` jsou vyjmuté — kontakt na správce není poptávka.
  **Zbývá založit klíčové události v GA4** (Admin → Události), jinak se sbírají jen jako běžné eventy.
- **Telefon v mobilní liště** (`src/components/Nav.astro`, `src/i18n/{cs,en}.ts`) — mobil je 64 %
  prokliků z Googlu a číslo bylo dostupné až za hamburgerem. 44×44 px, ověřeno na 375 px viewportu
  bez překryvu (logo končí na 69 px, ikona 162–206, přepínač 214–298, hamburger 306–350).
- **Ceny služeb do `hasOfferCatalog`** (`src/lib/seo.ts`) — 7 z 8 `Offer` dostalo `minPrice`.
  Ceny hotových kusů se dopočítávají z `products.ts`, aby se ručně zapsané minimum nerozešlo
  s katalogem. Rytí zůstává bez ceny, na webu žádnou nemá.
- **EN katalog anglicky** (`src/lib/seo.ts`) — dodělávka k `70cda35`; `hasOfferCatalog` jako jediný
  zbytek schématu servíroval anglické mutaci české názvy služeb.
- **`vatID` smazáno** (`src/lib/seo.ts`) — odvozovalo DIČ z IČO, ale Martin plátce DPH není
  (ARES: `stavZdrojeDph: NEEXISTUJICI`). Nepravdivý zákonný identifikátor stál na všech 71 stránkách.
- **Akční cena prstenu #20** (`src/data/products.ts`) — working tree rušil akci (60 000 Kč) a nebyl
  commitnutý, zatímco HEAD držel 50 000 Kč s platností do 30. 9. Build z čistého stromu by zrušenou
  akci vrátil na web i do `Offer`/`priceValidUntil`.
- **Drobnosti** — fallback načtení GSAP 800 ms → 3 s (bez `requestIdleCallback` tahal 45 kB uprostřed
  LCP okna); `preconnect` na googletagmanager pryč (měl `crossorigin`, spojení by se pro `<script src>`
  nereužilo); `non_interaction` z `web-vitals.ts` (parametr Universal Analytics, GA4 ho ignoruje).
- **Ověření:** `pnpm typecheck` 0 chyb, `pnpm build` 71 stránek, konverzní eventy odzkoušeny
  v prohlížeči proti `dataLayer` (CZ i EN, výjimka na privacy potvrzena), konzole bez chyb.

**Vědomě neuděláno:** zrušení preloadu italic řezu Playfair (−73 kB). Astro Fonts API neumí
preloadovat jednotlivou variantu rodiny a rozdělení na dvě rodiny by rozbilo `h1 em`.
Správná cesta je subset fontů, což je samostatná práce.

### Nasazeno 8. 9. 2026 ~13:00

Nahráno přes hPanel File Manager (Hostinger MCP konektor není v session autorizovaný,
Google SSO na Hostingeru není k účtu propojené — přihlášení udělal Daniel ručně).
Nahrán ZIP jen se **změněnými** soubory (76 souborů, 1,74 MB z celkových 47 MB) a rozbalen.

**Past, kterou je potřeba znát:** Extract v hPanel File Manageru má pole „Choose folder name"
jako **povinné** — nejde rozbalit „sem". Řešení: v „Select the destination" dvojklikem na `..`
odnavigovat do `/files/`, jako název složky zadat `public_html` a zaškrtnout „Overwrite existing files".
Chování bylo předem ověřeno testem na `_test_extract` (soubor vytvořený předem přežil vedle
nových souborů z archivu) — **extract slučuje, cílovou složku nemaže**. Bez toho testu by
zásah riskoval 47 MB fotek.

Ověřeno na ostré doméně po nasazení:
- `CZ87639114` 0 výskytů; 7 z 8 `Offer` nese `minPrice`; EN katalog anglicky („Bespoke wedding rings")
- `tel_click` listener na stránce, telefon v mobilní liště
- 10 klíčových URL vrací 200, `/_astro/*.js` 200, hero fotka 200 (nic se neztratilo)
- `Last-Modified: Tue, 08 Sep 2026 11:00:01 GMT`
- Nahrané ZIPy i testovací složka smazány (byly veřejně stažitelné na `/deploy-2026-09-08.zip`) — teď 404

**V GA4 hotovo:** uchovávání dat událostí 2 → 14 měsíců.
**V GA4 zbývá:** označit `tel_click`, `whatsapp_click`, `email_click`, `form_submit` jako klíčové
události. Dnešní GA4 UI to umí jen hvězdičkou u události, která už reálně dorazila — v „Nedávných
událostech" zatím nejsou, protože web běží pár minut a event pošle až návštěvník se souhlasem cookies.
Do té doby zůstávají v seznamu jen `close_convert_lead`, `purchase`, `qualify_lead`, které nikdy nenastaly.

### 9. 9. 2026 — GA4 dokončeno, formulář ověřen

**Kontaktní formulář doručuje.** Testovací poptávka odeslaná 8. 9. z `/kontakt/` Martinovi dorazila.
Tím padá největší riziko z analýzy — web poptávky neztrácel.
Zjištěno u toho, co zůstává otevřené: IP webserveru (147.93.92.199), ze které PHP `mail()` odesílá,
**není v SPF domény** (rozbaleno na 5 `ip4` bloků, ani jeden ji nepokrývá), DKIM chybí, DMARC `p=none`.
Doručování dnes funguje, ale stojí na vodě — při zpřísnění filtrů u Seznamu je tohle první, co selže.
Navíc forwarder `formular@zlatnik-martin.cz` → `zlatnikmartin@email.cz` je ve stavu **Waiting confirmation**:
formuláře se to netýká (`send.php` posílá na `zlatnikmartin@email.cz` napřímo), ale kdo napíše
na `formular@`, tomu se zpráva k Martinovi nedostane.

**Klíčové události v GA4 aktivovány:** `tel_click`, `whatsapp_click`, `form_submit`.
`email_click` zatím nedorazil (na mailto klikne málokdo) — GA4 umí označit jen událost, která už nastala,
takže se doznačí, až přijde.

**Past, která by nafoukla konverze 2×:** stream měl zapnuté *Vylepšené měření → Interakce s formulářem*,
které posílá vlastní `form_submit` — stejný název, jaký posílá náš kód z `ContactForm.astro`.
Každé odeslání by se počítalo dvakrát. **Automatická varianta vypnuta**, náš event ponechán: posílá se
až po `ok:true` od `send.php`, takže neměří odeslání, které na serveru selhalo.
Cena za to je ztráta `form_start` (kolik lidí formulář rozdělá a nedokončí) — při jednotkách poptávek
měsíčně to stejně nebyl použitelný signál.

---

## Krok 10. 9. 2026 — služby a ceny na homepage, geo kotvy, písemná cesta k poptávce

**`main` sloučen** fast-forwardem z `fix/mereni-a-ceny-2026-09-08` (83 commitů — `main` stál před celým
refactorem). Build z `main` je s nasazeným stavem obsahově shodný; liší se jen `priceValidUntil`, které se
odvozuje od dne buildu. **Push na GitHub zablokoval auto-mode klasifikátor — pushnout ručně.**

- **Homepage: sekce „Služby a ceny"** (`src/page-templates/HomePage.astro`) — šest služeb s odkazem na
  servisní stránku (anchor = její cílová fráze), orientační cenou a běžným termínem, CZ i EN. Homepage nese
  ~70 % prokliků z Googlu a v `<main>` dosud neodkazovala na snubní prsteny, opravy, čištění ani řetězy.
  Každé číslo je doslova ze stránky služby; skladem se dopočítává (`minInStockPrice()`).
- **Termín zásnubního prstenu na homepage záměrně chybí** — web si v něm odporuje (`/zakazkova-tvorba/`
  „3–4 týdny", `/snubni-prsteny-na-miru/` FAQ „6–8 týdnů s diamantem"). Rozhodne Martin.
- **Geo kotvy v hero textech**: `/zakazkova-tvorba/` měla v `<main>` 1 267 slov a „Smíchov" ani
  „na zakázku" ani jednou, přestože title zní „Šperky na zakázku Praha" (teď 0→1 obojí). Totéž na
  snubních prstenech (+ cena 18 000 Kč už v heru), opravách a řetězech, CZ i EN.
- **Konverze**: třetí, písemné CTA v patičce (`/kontakt/#form`); na kontaktu formulář nad recenzemi;
  potvrzení odeslání s termínem 24 h a telefonem. „Týž den" web slibuje jen pro telefon a WhatsApp.
- **Technika**: `minInStockPrice()` přesunut do `products.ts` a filtruje prodané kusy (dřív by schéma
  po prodeji nejlevnějšího kusu tvrdilo neexistující cenu); první dvě karty skladem `eager`;
  `czTypo()` v `src/lib/text.ts` pro českou sazbu nových textů.

**Adversariální review** (5 úhlů: fakta, tón a sazba, SEO regrese, a11y, kód; každý nález ověřen
skeptikem): 5 nálezů obstálo, 4 vyvráceny. Opraveno v `e6fc238`:
- patička `sm:flex-wrap` — třetí CTA lámalo popisky uprostřed slova na 640 a 1024–1110 px
- kotva `#form` na obalu formuláře, ne na sekci — na mobilu přistávala na fotce (`order-first`) a
  `scroll-mt-28` se sčítal s globálním `scroll-padding-top`
- „předem zavolejte" u čištění a „Dílnu otevírám po telefonické dohodě" v úvodu sekce — otevírací doba
  se 20. 8. rušila právě proto, že lidé chodili bez ohlášení, „na počkání" by je k tomu znovu svádělo
- „ke zlatníkovi" (vokalizace); karta 03 u snubních neodpovídala fotce
- navíc „se surovým vltavínem" místo „s surovým" (2 produkty, 1 příběh portfolia)

**Ověřeno před nasazením**: typecheck 0/0/0, 71 stránek, JSON-LD 68 bloků / 0 chyb. CTA ve foldu po
prodloužení hero textů: mobil 375×812 na šesti stránkách (nejvíc +54 px u EN), desktop 1280×800
na dvou (nejvíc +30 px, nejtěsnější snubní se 115 px rezervou). Patička na 640/1024/1100 px
bez zalomení. Kotva `#form` na mobilu → první pole formuláře ve foldu.

**Nasazeno** přes hPanel File Manager (74 souborů, ZIP 1,8 MB, postup viz 8. 9.). Ověřeno na ostré
doméně: `Last-Modified: Thu, 10 Sep 2026 13:56:05 GMT`, 11 kontrol obsahu, JSON-LD, stavové kódy. ZIP smazán do koše (404).
`send.php` na GET vrací 303 → `/kontakt/#form-error` (no-JS fallback, který je v repu); 8. 9. ještě
vracel 405 — na serveru zřejmě běžela starší verze souboru. POST bez Origin → 403 JSON, PHP v pořádku.

### 10. 9. 2026 odpoledne — termín zásnubního prstenu, datum vzniku, e-mail

Rozhodnutí Martina ze 10. 9. 2026, předané Danielem.

- **Zásnubní prsten = 3–4 týdny.** Web si dosud odporoval: `/zakazkova-tvorba/` uváděla 3–4 týdny,
  FAQ snubních prstenů řadilo „zásnubní s diamantem" mezi složitější kusy za 6–8 týdnů a meta description
  stránky slibovala 4–8 týdnů. Sjednoceno v CZ i EN (`WeddingRingsPage.astro`); EN meta zkrácena na 143 znaků.
- **`foundingDate` 2004 → `2011-02-24`** podle ARES (ověřeno přímo v API ARES). Mění JSON-LD na všech
  71 stránkách. „20+ let praxe" v textech zůstává, praxe je delší než živnost.
- **Forwarder `formular@` → `zlatnikmartin@email.cz`**: potvrzení znovu odesláno (hPanel → Forwarders → Resend).
  Aktivní bude po Martinově kliku v e-mailu od Hostingeru.
- **SPF/DKIM/DMARC: v pořádku, DNS se neměnil.** hPanel → Emails → Domain settings → Check status =
  MX, SPF, DKIM i DMARC zelené. Tvrzení z 8. 9. („DKIM chybí, IP webserveru mimo SPF") bylo chybné:
  kontrola hledala selektory `hostingermail1/2/3`, Hostinger používá `hostingermail-a/b/c` (aktivní `-a`);
  odchozí pošta ze sdíleného hostingu jde přes `relay.mailchannels.net`, který SPF pokrývá.

**Nasazeno** (71 souborů, ZIP 1,8 MB), `Last-Modified: Thu, 10 Sep 2026 14:20:54 GMT`. Na ostré doméně ověřeno 8 kontrol
(datum, FAQ a meta CZ/EN, sekce Služby a ceny), JSON-LD validní. ZIP smazán do koše (404).

---

## Krok 11. 9. 2026 — e-mail z formuláře: krizové testy, send.php podle norem, cache LiteSpeedu

Zadání Daniela: projít chyby v e-mailu z formuláře, udělat krizové a smoke testy, na nejtěžší úkoly Fable 5.1.

**Jak se testovalo.** Lokálně PHP 8.3 (stejná řada jako produkce podle hPanelu), `mail()` přesměrovaný
do souboru přes `sendmail_path`; každý sestavený e-mail hlídaly invarianty (délka řádku, encoded-words,
CRLF, hlavičky). Sadu 49 útočných případů navrhl Fable 5.1, nálezy prošly adversariálním ověřením.
Na produkci šly jen požadavky **bez `gdpr`** — souhlas se kontroluje jako poslední před `mail()`,
takže e-mail odejít nemohl (`form-log` po testech obsahuje jen řádky `honeypot`).

**Co krizové testy našly na nasazeném `send.php`:**
- řádek těla až 4 000 B při 8bit (RFC 5322: 998) — Exim ≥ 4.95 takovou zprávu vrací, Postfix ji láme uprostřed slova
- předmět jako jedno encoded-word o 366 znacích (RFC 2047: 75); smíšené CRLF/LF v těle; čas v UTC
- NUL bajt → nezachycená výjimka a prázdná 500; `name[]` → Martinovi by přišlo jméno „Array"
- neplatné UTF-8 a BIDI přepínače prošly až do předmětu
- rate-limit: 7 z 8 souběžných odeslání z jedné IP prošlo
- **GET `/send.php` servíroval LiteSpeed z cache** (`X-LiteSpeed-Cache: hit`, stará 405) — oddíl 8 `.htaccess`
  pouštěl do LSCache všechno včetně PHP a přebíjel jeho `Cache-Control: no-store`

**Opraveno v `e49bf69`** (podrobnosti v commit message):
- `send.php`: tělo quoted-printable s jednotným CRLF, předmět dělený na encoded-words, Europe/Prague;
  pole místo řetězce → 400, injekce CR/LF/NUL → 400, neplatné UTF-8 se nahradí; rate-limit pod `flock`
  (8 souběžných → přesně 1 e-mail); IP návštěvníka z e-mailu pryč; bez JS chybová stránka s escapovaným
  textem zákazníka ke zkopírování
- **záznam poptávek** `/files/form-log/RRRR-MM.ndjson` (mimo `public_html`, adresář 0700, 90 dní) —
  `mail()` hlásí jen předání poště, bez záznamu by ztracená poptávka nešla dohledat
- `ContactForm.astro`: timeout 20 s, `aria-disabled`, `maxlength`/`pattern` podle serveru.
  **Past Astra:** v atributu v uvozovkách zahodí zpětná lomítka — `pattern=".*\S.*"` se vyrenderoval
  jako `.*S.*` a formulář by odmítl každé jméno bez velkého S. Proto `pattern={"…\\S…"}`
- `.htaccess`: PHP vyjmuté z LSCache, `error_log` (výchozí log PHP na hostingu) blokovaný

**Ověřeno:** sandbox 78/78, 0 porušených invariantů, PHP bez warningů. Smoke sada 50/50 lokálně
a **73/73 na ostré doméně**: GET a cache, původ požadavku, honeypot, injekce, validace, cesta bez JS,
nic venku (`/error_log` s testovacím souborem → 403, `/form-log/` → 404), 71 souborů bajt po bajtu = dist,
40 náhodných souborů mimo ZIP přežilo extract, JSON-LD 68 bloků, každý inline skript má hash v CSP,
hlavičky 16 URL beze změny proti stavu před nasazením. Živý formulář v prohlížeči: JS běží pod CSP,
odeslání bez souhlasu → hláška serveru, žádná konverze.

**Nasazeno** (73 souborů, ZIP 1,8 MB, sha256 na serveru ověřen), LiteSpeed cache vyčištěná v hPanelu.
ZIP i testovací `error_log` smazány do koše.

**Oprava záznamu z 10. 9.:** věta „`send.php` na GET vrací 303 … 8. 9. ještě vracel 405 — na serveru
zřejmě běžela starší verze" nebyla podložená testem. GET vracel starou 405 z LSCache, skript sám 303 vracel.

**Ostrý test** (se souhlasem Daniela): 11. 9. 2026 20:43 jedna označená poptávka přes živý formulář —
zpráva 2 169 B s odstavcem 1 746 B bez Enteru (starý kód by porušil limit 998 B). Odpověď 200 a zelená
hláška, `form-log` zapsal `odeslano` bez chyby, čas `+02:00`. Konverze nevznikla (bez souhlasu s cookies
zůstal `form_submit` jen ve frontě). Doručení a vzhled zprávy potvrdí Martin.

**Otevřené:** obálkový odesílatel (`ENVELOPE_FROM`) zůstává prázdný — zapne se až podle hlaviček skutečně
doručeného e-mailu (zdroj zkušební zprávy z 11. 9. v email.cz). E-maily s háčky v doméně (IDN) `filter_var`
odmítá — vzácné, zákazník dostane hlášku a může napsat přímo.


---

## 5. 10. 2026: PostHog po souhlasu

Kliky, tepelné mapy, hloubka scrollu, web vitals a záznamy průchodu webem s maskovanými poli formuláře,
jako podklad pro vyhodnocení webu (data si stahuje Signal Loop). Organizace „Zlatnická dílna Praha“
v PostHog EU, projekt 294701, Martin je Owner.

- `src/components/PostHog.astro`: `posthog-js` 1.435.8 (pevná verze) dynamickým importem až po souhlasu.
  Data jdou přes spravovanou proxy PostHogu `k3z.zlatnik-martin.cz` (CNAME u Hostingeru), adblokery ji neznají.
  Úložiště jen localStorage `ph_*`, žádné cookies; IP se neukládá (nastavení projektu).
- **Nový klíč souhlasu `cookie-consent-2`** (`src/lib/souhlas.ts`): nový dodavatel = lišta se zeptá všech
  znovu, starý klíč se maže. Text lišty zmiňuje PostHog, lišta je `ph-no-capture`.
- **Odvolání souhlasu** (čl. 7 odst. 3 GDPR): v patičce tlačítko „Nastavení cookies“ otevře lištu znovu.
  Odmítnutí nejdřív zastaví PostHog, pak GA4 (`ga-disable`) a smaže `_ga*` a `ph_*`. Do teď odvolat nešlo,
  ač to zásady slibovaly.
- Jednotné události pro Signal Loop: `generate_lead` (`form: kontakt`) po potvrzení serveru,
  `contact_click` (`channel`: phone, email, whatsapp, map), `cta_click` se slugem z `data-cta`
  (hero, navigace, patička, detail šperku, realizace). Pole formuláře s osobními údaji `ph-no-capture`.
- CSP: proxy v `script-src` a `connect-src`, `worker-src 'self' blob:` pro nahrávky.
- Zásady (CZ i EN): bod 2.4 PostHog, cookies, zpracovatelé, odvolání; účinnost od 5. 10. 2026.

**Ověřeno lokálně:** bez souhlasu 0 požadavků na proxy a nic `ph_*`; po souhlasu události v projektu
(`$pageview`, `$autocapture`, `$web_vitals`, `contact_click`, `cta_click`, `interni = true`);
po odvolání 0 požadavků a `ph_*` smazané; opětovný souhlas měří znovu. Konzole bez chyb CSP.
Interní návštěvy: `?interni=1` (zruší `?interni=0`).

### 5. 10. 2026 večer: maximum měření (karta v organizaci)

Daniel přidal do organizace kartu, všechny produkty mají limit 0 USD (platí jen bezplatné množství,
nad něj se data zahodí). V projektu: tepelné mapy ze všech stránek, konzole v nahrávkách, nahrávky
90 dní, dotazníky povolené, filtr botů. V kódu `person_profiles: 'always'` (kohorty, retence po lidech;
`identify()` se dál nevolá). Těla a hlavičky požadavků se nenahrávají: POST formuláře nese jméno a e-mail.
Zásady: poloha odhadnutá z IP, chyby stránky, nahrávky 90 dní, ostatní údaje nejvýš 7 let (placený tarif).

### 17. 11. 2026: PostHog bez cookies na všechno do 16. 12. 2026

Daniel Vilím (plná moc za majitele): měsíc úplných dat pro porovnání a model skutečných akcí, stejně jako
Spot Art a Talisman. Bez souhlasu měří samostatná instance posthog-js (`bezcookies`, `cookieless_mode: 'always'`,
`persistence: 'memory'`): zobrazení, odchody, kliky a tepelné mapy, mrtvé kliky, web vitals, chyby,
`generate_lead`, `contact_click`, `cta_click`, zdroj a UTM. Adresy bez parametrů kromě `utm_*`, identifikátory
kliku na reklamu pryč (zůstane `reklama_klik` s názvem parametru). Nahrávky jen se souhlasem. Souhlas daný
během stránky platí od další stránky. Automatizovaný prohlížeč (`navigator.webdriver`) bez souhlasu nic.
17. 12. 2026 00:00 se samo vypne a vrátí se anonymní počty (bod 2.5). V projektu 294701
`cookieless_server_hash_mode = 1`. Zásady CZ/EN bod 2.6, účinnost od 17. 11. 2026, lišta obecněji.

**Ověřeno:** typecheck, build; Playwright nad buildem pod ostrou doménou s odříznutými měřicími hosty
(nerozhodnutý, odmítl, souhlas, souhlas během stránky, webdriver, po konci, těsně před koncem): bez souhlasu
všechny typy událostí s `$posthog_cookieless`, `$raw_user_agent`, `bez_cookies`, úložiště a cookies prázdné;
se souhlasem beze změny. Testovací událost `test_bez_cookies` přijata s hashem `cookieless_…`.
**Úklid 17. 12. 2026:** blok `BEZ_COOKIES` v `src/components/PostHog.astro`, bod 2.6 a odkazy na něj v zásadách.

### 17. 11. 2026 v noci: vše, co PostHog pro web umí

Daniel 17. 11. 2026: „vše, co nástroj PostHog umí“. Doplněno: sledování chyb i se souhlasem (`capture_exceptions`)
a chyby kontaktního formuláře z kódu (`__zlPostHog.chyba`: timeout, síť, chyba serveru, neplatná odpověď; jen slugy)
v obou režimech. Zásady bod 2.4: ankety. Projekt 294701 už měl vše zapnuté (autocapture, chyby, web vitals,
mrtvé kliky, tepelné mapy, ankety, nahrávky 90 dní s konzolí a časováním sítě, cookieless 1).
Záměrně ne: těla a hlavičky požadavků v nahrávkách (POST formuláře nese jméno a e-mail), uvolnění maskování
nahrávek (`maskTextSelector: *` a blok obrázků kvůli raw nahrávek v SBS), LLM observability (web nevolá jazykový
model), Logs (konzole jde v nahrávkách). Ověřeno: Playwright s odříznutými hosty, `$exception` bez souhlasu
i se souhlasem, regrese scénářů A–G beze změny.

---

## 19. 11. 2026: vánoční provoz podle Martinových cedulek

Martin 7. 11. 2026 poslal na WhatsApp fotky cedulek z dílny („dalo by se to tam nějak připsat?“):
opravy přijaté 1. 11.–22. 12. hotové nejdříve v polovině ledna kvůli vánočním zakázkám, úpravy velikosti
do jednoho pracovního týdne, 23. 12. jen vyzvedávání zakázek, 24. 12. 2026–2. 1. 2027 dovolená.

- `src/data/site.ts`: `SEASON` (texty CZ/EN, konec `2027-01-03T00:00+01:00`) a `seasonActive()`.
- `src/components/SeasonNotice.astro`: varianty `full` (opravy, kontakt), `compact` (hero úvodu) a `closure`
  (patička na všech stránkách). Bez rámečku, štítek `label-dot` + odstavec `text-secondary`. Data drží
  nezlomitelné mezery a rozsah „24. 12.–2. 1.“ se na mobilu neláme.
- Build po konci provozu oznámení vynechá; starší build ho po konci schová v prohlížeči (`data-season-until`).
- Úvod CZ/EN pod „Přijímám zakázky“ (+ krok `.hero-season` v hero timeline), hero oprav pod tlačítky,
  hero kontaktu pod nadpisem, patička pod adresou.
- Celostránkový pruh nahoře záměrně ne: navigace je plovoucí `fixed top-4` a všechny stránky jedou s `navOverlay`,
  pruh by navigaci překryl nebo vyžadoval zásah do layoutu všech šablon kvůli šesti týdnům.
- Trvalé texty („většina oprav do 5 pracovních dnů“, FAQ, schéma) beze změny, oznámení je hned u nich.

**20. 11. 2026, Daniel:** v heru úvodu oznámení zapadá. Přesunuto do samostatného pruhu pod hero úvodu
(varianta `band`: pás `bg-gold-soft/45`, nadpis h2, seznam Opravy / Úpravy velikosti / 23. 12. / 24. 12.–2. 1.,
„Děkuji za pochopení“), z hera pryč i s krokem `.hero-season`. Vyskakovací okno na časovač záměrně ne: koliduje
s cookie lištou (0,6 s), na mobilu by zakrylo stránku hned po příchodu a house pravidlo automatické popupy
zakazuje (vilim-ux § 9). Popup jen kdyby dílna byla úplně zavřená a nesměla přijmout poptávku.

**20. 11. 2026 večer, Daniel:** zlatavý pás (`bg-gold-soft/45`, `section-md`) vybočoval z design systému: všechny
sekce úvodu jsou `bg-bg-primary` + `border-b border-border` + `section-lg` a zlatá je jen akcent. Chyba byla, že jsem
před změnou nezměřil ostatní sekce. Nově sekce se stejnou anatomií jako Služby a ceny (štítek, h2 s `em`, řádky
`border-t` s h3 a popisem) a vlevo fotka 4:3 s `PhotoFrame`: skutečný prsten skladem/20 (Zlatý zásnubní prsten
s briliantem, výřez beze změny pixelů, jen zmenšený) vložený do pozadí vygenerovaného ve Figmě (gpt-image-2.5-flare,
varianta B: len, dárková krabička, chvojí, skořice). Adobe obecné generování ani generativní výplň v tomto prostředí
nemá. Na fotce viditelný štítek „AI · Vygenerované pozadí · skutečný prsten“ (čl. 50 AI Act, kompozit s generovaným
pozadím není výjimka; sharp metadata maže, proto viditelný štítek). Odkaz „Prsten z fotky je skladem“ pod seznamem,
na fotce by na mobilu zakryl prsten. Zdroje (pozadí A–C, kompozity, `compose.py`) mimo repo v
`~/weby/Zlatnik martin/Fotky-k-uprave/vanoce-2026/`, na webu `public/images/homepage--vanoce--prsten-darek{,@2x}.{avif,webp}`.

**Úklid po 2. 1. 2027:** smazat `SEASON`, `seasonActive`, `SeasonNotice.astro` a jeho čtyři použití
(sekce v `HomePage`, `RepairsPage`, `ContactPage`, `Footer`) a obrázky `homepage--vanoce--prsten-darek*`.
Zkontrolovat, jestli je prsten skladem/20 pořád skladem; když ne, odkaz z fotky vede na prodaný kus.

---

## 20. 11. 2026: nové logo a favikona

Daniel 20. 11. 2026: monogram „MŠ“ (vznikl při stavbě webu jako náhražka) působil lacině, i na poukazu.
Martin přitom má vlastní znak (Facebook: kruh „Zlatnická dílna · Martin Ševr“ s kresbou briliantu).
Tři směry z GPT Image (A vylepšený znak, B nápis s briliantem místo háčku nad Š, C liniový prsten);
Daniel vybral **B** na web, **A** jako druhou variantu na sítě a tisk.

- Vektory postavené znovu v písmu webu (Playfair Display 500 z variabilního písma, General Sans), text
  převedený na křivky (HarfBuzz + fontTools), briliant kreslený. Zdroj, skript a předlohy:
  `~/weby/Zlatnik martin/brand/logo-2026-11/` (`sestav_logo.py`, SVG, PNG 1080/2400, průhledné varianty).
- Web: `src/components/Logo.astro` (inline SVG, barva `currentColor`). Navigace: nápis `w-[180px]`, na mobilu
  znak Š v kruhu; patička: nápis + podtitulek v HTML (`nav.brandLine`, přeloží se). Monogram pryč z Nav i Footer.
- Pasti: globální `svg { height: auto; max-width: 100% }` a `a { color: inherit }` v `global.css` stojí mimo
  vrstvy Tailwindu a přebíjí utility na SVG i odkazu → rozměr a barvu nese obalový `span`, výšku dopočítá
  poměr stran viewBoxu třídou aspect (inline style by blokovala CSP). Výchozí display na obalu neuvádět, přebil by `hidden`.
- Favikony: tmavý čtverec `#1E1B18`, Š v `#C6A85A` s plným briliantem (čitelné v 16 px); `favicon.svg`,
  `.ico` 16/32/48, PNG 48/96/192, `apple-touch-icon` 180; cache-buster `?v=3` v `Layout.astro`.
- Poukaz (PDF) převezme logo v session voucherů.

---

## 21. 11. 2026: vánoční sekce bez AI, skutečná fotka a vyvážené rozvržení

Daniel 21. 11. 2026: „rozhodně to AI pryč“, fotku z Unsplash; fotka má jít dolů s textem, nebo na výšku a na mobilu
na šířku. Kompozit s vygenerovaným pozadím a štítek AI pryč, místo nich skutečná fotka stromečku se zlatými baňkami
u béžové stěny (Unsplash, volná licence, foto `leGZJdU9j90`, originál v `~/weby/Zlatnik martin/Fotky-k-uprave/vanoce-2026/unsplash/`).
Bez AI není povinnost štítku podle čl. 50.

- Počítač: výřez 4:5 absolutně přes celou výšku textového sloupce (výšku řádku určuje text, fotka ho kopíruje
  shora dolů). `lg:h-full!`: globální `img { height: auto }` v global.css stojí mimo vrstvy a přebíjí utility.
- Mobil (< 1024 px): výřez 4:3 ze středu nad textem.
- Odkaz pod seznamem „Prsten z fotky je skladem“ → „Hotové šperky skladem“ (`/skladem/`, EN `/en/in-stock/`).
- Obrázky `homepage--vanoce--prsten-darek*` z repa pryč. Na serveru je Daniel 21. 11. 2026 nechal smazat: přesunuté mimo web do
  `~/domains/zlatnik-martin.cz/backup-ai-obrazky-20261121/` (0700), živě 404.

---

## 21. 11. 2026: dárkové poukazy (nenasazeno, větev `obsah/poukazy-2026-11`)

Daniel 20. 11. 2026: prodej poukazů jako na Spotartu a Talismanu, bez brány (převod s QR), karta později.
Plán, architektura a kroky před spuštěním v `_audit/poukazy-plan-2026-11-20.md`.

- **Backend PHP** (`server/poukazy/`, na serveru mimo `public_html`): SQLite, objednávka s cenou počítanou serverem,
  QR platba SPAYD (php-qrcode 6.0.1), PDF poukazu Dompdf 3.1.6 (webová písma převedená na TTF), e-maily přes `mail()`,
  stavový automat a podmíněné přepnutí podle Spotartu (dvojí vydání neprojde), podepsané odkazy HMAC, limity pod
  `flock`, emoji pryč (písmo je nemá). Veřejné vstupy `public/api/poukazy/*.php`, zavaděč nepřístupný.
- **Správa** `/api/poukazy/sprava.php`: heslo (hash v `config.php`), CSRF, změny jen POSTem (skenery pošty klikají
  na GET). Vydání po platbě, tisk k zalaminování, předání, uplatnění, zrušení, prodej v dílně, ověření čísla.
- **Stránky** CZ/EN: `/poukazy/` + `/en/gift-vouchers/` (výběr, živý náhled), `.../objednavka|order/`,
  `.../platba|payment/`, `/obchodni-podminky/` + `/en/terms/`, `/odstoupeni-od-smlouvy/` + `/en/withdrawal/`
  (§ 1830a od 1. 1. 2027). Páry v `PATH_MAP`, poukazy a VOP v sitemapě, objednávka a platba noindex.
- Patička: odkaz na poukazy a obchodní podmínky. Vánoční sekce: tlačítko „Darovat poukaz“. Zásady bod 2.7.
- Tisková varianta PDF (Daniel 21. 11.): bílý podklad, značky přehybu, A4 → A5 do kapsy A5.

**Ověřeno lokálně:** celý nákup v prohlížeči (vlastní částka, 2 kusy, věnování s emoji, vyzvednutí), QR přečten
zpět, e-maily rozebrané (multipart, QR inline, 2 PDF přílohy), vydání a opakované vydání, stažení a 404, uplatnění
a opakované uplatnění, prodej v dílně, EN, mobil 375 px. `pnpm typecheck` 0/0/0, build bez chyb.
**Neověřeno:** doručitelnost z Hostingeru (SPF/DKIM), běh na produkčním PHP.
- Logo (21. 11. 2026, směr B z větve `obsah/logo-2026-11`): monogram „MŠ“ v hlavičce PDF poukazu i v náhledu nahrazen
  nápisem „Martin Ševr“ v gold-deep. V PDF SVG s barvou napevno: Dompdf `currentColor` (obrys briliantu) kreslí černě.

---

## 13. 12. 2026: dárkový poukaz pod vánočním provozem

Martin 13. 12. 2026 (WhatsApp, fotka ručně psané cedulky): letos už nic nevyrobí, místo toho dárkový poukaz.
Hodnoty 10 000, 20 000, 30 000, 50 000, 60 000, 100 000, 150 000, 300 000 Kč a jiná na vyžádání; poukaz se musí
využít v plné nebo vyšší hodnotě do dvou let od zakoupení.

- Úvod CZ i EN: sekce `SeasonNotice variant="vouchers"` hned pod pruhem vánočního provozu (`#poukaz`,
  EN `#gift-voucher`). Text vlevo, hodnoty vpravo jako mřížka s linkami (anatomie ceníku, bez rámečků).
  Mřížka 2 sloupce na mobilu, 3 na tabletu, 2 na lg (úzký sloupec, jinak se láme „Kč“), 3 od xl.
- Objednávka: WhatsApp s předvyplněnou větou a telefon (`cta` `vanoce-poukaz-whatsapp` / `-telefon`).
  Online prodej z větve `obsah/poukazy-2026-11` dál čeká na Martinovy údaje (účet, VOP).
- Opravy a kontakt: k odstavci o provozu věta s odkazem na poukaz (`vanoce-poukaz-odkaz`).
- „Obdarovaný(á)“ z cedulky jako „Obdarovaný“, jinak Martinova slova.
- Mizí spolu s vánočním provozem (`SEASON.endsAt`, 3. 1. 2027).

---

## 15. 12. 2026: online prodej poukazů připravený ke spuštění (nenasazeno)

Daniel 14. 12. 2026: spustit převodem před Vánoci, karta až po schválení brány Comgate. Martin 14. 12. poslal účet.

- Sloučený `main` (db5647d). Tlačítko „Darovat poukaz“ ve vánoční sekci pryč, místo něj vede sekce poukazu na úvodu
  na online prodej (`/poukazy/`, EN `/en/gift-vouchers/`, `cta` `vanoce-poukaz-online`), WhatsApp jako druhé tlačítko,
  telefon v textu pro jinou hodnotu a předání v dílně.
- `nastaveni.json` podle cedulky: hodnoty 10 000 až 300 000 Kč, výchozí 10 000, vlastní částka online vypnutá
  (`vlastni: null`, server přijme jen pevné hodnoty, na stránkách věta s telefonem), strop objednávky 600 000 Kč,
  platnost 24 měsíců.
- Texty CZ i EN (výběr, náhled, PDF, VOP): poukaz na šperk na míru, který si obdarovaný sám vymyslí; využití
  v plné nebo vyšší hodnotě, zůstatek se nevyplácí; platnost slovy „dva roky“. VOP: „Nejsem plátce DPH“
  (ARES 14. 12. 2026), účinnost 16. 12. 2026, `verze_vop` 2026-12.
- Prodej v dílně ve správě: strop 1 000 000 Kč (dřív 100 000, nejvyšší hodnota je 300 000).

**Ověřeno lokálně** (`php -S` nad `dist/`, pošta do souborů): výběr a objednávka 20 000 Kč, platební stránka s účtem
229709528/0600 a IBAN, QR přečtený zpět (SPAYD s IBAN, částkou, VS, příjemcem), e-mail zákazníkovi i Martinovi,
server odmítne 12 345 Kč i 3 × 300 000 Kč, PDF CZ i EN, VOP CZ i EN, úvod 1440 px a 375 px bez přetečení.
`pnpm typecheck` 0/0/0, build 81 stránek.
