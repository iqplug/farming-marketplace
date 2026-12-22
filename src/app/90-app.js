// ── ADDRESSES ──────────────────────────────────────────────
// Same map as app/Http/PageRenderer.php: /shop, /b2b, /product/<slug>, /rfq/<id>, /blog/<slug>, /orders/<ref>, /farm-world, /<tab>.
const APP_TABS = ["shop","features","faq","prices","haulage","ai","journey","export","farmpass","iqpscore","cropchain","weather","insurance","lend","login","forgot","reset","register","dashboard","contact","cart","privacy","terms","blog","tracking","notifications","messages"];
const PAGE_TITLES = { home: "Farm produce from Nigeria, paid through escrow", farm: "Farm journeys", features: "Everything IQP Farms does", shop: "Shop farm produce", prices: "Farm produce prices in Nigeria", haulage: "Haulage board", marketplace: "Bulk buying", blog: "Blog", ai: "AI farm advisor", journey: "Our story", export: "Export hub", login: "Sign in", register: "Create an account", dashboard: "Your account", contact: "Contact us", faq: "Questions and answers", cart: "Your cart", privacy: "Privacy policy", terms: "Terms of use", tracking: "Track an order", notifications: "Notifications", messages: "Messages", "order-detail": "Your order", world3d: "Farm World", notfound: "Page not found" };
function routeFromPath(pathname) {
    const seg = String(pathname || "/").replace(/^\/+|\/+$/g, "").split("/").filter(Boolean).map((x) => { try { return decodeURIComponent(x); } catch (_) { return x; } });
    if (!seg.length) return { tab: "home", arg: null };
    const [a, b] = seg;
    if (seg.length === 1 && a === "b2b") return { tab: "marketplace", arg: null };
    if (seg.length === 2 && a === "shop") return { tab: "shop", arg: b };
    if (seg.length === 2 && a === "rfq") return { tab: "marketplace", arg: b };
    if (seg.length === 2 && a === "product") return { tab: "product", arg: b };
    if (seg.length <= 2 && a === "blog") return { tab: "blog", arg: b || null };
    if (seg.length <= 2 && a === "orders") return { tab: "order-detail", arg: b || null };
    if (seg.length === 1 && a === "farm-world") return { tab: "world3d", arg: null };
    if (seg.length === 2 && a === "bag") return { tab: "bag", arg: b };
    if (seg.length <= 2 && a === "farm") return { tab: "farm", arg: b || null };
    if (seg.length === 1 && APP_TABS.includes(a)) return { tab: a, arg: null };
    return { tab: "notfound", arg: null };
}
function pathForRoute(tab, arg) {
    const e = encodeURIComponent;
    if (tab === "home") return "/";
    if (tab === "marketplace") return arg ? "/rfq/" + e(arg) : "/b2b";
    if (tab === "product") return "/product/" + e(arg || "");
    if (tab === "shop") return arg ? "/shop/" + e(arg) : "/shop";
    if (tab === "blog") return arg ? "/blog/" + e(arg) : "/blog";
    if (tab === "order-detail") return arg ? "/orders/" + e(arg) : "/orders";
    if (tab === "world3d") return "/farm-world";
    if (tab === "bag") return "/bag/" + e(arg || "");
    if (tab === "farm") return arg ? "/farm/" + e(arg) : "/farm";
    if (tab === "notfound") return window.location.pathname;
    return "/" + tab;
}
function isAppPath(p) {
    if (/\.[a-z0-9]+$/i.test(p) || /^\/(world|admin|api|assets|uploads|errors)(\/|$)/.test(p)) return false;
    return routeFromPath(p).tab !== "notfound";
}

// ── v15.11: a Back button at the top of every page except the home page ──────────────────
// Goes back one step when the person came from another IQP page; otherwise (opened from a link or a bookmark) it goes to
// the page above this one. Product, order and blog-post pages keep their own back link, so they do not get a second one.
const BACK_PARENT = { product: ["shop", "Shop"], "order-detail": ["dashboard", "My dashboard"], blog: ["blog", "All posts"], tracking: ["dashboard", "My dashboard"],
    messages: ["dashboard", "My dashboard"], notifications: ["dashboard", "My dashboard"], cart: ["shop", "Shop"], reset: ["login", "Sign in"] };
