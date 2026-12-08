// ── v14: Farm weather page (Open-Meteo 7-day forecast with farm notes) and shortcuts for retired placeholder pages ──
const WeatherPage = ({ user }) => {
    const [cities, setCities] = React.useState([]); const [city, setCity] = React.useState(""); const [f, setF] = React.useState(null); const [msg, setMsg] = React.useState("");
    React.useEffect(() => { getJsonEndpoint("api/weather.php", { action: "cities" }).then(({ data }) => { const cs = (data && data.cities) || []; setCities(cs);
        let saved = ""; try { saved = localStorage.getItem("iqp_weather_city") || ""; } catch (_) {}
        setCity(saved && cs.find((c) => c.slug === saved) ? saved : (cs.find((c) => c.slug === "ibadan") || cs[0] || {}).slug || ""); }).catch(() => {}); }, []);
    React.useEffect(() => { if (!city) return; setF(null); setMsg(""); try { localStorage.setItem("iqp_weather_city", city); } catch (_) {}
        getJsonEndpoint("api/weather.php", { city }).then(({ data }) => { if (data && data.success) setF(data); else setMsg((data && data.message) || "The forecast could not be loaded."); }).catch(() => setMsg("The forecast could not be loaded.")); }, [city]);
    const icon = { clear: "☀️", partly: "⛅", overcast: "☁️", rain: "🌧️", storm: "⛈️", haze: "🌫️" };
    const dayName = (d) => { const t = new Date(d + "T12:00:00"); return t.toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short" }); };
    return React.createElement("div", { className: "afade", style: { maxWidth: 900, margin: "0 auto" } },
        React.createElement(SH, { title: "🌦️ Farm weather", sub: "7-day forecast with simple reminders for spraying, harvesting and drying" }),
        React.createElement("label", { htmlFor: "wx-city", style: { fontWeight: 700, display: "block", marginBottom: 6 } }, "City"),
        React.createElement("select", { id: "wx-city", className: "fi", value: city, onChange: (e) => setCity(e.target.value), style: { maxWidth: 360, marginBottom: 16 } },
            cities.map((c) => React.createElement("option", { key: c.slug, value: c.slug }, c.name + ", " + c.country))),
        msg ? React.createElement("p", { role: "alert" }, msg) : null,
        !f && !msg ? React.createElement("p", null, "Loading the forecast…") : null,
        f ? React.createElement("div", { style: { display: "grid", gap: 10 } }, f.days.map((d) => React.createElement("div", { key: d.date, className: "card", style: { padding: 16, display: "grid", gridTemplateColumns: "minmax(120px,160px) 1fr", gap: 12, alignItems: "start" } },
            React.createElement("div", null,
                React.createElement("div", { style: { fontWeight: 700 } }, dayName(d.date)),
                React.createElement("div", { style: { fontSize: 28 }, "aria-hidden": true }, icon[d.kind] || "☀️"),
                React.createElement("div", { style: { fontSize: 15 } }, Math.round(d.tmax) + "° / " + Math.round(d.tmin) + "°C")),
            React.createElement("div", null,
                React.createElement("div", { style: { fontSize: 15, color: "var(--muted)", marginBottom: 6 } }, "Rain " + d.rain_mm.toFixed(1) + " mm" + (d.rain_chance != null ? " (" + d.rain_chance + "% chance)" : "") + " · wind up to " + Math.round(d.wind_kmh || 0) + " km/h"),
                d.notes.length ? React.createElement("ul", { style: { margin: 0, paddingLeft: 18, fontSize: 15 } }, d.notes.map((n) => React.createElement("li", { key: n }, n))) : React.createElement("p", { style: { margin: 0, fontSize: 15 } }, "No special reminders for this day."))))) : null,
        f ? React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", marginTop: 12 } }, "Forecast: ", React.createElement("a", { href: "https://open-meteo.com", target: "_blank", rel: "noopener noreferrer" }, "Open-Meteo"), " (CC BY 4.0). The reminders are general rules worked out from the numbers, not advice for a particular farm.") : null);
};

// Old placeholder addresses now open the real feature they stood for (v14 Phase 1).
const GoDashboard = ({ hash }) => { React.useEffect(() => { window.location.assign("/dashboard#" + hash); }, []); return React.createElement("p", { style: { padding: 40, textAlign: "center" } }, "Opening your dashboard…"); };

// Real tools, shown on the Export page in place of the old "platform modules" grid.
const ToolTiles = ({ setNav }) => {
    const t = [
        { i: "🌦️", n: "Farm weather", d: "7-day forecast with spraying and harvest reminders", go: () => setNav("weather") },
        { i: "🏷️", n: "Bag QR records", d: "Where each bag was grown, for buyers to scan", go: () => window.location.assign("/dashboard#bags") },
        { i: "⭐", n: "IQPScore", d: "Your trust score from orders, reviews and checks", go: () => window.location.assign("/dashboard#score") },
        { i: "🚢", n: "Export documents", d: "Upload certificates and see what each country needs", go: () => window.location.assign("/dashboard#export") },
        { i: "📊", n: "Market prices", d: "Checked prices with their sources", go: () => setNav("prices") },
        { i: "🚚", n: "Haulage board", d: "Find a truck or post a load", go: () => setNav("haulage") },
    ].concat(partnersOn() ? [{ i: "🤝", n: "Partner services", d: "Pay later, cash advance, storage and inspection from partners", go: () => window.location.assign("/dashboard#partners") }] : []);
    return React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(200px,1fr))", gap: 14 } },
        t.map((x) => React.createElement("button", { key: x.n, type: "button", onClick: x.go, className: "card", style: { textAlign: "left", padding: 18, border: "1px solid var(--line)", borderRadius: 18, background: "var(--card)", cursor: "pointer" } },
            React.createElement("div", { style: { fontSize: 26, marginBottom: 8 }, "aria-hidden": true }, x.i),
            React.createElement("div", { style: { fontWeight: 800, fontSize: 16, color: "var(--ink)", marginBottom: 4 } }, x.n),
            React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, x.d))));
};
