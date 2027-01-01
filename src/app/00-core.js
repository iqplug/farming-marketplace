"use strict";
console.log("%cIQP-BUILD-v5.8-20260715","color:var(--green);font-weight:bold");
// ── Global toast (no dead buttons) ──
window.__iqpToast = function(msg, kind){
  var wrap = document.getElementById("iqp-toast-wrap");
  if(!wrap){ wrap=document.createElement("div"); wrap.id="iqp-toast-wrap"; wrap.className="iqp-toast-wrap"; wrap.setAttribute("role","status"); wrap.setAttribute("aria-live","polite"); document.body.appendChild(wrap); }
  var t=document.createElement("div"); t.className="iqp-toast "+(kind||""); t.textContent=msg; wrap.appendChild(t);
  setTimeout(function(){ t.style.transition="opacity .4s"; t.style.opacity="0"; setTimeout(function(){ if(t.parentNode) t.parentNode.removeChild(t); },400); }, 3200);
};
window.__iqpSettings = { site_name:"IQP Farms Limited", whatsapp_number:"2348148559017", contact_email:"admin@iqpbox.com", gateways:{paystack:true,flutterwave:true,wallet:true}, features:[] };

;
// ============================================================
// IQP FARMS MARKETPLACE — Complete Platform
// Brand: IQP Farms Limited · Innovative Quality Production
// Location: Ibadan, Oyo State, Nigeria
// Logo: assets/images/logo.png (the farm shield; logo-80/160.webp are the sizes the pages load) | Favicons: favicon-32.png, favicon.png, apple-touch-icon.png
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
    bg: "var(--paper)", surface: "var(--field)", card: "var(--card)", border: "var(--line)",
    primary: "var(--green)", dark: "var(--green)", text: "var(--ink)", muted: "var(--green-dark)",
    dim: "var(--muted)", gold: "var(--plantain-ink)", danger: "var(--pepper)", info: "var(--info)",
    usdt: "var(--green)", usdc: "#2775ca",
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
// Full scan (Dec 2026): 40 places load data with an empty catch, so a dropped connection showed nothing at all.
// Every request now goes through here: a network failure or a server error (5xx) shows one short message, at most every 8 s.
let __iqpNetWarned = 0;
const __iqpFetch = async (url, opts) => {
    let res;
    try { res = await fetch(url, opts); }
    catch (e) {
        if (Date.now() - __iqpNetWarned > 8000) { __iqpNetWarned = Date.now(); try { window.__iqpToast(navigator.onLine === false ? "You are offline. Check your connection." : "Network problem. Check your connection and try again.", "warn"); } catch (_) {} }
        throw e;
    }
    if (res.status >= 500 && Date.now() - __iqpNetWarned > 8000) { __iqpNetWarned = Date.now(); try { window.__iqpToast("Something went wrong on our side. Please try again.", "warn"); } catch (_) {} }
    return res;
};
const postJsonEndpoint = async (endpoint, data, retried) => {
    const fd = new FormData();
    Object.entries(data).forEach(([k, v]) => fd.append(k, v));
    const token = getCsrfToken();
    if (token) fd.append('csrf_token', token);
    const res = await __iqpFetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
    const text = await res.text();
    let parsed = null;
    try { parsed = JSON.parse(text); } catch (_) {}
    // A page left open past the session's life holds an old security token: fetch a fresh one and try once more.
    if (res.status === 403 && !retried && parsed && /csrf|session expired/i.test(parsed.message || '')) {
        try {
            const me = await (await fetch('api/auth.php?action=me', { credentials: 'same-origin' })).json();
            if (me && me.csrf_token) { setCsrfToken(me.csrf_token); return postJsonEndpoint(endpoint, data, true); }
        } catch (_) {}
    }
    return { res, text, data: parsed };
};
// ── v15.24 uploads: photos are shrunk on the phone first (often 5–10× smaller, and under the server's 5 MB limit), then
// sent with a real progress bar; if the connection drops, the upload tries again by itself, and a "Try again"
// button is offered if it still fails. One small bar at the bottom of the screen serves every upload in the app.
const shrinkImage = async (file, max = 1600, quality = 0.82) => {
    if (!file || !/^image\/(jpeg|jpg|png|webp|heic|heif)$/i.test(file.type || "")) return file;
    if (file.size < 350 * 1024) return file;                        // already small
    try {
        const bmp = await createImageBitmap(file, { imageOrientation: "from-image" });
        const k = Math.min(1, max / Math.max(bmp.width, bmp.height));
        const w = Math.round(bmp.width * k), h = Math.round(bmp.height * k);
        const c = document.createElement("canvas"); c.width = w; c.height = h;
        c.getContext("2d").drawImage(bmp, 0, 0, w, h); bmp.close && bmp.close();
        const blob = await new Promise((res) => c.toBlob(res, "image/webp", quality));
        const out = blob && blob.type === "image/webp" ? blob : await new Promise((res) => c.toBlob(res, "image/jpeg", quality));
        if (!out || out.size >= file.size) return file;            // never send a bigger file
        const ext = out.type === "image/webp" ? "webp" : "jpg";
        return new File([out], (file.name || "photo").replace(/\.[^.]+$/, "") + "." + ext, { type: out.type, lastModified: Date.now() });
    } catch (_) { return file; }                                    // an old browser sends the original
};
const UploadUI = (() => {
    let el = null;
    const make = () => {
        if (el) return el;
        el = document.createElement("div"); el.className = "upbar"; el.setAttribute("role", "status"); el.setAttribute("aria-live", "polite");
        el.innerHTML = '<div class="upbar-t"></div><div class="upbar-b"><i></i></div><button type="button" class="upbar-x" hidden>Try again</button>';
        document.body.appendChild(el); return el;
    };
    return {
        show(text, frac) { const e = make(); e.hidden = false; e.classList.remove("done", "fail"); e.querySelector(".upbar-t").textContent = text; e.querySelector(".upbar-b i").style.width = Math.round((frac || 0) * 100) + "%"; e.querySelector(".upbar-x").hidden = true; },
        done(text) { const e = make(); e.classList.add("done"); e.querySelector(".upbar-t").textContent = text; e.querySelector(".upbar-b i").style.width = "100%"; setTimeout(() => { if (e.classList.contains("done")) e.hidden = true; }, 1600); },
        fail(text, again) { const e = make(); e.hidden = false; e.classList.add("fail"); e.querySelector(".upbar-t").textContent = text; const b = e.querySelector(".upbar-x"); b.hidden = !again; b.onclick = () => { b.hidden = true; again(); }; },
        hide() { if (el) el.hidden = true; },
    };
})();
const __xhrPost = (url, fd, onProgress) => new Promise((resolve, reject) => {
    const x = new XMLHttpRequest();
    x.open("POST", url); x.withCredentials = true; x.timeout = 120000;
    x.upload.onprogress = (e) => { if (e.lengthComputable) onProgress(e.loaded / e.total); };
    x.onload = () => { let data = null; try { data = JSON.parse(x.responseText); } catch (_) {} resolve({ status: x.status, ok: x.status >= 200 && x.status < 300, data, text: x.responseText }); };
    x.onerror = () => reject(new Error("network")); x.ontimeout = () => reject(new Error("timeout"));
    x.send(fd);
});
// sendUpload(url, formData, { label }) → { ok, status, data }: same answer shape as fetch + json, used by every upload form
const sendUpload = async (url, fd, opts = {}, csrfRetried) => {
    const label = opts.label || "photo";
    const files = [...fd.entries()].filter(([, v]) => v instanceof File && v.size);
    if (files.some(([, f]) => /^image\//.test(f.type))) UploadUI.show(`Getting your ${label} ready…`, 0);
    for (const [k, f] of files) {                                    // shrink every photo in the form, keep other files as they are
        const small = await shrinkImage(f);
        if (small !== f) { const all = fd.getAll(k); fd.delete(k); all.forEach((v) => fd.append(k, v === f ? small : v)); }
    }
    if (!fd.get("csrf_token")) { const t = getCsrfToken(); if (t) fd.append("csrf_token", t); }
    const total = files.length ? files.reduce((n, [k]) => n + fd.getAll(k).reduce((m, v) => m + (v.size || 0), 0), 0) : 0;
    const kb = total ? ` (${total > 1048576 ? (total / 1048576).toFixed(1) + " MB" : Math.max(1, Math.round(total / 1024)) + " KB"})` : "";
    const tries = 3;
    for (let i = 1; i <= tries; i++) {
        try {
            if (files.length) UploadUI.show(`Uploading ${label}${kb}…`, 0);
            const r = await __xhrPost(url, fd, (f) => files.length && UploadUI.show(`Uploading ${label}${kb}… ${Math.round(f * 100)}%`, f));
            if (r.status === 403 && !csrfRetried && r.data && /csrf|session expired/i.test(r.data.message || "")) {
                try { const me = await (await fetch("api/auth.php?action=me", { credentials: "same-origin" })).json(); if (me && me.csrf_token) { setCsrfToken(me.csrf_token); fd.set("csrf_token", me.csrf_token); return sendUpload(url, fd, opts, true); } } catch (_) {}
            }
            if (files.length) { if (r.ok && r.data && r.data.success !== false) UploadUI.done(`Uploaded ✓`); else UploadUI.hide(); }
            return r;
        } catch (e) {
            if (i < tries) { UploadUI.show(`Connection lost. Trying again (${i + 1} of ${tries})…`, 0); await new Promise((res) => setTimeout(res, 1500 * i)); continue; }
            return await new Promise((resolve) => UploadUI.fail(navigator.onLine === false ? "You are offline. Check your connection." : "The upload didn't go through.",
                () => sendUpload(url, fd, opts, csrfRetried).then(resolve)));
        }
    }
};
const startOrderPayment = async (orderRef, gateway, currency) => {
    const { data } = await postJsonEndpoint("api/pay.php", { action: "start", purpose: "order", order_ref: orderRef, gateway: gateway, currency: currency || "NGN", return_to: "/orders/" + encodeURIComponent(orderRef) });
    if (data && data.redirect) { window.location.href = data.redirect; return { redirected: true }; }
    if (data && data.success && data.paid) return { paid: true, message: data.message };
    return { error: (data && data.message) || "Payment could not start. Please try again." };
};
const getJsonEndpoint = async (endpoint, params = {}) => {
    const qs = new URLSearchParams(params).toString();
    const url = qs ? endpoint + '?' + qs : endpoint;
    const res = await __iqpFetch(url, { credentials: 'same-origin' });
    const text = await res.text();
    let parsed = null;
    try { parsed = JSON.parse(text); } catch (_) {}
    return { res, text, data: parsed };
};
// Guest cart: kept in this browser until the guest signs in, then moved into their account cart.
const GuestCart = {
    key: "iqp_guest_cart", mem: [],
    read() { try { const v = JSON.parse(localStorage.getItem(this.key) || "[]"); return Array.isArray(v) ? v : []; } catch (_) { return this.mem; } },
    write(items) { this.mem = items; try { localStorage.setItem(this.key, JSON.stringify(items)); } catch (_) {} return items; },
    add(p, qty) {
        const items = this.read(), id = Number(p.id), q = Math.max(1, Number(qty) || 1), hit = items.find(x => x.id === id);
        if (hit) hit.qty += q;
        else items.push({ id, qty: q, name: p.name, price: Number(p.price) || 0, unit: p.unit || "", slug: p.slug || "", seller: p.seller || "", moq: Math.max(1, Number(p.moq) || 1), image_url: p.image_url || (p.image_path ? "/" + String(p.image_path).replace(/^\//, "") : null) });
        return this.write(items);
    },
    setQty(id, qty) { return this.write(this.read().map(x => x.id === id ? Object.assign({}, x, { qty: Math.max(x.moq || 1, Number(qty) || 1) }) : x)); },
    remove(id) { return this.write(this.read().filter(x => x.id !== id)); },
    clear() { return this.write([]); },
    count() { return this.read().reduce((n, x) => n + (Number(x.qty) || 0), 0); },
};
// One request for market prices, shared by the ticker, the price board and other pages (refreshed after 55 s).
let __pricesP = null, __pricesAt = 0;
const getLatestPrices = () => {
    if (!__pricesP || Date.now() - __pricesAt > 55000) {
        __pricesAt = Date.now();
        __pricesP = getJsonEndpoint("api/market.php", { action: "latest" }).catch(e => { __pricesP = null; throw e; });
    }
    return __pricesP;
};
const PRODUCTS_FALLBACK = []; // no mock products: the catalog comes only from the API
const IG_POSTS = [
    { emoji: "🌿", caption: "Cassava harvest 🌿 Ibadan farms", time: "2d", type: "reel", bg: "#033a15" },
    { emoji: "🌱", caption: "Moringa powder processing ✨", time: "4d", type: "reel", bg: "#043d22" },
    { emoji: "🌶️", caption: "Scotch bonnet ready for export", time: "6d", type: "post", bg: "#4a0a0a" },
    { emoji: "🥔", caption: "Yam mound technique 🥔", time: "1w", type: "reel", bg: "#3d1800" },
    { emoji: "🫙", caption: "Gari frying", time: "1w", type: "reel", bg: "#2d1400" },
    { emoji: "🌅", caption: "6AM sunrise at IQP Farms Ibadan", time: "2w", type: "post", bg: "#1a0d00" },
    { emoji: "🍫", caption: "Cocoa beans for EU export 🍫", time: "2w", type: "reel", bg: "#1e0a00" },
    { emoji: "👨‍🌾", caption: "Our incredible farm team 🇳🇬", time: "3w", type: "post", bg: "#031428" },
    { emoji: "🫙", caption: "Virgin red palm oil extraction", time: "3w", type: "reel", bg: "#3d1500" },
];
const FARM_VIDEOS = [
    { emoji: "🌿", title: "Cassava Harvest Day at IQP Farms", caption: "Watch our team harvest fresh cassava roots on our Ibadan farm. From soil to shelf in 48 hours! #IQPFarms", tag: "Harvest", tagColor: "var(--green)", duration: "0:45", date: "2 days ago", bg: "linear-gradient(135deg,var(--field),var(--line))" },
    { emoji: "🌱", title: "Moringa: from farm to powder", caption: "See how we dry and grind fresh moringa leaves into premium powder. 100% natural. #Moringa", tag: "Processing", tagColor: "#a3e635", duration: "1:12", date: "5 days ago", bg: "linear-gradient(135deg,var(--field),var(--line))" },
    { emoji: "🌶️", title: "Scotch Bonnet Pepper Farm Walk", caption: "A walk through our pepper plots in Ibadan. Export-ready scotch bonnets! #OyoState", tag: "Farm Walk", tagColor: "var(--pepper)", duration: "0:58", date: "1 week ago", bg: "linear-gradient(135deg,var(--pepper-tint),var(--pepper-tint))" },
    { emoji: "🥔", title: "Planting yam in mounds", caption: "Traditional Nigerian yam mound techniques passed down through generations. #YamFarming", tag: "Planting", tagColor: "var(--plantain-ink)", duration: "1:30", date: "2 weeks ago", bg: "linear-gradient(135deg,#451a03,#92400e)" },
    { emoji: "🫙", title: "Frying gari the traditional way", caption: "The satisfying process of frying fresh-pressed cassava into premium gari. Made fresh on the farm.", tag: "Production", tagColor: "var(--plantain-ink)", duration: "2:05", date: "3 weeks ago", bg: "linear-gradient(135deg,#1c1400,#713f12)" },
    { emoji: "🌅", title: "Sunrise at IQP Farms", caption: "6AM at our Ibadan farm. We love what we do! #FarmLife #IbadanNigeria #IQPFarms", tag: "Farm Life", tagColor: "#f97316", duration: "0:32", date: "1 month ago", bg: "linear-gradient(135deg,#1c0e00,#78350f)" },
];
const GATEWAYS = [
    { id: "paystack", name: "Paystack", type: "fiat", desc: "Cards, Bank Transfer, USSD", icon: "💳", cur: ["NGN"], enabled: true, fee: "1.5%+₦100", test: false },
    { id: "flutterwave", name: "Flutterwave", type: "fiat", desc: "Cards, bank transfer, USSD (charged in naira)", icon: "🦋", cur: ["NGN"], enabled: true, fee: "1.4%", test: false },
    { id: "wallet", name: "IQP wallet", type: "wallet", desc: "Instant pay from platform balance", icon: "👛", cur: ["NGN"], enabled: true, fee: "0%", test: false },
    // v12: shown only when the server lists mobile-money currencies (MOBILE_MONEY=1, Flutterwave set up, a rate set)
    // v12: shown only when the server says ForgeLayer is set up; the address and amount appear on the order page
    { id: "forgelayer", name: "USDT / USDC", type: "crypto", desc: "Stablecoin on Ethereum, BNB Chain or Tron", icon: "🪙", cur: ["USD"], enabled: true, fee: "1% rate margin", test: false },
    { id: "momo", name: "Mobile money", type: "fiat", desc: "Pay in your own currency: Ghana, Kenya, Uganda, CFA and more", icon: "📱", cur: [], enabled: true, fee: "1.4%", test: false },
];
// v12: approximate prices in the buyer's chosen currency. Shop prices and payments stay in naira.
const displayCurrency = () => { try { return localStorage.getItem("iqp.cur") || "NGN"; } catch (_) { return "NGN"; } };
const altPrice = (naira) => {
    const c = displayCurrency(); const all = (window.__iqpSettings || {}).currencies || {}; const x = all[c];
    if (c === "NGN" || !x || !(x.rate > 0) || !(Number(naira) > 0)) return "";
    const v = Number(naira) / x.rate;
    return "≈ " + x.symbol + v.toLocaleString("en-US", { minimumFractionDigits: x.decimals, maximumFractionDigits: x.decimals });
};
// ── Helpers ────────────────────────────────────────────────
const css = `
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
@keyframes spin{to{transform:rotate(360deg)}}
@keyframes fadeIn{from{opacity:0}to{opacity:1}}
@keyframes slideUp{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}
.afade{animation:fadeIn .25s ease}
.aslide{animation:slideUp .25s ease}
.afloat{}
.apulse{animation:pulse 2s infinite}
.aspin{animation:spin 1s linear infinite}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:10px 18px;border-radius:var(--r-ctl);font-weight:700;font-size:15px;border:0;transition:background .15s,border-color .15s;cursor:pointer;line-height:1.1;font-family:inherit;text-decoration:none}
.btn-p{background:var(--green);color:#fff}.btn-p:hover{background:var(--green-dark)}
.btn-o{background:#fff;border:2px solid var(--ink);color:var(--ink)}.btn-o:hover{background:var(--field)}
.btn-g{background:var(--field);color:var(--ink);border:1px solid var(--line)}.btn-g:hover{border-color:var(--edge)}
.btn-cr{background:var(--green);color:#fff}
.btn-gold{background:var(--plantain);color:var(--ink)}
.btn-ig{background:#C13584;color:#fff}
.btn-danger{background:var(--pepper-tint);color:var(--pepper);border:1px solid var(--pepper)}
.btn-sm{min-height:40px;padding:8px 14px;font-size:14px}
.btn-lg{min-height:52px;padding:14px 26px;font-size:17px}
.btn:disabled{opacity:.5;cursor:not-allowed}
.btn:focus-visible,.fi:focus-visible{outline:3px solid var(--plantain);outline-offset:2px}
.alert-error{background:var(--pepper-tint);border:1px solid var(--pepper);color:#8A220F;padding:12px 16px;border-radius:var(--r-ctl);margin-bottom:16px;font-size:15px}
.alert-success{background:var(--green-tint);border:1px solid var(--green);color:var(--green-dark);padding:12px 16px;border-radius:var(--r-ctl);margin-bottom:16px;font-size:15px}
.empty-hint{text-align:center;padding:24px;color:var(--muted);font-size:15px}
.card{background:var(--card);border:1px solid var(--line);border-radius:var(--r-card);overflow:hidden}
.card-h:hover{border-color:var(--edge);box-shadow:0 4px 14px rgba(27,29,26,.08)}
.fi{display:block;width:100%;min-height:44px;padding:10px 14px;background:#fff;border:1.5px solid var(--edge);border-radius:var(--r-ctl);color:var(--ink);font-size:16px;outline:none;transition:border-color .15s;font-family:inherit}
.fi:focus{border-color:var(--green)}.fi::placeholder{color:#7C8379}
.fl{display:block;color:var(--ink);font-size:14px;font-weight:700;margin-bottom:6px}
.badge{display:inline-flex;align-items:center;gap:4px;padding:3px 10px;border-radius:999px;font-size:14px;font-weight:700}
.bg{background:var(--green-tint);color:var(--green-dark);border:1px solid rgba(18,99,58,.25)}
.bo{background:var(--plantain-tint);color:var(--plantain-ink);border:1px solid #E5C66A}
.bb{background:var(--info-tint);color:var(--info);border:1px solid #B5CDEA}
.br{background:var(--pepper-tint);color:#8A220F;border:1px solid #EBB3A6}
.bp{background:#F1EAFB;color:#5B2C91;border:1px solid #D3C0EE}
.bc{background:var(--green-tint);color:var(--green-dark);border:1px solid rgba(18,99,58,.25)}
.st{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:999px;font-size:14px;font-weight:700}
.st::before{content:'';width:6px;height:6px;border-radius:50%;background:currentColor;flex-shrink:0}
.st-a{color:var(--green-dark);background:var(--green-tint)}.st-p{color:var(--plantain-ink);background:var(--plantain-tint)}
.st-f{color:#8A220F;background:var(--pepper-tint)}.st-i{color:var(--info);background:var(--info-tint)}
.st-s{color:#5B2C91;background:#F1EAFB}
.sc{background:var(--card);border:1px solid var(--line);border-radius:var(--r-card);padding:20px;position:relative;overflow:hidden}
.sv{font-family:var(--display);font-size:30px;color:var(--ink);line-height:1.15;overflow-wrap:anywhere}.sc{min-width:0}@supports (container-type:inline-size){.sc{container-type:inline-size}.sv{font-size:min(30px,calc(96cqi / (var(--n,6) * .62)));overflow-wrap:normal;white-space:nowrap}}
.sl{font-size:14px;color:var(--muted);margin-top:6px}.fitbox{min-width:0;max-width:100%}.fitnum{font-family:var(--display);font-size:var(--max,30px);line-height:1.15;overflow-wrap:anywhere}@supports (container-type:inline-size){.fitbox{container-type:inline-size}.fitnum{font-size:min(var(--max,30px),calc(96cqi / (var(--n,6) * .62)));white-space:nowrap;overflow-wrap:normal}}
.tgl{position:relative;width:48px;height:28px;background:var(--edge);border-radius:14px;cursor:pointer;transition:background .2s;border:0;flex-shrink:0}
.tgl.on{background:var(--green)}
.tgl::after{content:'';position:absolute;top:4px;left:4px;width:20px;height:20px;background:#fff;border-radius:50%;transition:transform .2s}
.tgl.on::after{transform:translateX(20px)}
.si{display:flex;align-items:center;gap:10px;min-height:44px;padding:9px 13px;border-radius:var(--r-ctl);cursor:pointer;font-size:15px;color:var(--ink);border:1px solid transparent;margin-bottom:2px}
.si:hover{background:var(--field)}
.si.act{background:var(--green-tint);border-color:rgba(18,99,58,.3);color:var(--green-dark);font-weight:700}
.ss{font-size:13px;color:var(--muted);font-weight:700;padding:13px 13px 4px}
.dt{width:100%;border-collapse:collapse}
.dt th{text-align:left;color:var(--muted);font-size:14px;padding:11px 10px;border-bottom:1px solid var(--line);font-weight:700}
.dt td{padding:11px 10px;border-bottom:1px solid var(--line);font-size:15px;color:var(--ink);vertical-align:middle}
.pb{background:var(--field);border-radius:4px;height:8px;overflow:hidden}
.pf{height:100%;border-radius:4px;transition:width .6s ease}
.tab-bar{display:inline-flex;gap:4px;background:var(--field);border:1px solid var(--line);border-radius:var(--r-ctl);padding:4px;flex-wrap:wrap}
.tab{min-height:40px;padding:8px 14px;border-radius:8px;font-size:14px;font-weight:700;cursor:pointer;border:none;background:transparent;color:var(--muted);font-family:inherit}
.tab.act{background:#fff;color:var(--ink);box-shadow:0 1px 3px rgba(0,0,0,.12)}
.ig-thumb{aspect-ratio:1/1;display:flex;align-items:center;justify-content:center;font-size:36px;position:relative;overflow:hidden;border-radius:4px;cursor:pointer;text-decoration:none}
@media(max-width:768px){.hm{display:none!important}.mobile-toggle{display:inline-flex!important}.gr2{grid-template-columns:1fr!important}.gr3{grid-template-columns:1fr!important}}
`;
