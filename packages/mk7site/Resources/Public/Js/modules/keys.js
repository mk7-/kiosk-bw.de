import { $, html, toast } from '@mk7/site/modules/util.js';
import { toggleTheme } from '@mk7/site/modules/theme.js';
import { copyMarkdown } from '@mk7/site/modules/tools.js';

/** Tastenkürzel für Power-User + Raster-Overlay (G) */
const palette = () => $('[data-palette]');
const go = (key) => {
  const url = palette()?.dataset[key];
  if (url) location.href = url;
};

export function toggleGrid() {
  let overlay = $('.grid-overlay');
  if (overlay) { overlay.remove(); return; }
  overlay = document.createElement('div');
  overlay.className = 'grid-overlay';
  overlay.setAttribute('aria-hidden', 'true');
  const cols = parseInt(getComputedStyle(html).getPropertyValue('--cols'), 10) || 12;
  for (let i = 1; i <= cols; i++) {
    const c = document.createElement('i');
    c.style.gridColumn = `col ${i}`;
    overlay.append(c);
  }
  const badge = document.createElement('b');
  badge.textContent = `${cols} Spalten · G zum Ausblenden`;
  overlay.append(badge);
  document.body.append(overlay);
}

// Kürzel-Anzeige: ⌘ am Mac, sonst „Strg“ (Taste funktioniert überall mit beiden)
const isMac = /mac|iphone|ipad/i.test(navigator.userAgentData?.platform || navigator.platform || navigator.userAgent);
const swap = (s) => s.replace(/⌘(\S?)/g, (_, c) => (c ? 'Strg ' + c : 'Strg'));
function modLabels() {
  if (isMac) return;
  document.querySelectorAll('[data-mod]').forEach((el) => {
    if (el.title) el.title = swap(el.title);
    const walk = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
    for (let n; (n = walk.nextNode());) if (n.nodeValue.includes('⌘')) n.nodeValue = swap(n.nodeValue);
  });
}

export function keys() {
  modLabels();
  let prefix = null;
  addEventListener('keydown', (e) => {
    const t = e.target;
    const typing = t.closest?.('input, textarea, select, [contenteditable="true"]');
    if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
      e.preventDefault();
      document.dispatchEvent(new CustomEvent('kiosk:palette'));
      return;
    }
    if (typing || e.metaKey || e.ctrlKey || e.altKey) return;
    if (prefix === 'g') {
      prefix = null;
      ({ h: () => go('home'), c: () => go('cases'), t: () => go('events'), e: () => go('submit'), n: () => go('newsletter'), k: () => go('contact') })[e.key]?.();
      return;
    }
    switch (e.key) {
      case '/': e.preventDefault(); document.dispatchEvent(new CustomEvent('kiosk:palette')); break;
      case '?': $('[data-shortcuts]')?.showModal(); break;
      case 'g': prefix = 'g'; setTimeout(() => (prefix = null), 900); break;
      case 'G': if (html.dataset.gridOverlay === '1') toggleGrid(); break;
      case 'd': toggleTheme(); break;
      case 'm': copyMarkdown(); break;
    }
  });
  if (location.hash === '#raster' && html.dataset.gridOverlay === '1') toggleGrid();
}
