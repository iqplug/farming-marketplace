// Seller payouts (v12 Next): balance from released escrow, bank account (checked with the bank when Paystack is set
// up), payout requests and history. app/Services/PayoutService.php, api/payouts.php.
const PAYOUT_STATUS = { requested: "Requested", processing: "Processing", paid: "Paid", rejected: "Not sent" };
const SellerPayouts = () => {
    const [s, setS] = React.useState(null);
    const [f, setF] = React.useState({ bank_code: "", account_number: "", account_name: "", auto_payout: false });
    const [amount, setAmount] = React.useState("");
    const [msg, setMsg] = React.useState({ a: "", r: "" });
    const [busy, setBusy] = React.useState(false);
    const load = async () => {
        const { data } = await getJsonEndpoint("api/payouts.php", { action: "summary" });
        if (data && data.success) { setS(data); if (data.account) setF((x) => Object.assign({}, x, { bank_code: data.account.bank_code, auto_payout: data.account.auto_payout })); }
        else setS({ error: (data && data.message) || "Could not load payouts." });
    };
    React.useEffect(() => { load(); }, []);
    const naira = (n) => "₦" + Number(n || 0).toLocaleString("en-NG", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const saveAccount = async (e) => {
        e.preventDefault(); setBusy(true);
        const { data } = await postJsonEndpoint("api/payouts.php", { action: "account", bank_code: f.bank_code, account_number: f.account_number, account_name: f.account_name, auto_payout: f.auto_payout ? "1" : "0" });
        setBusy(false); setMsg({ a: (data && data.message) || "Could not save.", r: "" }); if (data && data.success) { setF(Object.assign({}, f, { account_number: "" })); load(); }
    };
    const ask = async (e) => {
        e.preventDefault(); setBusy(true);
        const { data } = await postJsonEndpoint("api/payouts.php", { action: "request", amount: amount });
        setBusy(false); setMsg({ a: "", r: (data && data.message) || "Could not request the payout." }); if (data && data.success) { setAmount(""); load(); }
    };
    if (!s) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    if (s.error) return React.createElement("div", { className: "card", style: { padding: 22 } }, s.error);
    const lbl = { display: "grid", gap: 4, fontSize: 14, fontWeight: 600 };
    const inp = { padding: "10px 12px", fontSize: 16, border: "1px solid var(--line)", borderRadius: 8 };
    return React.createElement("div", { style: { display: "grid", gap: 16 } },
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, "Ready to be paid to you"),
            React.createElement("div", { style: { fontFamily: "var(--display)", fontSize: 34, color: "var(--green-dark)" } }, naira(s.balance)),
            s.commission_percent > 0 ? React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", margin: "6px 0 0" }, "data-payouts": "commission" }, "IQP's commission is " + s.commission_percent + "% of each sale, taken when escrow releases your money" + (s.commission > 0 ? " (" + naira(s.commission) + " so far)." : ".")) : null,
            React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", margin: "6px 0 0" } }, "Money reaches this balance when a buyer confirms delivery and escrow releases it. Minimum payout " + naira(s.minimum) + "."),
            s.account ? React.createElement("form", { onSubmit: ask, style: { display: "flex", gap: 10, flexWrap: "wrap", alignItems: "flex-end", marginTop: 14 } },
                React.createElement("label", { style: lbl }, "Amount (₦)", React.createElement("input", { inputMode: "decimal", value: amount, onChange: (e) => setAmount(e.target.value), required: true, style: Object.assign({ width: 180 }, inp) })),
                React.createElement("button", { className: "btn btn-p", disabled: busy || s.balance < s.minimum, type: "submit" }, "Request payout"),
                React.createElement("button", { type: "button", className: "btn", onClick: () => setAmount(String(Math.floor(s.balance * 100) / 100)), disabled: s.balance < s.minimum }, "All of it"))
              : React.createElement("p", { style: { marginTop: 12 } }, "Add your bank account below to be paid."),
            msg.r ? React.createElement("p", { role: "status", style: { marginTop: 10, fontWeight: 600 } }, msg.r) : null),
        React.createElement("form", { className: "card", style: { padding: 22, display: "grid", gap: 12, maxWidth: 520 }, onSubmit: saveAccount },
            React.createElement("h3", { style: { margin: 0 } }, s.account ? "Your bank account" : "Add your bank account"),
            s.account ? React.createElement("p", { style: { margin: 0 } }, s.account.bank_name + " · ****" + s.account.last4 + " · " + (s.account.account_name || ""),
                React.createElement("span", { style: { display: "block", fontSize: 13, color: s.account.verified ? "var(--green)" : "var(--muted)" } }, s.account.verified ? "Name confirmed by the bank" : "IQP staff will check the name before the first payout")) : null,
            React.createElement("label", { style: lbl }, "Bank",
                React.createElement("select", { value: f.bank_code, onChange: (e) => setF(Object.assign({}, f, { bank_code: e.target.value })), required: true, style: inp },
                    React.createElement("option", { value: "" }, "Choose your bank"),
                    Object.entries(s.banks || {}).map(([c, n]) => React.createElement("option", { key: c, value: c }, n)))),
            React.createElement("label", { style: lbl }, "Account number (10 digits)", React.createElement("input", { inputMode: "numeric", maxLength: 10, value: f.account_number, onChange: (e) => setF(Object.assign({}, f, { account_number: e.target.value.replace(/\D/g, "") })), required: true, style: inp })),
            React.createElement("label", { style: lbl }, "Name on the account", React.createElement("input", { value: f.account_name, onChange: (e) => setF(Object.assign({}, f, { account_name: e.target.value })), placeholder: "As the bank has it", style: inp })),
            s.auto_available ? React.createElement("label", { style: { fontSize: 14 } }, React.createElement("input", { type: "checkbox", checked: !!f.auto_payout, onChange: (e) => setF(Object.assign({}, f, { auto_payout: e.target.checked })) }), " Pay me automatically whenever my balance is ready") : null,
            React.createElement("button", { className: "btn btn-p", disabled: busy, type: "submit" }, s.account ? "Change bank account" : "Save bank account"),
            msg.a ? React.createElement("p", { role: "status", style: { margin: 0, fontWeight: 600 } }, msg.a) : null),
        React.createElement("div", { className: "card", style: { padding: 22, overflowX: "auto" } },
            React.createElement("h3", { style: { marginTop: 0 } }, "Payouts"),
            !(s.history || []).length ? React.createElement("p", { style: { color: "var(--muted)" } }, "No payouts yet.")
            : React.createElement("table", { style: { width: "100%", fontSize: 14, borderCollapse: "collapse" } },
                React.createElement("thead", null, React.createElement("tr", null, ["Date", "Amount", "Status", "Reference"].map((h) => React.createElement("th", { key: h, style: { textAlign: "left", padding: 6 } }, h)))),
                React.createElement("tbody", null, s.history.map((p) => React.createElement("tr", { key: p.id },
                    React.createElement("td", { style: { padding: 6 } }, String(p.created_at).slice(0, 10)),
                    React.createElement("td", { style: { padding: 6 } }, naira(p.amount)),
                    React.createElement("td", { style: { padding: 6 } }, PAYOUT_STATUS[p.status] || p.status, p.failure_reason ? React.createElement("div", { style: { fontSize: 12, color: "var(--pepper)" } }, p.failure_reason) : null),
                    React.createElement("td", { style: { padding: 6, fontFamily: "monospace" } }, p.reference)))))));
};

