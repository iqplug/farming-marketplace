// ── PRIVACY POLICY PAGE ────────────────────────────────────
const PrivacyPage = () => React.createElement("div",{className:"afade",style:{maxWidth:760,margin:"0 auto"}},
    React.createElement(SH,{title:"🔒 Privacy Policy",sub:"IQP Farms Limited · Last updated: December 8, 2026"}),
    React.createElement("div",{className:"card",style:{padding:32}},
        ...PRIVACY_SECTIONS.map(([h,b])=>React.createElement("div",{key:h,style:{marginBottom:24}},
            React.createElement("h2",{style:{color:"var(--green)",marginBottom:8,fontSize:15,fontWeight:700}},h),
            React.createElement("p",{style:{color:"var(--green-dark)",lineHeight:1.8,fontSize: 15}},b)
        ))
    )
);

// ── TERMS & CONDITIONS PAGE ────────────────────────────────
const TermsPage = () => React.createElement("div",{className:"afade",style:{maxWidth:760,margin:"0 auto"}},
    React.createElement(SH,{title:"📄 Terms & Conditions",sub:"IQP Farms Limited · Effective: January 1, 2026 · Updated: December 8, 2026"}),
    React.createElement("div",{className:"card",style:{padding:32}},
        ...TERMS_SECTIONS.map(([h,b])=>React.createElement("div",{key:h,style:{marginBottom:24}},
            React.createElement("h2",{style:{color:"var(--green)",marginBottom:8,fontSize:15,fontWeight:700}},h),
            React.createElement("p",{style:{color:"var(--green-dark)",lineHeight:1.8,fontSize: 15}},b)
        ))
    )
);

// ── BLOG PAGE ──────────────────────────────────────────────
const BlogPage = ({ setNav, slug }) => {
    const [posts, setPosts] = React.useState(null);
    const [post, setPost] = React.useState(null);
    const [failed, setFailed] = React.useState(false);
    React.useEffect(() => {
        let gone = false; setFailed(false);
        (async () => {
            try {
                if (slug) {
                    setPost(null);
                    const { data } = await getJsonEndpoint("api/blog.php", { action: "get", slug });
                    if (!gone) { if (data && data.success) { setPost(data.post); document.title = data.post.title + " | IQP Farms"; } else setPost(false); }
                } else if (!posts) {
                    const { data } = await getJsonEndpoint("api/blog.php", { action: "list" });
                    if (!gone) setPosts(data && data.success ? data.posts : []);
                }
            } catch (_) { if (!gone) setFailed(true); }
        })();
        return () => { gone = true; };
    }, [slug]);
    const h1 = { fontFamily: "var(--display)", fontWeight: 400, fontSize: 34, lineHeight: 1.1, marginBottom: 10 };
    if (failed) return React.createElement("p", { role: "alert" }, "Could not load the blog. Check your connection and reload.");
    if (slug) {
        if (post === false) return React.createElement(NotFoundPage, { setNav });
        if (!post) return React.createElement("p", { role: "status", style: { color: "var(--muted)" } }, "Loading…");
        return React.createElement("article", { className: "afade", style: { maxWidth: 720 } },
            React.createElement("p", { style: { marginBottom: 14 } }, React.createElement("a", { href: "/blog", style: { color: "var(--green)" } }, "← All posts")),
            React.createElement("h1", { style: h1 }, post.title),
            React.createElement("p", { style: { color: "var(--muted)", marginBottom: 20 } }, [post.date, post.category].filter(Boolean).join(" · ")),
            String(post.body || "").split(/\n\s*\n/).map((t, i) => React.createElement("p", { key: i, style: { lineHeight: 1.75, marginBottom: 14, fontSize: 17 } }, t)));
    }
    return React.createElement("section", { className: "afade" },
        React.createElement("h1", { style: h1 }, "Blog"),
        React.createElement("p", { style: { color: "var(--muted)", marginBottom: 22 } }, "Guides from IQP Farms on buying, selling and how this marketplace works."),
        posts === null ? React.createElement("p", { role: "status", style: { color: "var(--muted)" } }, "Loading…")
            : !posts.length ? React.createElement("p", null, "No posts yet.")
            : React.createElement("div", { style: { display: "grid", gridTemplateColumns: "repeat(auto-fill,minmax(280px,1fr))", gap: 16 } },
                posts.map(p => React.createElement("article", { key: p.slug, className: "card", style: { padding: 18 } },
                    React.createElement("p", { style: { fontSize: 14, color: "var(--muted)", marginBottom: 6 } }, [p.date, p.category].filter(Boolean).join(" · ")),
                    React.createElement("h2", { style: { fontSize: 19, lineHeight: 1.3, marginBottom: 8 } }, React.createElement("a", { href: "/blog/" + encodeURIComponent(p.slug), style: { color: "var(--ink)", textDecoration: "none" } }, p.title)),
                    p.excerpt ? React.createElement("p", { style: { color: "var(--muted)", lineHeight: 1.6 } }, p.excerpt) : null))));
};


// FAQ: the questions come from the server page (app/Http/SiteContent.php) so the page and its FAQPage data match.
const FaqPage = ({ setNav }) => {
    const qa = (window.__iqpData && Array.isArray(window.__iqpData.faq)) ? window.__iqpData.faq : [];
    return React.createElement("div", { className: "afade", style: { maxWidth: 760, margin: "0 auto" } },
        React.createElement(SH, { title: "Questions and answers", sub: "Payments, escrow, bulk buying and selling on IQP Farms" }),
        React.createElement("div", { className: "card", style: { padding: 28 } },
            qa.length ? qa.map(([q, a], i) => React.createElement("div", { key: i, style: { marginBottom: 20 } },
                React.createElement("h2", { style: { fontSize: 18, margin: "0 0 6px" } }, q),
                React.createElement("p", { style: { margin: 0, lineHeight: 1.7, color: "var(--green-dark)" } }, a)))
              : React.createElement("p", null, "Loading…"),
            React.createElement("p", { style: { marginTop: 12 } }, "Still stuck? ",
                React.createElement("a", { href: "/contact", onClick: (e) => { e.preventDefault(); setNav("contact"); } }, "Contact us"), ".")));
};
