// Phone numbers across countries, phone confirmation and texted sign-in codes (v11.3).
// The server reads the number with the chosen country and saves it as +<code><number>; see app/Support/Phone.php.
let __countries = null;
const loadCountries = async () => {
    if (__countries) return __countries;
    try {
        const { data } = await getJsonEndpoint("api/auth.php", { action: "countries" });
        __countries = (data && data.countries) || [];
    } catch (_) { __countries = []; }
    return __countries;
};
// Country from the browser's language (en-KE → KE), else Nigeria
const guessCountry = (list) => {
    const langs = (navigator.languages || [navigator.language || ""]).map(l => (l.split("-")[1] || "").toUpperCase());
    const hit = langs.find(c => c && list.some(x => x.iso === c));
    return hit || "NG";
};
const useCountries = () => {
    const [list, setList] = useState(__countries || []);
    useEffect(() => { let live = true; loadCountries().then(l => { if (live) setList(l); }); return () => { live = false; }; }, []);
    return list;
};

// Shown under every phone box whose number can receive texts (carriers and Twilio review this wording).
const SMS_CONSENT = "By adding your number you agree to receive account and order texts from IQP Farms (sign-in codes, order, payment and delivery updates). No marketing. Message and data rates may apply. Reply STOP to opt out, HELP for help.";

const PhoneField = ({ country, phone, onCountry, onPhone, label }) => {
    const list = useCountries();
    useEffect(() => { if (!country && list.length) onCountry(guessCountry(list)); }, [list.length]);
    const cur = list.find(c => c.iso === country);
    return React.createElement("div", { style: { marginBottom: 14 } },
        React.createElement("label", { className: "fl", htmlFor: "phone-number" }, label || "Mobile number"),
        React.createElement("div", { style: { display: "flex", gap: 8 } },
            React.createElement("select", { className: "fi", "aria-label": "Country", value: country || "", onChange: e => onCountry(e.target.value), style: { width: "auto", maxWidth: "46%", flex: "0 0 auto" } },
                list.length === 0 && React.createElement("option", { value: country || "NG" }, "🇳🇬 +234"),
                list.map(c => React.createElement("option", { key: c.iso, value: c.iso }, c.flag + " " + c.name + " +" + c.dial))),
            React.createElement("input", { id: "phone-number", className: "fi", type: "tel", inputMode: "tel", autoComplete: "tel-national", placeholder: cur && cur.iso === "NG" ? "0803 123 4567" : "Your number",
                value: phone, onChange: e => onPhone(e.target.value), required: true, style: { flex: 1, minWidth: 0 } })),
        React.createElement("div", { style: { fontSize: 14, color: "var(--muted)", marginTop: 4 } },
            "Type it the way you dial it at home" + (cur ? " in " + cur.name : "") + ", or start with + and the country code."),
        React.createElement("p", { className: "sms-consent", style: { fontSize: 13, color: "var(--muted)", margin: "6px 0 0", lineHeight: 1.45 } }, SMS_CONSENT));
};

const CodeInput = ({ value, onChange, autoFocus }) => React.createElement("input", {
    className: "fi", "aria-label": "6-digit code", type: "text", inputMode: "numeric", autoComplete: "one-time-code", pattern: "[0-9]{6}", maxLength: 6,
    placeholder: "123456", value, autoFocus, onChange: e => onChange(e.target.value.replace(/\D/g, "").slice(0, 6)),
    style: { fontSize: 22, letterSpacing: 6, textAlign: "center", marginBottom: 12 } });

