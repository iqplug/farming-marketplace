// ── v12: partner services (pay later, cash advance, storage, inspection) and NIN checks ──────────
// Every one of these is off until the server lists it in settings.partners / settings.identity.
const partnersOn = () => { const s = window.__iqpSettings || {}; return Object.keys(s.partners || {}).length > 0 || !!s.identity; };
const PARTNER_KINDS = { pay_later: "Pay later", cash_advance: "Cash advance", storage: "Storage", inspection: "Quality inspection" };
const Consent = ({ partner, value, onChange }) => React.createElement("label", { style: { display: "flex", gap: 8, fontSize: 14, alignItems: "flex-start" } },
    React.createElement("input", { type: "checkbox", checked: value, onChange: (e) => onChange(e.target.checked) }),
    "I agree that IQP shares my name, phone, email and these details with " + partner + ". " + partner + ", not IQP, decides and sets any fees.");
// On the order page: pay later (unpaid orders) and inspection (open orders).
const OrderPartnerBox = ({ order, isBuyer }) => {
    const on = (window.__iqpSettings || {}).partners || {};
    const [open, setOpen] = React.useState(""); const [ok, setOk] = React.useState(false); const [msg, setMsg] = React.useState("");
    const unpaid = String(order.payment_status) === "unpaid";
    const kinds = [];
    if (on.pay_later && isBuyer && unpaid && Number(order.total) >= 20000) kinds.push("pay_later");
    if (on.inspection && ["pending", "processing", "shipped"].includes(String(order.status))) kinds.push("inspection");
    if (!kinds.length) return null;
    const send = async () => { const { data } = await postJsonEndpoint("api/partners.php", { action: "request", kind: open, order: order.order_ref, consent: ok ? "1" : "" }); setMsg((data && data.message) || "Could not send."); if (data && data.success) setOpen(""); };
    return React.createElement("div", { className: "card", style: { padding: 16, marginBottom: 16 }, "aria-label": "Partner services" },
        React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap" } },
            kinds.map((k) => React.createElement("button", { key: k, className: "btn btn-g btn-sm", onClick: () => { setOpen(k); setOk(false); setMsg(""); } },
                k === "pay_later" ? "🕒 Pay later with " + on[k] : "🔍 Ask " + on[k] + " to inspect"))),
        open ? React.createElement("div", { style: { display: "grid", gap: 8, marginTop: 10, maxWidth: 560 } },
            React.createElement("p", { style: { margin: 0, fontSize: 14 } }, open === "pay_later"
                ? on.pay_later + " may pay this order now and collect from you later. They check you and set their own fees; IQP only passes on your request."
                : on.inspection + " checks the goods before they ship and charges its own fee. The seller and buyer both see the request."),
            React.createElement(Consent, { partner: on[open], value: ok, onChange: setOk }),
            React.createElement("button", { className: "btn btn-p btn-sm", disabled: !ok, onClick: send }, "Send request")) : null,
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: "8px 0 0" } }, msg) : null);
};
// Dashboard tab
const PartnerServices = ({ user }) => {
    const [d, setD] = React.useState(null); const [msg, setMsg] = React.useState(""); const [prods, setProds] = React.useState([]);
    const [ca, setCa] = React.useState({ amount: "", purpose: "", consent: false });
    const [st, setSt] = React.useState({ product_id: "", qty: "", weeks: "4", location: "", consent: false });
    const [nin, setNin] = React.useState("");
    const seller = SELLER_ROLES.includes(user.role);
    const load = async () => {
        const { data } = await getJsonEndpoint("api/partners.php", { action: "mine" }); setD(data && data.success ? data : null);
        if (seller) { const pr = await getJsonEndpoint("api/seller_products.php", { action: "mine" }); setProds((pr.data && pr.data.products) || []); }
    };
    React.useEffect(() => { load(); }, []);
    const post = async (body) => { const { data } = await postJsonEndpoint("api/partners.php", body); setMsg((data && data.message) || "Could not send."); if (data && data.success) load(); return data && data.success; };
    if (!d) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    const on = d.enabled || {};
    const inp = { padding: "10px 12px", fontSize: 16, border: "1px solid var(--line)", borderRadius: 8 };
    const lab = (label, el) => React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14, fontWeight: 600 } }, label, el);
    const card = (title, kids, aria) => React.createElement("form", { className: "card", style: { padding: 22, display: "grid", gap: 10, maxWidth: 560 }, "aria-label": aria, onSubmit: (e) => e.preventDefault() }, React.createElement("h3", { style: { margin: 0 } }, title), kids);
    return React.createElement("div", { style: { display: "grid", gap: 16 } },
        React.createElement("p", { style: { margin: 0, fontSize: 14, color: "var(--muted)" } }, "These services come from partner companies. IQP passes on your request only with your agreement; the partner decides and deals with you directly."),
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: 0 } }, msg) : null,
        d.identity ? card("🪪 Check your NIN", [
            d.id_check ? React.createElement("p", { key: "l", style: { margin: 0 } }, "Last check: NIN ending " + d.id_check.id_last4 + " · " + (d.id_check.result === "match" ? "name matches" : d.id_check.result === "no_match" ? "name did not match" : "could not be checked")) : null,
            React.createElement("p", { key: "p", style: { margin: 0, fontSize: 14 } }, "We compare the name on your NIN with your account name. We keep only the last 4 digits."),
            lab("NIN (11 digits)", React.createElement("input", { key: "n", value: nin, inputMode: "numeric", maxLength: 11, onChange: (e) => setNin(e.target.value.replace(/\D/g, "")), style: inp })),
            React.createElement("button", { key: "b", className: "btn btn-p", disabled: nin.length !== 11, onClick: async () => { if (await post({ action: "id_check", nin })) setNin(""); } }, "Check")], "NIN check") : null,
        seller && on.cash_advance ? card("💵 Cash advance from " + on.cash_advance, [
            React.createElement("p", { key: "p", style: { margin: 0, fontSize: 14 } }, d.advance_limit >= 1000 ? "You can ask for up to ₦" + Number(d.advance_limit).toLocaleString() + " (half of the escrow released to you in the last 90 days)." : "Available once escrow has released money to you in the last 90 days."),
            lab("Amount (₦)", React.createElement("input", { key: "a", value: ca.amount, inputMode: "decimal", onChange: (e) => setCa(Object.assign({}, ca, { amount: e.target.value })), style: inp })),
            lab("What is it for?", React.createElement("input", { key: "u", value: ca.purpose, maxLength: 200, onChange: (e) => setCa(Object.assign({}, ca, { purpose: e.target.value })), style: inp })),
            React.createElement(Consent, { key: "c", partner: on.cash_advance, value: ca.consent, onChange: (v) => setCa(Object.assign({}, ca, { consent: v })) }),
            React.createElement("button", { key: "b", className: "btn btn-p", disabled: !ca.consent || !(d.advance_limit >= 1000), onClick: () => post({ action: "request", kind: "cash_advance", amount: ca.amount, purpose: ca.purpose, consent: "1" }) }, "Send request")], "Cash advance") : null,
        seller && on.storage ? card("🏬 Storage with " + on.storage, [
            lab("Product", React.createElement("select", { key: "p", value: st.product_id, onChange: (e) => setSt(Object.assign({}, st, { product_id: e.target.value })), style: inp },
                React.createElement("option", { value: "" }, "Choose"), prods.map((p) => React.createElement("option", { key: p.id, value: p.id }, p.name)))),
            lab("Quantity", React.createElement("input", { key: "q", type: "number", min: 1, value: st.qty, onChange: (e) => setSt(Object.assign({}, st, { qty: e.target.value })), style: inp })),
            lab("For how many weeks", React.createElement("input", { key: "w", type: "number", min: 1, max: 52, value: st.weeks, onChange: (e) => setSt(Object.assign({}, st, { weeks: e.target.value })), style: inp })),
            lab("Where the goods are now", React.createElement("input", { key: "l", value: st.location, maxLength: 80, onChange: (e) => setSt(Object.assign({}, st, { location: e.target.value })), style: inp })),
            React.createElement(Consent, { key: "c", partner: on.storage, value: st.consent, onChange: (v) => setSt(Object.assign({}, st, { consent: v })) }),
            React.createElement("button", { key: "b", className: "btn btn-p", disabled: !st.consent, onClick: () => post(Object.assign({ action: "request", kind: "storage" }, st, { consent: "1" })) }, "Send request")], "Storage") : null,
        (on.pay_later || on.inspection) ? React.createElement("p", { style: { margin: 0, fontSize: 14 } }, [on.pay_later ? "Pay later" : null, on.inspection ? "inspection" : null].filter(Boolean).join(" and ") + " are on each order's page.") : null,
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h3", { style: { marginTop: 0 } }, "Your requests"),
            !d.requests.length ? React.createElement("p", { style: { color: "var(--muted)" } }, "None yet.") :
            d.requests.map((r) => React.createElement("div", { key: r.id, style: { borderTop: "1px solid var(--line)", padding: "8px 0", display: "flex", gap: 10, flexWrap: "wrap" } },
                React.createElement("b", null, (PARTNER_KINDS[r.kind] || r.kind) + " #" + r.id), React.createElement("span", null, r.partner),
                r.amount ? React.createElement("span", null, "₦" + Number(r.amount).toLocaleString()) : null,
                React.createElement("span", { style: { fontWeight: 600 } }, r.status === "sent" ? "waiting for the partner" : r.status), r.staff_note ? React.createElement("span", { style: { color: "var(--muted)" } }, r.staff_note) : null))));
};