function BackButton({ nav, navArg, setNav, steps }) {
    if (nav === "home" || nav === "product" || nav === "order-detail" || (nav === "blog" && navArg)) return null;
    const parent = BACK_PARENT[nav] || ["home", "Home"];
    const sameSiteReferrer = (() => { try { return !!document.referrer && new URL(document.referrer).origin === window.location.origin; } catch (_) { return false; } })();
    const canGoBack = steps.current > 0 || (sameSiteReferrer && window.history.length > 1);
    return React.createElement("button", { type: "button", className: "back-btn", onClick: () => { if (canGoBack) window.history.back(); else setNav(parent[0]); },
        "aria-label": canGoBack ? "Back to the previous page" : "Back to " + parent[1] }, "← ", canGoBack ? "Back" : parent[1]);
}

// ── MAIN APP ───────────────────────────────────────────────
function IQPBoxUltra() {
    const [route, setRoute] = useState(() => {
        const params = new URLSearchParams(window.location.search);
        if (params.get("reset_token")) return { tab: "reset", arg: null };
        const r = window.__iqpRoute || routeFromPath(window.location.pathname);
        return { tab: r.tab || "home", arg: r.arg || null };
    });
    const nav = route.tab, navArg = route.arg;
    const inAppSteps = useRef(0);   // v15.11: pages moved through inside the app, so "Back" knows it can go back
    const setNav = useCallback((tab, arg) => {
        if (tab === "admin") { window.location.href = "/admin/"; return; }
        // The FAQ and category pages take their content from the server page, so open them as a full page load
        if (tab === "faq" || tab === "prices" || tab === "bag" || (tab === "shop" && arg)) { window.location.href = pathForRoute(tab, arg == null ? null : String(arg)); return; }
        const next = { tab, arg: arg == null ? null : String(arg) };
        // glide only when the page really changes (a dashboard tab or a re-render asking for the same page does not)
        if (pathForRoute(next.tab, next.arg) === window.location.pathname) setRoute(next);
        else Motion.navigate(() => setRoute(next), "forward");
        try {
            const path = pathForRoute(next.tab, next.arg);
            if (path !== window.location.pathname) { window.history.pushState(next, "", path); inAppSteps.current += 1; }
            window.scrollTo(0, 0);
            if (PAGE_TITLES[tab]) document.title = PAGE_TITLES[tab] + " | IQP Farms";
        } catch (_) {}
    }, []);
    useEffect(() => {
        const onPop = () => { inAppSteps.current = Math.max(0, inAppSteps.current - 1); const r = routeFromPath(window.location.pathname); Motion.navigate(() => setRoute(r), "back"); };
        // Same-site links (/shop, /product/x, /blog/y ...) move inside the app instead of reloading the page.
        const onClick = (e) => {
            if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
            const a = e.target.closest ? e.target.closest("a[href]") : null;
            if (!a || a.target || a.hasAttribute("download")) return;
            // "#main" and other same-page anchors: with <base href="/"> they would point at the home page; move focus instead
            const raw = a.getAttribute("href") || "";
            if (raw.charAt(0) === "#") {
                e.preventDefault();
                const t = raw.length > 1 && document.getElementById(raw.slice(1));
                if (t) { t.focus(); t.scrollIntoView(); }
                return;
            }
            const url = new URL(a.href, window.location.href);
            if (url.origin !== window.location.origin || !isAppPath(url.pathname)) return;
            e.preventDefault();
            const r = routeFromPath(url.pathname);
            setNav(r.tab, r.arg);
        };
        window.addEventListener("popstate", onPop);
        document.addEventListener("click", onClick);
        return () => { window.removeEventListener("popstate", onPop); document.removeEventListener("click", onClick); };
    }, [setNav]);
    const [gateways, setGateways] = useState(GATEWAYS);
    const [cart, setCart] = useState(0);
    const [products, setProducts] = useState(PRODUCTS_FALLBACK);
    const [user, setUser] = useState(null);
    const [orderId, setOrderId] = useState(null);
    // v15.0: /login?next=/rider/ (and /register) send people back to the IQP Rider app or Farm World once signed in.
    // Only those two same-site apps are allowed, so the link cannot be used to send people to another site.
    useEffect(() => {
        try {
            const nx = new URLSearchParams(window.location.search).get("next");
            if (nx && /^\/(rider|world)\/[A-Za-z0-9_\-\/?=&#.]*$/.test(nx)) sessionStorage.setItem("iqp_next", nx);
        } catch (_) { }
    }, []);
    useEffect(() => {
        if (!user) return;
        try { const nx = sessionStorage.getItem("iqp_next"); if (nx) { sessionStorage.removeItem("iqp_next"); window.location.assign(nx); } } catch (_) { }
    }, [user]);
    const [notifCount, setNotifCount] = useState(0);
    const [globalSearch, setGlobalSearch] = useState("");
    const refreshCart = useCallback(async () => {
        if (!user) { setCart(GuestCart.count()); return; }
        try {
            const { data } = await postJsonEndpoint("api/marketplace.php", { action: "cart" });
            if (data && data.success && data.cart) setCart(data.cart.count || 0);
        } catch (_) {}
        try { window.dispatchEvent(new Event("iqp:cart")); } catch (_) {}
    }, [user]);
    const addToCart = useCallback(async (productId, qty = 1, info = null) => {
        if (!user) {
            const p = info || products.find(x => Number(x.id) === Number(productId));
            if (!p) { setNav("login"); return; }
            GuestCart.add(p, qty); setCart(GuestCart.count());
            window.__iqpToast && window.__iqpToast("Added to cart", "info");
            return;
        }
        try {
            const { data } = await postJsonEndpoint("api/marketplace.php", { action: "cart_add", product_id: productId, qty });
            if (data && data.success && data.cart) {
                setCart(data.cart.count || 0);
                window.__iqpToast && window.__iqpToast("Added to cart", "info");
            } else if (data && data.message) {
                window.__iqpToast && window.__iqpToast(data.message, "warn");
            }
        } catch (_) { window.__iqpToast && window.__iqpToast("Could not add to cart.", "warn"); }
    }, [user, setNav, products]);
    const [productsState, setProductsState] = useState("loading");   // loading | ok | error (checkup F-07)
    const loadProducts = useCallback(() => {
        setProductsState("loading");
        (async () => {
            try {
                try { const sres = await getJsonEndpoint("api/settings.php", {}); if (sres && sres.data && sres.data.success && sres.data.settings) { window.__iqpSettings = Object.assign(window.__iqpSettings, sres.data.settings); } } catch(_) {}
                const { data } = await getJsonEndpoint("api/marketplace.php", { action: "products", listing: "company" });
                if (!data || !data.success) throw new Error("products not loaded");
                setProductsState("ok");
                if (data.products && data.products.length) {
                    setProducts(data.products.map(p => Object.assign({}, p, {
                        id: Number(p.id), price: Number(p.price), moq: Number(p.moq || 1), stock: Number(p.stock || 0),
                        rating: Number(p.rating || 0),
                        emoji: p.emoji || "🌾",
                        image_url: (p.image_path && p.image_path.length > 4) ? (p.image_path.startsWith("http") ? p.image_path : "/" + p.image_path.replace(/^\//, "")) : null,
                        reviews: Number(p.reviews_count != null ? p.reviews_count : (p.reviews || 0)),
                        seller: p.seller || p.seller_name || "IQP Farms Limited",
                        cat: p.cat || p.category_name || "Farm Produce",
                    })));
                }
            } catch (_) { setProductsState("error"); }
        })();
    }, []);
    useEffect(() => { loadProducts(); }, [loadProducts]);
    useEffect(() => {
        let cancelled = false;
        (async () => {
            try {
                const { data } = await postJsonEndpoint("api/auth.php", { action: "me" });
                if (!cancelled && data && data.success) {
                    if (data.user) setUser(data.user);
                    if (data.csrf_token) setCsrfToken(data.csrf_token);
                }
            } catch (_) {}
        })();
        return () => { cancelled = true; };
    }, []);
    useEffect(() => {
        if (!user) { setCart(GuestCart.count()); setNotifCount(0); return; }
        (async () => {
            // Move what the guest put in the cart into their account, then show the account cart.
            const guest = GuestCart.read();
            if (guest.length) {
                for (const it of guest) { try { await postJsonEndpoint("api/marketplace.php", { action: "cart_add", product_id: it.id, qty: it.qty }); } catch (_) {} }
                GuestCart.clear();
            }
            refreshCart();
            try { const n = await getJsonEndpoint("api/notifications.php", { action: "list" }); if (n && n.data && n.data.success) setNotifCount(n.data.unread || 0); } catch (_) {}
        })();
    }, [user, refreshCart]);
    useEffect(() => { const h = () => refreshCart(); window.addEventListener("iqp-cart-changed", h); return () => window.removeEventListener("iqp-cart-changed", h); }, [refreshCart]);
    // v15.9: the bell count follows reality: after reading on the notifications page, when the page changes, and every minute
    const refreshNotif = React.useCallback(async () => {
        if (!user) return;
        try { const n = await getJsonEndpoint("api/notifications.php", { action: "list" }); if (n && n.data && n.data.success) setNotifCount(n.data.unread || 0); } catch (_) {}
    }, [user]);
    useEffect(() => { const h = () => refreshNotif(); window.addEventListener("iqp-notifs-changed", h);
        const t = setInterval(() => { if (!document.hidden) refreshNotif(); }, 60000);
        return () => { window.removeEventListener("iqp-notifs-changed", h); clearInterval(t); }; }, [refreshNotif]);
    useEffect(() => { refreshNotif(); }, [nav, refreshNotif]);
    const pages = {
        home: React.createElement(HomePage, { setNav, onAddCart: addToCart, products, setGlobalSearch }),
        shop: React.createElement(ShopPage, { onAddCart: addToCart, setNav, products, productsState, reloadProducts: loadProducts, globalSearch, initialCat: (navArg && window.__iqpData && window.__iqpData.category && window.__iqpData.category.slug === navArg) ? window.__iqpData.category.name : null }),
        faq: React.createElement(FaqPage, { setNav }),
        features: React.createElement(FeaturesPage, { setNav }),
        farm: React.createElement(FarmJourneyPage, { id: navArg, setNav, user }),
        prices: React.createElement(PricesPage, { setNav }),
        bag: React.createElement(BagPage, { setNav }),
        marketplace: React.createElement(MarketplacePage, { user, setNav }),
        ai: React.createElement(AIPage, { user, setNav }),
        journey: React.createElement("div", { className: "afade", style: { maxWidth: 1400, margin: "0 auto" } }, React.createElement(JourneySection)),
        export: React.createElement(GlobalExportPage, { setNav }),
        weather: React.createElement(WeatherPage, { user }),
        farmpass: React.createElement(GoDashboard, { hash: "bags" }),
        cropchain: React.createElement(GoDashboard, { hash: "bags" }),
        iqpscore: React.createElement(GoDashboard, { hash: "score" }),
        insurance: React.createElement(GoDashboard, { hash: "partners" }),
        lend: React.createElement(GoDashboard, { hash: "partners" }),
        haulage: React.createElement(HaulagePage, { user, setNav }),
        login: React.createElement(LoginPage, { setNav, setUser }),
        forgot: React.createElement(ForgotPage, { setNav }),
        reset: React.createElement(ResetPage, { setNav }),
        register: React.createElement(RegisterPage, { setNav, setUser }),
        dashboard: React.createElement(DashboardPage, { user, setNav }),
        contact: React.createElement(ContactPage, { user }),
        cart: React.createElement(CartPage, { gateways, user, setNav, setOrderId, refreshCart }),
        privacy: React.createElement(PrivacyPage),
        terms: React.createElement(TermsPage),
        blog: React.createElement(BlogPage, { setNav, slug: navArg }),
        product: React.createElement(ProductPage, { slug: navArg, onAddCart: addToCart, setNav, user }),
        world3d: React.createElement(FarmWorldPage),
        notfound: React.createElement(NotFoundPage, { setNav }),
        "order-detail": React.createElement(OrderDetailPage, { user, setNav, orderId: navArg || orderId }),
        tracking: React.createElement(TrackingPage, { setNav }),
        notifications: React.createElement(NotificationsPage, { user, setNav }),
        messages: React.createElement(MessagesPage, { user, setNav }),
        admin: React.createElement(AdminPrompt),
    };
    const isAdmin = nav === "admin";
    const featureOff = ["insurance","lend"].includes(nav) && !partnersOn();   // loans and insurance exist only through partners
    const content = (!featureOff && pages[nav]) || pages.notfound;
    return React.createElement(React.Fragment, null, React.createElement("style", null, css), React.createElement("div", { className: "app-shell", style: { minHeight: "100vh" } }, React.createElement(Header, { nav, setNav, cart, user, setUser, notifCount, globalSearch, setGlobalSearch }), React.createElement("main", { id: "main", tabIndex: -1, className: "wrapx", style: { paddingTop: 24, paddingBottom: 60 } }, React.createElement(BackButton, { nav, navArg, setNav, steps: inAppSteps }), content), React.createElement(Footer, { setNav }), React.createElement(HelpButton, { setNav }), React.createElement(AgentPanel, { user, setNav, nav }), React.createElement(BottomBar, { nav, setNav, user })));
}
// Mount
(function () {
    var container = document.getElementById("root");
    if (container && window.ReactDOM) {
        var root = ReactDOM.createRoot(container);
        root.render(React.createElement(IQPBoxUltra));
    }
})();

// v12: installable app and offline page (sw.js). Only on https or this computer.
if ("serviceWorker" in navigator && (location.protocol === "https:" || location.hostname === "127.0.0.1" || location.hostname === "localhost")) {
    window.addEventListener("load", () => { navigator.serviceWorker.register("/sw.js").catch(() => {}); });
}
