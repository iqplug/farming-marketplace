// ── v15.0 IQP Rider on the main site ─────────────────────────────────────
// RiderDelivery: the checkout choice per seller (fee from api/rider.php?action=quote; the server works it out again).
// PickupPointCard: a seller sets where riders collect the goods. OrderRiderPanel: rider status on an order page
// (the seller also sees the 4-digit pickup code to give the rider at handover).
const riderNaira = (n) => "₦" + Number(n || 0).toLocaleString("en-NG", { maximumFractionDigits: 2 });
// v15.4: say why location failed, and try once more without GPS (wifi/cell position) before giving up
const riderHere = () => new Promise((ok, bad) => {
    if (!navigator.geolocation) return bad(new Error("This browser cannot share your location. Pick the place on the map instead."));
    if (!window.isSecureContext) return bad(new Error("Location needs the secure site (https://iqpbox.com)."));
    const why = (e) => e && e.code === 1
        ? "Location is blocked for iqpbox.com. On iPhone: Settings → Privacy & Security → Location Services → your browser → While Using; then allow it for this site. Or pick the place on the map."
        : "Your phone could not find where you are right now. Try again outside or near a window, or pick the place on the map.";
    navigator.geolocation.getCurrentPosition((p) => ok({ lat: p.coords.latitude, lng: p.coords.longitude }), (e) => {
        if (e && e.code === 1) return bad(new Error(why(e)));
        navigator.geolocation.getCurrentPosition((p) => ok({ lat: p.coords.latitude, lng: p.coords.longitude }), (e2) => bad(new Error(why(e2))),
            { enableHighAccuracy: false, timeout: 20000, maximumAge: 300000 });
    }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 60000 });
});

