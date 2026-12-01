import { $$, copy } from '@mk7/site/modules/util.js';

/**
 * Prompt-Gerüst: [PLATZHALTER] → Eingabefelder. Kopieren liefert den ausgefüllten Prompt,
 * „Öffnen in“ übergibt ihn an ChatGPT/Claude/Le Chat/Perplexity (nur im Browser des Nutzers).
 */
const AI = {
  chatgpt: (q) => `https://chatgpt.com/?q=${q}`,
  claude: (q) => `https://claude.ai/new?q=${q}`,
  lechat: (q) => `https://chat.mistral.ai/chat?q=${q}`,
  perplexity: (q) => `https://www.perplexity.ai/search?q=${q}`,
};

export default function prompt() {
  $$('.prompt').forEach((box) => {
    const code = box.querySelector('code');
    if (!code) return;
    const isPrompt = box.dataset.lang === 'prompt';
    const raw = code.textContent;
    const key = 'kiosk-prompt:' + location.pathname + ':' + box.dataset.prompt;
    let saved = {};
    try { saved = JSON.parse(sessionStorage.getItem(key) || '{}'); } catch {}

    if (isPrompt && /\[[^\]\n]{2,60}\]/.test(raw)) {
      code.textContent = '';
      raw.split(/(\[[^\]\n]{2,60}\])/).forEach((part) => {
        const m = part.match(/^\[([^\]]+)\]$/);
        if (!m) return code.append(part);
        const input = document.createElement('input');
        input.className = 'slot';
        input.placeholder = m[1];
        input.setAttribute('aria-label', m[1]);
        input.dataset.slot = m[1];
        input.size = Math.max(m[1].length, 6);
        input.value = saved[m[1]] || '';
        input.classList.toggle('is-filled', !!input.value);
        input.addEventListener('input', () => {
          input.classList.toggle('is-filled', !!input.value);
          saved[m[1]] = input.value;
          try { sessionStorage.setItem(key, JSON.stringify(saved)); } catch {}
          progress();
        });
        code.append(input);
      });
      const tools = box.querySelector('.tools');
      const prog = document.createElement('span');
      prog.className = 'progress';
      tools?.append(prog);
      const progress = () => {
        const slots = [...code.querySelectorAll('.slot')];
        const filled = slots.filter((s) => s.value.trim()).length;
        prog.textContent = `${filled}/${slots.length} Platzhalter ausgefüllt`;
      };
      progress();
    }

    const text = () => [...code.childNodes].map((n) => (n.nodeType === 3 ? n.textContent : n.value?.trim() || `[${n.dataset?.slot ?? ''}]`)).join('');
    box.querySelector('[data-copy]')?.addEventListener('click', () => copy(text(), 'Prompt kopiert – jetzt in dein KI-Modell einfügen'));
    const openIn = box.querySelector('[data-open-in]');
    if (openIn) {
      openIn.hidden = false;
      openIn.querySelectorAll('a[data-ai]').forEach((a) => a.addEventListener('click', (e) => {
        e.preventDefault();
        const q = encodeURIComponent(text());
        copy(text(), 'Prompt kopiert – falls er nicht automatisch erscheint: einfügen');
        window.open(AI[a.dataset.ai](q), '_blank', 'noopener');
      }));
    }
  });
}
