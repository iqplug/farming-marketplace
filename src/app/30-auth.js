// ── AUTH PAGES ─────────────────────────────────────────────
const ForgotPage = ({ setNav }) => {
    const [email, setEmail] = useState("");
    const [loading, setLoading] = useState(false);
    const [msg, setMsg] = useState("");
    const submit = async (e) => {
        e.preventDefault();
        setLoading(true);
        setMsg("");
        try {
            const { data } = await postJsonEndpoint("api/auth.php", { action: "forgot_password", email });
            setMsg((data && data.message) || "If an account exists, a reset link has been sent.");
        } catch (_) {
            setMsg("Unable to send request right now. Please try again.");
        } finally {
            setLoading(false);
        }
    };
    return React.createElement(AuthShell, { variant: "help", title: "Reset your password", sub: "We email you a link to choose a new one.", width: 420 }, React.createElement(React.Fragment, null, msg && React.createElement("div", { style: { background: msg.toLowerCase().includes("sent") || msg.toLowerCase().includes("success") ? "var(--field)" : "var(--pepper-tint)", border: "1px solid " + (msg.toLowerCase().includes("sent") || msg.toLowerCase().includes("success") ? "var(--green)" : "var(--pepper)"), color: "var(--ink)", padding: "12px 16px", borderRadius: 10, marginBottom: 16, fontSize: 15 } }, msg), React.createElement("form", { onSubmit: submit }, React.createElement("label", { className: "fl" }, "Email Address"), React.createElement("input", { "aria-label": "Email Address", className: "fi", type: "email", placeholder: "you@example.com", value: email, onChange: e => setEmail(e.target.value), required: true, style: { marginBottom: 16 } }), React.createElement("button", { className: "btn btn-p", type: "submit", disabled: loading, style: { width: "100%", padding: "14px 0", fontSize: 15 } }, loading ? "Sending…" : "Send Reset Link →")), React.createElement("p", { style: { textAlign: "center", color: "var(--muted)", fontSize: 15, marginTop: 14 } }, React.createElement("button", { onClick: () => setNav("login"), style: { background: "none", border: "none", color: "var(--green)", fontWeight: 700, cursor: "pointer", fontFamily: "inherit" } }, "Back to sign in"))));
};
const ResetPage = ({ setNav }) => {
    const [token, setToken] = useState(() => {
        if (typeof window !== "undefined") {
            const params = new URLSearchParams(window.location.search);
            return params.get("reset_token") || params.get("token") || "";
        }
        return "";
    });
    const [password, setPassword] = useState("");
    const [password2, setPassword2] = useState("");
    const [loading, setLoading] = useState(false);
    const [msg, setMsg] = useState("");
    const submit = async (e) => {
        e.preventDefault();
        if (password.length < 8 || password !== password2) {
            setMsg("Passwords must match and be at least 8 characters.");
            return;
        }
        setLoading(true);
        setMsg("");
        try {
            const { data } = await postJsonEndpoint("api/auth.php", { action: "reset_password", token, password, password2 });
            setMsg((data && data.message) || "Your password has been reset.");
            if (data && data.success) {
                setTimeout(() => setNav("login"), 1200);
            }
        } catch (_) {
            setMsg("Unable to reset password right now. Please try again.");
        } finally {
            setLoading(false);
        }
    };
    return React.createElement(AuthShell, { variant: "help", title: "Choose a new password", sub: "At least 8 characters.", width: 420 }, React.createElement(React.Fragment, null, msg && React.createElement("div", { style: { background: msg.toLowerCase().includes("success") || msg.toLowerCase().includes("reset") ? "var(--field)" : "var(--pepper-tint)", border: "1px solid " + (msg.toLowerCase().includes("success") || msg.toLowerCase().includes("reset") ? "var(--green)" : "var(--pepper)"), color: "var(--ink)", padding: "12px 16px", borderRadius: 10, marginBottom: 16, fontSize: 15 } }, msg), React.createElement("form", { onSubmit: submit }, React.createElement("label", { className: "fl" }, "Reset Token"), React.createElement("input", { "aria-label": "Reset Token", className: "fi", placeholder: "Paste your reset token", value: token, onChange: e => setToken(e.target.value), required: true, style: { marginBottom: 14 } }), React.createElement("label", { className: "fl" }, "New Password"), React.createElement("input", { "aria-label": "New Password", className: "fi", type: "password", autoComplete: "new-password", placeholder: "••••••••", value: password, onChange: e => setPassword(e.target.value), required: true, style: { marginBottom: 6 } }), React.createElement(PwMeter, { value: password, onSuggest: (x) => { setPassword(x); setPassword2(x); } }), React.createElement("label", { className: "fl" }, "Confirm Password"), React.createElement("input", { "aria-label": "Confirm Password", className: "fi", type: "password", placeholder: "••••••••", value: password2, onChange: e => setPassword2(e.target.value), required: true, style: { marginBottom: 16 } }), React.createElement("button", { className: "btn btn-p", type: "submit", disabled: loading, style: { width: "100%", padding: "14px 0", fontSize: 15 } }, loading ? "Updating…" : "Update Password →")), React.createElement("p", { style: { textAlign: "center", color: "var(--muted)", fontSize: 15, marginTop: 14 } }, React.createElement("button", { onClick: () => setNav("login"), style: { background: "none", border: "none", color: "var(--green)", fontWeight: 700, cursor: "pointer", fontFamily: "inherit" } }, "Back to sign in"))));
};
// v15.24: live password strength, shown under every "choose a password" box. The server makes the real decision
// (PasswordPolicy::validate, which refuses the same common passwords); this only helps people pick a good one.
const PW_COMMON = new Set(["password", "passw0rd", "p@ssword", "qwerty", "qwertyuiop", "asdfgh", "asdfghjkl", "zxcvbnm", "letmein", "iloveyou",
    "welcome", "admin", "administrator", "monkey", "dragon", "football", "baseball", "soccer", "sunshine", "princess",
    "abc", "abcd", "abcdef", "abcdefg", "login", "master", "hello", "freedom", "whatever", "trustno", "superman",
    "starwars", "secret", "shadow", "michael", "jesus", "jesuschrist", "god", "godisgood", "blessed", "blessing",
    "faith", "grace", "love", "lovely", "loveyou", "naija", "nigeria", "lagos", "abuja", "ibadan", "iqp", "iqpfarms",
    "iqpbox", "farm", "farmer", "farming", "money", "chelsea", "arsenal", "liverpool", "manutd", "barcelona",
    "mother", "father", "family", "computer", "internet", "samsung", "iphone", "google", "charlie", "jordan",
    "killer", "pokemon", "batman", "test", "tester", "testing", "changeme", "default", "user", "guest", "qazwsx",
    "1q2w3e", "1q2w3e4r", "q1w2e3r4", "aa", "aaa", "aaaa", "aaaaaa", "abc123"]);