// v15.4: when location cannot be shared, the buyer taps the delivery place on a map (OpenStreetMap; Ibadan to start)
const PickOnMap = ({ onPick, onClose, title, cta, start }) => {
    const box = React.useRef(null), st = React.useRef({});
    const [pt, setPt] = useState(null); const [err, setErr] = useState("");
    // v15.6: search an address or place instead of hunting on the map (OpenStreetMap search through our server)
    const [q, setQ] = useState(""); const [hits, setHits] = useState(null); const [finding, setFinding] = useState(false);
    const place = (lat, lng, name, zoom) => {
        const L = window.L, m = st.current.map; if (!L || !m) return;
        const ll = [lat, lng];
        if (st.current.pin) st.current.pin.setLatLng(ll); else st.current.pin = L.marker(ll, { keyboard: false }).addTo(m);
        if (zoom) m.setView(ll, zoom);
        setPt({ lat, lng, name: name || "" });
    };
    React.useEffect(() => {
        let stop = false;
        Promise.all([loadLeaflet(), getJsonEndpoint("api/rider.php", { action: "tiles" }).then(({ data }) => data && data.tiles).catch(() => null)]).then(([L, tiles]) => {
            if (stop || !box.current) return;
            const t = tiles || { url: "https://tile.openstreetmap.org/{z}/{x}/{y}.png", attribution: "© OpenStreetMap contributors" };
            const m = L.map(box.current, { scrollWheelZoom: true }).setView(start ? [start.lat, start.lng] : [7.3775, 3.947], start ? 16 : 12); st.current.map = m;
            L.tileLayer(t.url, { maxZoom: 19, attribution: t.attribution }).addTo(m);
            if (start) place(start.lat, start.lng, start.name || "");
            m.on("click", (e) => place(e.latlng.lat, e.latlng.lng, ""));
        }).catch(() => setErr("The map could not load. Check your connection and try again."));
        return () => { stop = true; if (st.current.map) { st.current.map.remove(); st.current = {}; } };
    }, []);
    const find = async (e) => {
        if (e) e.preventDefault(); setErr(""); setHits(null);
        if (q.trim().length < 3) { setErr("Type at least 3 letters of the address or place."); return; }
        setFinding(true);
        try {
            const { data } = await getJsonEndpoint("api/rider.php", { action: "geocode", q: q.trim() });
            if (!data || !data.success) throw new Error((data && data.message) || "Address search is not answering. Tap the map instead.");
            setHits(data.results);
            if (data.results.length === 1) place(data.results[0].lat, data.results[0].lng, data.results[0].name, 17);
        } catch (x) { setErr(x.message); } finally { setFinding(false); }
    };
    return React.createElement("div", { "data-rider": "pickmap", style: { marginTop: 12 } },
        React.createElement("form", { role: "search", onSubmit: find, style: { display: "flex", gap: 8, marginBottom: 8 } },
            React.createElement("label", { htmlFor: "pm-q", className: "sr-only" }, "Search an address or place"),
            React.createElement("input", { id: "pm-q", className: "fi", style: { flex: 1, minWidth: 0, margin: 0 }, value: q, maxLength: 120, autoComplete: "street-address",
                placeholder: "Search: street, area, market or landmark", onChange: (e) => setQ(e.target.value) }),
            React.createElement("button", { type: "submit", className: "btn btn-o", disabled: finding }, finding ? "Searching…" : "🔎 Search")),
        hits && (hits.length
            ? React.createElement("ul", { "data-rider": "hits", style: { listStyle: "none", padding: 0, margin: "0 0 8px", border: "1px solid var(--line)", borderRadius: 10, overflow: "hidden" } },
                hits.map((h, i) => React.createElement("li", { key: i, style: { borderTop: i ? "1px solid var(--line)" : "none" } },
                    React.createElement("button", { type: "button", onClick: () => { place(h.lat, h.lng, h.name, 17); setHits(null); },
                        style: { display: "block", width: "100%", textAlign: "left", padding: "10px 12px", background: "none", border: 0, font: "inherit", cursor: "pointer", minHeight: 44 } }, "📍 " + h.name))))
            : React.createElement("p", { role: "status", style: { margin: "0 0 8px", color: "var(--muted)" } }, "No place found with that name. Try a nearby landmark, or tap the map.")),
        React.createElement("p", { style: { margin: "0 0 8px", fontWeight: 600 } }, title || "Search above, or tap the map where the rider should bring your order. Zoom in to place it on the right street."),
        React.createElement("div", { ref: box, role: "application", "aria-label": "Map: tap to choose the place", style: { height: 300, borderRadius: 12, overflow: "hidden", background: "var(--field)" } }),
        pt && pt.name && React.createElement("p", { role: "status", style: { margin: "8px 0 0", fontSize: 14 } }, "📍 " + pt.name + " — drag the map and tap again to fine-tune."),
        err && React.createElement("p", { role: "alert", style: { color: "var(--pepper)", fontWeight: 600, margin: "8px 0 0" } }, err),
        React.createElement("div", { style: { display: "flex", gap: 8, marginTop: 10, flexWrap: "wrap" } },
            React.createElement("button", { type: "button", className: "btn btn-p", disabled: !pt, onClick: () => pt && onPick(pt) }, pt ? (cta || "Deliver here") : "Search or tap the map first"),
            React.createElement("button", { type: "button", className: "btn btn-g", onClick: onClose }, "Cancel")));
};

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
    const [picking, setPicking] = useState(false);
    const locate = async () => {
        setBusy(true); setErr("");
        try { await load(await riderHere()); } catch (e) { setErr(e.message); } finally { setBusy(false); }
    };
    const toggle = (s, on) => {
        const ids = on ? [...new Set([...(value.sellers || []), s.seller_id])] : (value.sellers || []).filter((x) => x !== s.seller_id);
        onChange(Object.assign({}, value, { sellers: ids, fee: quote.filter((q) => ids.includes(q.seller_id)).reduce((a, q) => a + q.fee, 0) }));
    };
    // v15.2 "I'll collect it myself": sellers with a pickup point; a seller is either collected or brought by a rider, not both
    const [collectable, setCollectable] = useState([]);
    React.useEffect(() => { getJsonEndpoint("api/rider.php", { action: "collect_options" }).then(({ data }) => setCollectable(data && data.success ? data.sellers.filter((s) => s.can) : [])).catch(() => { }); }, [itemsKey]);
    const toggleCollect = (s, on) => {
        const col = on ? [...new Set([...(value.collect || []), s.seller_id])] : (value.collect || []).filter((x) => x !== s.seller_id);
        const ids = (value.sellers || []).filter((x) => !col.includes(x));
        onChange(Object.assign({}, value, { collect: col, sellers: ids, fee: (quote || []).filter((q) => ids.includes(q.seller_id)).reduce((a, q) => a + q.fee, 0) }));
    };
    const collectBox = collectable.length > 0 && React.createElement("div", { "data-rider": "collect", style: { marginTop: 14, paddingTop: 12, borderTop: "1px solid var(--line)" } },
        React.createElement("div", { style: { fontWeight: 700, marginBottom: 4 } }, "🚶 Or collect it yourself (free)"),
        collectable.map((s) => React.createElement("label", { key: s.seller_id, style: { display: "flex", gap: 12, alignItems: "center", padding: "8px 0", cursor: "pointer" } },
            React.createElement("input", { type: "checkbox", checked: (value.collect || []).includes(s.seller_id), onChange: (e) => toggleCollect(s, e.target.checked), style: { width: 22, height: 22 } }),
            React.createElement("span", null, "I'll collect from ", React.createElement("b", null, s.seller || "the seller"), " myself"))),
        React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", margin: "4px 0 0" } },
            "After you pay, the order page shows the pickup address and the seller's phone. When you set off, tap Start my trip: while the page or Farm World is open, the seller sees you coming. Give the seller your 6-digit handover code when you collect."));
    const box = { padding: 22, marginBottom: 16 };
    if (gift) return React.createElement("div", { className: "card", style: box }, React.createElement("h3", { style: { fontSize: 14, fontWeight: 700, marginBottom: 8 } }, "🛵 Delivery"),
        React.createElement("p", { style: { color: "var(--muted)", fontSize: 15, margin: 0 } }, "Gifts are delivered by the seller. IQP Rider is not available for gifts yet."));
    return React.createElement("div", { className: "card", style: box, "data-rider": "checkout" },
        React.createElement("h3", { style: { fontSize: 14, fontWeight: 700, marginBottom: 8 } }, "🛵 Delivery"),
        !quote && React.createElement("p", { style: { color: "var(--muted)", fontSize: 15, margin: "0 0 12px" } },
            "Sellers arrange delivery by default. Where a seller is set up for it, an IQP Rider can bring the goods to where you are now, for a fee you see before you pay."),
        !quote && !picking && React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap" } },
            React.createElement("button", { type: "button", className: "btn btn-o", onClick: locate, disabled: busy }, busy ? "Getting your location…" : "📍 Deliver to where I am now"),
            React.createElement("button", { type: "button", className: "btn btn-g", onClick: () => { setErr(""); setPicking(true); } }, "🗺️ Pick the place on a map")),
        err && React.createElement("p", { role: "alert", style: { color: "var(--pepper)", fontWeight: 600, fontSize: 15, margin: "10px 0 0" } }, err),
        !quote && picking && React.createElement(PickOnMap, { onClose: () => setPicking(false), onPick: async (p) => { setPicking(false); setBusy(true); setErr(""); try { await load(p); } catch (e) { setErr(e.message); } finally { setBusy(false); } } }),
        quote && React.createElement("div", null,
            quote.map((s) => React.createElement("label", { key: s.seller_id, style: { display: "flex", gap: 12, alignItems: "flex-start", padding: "10px 0", borderBottom: "1px solid var(--line)", cursor: s.available ? "pointer" : "default" } },
                React.createElement("input", { type: "checkbox", disabled: !s.available || (value.collect || []).includes(s.seller_id), checked: s.available && (value.sellers || []).includes(s.seller_id), onChange: (e) => toggle(s, e.target.checked), style: { width: 22, height: 22, marginTop: 2 } }),
                React.createElement("span", { style: { flex: 1 } },
                    React.createElement("b", null, s.seller || "Seller"), React.createElement("br"),
                    s.available ? React.createElement("span", { style: { fontSize: 15 } }, "IQP Rider" + (s.large ? " (" + s.vehicle.toLowerCase() + ")" : "") + " · ", React.createElement("b", null, riderNaira(s.fee)), " · about " + s.km + " km" + (s.kg ? " · about " + s.kg + " kg" : ""))
                        : React.createElement("span", { style: { fontSize: 14, color: "var(--muted)" } }, s.why + " The seller arranges delivery.")))),
            React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", margin: "10px 0 0" } },
                "Distance is an estimate (straight line × road allowance). The rider fee is held in escrow with your order and paid to the rider only when you give them your 6-digit handover code. Not at the delivery address now? Untick to let the seller arrange it."),
            React.createElement("button", { type: "button", className: "btn btn-o btn-sm", style: { marginTop: 10 }, onClick: locate, disabled: busy }, busy ? "Updating…" : "Update my location")),
        collectBox);
};

