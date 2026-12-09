// ── v14 IQP assistant: one chat for the whole site (panel on every page + the AI page) ──
// The system prompt lives on the server (api/agent.php). Action cards do nothing until the person presses Confirm.
const agentAsk = (text, context) => { try { window.dispatchEvent(new CustomEvent("iqp-agent", { detail: { text, context } })); } catch (_) {} };
const agentPost = async (body) => {
    const res = await fetch("api/agent.php", { method: "POST", credentials: "same-origin", headers: { "Content-Type": "application/json", "X-CSRF-Token": getCsrfToken() }, body: JSON.stringify(body) });
    let d = null; try { d = await res.json(); } catch (_) {}
    return d || { success: false, message: "The assistant did not answer. Try again." };
};
const AGENT_VOICE_LANGS = [["en-NG", "English"], ["yo-NG", "Yorùbá"], ["ha-NG", "Hausa"], ["ig-NG", "Igbo"], ["fr-FR", "Français"]];
const agentStore = { get: (k) => { try { return sessionStorage.getItem(k); } catch (_) { return null; } }, set: (k, v) => { try { v == null ? sessionStorage.removeItem(k) : sessionStorage.setItem(k, v); } catch (_) {} } };
const agentFileToB64 = (file) => new Promise((ok, bad) => {
    // Photos are shrunk in the browser to at most 1280 px so they upload quickly on mobile data.
    const img = new Image(), url = URL.createObjectURL(file);
    img.onload = () => { const k = Math.min(1, 1280 / Math.max(img.width, img.height)), c = document.createElement("canvas"); c.width = Math.round(img.width * k); c.height = Math.round(img.height * k); c.getContext("2d").drawImage(img, 0, 0, c.width, c.height); URL.revokeObjectURL(url); ok({ media_type: "image/jpeg", data: c.toDataURL("image/jpeg", 0.85).split(",")[1], preview: c.toDataURL("image/jpeg", 0.5) }); };
    img.onerror = () => { URL.revokeObjectURL(url); bad(new Error("That file is not a photo.")); };
    img.src = url;
});
const AgentChat = ({ user, setNav, ctx, starter, height }) => {
    const [msgs, setMsgs] = useState(() => { try { return JSON.parse(agentStore.get("iqp.agent.msgs") || "[]"); } catch (_) { return []; } });
    const [conv, setConv] = useState(() => Number(agentStore.get("iqp.agent.conv")) || null);
    const [input, setInput] = useState("");
    const [busy, setBusy] = useState(false);
    const [status, setStatus] = useState(null);
    const [photo, setPhoto] = useState(null);
    const [lang, setLang] = useState("en-NG");
    const [listening, setListening] = useState(false);
    const endRef = useRef(null), fileRef = useRef(null), recRef = useRef(null), sentStarter = useRef(null);
    const SR = typeof window !== "undefined" && (window.SpeechRecognition || window.webkitSpeechRecognition);
    useEffect(() => { fetch("api/agent.php?action=status", { credentials: "same-origin" }).then(r => r.json()).then(setStatus).catch(() => setStatus({ enabled: false })); }, [user && user.id]);
    useEffect(() => { agentStore.set("iqp.agent.msgs", JSON.stringify(msgs.slice(-30).map(m => Object.assign({}, m, { photo: undefined })))); setTimeout(() => endRef.current && endRef.current.scrollIntoView({ block: "end" }), 50); }, [msgs]);
    useEffect(() => { agentStore.set("iqp.agent.conv", conv ? String(conv) : null); }, [conv]);
    const send = async (text, extraCtx) => {
        const t = (text != null ? text : input).trim();
        if ((!t && !photo) || busy) return;
        setMsgs(m => [...m, { role: "user", content: t || "(photo)", photo: photo && photo.preview }]);
        setInput(""); setBusy(true);
        const img = photo; setPhoto(null);
        const d = await agentPost({ action: "chat", text: t, conversation_id: conv, context: Object.assign({}, ctx || {}, extraCtx || {}), image: img ? { media_type: img.media_type, data: img.data } : undefined }).catch(() => null);
        setBusy(false);
        if (!d || !d.success) { setMsgs(m => [...m, { role: "assistant", content: (d && d.message) || "Network problem. Check your connection and try again.", error: true }]); return; }
        setConv(d.conversation_id);
        setStatus(s => Object.assign({}, s || {}, { left_today: d.left_today }));
        setMsgs(m => [...m, { role: "assistant", content: d.reply, sources: d.sources || [], actions: (d.actions || []).map(a => Object.assign({ state: "proposed" }, a)), client: d.client || [] }]);
    };
    useEffect(() => { if (starter && starter.text && sentStarter.current !== starter.key && status && status.enabled) { sentStarter.current = starter.key; send(starter.text, starter.context); } }, [starter && starter.key, status && status.enabled]);
    const decide = async (mi, ai, ok) => {
        const a = msgs[mi].actions[ai];
        const upd = (patch) => setMsgs(m => m.map((x, i) => i !== mi ? x : Object.assign({}, x, { actions: x.actions.map((y, j) => j !== ai ? y : Object.assign({}, y, patch)) })));
        upd({ state: "working" });
        const d = await agentPost({ action: ok ? "confirm" : "cancel", id: a.id }).catch(() => null);
        if (d && d.success) { upd({ state: d.status, result: d.message, link: d.link }); if (ok && /cart/.test(d.link || "")) { try { window.dispatchEvent(new Event("iqp-cart-changed")); } catch (_) {} } }
        else upd({ state: "failed", result: (d && d.message) || "That did not work. Try again." });
    };
    const listen = () => {
        if (!SR) return;
        if (listening && recRef.current) { recRef.current.stop(); return; }
        const r = new SR(); r.lang = lang; r.interimResults = false; r.maxAlternatives = 1;
        r.onresult = (e) => { const t = e.results[0][0].transcript; setInput(v => (v ? v + " " : "") + t); };
        r.onerror = (e) => { window.__iqpToast && window.__iqpToast(e.error === "language-not-supported" ? "Your browser cannot listen in that language. Type instead." : "Could not hear you. Type instead.", "warn"); };
        r.onend = () => setListening(false);
        recRef.current = r; setListening(true); try { r.start(); } catch (_) { setListening(false); }
    };
    const pickPhoto = async (e) => { const f = e.target.files && e.target.files[0]; e.target.value = ""; if (!f) return; try { setPhoto(await agentFileToB64(f)); } catch (err) { window.__iqpToast && window.__iqpToast(err.message, "warn"); } };
    const walkHref = (c) => "/world/#" + encodeURIComponent(c.city || "") + (c.stall_id ? "/s" + c.stall_id : "");
    if (status && !status.enabled) return React.createElement("div", { style: { padding: 20, color: "var(--muted)" } }, status.signed_in || !status.hasOwnProperty("signed_in") ? "The assistant is not switched on yet." : "Sign in to ask the assistant.",
        !user && React.createElement("div", { style: { marginTop: 12 } }, React.createElement("button", { className: "btn btn-p btn-sm", onClick: () => setNav && setNav("login") }, "Sign in")));
    const bubble = (m, i) => React.createElement("div", { key: i, style: { display: "flex", flexDirection: "column", alignItems: m.role === "user" ? "flex-end" : "flex-start", gap: 6 } },
        React.createElement("div", { className: "agent-msg " + m.role, style: { maxWidth: "88%", padding: "10px 13px", borderRadius: 14, background: m.role === "user" ? "var(--green)" : (m.error ? "#fff3ef" : "var(--field)"), color: m.role === "user" ? "#fff" : "var(--ink)", border: m.role === "user" ? 0 : "1px solid var(--line)", fontSize: 15, lineHeight: 1.55, overflowWrap: "anywhere" } },
            m.photo && React.createElement("img", { src: m.photo, alt: "Your photo", style: { maxWidth: 160, borderRadius: 8, display: "block", marginBottom: 6 } }),
            m.role === "assistant" ? renderMD(m.content) : m.content),
        (m.sources || []).length > 0 && React.createElement("div", { style: { fontSize: 13, color: "var(--muted)", maxWidth: "88%" } }, "Sources: ", m.sources.map((s, k) => React.createElement(React.Fragment, { key: k }, k > 0 && " · ", React.createElement("a", { href: s[1], target: "_blank", rel: "nofollow noopener" }, s[0] || s[1])))),
        (m.actions || []).map((a, j) => React.createElement("div", { key: "a" + j, className: "card agent-card", style: { padding: 12, maxWidth: "88%", border: "2px solid var(--green)" } },
            React.createElement("div", { style: { fontWeight: 800, marginBottom: 4 } }, a.title),
            React.createElement("div", { style: { fontSize: 14, marginBottom: 8 } }, a.summary),
            a.state === "proposed" || a.state === "working" ? React.createElement("div", { style: { display: "flex", gap: 8 } },
                React.createElement("button", { className: "btn btn-p btn-sm", disabled: a.state === "working", onClick: () => decide(i, j, true) }, a.state === "working" ? "Working…" : "Confirm"),
                React.createElement("button", { className: "btn btn-sm", disabled: a.state === "working", onClick: () => decide(i, j, false) }, "Cancel"))
                : React.createElement("div", { role: "status", style: { fontSize: 14, fontWeight: 700, color: a.state === "done" ? "var(--green-dark)" : "var(--pepper)" } }, a.result || a.state,
                    a.link && a.state === "done" ? React.createElement("a", { href: a.link, style: { marginLeft: 8 } }, "Open →") : null))),
        (m.client || []).filter(c => c.kind === "walk_to").map((c, j) => React.createElement("a", { key: "w" + j, className: "btn btn-sm", href: walkHref(c) }, "🚶 Walk to " + (c.label || "it") + " in Farm World")));
    const empty = React.createElement("div", { style: { color: "var(--muted)", fontSize: 15 } },
        React.createElement("p", { style: { marginBottom: 10 } }, "Ask in English, Pidgin, Yorùbá, Hausa or Igbo. I look up IQP's live products, checked prices, harvest seasons, weather, export rules and your orders, and I can search the web. I never pay or move money; anything I do for you needs your Confirm."),
        React.createElement("div", { style: { display: "flex", flexWrap: "wrap", gap: 8 } }, ["Who sells garri cheapest?", "When is yam harvested?", "Papers to export ginger to Ghana?", "Where is my order?", "Will it rain in Ibadan this week?"].map(q =>
            React.createElement("button", { key: q, className: "chip", onClick: () => send(q), style: { padding: "6px 12px", border: "1px solid var(--line)", borderRadius: 999, background: "#fff", cursor: "pointer", fontFamily: "inherit", fontSize: 14 } }, q))));
    return React.createElement("div", { style: { display: "flex", flexDirection: "column", height: height || "100%", minHeight: 0 } },
        React.createElement("div", { "aria-live": "polite", style: { flex: 1, overflowY: "auto", padding: 14, display: "flex", flexDirection: "column", gap: 12 } },
            msgs.length === 0 ? empty : msgs.map(bubble),
            busy && React.createElement("div", { style: { color: "var(--muted)", fontSize: 14 } }, "Thinking… (looking things up can take a few seconds)"),
            React.createElement("div", { ref: endRef })),
        photo && React.createElement("div", { style: { padding: "6px 14px", display: "flex", alignItems: "center", gap: 8, borderTop: "1px solid var(--line)" } }, React.createElement("img", { src: photo.preview, alt: "Photo to send", style: { height: 44, borderRadius: 6 } }), React.createElement("span", { style: { fontSize: 14 } }, "Photo added"), React.createElement("button", { className: "btn btn-sm", onClick: () => setPhoto(null) }, "Remove")),
        React.createElement("div", { style: { padding: 10, borderTop: "1px solid var(--line)", display: "flex", gap: 6, alignItems: "center" } },
            React.createElement("input", { ref: fileRef, type: "file", accept: "image/*", capture: "environment", hidden: true, onChange: pickPhoto }),
            React.createElement("button", { className: "btn btn-sm", title: "Add a crop or pest photo", "aria-label": "Add a photo", onClick: () => fileRef.current && fileRef.current.click() }, "📷"),
            SR && React.createElement("select", { "aria-label": "Voice language", value: lang, onChange: e => setLang(e.target.value), className: "fi", style: { width: 92, padding: "6px 4px", fontSize: 13 } }, AGENT_VOICE_LANGS.map(([v, l]) => React.createElement("option", { key: v, value: v }, l))),
            SR && React.createElement("button", { className: "btn btn-sm", "aria-pressed": listening, "aria-label": listening ? "Stop listening" : "Speak", title: "Speak", onClick: listen, style: listening ? { background: "var(--pepper)", color: "#fff" } : null }, "🎤"),
            React.createElement("input", { className: "fi", "aria-label": "Ask the assistant", placeholder: "Ask anything about farming or IQP…", value: input, maxLength: 2000, onChange: e => setInput(e.target.value), onKeyDown: e => { if (e.key === "Enter" && !e.shiftKey) { e.preventDefault(); send(); } }, style: { flex: 1, minWidth: 0 } }),
            React.createElement("button", { className: "btn btn-p btn-sm", onClick: () => send(), disabled: busy || (!input.trim() && !photo) }, "Send")),
        React.createElement("div", { style: { padding: "0 12px 8px", fontSize: 12, color: "var(--muted)", display: "flex", justifyContent: "space-between", gap: 8 } },
            React.createElement("span", null, "AI answers can be wrong; check before you act."),
            status && status.left_today != null && React.createElement("span", null, status.left_today + " questions left today"),
            msgs.length > 0 && React.createElement("button", { onClick: () => { setMsgs([]); setConv(null); }, style: { background: "none", border: 0, color: "var(--green-dark)", cursor: "pointer", fontSize: 12, textDecoration: "underline" } }, "New chat")));
};
// Slide-in panel used on every page; opened from the help button or by agentAsk() (e.g. "Is this a fair price?").
const AgentPanel = ({ user, setNav, nav }) => {
    const [open, setOpen] = useState(false);
    const [starter, setStarter] = useState(null);
    useEffect(() => {
        const h = (e) => { setOpen(true); if (e.detail && e.detail.text) setStarter({ key: Date.now(), text: e.detail.text, context: e.detail.context }); };
        const o = () => setOpen(true);
        window.addEventListener("iqp-agent", h); window.addEventListener("iqp-agent-open", o);
        return () => { window.removeEventListener("iqp-agent", h); window.removeEventListener("iqp-agent-open", o); };
    }, []);
    useEffect(() => { if (!open) return; const k = (e) => { if (e.key === "Escape") setOpen(false); }; addEventListener("keydown", k); return () => removeEventListener("keydown", k); }, [open]);
    // Checkup F-08: focus moves into the panel when it opens and back to where it was when it closes.
    const panelRef = useRef(null), opener = useRef(null);
    const isPhone = typeof window !== "undefined" && window.matchMedia && window.matchMedia("(max-width: 768px)").matches;
    useEffect(() => {
        if (open) {
            opener.current = document.activeElement || document.body;
            const t = setTimeout(() => { const i = panelRef.current && panelRef.current.querySelector("input[aria-label='Ask the assistant'], button"); if (i) i.focus(); }, 0);
            return () => clearTimeout(t);
        }
        if (!opener.current) return;   // first render: the panel was never open, so focus stays where it is
        // The menu item that opened the panel is gone once its menu closes, so fall back to the Help button.
        const back = opener.current && opener.current !== document.body && document.contains(opener.current) ? opener.current : document.querySelector(".help-fab button[aria-label='Help']");
        if (back) { try { back.focus(); } catch (_) {} }
        opener.current = null;
    }, [open]);
    // On phones the panel covers the page, so Tab stays inside it.
    const trap = (e) => {
        if (!isPhone || e.key !== "Tab" || !panelRef.current) return;
        const f = [...panelRef.current.querySelectorAll("button, input, select, textarea, a[href]")].filter(x => !x.disabled && x.offsetParent);
        if (!f.length) return;
        if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
        else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
    };
    if (!open || nav === "ai") return null;
    return React.createElement("aside", { ref: panelRef, onKeyDown: trap, className: "agent-panel", role: "dialog", "aria-modal": isPhone ? "true" : undefined, "aria-label": "IQP assistant" },
        React.createElement("div", { style: { display: "flex", alignItems: "center", gap: 8, padding: "10px 14px", borderBottom: "1px solid var(--line)", background: "var(--field)" } },
            React.createElement("strong", { style: { flex: 1 } }, "🤖 IQP assistant"),
            React.createElement("button", { className: "btn btn-sm", onClick: () => { setOpen(false); setNav("ai"); } }, "Full page"),
            React.createElement("button", { className: "btn btn-sm", "aria-label": "Close the assistant", onClick: () => setOpen(false) }, "✕")),
        React.createElement(AgentChat, { user, setNav, ctx: { page: nav }, starter }));
};
