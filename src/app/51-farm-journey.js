// ── v15.3 Seller farm journey ─────────────────────────────────────────────
// Sellers link posts from their own Facebook, Instagram, TikTok, YouTube or X and their profile pages (Dashboard →
// Farm journey). Buyers see them on /farm/<seller id> and browse sellers on /farm. A post is a card with a link; it is
// loaded from the platform only when the buyer taps "Show here" (no third-party scripts, nothing tracked before then).
// IQP Farms' own story stays on /journey ("Our story").
const FJ_ICON = { facebook: "📘", instagram: "📸", tiktok: "🎵", youtube: "▶️", x: "𝕏" };
const FJ_NAME = { facebook: "Facebook", instagram: "Instagram", tiktok: "TikTok", youtube: "YouTube", x: "X (Twitter)" };

const JourneyPost = ({ p, onRemove }) => {
    const [show, setShow] = useState(false);
    const tall = p.platform === "instagram" || p.platform === "tiktok";
    return React.createElement("article", { className: "card", style: { padding: 14, display: "flex", flexDirection: "column", gap: 8 }, "data-journey": "post" },
        React.createElement("div", { style: { display: "flex", justifyContent: "space-between", gap: 8, alignItems: "center" } },
            React.createElement("b", null, (FJ_ICON[p.platform] || "🔗") + " " + p.label),
            React.createElement("span", { style: { fontSize: 13, color: "var(--muted)" } }, String(p.added || "").slice(0, 10))),
        p.caption ? React.createElement("p", { style: { margin: 0, lineHeight: 1.5 } }, p.caption) : null,
        show && p.embed ? React.createElement("iframe", { src: p.embed, title: p.label + " post", loading: "lazy", allow: "encrypted-media; picture-in-picture; fullscreen",
            referrerPolicy: "strict-origin-when-cross-origin", style: { width: "100%", height: p.platform === "youtube" ? 220 : tall ? 560 : 460, border: 0, borderRadius: 10, background: "#fff" } }) : null,
        React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap" } },
            p.embed && !show ? React.createElement("button", { type: "button", className: "btn btn-p btn-sm", onClick: () => setShow(true) }, "Show here") : null,
            React.createElement("a", { className: "btn btn-o btn-sm", href: p.url, target: "_blank", rel: "noopener noreferrer nofollow" }, "Open on " + p.label + " ↗"),
            onRemove ? React.createElement("button", { type: "button", className: "btn btn-g btn-sm", onClick: () => onRemove(p) }, "Remove") : null),
        !show && p.embed ? React.createElement("p", { style: { margin: 0, fontSize: 13, color: "var(--muted)" } }, "Showing it here loads it from " + p.label + ", which may set its own cookies.") : null);
};

const JourneyLinks = ({ links }) => {
    const ks = Object.keys(links || {});
    if (!ks.length) return null;
    return React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", margin: "8px 0 16px" } },
        ks.map((k) => React.createElement("a", { key: k, className: "btn btn-g btn-sm", href: links[k], target: "_blank", rel: "noopener noreferrer nofollow" }, (FJ_ICON[k] || "🔗") + " " + (FJ_NAME[k] || k))));
};

