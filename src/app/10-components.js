// ── Tiny components ────────────────────────────────────────
const Logo = ({ size = 36, alt = "IQP Farms" }) => React.createElement("img", { src: "/assets/images/logo-80.webp", srcSet: "/assets/images/logo-80.webp 1x, /assets/images/logo-160.webp 2x", alt, width: Math.round(size * 512 / 456), height: size, style: { display: "block" } });
const Toggle = ({ on, onChange }) => React.createElement("button", { className: `tgl${on ? " on" : ""}`, onClick: () => onChange(!on) });
const Pill = ({ label, cls = "bg", size = 11 }) => React.createElement("span", { className: `badge ${cls}`, style: { fontSize: size } }, label);
const Stat = ({ icon, value, label, change, dir, color }) => React.createElement("div", { className: "sc" }, React.createElement("div", { style: { display: "flex", justifyContent: "space-between", marginBottom: 10 } }, React.createElement("span", { style: { fontSize: 20 } }, icon), change && React.createElement("span", { style: { fontSize: 14, fontWeight: 700, color: dir === "up" ? "var(--green)" : "var(--pepper)" } }, (dir === "up" ? "↑" : "↓") + " " + change)), React.createElement("div", { className: "sv", style: { color: color || "var(--green)", "--n": Math.max(4, String(value).length) } }, value), React.createElement("div", { className: "sl" }, label));
// v15.9: a big number (money, scores) that shrinks to fit its box instead of spilling out of it
const FitNum = ({ value, max = 30, color, style }) => React.createElement("div", { className: "fitbox" }, React.createElement("div", { className: "fitnum", style: Object.assign({ color: color || "var(--green)", "--n": Math.max(4, String(value).length), "--max": max + "px" }, style || {}) }, value));
const SH = ({ title, sub, action }) => React.createElement("div", { style: { display: "flex", alignItems: "flex-end", justifyContent: "space-between", marginBottom: 20, flexWrap: "wrap", gap: 12 } }, React.createElement("div", null, React.createElement("h1", { style: { fontSize: 26, fontWeight: 800, color: "var(--ink)", marginBottom: 3, lineHeight: 1.2 } }, title), sub && React.createElement("p", { style: { fontSize: 15, color: "var(--muted)" } }, sub)), action);
const PBar = ({ pct, color = "var(--green)" }) => React.createElement("div", { className: "pb" }, React.createElement("div", { className: "pf", style: { width: `${pct}%`, background: color } }));
const InfoRow = ({ l, v }) => React.createElement("div", { style: { display: "flex", justifyContent: "space-between", padding: "9px 0", borderBottom: "1px solid rgba(27,29,26,.12)" } }, React.createElement("span", { style: { fontSize: 14, color: "var(--muted)" } }, l), React.createElement("span", { style: { fontSize: 15, fontWeight: 600, color: "var(--ink)" } }, v));

