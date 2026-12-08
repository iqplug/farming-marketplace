// ── v13 A5: site languages ─────────────────────────────────────────────
// English, Nigerian Pidgin, Yoruba, Hausa and Igbo for navigation and the main buttons. Every non-English language is a
// DRAFT until a native speaker checks it and staff tick it in Admin → Languages; the picker says so. Unknown text stays English.
const LANGS = { en: "English", pcm: "Pidgin", yo: "Yorùbá", ha: "Hausa", ig: "Igbo" };
const DICT = {
    "Shop":              { pcm: "Market", yo: "Ọjà", ha: "Kasuwa", ig: "Ahịa" },
    "Bulk buying":       { pcm: "Buy plenty", yo: "Ríra lọ́pọ̀", ha: "Sayen yawa", ig: "Ịzụ n'ọtụtụ" },
    "Home":              { pcm: "Home", yo: "Ilé", ha: "Gida", ig: "Ụlọ" },
    "Orders":            { pcm: "My orders", yo: "Àwọn àṣẹ", ha: "Oda", ig: "Ọda" },
    "Account":           { pcm: "My account", yo: "Àkọọ́lẹ̀", ha: "Asusu", ig: "Akaụntụ" },
    "Sign in":           { pcm: "Enter", yo: "Wọlé", ha: "Shiga", ig: "Banye" },
    "Add to cart":       { pcm: "Put am for cart", yo: "Fi sínú àpò", ha: "Saka a kwando", ig: "Tinye n'ụgbọ" },
    "Cart":              { pcm: "Cart", yo: "Àpò", ha: "Kwando", ig: "Ụgbọ" },
    "Place Order & Pay": { pcm: "Order and pay", yo: "Pàṣẹ kí o sanwó", ha: "Yi oda ka biya", ig: "Nye ọda ma kwụọ ụgwọ" },
    "Confirm delivery":  { pcm: "Confirm say e reach", yo: "Jẹ́rìí pé ó dé", ha: "Tabbatar an kawo", ig: "Kwado na ọ bịarutere" },
    "Market prices":     { pcm: "Market price", yo: "Iye ọjà", ha: "Farashin kasuwa", ig: "Ọnụ ahịa" },
    "Language":          { pcm: "Language", yo: "Èdè", ha: "Harshe", ig: "Asụsụ" },
    "Baskets":           { pcm: "My baskets", yo: "Àwọn agbọ̀n", ha: "Kwanduna", ig: "Nkata" },
    "Handover code":     { pcm: "Handover code", yo: "Kóòdù ìfijíṣẹ́", ha: "Lambar karɓa", ig: "Koodu nnata" },
};
const langNow = () => { try { const l = localStorage.getItem("iqp_lang"); if (l && LANGS[l]) return l; } catch (_) {} return "en"; };
const tr = (text) => { const l = langNow(); return l === "en" ? text : ((DICT[text] || {})[l] || text); };
const langChecked = (l) => l === "en" || (((window.__iqpSettings || {}).lang_checked || []).indexOf(l) !== -1);
const setLang = (l) => { try { localStorage.setItem("iqp_lang", l); } catch (_) {} try { postJsonEndpoint("api/settings.php", { action: "lang", lang: l }); } catch (_) {} location.reload(); };
const LangPicker = () => React.createElement("label", { style: { display: "inline-flex", gap: 8, alignItems: "center", fontSize: 14 } },
    tr("Language"),
    React.createElement("select", { "aria-label": "Language", value: langNow(), onChange: (e) => setLang(e.target.value), style: { padding: "6px 8px", borderRadius: 8 } },
        Object.keys(LANGS).map((k) => React.createElement("option", { key: k, value: k }, LANGS[k] + (langChecked(k) ? "" : " (draft)")))));
