import { $$, reducedMotion } from '@mk7/site/modules/util.js';

/** Flickity: Carousel | Slider | Fade — Optionen kommen aus dem Content Block (data-carousel) */
export default function carousel() {
  const init = () => $$('section.carousel ol.slides[data-carousel]').forEach((list) => {
    if (!window.Flickity || list.classList.contains('flickity-enabled')) return;
    const d = list.dataset;
    const o = { mode: d.carousel, autoPlay: parseInt(d.autoplay, 10) || 0, prevNextButtons: d.nav === '1', pageDots: d.dots === '1', wrapAround: d.wrap === '1', counter: d.counter === '1' };
    const fade = o.mode === 'fade';
    const flkty = new Flickity(list, {
      cellAlign: 'left',
      contain: o.mode === 'carousel' && !o.wrapAround,
      wrapAround: !!o.wrapAround,
      prevNextButtons: !!o.prevNextButtons,
      pageDots: !!o.pageDots,
      autoPlay: reducedMotion() ? false : (o.autoPlay > 0 ? o.autoPlay : false),
      pauseAutoPlayOnHover: true,
      fade: fade,
      adaptiveHeight: o.mode !== 'carousel',
      imagesLoaded: true,
      selectedAttraction: 0.03,
      friction: 0.32,
      groupCells: false,
      accessibility: true,
      dragThreshold: 6,
    });
    if (o.counter) {
      const out = document.createElement('p');
      out.className = 'counter';
      out.setAttribute('aria-live', 'polite');
      list.after(out);
      const pad = (n) => String(n).padStart(2, '0');
      const upd = () => (out.textContent = `${pad(flkty.selectedIndex + 1)} / ${pad(flkty.slides.length)}`);
      flkty.on('select', upd);
      upd();
    }
    // Lazy-Bilder hinter Flickity-Transforms aktiv laden, Höhe danach neu berechnen
    list.querySelectorAll('img[loading="lazy"]').forEach((img) => { img.loading = 'eager'; img.addEventListener('load', () => flkty.resize(), { once: true }); });
    // Videos im nicht sichtbaren Slide pausieren
    flkty.on('change', () => list.querySelectorAll('video').forEach((v) => { if (!v.closest('.is-selected')) v.pause(); }));
  });
  if (window.Flickity) init();
  else addEventListener('load', init, { once: true });
}
