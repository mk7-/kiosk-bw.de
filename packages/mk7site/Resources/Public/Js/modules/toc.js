import { $$ } from '@mk7/site/modules/util.js';

/** Inhaltsnavigation im Use Case: aktuellen Abschnitt markieren */
export default function toc() {
  const links = $$('nav.toc a[href^="#"]');
  const map = new Map(links.map((a) => [a.getAttribute('href').slice(1), a]));
  const io = new IntersectionObserver((entries) => entries.forEach((e) => {
    if (e.isIntersecting) { links.forEach((l) => l.classList.remove('is-current')); map.get(e.target.id)?.classList.add('is-current'); }
  }), { rootMargin: '-30% 0px -60% 0px' });
  map.forEach((_, id) => { const el = document.getElementById(id); if (el) io.observe(el); });
}
