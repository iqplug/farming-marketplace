// ── v15.13 Sign in with Face ID / fingerprint (passkeys) and with Google, Facebook, Apple or TikTok ─────────────
const b64uToBuf = (s) => { const b = atob(s.replace(/-/g, "+").replace(/_/g, "/") + "===".slice((s.length + 3) % 4)); const u = new Uint8Array(b.length); for (let i = 0; i < b.length; i++) u[i] = b.charCodeAt(i); return u.buffer; };
const bufToB64u = (buf) => { const u = new Uint8Array(buf); let s = ""; for (let i = 0; i < u.length; i++) s += String.fromCharCode(u[i]); return btoa(s).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, ""); };
const passkeysSupported = () => typeof window !== "undefined" && !!window.PublicKeyCredential && !!(navigator.credentials && navigator.credentials.get);
const passkeyError = (e) => (e && (e.name === "NotAllowedError" || e.name === "AbortError")) ? "Cancelled. Try again when you are ready." : (e && e.name === "InvalidStateError") ? "This device already has a passkey for your account." : "Face ID or fingerprint sign-in did not work on this device. Use your password.";

const PasskeyLoginButton = ({ onDone }) => {
    const [busy, setBusy] = useState(false);
    const [err, setErr] = useState("");
    if (!passkeysSupported()) return null;
    const go = async () => {
        setBusy(true); setErr("");
        try {
            const { data } = await postJsonEndpoint("api/auth.php", { action: "passkey_login_options" });
            if (!data || !data.success) { setErr((data && data.message) || "Face ID sign-in is not available right now."); return; }
            const o = data.options;
            const cred = await navigator.credentials.get({ publicKey: { challenge: b64uToBuf(o.challenge), rpId: o.rpId, userVerification: o.userVerification, timeout: o.timeout, allowCredentials: [] } });
            const r = cred.response;
            const res = await postJsonEndpoint("api/auth.php", { action: "passkey_login", id: cred.id, clientDataJSON: bufToB64u(r.clientDataJSON), authenticatorData: bufToB64u(r.authenticatorData), signature: bufToB64u(r.signature), userHandle: r.userHandle ? bufToB64u(r.userHandle) : "" });
            if (res.data && res.data.success) { if (res.data.csrf_token) setCsrfToken(res.data.csrf_token); onDone(res.data); }
            else setErr((res.data && res.data.message) || "That did not work. Use your password.");
        } catch (e) { setErr(passkeyError(e)); }
        finally { setBusy(false); }
    };
    return React.createElement("div", null,
        React.createElement("button", { type: "button", className: "btn btn-g quick-btn passkey-btn", disabled: busy, onClick: go },
            React.createElement("span", { className: "qb-ic", "aria-hidden": "true" }, "◉"), busy ? "Waiting for your face or finger…" : "Use Face ID or fingerprint"),
        err ? React.createElement("p", { role: "alert", className: "quick-err" }, err) : null);
};

let socialCache = null;
const useSocialProviders = () => {
    const [list, setList] = useState(socialCache || []);
    useEffect(() => {
        if (socialCache) return;
        getJsonEndpoint("api/auth.php", { action: "social_providers" }).then(({ data }) => { socialCache = (data && data.providers) || []; setList(socialCache); }).catch(() => { });
    }, []);
    return list;
};
const SOCIAL_MARK = { google: "G", facebook: "f", apple: "", tiktok: "♪" };

/** Under the sign-in and create-account forms: Face ID / fingerprint, then any provider that is switched on. */
const QuickSignIn = ({ onDone, next }) => {
    const providers = useSocialProviders();
    const hasPasskey = passkeysSupported();
    if (!hasPasskey && !providers.length) return null;
    return React.createElement("div", { className: "quick-signin" },
        React.createElement("div", { className: "or-line" }, React.createElement("span", null, providers.length > 1 ? "or continue with" : "or")),
        hasPasskey && onDone ? React.createElement(PasskeyLoginButton, { onDone }) : null,
        providers.length ? React.createElement("div", { className: "social-grid", style: { "--cols": Math.min(providers.length, 2) } },
            providers.map((p) => React.createElement("a", { key: p.id, className: "btn btn-g quick-btn social-" + p.id, "aria-label": "Continue with " + p.label, href: "/api/social.php?provider=" + p.id + "&start=1&next=" + encodeURIComponent(next || "/dashboard") },
                React.createElement("span", { className: "qb-ic", "aria-hidden": "true" }, SOCIAL_MARK[p.id] || "•"), providers.length > 1 ? p.label : "Continue with " + p.label))) : null,
        providers.length ? React.createElement("p", { className: "quick-note" }, "Continuing with one of these accepts the ",
            React.createElement("a", { href: "/terms" }, "Terms"), " and ", React.createElement("a", { href: "/privacy" }, "Privacy Policy"), ".") : null);
};

