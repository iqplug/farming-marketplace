// ── ENHANCED DASHBOARD ─────────────────────────────────────
const SELLER_ROLES = ["farmer", "wholesaler", "seller", "admin", "superadmin"];
const DashboardPage = ({ user, setNav }) => {
    // /dashboard#products opens the seller's listings (Farm World links here when a stall needs a product)
    const DASH_TAB_NAMES = { overview: "Overview", products: "My products", reviews: "Reviews", payouts: "Payouts", bags: "Bag QR codes", marketdays: "Market days", groupbuys: "Group buys", auctions: "Auctions", partners: "Partner services", baskets: "Saved baskets", agent: "Agent", tools: "Tools", farm: "My farm", coop: "Cooperative", export: "Export", orders: "Orders", wallet: "Wallet", alerts: "Price alerts", score: "IQPScore", passport: "Farm passport", b2b: "Bulk buying" };
    const DASH_TABS = ["overview", "products", "reviews", "payouts", "bags", "marketdays", "groupbuys", "auctions", "partners", "baskets", "agent", "tools", "farm", "coop", "export", "orders", "wallet", "score", "passport", "alerts", "account"];
    const [tabWanted, setActiveTab] = React.useState(() => { const t = (window.location.hash || "").slice(1); return DASH_TABS.includes(t) ? t : "overview"; });
    // seller-only tabs fall back to the overview for buyers (a /dashboard#payouts link used to call seller APIs and get 403s)
    const SELLER_TABS = ["products", "reviews", "payouts", "bags", "marketdays", "groupbuys", "auctions", "tools", "farm", "coop", "export"];
    const activeTab = SELLER_TABS.includes(tabWanted) && !(user && SELLER_ROLES.includes(user.role)) ? "overview" : tabWanted;
    // Links like /dashboard#account also work when the dashboard is already open
    React.useEffect(() => {
        const follow = () => { const t = (window.location.hash || "").slice(1); if (["products", "reviews", "payouts", "bags", "marketdays", "groupbuys", "auctions", "partners", "baskets", "agent", "tools", "farm", "coop", "export", "account", "orders", "wallet", "overview", "alerts", "score", "passport"].includes(t)) setActiveTab(t); };
        window.addEventListener("hashchange", follow);
        return () => window.removeEventListener("hashchange", follow);
    }, []);
    const [walletTx, setWalletTx] = React.useState([]);
    const [sellerBal, setSellerBal] = React.useState(0);
    const [walletNgn, setWalletNgn] = React.useState(null);     // v14.5: the real naira wallet, from api/orders.php
    const passportCrops = [];
    React.useEffect(() => { if (!user) return; (async () => { try {
        const r = await postJsonEndpoint("api/orders.php", { action: "wallet" });
        if (r && r.data && r.data.success) { setWalletTx(r.data.transactions || []); setSellerBal(r.data.balance_ngn || 0); if (r.data.wallet_ngn != null) setWalletNgn(Number(r.data.wallet_ngn)); }
    } catch (_) {} })(); }, [user]);
    const [orders, setOrders] = React.useState([]);
    const [orderStats, setOrderStats] = React.useState(null);   // v14.5: true totals from the server (the list holds the newest 50)
    const [iqpScore, setIqpScore] = React.useState(null);
    React.useEffect(() => {
        if (!user) return;
        (async () => {
            try {
                const { data } = await postJsonEndpoint("api/marketplace.php", { action: "orders" });
                if (data && data.success && data.orders) setOrders(data.orders); if (data && data.success && data.stats) setOrderStats(data.stats);
                try { const sc = await getJsonEndpoint("api/score.php", { action: "me" }); if (sc && sc.data && sc.data.success && sc.data.iqpscore) setIqpScore(sc.data.iqpscore); } catch(_) {}
            } catch (_) {}
        })();
    }, [user]);
    if (!user)
        return React.createElement("div", { style: { maxWidth: 420, margin: "60px auto", textAlign: "center" }, className: "afade" },
            React.createElement("div", { style: { fontSize: 48, marginBottom: 16 } }, "🔒"),
            React.createElement("h1", { style: { color: "var(--ink)", marginBottom: 12, fontSize: 24 } }, "Sign in to access your dashboard"),
            React.createElement("div", { style: { display: "flex", gap: 12, justifyContent: "center" } },
                React.createElement("button", { className: "btn btn-p btn-lg", onClick: () => setNav("login") }, "Sign In"),
                React.createElement("button", { className: "btn btn-o btn-lg", onClick: () => setNav("register") }, "Create Account")
            )
        );

    const iqpComp = (iqpScore && iqpScore.components && typeof iqpScore.components === "object") ? iqpScore.components : null;
    const iqpMap = iqpComp ? [
        {l:"Verified Orders (40%)", c:iqpComp.verified_orders, color:"var(--green)"},
        {l:"Ratings (25%)",         c:iqpComp.ratings,         color:"var(--plantain-ink)"},
        {l:"Response Time (20%)",   c:iqpComp.response_time,   color:"var(--info)"},
        {l:"KYC Verification (15%)",c:iqpComp.kyc,             color:"#5B2C91"},
    ] : [];
    const scoreComponents = iqpScore && iqpScore.breakdown ? iqpScore.breakdown.map(b => ({ l: b.label, pct: b.pct, pts: b.pts, max: b.max })) : [];
    const quickActions = [
        {l:"List Product",i:"🌿",tab:"products"},{l:"Post RFQ",i:"📝",n:"marketplace"},
        {l:"AI Advisor",i:"🤖",n:"ai"},
        // v15.3: sellers show their own farm journey (their social media posts); buyers browse sellers' farm journeys
        (user && SELLER_ROLES.includes(user.role)) ? {l:"My farm journey",i:"🎬",tab:"journey"} : {l:"Farm journeys",i:"🎬",n:"farm"},
        {l:"Export Hub",i:"🌍",n:"export"},{l:"My orders",i:"📦",tab:"orders"},
    ].concat(partnersOn() ? [{l:"Partner services",i:"🤝",tab:"partners"}] : []);   // v14: loans and insurance only through real partners
    

    return React.createElement("div", { className: "afade" },
        React.createElement(SH, { title: `${user.avatar || "👨‍🌾"} Your dashboard`, sub: (user.name || "") + " · " + ({ superadmin: "Super admin", admin: "Admin", farmer: "Farmer", wholesaler: "Wholesaler", seller: "Seller", buyer: "Buyer" }[user.role] || "Member") }),

        // Stats
        React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fit,minmax(155px,1fr))", gap: 14, marginBottom: 24 } },
            [
                { icon: "📦", v: orderStats ? orderStats.orders.toLocaleString("en-NG") : "…", l: "Total Orders" },
                { icon: "💰", v: orderStats ? ("₦" + orderStats.paid.toLocaleString("en-NG", { minimumFractionDigits: orderStats.paid % 1 ? 2 : 0, maximumFractionDigits: 2 })) : "…",
                  l: (orderStats ? orderStats.kind === "seller" : (user && SELLER_ROLES.includes(user.role))) ? "Paid sales" : "Total spent" },
                { icon: "⭐", v: iqpScore ? String(iqpScore.score) : "—", l: "IQPScore™" },
                { icon: "👛", v: walletNgn!=null ? ("₦"+walletNgn.toLocaleString("en-NG",{minimumFractionDigits:walletNgn%1?2:0,maximumFractionDigits:2})) : "…", l: "Wallet Balance" },
            ].map(s => React.createElement(Stat, { key: s.l, icon: s.icon, value: s.v, label: s.l }))
        ),

        // Tab bar
        React.createElement("div", { className: "tab-bar", style: { marginBottom: 22 } },
            [["overview","📊 Overview"]].concat(user && SELLER_ROLES.includes(user.role) ? [["products","🌾 My products"],["reviews","💬 Reviews"],["payouts","💸 Payouts"],["bags","🏷️ Bag QR codes"],["marketdays","📅 Market days"],["groupbuys","👥 Group buys"],["auctions","🔨 Auctions & live"],["tools","🧰 Seller tools"],["farm","🌾 Farm page"],["journey","🎬 Farm journey"],["coop","🏛️ Cooperative"],["export","🚢 Export"]] : []).concat([["orders","📦 Orders"],["baskets","🧺 " + tr("Baskets")],["agent","🧑🏾‍🌾 Agent"]]).concat(partnersOn() ? [["partners","🤝 Partner services"]] : []).concat([["wallet","👛 Wallet"],["score","⭐ IQPScore™"],["alerts","🔔 Alerts"],["account","📱 Account"]]).concat(((window.__iqpSettings || {}).features || []).includes("farmpass") ? [["passport","🪪 Farm passport"]] : []).map(([t,l]) =>
                React.createElement("button", { key: t, className: `tab${activeTab===t?" act":""}`, "aria-pressed": activeTab === t, onClick: () => { setActiveTab(t); try { history.replaceState(null, "", "#" + t); } catch (_) {} } }, l)
            )
        ),
        // A heading for the open tab, read by screen readers (keeps heading levels in order: h1, h2, h3; checkup F-13).
        React.createElement("h2", { className: "sr-only" }, (DASH_TAB_NAMES[activeTab] || activeTab)),

        // Overview tab
        activeTab === "overview" && React.createElement("div", null,
            React.createElement(ToReview, null),
            React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 20 }, className: "gr2" },
                // Recent orders
                React.createElement("div", { className: "card", style: { padding: 22 } },
                    React.createElement("div",{style:{display:"flex",justifyContent:"space-between",alignItems:"center",marginBottom:14}},
                        React.createElement("h3", { style: { color: "var(--ink)", fontSize: 14, fontWeight: 700 } }, "📦 Recent orders"),
                        React.createElement("button",{className:"btn btn-g btn-sm",onClick:()=>setActiveTab("orders")},"View all")
                    ),
                    orders.slice(0,3).map(o => React.createElement("button", { key: o.id, type: "button",
                        style: { display: "flex", width: "100%", font: "inherit", textAlign: "left", background: "transparent", border: 0, justifyContent: "space-between", alignItems: "center", padding: "9px 0", borderBottom: "1px solid rgba(27,29,26,.12)", cursor:"pointer" },
                        onClick:()=>setNav("order-detail", o.id)},
                        React.createElement("div", null,
                            React.createElement("div", { style: { fontSize: 14, fontWeight: 600, color: "var(--ink)" } }, o.product),
                            React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, o.id + " · " + o.date)
                        ),
                        React.createElement("div", { style: { textAlign: "right" } },
                            React.createElement("div", { style: { fontWeight: 700, color: "var(--green)", fontSize: 14 } }, "₦" + o.total.toLocaleString()),
                            React.createElement("span", { className: "st " + (o.status==="delivered"?"st-a":o.status==="shipped"?"st-s":"st-p"), style: { fontSize: 13 } }, o.status)
                        )
                    ))
                ),
                // Quick actions
                React.createElement("div", null,
                    React.createElement("div", { className: "card", style: { padding: 20 } },
                        React.createElement("h3", { style: { color: "var(--ink)", marginBottom: 14, fontSize: 14, fontWeight: 700 } }, "🚀 Quick actions"),
                        React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 8 } },
                            quickActions.filter(a => a.tab !== "products" || (user && SELLER_ROLES.includes(user.role))).map(a => React.createElement("button", { key: a.l, onClick: () => a.tab ? (setActiveTab(a.tab), window.scrollTo && window.scrollTo({ top: 0, behavior: "smooth" })) : setNav(a.n),
                                style: { padding: "11px 8px", background: "var(--field)", border: "1px solid var(--line)", borderRadius: 10, color: "var(--ink)", cursor: "pointer", fontSize: 14, fontWeight: 600, textAlign: "center", fontFamily: "inherit", transition: "all .2s" } },
                                React.createElement("div", { style: { fontSize: 18, marginBottom: 4 } }, a.i), a.l
                            ))
                        )
                    )
                )
            )
        ),

        // Orders tab
        activeTab === "products" && React.createElement(SellerProducts, { user }),
        activeTab === "reviews" && React.createElement(SellerReviews, null),
        activeTab === "payouts" && React.createElement(SellerPayouts, null),
        activeTab === "bags" && React.createElement(SellerBags, null),
        activeTab === "marketdays" && React.createElement(SellerMarketDays, null),
        activeTab === "groupbuys" && React.createElement(SellerGroupBuys, null),
        activeTab === "auctions" && React.createElement(SellerAuctions, null),
        activeTab === "partners" && user && React.createElement(PartnerServices, { user }),
        activeTab === "baskets" && React.createElement(BasketsTab, null),
        activeTab === "agent" && React.createElement(AgentTab, null),
        activeTab === "tools" && React.createElement(PickupPointCard, null),
        activeTab === "tools" && React.createElement(SellerTools, null),
        activeTab === "farm" && React.createElement(FarmTab, { user }),
        activeTab === "journey" && React.createElement(MyFarmJourney, { user }),
        activeTab === "coop" && React.createElement(CoopTab, null),
        activeTab === "export" && React.createElement(ExportTab, null),
        activeTab === "account" && React.createElement(React.Fragment, null, React.createElement(AccountPhone, null), React.createElement(WhatsAppPrefs, null)),
        activeTab === "orders" && React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h3", { style: { color: "var(--ink)", marginBottom: 14, fontSize: 14, fontWeight: 700 } }, "📦 All orders"),
            React.createElement("div",{style:{overflowX:"auto"}},
                React.createElement("table", { className: "dt" },
                    React.createElement("thead", null, React.createElement("tr", null, ["Order","Product","Qty","Total","Status","Date","Action"].map(h=>React.createElement("th",{key:h},h)))),
                    React.createElement("tbody", null, orders.map(o => React.createElement("tr", { key: o.id },
                        React.createElement("td",{style:{fontFamily:"monospace",fontSize: 14,color:"var(--green)"}},o.id),
                        React.createElement("td",null,o.product),
                        React.createElement("td",null,o.qty),
                        React.createElement("td",{style:{color:"var(--green)",fontWeight:700}},"₦"+o.total.toLocaleString()),
                        React.createElement("td",null,React.createElement("span",{className:"st "+(o.status==="delivered"?"st-a":o.status==="shipped"?"st-s":"st-p")},o.status)),
                        React.createElement("td",{style:{color:"var(--muted)"}},o.date),
                        React.createElement("td",null,React.createElement("button",{className:"btn btn-g btn-sm",style:{fontSize: 14},onClick:()=>setNav("order-detail", o.id)},"Track →"))
                    )))
                )
            )
        ),

        // Wallet tab
        activeTab === "wallet" && React.createElement("div",null,
            React.createElement("div",{style:{display:"grid",gridTemplateColumns:"1fr 1fr",gap:20,marginBottom:20},className:"gr2"},
                React.createElement("div",{className:"card",style:{padding:24,textAlign:"center"}},
                    React.createElement("div",{style:{fontSize:40,marginBottom:8}},"💰"),
                    React.createElement("div",{style:{fontSize:28,fontWeight:900,color:"var(--green)"}},walletNgn!=null?("₦"+walletNgn.toLocaleString("en-NG",{minimumFractionDigits:walletNgn%1?2:0,maximumFractionDigits:2})):"…"),
                    React.createElement("div",{style:{color:"var(--muted)",fontSize: 14,marginBottom:16}},"NGN Balance"),
                    React.createElement("div",{style:{display:"flex",gap:8,justifyContent:"center"}},
                        (user && SELLER_ROLES.includes(user.role)) ? React.createElement("button", { className:"btn btn-p btn-sm", onClick: () => { setActiveTab("payouts"); window.location.hash = "payouts"; } }, "💸 Go to Payouts") : null
                    ),
                    React.createElement("p",{style:{color:"var(--muted)",fontSize:13,margin:"12px 0 0",lineHeight:1.45}},"This is money you can spend at checkout (choose IQP wallet). It comes from top-ups and refunds. Card payments go through escrow for each order. Sellers are paid from Payouts once buyers confirm delivery."
                    )
                )
            ),
            React.createElement("div",{className:"card",style:{padding:22}},
                React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"💳 Recent wallet transactions"),
                walletTx.length === 0 ? React.createElement("div",{style:{padding:"18px 0",textAlign:"center",color:"var(--muted)",fontSize: 15}},"No wallet activity yet. Payments appear here after your first one.") :
                walletTx.map((t,i)=>React.createElement("div",{key:i,style:{display:"flex",justifyContent:"space-between",padding:"10px 0",borderBottom:"1px solid rgba(27,29,26,.12)"}},
                    React.createElement("div",null,
                        React.createElement("div",{style:{fontSize: 15,color:"var(--ink)",fontWeight:600}},t.desc),
                        React.createElement("div",{style:{fontSize: 14,color:"var(--muted)"}},t.date)),
                    React.createElement("div",{style:{fontWeight:700,color:t.type==="credit"?"var(--green)":"var(--pepper)"}},t.amt)))
            )
        ),

        // IQPScore tab
        activeTab === "score" && React.createElement("div",{style:{display:"grid",gridTemplateColumns:"1fr 1fr",gap:20},className:"gr2"},
            React.createElement("div",{className:"card",style:{padding:24,textAlign:"center"}},
                React.createElement("div",{style:{width:120,height:120,borderRadius:"50%",border:"4px solid var(--green)",display:"flex",alignItems:"center",justifyContent:"center",margin:"0 auto 16px",background:"rgba(18,99,58,.06)"}},
                    React.createElement("div",null,
                        React.createElement("div",{style:{fontSize:34,fontWeight:900,color:"var(--green)",lineHeight:1}},iqpScore?String(iqpScore.score):"—"),
                        React.createElement("div",{style:{fontSize: 14,color:"var(--muted)"}},"/850")
                    )
                ),
                React.createElement(Pill,{label:iqpScore?("🏆 "+iqpScore.tier+" Tier"):"Building…",cls:"bg",size:13}),
                React.createElement("div",{style:{marginTop:14,fontSize: 14,color:"var(--muted)",lineHeight:1.7}},iqpScore?("Your live trust score. Complete verified orders, earn reviews, and respond fast to climb tiers."):"Sign in and start trading to build your IQPScore from 300."),
            ),
            React.createElement("div",{className:"card",style:{padding:22}},
                React.createElement("h3",{style:{color:"var(--ink)",marginBottom:16,fontSize:14,fontWeight:700}},"📊 Score components"),
                (scoreComponents.length?scoreComponents:[{l:"Sign in to view breakdown",pct:0,color:"var(--muted)",hasData:false}]).map(c=>React.createElement("div",{key:c.l,style:{marginBottom:12}},
                    React.createElement("div",{style:{display:"flex",justifyContent:"space-between",marginBottom:5,fontSize: 14}},
                        React.createElement("span",{style:{color:"var(--ink)"}},c.l),
                        React.createElement("span",{style:{fontWeight:700,color:c.hasData?c.color:"var(--muted)"}},c.hasData?(c.pct+"%"):"No data yet")
                    ),
                    React.createElement("div",{className:"pb"},React.createElement("div",{className:"pf",style:{width:(c.hasData?c.pct:0)+"%",background:c.color}}))
                ))
            )
        ),

        // FarmPassport tab
        activeTab === "passport" && React.createElement("div",{className:"card",style:{padding:24}},
            React.createElement("div",{style:{display:"flex",alignItems:"center",gap:14,marginBottom:20}},
                React.createElement("div",{style:{width:60,height:60,borderRadius:14,background:"var(--field)",border:"2px solid var(--green)",display:"flex",alignItems:"center",justifyContent:"center",fontSize:26}},"👨‍🌾"),
                React.createElement("div",{style:{flex:1}},
                    React.createElement("div",{style:{fontWeight:800,fontSize:17,color:"var(--ink)"}},user.name||"IQP Farms"),
                    React.createElement("div",{style:{fontSize: 14,color:"var(--muted)",marginBottom:6}},"Farm Passport: finish verification to turn it on"),
                    React.createElement("div",{style:{display:"flex",gap:6}},React.createElement(Pill,{label:"⏳ Verification pending"}))
                )
            ),
            React.createElement("div",{style:{display:"grid",gridTemplateColumns:"1fr 1fr",gap:10,marginBottom:18}},
                [["📍 Location","—"],["🌾 Land Size","—"],["🗓️ Since","—"],["📦 Sales","—"],["⭐ Rating","No reviews yet"],["🌍 Export","—"]].map(([l,v])=>
                    React.createElement("div",{key:l,style:{background:"var(--field)",borderRadius:9,padding:10}},
                        React.createElement("div",{style:{fontSize: 13,color:"var(--muted)",marginBottom:3}},l),
                        React.createElement("div",{style:{fontSize: 14,fontWeight:600,color:"var(--ink)"}},v)
                    )
                )
            ),
            React.createElement("h3",{style:{color:"var(--ink)",marginBottom:10,fontSize: 15,fontWeight:700}},"🌾 Active Crops"),
            (passportCrops.length === 0 ? [React.createElement("div",{key:"none",style:{padding:"14px 0",color:"var(--muted)",fontSize: 14,textAlign:"center"}},"No crops added yet. Add your farm details to finish your Farm Passport.")] : passportCrops.map(c=>React.createElement("div",{key:c.crop,style:{display:"flex",alignItems:"center",gap:12,padding:"9px 0",borderBottom:"1px solid rgba(27,29,26,.12)"}},
                React.createElement("span",{style:{fontSize:20}},c.e),
                React.createElement("div",{style:{flex:1}},
                    React.createElement("div",{style:{fontSize: 15,fontWeight:600,color:"var(--ink)"}},c.crop+" — "+c.season),
                    React.createElement("div",{style:{fontSize: 14,color:"var(--muted)"}},c.yield)
                ),
                React.createElement("span",{className:"st st-i"},c.status)
            )))
        ),

        // Price alerts tab
        activeTab === "alerts" && React.createElement("div",null,
            React.createElement("div",{className:"card",style:{padding:22,marginBottom:16}},
                React.createElement("div",{style:{display:"flex",justifyContent:"space-between",alignItems:"center",marginBottom:16}},
                    React.createElement("h3",{style:{color:"var(--ink)",fontSize:14,fontWeight:700}},"🔔 Price alerts"),
                    React.createElement("button", { className:"btn btn-p btn-sm", onClick: () => { window.__iqpToast("Open any product and use 🔔 Price alert under its price"); setNav("shop"); } }, "+ Add Alert")
                ),
                React.createElement(PriceAlertList, { setNav })
            ),
            React.createElement(NotifySettings, null)
        )
    );
};


