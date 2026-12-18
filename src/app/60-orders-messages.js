// ── ORDER DETAIL & TRACKING PAGE ──────────────────────────────
const buildOrderEvents = (o) => {
    const paid = (o.payment_status || "").toLowerCase() === "paid";
    const st = (o.status || "pending").toLowerCase();
    const rank = { pending: 0, processing: 1, shipped: 2, delivered: 3, cancelled: -1 }[st] !== undefined ? { pending: 0, processing: 1, shipped: 2, delivered: 3, cancelled: -1 }[st] : 0;
    const when = o.created_at ? new Date(o.created_at).toLocaleString("en-NG", { month: "short", day: "numeric", hour: "2-digit", minute: "2-digit" }) : "";
    if (st === "cancelled") return [
        { status: "Order Placed", icon: "📝", done: true, time: when, desc: "Your order was received." },
        { status: "Cancelled", icon: "❌", done: true, time: "", desc: "This order was cancelled." },
    ];
    return [
        { status: "Order Placed", icon: "📝", done: true, time: when, desc: "Your order was received and confirmed." },
        { status: "Payment", icon: "💳", done: paid, time: "", desc: paid ? "Payment verified and held in escrow." : "Waiting for payment. Finish checkout to place the order." },
        { status: "Processing", icon: "⚙️", done: paid && rank >= 1, time: "", desc: (paid && rank >= 1) ? "Seller is preparing your order for dispatch." : "Starts after payment confirmation." },
        { status: "Shipped", icon: "🚚", done: rank >= 2, time: "", desc: rank >= 2 ? (o.tracking ? "Dispatched. Tracking: " + o.tracking : "Dispatched to your delivery address.") : "Awaiting dispatch." },
        { status: "Delivered", icon: "🏠", done: rank >= 3, time: "", desc: rank >= 3 ? "Delivered. Escrow released to seller." : "Delivery pending confirmation." },
    ];
};