const PickupPointCard = () => {
    const [p, setP] = useState(null); const [loaded, setLoaded] = useState(false);
    const [addr, setAddr] = useState("");
    const [msg, setMsg] = useState(""); const [err, setErr] = useState(""); const [busy, setBusy] = useState(false); const [map, setMap] = useState(false);
    React.useEffect(() => { getJsonEndpoint("api/rider.php", { action: "pickup_point" }).then(({ data }) => { if (data && data.point) { setP(data.point); setAddr(data.point.address); } setLoaded(true); }).catch(() => setLoaded(true)); }, []);
    // v15.6: one step. Taking the location (or choosing it on the map) saves the pickup point straight away.
    const save = async (here, label) => {
        setBusy(true); setErr(""); setMsg("");
        try {
            const a = (addr.trim().length >= 5 ? addr : (label || "")).trim().slice(0, 255);
            if (a.length < 5) throw new Error("First write where riders collect the goods (for example \"Bodija Market, gate 2, shop 14\").");
            const { data } = await postJsonEndpoint("api/rider.php", { action: "pickup_point", lat: here.lat, lng: here.lng, address: a });
            if (!data || !data.success) throw new Error((data && data.message) || "Not saved.");
            setP(data.point); setAddr(data.point.address); setMsg(data.message); setMap(false);
        } catch (e) { setErr(e.message); } finally { setBusy(false); }
    };
    return React.createElement("div", { id: "pickup-point", className: "card", style: { padding: 20, marginBottom: 16, borderColor: loaded && !p ? "var(--gold)" : undefined }, "data-rider": "pickup" },
        React.createElement("h3", { style: { fontSize: 16, fontWeight: 800, marginBottom: 6 } }, "🛵 IQP Rider pickup point"),
        loaded && !p && React.createElement("p", { role: "status", style: { background: "var(--gold-bg, #fff6db)", borderRadius: 10, padding: "10px 12px", fontWeight: 600, margin: "0 0 10px" } },
            "Not set yet, so buyers cannot choose an IQP Rider for your products and riders do not see your orders. Set it below."),
        React.createElement("p", { style: { color: "var(--muted)", fontSize: 15, marginTop: 0 } },
            "Where riders collect your goods. Buyers near you can then pay for an IQP Rider at checkout, and nearby riders get the job; you hand the goods over with the code on the order page."),
        p && React.createElement("p", { style: { fontSize: 15 } }, "✅ Saved: ", React.createElement("b", null, p.address), " (" + Number(p.lat).toFixed(4) + ", " + Number(p.lng).toFixed(4) + ")"),
        React.createElement("label", { className: "fl", htmlFor: "rider-addr" }, "1. Where riders collect (shop, gate, landmark)"),
        React.createElement("input", { id: "rider-addr", className: "fi", value: addr, maxLength: 255, onChange: (e) => setAddr(e.target.value), placeholder: "e.g. Bodija Market, gate 2, shop 14" }),
        React.createElement("p", { className: "fl", style: { margin: "12px 0 6px" } }, "2. Put it on the map (this saves it)"),
        React.createElement("div", { style: { display: "flex", gap: 10, flexWrap: "wrap" } },
            React.createElement("button", { type: "button", className: "btn btn-p btn-sm", disabled: busy, onClick: async () => { setErr(""); try { save(await riderHere()); } catch (e) { setErr(e.message); } } },
                busy ? "Saving…" : "📍 I am at the pickup point now"),
            React.createElement("button", { type: "button", className: "btn btn-o btn-sm", disabled: busy, onClick: () => setMap(!map) }, map ? "Close the map" : "🗺️ Search or pick on the map")),
        map && React.createElement(PickOnMap, { title: "Search the shop, street or market, or tap the map where riders collect the goods.", cta: "Save this pickup point",
            start: p ? { lat: +p.lat, lng: +p.lng, name: p.address } : null, onClose: () => setMap(false), onPick: (pt) => save(pt, pt.name) }),
        msg && React.createElement("p", { role: "status", style: { color: "var(--green)", fontWeight: 600, margin: "8px 0 0" } }, msg),
        err && React.createElement("p", { role: "alert", style: { color: "var(--pepper)", fontWeight: 600, margin: "8px 0 0" } }, err));
};


