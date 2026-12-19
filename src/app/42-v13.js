// ── v13 Phase A screens: handover code, quality grades, baskets, agents, seller tools ─────────────
const v13box = { padding: 18, marginBottom: 16 };
const v13inp = { padding: "10px 12px", fontSize: 16, border: "1px solid var(--line)", borderRadius: 8 };
const v13lab = (label, el) => React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14, fontWeight: 600 } }, label, el);
const v13post = async (url, body, files) => {
    if (!files) return (await postJsonEndpoint(url, body)).data || {};
    const fd = new FormData(); Object.keys(body).forEach((k) => fd.append(k, body[k]));
    Object.keys(files).forEach((k) => [].concat(files[k] || []).forEach((f) => f && fd.append(k, f)));
    const tok = getCsrfToken(); if (tok) fd.append("csrf_token", tok);
    const r = await fetch(url, { method: "POST", body: fd, credentials: "same-origin" }); try { return await r.json(); } catch (_) { return { success: false, message: "Something went wrong." }; }
};
const v13money = (n) => "₦" + Number(n || 0).toLocaleString();

// A1: buyer sees the code; a seller who has dispatched records the handover
const HandoverBox = ({ order, onDone }) => {
    const [d, setD] = React.useState(null); const [code, setCode] = React.useState(""); const [photo, setPhoto] = React.useState(null);
    const [geo, setGeo] = React.useState(null); const [msg, setMsg] = React.useState(""); const [busy, setBusy] = React.useState(false);
    const load = () => getJsonEndpoint("api/handover.php", { ref: order.order_ref }).then(({ data }) => setD(data && data.success ? data : null)).catch(() => {});
    React.useEffect(() => { load(); }, [order.order_ref, order.status]);
    if (!d || String(order.payment_status) !== "paid") return null;
    const list = (d.handovers || []).map((h, k) => React.createElement("li", { key: k, style: { margin: "6px 0" } },
        (h.method === "code" ? "Handed over with your code" : "Seller's photo of the handover (not confirmed by code)") + " · " + h.seller + " · " + h.confirmed_at,
        h.photo ? React.createElement("a", { href: "/" + h.photo, target: "_blank", rel: "noopener", style: { marginLeft: 8 } }, "Photo") : null,
        h.lat ? React.createElement("a", { href: "https://www.openstreetmap.org/?mlat=" + h.lat + "&mlon=" + h.lng + "#map=16/" + h.lat + "/" + h.lng, target: "_blank", rel: "noopener noreferrer", style: { marginLeft: 8 } }, "Map") : null));
    if (d.role === "buyer") return React.createElement("div", { className: "card", style: v13box, "aria-label": "Handover code" },
        React.createElement("h3", { style: { margin: "0 0 6px", fontSize: 17 } }, "🔐 " + tr("Handover code")),
        d.code ? React.createElement("p", { style: { margin: "0 0 6px" } }, "Give this code to the seller or rider only when you have the goods in your hands: ",
            React.createElement("b", { "data-handover-code": "1", style: { fontSize: 22, letterSpacing: 3 } }, d.code)) : null,
        React.createElement("p", { style: { margin: 0, fontSize: 14, color: "var(--muted)" } }, "Giving the code records delivery. You then have 48 hours to report a problem before the seller is paid. Never share it on the phone before delivery."),
        list.length ? React.createElement("ul", { style: { margin: "8px 0 0", paddingLeft: 18, fontSize: 14 } }, list) : null);
    const mine = (d.handovers || []).length > 0;
    const send = async () => {
        setBusy(true); setMsg("");
        const body = { action: "confirm", ref: order.order_ref, code };
        if (geo) Object.assign(body, { lat: geo.lat, lng: geo.lng, accuracy: geo.acc });
        const r = await v13post("api/handover.php", body, photo ? { photo } : null); setBusy(false);
        setMsg(r.message || "Could not save."); if (r.success) { load(); onDone && onDone(); }
    };
    return React.createElement("div", { className: "card", style: v13box, "aria-label": "Record the handover" },
        React.createElement("h3", { style: { margin: "0 0 6px", fontSize: 17 } }, "🤝 Record the handover"),
        list.length ? React.createElement("ul", { style: { margin: "0 0 8px", paddingLeft: 18, fontSize: 14 } }, list) : null,
        mine ? null : React.createElement("div", { style: { display: "grid", gap: 10, maxWidth: 480 } },
            React.createElement("p", { style: { margin: 0, fontSize: 14 } }, "At delivery, ask the buyer for their 6-digit code. If they are not there, add a photo instead; they will be asked to confirm."),
            v13lab("Buyer's code", React.createElement("input", { value: code, inputMode: "numeric", maxLength: 6, onChange: (e) => setCode(e.target.value.replace(/\D/g, "")), style: v13inp })),
            v13lab("Photo of the handover", React.createElement("input", { type: "file", accept: "image/*", capture: "environment", onChange: (e) => setPhoto(e.target.files[0] || null) })),
            React.createElement("button", { type: "button", className: "btn btn-g btn-sm", onClick: () => navigator.geolocation && navigator.geolocation.getCurrentPosition((p) => setGeo({ lat: p.coords.latitude.toFixed(6), lng: p.coords.longitude.toFixed(6), acc: Math.round(p.coords.accuracy) }), () => setMsg("Location was not shared; that is fine.")) },
                geo ? "📍 Location added (±" + geo.acc + " m)" : "📍 Add my location"),
            React.createElement("button", { className: "btn btn-p", disabled: busy || (!code && !photo), onClick: send }, busy ? "Saving…" : "Record handover")),
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: "8px 0 0" } }, msg) : null);
};