// ── Header ─────────────────────────────────────────────────
const Header = ({ nav, setNav, cart, user, setUser, notifCount, globalSearch, setGlobalSearch }) => {
    // Main links show in the bar; the rest are under "More". On phones everything is in the menu, plus the bottom bar.
    const main = [{ id: "shop", l: tr("Shop") }, { id: "marketplace", l: tr("Bulk buying") }, { id: "world3d", l: "Farm World" }];
    const more = [{ id: "features", l: "All features" }, { id: "messages", l: "Messages" }, { id: "ai", l: "IQP assistant" }, { id: "export", l: "Export hub" }, { id: "blog", l: "Blog" }, { id: "journey", l: "Our story" }, { id: "contact", l: "Contact" }, { id: "tracking", l: "Track an order" }];
    const [menuOpen, setMenuOpen] = React.useState(false);
    const [moreOpen, setMoreOpen] = React.useState(false);
    const [searchOpen, setSearchOpen] = React.useState(false);
    const [acctOpen, setAcctOpen] = React.useState(false);
    const acctRef = React.useRef(null);
    // The desktop account menu closes on Escape or a click anywhere else.
    React.useEffect(() => {
        if (!acctOpen) return;
        const out = (e) => { if (acctRef.current && !acctRef.current.contains(e.target)) setAcctOpen(false); };
        const key = (e) => { if (e.key === "Escape") setAcctOpen(false); };
        document.addEventListener("mousedown", out); document.addEventListener("keydown", key);
        return () => { document.removeEventListener("mousedown", out); document.removeEventListener("keydown", key); };
    }, [acctOpen]);
    const go = (id) => { setMenuOpen(false); setMoreOpen(false); setAcctOpen(false); if (id === "world3d") { location.href = "world/"; return; } setNav(id); };
    const handleLogout = async () => { try { await postJsonEndpoint("api/auth.php", { action: "logout" }); } catch (_) {} setUser(null); go("home"); };
    const linkStyle = (on) => ({ background: "none", border: 0, borderBottom: on ? "3px solid var(--green)" : "3px solid transparent", padding: "0 2px", minHeight: 44, fontWeight: 700, fontSize: 15, color: "var(--ink)", cursor: "pointer", fontFamily: "inherit" });
    const iconBtn = { minWidth: 44, minHeight: 44, display: "inline-flex", alignItems: "center", justifyContent: "center", gap: 6, background: "none", border: 0, borderRadius: 10, color: "var(--ink)", fontSize: 15, fontWeight: 700, cursor: "pointer", position: "relative", fontFamily: "inherit" };
    const badge = (n, bg) => n > 0 && React.createElement("span", { "aria-hidden": "true", className: "nbadge", key: "b" + n, style: { position: "absolute", top: 4, right: 2, background: bg, color: "#fff", borderRadius: 999, minWidth: 18, height: 18, padding: "0 5px", fontSize: 12, display: "flex", alignItems: "center", justifyContent: "center", fontWeight: 800 } }, n);
    const search = React.createElement("input", { className: "fi", type: "search", "aria-label": "Search produce", placeholder: "Search cassava, ginger, plantain…", value: globalSearch || "", onChange: e => setGlobalSearch && setGlobalSearch(e.target.value), onKeyDown: e => { if (e.key === "Enter") { setSearchOpen(false); go("shop"); } }, style: { background: "var(--field)", border: "1px solid var(--line)" } });
    return React.createElement("header", { className: "site-hdr", style: { position: "sticky", top: 0, zIndex: 200 } },
        React.createElement("div", { className: "wrapx", style: { display: "flex", alignItems: "center", gap: "clamp(8px, 3vw, 18px)", minHeight: 64 } },
            // Checkup F-10: the button is named by the words it shows ("IQP Farms Limited ..."), so voice control can reach it.
            React.createElement("button", { onClick: () => go("home"), title: "Home", style: { display: "flex", alignItems: "center", gap: 8, background: "none", border: 0, cursor: "pointer", padding: 0, flexShrink: 1, minWidth: 0 } },
                React.createElement(Logo, { size: 36, alt: "" }),
                React.createElement("span", { style: { textAlign: "left", lineHeight: 1.1, minWidth: 0 } }, React.createElement("span", { style: { display: "block", fontFamily: "var(--display)", fontSize: "clamp(15px, 4.2vw, 19px)", color: "var(--green)", overflowWrap: "normal" }, className: "brand-name" }, "IQP Farms", React.createElement("span", { className: "brand-ltd" }, " Limited")), React.createElement("span", { className: "brand-sub", style: { display: "block", fontSize: 14, color: "var(--muted)", whiteSpace: "nowrap" } }, "Innovative Quality Productions"), React.createElement("span", { className: "brand-sub", style: { display: "block", fontSize: 14, color: "var(--muted)", whiteSpace: "nowrap" } }, "Ibadan, Nigeria"))),
            React.createElement("nav", { className: "hm", "aria-label": "Main", style: { display: "flex", gap: 20, alignItems: "center" } },
                main.map(n => React.createElement("button", { key: n.id, onClick: () => go(n.id), "aria-current": nav === n.id ? "page" : undefined, style: linkStyle(nav === n.id) }, n.l)),
                React.createElement("div", { style: { position: "relative" } },
                    React.createElement("button", { onClick: () => setMoreOpen(v => !v), "aria-expanded": moreOpen, style: linkStyle(more.some(m => m.id === nav)) }, "More ▾"),
                    moreOpen && React.createElement("div", { role: "menu", style: { position: "absolute", top: "100%", left: 0, background: "#fff", border: "1px solid var(--line)", borderRadius: 12, boxShadow: "0 10px 30px rgba(27,29,26,.12)", padding: 6, minWidth: 200, zIndex: 300 } },
                        more.map(m => React.createElement("button", { key: m.id, role: "menuitem", onClick: () => go(m.id), style: { display: "block", width: "100%", textAlign: "left", minHeight: 44, padding: "0 12px", background: nav === m.id ? "var(--field)" : "none", border: 0, borderRadius: 8, fontSize: 15, fontWeight: 600, color: "var(--ink)", cursor: "pointer", fontFamily: "inherit" } }, m.l))))),
            React.createElement("div", { className: "hm", style: { flex: 1, maxWidth: 420 } }, search),
            React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 4, marginLeft: "auto" } },
                React.createElement("button", { className: "mobile-toggle", style: Object.assign({}, iconBtn, { display: "none" }), onClick: () => setSearchOpen(v => !v), "aria-label": "Search", "aria-expanded": searchOpen }, "🔍"),
                // Names hold the words and numbers people see, separated by spaces, so voice control matches them (checkup F-10).
                user && React.createElement("button", { onClick: () => go("notifications"), "aria-label": "Notifications" + (notifCount ? " " + notifCount + " new" : ""), style: iconBtn }, React.createElement("span", { "aria-hidden": "true" }, "🔔 "), badge(notifCount, "var(--pepper)")),
                React.createElement("button", { onClick: () => go("cart"), "aria-label": "Cart" + (cart ? " " + cart + " " + (cart === 1 ? "item" : "items") : ""), style: iconBtn }, React.createElement("span", { "aria-hidden": "true" }, "🛒 "), React.createElement("span", { className: "hm", style: { marginRight: cart > 0 ? 14 : 0 } }, "Cart "), badge(cart, "var(--green)")),
                user ? React.createElement("div", { className: "hm", ref: acctRef, style: { position: "relative" } },
                        React.createElement("button", { onClick: () => setAcctOpen(v => !v), "aria-expanded": acctOpen, "aria-haspopup": "menu", style: Object.assign({}, iconBtn, { padding: "0 10px", border: "1px solid var(--line)" }) }, (user.name || "Account").split(" ")[0] + " ▾"),
                        acctOpen && React.createElement("div", { role: "menu", style: { position: "absolute", top: "100%", right: 0, marginTop: 6, background: "#fff", border: "1px solid var(--line)", borderRadius: 12, boxShadow: "0 10px 30px rgba(27,29,26,.12)", padding: 6, minWidth: 200, zIndex: 300 } },
                            [["dashboard", "My account"], ["notifications", "Notifications"]].map(([id, l]) => React.createElement("button", { key: id, role: "menuitem", onClick: () => go(id), style: { display: "block", width: "100%", textAlign: "left", minHeight: 44, padding: "0 12px", background: "none", border: 0, borderRadius: 8, fontSize: 15, fontWeight: 600, color: "var(--ink)", cursor: "pointer", fontFamily: "inherit" } }, l)),
                            React.createElement("button", { role: "menuitem", onClick: () => { setAcctOpen(false); handleLogout(); }, style: { display: "block", width: "100%", textAlign: "left", minHeight: 44, padding: "0 12px", background: "none", border: 0, borderTop: "1px solid var(--line)", borderRadius: 0, fontSize: 15, fontWeight: 700, color: "var(--pepper)", cursor: "pointer", fontFamily: "inherit" } }, "Sign out")))
                     : React.createElement("button", { className: "hm btn btn-p btn-sm", onClick: () => go("login") }, "Sign in"),
                React.createElement("button", { className: "mobile-toggle", style: Object.assign({}, iconBtn, { display: "none" }), onClick: () => setMenuOpen(v => !v), "aria-expanded": menuOpen, "aria-controls": "mobile-nav", "aria-label": menuOpen ? "Close menu" : "Open menu" }, menuOpen ? "✕" : "☰"))),
        searchOpen && React.createElement("div", { className: "wrapx", style: { paddingBottom: 12 } }, search),
        menuOpen && React.createElement("nav", { id: "mobile-nav", "aria-label": "Menu", style: { borderTop: "1px solid var(--line)", background: "#fff", padding: "8px 16px 16px", maxHeight: "70vh", overflowY: "auto" } },
            main.concat(more).map(n => React.createElement("button", { key: n.id, onClick: () => go(n.id), "aria-current": nav === n.id ? "page" : undefined, style: { display: "block", width: "100%", textAlign: "left", minHeight: 48, background: "none", border: 0, borderBottom: "1px solid var(--line)", fontSize: 16, fontWeight: 600, color: "var(--ink)", cursor: "pointer", fontFamily: "inherit" } }, n.l)),
            user ? React.createElement("div", { style: { display: "flex", gap: 10, marginTop: 14 } }, React.createElement("button", { className: "btn btn-g", onClick: () => go("dashboard") }, "My account"), React.createElement("button", { className: "btn btn-danger", onClick: handleLogout }, "Sign out"))
                 : React.createElement("div", { style: { display: "flex", gap: 10, marginTop: 14 } }, React.createElement("button", { className: "btn btn-p", onClick: () => go("login") }, "Sign in"), React.createElement("button", { className: "btn btn-o", onClick: () => go("register") }, "Create account"))),
        React.createElement(LiveMarketTicker));
};
// Phone bottom bar: the five places people go most.
const BottomBar = ({ nav, setNav, user }) => {
    const items = [{ id: "home", l: tr("Home"), i: "🏠" }, { id: "shop", l: tr("Shop"), i: "🛍️" }, { id: "world3d", l: "Farm World", i: "🌍" }, { id: user ? "dashboard" : "tracking", l: tr("Orders"), i: "📦" }, { id: user ? "dashboard" : "login", l: user ? tr("Account") : tr("Sign in"), i: "👤" }];
    return React.createElement("nav", { className: "bottom-bar", "aria-label": "Quick links" }, items.map((it, k) => React.createElement("button", { key: k, "aria-current": nav === it.id && k !== 4 ? "page" : undefined, onClick: () => { if (it.id === "world3d") { location.href = "world/"; return; } setNav(it.id); window.scrollTo(0, 0); } }, React.createElement("span", { className: "ic", "aria-hidden": "true" }, it.i), it.l)));
};
// One help button (WhatsApp, IQP assistant, back to top) instead of three floating buttons.
const HelpButton = ({ setNav }) => {
    const [open, setOpen] = React.useState(false);
    const item = { display: "flex", alignItems: "center", gap: 10, minHeight: 44, padding: "0 14px", background: "none", border: 0, borderRadius: 8, fontSize: 15, fontWeight: 600, color: "var(--ink)", cursor: "pointer", textDecoration: "none", fontFamily: "inherit", width: "100%", textAlign: "left" };
    return React.createElement("div", { className: "help-fab", style: { position: "fixed", right: 16, zIndex: 850 } },
        open && React.createElement("div", { role: "menu", style: { position: "absolute", right: 0, bottom: 56, background: "#fff", border: "1px solid var(--line)", borderRadius: 12, boxShadow: "0 10px 30px rgba(27,29,26,.15)", padding: 6, width: 220 } },
            React.createElement("a", { role: "menuitem", style: item, href: `https://wa.me/${BRAND.whatsapp}`, target: "_blank", rel: "noopener" }, "💬 Chat on WhatsApp"),
            React.createElement("button", { role: "menuitem", style: item, onClick: () => { setOpen(false); try { window.dispatchEvent(new Event("iqp-agent-open")); } catch (_) { setNav("ai"); } } }, "🤖 Ask the IQP assistant"),
            React.createElement("button", { role: "menuitem", style: item, onClick: () => { setOpen(false); window.scrollTo({ top: 0, behavior: "smooth" }); } }, "↑ Back to top")),
        React.createElement("button", { onClick: () => setOpen(v => !v), "aria-expanded": open, "aria-label": "Help", style: { width: 48, height: 48, borderRadius: "50%", background: "var(--board)", color: "#fff", border: 0, fontSize: 20, fontWeight: 800, cursor: "pointer", boxShadow: "0 4px 14px rgba(27,29,26,.25)" } }, open ? "✕" : "?"));
};
// ── Product Card ───────────────────────────────────────────
const PCard = ({ p, onAdd, setNav }) => React.createElement("article", { className: "card card-h", style: { display: "flex", flexDirection: "column" } },
    React.createElement("a", { href: p.slug ? "/product/" + encodeURIComponent(p.slug) : "/shop", "aria-label": p.name, style: { display: "block", position: "relative", aspectRatio: "4 / 3", background: "var(--field)", overflow: "hidden" } },
        p.image_url ? React.createElement("img", { src: p.image_url, srcSet: p.image_srcset || undefined, sizes: "(max-width:600px) 50vw, 260px", alt: "", loading: "lazy", decoding: "async", width: 400, height: 300, style: { width: "100%", height: "100%", objectFit: "cover", display: "block" }, onError: function (e) { e.target.style.display = "none"; } })
                    : React.createElement("span", { "aria-hidden": "true", style: { display: "flex", alignItems: "center", justifyContent: "center", height: "100%", fontSize: 48 } }, p.emoji || "🌾"),
        p.nafdac_badge && React.createElement("span", { title: "NAFDAC number " + (p.nafdac_no || "") + " checked by IQP Farms", style: { position: "absolute", bottom: 8, left: 8, background: "#fff", color: "var(--green-dark)", padding: "3px 8px", borderRadius: 6, fontSize: 13, fontWeight: 800 } }, "✓ NAFDAC approved")),
    React.createElement("div", { style: { padding: "12px 14px 14px", display: "flex", flexDirection: "column", flex: 1 } },
        React.createElement("h2", { style: { fontSize: 17, lineHeight: 1.25, marginBottom: 2 } }, React.createElement("a", { href: p.slug ? "/product/" + encodeURIComponent(p.slug) : "/shop", style: { color: "var(--ink)", textDecoration: "none" } }, p.name)),
        React.createElement("p", { style: { color: "var(--muted)", fontSize: 14, marginBottom: 8 } }, [p.seller, p.origin].filter(Boolean).join(" · ")),
        React.createElement("p", { style: { marginBottom: 2 } }, React.createElement("span", { style: { fontFamily: "var(--display)", fontSize: 22, color: "var(--pepper)" } }, "₦" + Number(p.price).toLocaleString()), altPrice(p.price) ? React.createElement("span", { style: { fontSize: 13, color: "var(--muted)", marginLeft: 6 } }, altPrice(p.price)) : null, React.createElement("span", { style: { color: "var(--muted)", fontSize: 14 } }, " per " + (p.unit || "unit"))),
        React.createElement("p", { style: { color: "var(--muted)", fontSize: 14, marginBottom: 12 } }, (p.moq ? "Minimum order " + p.moq + " " + (p.unit || "") : "") + (p.reviews > 0 ? (p.moq ? " · " : "") + "★ " + Number(p.rating).toFixed(1) + " (" + p.reviews + ")" : "")),
        React.createElement("button", { className: "btn btn-p", style: { marginTop: "auto", width: "100%" }, onClick: e => { e.stopPropagation(); Motion.flyToCart(e.currentTarget.closest("article") && e.currentTarget.closest("article").querySelector("a"), e.currentTarget); onAdd && onAdd(p.id, p.moq || 1, p); } }, "Add to cart")));
