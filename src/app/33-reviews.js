// Verified reviews (v12): buyers rate delivered items; sellers reply once. Server rules in app/Services/ReviewService.php.
const Stars = ({ value, onChange }) => React.createElement("div", { role: "radiogroup", "aria-label": "Stars", style: { display: "flex", gap: 4, marginBottom: 10 } },
    [1, 2, 3, 4, 5].map(n => React.createElement("button", { key: n, type: "button", role: "radio", "aria-checked": value === n, "aria-label": n + " star" + (n === 1 ? "" : "s"),
        onClick: () => onChange(n), style: { fontSize: 28, lineHeight: 1, minWidth: 44, minHeight: 44, background: "none", border: "none", cursor: "pointer", color: n <= value ? "#C98A00" : "#B8BDB4" } }, "★")));

const ReviewForm = ({ item, onDone }) => {
    const ref = React.useRef(null);
    const [rating, setRating] = React.useState(0);
    const [busy, setBusy] = React.useState(false);
    const [err, setErr] = React.useState("");
    const send = async (e) => {
        e.preventDefault(); if (busy) return;
        if (!rating) { setErr("Choose 1 to 5 stars."); return; }
        const fd = new FormData(ref.current); fd.append("action", "create"); fd.append("order_item_id", item.order_item_id); fd.append("rating", rating); fd.append("csrf_token", getCsrfToken());
        const photo = fd.get("photo"); if (photo && !photo.name) fd.delete("photo");
        setBusy(true); setErr("");
        try {
            const res = await fetch("api/reviews.php", { method: "POST", body: fd, credentials: "same-origin" });
            const j = await res.json().catch(() => ({ success: false, message: "Something went wrong. Please try again." }));
            if (j.success) onDone(j.message); else setErr(j.message || "Could not send the review.");
        } catch (_) { setErr("No connection. Check your internet and try again."); }
        setBusy(false);
    };
    return React.createElement("form", { ref, onSubmit: send, style: { marginTop: 8 } },
        React.createElement(Stars, { value: rating, onChange: setRating }),
        React.createElement("textarea", { name: "comment", maxLength: 500, rows: 2, className: "inp", placeholder: "What was it like? (optional)", "aria-label": "Your review", style: { display: "block", width: "100%", marginBottom: 8 } }),
        React.createElement("label", { style: { display: "block", fontSize: 14, marginBottom: 8 } }, "Photo (optional) ",
            React.createElement("input", { name: "photo", type: "file", accept: "image/jpeg,image/png,image/webp", style: { minHeight: 44 } })),
        err && React.createElement("div", { className: "alert-error", role: "alert" }, err),
        React.createElement("button", { type: "submit", className: "btn btn-p btn-sm", disabled: busy, style: { minHeight: 44 } }, busy ? "Sending…" : "Post review"));
};

// Delivered items waiting for a review. orderRef narrows it to one order.
const ToReview = ({ orderRef }) => {
    const [items, setItems] = React.useState(null);
    const [open, setOpen] = React.useState(0);
    const [done, setDone] = React.useState("");
    const load = async () => {
        const { data } = await getJsonEndpoint("api/reviews.php", { action: "eligible" });
        const all = (data && data.success && data.items) || [];
        setItems(orderRef ? all.filter(i => i.order_ref === orderRef) : all);
    };
    React.useEffect(() => { load(); }, [orderRef]);
    if (!items || (!items.length && !done)) return null;
    return React.createElement("div", { className: "card", style: { padding: 18, marginBottom: 16 } },
        React.createElement("h3", { style: { marginTop: 0, fontSize: 18 } }, "⭐ Rate what you received"),
        done && React.createElement("p", { role: "status", style: { color: "var(--green)", fontWeight: 600 } }, done),
        items.map(i => React.createElement("div", { key: i.order_item_id, style: { padding: "10px 0", borderTop: "1px solid var(--line, #e5e5e5)" } },
            React.createElement("div", { style: { display: "flex", justifyContent: "space-between", gap: 10, alignItems: "center", flexWrap: "wrap" } },
                React.createElement("div", null, React.createElement("b", null, i.product_name), React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, "Order " + i.order_ref)),
                open !== i.order_item_id && React.createElement("button", { type: "button", className: "btn btn-g btn-sm", style: { minHeight: 44 }, onClick: () => { setOpen(i.order_item_id); setDone(""); } }, "Rate")),
            open === i.order_item_id && React.createElement(ReviewForm, { item: i, onDone: (m) => { setOpen(0); setDone(m); load(); } }))));
};

// Seller: reviews of my products, with one reply each
const SellerReviews = () => {
    const [list, setList] = React.useState(null);
    const [text, setText] = React.useState({});
    const [msg, setMsg] = React.useState({});
    const load = async () => { const { data } = await getJsonEndpoint("api/reviews.php", { action: "seller" }); setList((data && data.success && data.reviews) || []); };
    React.useEffect(() => { load(); }, []);
    const reply = async (id) => {
        const { data } = await postJsonEndpoint("api/reviews.php", { action: "reply", review_id: id, text: text[id] || "" });
        setMsg(Object.assign({}, msg, { [id]: (data && data.message) || "Could not post the reply." }));
        if (data && data.success) load();
    };
    return React.createElement("div", { className: "card", style: { padding: 22 } },
        React.createElement("h3", { style: { marginTop: 0 } }, "Reviews of your products"),
        list === null ? React.createElement("p", null, "Loading…")
        : !list.length ? React.createElement("p", { style: { color: "var(--muted)" } }, "No reviews yet. Buyers can review an item once their order is delivered.")
        : list.map(r => React.createElement("div", { key: r.id, style: { padding: "12px 0", borderTop: "1px solid var(--line, #e5e5e5)" } },
            React.createElement("div", { style: { fontWeight: 700 } }, "★".repeat(Number(r.rating)) + " · " + r.product_name + " · " + r.reviewer, r.status === "hidden" ? " (hidden by staff)" : ""),
            r.comment && React.createElement("p", { style: { margin: "6px 0" } }, r.comment),
            r.photo_path && React.createElement("img", { src: "/" + String(r.photo_path).replace(/^\//, ""), alt: "Buyer's photo", style: { maxWidth: 160, borderRadius: 8 } }),
            r.seller_reply ? React.createElement("p", { style: { color: "var(--muted)", margin: "6px 0" } }, "Your reply: " + r.seller_reply)
            : React.createElement("div", { style: { display: "flex", gap: 8, marginTop: 6, flexWrap: "wrap" } },
                React.createElement("input", { className: "inp", maxLength: 500, placeholder: "Reply once, publicly", "aria-label": "Reply to this review", value: text[r.id] || "", onChange: e => setText(Object.assign({}, text, { [r.id]: e.target.value })), style: { flex: 1, minWidth: 180, minHeight: 44 } }),
                React.createElement("button", { type: "button", className: "btn btn-g btn-sm", style: { minHeight: 44 }, onClick: () => reply(r.id) }, "Reply")),
            msg[r.id] && React.createElement("p", { role: "status", style: { fontSize: 14 } }, msg[r.id]))));
};
