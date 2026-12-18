// ── v15.0 IQP Rider on the main site ─────────────────────────────────────
// RiderDelivery: the checkout choice per seller (fee from api/rider.php?action=quote; the server works it out again).
// PickupPointCard: a seller sets where riders collect the goods. OrderRiderPanel: rider status on an order page
// (the seller also sees the 4-digit pickup code to give the rider at handover).
const riderNaira = (n) => "₦" + Number(n || 0).toLocaleString("en-NG", { maximumFractionDigits: 2 });
const riderHere = () => new Promise((ok, bad) => {
    if (!navigator.geolocation) return bad(new Error("This browser cannot share your location."));
    navigator.geolocation.getCurrentPosition((p) => ok({ lat: p.coords.latitude, lng: p.coords.longitude }),
        () => bad(new Error("Location was not shared. Allow location for iqpbox.com and try again.")), { enableHighAccuracy: true, timeout: 15000, maximumAge: 60000 });
});

const RiderDelivery = ({ value, onChange, gift, itemsKey }) => {
    const [quote, setQuote] = useState(null);
    const [busy, setBusy] = useState(false);
    const [err, setErr] = useState("");
    const load = async (pos) => {
        const { data } = await getJsonEndpoint("api/rider.php", { action: "quote", lat: pos.lat, lng: pos.lng });
        if (!data || !data.success) throw new Error((data && data.message) || "Could not get the rider fee.");
        setQuote(data.sellers);
        const pick = data.sellers.filter((s) => s.available).map((s) => s.seller_id);   // offered sellers start ticked; the fee is shown
        onChange({ lat: pos.lat, lng: pos.lng, sellers: pick, fee: data.sellers.filter((s) => pick.includes(s.seller_id)).reduce((a, s) => a + s.fee, 0) });
    };
    // the cart changed: quote again for the same spot
    React.useEffect(() => { if (value && value.lat != null) load(value).catch(() => { }); }, [itemsKey]);
    const locate = async () => {
        setBusy(true); setErr("");
        try { await load(await riderHere()); } catch (e) { setErr(e.message); } finally { setBusy(false); }
    };
    const toggle = (s, on) => {
        const ids = on ? [...new Set([...(value.sellers || []), s.seller_id])] : (value.sellers || []).filter((x) => x !== s.seller_id);
        onChange(Object.assign({}, value, { sellers: ids, fee: quote.filter((q) => ids.includes(q.seller_id)).reduce((a, q) => a + q.fee, 0) }));
    };
    const box = { padding: 22, marginBottom: 16 };
    if (gift) return React.createElement("div", { className: "card", style: box }, React.createElement("h3", { style: { fontSize: 14, fontWeight: 700, marginBottom: 8 } }, "🛵 Delivery"),
        React.createElement("p", { style: { color: "var(--muted)", fontSize: 15, margin: 0 } }, "Gifts are delivered by the seller. IQP Rider is not available for gifts yet."));
    return React.createElement("div", { className: "card", style: box, "data-rider": "checkout" },
        React.createElement("h3", { style: { fontSize: 14, fontWeight: 700, marginBottom: 8 } }, "🛵 Delivery"),
        !quote && React.createElement("p", { style: { color: "var(--muted)", fontSize: 15, margin: "0 0 12px" } },
            "Sellers arrange delivery by default. Where a seller is set up for it, an IQP Rider can bring the goods to where you are now, for a fee you see before you pay."),
        !quote && React.createElement("button", { type: "button", className: "btn btn-o", onClick: locate, disabled: busy }, busy ? "Getting your location…" : "📍 Deliver to where I am now"),
        err && React.createElement("p", { role: "alert", style: { color: "var(--pepper)", fontWeight: 600, fontSize: 15, margin: "10px 0 0" } }, err),
        quote && React.createElement("div", null,
            quote.map((s) => React.createElement("label", { key: s.seller_id, style: { display: "flex", gap: 12, alignItems: "flex-start", padding: "10px 0", borderBottom: "1px solid var(--line)", cursor: s.available ? "pointer" : "default" } },
                React.createElement("input", { type: "checkbox", disabled: !s.available, checked: s.available && (value.sellers || []).includes(s.seller_id), onChange: (e) => toggle(s, e.target.checked), style: { width: 22, height: 22, marginTop: 2 } }),
                React.createElement("span", { style: { flex: 1 } },
                    React.createElement("b", null, s.seller || "Seller"), React.createElement("br"),
                    s.available ? React.createElement("span", { style: { fontSize: 15 } }, "IQP Rider · ", React.createElement("b", null, riderNaira(s.fee)), " · about " + s.km + " km")
                        : React.createElement("span", { style: { fontSize: 14, color: "var(--muted)" } }, s.why + " The seller arranges delivery.")))),
            React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", margin: "10px 0 0" } },
                "Distance is an estimate (straight line × road allowance). The rider fee is held in escrow with your order and paid to the rider only when you give them your 6-digit handover code. Not at the delivery address now? Untick to let the seller arrange it."),
            React.createElement("button", { type: "button", className: "btn btn-o btn-sm", style: { marginTop: 10 }, onClick: locate, disabled: busy }, busy ? "Updating…" : "Update my location")));
};

