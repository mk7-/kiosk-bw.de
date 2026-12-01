import { $, $$, html, toast, copy, escapeHtml } from '@mk7/site/modules/util.js';
import { setTheme } from '@mk7/site/modules/theme.js';
import { copyMarkdown, readAloud } from '@mk7/site/modules/tools.js';
import { toggleGrid } from '@mk7/site/modules/keys.js';
import { listen, parseCommand, voiceSupported } from '@mk7/site/modules/voice.js';

/**
 * Command Palette: ⌘K · Strg+K · „/“
 *  – Sofortsuche im lokalen Index (/api/index.json, einmal geladen, offline-fähig)
 *  – „Frag KI-OSK“: Antwort mit Quellen (/api/ask, Provider via AI Foundation)
 *  – Sprachsuche & -befehle, Schnellaktionen
 */
const dlg = $('[data-palette]');
const input = $('#palette-q');
const list = $('#palette-results');
const answer = $('[data-answer]');
let docs = null;
let items = [];
let active = 0;
let askController = null;

const norm = (s) => String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/ß/g, 'ss');
const terms = (q) => norm(q).split(/[^a-z0-9]+/).filter((t) => t.length > 1 && !STOP.has(t));
const STOP = new Set(['und', 'oder', 'der', 'die', 'das', 'ein', 'eine', 'mit', 'fur', 'von', 'zu', 'im', 'in', 'ist', 'wie', 'was', 'gibt', 'es', 'ich', 'wir', 'auf', 'den', 'dem', 'des', 'zeig', 'zeige', 'mir', 'bitte']);
const isQuestion = (q) => /\?\s*$/.test(q) || /^(wie|was|wo|wer|welche|welcher|welches|warum|wann|gibt es|kann|können|kann man|lohnt|brauche|hilft)\b/i.test(q.trim());
const typeLabel = { case: 'Use Case', event: 'Termin', page: 'Seite', action: 'Aktion', ask: 'KI' };

const actions = () => [
  { t: 'action', title: 'Frag KI-OSK …', sum: 'Stell eine Frage in normaler Sprache – Antwort mit Quellen aus den Use Cases', run: () => { input.focus(); input.placeholder = 'Deine Frage, z. B. „Wie setzen Verlage KI-Agenten ein?“'; }, keys: 'frage ki antwort ask chat' },
  { t: 'action', title: 'Use Cases filtern', url: dlg.dataset.cases, keys: 'use cases liste filter karte' },
  { t: 'action', title: 'Termine & Tour', url: dlg.dataset.events, keys: 'termine tour workshop kalender anmeldung' },
  { t: 'action', title: 'Eigenen Use Case einreichen', url: dlg.dataset.submit, keys: 'einreichen melden formular qr' },
  { t: 'action', title: 'Diese Seite als Markdown kopieren', run: copyMarkdown, keys: 'markdown kopieren md llm export', hint: 'M' },
  { t: 'action', title: 'Seite vorlesen', run: () => readAloud(), keys: 'vorlesen audio sprache tts' },
  { t: 'action', title: html.dataset.theme === 'dark' ? 'Heller Modus' : 'Dunkler Modus', run: () => setTheme(html.dataset.theme === 'dark' ? 'light' : 'dark'), keys: 'dark mode dunkel hell theme farbe', hint: 'D' },
  { t: 'action', title: 'Raster einblenden', run: toggleGrid, keys: 'raster grid spalten layout', hint: '⇧G' },
  { t: 'action', title: 'Termine abonnieren (iCal)', url: '/termine.ics', keys: 'ical kalender abo ics' },
  { t: 'action', title: 'Für KI-Agenten: llms.txt', url: '/llms.txt', keys: 'llms agent api json maschinen openapi' },
  { t: 'action', title: 'Newsletter', url: dlg.dataset.newsletter, keys: 'newsletter abonnieren email' },
].filter((a) => a.url || a.run);