// v12: WhatsApp order updates switch (Dashboard → Account). Hidden while WhatsApp is not set up on the site.
const WhatsAppPrefs = () => {
    const [s, setS] = React.useState(null); const [msg, setMsg] = React.useState("");
    React.useEffect(() => { getJsonEndpoint("api/notify_prefs.php", {}).then(({ data }) => setS(data && data.success ? data : null)).catch(() => setS(null)); }, []);
    if (!s || !s.available) return null;
    const toggle = async (on) => {
        const { data } = await postJsonEndpoint("api/notify_prefs.php", { whatsapp: on ? "1" : "0" });
        setMsg((data && data.message) || "Could not save."); if (data && data.success) setS(Object.assign({}, s, { on: data.on }));
    };
    return React.createElement("div", { className: "card", style: { padding: 22, marginTop: 16 } },
        React.createElement("h3", { style: { marginTop: 0 } }, "WhatsApp updates"),
        React.createElement("label", { style: { display: "flex", gap: 8, alignItems: "center", fontSize: 15 } },
            React.createElement("input", { type: "checkbox", checked: !!s.on, onChange: (e) => toggle(e.target.checked), disabled: !s.has_phone }),
            "Send my order updates (paid, dispatched) to WhatsApp on my phone number"),
        !s.has_phone ? React.createElement("p", { style: { fontSize: 14, color: "var(--muted)" } }, "Add your phone number above first.") : null,
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, marginBottom: 0 } }, msg) : null);
};
