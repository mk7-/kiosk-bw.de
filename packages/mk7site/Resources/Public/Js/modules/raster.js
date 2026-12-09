import { $$, html, reducedMotion } from '@mk7/site/modules/util.js';

/**
 * Raster-Scrolly (KIOS-11) — alles hängt an der Scroll-Position, nichts läuft von selbst.
 * Locomotive Scroll v5 beobachtet figure.raster (data-scroll) und schickt bei jeder Änderung
 * „kiosk:raster“ mit dem Weg der Grafik durchs Fenster: 0 = Oberkante kommt unten rein, 1 = Unterkante oben raus.
 *
 *  Auftritt:  Maske von rechts nach links, Spalte für Spalte wachsen die Punkte von 0 auf 100 %.
 *  Hero (data-intro="load"): liegt beim Laden schon im Bild — das Aufgehen läuft einmal von selbst ab,
 *             der Abgang hängt direkt an scrollY (0 = Seitenanfang, 1 = Grafik oben raus) — Locomotive zählt
 *             bei Elementen, die schon beim Laden sichtbar sind, ab der Ladeposition, das wäre nicht verlässlich.
 *  Abgang:    grow  → Punkte wachsen bis 650 %, violette Fläche läuft als Raster-Kreis zu (helle Textlage bleibt lesbar)
 *             mask  → die Maske läuft weiter und schließt das Raster wieder nach links
 *             stay  → Raster bleibt stehen
 * Ohne Locomotive (Soft-Scroll und Parallax aus) rechnet das Modul den Weg selbst; bei reduzierter Bewegung bleibt alles bei 100 %.
 */
const IN = [0.1, 0.38];   // von wo bis wo das Raster aufgeht
const OUT = [0.58, 0.9];  // von wo bis wo der Abgang läuft — dazwischen steht das Bild bei 100 %
const BAND = 0.35;        // weiche Kante der Maske, Anteil der Bildbreite
const GROW = 6.5;         // Endgröße der Punkte beim Abgang „grow“
const INTRO = 1400;       // Hero (data-intro="load"): Dauer des Aufgehens nach dem Laden in ms
const HERO_OUT = [0.03, 0.7]; // Hero: Abgang, Anteil des Scrollwegs bis die Grafik oben raus ist

const clamp = (v) => Math.min(1, Math.max(0, v));
const part = (p, [a, b]) => clamp((p - a) / (b - a));
const ease = (t) => t * t * (3 - 2 * t);
const progressOf = (el) => {
  const r = el.getBoundingClientRect();
  return clamp((innerHeight - r.top) / (innerHeight + r.height));
};

export default function raster() {
  if (reducedMotion()) return;
  const items = new Map();
  $$('figure.raster[data-scroll-event-progress]').forEach((fig) => {
    const item = setup(fig);
    if (item) items.set(fig, item);
  });
  if (!items.size) return;

  window.addEventListener('kiosk:raster', (e) => items.get(e.detail.target)?.draw(e.detail.progress));
  addEventListener('resize', () => items.forEach((it) => it.measure()));
  items.forEach((it, fig) => it.draw(progressOf(fig)));

  // Locomotive läuft nur mit Soft-Scroll oder Parallax (scroll.js) — sonst selbst messen
  const loco = html.dataset.smooth === '1' || html.dataset.parallax === '1';
  if (!loco) follow(items);
  else setTimeout(() => window.kioskScroll || follow(items), 2000);
}

function follow(items) {
  let raf = 0;
  const tick = () => { raf = 0; items.forEach((it, fig) => it.draw(progressOf(fig))); };
  addEventListener('scroll', () => { raf ||= requestAnimationFrame(tick); }, { passive: true });
}

