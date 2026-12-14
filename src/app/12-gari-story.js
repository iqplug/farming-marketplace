// v14.3 · Homepage story: "From cassava to gari", a 3D slider through an automated gari factory.
// The machine line follows a garri plant animation by Henan Doing (YouTube); the stages match IITA's guide (2012). Phones and data-saver users get
// still pictures of the same 3D scene (about 15 KB each); "View in 3D" loads the live scene on request.
// Wide screens load the live scene (three.js from our own server) once the story is on screen.
const GARI_VIDEO = "https://www.youtube.com/watch?v=ypfh4RUFqg0";
const GARI_SOURCE = "https://www.iita.org/wp-content/uploads/2016/06/Producing_gari_from_cassava_an_illustrated_guide_for_smallholder_cassava_processors.pdf";
const GARI_STEPS = [
    { t: "Harvest the cassava", d: "Farmers dig up mature cassava roots. Fresh roots start to spoil within a few days, so they go to the factory quickly." },
    { t: "Into the factory", d: "A belt lifts the fresh roots into a turning drum sieve that shakes off sand and soil. It takes around five tons of fresh roots to make one ton of gari." },
    { t: "Wash and peel", d: "A paddle washer scrubs the roots in water, then a peeling machine with turning rollers takes the skins off." },
    { t: "Grate into mash", d: "A belt carries the peeled roots up to the grater, which turns them into a wet white mash. The mash runs down a chute into sacks." },
    { t: "Ferment for 2 to 3 days", d: "The sacks of mash rest on racks for two to three days to ferment." },
    { t: "Press out the water", d: "A hydraulic press squeezes the water out of the fermented mash, leaving a firm cake. The water drains away." },
    { t: "Break up the cake", d: "A screw conveyor lifts the pressed cake into a breaker that crumbles it back into loose grits." },
    { t: "Fry into gari", d: "A row of fryers with mechanical stirrers roasts the grits until they are dry and crisp. Adding red palm oil before frying gives yellow gari." },
    { t: "Sieve and pack", d: "The gari passes through a cyclone, a vibrating sieve sorts it by grain size, and a packing machine fills and weighs the bags." },
    { t: "To market", d: "Bags of gari go to traders and buyers. On IQP Farms you can buy gari straight from the people who make it, paid through escrow." },
];
const gariMQ = (q) => typeof matchMedia === "function" && matchMedia(q).matches;
const gariCanWebGL = () => { try { const c = document.createElement("canvas"); return !!(window.WebGLRenderingContext && (c.getContext("webgl2") || c.getContext("webgl"))); } catch (e) { return false; } };