const OrderDetailPage = ({ user, setNav, orderId }) => {
    const [trackRef, setTrackRef] = React.useState("");
    const [trackData, setTrackData] = React.useState(null);
    const [tracked, setTracked] = React.useState(false);
    const [order, setOrder] = React.useState(null);
    const urlRef = (typeof window !== "undefined" && new URLSearchParams(window.location.search).get("ref")) || null;
    const savedRef = (typeof window !== "undefined" && localStorage.getItem("iqp_last_order")) || null;
    const effRef = orderId || urlRef || savedRef;
    const [loadState, setLoadState] = React.useState(user && effRef ? "loading" : "none");
    const [problem, setProblem] = React.useState(null);   // null = closed, string = reason being typed
    const loadOrder = React.useCallback(async () => {
        if (!user || !effRef) { setLoadState("none"); return; }
        try {
            const { data } = await postJsonEndpoint("api/marketplace.php", { action: "order", ref: effRef });
            if (data && data.success && data.order) { setOrder(data.order); setLoadState("ok"); try { localStorage.setItem("iqp_last_order", data.order.order_ref || effRef); } catch (_) {} }
            else { setLoadState("missing"); if (!orderId && !urlRef) { try { localStorage.removeItem("iqp_last_order"); } catch (_) {} } }
        } catch (_) { setLoadState("missing"); }
    }, [user, effRef]);
    React.useEffect(() => { loadOrder(); }, [loadOrder]);
    const norm = order ? Object.assign({}, order, {
        id: order.order_ref || order.id,
        product: (order.items && order.items.length) ? (order.items[0].product_name + (order.items.length > 1 ? " +" + (order.items.length - 1) + " more" : "")) : "—",
        qty: (order.items && order.items.length) ? order.items.map(it => it.qty + " " + (it.unit || "")).join(", ") : "",
        date: order.created_at ? new Date(order.created_at).toLocaleDateString("en-NG", { day: "numeric", month: "short", year: "numeric" }) : "",
    }) : null;
    const display = norm || {
        id: effRef || "—",
        product: effRef ? "Loading…" : "No order selected. Finish a checkout, or enter an order reference below.",
        qty: "",
        total: 0,
        status: "processing",
        payment_status: "unpaid",
        date: "",
    };
    const events = buildOrderEvents(display);
    const pct = Math.round((events.filter(e=>e.done).length / events.length)*100);
    const payFlag = (typeof window !== "undefined" && new URLSearchParams(window.location.search).get("pay")) || "";
    const [payMsg, setPayMsg] = React.useState(payFlag === "paid" ? "✅ Payment confirmed. Funds are held in escrow until you confirm delivery." : payFlag === "failed" ? "The payment did not go through. You can try again below." : payFlag ? "We are confirming your payment. This page will show it as paid once the gateway confirms." : "");
    const [payBusy, setPayBusy] = React.useState(false);
    const cancelledOrder = !!order && ["cancelled","refunded"].includes(String(order.status || "").toLowerCase());
    const unpaid = !!order && !cancelledOrder && String(order.payment_status || "").toLowerCase() === "unpaid";
    const momoList = ((window.__iqpSettings || {}).mobile_money) || {};
    const [momoCur, setMomoCur] = React.useState("");
    const payWith = async (g) => { if (g === "momo" && !momoCur) { setPayMsg("Choose your mobile money currency first."); return; } setPayBusy(true); setPayMsg(""); try { const r = await startOrderPayment(order.order_ref, g, g === "momo" ? momoCur : "NGN"); if (r.paid) { setPayMsg("✅ " + (r.message || "Paid.")); loadOrder(); } else if (r.error) setPayMsg(r.error); } catch (_) { setPayMsg("Payment could not start. Please try again."); } finally { setPayBusy(false); } };

    if (!order) return React.createElement("div", { className: "afade", style: { maxWidth: 580, margin: "0 auto" } },
        React.createElement(SH, { title: "📦 Your order", sub: loadState === "loading" ? "Loading…" : "" }),
        React.createElement("div", { className: "card", style: { padding: 24 } },
            loadState === "loading" ? React.createElement("p", null, "Loading your order…")
            : React.createElement(React.Fragment, null,
                React.createElement("p", { style: { marginBottom: 14 } }, !user ? "Sign in to see your orders, or track one by its reference." : loadState === "missing" ? "We could not find that order on your account." : "No order is open. Pick one from your orders, or track one by its reference."),
                React.createElement("div", { style: { display: "flex", gap: 10, flexWrap: "wrap" } },
                    user ? React.createElement("button", { className: "btn btn-p", onClick: () => { window.location.href = "/dashboard#orders"; } }, "My orders") : React.createElement("button", { className: "btn btn-p", onClick: () => setNav("login") }, "Sign in"),
                    React.createElement("button", { className: "btn btn-g", onClick: () => setNav("tracking") }, "Track by reference")))));
    return React.createElement("div", {className:"afade", style:{maxWidth:820,margin:"0 auto"}},
        React.createElement(SH, {title:"📦 Order Details & Tracking",
            sub:(display.order_ref || display.id)+" · "+(display.date || ""),
            action:React.createElement("button",{className:"btn btn-g btn-sm",onClick:()=>setNav("dashboard")},"← My Dashboard")}),
        payMsg && React.createElement("div",{className:"card",style:{padding:14,marginBottom:16,borderColor:"var(--green)",color:"var(--ink)"}},payMsg),
        user && order && order.order_ref && (order.status === "delivered") && React.createElement(ToReview, { orderRef: order.order_ref }),
        cancelledOrder && React.createElement("div",{className:"card",style:{padding:18,marginBottom:20}}, String(order.status).toLowerCase()==="refunded" ? "This order was refunded." : "This order was cancelled" + (order.payment_status==="unpaid" ? " because it was not paid within 24 hours. Your items went back on sale; place a new order to buy them." : ".")),
        unpaid && React.createElement("div",{className:"card",style:{padding:18,marginBottom:20,borderColor:"var(--plantain)"}},
            React.createElement("div",{style:{fontWeight:800,color:"var(--plantain-ink)",marginBottom:8}},"💳 Pay ₦"+Number(order.total||0).toLocaleString()+" to start processing"),
            React.createElement("div",{style:{fontSize: 14,color:"var(--green-dark)",marginBottom:12}},"Card, bank transfer and USSD open Paystack or Flutterwave's secure page. Your money is held in escrow until delivery."),
            React.createElement("div",{style:{display:"flex",gap:8,flexWrap:"wrap"}},
                [["paystack","💳 Paystack"],["flutterwave","🦋 Flutterwave"],["wallet","👛 IQP Wallet"]].map(([g,l])=>React.createElement("button",{key:g,className:"btn "+(g==="paystack"?"btn-p":"btn-g"),disabled:payBusy,onClick:()=>payWith(g)},l)),
                Object.keys(momoList).length ? React.createElement("span",{style:{display:"inline-flex",gap:6,alignItems:"center"}},
                    React.createElement("select",{"aria-label":"Mobile money currency",value:momoCur,onChange:e=>setMomoCur(e.target.value),style:{padding:"8px",borderRadius:8}},
                        React.createElement("option",{value:""},"Mobile money: currency"),
                        Object.entries(momoList).map(([c,x])=>React.createElement("option",{key:c,value:c},x.name+" ("+c+")"))),
                    React.createElement("button",{className:"btn btn-g",disabled:payBusy,onClick:()=>payWith("momo")},"📱 Mobile money")) : null),
            ((window.__iqpSettings || {}).gateways || {}).forgelayer === true ? React.createElement(CryptoPay,{order,onPaid:()=>{setPayMsg("✅ Payment confirmed. Funds are held in escrow until you confirm delivery.");loadOrder();}}) : null),

        user && order && order.order_ref && order.viewer_is_buyer === true && React.createElement(GiftPay, { order }),
        user && order && order.order_ref && React.createElement(OrderRiderPanel, { orderRef: order.order_ref, isBuyer: !!order.viewer_is_buyer }),
        user && order && order.order_ref && React.createElement(OrderCollectPanel, { orderRef: order.order_ref }),
        user && order && order.order_ref && React.createElement(HandoverBox, { order, onDone: loadOrder }),
        user && order && order.order_ref && React.createElement(QualityBox, { order, user }),
        user && order && order.order_ref && String(order.payment_status) === "paid" && React.createElement(SaveBasket, { order }),
        user && order && order.order_ref && React.createElement(OrderPartnerBox, { order, isBuyer: order.viewer_is_buyer === true }),
        // Progress bar
        React.createElement("div",{className:"card",style:{padding:22,marginBottom:20}},
            React.createElement("div",{style:{display:"flex",justifyContent:"space-between",marginBottom:12,alignItems:"center"}},
                React.createElement("span",{style:{fontSize:14,fontWeight:700,color:"var(--ink)"}},"Shipment Progress"),
                React.createElement("span",{style:{fontSize:14,fontWeight:800,color:"var(--green)"}},pct+"%")
            ),
            React.createElement("div",{style:{background:"var(--field)",borderRadius:8,height:12,overflow:"hidden",border:"1px solid var(--line)",marginBottom:20}},
                React.createElement("div",{style:{background:"linear-gradient(90deg,var(--green),var(--green))",height:"100%",width:pct+"%",borderRadius:8,transition:"width 1s ease"}})
            ),
            React.createElement("div",{style:{position:"relative",paddingLeft:28}},
                React.createElement("div",{style:{position:"absolute",left:9,top:0,bottom:0,width:2,background:"var(--line)",zIndex:0}}),
                events.map((ev,i)=>React.createElement("div",{key:i,style:{display:"flex",alignItems:"flex-start",gap:14,marginBottom:i<events.length-1?20:0,position:"relative",zIndex:1}},
                    React.createElement("div",{style:{width:20,height:20,borderRadius:"50%",background:ev.done?"var(--green)":"var(--field)",border:`2px solid ${ev.done?"var(--green)":"var(--line)"}`,display:"flex",alignItems:"center",justifyContent:"center",fontSize: 13,flexShrink:0,marginLeft:-9}},
                        ev.done?"✓":""
                    ),
                    React.createElement("div",{style:{flex:1,paddingTop:1}},
                        React.createElement("div",{style:{display:"flex",alignItems:"center",gap:8,marginBottom:3}},
                            React.createElement("span",{style:{fontSize:14}},ev.icon),
                            React.createElement("span",{style:{fontSize: 15,fontWeight:700,color:ev.done?"var(--ink)":"var(--muted)"}},ev.status),
                            ev.done&&React.createElement(Pill,{label:"Done",cls:"bg",size:10})
                        ),
                        React.createElement("div",{style:{fontSize: 14,color:"var(--muted)",marginBottom:2}},ev.time),
                        React.createElement("div",{style:{fontSize: 14,color:ev.done?"var(--green-dark)":"var(--muted)",lineHeight:1.5}},ev.desc)
                    )
                ))
            )
        ),

        // Order summary + tracking
        React.createElement("div",{style:{display:"grid",gridTemplateColumns:"1fr 1fr",gap:18},className:"gr2"},
            React.createElement("div",null,
                React.createElement("div",{className:"card",style:{padding:20,marginBottom:16}},
                    React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"🧾 Order summary"),
                    [["Product",display.product],["Quantity",display.qty],["Total","₦"+(display.total||0).toLocaleString()],["Payment",display.payment_status||"pending"],["Status",display.status||"processing"],["Order Date",display.date||""]].map(([l,v])=>React.createElement(InfoRow,{key:l,l,v}))
                ),
                React.createElement("div",{className:"card",style:{padding:20}},
                    React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"🚚 Shipping details"),
                    [["Buyer",display.buyer_name||user?.name||""],["Reference",display.order_ref||display.id||""]].map(([l,v])=>React.createElement(InfoRow,{key:l,l,v})),
                    
                )
            ),
            React.createElement("div",null,
                // Guest tracking
                React.createElement("div",{className:"card",style:{padding:20,marginBottom:16}},
                    React.createElement("h3",{style:{color:"var(--ink)",marginBottom:6,fontSize:14,fontWeight:700}},"🔍 Track any order"),
                    React.createElement("p",{style:{fontSize: 14,color:"var(--muted)",marginBottom:14}},"Enter your order reference or tracking number"),
                    React.createElement("div",{style:{display:"flex",gap:10}},
                        React.createElement("input",{ "aria-label": "IQP-2026-XXXX or MLS-XXXX",className:"fi",placeholder:"IQP-2026-XXXX or MLS-XXXX",value:trackRef,onChange:e=>setTrackRef(e.target.value),style:{flex:1}}),
                        React.createElement("button",{className:"btn btn-p btn-sm",onClick:async()=>{if(!trackRef.trim()){window.__iqpToast("Type an order reference first, for example IQP-B92AC1DF.","warn");return;}setTracked(true);setTrackData(null);try{const r=await postJsonEndpoint("api/marketplace.php",{action:"order",ref:trackRef.trim()});if(r&&r.data&&r.data.success&&r.data.order){const o=r.data.order;setTrackData({ref:o.order_ref||trackRef,status:o.status||"pending",payment:o.payment_status||"unpaid",total:o.total||0});}}catch(_){}}},"Track")
                    ),
                    tracked&&React.createElement("div",{style:{marginTop:14,background:"rgba(18,99,58,.06)",border:"1px solid var(--line)",borderRadius:10,padding:12,fontSize: 14,color:"var(--green-dark)",lineHeight:1.7}},
                        (trackData ? ("✅ Found: " + trackData.ref + " · Status: " + trackData.status + " · Payment: " + trackData.payment + " · Total: ₦" + Number(trackData.total || 0).toLocaleString()) : "❌ No order found for \"" + trackRef + "\" — check the reference.")
                    )
                ),
                // Escrow status
                React.createElement("div",{className:"card",style:{padding:20,marginBottom:16}},
                    React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"🔒 Escrow status"),
                    React.createElement("div",{style:{textAlign:"center",padding:"20px 0"}},
                        React.createElement("div",{style:{fontSize:48,marginBottom:8}},"🔒"),
                        React.createElement("div",{style:{fontSize:20,fontWeight:900,color:"var(--plantain-ink)"}},"₦"+Number(display.total||0).toLocaleString()),
                        React.createElement("div",{style:{color:"var(--muted)",fontSize: 14,marginBottom:12}},"Held in escrow · Releases on delivery confirmation"),
                        React.createElement("div",{style:{display:"flex",gap:8,justifyContent:"center"}},
                            React.createElement("button", { className:"btn btn-p btn-sm", onClick: async () => {
                                const r0 = effRef || (display && display.order_ref);
                                if (!r0) { window.__iqpToast("Open a real order to confirm delivery","info"); return; }
                                if (!(display && display.payment_status === "paid")) { window.__iqpToast("Delivery confirmation unlocks after payment","warn"); return; }
                                try {
                                    const r = await postJsonEndpoint("api/orders.php", { action: "confirm_delivery", ref: r0 });
                                    if (r && r.data && r.data.success) { window.__iqpToast("✅ " + r.data.message); if (typeof loadOrder === "function") loadOrder(); }
                                    else window.__iqpToast((r && r.data && r.data.message) || "Could not confirm","warn");
                                } catch (_) { window.__iqpToast("Network error. Try again.","warn"); }
                            } }, "✅ " + tr("Confirm delivery")),
                            order.viewer_is_buyer === true && String(order.payment_status) === "paid" ? React.createElement("button", { className:"btn btn-danger btn-sm", "aria-expanded": problem !== null, onClick: () => setProblem(problem === null ? "" : null) }, "⚖️ Report a problem") : null
                        ),
                        problem !== null && React.createElement("div", { style: { marginTop: 12, textAlign: "left" } },
                            React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14 } }, "What went wrong? The payment stays in escrow while IQP staff look at it with you and the seller.",
                                React.createElement("textarea", { className: "fi", rows: 3, maxLength: 2000, value: problem, onChange: e => setProblem(e.target.value) })),
                            React.createElement("button", { className: "btn btn-danger btn-sm", style: { marginTop: 8 }, onClick: async () => {
                                if (problem.trim().length < 10) { window.__iqpToast("Say what went wrong (at least 10 characters).", "warn"); return; }
                                try {
                                    const r = await postJsonEndpoint("api/trade.php", { action: "report", ref: order.order_ref, reason: problem.trim() });
                                    if (r && r.data && r.data.success) { window.__iqpToast(r.data.message); setProblem(null); loadOrder(); }
                                    else window.__iqpToast((r && r.data && r.data.message) || "Could not send the report.", "warn");
                                } catch (_) { window.__iqpToast("Network error. Try again.", "warn"); }
                            } }, "Send the report"))
                    )
                ),
                // WhatsApp update
                React.createElement("div",{className:"card",style:{padding:20}},
                    React.createElement("h3",{style:{color:"var(--ink)",marginBottom:10,fontSize:14,fontWeight:700}},"📱 Get updates"),
                    React.createElement("p",{style:{fontSize: 14,color:"var(--muted)",marginBottom:14}},"Receive shipment updates via WhatsApp or Telegram"),
                    React.createElement("div",{style:{display:"flex",gap:8}},
                        React.createElement("a",{href:"https://wa.me/2348148559017?text=Track+order+"+display.id,target:"_blank",rel:"noopener noreferrer",className:"btn btn-sm",style:{background:"#075E54",color:"#fff",flex:1,fontSize:14}},"📱 WhatsApp"),
                        React.createElement("a",{href:"https://t.me/iqplug_bot",target:"_blank",rel:"noopener noreferrer",className:"btn btn-sm",style:{background:"#1A6FA0",color:"#fff",flex:1}},"✈️ Telegram")
                    )
                )
            )
        )
    );
};