// ── Instagram / Journey Section ────────────────────────────
const JourneySection = () => {
    // Instagram's embed script loads only on this page (not on every page of the site).
    useEffect(() => { if (document.getElementById("ig-embed-js")) { try { window.instgrm && window.instgrm.Embeds.process(); } catch (e) {} return; } const sc = document.createElement("script"); sc.id = "ig-embed-js"; sc.async = true; sc.src = "https://www.instagram.com/embed.js"; document.body.appendChild(sc); }, []);
    const story = [
        { icon: "🌱", year: "2014", title: "Founded in Ondo", desc: "IQP Farms Limited was born in the heart of Ondo State and the HQ was move to Oyo State with a mission: bringing innovative quality to Nigerian farms and connect African farmers to the world." },
        { icon: "🚀", year: "2018", title: "First Export", desc: "We shipped our first container of cassava gari, pepper, tomatoes and moringa powder to Europe." },
        { icon: "🌍", year: "2021", title: "IQP Farms Marketplace Launched", desc: "We opened our digital marketplace so other Nigerian farmers could sell alongside us." },
        { icon: "🛡️", year: "2025", title: "Escrow for every order", desc: "Today any Nigerian farmer or trader can list on IQP Farms, and every payment is held in escrow until the buyer confirms delivery." },
    ];
    return React.createElement("div", { style: { marginTop: 56 } }, React.createElement("div", { style: { textAlign: "center", marginBottom: 40 } }, React.createElement(Pill, { label: "Follow our farming journey", cls: "bg", size: 12 }), React.createElement("h2", { style: { fontSize: "clamp(24px,4vw,44px)", fontWeight: 900, color: "var(--ink)", margin: "16px 0 12px" } }, "See our farms at work"), React.createElement("p", { style: { color: "var(--green-dark)", fontSize: 15, maxWidth: 520, margin: "0 auto 22px", lineHeight: 1.7 } }, "Footage from our farms in Ibadan, Oyo State, filmed by IQP Farms Limited."), React.createElement("a", { href: BRAND.igUrl, target: "_blank", rel: "noopener noreferrer", className: "btn btn-ig btn-lg" }, "📱 Follow @" + BRAND.ig + " on Instagram →")), React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 10, marginBottom: 18 } }, React.createElement("div", { style: { width: 4, height: 26, background: "linear-gradient(180deg,var(--green),var(--green-dark))", borderRadius: 2 } }), React.createElement("h3", { style: { fontSize: 18, fontWeight: 800, color: "var(--ink)" } }, "📹 Farm reels & videos"), React.createElement(Pill, { label: "● LIVE FEED", cls: "bg", size: 10 })), React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(240px,1fr))", gap: 18, marginBottom: 40 } }, FARM_VIDEOS.map((v, i) => React.createElement("div", { key: i, className: "card card-h" }, React.createElement("a", { href: BRAND.igUrl, target: "_blank", rel: "noopener noreferrer", style: { display: "block" } }, React.createElement("div", { style: { height: 196, display: "flex", alignItems: "center", justifyContent: "center", background: v.bg, position: "relative" } }, React.createElement("span", { style: { fontSize: 68, filter: "drop-shadow(0 8px 16px rgba(27,29,26,.4))" } }, v.emoji), React.createElement("div", { style: { position: "absolute", width: 52, height: 52, borderRadius: "50%", background: "rgba(255,255,255,.15)", backdropFilter: "blur(8px)", border: "2px solid rgba(255,255,255,.4)", display: "flex", alignItems: "center", justifyContent: "center", fontSize: 20 } }, "▶"), React.createElement("div", { style: { position: "absolute", top: 10, left: 10, background: v.tagColor, color: "#000", padding: "3px 9px", borderRadius: 20, fontSize: 13, fontWeight: 800 } }, v.tag), React.createElement("div", { style: { position: "absolute", bottom: 10, right: 10, background: "rgba(27,29,26,.7)", color: "#fff", padding: "2px 7px", borderRadius: 8, fontSize: 14 } }, v.duration))), React.createElement("div", { style: { padding: 14 } }, React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 8, marginBottom: 7 } }, React.createElement("div", { style: { width: 26, height: 26, borderRadius: "50%", background: "linear-gradient(135deg,#833ab4,#fd1d1d,#fcb045)", display: "flex", alignItems: "center", justifyContent: "center", fontSize: 14 } }, "🌿"), React.createElement("span", { style: { color: "var(--green)", fontWeight: 700, fontSize: 14 } }, "@" + BRAND.ig), React.createElement("span", { style: { color: "var(--muted)", fontSize: 14, marginLeft: "auto" } }, v.date)), React.createElement("h4", { style: { fontSize: 15, fontWeight: 700, color: "var(--ink)", marginBottom: 6, lineHeight: 1.4 } }, v.title), React.createElement("a", { href: BRAND.igUrl, target: "_blank", rel: "noopener noreferrer", className: "btn btn-ig btn-sm", style: { width: "100%", display: "flex" } }, "📱 Watch on Instagram"))))), React.createElement("div", { style: { background: "#0a0010", border: "1px solid #F1EAFB", borderRadius: 24, padding: 24, marginBottom: 24 } }, React.createElement("div", { style: { height: 88, background: "linear-gradient(135deg,#833ab4,#fd1d1d,#f56040,#fcb045)", borderRadius: 14, display: "flex", alignItems: "center", justifyContent: "center", marginBottom: 18 } }, React.createElement("div", { style: { textAlign: "center" } }, React.createElement("p", { style: { color: "rgba(255,255,255,.9)", fontSize: 15, fontWeight: 700 } }, "Follow Our Farming Journey on Instagram"), React.createElement("p", { style: { color: "rgba(255,255,255,.7)", fontSize: 14, marginTop: 3 } }, "IQP Farms Limited · Ibadan, Oyo State, Nigeria 🇳🇬"))), React.createElement("div", { style: { display: "flex", gap: 14, alignItems: "flex-start", marginBottom: 16, flexWrap: "wrap" } }, React.createElement("div", { style: { width: 70, height: 70, borderRadius: "50%", background: "linear-gradient(135deg,#833ab4,#fd1d1d,#fcb045)", padding: 3, flexShrink: 0 } }, React.createElement("div", { style: { width: "100%", height: "100%", borderRadius: "50%", background: "linear-gradient(135deg,var(--field),var(--line))", display: "flex", alignItems: "center", justifyContent: "center", fontSize: 28 } }, "🌿")), React.createElement("div", { style: { flex: 1, minWidth: 180 } }, React.createElement("div", { style: { fontWeight: 900, color: "var(--ink)", fontSize: 17, marginBottom: 3 } }, "@" + BRAND.ig), React.createElement("div", { style: { color: "#5B2C91", fontSize: 14, marginBottom: 8 } }, "IQP Farms Limited · Innovative Quality Production"), React.createElement("div", { style: { display: "flex", gap: 16, fontSize: 14, flexWrap: "wrap" } }, [["128", "Posts"], ["14.7K", "Followers"], ["342", "Following"]].map(([v, l]) => React.createElement("span", { key: l }, React.createElement("strong", { style: { color: "var(--ink)" } }, v), " ", React.createElement("span", { style: { color: "var(--muted)" } }, l))))), React.createElement("a", { href: BRAND.igUrl, target: "_blank", rel: "noopener noreferrer", className: "btn btn-ig btn-sm" }, "📱 Follow")), React.createElement("p", { style: { color: "#5B2C91", fontSize: 15, lineHeight: 1.7, marginBottom: 16, maxWidth: 560 } }, "🌱 Urban Farm · RN: 764454 · Innovative Quality Production. Connecting tropical farm producers directly with global buyers. Fair prices, export-ready produce. HQ: Oloje street, Ibadan, Nigeria"), React.createElement("div", { style: { display: "flex", gap: 6, flexWrap: "wrap", marginBottom: 20 } }, ["#IQPFarms", "#IbadanFarms", "#NigeriaAgriculture", "#FarmToTable", "#OyoState", "#CassavaFarm", "#NigerianFarmer", "#TropicalFarms", "#AgricNigeria", "#MadeInNigeria", "#iqp24"].map(tag => React.createElement("a", { key: tag, href: BRAND.igUrl, target: "_blank", rel: "noopener noreferrer", style: { background: "rgba(168,85,247,.12)", border: "1px solid #6d28d9", color: "#c4b5fd", padding: "4px 10px", borderRadius: 20, fontSize: 14, fontWeight: 600, textDecoration: "none" } }, tag))), React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(3,1fr)", gap: 3, marginBottom: 16, borderRadius: 14, overflow: "hidden" } }, IG_POSTS.map((post, i) => React.createElement("a", { key: i, href: BRAND.igUrl, target: "_blank", rel: "noopener noreferrer", className: "ig-thumb", style: { background: post.bg } }, React.createElement("span", null, post.emoji), post.type === "reel" && React.createElement("div", { style: { position: "absolute", top: 5, right: 5, background: "rgba(27,29,26,.7)", borderRadius: 4, padding: "2px 5px", fontSize: 12, color: "#fff", fontWeight: 700 } }, "▶")))), React.createElement("div", { style: { display: "flex", gap: 10, flexWrap: "wrap" } }, React.createElement("a", { href: BRAND.igUrl, target: "_blank", rel: "noopener noreferrer", className: "btn btn-ig", style: { flex: 1, minWidth: 200 } }, "📱 Follow @" + BRAND.ig + " · See All Farm Videos →"), React.createElement("a", { href: BRAND.tiktok, target: "_blank", rel: "noopener noreferrer", className: "btn btn-sm", style: { background: "#010101", border: "1px solid #333", color: "#fff" } }, "🎵 TikTok"), React.createElement("a", { href: BRAND.youtube, target: "_blank", rel: "noopener noreferrer", className: "btn btn-sm", style: { background: "#CC0000", color: "#fff" } }, "▶️ YouTube"))), React.createElement("div", { style: { background: "#0f0018", border: "1px solid #F1EAFB", borderRadius: 24, padding: 24, marginBottom: 24 } }, React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 10, marginBottom: 16 } }, React.createElement("span", null, "📌"), React.createElement("h3", { style: { color: "#5B2C91", fontWeight: 800, fontSize: 15 } }, "Latest from Instagram · @iqp.2.4")), React.createElement("div", { style: { display: "flex", justifyContent: "center" } }, React.createElement("blockquote", { className: "instagram-media", "data-instgrm-permalink": "https://www.instagram.com/iqp.2.4/", "data-instgrm-version": "14", style: { background: "#fff", border: 0, borderRadius: 16, boxShadow: "0 0 1px 0 rgba(27,29,26,.5),0 1px 10px 0 rgba(0,0,0,.15)", margin: "1px auto", maxWidth: 540, minWidth: 326, padding: 0, width: "calc(100% - 2px)" } }, React.createElement("div", { style: { padding: 16 } }, React.createElement("a", { href: BRAND.igUrl, target: "_blank", rel: "noopener noreferrer", style: { background: "#f4f4f4", borderRadius: 4, display: "flex", alignItems: "center", textDecoration: "none" } }, React.createElement("div", { style: { background: "linear-gradient(135deg,#833ab4,#fd1d1d,#fcb045)", borderRadius: "50%", height: 40, width: 40, display: "flex", alignItems: "center", justifyContent: "center", fontSize: 20, margin: 8, flexShrink: 0 } }, "🌿"), React.createElement("div", { style: { padding: "0 8px" } }, React.createElement("div", { style: { fontWeight: 700, color: "#000" } }, "@iqp.2.4"), React.createElement("div", { style: { color: "var(--muted)", fontSize: 14 } }, "IQP Farms Limited · Ibadan, Nigeria 🇳🇬"))), React.createElement("p", { style: { padding: "14px 0 8px", color: "#262626", fontSize: 14, lineHeight: 1.6 } }, "IQP Farms (Innovative Quality Production) grows cassava, moringa, yam, scotch bonnet and more in Ibadan, Oyo State."), React.createElement("a", { href: BRAND.igUrl, target: "_blank", rel: "noopener noreferrer", className: "btn btn-ig", style: { width: "100%", display: "flex", marginTop: 10 } }, "📱 Open Instagram · @iqp.2.4")))), React.createElement("script", { async: true, src: "//www.instagram.com/embed.js" }), React.createElement("p", { style: { color: "var(--muted)", fontSize: 14, textAlign: "center", marginTop: 12 } }, "Tap above to see live posts from ", React.createElement("strong", { style: { color: "#5B2C91" } }, "@iqp.2.4"))), React.createElement("div", { className: "card", style: { padding: 32, marginBottom: 40 } }, React.createElement("h3", { style: { fontSize: 18, fontWeight: 800, color: "var(--ink)", marginBottom: 22, textAlign: "center" } }, "🌾 The IQP Farms story"), React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fit,minmax(220px,1fr))", gap: 18 } }, story.map(s => React.createElement("div", { key: s.year, style: { background: "var(--field)", borderRadius: 14, padding: 20, border: "1px solid var(--line)" } }, React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 10, marginBottom: 10 } }, React.createElement("span", { style: { fontSize: 28 } }, s.icon), React.createElement("span", { style: { background: "var(--green)", color: "#000", padding: "3px 10px", borderRadius: 20, fontSize: 14, fontWeight: 800 } }, s.year)), React.createElement("h4", { style: { color: "var(--green)", fontWeight: 700, marginBottom: 6 } }, s.title), React.createElement("p", { style: { color: "var(--green-dark)", fontSize: 14, lineHeight: 1.7 } }, s.desc))))));
};
// ── HOME PAGE ──────────────────────────────────────────────