const PickupPointCard = () => {
    const [p, setP] = useState(null);
    const [addr, setAddr] = useState("");
    const [pos, setPos] = useState(null);
    const [msg, setMsg] = useState(""); const [err, setErr] = useState(""); const [busy, setBusy] = useState(false);
    React.useEffect(() => { getJsonEndpoint("api/rider.php", { action: "pickup_point" }).then(({ data }) => { if (data && data.point) { setP(data.point); setAddr(data.point.address); } }).catch(() => { }); }, []);
    const save = async () => {
        setBusy(true); setErr(""); setMsg("");
        try {
            const here = pos || (p ? { lat: p.lat, lng: p.lng } : await riderHere());
            const { data } = await postJsonEndpoint("api/rider.php", { action: "pickup_point", lat: here.lat, lng: here.lng, address: addr });
            if (!data || !data.success) throw new Error((data && data.message) || "Not saved.");
            setP(data.point); setPos(null); setMsg(data.message);
        } catch (e) { setErr(e.message); } finally { setBusy(false); }
    };
    return React.createElement("div", { className: "card", style: { padding: 20, marginBottom: 16 }, "data-rider": "pickup" },
        React.createElement("h3", { style: { fontSize: 16, fontWeight: 800, marginBottom: 6 } }, "🛵 IQP Rider pickup point"),
        React.createElement("p", { style: { color: "var(--muted)", fontSize: 15, marginTop: 0 } },
            "Set where riders collect your goods. Buyers near you can then pay for an IQP Rider at checkout; you hand the goods over with the 4-digit code on the order page."),
        p && React.createElement("p", { style: { fontSize: 15 } }, "Saved: ", React.createElement("b", null, p.address), " (" + Number(p.lat).toFixed(4) + ", " + Number(p.lng).toFixed(4) + ")"),
        React.createElement("label", { className: "fl", htmlFor: "rider-addr" }, "Where riders collect (shop, gate, landmark)"),
        React.createElement("input", { id: "rider-addr", className: "fi", value: addr, maxLength: 255, onChange: (e) => setAddr(e.target.value), placeholder: "e.g. Bodija Market, gate 2, shop 14" }),
        React.createElement("div", { style: { display: "flex", gap: 10, flexWrap: "wrap", marginTop: 10 } },
            React.createElement("button", { type: "button", className: "btn btn-o btn-sm", disabled: busy, onClick: async () => { setErr(""); try { setPos(await riderHere()); setMsg("Location taken. Now save."); } catch (e) { setErr(e.message); } } },
                pos ? "📍 Location taken" : p ? "📍 Use where I am now instead" : "📍 Use where I am now"),
            React.createElement("button", { type: "button", className: "btn btn-p btn-sm", disabled: busy, onClick: save }, busy ? "Saving…" : "Save pickup point")),
        React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", margin: "8px 0 0" } }, "Stand at the pickup point when you tap \"Use where I am now\"."),
        msg && React.createElement("p", { role: "status", style: { color: "var(--green)", fontWeight: 600, margin: "8px 0 0" } }, msg),
        err && React.createElement("p", { role: "alert", style: { color: "var(--pepper)", fontWeight: 600, margin: "8px 0 0" } }, err));
};

const RIDER_STATUS = { open: "Looking for a rider", accepted: "Rider on the way to the seller", picked_up: "Rider has the goods, on the way to the buyer",
    delivered: "Delivered", dropped: "Left with a photo; waiting for the buyer to confirm", cancelled: "Cancelled" };

const OrderRiderPanel = ({ orderRef }) => {
    const [jobs, setJobs] = useState(null);
    React.useEffect(() => {
        let stop = false;
        const f = () => getJsonEndpoint("api/rider.php", { action: "order", ref: orderRef }).then(({ data }) => { if (!stop && data && data.success) setJobs(data.jobs); }).catch(() => { });
        f(); const t = setInterval(f, 30000);
        return () => { stop = true; clearInterval(t); };
    }, [orderRef]);
    if (!jobs || !jobs.length) return null;
    return React.createElement("div", { className: "card", style: { padding: 20, marginBottom: 16 }, "data-rider": "order" },
        React.createElement("h3", { style: { fontSize: 16, fontWeight: 800, marginBottom: 8 } }, "🛵 IQP Rider"),
        jobs.map((j) => React.createElement("div", { key: j.id, style: { padding: "10px 0", borderTop: "1px solid var(--line)" } },
            React.createElement("div", { style: { display: "flex", justifyContent: "space-between", gap: 10, flexWrap: "wrap" } },
                React.createElement("b", null, "From " + j.seller), React.createElement("span", null, riderNaira(j.fee) + " · about " + j.km + " km")),
            React.createElement("p", { style: { margin: "4px 0", fontWeight: 600 } }, RIDER_STATUS[j.status] || j.status),
            j.rider && React.createElement("p", { style: { margin: "4px 0", fontSize: 15 } }, "Rider: " + j.rider + " · " + j.vehicle + (j.plate ? " · " + j.plate : ""),
                j.rider_phone ? React.createElement("span", null, " · ", React.createElement("a", { href: "tel:" + j.rider_phone }, "Call " + j.rider_phone)) : null),
            j.pickup_code && React.createElement("div", { style: { background: "var(--field, #F4F6F2)", borderRadius: 12, padding: 12, marginTop: 8 } },
                React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, "Pickup code for the rider"),
                React.createElement("div", { style: { fontSize: 30, fontWeight: 900, letterSpacing: ".3em" } }, j.pickup_code),
                React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, "Read it to the rider only when you hand over the goods. It marks your part dispatched.")))));
};
