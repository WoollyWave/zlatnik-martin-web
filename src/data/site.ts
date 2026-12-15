/**
 * Brand a kontaktní konstanty.
 * Jediný zdroj pravdy — když se cokoli změní, mění se tady a propaguje se napříč webem.
 */
export const SITE = {
  name: 'Martin Ševr, Zlatnická dílna',
  shortName: 'Martin Ševr',
  description: 'Zlatnictví a zlatnická dílna v Praze 5 na Smíchově. Ruční výroba šperků ze zlata, stříbra a přírodních kamenů na zakázku. Každý kus originál.',
  url: 'https://www.zlatnik-martin.cz',

  phone: '+420774598181',
  phoneDisplay: '+420 774 598 181',
  phoneHref: 'tel:+420774598181',
  whatsapp: 'https://wa.me/420774598181',
  email: 'zlatnikmartin@email.cz',
  emailHref: 'mailto:zlatnikmartin@email.cz',
  ico: '87639114',

  // Datum platnosti orientačních cen zlata (jeden zdroj pravdy — listing i zakázka
  // ho zobrazují, ať nedrží build-time datum rozporné s goldNote produktů). ISO.
  pricesAsOf: '2026-05-12',

  address: {
    street: 'Pod Kesnerkou 46',
    city: 'Praha 5',
    postal: '150 00',
    country: 'CZ',
    full: 'Pod Kesnerkou 46, Praha 5, 150 00',
  },

  social: {
    instagram: 'https://www.instagram.com/zlatnicka_dilna_martin_sevr/',
    facebook: 'https://www.facebook.com/MartinSevr',
  },

  /* Pevná otevírací doba zrušena 20. 8. 2026 na přání Martina — zákazníci
     chodili bez objednání ve chvílích, kdy nebyl v dílně. Web, LocalBusiness
     schema i Google Business Profile teď shodně uvádějí dohodu předem. */
  hours: {
    cs: 'Po telefonické dohodě',
    en: 'By phone appointment',
  },
} as const;

/* Vánoční provoz 2026 podle Martinových cedulek (WhatsApp 7. 11. 2026).
   Zobrazuje SeasonNotice.astro: pruh pod hero úvodu, odstavec u oprav a kontaktu, patička.
   Build po `endsAt` ho vynechá, starší build ho po `endsAt` schová v prohlížeči.
   Po 2. 1. 2027 smazat i s komponentou. */
