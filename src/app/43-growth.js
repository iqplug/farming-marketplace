// ── v13 Phase C screens: farm page, cooperative, export documents, product extras, gifts, in season ─────────────
const MONTHS = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];

// C1: seller's farm page
const FarmTab = ({ user }) => {
    const [f, setF] = React.useState(null); const [msg, setMsg] = React.useState(""); const [ph, setPh] = React.useState(null); const [cap, setCap] = React.useState("");
    const me = user;
    React.useEffect(() => { if (me) getJsonEndpoint("api/farm.php", { seller_id: me.id }).then(({ data }) => setF((data && data.farm) || { state: "", lga: "", crops: "", about: "", harvest_months: [], photos: [] })); }, [me && me.id]);
    if (!f || !me) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    const set = (k) => (e) => setF(Object.assign({}, f, { [k]: e.target.value }));
    const tog = (m) => setF(Object.assign({}, f, { harvest_months: f.harvest_months.includes(m) ? f.harvest_months.filter((x) => x !== m) : f.harvest_months.concat([m]) }));
    const save = async () => { const r = await v13post("api/farm.php", { action: "save", state: f.state, lga: f.lga, crops: f.crops, about: f.about || "", harvest_months: f.harvest_months.join(",") }); setMsg(r.message || "Could not save."); if (r.farm) setF(r.farm); };
    return React.createElement("div", { className: "card", style: { padding: 22, display: "grid", gap: 10, maxWidth: 620 }, "aria-label": "My farm page" },
        React.createElement("h3", { style: { margin: 0 } }, "🌾 My farm page"),
        React.createElement("p", { style: { margin: 0, fontSize: 14, color: "var(--muted)" } }, "Buyers see this on your products and can visit it from your Farm World stall. Give your state and LGA only, never your exact address."),
        v13lab("State", React.createElement("input", { value: f.state, onChange: set("state"), style: v13inp })), v13lab("LGA", React.createElement("input", { value: f.lga, onChange: set("lga"), style: v13inp })),
        v13lab("What you grow", React.createElement("input", { value: f.crops, onChange: set("crops"), placeholder: "Cassava, yam, maize", style: v13inp })),
        React.createElement("fieldset", { style: { border: "1px solid var(--line)", borderRadius: 8, padding: 10 } }, React.createElement("legend", { style: { fontSize: 14, fontWeight: 600 } }, "Harvest months"),
            MONTHS.map((m, k) => React.createElement("label", { key: m, style: { marginRight: 10, fontSize: 14 } }, React.createElement("input", { type: "checkbox", checked: f.harvest_months.includes(k + 1), onChange: () => tog(k + 1) }), " " + m))),
        v13lab("About the farm", React.createElement("textarea", { value: f.about || "", onChange: set("about"), rows: 3, maxLength: 600, style: v13inp })),
        React.createElement("button", { className: "btn btn-p", onClick: save }, "Save farm page"),
        React.createElement("h4", { style: { margin: "8px 0 0" } }, "Photos (" + (f.photos || []).length + " of 6)"),
        React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap" } }, (f.photos || []).map((p) => React.createElement("figure", { key: p.id, style: { margin: 0, width: 120 } },
            React.createElement("img", { onError: (e) => { e.currentTarget.style.display = "none"; }, src: "/" + p.path, alt: p.caption || "Farm photo", style: { width: 120, height: 90, objectFit: "cover", borderRadius: 6 } }),
            React.createElement("button", { className: "btn btn-sm", onClick: async () => { const r = await v13post("api/farm.php", { action: "remove_photo", id: p.id }); setMsg(r.message); if (r.farm) setF(r.farm); } }, "Remove")))),
        React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" } },
            React.createElement("input", { type: "file", accept: "image/*", "aria-label": "Farm photo", onChange: (e) => setPh(e.target.files[0] || null) }),
            React.createElement("input", { "aria-label": "Caption", placeholder: "Caption", value: cap, onChange: (e) => setCap(e.target.value), style: v13inp }),
            React.createElement("button", { className: "btn btn-g btn-sm", disabled: !ph, onClick: async () => { const r = await v13post("api/farm.php", { action: "add_photo", caption: cap }, { photo: ph }); setMsg(r.message); if (r.farm) { setF(r.farm); setCap(""); } } }, "Add photo")),
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: 0 } }, msg) : null);
};