// ── ADMIN (separate route) ─────────────────────────────────
const TrackingPage = ({ setNav }) => {
    const [ref, setRef] = React.useState("");
    const [result, setResult] = React.useState(null);
    const track = async () => {
        const r = ref.trim();
        if (!r) return;
        try {
            // "order" is the API's action; it returns an order only to its own buyer, seller or staff (checkup F-02).
            const res = await postJsonEndpoint("api/marketplace.php", { action: "order", ref: r });
            if (res && res.res && res.res.status === 401) { window.__iqpToast("Sign in to track your order.", "warn"); setNav("login"); return; }
            if (res && res.data && res.data.success && res.data.order) {
                const o = res.data.order;
                setResult({ id: o.order_ref || r, status: o.status || "pending", payment: o.payment_status, total: o.total, eta: "", carrier: "", tracking: "" });
            } else {
                setResult(null);
                window.__iqpToast("No order found for \"" + r + "\" — check the reference", "warn");
            }
        } catch (_) { window.__iqpToast("Could not find that order. Check the reference and try again.", "warn"); }
    };
    return React.createElement("div", { className: "afade", style: { maxWidth: 580, margin: "0 auto" } },
        React.createElement(SH, { title: "🔍 Track your order", sub: "Enter the order reference from your receipt. Sign in first: you can track orders on your own account." }),
        React.createElement("div", { className: "card", style: { padding: 32 } },
            React.createElement("div", { style: { display: "flex", gap: 10, marginBottom: 20 } },
                React.createElement("input", { "aria-label": "IQP-2026-XXXX or MLS-XXXX", className: "fi", placeholder: "IQP-2026-XXXX or MLS-XXXX", value: ref, onChange: e => setRef(e.target.value), onKeyDown: e => e.key === "Enter" && track(), style: { flex: 1 } }),
                React.createElement("button", { className: "btn btn-p", onClick: () => (ref || "").trim() ? track() : window.__iqpToast("Type your order reference first, for example IQP-B92AC1DF.", "warn") }, "Track →")
            ),
            result && React.createElement("div", { style: { background: "rgba(18,99,58,.06)", border: "1px solid var(--line)", borderRadius: 14, padding: 20 } },
                React.createElement("div", { style: { display: "flex", align: "center", gap: 10, marginBottom: 16 } },
                    React.createElement("span", { style: { fontSize: 32 } }, "🚚"),
                    React.createElement("div", null,
                        React.createElement("div", { style: { fontWeight: 800, color: "var(--ink)", fontSize: 16 } }, "Order Found"),
                        React.createElement("span", { className: "st st-s" }, result.status)
                    )
                ),
                [["Order Ref", result.id], ["Carrier", result.carrier], ["Tracking No", result.tracking], ["Est. Delivery", result.eta]].map(([l, v]) =>
                    React.createElement(InfoRow, { key: l, l, v })
                ),
                React.createElement("button", { className: "btn btn-p", style: { width: "100%", marginTop: 16 }, onClick: () => setNav("order-detail") }, "View Full Details →")
            ),
            React.createElement("div", { style: { textAlign: "center", marginTop: 20 } },
                React.createElement("p", { style: { color: "var(--muted)", fontSize: 15, marginBottom: 10 } }, "Need help? Contact us via WhatsApp" ),
                React.createElement("a", { href: "https://wa.me/2348148559017", target: "_blank", rel: "noopener noreferrer", className: "btn btn-sm", style: { background: "#075E54", color: "#fff" } }, "📱 WhatsApp Support")
            )
        )
    );
};

