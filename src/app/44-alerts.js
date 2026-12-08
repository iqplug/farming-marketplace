// ── Price alerts (real, from api/notifications.php) and notification settings that actually save ─────────────────
const PriceAlertList = ({ setNav }) => {
    const [rows, setRows] = React.useState(null);
    const load = () => getJsonEndpoint("api/notifications.php", { action: "alerts" }).then(({ data }) => setRows((data && data.alerts) || [])).catch(() => setRows([]));
    React.useEffect(() => { load(); }, []);
    if (rows === null) return React.createElement("p", null, "Loading…");
    if (!rows.length) return React.createElement("p", { style: { color: "var(--muted)", margin: 0 } }, "No price alerts yet. Open a product and tap 🔔 Price alert to be told when it drops to your price.");
    return React.createElement("div", null, rows.map((a) => React.createElement("div", { key: a.id, style: { display: "flex", alignItems: "center", gap: 12, padding: "10px 0", borderBottom: "1px solid rgba(27,29,26,.12)" } },
        React.createElement("div", { style: { flex: 1 } },
            React.createElement("div", { style: { fontSize: 15, fontWeight: 600, color: "var(--ink)" } }, a.product),
            React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, "Your target: ₦" + Number(a.target).toLocaleString() + "/" + a.unit + " · Now: ₦" + Number(a.current).toLocaleString())),
        React.createElement("span", { className: "st " + (a.hit ? "st-a" : "st-p") }, a.hit ? "reached" : "watching"),
        React.createElement("button", { className: "btn btn-sm", "aria-label": "Remove alert for " + a.product, onClick: async () => { await v13post("api/notifications.php", { action: "del_alert", id: a.id }); load(); } }, "Remove"))));
};

const NotifySettings = () => {
    const [wa, setWa] = React.useState(null); const [msg, setMsg] = React.useState("");
    React.useEffect(() => { getJsonEndpoint("api/notify_prefs.php", {}).then(({ data }) => setWa(data && data.success ? data : { available: false })).catch(() => setWa({ available: false })); }, []);
    const row = (t, d, right) => React.createElement("div", { key: t, style: { display: "flex", justifyContent: "space-between", alignItems: "center", gap: 12, padding: "12px 0", borderBottom: "1px solid rgba(27,29,26,.12)" } },
        React.createElement("div", null, React.createElement("div", { style: { fontSize: 15, color: "var(--ink)", fontWeight: 600 } }, t), React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, d)), right);
    return React.createElement("div", { className: "card", style: { padding: 22 } },
        React.createElement("h3", { style: { color: "var(--ink)", marginBottom: 14, fontSize: 14, fontWeight: 700 } }, "📲 How we contact you"),
        row("📧 Email", "Order, payment and delivery emails. Always on, because they are about your money.", React.createElement("span", { className: "st st-a" }, "on")),
        row("💬 Text messages (SMS)", "Sign-in codes and order updates to the number in Account. Reply STOP to any text to stop them.", React.createElement("span", { className: "st st-p" }, "with your number")),
        row("📱 WhatsApp order updates", !wa ? "Checking…" : !wa.available ? "Not switched on for IQP yet." : !wa.has_phone ? "Add your phone number in Account first." : "Order and delivery updates on WhatsApp.",
            wa && wa.available && wa.has_phone ? React.createElement(Toggle, { on: !!wa.on, onChange: async (on) => { const r = await v13post("api/notify_prefs.php", { whatsapp: on ? "1" : "0" }); setMsg(r.message || ""); if (r.success) setWa(Object.assign({}, wa, { on: r.on })); } }) : React.createElement("span", { className: "st" }, "off")),
        row("🔔 In-app notifications", "Price alerts, messages and order changes under the bell at the top.", React.createElement("span", { className: "st st-a" }, "on")),
        msg ? React.createElement("p", { role: "status", style: { margin: "8px 0 0", fontWeight: 600 } }, msg) : null);
};

// product page: set a price alert
const PriceAlertBox = ({ p, user, setNav }) => {
    const [open, setOpen] = React.useState(false); const [v, setV] = React.useState(""); const [msg, setMsg] = React.useState("");
    if (!p || !p.id) return null;
    if (!user) return React.createElement("button", { className: "btn btn-sm", style: { margin: "0 0 12px" }, onClick: () => setNav("login") }, "🔔 Price alert (sign in)");
    return React.createElement("div", { style: { margin: "0 0 12px" } },
        !open ? React.createElement("button", { className: "btn btn-sm", onClick: () => setOpen(true) }, "🔔 Price alert") :
        React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" } },
            React.createElement("label", { htmlFor: "pa-" + p.id, style: { fontSize: 14 } }, "Tell me when it is ₦"),
            React.createElement("input", { id: "pa-" + p.id, className: "fi", type: "number", min: 1, step: "any", style: { width: 140 }, value: v, placeholder: String(Math.round((Number(p.price) || 0) * 0.9)), onChange: (e) => setV(e.target.value) }),
            React.createElement("span", { style: { fontSize: 14 } }, "/" + (p.unit || "unit") + " or less"),
            React.createElement("button", { className: "btn btn-p btn-sm", disabled: !(Number(v) > 0), onClick: async () => { const r = await v13post("api/notifications.php", { action: "add_alert", product_id: p.id, target_price: v }); setMsg(r.message || "Could not save."); if (r.success) setOpen(false); } }, "Save")),
        msg ? React.createElement("p", { role: "status", style: { margin: "6px 0 0", fontSize: 14 } }, msg) : null);
};
