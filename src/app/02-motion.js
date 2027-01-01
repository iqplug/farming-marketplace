// ── v15.12 Motion: every press answers, pages glide, product cards tilt in 3D ─────────────────
// One small layer, no library. Everything here switches itself off for people who ask for less motion
// (prefers-reduced-motion) and the 3D tilt only runs with a mouse or trackpad, never on touch.
const Motion = (() => {
    const reduce = () => { try { return window.matchMedia("(prefers-reduced-motion: reduce)").matches; } catch (_) { return false; } };
    const finePointer = () => { try { return window.matchMedia("(hover: hover) and (pointer: fine)").matches; } catch (_) { return false; } };
    const PRESSABLE = "button, .btn, [role=button], [role=tab], [role=menuitem], .chip-btn, .bottom-bar button, a.card, .card-h";

    // A ripple that grows from the exact point that was pressed.
    function ripple(e) {
        if (reduce() || e.button > 0) return;
        const el = e.target.closest && e.target.closest(PRESSABLE);
        if (!el || el.disabled || el.getAttribute("aria-disabled") === "true" || el.closest("[data-no-ripple]")) return;
        const r = el.getBoundingClientRect();
        if (r.width < 24 || r.height < 18) return;
        // a tiny tap you can feel, on Android phones (iPhones ignore it)
        try { if (navigator.vibrate && window.matchMedia("(pointer: coarse)").matches) navigator.vibrate(6); } catch (_) {}
        const size = Math.max(r.width, r.height) * 2.2;
        // the ripple lives in its own clipped box, so badges that stick out of a button are never cut off
        const box = document.createElement("span");
        box.className = "rpl-box";
        box.setAttribute("aria-hidden", "true");
        const dot = document.createElement("span");
        dot.className = "rpl";
        dot.style.cssText = "width:" + size + "px;height:" + size + "px;left:" + (e.clientX - r.left - size / 2) + "px;top:" + (e.clientY - r.top - size / 2) + "px";
        box.appendChild(dot);
        if (getComputedStyle(el).position === "static") el.classList.add("rpl-host");
        el.appendChild(box);
        dot.addEventListener("animationend", () => box.remove(), { once: true });
        setTimeout(() => box.remove(), 900);
    }

    // 3D tilt with a soft light that follows the pointer (product cards and anything marked .tilt).
    let tiltEl = null, raf = 0, last = null;
    function tiltMove(e) {
        if (reduce() || !finePointer()) return;
        const el = e.target.closest && e.target.closest(".tilt, .card-h");
        if (el !== tiltEl) { if (tiltEl) tiltReset(tiltEl); tiltEl = el; }
        if (!el) return;
        last = e;
        if (raf) return;
        raf = requestAnimationFrame(() => {
            raf = 0;
            if (!tiltEl || !last) return;
            const r = tiltEl.getBoundingClientRect();
            const x = (last.clientX - r.left) / r.width, y = (last.clientY - r.top) / r.height;
            tiltEl.style.setProperty("--rx", ((0.5 - y) * 7).toFixed(2) + "deg");
            tiltEl.style.setProperty("--ry", ((x - 0.5) * 9).toFixed(2) + "deg");
            tiltEl.style.setProperty("--gx", (x * 100).toFixed(1) + "%");
            tiltEl.style.setProperty("--gy", (y * 100).toFixed(1) + "%");
            tiltEl.classList.add("tilting");
        });
    }
    function tiltReset(el) { el.classList.remove("tilting"); el.style.removeProperty("--rx"); el.style.removeProperty("--ry"); }

    // Page changes glide (View Transitions where the browser has them; a short fade-in elsewhere).
    let running = null;
    function navigate(update, direction) {
        const doc = document;
        if (running) { update(); return; }   // never stack transitions; a quick second tap just changes the page
        if (reduce() || typeof doc.startViewTransition !== "function") {
            update();
            const m = doc.getElementById("main");
            if (m && !reduce()) { m.classList.remove("page-in"); void m.offsetWidth; m.classList.add("page-in"); }
            return;
        }
        doc.documentElement.dataset.navDir = direction || "forward";
        try {
            const vt = doc.startViewTransition(() => { (ReactDOM.flushSync || ((f) => f()))(update); });
            running = vt;
            const done = () => { if (running === vt) running = null; delete doc.documentElement.dataset.navDir; };
            vt.finished.then(done, done);
            setTimeout(() => { if (running === vt) { try { vt.skipTransition(); } catch (_) {} done(); } }, 1500);
        } catch (_) { update(); }
    }

    if (typeof document !== "undefined") {
        document.addEventListener("pointerdown", ripple, { passive: true });
        document.addEventListener("pointermove", tiltMove, { passive: true });
        document.addEventListener("pointerleave", () => { if (tiltEl) tiltReset(tiltEl); tiltEl = null; }, true);
    }
    // Add to cart: a copy of the product picture flies into the cart button, which then bounces.
    // v15.24: the button you pressed says "Added ✓" for a moment (a class, so React keeps its own text), and the count
    // on the cart pops when it changes. Both still happen with reduced motion, without the movement.
    function addedState(btn) {
        if (!btn || !btn.classList) return;
        btn.classList.add("is-added"); btn.setAttribute("aria-live", "polite");
        clearTimeout(btn.__added); btn.__added = setTimeout(() => btn.classList.remove("is-added"), 1500);
    }
    function flyToCart(fromEl, btn) {
        addedState(btn);
        const target = Array.from(document.querySelectorAll('[aria-label^="Cart"]')).find((b) => b.offsetParent !== null);
        if (!target) return;
        target.classList.remove("cart-bump"); void target.offsetWidth; target.classList.add("cart-bump");
        if (reduce() || !fromEl) return;
        const src = fromEl.getBoundingClientRect(), dst = target.getBoundingClientRect();
        if (!src.width) return;
        const img = fromEl.querySelector && fromEl.querySelector("img");
        const ghost = img && img.complete && img.naturalWidth ? img.cloneNode() : document.createElement("span");
        if (!img || ghost.tagName !== "IMG") ghost.textContent = (fromEl.textContent || "🌾").trim().slice(0, 2) || "🌾";
        ghost.className = "fly-ghost";
        ghost.removeAttribute("srcset"); ghost.removeAttribute("loading");
        const size = Math.min(96, src.width);
        ghost.style.cssText = "left:" + (src.left + src.width / 2 - size / 2) + "px;top:" + (src.top + src.height / 2 - size / 2) + "px;width:" + size + "px;height:" + size + "px";
        document.body.appendChild(ghost);
        const dx = dst.left + dst.width / 2 - (src.left + src.width / 2), dy = dst.top + dst.height / 2 - (src.top + src.height / 2);
        const anim = ghost.animate([
            { transform: "translate(0,0) scale(1) rotate(0)", opacity: 1, borderRadius: "14px" },
            { transform: "translate(" + dx * 0.55 + "px," + (dy * 0.55 - 90) + "px) scale(.6) rotate(-8deg)", opacity: 1, borderRadius: "50%", offset: .55 },
            { transform: "translate(" + dx + "px," + dy + "px) scale(.12) rotate(6deg)", opacity: .3, borderRadius: "50%" }],
            { duration: 720, easing: "cubic-bezier(.45,0,.2,1)" });
        anim.onfinish = () => ghost.remove();
        setTimeout(() => ghost.remove(), 1200);
    }

    // Things rise into view as you scroll: sections, cards, product tiles, headings. Only what is still below the
    // screen waits; what is already on screen is never hidden. Grids arrive one tile after another.
    const REVEAL = "#main section, #main .card, #main .pgrid > *, #main h2, #main .sc, #main table, #main .reveal";
    let io = null;
    function watch(root) {
        if (!io) return;
        (root.querySelectorAll ? root : document).querySelectorAll(REVEAL).forEach((el) => {
            if (el.dataset.rv || el.closest(".auth-card, [role=dialog], .rv-skip")) return;
            el.dataset.rv = "1";
            const r = el.getBoundingClientRect();
            if (r.top < window.innerHeight * 0.92) return;          // already on screen: leave it alone
            const sib = el.parentElement ? Array.prototype.indexOf.call(el.parentElement.children, el) : 0;
            el.style.setProperty("--rv-d", Math.min(sib % 8, 7) * 55 + "ms");
            el.classList.add("rv");
            io.observe(el);
        });
    }
    function countUp(el) {
        const txt = el.textContent || "", m = txt.match(/^([^0-9]*)([0-9][0-9,]*)(\.\d+)?(.*)$/);
        if (!m || el.dataset.counted) return;
        el.dataset.counted = "1";
        const end = Number(m[2].replace(/,/g, "")), dec = m[3] ? m[3].length - 1 : 0;
        if (!isFinite(end) || end < 10) return;
        const t0 = performance.now(), dur = 900;
        const step = (t) => {
            const k = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - k, 3);
            if (el.textContent !== txt && k > 0 && !el.dataset.counting) return;   // React changed it: stop
            el.dataset.counting = "1";
            el.textContent = m[1] + (end * e).toLocaleString(undefined, { minimumFractionDigits: dec, maximumFractionDigits: dec }) + (m[4] || "");
            if (k < 1) requestAnimationFrame(step); else { el.textContent = txt; delete el.dataset.counting; }
        };
        requestAnimationFrame(step);
    }
    if (typeof window !== "undefined" && "IntersectionObserver" in window && !reduce()) {
        io = new IntersectionObserver((entries) => entries.forEach((en) => {
            if (!en.isIntersecting) return;
            const el = en.target;
            el.classList.add("rv-in");
            io.unobserve(el);
            el.querySelectorAll && el.querySelectorAll(".sv, .count-up").forEach(countUp);
            setTimeout(() => { el.classList.remove("rv", "rv-in"); el.style.removeProperty("--rv-d"); }, 1100);
        }), { rootMargin: "0px 0px -6% 0px", threshold: 0.08 });
        const start = () => {
            const main = document.getElementById("main");
            if (!main) return setTimeout(start, 300);
            watch(main);
            let queued = false;
            new MutationObserver(() => { if (queued) return; queued = true; requestAnimationFrame(() => { queued = false; watch(main); }); })
                .observe(main, { childList: true, subtree: true });
        };
        if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", start); else start();
    }

    return { navigate, reduce, flyToCart, addedState };
})();
window.IQPMotion = Motion;

