# KI-osk BW (kiosk-bw.de) — Hinweise für Claude

- TYPO3 14.3 · PHP 8.5 · DDEV (`kiosk-bw`) · Sitepackage `packages/mk7site` · Doku in `ENTWICKLUNG.md` (README.md = Repo-Startseite).
- Frontend-Struktur strikt: `body > header`, `body > main > section.{cb-name}`, keine Wrapper-Container,
  kein Tailwind, kein BEM. Varianten-Klassen setzt `mk7:modifiers` direkt an die Section.
- Content Blocks: eigene Felder ohne `mk7_` im Identifier (Vendor-Prefix ergänzt es); geteilte Felder in
  `ContentBlocks/Basics` mit `prefixField: false`. Bindestrich-Namen brauchen `typeName: mk7_xyz`.
- Templates: `mk7:or` statt `f:or` (f:or ignoriert leere Strings). Link-Felder sind Objekte → `{x.url}` prüfen.
- SCSS: `npm run css` (oder `watch`); Utility-Klassen element-gebunden (`div.text`), weil Sections CB-Namen tragen.
- JS: ES-Module via Importmap `@mk7/site/…`, Vendor nach `npm run vendor` lokal.
- Demo-Inhalte: `ddev exec vendor/bin/typo3 mk7site:demo --force` (DataHandler-NEW-IDs ohne Unterstrich!).
- Visuelle Kontrolle: Playwright mit `channel: 'chrome'`.
- Use Case/Termin = Content Blocks `mk7_use_case`/`mk7_event` auf Standardseiten (keine Seitentypen); acht feste Abschnitte = RTE-Felder laut `Taxonomy::RASTER` (die alte Collection `mk7_raster` ist migriert).
