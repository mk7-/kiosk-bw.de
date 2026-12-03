import { $$, escapeHtml } from '@mk7/site/modules/util.js';

/**
 * Raster-Karte BW: Einträge färben ihren Rasterpunkt (x/y aus MapGrid).
 * Use Case = gefüllter Punkt, Termin = Ring, beides = Punkt mit Ring.
 * Mehrere Einträge auf einem Punkt teilen sich ein Popover mit Liste.
 * Kopplung an den Use-Case-Filter (kiosk:filter) und die Liste (kiosk:marker).
 */
const NS = 'http://www.w3.org/2000/svg';
const cx = (x) => 15.25 + 16 * (x - 1);
const cy = (y) => 16 * y;

const meta = (d) => (d.t === 'event' ? `Termin${d.date ? ' · ' + escapeHtml(d.date) : ''}` : `Use Case${d.apptypeLabel ? ' · ' + escapeHtml(d.apptypeLabel) : ''}`);
const itemHtml = (d, full) => `<p class="label">${meta(d)}</p><h3><a href="${escapeHtml(d.url)}">${escapeHtml(d.title)}</a></h3>`
  + (full && d.place ? `<p>${escapeHtml(d.place)}</p>` : '')
  + (full && d.sum ? `<p>${escapeHtml(d.sum)}</p>` : '');

export default function map() {
  $$('figure.map').forEach((fig) => {
    const svg = fig.querySelector('svg.bw');
    const data = JSON.parse(fig.querySelector('.map-data')?.textContent || '[]');
    if (!svg || !data.length) return;
    const g = svg.querySelector('.markers');
    const section = fig.closest('section');

    // Tour-Route: Termine chronologisch verbinden
    if (fig.hasAttribute('data-route')) {
      const events = data.filter((d) => d.t === 'event');
      if (events.length > 1) {
        const path = document.createElementNS(NS, 'path');
        path.setAttribute('class', 'route');
        path.setAttribute('d', events.map((e, i) => `${i ? 'L' : 'M'}${cx(e.x)} ${cy(e.y)}`).join(' '));
        g.before(path);
      }
    }

    // Einträge je Rasterpunkt bündeln
    const cells = new Map();
    data.forEach((d) => {
      const key = `${d.x}-${d.y}`;
      if (!cells.has(key)) cells.set(key, { x: d.x, y: d.y, items: [] });
      cells.get(key).items.push(d);
    });

    const markers = [...cells.values()].map((c) => {
      const hasCase = c.items.some((d) => d.t === 'case');
      const hasEvent = c.items.some((d) => d.t === 'event');
      const allPast = hasEvent && c.items.every((d) => d.t !== 'event' || d.past);
      const m = document.createElementNS(NS, 'g');
      m.setAttribute('class', `marker${hasCase ? ' case' : ''}${hasEvent ? ' event' : ''}${allPast ? ' past' : ''}`);
      m.setAttribute('transform', `translate(${cx(c.x)} ${cy(c.y)})`);
      m.setAttribute('tabindex', '0');
      m.setAttribute('role', 'button');
      m.setAttribute('aria-label', c.items.map((d) => `${d.t === 'event' ? 'Termin' : 'Use Case'}: ${d.title}`).join('; '));
      m.innerHTML = `<circle class="halo" r="14"/><circle class="dot" r="${hasEvent ? 4.5 : 6}"/>${c.items.length > 1 ? `<text y="-10">${c.items.length}</text>` : ''}`;
      g.append(m);
      const show = () => popover(c, m);
      m.addEventListener('click', show);
      m.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); show(); } });
      m.addEventListener('mouseenter', () => section?.dispatchEvent(new CustomEvent('kiosk:marker', { detail: { ids: c.items.map((d) => d.id) } })));
      return { c, m };
    });

    let pop = null;
    let visible = null; // gesetzt vom Filter
    const close = () => { pop?.remove(); pop = null; markers.forEach(({ m }) => m.classList.remove('is-active')); };
    function popover(c, m) {
      close();
      m.classList.add('is-active');
      const box = svg.getBoundingClientRect();
      const r = m.getBoundingClientRect();
      const figBox = fig.getBoundingClientRect();
      const items = c.items.filter((d) => !visible || d.t === 'event' || visible.has(d.id));
      pop = document.createElement('div');
      pop.className = 'pop';
      pop.setAttribute('role', 'dialog');
      pop.setAttribute('aria-label', items.length > 1 ? `${items.length} Einträge an diesem Ort` : items[0].title);
      pop.innerHTML = `<button type="button" class="close" aria-label="Schließen">×</button>`
        + (items.length > 1 ? `<ul role="list">${items.map((d) => `<li>${itemHtml(d, false)}</li>`).join('')}</ul>` : itemHtml(items[0], true));
      const left = Math.min(Math.max(r.left + r.width / 2 - figBox.left, 150), figBox.width - 150);
      pop.style.left = `${left}px`;
      pop.style.top = `${r.top - figBox.top}px`;
      if (r.top - box.top < 240) pop.style.translate = '-50% 1.75rem';
      fig.append(pop);
      pop.querySelector('.close').addEventListener('click', () => { close(); m.focus(); });
      pop.querySelector('a')?.focus({ preventScroll: true });
    }
    fig.addEventListener('keydown', (e) => { if (e.key === 'Escape' && pop) close(); });
    document.addEventListener('click', (e) => { if (pop && !fig.contains(e.target)) close(); });

    // Filter-Kopplung: Punkte ohne passenden Use Case abblenden (Termine bleiben)
    section?.addEventListener('kiosk:filter', (e) => {
      visible = new Set(e.detail.visible);
      markers.forEach(({ c, m }) => m.classList.toggle('is-dim', !c.items.some((d) => d.t === 'event' || visible.has(d.id))));
    });
  });
}
