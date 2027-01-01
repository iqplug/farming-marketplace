// Market prices (v12 Next): researched Nigerian prices with their source and date, from the server page /prices
// (app/Http/PageRenderer.php::prices). IQP's own estimates are never shown here. v15.27: the group "Nigeria market
// averages" holds the daily World Bank (monthly estimates, labelled as such) and WFP prices, dated by month.
const PRICE_HOW = { quoted: "as published", derived: "worked out from a bag or tonne price", listing: "seller listing", checked: "checked by IQP staff" };
const PricesPage = ({ setNav }) => {
    const rows = (window.__iqpData && Array.isArray(window.__iqpData.prices)) ? window.__iqpData.prices : [];
    const [q, setQ] = useState("");
    const shown = rows.filter((r) => !q || (r.name + " " + (r.category || "")).toLowerCase().includes(q.toLowerCase()));
    const groups = {};
    shown.forEach((r) => { (groups[r.category || "Other"] = groups[r.category || "Other"] || []).push(r); });
    const date = (d) => { if (!d) return ""; const t = new Date(d + "T12:00:00"); return isNaN(t) ? d : t.toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" }); };
    return React.createElement("div", { className: "afade", style: { maxWidth: 980, margin: "0 auto" } },
        React.createElement(SH, { title: "Farm produce prices in Nigeria", sub: "Market prices we checked, with where each one came from and when. A guide, not an offer: prices move every week." }),
        React.createElement("div", { className: "card", style: { padding: 20, marginBottom: 16 } },
            React.createElement("label", { htmlFor: "price-q", style: { fontWeight: 600, display: "block", marginBottom: 6 } }, "Find a product"),
            React.createElement("input", { id: "price-q", value: q, onChange: (e) => setQ(e.target.value), placeholder: "garri, beans, pepper…", style: { width: "100%", maxWidth: 360, padding: "10px 12px", fontSize: 16, border: "1px solid var(--line)", borderRadius: 8 } })),
        !rows.length ? React.createElement("div", { className: "card", style: { padding: 24 } }, "No prices recorded yet.")
        : Object.keys(groups).sort().map((g) => React.createElement("div", { key: g, className: "card", style: { padding: 20, marginBottom: 16, overflowX: "auto" } },
            React.createElement("h2", { style: { fontSize: 18, margin: "0 0 10px" } }, g),
            React.createElement("table", { style: { width: "100%", borderCollapse: "collapse", fontSize: 14 } },
                React.createElement("thead", null, React.createElement("tr", null, ["Product", "Market price", "Where it came from"].map((h) => React.createElement("th", { key: h, style: { textAlign: "left", padding: "6px 8px", borderBottom: "1px solid var(--line)" } }, h)))),
                React.createElement("tbody", null, groups[g].map((r) => React.createElement("tr", { key: r.slug },
                    React.createElement("td", { style: { padding: "8px", borderBottom: "1px solid var(--line)" } },
                        r.live ? React.createElement("a", { href: "/product/" + encodeURIComponent(r.slug), onClick: (e) => { e.preventDefault(); setNav("product", r.slug); } }, r.name) : r.name),
                    React.createElement("td", { style: { padding: "8px", borderBottom: "1px solid var(--line)", whiteSpace: "nowrap", fontWeight: 600 } }, "₦" + Number(r.price).toLocaleString("en-NG") + " per " + r.unit),
                    React.createElement("td", { style: { padding: "8px", borderBottom: "1px solid var(--line)", color: "var(--muted)" } },
                        r.url ? React.createElement("a", { href: r.url, target: "_blank", rel: "nofollow noopener" }, r.source || "source") : (r.source || ""),
                        r.date ? " (" + (String(r.slug).startsWith("market-") ? new Date(r.date + "T12:00:00").toLocaleDateString("en-GB", { month: "short", year: "numeric" }) : date(r.date)) + ")" : "", " · ", PRICE_HOW[r.confidence] || r.confidence,
                        r.basis ? React.createElement("div", { style: { fontSize: 13, marginTop: 2 } }, r.basis) : null))))))));
};