// ── NOTIFICATIONS CENTER ────────────────────────────────────
const MessagesPage = ({ user, setNav }) => {
    const [threads, setThreads] = React.useState([]);
    const [active, setActive] = React.useState(null);
    const [msgs, setMsgs] = React.useState([]);
    const [text, setText] = React.useState("");
    const [file, setFile] = React.useState(null);
    const [sending, setSending] = React.useState(false);
    const lastId = React.useRef(0);
    const loadThreads = React.useCallback(async () => {
        try { const r = await getJsonEndpoint("api/messages.php", { action: "threads" }); if (r && r.data && r.data.success) setThreads(r.data.threads || []); } catch (_) {}
    }, []);
    const loadThread = React.useCallback(async (tid, reset) => {
        try {
            const after = reset ? 0 : lastId.current;
            const r = await getJsonEndpoint("api/messages.php", { action: "thread", id: tid, after });
            if (r && r.data && r.data.success) {
                const incoming = r.data.messages || [];
                if (incoming.length) { lastId.current = incoming[incoming.length - 1].id; setMsgs(m => reset ? incoming : m.concat(incoming)); }
                else if (reset) setMsgs([]);
                await postJsonEndpoint("api/messages.php", { action: "read", thread_id: tid });
            }
        } catch (_) {}
    }, []);
    React.useEffect(() => { if (user) loadThreads(); }, [user, loadThreads]);
    React.useEffect(() => {
        if (!active) return;
        lastId.current = 0; loadThread(active, true);
        const t = setInterval(() => loadThread(active, false), 4000);
        return () => clearInterval(t);
    }, [active, loadThread]);
    const send = async () => {
        if ((!text.trim() && !file) || sending) return;
        setSending(true);
        try {
            const fd = new FormData();
            fd.append("action", "send"); fd.append("thread_id", active); fd.append("body", text); fd.append("csrf_token", getCsrfToken());
            if (file) fd.append("media", file);
            const res = await fetch("/api/messages.php", { method: "POST", body: fd, credentials: "same-origin" });
            const j = await res.json();
            if (j && j.success) { setText(""); setFile(null); loadThread(active, false); loadThreads(); }
            else window.__iqpToast((j && j.message) || "Could not send", "warn");
        } catch (_) { window.__iqpToast("Network error", "warn"); } finally { setSending(false); }
    };
    if (!user) return React.createElement("div", { className: "card", style: { padding: 40, textAlign: "center", maxWidth: 480, margin: "40px auto" } },
        React.createElement("div", { style: { fontSize: 40, marginBottom: 12 } }, "💬"),
        React.createElement("h1", { style: { color: "var(--ink)", fontWeight: 700, marginBottom: 8, fontSize: 20 } }, "Sign in to message sellers"),
        React.createElement("button", { className: "btn btn-p", onClick: () => setNav("login") }, "Sign In"));
    return React.createElement("div", { style: { display: "grid", gridTemplateColumns: "300px 1fr", gap: 0, height: "70vh", maxHeight: 640, border: "1px solid var(--line)", borderRadius: 14, overflow: "hidden" }, className: "msg-grid" },
        React.createElement("div", { style: { borderRight: "1px solid var(--line)", overflowY: "auto", background: "var(--field)" } },
            React.createElement("h1", { style: { padding: 14, fontWeight: 800, fontSize: 18, margin: 0, color: "var(--ink)", borderBottom: "1px solid var(--line)" } }, "💬 Messages"),
            threads.length === 0 ? React.createElement("div", { style: { padding: 20, color: "var(--muted)", fontSize: 15, textAlign: "center" } }, "No conversations yet. Message a seller from a product or RFQ.") :
            threads.map(t => React.createElement("button", { key: t.id, type: "button", onClick: () => setActive(t.id), "aria-pressed": active === t.id,
                style: { display: "block", width: "100%", textAlign: "left", font: "inherit", border: 0, padding: "12px 14px", cursor: "pointer", borderBottom: "1px solid rgba(27,29,26,.12)", background: active === t.id ? "rgba(18,99,58,.08)" : "transparent" } },
                React.createElement("div", { style: { display: "flex", justifyContent: "space-between" } },
                    React.createElement("span", { style: { fontWeight: 700, color: "var(--ink)", fontSize: 15 } }, t.with),
                    t.unread > 0 && React.createElement("span", { style: { background: "var(--green)", color: "#000", borderRadius: 999, fontSize: 13, padding: "1px 7px", fontWeight: 700 } }, t.unread)),
                React.createElement("div", { style: { fontSize: 14, color: "var(--muted)", marginTop: 3, overflow: "hidden", textOverflow: "ellipsis", whiteSpace: "nowrap" } }, t.preview),
                React.createElement("div", { style: { fontSize: 13, color: "var(--muted)", marginTop: 2 } }, t.time)))),
        React.createElement("div", { style: { display: "flex", flexDirection: "column", background: "var(--board)" } },
            !active ? React.createElement("div", { style: { flex: 1, display: "flex", alignItems: "center", justifyContent: "center", color: "#E2E6DF", flexDirection: "column", gap: 10 } },
                React.createElement("div", { style: { fontSize: 44 } }, "💬"), React.createElement("div", null, "Select a conversation")) :
            React.createElement(React.Fragment, null,
                React.createElement("div", { style: { flex: 1, overflowY: "auto", padding: 16, display: "flex", flexDirection: "column", gap: 8 } },
                    msgs.map(m => React.createElement("div", { key: m.id, style: { alignSelf: m.mine ? "flex-end" : "flex-start", maxWidth: "72%" } },
                        React.createElement("div", { style: { background: m.mine ? "var(--line)" : "#0f2a17", color: "#eafff2", padding: "8px 12px", borderRadius: 12, fontSize: 15, wordBreak: "break-word" } },
                            m.media && m.media_type === "image" && React.createElement("img", { src: m.media, style: { maxWidth: "100%", borderRadius: 8, marginBottom: m.body ? 6 : 0, display: "block" } }),
                            m.media && m.media_type === "video" && React.createElement("video", { src: m.media, controls: true, style: { maxWidth: "100%", borderRadius: 8, marginBottom: m.body ? 6 : 0, display: "block" } }),
                            m.body && React.createElement("span", null, m.body)),
                        React.createElement("div", { style: { fontSize: 12, color: "var(--muted)", textAlign: m.mine ? "right" : "left", marginTop: 2 } }, m.time)))),
                file && React.createElement("div", { style: { padding: "6px 14px", fontSize: 14, color: "var(--green-dark)", background: "var(--field)" } }, "📎 " + file.name + " ", React.createElement("button", { onClick: () => setFile(null), style: { background: "none", border: "none", color: "var(--pepper)", cursor: "pointer" } }, "✕")),
                React.createElement("div", { style: { display: "flex", gap: 8, padding: 12, borderTop: "1px solid var(--line)", alignItems: "center" } },
                    React.createElement("label", { className: "btn btn-g btn-sm", style: { cursor: "pointer", padding: "6px 10px" }, title: "Photo or video" }, "📎",
                        React.createElement("input", { type: "file", accept: "image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime", style: { display: "none" }, onChange: e => { const fl = e.target.files[0]; if (fl && fl.size > 25 * 1024 * 1024) { window.__iqpToast("Max 25MB (video) / 8MB (photo)", "warn"); return; } setFile(fl); } })),
                    React.createElement("input", { "aria-label": "Type a message", className: "fi", value: text, onChange: e => setText(e.target.value), onKeyDown: e => { if (e.key === "Enter") send(); }, placeholder: "Type a message…", style: { flex: 1 } }),
                    React.createElement("button", { className: "btn btn-p btn-sm", onClick: send, disabled: sending }, sending ? "…" : "Send")))));
};

