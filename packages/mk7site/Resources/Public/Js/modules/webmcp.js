/**
 * WebMCP (navigator.modelContext): Browser-Agenten erhalten strukturierte Werkzeuge,
 * statt die Oberfläche „durchzuklicken“. Rein lesend, öffentliche Daten.
 */
export default function webmcp() {
	const mc = navigator.modelContext;
	if (!mc?.provideContext && !mc?.registerTool) return;
	const json = async (url, init) => (await fetch(url, init)).json();
	const tools = [
		{
			name: "kiosk_search",
			description:
				"Durchsucht Use Cases, Termine und Seiten von KI-osk BW (KI in der Kultur- und Kreativwirtschaft Baden-Württemberg).",
			inputSchema: { type: "object", properties: { query: { type: "string", description: "Suchbegriffe" } }, required: ["query"] },
			async execute({ query }) {
				return { content: [{ type: "text", text: JSON.stringify(await json("/api/search?q=" + encodeURIComponent(query))) }] };
			},
		},
		{
			name: "kiosk_ask",
			description: "Stellt eine Frage in natürlicher Sprache und erhält eine Antwort mit Quellen aus den dokumentierten Use Cases.",
			inputSchema: { type: "object", properties: { question: { type: "string" } }, required: ["question"] },
			async execute({ question }) {
				return {
					content: [
						{
							type: "text",
							text: JSON.stringify(
								await json("/api/ask", {
									method: "POST",
									headers: { "Content-Type": "application/json" },
									body: JSON.stringify({ q: question }),
								}),
							),
						},
					],
				};
			},
		},
		{
			name: "kiosk_list_cases",
			description: "Listet alle Use Cases mit Anwendungstyp, Teilmarkt, Region, Koordinaten und Markdown-URL.",
			inputSchema: { type: "object", properties: {} },
			async execute() {
				return { content: [{ type: "text", text: JSON.stringify(await json("/api/cases.json")) }] };
			},
		},
		{
			name: "kiosk_get_page_markdown",
			description: "Liefert die aktuelle oder eine angegebene Seite als Markdown.",
			inputSchema: {
				type: "object",
				properties: { path: { type: "string", description: "Pfad, z. B. /use-cases/xyz (leer = aktuelle Seite)" } },
			},
			async execute({ path } = {}) {
				const p = (path || location.pathname).replace(/\/$/, "") || "/index";
				return { content: [{ type: "text", text: await (await fetch(p + ".md")).text() }] };
			},
		},
	];
	try {
		if (mc.provideContext) mc.provideContext({ tools });
		else tools.forEach((t) => mc.registerTool(t));
	} catch (e) {
		console.info("[kiosk] WebMCP nicht verfügbar", e);
	}
}