// A2: grades per line; seller grades with photos, buyer may dispute once
const QualityBox = ({ order, user }) => {
    const [d, setD] = React.useState(null); const [msg, setMsg] = React.useState(""); const [f, setF] = React.useState({});
    const load = () => getJsonEndpoint("api/quality.php", { action: "order", ref: order.order_ref }).then(({ data }) => setD(data && data.success ? data : null)).catch(() => {});
    React.useEffect(() => { load(); }, [order.order_ref]);
    if (!d || String(order.payment_status) !== "paid") return null;
    const isBuyer = order.viewer_is_buyer === true; const open = ["processing", "shipped"].includes(String(order.status));
    const mineItems = d.items.filter((it) => Number(it.seller_id) === Number(user.id));
    const graded = d.items.filter((it) => d.grades[it.id]);
    if (!graded.length && !(mineItems.length && open)) return null;
    return React.createElement("div", { className: "card", style: v13box, "aria-label": "Quality grades" },
        React.createElement("h3", { style: { margin: "0 0 6px", fontSize: 17 } }, "🏷️ Quality grade"),
        d.items.map((it) => { const g = d.grades[it.id]; const st = f[it.id] || { grade: "A", photos: [], reason: "" };
            const set = (o) => setF(Object.assign({}, f, { [it.id]: Object.assign({}, st, o) }));
            return React.createElement("div", { key: it.id, style: { borderTop: "1px solid var(--line)", padding: "8px 0" } },
                React.createElement("b", null, it.product_name), " · " + it.qty + " " + it.unit + " · ",
                g ? React.createElement("span", { "data-grade": g.grade }, "Grade " + g.grade + (g.role === "inspector" ? " (inspector)" : " (seller)") + (g.disputed ? " · disputed" : "")) : React.createElement("span", { style: { color: "var(--muted)" } }, "not graded"),
                // v15.6: the seller's photos on their own row as big thumbnails, well away from the dispute control
                g && g.photos && g.photos.length ? React.createElement("div", { "data-grade-photos": "1", style: { display: "flex", gap: 10, flexWrap: "wrap", marginTop: 8 } },
                    g.photos.map((p, k) => React.createElement("a", { key: k, href: "/" + p, target: "_blank", rel: "noopener", "aria-label": "Open grading photo " + (k + 1) + " of " + it.product_name,
                        style: { display: "block", width: 88, height: 88, borderRadius: 10, overflow: "hidden", border: "1px solid var(--line)" } },
                        React.createElement("img", { src: "/" + p, alt: "Grading photo " + (k + 1), loading: "lazy", style: { width: "100%", height: "100%", objectFit: "cover" } })))) : null,
                Number(it.seller_id) === Number(user.id) && open ? React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", marginTop: 6, alignItems: "center" } },
                    React.createElement("select", { "aria-label": "Grade for " + it.product_name, value: st.grade, onChange: (e) => set({ grade: e.target.value }), style: v13inp }, ["A", "B", "C"].map((x) => React.createElement("option", { key: x }, x))),
                    React.createElement("input", { type: "file", accept: "image/*", multiple: true, "aria-label": "Photos", onChange: (e) => set({ photos: Array.from(e.target.files).slice(0, 4) }) }),
                    React.createElement("button", { className: "btn btn-g btn-sm", onClick: async () => { const r = await v13post("api/quality.php", { action: "grade", order_item_id: it.id, grade: st.grade }, { "photos[]": st.photos }); setMsg(r.message || "Could not save."); if (r.success) load(); } }, "Save grade")) : null,
                // v15.6: disputing is a separate, deliberate step: a small link first, then the reason and a confirm
                isBuyer && g && !g.disputed ? (!st.open
                    ? React.createElement("div", { style: { textAlign: "right", marginTop: 14 } },
                        React.createElement("button", { type: "button", "data-act": "open-dispute", onClick: () => set({ open: true }),
                            style: { background: "none", border: 0, color: "var(--muted)", textDecoration: "underline", font: "inherit", fontSize: 14, cursor: "pointer", padding: "8px 0", minHeight: 44 } }, "Disagree with this grade?"))
                    : React.createElement("div", { style: { marginTop: 12, padding: 12, borderRadius: 10, background: "var(--field)" } },
                        React.createElement("label", { htmlFor: "gd-" + it.id, style: { display: "block", fontWeight: 600, marginBottom: 6 } }, "What is wrong with the grade? IQP staff will check it with the seller (once per item)."),
                        React.createElement("input", { id: "gd-" + it.id, placeholder: "e.g. The peppers are soft, not grade A", value: st.reason, onChange: (e) => set({ reason: e.target.value }), style: Object.assign({}, v13inp, { width: "100%", boxSizing: "border-box" }) }),
                        React.createElement("div", { style: { display: "flex", gap: 8, marginTop: 8, flexWrap: "wrap" } },
                            React.createElement("button", { className: "btn btn-danger btn-sm", "data-act": "send-dispute", onClick: async () => {
                                if ((st.reason || "").trim().length < 5) { setMsg("Say what is wrong with the grade first."); return; }
                                if (!window.confirm("Send this grade dispute? You can dispute each item only once.")) return;
                                const r = await v13post("api/quality.php", { action: "dispute", order_item_id: it.id, reason: st.reason }); setMsg(r.message || "Could not send."); if (r.success) load(); } }, "Send dispute"),
                            React.createElement("button", { className: "btn btn-g btn-sm", onClick: () => set({ open: false }) }, "Cancel")))) : null); }),
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: "8px 0 0" } }, msg) : null);
};

