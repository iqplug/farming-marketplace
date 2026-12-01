// ── ENHANCED DASHBOARD ─────────────────────────────────────
const DashboardPage = ({ user, setNav }) => {
    const [activeTab, setActiveTab] = React.useState("overview");
    const [walletTx, setWalletTx] = React.useState([]);
    const [sellerBal, setSellerBal] = React.useState(0);
    const passportCrops = [];
    React.useEffect(() => { if (!user) return; (async () => { try {
        const r = await postJsonEndpoint("api/orders.php", { action: "wallet" });
        if (r && r.data && r.data.success) { setWalletTx(r.data.transactions || []); setSellerBal(r.data.balance_ngn || 0); }
    } catch (_) {} })(); }, [user]);
    const [orders, setOrders] = React.useState([]);
    const [iqpScore, setIqpScore] = React.useState(null);
    React.useEffect(() => {
        if (!user) return;
        (async () => {
            try {
                const { data } = await postJsonEndpoint("api/marketplace.php", { action: "orders" });
                if (data && data.success && data.orders) setOrders(data.orders);
                try { const sc = await getJsonEndpoint("api/score.php", { action: "me" }); if (sc && sc.data && sc.data.success && sc.data.iqpscore) setIqpScore(sc.data.iqpscore); } catch(_) {}
            } catch (_) {}
        })();
    }, [user]);
    if (!user)
        return React.createElement("div", { style: { maxWidth: 420, margin: "60px auto", textAlign: "center" }, className: "afade" },
            React.createElement("div", { style: { fontSize: 48, marginBottom: 16 } }, "🔒"),
            React.createElement("h2", { style: { color: "var(--ink)", marginBottom: 12 } }, "Sign in to access your dashboard"),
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
        {l:"List Product",i:"🌿",n:"shop"},{l:"Post RFQ",i:"📝",n:"marketplace"},
        {l:"AI Advisor",i:"🤖",n:"ai"},{l:"Farm Journey",i:"🎬",n:"journey"},
        {l:"Apply Loan",i:"🏦",n:"contact"},{l:"Get Insured",i:"🛡️",n:"contact"},
        {l:"Export Hub",i:"🌍",n:"export"},{l:"Track Order",i:"📦",n:"order-detail"},
    ];
    

    return React.createElement("div", { className: "afade" },
        React.createElement(SH, { title: `${user.avatar || "👨‍🌾"} ${user.name || "My"} Dashboard`, sub: "IQP Farms Limited · Innovative Quality Production" }),

        // Stats
        React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fit,minmax(155px,1fr))", gap: 14, marginBottom: 24 } },
            [
                { icon: "📦", v: String(orders.length || 0), l: "Total Orders" },
                { icon: "💰", v: "₦" + (orders.reduce((s,o)=>s+Number(o.total||0),0)).toLocaleString(), l: "Total Sales" },
                { icon: "⭐", v: iqpScore ? String(iqpScore.score) : "—", l: "IQPScore™" },
                { icon: "👛", v: (user && user.wallet_ngn!=null) ? ("₦"+Number(user.wallet_ngn).toLocaleString()) : "₦0", l: "Wallet Balance" },
            ].map(s => React.createElement(Stat, { key: s.l, icon: s.icon, value: s.v, label: s.l }))
        ),

        // Tab bar
        React.createElement("div", { className: "tab-bar", style: { marginBottom: 22 } },
            [["overview","📊 Overview"],["orders","📦 Orders"],["wallet","👛 Wallet"],["score","⭐ IQPScore™"],["alerts","🔔 Alerts"]].concat(((window.__iqpSettings || {}).features || []).includes("farmpass") ? [["passport","🪪 Farm passport"]] : []).map(([t,l]) =>
                React.createElement("button", { key: t, className: `tab${activeTab===t?" act":""}`, onClick: () => setActiveTab(t) }, l)
            )
        ),

        // Overview tab
        activeTab === "overview" && React.createElement("div", null,
            React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 20 }, className: "gr2" },
                // Recent orders
                React.createElement("div", { className: "card", style: { padding: 22 } },
                    React.createElement("div",{style:{display:"flex",justifyContent:"space-between",alignItems:"center",marginBottom:14}},
                        React.createElement("h3", { style: { color: "var(--ink)", fontSize: 14, fontWeight: 700 } }, "📦 Recent orders"),
                        React.createElement("button",{className:"btn btn-g btn-sm",onClick:()=>setActiveTab("orders")},"View all")
                    ),
                    orders.slice(0,3).map(o => React.createElement("div", { key: o.id,
                        style: { display: "flex", justifyContent: "space-between", alignItems: "center", padding: "9px 0", borderBottom: "1px solid rgba(27,29,26,.12)", cursor:"pointer" },
                        onClick:()=>setNav("order-detail")},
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
                            quickActions.map(a => React.createElement("button", { key: a.l, onClick: () => setNav(a.n),
                                style: { padding: "11px 8px", background: "var(--field)", border: "1px solid var(--line)", borderRadius: 10, color: "var(--ink)", cursor: "pointer", fontSize: 14, fontWeight: 600, textAlign: "center", fontFamily: "inherit", transition: "all .2s" } },
                                React.createElement("div", { style: { fontSize: 18, marginBottom: 4 } }, a.i), a.l
                            ))
                        )
                    )
                )
            )
        ),

        // Orders tab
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
                        React.createElement("td",null,React.createElement("button",{className:"btn btn-g btn-sm",style:{fontSize: 14},onClick:()=>setNav("order-detail")},"Track →"))
                    )))
                )
            )
        ),

        // Wallet tab
        activeTab === "wallet" && React.createElement("div",null,
            React.createElement("div",{style:{display:"grid",gridTemplateColumns:"1fr 1fr",gap:20,marginBottom:20},className:"gr2"},
                React.createElement("div",{className:"card",style:{padding:24,textAlign:"center"}},
                    React.createElement("div",{style:{fontSize:40,marginBottom:8}},"💰"),
                    React.createElement("div",{style:{fontSize:28,fontWeight:900,color:"var(--green)"}},(user&&user.wallet_ngn!=null)?("₦"+Number(user.wallet_ngn).toLocaleString()):"₦0"),
                    React.createElement("div",{style:{color:"var(--muted)",fontSize: 14,marginBottom:16}},"NGN Balance"),
                    React.createElement("div",{style:{display:"flex",gap:8,justifyContent:"center"}},
                        React.createElement("button", { className:"btn btn-p btn-sm", onClick: () => window.__iqpToast("💳 Wallet top-up launches next month — you'll be notified","info") }, "+ Top Up"),
                        React.createElement("button", { className:"btn btn-g btn-sm", onClick: () => window.__iqpToast("↓ Withdrawals open once your KYC tier is verified","info") }, "↓ Withdraw")
                    )
                )
            ),
            React.createElement("div",{className:"card",style:{padding:22}},
                React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"💳 Recent wallet transactions"),
                walletTx.length === 0 ? React.createElement("div",{style:{padding:"18px 0",textAlign:"center",color:"var(--muted)",fontSize: 15}},"No wallet activity yet — transactions appear here after your first payment.") :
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
                    React.createElement("div",{style:{fontSize: 14,color:"var(--muted)",marginBottom:6}},"Farm Passport — complete verification to activate"),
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
            React.createElement("h4",{style:{color:"var(--ink)",marginBottom:10,fontSize: 15,fontWeight:700}},"🌾 Active Crops"),
            (passportCrops.length === 0 ? [React.createElement("div",{key:"none",style:{padding:"14px 0",color:"var(--muted)",fontSize: 14,textAlign:"center"}},"No crops registered yet — add your farm details to complete your Farm Passport.")] : passportCrops.map(c=>React.createElement("div",{key:c.crop,style:{display:"flex",alignItems:"center",gap:12,padding:"9px 0",borderBottom:"1px solid rgba(27,29,26,.12)"}},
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
                    React.createElement("button", { className:"btn btn-p btn-sm", onClick: () => { window.__iqpToast("Browse products and tap the 🔔 on any item to set a price alert"); setNav("shop"); } }, "+ Add Alert")
                ),
                [
                    {crop:"Cassava",target:"₦45,000/MT",current:"₦42,500",status:"watching",e:"🍠"},
                    {crop:"Moringa Powder",target:"₦200,000/MT",current:"₦185,000",status:"watching",e:"🌱"},
                    {crop:"Scotch Pepper",target:"₦380,000/MT",current:"₦420,000",status:"triggered",e:"🌶️"},
                ].map(a=>React.createElement("div",{key:a.crop,style:{display:"flex",alignItems:"center",gap:12,padding:"10px 0",borderBottom:"1px solid rgba(27,29,26,.12)"}},
                    React.createElement("span",{style:{fontSize:22}},a.e),
                    React.createElement("div",{style:{flex:1}},
                        React.createElement("div",{style:{fontSize: 15,fontWeight:600,color:"var(--ink)"}},a.crop),
                        React.createElement("div",{style:{fontSize: 14,color:"var(--muted)"}},"Target: "+a.target+" · Current: "+a.current)
                    ),
                    React.createElement("span",{className:"st "+(a.status==="triggered"?"st-a":"st-p")},a.status)
                ))
            ),
            React.createElement("div",{className:"card",style:{padding:22}},
                React.createElement("h3",{style:{color:"var(--ink)",marginBottom:14,fontSize:14,fontWeight:700}},"📲 Notification settings"),
                [["📧 Email Notifications","Order updates, payment confirmations","on"],["📱 WhatsApp Updates","Shipment tracking, delivery confirmation","on"],["✈️ Telegram Alerts","Price alerts, weather warnings","on"],["📊 Weekly Market Report","Every Monday, crop price summary","off"]].map(([t,d,s])=>
                    React.createElement("div",{key:t,style:{display:"flex",justifyContent:"space-between",alignItems:"center",padding:"12px 0",borderBottom:"1px solid rgba(27,29,26,.12)"}},
                        React.createElement("div",null,
                            React.createElement("div",{style:{fontSize: 15,color:"var(--ink)",fontWeight:600}},t),
                            React.createElement("div",{style:{fontSize: 14,color:"var(--muted)"}},d)
                        ),
                        React.createElement(Toggle,{on:s==="on",onChange:()=>{}})
                    )
                )
            )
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
            const res = await postJsonEndpoint("api/marketplace.php", { action: "order_detail", ref: r });
            if (res && res.data && res.data.success && res.data.order) {
                const o = res.data.order;
                setResult({ id: o.order_ref || r, status: o.status || "pending", payment: o.payment_status, total: o.total, eta: "", carrier: "", tracking: "" });
            } else {
                setResult(null);
                window.__iqpToast("No order found for \"" + r + "\" — check the reference", "warn");
            }
        } catch (_) { window.__iqpToast("Could not look up order — try again", "warn"); }
    };
    return React.createElement("div", { className: "afade", style: { maxWidth: 580, margin: "0 auto" } },
        React.createElement(SH, { title: "🔍 Track your order", sub: "Enter your order reference or tracking number" }),
        React.createElement("div", { className: "card", style: { padding: 32 } },
            React.createElement("div", { style: { display: "flex", gap: 10, marginBottom: 20 } },
                React.createElement("input", { "aria-label": "IQP-2026-XXXX or MLS-XXXX", className: "fi", placeholder: "IQP-2026-XXXX or MLS-XXXX", value: ref, onChange: e => setRef(e.target.value), onKeyDown: e => e.key === "Enter" && track(), style: { flex: 1 } }),
                React.createElement("button", { className: "btn btn-p", onClick: track }, "Track →")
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
                React.createElement("a", { href: "https://wa.me/2348148559017", target: "_blank", rel: "noopener noreferrer", className: "btn btn-sm", style: { background: "#25D366", color: "#fff" } }, "📱 WhatsApp Support")
            )
        )
    );
};

const AdminPrompt = () => React.createElement("div", { style: { maxWidth: 500, margin: "80px auto", textAlign: "center" }, className: "afade" }, React.createElement("div", { style: { fontSize: 48, marginBottom: 16 } }, "⚙️"), React.createElement("h2", { style: { color: "var(--ink)", marginBottom: 8 } }, "Admin panel"), React.createElement("p", { style: { color: "var(--muted)", marginBottom: 24, lineHeight: 1.7 } }, "The admin panel is available at a separate secure URL. Access it via your cPanel or the PHP admin interface."), React.createElement("div", { style: { display: "flex", gap: 12, justifyContent: "center", flexWrap: "wrap" } }, React.createElement("a", { href: "/admin/", className: "btn btn-gold btn-lg" }, "⚙️ Go to Admin Panel →"), React.createElement("a", { href: "/admin/index.php", className: "btn btn-g btn-lg" }, "📋 PHP Admin →")), React.createElement("p", { style: { color: "var(--muted)", fontSize: 14, marginTop: 20 } }, "Admin Panel: iqpbox.com/admin/ · Secured with session authentication"));
