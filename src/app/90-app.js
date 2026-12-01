// ── MAIN APP ───────────────────────────────────────────────
function IQPBoxUltra() {
    const FEATURE_TABS = ["farmpass","iqpscore","cropchain","weather","insurance","lend","farmstore","farmwork","community"];
    const VALID_TABS = ["home","shop","marketplace","ai","journey","export",...FEATURE_TABS.filter(t => ((window.__iqpSettings || {}).features || []).includes(t)),"login","forgot","reset","register","dashboard","contact","cart","privacy","terms","blog","order-detail","tracking","notifications","admin"];
    const resolveInitialTab = () => {
        const params = new URLSearchParams(window.location.search);
        if (params.get("reset_token")) return "reset";
        const tab = params.get("tab");
        return tab && VALID_TABS.includes(tab) ? tab : "home";
    };
    const [nav, setNavRaw] = useState(resolveInitialTab);
    const setNav = useCallback((tab) => {
        setNavRaw(tab);
        try {
            const url = new URL(window.location.href);
            if (tab === "home") url.searchParams.delete("tab");
            else url.searchParams.set("tab", tab);
            window.history.replaceState({}, "", url.pathname + url.search);
        } catch (_) {}
    }, []);
    const [gateways, setGateways] = useState(GATEWAYS);
    const [cart, setCart] = useState(0);
    const [products, setProducts] = useState(PRODUCTS_FALLBACK);
    const [user, setUser] = useState(null);
    const [orderId, setOrderId] = useState(null);
    const [notifCount, setNotifCount] = useState(0);
    const [globalSearch, setGlobalSearch] = useState("");
    const refreshCart = useCallback(async () => {
        if (!user) { setCart(0); return; }
        try {
            const { data } = await postJsonEndpoint("api/marketplace.php", { action: "cart" });
            if (data && data.success && data.cart) setCart(data.cart.count || 0);
        } catch (_) {}
    }, [user]);
    const addToCart = useCallback(async (productId, qty = 1) => {
        if (!user) { setNav("login"); return; }
        try {
            const { data } = await postJsonEndpoint("api/marketplace.php", { action: "cart_add", product_id: productId, qty });
            if (data && data.success && data.cart) {
                setCart(data.cart.count || 0);
            } else if (data && data.message) {
                alert(data.message);
            }
        } catch (_) { alert("Could not add to cart."); }
    }, [user, setNav]);
    useEffect(() => { document.title = "IQP Farms Marketplace — Ibadan, Nigeria 🇳🇬 | Innovative Quality Production"; }, []);
    useEffect(() => {
        (async () => {
            try {
                try { const nres = await getJsonEndpoint("api/notifications.php", { action: "list" }); if (nres && nres.data && nres.data.success) setNotifCount(nres.data.unread || 0); } catch(_) {}
                try { const sres = await getJsonEndpoint("api/settings.php", {}); if (sres && sres.data && sres.data.success && sres.data.settings) { window.__iqpSettings = Object.assign(window.__iqpSettings, sres.data.settings); } } catch(_) {}
                const { data } = await getJsonEndpoint("api/marketplace.php", { action: "products", listing: "company" });
                if (data && data.success && data.products && data.products.length) {
                    setProducts(data.products.map(p => Object.assign({}, p, {
                        id: Number(p.id), price: Number(p.price), moq: Number(p.moq || 1), stock: Number(p.stock || 0),
                        rating: Number(p.rating || 0),
                        emoji: p.emoji || "🌾",
                        image_url: (p.image_path && p.image_path.length > 4) ? (p.image_path.startsWith("http") ? p.image_path : "/" + p.image_path.replace(/^\//, "")) : null,
                        reviews: Number(p.reviews_count != null ? p.reviews_count : (p.reviews || 0)),
                        seller: p.seller || p.seller_name || "IQP Farms Ltd",
                        cat: p.cat || p.category_name || "Farm Produce",
                    })));
                }
            } catch (_) {}
        })();
    }, []);
    useEffect(() => {
        let cancelled = false;
        (async () => {
            try {
                const { data } = await postJsonEndpoint("api/auth.php", { action: "me" });
                if (!cancelled && data && data.success) {
                    if (data.user) setUser(data.user);
                    if (data.csrf_token) setCsrfToken(data.csrf_token);
                    if (data.user) {
                        const cartRes = await postJsonEndpoint("api/marketplace.php", { action: "cart" });
                        if (cartRes.data && cartRes.data.success && cartRes.data.cart) setCart(cartRes.data.cart.count || 0);
                    }
                }
            } catch (_) {}
        })();
        return () => { cancelled = true; };
    }, []);
    useEffect(() => {
        if (!user) { setCart(0); return; }
        refreshCart();
    }, [user, refreshCart]);
    const pages = {
        home: React.createElement(HomePage, { setNav, onAddCart: addToCart, products }),
        shop: React.createElement(ShopPage, { onAddCart: addToCart, setNav, products , globalSearch}),
        marketplace: React.createElement(MarketplacePage, { user, setNav }),
        ai: React.createElement(AIPage, { user, setNav }),
        journey: React.createElement("div", { className: "afade", style: { maxWidth: 1400, margin: "0 auto" } }, React.createElement(JourneySection)),
        export: React.createElement(GlobalExportPage),
        farmpass: React.createElement(GlobalExportPage),
        iqpscore: React.createElement(GlobalExportPage),
        cropchain: React.createElement(GlobalExportPage),
        weather: React.createElement(GlobalExportPage),
        insurance: React.createElement(GlobalExportPage),
        lend: React.createElement(GlobalExportPage),
        farmstore: React.createElement(GlobalExportPage),
        farmwork: React.createElement(GlobalExportPage),
        community: React.createElement(GlobalExportPage),
        login: React.createElement(LoginPage, { setNav, setUser }),
        forgot: React.createElement(ForgotPage, { setNav }),
        reset: React.createElement(ResetPage, { setNav }),
        register: React.createElement(RegisterPage, { setNav, setUser }),
        dashboard: React.createElement(DashboardPage, { user, setNav }),
        contact: React.createElement(ContactPage, { user }),
        cart: React.createElement(CartPage, { gateways, user, setNav, setOrderId, refreshCart }),
        privacy: React.createElement(PrivacyPage),
        terms: React.createElement(TermsPage),
        blog: React.createElement(BlogPage, { setNav }),
        "order-detail": React.createElement(OrderDetailPage, { user, setNav, orderId }),
        tracking: React.createElement(TrackingPage, { setNav }),
        notifications: React.createElement(NotificationsPage, { user, setNav }),
        messages: React.createElement(MessagesPage, { user, setNav }),
        admin: React.createElement(AdminPrompt),
    };
    const isAdmin = nav === "admin";
    const featureOff = ["farmpass","iqpscore","cropchain","weather","insurance","lend","farmstore","farmwork","community"].includes(nav) && !(((window.__iqpSettings || {}).features || []).includes(nav));
    const content = (!featureOff && pages[nav]) || pages.home;
    return React.createElement(React.Fragment, null, React.createElement("style", null, css), React.createElement("div", { style: { minHeight: "100vh", background: "#0a0f0a" } }, React.createElement(Header, { nav, setNav, cart, user, setUser, notifCount, globalSearch, setGlobalSearch }), React.createElement("main", { style: { maxWidth: 1400, margin: "0 auto", padding: "26px 20px 60px" } }, content), React.createElement(Footer, { setNav }), React.createElement("div", { style: { position: "fixed", right: 16, bottom: 80, display: "flex", flexDirection: "column", gap: 10, zIndex: 9000 } }, [{ svg: "whatsapp", bg: "#25D366", href: `https://wa.me/${BRAND.whatsapp}`, t: "Chat on WhatsApp" }, { i: "🤖", bg: "#16a34a", t: "AI Advisor", fn: () => setNav("ai") }, { i: "↑", bg: "#111827", t: "Back to top", fn: () => window.scrollTo({ top: 0, behavior: "smooth" }) }].map((b, i) => React.createElement("a", { key: i, href: b.href || "#", onClick: b.fn ? e => { e.preventDefault(); b.fn(); } : undefined, title: b.t, style: { width: 44, height: 44, borderRadius: "50%", background: b.bg, display: "flex", alignItems: "center", justifyContent: "center", fontSize: 18, color: "#fff", boxShadow: "0 4px 14px rgba(0,0,0,.5)", cursor: "pointer", textDecoration: "none" } }, b.svg ? React.createElement(SocialIcon, { name: b.svg, size: 22 }) : b.i)))));
}
// Mount
(function () {
    var container = document.getElementById("root");
    if (container && window.ReactDOM) {
        var root = ReactDOM.createRoot(container);
        root.render(React.createElement(IQPBoxUltra));
        setTimeout(function () {
            var s = document.getElementById("splash");
            if (s) {
                s.classList.add("hide");
                setTimeout(function () { if (s.parentNode)
                    s.parentNode.removeChild(s); }, 600);
            }
        }, 900);
    }
})();
