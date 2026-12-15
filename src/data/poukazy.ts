/**
 * Dárkové poukazy: pravidla (sdílená s PHP přes server/poukazy/nastaveni.json) a texty stránek.
 * Průběh a texty podle Spotartu (src/i18n/stranky/poukazy.ts, kosik.ts, objednavka.ts), přepsané
 * do Martinova hlasu (první osoba jednotného čísla, bez vykřičníků a dlouhých pomlček).
 */
import nastaveni from '../../server/poukazy/nastaveni.json';
import type { Locale } from '../i18n';

export const POUKAZY = nastaveni as {
  hodnoty: number[];
  vychozi: number;
  /** null = vlastní částku online nenabízím, jiná hodnota jen po domluvě */
  vlastni: { min: number; max: number; krok: number } | null;
  kusy_max: number;
  celkem_max: number;
  platnost_mesicu: number;
  prevod_lhuta_dnu: number;
  vzkaz_max: number;
  vzkaz_na_lic: number;
  jmeno_venovani_max: number;
  platce_dph: boolean;
};

export const API = {
  objednavka: '/api/poukazy/objednavka.php',
  stav: '/api/poukazy/stav.php',
  odstoupeni: '/api/poukazy/odstoupeni.php',
};

export function kc(n: number, locale: Locale): string {
  if (locale === 'en') return `CZK ${n.toLocaleString('en-GB')}`;
  return `${n.toLocaleString('cs-CZ').replace(/\s/g, ' ')} Kč`;
}

const M = POUKAZY.platnost_mesicu;
const OD = POUKAZY.vlastni?.min ?? Math.min(...POUKAZY.hodnoty);
const DO = POUKAZY.vlastni?.max ?? Math.max(...POUKAZY.hodnoty);

/** Platnost slovy: celé roky jako roky („dva roky“, „two years“), jinak měsíce. */
function platnost(locale: Locale): string {
  const cs = ['', 'rok', 'dva roky', 'tři roky', 'čtyři roky'];
  const en = ['', 'one year', 'two years', 'three years', 'four years'];
  const r = M / 12;
  if (Number.isInteger(r) && r >= 1 && r <= 4) return locale === 'en' ? en[r] : cs[r];
  return locale === 'en' ? `${M} months` : `${M} měsíců`;
}
const P = { cs: platnost('cs'), en: platnost('en') };
export const PLATNOST = P;
const velke = (t: string) => t.charAt(0).toUpperCase() + t.slice(1);

