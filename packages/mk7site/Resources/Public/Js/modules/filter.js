import { $, $$ } from '@mk7/site/modules/util.js';

/**
 * Use-Case-Filter: Anwendungstyp (Chips), Teilmarkt, Region, Freitext.
 * Zustand in der URL (?typ=&markt=&region=&q=) → teilbar, Zurück-Button funktioniert.
 * Feuert 'kiosk:filter' für die gekoppelte Karte.
 */
const PARAMS = { typ: 'apptype', markt: 'market', region: 'region' };
const norm = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

export default function filter() {
  $$('form.filter').forEach((form) => {
    const listId = form.dataset.filter;
    const list = document.getElementById(listId);
    if (!list) return;
    const items = $$(':scope > li', list);
    const count = form.querySelector('[data-count]');
    const empty = list.nextElementSibling?.matches('[data-empty]') ? list.nextElementSibling : null;
    const section = form.closest('section');

    const read = () => Object.fromEntries(new FormData(form));
    const apply = (push = false) => {
      const state = read();
      const q = norm(state.q).split(/\s+/).filter(Boolean);
      let n = 0;
      const visible = [];
      items.forEach((li) => {
        const ok = Object.entries(PARAMS).every(([p, field]) => !state[p] || li.dataset[field] === state[p])
          && q.every((t) => norm(li.dataset.search).includes(t));
        li.hidden = !ok;
        if (ok) { n++; visible.push(+li.dataset.id); }
      });
      if (count) count.textContent = n;
      form.querySelector('[data-count-label]').textContent = n === 1 ? 'Use Case' : 'Use Cases';
      if (empty) empty.hidden = n > 0;
      section?.dispatchEvent(new CustomEvent('kiosk:filter', { bubbles: true, detail: { visible, state } }));

      const url = new URL(location.href);
      Object.keys(PARAMS).concat('q').forEach((p) => (state[p] ? url.searchParams.set(p, state[p]) : url.searchParams.delete(p)));
      if (url.href !== location.href) history[push ? 'pushState' : 'replaceState'](null, '', url);
    };

    // URL → Formular
    const fromUrl = () => {
      const sp = new URLSearchParams(location.search);
      for (const p of [...Object.keys(PARAMS), 'q']) {
        if (!sp.has(p)) continue;
        const el = form.elements[p];
        if (el instanceof RadioNodeList) [...el].forEach((r) => (r.checked = r.value === sp.get(p)));
        else if (el) el.value = sp.get(p);
      }
    };
    fromUrl();
    apply();
    form.addEventListener('change', () => apply(true));
    form.addEventListener('input', (e) => { if (e.target.name === 'q') apply(); });
    form.addEventListener('submit', (e) => e.preventDefault());
    form.addEventListener('reset', () => setTimeout(() => apply(true)));
    empty?.querySelector('[data-reset]')?.addEventListener('click', () => form.reset());
    const submitLink = empty?.querySelector('[data-submit-link]');
    const submitUrl = $('[data-palette]')?.dataset.submit;
    if (submitLink && submitUrl) submitLink.href = submitUrl;
    addEventListener('popstate', () => { fromUrl(); apply(); });

    // Karte → Liste: Marker-Hover hebt Eintrag hervor
    section?.addEventListener('kiosk:marker', (e) => {
      items.forEach((li) => li.classList.toggle('is-hot', e.detail.ids.includes(+li.dataset.id)));
    });
  });
}