// C3: cooperative
const CoopTab = () => {
    const [d, setD] = React.useState(null); const [msg, setMsg] = React.useState(""); const [f, setF] = React.useState({ name: "", state: "", reg_no: "" });
    const load = async () => { const { data } = await getJsonEndpoint("api/coops.php", { action: "mine" }); setD(data && data.success ? data : { coop: null, list: [] }); };
    React.useEffect(() => { load(); }, []);
    const act = async (b) => { const r = await v13post("api/coops.php", b); setMsg(r.message || "Could not save."); if (r.success) load(); };
    if (!d) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    const note = msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: 0 } }, msg) : null;
    const c = d.coop;
    if (!c) return React.createElement("div", { style: { display: "grid", gap: 16 } }, note,
        React.createElement("div", { className: "card", style: { padding: 22, display: "grid", gap: 10, maxWidth: 520 }, "aria-label": "Start a cooperative" },
            React.createElement("h3", { style: { margin: 0 } }, "🏛️ Start a cooperative"),
            React.createElement("p", { style: { margin: 0, fontSize: 14, color: "var(--muted)" } }, "Members keep selling under their own accounts and are paid separately. The cooperative gets one combined stock list, one RFQ inbox and a hall at your Farm World stall. IQP staff verify it first."),
            v13lab("Name", React.createElement("input", { value: f.name, onChange: (e) => setF(Object.assign({}, f, { name: e.target.value })), style: v13inp })),
            v13lab("State", React.createElement("input", { value: f.state, onChange: (e) => setF(Object.assign({}, f, { state: e.target.value })), style: v13inp })),
            v13lab("Registration number (if registered)", React.createElement("input", { value: f.reg_no, onChange: (e) => setF(Object.assign({}, f, { reg_no: e.target.value })), style: v13inp })),
            React.createElement("button", { className: "btn btn-p", onClick: () => act(Object.assign({ action: "create" }, f)) }, "Create")),
        React.createElement("div", { className: "card", style: { padding: 22 } }, React.createElement("h3", { style: { marginTop: 0 } }, "Or join one"),
            !d.list.length ? React.createElement("p", null, "No verified cooperatives yet.") : d.list.map((x) => React.createElement("div", { key: x.id, style: { borderTop: "1px solid var(--line)", padding: "8px 0", display: "flex", gap: 10, alignItems: "center" } },
                React.createElement("b", null, x.name), React.createElement("span", null, x.state + " · " + x.members + " member(s)"), React.createElement("button", { className: "btn btn-g btn-sm", onClick: () => act({ action: "join", id: x.id }) }, "Ask to join")))));
    if (c.my_status === "pending") return React.createElement("div", { className: "card", style: { padding: 22 } }, note, "You asked to join " + c.name + ". Its admin will approve you.");
    return React.createElement("div", { style: { display: "grid", gap: 16 } }, note,
        React.createElement("div", { className: "card", style: { padding: 22 } }, React.createElement("h3", { style: { marginTop: 0 } }, "🏛️ " + c.name + (c.verified_at ? " ✓ verified" : " (waiting for IQP to verify)")),
            (c.members || []).map((m) => React.createElement("div", { key: m.id, style: { display: "flex", gap: 10, alignItems: "center", padding: "4px 0" } }, React.createElement("span", null, m.name + " · " + m.status),
                c.is_admin && m.status === "pending" ? React.createElement(React.Fragment, null, React.createElement("button", { className: "btn btn-g btn-sm", onClick: () => act({ action: "decide", member_id: m.id, approve: "1" }) }, "Approve"), React.createElement("button", { className: "btn btn-sm", onClick: () => act({ action: "decide", member_id: m.id, approve: "0" }) }, "Decline")) : null)),
            !c.is_admin ? React.createElement("button", { className: "btn btn-sm", style: { marginTop: 8 }, onClick: () => act({ action: "leave" }) }, "Leave") : null),
        React.createElement("div", { className: "card", style: { padding: 22 } }, React.createElement("h3", { style: { marginTop: 0 } }, "Combined stock"),
            !(c.stock || []).length ? React.createElement("p", null, "No live listings yet.") : (c.stock || []).map((p) => React.createElement("div", { key: p.id, style: { padding: "4px 0" } }, p.name + " · " + p.stock + " " + p.unit + " · " + v13money(p.price) + "/" + p.unit + " · " + p.member))),
        c.is_admin ? React.createElement("div", { className: "card", style: { padding: 22 } }, React.createElement("h3", { style: { marginTop: 0 } }, "RFQ inbox"),
            !(c.rfqs || []).length ? React.createElement("p", null, "No open requests your members could quote on.") : c.rfqs.map((r) => React.createElement("div", { key: r.id, style: { padding: "4px 0" } }, (r.title || "") + " · " + (r.quantity || r.qty || "") + " " + (r.unit || "")))) : null);
};