async function loadIndex() {
  if (docs) return docs;
  try {
    const res = await fetch('/api/index.json', { headers: { Accept: 'application/json' } });
    docs = (await res.json()).docs || [];
  } catch { docs = []; }
  return docs;
}

function score(doc, ts) {
  const title = norm(doc.title);
  const meta = norm([doc.sum, doc.apptype, doc.market, doc.region, doc.place, doc.org, doc.tools].join(' '));
  const body = norm(doc.text);
  let s = 0;
  for (const t of ts) {
    const re = new RegExp(`\\b${t}`, 'g');
    const inTitle = (title.match(re) || []).length;
    const inMeta = (meta.match(re) || []).length;
    const inBody = Math.min((body.match(re) || []).length, 6);
    if (!inTitle && !inMeta && !inBody) return 0; // alle Begriffe müssen vorkommen (AND)
    s += inTitle * 8 + inMeta * 3 + inBody;
  }
  return s * (doc.t === 'case' ? 1.2 : 1);
}

function snippet(text, ts) {
  const plain = String(text || '');
  const n = norm(plain);
  let pos = ts.map((t) => n.indexOf(t)).filter((p) => p >= 0).sort((a, b) => a - b)[0] ?? 0;
  const start = Math.max(0, pos - 60);
  let out = escapeHtml((start ? '…' : '') + plain.slice(start, start + 170) + '…');
  for (const t of ts) out = out.replace(new RegExp(`(${t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')}[\\wäöüß]*)`, 'gi'), '<mark>$1</mark>');
  return out;
}

async function search(q) {
  const ts = terms(q);
  if (!q.trim()) {
    const d = await loadIndex();
    return [...actions().slice(0, 5), ...d.filter((x) => x.t === 'case').slice(0, 5)];
  }
  const d = await loadIndex();
  const hits = d.map((doc) => ({ doc, s: score(doc, ts) })).filter((h) => h.s > 0).sort((a, b) => b.s - a.s).slice(0, 12)
    .map(({ doc }) => ({ ...doc, snippetHtml: snippet(doc.sum && terms(doc.sum).some((x) => ts.includes(x)) ? doc.sum : doc.text || doc.sum, ts) }));
  const acts = actions().filter((a) => ts.length && ts.every((t) => norm(a.title + ' ' + a.keys).includes(t)));
  const ask = dlg.dataset.ask === '1' ? [{ t: 'ask', title: `„${q.trim()}“ fragen`, sum: 'KI-Antwort aus den Use Cases, mit Quellen' }] : [];
  return isQuestion(q) || !hits.length ? [...ask, ...hits, ...acts] : [...hits, ...acts, ...ask];
}

function render(results, q) {
  items = results;
  active = 0;
  if (!results.length) {
    list.innerHTML = `<li class="group">Nichts gefunden für „${escapeHtml(q)}“</li>`;
    return;
  }
  let lastGroup = '';
  list.innerHTML = results.map((r, i) => {
    const group = !q.trim() ? (r.t === 'action' ? 'Schnellzugriff' : 'Use Cases') : '';
    const head = group && group !== lastGroup ? `<li class="group" role="presentation">${group}</li>` : '';
    lastGroup = group || lastGroup;
    const href = r.url || '#';
    const meta = r.t === 'event' && r.date ? new Date(r.date).toLocaleDateString('de-DE', { day: '2-digit', month: 'short', year: 'numeric' }) + ' · ' : '';
    const sub = r.snippetHtml || escapeHtml(meta + (r.sum || [r.apptype, r.market, r.region].filter(Boolean).join(' · ')));
    return `${head}<li role="option" id="pal-${i}" aria-selected="${i === 0}"><a href="${escapeHtml(href)}" data-i="${i}"><span class="type">${typeLabel[r.t] || ''}</span><strong>${escapeHtml(r.title)}</strong><span class="go">${r.hint ? escapeHtml(r.hint) : '↵'}</span><small>${sub}</small></a></li>`;
  }).join('');
  input.setAttribute('aria-activedescendant', 'pal-0');
}

