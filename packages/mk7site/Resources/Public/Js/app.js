/**
 * KI-osk BW · mk7site — Einstieg (ES-Module über die TYPO3-Importmap @mk7/site/)
 * Lädt Module nur, wenn ihre Elemente auf der Seite existieren.
 */
import { theme } from "@mk7/site/modules/theme.js";
import { header } from "@mk7/site/modules/header.js";
import { tools } from "@mk7/site/modules/tools.js";
import { keys } from "@mk7/site/modules/keys.js";

const $ = (s, c = document) => c.querySelector(s);
const has = (s) => !!$(s);
const lazy = (selector, path, ...args) => {
	if (has(selector)) import(path).then((m) => m.default(...args)).catch((e) => console.warn("[kiosk]", path, e));
};

theme();
header();
tools();
keys();

// Soft-Scroll, Parallax, Reveal (Locomotive Scroll v5)
import("@mk7/site/modules/scroll.js").then((m) => m.default());

// Palette (⌘K), Sprache, KI-Suche — Dialog ist immer im DOM
lazy("[data-palette]", "@mk7/site/modules/palette.js");

lazy(".prompt", "@mk7/site/modules/prompt.js");
lazy("form.filter", "@mk7/site/modules/filter.js");
lazy("form.form", "@mk7/site/modules/forms.js");
lazy("figure.map", "@mk7/site/modules/map.js");
lazy("figure.raster", "@mk7/site/modules/raster.js");
lazy("section.carousel", "@mk7/site/modules/carousel.js");
lazy("[data-embed], video[data-ambient], figure.zoom", "@mk7/site/modules/media.js");
lazy("[data-count]", "@mk7/site/modules/facts.js");
lazy("[data-qr]", "@mk7/site/modules/qr.js");
lazy("nav.toc", "@mk7/site/modules/toc.js");

// Herkunft (KIOS-15): ?von=… merken (localStorage, 30 Tage), damit sie auch nach Klicks über die Seite
// im versteckten Formularfeld „source“ landet. Ein neuer ?von= überschreibt; serverseitig Vorbelegtes bleibt.
// Danach verschwindet ?von= aus der Adresse, damit geteilte Links die Herkunft nicht weitertragen.
try {
	const KEY = "kiosk.von";
	const clean = (v) =>
		String(v)
			.slice(0, 120)
			.replace(/[^\w\-.: äöüÄÖÜß]/gu, "");
	const von = new URLSearchParams(location.search).get("von");
	if (von && clean(von)) {
		localStorage.setItem(KEY, JSON.stringify({ v: clean(von), t: Date.now() }));
		// gemerkt → aus der Adresszeile nehmen (kein Neuladen; andere Parameter und #Anker bleiben)
		const url = new URL(location.href);
		url.searchParams.delete("von");
		history.replaceState(history.state, "", url.pathname + url.search + url.hash);
	}
	const saved = JSON.parse(localStorage.getItem(KEY) || "null");
	if (saved && Date.now() - saved.t > 30 * 864e5) localStorage.removeItem(KEY);
	else if (saved?.v)
		document.querySelectorAll('form input[type="hidden"][name$="[source]"]').forEach((f) => {
			if (!f.value) f.value = saved.v;
		});
} catch {
	/* ohne Speicher (privater Modus) bleibt nur der Parameter */
}

// Rückmeldung nach Newsletter-Bestätigung (Double-Opt-in-Link)
const confirmed = new URLSearchParams(location.search).get("bestaetigt");
if (confirmed !== null)
	import("@mk7/site/modules/util.js").then(({ toast }) =>
		toast(
			confirmed === "1"
				? "Danke! Deine Newsletter-Anmeldung ist bestätigt."
				: "Dieser Bestätigungslink ist ungültig oder wurde schon verwendet.",
			6000,
		),
	);

// Agenten im Browser (WebMCP): Seite bietet Werkzeuge an, wenn der Browser es unterstützt
if ("modelContext" in navigator) import("@mk7/site/modules/webmcp.js").then((m) => m.default());
