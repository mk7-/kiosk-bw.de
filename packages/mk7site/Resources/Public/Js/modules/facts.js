import { $$, reducedMotion } from '@mk7/site/modules/util.js';

/** Kennzahlen zählen beim Einblenden hoch (nur reine Zahlen, z. B. „5“, „1.200“, „98 %“) */
export default function facts() {
  const els = $$('[data-count]').filter((el) => /^\D*[\d.]+\D*$/.test(el.dataset.count));
  if (reducedMotion() || !els.length) return;
  const io = new IntersectionObserver((entries) => entries.forEach(({ target, isIntersecting }) => {
    if (!isIntersecting) return;
    io.unobserve(target);
    const [, pre, num, post] = target.dataset.count.match(/^(\D*)([\d.]+)(\D*)$/);
    const end = parseInt(num.replace(/\./g, ''), 10);
    const fmt = (n) => pre + n.toLocaleString('de-DE') + post;
    const t0 = performance.now();
    const dur = Math.min(1600, 500 + end * 12);
    const step = (t) => {
      const p = Math.min(1, (t - t0) / dur);
      target.textContent = fmt(Math.round(end * (1 - Math.pow(1 - p, 3))));
      if (p < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  }), { threshold: 0.6 });
  els.forEach((el) => { el.textContent = el.dataset.count.replace(/[\d.]+/, '0'); io.observe(el); });
}