// Confirm the phone on the account with the texted code. Used after sign-up and in Dashboard → Account.
const VerifyPhone = ({ phone, onDone, onLater }) => {
    const [code, setCode] = useState("");
    const [msg, setMsg] = useState("");
    const [err, setErr] = useState("");
    const [busy, setBusy] = useState(false);
    const confirm = async (e) => {
        e.preventDefault(); setBusy(true); setErr(""); setMsg("");
        const { data } = await postJsonEndpoint("api/auth.php", { action: "phone_verify", code });
        setBusy(false);
        if (data && data.success) onDone && onDone(data.phone); else setErr((data && data.message) || "That did not work. Try again.");
    };
    const resend = async () => {
        setErr(""); setMsg("");
        const { data } = await postJsonEndpoint("api/auth.php", { action: "phone_send" });
        if (data && data.success) setMsg(data.message); else setErr((data && data.message) || "Could not send a new code.");
    };
    return React.createElement("form", { onSubmit: confirm },
        React.createElement("p", { style: { marginBottom: 12 } }, "We texted a 6-digit code to ", React.createElement("b", null, (phone && phone.masked) || "your phone"), ". Enter it to confirm the number."),
        err && React.createElement("div", { className: "alert-error", role: "alert" }, err),
        msg && React.createElement("div", { role: "status", style: { color: "var(--green)", marginBottom: 10 } }, msg),
        React.createElement(CodeInput, { value: code, onChange: setCode, autoFocus: true }),
        React.createElement("button", { className: "btn btn-p", type: "submit", disabled: busy || code.length !== 6, style: { width: "100%", padding: "12px 0" } }, busy ? "Checking…" : "Confirm number"),
        React.createElement("div", { style: { display: "flex", justifyContent: "space-between", gap: 10, marginTop: 12, flexWrap: "wrap" } },
            React.createElement("button", { type: "button", className: "btn btn-g btn-sm", onClick: resend }, "Send a new code"),
            onLater && React.createElement("button", { type: "button", className: "btn btn-g btn-sm", onClick: onLater }, "Do this later")));
};

// Second sign-in step: the code sent by text (or email)
const LoginCode = ({ sentTo, onDone, onBack }) => {
    const [code, setCode] = useState("");
    const [to, setTo] = useState(sentTo);
    const [err, setErr] = useState("");
    const [msg, setMsg] = useState("");
    const [busy, setBusy] = useState(false);
    const submit = async (e) => {
        e.preventDefault(); setBusy(true); setErr("");
        const { data } = await postJsonEndpoint("api/auth.php", { action: "login_code", code });
        setBusy(false);
        if (data && data.success) { if (data.csrf_token) setCsrfToken(data.csrf_token); onDone(data); }
        else setErr((data && data.message) || "That code did not work.");
    };
    const resend = async (channel) => {
        setErr(""); setMsg("");
        const { data } = await postJsonEndpoint("api/auth.php", { action: "login_code_resend", channel });
        if (data && data.success) { setTo(data.sent_to); setMsg(data.message); } else setErr((data && data.message) || "Could not send a new code.");
    };
    return React.createElement("form", { onSubmit: submit },
        React.createElement("p", { style: { marginBottom: 12 } }, "Enter the 6-digit code we sent to ", React.createElement("b", null, to), "."),
        err && React.createElement("div", { className: "alert-error", role: "alert" }, err),
        msg && React.createElement("div", { role: "status", style: { color: "var(--green)", marginBottom: 10 } }, msg),
        React.createElement(CodeInput, { value: code, onChange: setCode, autoFocus: true }),
        React.createElement("button", { className: "btn btn-p", type: "submit", disabled: busy || code.length !== 6, style: { width: "100%", padding: "14px 0", fontSize: 15 } }, busy ? "Checking…" : "Sign In →"),
        React.createElement("div", { style: { display: "flex", justifyContent: "space-between", gap: 10, marginTop: 12, flexWrap: "wrap" } },
            React.createElement("button", { type: "button", className: "btn btn-g btn-sm", onClick: () => resend("sms") }, "Text me a new code"),
            React.createElement("button", { type: "button", className: "btn btn-g btn-sm", onClick: () => resend("email") }, "Email me a code instead")),
        React.createElement("p", { style: { textAlign: "center", marginTop: 14 } },
            React.createElement("button", { type: "button", onClick: onBack, style: { background: "none", border: "none", color: "var(--green)", fontWeight: 700, cursor: "pointer", fontFamily: "inherit" } }, "← Use a different account")));
};