const NotificationsPage = ({ user, setNav }) => {
    if (!user) return React.createElement("div", { className: "card", style: { padding: 28, maxWidth: 520, margin: "40px auto", textAlign: "center" } },
        React.createElement("h2", { style: { marginTop: 0 } }, "🔔 Notifications"), React.createElement("p", null, "Sign in to see your order, payment and price-alert notifications."),
        React.createElement("button", { className: "btn btn-p", onClick: () => setNav("login") }, "Sign in"));
    return React.createElement(NotificationsInner, { user, setNav });
};
const NotificationsInner = ({ user, setNav }) => {
    const [notifs, setNotifs] = React.useState([]);
    const [loading, setLoading] = React.useState(true);
    const loadNotifs = React.useCallback(async () => {
        try {
            const r = await getJsonEndpoint("api/notifications.php", { action: "list" });
            if (r && r.data && r.data.success) setNotifs(r.data.notifications || []);
        } catch (_) {} finally { setLoading(false); }
    }, []);
    React.useEffect(() => { loadNotifs(); }, [loadNotifs]);
    const markAllRead = async () => {
        try { await postJsonEndpoint("api/notifications.php", { action: "read_all" }); setNotifs(n => n.map(x => Object.assign({}, x, { read: true }))); window.__iqpToast("All marked as read"); } catch (_) {}
    };
    const markRead = async (id) => {
        try { await postJsonEndpoint("api/notifications.php", { action: "read", id }); setNotifs(n => n.map(x => x.id === id ? Object.assign({}, x, { read: true }) : x)); } catch (_) {}
    };
    const [filter, setFilter] = React.useState("all");
    const [readSet, setReadSet] = React.useState(new Set());
    // v15.4: notifications already read on the server show as read once the list arrives
    React.useEffect(() => { setReadSet(s => { const ns = new Set(s); notifs.forEach(n => { if (n.read) ns.add(n.id); }); return ns; }); }, [notifs]);
    const markAll = () => { setReadSet(new Set(notifs.map(n=>n.id))); markAllRead(); };
    // v15.4: open what the notification is about (its link), and remember on the server that it was read
    const openNotif = (n) => {
        setReadSet(s=>{const ns=new Set(s);ns.add(n.id);return ns;}); markRead(n.id);
        const link = String(n.link || "");
        if (!link.startsWith("/") || link.startsWith("//")) return;
        if (link.startsWith("/world") || link.startsWith("/admin")) { window.location.assign(link); return; }
        const u = new URL(link, window.location.origin), q = u.searchParams.get("tab");
        const ref = u.searchParams.get("ref");
        const r = q === "order-detail" ? routeFromPath(ref ? "/orders/" + encodeURIComponent(ref) : "/orders") : q ? { tab: q, arg: null } : routeFromPath(u.pathname);
        if (!r || r.tab === "notfound") { setNav("dashboard"); return; }
        setNav(r.tab, r.arg || undefined);
        if (u.hash) setTimeout(() => { window.location.hash = u.hash; }, 60);
    };
    const filtered = filter==="all"?notifs:filter==="unread"?notifs.filter(n=>!readSet.has(n.id)):notifs.filter(n=>n.type===filter);
    const unread = notifs.filter(n=>!readSet.has(n.id)).length;
    const colorMap = {order:"var(--green)",payment:"var(--green)",ai:"#5B2C91",info:"var(--info)",alert:"var(--plantain-ink)"};

    return React.createElement("div",{className:"afade",style:{maxWidth:720,margin:"0 auto"}},
        React.createElement(SH,{title:"🔔 Notifications",
            sub:`${unread} unread`,
            action:React.createElement("button",{className:"btn btn-g btn-sm",onClick:markAll},"✓ Mark all read")}),
        React.createElement(PushToggle, null),

        React.createElement("div",{style:{display:"flex",gap:8,marginBottom:20,flexWrap:"wrap"}},
            [["all","All"],["unread","Unread"],["order","Orders"],["payment","Payments"],["alert","Alerts"],["info","Info"]].map(([v,l])=>
                React.createElement("button",{key:v,"aria-pressed":filter===v,onClick:()=>setFilter(v),style:{padding:"7px 14px",borderRadius:999,fontSize: 14,fontWeight:600,border:`1px solid ${filter===v?"var(--green)":"var(--line)"}`,background:filter===v?"rgba(18,99,58,.12)":"transparent",color:filter===v?"var(--green)":"var(--green-dark)",cursor:"pointer",fontFamily:"inherit"}},
                    l+(v==="unread"?` (${unread})`:"")
                )
            )
        ),

        React.createElement("div",{style:{display:"flex",flexDirection:"column",gap:10}},
            filtered.map(n=>React.createElement("div",{key:n.id,
                className:"card card-h",
                style:{padding:18,cursor:"pointer",borderLeft:`3px solid ${colorMap[n.type]||"var(--line)"}`,background:readSet.has(n.id)?"var(--card)":"rgba(18,99,58,.04)"},
                onClick:()=>openNotif(n)},
                React.createElement("div",{style:{display:"flex",gap:12,alignItems:"flex-start"}},
                    React.createElement("div",{style:{width:40,height:40,borderRadius:10,background:`${colorMap[n.type]||"var(--line)"}22`,border:`1px solid ${colorMap[n.type]||"var(--line)"}44`,display:"flex",alignItems:"center",justifyContent:"center",fontSize:18,flexShrink:0}},n.icon),
                    React.createElement("div",{style:{flex:1}},
                        React.createElement("div",{style:{display:"flex",justifyContent:"space-between",marginBottom:4,gap:10}},
                            React.createElement("div",{style:{fontSize: 15,fontWeight:readSet.has(n.id)?600:800,color:readSet.has(n.id)?"var(--green-dark)":"var(--ink)"}},n.title),
                            React.createElement("span",{style:{fontSize: 14,color:"var(--muted)",flexShrink:0}},n.time)
                        ),
                        React.createElement("div",{style:{fontSize: 14,color:"var(--muted)",lineHeight:1.6}},n.desc)
                    ),
                    !readSet.has(n.id)&&React.createElement("div",{style:{width:8,height:8,borderRadius:"50%",background:"var(--green)",flexShrink:0,marginTop:6}})
                )
            ))
        ),
        filtered.length===0&&React.createElement("div",{className:"card",style:{padding:32,textAlign:"center"}},
            React.createElement("div",{style:{fontSize:40,marginBottom:12}},"🔔"),
            React.createElement("div",{style:{color:"var(--muted)"}},filter==="unread"?"All caught up! No unread notifications.":"No notifications in this category.")
        )
    );
};

