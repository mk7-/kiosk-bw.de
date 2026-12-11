<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/readme/banner-dark.svg">
    <img src=".github/readme/banner-light.svg" alt="KI-osk BW – KI um die Ecke" width="100%">
  </picture>
</p>

<p align="center">
  <a href="https://kiosk-bw.de"><strong>kiosk-bw.de</strong></a> ·
  <a href="#funktionen">Funktionen</a> ·
  <a href="#offen-für-menschen-und-maschinen">Schnittstellen</a> ·
  <a href="#schnellstart">Schnellstart</a> ·
  <a href="#lizenz">Lizenz</a>
</p>

<p align="center">
  <img alt="TYPO3 14.3 LTS" src="https://img.shields.io/badge/TYPO3-14.3_LTS-ff8700?logo=typo3&logoColor=white">
  <img alt="PHP 8.5" src="https://img.shields.io/badge/PHP-8.5-777bb4?logo=php&logoColor=white">
  <img alt="Content Blocks" src="https://img.shields.io/badge/Content_Blocks-2.4-32203f">
  <img alt="Lizenz GPL-2.0-or-later" src="https://img.shields.io/badge/Lizenz-GPL--2.0--or--later-a0dadb">
  <img alt="Ohne Tracking und Drittanfragen" src="https://img.shields.io/badge/Drittanfragen-keine-ff564a">
</p>

---

**KI-osk BW** macht sichtbar, wie die Kultur- und Kreativwirtschaft in Baden-Württemberg schon heute mit
künstlicher Intelligenz arbeitet. Die Plattform sammelt dokumentierte Anwendungen – vom Theater über
Musik bis Design –, zeigt sie auf einer Landkarte und beschreibt ausgewählte Fälle so genau, dass andere
sie auf ihre eigene Arbeit übertragen können.

Dieses Repository enthält den vollständigen Code der Website: ein TYPO3-14-Projekt mit eigenem
Sitepackage, frei unter der **GPL-2.0-or-later**.

<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/readme/home-dark.jpg">
    <img src=".github/readme/home-light.jpg" alt="Startseite von kiosk-bw.de" width="100%">
  </picture>
</p>

## Funktionen

<table>
  <tr>
    <td width="50%" valign="top">
      <h3>🗂️ Use Cases mit festem Raster</h3>
      Jeder Fall folgt denselben acht Abschnitten – von der Ausgangslage über die Lösungsarchitektur bis
      zu Kosten, Stolpersteinen und Datensouveränität. Filter nach Teilmarkt und Region.
    </td>
    <td width="50%" valign="top">
      <h3>🗺️ Raster-Karte Baden-Württemberg</h3>
      Eine eigene Punktkarte aus 39 × 44 Rasterpunkten, ganz ohne Kartendienst. Die genaue Detailkarte
      (basemap.de) lädt erst nach Einwilligung.
    </td>
  </tr>
  <tr>
    <td valign="top">
      <h3>💬 „Frag KI-OSK“</h3>
      Fragen in normaler Sprache, Antworten mit Quellen aus den eigenen Inhalten – bewusst ohne
      KI-Modell und ohne Drittanbieter, alles auf dem eigenen Server.
    </td>
    <td valign="top">
      <h3>🧩 Prompt-Vorlagen zum Nachnutzen</h3>
      Platzhalter werden zu Eingabefeldern. Den fertigen Prompt kopieren oder direkt in ChatGPT, Claude,
      Le Chat oder Perplexity öffnen – verarbeitet wird nichts auf der Plattform.
    </td>
  </tr>
  <tr>
    <td valign="top">
      <h3>🔊 Sprache & Vorlesen</h3>
      Sprachsteuerung („Zeige Use Cases Musik“, „Dunkler Modus“) und Vorlesen über die Sprachsynthese
      des eigenen Geräts. Befehlspalette mit <kbd>⌘</kbd><kbd>K</kbd> bzw. <kbd>Strg</kbd><kbd>K</kbd>.
    </td>
    <td valign="top">
      <h3>🌗 Hell, dunkel, barrierearm</h3>
      Farbschema folgt dem System oder der eigenen Wahl, reduzierte Bewegung wird respektiert, semantisches
      HTML ohne Wrapper-Suppe, Skip-Link und vollständige Tastaturbedienung.
    </td>
  </tr>
  <tr>
    <td valign="top">
      <h3>📝 Einreichen in zwei Minuten</h3>
      Use Cases, Termin-Anmeldungen und Newsletter über TYPO3-Formulare mit Prüfung im Browser. Uploads
      landen in einem privaten Speicher außerhalb des Webroots, der Newsletter läuft per API mit
      Double-Opt-in über rapidmail.
    </td>
    <td valign="top">
      <h3>✍️ Für die Redaktion gebaut</h3>
      23 Inhaltselemente als Content Blocks mit Backend-Vorschau, frei wählbares Raster je Element,
      Website-Einstellungen für Texte, Kontakt und Fuß direkt im Backend, Vorschau-Schutz vor dem Start.
    </td>
  </tr>
</table>