// v15.1 live map: Leaflet is loaded only when an order has a rider on the road (it is ~150 KB).
let riderLeaflet = null;
const loadLeaflet = () => riderLeaflet || (riderLeaflet = new Promise((ok, bad) => {
    if (window.L) return ok(window.L);
    const css = document.createElement("link"); css.rel = "stylesheet"; css.href = "/assets/vendor/leaflet/leaflet.css"; document.head.appendChild(css);
    const js = document.createElement("script"); js.src = "/assets/vendor/leaflet/leaflet.js"; js.onload = () => ok(window.L); js.onerror = () => { riderLeaflet = null; bad(new Error("map")); };
    document.head.appendChild(js);
}));

const RiderLiveMap = ({ orderRef }) => {
    const box = React.useRef(null), st = React.useRef({});
    const [info, setInfo] = useState(null);
    React.useEffect(() => {
        let stop = false;
        const draw = async () => {
            const { data } = await getJsonEndpoint("api/rider.php", { action: "track", ref: orderRef });
            if (stop || !data || !data.success) return;
            setInfo(data);
            const live = (data.riders || []).find((r) => r.live);
            if (!live || !box.current) return;
            const L = await loadLeaflet(); if (stop) return;
            const s = st.current;
            if (!s.map) {
                s.map = L.map(box.current, { zoomControl: true, attributionControl: true, scrollWheelZoom: false });
                L.tileLayer(data.tiles.url, { maxZoom: 19, attribution: data.tiles.attribution }).addTo(s.map);
                const pin = (c, t) => L.divIcon({ className: "", html: '<div style="font-size:26px;line-height:26px;filter:drop-shadow(0 2px 2px rgba(0,0,0,.35))">' + c + "</div>", iconSize: [26, 26], iconAnchor: [13, 13], tooltipAnchor: [0, -14] });
                s.rider = L.marker([live.lat, live.lng], { icon: pin("🛵"), title: "Rider", keyboard: false }).addTo(s.map).bindTooltip(live.rider, { permanent: true, direction: "top" });
                if (data.drop) s.home = L.marker([data.drop.lat, data.drop.lng], { icon: pin("🏠"), title: "You", keyboard: false }).addTo(s.map);
                s.map.fitBounds(L.latLngBounds([[live.lat, live.lng]].concat(data.drop ? [[data.drop.lat, data.drop.lng]] : [])).pad(0.35), { maxZoom: 16 });
            } else s.rider.setLatLng([live.lat, live.lng]);
        };
        draw().catch(() => { });
        const t = setInterval(() => draw().catch(() => { }), 15000);
        return () => { stop = true; clearInterval(t); if (st.current.map) { st.current.map.remove(); st.current = {}; } };
    }, [orderRef]);
    const live = info && (info.riders || []).find((r) => r.live);
    const coming = info && (info.riders || []).find((r) => r.status === "picked_up" && !r.live);
    return React.createElement("div", { "data-rider": "map", style: { marginTop: 10 } },
        live && React.createElement("p", { role: "status", style: { margin: "0 0 8px", fontWeight: 700 } },
            "🛵 " + live.rider + " is about " + live.minutes_left + " min away (" + live.km_left + " km)",
            React.createElement("span", { style: { fontWeight: 400, color: "var(--muted)", fontSize: 14 } }, " · updated " + (live.seen_seconds < 60 ? "just now" : Math.round(live.seen_seconds / 60) + " min ago"))),
        coming && !live && React.createElement("p", { style: { margin: "0 0 8px", color: "var(--muted)" } }, "The rider's location will show here when their phone next reports it."),
        React.createElement("div", { ref: box, role: live ? "img" : undefined, "aria-label": live ? "Map: the rider and your delivery point" : undefined,
            style: { height: live ? 260 : 0, borderRadius: 12, overflow: "hidden", border: live ? "1px solid var(--line)" : 0 } }));
};