function select(i) {
  const opts = $$('[role="option"]', list);
  if (!opts.length) return;
  active = (i + opts.length) % opts.length;
  opts.forEach((o, n) => o.setAttribute('aria-selected', String(n === active)));
  opts[active].scrollIntoView({ block: 'nearest' });
  input.setAttribute('aria-activedescendant', opts[active].id);
}

function run(item, { markdown = false } = {}) {
  if (!item) return;
  if (item.t === 'ask') return ask(input.value);
  if (item.run) { close(); item.run(); return; }
  if (markdown && item.md) { location.href = item.md; return; }
  if (item.url) location.href = item.url;
}

function mdLite(text, sources) {
  let h = escapeHtml(text);
  h = h.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>').replace(/(^|\s)\*(.+?)\*/g, '$1<em>$2</em>');
  h = h.replace(/\[(\d{1,2})\]/g, (m, n) => {
    const s = sources.find((x) => String(x.n) === n);
    return s ? `<sup><a href="${escapeHtml(s.url)}" title="${escapeHtml(s.title)}">[${n}]</a></sup>` : m;
  });
  h = h.replace(/^\s*[-•]\s+(.+)$/gm, '<li>$1</li>').replace(/(<li>.*<\/li>\n?)+/gs, (m) => `<ul>${m}</ul>`);
  return h.split(/\n{2,}/).map((p) => (p.startsWith('<ul>') ? p : `<p>${p.replace(/\n/g, '<br>')}</p>`)).join('');
}

export async function ask(question) {
  question = question.trim();
  if (!question) return;
  askController?.abort();
  askController = new AbortController();
  answer.hidden = false;
  answer.className = 'answer is-loading';
  answer.innerHTML = `<p class="label">Frag KI-OSK</p><p>Suche in den Use Cases …</p>`;
  try {
    const res = await fetch('/api/ask', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ q: question }), signal: askController.signal });
    const data = await res.json();
    const label = { ai: 'KI-Antwort · auf Basis der Plattform-Inhalte', extract: 'Aus den Use Cases', search: 'Treffer' }[data.mode] || 'Antwort';
    const src = (data.sources || []).map((s) => `<a class="chip" href="${escapeHtml(s.url)}">[${s.n}] ${escapeHtml(s.title)}</a>`).join('');
    answer.className = 'answer';
    answer.innerHTML = `<p class="label">${label}</p>${mdLite(data.answer || '', data.sources || [])}${src ? `<p class="sources">${src}</p>` : ''}
      ${data.answer ? '<p><button type="button" class="link" data-copy-answer>Antwort kopieren</button></p>' : ''}`;
    answer.querySelector('[data-copy-answer]')?.addEventListener('click', () => copy(`${question}\n\n${data.answer}\n\n${(data.sources || []).map((s) => `[${s.n}] ${s.title}: ${location.origin}${s.url}`).join('\n')}`));
    if (data.sources?.length && !items.length) render(data.sources.map((s) => ({ t: s.type, title: s.title, url: s.url, sum: s.snippet })), question);
  } catch (e) {
    if (e.name === 'AbortError') return;
    answer.className = 'answer';
    answer.innerHTML = '<p>Die KI-Antwort ist gerade nicht verfügbar – die Suchtreffer unten helfen weiter.</p>';
  }
}

function open(q = '') {
  if (!dlg.open) {
    dlg.showModal();
    document.dispatchEvent(new CustomEvent('kiosk:modal', { detail: true }));
  }
  input.value = q;
  answer.hidden = true;
  update();
  input.focus();
  if (q && isQuestion(q) && dlg.dataset.ask === '1') ask(q);
}
function close() { if (dlg.open) dlg.close(); }