// C6: export documents
const ExportTab = () => {
    const [d, setD] = React.useState(null); const [prods, setProds] = React.useState([]); const [msg, setMsg] = React.useState("");
    const [f, setF] = React.useState({ product_id: "", destination: "EU", doc_type: "phytosanitary", expires_on: "" }); const [file, setFile] = React.useState(null);
    const load = async () => { const a = await getJsonEndpoint("api/export.php", { action: "mine" }); setD(a.data || null); const b = await getJsonEndpoint("api/seller_products.php", { action: "mine" }); setProds((b.data && b.data.products) || []); };
    React.useEffect(() => { load(); }, []);
    if (!d) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    const set = (k) => (e) => setF(Object.assign({}, f, { [k]: e.target.value }));
    return React.createElement("div", { style: { display: "grid", gap: 16 } },
        React.createElement("div", { className: "card", style: { padding: 22, display: "grid", gap: 10, maxWidth: 560 }, "aria-label": "Export documents" },
            React.createElement("h3", { style: { margin: 0 } }, "🚢 Export documents"),
            React.createElement("p", { style: { margin: 0, fontSize: 14, color: "var(--muted)" } }, "A product shows \"Export-ready\" for a destination once IQP staff approve its phytosanitary certificate and certificate of origin for that destination, while both are in date. IQP does not ship abroad; freight is the buyer's agent or a partner."),
            v13lab("Product", React.createElement("select", { value: f.product_id, onChange: set("product_id"), style: v13inp }, React.createElement("option", { value: "" }, "Choose"), prods.map((p) => React.createElement("option", { key: p.id, value: p.id }, p.name)))),
            v13lab("Destination", React.createElement("select", { value: f.destination, onChange: set("destination"), style: v13inp }, Object.keys(d.destinations).map((k) => React.createElement("option", { key: k, value: k }, d.destinations[k])))),
            v13lab("Document", React.createElement("select", { value: f.doc_type, onChange: set("doc_type"), style: v13inp }, Object.keys(d.types).map((k) => React.createElement("option", { key: k, value: k }, d.types[k])))),
            v13lab("Expires on (if it has a date)", React.createElement("input", { type: "date", value: f.expires_on, onChange: set("expires_on"), style: v13inp })),
            v13lab("File (PDF or photo)", React.createElement("input", { type: "file", accept: "application/pdf,image/*", onChange: (e) => setFile(e.target.files[0] || null) })),
            React.createElement("button", { className: "btn btn-p", disabled: !file || !f.product_id, onClick: async () => { const r = await v13post("api/export.php", Object.assign({ action: "upload" }, f), { file }); setMsg(r.message || "Could not upload."); if (r.success) load(); } }, "Upload"),
            msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: 0 } }, msg) : null),
        React.createElement(ExportReadiness, { prods }),
        React.createElement("div", { className: "card", style: { padding: 22 } }, !d.documents.length ? "No documents yet." : d.documents.map((x) => React.createElement("div", { key: x.id, style: { padding: "4px 0" } },
            x.product + " · " + x.destination + " · " + (d.types[x.doc_type] || x.doc_type) + " · " + x.status + (x.note ? " (" + x.note + ")" : "") + " ", React.createElement("a", { href: "/api/export.php?action=file&id=" + x.id, target: "_blank", rel: "noopener" }, "View")))));
};