// A3: save a past order as a basket
const SaveBasket = ({ order }) => {
    const [name, setName] = React.useState(""); const [msg, setMsg] = React.useState("");
    if (order.viewer_is_buyer !== true) return null;
    return React.createElement("div", { className: "card", style: Object.assign({}, v13box, { display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" }), "aria-label": "Save as basket" },
        React.createElement("span", { style: { fontWeight: 700 } }, "🧺 Buy this again?"),
        React.createElement("input", { "aria-label": "Basket name", placeholder: "Basket name, e.g. Weekly kitchen", value: name, onChange: (e) => setName(e.target.value), style: v13inp }),
        React.createElement("button", { className: "btn btn-g btn-sm", onClick: async () => { const r = await v13post("api/baskets.php", { action: "from_order", ref: order.order_ref, name }); setMsg(r.message || "Could not save."); } }, "Save as basket"),
        msg ? React.createElement("span", { role: "status", style: { fontWeight: 600 } }, msg) : null);
};

const BasketsTab = () => {
    const [d, setD] = React.useState(null); const [spend, setSpend] = React.useState([]); const [msg, setMsg] = React.useState("");
    const load = async () => { const a = await getJsonEndpoint("api/baskets.php", { action: "mine" }); setD((a.data && a.data.baskets) || []); const b = await getJsonEndpoint("api/baskets.php", { action: "spend", months: 6 }); setSpend((b.data && b.data.spend) || []); };
    React.useEffect(() => { load(); }, []);
    const act = async (body) => { const r = await v13post("api/baskets.php", body); setMsg(r.message || "Could not save."); if (r.success) load(); };
    if (!d) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    return React.createElement("div", { style: { display: "grid", gap: 16 } },
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: 0 } }, msg) : null,
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h3", { style: { marginTop: 0 } }, "🧺 " + tr("Baskets")),
            React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", marginTop: 0 } }, "Save an order as a basket from its order page. A repeat basket goes into your cart on its day and we tell you; nothing is ordered or charged until you pay."),
            !d.length ? React.createElement("p", null, "No baskets yet.") : d.map((b) => React.createElement("div", { key: b.id, "data-basket": b.id, style: { borderTop: "1px solid var(--line)", padding: "10px 0" } },
                React.createElement("b", null, b.name), " · " + b.items.length + " product(s)" + (b.next_run_at ? " · next " + fmtWhen(b.next_run_at) : ""),
                React.createElement("div", { style: { fontSize: 14, color: "var(--muted)", margin: "4px 0" } }, b.items.map((i) => i.qty + " " + i.unit + " " + i.name).join(", ")),
                React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap" } },
                    React.createElement("button", { className: "btn btn-p btn-sm", onClick: () => act({ action: "to_cart", id: b.id }) }, "Put in cart"),
                    React.createElement("select", { "aria-label": "Repeat", value: b.schedule, onChange: (e) => act({ action: "schedule", id: b.id, schedule: e.target.value }), style: v13inp },
                        [["none", "Do not repeat"], ["weekly", "Every week"], ["biweekly", "Every 2 weeks"]].map(([v, l]) => React.createElement("option", { key: v, value: v }, l))),
                    React.createElement("button", { className: "btn btn-sm", onClick: () => act({ action: "delete", id: b.id }) }, "Delete"))))),
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h3", { style: { marginTop: 0 } }, "Spend, last 6 months"),
            !spend.length ? React.createElement("p", null, "No paid orders yet.") : React.createElement("table", { className: "tbl", style: { width: "100%", fontSize: 14 } },
                React.createElement("thead", null, React.createElement("tr", null, ["Month", "Category", "Orders", "Spend"].map((h) => React.createElement("th", { key: h, style: { textAlign: "left" } }, h)))),
                React.createElement("tbody", null, spend.map((r, k) => React.createElement("tr", { key: k }, React.createElement("td", null, r.month), React.createElement("td", null, r.category), React.createElement("td", null, r.orders), React.createElement("td", null, v13money(r.total)))))),
            React.createElement("a", { href: "/api/baskets.php?action=spend&months=12&format=csv", style: { display: "inline-block", marginTop: 10 } }, "Download 12 months as CSV")));
};

