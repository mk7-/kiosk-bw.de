import { $$, html, reducedMotion } from '@mk7/site/modules/util.js';

/**
 * Locomotive Scroll v5 (Lenis) — dezentes Soft-Scrolling, Parallax über data-scroll-speed,
 * Reveal über .is-inview. Ohne Soft-Scroll (Setting/Reduced Motion) übernimmt ein
 * IntersectionObserver das Einblenden.
 */
export let scroller = null;

export default async function scroll() {
  html.classList.add('reveal-ok'); // Signal ans Boot-Skript: Einblenden ist in Arbeit
  const smooth = html.dataset.smooth === '1' && !reducedMotion();
  const parallax = html.dataset.parallax === '1' && !reducedMotion();
  if (!parallax) $$('[data-scroll-speed]').forEach((el) => el.removeAttribute('data-scroll-speed'));

  if (smooth || parallax) {
    try {
      const { default: LocomotiveScroll } = await import('@mk7/site/vendor/locomotive-scroll.mjs');
      const lerp = parseFloat(html.dataset.lerp) || 0.12;
      scroller = new LocomotiveScroll({
        lenisOptions: { lerp, smoothWheel: smooth, wheelMultiplier: 0.95, touchMultiplier: 1.4, anchors: { offset: -80 } },
        triggerRootMargin: '-1px -1px -8% -1px',
      });
      window.kioskScroll = scroller;
      // Lenis anhalten, solange ein Dialog offen ist
      document.addEventListener('kiosk:modal', (e) => (e.detail ? scroller.stop() : scroller.start()));
      return;
    } catch (e) {
      console.warn('[kiosk] Locomotive Scroll nicht verfügbar – Fallback', e);
    }
  }
  // Fallback: Reveal per IntersectionObserver
  const io = new IntersectionObserver((entries) => entries.forEach((en) => {
    if (en.isIntersecting) { en.target.classList.add('is-inview'); io.unobserve(en.target); }
  }), { rootMargin: '0px 0px -8% 0px' });
  $$('[data-scroll]').forEach((el) => io.observe(el));
}

export function scrollToTarget(target) {
  const el = typeof target === 'string' ? document.querySelector(target) : target;
  if (!el) return;
  if (scroller?.scrollTo) scroller.scrollTo(el, { offset: -80 });
  else el.scrollIntoView({ behavior: reducedMotion() ? 'auto' : 'smooth' });
}
