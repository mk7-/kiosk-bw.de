import { $, html } from '@mk7/site/modules/util.js';

// Fixer Header: Hintergrund ab Scroll, Ausblenden beim Runterscrollen, Mobile-Menü,
// helle Schrift über dunklen Cover-Heros
export function header() {
  const bar = $('body > header');
  if (!bar) return;
  // Schwellen gegen Zittern: Weiches Scrollen federt beim Ausrollen um Bruchteile zurück — der Header
  // kommt erst nach SHOW px am Stück nach oben und geht erst nach HIDE px am Stück nach unten.
  const SHOW = 40, HIDE = 8;
  let turn = scrollY; // Umkehrpunkt: tiefste Stelle (Header sichtbar) bzw. höchste Stelle (Header weg)
  let ticking = false;
  const update = () => {
    const y = scrollY;
    html.classList.toggle('is-scrolled', y > 8);
    html.classList.toggle('is-scrolled-half', y > innerHeight / 2); // z. B. Störer „blendet aus“ erst nach 50vh
    const hidden = html.classList.contains('is-hidden');
    if (y <= 240) {
      html.classList.remove('is-hidden');
      turn = y;
    } else if (!html.classList.contains('menu-open') && !bar.contains(document.activeElement)) {
      if (hidden) {
        turn = Math.max(turn, y);
        if (turn - y >= SHOW) { html.classList.remove('is-hidden'); turn = y; }
      } else {
        turn = Math.min(turn, y);
        if (y - turn >= HIDE) { html.classList.add('is-hidden'); turn = y; }
      }
    }
    ticking = false;
  };
  addEventListener('scroll', () => { if (!ticking) { requestAnimationFrame(update); ticking = true; } }, { passive: true });
  update();

  // Heller Header über dunklem Seitenanfang: Cover-Hero mit Bild oder erster Abschnitt invertiert/Fuß
  const first = $('main > section:first-child');
  const firstHero = first && ((first.matches('.hero.cover:not(.visual-inset)') && first.querySelector('figure.visual')) || first.matches('.theme-invert, .theme-foot')) ? first : null;
  if (firstHero) {
    html.classList.add('on-dark');
    new IntersectionObserver(([e]) => html.classList.toggle('on-dark', e.isIntersecting), { rootMargin: '-60px 0px -100% 0px' }).observe(firstHero);
  }

  const toggle = $('[data-menu]');
  const nav = $('#nav');
  const setOpen = (open) => {
    html.classList.toggle('menu-open', open);
    toggle?.setAttribute('aria-expanded', String(open));
    if (open) nav?.querySelector('a')?.focus();
  };
  toggle?.addEventListener('click', () => setOpen(!html.classList.contains('menu-open')));
  nav?.addEventListener('click', (e) => { if (e.target.closest('a')) setOpen(false); });
  addEventListener('keydown', (e) => { if (e.key === 'Escape' && html.classList.contains('menu-open')) { setOpen(false); toggle?.focus(); } });
}