export const SEASON = {
  endsAt: '2027-01-03T00:00:00+01:00',
  cs: {
    label: 'Provoz o Vánocích',
    heroStatus: 'Nové zakázky od ledna',
    intake: 'Do nového roku nepřijímám nové zakázky.',
    repairs: 'Opravy přijaté od 1. 11. do 22. 12. budou hotové nejdříve v polovině ledna, protože teď vyrábím vánoční zakázky.',
    resizing: 'Úpravy velikosti stihnu i v tomto období do jednoho pracovního týdne.',
    closure: '23. 12. jen vyzvedávání hotových zakázek, od 24. 12. do 2. 1. mám dovolenou.',
    thanks: 'Děkuji za pochopení.',
    bandLabel: 'Vánoce 2026',
    bandHeadingPre: 'Provoz o',
    bandHeadingEm: 'Vánocích',
    rows: [
      { term: 'Nové zakázky', text: 'Do nového roku je nepřijímám.' },
      { term: 'Opravy', text: 'Přijaté od 1. 11. do 22. 12. budou hotové nejdříve v polovině ledna, protože teď vyrábím vánoční zakázky.' },
      { term: 'Úpravy velikosti', text: 'I v tomto období do jednoho pracovního týdne.' },
      { term: '23. 12.', text: 'Jen vyzvedávání hotových zakázek.' },
      { term: '24. 12.–2. 1.', text: 'Dovolená, dílna je zavřená.' },
    ],
    photoAlt: 'Vánoční stromeček se zlatými a bílými baňkami a světýlky u béžové stěny',
    productLink: 'Hotové šperky skladem',
    productHref: '/skladem/',
    closureShort: '23. 12. jen vyzvedávání zakázek, 24. 12.–2. 1. dovolená.',
    /* Dárkový poukaz podle Martinovy cedulky (WhatsApp 13. 12. 2026). Objednává se zprávou nebo telefonem,
       online prodej poukazů je na větvi obsah/poukazy-2026-11 a čeká na Martinovy údaje. */
    vouchers: {
      anchor: 'poukaz',
      label: 'Vánoční dárek',
      headingPre: 'Dárkový',
      headingEm: 'poukaz',
      lead: 'Letos vám bohužel už nic vyrobit nestihnu. Můžete však přesto potěšit, a to dárkovým poukazem v různých hodnotách. Obdarovaný si tak sám vymyslí šperk na míru.',
      terms: 'Poukaz je třeba využít v plné nebo vyšší hodnotě, a to do dvou let od zakoupení.',
      order: 'Poukaz koupíte online. Zaplatíte převodem přes QR kód a do e-mailu vám přijde v PDF.',
      orderOther: 'Jinou hodnotu nebo předání v dílně domluvíme přes WhatsApp, nebo zavolejte na',
      valuesLabel: 'Hodnoty poukazu',
      values: ['10 000 Kč', '20 000 Kč', '30 000 Kč', '50 000 Kč', '60 000 Kč', '100 000 Kč', '150 000 Kč', '300 000 Kč'],
      otherValue: 'Jiná hodnota',
      otherNote: 'na vyžádání',
      ctaOnline: 'Koupit poukaz online',
      onlineHref: '/poukazy/',
      ctaWhatsapp: 'Napsat přes WhatsApp',
      whatsappText: 'Dobrý den, mám zájem o dárkový poukaz v hodnotě ',
      short: 'Místo šperku můžete letos darovat',
      shortLink: 'dárkový poukaz',
      shortHref: '/#poukaz',
    },
  },
  en: {
    label: 'Christmas at the workshop',
    heroStatus: 'New commissions from January',
    intake: 'I am not taking new commissions until the new year.',
    repairs: 'Repairs taken in between 1 November and 22 December will be ready in mid-January at the earliest, as I am making Christmas commissions now.',
    resizing: 'Resizing still takes no more than one working week.',
    closure: 'On 23 December I only hand over finished orders. From 24 December to 2 January I am on holiday.',
    thanks: 'Thank you for understanding.',
    bandLabel: 'Christmas 2026',
    bandHeadingPre: 'Christmas',
    bandHeadingEm: 'at the workshop',
    rows: [
      { term: 'New commissions', text: 'Not taking any until the new year.' },
      { term: 'Repairs', text: 'Taken in between 1 November and 22 December, ready in mid-January at the earliest, as I am making Christmas commissions now.' },
      { term: 'Resizing', text: 'Still within one working week.' },
      { term: '23 December', text: 'Collection of finished orders only.' },
      { term: '24 December – 2 January', text: 'Holiday, the workshop is closed.' },
    ],
    photoAlt: 'Christmas tree with gold and white baubles and fairy lights by a beige wall',
    productLink: 'Jewellery in stock',
    productHref: '/en/in-stock/',
    closureShort: '23 December collection only, closed 24 December – 2 January.',
    vouchers: {
      anchor: 'gift-voucher',
      label: 'A Christmas gift',
      headingPre: 'Gift',
      headingEm: 'voucher',
      lead: 'Unfortunately I can no longer make anything new before Christmas this year. You can still give a gift voucher in a range of values, and the recipient designs their own made-to-measure piece.',
      terms: 'The voucher must be used for its full value or more, within two years of purchase.',
      order: 'Buy the voucher online. You pay by bank transfer with a QR code and receive it as a PDF by email.',
      orderOther: 'For a different amount or collection at the workshop, message me on WhatsApp or call',
      valuesLabel: 'Voucher values',
      values: ['CZK 10,000', 'CZK 20,000', 'CZK 30,000', 'CZK 50,000', 'CZK 60,000', 'CZK 100,000', 'CZK 150,000', 'CZK 300,000'],
      otherValue: 'Other value',
      otherNote: 'on request',
      ctaOnline: 'Buy a voucher online',
      onlineHref: '/en/gift-vouchers/',
      ctaWhatsapp: 'Message on WhatsApp',
      whatsappText: 'Hello, I would like a gift voucher worth ',
      short: 'Instead of jewellery, this year you can give a',
      shortLink: 'gift voucher',
      shortHref: '/en/#gift-voucher',
    },
  },
} as const;

/** Platí vánoční provoz v okamžiku buildu? */
export const seasonActive = (now: Date = new Date()) => now < new Date(SEASON.endsAt);