const AdminPrompt = () => React.createElement("div", { style: { maxWidth: 500, margin: "80px auto", textAlign: "center" }, className: "afade" }, React.createElement("div", { style: { fontSize: 48, marginBottom: 16 } }, "⚙️"), React.createElement("h2", { style: { color: "var(--ink)", marginBottom: 8 } }, "Admin panel"), React.createElement("p", { style: { color: "var(--muted)", marginBottom: 24, lineHeight: 1.7 } }, "The admin panel is available at a separate secure URL. Access it via your cPanel or the PHP admin interface."), React.createElement("div", { style: { display: "flex", gap: 12, justifyContent: "center", flexWrap: "wrap" } }, React.createElement("a", { href: "/admin/", className: "btn btn-gold btn-lg" }, "⚙️ Go to Admin Panel →"), React.createElement("a", { href: "/admin/index.php", className: "btn btn-g btn-lg" }, "📋 PHP Admin →")), React.createElement("p", { style: { color: "var(--muted)", fontSize: 14, marginTop: 20 } }, "Admin Panel: iqpbox.com/admin/ · Secured with session authentication"));

// ── Sellers list their own produce: saved as pending, staff approve it in Admin → Products ──
// Edit one of your listings (v12): price and stock change at once; other changes wait for staff on a live listing
const EditListing = ({ p, cats, onDone, onCancel }) => {
    const ref = React.useRef(null);
    const [busy, setBusy] = React.useState(false);
    const [msg, setMsg] = React.useState(null);
    const live = p.status === "active" || p.status === "inactive";
    const save = async (e) => {
        e.preventDefault(); if (busy) return;
        const fd = new FormData(ref.current); fd.append("action", "update"); fd.append("id", p.id); fd.append("csrf_token", getCsrfToken());
        const photo = fd.get("photo"); if (photo && !photo.name) fd.delete("photo");
        setBusy(true); setMsg(null);
        try {
            const res = await fetch("api/seller_products.php", { method: "POST", body: fd, credentials: "same-origin" });
            const j = await res.json().catch(() => ({ success: false, message: "Something went wrong. Please try again." }));
            setMsg({ ok: !!j.success, text: j.message });
            if (j.success) onDone(j.message);
        } catch (_) { setMsg({ ok: false, text: "No connection. Check your internet and try again." }); }
        setBusy(false);
    };
    const inp = { className: "inp", style: { display: "block", width: "100%", marginTop: 6, minHeight: 44 } };
    const label = (text, input) => React.createElement("label", { style: { display: "block", fontWeight: 600, fontSize: 14, marginBottom: 12 } }, text, input);
    return React.createElement("form", { ref, onSubmit: save, encType: "multipart/form-data", style: { background: "var(--bg2, #F3F5F1)", borderRadius: 10, padding: 14, margin: "8px 0 12px" } },
        React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", marginTop: 0 } }, live
            ? "Price, unit, minimum order and stock change at once. Name, category, origin, description and photo show after IQP staff approve them."
            : "This listing is still waiting for review, so every change applies at once."),
        React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 } },
            label("Price per unit (₦)", React.createElement("input", Object.assign({ name: "price", type: "number", min: 1, step: "any", inputMode: "decimal", defaultValue: p.price, required: true }, inp))),
            label("Unit", React.createElement("input", Object.assign({ name: "unit", maxLength: 20, defaultValue: p.unit, required: true }, inp))),
            label("Minimum order", React.createElement("input", Object.assign({ name: "moq", type: "number", min: 1, step: 1, defaultValue: p.moq, required: true }, inp))),
            label("In stock", React.createElement("input", Object.assign({ name: "stock", type: "number", min: 0, step: 1, inputMode: "numeric", defaultValue: p.stock, required: true }, inp)))),
        label("Product name", React.createElement("input", Object.assign({ name: "name", minLength: 3, maxLength: 120, defaultValue: p.name, required: true }, inp))),
        label("Category", React.createElement("select", Object.assign({ name: "category_id", defaultValue: p.category_id }, inp), cats.map(c => React.createElement("option", { key: c.id, value: c.id }, c.name)))),
        label("Where it comes from", React.createElement("input", Object.assign({ name: "origin", maxLength: 80, defaultValue: p.origin || "", required: true }, inp))),
        label("Description", React.createElement("textarea", { name: "description", maxLength: 2000, rows: 3, defaultValue: p.description || "", className: "inp", style: { display: "block", width: "100%", marginTop: 6 } })),
        label("New photo (optional)", React.createElement("input", Object.assign({ name: "photo", type: "file", accept: "image/jpeg,image/png,image/webp" }, inp))),
        msg && React.createElement("p", { role: "status", style: { fontWeight: 600, color: msg.ok ? "var(--green)" : "#B42318" } }, msg.text),
        React.createElement("div", { style: { display: "flex", gap: 8 } },
            React.createElement("button", { type: "submit", className: "btn btn-p", disabled: busy }, busy ? "Saving…" : "Save changes"),
            React.createElement("button", { type: "button", className: "btn btn-g", onClick: onCancel }, "Cancel")));
};

