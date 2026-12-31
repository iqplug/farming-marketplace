// ── PRODUCT PAGE (/product/<slug>) ─────────────────────────
const ProductPage = ({ slug, onAddCart, setNav, user }) => {
    const [p, setP] = React.useState(null);
    const [state, setState] = React.useState("loading");
    const [qty, setQty] = React.useState(1);
    React.useEffect(() => {
        let gone = false;
        setState("loading");
        (async () => {
            try {
                const { data } = await getJsonEndpoint("api/marketplace.php", { action: "product", slug: slug || "" });
                if (gone) return;
                if (data && data.success && data.product) {
                    setP(data.product); setQty(Math.max(1, Number(data.product.moq) || 1)); setState("ok");
                    document.title = data.product.name + " | IQP Farms";
                } else setState("missing");
            } catch (_) { if (!gone) setState("error"); }
        })();
        return () => { gone = true; };
    }, [slug]);
    if (state === "loading") return React.createElement("p", { role: "status", style: { color: "var(--muted)" } }, "Loading product…");
    if (state === "missing") return React.createElement(NotFoundPage, { setNav, what: "product" });
    if (state === "error") return React.createElement("div", { className: "card", style: { padding: 24 } }, React.createElement("h1", { style: { fontSize: 28 } }, "Could not load this product"), React.createElement("p", null, "Check your connection and try again."), React.createElement("button", { className: "btn btn-p", onClick: () => window.location.reload() }, "Reload"));
    const img = p.image_path ? (p.image_path.startsWith("http") ? p.image_path : "/" + p.image_path.replace(/^\//, "")) : null;
    const moq = Math.max(1, Number(p.moq) || 1);
    const fact = (k, v) => v ? React.createElement(React.Fragment, { key: k }, React.createElement("dt", { style: { color: "var(--muted)", fontSize: 14 } }, k), React.createElement("dd", { style: { margin: "0 0 10px", fontWeight: 600 } }, v)) : null;
    return React.createElement("article", { className: "afade product-page" },
        React.createElement("p", { style: { marginBottom: 14 } }, React.createElement("a", { href: "/shop", style: { color: "var(--green)" } }, "← Shop")),
        React.createElement("div", { className: "pp-grid" },
            React.createElement("div", { style: { background: "var(--field)", borderRadius: 14, overflow: "hidden", aspectRatio: "4 / 3" } },
                img ? React.createElement("img", { src: img, srcSet: p.image_srcset || undefined, sizes: "(max-width:860px) 100vw, 560px", alt: p.name, width: 800, height: 600, style: { width: "100%", height: "100%", objectFit: "cover", display: "block" } })
                    : React.createElement("span", { "aria-hidden": "true", style: { display: "flex", alignItems: "center", justifyContent: "center", height: "100%", fontSize: 96 } }, p.emoji || "🌾")),
            React.createElement("div", null,
                React.createElement("h1", { style: { fontFamily: "var(--display)", fontWeight: 400, fontSize: 34, lineHeight: 1.1, marginBottom: 8 } }, p.name),
                React.createElement("p", { style: { color: "var(--muted)", marginBottom: 14 } }, [p.seller, p.origin].filter(Boolean).join(" · ")),
                React.createElement("p", { style: { marginBottom: 16 } }, React.createElement("span", { style: { fontFamily: "var(--display)", fontSize: "clamp(24px, 7vw, 32px)", color: "var(--pepper)", overflowWrap: "anywhere" } }, "₦" + Number(p.price).toLocaleString()), altPrice(p.price) ? React.createElement("span", { style: { fontSize: 15, color: "var(--muted)", marginLeft: 8 } }, altPrice(p.price)) : null, React.createElement("span", { style: { color: "var(--muted)" } }, " per " + (p.unit || "unit"))),
                React.createElement("dl", { style: { display: "grid", gridTemplateColumns: "auto 1fr", columnGap: 16, marginBottom: 16 } },
                    fact("Minimum order", moq + " " + (p.unit || "")),
                    fact("In stock", p.stock > 0 ? Number(p.stock).toLocaleString() + " " + (p.unit || "") : "Out of stock"),
                    fact("Category", p.cat),
                    fact("Delivery", p.delivery_days ? "About " + p.delivery_days + " days" : null),
                    p.nafdac_badge ? fact("NAFDAC number", (p.nafdac_no || "") + " (checked by IQP staff)") : null,
                    p.reviews > 0 && p.rating != null ? fact("Rating", "★ " + Number(p.rating).toFixed(1) + " from " + p.reviews + " reviews") : null,
                    p.market_price ? fact("Market price", React.createElement("span", null, "₦" + Number(p.market_price.price).toLocaleString("en-NG") + " per " + p.market_price.unit + " · ",
                        p.market_price.url ? React.createElement("a", { href: p.market_price.url, target: "_blank", rel: "nofollow noopener" }, p.market_price.source || "source") : (p.market_price.source || ""),
                        p.market_price.date ? " (" + p.market_price.date + ")" : "", " · ", React.createElement("a", { href: "/prices" }, "all prices"))) : null),
                p.stock > 0 ? React.createElement("div", { style: { display: "flex", gap: 10, alignItems: "flex-end", flexWrap: "wrap", marginBottom: 16 } },
                    React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14, color: "var(--muted)" } }, "Quantity (" + (p.unit || "units") + ")",
                        React.createElement("input", { className: "fi", type: "number", min: moq, step: 1, value: qty, onChange: e => setQty(Math.max(moq, Number(e.target.value) || moq)), style: { width: 120 } })),
                    React.createElement("button", { className: "btn btn-p btn-lg", onClick: (e) => { Motion.flyToCart(document.querySelector("main img") ? document.querySelector("main img").parentElement : null, e.currentTarget); onAddCart && onAddCart(p.id, qty, p); } }, tr("Add to cart")))
                    : React.createElement("p", { style: { color: "var(--pepper)", fontWeight: 700 } }, "Out of stock"),
                React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", marginBottom: 16 } }, "Your payment is held in escrow until you confirm delivery."),
                React.createElement("button", { className: "btn btn-sm", style: { marginBottom: 16 }, onClick: () => agentAsk("Is ₦" + Number(p.price).toLocaleString("en-NG") + " per " + (p.unit || "unit") + " a fair price for " + p.name + "? Compare with checked market prices and other sellers on IQP.", { page: "product", product: p.name + " (id " + p.id + ")" }) }, "🤖 Is this a fair price?"),
                React.createElement(PriceAlertBox, { p, user, setNav }),
                React.createElement(ProductExtras, { p }),
                React.createElement(AuctionBox, { p, setNav }),
                React.createElement(GroupBuyBox, { p, setNav }),
                p.description ? React.createElement("div", { style: { whiteSpace: "pre-line", lineHeight: 1.7 } }, p.description) : null)),
        (p.reviews_list || []).length ? React.createElement("section", { style: { marginTop: 32 } },
            React.createElement("h2", { style: { fontSize: 22, marginBottom: 12 } }, "Reviews"),
            p.reviews_list.map((r, i) => React.createElement("div", { key: i, className: "card", style: { padding: 14, marginBottom: 10 } },
                React.createElement("p", { style: { fontWeight: 700 } }, React.createElement("span", { "aria-label": Number(r.rating).toFixed(0) + " out of 5 stars", style: { color: "#C98A00" } }, "★".repeat(Math.max(0, Math.min(5, Number(r.rating) || 0)))),
                    " " + (r.reviewer || "Buyer") + (r.verified ? " · verified purchase" : "")),
                r.comment ? React.createElement("p", { style: { color: "var(--muted)" } }, r.comment) : null,
                r.photo_path ? React.createElement("img", { src: "/" + String(r.photo_path).replace(/^\//, ""), alt: "Photo from the buyer", loading: "lazy", style: { maxWidth: 220, borderRadius: 8, marginTop: 6 } }) : null,
                r.seller_reply ? React.createElement("p", { style: { borderLeft: "3px solid var(--green)", paddingLeft: 10, marginTop: 8, fontSize: 14 } }, React.createElement("b", null, "Seller's reply: "), r.seller_reply) : null))) : null);
};

// ── FARM WORLD (/farm-world) ───────────────────────────────
const FarmWorldPage = () => React.createElement("section", { className: "afade card", style: { padding: 28, maxWidth: 760 } },
    React.createElement("h1", { style: { fontFamily: "var(--display)", fontWeight: 400, fontSize: 34, marginBottom: 10 } }, "Farm World"),
    React.createElement("p", { style: { lineHeight: 1.7, marginBottom: 10 } }, "Farm World is a 3D market town you can walk around in your browser. Where map data is available, streets and buildings come from OpenStreetMap. Stalls with a name belong to real sellers on IQP Farms; empty stalls say so. People with name tags are other visitors who are online now."),
    React.createElement("p", { style: { lineHeight: 1.7, marginBottom: 18 } }, "You can open a stall, see the seller’s products, message them, and buy through escrow without leaving the world."),
    React.createElement("a", { className: "btn btn-p btn-lg", href: "/world/" }, "Enter Farm World"));

// ── NOT FOUND ──────────────────────────────────────────────
const NotFoundPage = ({ setNav, what }) => React.createElement("section", { className: "afade card", style: { padding: 28, maxWidth: 640 } },
    React.createElement("h1", { style: { fontFamily: "var(--display)", fontWeight: 400, fontSize: 32, marginBottom: 10 } }, what === "product" ? "Product not found" : "Page not found"),
    React.createElement("p", { style: { marginBottom: 18 } }, what === "product" ? "This product is no longer listed or the link is wrong." : "This page does not exist or is no longer listed."),
    React.createElement("div", { style: { display: "flex", gap: 10, flexWrap: "wrap" } },
        React.createElement("button", { className: "btn btn-p", onClick: () => setNav("shop") }, "Go to the shop"),
        React.createElement("button", { className: "btn btn-o", onClick: () => setNav("home") }, "Home page")));
