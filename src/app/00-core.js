"use strict";
console.log("%cIQP-BUILD-v5.8-20260715","color:#22c55e;font-weight:bold");
// ── Global toast (no dead buttons) ──
window.__iqpToast = function(msg, kind){
  var wrap = document.getElementById("iqp-toast-wrap");
  if(!wrap){ wrap=document.createElement("div"); wrap.id="iqp-toast-wrap"; wrap.className="iqp-toast-wrap"; document.body.appendChild(wrap); }
  var t=document.createElement("div"); t.className="iqp-toast "+(kind||""); t.textContent=msg; wrap.appendChild(t);
  setTimeout(function(){ t.style.transition="opacity .4s"; t.style.opacity="0"; setTimeout(function(){ if(t.parentNode) t.parentNode.removeChild(t); },400); }, 3200);
};
window.__iqpSettings = { site_name:"IQP Farms Limited", whatsapp_number:"2348148559017", contact_email:"admin@iqpbox.com", gateways:{paystack:true,flutterwave:true,wallet:true}, features:[] };

;
// ============================================================
// IQP FARMS MARKETPLACE — Complete Platform
// Brand: IQP Farms Limited · Innovative Quality Production
// Location: Ibadan, Oyo State, Nigeria
// Logo: assets/images/logo.png | Favicon: assets/images/favicon.png
// ============================================================
const { useState, useEffect, useRef, useCallback } = React;
// ── Constants ──────────────────────────────────────────────
const BRAND = {
    name: "IQP Farms Limited",
    tagline: "Innovative Quality Production",
    city: "Ibadan,Nigeria",
    phone: "+234 814 855 9017",
    whatsapp: "2348148559017",
    email: "info@iqpbox.com",
    ig: "iqp.2.4",
    igUrl: "https://www.instagram.com/iqp.2.4?utm_source=qr",
    facebook: "https://www.facebook.com/@iqpFarmsLtd",
    tiktok: "https://www.tiktok.com/@iqpFarmsLtd",
    youtube: "https://www.youtube.com/@iqpFarmsLtd",
    telegram: "https://t.me/iqplug_bot",
    address: "Olofa Village Area, Badeku Ona-Ara LCDA. Ibadan, Oyo States, Nigeria 🇳🇬 ",
};
const COLORS = {
    bg: "#0a0f0a", surface: "#052e16", card: "#0f1f0f", border: "#166534",
    primary: "#22c55e", dark: "#16a34a", text: "#f0fdf0", muted: "#86efac",
    dim: "#6b7280", gold: "#f59e0b", danger: "#ef4444", info: "#3b82f6",
    usdt: "#26a17b", usdc: "#2775ca",
};
const getCsrfToken = () => {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return (meta && meta.getAttribute('content')) || '';
};
const setCsrfToken = (token) => {
    if (!token) return;
    let meta = document.querySelector('meta[name="csrf-token"]');
    if (!meta) { meta = document.createElement('meta'); meta.name = 'csrf-token'; document.head.appendChild(meta); }
    meta.setAttribute('content', token);
};
const postJsonEndpoint = async (endpoint, data) => {
    const fd = new FormData();
    Object.entries(data).forEach(([k, v]) => fd.append(k, v));
    const token = getCsrfToken();
    if (token) fd.append('csrf_token', token);
    const res = await fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
    const text = await res.text();
    let parsed = null;
    try { parsed = JSON.parse(text); } catch (_) {}
    return { res, text, data: parsed };
};
const startOrderPayment = async (orderRef, gateway) => {
    const { data } = await postJsonEndpoint("api/pay.php", { action: "start", purpose: "order", order_ref: orderRef, gateway: gateway, return_to: "/?tab=order-detail&ref=" + encodeURIComponent(orderRef) });
    if (data && data.redirect) { window.location.href = data.redirect; return { redirected: true }; }
    if (data && data.success && data.paid) return { paid: true, message: data.message };
    return { error: (data && data.message) || "Payment could not start. Please try again." };
};
const getJsonEndpoint = async (endpoint, params = {}) => {
    const qs = new URLSearchParams(params).toString();
    const url = qs ? endpoint + '?' + qs : endpoint;
    const res = await fetch(url, { credentials: 'same-origin' });
    const text = await res.text();
    let parsed = null;
    try { parsed = JSON.parse(text); } catch (_) {}
    return { res, text, data: parsed };
};
const PRODUCTS_FALLBACK = []; // no mock products: the catalog comes only from the API
const IG_POSTS = [
    { emoji: "🌿", caption: "Cassava harvest 🌿 Ibadan farms", likes: "1.2K", time: "2d", type: "reel", bg: "#033a15" },
    { emoji: "🌱", caption: "Moringa powder processing ✨", likes: "2.8K", time: "4d", type: "reel", bg: "#043d22" },
    { emoji: "🌶️", caption: "Scotch bonnet ready for export", likes: "987", time: "6d", type: "post", bg: "#4a0a0a" },
    { emoji: "🥔", caption: "Yam mound technique 🥔", likes: "3.4K", time: "1w", type: "reel", bg: "#3d1800" },
    { emoji: "🫙", caption: "Gari frying", likes: "5.1K", time: "1w", type: "reel", bg: "#2d1400" },
    { emoji: "🌅", caption: "6AM sunrise at IQP Farms Ibadan", likes: "7.9K", time: "2w", type: "post", bg: "#1a0d00" },
    { emoji: "🍫", caption: "Cocoa beans for EU export 🍫", likes: "2.1K", time: "2w", type: "reel", bg: "#1e0a00" },
    { emoji: "👨‍🌾", caption: "Our incredible farm team 🇳🇬", likes: "9.3K", time: "3w", type: "post", bg: "#031428" },
    { emoji: "🫙", caption: "Virgin red palm oil extraction", likes: "4.6K", time: "3w", type: "reel", bg: "#3d1500" },
];
const FARM_VIDEOS = [
    { emoji: "🌿", title: "Cassava Harvest Day at IQP Farms", caption: "Watch our team harvest fresh cassava roots on our Ibadan farm. From soil to shelf in 48 hours! #IQPFarms", tag: "Harvest", tagColor: "#22c55e", likes: "2.4K", views: "18.2K", duration: "0:45", date: "2 days ago", bg: "linear-gradient(135deg,#052e16,#14532d)" },
    { emoji: "🌱", title: "Moringa Processing — Farm to Powder", caption: "See how we dry and grind fresh moringa leaves into premium powder. 100% natural. #Moringa", tag: "Processing", tagColor: "#a3e635", likes: "5.1K", views: "41.7K", duration: "1:12", date: "5 days ago", bg: "linear-gradient(135deg,#052e16,#166534)" },
    { emoji: "🌶️", title: "Scotch Bonnet Pepper Farm Walk", caption: "A walk through our pepper plots in Ibadan. Export-ready scotch bonnets! #OyoState", tag: "Farm Walk", tagColor: "#ef4444", likes: "3.8K", views: "29.4K", duration: "0:58", date: "1 week ago", bg: "linear-gradient(135deg,#450a0a,#7f1d1d)" },
    { emoji: "🥔", title: "Yam Mound Planting — Traditional Method", caption: "Traditional Nigerian yam mound techniques passed down through generations. #YamFarming", tag: "Planting", tagColor: "#f59e0b", likes: "6.2K", views: "53.9K", duration: "1:30", date: "2 weeks ago", bg: "linear-gradient(135deg,#451a03,#92400e)" },
    { emoji: "🫙", title: "Gari Production — Traditional Frying", caption: "The satisfying process of frying fresh-pressed cassava into premium gari. Made fresh on the farm.", tag: "Production", tagColor: "#f59e0b", likes: "9.7K", views: "87.3K", duration: "2:05", date: "3 weeks ago", bg: "linear-gradient(135deg,#1c1400,#713f12)" },
    { emoji: "🌅", title: "Sunrise at IQP Farms — A Day Begins", caption: "6AM at our Ibadan farm. We love what we do! #FarmLife #IbadanNigeria #IQPFarms", tag: "Farm Life", tagColor: "#f97316", likes: "12.1K", views: "102K", duration: "0:32", date: "1 month ago", bg: "linear-gradient(135deg,#1c0e00,#78350f)" },
];
const GATEWAYS = [
    { id: "paystack", name: "Paystack", type: "fiat", desc: "Cards, Bank Transfer, USSD", icon: "💳", cur: ["NGN"], enabled: true, fee: "1.5%+₦100", test: false },
    { id: "flutterwave", name: "Flutterwave", type: "fiat", desc: "Multi-currency, Mobile Money, M-Pesa", icon: "🦋", cur: ["NGN", "USD", "GBP", "EUR", "KES"], enabled: true, fee: "1.4%", test: false },
    { id: "wallet", name: "IQPBox Wallet", type: "wallet", desc: "Instant pay from platform balance", icon: "👛", cur: ["NGN"], enabled: true, fee: "0%", test: false },
];
// ── Helpers ────────────────────────────────────────────────
const css = `
@keyframes ticker{0%{transform:translateX(0)}100%{transform:translateX(-50%)}}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
@keyframes spin{to{transform:rotate(360deg)}}
@keyframes fadeIn{from{opacity:0}to{opacity:1}}
@keyframes slideUp{from{opacity:0;transform:translateY(12px)}to{opacity:1;transform:translateY(0)}}
@keyframes float{0%,100%{transform:translateY(0)}50%{transform:translateY(-5px)}}
@keyframes igGlow{0%,100%{box-shadow:0 0 0 0 rgba(131,58,180,0)}50%{box-shadow:0 0 20px 4px rgba(131,58,180,.3)}}
.afade{animation:fadeIn .3s ease}
.aslide{animation:slideUp .3s ease}
.afloat{animation:float 3s ease-in-out infinite}
.apulse{animation:pulse 2s infinite}
.aspin{animation:spin 1s linear infinite}
.ticker-wrap{background:#052e16;border-bottom:1px solid #166534;overflow:hidden;white-space:nowrap;padding:6px 0}
.ticker-inner{display:inline-flex;animation:ticker 40s linear infinite}
.ticker-item{display:inline-flex;align-items:center;gap:6px;margin-right:56px;font-size:11px;color:#86efac}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:7px;padding:10px 18px;border-radius:12px;font-weight:600;font-size:13px;border:none;transition:all .2s;cursor:pointer;line-height:1;font-family:inherit}
.btn-p{background:linear-gradient(135deg,#16a34a,#15803d);color:#fff}.btn-p:hover{background:linear-gradient(135deg,#22c55e,#16a34a);transform:translateY(-1px);box-shadow:0 8px 20px rgba(34,197,94,.3)}
.btn-o{background:transparent;border:2px solid #22c55e;color:#22c55e}.btn-o:hover{background:rgba(34,197,94,.08)}
.btn-g{background:rgba(255,255,255,.04);color:#d1fae5;border:1px solid #166534}.btn-g:hover{background:rgba(34,197,94,.07);border-color:#22c55e}
.btn-cr{background:linear-gradient(135deg,#26a17b,#1a8c6a);color:#fff}
.btn-gold{background:linear-gradient(135deg,#d97706,#b45309);color:#fff}
.btn-ig{background:linear-gradient(135deg,#833ab4,#fd1d1d,#f56040,#fcb045);color:#fff}
.btn-danger{background:#7f1d1d;color:#fca5a5;border:1px solid #ef4444}
.btn-sm{padding:7px 14px;font-size:12px;border-radius:9px}
.btn-lg{padding:14px 26px;font-size:15px;border-radius:14px}
.btn:disabled{opacity:.5;cursor:not-allowed;transform:none!important}
.btn:focus-visible,.fi:focus-visible{outline:2px solid #22c55e;outline-offset:2px}
.alert-error{background:#450a0a;border:1px solid #ef4444;color:#fca5a5;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:13px}
.alert-success{background:#052e16;border:1px solid #22c55e;color:#86efac;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:13px}
.empty-hint{text-align:center;padding:24px;color:#6b7280;font-size:14px}
.card{background:#0f1f0f;border:1px solid #166534;border-radius:18px;overflow:hidden;transition:all .2s}
.card-h:hover{transform:translateY(-3px);box-shadow:0 16px 40px rgba(34,197,94,.1);border-color:#22c55e}
.fi{display:block;width:100%;padding:11px 14px;background:#052e16;border:1.5px solid #166534;border-radius:12px;color:#f0fdf0;font-size:13px;outline:none;transition:border-color .2s;font-family:inherit}
.fi:focus{border-color:#22c55e}.fi::placeholder{color:#4b5563}
select.fi option{background:#0f1f0f}
.fl{display:block;color:#86efac;font-size:12px;font-weight:700;margin-bottom:5px;text-transform:uppercase;letter-spacing:.5px}
.badge{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700}
.bg{background:#133e2a;color:#d1fae5;border:1px solid #166534}
.bo{background:#3d1f00;color:#fde68a;border:1px solid #d97706}
.bb{background:#0c2444;color:#93c5fd;border:1px solid #3b82f6}
.br{background:#450a0a;color:#fca5a5;border:1px solid #ef4444}
.bp{background:#2e1065;color:#d8b4fe;border:1px solid #7c3aed}
.bc{background:#052e16;color:#26a17b;border:1px solid #26a17b}
.st{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:999px;font-size:11px;font-weight:700}
.st::before{content:'';width:5px;height:5px;border-radius:50%;background:currentColor;flex-shrink:0}
.st-a{color:#22c55e;background:rgba(34,197,94,.1)}.st-p{color:#f59e0b;background:rgba(245,158,11,.1)}
.st-f{color:#ef4444;background:rgba(239,68,68,.1)}.st-i{color:#60a5fa;background:rgba(96,165,250,.1)}
.st-s{color:#c084fc;background:rgba(192,132,252,.1)}
.sc{background:#0f1f0f;border:1px solid #166534;border-radius:16px;padding:20px;position:relative;overflow:hidden}
.sc::before{content:'';position:absolute;top:0;right:0;width:60px;height:60px;border-radius:0 16px 0 60px;background:rgba(34,197,94,.05)}
.sv{font-size:28px;font-weight:900;color:#22c55e;line-height:1}
.sl{font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;margin-top:6px}
.tgl{position:relative;width:44px;height:24px;background:#1f3d2e;border-radius:12px;cursor:pointer;transition:background .25s;border:1px solid #166534;flex-shrink:0}
.tgl.on{background:#16a34a;border-color:#22c55e}
.tgl::after{content:'';position:absolute;top:3px;left:3px;width:16px;height:16px;background:#fff;border-radius:50%;transition:transform .25s}
.tgl.on::after{transform:translateX(20px)}
.si{display:flex;align-items:center;gap:10px;padding:9px 13px;border-radius:10px;cursor:pointer;font-size:12px;color:#86efac;transition:all .15s;border:1px solid transparent;margin-bottom:2px}
.si:hover{background:rgba(34,197,94,.06);border-color:rgba(34,197,94,.15)}
.si.act{background:rgba(34,197,94,.12);border-color:#22c55e;color:#22c55e;font-weight:700}
.ss{font-size:9px;color:#2d4a38;text-transform:uppercase;letter-spacing:2px;font-weight:700;padding:13px 13px 4px}
.dt{width:100%;border-collapse:collapse}
.dt th{text-align:left;color:#6b7280;font-size:11px;text-transform:uppercase;letter-spacing:1px;padding:11px 10px;border-bottom:1px solid #166534;font-weight:600}
.dt td{padding:11px 10px;border-bottom:1px solid rgba(22,67,52,.4);font-size:13px;color:#d1fae5;vertical-align:middle}
.dt tr:hover td{background:rgba(34,197,94,.03)}
.pb{background:#052e16;border-radius:4px;height:7px;overflow:hidden;border:1px solid #166534}
.pf{height:100%;border-radius:4px;transition:width .8s ease}
.tab-bar{display:flex;gap:4px;background:#052e16;border:1px solid #166534;border-radius:12px;padding:4px;display:inline-flex}
.tab{padding:7px 14px;border-radius:9px;font-size:12px;font-weight:600;cursor:pointer;border:none;background:transparent;color:#6b7280;transition:all .2s;font-family:inherit}
.tab.act{background:#0f1f0f;color:#22c55e;box-shadow:0 2px 8px rgba(0,0,0,.3)}
.ig-thumb{aspect-ratio:1/1;display:flex;align-items:center;justify-content:center;font-size:36px;position:relative;overflow:hidden;border-radius:4px;cursor:pointer;text-decoration:none}
@media(max-width:768px){.hm{display:none!important}.mobile-toggle{display:inline-flex!important}.gr2{grid-template-columns:1fr!important}.gr3{grid-template-columns:1fr!important}}
`;