// A4: agent console
const AgentTab = () => {
    const [d, setD] = React.useState(null); const [msg, setMsg] = React.useState(""); const [area, setArea] = React.useState("");
    const [fm, setFm] = React.useState({ name: "", phone: "", village: "", lga: "", state: "", consent: false });
    const [sel, setSel] = React.useState(null); const [orders, setOrders] = React.useState([]); const [code, setCode] = React.useState("");
    const [pf, setPf] = React.useState({ name: "", category_id: "", price: "", unit: "kg", moq: "1", stock: "", origin: "", description: "" }); const [img, setImg] = React.useState(null);
    const [bk, setBk] = React.useState({ bank_code: "", account_number: "", account_name: "" }); const [wb, setWb] = React.useState({});
    const load = async () => { const { data } = await getJsonEndpoint("api/agents.php", { action: "me" }); setD(data && data.success ? data : null); };
    React.useEffect(() => { load(); }, []);
    React.useEffect(() => { if (sel) getJsonEndpoint("api/agents.php", { action: "orders", farmer_id: sel.id }).then(({ data }) => setOrders((data && data.orders) || [])); }, [sel && sel.id]);
    const act = async (body, files) => { const r = await v13post("api/agents.php", body, files); setMsg(r.message || "Could not save."); if (r.success) load(); return r; };
    if (!d) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    const set = (o, s) => (k) => (e) => s(Object.assign({}, o, { [k]: e.target.type === "checkbox" ? e.target.checked : e.target.value }));
    const note = msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: 0 } }, msg) : null;
    if (!d.agent) return React.createElement("div", { className: "card", style: { padding: 22, display: "grid", gap: 10, maxWidth: 520 }, "aria-label": "Become an agent" }, note,
        React.createElement("h3", { style: { margin: 0 } }, "🧑🏾‍🌾 Become an IQP agent"),
        React.createElement("p", { style: { margin: 0, fontSize: 14 } }, "Agents list produce and handle orders for farmers who have no smartphone. The farmer is always paid to their own bank account. Staff check each application and agree your commission with you."),
        v13lab("Where you work (LGA and state)", React.createElement("input", { value: area, onChange: (e) => setArea(e.target.value), style: v13inp })),
        React.createElement("button", { className: "btn btn-p", onClick: () => act({ action: "apply", area }) }, "Apply"));
    if (d.agent.status !== "approved") return React.createElement("div", { className: "card", style: { padding: 22 } }, note, "Your agent application (" + d.agent.area + ") is " + d.agent.status + ". Staff will contact you.");
    const sf = set(fm, setFm), sp = set(pf, setPf), sb = set(bk, setBk);
    return React.createElement("div", { style: { display: "grid", gap: 16 } }, note,
        React.createElement("div", { className: "card", style: { padding: 18 } }, "Escrow released to your farmers: " + v13money(d.commission.released) + " · your commission at " + d.commission.pct + "%: " + v13money(d.commission.commission) + " (paid by IQP staff)."),
        React.createElement("form", { className: "card", style: { padding: 22, display: "grid", gap: 10, maxWidth: 560 }, "aria-label": "Register a farmer", onSubmit: (e) => { e.preventDefault(); act(Object.assign({ action: "register_farmer" }, fm, { consent: fm.consent ? "1" : "" })).then((r) => r.success && setFm({ name: "", phone: "", village: "", lga: "", state: "", consent: false })); } },
            React.createElement("h3", { style: { margin: 0 } }, "Register a farmer"),
            v13lab("Full name", React.createElement("input", { value: fm.name, onChange: sf("name"), required: true, style: v13inp })),
            v13lab("Phone", React.createElement("input", { value: fm.phone, onChange: sf("phone"), required: true, inputMode: "tel", style: v13inp })),
            v13lab("Village", React.createElement("input", { value: fm.village, onChange: sf("village"), required: true, style: v13inp })),
            v13lab("LGA", React.createElement("input", { value: fm.lga, onChange: sf("lga"), required: true, style: v13inp })),
            v13lab("State", React.createElement("input", { value: fm.state, onChange: sf("state"), required: true, style: v13inp })),
            React.createElement("label", { style: { display: "flex", gap: 8, fontSize: 14 } }, React.createElement("input", { type: "checkbox", checked: fm.consent, onChange: sf("consent") }), "I read this to the farmer and they agreed: " + d.consent),
            React.createElement("button", { className: "btn btn-p", type: "submit" }, "Register farmer")),
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h3", { style: { marginTop: 0 } }, "Your farmers"),
            !d.farmers.length ? React.createElement("p", null, "None yet.") : d.farmers.map((f) => React.createElement("div", { key: f.id, style: { borderTop: "1px solid var(--line)", padding: "8px 0", display: "flex", gap: 10, flexWrap: "wrap", alignItems: "center" } },
                React.createElement("b", null, f.name), React.createElement("span", null, f.village + ", " + f.lga + " · " + f.phone + (f.phone_verified_at ? " ✓" : " (phone not confirmed)")),
                React.createElement("span", null, f.products + " listing(s) · " + f.open_orders + " to send"),
                React.createElement("button", { className: "btn btn-g btn-sm", onClick: () => setSel(f) }, sel && sel.id === f.id ? "Selected" : "Work for this farmer")))),
        sel ? React.createElement("div", { className: "card", style: { padding: 22, display: "grid", gap: 14 }, "aria-label": "Farmer " + sel.name },
            React.createElement("h3", { style: { margin: 0 } }, "Working for " + sel.name),
            !sel.phone_verified_at ? React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap" } },
                React.createElement("input", { "aria-label": "Code texted to the farmer", placeholder: "Code texted to the farmer", value: code, onChange: (e) => setCode(e.target.value), style: v13inp }),
                React.createElement("button", { className: "btn btn-g btn-sm", onClick: () => act({ action: "confirm_phone", farmer_id: sel.id, code }) }, "Confirm phone"),
                React.createElement("button", { className: "btn btn-sm", onClick: () => act({ action: "resend_code", farmer_id: sel.id }) }, "Send new code")) : null,
            React.createElement("form", { style: { display: "grid", gap: 8, maxWidth: 520 }, "aria-label": "List produce for the farmer", onSubmit: (e) => { e.preventDefault(); act(Object.assign({ action: "list_product", farmer_id: sel.id }, pf), { image: img }); } },
                React.createElement("b", null, "List produce"),
                v13lab("Product name", React.createElement("input", { value: pf.name, onChange: sp("name"), required: true, style: v13inp })),
                v13lab("Category", React.createElement("select", { value: pf.category_id, onChange: sp("category_id"), required: true, style: v13inp }, React.createElement("option", { value: "" }, "Choose"), (d.categories || []).map((c) => React.createElement("option", { key: c.id, value: c.id }, c.name)))),
                v13lab("Price per unit (₦)", React.createElement("input", { value: pf.price, onChange: sp("price"), required: true, inputMode: "decimal", style: v13inp })),
                v13lab("Unit", React.createElement("input", { value: pf.unit, onChange: sp("unit"), required: true, style: v13inp })),
                v13lab("Stock", React.createElement("input", { value: pf.stock, onChange: sp("stock"), required: true, inputMode: "numeric", style: v13inp })),
                v13lab("Where it comes from", React.createElement("input", { value: pf.origin, onChange: sp("origin"), required: true, style: v13inp })),
                v13lab("Photo", React.createElement("input", { type: "file", accept: "image/*", capture: "environment", onChange: (e) => setImg(e.target.files[0] || null) })),
                React.createElement("button", { className: "btn btn-p", type: "submit" }, "List for " + sel.name)),
            React.createElement("div", null, React.createElement("b", null, "Orders to send"),
                !orders.length ? React.createElement("p", null, "None.") : orders.map((o) => React.createElement("div", { key: o.order_ref, style: { borderTop: "1px solid var(--line)", padding: "6px 0", display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" } },
                    React.createElement("span", null, o.order_ref + " · " + o.items + " · " + v13money(o.total) + " · " + o.status),
                    o.status === "processing" ? React.createElement(React.Fragment, null,
                        React.createElement("input", { "aria-label": "Waybill", placeholder: "Waybill number", value: wb[o.order_ref] || "", onChange: (e) => setWb(Object.assign({}, wb, { [o.order_ref]: e.target.value })), style: v13inp }),
                        React.createElement("button", { className: "btn btn-g btn-sm", onClick: () => act({ action: "dispatch", farmer_id: sel.id, ref: o.order_ref, waybill: wb[o.order_ref] || "" }) }, "Mark dispatched")) : null))),
            React.createElement("div", { style: { display: "grid", gap: 8, maxWidth: 520 } }, React.createElement("b", null, "Farmer's bank account (must be in the farmer's name)"),
                v13lab("Bank", React.createElement("select", { value: bk.bank_code, onChange: sb("bank_code"), style: v13inp }, React.createElement("option", { value: "" }, "Choose"), Object.keys(d.banks || {}).map((k) => React.createElement("option", { key: k, value: k }, d.banks[k])))),
                v13lab("Account number", React.createElement("input", { value: bk.account_number, onChange: sb("account_number"), inputMode: "numeric", style: v13inp })),
                v13lab("Name on the account", React.createElement("input", { value: bk.account_name, onChange: sb("account_name"), style: v13inp })),
                React.createElement("button", { className: "btn btn-g", onClick: () => act(Object.assign({ action: "bank", farmer_id: sel.id }, bk)) }, "Save bank account"))) : null);
};

