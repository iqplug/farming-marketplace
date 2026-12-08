// ── v12: auctions on the product page, and the seller's "Auctions & live" tab ──────────
const fmtLeft = (s) => s <= 0 ? "ended" : s >= 86400 ? Math.floor(s / 86400) + "d " + Math.floor(s % 86400 / 3600) + "h" : s >= 3600 ? Math.floor(s / 3600) + "h " + Math.floor(s % 3600 / 60) + "m" : Math.floor(s / 60) + ":" + String(s % 60).padStart(2, "0");
const fmtWhen = (d) => { const t = new Date(String(d).replace(" ", "T")); return isNaN(t) ? d : t.toLocaleString("en-GB", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit" }); };
const AuctionBox = ({ p, setNav }) => {
    const [a, setA] = React.useState(null); const [amt, setAmt] = React.useState(""); const [msg, setMsg] = React.useState(""); const [left, setLeft] = React.useState(0);
    const load = async () => { try { const { data } = await getJsonEndpoint("api/auctions.php", { action: "product", product_id: p.id }); const x = (data && data.auction) || null; setA(x); if (x) setLeft(x.seconds_left); } catch (_) {} };
    React.useEffect(() => { load(); const poll = setInterval(load, 8000); const tick = setInterval(() => setLeft((s) => Math.max(0, s - 1)), 1000); return () => { clearInterval(poll); clearInterval(tick); }; }, [p.id]);
    if (!a) return null;
    const bid = async () => {
        const { res, data } = await postJsonEndpoint("api/auctions.php", { action: "bid", id: a.id, amount: amt || a.min_next });
        if (res.status === 401) { setNav("login"); return; }
        setMsg((data && data.message) || "Could not bid."); if (data && data.success) { setAmt(""); load(); }
    };
    const unit = a.unit || p.unit || "unit";
    return React.createElement("section", { className: "card", style: { padding: 18, margin: "0 0 16px", border: "2px solid var(--plantain, #c58a1b)" }, "aria-label": "Auction" },
        React.createElement("h2", { style: { fontSize: 18, margin: "0 0 4px" } }, "🔨 Auction: " + a.qty.toLocaleString() + " " + unit + " lot"),
        React.createElement("p", { style: { margin: "0 0 6px", fontSize: 14 } },
            (a.top !== null ? "Top bid ₦" + a.top.toLocaleString() + " per " + unit + " (" + a.bids + " bid" + (a.bids === 1 ? "" : "s") + ")" : "No bids yet. Starts at ₦" + a.start_price.toLocaleString() + " per " + unit) +
            " · ends in " + fmtLeft(left)),
        React.createElement("p", { style: { margin: "0 0 10px", fontSize: 14, color: "var(--muted)" } }, "Bids are per " + unit + ". The winner gets an order for the whole lot to pay into escrow. A bid in the last 2 minutes adds 2 minutes."),
        a.you_lead ? React.createElement("p", { style: { fontWeight: 700, margin: "0 0 8px", color: "var(--green-dark)" } }, "You are the top bidder.") : null,
        left > 0 ? React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", alignItems: "flex-end" } },
            React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14 } }, "Your bid (₦ per " + unit + ", at least " + a.min_next.toLocaleString() + ")",
                React.createElement("input", { className: "fi", inputMode: "decimal", placeholder: String(a.min_next), value: amt, onChange: (e) => setAmt(e.target.value), style: { width: 160 } })),
            React.createElement("button", { className: "btn btn-p", onClick: bid }, "Place bid")) : React.createElement("p", null, "Bidding has closed."),
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: "8px 0 0" } }, msg) : null);
};
const SellerAuctions = () => {
    const [d, setD] = React.useState(null); const [prods, setProds] = React.useState([]); const [msg, setMsg] = React.useState("");
    const [f, setF] = React.useState({ product_id: "", qty: "", start_price: "", min_step: "50", ends_at: "" });
    const [lv, setLv] = React.useState({ note: "", product_id: "", video_url: "", minutes: "60" });
    const load = async () => {
        const [{ data }, pr] = await Promise.all([getJsonEndpoint("api/auctions.php", { action: "mine" }), getJsonEndpoint("api/seller_products.php", { action: "mine" })]);
        setD(data && data.success ? data : { auctions: [], live: null, has_stall: false }); setProds(((pr.data && pr.data.products) || []).filter((x) => x.status === "active"));
    };
    React.useEffect(() => { load(); }, []);
    const act = async (body) => { const { data } = await postJsonEndpoint("api/auctions.php", body); setMsg((data && data.message) || "Could not save."); if (data && data.success) load(); };
    if (!d) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    const inp = { padding: "10px 12px", fontSize: 16, border: "1px solid var(--line)", borderRadius: 8 };
    const lab = (label, el) => React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14, fontWeight: 600 } }, label, el);
    const input = (o, set, k, props) => React.createElement("input", Object.assign({ value: o[k], onChange: (e) => set(Object.assign({}, o, { [k]: e.target.value })), style: inp }, props || {}));
    const pick = (o, set, req) => React.createElement("select", { value: o.product_id, required: req, onChange: (e) => set(Object.assign({}, o, { product_id: e.target.value })), style: inp },
        React.createElement("option", { value: "" }, req ? "Choose a live listing" : "None"), prods.map((p) => React.createElement("option", { key: p.id, value: p.id }, p.name + " (₦" + Number(p.price).toLocaleString() + ", " + p.stock + " in stock)")));
    const st = { open: "Running", closing: "Closing", sold: "Sold", unsold: "Not sold", cancelled: "Cancelled" };
    return React.createElement("div", { style: { display: "grid", gap: 16 } },
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: 0 } }, msg) : null,
        React.createElement("form", { className: "card", style: { padding: 22, display: "grid", gap: 12, maxWidth: 520 }, "aria-label": "Go live",
                onSubmit: (e) => { e.preventDefault(); act(Object.assign({ action: "live_start" }, lv)); } },
            React.createElement("h3", { style: { margin: 0 } }, d.live ? "🔴 You are live" : "Go live at your stall"),
            !d.has_stall ? React.createElement("p", { style: { margin: 0, fontSize: 14 } }, "You need a Farm World stall to go live. Rent one in Farm World first.") :
            d.live ? React.createElement(React.Fragment, null,
                React.createElement("p", { style: { margin: 0 } }, d.live.note + " · until " + fmtWhen(d.live.ends_at)),
                React.createElement("button", { className: "btn", type: "button", onClick: () => act({ action: "live_stop" }) }, "Stop")) :
            React.createElement(React.Fragment, null,
                React.createElement("p", { style: { margin: 0, fontSize: 14, color: "var(--muted)" } }, "Farm World shows visitors in your city that you are live, with your note and your video link (YouTube, Facebook, Instagram or TikTok)."),
                lab("What are you showing?", input(lv, setLv, "note", { maxLength: 160, required: true, placeholder: "Fresh yams, ask me anything" })),
                lab("Product (optional)", pick(lv, setLv, false)),
                lab("Live video link (optional)", input(lv, setLv, "video_url", { type: "url", placeholder: "https://www.youtube.com/live/…" })),
                lab("For how long", React.createElement("select", { value: lv.minutes, onChange: (e) => setLv(Object.assign({}, lv, { minutes: e.target.value })), style: inp },
                    [["30", "30 minutes"], ["60", "1 hour"], ["120", "2 hours"], ["180", "3 hours"]].map(([v, l]) => React.createElement("option", { key: v, value: v }, l)))),
                React.createElement("button", { className: "btn btn-p", type: "submit" }, "Go live"))),
        React.createElement("form", { className: "card", style: { padding: 22, display: "grid", gap: 12, maxWidth: 520 }, "aria-label": "Start an auction",
                onSubmit: (e) => { e.preventDefault(); const t = new Date(f.ends_at); act(Object.assign({ action: "create" }, f, { ends_at: isNaN(t) ? f.ends_at : t.toISOString() })); } },
            React.createElement("h3", { style: { margin: 0 } }, "Start an auction"),
            React.createElement("p", { style: { margin: 0, fontSize: 14, color: "var(--muted)" } }, "Buyers bid per unit for a lot. When it ends the top bidder gets an order for the whole lot to pay into escrow. You can cancel only before the first bid."),
            lab("Product", pick(f, setF, true)),
            lab("Lot size (units)", input(f, setF, "qty", { type: "number", min: 1, required: true })),
            lab("Start price (₦ per unit)", input(f, setF, "start_price", { inputMode: "decimal", required: true })),
            lab("Smallest raise (₦)", input(f, setF, "min_step", { inputMode: "decimal", required: true })),
            lab("Ends", input(f, setF, "ends_at", { type: "datetime-local", required: true })),
            React.createElement("button", { className: "btn btn-p", type: "submit" }, "Start auction")),
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h3", { style: { marginTop: 0 } }, "Your auctions"),
            !d.auctions.length ? React.createElement("p", { style: { color: "var(--muted)" } }, "None yet.") :
            d.auctions.map((a) => React.createElement("div", { key: a.id, style: { borderTop: "1px solid var(--line)", padding: "10px 0", display: "flex", gap: 10, flexWrap: "wrap", alignItems: "center" } },
                React.createElement("b", null, a.product), React.createElement("span", null, a.qty + " " + a.unit),
                React.createElement("span", null, a.top !== null ? "top ₦" + a.top.toLocaleString() + " (" + a.bids + " bids)" : "no bids"),
                React.createElement("span", { style: { fontWeight: 600 } }, st[a.status] || a.status), a.status === "open" ? React.createElement("span", null, "ends " + fmtWhen(a.ends_at)) : null,
                a.order_ref ? React.createElement("span", null, "order " + a.order_ref) : null,
                a.status === "open" && !a.bids ? React.createElement("button", { className: "btn", onClick: () => act({ action: "cancel", id: a.id }) }, "Cancel") : null))));
};
