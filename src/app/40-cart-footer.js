// ── CHECKOUT / CRYPTO ──────────────────────────────────────
// Cart for someone not signed in: items stay in this browser; signing in moves them to the account.
const GuestCartView = ({ setNav, refreshCart }) => {
    const [items, setItems] = useState(() => GuestCart.read());
    const upd = (next) => { setItems(next); refreshCart && refreshCart(); };
    const subtotal = items.reduce((n, x) => n + x.price * x.qty, 0);
    return React.createElement("section", { className: "afade", style: { maxWidth: 760, margin: "0 auto" } },
        React.createElement("h1", { style: { fontFamily: "var(--display)", fontWeight: 400, fontSize: 32, marginBottom: 14 } }, "Your cart"),
        !items.length ? React.createElement("div", { className: "card", style: { padding: 28, textAlign: "center" } },
            React.createElement("p", { style: { color: "var(--muted)", marginBottom: 14 } }, "Your cart is empty."),
            React.createElement("button", { className: "btn btn-p", onClick: () => setNav("shop") }, "Go to the shop"))
        : React.createElement(React.Fragment, null,
            items.map(it => React.createElement("div", { key: it.id, className: "card", style: { padding: 14, marginBottom: 10, display: "flex", gap: 12, alignItems: "center", flexWrap: "wrap" } },
                React.createElement("div", { style: { flex: "1 1 200px" } },
                    React.createElement("a", { href: it.slug ? "/product/" + encodeURIComponent(it.slug) : "/shop", style: { fontWeight: 700, color: "var(--ink)" } }, it.name),
                    React.createElement("p", { style: { color: "var(--muted)", fontSize: 14 } }, [it.seller, "₦" + Number(it.price).toLocaleString() + " per " + (it.unit || "unit")].filter(Boolean).join(" · "))),
                React.createElement("label", { style: { display: "grid", gap: 2, fontSize: 14, color: "var(--muted)" } }, "Quantity",
                    React.createElement("input", { className: "fi", type: "number", min: it.moq || 1, value: it.qty, onChange: e => upd(GuestCart.setQty(it.id, e.target.value)), style: { width: 96 } })),
                React.createElement("b", { style: { minWidth: 100, textAlign: "right" } }, "₦" + Math.round(it.price * it.qty).toLocaleString()),
                React.createElement("button", { className: "btn btn-o btn-sm", onClick: () => upd(GuestCart.remove(it.id)), "aria-label": "Remove " + it.name }, "Remove"))),
            React.createElement("div", { className: "card", style: { padding: 18, display: "flex", justifyContent: "space-between", alignItems: "center", gap: 12, flexWrap: "wrap" } },
                React.createElement("div", null, React.createElement("p", { style: { fontSize: 18 } }, "Subtotal ", React.createElement("b", null, "₦" + Math.round(subtotal).toLocaleString())),
                    React.createElement("p", { style: { color: "var(--muted)", fontSize: 14 } }, "Fees and delivery are shown at checkout. Payment is held in escrow until you confirm delivery.")),
                React.createElement("button", { className: "btn btn-p btn-lg", onClick: () => setNav("login") }, "Sign in to check out"))));
};
const CartPage = ({ gateways, user, setNav, setOrderId, refreshCart }) => {
    const [method, setMethod] = useState("wallet");
    const [cart, setCart] = useState({ items: [], subtotal: 0, fee: 0, total: 0 });
    const [loading, setLoading] = useState(true);
    const [msg, setMsg] = useState("");
    const [paying, setPaying] = useState(false);
    const [shipping, setShipping] = useState({ name: "", email: "", phone: "", address: "", notes: "" });
    const [gift, setGift] = useState({ on: false, recipient_name: "", recipient_phone: "", recipient_address: "", message: "" });   // v13 C4
    const [rider, setRider] = useState({ lat: null, lng: null, sellers: [], fee: 0, collect: [] });   // v15.0 IQP Rider choice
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
    // v12 mobile money: only when the server lists currencies for it
    const momoList = ((window.__iqpSettings || {}).mobile_money) || {};
    const [momoCur, setMomoCur] = useState("");
    const [momoQuote, setMomoQuote] = useState(null);
    React.useEffect(() => {
        if (method !== "momo" || !momoCur || !(cart.total > 0)) { setMomoQuote(null); return; }
        getJsonEndpoint("api/pay.php", { action: "momo_quote", currency: momoCur, amount: cart.total }).then(({ data }) => setMomoQuote(data && data.success ? data : null)).catch(() => setMomoQuote(null));
    }, [method, momoCur, cart.total]);
    const enabled = gateways.filter(g => {
        if (g.id === "momo") return Object.keys(momoList).length > 0;
        if (g.id === "forgelayer") return !!(gwSettings && gwSettings.forgelayer === true);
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
    React.useEffect(() => { const f = () => loadCart(); window.addEventListener("iqp:cart", f); return () => window.removeEventListener("iqp:cart", f); }, [loadCart]);
    const placeOrder = async () => {
        if (!user) { setNav("login"); return; }
        if (!cart.items.length) { setMsg("Your cart is empty."); return; }
        if (gift.on && (!gift.recipient_name || !gift.recipient_phone || !gift.recipient_address)) { setMsg("Enter the gift recipient's name, phone and address."); return; }
        if (!shipping.name || !shipping.email || (!shipping.address && !gift.on)) { setMsg("Please complete shipping details."); return; }
        if (method === "momo" && !momoCur) { setMsg("Choose the currency of your mobile money account."); return; }
        if (window.__iqpPlacing) return;   // v15.13: a second tap while the first is sending does nothing
        window.__iqpPlacing = true;
        setPaying(true); setMsg("");
        try {
            const { data } = await postJsonEndpoint("api/marketplace.php", Object.assign({ action: "checkout", gateway: method || "wallet" }, shipping, gift.on && !shipping.address ? { address: gift.recipient_address } : {},
                !gift.on && rider.lat != null && rider.sellers.length ? { drop_lat: rider.lat, drop_lng: rider.lng, rider_sellers: rider.sellers.join(",") } : {},
                !gift.on && (rider.collect || []).length ? { pickup_sellers: rider.collect.join(",") } : {}));
            if (data && data.success && data.order) {
                if (refreshCart) refreshCart();
                if (gift.on) {   // v13 C4: delivery goes to the recipient; pay on the order page (card abroad in USD/GBP/EUR/CAD there)
                    const r = await v13post("api/gifts.php", Object.assign({ action: "attach", ref: data.order.order_ref }, gift));
                    if (!r.success) setMsg("Order " + data.order.order_ref + " was placed, but the gift details were not saved: " + (r.message || "") + " Contact support.");
                    setNav("order-detail", data.order.order_ref); return;
                }
                if (setOrderId) setOrderId(data.order.order_ref);
                try { localStorage.setItem("iqp_last_order", data.order.order_ref); } catch (_) {}
                const g = method || "wallet";
                if (["paystack", "flutterwave", "wallet", "momo"].indexOf(g) !== -1) {
                    const pr = await startOrderPayment(data.order.order_ref, g, g === "momo" ? momoCur : "NGN");
                    if (pr.redirected) return;
                    if (pr.error) setMsg("Order " + data.order.order_ref + " was placed. " + pr.error + " You can pay from the order page.");
                }
                // crypto: the order page shows the address, amount and countdown
                setNav("order-detail", data.order.order_ref);
            } else {
                setMsg((data && data.message) || "Checkout failed.");
            }
        } catch (_) { setMsg("Checkout failed. Please try again."); }
        finally { window.__iqpPlacing = false; setPaying(false); }
    };
    if (!user) return React.createElement(GuestCartView, { setNav, refreshCart });

    return React.createElement("div", { className: "afade", style: { maxWidth: 860, margin: "0 auto" } },
        React.createElement(SH, { title: "💳 Secure checkout", sub: "Escrow-protected · Multi-gateway payment" }),
        msg && React.createElement("div", { className: "alert-error" }, msg),
        loading ? React.createElement("div", { className: "empty-hint" }, "Loading cart…") :
        !cart.items.length ? React.createElement("div", { className: "card", style: { padding: 32, textAlign: "center" } },
            React.createElement("div", { style: { fontSize: 40, marginBottom: 12 } }, "🛒"),
            React.createElement("p", { style: { color: "var(--muted)", marginBottom: 16 } }, "Your cart is empty."),
            React.createElement("button", { className: "btn btn-p", onClick: () => setNav("shop") }, "Browse Products →")
        ) :
        React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 330px", gap: 22 }, className: "gr2" },
            React.createElement("div", null,
                React.createElement("div", { className: "card", style: { padding: 22, marginBottom: 16 } },
                    React.createElement("h3", { style: { color: "var(--ink)", marginBottom: 16, fontSize: 14, fontWeight: 700 } }, "📦 Shipping details"),
                    React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 } },
                        [["name","Full Name"],["email","Email"],["phone","Phone"],["address","Delivery Address"]].map(([k,l]) =>
                            React.createElement("div", { key: k, style: { gridColumn: k === "address" ? "1/-1" : "auto" } },
                                React.createElement("label", { className: "fl" }, l),
                                k === "address"
                                    ? React.createElement("textarea", { "aria-label": l, className: "fi", rows: 2, value: shipping[k], onChange: e => setShipping(Object.assign({}, shipping, { [k]: e.target.value })) })
                                    : React.createElement("input", { "aria-label": l, className: "fi", type: k === "phone" ? "tel" : k === "email" ? "email" : "text", value: shipping[k], onChange: e => setShipping(Object.assign({}, shipping, { [k]: e.target.value })) }),
                                k === "phone" ? React.createElement("p", { className: "sms-consent", style: { fontSize: 14, color: "var(--muted)", margin: "4px 0 0", lineHeight: 1.4 } }, SMS_CONSENT) : null
                            )
                        )
                    ),
                    React.createElement(GiftFields, { gift, setGift })
                ),
                React.createElement(RiderDelivery, { value: rider, onChange: setRider, gift: gift.on, itemsKey: cart.items.map((i) => i.id + ":" + i.qty).join(",") }),
                React.createElement("div", { className: "card", style: { padding: 22 } },
                    React.createElement("h3", { style: { color: "var(--ink)", marginBottom: 16, fontSize: 14, fontWeight: 700 } }, "Choose payment method"),
                    enabled.length === 0 && React.createElement("div", { style: { padding: 20, textAlign: "center", background: "rgba(245,158,11,.08)", border: "1px solid var(--plantain-ink)", borderRadius: 12, color: "var(--plantain-ink)", fontSize: 15 } },
                        "⚠️ Checkout is temporarily unavailable. Please contact us on ",
                        React.createElement("a", { href: "https://wa.me/2348148559017", target: "_blank", rel: "noopener noreferrer", style: { color: "var(--green)", fontWeight: 700 } }, "WhatsApp"),
                        " to complete your order."),
                    ["fiat","crypto","wallet"].map(type => {
                        const ms = enabled.filter(g => g.type === type);
                        if (!ms.length) return null;
                        return React.createElement("div", { key: type, style: { marginBottom: 20 } },
                            React.createElement("div", { style: { fontSize: 14, color: "var(--muted)", fontWeight: 700, marginBottom: 10 } }, type === "fiat" ? "💳 Card, bank or transfer" : type === "crypto" ? "🪙 Stablecoin" : "👛 IQP wallet"),
                            React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(160px,1fr))", gap: 10 } },
                                ms.map(g => React.createElement("button", { key: g.id, type: "button", "aria-pressed": method === g.id, onClick: () => setMethod(g.id), style: { display: "block", width: "100%", textAlign: "left", font: "inherit", color: "inherit", background: "var(--card)", border: `2px solid ${method === g.id ? "var(--green)" : "var(--line)"}`, borderRadius: 14, padding: 14, cursor: "pointer", position: "relative" } },
                                    method === g.id && React.createElement("span", { style: { position: "absolute", top: 10, right: 12, color: "var(--green)", fontWeight: 900 } }, "✓"),
                                    React.createElement("div", { style: { fontSize: 22, marginBottom: 5 } }, g.icon),
                                    React.createElement("div", { style: { fontWeight: 700, fontSize: 15, color: "var(--ink)", marginBottom: 2 } }, g.name),
                                    React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, g.desc)
                                ))
                            )
                        );
                    }),
                    method === "momo" && React.createElement("div", { style: { display: "grid", gap: 8, marginTop: 4 } },
                        React.createElement("label", { htmlFor: "momo-cur", style: { fontWeight: 700, fontSize: 14 } }, "Your mobile money currency"),
                        React.createElement("select", { id: "momo-cur", value: momoCur, onChange: e => setMomoCur(e.target.value), style: { padding: "10px 12px", fontSize: 16, borderRadius: 8, border: "1px solid var(--line)", maxWidth: 320 } },
                            React.createElement("option", { value: "" }, "Choose…"),
                            Object.entries(momoList).map(([c, x]) => React.createElement("option", { key: c, value: c }, x.name + " (" + c + ")"))),
                        momoQuote && React.createElement("p", { role: "status", style: { margin: 0, fontSize: 14 } },
                            "You will pay about ", React.createElement("b", null, momoQuote.currency + " " + Number(momoQuote.amount).toLocaleString()),
                            " for ₦" + Number(momoQuote.naira).toLocaleString() + " (₦" + momoQuote.rate + " per " + momoQuote.currency + ", rate of " + momoQuote.rate_date + ", plus conversion costs). The exact sum is on the Flutterwave page.")))
            ),
            React.createElement("div", null,
                React.createElement("div", { className: "card", style: { padding: 22 } },
                    React.createElement("h3", { style: { color: "var(--ink)", marginBottom: 16, fontSize: 14, fontWeight: 700 } }, "🧾 Order summary"),
                    cart.items.map(item => React.createElement("div", { key: item.id, style: { display: "flex", gap: 12, marginBottom: 14 } },
                        React.createElement("div", { style: { width: 42, height: 42, background: "var(--field)", borderRadius: 8, display: "flex", alignItems: "center", justifyContent: "center", fontSize: 22 } }, item.emoji || "🌿"),
                        React.createElement("div", { style: { flex: 1 } },
                            React.createElement("div", { style: { fontSize: 14, fontWeight: 600, color: "var(--ink)" } }, item.name),
                            React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, item.qty + " " + item.unit)
                        ),
                        React.createElement("div", { style: { fontWeight: 700, fontSize: 15, color: "var(--green)" } }, "₦" + (item.line_total || 0).toLocaleString())
                    )),
                    React.createElement("div", { style: { borderTop: "1px solid var(--line)", marginTop: 8, paddingTop: 14 } },
                        [["Subtotal","₦" + (cart.subtotal || 0).toLocaleString()],
                         !gift.on && rider.sellers.length ? ["IQP Rider delivery", riderNaira(rider.fee)] : ["Delivery", "Arranged by the seller"]].map(([l,v]) =>
                            React.createElement("div", { key: l, style: { display: "flex", justifyContent: "space-between", marginBottom: 8, fontSize: 15, color: "var(--muted)" } },
                                React.createElement("span", null, l), React.createElement("span", null, v)
                            )
                        ),
                        React.createElement("div", { style: { display: "flex", justifyContent: "space-between", fontWeight: 900, fontSize: 17, color: "var(--green)", borderTop: "1px solid var(--line)", paddingTop: 12, marginTop: 4 } },
                            React.createElement("span", null, "Total"), React.createElement("span", null, "₦" + (Math.round(((cart.total || 0) + (!gift.on && rider.sellers.length ? rider.fee : 0)) * 100) / 100).toLocaleString("en-NG", { maximumFractionDigits: 2 }))
                        )
                    ),
                    React.createElement("button", { className: "btn btn-p", style: { width: "100%", marginTop: 14, padding: "14px 0", fontSize: 15 }, onClick: placeOrder, disabled: paying }, paying ? "Processing…" : tr("Place Order & Pay") + " →")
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
        const r = await getLatestPrices();
        if (r && r.data && r.data.success) setRows(r.data.data || []);
    } catch (_) {} })(); }, []);
    if (!rows.length) return null;
    return React.createElement("div", { className: "card", style: { padding: 24, marginBottom: 32 } },
        React.createElement("h2", { style: { fontSize: 18, fontWeight: 800, color: "var(--ink)", marginBottom: 20 } }, "📊 Market prices"),
        React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(165px,1fr))", gap: 12 } }, rows.map(m => {
            const up = m.trend === "up", change = Number(m.change || m.change_amt || 0);
            const day = m.recorded_at ? new Date(String(m.recorded_at).replace(" ", "T")).toLocaleDateString("en-NG", { day: "numeric", month: "short" }) : "";
            return React.createElement("div", { key: m.crop, className: m.stale ? "stale" : "", style: { background: "var(--field)", borderRadius: 14, padding: 14, opacity: m.stale ? 0.6 : 1, border: `1px solid ${up ? "var(--line)" : "var(--pepper-tint)"}` } },
                React.createElement("div", { style: { fontWeight: 700, color: "var(--ink)", marginBottom: 4 } }, m.crop),
                React.createElement("div", { style: { fontSize: 20, fontWeight: 800, color: "var(--ink)" } }, "₦" + Number(m.price).toLocaleString()),
                change ? React.createElement("span", { style: { color: up ? "var(--green)" : "var(--pepper)", fontWeight: 700 } }, (up ? "▲ " : "▼ ") + "₦" + Math.abs(change).toLocaleString()) : null,
                m.volume ? React.createElement("div", { style: { color: "var(--muted)", fontSize: 14, marginTop: 4 } }, "Vol: " + m.volume) : null,
                React.createElement("div", { style: { color: "var(--muted)", fontSize: 14, marginTop: 4 } }, (m.stale ? "last updated " : "") + day + (m.source ? " · " + m.source : "")));
        })));
};
const LiveMarketTicker = () => {
    const [rows, setRows] = React.useState([]);
    const [meta, setMeta] = React.useState({ fresh: false, stale: false, newest_at: null });
    const load = React.useCallback(async () => {
        try {
            const r = await getLatestPrices();
            if (r && r.data && r.data.success) { setRows(r.data.data || []); setMeta({ fresh: r.data.fresh, stale: r.data.stale, newest_at: r.data.newest_at }); }
        } catch (_) {}
    }, []);
    React.useEffect(() => { load(); const t = setInterval(load, 60000); return () => clearInterval(t); }, [load]);
    if (!rows.length) return null;
    const fmt = (n) => "₦" + Number(n).toLocaleString();
    const doubled = rows.concat(rows); // seamless loop
    const dotClass = meta.fresh ? "mkt-live" : "mkt-delayed";
    const label = meta.fresh ? "TODAY" : (meta.stale ? "DELAYED" : "RECENT");   // v15.27: monthly figures checked daily are not "live"
    const when = meta.newest_at ? new Date(meta.newest_at).toLocaleString("en-NG", { day: "numeric", month: "short", hour: "2-digit", minute: "2-digit" }) : "";
    return React.createElement("div", null,
        React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 8, padding: "6px 20px 0", fontSize: 14, color: "var(--muted)" } },
            React.createElement("span", { className: "mkt-dot " + dotClass }),
            React.createElement("span", { style: { fontWeight: 700, color: meta.fresh ? "var(--green)" : "var(--plantain-ink)" } }, label),
            React.createElement("span", null, "Market prices · World Bank, WFP and IQP checks" + (when ? " · checked " + when : "")),
            meta.stale && React.createElement("span", { style: { color: "var(--plantain-ink)" } }, "· prices may be outdated")),
        React.createElement("div", { className: "mkt-ticker" },
            React.createElement("div", { className: "mkt-track" },
                doubled.map((r, i) => {
                    const cls = r.trend === "up" ? "mkt-up" : r.trend === "down" ? "mkt-down" : "mkt-flat";
                    const arrow = r.trend === "up" ? "▲" : r.trend === "down" ? "▼" : "―";
                    return React.createElement("span", { key: i, className: "mkt-item" },
                        React.createElement("strong", { style: { color: "var(--board-ink)" } }, r.crop),
                        React.createElement("span", null, fmt(r.price) + "/" + (r.per || "kg")),
                        r.change ? React.createElement("span", { className: cls }, arrow + " " + fmt(Math.abs(r.change))) : null,
                        r.volume ? React.createElement("span", { style: { color: "var(--muted)", fontSize: 14 } }, "· " + r.volume) : null);
                }))));
};

