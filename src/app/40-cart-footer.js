// ── CHECKOUT / CRYPTO ──────────────────────────────────────
const CartPage = ({ gateways, user, setNav, setOrderId, refreshCart }) => {
    const [method, setMethod] = useState("wallet");
    const [cart, setCart] = useState({ items: [], subtotal: 0, fee: 0, total: 0 });
    const [loading, setLoading] = useState(true);
    const [msg, setMsg] = useState("");
    const [paying, setPaying] = useState(false);
    const [shipping, setShipping] = useState({ name: "", email: "", phone: "", address: "", notes: "" });
    const [gwSettings, setGwSettings] = React.useState((typeof window !== "undefined" && window.__iqpSettings && window.__iqpSettings.gateways) || null);
    React.useEffect(() => {
        (async () => {
            try {
                const r = await getJsonEndpoint("api/settings.php", {});
                if (r && r.data && r.data.success && r.data.settings && r.data.settings.gateways) {
                    setGwSettings(r.data.settings.gateways);
                    window.__iqpSettings = Object.assign(window.__iqpSettings || {}, r.data.settings);
                }
            } catch (_) {}
        })();
    }, []);
    const enabled = gateways.filter(g => {
        if (!gwSettings) return g.enabled;
        // Map gateway id to settings key; unknown ids stay as-is.
        const key = g.id === "crypto" || g.id === "usdt" ? "forgelayer" : g.id;
        return (key in gwSettings) ? (gwSettings[key] !== false && g.enabled) : g.enabled;
    });
    React.useEffect(() => { if (enabled.length && !enabled.find(g => g.id === method)) setMethod(enabled[0].id); }, [enabled, method]);
    const loadCart = React.useCallback(async () => {
        if (!user) { setLoading(false); return; }
        try {
            const { data } = await postJsonEndpoint("api/marketplace.php", { action: "cart" });
            if (data && data.success && data.cart) setCart(data.cart);
        } catch (_) {} finally { setLoading(false); }
    }, [user]);
    React.useEffect(() => {
        if (user) setShipping(s => Object.assign({}, s, { name: user.name || "", email: user.email || "", phone: user.phone || "" }));
        loadCart();
    }, [user, loadCart]);
    const placeOrder = async () => {
        if (!user) { setNav("login"); return; }
        if (!cart.items.length) { setMsg("Your cart is empty."); return; }
        if (!shipping.name || !shipping.email || !shipping.address) { setMsg("Please complete shipping details."); return; }
        setPaying(true); setMsg("");
        try {
            const { data } = await postJsonEndpoint("api/marketplace.php", Object.assign({ action: "checkout", gateway: method || "wallet" }, shipping));
            if (data && data.success && data.order) {
                if (refreshCart) refreshCart();
                if (setOrderId) setOrderId(data.order.order_ref);
                try { localStorage.setItem("iqp_last_order", data.order.order_ref); } catch (_) {}
                const g = method || "wallet";
                if (["paystack", "flutterwave", "wallet"].indexOf(g) !== -1) {
                    const pr = await startOrderPayment(data.order.order_ref, g);
                    if (pr.redirected) return;
                    if (pr.error) setMsg("Order " + data.order.order_ref + " was placed. " + pr.error + " You can pay from the order page.");
                }
                setNav("order-detail");
            } else {
                setMsg((data && data.message) || "Checkout failed.");
            }
        } catch (_) { setMsg("Checkout failed. Please try again."); }
        finally { setPaying(false); }
    };
    if (!user) return React.createElement("div", { style: { maxWidth: 420, margin: "60px auto", textAlign: "center" }, className: "afade" },
        React.createElement("div", { style: { fontSize: 48, marginBottom: 16 } }, "🔒"),
        React.createElement("h2", { style: { color: "#d1fae5", marginBottom: 12 } }, "Sign in to checkout"),
        React.createElement("button", { className: "btn btn-p btn-lg", onClick: () => setNav("login") }, "Sign In →")
    );
    return React.createElement("div", { className: "afade", style: { maxWidth: 860, margin: "0 auto" } },
        React.createElement(SH, { title: "💳 Secure Checkout", sub: "Escrow-protected · Multi-gateway payment" }),
        msg && React.createElement("div", { className: "alert-error" }, msg),
        loading ? React.createElement("div", { className: "empty-hint" }, "Loading cart…") :
        !cart.items.length ? React.createElement("div", { className: "card", style: { padding: 32, textAlign: "center" } },
            React.createElement("div", { style: { fontSize: 40, marginBottom: 12 } }, "🛒"),
            React.createElement("p", { style: { color: "#6b7280", marginBottom: 16 } }, "Your cart is empty."),
            React.createElement("button", { className: "btn btn-p", onClick: () => setNav("shop") }, "Browse Products →")
        ) :
        React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 330px", gap: 22 }, className: "gr2" },
            React.createElement("div", null,
                React.createElement("div", { className: "card", style: { padding: 22, marginBottom: 16 } },
                    React.createElement("h3", { style: { color: "#d1fae5", marginBottom: 16, fontSize: 14, fontWeight: 700 } }, "📦 Shipping Details"),
                    React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 } },
                        [["name","Full Name"],["email","Email"],["phone","Phone"],["address","Delivery Address"]].map(([k,l]) =>
                            React.createElement("div", { key: k, style: { gridColumn: k === "address" ? "1/-1" : "auto" } },
                                React.createElement("label", { className: "fl" }, l),
                                k === "address"
                                    ? React.createElement("textarea", { className: "fi", rows: 2, value: shipping[k], onChange: e => setShipping(Object.assign({}, shipping, { [k]: e.target.value })) })
                                    : React.createElement("input", { className: "fi", value: shipping[k], onChange: e => setShipping(Object.assign({}, shipping, { [k]: e.target.value })) })
                            )
                        )
                    )
                ),
                React.createElement("div", { className: "card", style: { padding: 22 } },
                    React.createElement("h3", { style: { color: "#d1fae5", marginBottom: 16, fontSize: 14, fontWeight: 700 } }, "Choose Payment Method"),
                    enabled.length === 0 && React.createElement("div", { style: { padding: 20, textAlign: "center", background: "rgba(245,158,11,.08)", border: "1px solid #f59e0b", borderRadius: 12, color: "#fde68a", fontSize: 13 } },
                        "⚠️ Checkout is temporarily unavailable. Please contact us on ",
                        React.createElement("a", { href: "https://wa.me/2348148559017", target: "_blank", rel: "noopener noreferrer", style: { color: "#22c55e", fontWeight: 700 } }, "WhatsApp"),
                        " to complete your order."),
                    ["fiat","crypto","wallet"].map(type => {
                        const ms = enabled.filter(g => g.type === type);
                        if (!ms.length) return null;
                        return React.createElement("div", { key: type, style: { marginBottom: 20 } },
                            React.createElement("div", { style: { fontSize: 11, color: "#6b7280", fontWeight: 700, textTransform: "uppercase", letterSpacing: 1, marginBottom: 10 } }, type === "fiat" ? "💳 Card, bank or transfer" : "👛 IQPBox Wallet"),
                            React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(160px,1fr))", gap: 10 } },
                                ms.map(g => React.createElement("div", { key: g.id, onClick: () => { setMethod(g.id); if (g.type === "crypto") setShowCrypto(true); }, style: { background: "#0f1f0f", border: `2px solid ${method === g.id ? "#22c55e" : "#166534"}`, borderRadius: 14, padding: 14, cursor: "pointer", position: "relative" } },
                                    method === g.id && React.createElement("span", { style: { position: "absolute", top: 10, right: 12, color: "#22c55e", fontWeight: 900 } }, "✓"),
                                    React.createElement("div", { style: { fontSize: 22, marginBottom: 5 } }, g.icon),
                                    React.createElement("div", { style: { fontWeight: 700, fontSize: 13, color: "#d1fae5", marginBottom: 2 } }, g.name),
                                    React.createElement("div", { style: { fontSize: 11, color: "#6b7280" } }, g.desc)
                                ))
                            )
                        );
                    })
                )
            ),
            React.createElement("div", null,
                React.createElement("div", { className: "card", style: { padding: 22 } },
                    React.createElement("h3", { style: { color: "#d1fae5", marginBottom: 16, fontSize: 14, fontWeight: 700 } }, "🧾 Order Summary"),
                    cart.items.map(item => React.createElement("div", { key: item.id, style: { display: "flex", gap: 12, marginBottom: 14 } },
                        React.createElement("div", { style: { width: 42, height: 42, background: "#052e16", borderRadius: 8, display: "flex", alignItems: "center", justifyContent: "center", fontSize: 22 } }, item.emoji || "🌿"),
                        React.createElement("div", { style: { flex: 1 } },
                            React.createElement("div", { style: { fontSize: 12, fontWeight: 600, color: "#d1fae5" } }, item.name),
                            React.createElement("div", { style: { fontSize: 11, color: "#6b7280" } }, item.qty + " " + item.unit)
                        ),
                        React.createElement("div", { style: { fontWeight: 700, fontSize: 13, color: "#22c55e" } }, "₦" + (item.line_total || 0).toLocaleString())
                    )),
                    React.createElement("div", { style: { borderTop: "1px solid #166534", marginTop: 8, paddingTop: 14 } },
                        [["Subtotal","₦" + (cart.subtotal || 0).toLocaleString()],["Platform Fee (1%)","₦" + (cart.fee || 0).toLocaleString()],["Shipping","₦0 (Free)"]].map(([l,v]) =>
                            React.createElement("div", { key: l, style: { display: "flex", justifyContent: "space-between", marginBottom: 8, fontSize: 13, color: "#6b7280" } },
                                React.createElement("span", null, l), React.createElement("span", null, v)
                            )
                        ),
                        React.createElement("div", { style: { display: "flex", justifyContent: "space-between", fontWeight: 900, fontSize: 17, color: "#22c55e", borderTop: "1px solid #166534", paddingTop: 12, marginTop: 4 } },
                            React.createElement("span", null, "Total"), React.createElement("span", null, "₦" + (cart.total || 0).toLocaleString())
                        )
                    ),
                    React.createElement("button", { className: "btn btn-p", style: { width: "100%", marginTop: 14, padding: "14px 0", fontSize: 15 }, onClick: placeOrder, disabled: paying }, paying ? "Processing…" : "Place Order & Pay →")
                )
            )
        )
    );
};
// ── FOOTER ─────────────────────────────────────────────────
const SocialIcon = ({ name, size = 19 }) => {
  const p = { width: size, height: size, viewBox: "0 0 24 24", fill: "#fff" };
  const paths = {
    whatsapp: "M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.207-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.71.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.548 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413",
    instagram: "M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z",
    telegram: "M11.944 0A12 12 0 0 0 0 12a12 12 0 0 0 12 12 12 12 0 0 0 12-12A12 12 0 0 0 12 0a12 12 0 0 0-.056 0zm4.962 7.224c.1-.002.321.023.465.14a.506.506 0 0 1 .171.325c.016.093.036.306.02.472-.18 1.898-.962 6.502-1.36 8.627-.168.9-.499 1.201-.82 1.23-.696.065-1.225-.46-1.9-.902-1.056-.693-1.653-1.124-2.678-1.8-1.185-.78-.417-1.21.258-1.91.177-.184 3.247-2.977 3.307-3.23.007-.032.014-.15-.056-.212s-.174-.041-.249-.024c-.106.024-1.793 1.14-5.061 3.345-.48.33-.913.49-1.302.48-.428-.008-1.252-.241-1.865-.44-.752-.245-1.349-.374-1.297-.789.027-.216.325-.437.893-.663 3.498-1.524 5.83-2.529 6.998-3.014 3.332-1.386 4.025-1.627 4.476-1.635z",
    tiktok: "M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z",
    youtube: "M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z",
  };
  return React.createElement("svg", p, React.createElement("path", { d: paths[name] || "" }));
};
const HomeMarketPrices = () => {
    const [rows, setRows] = React.useState([]);
    React.useEffect(() => { (async () => { try {
        const r = await getJsonEndpoint("api/market.php", { action: "latest" });
        if (r && r.data && r.data.success) setRows(r.data.data || []);
    } catch (_) {} })(); }, []);
    if (!rows.length) return null;
    return React.createElement("div", { className: "card", style: { padding: 24, marginBottom: 32 } },
        React.createElement("h2", { style: { fontSize: 18, fontWeight: 800, color: "#d1fae5", marginBottom: 20 } }, "📊 Market Prices"),
        React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(165px,1fr))", gap: 12 } }, rows.map(m => {
            const up = m.trend === "up", change = Number(m.change || m.change_amt || 0);
            const day = m.recorded_at ? new Date(String(m.recorded_at).replace(" ", "T")).toLocaleDateString("en-NG", { day: "numeric", month: "short" }) : "";
            return React.createElement("div", { key: m.crop, className: m.stale ? "stale" : "", style: { background: "#052e16", borderRadius: 14, padding: 14, opacity: m.stale ? 0.6 : 1, border: `1px solid ${up ? "#166534" : "#7f1d1d"}` } },
                React.createElement("div", { style: { fontWeight: 700, color: "#d1fae5", marginBottom: 4 } }, m.crop),
                React.createElement("div", { style: { fontSize: 20, fontWeight: 800, color: "#fff" } }, "₦" + Number(m.price).toLocaleString()),
                change ? React.createElement("span", { style: { color: up ? "#22c55e" : "#ef4444", fontWeight: 700 } }, (up ? "▲ " : "▼ ") + "₦" + Math.abs(change).toLocaleString()) : null,
                m.volume ? React.createElement("div", { style: { color: "#6b7280", fontSize: 11, marginTop: 4 } }, "Vol: " + m.volume) : null,
                React.createElement("div", { style: { color: "#9ca3af", fontSize: 11, marginTop: 4 } }, (m.stale ? "last updated " : "") + day + (m.source ? " · " + m.source : "")));
        })));
};
const LiveMarketTicker = () => {
    const [rows, setRows] = React.useState([]);
    const [meta, setMeta] = React.useState({ fresh: false, stale: false, newest_at: null });
    const load = React.useCallback(async () => {
        try {
            const r = await getJsonEndpoint("api/market.php", { action: "latest" });
            if (r && r.data && r.data.success) { setRows(r.data.data || []); setMeta({ fresh: r.data.fresh, stale: r.data.stale, newest_at: r.data.newest_at }); }
        } catch (_) {}
    }, []);
    React.useEffect(() => { load(); const t = setInterval(load, 60000); return () => clearInterval(t); }, [load]);
    if (!rows.length) return null;
    const fmt = (n) => "₦" + Number(n).toLocaleString();
    const doubled = rows.concat(rows); // seamless loop
    const dotClass = meta.fresh ? "mkt-live" : "mkt-delayed";
    const label = meta.fresh ? "LIVE" : (meta.stale ? "DELAYED" : "RECENT");
    const when = meta.newest_at ? new Date(meta.newest_at).toLocaleString("en-NG", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" }) : "";
    return React.createElement("div", null,
        React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 8, padding: "6px 20px 0", fontSize: 11, color: "#6b7280" } },
            React.createElement("span", { className: "mkt-dot " + dotClass }),
            React.createElement("span", { style: { fontWeight: 700, color: meta.fresh ? "#22c55e" : "#f59e0b" } }, label),
            React.createElement("span", null, "Farm-gate prices · admin-verified" + (when ? " · updated " + when : "")),
            meta.stale && React.createElement("span", { style: { color: "#f59e0b" } }, "· prices may be outdated")),
        React.createElement("div", { className: "mkt-ticker" },
            React.createElement("div", { className: "mkt-track" },
                doubled.map((r, i) => {
                    const cls = r.trend === "up" ? "mkt-up" : r.trend === "down" ? "mkt-down" : "mkt-flat";
                    const arrow = r.trend === "up" ? "▲" : r.trend === "down" ? "▼" : "―";
                    return React.createElement("span", { key: i, className: "mkt-item" },
                        React.createElement("strong", { style: { color: "#f0fdf0" } }, r.crop),
                        React.createElement("span", null, fmt(r.price)),
                        React.createElement("span", { className: cls }, arrow + " " + (r.change ? fmt(Math.abs(r.change)) : "0")),
                        r.volume ? React.createElement("span", { style: { color: "#6b7280", fontSize: 11 } }, "· " + r.volume) : null);
                }))));
};