const RiderRate = ({ job, onDone }) => {
    const [stars, setStars] = useState(0); const [note, setNote] = useState(""); const [busy, setBusy] = useState(false); const [err, setErr] = useState("");
    const send = async () => {
        if (!stars) { setErr("Choose 1 to 5 stars."); return; }
        setBusy(true); setErr("");
        const { data } = await postJsonEndpoint("api/rider.php", { action: "rate", job: job.id, stars, comment: note }).catch(() => ({ data: null }));
        setBusy(false);
        if (!data || !data.success) { setErr((data && data.message) || "Not sent. Try again."); return; }
        onDone();
    };
    return React.createElement("div", { style: { marginTop: 10, padding: 12, borderRadius: 12, background: "var(--field, #F4F6F2)" } },
        React.createElement("div", { style: { fontWeight: 700, marginBottom: 6 } }, "How was " + job.rider + "?"),
        React.createElement("div", { role: "radiogroup", "aria-label": "Stars for the rider", style: { display: "flex", gap: 4 } },
            [1, 2, 3, 4, 5].map((n) => React.createElement("button", { key: n, type: "button", role: "radio", "aria-checked": stars === n, "aria-label": n + (n === 1 ? " star" : " stars"),
                onClick: () => setStars(n), style: { fontSize: 28, lineHeight: 1, minWidth: 44, minHeight: 44, background: "none", border: 0, cursor: "pointer", color: n <= stars ? "#E0A100" : "#B9C0B5" } }, "★"))),
        React.createElement("input", { className: "fi", style: { marginTop: 6 }, maxLength: 280, value: note, onChange: (e) => setNote(e.target.value), placeholder: "Anything to add? (optional)", "aria-label": "Comment for the rider (optional)" }),
        err && React.createElement("p", { role: "alert", style: { color: "var(--pepper)", fontWeight: 600, margin: "6px 0 0" } }, err),
        React.createElement("button", { type: "button", className: "btn btn-p btn-sm", style: { marginTop: 8 }, disabled: busy, onClick: send }, busy ? "Sending…" : "Send rating"));
};

// v15.7: the buyer tips the rider from the IQP wallet after delivery (all of it goes to the rider)
const RiderTip = ({ job, onDone }) => {
    const [amt, setAmt] = useState(0); const [other, setOther] = useState(""); const [busy, setBusy] = useState(false); const [err, setErr] = useState("");
    const value = amt || Number(other) || 0;
    const send = async () => {
        if (value < 100) { setErr("Choose a tip of at least ₦100."); return; }
        if (!window.confirm("Tip " + job.rider + " " + riderNaira(value) + " from your IQP wallet?")) return;
        setBusy(true); setErr("");
        const { data } = await postJsonEndpoint("api/rider.php", { action: "tip", job: job.id, amount: value }).catch(() => ({ data: null }));
        setBusy(false);
        if (!data || !data.success) { setErr((data && data.message) || "Not sent. Try again."); return; }
        window.__iqpToast && window.__iqpToast(data.message); onDone();
    };
    return React.createElement("div", { "data-rider": "tip", style: { marginTop: 10, padding: 12, borderRadius: 12, background: "var(--field, #F4F6F2)" } },
        React.createElement("div", { style: { fontWeight: 700, marginBottom: 6 } }, "Tip " + job.rider + "? (optional, all of it goes to the rider)"),
        React.createElement("div", { role: "radiogroup", "aria-label": "Tip amount", style: { display: "flex", gap: 6, flexWrap: "wrap" } },
            [200, 500, 1000].map((v) => React.createElement("button", { key: v, type: "button", role: "radio", "aria-checked": amt === v, className: "btn btn-sm " + (amt === v ? "btn-p" : "btn-g"), onClick: () => { setAmt(v); setOther(""); } }, riderNaira(v))),
            React.createElement("input", { className: "fi", type: "number", min: 100, max: 20000, step: 50, inputMode: "numeric", value: other, onChange: (e) => { setOther(e.target.value); setAmt(0); },
                placeholder: "Other", "aria-label": "Other tip amount in naira", style: { width: 110, margin: 0 } })),
        err && React.createElement("p", { role: "alert", style: { color: "var(--pepper)", fontWeight: 600, margin: "6px 0 0" } }, err),
        React.createElement("button", { type: "button", className: "btn btn-p btn-sm", style: { marginTop: 8 }, disabled: busy || !value, onClick: send }, busy ? "Sending…" : value ? "Tip " + riderNaira(value) : "Choose an amount"));
};

