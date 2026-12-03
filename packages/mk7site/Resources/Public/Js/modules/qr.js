import { $$ } from '@mk7/site/modules/util.js';

/** QR-Code lokal erzeugen (für Stand/Präsentation) — keine Drittdienste */
export default async function qr() {
  const { default: qrcode } = await import('@mk7/site/vendor/qrcode.mjs');
  $$('[data-qr]').forEach((fig) => {
    const url = new URL(fig.dataset.qr, location.origin);
    if (!url.searchParams.has('von')) url.searchParams.set('von', 'qr-' + (location.pathname.split('/').filter(Boolean).pop() || 'start'));
    const code = qrcode(0, 'M');
    code.addData(url.toString());
    code.make();
    fig.insertAdjacentHTML('afterbegin', code.createSvgTag({ cellSize: 4, margin: 2, scalable: true, alt: 'QR-Code: ' + url.toString() }));
  });
}
