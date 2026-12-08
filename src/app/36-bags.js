// Bag QR codes, the "farm passport" for a batch (v12 Next). Public page /bag/CODE (data from the server page) and the
// seller's dashboard tab: make a code per batch, print QR labels, add updates. app/Services/BagCodeService.php.
const BAG_EVENT = { created: "Batch registered", packed: "Packed", shipped: "Dispatched", note: "Update", withdrawn: "Withdrawn by the seller" };
const fmtDay = (d) => { if (!d) return ""; const t = new Date(String(d).replace(" ", "T")); return isNaN(t) ? d : t.toLocaleDateString("en-GB", { day: "numeric", month: "short", year: "numeric" }); };
const BagPage = ({ setNav }) => {
    const b = window.__iqpData && window.__iqpData.bag;
    if (!b) return React.createElement(NotFoundPage, { setNav });
    return React.createElement("div", { className: "afade", style: { maxWidth: 680, margin: "0 auto" } },
        React.createElement(SH, { title: b.product + (b.batch_label ? " · " + b.batch_label : ""), sub: "Bag code " + b.code }),
        b.status === "withdrawn" ? React.createElement("div", { className: "alert-error", role: "alert" }, "This code was withdrawn by the seller. Ask them before using this produce.") : null,
        React.createElement("div", { className: "card", style: { padding: 22, marginBottom: 16, lineHeight: 1.7 } },
            React.createElement("p", { style: { margin: 0 } }, "Grown at ", React.createElement("b", null, b.farm_location), "."),
            React.createElement("p", { style: { margin: 0 } }, "Sold by ", React.createElement("b", null, b.seller), b.seller_verified ? " ✓ verified seller" : ""),
            React.createElement("p", { style: { margin: 0 } }, "Batch: " + Number(b.quantity).toLocaleString() + " " + b.unit + " in " + b.bags + " bag(s)."),
            b.harvested_on ? React.createElement("p", { style: { margin: 0 } }, "Harvested " + fmtDay(b.harvested_on) + ".") : null,
            b.packed_on ? React.createElement("p", { style: { margin: 0 } }, "Packed " + fmtDay(b.packed_on) + ".") : null,
            b.notes ? React.createElement("p", { style: { margin: "8px 0 0", whiteSpace: "pre-line" } }, b.notes) : null,
            b.slug ? React.createElement("p", { style: { margin: "10px 0 0" } }, React.createElement("a", { href: "/product/" + encodeURIComponent(b.slug) }, "Buy more of this product")) : null),
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h2", { style: { fontSize: 18, marginTop: 0 } }, "History"),
            React.createElement("ol", { style: { margin: 0, paddingLeft: 20, lineHeight: 1.8 } }, (b.events || []).map((e, i) => React.createElement("li", { key: i },
                React.createElement("b", null, BAG_EVENT[e.event] || e.event), " · " + fmtDay(e.created_at) + (e.detail ? ": " + e.detail : "")))),
            React.createElement("p", { style: { fontSize: 13, color: "var(--muted)", marginBottom: 0 } }, "These details are written by the seller. IQP Farms holds your payment in escrow until you confirm delivery.")));
};
const loadQr = () => new Promise((ok, bad) => {
    if (window.qrcode) return ok(window.qrcode);
    const s = document.createElement("script"); s.src = "/assets/vendor/qrcode-generator-1.4.4.js"; s.onload = () => ok(window.qrcode); s.onerror = bad; document.head.appendChild(s);
});
const BagLabels = ({ c, site, onClose }) => {
    const [svg, setSvg] = React.useState("");
    const url = site + "/bag/" + c.code;
    React.useEffect(() => { loadQr().then((qrcode) => { const q = qrcode(0, "M"); q.addData(url); q.make(); setSvg(q.createSvgTag({ cellSize: 3, margin: 2, scalable: true })); }).catch(() => setSvg("")); }, [url]);
    const n = Math.min(c.bags, 200);
    return React.createElement("div", { className: "card", style: { padding: 18, marginTop: 12 } },
        React.createElement("style", null, "@media print { body * { visibility: hidden !important; } .bag-labels, .bag-labels * { visibility: visible !important; } .bag-labels { position: absolute; left: 0; top: 0; width: 100%; } .no-print { display: none !important; } } .bag-label svg { width: 110px; height: 110px; }"),
        React.createElement("div", { className: "no-print", style: { display: "flex", gap: 8, marginBottom: 10, flexWrap: "wrap" } },
            React.createElement("button", { className: "btn btn-p", onClick: () => window.print(), disabled: !svg }, "Print " + n + " label" + (n === 1 ? "" : "s")),
            React.createElement("button", { className: "btn", onClick: onClose }, "Close"),
            c.bags > 200 ? React.createElement("span", { style: { fontSize: 13 } }, "Shows 200 at a time; print again for the rest.") : null),
        !svg ? React.createElement("p", null, "Making the QR code…") :
        React.createElement("div", { className: "bag-labels", style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(220px,1fr))", gap: 8 } },
            Array.from({ length: n }, (_, i) => React.createElement("div", { key: i, className: "bag-label", style: { border: "1px dashed #999", padding: 8, display: "flex", gap: 8, alignItems: "center", breakInside: "avoid" } },
                React.createElement("span", { dangerouslySetInnerHTML: { __html: svg } }),
                React.createElement("div", { style: { fontSize: 12, lineHeight: 1.4 } },
                    React.createElement("b", null, c.product), React.createElement("br"), c.farm_location, React.createElement("br"),
                    "Bag " + (i + 1) + " of " + c.bags, React.createElement("br"), React.createElement("span", { style: { fontFamily: "monospace", fontSize: 13 } }, c.code), React.createElement("br"),
                    "Scan or visit " + site.replace(/^https?:\/\//, "") + "/bag")))));
};
const SellerBags = () => {
    const [d, setD] = React.useState(null); const [prods, setProds] = React.useState([]);
    const [f, setF] = React.useState({ product_id: "", quantity: "", bags: "1", farm_location: "", harvested_on: "", packed_on: "", batch_label: "", notes: "" });
    const [msg, setMsg] = React.useState(""); const [labels, setLabels] = React.useState(null); const [upd, setUpd] = React.useState({});
    const load = async () => {
        const [{ data }, p] = await Promise.all([getJsonEndpoint("api/bags.php", { action: "mine" }), getJsonEndpoint("api/seller_products.php", { action: "mine" })]);
        setD(data && data.success ? data : { codes: [], site: "" }); setProds((p.data && p.data.products) || []);
    };
    React.useEffect(() => { load(); }, []);
    const make = async (e) => {
        e.preventDefault(); const { data } = await postJsonEndpoint("api/bags.php", Object.assign({ action: "create" }, f));
        setMsg((data && data.message) || "Could not make the code."); if (data && data.success) { setF(Object.assign({}, f, { quantity: "", batch_label: "", notes: "" })); load(); }
    };
    const post = async (body) => { const { data } = await postJsonEndpoint("api/bags.php", body); setMsg((data && data.message) || "Could not save."); if (data && data.success) load(); };
    if (!d) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    const inp = { padding: "10px 12px", fontSize: 16, border: "1px solid var(--line)", borderRadius: 8 };
    const field = (k, label, props) => React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14, fontWeight: 600 } }, label,
        React.createElement("input", Object.assign({ value: f[k], onChange: (e) => setF(Object.assign({}, f, { [k]: e.target.value })), style: inp }, props || {})));
    return React.createElement("div", { style: { display: "grid", gap: 16 } },
        React.createElement("form", { className: "card", onSubmit: make, style: { padding: 22, display: "grid", gap: 12, maxWidth: 560 } },
            React.createElement("h3", { style: { margin: 0 } }, "Make a code for a batch"),
            React.createElement("p", { style: { margin: 0, fontSize: 14, color: "var(--muted)" } }, "Print the QR label on each bag. Buyers scan it to see where the produce was grown and your updates."),
            React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14, fontWeight: 600 } }, "Product",
                React.createElement("select", { value: f.product_id, required: true, onChange: (e) => setF(Object.assign({}, f, { product_id: e.target.value })), style: inp },
                    React.createElement("option", { value: "" }, "Choose one of your listings"), prods.map((p) => React.createElement("option", { key: p.id, value: p.id }, p.name)))),
            field("quantity", "Batch quantity (in the listing's unit)", { inputMode: "decimal", required: true }),
            field("bags", "Number of bags", { type: "number", min: 1, max: 2000, required: true }),
            field("farm_location", "Where it was grown (town, state)", { required: true, minLength: 3, placeholder: "Iseyin, Oyo State" }),
            field("harvested_on", "Harvest date", { type: "date" }), field("packed_on", "Packing date", { type: "date" }),
            field("batch_label", "Your batch name (optional)", { maxLength: 80 }), field("notes", "Notes for buyers (optional)", { maxLength: 500 }),
            React.createElement("button", { className: "btn btn-p", type: "submit" }, "Make code"),
            msg ? React.createElement("p", { role: "status", style: { margin: 0, fontWeight: 600 } }, msg) : null),
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h3", { style: { marginTop: 0 } }, "Your bag codes"),
            !d.codes.length ? React.createElement("p", { style: { color: "var(--muted)" } }, "None yet.") :
            d.codes.map((c) => React.createElement("div", { key: c.id, style: { borderTop: "1px solid var(--line)", padding: "12px 0" } },
                React.createElement("div", { style: { display: "flex", gap: 10, flexWrap: "wrap", alignItems: "baseline" } },
                    React.createElement("b", { style: { fontFamily: "monospace", fontSize: 16 } }, c.code), React.createElement("span", null, c.product + (c.batch_label ? " · " + c.batch_label : "")),
                    React.createElement("span", { style: { color: "var(--muted)", fontSize: 14 } }, c.bags + " bag(s) · scanned " + c.scans + " time(s)" + (c.status === "withdrawn" ? " · withdrawn" : ""))),
                c.status === "active" ? React.createElement("div", { style: { display: "flex", gap: 6, flexWrap: "wrap", marginTop: 8 } },
                    React.createElement("button", { className: "btn btn-p", onClick: () => setLabels(labels === c.id ? null : c.id) }, "Labels"),
                    React.createElement("a", { className: "btn", href: "/bag/" + c.code, target: "_blank", rel: "noopener" }, "View page"),
                    React.createElement("select", { "aria-label": "Kind of update", value: (upd[c.id] || {}).event || "shipped", onChange: (e) => setUpd(Object.assign({}, upd, { [c.id]: Object.assign({}, upd[c.id], { event: e.target.value }) })), style: { padding: 8, borderRadius: 8 } },
                        Object.entries({ packed: "Packed", shipped: "Dispatched", note: "Other update" }).map(([k, l]) => React.createElement("option", { key: k, value: k }, l))),
                    React.createElement("input", { "aria-label": "What happened", placeholder: "What happened (waybill, truck…)", value: (upd[c.id] || {}).detail || "", onChange: (e) => setUpd(Object.assign({}, upd, { [c.id]: Object.assign({}, upd[c.id], { detail: e.target.value }) })), style: { padding: 8, borderRadius: 8, border: "1px solid var(--line)", minWidth: 200 } }),
                    React.createElement("button", { className: "btn", onClick: () => post({ action: "event", id: c.id, event: (upd[c.id] || {}).event || "shipped", detail: (upd[c.id] || {}).detail || "" }) }, "Add update"),
                    React.createElement("button", { className: "btn", onClick: () => { if (window.confirm("Withdraw code " + c.code + "? Scans will say it was withdrawn.")) post({ action: "withdraw", id: c.id }); } }, "Withdraw")) : null,
                labels === c.id ? React.createElement(BagLabels, { c, site: d.site || window.location.origin, onClose: () => setLabels(null) }) : null))));
};