const Footer = ({ setNav }) => React.createElement("footer", { style: { borderTop: "1px solid #166534", padding: "40px 20px", marginTop: 80, background: "#050d05" } }, React.createElement("div", { style: { maxWidth: 1400, margin: "0 auto" } }, React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fit,minmax(180px,1fr))", gap: 28, marginBottom: 28 } }, React.createElement("div", null, React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 10, marginBottom: 14 } }, React.createElement(Logo, { size: 36 }), React.createElement("div", null, React.createElement("div", { style: { fontWeight: 900, color: "#22c55e", fontSize: 14 } }, BRAND.name), React.createElement("div", { style: { fontSize: 9, color: "#6b7280", textTransform: "uppercase", letterSpacing: 1.5 } }, "Innovative Quality Production"))), React.createElement("p", { style: { fontSize: 12, color: "#6b7280", lineHeight: 1.75 } }, "Nigeria's premier tropical farm product marketplace. Ibadan, Oyo State 🇳🇬. Connecting farmers with buyers in Nigeria and abroad."), React.createElement("div", { style: { display: "flex", gap: 10, marginTop: 14, flexWrap: "wrap" } }, [
      { n: "Instagram", h: BRAND.igUrl, bg: "linear-gradient(135deg,#833ab4,#fd1d1d,#fcb045)", svg: "instagram" },
      { n: "WhatsApp", h: `https://wa.me/${BRAND.whatsapp}`, bg: "#25D366", svg: "whatsapp" },
      { n: "Telegram", h: BRAND.telegram, bg: "#229ED9", svg: "telegram" },
      { n: "TikTok", h: BRAND.tiktok, bg: "#010101", svg: "tiktok" },
      { n: "YouTube", h: BRAND.youtube, bg: "#ff0000", svg: "youtube" },
    ].map(s => React.createElement("a", { key: s.n, href: s.h, target: "_blank", rel: "noopener noreferrer", "aria-label": s.n, title: s.n, style: { width: 38, height: 38, background: s.bg, borderRadius: 9, display: "flex", alignItems: "center", justifyContent: "center" } }, React.createElement(SocialIcon, { name: s.svg })))), React.createElement("div", { style: { display: "flex", gap: 8, marginTop: 12 } }, ["🇳🇬", "🇬🇧", "🇺🇸", "🇦🇪", "🇩🇪", "🇨🇳"].map(f => React.createElement("span", { key: f, style: { fontSize: 18 } }, f)))), ...[
    { title: "Marketplace", links: [["shop", "🌿 Browse Products"], ["marketplace", "📝 B2B Marketplace"], ["ai", "🤖 AI Advisor"], ["export", "🌍 Export Hub"], ["cart", "💳 Checkout"]] },
    { title: "Company", links: [["journey", "🎬 Our Farm Journey"], ["contact", "📬 Contact Us"], ["ai", "🤖 AI Farm Agent"], ["journey", "📸 Instagram Feed"], ["blog", "📰 Blog & Insights"]] },
    { title: "Support", links: [["contact", "❓ Help Center"], ["export", "📦 Export Services"], ["contact", "📥 Import Services"], ["cart", "🛡️ Buyer Protection"], ["marketplace", "⚖️ Dispute Center"], ["tracking", "🔍 Track Order"], ["notifications", "🔔 Notifications"]] },
    { title: "Legal", links: [["privacy", "🔒 Privacy Policy"], ["terms", "📄 Terms & Conditions"], ["register", "👨‍🌾 Seller Registration"], ["register", "🛒 Buyer Registration"], ["contact", "⚖️ Dispute Policy"]] },
].map(s => React.createElement("div", { key: s.title }, React.createElement("div", { style: { color: "#d1fae5", fontWeight: 700, marginBottom: 14, fontSize: 13 } }, s.title), s.links.map(([n, l]) => React.createElement("button", { key: l, onClick: () => setNav(n), style: { background: "none", border: "none", color: "#6b7280", fontSize: 12, display: "block", marginBottom: 9, cursor: "pointer", textAlign: "left", fontFamily: "inherit" } }, l))))), React.createElement("div", { style: { borderTop: "1px solid #166534", paddingTop: 16, display: "flex", justifyContent: "space-between", flexWrap: "wrap", gap: 8 } }, React.createElement("span", { style: { fontSize: 11, color: "#6b7280" } }, "© 2014–2026 IQP Farms Limited. All rights reserved."), React.createElement("div", { style: { display: "flex", gap: 14, flexWrap: "wrap" } }, ["🔒 SSL Secure", "✓ Buyer Protected", "📦 Export Ready", "🤖 AI Online"].map(t => React.createElement("span", { key: t, style: { color: "#22c55e", fontSize: 11, fontWeight: 600 } }, t))))));