/** Account settings: add or remove passkeys, connect or remove Google, Facebook, Apple or TikTok. */
const SignInOptions = () => {
    const [keys, setKeys] = useState(null);
    const [msg, setMsg] = useState("");
    const [busy, setBusy] = useState(false);
    const [linked, setLinked] = useState([]);
    const providers = useSocialProviders();
    useEffect(() => {
        getJsonEndpoint("api/auth.php", { action: "passkey_list" }).then(({ data }) => { if (data && data.success) setKeys(data.passkeys); }).catch(() => setKeys([]));
        getJsonEndpoint("api/auth.php", { action: "social_connected" }).then(({ data }) => { if (data && data.success) setLinked(data.connected || []); }).catch(() => { });
    }, []);
    const add = async () => {
        setBusy(true); setMsg("");
        try {
            const { data } = await postJsonEndpoint("api/auth.php", { action: "passkey_register_options" });
            if (!data || !data.success) { setMsg((data && data.message) || "Not available right now."); return; }
            const o = data.options;
            const cred = await navigator.credentials.create({ publicKey: Object.assign({}, o, {
                challenge: b64uToBuf(o.challenge), user: Object.assign({}, o.user, { id: b64uToBuf(o.user.id) }),
                excludeCredentials: (o.excludeCredentials || []).map((c) => ({ type: c.type, id: b64uToBuf(c.id) })) }) });
            const res = await postJsonEndpoint("api/auth.php", { action: "passkey_register", id: cred.id, clientDataJSON: bufToB64u(cred.response.clientDataJSON), attestationObject: bufToB64u(cred.response.attestationObject) });
            setMsg((res.data && res.data.message) || "");
            if (res.data && res.data.success) setKeys(res.data.passkeys);
        } catch (e) { setMsg(passkeyError(e)); }
        finally { setBusy(false); }
    };
    const remove = async (id) => {
        const { data } = await postJsonEndpoint("api/auth.php", { action: "passkey_remove", id });
        if (data && data.success) { setKeys(data.passkeys); setMsg(data.message); } else setMsg((data && data.message) || "Could not remove it.");
    };
    const unlink = async (p) => {
        const { data } = await postJsonEndpoint("api/social.php", { action: "disconnect", provider: p });
        if (data && data.success) setLinked(data.connected || []);
    };
    const when = (s) => s ? new Date(String(s).replace(" ", "T")).toLocaleDateString() : "never";
    return React.createElement("div", { "data-account": "quick-signin", style: { marginTop: 18 } },
        React.createElement("h3", { style: { fontSize: 17, marginBottom: 6 } }, "◉ Face ID and fingerprint"),
        React.createElement("p", { style: { color: "var(--muted)", fontSize: 14, marginBottom: 10 } }, "Sign in with your face, finger or phone screen lock instead of a password. The fingerprint or face never leaves your phone; IQP keeps only a key that can check it."),
        keys === null ? React.createElement(Skeleton, { lines: 1 }) : React.createElement("ul", { className: "pk-list" },
            keys.map((k) => React.createElement("li", { key: k.id }, React.createElement("span", null, React.createElement("b", null, k.name), React.createElement("small", null, "Added " + when(k.created_at) + " · last used " + when(k.last_used_at))),
                React.createElement("button", { type: "button", className: "btn btn-g btn-sm", onClick: () => remove(k.id) }, "Remove")))),
        passkeysSupported() ? React.createElement("button", { type: "button", className: "btn btn-p", disabled: busy, onClick: add }, busy ? "Waiting for your face or finger…" : "Add Face ID or fingerprint on this device")
            : React.createElement("p", { style: { fontSize: 14 } }, "This browser cannot keep passkeys. Try the latest Chrome, Safari or Edge."),
        msg ? React.createElement("p", { role: "status", style: { fontSize: 14, marginTop: 8 } }, msg) : null,
        providers.length ? React.createElement("div", { style: { marginTop: 16 } },
            React.createElement("h3", { style: { fontSize: 17, marginBottom: 6 } }, "Connected accounts"),
            providers.map((p) => React.createElement("div", { key: p.id, className: "pk-row" }, React.createElement("span", null, p.label + (linked.includes(p.id) ? ": connected" : "")),
                linked.includes(p.id) ? React.createElement("button", { type: "button", className: "btn btn-g btn-sm", onClick: () => unlink(p.id) }, "Remove")
                    : React.createElement("a", { className: "btn btn-g btn-sm", href: "/api/social.php?provider=" + p.id + "&start=1&connect=1" }, "Connect " + p.label)))) : null);
};