// v12: market days in Farm World, for sellers: join with an offer, or leave (app/Services/MarketDayService.php).
const SellerMarketDays = () => {
    const [days, setDays] = React.useState(null); const [offer, setOffer] = React.useState({}); const [msg, setMsg] = React.useState("");
    const load = async () => { const { data } = await getJsonEndpoint("api/market_days.php", { action: "mine" }); setDays((data && data.days) || []); };
    React.useEffect(() => { load(); }, []);
    const act = async (body) => { const { data } = await postJsonEndpoint("api/market_days.php", body); setMsg((data && data.message) || "Could not save."); if (data && data.success) load(); };
    if (!days) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    return React.createElement("div", { className: "card", style: { padding: 22 } },
        React.createElement("h3", { style: { marginTop: 0 } }, "Market days in Farm World"),
        React.createElement("p", { style: { fontSize: 14, color: "var(--muted)" } }, "Visitors to that city in Farm World see the market day, the sellers taking part and their offers. If you have a stall in that market, they can walk to it."),
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600 } }, msg) : null,
        !days.length ? React.createElement("p", { style: { color: "var(--muted)" } }, "No market days scheduled right now.") :
        days.map((d) => React.createElement("div", { key: d.id, style: { borderTop: "1px solid var(--line)", padding: "12px 0" } },
            React.createElement("b", null, d.title), React.createElement("div", { style: { fontSize: 14 } }, d.city + " · " + d.market + " · " + fmtDay(d.starts_at) + " to " + fmtDay(d.ends_at)),
            d.description ? React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, d.description) : null,
            !+d.has_stall ? React.createElement("div", { style: { fontSize: 13, color: "var(--muted)" } }, "You have no stall in this market, so visitors see your offer but cannot walk to you.") : null,
            React.createElement("div", { style: { display: "flex", gap: 6, flexWrap: "wrap", marginTop: 8 } },
                React.createElement("input", { "aria-label": "Your offer", maxLength: 160, placeholder: "Your offer (e.g. 5% off 50kg bags)", value: offer[d.id] != null ? offer[d.id] : (d.offer || ""), onChange: (e) => setOffer(Object.assign({}, offer, { [d.id]: e.target.value })), style: { padding: 8, borderRadius: 8, border: "1px solid var(--line)", minWidth: 220 } }),
                React.createElement("button", { className: "btn btn-p", onClick: () => act({ action: "join", id: d.id, offer: offer[d.id] != null ? offer[d.id] : (d.offer || "") }) }, +d.joined ? "Update offer" : "Join"),
                +d.joined ? React.createElement("button", { className: "btn", onClick: () => act({ action: "leave", id: d.id }) }, "Leave") : null))));
};