// ── Lightweight markdown renderer for AI answers ────────────
const renderMD = (text) => {
    // [text](https://...) links (checkup F-14): https only, never javascript: or data:; other sites open in a new tab.
    const links = (s, k) => String(s).split(/\[([^\]]{1,200})\]\((https:\/\/[^\s)]{1,500})\)/g).map((p, i, arr) => {
        if (i % 3 === 0) return p;
        if (i % 3 === 2) return null;
        const url = arr[i + 1]; let own = false;
        try { own = new URL(url).hostname.replace(/^www\./, "") === location.hostname.replace(/^www\./, ""); } catch (_) { return p; }
        return React.createElement("a", own ? { key: k + "-" + i, href: url } : { key: k + "-" + i, href: url, target: "_blank", rel: "nofollow noopener noreferrer" }, p);
    });
    const bold = (s) => {
        const parts = String(s).split(/\*\*(.+?)\*\*/g);
        return parts.map((p, i) => i % 2 ? React.createElement("strong", { key: i, style: { color: "var(--green-dark)" } }, links(p, i)) : links(p, i));
    };
    return String(text).split("\n").map((ln, i) => {
        const t = ln.trim();
        if (!t) return React.createElement("div", { key: i, style: { height: 6 } });
        if (t.startsWith("### ")) return React.createElement("div", { key: i, style: { fontWeight: 800, color: "var(--ink)", marginTop: 8 } }, bold(t.slice(4)));
        if (t.startsWith("## "))  return React.createElement("div", { key: i, style: { fontWeight: 900, fontSize: 14, color: "var(--green)", marginTop: 10 } }, bold(t.slice(3)));
        if (t.startsWith("# "))   return React.createElement("div", { key: i, style: { fontWeight: 900, fontSize: 15, color: "var(--green)", marginTop: 10 } }, bold(t.slice(2)));
        if (/^[-•]\s/.test(t) || t.startsWith("✅"))
            return React.createElement("div", { key: i, style: { paddingLeft: 14, position: "relative" } },
                React.createElement("span", { style: { position: "absolute", left: 0, color: "var(--green)" } }, t.startsWith("✅") ? "✅" : "•"),
                bold(t.replace(/^([-•]|✅)\s*/, "")));
        return React.createElement("div", { key: i }, bold(t));
    });
};

