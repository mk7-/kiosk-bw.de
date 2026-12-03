// Kopiert Bibliotheken aus node_modules lokal ins Sitepackage — Datenschutz: keine CDNs.
import { copyFileSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname } from 'node:path';

const pub = 'packages/mk7site/Resources/Public/';
const copy = (from, to, transform) => {
  mkdirSync(dirname(pub + to), { recursive: true });
  if (transform) writeFileSync(pub + to, transform(readFileSync(from, 'utf8')));
  else copyFileSync(from, pub + to);
  console.log('✓', to);
};

// Locomotive Scroll v5 (ESM) + Lenis — Bare-Import auf relative Datei umbiegen
copy('node_modules/lenis/dist/lenis.mjs', 'Js/vendor/lenis.mjs');
copy('node_modules/locomotive-scroll/dist/locomotive-scroll.modern.mjs', 'Js/vendor/locomotive-scroll.mjs',
  (s) => s.replace(/from\s*["']lenis["']/, 'from"./lenis.mjs"').replace(/\/\/# sourceMappingURL=.*$/m, ''));
copy('node_modules/locomotive-scroll/dist/locomotive-scroll.css', 'Css/vendor/locomotive-scroll.css');

// Flickity v3 + Fade
copy('node_modules/flickity/dist/flickity.pkgd.min.js', 'Js/vendor/flickity.pkgd.min.js');
copy('node_modules/flickity-fade/flickity-fade.js', 'Js/vendor/flickity-fade.js');

// QR-Codes (MIT) — UMD als ES-Modul exportieren
copy('node_modules/qrcode-generator/qrcode.js', 'Js/vendor/qrcode.mjs', (s) => s + '\nexport default qrcode;\n');

// Leaflet (BSD-2) – Detailkarte, nur nach Einwilligung geladen
copy('node_modules/leaflet/dist/leaflet-src.esm.js', 'Js/vendor/leaflet.mjs', (s) => s.replace(/\/\/# sourceMappingURL=.*$/m, ''));
copy('node_modules/leaflet/dist/leaflet.css', 'Css/vendor/leaflet.css');
copy('node_modules/leaflet/LICENSE', 'Js/vendor/LICENSE-Leaflet.txt');

// Geist Sans + Geist Mono (OFL) als Variable Fonts
copy('node_modules/geist/dist/fonts/geist-sans/Geist-Variable.woff2', 'Fonts/Geist-Variable.woff2');
copy('node_modules/geist/dist/fonts/geist-mono/GeistMono-Variable.woff2', 'Fonts/GeistMono-Variable.woff2');
copy('node_modules/geist/LICENSE.txt', 'Fonts/LICENSE-Geist.txt');
