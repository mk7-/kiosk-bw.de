/**
 * Formulare (EXT:form) — Prüfung schon im Browser, eigene Hinweise statt der Browser-Blasen.
 *
 *  – Verlässt man ein Pflichtfeld leer oder falsch, bekommt es sofort den Koralle-Rand (.has-error).
 *  – Beim Absenden: Sprechblase unter jedem fehlenden Feld, Fokus und Scroll zum ersten — kein Neuladen,
 *    keine Sammelmeldung über dem Formular.
 *  – Sobald ein Feld stimmt, verschwinden Rand und Blase.
 *  – Fehler vom Server (z. B. Dateigröße) nutzen dieselbe Blase (.field-error); die Seite springt zum ersten.
 * Grundlage sind die HTML-Attribute required/minlength/type (FormValidationAttributes.php setzt sie aus den Validatoren).
 */
const SKIP = ['hidden', 'submit', 'button', 'reset'];

const message = (el) => {
  const v = el.validity;
  if (v.valueMissing) {
    if (el.type === 'checkbox') return 'Bitte bestätigen.';
    if (el.tagName === 'SELECT') return 'Bitte auswählen.';
    if (el.type === 'file') return 'Bitte eine Datei wählen.';
    return 'Bitte ausfüllen.';
  }
  if (v.typeMismatch && el.type === 'email') return 'Bitte eine gültige E-Mail-Adresse angeben, z. B. name@beispiel.de.';
  if (v.typeMismatch && el.type === 'url') return 'Bitte einen vollständigen Link angeben, beginnend mit https://';
  if (v.tooShort) return `Bitte mindestens ${el.minLength} Zeichen – bisher ${el.value.length}.`;
  if (v.tooLong) return `Bitte höchstens ${el.maxLength} Zeichen.`;
  return el.validationMessage;
};

export default function forms() {
  document.querySelectorAll('form.form').forEach(setup);
}

function setup(form) {
  form.noValidate = true;
  const controls = () => [...form.elements].filter((el) => el.willValidate && !SKIP.includes(el.type));
  const boxOf = (el) => el.closest('.form-element, .form-group') || el.parentElement;

  function bubbleOf(el, create) {
    const box = boxOf(el);
    let b = box.querySelector(':scope .field-error');
    if (!b && create) {
      b = document.createElement('span');
      b.className = 'field-error';
      b.id = `${el.id}-errors`;
      // unter dem Feld; bei Checkboxen unter Haken und Text
      (el.type === 'checkbox' || el.type === 'radio' ? el.parentElement : el).after(b);
      el.setAttribute('aria-describedby', [b.id, el.getAttribute('aria-describedby')].filter(Boolean).join(' '));
    }
    return b;
  }

  function mark(el, show) {
    const ok = el.checkValidity();
    boxOf(el).classList.toggle('has-error', !ok);
    if (ok) {
      el.removeAttribute('aria-invalid');
      bubbleOf(el, false)?.remove();
      return true;
    }
    el.setAttribute('aria-invalid', 'true');
    const b = bubbleOf(el, show);
    if (b) b.textContent = message(el);
    return false;
  }

  // Feld verlassen → Rand; Blase nur, wenn schon eine da ist (nach einem Sendeversuch)
  form.addEventListener('focusout', (e) => {
    const el = e.target;
    if (!controls().includes(el)) return;
    // Checkbox: erst markieren, wenn man sie wirklich übergangen hat (nicht beim Klick auf ihr Label)
    requestAnimationFrame(() => { if (document.activeElement !== el) mark(el, false); });
  });
  // Tippen/Ändern → sobald es stimmt, Rand und Blase weg
  const recheck = (e) => { if (boxOf(e.target)?.classList.contains('has-error')) mark(e.target, !!bubbleOf(e.target, false)); };
  form.addEventListener('input', recheck);
  form.addEventListener('change', recheck);

  form.addEventListener('submit', (e) => {
    if (e.submitter?.formNoValidate) return; // „Zurück“ in mehrseitigen Formularen
    const bad = controls().filter((el) => !mark(el, true));
    if (!bad.length) return;
    e.preventDefault();
    bad.forEach((el) => bubbleOf(el, false)?.setAttribute('role', 'alert'));
    jump(bad[0]);
  });

  // Fehler vom Server: zum ersten markierten Feld statt an den Formularanfang
  const first = form.querySelector('.has-error :is(input, select, textarea)');
  if (first) requestAnimationFrame(() => jump(first));
}

function jump(el) {
  el.focus({ preventScroll: true });
  el.scrollIntoView({ block: 'center', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
}