function setup(fig) {
  const svg = fig.querySelector('svg');
  const section = fig.closest('section');
  if (!svg || !section) return null;
  const exit = fig.dataset.exit || 'grow';
  const field = exit === 'grow' ? section.querySelector(':scope > .field') : null;
  const layers = field ? [...field.children] : [];
  const copy = section.querySelector(':scope > .copy');

  // helle Textlage: nur dort sichtbar, wo die Fläche schon ist — so bleibt der Text überall lesbar
  let light = null;
  if (field && copy) {
    light = copy.cloneNode(true);
    light.classList.add('light');
    light.setAttribute('aria-hidden', 'true');
    light.inert = true;
    light.querySelectorAll('[id]').forEach((el) => el.removeAttribute('id'));
    copy.after(light);
  }

  const cols = $$('g[data-x]', svg).map((g) => ({ g, x: +g.dataset.x, s: -1 }));

  // Mitte der Figur = Schwerpunkt der Punkte (nach Größe gewichtet), in viewBox-Einheiten
  let sx = 0, sy = 0, sw = 0;
  svg.querySelectorAll('path').forEach((p) => {
    const d = parseFloat(p.style.getPropertyValue('--d')) || 0;
    for (const m of p.getAttribute('d').matchAll(/M([\d.]+) ([\d.]+)/g)) { sx += m[1] * d; sy += m[2] * d; sw += d; }
  });
  const vb = svg.viewBox.baseVal;
  const mx = sw ? sx / sw : vb.width / 2;
  const my = sw ? sy / sw : vb.height / 2;

  let cx = 0, cy = 0, rmax = 0, ring = 30, lx = 0, ly = 0, last = 0.5, lastR = -1, lastK = -1;
  const intro = fig.dataset.intro === 'load';
  let introT = intro ? 0 : 1;
  let out = OUT;
  let span = 1; // Hero: Scrollweg, bis die Grafik oben raus ist

  function measure() {
    const s = svg.getBoundingClientRect();
    const r = section.getBoundingClientRect();
    const scale = s.width / (vb.width || 1);
    cx = s.left - r.left + mx * scale;
    cy = s.top - r.top + my * scale;
    rmax = Math.hypot(Math.max(cx, r.width - cx), Math.max(cy, r.height - cy));
    if (intro) {
      span = Math.max(1, s.top + scrollY + s.height);
      out = HERO_OUT;
    }
    if (field) {
      const pitch = (parseFloat(svg.dataset.pitch) || 5.5) * scale;
      ring = pitch * 4; // ein Ring ist vier Rasterschritte breit
      field.style.setProperty('--raster', `${pitch}px`);
      field.style.setProperty('--ox', `${(s.left - r.left + pitch / 2) % pitch - pitch / 2}px`);
      field.style.setProperty('--oy', `${(s.top - r.top + pitch / 2) % pitch - pitch / 2}px`);
    }
    if (light) {
      const t = light.getBoundingClientRect();
      lx = cx - (t.left - r.left);
      ly = cy - (t.top - r.top);
    }
    lastR = -1;
    draw(last);
  }

  function draw(p) {
    if (intro) p = clamp(scrollY / span);
    last = p;
    const e = intro ? ease(introT) : part(p, IN);
    const a = exit === 'stay' ? 0 : part(p, out);

    // Maske von rechts nach links: die Kante wandert, dahinter wachsen die Punkte von 0 auf 100 %
    for (const c of cols) {
      let s = clamp((e * (1 + BAND) - (1 - c.x)) / BAND);
      if (exit === 'mask') s *= 1 - clamp((a * (1 + BAND) - (1 - c.x)) / BAND);
      s = Math.round(s * 1000) / 1000;
      if (s !== c.s) { c.s = s; c.g.style.setProperty('--s', s); }
    }
    if (!field) return;

    const k = Math.round((1 + (GROW - 1) * ease(a)) * 1000) / 1000;
    if (k !== lastK) { lastK = k; svg.style.setProperty('--k', k); }

    // violette Fläche und helle Textlage: derselbe Kreis, startet erst, wenn die Figur schon zugelaufen ist
    const w = clamp((a - 0.3) / 0.7);
    const R = Math.round(rmax * w);
    if (R === lastR) return;
    lastR = R;
    const lead = Math.min(1, w * 8);
    const at = ` at ${cx.toFixed(1)}px ${cy.toFixed(1)}px)`;
    layers.forEach((layer, j) => {
      layer.style.clipPath = `circle(${w ? Math.round(R + (layers.length - 1 - j) * ring * lead) : 0}px${at}`;
    });
    if (light) light.style.clipPath = `circle(${w ? Math.round(R + ring * 1.5 * lead) : 0}px at ${lx.toFixed(1)}px ${ly.toFixed(1)}px)`;
  }

  measure();
  if (intro) {
    const t0 = performance.now();
    const step = (t) => {
      introT = clamp((t - t0) / INTRO);
      draw(last);
      if (introT < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  }
  return { draw, measure };
}