const Footer = ({ setNav }) => {
    const cols = [
        { title: "Buy", links: [["shop", "Browse produce"], ["marketplace", "Bulk buying (RFQ)"], ["tracking", "Track an order"], ["haulage", "Haulage board"], ["cart", "Cart and checkout"]] },
        { title: "Sell", links: [["register", "Create a seller account"], ["dashboard", "Seller dashboard"], ["export", "Export hub"]] },
        { title: "Company", links: [["features", "All features"], ["journey", "Our story"], ["blog", "Blog"], ["contact", "Contact and help"], ["ai", "IQP assistant"]] },
        { title: "Legal", links: [["faq", "Questions and answers"], ["prices", "Market prices"], ["terms", "Terms and conditions"], ["privacy", "Privacy policy"]] },
    ];
    const socials = [{ n: "Instagram", h: BRAND.igUrl, bg: "#C13584", svg: "instagram" }, { n: "WhatsApp", h: `https://wa.me/${BRAND.whatsapp}`, bg: "#075E54", svg: "whatsapp" }, { n: "Telegram", h: BRAND.telegram, bg: "#229ED9", svg: "telegram" }, { n: "TikTok", h: BRAND.tiktok, bg: "#010101", svg: "tiktok" }, { n: "YouTube", h: BRAND.youtube, bg: "#ff0000", svg: "youtube" }];
    return React.createElement("footer", { style: { borderTop: "1px solid var(--line)", padding: "36px 0 28px", marginTop: 48, background: "var(--field)" } },
        React.createElement("div", { className: "wrapx" },
            React.createElement("div", { className: "foot-grid", style: { display: "grid", gridTemplateColumns: "1.4fr repeat(4,1fr)", gap: 24, marginBottom: 24 } },
                React.createElement("div", null,
                    React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 10, marginBottom: 10 } }, React.createElement(Logo, { size: 32 }), React.createElement("span", { style: { fontFamily: "var(--display)", color: "var(--green)", fontSize: 17 } }, "IQP Farms")),
                    React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", maxWidth: "34ch" } }, "Farm produce marketplace from Ibadan, Oyo State, with escrow-protected payments."),
                    React.createElement("div", { style: { marginTop: 10 } }, React.createElement(LangPicker, null)),
                    Object.keys(((window.__iqpSettings || {}).currencies) || {}).length ? React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14, color: "var(--muted)", marginTop: 10, maxWidth: 240 } }, "Show prices also in",
                        React.createElement("select", { value: displayCurrency(), onChange: e => { try { localStorage.setItem("iqp.cur", e.target.value); } catch (_) {} window.location.reload(); }, style: { padding: "8px", borderRadius: 8, fontSize: 15 } },
                            React.createElement("option", { value: "NGN" }, "Naira only"),
                            Object.entries(window.__iqpSettings.currencies).map(([c, x]) => React.createElement("option", { key: c, value: c }, x.name + " (" + c + ")"))),
                        React.createElement("span", { style: { fontSize: 14 } }, "A guide only: you always pay in naira.")) : null,
                    React.createElement("div", { style: { display: "flex", gap: 8, marginTop: 12, flexWrap: "wrap" } }, socials.map(x => React.createElement("a", { key: x.n, href: x.h, target: "_blank", rel: "noopener noreferrer", "aria-label": x.n, style: { width: 40, height: 40, background: x.bg, borderRadius: 9, display: "flex", alignItems: "center", justifyContent: "center" } }, React.createElement(SocialIcon, { name: x.svg }))))),
                cols.map(c => React.createElement("nav", { key: c.title, "aria-label": c.title }, React.createElement("h2", { style: { fontFamily: "var(--body)", fontWeight: 800, fontSize: 15, marginBottom: 8 } }, c.title),
                    c.links.map(([n, l]) => React.createElement("button", { key: l, onClick: () => { setNav(n); window.scrollTo(0, 0); }, style: { background: "none", border: 0, color: "var(--muted)", fontSize: 15, display: "block", minHeight: 36, cursor: "pointer", textAlign: "left", fontFamily: "inherit", padding: 0 } }, l))))),
            React.createElement("p", { style: { borderTop: "1px solid var(--line)", paddingTop: 14, fontSize: 14, color: "var(--muted)" } }, "© " + new Date().getFullYear() + " IQP Farms Limited · Ibadan, Nigeria")));
};

