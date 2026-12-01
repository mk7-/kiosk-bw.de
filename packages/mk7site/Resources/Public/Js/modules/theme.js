import { $$, html, toast } from '@mk7/site/modules/util.js';

// Hell/Dunkel: gespeicherte Wahl > Site-Default > System
const KEY = 'kiosk-theme';
const media = matchMedia('(prefers-color-scheme: dark)');

const stored = () => { try { return localStorage.getItem(KEY); } catch { return null; } };
const apply = (mode) => {
  html.dataset.theme = mode === 'auto' || !mode ? (media.matches ? 'dark' : 'light') : mode;
  document.querySelector('meta[name="theme-color"]')?.setAttribute('content', html.dataset.theme === 'dark' ? '#0c0c0b' : '#ffffff');
};

export function setTheme(mode, announce = true) {
  try { mode === 'auto' ? localStorage.removeItem(KEY) : localStorage.setItem(KEY, mode); } catch {}
  apply(mode);
  if (announce) toast(mode === 'dark' ? 'Dunkler Modus' : mode === 'light' ? 'Heller Modus' : 'Farbschema folgt dem System');
}

export function toggleTheme() {
  setTheme(html.dataset.theme === 'dark' ? 'light' : 'dark');
}

export function theme() {
  apply(stored() || html.dataset.themeDefault || 'auto');
  media.addEventListener('change', () => { if (!stored() && (html.dataset.themeDefault || 'auto') === 'auto') apply('auto'); });
  $$('[data-theme-toggle]').forEach((b) => {
    b.addEventListener('click', toggleTheme);
    b.addEventListener('contextmenu', (e) => { e.preventDefault(); setTheme('auto'); });
  });
}
