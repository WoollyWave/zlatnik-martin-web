/** Sdílené pomůcky prohlížeče pro stránky poukazů (formát částky, emoji jako na serveru). */

export function kcText(n: number, locale: 'cs' | 'en'): string {
  if (locale === 'en') return `CZK ${n.toLocaleString('en-GB')}`;
  return `${n.toLocaleString('cs-CZ').replace(/\s/g, ' ')} Kč`;
}

/** Stejný filtr jako PHP cisty_text(): pryč emoji a symboly, které písmo poukazu nemá. */
export function bezEmoji(s: string): string {
  return s.replace(/[\p{So}\p{Sk}\u{FE0F}\u{200D}]/gu, '').replace(/[ \t]+/g, ' ');
}