// Dashboard → Account: phone number, confirmation and sign-in codes
const AccountPhone = () => {
    const [st, setSt] = useState(null);
    const [mode, setMode] = useState("");          // "" | "change" | "verify"
    const [country, setCountry] = useState("");
    const [phone, setPhone] = useState("");
    const [err, setErr] = useState("");
    const [msg, setMsg] = useState("");
    const load = async () => {
        const { data } = await getJsonEndpoint("api/auth.php", { action: "phone_state" });
        if (data && data.success) { setSt(data.phone); setCountry(data.phone.country || ""); }
    };
    useEffect(() => { load(); }, []);
    if (!st) return React.createElement("div", { className: "card", style: { padding: 22 } }, "Loading…");
    const change = async (e) => {
        e.preventDefault(); setErr(""); setMsg("");
        const { data } = await postJsonEndpoint("api/auth.php", { action: "phone_change", country, phone });
        if (data && data.success) { setSt(data.phone); setMsg(data.message); setMode(data.phone.verified ? "" : (data.phone.sms_ready ? "verify" : "")); setPhone(""); }
        else setErr((data && data.message) || "Could not save the number.");
    };
    const toggle = async () => {
        setErr(""); setMsg("");
        const { data } = await postJsonEndpoint("api/auth.php", { action: "sms_2fa", on: st.sms_2fa ? "0" : "1" });
        if (data && data.success) { setSt(data.phone); setMsg(data.message); } else setErr((data && data.message) || "Could not change it.");
    };
    return React.createElement("div", { className: "card", style: { padding: 22, maxWidth: 560 } },
        React.createElement("h2", { style: { fontSize: 20, marginBottom: 12 } }, "📱 Phone and sign-in"),
        err && React.createElement("div", { className: "alert-error", role: "alert" }, err),
        msg && React.createElement("div", { role: "status", style: { color: "var(--green)", marginBottom: 10 } }, msg),
        React.createElement("p", { style: { marginBottom: 6 } }, "Your number: ", React.createElement("b", null, st.masked || "none yet"), " ",
            st.masked && React.createElement("span", { className: "badge " + (st.verified ? "badge-green" : "badge-yellow"), style: { marginLeft: 6 } }, st.verified ? "confirmed" : "not confirmed")),
        !st.sms_ready && React.createElement("p", { style: { color: "var(--muted)", fontSize: 14, marginBottom: 12 } }, "Text messages are not switched on for this site yet, so numbers cannot be confirmed for now."),
        mode === "verify" ? React.createElement(VerifyPhone, { phone: st, onDone: (p) => { setSt(p); setMode(""); setMsg("Phone number confirmed."); }, onLater: () => setMode("") })
        : mode === "change" ? React.createElement("form", { onSubmit: change },
            React.createElement(PhoneField, { country, phone, onCountry: setCountry, onPhone: setPhone, label: "New mobile number" }),
            React.createElement("div", { style: { display: "flex", gap: 8 } },
                React.createElement("button", { className: "btn btn-p btn-sm", type: "submit" }, st.sms_ready ? "Save and text me a code" : "Save number"),
                React.createElement("button", { className: "btn btn-g btn-sm", type: "button", onClick: () => setMode("") }, "Cancel")))
        : React.createElement("div", { style: { display: "flex", gap: 8, flexWrap: "wrap", marginTop: 8 } },
            React.createElement("button", { className: "btn btn-g btn-sm", onClick: () => setMode("change") }, st.masked ? "Change number" : "Add number"),
            st.masked && !st.verified && st.sms_ready && React.createElement("button", { className: "btn btn-p btn-sm", onClick: async () => {
                const { data } = await postJsonEndpoint("api/auth.php", { action: "phone_send" });
                if (data && data.success) { setMsg(data.message); setMode("verify"); } else setErr((data && data.message) || "Could not send a code."); } }, "Confirm number")),
        React.createElement("hr", { style: { margin: "18px 0", border: 0, borderTop: "1px solid var(--line)" } }),
        React.createElement("h3", { style: { fontSize: 17, marginBottom: 6 } }, "Sign-in codes"),
        React.createElement("p", { style: { color: "var(--muted)", fontSize: 14, marginBottom: 10 } }, "When this is on, signing in needs your password and a 6-digit code texted to your phone (or emailed if the text does not arrive)."),
        React.createElement("label", { style: { display: "flex", alignItems: "center", gap: 10, cursor: st.verified && st.sms_ready ? "pointer" : "not-allowed" } },
            React.createElement("input", { type: "checkbox", checked: !!st.sms_2fa, disabled: !st.sms_2fa && !(st.verified && st.sms_ready), onChange: toggle, style: { width: 20, height: 20 } }),
            React.createElement("span", null, st.sms_2fa ? "On" : "Off"),
            !st.sms_2fa && !(st.verified && st.sms_ready) && React.createElement("span", { style: { color: "var(--muted)", fontSize: 14 } }, "(confirm your number first)")));
};
