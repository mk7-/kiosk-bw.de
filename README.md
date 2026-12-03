# KI-OSK BW · kiosk-bw.de

Use-Case-Plattform für dokumentierte KI-Anwendungen aus der Kultur- und Kreativwirtschaft
Baden-Württembergs. **TYPO3 14.3 LTS · PHP 8.5 · Content Blocks 2.4 · Sitepackage `mk7site`.**

| | |
|---|---|
| Lokal | https://kiosk-bw.ddev.site · Backend `/typo3` |
| Sitepackage | `packages/mk7site` (Composer-Pfad-Paket `mk7/mk7site`) |

## Schnellstart

```bash
ddev start
ddev composer install
ddev exec vendor/bin/typo3 extension:setup
npm install && npm run build          # SCSS → CSS, Vendor-Dateien lokal kopieren
ddev exec vendor/bin/typo3 mk7site:demo   # nur leere Installation: Seitenbaum + Demo-Inhalte
```

`npm run watch` kompiliert SCSS beim Speichern. Es gibt **keine** Bundler-Pipeline: JavaScript sind
native ES-Module, die TYPO3 v14 per Importmap ausliefert (`Configuration/JavaScriptModules.php`).

## Architektur in Kürze

```
body > a.skip
body > header                     Logo, Navigation, ⌘K, Sprache, Hell/Dunkel
body > main > section.{block}     jeder Content Block = genau eine <section>, die selbst das Raster ist
body > footer
body > dialog.palette             Suche · „Frag KI-OSK“ · Sprachsteuerung
```

* **PAGEVIEW** (`Resources/Private/Pages/Default.fluid.html`) mit `f:render.contentArea` und `menu`-Processor.
* **Content Blocks**: 21 Inhaltselemente (`ContentBlocks/ContentElements`), Basics `mk7/design`
  (Gestaltung für alle Blöcke), `mk7/head`, `mk7/cta`, `mk7/geo`.
* **Use Case & Termin** sind Inhaltselemente (`mk7_use_case`, `mk7_event`) auf normalen Seiten – keine
  Daten in den Seiteneigenschaften. Die acht Abschnitte sind feste RTE-Felder (`Taxonomy::RASTER`), Tiefe „Landkarte“ = Kurzseite.
  Teilmärkte, Regionen usw. nur in `Domain/Taxonomy` pflegen (Formulare lesen sie über `FormTaxonomyOptions`).
  `Service/Catalog` verbindet Seite (URL/SEO) und Element (Daten) für Listen, Karte, Markdown, API und MCP.
* **Karte**: Raster-Karte BW (39 × 44 Punkte, `Partials/Map/Base.fluid.html`), keine Drittanfragen. `Service/MapGrid`
  setzt jeden Eintrag aus lat/lng auf den nächsten Landpunkt; optional fest über „Kartenpunkt X/Y“ (Reiter „Ort & Karte“).
* **Raster**: `main > section` ist ein CSS-Grid mit `--cols` Spalten (12–24, Site-Setting) plus Rand-
  und Vollbreiten-Spuren. Start/Ende je Block → `--cs/--ce` → `grid-column: col var(--cs) / col var(--ce)`.
  Taste **G** blendet das Raster ein.
* **Site Sets & Settings**: alles Konfigurierbare liegt in `Configuration/Sets/Site/settings.definitions.yaml`
  und wird im Backend unter *Sites → Setup → Settings* gepflegt (Marke, Raster, Bewegung, Seiten-IDs,
  Mail, Newsletter, KI, Matomo).
* **Formulare**: EXT:form, YAML im Sitepackage (`Resources/Private/Forms`), Auto-Discovery über
  `Configuration/Form/Kiosk/config.yaml`, eigene Finisher `StoreRecord` + `Newsletter`, Absender/Empfänger
  aus den Site-Settings (PSR-14-Listener).
* **SCSS**: `Resources/Private/Scss` — Basis, Komponenten, je Content Block ein Partial; kein Framework, kein BEM.
* **Bilder**: alle Verarbeitungen als WebP (`imageFileConversionFormats`), `srcset` über `f:image.srcset`,
  Poster-Bild für Videos als FAL-Erweiterung (`sys_file_reference.tx_mk7site_poster`).

## Maschinenlesbare Schnittstellen (Middleware `AgentEndpoints`)

| Pfad | Inhalt |
|---|---|
| `/{seite}.md`, `/index.md` | jede Seite als Markdown (Frontmatter, Raster, Adaption, Prompt) |
| `Accept: text/markdown` | Content-Negotiation auf jeder Seiten-URL |
| `/llms.txt`, `/llms-full.txt` | Übersicht bzw. Volltext für Sprachmodelle |
| `/api/cases.json`, `/api/events.json` | strukturierte Daten inkl. Koordinaten |
| `/api/index.json`, `/api/search?q=` | Suchindex / Volltextsuche |
| `/api/ask?q=` (GET/POST) | „Frag KI-OSK“ – Antwort mit Quellen |
| `/api/openapi.json` | OpenAPI-Beschreibung |
| `/feed.xml`, `/termine.ics`, `/{termin}.ics` | Atom-Feed, iCal |
| `/robots.txt`, `/opensearch.xml`, `/site.webmanifest`, `/sitemap.xml` | |

Zusätzlich: JSON-LD (Organization, WebSite+SearchAction, WebPage, BreadcrumbList, Event, Article/
LearningResource, HowTo), Microdata in den Blöcken (FAQPage, HowTo, ItemList, ImageObject/VideoObject,
Quotation), WebMCP-Tools im Browser (`navigator.modelContext`) und **MCP-Tools** für AI Foundation
(`kiosk_search`, `kiosk_get_page`, `kiosk_list_cases`, `kiosk_list_events`).

## KI-Funktionen

* **Frag KI-OSK**: Retrieval über den eigenen Index, Antwort über **AI Foundation (ns_t3af)** →
  Provider im Backend unter *AI Universe → AI Foundation* einrichten (EU-Anbieter, z. B. Mistral, oder
  lokal Ollama). Ohne Provider antwortet die Suche extraktiv aus den Use Cases.
  Rate-Limit pro gehashter IP/Stunde (Site-Setting).
* **Sprache**: Web Speech API (Suche, Befehle wie „Zeige Use Cases Musik“, „Gehe zu Termine“,
  „Dunkler Modus“, „Vorlesen“), Vorlesen per Sprachsynthese des Geräts.
* **Prompt-Gerüste**: `[PLATZHALTER]` werden zu Eingabefeldern; kopieren oder direkt in ChatGPT,
  Claude, Le Chat, Perplexity öffnen. Verarbeitung immer beim Nutzenden.

## Erweiterungen

`friendsoftypo3/content-blocks`, `league/html-to-markdown`, `nitsan/ns-t3af` (AI Foundation, MCP),
`netresearch/nr-passkeys-be` (Passkey-Login Backend), Core: form, seo, redirects, scheduler, …
Frontend-Bibliotheken (lokal, MIT/OFL): Locomotive Scroll 5 + Lenis, Flickity 3 + Fade,
qrcode-generator, Geist/Geist Mono.