const GariStory = ({ setNav, setGlobalSearch }) => {
    const n = GARI_STEPS.length;
    const reduced = React.useMemo(() => gariMQ("(prefers-reduced-motion: reduce)"), []);
    const [i, setI] = React.useState(0);
    const [playing, setPlaying] = React.useState(!reduced);
    const [hold, setHold] = React.useState(false);          // pointer or keyboard focus inside: autoplay waits
    const [mode, setMode] = React.useState("still");        // still | loading | live | failed
    const [side, setSide] = React.useState(() => gariMQ("(min-width: 900px)"));
    const [userMoved, setUserMoved] = React.useState(false);
    const host = React.useRef(null), story = React.useRef(null), root = React.useRef(null), seen = React.useRef(false);
    const [near, setNear] = React.useState(typeof IntersectionObserver !== "function");   // pictures load only when the story is close to the screen
    React.useEffect(() => {
        if (near || !root.current) return;
        const io = new IntersectionObserver(es => { if (es[0].isIntersecting) { setNear(true); io.disconnect(); } }, { rootMargin: "200px" });
        io.observe(root.current); return () => io.disconnect();
    }, [near]);

    React.useEffect(() => { // text beside the scene on wide screens, under it on narrow ones
        if (typeof matchMedia !== "function") return;
        const m = matchMedia("(min-width: 900px)"), f = () => setSide(m.matches);
        m.addEventListener ? m.addEventListener("change", f) : m.addListener(f);
        return () => m.removeEventListener ? m.removeEventListener("change", f) : m.removeListener(f);
    }, []);

    const load3D = React.useCallback(() => {
        if (story.current || mode === "loading" || !host.current) return;
        if (!gariCanWebGL()) { setMode("failed"); return; }
        setMode("loading");
        import("/assets/js/gari-story.js").then(m => m.mount(host.current, { reducedMotion: reduced })).then(s => {
            story.current = s; s.go(iRef.current); s.setPaused(!playingRef.current); setMode("live");
        }).catch(() => setMode("failed"));
    }, [mode, reduced]);
    const iRef = React.useRef(0), playingRef = React.useRef(playing);
    iRef.current = i; playingRef.current = playing;

    React.useEffect(() => { // wide screens, no data saver: start the live scene once the story is on screen
        const saver = navigator.connection && navigator.connection.saveData;
        if (!side || saver || !root.current || typeof IntersectionObserver !== "function") return;
        const io = new IntersectionObserver(es => { if (es[0].isIntersecting && !seen.current) { seen.current = true; load3D(); } }, { rootMargin: "100px" });
        io.observe(root.current); return () => io.disconnect();
    }, [side, load3D]);
    React.useEffect(() => () => { if (story.current) story.current.destroy(); story.current = null; }, []);
    React.useEffect(() => { if (host.current) host.current.dataset.frame = side ? "side" : "center"; if (story.current) story.current.go(i); }, [i, side]);
    React.useEffect(() => { if (story.current) story.current.setPaused(!playing); }, [playing]);
    React.useEffect(() => { // autoplay: next stage every 8 s; waits while the pointer or focus is inside
        if (!playing || hold) return;
        const t = setTimeout(() => setI(x => (x + 1) % n), 8000);
        return () => clearTimeout(t);
    }, [playing, hold, i, n]);

    const go = (k) => { setUserMoved(true); setI(((k % n) + n) % n); };
    const onKey = (e) => {
        if (e.target.closest && e.target.closest("a,input,textarea,select")) return;
        if (e.key === "ArrowRight") { e.preventDefault(); go(i + 1); } else if (e.key === "ArrowLeft") { e.preventDefault(); go(i - 1); }
        else if (e.key === "Home") { e.preventDefault(); go(0); } else if (e.key === "End") { e.preventDefault(); go(n - 1); }
    };
    const touch = React.useRef(null);
    const onTouchStart = (e) => { touch.current = e.touches[0].clientX; };
    const onTouchEnd = (e) => { if (touch.current == null) return; const dx = e.changedTouches[0].clientX - touch.current; touch.current = null; if (Math.abs(dx) > 45) go(i + (dx < 0 ? 1 : -1)); };

    const step = GARI_STEPS[i], kind = side ? "wide" : "small", h = React.createElement;
    return h("section", { ref: root, className: "gari-story" + (side ? " gs-side" : ""), "aria-labelledby": "gs-title", "aria-roledescription": "carousel",
            onKeyDown: onKey, onMouseEnter: () => setHold(true), onMouseLeave: () => setHold(false),
            onFocus: () => setHold(true), onBlur: (e) => { if (!e.currentTarget.contains(e.relatedTarget)) setHold(false); } },
        h("button", { type: "button", className: "gs-play", "aria-pressed": !playing, "aria-label": playing ? "Pause the story" : "Play the story", onClick: () => setPlaying(p => !p) }, playing ? "❚❚ Pause" : "▶ Play"),
        h("div", { className: "gs-stage", onTouchStart, onTouchEnd },
            near ? h("img", { className: "gs-poster" + (mode === "live" ? " gs-hide" : ""), src: "/assets/images/gari/" + kind + "-" + i + ".webp", alt: "", width: side ? 1280 : 800, height: 600, decoding: "async" }) : null,
            h("div", { ref: host, className: "gs-3d" + (mode === "live" ? " gs-on" : ""), "aria-hidden": "true" }),
            !side && mode !== "live" ? h("button", { type: "button", className: "gs-3dbtn", onClick: load3D, disabled: mode === "loading" || mode === "failed" },
                mode === "loading" ? "Loading 3D…" : mode === "failed" ? "3D is not available on this device" : "View in 3D (about 1 MB)") : null),
        h("div", { className: "gs-panel" },
            h("p", { className: "gs-kicker" }, "Interactive story"),
            h("h2", { id: "gs-title", className: "gs-title" }, "From cassava to gari"),
            h("div", { className: "gs-slide", role: "group", "aria-roledescription": "slide", "aria-label": (i + 1) + " of " + n, "aria-live": playing && !userMoved ? "off" : "polite" },
                h("p", { className: "gs-count" }, "Step " + (i + 1) + " of " + n),
                h("h3", { className: "gs-step" }, step.t),
                h("p", { className: "gs-text" }, step.d),
                i === n - 1 ? h("div", { className: "gs-cta" },
                    h("button", { type: "button", className: "btn btn-gold", onClick: () => { if (setGlobalSearch) setGlobalSearch("gari"); setNav("shop"); } }, "Shop gari"),
                    h("a", { className: "btn gs-ghost", href: "world/" }, "Walk the market in 3D")) : null),
            h("div", { className: "gs-ctrls" },
                h("button", { type: "button", className: "gs-arrow", "aria-label": "Previous step", onClick: () => go(i - 1) }, "‹"),
                // Progress dots are a picture of where you are; the arrows, swipe and arrow keys move between steps.
                h("ol", { className: "gs-dots", "aria-hidden": "true" }, GARI_STEPS.map((s, k) => h("li", { key: k, className: "gs-dot" + (k === i ? " gs-dot-on" : "") }))),
                h("button", { type: "button", className: "gs-arrow", "aria-label": "Next step", onClick: () => go(i + 1) }, "›")),
            h("p", { className: "gs-src" }, "Machines as in ", h("a", { href: GARI_VIDEO, target: "_blank", rel: "noopener" }, "a gari factory animation"), "; steps checked against ", h("a", { href: GARI_SOURCE, target: "_blank", rel: "noopener" }, "IITA's gari guide"), ".")));
};