// v14 Phase 4: for one product, which destinations it is ready for and what is missing
const ExportReadiness = ({ prods }) => {
    const [pid, setPid] = React.useState(""); const [t, setT] = React.useState(null);
    React.useEffect(() => { if (!pid) { setT(null); return; } getJsonEndpoint("api/export.php", { action: "table", product_id: pid }).then(({ data }) => setT(data && data.success ? data : null)).catch(() => setT(null)); }, [pid]);
    const word = { approved: "✓ approved", pending: "⏳ waiting for review", rejected: "✕ rejected", expired: "⚠ expired", missing: "— missing" };
    return React.createElement("div", { className: "card", style: { padding: 22 }, "aria-label": "Export readiness" },
        React.createElement("h3", { style: { margin: "0 0 8px" } }, "Ready for which destinations?"),
        v13lab("Product", React.createElement("select", { value: pid, onChange: (e) => setPid(e.target.value), style: v13inp }, React.createElement("option", { value: "" }, "Choose"), prods.map((p) => React.createElement("option", { key: p.id, value: p.id }, p.name)))),
        t ? React.createElement("div", { style: { overflowX: "auto", marginTop: 10 } }, React.createElement("table", { style: { width: "100%", fontSize: 14, borderCollapse: "collapse" } },
            React.createElement("thead", null, React.createElement("tr", null, ["Destination", t.types.phytosanitary || "Phytosanitary", t.types.origin || "Origin", "Export-ready", ""].map((h) => React.createElement("th", { key: h, style: { textAlign: "left", padding: "6px 8px", borderBottom: "1px solid var(--line)" } }, h)))),
            React.createElement("tbody", null, t.rows.map((r) => React.createElement("tr", { key: r.code },
                React.createElement("td", { style: { padding: "6px 8px" } }, r.name),
                React.createElement("td", { style: { padding: "6px 8px" } }, word[r.docs.phytosanitary] || r.docs.phytosanitary),
                React.createElement("td", { style: { padding: "6px 8px" } }, word[r.docs.origin] || r.docs.origin),
                React.createElement("td", { style: { padding: "6px 8px", fontWeight: 700 } }, r.ready ? "Yes" : "No"),
                React.createElement("td", { style: { padding: "6px 8px" } }, r.rule ? React.createElement("a", { href: "/export" }, "What else it needs") : null)))))) : null);
};