const RIDER_STATUS = { open: "Looking for a rider", accepted: "Rider on the way to the seller", picked_up: "Rider has the goods, on the way to the buyer",
    delivered: "Delivered", dropped: "Left with a photo; waiting for the buyer to confirm", cancelled: "Cancelled" };

// v15.8 dispatch: what is happening now, the seller's "Ready for pickup", and "I'll deliver it myself" when nobody comes
const riderStatusText = (j) => {
    if (j.seller_delivers) return "The seller is delivering it themselves (the rider fee went back to the buyer)";
    const d = j.dispatch || {};
    if (j.status === "open" && d.ready === false) return "The seller is packing the goods";
    if (j.status === "open" && d.ready) return d.offering ? "Offering it to a nearby rider…" : "Looking for a rider";
    return RIDER_STATUS[j.status] || j.status;
};
const DispatchBox = ({ j, onDone }) => {
    const [busy, setBusy] = useState(false); const [err, setErr] = useState("");
    const d = j.dispatch || {};
    const go = async (action, ask) => {
        if (ask && !window.confirm(ask)) return;
        setBusy(true); setErr("");
        const { data } = await postJsonEndpoint("api/rider.php", { action, job: j.id }).catch(() => ({ data: null }));
        setBusy(false);
        if (!data || !data.success) { setErr((data && data.message) || "Not done. Try again."); return; }
        window.__iqpToast && window.__iqpToast(data.message); onDone();
    };
    if (j.status !== "open" || j.seller_delivers) return null;
    return React.createElement("div", { "data-rider": "dispatch", style: { marginTop: 8, padding: 12, borderRadius: 12, background: "var(--field, #F4F6F2)" } },
        j.can_ready && React.createElement(React.Fragment, null,
            React.createElement("p", { style: { margin: "0 0 8px" } }, "Pack the goods first. When they are ready to hand over, tap the button: IQP then offers the delivery to the nearest rider, one at a time."),
            React.createElement("button", { type: "button", className: "btn btn-p", disabled: busy, onClick: () => go("ready") }, busy ? "Sending…" : "📦 Ready for pickup")),
        d.ready && React.createElement("p", { style: { margin: 0, fontSize: 15 } },
            (d.offers ? "Offered to " + d.offers + " rider" + (d.offers === 1 ? "" : "s") + " so far, searching within " + d.radius_km + " km" : "Searching for riders within " + d.radius_km + " km") +
            (d.minutes != null ? " · " + d.minutes + " min since ready" : "") + (d.boost > 0 ? " · IQP added a ₦" + Number(d.boost).toLocaleString() + " boost" : "") + "."),
        d.escalated && React.createElement("p", { role: "status", style: { margin: "6px 0 0", fontWeight: 600 } }, "No rider has taken it for an hour. IQP staff have been told and are calling riders."),
        j.can_self_deliver && React.createElement("button", { type: "button", className: "btn btn-g btn-sm", style: { marginTop: 8 }, disabled: busy,
            onClick: () => go("self_deliver", "Deliver this order yourself? The buyer gets the rider fee back, and you hand over the goods with the buyer's code.") }, "🚚 I'll deliver it myself"),
        err && React.createElement("p", { role: "alert", style: { color: "var(--pepper)", fontWeight: 600, margin: "6px 0 0" } }, err));
};

