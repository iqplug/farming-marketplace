// ── SHOP ──────────────────────────────────────────────────
const ShopPage = ({ onAddCart, setNav, products, globalSearch, initialCat, productsState, reloadProducts }) => {
    const [cat, setCat] = useState(initialCat || "all");
    const [search, setSearch] = useState(globalSearch || "");
    React.useEffect(() => { if (globalSearch !== undefined) setSearch(globalSearch); }, [globalSearch]);
    const catalog = products && products.length ? products : PRODUCTS_FALLBACK;
    const cats = ["all", ...Array.from(new Set(catalog.map(p => p.cat).filter(Boolean)))];
    const filtered = catalog.filter(p => (cat === "all" || p.cat === cat) && (search === "" || p.name.toLowerCase().includes(search.toLowerCase())));
    return React.createElement("div", { className: "afade" }, React.createElement(SH, { title: "🌿 Marketplace", sub: productsState === "loading" && !catalog.length ? "Loading produce…" : productsState === "error" && !catalog.length ? "Produce could not be loaded" : `${filtered.length} verified products · Export-ready from Nigerian farms` }),
        // Checkup F-07: say when produce is still loading or could not load, instead of "0 verified products".
        productsState === "loading" && !catalog.length ? React.createElement("p", { role: "status", className: "card", style: { padding: 18, marginBottom: 16 } }, "Loading produce…") : null,
        productsState === "error" && !catalog.length ? React.createElement("div", { role: "alert", className: "card", style: { padding: 18, marginBottom: 16 } },
            React.createElement("p", { style: { marginBottom: 10 } }, "Could not load produce. Check your connection and try again."),
            React.createElement("button", { type: "button", className: "btn btn-p btn-sm", onClick: () => reloadProducts && reloadProducts() }, "Try again")) : null, React.createElement("div", { style: { display: "flex", gap: 10, flexWrap: "wrap", marginBottom: 16 } }, React.createElement("div", { style: { position: "relative", flex: 1, minWidth: 220 } }, React.createElement("span", { style: { position: "absolute", left: 12, top: "50%", transform: "translateY(-50%)", color: "var(--muted)" } }, "🔍"), React.createElement("input", { "aria-label": "Search products, crops, origins", className: "fi", placeholder: "Search products, crops, origins…", value: search, onChange: e => setSearch(e.target.value), style: { paddingLeft: 34 } })), React.createElement("select", { "aria-label": "Sort by", className: "fi", style: { width: "auto" } }, React.createElement("option", null, "Most Popular"), React.createElement("option", null, "Highest Rated"), React.createElement("option", null, "Price ↑"), React.createElement("option", null, "Price ↓"))), React.createElement(InSeason, { setSearch }), React.createElement("div", { style: { display: "flex", gap: 7, flexWrap: "wrap", marginBottom: 20 } }, cats.map(c => React.createElement("button", { key: c, "aria-pressed": c === cat ? "true" : "false", onClick: () => setCat(c), style: { padding: "6px 13px", borderRadius: 999, fontSize: 14, fontWeight: 600, border: `1px solid ${c === cat ? "var(--green)" : "var(--line)"}`, background: c === cat ? "rgba(18,99,58,.12)" : "transparent", color: c === cat ? "var(--green)" : "var(--green-dark)", cursor: "pointer", fontFamily: "inherit" } }, c))), React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(200px,1fr))", gap: 16 } }, filtered.map(p => React.createElement(PCard, { key: p.id, p, onAdd: onAddCart, setNav }))),
        productsState === "ok" && catalog.length > 0 && filtered.length === 0 ? React.createElement("p", { role: "status", style: { padding: 18, color: "var(--muted)" } }, "No produce matches your search.") : null);
};
// ── MARKETPLACE ────────────────────────────────────────────
const MarketplacePage = ({ user, setNav }) => {
    const [tab, setTab] = useState("rfq");
    const [rfqs, setRfqs] = useState([]);
    const [livePrices, setLivePrices] = useState([]);
    React.useEffect(() => { (async () => { try {
        const r = await getLatestPrices();
        if (r && r.data && r.data.success) setLivePrices(r.data.data || []);
    } catch (_) {} })(); }, []);
    const [rfqLoading, setRfqLoading] = useState(true);
    const [showPost, setShowPost] = useState(false);
    const [quoteFor, setQuoteFor] = useState(null);
    const [rfqForm, setRfqForm] = useState({ title: "", qty: "", unit: "MT", budget: "", currency: "NGN", incoterm: "", destination: "", description: "", delivery_state: "", expires_days: 14 });
    const [quoteForm, setQuoteForm] = useState({ unit_price: "", qty_offer: "", lead_time_days: 7, message: "" });
    const loadRfqs = React.useCallback(async () => {
        try {
            const r = await getJsonEndpoint("api/rfq.php", { action: "list" });
            if (r && r.data && r.data.success) setRfqs((r.data.rfqs || []).map(x => ({
                id: x.id, ref: x.ref, title: x.title, buyer: x.buyer, qty: x.qty + " " + (x.unit || "MT"),
                budget: x.budget ? (x.currency === "USD" ? "$" : "₦") + Number(x.budget).toLocaleString() + (x.incoterm ? " " + x.incoterm : "") + (x.destination ? " · export to " + x.destination : "") : (x.destination ? "Export to " + x.destination : "Open budget"),
                expires: x.expires || "—", status: x.status, quotes: x.quotes
            })));
        } catch (_) {} finally { setRfqLoading(false); }
    }, []);
    React.useEffect(() => { loadRfqs(); }, [loadRfqs]);
    const postRfq = async () => {
        try {
            const r = await postJsonEndpoint("api/rfq.php", Object.assign({ action: "create" }, rfqForm));
            if (r && r.data && r.data.success) { window.__iqpToast("✅ " + r.data.message); setShowPost(false); setRfqForm({ title: "", qty: "", unit: "MT", budget: "", description: "", delivery_state: "", expires_days: 14 }); loadRfqs(); }
            else window.__iqpToast((r && r.data && r.data.message) || "Could not post RFQ", "warn");
        } catch (_) { window.__iqpToast("Network error. Try again.", "warn"); }
    };
    const [quoteSample, setQuoteSample] = useState(null);
    const submitQuote = async () => {
        try {
            const fd = new FormData();
            fd.append("action", "quote"); fd.append("rfq_id", quoteFor); fd.append("csrf_token", getCsrfToken());
            Object.keys(quoteForm).forEach(k => fd.append(k, quoteForm[k]));
            if (quoteSample) fd.append("sample", quoteSample);
            const res = await fetch("/api/rfq.php", { method: "POST", body: fd, credentials: "same-origin" });
            const data = await res.json();
            if (data && data.success) { window.__iqpToast("✅ " + data.message); setQuoteFor(null); setQuoteForm({ unit_price: "", qty_offer: "", lead_time_days: 7, message: "" }); setQuoteSample(null); loadRfqs(); }
            else window.__iqpToast((data && data.message) || "Could not submit quote", "warn");
        } catch (_) { window.__iqpToast("Network error. Try again.", "warn"); }
    };
    return React.createElement("div", { className: "afade" }, React.createElement(SH, { title: "🌐 B2B marketplace", sub: "Requests for quotes, offers and escrow between farms and buyers",
        action: React.createElement("div", { style: { display: "flex", gap: 8 } }, React.createElement("button", { className: "btn btn-p btn-sm", onClick: () => { if (!user) { window.__iqpToast("Sign in to post an RFQ", "warn"); setNav("login"); return; } setShowPost(true); } }, "+ Post RFQ"), React.createElement("button", { className: "btn btn-o btn-sm", onClick: () => { window.__iqpToast("Pick a product to make an offer on"); setNav("shop"); } }, "+ Make Offer"))
    }),
        showPost && user && React.createElement("div", { style: { position: "fixed", inset: 0, background: "rgba(0,0,0,.78)", zIndex: 9500, display: "flex", alignItems: "flex-start", justifyContent: "center", padding: "36px 14px", overflowY: "auto" }, onClick: e => { if (e.target === e.currentTarget) setShowPost(false); } },
            React.createElement("div", { className: "card", style: { padding: 22, border: "1px solid var(--green)", maxWidth: 640, width: "100%", background: "var(--card)" } },
                React.createElement("div", { style: { display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 14 } },
                    React.createElement("div", { style: { fontWeight: 800, color: "var(--ink)" } }, "📝 Post a Request for Quotation"),
                    React.createElement("button", { type: "button", className: "btn btn-g btn-sm", onClick: () => setShowPost(false) }, "✕")),
                React.createElement("div", { style: { display: "grid", gridTemplateColumns: "2fr 1fr 1fr", gap: 10, marginBottom: 10 } },
                    React.createElement("input", { "aria-label": "What do you need? e.g. 50MT Dried Ginger, export grade", className: "fi", placeholder: "What do you need? e.g. 50MT Dried Ginger, export grade", value: rfqForm.title, onChange: e => setRfqForm(f => Object.assign({}, f, { title: e.target.value })) }),
                    React.createElement("input", { "aria-label": "Qty", className: "fi", type: "number", placeholder: "Qty", value: rfqForm.qty, onChange: e => setRfqForm(f => Object.assign({}, f, { qty: e.target.value })) }),
                    React.createElement("select", { "aria-label": "Unit", className: "fi", value: rfqForm.unit, onChange: e => setRfqForm(f => Object.assign({}, f, { unit: e.target.value })) },
                        ["MT","kg","L","units"].map(u => React.createElement("option", { key: u, value: u }, u)))),
                React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 1fr 1fr", gap: 10, marginBottom: 10 } },
                    React.createElement("select", { "aria-label": "Currency", className: "fi", value: rfqForm.currency, onChange: e => setRfqForm(f => Object.assign({}, f, { currency: e.target.value })) }, React.createElement("option", { value: "NGN" }, "Naira ₦"), React.createElement("option", { value: "USD" }, "US dollars $")),
                    React.createElement("input", { "aria-label": "Budget (optional)", className: "fi", type: "number", placeholder: rfqForm.currency === "USD" ? "Budget $ (optional)" : "Budget ₦ (optional)", value: rfqForm.budget, onChange: e => setRfqForm(f => Object.assign({}, f, { budget: e.target.value })) }),
                    React.createElement("select", { "aria-label": "Trade term", className: "fi", value: rfqForm.incoterm, onChange: e => setRfqForm(f => Object.assign({}, f, { incoterm: e.target.value })) }, [["", "No trade term"], ["EXW", "Ex-warehouse (EXW)"], ["FCA", "Free carrier (FCA)"], ["FOB", "Free on board (FOB)"], ["CIF", "Cost, insurance, freight (CIF)"]].map(([v, l]) => React.createElement("option", { key: v, value: v }, l))),
                    React.createElement("select", { "aria-label": "Export destination", className: "fi", value: rfqForm.destination, onChange: e => setRfqForm(f => Object.assign({}, f, { destination: e.target.value })) }, [["", "Within Nigeria"], ["ECOWAS", "Export: ECOWAS"], ["GH", "Export: Ghana"], ["ZA", "Export: South Africa"], ["KE", "Export: Kenya"], ["EG", "Export: Egypt"], ["MA", "Export: Morocco"], ["AFCFTA", "Export: other AfCFTA country"], ["EU", "Export: EU"], ["UK", "Export: UK"], ["US", "Export: US"], ["CA", "Export: Canada"], ["UAE", "Export: UAE"], ["OTHER", "Export: other"]].map(([v, l]) => React.createElement("option", { key: v, value: v }, l))),
                    React.createElement("input", { "aria-label": "Delivery state e.g. Lagos", className: "fi", placeholder: "Delivery state e.g. Lagos", value: rfqForm.delivery_state, onChange: e => setRfqForm(f => Object.assign({}, f, { delivery_state: e.target.value })) }),
                    React.createElement("select", { "aria-label": "Open for", className: "fi", value: rfqForm.expires_days, onChange: e => setRfqForm(f => Object.assign({}, f, { expires_days: Number(e.target.value) })) },
                        [[7,"Open 7 days"],[14,"Open 14 days"],[30,"Open 30 days"]].map(([v,l]) => React.createElement("option", { key: v, value: v }, l)))),
                React.createElement("textarea", { "aria-label": "Details", className: "fi", rows: 3, placeholder: "Describe specs: grade, moisture %, packaging, certifications, delivery terms…", value: rfqForm.description, onChange: e => setRfqForm(f => Object.assign({}, f, { description: e.target.value })), style: { width: "100%", marginBottom: 12, resize: "vertical" } }),
                React.createElement("div", { style: { display: "flex", gap: 10 } },
                    React.createElement("button", { type: "button", className: "btn btn-p", onClick: postRfq }, "Post RFQ →"),
                    React.createElement("button", { type: "button", className: "btn btn-g", onClick: () => setShowPost(false) }, "Cancel")))), React.createElement("div", { className: "tab-bar", style: { marginBottom: 20 } }, [["rfq", "📝 RFQs"], ["offers", "🤝 Offers"], ["escrow", "🔒 Escrow"], ["prices", "📈 Prices"]].map(([t, l]) => React.createElement("button", { key: t, className: `tab${tab === t ? " act" : ""}`, "aria-pressed": tab === t, onClick: () => setTab(t) }, l))), tab === "rfq" && (rfqLoading ? React.createElement("div", { style: { padding: 30, textAlign: "center", color: "var(--muted)" } }, "Loading RFQ board…") : rfqs.length === 0 ? React.createElement("div", { className: "card", style: { padding: 30, textAlign: "center" } },
            React.createElement("div", { style: { fontSize: 38, marginBottom: 10 } }, "📋"),
            React.createElement("div", { style: { fontWeight: 700, color: "var(--ink)", marginBottom: 6 } }, "No open RFQs yet"),
            React.createElement("div", { style: { fontSize: 15, color: "var(--green-dark)", marginBottom: 16 } }, "Be the first to post what you need. Sellers will send you quotes."),
            React.createElement("button", { type: "button", className: "btn btn-p", onClick: () => user ? setShowPost(true) : setNav("login") }, "+ Post the first RFQ")) : React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(280px,1fr))", gap: 16 } }, rfqs.map(r => React.createElement("div", { key: r.id, className: "card card-h", style: { padding: 20 } }, React.createElement("div", { style: { display: "flex", justifyContent: "space-between", marginBottom: 8 } }, React.createElement("span", { style: { fontFamily: "monospace", fontSize: 14, color: "var(--green)" } }, r.ref || ("RFQ-" + r.id)), React.createElement("span", { className: "st st-i" }, r.status)), React.createElement("div", { style: { fontWeight: 700, fontSize: 14, color: "var(--ink)", marginBottom: 6 } }, r.title), React.createElement("div", { style: { fontSize: 14, color: "var(--muted)", marginBottom: 12 } }, "By: " + r.buyer + " · " + r.quotes + " quotes"), React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 8, marginBottom: 14 } }, [["Qty", String(r.qty)], ["Budget", r.budget], ["Expires", r.expires]].map(([l, v]) => React.createElement("div", { key: l, style: { background: "var(--field)", borderRadius: 8, padding: 9 } }, React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, l), React.createElement("div", { style: { fontSize: 14, fontWeight: 600, color: "var(--ink)" } }, v)))), React.createElement("div", { style: { display: "flex", gap: 8 } }, React.createElement("button", { className: "btn btn-p btn-sm", style: { flex: 1 }, onClick: () => user ? setQuoteFor(quoteFor === r.id ? null : r.id) : setNav("login") }, quoteFor === r.id ? "Close" : "Submit Quote"), React.createElement("button", { className: "btn btn-g btn-sm", onClick: () => window.__iqpToast(r.ref + " · " + r.buyer + " · " + r.quotes + " quotes received · expires " + r.expires, "info") }, "Details")),
        quoteFor === r.id && React.createElement("div", { style: { marginTop: 12, paddingTop: 12, borderTop: "1px solid var(--line)" } },
            React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 8, marginBottom: 8 } },
                React.createElement("input", { "aria-label": "Unit price ₦", className: "fi", type: "number", placeholder: "Unit price ₦", value: quoteForm.unit_price, onChange: e => setQuoteForm(f => Object.assign({}, f, { unit_price: e.target.value })) }),
                React.createElement("input", { "aria-label": "Qty you can supply", className: "fi", type: "number", placeholder: "Qty you can supply", value: quoteForm.qty_offer, onChange: e => setQuoteForm(f => Object.assign({}, f, { qty_offer: e.target.value })) })),
            React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 2fr", gap: 8, marginBottom: 10 } },
                React.createElement("select", { "aria-label": "Lead time", className: "fi", value: quoteForm.lead_time_days, onChange: e => setQuoteForm(f => Object.assign({}, f, { lead_time_days: Number(e.target.value) })) },
                    [[3,"3 days"],[7,"7 days"],[14,"14 days"],[30,"30 days"]].map(([v,l]) => React.createElement("option", { key: v, value: v }, "Lead: " + l))),
                React.createElement("input", { "aria-label": "Message to buyer (optional)", className: "fi", placeholder: "Message to buyer (optional)", value: quoteForm.message, onChange: e => setQuoteForm(f => Object.assign({}, f, { message: e.target.value })) })),
            React.createElement("label", { className: "btn btn-g btn-sm", style: { width: "100%", cursor: "pointer", marginBottom: 6, display: "block", textAlign: "center" } },
                quoteSample ? ("📎 " + quoteSample.name) : "📎 Attach product sample (photo/video)",
                React.createElement("input", { type: "file", accept: "image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime", style: { display: "none" }, onChange: e => { const fl = e.target.files[0]; if (fl && fl.size > 25 * 1024 * 1024) { window.__iqpToast("Max 25MB video / 8MB photo", "warn"); return; } setQuoteSample(fl); } })),
            React.createElement("button", { className: "btn btn-p btn-sm", style: { width: "100%" }, onClick: submitQuote }, "Send Quote →")))))), tab === "prices" && (livePrices.length === 0 ? React.createElement("div", { className: "card", style: { padding: 28, textAlign: "center", color: "var(--green-dark)", fontSize: 14 } }, "No market prices yet. They appear here when IQP staff record them on market visits.") : React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(180px,1fr))", gap: 12 } }, livePrices.map(m => React.createElement("div", { key: m.crop, className: "card", style: { padding: 16 } }, React.createElement("div", { style: { fontSize: 24, marginBottom: 5 } }, m.emoji || "🌾"), React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, m.crop), React.createElement("div", { style: { fontSize: 20, fontWeight: 900, color: "var(--green)" } }, "₦" + m.price.toLocaleString()), React.createElement("div", { style: { fontSize: 14, color: "var(--muted)", marginBottom: 6 } }, "per MT · Vol: " + m.volume), React.createElement("span", { style: { fontSize: 14, fontWeight: 700, color: m.change >= 0 ? "var(--green)" : "var(--pepper)" } }, (m.trend === "up" ? "↑" : "↓") + " ₦" + Math.abs(m.change).toLocaleString()))))), (tab === "offers" || tab === "escrow") && React.createElement("div", { className: "card", style: { padding: 28, textAlign: "center" } }, React.createElement("div", { style: { fontSize: 40, marginBottom: 12 } }, tab === "offers" ? "🤝" : "🔒"), React.createElement("div", { style: { fontWeight: 700, color: "var(--ink)", marginBottom: 8 } }, user ? "No active " + (tab === "offers" ? "offers" : "escrow") + " yet" : "Sign in to access this feature"), React.createElement("button", { className: "btn btn-p", onClick: () => setNav(user ? "home" : "login") }, user ? "Browse Products →" : "Sign In →")));
};
// ── AI PAGE (v14: the IQP assistant, see 46-agent.js; the system prompt lives only on the server) ──
const AIPage = ({ user, setNav }) => React.createElement("div", { className: "afade", style: { maxWidth: 820, margin: "0 auto" } },
    React.createElement(SH, { title: "🤖 IQP assistant", sub: "Ask about crops, pests, prices, harvest seasons, weather, export papers or your orders. It looks things up and shows its sources." }),
    React.createElement("div", { className: "card", style: { overflow: "hidden" } }, React.createElement(AgentChat, { user, setNav, ctx: { page: "ai" }, height: "min(70vh, 640px)" })));