// product page: farm, grade record, export badges, in season
const ProductExtras = ({ p }) => {
    const [farm, setFarm] = React.useState(null); const [exp, setExp] = React.useState([]); const [season, setSeason] = React.useState(null);
    React.useEffect(() => {
        if (p.seller_id) getJsonEndpoint("api/farm.php", { seller_id: p.seller_id }).then(({ data }) => setFarm((data && data.farm) || null)).catch(() => {});
        getJsonEndpoint("api/export.php", { action: "readiness", product_id: p.id }).then(({ data }) => setExp((data && data.destinations) || [])).catch(() => {});
        getJsonEndpoint("api/harvest.php", { action: "season" }).then(({ data }) => { const n = String(p.name || "").toLowerCase(); const hit = ((data && data.crops) || []).find((c) => c.keywords.some((k) => k && new RegExp("\\b" + k.replace(/[.*+?^${}()|[\]\\]/g, "\\$&") + "\\b").test(n))); setSeason(hit || null); }).catch(() => {});
    }, [p.id]);
    const g = farm && farm.grades; const graded = g ? g.A + g.B + g.C : 0;
    if (!farm && !exp.length && !season) return null;
    return React.createElement("section", { className: "card", style: { padding: 18, margin: "0 0 16px" }, "aria-label": "About this produce" },
        season ? React.createElement("p", { style: { margin: "0 0 6px" } }, "🌱 In season now (" + season.region + "). Source: ", React.createElement("a", { href: season.url, target: "_blank", rel: "noopener noreferrer" }, "FAO / " + season.crop)) : null,
        exp.length ? React.createElement("p", { style: { margin: "0 0 6px", fontWeight: 700 } }, "🚢 Export-ready: " + exp.map((x) => x.name).join(", ") + " (documents checked by IQP staff)") : null,
        farm ? React.createElement(React.Fragment, null,
            React.createElement("h2", { style: { fontSize: 18, margin: "4px 0" } }, "🌾 The farm"),
            React.createElement("p", { style: { margin: "0 0 6px" } }, farm.name + "'s farm in " + farm.lga + ", " + farm.state + " · grows " + farm.crops + (farm.harvest_months.length ? " · harvests in " + farm.harvest_months.map((m) => MONTHS[m - 1]).join(", ") : "")),
            farm.about ? React.createElement("p", { style: { margin: "0 0 6px", color: "var(--muted)" } }, farm.about) : null,
            farm.journey ? React.createElement("a", { className: "btn btn-o btn-sm", href: "/farm/" + farm.seller_id, style: { margin: "0 0 8px", display: "inline-flex" } }, "🎬 " + farm.name + "'s farm journey") : null,
            graded ? React.createElement("p", { style: { margin: "0 0 6px" } }, graded + " lots graded: " + g.A + " A, " + g.B + " B, " + g.C + " C") : null,
            farm.photos.length ? React.createElement("div", { style: { display: "flex", gap: 8, overflowX: "auto" } }, farm.photos.map((ph) => React.createElement("img", { onError: (e) => { e.currentTarget.style.display = "none"; }, key: ph.id, src: "/" + ph.path, alt: ph.caption || "Farm photo", loading: "lazy", style: { width: 160, height: 110, objectFit: "cover", borderRadius: 8 } }))) : null) : null);
};

// C4: gift details in the cart and payment abroad on the order page
const GiftFields = ({ gift, setGift }) => React.createElement("div", { style: { marginTop: 12, padding: 12, border: "1px solid var(--line)", borderRadius: 10 } },
    React.createElement("label", { style: { display: "flex", gap: 8, fontWeight: 700 } }, React.createElement("input", { type: "checkbox", checked: gift.on, onChange: (e) => setGift(Object.assign({}, gift, { on: e.target.checked })) }), "🎁 Send as a gift to someone in Nigeria"),
    gift.on ? React.createElement("div", { style: { display: "grid", gap: 8, marginTop: 8 } },
        React.createElement("input", { className: "fi", "aria-label": "Recipient's name", placeholder: "Recipient's full name", value: gift.recipient_name, onChange: (e) => setGift(Object.assign({}, gift, { recipient_name: e.target.value })) }),
        React.createElement("input", { className: "fi", "aria-label": "Recipient's phone", placeholder: "Recipient's phone, e.g. 0803 123 4567", value: gift.recipient_phone, onChange: (e) => setGift(Object.assign({}, gift, { recipient_phone: e.target.value })) }),
        React.createElement("textarea", { className: "fi", "aria-label": "Recipient's address", rows: 2, placeholder: "Delivery address in Nigeria", value: gift.recipient_address, onChange: (e) => setGift(Object.assign({}, gift, { recipient_address: e.target.value })) }),
        React.createElement("input", { className: "fi", "aria-label": "Gift message", placeholder: "Message (optional)", value: gift.message, onChange: (e) => setGift(Object.assign({}, gift, { message: e.target.value })) }),
        React.createElement("p", { style: { margin: 0, fontSize: 14, color: "var(--muted)" } }, "We text the recipient a handover code once you pay (one text, no marketing); only add the number of someone who expects this gift. You see the handover photo. On the order page you can pay by card in dollars, pounds, euros or Canadian dollars.")) : null);