const OrderRiderPanel = ({ orderRef, isBuyer }) => {
    const [jobs, setJobs] = useState(null);
    const [n, setN] = useState(0);
    React.useEffect(() => {
        let stop = false;
        const f = () => getJsonEndpoint("api/rider.php", { action: "order", ref: orderRef }).then(({ data }) => { if (!stop && data && data.success) setJobs(data.jobs); }).catch(() => { });
        f(); const t = setInterval(f, 30000);
        return () => { stop = true; clearInterval(t); };
    }, [orderRef, n]);
    if (!jobs || !jobs.length) return null;
    return React.createElement("div", { className: "card", style: { padding: 20, marginBottom: 16 }, "data-rider": "order" },
        React.createElement("h3", { style: { fontSize: 16, fontWeight: 800, marginBottom: 8 } }, "🛵 IQP Rider"),
        jobs.map((j) => React.createElement("div", { key: j.id, style: { padding: "10px 0", borderTop: "1px solid var(--line)" } },
            React.createElement("div", { style: { display: "flex", justifyContent: "space-between", gap: 10, flexWrap: "wrap" } },
                React.createElement("b", null, "From " + j.seller), React.createElement("span", null, riderNaira(j.fee) + " · about " + j.km + " km")),
            React.createElement("p", { style: { margin: "4px 0", fontWeight: 600 } }, riderStatusText(j)),
            React.createElement(DispatchBox, { j, onDone: () => setN(n + 1) }),
            j.rider && React.createElement("p", { style: { margin: "4px 0", fontSize: 15 } }, "Rider: " + j.rider + " · " + j.vehicle + (j.plate ? " · " + j.plate : ""),
                j.rider_phone ? React.createElement("span", null, " · ", React.createElement("a", { href: "tel:" + j.rider_phone }, "Call " + j.rider_phone)) : null),
            j.pickup_code && React.createElement("div", { style: { background: "var(--field, #F4F6F2)", borderRadius: 12, padding: 12, marginTop: 8 } },
                React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, "Pickup code for the rider"),
                React.createElement("div", { style: { fontSize: 30, fontWeight: 900, letterSpacing: ".3em" } }, j.pickup_code),
                React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, "Read it to the rider only when you hand over the goods. It marks your part dispatched.")),
            isBuyer && j.can_rate && React.createElement(RiderRate, { job: j, onDone: () => setN(n + 1) }),
            j.rated && React.createElement("p", { style: { margin: "6px 0 0", fontSize: 15 } }, (isBuyer ? "You rated " : "The buyer rated ") + j.rider + " " + "★".repeat(j.rated) + "☆".repeat(5 - j.rated)),
            isBuyer && j.can_tip && React.createElement(RiderTip, { job: j, onDone: () => setN(n + 1) }),
            j.tip > 0 && React.createElement("p", { style: { margin: "6px 0 0", fontSize: 15 } }, isBuyer ? "🎉 You tipped " + j.rider + " " + riderNaira(j.tip) + ". Thank you!" : "🎉 The buyer tipped " + j.rider + " " + riderNaira(j.tip) + " (it goes to the rider)."))),
        isBuyer && jobs.some((j) => j.status === "picked_up") && React.createElement(RiderLiveMap, { orderRef }));
};