<table>
  <tr>
    <td width="50%"><img src=".github/readme/use-case.jpg" alt="Use-Case-Seite"></td>
    <td width="50%"><img src=".github/readme/prompt.jpg" alt="Prompt-Vorlage mit Platzhaltern"></td>
  </tr>
  <tr>
    <td><img src=".github/readme/ueber.jpg" alt="Über den KI-osk"></td>
    <td><img src=".github/readme/einreichen.jpg" alt="Use Case einreichen"></td>
  </tr>
</table>

## Offen für Menschen und Maschinen

Alle Inhalte sind nicht nur für Menschen lesbar, sondern auch für Suchmaschinen, Sprachmodelle und Agenten:

| Pfad | Inhalt |
|---|---|
| `/{seite}.md` · `Accept: text/markdown` | jede Seite als Markdown |
| `/llms.txt` · `/llms-full.txt` | Übersicht und Volltext für Sprachmodelle |
| `/api/cases.json` · `/api/events.json` | strukturierte Daten inklusive Koordinaten |
| `/api/search?q=` · `/api/ask?q=` | Volltextsuche und „Frag KI-OSK“ |
| `/api/openapi.json` | OpenAPI-Beschreibung der Schnittstellen |
| `/feed.xml` · `/termine.ics` | Atom-Feed und Kalender zum Abonnieren |

Dazu JSON-LD (Organization, Event, HowTo, Article …), Microdata in den Inhaltsblöcken und WebMCP-Tools im
Browser (`navigator.modelContext`).

## Technik

- **TYPO3 14.3 LTS** im Composer-Modus, **PHP 8.5**, MariaDB, lokal mit **DDEV**
- Sitepackage [`mk7site`](packages/mk7site) mit Site Set, PAGEVIEW und **Content Blocks**
- Frontend ohne Build-Kette: **SCSS** → CSS, JavaScript als native **ES-Module** über die TYPO3-Importmap
- Strenge Struktur: `body > main > section.{block}` – jeder Block ist selbst das CSS-Grid
- Alle Bilder als **WebP**, Schriften und Bibliotheken lokal, **keine Anfragen an Dritte**

Die ausführliche technische Dokumentation steht in [`ENTWICKLUNG.md`](ENTWICKLUNG.md).

## Schnellstart

```bash
cp env-vars.example.php env-vars.php          # Zugangsdaten eintragen (bleibt außerhalb des Repos)
ddev start
ddev composer install
ddev exec vendor/bin/typo3 extension:setup
npm install && npm run build                  # SCSS → CSS, Bibliotheken lokal kopieren
ddev exec vendor/bin/typo3 mk7site:demo       # leere Installation: Seitenbaum und Demo-Inhalte
```

> [!IMPORTANT]
> Die `composer.json` verweist auf vier interne Erweiterungen von MK7 (`mk7/aitools`, `mk7/mk7review`,
> `mk7/toolbox`, `mk7/typo3-fleet-ship`), die nicht Teil dieses Repositorys sind. Die Website braucht sie
> nicht. Vor dem ersten `composer install` entfernen:
>
> ```bash
> ddev composer remove mk7/aitools mk7/mk7review mk7/toolbox mk7/typo3-fleet-ship
> ```

> [!NOTE]
> Zugangsdaten (Datenbank, Schlüssel, API-Zugänge) gehören in `env-vars.php` im Projektordner, Vorlage
> [`env-vars.example.php`](env-vars.example.php). Diese Datei und
> `config/system/settings.php` liegen bewusst nicht im Repository.

## Lizenz

Der Code steht unter der **GNU General Public License, Version 2 oder später** (GPL-2.0-or-later) –
Volltext in [`LICENSE`](LICENSE). Du darfst ihn nutzen, verändern und weitergeben, solange abgeleitete
Werke unter derselben Lizenz bleiben.

Ausgenommen sind:

| Bestandteil | Rechte |
|---|---|
| Förderlogo Baden-Württemberg | Land Baden-Württemberg – nur im Rahmen der Förderung zu verwenden |
| Wortmarke „KI-osk BW“ | gehört zum Projekt KI-osk BW – nicht für andere Angebote verwenden |
| Schriften JetBrains Mono, Schibsted Grotesk | SIL Open Font License 1.1 (Lizenztexte bei den Schriften) |
| Locomotive Scroll, Lenis, qrcode-generator | MIT |
| Flickity | GPL-3.0 – im Zusammenspiel gilt für die ausgelieferte Website damit die GPL-3.0 |
| Schrift PP Stylo | kommerziell lizenziert, **nicht** im Repository |
| Inhalte der Website (Texte, Bilder, Use Cases) | nicht im Repository; die Lizenz steht beim jeweiligen Use Case |

## Förderung & Beteiligte

<p>
  <img src="https://img.shields.io/badge/Gefördert_durch-Ministerium_für_Wirtschaft,_Handwerk_und_Tourismus_Baden--Württemberg-32203f" alt="Gefördert durch das Ministerium für Wirtschaft, Handwerk und Tourismus Baden-Württemberg">
</p>

- **Gefördert** durch das Ministerium für Wirtschaft, Handwerk und Tourismus Baden-Württemberg
- **Träger:** structureffect, Stuttgart
- **Technische Umsetzung:** [MK7 · Mario Kober](https://mk7.de)
