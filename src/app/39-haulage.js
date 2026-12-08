// ── v12: haulage board (/haulage) ──────────────────────────────────────
const HaulagePage = ({ user, setNav }) => {
    const [loads, setLoads] = React.useState(null); const [mine, setMine] = React.useState(null); const [place, setPlace] = React.useState("");
    const [msg, setMsg] = React.useState(""); const [open, setOpen] = React.useState(null);
    const [f, setF] = React.useState({ from_place: "", to_place: "", cargo: "", weight_kg: "", pickup_date: "", budget: "" });
    const [q, setQ] = React.useState({ price: "", vehicle: "", note: "" });
    const load = async () => {
        const b = await getJsonEndpoint("api/haulage.php", { action: "board", place }); setLoads((b.data && b.data.loads) || []);
        if (user) { const m = await getJsonEndpoint("api/haulage.php", { action: "mine" }); setMine(m.data && m.data.success ? m.data : null); }
    };
    React.useEffect(() => { load(); }, [user && user.id]);
    const act = async (body) => {
        if (!user) { setNav("login"); return; }
        const { data } = await postJsonEndpoint("api/haulage.php", body); setMsg((data && data.message) || "Could not save.");
        if (data && data.success) { setOpen(null); setQ({ price: "", vehicle: "", note: "" }); load(); }
    };
    const inp = { padding: "10px 12px", fontSize: 16, border: "1px solid var(--line)", borderRadius: 8 };
    const lab = (label, el) => React.createElement("label", { style: { display: "grid", gap: 4, fontSize: 14, fontWeight: 600 } }, label, el);
    const fi = (o, set, k, props) => React.createElement("input", Object.assign({ value: o[k], onChange: (e) => set(Object.assign({}, o, { [k]: e.target.value })), style: inp }, props || {}));
    const money = (n) => "₦" + Number(n).toLocaleString();
    const route = (l) => l.from_place + " → " + l.to_place;
    return React.createElement("div", { className: "afade", style: { maxWidth: 980, margin: "0 auto", display: "grid", gap: 16 } },
        React.createElement(SH, { title: "🚚 Haulage board", sub: "Post a load and get quotes from haulers, or find loads to carry" }),
        React.createElement("p", { className: "card", style: { padding: 14, margin: 0, fontSize: 14 } },
            "IQP only connects you. You agree the price, pickup and payment directly with the hauler, and IQP's escrow does not cover haulage. Phone numbers are shared only after a quote is accepted. Meet in public, check the vehicle papers and never pay the full fare before loading."),
        msg ? React.createElement("p", { role: "status", style: { fontWeight: 600, margin: 0 } }, msg) : null,
        React.createElement("div", { style: { display: "grid", gridTemplateColumns: "minmax(0,1fr) 340px", gap: 16 }, className: "gr2" },
            React.createElement("section", { className: "card", style: { padding: 20 }, "aria-label": "Open loads" },
                React.createElement("div", { style: { display: "flex", gap: 8, alignItems: "center", marginBottom: 10, flexWrap: "wrap" } },
                    React.createElement("h2", { style: { margin: 0, fontSize: 18, flex: 1 } }, "Open loads"),
                    React.createElement("input", { "aria-label": "Filter by place", placeholder: "Filter by place", value: place, onChange: (e) => setPlace(e.target.value), style: Object.assign({}, inp, { width: 170 }) }),
                    React.createElement("button", { className: "btn btn-g btn-sm", onClick: load }, "Search")),
                !loads ? "Loading…" : !loads.length ? React.createElement("p", { style: { color: "var(--muted)" } }, "No open loads right now.") :
                loads.map((l) => React.createElement("div", { key: l.id, "data-load": l.id, style: { borderTop: "1px solid var(--line)", padding: "10px 0" } },
                    React.createElement("div", { style: { display: "flex", gap: 10, flexWrap: "wrap", alignItems: "baseline" } },
                        React.createElement("b", null, route(l)), React.createElement("span", null, l.cargo + " · " + Number(l.weight_kg).toLocaleString() + " kg"),
                        React.createElement("span", null, "pickup " + fmtDay(l.pickup_date)), l.budget ? React.createElement("span", null, "budget " + money(l.budget)) : null,
                        React.createElement("span", { style: { color: "var(--muted)", fontSize: 14 } }, "by " + l.poster + " · " + l.quotes + " quote(s)")),
                    l.yours ? React.createElement("span", { style: { fontSize: 14 } }, "Your load") :
                    l.my_quote ? React.createElement("div", { style: { fontSize: 14, marginTop: 4 } }, "You quoted " + money(l.my_quote.price) + " ",
                        React.createElement("button", { className: "btn btn-sm", onClick: () => act({ action: "withdraw", load_id: l.id }) }, "Withdraw")) :
                    open === l.id ? React.createElement("form", { style: { display: "flex", gap: 8, flexWrap: "wrap", marginTop: 6 }, onSubmit: (e) => { e.preventDefault(); act(Object.assign({ action: "quote", load_id: l.id }, q)); } },
                        fi(q, setQ, "price", { "aria-label": "Your price (₦)", placeholder: "Price ₦", inputMode: "decimal", required: true, style: Object.assign({}, inp, { width: 120 }) }),
                        fi(q, setQ, "vehicle", { "aria-label": "Vehicle", placeholder: "Vehicle, e.g. 5t truck", required: true }),
                        fi(q, setQ, "note", { "aria-label": "Note", placeholder: "Note (optional)" }),
                        React.createElement("button", { className: "btn btn-p btn-sm", type: "submit" }, "Send quote")) :
                    React.createElement("button", { className: "btn btn-g btn-sm", style: { marginTop: 4 }, onClick: () => user ? setOpen(l.id) : setNav("login") }, "Quote")))),
            React.createElement("form", { className: "card", style: { padding: 20, display: "grid", gap: 10, alignSelf: "start" }, "aria-label": "Post a load", onSubmit: (e) => { e.preventDefault(); act(Object.assign({ action: "post" }, f)); } },
                React.createElement("h2", { style: { margin: 0, fontSize: 18 } }, "Post a load"),
                lab("From", fi(f, setF, "from_place", { required: true, placeholder: "e.g. Bodija, Ibadan" })), lab("To", fi(f, setF, "to_place", { required: true, placeholder: "e.g. Mile 12, Lagos" })),
                lab("Cargo", fi(f, setF, "cargo", { required: true, placeholder: "e.g. 40 bags of garri" })), lab("Weight (kg)", fi(f, setF, "weight_kg", { type: "number", min: 1, required: true })),
                lab("Pickup date", fi(f, setF, "pickup_date", { type: "date", required: true })), lab("Budget (₦, optional)", fi(f, setF, "budget", { inputMode: "decimal" })),
                React.createElement("button", { className: "btn btn-p", type: "submit" }, user ? "Post load" : "Sign in to post"))),
        mine ? React.createElement("section", { className: "card", style: { padding: 20 }, "aria-label": "Your loads and quotes" },
            React.createElement("h2", { style: { marginTop: 0, fontSize: 18 } }, "Your loads"),
            !mine.loads.length ? React.createElement("p", { style: { color: "var(--muted)" } }, "None yet.") :
            mine.loads.map((l) => React.createElement("div", { key: l.id, style: { borderTop: "1px solid var(--line)", padding: "10px 0" } },
                React.createElement("b", null, route(l) + " · " + l.cargo), " ", React.createElement("span", null, "(" + l.status + ")"),
                l.status === "booked" ? React.createElement("p", { style: { margin: "4px 0" } }, "Hauler: " + l.hauler_name + " · ", React.createElement("a", { href: "tel:" + l.hauler_phone }, l.hauler_phone || "no phone on file")) : null,
                l.status === "open" ? React.createElement("div", null,
                    !l.quotes.length ? React.createElement("p", { style: { margin: "4px 0", color: "var(--muted)" } }, "No quotes yet.") :
                    l.quotes.map((x) => React.createElement("div", { key: x.id, style: { display: "flex", gap: 10, flexWrap: "wrap", alignItems: "center", margin: "4px 0" } },
                        React.createElement("b", null, money(x.price)), React.createElement("span", null, x.vehicle + " · " + x.hauler + " · " + x.jobs + " job(s) done here"), x.note ? React.createElement("span", { style: { color: "var(--muted)" } }, x.note) : null,
                        x.status === "offered" ? React.createElement("button", { className: "btn btn-p btn-sm", onClick: () => act({ action: "accept", quote_id: x.id }) }, "Accept") : React.createElement("span", null, x.status))),
                    React.createElement("button", { className: "btn btn-sm", onClick: () => act({ action: "cancel", load_id: l.id }) }, "Cancel load")) : null)),
            React.createElement("h2", { style: { fontSize: 18 } }, "Your quotes"),
            !mine.quotes.length ? React.createElement("p", { style: { color: "var(--muted)" } }, "None yet.") :
            mine.quotes.map((x) => React.createElement("div", { key: x.load_id, style: { borderTop: "1px solid var(--line)", padding: "8px 0" } },
                React.createElement("b", null, x.from_place + " → " + x.to_place), " · " + money(x.price) + " · " + x.status,
                x.poster_phone ? React.createElement("span", null, " · customer " + x.poster_name + ": ", React.createElement("a", { href: "tel:" + x.poster_phone }, x.poster_phone)) : null))) : null);
};
