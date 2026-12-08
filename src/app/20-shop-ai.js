// ── SHOP ──────────────────────────────────────────────────
const ShopPage = ({ onAddCart, setNav, products, globalSearch, initialCat }) => {
    const [cat, setCat] = useState(initialCat || "all");
    const [search, setSearch] = useState(globalSearch || "");
    React.useEffect(() => { if (globalSearch !== undefined) setSearch(globalSearch); }, [globalSearch]);
    const catalog = products && products.length ? products : PRODUCTS_FALLBACK;
    const cats = ["all", ...Array.from(new Set(catalog.map(p => p.cat).filter(Boolean)))];
    const filtered = catalog.filter(p => (cat === "all" || p.cat === cat) && (search === "" || p.name.toLowerCase().includes(search.toLowerCase())));
    return React.createElement("div", { className: "afade" }, React.createElement(SH, { title: "🌿 Marketplace", sub: `${filtered.length} verified products · Export-ready from Nigerian farms` }), React.createElement("div", { style: { display: "flex", gap: 10, flexWrap: "wrap", marginBottom: 16 } }, React.createElement("div", { style: { position: "relative", flex: 1, minWidth: 220 } }, React.createElement("span", { style: { position: "absolute", left: 12, top: "50%", transform: "translateY(-50%)", color: "var(--muted)" } }, "🔍"), React.createElement("input", { "aria-label": "Search products, crops, origins", className: "fi", placeholder: "Search products, crops, origins…", value: search, onChange: e => setSearch(e.target.value), style: { paddingLeft: 34 } })), React.createElement("select", { "aria-label": "Sort by", className: "fi", style: { width: "auto" } }, React.createElement("option", null, "Most Popular"), React.createElement("option", null, "Highest Rated"), React.createElement("option", null, "Price ↑"), React.createElement("option", null, "Price ↓"))), React.createElement(InSeason, { setSearch }), React.createElement("div", { style: { display: "flex", gap: 7, flexWrap: "wrap", marginBottom: 20 } }, cats.map(c => React.createElement("button", { key: c, "aria-pressed": c === cat ? "true" : "false", onClick: () => setCat(c), style: { padding: "6px 13px", borderRadius: 999, fontSize: 14, fontWeight: 600, border: `1px solid ${c === cat ? "var(--green)" : "var(--line)"}`, background: c === cat ? "rgba(18,99,58,.12)" : "transparent", color: c === cat ? "var(--green)" : "var(--green-dark)", cursor: "pointer", fontFamily: "inherit" } }, c))), React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(200px,1fr))", gap: 16 } }, filtered.map(p => React.createElement(PCard, { key: p.id, p, onAdd: onAddCart, setNav }))));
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
                    React.createElement("button", { type: "button", className: "btn btn-g", onClick: () => setShowPost(false) }, "Cancel")))), React.createElement("div", { className: "tab-bar", style: { marginBottom: 20 } }, [["rfq", "📝 RFQs"], ["offers", "🤝 Offers"], ["escrow", "🔒 Escrow"], ["prices", "📈 Prices"]].map(([t, l]) => React.createElement("button", { key: t, className: `tab${tab === t ? " act" : ""}`, onClick: () => setTab(t) }, l))), tab === "rfq" && (rfqLoading ? React.createElement("div", { style: { padding: 30, textAlign: "center", color: "var(--muted)" } }, "Loading RFQ board…") : rfqs.length === 0 ? React.createElement("div", { className: "card", style: { padding: 30, textAlign: "center" } },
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
// ── AI PAGE ───────────────────────────────────────────────
const AIPage = ({ user, setNav }) => {
    if (!user) return React.createElement("div", { className: "afade", style: { maxWidth: 520, margin: "60px auto", textAlign: "center", padding: 20 } },
        React.createElement("h1", { style: { fontSize: 24, marginBottom: 10 } }, "AI farm advisor"),
        React.createElement("p", { style: { color: "var(--muted)", marginBottom: 18 } }, "Sign in to ask the AI advisor about prices, crops and exports."),
        React.createElement("button", { className: "btn btn-p", onClick: () => setNav("login") }, "Sign in"));
    return React.createElement(AIChat);
};
const AIChat = () => {
    const [msgs, setMsgs] = useState([{ role: "assistant", content: "Ẹ káàbọ̀! I'm the IQP AI advisor. Ask me about crops, pests, soil, harvest timing or export papers. Báwo ni mo ṣe lè ràn ọ́ lọ́wọ́?" }]);
    const [input, setInput] = useState("");
    const [loading, setLoading] = useState(false);
    const endRef = useRef(null);
    const tools = [
        { l: "Market Brief", i: "📈", p: "Give me a current market intelligence brief for cassava, moringa, and pepper in Nigeria." },
        { l: "Export Prep", i: "🌍", p: "What documents do I need to export organic moringa powder from Nigeria to the EU in 2026?" },
        { l: "Disease Scan", i: "🔬", p: "Top 5 diseases affecting cassava in southwest Nigeria and how to treat them organically?" },
        { l: "Harvest Plan", i: "🗓️", p: "Create a complete harvest and post-harvest checklist for cassava being sold to export buyers." },
        { l: "Fertilizer", i: "🌱", p: "What NPK fertilizer schedule should I use for moringa production in Oyo State Nigeria?" },
        { l: "Export docs", i: "📄", p: "Which documents do I need to export dried ginger from Nigeria to the EU?" },
        { l: "Weather Action", i: "🌦️", p: "Heavy rain forecast for 3 days. What should I do on my cassava and pepper farm before it starts?" },
        { l: "Seller Strategy", i: "💡", p: "How can I position my cassava products to attract international buyers on IQP Farms Marketplace?" },
    ];
    const send = async (text) => {
        const msg = text || input;
        if (!msg.trim() || loading)
            return;
        setMsgs(m => [...m, { role: "user", content: msg }]);
        setInput("");
        setLoading(true);
        try {
            const { data } = await postJsonEndpoint("api/ai.php", {
                action: "chat",
                prompt: msg,
                history: JSON.stringify(msgs.slice(-12).map(m => ({ role: m.role, content: m.content }))),
                system: "You are IQP AI Farm Advisor for IQP Farms Limited, an agricultural B2B marketplace in Ibadan, Nigeria. Help with market prices, crop advisory, export guidance, pest and disease diagnosis, soil management, fertilizer schedules, harvest planning, farm finance, and IQPBox platform features. Be concise, practical, Nigeria-market-aware, and encouraging."
            });
            setMsgs(m => [...m, { role: "assistant", content: data?.text || data?.message || "Connection issue. Please retry." }]);
        }
        catch (_a) {
            setMsgs(m => [...m, { role: "assistant", content: "⚠️ Network error. Check connection and try again." }]);
        }
        finally {
            setLoading(false);
            setTimeout(() => { var _a; return (_a = endRef.current) === null || _a === void 0 ? void 0 : _a.scrollIntoView({ behavior: "smooth" }); }, 100);
        }
    };
    return React.createElement("div", { className: "afade", style: { maxWidth: 780, margin: "0 auto" } }, React.createElement(SH, { title: "🤖 IQP AI advisor", sub: "Powered by Claude · 24/7 agricultural intelligence for Nigerian farmers" }), React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(140px,1fr))", gap: 10, marginBottom: 20 } }, tools.map(t => React.createElement("button", { key: t.l, onClick: () => send(t.p), className: "card card-h", style: { padding: 14, background: "none", border: "1px solid var(--line)", cursor: "pointer", textAlign: "center", width: "100%", fontFamily: "inherit" } }, React.createElement("div", { style: { fontSize: 20, marginBottom: 5 } }, t.i), React.createElement("div", { style: { fontSize: 14, fontWeight: 600, color: "var(--ink)" } }, t.l)))), React.createElement("div", { className: "card" }, React.createElement("div", { style: { background: "var(--field)", padding: "12px 18px", borderBottom: "1px solid var(--line)", display: "flex", alignItems: "center", gap: 10 } }, React.createElement("div", { className: "apulse", style: { width: 8, height: 8, borderRadius: "50%", background: "var(--green)" } }), React.createElement("span", { style: { fontSize: 15, fontWeight: 700, color: "var(--ink)" } }, "AI Farm Advisor"), React.createElement(Pill, { label: "Online", cls: "bg", size: 10 }), React.createElement("span", { style: { marginLeft: "auto", fontSize: 13, color: "var(--muted)" } }, "claude-sonnet-4-6")), React.createElement("div", { style: { height: 360, overflowY: "auto", padding: 18, display: "flex", flexDirection: "column", gap: 12 } }, msgs.map((m, i) => React.createElement("div", { key: i, style: { display: "flex", justifyContent: m.role === "user" ? "flex-end" : "flex-start" } }, React.createElement("div", { style: { maxWidth: "82%", padding: "11px 15px", borderRadius: m.role === "user" ? "18px 18px 4px 18px" : "18px 18px 18px 4px", background: m.role === "user" ? "linear-gradient(135deg,var(--green),var(--green-dark))" : "var(--field)", border: m.role === "assistant" ? "1px solid var(--line)" : "none", fontSize: 15, lineHeight: 1.65, color: m.role === "user" ? "#fff" : "var(--ink)" } }, m.role === "assistant" && React.createElement("div", { style: { fontSize: 13, color: "var(--muted)", marginBottom: 4 } }, "🤖 IQP AI"), m.role === "assistant" ? renderMD(m.content) : m.content))), loading && React.createElement("div", { style: { display: "flex" } }, React.createElement("div", { style: { padding: "12px 16px", borderRadius: "18px 18px 18px 4px", background: "var(--field)", border: "1px solid var(--line)", display: "flex", gap: 4 } }, [0, 1, 2].map(i => React.createElement("div", { key: i, className: "apulse", style: { width: 6, height: 6, borderRadius: "50%", background: "var(--green)", animationDelay: `${i * .15}s` } })))), React.createElement("div", { ref: endRef })), React.createElement("div", { style: { padding: "12px 16px", borderTop: "1px solid var(--line)", display: "flex", gap: 10 } }, React.createElement("input", { "aria-label": "Ask about crops, prices, export, loans, weather", className: "fi", placeholder: "Ask about crops, prices, export, loans, weather…", value: input, onChange: e => setInput(e.target.value), onKeyDown: e => e.key === "Enter" && !e.shiftKey && send(), style: { borderRadius: 999 } }), React.createElement("button", { className: "btn btn-p", onClick: () => send(), disabled: !input.trim() || loading, style: { borderRadius: 999, flexShrink: 0 } }, loading ? React.createElement("span", { className: "aspin" }, "⟳") : "Send →"))), React.createElement("div", { style: { marginTop: 12, display: "flex", flexWrap: "wrap", gap: 8 } }, ["Best cassava price this week?", "Prepare moringa for EU export?", "Why are my cassava leaves yellow?", "How to get AgriLend loan?"].map(p => React.createElement("button", { key: p, onClick: () => send(p), style: { fontSize: 14, padding: "6px 12px", border: "1px solid var(--line)", borderRadius: 999, background: "transparent", color: "var(--green-dark)", cursor: "pointer", fontFamily: "inherit" } }, p))));
};