const SellerProducts = ({ user }) => {
    const [list, setList] = React.useState(null);
    const [cats, setCats] = React.useState([]);
    const [busy, setBusy] = React.useState(false);
    const [msg, setMsg] = React.useState(null);
    const [preview, setPreview] = React.useState(null);
    const [editing, setEditing] = React.useState(0);
    const [saved, setSaved] = React.useState("");
    const formRef = React.useRef(null);
    const load = async () => {
        const { data } = await getJsonEndpoint("api/seller_products.php", { action: "mine" });
        setList(data && data.success ? data.products : []);
    };
    React.useEffect(() => { load(); getJsonEndpoint("api/seller_products.php", { action: "categories" }).then(({ data }) => setCats((data && data.categories) || [])); }, []);
    const submit = async (e) => {
        e.preventDefault(); if (busy) return;
        const fd = new FormData(formRef.current); fd.append("action", "create"); fd.append("csrf_token", getCsrfToken());
        setBusy(true); setMsg(null);
        try {
            const res = await fetch("api/seller_products.php", { method: "POST", body: fd, credentials: "same-origin" });
            const j = await res.json().catch(() => ({ success: false, message: "Something went wrong. Please try again." }));
            setMsg({ ok: !!j.success, text: j.message });
            if (j.success) { formRef.current.reset(); setPreview(null); load(); }
        } catch (_) { setMsg({ ok: false, text: "No connection. Check your internet and try again." }); }
        setBusy(false);
    };
    const label = (text, input) => React.createElement("label", { style: { display: "block", fontWeight: 600, fontSize: 14, marginBottom: 12 } }, text, input);
    const field = (name, props) => React.createElement("input", Object.assign({ name, className: "inp", style: { display: "block", width: "100%", marginTop: 6, minHeight: 44 } }, props));
    const statusText = { pending: "Waiting for review", active: "Live in the shop", rejected: "Not approved", inactive: "Hidden" };
    return React.createElement("div", { className: "gr2", style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 20 } },
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h3", { style: { marginTop: 0 } }, "List a product"),
            React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", marginTop: 0 } }, "IQP staff check every new listing before it goes live. Once one of your products is live you can open a stall in Farm World."),
            React.createElement("form", { ref: formRef, onSubmit: submit, encType: "multipart/form-data" },
                label("Product name", field("name", { required: true, minLength: 3, maxLength: 120, placeholder: "e.g. White garri, 50 kg bag" })),
                label("Category", React.createElement("select", { name: "category_id", required: true, className: "inp", style: { display: "block", width: "100%", marginTop: 6, minHeight: 44 }, defaultValue: "" },
                    React.createElement("option", { value: "", disabled: true }, "Pick a category"),
                    cats.map(c => React.createElement("option", { key: c.id, value: c.id }, c.name)))),
                React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 } },
                    label("Price per unit (₦)", field("price", { required: true, type: "number", min: 1, step: "any", inputMode: "decimal" })),
                    label("Unit", field("unit", { required: true, maxLength: 20, placeholder: "bag, kg, tuber…" })),
                    label("Minimum order (units)", field("moq", { required: true, type: "number", min: 1, step: "any", defaultValue: 1 })),
                    label("In stock (units)", field("stock", { required: true, type: "number", min: 0, step: 1, inputMode: "numeric" }))),
                label("Where it comes from", field("origin", { required: true, maxLength: 80, placeholder: "e.g. Ibadan, Oyo" })),
                label("Description", React.createElement("textarea", { name: "description", maxLength: 2000, rows: 4, className: "inp", style: { display: "block", width: "100%", marginTop: 6 }, placeholder: "Grade, packing, how it is stored, delivery…" })),
                label("Photo of the produce (JPG, PNG or WebP, up to 5 MB)", field("photo", { required: true, type: "file", accept: "image/jpeg,image/png,image/webp",
                    onChange: (e) => { const f = e.target.files && e.target.files[0]; setPreview(f ? URL.createObjectURL(f) : null); } })),
                preview && React.createElement("img", { src: preview, alt: "Photo you chose", style: { maxWidth: "100%", maxHeight: 180, borderRadius: 8, marginBottom: 12 } }),
                msg && React.createElement("p", { role: "status", style: { fontWeight: 600, color: msg.ok ? "var(--green)" : "#B42318" } }, msg.text),
                React.createElement("button", { type: "submit", className: "btn btn-p btn-lg", disabled: busy, style: { width: "100%" } }, busy ? "Sending…" : "Submit for review"))),
        React.createElement("div", { className: "card", style: { padding: 22 } },
            React.createElement("h3", { style: { marginTop: 0 } }, "Your products"),
            saved && React.createElement("p", { role: "status", style: { fontWeight: 600, color: "var(--green)" } }, saved),
            list === null ? React.createElement("p", null, "Loading…")
            : !list.length ? React.createElement("p", { style: { color: "var(--muted)" } }, "You have not listed anything yet.")
            : list.map(p => React.createElement(React.Fragment, { key: p.id }, React.createElement("div", { style: { display: "flex", gap: 12, alignItems: "center", padding: "10px 0", borderBottom: "1px solid var(--line, #e5e5e5)", flexWrap: "wrap" } },
                p.image_path && React.createElement("img", { src: "/" + String(p.image_path).replace(/^\//, ""), alt: "", style: { width: 56, height: 56, objectFit: "cover", borderRadius: 6 } }),
                React.createElement("div", { style: { flex: 1, minWidth: 0 } },
                    React.createElement("div", { style: { fontWeight: 700 } }, p.status === "active" ? React.createElement("a", { href: "/product/" + encodeURIComponent(p.slug) }, p.name) : p.name),
                    React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, "₦" + Number(p.price).toLocaleString() + " per " + p.unit + " · " + (p.category || "") + " · stock " + p.stock)),
                React.createElement("div", { style: { display: "flex", flexDirection: "column", alignItems: "flex-end", gap: 6 } },
                    React.createElement("span", { className: "badge", style: { fontSize: 14, whiteSpace: "nowrap" } }, statusText[p.status] || p.status),
                    Number(p.changes_waiting) ? React.createElement("span", { className: "badge", style: { fontSize: 14, whiteSpace: "nowrap" } }, "Changes waiting for review") : null,
                    p.status !== "rejected" && editing !== p.id && React.createElement("button", { type: "button", className: "btn btn-g btn-sm", style: { minHeight: 44 }, onClick: () => { setEditing(p.id); setSaved(""); } }, "Edit"))),
                editing === p.id && React.createElement(EditListing, { p, cats, onCancel: () => setEditing(0), onDone: (m) => { setEditing(0); setSaved(m); load(); } })))));
};