const FarmJourneyPage = ({ id, setNav, user }) => {
    const pre = window.__iqpData && window.__iqpData.journey && String(window.__iqpData.journey.seller_id) === String(id) ? window.__iqpData.journey : null;
    const [j, setJ] = useState(pre); const [list, setList] = useState(null); const [err, setErr] = useState("");
    useEffect(() => {
        if (id) { if (!pre) getJsonEndpoint("api/farm.php", { action: "journey", seller_id: id }).then(({ data }) => { if (data && data.journey) setJ(data.journey); else setErr("This farm journey was not found."); }).catch(() => setErr("Could not load it. Try again.")); }
        else getJsonEndpoint("api/farm.php", { action: "journeys" }).then(({ data }) => setList((data && data.sellers) || [])).catch(() => setList([]));
    }, [id]);
    if (!id) return React.createElement("div", { className: "afade", "data-page": "journeys" },
        React.createElement(SH, { title: "🎬 Farm journeys", sub: "Farm updates that IQP sellers share from their own Facebook, Instagram, TikTok, YouTube and X." }),
        list === null ? React.createElement("p", null, "Loading…") : !list.length ? React.createElement("p", { className: "empty-hint" }, "No seller has shared a farm journey yet. Sellers: add yours in Dashboard → Farm journey.")
            : React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(260px,1fr))", gap: 14 } },
                list.map((x) => React.createElement("button", { key: x.seller_id, type: "button", className: "card card-h", onClick: () => setNav("farm", String(x.seller_id)), style: { padding: 18, textAlign: "left", cursor: "pointer", border: "1px solid var(--line)" } },
                    React.createElement("div", { style: { fontWeight: 800, fontSize: 17 } }, "🌾 " + x.name),
                    x.where ? React.createElement("div", { style: { color: "var(--muted)", fontSize: 14 } }, x.where + (x.crops ? " · " + x.crops : "")) : null,
                    React.createElement("div", { style: { marginTop: 8, fontSize: 14 } }, x.posts + " post" + (x.posts === 1 ? "" : "s") + (x.latest.caption ? " · latest: " + x.latest.caption : ""))))),
        React.createElement("p", { style: { marginTop: 20, fontSize: 14, color: "var(--muted)" } }, "IQP Farms' own story is on ", React.createElement("a", { href: "/journey", onClick: (e) => { e.preventDefault(); setNav("journey"); } }, "Our story"), "."));
    if (err) return React.createElement("div", { className: "card", style: { padding: 24 } }, err);
    if (!j) return React.createElement("p", null, "Loading…");
    const f = j.farm;
    const mine = user && String(user.id) === String(j.seller_id);
    return React.createElement("div", { className: "afade", "data-page": "journey" },
        React.createElement(SH, { title: "🎬 " + j.name + "'s farm journey", sub: f ? "Farm in " + f.lga + ", " + f.state + " · grows " + f.crops : "A seller on IQP Farms" }),
        f && f.about ? React.createElement("p", { style: { maxWidth: 720, lineHeight: 1.6 } }, f.about) : null,
        React.createElement(JourneyLinks, { links: j.links }),
        React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", marginBottom: 16 } },
            j.products ? React.createElement("button", { type: "button", className: "btn btn-p btn-sm", onClick: () => setNav("shop") }, "Shop produce →") : null,
            mine ? React.createElement("button", { type: "button", className: "btn btn-o btn-sm", onClick: () => { setNav("dashboard"); setTimeout(() => { location.hash = "journey"; }, 50); } }, "Edit my farm journey") : null),
        j.posts.length ? React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(300px,1fr))", gap: 14 } }, j.posts.map((p) => React.createElement(JourneyPost, { key: p.id, p })))
            : React.createElement("p", { className: "empty-hint" }, "No posts yet."),
        React.createElement("p", { style: { marginTop: 18, fontSize: 13, color: "var(--muted)" } }, "Posts are chosen by the seller and stay on " + "the platform they came from. IQP Farms holds your payment in escrow until you confirm delivery."));
};

