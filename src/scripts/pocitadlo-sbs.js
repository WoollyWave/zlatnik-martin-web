/* Anonymní počítadlo příchodů pro SBS (17. 11. 2026, podle počítadla Ordinace Bezručovka a Spot Artu, rozhodnutí 0038).
   Proč: GA4 a PostHog nevidí každého, takže skutečný počet příchodů z reklamy, vyhledávání a AI neznáme. Tady se
   započítá každý příchod na web s vědomím zdroje a SBS z toho skládá denní součty.
   Co se posílá: jen druh (příchod / otevření rezervace), skupina a název zdroje. Žádná adresa stránky, žádný
   identifikátor, cookies ani místní úložiště, nic o zařízení. SBS ukládá jen denní součet (bez IP).
   Nevidí lidi s vypnutým JavaScriptem; číslo je proto spíš dolní odhad. */
(function () {
  'use strict';
  // Nastavení webu: ostrá doména (s i bez www.), napojení v SBS a domény, ze kterých příchod není nový
  // (vlastní web a náhledy; Zlatník nemá rezervaci ani platební bránu, formulář jde na vlastní send.php).
  const DOMENA = 'zlatnik-martin.cz';
  const NAPOJENI = '01a1e6ee-4fd3-7623-a161-deab13f6c19c';
  const VLASTNI = [DOMENA, 'pages.dev', 'workers.dev', 'netlify.app'];
  const host0 = location.hostname.replace(/^www\./, '');
  // Náhledy a provozní kontrola (?sbs_test) se nepočítají.
  if (host0 !== DOMENA || new URLSearchParams(location.search).has('sbs_test')) return;
  const endpoint = 'https://app.vilim.sbs/api/v1/beacon/' + NAPOJENI;

  function send(m, g, s) {
    const body = JSON.stringify({m, g, s});
    try {
      if (navigator.sendBeacon && navigator.sendBeacon(endpoint, new Blob([body], {type:'text/plain'}))) return;
    } catch (_) {}
    try { fetch(endpoint, {method:'POST', body, mode:'no-cors', keepalive:true, credentials:'omit'}); } catch (_) {}
  }

  // --- třídění zdroje (zjednodušené třídění Spot Artu, worker/zdroj.js) ---
  const slug = t => String(t).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
    .replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '').slice(0, 40) || 'jiny';
  const on = (host, list) => list.some(d => host === d || host.endsWith('.' + d));
  const AI = [['chatgpt', ['chatgpt.com', 'chat.openai.com', 'openai.com'], ['chatgpt', 'chatgpt.com', 'openai']],
    ['perplexity', ['perplexity.ai'], ['perplexity']], ['gemini', ['gemini.google.com'], ['gemini']],
    ['copilot', ['copilot.microsoft.com', 'copilot.com'], ['copilot']], ['claude', ['claude.ai'], ['claude']]];
  const SEARCH = [['seznam', ['search.seznam.cz', 'seznam.cz'], ['seznam', 'seznam.cz']], ['mapy_cz', ['mapy.cz', 'mapy.com'], ['mapy.cz']],
    ['bing', ['bing.com'], ['bing']], ['duckduckgo', ['duckduckgo.com']], ['ecosia', ['ecosia.org']], ['brave', ['search.brave.com']]];
  const SOCIAL = [['instagram', ['instagram.com'], ['ig', 'instagram']], ['facebook', ['facebook.com', 'fb.com', 'messenger.com'], ['fb', 'facebook']],
    ['tiktok', ['tiktok.com'], ['tiktok']], ['youtube', ['youtube.com', 'youtu.be'], ['youtube']], ['linkedin', ['linkedin.com'], ['linkedin']],
    ['x', ['x.com', 't.co', 'twitter.com'], ['twitter', 'x']], ['whatsapp', ['whatsapp.com'], ['whatsapp']]];
  const MAIL = ['email.seznam.cz', 'mail.google.com', 'outlook.live.com', 'outlook.office.com', 'posta.centrum.cz', 'email.cz'];
  const PAID = /^(cpc|ppc|paid|paidsearch|paid[_-]?social|display|cpm|banner|ads?)$/;
  const PAID_UTM = {google:'google_ads', adwords:'google_ads', seznam:'sklik', sklik:'sklik', bing:'microsoft_ads', microsoft:'microsoft_ads'};

  // Vrátí [skupina, zdroj], nebo null, když nejde o příchod (pohyb po webu, návrat z Reservia, obnovení).
  function arrival() {
    const nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
    if (nav && nav.type !== 'navigate') return null;
    let host = '';
    try { host = document.referrer ? new URL(document.referrer).hostname.toLowerCase().replace(/^www\./, '') : ''; } catch (_) {}
    if (host && on(host, VLASTNI)) return null;
    const p = new URLSearchParams(location.search);
    const utm = (p.get('utm_source') || '').trim().toLowerCase();
    const medium = (p.get('utm_medium') || '').trim().toLowerCase();
    const find = list => list.find(([, d, u = []]) => (host && on(host, d)) || (utm && u.includes(utm)));
    if (p.has('gclid') || p.has('gbraid') || p.has('wbraid') || p.has('gad_source')) return ['paid', 'google_ads'];
    if (p.has('sznclid')) return ['paid', 'sklik'];
    if (p.has('msclkid')) return ['paid', 'microsoft_ads'];
    if (PAID.test(medium)) { const k = find(SOCIAL); return ['paid', PAID_UTM[utm] || (k ? k[0] : slug(utm || host || 'jiny'))]; }
    const ai = find(AI);
    if (ai) return ['ai', ai[0]];
    const box = host && MAIL.find(d => on(host, [d]));
    if (medium === 'email' || medium === 'e-mail' || box) return ['email', slug(box || utm || 'e-mail')];
    if (host && /^(maps\.)?google\.[a-z.]{2,6}$/.test(host)) return ['search', host.startsWith('maps.') ? 'mapy_google' : 'google'];
    if (!host && ['google', 'gbp', 'gmb'].includes(utm)) return ['search', utm === 'google' ? 'google' : 'mapy_google'];
    const se = find(SEARCH);
    if (se) return ['search', se[0]];
    const so = find(SOCIAL);
    if (so || medium === 'social') return ['social', so ? so[0] : slug(utm || host || 'jiny')];
    if (!host && p.has('fbclid')) return ['social', 'facebook_nebo_instagram'];
    if (host) return ['referral', slug(host)];
    if (utm) return ['referral', slug(utm)];
    return ['direct', ''];
  }

  const src = arrival();
  let counted = false;
  function countArrival() {
    if (counted || !src) return;
    counted = true;
    send('arrival', src[0], src[1]);
  }
  // Stránka přednačtená Googlem nebo prohlížečem se započítá, až ji člověk opravdu otevře.
  if (document.prerendering) document.addEventListener('prerenderingchange', countArrival, {once:true});
  else countArrival();

  // Otevření rezervace nejvýš jednou na stránku. Zdroj známe jen u stránky, na kterou člověk přišel;
  // po přechodu po webu se nic nepamatuje, proto „unknown“.
  let opened = false;
  function bookingOpen() {
    if (opened) return;
    opened = true;
    send('booking_open', src ? src[0] : 'unknown', src ? src[1] : '');
  }
  // Odkaz nebo tlačítko rezervace označené data-sbs-rezervace (na webu bez rezervace se nic nestane).
  document.addEventListener('click', e => {
    const a = e.target.closest && e.target.closest('[data-sbs-rezervace]');
    if (a) bookingOpen();
  });
})();
