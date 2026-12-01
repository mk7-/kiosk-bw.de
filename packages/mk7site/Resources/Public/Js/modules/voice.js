import { toast } from '@mk7/site/modules/util.js';

/**
 * Spracheingabe über die Web Speech API des Browsers.
 * Hinweis: Chrome/Edge/Safari verarbeiten Audio ggf. beim Hersteller — deshalb
 * erscheint vor der ersten Nutzung ein einmaliger Hinweis (keine Aufnahme auf kiosk-bw.de).
 */
const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
export const voiceSupported = !!Recognition;
const NOTICE = 'kiosk-voice-ok';

function consent() {
  try { if (localStorage.getItem(NOTICE)) return true; } catch {}
  const ok = confirm('Sprachsteuerung nutzt die Spracherkennung deines Browsers. Je nach Browser wird das Audio dafür beim Browser-Hersteller verarbeitet – nicht auf kiosk-bw.de.\n\nFortfahren?');
  if (ok) { try { localStorage.setItem(NOTICE, '1'); } catch {} }
  return ok;
}

/** @returns {Promise<string>} erkannter Text */
export function listen({ button, interim } = {}) {
  return new Promise((resolve, reject) => {
    if (!Recognition) return reject(new Error('unsupported'));
    if (!consent()) return reject(new Error('declined'));
    const rec = new Recognition();
    rec.lang = 'de-DE';
    rec.interimResults = true;
    rec.maxAlternatives = 1;
    let final = '';
    button?.classList.add('is-listening');
    button?.setAttribute('aria-pressed', 'true');
    rec.onresult = (e) => {
      let text = '';
      for (const r of e.results) text += r[0].transcript;
      final = text;
      interim?.(text);
    };
    rec.onerror = (e) => { toast(e.error === 'not-allowed' ? 'Mikrofon nicht freigegeben' : 'Nicht verstanden – nochmal?'); };
    rec.onend = () => {
      button?.classList.remove('is-listening');
      button?.setAttribute('aria-pressed', 'false');
      final.trim() ? resolve(final.trim()) : reject(new Error('empty'));
    };
    rec.start();
    toast('Ich höre zu …', 1800);
  });
}

/**
 * Einfache deutsche Sprachbefehle. Rückgabe: { action, value } oder null (→ Suche/Frage)
 *   „Gehe zu Termine“, „Öffne Use Cases“, „Zeige Use Cases Musik“, „Dunkler Modus“,
 *   „Vorlesen“, „Nach oben“, „Case einreichen“, „Kopiere Markdown“
 */
export function parseCommand(text) {
  const t = text.toLowerCase().replace(/[.!?]/g, '').trim();
  const m = (re) => t.match(re);
  if (m(/^(dunkel|dunkler modus|dark mode|nachtmodus)/)) return { action: 'theme', value: 'dark' };
  if (m(/^(hell|heller modus|light mode|tagmodus)/)) return { action: 'theme', value: 'light' };
  if (m(/^(vorlesen|lies vor|lies mir|seite vorlesen)/)) return { action: 'read' };
  if (m(/^(stopp|stop|ruhe|aufhören)/)) return { action: 'stop' };
  if (m(/^(nach oben|zum anfang|hoch)/)) return { action: 'top' };
  if (m(/(markdown|als text) (kopieren|kopiere)|kopiere (das )?markdown/)) return { action: 'markdown' };
  if (m(/(einreichen|case einreichen|use case melden)/)) return { action: 'go', value: 'submit' };
  if (m(/^(startseite|home|zur startseite)/)) return { action: 'go', value: 'home' };
  if (m(/(newsletter)/)) return { action: 'go', value: 'newsletter' };
  if (m(/(kontakt)/) && t.length < 25) return { action: 'go', value: 'contact' };
  let r = m(/^(?:zeig(?:e)?(?: mir)?|filter(?:e)?|finde)\s+(?:alle\s+)?(?:use\s?cases?|cases?|beispiele)(?:\s+(?:aus|zu|zum|zur|für|in|im|der|die|das))*\s*(.*)$/);
  if (r) return { action: 'cases', value: r[1].trim() };
  r = m(/^(?:geh(?:e)?|navigier(?:e)?|öffne|wechsel(?:e)?)\s+(?:zu|zur|zum|nach|auf)?\s*(?:den|die|das|der)?\s*(.+)$/);
  if (r) {
    const target = r[1].trim();
    if (/termin|tour|workshop|veranstaltung|event/.test(target)) return { action: 'go', value: 'events' };
    if (/use ?case|case|beispiel/.test(target)) return { action: 'go', value: 'cases' };
    if (/einreich/.test(target)) return { action: 'go', value: 'submit' };
    if (/start|home/.test(target)) return { action: 'go', value: 'home' };
    return { action: 'navigate', value: target };
  }
  if (m(/^(nächste|kommende) termine?/)) return { action: 'go', value: 'events' };
  return null;
}