const PW_LEVELS = ["Too weak", "Weak", "Fair", "Good", "Strong"];
const pwStrength = (pw) => {
    const p = String(pw || ""), low = p.toLowerCase();
    const rules = { length: p.length >= 8, letter: /[A-Za-z]/.test(p), number: /\d/.test(p), extra: p.length >= 12 || /[^A-Za-z0-9]/.test(p) };
    const base = low.replace(/^[^a-z]+|[^a-z]+$/g, "");
    const common = !!p && (/^(.)\1+$/.test(low) || /^(0?123456|9?876543|01234567)/.test(low) || (base !== "" && PW_COMMON.has(base)));
    const kinds = [/[a-z]/, /[A-Z]/, /\d/, /[^A-Za-z0-9]/].filter((r) => r.test(p)).length;
    let score = !p ? 0 : Math.min(1, Math.min(p.length, 16) / 16 * 0.6 + Math.max(0, kinds - 1) * 0.13);
    if (common) score = Math.min(score, 0.12);
    const ok = rules.length && rules.letter && rules.number && !common;  // what the server accepts
    const level = !p ? 0 : common || !ok ? (score < 0.3 ? 0 : 1) : score < 0.6 ? 2 : score < 0.85 || !rules.extra ? 3 : 4;
    return { score: Math.max(p ? 0.06 : 0, ok ? Math.max(score, 0.5) : score), level, label: PW_LEVELS[level], rules, common, ok };
};
const pwSuggest = () => {   // three words and a number, from the browser's secure random source
    const words = ["mango", "yam", "cassava", "pepper", "okra", "maize", "cocoa", "palm", "river", "harvest", "garden", "market", "sunrise", "basket", "tomato", "plantain", "ginger", "sorghum", "millet", "onion"];
    const r = new Uint32Array(5); crypto.getRandomValues(r);
    const w = (i) => { const x = words[r[i] % words.length]; return x[0].toUpperCase() + x.slice(1); };
    return `${w(0)}-${w(1)}-${w(2)}-${10 + (r[3] % 90)}`;
};
const PwMeter = ({ value, onSuggest }) => {
    const st = pwStrength(value);
    const tone = ["var(--pepper)", "var(--pepper)", "#D9A93F", "var(--green)", "var(--green)"][st.level];
    const rule = (ok, txt) => React.createElement("li", { className: ok ? "ok" : "" }, React.createElement("span", { "aria-hidden": true }, ok ? "✓" : "•"), " ", txt);
    return React.createElement("div", { className: "pwm", "aria-live": "polite" },
        React.createElement("div", { className: "pwm-bar", role: "meter", "aria-label": "Password strength", "aria-valuemin": 0, "aria-valuemax": 4, "aria-valuenow": st.level, "aria-valuetext": st.label },
            React.createElement("i", { style: { width: Math.round(st.score * 100) + "%", background: tone } })),
        React.createElement("div", { className: "pwm-row" },
            React.createElement("b", { style: { color: value ? tone : "var(--ink-3)" } }, value ? st.label : "Strength"),
            onSuggest && React.createElement("button", { type: "button", className: "pwm-sug", onClick: () => onSuggest(pwSuggest()) }, "Suggest one")),
        st.common && React.createElement("div", { className: "pwm-warn" }, "That one is on the list of most-guessed passwords. Try a few words together."),
        React.createElement("ul", { className: "pwm-rules" }, rule(st.rules.length, "8+ characters"), rule(st.rules.letter, "a letter"), rule(st.rules.number, "a number"), rule(st.rules.extra, "12+ characters or a symbol, for Strong")));
};
const LoginPage = ({ setNav, setUser }) => {
    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");
    const [loading, setLoading] = useState(false);
    const [err, setErr] = useState(() => { try { return new URLSearchParams(window.location.search).get("social_error") || ""; } catch (_) { return ""; } });
    const [codeTo, setCodeTo] = useState("");
    const [codeHow, setCodeHow] = useState("email");
    const signedIn = (data) => {
        setUser(data.user || { name: email.split("@")[0], avatar: "👤", role: "buyer" });
        setNav(GuestCart.count() ? "cart" : "dashboard");
    };
    const submit = async (e) => {
        e.preventDefault();
        setLoading(true);
        setErr("");
        try {
            const { data } = await postJsonEndpoint("api/auth.php", { action: "login", email, password });
            if (data && data.success && data.need_code) {
                if (data.csrf_token) setCsrfToken(data.csrf_token);
                setPassword(""); setCodeHow(data.method || "email"); setCodeTo(data.sent_to || "your email");
            }
            else if (data && data.success) {
                if (data.csrf_token) setCsrfToken(data.csrf_token);
                setUser(data.user || { name: email.split("@")[0], avatar: "👤", role: "buyer" });
                setNav(GuestCart.count() ? "cart" : "dashboard");
            }
            else
                setErr((data && data.message) || "Invalid credentials. Please try again.");
        }
        catch (_b) {
            setErr("Network error. Please try again.");
        }
        finally {
            setLoading(false);
        }
    };
    return React.createElement(AuthShell, { setNav, variant: "signin", title: "Sign in to IQP Farms", sub: "Your orders, messages and shop are where you left them.", width: 420 }, React.createElement(React.Fragment, null, codeTo ? React.createElement(LoginCode, { sentTo: codeTo, method: codeHow, onDone: signedIn, onBack: () => setCodeTo("") }) : React.createElement(React.Fragment, null, err && React.createElement("div", { className: "alert-error", role: "alert" }, err), React.createElement("form", { onSubmit: submit }, React.createElement("label", { className: "fl" }, "Email Address"), React.createElement("input", { "aria-label": "Email Address", className: "fi", type: "email", placeholder: "you@example.com", value: email, onChange: e => setEmail(e.target.value), required: true, style: { marginBottom: 14 } }), React.createElement("label", { className: "fl" }, "Password"), React.createElement("input", { "aria-label": "Password", className: "fi", type: "password", placeholder: "••••••••", value: password, onChange: e => setPassword(e.target.value), required: true, style: { marginBottom: 18 } }), React.createElement("button", { className: "btn btn-p", type: "submit", disabled: loading, style: { width: "100%", padding: "14px 0", fontSize: 15 } }, loading ? "Signing in…" : "Sign In →"), React.createElement("p", { style: { textAlign: "center", color: "var(--muted)", fontSize: 15, marginTop: 12 } }, React.createElement("button", { onClick: () => setNav("forgot"), style: { background: "none", border: "none", color: "var(--green)", fontWeight: 700, cursor: "pointer", fontFamily: "inherit" } }, "Forgot your password?")), React.createElement(QuickSignIn, { onDone: signedIn, next: GuestCart.count() ? "/cart" : "/dashboard" }), React.createElement("p", { style: { textAlign: "center", color: "var(--muted)", fontSize: 15, marginTop: 14 } }, "No account? ", React.createElement("button", { onClick: () => setNav("register"), style: { background: "none", border: "none", color: "var(--green)", fontWeight: 700, cursor: "pointer", fontFamily: "inherit" } }, "Register here"))))));
};
const RegisterPage = ({ setNav, setUser }) => {
    const [form, setForm] = useState({ name: "", email: "", password: "", password2: "", role: "buyer", country: "", phone: "" });
    const [loading, setLoading] = useState(false);
    const [err, setErr] = useState("");
    const [verify, setVerify] = useState(null);      // phone state after sign-up, while the code is entered
    const [accepted, setAccepted] = useState(false); // v14.7: Terms and Privacy Policy read to the end and accepted
    const [legalOpen, setLegalOpen] = useState(false);
    const done = () => setNav(GuestCart.count() ? "cart" : "dashboard");
    const update = k => e => setForm(f => (Object.assign(Object.assign({}, f), { [k]: e.target.value })));
    const submit = async (e) => {
        e.preventDefault();
        if (form.password !== form.password2) {
            setErr("Passwords do not match.");
            return;
        }
        if (pwStrength(form.password).common) {
            setErr("That password is too common and easy to guess. Try a few words together, or use \"Suggest one\".");
            return;
        }
        if (form.password.length < 8) {
            setErr("Password must be at least 8 characters.");
            return;
        }
        if (!accepted) {
            setErr("Please read and accept the Terms & Conditions and the Privacy Policy to create your account.");
            setLegalOpen(true);
            return;
        }
        
        setLoading(true);
        setErr("");
        try {
            const { data } = await postJsonEndpoint("api/auth.php", Object.assign(Object.assign({}, form), { action: "register", accept_terms: accepted ? LEGAL_VERSION : "" }));
            if (data && data.success) {
                if (data.csrf_token) setCsrfToken(data.csrf_token);
                setUser(data.user || { name: form.name, avatar: "👨‍🌾", role: form.role });
                if (data.phone && data.phone.sms_ready && !data.phone.verified) setVerify(data.phone); else done();
            }
            else
                setErr((data && data.message) || "Registration failed.");
        }
        catch (_b) {
            setErr("Network error. Please try again.");
        }
        finally {
            setLoading(false);
        }
    };
    return React.createElement(AuthShell, { setNav: verify ? null : setNav, variant: "signup", title: verify ? "Confirm your number" : "Create an account", sub: verify ? "We sent a code to your phone." : "Buy fresh from Nigerian farms, or sell your own harvest.", width: 460 }, React.createElement(React.Fragment, null, verify ? React.createElement(VerifyPhone, { phone: verify, onDone: done, onLater: done }) : React.createElement(React.Fragment, null, err && React.createElement("div", { className: "alert-error", role: "alert" }, err), React.createElement("form", { onSubmit: submit }, React.createElement("label", { className: "fl" }, "Full Name"), React.createElement("input", { "aria-label": "Full Name", className: "fi", placeholder: "Your full name", value: form.name, onChange: update("name"), required: true, style: { marginBottom: 14 } }), React.createElement("label", { className: "fl" }, "Email Address"), React.createElement("input", { "aria-label": "Email Address", className: "fi", type: "email", placeholder: "you@example.com", value: form.email, onChange: update("email"), required: true, style: { marginBottom: 14 } }), React.createElement(PhoneField, { optional: true, country: form.country, phone: form.phone, onCountry: v => setForm(f => Object.assign({}, f, { country: v })), onPhone: v => setForm(f => Object.assign({}, f, { phone: v })) }), React.createElement("label", { className: "fl" }, "Password (min 8 characters)"), React.createElement("input", { "aria-label": "Password (min 8 characters)", className: "fi", type: "password", autoComplete: "new-password", placeholder: "••••••••", value: form.password, onChange: update("password"), required: true, style: { marginBottom: 6 } }), React.createElement(PwMeter, { value: form.password, onSuggest: (x) => setForm((f) => ({ ...f, password: x, password2: x })) }), React.createElement("label", { className: "fl" }, "Confirm Password"), React.createElement("input", { "aria-label": "Confirm Password", className: "fi", type: "password", placeholder: "••••••••", value: form.password2, onChange: update("password2"), required: true, style: { marginBottom: 18 } }), React.createElement("label", { className: "fl" }, "I am a:"), React.createElement("div", { style: { display: "flex", gap: 8, marginBottom: 20 } }, [["buyer", "🛒 Buyer"], ["farmer", "👨‍🌾 Farmer"], ["wholesaler", "🏭 Wholesaler"]].map(([v, l]) => React.createElement("button", { key: v, type: "button", onClick: () => setForm(f => (Object.assign(Object.assign({}, f), { role: v }))), className: form.role === v ? "btn btn-p btn-sm" : "btn btn-g btn-sm", style: { flex: 1, fontSize: 14 } }, l))), React.createElement(LegalConsent, { accepted, setAccepted, open: legalOpen, setOpen: setLegalOpen }), React.createElement("button", { className: "btn btn-p", type: "submit", disabled: loading, style: { width: "100%", padding: "14px 0", fontSize: 15 } }, loading ? "Creating account…" : "Create Account →"), React.createElement("p", { style: { textAlign: "center", color: "var(--muted)", fontSize: 15, marginTop: 14 } }, "Already have an account? ", React.createElement("button", { onClick: () => setNav("login"), style: { background: "none", border: "none", color: "var(--green)", fontWeight: 700, cursor: "pointer", fontFamily: "inherit" } }, "Sign in"))))));
};
// ── DASHBOARD ──────────────────────────────────────────────