// The rolling-fields band: three layers of hills (forest, leaf, plantain gold) that drift slowly.
// Its shape changes with `variant`, and with View Transitions the browser morphs it between pages.
const FIELD_SHAPES = {
    signin: ["M0 120 C 90 70 180 160 300 110 S 520 40 640 96 V 220 H 0 Z", "M0 150 C 120 110 220 190 360 140 S 560 90 640 130 V 220 H 0 Z", "M0 178 C 140 150 260 210 400 172 S 560 140 640 168 V 220 H 0 Z"],
    signup: ["M0 90 C 120 150 240 40 360 92 S 560 150 640 80 V 220 H 0 Z", "M0 132 C 110 172 250 100 380 140 S 560 170 640 118 V 220 H 0 Z", "M0 170 C 150 190 270 150 420 176 S 580 186 640 158 V 220 H 0 Z"],
    help: ["M0 104 C 140 80 220 140 340 104 S 540 70 640 110 V 220 H 0 Z", "M0 146 C 140 126 240 170 370 144 S 560 120 640 146 V 220 H 0 Z", "M0 180 C 150 166 270 198 410 180 S 570 166 640 178 V 220 H 0 Z"],
};
const FieldBand = ({ variant = "signin", height = 150 }) => {
    const d = FIELD_SHAPES[variant] || FIELD_SHAPES.signin;
    return React.createElement("div", { className: "field-band", style: { height }, "aria-hidden": "true" },
        React.createElement("svg", { viewBox: "0 -110 640 330", preserveAspectRatio: "none", className: "fb-svg" },
            React.createElement("defs", null,
                React.createElement("linearGradient", { id: "fbSky", x1: 0, y1: 0, x2: 1, y2: 1 },
                    React.createElement("stop", { offset: "0", stopColor: "#0D4D2C" }), React.createElement("stop", { offset: "1", stopColor: "#12633A" }))),
            React.createElement("rect", { y: -110, width: 640, height: 330, fill: "url(#fbSky)" }),
            React.createElement("circle", { className: "fb-sun", cx: 578, cy: -46, r: 26, fill: "#F2C230" }),
            React.createElement("path", { className: "fb-l1", d: d[0], fill: "#2E8B4E" }),
            React.createElement("path", { className: "fb-l2", d: d[1], fill: "#4FAE63" }),
            React.createElement("path", { className: "fb-l3", d: d[2], fill: "#F2C230", opacity: .92 })));
};