// ── Auto-sliding product carousel (slides left, infinite) ──
const ProductCarousel = ({ products, onAdd, setNav }) => {
    const items = products.slice().sort((a, b) => (((b.image_url ? 1 : 0) - (a.image_url ? 1 : 0)) || ((b.reviews || 0) - (a.reviews || 0)))).slice(0, 14);
    const [idx, setIdx] = React.useState(0);
    const [anim, setAnim] = React.useState(true);
    const [paused, setPaused] = React.useState(false);
    const [step, setStep] = React.useState(236);
    const trackRef = React.useRef(null);
    // measure real card width + gap (responsive)
    React.useEffect(() => {
        const measure = () => {
            const t = trackRef.current;
            if (t && t.firstChild && t.firstChild.offsetWidth) setStep(t.firstChild.offsetWidth + 16);
        };
        measure();
        window.addEventListener("resize", measure);
        return () => window.removeEventListener("resize", measure);
    }, [items.length]);
    // autoplay: slide LEFT one card every 3.5s
    React.useEffect(() => {
        if (paused || items.length <= 1) return;
        const t = setInterval(() => { setAnim(true); setIdx(i => i + 1); }, 3500);
        return () => clearInterval(t);
    }, [paused, items.length]);
    // seamless wrap: after sliding past the first copy, snap back without animation
    const onEnd = () => {
        if (idx >= items.length) {
            setAnim(false);
            setIdx(i => i - items.length);
        }
    };
    React.useEffect(() => {
        if (!anim) { const r = requestAnimationFrame(() => setAnim(true)); return () => cancelAnimationFrame(r); }
    }, [anim]);
    if (!items.length) return null;
    const doubled = items.concat(items);
    const prev = () => { setAnim(true); setIdx(i => (i <= 0 ? items.length - 1 : i - 1)); };
    const next = () => { setAnim(true); setIdx(i => i + 1); };
    return React.createElement("div", { className: "pc-wrap",
        onMouseEnter: () => setPaused(true), onMouseLeave: () => setPaused(false),
        onTouchStart: () => setPaused(true), onTouchEnd: () => setTimeout(() => setPaused(false), 4000) },
        React.createElement("div", { style: { display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 14 } },
            React.createElement("h3", { style: { fontSize: 18, fontWeight: 800, color: "var(--ink)" } }, "🔥 Most popular this week"),
            React.createElement("button", { className: "btn btn-g btn-sm", onClick: () => setNav("shop") }, "View all →")),
        React.createElement("button", { className: "pc-arrow", style: { left: 6 }, "aria-label": "Previous", onClick: prev }, "‹"),
        React.createElement("button", { className: "pc-arrow", style: { right: 6 }, "aria-label": "Next", onClick: next }, "›"),
        React.createElement("div", { style: { overflow: "hidden" } },
            React.createElement("div", { ref: trackRef, className: "pc-track", onTransitionEnd: onEnd,
                style: { transform: "translateX(-" + (idx * step) + "px)", transition: anim ? "transform .55s cubic-bezier(.4,0,.2,1)" : "none" } },
                doubled.map((p, i) => React.createElement("div", { key: p.id + "-" + i, className: "pc-card" },
                    React.createElement(PCard, { p, onAdd, setNav }))))));
};