// ── v15.2 Self-pickup on an order page ───────────────────────────────────
// Buyer: pickup address, seller's phone, Start my trip (shares the phone's position every ~15 s while this page is open).
// Seller: sees the buyer coming (distance, minutes, map) and enters the buyer's 6-digit code at the counter.
const COLLECT_STATUS = { waiting: "Waiting for you to collect", on_way: "On the way to collect", collected: "Collected", cancelled: "Cancelled" };
const OrderCollectPanel = ({ orderRef }) => {
    const [rows, setRows] = useState(null);
    const [n, setN] = useState(0);
    const [msg, setMsg] = useState("");
    const [code, setCode] = useState({});
    const box = React.useRef(null), st = React.useRef({}), watch = React.useRef(null), last = React.useRef(0), tiles = React.useRef(null);
    React.useEffect(() => {
        let stop = false;
        const f = () => getJsonEndpoint("api/rider.php", { action: "collect", ref: orderRef }).then(({ data }) => { if (!stop && data && data.success) { tiles.current = data.tiles; setRows(data.collections); } }).catch(() => { });
        f(); const t = setInterval(f, 15000);
        return () => { stop = true; clearInterval(t); };
    }, [orderRef, n]);
    const onWay = rows && rows.some((r) => r.role === "buyer" && r.status === "on_way");
    // buyer on the way: share the phone's position while this page is open
    React.useEffect(() => {
        if (!onWay || !navigator.geolocation) return;
        const send = (p) => { const now = Date.now(); if (now - last.current < 14000) return; last.current = now;
            postJsonEndpoint("api/rider.php", { action: "collect_ping", lat: p.coords.latitude, lng: p.coords.longitude }).catch(() => { }); };
        watch.current = navigator.geolocation.watchPosition(send, () => setMsg("Location is off, so the seller cannot see you coming. Allow location for iqpbox.com."), { enableHighAccuracy: true, maximumAge: 10000 });
        return () => { if (watch.current != null) navigator.geolocation.clearWatch(watch.current); watch.current = null; };
    }, [onWay]);
    const liveRow = rows && rows.find((r) => r.live);
    // a map with the buyer and the pickup point
    React.useEffect(() => {
        if (!liveRow || !box.current) return;
        let stop = false;
        loadLeaflet().then((L) => {
            if (stop) return;
            const s = st.current, me = [liveRow.lat, liveRow.lng], pp = [liveRow.pickup.lat, liveRow.pickup.lng];
            if (!s.map) {
                s.map = L.map(box.current, { scrollWheelZoom: false });
                const t = tiles.current || { url: "https://tile.openstreetmap.org/{z}/{x}/{y}.png", attribution: "© OpenStreetMap contributors" };
                L.tileLayer(t.url, { maxZoom: 19, attribution: t.attribution }).addTo(s.map);
                const pin = (c) => L.divIcon({ className: "", html: '<div style="font-size:26px;line-height:26px">' + c + "</div>", iconSize: [26, 26], iconAnchor: [13, 13], tooltipAnchor: [0, -14] });
                s.buyer = L.marker(me, { icon: pin("🚶"), keyboard: false }).addTo(s.map).bindTooltip(liveRow.role === "buyer" ? "You" : liveRow.buyer, { permanent: true, direction: "top" });
                L.marker(pp, { icon: pin("🏪"), keyboard: false }).addTo(s.map);
                s.map.fitBounds(L.latLngBounds([me, pp]).pad(0.35), { maxZoom: 16 });
            } else s.buyer.setLatLng(me);
        }).catch(() => { });
        return () => { stop = true; };
    }, [liveRow && liveRow.lat, liveRow && liveRow.lng]);
    React.useEffect(() => () => { if (st.current.map) { st.current.map.remove(); st.current = {}; } }, []);
    if (!rows || !rows.length) return null;
    const act = async (body, ok) => {
        setMsg("");
        const { data } = await postJsonEndpoint("api/rider.php", Object.assign({ ref: orderRef }, body)).catch(() => ({ data: null }));
        setMsg((data && data.message) || "Not saved. Try again.");
        if (data && data.success) { if (ok) ok(); setN(n + 1); }
    };
    const start = async (r) => {
        if (navigator.geolocation) await new Promise((res) => navigator.geolocation.getCurrentPosition(res, res, { timeout: 8000 }));
        act({ action: "collect_start", seller_id: r.seller_id });
    };
    return React.createElement("div", { className: "card", style: { padding: 20, marginBottom: 16 }, "data-collect": "order" },
        React.createElement("h3", { style: { fontSize: 16, fontWeight: 800, marginBottom: 8 } }, "🚶 Collect it yourself"),
        rows.map((r) => React.createElement("div", { key: r.seller_id, style: { padding: "10px 0", borderTop: "1px solid var(--line)" } },
            React.createElement("b", null, r.role === "buyer" ? "From " + r.seller : r.buyer + " collects from you"),
            React.createElement("p", { style: { margin: "4px 0", fontWeight: 600 } }, COLLECT_STATUS[r.status] || r.status),
            React.createElement("p", { style: { margin: "4px 0", fontSize: 15 } }, "📍 " + r.address,
                r.seller_phone ? React.createElement("span", null, " · ", React.createElement("a", { href: "tel:" + r.seller_phone }, "Call " + r.seller_phone)) : null),
            r.live && React.createElement("p", { role: "status", style: { margin: "4px 0", fontWeight: 700 } },
                (r.role === "buyer" ? "You are" : r.buyer + " is") + " about " + r.km_left + " km away (about " + r.minutes_left + " min)",
                React.createElement("span", { style: { fontWeight: 400, color: "var(--muted)", fontSize: 14 } }, " · updated " + (r.seen_seconds < 60 ? "just now" : Math.round(r.seen_seconds / 60) + " min ago"))),
            r.role === "seller" && r.status === "on_way" && !r.live && React.createElement("p", { style: { margin: "4px 0", color: "var(--muted)" } }, "Their position shows here when their phone next reports it."),
            r.role === "buyer" && r.status === "waiting" && React.createElement("button", { type: "button", className: "btn btn-p btn-sm", onClick: () => start(r) }, "🚶 Start my trip"),
            r.role === "buyer" && r.status === "on_way" && React.createElement("div", null,
                React.createElement("p", { style: { margin: "4px 0", fontSize: 15 } }, "The seller can see you coming while this page or Farm World is open. Give them your 6-digit handover code (above) when you collect."),
                React.createElement("a", { className: "btn btn-o btn-sm", href: "/world/", style: { marginRight: 8 } }, "🌍 See my trip in Farm World"),
                React.createElement("button", { type: "button", className: "btn btn-g btn-sm", onClick: () => act({ action: "collect_stop", seller_id: r.seller_id }) }, "Stop sharing")),
            r.role === "seller" && r.status !== "collected" && r.status !== "cancelled" && React.createElement("form", { style: { display: "flex", gap: 8, flexWrap: "wrap", marginTop: 6 },
                onSubmit: (e) => { e.preventDefault(); act({ action: "collect_done", code: code[r.seller_id] || "" }, () => setCode({})); } },
                React.createElement("input", { className: "fi", inputMode: "numeric", maxLength: 6, style: { maxWidth: 170 }, "aria-label": "Buyer's 6-digit code", placeholder: "Buyer's 6-digit code",
                    value: code[r.seller_id] || "", onChange: (e) => setCode(Object.assign({}, code, { [r.seller_id]: e.target.value.replace(/\D/g, "") })) }),
                React.createElement("button", { type: "submit", className: "btn btn-p btn-sm" }, "Mark collected")),
            r.collected_at && React.createElement("p", { style: { margin: "4px 0", fontSize: 14, color: "var(--muted)" } }, "Collected " + r.collected_at))),
        msg && React.createElement("p", { role: "status", style: { margin: "8px 0 0", fontWeight: 600 } }, msg),
        React.createElement("div", { ref: box, role: liveRow ? "img" : undefined, "aria-label": liveRow ? "Map: the buyer and the pickup point" : undefined,
            style: { height: liveRow ? 240 : 0, borderRadius: 12, overflow: "hidden", marginTop: liveRow ? 10 : 0 } }));
};