// Dashboard → Farm journey (sellers)
const MyFarmJourney = ({ user }) => {
    const [j, setJ] = useState(null); const [url, setUrl] = useState(""); const [cap, setCap] = useState(""); const [links, setLinks] = useState({});
    const [msg, setMsg] = useState(""); const [err, setErr] = useState(""); const [busy, setBusy] = useState(false);
    const take = (d) => { setJ(d); setLinks(Object.assign({ facebook: "", instagram: "", tiktok: "", youtube: "", x: "" }, d.links || {})); };
    useEffect(() => { if (user) getJsonEndpoint("api/farm.php", { action: "journey", seller_id: user.id }).then(({ data }) => data && data.journey && take(data.journey)).catch(() => { }); }, [user && user.id]);
    const post = async (body, after) => {
        setBusy(true); setMsg(""); setErr("");
        const { data } = await postJsonEndpoint("api/farm.php", body).catch(() => ({ data: null })); setBusy(false);
        if (data && data.success) { take(data.journey); setMsg(data.message); if (after) after(); } else setErr((data && data.message) || "Not saved. Try again.");
    };
    if (!j) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    return React.createElement("div", { "data-dashboard": "journey" },
        React.createElement("div", { className: "card", style: { padding: 22, marginBottom: 16 } },
            React.createElement("h2", { style: { fontSize: 20, marginBottom: 6 } }, "🎬 Your farm journey"),
            React.createElement("p", { style: { color: "var(--muted)", marginBottom: 12 } }, "Show buyers what happens on your farm with posts from your own Facebook, Instagram, TikTok, YouTube or X. They appear on your public page, on your products and at your Farm World stall."),
            React.createElement("a", { className: "btn btn-o btn-sm", href: "/farm/" + user.id }, "See my public page →"),
            err && React.createElement("div", { className: "alert-error", role: "alert", style: { marginTop: 12 } }, err),
            msg && React.createElement("div", { role: "status", style: { color: "var(--green)", margin: "12px 0 0", fontWeight: 600 } }, msg),
            React.createElement("form", { onSubmit: (e) => { e.preventDefault(); post({ action: "journey_add", url, caption: cap }, () => { setUrl(""); setCap(""); }); }, style: { display: "grid", gap: 8, marginTop: 16 } },
                React.createElement("label", { className: "fl", htmlFor: "fj-url" }, "Link to a post"),
                React.createElement("input", { id: "fj-url", className: "fi", type: "url", inputMode: "url", required: true, value: url, onChange: (e) => setUrl(e.target.value), placeholder: "https://www.instagram.com/p/…   or   https://youtu.be/…" }),
                React.createElement("label", { className: "fl", htmlFor: "fj-cap" }, "What it shows (optional)"),
                React.createElement("input", { id: "fj-cap", className: "fi", maxLength: 280, value: cap, onChange: (e) => setCap(e.target.value), placeholder: "e.g. Harvesting scotch bonnet, June" }),
                React.createElement("button", { className: "btn btn-p", type: "submit", disabled: busy || !url }, busy ? "Adding…" : "Add to my farm journey"))),
        React.createElement("div", { className: "card", style: { padding: 22, marginBottom: 16 } },
            React.createElement("h3", { style: { fontSize: 17, marginBottom: 8 } }, "Your pages"),
            React.createElement("p", { style: { color: "var(--muted)", fontSize: 14, marginBottom: 10 } }, "A link or a @handle for each account you use. Leave blank to hide it."),
            React.createElement("form", { onSubmit: (e) => { e.preventDefault(); post(Object.assign({ action: "journey_links" }, links)); }, style: { display: "grid", gap: 8 } },
                Object.keys(FJ_NAME).map((k) => React.createElement("label", { key: k, style: { display: "grid", gap: 4 } },
                    React.createElement("span", { style: { fontWeight: 600 } }, FJ_ICON[k] + " " + FJ_NAME[k]),
                    React.createElement("input", { className: "fi", value: links[k] || "", onChange: (e) => setLinks(Object.assign({}, links, { [k]: e.target.value })), placeholder: k === "facebook" ? "https://www.facebook.com/yourfarm" : "@yourfarm" }))),
                React.createElement("button", { className: "btn btn-o", type: "submit", disabled: busy }, "Save my pages"))),
        React.createElement("h3", { style: { fontSize: 17, margin: "6px 0 10px" } }, "Posts on your farm journey (" + j.posts.length + ")"),
        j.posts.length ? React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(280px,1fr))", gap: 14 } },
            j.posts.map((p) => React.createElement(JourneyPost, { key: p.id, p, onRemove: (x) => post({ action: "journey_remove", id: x.id }) })))
            : React.createElement("p", { className: "empty-hint" }, "No posts yet. Paste a link above."));
};