// Homepage numbers come from /api/stats.php (counted from the database). A number below the admin's display floor
// comes back null and is not shown; with none to show, the tiles become an invitation to sell.
const HomeStats = ({ setNav }) => {
    const [st, setSt] = useState(null);
    useEffect(() => { let on = true; getJsonEndpoint("api/stats.php", {}).then(r => { if (on && r && r.data && r.data.success) setSt(r.data.stats || {}); else if (on) setSt({}); }).catch(() => { if (on) setSt({}); }); return () => { on = false; }; }, []);
    if (st === null) return null;
    const tiles = [
        { icon: "🧑‍🌾", v: st.sellers, l: "Sellers with live products" },
        { icon: "🌿", v: st.products, l: "Live products" },
        { icon: "📦", v: st.paid_orders, l: "Paid orders" },
        { icon: "🗺️", v: st.states, l: "States with a market stall" },
    ].filter(t => t.v !== null && t.v !== undefined);
    if (!tiles.length) return React.createElement("div", { className: "card", style: { padding: 22, marginBottom: 28, display: "flex", flexWrap: "wrap", gap: 16, alignItems: "center", justifyContent: "space-between" } },
        React.createElement("div", null, React.createElement("h2", { style: { fontSize: 20, color: "var(--ink)", marginBottom: 6 } }, "Be one of the first sellers on IQP Farms"),
            React.createElement("p", { style: { color: "var(--green-dark)", fontSize: 14 } }, "List your produce free and reach buyers looking for Nigerian farm products.")),
        React.createElement("button", { className: "btn btn-p btn-lg", onClick: () => setNav("register") }, "Start selling"));
    return React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fit,minmax(180px,1fr))", gap: 16, marginBottom: 28 } },
        tiles.map(t => React.createElement(Stat, { key: t.l, icon: t.icon, value: Number(t.v).toLocaleString(), label: t.l })));
};
// The price board shows the latest checked prices (staff-entered, or imported from the World Bank and WFP), each with
// its date and source, never invented ones. v15.26: per kg (or crate, litre), and what the crop sells for on IQP now.
const PriceBoard = () => {
    const [rows, setRows] = useState(null);
    useEffect(() => { let on = true; getLatestPrices().then(r => { const d = r && r.data; if (on) setRows((d && (d.data || d.prices)) || []); }).catch(() => on && setRows([])); return () => { on = false; }; }, []);
    const day = (t) => { try { return new Date(String(t).replace(" ", "T")).toLocaleDateString("en-NG", { day: "numeric", month: "short" }); } catch (e) { return ""; } };
    const list = (rows || []).slice().sort((a, b) => (a.stale ? 1 : 0) - (b.stale ? 1 : 0)).slice(0, 5);   // fresh first; older than 7 days greyed
    return React.createElement("section", { "aria-labelledby": "pb-h", className: "price-board", style: { color: "var(--board-ink)", borderRadius: "var(--r-sign)", padding: "24px 26px", display: "flex", flexDirection: "column", justifyContent: "space-between" } },
        React.createElement("div", null, React.createElement("h2", { id: "pb-h", style: { fontSize: 20, color: "var(--plantain)", marginBottom: 12 } }, "Market prices this week"),
            rows === null ? React.createElement("p", { style: { color: "#C9D1C5" } }, "Loading prices…")
            : list.length ? list.map((r, i) => React.createElement("div", { key: r.crop, className: "pb-row" + (r.stale ? " stale" : ""), "data-i": i, style: { display: "flex", justifyContent: "space-between", gap: 12, borderBottom: "1px dashed rgba(255,255,255,.25)", padding: "9px 0", fontSize: 16, opacity: r.stale ? .6 : 1 } },
                React.createElement("span", null, r.crop, r.stale ? React.createElement("small", { style: { display: "block", fontSize: 13, color: "#B9C2B6" } }, "last updated " + day(r.recorded_at) + (r.source ? " · " + r.source : "")) : null), React.createElement("span", { style: { textAlign: "right" } }, React.createElement("b", { style: { fontFamily: "var(--display)", fontWeight: 400, whiteSpace: "nowrap" } }, "₦" + Number(r.price).toLocaleString(), React.createElement("small", { style: { fontFamily: "var(--body)", fontSize: 13, color: "#C9D1C5" } }, " /" + (r.per || "kg"))), r.iqp_now ? React.createElement("small", { style: { display: "block", fontSize: 13, color: "var(--plantain)" } }, "On IQP now ₦" + Math.round(r.iqp_now).toLocaleString()) : null)))
            : React.createElement("p", { style: { color: "#C9D1C5", fontSize: 15 } }, "Prices appear here once the daily check brings them in from the World Bank and WFP, or IQP staff add them.")),
        list.length && !list[0].stale ? React.createElement("p", { style: { color: "#B9C2B6", fontSize: 14, marginTop: 10 } }, "Updated " + day(list[0].recorded_at) + (list[0].source ? " · " + list[0].source : "")) : null);
};
const HomePage = ({ setNav, onAddCart, products, setGlobalSearch }) => {
    const catalog = products && products.length ? products : PRODUCTS_FALLBACK;
    const step = (t, d) => React.createElement("div", { className: "card", style: { padding: 20 } }, React.createElement("h3", { style: { fontSize: 18, color: "var(--green)", marginBottom: 6 } }, t), React.createElement("p", { style: { fontSize: 15 } }, d));
    return React.createElement("div", { className: "afade" },
        React.createElement("section", { className: "home-hero", style: { display: "grid", gridTemplateColumns: "1.1fr .9fr", gap: 24, alignItems: "stretch", marginBottom: 28 } },
            React.createElement("div", { className: "sign hero-sign", style: { borderRadius: "var(--r-sign)", padding: "clamp(24px,4vw,40px)" } },
                React.createElement("h1", { className: "hero-words", style: { fontSize: "clamp(34px,5.2vw,58px)", lineHeight: 1.02, marginBottom: 16 } }, "Fresh from the farm, paid through escrow.".split(" ").map((w, i, a) => React.createElement(React.Fragment, { key: i }, React.createElement("span", { className: "hw", style: { "--i": i } }, w), i < a.length - 1 ? " " : null))),
                React.createElement("p", { style: { fontSize: 18, maxWidth: "42ch", marginBottom: 24 } }, "Buy cassava, yam, ginger, pepper and plantain from farmers and traders across Nigeria. Sellers are paid only after you confirm delivery."),
                React.createElement("div", { style: { display: "flex", gap: 10, flexWrap: "wrap" } },
                    React.createElement("button", { className: "btn btn-p btn-lg", onClick: () => setNav("shop") }, "Shop produce"),
                    React.createElement("button", { className: "btn btn-o btn-lg", onClick: () => setNav("marketplace") }, "Ask for a bulk quote"))),
            React.createElement(PriceBoard)),
        React.createElement(GariStory, { setNav, setGlobalSearch }),
        React.createElement("div", { style: { display: "flex", justifyContent: "space-between", alignItems: "baseline", gap: 12, margin: "8px 0 14px", flexWrap: "wrap" } },
            React.createElement("h2", { style: { fontSize: 28 } }, "Fresh from our sellers"),
            React.createElement("button", { className: "btn btn-g btn-sm", onClick: () => setNav("shop") }, "See all produce")),
        catalog.length ? React.createElement("div", { className: "pgrid home-only-4", style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(220px,1fr))", gap: 18, marginBottom: 32 } }, catalog.slice(0, 8).map(p => React.createElement(PCard, { key: p.id, p, onAdd: onAddCart, setNav })))
            : React.createElement("p", { className: "empty-hint" }, "No products are listed yet. Sellers: create an account to list yours."),
        React.createElement(HomeStats, { setNav }),
        React.createElement(HomeFeaturesBand, { setNav }),
        React.createElement("h2", { style: { fontSize: 28, margin: "8px 0 4px" } }, "How buying works"),
        React.createElement("p", { style: { color: "var(--muted)", marginBottom: 14 } }, "Three steps, the same for one bag or a truckload."),
        React.createElement("div", { className: "gr3 steps", style: { display: "grid", gridTemplateColumns: "repeat(3,1fr)", gap: 16, marginBottom: 32 } },
            step("1. Order or request a quote", "Pick a product, or post what you need and let sellers quote."),
            step("2. Pay into escrow", "Pay online. Each seller's share is held in escrow until you confirm."),
            step("3. Confirm delivery", "Check the goods, confirm, and the seller is paid.")),
        React.createElement("div", { className: "gr2", style: { display: "grid", gridTemplateColumns: "1fr 1fr", gap: 16, marginBottom: 24 } },
            React.createElement("section", { style: { background: "var(--green)", color: "#fff", borderRadius: "var(--r-card)", padding: 28 } },
                React.createElement("h2", { style: { color: "#fff", fontSize: 26, marginBottom: 8 } }, "Walk the market in 3D"),
                React.createElement("p", { style: { color: "#D5E8DA", marginBottom: 18 } }, "Visit markets in Farm World, open a seller's stall and talk to them while you shop."),
                React.createElement("a", { className: "btn btn-gold", href: "world/" }, "Open Farm World")),
            React.createElement("section", { className: "card hm", style: { padding: 28 } },
                React.createElement("h2", { style: { fontSize: 26, marginBottom: 8 } }, "Sell on IQP Farms"),
                React.createElement("p", { style: { color: "var(--muted)", marginBottom: 18 } }, "List your produce, answer bulk requests and get paid through escrow when the buyer confirms delivery."),
                React.createElement("button", { className: "btn btn-p", onClick: () => setNav("register") }, "Start selling"))));
};
