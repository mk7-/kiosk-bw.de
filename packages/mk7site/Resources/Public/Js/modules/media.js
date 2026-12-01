import { $$, reducedMotion } from '@mk7/site/modules/util.js';

/** Click-to-Load für YouTube/Vimeo, Ambient-Videos im Sichtbereich, Lightbox */
export default function media() {
  // YouTube/Vimeo erst nach Klick laden (keine Drittanfrage vorher)
  $$('[data-embed]').forEach((btn) => btn.addEventListener('click', () => {
    const iframe = document.createElement('iframe');
    iframe.src = btn.dataset.embed;
    iframe.className = 'embedded';
    iframe.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media';
    iframe.allowFullscreen = true;
    iframe.title = btn.getAttribute('aria-label') || 'Video';
    iframe.loading = 'eager';
    btn.replaceWith(iframe);
    iframe.focus();
  }, { once: true }));

  // Ambient-Video: nur im Sichtbereich, nie bei reduzierter Bewegung
  const vids = $$('video[data-ambient]');
  if (vids.length && !reducedMotion()) {
    const io = new IntersectionObserver((entries) => entries.forEach(({ target, isIntersecting }) => {
      if (isIntersecting) { target.preload = 'auto'; target.play().catch(() => {}); } else target.pause();
    }), { threshold: 0.15 });
    vids.forEach((v) => io.observe(v));
  }

  // Lightbox (native <dialog>)
  const zoomables = $$('figure.zoom img');
  if (zoomables.length) {
    const dlg = document.createElement('dialog');
    dlg.className = 'lightbox';
    dlg.innerHTML = '<button type="button" aria-label="Schließen">×</button><img alt="">';
    document.body.append(dlg);
    const img = dlg.querySelector('img');
    dlg.querySelector('button').addEventListener('click', () => dlg.close());
    dlg.addEventListener('click', (e) => { if (e.target === dlg) dlg.close(); });
    zoomables.forEach((el) => {
      el.tabIndex = 0;
      const show = () => {
        const best = (el.srcset || '').split(',').map((s) => s.trim().split(' ')).sort((a, b) => parseInt(b[1]) - parseInt(a[1]))[0]?.[0];
        img.src = best || el.currentSrc || el.src;
        img.alt = el.alt;
        dlg.showModal();
      };
      el.addEventListener('click', show);
      el.addEventListener('keydown', (e) => { if (e.key === 'Enter') show(); });
    });
  }
}
