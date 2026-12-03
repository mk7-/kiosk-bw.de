import { $$, escapeHtml } from '@mk7/site/modules/util.js';

/**
 * BW-Karte (SVG, ohne Kacheln): Marker aus JSON, Popover mit Kurzinfo + Link,
 * Tour-Route, Kopplung an den Use-Case-Filter (kiosk:filter).
 */
const NS = 'http://www.w3.org/2000/svg';

const popHtml = (d) => {
  const meta = d.t === 'event' ? `Termin · ${escapeHtml(d.date || '')}` : `Use Case · ${escapeHtml(d.apptypeLabel || '')}`;
  return `<p class="label">${meta}</p><h3>${escapeHtml(d.title)}</h3>${d.place ? `<p>${escapeHtml(d.place)}</p>` : ''}${d.sum ? `<p>${escapeHtml(d.sum)}</p>` : ''}<p><a href="${escapeHtml(d.url)}">${d.t === 'event' ? 'Zum Termin' : 'Zum Use Case'} →</a></p>`;
};

export default function map() {
  $$('figure.map').forEach((fig) => {
    const svg = fig.querySelector('svg.bw');
    const data = JSON.parse(fig.querySelector('.map-data')?.textContent || '[]');
    if (!svg || !data.length) return;
    const p = { minLng: +svg.dataset.minLng, maxLat: +svg.dataset.maxLat, cos: +svg.dataset.cos, k: +svg.dataset.k, pad: +svg.dataset.pad };
    const xy = (lat, lng) => [(lng - p.minLng) * p.cos * p.k + p.pad, (p.maxLat - lat) * p.k + p.pad];
    const g = svg.querySelector('.markers');

    // Tour-Route (kommende + vergangene Termine chronologisch)
    if (fig.hasAttribute('data-route')) {
      const events = data.filter((d) => d.t === 'event');
      if (events.length > 1) {
        const path = document.createElementNS(NS, 'path');
        path.setAttribute('class', 'route');
        path.setAttribute('d', events.map((e, i) => (i ? 'L' : 'M') + xy(e.lat, e.lng).map((n) => n.toFixed(1)).join(',')).join(' '));
        g.before(path);
      }
    }

    const markers = data.map((d) => {
      const [x, y] = xy(d.lat, d.lng);
      const m = document.createElementNS(NS, 'g');
      m.setAttribute('class', `marker ${d.t}${d.past ? ' past' : ''}`);
      m.setAttribute('transform', `translate(${x.toFixed(1)} ${y.toFixed(1)})`);
      m.setAttribute('tabindex', '0');
      m.setAttribute('role', 'button');
      m.setAttribute('aria-label', `${d.t === 'event' ? 'Termin' : 'Use Case'}: ${d.title}${d.place ? ', ' + d.place : ''}`);
      m.innerHTML = '<circle class="halo" r="34"/><circle class="dot" r="11"/>';
      m.dataset.id = d.id;
      g.append(m);
      const show = () => popover(d, m);
      m.addEventListener('click', show);
      m.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); show(); } });
      m.addEventListener('mouseenter', () => fig.closest('section')?.dispatchEvent(new CustomEvent('kiosk:marker', { detail: { id: d.id } })));
      return { d, m };
    });

    let pop = null;
    function popover(d, m) {
      pop?.remove();
      markers.forEach(({ m: o }) => o.classList.toggle('is-active', o === m));
      const box = svg.getBoundingClientRect();
      const r = m.getBoundingClientRect();
      const figBox = fig.getBoundingClientRect();
      pop = document.createElement('div');
      pop.className = 'pop';
      pop.setAttribute('role', 'dialog');
      pop.setAttribute('aria-label', d.title);
      pop.innerHTML = `<button type="button" class="close" aria-label="Schließen">×</button>${popHtml(d)}`;
      const left = Math.min(Math.max(r.left + r.width / 2 - figBox.left, 150), figBox.width - 150);
      pop.style.left = `${left}px`;
      pop.style.top = `${r.top - figBox.top}px`;
      if (r.top - box.top < 220) pop.style.translate = '-50% 1.75rem';
      fig.append(pop);
      pop.querySelector('.close').addEventListener('click', () => { pop.remove(); pop = null; m.focus(); });
      pop.querySelector('a').focus({ preventScroll: true });
    }
    fig.addEventListener('keydown', (e) => { if (e.key === 'Escape' && pop) { pop.remove(); pop = null; } });
    document.addEventListener('click', (e) => { if (pop && !fig.contains(e.target)) { pop.remove(); pop = null; } });

    // Filter-Kopplung: nicht passende Use-Case-Marker abblenden
    let visible = null;
    fig.closest('section')?.addEventListener('kiosk:filter', (e) => {
      visible = new Set(e.detail.visible);
      markers.forEach(({ d, m }) => { if (d.t === 'case') m.classList.toggle('is-dim', !visible.has(d.id)); });
    });
  });
}