export const TEXTY = {
  cs: {
    vyber: {
      titulek: 'Dárkový poukaz na šperk z dílny v Praze 5 | Martin Ševr',
      popis: `Dárkový poukaz na šperk na míru ze zlatnické dílny v Praze 5. Od ${kc(OD, 'cs')}, platí ${P.cs}. PDF e-mailem, nebo tištěný k vyzvednutí v dílně.`,
      stitek: 'Dárkový poukaz',
      nadpisPre: 'Darujte šperk',
      nadpisEm: 'z mé dílny',
      perex: `Poukaz od ${kc(OD, 'cs')} platí ${P.cs}. Obdarovaný si sám vymyslí šperk na míru a já ho vyrobím.`,
      hodnota: 'Hodnota poukazu',
      vlastni: 'Vlastní částka',
      vlastniPopis: (od: string, do_: string) => `${od} až ${do_}, po stokorunách`,
      jinaHodnota: 'Jinou hodnotu připravím po domluvě, zavolejte mi na',
      castkaChyba: (od: string, do_: string) => `Částka musí být mezi ${od} a ${do_}, po stokorunách.`,
      pokracovat: 'Pokračovat k věnování',
      nahled: 'Náhled poukazu. Věnování doplníte v dalším kroku.',
      jakStitek: 'Jak dárek funguje',
      jakNadpisPre: 'Tři kroky',
      jakNadpisEm: 'k dárku',
      kroky: [
        ['Vyberete hodnotu', `Od ${kc(OD, 'cs')} do ${kc(DO, 'cs')}. Přidáte věnování, které vytisknu na poukaz.`],
        ['Zaplatíte převodem', 'Platební údaje i QR kód pro bankovní aplikaci uvidíte hned po objednávce a přijdou vám e-mailem.'],
        ['Poukaz dostanete', 'Po připsání platby vám pošlu PDF k vytištění. Když chcete, připravím i tištěný poukaz k vyzvednutí v dílně.'],
      ],
      vedetStitek: 'Co je dobré vědět',
      vedetNadpisPre: 'Pravidla',
      vedetNadpisEm: 'poukazu',
      pravidla: [
        ['Platnost', `${velke(P.cs)} od zaplacení. Datum je na poukazu.`],
        ['Na co platí', 'Na šperk na míru, který si obdarovaný sám vymyslí. Poukaz se využívá v plné nebo vyšší hodnotě, rozdíl doplatíte.'],
        ['Více poukazů', 'Sčítají se. Stačí je ukázat při jedné návštěvě.'],
        ['Tištěný poukaz', 'Vyberte v objednávce vyzvednutí v dílně. Poukaz vytisknu a připravím, předem se domluvíme po telefonu.'],
        ['Odstoupení', 'Do 14 dnů od nákupu, pokud poukaz nebyl uplatněn.'],
      ],
      odstoupeniOdkaz: 'Formulář pro odstoupení',
      podminkyOdkaz: 'Obchodní podmínky',
      mateStitek: 'Máte poukaz?',
      mateNadpisPre: 'Zavolejte a',
      mateNadpisEm: 'domluvíme se',
      matePerex: 'Dílnu otevírám po telefonické dohodě. Poukaz ukažte vytištěný nebo v telefonu, jeho hodnotu odečtu z ceny.',
      zavolat: 'Zavolat zlatníkovi',
    },
    objednavka: {
      titulek: 'Věnování a objednávka poukazu | Martin Ševr',
      popis: 'Dokončení objednávky dárkového poukazu.',
      stitek: 'Dárkový poukaz',
      nadpisPre: 'Věnování',
      nadpisEm: 'a objednávka',
      perex: 'Věnování je nepovinné. Platební údaje uvidíte hned po odeslání.',
      poukaz: 'Poukaz',
      zmenit: 'Změnit hodnotu',
      pocet: 'Počet poukazů',
      ubrat: 'Ubrat jeden poukaz',
      pridat: 'Přidat jeden poukaz',
      venovani: 'Věnování',
      nepovinne: 'nepovinné',
      pro: 'Pro koho',
      proPriklad: 'Jméno obdarovaného',
      od: 'Od koho',
      odPriklad: 'Vaše jméno',
      vzkaz: 'Vzkaz',
      zbyva: (n: number) => `zbývá ${n} znaků`,
      vzkazPriklad: 'Přání nebo krátký vzkaz',
      nahledPozn: 'Náhled ukazuje přední stranu. Delší vzkaz vytisknu na rub poukazu. Emoji se na poukaz netisknou.',
      doruceni: 'Doručení',
      doruceniEmail: 'E-mailem jako PDF',
      doruceniEmailPozn: 'Po připsání platby vám pošlu poukaz k vytištění.',
      doruceniVyzvednuti: 'Tištěný k vyzvednutí v dílně',
      doruceniVyzvednutiPozn: 'Poukaz vytisknu a připravím v dílně Pod Kesnerkou 46, předem se domluvíme po telefonu. PDF dostanete také.',
      udaje: 'Vaše údaje',
      jmeno: 'Jméno a příjmení',
      jmenoChyba: 'Napište jméno a příjmení, aspoň dvě písmena.',
      email: 'E-mail',
      emailChyba: 'Napište e-mail ve tvaru jmeno@domena.cz, pošlu na něj poukaz.',
      emailNapoveda: 'Sem přijdou platební údaje a poukaz.',
      telefon: 'Telefon',
      telefonNepovinny: 'nepovinné',
      telefonChyba: 'Napište celé číslo, nebo pole nechte prázdné.',
      telefonNapoveda: 'Jen kdyby s platbou něco nebylo v pořádku.',
      shrnuti: 'Shrnutí',
      doruceniCena: 'Doručení',
      zdarma: 'zdarma',
      celkem: 'Celkem',
      platba: 'Platba',
      platbaPrevod: 'Převodem na účet, s QR kódem pro bankovní aplikaci',
      platbaPozn: (dnu: number) => `Poukaz pošlu po připsání platby, obvykle do 1 pracovního dne. Zaplatit je potřeba do ${dnu} dnů.`,
      souhlas1: 'Souhlasím s ',
      souhlasOdkaz: 'obchodními podmínkami',
      souhlas2: '.',
      souhlasChyba: 'Potvrďte prosím souhlas s obchodními podmínkami.',
      zasady1: 'Od koupě můžete odstoupit do 14 dnů, pokud poukaz nebyl uplatněn. Osobní údaje zpracuji podle ',
      zasadyOdkaz: 'zásad ochrany osobních údajů',
      zasady2: '.',
      odeslat: (castka: string) => `Objednat a zaplatit ${castka}`,
      odesilam: 'Odesílám objednávku…',
      chybaObecna: 'Objednávku se nepodařilo odeslat. Zkuste to prosím znovu, nebo zavolejte na +420 774 598 181.',
      chybaSit: 'Spojení se přerušilo a není jisté, jestli objednávka dorazila. Než ji pošlete znovu, podívejte se prosím do e-mailu, nebo zavolejte na +420 774 598 181.',
      honeypot: 'Web (nechte prázdné)',
    },
    platba: {
      titulek: 'Platba poukazu | Martin Ševr',
      popis: 'Platební údaje a stav objednávky dárkového poukazu.',
      objednavka: 'Objednávka',
      nacitam: 'Načítám stav objednávky…',
      ceka: { stitek: 'Čeká na platbu', nadpis: 'Poukaz pošlu, až dorazí platba', text: 'Platební údaje jsem vám poslal také e-mailem na' },
      poLhute: { stitek: 'Čeká na platbu', nadpis: 'Platba zatím nedorazila', text: 'Lhůta k zaplacení uplynula. Když už jste platili, poukaz vydám, jakmile peníze uvidím. Jinak mi prosím zavolejte na +420 774 598 181.' },
      zaplacena: { stitek: 'Zaplaceno', nadpis: 'Dárek je připravený', text: 'Platba dorazila, poukaz jsem poslal e-mailem na' },
      zrusena: { stitek: 'Zrušeno', nadpis: 'Objednávka je zrušená', text: 'Kdyby šlo o omyl, zavolejte mi prosím na +420 774 598 181.' },
      neexistuje: { stitek: 'Stav neznám', nadpis: 'Objednávku tu nevidím', text: 'Odkaz je možná neúplný. Platební údaje i poukaz najdete v e-mailu, případně mi zavolejte na +420 774 598 181.' },
      udaje: 'Platební údaje',
      castka: 'Částka',
      ucet: 'Číslo účtu',
      iban: 'IBAN',
      vs: 'Variabilní symbol',
      zprava: 'Zpráva pro příjemce',
      kopirovat: 'Kopírovat',
      zkopirovano: 'Zkopírováno',
      qr: 'QR platba',
      qrPozn: 'Naskenujte kód v bankovní aplikaci, údaje se vyplní samy.',
      lhuta: 'Zaplatit do',
      vyzvednuti: 'Tištěný poukaz připravím k vyzvednutí v dílně. Než se vypravíte, zavolejte prosím na +420 774 598 181.',
      stahnout: 'Stáhnout poukaz',
      emailNevidite: 'E-mail nevidíte? Podívejte se do složky Hromadné nebo Spam. Když tam není ani za 10 minut, zavolejte mi na +420 774 598 181.',
      zpet: 'Zpět na poukazy',
    },
  },
  en: {
    vyber: {
      titulek: 'Gift voucher for jewellery from a Prague workshop | Martin Ševr',
      popis: `A gift voucher for bespoke jewellery from a goldsmith workshop in Prague 5. From ${kc(OD, 'en')}, valid for ${P.en}. PDF by email, or printed for collection at the workshop.`,
      stitek: 'Gift voucher',
      nadpisPre: 'Give jewellery',
      nadpisEm: 'from my workshop',
      perex: `A voucher from ${kc(OD, 'en')} is valid for ${P.en}. The recipient designs their own bespoke piece and I make it.`,
      hodnota: 'Voucher amount',
      vlastni: 'Your own amount',
      vlastniPopis: (od: string, do_: string) => `${od} to ${do_}, in steps of 100`,
      jinaHodnota: 'For a different amount, just call me on',
      castkaChyba: (od: string, do_: string) => `The amount must be between ${od} and ${do_}, in steps of CZK 100.`,
      pokracovat: 'Continue to your message',
      nahled: 'Voucher preview. You add your message in the next step.',
      jakStitek: 'How the gift works',
      jakNadpisPre: 'Three steps',
      jakNadpisEm: 'to the gift',
      kroky: [
        ['Choose an amount', `From ${kc(OD, 'en')} to ${kc(DO, 'en')}. Add a message and I print it on the voucher.`],
        ['Pay by bank transfer', 'You see the payment details and a QR code for your banking app straight after ordering, and they come by email too.'],
        ['Receive the voucher', 'Once the payment arrives, I email you a PDF to print. If you like, I also prepare a printed voucher for collection at the workshop.'],
      ],
      vedetStitek: 'Good to know',
      vedetNadpisPre: 'Voucher',
      vedetNadpisEm: 'rules',
      pravidla: [
        ['Validity', `${velke(P.en)} from payment. The date is on the voucher.`],
        ['What it covers', 'Bespoke jewellery the recipient designs themselves. The voucher is used for its full value or more; you pay any difference.'],
        ['Several vouchers', 'They add up. Just show them during one visit.'],
        ['Printed voucher', 'Choose collection at the workshop when ordering. I print it and have it ready, we agree on a time by phone.'],
        ['Withdrawal', 'Within 14 days of purchase, if the voucher has not been used.'],
      ],
      odstoupeniOdkaz: 'Withdrawal form',
      podminkyOdkaz: 'Terms and conditions',
      mateStitek: 'Have a voucher?',
      mateNadpisPre: 'Call me and',
      mateNadpisEm: 'we will arrange it',
      matePerex: 'The workshop opens by phone appointment. Show the voucher printed or on your phone, I deduct its value from the price.',
      zavolat: 'Call the goldsmith',
    },
    objednavka: {
      titulek: 'Message and order | Martin Ševr',
      popis: 'Completing a gift voucher order.',
      stitek: 'Gift voucher',
      nadpisPre: 'Message',
      nadpisEm: 'and order',
      perex: 'The message is optional. You see the payment details straight after sending.',
      poukaz: 'Voucher',
      zmenit: 'Change amount',
      pocet: 'Number of vouchers',
      ubrat: 'Remove one voucher',
      pridat: 'Add one voucher',
      venovani: 'Message',
      nepovinne: 'optional',
      pro: 'For',
      proPriklad: 'Recipient’s name',
      od: 'From',
      odPriklad: 'Your name',
      vzkaz: 'Message',
      zbyva: (n: number) => `${n} characters left`,
      vzkazPriklad: 'A wish or a short note',
      nahledPozn: 'The preview shows the front. A longer message goes on the back of the voucher. Emoji are not printed.',
      doruceni: 'Delivery',
      doruceniEmail: 'By email as a PDF',
      doruceniEmailPozn: 'Once the payment arrives, I email you the voucher to print.',
      doruceniVyzvednuti: 'Printed, for collection at the workshop',
      doruceniVyzvednutiPozn: 'I print the voucher and have it ready at the workshop, Pod Kesnerkou 46. We agree on a time by phone. You get the PDF too.',
      udaje: 'Your details',
      jmeno: 'Full name',
      jmenoChyba: 'Please enter your full name, at least two letters.',
      email: 'Email',
      emailChyba: 'Please enter an email like name@domain.com, I send the voucher there.',
      emailNapoveda: 'Payment details and the voucher come here.',
      telefon: 'Phone',
      telefonNepovinny: 'optional',
      telefonChyba: 'Please enter a full number, or leave the field empty.',
      telefonNapoveda: 'Only in case something is wrong with the payment.',
      shrnuti: 'Summary',
      doruceniCena: 'Delivery',
      zdarma: 'free',
      celkem: 'Total',
      platba: 'Payment',
      platbaPrevod: 'Bank transfer, with a QR code for your banking app',
      platbaPozn: (dnu: number) => `I send the voucher once the payment arrives, usually within 1 working day. Please pay within ${dnu} days.`,
      souhlas1: 'I agree to the ',
      souhlasOdkaz: 'terms and conditions',
      souhlas2: '.',
      souhlasChyba: 'Please confirm that you agree to the terms and conditions.',
      zasady1: 'You can withdraw within 14 days of purchase if the voucher has not been used. I process personal data according to the ',
      zasadyOdkaz: 'privacy policy',
      zasady2: '.',
      odeslat: (castka: string) => `Order and pay ${castka}`,
      odesilam: 'Sending your order…',
      chybaObecna: 'The order could not be sent. Please try again, or call +420 774 598 181.',
      chybaSit: 'The connection dropped and it is not clear whether the order arrived. Before sending it again, please check your email or call +420 774 598 181.',
      honeypot: 'Website (leave empty)',
    },
    platba: {
      titulek: 'Voucher payment | Martin Ševr',
      popis: 'Payment details and status of a gift voucher order.',
      objednavka: 'Order',
      nacitam: 'Loading the order status…',
      ceka: { stitek: 'Awaiting payment', nadpis: 'I will send the voucher once the payment arrives', text: 'I have also emailed the payment details to' },
      poLhute: { stitek: 'Awaiting payment', nadpis: 'The payment has not arrived yet', text: 'The payment period has passed. If you have already paid, I will issue the voucher as soon as I see the money. Otherwise please call me on +420 774 598 181.' },
      zaplacena: { stitek: 'Paid', nadpis: 'The gift is ready', text: 'The payment has arrived and I have emailed the voucher to' },
      zrusena: { stitek: 'Cancelled', nadpis: 'The order is cancelled', text: 'If this is a mistake, please call me on +420 774 598 181.' },
      neexistuje: { stitek: 'Status unknown', nadpis: 'I cannot see this order', text: 'The link may be incomplete. You will find the payment details and the voucher in your email, or call me on +420 774 598 181.' },
      udaje: 'Payment details',
      castka: 'Amount',
      ucet: 'Account number',
      iban: 'IBAN',
      vs: 'Variable symbol',
      zprava: 'Message for recipient',
      kopirovat: 'Copy',
      zkopirovano: 'Copied',
      qr: 'QR payment',
      qrPozn: 'Scan the code in your banking app and the details fill in by themselves.',
      lhuta: 'Pay by',
      vyzvednuti: 'I will have the printed voucher ready for collection at the workshop. Please call +420 774 598 181 before you come.',
      stahnout: 'Download voucher',
      emailNevidite: 'Cannot see the email? Check the Promotions or Spam folder. If it is not there within 10 minutes, call me on +420 774 598 181.',
      zpet: 'Back to vouchers',
    },
  },
} as const;