// A6: seller tools
const SellerTools = () => {
    const [d, setD] = React.useState(null); const [prods, setProds] = React.useState([]); const [lv, setLv] = React.useState({}); const [hints, setHints] = React.useState({}); const [msg, setMsg] = React.useState("");
    const load = async () => { const a = await getJsonEndpoint("api/seller_tools.php", { action: "stats" }); setD(a.data || null); const b = await getJsonEndpoint("api/seller_products.php", { action: "mine" }); setProds((b.data && b.data.products) || []); };
    React.useEffect(() => { load(); }, []);
    if (!d) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    const s = d.stats || {};
    return React.createElement("div", { style: { display: "grid", gap: 16 } },
        React.createElement("div", { className: "card", style: { padding: 22 } }, React.createElement("h3", { style: { marginTop: 0 } }, "Last 14 days"),
            React.createElement("p", { style: { margin: 0 } }, s.paid_orders + " paid order(s) · " + v13money(s.naira) + " sold · " + s.views + " product view(s) and cart adds in Farm World")),
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: 0 } }, msg) : null,
        React.createElement("div", { className: "card", style: { padding: 22 } }, React.createElement("h3", { style: { marginTop: 0 } }, "Low-stock alerts and market prices"),
            prods.map((p) => React.createElement("div", { key: p.id, style: { borderTop: "1px solid var(--line)", padding: "8px 0", display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" } },
                React.createElement("b", null, p.name), React.createElement("span", null, p.stock + " in stock"),
                React.createElement("input", { "aria-label": "Alert level for " + p.name, placeholder: "Alert at", inputMode: "numeric", value: lv[p.id] !== undefined ? lv[p.id] : (p.low_stock_level || ""), onChange: (e) => setLv(Object.assign({}, lv, { [p.id]: e.target.value })), style: Object.assign({}, v13inp, { width: 110 }) }),
                React.createElement("button", { className: "btn btn-g btn-sm", onClick: async () => { const r = await v13post("api/seller_tools.php", { action: "low_stock", product_id: p.id, level: lv[p.id] !== undefined ? lv[p.id] : (p.low_stock_level || "") }); setMsg(r.message || "Could not save."); } }, "Save"),
                React.createElement("button", { className: "btn btn-sm", onClick: async () => { const { data } = await getJsonEndpoint("api/seller_tools.php", { action: "price_hint", product_id: p.id }); setHints(Object.assign({}, hints, { [p.id]: (data && data.hint) || false })); } }, "Market price"),
                hints[p.id] === false ? React.createElement("span", { style: { color: "var(--muted)" } }, "No checked market price yet") : hints[p.id] ? React.createElement("span", null, "Checked market price " + v13money(hints[p.id].price) + " per " + hints[p.id].unit + " on " + hints[p.id].date + " (",
                    hints[p.id].url ? React.createElement("a", { href: hints[p.id].url, target: "_blank", rel: "noopener noreferrer" }, hints[p.id].source) : hints[p.id].source, ")") : null))));
};