const ContactPage = ({ user }) => {
    const [form, setForm] = useState({ name: (user === null || user === void 0 ? void 0 : user.name) || "", email: "", subject: "", message: "" });
    const [sent, setSent] = useState(false);
    const [loading, setLoading] = useState(false);
    const update = k => e => setForm(f => (Object.assign(Object.assign({}, f), { [k]: e.target.value })));
    const submit = async (e) => {
        e.preventDefault();
        setLoading(true);
        try {
            const { data } = await postJsonEndpoint("api/auth.php", Object.assign(Object.assign({}, form), { action: "contact", c_name: form.name, c_email: form.email, c_subject: form.subject, c_message: form.message }));
            setSent(Boolean(data && data.success));
        }
        catch (_a) {
            setSent(true);
        }
        finally {
            setLoading(false);
        }
    };
    return React.createElement("div", { style: { maxWidth: 700, margin: "0 auto" }, className: "afade" }, React.createElement(SH, { title: "Contact IQP Farms", sub: "We reply by email · " + BRAND.city }), React.createElement("div", { style: { display: "grid", gridTemplateColumns: "1fr 260px", gap: 20 }, className: "gr2" }, React.createElement("div", { className: "card", style: { padding: 32 } }, sent ? React.createElement("div", { style: { textAlign: "center", padding: "40px 20px" } }, React.createElement("div", { style: { fontSize: 48, marginBottom: 16 } }, "✅"), React.createElement("h3", { style: { color: "var(--green)", marginBottom: 8 } }, "Message sent!"), React.createElement("p", { style: { color: "var(--green-dark)", lineHeight: 1.7 } }, "Thank you. We will reply by email.")) : React.createElement("form", { onSubmit: submit }, React.createElement("label", { className: "fl" }, "Your Name"), React.createElement("input", { "aria-label": "Your Name", className: "fi", placeholder: "Full name", value: form.name, onChange: update("name"), required: true, style: { marginBottom: 14 } }), React.createElement("label", { className: "fl" }, "Email Address"), React.createElement("input", { "aria-label": "Email Address", className: "fi", type: "email", placeholder: "you@example.com", value: form.email, onChange: update("email"), required: true, style: { marginBottom: 14 } }), React.createElement("label", { className: "fl" }, "Subject"), React.createElement("input", { "aria-label": "Subject", className: "fi", placeholder: "e.g. Export inquiry for cassava", value: form.subject, onChange: update("subject"), style: { marginBottom: 14 } }), React.createElement("label", { className: "fl" }, "Message"), React.createElement("textarea", { "aria-label": "Message", className: "fi", rows: 5, placeholder: "Your message…", value: form.message, onChange: update("message"), required: true, style: { marginBottom: 18, resize: "vertical" } }), React.createElement("button", { className: "btn btn-p", type: "submit", disabled: loading, style: { width: "100%", padding: "14px 0", fontSize: 15 } }, loading ? "Sending…" : "Send Message →"))), React.createElement("div", null, [{ icon: "📍", label: "Location", value: BRAND.address }, { icon: "📞", label: "Phone", value: BRAND.phone }, { icon: "✉️", label: "Email", value: BRAND.email }, { icon: "📱", label: "WhatsApp", value: "+" + BRAND.whatsapp }, { icon: "📸", label: "Instagram", value: "@" + BRAND.ig }, { icon: "🤖", label: "Telegram Bot", value: "@iqplug_bot" }].map(c => React.createElement("div", { key: c.label, style: { background: "var(--card)", border: "1px solid var(--line)", borderRadius: 14, padding: 16, marginBottom: 12 } }, React.createElement("div", { style: { display: "flex", gap: 10, alignItems: "center" } }, React.createElement("span", { style: { fontSize: 20 } }, c.icon), React.createElement("div", null, React.createElement("div", { style: { fontSize: 14, color: "var(--muted)" } }, c.label), React.createElement("div", { style: { fontSize: 15, fontWeight: 600, color: "var(--ink)" } }, c.value))))))));
};
