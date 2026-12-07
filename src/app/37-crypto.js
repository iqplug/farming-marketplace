// ── v12: pay an order with USDT or USDC through ForgeLayer ──────────────
// Shown on the order page only when the server says crypto is switched on. The dollar price is fixed for 15 minutes;
// the order turns paid when ForgeLayer confirms the deposit, so this box polls the status every 10 seconds.
function CryptoPay({ order, onPaid }) {
    const ref = order.order_ref;
    const [opts, setOpts] = React.useState(null);
    const [pick, setPick] = React.useState("");
    const [pay, setPay] = React.useState(null);
    const [msg, setMsg] = React.useState("");
    const [busy, setBusy] = React.useState(false);
    const [left, setLeft] = React.useState(0);
    const [svg, setSvg] = React.useState("");
    const [copied, setCopied] = React.useState(false);
    React.useEffect(() => {
        getJsonEndpoint("api/crypto.php", { action: "options", order: ref }).then(({ data }) => {
            if (!data || !data.success) { setMsg((data && data.message) || "Crypto is not available right now."); return; }
            setOpts(data);
            const first = (data.options || [])[0]; if (first) setPick(first.chain + ":" + first.symbols[0]);
        }).catch(() => setMsg("Crypto is not available right now."));
        getJsonEndpoint("api/crypto.php", { action: "status", order: ref }).then(({ data }) => {
            if (data && data.success && data.payment && ["pending", "partial"].indexOf(data.payment.status) !== -1 && data.payment.seconds_left > 0) setPay(data.payment);
        }).catch(() => {});
    }, [ref]);
    React.useEffect(() => {
        if (!pay) return;
        setLeft(pay.seconds_left);
        const t = setInterval(() => setLeft(s => Math.max(0, s - 1)), 1000);
        const p = setInterval(() => {
            getJsonEndpoint("api/crypto.php", { action: "status", order: ref }).then(({ data }) => {
                if (!data || !data.success) return;
                if (data.order_paid) { clearInterval(p); setMsg("✅ Payment confirmed. Funds are held in escrow until you confirm delivery."); setPay(null); if (onPaid) onPaid(); return; }
                if (data.payment) setPay(x => Object.assign({}, x, { received: data.payment.received, status: data.payment.status }));
            }).catch(() => {});
        }, 10000);
        return () => { clearInterval(t); clearInterval(p); };
    }, [pay && pay.address]);
    React.useEffect(() => {
        if (!pay) { setSvg(""); return; }
        loadQr().then((qrcode) => { const q = qrcode(0, "M"); q.addData(pay.address); q.make(); setSvg(q.createSvgTag({ cellSize: 4, margin: 2, scalable: true })); }).catch(() => setSvg(""));
    }, [pay && pay.address]);
    const start = async () => {
        const [chain, symbol] = pick.split(":");
        setBusy(true); setMsg("");
        try {
            const { data } = await postJsonEndpoint("api/crypto.php", { action: "start", order: ref, chain, symbol });
            if (data && data.success) setPay(data.payment); else setMsg((data && data.message) || "Could not start the crypto payment.");
        } catch (_) { setMsg("Could not start the crypto payment."); } finally { setBusy(false); }
    };
    const copy = () => { try { navigator.clipboard.writeText(pay.address); setCopied(true); setTimeout(() => setCopied(false), 2000); } catch (_) {} };
    const mmss = (s) => Math.floor(s / 60) + ":" + String(s % 60).padStart(2, "0");
    const box = { marginTop: 14, padding: 14, borderRadius: 10, border: "1px solid var(--line, #d6e4d6)", background: "var(--card, #fff)" };
    if (msg && !opts && !pay) return React.createElement("div", { style: box, "data-crypto": "off" }, msg);
    if (!opts && !pay) return null;
    if (!pay) {
        const choices = [];
        (opts.options || []).forEach(o => o.symbols.forEach(s => choices.push([o.chain + ":" + s, s + " on " + o.network])));
        return React.createElement("div", { style: box, "data-crypto": "pick" },
            React.createElement("div", { style: { fontWeight: 800, marginBottom: 6 } }, "🪙 Pay with USDT or USDC"),
            opts.quote ? React.createElement("div", { style: { fontSize: 14, marginBottom: 10 } },
                "You will send $" + opts.quote.amount + " in stablecoin (₦" + Number(opts.quote.rate).toLocaleString() + " per $1, rate of " + opts.quote.date + ", plus a small margin). The price is held for " + opts.minutes + " minutes.") : null,
            !choices.length ? React.createElement("div", null, "No network is available right now. Please pay another way.") :
            React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", alignItems: "center" } },
                React.createElement("select", { "aria-label": "Token and network", value: pick, onChange: e => setPick(e.target.value), style: { padding: 8, borderRadius: 8 } },
                    choices.map(([v, l]) => React.createElement("option", { key: v, value: v }, l))),
                React.createElement("button", { className: "btn btn-g", disabled: busy || !pick, onClick: start }, busy ? "Getting address…" : "Get payment address")),
            React.createElement("div", { style: { fontSize: 14, color: "var(--muted)", marginTop: 8 } }, "Send only the token and network you pick. Coins sent on another network can be lost."),
            msg ? React.createElement("div", { className: "alert-error", style: { marginTop: 8 } }, msg) : null);
    }
    const expired = left <= 0;
    return React.createElement("div", { style: box, "data-crypto": "pay" },
        React.createElement("div", { style: { fontWeight: 800, marginBottom: 6 } }, "🪙 Send exactly " + pay.amount + " " + pay.symbol + " on " + pay.network),
        React.createElement("div", { style: { display: "flex", gap: 14, flexWrap: "wrap", alignItems: "center" } },
            svg ? React.createElement("div", { "aria-label": "QR code of the address", style: { width: 150, height: 150, background: "#fff" }, dangerouslySetInnerHTML: { __html: svg } }) : null,
            React.createElement("div", { style: { flex: 1, minWidth: 220 } },
                React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, "Address"),
                React.createElement("code", { "data-address": "1", style: { wordBreak: "break-all", fontSize: 14 } }, pay.address),
                React.createElement("div", { style: { marginTop: 8, display: "flex", gap: 8 } },
                    React.createElement("button", { className: "btn btn-g btn-sm", onClick: copy }, copied ? "Copied" : "Copy address")),
                React.createElement("div", { style: { marginTop: 10, fontSize: 14 } },
                    expired ? "The price hold has ended. If you already sent it, we will still match it; otherwise get a new address."
                            : "Price held for " + mmss(left) + "."),
                pay.status === "partial" ? React.createElement("div", { style: { marginTop: 6, fontSize: 14, color: "var(--plantain-ink)" } },
                    "Received " + pay.received + " of " + pay.amount + " " + pay.symbol + ". Send the rest to the same address.") : null,
                React.createElement("div", { style: { marginTop: 6, fontSize: 14, color: "var(--muted)" } }, "This page updates by itself once the network confirms the payment."),
                expired ? React.createElement("button", { className: "btn btn-g btn-sm", style: { marginTop: 8 }, onClick: () => setPay(null) }, "Get a new address") : null)));
}