const GiftPay = ({ order }) => {
    const [g, setG] = React.useState(null); const [cur, setCur] = React.useState("USD"); const [q, setQ] = React.useState(null); const [msg, setMsg] = React.useState("");
    React.useEffect(() => { getJsonEndpoint("api/gifts.php", { action: "get", ref: order.order_ref }).then(({ data }) => setG(data && data.success ? data : null)).catch(() => {}); }, [order.order_ref]);
    React.useEffect(() => { if (g && g.gift && String(order.payment_status) === "unpaid") getJsonEndpoint("api/gifts.php", { action: "quote", ref: order.order_ref, currency: cur }).then(({ data }) => setQ(data && data.success ? data : null)).catch(() => setQ(null)); }, [g && g.gift, cur]);
    if (!g || !g.gift) return null;
    return React.createElement("div", { className: "card", style: v13box, "aria-label": "Gift" },
        React.createElement("h3", { style: { margin: "0 0 6px", fontSize: 17 } }, "🎁 Gift for " + g.gift.recipient_name),
        g.gift.message ? React.createElement("p", { style: { margin: "0 0 6px" } }, "“" + g.gift.message + "”") : null,
        g.gift.notified_at ? React.createElement("p", { style: { margin: 0 } }, "We texted " + g.gift.recipient_name + " the handover code.") : null,
        String(order.payment_status) === "unpaid" && g.card_abroad ? React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center", marginTop: 6 } },
            React.createElement("select", { "aria-label": "Card currency", value: cur, onChange: (e) => setCur(e.target.value), style: v13inp }, (g.currencies || []).map((c) => React.createElement("option", { key: c }, c))),
            q ? React.createElement("span", null, "Card charge: " + q.currency + " " + q.amount.toFixed(2) + " (₦" + Number(q.rate).toLocaleString() + " per 1 " + q.currency + " on " + q.rate_date + ", plus " + q.margin + "%)") : null,
            React.createElement("button", { className: "btn btn-p btn-sm", disabled: !q, onClick: async () => { const r = await startOrderPayment(order.order_ref, "card_fx", cur); if (r && r.error) setMsg(r.error); } }, "Pay by card in " + cur)) : null,
        msg ? React.createElement("p", { role: "alert", style: { margin: "6px 0 0", fontWeight: 600 } }, msg) : null);
};

// shop: in season now
const InSeason = ({ setSearch }) => {
    const [c, setC] = React.useState([]);
    React.useEffect(() => { getJsonEndpoint("api/harvest.php", { action: "season" }).then(({ data }) => setC((data && data.crops) || [])).catch(() => {}); }, []);
    if (!c.length) return null;
    return React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center", marginBottom: 14, fontSize: 14 }, "aria-label": "In season now" },
        React.createElement("b", null, "🌱 In season now:"),
        c.map((x) => React.createElement("button", { key: x.crop + x.region, className: "btn btn-g btn-sm", title: x.region + " · " + x.source, onClick: () => setSearch(x.keywords[0]) }, x.crop + " (" + x.region + ")")),
        React.createElement("a", { href: c[0].url, target: "_blank", rel: "noopener noreferrer", style: { fontSize: 14, display: "inline-flex", alignItems: "center", minHeight: 28, padding: "2px 6px" }, "aria-label": "Source of the harvest calendar (opens in a new tab)" }, "Source"));
};
