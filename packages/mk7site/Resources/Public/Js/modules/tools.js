import { $, $$, copy, toast, fetchMarkdown, markdownUrl } from '@mk7/site/modules/util.js';

/**
 * Seitenwerkzeuge: Teilen (Web Share API), Link kopieren, Markdown kopieren,
 * Vorlesen (Sprachsynthese des Geräts, lokal).
 */
let reading = false;

export async function copyMarkdown() {
  try {
    await copy(await fetchMarkdown(), 'Markdown kopiert – bereit für dein KI-Modell');
  } catch {
    toast('Markdown konnte nicht geladen werden');
  }
}

export async function share(title = document.title, url = location.href) {
  if (navigator.share) {
    try { await navigator.share({ title, url }); return; } catch (e) { if (e.name === 'AbortError') return; }
  }
  copy(url, 'Link kopiert');
}

export function readAloud(button) {
  const synth = window.speechSynthesis;
  if (!synth) return toast('Vorlesen wird von diesem Browser nicht unterstützt');
  if (reading) { synth.cancel(); reading = false; button?.classList.remove('is-done'); return; }
  const parts = $$('main h1, main h2, main h3, main .lead, main .text p, main .text li, main .answer, main dd, main blockquote')
    .filter((el) => el.offsetParent !== null && !el.closest('.palette, nav, form'))
    .map((el) => el.textContent.trim()).filter(Boolean);
  const voices = synth.getVoices();
  const voice = voices.find((v) => v.lang?.startsWith('de') && /natural|premium|enhanced/i.test(v.name)) || voices.find((v) => v.lang?.startsWith('de'));
  reading = true;
  button?.classList.add('is-done');
  parts.forEach((text, i) => {
    const u = new SpeechSynthesisUtterance(text);
    u.lang = 'de-DE';
    if (voice) u.voice = voice;
    u.rate = 1.02;
    if (i === parts.length - 1) u.onend = () => { reading = false; button?.classList.remove('is-done'); };
    synth.speak(u);
  });
  toast('Vorlesen gestartet – erneut tippen zum Stoppen');
}

export function tools() {
  $$('[data-tools]').forEach((bar) => {
    const title = bar.dataset.title || document.title;
    bar.querySelector('[data-share]')?.addEventListener('click', () => share(title));
    bar.querySelector('[data-copy-link]')?.addEventListener('click', () => copy(location.href.split('#')[0], 'Link kopiert'));
    bar.querySelector('[data-copy-md]')?.addEventListener('click', copyMarkdown);
    const read = bar.querySelector('[data-read-aloud]');
    if (read && 'speechSynthesis' in window) {
      read.hidden = false;
      read.addEventListener('click', () => readAloud(read));
    }
  });
  // Filter-Auswahl teilen u. ä.
  $$('[data-share-filter]').forEach((b) => b.addEventListener('click', () => copy(location.href, 'Link zu dieser Auswahl kopiert')));
  addEventListener('pagehide', () => window.speechSynthesis?.cancel());
}