// v12: group buying. Product page box (pledge / change / withdraw) and the seller's tab (start, close early).
const GroupBuyBox = ({ p, setNav }) => {
    const [g, setG] = React.useState(null); const [qty, setQty] = React.useState(""); const [msg, setMsg] = React.useState("");
    const load = async () => { const { data } = await getJsonEndpoint("api/group_buys.php", { action: "product", product_id: p.id }); setG((data && data.group) || null); };
    React.useEffect(() => { load(); }, [p.id]);
    if (!g) return null;
    const pct = Math.min(100, Math.round(g.pledged / g.target * 100));
    const act = async (body) => { const { res, data } = await postJsonEndpoint("api/group_buys.php", body); if (res.status === 401) { setNav("login"); return; } setMsg((data && data.message) || "Could not save."); if (data && data.success) { setQty(""); load(); } };
    return React.createElement("section", { className: "card", style: { padding: 18, margin: "0 0 16px", border: "2px solid var(--green)" }, "aria-label": "Group buy" },
        React.createElement("h2", { style: { fontSize: 18, margin: "0 0 4px" } }, "👥 Group buy: ₦" + Number(g.group_price).toLocaleString() + " per " + (p.unit || "unit")),
        React.createElement("p", { style: { margin: "0 0 8px", fontSize: 14 } }, "Instead of ₦" + Number(p.price).toLocaleString() + " if buyers together pledge " + g.target.toLocaleString() + " " + (p.unit || "") + " by " + fmtDay(g.deadline) + ". Nobody pays unless the target is reached."),
        React.createElement("div", { role: "progressbar", "aria-valuenow": pct, "aria-valuemin": 0, "aria-valuemax": 100, "aria-label": "Pledged so far", style: { height: 10, background: "var(--field)", borderRadius: 6, overflow: "hidden" } },
            React.createElement("div", { style: { width: pct + "%", height: "100%", background: "var(--green)" } })),
        React.createElement("p", { style: { fontSize: 14, margin: "6px 0 10px" } }, g.pledged.toLocaleString() + " of " + g.target.toLocaleString() + " pledged by " + g.buyers + " buyer(s)" + (g.my_pledge ? " · your pledge: " + g.my_pledge.toLocaleString() : "")),
        g.is_seller ? React.createElement("p", { style: { fontSize: 14, margin: 0 } }, "This is your group buy. Manage it in Dashboard → Group buys.") :
        React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", alignItems: "flex-end" } },
            React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14 } }, "Quantity (at least " + g.min_pledge + ")",
                React.createElement("input", { className: "fi", type: "number", min: g.min_pledge, step: 1, value: qty, onChange: (e) => setQty(e.target.value), style: { width: 130 } })),
            React.createElement("button", { className: "btn btn-p", onClick: () => act({ action: "pledge", id: g.id, qty: qty }) }, g.my_pledge ? "Change pledge" : "Pledge"),
            g.my_pledge ? React.createElement("button", { className: "btn", onClick: () => act({ action: "withdraw", id: g.id }) }, "Withdraw") : null),
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: "8px 0 0" } }, msg) : null);
};
const SellerGroupBuys = () => {
    const [list, setList] = React.useState(null); const [prods, setProds] = React.useState([]); const [msg, setMsg] = React.useState("");
    const [f, setF] = React.useState({ product_id: "", group_price: "", target: "", min_pledge: "10", deadline: "" });
    const load = async () => {
        const [{ data }, pr] = await Promise.all([getJsonEndpoint("api/group_buys.php", { action: "mine" }), getJsonEndpoint("api/seller_products.php", { action: "mine" })]);
        setList((data && data.groups) || []); setProds(((pr.data && pr.data.products) || []).filter((x) => x.status === "active"));
    };
    React.useEffect(() => { load(); }, []);
    const act = async (body) => { const { data } = await postJsonEndpoint("api/group_buys.php", body); setMsg((data && data.message) || "Could not save."); if (data && data.success) load(); };
    if (!list) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    const inp = { padding: "10px 12px", fontSize: 16, border: "1px solid var(--line)", borderRadius: 8 };
    const field = (k, label, props) => React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14, fontWeight: 600 } }, label,
        React.createElement("input", Object.assign({ value: f[k], onChange: (e) => setF(Object.assign({}, f, { [k]: e.target.value })), style: inp, required: true }, props || {})));
    const st = { open: "Open", closing: "Closing", succeeded: "Succeeded", failed: "Target missed", cancelled: "Cancelled" };
    return React.createElement("div", { style: { display: "grid", gap: 16 } },
        React.createElement("form", { className: "card", style: { padding: 22, display: "grid", gap: 12, maxWidth: 520 }, onSubmit: (e) => { e.preventDefault(); const d = new Date(f.deadline); act(Object.assign({ action: "create" }, f, { deadline: isNaN(d) ? f.deadline : d.toISOString() })); } },
            React.createElement("h3", { style: { margin: 0 } }, "Start a group buy"),
            React.createElement("p", { style: { margin: 0, fontSize: 14, color: "var(--muted)" } }, "Offer a lower price if buyers together pledge enough by a deadline. If they do, each gets an order to pay through escrow; if not, nobody is charged."),
            React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14, fontWeight: 600 } }, "Product",
                React.createElement("select", { value: f.product_id, required: true, onChange: (e) => setF(Object.assign({}, f, { product_id: e.target.value })), style: inp },
                    React.createElement("option", { value: "" }, "Choose a live listing"), prods.map((p) => React.createElement("option", { key: p.id, value: p.id }, p.name + " (₦" + Number(p.price).toLocaleString() + ")")))),
            field("group_price", "Group price (₦ per unit)", { inputMode: "decimal" }), field("target", "Target quantity", { type: "number", min: 2 }),
            field("min_pledge", "Smallest pledge", { type: "number", min: 1 }), field("deadline", "Deadline", { type: "datetime-local" }),
            React.createElement("button", { className: "btn btn-p", type: "submit" }, "Open group buy")),
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: 0 } }, msg) : null,
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h3", { style: { marginTop: 0 } }, "Your group buys"),
            !list.length ? React.createElement("p", { style: { color: "var(--muted)" } }, "None yet.") :
            list.map((g) => React.createElement("div", { key: g.id, style: { borderTop: "1px solid var(--line)", padding: "10px 0", display: "flex", gap: 10, flexWrap: "wrap", alignItems: "center" } },
                React.createElement("b", null, g.product), React.createElement("span", null, "₦" + Number(g.group_price).toLocaleString() + " (normally ₦" + Number(g.normal_price).toLocaleString() + ")"),
                React.createElement("span", null, Number(g.pledged).toLocaleString() + " / " + Number(g.target_qty).toLocaleString() + " pledged · " + g.buyers + " buyer(s) · ends " + fmtDay(g.deadline)),
                React.createElement("span", { style: { fontWeight: 600 } }, st[g.status] || g.status),
                g.status === "open" && Number(g.pledged) >= Number(g.target_qty) ? React.createElement("button", { className: "btn btn-p", onClick: () => act({ action: "close", id: g.id }) }, "Close now and send orders") : null))));
};