let timer;
function update() {
  clearTimeout(timer);
  timer = setTimeout(async () => render(await search(input.value), input.value), 60);
}

async function voice(button, mode) {
  try {
    if (mode === 'search' && !dlg.open) open();
    const text = await listen({ button, interim: (t) => { if (dlg.open) { input.value = t; } } });
    const cmd = parseCommand(text);
    if (cmd) return execute(cmd, text);
    if (!dlg.open) open(text); else { input.value = text; update(); }
    if (dlg.dataset.ask === '1' && (isQuestion(text) || text.split(' ').length > 3)) ask(text);
  } catch (e) {
    if (e.message === 'unsupported') toast('Spracheingabe wird von diesem Browser nicht unterstützt');
  }
}

function execute(cmd, text) {
  const go = (key) => { const url = dlg.dataset[key]; if (url) location.href = url; };
  switch (cmd.action) {
    case 'theme': setTheme(cmd.value); break;
    case 'read': close(); readAloud(); break;
    case 'stop': window.speechSynthesis?.cancel(); break;
    case 'top': close(); window.kioskScroll?.scrollTo ? window.kioskScroll.scrollTo(0) : scrollTo({ top: 0, behavior: 'smooth' }); break;
    case 'markdown': copyMarkdown(); break;
    case 'go': go(cmd.value); break;
    case 'cases': {
      const url = new URL(dlg.dataset.cases || '/', location.origin);
      if (cmd.value) url.searchParams.set('q', cmd.value);
      location.href = url.toString();
      break;
    }
    case 'navigate': {
      const link = $$('header nav a, footer nav a').find((a) => a.textContent.toLowerCase().includes(cmd.value));
      if (link) location.href = link.href; else open(cmd.value);
      break;
    }
    default: open(text);
  }
}

export default function palette() {
  if (!dlg || !input) return;
  $$('[data-palette-open]').forEach((b) => b.addEventListener('click', () => open()));
  document.addEventListener('kiosk:palette', () => (dlg.open ? close() : open()));
  dlg.addEventListener('close', () => document.dispatchEvent(new CustomEvent('kiosk:modal', { detail: false })));
  dlg.addEventListener('click', (e) => { if (e.target === dlg) close(); });
  input.addEventListener('input', update);
  input.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') { e.preventDefault(); close(); return; }
    if (e.key === 'ArrowDown') { e.preventDefault(); select(active + 1); }
    else if (e.key === 'ArrowUp') { e.preventDefault(); select(active - 1); }
    else if (e.key === 'Enter') {
      e.preventDefault();
      if (e.shiftKey && dlg.dataset.ask === '1') return ask(input.value);
      run(items[active], { markdown: e.metaKey || e.ctrlKey });
    }
  });
  list.addEventListener('click', (e) => {
    const a = e.target.closest('a[data-i]');
    if (!a) return;
    const item = items[+a.dataset.i];
    if (item.run || item.t === 'ask') { e.preventDefault(); run(item); }
  });
  list.addEventListener('mousemove', (e) => { const a = e.target.closest('a[data-i]'); if (a && +a.dataset.i !== active) select(+a.dataset.i); });

  if (voiceSupported && dlg.dataset.voice === '1') {
    $$('[data-voice]').forEach((b) => {
      b.hidden = false;
      b.addEventListener('click', () => voice(b, b.dataset.voice));
    });
    $('.voice-hint')?.removeAttribute('hidden');
    document.addEventListener('kiosk:voice', () => voice($('[data-voice="nav"]'), 'nav'));
  }

  // OpenSearch / geteilte Links: /?q=… öffnet die Palette mit Suchbegriff
  const q = new URLSearchParams(location.search).get('q');
  if (q && !$('form.filter')) open(q);
  // Index vorwärmen, wenn der Browser Zeit hat
  (window.requestIdleCallback || setTimeout)(() => loadIndex(), { timeout: 4000 });
}
