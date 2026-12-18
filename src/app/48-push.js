// ── v15.1 push notifications on the main site ────────────────────────────
// PushToggle turns phone/computer notifications on or off for this device (api/push.php, sw.js "push" handler).
const pushKeyBytes = (b64) => { const s = atob((b64 + "===".slice((b64.length + 3) % 4)).replace(/-/g, "+").replace(/_/g, "/")); return Uint8Array.from(s, (c) => c.charCodeAt(0)); };
const pushSupport = () => {
    if (!("serviceWorker" in navigator) || !("PushManager" in window) || !("Notification" in window)) {
        const ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
        return ios ? "ios-install" : "none";
    }
    return Notification.permission === "denied" ? "denied" : "ok";
};

const PushToggle = ({ app = "site" }) => {
    const [state, setState] = useState("checking");
    const [msg, setMsg] = useState(""); const [busy, setBusy] = useState(false);
    const check = async () => {
        const sup = pushSupport();
        if (sup !== "ok") { setState(sup); return; }
        try { const reg = await navigator.serviceWorker.ready; setState((await reg.pushManager.getSubscription()) ? "on" : "off"); } catch (_) { setState("off"); }
    };
    React.useEffect(() => { check(); }, []);
    const turnOn = async () => {
        setBusy(true); setMsg("");
        try {
            const perm = await Notification.requestPermission();
            if (perm !== "granted") { setState(perm === "denied" ? "denied" : "off"); return; }
            const { data } = await getJsonEndpoint("api/push.php", { action: "key" });
            if (!data || !data.success) throw new Error((data && data.message) || "Could not turn notifications on.");
            const reg = await navigator.serviceWorker.ready;
            const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: pushKeyBytes(data.key) });
            const r = await postJsonEndpoint("api/push.php", { action: "subscribe", app, subscription: JSON.stringify(sub) });
            if (!r.data || !r.data.success) throw new Error((r.data && r.data.message) || "Could not turn notifications on.");
            setState("on"); setMsg(r.data.message);
        } catch (e) { setMsg(e.message || "Could not turn notifications on."); } finally { setBusy(false); }
    };
    const turnOff = async () => {
        setBusy(true); setMsg("");
        try {
            const reg = await navigator.serviceWorker.ready; const sub = await reg.pushManager.getSubscription();
            if (sub) { await postJsonEndpoint("api/push.php", { action: "unsubscribe", endpoint: sub.endpoint }); await sub.unsubscribe(); }
            setState("off"); setMsg("Notifications are off for this device.");
        } catch (e) { setMsg("Could not turn notifications off."); } finally { setBusy(false); }
    };
    const test = async () => { const r = await postJsonEndpoint("api/push.php", { action: "test", app }).catch(() => null); setMsg(r && r.data ? r.data.message : "Not sent."); };
    const text = {
        checking: "", on: "Notifications are on for this device: orders, deliveries and payments arrive even when IQP is closed.",
        off: "Get order, delivery and payment updates on this phone or computer, even when IQP is closed.",
        denied: "Notifications are blocked for iqpbox.com in this browser. Allow them in the browser's site settings, then come back.",
        "ios-install": "On iPhone and iPad: tap Share → Add to Home Screen, open IQP from the Home Screen, then turn notifications on here.",
        none: "This browser cannot show notifications from websites.",
    }[state];
    return React.createElement("div", { className: "card", "data-push": state, style: { padding: 16, marginBottom: 16, display: "flex", gap: 12, alignItems: "center", flexWrap: "wrap" } },
        React.createElement("span", { "aria-hidden": "true", style: { fontSize: 26 } }, "📲"),
        React.createElement("div", { style: { flex: "1 1 260px" } },
            React.createElement("b", null, "Phone notifications"), React.createElement("div", { style: { fontSize: 15, color: "var(--muted)" } }, text),
            msg && React.createElement("div", { role: "status", style: { fontSize: 15, fontWeight: 600, marginTop: 4 } }, msg)),
        state === "off" && React.createElement("button", { className: "btn btn-p btn-sm", disabled: busy, onClick: turnOn }, busy ? "Turning on…" : "Turn on"),
        state === "on" && React.createElement("div", { style: { display: "flex", gap: 8 } },
            React.createElement("button", { className: "btn btn-o btn-sm", onClick: test }, "Send a test"),
            React.createElement("button", { className: "btn btn-g btn-sm", disabled: busy, onClick: turnOff }, "Turn off")));
};