// The glass card used by sign in, create account, forgot and reset password.
// Sign in / Create account switch with a pill that slides (and the whole card morphs, see motion.css).
const AuthSwitch = ({ active, setNav }) => React.createElement("div", { className: "auth-switch", "data-active": active },
    React.createElement("span", { className: "auth-pill", "aria-hidden": "true" }),
    React.createElement("button", { type: "button", "aria-pressed": active === "signin", onClick: () => active !== "signin" && setNav("login") }, "Sign in"),
    React.createElement("button", { type: "button", "aria-pressed": active === "signup", onClick: () => active !== "signup" && setNav("register") }, "Create account"));

const AuthShell = ({ variant, title, sub, width = 440, setNav, children }) =>
    React.createElement("div", { className: "auth-wrap", style: { maxWidth: width } },
        React.createElement("div", { className: "auth-card" },
            React.createElement("div", { className: "auth-head" },
                React.createElement(FieldBand, { variant, height: 226 }),
                React.createElement("div", { className: "auth-title" },
                    React.createElement("h1", null, title),
                    sub ? React.createElement("p", null, sub) : null)),
            React.createElement("div", { className: "auth-body stagger" },
                setNav && (variant === "signin" || variant === "signup") ? React.createElement(AuthSwitch, { active: variant, setNav }) : null,
                children)));

// Loading placeholder: soft shapes that shimmer where the content will appear (screen readers hear "Loading").
const Skeleton = ({ lines = 3 }) => React.createElement("div", { className: "card skel-card", role: "status" },
    React.createElement("span", { className: "sr-only" }, "Loading…"),
    React.createElement("div", { className: "skel skel-h", "aria-hidden": "true" }),
    Array.from({ length: lines }, (_, i) => React.createElement("div", { key: i, className: "skel", "aria-hidden": "true", style: { width: (92 - i * 14) + "%" } })));
